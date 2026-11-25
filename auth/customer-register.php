
<?php

// ==========================================
// PARAMS - CUSTOMER REGISTRATION WITH OTP
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/otp-mailer.php';

$errors = [];

$fullName = '';
$email = '';
$mobile = '';
$mobileInput = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF protection
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh the page.";

    } else {

        // Collect form values
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mobileInput = trim($_POST['mobile'] ?? '');

        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        // Validate name
        if ($fullName === '' || strlen($fullName) > 150) {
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

        if ($password !== $confirmPassword) {
            $errors[] = "Passwords do not match.";
        }

        // Check duplicate email and mobile
        if (empty($errors)) {

            try {

                // Check duplicate email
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

                // Check duplicate mobile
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

                // Create customer account
                if (empty($errors)) {

                    $pdo->beginTransaction();

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    // Create customer as pending until email verification
                    $insert = $pdo->prepare(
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
                            'customer',
                            'pending'
                        )"
                    );

                    $insert->execute([
                        ':full_name' => $fullName,
                        ':email' => $email,
                        ':mobile' => $mobile,
                        ':password_hash' => $passwordHash
                    ]);

                    $userId = (int)$pdo->lastInsertId();

                    // Generate six-digit OTP
                    $otp = (string)random_int(100000, 999999);

                    $otpHash = password_hash(
                        $otp,
                        PASSWORD_DEFAULT
                    );

                    // OTP expires after 10 minutes
                    $expiresAt = date(
                        'Y-m-d H:i:s',
                        time() + 600
                    );

                    // Save OTP for customer email verification
                    $otpInsert = $pdo->prepare(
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
                            'customer_email_verification',
                            :expires_at,
                            0,
                            0
                        )"
                    );

                    $otpInsert->execute([
                        ':user_id' => $userId,
                        ':otp_hash' => $otpHash,
                        ':expires_at' => $expiresAt
                    ]);

                    // Send registration OTP email
                    sendRegistrationOtpEmail(
                        $email,
                        $fullName,
                        $otp,
                        'customer'
                    );

                    // Commit after email delivery
                    $pdo->commit();

                    // Store pending customer verification session
                    $_SESSION['pending_customer_user_id'] = $userId;

                    unset(
                        $_SESSION['dev_otp_preview'],
                        $_SESSION['dev_otp_purpose']
                    );

                    // Redirect to OTP verification page
                    header('Location: verify-otp.php');
                    exit;
                }

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log(
                    "PARAMS customer registration error: " . $e->getMessage()
                );

                $errors[] = "Registration could not be completed. Please try again.";
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>


<style>

/* ==========================================
   CUSTOMER REGISTRATION DESIGN
========================================== */

/* Password wrapper */

.customer-password-wrapper {
    position: relative;
    display: block;
    width: 100%;
}

.customer-password-wrapper input {
    padding-right: 45px !important;
}

.customer-password-wrapper .password-toggle {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);

    width: 22px;
    height: 22px;

    display: flex;
    align-items: center;
    justify-content: center;

    padding: 0;
    margin: 0;

    border: none;
    outline: none;
    box-shadow: none;
    background: transparent;

    font-size: 13px;
    cursor: pointer;
    z-index: 10;
}

/* Form notes */

.customer-field-note {
    display: block;
    color: #777078;
    font-size: 12px;
    margin-top: 6px;
}

/* Error messages */

.customer-auth-error {
    padding: 12px;
    background: #FCE8E8;
    color: #A11B1B;
    border-radius: 8px;
    margin-bottom: 12px;
    font-size: 13px;
}

/* Registration button */

.customer-auth-form .auth-submit {
    margin-top: 28px;
}

/* Responsive */

@media(max-width:700px) {

    .customer-auth-form {
        width: 100%;
    }

}

</style>


<!-- ==========================================
     CUSTOMER REGISTRATION PAGE
========================================== -->

<main class="auth-page">

    <div class="auth-card">


        <!-- LEFT WELCOME PANEL -->

        <div class="auth-welcome">

            <div class="auth-brand">
                PARAM<span>S</span>
            </div>

            <p class="auth-small-heading">
                WHERE TRADITION MEETS ART
            </p>

            <h1>Welcome to PARAMS!</h1>

            <p>
                Discover the beauty of Indian craftsmanship.
                Explore unique handmade products, support
                talented artisans and bring traditional art
                into your everyday life.
            </p>

            <div class="auth-decoration">
                ✦ &nbsp; ✦ &nbsp; ✦
            </div>

        </div>


        <!-- RIGHT REGISTRATION FORM -->

        <div class="auth-form-section">

            <p class="auth-eyebrow">
                CUSTOMER PORTAL
            </p>

            <h2>Create Account</h2>

            <p class="auth-subtitle">
                Join PARAMS and discover handcrafted treasures.
            </p>


            <!-- ERROR MESSAGES -->

            <?php if (!empty($errors)): ?>

                <?php foreach ($errors as $error): ?>

                    <div class="customer-auth-error">

                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>


            <!-- REGISTRATION FORM -->

            <form
                method="POST"
                action=""
                class="customer-auth-form"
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


                <!-- FULL NAME -->

                <label for="full_name">
                    Full Name
                </label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="150"
                    placeholder="Enter your full name"
                    value="<?= htmlspecialchars(
                        $fullName,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                    autocomplete="name"
                    required
                >


                <!-- EMAIL -->

                <label for="email">
                    Email Address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    placeholder="Enter your email address"
                    value="<?= htmlspecialchars(
                        $email,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                    autocomplete="email"
                    required
                >


                <!-- MOBILE -->

                <label for="mobile">
                    Mobile Number
                </label>

                <input
                    type="tel"
                    id="mobile"
                    name="mobile"
                    maxlength="20"
                    placeholder="Enter your 10-digit mobile number"
                    value="<?= htmlspecialchars(
                        $mobileInput,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                    autocomplete="tel"
                    required
                >

                <span class="customer-field-note">
                    Enter a valid Indian mobile number starting with 6, 7, 8 or 9.
                </span>


                <!-- PASSWORD -->

                <label for="password">
                    Password
                </label>

                <div class="customer-password-wrapper">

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

                <span class="customer-field-note">
                    Password must contain at least 8 characters.
                </span>


                <!-- CONFIRM PASSWORD -->

                <label for="confirm_password">
                    Confirm Password
                </label>

                <div class="customer-password-wrapper">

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


                <!-- SUBMIT -->

                <button
                    type="submit"
                    class="auth-submit"
                >
                    Create Customer Account
                </button>

            </form>


            <!-- LOGIN LINK -->

            <div class="auth-register-link">

                Already have a customer account?

                <a href="customer-login.php">
                    Login to Your Account
                </a>

            </div>


            <!-- HOMEPAGE LINK -->

            <a
                href="../index.php"
                class="auth-back-link"
            >
                ← Back to Homepage
            </a>

        </div>

    </div>

</main>


<!-- ==========================================
     SHOW / HIDE PASSWORD
========================================== -->

<script>

function togglePassword(fieldId, button) {

    const passwordField = document.getElementById(fieldId);

    const isHidden = passwordField.type === "password";

    passwordField.type = isHidden ? "text" : "password";

    if (isHidden) {

        button.textContent = "🙈";

        button.setAttribute(
            "aria-label",
            "Hide password"
        );

        button.setAttribute(
            "title",
            "Hide password"
        );

    } else {

        button.textContent = "👁️";

        button.setAttribute(
            "aria-label",
            "Show password"
        );

        button.setAttribute(
            "title",
            "Show password"
        );

    }
}

</script>


<?php require_once __DIR__ . '/../includes/footer.php'; ?>
