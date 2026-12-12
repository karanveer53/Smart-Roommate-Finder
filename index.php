<?php
session_start();

require_once "config/database.php";

/*
|--------------------------------------------------------------------------
| SMART ROOMMATE FINDER - HOMEPAGE + STUDENT DASHBOARD
|--------------------------------------------------------------------------
| Guest:
|   Displays the public homepage.
|
| Student:
|   Displays the homepage with student dashboard after Featured Properties.
|
| Owner:
|   Displays the public homepage with owner dashboard access.
|--------------------------------------------------------------------------
*/

function homeEscape($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$isLoggedIn = !empty($_SESSION["user_id"]);
$userRole = $_SESSION["user_role"] ?? "";

$isStudent = $isLoggedIn && $userRole === "student";
$isOwner = $isLoggedIn && $userRole === "owner";

$dashboardUrl = $isOwner
    ? "owner_dashboard.php"
    : "index.php";

$user_id = $isStudent ? (int)$_SESSION["user_id"] : 0;
$user_name = $_SESSION["user_name"] ?? "Student";

$featuredProperties = [];
$totalProperties = 0;


/* =========================================================
   HOMEPAGE PROPERTY DATA
========================================================= */

try {

    $countStmt = $pdo->query(
        "SELECT COUNT(*)
         FROM listings
         WHERE status = 'available'"
    );

    $totalProperties = (int)$countStmt->fetchColumn();

    $stmt = $pdo->query(
        "SELECT
            l.id,
            l.title,
            l.location,
            l.rent,
            l.listing_type,
            l.room_type,
            l.food_available,
            (
                SELECT li.id
                FROM listing_images li
                WHERE li.listing_id = l.id
                ORDER BY li.id ASC
                LIMIT 1
            ) AS image_id
         FROM listings l
         WHERE l.status = 'available'
         ORDER BY l.created_at DESC
         LIMIT 6"
    );

    $featuredProperties = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log("Homepage database error: " . $e->getMessage());

}


/* =========================================================
   STUDENT DASHBOARD VARIABLES
========================================================= */

$profile_image = "";

$favorite_count = 0;
$request_count = 0;
$listing_count = $totalProperties;
$roommate_received_count = 0;


if ($isStudent) {

    /* GET STUDENT PROFILE */

    try {

        $stmt = $pdo->prepare("
            SELECT profile_image
            FROM profiles
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$user_id]);

        $profile = $stmt->fetch(PDO::FETCH_ASSOC);

        $profile_image = $profile["profile_image"] ?? "";

    } catch (PDOException $e) {

        error_log("Student profile error: " . $e->getMessage());

    }


    /* COUNT FAVORITES */

    try {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM favorites
            WHERE user_id = ?
        ");

        $stmt->execute([$user_id]);

        $favorite_count = (int)$stmt->fetchColumn();

    } catch (PDOException $e) {

        error_log("Favorites count error: " . $e->getMessage());

    }


    /* COUNT ACCOMMODATION REQUESTS */

    try {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM requests
            WHERE student_id = ?
        ");

        $stmt->execute([$user_id]);

        $request_count = (int)$stmt->fetchColumn();

    } catch (PDOException $e) {

        error_log("Accommodation request count error: " . $e->getMessage());

    }


    /* COUNT AVAILABLE LISTINGS */

    $listing_count = $totalProperties;


    /* COUNT PENDING ROOMMATE REQUESTS */

    try {

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM roommate_requests
            WHERE receiver_id = ?
              AND status = 'pending'
        ");

        $stmt->execute([$user_id]);

        $roommate_received_count = (int)$stmt->fetchColumn();

    } catch (PDOException $e) {

        $roommate_received_count = 0;

        error_log("Roommate request count error: " . $e->getMessage());

    }

}


/* =========================================================
   LISTING FUNCTIONS
========================================================= */

function listingLabel($type)
{
    switch ($type) {

        case "pg":
            return "PG Accommodation";

        case "entire_flat":
            return "Entire Flat";

        case "roommate_required":
            return "Roommate Required";

        default:
            return "Accommodation";

    }
}


