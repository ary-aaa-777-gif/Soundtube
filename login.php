<?php
session_start();

$userFile = "users.json";
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = trim($_POST["password"] ?? "");
    $remember = isset($_POST["remember"]);

    if ($username == "" || $password == "") {

        $message = "❌ Please fill all fields";

    } else {

        if (file_exists($userFile)) {

            $users = json_decode(
                file_get_contents($userFile),
                true
            );

        } else {

            $users = [];

        }

        if (!is_array($users)) {
            $users = [];
        }

        $found = false;

        foreach ($users as $index => $user) {

            if (
                strtolower($user["username"])
                ===
                strtolower($username)
            ) {

                $found = true;

                if (
                    password_verify(
                        $password,
                        $user["password"]
                    )
                ) {

                    session_regenerate_id(true);

                    $_SESSION["user_id"] = $user["id"];
                    $_SESSION["username"] = $user["username"];
                    $_SESSION["role"] = $user["role"];

                    // ساخت توکن جدید
                    $token = bin2hex(
                        random_bytes(32)
                    );

                    $users[$index]["token"] = $token;

                    if ($remember) {

                        setcookie(
                            "remember_token",
                            $token,
                            time() + 60 * 60 * 24 * 30,
                            "/"
                        );

                    } else {

                        setcookie(
                            "remember_token",
                            "",
                            time() - 3600,
                            "/"
                        );

                    }

                    file_put_contents(
                        $userFile,
                        json_encode(
                            $users,
                            JSON_PRETTY_PRINT |
                            JSON_UNESCAPED_UNICODE
                        )
                    );

                    header("Location: index.php");
                    exit;

                } else {

                    $message = "❌ Incorrect password";

                }

                break;

            }

        }

        if (!$found) {
            $message = "❌ Username not found";
        }

    }

}
?>

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Login</title>

<link rel="stylesheet" href="style.css">

<style>
/* ===== Modern glass login ===== */

* {
    box-sizing: border-box;
}

html {
    min-height: 100%;
    -webkit-tap-highlight-color: transparent !important;
}

body.login-page {
    position: relative;
    isolation: isolate;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    width: 100%;
    min-height: 100vh;
    min-height: 100svh;
    margin: 0 !important;
    padding: 26px 18px !important;
    overflow-x: hidden;
    background:
        radial-gradient(
            ellipse at 15% 15%,
            rgba(133, 62, 190, .25),
            transparent 42%
        ),
        radial-gradient(
            ellipse at 90% 85%,
            rgba(77, 43, 156, .22),
            transparent 38%
        ),
        linear-gradient(
            145deg,
            #100817 0%,
            #190b25 48%,
            #0d101b 100%
        ) !important;
    color: #f8f4ff;
    font-family: Arial, Helvetica, sans-serif;
}

/* Soft background lights */
body.login-page::before,
body.login-page::after {
    position: fixed;
    z-index: -1;
    width: 230px;
    height: 230px;
    content: "";
    border-radius: 50%;
    filter: blur(75px);
    opacity: .35;
    pointer-events: none;
}

body.login-page::before {
    top: 5%;
    left: -100px;
    background: #9333ea;
}

body.login-page::after {
    right: -100px;
    bottom: 4%;
    background: #4f46e5;
}

/* Login wrapper */
.login-shell {
    position: relative;
    width: 100%;
    max-width: 440px;
    margin: auto;
}

/* Glass card */
.login-card {
    width: 100%;
    padding: 34px 28px 30px;
    border: 1px solid rgba(214, 177, 255, .25);
    border-radius: 28px;
    background: linear-gradient(
        145deg,
        rgba(255, 255, 255, .105),
        rgba(255, 255, 255, .035)
    );
    box-shadow:
        0 24px 70px rgba(0, 0, 0, .32),
        inset 0 1px 0 rgba(255, 255, 255, .10);
    -webkit-backdrop-filter: blur(22px);
    backdrop-filter: blur(22px);
}

/* Icon */
.login-logo {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 74px;
    height: 74px;
    margin: 0 auto 18px;
    border: 1px solid rgba(216, 180, 254, .35);
    border-radius: 23px;
    background: linear-gradient(
        145deg,
        rgba(168, 85, 247, .32),
        rgba(91, 33, 182, .12)
    );
    color: #e9d5ff;
    box-shadow: 0 8px 28px rgba(147, 51, 234, .17);
}

.login-logo svg {
    display: block;
    width: 38px;
    height: 38px;
}

.login-card h1 {
    margin: 0 0 8px !important;
    color: #fff !important;
    font-size: 30px !important;
    font-weight: 750;
    line-height: 1.35;
    text-align: center;
}

.login-subtitle {
    margin: 0 0 28px;
    color: rgba(238, 226, 250, .68);
    font-size: 14px;
    line-height: 1.8;
    text-align: center;
}

/* Error messages */
.login-message {
    margin: 0 0 16px !important;
    padding: 10px 12px;
    border: 1px solid rgba(248, 113, 113, .28);
    border-radius: 12px;
    background: rgba(127, 29, 29, .18);
    color: #fecaca !important;
    font-size: 14px;
    line-height: 1.7;
    text-align: center;
    overflow-wrap: anywhere;
}

/* Form fields */
.login-form {
    display: flex;
    flex-direction: column;
    gap: 15px;
    width: 100%;
    margin: 0;
}

