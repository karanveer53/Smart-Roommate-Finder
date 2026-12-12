<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";
require_once "includes/mailer.php";
require_once "includes/email_encryption.php";


/* ==============================
   LOGIN CHECK
============================== */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


/* ==============================
   STUDENT ONLY
============================== */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {
    header("Location: login.php");
    exit;
}


$user_id = (int) $_SESSION["user_id"];


/* ==============================
   POST ONLY
============================== */

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("
        <h2>Invalid Request</h2>
        <p>
            This page can only be accessed
            by sending a property request.
        </p>
        <a href='find_accommodation.php'>
            Back to Properties
        </a>
    ");
}


/* ==============================
   CSRF CHECK
============================== */

verify_csrf();


/* ==============================
   LISTING ID CHECK
============================== */

if (
    !isset($_POST["listing_id"]) ||
    !is_numeric($_POST["listing_id"])
) {
    die("
        <h2>Invalid Property ID</h2>
        <p>No valid property was selected.</p>
        <a href='find_accommodation.php'>
            Back to Properties
        </a>
    ");
}


$listing_id = (int) $_POST["listing_id"];


/* ==============================
   POSITIVE ID CHECK
============================== */

if ($listing_id <= 0) {
    die("
        <h2>Invalid Property ID</h2>
        <p>The selected property ID is invalid.</p>
        <a href='find_accommodation.php'>
            Back to Properties
        </a>
    ");
}


/* ==============================
   GET PROPERTY AND OWNER DETAILS
============================== */

$stmt = $pdo->prepare("
    SELECT
        l.*,
        u.name AS owner_name,
        u.email AS owner_email
    FROM listings l
    INNER JOIN users u
        ON l.user_id = u.id
    WHERE l.id = ?
    LIMIT 1
");

$stmt->execute([$listing_id]);

$listing = $stmt->fetch(PDO::FETCH_ASSOC);


/* ==============================
   PROPERTY NOT FOUND
============================== */

if (!$listing) {
    die("
        <h2>Property Not Found</h2>
        <p>
            Requested Listing ID:
            <strong>" .
            htmlspecialchars(
                (string) $listing_id,
                ENT_QUOTES,
                "UTF-8"
            ) .
            "</strong>
        </p>
        <p>
            The property may have been deleted
            or is no longer available.
        </p>
        <a href='find_accommodation.php'>
            Back to Properties
        </a>
    ");
}


/* ==============================
   PREVENT OWNER REQUEST
============================== */

if ((int) $listing["user_id"] === $user_id) {
    die("
        <h2>Invalid Request</h2>
        <p>
            You cannot send a request
            for your own property.
        </p>
        <a href='view_property.php?id=" .
            $listing_id .
        "'>
            Back to Property
        </a>
    ");
}


/* ==============================
   PROPERTY STATUS CHECK
============================== */

if ($listing["status"] !== "available") {
    die("
        <h2>Property Not Available</h2>
        <p>
            This property is currently
            not available.
        </p>
        <a href='view_property.php?id=" .
            $listing_id .
        "'>
            Back to Property
        </a>
    ");
}


/* ==============================
   CHECK EXISTING REQUEST
============================== */

$stmt = $pdo->prepare("
    SELECT
        id,
        status
    FROM requests
    WHERE student_id = ?
      AND listing_id = ?
    LIMIT 1
");

$stmt->execute([
    $user_id,
    $listing_id
]);

$existing_request = $stmt->fetch(PDO::FETCH_ASSOC);


if ($existing_request) {

    $status = htmlspecialchars(
        ucfirst($existing_request["status"]),
        ENT_QUOTES,
        "UTF-8"
    );

    die("
        <h2>Request Already Sent</h2>
        <p>
            You have already sent a request
            for this property.
        </p>
        <p>
            Current Status:
            <strong>{$status}</strong>
        </p>
        <a href='view_property.php?id=" .
            $listing_id .
        "'>
            Back to Property
        </a>
    ");
}


/* ==============================
   SEND REQUEST
============================== */

try {

    // Save the student's property request.

    $stmt = $pdo->prepare("
        INSERT INTO requests
        (
            student_id,
            listing_id,
            status
        )
        VALUES
        (
            ?,
            ?,
            'pending'
        )
    ");

    $stmt->execute([
        $user_id,
        $listing_id
    ]);


    /*
    ==========================================
    SEND EMAIL NOTIFICATION TO PROPERTY OWNER
    ==========================================
    */

    $email_sent = false;

    try {

        // Get the student's registered details.
        // The email is not needed to notify the owner.

        $studentStmt = $pdo->prepare("
            SELECT name
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $studentStmt->execute([$user_id]);

        $student = $studentStmt->fetch(PDO::FETCH_ASSOC);


        /*
        ==========================================
        EMAIL ENCRYPTION COMPATIBILITY
        ==========================================

        New database records may contain encrypted
        owner emails. Older records may still contain
        plaintext emails.

        Decrypt the email before sending it.
        ==========================================
        */

        $owner_email = trim(
            (string) ($listing["owner_email"] ?? "")
        );

        if ($owner_email !== "") {

            try {

                // Attempt to decrypt the stored email.
                // This succeeds for emails encrypted by
                // the project's email encryption helper.

                $owner_email = decryptEmail($owner_email);

            } catch (Throwable $decryptError) {

                /*
                If the value is not valid encrypted data,
                treat it as a legacy plaintext email.

                If it looks like encrypted data but
                decryption fails, do not email the stored
                ciphertext.
                */

                $decoded_email = base64_decode(
                    (string) ($listing["owner_email"] ?? ""),
                    true
                );

                if (
                    $decoded_email !== false &&
                    strlen($decoded_email) > 28
                ) {

                    error_log(
                        "Smart Roommate Finder: Owner email " .
                        "decryption failed for listing ID: " .
                        $listing_id
                    );

                    $owner_email = "";

                } else {

                    // Legacy plaintext email
                    $owner_email = trim(
                        (string) $listing["owner_email"]
                    );

                }
            }
        }


        // Notify the owner after the request is saved.

        if (
            $student &&
            !empty($owner_email) &&
            filter_var($owner_email, FILTER_VALIDATE_EMAIL)
        ) {

            $email_sent = sendOwnerRequestEmail(
                $owner_email,
                $listing["owner_name"],
                $student["name"],
                $listing["title"],
                $listing["location"]
            );

        }


        if (!$email_sent) {

            error_log(
                "Smart Roommate Finder: Owner notification failed. " .
                "Listing ID: " . $listing_id .
                ", Student ID: " . $user_id
            );

        }


    } catch (Throwable $e) {

        // Email failure must not undo the saved request.

        error_log(
            "Smart Roommate Finder email error: " .
            $e->getMessage()
        );

    }


    /* ==============================
       SUCCESS PAGE
    ============================== */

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
            Request Sent - Smart Roommate Finder
        </title>

        <style>

            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                font-family: Arial, Helvetica, sans-serif;
                background: linear-gradient(
                    135deg,
                    #eef2ff,
                    #f8fafc
                );
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }

            .success-box {
                width: 90%;
                max-width: 550px;
                background: white;
                padding: 40px;
                border-radius: 18px;
                text-align: center;
                box-shadow: 0 15px 40px rgba(0, 0, 0, 0.10);
            }

            .icon {
                width: 80px;
                height: 80px;
                margin: auto;
                border-radius: 50%;
                background: #dcfce7;
                color: #16a34a;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 40px;
            }

            h1 {
                margin-top: 20px;
                color: #111827;
            }

            p {
                color: #6b7280;
                line-height: 1.6;
            }

            .property {
                margin: 25px 0;
                padding: 18px;
                background: #f8fafc;
                border-radius: 12px;
            }

            .property strong {
                display: block;
                color: #111827;
                font-size: 18px;
                margin-bottom: 6px;
            }

            .property span {
                color: #6b7280;
            }

            .buttons {
                display: flex;
                gap: 12px;
                justify-content: center;
                flex-wrap: wrap;
                margin-top: 25px;
            }

            .btn {
                text-decoration: none;
                padding: 12px 20px;
                border-radius: 10px;
                font-weight: 600;
                display: inline-block;
            }

            .primary {
                background: #2563eb;
                color: white;
            }

            .primary:hover {
                background: #1d4ed8;
            }

            .secondary {
                background: #e5e7eb;
                color: #111827;
            }

            .secondary:hover {
                background: #d1d5db;
            }

            @media (max-width: 480px) {

                .success-box {
                    padding: 25px 18px;
                }

                .buttons {
                    flex-direction: column;
                }

                .btn {
                    width: 100%;
                }

            }

        </style>

    </head>

    <body>

        <div class="success-box">

            <div class="icon">✓</div>

            <h1>Request Sent Successfully!</h1>

            <p>
                Your request has been saved and sent to
                the property owner.
            </p>

            <div class="property">

                <strong>
                    <?= htmlspecialchars(
                        $listing["title"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </strong>

                <span>
                    📍
                    <?= htmlspecialchars(
                        $listing["location"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </span>

            </div>

            <p>
                The owner can now review your request
                and accept or reject it.
            </p>

            <div class="buttons">

                <a
                    href="view_property.php?id=<?= $listing_id ?>"
                    class="btn primary"
                >
                    View Property
                </a>

                <a
                    href="find_accommodation.php"
                    class="btn secondary"
                >
                    Find More Properties
                </a>

            </div>

        </div>

    </body>

    </html>

    <?php

} catch (PDOException $e) {

    error_log(
        "Smart Roommate Finder request database error: " .
        $e->getMessage()
    );

    echo "
        <h2>Unable to Send Request</h2>
        <p>
            Unable to process your request.
            Please try again.
        </p>
        <a href='view_property.php?id=" .
            $listing_id .
        "'>
            Back to Property
        </a>
    ";

}

?>