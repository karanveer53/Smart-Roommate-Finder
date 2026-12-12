
<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

/* =====================================================
   LOGIN CHECK
===================================================== */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/* =====================================================
   STUDENT ONLY
===================================================== */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

/* =====================================================
   GET FAVORITE PROPERTIES
===================================================== */

$stmt = $pdo->prepare("
    SELECT
        l.id,
        l.title,
        l.description,
        l.amenities,
        l.listing_type,
        l.location,
        l.rent,
        l.room_type,
        l.accommodation_type,
        l.food_available,
        l.total_capacity,
        l.current_occupants,
        l.total_beds,
        l.available_beds,
        l.status,
        (
            SELECT li.id
            FROM listing_images li
            WHERE li.listing_id = l.id
            ORDER BY li.id ASC
            LIMIT 1
        ) AS first_image_id
    FROM favorites f
    INNER JOIN listings l
        ON f.listing_id = l.id
    WHERE f.user_id = ?
    ORDER BY f.created_at DESC
");

$stmt->execute([$user_id]);
$favorites = $stmt->fetchAll();

/* =====================================================
   HELPER FUNCTIONS
===================================================== */

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function getListingType($type)
{
    switch ($type) {
        case "entire_flat":
            return "Entire Flat";

        case "roommate_required":
            return "Roommate Required";

        case "pg":
            return "PG";

        default:
            return ucfirst(
                str_replace("_", " ", $type)
            );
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

    <title>My Favorites - Smart Roommate Finder</title>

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

        /* HEADER */

        .header {
            background: #2563eb;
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

        .dashboard-button {
            background: white;
            color: #2563eb;
            padding: 9px 16px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
        }

        /* CONTAINER */

        .container {
            width: 1100px;
            max-width: 92%;
            margin: 35px auto;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h1 {
            margin-bottom: 8px;
        }

        .page-heading p {
            color: #6b7280;
        }

        /* PROPERTY GRID */

        .property-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 25px;
        }

        .property-card {
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            transition: 0.2s;
        }

        .property-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
        }

        /* PROPERTY IMAGE */

        .property-image {
            width: 100%;
            height: 210px;
            object-fit: cover;
            display: block;
        }

        .no-image {
            height: 210px;
            background: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #6b7280;
            font-size: 15px;
        }

        /* PROPERTY CONTENT */

        .property-content {
            padding: 20px;
        }

        .property-content h2 {
            margin: 0 0 10px;
            color: #1d4ed8;
            font-size: 20px;
        }

        .location {
            color: #6b7280;
            margin-bottom: 12px;
        }

        .type {
            display: inline-block;
            background: #eff6ff;
            color: #2563eb;
            padding: 6px 10px;
            border-radius: 5px;
            font-size: 13px;
            margin-bottom: 12px;
        }

        .rent {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 12px;
        }

        .details {
            color: #4b5563;
            font-size: 14px;
            line-height: 1.7;
        }

        .amenities {
            margin-top: 12px;
            color: #4b5563;
            font-size: 14px;
            line-height: 1.5;
        }

        /* BUTTONS */

        .buttons {
            display: flex;
            gap: 10px;
            margin-top: 18px;
            align-items: stretch;
        }

        .button {
            flex: 1;
            text-align: center;
            padding: 10px;
            border-radius: 6px;
            text-decoration: none;
            font-family: Arial, sans-serif;
            font-size: 14px;
            font-weight: bold;
        }

        .view-button {
            background: #2563eb;
            color: white;
        }

        .remove-button {
            background: #fee2e2;
            color: #dc2626;
        }

        .view-button:hover {
            background: #1d4ed8;
        }

        .remove-button:hover {
            background: #fecaca;
        }

        /* EMPTY STATE */

        .empty {
            background: white;
            padding: 60px 30px;
            border-radius: 12px;
            text-align: center;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.06);
        }

        .empty-icon {
            font-size: 55px;
            margin-bottom: 15px;
        }

        .empty h2 {
            margin-bottom: 10px;
        }

        .empty p {
            color: #6b7280;
        }

        .find-button {
            display: inline-block;
            margin-top: 15px;
            background: #2563eb;
            color: white;
            padding: 11px 20px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
        }

        /* RESPONSIVE */

        @media (max-width: 900px) {
            .property-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 600px) {
            .property-grid {
                grid-template-columns: 1fr;
            }

            .header {
                padding: 15px 20px;
            }

            .logo {
                font-size: 18px;
            }

            .buttons {
                flex-direction: column;
            }
        }

    
        /* ===== Modern Smart Roommate Finder Favorites UI ===== */
        :root {
            --brand: #315efb;
            --brand-dark: #2448cf;
            --ink: #17243b;
            --muted: #718096;
            --line: #e4eaf4;
            --surface: #ffffff;
        }

        html { scroll-behavior: smooth; }

        body {
            min-height: 100vh;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            color: var(--ink);
            background:
                radial-gradient(ellipse at 8% 0%, rgba(49,94,251,.09), transparent 32%),
                #f4f7fc;
        }

        .header {
            padding: 16px clamp(20px, 5vw, 72px);
            min-height: 76px;
            background: rgba(255,255,255,.96);
            color: var(--ink);
            border-bottom: 1px solid var(--line);
            box-shadow: 0 4px 22px rgba(25,42,80,.045);
            gap: 18px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 19px;
            font-weight: 800;
            letter-spacing: -.4px;
        }

        .dashboard-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 17px;
            border-radius: 11px;
            background: linear-gradient(135deg, var(--brand), #7047e8);
            color: #fff;
            font-size: 13px;
            box-shadow: 0 7px 17px rgba(49,94,251,.20);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        .dashboard-button:hover, .find-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px rgba(49,94,251,.24);
        }

        .container {
            width: min(1320px, calc(100% - 64px));
            max-width: 1320px;
            margin: 42px auto 70px;
            padding: 0;
        }

        .page-heading {
            position: relative;
            margin-bottom: 28px;
            padding: 30px 34px;
            border-radius: 22px;
            overflow: hidden;
            color: #fff;
            background:
                radial-gradient(circle at 86% 10%, rgba(255,255,255,.20), transparent 22%),
                linear-gradient(118deg, #2148c8 0%, #4148dc 54%, #7444df 100%);
            box-shadow: 0 18px 40px rgba(47,68,176,.16);
        }

        .page-heading::after {
            content: "♡";
            position: absolute;
            right: 34px;
            bottom: -45px;
            color: rgba(255,255,255,.09);
            font-size: 180px;
            line-height: 1;
            pointer-events: none;
        }

        .page-heading h1 {
            position: relative;
            z-index: 1;
            margin: 0 0 9px;
            font-size: clamp(28px, 3vw, 36px);
            letter-spacing: -1px;
            color: #fff;
        }

        .page-heading p {
            position: relative;
            z-index: 1;
            margin: 0;
            max-width: 620px;
            color: rgba(255,255,255,.84);
            font-size: 14px;
            line-height: 1.65;
        }

        .property-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 24px;
        }

        .property-card {
            border: 1px solid var(--line);
            border-radius: 20px;
            box-shadow: 0 6px 22px rgba(24,39,75,.055);
            transition: transform .25s ease, box-shadow .25s ease, border-color .25s ease;
        }

        .property-card:hover {
            transform: translateY(-6px);
            border-color: #cbd8ff;
            box-shadow: 0 18px 36px rgba(35,62,130,.12);
        }

        .property-image, .no-image {
            height: 230px;
        }

        .no-image {
            background: linear-gradient(135deg, #eaf0ff, #f5edff);
            color: #5266a5;
            font-weight: 700;
        }

        .property-content { padding: 23px; }

        .property-content h2 {
            color: var(--ink);
            font-size: 20px;
            line-height: 1.35;
            letter-spacing: -.35px;
        }

        .location {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .type {
            background: #eef2ff;
            color: #3454cf;
            border-radius: 999px;
            padding: 7px 11px;
            font-size: 12px;
            font-weight: 700;
        }

        .rent {
            color: #17243b;
            font-size: 23px;
            letter-spacing: -.5px;
        }

        .details, .amenities {
            color: #627089;
            font-size: 13px;
            line-height: 1.85;
        }

        .details strong, .amenities strong { color: #344158; }

        .buttons { gap: 10px; }

        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 43px;
            padding: 11px 12px;
            border-radius: 10px;
            font-size: 12px;
            transition: transform .2s ease, background .2s ease;
        }

        .view-button {
            background: linear-gradient(135deg, var(--brand), #5a52e8);
            color: #fff;
        }

        .view-button:hover { background: var(--brand-dark); }

        .remove-button {
            background: #fff0f1;
            color: #d93652;
        }

        .remove-button:hover { background: #ffe0e4; }

        .empty {
            position: relative;
            overflow: hidden;
            padding: clamp(42px, 6vw, 76px) 28px;
            border: 1px solid var(--line);
            border-radius: 24px;
            background:
                radial-gradient(circle at 50% 0%, rgba(99,102,241,.07), transparent 40%),
                #fff;
            box-shadow: 0 12px 32px rgba(24,39,75,.06);
        }

        .empty-icon {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 84px;
            height: 84px;
            margin: 0 auto 22px;
            border-radius: 26px;
            background: linear-gradient(135deg, #fff0f4, #f2edff);
            font-size: 40px;
            box-shadow: 0 8px 22px rgba(112,71,232,.08);
        }

        .empty h2 {
            margin: 0 0 10px;
            color: var(--ink);
            font-size: 24px;
            letter-spacing: -.5px;
        }

        .empty p {
            max-width: 440px;
            margin: 0 auto;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .find-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            margin-top: 24px;
            padding: 13px 21px;
            border-radius: 11px;
            background: linear-gradient(135deg, var(--brand), #7047e8);
            color: white;
            font-size: 13px;
            font-weight: 700;
            box-shadow: 0 7px 17px rgba(49,94,251,.20);
            transition: transform .2s ease, box-shadow .2s ease;
        }

        @media (max-width: 1050px) {
            .property-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }

        @media (max-width: 700px) {
            .container { width: calc(100% - 32px); margin: 25px auto 45px; }
            .header { padding: 15px 18px; }
            .logo { font-size: 16px; }
            .page-heading { padding: 26px 23px; border-radius: 18px; }
            .page-heading::after { right: 8px; font-size: 130px; }
            .property-grid { grid-template-columns: 1fr; gap: 18px; }
            .property-image, .no-image { height: 220px; }
            .property-content { padding: 20px; }
            .empty { padding: 44px 20px; border-radius: 20px; }
            .empty h2 { font-size: 21px; }
        }

        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                scroll-behavior: auto !important;
                transition: none !important;
            }
        }

    </style>

</head>

<body>

    <!-- HEADER -->

    <header class="header">

        <div class="logo">
            ❤️ My Favorites
        </div>

        <a
            href="index.php"
            class="dashboard-button"
        >
            Home
        </a>

    </header>

    <!-- MAIN -->

    <main class="container">

        <div class="page-heading">

            <h1>My Favorite Properties</h1>

            <p>
                View the accommodation properties
                you have saved.
            </p>

        </div>

        <?php if (empty($favorites)): ?>

            <!-- NO FAVORITES -->

            <div class="empty">

                <div class="empty-icon">
                    ❤️
                </div>

                <h2>No Favorite Properties Yet</h2>

                <p>
                    You haven't saved any properties yet.
                </p>

                <a
                    href="find_accommodation.php"
                    class="find-button"
                >
                    Find Accommodation
                </a>

            </div>

        <?php else: ?>

            <!-- FAVORITE PROPERTIES -->

            <div class="property-grid">

                <?php foreach ($favorites as $property): ?>

                    <div class="property-card">

                        <!-- IMAGE -->

                        <?php if (!empty($property["first_image_id"])): ?>

                            <img
                                src="image.php?id=<?php echo (int) $property["first_image_id"]; ?>"
                                alt="<?php echo e($property["title"]); ?>"
                                class="property-image"
                            >

                        <?php else: ?>

                            <div class="no-image">
                                No Image Available
                            </div>

                        <?php endif; ?>

                        <!-- CONTENT -->

                        <div class="property-content">

                            <h2>
                                <?php echo e($property["title"]); ?>
                            </h2>

                            <div class="location">
                                📍
                                <?php echo e($property["location"]); ?>
                            </div>

                            <div class="type">
                                <?php
                                echo e(
                                    getListingType(
                                        $property["listing_type"]
                                    )
                                );
                                ?>
                            </div>

                            <div class="rent">
                                ₹<?php
                                echo number_format(
                                    (float) $property["rent"],
                                    2
                                );
                                ?>
                                / month
                            </div>

                            <!-- DETAILS -->

                            <div class="details">

                                <?php if (!empty($property["room_type"])): ?>

                                    <strong>Room Type:</strong>
                                    <?php echo e($property["room_type"]); ?>
                                    <br>

                                <?php endif; ?>

                                <?php if (!empty($property["accommodation_type"])): ?>

                                    <strong>Accommodation:</strong>
                                    <?php
                                    echo e(
                                        $property["accommodation_type"]
                                    );
                                    ?>
                                    <br>

                                <?php endif; ?>

                                <?php if ($property["listing_type"] === "pg"): ?>

                                    <strong>Available Beds:</strong>
                                    <?php
                                    echo $property["available_beds"] !== null
                                        ? (int) $property["available_beds"]
                                        : "N/A";
                                    ?>
                                    <br>

                                <?php endif; ?>

                                <?php if (!empty($property["total_capacity"])): ?>

                                    <strong>Capacity:</strong>
                                    <?php
                                    echo (int) $property["total_capacity"];
                                    ?>
                                    <br>

                                <?php endif; ?>

                                <?php if (!empty($property["food_available"])): ?>

                                    <strong>Food:</strong>
                                    <?php
                                    echo e($property["food_available"]);
                                    ?>

                                <?php endif; ?>

                            </div>

                            <!-- AMENITIES -->

                            <?php if (!empty($property["amenities"])): ?>

                                <div class="amenities">

                                    <strong>Amenities:</strong>

                                    <?php
                                    echo e($property["amenities"]);
                                    ?>

                                </div>

                            <?php endif; ?>

                            <!-- BUTTONS -->

                            <div class="buttons">

                                <a
                                    href="view_property.php?id=<?php echo (int) $property["id"]; ?>"
                                    class="button view-button"
                                >
                                    View Property
                                </a>

                                <!-- Secure POST form to remove favorite -->

                                <form
                                    method="POST"
                                    action="favorite.php"
                                    onsubmit="return confirm('Are you sure you want to remove this property from favorites?');"
                                    style="flex: 1; margin: 0;"
                                >

                                    <?php echo csrf_input(); ?>

                                    <input
                                        type="hidden"
                                        name="listing_id"
                                        value="<?php echo (int) $property["id"]; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="remove"
                                    >

                                    <button
                                        type="submit"
                                        class="button remove-button"
                                        style="width: 100%; border: none; cursor: pointer;"
                                    >
                                        ❤️ Remove
                                    </button>

                                </form>

                            </div>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </main>

</body>

</html>
