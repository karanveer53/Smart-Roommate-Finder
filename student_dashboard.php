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
   CHECK STUDENT ROLE
========================================================= */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {

    header("Location: login.php");
    exit;

}

$user_id = (int) $_SESSION["user_id"];

$user_name = $_SESSION["user_name"] ?? "Student";


/* =========================================================
   GET STUDENT PROFILE
========================================================= */

$stmt = $pdo->prepare("
    SELECT profile_image
    FROM profiles
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$user_id]);

$profile = $stmt->fetch();

$profile_image = $profile["profile_image"] ?? "";


/* =========================================================
   COUNT FAVORITES
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM favorites
    WHERE user_id = ?
");

$stmt->execute([$user_id]);

$favorite_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT ACCOMMODATION REQUESTS
========================================================= */

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM requests
    WHERE student_id = ?
");

$stmt->execute([$user_id]);

$request_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT AVAILABLE LISTINGS
========================================================= */

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM listings
    WHERE status = 'available'
");

$listing_count = (int) $stmt->fetchColumn();


/* =========================================================
   COUNT RECEIVED ROOMMATE REQUESTS
========================================================= */

$roommate_received_count = 0;

try {

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM roommate_requests
        WHERE receiver_id = ?
          AND status = 'pending'
    ");

    $stmt->execute([$user_id]);

    $roommate_received_count = (int) $stmt->fetchColumn();

} catch (PDOException $e) {

    /*
       If roommate_requests table has not been created yet,
       keep dashboard working.
    */

    $roommate_received_count = 0;

}

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Student Dashboard | Smart Roommate Finder</title>

<link rel="preconnect" href="https://fonts.googleapis.com">

<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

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
    width: min(1180px, calc(100% - 40px));
    height: 100%;
    margin: auto;

    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 20px;
}


/* LOGO */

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

    background: linear-gradient(
        135deg,
        #315efb,
        #7047e8
    );

    color: white;

    font-size: 20px;

    box-shadow:
        0 8px 20px rgba(49,94,251,0.25);
}

.logo span {
    color: #315efb;
}


/* NAVIGATION */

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


/* USER AREA */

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

    overflow: hidden;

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

.user-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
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
    width: min(1180px, calc(100% - 40px));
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
        0 18px 45px rgba(52,76,180,0.20);
}

.hero::before {
    content: "";

    position: absolute;

    width: 260px;
    height: 260px;

    border-radius: 50%;

    right: -85px;
    top: -120px;

    background: rgba(255,255,255,0.07);
}

.hero::after {
    content: "";

    position: absolute;

    width: 180px;
    height: 180px;

    border-radius: 50%;

    right: 180px;
    bottom: -115px;

    background: rgba(255,255,255,0.06);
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

    background: rgba(255,255,255,0.12);

    border: 1px solid rgba(255,255,255,0.17);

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
    color: rgba(255,255,255,0.82);

    font-size: 13px;
    line-height: 1.7;

    max-width: 620px;
}

.hero-actions {
    position: relative;
    z-index: 2;

    min-width: 185px;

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
        0 10px 25px rgba(0,0,0,0.12);

    transition: 0.2s ease;
}

.hero-button:hover {
    transform: translateY(-2px);

    box-shadow:
        0 14px 30px rgba(0,0,0,0.18);
}

