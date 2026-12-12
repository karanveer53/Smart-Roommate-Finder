<?php
session_start();

require_once "config/database.php";
require_once __DIR__ . "/includes/mailer.php";

/*
 * Student query page.
 * A student may contact the property owner only for an accepted request.
 */

if (!isset($_SESSION["user_id"]) || ($_SESSION["user_role"] ?? "") !== "student") {
    header("Location: login.php");
    exit;
}

$student_id = (int) $_SESSION["user_id"];
$request_id = filter_input(INPUT_GET, "request_id", FILTER_VALIDATE_INT);

if (!$request_id || $request_id < 1) {
    http_response_code(400);
    exit("Invalid accommodation request.");
}

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$message = $_SESSION["student_chat_notice"] ?? "";
unset($_SESSION["student_chat_notice"]);

$error = "";

/* =========================================================
   VERIFY REQUEST
========================================================= */

$stmt = $pdo->prepare("
    SELECT
        r.id AS request_id,
        r.student_id,
        r.status AS request_status,
        l.id AS listing_id,
        l.title,
        l.user_id AS owner_id,
        owner.name AS owner_name,
        owner.email AS owner_email,
        student.name AS student_name
    FROM requests r
    INNER JOIN listings l ON l.id = r.listing_id
    LEFT JOIN users owner ON owner.id = l.user_id
    LEFT JOIN users student ON student.id = r.student_id
    WHERE r.id = ? AND r.student_id = ?
    LIMIT 1
");

$stmt->execute([$request_id, $student_id]);
$request = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$request) {
    http_response_code(404);
    exit("Accommodation request not found.");
}

if (strtolower(trim((string)$request["request_status"])) !== "accepted") {
    http_response_code(403);
    exit("You can send a query only after the owner accepts your accommodation request. <a href='my_requests.php'>Back to My Requests</a>");
}

if (empty($request["owner_id"])) {
    exit("The property owner could not be identified. Please contact support.");
}

$owner_id = (int)$request["owner_id"];
$listing_id = (int)$request["listing_id"];


/* =========================================================
   CREATE TABLE AND ADD REQUIRED COLUMNS
========================================================= */

