<?php

session_start();

require_once "config/database.php";

/* =========================================================
   LOGIN CHECK
========================================================= */

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

if ($_SESSION["user_role"] !== "owner") {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];

/* =========================================================
   CSRF TOKEN
========================================================= */

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

/* =========================================================
   DEFAULT VALUES
========================================================= */

$old = [
    "title" => "",
    "description" => "",
    "amenities" => "",
    "listing_type" => "",
    "location" => "",
    "rent" => "",
    "room_type" => "",
    "accommodation_type" => "",
    "food_available" => "",
    "gender_preference" => "",
    "total_capacity" => "",
    "current_occupants" => "0",
    "people_needed" => "0",
    "total_beds" => "",
    "available_beds" => "",
    "contact_phone" => "",
    "status" => "available"
];

$message = "";
$message_type = "";

/* =========================================================
   FORM SUBMISSION
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /* -----------------------------------------------------
       CSRF VALIDATION
    ----------------------------------------------------- */

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals(
            $_SESSION["csrf_token"],
            $_POST["csrf_token"]
        )
    ) {

        $message =
            "Invalid form request. Please refresh the page.";

        $message_type = "error";

    } else {

        /* -------------------------------------------------
           GET FORM DATA
        ------------------------------------------------- */

        foreach ($old as $key => $value) {

            if (isset($_POST[$key])) {
                $old[$key] = trim($_POST[$key]);
            }
        }

        $errors = [];

        /* -------------------------------------------------
           BASIC VALIDATION
        ------------------------------------------------- */

        if ($old["title"] === "") {
            $errors[] =
                "Property title is required.";
        }

        if ($old["location"] === "") {
            $errors[] =
                "Location is required.";
        }

        if ($old["description"] === "") {
            $errors[] =
                "Property description is required.";
        }

        if ($old["listing_type"] === "") {
            $errors[] =
                "Please select a listing type.";
        }

        /* -------------------------------------------------
           LISTING TYPE
        ------------------------------------------------- */

        $allowed_listing_types = [
            "entire_flat",
            "roommate_required",
            "pg"
        ];

        if (
            !in_array(
                $old["listing_type"],
                $allowed_listing_types,
                true
            )
        ) {
            $errors[] =
                "Invalid listing type.";
        }

        /* =================================================
           LISTING-TYPE FIELD RULES
        ================================================= */

        if ($old["listing_type"] === "pg") {

            $old["accommodation_type"] = "";
            $old["total_capacity"] = "";
            $old["current_occupants"] = "0";
            $old["people_needed"] = "0";

        } elseif (
            $old["listing_type"] === "entire_flat"
        ) {

            $old["food_available"] = "";
            $old["accommodation_type"] = "";
            $old["people_needed"] = "0";
        }

        /* -------------------------------------------------
           RENT
        ------------------------------------------------- */

        if ($old["rent"] === "") {

            $errors[] =
                "Monthly rent is required.";

        } elseif (
            !is_numeric($old["rent"]) ||
            (float)$old["rent"] <= 0
        ) {

            $errors[] =
                "Monthly rent must be a valid number.";
        }

        /* -------------------------------------------------
           ROOM TYPE
        ------------------------------------------------- */

        /*
         * PG
         */

        if ($old["listing_type"] === "pg") {

            $allowed_room_types = [
                "",
                "1_person",
                "2_persons",
                "3_persons",
                "4_persons"
            ];

        }

        /*
         * ENTIRE FLAT
         *
         * ONLY:
         * 1 BHK
         * 2 BHK
         * 3 BHK
         * 4 BHK
         * Other
         */

        elseif (
            $old["listing_type"] === "entire_flat"
        ) {

            $allowed_room_types = [
                "",
                "1 BHK",
                "2 BHK",
                "3 BHK",
                "4 BHK",
                "Other"
            ];

        }

        /*
         * ROOMMATE REQUIRED
         */

        else {

            $allowed_room_types = [
                "",
                "single",
                "double",
                "triple",
                "shared",
                "1 BHK",
                "2 BHK",
                "3 BHK",
                "4 BHK",
                "Other"
            ];
        }

        if (
            !in_array(
                $old["room_type"],
                $allowed_room_types,
                true
            )
        ) {

            $errors[] =
                "Invalid room or flat type.";
        }

        /* -------------------------------------------------
           ACCOMMODATION TYPE
        ------------------------------------------------- */

        $allowed_accommodation = [
            "",
            "boys",
            "girls",
            "coed"
        ];

        if (
            !in_array(
                strtolower(
                    $old["accommodation_type"]
                ),
                $allowed_accommodation,
                true
            )
        ) {

            $errors[] =
                "Invalid accommodation type.";
        }

        /* -------------------------------------------------
           FOOD
        ------------------------------------------------- */

        $allowed_food = [
            "",
            "yes",
            "no",
            "optional"
        ];

        if (
            !in_array(
                strtolower(
                    $old["food_available"]
                ),
                $allowed_food,
                true
            )
        ) {

            $errors[] =
                "Invalid food availability.";
        }

        /* -------------------------------------------------
           GENDER
        ------------------------------------------------- */

        $allowed_gender = [
            "",
            "male",
            "female",
            "any"
        ];

        if (
            !in_array(
                strtolower(
                    $old["gender_preference"]
                ),
                $allowed_gender,
                true
            )
        ) {

            $errors[] =
                "Invalid gender preference.";
        }

        /* -------------------------------------------------
           STATUS
        ------------------------------------------------- */

        $allowed_status = [
            "available",
            "occupied",
            "inactive"
        ];

        if (
            !in_array(
                $old["status"],
                $allowed_status,
                true
            )
        ) {

            $errors[] =
                "Invalid property status.";
        }

        /* -------------------------------------------------
           PHONE
        ------------------------------------------------- */

        if ($old["contact_phone"] !== "") {

            $phone = preg_replace(
                "/[^0-9]/",
                "",
                $old["contact_phone"]
            );

            if (
                !preg_match(
                    "/^[0-9]{10,15}$/",
                    $phone
                )
            ) {

                $errors[] =
                    "Contact number must contain 10 to 15 digits.";
            }
        }

        /* -------------------------------------------------
           NUMBER FIELDS
        ------------------------------------------------- */

        $number_fields = [

            "total_capacity" =>
                "Total capacity",

            "current_occupants" =>
                "Current occupants",

            "people_needed" =>
                "People needed",

            "total_beds" =>
                "Total beds",

            "available_beds" =>
                "Available beds"
        ];

        foreach (
            $number_fields as $field => $label
        ) {

            if ($old[$field] !== "") {

                if (
                    !ctype_digit(
                        (string)$old[$field]
                    )
                ) {

                    $errors[] =
                        "$label must be a whole number.";
                }
            }
        }

        /* -------------------------------------------------
           CAPACITY CHECK
        ------------------------------------------------- */

        if (
            $old["total_capacity"] !== "" &&
            (int)$old["current_occupants"] >
            (int)$old["total_capacity"]
        ) {

            $errors[] =
                "Current occupants cannot exceed total capacity.";
        }

        /* -------------------------------------------------
           BED CHECK
        ------------------------------------------------- */

        if (
            $old["total_beds"] !== "" &&
            $old["available_beds"] !== "" &&
            (int)$old["available_beds"] >
            (int)$old["total_beds"]
        ) {

            $errors[] =
                "Available beds cannot exceed total beds.";
        }

        /* =================================================
           IMAGE VALIDATION
        ================================================= */

        $images = [];

        if (
            !isset($_FILES["property_images"]) ||
            !isset($_FILES["property_images"]["name"])
        ) {

            $errors[] =
                "Please select at least one property photo.";

        } else {

            $file_count =
                count(
                    $_FILES["property_images"]["name"]
                );

            /* Maximum 8 images */

            if ($file_count > 8) {

                $errors[] =
                    "You can upload a maximum of 8 photos.";
            }

            /* At least one image */

            $valid_file_count = 0;

            for (
                $i = 0;
                $i < $file_count;
                $i++
            ) {

                if (
                    $_FILES["property_images"]["error"][$i]
                    !== UPLOAD_ERR_NO_FILE
                ) {

                    $valid_file_count++;
                }
            }

            if ($valid_file_count === 0) {

                $errors[] =
                    "Please select at least one property photo.";
            }

            /* -------------------------------------------------
               VALIDATE ACTUAL IMAGE
            ------------------------------------------------- */

            if (empty($errors)) {

                $allowed_mime_types = [

                    "image/jpeg" => "jpg",
                    "image/png" => "png",
                    "image/webp" => "webp"
                ];

                $max_size =
                    5 * 1024 * 1024;

                $finfo =
                    finfo_open(
                        FILEINFO_MIME_TYPE
                    );

                if ($finfo === false) {

                    $errors[] =
                        "Image validation could not be started.";

                } else {

                    for (
                        $i = 0;
                        $i < $file_count;
                        $i++
                    ) {

                        $error =
                            $_FILES["property_images"]["error"][$i];

                        if (
                            $error ===
                            UPLOAD_ERR_NO_FILE
                        ) {
                            continue;
                        }

                        if (
                            $error !==
                            UPLOAD_ERR_OK
                        ) {

                            $errors[] =
                                "One of the images could not be uploaded.";

                            break;
                        }

                        $tmp_name =
                            $_FILES["property_images"]["tmp_name"][$i];

                        $file_size =
                            (int)
                            $_FILES["property_images"]["size"][$i];

                        /* File size */

                        if ($file_size <= 0) {

                            $errors[] =
                                "One of the selected images is empty.";

                            break;
                        }

                        if ($file_size > $max_size) {

                            $errors[] =
                                "Each image must be 5 MB or smaller.";

                            break;
                        }

                        /* Actual MIME type */

                        $mime_type =
                            finfo_file(
                                $finfo,
                                $tmp_name
                            );

                        if (
                            !isset(
                                $allowed_mime_types[
                                    $mime_type
                                ]
                            )
                        ) {

                            $errors[] =
                                "Only JPG, PNG and WEBP images are allowed.";

                            break;
                        }

                        /* Verify actual image */

                        $image_info =
                            @getimagesize(
                                $tmp_name
                            );

                        if (
                            $image_info === false
                        ) {

                            $errors[] =
                                "One of the files is not a valid image.";

                            break;
                        }

                        /* Read actual image */

                        $image_data =
                            file_get_contents(
                                $tmp_name
                            );

                        if (
                            $image_data === false
                        ) {

                            $errors[] =
                                "Could not read one of the selected images.";

                            break;
                        }

                        $images[] = [

                            "image_data" =>
                                $image_data,

                            "mime_type" =>
                                $mime_type,

                            "original_name" =>
                                basename(
                                    $_FILES[
                                        "property_images"
                                    ]["name"][$i]
                                )
                        ];
                    }

                    finfo_close($finfo);
                }
            }
        }

        /* =================================================
           INSERT PROPERTY + IMAGES
        ================================================= */

        if (empty($errors)) {

            try {

                $pdo->beginTransaction();

                /* -----------------------------------------
                   INSERT PROPERTY
                ----------------------------------------- */

                $stmt = $pdo->prepare(

                    "INSERT INTO listings

                    (
                        user_id,
                        title,
                        description,
                        amenities,
                        listing_type,
                        location,
                        rent,
                        room_type,
                        accommodation_type,
                        food_available,
                        gender_preference,
                        total_capacity,
                        current_occupants,
                        people_needed,
                        total_beds,
                        available_beds,
                        contact_phone,
                        status
                    )

                    VALUES

                    (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                        ?, ?, ?, ?, ?, ?, ?
                    )"
                );

                $stmt->execute([

                    $user_id,

                    $old["title"],

                    $old["description"],

                    $old["amenities"],

                    $old["listing_type"],

                    $old["location"],

                    (float)$old["rent"],

                    $old["room_type"] !== ""
                        ? $old["room_type"]
                        : null,

                    $old["accommodation_type"] !== ""
                        ? $old["accommodation_type"]
                        : null,

                    $old["food_available"] !== ""
                        ? $old["food_available"]
                        : null,

                    $old["gender_preference"] !== ""
                        ? $old["gender_preference"]
                        : null,

                    $old["total_capacity"] !== ""
                        ? (int)$old["total_capacity"]
                        : null,

                    (int)$old["current_occupants"],

                    (int)$old["people_needed"],

                    $old["total_beds"] !== ""
                        ? (int)$old["total_beds"]
                        : null,

                    $old["available_beds"] !== ""
                        ? (int)$old["available_beds"]
                        : null,

                    $old["contact_phone"] !== ""
                        ? $old["contact_phone"]
                        : null,

                    $old["status"]
                ]);

                $listing_id =
                    (int)$pdo->lastInsertId();

                /* -----------------------------------------
                   INSERT IMAGES INTO DATABASE
                ----------------------------------------- */

                $image_stmt = $pdo->prepare(

                    "INSERT INTO listing_images

                    (
                        listing_id,
                        image_data,
                        mime_type,
                        original_name
                    )

                    VALUES
                    (
                        ?, ?, ?, ?
                    )"
                );

                foreach ($images as $image) {

                    $image_stmt->bindValue(
                        1,
                        $listing_id,
                        PDO::PARAM_INT
                    );

                    $image_stmt->bindValue(
                        2,
                        $image["image_data"],
                        PDO::PARAM_LOB
                    );

                    $image_stmt->bindValue(
                        3,
                        $image["mime_type"],
                        PDO::PARAM_STR
                    );

                    $image_stmt->bindValue(
                        4,
                        $image["original_name"],
                        PDO::PARAM_STR
                    );

                    $image_stmt->execute();
                }

                /* -----------------------------------------
                   COMMIT
                ----------------------------------------- */

                $pdo->commit();

                /* New CSRF token */

                $_SESSION["csrf_token"] =
                    bin2hex(
                        random_bytes(32)
                    );

                header(
                    "Location: my_properties.php?added=1"
                );

                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message =
                    "Property could not be added. Please try again.";

                $message_type = "error";
            }

        } else {

            $message =
                implode(
                    "<br>",
                    array_map(
                        "htmlspecialchars",
                        $errors
                    )
                );

            $message_type = "error";
        }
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

<title>
    Add Property | Smart Roommate Finder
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
}

