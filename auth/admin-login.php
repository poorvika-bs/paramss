
<?php

// ==========================================
// PARAMS - SECURE ADMIN LOGIN
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/admin-access.php';

$errors = [];
$email = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {
        $errors[] = "Invalid form submission. Please refresh the page.";

    } else {

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $accessCode = $_POST['access_code'] ?? '';

        // Validate fields
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Enter a valid email address.";
        }

        if ($password === '') {
            $errors[] = "Enter your password.";
        }

        if ($accessCode === '') {
            $errors[] = "Enter the Admin Access Code.";
        }

        // Verify shared access code
        if (
            empty($errors) &&
            !hash_equals(
                PARAMS_ADMIN_ACCESS_CODE,
                $accessCode
            )
        ) {
            $errors[] = "Invalid administrator login details.";
        }

        // Verify admin account
        if (empty($errors)) {

            try {

                $query = $pdo->prepare(
                    "SELECT
                        id,
                        full_name,
                        email,
                        password_hash,
                        status
                     FROM users
                     WHERE email = :email
                       AND role = 'admin'
                     LIMIT 1"
                );

                $query->execute([
                    ':email' => $email
                ]);

                $admin = $query->fetch();

                if (
                    !$admin ||
                    !password_verify(
                        $password,
                        $admin['password_hash']
                    )
                ) {

                    $errors[] = "Invalid administrator login details.";

                } elseif ($admin['status'] !== 'active') {

                    $errors[] = "This administrator account is not active.";

                } else {

                    // Secure session regeneration
                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $admin['id'];
                    $_SESSION['role'] = 'admin';
                    $_SESSION['full_name'] = $admin['full_name'];

                    // Fresh CSRF token
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: ../admin/dashboard.php');
                    exit;
                }

            } catch (PDOException $e) {

                error_log(
                    "PARAMS admin login error: " . $e->getMessage()
                );

                $errors[] = "Login could not be completed. Please try again.";
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';

?>

<style>

/* Admin password and access-code fields */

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
     PARAMS ADMIN LOGIN PAGE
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

            <h1>Welcome Admin!</h1>

            <p>
                Manage the PARAMS marketplace, oversee artisan
                applications, support customers and help preserve
                the beauty of Indian craftsmanship.
            </p>

            <div class="auth-decoration">
                ✦ &nbsp; ✦ &nbsp; ✦
            </div>

        </div>


        <!-- RIGHT LOGIN FORM -->

        <div class="auth-form-section">

            <p class="auth-eyebrow">
                ADMINISTRATOR PORTAL
            </p>

            <h2>Sign In</h2>

            <p class="auth-subtitle">
                Secure access to your PARAMS administration account.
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
                data-remember-email-key="params_admin_login_email"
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
                    Admin Email
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    placeholder="Enter your admin email"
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


                <!-- ADMIN ACCESS CODE -->

                <label for="access_code">
                    Admin Access Code
                </label>

                <div class="auth-password-wrapper">

                    <input
                        type="password"
                        id="access_code"
                        name="access_code"
                        placeholder="Enter admin access code"
                        autocomplete="off"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword('access_code', this)"
                        aria-label="Show admin access code"
                        title="Show admin access code"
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


                <!-- LOGIN BUTTON -->

                <button type="submit" class="auth-submit">
                    Secure Admin Login
                </button>

            </form>


            <!-- BACK TO HOMEPAGE -->

            <a href="../index.php" class="auth-back-link">
                ← Back to Homepage
            </a>

        </div>

    </div>

</main>


<!-- ==========================================
     SHOW / HIDE PASSWORD SCRIPT
========================================== -->

<script>

function togglePassword(fieldId, button) {

    const field = document.getElementById(fieldId);

    const isHidden = field.type === 'password';

    const label = fieldId === 'access_code'
        ? 'admin access code'
        : 'password';

    field.type = isHidden ? 'text' : 'password';

    button.textContent = isHidden ? '🙈' : '👁️';

    button.setAttribute(
        'aria-label',
        `${isHidden ? 'Hide' : 'Show'} ${label}`
    );

    button.setAttribute(
        'title',
        `${isHidden ? 'Hide' : 'Show'} ${label}`
    );
}

</script>


<!-- REMEMBER EMAIL SCRIPT -->

<script src="../js/remember-login-email.js"></script>


<?php require_once __DIR__ . '/../includes/footer.php'; ?>
