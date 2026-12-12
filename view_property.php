<?php



session_start();



require_once "config/database.php";

require_once "includes/csrf.php";



require_once "includes/email_encryption.php";

/* =========================================================

   LOGIN CHECK

========================================================= */



if (!isset($_SESSION["user_id"])) {



    header("Location: login.php");

    exit;



}



$user_id = (int)$_SESSION["user_id"];



$user_role = $_SESSION["user_role"] ?? "";





/* =========================================================

   PROPERTY ID

   Accept both:

   view_property.php?id=5

   view_property.php?listing_id=5

========================================================= */



$listing_id = 0;



if (isset($_GET["id"]) && is_numeric($_GET["id"])) {



    $listing_id = (int)$_GET["id"];



} elseif (

    isset($_GET["listing_id"]) &&

    is_numeric($_GET["listing_id"])

) {



    $listing_id = (int)$_GET["listing_id"];



}





if ($listing_id <= 0) {



    header("Location: find_accommodation.php");

    exit;



}





/* =========================================================

   HELPER

========================================================= */



function e($value)

{



    return htmlspecialchars(

        (string)$value,

        ENT_QUOTES,

        "UTF-8"

    );



}





/* =========================================================

   ROOM TYPE LABEL

========================================================= */



function roomTypeLabel($room_type)

{



    $labels = [



        "1_person" =>

            "Single Person per Room",



        "2_persons" =>

            "2 Persons per Room",



        "3_persons" =>

            "3 Persons per Room",



        "4_persons" =>

            "4 Persons per Room",



        "single" =>

            "Single Room",



        "double" =>

            "Double Sharing",



        "triple" =>

            "Triple Sharing",



        "shared" =>

            "Shared Room",



        "1 BHK" =>

            "1 BHK",



        "2 BHK" =>

            "2 BHK",



        "3 BHK" =>

            "3 BHK",



        "4 BHK" =>

            "4 BHK",



        "Other" =>

            "Other"



    ];



    $room_type = (string)$room_type;



    return $labels[$room_type]

        ??

        (

            $room_type !== ""

                ? $room_type

                : "Not specified"

        );



}





/* =========================================================

   LISTING TYPE LABEL

========================================================= */



function listingTypeLabel($listing_type)

{



    $labels = [



        "pg" =>

            "PG",



        "entire_flat" =>

            "Entire Flat",



        "roommate_required" =>

            "Roommate Required"



    ];



    return $labels[$listing_type]

        ??

        ucfirst(

            str_replace(

                "_",

                " ",

                $listing_type

            )

        );



}





/* =========================================================

   FETCH PROPERTY

========================================================= */



