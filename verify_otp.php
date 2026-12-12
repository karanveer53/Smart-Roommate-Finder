
<?php

session_start();

require_once "config/database.php";
require_once "includes/mailer.php";
require_once "includes/csrf.php";

$message = "";
$message_type = "";

// This controls whether the Verify OTP form should disappear
$email_verified_successfully = false;


/*
|--------------------------------------------------------------------------
| CHECK OTP SESSION
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["otp_user_id"]) ||
    !isset($_SESSION["otp_email"])
) {
    header("Location: register.php");
    exit;
}

$user_id = (int) $_SESSION["otp_user_id"];
$email = $_SESSION["otp_email"];


/*
|--------------------------------------------------------------------------
| FORM PROCESSING
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF SECURITY CHECK
    verify_csrf();

    $action = $_POST["action"] ?? "verify";

    /*
    |--------------------------------------------------------------------------
    | RESEND OTP
    |--------------------------------------------------------------------------
    */

    if ($action === "resend") {

        // Find the account by ID.
        // Do not compare email because it may be encrypted.

        $stmt = $pdo->prepare(
            "SELECT
                id,
                email,
                email_verified
             FROM users
             WHERE id = ?
             LIMIT 1"
        );

        $stmt->execute([
            $user_id
        ]);

        $user = $stmt->fetch();


        if (!$user) {

            $message = "Account not found.";
            $message_type = "error";


        } elseif ((int)$user["email_verified"] === 1) {

            $message = "This email is already verified.";
            $message_type = "success";

            $email_verified_successfully = true;


        } else {

            /*
            |--------------------------------------------------------------
            | Generate New OTP
            |--------------------------------------------------------------
            */

            $new_otp = (string) random_int(100000, 999999);

            $new_expiry = date(
                "Y-m-d H:i:s",
                time() + (10 * 60)
            );


            /*
            |--------------------------------------------------------------
            | Save New OTP
            |--------------------------------------------------------------
            */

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


            /*
            |--------------------------------------------------------------
            | Send New OTP
            |--------------------------------------------------------------
            */

            // The session contains the readable email address.
            // Do not send the encrypted database value.

            $email_sent = sendOTPEmail(
                $email,
                $new_otp
            );


            if (!$email_sent) {

                // Clear OTP if email failed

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

                /*
                | IMPORTANT:
                | This is NOT email verification.
                | We still need to show the OTP input.
                */

                $message =
                    "A new OTP has been sent to your email. " .
                    "It is valid for 10 minutes.";

                $message_type = "success";

                $email_verified_successfully = false;

            }
        }


    /*
    |--------------------------------------------------------------------------
    | VERIFY OTP
    |--------------------------------------------------------------------------
    */

    } else {

        $otp = trim($_POST["otp"] ?? "");


        /*
        |------------------------------------------------------------------
        | Validation
        |------------------------------------------------------------------
        */

        if ($otp === "") {

            $message = "Please enter the OTP.";
            $message_type = "error";


        } elseif (!preg_match("/^[0-9]{6}$/", $otp)) {

            $message =
                "OTP must contain exactly 6 digits.";

            $message_type = "error";


        } else {

            /*
            |------------------------------------------------------------------
            | Get User
            |------------------------------------------------------------------
            */

            // Find the account using its ID.
            // Email comparison is not required here.

            $stmt = $pdo->prepare(
                "SELECT
                    id,
                    email_verified,
                    otp_code,
                    otp_expires_at
                 FROM users
                 WHERE id = ?
                 LIMIT 1"
            );

            $stmt->execute([
                $user_id
            ]);

            $user = $stmt->fetch();


            /*
            |------------------------------------------------------------------
            | Check Account
            |------------------------------------------------------------------
            */

            if (!$user) {

                $message = "Account not found.";
                $message_type = "error";


            } elseif ((int)$user["email_verified"] === 1) {

                $message =
                    "This email is already verified.";

                $message_type = "success";

                $email_verified_successfully = true;


            } elseif (
                empty($user["otp_code"]) ||
                empty($user["otp_expires_at"])
            ) {

                $message =
                    "OTP is not available. " .
                    "Please request a new OTP.";

                $message_type = "error";


            } elseif (
                strtotime($user["otp_expires_at"]) < time()
            ) {

                $message =
                    "OTP has expired. Please request a new OTP.";

                $message_type = "error";


            } elseif (
                !hash_equals(
                    (string)$user["otp_code"],
                    $otp
                )
            ) {

                $message =
                    "Incorrect OTP. Please try again.";

                $message_type = "error";


            } else {

                /*
                |--------------------------------------------------------------
                | OTP CORRECT
                |--------------------------------------------------------------
                */

                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET
                        email_verified = 1,
                        otp_code = NULL,
                        otp_expires_at = NULL
                     WHERE id = ?"
                );

                $stmt->execute([
                    $user_id
                ]);


                /*
                |--------------------------------------------------------------
                | Remove OTP Session
                |--------------------------------------------------------------
                */

                unset($_SESSION["otp_user_id"]);
                unset($_SESSION["otp_email"]);


                /*
                |--------------------------------------------------------------
                | Success
                |--------------------------------------------------------------
                */

                $message =
                    "Email verified successfully!";

                $message_type = "success";

                $email_verified_successfully = true;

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
        Verify Email - Smart Roommate Finder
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
            width: 430px;
            max-width: 92%;
            margin: 70px auto;
            background: white;
            padding: 35px;
            border-radius: 14px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
        }


        h1 {
            text-align: center;
            margin-bottom: 10px;
        }


        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 25px;
            line-height: 1.5;
        }


        .email {
            font-weight: bold;
            color: #2563eb;
            word-break: break-word;
        }


        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }


        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #ccc;
            border-radius: 7px;
            font-size: 18px;
            text-align: center;
            letter-spacing: 5px;
        }


        input:focus {
            outline: none;
            border-color: #2563eb;
        }


        button {
            width: 100%;
            margin-top: 20px;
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
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 20px;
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


        .login-button {
            display: block;
            text-align: center;
            margin-top: 18px;
            padding: 12px;
            background: #16a34a;
            color: white;
            text-decoration: none;
            border-radius: 7px;
            font-weight: bold;
        }


        .login-button:hover {
            background: #15803d;
        }


        .resend-info {
            text-align: center;
            color: #777;
            font-size: 13px;
            margin-top: 15px;
            line-height: 1.5;
        }

    </style>

</head>


<body>


<div class="container">


    <h1>
        Verify Your Email
    </h1>


    <p class="subtitle">

        Enter the 6-digit OTP sent to

        <br>

        <span class="email">

            <?php echo htmlspecialchars(
                $email,
                ENT_QUOTES,
                "UTF-8"
            ); ?>

        </span>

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


    <?php if (!$email_verified_successfully): ?>


        <!-- VERIFY OTP FORM -->

        <form method="POST">

            <?php echo csrf_input(); ?>

            <input
                type="hidden"
                name="action"
                value="verify"
            >


            <label for="otp">

                One-Time Password

            </label>


            <input
                type="text"
                id="otp"
                name="otp"
                maxlength="6"
                minlength="6"
                pattern="[0-9]{6}"
                inputmode="numeric"
                autocomplete="one-time-code"
                placeholder="000000"
                required
            >


            <button type="submit">

                Verify OTP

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

            Click <strong>Resend OTP</strong> to receive a new code.

            <br>

            The new OTP will be valid for 10 minutes.

        </div>


    <?php else: ?>


        <!-- EMAIL VERIFIED -->

        <a
            href="login.php"
            class="login-button"
        >

            Continue to Login

        </a>


    <?php endif; ?>


</div>


</body>

</html>