function listingLink($id, $loggedIn)
{
    if (!$loggedIn) {
        return "login.php";
    }

    return "view_property.php?id=" . (int)$id;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Smart Roommate Finder | Find Your Perfect Home</title>

<meta
    name="description"
    content="Find student PGs, flats and compatible roommates using Smart Roommate Finder."
>

<link
    href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
    rel="stylesheet"
>

<style>

:root {
    --blue: #2563eb;
    --dark-blue: #1d4ed8;
    --navy: #10223d;
    --text: #25344b;
    --muted: #6b7890;
    --light: #f5f8fd;
    --border: #e4eaf3;
    --white: #ffffff;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    font-family: "DM Sans", Arial, sans-serif;
    color: var(--text);
    background: #fff;
}

h1, h2, h3, h4 {
    font-family: "Plus Jakarta Sans", Arial, sans-serif;
}

a {
    text-decoration: none;
    color: inherit;
}

button, input, select {
    font: inherit;
}

button {
    cursor: pointer;
}

.container {
    width: min(1180px, 92%);
    margin: auto;
}


/* =========================================================
   NAVBAR
========================================================= */

.navbar {
    background: white;
    border-bottom: 1px solid var(--border);
    position: sticky;
    top: 0;
    z-index: 100;
}

.nav-inner {
    min-height: 78px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 25px;
}

.logo {
    display: flex;
    align-items: center;
    gap: 11px;
    font-size: 19px;
    font-weight: 800;
    color: var(--navy);
    white-space: nowrap;
}

.logo-icon {
    display: grid;
    place-items: center;
    width: 39px;
    height: 39px;
    background: var(--blue);
    color: white;
    border-radius: 11px;
    font-size: 21px;
}

.nav-links {
    display: flex;
    align-items: center;
    gap: 28px;
}

.nav-links a {
    font-size: 14px;
    font-weight: 600;
    color: #46536a;
    transition: .2s;
}

.nav-links a:hover,
.nav-links .active {
    color: var(--blue);
}

.nav-actions {
    display: flex;
    align-items: center;
    gap: 14px;
}

.btn {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    padding: 12px 21px;
    border-radius: 9px;
    font-weight: 700;
    font-size: 14px;
    border: 1px solid transparent;
    transition: .2s;
}

.btn-primary {
    background: var(--blue);
    color: white;
}

.btn-primary:hover {
    background: var(--dark-blue);
    transform: translateY(-2px);
}

.btn-outline {
    border-color: #d9e4f5;
    color: var(--blue);
    background: white;
}

.btn-outline:hover {
    background: #eff5ff;
}

.login-link {
    font-weight: 700;
    font-size: 14px;
    color: var(--navy);
}


/* =========================================================
   HERO
========================================================= */

.hero {
    min-height: 560px;
    background:
        linear-gradient(
            90deg,
            rgba(9, 25, 49, .88) 0%,
            rgba(9, 25, 49, .70) 45%,
            rgba(9, 25, 49, .20) 100%
        ),
        url("https://images.unsplash.com/photo-1600607687939-ce8a6c25118c?auto=format&fit=crop&w=1800&q=85")
        center / cover no-repeat;
    display: flex;
    align-items: center;
    color: white;
}

.hero-content {
    padding: 75px 0 85px;
}

.hero-badge {
    display: inline-block;
    padding: 9px 16px;
    border: 1px solid rgba(255,255,255,.35);
    background: rgba(255,255,255,.13);
    border-radius: 30px;
    font-size: 13px;
    font-weight: 700;
    margin-bottom: 22px;
}

.hero h1 {
    max-width: 710px;
    font-size: clamp(35px, 5vw, 59px);
    line-height: 1.17;
    font-weight: 800;
    letter-spacing: -1.5px;
}

.hero h1 span {
    color: #93bdff;
}

.hero p {
    max-width: 550px;
    margin-top: 19px;
    font-size: 17px;
    line-height: 1.8;
    color: #e4ecf8;
}

.search-box {
    display: grid;
    grid-template-columns: 1.3fr 1fr auto;
    align-items: end;
    gap: 15px;
    background: white;
    border-radius: 15px;
    padding: 15px;
    max-width: 850px;
    margin-top: 34px;
    box-shadow: 0 18px 45px rgba(0,0,0,.18);
}

.search-field {
    text-align: left;
}

.search-field label {
    display: block;
    font-size: 12px;
    font-weight: 800;
    color: #263750;
    margin-bottom: 8px;
}

.search-field input,
.search-field select {
    width: 100%;
    border: 1px solid #e1e7f0;
    border-radius: 8px;
    background: #f9fbfe;
    padding: 13px;
    color: #35435b;
    outline: none;
}

.search-field input:focus,
.search-field select:focus {
    border-color: var(--blue);
}

.search-button {
    min-height: 46px;
    padding: 12px 30px;
    background: var(--blue);
    color: white;
    border: 0;
    border-radius: 9px;
    font-weight: 800;
}

.search-button:hover {
    background: var(--dark-blue);
}


/* =========================================================
   TRUST BAR
========================================================= */

.trust-bar {
    background: #f6f9ff;
    border-bottom: 1px solid var(--border);
}

.trust-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 25px;
    padding: 28px 0;
}

.trust-item {
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 700;
    font-size: 14px;
}

.trust-icon {
    background: #e5efff;
    color: var(--blue);
    width: 43px;
    height: 43px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    font-size: 20px;
    flex-shrink: 0;
}


/* =========================================================
   COMMON SECTIONS
========================================================= */

.section {
    padding: 82px 0;
}

.section-light {
    background: var(--light);
}

.section-header {
    display: flex;
    justify-content: space-between;
    align-items: end;
    gap: 20px;
    margin-bottom: 33px;
}

.section-kicker {
    color: var(--blue);
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 1.4px;
    text-transform: uppercase;
    margin-bottom: 12px;
}

.section-title {
    font-size: clamp(26px, 3vw, 36px);
    font-weight: 800;
    color: var(--navy);
    letter-spacing: -.7px;
}

