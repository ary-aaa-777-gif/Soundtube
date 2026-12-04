
<?php

require "auth.php";
require "config.php";

/* =========================
   CONFIGURATION
========================= */

$commentsFile = "comments.json";

$videoID = trim($_GET["id"] ?? "");

if ($videoID === "") {
    http_response_code(400);
    exit("Invalid video ID");
}

if (strlen($videoID) > 200) {
    http_response_code(400);
    exit("Invalid video ID");
}

/* =========================
   HELPERS
========================= */

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =========================
   READ COMMENTS
   Supports old and new formats
========================= */

function loadComments($file, $videoID) {

    if (!file_exists($file)) {
        return [];
    }

    $data = json_decode(
        file_get_contents($file),
        true
    );

    if (!is_array($data)) {
        return [];
    }

    // New format: comments grouped by video ID
    if (
        isset($data[$videoID]) &&
        is_array($data[$videoID])
    ) {
        return $data[$videoID];
    }

    // Old format: flat comments array
    $result = [];

    foreach ($data as $comment) {

        if (
            is_array($comment) &&
            isset($comment["video_id"]) &&
            (string)$comment["video_id"] === (string)$videoID
        ) {
            $result[] = $comment;
        }

    }

    return $result;
}

/* =========================
   SAVE COMMENT
========================= */

$errorMessage = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!$currentUser) {

        $errorMessage = "Please login to comment.";

    } else {

        $text = trim($_POST["comment"] ?? "");

        if ($text === "") {

            $errorMessage = "Comment cannot be empty.";

        } elseif (strlen($text) > 10000) {

            $errorMessage = "Comment is too long.";

        } else {

            $handle = fopen($commentsFile, "c+");

            if ($handle && flock($handle, LOCK_EX)) {

                rewind($handle);

                $content = stream_get_contents($handle);

                $data = json_decode($content, true);

                if (!is_array($data)) {
                    $data = [];
                }

                /*
                 * Convert old flat format
                 * into grouped format.
                 */

                if (
                    isset($data[0]) &&
                    is_array($data[0]) &&
                    isset($data[0]["video_id"])
                ) {

                    $oldData = $data;
                    $data = [];

                    foreach ($oldData as $oldComment) {

                        $oldID = $oldComment["video_id"] ?? "";

                        if ($oldID === "") {
                            continue;
                        }

                        if (!isset($data[$oldID])) {
                            $data[$oldID] = [];
                        }

                        $data[$oldID][] = $oldComment;

                    }

                }

                if (!isset($data[$videoID])) {
                    $data[$videoID] = [];
                }

                $data[$videoID][] = [

                    "user" => $currentUser["username"] ?? "Guest",

                    "user_id" => $currentUser["id"] ?? null,

                    "username" => $currentUser["username"] ?? "Guest",

                    "text" => $text,

                    "date" => date("d M Y H:i")

                ];

                $json = json_encode(
                    $data,
                    JSON_PRETTY_PRINT |
                    JSON_UNESCAPED_UNICODE
                );

                $saved = false;

                if ($json !== false) {

                    rewind($handle);

                    if (ftruncate($handle, 0)) {

                        $written = fwrite($handle, $json);

                        if ($written !== false) {

                            fflush($handle);
                            $saved = true;

                        }

                    }

                }

                flock($handle, LOCK_UN);
                fclose($handle);

                if ($saved) {

                    header(
                        "Location: comments.php?id=" .
                        rawurlencode($videoID)
                    );

                    exit;

                } else {

                    $errorMessage = "Could not save your comment.";

                }

            } else {

                if ($handle) {
                    fclose($handle);
                }

                $errorMessage = "Comments are temporarily unavailable.";

            }

        }

    }

}

/* =========================
   GET COMMENTS
========================= */

$comments = loadComments(
    $commentsFile,
    $videoID
);

/* =========================
   THEME
========================= */

$theme = $_COOKIE["theme"] ?? "dark";

$allowedThemes = [
    "dark",
    "red",
    "blue",
    "purple",
    "light"
];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

?>

<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<meta name="theme-color" content="#080808">

<title>Comments</title>

<link rel="stylesheet" href="style.css">

<style>

/* =========================
   COMMENTS PAGE
========================= */

.comments-page {

    width: 100%;
    min-height: 100vh;

    padding: 25px 15px 120px;

    box-sizing: border-box;

}

.comments-wrapper {

    width: 100%;
    max-width: 680px;

    margin: 0 auto;

}

/* HEADER */

.comments-header {

    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 15px;

    margin-bottom: 30px;

}

.comments-header h1 {

    font-size: 27px;

    color: var(--accent);

    margin: 0;

    text-align: left;

}

.comments-count {

    color: var(--muted);

    font-size: 13px;

    background: var(--card);

    border: 1px solid var(--border);

    padding: 8px 13px;

    border-radius: 20px;

}

/* COMMENT LIST */

.comments-list {

    display: flex;

    flex-direction: column;

    gap: 14px;

}

.comment-item {

    width: 100%;

    padding: 18px;

    background: var(--card);

    border: 1px solid var(--border);

    border-radius: 18px;

    box-sizing: border-box;

    overflow-wrap: anywhere;

}

.comment-top {

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 10px;

}

.comment-user {

    color: var(--accent);

    font-weight: bold;

    font-size: 15px;

}

.comment-date {

    color: var(--muted);

    font-size: 11px;

}