.login-field {
    display: flex;
    flex-direction: column;
    gap: 8px;
    width: 100%;
}

.login-field label {
    color: #e9ddf5;
    font-size: 14px;
    font-weight: 600;
    text-align: right;
}

body.login-page .login-form input[type="text"],
body.login-page .login-form input[type="password"] {
    display: block;
    width: 100% !important;
    min-width: 0;
    height: 53px;
    margin: 0 !important;
    padding: 0 15px !important;
    border: 1px solid rgba(220, 190, 255, .19) !important;
    border-radius: 15px !important;
    outline: none !important;
    background: rgba(11, 8, 20, .38) !important;
    color: #fff !important;
    font-family: inherit;
    font-size: 15px !important;
    box-shadow: inset 0 1px 2px rgba(0, 0, 0, .08);
    transition:
        border-color .2s ease,
        background .2s ease,
        box-shadow .2s ease;
}

body.login-page .login-form input[type="text"]::placeholder,
body.login-page .login-form input[type="password"]::placeholder {
    color: rgba(232, 220, 245, .45) !important;
    opacity: 1;
}

body.login-page .login-form input[type="text"]:focus,
body.login-page .login-form input[type="password"]:focus {
    border-color: rgba(192, 132, 252, .85) !important;
    background: rgba(23, 12, 36, .72) !important;
    box-shadow: 0 0 0 3px rgba(168, 85, 247, .12) !important;
}

/* Remember me */
.remember-row {
    display: flex;
    align-items: center;
    justify-content: flex-start;
    gap: 10px;
    width: 100%;
    margin: 1px 0 3px;
    padding: 4px 1px;
    color: #e7dcef;
    font-size: 14px;
    line-height: 1.6;
    cursor: pointer;
}

body.login-page .remember-row input[type="checkbox"] {
    flex: 0 0 17px;
    width: 17px !important;
    height: 17px !important;
    margin: 0 !important;
    accent-color: #a855f7;
    cursor: pointer;
}

/* Main button */
body.login-page .login-form button[type="submit"] {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 100% !important;
    min-height: 53px;
    margin: 4px 0 0 !important;
    padding: 13px 18px !important;
    border: 1px solid rgba(233, 213, 255, .25) !important;
    border-radius: 15px !important;
    background: linear-gradient(
        110deg,
        #9333ea,
        #7c3aed 55%,
        #6d28d9
    ) !important;
    color: #fff !important;
    font-family: inherit;
    font-size: 16px !important;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 10px 24px rgba(124, 58, 237, .23);
    transition: transform .18s ease, filter .18s ease;
}

body.login-page .login-form button[type="submit"]:hover {
    filter: brightness(1.08);
}

body.login-page .login-form button[type="submit"]:active {
    transform: scale(.99);
}

/* Register link */
.login-register {
    margin: 24px 0 0;
    text-align: center;
    color: rgba(238, 226, 250, .65);
    font-size: 14px;
    line-height: 1.8;
}

.login-register a {
    display: inline-block;
    margin-top: 5px;
    color: #d8b4fe !important;
    font-weight: 700;
    text-decoration: none !important;
    text-underline-offset: 4px;
}

.login-register a:hover {
    color: #fff !important;
    text-decoration: underline !important;
}

/* Mobile interaction fix */
body.login-page a,
body.login-page button,
body.login-page input,
body.login-page label {
    -webkit-tap-highlight-color: transparent !important;
}

body.login-page a,
body.login-page button {
    touch-action: manipulation;
}

body.login-page a:focus,
body.login-page button:focus,
body.login-page button:focus-visible {
    -webkit-tap-highlight-color: transparent !important;
}

/* Small screens */
@media (max-width: 420px) {
    body.login-page {
        padding: 20px 14px !important;
    }

    .login-card {
        padding: 28px 20px 25px;
        border-radius: 24px;
    }

    .login-logo {
        width: 66px;
        height: 66px;
        border-radius: 20px;
    }

    .login-card h1 {
        font-size: 27px !important;
    }

    .login-subtitle {
        margin-bottom: 24px;
    }
}

@media (prefers-reduced-motion: reduce) {
    body.login-page *,
    body.login-page *::before,
    body.login-page *::after {
        transition: none !important;
    }
}
</style>
</head>

<body class="login-page">

<div class="login-shell">
    <main class="login-card">

        <div class="login-logo" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none">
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
        </div>

        <h1>Welcome Back</h1>

        <p class="login-subtitle">
            Login to your account
        </p>

        <p class="login-message"><?php echo $message; ?></p>

        <form class="login-form" method="post">

            <div class="login-field">
                <label for="username">Username</label>

                <input
                    id="username"
                    type="text"
                    name="username"
                    placeholder="Enter your username"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="login-field">
                <label for="password">Password</label>

                <input
                    id="password"
                    type="password"
                    name="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <label class="remember-row">
                <input
                    type="checkbox"
                    name="remember"
                    checked
                >
                <span>Keep me logged in</span>
            </label>

            <button type="submit">
                Login
            </button>

        </form>

        <div class="login-register">
            Don't have an account?
            <br>

            <a href="register.php">Create new account</a>
        </div>

    </main>
</div>

<script>
/* ===== Mobile click fix ===== */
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