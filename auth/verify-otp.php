
<?php
// PARAMS - CUSTOMER AND ARTISAN EMAIL OTP VERIFICATION

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/otp-mailer.php';

$errors = [];
$success = '';
$notice = '';
$otpPurpose = '';
$userId = 0;
$userRole = '';
$email = '';
$remainingSeconds = 0;
$otpRecord = null;

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Identify the account waiting for verification
if (!empty($_SESSION['pending_customer_user_id'])) {
    $userId = (int) $_SESSION['pending_customer_user_id'];
    $userRole = 'customer';
    $otpPurpose = 'customer_email_verification';

} elseif (!empty($_SESSION['pending_artisan_user_id'])) {
    $userId = (int) $_SESSION['pending_artisan_user_id'];
    $userRole = 'artisan';
    $otpPurpose = 'artisan_email_verification';
}

// Retrieve account and latest OTP
if ($userId > 0) {
    try {
        $userQuery = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.role, u.status,
                    ap.business_name
             FROM users u
             LEFT JOIN artisan_profiles ap ON ap.user_id = u.id
             WHERE u.id = :id AND u.role = :role
             LIMIT 1"
        );

        $userQuery->execute([
            ':id' => $userId,
            ':role' => $userRole
        ]);

        $user = $userQuery->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $errors[] = "Account not found. Please register again.";
            $userId = 0;
        } else {
            $email = $user['email'] ?? '';

            $otpQuery = $pdo->prepare(
                "SELECT id, otp_hash, purpose, expires_at,
                        attempts, is_verified, created_at
                 FROM otp_verifications
                 WHERE user_id = :user_id
                   AND purpose = :purpose
                 ORDER BY id DESC
                 LIMIT 1"
            );

            $otpQuery->execute([
                ':user_id' => $userId,
                ':purpose' => $otpPurpose
            ]);

            $otpRecord = $otpQuery->fetch(PDO::FETCH_ASSOC);

            if (!$otpRecord) {
                $errors[] = "No verification code was found. Please contact support.";
            } elseif ((int) $otpRecord['is_verified'] === 1) {
                $errors[] = "This email address has already been verified.";
            } else {
                // Calculate resend cooldown using the database clock
                $cooldownQuery = $pdo->prepare(
                    "SELECT GREATEST(
                        0,
                        60 - TIMESTAMPDIFF(SECOND, created_at, NOW())
                    ) AS remaining
                     FROM otp_verifications
                     WHERE id = :id"
                );

                $cooldownQuery->execute([
                    ':id' => $otpRecord['id']
                ]);

                $cooldown = $cooldownQuery->fetch(PDO::FETCH_ASSOC);
                $remainingSeconds = (int) ($cooldown['remaining'] ?? 0);
            }
        }

    } catch (PDOException $e) {
        error_log("PARAMS OTP loading error: " . $e->getMessage());
        $errors[] = "Verification page could not be loaded. Please try again.";
    }
}