.section-subtitle {
    color: var(--muted);
    margin-top: 10px;
    line-height: 1.7;
}

.view-all {
    color: var(--blue);
    font-size: 14px;
    font-weight: 800;
    white-space: nowrap;
}


/* =========================================================
   CATEGORIES
========================================================= */

.category-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
}

.category-card {
    border: 1px solid var(--border);
    border-radius: 15px;
    overflow: hidden;
    background: white;
    transition: .25s;
}

.category-card:hover,
.property-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 15px 40px rgba(24, 48, 90, .12);
}

.category-card img {
    width: 100%;
    height: 215px;
    object-fit: cover;
    display: block;
}

.category-content {
    padding: 23px;
}

.category-content h3 {
    font-size: 18px;
    color: var(--navy);
    margin-bottom: 8px;
}

.category-content p {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.6;
}

.category-arrow {
    color: var(--blue);
    display: inline-block;
    margin-top: 16px;
    font-size: 14px;
    font-weight: 800;
}


/* =========================================================
   PROPERTIES
========================================================= */

.property-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
}

.property-card {
    background: white;
    border-radius: 15px;
    border: 1px solid var(--border);
    overflow: hidden;
    transition: .25s;
}

.property-image {
    position: relative;
    height: 215px;
    background: #e9eff8;
}

.property-image img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.image-placeholder {
    display: grid;
    place-items: center;
    height: 100%;
    color: #64748b;
    font-size: 45px;
}

.property-type {
    position: absolute;
    left: 13px;
    top: 13px;
    background: white;
    color: #1d4ed8;
    border-radius: 7px;
    padding: 8px 11px;
    font-size: 11px;
    font-weight: 800;
}

.property-content {
    padding: 21px;
}

.property-price {
    font-size: 22px;
    color: var(--blue);
    font-weight: 800;
}

.property-price small {
    font-size: 12px;
    font-weight: 500;
    color: var(--muted);
}

.property-content h3 {
    font-size: 17px;
    line-height: 1.5;
    color: var(--navy);
    margin-top: 12px;
}

.property-location {
    margin-top: 9px;
    color: var(--muted);
    font-size: 13px;
}

.property-tags {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 16px 0;
}

.tag {
    background: #edf4ff;
    color: #2458ac;
    padding: 7px 10px;
    font-size: 11px;
    font-weight: 700;
    border-radius: 6px;
}

.property-btn {
    display: block;
    text-align: center;
    border: 1px solid #bad1fa;
    color: var(--blue);
    padding: 11px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 800;
}

.property-btn:hover {
    background: var(--blue);
    color: white;
}

.empty-properties {
    grid-column: 1 / -1;
    padding: 55px 25px;
    text-align: center;
    background: white;
    border-radius: 15px;
    border: 1px dashed #b9cbe5;
}

.empty-properties h3 {
    margin-bottom: 12px;
}

.empty-properties p {
    color: var(--muted);
}


/* =========================================================
   HOW IT WORKS
========================================================= */

.steps-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 25px;
    margin-top: 40px;
}

.step-card {
    text-align: center;
    padding: 25px;
}

.step-icon {
    display: grid;
    place-items: center;
    width: 70px;
    height: 70px;
    border-radius: 20px;
    background: #e7f0ff;
    color: var(--blue);
    font-size: 30px;
    margin: 0 auto 22px;
}

.step-card h3 {
    font-size: 18px;
    margin-bottom: 12px;
}

.step-card p {
    color: var(--muted);
    font-size: 14px;
    line-height: 1.7;
}


/* =========================================================
   ROOMMATE BANNER
========================================================= */

.roommate-banner {
    background:
        linear-gradient(
            90deg,
            rgba(14, 35, 65, .96),
            rgba(14, 35, 65, .85) 53%,
            rgba(14, 35, 65, .20)
        ),
        url("https://images.unsplash.com/photo-1529156069898-49953e39b3ac?auto=format&fit=crop&w=1500&q=85")
        center / cover;
    padding: 80px 55px;
    border-radius: 19px;
    color: white;
}

.roommate-banner h2 {
    max-width: 570px;
    font-size: clamp(27px, 3vw, 38px);
    line-height: 1.3;
}

.roommate-banner p {
    max-width: 490px;
    margin: 17px 0 26px;
    line-height: 1.8;
    color: #e3eaf4;
}


/* =========================================================
   BENEFITS
========================================================= */

.benefit-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
}

.benefit {
    padding: 26px;
    border-radius: 14px;
    border: 1px solid var(--border);
    text-align: center;
}

.benefit-icon {
    font-size: 31px;
    margin-bottom: 15px;
}

.benefit h3 {
    font-size: 15px;
    margin-bottom: 9px;
}

.benefit p {
    font-size: 13px;
    color: var(--muted);
    line-height: 1.7;
}


/* =========================================================
   CTA
========================================================= */

.cta {
    background: #eff5ff;
    padding: 65px 20px;
    text-align: center;
}

.cta h2 {
    color: var(--navy);
    font-size: 30px;
}

