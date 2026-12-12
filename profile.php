
<?php
session_start();

require_once "config/database.php";
require_once "includes/encryption.php";
require_once "includes/email_encryption.php";
require_once "includes/csrf.php";

/**
 * Read both encrypted emails and old plaintext emails.
 */
function getReadableProfileEmail($storedEmail)
{
    if (!is_string($storedEmail) || trim($storedEmail) === "") {
        return "";
    }

    // First, try to decrypt an encrypted email.
    try {
        $decryptedEmail = decryptEmail($storedEmail);

        if (filter_var($decryptedEmail, FILTER_VALIDATE_EMAIL)) {
            return $decryptedEmail;
        }
    } catch (Throwable $e) {
        // The record may contain an old plaintext email.
    }

    // Support existing plaintext email records.
    if (filter_var($storedEmail, FILTER_VALIDATE_EMAIL)) {
        return $storedEmail;
    }

    return "";
}

// Check login.
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION["user_id"];
$user_role = $_SESSION["user_role"] ?? "student";

$message = "";
$message_type = "";

// Fetch the user's profile.
$stmt = $pdo->prepare("
    SELECT
        u.name,
        u.email,
        p.encrypted_phone,
        p.phone,
        p.gender,
        p.college,
        p.course,
        p.year_of_study,
        p.bio,
        p.profile_image
    FROM users u
    LEFT JOIN profiles p ON u.id = p.user_id
    WHERE u.id = ?
    LIMIT 1
");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    die("User profile could not be loaded.");
}

$display_email = getReadableProfileEmail($user["email"] ?? "");

// Decrypt phone number.
$display_phone = "";

if (!empty($user["encrypted_phone"])) {
    $display_phone = decryptData($user["encrypted_phone"]);
} elseif (!empty($user["phone"])) {
    // Support older profile records.
    $display_phone = $user["phone"];
}

