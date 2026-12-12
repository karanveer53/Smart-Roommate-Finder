<?php

require_once "config/database.php";

/*
|--------------------------------------------------------------------------
| Get Image ID
|--------------------------------------------------------------------------
*/

$image_id = isset($_GET["id"])
    ? (int) $_GET["id"]
    : 0;

/*
|--------------------------------------------------------------------------
| Validate Image ID
|--------------------------------------------------------------------------
*/

if ($image_id <= 0) {

    http_response_code(400);

    exit("Invalid image ID.");
}

/*
|--------------------------------------------------------------------------
| Get Image From Database
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare(
        "SELECT
            image_data,
            mime_type
         FROM listing_images
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->execute([
        $image_id
    ]);

    $image = $stmt->fetch();

} catch (PDOException $e) {

    http_response_code(500);

    exit("Unable to load image.");
}

/*
|--------------------------------------------------------------------------
| Check Image Exists
|--------------------------------------------------------------------------
*/

if (!$image) {

    http_response_code(404);

    exit("Image not found.");
}

/*
|--------------------------------------------------------------------------
| Validate MIME Type
|--------------------------------------------------------------------------
*/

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

/*
|--------------------------------------------------------------------------
| Check Image Data
|--------------------------------------------------------------------------
*/

if (
    empty($image["image_data"])
) {

    http_response_code(404);

    exit("Image data not found.");
}

/*
|--------------------------------------------------------------------------
| Send Image Headers
|--------------------------------------------------------------------------
*/

header(
    "Content-Type: " .
    $image["mime_type"]
);

header(
    "Content-Length: " .
    strlen($image["image_data"])
);

header(
    "Cache-Control: public, max-age=86400"
);

header(
    "X-Content-Type-Options: nosniff"
);

/*
|--------------------------------------------------------------------------
| Output Image
|--------------------------------------------------------------------------
*/

echo $image["image_data"];

exit;

?>