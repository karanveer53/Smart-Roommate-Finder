<?php

// Allow this script to run only through the command line.
// This prevents visitors from triggering it through a browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/mailer.php';

try {
    // Find requests that are still pending after 72 hours.
    $stmt = $pdo->prepare("
        SELECT
            r.id AS request_id,
            u.name AS student_name,
            u.email AS student_email,
            l.title AS listing_title
        FROM requests r
        INNER JOIN users u
            ON u.id = r.student_id
        INNER JOIN listings l
            ON l.id = r.listing_id
        WHERE r.status = 'pending'
          AND r.created_at <= DATE_SUB(NOW(), INTERVAL 72 HOUR)
    ");

    $stmt->execute();

    $expiredRequests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $processedCount = 0;

    foreach ($expiredRequests as $request) {

        // Reject only if the request is still pending and is at least 72 hours old.
        $update = $pdo->prepare("
            UPDATE requests
            SET status = 'rejected'
            WHERE id = ?
              AND status = 'pending'
              AND created_at <= DATE_SUB(NOW(), INTERVAL 72 HOUR)
        ");

        $update->execute([
            (int) $request['request_id']
        ]);

        // Send the email only when this script actually changed the status.
        if ($update->rowCount() === 1) {

            $processedCount++;

            try {
                $emailSent = sendStudentRequestDecisionEmail(
                    $request['student_email'],
                    $request['student_name'],
                    $request['listing_title'],
                    'expired'
                );

                if (!$emailSent) {
                    error_log(
                        'Expiration email failed for request ID '
                        . $request['request_id']
                    );
                }

            } catch (Throwable $emailError) {
                error_log(
                    'Expiration email error for request ID '
                    . $request['request_id']
                    . ': '
                    . $emailError->getMessage()
                );
            }
        }
    }

    echo "Expired requests processed: " . $processedCount . PHP_EOL;

} catch (Throwable $e) {

    error_log(
        'Smart Roommate Finder expiration job error: '
        . $e->getMessage()
    );

    fwrite(
        STDERR,
        "Unable to process expired requests. Check the PHP error log."
        . PHP_EOL
    );

    exit(1);
}