// Handle profile form submission.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();

    $name = trim($_POST["name"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $gender = $_POST["gender"] ?? "";
    $college = trim($_POST["college"] ?? "");
    $course = trim($_POST["course"] ?? "");
    $year_of_study = trim($_POST["year_of_study"] ?? "");
    $bio = trim($_POST["bio"] ?? "");

    // Validate submitted fields.
    if ($name === "") {
        $message = "Name is required.";
        $message_type = "error";
    } elseif (
        $phone !== "" &&
        !preg_match("/^[0-9+\-\s]{10,15}$/", $phone)
    ) {
        $message = "Please enter a valid phone number.";
        $message_type = "error";
    } elseif (
        $gender !== "" &&
        !in_array($gender, ["male", "female", "other"], true)
    ) {
        $message = "Invalid gender selection.";
        $message_type = "error";
    } else {
        // Encrypt the phone number before storing it.
        $encrypted_phone = null;

        try {
            if ($phone !== "") {
                $encrypted_phone = encryptData($phone);

                if ($encrypted_phone === "") {
                    throw new RuntimeException(
                        "Unable to encrypt phone number."
                    );
                }
            }
        } catch (Throwable $e) {
            $message = "Unable to encrypt phone number.";
            $message_type = "error";
        }

        if ($message === "") {
            try {
                $pdo->beginTransaction();

                // Update the user's name.
                $stmt = $pdo->prepare("
                    UPDATE users
                    SET name = ?
                    WHERE id = ?
                ");
                $stmt->execute([$name, $user_id]);

                // Check whether a profile already exists.
                $stmt = $pdo->prepare("
                    SELECT id, profile_image
                    FROM profiles
                    WHERE user_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$user_id]);
                $existing_profile = $stmt->fetch(PDO::FETCH_ASSOC);

                $profile_image =
                    $existing_profile["profile_image"] ?? null;

                // Handle an optional profile photo upload.
                if (
                    isset($_FILES["profile_image"]) &&
                    $_FILES["profile_image"]["error"] !== UPLOAD_ERR_NO_FILE
                ) {
                    if (
                        $_FILES["profile_image"]["error"] !== UPLOAD_ERR_OK
                    ) {
                        $message = "Image upload failed.";
                        $message_type = "error";
                    } elseif (
                        $_FILES["profile_image"]["size"] > 2 * 1024 * 1024
                    ) {
                        $message = "Image must be less than 2 MB.";
                        $message_type = "error";
                    } else {
                        $tmp_file = $_FILES["profile_image"]["tmp_name"];
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mime_type = finfo_file($finfo, $tmp_file);
                        finfo_close($finfo);

                        $allowed_types = [
                            "image/jpeg" => "jpg",
                            "image/png"  => "png",
                            "image/webp" => "webp"
                        ];

                        if (!isset($allowed_types[$mime_type])) {
                            $message =
                                "Only JPG, PNG and WEBP images are allowed.";
                            $message_type = "error";
                        } else {
                            $extension = $allowed_types[$mime_type];
                            $new_filename =
                                bin2hex(random_bytes(16)) . "." . $extension;

                            $upload_directory =
                                __DIR__ . "/uploads/profiles/";

                            if (!is_dir($upload_directory)) {
                                if (!mkdir($upload_directory, 0755, true)
                                    && !is_dir($upload_directory)) {
                                    throw new RuntimeException(
                                        "Could not create the image directory."
                                    );
                                }
                            }

                            $destination =
                                $upload_directory . $new_filename;

                            if (move_uploaded_file($tmp_file, $destination)) {
                                $profile_image = $new_filename;
                            } else {
                                $message = "Could not save the image.";
                                $message_type = "error";
                            }
                        }
                    }
                }

                // Save the profile only if validation succeeded.
                if ($message === "") {
                    if ($existing_profile) {
                        $stmt = $pdo->prepare("
                            UPDATE profiles
                            SET
                                encrypted_phone = ?,
                                phone = NULL,
                                gender = ?,
                                college = ?,
                                course = ?,
                                year_of_study = ?,
                                bio = ?,
                                profile_image = ?
                            WHERE user_id = ?
                        ");

                        $stmt->execute([
                            $encrypted_phone,
                            $gender ?: null,
                            $college ?: null,
                            $course ?: null,
                            $year_of_study ?: null,
                            $bio ?: null,
                            $profile_image,
                            $user_id
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO profiles (
                                user_id,
                                encrypted_phone,
                                phone,
                                gender,
                                college,
                                course,
                                year_of_study,
                                bio,
                                profile_image
                            )
                            VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?)
                        ");

                        $stmt->execute([
                            $user_id,
                            $encrypted_phone,
                            $gender ?: null,
                            $college ?: null,
                            $course ?: null,
                            $year_of_study ?: null,
                            $bio ?: null,
                            $profile_image
                        ]);
                    }

                    $pdo->commit();

                    $_SESSION["user_name"] = $name;

                    $message =
                        "Profile updated successfully. Phone number is encrypted.";
                    $message_type = "success";

                    // Refresh the profile data after saving.
                    $stmt = $pdo->prepare("
                        SELECT
                            u.name,
                            u.email,
                            p.encrypted_phone,
                            p.phone,
                            p.gender,
                            p.college,
                            p.course,
                            p.year_of_study,
                            p.bio,
                            p.profile_image
                        FROM users u
                        LEFT JOIN profiles p ON u.id = p.user_id
                        WHERE u.id = ?
                        LIMIT 1
                    ");
                    $stmt->execute([$user_id]);
                    $user = $stmt->fetch(PDO::FETCH_ASSOC);

                    $display_email =
                        getReadableProfileEmail($user["email"] ?? "");

                    $display_phone = "";

                    if (!empty($user["encrypted_phone"])) {
                        $display_phone =
                            decryptData($user["encrypted_phone"]);
                    } elseif (!empty($user["phone"])) {
                        $display_phone = $user["phone"];
                    }
                } else {
                    $pdo->rollBack();
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log("Profile update error: " . $e->getMessage());

                $message =
                    "Unable to update your profile. Please try again.";
                $message_type = "error";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Smart Roommate Finder</title>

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

        .header {
            background: #2563eb;
            color: white;
            padding: 18px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .logo {
            font-size: 21px;
            font-weight: bold;
        }

        .back {
            color: white;
            text-decoration: none;
        }

        .container {
            width: 800px;
            max-width: 92%;
            margin: 35px auto;
        }

        .card {
            background: white;
            padding: 30px;
            border-radius: 14px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.06);
        }

        h1 {
            margin-top: 0;
        }

        .message {
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 20px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #b91c1c;
        }

        .profile-image {
            width: 110px;
            height: 110px;
            border-radius: 50%;
            object-fit: cover;
            display: block;
            margin-bottom: 15px;
        }

        .no-image {
            width: 110px;
            height: 110px;
            border-radius: 50%;
            background: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-top: 18px;
            margin-bottom: 7px;
            font-weight: bold;
        }

        input, select, textarea {
            width: 100%;
            padding: 11px;
            border: 1px solid #d1d5db;
            border-radius: 7px;
            font-size: 15px;
        }

        textarea {
            min-height: 120px;
            resize: vertical;
        }

        input[readonly] {
            background: #f3f4f6;
        }

        .encryption-note {
            margin-top: 7px;
            color: #166534;
            font-size: 13px;
        }

        button {
            margin-top: 25px;
            width: 100%;
            padding: 13px;
            border: none;
            border-radius: 7px;
            background: #2563eb;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        button:hover {
            background: #1d4ed8;
        }

        .note {
            color: #6b7280;
            font-size: 13px;
        }

        @media (max-width: 600px) {
            .header {
                padding: 16px 20px;
                flex-wrap: wrap;
            }

            .logo {
                font-size: 18px;
            }

            .card {
                padding: 22px;
            }
        }
    </style>
</head>

<body>
<header class="header">
    <div class="logo">🏠 Smart Roommate Finder</div>

    <a
        href="<?= $user_role === 'owner'
            ? 'owner_dashboard.php'
            : 'index.php' ?>"
        class="back"
    >← Back to Home Page</a>
</header>

<main class="container">
    <div class="card">
        <h1>My Profile</h1>

        <?php if ($message !== ""): ?>
            <div class="message <?= htmlspecialchars($message_type) ?>">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <?= csrf_input() ?>

            <label for="profile_image">Profile Photo</label>

            <?php if (!empty($user["profile_image"])): ?>
                <img
                    src="uploads/profiles/<?= htmlspecialchars($user["profile_image"]) ?>"
                    class="profile-image"
                    alt="Profile Photo"
                >
            <?php else: ?>
                <div class="no-image">👤</div>
            <?php endif; ?>

            <input
                type="file"
                id="profile_image"
                name="profile_image"
                accept=".jpg,.jpeg,.png,.webp"
            >

            <p class="note">
                JPG, PNG or WEBP. Maximum size: 2 MB.
            </p>

            <label for="name">Full Name</label>
            <input
                type="text"
                id="name"
                name="name"
                value="<?= htmlspecialchars($user["name"] ?? "") ?>"
                maxlength="150"
                required
            >

            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                value="<?= htmlspecialchars($display_email) ?>"
                readonly
            >

            <label for="phone">Phone Number</label>
            <input
                type="text"
                id="phone"
                name="phone"
                value="<?= htmlspecialchars($display_phone) ?>"
                placeholder="Enter phone number"
            >

            <p class="encryption-note">
               
            </p>

            <label for="gender">Gender</label>
            <select id="gender" name="gender">
                <option value="">Select Gender</option>
                <option value="male"
                    <?= ($user["gender"] ?? "") === "male" ? "selected" : "" ?>>
                    Male
                </option>
                <option value="female"
                    <?= ($user["gender"] ?? "") === "female" ? "selected" : "" ?>>
                    Female
                </option>
                <option value="other"
                    <?= ($user["gender"] ?? "") === "other" ? "selected" : "" ?>>
                    Other
                </option>
            </select>

            <label for="college">College / Institution</label>
            <input
                type="text"
                id="college"
                name="college"
                value="<?= htmlspecialchars($user["college"] ?? "") ?>"
                placeholder="Enter college name"
            >

            <label for="course">Course</label>
            <input
                type="text"
                id="course"
                name="course"
                value="<?= htmlspecialchars($user["course"] ?? "") ?>"
                placeholder="Example: B.Tech Computer Engineering"
            >

            <label for="year_of_study">Year of Study</label>
            <input
                type="text"
                id="year_of_study"
                name="year_of_study"
                value="<?= htmlspecialchars($user["year_of_study"] ?? "") ?>"
                placeholder="Example: 2nd Year"
            >

            <label for="bio">About Me</label>
            <textarea
                id="bio"
                name="bio"
                placeholder="Tell us something about yourself..."
            ><?= htmlspecialchars($user["bio"] ?? "") ?></textarea>

            <button type="submit">Save Profile</button>
        </form>
    </div>
</main>
</body>
</html>
