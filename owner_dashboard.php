<?php

session_start();

require_once "config/database.php";


/* =========================================================
   CHECK LOGIN
========================================================= */

if (!isset($_SESSION["user_id"])) {

    header("Location: login.php");
    exit;

}


/* =========================================================
   CHECK OWNER ROLE
========================================================= */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "owner"
) {

    header("Location: login.php");
    exit;

}


$user_id = (int) $_SESSION["user_id"];

$user_name = $_SESSION["user_name"] ?? "Owner";


/* =========================================================
   COUNT OWNER LISTINGS
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM listings
    WHERE user_id = ?
");

$stmt->execute([$user_id]);

$listing_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT AVAILABLE LISTINGS
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM listings
    WHERE user_id = ?
    AND status = 'available'
");

$stmt->execute([$user_id]);

$available_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT ALL REQUESTS
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM requests r

    INNER JOIN listings l
        ON r.listing_id = l.id

    WHERE l.user_id = ?
");

$stmt->execute([$user_id]);

$request_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT PENDING REQUESTS
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM requests r

    INNER JOIN listings l
        ON r.listing_id = l.id

    WHERE l.user_id = ?
    AND r.status = 'pending'
");

$stmt->execute([$user_id]);

$pending_request_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT PG ROOMS
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM pg_rooms r

    INNER JOIN listings l
        ON r.listing_id = l.id

    WHERE l.user_id = ?
");

$stmt->execute([$user_id]);

$room_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT UNANSWERED STUDENT QUERIES
   NEW FUNCTIONALITY
========================================================= */

$student_query_count = 0;

try {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM accommodation_queries
        WHERE owner_id = ?
          AND (
              owner_reply IS NULL
              OR TRIM(owner_reply) = ''
          )
    ");

    $stmt->execute([$user_id]);

    $student_query_count = (int) $stmt->fetchColumn();

} catch (PDOException $ex) {

    // If the query table does not exist, show zero.
    $student_query_count = 0;

}


/* =========================================================
   ESCAPE FUNCTION
========================================================= */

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

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Owner Dashboard | Smart Roommate Finder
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
    font-family: "Inter", Arial, sans-serif;

    background: #f6f8fc;

    color: #182235;

    min-height: 100vh;
}

a {
    text-decoration: none;
    color: inherit;
}


/* =========================================================
   HEADER
========================================================= */

.header {
    height: 76px;

    background: rgba(255,255,255,0.97);

    border-bottom: 1px solid #e8ecf3;

    position: sticky;

    top: 0;

    z-index: 1000;

    backdrop-filter: blur(12px);
}

