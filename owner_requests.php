<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";
require_once "includes/mailer.php";
require_once "includes/email_encryption.php";


/* --------------------------------------------------
   EMAIL DECRYPTION HELPER
-------------------------------------------------- */

function getReadableStoredEmail($storedEmail)
{
    $storedEmail = trim((string) $storedEmail);

    if ($storedEmail === "") {
        return "";
    }

    // Try decrypting emails stored by the encryption helper.
    try {
        $email = decryptEmail($storedEmail);

        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }
    } catch (Throwable $e) {
        // Handle legacy plaintext emails below.
    }

    // Encrypted email data normally decodes to:
    // 12-byte IV + 16-byte authentication tag + ciphertext.
    $decoded = base64_decode($storedEmail, true);

    if ($decoded !== false && strlen($decoded) > 28) {
        // Do not display or email ciphertext as an email address.
        return "";
    }

    // Compatibility with accounts whose email is still plaintext.
    return filter_var($storedEmail, FILTER_VALIDATE_EMAIL)
        ? $storedEmail
        : "";
}


/* --------------------------------------------------
   LOGIN CHECK
-------------------------------------------------- */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


/* --------------------------------------------------
   OWNER ONLY
-------------------------------------------------- */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "owner"
) {
    header("Location: login.php");
    exit;
}


$owner_id = (int) $_SESSION["user_id"];


