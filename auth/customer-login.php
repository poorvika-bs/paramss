
<?php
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

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh the page.";
    } else {

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Enter a valid email address.";
        }

        if ($password === '') {
            $errors[] = "Enter your password.";
        }

        if (empty($errors)) {
            try {

                $query = $pdo->prepare(
                    "SELECT id, full_name, email, password_hash, status
                     FROM users
                     WHERE email = :email AND role = 'customer'
                     LIMIT 1"
                );

                $query->execute([':email' => $email]);
                $customer = $query->fetch();

                if (
                    !$customer ||
                    !password_verify($password, $customer['password_hash'])
                ) {
                    $errors[] = "Incorrect email or password.";

                } elseif ($customer['status'] !== 'active') {
                    $errors[] = "Your account is not active. Please contact support.";

                } else {

                    session_regenerate_id(true);

                    $_SESSION['user_id'] = $customer['id'];
                    $_SESSION['role'] = 'customer';
                    $_SESSION['full_name'] = $customer['full_name'];

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    if (empty($_SESSION['cart_csrf'])) {
                        $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
                    }

                    header('Location: ../customer/dashboard.php');
                    exit;
                }

            } catch (PDOException $e) {

                error_log("PARAMS customer login error: " . $e->getMessage());
                $errors[] = "Login could not be completed. Please try again.";
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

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

<main class="auth-page">

    <div class="auth-card">

        <div class="auth-welcome">

            <div class="auth-brand">PARAM<span>S</span></div>

            <p class="auth-small-heading">
                WHERE TRADITION MEETS ART
            </p>

            <h1>Welcome Back!</h1>

            <p>
                Discover unique handmade treasures, celebrate Indian
                craftsmanship and support talented artisans.
            </p>

            <div class="auth-decoration">
                ✦ &nbsp; ✦ &nbsp; ✦
            </div>

        </div>

        <div class="auth-form-section">

            <p class="auth-eyebrow">CUSTOMER PORTAL</p>

            <h2>Sign In</h2>

            <p class="auth-subtitle">
                Access your PARAMS shopping account.
            </p>

            <?php if (!empty($errors)): ?>
                <?php foreach ($errors as $error): ?>
                    <div class="auth-error">
                        <?= htmlspecialchars($error) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <form method="POST" action="" data-remember-email-key="params_customer_login_email">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>"
                >

                <label for="email">Email Address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    placeholder="Enter your email"
                    value="<?= htmlspecialchars($email) ?>"
                    autocomplete="username"
                    required
                >

                <label for="password">Password</label>

                <div class="password-wrapper">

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

                <div class="remember-email-option">
                    <input type="checkbox" id="remember_email" data-remember-email-checkbox>
                    <label for="remember_email">Remember my email on this device</label>
                </div>

                <p style="text-align:right; margin:-8px 0 18px;">
                    <a
                        id="customerForgotPassword"
                        href="forgot-password.php?role=customer"
                        style="color:#51247A; font-weight:600;"
                    >Forgot password?</a>
                </p>

                <button type="submit" class="auth-submit">
                    Login to PARAMS
                </button>

            </form>

            <div class="auth-register-link">

                Don't have an account?

                <a href="customer-register.php">
                    Create Customer Account
                </a>

            </div>

            <a href="../index.php" class="auth-back-link">
                ← Back to Homepage
            </a>

        </div>

    </div>

</main>

<script>
const customerForgotPassword = document.getElementById('customerForgotPassword');
const customerEmailInput = document.getElementById('email');

function updateCustomerForgotPasswordLink() {
    if (!customerForgotPassword || !customerEmailInput) return;

    const email = customerEmailInput.value.trim();
    const url = new URL(customerForgotPassword.href, window.location.href);

    if (email) {
        url.searchParams.set('email', email);
    } else {
        url.searchParams.delete('email');
    }

    customerForgotPassword.href = url.pathname + url.search;
}

customerEmailInput?.addEventListener('input', updateCustomerForgotPasswordLink);
updateCustomerForgotPasswordLink();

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

<script src="../js/remember-login-email.js"></script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
