
<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('Database connection unavailable.');
}

function comment_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function comment_initial(string $name): string {
    if (function_exists('mb_substr')) {
        return (string)mb_substr($name, 0, 1, 'UTF-8');
    }
    return substr($name, 0, 1);
}

$videoRef = trim((string)($_GET['id'] ?? ''));

if ($videoRef === '' || strlen($videoRef) > 255) {
    http_response_code(400);
    exit('Invalid video reference.');
}

/* Find video by ID or filename */
$videoQuery = $pdo->prepare(
    'SELECT id, file, caption
     FROM videos
     WHERE id = ? OR file = ?
     LIMIT 1'
);
$videoQuery->execute([$videoRef, $videoRef]);
$video = $videoQuery->fetch(PDO::FETCH_ASSOC);

if (!$video) {
    http_response_code(404);
    exit('Video not found.');
}

$videoId = (string)$video['id'];
$videoFile = (string)$video['file'];

if (empty($_SESSION['soundtube_comment_csrf'])) {
    $_SESSION['soundtube_comment_csrf'] = bin2hex(random_bytes(32));
}

$csrf = (string)$_SESSION['soundtube_comment_csrf'];
$error = '';
$success = '';

$isLoggedIn = !empty($currentUser['id']);
$currentUserId = $isLoggedIn ? (int)$currentUser['id'] : 0;
$isAdmin = $isLoggedIn && (($currentUser['role'] ?? '') === 'admin');

/* Handle adding and deleting comments */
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

                $username = trim((string)($currentUser['username'] ?? 'User'));

                if ($username === '') {
                    $username = 'User';
                }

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

                    $insert->execute([
                        $videoId,
                        $videoId,
                        $videoFile,
                        $currentUserId,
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
                    error_log('[SoundTube Comments] Add error: ' . $e->getMessage());
                    $error = 'Could not save your comment. Please try again.';
                }
            }

        } elseif ($action === 'delete') {

            $commentId = (int)($_POST['comment_id'] ?? 0);

            if ($commentId <= 0) {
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
                            $currentUserId,
                            $videoId,
                            $videoId,
                            $videoFile
                        ]);
                    }

                    if ($delete->rowCount() > 0) {
                        header(
                            'Location: comments.php?id=' .
                            rawurlencode($videoId) .
                            '&deleted=1',
                            true,
                            303
                        );
                        exit;
                    }

                    $error = 'You cannot delete this comment.';

                } catch (Throwable $e) {
                    error_log('[SoundTube Comments] Delete error: ' . $e->getMessage());
                    $error = 'Could not delete the comment.';
                }
            }
        }
    }
}

/* Load comments with current account information */
try {
    $query = $pdo->prepare(
        'SELECT
            c.id,
            c.user_id,
            c.legacy_user_id,
            c.username AS saved_username,
            c.content,
            c.date_label,
            c.created_at,
            COALESCE(NULLIF(u.username, \'\'), c.username) AS display_username,
            u.profile_image
        FROM comments c
        LEFT JOIN users u
            ON u.id = COALESCE(c.user_id, c.legacy_user_id)
        WHERE
            c.video_ref = ?
            OR c.video_ref = ?
            OR c.video_id = ?
            OR c.video_file = ?
        ORDER BY c.id DESC'
    );

    $query->execute([
        $videoId,
        $videoFile,
        $videoId,
        $videoFile
    ]);

    $comments = $query->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log('[SoundTube Comments] Load error: ' . $e->getMessage());
    http_response_code(500);
    exit('Could not load comments.');
}

$theme = (string)($_COOKIE['theme'] ?? 'dark');

if (!in_array($theme, ['dark', 'red', 'blue', 'purple', 'light'], true)) {
    $theme = 'dark';
}

if (isset($_GET['success'])) {
    $success = 'Your comment was published successfully.';
} elseif (isset($_GET['deleted'])) {
    $success = 'Comment deleted successfully.';
}

$videoCaption = trim((string)($video['caption'] ?? ''));
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#101010">
<title>Comments | SoundTube</title>

<link rel="stylesheet" href="style.css">

<style>
#st-comments {
    --bg:#0b0b0e;
    --panel:#15151a;
    --panel2:#1d1d24;
    --text:#f5f5f7;
    --muted:#92929d;
    --border:rgba(255,255,255,.09);
    --accent:#e50914;
    --input:#101014;

    min-height:100vh;
    padding:22px 14px 45px;
    background:var(--bg);
    color:var(--text);
    font-family:Arial,Helvetica,sans-serif;
}

#st-comments.light {
    --bg:#f4f5f7;
    --panel:#ffffff;
    --panel2:#f0f1f4;
    --text:#19191d;
    --muted:#73737d;
    --border:rgba(0,0,0,.1);
    --input:#fff;
}

