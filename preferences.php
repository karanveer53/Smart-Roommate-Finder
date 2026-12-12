<?php

session_start();

require_once "config/database.php";

/* CHECK LOGIN */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

/* CHECK STUDENT ROLE */

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "student"
) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

$message = "";
$message_type = "";

/* FETCH EXISTING PREFERENCES */

$stmt = $pdo->prepare("
    SELECT *
    FROM preferences
    WHERE user_id = ?
    LIMIT 1
");

$stmt->execute([$user_id]);

$preferences = $stmt->fetch();

if (!$preferences) {
    $preferences = [
        "preferred_location" => "",
        "min_budget" => "",
        "max_budget" => "",
        "food_preference" => "",
        "lifestyle" => "",
        "accommodation_type" => ""
    ];
}

/* RESTORE FORM VALUES AFTER VALIDATION ERROR */

if (isset($_SESSION["preferences_form_values"])) {
    $preferences = $_SESSION["preferences_form_values"];
    unset($_SESSION["preferences_form_values"]);
}

/* DISPLAY FLASH MESSAGE */

if (isset($_SESSION["preferences_message"])) {
    $message = $_SESSION["preferences_message"];
    $message_type = $_SESSION["preferences_message_type"];

    unset($_SESSION["preferences_message"]);
    unset($_SESSION["preferences_message_type"]);
}

/* SAVE PREFERENCES */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $preferred_location = trim($_POST["preferred_location"] ?? "");
    $min_budget = trim($_POST["min_budget"] ?? "");
    $max_budget = trim($_POST["max_budget"] ?? "");
    $food_preference = trim($_POST["food_preference"] ?? "");
    $lifestyle = trim($_POST["lifestyle"] ?? "");
    $accommodation_type = trim($_POST["accommodation_type"] ?? "");

    /* KEEP SUBMITTED VALUES */

    $preferences = [
        "preferred_location" => $preferred_location,
        "min_budget" => $min_budget,
        "max_budget" => $max_budget,
        "food_preference" => $food_preference,
        "lifestyle" => $lifestyle,
        "accommodation_type" => $accommodation_type
    ];

    /* VALIDATION */

    if (
        $preferred_location === "" ||
        $min_budget === "" ||
        $max_budget === "" ||
        $food_preference === "" ||
        $lifestyle === "" ||
        $accommodation_type === ""
    ) {

        $message = "Please fill all fields.";
        $message_type = "error";

    } elseif (
        !is_numeric($min_budget) ||
        !is_numeric($max_budget)
    ) {

        $message = "Budget must contain valid numbers.";
        $message_type = "error";

    } elseif (
        $min_budget < 0 ||
        $max_budget < 0
    ) {

        $message = "Budget cannot be negative.";
        $message_type = "error";

    } elseif ($min_budget > $max_budget) {

        $message = "Minimum budget cannot be greater than maximum budget.";
        $message_type = "error";

    } else {

        /* CHECK EXISTING RECORD */

        $stmt = $pdo->prepare("
            SELECT id
            FROM preferences
            WHERE user_id = ?
            LIMIT 1
        ");

        $stmt->execute([$user_id]);

        $existing = $stmt->fetch();

        /* UPDATE EXISTING PREFERENCES */

        if ($existing) {

            $stmt = $pdo->prepare("
                UPDATE preferences
                SET
                    preferred_location = ?,
                    min_budget = ?,
                    max_budget = ?,
                    food_preference = ?,
                    lifestyle = ?,
                    accommodation_type = ?
                WHERE user_id = ?
            ");

            $stmt->execute([
                $preferred_location,
                $min_budget,
                $max_budget,
                $food_preference,
                $lifestyle,
                $accommodation_type,
                $user_id
            ]);

        } else {

            /* INSERT NEW PREFERENCES */

            $stmt = $pdo->prepare("
                INSERT INTO preferences (
                    user_id,
                    preferred_location,
                    min_budget,
                    max_budget,
                    food_preference,
                    lifestyle,
                    accommodation_type
                )
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $user_id,
                $preferred_location,
                $min_budget,
                $max_budget,
                $food_preference,
                $lifestyle,
                $accommodation_type
            ]);
        }

        $message = "Preferences saved successfully.";
        $message_type = "success";
    }

    /* STORE MESSAGE AND REDIRECT */

    $_SESSION["preferences_message"] = $message;
    $_SESSION["preferences_message_type"] = $message_type;

    if ($message_type === "error") {
        $_SESSION["preferences_form_values"] = $preferences;
    }

    header("Location: preferences.php");
    exit;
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
        My Preferences - Smart Roommate Finder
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


        /* =================================================
           NAVBAR
        ================================================= */

        .navbar {

            background: #2563eb;

            color: white;

            padding: 18px 40px;

            display: flex;

            justify-content: space-between;

            align-items: center;

        }


        .brand {

            font-size: 21px;

            font-weight: bold;

        }


        .nav-links {

            display: flex;

            gap: 20px;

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

            width: 750px;

            max-width: 92%;

            margin: 45px auto;

        }


        /* =================================================
           CARD
        ================================================= */

        .card {

            background: white;

            padding: 35px;

            border-radius: 14px;

            box-shadow:
                0 5px 25px rgba(0,0,0,0.07);

        }


        h1 {

            margin-top: 0;

            margin-bottom: 10px;

            color: #111827;

        }


        .subtitle {

            color: #6b7280;

            margin-bottom: 30px;

            line-height: 1.5;

        }


        /* =================================================
           MESSAGE
        ================================================= */

        .message {

            padding: 14px;

            border-radius: 8px;

            margin-bottom: 25px;

            font-size: 14px;

        }


        .message.success {

            background: #dcfce7;

            color: #166534;

        }


        .message.error {

            background: #fee2e2;

            color: #991b1b;

        }


        /* =================================================
           FORM
        ================================================= */

        .form-group {

            margin-bottom: 22px;

        }


        label {

            display: block;

            margin-bottom: 8px;

            font-weight: bold;

            color: #374151;

        }


        input,
        select {

            width: 100%;

            padding: 12px 14px;

            border: 1px solid #d1d5db;

            border-radius: 8px;

            font-size: 15px;

            background: white;

        }


        input:focus,
        select:focus {

            outline: none;

            border-color: #2563eb;

            box-shadow:
                0 0 0 3px rgba(37,99,235,0.12);

        }


        .row {

            display: grid;

            grid-template-columns: 1fr 1fr;

            gap: 18px;

        }


        /* =================================================
           BUTTON
        ================================================= */

        .button {

            width: 100%;

            padding: 14px;

            background: #2563eb;

            color: white;

            border: none;

            border-radius: 8px;

            font-size: 16px;

            font-weight: bold;

            cursor: pointer;

        }


        .button:hover {

            background: #1d4ed8;

        }


        /* =================================================
           NOTE
        ================================================= */

        .note {

            margin-top: 20px;

            background: #eff6ff;

            padding: 15px;

            border-radius: 8px;

            color: #1e40af;

            font-size: 14px;

            line-height: 1.5;

        }


        /* =================================================
           RESPONSIVE
        ================================================= */

        @media (max-width: 650px) {

            .row {

                grid-template-columns: 1fr;

            }


            .navbar {

                padding: 18px 20px;

            }


            .nav-links {

                gap: 10px;

            }


            .container {

                width: 94%;

            }


            .card {

                padding: 25px;

            }

        }


        /* ===== Premium preferences page refresh ===== */
        :root {
            --brand: #315efb;
            --brand-dark: #2446c8;
            --ink: #17243b;
            --muted: #71809a;
            --line: #e4eaf4;
        }
        html { min-height: 100%; }
        body {
            min-height: 100vh;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            color: var(--ink);
            background:
                radial-gradient(ellipse at 8% 0%, rgba(49,94,251,.12), transparent 32%),
                radial-gradient(ellipse at 95% 18%, rgba(124,77,255,.09), transparent 28%),
                #f4f7fc;
        }
        .navbar {
            padding: 17px clamp(18px, 5vw, 72px);
            background: rgba(255,255,255,.94);
            color: var(--ink);
            border-bottom: 1px solid rgba(226,232,243,.9);
            box-shadow: 0 5px 24px rgba(23,36,59,.055);
            position: sticky;
            top: 0;
            z-index: 10;
            backdrop-filter: blur(14px);
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 11px;
            font-size: 19px;
            letter-spacing: -.35px;
            color: #1c2b46;
        }
        .brand::first-letter { color: var(--brand); }
        .nav-links { align-items: center; gap: 8px; }
        .nav-links a {
            padding: 10px 13px;
            border-radius: 10px;
            color: #65728a;
            font-size: 13px;
            transition: .2s ease;
        }
        .nav-links a:hover {
            color: var(--brand);
            background: #edf2ff;
            text-decoration: none;
        }
        .container {
            width: min(100% - 36px, 1000px);
            max-width: 1000px;
            margin: 42px auto 64px;
        }
        .card {
            position: relative;
            overflow: hidden;
            padding: clamp(25px, 4vw, 44px);
            border: 1px solid rgba(255,255,255,.9);
            border-radius: 25px;
            background: rgba(255,255,255,.96);
            box-shadow: 0 24px 65px rgba(28,47,91,.10);
        }
        .card::before {
            content: "";
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 6px;
            background: linear-gradient(90deg, #315efb, #7250e8, #a855f7);
        }
        h1 {
            margin: 0 0 10px;
            color: #17243b;
            font-size: clamp(27px, 3vw, 34px);
            line-height: 1.2;
            letter-spacing: -1px;
        }
        .subtitle {
            margin: 0 0 30px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }
        .form-group { margin-bottom: 23px; }
        label {
            margin-bottom: 9px;
            color: #34425b;
            font-size: 13px;
            font-weight: 700;
        }
        input, select {
            min-height: 48px;
            padding: 13px 15px;
            border: 1px solid #dbe3ef;
            border-radius: 11px;
            color: #1d2a40;
            background-color: #fbfcff;
            font: inherit;
            font-size: 14px;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }
        input:hover, select:hover { border-color: #b8c8f4; }
        input:focus, select:focus {
            outline: none;
            border-color: var(--brand);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(49,94,251,.12);
        }
        .row { gap: 18px; }
        .button {
            min-height: 50px;
            margin-top: 4px;
            padding: 14px 20px;
            border-radius: 12px;
            background: linear-gradient(110deg, #315efb, #6748e8);
            box-shadow: 0 9px 20px rgba(49,94,251,.20);
            font-size: 14px;
            transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
        }
        .button:hover {
            background: linear-gradient(110deg, #244bdc, #5738d3);
            transform: translateY(-2px);
            box-shadow: 0 13px 25px rgba(49,94,251,.26);
        }
        .message {
            padding: 15px 17px;
            border-radius: 12px;
            margin-bottom: 24px;
            line-height: 1.5;
            font-size: 14px;
            border: 1px solid transparent;
        }
        .message.success { border-color: #bbf7d0; }
        .message.error { border-color: #fecaca; }
        .note {
            display: flex;
            gap: 11px;
            margin-top: 22px;
            padding: 16px 18px;
            border: 1px solid #dce7ff;
            border-radius: 13px;
            background: linear-gradient(135deg, #f1f5ff, #f8f6ff);
            color: #4a5d83;
            font-size: 13px;
            line-height: 1.7;
        }
        @media (min-width: 760px) {
            .container { width: min(100% - 64px, 1000px); }
            .card { padding: 42px 46px; }
        }
        @media (max-width: 650px) {
            .navbar { flex-wrap: wrap; gap: 12px; padding: 14px 18px; }
            .brand { font-size: 17px; }
            .nav-links { flex-wrap: wrap; gap: 4px; }
            .nav-links a { padding: 8px 10px; font-size: 12px; }
            .container { width: calc(100% - 28px); margin: 24px auto 40px; }
            .card { padding: 27px 21px; border-radius: 19px; }
            .row { grid-template-columns: 1fr; gap: 0; }
            .form-group { margin-bottom: 19px; }
        }


        /* Enhanced navigation, field icons and interactive budget sliders */
        .navbar {
            position: sticky; top: 0; z-index: 50;
            padding: 15px clamp(18px, 4vw, 58px);
            background: rgba(255,255,255,.94);
            color: #17243b;
            border-bottom: 1px solid #e5eaf5;
            box-shadow: 0 6px 24px rgba(28,44,88,.07);
            backdrop-filter: blur(14px);
            gap: 20px;
        }
        .brand { display:flex; align-items:center; gap:11px; color:#17243b; text-decoration:none; font-size:18px; letter-spacing:-.3px; }
        .brand b { color:#3659ec; }
        .brand-icon { width:40px; height:40px; display:grid; place-items:center; border-radius:13px; color:white; background:linear-gradient(135deg,#315efb,#8b45e9); box-shadow:0 8px 18px rgba(70,82,220,.25); }
        .nav-links { align-items:center; flex-wrap:wrap; gap:5px; }
        .nav-links a { display:inline-flex; align-items:center; gap:6px; padding:10px 12px; border-radius:10px; color:#64718a; font-size:12px; transition:all .2s ease; }
        .nav-links a:hover, .nav-links a.nav-active { color:#315efb; background:#eef2ff; text-decoration:none; }
        .nav-links a.nav-logout { color:#d14343; background:#fff1f1; }
        .container { width:min(100% - 40px, 1000px); margin:36px auto 60px; }
        .card { position:relative; overflow:hidden; border:1px solid #e8edf6; box-shadow:0 24px 65px rgba(31,48,91,.10); }
        .card::before { content:""; position:absolute; top:0; left:0; right:0; height:5px; background:linear-gradient(90deg,#315efb,#a34bf2); }
        label { display:flex; align-items:center; gap:7px; color:#273653; font-size:13px; }
        .field-icon { display:inline-grid; place-items:center; width:25px; height:25px; border-radius:8px; background:#f0f3ff; font-size:13px; }
        label small { color:#7c899f; font-size:11px; font-weight:500; }
        input, select { min-height:46px; border-color:#dce4f2; background:#fbfcff; transition:border-color .2s,box-shadow .2s,background .2s; }
        input:hover, select:hover { border-color:#b9c8f4; }
        input:focus, select:focus { background:white; border-color:#6478ff; box-shadow:0 0 0 4px rgba(74,94,244,.12); }
        .budget-slider { display:block; width:100%; min-height:0; height:6px; margin:14px 0 5px; padding:0; border:0; border-radius:20px; accent-color:#5a55f2; background:#e5eafe; cursor:pointer; box-shadow:none; }
        .budget-slider:focus { box-shadow:none; }
        .range-labels { display:flex; justify-content:space-between; color:#8994a9; font-size:10px; }
        .button { background:linear-gradient(100deg,#315efb,#7045e8); box-shadow:0 10px 22px rgba(76,83,225,.20); transition:transform .2s,box-shadow .2s; }
        .button:hover { background:linear-gradient(100deg,#284fe0,#6037d4); transform:translateY(-2px); box-shadow:0 14px 28px rgba(76,83,225,.27); }
        .note { border:1px solid #dce5ff; background:linear-gradient(120deg,#f1f5ff,#faf6ff); }
        @media (max-width:850px) { .navbar { align-items:flex-start; flex-direction:column; } .nav-links { width:100%; } }
        @media (max-width:650px) { .nav-links a span { display:inline; } .container { width:calc(100% - 28px); } }

    </style>

</head>


<body>


<!-- =====================================================
     NAVBAR
===================================================== -->

<header class="navbar">
    <a class="brand" href="student_dashboard.php"><span class="brand-icon">🏠</span><span>Smart <b>Roommate Finder</b></span></a>
    <nav class="nav-links" aria-label="Main navigation">
        <a href="index.php">⌂ <span>Home</span></a>
        <a href="find_accommodation.php">⌂ <span>Accommodation</span></a>
        <a href="find_roommate.php">♧ <span>Find Roommate</span></a>
        <a class="nav-active" href="preferences.php">⚙ <span>Preferences</span></a>
        <a href="profile.php">● <span>Profile</span></a>
        <a class="nav-logout" href="logout.php">↗ <span>Logout</span></a>
    </nav>
</header>


<!-- =====================================================
     MAIN CONTAINER
===================================================== -->

<div class="container">


    <div class="card">


        <h1>
            My Preferences
        </h1>


        <p class="subtitle">

            Tell us what kind of accommodation
            and roommate you are looking for.

        </p>


        <?php if ($message !== ""): ?>

            <div
                class="message
                <?= htmlspecialchars($message_type) ?>"
            >

                <?= htmlspecialchars($message) ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             PREFERENCES FORM
        ================================================== -->

        <form
            method="POST"
            action="preferences.php"
        >


            <!-- LOCATION -->

            <div class="form-group">

                <label for="preferred_location">

                    <span class="field-icon">📍</span> Preferred Location

                </label>


                <input
                    type="text"
                    id="preferred_location"
                    name="preferred_location"
                    placeholder="Example: Pune, Hinjewadi"
                    value="<?= htmlspecialchars(
                        $preferences["preferred_location"]
                    ) ?>"
                    required
                >

            </div>


            <!-- BUDGET -->

            <div class="row">


                <div class="form-group">

                    <label for="min_budget">

                        <span class="field-icon">💰</span> Minimum Budget <small>(₹/month)</small>

                    </label>


                    <input
                        type="number"
                        id="min_budget"
                        name="min_budget"
                        placeholder="Example: 500"
                        min="0"
                        value="<?= htmlspecialchars(
                            $preferences["min_budget"]
                        ) ?>"
                        required
                    >
                    <input class="budget-slider" type="range" id="min_budget_slider" min="0" max="1000" step="50" aria-label="Adjust minimum budget">
                    <div class="range-labels"><span>₹0</span><span>₹50,000+</span></div>

                </div>


                <div class="form-group">

                    <label for="max_budget">

                        <span class="field-icon">💸</span> Maximum Budget <small>(₹/month)</small>

                    </label>


                    <input
                        type="number"
                        id="max_budget"
                        name="max_budget"
                        placeholder="Example: 10000"
                        min="0"
                        value="<?= htmlspecialchars(
                            $preferences["max_budget"]
                        ) ?>"
                        required
                    >
                    <input class="budget-slider" type="range" id="max_budget_slider" min="0" max="25000" step="500" aria-label="Adjust maximum budget">
                    <div class="range-labels"><span>₹0</span><span>₹50,000+</span></div>

                </div>


            </div>


            <!-- FOOD PREFERENCE -->

            <div class="form-group">

                <label for="food_preference">

                    <span class="field-icon">🍽️</span> Food Preference

                </label>


                <select
                    id="food_preference"
                    name="food_preference"
                    required
                >

                    <option value="">
                        Select food preference
                    </option>


                    <option
                        value="veg"
                        <?= $preferences["food_preference"] === "veg"
                            ? "selected"
                            : "" ?>
                    >
                        Vegetarian
                    </option>


                    <option
                        value="non_veg"
                        <?= $preferences["food_preference"] === "non_veg"
                            ? "selected"
                            : "" ?>
                    >
                        Non-Vegetarian
                    </option>


                    <option
                        value="both"
                        <?= $preferences["food_preference"] === "both"
                            ? "selected"
                            : "" ?>
                    >
                        Both
                    </option>

                </select>

            </div>


            <!-- LIFESTYLE -->

            <div class="form-group">

                <label for="lifestyle">

                    <span class="field-icon">🌿</span> Lifestyle

                </label>


                <select
                    id="lifestyle"
                    name="lifestyle"
                    required
                >

                    <option value="">
                        Select lifestyle
                    </option>


                    <option
                        value="quiet"
                        <?= $preferences["lifestyle"] === "quiet"
                            ? "selected"
                            : "" ?>
                    >
                        Quiet
                    </option>


                    <option
                        value="social"
                        <?= $preferences["lifestyle"] === "social"
                            ? "selected"
                            : "" ?>
                    >
                        Social
                    </option>


                    <option
                        value="moderate"
                        <?= $preferences["lifestyle"] === "moderate"
                            ? "selected"
                            : "" ?>
                    >
                        Moderate
                    </option>


                    <option
                        value="active"
                        <?= $preferences["lifestyle"] === "active"
                            ? "selected"
                            : "" ?>
                    >
                        Active
                    </option>

                </select>

            </div>


            <!-- ACCOMMODATION TYPE -->

            <div class="form-group">

                <label for="accommodation_type">

                    <span class="field-icon">🏠</span> Preferred Accommodation

                </label>


                <select
                    id="accommodation_type"
                    name="accommodation_type"
                    required
                >

                    <option value="">
                        Select accommodation type
                    </option>


                    <option
                        value="pg"
                        <?= $preferences["accommodation_type"] === "pg"
                            ? "selected"
                            : "" ?>
                    >
                        PG
                    </option>


                    <option
                        value="entire_flat"
                        <?= $preferences["accommodation_type"] === "entire_flat"
                            ? "selected"
                            : "" ?>
                    >
                        Entire Flat
                    </option>


                    <option
                        value="roommate_required"
                        <?= $preferences["accommodation_type"] === "roommate_required"
                            ? "selected"
                            : "" ?>
                    >
                        Shared Flat / Roommate
                    </option>

                </select>

            </div>


            <!-- SAVE -->

            <button
                type="submit"
                class="button"
            >
                💾 Save Preferences
            </button>


        </form>


        <div class="note">

            💡 Your preferences will be used later
            by the roommate matching system to calculate
            compatibility with other students.

        </div>


    </div>


</div>



<script>
(() => {
    const pairs = [
        [document.getElementById('min_budget'), document.getElementById('min_budget_slider')],
        [document.getElementById('max_budget'), document.getElementById('max_budget_slider')]
    ];
    pairs.forEach(([number, slider]) => {
        if (!number || !slider) return;
        const syncSlider = () => {
            const value = Number(number.value || 0);
            slider.value = Math.min(5000, Math.max(0, value));
        };
        const syncNumber = () => { number.value = slider.value; };
        number.addEventListener('input', syncSlider);
        slider.addEventListener('input', syncNumber);
        syncSlider();
    });
})();
</script>

</body>

</html>



