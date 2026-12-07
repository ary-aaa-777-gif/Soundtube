<?php
/**
 * Soundtube JSON -> MySQL one-time importer.
 * Keep this file in the Soundtube project root beside users.json, data.json, etc.
 * Localhost-only, read-only source JSON, transactional import, one-time marker.
 */

session_start();

// This migration helper must only be run from the local XAMPP machine.
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
if (!in_array($remote, ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('این ابزار فقط از طریق localhost قابل اجراست.');
}

$requiredTables = [
    'users', 'categories', 'videos', 'music_tracks', 'pending_videos',
    'user_video_likes', 'user_video_saves', 'user_music_likes',
    'user_music_saves', 'comments', 'video_watch_history',
    'app_settings', 'schema_migrations'
];

if (empty($_SESSION['soundtube_migration_csrf'])) {
    $_SESSION['soundtube_migration_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['soundtube_migration_csrf'];

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function lowerUsername($value) {
    $value = (string)$value;
    return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
}

function readJsonFile($filename) {
    if (!is_file($filename) || !is_readable($filename)) {
        throw new RuntimeException("فایل {$filename} پیدا نشد یا قابل خواندن نیست.");
    }
    $raw = file_get_contents($filename);
    if ($raw === false) {
        throw new RuntimeException("خواندن فایل {$filename} ناموفق بود.");
    }
    $decoded = json_decode($raw, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        throw new RuntimeException("ساختار JSON فایل {$filename} معتبر نیست: " . json_last_error_msg());
    }
    return $decoded;
}

function sourceData() {
    return [
        'users' => readJsonFile('users.json'),
        'videos' => readJsonFile('data.json'),
        'music' => readJsonFile('music.json'),
        'categories' => readJsonFile('categories.json'),
        'pending' => readJsonFile('pending.json'),
        'comments' => readJsonFile('comments.json')
    ];
}

function connectDb($host, $port, $dbname, $username, $password) {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
}

function categoryCountRecursive($items) {
    $count = 0;
    foreach ($items as $node) {
        if (!is_array($node)) continue;
        $count++;
        if (isset($node['children']) && is_array($node['children'])) {
            $count += categoryCountRecursive($node['children']);
        }
    }
    return $count;
}

function isListArrayCompat($array) {
    if (!is_array($array)) return false;
    if ($array === []) return true;
    return array_keys($array) === range(0, count($array) - 1);
}

function parseDateTimeOrNull($value, $withTime = false) {
    $value = trim((string)$value);
    if ($value === '') return null;
    $formats = $withTime
        ? ['!d M Y H:i', '!Y-m-d H:i:s', '!Y-m-d H:i']
        : ['!d M Y', '!Y-m-d'];
    foreach ($formats as $format) {
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt instanceof DateTime) return $dt->format('Y-m-d H:i:s');
    }
    return null;
}

function mediaLookupMaps($videos, $music) {
    $videoByRef = [];
    foreach ($videos as $v) {
        if (!is_array($v)) continue;
        $id = (string)($v['id'] ?? '');
        $file = (string)($v['file'] ?? '');
        if ($id !== '') $videoByRef[$id] = ['id' => $id, 'file' => $file];
        if ($file !== '') $videoByRef[$file] = ['id' => $id !== '' ? $id : null, 'file' => $file];
    }
    $musicByRef = [];
    foreach ($music as $m) {
        if (!is_array($m)) continue;
        $id = (string)($m['id'] ?? '');
        $file = (string)($m['file'] ?? '');
        if ($id !== '') $musicByRef[$id] = ['id' => $id, 'file' => $file];
        if ($file !== '') $musicByRef[$file] = ['id' => $id !== '' ? $id : null, 'file' => $file];
    }
    return [$videoByRef, $musicByRef];
}

function collectComments($raw) {
    $result = [];
    foreach ($raw as $key => $value) {
        if (!is_array($value)) continue;
        // Flat format: each top-level item is a comment.
        if (isset($value['text']) || isset($value['comment']) || isset($value['content'])) {
            $value['_group_video_ref'] = '';
            $result[] = $value;
            continue;
        }
        // Grouped format: top-level key is the video ID or filename.
        foreach ($value as $comment) {
            if (!is_array($comment)) continue;
            $comment['_group_video_ref'] = is_string($key) ? $key : '';
            $result[] = $comment;
        }
    }
    return $result;
}

function ensureNoExistingImportedData(PDO $pdo, $requiredTables) {
    foreach ($requiredTables as $table) {
        $count = (int)$pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        if ($table === 'schema_migrations' && $count > 0) {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
            $stmt->execute(['json_import_v1']);
            if ((int)$stmt->fetchColumn() > 0) {
                throw new RuntimeException('مهاجرت JSON قبلاً انجام شده است؛ برای جلوگیری از دوباره‌کاری اجرای مجدد مسدود شد.');
            }
            // Any other migration marker also means the schema is no longer pristine.
            throw new RuntimeException('جدول schema_migrations از قبل داده دارد؛ قبل از ادامه باید وضعیت دیتابیس بررسی شود.');
        }
        if ($table !== 'schema_migrations' && $count > 0) {
            throw new RuntimeException("جدول {$table} خالی نیست. برای جلوگیری از بازنویسی اطلاعات، عملیات متوقف شد.");
        }
    }
}

function importAll(PDO $pdo, $data, $requiredTables) {
    ensureNoExistingImportedData($pdo, $requiredTables);
    $pdo->beginTransaction();
    try {
        $userIds = [];
        $usernames = [];

        $insertUser = $pdo->prepare(
            'INSERT INTO users (id, username, password_hash, role, profile_image, remember_token_hash) VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($data['users'] as $user) {
            if (!is_array($user)) continue;
            $id = (int)($user['id'] ?? 0);
            $username = trim((string)($user['username'] ?? ''));
            $passwordHash = (string)($user['password'] ?? $user['password_hash'] ?? '');
            if ($id <= 0 || $username === '' || $passwordHash === '') {
                throw new RuntimeException('یک حساب کاربری شناسه، نام کاربری یا هش رمز معتبر ندارد؛ داده‌ها دست‌نخورده باقی ماندند.');
            }
            $role = (string)($user['role'] ?? 'user');
            $profile = array_key_exists('profile_image', $user) ? (string)$user['profile_image'] : null;
            if ($profile === '') $profile = null;
            $token = (string)($user['token'] ?? '');
            $tokenHash = $token !== '' ? hash('sha256', $token) : null;
            $insertUser->execute([$id, $username, $passwordHash, $role, $profile, $tokenHash]);
            $userIds[(string)$id] = true;
            $usernames[lowerUsername($username)] = $id;
        }

        // Import category tree and preserve cover paths.
        $categoryIds = [];
        $insertCategory = $pdo->prepare('INSERT INTO categories (name, parent_id, cover_path, sort_order) VALUES (?, ?, ?, ?)');
        $importCategoryLevel = function($nodes, $parentId = null) use (&$importCategoryLevel, &$categoryIds, $insertCategory, $pdo) {
            $sort = 0;
            foreach ($nodes as $name => $node) {
                if (!is_array($node)) $node = [];
                $categoryName = (string)$name;
                $cover = (string)($node['cover'] ?? '');
                $insertCategory->execute([$categoryName, $parentId, $cover, $sort++]);
                $newId = (int)$pdo->lastInsertId();
                $parentKey = $parentId === null ? 'root' : (string)$parentId;
                $categoryIds[$parentKey . "\0" . $categoryName] = $newId;
                if (isset($node['children']) && is_array($node['children'])) {
                    $importCategoryLevel($node['children'], $newId);
                }
            }
        };
        $importCategoryLevel($data['categories']);

        $findUploader = function($username) use ($usernames) {
            $username = trim((string)$username);
            if ($username === '') return null;
            $key = lowerUsername($username);
            return $usernames[$key] ?? null;
        };
        $findCategory = function($parentId, $name) use ($categoryIds) {
            $name = (string)$name;
            if ($name === '') return null;
            $key = ($parentId === null ? 'root' : (string)$parentId) . "\0" . $name;
            return $categoryIds[$key] ?? null;
        };

        // Media lookup tables are built from the approved/source lists.
        [$videoByRef, $musicByRef] = mediaLookupMaps($data['videos'], $data['music']);
        $videoIdByFile = [];
        foreach ($data['videos'] as $v) {
            if (is_array($v) && !empty($v['file']) && !empty($v['id'])) $videoIdByFile[(string)$v['file']] = (string)$v['id'];
        }

        $insertVideo = $pdo->prepare(
            'INSERT INTO videos (id, file, original_name, caption, thumbnail, category_id, subcategory_id, category_name, subcategory_name, duration, likes_count, views_count, uploader_id, uploader_username, date_label, published_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($data['videos'] as $video) {
            if (!is_array($video)) continue;
            $id = (string)($video['id'] ?? '');
            $file = (string)($video['file'] ?? '');
            if ($id === '' || $file === '') throw new RuntimeException('یک ویدئوی تأییدشده شناسه یا نام فایل ندارد.');
            $cat = (string)($video['category'] ?? '');
            $sub = (string)($video['subcategory'] ?? '');
            $catId = $findCategory(null, $cat);
            $subId = $catId !== null ? $findCategory($catId, $sub) : null;
            $uploaderName = (string)($video['uploader'] ?? '');
            $uploaderId = $findUploader($uploaderName);
            $insertVideo->execute([
                $id, $file, (string)($video['name'] ?? $video['original_name'] ?? ''),
                (string)($video['caption'] ?? ''), (string)($video['thumbnail'] ?? ''),
                $catId, $subId, $cat, $sub, max(0, (int)($video['duration'] ?? 0)),
                max(0, (int)($video['likes'] ?? 0)), max(0, (int)($video['views'] ?? 0)),
                $uploaderId, $uploaderName !== '' ? $uploaderName : null,
                (string)($video['date'] ?? ''), parseDateTimeOrNull($video['date'] ?? '')
            ]);
        }

        $insertMusic = $pdo->prepare(
            'INSERT INTO music_tracks (id, file, title, artist, cover_path, uploader_id, uploader_username, likes_count, date_label) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($data['music'] as $music) {
            if (!is_array($music)) continue;
            $id = (string)($music['id'] ?? '');
            $file = (string)($music['file'] ?? '');
            if ($id === '' || $file === '') throw new RuntimeException('یک موزیک شناسه یا نام فایل ندارد.');
            $uploaderName = (string)($music['uploader'] ?? '');
            $insertMusic->execute([
                $id, $file, (string)($music['title'] ?? ''), (string)($music['artist'] ?? ''),
                (string)($music['cover'] ?? ''), $findUploader($uploaderName),
                $uploaderName !== '' ? $uploaderName : null,
                max(0, (int)($music['likes'] ?? 0)), (string)($music['date'] ?? '')
            ]);
        }

        $insertPending = $pdo->prepare(
            'INSERT INTO pending_videos (id, file, original_name, caption, thumbnail, category_name, subcategory_name, duration, uploader_id, uploader_username, date_label) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($data['pending'] as $video) {
            if (!is_array($video)) continue;
            $id = (string)($video['id'] ?? '');
            $file = (string)($video['file'] ?? '');
            if ($id === '' || $file === '') throw new RuntimeException('یک ویدئوی در انتظار تأیید شناسه یا نام فایل ندارد.');
            $uploaderName = (string)($video['uploader'] ?? '');
            $insertPending->execute([
                $id, $file, (string)($video['name'] ?? $video['original_name'] ?? ''),
                (string)($video['caption'] ?? ''), (string)($video['thumbnail'] ?? ''),
                (string)($video['category'] ?? ''), (string)($video['subcategory'] ?? ''),
                max(0, (int)($video['duration'] ?? 0)), $findUploader($uploaderName),
                $uploaderName !== '' ? $uploaderName : null, (string)($video['date'] ?? '')
            ]);
        }

        // Preserve current and legacy per-user arrays without creating public save counters.
        $insertVideoLike = $pdo->prepare('INSERT IGNORE INTO user_video_likes (user_id, video_ref, video_id) VALUES (?, ?, ?)');
        $insertVideoSave = $pdo->prepare('INSERT IGNORE INTO user_video_saves (user_id, video_ref, video_id) VALUES (?, ?, ?)');
        $insertMusicLike = $pdo->prepare('INSERT IGNORE INTO user_music_likes (user_id, music_ref, music_id) VALUES (?, ?, ?)');
        $insertMusicSave = $pdo->prepare('INSERT IGNORE INTO user_music_saves (user_id, music_ref, music_id) VALUES (?, ?, ?)');
        foreach ($data['users'] as $user) {
            if (!is_array($user)) continue;
            $uid = (int)($user['id'] ?? 0);
            if ($uid <= 0) continue;
            $videoLikes = array_unique(array_merge((array)($user['liked_videos'] ?? []), (array)($user['liked'] ?? [])));
            $videoSaves = array_unique(array_merge((array)($user['saved_videos'] ?? []), (array)($user['saved'] ?? [])));
            foreach ($videoLikes as $ref) {
                $ref = (string)$ref; if ($ref === '') continue;
                $resolved = $videoByRef[$ref]['id'] ?? null;
                $insertVideoLike->execute([$uid, $ref, $resolved]);
            }
            foreach ($videoSaves as $ref) {
                $ref = (string)$ref; if ($ref === '') continue;
                $resolved = $videoByRef[$ref]['id'] ?? null;
                $insertVideoSave->execute([$uid, $ref, $resolved]);
            }
            foreach (array_unique((array)($user['liked_music'] ?? [])) as $ref) {
                $ref = (string)$ref; if ($ref === '') continue;
                $resolved = $musicByRef[$ref]['id'] ?? null;
                $insertMusicLike->execute([$uid, $ref, $resolved]);
            }
            foreach (array_unique((array)($user['saved_music'] ?? [])) as $ref) {
                $ref = (string)$ref; if ($ref === '') continue;
                $resolved = $musicByRef[$ref]['id'] ?? null;
                $insertMusicSave->execute([$uid, $ref, $resolved]);
            }
        }

        // Support both flat and older grouped comment formats; keep orphaned references.
        $insertComment = $pdo->prepare(
            'INSERT INTO comments (video_ref, video_id, video_file, user_id, legacy_user_id, username, content, date_label, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach (collectComments($data['comments']) as $comment) {
            $ref = (string)($comment['video_id'] ?? $comment['_group_video_ref'] ?? '');
            $resolvedVideoId = $videoByRef[$ref]['id'] ?? null;
            $resolvedFile = $videoByRef[$ref]['file'] ?? null;
            $rawUserId = isset($comment['user_id']) && is_numeric($comment['user_id']) ? (int)$comment['user_id'] : null;
            $knownUserId = ($rawUserId !== null && isset($userIds[(string)$rawUserId])) ? $rawUserId : null;
            $legacyUserId = ($rawUserId !== null && $knownUserId === null) ? $rawUserId : null;
            $text = (string)($comment['text'] ?? $comment['comment'] ?? $comment['content'] ?? '');
            $username = (string)($comment['username'] ?? $comment['user'] ?? 'User');
            $dateLabel = (string)($comment['date'] ?? '');
            $createdAt = parseDateTimeOrNull($dateLabel, true);
            $insertComment->execute([$ref, $resolvedVideoId, $resolvedFile, $knownUserId, $legacyUserId, $username, $text, $dateLabel, $createdAt]);
        }

        $migration = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
        $migration->execute(['json_import_v1']);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

$error = '';
$success = '';
$preview = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf'] ?? '');
    if (!hash_equals($csrf, $postedToken)) {
        $error = 'درخواست معتبر نیست. صفحه را تازه‌سازی کن و دوباره امتحان کن.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'preview') {
                $host = trim((string)($_POST['db_host'] ?? '127.0.0.1'));
                $port = (int)($_POST['db_port'] ?? 3306);
                $dbname = trim((string)($_POST['db_name'] ?? 'soundtube'));
                $dbuser = (string)($_POST['db_user'] ?? 'root');
                $dbpass = (string)($_POST['db_pass'] ?? '');
                if ($host === '' || $port < 1 || $port > 65535 || $dbname !== 'soundtube' || $dbuser === '') {
                    throw new RuntimeException('مقادیر اتصال درست نیستند. نام دیتابیس باید soundtube باشد.');
                }
                $pdo = connectDb($host, $port, $dbname, $dbuser, $dbpass);
                $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
                foreach ($requiredTables as $table) {
                    if (!in_array($table, $tables, true)) throw new RuntimeException("جدول {$table} پیدا نشد. ابتدا فایل ساختار دیتابیس را وارد کن.");
                }
                $json = sourceData();
                ensureNoExistingImportedData($pdo, $requiredTables);
                $_SESSION['soundtube_migration_db'] = [
                    'host' => $host, 'port' => $port, 'dbname' => $dbname,
                    'user' => $dbuser, 'pass' => $dbpass
                ];
                $preview = [
                    'users' => count($json['users']),
                    'videos' => count($json['videos']),
                    'music' => count($json['music']),
                    'categories' => categoryCountRecursive($json['categories']),
                    'pending' => count($json['pending']),
                    'comments' => count(collectComments($json['comments']))
                ];
            } elseif ($action === 'import') {
                if (empty($_SESSION['soundtube_migration_db'])) throw new RuntimeException('اطلاعات اتصال منقضی شده است؛ دوباره مرحله بررسی را انجام بده.');
                $db = $_SESSION['soundtube_migration_db'];
                $pdo = connectDb($db['host'], $db['port'], $db['dbname'], $db['user'], $db['pass']);
                foreach ($requiredTables as $table) {
                    $exists = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table))->fetchColumn();
                    if (!$exists) throw new RuntimeException("جدول {$table} پیدا نشد.");
                }
                $json = sourceData();
                importAll($pdo, $json, $requiredTables);
                unset($_SESSION['soundtube_migration_db']);
                $success = 'انتقال اطلاعات با موفقیت انجام شد. فایل‌های JSON و پوشه‌های رسانه‌ای تغییر نکردند.';
            } else {
                throw new RuntimeException('عملیات ناشناخته است.');
            }
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>انتقال اطلاعات Soundtube</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:24px;background:#101116;color:#f4f4f5;font-family:Tahoma,Arial,sans-serif;line-height:1.9}.wrap{max-width:760px;margin:20px auto}.card{background:#1b1d25;border:1px solid #343744;border-radius:18px;padding:24px;margin-bottom:16px}h1{font-size:23px;margin:0 0 12px;color:#fff}h2{font-size:18px;margin:0 0 12px}.muted{color:#b5bac8;font-size:14px}.warning{background:#3a2a12;border:1px solid #80602d;color:#ffe0a6;padding:12px;border-radius:12px}.error{background:#421e25;border:1px solid #8e3a49;padding:12px;border-radius:12px;color:#ffd2d8}.success{background:#153b2a;border:1px solid #28784e;padding:12px;border-radius:12px;color:#c9ffe0}.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}label{display:block;font-size:13px;color:#d4d7e0;margin-bottom:5px}input{width:100%;height:46px;border:1px solid #454958;border-radius:10px;background:#101218;color:#fff;padding:0 12px;font-size:15px}button{width:100%;min-height:50px;border:0;border-radius:11px;background:#2878e5;color:#fff;font-size:15px;font-weight:bold;margin-top:18px;cursor:pointer}.secondary{background:#15945b}table{width:100%;border-collapse:collapse}td{padding:8px;border-bottom:1px solid #383b46}td:last-child{font-weight:bold;text-align:left}.note{font-size:13px;color:#bec3ce}@media(max-width:550px){body{padding:12px}.card{padding:18px}.grid{grid-template-columns:1fr}h1{font-size:20px}}
</style>
</head>
<body>
<div class="wrap">
<div class="card">
<h1>انتقال اطلاعات Soundtube به MySQL</h1>
<p class="muted">این ابزار را در ریشه پوشه Soundtube و کنار فایل‌های JSON قرار بده و فقط با آدرس localhost اجرا کن. این ابزار فایل‌های JSON و رسانه‌ها را تغییر نمی‌دهد.</p>
<div class="warning">قبل از انتقال: مطمئن شو دیتابیس soundtube همان دیتابیسی است که ۱۳ جدولش را همین الان ساختی. این ابزار فقط دیتابیس خالی را می‌پذیرد و روی جدول‌های دارای اطلاعات چیزی نمی‌نویسد.</div>
</div>
<?php if ($error !== ''): ?><div class="card error"><?=h($error)?></div><?php endif; ?>
<?php if ($success !== ''): ?><div class="card success"><h2>انجام شد</h2><?=h($success)?><p class="note">حالا این فایل migrate_json_to_mysql.php را از پوشه Soundtube حذف کن. فایل‌های JSON را فعلاً نگه دار.</p></div><?php endif; ?>
<?php if ($preview !== null): ?>
<div class="card">
<h2>پیش‌نمایش اطلاعات آماده انتقال</h2>
<table>
<tr><td>حساب‌های کاربری</td><td><?=h($preview['users'])?></td></tr>
<tr><td>ویدئوهای تأییدشده</td><td><?=h($preview['videos'])?></td></tr>
<tr><td>موزیک‌ها</td><td><?=h($preview['music'])?></td></tr>
<tr><td>دسته‌بندی‌ها و زیردسته‌ها</td><td><?=h($preview['categories'])?></td></tr>
<tr><td>ویدئوهای در انتظار تأیید</td><td><?=h($preview['pending'])?></td></tr>
<tr><td>نظرات</td><td><?=h($preview['comments'])?></td></tr>
</table>
<p class="note">رمزهای عبور فعلی بدون تغییر منتقل می‌شوند. توکن‌های ورود به شکل هش‌شده ذخیره می‌شوند. مسیر عکس پروفایل، کاورها، تامنیل‌ها و فایل‌های رسانه‌ای عیناً حفظ می‌شود. هیچ شمارنده عمومی برای ذخیره‌ها یا نظرات ساخته نمی‌شود.</p>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($csrf)?>">
<input type="hidden" name="action" value="import">
<button class="secondary" type="submit">تأیید و انتقال اطلاعات به MySQL</button>
</form>
</div>
<?php elseif ($success === ''): ?>
<div class="card">
<h2>مرحله اول: بررسی اتصال و فایل‌ها</h2>
<form method="post">
<input type="hidden" name="csrf" value="<?=h($csrf)?>">
<input type="hidden" name="action" value="preview">
<div class="grid">
<div><label for="db_host">میزبان دیتابیس</label><input id="db_host" name="db_host" value="127.0.0.1" required></div>
<div><label for="db_port">درگاه</label><input id="db_port" name="db_port" type="number" value="3306" required></div>
<div><label for="db_name">نام دیتابیس</label><input id="db_name" name="db_name" value="soundtube" required></div>
<div><label for="db_user">نام کاربری MySQL</label><input id="db_user" name="db_user" value="root" required></div>
<div style="grid-column:1/-1"><label for="db_pass">رمز عبور MySQL (اگر نداری خالی بگذار)</label><input id="db_pass" name="db_pass" type="password" autocomplete="off"></div>
</div>
<button type="submit">بررسی اتصال و نمایش پیش‌نمایش</button>
</form>
<p class="note">این اطلاعات فقط موقتاً در نشست همین مرورگر نگهداری می‌شود و در فایل ذخیره نمی‌شود. اگر برای ورود به phpMyAdmin رمز داری، همان رمز را وارد کن.</p>
</div>
<?php endif; ?>
</div>
</body>
</html>
