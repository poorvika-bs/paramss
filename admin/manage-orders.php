
<?php
// PARAMS - ADMIN ORDER MANAGEMENT AND DELIVERY TRACKING

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
echo "<p>Database connection: " . $pdo->query("SELECT DATABASE()")->fetchColumn() . "</p>";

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

$allowedStatuses = [
    'pending',
    'confirmed',
    'accepted_by_artisan',
    'processing',
    'shipped',
    'delivered',
    'cancelled'
];

$statusLabels = [
    'pending' => 'Pending',
    'confirmed' => 'Confirmed',
    'accepted_by_artisan' => 'Accepted by Artisan',
    'processing' => 'Processing',
    'shipped' => 'Shipped',
    'delivered' => 'Delivered',
    'cancelled' => 'Cancelled'
];

// CSRF protection
if (empty($_SESSION['admin_orders_csrf'])) {
    $_SESSION['admin_orders_csrf'] = bin2hex(random_bytes(32));
}

// Process order updates
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        if (
            empty($_POST['csrf_token']) ||
            !hash_equals(
                $_SESSION['admin_orders_csrf'],
                $_POST['csrf_token']
            )
        ) {
            throw new RuntimeException(
                'Invalid form submission. Please refresh the page.'
            );
        }

        $orderId = filter_var(
            $_POST['order_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        $newStatus = $_POST['order_status'] ?? '';
        $deliveryDate = trim($_POST['expected_delivery_date'] ?? '');

        if (!$orderId || $orderId < 1) {
            throw new RuntimeException('Invalid order ID.');
        }

        if (!in_array($newStatus, $allowedStatuses, true)) {
            throw new RuntimeException('Invalid order status.');
        }

        // Validate optional delivery date
        if ($deliveryDate !== '') {

            $dateObject = DateTime::createFromFormat(
                '!Y-m-d',
                $deliveryDate
            );

            if (
                !$dateObject ||
                $dateObject->format('Y-m-d') !== $deliveryDate
            ) {
                throw new RuntimeException(
                    'Please enter a valid expected delivery date.'
                );
            }

        } else {
            $deliveryDate = null;
        }

        // Confirm the order exists
        $checkOrder = $pdo->prepare(
            "SELECT id FROM orders WHERE id = :order_id"
        );

        $checkOrder->execute([
            ':order_id' => $orderId
        ]);

        if (!$checkOrder->fetch()) {
            throw new RuntimeException('Order not found.');
        }

        // Update status and delivery date
        $update = $pdo->prepare(
            "UPDATE orders
             SET order_status = :order_status,
                 expected_delivery_date = :delivery_date
             WHERE id = :order_id"
        );

        $update->execute([
            ':order_status' => $newStatus,
            ':delivery_date' => $deliveryDate,
            ':order_id' => $orderId
        ]);

        $_SESSION['admin_orders_flash'] =
            'Order #' . $orderId . ' updated successfully.';

    } catch (RuntimeException $e) {

        $_SESSION['admin_orders_flash_error'] = $e->getMessage();

    } catch (PDOException $e) {

        error_log(
            'PARAMS order update error: ' . $e->getMessage()
        );

        $_SESSION['admin_orders_flash_error'] =
            'Could not update the order. Please try again.';
    }

    header('Location: manage-orders.php');
    exit;
}

// Read success and error messages
if (!empty($_SESSION['admin_orders_flash'])) {
    $success = $_SESSION['admin_orders_flash'];
    unset($_SESSION['admin_orders_flash']);
}

if (!empty($_SESSION['admin_orders_flash_error'])) {
    $errors[] = $_SESSION['admin_orders_flash_error'];
    unset($_SESSION['admin_orders_flash_error']);
}

// Load all orders
try {

    $query = $pdo->query(
        "SELECT
            o.id,
            o.customer_id,
            o.total_amount,
            o.shipping_address,
            o.expected_delivery_date,
            o.payment_method,
            o.payment_status,
            o.transaction_reference,
            o.order_status,
            o.created_at,
            o.updated_at,
            u.full_name,
            u.email,
            u.mobile
         FROM orders o
         INNER JOIN users u ON u.id = o.customer_id
         ORDER BY o.created_at DESC"
    );

    $orders = $query->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log(
        'PARAMS admin order listing error: ' . $e->getMessage()
    );

    $orders = [];
    $errors[] = 'Could not load orders. Please try again.';
}

