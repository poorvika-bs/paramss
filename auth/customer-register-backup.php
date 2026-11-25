
<?php

// PARAMS - CUSTOMER REGISTRATION

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$errors = [];
$success = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$fullName = '';
$email = '';
$mobile = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh the page.";

    } else {

        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $mobile = trim($_POST['mobile'] ?? '');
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

        // Validate mobile
        if (
            $mobile !== '' &&
            !preg_match('/^[0-9+\-\s()]{7,20}$/', $mobile)
        ) {
            $errors[] = "Please enter a valid mobile number.";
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

                // Create customer account
                if (empty($errors)) {

                    $passwordHash = password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    );

                    $insert = $pdo->prepare(
                        "INSERT INTO users
                         (full_name, email, mobile, password_hash, role, status)
                         VALUES
                         (:full_name, :email, :mobile, :password_hash, 'customer', 'active')"
                    );

                    $insert->execute([
                        ':full_name' => $fullName,
                        ':email' => $email,
                        ':mobile' => ($mobile !== '') ? $mobile : null,
                        ':password_hash' => $passwordHash
                    ]);

                    $success = "Your customer account has been created successfully. You can now log in.";

                    // Clear the form values
                    $fullName = '';
                    $email = '';
                    $mobile = '';
                }

            } catch (PDOException $e) {

                error_log("PARAMS customer registration error: " . $e->getMessage());

                $errors[] = "Registration could not be completed. Please try again.";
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

<main class="section">

    <div class="section-title">

        <h1>Customer Registration</h1>

        <p class="section-description">
            Create your account and explore India's beautiful handicrafts.
        </p>

    </div>

    <div class="registration-container">

        <?php foreach ($errors as $error): ?>

            <p><?php echo htmlspecialchars($error); ?></p>

        <?php endforeach; ?>

        <?php if ($success !== ''): ?>

            <p><?php echo htmlspecialchars($success); ?></p>

            <p>
                <a href="customer-login.php">Go to Customer Login</a>
            </p>

        <?php else: ?>

            <form method="POST" action="">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <h2>Create Your Account</h2>

                <label for="full_name">Full Name</label>

                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    maxlength="150"
                    value="<?php echo htmlspecialchars($fullName); ?>"
                    placeholder="Enter your full name"
                    required
                >

                <label for="email">Email Address</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="150"
                    value="<?php echo htmlspecialchars($email); ?>"
                    placeholder="Enter your email"
                    required
                >

                <label for="mobile">Mobile Number</label>

                <input
                    type="tel"
                    id="mobile"
                    name="mobile"
                    maxlength="20"
                    value="<?php echo htmlspecialchars($mobile); ?>"
                    placeholder="Enter your mobile number"
                >

                <label for="password">Password</label>

                <div class="password-wrapper">

                    <input
                        type="password"
                        id="password"
                        name="password"
                        minlength="8"
                        placeholder="Minimum 8 characters"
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
                        placeholder="Re-enter your password"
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

                <button type="submit" class="btn">
                    Create Customer Account
                </button>

                <p style="text-align:center; margin-top:20px;">
                    Already registered?
                    <a href="customer-login.php">Login here</a>
                </p>

            </form>

        <?php endif; ?>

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
