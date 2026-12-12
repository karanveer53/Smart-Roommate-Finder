<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

/* =========================================================
   LOGIN CHECK
========================================================= */

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}

/* =========================================================
   OWNER ROLE CHECK
========================================================= */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "owner"
) {

    header("Location: login.php");
    exit;

}

$user_id = (int) $_SESSION["user_id"];

/* =========================================================
   GET OWNER PROPERTIES
========================================================= */

$stmt = $pdo->prepare(
    "SELECT
        l.*,

        (
            SELECT li.id
            FROM listing_images li
            WHERE li.listing_id = l.id
            ORDER BY li.id ASC
            LIMIT 1
        ) AS first_image_id

     FROM listings l

     WHERE l.user_id = ?

     ORDER BY l.created_at DESC"
);

$stmt->execute([$user_id]);

$properties = $stmt->fetchAll();

/* =========================================================
   LISTING TYPE LABELS
========================================================= */

$listing_type_labels = [

    "entire_flat" =>
        "Entire Flat",

    "roommate_required" =>
        "Roommate Required",

    "pg" =>
        "PG"

];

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
    My Properties | Smart Roommate Finder
</title>

<style>

/* =========================================================
   RESET
========================================================= */

* {

    box-sizing: border-box;

}

/* =========================================================
   BODY
========================================================= */

body {

    margin: 0;

    font-family:
        Arial,
        sans-serif;

    background: #f4f7fb;

    color: #1f2937;

}

/* =========================================================
   NAVBAR
========================================================= */

.navbar {

    background: #111827;

    color: white;

    padding: 18px 40px;

    display: flex;

    justify-content: space-between;

    align-items: center;

}

.navbar h2 {

    margin: 0;

    font-size: 21px;

}

.navbar-links {

    display: flex;

    gap: 20px;

}

.navbar a {

    color: white;

    text-decoration: none;

    font-size: 14px;

}

.navbar a:hover {

    text-decoration: underline;

}

/* =========================================================
   CONTAINER
========================================================= */

.container {

    max-width: 1200px;

    margin: 35px auto;

    padding: 0 20px;

}

/* =========================================================
   PAGE HEADER
========================================================= */

.page-header {

    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 25px;

}

.page-header h1 {

    margin: 0;

    font-size: 30px;

}

.page-header p {

    margin: 7px 0 0;

    color: #6b7280;

}

/* =========================================================
   ADD BUTTON
========================================================= */

.add-button {

    background: #2563eb;

    color: white;

    text-decoration: none;

    padding: 12px 20px;

    border-radius: 8px;

    font-size: 14px;

    font-weight: 600;

}

.add-button:hover {

    background: #1d4ed8;

}

/* =========================================================
   PROPERTY GRID
========================================================= */

.property-grid {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 25px;

}

/* =========================================================
   PROPERTY CARD
========================================================= */

.property-card {

    background: white;

    border-radius: 15px;

    overflow: hidden;

    box-shadow:
        0 5px 20px
        rgba(0,0,0,0.07);

    transition:
        transform 0.2s,
        box-shadow 0.2s;

}

.property-card:hover {

    transform: translateY(-3px);

    box-shadow:
        0 10px 30px
        rgba(0,0,0,0.10);

}

/* =========================================================
   IMAGE
========================================================= */

.property-image {

    width: 100%;

    height: 240px;

    background: #e5e7eb;

    position: relative;

}

.property-image img {

    width: 100%;

    height: 100%;

    object-fit: cover;

    display: block;

}

/* =========================================================
   NO IMAGE
========================================================= */

.no-image {

    height: 100%;

    display: flex;

    justify-content: center;

    align-items: center;

    flex-direction: column;

    color: #6b7280;

    font-size: 14px;

}

.no-image-icon {

    font-size: 45px;

    margin-bottom: 8px;

}

/* =========================================================
   STATUS
========================================================= */

.status-badge {

    position: absolute;

    top: 15px;

    right: 15px;

    padding: 7px 12px;

    border-radius: 20px;

    font-size: 12px;

    font-weight: bold;

    text-transform: capitalize;

    background: white;

    box-shadow:
        0 2px 8px
        rgba(0,0,0,0.15);

}

/* =========================================================
   CARD CONTENT
========================================================= */

.property-content {

    padding: 22px;

}

.property-content h2 {

    margin: 0 0 8px;

    font-size: 21px;

}

.property-location {

    color: #6b7280;

    font-size: 14px;

    margin-bottom: 15px;

}

/* =========================================================
   TYPE
========================================================= */

.type-badge {

    display: inline-block;

    background: #dbeafe;

    color: #1d4ed8;

    padding: 6px 10px;

    border-radius: 15px;

    font-size: 12px;

    font-weight: 600;

    margin-bottom: 15px;

}

/* =========================================================
   RENT
========================================================= */

.rent {

    font-size: 24px;

    font-weight: bold;

    color: #2563eb;

    margin-bottom: 15px;

}