// Load order items
$orderItems = [];

if (!empty($orders)) {

    try {

        $itemQuery = $pdo->query(
            "SELECT
                oi.order_id,
                oi.product_id,
                oi.artisan_id,
                oi.quantity,
                oi.unit_price,
                p.product_name,
                ap.business_name
             FROM order_items oi
             LEFT JOIN products p ON p.id = oi.product_id
             LEFT JOIN artisan_profiles ap ON ap.id = oi.artisan_id
             ORDER BY oi.order_id DESC"
        );

        $allItems = $itemQuery->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allItems as $item) {

            $orderItems[$item['order_id']][] = $item;
        }

    } catch (PDOException $e) {

        error_log(
            'PARAMS admin order items error: ' . $e->getMessage()
        );

        $errors[] = 'Could not load order products.';
    }
}

// Count orders by status
$statusCounts = array_fill_keys($allowedStatuses, 0);

foreach ($orders as $order) {

    if (isset($statusCounts[$order['order_status']])) {
        $statusCounts[$order['order_status']]++;
    }
}

function orderEscape($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

require_once __DIR__ . '/../includes/header.php';

?>

<style>
.orders-page {
    max-width: 1450px;
    margin: 35px auto;
    padding: 0 20px;
    font-family: 'Poppins', sans-serif;
}

.orders-heading {
    margin-bottom: 25px;
}

.orders-heading h1 {
    color: var(--deep-purple);
    font-family: 'Playfair Display', serif;
    font-size: 34px;
}

.orders-heading p {
    margin-top: 8px;
    color: var(--text-muted);
}

.orders-message {
    margin-bottom: 18px;
    padding: 14px 18px;
    border-radius: 9px;
    background: var(--light-pink);
    color: var(--deep-purple);
}

.orders-error {
    background: #fff0f0;
    color: #a32323;
}

.orders-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 14px;
    margin-bottom: 28px;
}

.orders-stat {
    padding: 18px;
    border: 1px solid #eaddec;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 4px 14px rgba(50, 19, 79, .05);
}

.orders-stat strong {
    display: block;
    color: var(--deep-purple);
    font-size: 25px;
}

.orders-stat span {
    color: var(--text-muted);
    font-size: 12px;
}

.orders-list {
    display: grid;
    gap: 22px;
}

.order-card {
    overflow: hidden;
    border: 1px solid #eaddec;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 5px 18px rgba(50, 19, 79, .06);
}

.order-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    padding: 20px 23px;
    background: #faf5fb;
    border-bottom: 1px solid #eaddec;
}

.order-card-header h2 {
    color: var(--deep-purple);
    font-size: 20px;
}

.order-date {
    color: var(--text-muted);
    font-size: 12px;
}

.order-card-body {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 25px;
    padding: 23px;
}

.order-section h3 {
    margin-bottom: 12px;
    color: var(--royal-purple);
    font-family: 'Playfair Display', serif;
    font-size: 19px;
}

.order-section p {
    margin: 8px 0;
    color: var(--text-dark);
    font-size: 13px;
    line-height: 1.7;
}

.order-section strong {
    color: var(--deep-purple);
}

.order-products {
    margin-top: 12px;
    padding: 14px;
    border-radius: 9px;
    background: #faf7fb;
}

.order-product {
    padding: 10px 0;
    border-bottom: 1px solid #eaddec;
    font-size: 13px;
}

.order-product:last-child {
    border-bottom: 0;
}

.order-update {
    padding: 22px 23px;
    border-top: 1px solid #eaddec;
    background: #fff;
}

.order-update h3 {
    margin-bottom: 15px;
    color: var(--deep-purple);
    font-family: 'Playfair Display', serif;
    font-size: 20px;
}

.order-update form {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    align-items: end;
    gap: 15px;
}

