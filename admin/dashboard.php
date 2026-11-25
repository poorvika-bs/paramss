
<?php

// PARAMS - ADMIN DASHBOARD

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Check admin login
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: ../auth/admin-login.php');
    exit;
}

$errors = [];
$success = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Count products waiting for admin approval
$pendingProductCount = 0;

try {
    $productCountQuery = $pdo->query(
        "SELECT COUNT(*)
         FROM products
         WHERE product_status = 'inactive'"
    );

    $pendingProductCount = (int) $productCountQuery->fetchColumn();

} catch (PDOException $e) {
    error_log("PARAMS pending product count error: " . $e->getMessage());
    $errors[] = "Could not load pending product count.";
}

// Count customer orders
$orderCount = 0;

try {
    $orderCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM orders"
    )->fetchColumn();

} catch (PDOException $e) {
    error_log("PARAMS admin order count error: " . $e->getMessage());
    $errors[] = "Could not load order count.";
}

// Process artisan approval or rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = "Invalid form submission. Please refresh the page.";

    } else {

        $artisanId = filter_var(
            $_POST['artisan_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $action = $_POST['action'] ?? '';

        if (!$artisanId || !in_array($action, ['approve', 'reject'], true)) {
            $errors[] = "Invalid artisan request.";

        } else {

            try {

                if ($action === 'approve') {

                    $update = $pdo->prepare(
                        "UPDATE artisan_profiles ap
                         INNER JOIN users u ON u.id = ap.user_id
                         SET ap.approval_status = 'approved',
                             ap.approved_at = NOW(),
                             u.status = 'active'
                         WHERE ap.id = :artisan_id
                           AND ap.approval_status = 'pending'
                           AND u.status = 'pending'
                           AND EXISTS (
                               SELECT 1
                               FROM otp_verifications ov
                               WHERE ov.user_id = u.id
                                 AND ov.purpose = 'artisan_email_verification'
                                 AND ov.is_verified = 1
                           )"
                    );

                    $update->execute([
                        ':artisan_id' => $artisanId
                    ]);

                    if ($update->rowCount() > 0) {
                        $success = "Artisan approved successfully.";
                    } else {
                        $errors[] = "Artisan could not be approved. Check that their email is verified and the application is pending.";
                    }

                } else {

                    $update = $pdo->prepare(
                        "UPDATE artisan_profiles ap
                         INNER JOIN users u ON u.id = ap.user_id
                         SET ap.approval_status = 'rejected',
                             u.status = 'suspended'
                         WHERE ap.id = :artisan_id
                           AND ap.approval_status = 'pending'
                           AND u.status = 'pending'"
                    );

                    $update->execute([
                        ':artisan_id' => $artisanId
                    ]);

                    if ($update->rowCount() > 0) {
                        $success = "Artisan application rejected.";
                    } else {
                        $errors[] = "This application could not be rejected. It may already have been processed.";
                    }
                }

            } catch (PDOException $e) {

                error_log("PARAMS artisan approval error: " . $e->getMessage());
                $errors[] = "The request could not be completed. Please try again.";
            }
        }
    }
}

// Get pending artisan applications
try {

    $query = $pdo->query(
        "SELECT
            ap.id AS artisan_id,
            ap.business_name,
            ap.craft_category,
            ap.location,
            ap.years_experience,
            ap.biography,
            ap.profile_photo,
            ap.created_at,
            u.full_name,
            u.email,
            u.mobile,
            u.status,
            EXISTS (
                SELECT 1
                FROM otp_verifications ov
                WHERE ov.user_id = u.id
                  AND ov.purpose = 'artisan_email_verification'
                  AND ov.is_verified = 1
            ) AS email_verified
         FROM artisan_profiles ap
         INNER JOIN users u ON u.id = ap.user_id
         WHERE ap.approval_status = 'pending'
         ORDER BY ap.created_at ASC"
    );

    $pendingArtisans = $query->fetchAll();

} catch (PDOException $e) {

    error_log("PARAMS admin dashboard listing error: " . $e->getMessage());
    $errors[] = "Could not load artisan applications.";
    $pendingArtisans = [];
}

require_once __DIR__ . '/../includes/header.php';

?>

<style>
.admin-dashboard {
    display: flex;
    max-width: 1450px;
    min-height: 690px;
    margin: 30px auto;
    overflow: hidden;
    border: 1px solid #f0e4ed;
    border-radius: 16px;
    background: var(--elegant-white);
    box-shadow: 0 10px 35px rgba(50, 19, 79, .10);
    font-family: 'Poppins', sans-serif;
}

.admin-sidebar {
    display: flex;
    flex: 0 0 265px;
    flex-direction: column;
    padding: 30px 18px;
    color: var(--elegant-white);
    background: linear-gradient(160deg, var(--deep-purple), var(--royal-purple));
}

.admin-brand {
    padding: 0 12px;
    color: var(--elegant-white);
    font-family: 'Cinzel', serif;
    font-size: 28px;
    font-weight: 700;
    letter-spacing: 3px;
}

.admin-brand span {
    color: var(--gold);
}

.admin-sidebar-subtitle {
    margin: 5px 12px 38px;
    color: #e0d5e9;
    font-size: 11px;
    letter-spacing: .5px;
}

.admin-menu-label {
    margin: 0 12px 14px;
    color: var(--gold);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
}

.admin-sidebar-links {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.admin-sidebar-links a {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 14px 15px;
    border: 1px solid transparent;
    border-radius: 9px;
    color: #f3eaf8;
    font-size: 13px;
    transition: .2s ease;
}

.admin-sidebar-links a:hover,
.admin-sidebar-links a.active {
    border-color: var(--gold);
    background: var(--royal-pink);
    color: #fff;
}

.admin-sidebar-bottom {
    margin-top: auto;
    padding-top: 35px;
}

.admin-sidebar-bottom a {
    display: block;
    padding: 14px 15px;
    border-radius: 9px;
    color: #fff;
    font-size: 13px;
}

.admin-sidebar-bottom a:hover {
    background: rgba(194, 24, 91, .35);
    color: var(--gold);
}

.admin-main {
    flex: 1;
    min-width: 0;
    padding: 35px;
    background: var(--elegant-white);
}

.admin-topbar {
    margin-bottom: 28px;
}

.admin-topbar h1 {
    color: var(--deep-purple);
    font-family: 'Playfair Display', serif;
    font-size: 32px;
}

.admin-topbar p {
    margin-top: 5px;
    color: var(--text-muted);
}

.admin-content-title {
    margin-bottom: 18px;
    color: var(--deep-purple);
    font-family: 'Playfair Display', serif;
    font-size: 23px;
}

.admin-alert {
    margin-bottom: 12px;
    padding: 12px 15px;
    border-radius: 8px;
    background: var(--light-pink);
    color: var(--deep-purple);
}

.admin-alert a {
    color: var(--royal-purple);
    font-weight: 700;
    text-decoration: underline;
}

.admin-application-list {
    display: grid;
    gap: 18px;
}

.admin-application {
    padding: 22px;
    border: 1px solid #eaddec;
    border-left: 4px solid var(--royal-pink);
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(50, 19, 79, .06);
}

.admin-application h3 {
    margin-bottom: 14px;
    color: var(--royal-purple);
    font-family: 'Playfair Display', serif;
    font-size: 21px;
}

.admin-application p {
    margin: 7px 0;
    color: var(--text-dark);
    font-size: 14px;
}

.admin-application strong {
    color: var(--deep-purple);
}

.admin-application form {
    display: inline-block;
    margin: 8px 8px 0 0;
}

.admin-application button {
    border: 0;
    background: var(--royal-pink);
    color: #fff;
}

.admin-application button:hover {
    background: var(--deep-purple);
}

.admin-photo {
    width: 120px;
    height: 120px;
    margin-top: 8px;
    border-radius: 10px;
    object-fit: cover;
}

.admin-empty {
    padding: 24px;
    border-radius: 10px;
    background: #fff;
    color: var(--text-muted);
}

@media (max-width: 850px) {
    .admin-dashboard {
        flex-direction: column;
        margin: 15px;
    }

    .admin-sidebar {
        flex-basis: auto;
        padding: 22px 18px;
    }

    .admin-sidebar-subtitle {
        margin-bottom: 20px;
    }

    .admin-sidebar-links {
        display: flex;
        flex-direction: column;
    }

    .admin-sidebar-bottom {
        padding-top: 12px;
    }

    .admin-main {
        padding: 23px 18px;
    }
}

@media (max-width: 500px) {
    .admin-topbar h1 {
        font-size: 26px;
    }

    .admin-application {
        padding: 17px;
    }
}
</style>

<main class="section">

    <div class="admin-dashboard">

        <aside class="admin-sidebar">

            <div class="admin-brand">
                PARAMS<span>.</span>
            </div>

            <div class="admin-sidebar-subtitle">
                ADMIN WORKSPACE
            </div>

            <div class="admin-menu-label">
                MANAGEMENT
            </div>

            <nav class="admin-sidebar-links" aria-label="Admin dashboard navigation">

                <a class="active" href="#pending-applications">
                    <span aria-hidden="true">▤</span>
                    Pending Applications
                </a>

                <a href="manage-products.php">
                    <span aria-hidden="true">▣</span>
                    Product Approvals
                </a>

                <!-- NEW: ORDER MANAGEMENT LINK -->
                <a href="manage-orders.php">
                    <span aria-hidden="true">▤</span>
                    Manage Orders
                </a>

                <a href="../index.php">
                    <span aria-hidden="true">⌂</span>
                    Visit Website
                </a>

            </nav>

            <div class="admin-sidebar-bottom">
                <a href="../auth/logout.php">
                    ⇥ &nbsp; Logout
                </a>
            </div>

        </aside>

        <section class="admin-main">

            <header class="admin-topbar">

                <h1>Admin Dashboard</h1>

                <p>
                    Welcome,
                    <?php
                    echo htmlspecialchars(
                        $_SESSION['full_name'] ?? 'Administrator',
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    ?>.
                    Manage PARAMS artisan applications, products and customer orders here.
                </p>

            </header>

            <?php foreach ($errors as $error): ?>

                <p class="admin-alert">
                    <?php echo htmlspecialchars($error); ?>
                </p>

            <?php endforeach; ?>

            <?php if ($success !== ''): ?>

                <p class="admin-alert">
                    <?php echo htmlspecialchars($success); ?>
                </p>

            <?php endif; ?>

            <!-- Pending product count -->

            <div class="admin-alert">

                <strong>Products Awaiting Approval:</strong>

                <?php echo (int) $pendingProductCount; ?>

                &nbsp; | &nbsp;

                <a href="manage-products.php">
                    Review Products
                </a>

            </div>

            <!-- Customer order count -->

            <div class="admin-alert">

                <strong>Total Customer Orders:</strong>

                <?php echo (int) $orderCount; ?>

                &nbsp; | &nbsp;

                <a href="manage-orders.php">
                    Track and Manage Orders
                </a>

            </div>

            <!-- Pending artisan applications -->

            <h2 class="admin-content-title" id="pending-applications">
                Pending Artisan Applications
            </h2>

            <?php if (empty($pendingArtisans)): ?>

                <p class="admin-empty">
                    There are no pending artisan applications.
                </p>

            <?php else: ?>

                <div class="admin-application-list">

                    <?php foreach ($pendingArtisans as $artisan): ?>

                        <article class="admin-application">

                            <h3>
                                <?php
                                echo htmlspecialchars($artisan['business_name']);
                                ?>
                            </h3>

                            <p>
                                <strong>Applicant:</strong>
                                <?php
                                echo htmlspecialchars($artisan['full_name']);
                                ?>
                            </p>

                            <p>
                                <strong>Email:</strong>
                                <?php
                                echo htmlspecialchars($artisan['email']);
                                ?>
                            </p>

                            <p>
                                <strong>Mobile:</strong>
                                <?php
                                echo htmlspecialchars($artisan['mobile'] ?? 'Not provided');
                                ?>
                            </p>

                            <p>
                                <strong>Craft:</strong>
                                <?php
                                echo htmlspecialchars($artisan['craft_category'] ?? 'Not specified');
                                ?>
                            </p>

                            <p>
                                <strong>Location:</strong>
                                <?php
                                echo htmlspecialchars($artisan['location'] ?? 'Not specified');
                                ?>
                            </p>

                            <p>
                                <strong>Experience:</strong>
                                <?php
                                echo (int) $artisan['years_experience'];
                                ?> years
                            </p>

                            <p>
                                <strong>Biography:</strong>
                                <?php
                                echo nl2br(
                                    htmlspecialchars($artisan['biography'] ?? 'Not provided')
                                );
                                ?>
                            </p>

                            <p>
                                <strong>Email verification:</strong>

                                <?php
                                echo ((int) $artisan['email_verified'] === 1)
                                    ? 'Verified'
                                    : 'Not verified';
                                ?>
                            </p>

                            <?php if (!empty($artisan['profile_photo'])): ?>

                                <p>
                                    <strong>Profile Photo:</strong>
                                </p>

                                <img
                                    src="../<?php echo htmlspecialchars($artisan['profile_photo']); ?>"
                                    alt="Artisan profile photo"
                                    class="admin-photo"
                                >

                            <?php endif; ?>

                            <?php if ((int) $artisan['email_verified'] === 1): ?>

                                <form method="POST" action="">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="artisan_id"
                                        value="<?php echo (int) $artisan['artisan_id']; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="approve"
                                    >

                                    <button type="submit" class="btn btn-primary">
                                        Approve Artisan
                                    </button>

                                </form>

                            <?php else: ?>

                                <p>
                                    This applicant must verify their email before approval.
                                </p>

                            <?php endif; ?>

                            <form method="POST" action="">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>"
                                >

                                <input
                                    type="hidden"
                                    name="artisan_id"
                                    value="<?php echo (int) $artisan['artisan_id']; ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="reject"
                                >

                                <button type="submit" class="btn btn-outline">
                                    Reject Application
                                </button>

                            </form>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