.rent span {

    color: #6b7280;

    font-size: 13px;

    font-weight: normal;

}

/* =========================================================
   DETAILS
========================================================= */

.details {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 10px;

    margin-bottom: 18px;

}

.detail {

    background: #f8fafc;

    padding: 10px;

    border-radius: 8px;

}

.detail-label {

    font-size: 11px;

    color: #6b7280;

    margin-bottom: 4px;

}

.detail-value {

    font-size: 14px;

    font-weight: 600;

}

/* =========================================================
   AMENITIES
========================================================= */

.amenities-title {

    font-size: 13px;

    font-weight: 600;

    margin-bottom: 8px;

}

.amenities {

    display: flex;

    flex-wrap: wrap;

    gap: 7px;

    margin-bottom: 18px;

}

.amenity {

    background: #eff6ff;

    color: #1d4ed8;

    padding: 5px 9px;

    border-radius: 12px;

    font-size: 11px;

}

/* =========================================================
   BUTTONS
========================================================= */

.actions {

    display: flex;

    gap: 8px;

}

.action-button {

    flex: 1;

    text-align: center;

    text-decoration: none;

    padding: 10px 8px;

    border-radius: 7px;

    font-size: 13px;

    font-weight: 600;

    border: none;

    cursor: pointer;

    font-family:
        Arial,
        sans-serif;

}

.view {

    background: #e0f2fe;

    color: #0369a1;

}

.edit {

    background: #fef3c7;

    color: #92400e;

}

.delete {

    background: #fee2e2;

    color: #b91c1c;

}

.delete:hover {

    background: #fecaca;

}

/* =========================================================
   EMPTY STATE
========================================================= */

.empty-state {

    background: white;

    border-radius: 15px;

    padding: 70px 30px;

    text-align: center;

    box-shadow:
        0 5px 20px
        rgba(0,0,0,0.07);

}

.empty-icon {

    font-size: 55px;

    margin-bottom: 15px;

}

.empty-state h2 {

    margin-bottom: 10px;

}

.empty-state p {

    color: #6b7280;

    margin-bottom: 25px;

}

/* =========================================================
   SUCCESS MESSAGE
========================================================= */

.success {

    background: #dcfce7;

    color: #166534;

    padding: 14px 18px;

    border-radius: 8px;

    margin-bottom: 20px;

}

/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 850px) {

    .property-grid {

        grid-template-columns: 1fr;

    }

}

@media (max-width: 600px) {

    .navbar {

        padding: 15px 20px;

    }

    .navbar-links {

        gap: 10px;

    }

    .page-header {

        flex-direction: column;

        align-items: flex-start;

        gap: 15px;

    }

    .actions {

        flex-direction: column;

    }

}

</style>

</head>

<body>

<!-- =====================================================
     NAVBAR
====================================================== -->

<div class="navbar">

    <h2>
        Smart Roommate Finder
    </h2>

    <div class="navbar-links">

        <a href="owner_dashboard.php">
            Dashboard
        </a>

        <a href="add_property.php">
            Add Property
        </a>

        <a href="profile.php">
            Profile
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>

<!-- =====================================================
     MAIN CONTAINER
====================================================== -->

