
<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

/* ---------------------------------
   LOGIN CHECK
--------------------------------- */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

/* ---------------------------------
   STUDENT ONLY
--------------------------------- */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {
    http_response_code(403);
    exit("Only students can manage favorites.");
}

/* ---------------------------------
   POST ONLY
--------------------------------- */

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: find_accommodation.php");
    exit;
}

/* ---------------------------------
   CSRF CHECK
--------------------------------- */

verify_csrf();

/* ---------------------------------
   GET LISTING ID AND ACTION
--------------------------------- */

$listing_id = filter_input(
    INPUT_POST,
    "listing_id",
    FILTER_VALIDATE_INT
);

$action = $_POST["action"] ?? "toggle";

if (!$listing_id || $listing_id <= 0) {
    $_SESSION["favorite_message"] = "Invalid property ID.";
    header("Location: find_accommodation.php");
    exit;
}

if (!in_array($action, ["add", "remove", "toggle"], true)) {
    $_SESSION["favorite_message"] = "Invalid favorite action.";
    header("Location: find_accommodation.php");
    exit;
}

try {

    /* ---------------------------------
       CHECK PROPERTY
    --------------------------------- */

    $stmt = $pdo->prepare("
        SELECT id
        FROM listings
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$listing_id]);

    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $_SESSION["favorite_message"] = "Property not found.";
        header("Location: find_accommodation.php");
        exit;
    }

    /* ---------------------------------
       CHECK EXISTING FAVORITE
    --------------------------------- */

    $stmt = $pdo->prepare("
        SELECT id
        FROM favorites
        WHERE user_id = ?
          AND listing_id = ?
        LIMIT 1
    ");

    $stmt->execute([$user_id, $listing_id]);

    $favorite = $stmt->fetch(PDO::FETCH_ASSOC);

    /* ---------------------------------
       REMOVE FAVORITE
    --------------------------------- */

    if ($action === "remove") {

        if ($favorite) {
            $stmt = $pdo->prepare("
                DELETE FROM favorites
                WHERE user_id = ?
                  AND listing_id = ?
            ");

            $stmt->execute([$user_id, $listing_id]);

            $_SESSION["favorite_message"] =
                "Property removed from favorites.";
        } else {
            $_SESSION["favorite_message"] =
                "This property is not in your favorites.";
        }

        header("Location: my_favorites.php");
        exit;
    }

    /* ---------------------------------
       ADD FAVORITE
    --------------------------------- */

    if ($action === "add") {

        if (!$favorite) {
            $stmt = $pdo->prepare("
                INSERT INTO favorites (user_id, listing_id)
                VALUES (?, ?)
            ");

            $stmt->execute([$user_id, $listing_id]);

            $_SESSION["favorite_message"] =
                "Property added to favorites.";
        } else {
            $_SESSION["favorite_message"] =
                "Property is already in your favorites.";
        }

        header("Location: view_property.php?id=" . $listing_id);
        exit;
    }

    /* ---------------------------------
       TOGGLE FAVORITE
    --------------------------------- */

    if ($action === "toggle") {

        if ($favorite) {
            $stmt = $pdo->prepare("
                DELETE FROM favorites
                WHERE user_id = ?
                  AND listing_id = ?
            ");

            $stmt->execute([$user_id, $listing_id]);

            $_SESSION["favorite_message"] =
                "Property removed from favorites.";
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO favorites (user_id, listing_id)
                VALUES (?, ?)
            ");

            $stmt->execute([$user_id, $listing_id]);

            $_SESSION["favorite_message"] =
                "Property added to favorites.";
        }

        header("Location: view_property.php?id=" . $listing_id);
        exit;
    }

} catch (PDOException $e) {

    error_log("Favorite operation error: " . $e->getMessage());

    $_SESSION["favorite_message"] =
        "Could not update favorites. Please try again.";

    header("Location: find_accommodation.php");
    exit;
}