#st-comments.blue {--accent:#2786ff;}
#st-comments.purple {--accent:#9b63ff;}
#st-comments.red {--accent:#e50914;}

#st-comments * {
    box-sizing:border-box;
}

.st-wrap {
    max-width:760px;
    width:100%;
    margin:auto;
}

.st-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    padding:8px 2px 20px;
    border-bottom:1px solid var(--border);
    margin-bottom:20px;
}

.st-heading {
    display:flex;
    align-items:center;
    gap:12px;
    min-width:0;
}

.st-heading-icon {
    width:46px;
    height:46px;
    flex:none;
    display:grid;
    place-items:center;
    border-radius:15px;
    background:color-mix(in srgb,var(--accent) 16%,transparent);
    font-size:22px;
}

.st-heading h1 {
    margin:0;
    font-size:23px;
    font-weight:800;
    color:var(--text);
}

.st-video-title {
    color:var(--muted);
    font-size:12px;
    margin:5px 0 0;
    overflow-wrap:anywhere;
}

.st-count {
    flex:none;
    padding:8px 12px;
    border:1px solid var(--border);
    border-radius:30px;
    background:var(--panel);
    color:var(--muted);
    font-size:12px;
}

.st-alert {
    padding:13px 15px;
    border-radius:13px;
    margin-bottom:15px;
    font-size:13px;
}

.st-alert.error {
    background:rgba(239,68,68,.1);
    border:1px solid rgba(239,68,68,.25);
    color:#ff7777;
}

.st-alert.success {
    background:rgba(34,197,94,.1);
    border:1px solid rgba(34,197,94,.2);
    color:#4ade80;
}

.st-list {
    display:flex;
    flex-direction:column;
    gap:12px;
}

.st-comment {
    padding:17px;
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:17px;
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
    background:color-mix(in srgb,var(--accent) 18%,var(--panel2));
    color:var(--accent);
    font-size:16px;
    font-weight:800;
}

.st-avatar img {
    width:100%;
    height:100%;
    display:block;
    object-fit:cover;
}

.st-author-info {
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

.st-delete-form {
    margin-top:12px;
    text-align:right;
}

.st-delete {
    border:0;
    background:transparent;
    color:#ff6868;
    font-size:12px;
    cursor:pointer;
    padding:7px;
}

.st-empty {
    padding:38px 20px;
    text-align:center;
    background:var(--panel);
    border:1px dashed var(--border);
    border-radius:18px;
}

.st-empty-icon {
    font-size:35px;
    margin-bottom:12px;
}

.st-empty h2 {
    margin:0 0 7px;
    color:var(--text);
    font-size:17px;
}

.st-empty p {
    margin:0;
    color:var(--muted);
    font-size:13px;
}

.st-form {
    margin-top:22px;
    padding:18px;
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:18px;
}

.st-form h2 {
    margin:0 0 13px;
    color:var(--text);
    font-size:16px;
}

.st-form textarea {
    width:100%;
    min-height:112px;
    display:block;
    padding:14px;
    border:1px solid var(--border);
    border-radius:13px;
    background:var(--input);
    color:var(--text);
    font-family:inherit;
    font-size:15px;
    line-height:1.8;
    resize:vertical;
    outline:none;
}

.st-form textarea:focus {
    border-color:var(--accent);
    box-shadow:0 0 0 3px color-mix(in srgb,var(--accent) 15%,transparent);
}

.st-form-footer {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-top:12px;
}

.st-hint {
    color:var(--muted);
    font-size:11px;
}

.st-send {
    min-height:46px;
    padding:0 21px;
    border:0;
    border-radius:12px;
    background:var(--accent);
    color:white;
    font-weight:700;
    font-size:14px;
    cursor:pointer;
}

.st-login {
    margin-top:20px;
    padding:18px;
    text-align:center;
    background:var(--panel);
    border:1px solid var(--border);
    border-radius:15px;
    color:var(--muted);
    font-size:14px;
}

.st-back {
    display:flex;
    align-items:center;
    justify-content:center;
    min-height:46px;
    margin-top:18px;
    border:1px solid var(--border);
    border-radius:13px;
    background:var(--panel2);
    color:var(--text);
    text-decoration:none;
    font-weight:700;
}

@media(max-width:600px) {
    #st-comments {
        padding:14px 11px 35px;
    }

    .st-heading h1 {
        font-size:21px;
    }

    .st-comment {
        padding:15px;
    }

    .st-form {
        padding:15px;
    }

    .st-form textarea {
        font-size:16px;
        min-height:105px;
    }

    .st-send {
        min-height:48px;
    }
}
</style>
</head>

