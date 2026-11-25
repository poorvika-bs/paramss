<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/config/database.php';

$categoryId = filter_var($_GET['category'] ?? '', FILTER_VALIDATE_INT);
if (!$categoryId || $categoryId < 1) {
    header('Location: index.php#categories');
    exit;
}

if (
    !empty($_SESSION['user_id']) &&
    ($_SESSION['role'] ?? '') === 'customer' &&
    empty($_SESSION['cart_csrf'])
) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}

$examplesByCategory = [
    'Pottery' => [
        ['Terracotta Diya Set', 'Hand-shaped clay lamps with a warm natural finish.', 450],
        ['Blue Pottery Vase', 'A decorative vase inspired by Jaipur blue pottery.', 1850],
        ['Kulhad Tea Set', 'A set of six earthy cups for serving chai.', 780],
        ['Hand-painted Planter', 'A colorful planter finished with folk patterns.', 620],
        ['Terracotta Serving Bowl', 'A rustic serving bowl made from natural clay.', 950],
    ],
    'Wooden Crafts' => [
        ['Carved Teak Elephant', 'A small keepsake carved from seasoned teak wood.', 1250],
        ['Rosewood Keepsake Box', 'A polished box with a hand-carved lid.', 2100],
        ['Sandalwood Bookmark', 'A slim carved bookmark with traditional motifs.', 390],
        ['Wooden Spice Rack', 'A compact kitchen rack with hand-finished details.', 1750],
        ['Carved Wall Panel', 'A statement panel featuring floral wood carving.', 3200],
    ],
    'Traditional Paintings' => [
        ['Madhubani Fish Artwork', 'A bright folk-art composition inspired by Mithila.', 2400],
        ['Warli Village Scene', 'A monochrome village story painted in Warli style.', 1800],
        ['Tanjore Krishna Painting', 'A devotional artwork with a classic gold-tone finish.', 5600],
        ['Pattachitra Story Panel', 'A detailed narrative painting inspired by Odisha.', 3400],
        ['Gond Forest Artwork', 'A lively forest scene filled with fine patterns.', 2750],
    ],
    'Handmade Jewellery' => [
        ['Terracotta Jhumka Earrings', 'Lightweight earrings with hand-painted detailing.', 550],
        ['Oxidised Silver Necklace', 'A statement necklace with traditional motifs.', 1450],
        ['Beaded Thread Bracelet', 'A colorful bracelet woven by hand.', 420],
        ['Fabric Flower Earrings', 'Soft textile earrings with embroidered accents.', 680],
        ['Brass Cuff Bracelet', 'A hand-finished cuff with a simple etched design.', 990],
    ],
    'Textiles' => [
        ['Handloom Cotton Dupatta', 'A breathable dupatta woven on a traditional loom.', 1650],
        ['Ikat Cushion Cover', 'A cushion cover featuring a classic ikat pattern.', 850],
        ['Kantha Stitch Stole', 'A soft stole with decorative running stitches.', 2250],
        ['Block-print Table Runner', 'A cotton runner printed by hand with carved blocks.', 1100],
        ['Silk Heritage Scarf', 'A lightweight scarf with traditional woven borders.', 1950],
    ],
    'Home Decor' => [
        ['Macrame Wall Hanging', 'A hand-knotted accent made with natural cotton cord.', 1750],
        ['Brass Urli Bowl', 'A decorative brass bowl for flowers and floating candles.', 2300],
        ['Jute Lantern Shade', 'A warm textured shade woven from natural jute.', 1250],
        ['Carved Candle Holder', 'A wooden candle holder with a hand-carved surface.', 890],
        ['Embroidered Door Toran', 'A colorful textile toran with traditional detailing.', 780],
    ],
];

$categoryQuery = $pdo->prepare(
    'SELECT id, category_name, description FROM categories WHERE id = :id LIMIT 1'
);
$categoryQuery->execute([':id' => $categoryId]);
$category = $categoryQuery->fetch(PDO::FETCH_ASSOC);

if (!$category) {
    header('Location: index.php#categories');
    exit;
}

$productQuery = $pdo->prepare(
    "SELECT p.id, p.product_name, p.description, p.price,
            p.stock_quantity, p.product_image,
            ap.business_name AS artisan_name, c.category_name
     FROM products p
     INNER JOIN artisan_profiles ap ON p.artisan_id = ap.id
     INNER JOIN users u ON ap.user_id = u.id
     INNER JOIN categories c ON p.category_id = c.id
     WHERE p.category_id = :category_id
       AND p.product_status = 'active'
       AND p.stock_quantity > 0
       AND u.role = 'artisan'
       AND u.status = 'active'
       AND ap.approval_status = 'approved'
     ORDER BY p.created_at DESC"
);
$productQuery->execute([':category_id' => $categoryId]);
$products = $productQuery->fetchAll(PDO::FETCH_ASSOC);
$examples = $examplesByCategory[$category['category_name']] ?? [];

