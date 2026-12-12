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

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {

    header("Location: login.php");
    exit;

}


/* =========================================================
   SEARCH FILTERS
========================================================= */

$location = trim($_GET["location"] ?? "");

$max_budget = trim($_GET["max_budget"] ?? "");

$listing_type = trim($_GET["listing_type"] ?? "");

$room_type = trim($_GET["room_type"] ?? "");


/* =========================================================
   QUERY
========================================================= */

$sql = "

    SELECT

        l.*,

        (

            SELECT li.id

            FROM listing_images li

            WHERE li.listing_id = l.id

            ORDER BY li.id ASC

            LIMIT 1

        ) AS first_image_id

    FROM listings l

    WHERE l.status = 'available'

";


$params = [];


/* =========================================================
   LOCATION FILTER
========================================================= */

if ($location !== "") {

    $sql .= "

        AND l.location LIKE ?

    ";

    $params[] = "%" . $location . "%";

}


/* =========================================================
   BUDGET FILTER
========================================================= */

if (
    $max_budget !== "" &&
    is_numeric($max_budget)
) {

    $sql .= "

        AND l.rent <= ?

    ";

    $params[] = (float)$max_budget;

}


/* =========================================================
   LISTING TYPE FILTER
========================================================= */

$allowed_listing_types = [

    "entire_flat",
    "roommate_required",
    "pg"

];


if (
    $listing_type !== "" &&
    in_array(
        $listing_type,
        $allowed_listing_types,
        true
    )
) {

    $sql .= "

        AND l.listing_type = ?

    ";

    $params[] = $listing_type;

}


/* =========================================================
   ROOM TYPE FILTER
========================================================= */

if ($room_type !== "") {

    $sql .= "

        AND l.room_type = ?

    ";

    $params[] = $room_type;

}


/* =========================================================
   ORDER
========================================================= */

$sql .= "

    ORDER BY l.created_at DESC

";


$stmt = $pdo->prepare($sql);

$stmt->execute($params);

$properties = $stmt->fetchAll();


/* =========================================================
   LISTING TYPE LABELS
========================================================= */

$listing_type_labels = [

    "entire_flat" => "Entire Flat",

    "roommate_required" => "Roommate Required",

    "pg" => "PG"

];


/* =========================================================
   ROOM TYPE LABEL
========================================================= */