.hero-button.secondary {
    color: white;

    background: rgba(255,255,255,0.10);

    border: 1px solid rgba(255,255,255,0.24);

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

.section-link {
    color: #315efb;

    font-size: 11px;
    font-weight: 700;
}

.section-link:hover {
    text-decoration: underline;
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

    border: 1px solid #e7ebf2;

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
        0 12px 28px rgba(30,45,80,0.08);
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


/* =========================================================
   SERVICE CARDS
========================================================= */

.services-grid {
    display: grid;

    grid-template-columns:
        repeat(3, 1fr);

    gap: 16px;
}

.service-card {
    position: relative;

    min-height: 180px;

    padding: 22px;

    background: white;

    border: 1px solid #e7ebf2;

    border-radius: 17px;

    overflow: hidden;

    transition: 0.25s ease;
}

.service-card:hover {
    transform: translateY(-4px);

    border-color: #d8e0f2;

    box-shadow:
        0 15px 32px rgba(30,45,80,0.09);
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
   ROOMMATE REQUEST BADGE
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
        0 5px 12px rgba(239,68,68,0.22);
}


/* =========================================================
   INFORMATION SECTION
========================================================= */

.info-grid {
    display: grid;

    grid-template-columns:
        1.4fr 1fr;

    gap: 16px;
}

.info-card {
    background: white;

    border: 1px solid #e7ebf2;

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

    border: 1px solid #edf0f5;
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

    border-top: 1px solid #e5e9f0;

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
   RESPONSIVE - 1050px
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
   RESPONSIVE - 800px
========================================================= */

@media (max-width: 800px) {

    .header {
        height: auto;

        padding: 14px 0;
    }

    .header-inner {
        width: min(
            100% - 28px,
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
   RESPONSIVE - 600px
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
   RESPONSIVE - 400px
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


/* =========================================================
   PREMIUM VISUAL POLISH
   Keeps existing PHP logic, links and dashboard features.
========================================================= */
:root {
    --brand: #315efb;
    --brand-dark: #2448d8;
    --ink: #172338;
    --muted: #748198;
    --line: #e4eaf3;
    --surface: #ffffff;
}
body {
    background:
        radial-gradient(ellipse at 8% 0%, rgba(49,94,251,.055), transparent 28%),
        #f5f7fb;
    color: var(--ink);
}
.header {
    background: rgba(255,255,255,.94);
    box-shadow: 0 3px 18px rgba(25,42,80,.035);
}
.logo-icon {
    border-radius: 14px;
    box-shadow: 0 8px 20px rgba(49,94,251,.22);
}
.nav a {
    font-size: 12px;
    padding: 10px 13px;
}
.main {
    padding-top: 30px;
}
.hero {
    min-height: 270px;
    padding: 42px 46px;
    border: 1px solid rgba(255,255,255,.18);
    background:
        radial-gradient(circle at 82% 18%, rgba(255,255,255,.19), transparent 25%),
        radial-gradient(circle at 72% 110%, rgba(255,255,255,.11), transparent 24%),
        linear-gradient(118deg, #2148c8 0%, #4148dc 52%, #7044df 100%);
    box-shadow: 0 20px 48px rgba(54,75,190,.19);
}
.hero-title {
    letter-spacing: -.8px;
    font-size: clamp(29px, 3vw, 37px);
}
.hero-description {
    font-size: 13px;
    max-width: 560px;
}
.hero-label {
    background: rgba(255,255,255,.15);
    backdrop-filter: blur(8px);
}
.hero-button {
    min-height: 46px;
    border-radius: 12px;
}
.hero-button.secondary {
    background: rgba(255,255,255,.12);
}
.section {
    margin-top: 38px;
}
.section-title {
    letter-spacing: -.35px;
    font-size: 20px;
}
.section-description {
    font-size: 12px;
}
.stats-grid, .services-grid, .info-grid {
    gap: 18px;
}
.stat-card, .service-card, .info-card {
    border-color: var(--line);
    box-shadow: 0 3px 12px rgba(22,40,75,.025);
}
.stat-card {
    min-height: 96px;
    padding: 21px;
    border-radius: 18px;
}
.stat-icon {
    border-radius: 15px;
}
.stat-number {
    letter-spacing: -.7px;
    font-size: 28px;
}
.stat-label {
    font-size: 11px;
    line-height: 1.4;
}
.service-card {
    min-height: 195px;
    padding: 23px;
    border-radius: 18px;
}
.service-card::after {
    background: linear-gradient(135deg, #f3f6ff, #f8f9ff);
}
.service-icon {
    width: 48px;
    height: 48px;
    border-radius: 15px;
    box-shadow: inset 0 0 0 1px rgba(49,94,251,.035);
}
.service-title {
    font-size: 15px;
    letter-spacing: -.2px;
}
.service-description {
    color: #77839a;
    font-size: 11px;
    line-height: 1.7;
}
.service-button {
    font-size: 11px;
}
.info-card {
    border-radius: 18px;
    padding: 25px;
}
.info-card h3 {
    font-size: 15px;
}
.info-card p {
    color: #77839a;
    font-size: 11px;
}
.step {
    border-radius: 13px;
    transition: transform .2s ease, border-color .2s ease;
}
.step:hover {
    transform: translateY(-2px);
    border-color: #dbe4ff;
}
.footer {
    margin-top: 50px;
    padding-top: 25px;
}
@media (max-width: 800px) {
    .hero { padding: 32px; }
}
@media (max-width: 600px) {
    .main { padding-top: 20px; }
    .hero { padding: 27px 22px; }
    .section { margin-top: 29px; }
    .service-card { min-height: 175px; }
}


/* ===== UPDATED PROFESSIONAL DASHBOARD DESIGN ===== */
:root {
    --brand: #315efb;
    --brand-deep: #2446c8;
    --ink: #17243b;
    --muted: #697891;
    --line: #e2e8f2;
}
body {
    background:
        radial-gradient(ellipse at 8% 0%, rgba(49,94,251,.075), transparent 30%),
        #f4f7fc;
    color: var(--ink);
}
.header {
    background: rgba(255,255,255,.97);
    box-shadow: 0 4px 24px rgba(24,39,75,.055);
}
.header-inner {
    width: min(1440px, calc(100% - 64px));
}
.main {
    width: min(1440px, calc(100% - 64px));
    padding-top: 36px;
}
.hero {
    min-height: 290px;
    padding: 48px 54px;
    border: 1px solid rgba(255,255,255,.24);
    border-radius: 26px;
    background:
        radial-gradient(circle at 84% 18%, rgba(255,255,255,.22), transparent 23%),
        radial-gradient(circle at 72% 110%, rgba(255,255,255,.12), transparent 20%),
        linear-gradient(118deg, #2148c8 0%, #4148dc 53%, #7444df 100%);
    box-shadow: 0 22px 52px rgba(47,68,176,.20);
}
.hero-title {
    font-size: clamp(32px, 3vw, 42px);
    letter-spacing: -1.1px;
}
.hero-description {
    max-width: 640px;
    font-size: 14px;
}
.hero-label {
    padding: 8px 14px;
    background: rgba(255,255,255,.16);
}
.hero-button {
    padding: 15px 19px;
    border-radius: 12px;
    font-size: 13px;
}
.section {
    margin-top: 42px;
}
.section-title {
    font-size: 22px;
    letter-spacing: -.45px;
}
.section-description {
    font-size: 12px;
    color: #7c899e;
}
.stats-grid {
    gap: 20px;
}
.stat-card {
    min-height: 108px;
    padding: 23px;
    border: 1px solid var(--line);
    border-radius: 19px;
    box-shadow: 0 4px 14px rgba(24,39,75,.035);
}
.stat-card:hover {
    transform: translateY(-4px);
    border-color: #cdd9ff;
    box-shadow: 0 15px 30px rgba(35,62,130,.09);
}
.stat-icon {
    width: 54px;
    height: 54px;
    border-radius: 16px;
    font-size: 23px;
}
.stat-number {
    font-size: 29px;
}
.stat-label {
    font-size: 11px;
    color: #75829a;
}
.services-grid {
    gap: 20px;
}
.service-card {
    min-height: 205px;
    padding: 25px;
    border: 1px solid var(--line);
    border-radius: 19px;
    box-shadow: 0 4px 14px rgba(24,39,75,.03);
}
.service-card:hover {
    transform: translateY(-5px);
    border-color: #cdd9ff;
    box-shadow: 0 17px 34px rgba(35,62,130,.095);
}
.service-card::after {
    background: linear-gradient(135deg, #f0f4ff, #fafbff);
}
.service-icon {
    width: 51px;
    height: 51px;
    border-radius: 16px;
    font-size: 23px;
}
.service-title {
    font-size: 15px;
    letter-spacing: -.2px;
}
.service-description {
    max-width: 330px;
    font-size: 11.5px;
    line-height: 1.75;
    color: #748198;
}
.service-button {
    font-size: 11.5px;
}
.info-grid {
    gap: 20px;
}
.info-card {
    padding: 27px;
    border: 1px solid var(--line);
    border-radius: 19px;
    box-shadow: 0 4px 14px rgba(24,39,75,.03);
}
.info-card h3 {
    font-size: 16px;
}
.info-card p {
    font-size: 12px;
    color: #748198;
}
.step {
    padding: 16px;
    border-radius: 14px;
    transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease;
}
.step:hover {
    transform: translateY(-3px);
    border-color: #cdd9ff;
    box-shadow: 0 8px 18px rgba(35,62,130,.06);
}
.step-title {
    font-size: 11px;
}
.step-text {
    font-size: 10px;
}
.footer {
    margin-top: 52px;
}
@media (max-width: 800px) {
    .header-inner { width: calc(100% - 28px); }
    .main { width: calc(100% - 28px); }
    .hero { padding: 32px 26px; }
}
@media (max-width: 600px) {
    .main { padding-top: 20px; }
    .hero { padding: 27px 22px; }
    .section { margin-top: 30px; }
    .stat-card { padding: 18px; }
    .service-card { min-height: 180px; padding: 21px; }
}


/* =========================================================
   FINAL DASHBOARD REDESIGN — stronger visual hierarchy
   PHP, database queries, session checks and links unchanged.
========================================================= */
:root {
    --brand: #365cf5;
    --brand-2: #7447e8;
    --ink: #17233b;
    --muted: #6f7d95;
    --line: #e5eaf4;
}
body {
    background:
        radial-gradient(ellipse at 8% 0%, rgba(83,111,255,.10), transparent 32%),
        radial-gradient(ellipse at 96% 20%, rgba(126,79,232,.07), transparent 25%),
        #f4f7fd;
    color: var(--ink);
}
.header {
    height: 78px;
    background: rgba(255,255,255,.92);
    border-bottom: 1px solid rgba(226,232,244,.9);
    box-shadow: 0 8px 30px rgba(30,48,90,.045);
}
.header-inner, .main {
    width: min(1440px, calc(100% - 72px));
}
.logo { font-size: 20px; letter-spacing: -.55px; }
.logo-icon {
    width: 44px; height: 44px; border-radius: 15px;
    background: linear-gradient(145deg, #4268ff, #7846e9);
    box-shadow: 0 9px 22px rgba(65,91,230,.28);
}
.nav { gap: 6px; }
.nav a { font-size: 12px; padding: 11px 14px; border-radius: 11px; }
.nav a.active { background: linear-gradient(135deg,#eef2ff,#f2edff); }
.main { padding-top: 38px; padding-bottom: 72px; }
.hero {
    min-height: 300px;
    padding: 48px 56px;
    border-radius: 28px;
    border: 1px solid rgba(255,255,255,.28);
    background:
        radial-gradient(circle at 88% 16%, rgba(255,255,255,.23), transparent 22%),
        radial-gradient(circle at 76% 115%, rgba(255,255,255,.15), transparent 23%),
        linear-gradient(115deg,#2148c8 0%,#4149dc 52%,#7944e4 100%);
    box-shadow: 0 24px 55px rgba(54,75,190,.22);
}
.hero::before { width: 300px; height: 300px; right: -90px; top: -145px; }
.hero::after { width: 210px; height: 210px; right: 220px; bottom: -140px; }
.hero-label {
    padding: 8px 14px; margin-bottom: 19px; font-size: 11px;
    border-color: rgba(255,255,255,.24); background: rgba(255,255,255,.14);
}
.hero-title { font-size: clamp(34px,3.1vw,44px); letter-spacing: -1.3px; margin-bottom: 14px; }
.hero-description { font-size: 14px; line-height: 1.8; max-width: 620px; }
.hero-actions { min-width: 205px; gap: 12px; }
.hero-button { min-height: 49px; padding: 15px 18px; border-radius: 13px; font-size: 12px; }
.hero-button.secondary { border-color: rgba(255,255,255,.32); }
.section { margin-top: 42px; }
.section-header { margin-bottom: 19px; }
.section-title { font-size: 22px; letter-spacing: -.55px; }
.section-description { font-size: 12px; color: #8290a7; }
.stats-grid, .services-grid, .info-grid { gap: 20px; }
.stat-card {
    min-height: 112px; padding: 24px; gap: 16px;
    border: 1px solid #e2e8f4; border-radius: 20px;
    box-shadow: 0 5px 18px rgba(26,43,83,.045);
    transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
}
.stat-card:hover {
    transform: translateY(-5px); border-color: #cbd7ff;
    box-shadow: 0 17px 34px rgba(35,62,130,.11);
}
.stat-icon { width: 56px; height: 56px; border-radius: 17px; font-size: 24px; }
.stat-number { font-size: 31px; letter-spacing: -1px; }
.stat-label { margin-top: 7px; font-size: 11px; color: #77849b; }
.service-card {
    min-height: 218px; padding: 27px; border-radius: 20px;
    border: 1px solid #e2e8f4; background: rgba(255,255,255,.96);
    box-shadow: 0 5px 18px rgba(26,43,83,.035);
    transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
}
.service-card:hover {
    transform: translateY(-6px); border-color: #cbd7ff;
    box-shadow: 0 18px 36px rgba(35,62,130,.10);
}
.service-card::after { width: 120px; height: 120px; right: -67px; bottom: -67px; background: linear-gradient(135deg,#edf2ff,#f8f9ff); }
.service-icon {
    width: 53px; height: 53px; border-radius: 17px; margin-bottom: 18px;
    font-size: 24px; box-shadow: inset 0 0 0 1px rgba(49,94,251,.045);
}
.service-title { font-size: 15px; margin-bottom: 9px; letter-spacing: -.25px; }
.service-description { max-width: 340px; font-size: 12px; line-height: 1.75; color: #78869d; margin-bottom: 17px; }
.service-button { font-size: 12px; }
.info-card {
    padding: 28px; border: 1px solid #e2e8f4; border-radius: 20px;
    box-shadow: 0 5px 18px rgba(26,43,83,.035);
}
.info-card h3 { font-size: 17px; letter-spacing: -.3px; }
.info-card p { font-size: 12px; color: #78869d; }
.steps { gap: 13px; }
.step { padding: 16px; border-radius: 14px; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease; }
.step:hover { transform: translateY(-3px); border-color: #ccd8ff; box-shadow: 0 9px 20px rgba(35,62,130,.07); }
.step-number { width: 30px; height: 30px; border-radius: 10px; font-size: 11px; }
.step-title { font-size: 11px; }
.step-text { font-size: 10px; }
.footer { margin-top: 56px; padding-top: 27px; }
@media (min-width: 1500px) {
    .stats-grid, .services-grid, .info-grid { gap: 22px; }
    .service-card { min-height: 225px; }
}
@media (max-width: 1050px) {
    .header-inner, .main { width: calc(100% - 40px); }
}
@media (max-width: 800px) {
    .header-inner, .main { width: calc(100% - 32px); }
    .hero { padding: 34px 30px; }
    .hero-title { font-size: 32px; }
}
@media (max-width: 600px) {
    .header { height: auto; padding: 12px 0; }
    .main { padding-top: 22px; }
    .hero { padding: 28px 22px; border-radius: 21px; }
    .hero-title { font-size: 26px; }
    .section { margin-top: 30px; }
    .stat-card { min-height: 94px; }
    .service-card { min-height: 185px; padding: 22px; }
    .info-card { padding: 21px; }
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

        <a href="student_dashboard.php" class="logo">

            <div class="logo-icon">
                🏠
            </div>

            Smart <span>Roommate</span>

        </a>


       
<!-- NAVIGATION -->

<nav class="nav">

  

    <a
        href="index.php"
        class="active"
    >
        Home
    </a>
    
    <a href="find_accommodation.php">
        Accommodation
    </a>

    <a href="find_roommate.php">
        Roommates
    </a>

    <a href="my_favorites.php">
        Favorites
    </a>

    <a href="profile.php">
        Profile
    </a>

</nav>



        <!-- USER AREA -->

        <div class="user-area">

            <div class="user-info">

                <div class="user-avatar">

                    <?php if (!empty($profile_image)): ?>

                        <img
                            src="<?= htmlspecialchars($profile_image) ?>"
                            alt="Profile"
                        >

                    <?php else: ?>

                        <?= strtoupper(substr($user_name, 0, 1)) ?>

                    <?php endif; ?>

                </div>


                <div class="user-text">

                    <div class="user-name">

                        <?= htmlspecialchars($user_name) ?>

                    </div>

                    <div class="user-role">
                        Student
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

                ✨ Student Dashboard

            </div>


            <h1 class="hero-title">

                Welcome,
                <span>
                    <?= htmlspecialchars($user_name) ?>
                </span>

            </h1>


            <p class="hero-description">

                Find a comfortable place to stay,
                discover compatible roommates and
                manage all your accommodation
                activities from one simple dashboard.

            </p>

        </div>


        <div class="hero-actions">

            <a
                href="find_accommodation.php"
                class="hero-button"
            >

                🔎

                Find Accommodation

            </a>


            <a
                href="find_roommate.php"
                class="hero-button secondary"
            >

                🤝

                Find Roommate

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
                    Your Overview
                </h2>

                <p class="section-description">
                    Quick summary of your activity
                </p>

            </div>

        </div>


        <div class="stats-grid">


            <!-- AVAILABLE PROPERTIES -->

            <div class="stat-card">

                <div class="stat-icon blue">
                    🏠
                </div>

                <div>

                    <div class="stat-number">
                        <?= $listing_count ?>
                    </div>

                    <div class="stat-label">
                        Available Properties
                    </div>

                </div>

            </div>


            <!-- FAVORITES -->

            <div class="stat-card">

                <div class="stat-icon purple">
                    ❤️
                </div>

                <div>

                    <div class="stat-number">
                        <?= $favorite_count ?>
                    </div>

                    <div class="stat-label">
                        My Favorites
                    </div>

                </div>

            </div>


            <!-- REQUESTS -->

            <div class="stat-card">

                <div class="stat-icon green">
                    📩
                </div>

                <div>

                    <div class="stat-number">
                        <?= $request_count ?>
                    </div>

                    <div class="stat-label">
                        My Requests
                    </div>

                </div>

            </div>


            <!-- ROOMMATE REQUESTS -->

            <div class="stat-card">

                <div class="stat-icon orange">
                    🤝
                </div>

                <div>

                    <div class="stat-number">
                        <?= $roommate_received_count ?>
                    </div>

                    <div class="stat-label">
                        Pending Roommate Requests
                    </div>

                </div>

            </div>


        </div>

    </section>



    <!-- =====================================================
         STUDENT SERVICES
    ===================================================== -->

    <section class="section">


        <div class="section-header">

            <div>

                <h2 class="section-title">
                    Student Services
                </h2>

                <p class="section-description">
                    Everything you need to find and manage your stay
                </p>

            </div>

        </div>


        <div class="services-grid">


            <!-- FIND ACCOMMODATION -->

            <div class="service-card">

                <div class="service-icon blue">
                    🏠
                </div>

                <h3 class="service-title">
                    Find Accommodation
                </h3>

                <p class="service-description">

                    Search for PGs, flats and
                    available accommodation based
                    on your requirements.

                </p>

                <a
                    href="find_accommodation.php"
                    class="service-button"
                >

                    Explore Properties

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- FIND ROOMMATE -->

            <div class="service-card">

                <div class="service-icon purple">
                    🤝
                </div>

                <h3 class="service-title">
                    Find Roommate
                </h3>

                <p class="service-description">

                    Find compatible roommates
                    based on location, budget,
                    food and lifestyle preferences.

                </p>

                <a
                    href="find_roommate.php"
                    class="service-button"
                >

                    Find Roommate

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- MY PROFILE -->

            <div class="service-card">

                <div class="service-icon green">
                    👤
                </div>

                <h3 class="service-title">
                    My Profile
                </h3>

                <p class="service-description">

                    Manage your personal information,
                    profile photo and student details.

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



            <!-- PREFERENCES -->

            <div class="service-card">

                <div class="service-icon orange">
                    ⚙️
                </div>

                <h3 class="service-title">
                    My Preferences
                </h3>

                <p class="service-description">

                    Set your budget, location,
                    food preference and lifestyle
                    requirements.

                </p>

                <a
                    href="preferences.php"
                    class="service-button"
                >

                    Set Preferences

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- FAVORITES -->

            <div class="service-card">

                <div class="service-icon red">
                    ❤️
                </div>

                <h3 class="service-title">
                    My Favorites
                </h3>

                <p class="service-description">

                    View properties and roommate
                    listings you have saved for
                    later.

                </p>

                <a
                    href="my_favorites.php"
                    class="service-button"
                >

                    View Favorites

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- MY REQUESTS -->

            <div class="service-card">

                <div class="service-icon cyan">
                    📩
                </div>

                <h3 class="service-title">
                    My Requests
                </h3>

                <p class="service-description">

                    Track your accommodation
                    and property requests
                    in one place.

                </p>

                <a
                    href="my_requests.php"
                    class="service-button"
                >

                    View Requests

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>



            <!-- ROOMMATE REQUESTS -->

            <div class="service-card">

                <div class="service-icon purple">
                    🤝
                </div>

                <h3 class="service-title">

                    Roommate Requests

                    <?php if ($roommate_received_count > 0): ?>

                        <span class="request-badge">

                            <?= $roommate_received_count ?>

                        </span>

                    <?php endif; ?>

                </h3>


                <p class="service-description">

                    View roommate requests you
                    have sent or received and
                    accept or reject requests.

                </p>


                <a
                    href="roommate_requests.php"
                    class="service-button"
                >

                    View Roommate Requests

                    <span class="arrow">
                        →
                    </span>

                </a>

            </div>


        </div>

    </section>



    <!-- =====================================================
         HOW IT WORKS
    ===================================================== -->

    <section class="section">


        <div class="section-header">

            <div>

                <h2 class="section-title">
                    How Smart Roommate Finder Works
                </h2>

                <p class="section-description">
                    Find your ideal accommodation in a few simple steps
                </p>

            </div>

        </div>


        <div class="info-grid">


            <!-- LEFT -->

            <div class="info-card">

                <h3>
                    Find a place that fits you
                </h3>

                <p>

                    Browse available PGs, flats and
                    roommate opportunities. Use your
                    preferences to make your search
                    easier and more relevant.

                </p>


                <div class="steps">


                    <div class="step">

                        <div class="step-number">
                            01
                        </div>

                        <div class="step-title">
                            Set Preferences
                        </div>

                        <div class="step-text">

                            Add your budget,
                            location and lifestyle
                            preferences.

                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            02
                        </div>

                        <div class="step-title">
                            Explore
                        </div>

                        <div class="step-text">

                            Search properties and
                            compatible roommates.

                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            03
                        </div>

                        <div class="step-title">
                            Connect
                        </div>

                        <div class="step-text">

                            Send requests and
                            connect with the right
                            people.

                        </div>

                    </div>


                </div>

            </div>


            <!-- RIGHT -->

            <div class="info-card">

                <h3>
                    Your activity
                </h3>

                <p>

                    Keep your profile and preferences
                    updated so that you can get better
                    accommodation and roommate matches.

                </p>


                <div class="steps">


                    <div class="step">

                        <div class="step-number">
                            <?= $favorite_count ?>
                        </div>

                        <div class="step-title">
                            Favorites
                        </div>

                        <div class="step-text">
                            Saved properties.
                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            <?= $request_count ?>
                        </div>

                        <div class="step-title">
                            Requests
                        </div>

                        <div class="step-text">
                            Accommodation requests.
                        </div>

                    </div>


                    <div class="step">

                        <div class="step-number">
                            <?= $roommate_received_count ?>
                        </div>

                        <div class="step-title">
                            Roommates
                        </div>

                        <div class="step-text">
                            Pending roommate requests.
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

            Find your place. Find your people.

        </div>

        <div class="footer-text">

            Student Dashboard

        </div>

    </footer>


</main>


</body>

</html>