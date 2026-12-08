<?php
require "auth.php";

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION["profile_upload_token"])) {
    $_SESSION["profile_upload_token"] = bin2hex(random_bytes(32));
}

if (isset($_SESSION["profile_message"])) {
    $profileMessage = $_SESSION["profile_message"];
    unset($_SESSION["profile_message"]);
} else {
    $profileMessage = "";
}

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_profile_photo"])
) {
    if (
        !isset($_POST["profile_upload_token"]) ||
        !hash_equals(
            $_SESSION["profile_upload_token"],
            (string)$_POST["profile_upload_token"]
        )
    ) {
        $profileMessage = "❌ Invalid request. Please try again.";
    } elseif (
        !isset($_FILES["profile_picture"]) ||
        $_FILES["profile_picture"]["error"] !== UPLOAD_ERR_OK
    ) {
        $uploadError = $_FILES["profile_picture"]["error"] ?? UPLOAD_ERR_NO_FILE;

        if ($uploadError === UPLOAD_ERR_NO_FILE) {
            $profileMessage = "❌ Please choose an image first.";
        } else {
            $profileMessage = "❌ Image upload failed. Please try again.";
        }
    } elseif ($_FILES["profile_picture"]["size"] > 8 * 1024 * 1024) {
        $profileMessage = "❌ Image size must not exceed 8 MB.";
    } else {
        $temporaryFile = $_FILES["profile_picture"]["tmp_name"];
        $imageInfo = @getimagesize($temporaryFile);

        $allowedTypes = [
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/gif" => "gif",
            "image/webp" => "webp",
            "image/bmp" => "bmp",
            "image/x-ms-bmp" => "bmp",
            "image/avif" => "avif"
        ];

        $mimeType = "";

        if (is_array($imageInfo) && isset($imageInfo["mime"])) {
            $mimeType = strtolower($imageInfo["mime"]);
        }

        if (
            !is_uploaded_file($temporaryFile) ||
            !is_array($imageInfo) ||
            !isset($allowedTypes[$mimeType])
        ) {
            $profileMessage = "❌ Unsupported or invalid image.";
        } elseif (
            $imageInfo[0] < 1 ||
            $imageInfo[1] < 1 ||
            ($imageInfo[0] * $imageInfo[1]) > 40000000
        ) {
            $profileMessage = "❌ Image dimensions are too large.";
        } else {
            $userFile = __DIR__ . DIRECTORY_SEPARATOR . "users.json";

            if (!is_file($userFile)) {
                $profileMessage = "❌ User data file was not found.";
            } else {
                $users = json_decode(file_get_contents($userFile), true);

                if (!is_array($users)) {
                    $profileMessage = "❌ Could not read user data.";
                } else {
                    $sessionUserId = $currentUser["id"] ?? ($_SESSION["user_id"] ?? null);
                    $matchedIndex = null;

                    foreach ($users as $index => $user) {
                        if (
                            isset($user["id"]) &&
                            $sessionUserId !== null &&
                            $user["id"] == $sessionUserId
                        ) {
                            $matchedIndex = $index;
                            break;
                        }
                    }

                    if ($matchedIndex === null) {
                        $profileMessage = "❌ Could not identify your account.";
                    } else {
                        $profileDirectory = __DIR__
                            . DIRECTORY_SEPARATOR . "uploads"
                            . DIRECTORY_SEPARATOR . "profile";

                        if (
                            !is_dir($profileDirectory) &&
                            !mkdir($profileDirectory, 0755, true) &&
                            !is_dir($profileDirectory)
                        ) {
                            $profileMessage = "❌ Could not create the profile image folder.";
                        } else {
                            $extension = $allowedTypes[$mimeType];
                            $newFilename = "avatar_" . bin2hex(random_bytes(12)) . "." . $extension;

                            $destination = $profileDirectory
                                . DIRECTORY_SEPARATOR . $newFilename;

                            $relativePath = "uploads/profile/" . $newFilename;

                            if (!move_uploaded_file($temporaryFile, $destination)) {
                                $profileMessage = "❌ Could not save the image.";
                            } else {
                                $oldProfileImage =
                                    $users[$matchedIndex]["profile_image"] ?? "";

                                $users[$matchedIndex]["profile_image"] = $relativePath;

                                $jsonResult = file_put_contents(
                                    $userFile,
                                    json_encode(
                                        $users,
                                        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
                                    ),
                                    LOCK_EX
                                );

                                if ($jsonResult === false) {
                                    @unlink($destination);
                                    $profileMessage = "❌ Could not save your profile settings.";
                                } else {
                                    if (
                                        strpos($oldProfileImage, "uploads/profile/") === 0
                                    ) {
                                        $oldFilename = substr(
                                            $oldProfileImage,
                                            strlen("uploads/profile/")
                                        );

                                        if (
                                            $oldFilename !== "" &&
                                            basename($oldFilename) === $oldFilename &&
                                            strpos($oldFilename, "..") === false
                                        ) {
                                            $oldFile = $profileDirectory
                                                . DIRECTORY_SEPARATOR . $oldFilename;

                                            if (
                                                is_file($oldFile) &&
                                                $oldFile !== $destination
                                            ) {
                                                @unlink($oldFile);
                                            }
                                        }
                                    }

                                    $profileMessage = "✅ Profile photo updated successfully.";
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    $_SESSION["profile_message"] = $profileMessage;

    header("Location: panel.php");
    exit;
}

$likedVideos = $currentUser["liked_videos"] ?? [];
$savedVideos = $currentUser["saved_videos"] ?? [];
$likedMusic = $currentUser["liked_music"] ?? [];
$savedMusic = $currentUser["saved_music"] ?? [];

$likedCount = count($likedVideos);
$savedCount = count($savedVideos);
$likedMusicCount = count($likedMusic);
$savedMusicCount = count($savedMusic);

$profileImage = $currentUser["profile_image"] ?? "";

if (
    strpos($profileImage, "uploads/profile/") !== 0 ||
    !is_file(
        __DIR__ . DIRECTORY_SEPARATOR .
        str_replace("/", DIRECTORY_SEPARATOR, $profileImage)
    )
) {
    $profileImage = "";
}
?>

<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>User Panel</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="music.css">

<style>
/* ===== Mobile tap fix ===== */
html,
body,
a,
button,
label,
[role="button"] {
    -webkit-tap-highlight-color: transparent !important;
    tap-highlight-color: transparent !important;
    -webkit-touch-callout: none;
}

a,
button,
label,
[role="button"] {
    -webkit-user-select: none;
    user-select: none;
    touch-action: manipulation;
}

a:focus,
a:focus-visible,
a:active,
button:focus,
button:focus-visible,
button:active,
label:focus,
label:focus-visible,
label:active {
    outline: none !important;
    -webkit-tap-highlight-color: transparent !important;
}

button {
    -webkit-appearance: none !important;
    appearance: none !important;
}

[hidden] {
    display: none !important;
}

body {
    overflow-x: hidden;
}

.container {
    width: 100%;
    max-width: 790px;
    margin: 0 auto !important;
    padding: 16px 15px 30px !important;
    box-sizing: border-box;
}

/* ===== Refined glass surfaces ===== */
.profile-card,
.profile-upload-card,
.stat-card,
.panel-item,
.admin-box,
.admin-item {
    box-sizing: border-box;
    -webkit-backdrop-filter: blur(22px);
    backdrop-filter: blur(22px);
}

.profile-card {
    width: 100%;
    margin: 12px auto 16px !important;
    padding: 20px 16px !important;
    text-align: center;
    border: 1px solid rgba(203, 156, 255, .40) !important;
    border-radius: 25px !important;
    background: linear-gradient(
        140deg,
        rgba(151, 91, 190, .20),
        rgba(39, 18, 55, .60)
    ) !important;
    box-shadow:
        0 10px 30px rgba(0, 0, 0, .16),
        inset 0 1px 0 rgba(255, 255, 255, .06);
}

.profile-avatar-wrap {
    position: relative;
    width: 88px;
    height: 88px;
    margin: 0 auto;
}

.profile-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 88px;
    height: 88px;
    overflow: hidden;
    border: 2px solid rgba(216, 180, 254, .85);
    border-radius: 50%;
    background: linear-gradient(145deg, #39204b, #20122f);
    box-shadow:
        0 0 0 4px rgba(168, 85, 247, .09),
        0 8px 20px rgba(0, 0, 0, .20);
}

.profile-avatar img {
    display: block;
    width: 100%;
    height: 100%;
    border-radius: 50%;
    object-fit: cover;
    object-position: center;
}

.profile-avatar-placeholder {
    width: 43px;
    height: 43px;
    color: #d8b4fe;
}

.profile-edit-badge {
    position: absolute;
    right: -1px;
    bottom: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 31px;
    height: 31px;
    border: 2px solid #24132f;
    border-radius: 50%;
    background: #9333ea;
    color: white;
    cursor: pointer;
}

.profile-edit-badge svg {
    width: 16px;
    height: 16px;
}

.profile-name {
    margin-top: 10px;
    font-size: clamp(23px, 5vw, 29px) !important;
    font-weight: 750;
    overflow-wrap: anywhere;
    text-align: center;
}

.profile-role {
    margin-top: 5px;
    font-size: 14px;
    text-align: center;
    opacity: .88;
}

/* ===== Separate profile upload card ===== */
.profile-upload-card {
    width: 100%;
    margin: 0 auto 18px;
    padding: 17px 16px;
    border: 1px solid rgba(190, 133, 244, .34);
    border-radius: 23px;
    background: linear-gradient(
        140deg,
        rgba(118, 65, 147, .20),
        rgba(25, 13, 36, .62)
    );
    box-shadow:
        0 10px 28px rgba(0, 0, 0, .13),
        inset 0 1px 0 rgba(255, 255, 255, .05);
}

.profile-section-heading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    margin: 0 0 7px;
    color: #e9d5ff;
    font-size: 19px;
    font-weight: 700;
    text-align: center;
}

.profile-section-heading svg {
    width: 22px;
    height: 22px;
    flex-shrink: 0;
}

.profile-section-description {
    margin: 0 0 15px;
    color: rgba(237, 222, 250, .67);
    font-size: 12px;
    line-height: 1.7;
    text-align: center;
}

.profile-photo-form {
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
    gap: 10px;
    width: 100%;
    margin: 0;
}

.profile-file-input {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    padding: 0 !important;
    margin: -1px !important;
    overflow: hidden !important;
    clip: rect(0, 0, 0, 0) !important;
    white-space: nowrap !important;
    border: 0 !important;
}

.profile-select-button,
.profile-save-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    width: 100%;
    min-width: 0;
    min-height: 45px;
    margin: 0 !important;
    padding: 10px 8px !important;
    border-radius: 13px !important;
    font-family: inherit;
    font-size: 13px !important;
    font-weight: 650;
    line-height: 1.4;
    text-align: center;
    cursor: pointer;
    box-sizing: border-box;
}

.profile-select-button {
    border: 1px solid rgba(192, 132, 252, .38);
    background: rgba(168, 85, 247, .10);
    color: #e9d5ff;
}

.profile-save-button {
    border: 1px solid rgba(233, 213, 255, .17) !important;
    background: linear-gradient(110deg, #9333ea, #6d28d9) !important;
    color: #fff !important;
    box-shadow: 0 6px 17px rgba(124, 58, 237, .17);
}

.profile-select-button svg,
.profile-save-button svg {
    flex-shrink: 0;
    width: 17px;
    height: 17px;
}

.profile-feedback {
    margin: 12px 0 0;
    padding: 10px 11px;
    border: 1px solid rgba(192, 132, 252, .24);
    border-radius: 12px;
    background: rgba(91, 45, 117, .17);
    color: #f5eaff;
    font-size: 13px;
    line-height: 1.7;
    text-align: center;
    overflow-wrap: anywhere;
}

/* ===== Smaller statistics cards ===== */
.dashboard-stats {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
    gap: 11px !important;
    width: 100%;
    margin: 17px auto 22px !important;
    align-items: stretch;
}

.stat-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100% !important;
    min-width: 0;
    min-height: 132px;
    margin: 0 !important;
    padding: 13px 7px !important;
    text-align: center;
    border: 1px solid rgba(191, 137, 245, .31) !important;
    border-radius: 21px !important;
    background: linear-gradient(
        145deg,
        rgba(130, 74, 161, .20),
        rgba(38, 17, 55, .60)
    ) !important;
    box-shadow:
        0 8px 20px rgba(0, 0, 0, .12),
        inset 0 1px 0 rgba(255, 255, 255, .05);
}

.stat-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 31px;
    margin-bottom: 5px;
    font-size: 28px !important;
    line-height: 1;
}

.stat-svg-icon {
    display: block;
    width: 29px;
    height: 29px;
}

.saved-stat-icon {
    color: white;
}

.stat-number {
    margin: 1px 0 4px;
    font-size: clamp(24px, 6vw, 31px) !important;
    line-height: 1.2;
    font-weight: 750;
}

.stat-title {
    max-width: 100%;
    color: rgba(241, 229, 252, .82);
    font-size: clamp(12px, 3.4vw, 15px) !important;
    line-height: 1.5;
    text-align: center;
    overflow-wrap: anywhere;
}

/* ===== Main menu ===== */
.panel-menu {
    display: grid !important;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px !important;
    width: 100%;
    margin: 0 auto 20px !important;
}

.panel-item {
    display: flex !important;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100% !important;
    min-width: 0;
    min-height: 54px;
    margin: 0 !important;
    padding: 10px 8px !important;
    border: 1px solid rgba(190, 133, 244, .27) !important;
    border-radius: 16px !important;
    background: rgba(91, 45, 117, .17) !important;
    color: #f9f4ff !important;
    text-align: center;
    text-decoration: none !important;
    font-size: clamp(12px, 3.5vw, 15px) !important;
    line-height: 1.45;
    overflow-wrap: anywhere;
    transition: background .2s ease, border-color .2s ease;
}

.panel-item:hover {
    background: rgba(138, 72, 181, .26) !important;
    border-color: rgba(205, 155, 255, .62) !important;
}

.panel-svg-icon {
    display: inline-block;
    flex: 0 0 19px;
    width: 19px;
    height: 19px;
    margin: 0;
    vertical-align: middle;
}

/* ===== Admin card ===== */
.admin-box {
    width: 100%;
    margin: 20px auto !important;
    padding: 18px 14px !important;
    border: 1px solid rgba(183, 105, 255, .34) !important;
    border-radius: 23px !important;
    background: linear-gradient(
        145deg,
        rgba(101, 57, 128, .19),
        rgba(39, 18, 55, .60)
    ) !important;
}

.admin-title {
    margin: 0 0 13px !important;
    color: #c084fc !important;
    text-align: center;
    font-size: clamp(21px, 5.5vw, 27px) !important;
    font-weight: 700;
}

.admin-item {
    display: flex !important;
    align-items: center;
    justify-content: center;
    width: 100% !important;
    max-width: 420px;
    min-height: 49px;
    margin: 9px auto !important;
    padding: 11px 10px !important;
    border: 1px solid rgba(183, 105, 255, .18) !important;
    border-radius: 15px !important;
    background: rgba(12, 10, 17, .40) !important;
    color: #fff !important;
    text-align: center;
    text-decoration: none !important;
    font-size: 14px !important;
    line-height: 1.5;
    overflow-wrap: anywhere;
}

body .container > a.panel-item:last-child {
    min-height: 53px;
    margin: 18px auto 0 !important;
    border-color: rgba(183, 105, 255, .30) !important;
    background: rgba(91, 45, 117, .17) !important;
}

/* ===== Hidden empty player ===== */
#panelMusicPlayer.panel-player-hidden {
    display: none !important;
}

@media (max-width: 380px) {
    .container {
        padding: 13px 11px 25px !important;
    }

    .profile-card {
        padding: 17px 12px !important;
    }

    .dashboard-stats {
        gap: 9px !important;
    }

    .stat-card {
        min-height: 121px;
        padding: 11px 5px !important;
    }

    .panel-menu {
        gap: 8px !important;
    }

    .panel-item {
        padding: 9px 5px !important;
        font-size: 12px !important;
    }

    .profile-upload-card {
        padding: 15px 11px;
    }

    .profile-photo-form {
        gap: 7px;
    }

    .profile-select-button,
    .profile-save-button {
        padding: 9px 5px !important;
        font-size: 12px !important;
    }
}

@media (prefers-reduced-motion: reduce) {
    .panel-item,
    .admin-item,
    .profile-select-button,
    .profile-save-button {
        transition: none !important;
    }
}
</style>
</head>

<body class="<?php echo htmlspecialchars($_COOKIE["theme"] ?? "dark", ENT_QUOTES, "UTF-8"); ?>">

<div class="container">

<div id="panelMusicPlayer">
    <?php include "music-player.php"; ?>
</div>

<!-- Compact user card -->
<div class="profile-card">

    <div class="profile-avatar-wrap">

        <div class="profile-avatar">

            <img
                id="profilePhotoPreview"
                src="<?php echo htmlspecialchars($profileImage, ENT_QUOTES, "UTF-8"); ?>"
                alt="Profile photo"
                <?php echo $profileImage === "" ? "hidden" : ""; ?>
            >

            <svg
                id="profilePhotoPlaceholder"
                class="profile-avatar-placeholder"
                viewBox="0 0 24 24"
                fill="none"
                aria-hidden="true"
                <?php echo $profileImage !== "" ? "hidden" : ""; ?>
            >
                <circle cx="12" cy="8" r="4"
                        stroke="currentColor" stroke-width="1.7"/>
                <path d="M4.5 20c.5-4 3.2-6 7.5-6s7 2 7.5 6"
                      stroke="currentColor" stroke-width="1.7"
                      stroke-linecap="round"/>
            </svg>

        </div>

        <label
            for="profilePictureInput"
            class="profile-edit-badge"
            title="Choose profile photo"
            aria-label="Choose profile photo"
        >
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"
                      stroke="currentColor" stroke-width="1.8"
                      stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </label>

    </div>

    <div class="profile-name">
        <?php echo htmlspecialchars($currentUser["username"], ENT_QUOTES, "UTF-8"); ?>
    </div>

    <div class="profile-role">
        <?php
        if ($currentUser["role"] == "admin") {
            echo "👑 Admin";
        } else {
            echo "👤 User";
        }
        ?>
    </div>

</div>

<!-- Separate profile upload section -->
<section class="profile-upload-card">

    <h2 class="profile-section-heading">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <rect x="3" y="3" width="18" height="18" rx="4"
                  stroke="currentColor" stroke-width="1.7"/>
            <circle cx="8.5" cy="8.5" r="1.5"
                    stroke="currentColor" stroke-width="1.7"/>
            <path d="M21 15l-5-5L5 21"
                  stroke="currentColor" stroke-width="1.7"
                  stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        Profile Photo
    </h2>

    <p class="profile-section-description">
        Choose an image from your device. Maximum size: 8 MB.
    </p>

    <form
    class="profile-photo-form"
    action="profile-photo.php"
    method="post"
    enctype="multipart/form-data"
    >

        <input
            type="hidden"
            name="profile_upload_token"
            value="<?php echo htmlspecialchars($_SESSION["profile_upload_token"], ENT_QUOTES, "UTF-8"); ?>"
        >

        <input
            class="profile-file-input"
            type="file"
            name="profile_picture"
            id="profilePictureInput"
            accept="image/*"
            required
        >

        <label class="profile-select-button" for="profilePictureInput">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"
                      stroke="currentColor" stroke-width="1.8"
                      stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            Choose Image
        </label>

        <button
            class="profile-save-button"
            type="submit"
            name="update_profile_photo"
            value="1"
        >
            Save Photo
        </button>

    </form>

    <?php if ($profileMessage !== "") { ?>
        <div class="profile-feedback">
            <?php echo htmlspecialchars($profileMessage, ENT_QUOTES, "UTF-8"); ?>
        </div>
    <?php } ?>

</section>

<!-- Statistics -->
<div class="dashboard-stats">

    <div class="stat-card">
        <div class="stat-icon">❤️</div>
        <div class="stat-number"><?php echo $likedCount; ?></div>
        <div class="stat-title">Liked Videos</div>
    </div>

    <div class="stat-card">
        <div class="stat-icon">
            <svg class="stat-svg-icon saved-stat-icon"
                 viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z"
                      stroke="currentColor" stroke-width="2"
                      stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div class="stat-number"><?php echo $savedCount; ?></div>
        <div class="stat-title">Saved Videos</div>
    </div>

    <div class="stat-card">
        <div class="stat-icon">🎵</div>
        <div class="stat-number"><?php echo $likedMusicCount; ?></div>
        <div class="stat-title">Liked Music</div>
    </div>

    <div class="stat-card">
        <div class="stat-icon">
            <svg class="stat-svg-icon saved-stat-icon"
                 viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z"
                      stroke="currentColor" stroke-width="2"
                      stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div class="stat-number"><?php echo $savedMusicCount; ?></div>
        <div class="stat-title">Saved Music</div>
    </div>

</div>

<!-- Main menu -->
<div class="panel-menu">

    <a class="panel-item" href="index.php">🏠 Home</a>

    <a class="panel-item" href="index.php?liked=1">❤️ Liked Videos</a>

    <a class="panel-item" href="index.php?saved=1">
        <svg class="panel-svg-icon" viewBox="0 0 24 24"
             fill="none" aria-hidden="true">
            <path d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z"
                  stroke="currentColor" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        Saved Videos
    </a>

    <a class="panel-item" href="music.php?liked=1">🎵 Liked Music</a>

    <a class="panel-item" href="music.php?saved=1">
        <svg class="panel-svg-icon" viewBox="0 0 24 24"
             fill="none" aria-hidden="true">
            <path d="M6.5 3h11c.83 0 1.5.67 1.5 1.5V21l-7-4.8L5.5 21V4.5C5.5 3.67 5.67 3 6.5 3Z"
                  stroke="currentColor" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
        Saved Music
    </a>

    <a class="panel-item" href="upload.php">⬆ Upload Video</a>

    <a class="panel-item" href="upload_music.php">🎵 Upload Music</a>

    <a class="panel-item" href="my-comments.php">💬 My Comments</a>

</div>

<?php if ($currentUser["role"] == "admin") { ?>

<div class="admin-box">

    <div class="admin-title">👑 Admin Panel</div>

    <a class="admin-item" href="settings.php">⚙ Manage Website</a>

    <a class="admin-item" href="pending.php">📥 Pending Uploads</a>

    <a class="admin-item" href="users.php">👥 Users</a>

</div>

<?php } ?>

<a class="panel-item" href="logout.php">🚪 Logout</a>

</div>

<script src="music.js"></script>

<script>
/* ===== Profile photo preview ===== */
(function() {
    const input = document.getElementById("profilePictureInput");
    const preview = document.getElementById("profilePhotoPreview");
    const placeholder = document.getElementById("profilePhotoPlaceholder");

    if (!input || !preview || !placeholder) {
        return;
    }

    input.addEventListener("change", function() {
        const file = input.files && input.files[0];

        if (!file) {
            return;
        }

        if (file.size > 8 * 1024 * 1024) {
            alert("Image size must not exceed 8 MB.");
            input.value = "";
            return;
        }

        if (!file.type || file.type.indexOf("image/") !== 0) {
            alert("Please choose an image file.");
            input.value = "";
            return;
        }

        const reader = new FileReader();

        reader.onload = function(event) {
            preview.onload = function() {
                preview.hidden = false;
                placeholder.hidden = true;
            };

            preview.onerror = function() {
                preview.hidden = true;
                placeholder.hidden = false;
                alert("This image format may not be supported by your browser.");
            };

            preview.src = event.target.result;
        };

        reader.readAsDataURL(file);
    });
})();

/* ===== Hide the player when no track is selected ===== */
(function() {
    const player = document.getElementById("panelMusicPlayer");

    if (!player) {
        return;
    }

    function updatePlayerVisibility() {
        const playerText = (player.innerText || player.textContent || "").toLowerCase();
        const hasNoMusicMessage = playerText.includes("no music");

        player.classList.toggle("panel-player-hidden", hasNoMusicMessage);
    }

    updatePlayerVisibility();

    const observer = new MutationObserver(updatePlayerVisibility);

    observer.observe(player, {
        childList: true,
        subtree: true,
        characterData: true
    });
})();

/* ===== Mobile click fix ===== */
document.addEventListener("pointerdown", function(event) {
    const element = event.target.closest("a, button, [role='button']");

    if (element) {
        element.style.webkitTapHighlightColor = "transparent";
    }
});

document.addEventListener("touchend", function(event) {
    const element = event.target.closest("a, button, [role='button']");

    if (element) {
        requestAnimationFrame(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        });
    }
}, { passive: true });

document.addEventListener("click", function(event) {
    const element = event.target.closest("a, button, [role='button']");

    if (element) {
        requestAnimationFrame(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        });
    }
});
</script>

</body>
</html>