// Process form submissions
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    $userId > 0 &&
    empty($errors)
) {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh the page.";

    } else {

        $action = $_POST['action'] ?? 'verify';

        try {

            // Always retrieve the latest OTP before processing
            $latestQuery = $pdo->prepare(
                "SELECT id, otp_hash, expires_at, attempts,
                        is_verified, created_at
                 FROM otp_verifications
                 WHERE user_id = :user_id
                   AND purpose = :purpose
                 ORDER BY id DESC
                 LIMIT 1"
            );

            $latestQuery->execute([
                ':user_id' => $userId,
                ':purpose' => $otpPurpose
            ]);

            $latestOtp = $latestQuery->fetch(PDO::FETCH_ASSOC);

            if (!$latestOtp) {
                $errors[] = "No OTP found. Please register again.";

            } elseif ((int) $latestOtp['is_verified'] === 1) {
                $errors[] = "This email address has already been verified.";

            } elseif ((int) $latestOtp['attempts'] >= 5) {
                $errors[] = "You have used all 5 attempts. Please try registering again.";

            } elseif ($action === 'resend') {

                // Enforce 60-second resend cooldown
                $cooldownQuery = $pdo->prepare(
                    "SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
                     FROM otp_verifications
                     WHERE id = :id"
                );

                $cooldownQuery->execute([
                    ':id' => $latestOtp['id']
                ]);

                $cooldownData = $cooldownQuery->fetch(PDO::FETCH_ASSOC);
                $elapsed = (int) ($cooldownData['elapsed'] ?? 0);

                if ($elapsed < 60) {
                    $remainingSeconds = 60 - $elapsed;
                    $errors[] = "Please wait {$remainingSeconds} seconds before requesting another OTP.";

                } else {

                    // Generate a fresh six-digit OTP
                    $newOtp = (string) random_int(100000, 999999);
                    $newOtpHash = password_hash(
                        $newOtp,
                        PASSWORD_DEFAULT
                    );

                    $newExpiry = date(
                        'Y-m-d H:i:s',
                        time() + 600
                    );

                    sendRegistrationOtpEmail(
                        $email,
                        $user['full_name'],
                        $newOtp,
                        $userRole
                    );

                    $insertOtp = $pdo->prepare(
                        "INSERT INTO otp_verifications
                         (user_id, otp_hash, purpose, expires_at,
                          attempts, is_verified)
                         VALUES
                         (:user_id, :otp_hash, :purpose, :expires_at, 0, 0)"
                    );

                    $insertOtp->execute([
                        ':user_id' => $userId,
                        ':otp_hash' => $newOtpHash,
                        ':purpose' => $otpPurpose,
                        ':expires_at' => $newExpiry
                    ]);

                    $notice = "A new verification code has been sent to your email address.";
                    $remainingSeconds = 60;
                }

            } elseif ($action === 'verify') {

                $enteredOtp = trim($_POST['otp'] ?? '');

                if (!preg_match('/^[0-9]{6}$/', $enteredOtp)) {
                    $errors[] = "Enter a valid six-digit OTP.";

                } elseif (strtotime($latestOtp['expires_at']) <= time()) {
                    $errors[] = "Your OTP has expired. Please request a new one.";

                } elseif (!password_verify(
                    $enteredOtp,
                    $latestOtp['otp_hash']
                )) {

                    $updateAttempts = $pdo->prepare(
                        "UPDATE otp_verifications
                         SET attempts = attempts + 1
                         WHERE id = :id AND attempts < 5"
                    );

                    $updateAttempts->execute([
                        ':id' => $latestOtp['id']
                    ]);

                    $attemptsUsed = min(
                        5,
                        (int) $latestOtp['attempts'] + 1
                    );

                    $attemptsLeft = 5 - $attemptsUsed;

                    if ($attemptsLeft > 0) {
                        $errors[] = "Incorrect OTP. You have {$attemptsLeft} attempts remaining.";
                    } else {
                        $errors[] = "Incorrect OTP. You have used all 5 attempts. Please register again.";
                    }

                } else {

                    $pdo->beginTransaction();

                    // Mark OTP as verified
                    $verifyQuery = $pdo->prepare(
                        "UPDATE otp_verifications
                         SET is_verified = 1
                         WHERE id = :id AND is_verified = 0"
                    );

                    $verifyQuery->execute([
                        ':id' => $latestOtp['id']
                    ]);

                    if ($verifyQuery->rowCount() !== 1) {
                        throw new RuntimeException(
                            "OTP verification could not be completed."
                        );
                    }

                    // Activate customer only after email verification.
                    // Artisan remains pending for admin approval.
                    if ($userRole === 'customer') {

                        $activateQuery = $pdo->prepare(
                            "UPDATE users
                             SET status = 'active'
                             WHERE id = :id
                               AND role = 'customer'
                               AND status = 'pending'"
                        );

                        $activateQuery->execute([
                            ':id' => $userId
                        ]);

                        if ($activateQuery->rowCount() !== 1) {
                            throw new RuntimeException(
                                "Customer account could not be activated."
                            );
                        }

                    } else {

                        // Artisan account remains pending until admin approval.
                        $artisanQuery = $pdo->prepare(
                            "UPDATE users
                             SET status = 'pending'
                             WHERE id = :id
                               AND role = 'artisan'"
                        );

                        $artisanQuery->execute([
                            ':id' => $userId
                        ]);
                    }

                    $pdo->commit();

                    // Sign the verified account in using the same session keys
                    // as the regular customer and artisan login forms.
                    session_regenerate_id(true);
                    $_SESSION['user_id'] = $userId;
                    $_SESSION['role'] = $userRole;
                    $_SESSION['full_name'] = $user['full_name'];
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    if ($userRole === 'customer') {
                        unset($_SESSION['pending_customer_user_id']);
                        if (empty($_SESSION['cart_csrf'])) {
                            $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
                        }
                        header('Location: ../customer/dashboard.php');
                    } else {
                        unset($_SESSION['pending_artisan_user_id']);
                        $_SESSION['business_name'] = $user['business_name'] ?? '';
                        header('Location: ../artisan/dashboard.php');
                    }

                    unset($_SESSION['dev_otp_preview'], $_SESSION['dev_otp_purpose']);
                    exit;
                }

            } else {
                $errors[] = "Invalid request.";
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log("PARAMS OTP verification error: " . $e->getMessage());
            $errors[] = "The verification request could not be completed. Please try again.";
        }
    }
}

// Show success message after verification redirect
if (!empty($_SESSION['otp_verification_success'])) {
    $success = $_SESSION['otp_verification_success'];
    unset($_SESSION['otp_verification_success']);
}

