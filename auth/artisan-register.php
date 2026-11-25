
<?php

// PARAMS - ARTISAN REGISTRATION WITH OTP VERIFICATION

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/otp-mailer.php';

$errors = [];
$uploadedPhotoPath = null;

// Form values
$full_name = '';
$email = '';
$mobileInput = '';
$business_name = '';
$craft_category = '';
$location = '';
$years_experience = '0';
$biography = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF protection
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh and try again.";
    }

    // Collect form values
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobileInput = trim($_POST['mobile'] ?? '');

    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $business_name = trim($_POST['business_name'] ?? '');
    $craft_category = trim($_POST['craft_category'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $years_experience = $_POST['years_experience'] ?? '0';
    $biography = trim($_POST['biography'] ?? '');

    // Validate full name
    if ($full_name === '' || strlen($full_name) > 150) {
        $errors[] = "Please enter a valid full name.";
    }

    // Validate email
    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150
    ) {
        $errors[] = "Please enter a valid email address.";
    }

    // Normalize and validate Indian mobile number
    $mobileDigits = preg_replace('/\D/', '', $mobileInput);

    if (
        strlen($mobileDigits) === 12 &&
        substr($mobileDigits, 0, 2) === '91'
    ) {
        $mobileDigits = substr($mobileDigits, 2);
    }

    if (
        strlen($mobileDigits) !== 10 ||
        !preg_match('/^[6-9][0-9]{9}$/', $mobileDigits)
    ) {
        $errors[] = "Enter a valid 10-digit Indian mobile number.";
    } else {
        $mobile = '+91' . $mobileDigits;
    }

    // Validate password
    if (strlen($password) < 8) {
        $errors[] = "Password must contain at least 8 characters.";
    }

    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }

    // Validate business name
    if ($business_name === '' || strlen($business_name) > 150) {
        $errors[] = "Please enter a valid business name.";
    }

    // Allowed craft categories
    $allowed_categories = [
        "Pottery",
        "Wooden Crafts",
        "Traditional Paintings",
        "Handmade Jewellery",
        "Textiles",
        "Home Decor",
        "Other"
    ];

    if (!in_array($craft_category, $allowed_categories, true)) {
        $errors[] = "Please select a valid craft category.";
    }

    // Validate location
    if ($location === '' || strlen($location) > 200) {
        $errors[] = "Please enter your business location.";
    }

    // Validate experience
    if (
        filter_var($years_experience, FILTER_VALIDATE_INT) === false ||
        (int)$years_experience < 0 ||
        (int)$years_experience > 100
    ) {
        $errors[] = "Please enter experience between 0 and 100 years.";
    }

    // Check duplicate email and mobile
    if (empty($errors)) {

        try {

            $emailCheck = $pdo->prepare(
                "SELECT id FROM users
                 WHERE email = :email
                 LIMIT 1"
            );

            $emailCheck->execute([
                ':email' => $email
            ]);

            if ($emailCheck->fetch()) {
                $errors[] = "This email address is already registered.";
            }

            $mobileCheck = $pdo->prepare(
                "SELECT id FROM users
                 WHERE mobile = :mobile
                 LIMIT 1"
            );

            $mobileCheck->execute([
                ':mobile' => $mobile
            ]);

            if ($mobileCheck->fetch()) {
                $errors[] = "This mobile number is already registered.";
            }

        } catch (PDOException $e) {

            error_log(
                "PARAMS artisan duplicate check error: " . $e->getMessage()
            );

            $errors[] = "We could not validate your details. Please try again.";
        }
    }

    // Validate and save profile photo
    if (empty($errors)) {

        if (
            isset($_FILES['profile_photo']) &&
            $_FILES['profile_photo']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            $photo = $_FILES['profile_photo'];

            if ($photo['error'] !== UPLOAD_ERR_OK) {

                $errors[] = "Profile photo upload failed.";

            } elseif ($photo['size'] > 2 * 1024 * 1024) {

                $errors[] = "Profile photo must be smaller than 2 MB.";

            } else {

                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mimeType = finfo_file($finfo, $photo['tmp_name']);
                finfo_close($finfo);

                $allowedTypes = [
                    'image/jpeg' => '.jpg',
                    'image/png'  => '.png',
                    'image/webp' => '.webp'
                ];

                if (!isset($allowedTypes[$mimeType])) {

                    $errors[] = "Only JPG, PNG and WEBP images are allowed.";

                } else {

                    $uploadDirectory = __DIR__ . '/../assets/uploads/artisans/';

                    if (
                        !is_dir($uploadDirectory) &&
                        !mkdir($uploadDirectory, 0755, true)
                    ) {

                        $errors[] = "Could not prepare the photo upload folder.";

                    } else {

                        $fileName = bin2hex(random_bytes(16))
                            . $allowedTypes[$mimeType];

                        $destination = $uploadDirectory . $fileName;

                        if (
                            move_uploaded_file(
                                $photo['tmp_name'],
                                $destination
                            )
                        ) {

                            $uploadedPhotoPath =
                                'assets/uploads/artisans/' . $fileName;

                        } else {

                            $errors[] = "Could not save the profile photo.";
                        }
                    }
                }
            }
        }
    }

    // Create artisan account and generate OTP
    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Create artisan user with pending status
            $userQuery = $pdo->prepare(
                "INSERT INTO users
                (
                    full_name,
                    email,
                    mobile,
                    password_hash,
                    role,
                    status
                )
                VALUES
                (
                    :full_name,
                    :email,
                    :mobile,
                    :password_hash,
                    'artisan',
                    'pending'
                )"
            );

            $userQuery->execute([
                ':full_name' => $full_name,
                ':email' => $email,
                ':mobile' => $mobile,
                ':password_hash' => $passwordHash
            ]);

            $userId = (int)$pdo->lastInsertId();

            // Create artisan profile awaiting admin approval
            $profileQuery = $pdo->prepare(
                "INSERT INTO artisan_profiles
                (
                    user_id,
                    business_name,
                    craft_category,
                    location,
                    years_experience,
                    biography,
                    profile_photo,
                    approval_status
                )
                VALUES
                (
                    :user_id,
                    :business_name,
                    :craft_category,
                    :location,
                    :years_experience,
                    :biography,
                    :profile_photo,
                    'pending'
                )"
            );

            $profileQuery->execute([
                ':user_id' => $userId,
                ':business_name' => $business_name,
                ':craft_category' => $craft_category,
                ':location' => $location,
                ':years_experience' => (int)$years_experience,
                ':biography' => $biography,
                ':profile_photo' => $uploadedPhotoPath
            ]);

            // Generate six-digit OTP
            $otp = (string)random_int(100000, 999999);

            // Store hashed OTP
            $otpHash = password_hash(
                $otp,
                PASSWORD_DEFAULT
            );

            // OTP expires after 10 minutes
            $expiryTime = date(
                'Y-m-d H:i:s',
                time() + 600
            );

            // Save artisan verification OTP
            $otpQuery = $pdo->prepare(
                "INSERT INTO otp_verifications
                (
                    user_id,
                    otp_hash,
                    purpose,
                    expires_at,
                    attempts,
                    is_verified
                )
                VALUES
                (
                    :user_id,
                    :otp_hash,
                    'artisan_email_verification',
                    :expires_at,
                    0,
                    0
                )"
            );

            $otpQuery->execute([
                ':user_id' => $userId,
                ':otp_hash' => $otpHash,
                ':expires_at' => $expiryTime
            ]);

            // Send verification OTP
            sendRegistrationOtpEmail(
                $email,
                $full_name,
                $otp,
                'artisan'
            );

            // Commit after OTP email delivery
            $pdo->commit();

            // Set pending artisan verification session
            $_SESSION['pending_artisan_user_id'] = $userId;

            unset(
                $_SESSION['dev_otp_preview'],
                $_SESSION['dev_otp_purpose']
            );

            // Redirect to OTP verification page
            header('Location: verify-otp.php');
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Remove uploaded photo if registration failed
            if (
                $uploadedPhotoPath !== null &&
                is_file(__DIR__ . '/../' . $uploadedPhotoPath)
            ) {
                unlink(__DIR__ . '/../' . $uploadedPhotoPath);
            }

            error_log(
                "PARAMS artisan registration error: " . $e->getMessage()
            );

            $errors[] =
                "Registration could not be completed. Please check your details and try again.";
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<style>

