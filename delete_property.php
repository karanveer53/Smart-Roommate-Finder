<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

/*
|--------------------------------------------------------------------------
| Check Login
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Check Owner Role
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "owner"
) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

/*
|--------------------------------------------------------------------------
| Only POST Request Allowed
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Invalid request method.");
}

/*
|--------------------------------------------------------------------------
| Verify CSRF Token
|--------------------------------------------------------------------------
*/

verify_csrf();

/*
|--------------------------------------------------------------------------
| Validate Property ID
|--------------------------------------------------------------------------
*/

if (
    !isset($_POST["listing_id"]) ||
    !is_numeric($_POST["listing_id"])
) {
    die("Invalid property ID.");
}

$listing_id = (int) $_POST["listing_id"];

if ($listing_id <= 0) {
    die("Invalid property ID.");
}

/*
|--------------------------------------------------------------------------
| Check Property Ownership
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare(
    "SELECT id, title
     FROM listings
     WHERE id = ?
     AND user_id = ?
     LIMIT 1"
);

$stmt->execute([
    $listing_id,
    $user_id
]);

$listing = $stmt->fetch();

if (!$listing) {
    die("Property not found or you are not authorized to delete it.");
}

/*
|--------------------------------------------------------------------------
| Delete Property
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare(
        "DELETE FROM listings
         WHERE id = ?
         AND user_id = ?"
    );

    $stmt->execute([
        $listing_id,
        $user_id
    ]);

    /*
    |--------------------------------------------------------------------------
    | Redirect After Successful Delete
    |--------------------------------------------------------------------------
    */

    header("Location: my_properties.php?deleted=1");
    exit;

} catch (PDOException $e) {

    die("Unable to delete the property. Please try again.");
}

?>