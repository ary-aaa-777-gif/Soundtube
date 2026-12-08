
<?php
require_once __DIR__ . "/auth.php";

if (!$isLoggedIn) {
    header("Location: login.php");
    exit;
}

if (($currentUser["role"] ?? "") !== "admin") {
    http_response_code(403);
    exit("Access Denied");
}

if (empty($_SESSION["csrf_admin_actions"])) {
    $_SESSION["csrf_admin_actions"] = bin2hex(random_bytes(32));
}

$adminActionToken = $_SESSION["csrf_admin_actions"];

$users = [];
$dbError = false;

try {
    $sql = "
        SELECT
            u.id,
            u.username,
            u.role,
            u.profile_image,
            (SELECT COUNT(*) FROM user_video_likes vl WHERE vl.user_id = u.id) AS liked_videos,
            (SELECT COUNT(*) FROM user_video_saves vs WHERE vs.user_id = u.id) AS saved_videos,
            (SELECT COUNT(*) FROM user_music_likes ml WHERE ml.user_id = u.id) AS liked_music,
            (SELECT COUNT(*) FROM user_music_saves ms WHERE ms.user_id = u.id) AS saved_music
        FROM users u
        ORDER BY u.id DESC
    ";

    $stmt = $pdo->query($sql);
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log("[SoundTube Users] " . $e->getMessage());
    $dbError = true;
}

$theme = $_COOKIE["theme"] ?? "dark";

if (!in_array($theme, ["dark", "red", "blue", "purple", "light"], true)) {
    $theme = "dark";
}