<div class="container">

    <!-- PAGE HEADER -->

    <div class="page-header">

        <div>

            <h1>
                My Properties
            </h1>

            <p>
                Manage all properties you have listed.
            </p>

        </div>

        <a
            href="add_property.php"
            class="add-button"
        >
            + Add Property
        </a>

    </div>

    <!-- =================================================
         SUCCESS MESSAGE
    ================================================== -->

    <?php if (
        isset($_GET["added"]) &&
        $_GET["added"] === "1"
    ): ?>

        <div class="success">

            ✓ Property added successfully.

        </div>

    <?php endif; ?>


    <?php if (
        isset($_GET["deleted"]) &&
        $_GET["deleted"] === "1"
    ): ?>

        <div class="success">

            ✓ Property deleted successfully.

        </div>

    <?php endif; ?>


    <?php if (
        isset($_GET["updated"]) &&
        $_GET["updated"] === "1"
    ): ?>

        <div class="success">

            ✓ Property updated successfully.

        </div>

    <?php endif; ?>


    <!-- =================================================
         PROPERTIES
    ================================================== -->

    <?php if (empty($properties)): ?>

        <div class="empty-state">

            <div class="empty-icon">
                🏠
            </div>

            <h2>
                No Properties Yet
            </h2>

            <p>
                You haven't listed any properties yet.
            </p>

            <a
                href="add_property.php"
                class="add-button"
            >
                Add Your First Property
            </a>

        </div>

    <?php else: ?>

        <div class="property-grid">

            <?php foreach (
                $properties
                as $property
            ): ?>

                <?php

                $type =
                    $listing_type_labels[
                        $property["listing_type"]
                    ]
                    ??
                    $property["listing_type"];


                $amenity_list = [];


                if (
                    !empty(
                        trim(
                            (string)
                            $property["amenities"]
                        )
                    )
                ) {

                    $amenity_list =
                        array_filter(
                            array_map(
                                "trim",
                                explode(
                                    ",",
                                    $property["amenities"]
                                )
                            )
                        );

                }

                ?>

                <!-- PROPERTY CARD -->

                <div class="property-card">

                    <!-- IMAGE -->

                    <div class="property-image">

                        <?php if (
                            !empty(
                                $property[
                                    "first_image_id"
                                ]
                            )
                        ): ?>

                            <img
                                src="image.php?id=<?= (int)$property["first_image_id"] ?>"
                                alt="<?= htmlspecialchars(
                                    $property["title"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>"
                                loading="lazy"
                            >

                        <?php else: ?>

                            <div class="no-image">

                                <div class="no-image-icon">
                                    🏠
                                </div>

                                No photo available

                            </div>

                        <?php endif; ?>

                        <!-- STATUS -->

                        <div class="status-badge">

                            <?= htmlspecialchars(
                                $property["status"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </div>

                    </div>

                    <!-- CONTENT -->

                    <div class="property-content">

                        <h2>

                            <?= htmlspecialchars(
                                $property["title"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </h2>

                        <div class="property-location">

                            📍

                            <?= htmlspecialchars(
                                $property["location"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </div>

                        <div class="type-badge">

                            <?= htmlspecialchars(
                                $type,
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>

                        </div>

                        <div class="rent">

                            ₹<?= number_format(
                                (float)
                                $property["rent"],
                                2
                            ) ?>

                            <span>
                                / month
                            </span>

                        </div>

                        <!-- DETAILS -->

                        <div class="details">

                            <!-- ROOM TYPE -->

                            <div class="detail">

                                <div class="detail-label">
                                    Room Type
                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(
                                        $property["room_type"]
                                        ?: "Not specified",
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>

                                </div>

                            </div>


                            <!-- CAPACITY -->

                            <div class="detail">

                                <div class="detail-label">
                                    Capacity
                                </div>

                                <div class="detail-value">

                                    <?= $property["total_capacity"] !== null
                                        ? (int)$property["total_capacity"]
                                        : "N/A"
                                    ?>

                                </div>

                            </div>


                            <!-- OCCUPANTS -->

                            <div class="detail">

                                <div class="detail-label">
                                    Occupants
                                </div>

                                <div class="detail-value">

                                    <?= (int)
                                        $property[
                                            "current_occupants"
                                        ]
                                    ?>

                                </div>

                            </div>


                            <!-- AVAILABLE BEDS -->

                            <div class="detail">

                                <div class="detail-label">
                                    Available Beds
                                </div>

                                <div class="detail-value">

                                    <?= $property["available_beds"] !== null
                                        ? (int)$property["available_beds"]
                                        : "N/A"
                                    ?>

                                </div>

                            </div>

                        </div>

                        <!-- AMENITIES -->

                        <?php if (
                            !empty($amenity_list)
                        ): ?>

                            <div class="amenities-title">

                                Amenities

                            </div>

                            <div class="amenities">

                                <?php

                                /*
                                 * Display maximum 5
                                 * amenities on card.
                                 */

                                $display_amenities =
                                    array_slice(
                                        $amenity_list,
                                        0,
                                        5
                                    );

                                ?>

                                <?php foreach (
                                    $display_amenities
                                    as $amenity
                                ): ?>

                                    <span class="amenity">

                                        <?= htmlspecialchars(
                                            $amenity,
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>

                                    </span>

                                <?php endforeach; ?>


                                <?php if (
                                    count($amenity_list) > 5
                                ): ?>

                                    <span class="amenity">

                                        +<?= count(
                                            $amenity_list
                                        ) - 5 ?>

                                    </span>

                                <?php endif; ?>

                            </div>

                        <?php endif; ?>


                        <!-- ACTIONS -->

                        <div class="actions">

                            <!-- VIEW -->

                            <a
                                href="view_property.php?id=<?= (int)$property["id"] ?>"
                                class="action-button view"
                            >
                                View
                            </a>


                            <!-- EDIT -->

                            <a
                                href="edit_property.php?id=<?= (int)$property["id"] ?>"
                                class="action-button edit"
                            >
                                Edit
                            </a>


                            <!-- DELETE -->

                            <form
                                method="POST"
                                action="delete_property.php"
                                style="
                                    flex:1;
                                    margin:0;
                                "
                                onsubmit="
                                    return confirm(
                                        'Are you sure you want to delete this property?'
                                    );
                                "
                            >

                                <?php echo csrf_input(); ?>

                                <input
                                    type="hidden"
                                    name="listing_id"
                                    value="<?= (int)$property["id"] ?>"
                                >

                                <button
                                    type="submit"
                                    class="action-button delete"
                                    style="width:100%;"
                                >
                                    Delete
                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>

</html>