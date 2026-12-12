<?php

session_start();

require_once "config/database.php";

// --------------------------------------------------
// Check Login
// --------------------------------------------------

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

// --------------------------------------------------
// Get Image ID
// --------------------------------------------------

$image_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;

if ($image_id <= 0) {
    http_response_code(400);
    exit("Invalid image ID.");
}

// --------------------------------------------------
// Fetch Image
// --------------------------------------------------

try {

    $stmt = $pdo->prepare(
        "SELECT
            image_data,
            mime_type,
            original_name
         FROM listing_images
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([$image_id]);

    $image = $stmt->fetch();

} catch (PDOException $e) {

    http_response_code(500);
    exit("Unable to download image.");
}

// --------------------------------------------------
// Check Image
// --------------------------------------------------

if (!$image) {

    http_response_code(404);
    exit("Image not found.");
}

// --------------------------------------------------
// Validate MIME Type
// --------------------------------------------------

$allowed_mime_types = [
    "image/jpeg",
    "image/png",
    "image/webp"
];

if (
    !in_array(
        $image["mime_type"],
        $allowed_mime_types,
        true
    )
) {

    http_response_code(415);
    exit("Unsupported image type.");
}

// --------------------------------------------------
// Check Image Data
// --------------------------------------------------

if (empty($image["image_data"])) {

    http_response_code(404);
    exit("Image data not found.");
}

// --------------------------------------------------
// Safe Download Filename
// --------------------------------------------------

$original_name =
    $image["original_name"] ?? "property-image";

$extension = "";

switch ($image["mime_type"]) {

    case "image/jpeg":
        $extension = ".jpg";
        break;

    case "image/png":
        $extension = ".png";
        break;

    case "image/webp":
        $extension = ".webp";
        break;
}

$download_name =
    preg_replace(
        "/[^a-zA-Z0-9._-]/",
        "_",
        $original_name
    );

if ($download_name === "") {
    $download_name = "property-image";
}

if (
    !preg_match(
        "/\.(jpg|jpeg|png|webp)$/i",
        $download_name
    )
) {
    $download_name .= $extension;
}

// --------------------------------------------------
// Download Headers
// --------------------------------------------------

header(
    "Content-Type: " . $image["mime_type"]
);

header(
    "Content-Length: " .
    strlen($image["image_data"])
);

header(
    'Content-Disposition: attachment; filename="' .
    $download_name .
    '"'
);

header(
    "X-Content-Type-Options: nosniff"
);

echo $image["image_data"];

exit;

?>