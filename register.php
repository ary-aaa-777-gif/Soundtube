
<?php
require_once __DIR__ . '/auth.php';

if ($isLoggedIn) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf_register'])) {
    $_SESSION['csrf_register'] = bin2hex(random_bytes(32));
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (!is_string($csrf) || !hash_equals($_SESSION['csrf_register'], $csrf)) {
        $message = 'Invalid request. Please refresh the page and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $message = 'Please enter both username and password.';
        } elseif (
            (function_exists('mb_strlen') ? mb_strlen($username, 'UTF-8') : strlen($username)) > 80
        ) {
            $message = 'Username cannot exceed 80 characters.';
        } elseif (strlen($password) < 6) {
            $message = 'Password must be at least 6 characters long.';
        } else {
            try {
                $check = $pdo->prepare(
                    'SELECT id FROM users
                     WHERE LOWER(username) = LOWER(:username)
                     LIMIT 1'
                );

                $check->execute(['username' => $username]);

                if ($check->fetch()) {
                    $message = 'This username is already taken.';
                } else {
                    $insert = $pdo->prepare(
                        'INSERT INTO users (username, password_hash, role)
                         VALUES (:username, :password_hash, :role)'
                    );

                    $insert->execute([
                        'username' => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'role' => 'user'
                    ]);

                    unset($_SESSION['csrf_register']);

                    header('Location: login.php?registered=1');
                    exit;
                }

            } catch (PDOException $e) {
                error_log('Soundtube registration error: ' . $e->getMessage());
                $message = 'Registration failed. Please try again later.';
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
    <title>Create Account | Soundtube</title>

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

        .register-card {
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

        .register-submit {
            width: 100%;
            height: 49px;
            border: 0;
            border-radius: 12px;
            background: linear-gradient(100deg,#6488ff,#9a5be2);
            color: white;
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
            margin-top: 8px;
            transition: transform .2s, filter .2s;
        }

        .register-submit:hover {
            filter: brightness(1.08);
        }

        .register-submit:active {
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
            .register-card {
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

<main class="register-card">

    <header class="brand">
        <div class="brand-mark">A</div>
        <h1>Create your account</h1>
        <p class="subtitle">Join Soundtube and enjoy your media library</p>
    </header>

    <?php if ($message !== ''): ?>
        <div class="message" role="alert">
            <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="register.php" autocomplete="on">

        <input
            type="hidden"
            name="csrf_token"
            value="<?= htmlspecialchars($_SESSION['csrf_register'], ENT_QUOTES, 'UTF-8') ?>"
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
                    minlength="6"
                    autocomplete="new-password"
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

        <button class="register-submit" type="submit">Create account</button>

    </form>

    <p class="bottom">
        Already have an account?
        <a href="login.php">Sign in</a>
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