.navbar a {
    color: white;
    text-decoration: none;
    margin-left: 20px;
}

.container {
    max-width: 1100px;
    margin: 35px auto;
    padding: 0 20px;
}

.page-title h1 {
    margin-bottom: 8px;
}

.page-title p {
    color: #6b7280;
}

.card {
    background: white;
    border-radius: 14px;
    padding: 28px;
    margin-bottom: 22px;
    box-shadow:
        0 5px 20px rgba(0,0,0,0.07);
}

.card h2 {
    margin-top: 0;
    margin-bottom: 22px;
}

.grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

.full {
    grid-column: 1 / -1;
}

label {
    display: block;
    font-weight: 600;
    margin-bottom: 7px;
}

input,
select,
textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
}

textarea {
    min-height: 120px;
    resize: vertical;
}

input:focus,
select:focus,
textarea:focus {
    outline: none;
    border-color: #2563eb;
}

.help {
    color: #6b7280;
    font-size: 12px;
    margin-top: 6px;
}

.required {
    color: #dc2626;
}

.message {
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
    line-height: 1.6;
}

.message.error {
    background: #fee2e2;
    color: #991b1b;
}

.upload-box {
    border: 2px dashed #cbd5e1;
    padding: 25px;
    border-radius: 12px;
    background: #f8fafc;
}

