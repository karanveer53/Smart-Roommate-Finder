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
    die("Only students can submit reviews.");
}

/* ---------------------------------
   GET LISTING ID
--------------------------------- */

$listing_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;

if ($listing_id <= 0) {
    die("Invalid property ID.");
}

/* ---------------------------------
   GET PROPERTY
--------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        l.id,
        l.title,
        l.location,
        l.rent,
        l.listing_type,
        l.status,
        u.name AS owner_name
    FROM listings l
    INNER JOIN users u
        ON l.user_id = u.id
    WHERE l.id = ?
");

$stmt->execute([$listing_id]);

$property = $stmt->fetch();

if (!$property) {
    die("Property not found.");
}

/* ---------------------------------
   CHECK EXISTING REVIEW
--------------------------------- */

$stmt = $pdo->prepare("
    SELECT id
    FROM reviews
    WHERE listing_id = ?
      AND user_id = ?
");

$stmt->execute([
    $listing_id,
    $user_id
]);

$existing_review = $stmt->fetch();

/* ---------------------------------
   VARIABLES
--------------------------------- */

$message = "";
$message_type = "";

/* ---------------------------------
   SUBMIT REVIEW
--------------------------------- */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /* CSRF CHECK */

    verify_csrf();

    $rating = isset($_POST["rating"])
        ? (int) $_POST["rating"]
        : 0;

    $comment = trim(
        $_POST["comment"] ?? ""
    );


    /* ---------------------------------
       VALIDATION
    --------------------------------- */

    if ($rating < 1 || $rating > 5) {

        $message =
            "Please select a rating between 1 and 5.";

        $message_type = "error";

    } elseif (strlen($comment) > 1000) {

        $message =
            "Comment must be less than 1000 characters.";

        $message_type = "error";

    } elseif ($existing_review) {

        $message =
            "You have already reviewed this property.";

        $message_type = "error";

    } else {

        try {

            $stmt = $pdo->prepare("
                INSERT INTO reviews
                (
                    listing_id,
                    user_id,
                    rating,
                    comment
                )
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $listing_id,
                $user_id,
                $rating,
                $comment
            ]);

            $message =
                "Review submitted successfully!";

            $message_type = "success";

            $existing_review = true;

        } catch (PDOException $e) {

            $message =
                "Unable to submit review.";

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

<title>
    Review Property - Smart Roommate Finder
</title>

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

/* NAVBAR */

.navbar {
    background: #111827;

    color: white;

    padding: 16px 30px;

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

    margin-left: 20px;
}

.navbar a:hover {
    text-decoration: underline;
}

/* CONTAINER */

.container {
    width: 90%;

    max-width: 700px;

    margin: 50px auto;
}

/* CARD */

.card {
    background: white;

    padding: 30px;

    border-radius: 14px;

    box-shadow:
        0 5px 20px rgba(0,0,0,0.08);
}

/* PROPERTY */

.property {
    background: #f8fafc;

    padding: 20px;

    border-radius: 10px;

    margin-bottom: 25px;
}

.property h2 {
    margin-top: 0;
}

.property p {
    margin: 8px 0;
}

/* RATING */

.rating-title {
    font-weight: bold;

    margin-bottom: 10px;
}

.rating {
    display: flex;

    flex-direction: row-reverse;

    justify-content: flex-end;

    gap: 5px;

    margin-bottom: 25px;
}

.rating input {
    display: none;
}

.rating label {
    font-size: 40px;

    color: #d1d5db;

    cursor: pointer;

    transition: 0.2s;
}

.rating label:hover,
.rating label:hover ~ label,
.rating input:checked ~ label {
    color: #f59e0b;
}

/* TEXTAREA */

textarea {
    width: 100%;

    min-height: 140px;

    padding: 12px;

    border: 1px solid #d1d5db;

    border-radius: 8px;

    resize: vertical;

    font-size: 15px;

    font-family: Arial, sans-serif;
}

textarea:focus {
    outline: none;

    border-color: #2563eb;

    box-shadow:
        0 0 0 2px rgba(37,99,235,0.1);
}

/* BUTTON */

button {
    width: 100%;

    margin-top: 20px;

    padding: 13px;

    border: none;

    border-radius: 8px;

    background: #2563eb;

    color: white;

    font-size: 16px;

    font-weight: bold;

    cursor: pointer;
}

button:hover {
    background: #1d4ed8;
}

/* MESSAGE */

.message {
    padding: 12px;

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

/* BACK */

.back {
    display: inline-block;

    margin-top: 20px;

    color: #2563eb;

    text-decoration: none;
}

.back:hover {
    text-decoration: underline;
}

/* MOBILE */

@media (max-width: 700px) {

    .navbar {
        padding: 15px 20px;

        flex-direction: column;

        gap: 12px;

        align-items: flex-start;
    }

    .navbar a {
        margin-left: 0;

        margin-right: 15px;
    }

    .container {
        width: 95%;

        margin: 25px auto;
    }

    .card {
        padding: 20px;
    }

}

</style>

</head>

<body>


<!-- NAVBAR -->

<div class="navbar">

    <h2>
        Smart Roommate Finder
    </h2>

    <div>

        <a href="index.php">
            Home
        </a>

        <a href="find_accommodation.php">
            Find Accommodation
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>


<!-- MAIN -->

<div class="container">

<div class="card">


    <!-- PROPERTY INFORMATION -->

    <div class="property">

        <h2>
            <?php
            echo htmlspecialchars(
                $property["title"]
            );
            ?>
        </h2>

        <p>
            📍
            <?php
            echo htmlspecialchars(
                $property["location"]
            );
            ?>
        </p>

        <p>
            💰
            ₹<?php
            echo htmlspecialchars(
                $property["rent"]
            );
            ?>
        </p>

        <p>
            🏠
            <?php
            echo htmlspecialchars(
                ucwords(
                    str_replace(
                        "_",
                        " ",
                        $property["listing_type"]
                    )
                )
            );
            ?>
        </p>

        <p>
            👤 Owner:
            <?php
            echo htmlspecialchars(
                $property["owner_name"]
            );
            ?>
        </p>

    </div>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div
            class="message
            <?php echo htmlspecialchars(
                $message_type
            ); ?>"
        >

            <?php
            echo htmlspecialchars(
                $message
            );
            ?>

        </div>

    <?php endif; ?>


    <!-- REVIEW FORM -->

    <?php if (!$existing_review): ?>

        <form method="POST">

            <!-- CSRF TOKEN -->

            <?php echo csrf_input(); ?>


            <!-- RATING -->

            <div class="rating-title">

                Select your rating

            </div>


            <div class="rating">


                <input
                    type="radio"
                    name="rating"
                    id="star5"
                    value="5"
                    required
                >

                <label for="star5">
                    ★
                </label>


                <input
                    type="radio"
                    name="rating"
                    id="star4"
                    value="4"
                >

                <label for="star4">
                    ★
                </label>


                <input
                    type="radio"
                    name="rating"
                    id="star3"
                    value="3"
                >

                <label for="star3">
                    ★
                </label>


                <input
                    type="radio"
                    name="rating"
                    id="star2"
                    value="2"
                >

                <label for="star2">
                    ★
                </label>


                <input
                    type="radio"
                    name="rating"
                    id="star1"
                    value="1"
                >

                <label for="star1">
                    ★
                </label>


            </div>


            <!-- COMMENT -->

            <label for="comment">

                <strong>
                    Your Review
                </strong>

            </label>

            <br>
            <br>


            <textarea
                id="comment"
                name="comment"
                maxlength="1000"
                placeholder="Write your experience about this property..."
            ></textarea>


            <!-- SUBMIT -->

            <button type="submit">

                ⭐ Submit Review

            </button>

        </form>

    <?php else: ?>

        <div class="message success">

            You have already reviewed
            this property.

        </div>

    <?php endif; ?>


    <!-- BACK -->

    <a
        class="back"
        href="view_property.php?id=<?php echo $listing_id; ?>"
    >

        ← Back to Property

    </a>


</div>

</div>

</body>

</html>s