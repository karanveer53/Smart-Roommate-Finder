<?php

session_start();

require_once "config/database.php";
require_once "includes/csrf.php";

// --------------------------------------------------
// LOGIN CHECK
// --------------------------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// --------------------------------------------------
// OWNER ONLY
// --------------------------------------------------

if (
    !isset($_SESSION["user_role"]) ||
    $_SESSION["user_role"] !== "owner"
) {
    header("Location: login.php");
    exit;
}

$owner_id = (int) $_SESSION["user_id"];

$message = "";
$message_type = "";

// --------------------------------------------------
// DELETE ROOM
// --------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["delete_room"])
) {

    // CSRF protection
    verify_csrf();

    $room_id = isset($_POST["room_id"])
        ? (int) $_POST["room_id"]
        : 0;

    if ($room_id <= 0) {

        $message = "Invalid room.";
        $message_type = "error";

    } else {

        // Make sure the room belongs to a property
        // owned by the logged-in owner.

        $stmt = $pdo->prepare("
            SELECT r.id
            FROM pg_rooms r
            INNER JOIN listings l
                ON r.listing_id = l.id
            WHERE r.id = ?
            AND l.user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $room_id,
            $owner_id
        ]);

        $room = $stmt->fetch();

        if (!$room) {

            $message = "Room not found.";
            $message_type = "error";

        } else {

            $stmt = $pdo->prepare("
                DELETE FROM pg_rooms
                WHERE id = ?
            ");

            $stmt->execute([
                $room_id
            ]);

            $message = "Room deleted successfully.";
            $message_type = "success";
        }
    }
}


// --------------------------------------------------
// ADD ROOM
// --------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["add_room"])
) {

    // CSRF protection
    verify_csrf();

    $listing_id = isset($_POST["listing_id"])
        ? (int) $_POST["listing_id"]
        : 0;

    $room_number = trim($_POST["room_number"] ?? "");

    $capacity = isset($_POST["capacity"])
        ? (int) $_POST["capacity"]
        : 0;

    $occupied_beds = isset($_POST["occupied_beds"])
        ? (int) $_POST["occupied_beds"]
        : 0;

    $rent = isset($_POST["rent"])
        ? (float) $_POST["rent"]
        : 0;

    $status = $_POST["status"] ?? "available";


    // ----------------------------------------------
    // VALIDATION
    // ----------------------------------------------

    if ($listing_id <= 0) {

        $message = "Please select a property.";
        $message_type = "error";

    } elseif ($room_number === "") {

        $message = "Room number is required.";
        $message_type = "error";

    } elseif ($capacity <= 0) {

        $message = "Capacity must be greater than 0.";
        $message_type = "error";

    } elseif ($occupied_beds < 0) {

        $message = "Occupied beds cannot be negative.";
        $message_type = "error";

    } elseif ($occupied_beds > $capacity) {

        $message =
            "Occupied beds cannot be greater than room capacity.";

        $message_type = "error";

    } elseif ($rent <= 0) {

        $message = "Rent must be greater than 0.";
        $message_type = "error";

    } elseif (
        !in_array(
            $status,
            ["available", "full", "maintenance"],
            true
        )
    ) {

        $message = "Invalid room status.";
        $message_type = "error";

    } else {

        // ------------------------------------------
        // CHECK PROPERTY OWNERSHIP
        // ------------------------------------------

        $stmt = $pdo->prepare("
            SELECT
                id,
                title,
                listing_type
            FROM listings
            WHERE id = ?
            AND user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $listing_id,
            $owner_id
        ]);

        $listing = $stmt->fetch();

        if (!$listing) {

            $message =
                "Property not found or you do not own it.";

            $message_type = "error";

        } elseif ($listing["listing_type"] !== "pg") {

            $message =
                "Rooms can only be added to PG properties.";

            $message_type = "error";

        } else {

            // --------------------------------------
            // CHECK DUPLICATE ROOM NUMBER
            // --------------------------------------

            $stmt = $pdo->prepare("
                SELECT id
                FROM pg_rooms
                WHERE listing_id = ?
                AND room_number = ?
                LIMIT 1
            ");

            $stmt->execute([
                $listing_id,
                $room_number
            ]);

            $existing_room = $stmt->fetch();

            if ($existing_room) {

                $message =
                    "This room number already exists for this property.";

                $message_type = "error";

            } else {

                // ----------------------------------
                // INSERT ROOM
                // ----------------------------------

                $stmt = $pdo->prepare("
                    INSERT INTO pg_rooms
                    (
                        listing_id,
                        room_number,
                        capacity,
                        occupied_beds,
                        rent,
                        status
                    )
                    VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?,
                        ?,
                        ?
                    )
                ");

                $stmt->execute([
                    $listing_id,
                    $room_number,
                    $capacity,
                    $occupied_beds,
                    $rent,
                    $status
                ]);

                $message =
                    "Room added successfully.";

                $message_type = "success";
            }
        }
    }
}