.comment-text {

    color: var(--text);

    font-size: 14px;

    line-height: 1.9;

    white-space: pre-wrap;

    overflow-wrap: anywhere;

    margin: 13px 0 0;

}

/* EMPTY STATE */

.empty-comments {

    text-align: center;

    padding: 40px 20px;

    background: var(--card);

    border: 1px solid var(--border);

    border-radius: 20px;

}

.empty-icon {

    font-size: 38px;

    margin-bottom: 12px;

}

.empty-comments p {

    color: var(--muted);

    font-size: 14px;

}

/* FORM */

.comment-form-card {

    margin-top: 30px;

    padding: 20px;

    background: var(--card);

    border: 1px solid var(--border);

    border-radius: 20px;

}

.form-title {

    color: var(--text);

    font-size: 17px;

    font-weight: bold;

    margin: 0 0 17px;

}

.comment-form textarea {

    width: 100%;

    min-height: 115px;

    resize: vertical;

    display: block;

    box-sizing: border-box;

    padding: 15px;

    background: var(--bg);

    border: 1px solid var(--border);

    border-radius: 14px;

    outline: none;

    color: var(--text);

    font-family: inherit;

    font-size: 14px;

    line-height: 1.8;

    transition: border-color .2s;

}

.comment-form textarea:focus {

    border-color: var(--accent);

}

.comment-form textarea::placeholder {

    color: var(--muted);

}

.comment-submit {

    width: 100%;

    height: 48px;

    margin-top: 13px;

    background: var(--accent);

    color: white;

    border: none;

    border-radius: 13px;

    font-size: 15px;

    font-weight: bold;

    cursor: pointer;

    transition: opacity .2s;

}

.comment-submit:active {

    opacity: .8;

}

/* ERROR */

.comment-error {

    padding: 13px;

    margin-bottom: 15px;

    border-radius: 12px;

    background: rgba(239,68,68,.12);

    border: 1px solid rgba(239,68,68,.3);

    color: #ef4444;

    font-size: 13px;

}

/* LOGIN MESSAGE */

.login-message {

    padding: 18px;

    margin-top: 25px;

    background: var(--card);

    border: 1px solid var(--border);

    border-radius: 15px;

    text-align: center;

    color: var(--muted);

}

.login-message a {

    color: var(--accent);

    text-decoration: none;

    font-weight: bold;

}

/* BACK BUTTON */

.comments-back {

    display: flex;

    align-items: center;

    justify-content: center;

    height: 48px;

    margin-top: 20px;

    border-radius: 14px;

    background: var(--card2);

    border: 1px solid var(--border);

    color: var(--text);

    text-decoration: none;

    font-size: 14px;

}

/* MOBILE */

@media(max-width:600px) {

    .comments-page {

        padding: 18px 12px 110px;

    }

    .comments-header {

        margin-bottom: 22px;

    }

    .comments-header h1 {

        font-size: 23px;

    }

    .comment-item {

        padding: 15px;

        border-radius: 16px;

    }

    .comment-form-card {

        padding: 16px;

        margin-top: 22px;

    }

    .comment-form textarea {

        min-height: 105px;

        font-size: 16px;

    }

    .comment-submit {

        height: 50px;

    }

}

</style>

</head>

<body class="<?= e($theme) ?>">

<main class="comments-page">

<div class="comments-wrapper">

    <header class="comments-header">

        <h1>Comments 💬</h1>

        <span class="comments-count">
            <?= count($comments) ?> Comments
        </span>

    </header>

    <?php if ($errorMessage !== ""): ?>

        <div class="comment-error">
            <?= e($errorMessage) ?>
        </div>

    <?php endif; ?>

    <section class="comments-list">

        <?php if (empty($comments)): ?>

            <div class="empty-comments">

                <div class="empty-icon">💬</div>

                <p>No comments yet.</p>

                <p>Be the first to share your thoughts.</p>

            </div>

        <?php else: ?>

            <?php foreach ($comments as $comment): ?>

                <?php if (!is_array($comment)) continue; ?>

                <article class="comment-item">

                    <div class="comment-top">

                        <span class="comment-user">
                            <?= e(
                                $comment["username"]
                                ?? $comment["user"]
                                ?? "Guest"
                            ) ?>
                        </span>

                        <span class="comment-date">
                            <?= e($comment["date"] ?? "") ?>
                        </span>

                    </div>

                    <p class="comment-text"><?= e(
                        $comment["text"] ?? ""
                    ) ?></p>

                </article>

            <?php endforeach; ?>

        <?php endif; ?>

    </section>

    <?php if ($currentUser): ?>

        <section class="comment-form-card">

            <h3 class="form-title">
                Write a comment
            </h3>

            <form
                class="comment-form"
                method="POST"
                action="comments.php?id=<?= rawurlencode($videoID) ?>"
            >

                <textarea
                    name="comment"
                    placeholder="Share your thoughts..."
                    maxlength="10000"
                    required
                ></textarea>

                <button
                    type="submit"
                    class="comment-submit"
                >
                    Send Comment
                </button>

            </form>

        </section>

    <?php else: ?>

        <div class="login-message">

            Login to join the conversation.

            <br><br>

            <a href="login.php">Login Now</a>

        </div>

    <?php endif; ?>

    <a
        href="index.php"
        class="comments-back"
    >
        ← Back to Library
    </a>

</div>

</main>

</body>
</html>
