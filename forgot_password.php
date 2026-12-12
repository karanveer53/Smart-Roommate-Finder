
<?php

session_start();

require_once "config/database.php";
require_once "includes/mailer.php";
require_once "includes/csrf.php";
require_once "includes/email_encryption.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF security check
    verify_csrf();

    $email = strtolower(trim($_POST["email"] ?? ""));

    // Validate email
    if ($email === "") {

        $message = "Please enter your email address.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } else {

        try {

            // Calculate the lookup hash for encrypted email accounts
            $email_lookup_hash = getEmailLookupHash($email);

            // Find the registered user.
            // Supports encrypted emails and old plaintext emails.
            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    name,
                    email,
                    email_verified,
                    status
                 FROM users
                 WHERE email_lookup_hash = ?
                    OR LOWER(TRIM(email)) = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $email_lookup_hash,
                $email
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$user) {

                $message = "No account was found with this email address.";
                $message_type = "error";

            } elseif ($user["status"] !== "active") {

                $message = "This account has been blocked.";
                $message_type = "error";

            } elseif ((int)$user["email_verified"] !== 1) {

                $message = "Please verify your email before resetting your password.";
                $message_type = "error";

            } else {

                // Generate a secure 6-digit OTP
                $otp = (string) random_int(100000, 999999);

                // OTP expires after 10 minutes
                $otp_expiry = date(
                    "Y-m-d H:i:s",
                    time() + (10 * 60)
                );

                // Store OTP in the database
                $update = $pdo->prepare(
                    "UPDATE users
                     SET otp_code = ?,
                         otp_expires_at = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $otp,
                    $otp_expiry,
                    $user["id"]
                ]);

                // Send OTP to the email entered by the user.
                // This is readable even when the database email is encrypted.
                $email_sent = sendOTPEmail($email, $otp);

                if (!$email_sent) {

                    // Clear OTP if sending fails
                    $clear = $pdo->prepare(
                        "UPDATE users
                         SET otp_code = NULL,
                             otp_expires_at = NULL
                         WHERE id = ?"
                    );

                    $clear->execute([$user["id"]]);

                    $message =
                        "The verification email could not be sent. " .
                        "Please try again later.";

                    $message_type = "error";

                } else {

                    // Store reset details in the session
                    $_SESSION["reset_user_id"] = (int) $user["id"];

                    // Keep the readable email in the session.
                    // Do not store the encrypted database value here.
                    $_SESSION["reset_email"] = $email;

                    // Redirect to the OTP/password reset page
                    header("Location: reset_password.php");
                    exit;
                }
            }

        } catch (Throwable $e) {

            // Log technical details without showing them to the user
            error_log("Forgot password error: " . $e->getMessage());

            $message = "Something went wrong. Please try again later.";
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

    <title>Forgot Password - Smart Roommate Finder</title>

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
            width: 430px;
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
            line-height: 1.5;
            margin-bottom: 25px;
        }

        label {
            display: block;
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

        button {
            width: 100%;
            margin-top: 22px;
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

        .back-link {
            text-align: center;
            margin-top: 20px;
        }

        .back-link a {
            color: #2563eb;
            text-decoration: none;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

    </style>

</head>

<body>

<div class="container">

    <h1>Forgot Password?</h1>

    <p class="subtitle">
        Enter your registered email address.
        We will send you a password reset OTP.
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

    <form method="POST">

        <?php echo csrf_input(); ?>

        <label for="email">Email Address</label>

        <input
            type="email"
            id="email"
            name="email"
            placeholder="Enter your registered email"
            autocomplete="email"
            maxlength="150"
            required
        >

        <button type="submit">
            Send Reset OTP
        </button>

    </form>

    <div class="back-link">
        <a href="login.php">← Back to Login</a>
    </div>

</div>

</body>

</html>