.order-field label {
    display: block;
    margin-bottom: 7px;
    color: var(--deep-purple);
    font-size: 13px;
    font-weight: 600;
}

.order-field select,
.order-field input {
    width: 100%;
    min-height: 44px;
    padding: 10px;
    border: 1px solid #d9c9dc;
    border-radius: 7px;
    background: #fff;
    color: #333;
    font-family: inherit;
    font-size: 13px;
}

.order-update button {
    min-height: 44px;
    padding: 10px 20px;
    border: 0;
    border-radius: 7px;
    background: var(--royal-pink);
    color: #fff;
    font-weight: 600;
    cursor: pointer;
}

.order-update button:hover {
    background: var(--deep-purple);
}

.order-status {
    display: inline-block;
    padding: 6px 11px;
    border-radius: 20px;
    background: #f1e8f5;
    color: var(--deep-purple);
    font-size: 11px;
    font-weight: 700;
}

.order-empty {
    padding: 35px;
    border-radius: 12px;
    background: #fff;
    color: var(--text-muted);
    text-align: center;
}

@media (max-width: 750px) {
    .order-card-body {
        grid-template-columns: 1fr;
    }

    .order-update form {
        grid-template-columns: 1fr;
    }

    .orders-heading h1 {
        font-size: 27px;
    }
}
</style>

