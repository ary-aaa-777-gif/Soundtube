
<?php
require_once __DIR__ . '/auth.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

function st_comment_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function st_comment_initial(string $name): string {
    return function_exists('mb_substr')
        ? (string)mb_substr($name, 0, 1, 'UTF-8')
        : substr($name, 0, 1);
}

$ref = trim((string)($_GET['id'] ?? ''));

if ($ref === '' || strlen($ref) > 255 || strpos($ref, "\0") !== false) {
    http_response_code(400);
    exit('Invalid video reference.');
}

try {
    $videoStmt = $pdo->prepare(
        'SELECT id, file, caption
         FROM videos
         WHERE id = ? OR file = ?
         LIMIT 1'
    );

    $videoStmt->execute([$ref, $ref]);
    $video = $videoStmt->fetch(PDO::FETCH_ASSOC);

    if (!$video) {
        http_response_code(404);
        exit('Video not found.');
    }
} catch (Throwable $e) {
    error_log('[SoundTube Comments] Video lookup: ' . $e->getMessage());
    http_response_code(500);
    exit('Could not load this video.');
}

$videoId = (string)$video['id'];
$videoFile = (string)$video['file'];

$userId = $isLoggedIn ? (int)$currentUser['id'] : 0;
$isAdmin = $isLoggedIn && (($currentUser['role'] ?? '') === 'admin');

if (empty($_SESSION['soundtube_comment_csrf'])) {
    $_SESSION['soundtube_comment_csrf'] = bin2hex(random_bytes(32));
}

$csrf = (string)$_SESSION['soundtube_comment_csrf'];
$error = '';
$success = '';

/* =========================
   ADD / DELETE COMMENTS
========================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $postedToken = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($csrf, $postedToken)) {

        $error = 'Your session expired. Refresh the page and try again.';

    } elseif (!$isLoggedIn) {

        $error = 'Please log in to continue.';

    } else {

        $action = (string)($_POST['action'] ?? '');

        if ($action === 'add') {

            $content = trim((string)($_POST['comment'] ?? ''));

            $length = function_exists('mb_strlen')
                ? mb_strlen($content, 'UTF-8')
                : strlen($content);

            if ($content === '') {

                $error = 'Comment cannot be empty.';

            } elseif ($length > 2000) {

                $error = 'Comment is too long. Maximum 2000 characters.';

            } else {

                try {

                    $insert = $pdo->prepare(
                        'INSERT INTO comments
                        (
                            video_ref,
                            video_id,
                            video_file,
                            user_id,
                            legacy_user_id,
                            username,
                            content,
                            date_label,
                            created_at
                        )
                        VALUES (?, ?, ?, ?, NULL, ?, ?, ?, NOW())'
                    );

                    $username = trim(
                        (string)($currentUser['username'] ?? 'User')
                    ) ?: 'User';

                    $insert->execute([
                        $videoId,
                        $videoId,
                        $videoFile,
                        $userId,
                        $username,
                        $content,
                        date('d M Y H:i')
                    ]);

                    header(
                        'Location: comments.php?id=' .
                        rawurlencode($videoId) .
                        '&success=1#comment-latest',
                        true,
                        303
                    );

                    exit;

                } catch (Throwable $e) {

                    error_log('[SoundTube Comments] Insert: ' . $e->getMessage());

                    $error = 'Could not save your comment. Please try again.';
                }
            }

        } elseif ($action === 'delete') {

            $commentId = filter_var(
                $_POST['comment_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$commentId || $commentId < 1) {

                $error = 'Invalid comment.';

            } else {

                try {

                    if ($isAdmin) {

                        $delete = $pdo->prepare(
                            'DELETE FROM comments
                             WHERE id = ?
                             AND (
                                video_id = ?
                                OR video_ref = ?
                                OR video_file = ?
                             )'
                        );

                        $delete->execute([
                            $commentId,
                            $videoId,
                            $videoId,
                            $videoFile
                        ]);

                    } else {

                        $delete = $pdo->prepare(
                            'DELETE FROM comments
                             WHERE id = ?
                             AND user_id = ?
                             AND (
                                video_id = ?
                                OR video_ref = ?
                                OR video_file = ?
                             )'
                        );

                        $delete->execute([
                            $commentId,
                            $userId,
                            $videoId,
                            $videoId,
                            $videoFile
                        ]);
                    }

                    if ($delete->rowCount() > 0) {

                        header(
                            'Location: comments.php?id=' .
                            rawurlencode($videoId) .
                            '&deleted=1#comment-latest',
                            true,
                            303
                        );

                        exit;
                    }

                    $error = 'You cannot delete this comment.';

                } catch (Throwable $e) {

                    error_log('[SoundTube Comments] Delete: ' . $e->getMessage());

                    $error = 'Could not delete the comment.';
                }
            }

        } else {

            $error = 'Invalid request.';
        }
    }
}

/* =========================
   LOAD COMMENTS
========================= */

