
<?php

require "auth.php";
require "config.php";

/* =========================
   ACCESS
========================= */

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

if (($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
}

/* =========================
   THEME
========================= */

$theme = $_COOKIE["theme"] ?? "dark";

$allowedThemes = ["dark", "red", "blue", "purple", "light"];

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

/* =========================
   FILE PATHS
========================= */

$pendingPath = $pendingFile ?? "pending.json";
$dataPath = $dataFile ?? "data.json";
$categoryPath = $categoryFile ?? "categories.json";

/* =========================
   ERROR PAGE
========================= */

function approveVideoError($message, $theme)
{
    $message = htmlspecialchars($message, ENT_QUOTES, "UTF-8");
    $theme = htmlspecialchars($theme, ENT_QUOTES, "UTF-8");

    echo '<!DOCTYPE html>
    <html lang="en" dir="ltr">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Approval Error</title>
        <link rel="stylesheet" href="style.css?v=3">
    </head>

    <body class="' . $theme . '">

        <div class="container">

            <div class="upload-box">

                <h2>⚠️ Approval Error</h2>

                <p>' . $message . '</p>

                <a class="back-btn" href="pending.php">
                    Back to Pending Uploads
                </a>

            </div>

        </div>

    </body>
    </html>';

    exit;
}

/* =========================
   JSON READER
========================= */

function approveReadJson($path)
{
    if (!file_exists($path)) {
        return [];
    }

    $content = @file_get_contents($path);

    if ($content === false) {
        return null;
    }

    if (trim($content) === "") {
        return [];
    }

    $decoded = json_decode($content, true);

    if (!is_array($decoded)) {
        return null;
    }

    return $decoded;
}

/* =========================
   JSON WRITER
========================= */

function approveWriteJson($path, $data)
{
    $json = json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );

    if ($json === false) {
        return false;
    }

    return @file_put_contents(
        $path,
        $json,
        LOCK_EX
    ) !== false;
}

/* =========================
   GET VIDEO ID
========================= */

$id = trim((string)($_GET["id"] ?? ""));

if ($id === "") {
    header("Location: pending.php");
    exit;
}

/* =========================
   READ PENDING
========================= */

$pending = approveReadJson($pendingPath);

if (!is_array($pending)) {

    approveVideoError(
        "Could not read pending.json. The file may contain invalid JSON. No data was changed.",
        $theme
    );

}

/* =========================
   FIND APPROVED VIDEO
========================= */

$approved = null;
$newPending = [];

foreach ($pending as $video) {

    if (!is_array($video)) {
        $newPending[] = $video;
        continue;
    }

    $pendingId = (string)($video["id"] ?? "");

    if ($pendingId === $id && $approved === null) {

        $approved = $video;

    } else {

        $newPending[] = $video;

    }

}

if ($approved === null) {

    header("Location: pending.php");
    exit;

}

/* =========================
   READ EXISTING DATA
========================= */

$data = approveReadJson($dataPath);

if (!is_array($data)) {

    approveVideoError(
        "Could not read data.json. The pending video was not removed.",
        $theme
    );

}

/* =========================
   PREPARE VIDEO INFORMATION
========================= */

$videoId = (string)($approved["id"] ?? "");

$videoFile = (string)($approved["file"] ?? "");

$originalName = (string)($approved["name"] ?? "Untitled");

$caption = trim((string)($approved["caption"] ?? ""));

$thumbnail = (string)($approved["thumbnail"] ?? "");

$category = trim((string)($approved["category"] ?? ""));

$subcategory = trim((string)($approved["subcategory"] ?? ""));

$duration = (int)($approved["duration"] ?? 0);

$date = (string)($approved["date"] ?? date("d M Y"));

if ($category === "") {
    $category = "Uncategorized";
}

if ($subcategory === "") {
    $subcategory = "General";
}

/* =========================
   CHECK DUPLICATE ID
========================= */

$alreadyApproved = false;

foreach ($data as $index => $existingVideo) {

    if (
        is_array($existingVideo) &&
        (string)($existingVideo["id"] ?? "") === $videoId
    ) {

        $alreadyApproved = true;

        /*
           Recover caption if an earlier
           incomplete approval did not save it.
        */

        if (
            $caption !== "" &&
            trim((string)($existingVideo["caption"] ?? "")) === ""
        ) {

            $data[$index]["caption"] = $caption;

        }

        break;

    }

}

/* =========================
   ADD VIDEO TO DATA
========================= */

if (!$alreadyApproved) {

    $data[] = [

        "id" => $videoId,

        "file" => $videoFile,

        "name" => $originalName,

        "caption" => $caption,

        "thumbnail" => $thumbnail,

        "category" => $category,

        "subcategory" => $subcategory,

        "duration" => $duration,

        "likes" => 0,

        "views" => 0,

        "saves" => 0,

        "comments" => 0,

        "date" => $date

    ];

}

/* =========================
   SAVE DATA JSON
========================= */

if (!approveWriteJson($dataPath, $data)) {

    approveVideoError(
        "Could not save data.json. The video is still in the pending list.",
        $theme
    );

}

/* =========================
   UPDATE CATEGORIES
========================= */

$categories = approveReadJson($categoryPath);

if (!is_array($categories)) {

    approveVideoError(
        "The video data was saved, but categories.json could not be read. The video remains in the pending list; retrying approval will not create a duplicate.",
        $theme
    );

}

if (
    !isset($categories[$category]) ||
    !is_array($categories[$category])
) {

    $categories[$category] = [
        "cover" => "",
        "children" => []
    ];

}

if (
    !isset($categories[$category]["children"]) ||
    !is_array($categories[$category]["children"])
) {

    $categories[$category]["children"] = [];

}

if (
    !isset($categories[$category]["children"][$subcategory]) ||
    !is_array($categories[$category]["children"][$subcategory])
) {

    $categories[$category]["children"][$subcategory] = [
        "cover" => "",
        "children" => []
    ];

}

/* =========================
   SAVE CATEGORIES
========================= */

if (!approveWriteJson($categoryPath, $categories)) {

    approveVideoError(
        "The video data was saved, but categories.json could not be updated. The video remains in the pending list; retrying will not create a duplicate.",
        $theme
    );

}

/* =========================
   REMOVE FROM PENDING
========================= */

if (!approveWriteJson($pendingPath, array_values($newPending))) {

    approveVideoError(
        "The video was approved and saved, but pending.json could not be updated. You can retry safely; duplicate videos will not be created.",
        $theme
    );

}

/* =========================
   SUCCESS
========================= */

header("Location: pending.php");
exit;

?>
