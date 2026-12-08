
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || empty($currentUser["id"])) {
    header("Location: login.php");
    exit;
}

if (empty($_SESSION["profile_upload_token"])) {
    $_SESSION["profile_upload_token"] = bin2hex(random_bytes(32));
}

$allowedThemes = ["dark", "red", "blue", "purple", "light"];
$theme = $_COOKIE["theme"] ?? "dark";

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

$message = (string)($_SESSION["profile_message"] ?? "");
unset($_SESSION["profile_message"]);

$profileImage = trim((string)($currentUser["profile_image"] ?? ""));

if (
    $profileImage === "" ||
    strpos($profileImage, "uploads/profile/") !== 0 ||
    strpos($profileImage, "..") !== false
) {
    $profileImage = "";
} else {
    $imagePath = __DIR__ . DIRECTORY_SEPARATOR .
        str_replace("/", DIRECTORY_SEPARATOR, $profileImage);

    if (!is_file($imagePath)) {
        $profileImage = "";
    } else {
        $profileImage .= "?v=" . filemtime($imagePath);
    }
}

function profilePageEscape($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Profile Picture | SoundTube</title>

<link rel="stylesheet" href="style.css">
<link rel="stylesheet" href="music.css">

<style>
* {
    box-sizing: border-box;
}

html,
body {
    min-height: 100%;
    overflow-x: hidden;
    -webkit-tap-highlight-color: transparent;
}

body {
    padding-top: 105px !important;
}

.profile-page {
    width: 100%;
    max-width: 570px;
    margin: 0 auto;
    padding: 18px 15px 40px;
}

.profile-header {
    margin: 0 0 18px;
    text-align: center;
}

.profile-header h1 {
    margin: 0;
    color: var(--text,#fff);
    font-size: clamp(23px,5vw,29px);
    font-weight: 750;
}

.profile-header p {
    margin: 8px 0 0;
    color: var(--muted,#aaa);
    font-size: 13px;
    line-height: 1.7;
}

.profile-card {
    width: 100%;
    padding: 25px 18px;
    border: 1px solid rgba(203,156,255,.35);
    border-radius: 24px;
    background: linear-gradient(
        140deg,
        rgba(151,91,190,.20),
        rgba(39,18,55,.60)
    );
    box-shadow:
        0 12px 32px rgba(0,0,0,.16),
        inset 0 1px 0 rgba(255,255,255,.06);
    backdrop-filter: blur(22px);
    -webkit-backdrop-filter: blur(22px);
}

.profile-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 132px;
    height: 132px;
    margin: 0 auto 16px;
    overflow: hidden;
    border: 2px solid rgba(216,180,254,.85);
    border-radius: 50%;
    background: linear-gradient(145deg,#39204b,#20122f);
    box-shadow:
        0 0 0 6px rgba(168,85,247,.09),
        0 10px 24px rgba(0,0,0,.2);
}

.profile-avatar img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.profile-avatar svg {
    width: 55px;
    height: 55px;
    color: #d8b4fe;
}

.profile-username {
    margin-bottom: 22px;
    color: var(--text,#fff);
    font-size: 19px;
    font-weight: 700;
    text-align: center;
    overflow-wrap: anywhere;
}

.profile-section-title {
    margin: 0 0 7px;
    color: #e9d5ff;
    font-size: 17px;
    font-weight: 700;
    text-align: center;
}

.profile-description {
    margin: 0 0 16px;
    color: rgba(237,222,250,.68);
    font-size: 12px;
    line-height: 1.8;
    text-align: center;
}

.profile-file {
    position: absolute !important;
    width: 1px !important;
    height: 1px !important;
    overflow: hidden !important;
    clip: rect(0,0,0,0) !important;
    white-space: nowrap !important;
}

.profile-preview-name {
    min-height: 20px;
    margin: 0 0 12px;
    color: var(--muted,#aaa);
    font-size: 12px;
    text-align: center;
    overflow-wrap: anywhere;
}

.profile-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 10px;
}

.profile-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    min-width: 0;
    min-height: 48px;
    padding: 11px 9px;
    border: 1px solid rgba(192,132,252,.35);
    border-radius: 13px;
    font-family: inherit;
    font-size: 13px;
    font-weight: 700;
    line-height: 1.4;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
    transition: filter .2s ease, transform .2s ease;
}

.profile-button:active {
    transform: scale(.985);
}

.profile-button svg {
    flex: 0 0 18px;
    width: 18px;
    height: 18px;
}

.profile-choose {
    background: rgba(168,85,247,.12);
    color: #e9d5ff;
}

.profile-save {
    border-color: rgba(233,213,255,.17);
    background: linear-gradient(110deg,#9333ea,#6d28d9);
    color: #fff;
}

.profile-delete {
    width: 100%;
    margin-top: 11px;
    border-color: rgba(248,113,113,.30);
    background: rgba(127,29,29,.17);
    color: #fca5a5;
}

.profile-message {
    margin: 14px 0 0;
    padding: 11px 12px;
    border: 1px solid rgba(192,132,252,.24);
    border-radius: 12px;
    background: rgba(91,45,117,.17);
    color: var(--text,#fff);
    font-size: 13px;
    line-height: 1.7;
    text-align: center;
    overflow-wrap: anywhere;
}

.profile-back {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 49px;
    margin-top: 14px;
    border: 1px solid rgba(190,133,244,.25);
    border-radius: 14px;
    background: rgba(91,45,117,.13);
    color: var(--text,#fff);
    text-decoration: none;
    font-size: 13px;
    font-weight: 650;
}

@media (max-width: 380px) {
    .profile-page {
        padding: 14px 11px 30px;
    }

    .profile-card {
        padding: 21px 12px;
    }

    .profile-actions {
        gap: 7px;
    }

    .profile-button {
        padding: 10px 5px;
        font-size: 12px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .profile-button {
        transition: none;
    }
}
</style>
</head>

<body class="<?php echo profilePageEscape($theme); ?>">

<div class="profile-page">

    <?php include __DIR__ . "/panel-player.php"; ?>

    <header class="profile-header">
        <h1>Profile Picture</h1>
        <p>Manage your SoundTube profile image</p>
    </header>

    <section class="profile-card">

        <div class="profile-avatar">
            <?php if ($profileImage !== ""): ?>
                <img
                    id="profilePreview"
                    src="<?php echo profilePageEscape($profileImage); ?>"
                    alt="Profile picture"
                >
            <?php else: ?>
                <img
                    id="profilePreview"
                    src=""
                    alt="Profile picture preview"
                    hidden
                >

                <svg
                    id="profilePlaceholder"
                    viewBox="0 0 24 24"
                    fill="none"
                    aria-hidden="true"
                >
                    <circle
                        cx="12"
                        cy="8"
                        r="4"
                        stroke="currentColor"
                        stroke-width="1.7"
                    />
                    <path
                        d="M4.5 20c.5-4 3.2-6 7.5-6s7 2 7.5 6"
                        stroke="currentColor"
                        stroke-width="1.7"
                        stroke-linecap="round"
                    />
                </svg>
            <?php endif; ?>
        </div>

        <div class="profile-username">
            <?php echo profilePageEscape($currentUser["username"] ?? "User"); ?>
        </div>

        <h2 class="profile-section-title">Change Profile Picture</h2>

        <p class="profile-description">
            Choose a JPG, PNG, WEBP or GIF image. Maximum file size: 8 MB.
        </p>

        <form
            id="profileForm"
            action="profile-photo.php"
            method="post"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="profile_upload_token"
                value="<?php echo profilePageEscape($_SESSION["profile_upload_token"]); ?>"
            >

            <input
                class="profile-file"
                type="file"
                name="profile_picture"
                id="profilePictureInput"
                accept="image/jpeg,image/png,image/webp,image/gif"
                required
            >

            <div class="profile-preview-name" id="selectedFileName">
                No image selected
            </div>

            <div class="profile-actions">

                <label
                    class="profile-button profile-choose"
                    for="profilePictureInput"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path
                            d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                    Choose Image
                </label>

                <button
                    class="profile-button profile-save"
                    type="submit"
                    name="update_profile_photo"
                    value="1"
                >
                    Save Photo
                </button>

            </div>

        </form>

        <?php if ($profileImage !== ""): ?>
            <form
                action="profile-photo.php"
                method="post"
                onsubmit="return confirm('Delete your current profile picture?');"
            >
                <input
                    type="hidden"
                    name="profile_upload_token"
                    value="<?php echo profilePageEscape($_SESSION["profile_upload_token"]); ?>"
                >

                <button
                    class="profile-button profile-delete"
                    type="submit"
                    name="delete_profile_photo"
                    value="1"
                >
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path
                            d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                    Delete Profile Picture
                </button>
            </form>
        <?php endif; ?>

        <?php if ($message !== ""): ?>
            <div class="profile-message">
                <?php echo profilePageEscape($message); ?>
            </div>
        <?php endif; ?>

    </section>

    <a class="profile-back" href="panel.php">
        ← Back to User Panel
    </a>

</div>

<script>
(function () {
    const input = document.getElementById("profilePictureInput");
    const preview = document.getElementById("profilePreview");
    const placeholder = document.getElementById("profilePlaceholder");
    const fileName = document.getElementById("selectedFileName");
    const form = document.getElementById("profileForm");

    if (!input || !preview || !fileName || !form) {
        return;
    }

    let previewUrl = null;

    input.addEventListener("change", function () {
        const file = input.files && input.files[0];

        if (!file) {
            fileName.textContent = "No image selected";
            return;
        }

        if (file.size > 8 * 1024 * 1024) {
            alert("Image size must not exceed 8 MB.");
            input.value = "";
            fileName.textContent = "No image selected";
            return;
        }

        const allowed = [
            "image/jpeg",
            "image/png",
            "image/webp",
            "image/gif"
        ];

        if (!allowed.includes(file.type)) {
            alert("Please choose a JPG, PNG, WEBP or GIF image.");
            input.value = "";
            fileName.textContent = "No image selected";
            return;
        }

        fileName.textContent = file.name;

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(file);

        preview.onload = function () {
            preview.hidden = false;

            if (placeholder) {
                placeholder.hidden = true;
            }
        };

        preview.onerror = function () {
            alert("Could not preview this image.");
        };

        preview.src = previewUrl;
    });

    form.addEventListener("submit", function () {
        const submitButton = form.querySelector('button[type="submit"]');

        if (submitButton) {
            submitButton.disabled = true;
            submitButton.textContent = "Saving...";
        }
    });

    window.addEventListener("beforeunload", function () {
        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }
    });
})();
</script>

</body>
</html>