try {

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS accommodation_queries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            request_id INT NOT NULL,
            student_id INT NOT NULL,
            owner_id INT NOT NULL,
            listing_id INT NOT NULL,
            query_message TEXT NOT NULL,
            owner_reply TEXT NULL,
            status ENUM('open','replied') NOT NULL DEFAULT 'open',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            replied_at TIMESTAMP NULL DEFAULT NULL,
            owner_hidden_at TIMESTAMP NULL DEFAULT NULL,
            student_hidden_at TIMESTAMP NULL DEFAULT NULL,
            student_read_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_aq_owner (owner_id),
            INDEX idx_aq_student (student_id),
            INDEX idx_aq_request (request_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $requiredColumns = [
        "owner_hidden_at" => "
            ALTER TABLE accommodation_queries
            ADD COLUMN owner_hidden_at TIMESTAMP NULL DEFAULT NULL
        ",
        "student_hidden_at" => "
            ALTER TABLE accommodation_queries
            ADD COLUMN student_hidden_at TIMESTAMP NULL DEFAULT NULL
        ",
        "student_read_at" => "
            ALTER TABLE accommodation_queries
            ADD COLUMN student_read_at TIMESTAMP NULL DEFAULT NULL
        "
    ];

    foreach ($requiredColumns as $column => $alterSQL) {

        $checkColumn = $pdo->query("
            SHOW COLUMNS FROM accommodation_queries LIKE " .
            $pdo->quote($column)
        );

        if (!$checkColumn->fetch()) {
            $pdo->exec($alterSQL);
        }
    }

} catch (PDOException $ex) {

    $error = "Could not prepare the chat database. Please check your database.";

    error_log("Student chat table error: " . $ex->getMessage());

}


/* =========================================================
   CLEAR CHAT ONLY FOR STUDENT
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "clear_chat"
) {

    try {

        $clear = $pdo->prepare("
            UPDATE accommodation_queries
            SET student_hidden_at = CURRENT_TIMESTAMP
            WHERE request_id = ?
              AND student_id = ?
              AND owner_id = ?
              AND listing_id = ?
        ");

        $clear->execute([
            $request_id,
            $student_id,
            $owner_id,
            $listing_id
        ]);

        $_SESSION["student_chat_notice"] =
            "Chat cleared from your side successfully.";

    } catch (PDOException $ex) {

        $_SESSION["student_chat_notice"] =
            "Could not clear the chat. Please try again.";

        error_log("Student clear chat error: " . $ex->getMessage());

    }

    header("Location: student_queries.php?request_id=" . (int)$request_id);
    exit;
}


/* =========================================================
   DELETE STUDENT MESSAGE FOR EVERYONE
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "delete_message"
) {

    $query_id = filter_input(INPUT_POST, "query_id", FILTER_VALIDATE_INT);

    if (!$query_id || $query_id < 1) {

        $_SESSION["student_chat_notice"] = "Invalid message selected.";

    } else {

        try {

            /*
             * Verify that the message belongs to this student
             * and this accepted accommodation request.
             */

            $check = $pdo->prepare("
                SELECT aq.id
                FROM accommodation_queries aq
                INNER JOIN requests r ON r.id = aq.request_id
                INNER JOIN listings l ON l.id = aq.listing_id
                WHERE aq.id = ?
                  AND aq.request_id = ?
                  AND aq.student_id = ?
                  AND aq.owner_id = ?
                  AND aq.listing_id = ?
                  AND l.user_id = ?
                  AND r.status = 'accepted'
                  AND aq.student_hidden_at IS NULL
                LIMIT 1
            ");

            $check->execute([
                $query_id,
                $request_id,
                $student_id,
                $owner_id,
                $listing_id,
                $owner_id
            ]);

            if (!$check->fetch()) {

                $_SESSION["student_chat_notice"] =
                    "Message not found or you are not allowed to delete it.";

            } else {

                /*
                 * Delete the entire row.
                 * This removes the student's question and
                 * any owner reply attached to that question.
                 * Both users will no longer see this message.
                 */

                $delete = $pdo->prepare("
                    DELETE FROM accommodation_queries
                    WHERE id = ?
                      AND request_id = ?
                      AND student_id = ?
                      AND owner_id = ?
                      AND listing_id = ?
                ");

                $delete->execute([
                    $query_id,
                    $request_id,
                    $student_id,
                    $owner_id,
                    $listing_id
                ]);

                $_SESSION["student_chat_notice"] =
                    "Your message has been deleted for everyone.";

            }

        } catch (PDOException $ex) {

            $_SESSION["student_chat_notice"] =
                "Could not delete the message. Please try again.";

            error_log("Student delete message error: " . $ex->getMessage());

        }

    }

    header("Location: student_queries.php?request_id=" . (int)$request_id);
    exit;
}


/* =========================================================
   SEND STUDENT MESSAGE
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    !isset($_POST["action"])
) {

    $posted_request_id = filter_input(INPUT_POST, "request_id", FILTER_VALIDATE_INT);

    $query_message = trim((string)($_POST["query_message"] ?? ""));

    if (!$posted_request_id || $posted_request_id !== $request_id) {

        $error = "Invalid request. Please reopen this page from My Requests.";

    } elseif ($query_message === "") {

        $error = "Please write your question before sending.";

    } elseif (mb_strlen($query_message) > 5000) {

        $error = "Your question is too long. Please keep it under 5,000 characters.";

    } else {

        try {

            /* Recheck acceptance and ownership before inserting. */

            $verify = $pdo->prepare("
                SELECT r.id, l.user_id
                FROM requests r
                INNER JOIN listings l ON l.id = r.listing_id
                WHERE r.id = ?
                  AND r.student_id = ?
                  AND LOWER(TRIM(r.status)) = 'accepted'
                LIMIT 1
            ");

            $verify->execute([$request_id, $student_id]);

            $verified = $verify->fetch(PDO::FETCH_ASSOC);

            if (!$verified || (int)$verified["user_id"] !== $owner_id) {

                $error = "This request is no longer accepted, so you cannot send a query.";

            } else {

                /* Save the message first. */

                $insert = $pdo->prepare("
                    INSERT INTO accommodation_queries
                        (
                            request_id,
                            student_id,
                            owner_id,
                            listing_id,
                            query_message
                        )
                    VALUES (?, ?, ?, ?, ?)
                ");

                $insert->execute([
                    $request_id,
                    $student_id,
                    $owner_id,
                    $listing_id,
                    $query_message
                ]);

                /*
                 * Send email notification to the owner.
                 * Email failure does not affect the saved message.
                 */

                try {

                    $emailSent = sendChatNotificationEmail(
                        $request["owner_email"],
                        $request["owner_name"] ?: "Property Owner",
                        $request["student_name"] ?: "Student",
                        $request["title"],
                        $query_message
                    );

                    if (!$emailSent) {
                        error_log("CHAT EMAIL FAILED: Mailer returned false.");
                    } else {
                        error_log("CHAT EMAIL SUCCESS: Email sent to " . $request["owner_email"]);
                    }

                } catch (Throwable $mailError) {

                    error_log("CHAT EMAIL ERROR: " . $mailError->getMessage());

                }

                $_SESSION["student_chat_notice"] =
                    "Your question has been sent to the property owner.";

                header("Location: student_queries.php?request_id=" . (int)$request_id);
                exit;

            }

        } catch (PDOException $ex) {

            $error = "Could not save your question. Please try again.";

            error_log("Student query database error: " . $ex->getMessage());

        }

    }

}