/* --------------------------------------------------
   HANDLE ACCEPT / REJECT
-------------------------------------------------- */

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // CSRF security check.
    verify_csrf();

    $request_id = isset($_POST["request_id"])
        ? (int) $_POST["request_id"]
        : 0;

    $action = $_POST["action"] ?? "";


    /* VALIDATE REQUEST ID */

    if ($request_id <= 0) {

        $message = "Invalid request.";
        $message_type = "error";

    } elseif (
        !in_array($action, ["accept", "reject"], true)
    ) {

        $message = "Invalid action.";
        $message_type = "error";

    } else {

        /* ------------------------------------------
           MAKE SURE REQUEST BELONGS TO OWNER
        ------------------------------------------ */

        $stmt = $pdo->prepare("
            SELECT
                r.id,
                r.status,
                r.listing_id,
                r.student_id,
                l.title,
                l.location,
                l.user_id,
                u.name AS student_name,
                u.email AS student_email,
                l.total_capacity,
                l.current_occupants,
                l.people_needed,
                l.status AS listing_status
            FROM requests r
            INNER JOIN listings l
                ON r.listing_id = l.id
            INNER JOIN users u
                ON r.student_id = u.id
            WHERE r.id = ?
              AND l.user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $request_id,
            $owner_id
        ]);

        $request = $stmt->fetch(PDO::FETCH_ASSOC);


        /* REQUEST NOT FOUND */

        if (!$request) {

            $message = "Request not found.";
            $message_type = "error";

        }

        /* ALREADY PROCESSED */

        elseif ($request["status"] !== "pending") {

            $message =
                "This request has already been processed.";

            $message_type = "error";

        }

        /* ------------------------------------------
           ACCEPT REQUEST
        ------------------------------------------ */

        elseif ($action === "accept") {

            /* CHECK PROPERTY CAPACITY */

            if (
                $request["total_capacity"] !== null &&
                (int) $request["current_occupants"] >=
                    (int) $request["total_capacity"]
            ) {

                $message =
                    "This property has reached its capacity.";

                $message_type = "error";

            } else {

                try {

                    $pdo->beginTransaction();


                    /* ACCEPT REQUEST */

                    $stmt = $pdo->prepare("
                        UPDATE requests
                        SET status = 'accepted'
                        WHERE id = ?
                          AND status = 'pending'
                    ");

                    $stmt->execute([
                        $request_id
                    ]);

                    // Protect against concurrent processing.
                    if ($stmt->rowCount() !== 1) {
                        throw new RuntimeException(
                            "The request was already processed."
                        );
                    }


                    /* --------------------------------------
                       INCREASE OCCUPANTS
                    -------------------------------------- */

                    if ($request["total_capacity"] !== null) {

                        $stmt = $pdo->prepare("
                            UPDATE listings
                            SET
                                current_occupants =
                                    current_occupants + 1,

                                people_needed =
                                    CASE
                                        WHEN people_needed > 0
                                        THEN people_needed - 1
                                        ELSE 0
                                    END,

                                status =
                                    CASE
                                        WHEN
                                            total_capacity IS NOT NULL
                                            AND current_occupants + 1
                                                >= total_capacity
                                        THEN 'occupied'
                                        ELSE status
                                    END

                            WHERE id = ?
                        ");

                        $stmt->execute([
                            $request["listing_id"]
                        ]);
                    }


                    $pdo->commit();


                    /* --------------------------------------
                       EMAIL STUDENT AFTER ACCEPTANCE
                    -------------------------------------- */

                    try {

                        $studentEmail = getReadableStoredEmail(
                            $request["student_email"]
                        );

                        $email_sent = false;

                        if ($studentEmail !== "") {

                            $email_sent =
                                sendStudentRequestDecisionEmail(
                                    $studentEmail,
                                    $request["student_name"],
                                    $request["title"],
                                    "accepted"
                                );
                        }

                        if (!$email_sent) {

                            error_log(
                                "Acceptance email failed for request ID: " .
                                $request_id
                            );
                        }

                    } catch (Throwable $emailError) {

                        error_log(
                            "Acceptance email error for request ID " .
                            $request_id . ": " .
                            $emailError->getMessage()
                        );
                    }


                    $message =
                        "Request accepted successfully.";

                    $message_type = "success";


                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log(
                        "Accept request database error: " .
                        $e->getMessage()
                    );

                    $message =
                        "Unable to accept the request.";

                    $message_type = "error";
                }
            }
        }


        /* ------------------------------------------
           REJECT REQUEST
        ------------------------------------------ */

        else {

            $stmt = $pdo->prepare("
                UPDATE requests
                SET status = 'rejected'
                WHERE id = ?
                  AND status = 'pending'
            ");

            $stmt->execute([
                $request_id
            ]);

            if ($stmt->rowCount() === 1) {

                /* --------------------------------------
                   EMAIL STUDENT AFTER REJECTION
                -------------------------------------- */

                try {

                    $studentEmail = getReadableStoredEmail(
                        $request["student_email"]
                    );

                    $email_sent = false;

                    if ($studentEmail !== "") {

                        $email_sent =
                            sendStudentRequestDecisionEmail(
                                $studentEmail,
                                $request["student_name"],
                                $request["title"],
                                "rejected"
                            );
                    }

                    if (!$email_sent) {

                        error_log(
                            "Rejection email failed for request ID: " .
                            $request_id
                        );
                    }

                } catch (Throwable $emailError) {

                    error_log(
                        "Rejection email error for request ID " .
                        $request_id . ": " .
                        $emailError->getMessage()
                    );
                }


                $message =
                    "Request rejected successfully.";

                $message_type = "success";

            } else {

                $message =
                    "This request has already been processed.";

                $message_type = "error";
            }
        }
    }
}


/* --------------------------------------------------
   FETCH OWNER REQUESTS
-------------------------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        r.id AS request_id,
        r.status AS request_status,
        r.created_at AS request_date,

        l.id AS listing_id,
        l.title AS listing_title,
        l.location,
        l.rent,
        l.listing_type,
        l.status AS listing_status,

        u.id AS student_id,
        u.name AS student_name,
        u.email AS student_email,

        p.phone AS student_phone,
        p.college,
        p.course,
        p.year_of_study,
        p.gender,
        p.bio

    FROM requests r

    INNER JOIN listings l
        ON r.listing_id = l.id

    INNER JOIN users u
        ON r.student_id = u.id

    LEFT JOIN profiles p
        ON r.student_id = p.user_id

    WHERE l.user_id = ?

    ORDER BY r.created_at DESC
");

$stmt->execute([
    $owner_id
]);

$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* --------------------------------------------------
   DECRYPT EMAILS FOR DISPLAY
-------------------------------------------------- */

foreach ($requests as &$request) {

    $request["student_email"] = getReadableStoredEmail(
        $request["student_email"]
    );
}

unset($request);


/* --------------------------------------------------
   ESCAPE FUNCTION
-------------------------------------------------- */

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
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
        Student Requests - Smart Roommate Finder
    </title>


    <style>

        * {
            box-sizing: border-box;
        }


        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f5f7fb;
            color: #1f2937;
        }


        /* HEADER */

        .header {
            background: #111827;
            color: white;
            padding: 18px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }


        .logo {
            font-size: 22px;
            font-weight: bold;
        }


        .header a {
            color: white;
            text-decoration: none;
            margin-left: 20px;
        }


        /* CONTAINER */

        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }


        h1 {
            margin-bottom: 8px;
        }


        .subtitle {
            color: #6b7280;
            margin-bottom: 30px;
        }


        /* MESSAGE */

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 25px;
            font-weight: bold;
        }


        .success {
            background: #dcfce7;
            color: #166534;
        }


        .error {
            background: #fee2e2;
            color: #991b1b;
        }


        /* EMPTY */

        .empty {
            background: white;
            padding: 60px 30px;
            border-radius: 14px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.06);
        }


        .empty p {
            color: #6b7280;
        }


        /* REQUEST CARD */

        .request-card {
            background: white;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.06);
        }


        /* TOP */

        .card-top {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            align-items: flex-start;
            margin-bottom: 20px;
        }


        .property-title {
            font-size: 22px;
            font-weight: bold;
        }


        .student-name {
            font-size: 18px;
            font-weight: bold;
            margin-top: 8px;
        }


        /* BADGE */

        .badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }


        .pending {
            background: #fef3c7;
            color: #92400e;
        }


        .accepted {
            background: #dcfce7;
            color: #166534;
        }


        .rejected {
            background: #fee2e2;
            color: #991b1b;
        }


        /* GRID */

        .info-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
            margin-top: 20px;
        }


        .info-box {
            background: #f9fafb;
            padding: 15px;
            border-radius: 10px;
        }


        .info-label {
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 5px;
        }


        .info-value {
            font-weight: bold;
            overflow-wrap: anywhere;
        }


        /* ACTIONS */

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 25px;
            flex-wrap: wrap;
        }


        .actions form {
            margin: 0;
        }


        /* BUTTON */

        .btn {
            border: none;
            padding: 11px 18px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
            display: inline-block;
        }


        .accept {
            background: #16a34a;
            color: white;
        }


        .accept:hover {
            background: #15803d;
        }


        .reject {
            background: #dc2626;
            color: white;
        }


        .reject:hover {
            background: #b91c1c;
        }


        .view {
            background: #2563eb;
            color: white;
        }


        .view:hover {
            background: #1d4ed8;
        }


        /* MOBILE */

        @media (max-width: 700px) {

            .header {
                padding: 15px 20px;
                flex-direction: column;
                gap: 12px;
            }

            .header a {
                margin-left: 8px;
            }

            .card-top {
                flex-direction: column;
            }
        }

    </style>