<main class="section">

    <div class="orders-page">

        <header class="orders-heading">

            <h1>Order Management</h1>

            <p>
                View customer orders, update order progress
                and manage expected delivery dates.
            </p>

            <p>
                <a href="dashboard.php">
                    ← Back to Admin Dashboard
                </a>
            </p>

        </header>

        <?php foreach ($errors as $error): ?>

            <div class="orders-message orders-error">
                <?php echo orderEscape($error); ?>
            </div>

        <?php endforeach; ?>

        <?php if ($success !== ''): ?>

            <div class="orders-message">
                <?php echo orderEscape($success); ?>
            </div>

        <?php endif; ?>

        <!-- Order statistics -->

        <div class="orders-stats">

            <div class="orders-stat">
                <strong><?php echo count($orders); ?></strong>
                <span>Total Orders</span>
            </div>

            <?php foreach ($statusLabels as $status => $label): ?>

                <div class="orders-stat">
                    <strong>
                        <?php echo (int) $statusCounts[$status]; ?>
                    </strong>
                    <span>
                        <?php echo orderEscape($label); ?>
                    </span>
                </div>

            <?php endforeach; ?>

        </div>

        <h2 class="orders-heading">
            Customer Orders
        </h2>

        <?php if (empty($orders)): ?>

            <div class="order-empty">
                No customer orders have been placed yet.
            </div>

        <?php else: ?>

            <div class="orders-list">

                <?php foreach ($orders as $order): ?>

                    <article class="order-card">

                        <div class="order-card-header">

                            <div>

                                <h2>
                                    Order #<?php echo (int) $order['id']; ?>
                                </h2>

                                <span class="order-date">
                                    Placed:
                                    <?php
                                    echo orderEscape(
                                        date(
                                            'd M Y, h:i A',
                                            strtotime($order['created_at'])
                                        )
                                    );
                                    ?>
                                </span>

                            </div>

                            <span class="order-status">
                                <?php
                                echo orderEscape(
                                    $statusLabels[$order['order_status']]
                                    ?? $order['order_status']
                                );
                                ?>
                            </span>

                        </div>

                        <div class="order-card-body">

                            <!-- Customer information -->

                            <section class="order-section">

                                <h3>Customer Details</h3>

                                <p>
                                    <strong>Name:</strong>
                                    <?php echo orderEscape($order['full_name']); ?>
                                </p>

                                <p>
                                    <strong>Email:</strong>
                                    <?php echo orderEscape($order['email']); ?>
                                </p>

                                <p>
                                    <strong>Mobile:</strong>
                                    <?php
                                    echo orderEscape(
                                        $order['mobile'] ?: 'Not provided'
                                    );
                                    ?>
                                </p>

                                <p>
                                    <strong>Delivery Address:</strong><br>
                                    <?php
                                    echo nl2br(
                                        orderEscape($order['shipping_address'])
                                    );
                                    ?>
                                </p>

                            </section>

                            <!-- Order and payment information -->

                            <section class="order-section">

                                <h3>Order Information</h3>

                                <p>
                                    <strong>Total Amount:</strong>
                                    ₹<?php
                                    echo number_format(
                                        (float) $order['total_amount'],
                                        2
                                    );
                                    ?>
                                </p>

                                <p>
                                    <strong>Payment Method:</strong>
                                    <?php
                                    echo $order['payment_method'] === 'cod'
                                        ? 'Cash on Delivery'
                                        : 'Simulated Online Payment';
                                    ?>
                                </p>

                                <p>
                                    <strong>Payment Status:</strong>
                                    <?php
                                    echo orderEscape($order['payment_status']);
                                    ?>
                                </p>

                                <?php if (!empty($order['transaction_reference'])): ?>

                                    <p>
                                        <strong>Transaction Reference:</strong>
                                        <?php
                                        echo orderEscape(
                                            $order['transaction_reference']
                                        );
                                        ?>
                                    </p>

                                <?php endif; ?>

                                <p>
                                    <strong>Expected Delivery:</strong>

                                    <?php
                                    echo !empty($order['expected_delivery_date'])
                                        ? orderEscape(
                                            date(
                                                'd M Y',
                                                strtotime(
                                                    $order['expected_delivery_date']
                                                )
                                            )
                                        )
                                        : 'Not scheduled yet';
                                    ?>
                                </p>

                            </section>

                            <!-- Ordered products -->

                            <section class="order-section">

                                <h3>Ordered Products</h3>

                                <div class="order-products">

                                    <?php
                                    $items = $orderItems[$order['id']] ?? [];
                                    ?>

                                    <?php if (empty($items)): ?>

                                        <p>No product details found.</p>

                                    <?php else: ?>

                                        <?php foreach ($items as $item): ?>

                                            <div class="order-product">

                                                <strong>
                                                    <?php
                                                    echo orderEscape(
                                                        $item['product_name']
                                                        ?? 'Product unavailable'
                                                    );
                                                    ?>
                                                </strong>

                                                <p>
                                                    Quantity:
                                                    <?php echo (int) $item['quantity']; ?>
                                                    <br>

                                                    Unit Price:
                                                    ₹<?php
                                                    echo number_format(
                                                        (float) $item['unit_price'],
                                                        2
                                                    );
                                                    ?>
                                                    <br>

                                                    Artisan:
                                                    <?php
                                                    echo orderEscape(
                                                        $item['business_name']
                                                        ?? 'Not available'
                                                    );
                                                    ?>
                                                </p>

                                            </div>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </div>

                            </section>

                        </div>

                        <!-- Admin order update form -->

                        <div class="order-update">

                            <h3>Update Order Tracking</h3>

                            <form method="POST" action="manage-orders.php">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?php
                                    echo orderEscape(
                                        $_SESSION['admin_orders_csrf']
                                    );
                                    ?>"
                                >

                                <input
                                    type="hidden"
                                    name="order_id"
                                    value="<?php echo (int) $order['id']; ?>"
                                >

                                <div class="order-field">

                                    <label>
                                        Order Status
                                    </label>

                                    <select name="order_status" required>

                                        <?php foreach ($statusLabels as $value => $label): ?>

                                            <option
                                                value="<?php echo orderEscape($value); ?>"
                                                <?php
                                                echo $order['order_status'] === $value
                                                    ? 'selected'
                                                    : '';
                                                ?>
                                            >
                                                <?php echo orderEscape($label); ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                </div>

                                <div class="order-field">

                                    <label>
                                        Expected Delivery Date
                                    </label>

                                    <input
                                        type="date"
                                        name="expected_delivery_date"
                                        value="<?php
                                        echo orderEscape(
                                            $order['expected_delivery_date']
                                        );
                                        ?>"
                                    >

                                </div>

                                <button type="submit">
                                    Save Changes
                                </button>

                            </form>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