function getRoomTypeLabel($roomType)
{

    $labels = [

        "1_person" =>
            "Single Person per Room",

        "2_persons" =>
            "2 Persons per Room",

        "3_persons" =>
            "3 Persons per Room",

        "4_persons" =>
            "4 Persons per Room",

        "single" =>
            "Single Room",

        "double" =>
            "Double Sharing",

        "triple" =>
            "Triple Sharing",

        "shared" =>
            "Shared Room",

        "1 BHK" =>
            "1 BHK",

        "2 BHK" =>
            "2 BHK",

        "3 BHK" =>
            "3 BHK",

        "4 BHK" =>
            "4 BHK",

        "Other" =>
            "Other"

    ];

    return $labels[$roomType] ?? $roomType;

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
    Find Accommodation | Smart Roommate Finder
</title>


<link rel="preconnect" href="https://fonts.googleapis.com">

<link
    rel="preconnect"
    href="https://fonts.gstatic.com"
    crossorigin
>

<link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>


<style>

/* =========================================================
   RESET
========================================================= */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {

    font-family:
        "Inter",
        Arial,
        sans-serif;

    background: #f6f8fc;

    color: #182235;

    min-height: 100vh;

}

a {
    text-decoration: none;
    color: inherit;
}


/* =========================================================
   NAVBAR
========================================================= */

.navbar {

    height: 76px;

    background:
        rgba(255,255,255,0.97);

    border-bottom:
        1px solid #e8ecf3;

    position: sticky;

    top: 0;

    z-index: 1000;

    backdrop-filter: blur(12px);

}


.navbar-inner {

    width:
        min(
            1180px,
            calc(100% - 40px)
        );

    height: 100%;

    margin: auto;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 20px;

}


/* =========================================================
   LOGO
========================================================= */

.logo {

    display: flex;

    align-items: center;

    gap: 10px;

    font-size: 19px;

    font-weight: 800;

    color: #18243b;

    white-space: nowrap;

}


.logo-icon {

    width: 42px;

    height: 42px;

    border-radius: 13px;

    display: flex;

    align-items: center;

    justify-content: center;

    background:
        linear-gradient(
            135deg,
            #315efb,
            #7047e8
        );

    color: white;

    font-size: 20px;

    box-shadow:
        0 8px 20px
        rgba(49,94,251,0.25);

}


.logo span {
    color: #315efb;
}


/* =========================================================
   NAV LINKS
========================================================= */

.nav-links {

    display: flex;

    align-items: center;

    gap: 4px;

}


.nav-links a {

    padding: 9px 12px;

    border-radius: 9px;

    color: #687386;

    font-size: 12px;

    font-weight: 600;

    transition: 0.2s ease;

}


.nav-links a:hover,
.nav-links a.active {

    color: #315efb;

    background: #eef3ff;

}


/* =========================================================
   NAV RIGHT
========================================================= */

.nav-right {

    display: flex;

    align-items: center;

    gap: 10px;

}


.profile-button {

    padding: 9px 13px;

    border-radius: 9px;

    background: #f1f4fb;

    color: #44516a;

    font-size: 11px;

    font-weight: 700;

}


.logout-button {

    padding: 9px 13px;

    border-radius: 9px;

    border:
        1px solid #e1e5ec;

    color: #596579;

    font-size: 11px;

    font-weight: 700;

    transition: 0.2s ease;

}


.logout-button:hover {

    background: #fff4f4;

    border-color: #ffcaca;

    color: #dc3545;

}


/* =========================================================
   MAIN
========================================================= */

.container {

    width:
        min(
            1180px,
            calc(100% - 40px)
        );

    margin: auto;

    padding: 35px 0 65px;

}


/* =========================================================
   PAGE HERO
========================================================= */

.page-hero {

    position: relative;

    overflow: hidden;

    min-height: 220px;

    padding: 35px 40px;

    border-radius: 23px;

    margin-bottom: 24px;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 30px;

    background:

        radial-gradient(
            circle at 85% 15%,
            rgba(255,255,255,0.20),
            transparent 28%
        ),

        linear-gradient(
            120deg,
            #254fd8,
            #6745df
        );

    box-shadow:
        0 18px 45px
        rgba(52,76,180,0.18);

}


.page-hero::before {

    content: "";

    position: absolute;

    width: 250px;

    height: 250px;

    border-radius: 50%;

    right: -90px;

    top: -115px;

    background:
        rgba(255,255,255,0.07);

}


.page-hero-content {

    position: relative;

    z-index: 2;

    max-width: 680px;

}


.hero-label {

    display: inline-flex;

    align-items: center;

    gap: 7px;

    padding: 7px 12px;

    border-radius: 30px;

    color:
        rgba(255,255,255,0.94);

    background:
        rgba(255,255,255,0.12);

    border:
        1px solid
        rgba(255,255,255,0.18);

    font-size: 10px;

    font-weight: 700;

    margin-bottom: 15px;

}


.page-hero h1 {

    color: white;

    font-size: 30px;

    font-weight: 800;

    line-height: 1.2;

    margin-bottom: 11px;

}


.page-hero p {

    color:
        rgba(255,255,255,0.82);

    font-size: 12px;

    line-height: 1.7;

    max-width: 600px;

}


.hero-house {

    position: relative;

    z-index: 2;

    width: 130px;

    height: 130px;

    border-radius: 35px;

    display: flex;

    align-items: center;

    justify-content: center;

    background:
        rgba(255,255,255,0.10);

    border:
        1px solid
        rgba(255,255,255,0.15);

    font-size: 65px;

}


/* =========================================================
   FILTER CARD
========================================================= */

.filter-card {

    background: white;

    border:
        1px solid #e6eaf1;

    border-radius: 18px;

    padding: 22px;

    margin-bottom: 27px;

    box-shadow:
        0 8px 25px
        rgba(30,45,80,0.06);

}


.filter-header {

    display: flex;

    align-items: center;

    justify-content: space-between;

    margin-bottom: 18px;

}


.filter-title {

    font-size: 15px;

    font-weight: 800;

    color: #202b3e;

}


.filter-subtitle {

    margin-top: 4px;

    color: #929baa;

    font-size: 10px;

}


.filter-icon {

    width: 39px;

    height: 39px;

    border-radius: 11px;

    background: #eef3ff;

    color: #315efb;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 18px;

}


.filter-grid {

    display: grid;

    grid-template-columns:
        1.2fr
        1fr
        1fr
        1fr;

    gap: 13px;

}


.filter-group label {

    display: block;

    margin-bottom: 7px;

    color: #536077;

    font-size: 10px;

    font-weight: 700;

}


.filter-group input,
.filter-group select {

    width: 100%;

    height: 43px;

    padding: 0 12px;

    border:
        1px solid #dfe4ec;

    border-radius: 9px;

    background: #fbfcfe;

    color: #283449;

    font-family: inherit;

    font-size: 11px;

    outline: none;

    transition: 0.2s ease;

}


.filter-group input:focus,
.filter-group select:focus {

    background: white;

    border-color: #6c86e9;

    box-shadow:
        0 0 0 3px
        rgba(49,94,251,0.08);

}


.filter-actions {

    display: flex;

    align-items: center;

    gap: 10px;

    margin-top: 15px;

}


.search-button {

    min-width: 180px;

    height: 42px;

    border: none;

    border-radius: 9px;

    background:
        linear-gradient(
            135deg,
            #315efb,
            #5548e8
        );

    color: white;

    font-family: inherit;

    font-size: 11px;

    font-weight: 800;

    cursor: pointer;

    box-shadow:
        0 8px 18px
        rgba(49,94,251,0.18);

    transition: 0.2s ease;

}


.search-button:hover {

    transform: translateY(-1px);

    box-shadow:
        0 11px 22px
        rgba(49,94,251,0.24);

}


.clear-button {

    height: 42px;

    padding: 0 17px;

    display: flex;

    align-items: center;

    justify-content: center;

    border:
        1px solid #e0e4eb;

    border-radius: 9px;

    color: #667085;

    background: white;

    font-size: 11px;

    font-weight: 700;

    transition: 0.2s ease;

}


.clear-button:hover {

    background: #f7f8fb;

    color: #315efb;

}


/* =========================================================
   RESULTS HEADER
========================================================= */

.results-header {

    display: flex;

    align-items: flex-end;

    justify-content: space-between;

    gap: 20px;

    margin-bottom: 15px;

}


.results-title {

    color: #202b3e;

    font-size: 18px;

    font-weight: 800;

}


.result-count {

    color: #8b95a7;

    font-size: 10px;

    margin-top: 5px;

}


.result-count strong {

    color: #315efb;

}


.sort-label {

    color: #929baa;

    font-size: 10px;

}


/* =========================================================
   PROPERTY GRID
========================================================= */

.property-grid {

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 18px;

}


/* =========================================================
   PROPERTY CARD
========================================================= */

.property-card {

    background: white;

    border:
        1px solid #e7ebf2;

    border-radius: 17px;

    overflow: hidden;

    box-shadow:
        0 7px 24px
        rgba(30,45,80,0.06);

    transition:
        transform 0.25s ease,
        box-shadow 0.25s ease,
        border-color 0.25s ease;

}


.property-card:hover {

    transform: translateY(-5px);

    border-color: #d8e0f2;

    box-shadow:
        0 16px 35px
        rgba(30,45,80,0.11);

}


/* =========================================================
   PROPERTY IMAGE
========================================================= */

.property-image {

    height: 215px;

    background:
        linear-gradient(
            135deg,
            #e9edf5,
            #f6f8fb
        );

    position: relative;

    overflow: hidden;

}


.property-image img {

    width: 100%;

    height: 100%;

    object-fit: cover;

    display: block;

    transition:
        transform 0.4s ease;

}


.property-card:hover
.property-image img {

    transform: scale(1.04);

}


.no-image {

    width: 100%;

    height: 100%;

    display: flex;

    flex-direction: column;

    align-items: center;

    justify-content: center;

    color: #9aa3b2;

}


.no-image-icon {

    font-size: 42px;

    margin-bottom: 7px;

}


.no-image-text {

    font-size: 10px;

    font-weight: 600;

}


/* =========================================================
   BADGES
========================================================= */

.type-badge {

    position: absolute;

    top: 12px;

    left: 12px;

    padding: 7px 10px;

    border-radius: 20px;

    background:
        rgba(255,255,255,0.95);

    color: #3154d7;

    font-size: 9px;

    font-weight: 800;

    box-shadow:
        0 4px 12px
        rgba(0,0,0,0.12);

}


.available-badge {

    position: absolute;

    top: 12px;

    right: 12px;

    padding: 6px 9px;

    border-radius: 20px;

    background:
        rgba(22,163,106,0.94);

    color: white;

    font-size: 8px;

    font-weight: 800;

}


/* =========================================================
   PROPERTY CONTENT
========================================================= */

.property-content {

    padding: 19px;

}


.property-content h2 {

    color: #202b3e;

    font-size: 15px;

    font-weight: 800;

    line-height: 1.35;

    margin-bottom: 7px;

}


.location {

    display: flex;

    align-items: center;

    gap: 4px;

    color: #8b95a7;

    font-size: 10px;

    margin-bottom: 12px;

}


.rent-row {

    display: flex;

    align-items: baseline;

    justify-content: space-between;

    gap: 10px;

    margin-bottom: 14px;

}


.rent {

    color: #315efb;

    font-size: 21px;

    font-weight: 800;

}


.rent span {

    color: #8b95a7;

    font-size: 9px;

    font-weight: 500;

}


.property-status {

    color: #16a36a;

    font-size: 9px;

    font-weight: 700;

}


/* =========================================================
   DETAILS
========================================================= */

.details {

    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 7px;

    margin-bottom: 14px;

}


.detail {

    min-height: 53px;

    padding: 9px;

    border-radius: 9px;

    background: #f8f9fc;

    border:
        1px solid #eef0f4;

}


.detail-label {

    color: #929baa;

    font-size: 8px;

    font-weight: 600;

    margin-bottom: 4px;

}


.detail-value {

    color: #344054;

    font-size: 9.5px;

    font-weight: 700;

    line-height: 1.3;

}


/* =========================================================
   AMENITIES
========================================================= */

.amenities {

    display: flex;

    flex-wrap: wrap;

    gap: 5px;

    margin-bottom: 15px;

}


.amenity {

    padding: 5px 8px;

    border-radius: 20px;

    background: #eef3ff;

    color: #3154d7;

    font-size: 8px;

    font-weight: 700;

}


/* =========================================================
   VIEW BUTTON
========================================================= */

.view-button {

    display: flex;

    align-items: center;

    justify-content: center;

    gap: 7px;

    width: 100%;

    height: 40px;

    border-radius: 9px;

    background:
        linear-gradient(
            135deg,
            #315efb,
            #5548e8
        );

    color: white;

    font-size: 10px;

    font-weight: 800;

    transition: 0.2s ease;

}


.view-button:hover {

    transform: translateY(-1px);

    box-shadow:
        0 8px 18px
        rgba(49,94,251,0.20);

}


/* =========================================================
   EMPTY STATE
========================================================= */

.empty-state {

    background: white;

    border:
        1px solid #e7ebf2;

    border-radius: 18px;

    padding: 70px 25px;

    text-align: center;

    box-shadow:
        0 8px 25px
        rgba(30,45,80,0.05);

}


.empty-state-icon {

    width: 70px;

    height: 70px;

    margin:
        0 auto 16px;

    border-radius: 22px;

    display: flex;

    align-items: center;

    justify-content: center;

    background: #eef3ff;

    font-size: 34px;

}


.empty-state h2 {

    color: #263247;

    font-size: 19px;

    margin-bottom: 8px;

}


.empty-state p {

    color: #8b95a7;

    font-size: 11px;

    line-height: 1.6;

}


/* =========================================================
   FOOTER
========================================================= */

.footer {

    margin-top: 45px;

    padding-top: 24px;

    border-top:
        1px solid #e5e9f0;

    display: flex;

    align-items: center;

    justify-content: space-between;

    gap: 20px;

}


.footer-logo {

    color: #253047;

    font-size: 12px;

    font-weight: 800;

}


.footer-text {

    color: #929baa;

    font-size: 10px;

}


/* =========================================================
   RESPONSIVE 1050
========================================================= */

@media (max-width: 1050px) {

    .nav-links {
        display: none;
    }

    .property-grid {

        grid-template-columns:
            repeat(2, 1fr);

    }

    .filter-grid {

        grid-template-columns:
            repeat(2, 1fr);

    }

}


/* =========================================================
   RESPONSIVE 750
========================================================= */

@media (max-width: 750px) {

    .page-hero {

        padding: 30px;

        min-height: auto;

    }

    .hero-house {

        display: none;

    }

    .property-grid {

        grid-template-columns: 1fr;

    }

}


/* =========================================================
   RESPONSIVE 600
========================================================= */

@media (max-width: 600px) {

    .navbar {

        height: auto;

        padding: 13px 0;

    }

    .navbar-inner {

        width:
            calc(100% - 24px);

    }

    .logo {

        font-size: 15px;

    }

    .logo-icon {

        width: 37px;

        height: 37px;

        font-size: 17px;

    }

    .profile-button {

        display: none;

    }

    .container {

        width:
            calc(100% - 24px);

        padding-top: 20px;

    }

    .page-hero {

        padding: 25px 22px;

        border-radius: 20px;

    }

    .page-hero h1 {

        font-size: 25px;

    }

    .page-hero p {

        font-size: 11px;

    }

    .filter-grid {

        grid-template-columns: 1fr;

    }

    .filter-card {

        padding: 18px;

    }

    .filter-actions {

        flex-direction: column;

    }

    .search-button,
    .clear-button {

        width: 100%;

    }

    .results-header {

        align-items: flex-start;

        flex-direction: column;

    }

    .footer {

        flex-direction: column;

        text-align: center;

    }

}


/* =========================================================
   RESPONSIVE 400
========================================================= */

@media (max-width: 400px) {

    .logout-button {

        padding: 8px 9px;

        font-size: 9px;

    }

    .property-content {

        padding: 16px;

    }

}

</style>

</head>


<body>


<!-- =========================================================
     NAVBAR
========================================================= -->

<div class="navbar">

    <div class="navbar-inner">


        <a
            href="student_dashboard.php"
            class="logo"
        >

            <div class="logo-icon">
                🏠
            </div>

            Smart <span>Roommate</span>

        </a>


        <div class="nav-links">
             <a href="index.php">
               Home
             </a>

            

            <a
                href="find_accommodation.php"
                class="active"
            >
                Accommodation
            </a>

            <a href="find_roommate.php">
                Roommates
            </a>

            <a href="my_favorites.php">
                Favorites
            </a>

        </div>


        <div class="nav-right">

            <a
                href="profile.php"
                class="profile-button"
            >
                👤 Profile
            </a>

            <a
                href="logout.php"
                class="logout-button"
            >
                Logout
            </a>

        </div>

    </div>

</div>



<!-- =========================================================
     MAIN
========================================================= -->

<div class="container">


    <!-- =====================================================
         PAGE HERO
    ===================================================== -->

    <section class="page-hero">


        <div class="page-hero-content">

            <div class="hero-label">

                🔎 Accommodation Search

            </div>


            <h1>

                Find Your Perfect
                <br>
                Place to Stay

            </h1>


            <p>

                Discover verified accommodation
                options, comfortable PGs, flats and
                roommate opportunities that match
                your requirements.

            </p>

        </div>


        <div class="hero-house">

            🏠

        </div>


    </section>



    <!-- =====================================================
         FILTER CARD
    ===================================================== -->

    <section class="filter-card">


        <div class="filter-header">

            <div>

                <div class="filter-title">
                    Search & Filter
                </div>

                <div class="filter-subtitle">

                    Narrow down properties according
                    to your preferences

                </div>

            </div>


            <div class="filter-icon">

                ⚙️

            </div>

        </div>


        <form method="GET">


            <div class="filter-grid">


                <!-- LOCATION -->

                <div class="filter-group">

                    <label>
                        📍 Location
                    </label>

                    <input
                        type="text"
                        name="location"
                        placeholder="Example: Wakad"
                        value="<?= htmlspecialchars($location) ?>"
                    >

                </div>


                <!-- BUDGET -->

                <div class="filter-group">

                    <label>
                        ₹ Maximum Monthly Rent
                    </label>

                    <input
                        type="number"
                        name="max_budget"
                        min="0"
                        placeholder="Example: 10000"
                        value="<?= htmlspecialchars($max_budget) ?>"
                    >

                </div>


                <!-- PROPERTY TYPE -->

                <div class="filter-group">

                    <label>
                        🏠 Property Type
                    </label>

                    <select
                        name="listing_type"
                        id="listing_type"
                    >

                        <option value="">
                            All Types
                        </option>

                        <option
                            value="pg"
                            <?= $listing_type === "pg"
                                ? "selected"
                                : "" ?>
                        >
                            PG
                        </option>

                        <option
                            value="entire_flat"
                            <?= $listing_type === "entire_flat"
                                ? "selected"
                                : "" ?>
                        >
                            Entire Flat
                        </option>

                        <option
                            value="roommate_required"
                            <?= $listing_type === "roommate_required"
                                ? "selected"
                                : "" ?>
                        >
                            Roommate Required
                        </option>

                    </select>

                </div>


                <!-- ROOM TYPE -->

                <div class="filter-group">

                    <label id="room_type_label">

                        Room / Flat Type

                    </label>

                    <select
                        name="room_type"
                        id="room_type"
                    >

                        <option value="">
                            All Types
                        </option>

                    </select>

                </div>


            </div>


            <div class="filter-actions">


                <button
                    type="submit"
                    class="search-button"
                >

                    🔍
                    Search Properties

                </button>


                <a
                    href="find_accommodation.php"
                    class="clear-button"
                >

                    ↻
                    Clear Filters

                </a>


            </div>


        </form>

    </section>



    <!-- =====================================================
         RESULTS
    ===================================================== -->

    <div class="results-header">

        <div>

            <div class="results-title">
                Available Properties
            </div>

            <div class="result-count">

                <strong>
                    <?= count($properties) ?>
                </strong>

                property/properties found

            </div>

        </div>


        <div class="sort-label">

            Latest listings shown first

        </div>

    </div>



    <!-- =====================================================
         EMPTY STATE
    ===================================================== -->

    <?php if (empty($properties)): ?>


        <div class="empty-state">


            <div class="empty-state-icon">

                🏠

            </div>


            <h2>

                No Properties Found

            </h2>


            <p>

                Try changing your location,
                budget or property type to find
                more accommodation options.

            </p>


        </div>


    <?php else: ?>


        <!-- =================================================
             PROPERTY GRID
        ================================================= -->

        <div class="property-grid">


            <?php foreach ($properties as $property): ?>


                <?php

                $type =
                    $listing_type_labels[
                        $property["listing_type"]
                    ]
                    ?? $property["listing_type"];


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


                <!-- =================================================
                     PROPERTY CARD
                ================================================= -->

                <div class="property-card">


                    <!-- IMAGE -->

                    <div class="property-image">


                        <?php if (!empty($property["first_image_id"])): ?>


                            <img
                                src="image.php?id=<?= (int)$property["first_image_id"] ?>"
                                alt="<?= htmlspecialchars($property["title"]) ?>"
                                loading="lazy"
                            >


                        <?php else: ?>


                            <div class="no-image">

                                <div class="no-image-icon">
                                    🏠
                                </div>

                                <div class="no-image-text">
                                    No photo available
                                </div>

                            </div>


                        <?php endif; ?>


                        <div class="type-badge">

                            <?= htmlspecialchars($type) ?>

                        </div>


                        <div class="available-badge">

                            ● Available

                        </div>


                    </div>



                    <!-- CONTENT -->

                    <div class="property-content">


                        <h2>

                            <?= htmlspecialchars(
                                $property["title"]
                            ) ?>

                        </h2>


                        <div class="location">

                            📍

                            <?= htmlspecialchars(
                                $property["location"]
                            ) ?>

                        </div>



                        <!-- RENT -->

                        <div class="rent-row">

                            <div class="rent">

                                ₹<?= number_format(
                                    (float)$property["rent"],
                                    0
                                ) ?>

                                <span>
                                    / month
                                </span>

                            </div>


                            <div class="property-status">

                                ● Available

                            </div>

                        </div>



                        <!-- =================================================
                             PG DETAILS
                        ================================================= -->

                        <div class="details">


                        <?php if (
                            $property["listing_type"]
                            === "pg"
                        ): ?>


                            <div class="detail">

                                <div class="detail-label">

                                    PG Room Type

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        getRoomTypeLabel(
                                            $property["room_type"]
                                        )
                                        ?: "N/A"

                                    ) ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Available Beds

                                </div>

                                <div class="detail-value">

                                    <?= $property["available_beds"] !== null

                                        ? (int)
                                          $property["available_beds"]

                                        : "N/A"

                                    ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Food

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        $property["food_available"]
                                        ?: "N/A"

                                    ) ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Gender

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        $property["gender_preference"]
                                        ?: "Any"

                                    ) ?>

                                </div>

                            </div>



                        <?php elseif (
                            $property["listing_type"]
                            === "entire_flat"
                        ): ?>


                        <!-- =================================================
                             ENTIRE FLAT DETAILS
                        ================================================= -->


                            <div class="detail">

                                <div class="detail-label">

                                    Flat Type

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        getRoomTypeLabel(
                                            $property["room_type"]
                                        )
                                        ?: "N/A"

                                    ) ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Capacity

                                </div>

                                <div class="detail-value">

                                    <?= $property["total_capacity"] !== null

                                        ? (int)
                                          $property["total_capacity"]

                                        : "N/A"

                                    ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Available Beds

                                </div>

                                <div class="detail-value">

                                    <?= $property["available_beds"] !== null

                                        ? (int)
                                          $property["available_beds"]

                                        : "N/A"

                                    ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Gender

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        $property["gender_preference"]
                                        ?: "Any"

                                    ) ?>

                                </div>

                            </div>



                        <?php else: ?>


                        <!-- =================================================
                             ROOMMATE REQUIRED DETAILS
                        ================================================= -->


                            <div class="detail">

                                <div class="detail-label">

                                    Room / Flat Type

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        getRoomTypeLabel(
                                            $property["room_type"]
                                        )
                                        ?: "N/A"

                                    ) ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Capacity

                                </div>

                                <div class="detail-value">

                                    <?= $property["total_capacity"] !== null

                                        ? (int)
                                          $property["total_capacity"]

                                        : "N/A"

                                    ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    People Needed

                                </div>

                                <div class="detail-value">

                                    <?= (int)
                                        $property["people_needed"] ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Available Beds

                                </div>

                                <div class="detail-value">

                                    <?= $property["available_beds"] !== null

                                        ? (int)
                                          $property["available_beds"]

                                        : "N/A"

                                    ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Food

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        $property["food_available"]
                                        ?: "N/A"

                                    ) ?>

                                </div>

                            </div>


                            <div class="detail">

                                <div class="detail-label">

                                    Gender

                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(

                                        $property["gender_preference"]
                                        ?: "Any"

                                    ) ?>

                                </div>

                            </div>


                        <?php endif; ?>


                        </div>



                        <!-- =================================================
                             AMENITIES
                        ================================================= -->

                        <?php if (!empty($amenity_list)): ?>


                            <div class="amenities">


                                <?php

                                $display_amenities =
                                    array_slice(
                                        $amenity_list,
                                        0,
                                        4
                                    );

                                ?>


                                <?php foreach (
                                    $display_amenities
                                    as $amenity
                                ): ?>


                                    <span class="amenity">

                                        <?= htmlspecialchars(
                                            $amenity
                                        ) ?>

                                    </span>


                                <?php endforeach; ?>


                                <?php if (
                                    count($amenity_list) > 4
                                ): ?>


                                    <span class="amenity">

                                        +<?= count(
                                            $amenity_list
                                        ) ?>

                                    </span>


                                <?php endif; ?>


                            </div>


                        <?php endif; ?>


