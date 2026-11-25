
<?php
// PARAMS - PREMIUM CUSTOMER DASHBOARD

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Customer login security
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'customer'
) {
    header('Location: ../auth/customer-login.php');
    exit;
}

try {
    $query = $pdo->prepare(
        "SELECT id, full_name, email, mobile, status
         FROM users
         WHERE id = :user_id
           AND role = 'customer'
         LIMIT 1"
    );

    $query->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $customer = $query->fetch(PDO::FETCH_ASSOC);

    if (!$customer || $customer['status'] !== 'active') {
        $_SESSION = [];
        session_destroy();

        header('Location: ../auth/customer-login.php');
        exit;
    }

} catch (PDOException $e) {
    error_log("PARAMS customer dashboard error: " . $e->getMessage());
    http_response_code(500);
    exit("Customer dashboard could not be loaded. Please try again later.");
}

$customerName = htmlspecialchars($customer['full_name'], ENT_QUOTES, 'UTF-8');
$customerEmail = htmlspecialchars($customer['email'], ENT_QUOTES, 'UTF-8');
$customerMobile = htmlspecialchars($customer['mobile'] ?? 'Not provided', ENT_QUOTES, 'UTF-8');
$customerStatus = htmlspecialchars($customer['status'], ENT_QUOTES, 'UTF-8');

require_once __DIR__ . '/../includes/header.php';
?>

<style>
/* =========================================
   PARAMS CUSTOMER DASHBOARD
   MATCHING THE HOMEPAGE COLOUR PALETTE
========================================= */

.params-dashboard {
    display: flex;
    max-width: 1450px;
    min-height: 690px;
    margin: 30px auto;
    background: #FFFDF8;
    border: 1px solid #f0e4ed;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 10px 35px rgba(50, 19, 79, 0.10);
}

/* LEFT SIDEBAR */

