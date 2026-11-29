
<?php

// ==========================================
// PARAMS - SECURE ARTISAN LOGIN
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$errors = [];
$email = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {

        $errors[] = "Invalid form submission. Please refresh and try again.";

    } else {

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Please enter a valid email address.";
        }

        if ($password === '') {
            $errors[] = "Please enter your password.";
        }

        if (empty($errors)) {

            try {

                // Find existing artisan account
                $query = $pdo->prepare(
                    "SELECT
                        u.id,
                        u.full_name,
                        u.email,
                        u.password_hash,
                        u.status,
                        ap.business_name,
                        ap.approval_status
                     FROM users u
                     LEFT JOIN artisan_profiles ap
                        ON ap.user_id = u.id
                     WHERE u.email = :email
                       AND u.role = 'artisan'
                     LIMIT 1"
                );

                $query->execute([
                    ':email' => $email
                ]);

                $artisan = $query->fetch(PDO::FETCH_ASSOC);

                if (
                    !$artisan ||
                    !password_verify(
                        $password,
                        $artisan['password_hash']
                    )
                ) {

                    $errors[] = "Incorrect email or password.";

                } else {

                    // Check registration verification
                    $otpQuery = $pdo->prepare(
                        "SELECT id
                         FROM otp_verifications
                         WHERE user_id = :user_id
                           AND purpose IN (
                               'artisan_mobile_verification',
                               'artisan_email_verification'
                           )
                           AND is_verified = 1
                         LIMIT 1"
                    );

                    $otpQuery->execute([
                        ':user_id' => $artisan['id']
                    ]);

                    $registrationVerified = (bool) $otpQuery->fetch();

                    if (!$registrationVerified) {

                        $errors[] = "Your registration mobile number has not been verified. Please contact the administrator.";

                                        } elseif (
                        $artisan['approval_status'] === 'rejected' &&
                        $artisan['status'] === 'suspended'
                    ) {

                        // Allow rejected artisan to access ONLY the rejection notice
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $artisan['id'];
                        $_SESSION['role'] = 'artisan';
                        $_SESSION['full_name'] = $artisan['full_name'];
                        $_SESSION['business_name'] = $artisan['business_name'];
                        $_SESSION['artisan_rejection_access'] = true;

                        header('Location: ../artisan/rejection-notice.php');
                        exit;

                    } elseif ($artisan['status'] === 'suspended') {

                        $errors[] = "Your account has been suspended. Please contact the administrator.";

                    } elseif (
                        $artisan['status'] !== 'active' ||
                        $artisan['approval_status'] !== 'approved'
                    ) {

                        $errors[] = "Your registration is verified, but your artisan account is still awaiting admin approval.";

                    } else {

                        // Successful login
                        session_regenerate_id(true);

                        $_SESSION['user_id'] = $artisan['id'];
                        $_SESSION['role'] = 'artisan';
                        $_SESSION['full_name'] = $artisan['full_name'];
                        $_SESSION['business_name'] = $artisan['business_name'];

                        // One-time success message
                        $_SESSION['login_success'] =
                            'Login Successful! Welcome back, ' .
                            $artisan['full_name'] . '!';

                        // Fresh CSRF token
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                        header('Location: ../artisan/dashboard.php');
                        exit;
                    }
                }

            } catch (PDOException $e) {

                error_log("PARAMS artisan login error: " . $e->getMessage());

                $errors[] = "Login could not be completed. Please try again.";
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<style>

/* Password field styling */

.auth-password-wrapper {
    position: relative;
    width: 100%;
}

.auth-password-wrapper input {
    padding-right: 42px !important;
}

.auth-password-wrapper .password-toggle {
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
    background: transparent;
    font-size: 13px;
    cursor: pointer;
    z-index: 10;
}

.auth-password-wrapper .password-toggle:hover,
.auth-password-wrapper .password-toggle:focus {
    background: transparent;
    border: none;
    box-shadow: none;
    outline: none;
}

</style>


<!-- ==========================================
     PARAMS ARTISAN LOGIN PAGE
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

            <h1>Welcome Back, Artisan!</h1>

            <p>
                Your creativity keeps Indian traditions alive.
                Access your artisan account, manage your business
                and continue sharing your beautiful handmade
                creations with the world.
            </p>

            <div class="auth-decoration">
                ✦ &nbsp; ✦ &nbsp; ✦
            </div>

        </div>


        <!-- RIGHT LOGIN FORM -->

        <div class="auth-form-section">

            <p class="auth-eyebrow">
                ARTISAN PORTAL
            </p>

            <h2>Sign In</h2>

            <p class="auth-subtitle">
                Access your PARAMS artisan account.
            </p>


            <!-- ERROR MESSAGES -->

            <?php if (!empty($errors)): ?>

                <?php foreach ($errors as $error): ?>

                    <div class="auth-error">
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
                data-remember-email-key="params_artisan_login_email"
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


                <!-- EMAIL -->

                <label for="email">
                    Email Address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your registered email"
                    maxlength="150"
                    value="<?= htmlspecialchars(
                        $email,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>"
                    autocomplete="username"
                    required
                >


                <!-- PASSWORD -->

                <label for="password">
                    Password
                </label>

                <div class="auth-password-wrapper">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        autocomplete="current-password"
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


                <!-- REMEMBER EMAIL -->

                <div class="remember-email-option">

                    <input
                        type="checkbox"
                        id="remember_email"
                        data-remember-email-checkbox
                    >

                    <label for="remember_email">
                        Remember my email on this device
                    </label>

                </div>


                <!-- FORGOT PASSWORD -->

                <p style="text-align:right; margin:-8px 0 18px;">

                    <a
                        id="artisanForgotPassword"
                        href="forgot-password.php?role=artisan"
                        style="color:#51247A; font-weight:600;"
                    >
                        Forgot password?
                    </a>

                </p>


                <!-- LOGIN BUTTON -->

                <button type="submit" class="auth-submit">
                    Login to PARAMS
                </button>

            </form>


            <!-- REGISTRATION LINK -->

            <div class="auth-register-link">

                Don't have an artisan account?

                <a href="artisan-register.php">
                    Create Artisan Account
                </a>

            </div>


            <!-- HOMEPAGE LINK -->

            <a href="../index.php" class="auth-back-link">
                ← Back to Homepage
            </a>

        </div>

    </div>

</main>


<!-- ==========================================
     JAVASCRIPT
========================================== -->

<script>

// Forgot password email link

const artisanForgotPassword =
    document.getElementById('artisanForgotPassword');

const artisanEmailInput =
    document.getElementById('email');

function updateArtisanForgotPasswordLink() {

    if (!artisanForgotPassword || !artisanEmailInput) return;

    const email = artisanEmailInput.value.trim();

    const url = new URL(
        artisanForgotPassword.href,
        window.location.href
    );

    if (email) {
        url.searchParams.set('email', email);
    } else {
        url.searchParams.delete('email');
    }

    artisanForgotPassword.href =
        url.pathname + url.search;
}

artisanEmailInput?.addEventListener(
    'input',
    updateArtisanForgotPasswordLink
);

updateArtisanForgotPasswordLink();


// Show / Hide Password

function togglePassword(fieldId, button) {

    const passwordField =
        document.getElementById(fieldId);

    const isHidden =
        passwordField.type === "password";

    passwordField.type =
        isHidden ? "text" : "password";

    button.textContent =
        isHidden ? "🙈" : "👁️";

    button.setAttribute(
        "aria-label",
        isHidden ? "Hide password" : "Show password"
    );

    button.setAttribute(
        "title",
        isHidden ? "Hide password" : "Show password"
    );
}

</script>


<!-- REMEMBER EMAIL SCRIPT -->

<script src="../js/remember-login-email.js"></script>


<?php require_once __DIR__ . '/../includes/footer.php'; ?>