<!-- =================================================
     VIEW PROPERTY
================================================= -->

<a
    href="view_property.php?id=<?= (int)$property["id"] ?>"
    class="view-button"
>
    View Property
    <span>→</span>
</a>

<!-- =================================================
     ADD TO FAVORITES
================================================= -->

<form
    method="POST"
    action="favorite.php"
    style="margin-top: 10px;"
    onsubmit="return confirm('Are you sure you want to add this property to your favorites?');"
>
    <?php echo csrf_input(); ?>

<input
    type="hidden"
    name="listing_id"
    value="<?= (int)$property["id"] ?>"
>

<input
    type="hidden"
    name="action"
    value="add"
>

<button
    type="submit"
    style="width: 100%; padding: 10px; border: none; border-radius: 8px; cursor: pointer;"
>
    ❤️ Add to Favorites
</button>
</form>

</div> <!-- Close property-content -->
</div> <!-- Close property-card -->

<?php endforeach; ?>
</div> <!-- Close property-grid -->

<?php endif; ?>

    <!-- =====================================================
         FOOTER
    ===================================================== -->

    <footer class="footer">

        <div class="footer-logo">

            🏠 Smart Roommate Finder

        </div>

        <div class="footer-text">

            Find your place. Find your people.

        </div>

        <div class="footer-text">

            Accommodation Search

        </div>

    </footer>


