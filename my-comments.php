
<?php
require_once __DIR__ . '/auth.php';

if (!$isLoggedIn || empty($currentUser['id'])) {
    header('Location: login.php');
    exit;
}

function st_my_comment_h($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

try {

    $stmt = $pdo->prepare(
        'SELECT
            c.id,
            c.video_id,
            c.video_ref,
            c.video_file,
            c.content,
            c.date_label,
            c.created_at,

            COALESCE(
                NULLIF(v.caption, \'\'),
                NULLIF(v.original_name, \'\'),
                v.file,
                \'Unknown video\'
            ) AS video_title,

            v.id AS resolved_video_id

         FROM comments c

         LEFT JOIN videos v
           ON (
                v.id = c.video_id
                OR v.id = c.video_ref
                OR v.file = c.video_file
           )

         WHERE
            c.user_id = ?
            OR c.legacy_user_id = ?

         ORDER BY c.id DESC'
    );

    $uid = (int)$currentUser['id'];

    $stmt->execute([$uid, $uid]);

    $comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {

    error_log('[SoundTube My Comments] ' . $e->getMessage());

    http_response_code(500);

    exit('Could not load your comments.');
}

$theme = (string)($_COOKIE['theme'] ?? 'dark');

if (!in_array(
    $theme,
    ['dark', 'red', 'blue', 'purple', 'light'],
    true
)) {
    $theme = 'dark';
}

?>

<!doctype html>
<html lang="en" dir="ltr">

<head>

<meta charset="utf-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1, viewport-fit=cover">

<title>My Comments | SoundTube</title>

<link rel="stylesheet" href="style.css">

<style>

#my-comments {
    --bg:#0c0b11;
    --panel:rgba(29,24,38,.88);
    --text:#f8f5fc;
    --muted:#aaa2b5;
    --line:rgba(255,255,255,.09);
    --accent:#a855f7;

    min-height:100vh;
    padding:22px 14px 40px;
    background:var(--bg);
    color:var(--text);
    font-family:Arial,Helvetica,sans-serif;
}

#my-comments.light {
    --bg:#f4f2f7;
    --panel:rgba(255,255,255,.94);
    --text:#211b29;
    --muted:#777080;
    --line:rgba(25,15,40,.12);
}

#my-comments.red { --accent:#e50914; }
#my-comments.blue { --accent:#2786ff; }
#my-comments.purple { --accent:#a855f7; }

#my-comments * {
    box-sizing:border-box;
}

.mc-wrap {
    max-width:790px;
    width:100%;
    margin:auto;
}

.mc-head {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:20px;
    padding:8px 2px 18px;
    border-bottom:1px solid var(--line);
}

.mc-heading {
    display:flex;
    align-items:center;
    gap:12px;
    min-width:0;
}

.mc-icon {
    width:48px;
    height:48px;
    display:grid;
    place-items:center;
    flex:none;
    border-radius:16px;
    background:color-mix(in srgb,var(--accent) 18%,transparent);
    font-size:23px;
}

.mc-heading h1 {
    margin:0;
    color:var(--text);
    font-size:23px;
}

.mc-heading p {
    margin:5px 0 0;
    color:var(--muted);
    font-size:12px;
}

.mc-total {
    padding:8px 12px;
    border:1px solid var(--line);
    border-radius:30px;
    color:var(--muted);
    font-size:12px;
    white-space:nowrap;
}

.mc-list {
    display:grid;
    gap:12px;
}

.mc-card {
    padding:17px;
    border:1px solid var(--line);
    border-radius:19px;
    background:var(--panel);
    backdrop-filter:blur(18px);
    -webkit-backdrop-filter:blur(18px);
    box-shadow:0 10px 26px rgba(0,0,0,.08);
}

.mc-video {
    display:flex;
    align-items:center;
    gap:9px;
    color:var(--accent);
    font-size:14px;
    font-weight:750;
    overflow-wrap:anywhere;
}

.mc-text {
    margin:13px 0;
    color:var(--text);
    font-size:14px;
    line-height:1.9;
    white-space:pre-wrap;
    overflow-wrap:anywhere;
}

.mc-meta {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:10px;
    color:var(--muted);
    font-size:11px;
}

.mc-open {
    color:var(--accent);
    text-decoration:none;
    font-weight:700;
}

.mc-empty {
    padding:42px 18px;
    text-align:center;
    border:1px dashed var(--line);
    border-radius:19px;
    background:var(--panel);
}

.mc-empty .emoji {
    font-size:38px;
}

.mc-empty h2 {
    margin:10px 0 7px;
    font-size:17px;
}

.mc-empty p {
    margin:0;
    color:var(--muted);
    font-size:13px;
}

.mc-back {
    display:flex;
    align-items:center;
    justify-content:center;
    min-height:48px;
    margin-top:18px;
    border:1px solid var(--line);
    border-radius:14px;
    background:var(--panel);
    color:var(--text);
    text-decoration:none;
    font-weight:700;
}

@media(max-width:600px) {

    #my-comments {
        padding:14px 11px 30px;
    }

    .mc-heading h1 {
        font-size:20px;
    }

    .mc-card {
        padding:15px;
    }

    .mc-text {
        font-size:14px;
    }

    .mc-meta {
        align-items:flex-start;
        flex-direction:column;
        gap:8px;
    }
}

</style>

</head>

<body>

<main id="my-comments" class="<?= st_my_comment_h($theme) ?>">

<div class="mc-wrap">

<header class="mc-head">

    <div class="mc-heading">

        <div class="mc-icon">💬</div>

        <div>
            <h1>My Comments</h1>
            <p>Your conversations across SoundTube</p>
        </div>

    </div>

    <span class="mc-total">
        <?= count($comments) ?> comments
    </span>

</header>

<section class="mc-list">

<?php if (!$comments): ?>

    <div class="mc-empty">

        <div class="emoji">💭</div>

        <h2>No comments yet</h2>

        <p>
            Comments you post on videos will appear here.
        </p>

    </div>

<?php else: ?>

    <?php foreach ($comments as $comment):

        $title = trim(
            (string)($comment['video_title'] ?? 'Unknown video')
        );

        $date = trim(
            (string)($comment['date_label'] ?? '')
        );

        if ($date === '' && !empty($comment['created_at'])) {

            $ts = strtotime(
                (string)$comment['created_at']
            );

            if ($ts !== false) {
                $date = date('d M Y H:i', $ts);
            }
        }

        $videoRef = (string)(
            $comment['resolved_video_id']
            ?? $comment['video_id']
            ?? $comment['video_ref']
            ?? $comment['video_file']
            ?? ''
        );

    ?>

    <article class="mc-card">

        <div class="mc-video">
            <span>▶</span>
            <span><?= st_my_comment_h($title) ?></span>
        </div>

        <p class="mc-text">
            <?= st_my_comment_h($comment['content'] ?? '') ?>
        </p>

        <div class="mc-meta">

            <span>
                📅 <?= st_my_comment_h($date) ?>
            </span>

            <?php if ($videoRef !== ''): ?>

                <a
                    class="mc-open"
                    href="comments.php?id=<?= rawurlencode($videoRef) ?>"
                >
                    View discussion →
                </a>

            <?php endif; ?>

        </div>

    </article>

    <?php endforeach; ?>

<?php endif; ?>

</section>

<a class="mc-back" href="panel.php">
    ← Back to Panel
</a>

</div>
</main>
<?php include __DIR__ . "/panel-player.php"; ?>
</body>
</html>
