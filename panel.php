
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn || empty($currentUser["id"])) {
    header("Location: login.php");
    exit;
}

$allowedThemes = ["dark", "red", "blue", "purple", "light"];
$theme = $_COOKIE["theme"] ?? "dark";

if (!in_array($theme, $allowedThemes, true)) {
    $theme = "dark";
}

$username = (string)($currentUser["username"] ?? "User");
$role = (string)($currentUser["role"] ?? "user");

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

function panelEscape($value): string {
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

<title>User Panel | SoundTube</title>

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

.panel-page {
    width: 100%;
    max-width: 790px;
    margin: 0 auto;
    padding: 18px 15px 40px;
}

.panel-profile {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 100%;
    margin: 0 auto 20px;
    padding: 24px 16px;
    border: 1px solid rgba(203,156,255,.35);
    border-radius: 25px;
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

.panel-avatar {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 94px;
    height: 94px;
    overflow: hidden;
    border: 2px solid rgba(216,180,254,.85);
    border-radius: 50%;
    background: linear-gradient(145deg,#39204b,#20122f);
    box-shadow:
        0 0 0 5px rgba(168,85,247,.09),
        0 9px 22px rgba(0,0,0,.2);
}

.panel-avatar img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.panel-avatar svg {
    width: 44px;
    height: 44px;
    color: #d8b4fe;
}

.panel-username {
    max-width: 100%;
    margin-top: 13px;
    color: var(--text, #fff);
    font-size: clamp(23px,5vw,29px);
    font-weight: 750;
    text-align: center;
    overflow-wrap: anywhere;
}

.panel-role {
    margin-top: 6px;
    color: var(--text, #fff);
    font-size: 13px;
    opacity: .75;
}

.panel-heading {
    margin: 25px 3px 13px;
    color: var(--text, #fff);
    font-size: 16px;
    font-weight: 700;
}

.panel-menu {
    display: flex;
    flex-direction: column;
    gap: 10px;
    width: 100%;
}

.panel-row {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 10px;
    width: 100%;
}

.panel-item {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    width: 100%;
    min-width: 0;
    min-height: 57px;
    margin: 0 !important;
    padding: 11px 9px !important;
    border: 1px solid rgba(190,133,244,.28) !important;
    border-radius: 16px !important;
    background: rgba(91,45,117,.17) !important;
    color: var(--text,#f9f4ff) !important;
    text-align: center;
    text-decoration: none !important;
    font-family: inherit;
    font-size: clamp(12px,3.4vw,14px) !important;
    font-weight: 650;
    line-height: 1.4;
    overflow-wrap: anywhere;
    transition:
        background .2s ease,
        border-color .2s ease,
        transform .2s ease;
    -webkit-tap-highlight-color: transparent;
}

.panel-item:hover {
    background: rgba(138,72,181,.27) !important;
    border-color: rgba(205,155,255,.6) !important;
}

.panel-item:active {
    transform: scale(.985);
}

.panel-item .panel-icon {
    flex: 0 0 auto;
    font-size: 19px;
    line-height: 1;
}

.panel-item.primary {
    border-color: rgba(192,132,252,.42) !important;
    background: linear-gradient(
        110deg,
        rgba(147,51,234,.23),
        rgba(109,40,217,.16)
    ) !important;
}

.admin-box {
    width: 100%;
    margin: 25px auto 18px;
    padding: 18px 14px;
    border: 1px solid rgba(183,105,255,.34);
    border-radius: 22px;
    background: linear-gradient(
        145deg,
        rgba(101,57,128,.19),
        rgba(39,18,55,.60)
    );
    backdrop-filter: blur(20px);
    -webkit-backdrop-filter: blur(20px);
}

.admin-title {
    margin: 0 0 13px;
    color: #c084fc;
    text-align: center;
    font-size: 21px;
    font-weight: 750;
}

.admin-links {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 9px;
}

.admin-item {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 48px;
    padding: 10px;
    border: 1px solid rgba(183,105,255,.2);
    border-radius: 13px;
    background: rgba(12,10,17,.4);
    color: #fff;
    text-align: center;
    text-decoration: none;
    font-size: 13px;
    line-height: 1.4;
}

.logout-item {
    margin-top: 18px !important;
    border-color: rgba(248,113,113,.25) !important;
    background: rgba(127,29,29,.13) !important;
}

@media (max-width: 380px) {
    .panel-page {
        padding: 14px 11px 30px;
    }

    .panel-row {
        gap: 8px;
    }

    .panel-item {
        min-height: 53px;
        gap: 6px;
        padding: 9px 5px !important;
        font-size: 12px !important;
    }

    .panel-item .panel-icon {
        font-size: 17px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .panel-item {
        transition: none;
    }
}
</style>
</head>

<body class="<?php echo panelEscape($theme); ?>">

<div class="panel-page">

    <?php include __DIR__ . "/panel-player.php"; ?>

    <section class="panel-profile">

        <div class="panel-avatar">
            <?php if ($profileImage !== ""): ?>
                <img
                    src="<?php echo panelEscape($profileImage); ?>"
                    alt="Profile photo"
                >
            <?php else: ?>
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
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

        <div class="panel-username">
            <?php echo panelEscape($username); ?>
        </div>

        <div class="panel-role">
            <?php echo $role === "admin" ? "👑 Admin" : "👤 User"; ?>
        </div>

    </section>

    <h2 class="panel-heading">Your Library</h2>

    <nav class="panel-menu">

        <!-- Row 1 -->
        <div class="panel-row">
            <a class="panel-item primary" href="index.php">
                <span class="panel-icon">🏠</span>
                Home
            </a>

            <a class="panel-item primary" href="music.php">
                <span class="panel-icon">🎵</span>
                Music
            </a>
        </div>

        <!-- Row 2 -->
        <div class="panel-row">
            <a class="panel-item" href="my-comments.php">
                <span class="panel-icon">💬</span>
                My Comments
            </a>

            <a class="panel-item" href="profile.php">
                <span class="panel-icon">👤</span>
                Profile Picture
            </a>
        </div>

        <!-- Row 3 -->
        <div class="panel-row">
            <a class="panel-item" href="index.php?saved=1">
                <span class="panel-icon">🔖</span>
                Saved Videos
            </a>

            <a class="panel-item" href="index.php?liked=1">
                <span class="panel-icon">❤️</span>
                Liked Videos
            </a>
        </div>

        <!-- Row 4 -->
        <div class="panel-row">
            <a class="panel-item" href="music.php?saved=1">
                <span class="panel-icon">🔖</span>
                Saved Music
            </a>

            <a class="panel-item" href="music.php?liked=1">
                <span class="panel-icon">💜</span>
                Liked Music
            </a>
        </div>

        <!-- Row 5 -->
        <div class="panel-row">
            <a class="panel-item" href="upload.php">
                <span class="panel-icon">⬆️</span>
                Upload Video
            </a>

            <a class="panel-item" href="upload_music.php">
                <span class="panel-icon">🎼</span>
                Upload Music
            </a>
        </div>

    </nav>

    <?php if ($role === "admin"): ?>
        <section class="admin-box">

            <h2 class="admin-title">👑 Admin Panel</h2>

            <div class="admin-links">
                <a class="admin-item" href="settings.php">
                    ⚙ Manage Website
                </a>

                <a class="admin-item" href="pending.php">
                    📥 Pending Uploads
                </a>

                <a class="admin-item" href="users.php">
                    👥 Users
                </a>
            </div>

        </section>
    <?php endif; ?>

    <a class="panel-item logout-item" href="logout.php">
        <span class="panel-icon">🚪</span>
        Logout
    </a>

</div>

</body>
</html>
