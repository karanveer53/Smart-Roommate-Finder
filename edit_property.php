<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";


if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "owner"
) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];


$listing_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;

if ($listing_id <= 0) {
    header("Location: my_properties.php");
    exit;
}

/* =========================================================
   HELPER
========================================================= */

function e($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

/* =========================================================
   FETCH PROPERTY
========================================================= */

$stmt = $pdo->prepare("
    SELECT *
    FROM listings
    WHERE id = ?
      AND user_id = ?
    LIMIT 1
");

$stmt->execute([
    $listing_id,
    $user_id
]);

$listing = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$listing) {
    die(
        "Property not found or you are not authorized to edit it."
    );
}

$message = "";
$message_type = "";


$old = [];


if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $old = $_POST;

    /* -----------------------------------------------------
       FORM DATA
    ----------------------------------------------------- */

    $title = trim(
        $_POST["title"] ?? ""
    );

    $description = trim(
        $_POST["description"] ?? ""
    );

    $amenities = trim(
        $_POST["amenities"] ?? ""
    );

    $listing_type = trim(
        $_POST["listing_type"] ?? ""
    );

    $location = trim(
        $_POST["location"] ?? ""
    );

    $rent = trim(
        $_POST["rent"] ?? ""
    );

    $room_type = trim(
        $_POST["room_type"] ?? ""
    );

    $accommodation_type = trim(
        $_POST["accommodation_type"] ?? ""
    );

    $food_available = trim(
        $_POST["food_available"] ?? ""
    );

    $gender_preference = trim(
        $_POST["gender_preference"] ?? ""
    );

    $total_capacity = trim(
        $_POST["total_capacity"] ?? ""
    );

    $current_occupants = trim(
        $_POST["current_occupants"] ?? "0"
    );

    $people_needed = trim(
        $_POST["people_needed"] ?? "0"
    );

    $total_beds = trim(
        $_POST["total_beds"] ?? ""
    );

    $available_beds = trim(
        $_POST["available_beds"] ?? ""
    );

    $contact_phone = trim(
        $_POST["contact_phone"] ?? ""
    );

    $status = trim(
        $_POST["status"] ?? "available"
    );

    /* -----------------------------------------------------
       VALIDATION
    ----------------------------------------------------- */

    $errors = [];

    if ($title === "") {
        $errors[] =
            "Property title is required.";
    }

    if ($location === "") {
        $errors[] =
            "Location is required.";
    }

    if (
        $rent === "" ||
        !is_numeric($rent) ||
        (float) $rent < 0
    ) {
        $errors[] =
            "Please enter a valid rent.";
    }

    /* -----------------------------------------------------
       LISTING TYPE
    ----------------------------------------------------- */

    $allowed_listing_types = [
        "pg",
        "entire_flat",
        "roommate_required"
    ];

    if (
        !in_array(
            $listing_type,
            $allowed_listing_types,
            true
        )
    ) {
        $errors[] =
            "Invalid listing type.";
    }

    /* -----------------------------------------------------
       STATUS
    ----------------------------------------------------- */

    $allowed_status = [
        "available",
        "occupied",
        "inactive"
    ];

    if (
        !in_array(
            $status,
            $allowed_status,
            true
        )
    ) {
        $errors[] =
            "Invalid property status.";
    }

    /* -----------------------------------------------------
       PHONE
    ----------------------------------------------------- */

    if ($contact_phone === "") {

        $errors[] =
            "Contact phone is required.";

    } elseif (
        !preg_match(
            '/^[0-9+\-\s()]{7,20}$/',
            $contact_phone
        )
    ) {

        $errors[] =
            "Invalid contact phone number.";
    }


    $numeric_values = [

        "Current Occupants" =>
            $current_occupants,

        "People Needed" =>
            $people_needed,

        "Total Beds" =>
            $total_beds,

        "Available Beds" =>
            $available_beds,

        "Total Capacity" =>
            $total_capacity
    ];

    foreach (
        $numeric_values as $field => $value
    ) {

        if (
            $value !== "" &&
            (
                !ctype_digit(
                    (string) $value
                ) ||
                (int) $value < 0
            )
        ) {

            $errors[] =
                $field .
                " must be a valid number.";
        }
    }


    /* -----------------------------------------------------
       PG
    ----------------------------------------------------- */

    if ($listing_type === "pg") {

        $allowed_pg_rooms = [
            "",
            "1_person",
            "2_persons",
            "3_persons",
            "4_persons"
        ];

        if (
            !in_array(
                $room_type,
                $allowed_pg_rooms,
                true
            )
        ) {
            $errors[] =
                "Invalid PG room type.";
        }

        $accommodation_type = "";
        $total_capacity = "";
        $people_needed = "0";
        $current_occupants = "0";

        $allowed_food = [
            "",
            "yes",
            "no"
        ];

        if (
            !in_array(
                $food_available,
                $allowed_food,
                true
            )
        ) {
            $errors[] =
                "Invalid food availability.";
        }
    }

    /* -----------------------------------------------------
       ENTIRE FLAT
    ----------------------------------------------------- */

    elseif ($listing_type === "entire_flat") {

        $food_available = "";
        $accommodation_type = "";
        $people_needed = "0";

        /*
         * ENTIRE FLAT ALLOWS ONLY:
         *
         * 1 BHK
         * 2 BHK
         * 3 BHK
         * 4 BHK
         * Other
         */

        $allowed_flat_rooms = [
            "",
            "1 BHK",
            "2 BHK",
            "3 BHK",
            "4 BHK",
            "Other"
        ];

        if (
            !in_array(
                $room_type,
                $allowed_flat_rooms,
                true
            )
        ) {
            $errors[] =
                "Invalid room / flat type.";
        }
    }

    /* -----------------------------------------------------
       ROOMMATE REQUIRED
    ----------------------------------------------------- */

    elseif (
        $listing_type === "roommate_required"
    ) {

        $allowed_roommate_rooms = [
            "",
            "1 BHK",
            "2 BHK",
            "3 BHK",
            "4 BHK",
            "Other"
        ];

        if (
            !in_array(
                $room_type,
                $allowed_roommate_rooms,
                true
            )
        ) {
            $errors[] =
                "Invalid room / flat type.";
        }

        $allowed_food = [
            "",
            "yes",
            "no"
        ];

        if (
            !in_array(
                $food_available,
                $allowed_food,
                true
            )
        ) {
            $errors[] =
                "Invalid food availability.";
        }

        $allowed_accommodation = [
            "",
            "boys",
            "girls",
            "coed"
        ];

        if (
            !in_array(
                $accommodation_type,
                $allowed_accommodation,
                true
            )
        ) {
            $errors[] =
                "Invalid accommodation type.";
        }
    }

    /* =====================================================
       UPDATE DATABASE
    ===================================================== */

    if (empty($errors)) {

        try {

            $stmt = $pdo->prepare("
                UPDATE listings
                SET
                    title = ?,
                    description = ?,
                    amenities = ?,
                    listing_type = ?,
                    location = ?,
                    rent = ?,
                    room_type = ?,
                    accommodation_type = ?,
                    food_available = ?,
                    gender_preference = ?,
                    total_capacity = ?,
                    current_occupants = ?,
                    people_needed = ?,
                    total_beds = ?,
                    available_beds = ?,
                    contact_phone = ?,
                    status = ?
                WHERE id = ?
                  AND user_id = ?
            ");

            $stmt->execute([

                $title,

                $description,

                $amenities,

                $listing_type,

                $location,

                (float) $rent,

                $room_type !== ""
                    ? $room_type
                    : null,

                $accommodation_type !== ""
                    ? $accommodation_type
                    : null,

                $food_available !== ""
                    ? $food_available
                    : null,

                $gender_preference !== ""
                    ? $gender_preference
                    : null,

                $total_capacity !== ""
                    ? (int) $total_capacity
                    : null,

                (int) $current_occupants,

                (int) $people_needed,

                $total_beds !== ""
                    ? (int) $total_beds
                    : null,

                $available_beds !== ""
                    ? (int) $available_beds
                    : null,

                $contact_phone,

                $status,

                $listing_id,

                $user_id
            ]);

            header(
                "Location: my_properties.php?updated=1"
            );

            exit;

        } catch (PDOException $e) {

            $message =
                "Unable to update property. Please try again.";

            $message_type =
                "error";
        }

    } else {

        $message =
            implode("<br>", $errors);

        $message_type =
            "error";
    }
}

/* =========================================================
   CURRENT VALUES
========================================================= */

$current = [

    "title" =>
        $old["title"]
        ?? $listing["title"],

    "description" =>
        $old["description"]
        ?? $listing["description"],

    "amenities" =>
        $old["amenities"]
        ?? $listing["amenities"],

    "listing_type" =>
        $old["listing_type"]
        ?? $listing["listing_type"],

    "location" =>
        $old["location"]
        ?? $listing["location"],

    "rent" =>
        $old["rent"]
        ?? $listing["rent"],

    "room_type" =>
        $old["room_type"]
        ?? $listing["room_type"],

    "accommodation_type" =>
        $old["accommodation_type"]
        ?? $listing["accommodation_type"],

    "food_available" =>
        $old["food_available"]
        ?? $listing["food_available"],

    "gender_preference" =>
        $old["gender_preference"]
        ?? $listing["gender_preference"],

    "total_capacity" =>
        $old["total_capacity"]
        ?? $listing["total_capacity"],

    "current_occupants" =>
        $old["current_occupants"]
        ?? $listing["current_occupants"],

    "people_needed" =>
        $old["people_needed"]
        ?? $listing["people_needed"],

    "total_beds" =>
        $old["total_beds"]
        ?? $listing["total_beds"],

    "available_beds" =>
        $old["available_beds"]
        ?? $listing["available_beds"],

    "contact_phone" =>
        $old["contact_phone"]
        ?? $listing["contact_phone"],

    "status" =>
        $old["status"]
        ?? $listing["status"]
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
    Edit Property | Smart Roommate Finder
</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background: #f4f7fb;

    color: #222;
}

.container {
    width: 92%;

    max-width: 1000px;

    margin: 40px auto;
}

.card {
    background: white;

    padding: 30px;

    border-radius: 12px;

    box-shadow:
        0 3px 15px
        rgba(0,0,0,0.08);
}

h1 {
    margin-top: 0;

    margin-bottom: 25px;
}

.form-grid {
    display: grid;

    grid-template-columns:
        repeat(2, 1fr);

    gap: 20px;
}

.form-group {
    display: flex;

    flex-direction: column;
}

.form-group.full {
    grid-column: 1 / -1;
}

label {
    font-weight: bold;

    margin-bottom: 7px;
}

input,
select,
textarea {
    width: 100%;

    padding: 11px;

    border:
        1px solid #d1d5db;

    border-radius: 7px;

    font-size: 15px;
}

textarea {
    min-height: 120px;

    resize: vertical;
}

.btn-row {
    display: flex;

    gap: 12px;

    margin-top: 25px;
}

.btn {
    padding: 12px 20px;

    border: none;

    border-radius: 7px;

    cursor: pointer;

    text-decoration: none;

    font-weight: bold;
}

.btn-primary {
    background: #2563eb;

    color: white;
}

.btn-secondary {
    background: #64748b;

    color: white;
}

.message {
    padding: 14px;

    border-radius: 8px;

    margin-bottom: 20px;
}

.message.error {
    background: #fee2e2;

    color: #991b1b;
}

@media (max-width: 700px) {

    .form-grid {
        grid-template-columns: 1fr;
    }

    .form-group.full {
        grid-column: auto;
    }
}

</style>

</head>

<body>

<div class="container">

<div class="card">

<h1>
    Edit Property
</h1>

<?php if ($message !== ""): ?>

<div class="message <?= e($message_type) ?>">

    <?= $message ?>

</div>

<?php endif; ?>

<form method="POST">

<?= csrf_input(); ?>

<div class="form-grid">

<!-- PROPERTY TITLE -->

<div class="form-group">

<label>
    Property Title
</label>

<input
    type="text"
    name="title"
    value="<?= e($current["title"]) ?>"
    required
>

</div>

<!-- LISTING TYPE -->

<div class="form-group">

<label>
    Listing Type
</label>

<select
    name="listing_type"
    id="listing_type"
    required
>

<option value="">
    Select Listing Type
</option>

<option
    value="entire_flat"
    <?= $current["listing_type"] === "entire_flat"
        ? "selected"
        : "" ?>
>
    Entire Flat
</option>

<option
    value="roommate_required"
    <?= $current["listing_type"] === "roommate_required"
        ? "selected"
        : "" ?>
>
    Roommate Required
</option>

<option
    value="pg"
    <?= $current["listing_type"] === "pg"
        ? "selected"
        : "" ?>
>
    PG
</option>

</select>

</div>

<!-- LOCATION -->

<div class="form-group full">

<label>
    Location
</label>

<input
    type="text"
    name="location"
    value="<?= e($current["location"]) ?>"
    required
>

</div>

<!-- RENT -->

<div class="form-group">

<label>
    Monthly Rent
</label>

<input
    type="number"
    name="rent"
    min="0"
    step="0.01"
    value="<?= e($current["rent"]) ?>"
    required
>

</div>

<!-- ROOM TYPE -->

<div class="form-group">

<label id="room-type-label">
    Room / Flat Type
</label>

<select
    name="room_type"
    id="room_type"
>
</select>

</div>

<!-- ACCOMMODATION -->

<div
    class="form-group"
    id="accommodation-field"
>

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
    <?= $current["accommodation_type"] === "boys"
        ? "selected"
        : "" ?>
>
    Boys
</option>

<option
    value="girls"
    <?= $current["accommodation_type"] === "girls"
        ? "selected"
        : "" ?>
>
    Girls
</option>

<option
    value="coed"
    <?= $current["accommodation_type"] === "coed"
        ? "selected"
        : "" ?>
>
    Co-ed
</option>

</select>

</div>

<!-- FOOD -->

<div
    class="form-group"
    id="food-field"
>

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
    <?= $current["food_available"] === "yes"
        ? "selected"
        : "" ?>
>
    Yes
</option>

<option
    value="no"
    <?= $current["food_available"] === "no"
        ? "selected"
        : "" ?>
>
    No
</option>

<option
    value="optional"
    <?= $current["food_available"] === "optional"
        ? "selected"
        : "" ?>
>
    Optional
</option>

</select>

</div>

<!-- GENDER -->

<div class="form-group">

<label>
    Gender Preference
</label>

<select
    name="gender_preference"
>

<option value="">
    Select
</option>

<option
    value="male"
    <?= $current["gender_preference"] === "male"
        ? "selected"
        : "" ?>
>
    Male
</option>

<option
    value="female"
    <?= $current["gender_preference"] === "female"
        ? "selected"
        : "" ?>
>
    Female
</option>

<option
    value="any"
    <?= $current["gender_preference"] === "any"
        ? "selected"
        : "" ?>
>
    Any
</option>

</select>

</div>

<!-- TOTAL CAPACITY -->

<div
    class="form-group"
    id="capacity-field"
>

<label>
    Total Capacity
</label>

<input
    type="number"
    name="total_capacity"
    id="total_capacity"
    min="0"
    value="<?= e($current["total_capacity"]) ?>"
>

</div>

<!-- CURRENT OCCUPANTS -->

<div
    class="form-group"
    id="current-occupants-field"
>

<label>
    Current Occupants
</label>

<input
    type="number"
    name="current_occupants"
    id="current_occupants"
    min="0"
    value="<?= e($current["current_occupants"]) ?>"
>

</div>

<!-- PEOPLE NEEDED -->

<div
    class="form-group"
    id="people-needed-field"
>

<label>
    People Needed
</label>

<input
    type="number"
    name="people_needed"
    id="people_needed"
    min="0"
    value="<?= e($current["people_needed"]) ?>"
>

</div>



<!-- PHONE -->

<div class="form-group">

<label>
    Contact Phone
</label>

<input
    type="text"
    name="contact_phone"
    value="<?= e($current["contact_phone"]) ?>"
>

</div>

<!-- STATUS -->

<div class="form-group">

<label>
    Property Status
</label>

<select name="status">

<option
    value="available"
    <?= $current["status"] === "available"
        ? "selected"
        : "" ?>
>
    Available
</option>

<option
    value="occupied"
    <?= $current["status"] === "occupied"
        ? "selected"
        : "" ?>
>
    Occupied
</option>

<option
    value="inactive"
    <?= $current["status"] === "inactive"
        ? "selected"
        : "" ?>
>
    Inactive
</option>

</select>

</div>

<!-- DESCRIPTION -->

<div class="form-group full">

<label>
    Description
</label>

<textarea
    name="description"
><?= e($current["description"]) ?></textarea>

</div>

<!-- AMENITIES -->

<div class="form-group full">

<label>
    Amenities
</label>

<input
    type="text"
    name="amenities"
    value="<?= e($current["amenities"]) ?>"
    placeholder="WiFi, Parking, Laundry..."
>

</div>

</div>

<div class="btn-row">

<a
    href="my_properties.php"
    class="btn btn-secondary"
>
    Cancel
</a>

<button
    type="submit"
    class="btn btn-primary"
>
    Update Property
</button>

</div>

</form>

</div>

</div>

<script>

/* =========================================================
   ELEMENTS
========================================================= */

const listingTypeSelect =
    document.getElementById(
        "listing_type"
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

const currentOccupantsField =
    document.getElementById(
        "current-occupants-field"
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

const currentOccupantsInput =
    document.getElementById(
        "current_occupants"
    );

const peopleNeededInput =
    document.getElementById(
        "people_needed"
    );

/* =========================================================
   SAVED DATABASE VALUE
========================================================= */

const savedRoomType =
    <?= json_encode(
        $current["room_type"]
    ) ?>;

/* =========================================================
   ENTIRE FLAT OPTIONS
========================================================= */

const entireFlatOptions = `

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
   PG OPTIONS
========================================================= */

const pgOptions = `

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
   ROOMMATE OPTIONS
========================================================= */

const roommateOptions = `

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
   SHOW FIELD
========================================================= */

function showField(field, input)
{
    field.style.display = "";

    if (input) {
        input.disabled = false;
    }
}

/* =========================================================
   HIDE FIELD
========================================================= */

function hideField(field, input)
{
    field.style.display = "none";

    if (input) {
        input.disabled = true;
    }
}

/* =========================================================
   UPDATE FIELDS
========================================================= */

function updateFields()
{
    const type =
        listingTypeSelect.value.trim();

    /* =====================================================
       SHOW ALL FIRST
    ===================================================== */

    showField(
        accommodationField,
        accommodationInput
    );

    showField(
        foodField,
        foodInput
    );

    showField(
        capacityField,
        capacityInput
    );

    showField(
        currentOccupantsField,
        currentOccupantsInput
    );

    showField(
        peopleNeededField,
        peopleNeededInput
    );

    /* =====================================================
       PG
    ===================================================== */

    if (type === "pg") {

        roomTypeLabel.textContent =
            "PG Room Size / Type";

        roomTypeSelect.innerHTML =
            pgOptions;

        if (
            [
                "1_person",
                "2_persons",
                "3_persons",
                "4_persons"
            ].includes(savedRoomType)
        ) {

            roomTypeSelect.value =
                savedRoomType;

        } else {

            roomTypeSelect.value = "";
        }

        hideField(
            accommodationField,
            accommodationInput
        );

        hideField(
            capacityField,
            capacityInput
        );

        hideField(
            currentOccupantsField,
            currentOccupantsInput
        );

        hideField(
            peopleNeededField,
            peopleNeededInput
        );

        accommodationInput.value = "";
        capacityInput.value = "";
        currentOccupantsInput.value = "0";
        peopleNeededInput.value = "0";

        return;
    }

    /* =====================================================
       ENTIRE FLAT
    ===================================================== */

    if (type === "entire_flat") {

        roomTypeLabel.textContent =
            "Room / Flat Type";

        /*
         * IMPORTANT:
         *
         * This dropdown is rebuilt completely.
         *
         * There are NO:
         *
         * Single Room
         * Double Sharing
         * Triple Sharing
         * Shared Room
         *
         * options here.
         */

        roomTypeSelect.innerHTML =
            entireFlatOptions;

        if (
            savedRoomType === "1 BHK" ||
            savedRoomType === "2 BHK" ||
            savedRoomType === "3 BHK" ||
            savedRoomType === "4 BHK" ||
            savedRoomType === "Other"
        ) {

            roomTypeSelect.value =
                savedRoomType;

        } else {

            roomTypeSelect.value =
                "";
        }

        hideField(
            foodField,
            foodInput
        );

        hideField(
            accommodationField,
            accommodationInput
        );

        hideField(
            peopleNeededField,
            peopleNeededInput
        );

        foodInput.value = "";
        accommodationInput.value = "";
        peopleNeededInput.value = "0";

        return;
    }

    /* =====================================================
       ROOMMATE REQUIRED
    ===================================================== */

    if (type === "roommate_required") {

        roomTypeLabel.textContent =
            "Room / Flat Type";

        roomTypeSelect.innerHTML =
            roommateOptions;

        roomTypeSelect.value =
            savedRoomType;

        return;
    }

    /* =====================================================
       NOTHING SELECTED
    ===================================================== */

    roomTypeLabel.textContent =
        "Room / Flat Type";

    roomTypeSelect.innerHTML = `
        <option value="">
            Select type
        </option>
    `;

    roomTypeSelect.value = "";
}

/* =========================================================
   LISTING TYPE CHANGE
========================================================= */

listingTypeSelect.addEventListener(
    "change",
    function () {

        /*
         * Get the NEWLY selected value
         * and rebuild the dropdown.
         */

        updateFields();
    }
);

/* =========================================================
   INITIAL LOAD
========================================================= */

updateFields();

</script>

</body>

</html>