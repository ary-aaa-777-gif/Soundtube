
<?php

require "auth.php";

$commentsFile = "comments.json";

$videoID = trim($_GET["id"] ?? "");

if ($videoID === "" || !preg_match('/^[a-zA-Z0-9_.-]+$/', $videoID)) {
    http_response_code(400);
    exit("Invalid video ID");
}

/* =========================
   LOAD COMMENTS
========================= */

$comments = [];

if (file_exists($commentsFile)) {

    $handle = fopen($commentsFile, "r");

    if ($handle) {

        flock($handle, LOCK_SH);

        $content = stream_get_contents($handle);

        flock($handle, LOCK_UN);

        fclose($handle);

        $data = json_decode($content, true);

        if (is_array($data)) {

            // Support old grouped format
            if (isset($data[$videoID]) && is_array($data[$videoID])) {

                foreach ($data[$videoID] as $item) {

                    if (!is_array($item)) continue;

                    $comments[] = [
                        "video_id" => $videoID,
                        "username" => $item["username"] ?? $item["user"] ?? "Guest",
                        "text" => $item["text"] ?? "",
                        "date" => $item["date"] ?? ""
                    ];

                }

            }

            // Support flat format
            foreach ($data as $item) {

                if (
                    is_array($item) &&
                    isset($item["video_id"]) &&
                    $item["video_id"] === $videoID
                ) {

                    $comments[] = $item;

                }

            }

        }

    }

}

/* =========================
   SUBMIT COMMENT
========================= */

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!$currentUser) {

        $error = "Please login to comment.";

    } else {

        $text = trim($_POST["comment"] ?? "");

        if ($text === "") {

            $error = "Comment cannot be empty.";

        } elseif (function_exists("mb_strlen") && mb_strlen($text, "UTF-8") > 2000) {

            $error = "Comment is too long.";

        } elseif (!function_exists("mb_strlen") && strlen($text) > 6000) {

            $error = "Comment is too long.";

        } else {

            $handle = fopen($commentsFile, "c+");

            if ($handle && flock($handle, LOCK_EX)) {

                rewind($handle);

                $content = stream_get_contents($handle);

                $data = json_decode($content, true);

                $allComments = [];

                if (is_array($data)) {

                    // Convert old grouped structure to flat structure
                    foreach ($data as $key => $value) {

                        if (!is_array($value)) continue;

                        if (isset($value["video_id"])) {

                            $allComments[] = $value;

                        } else {

                            foreach ($value as $item) {

                                if (!is_array($item)) continue;

                                $allComments[] = [
                                    "video_id" => $key,
                                    "username" => $item["username"] ?? $item["user"] ?? "Guest",
                                    "text" => $item["text"] ?? "",
                                    "date" => $item["date"] ?? ""
                                ];

                            }

                        }

                    }

                }

                $allComments[] = [

                    "video_id" => $videoID,

                    "user_id" => $currentUser["id"] ?? "",

                    "username" => $currentUser["username"] ?? "User",

                    "text" => $text,

                    "date" => date("d M Y H:i")

                ];

                $json = json_encode(
                    $allComments,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                );

                $saved = false;

                if ($json !== false) {

                    rewind($handle);

                    if (ftruncate($handle, 0)) {

                        $saved = fwrite($handle, $json) !== false;

                        fflush($handle);

                    }

                }

                flock($handle, LOCK_UN);

                fclose($handle);

                if ($saved) {

                    header("Location: comments.php?id=" . urlencode($videoID) . "&sent=1");
                    exit;

                } else {

                    $error = "Could not save your comment.";

                }

            } else {

                if ($handle) fclose($handle);

                $error = "Could not access comments file.";

            }

        }

    }

}

/* =========================
   HELPERS
========================= */

function commentEscape($value) {

    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );

}

$sent = isset($_GET["sent"]);

?>

<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<meta name="theme-color" content="#090909">

<title>Comments</title>

<link rel="stylesheet" href="style.css">

<style>

/* =========================
   COMMENTS PAGE
   ISOLATED DESIGN
========================= */

#comments-page {
    --comments-bg: #090909;
    --comments-card: #171717;
    --comments-border: rgba(255,255,255,.08);
    --comments-accent: #e50914;
    --comments-muted: #999;

    background: var(--comments-bg) !important;
    color: #fff !important;

    min-height: 100vh;
    padding: 20px 0 45px !important;

    font-family: Arial, Helvetica, sans-serif;
}

