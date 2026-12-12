<?php
session_start();

require_once "config/database.php";
require_once __DIR__ . "/includes/mailer.php";

/* =========================================================
   OWNER LOGIN CHECK
========================================================= */

if (!isset($_SESSION["user_id"]) || ($_SESSION["user_role"] ?? "") !== "owner") {
    header("Location: login.php");
    exit;
}

$owner_id = (int) $_SESSION["user_id"];

$notice = "";
$error = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

/* =========================================================
   CREATE TABLE AND CHECK REQUIRED COLUMN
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
            INDEX idx_aq_owner (owner_id),
            INDEX idx_aq_student (student_id),
            INDEX idx_aq_request (request_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $columnCheck = $pdo->query("
        SHOW COLUMNS FROM accommodation_queries
        LIKE 'owner_hidden_at'
    ");

    if (!$columnCheck->fetch()) {

        $pdo->exec("
            ALTER TABLE accommodation_queries
            ADD COLUMN owner_hidden_at TIMESTAMP NULL DEFAULT NULL
        ");

    }

} catch (PDOException $ex) {

    $error = "Could not prepare the query table. Please check your database.";

    error_log("Accommodation query table error: " . $ex->getMessage());

}


/* =========================================================
   DELETE OWNER REPLY FOR EVERYONE
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "delete_reply"
) {

    $query_id = filter_input(INPUT_POST, "query_id", FILTER_VALIDATE_INT);

    $chatKey = trim((string)($_POST["chat_key"] ?? ""));

    if (!$query_id || $query_id < 1) {

        $error = "Invalid message selected.";

    } else {

        try {

            /* Verify that this reply belongs to the logged-in owner. */

            $check = $pdo->prepare("
                SELECT aq.id
                FROM accommodation_queries aq
                INNER JOIN requests r ON r.id = aq.request_id
                INNER JOIN listings l ON l.id = aq.listing_id
                WHERE aq.id = ?
                  AND aq.owner_id = ?
                  AND l.user_id = ?
                  AND r.status = 'accepted'
                  AND aq.owner_hidden_at IS NULL
                  AND aq.owner_reply IS NOT NULL
                  AND TRIM(aq.owner_reply) <> ''
                LIMIT 1
            ");

            $check->execute([
                $query_id,
                $owner_id,
                $owner_id
            ]);

            if (!$check->fetch()) {

                $error = "Reply not found or you are not allowed to delete it.";

            } else {

                /*
                 * Delete only the owner's reply.
                 * Student's original question remains.
                 * The reply disappears from both users' chats.
                 */

                $delete = $pdo->prepare("
                    UPDATE accommodation_queries
                    SET owner_reply = NULL,
                        status = 'open',
                        replied_at = NULL
                    WHERE id = ?
                      AND owner_id = ?
                      AND owner_hidden_at IS NULL
                ");

                $delete->execute([
                    $query_id,
                    $owner_id
                ]);

                $notice = "Your reply has been deleted for everyone.";

            }

        } catch (PDOException $ex) {

            $error = "Could not delete the reply.";

            error_log("Delete owner reply error: " . $ex->getMessage());

        }

    }

    $_SESSION["owner_chat_notice"] = $notice;
    $_SESSION["owner_chat_error"] = $error;

    $redirectUrl = "owner_queries.php";

    if ($chatKey !== "") {
        $redirectUrl .= "?chat=" . rawurlencode($chatKey);
    }

    header("Location: " . $redirectUrl);
    exit;

}


