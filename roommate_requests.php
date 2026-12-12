<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";


/* =========================================================
   STUDENT LOGIN CHECK
========================================================= */

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];


/* =========================================================
   HANDLE ACCEPT / REJECT
========================================================= */

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /* -----------------------------------------------------
       CSRF CHECK
    ----------------------------------------------------- */

    verify_csrf();


    /* -----------------------------------------------------
       GET REQUEST DATA
    ----------------------------------------------------- */

    $request_id = filter_input(
        INPUT_POST,
        "request_id",
        FILTER_VALIDATE_INT
    );

    $action = $_POST["action"] ?? "";


    /* -----------------------------------------------------
       VALIDATE REQUEST ID
    ----------------------------------------------------- */

    if (!$request_id) {

        $message = "Invalid request.";
        $message_type = "error";


    } elseif (
        $action !== "accept" &&
        $action !== "reject"
    ) {

        $message = "Invalid action.";
        $message_type = "error";


    } else {


        /* =================================================
           ONLY RECEIVER CAN ACCEPT / REJECT
        ================================================= */

        $stmt = $pdo->prepare("
            SELECT
                id
            FROM roommate_requests
            WHERE id = ?
              AND receiver_id = ?
              AND status = 'pending'
            LIMIT 1
        ");

        $stmt->execute([
            $request_id,
            $user_id
        ]);

        $request = $stmt->fetch();


        /* -------------------------------------------------
           REQUEST NOT FOUND
        ------------------------------------------------- */

        if (!$request) {

            $message =
                "Request not found or already processed.";

            $message_type = "error";


        } else {


            /* -------------------------------------------------
               DETERMINE NEW STATUS
            ------------------------------------------------- */

            $new_status =
                ($action === "accept")
                ? "accepted"
                : "rejected";


            /* -------------------------------------------------
               UPDATE REQUEST
            ------------------------------------------------- */

            $stmt = $pdo->prepare("
                UPDATE roommate_requests
                SET status = ?
                WHERE id = ?
                  AND receiver_id = ?
                  AND status = 'pending'
            ");

            $stmt->execute([
                $new_status,
                $request_id,
                $user_id
            ]);


            /* -------------------------------------------------
               SUCCESS MESSAGE
            ------------------------------------------------- */

            $message =
                ($action === "accept")
                ? "Roommate request accepted."
                : "Roommate request rejected.";

            $message_type = "success";

        }

    }

}


/* =========================================================
   RECEIVED REQUESTS
========================================================= */

$stmt = $pdo->prepare("
    SELECT

        rr.id,
        rr.sender_id,
        rr.message,
        rr.status,
        rr.created_at,

        u.name,
        u.email,

        p.college,
        p.course,
        p.profile_image

    FROM roommate_requests rr

    INNER JOIN users u
        ON rr.sender_id = u.id

    LEFT JOIN profiles p
        ON u.id = p.user_id

    WHERE rr.receiver_id = ?

    ORDER BY rr.created_at DESC
");

$stmt->execute([
    $user_id
]);

$received_requests = $stmt->fetchAll();


/* =========================================================
   SENT REQUESTS
========================================================= */

$stmt = $pdo->prepare("
    SELECT

        rr.id,
        rr.receiver_id,
        rr.message,
        rr.status,
        rr.created_at,

        u.name,
        u.email,

        p.college,
        p.course,
        p.profile_image

    FROM roommate_requests rr

    INNER JOIN users u
        ON rr.receiver_id = u.id

    LEFT JOIN profiles p
        ON u.id = p.user_id

    WHERE rr.sender_id = ?

    ORDER BY rr.created_at DESC
");

$stmt->execute([
    $user_id
]);

$sent_requests = $stmt->fetchAll();


/* =========================================================
   HELPER
========================================================= */

function safe($value)
{
    return htmlspecialchars(
        $value ?? "",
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
        Roommate Requests - Smart Roommate Finder
    </title>


    <style>

        * {
            box-sizing: border-box;
        }


        body {

            margin: 0;

            font-family:
                Arial,
                sans-serif;

            background: #f4f7fb;

            color: #1f2937;
        }


        /* =====================================================
           NAVBAR
        ===================================================== */

        .navbar {

            background: #1f2937;

            color: white;

            padding: 16px 30px;

            display: flex;

            justify-content: space-between;

            align-items: center;
        }


        .navbar h2 {

            margin: 0;
        }


        .nav-links a {

            color: white;

            text-decoration: none;

            margin-left: 18px;

            font-size: 14px;
        }


        .nav-links a:hover {

            text-decoration: underline;
        }


        /* =====================================================
           CONTAINER
        ===================================================== */

        .container {

            width: 92%;

            max-width: 1100px;

            margin: 35px auto;
        }


        /* =====================================================
           PAGE HEADER
        ===================================================== */

        .page-header {

            margin-bottom: 25px;
        }


        .page-header h1 {

            margin-bottom: 8px;
        }


        .page-header p {

            color: #6b7280;
        }


        /* =====================================================
           MESSAGE
        ===================================================== */

        .message {

            padding: 14px;

            border-radius: 8px;

            margin-bottom: 20px;
        }


        .message.success {

            background: #dcfce7;

            color: #166534;
        }


        .message.error {

            background: #fee2e2;

            color: #991b1b;
        }


        /* =====================================================
           SECTION
        ===================================================== */

        .section {

            margin-bottom: 40px;
        }


        .section-title {

            margin-bottom: 18px;
        }


        /* =====================================================
           REQUEST CARD
        ===================================================== */

        .request-card {

            background: white;

            border-radius: 12px;

            padding: 20px;

            margin-bottom: 15px;

            box-shadow:
                0 5px 20px
                rgba(0,0,0,0.06);

            display: flex;

            gap: 20px;

            align-items: flex-start;
        }


        .profile-image {

            width: 80px;

            height: 80px;

            border-radius: 50%;

            object-fit: cover;

            border: 3px solid #e5e7eb;

            flex-shrink: 0;
        }


        .profile-placeholder {

            width: 80px;

            height: 80px;

            border-radius: 50%;

            background: #e5e7eb;

            display: flex;

            align-items: center;

            justify-content: center;

            font-size: 30px;

            flex-shrink: 0;
        }


        .request-content {

            flex: 1;
        }


        .request-content h3 {

            margin: 0 0 6px;
        }


        .request-content p {

            margin: 5px 0;

            color: #6b7280;
        }


        .message-text {

            background: #f8fafc;

            padding: 12px;

            border-radius: 8px;

            margin-top: 12px;

            color: #374151;

            line-height: 1.5;
        }


        /* =====================================================
           STATUS
        ===================================================== */

        .status {

            display: inline-block;

            padding: 5px 10px;

            border-radius: 20px;

            font-size: 13px;

            font-weight: bold;

            margin-top: 8px;
        }


        .status-pending {

            background: #fef3c7;

            color: #92400e;
        }


        .status-accepted {

            background: #dcfce7;

            color: #166534;
        }


        .status-rejected {

            background: #fee2e2;

            color: #991b1b;
        }


        /* =====================================================
           BUTTONS
        ===================================================== */

        .actions {

            margin-top: 15px;

            display: flex;

            gap: 10px;

            flex-wrap: wrap;
        }


        .actions form {

            margin: 0;
        }


        .button {

            display: inline-block;

            padding: 9px 15px;

            border-radius: 7px;

            text-decoration: none;

            border: none;

            cursor: pointer;

            font-size: 14px;

            font-weight: bold;
        }


        .view-button {

            background: #2563eb;

            color: white;
        }


        .accept-button {

            background: #16a34a;

            color: white;
        }


        .reject-button {

            background: #dc2626;

            color: white;
        }


        .button:hover {

            opacity: 0.9;
        }


        /* =====================================================
           EMPTY STATE
        ===================================================== */

        .empty {

            background: white;

            padding: 30px;

            text-align: center;

            border-radius: 12px;

            color: #6b7280;
        }


        /* =====================================================
           RESPONSIVE
        ===================================================== */

        @media (max-width: 700px) {

            .navbar {

                flex-direction: column;

                gap: 10px;

                text-align: center;
            }


            .request-card {

                flex-direction: column;
            }


            .profile-image,
            .profile-placeholder {

                width: 70px;

                height: 70px;
            }

        }

    </style>

</head>


<body>


<!-- =====================================================
     NAVBAR
===================================================== -->

<div class="navbar">

    <h2>
        🏠 Smart Roommate Finder
    </h2>


    <div class="nav-links">

        <a href="index.php">
            Home
        </a>

        <a href="find_roommate.php">
            Find Roommate
        </a>

        <a href="profile.php">
            My Profile
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>


<!-- =====================================================
     MAIN
===================================================== -->

<div class="container">


    <div class="page-header">

        <h1>
            Roommate Requests
        </h1>

        <p>
            Manage requests you have received
            and requests you have sent.
        </p>

    </div>


    <!-- =================================================
         MESSAGE
    ================================================== -->

    <?php if ($message !== ""): ?>

        <div
            class="message
            <?php echo safe($message_type); ?>"
        >

            <?php echo safe($message); ?>

        </div>

    <?php endif; ?>


    <!-- =================================================
         RECEIVED REQUESTS
    ================================================== -->

    <div class="section">

        <h2 class="section-title">
            📩 Received Requests
        </h2>


        <?php if (count($received_requests) > 0): ?>


            <?php foreach ($received_requests as $request): ?>

                <div class="request-card">


                    <!-- PROFILE IMAGE -->

                    <?php if (
                        !empty($request["profile_image"])
                    ): ?>

                        <img
                            src="<?php
                                echo safe(
                                    $request["profile_image"]
                                );
                            ?>"
                            alt="Profile"
                            class="profile-image"
                        >

                    <?php else: ?>

                        <div class="profile-placeholder">
                            👤
                        </div>

                    <?php endif; ?>


                    <!-- CONTENT -->

                    <div class="request-content">


                        <h3>

                            <?php
                            echo safe(
                                $request["name"]
                            );
                            ?>

                        </h3>


                        <?php if (
                            !empty($request["college"])
                        ): ?>

                            <p>

                                🎓

                                <?php
                                echo safe(
                                    $request["college"]
                                );
                                ?>

                            </p>

                        <?php endif; ?>


                        <?php if (
                            !empty($request["course"])
                        ): ?>

                            <p>

                                📚

                                <?php
                                echo safe(
                                    $request["course"]
                                );
                                ?>

                            </p>

                        <?php endif; ?>


                        <span
                            class="status status-<?php
                                echo safe(
                                    $request["status"]
                                );
                            ?>"
                        >

                            <?php
                            echo ucfirst(
                                safe(
                                    $request["status"]
                                )
                            );
                            ?>

                        </span>


                        <?php if (
                            !empty($request["message"])
                        ): ?>

                            <div class="message-text">

                                <strong>
                                    Message:
                                </strong>

                                <br>

                                <?php
                                echo nl2br(
                                    safe(
                                        $request["message"]
                                    )
                                );
                                ?>

                            </div>

                        <?php endif; ?>


                        <div class="actions">


                            <a
                                href="view_student_profile.php?id=<?php
                                    echo (int)
                                        $request["sender_id"];
                                ?>"
                                class="button view-button"
                            >
                                View Profile
                            </a>


                            <?php if (
                                $request["status"] === "pending"
                            ): ?>


                                <!-- ACCEPT -->

                                <form
                                    method="POST"
                                >

                                    <?php
                                    echo csrf_input();
                                    ?>

                                    <input
                                        type="hidden"
                                        name="request_id"
                                        value="<?php
                                            echo (int)
                                                $request["id"];
                                        ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="accept"
                                    >

                                    <button
                                        type="submit"
                                        class="button accept-button"
                                        onclick="return confirm(
                                            'Accept this roommate request?'
                                        );"
                                    >
                                        ✓ Accept
                                    </button>

                                </form>


                                <!-- REJECT -->

                                <form
                                    method="POST"
                                >

                                    <?php
                                    echo csrf_input();
                                    ?>

                                    <input
                                        type="hidden"
                                        name="request_id"
                                        value="<?php
                                            echo (int)
                                                $request["id"];
                                        ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="reject"
                                    >

                                    <button
                                        type="submit"
                                        class="button reject-button"
                                        onclick="return confirm(
                                            'Reject this roommate request?'
                                        );"
                                    >
                                        ✕ Reject
                                    </button>

                                </form>


                            <?php endif; ?>


                        </div>


                    </div>

                </div>

            <?php endforeach; ?>


        <?php else: ?>

            <div class="empty">

                No roommate requests received yet.

            </div>

        <?php endif; ?>

    </div>


    <!-- =================================================
         SENT REQUESTS
    ================================================== -->

    <div class="section">

        <h2 class="section-title">
            📤 Sent Requests
        </h2>


        <?php if (count($sent_requests) > 0): ?>


            <?php foreach ($sent_requests as $request): ?>

                <div class="request-card">


                    <!-- PROFILE IMAGE -->

                    <?php if (
                        !empty($request["profile_image"])
                    ): ?>

                        <img
                            src="<?php
                                echo safe(
                                    $request["profile_image"]
                                );
                            ?>"
                            alt="Profile"
                            class="profile-image"
                        >

                    <?php else: ?>

                        <div class="profile-placeholder">
                            👤
                        </div>

                    <?php endif; ?>


                    <!-- CONTENT -->

                    <div class="request-content">


                        <h3>

                            <?php
                            echo safe(
                                $request["name"]
                            );
                            ?>

                        </h3>


                        <?php if (
                            !empty($request["college"])
                        ): ?>

                            <p>

                                🎓

                                <?php
                                echo safe(
                                    $request["college"]
                                );
                                ?>

                            </p>

                        <?php endif; ?>


                        <?php if (
                            !empty($request["course"])
                        ): ?>

                            <p>

                                📚

                                <?php
                                echo safe(
                                    $request["course"]
                                );
                                ?>

                            </p>

                        <?php endif; ?>


                        <span
                            class="status status-<?php
                                echo safe(
                                    $request["status"]
                                );
                            ?>"
                        >

                            <?php
                            echo ucfirst(
                                safe(
                                    $request["status"]
                                )
                            );
                            ?>

                        </span>


                        <?php if (
                            !empty($request["message"])
                        ): ?>

                            <div class="message-text">

                                <strong>
                                    Your Message:
                                </strong>

                                <br>

                                <?php
                                echo nl2br(
                                    safe(
                                        $request["message"]
                                    )
                                );
                                ?>

                            </div>

                        <?php endif; ?>


                        <div class="actions">

                            <a
                                href="view_student_profile.php?id=<?php
                                    echo (int)
                                        $request["receiver_id"];
                                ?>"
                                class="button view-button"
                            >
                                View Profile
                            </a>

                        </div>


                    </div>

                </div>

            <?php endforeach; ?>


        <?php else: ?>

            <div class="empty">

                You have not sent any roommate requests yet.

            </div>

        <?php endif; ?>

    </div>


</div>


</body>

</html>