function usersEscape($value): string {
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
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Users | SoundTube</title>
<link rel="stylesheet" href="style.css">

<style>
.users-page {
    width:100%;
    max-width:1000px;
    margin:15px auto 35px;
    padding:0 14px;
    box-sizing:border-box;
}

.users-header {
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:20px;
}

.users-header h1 {
    margin:0;
    color:var(--text);
    font-size:23px;
}

.users-back {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    min-height:43px;
    padding:0 17px;
    border-radius:13px;
    background:var(--card2);
    color:var(--text);
    text-decoration:none;
    font-size:13px;
}

.users-count {
    margin:12px 0 18px;
    color:var(--muted);
    text-align:center;
    font-size:13px;
}

.users-list {
    display:grid;
    grid-template-columns:repeat(auto-fit,minmax(260px,1fr));
    gap:15px;
}

.user-card {
    min-width:0;
    padding:20px;
    border:1px solid var(--border);
    border-radius:19px;
    background:var(--card);
    box-shadow:0 10px 28px rgba(0,0,0,.10);
    box-sizing:border-box;
}

.user-avatar {
    width:68px;
    height:68px;
    margin:0 auto 12px;
    display:flex;
    align-items:center;
    justify-content:center;
    overflow:hidden;
    border-radius:50%;
    background:var(--card2);
    font-size:30px;
}

.user-avatar img {
    width:100%;
    height:100%;
    object-fit:cover;
}

.user-card h3 {
    margin:8px 0;
    color:var(--text);
    text-align:center;
    overflow-wrap:anywhere;
}

.user-role {
    margin:0 0 16px;
    color:var(--muted);
    text-align:center;
    font-size:13px;
}

.user-stats {
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:8px;
    margin:15px 0;
}

.user-stats span {
    padding:10px 7px;
    border-radius:11px;
    background:var(--card2);
    color:var(--text);
    text-align:center;
    font-size:12px;
    overflow-wrap:anywhere;
}

.user-actions {
    display:flex;
    gap:9px;
    margin-top:16px;
}

.user-actions form {
    flex:1;
    min-width:0;
    margin:0;
}

.user-actions button {
    width:100%;
    min-height:43px;
    padding:9px 6px;
    border:0;
    border-radius:11px;
    font-family:inherit;
    font-size:12px;
    cursor:pointer;
}

.role-user-btn {
    background:rgba(90,130,255,.15);
    color:#7799ff;
}

.delete-user-btn {
    background:rgba(255,70,70,.12);
    color:#ff7777;
}

.users-message {
    padding:17px;
    margin:18px 0;
    border:1px solid rgba(239,68,68,.25);
    border-radius:13px;
    background:rgba(239,68,68,.08);
    color:#ef7777;
    text-align:center;
    line-height:1.8;
}

.users-empty {
    padding:25px;
    border:1px dashed var(--border);
    border-radius:15px;
    color:var(--muted);
    text-align:center;
}

@media(max-width:480px) {
    .users-page {
        padding:0 10px;
    }

    .users-header h1 {
        font-size:20px;
    }

    .users-list {
        grid-template-columns:1fr;
    }

    .user-card {
        padding:17px;
    }
}

button,
a {
    -webkit-tap-highlight-color:transparent;
    touch-action:manipulation;
}
</style>
</head>

<body class="<?php echo usersEscape($theme); ?>">
<div class="container">
<main class="users-page">

<header class="users-header">
    <h1>👥 Users</h1>
    <a class="users-back" href="panel.php">← Back</a>
</header>

<?php if ($dbError): ?>

    <div class="users-message">
        Could not load users from MySQL. Please check the database connection.
    </div>

<?php else: ?>

    <div class="users-count">
        Total Users: <?php echo count($users); ?>
    </div>

    <?php if (!$users): ?>
        <div class="users-empty">No users found.</div>
    <?php else: ?>

        <div class="users-list">

        <?php foreach ($users as $user): ?>

            <?php
            $userId = (int)$user["id"];
            $username = (string)$user["username"];
            $role = (string)$user["role"];
            $profileImage = trim((string)($user["profile_image"] ?? ""));
            ?>

            <article class="user-card">

                <div class="user-avatar">
                    <?php if ($profileImage !== ""): ?>
                        <img
                            src="<?php echo usersEscape($profileImage); ?>"
                            alt="Profile"
                            loading="lazy"
                            onerror="this.remove();this.parentElement.textContent='👤';"
                        >
                    <?php else: ?>
                        👤
                    <?php endif; ?>
                </div>

                <h3><?php echo usersEscape($username); ?></h3>

                <p class="user-role">
                    <?php echo $role === "admin" ? "👑 Admin" : "👤 User"; ?>
                </p>

                <div class="user-stats">
                    <span>❤️ Liked Videos: <?php echo (int)$user["liked_videos"]; ?></span>
                    <span>🔖 Saved Videos: <?php echo (int)$user["saved_videos"]; ?></span>
                    <span>🎵 Liked Music: <?php echo (int)$user["liked_music"]; ?></span>
                    <span>🎧 Saved Music: <?php echo (int)$user["saved_music"]; ?></span>
                </div>

                <?php if ($userId !== (int)$currentUser["id"]): ?>

                    <div class="user-actions">

                        <form method="post" action="change-role.php"
                              onsubmit="return confirm('Change this user role?');">

                            <input type="hidden" name="username"
                                   value="<?php echo usersEscape($username); ?>">

                            <input type="hidden" name="csrf_token"
                                   value="<?php echo usersEscape($adminActionToken); ?>">

                            <button class="role-user-btn" type="submit">
                                👑 Change Role
                            </button>
                        </form>

                        <form method="post" action="delete-user.php"
                              onsubmit="return confirm('Permanently delete this user?');">

                            <input type="hidden" name="username"
                                   value="<?php echo usersEscape($username); ?>">

                            <input type="hidden" name="csrf_token"
                                   value="<?php echo usersEscape($adminActionToken); ?>">

                            <button class="delete-user-btn" type="submit">
                                🗑 Delete User
                            </button>
                        </form>

                    </div>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

        </div>

    <?php endif; ?>

<?php endif; ?>

<?php include __DIR__ . "/bottom-nav.php"; ?>

</main>
</div>

<script>
document.addEventListener("touchend", function(event) {
    const element = event.target.closest("a,button");

    if (element) {
        setTimeout(function() {
            if (document.activeElement === element) {
                element.blur();
            }
        }, 0);
    }
}, {passive:true});
</script>

</body>
</html>
