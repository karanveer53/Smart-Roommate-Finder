<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";
require_once "includes/email_encryption.php";

$message = "";
$message_type = "";

// --------------------------------------------------
// Password Reset Success Message
// --------------------------------------------------

if (
    isset($_GET["reset"]) &&
    $_GET["reset"] === "success"
) {
    $message = "Password reset successfully. You can now login with your new password.";
    $message_type = "success";
}

// --------------------------------------------------
// Remember Me Cookie
// --------------------------------------------------

$remembered_email = "";

if (isset($_COOKIE["remember_email"])) {
    $remembered_email = $_COOKIE["remember_email"];

    if (!filter_var($remembered_email, FILTER_VALIDATE_EMAIL)) {
        $remembered_email = "";
    }
}

// --------------------------------------------------
// Login
// --------------------------------------------------

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF SECURITY CHECK
    verify_csrf();

    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $remember_me = isset($_POST["remember_me"]);

    // --------------------------------------------------
    // VALIDATION
    // --------------------------------------------------

    if ($email === "" || $password === "") {

        $message = "Please enter email and password.";
        $message_type = "error";

    } elseif (!preg_match('/^[a-zA-Z]/', $email)) {

        $message = "Email must start with an English letter. It cannot start with a number or special character.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif (strlen($password) < 6) {

        $message = "Password must contain at least 6 characters.";
        $message_type = "error";

    } elseif (!preg_match('/[0-9]/', $password)) {

        $message = "Password must contain at least one digit.";
        $message_type = "error";

    } elseif (!preg_match('/[^a-zA-Z0-9]/', $password)) {

        $message = "Password must contain at least one special symbol.";
        $message_type = "error";

    } elseif (strcasecmp($password, $email) === 0) {

        $message = "Password cannot be the same as your email address.";
        $message_type = "error";

    } else {

        try {

            // --------------------------------------------------
            // FIND USER
            // Supports encrypted emails and old plaintext emails
            // --------------------------------------------------

            $lookup_hash = getEmailLookupHash($email);

            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    name,
                    email,
                    password,
                    role,
                    status,
                    email_verified
                 FROM users
                 WHERE email_lookup_hash = ?
                    OR LOWER(TRIM(email)) = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $lookup_hash,
                $email
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // --------------------------------------------------
            // CHECK USER
            // --------------------------------------------------

            if (!$user) {

                $message = "Invalid email or password.";
                $message_type = "error";

            } elseif ($user["status"] !== "active") {

                $message = "Your account has been blocked.";
                $message_type = "error";

            } elseif ((int)$user["email_verified"] !== 1) {

                $message = "Please verify your email before logging in.";
                $message_type = "error";

            } elseif (
                !password_verify(
                    $password,
                    $user["password"]
                )
            ) {

                $message = "Invalid email or password.";
                $message_type = "error";

            } else {

                // --------------------------------------------------
                // LOGIN SUCCESS
                // --------------------------------------------------

                session_regenerate_id(true);

                $_SESSION["user_id"] = (int)$user["id"];
                $_SESSION["user_name"] = $user["name"];

                // Keep readable email in session
                $_SESSION["user_email"] = $email;

                $_SESSION["user_role"] = $user["role"];

                // --------------------------------------------------
                // REMEMBER EMAIL
                // --------------------------------------------------

                if ($remember_me) {

                    setcookie(
                        "remember_email",
                        $email,
                        [
                            "expires" => time() + (30 * 24 * 60 * 60),
                            "path" => "/",
                            "httponly" => true,
                            "samesite" => "Lax"
                        ]
                    );

                } else {

                    setcookie(
                        "remember_email",
                        "",
                        [
                            "expires" => time() - 3600,
                            "path" => "/",
                            "httponly" => true,
                            "samesite" => "Lax"
                        ]
                    );
                }

                // --------------------------------------------------
                // REDIRECT ACCORDING TO ROLE
                // --------------------------------------------------

                if ($user["role"] === "student") {

                    header("Location: index.php");
                    exit;

                } elseif ($user["role"] === "owner") {

                    header("Location: owner_dashboard.php");
                    exit;

                } else {

                    session_destroy();

                    $message = "Invalid account role.";
                    $message_type = "error";
                }
            }

        } catch (Throwable $e) {

            // Log technical details on server
            error_log("Login error: " . $e->getMessage());

            $message = "A login error occurred. Please try again.";
            $message_type = "error";
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Login - Smart Roommate Finder
    </title>

    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7fb;
        }

        .container {
            width: 420px;
            max-width: 92%;
            margin: 70px auto;
            background: white;
            padding: 32px;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
        }

        h1 {
            text-align: center;
            margin-bottom: 8px;
        }

        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 25px;
        }

        label {
            display: block;
            margin-top: 15px;
            margin-bottom: 7px;
            font-weight: bold;
        }

        input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font-size: 15px;
        }

        input:focus {
            outline: none;
            border-color: #2563eb;
        }

        /* REMEMBER ME */

        .remember-row {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-top: 15px;
            color: #555;
            font-size: 14px;
        }

        .remember-row input {
            width: auto;
            margin: 0;
            cursor: pointer;
        }

        .remember-row label {
            margin: 0;
            font-weight: normal;
            cursor: pointer;
        }

        /* FORGOT PASSWORD */

        .forgot-password {
            text-align: right;
            margin-top: 8px;
        }

        .forgot-password a {
            color: #2563eb;
            text-decoration: none;
            font-size: 14px;
        }

        .forgot-password a:hover {
            text-decoration: underline;
        }

        /* LOGIN BUTTON */

        button {
            width: 100%;
            margin-top: 25px;
            padding: 13px;
            border: none;
            border-radius: 7px;
            background: #2563eb;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #1d4ed8;
        }

        /* MESSAGE */

        .message {
            padding: 11px;
            border-radius: 7px;
            margin-bottom: 15px;
            text-align: center;
            line-height: 1.5;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        /* REGISTER */

        .register-link {
            text-align: center;
            margin-top: 20px;
        }

        .register-link a {
            color: #2563eb;
            text-decoration: none;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

    </style>

</head>

<body>

<div class="container">

    <h1>
        Welcome Back
    </h1>

    <p class="subtitle">
        Smart Roommate Finder
    </p>

    <?php if ($message !== ""): ?>

        <div class="message <?php echo htmlspecialchars(
            $message_type,
            ENT_QUOTES,
            "UTF-8"
        ); ?>">

            <?php echo htmlspecialchars(
                $message,
                ENT_QUOTES,
                "UTF-8"
            ); ?>

        </div>

    <?php endif; ?>

    <form method="POST" id="loginForm">

        <!-- CSRF SECURITY TOKEN -->

        <?php echo csrf_input(); ?>

        <!-- EMAIL -->

        <label for="email">
            Email Address
        </label>

        <input
            type="email"
            id="email"
            name="email"
            value="<?php echo htmlspecialchars(
                $remembered_email,
                ENT_QUOTES,
                "UTF-8"
            ); ?>"
            pattern="[A-Za-z][A-Za-z0-9._%+-]*@[A-Za-z0-9.-]+\.[A-Za-z]{2,}"
            title="Email must start with an English letter and have a valid email format."
            autocomplete="username"
            required
        >

        <!-- PASSWORD -->

        <label for="password">
            Password
        </label>

        <input
            type="password"
            id="password"
            name="password"
            minlength="6"
            autocomplete="current-password"
            required
        >

        <!-- FORGOT PASSWORD -->

        <div class="forgot-password">

            <a href="forgot_password.php">
                Forgot Password?
            </a>

        </div>

        <!-- REMEMBER ME -->

        <div class="remember-row">

            <input
                type="checkbox"
                id="remember_me"
                name="remember_me"
                <?php
                if ($remembered_email !== "") {
                    echo "checked";
                }
                ?>
            >

            <label for="remember_me">
                Remember my email
            </label>

        </div>

        <!-- LOGIN -->

        <button type="submit">
            Login
        </button>

    </form>

    <div class="register-link">

        Don't have an account?

        <a href="register.php">
            Create Account
        </a>

    </div>

</div>

<script>

document.getElementById("loginForm").addEventListener("submit", function(event) {

    const email = document.getElementById("email").value.trim();
    const password = document.getElementById("password").value;

    const emailPattern = /^[A-Za-z][A-Za-z0-9._%+-]*@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/;

    if (!emailPattern.test(email)) {

        event.preventDefault();

        alert("Email must start with an English letter and must have a valid email format.");

        return;
    }

    if (password.length < 6) {

        event.preventDefault();

        alert("Password must contain at least 6 characters.");

        return;
    }

    if (!/[0-9]/.test(password)) {

        event.preventDefault();

        alert("Password must contain at least one digit.");

        return;
    }

    if (!/[^a-zA-Z0-9]/.test(password)) {

        event.preventDefault();

        alert("Password must contain at least one special symbol.");

        return;
    }

    if (password.toLowerCase() === email.toLowerCase()) {

        event.preventDefault();

        alert("Password cannot be the same as your email address.");

        return;
    }

});

</script>

</body>
</html>