try {

    $list = $pdo->prepare(
        'SELECT
            c.id,
            c.user_id,
            c.legacy_user_id,
            c.username AS saved_username,
            c.content,
            c.date_label,
            c.created_at,

            COALESCE(
                NULLIF(u.username, \'\'),
                NULLIF(c.username, \'\'),
                \'User\'
            ) AS display_username,

            u.profile_image

         FROM comments c

         LEFT JOIN users u
            ON u.id = COALESCE(c.user_id, c.legacy_user_id)

         WHERE
            c.video_id = ?
            OR c.video_ref = ?
            OR c.video_ref = ?
            OR c.video_file = ?

         ORDER BY c.id DESC'
    );

    $list->execute([
        $videoId,
        $videoId,
        $videoFile,
        $videoFile
    ]);

    $comments = $list->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('[SoundTube Comments] List: ' . $e->getMessage());

    http_response_code(500);
    exit('Could not load comments.');
}

/* =========================
   PAGE SETTINGS
========================= */

$theme = (string)($_COOKIE['theme'] ?? 'dark');

if (!in_array($theme, ['dark', 'red', 'blue', 'purple', 'light'], true)) {
    $theme = 'dark';
}

if (isset($_GET['success'])) {
    $success = 'Your comment was published successfully.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Comment deleted successfully.';
}

$caption = trim((string)($video['caption'] ?? ''));

?>

<!doctype html>
<html lang="en" dir="ltr">

<head>

<meta charset="utf-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1, viewport-fit=cover">

<meta name="theme-color" content="#101014">

<title>Comments | SoundTube</title>

<link rel="stylesheet" href="style.css">

<style>

#st-comments {
    --bg:#0b0b10;
    --card:rgba(25,25,34,.88);
    --card2:#171720;
    --text:#f7f5fb;
    --muted:#a19caf;
    --line:rgba(255,255,255,.09);
    --accent:#a855f7;

    min-height:100vh;
    padding:22px 14px 42px;
    background:var(--bg);
    color:var(--text);
    font-family:Arial,Helvetica,sans-serif;
}

#st-comments.light {
    --bg:#f4f3f8;
    --card:rgba(255,255,255,.92);
    --card2:#fff;
    --text:#211d29;
    --muted:#777181;
    --line:rgba(25,15,40,.12);
}

#st-comments.red { --accent:#e50914; }
#st-comments.blue { --accent:#2786ff; }
#st-comments.purple { --accent:#a855f7; }

#st-comments * {
    box-sizing:border-box;
}

.st-wrap {
    max-width:760px;
    width:100%;
    margin:auto;
}

.st-top {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    padding:8px 2px 18px;
    border-bottom:1px solid var(--line);
    margin-bottom:20px;
}

.st-title {
    display:flex;
    align-items:center;
    gap:12px;
    min-width:0;
}

.st-icon {
    width:47px;
    height:47px;
    display:grid;
    place-items:center;
    flex:none;
    border-radius:16px;
    background:color-mix(in srgb,var(--accent) 18%,transparent);
    font-size:23px;
}

.st-title h1 {
    margin:0;
    color:var(--text);
    font-size:23px;
}

.st-sub {
    margin:5px 0 0;
    color:var(--muted);
    font-size:12px;
    overflow-wrap:anywhere;
}

.st-count {
    padding:8px 12px;
    border:1px solid var(--line);
    border-radius:30px;
    background:var(--card);
    color:var(--muted);
    font-size:12px;
    white-space:nowrap;
}