$stmt = $pdo->prepare("



    SELECT



        l.*,



        u.name AS owner_name,



        u.email AS owner_email,



        p.phone AS owner_phone



    FROM listings l



    INNER JOIN users u

        ON l.user_id = u.id



    LEFT JOIN profiles p

        ON l.user_id = p.user_id



    WHERE l.id = ?



    LIMIT 1



");



$stmt->execute([

    $listing_id

]);



$property =

    $stmt->fetch(PDO::FETCH_ASSOC);



// Decrypt the owner's email for display.

// Supports both encrypted emails and older plaintext emails.

if ($property && !empty($property["owner_email"])) {



    $storedEmail = $property["owner_email"];



    try {



        $decryptedEmail = decryptEmail($storedEmail);



        if (filter_var($decryptedEmail, FILTER_VALIDATE_EMAIL)) {



            $property["owner_email"] = $decryptedEmail;



        } else {



            $property["owner_email"] = $storedEmail;



        }



    } catch (Throwable $e) {



        // Keep the original value if it is a legacy plaintext email.

        $property["owner_email"] = $storedEmail;



    }



}

/* =========================================================

   PROPERTY NOT FOUND

========================================================= */



if (!$property) {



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

            Property Not Found | Smart Roommate Finder

        </title>



        <style>



            * {

                box-sizing: border-box;

            }



            body {



                margin: 0;



                min-height: 100vh;



                display: flex;



                align-items: center;



                justify-content: center;



                font-family:

                    Arial,

                    sans-serif;



                background: #f5f7fb;



                color: #1f2937;



            }



            .error-card {



                width:

                    min(

                        480px,

                        calc(100% - 30px)

                    );



                background: white;



                padding: 40px 30px;



                border-radius: 20px;



                text-align: center;



                box-shadow:

                    0 15px 40px

                    rgba(0,0,0,0.08);



            }



            .icon {



                width: 70px;



                height: 70px;



                margin: 0 auto 20px;



                border-radius: 20px;



                display: flex;



                align-items: center;



                justify-content: center;



                background: #eef3ff;



                font-size: 34px;



            }



            h1 {



                margin: 0 0 10px;



                font-size: 24px;



            }



            p {



                color: #6b7280;



                font-size: 14px;



                line-height: 1.6;



            }



            .button {



                display: inline-block;



                margin-top: 15px;



                padding: 12px 20px;



                border-radius: 9px;



                background: #315efb;



                color: white;



                text-decoration: none;



                font-weight: bold;



                font-size: 13px;



            }



        </style>



    </head>



    <body>



        <div class="error-card">



            <div class="icon">

                🏠

            </div>



            <h1>

                Property Not Found

            </h1>



            <p>



                The property you are trying to

                view does not exist or is no

                longer available.



            </p>



            <p>



                Property ID:

                <strong>

                    <?= (int)$listing_id ?>

                </strong>



            </p>



            



        </div>



    </body>



    </html>



    <?php



    exit;



}





/* =========================================================

   FETCH IMAGES

========================================================= */



$stmt = $pdo->prepare("



    SELECT



        id,



        mime_type,



        original_name



    FROM listing_images



    WHERE listing_id = ?



    ORDER BY id ASC



");



$stmt->execute([

    $listing_id

]);



$images =

    $stmt->fetchAll(PDO::FETCH_ASSOC);





/* =========================================================

   CHECK FAVORITE

========================================================= */



$is_favorite = false;



if ($user_role === "student") {



    $stmt = $pdo->prepare("



        SELECT id



        FROM favorites



        WHERE user_id = ?



        AND listing_id = ?



        LIMIT 1



    ");



    $stmt->execute([



        $user_id,



        $listing_id



    ]);



    if ($stmt->fetch()) {



        $is_favorite = true;



    }



}





/* =========================================================

   CHECK EXISTING REQUEST

========================================================= */



$has_request = false;



$request_status = "";



if ($user_role === "student") {



    $stmt = $pdo->prepare("



        SELECT



            id,



            status



        FROM requests



        WHERE student_id = ?



        AND listing_id = ?



        LIMIT 1



    ");



    $stmt->execute([



        $user_id,



        $listing_id



    ]);



    $request =

        $stmt->fetch(PDO::FETCH_ASSOC);



    if ($request) {



        $has_request = true;



        $request_status =

            $request["status"];



    }



}





/* =========================================================
   OWNER CONTACT PERMISSION
========================================================= */

$can_view_owner_contact =
    (
        $user_role === "owner" &&
        (int)$property["user_id"] === $user_id
    ) ||
    (
        $user_role === "student" &&
        $request_status === "accepted"
    );


/* =========================================================

   REVIEW SUMMARY

========================================================= */



$total_reviews = 0;



$average_rating = 0;



try {



    $stmt = $pdo->prepare("



        SELECT



            COUNT(*) AS total_reviews,



            COALESCE(

                AVG(rating),

                0

            ) AS average_rating



        FROM reviews



        WHERE listing_id = ?



    ");



    $stmt->execute([

        $listing_id

    ]);



    $review_summary =

        $stmt->fetch(PDO::FETCH_ASSOC);



    if ($review_summary) {



        $total_reviews =

            (int)$review_summary[

                "total_reviews"

            ];



        $average_rating =

            (float)$review_summary[

                "average_rating"

            ];



    }



} catch (PDOException $e) {



    $total_reviews = 0;



    $average_rating = 0;



}





/* =========================================================

   AMENITIES

========================================================= */



$amenities = [];



if (!empty($property["amenities"])) {



    $amenities = array_filter(



        array_map(

            "trim",

            explode(

                ",",

                $property["amenities"]

            )

        )



    );



}





/* =========================================================

   VARIABLES

========================================================= */



$listing_type =

    $property["listing_type"];



$status_class =

    "status-" .

    $property["status"];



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



    <?= e($property["title"]) ?>



    | Smart Roommate Finder



</title>





<link

    rel="preconnect"

    href="https://fonts.googleapis.com"

>



<link

    rel="preconnect"

    href="https://fonts.gstatic.com"

    crossorigin

>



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



body {



    margin: 0;



    font-family:

        "Inter",

        Arial,

        sans-serif;



    background: #f6f8fc;



    color: #1f2937;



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



    background: white;



    border-bottom:

        1px solid #e6eaf1;



    position: sticky;



    top: 0;



    z-index: 1000;



}





.header-inner {



    width:

        min(

            1180px,

            calc(100% - 40px)

        );



    height: 100%;



    margin: auto;



    display: flex;



    align-items: center;



    justify-content: space-between;



}





.logo {



    display: flex;



    align-items: center;



    gap: 10px;



    color: #1f2a40;



    font-size: 18px;



    font-weight: 800;



}





.logo-icon {



    width: 42px;



    height: 42px;



    border-radius: 13px;



    display: flex;



    align-items: center;



    justify-content: center;



    background:

        linear-gradient(

            135deg,

            #315efb,

            #7047e8

        );



    color: white;



    font-size: 20px;



}





.logo span {



    color: #315efb;



}





.header-actions {



    display: flex;



    align-items: center;



    gap: 8px;



}





.nav-link {



    padding: 9px 12px;



    border-radius: 9px;



    color: #667085;



    font-size: 11px;



    font-weight: 700;



}





.nav-link:hover {



    background: #eef3ff;



    color: #315efb;



}





.back-button {



    padding: 10px 15px;



    border-radius: 9px;



    background: #eef3ff;



    color: #315efb;



    font-size: 11px;



    font-weight: 800;



}





/* =========================================================

   CONTAINER

========================================================= */



.container {



    width:

        min(

            1180px,

            calc(100% - 40px)

        );



    margin: auto;



    padding: 30px 0 60px;



}





/* =========================================================

   TITLE

========================================================= */



.title-card {



    background: white;



    border:

        1px solid #e5e9f1;



    border-radius: 18px;



    padding: 25px;



    margin-bottom: 18px;



    box-shadow:

        0 7px 25px

        rgba(30,45,80,0.05);



}





.title-row {



    display: flex;



    justify-content: space-between;



    align-items: flex-start;



    gap: 20px;
    }


.title-card h1 {



    margin-bottom: 9px;



    color: #1e293b;



    font-size: 28px;



    font-weight: 800;



}





.location {



    color: #7b8798;



    font-size: 11px;



}





.badges {



    display: flex;



    gap: 7px;



    flex-wrap: wrap;



}





.badge {



    padding: 8px 12px;



    border-radius: 20px;



    font-size: 9px;



    font-weight: 800;



}





.type-badge {



    background: #eef3ff;



    color: #3154d7;



}





.status-available {



    background: #e8f8f0;



    color: #138a59;



}





.status-occupied {



    background: #fff0f0;



    color: #c62828;



}





.status-inactive {



    background: #eef0f4;



    color: #596579;



}





/* =========================================================

   GALLERY

========================================================= */



.gallery {



    background: white;



    padding: 12px;



    border-radius: 18px;



    border:

        1px solid #e5e9f1;



    margin-bottom: 20px;



    box-shadow:

        0 7px 25px

        rgba(30,45,80,0.05);



}





.gallery-grid {



    display: grid;



    grid-template-columns:

        2fr 1fr 1fr;



    grid-template-rows:

        180px 180px;



    gap: 8px;



}





.gallery-item {



    overflow: hidden;



    position: relative;



    border-radius: 12px;



    background: #edf1f6;



}





.gallery-item:first-child {



    grid-row: 1 / 3;



}





.gallery-item img {



    width: 100%;



    height: 100%;



    object-fit: cover;



    display: block;



    transition: 0.3s ease;



}





.gallery-item:hover img {



    transform: scale(1.05);



}





.no-image {



    height: 360px;



    display: flex;



    align-items: center;



    justify-content: center;



    flex-direction: column;



    gap: 10px;



    color: #8993a4;



    background: #edf1f6;



    border-radius: 12px;



}





.no-image-icon {



    font-size: 50px;



}





/* =========================================================

   MAIN GRID

========================================================= */



.content-grid {



    display: grid;



    grid-template-columns:

        minmax(0, 2fr)

        minmax(300px, 1fr);



    gap: 20px;



}





/* =========================================================

   CARD

========================================================= */



.card {



    background: white;



    border:

        1px solid #e5e9f1;



    border-radius: 17px;



    padding: 23px;



    margin-bottom: 18px;



    box-shadow:

        0 7px 24px

        rgba(30,45,80,0.05);



}





.card h2 {



    margin: 0 0 17px;



    color: #202b3e;



    font-size: 16px;



    font-weight: 800;



}





/* =========================================================

   RENT

========================================================= */



.rent-box {



    padding: 17px;



    border-radius: 12px;



    margin-bottom: 17px;



    background:

        linear-gradient(

            135deg,

            #eef3ff,

            #f7f3ff

        );



    border:

        1px solid #e2e7fb;



}





.rent-label {



    color: #8791a3;



    font-size: 9px;



    margin-bottom: 4px;



}





.rent {



    color: #315efb;



    font-size: 29px;



    font-weight: 800;



}





.rent span {



    color: #8993a4;



    font-size: 10px;



    font-weight: 500;



}





/* =========================================================

   DETAILS

========================================================= */



.details-grid {



    display: grid;



    grid-template-columns:

        repeat(2, 1fr);



    gap: 9px;



}





.detail {



    padding: 13px;



    min-height: 68px;



    border-radius: 10px;



    background: #f8f9fc;



    border:

        1px solid #edf0f4;



}





.detail-label {



    color: #8993a4;



    font-size: 8px;



    margin-bottom: 6px;



}





.detail-value {



    color: #344054;



    font-size: 10px;



    font-weight: 700;



    line-height: 1.4;



}





/* =========================================================

   DESCRIPTION

========================================================= */



.description {



    color: #667085;



    font-size: 11px;



    line-height: 1.8;



}





/* =========================================================

   AMENITIES

========================================================= */



.amenities {



    display: flex;



    flex-wrap: wrap;



    gap: 7px;



}





.amenity {



    padding: 8px 11px;



    border-radius: 20px;



    background: #eef3ff;



    color: #3154d7;



    font-size: 9px;



    font-weight: 700;



}





/* =========================================================

   OWNER

========================================================= */



.owner-profile {



    display: flex;



    align-items: center;



    gap: 12px;



    margin-bottom: 17px;



    padding-bottom: 17px;



    border-bottom:

        1px solid #edf0f4;



}





.owner-avatar {



    width: 52px;



    height: 52px;



    border-radius: 16px;



    display: flex;



    align-items: center;



    justify-content: center;



    background:

        linear-gradient(

            135deg,

            #315efb,

            #7047e8

        );



    color: white;



    font-size: 20px;



    font-weight: 800;



}





.owner-name {



    color: #202b3e;



    font-size: 14px;



    font-weight: 800;



}





.owner-role {



    color: #929baa;



    font-size: 9px;



    margin-top: 4px;



}





.owner-info {



    color: #667085;



    font-size: 10px;



    line-height: 1.8;



}





/* =========================================================

   ACTIONS

========================================================= */



.action-buttons {



    display: flex;



    flex-direction: column;



    gap: 9px;



}





.action-btn {



    width: 100%;



    min-height: 42px;



    display: flex;



    align-items: center;



    justify-content: center;



    border: none;



    border-radius: 9px;



    font-family: inherit;



    font-size: 10px;



    font-weight: 800;



    cursor: pointer;



}





.favorite-btn {



    background: #fff5dc;



    color: #9a6700;



}





.request-btn {



    background:

        linear-gradient(

            135deg,

            #315efb,

            #5548e8

        );



    color: white;



}





.requested-btn {



    background: #eef0f4;



    color: #596579;



    cursor: default;



}





.review-btn {



    background: #eaf8f0;



    color: #148252;



}





/* =========================================================

   REVIEWS

========================================================= */



.review-box {



    display: flex;



    align-items: center;



    justify-content: space-between;



    gap: 15px;



    padding: 15px;



    border-radius: 12px;



    background: #fffaf0;



    border:

        1px solid #f5e8c7;



}





.rating {



    display: flex;



    align-items: center;



    gap: 10px;



}





.rating-number {



    font-size: 25px;



    font-weight: 800;



}





.stars {



    color: #f59e0b;



    font-size: 18px;



}





.review-count {



    color: #929baa;



    font-size: 9px;



    margin-top: 3px;



}





/* =========================================================

   FOOTER

========================================================= */



.footer {



    margin-top: 30px;



    padding-top: 22px;



    border-top:

        1px solid #e5e9f0;



    display: flex;



    justify-content: space-between;



    color: #929baa;



    font-size: 9px;



}





.footer strong {



    color: #253047;



}





/* =========================================================

   RESPONSIVE

========================================================= */



@media (max-width: 950px) {



    .content-grid {



        grid-template-columns: 1fr;



    }



}





@media (max-width: 750px) {



    .header {



        height: auto;



        padding: 12px 0;



    }



    .header-link {



        display: none;



    }



    .title-row {



        flex-direction: column;



    }



    .gallery-grid {



        grid-template-columns:

            1fr 1fr;



        grid-template-rows:

            190px 190px;



    }



    .gallery-item:first-child {



        grid-column: 1 / 3;



        grid-row: auto;



    }



}





@media (max-width: 550px) {



    .container {



        width:

            calc(100% - 24px);



        padding-top: 20px;



    }



    .header-inner {



        width:

            calc(100% - 24px);



    }



    .logo {



        font-size: 14px;



    }



    .logo-icon {



        width: 37px;



        height: 37px;



    }



    .title-card {



        padding: 20px;



    }



    .title-card h1 {



        font-size: 23px;



    }



    .gallery {



        padding: 7px;



    }



    .gallery-grid {



        display: grid;



        grid-template-columns: 1fr;



        grid-template-rows:

            repeat(3, 190px);



    }



    .gallery-item:first-child {



        grid-column: auto;



        grid-row: auto;



    }



    .details-grid {



        grid-template-columns: 1fr;



    }



    .card {



        padding: 19px;



    }



    .review-box {



        flex-direction: column;



        align-items: flex-start;



    }



    .footer {



        flex-direction: column;



        text-align: center;



        gap: 8px;



    }



}



</style>



</head>





<body>





<!-- =========================================================

     HEADER

========================================================= -->



<header class="header">



    <div class="header-inner">





        <a

            href="<?= $user_role === "owner"

                ? "owner_dashboard.php"

                : "student_dashboard.php" ?>"

            class="logo"

        >



            <div class="logo-icon">

                🏠

            </div>



            Smart <span>Roommate</span>



        </a>





        <div class="header-actions">





            <?php if (

                $user_role === "student"

            ): ?>



                <a

                    href="index.php"

                    class="nav-link"

                >

                    Home

                </a>



                <a

                    href="find_accommodation.php"

                    class="nav-link"

                >

                    Accommodation

                </a>



                <a

                    href="find_roommate.php"

                    class="nav-link"

                >

                    Roommates

                </a>



            <?php endif; ?>





            <?php if (

                $user_role === "owner"

            ): ?>



                <a

                    href="owner_dashboard.php"

                    class="nav-link"

                >

                    Dashboard

                </a>



                <a

                    href="my_properties.php"

                    class="nav-link"

                >

                    My Properties

                </a>



            <?php endif; ?>





            <a

                href="<?= $user_role === "owner"

                    ? "my_properties.php"

                    : "find_accommodation.php" ?>"

                class="back-button"

            >



                ← Back



            </a>





        </div>



    </div>



</header>







<!-- =========================================================

     MAIN

========================================================= -->



<div class="container">





    <!-- =====================================================

         TITLE

    ===================================================== -->



    <section class="title-card">





        <div class="title-row">





            <div>



                <h1>



                    <?= e(

                        $property["title"]

                    ) ?>



                </h1>





                <div class="location">



                    📍



                    <?= e(

                        $property["location"]

                    ) ?>



                </div>



            </div>





            <div class="badges">





                <span class="badge type-badge">



                    <?= e(

                        listingTypeLabel(

                            $listing_type

                        )

                    ) ?>



                </span>





                <span

                    class="badge <?= e(

                        $status_class

                    ) ?>"

                >



                    ●



                    <?= e(

                        ucfirst(

                            $property["status"]

                        )

                    ) ?>



                </span>





            </div>





        </div>





    </section>







    <!-- =====================================================

         GALLERY

    ===================================================== -->



    <section class="gallery">





        <?php if (!empty($images)): ?>





            <div class="gallery-grid">





                <?php foreach (

                    $images

                    as $image

                ): ?>





                    <a

                        href="image.php?id=<?= (int)$image["id"] ?>"

                        class="gallery-item"

                        target="_blank"

                    >



                        <img

                            src="image.php?id=<?= (int)$image["id"] ?>"

                            alt="<?= e(

                                $image["original_name"]

                            ) ?>"

                        >



                    </a>





                <?php endforeach; ?>





            </div>





        <?php else: ?>





            <div class="no-image">



                <div class="no-image-icon">

                    🏠

                </div>



                No property images available.



            </div>





        <?php endif; ?>





    </section>







    <!-- =====================================================

         CONTENT

    ===================================================== -->



    <div class="content-grid">





        <!-- =================================================

             LEFT

        ================================================= -->



        <div>





            <!-- PROPERTY DETAILS -->



            <div class="card">



                <h2>

                    Property Details

                </h2>





                <div class="rent-box">



                    <div class="rent-label">

                        Monthly Rent

                    </div>



                    <div class="rent">



                        ₹<?= number_format(

                            (float)$property["rent"],

                            2

                        ) ?>



                        <span>

                            / month

                        </span>



                    </div>



                </div>





                <div class="details-grid">





                    <div class="detail">



                        <div class="detail-label">

                            Listing Type

                        </div>



                        <div class="detail-value">



                            <?= e(

                                listingTypeLabel(

                                    $listing_type

                                )

                            ) ?>



                        </div>



                    </div>





                    <div class="detail">



                        <div class="detail-label">



                            <?php if (

                                $listing_type === "pg"

                            ): ?>



                                PG Room Size / Type



                            <?php else: ?>



                                Room / Flat Type



                            <?php endif; ?>



                        </div>



                        <div class="detail-value">



                            <?= e(

                                roomTypeLabel(

                                    $property[

                                        "room_type"

                                    ]

                                )

                            ) ?>



                        </div>



                    </div>





                    <div class="detail">



                        <div class="detail-label">

                            Gender Preference

                        </div>



                        <div class="detail-value">



                            <?= e(

                                $property[

                                    "gender_preference"

                                ]

                                ? ucfirst(

                                    $property[

                                        "gender_preference"

                                    ]

                                )

                                : "Not specified"

                            ) ?>



                        </div>



                    </div>





                    <?php if (

                        $listing_type === "pg" ||

                        $listing_type ===

                        "roommate_required"

                    ): ?>



                        <div class="detail">



                            <div class="detail-label">

                                Food Available

                            </div>



                            <div class="detail-value">



                                <?= e(

                                    $property[

                                        "food_available"

                                    ]

                                    ? ucfirst(

                                        $property[

                                            "food_available"

                                        ]

                                    )

                                    : "Not specified"

                                ) ?>



                            </div>



                        </div>



                    <?php endif; ?>





                    <?php if (

                        $listing_type ===

                        "roommate_required"

                    ): ?>



                        <div class="detail">



                            <div class="detail-label">

                                Accommodation Type

                            </div>



                            <div class="detail-value">



                                <?= e(

                                    $property[

                                        "accommodation_type"

                                    ]

                                    ? ucfirst(

                                        $property[

                                            "accommodation_type"

                                        ]

                                    )

                                    : "Not specified"

                                ) ?>



                            </div>



                        </div>



                    <?php endif; ?>





                    <?php if (

                        $listing_type !== "pg"

                    ): ?>



                        <div class="detail">



                            <div class="detail-label">

                                Total Capacity

                            </div>



                            <div class="detail-value">



                                <?= e(

                                    $property[

                                        "total_capacity"

                                    ] !== null &&

                                    $property[

                                        "total_capacity"

                                    ] !== ""

                                    ? $property[

                                        "total_capacity"

                                    ]

                                    : "Not specified"

                                ) ?>



                            </div>



                        </div>





                        <div class="detail">



                            <div class="detail-label">

                                Current Occupants

                            </div>



                            <div class="detail-value">



                                <?= e(

                                    $property[

                                        "current_occupants"

                                    ]

                                ) ?>



                            </div>



                        </div>



                    <?php endif; ?>





                    <?php if (

                        $listing_type ===

                        "roommate_required"

                    ): ?>



                        <div class="detail">



                            <div class="detail-label">

                                People Needed

                            </div>



                            <div class="detail-value">



                                <?= e(

                                    $property[

                                        "people_needed"

                                    ]

                                ) ?>



                            </div>



                        </div>



                    <?php endif; ?>





                    <div class="detail">



                        <div class="detail-label">

                            Total Beds

                        </div>



                        <div class="detail-value">



                            <?= e(

                                $property[

                                    "total_beds"

                                ] !== null &&

                                $property[

                                    "total_beds"

                                ] !== ""

                                ? $property[

                                    "total_beds"

                                ]

                                : "Not specified"

                            ) ?>



                        </div>



                    </div>





                    <div class="detail">



                        <div class="detail-label">

                            Available Beds

                        </div>



                        <div class="detail-value">



                            <?= e(

                                $property[

                                    "available_beds"

                                ] !== null &&

                                $property[

                                    "available_beds"

                                ] !== ""

                                ? $property[

                                    "available_beds"

                                ]

                                : "Not specified"

                            ) ?>



                        </div>



                    </div>





                    <?php if ($can_view_owner_contact): ?>
                        <div class="detail">
                            <div class="detail-label">Contact Phone</div>
                            <div class="detail-value">
                                <?= e($property["contact_phone"] ?: "Not provided") ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="detail">



                        <div class="detail-label">

                            Property Status

                        </div>



                        <div class="detail-value">



                            <?= e(

                                ucfirst(

                                    $property[

                                        "status"

                                    ]

                                )

                            ) ?>



                        </div>



                    </div>





                </div>



            </div>







            <!-- DESCRIPTION -->



            <div class="card">



                <h2>

                    About This Property

                </h2>



                <div class="description">



                    <?php if (

                        !empty(

                            trim(

                                (string)

                                $property[

                                    "description"

                                ]

                            )

                        )

                    ): ?>



                        <?= nl2br(

                            e(

                                $property[

                                    "description"

                                ]

                            )

                        ) ?>



                    <?php else: ?>



                        No description has been

                        provided for this property.



                    <?php endif; ?>



                </div>



            </div>







            <!-- AMENITIES -->



            <?php if (!empty($amenities)): ?>



                <div class="card">



                    <h2>

                        Amenities & Facilities

                    </h2>



                    <div class="amenities">



                        <?php foreach (

                            $amenities

                            as $amenity

                        ): ?>



                            <div class="amenity">



                                ✓

                                <?= e(

                                    $amenity

                                ) ?>



                            </div>



                        <?php endforeach; ?>



                    </div>



                </div>



            <?php endif; ?>







            <!-- REVIEWS -->



            <div class="card">



                <h2>

                    Reviews & Ratings

                </h2>





                <div class="review-box">





                    <div class="rating">





                        <div class="rating-number">



                            <?= number_format(

                                $average_rating,

                                1

                            ) ?>



                        </div>





                        <div>



                            <div class="stars">



                                <?php



                                $rounded_rating =

                                    (int)round(

                                        $average_rating

                                    );



                                for (

                                    $i = 1;

                                    $i <= 5;

                                    $i++

                                ) {



                                    echo $i <=

                                        $rounded_rating

                                        ? "★"

                                        : "☆";



                                }



                                ?>



                            </div>





                            <div class="review-count">



                                <?= $total_reviews ?>



                                review<?= $total_reviews == 1

                                    ? ""

                                    : "s" ?>



                            </div>



                        </div>





                    </div>





                    <a

                        href="property_reviews.php?id=<?= $listing_id ?>"

                        class="action-btn review-btn"

                        style="width:auto;padding:10px 15px;"

                    >



                        View Reviews



                    </a>





                </div>



            </div>





        </div>







        <!-- =================================================

             RIGHT

        ================================================= -->



        <div>





            <!-- OWNER -->



            <div class="card">



                <h2>

                    Property Owner

                </h2>





                <div class="owner-profile">





                    <div class="owner-avatar">



                        <?= e(

                            strtoupper(

                                substr(

                                    $property[

                                        "owner_name"

                                    ],

                                    0,

                                    1

                                )

                            )

                        ) ?>



                    </div>





                    <div>



                        <div class="owner-name">



                            <?= e(

                                $property[

                                    "owner_name"

                                ]

                            ) ?>



                        </div>



                        <div class="owner-role">



                            Property Owner



                        </div>



                    </div>





                </div>











<div class="owner-info">

                    <?php if ($can_view_owner_contact): ?>

                        <strong>Email</strong>
                        <br>
                        <?= e($property["owner_email"]) ?>

                        <?php if (!empty($property["owner_phone"])): ?>
                            <br><br>
                            <strong>Phone</strong>
                            <br>
                            <?= e($property["owner_phone"]) ?>
                        <?php endif; ?>

                    <?php else: ?>

                        <strong>Contact details hidden 🔒</strong>

                        <p style="margin-top: 8px;">
                            Send an accommodation request to the owner.
                            You can view the owner's email and phone number
                            after your request is accepted.
                        </p>

                    <?php endif; ?>

                </div>

            <!-- STUDENT ACTIONS -->



            <?php if (

                $user_role === "student"

            ): ?>



                <div class="card">



                    <h2>

                        Take Action

                    </h2>





                    <div class="action-buttons">





                       <!-- FAVORITE -->

<a
    href="favorite.php?listing_id=<?= (int)$listing_id ?>"
    class="action-btn favorite-btn"
    onclick="event.preventDefault();"
    id="favoriteButton"
>
    <?= $is_favorite
        ? "★ Remove Favorite"
        : "☆ Add to Favorites" ?>
</a>

<script>
document.getElementById("favoriteButton").addEventListener("click", function (event) {

    const isFavorite = <?= json_encode((bool)$is_favorite) ?>;

    const message = isFavorite
        ? "Are you sure you want to remove this property from favorites?"
        : "Are you sure you want to add this property to favorites?";

    if (confirm(message)) {
        window.location.href = this.href;
    }
});
</script>





                        <!-- ACCOMMODATION REQUEST -->



                        <?php if ($has_request): ?>



                            <div

                                class="action-btn requested-btn"

                            >



                                📩



                                Request:



                                <?= e(

                                    ucfirst(

                                        $request_status

                                    )

                                ) ?>



                            </div>



                        <?php else: ?>



                            <form

                                method="POST"

                                action="send_request.php"

                                style="margin:0;"

                            >



                                <?= csrf_input(); ?>





                                <input

                                    type="hidden"

                                    name="listing_id"

                                    value="<?= $listing_id ?>"

                                >





                                <button

                                    type="submit"

                                    class="action-btn request-btn"

                                >



                                    📩

                                    Send Accommodation Request



                                </button>



                            </form>



                        <?php endif; ?>

                        <!-- REVIEW -->

                        <a

                            href="add_review.php?id=<?= $listing_id ?>"

                            class="action-btn review-btn"

                        >
                            ⭐
                            Write a Review
                        </a>


                    </div>

                </div>
            <?php endif; ?>

            <!-- OWNER MANAGEMENT -->
            <?php if (

                $user_role === "owner" &&

                (int)$property["user_id"] ===

                $user_id

            ): ?>
                <div class="card">
                    <h2>
                        Manage Property

                    </h2>
                    <div class="action-buttons">
                        <a

                            href="edit_property.php?id=<?= $listing_id ?>"

                            class="action-btn request-btn"

                        >
                            ✏️

                            Edit Property

                        </a>
                        <a

                            href="manage_photos.php?id=<?= $listing_id ?>"

                            class="action-btn favorite-btn"

                        >
                            🖼️

                            Manage Photos

                        </a>
                        <a

                            href="property_reviews.php?id=<?= $listing_id ?>"

                            class="action-btn review-btn"

                        >
                            ⭐

                            View Reviews

                        </a>

                    </div>
                </div>
            <?php endif; ?>

        </div>

    </div>

    <!-- =====================================================

         FOOTER

    ===================================================== -->

    <footer class="footer">
        <div>

            <strong>
                🏠 Smart Roommate Finder
            </strong>
        </div>
        <div>
            Find your place. Find your people.
        </div>

        <div>
            Property Details
        </div>
    </footer>
</div>

</body>

</html>