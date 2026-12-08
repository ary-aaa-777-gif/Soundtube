
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || empty($currentUser["id"])) {
    header("Location: login.php");
    exit;
}

function profileActionRedirect(string $message): void {
    $_SESSION["profile_message"] = $message;
    header("Location: profile.php", true, 303);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$sessionToken = (string)($_SESSION["profile_upload_token"] ?? "");
$postedToken = (string)($_POST["profile_upload_token"] ?? "");

if (
    $sessionToken === "" ||
    $postedToken === "" ||
    !hash_equals($sessionToken, $postedToken)
) {
    profileActionRedirect("Invalid request. Please refresh the page.");
}

$userId = (int)$currentUser["id"];

$directory = __DIR__
    . DIRECTORY_SEPARATOR . "uploads"
    . DIRECTORY_SEPARATOR . "profile";

/*
|--------------------------------------------------------------------------
| DELETE PROFILE PICTURE
|--------------------------------------------------------------------------
*/

if (isset($_POST["delete_profile_photo"])) {

    try {
        $stmt = $pdo->prepare(
            "SELECT profile_image
             FROM users
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([$userId]);

        $oldImage = (string)($stmt->fetchColumn() ?: "");

        $update = $pdo->prepare(
            "UPDATE users
             SET profile_image = NULL
             WHERE id = ?
             LIMIT 1"
        );

        $update->execute([$userId]);

        if ($update->rowCount() < 1) {
            $check = $pdo->prepare(
                "SELECT id
                 FROM users
                 WHERE id = ?
                 LIMIT 1"
            );

            $check->execute([$userId]);

            if (!$check->fetchColumn()) {
                profileActionRedirect(
                    "Could not identify your account."
                );
            }
        }

        if (
            $oldImage !== "" &&
            strpos($oldImage, "uploads/profile/") === 0 &&
            strpos($oldImage, "..") === false
        ) {
            $oldFilename = substr(
                $oldImage,
                strlen("uploads/profile/")
            );

            if (
                $oldFilename !== "" &&
                basename($oldFilename) === $oldFilename
            ) {
                $oldPath = $directory
                    . DIRECTORY_SEPARATOR
                    . $oldFilename;

                if (is_file($oldPath)) {
                    @unlink($oldPath);
                }
            }
        }

        profileActionRedirect(
            "Your profile picture has been deleted."
        );

    } catch (Throwable $e) {
        error_log("[SoundTube Profile Delete] " . $e->getMessage());

        profileActionRedirect(
            "Could not delete your profile picture. Please try again."
        );
    }
}

/*
|--------------------------------------------------------------------------
| UPLOAD PROFILE PICTURE
|--------------------------------------------------------------------------
*/

if (!isset($_POST["update_profile_photo"])) {
    http_response_code(400);
    exit("Invalid profile action.");
}

if (
    !isset($_FILES["profile_picture"]) ||
    !is_array($_FILES["profile_picture"])
) {
    profileActionRedirect("Please choose an image first.");
}

$file = $_FILES["profile_picture"];

if (($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    $error = (int)($file["error"] ?? UPLOAD_ERR_NO_FILE);

    profileActionRedirect(
        $error === UPLOAD_ERR_NO_FILE
            ? "Please choose an image first."
            : "Image upload failed. Please try again."
    );
}

if (
    !isset($file["size"]) ||
    (int)$file["size"] < 1 ||
    (int)$file["size"] > 8 * 1024 * 1024
) {
    profileActionRedirect(
        "Image size must be between 1 byte and 8 MB."
    );
}

$tmp = (string)($file["tmp_name"] ?? "");

if ($tmp === "" || !is_uploaded_file($tmp)) {
    profileActionRedirect("Invalid uploaded file.");
}

$allowedTypes = [
    "image/jpeg" => "jpg",
    "image/png"  => "png",
    "image/webp" => "webp",
    "image/gif"  => "gif"
];

$imageInfo = @getimagesize($tmp);

if (!is_array($imageInfo)) {
    profileActionRedirect("Unsupported or invalid image.");
}

$mime = strtolower((string)($imageInfo["mime"] ?? ""));

if (!isset($allowedTypes[$mime])) {
    profileActionRedirect(
        "Use JPG, PNG, WEBP or GIF images only."
    );
}

if (
    !isset($imageInfo[0], $imageInfo[1]) ||
    $imageInfo[0] < 1 ||
    $imageInfo[1] < 1 ||
    ($imageInfo[0] * $imageInfo[1]) > 20000000
) {
    profileActionRedirect("Image dimensions are too large.");
}

if (
    !is_dir($directory) &&
    !@mkdir($directory, 0755, true) &&
    !is_dir($directory)
) {
    profileActionRedirect(
        "Could not create the profile image folder."
    );
}

$filename = "avatar_"
    . bin2hex(random_bytes(16))
    . "."
    . $allowedTypes[$mime];

$destination = $directory
    . DIRECTORY_SEPARATOR
    . $filename;

$relativePath = "uploads/profile/" . $filename;

if (!move_uploaded_file($tmp, $destination)) {
    profileActionRedirect("Could not save the image.");
}

try {
    $oldStmt = $pdo->prepare(
        "SELECT profile_image
         FROM users
         WHERE id = ?
         LIMIT 1"
    );

    $oldStmt->execute([$userId]);

    $oldImage = $oldStmt->fetchColumn();

    if ($oldImage === false) {
        @unlink($destination);

        profileActionRedirect(
            "Could not identify your account in the database."
        );
    }

    $update = $pdo->prepare(
        "UPDATE users
         SET profile_image = ?
         WHERE id = ?
         LIMIT 1"
    );

    $update->execute([
        $relativePath,
        $userId
    ]);

    /*
     * Remove the previous local image only after
     * the database update has succeeded.
     */

    $oldImage = trim((string)$oldImage);

    if (
        $oldImage !== "" &&
        strpos($oldImage, "uploads/profile/") === 0 &&
        strpos($oldImage, "..") === false
    ) {
        $oldFilename = substr(
            $oldImage,
            strlen("uploads/profile/")
        );

        if (
            $oldFilename !== "" &&
            basename($oldFilename) === $oldFilename
        ) {
            $oldPath = $directory
                . DIRECTORY_SEPARATOR
                . $oldFilename;

            if (
                is_file($oldPath) &&
                $oldPath !== $destination
            ) {
                @unlink($oldPath);
            }
        }
    }

    profileActionRedirect(
        "Your profile picture has been updated successfully."
    );

} catch (Throwable $e) {
    error_log("[SoundTube Profile Upload] " . $e->getMessage());

    @unlink($destination);

    profileActionRedirect(
        "Could not update your profile picture. Please try again."
    );
}
