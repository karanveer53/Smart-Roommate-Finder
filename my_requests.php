<?php

session_start();

require_once "config/database.php";


// --------------------------------------------------
// LOGIN CHECK
// --------------------------------------------------

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}


// --------------------------------------------------
// STUDENT ONLY
// --------------------------------------------------

if ($_SESSION["user_role"] !== "student") {

    header("Location: login.php");
    exit;

}


$user_id = (int) $_SESSION["user_id"];


// --------------------------------------------------
// FETCH REQUESTS
// --------------------------------------------------

$stmt = $pdo->prepare("
    SELECT
        r.id AS request_id,
        r.status AS request_status,
        r.created_at AS request_date,

        l.id AS listing_id,
        l.title,
        l.description,
        l.location,
        l.rent,
        l.listing_type,
        l.room_type,
        l.accommodation_type,
        l.food_available,
        l.status AS listing_status,

        (
            SELECT li.id
            FROM listing_images li
            WHERE li.listing_id = l.id
            ORDER BY li.id ASC
            LIMIT 1
        ) AS first_image_id

    FROM requests r

    INNER JOIN listings l
        ON r.listing_id = l.id

    WHERE r.student_id = ?

    ORDER BY r.created_at DESC
");

$stmt->execute([$user_id]);

$requests = $stmt->fetchAll();


// --------------------------------------------------
// ESCAPE FUNCTION
// --------------------------------------------------

function e($value)
{
    return htmlspecialchars(
        (string) $value,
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

<title>My Requests - Smart Roommate Finder</title>

<style>

* {
    box-sizing: border-box;
}

body {

    margin: 0;

    font-family: Arial, sans-serif;

    background: #f5f7fb;

    color: #222;

}


/* HEADER */

.header {

    background: #111827;

    color: white;

    padding: 18px 40px;

    display: flex;

    justify-content: space-between;

    align-items: center;

}

.logo {

    font-size: 22px;

    font-weight: bold;

}

.header a {

    color: white;

    text-decoration: none;

    margin-left: 20px;

}


/* CONTAINER */

.container {

    max-width: 1150px;

    margin: 40px auto;

    padding: 0 20px;

}

.page-title {

    margin-bottom: 8px;

    font-size: 32px;

}

.subtitle {

    color: #666;

    margin-bottom: 30px;

}


/* EMPTY */

.empty {

    background: white;

    padding: 50px;

    border-radius: 14px;

    text-align: center;

    box-shadow: 0 5px 20px rgba(0,0,0,0.06);

}

.empty h2 {

    margin-bottom: 10px;

}

.empty p {

    color: #666;

}

.btn {

    display: inline-block;

    padding: 11px 18px;

    border-radius: 8px;

    text-decoration: none;

    font-weight: bold;

    margin-top: 15px;

}

.btn-primary {

    background: #2563eb;

    color: white;

}


/* GRID */

.requests-grid {

    display: grid;

    grid-template-columns:
        repeat(auto-fit, minmax(320px, 1fr));

    gap: 25px;

}


/* CARD */

.card {

    background: white;

    border-radius: 14px;

    overflow: hidden;

    box-shadow: 0 5px 20px rgba(0,0,0,0.07);

}


/* IMAGE */

.card-image {

    width: 100%;

    height: 210px;

    object-fit: cover;

    background: #e5e7eb;

}

.no-image {

    width: 100%;

    height: 210px;

    background: #e5e7eb;

    display: flex;

    align-items: center;

    justify-content: center;

    color: #777;

    font-size: 16px;

}


/* CONTENT */

.card-content {

    padding: 20px;

}

.card-title {

    font-size: 21px;

    font-weight: bold;

    margin-bottom: 10px;

}

.location {

    color: #666;

    margin-bottom: 10px;

}

.rent {

    font-size: 20px;

    font-weight: bold;

    margin-bottom: 12px;

}


/* BADGES */

.badge {

    display: inline-block;

    padding: 6px 10px;

    border-radius: 20px;

    font-size: 13px;

    font-weight: bold;

    margin-right: 5px;

    margin-bottom: 8px;

}

.pending {

    background: #fef3c7;

    color: #92400e;

}

.accepted {

    background: #dcfce7;

    color: #166534;

}

.rejected {

    background: #fee2e2;

    color: #991b1b;

}

.cancelled {

    background: #e5e7eb;

    color: #374151;

}

.available {

    background: #dbeafe;

    color: #1e40af;

}

.occupied {

    background: #fee2e2;

    color: #991b1b;

}


/* DETAILS */

.details {

    margin-top: 12px;

    color: #555;

    line-height: 1.7;

}


/* BUTTON */

.view-btn {

    display: inline-block;

    margin-top: 15px;

    padding: 10px 16px;

    background: #2563eb;

    color: white;

    text-decoration: none;

    border-radius: 8px;

    font-weight: bold;

}

.view-btn:hover {

    background: #1d4ed8;

}

.query-btn {
    background: #059669;
    margin-left: 8px;
}

.query-btn:hover {
    background: #047857;
}


/* RESPONSIVE */

@media (max-width: 600px) {

    .header {

        padding: 15px 20px;

    }

    .container {

        margin-top: 25px;

    }

    .page-title {

        font-size: 26px;

    }

}

</style>

</head>


<body>


<!-- HEADER -->

<div class="header">

    <div class="logo">
        🏠 Smart Roommate Finder
    </div>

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

    <h1 class="page-title">
        My Requests
    </h1>

    <p class="subtitle">
        Track the accommodation requests you have sent.
    </p>


<?php if (empty($requests)): ?>


    <!-- EMPTY STATE -->

    <div class="empty">

        <h2>
            No Requests Yet
        </h2>

        <p>
            You haven't sent any accommodation requests yet.
        </p>

        <a
            href="find_accommodation.php"
            class="btn btn-primary"
        >
            Find Accommodation
        </a>

    </div>


<?php else: ?>


    <!-- REQUEST GRID -->

    <div class="requests-grid">


    <?php foreach ($requests as $request): ?>


        <div class="card">


            <!-- IMAGE -->

            <?php if (!empty($request["first_image_id"])): ?>

                <img
                    src="image.php?id=<?= (int) $request["first_image_id"] ?>"
                    class="card-image"
                    alt="<?= e($request["title"]) ?>"
                >

            <?php else: ?>

                <div class="no-image">
                    No Image Available
                </div>

            <?php endif; ?>


            <!-- CONTENT -->

            <div class="card-content">


                <div class="card-title">

                    <?= e($request["title"]) ?>

                </div>


                <div class="location">

                    📍 <?= e($request["location"]) ?>

                </div>


                <div class="rent">

                    ₹<?= number_format(
                        (float) $request["rent"],
                        2
                    ) ?>

                    / month

                </div>


                <!-- REQUEST STATUS -->

                <?php

                $request_status =
                    strtolower(
                        $request["request_status"]
                    );

                ?>

                <span
                    class="badge <?= e($request_status) ?>"
                >

                    Request:
                    <?= e(
                        ucfirst($request_status)
                    ) ?>

                </span>


                <!-- LISTING STATUS -->

                <?php

                $listing_status =
                    strtolower(
                        $request["listing_status"]
                    );

                ?>

                <span
                    class="badge <?= e($listing_status) ?>"
                >

                    Property:
                    <?= e(
                        ucfirst($listing_status)
                    ) ?>

                </span>


                <!-- DETAILS -->

                <div class="details">

                    <strong>Type:</strong>
                    <?= e(
                        ucwords(
                            str_replace(
                                "_",
                                " ",
                                $request["listing_type"]
                            )
                        )
                    ) ?>

                    <br>


                    <?php if (!empty($request["room_type"])): ?>

                        <strong>Room:</strong>
                        <?= e(
                            $request["room_type"]
                        ) ?>

                        <br>

                    <?php endif; ?>


                    <?php if (!empty($request["accommodation_type"])): ?>

                        <strong>Accommodation:</strong>
                        <?= e(
                            $request["accommodation_type"]
                        ) ?>

                        <br>

                    <?php endif; ?>


                    <?php if (!empty($request["food_available"])): ?>

                        <strong>Food:</strong>
                        <?= e(
                            $request["food_available"]
                        ) ?>

                        <br>

                    <?php endif; ?>


                    <strong>Requested On:</strong>

                    <?= e(
                        date(
                            "d M Y, h:i A",
                            strtotime(
                                $request["request_date"]
                            )
                        )
                    ) ?>

                </div>


                <!-- VIEW PROPERTY -->

                <a
                    href="view_property.php?id=<?= (int) $request["listing_id"] ?>"
                    class="view-btn"
                >
                    View Property
                </a>

                <!-- Ask Owner a Question: visible only for accepted requests -->
                <?php if (strtolower(trim($request["request_status"])) === "accepted"): ?>
                    <a
                        href="student_queries.php?request_id=<?= (int) $request["request_id"] ?>"
                        class="view-btn query-btn"
                    >
                        💬 Ask Owner a Question
                    </a>
                <?php endif; ?>

            </div>
        </div>
    <?php endforeach; ?>

    </div>
<?php endif; ?>
</div>

</body>

</html>