
<?php

// PARAMS - CUSTOMER DASHBOARD

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Check customer login
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header('Location: ../auth/customer-login.php');
    exit;
}

try {

    // Fetch customer details from database
    $query = $pdo->prepare(
        "SELECT id, full_name, email, mobile, status
         FROM users
         WHERE id = :user_id
           AND role = 'customer'
         LIMIT 1"
    );

    $query->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $customer = $query->fetch();

    if (!$customer || $customer['status'] !== 'active') {
        $_SESSION = [];
        session_destroy();

        header('Location: ../auth/customer-login.php');
        exit;
    }

} catch (PDOException $e) {

    error_log("PARAMS customer dashboard error: " . $e->getMessage());

    http_response_code(500);
    exit("Customer dashboard could not be loaded. Please try again later.");
}

require_once __DIR__ . '/../includes/header.php';

?>

<main class="section">

    <div class="section-title">
        <h1>My Customer Dashboard</h1>

        <p class="section-description">
            Welcome back,
            <?php echo htmlspecialchars($customer['full_name'], ENT_QUOTES, 'UTF-8'); ?>!
            Welcome to your PARAMS account.
        </p>
    </div>

    <div class="registration-container">

        <h2>My Profile</h2>

        <p>
            <strong>Full Name:</strong>
            <?php echo htmlspecialchars($customer['full_name'], ENT_QUOTES, 'UTF-8'); ?>
        </p>

        <p>
            <strong>Email Address:</strong>
            <?php echo htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8'); ?>
        </p>

        <p>
            <strong>Mobile Number:</strong>
            <?php echo htmlspecialchars($customer['mobile'] ?? 'Not provided', ENT_QUOTES, 'UTF-8'); ?>
        </p>

        <p>
            <strong>Account Status:</strong>
            <?php echo htmlspecialchars($customer['status'], ENT_QUOTES, 'UTF-8'); ?>
        </p>

        <hr>

        <h2>My Shopping</h2>

        <p>Explore beautiful handmade products from Indian artisans.</p>

        <a href="../index.php" class="btn">
            Explore Handicrafts
        </a>

        <hr>

        <h2>My Account</h2>

        <p>Manage your PARAMS account and shopping activities.</p>

        <a href="../auth/logout.php" class="btn">
            Logout
        </a>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
