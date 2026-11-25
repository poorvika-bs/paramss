<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/otp-mailer.php';

$allowedRoles = ['customer', 'artisan'];
$role = strtolower(trim($_GET['role'] ?? $_POST['role'] ?? ''));

if (!in_array($role, $allowedRoles, true)) {
    $role = 'customer';
}

$errors = [];
$notice = '';
$email = trim($_POST['email'] ?? $_GET['email'] ?? '');
$otpPurpose = 'password_reset_' . $role;
$loginPage = $role === 'artisan'
    ? 'artisan-login.php'
    : 'customer-login.php';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    )
) {
    $errors[] = 'Invalid form submission. Please refresh the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'send';

    try {
        if ($action === 'send') {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Enter a valid email address.';
            } else {
                $query = $pdo->prepare(
                    'SELECT id, full_name, email
                     FROM users
                     WHERE email = :email AND role = :role
                     LIMIT 1'
                );
                $query->execute([
                    ':email' => $email,
                    ':role' => $role
                ]);
                $user = $query->fetch(PDO::FETCH_ASSOC);

                if ($user) {
                    $maySend = true;
                    $latestQuery = $pdo->prepare(
                        'SELECT id, created_at
                         FROM otp_verifications
                         WHERE user_id = :user_id AND purpose = :purpose
                         ORDER BY id DESC
                         LIMIT 1'
                    );
                    $latestQuery->execute([
                        ':user_id' => (int) $user['id'],
                        ':purpose' => $otpPurpose
                    ]);
                    $latest = $latestQuery->fetch(PDO::FETCH_ASSOC);

                    if ($latest) {
                        $cooldownQuery = $pdo->prepare(
                            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
                             FROM otp_verifications
                             WHERE id = :id'
                        );
                        $cooldownQuery->execute([':id' => (int) $latest['id']]);
                        $cooldown = $cooldownQuery->fetch(PDO::FETCH_ASSOC);
                        if ((int) ($cooldown['elapsed'] ?? 0) < 60) {
                            $notice = 'If an account matches this email, a password reset code has been sent.';
                            $maySend = false;
                        }
                    }

                    if ($maySend) {
                        $otp = (string) random_int(100000, 999999);
                        $otpHash = password_hash($otp, PASSWORD_DEFAULT);
                        $expiresAt = date('Y-m-d H:i:s', time() + 600);

                        $insert = $pdo->prepare(
                            'INSERT INTO otp_verifications
                             (user_id, otp_hash, purpose, expires_at, attempts, is_verified)
                             VALUES
                             (:user_id, :otp_hash, :purpose, :expires_at, 0, 0)'
                        );
                        $insert->execute([
                            ':user_id' => (int) $user['id'],
                            ':otp_hash' => $otpHash,
                            ':purpose' => $otpPurpose,
                            ':expires_at' => $expiresAt
                        ]);

                        sendPasswordResetOtpEmail(
                            $user['email'],
                            $user['full_name'],
                            $otp,
                            $role
                        );

                        $_SESSION['pending_password_reset_user_id'] = (int) $user['id'];
                        $_SESSION['pending_password_reset_role'] = $role;
                        $_SESSION['pending_password_reset_email'] = $user['email'];
                        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                        $notice = 'If an account matches this email, a password reset code has been sent.';
                    }
                } else {
                    $notice = 'If an account matches this email, a password reset code has been sent.';
                }
            }

        } elseif ($action === 'reset') {
            $userId = (int) ($_SESSION['pending_password_reset_user_id'] ?? 0);
            $sessionRole = $_SESSION['pending_password_reset_role'] ?? '';
            $otp = trim($_POST['otp'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirmPassword = $_POST['confirm_password'] ?? '';

            if (
                $userId <= 0 ||
                $sessionRole !== $role
            ) {
                $errors[] = 'Your reset request could not be found. Please request a new code.';
            } elseif (!preg_match('/^[0-9]{6}$/', $otp)) {
                $errors[] = 'Enter a valid six-digit reset code.';
            } elseif (strlen($password) < 8) {
                $errors[] = 'Password must contain at least 8 characters.';
            } elseif ($password !== $confirmPassword) {
                $errors[] = 'Passwords do not match.';
            } else {
                $otpQuery = $pdo->prepare(
                    'SELECT id, otp_hash, expires_at, attempts, is_verified
                     FROM otp_verifications
                     WHERE user_id = :user_id
                       AND purpose = :purpose
                       AND is_verified = 0
                     ORDER BY id DESC
                     LIMIT 1'
                );
                $otpQuery->execute([
                    ':user_id' => $userId,
                    ':purpose' => $otpPurpose
                ]);
                $record = $otpQuery->fetch(PDO::FETCH_ASSOC);

                if (!$record) {
                    $errors[] = 'No active reset code was found. Please request a new code.';
                } elseif (strtotime($record['expires_at']) <= time()) {
                    $errors[] = 'Your reset code has expired. Please request a new code.';
                } elseif ((int) $record['attempts'] >= 5) {
                    $errors[] = 'You have used all 5 attempts. Please request a new code.';
                } elseif (!password_verify($otp, $record['otp_hash'])) {
                    $update = $pdo->prepare(
                        'UPDATE otp_verifications
                         SET attempts = attempts + 1
                         WHERE id = :id AND attempts < 5'
                    );
                    $update->execute([':id' => (int) $record['id']]);
                    $errors[] = 'Incorrect reset code.';
                } else {
                    $pdo->beginTransaction();

                    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                    $userUpdate = $pdo->prepare(
                        'UPDATE users
                         SET password_hash = :password_hash
                         WHERE id = :id AND role = :role'
                    );
                    $userUpdate->execute([
                        ':password_hash' => $passwordHash,
                        ':id' => $userId,
                        ':role' => $role
                    ]);

                    if ($userUpdate->rowCount() !== 1) {
                        throw new RuntimeException('Password could not be updated.');
                    }

                    $verifyOtp = $pdo->prepare(
                        'UPDATE otp_verifications
                         SET is_verified = 1
                         WHERE id = :id'
                    );
                    $verifyOtp->execute([':id' => (int) $record['id']]);
                    $pdo->commit();

                    unset(
                        $_SESSION['pending_password_reset_user_id'],
                        $_SESSION['pending_password_reset_role'],
                        $_SESSION['pending_password_reset_email']
                    );

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    $notice = 'Your password has been reset. You can now log in.';
                }
            }
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('PARAMS password reset error: ' . $e->getMessage());
        $errors[] = 'The password reset request could not be completed. Please try again.';
    }
}

$hasPendingReset = (
    (int) ($_SESSION['pending_password_reset_user_id'] ?? 0) > 0 &&
    ($_SESSION['pending_password_reset_role'] ?? '') === $role
);

$roleLabel = ucfirst($role);

require_once __DIR__ . '/../includes/header.php';
?>

<main class="section">
    <div class="section-title">
        <h1>Reset <?php echo htmlspecialchars($roleLabel); ?> Password</h1>
        <p class="section-description">Enter your email to receive a verification code.</p>
    </div>

    <div class="registration-container">
        <?php foreach ($errors as $error): ?>
            <p style="color:#b00020; text-align:center;">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endforeach; ?>

        <?php if ($notice !== ''): ?>
            <p style="color:green; text-align:center;">
                <?php echo htmlspecialchars($notice); ?>
            </p>
        <?php endif; ?>

        <?php if (!$hasPendingReset): ?>
            <form method="POST" action="">
                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">
                <input type="hidden" name="action" value="send">

                <label for="email"><?php echo htmlspecialchars($roleLabel); ?> Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?php echo htmlspecialchars($email); ?>"
                    maxlength="150"
                    autocomplete="email"
                    required
                >

                <button type="submit" class="btn">Send Reset Code</button>
            </form>
        <?php else: ?>
            <p style="text-align:center;">
                A reset code was sent to
                <strong><?php echo htmlspecialchars($_SESSION['pending_password_reset_email']); ?></strong>.
            </p>

            <form method="POST" action="">
                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">
                <input type="hidden" name="action" value="reset">

                <label for="otp">Six-Digit Reset Code</label>
                <input
                    type="text"
                    id="otp"
                    name="otp"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    minlength="6"
                    maxlength="6"
                    required
                >

                <label for="password">New Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <label for="confirm_password">Confirm New Password</label>
                <input
                    type="password"
                    id="confirm_password"
                    name="confirm_password"
                    minlength="8"
                    autocomplete="new-password"
                    required
                >

                <button type="submit" class="btn">Reset Password</button>
            </form>

            <form method="POST" action="" style="margin-top:15px;">
                <input type="hidden" name="csrf_token"
                       value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                <input type="hidden" name="role" value="<?php echo htmlspecialchars($role); ?>">
                <input type="hidden" name="email"
                       value="<?php echo htmlspecialchars($_SESSION['pending_password_reset_email']); ?>">
                <input type="hidden" name="action" value="send">
                <button type="submit" class="btn">Resend Code</button>
            </form>
        <?php endif; ?>

        <p style="text-align:center; margin-top:20px;">
            <a href="<?php echo htmlspecialchars($loginPage); ?>">Back to Login</a>
        </p>
    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