// --------------------------------------------------
// UPDATE ROOM
// --------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_room"])
) {

    // CSRF protection
    verify_csrf();

    $room_id = isset($_POST["room_id"])
        ? (int) $_POST["room_id"]
        : 0;

    $room_number = trim($_POST["room_number"] ?? "");

    $capacity = isset($_POST["capacity"])
        ? (int) $_POST["capacity"]
        : 0;

    $occupied_beds = isset($_POST["occupied_beds"])
        ? (int) $_POST["occupied_beds"]
        : 0;

    $rent = isset($_POST["rent"])
        ? (float) $_POST["rent"]
        : 0;

    $status = $_POST["status"] ?? "available";


    if ($room_id <= 0) {

        $message = "Invalid room.";
        $message_type = "error";

    } elseif ($room_number === "") {

        $message = "Room number is required.";
        $message_type = "error";

    } elseif ($capacity <= 0) {

        $message = "Capacity must be greater than 0.";
        $message_type = "error";

    } elseif (
        $occupied_beds < 0 ||
        $occupied_beds > $capacity
    ) {

        $message =
            "Occupied beds must be between 0 and capacity.";

        $message_type = "error";

    } elseif ($rent <= 0) {

        $message = "Rent must be greater than 0.";
        $message_type = "error";

    } elseif (
        !in_array(
            $status,
            ["available", "full", "maintenance"],
            true
        )
    ) {

        $message = "Invalid room status.";
        $message_type = "error";

    } else {

        // ------------------------------------------
        // CHECK OWNERSHIP
        // ------------------------------------------

        $stmt = $pdo->prepare("
            SELECT
                r.id,
                r.listing_id
            FROM pg_rooms r
            INNER JOIN listings l
                ON r.listing_id = l.id
            WHERE r.id = ?
            AND l.user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $room_id,
            $owner_id
        ]);

        $room = $stmt->fetch();

        if (!$room) {

            $message = "Room not found.";
            $message_type = "error";

        } else {

            // --------------------------------------
            // CHECK DUPLICATE ROOM NUMBER
            // --------------------------------------

            $stmt = $pdo->prepare("
                SELECT id
                FROM pg_rooms
                WHERE listing_id = ?
                AND room_number = ?
                AND id != ?
                LIMIT 1
            ");

            $stmt->execute([
                $room["listing_id"],
                $room_number,
                $room_id
            ]);

            $duplicate = $stmt->fetch();

            if ($duplicate) {

                $message =
                    "Another room already uses this room number.";

                $message_type = "error";

            } else {

                // ----------------------------------
                // UPDATE
                // ----------------------------------

                $stmt = $pdo->prepare("
                    UPDATE pg_rooms
                    SET
                        room_number = ?,
                        capacity = ?,
                        occupied_beds = ?,
                        rent = ?,
                        status = ?
                    WHERE id = ?
                ");

                $stmt->execute([
                    $room_number,
                    $capacity,
                    $occupied_beds,
                    $rent,
                    $status,
                    $room_id
                ]);

                $message =
                    "Room updated successfully.";

                $message_type = "success";
            }
        }
    }
}


// --------------------------------------------------
// FETCH OWNER PG PROPERTIES
// --------------------------------------------------

$stmt = $pdo->prepare("
    SELECT
        id,
        title,
        location,
        rent
    FROM listings
    WHERE user_id = ?
    AND listing_type = 'pg'
    ORDER BY created_at DESC
");

$stmt->execute([
    $owner_id
]);

$pg_properties = $stmt->fetchAll();


// --------------------------------------------------
// FETCH OWNER ROOMS
// --------------------------------------------------

$stmt = $pdo->prepare("
    SELECT
        r.id,
        r.listing_id,
        r.room_number,
        r.capacity,
        r.occupied_beds,
        r.rent,
        r.status,
        l.title AS property_title
    FROM pg_rooms r
    INNER JOIN listings l
        ON r.listing_id = l.id
    WHERE l.user_id = ?
    ORDER BY l.title ASC, r.room_number ASC
");

$stmt->execute([
    $owner_id
]);

$rooms = $stmt->fetchAll();


// --------------------------------------------------
// ESCAPE
// --------------------------------------------------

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

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Manage Rooms - Smart Roommate Finder</title>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, sans-serif;
    background: #f5f7fb;
    color: #1f2937;
}

/* HEADER */

.header {
    background: #111827;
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

.header a {
    color: white;
    text-decoration: none;
    margin-left: 20px;
}

/* CONTAINER */

.container {
    max-width: 1200px;
    margin: 40px auto;
    padding: 0 20px;
}

h1 {
    margin-bottom: 8px;
}

.subtitle {
    color: #6b7280;
    margin-bottom: 30px;
}

/* MESSAGE */

.message {
    padding: 14px 18px;
    border-radius: 8px;
    margin-bottom: 25px;
    font-weight: bold;
}

.success {
    background: #dcfce7;
    color: #166534;
}

.error {
    background: #fee2e2;
    color: #991b1b;
}

/* ADD ROOM */

.add-box {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.06);
    margin-bottom: 35px;
}

.add-box h2 {
    margin-top: 0;
    margin-bottom: 20px;
}

/* FORM */

.form-grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(200px, 1fr));
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    font-weight: bold;
    margin-bottom: 7px;
}

