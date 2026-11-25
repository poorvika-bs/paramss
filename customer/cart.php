
<?php
// PARAMS - CUSTOMER SHOPPING CART

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Only logged-in customers can access the cart.
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header('Location: ../auth/customer-login.php');
    exit;
}

$customerId = (int) $_SESSION['user_id'];

if (empty($_SESSION['cart_csrf'])) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

// Process cart actions before loading the page header.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['cart_csrf'], $token)
    ) {
        $error = 'Invalid request. Please refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $productId = (int) ($_POST['product_id'] ?? 0);

        try {
            if ($action === 'add' && $productId > 0) {

                // Check that the product is available and approved.
                $check = $pdo->prepare("
                    SELECT p.id, p.stock_quantity
                    FROM products p
                    INNER JOIN artisan_profiles ap
                        ON p.artisan_id = ap.id
                    INNER JOIN users u
                        ON ap.user_id = u.id
                    WHERE p.id = :product_id
                      AND p.product_status = 'active'
                      AND ap.approval_status = 'approved'
                      AND u.status = 'active'
                      AND u.role = 'artisan'
                    LIMIT 1
                ");

                $check->execute([':product_id' => $productId]);
                $product = $check->fetch();

                if (!$product || (int)$product['stock_quantity'] < 1) {
                    $error = 'This product is currently unavailable.';
                } else {
                    $pdo->beginTransaction();

                    $existing = $pdo->prepare("
                        SELECT id, quantity
                        FROM cart_items
                        WHERE customer_id = :customer_id
                          AND product_id = :product_id
                        LIMIT 1
                        FOR UPDATE
                    ");

                    $existing->execute([
                        ':customer_id' => $customerId,
                        ':product_id' => $productId
                    ]);

                    $cartItem = $existing->fetch();

                    $newQuantity = $cartItem
                        ? (int)$cartItem['quantity'] + 1
                        : 1;

                    if ($newQuantity > (int)$product['stock_quantity']) {
                        $pdo->rollBack();
                        $error = 'You cannot add more than the available stock.';
                    } elseif ($cartItem) {
                        $update = $pdo->prepare("
                            UPDATE cart_items
                            SET quantity = :quantity
                            WHERE id = :id
                              AND customer_id = :customer_id
                        ");

                        $update->execute([
                            ':quantity' => $newQuantity,
                            ':id' => $cartItem['id'],
                            ':customer_id' => $customerId
                        ]);

                        $pdo->commit();
                        $message = 'Product quantity updated in your cart.';
                    } else {
                        $insert = $pdo->prepare("
                            INSERT INTO cart_items
                                (customer_id, product_id, quantity)
                            VALUES
                                (:customer_id, :product_id, 1)
                        ");

                        $insert->execute([
                            ':customer_id' => $customerId,
                            ':product_id' => $productId
                        ]);

                        $pdo->commit();
                        $message = 'Product added to your cart!';
                    }
                }

            } elseif ($action === 'update' && $productId > 0) {

                $quantity = filter_var(
                    $_POST['quantity'] ?? null,
                    FILTER_VALIDATE_INT
                );

                if ($quantity === false || $quantity < 1) {
                    $error = 'Please enter a valid quantity.';
                } else {
                    $check = $pdo->prepare("
                        SELECT p.stock_quantity
                        FROM cart_items ci
                        INNER JOIN products p ON ci.product_id = p.id
                        INNER JOIN artisan_profiles ap ON p.artisan_id = ap.id
                        INNER JOIN users u ON ap.user_id = u.id
                        WHERE ci.customer_id = :customer_id
                          AND ci.product_id = :product_id
                          AND p.product_status = 'active'
                          AND ap.approval_status = 'approved'
                          AND u.status = 'active'
                        LIMIT 1
                    ");

                    $check->execute([
                        ':customer_id' => $customerId,
                        ':product_id' => $productId
                    ]);

                    $product = $check->fetch();

                    if (!$product) {
                        $error = 'This product is no longer available.';
                    } elseif ($quantity > (int)$product['stock_quantity']) {
                        $error = 'Only ' . (int)$product['stock_quantity'] . ' item(s) are available.';
                    } else {
                        $update = $pdo->prepare("
                            UPDATE cart_items
                            SET quantity = :quantity
                            WHERE customer_id = :customer_id
                              AND product_id = :product_id
                        ");

                        $update->execute([
                            ':quantity' => $quantity,
                            ':customer_id' => $customerId,
                            ':product_id' => $productId
                        ]);

                        $message = 'Cart quantity updated.';
                    }
                }

            } elseif ($action === 'remove' && $productId > 0) {

                $remove = $pdo->prepare("
                    DELETE FROM cart_items
                    WHERE customer_id = :customer_id
                      AND product_id = :product_id
                ");

                $remove->execute([
                    ':customer_id' => $customerId,
                    ':product_id' => $productId
                ]);

                $message = 'Product removed from your cart.';

            } else {
                $error = 'Invalid cart action.';
            }

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('PARAMS cart error: ' . $e->getMessage());
            $error = 'Something went wrong. Please try again.';
        }
    }
}

// Fetch the customer's cart.
try {
    $query = $pdo->prepare("
        SELECT
            ci.id AS cart_id,
            ci.product_id,
            ci.quantity,
            p.product_name,
            p.price,
            p.stock_quantity,
            p.product_image,
            p.product_status,
            c.category_name,
            ap.business_name,
            ap.approval_status,
            u.status AS artisan_status
        FROM cart_items ci
        INNER JOIN products p ON ci.product_id = p.id
        LEFT JOIN categories c ON p.category_id = c.id
        LEFT JOIN artisan_profiles ap ON p.artisan_id = ap.id
        LEFT JOIN users u ON ap.user_id = u.id
        WHERE ci.customer_id = :customer_id
        ORDER BY ci.added_at DESC
    ");

    $query->execute([':customer_id' => $customerId]);
    $cartItems = $query->fetchAll();

} catch (PDOException $e) {
    error_log('PARAMS cart loading error: ' . $e->getMessage());
    http_response_code(500);
    exit('Your shopping cart could not be loaded. Please try again later.');
}

$grandTotal = 0;
$totalItems = 0;

foreach ($cartItems as $item) {
    $available = $item['product_status'] === 'active'
        && $item['approval_status'] === 'approved'
        && $item['artisan_status'] === 'active'
        && (int)$item['stock_quantity'] > 0;

    if ($available) {
        $grandTotal += (float)$item['price'] * (int)$item['quantity'];
        $totalItems += (int)$item['quantity'];
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="section">
    <div class="section-title">
        <h1>My Shopping Cart</h1>
        <p class="section-description">
            Your favourite handmade treasures, all in one place.
        </p>
    </div>

    <div class="registration-container">

        <?php if ($message): ?>
            <p style="color:green;">
                <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
            </p>
        <?php endif; ?>

        <?php if ($error): ?>
            <p style="color:#c2185b;">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </p>
        <?php endif; ?>

        <?php if (empty($cartItems)): ?>

            <h2>Your cart is empty</h2>
            <p>Discover beautiful handmade products from Indian artisans.</p>

            <a href="../index.php" class="btn">Explore Handicrafts</a>

        <?php else: ?>

            <h2>Cart Items (<?php echo $totalItems; ?>)</h2>

            <?php foreach ($cartItems as $item): ?>

                <?php
                $available = $item['product_status'] === 'active'
                    && $item['approval_status'] === 'approved'
                    && $item['artisan_status'] === 'active'
                    && (int)$item['stock_quantity'] > 0;

                $subtotal = (float)$item['price'] * (int)$item['quantity'];
                ?>

                <div style="display:flex; flex-wrap:wrap; gap:20px; align-items:center; padding:20px 0; border-bottom:1px solid #ddd;">

                    <?php if (!empty($item['product_image'])): ?>
                        <img
                            src="../<?php echo htmlspecialchars($item['product_image'], ENT_QUOTES, 'UTF-8'); ?>"
                            alt="Product"
                            style="width:120px; height:120px; object-fit:cover; border-radius:8px;"
                        >
                    <?php endif; ?>

                    <div style="flex:1; min-width:180px;">

                        <h3>
                            <?php echo htmlspecialchars($item['product_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </h3>

                        <p>
                            Artisan:
                            <?php echo htmlspecialchars($item['business_name'] ?? 'Not available', ENT_QUOTES, 'UTF-8'); ?>
                        </p>

                        <p>
                            Category:
                            <?php echo htmlspecialchars($item['category_name'] ?? 'Not available', ENT_QUOTES, 'UTF-8'); ?>
                        </p>

                        <p>
                            Price:
                            ₹<?php echo number_format((float)$item['price'], 2); ?>
                        </p>

                        <?php if (!$available): ?>

                            <p style="color:#c2185b;">
                                This product is currently unavailable.
                            </p>

                        <?php else: ?>

                            <p>
                                Subtotal:
                                <strong>₹<?php echo number_format($subtotal, 2); ?></strong>
                            </p>

                            <form method="POST" action="cart.php" style="margin-bottom:10px;">
                                <input type="hidden" name="csrf_token"
                                    value="<?php echo htmlspecialchars($_SESSION['cart_csrf'], ENT_QUOTES, 'UTF-8'); ?>">

                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id"
                                    value="<?php echo (int)$item['product_id']; ?>">

                                <label>Quantity:</label>

                                <input
                                    type="number"
                                    name="quantity"
                                    min="1"
                                    max="<?php echo (int)$item['stock_quantity']; ?>"
                                    value="<?php echo (int)$item['quantity']; ?>"
                                    required
                                    style="width:75px;"
                                >

                                <button type="submit" class="btn">Update</button>
                            </form>

                        <?php endif; ?>

                        <form method="POST" action="cart.php">
                            <input type="hidden" name="csrf_token"
                                value="<?php echo htmlspecialchars($_SESSION['cart_csrf'], ENT_QUOTES, 'UTF-8'); ?>">

                            <input type="hidden" name="action" value="remove">
                            <input type="hidden" name="product_id"
                                value="<?php echo (int)$item['product_id']; ?>">

                            <button type="submit" class="btn"
                                onclick="return confirm('Remove this product from your cart?');">
                                Remove
                            </button>
                        </form>

                    </div>
                </div>

            <?php endforeach; ?>

            <div style="margin-top:25px; text-align:right;">
                <h2>Price Details</h2>

                <p>Total Items: <?php echo $totalItems; ?></p>

                <h2>
                    Grand Total:
                    ₹<?php echo number_format($grandTotal, 2); ?>
                </h2>

                <p>Delivery charges will be calculated during checkout.</p>

                <a href="../index.php" class="btn">Continue Shopping</a>

                <?php if ($totalItems > 0): ?>
                    <a href="checkout.php" class="btn">Proceed to Checkout</a>
                <?php endif; ?>
            </div>

        <?php endif; ?>

    </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
