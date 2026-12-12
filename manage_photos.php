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
// SELECT PROPERTY
// --------------------------------------------------

$selected_listing_id = isset($_GET["listing_id"])
    ? (int) $_GET["listing_id"]
    : 0;


// --------------------------------------------------
// DELETE IMAGE
// --------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["delete_image"])
) {

    // CSRF protection
    verify_csrf();

    $image_id = isset($_POST["image_id"])
        ? (int) $_POST["image_id"]
        : 0;

    if ($image_id <= 0) {

        $message = "Invalid image.";
        $message_type = "error";

    } else {

        // Make sure image belongs to owner's property.

        $stmt = $pdo->prepare("
            SELECT li.id
            FROM listing_images li
            INNER JOIN listings l
                ON li.listing_id = l.id
            WHERE li.id = ?
            AND l.user_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $image_id,
            $owner_id
        ]);

        $image = $stmt->fetch();

        if (!$image) {

            $message = "Image not found.";
            $message_type = "error";

        } else {

            $stmt = $pdo->prepare("
                DELETE FROM listing_images
                WHERE id = ?
            ");

            $stmt->execute([
                $image_id
            ]);

            $message =
                "Photo deleted successfully.";

            $message_type = "success";
        }
    }
}


// --------------------------------------------------
// UPLOAD PHOTOS
// --------------------------------------------------

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["upload_photos"])
) {

    // CSRF protection
    verify_csrf();

    $listing_id = isset($_POST["listing_id"])
        ? (int) $_POST["listing_id"]
        : 0;


    // ----------------------------------------------
    // CHECK PROPERTY
    // ----------------------------------------------

    $stmt = $pdo->prepare("
        SELECT id, title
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

    } elseif (
        !isset($_FILES["photos"]) ||
        empty($_FILES["photos"]["name"][0])
    ) {

        $message =
            "Please select at least one photo.";

        $message_type = "error";

    } else {

        // ------------------------------------------
        // COUNT CURRENT PHOTOS
        // ------------------------------------------

        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM listing_images
            WHERE listing_id = ?
        ");

        $stmt->execute([
            $listing_id
        ]);

        $current_count =
            (int) $stmt->fetchColumn();


        $files = $_FILES["photos"];

        $file_count = count($files["name"]);

        $max_images = 8;

        $remaining =
            $max_images - $current_count;


        if ($remaining <= 0) {

            $message =
                "This property already has the maximum of 8 photos.";

            $message_type = "error";

        } else {

            $uploaded = 0;
            $errors = [];


            // --------------------------------------
            // MIME DETECTOR
            // --------------------------------------

            $finfo = new finfo(FILEINFO_MIME_TYPE);


            for (
                $i = 0;
                $i < $file_count && $uploaded < $remaining;
                $i++
            ) {

                // ----------------------------------
                // CHECK UPLOAD ERROR
                // ----------------------------------

                if (
                    $files["error"][$i]
                    !== UPLOAD_ERR_OK
                ) {

                    $errors[] =
                        $files["name"][$i]
                        . " could not be uploaded.";

                    continue;
                }


                // ----------------------------------
                // CHECK FILE SIZE
                // ----------------------------------

                $max_size =
                    5 * 1024 * 1024;


                if (
                    $files["size"][$i]
                    > $max_size
                ) {

                    $errors[] =
                        $files["name"][$i]
                        . " is larger than 5 MB.";

                    continue;
                }


                // ----------------------------------
                // READ FILE
                // ----------------------------------

                $tmp_name =
                    $files["tmp_name"][$i];


                $image_data =
                    file_get_contents($tmp_name);


                if ($image_data === false) {

                    $errors[] =
                        $files["name"][$i]
                        . " could not be read.";

                    continue;
                }


                // ----------------------------------
                // DETECT REAL MIME TYPE
                // ----------------------------------

                $mime_type =
                    $finfo->file($tmp_name);


                $allowed_types = [
                    "image/jpeg",
                    "image/png",
                    "image/webp"
                ];


                if (
                    !in_array(
                        $mime_type,
                        $allowed_types,
                        true
                    )
                ) {

                    $errors[] =
                        $files["name"][$i]
                        . " is not a valid JPG, PNG or WEBP image.";

                    continue;
                }


                // ----------------------------------
                // ORIGINAL FILE NAME
                // ----------------------------------

                $original_name =
                    basename(
                        $files["name"][$i]
                    );


                // ----------------------------------
                // INSERT INTO DATABASE
                // ----------------------------------

                try {

                    $stmt = $pdo->prepare("
                        INSERT INTO listing_images
                        (
                            listing_id,
                            mime_type,
                            original_name,
                            image_data
                        )
                        VALUES
                        (
                            ?,
                            ?,
                            ?,
                            ?
                        )
                    ");


                    $stmt->bindValue(
                        1,
                        $listing_id,
                        PDO::PARAM_INT
                    );

                    $stmt->bindValue(
                        2,
                        $mime_type,
                        PDO::PARAM_STR
                    );

                    $stmt->bindValue(
                        3,
                        $original_name,
                        PDO::PARAM_STR
                    );

                    $stmt->bindValue(
                        4,
                        $image_data,
                        PDO::PARAM_LOB
                    );

                    $stmt->execute();


                    $uploaded++;

                } catch (PDOException $e) {

                    $errors[] =
                        $files["name"][$i]
                        . " could not be saved.";
                }
            }


            // --------------------------------------
            // RESULT
            // --------------------------------------

            if ($uploaded > 0) {

                $message =
                    $uploaded
                    . " photo(s) uploaded successfully.";

                if (!empty($errors)) {

                    $message .=
                        " Some photos could not be uploaded.";
                }

                $message_type = "success";

            } else {

                $message =
                    "No photos were uploaded.";

                $message_type = "error";
            }
        }
    }


    // Keep selected property after upload.
    $selected_listing_id = $listing_id;
}


// --------------------------------------------------
// FETCH OWNER PROPERTIES
// --------------------------------------------------

$stmt = $pdo->prepare("
    SELECT
        id,
        title,
        location,
        listing_type
    FROM listings
    WHERE user_id = ?
    ORDER BY created_at DESC
");

$stmt->execute([
    $owner_id
]);

$properties = $stmt->fetchAll();


// --------------------------------------------------
// FETCH SELECTED PROPERTY
// --------------------------------------------------

$selected_property = null;

if ($selected_listing_id > 0) {

    $stmt = $pdo->prepare("
        SELECT
            id,
            title,
            location,
            listing_type
        FROM listings
        WHERE id = ?
        AND user_id = ?
        LIMIT 1
    ");

    $stmt->execute([
        $selected_listing_id,
        $owner_id
    ]);

    $selected_property =
        $stmt->fetch();
}


// --------------------------------------------------
// FETCH PHOTOS
// --------------------------------------------------

$photos = [];

if ($selected_property) {

    $stmt = $pdo->prepare("
        SELECT
            id,
            mime_type,
            original_name,
            uploaded_at
        FROM listing_images
        WHERE listing_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([
        $selected_listing_id
    ]);

    $photos = $stmt->fetchAll();
}


// --------------------------------------------------
// ESCAPE FUNCTION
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

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    Manage Property Photos - Smart Roommate Finder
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

.header-links {
    display: flex;
    gap: 18px;
    align-items: center;
}

.header-links a {
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.logout {
    background: white;
    color: #2563eb !important;
    padding: 8px 14px;
    border-radius: 7px;
}


/* CONTAINER */

.container {
    width: 1100px;
    max-width: 92%;
    margin: 35px auto;
}

.page-title {
    margin-bottom: 8px;
}

.subtitle {
    color: #6b7280;
    margin-bottom: 30px;
}


/* MESSAGE */

.message {
    padding: 14px 18px;
    border-radius: 9px;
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


/* PROPERTY SELECTOR */

.selector {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow:
        0 5px 20px rgba(0,0,0,0.06);
    margin-bottom: 25px;
}

.selector h2 {
    margin-top: 0;
}

.selector form {
    display: flex;
    gap: 12px;
    align-items: end;
}

.form-group {
    flex: 1;
}

.form-group label {
    display: block;
    font-weight: bold;
    margin-bottom: 7px;
}

.form-group select {
    width: 100%;
    padding: 12px;
    border: 1px solid #d1d5db;
    border-radius: 8px;
    font-size: 14px;
    background: white;
}


.btn {
    display: inline-block;
    border: none;
    padding: 12px 18px;
    border-radius: 8px;
    cursor: pointer;
    text-decoration: none;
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


/* PROPERTY */

.property-box {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow:
        0 5px 20px rgba(0,0,0,0.06);
    margin-bottom: 25px;
}

.property-box h2 {
    margin-top: 0;
    margin-bottom: 7px;
}

.property-location {
    color: #6b7280;
}

.property-type {
    display: inline-block;
    margin-top: 10px;
    padding: 6px 10px;
    border-radius: 20px;
    background: #dbeafe;
    color: #1e40af;
    font-size: 12px;
    font-weight: bold;
}


/* UPLOAD */

.upload-box {
    background: #f9fafb;
    border: 2px dashed #cbd5e1;
    border-radius: 12px;
    padding: 25px;
    margin-top: 20px;
    text-align: center;
}

.upload-box input {
    margin-top: 15px;
    max-width: 100%;
}

.upload-info {
    color: #6b7280;
    font-size: 13px;
    margin-top: 10px;
}


/* PHOTOS */

.photo-title {
    margin-top: 30px;
    margin-bottom: 18px;
}

.photos-grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fill, minmax(220px, 1fr));
    gap: 20px;
}

.photo-card {
    background: white;
    border-radius: 12px;
    overflow: hidden;
    box-shadow:
        0 5px 18px rgba(0,0,0,0.07);
}

.photo-card img {
    width: 100%;
    height: 180px;
    object-fit: cover;
    display: block;
}

.photo-info {
    padding: 15px;
}

.photo-name {
    font-size: 13px;
    font-weight: bold;
    word-break: break-word;
    margin-bottom: 7px;
}

.photo-date {
    font-size: 12px;
    color: #6b7280;
    margin-bottom: 12px;
}

.delete-btn {
    width: 100%;
    background: #dc2626;
    color: white;
}

.delete-btn:hover {
    background: #b91c1c;
}


/* EMPTY */

.empty {
    background: white;
    padding: 45px;
    text-align: center;
    border-radius: 14px;
    color: #6b7280;
}


/* RESPONSIVE */

@media (max-width: 700px) {

    .header {
        flex-direction: column;
        gap: 12px;
        padding: 15px 20px;
        text-align: center;
    }

    .header-links {
        flex-wrap: wrap;
        justify-content: center;
    }

    .selector form {
        flex-direction: column;
        align-items: stretch;
    }

    .container {
        max-width: 94%;
    }

    .photos-grid {
        grid-template-columns: 1fr;
    }

}

</style>

</head>


<body>


<!-- HEADER -->

<header class="header">

    <div class="logo">
        🏠 Smart Roommate Finder
    </div>

    <div class="header-links">

        <a href="owner_dashboard.php">
            Dashboard
        </a>

        <a href="my_properties.php">
            My Properties
        </a>

        <a href="logout.php" class="logout">
            Logout
        </a>

    </div>

</header>


<!-- MAIN -->

<main class="container">


    <h1 class="page-title">
        Property Photos
    </h1>

    <p class="subtitle">
        Upload and manage photos for your properties.
    </p>


    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>

        <div class="message <?= e($message_type) ?>">

            <?= e($message) ?>

        </div>

    <?php endif; ?>


    <!-- PROPERTY SELECTOR -->

    <div class="selector">

        <h2>
            Select Property
        </h2>


        <?php if (empty($properties)): ?>

            <div class="empty">

                <p>
                    You don't have any properties yet.
                </p>

                <a
                    href="add_property.php"
                    class="btn btn-primary"
                >
                    Add Property
                </a>

            </div>

        <?php else: ?>

            <form method="GET">

                <div class="form-group">

                    <label for="listing_id">
                        Property
                    </label>

                    <select
                        name="listing_id"
                        id="listing_id"
                        required
                    >

                        <option value="">
                            Select a property
                        </option>

                        <?php foreach (
                            $properties
                            as $property
                        ): ?>

                            <option
                                value="<?= (int) $property["id"] ?>"
                                <?= (
                                    $selected_listing_id
                                    ===
                                    (int) $property["id"]
                                )
                                    ? "selected"
                                    : "" ?>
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


                <button
                    type="submit"
                    class="btn btn-primary"
                >
                    Manage Photos
                </button>

            </form>

        <?php endif; ?>

    </div>


    <?php if ($selected_property): ?>


        <!-- PROPERTY INFORMATION -->

        <div class="property-box">

            <h2>

                <?= e(
                    $selected_property["title"]
                ) ?>

            </h2>

            <div class="property-location">

                📍

                <?= e(
                    $selected_property["location"]
                ) ?>

            </div>

            <span class="property-type">

                <?= e(
                    ucwords(
                        str_replace(
                            "_",
                            " ",
                            $selected_property["listing_type"]
                        )
                    )
                ) ?>

            </span>


            <!-- UPLOAD -->

            <div class="upload-box">

                <h3>
                    Upload New Photos
                </h3>

                <form
                    method="POST"
                    enctype="multipart/form-data"
                >

                    <?= csrf_input() ?>

                    <input
                        type="hidden"
                        name="listing_id"
                        value="<?= (int) $selected_property["id"] ?>"
                    >

                    <input
                        type="file"
                        name="photos[]"
                        accept="image/jpeg,image/png,image/webp"
                        multiple
                        required
                    >

                    <div class="upload-info">

                        JPG, PNG or WEBP —
                        Maximum 5 MB per image —
                        Maximum 8 photos per property.

                    </div>

                    <br>

                    <button
                        type="submit"
                        name="upload_photos"
                        class="btn btn-primary"
                    >
                        📷 Upload Photos
                    </button>

                </form>

            </div>

        </div>


        <!-- PHOTO LIST -->

        <h2 class="photo-title">

            Property Photos
            (<?= count($photos) ?>/8)

        </h2>


        <?php if (empty($photos)): ?>

            <div class="empty">

                <h3>
                    No Photos Yet
                </h3>

                <p>
                    Upload photos using the form above.
                </p>

            </div>

        <?php else: ?>

            <div class="photos-grid">

                <?php foreach ($photos as $photo): ?>

                    <div class="photo-card">

                        <img
                            src="image.php?id=<?= (int) $photo["id"] ?>"
                            alt="<?= e(
                                $photo["original_name"]
                            ) ?>"
                        >


                        <div class="photo-info">

                            <div class="photo-name">

                                <?= e(
                                    $photo["original_name"]
                                ) ?>

                            </div>


                            <div class="photo-date">

                                Uploaded:

                                <?= e(
                                    date(
                                        "d M Y, h:i A",
                                        strtotime(
                                            $photo["uploaded_at"]
                                        )
                                    )
                                ) ?>

                            </div>


                            <form method="POST">

                                <?= csrf_input() ?>

                                <input
                                    type="hidden"
                                    name="image_id"
                                    value="<?= (int) $photo["id"] ?>"
                                >

                                <button
                                    type="submit"
                                    name="delete_image"
                                    class="btn delete-btn"
                                    onclick="return confirm(
                                        'Delete this photo permanently?'
                                    );"
                                >
                                    🗑 Delete Photo
                                </button>

                            </form>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>


    <?php elseif (
        !empty($properties)
        && $selected_listing_id > 0
    ): ?>

        <div class="empty">

            <h3>
                Property Not Found
            </h3>

            <p>
                The selected property does not belong
                to your account.
            </p>

        </div>

    <?php endif; ?>


</main>


</body>

</html>