.cta p {
    color: var(--muted);
    margin: 15px 0 25px;
}


/* =========================================================
   FOOTER
========================================================= */

.footer {
    background: #0d1d35;
    color: white;
    padding: 60px 0 25px;
}

.footer-grid {
    display: grid;
    grid-template-columns: 2fr 1fr 1fr;
    gap: 50px;
}

.footer h3 {
    margin-bottom: 19px;
}

.footer p {
    color: #aab9cc;
    line-height: 1.8;
    font-size: 14px;
}

.footer-links {
    display: flex;
    flex-direction: column;
    gap: 13px;
}

.footer-links a {
    color: #aab9cc;
    font-size: 14px;
}

.footer-links a:hover {
    color: white;
}

.footer-bottom {
    border-top: 1px solid #273852;
    margin-top: 48px;
    padding-top: 24px;
    text-align: center;
    font-size: 13px;
    color: #aab9cc;
}


/* =========================================================
   STUDENT DASHBOARD
========================================================= */

.student-dashboard {
    padding: 75px 0;
    background: #f5f8fd;
    border-top: 1px solid var(--border);
    border-bottom: 1px solid var(--border);
}

.student-welcome {
    background:
        radial-gradient(circle at 85% 15%, rgba(255,255,255,.18), transparent 25%),
        linear-gradient(115deg, #2148c8, #7044df);

    padding: 38px;
    border-radius: 19px;
    color: white;

    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 25px;

    margin-bottom: 40px;
}

.student-welcome h2 {
    font-size: 30px;
    margin-bottom: 12px;
}

.student-welcome p {
    color: #e4ecff;
    line-height: 1.7;
    font-size: 14px;
    max-width: 600px;
}

.student-profile {
    display: flex;
    align-items: center;
    gap: 14px;
}

.student-avatar {
    width: 75px;
    height: 75px;
    border-radius: 50%;
    background: white;
    color: var(--blue);

    display: grid;
    place-items: center;

    font-size: 28px;
    font-weight: 800;

    overflow: hidden;
    flex-shrink: 0;

    border: 3px solid rgba(255,255,255,.5);
}

.student-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.student-dashboard .section-header {
    margin-bottom: 22px;
}

.student-dashboard .section-title {
    font-size: 27px;
}

.student-dashboard .section-subtitle {
    font-size: 14px;
}

.student-stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 45px;
}

.student-stat {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 23px;

    transition: .25s;
}

.student-stat:hover {
    transform: translateY(-4px);
    box-shadow: 0 13px 30px rgba(24,48,90,.09);
}

.student-stat-icon {
    font-size: 27px;
    margin-bottom: 15px;
}

.student-stat-number {
    font-size: 29px;
    font-weight: 800;
    color: var(--navy);
}

.student-stat-label {
    font-size: 13px;
    color: var(--muted);
    margin-top: 7px;
}

.student-services {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 20px;
}

.student-service {
    background: white;
    border: 1px solid var(--border);
    border-radius: 15px;
    padding: 25px;
    transition: .25s;
}

.student-service:hover {
    transform: translateY(-5px);
    box-shadow: 0 15px 35px rgba(24,48,90,.10);
}

.student-service-icon {
    font-size: 29px;
    margin-bottom: 16px;
}

.student-service h3 {
    color: var(--navy);
    font-size: 17px;
    margin-bottom: 10px;
}

.student-service p {
    color: var(--muted);
    font-size: 13px;
    line-height: 1.7;
    margin-bottom: 17px;
}

.student-service a {
    color: var(--blue);
    font-weight: 800;
    font-size: 13px;
}

.student-service a:hover {
    text-decoration: underline;
}

.student-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    min-width: 21px;
    height: 21px;
    padding: 0 6px;

    background: #ef4444;
    color: white;

    border-radius: 20px;
    font-size: 11px;

    margin-left: 5px;
    vertical-align: middle;
}


/* =========================================================
   RESPONSIVE
========================================================= */