/* =========================================================
   COUNT UNREAD OWNER REPLIES
========================================================= */

$unreadCount = 0;

try {

    $unreadStmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM accommodation_queries
        WHERE request_id = ?
          AND student_id = ?
          AND owner_id = ?
          AND student_hidden_at IS NULL
          AND owner_reply IS NOT NULL
          AND TRIM(owner_reply) <> ''
          AND student_read_at IS NULL
    ");

    $unreadStmt->execute([
        $request_id,
        $student_id,
        $owner_id
    ]);

    $unreadCount = (int)$unreadStmt->fetchColumn();

} catch (PDOException $ex) {

    error_log("Student unread count error: " . $ex->getMessage());

}


/* =========================================================
   MARK OWNER REPLIES AS READ WHEN STUDENT OPENS CHAT
========================================================= */

try {

    $markRead = $pdo->prepare("
        UPDATE accommodation_queries
        SET student_read_at = CURRENT_TIMESTAMP
        WHERE request_id = ?
          AND student_id = ?
          AND owner_id = ?
          AND student_hidden_at IS NULL
          AND owner_reply IS NOT NULL
          AND TRIM(owner_reply) <> ''
          AND student_read_at IS NULL
    ");

    $markRead->execute([
        $request_id,
        $student_id,
        $owner_id
    ]);

} catch (PDOException $ex) {

    error_log("Student mark read error: " . $ex->getMessage());

}


/* =========================================================
   FETCH CHAT HISTORY
========================================================= */

$queries = [];

try {

    $history = $pdo->prepare("
        SELECT
            id,
            query_message,
            owner_reply,
            status,
            created_at,
            replied_at
        FROM accommodation_queries
        WHERE request_id = ?
          AND student_id = ?
          AND owner_id = ?
          AND student_hidden_at IS NULL
        ORDER BY created_at DESC
    ");

    $history->execute([
        $request_id,
        $student_id,
        $owner_id
    ]);

    $queries = $history->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    $error = $error ?: "The query table is not ready yet. Please refresh after setup.";

    error_log("Student chat history error: " . $ex->getMessage());

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Chat with Owner - Smart Roommate Finder</title>

<style>

*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f3f6fb;color:#1f2937}
.header{background:#111827;color:#fff;padding:16px 26px;display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap}
.header a{color:#fff;text-decoration:none;margin-left:16px}
.container{max-width:1100px;margin:28px auto;padding:0 16px}
.page-title{margin:0 0 6px;font-size:27px}
.subtitle{margin:0 0 20px;color:#64748b}
.chat-shell{display:grid;grid-template-columns:290px minmax(0,1fr);min-height:610px;background:#fff;border:1px solid #e3e8f0;border-radius:16px;overflow:hidden;box-shadow:0 8px 28px rgba(15,23,42,.07)}
.chat-sidebar{border-right:1px solid #e5eaf1;background:#fff}
.sidebar-title{padding:20px;font-size:18px;font-weight:800;border-bottom:1px solid #edf0f5}
.owner-item{display:flex;align-items:center;gap:12px;padding:16px;background:#eef4ff}
.avatar{width:44px;height:44px;flex:0 0 44px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#dbeafe;color:#1d4ed8;font-weight:800;font-size:17px}
.owner-copy{display:flex;flex-direction:column;gap:5px;min-width:0}
.owner-copy strong{font-size:14px}
.owner-copy small{font-size:12px;color:#64748b}
.chat-window{display:flex;flex-direction:column;min-width:0;background:#f8fafc}
.chat-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;background:#fff;border-bottom:1px solid #e5eaf1}
.chat-header div{display:flex;flex-direction:column;gap:5px}
.chat-header small{color:#64748b;font-size:12px}
.alert{padding:11px 14px;border-radius:8px;margin:12px 20px 0}
.success{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}
.chat-messages{padding:20px;display:flex;flex-direction:column;gap:10px;flex:1;min-height:360px;max-height:520px;overflow-y:auto}
.date-label{text-align:center;font-size:11px;color:#94a3b8;margin:6px 0}
.bubble-row{display:flex;width:100%}
.bubble-row.outgoing{justify-content:flex-end}
.bubble-row.incoming{justify-content:flex-start}
.bubble{max-width:78%;padding:12px 15px;font-size:14px;line-height:1.5;white-space:pre-wrap;overflow-wrap:anywhere;box-shadow:0 1px 2px rgba(0,0,0,.04)}
.student-bubble{background:#dbeafe;color:#1e3a8a;border-radius:16px 5px 16px 16px}
.owner-bubble{background:#fff;color:#1f2937;border:1px solid #e5eaf1;border-radius:5px 16px 16px 16px}
.sender-label{font-size:11px;color:#94a3b8;margin:0 4px 3px}
.message-group{display:flex;flex-direction:column;gap:3px}
.message-group.student{align-items:flex-end}
.message-group.owner{align-items:flex-start}
.empty-chat{margin:auto;text-align:center;color:#64748b;padding:24px}
.chat-compose{display:flex;align-items:flex-end;gap:10px;margin:0 16px 16px;padding:11px;background:#fff;border:1px solid #dfe6ef;border-radius:14px}
.chat-compose textarea{flex:1;min-width:0;min-height:48px;max-height:130px;resize:vertical;border:0;outline:0;padding:10px;font:inherit;background:transparent}
.chat-compose button{border:0;background:#059669;color:#fff;border-radius:10px;padding:13px 17px;font-weight:bold;cursor:pointer}
.back-link{display:inline-block;margin-top:16px;color:#2563eb;text-decoration:none;font-weight:bold}

/* Delete and clear chat buttons */

.chat-header-actions{display:flex;align-items:center}
.clear-chat-button{border:0;background:#dc2626;color:#fff;border-radius:8px;padding:9px 12px;font-size:12px;font-weight:bold;cursor:pointer}
.delete-message-form{margin:4px 0 8px}
.delete-message-button{border:0;background:#ef4444;color:#fff;border-radius:6px;padding:5px 9px;font-size:11px;font-weight:bold;cursor:pointer}
.message-content{display:flex;flex-direction:column;align-items:flex-end}

@media(max-width:760px){
    .chat-shell{grid-template-columns:1fr}
    .chat-sidebar{border-right:0;border-bottom:1px solid #e5eaf1}
    .chat-messages{padding:14px;max-height:460px}
    .bubble{max-width:90%}
    .header{padding:15px}
}

@media(max-width:600px){
    .chat-header{flex-wrap:wrap}
    .chat-header-actions{width:100%;margin-left:56px}
}

</style>

</head>

<body>

<header class="header">

    <strong>🏠 Smart Roommate Finder</strong>

    <nav>
        <a href="my_requests.php">My Requests</a>
        <a href="student_dashboard.php">Dashboard</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <h1 class="page-title">Messages</h1>

    <p class="subtitle">
        Chat with the owner about your accepted accommodation request.
    </p>

    <div class="chat-shell">

        <aside class="chat-sidebar">

            <div class="sidebar-title">Chats</div>

            <div class="owner-item">

                <span class="avatar">
                    <?= e(mb_strtoupper(mb_substr((string)($request["owner_name"] ?: "O"), 0, 1))) ?>
                </span>

                <span class="owner-copy">

                    <strong>
                        <?= e($request["owner_name"] ?: "Property Owner") ?>
                    </strong>

                    <small><?= e($request["title"]) ?></small>

                    <small>Request #<?= (int)$request_id ?></small>

                </span>

            </div>

        </aside>

        <section class="chat-window">

            <header class="chat-header">

                <div>

                    <span class="avatar">
                        <?= e(mb_strtoupper(mb_substr((string)($request["owner_name"] ?: "O"), 0, 1))) ?>
                    </span>

                    <div>
                        <strong>
                            <?= e($request["owner_name"] ?: "Property Owner") ?>
                        </strong>

                        <small>
                            <?= e($request["title"]) ?>
                            · Request #<?= (int)$request_id ?>
                        </small>
                    </div>

                </div>

                <!-- CLEAR CHAT ONLY FOR STUDENT -->

                <div class="chat-header-actions">

                    <form
                        method="post"
                        action="student_queries.php?request_id=<?= (int)$request_id ?>"
                        onsubmit="return confirm('Clear this conversation only from your side? The owner will still see all messages.');"
                    >

                        <input type="hidden" name="action" value="clear_chat">

                        <button type="submit" class="clear-chat-button">
                            Clear Chat
                        </button>

                    </form>

                </div>

            </header>

            <?php if ($message !== ""): ?>

                <div class="alert success">
                    <?= e($message) ?>
                </div>

            <?php endif; ?>

            <?php if ($error !== ""): ?>

                <div class="alert error">
                    <?= e($error) ?>
                </div>

            <?php endif; ?>

            <div class="chat-messages" id="chatMessages">

                <?php if (!$queries): ?>

                    <div class="empty-chat">
                        No messages yet. Send a message to start the conversation.
                    </div>

                <?php else: ?>

                    <?php foreach (array_reverse($queries) as $item): ?>

                        <!-- STUDENT MESSAGE -->

                        <div class="message-group student">

                            <div class="sender-label">
                                You · <?= e(date("d M Y, h:i A", strtotime($item["created_at"]))) ?>
                            </div>

                            <div class="bubble-row outgoing">

                                <div class="message-content">

                                    <div class="bubble student-bubble">
                                        <?= e($item["query_message"]) ?>
                                    </div>

                                    <!-- DELETE STUDENT MESSAGE FOR EVERYONE -->

                                    <form
                                        method="post"
                                        action="student_queries.php?request_id=<?= (int)$request_id ?>"
                                        class="delete-message-form"
                                        onsubmit="return confirm('Delete this message for both you and the owner? Any owner reply attached to it will also be deleted.');"
                                    >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete_message"
                                        >

                                        <input
                                            type="hidden"
                                            name="query_id"
                                            value="<?= (int)$item["id"] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="delete-message-button"
                                        >
                                            Delete
                                        </button>

                                    </form>

                                </div>

                            </div>

                        </div>

                        <!-- OWNER REPLY -->

                        <?php if (trim((string)$item["owner_reply"]) !== ""): ?>

                            <div class="message-group owner">

                                <div class="sender-label">
                                    Owner
                                    <?= $item["replied_at"]
                                        ? " · " . e(date("d M Y, h:i A", strtotime($item["replied_at"])))
                                        : "" ?>
                                </div>

                                <div class="bubble-row incoming">

                                    <div class="bubble owner-bubble">
                                        <?= e($item["owner_reply"]) ?>
                                    </div>

                                </div>

                            </div>

                        <?php endif; ?>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

            <!-- SEND NEW MESSAGE -->

            <form
                class="chat-compose"
                method="post"
                action="student_queries.php?request_id=<?= (int)$request_id ?>"
            >

                <input
                    type="hidden"
                    name="request_id"
                    value="<?= (int)$request_id ?>"
                >

                <textarea
                    name="query_message"
                    maxlength="5000"
                    required
                    placeholder="Type a message..."
                ></textarea>

                <button type="submit">
                    Send ➤
                </button>

            </form>

        </section>

    </div>

    <a class="back-link" href="my_requests.php">
        ← Back to My Requests
    </a>

</main>

<script>

const chatMessages = document.getElementById('chatMessages');

if (chatMessages) {
    chatMessages.scrollTop = chatMessages.scrollHeight;
}

</script>

</body>
</html>