.preview-container {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-top: 20px;
}

.preview-item {
    border-radius: 10px;
    overflow: hidden;
    border: 1px solid #e5e7eb;
}

.preview-item img {
    width: 100%;
    height: 150px;
    object-fit: cover;
    display: block;
}

.submit-area {
    display: flex;
    justify-content: space-between;
}

.btn {
    border: none;
    border-radius: 8px;
    padding: 13px 25px;
    font-size: 15px;
    cursor: pointer;
    text-decoration: none;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-secondary {
    background: #e5e7eb;
    color: #111827;
}

@media (max-width: 800px) {

    .grid {
        grid-template-columns: 1fr;
    }

    .full {
        grid-column: auto;
    }

    .preview-container {
        grid-template-columns: repeat(2, 1fr);
    }

    .navbar {
        padding: 15px 20px;
    }

    .submit-area {
        flex-direction: column;
        gap: 15px;
    }

    .btn {
        text-align: center;
    }
}

</style>

</head>

<body>

<!-- NAVBAR -->

<div class="navbar">

    <h2>
        Smart Roommate Finder
    </h2>

    <div>

        <a href="owner_dashboard.php">
            Dashboard
        </a>

        <a href="my_properties.php">
            My Properties
        </a>

        <a href="logout.php">
            Logout
        </a>

    </div>

</div>

<div class="container">

    <div class="page-title">

        <h1>
            Add Property
        </h1>

        <p>
            Create a detailed accommodation listing.
        </p>

    </div>

    <?php if ($message !== ""): ?>

        <div class="message <?= $message_type ?>">

            <?= $message ?>

        </div>

    <?php endif; ?>

<form
    method="POST"
    enctype="multipart/form-data"
>

<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($csrf_token) ?>"
>

<!-- =====================================================
     BASIC INFORMATION
====================================================== -->

<div class="card">

    <h2>
        🏠 Basic Property Information
    </h2>

    <div class="grid">

        <div class="full">

            <label>
                Property Title
                <span class="required">*</span>
            </label>

            <input
                type="text"
                name="title"
                maxlength="200"
                placeholder="Example: Spacious 2 BHK Near VIT Pune"
                value="<?= htmlspecialchars($old["title"]) ?>"
                required
            >

        </div>

        <div>

            <label>
                Listing Type
                <span class="required">*</span>
            </label>

            <select
                name="listing_type"
                required
            >

                <option value="">
                    Select listing type
                </option>

                <option
                    value="pg"
                    <?= $old["listing_type"] === "pg"
                        ? "selected"
                        : "" ?>
                >
                    PG
                </option>

                <option
                    value="entire_flat"
                    <?= $old["listing_type"] === "entire_flat"
                        ? "selected"
                        : "" ?>
                >
                    Entire Flat
                </option>

                <option
                    value="roommate_required"
                    <?= $old["listing_type"] === "roommate_required"
                        ? "selected"
                        : "" ?>
                >
                    Roommate Required
                </option>

            </select>

        </div>

        <div>

            <label>
                Monthly Rent (₹)
                <span class="required">*</span>
            </label>

            <input
                type="number"
                name="rent"
                min="1"
                step="0.01"
                placeholder="7500"
                value="<?= htmlspecialchars($old["rent"]) ?>"
                required
            >

        </div>

        <div class="full">

            <label>
                Location
                <span class="required">*</span>
            </label>

            <input
                type="text"
                name="location"
                maxlength="200"
                placeholder="Example: Wakad, Pune"
                value="<?= htmlspecialchars($old["location"]) ?>"
                required
            >

        </div>

        <div class="full">

            <label>
                Description
                <span class="required">*</span>
            </label>

            <textarea
                name="description"
                placeholder="Describe the property, nearby facilities, transport, rules etc."
                required
            ><?= htmlspecialchars($old["description"]) ?></textarea>

        </div>

        <div class="full">

            <label>
                Amenities
            </label>

            <textarea
                name="amenities"
                placeholder="WiFi, Parking, Washing Machine, AC, Refrigerator, Geyser, Study Table, Security"
            ><?= htmlspecialchars($old["amenities"]) ?></textarea>

            <div class="help">
                Separate amenities with commas.
            </div>

        </div>

    </div>

</div>

<!-- =====================================================
     PROPERTY DETAILS
====================================================== -->

<div
    class="card"
    id="property-details-card"
>

    <h2>
        🛏️ Property Details
    </h2>

    <div class="grid">

        <!-- ROOM TYPE -->

        <div id="room-type-field">

            <label id="room-type-label">
                Room / Flat Type
            </label>

            <select
                name="room_type"
                id="room_type"
            >

                <option value="">
                    Select type
                </option>

                <option
                    value="1 BHK"
                    <?= $old["room_type"] === "1 BHK"
                        ? "selected"
                        : "" ?>
                >
                    1 BHK
                </option>

                <option
                    value="2 BHK"
                    <?= $old["room_type"] === "2 BHK"
                        ? "selected"
                        : "" ?>
                >
                    2 BHK
                </option>

                <option
                    value="3 BHK"
                    <?= $old["room_type"] === "3 BHK"
                        ? "selected"
                        : "" ?>
                >
                    3 BHK
                </option>

                <option
                    value="4 BHK"
                    <?= $old["room_type"] === "4 BHK"
                        ? "selected"
                        : "" ?>
                >
                    4 BHK
                </option>

                <option
                    value="Other"
                    <?= $old["room_type"] === "Other"
                        ? "selected"
                        : "" ?>
                >
                    Other
                </option>

            </select>

        </div>

        <!-- ACCOMMODATION -->

        <div id="accommodation-field">

            <label>
                Accommodation Type
            </label>

            <select
                name="accommodation_type"
                id="accommodation_type"
            >

                <option value="">
                    Select
                </option>

                <option
                    value="boys"
                    <?= strtolower(
                        $old["accommodation_type"]
                    ) === "boys"
                        ? "selected"
                        : "" ?>
                >
                    Boys
                </option>

                <option
                    value="girls"
                    <?= strtolower(
                        $old["accommodation_type"]
                    ) === "girls"
                        ? "selected"
                        : "" ?>
                >
                    Girls
                </option>

                <option
                    value="coed"
                    <?= strtolower(
                        $old["accommodation_type"]
                    ) === "coed"
                        ? "selected"
                        : "" ?>
                >
                    Co-ed
                </option>

            </select>

        </div>

        <!-- FOOD -->

        <div id="food-field">

            <label>
                Food Available
            </label>

            <select
                name="food_available"
                id="food_available"
            >

                <option value="">
                    Select
                </option>

                <option
                    value="yes"
                    <?= strtolower(
                        $old["food_available"]
                    ) === "yes"
                        ? "selected"
                        : "" ?>
                >
                    Yes
                </option>

                <option
                    value="no"
                    <?= strtolower(
                        $old["food_available"]
                    ) === "no"
                        ? "selected"
                        : "" ?>
                >
                    No
                </option>

                <option
                    value="optional"
                    <?= strtolower(
                        $old["food_available"]
                    ) === "optional"
                        ? "selected"
                        : "" ?>
                >
                    Optional
                </option>

            </select>

        </div>

        <!-- GENDER -->

        <div id="gender-field">

            <label>
                Gender Preference
            </label>

            <select
                name="gender_preference"
                id="gender_preference"
            >

                <option value="">
                    Select
                </option>

                <option
                    value="male"
                    <?= strtolower(
                        $old["gender_preference"]
                    ) === "male"
                        ? "selected"
                        : "" ?>
                >
                    Male
                </option>

                <option
                    value="female"
                    <?= strtolower(
                        $old["gender_preference"]
                    ) === "female"
                        ? "selected"
                        : "" ?>
                >
                    Female
                </option>

                <option
                    value="any"
                    <?= strtolower(
                        $old["gender_preference"]
                    ) === "any"
                        ? "selected"
                        : "" ?>
                >
                    Any
                </option>

            </select>

        </div>

        <!-- TOTAL CAPACITY -->

        <div id="capacity-field">

            <label>
                Total Capacity
            </label>

            <input
                type="number"
                name="total_capacity"
                id="total_capacity"
                min="0"
                placeholder="Example: 6"
                value="<?= htmlspecialchars(
                    $old["total_capacity"]
                ) ?>"
            >

        </div>

        <!-- PEOPLE NEEDED -->

        <div id="people-needed-field">

            <label>
                People Needed
            </label>

            <input
                type="number"
                name="people_needed"
                id="people_needed"
                min="0"
                value="<?= htmlspecialchars(
                    $old["people_needed"]
                ) ?>"
            >

        </div>

        <!-- AVAILABLE BEDS -->

        <div id="available-beds-field">

            <label>
                Available Beds
            </label>

            <input
                type="number"
                name="available_beds"
                id="available_beds"
                min="0"
                placeholder="Example: 6"
                value="<?= htmlspecialchars(
                    $old["available_beds"]
                ) ?>"
            >

        </div>

        <!-- CONTACT PHONE -->

        <div id="contact-phone-field">

            <label>
                Contact Phone
            </label>

            <input
                type="tel"
                name="contact_phone"
                id="contact_phone"
                maxlength="20"
                placeholder="9876543210"
                value="<?= htmlspecialchars(
                    $old["contact_phone"]
                ) ?>"
            >

        </div>

        <!-- STATUS -->

        <div id="status-field">

            <label>
                Property Status
            </label>

            <select
                name="status"
                id="status"
            >

                <option
                    value="available"
                    <?= $old["status"] === "available"
                        ? "selected"
                        : "" ?>
                >
                    Available
                </option>

                <option
                    value="occupied"
                    <?= $old["status"] === "occupied"
                        ? "selected"
                        : "" ?>
                >
                    Occupied
                </option>

                <option
                    value="inactive"
                    <?= $old["status"] === "inactive"
                        ? "selected"
                        : "" ?>
                >
                    Inactive
                </option>

            </select>

        </div>

    </div>