/* ==========================================
   ARTISAN REGISTRATION DESIGN
========================================== */


.artisan-auth-card {
    max-width: 850px;
    grid-template-columns: 1fr;
}

.artisan-auth-card .auth-welcome {
    padding: 35px 45px;
}

.artisan-auth-card .auth-welcome h1 {
    margin: 12px 0;
    font-size: 32px;
}

.artisan-auth-card .auth-decoration {
    margin-top: 15px;
}

.artisan-auth-card .auth-form-section {
    padding: 40px 45px;
}


/* Form headings */

.artisan-section-heading {
    font-family: 'Playfair Display', serif;
    font-size: 21px;
    color: #51247A;
    margin-top: 30px;
    margin-bottom: 16px;
    padding-bottom: 10px;
    border-bottom: 2px solid #D4AF37;
}

.artisan-section-heading:first-of-type {
    margin-top: 5px;
}

/* Select fields */

.artisan-auth-form select {
    display: block;
    width: 100%;
    max-width: 100%;
    padding: 14px;
    border: 1px solid #DDD2E5;
    border-radius: 9px;
    background: #FFFFFF;
    color: #29202B;
    font-family: 'Poppins', sans-serif;
    font-size: 14px;
    outline: none;
    box-sizing: border-box;
}

.artisan-auth-form select:focus {
    border-color: #C2185B;
    box-shadow: 0 0 0 3px rgba(194,24,91,.08);
}