.st-alert {
    padding:13px 15px;
    border-radius:13px;
    margin-bottom:14px;
    font-size:13px;
}

.st-alert.ok {
    background:rgba(34,197,94,.1);
    border:1px solid rgba(34,197,94,.2);
    color:#4ade80;
}

.st-alert.err {
    background:rgba(239,68,68,.1);
    border:1px solid rgba(239,68,68,.2);
    color:#ff8585;
}

.st-list {
    display:flex;
    flex-direction:column;
    gap:12px;
}

.st-card,
.st-form,
.st-empty {
    background:var(--card);
    border:1px solid var(--line);
    border-radius:19px;
    backdrop-filter:blur(18px);
    -webkit-backdrop-filter:blur(18px);
    box-shadow:0 10px 28px rgba(0,0,0,.08);
}

.st-card {
    padding:17px;
}

.st-author {
    display:flex;
    align-items:center;
    gap:11px;
}

.st-avatar {
    width:44px;
    height:44px;
    flex:none;
    display:grid;
    place-items:center;
    overflow:hidden;
    border-radius:50%;
    background:color-mix(in srgb,var(--accent) 18%,var(--card2));
    color:var(--accent);
    font-weight:800;
}

.st-avatar img {
    width:100%;
    height:100%;
    object-fit:cover;
}

.st-user {
    min-width:0;
    flex:1;
}

.st-name {
    display:block;
    color:var(--text);
    font-size:14px;
    font-weight:700;
    overflow-wrap:anywhere;
}

.st-date {
    display:block;
    margin-top:4px;
    color:var(--muted);
    font-size:11px;
}

.st-body {
    margin:13px 0 0;
    color:var(--text);
    font-size:14px;
    line-height:1.9;
    white-space:pre-wrap;
    overflow-wrap:anywhere;
}

.st-delete {
    margin-top:11px;
    padding:8px 11px;
    border:1px solid rgba(239,68,68,.2);
    border-radius:10px;
    background:rgba(239,68,68,.08);
    color:#ff7777;
    font-size:12px;
    cursor:pointer;
}

.st-empty {
    padding:38px 18px;
    text-align:center;
}

.st-empty .emoji {
    font-size:36px;
}

.st-empty h2 {
    margin:10px 0 7px;
    font-size:17px;
    color:var(--text);
}

.st-empty p {
    margin:0;
    color:var(--muted);
    font-size:13px;
}

.st-form {
    margin-top:20px;
    padding:17px;
}

.st-form h2 {
    margin:0 0 13px;
    color:var(--text);
    font-size:16px;
}

.st-form textarea {
    display:block;
    width:100%;
    min-height:112px;
    padding:14px;
    border:1px solid var(--line);
    border-radius:13px;
    background:var(--card2);
    color:var(--text);
    font:inherit;
    font-size:15px;
    line-height:1.8;
    resize:vertical;
    outline:none;
}

.st-form textarea:focus {
    border-color:var(--accent);
    box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 16%,transparent);
}

.st-form-foot {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    margin-top:12px;
}

.st-hint {
    color:var(--muted);
    font-size:11px;
}

.st-send,
.st-back {
    min-height:45px;
    padding:0 18px;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    border:0;
    border-radius:12px;
    background:linear-gradient(110deg,var(--accent),#7135b9);
    color:#fff;
    font-size:13px;
    font-weight:700;
    text-decoration:none;
    cursor:pointer;
}

.st-login {
    margin-top:18px;
    padding:18px;
    border:1px solid var(--line);
    border-radius:15px;
    background:var(--card);
    text-align:center;
    color:var(--muted);
}

.st-back-wrap {
    margin-top:18px;
}

.st-back {
    width:100%;
    background:var(--card2);
    border:1px solid var(--line);
    color:var(--text);
}

@media(max-width:600px) {

    #st-comments {
        padding:13px 11px 30px;
    }

    .st-title h1 {
        font-size:20px;
    }

    .st-card,
    .st-form {
        padding:14px;
    }

    .st-form textarea {
        font-size:16px;
        min-height:105px;
    }

    .st-send {
        min-height:48px;
    }
}

@media(prefers-reduced-motion:reduce) {
    #st-comments * {
        scroll-behavior:auto!important;
        transition:none!important;
    }
}