</div>

<!-- =====================================================
     PHOTOS
====================================================== -->

<div class="card">

    <h2>
        📷 Property Photos
    </h2>

    <div class="upload-box">

        <label>

            Choose Property Photos

            <span class="required">
                *
            </span>

        </label>

        <input
            type="file"
            name="property_images[]"
            id="property_images"
            accept="image/jpeg,image/png,image/webp"
            multiple
            required
        >

        <div class="help">

            Select up to 8 photos.

            JPG, PNG or WEBP.

            Maximum 5 MB per photo.

        </div>

        <div
            id="preview-container"
            class="preview-container"
        ></div>

    </div>

</div>

<!-- =====================================================
     BUTTONS
====================================================== -->

<div class="card">

    <div class="submit-area">

        <a
            href="owner_dashboard.php"
            class="btn btn-secondary"
        >
            ← Cancel
        </a>

        <button
            type="submit"
            class="btn btn-primary"
        >
            Publish Property
        </button>

    </div>

</div>

</form>

</div>

<script>

/* =========================================================
   DYNAMIC PROPERTY DETAILS
========================================================= */

const listingTypeSelect =
    document.querySelector(
        'select[name="listing_type"]'
    );

const roomTypeSelect =
    document.getElementById(
        "room_type"
    );

const roomTypeLabel =
    document.getElementById(
        "room-type-label"
    );

