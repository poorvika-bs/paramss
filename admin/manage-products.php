
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Only administrators can access this page.
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {
    header('Location: ../auth/admin-login.php');
    exit;
}

$errors = [];
$success = '';

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Process product approval or rejection.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid request. Please refresh the page.';
    } else {

        $productId = filter_var(
            $_POST['product_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $action = $_POST['action'] ?? '';

        if (!$productId || !in_array($action, ['approve', 'reject'], true)) {
            $errors[] = 'Invalid product request.';
        } else {

            try {
                $newStatus = $action === 'approve'
                    ? 'active'
                    : 'rejected';

                // Change only products that are currently inactive.
                $update = $pdo->prepare("
                    UPDATE products
                    SET product_status = :status
                    WHERE id = :product_id
                      AND product_status = 'inactive'
                ");

                $update->execute([
                    ':status' => $newStatus,
                    ':product_id' => $productId
                ]);

                if ($update->rowCount() === 1) {
                    $_SESSION['product_admin_message'] =
                        $action === 'approve'
                        ? 'Product approved successfully!'
                        : 'Product rejected successfully!';
                } else {
                    $_SESSION['product_admin_message'] =
                        'No change was made. The product may already have been reviewed.';
                }

                header('Location: manage-products.php');
                exit;

            } catch (PDOException $e) {
                error_log('Admin product update error: ' . $e->getMessage());
                $errors[] = 'Unable to update the product. Please try again.';
            }
        }
    }
}

// Display one-time success message.
if (!empty($_SESSION['product_admin_message'])) {
    $success = $_SESSION['product_admin_message'];
    unset($_SESSION['product_admin_message']);
}

// Fetch products and artisan details.
try {
    $query = $pdo->query("
        SELECT
            p.id,
            p.product_name,
            p.description,
            p.price,
            p.stock_quantity,
            p.product_image,
            p.product_status,
            p.created_at,
            c.category_name,
            ap.business_name,
            u.full_name,
            u.email
        FROM products p
        LEFT JOIN categories c
            ON c.id = p.category_id
        LEFT JOIN artisan_profiles ap
            ON ap.id = p.artisan_id
        LEFT JOIN users u
            ON u.id = ap.user_id
        ORDER BY p.created_at DESC
    ");

    $products = $query->fetchAll();

} catch (PDOException $e) {
    error_log('Admin product listing error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load products. Please try again later.');
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="section">

    <div class="container">

        <h2>Manage Products</h2>

        <p>
            Review handmade products submitted by PARAMS artisans.
        </p>

        <?php if ($success): ?>
            <p style="color: green;">
                <?php echo htmlspecialchars(
                    $success,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>
            </p>
        <?php endif; ?>

        <?php foreach ($errors as $error): ?>
            <p style="color: red;">
                <?php echo htmlspecialchars(
                    $error,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>
            </p>
        <?php endforeach; ?>

        <?php if (empty($products)): ?>

            <p>No products have been submitted yet.</p>

        <?php else: ?>

            <div style="overflow-x: auto;">

                <table style="width: 100%; border-collapse: collapse;">

                    <thead>
                        <tr>
                            <th style="padding: 12px;">Image</th>
                            <th style="padding: 12px;">Product</th>
                            <th style="padding: 12px;">Artisan</th>
                            <th style="padding: 12px;">Category</th>
                            <th style="padding: 12px;">Price</th>
                            <th style="padding: 12px;">Stock</th>
                            <th style="padding: 12px;">Status</th>
                            <th style="padding: 12px;">Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($products as $product): ?>

                        <tr style="border-bottom: 1px solid #ddd;">

                            <td style="padding: 12px;">

                                <?php if (!empty($product['product_image'])): ?>

                                    <img
                                        src="../<?php echo htmlspecialchars(
                                            $product['product_image'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ); ?>"
                                        alt="Product image"
                                        style="width: 80px; height: 80px; object-fit: cover;"
                                    >

                                <?php else: ?>

                                    No image

                                <?php endif; ?>

                            </td>

                            <td style="padding: 12px;">

                                <strong>
                                    <?php echo htmlspecialchars(
                                        $product['product_name'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>
                                </strong>

                                <br>

                                <small>
                                    <?php echo htmlspecialchars(
                                        $product['description'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>
                                </small>

                            </td>

                            <td style="padding: 12px;">

                                <?php echo htmlspecialchars(
                                    $product['business_name'] ?? 'Unknown',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                                <br>

                                <small>
                                    <?php echo htmlspecialchars(
                                        $product['full_name'] ?? '',
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ); ?>
                                </small>

                            </td>

                            <td style="padding: 12px;">

                                <?php echo htmlspecialchars(
                                    $product['category_name'] ?? 'Uncategorized',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ); ?>

                            </td>

                            <td style="padding: 12px;">
                                ₹<?php echo number_format(
                                    (float)$product['price'],
                                    2
                                ); ?>
                            </td>

                            <td style="padding: 12px;">
                                <?php echo (int)$product['stock_quantity']; ?>
                            </td>

                            <td style="padding: 12px;">

                                <?php
                                $status = $product['product_status'];
                                echo htmlspecialchars(
                                    ucfirst($status),
                                    ENT_QUOTES,
                                    'UTF-8'
                                );
                                ?>

                            </td>

                            <td style="padding: 12px;">

                                <?php if ($product['product_status'] === 'inactive'): ?>

                                    <form method="POST" style="margin-bottom: 8px;">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars(
                                                $_SESSION['csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?php echo (int)$product['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="approve"
                                        >

                                        <button
                                            type="submit"
                                            class="btn"
                                            style="background: green;"
                                        >
                                            Approve
                                        </button>

                                    </form>

                                    <form method="POST"
                                          onsubmit="return confirm('Are you sure you want to reject this product?');">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?php echo htmlspecialchars(
                                                $_SESSION['csrf_token'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            ); ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="product_id"
                                            value="<?php echo (int)$product['id']; ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="reject"
                                        >

                                        <button
                                            type="submit"
                                            class="btn"
                                            style="background: #b00020;"
                                        >
                                            Reject
                                        </button>

                                    </form>

                                <?php else: ?>

                                    No action available

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

        <p style="margin-top: 25px;">
            <a href="dashboard.php">
                Back to Admin Dashboard
            </a>
        </p>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