/* Textarea */

.artisan-auth-form textarea {
    display: block;
    width: 100%;
    max-width: 100%;
    min-height: 110px;
    padding: 14px;
    border: 1px solid #DDD2E5;
    border-radius: 9px;
    background: #FFFFFF;
    color: #29202B;
    font-family: 'Poppins', sans-serif;
    font-size: 14px;
    outline: none;
    box-sizing: border-box;
    resize: vertical;
}

.artisan-auth-form textarea:focus {
    border-color: #C2185B;
    box-shadow: 0 0 0 3px rgba(194,24,91,.08);
}

/* File upload */

.artisan-auth-form input[type="file"] {
    padding: 11px;
    background: #FFFDF8;
    cursor: pointer;
}

.artisan-auth-form input[type="file"]::file-selector-button {
    background: #FCEBF2;
    color: #51247A;
    border: 1px solid #E7D6E9;
    border-radius: 6px;
    padding: 9px 12px;
    margin-right: 12px;
    font-family: 'Poppins', sans-serif;
    font-weight: 600;
    cursor: pointer;
}

/* Password fields */

.artisan-password-wrapper {
    position: relative;
    display: block;
    width: 100%;
}

.artisan-password-wrapper input {
    padding-right: 48px !important;
}

.artisan-password-wrapper .password-toggle {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 22px;
    height: 22px;
    min-width: 22px;
    padding: 0;
    margin: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    border: none;
    outline: none;
    box-shadow: none;
    border-radius: 0;
    background: transparent;
    font-size: 13px;
    cursor: pointer;
    z-index: 10;
}

/* Field descriptions */

.artisan-field-note {
    display: block;
    color: #777078;
    font-size: 12px;
    margin-top: 6px;
}

/* Form button */

.artisan-auth-form .auth-submit {
    margin-top: 30px;
}

/* Errors */

.artisan-auth-error {
    padding: 12px;
    background: #FCE8E8;
    color: #A11B1B;
    border-radius: 8px;
    margin-bottom: 12px;
    font-size: 13px;
}

/* Mobile responsiveness */

@media(max-width:700px) {

    .artisan-section-heading {
        font-size: 19px;
    }

}

</style>


<!-- ==========================================
     ARTISAN REGISTRATION PAGE
========================================== -->

