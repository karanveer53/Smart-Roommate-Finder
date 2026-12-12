<?php
session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

/* =========================================================
   CHECK STUDENT LOGIN
========================================================= */
if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {
    header("Location: login.php");
    exit;
}

$sender_id = (int) $_SESSION["user_id"];

/* =========================================================
   GET RECEIVER STUDENT ID
========================================================= */
$receiver_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$receiver_id || $receiver_id < 1) {
    http_response_code(400);
    exit("Invalid student ID.");
}

/* =========================================================
   FETCH RECEIVER STUDENT
========================================================= */
$stmt = $pdo->prepare("
    SELECT id, name
    FROM users
    WHERE id = ?
      AND role = 'student'
      AND status = 'active'
    LIMIT 1
");

$stmt->execute([$receiver_id]);
$receiver = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$receiver) {
    http_response_code(404);
    exit("Student not found.");
}

/* =========================================================
   PREVENT SENDING REQUEST TO YOURSELF
========================================================= */
if ($sender_id === $receiver_id) {
    exit("You cannot send a roommate request to yourself.");
}

/* =========================================================
   PROCESS REQUEST
========================================================= */
$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $request_message = trim($_POST["message"] ?? "");

    if (strlen($request_message) > 1000) {

        $message = "Message cannot be longer than 1000 characters.";
        $message_type = "error";

    } else {

        try {

            /* Check for an existing pending request */
            $stmt = $pdo->prepare("
                SELECT id
                FROM roommate_requests
                WHERE sender_id = ?
                  AND receiver_id = ?
                  AND status = 'pending'
                LIMIT 1
            ");

            $stmt->execute([
                $sender_id,
                $receiver_id
            ]);

            $existing_request = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing_request) {

                $message = "You have already sent a pending roommate request to this student.";
                $message_type = "error";

            } else {

                /* Insert the roommate request */
                $stmt = $pdo->prepare("
                    INSERT INTO roommate_requests
                        (sender_id, receiver_id, message, status)
                    VALUES (?, ?, ?, 'pending')
                ");

                $stmt->execute([
                    $sender_id,
                    $receiver_id,
                    $request_message
                ]);

                $message = "Roommate request sent successfully!";
                $message_type = "success";
            }

        } catch (PDOException $e) {

            error_log("Roommate request error: " . $e->getMessage());

            $message = "Unable to send roommate request. Please try again.";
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

    <title>Send Roommate Request</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #1f2937;
        }

        .navbar {
            background: #2563eb;
            color: white;
            padding: 18px 35px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .navbar h2 {
            margin: 0;
        }

        .navbar a {
            color: white;
            text-decoration: none;
            margin-left: 18px;
        }

        .navbar a:hover {
            text-decoration: underline;
        }

        .container {
            width: 90%;
            max-width: 650px;
            margin: 50px auto;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
        }

        h1 {
            margin-top: 0;
        }

        .student-name {
            color: #2563eb;
            font-weight: bold;
        }

        label {
            display: block;
            margin-top: 20px;
            margin-bottom: 8px;
            font-weight: bold;
        }

        textarea {
            width: 100%;
            min-height: 140px;
            padding: 12px;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            resize: vertical;
            font-family: Arial, sans-serif;
            font-size: 14px;
        }

        textarea:focus {
            outline: none;
            border-color: #2563eb;
        }

        .button {
            display: inline-block;
            margin-top: 20px;
            padding: 11px 20px;
            background: #2563eb;
            color: white;
            border: none;
            border-radius: 7px;
            text-decoration: none;
            cursor: pointer;
            font-size: 15px;
        }

        .button:hover {
            background: #1d4ed8;
        }

        .back-button {
            background: #6b7280;
            margin-left: 8px;
        }

        .back-button:hover {
            background: #4b5563;
        }

        .message {
            padding: 13px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .hint {
            color: #6b7280;
            font-size: 13px;
            margin-top: 6px;
        }

        @media (max-width: 700px) {
            .navbar {
                padding: 15px 20px;
                flex-direction: column;
                gap: 12px;
            }

            .navbar a {
                margin-left: 8px;
            }

            .container {
                width: 95%;
                margin-top: 30px;
            }

            .card {
                padding: 22px;
            }
        }
    </style>
</head>

<body>

<div class="navbar">

    <h2>🏠 Smart Roommate Finder</h2>

    <div>
        <a href="student_dashboard.php">Dashboard</a>
        <a href="find_roommate.php">Find Roommate</a>
        <a href="logout.php">Logout</a>
    </div>

</div>

<div class="container">

    <div class="card">

        <h1>Send Roommate Request</h1>

        <p>
            You are sending a roommate request to

            <span class="student-name">
                <?php
                echo htmlspecialchars(
                    $receiver["name"],
                    ENT_QUOTES,
                    "UTF-8"
                );
                ?>
            </span>.
        </p>

        <?php if ($message !== ""): ?>

            <div class="message <?= htmlspecialchars(
                $message_type,
                ENT_QUOTES,
                "UTF-8"
            ) ?>">

                <?= htmlspecialchars(
                    $message,
                    ENT_QUOTES,
                    "UTF-8"
                ) ?>

            </div>

        <?php endif; ?>

        <?php if ($message_type !== "success"): ?>

            <form method="POST">

                <?php echo csrf_input(); ?>

                <label for="message">Message</label>

                <textarea
                    name="message"
                    id="message"
                    maxlength="1000"
                    placeholder="Write a short message about yourself and why you would like to be roommates..."
                ></textarea>

                <div class="hint">
                    Maximum 1000 characters.
                </div>

                <button
                    type="submit"
                    class="button"
                >
                    🤝 Send Roommate Request
                </button>

                <a
                    href="view_student_profile.php?id=<?= (int) $receiver_id ?>"
                    class="button back-button"
                >
                    Back to Profile
                </a>

            </form>

        <?php else: ?>

            <a
                href="find_roommate.php"
                class="button"
            >
                Back to Find Roommate
            </a>

            <a
                href="view_student_profile.php?id=<?= (int) $receiver_id ?>"
                class="button back-button"
            >
                View Profile
            </a>

        <?php endif; ?>

    </div>

</div>

</body>
</html>