@media(max-width: 1000px) {

    .nav-links {
        gap: 14px;
    }

    .category-grid,
    .property-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .benefit-grid {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 850px) {

    .student-stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .student-services {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media(max-width: 750px) {

    .nav-inner {
        flex-wrap: wrap;
        padding: 15px 0;
    }

    .nav-links {
        order: 3;
        width: 100%;
        justify-content: center;
        flex-wrap: wrap;
    }

    .hero {
        min-height: auto;
    }

    .hero-content {
        padding: 70px 0;
    }

    .search-box {
        grid-template-columns: 1fr;
    }

    .trust-grid {
        grid-template-columns: repeat(2, 1fr);
    }

    .category-grid,
    .property-grid,
    .steps-grid {
        grid-template-columns: 1fr;
    }

    .footer-grid {
        grid-template-columns: 1fr;
        gap: 30px;
    }

    .roommate-banner {
        padding: 50px 28px;
    }

}

@media(max-width: 600px) {

    .logo {
        font-size: 16px;
    }

    .nav-actions {
        gap: 8px;
    }

    .btn {
        padding: 10px 14px;
    }

    .hero h1 {
        letter-spacing: -.5px;
    }

    .section {
        padding: 55px 0;
    }

    .section-header {
        align-items: start;
        flex-direction: column;
    }

    .trust-grid,
    .benefit-grid {
        grid-template-columns: 1fr;
    }

    .student-dashboard {
        padding: 55px 0;
    }

    .student-welcome {
        flex-direction: column;
        align-items: flex-start;
        padding: 27px;
    }

    .student-welcome h2 {
        font-size: 24px;
    }

    .student-stats,
    .student-services {
        grid-template-columns: 1fr;
    }

    .student-dashboard .section-title {
        font-size: 23px;
    }

}

@media(max-width: 480px) {

    .logo {
        font-size: 16px;
    }

    .nav-actions {
        gap: 8px;
    }

    .btn {
        padding: 10px 14px;
    }

    .hero h1 {
        letter-spacing: -.5px;
    }

    .section {
        padding: 55px 0;
    }

    .section-header {
        align-items: start;
        flex-direction: column;
    }

    .trust-grid,
    .benefit-grid {
        grid-template-columns: 1fr;
    }

    .student-welcome {
        padding: 23px;
    }

    .student-stat {
        padding: 20px;
    }

}

</style>

</head>

<body>


<!-- =========================================================
     NAVBAR
========================================================= -->

<header class="navbar">

    <div class="container nav-inner">

        <a href="index.php" class="logo">

            <span class="logo-icon">⌂</span>

            <span>SmartRoommate</span>

        </a>


        <nav class="nav-links">

            <a href="index.php" class="active">
                Home
            </a>

            <a href="#properties">
                Properties
            </a>

            <a href="#roommates">
                Find Roommate
            </a>

            <a href="#how-it-works">
                How It Works
            </a>

        </nav>


        <div class="nav-actions">

            <?php if ($isStudent): ?>

                <a
                    href="#student-dashboard"
                    class="btn btn-primary"
                >
                    My Dashboard
                </a>

                <a
                    href="logout.php"
                    class="btn btn-outline"
                >
                    Logout
                </a>

            <?php elseif ($isLoggedIn): ?>

                <a
                    href="<?= homeEscape($dashboardUrl) ?>"
                    class="btn btn-primary"
                >
                    My Dashboard
                </a>

            <?php else: ?>

                <a href="login.php" class="login-link">
                    Login
                </a>

                <a href="register.php" class="btn btn-primary">
                    Register
                </a>

            <?php endif; ?>

        </div>

    </div>

</header>


<!-- =========================================================
     HERO
========================================================= -->

<section class="hero">

    <div class="container hero-content">

        <div class="hero-badge">
            ✨ Student Accommodation Made Simple
        </div>

        <h1>
            Find Your Perfect
            <span>Student Accommodation</span>
        </h1>

        <p>
            Discover affordable PGs, comfortable flats
            and compatible roommates — all in one place.
            Your next home starts here.
        </p>

        <form
            class="search-box"
            action="<?= $isLoggedIn ? 'find_accommodation.php' : 'login.php' ?>"
            method="GET"
        >

            <div class="search-field">

                <label for="location">📍 Location</label>

                <input
                    type="text"
                    id="location"
                    name="location"
                    placeholder="Enter area or city, e.g. Pune"
                >

            </div>


            <div class="search-field">

                <label for="listing_type">🏠 Property Type</label>

                <select name="listing_type" id="listing_type">

                    <option value="">All Property Types</option>

                    <option value="pg">PG Accommodation</option>

                    <option value="entire_flat">Entire Flat</option>

                    <option value="roommate_required">
                        Roommate Required
                    </option>

                </select>

            </div>


            <button type="submit" class="search-button">
                Search →
            </button>

        </form>

    </div>

</section>


<!-- =========================================================
     TRUST FEATURES
========================================================= -->

<section class="trust-bar">

    <div class="container trust-grid">

        <div class="trust-item">
            <span class="trust-icon">🏡</span>
            <span>Explore Properties</span>
        </div>

        <div class="trust-item">
            <span class="trust-icon">🎓</span>
            <span>Student Friendly</span>
        </div>

        <div class="trust-item">
            <span class="trust-icon">🛡️</span>
            <span>Secure Accounts</span>
        </div>

        <div class="trust-item">
            <span class="trust-icon">🤝</span>
            <span>Easy Connections</span>
        </div>

    </div>

</section>


<!-- =========================================================
     CATEGORIES
========================================================= -->

<section class="section" id="categories">

    <div class="container">

        <div class="section-header">

            <div>

                <div class="section-kicker">
                    Find Your Space
                </div>

                <h2 class="section-title">
                    Browse by Category
                </h2>

                <p class="section-subtitle">
                    Choose the accommodation that suits your lifestyle.
                </p>

            </div>

        </div>


        <div class="category-grid">


            <a
                href="<?= $isLoggedIn ? 'find_accommodation.php?listing_type=pg' : 'login.php' ?>"
                class="category-card"
            >

                <img
                    src="https://images.unsplash.com/photo-1598928506311-c55ded91a20c?auto=format&fit=crop&w=850&q=80"
                    alt="PG accommodation"
                    loading="lazy"
                >

                <div class="category-content">

                    <h3>
                        PG Accommodation
                    </h3>

                    <p>
                        Find affordable PG rooms near your college,
                        with options for food and sharing.
                    </p>

                    <span class="category-arrow">
                        Explore PGs →
                    </span>

                </div>

            </a>


            <a
                href="<?= $isLoggedIn ? 'find_accommodation.php?listing_type=entire_flat' : 'login.php' ?>"
                class="category-card"
            >

                <img
                    src="https://images.unsplash.com/photo-1600585154340-be6161a56a0c?auto=format&fit=crop&w=850&q=80"
                    alt="Modern apartment"
                    loading="lazy"
                >

                <div class="category-content">

                    <h3>
                        Entire Flats
                    </h3>

                    <p>
                        Explore 1 BHK, 2 BHK, 3 BHK and
                        spacious flats for student groups.
                    </p>

                    <span class="category-arrow">
                        Explore Flats →
                    </span>

                </div>

            </a>


            <a
                href="<?= $isLoggedIn ? 'find_accommodation.php?listing_type=roommate_required' : 'login.php' ?>"
                class="category-card"
            >

                <img
                    src="https://images.unsplash.com/photo-1522708323590-d24dbb6b0267?auto=format&fit=crop&w=850&q=80"
                    alt="Shared apartment"
                    loading="lazy"
                >

                <div class="category-content">

                    <h3>
                        Roommate Required
                    </h3>

                    <p>
                        Discover shared flats where students
                        are looking for new roommates.
                    </p>

                    <span class="category-arrow">
                        Explore Shared Flats →
                    </span>

                </div>

            </a>


        </div>

    </div>

</section>


<!-- =========================================================
     FEATURED PROPERTIES
========================================================= -->

<section class="section section-light" id="properties">

    <div class="container">

        <div class="section-header">

            <div>

                <div class="section-kicker">
                    Explore Homes
                </div>

                <h2 class="section-title">
                    Featured Properties
                </h2>

                <p class="section-subtitle">

                    Recently listed available accommodation.

                    <?= $totalProperties ?>

                    available

                    <?= $totalProperties === 1 ? 'property' : 'properties' ?>.

                </p>

            </div>


            <a
                href="<?= $isLoggedIn ? 'find_accommodation.php' : 'login.php' ?>"
                class="view-all"
            >
                View All Properties →
            </a>

        </div>


        <div class="property-grid">

            <?php if (empty($featuredProperties)): ?>

                <div class="empty-properties">

                    <h3>
                        No Properties Available Yet
                    </h3>

                    <p>
                        Available properties will appear here
                        once listings are added.
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($featuredProperties as $property): ?>

                    <article class="property-card">

                        <div class="property-image">

                            <?php if (!empty($property["image_id"])): ?>

                                <img
                                    src="image.php?id=<?= (int)$property["image_id"] ?>"
                                    alt="<?= homeEscape($property["title"]) ?>"
                                    loading="lazy"
                                >

                            <?php else: ?>

                                <div class="image-placeholder">
                                    🏠
                                </div>

                            <?php endif; ?>


                            <span class="property-type">

                                <?= homeEscape(
                                    listingLabel($property["listing_type"])
                                ) ?>

                            </span>

                        </div>


                        <div class="property-content">

                            <div class="property-price">

                                ₹<?= number_format(
                                    (float)$property["rent"],
                                    0
                                ) ?>

                                <small>
                                    / month
                                </small>

                            </div>


                            <h3>
                                <?= homeEscape($property["title"]) ?>
                            </h3>


                            <p class="property-location">

                                📍 <?= homeEscape($property["location"]) ?>

                            </p>


                            <div class="property-tags">

                                <?php if (!empty($property["room_type"])): ?>

                                    <span class="tag">
                                        <?= homeEscape($property["room_type"]) ?>
                                    </span>

                                <?php endif; ?>


                                <?php if (!empty($property["food_available"])): ?>

                                    <span class="tag">

                                        Food:
                                        <?= homeEscape(
                                            $property["food_available"]
                                        ) ?>

                                    </span>

                                <?php endif; ?>

                            </div>


                            <a
                                class="property-btn"
                                href="<?= homeEscape(
                                    listingLink(
                                        $property["id"],
                                        $isLoggedIn
                                    )
                                ) ?>"
                            >
                                View Details →
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </div>

    </div>

</section>


<!-- =========================================================
     STUDENT DASHBOARD
     Visible only to logged-in students.
     Positioned after Featured Properties.
========================================================= -->

<?php if ($isStudent): ?>

<section class="student-dashboard" id="student-dashboard">

    <div class="container">


        <!-- WELCOME -->

        <div class="student-welcome">

            <div>

                <div class="hero-badge">
                    ✨ Student Dashboard
                </div>

                <h2>
                    Welcome,
                    <?= homeEscape($user_name) ?>!
                </h2>

                <p>
                    Find a comfortable place to stay,
                    discover compatible roommates and
                    manage all your accommodation activities
                    from one simple dashboard.
                </p>

            </div>


            <div class="student-profile">

                <div class="student-avatar">

                    <?php if (!empty($profile_image)): ?>

                        <img
                            src="<?= homeEscape($profile_image) ?>"
                            alt="Student Profile"
                        >

                    <?php else: ?>

                        <?= homeEscape(strtoupper(substr($user_name, 0, 1))) ?>

                    <?php endif; ?>

                </div>

            </div>

        </div>


        <!-- DASHBOARD STATISTICS -->

        <div class="section-header">

            <div>

                <div class="section-kicker">
                    Your Activity
                </div>

                <h2 class="section-title">
                    Your Overview
                </h2>

                <p class="section-subtitle">
                    Quick summary of your account activity.
                </p>

            </div>

        </div>


        <div class="student-stats">


            <div class="student-stat">

                <div class="student-stat-icon">
                    🏠
                </div>

                <div class="student-stat-number">
                    <?= $listing_count ?>
                </div>

                <div class="student-stat-label">
                    Available Properties
                </div>

            </div>


            <div class="student-stat">

                <div class="student-stat-icon">
                    ❤️
                </div>

                <div class="student-stat-number">
                    <?= $favorite_count ?>
                </div>

                <div class="student-stat-label">
                    My Favorites
                </div>

            </div>


            <div class="student-stat">

                <div class="student-stat-icon">
                    📩
                </div>

                <div class="student-stat-number">
                    <?= $request_count ?>
                </div>

                <div class="student-stat-label">
                    My Accommodation Requests
                </div>

            </div>


            <div class="student-stat">

                <div class="student-stat-icon">
                    🤝
                </div>

                <div class="student-stat-number">
                    <?= $roommate_received_count ?>
                </div>

                <div class="student-stat-label">
                    Pending Roommate Requests
                </div>

            </div>


        </div>


        <!-- STUDENT SERVICES -->

        <div class="section-header">

            <div>

                <div class="section-kicker">
                    Manage Your Account
                </div>

                <h2 class="section-title">
                    Student Services
                </h2>

                <p class="section-subtitle">
                    Everything you need to find and manage your stay.
                </p>

            </div>

        </div>


        <div class="student-services">


            <div class="student-service">

                <div class="student-service-icon">
                    🏠
                </div>

                <h3>
                    Find Accommodation
                </h3>

                <p>
                    Search for PGs, flats and available
                    accommodation based on your requirements.
                </p>

                <a href="find_accommodation.php">
                    Explore Properties →
                </a>

            </div>


            <div class="student-service">

                <div class="student-service-icon">
                    🤝
                </div>

                <h3>
                    Find Roommate
                </h3>

                <p>
                    Find compatible roommates based on location,
                    budget, food and lifestyle preferences.
                </p>

                <a href="find_roommate.php">
                    Find Roommates →
                </a>

            </div>


            <div class="student-service">

                <div class="student-service-icon">
                    👤
                </div>

                <h3>
                    My Profile
                </h3>

                <p>
                    Manage your personal information,
                    profile photo and student details.
                </p>

                <a href="profile.php">
                    Manage Profile →
                </a>

            </div>


            <div class="student-service">

                <div class="student-service-icon">
                    ⚙️
                </div>

                <h3>
                    My Preferences
                </h3>

                <p>
                    Set your budget, location, food preferences
                    and lifestyle requirements.
                </p>

                <a href="preferences.php">
                    Set Preferences →
                </a>

            </div>


            <div class="student-service">

                <div class="student-service-icon">
                    ❤️
                </div>

                <h3>
                    My Favorites
                </h3>

                <p>
                    View properties and roommate listings
                    you have saved for later.
                </p>

                <a href="my_favorites.php">
                    View Favorites →
                </a>

            </div>


            <div class="student-service">

                <div class="student-service-icon">
                    📩
                </div>

                <h3>
                    My Requests
                </h3>

                <p>
                    Track your accommodation requests
                    and their current status in one place.
                </p>

                <a href="my_requests.php">
                    View Requests →
                </a>

            </div>


            <div class="student-service">

                <div class="student-service-icon">
                    🤝
                </div>

                <h3>

                    Roommate Requests

                    <?php if ($roommate_received_count > 0): ?>

                        <span class="student-badge">
                            <?= $roommate_received_count ?>
                        </span>

                    <?php endif; ?>

                </h3>

                <p>
                    View roommate requests you have sent
                    or received and manage your connections.
                </p>

                <a href="roommate_requests.php">
                    View Roommate Requests →
                </a>

            </div>


        </div>

    </div>

</section>

<?php endif; ?>


<!-- =========================================================
     HOW IT WORKS
========================================================= -->

<section class="section" id="how-it-works">

    <div class="container">

        <div style="text-align:center">

            <div class="section-kicker">
                Simple Process
            </div>

            <h2 class="section-title">
                How Smart Roommate Finder Works
            </h2>

            <p class="section-subtitle">
                Your ideal student accommodation is just a few steps away.
            </p>

        </div>


        <div class="steps-grid">


            <div class="step-card">

                <div class="step-icon">
                    🔎
                </div>

                <h3>
                    1. Search
                </h3>

                <p>
                    Explore PGs, flats and shared accommodation
                    based on location, budget and preferences.
                </p>

            </div>


            <div class="step-card">

                <div class="step-icon">
                    🤝
                </div>

                <h3>
                    2. Connect
                </h3>

                <p>
                    Send requests to property owners
                    or find compatible students.
                </p>

            </div>


            <div class="step-card">

                <div class="step-icon">
                    🏠
                </div>

                <h3>
                    3. Find Your Home
                </h3>

                <p>
                    Choose a suitable property or roommate
                    and plan your next move.
                </p>

            </div>


        </div>

    </div>

</section>


<!-- =========================================================
     ROOMMATE MATCHING
========================================================= -->

<section class="section section-light" id="roommates">

    <div class="container">

        <div class="roommate-banner">

            <h2>
                Find Compatible Roommates,
                Not Just a Room.
            </h2>

            <p>
                Our preference-based matching system helps you
                discover students with similar budgets, locations,
                food choices and lifestyles.
            </p>


            <a
                href="<?= $isStudent ? 'find_roommate.php' : 'login.php' ?>"
                class="btn btn-primary"
            >
                Find Roommates →
            </a>

        </div>

    </div>

</section>


<!-- =========================================================
     BENEFITS
========================================================= -->

<section class="section">

    <div class="container">

        <div style="text-align:center; margin-bottom:35px">

            <div class="section-kicker">
                Why Choose Us
            </div>

            <h2 class="section-title">
                Made for Student Living
            </h2>

            <p class="section-subtitle">
                Everything you need to simplify your accommodation search.
            </p>

        </div>


        <div class="benefit-grid">


            <div class="benefit">

                <div class="benefit-icon">
                    🎓
                </div>

                <h3>
                    Student Focused
                </h3>

                <p>
                    Designed around student budgets
                    and accommodation needs.
                </p>

            </div>


            <div class="benefit">

                <div class="benefit-icon">
                    🔐
                </div>

                <h3>
                    Secure Login
                </h3>

                <p>
                    Account authentication and protected
                    user sessions.
                </p>

            </div>


            <div class="benefit">

                <div class="benefit-icon">
                    🤝
                </div>

                <h3>
                    Smart Matching
                </h3>

                <p>
                    Discover compatible roommates
                    based on shared preferences.
                </p>

            </div>


            <div class="benefit">

                <div class="benefit-icon">
                    🏘️
                </div>

                <h3>
                    Multiple Options
                </h3>

                <p>
                    Find PGs, entire flats
                    and shared accommodation.
                </p>

            </div>


        </div>

    </div>

</section>


<!-- =========================================================
     CALL TO ACTION
========================================================= -->

<section class="cta">

    <h2>
        Ready to Find Your Next Home?
    </h2>

    <p>
        Join Smart Roommate Finder and explore
        accommodation opportunities.
    </p>


    <?php if ($isLoggedIn): ?>

        <a
            href="<?= homeEscape($dashboardUrl) ?>"
            class="btn btn-primary"
        >
            <?= $isStudent ? 'Go to Dashboard →' : 'Owner Dashboard →' ?>
        </a>

    <?php else: ?>

        <a href="register.php" class="btn btn-primary">
            Create Free Account →
        </a>

    <?php endif; ?>

</section>


<!-- =========================================================
     FOOTER
========================================================= -->

<footer class="footer">

    <div class="container">

        <div class="footer-grid">


            <div>

                <h3>
                    🏠 Smart Roommate Finder
                </h3>

                <p>
                    A student accommodation and roommate
                    discovery platform designed to make
                    finding your next home easier.
                </p>

            </div>


            <div>

                <h3>
                    Quick Links
                </h3>

                <div class="footer-links">

                    <a href="index.php">
                        Home
                    </a>

                    <a href="#categories">
                        Categories
                    </a>

                    <a href="#properties">
                        Properties
                    </a>

                    <a href="#roommates">
                        Roommates
                    </a>

                </div>

            </div>


            <div>

                <h3>
                    Account
                </h3>

                <div class="footer-links">

                    <?php if ($isLoggedIn): ?>

                        <a href="<?= homeEscape($dashboardUrl) ?>">
                            <?= $isStudent ? 'Dashboard' : 'Owner Dashboard' ?>
                        </a>

                        <?php if ($isStudent): ?>

                            <a href="profile.php">
                                My Profile
                            </a>

                        <?php endif; ?>

                        <a href="logout.php">
                            Logout
                        </a>

                    <?php else: ?>

                        <a href="login.php">
                            Login
                        </a>

                        <a href="register.php">
                            Register
                        </a>

                    <?php endif; ?>

                </div>

            </div>


        </div>


        <div class="footer-bottom">

            © <?= date("Y") ?> Smart Roommate Finder.
            All rights reserved.

        </div>

    </div>

</footer>


</body>
</html>