const accommodationField =
    document.getElementById(
        "accommodation-field"
    );

const foodField =
    document.getElementById(
        "food-field"
    );

const capacityField =
    document.getElementById(
        "capacity-field"
    );

const peopleNeededField =
    document.getElementById(
        "people-needed-field"
    );



const accommodationInput =
    document.getElementById(
        "accommodation_type"
    );

const foodInput =
    document.getElementById(
        "food_available"
    );

const capacityInput =
    document.getElementById(
        "total_capacity"
    );

const peopleNeededInput =
    document.getElementById(
        "people_needed"
    );


/* =========================================================
   ENTIRE FLAT OPTIONS
========================================================= */

const entireFlatRoomOptions = `

    <option value="">
        Select type
    </option>

    <option value="1 BHK">
        1 BHK
    </option>

    <option value="2 BHK">
        2 BHK
    </option>

    <option value="3 BHK">
        3 BHK
    </option>

    <option value="4 BHK">
        4 BHK
    </option>

    <option value="Other">
        Other
    </option>

`;

/* =========================================================
   ROOMMATE REQUIRED OPTIONS
========================================================= */

const roommateRoomOptions = `

    <option value="">
        Select type
    </option>

    <option value="single">
        Single Room
    </option>

    <option value="double">
        Double Sharing
    </option>

    <option value="triple">
        Triple Sharing
    </option>

    <option value="shared">
        Shared Room
    </option>

    <option value="1 BHK">
        1 BHK
    </option>

    <option value="2 BHK">
        2 BHK
    </option>

    <option value="3 BHK">
        3 BHK
    </option>

    <option value="4 BHK">
        4 BHK
    </option>

    <option value="Other">
        Other
    </option>

`;

