
<?php
require_once __DIR__ . '/auth.php';

if ($isLoggedIn) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf_login'])) {
    $_SESSION['csrf_login'] = bin2hex(random_bytes(32));
}

$message = '';

if (isset($_GET['registered'])) {
    $message = 'Your account has been created successfully. You can now sign in.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (!is_string($csrf) || !hash_equals($_SESSION['csrf_login'], $csrf)) {
        $message = 'Invalid request. Please refresh the page and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $remember = isset($_POST['remember']);

        if ($username === '' || $password === '') {
            $message = 'Please enter both username and password.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'SELECT id, username, password_hash, role
                     FROM users
                     WHERE LOWER(username) = LOWER(:username)
                     LIMIT 1'
                );

                $stmt->execute(['username' => $username]);
                $user = $stmt->fetch();

                if (!$user || !password_verify($password, $user['password_hash'])) {
                    $message = 'Incorrect username or password.';
                } else {

                    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                        $newHash = password_hash($password, PASSWORD_DEFAULT);

                        $rehash = $pdo->prepare(
                            'UPDATE users SET password_hash = :hash WHERE id = :id'
                        );

                        $rehash->execute([
                            'hash' => $newHash,
                            'id' => $user['id']
                        ]);
                    }

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['role'] = $user['role'];

                    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

                    if ($remember) {
                        $token = bin2hex(random_bytes(32));
                        $tokenHash = hash('sha256', $token);

                        $update = $pdo->prepare(
                            'UPDATE users
                             SET remember_token_hash = :token
                             WHERE id = :id'
                        );

                        $update->execute([
                            'token' => $tokenHash,
                            'id' => $user['id']
                        ]);

                        setcookie('remember_token', $token, [
                            'expires' => time() + (30 * 24 * 60 * 60),
                            'path' => '/',
                            'secure' => $secure,
                            'httponly' => true,
                            'samesite' => 'Lax'
                        ]);
                    } else {
                        setcookie('remember_token', '', [
                            'expires' => time() - 3600,
                            'path' => '/',
                            'secure' => $secure,
                            'httponly' => true,
                            'samesite' => 'Lax'
                        ]);
                    }

                    unset($_SESSION['csrf_login']);

                    header('Location: index.php');
                    exit;
                }

            } catch (PDOException $e) {
                error_log('Soundtube login error: ' . $e->getMessage());
                $message = 'Login is currently unavailable. Please try again later.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Soundtube</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 22px;
            background:
                radial-gradient(circle at 15% 15%, #263d68 0, transparent 36%),
                radial-gradient(circle at 85% 85%, #542d58 0, transparent 34%),
                #090d18;
            color: #f5f7ff;
            font-family: Arial, sans-serif;
        }

        .login-card {
            width: 100%;
            max-width: 420px;
            padding: 34px 28px;
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 24px;
            background: rgba(255,255,255,.075);
            box-shadow: 0 24px 70px rgba(0,0,0,.38);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }

        .brand {
            text-align: center;
            margin-bottom: 28px;
        }

        .brand-mark {
            width: 54px;
            height: 54px;
            margin: 0 auto 13px;
            border-radius: 17px;
            display: grid;
            place-items: center;
            background: linear-gradient(135deg,#6b8cff,#a15bdf);
            font-size: 25px;
            font-weight: 800;
            box-shadow: 0 9px 28px #667fff44;
        }

        h1 {
            font-size: 25px;
            margin: 0 0 8px;
        }

        .subtitle {
            color: #aeb8ce;
            font-size: 14px;
            margin: 0;
        }

        .field {
            margin: 18px 0;
        }

        .field label {
            display: block;
            font-size: 13px;
            color: #cbd3e4;
            margin-bottom: 8px;
        }

        .field input {
            width: 100%;
            height: 49px;
            border: 1px solid rgba(255,255,255,.13);
            border-radius: 12px;
            padding: 0 14px;
            background: rgba(5,9,20,.48);
            color: #fff;
            font-size: 15px;
            outline: none;
        }

        .field input:focus {
            border-color: #829aff;
            box-shadow: 0 0 0 3px #829aff22;
        }

        .password-wrap {
            position: relative;
        }

        .password-wrap input {
            padding-right: 68px;
        }

        .password-toggle {
            position: absolute;
            right: 9px;
            top: 50%;
            transform: translateY(-50%);
            width: auto;
            height: 34px;
            padding: 0 9px;
            border: 1px solid rgba(255,255,255,.10);
            border-radius: 8px;
            background: rgba(255,255,255,.07);
            color: #aebeff;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background .2s, border-color .2s;
        }

        .password-toggle:hover {
            background: rgba(130,154,255,.15);
            border-color: rgba(130,154,255,.35);
        }

        .remember {
            display: flex;
            align-items: center;
            gap: 11px;
            color: #c3cbe0;
            font-size: 13px;
            margin: 17px 0 21px;
            cursor: pointer;
            user-select: none;
        }

        .remember input {
            position: absolute;
            opacity: 0;
            width: 1px;
            height: 1px;
        }

        .custom-check {
            width: 19px;
            height: 19px;
            flex: 0 0 19px;
            display: grid;
            place-items: center;
            border: 1px solid rgba(255,255,255,.25);
            border-radius: 6px;
            background: rgba(5,9,20,.45);
            transition: all .2s ease;
        }

        .custom-check::after {
            content: "";
            width: 5px;
            height: 9px;
            border: solid white;
            border-width: 0 2px 2px 0;
            transform: rotate(45deg) scale(0);
            margin-top: -2px;
            transition: transform .18s ease;
        }

        .remember input:checked + .custom-check {
            background: linear-gradient(135deg,#6488ff,#9a5be2);
            border-color: transparent;
            box-shadow: 0 3px 12px #829aff44;
        }

        .remember input:checked + .custom-check::after {
            transform: rotate(45deg) scale(1);
        }

        .remember input:focus-visible + .custom-check {
            outline: 2px solid #a9bbff;
            outline-offset: 3px;
        }

        .remember-text {
            line-height: 1.4;
        }

        .login-submit {
            width: 100%;
            height: 49px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(100deg,#6488ff,#9a5be2);
            color: white;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            transition: transform .2s, filter .2s;
        }

        .login-submit:hover {
            filter: brightness(1.08);
        }

        .login-submit:active {
            transform: scale(.99);
        }

        .message {
            padding: 11px 13px;
            border-radius: 11px;
            background: #ff55551b;
            border: 1px solid #ff777744;
            color: #ffb5b5;
            font-size: 13px;
            line-height: 1.7;
            margin-bottom: 15px;
        }

        .bottom {
            text-align: center;
            color: #aeb8ce;
            font-size: 13px;
            margin: 22px 0 0;
        }

        .bottom a {
            color: #a9bbff;
            text-decoration: none;
            font-weight: 700;
        }

        .bottom a:hover {
            text-decoration: underline;
        }

        @media(max-width:420px) {
            .login-card {
                padding: 29px 21px;
                border-radius: 20px;
            }

            h1 {
                font-size: 23px;
            }
        }
    </style>
</head>

<body>

<main class="login-card">

    <header class="brand">
        <div class="brand-mark">S</div>
        <h1>Welcome back</h1>
        <p class="subtitle">Sign in to continue to Soundtube</p>
    </header>

    <?php if ($message !== ''): ?>
        <div class="message" role="alert">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="login.php" autocomplete="on">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_login'], ENT_QUOTES, 'UTF-8') ?>"
        >

        <div class="field">
            <label for="username">Username</label>
            <input
                id="username"
                name="username"
                type="text"
                maxlength="80"
                autocomplete="username"
                required
            >
        </div>

        <div class="field">
            <label for="password">Password</label>

            <div class="password-wrap">
                <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                >

                <button
                    class="password-toggle"
                    type="button"
                    data-password-toggle="password"
                    aria-label="Show password"
                    aria-pressed="false"
                >Show</button>
            </div>
        </div>

        <label class="remember">
            <input type="checkbox" name="remember" value="1">
            <span class="custom-check" aria-hidden="true"></span>
            <span class="remember-text">Keep me logged in</span>
        </label>

        <button class="login-submit" type="submit">Sign in</button>

    </form>

    <p class="bottom">
        Don't have an account?
        <a href="register.php">Create account</a>
    </p>

</main>

<script>
document.querySelectorAll('[data-password-toggle]').forEach(function(button) {
    button.addEventListener('click', function() {
        const input = document.getElementById(button.dataset.passwordToggle);
        const isHidden = input.type === 'password';

        input.type = isHidden ? 'text' : 'password';
        button.textContent = isHidden ? 'Hide' : 'Show';
        button.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
    });
});
</script>

</body>
</html>
