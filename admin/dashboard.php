
<?php
// ======================================================
// PARAMS - COMPLETE ADMIN MANAGEMENT DASHBOARD
// Artisan rejection reasons + product approval/rejection
// ======================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// ADMIN LOGIN SECURITY
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: ../auth/admin-login.php');
    exit;
}

$errors = [];
$success = '';

$allowedSections = [
    'overview', 'artisans', 'products', 'customers',
    'orders', 'categories', 'payments', 'statistics', 'reports'
];

$section = $_GET['section'] ?? 'overview';

if (!in_array($section, $allowedSections, true)) {
    $section = 'overview';
}

// CSRF TOKEN
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// ======================================================
// HELPER FUNCTIONS
// ======================================================

function paramsQuery($pdo, $sql, $params = []) {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    } catch (PDOException $e) {
        error_log('PARAMS dashboard query: ' . $e->getMessage());
        return false;
    }
}

function paramsCount($pdo, $sql) {
    try {
        return (int)$pdo->query($sql)->fetchColumn();
    } catch (PDOException $e) {
        error_log('PARAMS dashboard count: ' . $e->getMessage());
        return 0;
    }
}

function h($value) {
    return htmlspecialchars(
        (string)($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function paramsTableExists($pdo, $table) {
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return (bool)$stmt->fetchColumn();
    } catch (PDOException $e) {
        return false;
    }
}

// ======================================================
// DASHBOARD COUNTS
// ======================================================

$totalCustomers = paramsCount(
    $pdo,
    "SELECT COUNT(*) FROM users WHERE role = 'customer'"
);

$totalArtisans = paramsCount(
    $pdo,
    "SELECT COUNT(*) FROM users WHERE role = 'artisan'"
);

$totalProducts = paramsCount($pdo, "SELECT COUNT(*) FROM products");

$totalOrders = paramsCount($pdo, "SELECT COUNT(*) FROM orders");

$totalCategories = paramsCount($pdo, "SELECT COUNT(*) FROM categories");

$pendingArtisans = paramsCount(
    $pdo,
    "SELECT COUNT(*) FROM artisan_profiles
     WHERE approval_status = 'pending'"
);

$pendingProducts = paramsCount(
    $pdo,
    "SELECT COUNT(*) FROM products
     WHERE product_status = 'inactive'"
);

// ======================================================
// PROCESS ADMIN ACTIONS
// ======================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid request. Please refresh the page.';

    } else {

        $action = $_POST['action'] ?? '';

        // ==================================================
        // APPROVE OR REJECT ARTISAN
        // ==================================================

        if (in_array($action, ['approve', 'reject'], true)) {

            $artisanId = filter_var(
                $_POST['artisan_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$artisanId || $artisanId < 1) {
                $errors[] = 'Invalid artisan ID.';

            } elseif ($action === 'approve') {

                $stmt = paramsQuery(
                    $pdo,
                    "UPDATE artisan_profiles ap
                     INNER JOIN users u ON u.id = ap.user_id
                     SET ap.approval_status = 'approved',
                         ap.approved_at = NOW(),
                         u.status = 'active'
                     WHERE ap.id = :id
                       AND ap.approval_status = 'pending'
                       AND u.status = 'pending'
                       AND EXISTS (
                           SELECT 1
                           FROM otp_verifications ov
                           WHERE ov.user_id = u.id
                             AND ov.purpose = 'artisan_email_verification'
                             AND ov.is_verified = 1
                       )",
                    [':id' => $artisanId]
                );

                if ($stmt && $stmt->rowCount() > 0) {
                    $success = 'Artisan approved successfully.';
                } else {
                    $errors[] = 'Artisan could not be approved. Check verification and application status.';
                }

            } else {

                // REJECTION REQUIRES A REASON
                $rejectionReason = trim($_POST['rejection_reason'] ?? '');

                if ($rejectionReason === '') {
                    $errors[] = 'Please enter a reason for rejecting this artisan.';

                } elseif (strlen($rejectionReason) > 2000) {
                    $errors[] = 'The rejection reason must not exceed 2000 characters.';

                } else {

                    try {
                        $pdo->beginTransaction();

                        $findArtisan = $pdo->prepare(
                            "SELECT user_id
                             FROM artisan_profiles
                             WHERE id = :id
                               AND approval_status = 'pending'
                             LIMIT 1"
                        );

                        $findArtisan->execute([':id' => $artisanId]);
                        $artisanUserId = $findArtisan->fetchColumn();

                        if (!$artisanUserId) {
                            throw new RuntimeException(
                                'Pending artisan application not found.'
                            );
                        }

                        $rejectArtisan = $pdo->prepare(
                            "UPDATE artisan_profiles ap
                             INNER JOIN users u ON u.id = ap.user_id
                             SET ap.approval_status = 'rejected',
                                 u.status = 'suspended'
                             WHERE ap.id = :id
                               AND ap.approval_status = 'pending'
                               AND u.status = 'pending'"
                        );

                        $rejectArtisan->execute([':id' => $artisanId]);

                        if ($rejectArtisan->rowCount() !== 1) {
                            throw new RuntimeException(
                                'Artisan application could not be rejected.'
                            );
                        }

                        // SAVE REJECTION NOTIFICATION
                        $notification = $pdo->prepare(
                            "INSERT INTO artisan_notifications
                             (artisan_user_id, notification_type, title, message)
                             VALUES
                             (:user_id, 'profile_rejected', :title, :message)"
                        );

                        $notification->execute([
                            ':user_id' => $artisanUserId,
                            ':title' => 'Artisan Application Rejected',
                            ':message' => $rejectionReason
                        ]);

                        $pdo->commit();

                        $success = 'Artisan rejected. The rejection reason has been saved as a notification.';

                    } catch (Throwable $e) {

                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

                        error_log(
                            'PARAMS artisan rejection error: ' . $e->getMessage()
                        );

                        $errors[] = 'Unable to reject this artisan. Please try again.';
                    }
                }
            }
        }

        // ==================================================
        // APPROVE OR REJECT PRODUCT
        // ==================================================

        elseif (in_array(
            $action,
            ['approve_product', 'reject_product'],
            true
        )) {

            $productId = filter_var(
                $_POST['product_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            $productReason = trim($_POST['rejection_reason'] ?? '');

            if (!$productId || $productId < 1) {
                $errors[] = 'Invalid product selected.';

            } elseif (
                $action === 'reject_product' &&
                $productReason === ''
            ) {
                $errors[] = 'Please enter a reason for rejecting this product.';

            } elseif (
                $action === 'reject_product' &&
                strlen($productReason) > 2000
            ) {
                $errors[] = 'The product rejection reason must not exceed 2000 characters.';

            } else {

                try {
                    $pdo->beginTransaction();

                    // Find product and its artisan account
                    $findProduct = $pdo->prepare(
                        "SELECT
                            p.id,
                            p.product_name,
                            p.artisan_id,
                            ap.user_id
                         FROM products p
                         INNER JOIN artisan_profiles ap
                            ON ap.id = p.artisan_id
                         WHERE p.id = :product_id
                           AND p.product_status = 'inactive'
                         LIMIT 1"
                    );

                    $findProduct->execute([
                        ':product_id' => $productId
                    ]);

                    $product = $findProduct->fetch(PDO::FETCH_ASSOC);

                    if (!$product) {
                        throw new RuntimeException(
                            'Inactive product not found.'
                        );
                    }

                    if ($action === 'approve_product') {

                        $updateProduct = $pdo->prepare(
                            "UPDATE products
                             SET product_status = 'active'
                             WHERE id = :id
                               AND product_status = 'inactive'"
                        );

                        $updateProduct->execute([
                            ':id' => $productId
                        ]);

                        if ($updateProduct->rowCount() !== 1) {
                            throw new RuntimeException(
                                'Product could not be approved.'
                            );
                        }

                        $pdo->commit();

                        $success = 'Product approved successfully.';

                    } else {

                        $updateProduct = $pdo->prepare(
                            "UPDATE products
                             SET product_status = 'rejected'
                             WHERE id = :id
                               AND product_status = 'inactive'"
                        );

                        $updateProduct->execute([
                            ':id' => $productId
                        ]);

                        if ($updateProduct->rowCount() !== 1) {
                            throw new RuntimeException(
                                'Product could not be rejected.'
                            );
                        }

                        // NOTIFY THE CORRECT ARTISAN
                        $notification = $pdo->prepare(
                            "INSERT INTO artisan_notifications
                             (
                                artisan_user_id,
                                notification_type,
                                title,
                                message,
                                related_product_id
                             )
                             VALUES
                             (
                                :user_id,
                                'product_rejected',
                                :title,
                                :message,
                                :product_id
                             )"
                        );

                        $notification->execute([
                            ':user_id' => $product['user_id'],
                            ':title' => 'Product Rejected: ' .
                                $product['product_name'],
                            ':message' => $productReason,
                            ':product_id' => $productId
                        ]);

                        $pdo->commit();

                        $success = 'Product rejected. The artisan has been notified with the reason.';
                    }

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log(
                        'PARAMS product review error: ' . $e->getMessage()
                    );

                    $errors[] = 'Unable to process this product. Please try again.';
                }
            }
        }

        // ==================================================
        // ADD PRODUCT CATEGORY
        // ==================================================

        elseif ($action === 'add_category') {

            $categoryName = trim($_POST['category_name'] ?? '');

            if ($categoryName === '' || strlen($categoryName) > 100) {
                $errors[] = 'Enter a valid category name (maximum 100 characters).';

            } else {

                $stmt = paramsQuery(
                    $pdo,
                    "INSERT INTO categories (category_name)
                     VALUES (:name)",
                    [':name' => $categoryName]
                );

                if ($stmt) {
                    $success = 'New category added successfully.';
                } else {
                    $errors[] = 'Could not add category. It may already exist.';
                }
            }
        }

        // ==================================================
        // DELETE PRODUCT CATEGORY
        // ==================================================

        elseif ($action === 'delete_category') {

            $categoryId = filter_var(
                $_POST['category_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$categoryId || $categoryId < 1) {
                $errors[] = 'Invalid category selected.';

            } else {

                try {
                    $checkProducts = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM products
                         WHERE category_id = :category_id"
                    );

                    $checkProducts->execute([
                        ':category_id' => $categoryId
                    ]);

                    $productsUsingCategory = (int)$checkProducts->fetchColumn();

                    if ($productsUsingCategory > 0) {

                        $errors[] = 'This category cannot be deleted because ' .
                            $productsUsingCategory .
                            ' product(s) are using it. Remove or reassign those products first.';

                    } else {

                        $deleteCategory = $pdo->prepare(
                            "DELETE FROM categories
                             WHERE id = :category_id"
                        );

                        $deleteCategory->execute([
                            ':category_id' => $categoryId
                        ]);

                        if ($deleteCategory->rowCount() > 0) {
                            $success = 'Category deleted successfully.';
                        } else {
                            $errors[] = 'Category not found or already deleted.';
                        }
                    }

                } catch (PDOException $e) {

                    error_log(
                        'PARAMS category deletion error: ' . $e->getMessage()
                    );

                    $errors[] = 'Unable to delete this category. It may be linked to other database records.';
                }
            }
        }

        // ==================================================
        // DELETE ARTISAN
        // ==================================================

        elseif ($action === 'delete_artisan') {

            $artisanId = filter_var(
                $_POST['artisan_id'] ?? '',
                FILTER_VALIDATE_INT
            );

            if (!$artisanId || $artisanId < 1) {
                $errors[] = 'Invalid artisan selected.';

            } else {

                try {
                    $pdo->beginTransaction();

                    $findArtisan = $pdo->prepare(
                        "SELECT user_id
                         FROM artisan_profiles
                         WHERE id = :artisan_id
                         LIMIT 1"
                    );

                    $findArtisan->execute([
                        ':artisan_id' => $artisanId
                    ]);

                    $artisanUserId = $findArtisan->fetchColumn();

                    if (!$artisanUserId) {
                        throw new RuntimeException('Artisan profile not found.');
                    }

                    $checkProducts = $pdo->prepare(
                        "SELECT COUNT(*)
                         FROM products
                         WHERE artisan_id = :artisan_id"
                    );

                    $checkProducts->execute([
                        ':artisan_id' => $artisanId
                    ]);

                    $productCount = (int)$checkProducts->fetchColumn();

                    if ($productCount > 0) {

                        $pdo->rollBack();

                        $errors[] = 'This artisan cannot be deleted because ' .
                            $productCount .
                            ' product(s) are linked to this account. Remove or reassign those products first.';

                    } else {

                        // Delete notifications and OTP records first
                        $deleteNotifications = $pdo->prepare(
                            "DELETE FROM artisan_notifications
                             WHERE artisan_user_id = :user_id"
                        );

                        $deleteNotifications->execute([
                            ':user_id' => $artisanUserId
                        ]);

                        $deleteOtp = $pdo->prepare(
                            "DELETE FROM otp_verifications
                             WHERE user_id = :user_id"
                        );

                        $deleteOtp->execute([
                            ':user_id' => $artisanUserId
                        ]);

                        $deleteProfile = $pdo->prepare(
                            "DELETE FROM artisan_profiles
                             WHERE id = :artisan_id"
                        );

                        $deleteProfile->execute([
                            ':artisan_id' => $artisanId
                        ]);

                        $deleteUser = $pdo->prepare(
                            "DELETE FROM users
                             WHERE id = :user_id
                               AND role = 'artisan'"
                        );

                        $deleteUser->execute([
                            ':user_id' => $artisanUserId
                        ]);

                        if (
                            $deleteProfile->rowCount() > 0 &&
                            $deleteUser->rowCount() > 0
                        ) {
                            $pdo->commit();
                            $success = 'Artisan account and profile deleted successfully.';
                        } else {
                            throw new RuntimeException(
                                'Artisan profile or user account could not be deleted.'
                            );
                        }
                    }

                } catch (Throwable $e) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log(
                        'PARAMS artisan deletion error: ' . $e->getMessage()
                    );

                    $errors[] = 'Unable to delete this artisan. The account may be linked to other marketplace records.';
                }
            }
        }

        // SUCCESS REDIRECT
        if ($success !== '') {

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            header(
                'Location: dashboard.php?section=' .
                urlencode($section) . '&updated=1'
            );

            exit;
        }
    }
}

if (isset($_GET['updated'])) {
    $success = 'Your changes were saved successfully.';
}

// ======================================================
// FETCH DATA FOR MANAGEMENT SECTIONS
// ======================================================

// PENDING ARTISANS
$artisanStmt = paramsQuery(
    $pdo,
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
     ORDER BY ap.created_at DESC"
);

$artisanRows = $artisanStmt
    ? $artisanStmt->fetchAll(PDO::FETCH_ASSOC)
    : [];

// ALL ARTISANS
$allArtisanStmt = paramsQuery(
    $pdo,
    "SELECT
        ap.id AS artisan_id,
        ap.user_id,
        ap.business_name,
        ap.craft_category,
        ap.location,
        ap.years_experience,
        ap.biography,
        ap.profile_photo,
        ap.created_at,
        ap.approval_status,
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
     WHERE u.role = 'artisan'
     ORDER BY ap.created_at DESC"
);

$allArtisanRows = $allArtisanStmt
    ? $allArtisanStmt->fetchAll(PDO::FETCH_ASSOC)
    : [];

// CUSTOMERS
$customerStmt = paramsQuery(
    $pdo,
    "SELECT id, full_name, email, mobile, status, created_at
     FROM users
     WHERE role = 'customer'
     ORDER BY id DESC"
);

$customerRows = $customerStmt
    ? $customerStmt->fetchAll(PDO::FETCH_ASSOC)
    : [];

// PRODUCTS WITH ARTISAN INFORMATION
$productStmt = paramsQuery(
    $pdo,
    "SELECT
        p.id,
        p.artisan_id,
        p.category_id,
        p.product_name,
        p.description,
        p.price,
        p.stock_quantity,
        p.product_status,
        p.product_image,
        p.created_at,
        ap.user_id AS artisan_user_id,
        ap.business_name,
        u.full_name AS artisan_name,
        u.email AS artisan_email
     FROM products p
     INNER JOIN artisan_profiles ap ON ap.id = p.artisan_id
     INNER JOIN users u ON u.id = ap.user_id
     ORDER BY p.id DESC"
);

$productRows = $productStmt
    ? $productStmt->fetchAll(PDO::FETCH_ASSOC)
    : [];

// ORDERS
$orderStmt = paramsQuery(
    $pdo,
    "SELECT * FROM orders ORDER BY id DESC"
);

$orderRows = $orderStmt
    ? $orderStmt->fetchAll(PDO::FETCH_ASSOC)
    : [];

// CATEGORIES
$categoryStmt = paramsQuery(
    $pdo,
    "SELECT id, category_name
     FROM categories
     ORDER BY category_name ASC"
);

$categoryRows = $categoryStmt
    ? $categoryStmt->fetchAll(PDO::FETCH_ASSOC)
    : [];

// PAYMENTS
$paymentRows = [];
$paymentTable = null;

foreach (['payments', 'payment_transactions'] as $table) {

    if (paramsTableExists($pdo, $table)) {
        $paymentTable = $table;
        break;
    }
}

if ($paymentTable !== null) {

    $paymentStmt = paramsQuery(
        $pdo,
        "SELECT * FROM `$paymentTable` LIMIT 100"
    );

    if ($paymentStmt) {
        $paymentRows = $paymentStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

// ======================================================
// SAFE GENERIC TABLE DISPLAY
// ======================================================

function renderAdminTable($rows, $emptyMessage) {

    if (empty($rows)) {
        echo '<div class="empty-message">' .
            h($emptyMessage) .
            '</div>';
        return;
    }

    $hiddenFields = [
        'password',
        'password_hash',
        'otp',
        'otp_hash',
        'token',
        'secret',
        'csrf_token'
    ];

    $columns = array_keys($rows[0]);

    $columns = array_filter(
        $columns,
        function ($column) use ($hiddenFields) {
            return !in_array(strtolower($column), $hiddenFields, true);
        }
    );

    echo '<div class="table-wrapper">';
    echo '<table><thead><tr>';

    foreach ($columns as $column) {
        echo '<th>' .
            h(ucwords(str_replace('_', ' ', $column))) .
            '</th>';
    }

    echo '</tr></thead><tbody>';

    foreach ($rows as $row) {

        echo '<tr>';

        foreach ($columns as $column) {

            $value = $row[$column] ?? '';

            if ($value === null || $value === '') {
                $value = '—';
            }

            if (is_string($value) && strlen($value) > 150) {
                $value = substr($value, 0, 150) . '...';
            }

            echo '<td>' . h($value) . '</td>';
        }

        echo '</tr>';
    }

    echo '</tbody></table></div>';
}

require_once __DIR__ . '/../includes/header.php';
?>

<style>
.admin-dashboard {
    display:flex;
    max-width:1500px;
    min-height:750px;
    margin:30px auto;
    overflow:hidden;
    border-radius:16px;
    background:var(--elegant-white);
    box-shadow:0 10px 35px rgba(50,19,79,.10);
    font-family:'Poppins',sans-serif;
}

.admin-sidebar {
    flex:0 0 255px;
    padding:28px 16px;
    color:white;
    background:linear-gradient(160deg,var(--deep-purple),var(--royal-purple));
}

.admin-brand {
    padding:0 10px;
    font-family:'Cinzel',serif;
    font-size:28px;
    font-weight:bold;
    letter-spacing:3px;
}

.admin-brand span { color:var(--gold); }

.sidebar-subtitle {
    margin:8px 10px 30px;
    color:#e0d5e9;
    font-size:11px;
}

.sidebar-label {
    margin:15px 10px;
    color:var(--gold);
    font-size:11px;
    font-weight:bold;
    letter-spacing:2px;
}

.sidebar-links {
    display:flex;
    flex-direction:column;
    gap:7px;
}

.sidebar-links a {
    display:flex;
    align-items:center;
    gap:10px;
    padding:12px 10px;
    border:1px solid transparent;
    border-radius:8px;
    color:white;
    font-size:12px;
    transition:.2s;
}

.sidebar-links a:hover,
.sidebar-links a.active {
    border-color:var(--gold);
    background:var(--royal-pink);
}

.sidebar-bottom { margin-top:35px; }

.sidebar-bottom a {
    display:block;
    padding:12px;
    color:white;
    font-size:13px;
}

.admin-main {
    flex:1;
    min-width:0;
    padding:32px;
}

.admin-header h1 {
    color:var(--deep-purple);
    font-family:'Playfair Display',serif;
    font-size:32px;
}

.admin-header p {
    margin:8px 0 25px;
    color:var(--text-muted);
}

.section-heading {
    margin:28px 0 18px;
    color:var(--deep-purple);
    font-family:'Playfair Display',serif;
    font-size:24px;
}

.alert {
    margin:12px 0;
    padding:13px;
    border-radius:8px;
    background:var(--light-pink);
    color:var(--deep-purple);
}

.management-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:16px;
}

.management-card {
    display:flex;
    align-items:center;
    gap:13px;
    min-height:110px;
    padding:17px;
    border:1px solid #eaddec;
    border-radius:12px;
    background:white;
    box-shadow:0 4px 15px rgba(50,19,79,.05);
    transition:.2s;
}

.management-card:hover {
    transform:translateY(-3px);
    border-color:var(--royal-pink);
    box-shadow:0 8px 20px rgba(50,19,79,.10);
}

.card-icon {
    display:flex;
    flex:0 0 45px;
    align-items:center;
    justify-content:center;
    width:45px;
    height:45px;
    border-radius:10px;
    background:var(--light-pink);
    color:var(--royal-purple);
    font-size:22px;
}

.card-details { flex:1; min-width:0; }

.card-details h3 {
    color:var(--deep-purple);
    font-size:14px;
}

.card-details p {
    margin-top:5px;
    color:var(--text-muted);
    font-size:11px;
}

.card-details small {
    display:block;
    margin-top:7px;
    color:var(--royal-pink);
    font-weight:bold;
}

.card-arrow {
    color:var(--royal-purple);
    font-size:22px;
}

.stats-grid {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:12px;
}

.stat-card {
    padding:17px;
    border:1px solid #eaddec;
    border-radius:10px;
    background:white;
}

.stat-card h3 {
    color:var(--text-muted);
    font-size:12px;
}

.stat-card p {
    margin-top:8px;
    color:var(--royal-purple);
    font-size:25px;
    font-weight:bold;
}

.table-wrapper {
    width:100%;
    margin-top:15px;
    overflow-x:auto;
    border:1px solid #eaddec;
    border-radius:10px;
    background:white;
}

table {
    width:100%;
    border-collapse:collapse;
    font-size:12px;
}

th,td {
    padding:13px;
    border-bottom:1px solid #eee;
    text-align:left;
    white-space:nowrap;
}

th {
    background:var(--deep-purple);
    color:white;
}

td { color:var(--text-dark); }

.empty-message {
    padding:22px;
    border-radius:9px;
    background:var(--light-pink);
    color:var(--deep-purple);
}

.application-card {
    margin-bottom:16px;
    padding:20px;
    border:1px solid #eaddec;
    border-left:4px solid var(--royal-pink);
    border-radius:10px;
    background:white;
}

.application-card h3 {
    margin-bottom:12px;
    color:var(--royal-purple);
}

.application-card p {
    margin:7px 0;
    font-size:13px;
}

.application-card form {
    display:inline-block;
    margin:8px 8px 0 0;
}

.application-card button,
.review-button {
    padding:10px 15px;
    border:0;
    border-radius:6px;
    background:var(--royal-pink);
    color:white;
    font-weight:bold;
    cursor:pointer;
}

.application-card button:hover,
.review-button:hover {
    background:var(--deep-purple);
}

/* Clear, separate colours for artisan ACCEPT and REJECT actions */
.application-card .approve-artisan-btn {
    background:#218838;
    color:#fff;
}

.application-card .approve-artisan-btn:hover {
    background:#176b2c;
}

.application-card .approve-artisan-btn:disabled {
    background:#9aa39c;
    cursor:not-allowed;
    opacity:.75;
}

.application-card .reject-artisan-btn {
    background:#c62828;
    color:#fff;
}

.application-card .reject-artisan-btn:hover {
    background:#991b1b;
}

.reference-card {
    margin-top:20px;
    padding:18px;
    border:1px solid #eaddec;
    border-radius:10px;
    background:#fff;
}

.reference-card h3 {
    margin-bottom:10px;
    color:var(--deep-purple);
}

.reference-card li {
    margin:8px 0;
    color:var(--text-dark);
    font-size:13px;
}

.category-form {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin:15px 0;
}

.category-form input {
    flex:1;
    min-width:180px;
    padding:12px;
    border:1px solid #ddd;
    border-radius:7px;
}

.back-link {
    display:inline-block;
    margin:0 0 20px;
    color:var(--royal-purple);
    font-weight:bold;
}

.delete-category-btn,
.delete-artisan-btn {
    padding:9px 14px;
    border:0;
    border-radius:6px;
    background:#c62828;
    color:white;
    font-size:12px;
    font-weight:bold;
    cursor:pointer;
}

.delete-category-btn:hover,
.delete-artisan-btn:hover {
    background:#991b1b;
}

.artisan-management-card,
.product-management-card {
    margin-bottom:18px;
    padding:20px;
    border:1px solid #eaddec;
    border-radius:12px;
    background:#fff;
    box-shadow:0 4px 15px rgba(50,19,79,.05);
}

.artisan-management-top {
    display:flex;
    align-items:flex-start;
    gap:18px;
    margin-bottom:15px;
}

.artisan-management-photo {
    width:100px;
    height:100px;
    flex:0 0 100px;
    object-fit:cover;
    border:2px solid #eaddec;
    border-radius:10px;
}

.artisan-management-placeholder {
    display:flex;
    align-items:center;
    justify-content:center;
    width:100px;
    height:100px;
    flex:0 0 100px;
    border-radius:10px;
    background:var(--light-pink);
    color:var(--royal-purple);
    font-size:35px;
}

.artisan-management-card h3,
.product-management-card h3 {
    margin-bottom:8px;
    color:var(--deep-purple);
}

.artisan-management-card p,
.product-management-card p {
    margin:6px 0;
    font-size:13px;
    overflow-wrap:anywhere;
}

.artisan-status,
.product-status {
    display:inline-block;
    margin:4px 5px 4px 0;
    padding:5px 9px;
    border-radius:20px;
    background:var(--light-pink);
    color:var(--deep-purple);
    font-size:11px;
    font-weight:bold;
}

.delete-artisan-btn { margin-top:12px; }

.product-management-image {
    display:block;
    width:180px;
    height:160px;
    margin:12px 0;
    object-fit:cover;
    border:1px solid #eaddec;
    border-radius:10px;
}

.review-form {
    margin-top:14px;
    padding-top:12px;
    border-top:1px solid #eaddec;
}

.review-form textarea {
    display:block;
    width:100%;
    min-height:85px;
    margin:10px 0;
    padding:11px;
    border:1px solid #ddd;
    border-radius:8px;
    font-family:inherit;
    resize:vertical;
}

.approve-button {
    background:#287a43;
}

.reject-button {
    background:#c62828;
}

.product-actions {
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:12px;
}

@media(max-width:520px) {
    .artisan-management-top { flex-direction:column; }
}

@media(max-width:1000px) {
    .stats-grid { grid-template-columns:repeat(2,1fr); }
}

@media(max-width:800px) {
    .admin-dashboard {
        flex-direction:column;
        margin:12px;
    }

    .admin-sidebar { flex-basis:auto; }

    .admin-main { padding:22px 16px; }
}

@media(max-width:520px) {
    .management-grid,
    .stats-grid {
        grid-template-columns:1fr;
    }

    .admin-header h1 { font-size:25px; }
}
</style>

<main class="section">
<div class="admin-dashboard">

    <!-- SIDEBAR -->
    <aside class="admin-sidebar">

        <div class="admin-brand">PARAMS<span>.</span></div>
        <div class="sidebar-subtitle">ADMIN WORKSPACE</div>
        <div class="sidebar-label">MAIN MENU</div>

        <nav class="sidebar-links">

            <a href="dashboard.php"
               class="<?php echo $section === 'overview' ? 'active' : ''; ?>">
                ▦ Dashboard Overview
            </a>

            <a href="dashboard.php?section=artisans"
               class="<?php echo $section === 'artisans' ? 'active' : ''; ?>">
                ♙ Artisan Management
            </a>

            <a href="dashboard.php?section=products"
               class="<?php echo $section === 'products' ? 'active' : ''; ?>">
                ▣ Product Management
            </a>

            <a href="dashboard.php?section=customers"
               class="<?php echo $section === 'customers' ? 'active' : ''; ?>">
                ♧ Customer Management
            </a>

            <a href="dashboard.php?section=orders"
               class="<?php echo $section === 'orders' ? 'active' : ''; ?>">
                ▤ Order Management
            </a>

            <a href="dashboard.php?section=categories"
               class="<?php echo $section === 'categories' ? 'active' : ''; ?>">
                ▦ Category Management
            </a>

            <a href="dashboard.php?section=payments"
               class="<?php echo $section === 'payments' ? 'active' : ''; ?>">
                ₹ Payment Management
            </a>

            <a href="dashboard.php?section=statistics"
               class="<?php echo $section === 'statistics' ? 'active' : ''; ?>">
                ▥ Dashboard Statistics
            </a>

            <a href="dashboard.php?section=reports"
               class="<?php echo $section === 'reports' ? 'active' : ''; ?>">
                ▧ Reports
            </a>

        </nav>

        <div class="sidebar-bottom">
            <a href="../index.php">⌂ Visit Website</a>
            <a href="../auth/logout.php">⇥ Logout</a>
        </div>

    </aside>

    <!-- MAIN CONTENT -->
    <section class="admin-main">

        <header class="admin-header">
            <h1>PARAMS Admin Dashboard</h1>
            <p>
                Welcome,
                <?php echo h($_SESSION['full_name'] ?? 'Administrator'); ?>.
                Manage your marketplace from one place.
            </p>
        </header>

        <?php foreach ($errors as $error): ?>
            <div class="alert"><?php echo h($error); ?></div>
        <?php endforeach; ?>

        <?php if ($success): ?>
            <div class="alert"><?php echo h($success); ?></div>
        <?php endif; ?>

        <?php if ($section !== 'overview'): ?>
            <a href="dashboard.php" class="back-link">
                ← Back to Dashboard Overview
            </a>
        <?php endif; ?>

        <!-- ==========================================
             1. OVERVIEW
        =========================================== -->

        <?php if ($section === 'overview'): ?>

            <h2 class="section-heading">Marketplace Management</h2>

            <div class="management-grid">

                <a class="management-card" href="dashboard.php?section=artisans">
                    <div class="card-icon">♙</div>
                    <div class="card-details">
                        <h3>Artisan Management</h3>
                        <p>View and approve artisan applications.</p>
                        <small><?php echo $pendingArtisans; ?> Pending</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=products">
                    <div class="card-icon">▣</div>
                    <div class="card-details">
                        <h3>Product Management</h3>
                        <p>Review, approve and reject products.</p>
                        <small><?php echo $pendingProducts; ?> Awaiting Review</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=customers">
                    <div class="card-icon">♧</div>
                    <div class="card-details">
                        <h3>Customer Management</h3>
                        <p>View registered customer accounts.</p>
                        <small><?php echo $totalCustomers; ?> Customers</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=orders">
                    <div class="card-icon">▤</div>
                    <div class="card-details">
                        <h3>Order Management</h3>
                        <p>View and monitor customer orders.</p>
                        <small><?php echo $totalOrders; ?> Orders</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=categories">
                    <div class="card-icon">▦</div>
                    <div class="card-details">
                        <h3>Category Management</h3>
                        <p>View and add product categories.</p>
                        <small><?php echo $totalCategories; ?> Categories</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=payments">
                    <div class="card-icon">₹</div>
                    <div class="card-details">
                        <h3>Payment Management</h3>
                        <p>View available payment records.</p>
                        <small>Payment Monitoring</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=statistics">
                    <div class="card-icon">▥</div>
                    <div class="card-details">
                        <h3>Dashboard Statistics</h3>
                        <p>View marketplace totals.</p>
                        <small>Live Database Counts</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

                <a class="management-card" href="dashboard.php?section=reports">
                    <div class="card-icon">▧</div>
                    <div class="card-details">
                        <h3>Reports</h3>
                        <p>View marketplace summary reports.</p>
                        <small>Business Overview</small>
                    </div>
                    <span class="card-arrow">›</span>
                </a>

            </div>

            <h2 class="section-heading">Quick Statistics</h2>

            <div class="stats-grid">

                <div class="stat-card">
                    <h3>Customers</h3>
                    <p><?php echo $totalCustomers; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Artisans</h3>
                    <p><?php echo $totalArtisans; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Products</h3>
                    <p><?php echo $totalProducts; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Orders</h3>
                    <p><?php echo $totalOrders; ?></p>
                </div>

            </div>

        <?php endif; ?>

        <!-- ==========================================
             2. ARTISAN MANAGEMENT
        =========================================== -->

        <?php if ($section === 'artisans'): ?>

            <h2 class="section-heading">Artisan Management</h2>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Artisans</h3>
                    <p><?php echo $totalArtisans; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Pending Applications</h3>
                    <p><?php echo $pendingArtisans; ?></p>
                </div>
            </div>

            <h3 class="section-heading">Pending Applications</h3>

            <?php if (empty($artisanRows)): ?>

                <div class="empty-message">
                    No pending artisan applications currently.
                </div>

            <?php else: ?>

                <?php foreach ($artisanRows as $artisan): ?>

                    <div class="application-card">

                        <h3><?php echo h($artisan['business_name']); ?></h3>

                        <p><strong>Name:</strong> <?php echo h($artisan['full_name']); ?></p>
                        <p><strong>Email:</strong> <?php echo h($artisan['email']); ?></p>
                        <p><strong>Mobile:</strong> <?php echo h($artisan['mobile']); ?></p>
                        <p><strong>Craft:</strong> <?php echo h($artisan['craft_category']); ?></p>
                        <p><strong>Location:</strong> <?php echo h($artisan['location']); ?></p>
                        <p><strong>Experience:</strong> <?php echo (int)$artisan['years_experience']; ?> years</p>
                        <p><strong>Biography:</strong> <?php echo h($artisan['biography']); ?></p>

                        <p>
                            <strong>Email Verified:</strong>
                            <?php echo (int)$artisan['email_verified'] === 1 ? 'Yes' : 'No'; ?>
                        </p>

                        <?php if (!empty($artisan['profile_photo'])): ?>
                            <p>
                                <img
                                    src="../<?php echo h($artisan['profile_photo']); ?>"
                                    alt="Artisan photo"
                                    width="110"
                                    style="border-radius:10px"
                                >
                            </p>
                        <?php endif; ?>

                        <!-- ACCEPT BUTTON: disabled until email verification is complete -->
                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">
                            <input type="hidden" name="artisan_id"
                                   value="<?php echo (int)$artisan['artisan_id']; ?>">
                            <input type="hidden" name="action" value="approve">

                            <button
                                class="approve-artisan-btn"
                                type="submit"
                                <?php echo (int)$artisan['email_verified'] === 1 ? '' : 'disabled'; ?>
                                title="<?php echo (int)$artisan['email_verified'] === 1
                                    ? 'Approve this artisan'
                                    : 'Email verification is required before approval'; ?>"
                            >
                                ACCEPT
                            </button>
                        </form>

                        <?php if ((int)$artisan['email_verified'] !== 1): ?>
                            <p>Email verification is required before approval.</p>
                        <?php endif; ?>

                        <!-- REJECTION FORM WITH MANDATORY REASON -->
                        <form method="POST" class="review-form">

                            <input type="hidden" name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">

                            <input type="hidden" name="artisan_id"
                                   value="<?php echo (int)$artisan['artisan_id']; ?>">

                            <input type="hidden" name="action" value="reject">

                            <label>
                                <strong>Reason for rejection:</strong>
                            </label>

                            <textarea
                                name="rejection_reason"
                                maxlength="2000"
                                placeholder="Explain why this artisan application is being rejected..."
                                 required
                            ></textarea>

                            <button class="review-button reject-button" type="submit">
                                Reject Artisan
                            </button>

                        </form>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

            <div class="reference-card">
                <h3>Artisan Approval Reference</h3>
                <ul>
                    <li>Applicant must have an artisan account.</li>
                    <li>Email verification must be completed before approval.</li>
                    <li>Admin approval changes the account status to active.</li>
                    <li>Rejected accounts are marked as suspended.</li>
                    <li>The rejection reason is saved in the artisan notification table.</li>
                </ul>
            </div>

            <h3 class="section-heading">All Registered Artisans</h3>

            <p>
                View complete artisan profiles, account information and approval status.
                Deletion is blocked when an artisan still has products linked to their profile.
            </p>

            <?php if (empty($allArtisanRows)): ?>

                <div class="empty-message">
                    No artisan accounts have been registered yet.
                </div>

            <?php else: ?>

                <?php foreach ($allArtisanRows as $allArtisan): ?>

                    <div class="artisan-management-card">

                        <div class="artisan-management-top">

                            <?php if (!empty($allArtisan['profile_photo'])): ?>

                                <img
                                    class="artisan-management-photo"
                                    src="../<?php echo h($allArtisan['profile_photo']); ?>"
                                    alt="Profile photo of <?php echo h($allArtisan['full_name']); ?>"
                                >

                            <?php else: ?>

                                <div class="artisan-management-placeholder">♙</div>

                            <?php endif; ?>

                            <div>
                                <h3>
                                    <?php echo h(
                                        $allArtisan['business_name'] ?: $allArtisan['full_name']
                                    ); ?>
                                </h3>

                                <p>
                                    <strong>Artisan ID:</strong>
                                    <?php echo (int)$allArtisan['artisan_id']; ?>
                                </p>

                                <p>
                                    <strong>User ID:</strong>
                                    <?php echo (int)$allArtisan['user_id']; ?>
                                </p>

                                <span class="artisan-status">
                                    Approval: <?php echo h(ucfirst($allArtisan['approval_status'])); ?>
                                </span>

                                <span class="artisan-status">
                                    Account: <?php echo h(ucfirst($allArtisan['status'])); ?>
                                </span>

                                <span class="artisan-status">
                                    Email:
                                    <?php echo (int)$allArtisan['email_verified'] === 1
                                        ? 'Verified' : 'Not verified'; ?>
                                </span>
                            </div>

                        </div>

                        <p><strong>Full Name:</strong> <?php echo h($allArtisan['full_name']); ?></p>
                        <p><strong>Email:</strong> <?php echo h($allArtisan['email']); ?></p>
                        <p><strong>Mobile:</strong> <?php echo h($allArtisan['mobile']); ?></p>
                        <p><strong>Business Name:</strong> <?php echo h($allArtisan['business_name']); ?></p>
                        <p><strong>Craft Category:</strong> <?php echo h($allArtisan['craft_category']); ?></p>
                        <p><strong>Location:</strong> <?php echo h($allArtisan['location']); ?></p>
                        <p><strong>Years of Experience:</strong> <?php echo (int)$allArtisan['years_experience']; ?> years</p>
                        <p><strong>Biography:</strong> <?php echo h($allArtisan['biography']); ?></p>
                        <p><strong>Registered On:</strong> <?php echo h($allArtisan['created_at']); ?></p>

                        <form
                            method="POST"
                            onsubmit="return confirm('Are you sure you want to permanently delete this artisan account and profile? This cannot be undone.');"
                        >

                            <input type="hidden" name="csrf_token"
                                   value="<?php echo h($_SESSION['csrf_token']); ?>">

                            <input type="hidden" name="action" value="delete_artisan">

                            <input type="hidden" name="artisan_id"
                                   value="<?php echo (int)$allArtisan['artisan_id']; ?>">

                            <button type="submit" class="delete-artisan-btn">
                                Delete Artisan
                            </button>

                        </form>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

        <?php endif; ?>

        <!-- ==========================================
             3. PRODUCT MANAGEMENT
        =========================================== -->

        <?php if ($section === 'products'): ?>

            <h2 class="section-heading">Product Management</h2>

            <div class="stats-grid">

                <div class="stat-card">
                    <h3>Total Products</h3>
                    <p><?php echo $totalProducts; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Awaiting Review</h3>
                    <p><?php echo $pendingProducts; ?></p>
                </div>

            </div>

            <h3 class="section-heading">Product Records</h3>

            <?php if (empty($productRows)): ?>

                <div class="empty-message">
                    No products have been submitted yet.
                </div>

            <?php else: ?>

                <?php foreach ($productRows as $product): ?>

                    <div class="product-management-card">

                        <h3><?php echo h($product['product_name']); ?></h3>

                        <p>
                            <strong>Product ID:</strong>
                            <?php echo (int)$product['id']; ?>
                        </p>

                        <p>
                            <strong>Artisan:</strong>
                            <?php echo h($product['artisan_name']); ?>
                        </p>

                        <p>
                            <strong>Business:</strong>
                            <?php echo h($product['business_name']); ?>
                        </p>

                        <p>
                            <strong>Artisan Email:</strong>
                            <?php echo h($product['artisan_email']); ?>
                        </p>

                        <p>
                            <strong>Price:</strong>
                            ₹<?php echo number_format((float)$product['price'], 2); ?>
                        </p>

                        <p>
                            <strong>Stock:</strong>
                            <?php echo (int)$product['stock_quantity']; ?>
                        </p>

                        <p>
                            <strong>Category ID:</strong>
                            <?php echo (int)$product['category_id']; ?>
                        </p>

                        <p>
                            <strong>Description:</strong>
                            <?php echo h($product['description']); ?>
                        </p>

                        <span class="product-status">
                            Status: <?php echo h(ucfirst($product['product_status'])); ?>
                        </span>

                        <?php if (!empty($product['product_image'])): ?>

                            <img
                                class="product-management-image"
                                src="../<?php echo h($product['product_image']); ?>"
                                alt="<?php echo h($product['product_name']); ?>"
                            >

                        <?php endif; ?>

                        <?php if ($product['product_status'] === 'inactive'): ?>

                            <div class="product-actions">

                                <!-- APPROVE PRODUCT -->
                                <form method="POST">

                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo h($_SESSION['csrf_token']); ?>">

                                    <input type="hidden" name="action"
                                           value="approve_product">

                                    <input type="hidden" name="product_id"
                                           value="<?php echo (int)$product['id']; ?>">

                                    <button
                                        type="submit"
                                        class="review-button approve-button"
                                    >
                                        Approve Product
                                    </button>

                                </form>

                            </div>

                            <!-- REJECT PRODUCT WITH REASON -->
                            <form method="POST" class="review-form">

                                <input type="hidden" name="csrf_token"
                                       value="<?php echo h($_SESSION['csrf_token']); ?>">

                                <input type="hidden" name="action"
                                       value="reject_product">

                                <input type="hidden" name="product_id"
                                       value="<?php echo (int)$product['id']; ?>">

                                <label>
                                    <strong>Reason for product rejection:</strong>
                                </label>

                                <textarea
                                    name="rejection_reason"
                                    maxlength="2000"
                                    placeholder="Explain why this product is being rejected..."
                                    required
                                ></textarea>

                                <button
                                    type="submit"
                                    class="review-button reject-button"
                                >
                                    Reject Product
                                </button>

                            </form>

                        <?php elseif ($product['product_status'] === 'active'): ?>

                            <p><strong>This product is approved and active.</strong></p>

                        <?php elseif ($product['product_status'] === 'rejected'): ?>

                            <p><strong>This product has been rejected.</strong></p>

                        <?php endif; ?>

                    </div>

                <?php endforeach; ?>

            <?php endif; ?>

            <div class="reference-card">
                <h3>Product Management Reference</h3>
                <ul>
                    <li>Product name and category are submitted by artisans.</li>
                    <li>Maximum permitted product price: ₹1,00,000.</li>
                    <li>Product image is stored in the product uploads folder.</li>
                    <li>New products are initially marked inactive.</li>
                    <li>Approved products become active.</li>
                    <li>Rejected products are marked rejected.</li>
                    <li>Rejection reasons are saved as notifications for the relevant artisan.</li>
                </ul>
            </div>

        <?php endif; ?>

        <!-- ==========================================
             4. CUSTOMER MANAGEMENT
        =========================================== -->

        <?php if ($section === 'customers'): ?>

            <h2 class="section-heading">Customer Management</h2>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Registered Customers</h3>
                    <p><?php echo $totalCustomers; ?></p>
                </div>
            </div>

            <h3 class="section-heading">Customer Accounts</h3>

            <?php renderAdminTable(
                $customerRows,
                'No customers registered yet.'
            ); ?>

            <div class="reference-card">
                <h3>Customer Management Reference</h3>
                <ul>
                    <li>Customer ID identifies each registered customer.</li>
                    <li>Full name and email identify the customer account.</li>
                    <li>Mobile number stores customer contact information.</li>
                    <li>Account status shows active or suspended status.</li>
                    <li>Admin can use this information to monitor customer accounts.</li>
                </ul>
                <p>
                    Customer records are displayed here. Account suspension and reactivation operations are not enabled yet.
                </p>
            </div>

        <?php endif; ?>

        <!-- ==========================================
             5. ORDER MANAGEMENT
        =========================================== -->

        <?php if ($section === 'orders'): ?>

            <h2 class="section-heading">Order Management</h2>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Orders</h3>
                    <p><?php echo $totalOrders; ?></p>
                </div>
            </div>

            <h3 class="section-heading">Customer Order Records</h3>

            <?php renderAdminTable(
                $orderRows,
                'No customer orders found.'
            ); ?>

            <div class="reference-card">
                <h3>Order Management Reference</h3>
                <ul>
                    <li>Order ID identifies each order.</li>
                    <li>Customer ID identifies the person who placed the order.</li>
                    <li>Order total represents the purchase amount.</li>
                    <li>Payment method can include Cash on Delivery.</li>
                    <li>Order status can track pending, processing, shipped and delivered orders.</li>
                </ul>
                <p>
                    This screen displays the existing order table. Order status editing will be added after confirming your exact database columns.
                </p>
            </div>

        <?php endif; ?>

        <!-- ==========================================
             6. CATEGORY MANAGEMENT
        =========================================== -->

        <?php if ($section === 'categories'): ?>

            <h2 class="section-heading">Category Management</h2>

            <div class="stats-grid">
                <div class="stat-card">
                    <h3>Total Categories</h3>
                    <p><?php echo $totalCategories; ?></p>
                </div>
            </div>

            <h3 class="section-heading">Add New Category</h3>

            <form method="POST" class="category-form">

                <input type="hidden" name="csrf_token"
                       value="<?php echo h($_SESSION['csrf_token']); ?>">

                <input type="hidden" name="action" value="add_category">

                <input
                    type="text"
                    name="category_name"
                    maxlength="100"
                    placeholder="Enter category name"
                    required
                >

                <button type="submit" class="btn">
                    Add Category
                </button>

            </form>

            <h3 class="section-heading">Available Categories</h3>

            <?php if (empty($categoryRows)): ?>

                <div class="empty-message">
                    No product categories found.
                </div>

            <?php else: ?>

                <div class="table-wrapper">
                    <table>

                        <thead>
                            <tr>
                                <th>Category ID</th>
                                <th>Category Name</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($categoryRows as $category): ?>

                                <tr>

                                    <td><?php echo (int)$category['id']; ?></td>

                                    <td><?php echo h($category['category_name']); ?></td>

                                    <td>

                                        <form
                                            method="POST"
                                            onsubmit="return confirm('Are you sure you want to delete this category? This action cannot be undone.');"
                                        >

                                            <input type="hidden" name="csrf_token"
                                                   value="<?php echo h($_SESSION['csrf_token']); ?>">

                                            <input type="hidden" name="action"
                                                   value="delete_category">

                                            <input type="hidden" name="category_id"
                                                   value="<?php echo (int)$category['id']; ?>">

                                            <button type="submit" class="delete-category-btn">
                                                Delete Category
                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>
                </div>

            <?php endif; ?>

            <div class="reference-card">
                <h3>Category Management Reference</h3>
                <ul>
                    <li>Category ID is the unique category number.</li>
                    <li>Category name identifies the craft or product group.</li>
                    <li>Examples: Handicrafts, Pottery, Woodwork, Textiles and Jewellery.</li>
                    <li>New categories added here become available in the category database.</li>
                    <li>Categories cannot be deleted while products are using them.</li>
                </ul>
            </div>

        <?php endif; ?>

        <!-- ==========================================
             7. PAYMENT MANAGEMENT
        =========================================== -->

        <?php if ($section === 'payments'): ?>

            <h2 class="section-heading">Payment Management</h2>

            <div class="reference-card">

                <h3>Payment Information</h3>

                <?php if ($paymentTable !== null): ?>

                    <p>
                        Payment records were found in:
                        <strong><?php echo h($paymentTable); ?></strong>
                    </p>

                <?php else: ?>

                    <p>
                        No separate payments or payment_transactions table was detected.
                    </p>

                    <p>
                        Your payment information may currently be stored in the orders table.
                    </p>

                <?php endif; ?>

            </div>

            <?php if ($paymentTable !== null): ?>

                <h3 class="section-heading">Payment Records</h3>

                <?php renderAdminTable(
                    $paymentRows,
                    'No payment records found.'
                ); ?>

            <?php else: ?>

                <h3 class="section-heading">Payment Management Reference</h3>

                <div class="reference-card">
                    <ul>
                        <li>Payment ID: unique transaction identifier.</li>
                        <li>Order ID: order associated with the payment.</li>
                        <li>Payment method: COD, UPI, card or other supported method.</li>
                        <li>Amount: amount paid by the customer.</li>
                        <li>Payment status: pending, paid, failed or refunded.</li>
                        <li>Transaction ID: reference number for online payments.</li>
                    </ul>
                    <p>
                        These are reference fields, not actual transaction records.
                    </p>
                </div>

            <?php endif; ?>

        <?php endif; ?>

        <!-- ==========================================
             8. DASHBOARD STATISTICS
        =========================================== -->

        <?php if ($section === 'statistics'): ?>

            <h2 class="section-heading">Dashboard Statistics</h2>

            <div class="stats-grid">

                <div class="stat-card">
                    <h3>Total Customers</h3>
                    <p><?php echo $totalCustomers; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Total Artisans</h3>
                    <p><?php echo $totalArtisans; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Total Products</h3>
                    <p><?php echo $totalProducts; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Total Orders</h3>
                    <p><?php echo $totalOrders; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Total Categories</h3>
                    <p><?php echo $totalCategories; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Pending Artisans</h3>
                    <p><?php echo $pendingArtisans; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Pending Products</h3>
                    <p><?php echo $pendingProducts; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Marketplace</h3>
                    <p>Active</p>
                </div>

            </div>

            <div class="reference-card">
                <h3>Statistics Reference</h3>
                <ul>
                    <li>Customer count: users with customer role.</li>
                    <li>Artisan count: users with artisan role.</li>
                    <li>Product count: all submitted products.</li>
                    <li>Order count: all registered orders.</li>
                    <li>Pending counts: records awaiting processing.</li>
                </ul>
                <p>Counts are retrieved from your database, not sample numbers.</p>
            </div>

        <?php endif; ?>

        <!-- ==========================================
             9. REPORTS
        =========================================== -->

        <?php if ($section === 'reports'): ?>

            <h2 class="section-heading">Marketplace Reports</h2>

            <div class="stats-grid">

                <div class="stat-card">
                    <h3>Customer Report</h3>
                    <p><?php echo $totalCustomers; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Artisan Report</h3>
                    <p><?php echo $totalArtisans; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Product Report</h3>
                    <p><?php echo $totalProducts; ?></p>
                </div>

                <div class="stat-card">
                    <h3>Order Report</h3>
                    <p><?php echo $totalOrders; ?></p>
                </div>

            </div>

            <h3 class="section-heading">Marketplace Summary</h3>

            <div class="reference-card">
                <h3>PARAMS Business Report</h3>

                <ul>
                    <li>Registered customers: <?php echo $totalCustomers; ?></li>
                    <li>Registered artisans: <?php echo $totalArtisans; ?></li>
                    <li>Total products: <?php echo $totalProducts; ?></li>
                    <li>Total orders: <?php echo $totalOrders; ?></li>
                    <li>Available categories: <?php echo $totalCategories; ?></li>
                    <li>Pending artisan applications: <?php echo $pendingArtisans; ?></li>
                    <li>Pending products: <?php echo $pendingProducts; ?></li>
                </ul>

                <p>
                    These are live database totals. Revenue and profit reports
                    require confirmation of your order and payment columns.
                </p>
            </div>

            <div class="reference-card">
                <h3>Suggested Future Reports</h3>
                <ul>
                    <li>Daily sales report.</li>
                    <li>Monthly revenue report.</li>
                    <li>Most popular products.</li>
                    <li>Top-performing artisans.</li>
                    <li>Customer purchase history.</li>
                    <li>Order cancellation report.</li>
                </ul>
            </div>

        <?php endif; ?>

    </section>

</div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>

