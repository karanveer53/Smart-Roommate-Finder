<?php

session_start();

require_once "config/database.php";
require_once "includes/mailer.php";
require_once "includes/csrf.php";
require_once "includes/email_encryption.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF SECURITY CHECK
    verify_csrf();

    // GET FORM DATA
    $name = trim($_POST["name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";
    $role = $_POST["role"] ?? "";

    // VALIDATION
    if (
        $name === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === "" ||
        $role === ""
    ) {

        $message = "Please fill all required fields.";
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

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } elseif (!in_array($role, ["student", "owner"], true)) {

        $message = "Invalid account type.";
        $message_type = "error";

    } else {

        try {

            // CHECK DATABASE CONNECTION
            $active_database = $pdo->query(
                "SELECT DATABASE()"
            )->fetchColumn();

            if ($active_database !== "smart_roommate_finder") {

                throw new RuntimeException(
                    "Incorrect database connection. Connected database: " .
                    $active_database
                );
            }

            // GENERATE EMAIL LOOKUP HASH
            $lookup_hash = getEmailLookupHash($email);

            // CHECK EXISTING EMAIL
            $stmt = $pdo->prepare(
                "SELECT id, email_verified
                 FROM users
                 WHERE email_lookup_hash = ?
                    OR LOWER(TRIM(email)) = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $lookup_hash,
                $email
            ]);

            $existing_user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing_user) {

                if ((int)$existing_user["email_verified"] === 0) {

                    $message =
                        "This email is already registered but not verified. " .
                        "Please complete email verification.";

                } else {

                    $message =
                        "An account with this email already exists.";
                }

                $message_type = "error";

            } else {

                // HASH PASSWORD
                $hashed_password = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                // GENERATE OTP
                $otp = (string) random_int(100000, 999999);

                $otp_expiry = date(
                    "Y-m-d H:i:s",
                    time() + (10 * 60)
                );

                // ENCRYPT EMAIL
                $encrypted_email = encryptEmail($email);

                // CREATE ACCOUNT
                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (
                        name,
                        email,
                        email_lookup_hash,
                        password,
                        role,
                        email_verified,
                        otp_code,
                        otp_expires_at
                    )
                    VALUES (?, ?, ?, ?, ?, 0, ?, ?)"
                );

                $stmt->execute([
                    $name,
                    $encrypted_email,
                    $lookup_hash,
                    $hashed_password,
                    $role,
                    $otp,
                    $otp_expiry
                ]);

                $user_id = (int)$pdo->lastInsertId();

                // SEND OTP EMAIL
                $email_sent = sendOTPEmail($email, $otp);

                if (!$email_sent) {

                    // DELETE ACCOUNT IF EMAIL SENDING FAILS
                    $delete = $pdo->prepare(
                        "DELETE FROM users WHERE id = ?"
                    );

                    $delete->execute([$user_id]);

                    $message =
                        "Registration failed because the verification email " .
                        "could not be sent. Please check your email configuration.";

                    $message_type = "error";

                } else {

                    // STORE OTP SESSION
                    $_SESSION["otp_user_id"] = $user_id;
                    $_SESSION["otp_email"] = $email;

                    // REDIRECT TO OTP VERIFICATION
                    header("Location: verify_otp.php");
                    exit;
                }
            }

        } catch (PDOException $e) {

            error_log(
                "Registration database error: " . $e->getMessage()
            );

            if ($e->getCode() === "23000") {

                $message =
                    "This email may already be registered. Please try logging in.";

            } else {

                $message =
                    "A database error occurred during registration. Please try again.";
            }

            $message_type = "error";

        } catch (Throwable $e) {

            error_log(
                "Registration error: " . $e->getMessage()
            );

            if (strpos(
                $e->getMessage(),
                "Incorrect database connection"
            ) !== false) {

                $message =
                    "Your application is connected to the wrong database. " .
                    "Please check config/database.php.";

            } else {

                $message =
                    "Registration could not be completed. Please try again.";
            }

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

    <title>Register - Smart Roommate Finder</title>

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
            width: 440px;
            max-width: 92%;
            margin: 50px auto;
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

        input[type="text"],
        input[type="email"],
        input[type="password"] {
            width: 100%;
            padding: 12px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font-size: 15px;
        }

        .role-title {
            margin-top: 18px;
            margin-bottom: 8px;
            font-weight: bold;
        }

        .role-container {
            display: flex;
            gap: 12px;
        }

        .role-option {
            flex: 1;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 13px;
            cursor: pointer;
            text-align: center;
            font-weight: normal;
            margin: 0;
        }

        .role-option:hover {
            border-color: #2563eb;
            background: #f8fbff;
        }

        .role-option input {
            margin-right: 6px;
        }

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

        .login-link {
            text-align: center;
            margin-top: 20px;
        }

        .login-link a {
            color: #2563eb;
            text-decoration: none;
        }

        .password-hint {
            color: #666;
            font-size: 12px;
            margin-top: 6px;
            line-height: 1.5;
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Create Account</h1>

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

    <form method="POST" id="registerForm">

        <?php echo csrf_input(); ?>

        <label for="name">
            Full Name
        </label>

        <input
            type="text"
            id="name"
            name="name"
            required
        >

        <label for="email">
            Email Address
        </label>

        <input
            type="email"
            id="email"
            name="email"
            maxlength="150"
            pattern="[A-Za-z][A-Za-z0-9._%+-]*@[A-Za-z0-9.-]+\.[A-Za-z]{2,}"
            title="Email must start with an English letter and have a valid email format."
            required
        >

        <div class="role-title">
            Account Type
        </div>

        <div class="role-container">

            <label class="role-option">

                <input
                    type="radio"
                    name="role"
                    value="student"
                    required
                >

                Student

            </label>

            <label class="role-option">

                <input
                    type="radio"
                    name="role"
                    value="owner"
                    required
                >

                Property Owner

            </label>

        </div>

        <label for="password">
            Password
        </label>

        <input
            type="password"
            id="password"
            name="password"
            minlength="6"
            required
        >

        <div class="password-hint">
            Minimum 6 characters, at least 1 digit and 1 special symbol.
        </div>

        <label for="confirm_password">
            Confirm Password
        </label>

        <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            minlength="6"
            required
        >

        <button type="submit">
            Create Account
        </button>

    </form>

    <div class="login-link">

        Already have an account?

        <a href="login.php">
            Login
        </a>

    </div>

</div>

<script>

document.getElementById("registerForm").addEventListener("submit", function(event) {

    const email = document.getElementById("email").value.trim();
    const password = document.getElementById("password").value;
    const confirmPassword = document.getElementById("confirm_password").value;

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

    if (password !== confirmPassword) {
        event.preventDefault();
        alert("Passwords do not match.");
        return;
    }

});

</script>

</body>

</html>