.form-group input,
.form-group select {
    padding: 11px 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
}

.form-group input:focus,
.form-group select:focus {
    outline: none;
    border-color: #2563eb;
}

/* BUTTON */

.btn {
    border: none;
    padding: 11px 18px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
    font-size: 14px;
}

.btn-primary {
    background: #2563eb;
    color: white;
}

.btn-primary:hover {
    background: #1d4ed8;
}

.btn-edit {
    background: #f59e0b;
    color: white;
}

.btn-delete {
    background: #dc2626;
    color: white;
}

/* TABLE */

.table-box {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.06);
    overflow-x: auto;
}

.table-box h2 {
    margin-top: 0;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
}

th {
    background: #f3f4f6;
    text-align: left;
    padding: 13px;
    font-size: 14px;
}

td {
    padding: 13px;
    border-top: 1px solid #e5e7eb;
    vertical-align: middle;
}

.actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

/* STATUS */

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
}

.status-available {
    background: #dcfce7;
    color: #166534;
}

.status-full {
    background: #fee2e2;
    color: #991b1b;
}

.status-maintenance {
    background: #fef3c7;
    color: #92400e;
}

/* EDIT */

.edit-form {
    display: none;
    margin-top: 15px;
    padding: 18px;
    background: #f9fafb;
    border-radius: 10px;
}

.edit-form.show {
    display: block;
}

.edit-grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(160px, 1fr));
    gap: 12px;
}