#comments-page *,
#comments-page *::before,
#comments-page *::after {
    box-sizing: border-box;
}

.comments-wrapper {
    width: 100%;
    max-width: 720px;

    margin: 0 auto;
    padding: 0 20px;
}

/* HEADER */

.comments-header {
    display: flex;
    align-items: center;
    justify-content: space-between;

    padding: 18px 0 24px;

    border-bottom: 1px solid var(--comments-border);

    margin-bottom: 25px;
}

.comments-title {
    display: flex;
    align-items: center;
    gap: 12px;
}

.comments-title h2 {
    margin: 0 !important;

    color: #fff !important;

    font-size: 25px;
    font-weight: 800;
}

.comments-title .comment-icon {
    width: 43px;
    height: 43px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 14px;

    background: rgba(229,9,20,.13);

    font-size: 22px;
}

.comments-count {
    color: var(--comments-muted);

    font-size: 13px;
}

/* SUCCESS */

.comment-success {
    padding: 14px 17px;

    margin-bottom: 20px;

    border-radius: 14px;

    background: rgba(34,197,94,.10);

    border: 1px solid rgba(34,197,94,.2);

    color: #4ade80;

    font-size: 14px;
}

/* ERROR */

.comment-error {
    padding: 14px 17px;

    margin-bottom: 20px;

    border-radius: 14px;

    background: rgba(239,68,68,.10);

    border: 1px solid rgba(239,68,68,.2);

    color: #ff7777;

    font-size: 14px;
}

/* COMMENT CARD */

.comments-list {
    display: flex;
    flex-direction: column;

    gap: 14px;
}

.comment-card {
    width: 100%;

    padding: 19px;

    background: linear-gradient(
        145deg,
        #1b1b1b,
        #131313
    );

    border: 1px solid var(--comments-border);

    border-radius: 18px;

    transition: border-color .2s ease;
}

.comment-card:hover {
    border-color: rgba(229,9,20,.35);
}

.comment-user {
    display: flex;
    align-items: center;

    gap: 12px;

    margin-bottom: 13px;
}

.comment-avatar {
    width: 42px;
    height: 42px;

    flex-shrink: 0;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 50%;

    background: rgba(229,9,20,.15);

    color: #ff454f;

    font-size: 17px;
    font-weight: bold;
}

.comment-user-info {
    min-width: 0;
    flex: 1;
}

.comment-username {
    display: block;

    color: #fff;

    font-size: 15px;
    font-weight: bold;

    overflow-wrap: anywhere;
}

.comment-date {
    display: block;

    margin-top: 5px;

    color: #777;

    font-size: 11px;
}

.comment-text {
    margin: 0;

    color: #ddd;

    font-size: 14px;

    line-height: 1.9;

    overflow-wrap: anywhere;

    white-space: pre-wrap;
}

/* EMPTY STATE */

.comments-empty {
    padding: 38px 20px;

    text-align: center;

    background: #141414;

    border: 1px dashed #303030;

    border-radius: 20px;
}

.comments-empty-icon {
    font-size: 38px;

    margin-bottom: 14px;
}

.comments-empty h3 {
    margin: 0 0 8px;

    color: #fff;

    font-size: 17px;
}

.comments-empty p {
    margin: 0;

    color: #888;

    font-size: 13px;
}

/* FORM */

.comment-form-card {
    margin-top: 30px;

    padding: 20px;

    background: #151515;

    border: 1px solid var(--comments-border);

    border-radius: 20px;
}

.comment-form-title {
    margin: 0 0 15px;

    color: #fff;

    font-size: 16px;
    font-weight: bold;
}

.comment-textarea {
    display: block;

    width: 100% !important;
    min-height: 115px;

    padding: 16px;

    background: #0d0d0d !important;

    border: 1px solid #303030 !important;

    border-radius: 14px !important;

    outline: none !important;

    color: #fff !important;

    font-family: inherit;

    font-size: 14px;

    line-height: 1.8;

    resize: vertical;

    transition: border-color .2s;
}

.comment-textarea:focus {
    border-color: var(--comments-accent) !important;

    box-shadow: 0 0 0 3px rgba(229,9,20,.10) !important;
}

.comment-textarea::placeholder {
    color: #777;
}

.comment-form-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 12px;

    margin-top: 14px;
}