// Refresh latest OTP information for display
if ($userId > 0 && empty($success)) {
    try {
        $displayQuery = $pdo->prepare(
            "SELECT id, expires_at, attempts, is_verified
             FROM otp_verifications
             WHERE user_id = :user_id
               AND purpose = :purpose
             ORDER BY id DESC
             LIMIT 1"
        );

        $displayQuery->execute([
            ':user_id' => $userId,
            ':purpose' => $otpPurpose
        ]);

        $displayOtp = $displayQuery->fetch(PDO::FETCH_ASSOC);

        if ($displayOtp) {
            $attemptsUsed = (int) $displayOtp['attempts'];
            $attemptsLeft = max(0, 5 - $attemptsUsed);

            $cooldownQuery = $pdo->prepare(
                "SELECT GREATEST(
                    0,
                    60 - TIMESTAMPDIFF(SECOND, created_at, NOW())
                ) AS remaining
                 FROM otp_verifications
                 WHERE id = :id"
            );

            $cooldownQuery->execute([
                ':id' => $displayOtp['id']
            ]);

            $cooldown = $cooldownQuery->fetch(PDO::FETCH_ASSOC);
            $remainingSeconds = (int) ($cooldown['remaining'] ?? 0);
        }
    } catch (PDOException $e) {
        error_log("PARAMS OTP display error: " . $e->getMessage());
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="section">

    <div class="section-title">
        <h1>Email Verification</h1>
        <p class="section-description">
            Verify your email address to continue with PARAMS.
        </p>
    </div>

    <div class="registration-container">

        <?php if ($success !== ''): ?>

            <p style="color:green; text-align:center;">
                <?php echo htmlspecialchars($success); ?>
            </p>

            <?php if (strpos($success, 'artisan account') !== false): ?>
                <p style="text-align:center;">
                    <a href="artisan-login.php">Go to Artisan Login</a>
                </p>
            <?php else: ?>
                <p style="text-align:center;">
                    <a href="customer-login.php">Go to Customer Login</a>
                </p>
            <?php endif; ?>

            <p style="text-align:center;">
                <a href="../index.php">Back to Homepage</a>
            </p>

        <?php elseif ($userId <= 0): ?>

            <p style="text-align:center;">
                No account is currently waiting for verification.
            </p>

            <p style="text-align:center;">
                <a href="customer-register.php">Customer Registration</a>
                |
                <a href="artisan-register.php">Artisan Registration</a>
            </p>

        <?php else: ?>

            <h2 style="text-align:center;">Enter Your OTP</h2>

            <p style="text-align:center;">
                Account type:
                <strong><?php echo htmlspecialchars(ucfirst($userRole)); ?></strong>
            </p>

            <p style="text-align:center;">
                Email address:
                <strong><?php echo htmlspecialchars($email); ?></strong>
            </p>

            <?php if ($notice !== ''): ?>
                <p style="color:green; text-align:center;">
                    <?php echo htmlspecialchars($notice); ?>
                </p>
            <?php endif; ?>

            <?php foreach ($errors as $error): ?>
                <p style="color:red; text-align:center;">
                    <?php echo htmlspecialchars($error); ?>
                </p>
            <?php endforeach; ?>

            <?php if (isset($displayOtp) && (int) $displayOtp['attempts'] >= 5): ?>

                <p style="color:red; text-align:center;">
                    You have used all 5 verification attempts.
                </p>

            <?php elseif (isset($displayOtp) && strtotime($displayOtp['expires_at']) <= time()): ?>

                <p style="color:red; text-align:center;">
                    Your OTP has expired. Request a new OTP below.
                </p>

            <?php else: ?>

                <form method="POST" action="">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                    >

                    <input type="hidden" name="action" value="verify">

                    <label for="otp">Six-Digit OTP</label>

                    <input
                        type="text"
                        id="otp"
                        name="otp"
                        inputmode="numeric"
                        pattern="[0-9]{6}"
                        maxlength="6"
                        minlength="6"
                        placeholder="Enter your six-digit OTP"
                        autocomplete="one-time-code"
                        required
                    >

                    <button type="submit" class="btn">
                        Verify Email Address
                    </button>

                </form>

            <?php endif; ?>

            <form method="POST" action="" style="margin-top:20px;">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                >

                <input type="hidden" name="action" value="resend">

                <button
                    type="submit"
                    class="btn"
                    <?php echo ($remainingSeconds > 0 || (isset($displayOtp) && (int) $displayOtp['attempts'] >= 5)) ? 'disabled' : ''; ?>
                >
                    <?php
                    echo $remainingSeconds > 0
                        ? 'Resend OTP (' . $remainingSeconds . ' seconds)'
                        : 'Resend OTP';
                    ?>
                </button>

            </form>

            <p style="text-align:center; margin-top:20px;">
                <a href="../index.php">Back to Homepage</a>
            </p>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