/* =========================================================
   PG OPTIONS
========================================================= */

const pgRoomOptions = `

    <option value="">
        Select PG room type
    </option>

    <option value="1_person">
        Single Person per Room
    </option>

    <option value="2_persons">
        2 Persons per Room
    </option>

    <option value="3_persons">
        3 Persons per Room
    </option>

    <option value="4_persons">
        4 Persons per Room
    </option>

`;

/* =========================================================
   UPDATE PROPERTY FIELDS
========================================================= */

function updatePropertyFields()
{

    const type =
        listingTypeSelect.value;

    /* -----------------------------------------------------
       SHOW EVERYTHING FIRST
    ----------------------------------------------------- */

    accommodationField.style.display = "";

    foodField.style.display = "";

    capacityField.style.display = "";

    peopleNeededField.style.display = "";

   

    accommodationInput.disabled = false;

    foodInput.disabled = false;

    capacityInput.disabled = false;

    peopleNeededInput.disabled = false;


    /* =====================================================
       PG
    ===================================================== */

    if (type === "pg") {

        roomTypeLabel.textContent =
            "PG Room Size / Type";

        const oldRoomValue =
            roomTypeSelect.value;

        roomTypeSelect.innerHTML =
            pgRoomOptions;

        if (
            [
                "1_person",
                "2_persons",
                "3_persons",
                "4_persons"
            ].includes(oldRoomValue)
        ) {

            roomTypeSelect.value =
                oldRoomValue;

        } else {

            roomTypeSelect.value = "";
        }

        accommodationField.style.display =
            "none";

        capacityField.style.display =
            "none";

        occupantsField.style.display =
            "none";

        peopleNeededField.style.display =
            "none";

        accommodationInput.value =
            "";

        capacityInput.value =
            "";

        occupantsInput.value =
            "0";

        peopleNeededInput.value =
            "0";

        accommodationInput.disabled =
            true;

        capacityInput.disabled =
            true;

        occupantsInput.disabled =
            true;

        peopleNeededInput.disabled =
            true;
    }

    /* =====================================================
       ENTIRE FLAT
    ===================================================== */

    else if (
        type === "entire_flat"
    ) {

        roomTypeLabel.textContent =
            "Room / Flat Type";

        const oldRoomValue =
            roomTypeSelect.value;

        /*
         * IMPORTANT:
         *
         * Entire Flat has ONLY:
         *
         * 1 BHK
         * 2 BHK
         * 3 BHK
         * 4 BHK
         * Other
         *
         * No Single Room.
         * No Double Sharing.
         * No Triple Sharing.
         * No Shared Room.
         */

        roomTypeSelect.innerHTML =
            entireFlatRoomOptions;

        if (
            [
                "1 BHK",
                "2 BHK",
                "3 BHK",
                "4 BHK",
                "Other"
            ].includes(oldRoomValue)
        ) {

            roomTypeSelect.value =
                oldRoomValue;

        } else {

            roomTypeSelect.value =
                "";
        }

        foodField.style.display =
            "none";

        accommodationField.style.display =
            "none";

        peopleNeededField.style.display =
            "none";

        foodInput.value =
            "";

        accommodationInput.value =
            "";

        peopleNeededInput.value =
            "0";

        foodInput.disabled =
            true;

        accommodationInput.disabled =
            true;

        peopleNeededInput.disabled =
            true;
    }

    /* =====================================================
       ROOMMATE REQUIRED
    ===================================================== */

    else if (
        type === "roommate_required"
    ) {

        roomTypeLabel.textContent =
            "Room / Flat Type";

        const oldRoomValue =
            roomTypeSelect.value;

        roomTypeSelect.innerHTML =
            roommateRoomOptions;

        roomTypeSelect.value =
            oldRoomValue;
    }

    /* =====================================================
       NOTHING SELECTED
    ===================================================== */

    else {

        roomTypeLabel.textContent =
            "Room / Flat Type";

        roomTypeSelect.innerHTML = `

            <option value="">
                Select type
            </option>

        `;

        roomTypeSelect.value =
            "";
    }
}