</head>


<body>


<!-- HEADER -->

<div class="header">

    <div class="logo">
        🏠 Smart Roommate Finder
    </div>

    <div>

        <a href="owner_dashboard.php">
            Dashboard
        </a>

        <a href="my_properties.php">
            My Properties
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="container">

    <h1>
        Student Requests
    </h1>

    <p class="subtitle">
        Review and manage accommodation requests
        received for your properties.
    </p>


    <?php if ($message !== ""): ?>

        <div class="message <?= e($message_type) ?>">
            <?= e($message) ?>
        </div>

    <?php endif; ?>


    <?php if (empty($requests)): ?>

        <div class="empty">

            <h2>
                No Requests Yet
            </h2>

            <p>
                Students have not sent requests
                for your properties yet.
            </p>

        </div>

    <?php else: ?>


        <?php foreach ($requests as $request): ?>

            <div class="request-card">


                <!-- TOP -->

                <div class="card-top">

                    <div>

                        <div class="property-title">
                            <?= e($request["listing_title"]) ?>
                        </div>

                        <div class="student-name">
                            👤
                            <?= e($request["student_name"]) ?>
                        </div>

                    </div>


                    <span
                        class="badge <?= e(
                            strtolower($request["request_status"])
                        ) ?>"
                    >
                        <?= e(
                            ucfirst($request["request_status"])
                        ) ?>
                    </span>

                </div>


                <!-- INFORMATION -->

                <div class="info-grid">


                    <div class="info-box">

                        <div class="info-label">
                            Student Email
                        </div>

                        <div class="info-value">
                            <?php if ($request["student_email"] !== ""): ?>
                                <?= e($request["student_email"]) ?>
                            <?php else: ?>
                                Email unavailable
                            <?php endif; ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            Phone
                        </div>

                        <div class="info-value">
                            <?= e(
                                $request["student_phone"]
                                ?: "Not provided"
                            ) ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            College
                        </div>

                        <div class="info-value">
                            <?= e(
                                $request["college"]
                                ?: "Not provided"
                            ) ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            Course
                        </div>

                        <div class="info-value">
                            <?= e(
                                $request["course"]
                                ?: "Not provided"
                            ) ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            Property Location
                        </div>

                        <div class="info-value">
                            📍
                            <?= e($request["location"]) ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            Monthly Rent
                        </div>

                        <div class="info-value">
                            ₹<?= number_format(
                                (float) $request["rent"],
                                2
                            ) ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            Listing Type
                        </div>

                        <div class="info-value">
                            <?= e(
                                ucwords(
                                    str_replace(
                                        "_",
                                        " ",
                                        $request["listing_type"]
                                    )
                                )
                            ) ?>
                        </div>

                    </div>


                    <div class="info-box">

                        <div class="info-label">
                            Request Date
                        </div>

                        <div class="info-value">
                            <?= e(
                                date(
                                    "d M Y, h:i A",
                                    strtotime(
                                        $request["request_date"]
                                    )
                                )
                            ) ?>
                        </div>

                    </div>


                </div>


                <!-- ACTIONS -->

                <div class="actions">


                    <a
                        href="view_property.php?id=<?= (int) $request["listing_id"] ?>"
                        class="btn view"
                    >
                        View Property
                    </a>


                    <?php if (
                        $request["request_status"] === "pending"
                    ): ?>


                        <!-- ACCEPT -->

                        <form method="POST">

                            <?php echo csrf_input(); ?>

                            <input
                                type="hidden"
                                name="request_id"
                                value="<?= (int) $request["request_id"] ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="accept"
                            >

                            <button
                                type="submit"
                                class="btn accept"
                                onclick="return confirm('Accept this student request?');"
                            >
                                ✓ Accept
                            </button>

                        </form>


                        <!-- REJECT -->

                        <form method="POST">

                            <?php echo csrf_input(); ?>

                            <input
                                type="hidden"
                                name="request_id"
                                value="<?= (int) $request["request_id"] ?>"
                            >

                            <input
                                type="hidden"
                                name="action"
                                value="reject"
                            >

                            <button
                                type="submit"
                                class="btn reject"
                                onclick="return confirm('Reject this student request?');"
                            >
                                ✕ Reject
                            </button>

                        </form>


                    <?php endif; ?>


                </div>


            </div>

        <?php endforeach; ?>


    <?php endif; ?>


</div>


</body>
</html>