.params-sidebar {
    width: 265px;
    flex-shrink: 0;
    padding: 30px 18px;
    display: flex;
    flex-direction: column;
    color: #FFFDF8;
    background: linear-gradient(160deg, #32134F, #51247A);
}

.params-brand {
    font-family: 'Cinzel', serif;
    font-size: 28px;
    font-weight: 700;
    letter-spacing: 3px;
    padding: 0 12px;
    color: #FFFDF8;
}

.params-brand span {
    color: #D4AF37;
}

.params-brand-subtitle {
    font-size: 11px;
    color: #e0d5e9;
    padding: 0 12px;
    margin-top: 5px;
    margin-bottom: 38px;
}

.params-menu-heading {
    color: #D4AF37;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
    padding: 0 12px;
    margin-bottom: 14px;
}

.params-menu {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.params-menu-button {
    display: flex;
    align-items: center;
    width: 100%;
    gap: 13px;
    padding: 14px 15px;
    border: 1px solid transparent;
    border-radius: 9px;
    background: transparent;
    color: #F3EAF8;
    text-align: left;
    font-family: 'Poppins', sans-serif;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: all .25s ease;
}

.params-menu-button:hover {
    background: rgba(255,255,255,.12);
    border-color: rgba(212,175,55,.45);
    color: #ffffff;
    transform: translateX(4px);
}

.params-menu-button.active {
    background: #C2185B;
    border-color: #D4AF37;
    color: #ffffff;
    box-shadow: 0 5px 18px rgba(0,0,0,.18);
}

.params-menu-icon {
    display: inline-flex;
    justify-content: center;
    align-items: center;
    width: 25px;
    font-size: 19px;
}

.params-sidebar-bottom {
    margin-top: auto;
    padding-top: 35px;
}

.params-logout {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 14px 15px;
    color: #ffffff;
    border-radius: 9px;
    text-decoration: none;
    font-size: 13px;
    transition: .25s;
}

.params-logout:hover {
    background: rgba(194,24,91,.35);
    color: #D4AF37;
}

/* MAIN AREA */

.params-main {
    flex: 1;
    min-width: 0;
    padding: 32px;
    background: #FFFDF8;
}

.params-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding-bottom: 22px;
    margin-bottom: 25px;
    border-bottom: 1px solid #f0e4ed;
}

.params-topbar h1 {
    color: #32134F;
    font-family: 'Playfair Display', serif;
    font-size: 29px;
    margin: 0 0 5px;
}

.params-topbar p {
    color: #777078;
    font-size: 13px;
    margin: 0;
}

.params-topbar-decoration {
    color: #D4AF37;
    font-size: 27px;
}

/* CONTENT PANELS */

.params-panel {
    display: none;
    animation: paramsFade .35s ease;
}

.params-panel.active {
    display: block;
}

@keyframes paramsFade {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

/* WELCOME BANNER */

.params-welcome-card {
    position: relative;
    overflow: hidden;
    padding: 35px;
    margin-bottom: 25px;
    border-radius: 13px;
    color: #ffffff;
    background:
        radial-gradient(circle at top right,
        rgba(212,175,55,.25), transparent 40%),
        linear-gradient(120deg, #32134F, #51247A, #C2185B);
    box-shadow: 0 8px 25px rgba(50,19,79,.15);
}

.params-welcome-card h2 {
    color: #ffffff;
    font-family: 'Playfair Display', serif;
    font-size: 27px;
    margin-bottom: 10px;
}

.params-welcome-card p {
    color: #FCEBF2;
    font-size: 14px;
    line-height: 1.8;
}

.params-welcome-label {
    color: #D4AF37;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 2px;
    margin-bottom: 12px;
}

/* DASHBOARD CARDS */

.params-card {
    padding: 25px;
    margin-bottom: 22px;
    background: #ffffff;
    border: 1px solid #f0e4ed;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(50,19,79,.05);
    transition: .25s;
}

.params-card:hover {
    border-color: #D4AF37;
    box-shadow: 0 9px 25px rgba(50,19,79,.09);
}

.params-card h2,
.params-card h3 {
    color: #51247A;
    font-family: 'Playfair Display', serif;
    margin: 0 0 13px;
}

.params-card p {
    color: #777078;
    font-size: 14px;
    line-height: 1.8;
}

.params-section-title {
    color: #32134F;
    font-family: 'Playfair Display', serif;
    font-size: 25px;
    margin: 0 0 20px;
    padding-bottom: 13px;
    border-bottom: 2px solid #D4AF37;
}

/* INFORMATION ROWS */

.params-info-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    padding: 15px 0;
    border-bottom: 1px solid #f0e4ed;
}

.params-info-row:last-child {
    border-bottom: none;
}

.params-info-label {
    color: #777078;
    font-size: 13px;
    font-weight: 600;
}

.params-info-value {
    color: #32134F;
    font-size: 13px;
    font-weight: 500;
    text-align: right;
    overflow-wrap: anywhere;
}

.params-status {
    display: inline-block;
    padding: 6px 13px;
    border-radius: 30px;
    background: #FCEBF2;
    color: #C2185B;
    border: 1px solid #f3c9da;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
}

/* BUTTONS */

.params-action-link {
    display: inline-block;
    padding: 12px 22px;
    margin-top: 12px;
    background: #C2185B;
    color: #ffffff !important;
    border-radius: 6px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: .25s;
}

.params-action-link:hover {
    background: #51247A;
    color: #ffffff !important;
    transform: translateY(-3px);
    box-shadow: 0 5px 15px rgba(50,19,79,.15);
}

/* DECORATIVE ICON CARDS */

.params-feature-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 22px;
}

.params-feature {
    padding: 22px;
    background: #FDF7FB;
    border: 1px solid #f0e4ed;
    border-radius: 11px;
    transition: .25s;
}

.params-feature:hover {
    transform: translateY(-5px);
    border-color: #D4AF37;
}

.params-feature-icon {
    font-size: 29px;
    margin-bottom: 12px;
}

.params-feature h3 {
    color: #51247A;
    font-family: 'Playfair Display', serif;
    font-size: 17px;
    margin-bottom: 7px;
}

.params-feature p {
    color: #777078;
    font-size: 12px;
    line-height: 1.7;
}

/* RESPONSIVE */

@media (max-width: 850px) {
    .params-dashboard {
        flex-direction: column;
        margin: 15px;
    }

    .params-sidebar {
        width: 100%;
        padding: 22px 18px;
    }

    .params-brand-subtitle {
        margin-bottom: 20px;
    }

    .params-menu {
        display: flex;
        flex-direction: column;
    }

    .params-sidebar-bottom {
        padding-top: 12px;
    }

    .params-main {
        padding: 23px 18px;
    }
}

@media (max-width: 500px) {
    .params-menu-button {
        padding: 11px 8px;
        font-size: 11px;
        gap: 7px;
    }

    .params-topbar {
        align-items: flex-start;
    }

    .params-topbar h1 {
        font-size: 23px;
    }

    .params-welcome-card {
        padding: 23px;
    }

    .params-welcome-card h2 {
        font-size: 22px;
    }

    .params-feature-grid {
        grid-template-columns: 1fr;
    }

    .params-info-row {
        flex-direction: column;
        align-items: flex-start;
        gap: 5px;
    }

    .params-info-value {
        text-align: left;
    }
}
</style>

<main class="section">

    <div class="params-dashboard" id="paramsCustomerDashboard">

        <!-- LEFT SIDEBAR -->

        <aside class="params-sidebar">

            <div class="params-brand">
                PARAMS<span>.</span>
            </div>

            <div class="params-brand-subtitle">
                Where Tradition Meets Art
            </div>

            <div class="params-menu-heading">
                CUSTOMER MENU
            </div>

            <nav class="params-menu" aria-label="Customer dashboard navigation">

                <button type="button"
                        class="params-menu-button active"
                        data-panel="overview">
                    <span class="params-menu-icon">⌂</span>
                    Dashboard
                </button>

                <button type="button"
                        class="params-menu-button"
                        data-panel="profile">
                    <span class="params-menu-icon">♙</span>
                    My Profile
                </button>

                <button type="button"
                        class="params-menu-button"
                        data-panel="shopping">
                    <span class="params-menu-icon">✧</span>
                    Explore Handicrafts
                </button>

                <button type="button"
                        class="params-menu-button"
                        data-panel="account">
                    <span class="params-menu-icon">⚙</span>
                    My Account
                </button>

            </nav>

            <div class="params-sidebar-bottom">

                <a href="../auth/logout.php" class="params-logout">
                    <span class="params-menu-icon">⇥</span>
                    Logout
                </a>

            </div>

        </aside>

        <!-- MAIN CONTENT -->

        <section class="params-main">

            <div class="params-topbar">

                <div>
                    <h1 id="paramsPageTitle">Dashboard</h1>
                    <p>Your personal PARAMS shopping space</p>
                </div>

                <div class="params-topbar-decoration">✦</div>

            </div>

            <!-- DASHBOARD OVERVIEW -->

            <div class="params-panel active" id="panel-overview">

                <div class="params-welcome-card">

                    <div class="params-welcome-label">
                        WELCOME TO PARAMS
                    </div>

                    <h2>Hello, <?php echo $customerName; ?>! 👋</h2>

                    <p>
                        Discover the beauty of Indian handicrafts.
                        Explore unique handmade creations from talented artisans.
                    </p>

                </div>

                <div class="params-feature-grid">

                    <div class="params-feature">
                        <div class="params-feature-icon">🎨</div>
                        <h3>Traditional Art</h3>
                        <p>Discover India's rich artistic heritage.</p>
                    </div>

                    <div class="params-feature">
                        <div class="params-feature-icon">🧵</div>
                        <h3>Handmade Crafts</h3>
                        <p>Explore unique creations made by skilled artisans.</p>
                    </div>

                </div>

                <div class="params-card">

                    <h2>Your Customer Dashboard</h2>

                    <p>
                        Manage your profile, explore beautiful handicrafts
                        and access your PARAMS account from one place.
                    </p>

                    <a href="../index.php" class="params-action-link">
                        Explore Handicrafts →
                    </a>

                </div>

                <div class="params-card">

                    <h3>Account Overview</h3>

                    <div class="params-info-row">
                        <span class="params-info-label">Customer Name</span>
                        <span class="params-info-value"><?php echo $customerName; ?></span>
                    </div>

                    <div class="params-info-row">
                        <span class="params-info-label">Account Status</span>
                        <span class="params-info-value">
                            <span class="params-status"><?php echo $customerStatus; ?></span>
                        </span>
                    </div>

                </div>

            </div>

            <!-- MY PROFILE -->

            <div class="params-panel" id="panel-profile">

                <h2 class="params-section-title">My Profile 👤</h2>

                <div class="params-card">

                    <h3>Personal Information</h3>

                    <div class="params-info-row">
                        <span class="params-info-label">Full Name</span>
                        <span class="params-info-value"><?php echo $customerName; ?></span>
                    </div>

                    <div class="params-info-row">
                        <span class="params-info-label">Email Address</span>
                        <span class="params-info-value"><?php echo $customerEmail; ?></span>
                    </div>

                    <div class="params-info-row">
                        <span class="params-info-label">Mobile Number</span>
                        <span class="params-info-value"><?php echo $customerMobile; ?></span>
                    </div>

                    <div class="params-info-row">
                        <span class="params-info-label">Account Status</span>
                        <span class="params-info-value">
                            <span class="params-status"><?php echo $customerStatus; ?></span>
                        </span>
                    </div>

                </div>

            </div>

            <!-- EXPLORE HANDICRAFTS -->

            <div class="params-panel" id="panel-shopping">

                <h2 class="params-section-title">Explore Handicrafts ✨</h2>

                <div class="params-welcome-card">

                    <div class="params-welcome-label">
                        CELEBRATING INDIAN CRAFTSMANSHIP
                    </div>

                    <h2>Discover Something Beautiful</h2>

                    <p>
                        Every handmade creation tells a story.
                        Explore the art, culture and creativity of India.
                    </p>

                </div>

                <div class="params-card">

                    <h3>Explore Our Marketplace</h3>

                    <p>
                        Visit the PARAMS homepage to discover the available
                        handicrafts and products.
                    </p>

                    <a href="../index.php" class="params-action-link">
                        Start Exploring →
                    </a>

                </div>

            </div>

            <!-- MY ACCOUNT -->

            <div class="params-panel" id="panel-account">

                <h2 class="params-section-title">My Account ⚙</h2>

                <div class="params-card">

                    <h3>Account Information</h3>

                    <p>
                        You are signed in to your PARAMS customer account.
                    </p>

                    <div class="params-info-row">
                        <span class="params-info-label">Account Type</span>
                        <span class="params-info-value">Customer</span>
                    </div>

                    <div class="params-info-row">
                        <span class="params-info-label">Account Status</span>
                        <span class="params-info-value">
                            <span class="params-status"><?php echo $customerStatus; ?></span>
                        </span>
                    </div>

                </div>

                <div class="params-card">

                    <h3>Logout</h3>

                    <p>
                        Securely sign out of your PARAMS customer account.
                    </p>

                    <a href="../auth/logout.php" class="params-action-link">
                        Logout →
                    </a>

                </div>

            </div>

        </section>

    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuButtons = document.querySelectorAll(
        '#paramsCustomerDashboard .params-menu-button'
    );

    const panels = document.querySelectorAll(
        '#paramsCustomerDashboard .params-panel'
    );

    const pageTitle = document.getElementById('paramsPageTitle');

    const titles = {
        overview: 'Dashboard',
        profile: 'My Profile',
        shopping: 'Explore Handicrafts',
        account: 'My Account'
    };

    menuButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            const selectedPanel = button.dataset.panel;

            menuButtons.forEach(function (item) {
                item.classList.remove('active');
            });

            panels.forEach(function (panel) {
                panel.classList.remove('active');
            });

            button.classList.add('active');

            const targetPanel = document.getElementById(
                'panel-' + selectedPanel
            );

            if (targetPanel) {
                targetPanel.classList.add('active');
            }

            pageTitle.textContent =
                titles[selectedPanel] || 'Dashboard';

        });

    });

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