/* =========================================================
   CLEAR CHAT ONLY FOR OWNER
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    ($_POST["action"] ?? "") === "clear_chat"
) {

    $student_id = filter_input(INPUT_POST, "student_id", FILTER_VALIDATE_INT);

    $request_id = filter_input(INPUT_POST, "request_id", FILTER_VALIDATE_INT);

    $listing_id = filter_input(INPUT_POST, "listing_id", FILTER_VALIDATE_INT);

    if (!$student_id || !$request_id || !$listing_id) {

        $error = "Invalid conversation selected.";

    } else {

        try {

            /* Verify conversation ownership. */

            $check = $pdo->prepare("
                SELECT COUNT(*)
                FROM accommodation_queries aq
                INNER JOIN requests r ON r.id = aq.request_id
                INNER JOIN listings l ON l.id = aq.listing_id
                WHERE aq.owner_id = ?
                  AND aq.student_id = ?
                  AND aq.request_id = ?
                  AND aq.listing_id = ?
                  AND l.user_id = ?
                  AND r.status = 'accepted'
            ");

            $check->execute([
                $owner_id,
                $student_id,
                $request_id,
                $listing_id,
                $owner_id
            ]);

            if ((int)$check->fetchColumn() === 0) {

                $error = "Conversation not found or access denied.";

            } else {

                /*
                 * Hide the conversation only from the owner.
                 * Student can still see all messages.
                 */

                $clear = $pdo->prepare("
                    UPDATE accommodation_queries
                    SET owner_hidden_at = CURRENT_TIMESTAMP
                    WHERE owner_id = ?
                      AND student_id = ?
                      AND request_id = ?
                      AND listing_id = ?
                ");

                $clear->execute([
                    $owner_id,
                    $student_id,
                    $request_id,
                    $listing_id
                ]);

                $notice = "Chat cleared from your side successfully.";

            }

        } catch (PDOException $ex) {

            $error = "Could not clear the conversation.";

            error_log("Clear owner chat error: " . $ex->getMessage());

        }

    }

    $_SESSION["owner_chat_notice"] = $notice;
    $_SESSION["owner_chat_error"] = $error;

    header("Location: owner_queries.php");
    exit;

}


/* =========================================================
   OWNER REPLY + STUDENT EMAIL NOTIFICATION
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["query_id"], $_POST["owner_reply"]) &&
    !isset($_POST["action"])
) {

    $query_id = filter_input(INPUT_POST, "query_id", FILTER_VALIDATE_INT);

    $reply = trim((string)$_POST["owner_reply"]);

    $chatKey = trim((string)($_GET["chat"] ?? ""));

    if (!$query_id || $query_id < 1) {

        $error = "Invalid query selected.";

    } elseif ($reply === "") {

        $error = "Please type a reply before submitting.";

    } elseif (mb_strlen($reply) > 5000) {

        $error = "Your reply is too long. Please keep it under 5,000 characters.";

    } else {

        try {

            /* Verify query ownership and fetch student details. */

            $check = $pdo->prepare("
                SELECT
                    aq.id,
                    aq.owner_reply,
                    student.name AS student_name,
                    student.email AS student_email,
                    owner.name AS owner_name,
                    l.title AS listing_title
                FROM accommodation_queries aq
                INNER JOIN requests r ON r.id = aq.request_id
                INNER JOIN listings l ON l.id = aq.listing_id
                INNER JOIN users student ON student.id = aq.student_id
                INNER JOIN users owner ON owner.id = aq.owner_id
                WHERE aq.id = ?
                  AND aq.owner_id = ?
                  AND l.user_id = ?
                  AND r.status = 'accepted'
                  AND aq.owner_hidden_at IS NULL
                LIMIT 1
            ");

            $check->execute([
                $query_id,
                $owner_id,
                $owner_id
            ]);

            $chatRecord = $check->fetch(PDO::FETCH_ASSOC);

            if (!$chatRecord) {

                $error = "Query not found, or you are not allowed to reply to it.";

            } elseif (trim((string)$chatRecord["owner_reply"]) !== "") {

                $error = "You have already replied to this question.";

            } else {

                /* Save the reply first. */

                $update = $pdo->prepare("
                    UPDATE accommodation_queries
                    SET owner_reply = ?,
                        status = 'replied',
                        replied_at = CURRENT_TIMESTAMP
                    WHERE id = ?
                      AND owner_id = ?
                      AND owner_hidden_at IS NULL
                      AND (owner_reply IS NULL OR TRIM(owner_reply) = '')
                ");

                $update->execute([
                    $reply,
                    $query_id,
                    $owner_id
                ]);

                if ($update->rowCount() > 0) {

                    /*
                     * Send email to student.
                     * Email failure does not affect saved reply.
                     */

                    try {

                        $emailSent = sendChatNotificationEmail(
                            $chatRecord["student_email"],
                            $chatRecord["student_name"] ?: "Student",
                            $chatRecord["owner_name"] ?: "Property Owner",
                            $chatRecord["listing_title"],
                            $reply
                        );

                        if (!$emailSent) {

                            error_log(
                                "OWNER REPLY EMAIL FAILED. Query ID: " . $query_id
                            );

                        }

                    } catch (Throwable $mailError) {

                        error_log(
                            "OWNER REPLY EMAIL ERROR: " . $mailError->getMessage()
                        );

                    }

                    $notice = "Your reply has been sent to the student.";

                } else {

                    $error = "This question has already been answered.";

                }

            }

        } catch (PDOException $ex) {

            $error = "Could not save the reply. Please try again.";

            error_log("Owner reply database error: " . $ex->getMessage());

        }

    }

    $_SESSION["owner_chat_notice"] = $notice;
    $_SESSION["owner_chat_error"] = $error;

    $redirectUrl = "owner_queries.php";

    if ($chatKey !== "") {
        $redirectUrl .= "?chat=" . rawurlencode($chatKey);
    }

    header("Location: " . $redirectUrl);
    exit;

}


