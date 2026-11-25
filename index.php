
<?php
// ==========================================
// PARAMS - REALISTIC PREMIUM HOMEPAGE
// ==========================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !empty($_SESSION['user_id']) &&
    ($_SESSION['role'] ?? '') === 'customer' &&
    empty($_SESSION['cart_csrf'])
) {
    $_SESSION['cart_csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/config/database.php';

try {
    $categoryQuery = $pdo->query("
        SELECT id, category_name, description
        FROM categories
        ORDER BY id ASC
    ");
    $categories = $categoryQuery->fetchAll();

    $productQuery = $pdo->query("
        SELECT
            p.id,
            p.product_name,
            p.description,
            p.price,
            p.stock_quantity,
            p.product_image,
            ap.business_name AS artisan_name,
            c.category_name
        FROM products p
        INNER JOIN artisan_profiles ap ON p.artisan_id = ap.id
        INNER JOIN users u ON ap.user_id = u.id
        INNER JOIN categories c ON p.category_id = c.id
        WHERE p.product_status = 'active'
          AND p.stock_quantity > 0
          AND u.role = 'artisan'
          AND u.status = 'active'
          AND ap.approval_status = 'approved'
        ORDER BY p.created_at DESC
        LIMIT 8
    ");

    $products = $productQuery->fetchAll();

} catch (PDOException $e) {
    error_log('PARAMS homepage error: ' . $e->getMessage());
    $categories = [];
    $products = [];
}

require_once __DIR__ . '/includes/header.php';
?>

<style>
/* ==========================================
   PARAMS PREMIUM HOMEPAGE
========================================== */

.params-home {
    --ph-pink: #C2185B;
    --ph-purple: #51247A;
    --ph-deep: #32134F;
    --ph-gold: #D4AF37;
    --ph-cream: #FFFDF8;
    --ph-text: #29202B;

    overflow: hidden;
    background: var(--ph-cream);
}

/* ==========================================
   HERO SECTION
========================================== */

.ph-hero {
    position: relative;
    min-height: 700px;
    padding: 65px 6%;
    display: flex;
    align-items: center;

    background:
        radial-gradient(
            circle at 75% 40%,
            rgba(194,24,91,.20),
            transparent 32%
        ),
        linear-gradient(
            120deg,
            #211034,
            #32134F 55%,
            #51247A
        );

    color: white;
    overflow: hidden;
    isolation: isolate;
}

.ph-hero::before {
    content: "";
    position: absolute;
    width: 550px;
    height: 550px;
    right: 10%;
    top: 5%;
    border-radius: 50%;

    background: rgba(212,175,55,.13);
    filter: blur(100px);

    z-index: -1;
    animation: phAmbient 8s ease-in-out infinite alternate;
}

.ph-hero::after {
    content: "";
    position: absolute;
    width: 350px;
    height: 350px;
    left: 5%;
    bottom: -20%;

    background: rgba(194,24,91,.14);
    filter: blur(100px);
    border-radius: 50%;

    z-index: -1;
}

@keyframes phAmbient {
    from {
        transform: scale(.85);
        opacity: .4;
    }

    to {
        transform: scale(1.15);
        opacity: 1;
    }
}

.ph-hero-inner {
    width: 100%;
    max-width: 1500px;
    margin: auto;

    display: grid;
    grid-template-columns: .9fr 1.1fr;
    align-items: center;
    gap: 35px;
}

/* ==========================================
   HERO TEXT
========================================== */

.ph-copy {
    position: relative;
    z-index: 5;
    max-width: 570px;

    animation: phEnter 1s ease both;
}

@keyframes phEnter {
    from {
        opacity: 0;
        transform: translateY(25px);
    }

    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.ph-eyebrow {
    color: var(--ph-gold);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 3px;
    margin-bottom: 22px;
}

.ph-copy h1 {
    font-family: 'Playfair Display', serif;
    color: white;

    font-size: clamp(40px, 5vw, 68px);
    line-height: 1.15;
    margin-bottom: 24px;
}

.ph-copy h1 span {
    display: block;
    color: var(--ph-gold);
    font-style: italic;
}

.ph-description {
    max-width: 470px;
    color: #E9DFF0;

    font-size: 15px;
    line-height: 2;
    margin-bottom: 32px;
}

.ph-buttons {
    display: flex;
    flex-wrap: wrap;
    gap: 14px;
}

.ph-buttons a {
    display: inline-flex;
    align-items: center;
    justify-content: center;

    padding: 15px 23px;
    border-radius: 7px;

    text-decoration: none;
    font-size: 13px;
    font-weight: 600;

    transition: .3s ease;
}

.ph-button-primary {
    background: linear-gradient(
        100deg,
        #E6C65C,
        #D4AF37
    );

    color: #281337;
}

.ph-button-primary:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 25px rgba(212,175,55,.25);
}

.ph-button-outline {
    border: 1px solid rgba(255,255,255,.6);
    color: white;
    background: rgba(255,255,255,.04);
}

.ph-button-outline:hover {
    color: var(--ph-gold);
    border-color: var(--ph-gold);
}

/* ==========================================
   REALISTIC PHOTOGRAPHIC SHOWCASE
========================================== */

.ph-showcase {
    position: relative;
    min-height: 550px;
    width: 100%;

    perspective: 1100px;
}

.ph-photo {
    position: absolute;
    overflow: hidden;

    background: #E9DCCB;
    border: 5px solid rgba(255,255,255,.92);

    box-shadow:
        0 25px 55px rgba(0,0,0,.35),
        0 5px 15px rgba(0,0,0,.15);
}

.ph-photo img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
}

/* ==========================================
   TERRACOTTA POT
========================================== */

.ph-pot {
    width: 235px;
    height: 295px;

    left: 30%;
    top: 22%;

    z-index: 3;
    border-radius: 9px;

    animation: phPotTurn 8s ease-in-out infinite;
    transform-origin: center center;
}

@keyframes phPotTurn {
    0%, 100% {
        transform:
            translateY(0)
            rotate(-3deg)
            rotateY(-5deg);
    }

    50% {
        transform:
            translateY(-15px)
            rotate(3deg)
            rotateY(8deg);
    }
}

/* ==========================================
   HANDMADE MACRAME KEYCHAINS
========================================== */

.ph-keychains {
    width: 205px;
    height: 205px;

    right: 1%;
    top: 2%;

    z-index: 4;
    border-radius: 13px;

    animation: phKeychainFloat 6s ease-in-out infinite;
}

.ph-keychains img {
    object-fit: contain;
    background: #F3E9DC;
}

@keyframes phKeychainFloat {
    0%, 100% {
        transform: translateY(0) rotate(3deg);
    }

    50% {
        transform: translateY(-19px) rotate(-4deg);
    }
}

/* ==========================================
   HANDMADE WOODEN CRAFTS
========================================== */

.ph-wooden {
    width: 185px;
    height: 175px;

    left: 0;
    bottom: 2%;

    z-index: 4;
    border-radius: 12px;

    animation: phWoodenFloat 7s ease-in-out infinite;
}

.ph-wooden img {
    object-fit: cover;
}

@keyframes phWoodenFloat {
    0%, 100% {
        transform: translateY(0) rotate(-2deg);
    }

    50% {
        transform: translateY(-14px) rotate(2deg);
    }
}

/* ==========================================
   HANDMADE HOME DECOR
========================================== */

.ph-home-decor {
    width: 190px;
    height: 175px;

    right: 0;
    bottom: 2%;

    z-index: 3;
    border-radius: 12px;

    animation: phHomeDecorFloat 8s ease-in-out infinite;
}

.ph-home-decor img {
    object-fit: cover;
}

@keyframes phHomeDecorFloat {
    0%, 100% {
        transform: translateY(0) rotate(2deg);
    }

    50% {
        transform: translateY(-15px) rotate(-2deg);
    }
}

/* ==========================================
   EMBROIDERY THREADS
========================================== */

.ph-threads {
    width: 175px;
    height: 155px;

    left: 0;
    top: 3%;

    z-index: 2;
    border-radius: 12px;

    animation: phThreadFloat 8s ease-in-out infinite;
}

@keyframes phThreadFloat {
    0%, 100% {
        transform: translateY(0) rotate(4deg);
    }

    50% {
        transform: translateY(16px) rotate(-4deg);
    }
}

/* ==========================================
   PHOTO LABELS
========================================== */

.ph-photo-label {
    position: absolute;
    z-index: 6;

    background: rgba(255,253,248,.96);
    color: #32134F;

    padding: 9px 14px;
    border-radius: 5px;

    box-shadow: 0 8px 20px rgba(0,0,0,.16);

    font-size: 11px;
    font-weight: 700;
    letter-spacing: .8px;
}

.ph-label-pot {
    left: 32%;
    bottom: 9%;
}

.ph-label-keychains {
    right: 0;
    top: 39%;
}

.ph-label-wooden {
    left: 0;
    bottom: -1%;
}

.ph-label-home-decor {
    right: 0;
    bottom: -1%;
}

.ph-label-threads {
    left: 0;
    top: 33%;
}

/* ==========================================
   GENERAL SECTIONS
========================================== */

.ph-section {
    max-width: 1550px;
    margin: auto;
    padding: 85px 7%;
}

.ph-section-eyebrow {
    text-align: center;
    color: var(--ph-pink);

    font-size: 11px;
    font-weight: 700;
    letter-spacing: 3px;

    margin-bottom: 15px;
}

.ph-section-title {
    font-family: 'Playfair Display', serif;
    color: var(--ph-deep);

    text-align: center;
    font-size: clamp(28px, 4vw, 43px);

    margin-bottom: 14px;
}

.ph-section-description {
    text-align: center;
    color: #777078;

    max-width: 650px;
    margin: 0 auto 45px;

    font-size: 14px;
    line-height: 1.9;
}

/* ==========================================
   CATEGORIES
========================================== */

.ph-category-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 24px;
}

.ph-category-card {
    display: block;

    padding: 32px 22px;

    background: white;
    border: 1px solid #F0E5EE;
    border-radius: 14px;

    text-align: center;
    text-decoration: none;

    box-shadow: 0 8px 25px rgba(50,19,79,.05);

    transition: .3s ease;
}

.ph-category-card:hover {
    transform: translateY(-8px);
    border-color: var(--ph-gold);

    box-shadow: 0 15px 35px rgba(50,19,79,.12);
}

.ph-category-icon {
    width: 75px;
    height: 75px;

    display: flex;
    align-items: center;
    justify-content: center;

    margin: 0 auto 17px;

    border-radius: 50%;
    font-size: 35px;

    background: linear-gradient(
        135deg,
        #FCEBF2,
        #FFF7E1
    );
}

.ph-category-card h3 {
    color: var(--ph-purple);
    font-family: 'Playfair Display', serif;

    font-size: 19px;
    margin-bottom: 9px;
}

.ph-category-card p {
    color: #777078;
    font-size: 13px;
    line-height: 1.7;
}

/* ==========================================
   FEATURED PRODUCTS
========================================== */

.ph-products-section {
    max-width: none;
    background: #F9F3F8;
}

.ph-products-inner {
    max-width: 1450px;
    margin: auto;
}

.ph-product-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 24px;
}

.ph-product-card {
    background: white;

    border-radius: 13px;
    overflow: hidden;

    border: 1px solid #F0E5EE;

    box-shadow: 0 7px 25px rgba(50,19,79,.06);

    transition: .3s ease;
}

.ph-product-card:hover {
    transform: translateY(-7px);
    box-shadow: 0 16px 35px rgba(50,19,79,.14);
}

.ph-product-image,
.ph-product-placeholder {
    width: 100%;
    height: 225px;

    object-fit: cover;

    display: flex;
    align-items: center;
    justify-content: center;

    background: linear-gradient(
        135deg,
        #FCEBF2,
        #F8EACB
    );

    font-size: 65px;
}

.ph-product-info {
    padding: 21px;
}

.ph-product-category {
    color: var(--ph-pink);

    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1px;

    text-transform: uppercase;
    margin-bottom: 8px;
}

.ph-product-info h3 {
    font-family: 'Playfair Display', serif;

    font-size: 18px;
    color: var(--ph-deep);

    margin-bottom: 9px;
}

.ph-product-artisan {
    color: #777078;
    font-size: 12px;
    margin-bottom: 12px;
}

.ph-product-price {
    color: var(--ph-purple);

    font-size: 20px;
    font-weight: 700;

    margin-bottom: 8px;
}

.ph-product-stock {
    color: #39835A;
    font-size: 12px;
    margin-bottom: 15px;
}

.ph-product-button {
    display: block;
    width: 100%;

    border: none;
    padding: 12px 15px;

    border-radius: 7px;

    background: linear-gradient(
        90deg,
        #C2185B,
        #51247A
    );

    color: white;

    font-size: 13px;
    font-weight: 600;

    text-align: center;
    text-decoration: none;

    cursor: pointer;
}

/* ==========================================
   ABOUT PARAMS
========================================== */

.ph-about {
    position: relative;

    padding: 90px 7%;

    background: linear-gradient(
        120deg,
        #32134F,
        #51247A
    );

    color: white;
    text-align: center;
}

.ph-about-inner {
    max-width: 800px;
    margin: auto;
}

.ph-about-tagline {
    color: var(--ph-gold);

    font-size: 12px;
    letter-spacing: 3px;
    font-weight: 700;

    margin-bottom: 18px;
}

.ph-about h2 {
    font-family: 'Playfair Display', serif;

    font-size: clamp(30px, 4vw, 44px);
    line-height: 1.3;

    margin-bottom: 22px;
}

.ph-about p {
    color: #E9DFF0;

    font-size: 14px;
    line-height: 2;

    margin-bottom: 30px;
}

.ph-about-button {
    display: inline-block;

    text-decoration: none;
    color: #281337;

    background: var(--ph-gold);

    padding: 14px 27px;
    border-radius: 8px;

    font-size: 13px;
    font-weight: 700;
}

/* ==========================================
   RESPONSIVE DESIGN
========================================== */

@media(max-width:1050px) {

    .ph-hero-inner {
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }

    .ph-showcase {
        transform: scale(.88);
        transform-origin: center;
    }

    .ph-product-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media(max-width:700px) {

    .ph-hero {
        padding: 60px 6% 35px;
    }

    .ph-hero-inner {
        grid-template-columns: 1fr;
    }

    .ph-copy {
        text-align: center;
        margin: auto;
    }

    .ph-description {
        margin-left: auto;
        margin-right: auto;
    }

    .ph-buttons {
        justify-content: center;
    }

    .ph-showcase {
        min-height: 440px;

        transform: scale(.82);
        transform-origin: top center;

        margin-bottom: -65px;
    }

    .ph-pot {
        width: 190px;
        height: 245px;
        left: 29%;
    }

    .ph-keychains {
        width: 145px;
        height: 145px;
    }

    .ph-wooden {
        width: 135px;
        height: 130px;
    }

    .ph-home-decor {
        width: 145px;
        height: 130px;
    }

    .ph-threads {
        width: 135px;
        height: 125px;
    }

    .ph-section {
        padding: 65px 6%;
    }

    .ph-category-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .ph-category-card {
        padding: 23px 12px;
    }

    .ph-product-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 14px;
    }

    .ph-product-image,
    .ph-product-placeholder {
        height: 160px;
    }

    .ph-product-info {
        padding: 14px;
    }

    .ph-product-info h3 {
        font-size: 16px;
    }

    .ph-about {
        padding: 70px 7%;
    }
}

@media(max-width:390px) {

    .ph-product-grid,
    .ph-category-grid {
        grid-template-columns: 1fr;
    }

    .ph-buttons a {
        width: 100%;
    }
}

/* ==========================================
   ACCESSIBILITY
========================================== */

@media(prefers-reduced-motion: reduce) {

    .params-home *,
    .params-home *::before,
    .params-home *::after {

        animation-duration: .01ms !important;
        animation-iteration-count: 1 !important;
        transition-duration: .01ms !important;
    }
}
</style>

<div class="params-home">

<!-- ==========================================
     HERO
========================================== -->

<section class="ph-hero">

    <div class="ph-hero-inner">

        <div class="ph-copy">

            <p class="ph-eyebrow">
                ✦ THE ART OF INDIAN HERITAGE ✦
            </p>

            <h1>
                Discover the Beauty of
                <span>Indian Handicrafts</span>
            </h1>

            <p class="ph-description">
                Celebrating the hands that create India's timeless
                traditions. Explore authentic handcrafted treasures
                made with passion, culture and love.
            </p>

            <div class="ph-buttons">

                <a href="#categories" class="ph-button-primary">
                    Explore Handicrafts →
                </a>

                <a href="/PARAMS/auth/artisan-register.php"
                   class="ph-button-outline">
                    Become an Artisan
                </a>

            </div>

        </div>

        <!-- REAL PRODUCT PHOTOGRAPHS -->

        <div class="ph-showcase"
             aria-label="Real photographs of handmade crafts">

            <!-- THREADS -->

            <div class="ph-photo ph-threads">

                <img
                    src="https://d2u373qf4c8xad.cloudfront.net/i/_/catalog/categories/105/105.jpg"
                    alt="Colourful embroidery thread spools"
                    loading="eager">

            </div>

            <span class="ph-photo-label ph-label-threads">
                Artisan Threads
            </span>

            <!-- TERRACOTTA POT -->

            <div class="ph-photo ph-pot">

                <img
                    src="https://lndmarkclub.com/cdn/shop/files/HSIT2289.png?v=1721678228"
                    alt="Handcrafted terracotta pottery vase"
                    loading="eager">

            </div>

            <span class="ph-photo-label ph-label-pot">
                Handmade Pottery
            </span>

            <!-- HANDMADE MACRAME KEYCHAINS -->

            <div class="ph-photo ph-keychains">

                <img
                    src="https://i.etsystatic.com/25525214/r/il/ecbac2/4438724549/il_fullxfull.4438724549_581u.jpg"
                    alt="Collection of colourful handmade macrame keychains"
                    loading="eager">

            </div>

            <span class="ph-photo-label ph-label-keychains">
                Handmade Keychains
            </span>

            <!-- REAL HANDMADE WOODEN CRAFTS -->

            <div class="ph-photo ph-wooden">

                <img
                    src="https://d2wo2o4icj5j57.cloudfront.net/Jeenalavie/BlogImages/Blog-145/image2.jpg"
                    alt="Hand-carved wooden bowls and decorative wooden crafts"
                    loading="eager">

            </div>

            <span class="ph-photo-label ph-label-wooden">
                Wooden Crafts
            </span>

            <!-- REAL HANDMADE WALL HANGINGS -->

            <div class="ph-photo ph-home-decor">

                <img
                    src="https://i.etsystatic.com/46385257/r/il/f13e93/7193126857/il_fullxfull.7193126857_d2nf.jpg"
                    alt="Handcrafted cream macrame wall hanging with intricate knotwork and fringe"
                    loading="eager">

            </div>

            <span class="ph-photo-label ph-label-home-decor">
                Wall Hangings
            </span>

        </div>

    </div>

</section>


<!-- ==========================================
     CATEGORIES
========================================== -->

<section class="ph-section" id="categories">

    <p class="ph-section-eyebrow">
        ✦ EXPLORE OUR COLLECTION ✦
    </p>

    <h2 class="ph-section-title">
        Discover Indian Craft Traditions
    </h2>

    <p class="ph-section-description">
        Every creation tells a story.
        Explore the timeless beauty of India's
        diverse artistic traditions.
    </p>

    <div class="ph-category-grid">

        <?php
        $icons = [
            'Pottery' => '🏺',
            'Wooden Crafts' => '🪵',
            'Traditional Paintings' => '🎨',
            'Handmade Jewellery' => '💎',
            'Textiles' => '🧵',
            'Home Decor' => '✨'
        ];
        ?>

        <?php foreach ($categories as $category): ?>

            <a class="ph-category-card"
               href="collections.php?category=<?= (int)$category['id'] ?>">

                <div class="ph-category-icon">
                    <?= $icons[$category['category_name']] ?? '🎨' ?>
                </div>

                <h3>
                    <?= htmlspecialchars(
                        $category['category_name'],
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </h3>

                <p>
                    <?= htmlspecialchars(
                        $category['description'] ?? '',
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </p>

            </a>

        <?php endforeach; ?>

    </div>

</section>


<!-- ==========================================
     FEATURED PRODUCTS
========================================== -->

<section class="ph-section ph-products-section" id="products">

    <div class="ph-products-inner">

        <p class="ph-section-eyebrow">
            ✦ HANDPICKED FOR YOU ✦
        </p>

        <h2 class="ph-section-title">
            Featured Handicrafts
        </h2>

        <p class="ph-section-description">
            Discover beautiful handmade treasures
            created by talented Indian artisans.
        </p>

        <div class="ph-product-grid">

            <?php if (!empty($products)): ?>

                <?php foreach ($products as $product): ?>

                    <div class="ph-product-card">

                        <?php if (!empty($product['product_image'])): ?>

                            <img
                                src="<?= htmlspecialchars(
                                    $product['product_image'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                alt="<?= htmlspecialchars(
                                    $product['product_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                                class="ph-product-image"
                                loading="lazy">

                        <?php else: ?>

                            <div class="ph-product-placeholder">
                                🎨
                            </div>

                        <?php endif; ?>

                        <div class="ph-product-info">

                            <p class="ph-product-category">
                                <?= htmlspecialchars(
                                    $product['category_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </p>

                            <h3>
                                <?= htmlspecialchars(
                                    $product['product_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </h3>

                            <p class="ph-product-artisan">
                                By <?= htmlspecialchars(
                                    $product['artisan_name'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>
                            </p>

                            <p class="ph-product-price">
                                ₹<?= number_format(
                                    (float)$product['price'],
                                    2
                                ) ?>
                            </p>

                            <p class="ph-product-stock">
                                In Stock:
                                <?= (int)$product['stock_quantity'] ?>
                            </p>

                            <?php if (
                                !empty($_SESSION['user_id']) &&
                                ($_SESSION['role'] ?? '') === 'customer'
                            ): ?>

                                <form method="POST" action="customer/cart.php">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?= htmlspecialchars(
                                            $_SESSION['cart_csrf'],
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>">

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="add">

                                    <input
                                        type="hidden"
                                        name="product_id"
                                        value="<?= (int)$product['id'] ?>">

                                    <button
                                        type="submit"
                                        class="ph-product-button">

                                        Add to Cart

                                    </button>

                                </form>

                            <?php else: ?>

                                <a href="auth/customer-login.php"
                                   class="ph-product-button">

                                    Login to Add to Cart

                                </a>

                            <?php endif; ?>

                        </div>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p class="ph-section-description"
                   style="grid-column:1/-1;">

                    Beautiful handcrafted products will appear here soon.
                    Stay tuned for our artisan collection!

                </p>

            <?php endif; ?>

        </div>

    </div>

</section>


<!-- ==========================================
     ABOUT PARAMS
========================================== -->

<section class="ph-about">

    <div class="ph-about-inner">

        <p class="ph-about-tagline">
            ✦ OUR STORY ✦
        </p>

        <h2>
            Preserving Traditions.
            Empowering Artisans.
        </h2>

        <p>
            PARAMS is a marketplace dedicated to celebrating
            India's rich handicraft heritage. We connect
            talented artisans with people who appreciate
            authentic handmade creations.

            Every purchase supports creativity,
            craftsmanship and traditional art.
        </p>

        <a href="/PARAMS/about.php" class="ph-about-button">
            Discover Our Story →
        </a>

    </div>

</section>

</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
