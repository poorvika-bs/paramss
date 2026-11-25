
<?php

// PARAMS - ARTISAN REGISTRATION WITH EMAIL OTP

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';

$mailConfig = require __DIR__ . '/../config/mail.php';

$errors = [];
$success = '';
$uploadedPhotoPath = null;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Check CSRF token
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh and try again.";
    }

    // Collect form values
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $mobile = trim($_POST['mobile'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $business_name = trim($_POST['business_name'] ?? '');
    $craft_category = trim($_POST['craft_category'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $years_experience = $_POST['years_experience'] ?? '0';
    $biography = trim($_POST['biography'] ?? '');

    // Validate personal information
    if ($full_name === '' || strlen($full_name) > 150) {
        $errors[] = "Please enter a valid full name.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($mobile !== '' && !preg_match('/^[0-9+\-\s()]{7,20}$/', $mobile)) {
        $errors[] = "Please enter a valid mobile number.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must contain at least 8 characters.";
    }

    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }

    // Validate business information
    if ($business_name === '' || strlen($business_name) > 150) {
        $errors[] = "Please enter a valid business name.";
    }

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

    if ($location === '' || strlen($location) > 200) {
        $errors[] = "Please enter your business location.";
    }

    if (
        filter_var($years_experience, FILTER_VALIDATE_INT) === false ||
        (int)$years_experience < 0 ||
        (int)$years_experience > 100
    ) {
        $errors[] = "Please enter experience between 0 and 100 years.";
    }

    // Check whether email or mobile is already registered
    if (empty($errors)) {

        $emailCheck = $pdo->prepare(
            "SELECT id FROM users WHERE email = :email LIMIT 1"
        );

        $emailCheck->execute([':email' => $email]);

        if ($emailCheck->fetch()) {
            $errors[] = "This email address is already registered.";
        }

        if ($mobile !== '') {
            $mobileCheck = $pdo->prepare(
                "SELECT id FROM users WHERE mobile = :mobile LIMIT 1"
            );

            $mobileCheck->execute([':mobile' => $mobile]);

            if ($mobileCheck->fetch()) {
                $errors[] = "This mobile number is already registered.";
            }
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

                        $fileName = bin2hex(random_bytes(16)) . $allowedTypes[$mimeType];
                        $destination = $uploadDirectory . $fileName;

                        if (move_uploaded_file($photo['tmp_name'], $destination)) {
                            $uploadedPhotoPath = 'assets/uploads/artisans/' . $fileName;
                        } else {
                            $errors[] = "Could not save the profile photo.";
                        }
                    }
                }
            }
        }
    }

    // Create account, save OTP and send verification email
    if (empty($errors)) {

        try {

            $pdo->beginTransaction();

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            // Create pending artisan user
            $userQuery = $pdo->prepare(
                "INSERT INTO users
                (full_name, email, mobile, password_hash, role, status)
                VALUES
                (:full_name, :email, :mobile, :password_hash, 'artisan', 'pending')"
            );

            $userQuery->execute([
                ':full_name' => $full_name,
                ':email' => $email,
                ':mobile' => ($mobile !== '') ? $mobile : null,
                ':password_hash' => $passwordHash
            ]);

            $userId = $pdo->lastInsertId();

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

            // Generate a secure six-digit OTP
            $otp = str_pad(
                (string) random_int(0, 999999),
                6,
                '0',
                STR_PAD_LEFT
            );

            $otpHash = password_hash($otp, PASSWORD_DEFAULT);
            $expiryTime = date('Y-m-d H:i:s', time() + 600);

            // Store only the hashed OTP
            $otpQuery = $pdo->prepare(
                "INSERT INTO otp_verifications
                (user_id, otp_hash, purpose, expires_at, attempts, is_verified)
                VALUES
                (:user_id, :otp_hash, 'artisan_email_verification', :expires_at, 0, 0)"
            );

            $otpQuery->execute([
                ':user_id' => $userId,
                ':otp_hash' => $otpHash,
                ':expires_at' => $expiryTime
            ]);

            // Send OTP using Gmail SMTP
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

            $mail->isSMTP();
            $mail->Host = $mailConfig['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $mailConfig['username'];
            $mail->Password = $mailConfig['password'];
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $mailConfig['port'];

            $mail->setFrom(
                $mailConfig['from_email'],
                $mailConfig['from_name']
            );

            $mail->addAddress($email, $full_name);

            $mail->isHTML(true);
            $mail->Subject = 'PARAMS - Your Email Verification Code';

            $mail->Body = '
                <div style="font-family:Arial,sans-serif;padding:20px;">
                    <h2>Welcome to PARAMS!</h2>
                    <p>Hello ' . htmlspecialchars($full_name, ENT_QUOTES, 'UTF-8') . ',</p>
                    <p>Your email verification code is:</p>
                    <h1 style="letter-spacing:8px;">' . $otp . '</h1>
                    <p>This code expires in 10 minutes.</p>
                    <p>If you did not request this, please ignore this email.</p>
                </div>
            ';

            $mail->AltBody = "Your PARAMS email verification code is: $otp. It expires in 10 minutes.";

            $mail->send();

            // Commit only after the email has been sent
            $pdo->commit();

            $_SESSION['pending_artisan_user_id'] = $userId;

            // Send artisan to OTP verification page
            header('Location: verify-otp.php');
            exit;

        } catch (\Throwable $e) {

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

            error_log("PARAMS artisan registration or email error: " . $e->getMessage());

            $errors[] = "Registration or email delivery failed. Please check your details and try again.";
        }
    }
}