.edit-grid input,
.edit-grid select {
    padding: 9px;
    border: 1px solid #d1d5db;
    border-radius: 7px;
}

/* EMPTY */

.empty {
    padding: 35px;
    text-align: center;
    color: #6b7280;
}

/* MOBILE */

@media(max-width: 700px) {

    .header {
        padding: 15px 20px;
        flex-direction: column;
        gap: 12px;
    }

    .header a {
        margin-left: 8px;
    }

}

</style>

</head>

<body>

<!-- HEADER -->

<div class="header">

    <div class="logo">
        🏠 Smart Roommate Finder
    </div>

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


<!-- MAIN -->

<div class="container">

    <h1>
        Manage PG Rooms
    </h1>

    <p class="subtitle">
        Add, update and manage rooms and beds
        for your PG properties.
    </p>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?= e($message_type) ?>">

            <?= e($message) ?>

        </div>

    <?php endif; ?>


    <!-- ADD ROOM -->

    <div class="add-box">

        <h2>
            Add New Room
        </h2>


        <?php if (empty($pg_properties)): ?>

            <div class="empty">

                <p>
                    You don't have any PG properties yet.
                </p>

                <a
                    href="add_property.php"
                    class="btn btn-primary"
                >
                    Add PG Property
                </a>

            </div>

        <?php else: ?>


            <form method="POST">

                <?= csrf_input() ?>

                <div class="form-grid">


                    <!-- PROPERTY -->

                    <div class="form-group">

                        <label>
                            PG Property
                        </label>

                        <select
                            name="listing_id"
                            required
                        >

                            <option value="">
                                Select Property
                            </option>

                            <?php foreach (
                                $pg_properties
                                as $property
                            ): ?>

                                <option
                                    value="<?= (int) $property["id"] ?>"
                                >

                                    <?= e(
                                        $property["title"]
                                    ) ?>

                                    —

                                    <?= e(
                                        $property["location"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- ROOM NUMBER -->

                    <div class="form-group">

                        <label>
                            Room Number
                        </label>

                        <input
                            type="text"
                            name="room_number"
                            placeholder="Example: 101"
                            required
                        >

                    </div>


                    <!-- CAPACITY -->

                    <div class="form-group">

                        <label>
                            Capacity
                        </label>

                        <input
                            type="number"
                            name="capacity"
                            min="1"
                            placeholder="Example: 3"
                            required
                        >

                    </div>


                    <!-- OCCUPIED -->

                    <div class="form-group">

                        <label>
                            Occupied Beds
                        </label>

                        <input
                            type="number"
                            name="occupied_beds"
                            min="0"
                            value="0"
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
                            min="1"
                            step="0.01"
                            placeholder="Example: 7500"
                            required
                        >

                    </div>


                    <!-- STATUS -->

                    <div class="form-group">

                        <label>
                            Status
                        </label>

                        <select name="status">

                            <option value="available">
                                Available
                            </option>

                            <option value="full">
                                Full
                            </option>

                            <option value="maintenance">
                                Maintenance
                            </option>

                        </select>

                    </div>


                </div>

                <br>

                <button
                    type="submit"
                    name="add_room"
                    class="btn btn-primary"
                >
                    + Add Room
                </button>

            </form>


        <?php endif; ?>

    </div>


    <!-- ROOM LIST -->

    <div class="table-box">

        <h2>
            Your PG Rooms
        </h2>


        <?php if (empty($rooms)): ?>

            <div class="empty">

                <p>
                    No rooms have been added yet.
                </p>

            </div>

        <?php else: ?>


            <table>

                <thead>

                    <tr>

                        <th>
                            Property
                        </th>

                        <th>
                            Room
                        </th>

                        <th>
                            Capacity
                        </th>

                        <th>
                            Occupied
                        </th>

                        <th>
                            Available
                        </th>

                        <th>
                            Rent
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Actions
                        </th>

                    </tr>

                </thead>


                <tbody>


                <?php foreach ($rooms as $room): ?>

                    <tr>

                        <td>

                            <?= e(
                                $room["property_title"]
                            ) ?>

                        </td>


                        <td>

                            <?= e(
                                $room["room_number"]
                            ) ?>

                        </td>


                        <td>

                            <?= (int)
                                $room["capacity"]
                            ?>

                        </td>


                        <td>

                            <?= (int)
                                $room["occupied_beds"]
                            ?>

                        </td>


                        <td>

                            <?=
                                max(
                                    0,
                                    (int) $room["capacity"]
                                    -
                                    (int) $room["occupied_beds"]
                                )
                            ?>

                        </td>


                        <td>

                            ₹<?= number_format(
                                (float) $room["rent"],
                                2
                            ) ?>

                        </td>


                        <td>

                            <span
                                class="status status-<?= e(
                                    $room["status"]
                                ) ?>"
                            >

                                <?= e(
                                    ucfirst(
                                        $room["status"]
                                    )
                                ) ?>

                            </span>

                        </td>


                        <td>

                            <div class="actions">


                                <!-- EDIT BUTTON -->

                                <button
                                    type="button"
                                    class="btn btn-edit"
                                    onclick="toggleEdit(
                                        <?= (int) $room["id"] ?>
                                    )"
                                >
                                    Edit
                                </button>


                                <!-- DELETE FORM -->

                                <form
                                    method="POST"
                                    style="display:inline;"
                                >

                                    <?= csrf_input() ?>

                                    <input
                                        type="hidden"
                                        name="room_id"
                                        value="<?= (int) $room["id"] ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="delete_room"
                                        class="btn btn-delete"
                                        onclick="return confirm(
                                            'Delete this room?'
                                        );"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </div>


                            <!-- EDIT FORM -->

                            <div
                                id="edit-<?= (int) $room["id"] ?>"
                                class="edit-form"
                            >

                                <form method="POST">

                                    <?= csrf_input() ?>

                                    <input
                                        type="hidden"
                                        name="room_id"
                                        value="<?= (int) $room["id"] ?>"
                                    >


                                    <div class="edit-grid">


                                        <input
                                            type="text"
                                            name="room_number"
                                            value="<?= e(
                                                $room["room_number"]
                                            ) ?>"
                                            required
                                        >


                                        <input
                                            type="number"
                                            name="capacity"
                                            min="1"
                                            value="<?= (int)
                                                $room["capacity"] ?>"
                                            required
                                        >


                                        <input
                                            type="number"
                                            name="occupied_beds"
                                            min="0"
                                            value="<?= (int)
                                                $room["occupied_beds"] ?>"
                                            required
                                        >


                                        <input
                                            type="number"
                                            name="rent"
                                            min="1"
                                            step="0.01"
                                            value="<?= e(
                                                $room["rent"]
                                            ) ?>"
                                            required
                                        >


                                        <select name="status">

                                            <option
                                                value="available"
                                                <?= $room["status"]
                                                    === "available"
                                                    ? "selected"
                                                    : "" ?>
                                            >
                                                Available
                                            </option>

                                            <option
                                                value="full"
                                                <?= $room["status"]
                                                    === "full"
                                                    ? "selected"
                                                    : "" ?>
                                            >
                                                Full
                                            </option>

                                            <option
                                                value="maintenance"
                                                <?= $room["status"]
                                                    === "maintenance"
                                                    ? "selected"
                                                    : "" ?>
                                            >
                                                Maintenance
                                            </option>

                                        </select>


                                    </div>

                                    <br>

                                    <button
                                        type="submit"
                                        name="update_room"
                                        class="btn btn-primary"
                                    >
                                        Save Changes
                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                <?php endforeach; ?>


                </tbody>

            </table>


        <?php endif; ?>

    </div>

</div>


<script>

function toggleEdit(id)
{
    const box =
        document.getElementById("edit-" + id);

    if (!box) {
        return;
    }

    box.classList.toggle("show");
}

</script>


</body>

</html>