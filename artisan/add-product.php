
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'artisan'
) {
    header('Location: ../auth/artisan-login.php');
    exit;
}

$errors = [];
$success = '';
$artisan = null;
$categories = [];

try {
    // Check artisan account approval and email verification.
    $check = $pdo->prepare("
        SELECT ap.id, ap.business_name
        FROM artisan_profiles ap
        INNER JOIN users u ON u.id = ap.user_id
        WHERE ap.user_id = :user_id
          AND u.role = 'artisan'
          AND u.status = 'active'
          AND ap.approval_status = 'approved'
          AND EXISTS (
              SELECT 1
              FROM otp_verifications ov
              WHERE ov.user_id = u.id
                AND ov.purpose = 'artisan_email_verification'
                AND ov.is_verified = 1
          )
        LIMIT 1
    ");

    $check->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $artisan = $check->fetch();

    if (!$artisan) {
        http_response_code(403);
        exit(
            'Your artisan account must be email-verified and admin-approved before adding products.'
        );
    }

    // Load product categories.
    $categoryQuery = $pdo->query("
        SELECT id, category_name
        FROM categories
        ORDER BY category_name
    ");

    $categories = $categoryQuery->fetchAll();

} catch (PDOException $e) {
    error_log('Add product loading error: ' . $e->getMessage());
    http_response_code(500);
    exit('Unable to load the product page. Please try again later.');
}

// Generate CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Process product submission.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF validation.
    if (
        empty($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errors[] = 'Invalid request. Please refresh the page and try again.';
    }

    $productName = trim($_POST['product_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $priceInput = trim($_POST['price'] ?? '');
    $stockInput = trim($_POST['stock_quantity'] ?? '');

    $categoryId = filter_var(
        $_POST['category_id'] ?? '',
        FILTER_VALIDATE_INT
    );

    // Validate product name.
    if ($productName === '' || strlen($productName) > 200) {
        $errors[] = 'Enter a product name of up to 200 characters.';
    }

    // Validate price.
    if (!is_numeric($priceInput) || (float)$priceInput <= 0) {
        $errors[] = 'Enter a valid price greater than zero.';
    }

    // Validate stock.
    if ($stockInput === '' || !ctype_digit($stockInput)) {
        $errors[] = 'Enter a valid stock quantity (zero or more).';
    }

    // Validate category.
    if (!$categoryId) {
        $errors[] = 'Please select a category.';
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
            $errors[] = 'The selected category does not exist.';
        }
    }

    $imagePath = null;
    $savedFile = null;

    // Validate optional product image.
    if (
        isset($_FILES['product_image']) &&
        $_FILES['product_image']['error'] !== UPLOAD_ERR_NO_FILE
    ) {
        if ($_FILES['product_image']['error'] !== UPLOAD_ERR_OK) {

            $errors[] = 'There was a problem uploading the image.';

        } elseif ($_FILES['product_image']['size'] > 2 * 1024 * 1024) {

            $errors[] = 'The image must be 2 MB or smaller.';

        } else {

            $tmpFile = $_FILES['product_image']['tmp_name'];

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($tmpFile);

            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp'
            ];

            if (
                !isset($allowedTypes[$mime]) ||
                getimagesize($tmpFile) === false
            ) {

                $errors[] = 'Only valid JPG, PNG or WEBP images are allowed.';

            } else {

                // Correct product image folder.
                $uploadDirectory = __DIR__ . '/../assets/uploads/products/';

                // Create folder automatically if missing.
                if (!is_dir($uploadDirectory)) {
                    if (!mkdir($uploadDirectory, 0755, true)) {
                        $errors[] = 'Unable to create the product upload folder.';
                    }
                }

                // Check folder permissions.
                if (
                    is_dir($uploadDirectory) &&
                    !is_writable($uploadDirectory)
                ) {
                    $errors[] = 'The product upload folder is not writable.';
                }

                // Prepare image only when folder is available.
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

    // Save product only when validation succeeds.
    if (empty($errors)) {

        try {

            // Move uploaded image.
            if ($savedFile !== null) {
                if (!move_uploaded_file(
                    $_FILES['product_image']['tmp_name'],
                    $savedFile
                )) {
                    throw new RuntimeException('Image upload failed.');
                }
            }

            // Insert product into database.
            $insert = $pdo->prepare("
                INSERT INTO products
                (
                    artisan_id,
                    category_id,
                    product_name,
                    description,
                    price,
                    stock_quantity,
                    product_image,
                    product_status
                )
                VALUES
                (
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
                    (float)$priceInput,
                    2,
                    '.',
                    ''
                ),
                ':stock_quantity' => (int)$stockInput,
                ':product_image' => $imagePath
            ]);

            $success = 'Product added successfully! It is currently inactive.';

            // Clear submitted form values.
            $_POST = [];

        } catch (Throwable $e) {

            // Remove uploaded image if database insertion fails.
            if (
                $savedFile !== null &&
                file_exists($savedFile)
            ) {
                unlink($savedFile);
            }

            error_log('Product insertion error: ' . $e->getMessage());

            $errors[] = 'Unable to save the product. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<main class="section">

    <div class="registration-container">

        <h2>Add a New Product</h2>

        <p>
            Add your handmade products to the PARAMS marketplace.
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

        <form method="POST" enctype="multipart/form-data">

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
                        value="<?php echo (int)$category['id']; ?>"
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

            <label>Price (₹)</label>

            <input
                type="number"
                name="price"
                min="0.01"
                step="0.01"
                required
                value="<?php echo htmlspecialchars(
                    $_POST['price'] ?? '',
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <label>Available Stock</label>

            <input
                type="number"
                name="stock_quantity"
                min="0"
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

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