.comment-hint {
    color: #777;

    font-size: 11px;
}

.comment-submit {
    min-width: 115px;
    min-height: 45px;

    padding: 0 22px;

    display: inline-flex;
    align-items: center;
    justify-content: center;

    background: var(--comments-accent) !important;

    color: #fff !important;

    border: none !important;

    border-radius: 13px !important;

    font-size: 14px;

    font-weight: bold;

    cursor: pointer;

    transition: background .2s, transform .2s;
}

.comment-submit:hover {
    background: #ff202d !important;
}

.comment-submit:active {
    transform: scale(.97);
}

/* LOGIN MESSAGE */

.comment-login {
    margin-top: 25px;

    padding: 20px;

    background: #151515;

    border: 1px solid var(--comments-border);

    border-radius: 17px;

    color: #aaa;

    text-align: center;

    font-size: 14px;
}

/* MOBILE */

@media(max-width:600px) {

    #comments-page {
        padding: 12px 0 30px !important;
    }

    .comments-wrapper {
        padding: 0 14px;
    }

    .comments-header {
        padding: 13px 0 19px;
        margin-bottom: 19px;
    }

    .comments-title h2 {
        font-size: 21px;
    }

    .comments-title .comment-icon {
        width: 39px;
        height: 39px;
    }

    .comment-card {
        padding: 16px;

        border-radius: 16px;
    }

    .comment-form-card {
        padding: 16px;

        margin-top: 23px;

        border-radius: 17px;
    }

    .comment-textarea {
        min-height: 105px;

        font-size: 16px;
    }

    .comment-submit {
        min-height: 48px;
        min-width: 105px;
    }

    .comment-form-footer {
        align-items: center;
    }

    .comments-empty {
        padding: 30px 15px;
    }

}

@media(prefers-reduced-motion: reduce) {

    #comments-page * {
        transition: none !important;
    }

}

</style>

</head>

<body id="comments-page">

<main class="comments-wrapper">

    <header class="comments-header">

        <div class="comments-title">

            <div class="comment-icon">💬</div>

            <h2>Comments</h2>

        </div>

        <div class="comments-count">
            <?php echo count($comments); ?> Comments
        </div>

    </header>

    <?php if ($sent): ?>

        <div class="comment-success">
            ✓ Your comment was published successfully.
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="comment-error">
            <?php echo commentEscape($error); ?>
        </div>

    <?php endif; ?>

    <!-- COMMENTS LIST -->

    <section class="comments-list">

        <?php if (count($comments) > 0): ?>

            <?php foreach ($comments as $comment): ?>

                <?php

                $username = $comment["username"] ?? "User";

                $text = $comment["text"] ?? "";

                $date = $comment["date"] ?? "";

                if ($text === "") continue;

                ?>

                <article class="comment-card">

                    <div class="comment-user">

                        <div class="comment-avatar">

                            <?php
                            echo commentEscape(
                                function_exists("mb_substr")
                                ? mb_substr($username, 0, 1, "UTF-8")
                                : substr($username, 0, 1)
                            );
                            ?>

                        </div>

                        <div class="comment-user-info">

                            <span class="comment-username">
                                <?php echo commentEscape($username); ?>
                            </span>

                            <span class="comment-date">
                                <?php echo commentEscape($date); ?>
                            </span>

                        </div>

                    </div>

                    <p class="comment-text">
                        <?php echo commentEscape($text); ?>
                    </p>

                </article>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="comments-empty">

                <div class="comments-empty-icon">💬</div>

                <h3>No comments yet</h3>

                <p>Be the first to share your thoughts.</p>

            </div>

        <?php endif; ?>

    </section>

    <!-- COMMENT FORM -->

    <?php if ($currentUser): ?>

        <form method="post" class="comment-form-card">

            <h3 class="comment-form-title">
                Write a comment
            </h3>

            <textarea
                class="comment-textarea"
                name="comment"
                placeholder="Share your thoughts..."
                maxlength="2000"
                required
            ></textarea>

            <div class="comment-form-footer">

                <span class="comment-hint">
                    Keep it respectful.
                </span>

                <button
                    type="submit"
                    class="comment-submit"
                >
                    Send Comment
                </button>

            </div>

        </form>

    <?php else: ?>

        <div class="comment-login">
            Login to join the conversation.
        </div>

    <?php endif; ?>

</main>

</body>
</html>
