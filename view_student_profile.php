<?php

session_start();

require_once "config/database.php";
require_once "includes/email_encryption.php";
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

$current_user_id = (int) $_SESSION["user_id"];

/* =========================================================
   GET STUDENT ID
========================================================= */

if (
    !isset($_GET["id"]) ||
    !filter_var($_GET["id"], FILTER_VALIDATE_INT)
) {
    die("Invalid student profile.");
}

$student_id = (int) $_GET["id"];

/* =========================================================
   PREVENT VIEWING OWN PROFILE
========================================================= */

if ($student_id === $current_user_id) {
    header("Location: profile.php");
    exit;
}

/* =========================================================
   FETCH STUDENT PROFILE
========================================================= */

$stmt = $pdo->prepare("
    SELECT
        u.id,
        u.name,
        u.email,

        p.phone,
        p.gender,
        p.college,
        p.course,
        p.year_of_study,
        p.bio,
        p.profile_image,

        pref.preferred_location,
        pref.min_budget,
        pref.max_budget,
        pref.food_preference,
        pref.lifestyle,
        pref.accommodation_type

    FROM users u

    LEFT JOIN profiles p
        ON u.id = p.user_id

    LEFT JOIN preferences pref
        ON u.id = pref.user_id

    WHERE u.id = ?
      AND u.role = 'student'
      AND u.status = 'active'

    LIMIT 1
");

$stmt->execute([$student_id]);

$student = $stmt->fetch();

if (!$student) {
    die("Student profile not found.");
}

/* =========================================================
   CHECK ROOMMATE REQUEST STATUS
========================================================= */

$request_status = null;

/*
   Check if current student has already sent a request
   to this student.
*/

$stmt = $pdo->prepare("
    SELECT status
    FROM roommate_requests
    WHERE sender_id = ?
      AND receiver_id = ?
    ORDER BY id DESC
    LIMIT 1
");

$stmt->execute([
    $current_user_id,
    $student_id
]);

$sent_request = $stmt->fetch();

if ($sent_request) {

    $request_status = $sent_request["status"];

}

/*
   If no request was sent by current student,
   check whether the other student sent one.
*/

$received_request = null;

if (!$sent_request) {

    $stmt = $pdo->prepare("
        SELECT status
        FROM roommate_requests
        WHERE sender_id = ?
          AND receiver_id = ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([
        $student_id,
        $current_user_id
    ]);

    $received_request = $stmt->fetch();

    if ($received_request) {

        $request_status = "received_" . $received_request["status"];

    }
}

/* =========================================================
   HELPER FUNCTION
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
        <?php echo safe($student["name"]); ?>
        - Roommate Profile
    </title>


    <style>

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #222;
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
            width: 90%;
            max-width: 1000px;

            margin: 35px auto;
        }

        /* =====================================================
           BACK BUTTON
        ===================================================== */

        .back-button {
            display: inline-block;

            margin-bottom: 20px;

            text-decoration: none;

            color: #2563eb;

            font-weight: bold;
        }

        /* =====================================================
           PROFILE CARD
        ===================================================== */

        .profile-card {
            background: white;

            border-radius: 15px;

            padding: 30px;

            box-shadow:
                0 5px 20px rgba(0, 0, 0, 0.08);
        }

        /* =====================================================
           PROFILE HEADER
        ===================================================== */

        .profile-header {

            display: flex;

            align-items: center;

            gap: 25px;

            border-bottom:
                1px solid #e5e7eb;

            padding-bottom: 25px;
        }

        .profile-image {

            width: 130px;

            height: 130px;

            border-radius: 50%;

            object-fit: cover;

            border: 4px solid #e5e7eb;
        }

        .profile-placeholder {

            width: 130px;

            height: 130px;

            border-radius: 50%;

            background: #e5e7eb;

            display: flex;

            justify-content: center;

            align-items: center;

            font-size: 45px;

            color: #6b7280;
        }

        .profile-header h1 {

            margin: 0 0 8px;

            font-size: 30px;
        }

        .profile-header p {

            margin: 5px 0;

            color: #666;
        }

        /* =====================================================
           SECTIONS
        ===================================================== */

        .section {

            margin-top: 30px;
        }

        .section h2 {

            margin-bottom: 15px;

            color: #1f2937;
        }

        /* =====================================================
           BASIC INFORMATION
        ===================================================== */

        .info-grid {

            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 15px;
        }

        .info-box {

            background: #f8fafc;

            padding: 15px;

            border-radius: 10px;

            border:
                1px solid #e5e7eb;
        }

        .info-box strong {

            display: block;

            color: #374151;

            margin-bottom: 5px;
        }

        .info-box span {

            color: #555;
        }

        /* =====================================================
           BIO
        ===================================================== */

        .bio {

            background: #f8fafc;

            border-radius: 10px;

            padding: 18px;

            line-height: 1.6;

            color: #555;
        }

        /* =====================================================
           PREFERENCES
        ===================================================== */

        .preference-grid {

            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 15px;
        }

        .preference-box {

            padding: 18px;

            border-radius: 10px;

            background: #eff6ff;

            border:
                1px solid #dbeafe;
        }

        .preference-box strong {

            display: block;

            margin-bottom: 6px;

            color: #1e40af;
        }

        /* =====================================================
           CONTACT
        ===================================================== */

        .contact-box {

            margin-top: 30px;

            padding: 20px;

            background: #ecfdf5;

            border:
                1px solid #a7f3d0;

            border-radius: 10px;
        }

        .contact-box h3 {

            margin-top: 0;

            color: #065f46;
        }

        /* =====================================================
           REQUEST SECTION
        ===================================================== */

        .request-section {

            margin-top: 30px;

            padding-top: 25px;

            border-top:
                1px solid #e5e7eb;

            text-align: center;
        }

        .request-button {

            display: inline-block;

            padding: 12px 24px;

            background: #2563eb;

            color: white;

            text-decoration: none;

            border-radius: 8px;

            font-weight: bold;

            font-size: 15px;

            transition: 0.2s;
        }

        .request-button:hover {

            background: #1d4ed8;

            transform: translateY(-1px);
        }

        .request-status {

            display: inline-block;

            padding: 12px 22px;

            border-radius: 8px;

            font-weight: bold;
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

        .status-received {

            background: #dbeafe;

            color: #1e40af;
        }

        .request-note {

            margin-top: 10px;

            color: #6b7280;

            font-size: 14px;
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

            .profile-header {

                flex-direction: column;

                text-align: center;
            }

            .info-grid,
            .preference-grid {

                grid-template-columns: 1fr;
            }

            .container {

                width: 94%;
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
        Smart Roommate Finder
    </h2>

    <div class="nav-links">

        <a href="student_dashboard.php">
            Dashboard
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
     MAIN CONTAINER
===================================================== -->

<div class="container">


    <!-- BACK -->

    <a
        href="find_roommate.php"
        class="back-button"
    >
        ← Back to Roommate Matches
    </a>


    <!-- PROFILE CARD -->

    <div class="profile-card">


        <!-- =================================================
             PROFILE HEADER
        ================================================== -->

        <div class="profile-header">


            <?php if (!empty($student["profile_image"])): ?>

                <img
                    src="<?php echo safe($student["profile_image"]); ?>"
                    alt="Profile Image"
                    class="profile-image"
                >

            <?php else: ?>

                <div class="profile-placeholder">
                    👤
                </div>

            <?php endif; ?>


            <div>

                <h1>

                    <?php
                    echo safe($student["name"]);
                    ?>

                </h1>


                <?php if (!empty($student["college"])): ?>

                    <p>

                        🎓
                        <?php
                        echo safe($student["college"]);
                        ?>

                    </p>

                <?php endif; ?>


                <?php if (!empty($student["course"])): ?>

                    <p>

                        📚
                        <?php
                        echo safe($student["course"]);
                        ?>

                    </p>

                <?php endif; ?>

            </div>

        </div>


        <!-- =================================================
             BASIC INFORMATION
        ================================================== -->

        <div class="section">

            <h2>
                Basic Information
            </h2>


            <div class="info-grid">


                <div class="info-box">

                    <strong>
                        Gender
                    </strong>

                    <span>

                        <?php
                        echo safe(
                            $student["gender"]
                        ) ?: "Not provided";
                        ?>

                    </span>

                </div>


                <div class="info-box">

                    <strong>
                        Year of Study
                    </strong>

                    <span>

                        <?php
                        echo safe(
                            $student["year_of_study"]
                        ) ?: "Not provided";
                        ?>

                    </span>

                </div>


                <div class="info-box">

                    <strong>
                        Course
                    </strong>

                    <span>

                        <?php
                        echo safe(
                            $student["course"]
                        ) ?: "Not provided";
                        ?>

                    </span>

                </div>


                <div class="info-box">

                    <strong>
                        College / Institution
                    </strong>

                    <span>

                        <?php
                        echo safe(
                            $student["college"]
                        ) ?: "Not provided";
                        ?>

                    </span>

                </div>


            </div>

        </div>


        <!-- =================================================
             ABOUT
        ================================================== -->

        <div class="section">

            <h2>
                About
            </h2>


            <div class="bio">

                <?php if (!empty($student["bio"])): ?>

                    <?php
                    echo nl2br(
                        safe($student["bio"])
                    );
                    ?>

                <?php else: ?>

                    No bio provided.

                <?php endif; ?>

            </div>

        </div>


        <!-- =================================================
             ROOMMATE PREFERENCES
        ================================================== -->

        <div class="section">

            <h2>
                Roommate Preferences
            </h2>


            <div class="preference-grid">


                <!-- LOCATION -->

                <div class="preference-box">

                    <strong>
                        Preferred Location
                    </strong>

                    <?php

                    echo safe(
                        $student["preferred_location"]
                    ) ?: "Not provided";

                    ?>

                </div>


                <!-- BUDGET -->

                <div class="preference-box">

                    <strong>
                        Budget
                    </strong>


                    <?php if (
                        $student["min_budget"] !== null &&
                        $student["max_budget"] !== null
                    ): ?>

                        ₹<?php
                        echo safe(
                            $student["min_budget"]
                        );
                        ?>

                        -

                        ₹<?php
                        echo safe(
                            $student["max_budget"]
                        );
                        ?>

                    <?php else: ?>

                        Not provided

                    <?php endif; ?>

                </div>


                <!-- FOOD -->

                <div class="preference-box">

                    <strong>
                        Food Preference
                    </strong>

                    <?php

                    echo safe(
                        $student["food_preference"]
                    ) ?: "Not provided";

                    ?>

                </div>


                <!-- LIFESTYLE -->

                <div class="preference-box">

                    <strong>
                        Lifestyle
                    </strong>

                    <?php

                    echo safe(
                        $student["lifestyle"]
                    ) ?: "Not provided";

                    ?>

                </div>


                <!-- ACCOMMODATION -->

                <div class="preference-box">

                    <strong>
                        Accommodation
                    </strong>

                    <?php

                    echo safe(
                        $student["accommodation_type"]
                    ) ?: "Not provided";

                    ?>

                </div>


            </div>

        </div>


        <!-- =================================================
             CONTACT INFORMATION
        ================================================== -->
<div class="contact-box">

    <h3>
        Contact Information
    </h3>

    <?php if (!empty($student["email"])): ?>

        <p>
            <strong>Email:</strong>

            <?php
            try {
                echo safe(decryptEmail($student["email"]));
            } catch (Throwable $e) {
                error_log("Student profile email decryption failed.");
                echo "Email could not be displayed.";
            }
            ?>
        </p>

    <?php else: ?>

        <p>Email not available.</p>

    <?php endif; ?>

    <?php if (!empty($student["phone"])): ?>

        <p>
            <strong>Phone:</strong>

            <?php echo safe($student["phone"]); ?>
        </p>

    <?php else: ?>

        <p>Phone number not provided.</p>

    <?php endif; ?>

</div>


        <!-- =================================================
             SEND ROOMMATE REQUEST
        ================================================== -->

        <div class="request-section">

            <?php if ($request_status === null): ?>

                <!-- NO REQUEST YET -->

                <a
                    href="send_roommate_request.php?id=<?php echo $student_id; ?>"
                    class="request-button"
                >
                    🤝 Send Roommate Request
                </a>

                <div class="request-note">

                    Send a request if you would like
                    to connect with this student.

                </div>


            <?php elseif ($request_status === "pending"): ?>

                <!-- REQUEST PENDING -->

                <div class="request-status status-pending">

                    ⏳ Roommate Request Pending

                </div>

                <div class="request-note">

                    Your request is waiting for a response.

                </div>


            <?php elseif ($request_status === "accepted"): ?>

                <!-- REQUEST ACCEPTED -->

                <div class="request-status status-accepted">

                    ✓ Roommate Request Accepted

                </div>

                <div class="request-note">

                    You can now connect with this student.

                </div>


            <?php elseif ($request_status === "rejected"): ?>

                <!-- REQUEST REJECTED -->

                <div class="request-status status-rejected">

                    ✕ Roommate Request Rejected

                </div>

                <div class="request-note">

                    This student rejected your previous request.

                </div>


            <?php elseif (
                $request_status === "received_pending"
            ): ?>

                <!-- OTHER STUDENT SENT REQUEST -->

                <div class="request-status status-received">

                    📩 This student has sent you a request

                </div>

                <div class="request-note">

                    Check your roommate requests to respond.

                </div>


            <?php elseif (
                $request_status === "received_accepted"
            ): ?>

                <div class="request-status status-accepted">

                    ✓ Roommate Request Accepted

                </div>


            <?php elseif (
                $request_status === "received_rejected"
            ): ?>

                <div class="request-status status-rejected">

                    ✕ Previous Request Rejected

                </div>

            <?php endif; ?>

        </div>


    </div>

</div>


</body>

</html>