.header-inner {
    width: min(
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
   NAVIGATION
========================================================= */

.nav {
    display: flex;

    align-items: center;

    gap: 4px;
}

.nav a {
    padding: 9px 12px;

    border-radius: 9px;

    color: #687386;

    font-size: 12px;

    font-weight: 600;

    transition: 0.2s ease;
}

.nav a:hover,
.nav a.active {
    color: #315efb;

    background: #eef3ff;
}


/* =========================================================
   USER AREA
========================================================= */

.user-area {
    display: flex;

    align-items: center;

    gap: 12px;
}

.user-info {
    display: flex;

    align-items: center;

    gap: 9px;
}

.user-avatar {
    width: 40px;
    height: 40px;

    border-radius: 50%;

    display: flex;

    align-items: center;

    justify-content: center;

    background:
        linear-gradient(
            135deg,
            #315efb,
            #7547e8
        );

    color: white;

    font-size: 14px;

    font-weight: 800;
}

.user-text {
    line-height: 1.2;
}

.user-name {
    color: #202a3c;

    font-size: 12px;

    font-weight: 700;
}

.user-role {
    color: #929baa;

    font-size: 10px;

    margin-top: 3px;
}

.logout {
    padding: 9px 14px;

    border: 1px solid #e1e5ec;

    border-radius: 9px;

    color: #596579;

    font-size: 11px;

    font-weight: 700;

    transition: 0.2s ease;
}

.logout:hover {
    background: #fff4f4;

    border-color: #ffcaca;

    color: #dc3545;
}


/* =========================================================
   MAIN
========================================================= */

.main {
    width: min(
        1180px,
        calc(100% - 40px)
    );

    margin: auto;

    padding: 34px 0 65px;
}


/* =========================================================
   HERO
========================================================= */

.hero {
    position: relative;

    min-height: 250px;

    padding: 38px 42px;

    border-radius: 24px;

    overflow: hidden;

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
        rgba(52,76,180,0.20);
}

.hero::before {
    content: "";

    position: absolute;

    width: 260px;
    height: 260px;

    border-radius: 50%;

    right: -85px;

    top: -120px;

    background:
        rgba(255,255,255,0.07);
}

.hero::after {
    content: "";

    position: absolute;

    width: 180px;
    height: 180px;

    border-radius: 50%;

    right: 180px;

    bottom: -115px;

    background:
        rgba(255,255,255,0.06);
}

.hero-content {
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

    color: rgba(255,255,255,0.94);

    background:
        rgba(255,255,255,0.12);

    border:
        1px solid
        rgba(255,255,255,0.17);

    font-size: 10px;

    font-weight: 700;

    margin-bottom: 16px;
}

.hero-title {
    color: white;

    font-size: 31px;

    line-height: 1.2;

    font-weight: 800;

    margin-bottom: 12px;
}

.hero-title span {
    color: #dbe5ff;
}

.hero-description {
    color:
        rgba(255,255,255,0.82);

    font-size: 13px;

    line-height: 1.7;

    max-width: 620px;
}

.hero-actions {
    position: relative;

    z-index: 2;

    min-width: 190px;

    display: flex;

    flex-direction: column;

    gap: 10px;
}

.hero-button {
    display: flex;

    align-items: center;

    justify-content: center;

    gap: 8px;

    padding: 13px 17px;

    border-radius: 10px;

    background: white;

    color: #3154d7;

    font-size: 12px;

    font-weight: 800;

    box-shadow:
        0 10px 25px
        rgba(0,0,0,0.12);

    transition: 0.2s ease;
}

.hero-button:hover {
    transform: translateY(-2px);

    box-shadow:
        0 14px 30px
        rgba(0,0,0,0.18);
}

.hero-button.secondary {
    color: white;

    background:
        rgba(255,255,255,0.10);

    border:
        1px solid
        rgba(255,255,255,0.24);

    box-shadow: none;
}


/* =========================================================
   SECTION
========================================================= */

.section {
    margin-top: 34px;
}

.section-header {
    display: flex;

    align-items: flex-end;

    justify-content: space-between;

    margin-bottom: 16px;
}

.section-title {
    font-size: 19px;

    font-weight: 800;

    color: #1d293d;
}

.section-description {
    color: #8a94a5;

    font-size: 11px;

    margin-top: 5px;
}


/* =========================================================
   STATISTICS
========================================================= */

.stats-grid {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 16px;
}

.stat-card {
    background: white;

    border:
        1px solid
        #e7ebf2;

    border-radius: 17px;

    padding: 20px;

    display: flex;

    align-items: center;

    gap: 14px;

    transition: 0.25s ease;
}

.stat-card:hover {
    transform: translateY(-3px);

    border-color: #d9e1f1;

    box-shadow:
        0 12px 28px
        rgba(30,45,80,0.08);
}

.stat-icon {
    width: 50px;
    height: 50px;

    flex-shrink: 0;

    border-radius: 14px;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 21px;
}

.blue {
    background: #edf2ff;
}

.purple {
    background: #f1edff;
}

.green {
    background: #eaf9f1;
}

.orange {
    background: #fff4e6;
}

.stat-number {
    color: #18243a;

    font-size: 25px;

    font-weight: 800;

    line-height: 1;
}

.stat-label {
    color: #8b95a6;

    font-size: 10px;

    font-weight: 600;

    margin-top: 6px;
}

.stat-status {
    color: #16a36a;

    font-size: 9px;

    font-weight: 700;

    margin-top: 6px;
}


/* =========================================================
   SERVICES
========================================================= */

.services-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 16px;
}

.service-card {
    position: relative;

    min-height: 190px;

    padding: 22px;

    background: white;

    border:
        1px solid
        #e7ebf2;

    border-radius: 17px;

    overflow: hidden;

    transition: 0.25s ease;
}

.service-card:hover {
    transform: translateY(-4px);

    border-color: #d8e0f2;

    box-shadow:
        0 15px 32px
        rgba(30,45,80,0.09);
}

.service-card::after {
    content: "";

    position: absolute;

    width: 100px;
    height: 100px;

    border-radius: 50%;

    right: -55px;

    bottom: -55px;

    background: #f6f8ff;
}

.service-icon {
    width: 47px;
    height: 47px;

    border-radius: 13px;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 21px;

    margin-bottom: 15px;
}

.service-title {
    color: #202b3e;

    font-size: 14px;

    font-weight: 800;

    margin-bottom: 7px;
}

.service-description {
    color: #8b95a7;

    font-size: 10.5px;

    line-height: 1.65;

    max-width: 285px;

    margin-bottom: 15px;
}

.service-button {
    position: relative;

    z-index: 3;

    display: inline-flex;

    align-items: center;

    gap: 6px;

    color: #315efb;

    font-size: 10.5px;

    font-weight: 800;
}

.service-button:hover {
    text-decoration: underline;
}

.arrow {
    transition: 0.2s;
}

.service-card:hover .arrow {
    transform: translateX(4px);
}


/* =========================================================
   REQUEST BADGE
========================================================= */

.request-badge {
    display: inline-flex;

    align-items: center;

    justify-content: center;

    min-width: 22px;

    height: 22px;

    padding: 0 7px;

    margin-left: 5px;

    border-radius: 20px;

    background: #ef4444;

    color: white;

    font-size: 9px;

    font-weight: 800;

    vertical-align: middle;

    box-shadow:
        0 5px 12px
        rgba(239,68,68,0.22);
}


/* =========================================================
   OWNER GUIDE
========================================================= */

.info-grid {
    display: grid;

    grid-template-columns:
        1.35fr 1fr;

    gap: 16px;
}

.info-card {
    background: white;

    border:
        1px solid
        #e7ebf2;

    border-radius: 17px;

    padding: 23px;
}

.info-card h3 {
    color: #202b3e;

    font-size: 15px;

    font-weight: 800;

    margin-bottom: 9px;
}

.info-card p {
    color: #8a94a5;

    font-size: 11px;

    line-height: 1.7;
}

.steps {
    margin-top: 17px;

    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 12px;
}

.step {
    padding: 14px;

    border-radius: 12px;

    background: #f7f9fd;

    border:
        1px solid
        #edf0f5;
}

.step-number {
    width: 27px;
    height: 27px;

    border-radius: 8px;

    background: #edf2ff;

    color: #315efb;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 10px;

    font-weight: 800;

    margin-bottom: 9px;
}

.step-title {
    color: #263247;

    font-size: 10.5px;

    font-weight: 800;

    margin-bottom: 4px;
}

.step-text {
    color: #929baa;

    font-size: 9px;

    line-height: 1.5;
}


/* =========================================================
   FOOTER
========================================================= */

.footer {
    margin-top: 45px;

    padding-top: 24px;

    border-top:
        1px solid
        #e5e9f0;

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

    .nav {
        display: none;
    }

    .stats-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .services-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

}


/* =========================================================
   RESPONSIVE 800
========================================================= */

@media (max-width: 800px) {

    .header {
        height: auto;

        padding: 14px 0;
    }

    .header-inner {
        width:
            min(
                calc(100% - 28px),
                700px
            );

        height: auto;
    }

    .user-text {
        display: none;
    }

    .hero {
        padding: 30px;

        flex-direction: column;

        align-items: flex-start;
    }

    .hero-actions {
        width: 100%;

        flex-direction: row;
    }

    .hero-button {
        flex: 1;
    }

    .info-grid {
        grid-template-columns: 1fr;
    }

}


/* =========================================================
   RESPONSIVE 600
========================================================= */

@media (max-width: 600px) {

    .main {
        width: calc(100% - 24px);

        padding-top: 20px;
    }

    .logo {
        font-size: 15px;
    }

    .logo-icon {
        width: 37px;
        height: 37px;

        font-size: 17px;
    }

    .logout {
        padding: 8px 10px;

        font-size: 10px;
    }

    .hero {
        min-height: auto;

        padding: 28px 23px;

        border-radius: 20px;
    }

    .hero-title {
        font-size: 25px;
    }

    .hero-description {
        font-size: 11px;
    }

    .hero-actions {
        flex-direction: column;
    }

    .stats-grid,
    .services-grid {
        grid-template-columns: 1fr;
    }

    .section-header {
        align-items: flex-start;

        flex-direction: column;
    }

    .steps {
        grid-template-columns: 1fr;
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

    .user-area {
        gap: 7px;
    }

    .user-avatar {
        width: 34px;
        height: 34px;
    }

    .hero-title {
        font-size: 22px;
    }

    .stat-card {
        padding: 17px;
    }

    .service-card {
        padding: 19px;
    }

}

</style>

</head>


<body>


<!-- =========================================================
     HEADER
========================================================= -->

<header class="header">

    <div class="header-inner">


        <!-- LOGO -->

        <a
            href="owner_dashboard.php"
            class="logo"
        >

            <div class="logo-icon">
                🏠
            </div>

            Smart <span>Roommate</span>

        </a>


        <!-- NAVIGATION -->

        <nav class="nav">

            <a
                href="owner_dashboard.php"
                class="active"
            >
                Dashboard
            </a>

            <a href="add_property.php">
                Add Property
            </a>

            <a href="my_properties.php">
                My Properties
            </a>

            <a href="owner_requests.php">
                Requests
            </a>

            <a href="manage_rooms.php">
                Rooms
            </a>

        </nav>


        <!-- USER AREA -->

        <div class="user-area">

            <div class="user-info">

                <div class="user-avatar">

                    👤

                </div>


                <div class="user-text">

                    <div class="user-name">

                        <?= e($user_name) ?>

                    </div>

                    <div class="user-role">
                        Property Owner
                    </div>

                </div>

            </div>


            <a
                href="logout.php"
                class="logout"
            >
                Logout
            </a>

        </div>

    </div>

</header>



<!-- =========================================================
     MAIN
========================================================= -->

<main class="main">


    <!-- =====================================================
         HERO
    ===================================================== -->

    <section class="hero">


        <div class="hero-content">

            <div class="hero-label">

                ✨ Owner Dashboard

            </div>


            <h1 class="hero-title">

                Welcome,
                <span>
                    <?= e($user_name) ?>
                </span>

            </h1>


            <p class="hero-description">

                Manage your properties, PG rooms,
                student requests and property photos
                from one professional dashboard.

            </p>

        </div>


        <div class="hero-actions">

            <a
                href="add_property.php"
                class="hero-button"
            >

                ＋

                Add Property

            </a>


            <a
                href="my_properties.php"
                class="hero-button secondary"
            >

                🏢

                Manage Properties

            </a>

        </div>


    </section>



    <!-- =====================================================
         STATISTICS
    ===================================================== -->

    <section class="section">


        <div class="section-header">

            <div>

                <h2 class="section-title">
                    Property Overview
                </h2>

                <p class="section-description">
                    Quick summary of your property activity
                </p>

            </div>

        </div>


        <div class="stats-grid">


            <!-- MY PROPERTIES -->

            <div class="stat-card">

                <div class="stat-icon blue">
                    🏢
                </div>

                <div>

                    <div class="stat-number">
                        <?= $listing_count ?>
                    </div>

                    <div class="stat-label">
                        My Properties
                    </div>

                </div>

            </div>


            <!-- AVAILABLE PROPERTIES -->

            <div class="stat-card">

                <div class="stat-icon green">
                    🏠
                </div>

                <div>

                    <div class="stat-number">
                        <?= $available_count ?>
                    </div>

                    <div class="stat-label">
                        Available Properties
                    </div>

                    <?php if ($available_count > 0): ?>

                        <div class="stat-status">
                            ● Active
                        </div>

                    <?php endif; ?>

                </div>

            </div>


            <!-- STUDENT REQUESTS -->

            <div class="stat-card">

                <div class="stat-icon orange">
                    📩
                </div>

                <div>

                    <div class="stat-number">
                        <?= $request_count ?>
                    </div>

                    <div class="stat-label">
                        Student Requests
                    </div>

                    <?php if ($pending_request_count > 0): ?>

                        <div class="stat-status">

                            <?= $pending_request_count ?>

                            pending

                        </div>

                    <?php endif; ?>

                </div>

            </div>


            <!-- PG ROOMS -->

            <div class="stat-card">

                <div class="stat-icon purple">
                    🛏️
                </div>

                <div>

                    <div class="stat-number">
                        <?= $room_count ?>
                    </div>

                    <div class="stat-label">
                        PG Rooms
                    </div>

                </div>

            </div>


        </div>

    </section>



    <!-- =====================================================
         OWNER SERVICES
    ===================================================== -->

    <section class="section">


        <div class="section-header">

            <div>

                <h2 class="section-title">
                    Owner Services
                </h2>

                <p class="section-description">
                    Manage your properties and student interactions
                </p>

            </div>

        </div>


        <div class="services-grid">


            <!-- =================================================
                 ADD PROPERTY
            ================================================= -->

            <div class="service-card">

                <div class="service-icon blue">
                    🏠
                </div>

                <h3 class="service-title">
                    Add Property
                </h3>

                <p class="service-description">

                    Add your PG, entire flat,
                    or flat where a roommate
                    is required.

                </p>

                <a
                    href="add_property.php"
                    class="service-button"
                >

                    Add Property

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- =================================================
                 MY PROPERTIES
            ================================================= -->

            <div class="service-card">

                <div class="service-icon purple">
                    🏢
                </div>

                <h3 class="service-title">
                    My Properties
                </h3>

                <p class="service-description">

                    View, update and delete
                    your listed PGs and flats.

                </p>

                <a
                    href="my_properties.php"
                    class="service-button"
                >

                    Manage Properties

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- =================================================
                 MANAGE ROOMS
            ================================================= -->

            <div class="service-card">

                <div class="service-icon green">
                    🛏️
                </div>

                <h3 class="service-title">
                    Manage Rooms
                </h3>

                <p class="service-description">

                    Manage PG rooms, beds,
                    rent and availability.

                </p>

                <a
                    href="manage_rooms.php"
                    class="service-button"
                >

                    Manage Rooms

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- =================================================
                 STUDENT REQUESTS
            ================================================= -->

            <div class="service-card">

                <div class="service-icon orange">
                    📩
                </div>

                <h3 class="service-title">

                    Student Requests

                    <?php if ($pending_request_count > 0): ?>

                        <span class="request-badge">

                            <?= $pending_request_count ?>

                        </span>

                    <?php endif; ?>

                </h3>


                <p class="service-description">

                    View student requests
                    and accept or reject them.

                </p>


                <a
                    href="owner_requests.php"
                    class="service-button"
                >

                    View Requests

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- =================================================
                 STUDENT QUERIES
                 NEW NOTIFICATION BADGE
            ================================================= -->

            <div class="service-card">

                <div class="service-icon green">
                    💬
                </div>

                <h3 class="service-title">

                    Student Queries

                    <?php if ($student_query_count > 0): ?>

                        <span class="request-badge">

                            <?= $student_query_count ?>

                        </span>

                    <?php endif; ?>

                </h3>

                <p class="service-description">
                    Read questions from students whose accommodation
                    requests you accepted and send replies.
                </p>

                <a
                    href="owner_queries.php"
                    class="service-button"
                >
                    View Student Queries

                    <span class="arrow">
                        →
                    </span>
                </a>

            </div>



            <!-- =================================================
                 PROFILE
            ================================================= -->

            <div class="service-card">

                <div class="service-icon blue">
                    👤
                </div>

                <h3 class="service-title">
                    My Profile
                </h3>

                <p class="service-description">

                    Manage your owner
                    profile and contact details.

                </p>

                <a
                    href="profile.php"
                    class="service-button"
                >

                    Manage Profile

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- =================================================
                 PROPERTY PHOTOS
            ================================================= -->

            <div class="service-card">

                <div class="service-icon purple">
                    📷
                </div>

                <h3 class="service-title">
                    Property Photos
                </h3>

                <p class="service-description">

                    Upload, view and manage
                    photos for your properties.

                </p>

                <a
                    href="manage_photos.php"
                    class="service-button"
                >

                    Manage Photos

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>


        </div>

    </section>



    <!-- =====================================================
         OWNER GUIDE
    ===================================================== -->

    <section class="section">


        <div class="section-header">

            <div>

                <h2 class="section-title">
                    Manage Your Property Easily
                </h2>

                <p class="section-description">
                    A simple workflow for property owners
                </p>

            </div>

        </div>


        <div class="info-grid">


            <!-- LEFT -->

            <div class="info-card">

                <h3>
                    List your property and connect with students
                </h3>

                <p>

                    Add accurate property information,
                    upload attractive photos, manage
                    rooms and respond to student
                    accommodation requests.

                </p>


                <div class="steps">


                    <div class="step">

                        <div class="step-number">
                            01
                        </div>

                        <div class="step-title">
                            Add Property
                        </div>

                        <div class="step-text">

                            Add your PG, flat or
                            roommate-required property.

                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            02
                        </div>

                        <div class="step-title">
                            Manage
                        </div>

                        <div class="step-text">

                            Update rooms, beds,
                            photos and availability.

                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            03
                        </div>

                        <div class="step-title">
                            Respond
                        </div>

                        <div class="step-text">

                            Review student requests
                            and respond to them.

                        </div>

                    </div>


                </div>

            </div>


            <!-- RIGHT -->

            <div class="info-card">

                <h3>
                    Current Activity
                </h3>

                <p>

                    Keep your listings updated and
                    respond to pending student requests
                    to provide a better experience.

                </p>


                <div class="steps">


                    <div class="step">

                        <div class="step-number">
                            <?= $listing_count ?>
                        </div>

                        <div class="step-title">
                            Properties
                        </div>

                        <div class="step-text">
                            Total properties listed.
                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            <?= $available_count ?>
                        </div>

                        <div class="step-title">
                            Available
                        </div>

                        <div class="step-text">
                            Properties available.
                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            <?= $pending_request_count ?>
                        </div>

                        <div class="step-title">
                            Pending
                        </div>

                        <div class="step-text">
                            Requests waiting for action.
                        </div>

                    </div>


                </div>

            </div>


        </div>

    </section>



    <!-- =====================================================
         FOOTER
    ===================================================== -->

    <footer class="footer">

        <div class="footer-logo">

            🏠 Smart Roommate Finder

        </div>

        <div class="footer-text">

            Manage your property. Connect with students.

        </div>

        <div class="footer-text">

            Owner Dashboard

        </div>

    </footer>


</main>


</body>

</html>