/* =========================================================
   DISPLAY SUCCESS AND ERROR MESSAGES
========================================================= */

if (isset($_SESSION["owner_chat_notice"])) {

    $notice = $_SESSION["owner_chat_notice"];

    unset($_SESSION["owner_chat_notice"]);

}

if (isset($_SESSION["owner_chat_error"])) {

    $error = $_SESSION["owner_chat_error"];

    unset($_SESSION["owner_chat_error"]);

}


/* =========================================================
   FETCH OWNER CONVERSATIONS
========================================================= */

$queries = [];

try {

    $stmt = $pdo->prepare("
        SELECT
            aq.id AS query_id,
            aq.student_id,
            aq.query_message,
            aq.owner_reply,
            aq.status AS query_status,
            aq.created_at,
            aq.replied_at,
            r.id AS request_id,
            l.id AS listing_id,
            l.title,
            u.name AS student_name,
            u.email AS student_email
        FROM accommodation_queries aq
        INNER JOIN requests r ON r.id = aq.request_id
        INNER JOIN listings l ON l.id = aq.listing_id
        INNER JOIN users u ON u.id = aq.student_id
        WHERE aq.owner_id = ?
          AND l.user_id = ?
          AND r.status = 'accepted'
          AND aq.owner_hidden_at IS NULL
        ORDER BY aq.created_at DESC
    ");

    $stmt->execute([
        $owner_id,
        $owner_id
    ]);

    $queries = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    $error = $error ?: "Could not load questions. Make sure the accommodation_queries table exists.";

    error_log("Owner queries fetch error: " . $ex->getMessage());

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Student Queries - Smart Roommate Finder</title>

<style>

*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#f5f7fb;color:#1f2937}
.header{background:#111827;color:#fff;padding:18px 30px;display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}
.header a{color:#fff;text-decoration:none;margin-left:16px}
.container{max-width:1000px;margin:35px auto;padding:0 18px}
h1{margin:0 0 8px;font-size:29px}
.subtitle{color:#64748b;margin-bottom:24px}
.card{background:#fff;border-radius:14px;padding:23px;margin-bottom:20px;box-shadow:0 5px 20px rgba(0,0,0,.06)}
.property{font-size:18px;font-weight:bold;margin:0 0 8px}
.meta{color:#64748b;font-size:14px}
.question{background:#f8fafc;padding:14px;border-radius:8px;white-space:pre-wrap;overflow-wrap:anywhere;margin:10px 0 16px}
.reply{background:#ecfdf5;padding:14px;border-radius:8px;white-space:pre-wrap;overflow-wrap:anywhere;margin:10px 0}
label{display:block;font-weight:bold;margin:12px 0 7px}
textarea{width:100%;min-height:105px;padding:12px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;resize:vertical}
button{background:#059669;color:#fff;border:0;border-radius:8px;padding:11px 16px;font-weight:bold;cursor:pointer;margin-top:10px}
.notice,.error{padding:12px 14px;border-radius:8px;margin:16px 0}
.notice{background:#dcfce7;color:#166534}
.error{background:#fee2e2;color:#991b1b}
.empty{background:#fff;padding:35px;border-radius:14px;text-align:center;color:#64748b}
.messenger{display:grid;grid-template-columns:300px minmax(0,1fr);min-height:590px;background:#fff;border:1px solid #e6ebf2;border-radius:16px;overflow:hidden;box-shadow:0 8px 28px rgba(15,23,42,.07)}
.chat-sidebar{background:#fff;border-right:1px solid #e6ebf2}
.sidebar-title{font-size:18px;font-weight:800;padding:22px 20px;border-bottom:1px solid #edf0f5}
.chat-list-item{display:flex;gap:12px;padding:15px 14px;border-bottom:1px solid #f0f2f6;text-decoration:none;color:#1f2937}
.chat-list-item:hover,.chat-list-item.active{background:#eef4ff}
.chat-avatar{width:43px;height:43px;flex:0 0 43px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#dbeafe;color:#1d4ed8;font-size:17px;font-weight:800}
.chat-avatar.large{width:45px;height:45px;flex-basis:45px}
.chat-list-copy{min-width:0;display:flex;flex-direction:column;gap:4px}
.chat-list-copy strong{font-size:14px}
.chat-list-copy small,.chat-header small{font-size:12px;color:#64748b}
.chat-list-copy span{font-size:12px;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:205px}
.chat-window{display:flex;flex-direction:column;min-width:0;background:#f8fafc}
.chat-header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:16px 20px;background:#fff;border-bottom:1px solid #e6ebf2}
.chat-header div{display:flex;flex-direction:column;gap:5px}
.chat-header-info{display:flex;align-items:center;gap:12px;min-width:0}
.chat-header-actions{margin-left:auto}
.chat-messages{padding:22px;display:flex;flex-direction:column;gap:10px;min-height:500px}
.chat-date{text-align:center;font-size:11px;color:#94a3b8;margin:7px 0}
.bubble-row{display:flex;width:100%}
.bubble-row.incoming{justify-content:flex-start}
.bubble-row.outgoing{justify-content:flex-end}
.bubble{max-width:min(75%,520px);padding:12px 15px;font-size:14px;line-height:1.5;white-space:pre-wrap;overflow-wrap:anywhere;box-shadow:0 1px 2px rgba(0,0,0,.04)}
.student-bubble{background:#fff;color:#1f2937;border:1px solid #e7ebf2;border-radius:5px 16px 16px 16px}
.owner-bubble{background:#dbeafe;color:#1e3a8a;border-radius:16px 5px 16px 16px}
.chat-reply-form{display:flex;align-items:flex-end;gap:10px;margin-top:14px;padding:12px;background:#fff;border:1px solid #e3e8f0;border-radius:14px}
.conversation-complete{text-align:center;color:#64748b;font-size:13px;padding:15px;background:#fff;border-radius:12px;border:1px solid #e3e8f0}
.chat-reply-form textarea{min-height:48px;max-height:130px;resize:vertical;border:0;outline:0;padding:10px;flex:1;font:inherit;background:transparent}
.chat-reply-form button{margin:0;border-radius:10px;padding:12px 16px;white-space:nowrap}

/* Delete and clear chat buttons */

.clear-chat-button{background:#dc2626;padding:9px 12px;font-size:12px;margin:0}
.delete-message-form{margin:4px 0 8px}
.delete-message-button{background:#ef4444;padding:5px 9px;font-size:11px;margin:0;border-radius:6px}
.message-content{display:flex;flex-direction:column;align-items:flex-end}

@media(max-width:760px){
    .messenger{grid-template-columns:1fr}
    .chat-sidebar{border-right:0;border-bottom:1px solid #e6ebf2;max-height:240px;overflow-y:auto}
    .chat-messages{padding:15px}
    .bubble{max-width:90%}
}
@media(max-width:600px){
    .header{padding:16px}
    .header a{margin-left:8px}
    .card{padding:17px}
    .message-row,.owner-message{max-width:100%;width:100%}
    .chat-header{flex-wrap:wrap}
    .chat-header-actions{width:100%;margin-left:57px}
}

</style>

</head>

<body>

<header class="header">

    <strong>🏠 Smart Roommate Finder</strong>

    <nav>
        <a href="owner_dashboard.php">Dashboard</a>
        <a href="owner_requests.php">Manage Requests</a>
        <a href="logout.php">Logout</a>
    </nav>

</header>

<main class="container">

    <h1>💬 Student Queries</h1>

    <p class="subtitle">
        View questions from students whose accommodation requests you accepted,
        and reply to them here.
    </p>

    <?php if ($notice !== ""): ?>
        <div class="notice"><?= e($notice) ?></div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="error"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$queries): ?>

        <div class="empty">
            No questions received yet for your accepted accommodation requests.
        </div>

    <?php else: ?>

        <?php

        $conversations = [];

        foreach ($queries as $item) {

            $conversationKey =
                (int)$item["student_id"] . "_" .
                (int)$item["request_id"] . "_" .
                (int)$item["listing_id"];

            if (!isset($conversations[$conversationKey])) {

                $conversations[$conversationKey] = [
                    "student_id" => (int)$item["student_id"],
                    "student_name" => $item["student_name"],
                    "title" => $item["title"],
                    "request_id" => (int)$item["request_id"],
                    "listing_id" => (int)$item["listing_id"],
                    "messages" => []
                ];

            }

            $conversations[$conversationKey]["messages"][] = $item;

        }

        $selectedKey = isset($_GET["chat"])
            ? (string)$_GET["chat"]
            : (string)array_key_first($conversations);

        if (!isset($conversations[$selectedKey])) {
            $selectedKey = (string)array_key_first($conversations);
        }

        $selectedChat = $conversations[$selectedKey];

        /* Find newest unanswered student question. */

        $pendingQueryId = null;

        foreach ($selectedChat["messages"] as $pendingMessage) {

            if (trim((string)$pendingMessage["owner_reply"]) === "") {

                $pendingQueryId = (int)$pendingMessage["query_id"];

                break;

            }

        }

        ?>

        <div class="messenger">

            <aside class="chat-sidebar">

                <div class="sidebar-title">Messages</div>

                <?php foreach ($conversations as $key => $conversation): ?>

                    <?php

                    $lastMessage = $conversation["messages"][0];

                    $preview = trim((string)$lastMessage["query_message"]);

                    if (trim((string)$lastMessage["owner_reply"]) !== "") {
                        $preview = "You: " . trim((string)$lastMessage["owner_reply"]);
                    }

                    if (mb_strlen($preview) > 48) {
                        $preview = mb_substr($preview, 0, 48) . "…";
                    }

                    ?>

                    <a
                        class="chat-list-item <?= $key === $selectedKey ? "active" : "" ?>"
                        href="owner_queries.php?chat=<?= rawurlencode($key) ?>"
                    >

                        <span class="chat-avatar">
                            <?= e(mb_strtoupper(mb_substr((string)($conversation["student_name"] ?: "S"), 0, 1))) ?>
                        </span>

                        <span class="chat-list-copy">

                            <strong>
                                <?= e($conversation["student_name"] ?: "Student") ?>
                            </strong>

                            <small><?= e($conversation["title"]) ?></small>

                            <span><?= e($preview) ?></span>

                        </span>

                    </a>

                <?php endforeach; ?>

            </aside>

            <section class="chat-window">

                <header class="chat-header">

                    <div class="chat-header-info">

                        <span class="chat-avatar large">
                            <?= e(mb_strtoupper(mb_substr((string)($selectedChat["student_name"] ?: "S"), 0, 1))) ?>
                        </span>

                        <div>

                            <strong>
                                <?= e($selectedChat["student_name"] ?: "Student") ?>
                            </strong>

                            <small>
                                <?= e($selectedChat["title"]) ?>
                                · Request #<?= (int)$selectedChat["request_id"] ?>
                            </small>

                        </div>

                    </div>

                    <!-- CLEAR CHAT ONLY FOR OWNER -->

                    <div class="chat-header-actions">

                        <form
                            method="post"
                            action="owner_queries.php"
                            onsubmit="return confirm('Clear this entire conversation from your side? The student will still see all messages.');"
                        >

                            <input type="hidden" name="action" value="clear_chat">

                            <input
                                type="hidden"
                                name="student_id"
                                value="<?= (int)$selectedChat["student_id"] ?>"
                            >

                            <input
                                type="hidden"
                                name="request_id"
                                value="<?= (int)$selectedChat["request_id"] ?>"
                            >

                            <input
                                type="hidden"
                                name="listing_id"
                                value="<?= (int)$selectedChat["listing_id"] ?>"
                            >

                            <button type="submit" class="clear-chat-button">
                                Clear Chat
                            </button>

                        </form>

                    </div>

                </header>

                <div class="chat-messages">

                    <?php foreach (array_reverse($selectedChat["messages"]) as $item): ?>

                        <div class="chat-date">
                            <?= e(date("d M Y, h:i A", strtotime($item["created_at"]))) ?>
                        </div>

                        <!-- STUDENT MESSAGE -->

                        <div class="bubble-row incoming">

                            <div class="bubble student-bubble">
                                <?= e($item["query_message"]) ?>
                            </div>

                        </div>

                        <!-- OWNER REPLY -->

                        <?php if (trim((string)$item["owner_reply"]) !== ""): ?>

                            <div class="chat-date">
                                You replied
                                <?= $item["replied_at"]
                                    ? " · " . e(date("d M Y, h:i A", strtotime($item["replied_at"])))
                                    : "" ?>
                            </div>

                            <div class="bubble-row outgoing">

                                <div class="message-content">

                                    <div class="bubble owner-bubble">
                                        <?= e($item["owner_reply"]) ?>
                                    </div>

                                    <!-- DELETE OWNER REPLY FOR EVERYONE -->

                                    <form
                                        method="post"
                                        action="owner_queries.php?chat=<?= rawurlencode($selectedKey) ?>"
                                        class="delete-message-form"
                                        onsubmit="return confirm('Delete your reply for both you and the student?');"
                                    >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="delete_reply"
                                        >

                                        <input
                                            type="hidden"
                                            name="query_id"
                                            value="<?= (int)$item["query_id"] ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="chat_key"
                                            value="<?= e($selectedKey) ?>"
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

                        <?php endif; ?>

                    <?php endforeach; ?>

                    <?php if ($pendingQueryId !== null): ?>

                        <form
                            class="chat-reply-form"
                            method="post"
                            action="owner_queries.php?chat=<?= rawurlencode($selectedKey) ?>"
                        >

                            <input
                                type="hidden"
                                name="query_id"
                                value="<?= $pendingQueryId ?>"
                            >

                            <textarea
                                name="owner_reply"
                                maxlength="5000"
                                required
                                placeholder="Write a reply to this conversation..."
                            ></textarea>

                            <button type="submit" aria-label="Send reply">
                                Send ➤
                            </button>

                        </form>

                    <?php else: ?>

                        <div class="conversation-complete">
                            You've replied to all questions in this conversation.
                        </div>

                    <?php endif; ?>

                </div>

            </section>

        </div>

    <?php endif; ?>

</main>

</body>
</html>