</style>

</head>

<body>

<main id="st-comments" class="<?= st_comment_h($theme) ?>">

<div class="st-wrap">

<header class="st-top">

    <div class="st-title">

        <div class="st-icon">💬</div>

        <div>
            <h1>Comments</h1>

            <?php if ($caption !== ''): ?>
                <p class="st-sub"><?= st_comment_h($caption) ?></p>
            <?php endif; ?>
        </div>

    </div>

    <span class="st-count">
        <?= count($comments) ?> Comments
    </span>

</header>

<?php if ($success !== ''): ?>
    <div class="st-alert ok"><?= st_comment_h($success) ?></div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="st-alert err"><?= st_comment_h($error) ?></div>
<?php endif; ?>

<section class="st-list" id="comment-latest">

<?php if (!$comments): ?>

    <div class="st-empty">
        <div class="emoji">💬</div>
        <h2>No comments yet</h2>
        <p>Be the first to share your thoughts.</p>
    </div>

<?php else: ?>

    <?php foreach ($comments as $comment):

        $name = trim((string)(
            $comment['display_username']
            ?? $comment['saved_username']
            ?? 'User'
        )) ?: 'User';

        $profile = trim((string)($comment['profile_image'] ?? ''));

        if (
            $profile !== '' &&
            (
                strpos($profile, 'uploads/profile/') !== 0 ||
                strpos($profile, '..') !== false
            )
        ) {
            $profile = '';
        }

        $date = trim((string)($comment['date_label'] ?? ''));

        if ($date === '' && !empty($comment['created_at'])) {
            $ts = strtotime((string)$comment['created_at']);

            if ($ts !== false) {
                $date = date('d M Y H:i', $ts);
            }
        }

        $owner = (int)(
            $comment['user_id']
            ?? $comment['legacy_user_id']
            ?? 0
        );

        $canDelete = $isLoggedIn &&
            (
                $isAdmin ||
                ($owner > 0 && $owner === $userId)
            );

    ?>

    <article class="st-card">

        <div class="st-author">

            <div class="st-avatar">

                <?php if ($profile !== ''): ?>

                    <img
                        src="<?= st_comment_h($profile) ?>"
                        alt=""
                        loading="lazy"
                        onload="this.nextElementSibling.style.display='none';"
                        onerror="this.remove();"
                    >

                <?php endif; ?>

                <span>
                    <?= st_comment_h(st_comment_initial($name)) ?>
                </span>

            </div>

            <div class="st-user">

                <span class="st-name">
                    <?= st_comment_h($name) ?>
                </span>

                <span class="st-date">
                    <?= st_comment_h($date) ?>
                </span>

            </div>

        </div>

        <p class="st-body">
            <?= st_comment_h($comment['content'] ?? '') ?>
        </p>

        <?php if ($canDelete): ?>

            <form method="post"
                  onsubmit="return confirm('Delete this comment?')">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= st_comment_h($csrf) ?>">

                <input type="hidden" name="action" value="delete">

                <input type="hidden"
                       name="comment_id"
                       value="<?= (int)$comment['id'] ?>">

                <button class="st-delete" type="submit">
                    Delete comment
                </button>

            </form>

        <?php endif; ?>

    </article>

    <?php endforeach; ?>

<?php endif; ?>

</section>

<?php if ($isLoggedIn): ?>

    <form method="post" class="st-form">

        <h2>Write a comment</h2>

        <input type="hidden"
               name="csrf_token"
               value="<?= st_comment_h($csrf) ?>">

        <input type="hidden" name="action" value="add">

        <textarea
            name="comment"
            maxlength="2000"
            placeholder="Share your thoughts..."
            required
        ></textarea>

        <div class="st-form-foot">

            <span class="st-hint">
                Maximum 2,000 characters
            </span>

            <button class="st-send" type="submit">
                Send Comment
            </button>

        </div>

    </form>

<?php else: ?>

    <div class="st-login">
        Log in to join the conversation.
    </div>

<?php endif; ?>

<div class="st-back-wrap">
    <a class="st-back" href="index.php">
        ← Back to Library
    </a>
</div>

</div>
</main>

</body>
</html>