$icons = [
    'Pottery' => '&#127912;',
    'Wooden Crafts' => '&#129717;',
    'Traditional Paintings' => '&#127912;',
    'Handmade Jewellery' => '&#128142;',
    'Textiles' => '&#129525;',
    'Home Decor' => '&#127968;',
];

require_once __DIR__ . '/includes/header.php';
?>

<style>
.collection-hero { padding: 55px 7% 25px; text-align: center; }
.collection-hero .collection-icon { margin-bottom: 10px; font-size: 46px; }
.collection-hero h1 { color: var(--deep-purple); font-family: 'Playfair Display', serif; font-size: 38px; }
.collection-hero p { max-width: 680px; margin: 10px auto 0; color: var(--text-muted); }
.collection-block { padding-top: 25px; }
.collection-block h2 { margin-bottom: 20px; color: var(--deep-purple); font-family: 'Playfair Display', serif; text-align: center; }
.collection-example-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 20px; }
.collection-example { padding: 23px; border: 1px solid #f0e4ed; border-radius: 12px; background: #fff; box-shadow: 0 5px 20px rgba(50,19,79,.06); }
.collection-example .example-icon { display: grid; place-items: center; min-height: 105px; margin: -23px -23px 17px; border-radius: 12px 12px 0 0; background: linear-gradient(135deg, var(--light-pink), #f1e7f7); font-size: 42px; }
.collection-example h3 { margin-bottom: 8px; color: var(--royal-purple); font-family: 'Playfair Display', serif; }
.collection-example p { min-height: 46px; color: var(--text-muted); font-size: 13px; }
.collection-example strong { display: block; margin-top: 12px; color: var(--royal-pink); font-size: 18px; }
.collection-live { margin-top: 12px; }
.collection-back { display: block; width: fit-content; margin: 10px auto 45px; }
@media(max-width:800px) { .collection-example-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media(max-width:520px) { .collection-example-grid { grid-template-columns: 1fr; } .collection-hero h1 { font-size: 30px; } }
</style>

<main>
    <section class="collection-hero">
        <div class="collection-icon"><?= $icons[$category['category_name']] ?? '&#127912;' ?></div>
        <p class="hero-tagline">EXPLORE OUR COLLECTION</p>
        <h1><?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?></h1>
        <p><?= htmlspecialchars($category['description'] ?? '', ENT_QUOTES, 'UTF-8') ?></p>
    </section>

    <section class="section collection-block">
        <h2>Five Collection Examples</h2>
        <div class="collection-example-grid">
            <?php foreach ($examples as $example): ?>
                <article class="collection-example">
                    <div class="example-icon" aria-hidden="true"><?= $icons[$category['category_name']] ?? '&#127912;' ?></div>
                    <h3><?= htmlspecialchars($example[0], ENT_QUOTES, 'UTF-8') ?></h3>
                    <p><?= htmlspecialchars($example[1], ENT_QUOTES, 'UTF-8') ?></p>
                    <strong>₹<?= number_format((float) $example[2], 2) ?></strong>
                </article>
            <?php endforeach; ?>
        </div>
        <p style="margin-top:16px; text-align:center; color:var(--text-muted); font-size:12px;">These are sample listings for the demo. Product availability and prices are illustrative.</p>
    </section>

    <?php if ($products): ?>
        <section class="section products-section collection-live">
            <h2 class="section-title">Available from Approved Artisans</h2>
            <div class="product-grid">
                <?php foreach ($products as $product): ?>
                    <article class="product-card">
                        <?php if (!empty($product['product_image'])): ?>
                            <img class="product-placeholder" src="<?= htmlspecialchars($product['product_image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php else: ?>
                            <div class="product-placeholder" aria-hidden="true"><?= $icons[$category['category_name']] ?? '&#127912;' ?></div>
                        <?php endif; ?>
                        <div class="product-info">
                            <p class="product-category"><?= htmlspecialchars($category['category_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <h3><?= htmlspecialchars($product['product_name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p>By <?= htmlspecialchars($product['artisan_name'], ENT_QUOTES, 'UTF-8') ?></p>
                            <h4>₹<?= number_format((float) $product['price'], 2) ?></h4>
                            <?php if (!empty($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'customer'): ?>
                                <form method="POST" action="customer/cart.php">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['cart_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                    <button type="submit" class="btn btn-primary">Add to Cart</button>
                                </form>
                            <?php else: ?>
                                <a class="btn btn-primary" href="auth/customer-login.php">Login to Add to Cart</a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <a class="btn btn-outline collection-back" href="index.php#categories">Back to Categories</a>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
