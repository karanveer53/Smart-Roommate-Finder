<?php

session_start();

require_once "config/database.php";
require_once "matching/roommate_matcher.php";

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

/* =========================================================
   GET CURRENT STUDENT PREFERENCES
========================================================= */

$stmt = $pdo->prepare("
    SELECT *
    FROM preferences
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$user_id]);

$my_preferences = $stmt->fetch();

$matches = [];

/* =========================================================
   CHECK WHETHER PREFERENCES EXIST
========================================================= */

if ($my_preferences) {

    /* =====================================================
       GET OTHER STUDENTS
    ===================================================== */

    $stmt = $pdo->prepare("
        SELECT
            u.id,
            u.name,
            u.email,

            p.phone,
            p.gender,
            p.college,
            p.course,
            p.year_of_study,
            p.bio,
            p.profile_image,

            pref.preferred_location,
            pref.min_budget,
            pref.max_budget,
            pref.food_preference,
            pref.lifestyle,
            pref.accommodation_type

        FROM users u

        INNER JOIN preferences pref
            ON u.id = pref.user_id

        LEFT JOIN profiles p
            ON u.id = p.user_id

        WHERE
            u.role = 'student'
            AND u.status = 'active'
            AND u.id != ?

        ORDER BY u.name ASC
    ");

    $stmt->execute([$user_id]);

    $students = $stmt->fetchAll();

    /* =====================================================
       CALCULATE MATCHES
    ===================================================== */

    foreach ($students as $student) {

        $score = calculateRoommateCompatibility(
            $my_preferences,
            $student
        );

        $student["compatibility_score"] =
            $score["compatibility_score"];

        $student["location_score"] =
            $score["location_score"];

        $student["budget_score"] =
            $score["budget_score"];

        $student["food_score"] =
            $score["food_score"];

        $student["lifestyle_score"] =
            $score["lifestyle_score"];

        $student["accommodation_score"] =
            $score["accommodation_score"];

        $matches[] = $student;
    }

    /* =====================================================
       SORT BY HIGHEST COMPATIBILITY
    ===================================================== */

    usort(
        $matches,
        function ($a, $b) {

            return
                $b["compatibility_score"]
                <=>
                $a["compatibility_score"];

        }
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
        Find Roommate - Smart Roommate Finder
    </title>

    <style>

        /* =================================================
           GLOBAL
        ================================================= */

        * {
            box-sizing: border-box;
        }

        html,
        body {
            margin: 0;
            padding: 0;
            width: 100%;
            max-width: 100%;
            overflow-x: hidden;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            color: #1f2937;
        }

        a {
            text-decoration: none;
        }

        /* =================================================
           NAVBAR
        ================================================= */

        .navbar {
            width: 100%;
            background: #2563eb;
            color: white;
            padding: 18px 40px;

            display: flex;
            justify-content: space-between;
            align-items: center;

            gap: 20px;
        }

        .brand {
            font-size: 21px;
            font-weight: bold;
            white-space: nowrap;
        }

        .nav-links {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }

        .nav-links a {
            color: white;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
        }

        .nav-links a:hover {
            text-decoration: underline;
        }

        /* =================================================
           CONTAINER
        ================================================= */

        .container {
            width: 100%;
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 20px;
        }

        h1 {
            margin-top: 0;
            margin-bottom: 8px;
            font-size: 36px;
            color: #111827;
        }

        .subtitle {
            color: #6b7280;
            margin-bottom: 30px;
            font-size: 16px;
        }

        /* =================================================
           NOTICE
        ================================================= */

        .notice {
            background: #fff7ed;
            border: 1px solid #fed7aa;
            color: #9a3412;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        .notice a {
            display: inline-block;
            margin-top: 12px;
            padding: 10px 16px;
            background: #2563eb;
            color: white;
            text-decoration: none;
            border-radius: 6px;
        }

        .notice a:hover {
            background: #1d4ed8;
        }

        /* =================================================
           MATCH GRID
        ================================================= */

        .matches {
            width: 100%;
            max-width: 100%;

            display: grid;

            grid-template-columns:
                repeat(2, minmax(0, 1fr));

            gap: 22px;
        }

        /* =================================================
           MATCH CARD
        ================================================= */

        .match-card {
            width: 100%;
            min-width: 0;
            max-width: 100%;

            background: white;
            border-radius: 14px;
            padding: 25px;

            box-shadow:
                0 5px 20px rgba(0, 0, 0, 0.06);

            overflow: hidden;
        }

        /* =================================================
           MATCH HEADER
        ================================================= */

        .match-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 20px;

            min-width: 0;
        }

        .profile-photo {
            width: 65px;
            height: 65px;

            min-width: 65px;
            max-width: 65px;

            border-radius: 50%;
            object-fit: cover;
            background: #e5e7eb;
        }

        .profile-placeholder {
            width: 65px;
            height: 65px;

            min-width: 65px;

            border-radius: 50%;
            background: #dbeafe;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 30px;
        }

        .match-header > div:last-child {
            min-width: 0;
        }

        .match-name {
            font-size: 20px;
            font-weight: bold;

            overflow-wrap: anywhere;
            word-break: break-word;
        }

        .match-college {
            color: #6b7280;
            font-size: 14px;
            margin-top: 5px;

            overflow-wrap: anywhere;
            word-break: break-word;
        }

        /* =================================================
           SCORE
        ================================================= */

        .score-box {
            width: 100%;

            background: #eff6ff;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;

            text-align: center;
        }

        .score-number {
            font-size: 32px;
            font-weight: bold;
            color: #2563eb;
        }

        .score-label {
            color: #6b7280;
            font-size: 13px;
        }

        /* =================================================
           DETAILS
        ================================================= */

        .details {
            width: 100%;

            display: grid;

            grid-template-columns:
                repeat(2, minmax(0, 1fr));

            gap: 12px;
            margin-bottom: 20px;
        }

        .detail {
            min-width: 0;

            background: #f9fafb;
            padding: 12px;
            border-radius: 8px;

            overflow: hidden;
        }

        .detail-title {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 4px;
        }

        .detail-value {
            font-weight: bold;
            font-size: 14px;

            overflow-wrap: anywhere;
            word-break: break-word;
        }

        /* =================================================
           MATCH BREAKDOWN
        ================================================= */

        .breakdown {
            border-top: 1px solid #e5e7eb;
            padding-top: 18px;
            margin-top: 10px;

            width: 100%;
        }

        .breakdown-title {
            font-weight: bold;
            margin-bottom: 12px;
        }

        .score-row {
            display: flex;
            justify-content: space-between;
            align-items: center;

            gap: 10px;

            margin-bottom: 8px;
            font-size: 13px;
        }

        .score-row span {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .score-row strong {
            flex-shrink: 0;
        }

        /* =================================================
           BUTTON
        ================================================= */

        .button {
            display: inline-block;

            width: 100%;

            text-align: center;

            padding: 11px;

            background: #2563eb;
            color: white;

            text-decoration: none;
            border-radius: 7px;

            margin-top: 15px;

            font-weight: bold;

            transition: background 0.2s ease;
        }

        .button:hover {
            background: #1d4ed8;
        }

        /* =================================================
           EMPTY
        ================================================= */

        .empty {
            background: white;
            padding: 35px;
            border-radius: 12px;
            text-align: center;
            color: #6b7280;
        }

        /* =================================================
           TABLET
        ================================================= */

        @media (max-width: 900px) {

            .container {
                max-width: 100%;
                padding-left: 20px;
                padding-right: 20px;
            }

            .matches {
                grid-template-columns: 1fr;
            }

            .match-card {
                width: 100%;
            }

        }

        /* =================================================
           MOBILE
        ================================================= */

        @media (max-width: 600px) {

            .navbar {
                padding: 15px;
                flex-direction: column;
                align-items: center;
                text-align: center;
            }

            .brand {
                font-size: 19px;
            }

            .nav-links {
                justify-content: center;
                gap: 12px;
            }

            .container {
                width: 100%;
                max-width: 100%;
                margin: 25px auto;
                padding-left: 15px;
                padding-right: 15px;
            }

            h1 {
                font-size: 30px;
            }

            .subtitle {
                font-size: 14px;
            }

            .matches {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .match-card {
                padding: 18px;
                width: 100%;
            }

            .match-header {
                gap: 12px;
            }

            .profile-photo,
            .profile-placeholder {
                width: 58px;
                height: 58px;
                min-width: 58px;
            }

            .match-name {
                font-size: 18px;
            }

            .details {
                grid-template-columns: 1fr;
            }

            .score-number {
                font-size: 28px;
            }

            .score-row {
                font-size: 12px;
            }

        }


        /* ===== Modern roommate matching refresh ===== */
        :root {
            --brand: #315efb;
            --brand-dark: #2446c8;
            --ink: #18243b;
            --muted: #748198;
            --line: #e3eaf5;
        }
        body {
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            background:
                radial-gradient(ellipse at 8% 0%, rgba(49,94,251,.08), transparent 31%),
                #f4f7fc;
            color: var(--ink);
        }
        .navbar {
            padding: 17px clamp(20px, 5vw, 76px);
            background: rgba(255,255,255,.96);
            color: var(--ink);
            border-bottom: 1px solid #e8edf6;
            box-shadow: 0 4px 22px rgba(25,42,80,.045);
        }
        .brand { color: var(--ink); font-size: 19px; letter-spacing: -.3px; }
        .nav-links { gap: 8px; align-items: center; }
        .nav-links a {
            color: #5c6b83;
            padding: 10px 13px;
            border-radius: 10px;
            font-size: 13px;
            transition: .2s ease;
        }
        .nav-links a:hover { background: #eef3ff; color: var(--brand); text-decoration: none; }
        .container { max-width: 1320px; margin: 34px auto 70px; padding: 0 28px; }
        .page-hero {
            position: relative;
            min-height: 245px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            padding: 36px 46px;
            border-radius: 26px;
            color: #fff;
            background: linear-gradient(115deg, #2148c8 0%, #4148dc 54%, #7845df 100%);
            box-shadow: 0 22px 50px rgba(49,75,190,.19);
        }
        .page-hero::before, .page-hero::after {
            content: "";
            position: absolute;
            border-radius: 50%;
            background: rgba(255,255,255,.075);
            pointer-events: none;
        }
        .page-hero::before { width: 280px; height: 280px; right: -70px; top: -150px; }
        .page-hero::after { width: 180px; height: 180px; right: 260px; bottom: -125px; }
        .hero-copy { position: relative; z-index: 2; max-width: 690px; }
        .eyebrow {
            display: inline-flex; padding: 7px 12px; margin-bottom: 15px;
            border: 1px solid rgba(255,255,255,.22); border-radius: 30px;
            background: rgba(255,255,255,.13); color: #fff;
            font-size: 11px; font-weight: 800; letter-spacing: .8px;
        }
        .page-hero h1 { color: #fff; font-size: clamp(30px, 3.4vw, 43px); line-height: 1.13; letter-spacing: -1.1px; margin: 0 0 12px; }
        .page-hero .subtitle { color: rgba(255,255,255,.84); max-width: 600px; margin: 0; font-size: 14px; line-height: 1.75; }
        .hero-art { position: relative; z-index: 1; width: 250px; height: 175px; flex: 0 0 250px; }
        .hero-emoji {
            position: absolute; left: 76px; top: 28px; width: 100px; height: 100px;
            display: grid; place-items: center; border-radius: 30px;
            background: rgba(255,255,255,.16); border: 1px solid rgba(255,255,255,.25);
            box-shadow: 0 15px 30px rgba(20,30,100,.12); font-size: 48px;
            transform: rotate(-7deg);
        }
        .hero-orbit { position: absolute; border: 1px solid rgba(255,255,255,.2); border-radius: 50%; }
        .orbit-one { width: 170px; height: 170px; left: 40px; top: -8px; }
        .orbit-two { width: 220px; height: 220px; left: 15px; top: -32px; }
        .floating-chip {
            position: absolute; background: #fff; color: #34415b; border-radius: 10px;
            padding: 9px 12px; font-size: 11px; font-weight: 800;
            box-shadow: 0 8px 24px rgba(20,30,80,.15); white-space: nowrap;
        }
        .chip-top { top: 8px; right: -4px; }
        .chip-bottom { bottom: 3px; left: 0; }
        .section-heading { display: flex; justify-content: space-between; align-items: end; gap: 16px; margin: 34px 0 18px; }
        .section-heading h2 { margin: 0; font-size: 23px; letter-spacing: -.5px; color: var(--ink); }
        .section-heading p { color: var(--muted); font-size: 13px; margin: 7px 0 0; }
        .edit-preferences {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            background: #fff; border: 1px solid var(--line); color: var(--brand);
            padding: 11px 15px; border-radius: 11px; font-size: 12px; font-weight: 800;
            box-shadow: 0 3px 12px rgba(22,40,75,.03); white-space: nowrap;
        }
        .edit-preferences:hover { background: #eef3ff; }
        .matches { grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
        .match-card {
            padding: 23px; border: 1px solid var(--line); border-radius: 20px;
            box-shadow: 0 5px 18px rgba(24,39,75,.045);
            transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
        }
        .match-card:hover { transform: translateY(-5px); border-color: #cbd8ff; box-shadow: 0 18px 38px rgba(35,62,130,.11); }
        .match-header { gap: 13px; margin-bottom: 17px; }
        .profile-photo, .profile-placeholder {
            width: 62px; height: 62px; min-width: 62px; max-width: 62px;
            border: 3px solid #f0f4ff; box-shadow: 0 0 0 1px #dfe7fb;
        }
        .profile-placeholder { background: linear-gradient(135deg,#e7efff,#f0eaff); }
        .match-name { font-size: 17px; color: #202c42; }
        .match-college { font-size: 12px; }
        .score-box {
            position: relative; overflow: hidden; padding: 17px 14px 15px;
            background: linear-gradient(135deg,#eef4ff,#f5f1ff); border: 1px solid #e3eaff;
            border-radius: 14px; margin-bottom: 16px;
        }
        .score-number { font-size: 31px; letter-spacing: -1px; color: var(--brand); }
        .score-label { font-size: 11px; margin-top: 3px; }
        .details { gap: 9px; margin-bottom: 17px; }
        .detail { background: #f7f9fd; border: 1px solid #eef2f8; padding: 12px; border-radius: 11px; }
        .detail-title { font-size: 10px; text-transform: uppercase; letter-spacing: .45px; color: #8290a5; }
        .detail-value { font-size: 12px; color: #26354e; }
        .breakdown { border-top-color: #e9edf5; padding-top: 16px; }
        .breakdown-title { font-size: 13px; color: #25334b; margin-bottom: 13px; }
        .score-row { font-size: 11px; color: #65738b; margin-bottom: 10px; }
        .score-row strong { color: #3349bf; font-size: 11px; }
        .button {
            margin-top: 13px; padding: 13px 15px; border-radius: 11px;
            background: linear-gradient(100deg,#315efb,#624be8);
            box-shadow: 0 7px 16px rgba(49,94,251,.18); font-size: 12px;
        }
        .button:hover { background: linear-gradient(100deg,#2448d8,#5137d0); }
        .notice, .empty { border-radius: 18px; box-shadow: 0 8px 24px rgba(24,39,75,.05); }
        @media (max-width: 1100px) {
            .matches { grid-template-columns: repeat(2, minmax(0,1fr)); }
            .hero-art { transform: scale(.88); transform-origin: right center; margin-left: -20px; }
        }
        @media (max-width: 760px) {
            .navbar { padding: 15px 18px; }
            .container { margin-top: 22px; padding: 0 16px; }
            .page-hero { padding: 29px 25px; min-height: auto; }
            .hero-art { display: none; }
            .page-hero h1 { font-size: 31px; }
            .section-heading { align-items: flex-start; flex-direction: column; }
            .matches { grid-template-columns: 1fr; }
        }
        @media (max-width: 480px) {
            .nav-links { gap: 2px; }
            .nav-links a { padding: 8px; font-size: 12px; }
            .page-hero { border-radius: 20px; padding: 26px 21px; }
            .page-hero h1 { font-size: 27px; }
            .match-card { padding: 18px; }
            .details { grid-template-columns: repeat(2,minmax(0,1fr)); }
        }

    </style>

</head>

<body>

<!-- =====================================================
     NAVBAR
===================================================== -->

<div class="navbar">

    <div class="brand">
        🏠 Smart Roommate Finder
    </div>

    <div class="nav-links">

        <a href="index.php">
            Home
        </a>

        <a href="preferences.php">
            Preferences
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>


<!-- =====================================================
     MAIN
===================================================== -->

<div class="container">

    <section class="page-hero">
        <div class="hero-copy">
            <span class="eyebrow">🤝 SMART MATCHING</span>
            <h1>Find your ideal roommate</h1>
            <p class="subtitle">
                Discover students who share your budget, location and lifestyle.
                Your best match could be one click away.
            </p>
        </div>
        <div class="hero-art" aria-hidden="true">
            <div class="hero-orbit orbit-one"></div>
            <div class="hero-orbit orbit-two"></div>
            <div class="hero-emoji">🏡</div>
            <span class="floating-chip chip-top">✨ Better matches</span>
            <span class="floating-chip chip-bottom">💙 Shared lifestyle</span>
        </div>
    </section>

    <div class="section-heading">
        <div>
            <h2>Roommate matches</h2>
            <p>Profiles are ranked by compatibility with your preferences.</p>
        </div>
        <a class="edit-preferences" href="preferences.php">⚙ Edit preferences</a>
    </div>


    <?php if (!$my_preferences): ?>

        <div class="notice">

            <strong>
                Complete your preferences first.
            </strong>

            <br><br>

            We need your location, budget,
            food preference, lifestyle and
            accommodation preference to calculate
            roommate compatibility.

            <br>

            <a href="preferences.php">
                Set My Preferences
            </a>

        </div>


    <?php elseif (empty($matches)): ?>

        <div class="empty">

            <h3>
                No roommate matches available yet.
            </h3>

            <p>
                Other students need to complete
                their preferences before they can
                appear here.
            </p>

        </div>


    <?php else: ?>

        <div class="matches">

            <?php foreach ($matches as $match): ?>

                <div class="match-card">

                    <!-- PROFILE HEADER -->

                    <div class="match-header">

                        <?php if (
                            !empty($match["profile_image"])
                        ): ?>

                            <img
                                src="<?= htmlspecialchars(
                                    $match["profile_image"]
                                ) ?>"
                                class="profile-photo"
                                alt="Profile Photo"
                            >

                        <?php else: ?>

                            <div class="profile-placeholder">
                                👤
                            </div>

                        <?php endif; ?>


                        <div>

                            <div class="match-name">

                                <?= htmlspecialchars(
                                    $match["name"]
                                ) ?>

                            </div>


                            <?php if (
                                !empty($match["college"])
                            ): ?>

                                <div class="match-college">

                                    <?= htmlspecialchars(
                                        $match["college"]
                                    ) ?>

                                </div>

                            <?php endif; ?>

                        </div>

                    </div>


                    <!-- COMPATIBILITY SCORE -->

                    <div class="score-box">

                        <div class="score-number">

                            <?= $match[
                                "compatibility_score"
                            ] ?>%

                        </div>

                        <div class="score-label">
                            Compatibility Score
                        </div>

                    </div>


                    <!-- DETAILS -->

                    <div class="details">

                        <div class="detail">

                            <div class="detail-title">
                                Location
                            </div>

                            <div class="detail-value">

                                <?= htmlspecialchars(
                                    $match[
                                        "preferred_location"
                                    ]
                                ) ?>

                            </div>

                        </div>


                        <div class="detail">

                            <div class="detail-title">
                                Budget
                            </div>

                            <div class="detail-value">

                                ₹<?= htmlspecialchars(
                                    $match["min_budget"]
                                ) ?>

                                -

                                ₹<?= htmlspecialchars(
                                    $match["max_budget"]
                                ) ?>

                            </div>

                        </div>


                        <div class="detail">

                            <div class="detail-title">
                                Food
                            </div>

                            <div class="detail-value">

                                <?= htmlspecialchars(
                                    ucfirst(
                                        str_replace(
                                            "_",
                                            " ",
                                            $match[
                                                "food_preference"
                                            ]
                                        )
                                    )
                                ) ?>

                            </div>

                        </div>


                        <div class="detail">

                            <div class="detail-title">
                                Lifestyle
                            </div>

                            <div class="detail-value">

                                <?= htmlspecialchars(
                                    ucfirst(
                                        $match["lifestyle"]
                                    )
                                ) ?>

                            </div>

                        </div>


                        <div class="detail">

                            <div class="detail-title">
                                Accommodation
                            </div>

                            <div class="detail-value">

                                <?= htmlspecialchars(
                                    ucfirst(
                                        str_replace(
                                            "_",
                                            " ",
                                            $match[
                                                "accommodation_type"
                                            ]
                                        )
                                    )
                                ) ?>

                            </div>

                        </div>


                        <?php if (
                            !empty($match["course"])
                        ): ?>

                            <div class="detail">

                                <div class="detail-title">
                                    Course
                                </div>

                                <div class="detail-value">

                                    <?= htmlspecialchars(
                                        $match["course"]
                                    ) ?>

                                </div>

                            </div>

                        <?php endif; ?>

                    </div>


                    <!-- MATCH BREAKDOWN -->

                    <div class="breakdown">

                        <div class="breakdown-title">
                            Match Breakdown
                        </div>


                        <div class="score-row">

                            <span>
                                Location — 30%
                            </span>

                            <strong>
                                <?= $match[
                                    "location_score"
                                ] ?>%
                            </strong>

                        </div>


                        <div class="score-row">

                            <span>
                                Budget — 25%
                            </span>

                            <strong>
                                <?= $match[
                                    "budget_score"
                                ] ?>%
                            </strong>

                        </div>


                        <div class="score-row">

                            <span>
                                Food — 15%
                            </span>

                            <strong>
                                <?= $match[
                                    "food_score"
                                ] ?>%
                            </strong>

                        </div>


                        <div class="score-row">

                            <span>
                                Lifestyle — 15%
                            </span>

                            <strong>
                                <?= $match[
                                    "lifestyle_score"
                                ] ?>%
                            </strong>

                        </div>


                        <div class="score-row">

                            <span>
                                Accommodation — 15%
                            </span>

                            <strong>
                                <?= $match[
                                    "accommodation_score"
                                ] ?>%
                            </strong>

                        </div>

                    </div>


                    <!-- PROFILE BUTTON -->

                    <a
                        href="view_student_profile.php?id=<?= (int)$match["id"] ?>"
                        class="button"
                    >
                        View Profile
                    </a>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</div>

</body>

</html>