
<?php
session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

// Only allow logged-in users
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// Only allow POST requests
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    exit("Invalid request method.");
}

// Verify CSRF token
verify_csrf();

// Get listing ID
$listing_id = filter_input(INPUT_POST, "listing_id", FILTER_VALIDATE_INT);

if (!$listing_id || $listing_id <= 0) {
    $_SESSION["favorite_message"] = "Invalid property selected.";
    header("Location: find_accommodation.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

try {
    // Confirm that the property exists
    $check = $pdo->prepare(
        "SELECT id FROM listings WHERE id = ? LIMIT 1"
    );
    $check->execute([$listing_id]);

    if (!$check->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION["favorite_message"] = "Property not found.";
        header("Location: find_accommodation.php");
        exit;
    }

    // Check whether it is already a favorite
    $checkFavorite = $pdo->prepare(
        "SELECT 1 FROM favorites
         WHERE user_id = ? AND listing_id = ?
         LIMIT 1"
    );
    $checkFavorite->execute([$user_id, $listing_id]);

    if ($checkFavorite->fetchColumn()) {
        $_SESSION["favorite_message"] = "This property is already in your favorites.";
    } else {
        // Add favorite
        $insert = $pdo->prepare(
            "INSERT INTO favorites (user_id, listing_id)
             VALUES (?, ?)"
        );
        $insert->execute([$user_id, $listing_id]);

        $_SESSION["favorite_message"] = "Property added to favorites successfully.";
    }

} catch (PDOException $e) {
    error_log("Add favorite error: " . $e->getMessage());
    $_SESSION["favorite_message"] = "Could not update favorites. Please try again.";
}

// Return to the accommodation page
header("Location: find_accommodation.php");
exit;
?>