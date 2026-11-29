
<?php
// PARAMS - ADD PRODUCT PAGE

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

$errors = [];
$success = '';
$artisan = null;
$categories = [];

// --------------------------------------------------
// 1. CHECK ARTISAN LOGIN SESSION
// --------------------------------------------------

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'artisan'
) {
    header('Location: ../auth/artisan-login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// --------------------------------------------------
// 2. CHECK ARTISAN APPROVAL AND OTP VERIFICATION
// --------------------------------------------------

try {

    $check = $pdo->prepare("
        SELECT
            ap.id,
            ap.user_id,
            ap.business_name
        FROM artisan_profiles ap
        INNER JOIN users u ON u.id = ap.user_id
        WHERE u.id = :user_id
          AND u.role = 'artisan'
          AND u.status = 'active'
          AND ap.approval_status = 'approved'
          AND EXISTS (
              SELECT 1
              FROM otp_verifications ov
              WHERE ov.user_id = u.id
                AND ov.purpose IN (
                    'artisan_mobile_verification',
                    'artisan_email_verification'
                )
                AND ov.is_verified = 1
          )
        LIMIT 1
    ");

    $check->execute([
        ':user_id' => $userId
    ]);

    $artisan = $check->fetch(PDO::FETCH_ASSOC);

    if (!$artisan) {
        http_response_code(403);

        exit(
            'Your artisan account must be verified and admin-approved before adding products.'
        );
    }

    // Load categories.

    $categoryQuery = $pdo->query("
        SELECT id, category_name
        FROM categories
        ORDER BY category_name ASC
    ");

    $categories = $categoryQuery->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log('Artisan product access error: ' . $e->getMessage());

    http_response_code(500);

    exit('Unable to load the product page. Please try again later.');
}

// --------------------------------------------------
// 3. CSRF TOKEN
// --------------------------------------------------

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// --------------------------------------------------
// 4. PROCESS PRODUCT FORM
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation.

    if (
        empty($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_token'],
            $_POST['csrf_token']
        )
    ) {
        $errors[] = 'Invalid request. Please refresh and try again.';
    }

    $productName = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $priceInput = trim($_POST['price'] ?? '');
    $stockInput = trim($_POST['stock_quantity'] ?? '');

    $categoryId = filter_var(
        $_POST['category_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    // --------------------------------------------------
    // 5. VALIDATE PRODUCT NAME
    // --------------------------------------------------

    if (
        $productName === '' ||
        strlen($productName) > 200
    ) {
        $errors[] = 'Product name is required and must not exceed 200 characters.';
    }

    // --------------------------------------------------
    // 6. VALIDATE PRODUCT PRICE
    // MAXIMUM PRICE = ₹1,00,000
    // --------------------------------------------------

    if (
        $priceInput === '' ||
        !preg_match('/^\d+(\.\d{1,2})?$/', $priceInput)
    ) {

        $errors[] = 'Enter a valid price with up to two decimal places.';

    } else {

        $price = (float) $priceInput;

        if ($price <= 0) {
            $errors[] = 'Product price must be greater than zero.';
        } elseif ($price > 100000) {
            $errors[] = 'Maximum product price allowed is ₹1,00,000.';
        }
    }

    // --------------------------------------------------
    // 7. VALIDATE STOCK
    // --------------------------------------------------

    if (
        $stockInput === '' ||
        !ctype_digit($stockInput)
    ) {

        $errors[] = 'Enter a valid stock quantity.';

    } elseif ((int) $stockInput > 50) {

        $errors[] = 'Maximum stock quantity allowed is 50.';
    }

    // --------------------------------------------------
    // 8. VALIDATE CATEGORY
    // --------------------------------------------------

    if (!$categoryId) {

        $errors[] = 'Please select a product category.';

    } else {

        $categoryCheck = $pdo->prepare("
            SELECT id
            FROM categories
            WHERE id = :id
            LIMIT 1
        ");

        $categoryCheck->execute([
            ':id' => $categoryId
        ]);

        if (!$categoryCheck->fetch()) {
            $errors[] = 'Selected category does not exist.';
        }
    }

    // --------------------------------------------------
    // 9. VALIDATE PRODUCT IMAGE
    // --------------------------------------------------

    $imagePath = null;
    $savedFile = null;

    if (
        isset($_FILES['product_image']) &&
        $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {

        if ($_FILES['product_image']['error'] !== UPLOAD_ERR_OK) {

            $errors[] = 'Product image upload failed.';

        } elseif (
            $_FILES['product_image']['size'] > 2 * 1024 * 1024
        ) {

            $errors[] = 'Product image must be 2 MB or smaller.';

        } else {

            $tmpFile = $_FILES['product_image']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpFile);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            if (
                !isset($allowedTypes[$mime]) ||
                getimagesize($tmpFile) === false
            ) {

                $errors[] = 'Only valid JPG, PNG and WEBP images are allowed.';

            } else {

                $uploadDirectory = __DIR__
                    . '/../assets/uploads/products/';

                if (!is_dir($uploadDirectory)) {

                    if (!mkdir($uploadDirectory, 0755, true)) {
                        $errors[] = 'Unable to create product image folder.';
                    }
                }

                if (
                    is_dir($uploadDirectory) &&
                    !is_writable($uploadDirectory)
                ) {

                    $errors[] = 'Product image folder is not writable.';
                }

                if (
                    is_dir($uploadDirectory) &&
                    is_writable($uploadDirectory)
                ) {

                    $fileName = bin2hex(random_bytes(16))
                        . '.' . $allowedTypes[$mime];

                    $savedFile = $uploadDirectory . $fileName;

                    $imagePath = 'assets/uploads/products/' . $fileName;
                }
            }
        }
    }

    // --------------------------------------------------
    // 10. INSERT PRODUCT INTO DATABASE
    // --------------------------------------------------

    if (empty($errors)) {

        try {

            // Upload image.

            if ($savedFile !== null) {

                if (!move_uploaded_file(
                    $_FILES['product_image']['tmp_name'],
                    $savedFile
                )) {

                    throw new RuntimeException(
                        'Unable to upload product image.'
                    );
                }
            }

            // Final server-side price protection.

            if ($price <= 0 || $price > 100000) {
                throw new RuntimeException('Invalid product price.');
            }

            // Insert product.
            // artisan_id references artisan_profiles.id.

            $insert = $pdo->prepare("
                INSERT INTO products (
                    artisan_id,
                    category_id,
                    product_name,
                    description,
                    price,
                    stock_quantity,
                    product_image,
                    product_status
                )
                VALUES (
                    :artisan_id,
                    :category_id,
                    :product_name,
                    :description,
                    :price,
                    :stock_quantity,
                    :product_image,
                    'inactive'
                )
            ");

            $insert->execute([

                ':artisan_id' => $artisan['id'],

                ':category_id' => $categoryId,

                ':product_name' => $productName,

                ':description' => $description,

                ':price' => number_format(
                    $price,
                    2,
                    '.',
                    ''
                ),

                ':stock_quantity' => (int) $stockInput,

                ':product_image' => $imagePath

            ]);

            $success = 'Product added successfully! Your product is currently inactive.';

            // Clear form after success.

            $_POST = [];

            // Generate a fresh CSRF token.

            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        } catch (Throwable $e) {

            // Delete uploaded image if insertion fails.

            if (
                $savedFile !== null &&
                file_exists($savedFile)
            ) {
                unlink($savedFile);
            }

            error_log(
                'PARAMS product insertion error: ' . $e->getMessage()
            );

            $errors[] = 'Unable to save your product. Please try again.';
        }
    }
}

// --------------------------------------------------
// 11. LOAD HEADER
// --------------------------------------------------

require_once __DIR__ . '/../includes/header.php';

?>

<main class="section">

    <div class="registration-container">

        <h2>Add a New Product</h2>

        <p>
            Add your handmade products to the PARAMS marketplace.
        </p>

        <?php if ($success): ?>

            <p style="color: green; font-weight: bold;">
                <?php echo htmlspecialchars($success, ENT_QUOTES, 'UTF-8'); ?>
            </p>

        <?php endif; ?>

        <?php foreach ($errors as $error): ?>

            <p style="color: red;">
                <?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?>
            </p>

        <?php endforeach; ?>

        <form
            method="POST"
            enctype="multipart/form-data"
            id="addProductForm"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars(
                    $_SESSION['csrf_token'],
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <label>Product Name</label>

            <input
                type="text"
                name="product_name"
                maxlength="200"
                required
                value="<?php echo htmlspecialchars(
                    $_POST['product_name'] ?? '',
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <label>Product Category</label>

            <select name="category_id" required>

                <option value="">Select a category</option>

                <?php foreach ($categories as $category): ?>

                    <option
                        value="<?php echo (int) $category['id']; ?>"
                        <?php echo (
                            ($_POST['category_id'] ?? '') == $category['id']
                        ) ? 'selected' : ''; ?>
                    >

                        <?php echo htmlspecialchars(
                            $category['category_name'],
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <label>Description</label>

            <textarea
                name="description"
                rows="5"
            ><?php echo htmlspecialchars(
                $_POST['description'] ?? '',
                ENT_QUOTES,
                'UTF-8'
            ); ?></textarea>

            <label>Product Price (₹)</label>

            <input
                type="number"
                name="price"
                id="productPrice"
                min="0.01"
                max="100000"
                step="0.01"
                required
                value="<?php echo htmlspecialchars(
                    $_POST['price'] ?? '',
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <small style="color: #666;">
                Minimum: ₹0.01 | Maximum: ₹1,00,000
            </small>

            <label>Available Stock</label>

            <input
                type="number"
                name="stock_quantity"
                min="0"
                max="50"
                step="1"
                required
                value="<?php echo htmlspecialchars(
                    $_POST['stock_quantity'] ?? '0',
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <label>
                Product Image (JPG, PNG or WEBP; maximum 2 MB)
            </label>

            <input
                type="file"
                name="product_image"
                accept=".jpg,.jpeg,.png,.webp"
            >

            <button type="submit" class="btn">
                Add Product
            </button>

        </form>

        <p style="margin-top: 20px;">

            <a href="dashboard.php">
                Back to Artisan Dashboard
            </a>

        </p>

    </div>

</main>

<script>

document.addEventListener('DOMContentLoaded', function () {

    const priceInput = document.getElementById('productPrice');

    const productForm = document.getElementById('addProductForm');

    priceInput.addEventListener('input', function () {

        const price = Number(this.value);

        if (this.value !== '' && price > 100000) {

            this.setCustomValidity(
                'Maximum product price is ₹1,00,000.'
            );

        } else {

            this.setCustomValidity('');
        }

    });

    productForm.addEventListener('submit', function (event) {

        const price = Number(priceInput.value);

        if (
            priceInput.value === '' ||
            !Number.isFinite(price) ||
            price <= 0 ||
            price > 100000
        ) {

            event.preventDefault();

            priceInput.setCustomValidity(
                'Product price must be greater than zero and cannot exceed ₹1,00,000.'
            );

            priceInput.reportValidity();
        }

    });

});

</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