/* =========================================================
   LISTING TYPE CHANGE
========================================================= */

listingTypeSelect.addEventListener(
    "change",
    updatePropertyFields
);

/* =========================================================
   INITIAL LOAD
========================================================= */

updatePropertyFields();

/* =========================================================
   IMAGE PREVIEW
========================================================= */

const imageInput =
    document.getElementById(
        "property_images"
    );

const previewContainer =
    document.getElementById(
        "preview-container"
    );

imageInput.addEventListener(
    "change",
    function () {

        previewContainer.innerHTML =
            "";

        const files =
            Array.from(this.files);

        if (files.length > 8) {

            alert(
                "You can select a maximum of 8 photos."
            );

            this.value =
                "";

            return;
        }

        files.forEach(
            function (file) {

                const allowedTypes = [

                    "image/jpeg",

                    "image/png",

                    "image/webp"

                ];

                if (
                    !allowedTypes.includes(
                        file.type
                    )
                ) {
                    return;
                }

                if (
                    file.size >
                    5 * 1024 * 1024
                ) {
                    return;
                }

                const reader =
                    new FileReader();

                reader.onload =
                    function (event) {

                        const item =
                            document.createElement(
                                "div"
                            );

                        item.className =
                            "preview-item";

                        const image =
                            document.createElement(
                                "img"
                            );

                        image.src =
                            event.target.result;

                        item.appendChild(
                            image
                        );

                        previewContainer.appendChild(
                            item
                        );
                    };

                reader.readAsDataURL(
                    file
                );
            }
        );
    }
);

</script>

</body>

</html>