<body>

<main id="st-comments" class="<?= comment_h($theme) ?>">
<div class="st-wrap">

<header class="st-header">
    <div class="st-heading">
        <div class="st-heading-icon">💬</div>
        <div>
            <h1>Comments</h1>
            <?php if ($videoCaption !== ''): ?>
                <p class="st-video-title"><?= comment_h($videoCaption) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <span class="st-count"><?= count($comments) ?> Comments</span>
</header>

<?php if ($success !== ''): ?>
    <div class="st-alert success"><?= comment_h($success) ?></div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="st-alert error"><?= comment_h($error) ?></div>
<?php endif; ?>

<section class="st-list" id="comment-latest">

<?php if (!$comments): ?>

    <div class="st-empty">
        <div class="st-empty-icon">💬</div>
        <h2>No comments yet</h2>
        <p>Be the first to share your thoughts.</p>
    </div>

<?php else: ?>

    <?php foreach ($comments as $comment):

        $name = trim((string)(
            $comment['display_username']
            ?? $comment['saved_username']
            ?? 'User'
        ));

        if ($name === '') {
            $name = 'User';
        }

        $profile = trim((string)($comment['profile_image'] ?? ''));

        $date = (string)($comment['date_label'] ?? '');

        if ($date === '' && !empty($comment['created_at'])) {
            $timestamp = strtotime((string)$comment['created_at']);
            if ($timestamp !== false) {
                $date = date('d M Y H:i', $timestamp);
            }
        }

        $commentOwner = (int)($comment['user_id'] ?? 0);
        $canDelete = $isLoggedIn &&
            ($isAdmin || $commentOwner === $currentUserId);
    ?>

    <article class="st-comment">

        <div class="st-author">

            <div class="st-avatar">

                <?php if ($profile !== ''): ?>
                    <img
                        src="<?= comment_h($profile) ?>"
                        alt="<?= comment_h($name) ?>"
                        loading="lazy"
                        onerror="this.style.display='none';"
                    >
                <?php endif; ?>

                <span><?= comment_h(comment_initial($name)) ?></span>

            </div>

            <div class="st-author-info">
                <span class="st-name"><?= comment_h($name) ?></span>
                <span class="st-date"><?= comment_h($date) ?></span>
            </div>

        </div>

        <p class="st-body"><?= comment_h($comment['content'] ?? '') ?></p>

        <?php if ($canDelete): ?>
            <form method="post" class="st-delete-form">
                <input type="hidden" name="csrf_token" value="<?= comment_h($csrf) ?>">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="comment_id" value="<?= (int)$comment['id'] ?>">
                <button type="submit" class="st-delete"
                    onclick="return confirm('Delete this comment?')">
                    Delete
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

    <input type="hidden" name="csrf_token" value="<?= comment_h($csrf) ?>">
    <input type="hidden" name="action" value="add">

    <textarea
        name="comment"
        maxlength="2000"
        placeholder="Share your thoughts..."
        required
    ></textarea>

    <div class="st-form-footer">
        <span class="st-hint">Maximum 2,000 characters</span>
        <button type="submit" class="st-send">Send Comment</button>
    </div>
</form>

<?php else: ?>

<div class="st-login">
    Log in to join the conversation.
</div>

<?php endif; ?>

<a href="index.php" class="st-back">← Back to Library</a>

</div>
</main>

</body>
</html>
