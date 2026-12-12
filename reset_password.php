<?php

session_start();

require_once "config/database.php";
require_once "includes/mailer.php";
require_once "includes/csrf.php";

$message = "";
$message_type = "";


// --------------------------------------------------
// CHECK RESET SESSION
// --------------------------------------------------

if (
    !isset($_SESSION["reset_user_id"]) ||
    !isset($_SESSION["reset_email"])
) {
    header("Location: forgot_password.php");
    exit;
}

$user_id = (int) $_SESSION["reset_user_id"];
$reset_email = $_SESSION["reset_email"];


// --------------------------------------------------
// FORM PROCESSING
// --------------------------------------------------

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF SECURITY CHECK
    verify_csrf();

    $action = $_POST["action"] ?? "reset";


    // ==================================================
    // RESEND PASSWORD RESET OTP
    // ==================================================

    if ($action === "resend") {

        try {

            // Find user by ID.
            // Do not compare email because the database email
            // may now be encrypted.

            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    email_verified,
                    status
                 FROM users
                 WHERE id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $user_id
            ]);

            $user = $stmt->fetch(PDO::FETCH_ASSOC);


            if (!$user) {

                $message = "Account not found.";
                $message_type = "error";


            } elseif ($user["status"] !== "active") {

                $message = "This account has been blocked.";
                $message_type = "error";


            } elseif ((int) $user["email_verified"] !== 1) {

                $message =
                    "Please verify your email before resetting your password.";

                $message_type = "error";


            } else {


                // --------------------------------------------------
                // GENERATE NEW OTP
                // --------------------------------------------------

                $new_otp = (string) random_int(
                    100000,
                    999999
                );


                // OTP valid for 10 minutes

                $new_expiry = date(
                    "Y-m-d H:i:s",
                    time() + (10 * 60)
                );


                // --------------------------------------------------
                // SAVE NEW OTP
                // --------------------------------------------------

                $update = $pdo->prepare(
                    "UPDATE users
                     SET
                        otp_code = ?,
                        otp_expires_at = ?
                     WHERE id = ?"
                );

                $update->execute([
                    $new_otp,
                    $new_expiry,
                    $user_id
                ]);


                // --------------------------------------------------
                // SEND NEW OTP
                // --------------------------------------------------

                // Use the readable email from the reset session.
                // Do not use the encrypted database email.

                $email_sent = sendOTPEmail(
                    $reset_email,
                    $new_otp
                );


                if (!$email_sent) {

                    // Clear OTP if email sending fails

                    $clear = $pdo->prepare(
                        "UPDATE users
                         SET
                            otp_code = NULL,
                            otp_expires_at = NULL
                         WHERE id = ?"
                    );

                    $clear->execute([
                        $user_id
                    ]);


                    $message =
                        "The new OTP could not be sent. " .
                        "Please try again.";

                    $message_type = "error";


                } else {

                    $message =
                        "A new OTP has been sent to your email. " .
                        "It is valid for 10 minutes.";

                    $message_type = "success";

                }

            }

        } catch (Throwable $e) {

            // Log technical details without exposing them to users

            error_log(
                "Reset password resend error: " .
                $e->getMessage()
            );

            $message =
                "Something went wrong while sending the OTP. Please try again.";

            $message_type = "error";

        }


    // ==================================================
    // RESET PASSWORD
    // ==================================================

    } else {

        $otp = trim(
            $_POST["otp"] ?? ""
        );

        $new_password =
            $_POST["new_password"] ?? "";

        $confirm_password =
            $_POST["confirm_password"] ?? "";


        // --------------------------------------------------
        // VALIDATION
        // --------------------------------------------------

        if (
            $otp === "" ||
            $new_password === "" ||
            $confirm_password === ""
        ) {

            $message = "Please fill all fields.";
            $message_type = "error";


        } elseif (
            !preg_match(
                '/^[0-9]{6}$/',
                $otp
            )
        ) {

            $message =
                "OTP must contain exactly 6 digits.";

            $message_type = "error";


        } elseif (
            strlen($new_password) < 8
        ) {

            $message =
                "Password must contain at least 8 characters.";

            $message_type = "error";


        } elseif (
            $new_password !== $confirm_password
        ) {

            $message =
                "Passwords do not match.";

            $message_type = "error";


        } else {


            // --------------------------------------------------
            // GET USER RESET DATA
            // --------------------------------------------------

            try {

                // Find reset data by ID only.
                // This supports accounts with encrypted emails.

                $stmt = $pdo->prepare(
                    "SELECT
                        id,
                        otp_code,
                        otp_expires_at
                     FROM users
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->execute([
                    $user_id
                ]);

                $user = $stmt->fetch(PDO::FETCH_ASSOC);


                // --------------------------------------------------
                // CHECK USER
                // --------------------------------------------------

                if (!$user) {

                    $message =
                        "Invalid password reset request.";

                    $message_type = "error";


                } elseif (
                    empty($user["otp_code"]) ||
                    empty($user["otp_expires_at"])
                ) {

                    $message =
                        "No active password reset OTP was found. " .
                        "Please request a new OTP.";

                    $message_type = "error";


                } elseif (
                    strtotime($user["otp_expires_at"]) < time()
                ) {

                    $message =
                        "This OTP has expired. " .
                        "Please request a new OTP.";

                    $message_type = "error";


                } elseif (
                    !hash_equals(
                        (string) $user["otp_code"],
                        $otp
                    )
                ) {

                    $message = "Invalid OTP.";
                    $message_type = "error";


                } else {


                    // --------------------------------------------------
                    // RESET PASSWORD
                    // --------------------------------------------------

                    // Store a password hash, never the plain password.

                    $hashed_password = password_hash(
                        $new_password,
                        PASSWORD_DEFAULT
                    );


                    // Update password and clear OTP

                    $update = $pdo->prepare(
                        "UPDATE users
                         SET
                            password = ?,
                            otp_code = NULL,
                            otp_expires_at = NULL
                         WHERE id = ?"
                    );

                    $update->execute([
                        $hashed_password,
                        $user_id
                    ]);


                    // --------------------------------------------------
                    // CLEAR RESET SESSION
                    // --------------------------------------------------

                    unset(
                        $_SESSION["reset_user_id"],
                        $_SESSION["reset_email"]
                    );


                    // --------------------------------------------------
                    // SUCCESS
                    // --------------------------------------------------

                    header(
                        "Location: login.php?reset=success"
                    );

                    exit;

                }

            } catch (Throwable $e) {

                error_log(
                    "Reset password error: " .
                    $e->getMessage()
                );

                $message =
                    "Something went wrong. Please try again.";

                $message_type = "error";

            }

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
        Reset Password - Smart Roommate Finder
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

            width: 450px;

            max-width: 92%;

            margin: 60px auto;

            background: white;

            padding: 32px;

            border-radius: 14px;

            box-shadow:
                0 8px 30px rgba(0,0,0,0.08);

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


        .email-box {

            background: #f3f4f6;

            padding: 12px;

            border-radius: 7px;

            text-align: center;

            margin-bottom: 20px;

            word-break: break-word;

            color: #374151;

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


        .otp-input {

            letter-spacing: 5px;

            text-align: center;

            font-size: 20px;

            font-weight: bold;

        }


        .hint {

            margin-top: 6px;

            color: #777;

            font-size: 13px;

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


        .resend-button {

            background: #6b7280;

            margin-top: 12px;

        }


        .resend-button:hover {

            background: #4b5563;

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


        .resend-info {

            text-align: center;

            color: #777;

            font-size: 13px;

            margin-top: 15px;

            line-height: 1.5;

        }


        @media (max-width: 480px) {

            .container {

                margin: 25px auto;

                padding: 24px;

            }

        }

    </style>

</head>


<body>


<div class="container">


    <h1>
        Reset Password
    </h1>


    <p class="subtitle">

        Enter the OTP sent to your email
        and create a new password.

    </p>


    <div class="email-box">

        OTP sent to:

        <strong>

            <?php echo htmlspecialchars(
                $reset_email,
                ENT_QUOTES,
                "UTF-8"
            ); ?>

        </strong>

    </div>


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


    <!-- RESET PASSWORD FORM -->

    <form method="POST">

        <?php echo csrf_input(); ?>


        <input
            type="hidden"
            name="action"
            value="reset"
        >


        <!-- OTP -->

        <label for="otp">

            Enter OTP

        </label>


        <input
            type="text"
            id="otp"
            name="otp"
            class="otp-input"
            maxlength="6"
            minlength="6"
            pattern="[0-9]{6}"
            inputmode="numeric"
            autocomplete="one-time-code"
            placeholder="6-digit OTP"
            required
        >


        <div class="hint">

            The OTP is valid for 10 minutes.

        </div>


        <!-- NEW PASSWORD -->

        <label for="new_password">

            New Password

        </label>


        <input
            type="password"
            id="new_password"
            name="new_password"
            minlength="8"
            autocomplete="new-password"
            placeholder="Enter new password"
            required
        >


        <!-- CONFIRM PASSWORD -->

        <label for="confirm_password">

            Confirm New Password

        </label>


        <input
            type="password"
            id="confirm_password"
            name="confirm_password"
            minlength="8"
            autocomplete="new-password"
            placeholder="Confirm new password"
            required
        >


        <button type="submit">

            Reset Password

        </button>


    </form>


    <!-- RESEND OTP FORM -->

    <form method="POST">

        <?php echo csrf_input(); ?>


        <input
            type="hidden"
            name="action"
            value="resend"
        >


        <button
            type="submit"
            class="resend-button"
        >

            Resend OTP

        </button>


    </form>


    <div class="resend-info">

        Didn't receive the OTP?

        Click <strong>Resend OTP</strong>
        to receive a new code.

        <br>

        The new OTP will be valid for 10 minutes.

    </div>


    <div class="back-link">

        <a href="login.php">

            ← Back to Login

        </a>

    </div>


</div>


</body>

</html>