?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<style>

/* Password field container */
.password-wrapper {
    position: relative !important;
    display: block !important;
    width: 100% !important;
    max-width: 100% !important;
    box-sizing: border-box !important;
    margin: 0 !important;
}

/* Password input */
.password-wrapper input[type="password"],
.password-wrapper input[type="text"] {
    display: block !important;
    position: relative !important;
    width: 100% !important;
    max-width: 100% !important;
    box-sizing: border-box !important;
    padding-right: 38px !important;
    margin: 0 !important;
}

/* Small eye emoji inside the input */
.password-wrapper .password-toggle {
    position: absolute !important;
    right: 12px !important;
    top: 50% !important;
    transform: translateY(-50%) !important;

    width: 18px !important;
    height: 18px !important;
    min-width: 18px !important;
    min-height: 18px !important;

    display: flex !important;
    align-items: center !important;
    justify-content: center !important;

    padding: 0 !important;
    margin: 0 !important;

    border: none !important;
    outline: none !important;
    box-shadow: none !important;
    border-radius: 0 !important;
    background: transparent !important;

    font-size: 12px !important;
    line-height: 18px !important;

    cursor: pointer !important;
    z-index: 10 !important;
}

.password-wrapper .password-toggle:hover,
.password-wrapper .password-toggle:focus,
.password-wrapper .password-toggle:active {
    border: none !important;
    outline: none !important;
    box-shadow: none !important;
    background: transparent !important;
}

</style>

<main class="section">

    <div class="section-title">
        <h1>Join Our Artisan Community</h1>

        <p class="section-description">
            Share your talent with the world through PARAMS.
        </p>
    </div>

    <div class="registration-container">

        <!-- Display error messages -->
        <?php if (!empty($errors)): ?>

            <div class="form-errors">
                <?php foreach ($errors as $error): ?>
                    <p>
                        <?php echo htmlspecialchars($error); ?>
                    </p>
                <?php endforeach; ?>
            </div>

        <?php endif; ?>

        <!-- Display success message -->
        <?php if ($success !== ''): ?>

            <div class="form-success">
                <p><?php echo htmlspecialchars($success); ?></p>
            </div>

        <?php endif; ?>

        <form method="POST"
              action=""
              enctype="multipart/form-data">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
            >

            <h2>Personal Information</h2>

            <label for="full_name">Full Name</label>
            <input
                type="text"
                id="full_name"
                name="full_name"
                maxlength="150"
                required
            >

            <label for="email">Email Address</label>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="150"
                required
            >

            <label for="mobile">Mobile Number</label>
            <input
                type="tel"
                id="mobile"
                name="mobile"
                maxlength="20"
            >

            <label for="password">Password</label>

            <div class="password-wrapper">
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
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

            <label for="confirm_password">Confirm Password</label>

            <div class="password-wrapper">
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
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

            <h2>Business Information</h2>

            <label for="business_name">Business Name</label>
            <input
                type="text"
                id="business_name"
                name="business_name"
                maxlength="150"
                required
            >

            <label for="craft_category">Craft Category</label>
            <select
                id="craft_category"
                name="craft_category"
                required
            >
                <option value="">Select your craft</option>
                <option value="Pottery">Pottery</option>
                <option value="Wooden Crafts">Wooden Crafts</option>
                <option value="Traditional Paintings">Traditional Paintings</option>
                <option value="Handmade Jewellery">Handmade Jewellery</option>
                <option value="Textiles">Textiles</option>
                <option value="Home Decor">Home Decor</option>
                <option value="Other">Other</option>
            </select>

            <label for="location">Business Location</label>
            <input
                type="text"
                id="location"
                name="location"
                maxlength="200"
                required
            >

            <label for="years_experience">Years of Experience</label>
            <input
                type="number"
                id="years_experience"
                name="years_experience"
                min="0"
                max="100"
                value="0"
            >

            <label for="biography">Tell Us About Your Craft</label>
            <textarea
                id="biography"
                name="biography"
                rows="5"
                placeholder="Describe your skills and artistic journey..."
            ></textarea>

            <label for="profile_photo">Profile Photo</label>
            <input
                type="file"
                id="profile_photo"
                name="profile_photo"
                accept="image/jpeg,image/png,image/webp"
            >

            <button type="submit" class="btn">
                Register as Artisan
            </button>

        </form>

    </div>

</main>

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
