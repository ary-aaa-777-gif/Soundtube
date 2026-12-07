
<?php

require_once __DIR__ . '/auth.php';

if (!$isLoggedIn) {
    header('Location: login.php');
    exit;
}

if (($currentUser['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Access Denied');
}

$users = [];
$dbError = false;

try {

    $sql = "
        SELECT
            u.id,
            u.username,
            u.role,
            u.profile_image,

            (SELECT COUNT(*)
             FROM user_video_likes vl
             WHERE vl.user_id = u.id) AS liked_videos,

            (SELECT COUNT(*)
             FROM user_video_saves vs
             WHERE vs.user_id = u.id) AS saved_videos,

            (SELECT COUNT(*)
             FROM user_music_likes ml
             WHERE ml.user_id = u.id) AS liked_music,

            (SELECT COUNT(*)
             FROM user_music_saves ms
             WHERE ms.user_id = u.id) AS saved_music

        FROM users u
        ORDER BY u.id DESC
    ";

    $stmt = $pdo->query($sql);
    $users = $stmt->fetchAll();

} catch (PDOException $e) {

    error_log('Soundtube users panel error: ' . $e->getMessage());
    $dbError = true;

}

$theme = $_COOKIE['theme'] ?? 'dark';
$theme = preg_replace('/[^a-zA-Z0-9_-]/', '', $theme);

?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Users | Soundtube</title>

<link rel="stylesheet" href="style.css">

<style>

.users-list {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 16px;
    margin-top: 20px;
}

.user-card {
    padding: 20px;
    border-radius: 16px;
    background: var(--card-bg, rgba(128,128,128,.08));
    border: 1px solid var(--border-color, rgba(128,128,128,.2));
    min-width: 0;
    overflow: hidden;
}

.profile-icon {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    margin: 0 auto 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    background: rgba(128,128,128,.15);
    font-size: 30px;
}

.profile-icon img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.user-card h3 {
    text-align: center;
    margin: 8px 0;
    overflow-wrap: anywhere;
}

.user-card > p {
    text-align: center;
    opacity: .8;
    margin: 8px 0 18px;
}

.user-stats {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 9px;
    margin: 15px 0;
}

.user-stats span {
    display: block;
    padding: 10px 8px;
    border-radius: 10px;
    background: rgba(128,128,128,.1);
    font-size: 12px;
    text-align: center;
    overflow-wrap: anywhere;
}

.user-actions {
    display: flex;
    gap: 9px;
    margin-top: 17px;
}

.user-actions a {
    flex: 1;
    text-align: center;
    text-decoration: none;
    padding: 11px 7px;
    border-radius: 9px;
    font-size: 12px;
    min-width: 0;
}

.role-user-btn {
    background: rgba(90,130,255,.15);
    color: #7799ff;
}

.delete-user-btn {
    background: rgba(255,70,70,.12);
    color: #ff7777;
}

.users-message {
    padding: 18px;
    margin-top: 20px;
    border-radius: 12px;
    background: rgba(255,70,70,.1);
    color: #e77b7b;
    text-align: center;
}

.users-count {
    text-align: center;
    opacity: .7;
    font-size: 13px;
    margin-top: 10px;
}

@media(max-width:480px) {

    .users-list {
        grid-template-columns: 1fr;
    }

    .user-card {
        padding: 17px;
    }

}

</style>

</head>

<body class="<?= htmlspecialchars($theme, ENT_QUOTES, 'UTF-8') ?>">

<div class="container">

    <header class="panel-header">

        <h2>👥 Users</h2>

        <a class="back-btn" href="panel.php">
            ← Back
        </a>

    </header>

    <?php if ($dbError): ?>

        <div class="users-message">
            خطا در دریافت اطلاعات کاربران از دیتابیس.
            لطفاً اتصال MySQL و جدول‌های کاربران را بررسی کنید.
        </div>

    <?php else: ?>

        <div class="users-count">
            Total Users: <?= count($users) ?>
        </div>

        <div class="users-list">

            <?php if (count($users) === 0): ?>

                <div class="upload-box">
                    <h2>No Users Found</h2>
                </div>

            <?php endif; ?>

            <?php foreach ($users as $user): ?>

                <?php

                $username = $user['username'] ?? 'Unknown';
                $role = $user['role'] ?? 'user';
                $profileImage = $user['profile_image'] ?? '';

                $liked = (int)($user['liked_videos'] ?? 0);
                $saved = (int)($user['saved_videos'] ?? 0);
                $likedMusic = (int)($user['liked_music'] ?? 0);
                $savedMusic = (int)($user['saved_music'] ?? 0);

                ?>

                <div class="user-card">

                    <div class="profile-icon">

                        <?php if ($profileImage !== ''): ?>

                            <img
                                src="<?= htmlspecialchars($profileImage, ENT_QUOTES, 'UTF-8') ?>"
                                alt="Profile"
                                loading="lazy"
                                onerror="this.style.display='none';this.parentElement.textContent='👤';"
                            >

                        <?php else: ?>

                            👤

                        <?php endif; ?>

                    </div>

                    <h3>
                        <?= htmlspecialchars($username, ENT_QUOTES, 'UTF-8') ?>
                    </h3>

                    <p>

                        <?php if ($role === 'admin'): ?>

                            👑 Admin

                        <?php else: ?>

                            👤 User

                        <?php endif; ?>

                    </p>

                    <div class="user-stats">

                        <span>
                            ❤️ Videos:
                            <?= $liked ?>
                        </span>

                        <span>
                            🔖 Saved:
                            <?= $saved ?>
                        </span>

                        <span>
                            🎵 Liked Music:
                            <?= $likedMusic ?>
                        </span>

                        <span>
                            🎧 Saved Music:
                            <?= $savedMusic ?>
                        </span>

                    </div>

                    <?php if ($username !== ($currentUser['username'] ?? '')): ?>

                        <div class="user-actions">

                            <a
                                class="role-user-btn"
                                href="change-role.php?username=<?= urlencode($username) ?>"
                                onclick="return confirm('Change user role?');"
                            >
                                👑 Change Role
                            </a>

                            <a
                                class="delete-user-btn"
                                href="delete-user.php?username=<?= urlencode($username) ?>"
                                onclick="return confirm('Delete this user?');"
                            >
                                🗑 Delete User
                            </a>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <?php include __DIR__ . '/bottom-nav.php'; ?>

</div>

<script>

document.addEventListener("touchend", function(event) {

    let element = event.target.closest("a, button, [role='button']");

    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        }, 0);
    }

}, { passive: true });

document.addEventListener("click", function(event) {

    let element = event.target.closest("a, button, [role='button']");

    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        }, 0);
    }

});

</script>

</body>
</html>