</div>



<!-- =========================================================
     ROOM TYPE JAVASCRIPT
========================================================= -->

<script>

const listingType =
    document.getElementById("listing_type");

const roomType =
    document.getElementById("room_type");

const roomTypeLabel =
    document.getElementById("room_type_label");


const currentRoomType =
    <?= json_encode($room_type) ?>;


/* =========================================================
   UPDATE ROOM TYPE OPTIONS
========================================================= */

function updateRoomTypeOptions()
{

    const type =
        listingType.value;


    roomType.innerHTML = "";


    const allOption =
        document.createElement("option");

    allOption.value = "";

    allOption.textContent =
        "All Types";

    roomType.appendChild(
        allOption
    );


    let options = [];


    /* =====================================================
       PG
    ===================================================== */

    if (type === "pg") {

        roomTypeLabel.textContent =
            "PG Room Size / Type";


        options = [

            [
                "1_person",
                "Single Person per Room"
            ],

            [
                "2_persons",
                "2 Persons per Room"
            ],

            [
                "3_persons",
                "3 Persons per Room"
            ],

            [
                "4_persons",
                "4 Persons per Room"
            ]

        ];

    }


    /* =====================================================
       ENTIRE FLAT
    ===================================================== */

    else if (
        type === "entire_flat"
    ) {

        roomTypeLabel.textContent =
            "Room / Flat Type";


        options = [

            [
                "1 BHK",
                "1 BHK"
            ],

            [
                "2 BHK",
                "2 BHK"
            ],

            [
                "3 BHK",
                "3 BHK"
            ],

            [
                "4 BHK",
                "4 BHK"
            ],

            [
                "Other",
                "Other"
            ]

        ];

    }


    /* =====================================================
       ROOMMATE REQUIRED
    ===================================================== */

    else if (
        type === "roommate_required"
    ) {

        roomTypeLabel.textContent =
            "Room / Flat Type";


        options = [

            [
                "single",
                "Single Room"
            ],

            [
                "double",
                "Double Sharing"
            ],

            [
                "triple",
                "Triple Sharing"
            ],

            [
                "shared",
                "Shared Room"
            ],

            [
                "1 BHK",
                "1 BHK"
            ],

            [
                "2 BHK",
                "2 BHK"
            ],

            [
                "3 BHK",
                "3 BHK"
            ],

            [
                "4 BHK",
                "4 BHK"
            ],

            [
                "Other",
                "Other"
            ]

        ];

    }


    /* =====================================================
       ALL TYPES
    ===================================================== */

    else {

        roomTypeLabel.textContent =
            "Room / Flat Type";


        options = [

            [
                "1_person",
                "Single Person per Room"
            ],

            [
                "2_persons",
                "2 Persons per Room"
            ],

            [
                "3_persons",
                "3 Persons per Room"
            ],

            [
                "4_persons",
                "4 Persons per Room"
            ],

            [
                "single",
                "Single Room"
            ],

            [
                "double",
                "Double Sharing"
            ],

            [
                "triple",
                "Triple Sharing"
            ],

            [
                "shared",
                "Shared Room"
            ],

            [
                "1 BHK",
                "1 BHK"
            ],

            [
                "2 BHK",
                "2 BHK"
            ],

            [
                "3 BHK",
                "3 BHK"
            ],

            [
                "4 BHK",
                "4 BHK"
            ],

            [
                "Other",
                "Other"
            ]

        ];

    }


    /* =====================================================
       ADD OPTIONS
    ===================================================== */

    options.forEach(function(option) {


        const element =
            document.createElement("option");


        element.value =
            option[0];


        element.textContent =
            option[1];


        if (
            option[0] ===
            currentRoomType
        ) {

            element.selected =
                true;

        }


        roomType.appendChild(
            element
        );

    });

}


/* =========================================================
   LISTING TYPE CHANGE
========================================================= */

listingType.addEventListener(
    "change",
    function() {

        updateRoomTypeOptions();

    }
);


/* =========================================================
   INITIAL LOAD
========================================================= */

updateRoomTypeOptions();

</script>


</body>

</html>