<main class="auth-page">

    <div class="auth-card artisan-auth-card">

        <!-- LEFT WELCOME PANEL -->

        <div class="auth-welcome">

            <div class="auth-brand">
                PARAM<span>S</span>
            </div>

            <p class="auth-small-heading">
                WHERE TRADITION MEETS ART
            </p>

            <h1>Join Our Artisan Family!</h1>

            <p>
                Your creativity deserves recognition.
                Showcase your handmade creations, connect
                with customers and share the beauty of
                traditional craftsmanship with the world.
            </p>

            <div class="auth-decoration">
                ✦ &nbsp; ✦ &nbsp; ✦
            </div>

        </div>


        <!-- RIGHT REGISTRATION FORM -->

        <div class="auth-form-section">

            <p class="auth-eyebrow">
                ARTISAN PORTAL
            </p>

            <h2>Create Account</h2>

            <p class="auth-subtitle">
                Register your business and become part of PARAMS.
            </p>


            <!-- ERROR MESSAGES -->

            <?php if (!empty($errors)): ?>

                <?php foreach ($errors as $error): ?>

                    <div class="artisan-auth-error">
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </div>

                <?php endforeach; ?>

            <?php endif; ?>


            <form
                method="POST"
                action=""
                enctype="multipart/form-data"
                class="artisan-auth-form"
            >

                <!-- CSRF TOKEN -->

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars(
                        $_SESSION['csrf_token'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                >


                <!-- PERSONAL INFORMATION -->

                <h3 class="artisan-section-heading">
                    Personal Information
                </h3>


                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="150"
                    placeholder="Enter your full name"
                    value="<?= htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="name"
                    required
                >


                <label for="email">Email Address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    placeholder="Enter your email address"
                    value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="email"
                    required
                >


                <label for="mobile">Mobile Number</label>

                <input
                    type="tel"
                    id="mobile"
                    name="mobile"
                    maxlength="20"
                    placeholder="Enter your 10-digit mobile number"
                    value="<?= htmlspecialchars($mobileInput, ENT_QUOTES, 'UTF-8') ?>"
                    autocomplete="tel"
                    required
                >

                <span class="artisan-field-note">
                    Enter a valid Indian mobile number starting with 6, 7, 8 or 9.
                </span>


                <label for="password">Password</label>

                <div class="artisan-password-wrapper">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        placeholder="Create a password"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword('password', this)"
                        aria-label="Show password"
                        title="Show password"
                    >👁️</button>

                </div>

                <span class="artisan-field-note">
                    Password must contain at least 8 characters.
                </span>


                <label for="confirm_password">Confirm Password</label>

                <div class="artisan-password-wrapper">

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="8"
                        placeholder="Re-enter your password"
                        autocomplete="new-password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword('confirm_password', this)"
                        aria-label="Show password"
                        title="Show password"
                    >👁️</button>

                </div>


                <!-- BUSINESS INFORMATION -->

                <h3 class="artisan-section-heading">
                    Business Information
                </h3>


                <label for="business_name">Business Name</label>

                <input
                    type="text"
                    id="business_name"
                    name="business_name"
                    maxlength="150"
                    placeholder="Enter your business name"
                    value="<?= htmlspecialchars($business_name, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >


                <label for="craft_category">Craft Category</label>

                <select
                    id="craft_category"
                    name="craft_category"
                    required
                >

                    <option value="">Select your craft category</option>

                    <?php
                    $categories = [
                        "Pottery",
                        "Wooden Crafts",
                        "Traditional Paintings",
                        "Handmade Jewellery",
                        "Textiles",
                        "Home Decor",
                        "Other"
                    ];

                    foreach ($categories as $category):
                    ?>

                        <option
                            value="<?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>"
                            <?= ($craft_category === $category) ? 'selected' : '' ?>
                        >
                            <?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?>
                        </option>

                    <?php endforeach; ?>

                </select>


                <label for="location">Business Location</label>

                <input
                    type="text"
                    id="location"
                    name="location"
                    maxlength="200"
                    placeholder="Enter your business location"
                    value="<?= htmlspecialchars($location, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >


                <label for="years_experience">Years of Experience</label>

                <input
                    type="number"
                    id="years_experience"
                    name="years_experience"
                    min="0"
                    max="100"
                    value="<?= htmlspecialchars($years_experience, ENT_QUOTES, 'UTF-8') ?>"
                    required
                >


                <label for="biography">Tell Us About Your Craft</label>

                <textarea
                    id="biography"
                    name="biography"
                    rows="5"
                    placeholder="Describe your skills, experience and artistic journey..."
                ><?= htmlspecialchars($biography, ENT_QUOTES, 'UTF-8') ?></textarea>


                <label for="profile_photo">Artisan Profile Photo</label>

                <input
                    type="file"
                    id="profile_photo"
                    name="profile_photo"
                    accept="image/jpeg,image/png,image/webp"
                >

                <span class="artisan-field-note">
                    Accepted formats: JPG, PNG and WEBP. Maximum size: 2 MB.
                </span>


                <!-- REGISTER BUTTON -->

                <button type="submit" class="auth-submit">
                    Create Artisan Account
                </button>

            </form>


            <!-- ARTISAN LOGIN LINK -->

            <div class="auth-register-link">

                Already have an artisan account?

                <a href="artisan-login.php">
                    Login to Your Account
                </a>

            </div>


            <!-- HOMEPAGE LINK -->

            <a href="../index.php" class="auth-back-link">
                ← Back to Homepage
            </a>

        </div>

    </div>

</main>


<!-- PASSWORD VISIBILITY -->

<script>

function togglePassword(fieldId, button) {

    const passwordField = document.getElementById(fieldId);

    const isHidden = passwordField.type === "password";

    passwordField.type = isHidden ? "text" : "password";

    if (isHidden) {

        button.textContent = "🙈";

        button.setAttribute("aria-label", "Hide password");

        button.setAttribute("title", "Hide password");

    } else {

        button.textContent = "👁️";

        button.setAttribute("aria-label", "Show password");

        button.setAttribute("title", "Show password");

    }
}

</script>


<?php require_once __DIR__ . '/../includes/footer.php'; ?>
