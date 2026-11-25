
<?php
// PARAMS - CUSTOMER CHECKOUT

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Only logged-in customers can checkout.
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header('Location: ../auth/customer-login.php');
    exit;
}

$customerId = (int) $_SESSION['user_id'];

if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$orderSuccess = null;

// Helper for safe HTML output.
function checkoutEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Check whether an order was just placed.
if (isset($_GET['placed'])) {
    $placedOrderId = (int) $_GET['placed'];

    if ($placedOrderId > 0) {
        $successQuery = $pdo->prepare("
            SELECT id, total_amount, payment_method,
                   payment_status, transaction_reference,
                   order_status, created_at
            FROM orders
            WHERE id = :order_id
              AND customer_id = :customer_id
            LIMIT 1
        ");

        $successQuery->execute([
            ':order_id' => $placedOrderId,
            ':customer_id' => $customerId
        ]);

        $orderSuccess = $successQuery->fetch(PDO::FETCH_ASSOC);
    }
}

// Process checkout submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['checkout_csrf'], $token)
    ) {
        $error = 'Invalid request. Please refresh the page and try again.';

    } else {

        $shippingAddress = trim($_POST['shipping_address'] ?? '');
        $paymentMethod = $_POST['payment_method'] ?? '';

        if (strlen($shippingAddress) < 10) {
            $error = 'Please enter your complete delivery address.';

        } elseif (
            !in_array($paymentMethod, ['cod', 'demo_online'], true)
        ) {
            $error = 'Please select a valid payment method.';

        } else {

            try {
                $pdo->beginTransaction();

                // Lock and retrieve this customer's cart.
                $cartQuery = $pdo->prepare("
                    SELECT
                        ci.id AS cart_id,
                        ci.product_id,
                        ci.quantity,
                        p.product_name,
                        p.price,
                        p.stock_quantity,
                        p.product_status,
                        p.artisan_id,
                        ap.approval_status,
                        u.status AS artisan_status
                    FROM cart_items ci
                    LEFT JOIN products p
                        ON ci.product_id = p.id
                    LEFT JOIN artisan_profiles ap
                        ON p.artisan_id = ap.id
                    LEFT JOIN users u
                        ON ap.user_id = u.id
                    WHERE ci.customer_id = :customer_id
                    FOR UPDATE
                ");

                $cartQuery->execute([
                    ':customer_id' => $customerId
                ]);

                $items = $cartQuery->fetchAll(PDO::FETCH_ASSOC);

                if (empty($items)) {
                    throw new RuntimeException(
                        'Your cart is empty. Add products before checkout.'
                    );
                }

                // Validate every product and calculate the total
                // on the server. Never trust a browser-submitted total.
                $totalAmount = 0;

                foreach ($items as $item) {

                    if (
                        empty($item['product_id']) ||
                        $item['product_status'] !== 'active' ||
                        $item['approval_status'] !== 'approved' ||
                        $item['artisan_status'] !== 'active'
                    ) {
                        throw new RuntimeException(
                            'A product in your cart is no longer available. Please return to your cart.'
                        );
                    }

                    $quantity = (int) $item['quantity'];
                    $stock = (int) $item['stock_quantity'];
                    $price = (float) $item['price'];

                    if ($quantity < 1 || $quantity > $stock) {
                        throw new RuntimeException(
                            'Insufficient stock for ' .
                            $item['product_name'] .
                            '. Please update your cart.'
                        );
                    }

                    if ($price < 0) {
                        throw new RuntimeException(
                            'Invalid product price. Please contact support.'
                        );
                    }

                    $totalAmount += $price * $quantity;
                }

                $totalAmount = round($totalAmount, 2);

                // Demo payment is simulated only.
                // No real payment gateway or money transfer is used.
                if ($paymentMethod === 'demo_online') {
                    $paymentStatus = 'paid';

                    $transactionReference =
                        'DEMO-' . strtoupper(bin2hex(random_bytes(6)));

                } else {
                    $paymentStatus = 'pending';
                    $transactionReference = null;
                }

                // Create the order. order_status uses its
                // existing database default: pending.
                $orderInsert = $pdo->prepare("
                    INSERT INTO orders (
                        customer_id,
                        total_amount,
                        shipping_address,
                        payment_method,
                        payment_status,
                        transaction_reference
                    )
                    VALUES (
                        :customer_id,
                        :total_amount,
                        :shipping_address,
                        :payment_method,
                        :payment_status,
                        :transaction_reference
                    )
                ");

                $orderInsert->execute([
                    ':customer_id' => $customerId,
                    ':total_amount' => $totalAmount,
                    ':shipping_address' => $shippingAddress,
                    ':payment_method' => $paymentMethod,
                    ':payment_status' => $paymentStatus,
                    ':transaction_reference' => $transactionReference
                ]);

                $orderId = (int) $pdo->lastInsertId();

                // Save each product in the order.
                $itemInsert = $pdo->prepare("
                    INSERT INTO order_items (
                        order_id,
                        product_id,
                        artisan_id,
                        quantity,
                        unit_price
                    )
                    VALUES (
                        :order_id,
                        :product_id,
                        :artisan_id,
                        :quantity,
                        :unit_price
                    )
                ");

                // Reduce stock only when sufficient stock remains.
                $stockUpdate = $pdo->prepare("
                    UPDATE products
                    SET stock_quantity = stock_quantity - :quantity
                    WHERE id = :product_id
                      AND stock_quantity >= :required_quantity
                      AND product_status = 'active'
                ");

                foreach ($items as $item) {

                    $quantity = (int) $item['quantity'];

                    $itemInsert->execute([
                        ':order_id' => $orderId,
                        ':product_id' => (int) $item['product_id'],
                        ':artisan_id' => (int) $item['artisan_id'],
                        ':quantity' => $quantity,
                        ':unit_price' => $item['price']
                    ]);

                    $stockUpdate->execute([
                        ':quantity' => $quantity,
                        ':product_id' => (int) $item['product_id'],
                        ':required_quantity' => $quantity
                    ]);

                    if ($stockUpdate->rowCount() !== 1) {
                        throw new RuntimeException(
                            'Product stock changed during checkout. Please try again.'
                        );
                    }
                }

                // Empty this customer's cart after successful order creation.
                $clearCart = $pdo->prepare("
                    DELETE FROM cart_items
                    WHERE customer_id = :customer_id
                ");

                $clearCart->execute([
                    ':customer_id' => $customerId
                ]);

                // Save all changes together.
                $pdo->commit();

                // Redirect to prevent accidental duplicate orders on refresh.
                header(
                    'Location: checkout.php?placed=' . $orderId
                );
                exit;

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                if ($e instanceof RuntimeException) {
                    $error = $e->getMessage();
                } else {
                    error_log(
                        'PARAMS checkout error: ' . $e->getMessage()
                    );

                    $error = 'Something went wrong while placing your order. Please try again.';
                }
            }
        }
    }
}

// Load the current cart for the checkout page.
$cartItems = [];
$grandTotal = 0;

if (!$orderSuccess) {

    $cartQuery = $pdo->prepare("
        SELECT
            ci.product_id,
            ci.quantity,
            p.product_name,
            p.price,
            p.stock_quantity,
            p.product_status,
            ap.approval_status,
            u.status AS artisan_status
        FROM cart_items ci
        LEFT JOIN products p
            ON ci.product_id = p.id
        LEFT JOIN artisan_profiles ap
            ON p.artisan_id = ap.id
        LEFT JOIN users u
            ON ap.user_id = u.id
        WHERE ci.customer_id = :customer_id
        ORDER BY ci.added_at DESC
    ");

    $cartQuery->execute([
        ':customer_id' => $customerId
    ]);

    $cartItems = $cartQuery->fetchAll(PDO::FETCH_ASSOC);

    foreach ($cartItems as $item) {

        $available =
            $item['product_status'] === 'active' &&
            $item['approval_status'] === 'approved' &&
            $item['artisan_status'] === 'active' &&
            (int)$item['stock_quantity'] >= (int)$item['quantity'];

        if ($available) {
            $grandTotal +=
                (float)$item['price'] * (int)$item['quantity'];
        }
    }

    $grandTotal = round($grandTotal, 2);
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="section">

    <div class="section-title">
        <h1>Checkout</h1>
        <p class="section-description">
            Complete your order securely with PARAMS.
        </p>
    </div>

    <div class="registration-container">

        <?php if ($orderSuccess): ?>

            <div style="text-align:center; padding:25px;">

                <h2 style="color:green;">
                    Order placed successfully!
                </h2>

                <p>
                    Thank you for shopping with PARAMS.
                </p>

                <h3>
                    Order Number:
                    #<?php echo (int)$orderSuccess['id']; ?>
                </h3>

                <h3>
                    Total:
                    ₹<?php echo number_format(
                        (float)$orderSuccess['total_amount'],
                        2
                    ); ?>
                </h3>

                <p>
                    Payment Method:
                    <strong>
                        <?php echo $orderSuccess['payment_method'] === 'cod'
                            ? 'Cash on Delivery'
                            : 'Demo Online Payment'; ?>
                    </strong>
                </p>

                <p>
                    Payment Status:
                    <strong>
                        <?php echo checkoutEscape(
                            ucfirst($orderSuccess['payment_status'])
                        ); ?>
                    </strong>
                </p>

                <?php if (
                    $orderSuccess['payment_method'] === 'demo_online'
                ): ?>
                    <p style="color:green;">
                        Demo payment successful. No real money was charged.
                    </p>

                    <p>
                        Demo Reference:
                        <?php echo checkoutEscape(
                            $orderSuccess['transaction_reference']
                        ); ?>
                    </p>
                <?php else: ?>
                    <p>
                        Please pay when your order is delivered.
                    </p>
                <?php endif; ?>

                <p>
                    Order Status:
                    <?php echo checkoutEscape(
                        ucfirst(str_replace(
                            '_',
                            ' ',
                            $orderSuccess['order_status']
                        ))
                    ); ?>
                </p>

                <a href="dashboard.php" class="btn">
                    Go to Customer Dashboard
                </a>

                <a href="../index.php" class="btn">
                    Continue Shopping
                </a>

            </div>

        <?php else: ?>

            <?php if ($error): ?>
                <p style="color:#c2185b;">
                    <?php echo checkoutEscape($error); ?>
                </p>
            <?php endif; ?>

            <?php if (empty($cartItems)): ?>

                <h2>Your cart is empty.</h2>

                <p>Please add products before checkout.</p>

                <a href="cart.php" class="btn">
                    Return to Cart
                </a>

            <?php else: ?>

                <h2>Order Summary</h2>

                <?php foreach ($cartItems as $item): ?>

                    <div style="padding:12px 0; border-bottom:1px solid #ddd;">

                        <strong>
                            <?php echo checkoutEscape(
                                $item['product_name'] ?? 'Unavailable product'
                            ); ?>
                        </strong>

                        <p>
                            Quantity:
                            <?php echo (int)$item['quantity']; ?>
                        </p>

                        <p>
                            Price:
                            ₹<?php echo number_format(
                                (float)($item['price'] ?? 0),
                                2
                            ); ?>
                        </p>

                    </div>

                <?php endforeach; ?>

                <h2>
                    Grand Total:
                    ₹<?php echo number_format($grandTotal, 2); ?>
                </h2>

                <p>
                    Delivery charges: ₹0.00 (free delivery for this demo).
                </p>

                <hr>

                <h2>Delivery Details</h2>

                <form method="POST" action="checkout.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?php echo checkoutEscape(
                            $_SESSION['checkout_csrf']
                        ); ?>"
                    >

                    <label for="shipping_address">
                        Complete Delivery Address
                    </label>

                    <textarea
                        id="shipping_address"
                        name="shipping_address"
                        rows="5"
                        required
                        minlength="10"
                        placeholder="Enter your house number, street, area, city, state and PIN code..."
                        style="width:100%; padding:12px; margin:10px 0 20px;"
                    ></textarea>

                    <h2>Choose Payment Method</h2>

                    <div style="margin:15px 0;">

                        <label style="display:block; margin-bottom:15px;">

                            <input
                                type="radio"
                                name="payment_method"
                                value="cod"
                                checked
                            >

                            <strong>Cash on Delivery (COD)</strong>

                            <p>
                                Pay when your order arrives.
                            </p>

                        </label>

                        <label style="display:block; margin-bottom:15px;">

                            <input
                                type="radio"
                                name="payment_method"
                                value="demo_online"
                            >

                            <strong>Demo Online Payment</strong>

                            <p style="color:#c2185b;">
                                Simulated payment for demonstration only.
                                No real money will be charged.
                            </p>

                        </label>

                    </div>

                    <button
                        type="submit"
                        class="btn"
                        <?php echo $grandTotal <= 0 ? 'disabled' : ''; ?>
                        onclick="return confirm('Please confirm your order. Demo online payment is simulated only.');"
                    >
                        Place Order
                    </button>

                    <a href="cart.php" class="btn">
                        Back to Cart
                    </a>

                </form>

            <?php endif; ?>

        <?php endif; ?>

    </div>

</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
