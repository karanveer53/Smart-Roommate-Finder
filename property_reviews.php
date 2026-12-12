<?php

session_start();
require_once "config/database.php";

/* ---------------------------------
   LOGIN CHECK
--------------------------------- */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];
$user_role = $_SESSION["user_role"];

/* ---------------------------------
   PROPERTY ID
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
   GET RATING SUMMARY
--------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        COUNT(*) AS total_reviews,
        COALESCE(AVG(rating), 0) AS average_rating
    FROM reviews
    WHERE listing_id = ?
");

$stmt->execute([$listing_id]);

$summary = $stmt->fetch();

$total_reviews = (int) $summary["total_reviews"];
$average_rating = (float) $summary["average_rating"];

/* ---------------------------------
   GET ALL REVIEWS
--------------------------------- */

$stmt = $pdo->prepare("
    SELECT
        r.id,
        r.rating,
        r.comment,
        r.created_at,
        u.name AS reviewer_name
    FROM reviews r
    INNER JOIN users u
        ON r.user_id = u.id
    WHERE r.listing_id = ?
    ORDER BY r.created_at DESC
");

$stmt->execute([$listing_id]);

$reviews = $stmt->fetchAll();

/* ---------------------------------
   ESCAPE FUNCTION
--------------------------------- */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>
    Reviews - <?= e($property["title"]) ?>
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

    padding: 17px 35px;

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

/* CONTAINER */

.container {

    width: 92%;

    max-width: 950px;

    margin: 35px auto;
}

/* PROPERTY HEADER */

.property-header {

    background: white;

    padding: 25px;

    border-radius: 14px;

    box-shadow:
        0 5px 20px rgba(0,0,0,0.07);

    margin-bottom: 20px;
}

.property-header h1 {

    margin: 0 0 8px;

    font-size: 28px;
}

.location {

    color: #6b7280;

    margin-bottom: 8px;
}

/* RATING SUMMARY */

.rating-summary {

    background: white;

    padding: 25px;

    border-radius: 14px;

    box-shadow:
        0 5px 20px rgba(0,0,0,0.07);

    margin-bottom: 20px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 20px;
}

.average {

    text-align: center;

    min-width: 180px;
}

.average-number {

    font-size: 48px;

    font-weight: bold;

    color: #f59e0b;
}

.stars {

    color: #f59e0b;

    font-size: 25px;

    letter-spacing: 2px;
}

.review-count {

    color: #6b7280;

    margin-top: 5px;
}

/* BUTTON */

.review-button {

    display: inline-block;

    padding: 12px 20px;

    background: #2563eb;

    color: white;

    text-decoration: none;

    border-radius: 8px;

    font-weight: bold;
}

.review-button:hover {

    background: #1d4ed8;
}

/* REVIEW CARD */

.review-card {

    background: white;

    padding: 22px;

    border-radius: 14px;

    box-shadow:
        0 5px 20px rgba(0,0,0,0.07);

    margin-bottom: 15px;
}

.review-top {

    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 10px;
}

.reviewer {

    font-weight: bold;

    font-size: 17px;
}

.review-date {

    color: #6b7280;

    font-size: 13px;
}

.review-stars {

    color: #f59e0b;

    font-size: 20px;

    margin-bottom: 10px;
}

.review-comment {

    color: #4b5563;

    line-height: 1.6;

    white-space: pre-line;
}

/* EMPTY */

.empty {

    background: white;

    padding: 60px 25px;

    border-radius: 14px;

    text-align: center;

    box-shadow:
        0 5px 20px rgba(0,0,0,0.07);
}

.empty-icon {

    font-size: 50px;

    margin-bottom: 15px;
}

.empty h2 {

    margin-bottom: 8px;
}

.empty p {

    color: #6b7280;
}

/* BACK */

.back {

    display: inline-block;

    margin-top: 20px;

    color: #2563eb;

    text-decoration: none;

}

/* MOBILE */

@media (max-width: 650px) {

    .rating-summary {

        flex-direction: column;

        text-align: center;
    }

    .navbar {

        padding: 15px 20px;
    }

    .navbar a {

        margin-left: 10px;
    }

}

</style>

</head>

<body>


<!-- NAVBAR -->

<div class="navbar">

    <h2>
        🏠 Smart Roommate Finder
    </h2>

    <div>

        <a href="student_dashboard.php">
            Dashboard
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>


<div class="container">


    <!-- PROPERTY -->

    <div class="property-header">

        <h1>
            <?= e($property["title"]) ?>
        </h1>

        <div class="location">
            📍 <?= e($property["location"]) ?>
        </div>

        <div>
            💰 ₹<?= number_format(
                (float)$property["rent"],
                2
            ) ?> / month
        </div>

        <div>
            👤 Owner:
            <?= e($property["owner_name"]) ?>
        </div>

    </div>


    <!-- RATING SUMMARY -->

    <div class="rating-summary">

        <div class="average">

            <div class="average-number">

                <?= number_format(
                    $average_rating,
                    1
                ) ?>

            </div>

            <div class="stars">

                <?php

                $rounded_rating =
                    (int) round($average_rating);

                for ($i = 1; $i <= 5; $i++) {

                    echo $i <= $rounded_rating
                        ? "★"
                        : "☆";
                }

                ?>

            </div>

            <div class="review-count">

                <?= $total_reviews ?>
                review<?= $total_reviews == 1 ? "" : "s" ?>

            </div>

        </div>


        <?php if ($user_role === "student"): ?>

            <a
                href="add_review.php?id=<?= $listing_id ?>"
                class="review-button"
            >
                ⭐ Write a Review
            </a>

        <?php endif; ?>

    </div>


    <!-- REVIEWS -->

    <?php if (empty($reviews)): ?>

        <div class="empty">

            <div class="empty-icon">
                ⭐
            </div>

            <h2>
                No Reviews Yet
            </h2>

            <p>
                Be the first student to review this property.
            </p>

        </div>

    <?php else: ?>


        <?php foreach ($reviews as $review): ?>

            <div class="review-card">

                <div class="review-top">

                    <div class="reviewer">

                        👤
                        <?= e(
                            $review["reviewer_name"]
                        ) ?>

                    </div>

                    <div class="review-date">

                        <?= e(
                            date(
                                "d M Y",
                                strtotime(
                                    $review["created_at"]
                                )
                            )
                        ) ?>

                    </div>

                </div>


                <div class="review-stars">

                    <?php

                    for (
                        $i = 1;
                        $i <= 5;
                        $i++
                    ) {

                        echo $i <= (int)$review["rating"]
                            ? "★"
                            : "☆";
                    }

                    ?>

                </div>


                <?php if (
                    !empty($review["comment"])
                ): ?>

                    <div class="review-comment">

                        <?= e(
                            $review["comment"]
                        ) ?>

                    </div>

                <?php endif; ?>


            </div>

        <?php endforeach; ?>


    <?php endif; ?>


    <a
        href="view_property.php?id=<?= $listing_id ?>"
        class="back"
    >
        ← Back to Property
    </a>


</div>

</body>

</html>