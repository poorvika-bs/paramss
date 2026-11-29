
<?php
// ======================================================
// PARAMS - ARTISAN DASHBOARD
// Profile rejection notices + product notifications
// ======================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

// Artisan login protection
if (
    empty($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'artisan'
) {
    header('Location: ../auth/artisan-login.php');
    exit;
}

// Safe output helper
function artisanSafe($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// CSRF token
if (empty($_SESSION['artisan_dashboard_csrf'])) {
    $_SESSION['artisan_dashboard_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['artisan_dashboard_csrf'];

try {

    // --------------------------------------------------
    // FETCH ARTISAN DETAILS
    // --------------------------------------------------

    $query = $pdo->prepare(
        "SELECT
            u.id,
            u.full_name,
            u.email,
            u.status,
            ap.business_name,
            ap.craft_category,
            ap.location,
            ap.years_experience,
            ap.biography,
            ap.profile_photo,
            ap.approval_status
         FROM users u
         INNER JOIN artisan_profiles ap
            ON ap.user_id = u.id
         WHERE u.id = :user_id
           AND u.role = 'artisan'
         LIMIT 1"
    );

    $query->execute([
        ':user_id' => $_SESSION['user_id']
    ]);

    $artisan = $query->fetch(PDO::FETCH_ASSOC);

    if (!$artisan) {
        session_unset();
        session_destroy();

        header('Location: ../auth/artisan-login.php');
        exit;
    }

    // --------------------------------------------------
    // CHECK OTP VERIFICATION
    // --------------------------------------------------

    $otpQuery = $pdo->prepare(
        "SELECT id
         FROM otp_verifications
         WHERE user_id = :user_id
           AND purpose IN (
                'artisan_mobile_verification',
                'artisan_email_verification'
           )
           AND is_verified = 1
         LIMIT 1"
    );

    $otpQuery->execute([
        ':user_id' => $artisan['id']
    ]);

    if (!$otpQuery->fetch()) {
        session_unset();
        session_destroy();

        header('Location: ../auth/artisan-login.php');
        exit;
    }

    // --------------------------------------------------
    // FETCH ADMIN EMAIL FOR CONTACT OPTION
    // --------------------------------------------------

    $adminEmail = '';

    $adminQuery = $pdo->query(
        "SELECT email
         FROM users
         WHERE role = 'admin'
           AND email IS NOT NULL
           AND email <> ''
         LIMIT 1"
    );

    $adminEmail = (string)($adminQuery->fetchColumn() ?: '');

    // --------------------------------------------------
    // HANDLE MARK NOTIFICATION AS READ
    // --------------------------------------------------

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $submittedToken = $_POST['csrf_token'] ?? '';

        if (
            !is_string($submittedToken) ||
            !hash_equals($csrfToken, $submittedToken)
        ) {
            http_response_code(403);
            exit('Invalid security token. Please refresh the page and try again.');
        }

        $action = $_POST['action'] ?? '';

        if ($action === 'mark_notification_read') {

            $notificationId = filter_var(
                $_POST['notification_id'] ?? null,
                FILTER_VALIDATE_INT
            );

            if ($notificationId && $notificationId > 0) {

                $readQuery = $pdo->prepare(
                    "UPDATE artisan_notifications
                     SET is_read = 1
                     WHERE id = :notification_id
                       AND artisan_user_id = :artisan_user_id"
                );

                $readQuery->execute([
                    ':notification_id' => $notificationId,
                    ':artisan_user_id' => $artisan['id']
                ]);
            }

            header('Location: dashboard.php?section=notifications');
            exit;
        }
    }

    // --------------------------------------------------
    // FETCH PROFILE REJECTION NOTIFICATION
    // --------------------------------------------------

    $profileRejection = null;

    if ($artisan['approval_status'] === 'rejected') {

        $rejectionQuery = $pdo->prepare(
            "SELECT title, message, created_at
             FROM artisan_notifications
             WHERE artisan_user_id = :artisan_user_id
               AND notification_type = 'profile_rejected'
             ORDER BY id DESC
             LIMIT 1"
        );

        $rejectionQuery->execute([
            ':artisan_user_id' => $artisan['id']
        ]);

        $profileRejection = $rejectionQuery->fetch(PDO::FETCH_ASSOC);
    }

    // --------------------------------------------------
    // IMPORTANT: BLOCK REJECTED ARTISANS FROM DASHBOARD
    // --------------------------------------------------

    if ($artisan['approval_status'] === 'rejected') {

        require_once __DIR__ . '/../includes/header.php';
        ?>

        <style>
            .rejection-page {
                max-width: 950px;
                margin: 55px auto;
                padding: 25px;
                font-family: 'Poppins', sans-serif;
            }

            .rejection-card {
                background: #FFFDF8;
                border: 1px solid #f0d9e2;
                border-radius: 18px;
                padding: 40px;
                box-shadow: 0 10px 35px rgba(50,19,79,.10);
            }

            .rejection-icon {
                width: 65px;
                height: 65px;
                display: flex;
                align-items: center;
                justify-content: center;
                border-radius: 50%;
                background: #FCEBF2;
                color: #C2185B;
                font-size: 32px;
                margin-bottom: 20px;
            }

            .rejection-card h1 {
                color: #32134F;
                font-family: 'Playfair Display', serif;
                font-size: 30px;
            }

            .rejection-card p {
                color: #777078;
                line-height: 1.8;
            }

            .rejection-reason {
                margin-top: 25px;
                padding: 22px;
                background: #FCEBF2;
                border-left: 4px solid #C2185B;
                border-radius: 10px;
                color: #32134F;
                line-height: 1.8;
                overflow-wrap: anywhere;
            }

            .rejection-button {
                display: inline-block;
                margin: 15px 8px 0 0;
                padding: 12px 22px;
                background: #C2185B;
                color: #fff !important;
                text-decoration: none;
                border-radius: 8px;
            }

            .rejection-button.secondary {
                background: #51247A;
            }

            @media(max-width:600px) {
                .rejection-card {
                    padding: 25px 20px;
                }
            }
        </style>

        <main class="section">
            <div class="rejection-page">
                <div class="rejection-card">

                    <div class="rejection-icon">!</div>

                    <h1>Artisan Application Rejected</h1>

                    <p>
                        Hello
                        <strong><?php echo artisanSafe($artisan['full_name']); ?></strong>,
                    </p>

                    <p>
                        We regret to inform you that your artisan application
                        has not been approved by the PARAMS administrator.
                    </p>

                    <div class="rejection-reason">
                        <strong>Administrator's Reason:</strong>
                        <p>
                            <?php
                            echo nl2br(
                                artisanSafe(
                                    $profileRejection['message']
                                    ?? 'No specific reason was provided. Please contact the administrator for further information.'
                                )
                            );
                            ?>
                        </p>
                    </div>

                    <p>
                        Your artisan dashboard and product management access
                        are currently unavailable.
                    </p>

                    <?php if ($adminEmail !== ''): ?>
                        <a
                            class="rejection-button"
                            href="mailto:<?php echo artisanSafe($adminEmail); ?>?subject=<?php echo rawurlencode('PARAMS Artisan Application - Review Request'); ?>"
                        >
                            Contact Administrator
                        </a>
                    <?php endif; ?>

                    <a href="../index.php" class="rejection-button secondary">
                        Visit PARAMS Website
                    </a>

                    <a href="../auth/logout.php" class="rejection-button secondary">
                        Logout
                    </a>

                </div>
            </div>
        </main>

        <?php
        require_once __DIR__ . '/../includes/footer.php';
        exit;
    }

    // --------------------------------------------------
    // PENDING / SUSPENDED ACCOUNT PROTECTION
    // --------------------------------------------------

    if (
        $artisan['status'] !== 'active' ||
        $artisan['approval_status'] !== 'approved'
    ) {

        require_once __DIR__ . '/../includes/header.php';
        ?>

        <style>
            .artisan-pending-layout {
                display: flex;
                max-width: 1100px;
                min-height: 430px;
                margin: 35px auto;
                overflow: hidden;
                border: 1px solid #f0e4ec;
                border-radius: 18px;
                background: #FFFDF8;
                box-shadow: 0 10px 35px rgba(50,19,79,.12);
                font-family: 'Poppins', sans-serif;
            }

            .artisan-pending-sidebar {
                flex: 0 0 250px;
                padding: 30px 20px;
                background: linear-gradient(180deg,#32134F,#51247A);
                color: #FFFDF8;
            }

            .artisan-pending-brand {
                font-family: 'Cinzel',serif;
                font-size: 27px;
                font-weight: 700;
            }

            .artisan-pending-brand span {
                color: #D4AF37;
            }

            .artisan-pending-content {
                flex: 1;
                padding: 45px;
            }

            .artisan-pending-content h1 {
                color: #32134F;
                font-family: 'Playfair Display',serif;
            }

            .artisan-pending-content p {
                color: #777078;
                line-height: 1.8;
            }

            .artisan-pending-status {
                margin-top: 25px;
                padding: 22px;
                border-left: 4px solid #D4AF37;
                border-radius: 10px;
                background: #FCEBF2;
                color: #32134F;
            }

            @media(max-width:750px) {
                .artisan-pending-layout {
                    flex-direction: column;
                    margin: 15px;
                }

                .artisan-pending-content {
                    padding: 25px;
                }
            }
        </style>

        <main class="section">
            <div class="artisan-pending-layout">

                <aside class="artisan-pending-sidebar">
                    <div class="artisan-pending-brand">
                        PARAMS<span>.</span>
                    </div>
                    <p>ARTISAN WORKSPACE</p>
                    <a href="../index.php" style="color:white;">Visit Website</a>
                    <br><br>
                    <a href="../auth/logout.php" style="color:white;">Logout</a>
                </aside>

                <section class="artisan-pending-content">

                    <h1>Registration Complete</h1>

                    <p>
                        Hello
                        <strong><?php echo artisanSafe($artisan['full_name']); ?></strong>,
                        your registration verification is complete.
                    </p>

                    <div class="artisan-pending-status">
                        <strong>Application Status: Awaiting Approval</strong>
                        <p>
                            The PARAMS administrator is reviewing your
                            artisan application. Your full dashboard will
                            become available after approval.
                        </p>
                    </div>

                </section>
            </div>
        </main>

        <?php
        require_once __DIR__ . '/../includes/footer.php';
        exit;
    }

    // --------------------------------------------------
    // FETCH ARTISAN NOTIFICATIONS
    // --------------------------------------------------

    $notificationQuery = $pdo->prepare(
        "SELECT
            id,
            notification_type,
            title,
            message,
            related_product_id,
            is_read,
            created_at
         FROM artisan_notifications
         WHERE artisan_user_id = :artisan_user_id
         ORDER BY id DESC
         LIMIT 50"
    );

    $notificationQuery->execute([
        ':artisan_user_id' => $artisan['id']
    ]);

    $notifications = $notificationQuery->fetchAll(PDO::FETCH_ASSOC);

    $unreadCount = 0;

    foreach ($notifications as $notification) {
        if ((int)$notification['is_read'] === 0) {
            $unreadCount++;
        }
    }

} catch (PDOException $e) {

    error_log("PARAMS artisan dashboard error: " . $e->getMessage());

    http_response_code(500);
    exit("Dashboard could not be loaded. Please try again later.");
}

require_once __DIR__ . '/../includes/header.php';

// Selected dashboard section
$allowedSections = [
    'dashboard',
    'profile',
    'add-product',
    'products',
    'orders',
    'notifications',
    'account'
];

$selectedSection = $_GET['section'] ?? 'dashboard';

if (!in_array($selectedSection, $allowedSections, true)) {
    $selectedSection = 'dashboard';
}
?>

<style>
/* ==========================================
   PARAMS ARTISAN DASHBOARD
========================================== */

.artisan-dashboard {
    display: flex;
    min-height: 750px;
    margin: 35px auto;
    max-width: 1450px;
    background: #FFFDF8;
    border-radius: 20px;
    overflow: hidden;
    box-shadow: 0 10px 35px rgba(50,19,79,.12);
    border: 1px solid #f0e4ec;
}

.artisan-sidebar {
    width: 270px;
    flex-shrink: 0;
    background: linear-gradient(180deg,#32134F,#51247A);
    color: #FFFDF8;
    padding: 30px 18px;
    display: flex;
    flex-direction: column;
}

.artisan-brand {
    font-family: 'Cinzel',serif;
    font-size: 27px;
    font-weight: bold;
    text-align: center;
    color: #FFFDF8;
    letter-spacing: 2px;
    margin-bottom: 8px;
}

.artisan-brand span {
    color: #D4AF37;
}

.artisan-sidebar-subtitle {
    text-align: center;
    font-size: 12px;
    color: #e8d9ef;
    margin-bottom: 35px;
    letter-spacing: 1px;
}

.artisan-menu-heading {
    color: #D4AF37;
    font-size: 11px;
    font-weight: bold;
    letter-spacing: 1.5px;
    margin: 15px 12px;
    text-transform: uppercase;
}

.artisan-menu {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.artisan-menu button {
    width: 100%;
    padding: 14px 15px;
    background: transparent;
    border: 1px solid transparent;
    color: #f5eefa;
    text-align: left;
    font-family: 'Poppins',sans-serif;
    font-size: 14px;
    border-radius: 10px;
    cursor: pointer;
    transition: .25s ease;
}

.artisan-menu button:hover {
    background: rgba(255,255,255,.12);
    border-color: rgba(212,175,55,.5);
    transform: translateX(3px);
}

.artisan-menu button.active {
    background: #C2185B;
    color: #fff;
    border: 1px solid #D4AF37;
    box-shadow: 0 5px 15px rgba(0,0,0,.18);
}

.artisan-menu .menu-icon {
    display: inline-block;
    width: 27px;
    font-size: 16px;
}

.artisan-notification-count {
    float: right;
    background: #D4AF37;
    color: #32134F;
    border-radius: 20px;
    padding: 2px 7px;
    font-size: 11px;
    font-weight: bold;
}

.artisan-sidebar-bottom {
    margin-top: auto;
    padding-top: 35px;
}

.artisan-logout {
    display: block;
    text-decoration: none;
    text-align: center;
    color: #fff;
    background: rgba(194,24,91,.9);
    border: 1px solid #D4AF37;
    border-radius: 10px;
    padding: 13px;
    font-size: 14px;
    transition: .25s;
}

.artisan-logout:hover {
    background: #a5144c;
    color: #fff;
}

.artisan-main {
    flex: 1;
    min-width: 0;
    padding: 35px;
    background: #FFFDF8;
}

.artisan-topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 1px solid #f0e4ec;
}

.artisan-page-title {
    font-family: 'Playfair Display',serif;
    font-size: 29px;
    color: #32134F;
    margin: 0;
}

.artisan-topbar-label {
    color: #777078;
    font-size: 13px;
    margin-top: 5px;
}

.artisan-welcome {
    background: linear-gradient(120deg,#51247A,#32134F);
    color: #fff;
    padding: 30px;
    border-radius: 16px;
    margin-bottom: 25px;
    position: relative;
    overflow: hidden;
}

.artisan-welcome::after {
    content: "✦";
    position: absolute;
    right: 30px;
    top: 5px;
    font-size: 90px;
    color: rgba(212,175,55,.18);
}

.artisan-welcome h2 {
    color: #fff;
    font-family: 'Playfair Display',serif;
    font-size: 25px;
    margin: 0 0 10px;
}

.artisan-welcome p {
    color: #f5eefa;
    margin: 0;
    line-height: 1.7;
    max-width: 650px;
}

.artisan-panel {
    display: none;
    animation: artisanFade .3s ease;
}

.artisan-panel.active {
    display: block;
}

@keyframes artisanFade {
    from { opacity: 0; transform: translateY(8px); }
    to { opacity: 1; transform: translateY(0); }
}

.artisan-section-heading {
    font-family: 'Playfair Display',serif;
    color: #32134F;
    font-size: 23px;
    margin: 0 0 18px;
}

.artisan-card-grid {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.artisan-card {
    background: #fff;
    border: 1px solid #f0e4ec;
    border-left: 4px solid #C2185B;
    border-radius: 13px;
    padding: 22px;
    box-shadow: 0 4px 15px rgba(50,19,79,.05);
}

.artisan-card h3 {
    color: #51247A;
    font-size: 15px;
    margin: 0 0 9px;
}

.artisan-card p {
    color: #777078;
    font-size: 14px;
    margin: 0;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.artisan-profile-card {
    background: #fff;
    border: 1px solid #f0e4ec;
    border-radius: 14px;
    padding: 25px;
    margin-bottom: 22px;
}

.artisan-profile-row {
    display: grid;
    grid-template-columns: 180px 1fr;
    gap: 15px;
    padding: 13px 0;
    border-bottom: 1px solid #f3edf1;
    font-size: 14px;
}

.artisan-profile-row:last-child {
    border-bottom: none;
}

.artisan-profile-row strong {
    color: #51247A;
}

.artisan-profile-row span {
    color: #777078;
    overflow-wrap: anywhere;
}

.artisan-status {
    display: inline-block;
    background: #e8f5e9;
    color: #28753a;
    border-radius: 20px;
    padding: 5px 12px;
    font-size: 12px;
    font-weight: bold;
    text-transform: capitalize;
}

.artisan-action-box {
    background: #FCEBF2;
    border: 1px solid #f1d3e1;
    padding: 25px;
    border-radius: 14px;
    margin-top: 20px;
}

.artisan-action-box h3 {
    color: #51247A;
    font-family: 'Playfair Display',serif;
    margin-top: 0;
}

.artisan-action-box p {
    color: #777078;
    font-size: 14px;
    line-height: 1.7;
}

.artisan-action-button {
    display: inline-block;
    padding: 12px 22px;
    background: #C2185B;
    color: #fff !important;
    text-decoration: none;
    border-radius: 8px;
    font-size: 14px;
    margin-top: 8px;
    transition: .25s;
}

.artisan-action-button:hover {
    background: #a5144c;
    transform: translateY(-2px);
}

.artisan-empty {
    text-align: center;
    background: #fff;
    border: 1px dashed #d9c5d5;
    border-radius: 14px;
    padding: 35px 20px;
}

.artisan-empty .empty-icon {
    font-size: 38px;
    margin-bottom: 12px;
}

.artisan-empty h3 {
    color: #51247A;
    font-family: 'Playfair Display',serif;
}

.artisan-empty p {
    color: #777078;
    font-size: 14px;
    line-height: 1.7;
}

/* NOTIFICATIONS */

.artisan-notification {
    background: #fff;
    border: 1px solid #f0e4ec;
    border-left: 4px solid #D4AF37;
    border-radius: 12px;
    padding: 22px;
    margin-bottom: 16px;
    box-shadow: 0 4px 15px rgba(50,19,79,.04);
}

.artisan-notification.unread {
    border-left-color: #C2185B;
    background: #fffafd;
}

.artisan-notification h3 {
    color: #51247A;
    margin: 0 0 8px;
    font-size: 16px;
}

.artisan-notification p {
    color: #777078;
    font-size: 14px;
    line-height: 1.8;
    white-space: normal;
    overflow-wrap: anywhere;
}

.artisan-notification-meta {
    color: #999;
    font-size: 12px;
    margin-top: 10px;
}

.artisan-read-button {
    border: 0;
    background: #51247A;
    color: #fff;
    border-radius: 7px;
    padding: 9px 14px;
    margin-top: 12px;
    cursor: pointer;
    font-family: 'Poppins',sans-serif;
    font-size: 12px;
}

.artisan-read-button:hover {
    background: #C2185B;
}

.artisan-unread-label {
    display: inline-block;
    background: #FCEBF2;
    color: #C2185B;
    border-radius: 20px;
    padding: 4px 10px;
    font-size: 11px;
    font-weight: bold;
    margin-bottom: 10px;
}

/* RESPONSIVE */

@media(max-width:850px) {
    .artisan-dashboard {
        flex-direction: column;
        margin: 15px;
    }

    .artisan-sidebar {
        width: auto;
        padding: 22px 15px;
    }

    .artisan-sidebar-bottom {
        margin-top: 20px;
        padding-top: 10px;
    }

    .artisan-main {
        padding: 23px 18px;
    }
}

@media(max-width:550px) {
    .artisan-card-grid {
        grid-template-columns: 1fr;
    }

    .artisan-profile-row {
        grid-template-columns: 1fr;
        gap: 5px;
    }

    .artisan-page-title {
        font-size: 24px;
    }

    .artisan-welcome {
        padding: 23px 18px;
    }
}
</style>

<main class="section">

    <div class="artisan-dashboard">

        <!-- SIDEBAR -->
        <aside class="artisan-sidebar">

            <div class="artisan-brand">
                PARAMS<span>.</span>
            </div>

            <div class="artisan-sidebar-subtitle">
                ARTISAN WORKSPACE
            </div>

            <div class="artisan-menu-heading">
                Main Menu
            </div>

            <nav class="artisan-menu">

                <button type="button"
                        data-panel="dashboard"
                        data-title="Artisan Dashboard">
                    <span class="menu-icon">⌂</span>
                    Dashboard
                </button>

                <button type="button"
                        data-panel="profile"
                        data-title="My Profile">
                    <span class="menu-icon">♙</span>
                    My Profile
                </button>

                <button type="button"
                        data-panel="add-product"
                        data-title="Add Product">
                    <span class="menu-icon">✚</span>
                    Add Product
                </button>

                <button type="button"
                        data-panel="products"
                        data-title="My Products">
                    <span class="menu-icon">◇</span>
                    My Products
                </button>

                <button type="button"
                        data-panel="orders"
                        data-title="Orders">
                    <span class="menu-icon">▤</span>
                    Orders
                </button>

                <button type="button"
                        data-panel="notifications"
                        data-title="Notifications">
                    <span class="menu-icon">♢</span>
                    Notifications

                    <?php if ($unreadCount > 0): ?>
                        <span class="artisan-notification-count">
                            <?php echo (int)$unreadCount; ?>
                        </span>
                    <?php endif; ?>
                </button>

                <button type="button"
                        data-panel="account"
                        data-title="Account & Verification">
                    <span class="menu-icon">✓</span>
                    Account & Verification
                </button>

            </nav>

            <div class="artisan-sidebar-bottom">
                <a href="../auth/logout.php" class="artisan-logout">
                    ⇥ &nbsp; Logout
                </a>
            </div>

        </aside>

        <!-- MAIN CONTENT -->
        <section class="artisan-main">

            <div class="artisan-topbar">
                <div>
                    <h1 class="artisan-page-title" id="artisanPageTitle">
                        Artisan Dashboard
                    </h1>

                    <p class="artisan-topbar-label">
                        PARAMS — Your creative business space
                    </p>
                </div>
            </div>

            <!-- DASHBOARD -->
            <div class="artisan-panel" id="panel-dashboard">

                <div class="artisan-welcome">
                    <h2>
                        Welcome back,
                        <?php echo artisanSafe($artisan['full_name']); ?>!
                    </h2>

                    <p>
                        Your creativity makes a difference.
                        Manage your handmade products and grow your
                        business with the PARAMS marketplace.
                    </p>
                </div>

                <h2 class="artisan-section-heading">
                    Your Business Overview
                </h2>

                <div class="artisan-card-grid">

                    <div class="artisan-card">
                        <h3>Business Name</h3>
                        <p><?php echo artisanSafe($artisan['business_name']); ?></p>
                    </div>

                    <div class="artisan-card">
                        <h3>Craft Category</h3>
                        <p><?php echo artisanSafe($artisan['craft_category'] ?: 'Not specified'); ?></p>
                    </div>

                    <div class="artisan-card">
                        <h3>Business Location</h3>
                        <p><?php echo artisanSafe($artisan['location'] ?: 'Not specified'); ?></p>
                    </div>

                    <div class="artisan-card">
                        <h3>Experience</h3>
                        <p><?php echo (int)$artisan['years_experience']; ?> years</p>
                    </div>

                </div>

                <div class="artisan-action-box">
                    <h3>Ready to showcase your craftsmanship?</h3>

                    <p>
                        Add your handmade products to the PARAMS
                        marketplace and let customers discover your work.
                    </p>

                    <a href="add-product.php" class="artisan-action-button">
                        + Add New Product
                    </a>
                </div>

            </div>

            <!-- PROFILE -->
            <div class="artisan-panel" id="panel-profile">

                <h2 class="artisan-section-heading">
                    My Artisan Profile
                </h2>

                <div class="artisan-profile-card">

                    <div class="artisan-profile-row">
                        <strong>Full Name</strong>
                        <span><?php echo artisanSafe($artisan['full_name']); ?></span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Email Address</strong>
                        <span><?php echo artisanSafe($artisan['email']); ?></span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Business Name</strong>
                        <span><?php echo artisanSafe($artisan['business_name']); ?></span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Craft Category</strong>
                        <span><?php echo artisanSafe($artisan['craft_category'] ?: 'Not specified'); ?></span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Location</strong>
                        <span><?php echo artisanSafe($artisan['location'] ?: 'Not specified'); ?></span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Years of Experience</strong>
                        <span><?php echo (int)$artisan['years_experience']; ?> years</span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Biography</strong>
                        <span><?php echo nl2br(artisanSafe($artisan['biography'] ?: 'No biography added yet.')); ?></span>
                    </div>

                </div>

                <div class="artisan-action-box">
                    <h3>Your Artisan Identity</h3>
                    <p>
                        Your profile introduces your business and
                        craftsmanship to customers visiting PARAMS.
                    </p>
                </div>

            </div>

            <!-- ADD PRODUCT -->
            <div class="artisan-panel" id="panel-add-product">

                <h2 class="artisan-section-heading">
                    Add a New Product
                </h2>

                <div class="artisan-action-box">
                    <h3>Showcase Your Handmade Creation</h3>

                    <p>
                        Add product details, descriptions, prices and
                        product images to present your craft in the
                        PARAMS marketplace.
                    </p>

                    <a href="add-product.php" class="artisan-action-button">
                        + Continue to Add Product
                    </a>
                </div>

            </div>

            <!-- MY PRODUCTS -->
            <div class="artisan-panel" id="panel-products">

                <h2 class="artisan-section-heading">
                    My Products
                </h2>

                <div class="artisan-empty">
                    <div class="empty-icon">◇</div>

                    <h3>Manage Your Handmade Products</h3>

                    <p>
                        Your product management section will display
                        the products you add to PARAMS.
                    </p>

                    <a href="add-product.php" class="artisan-action-button">
                        + Add Your First Product
                    </a>
                </div>

            </div>

            <!-- ORDERS -->
            <div class="artisan-panel" id="panel-orders">

                <h2 class="artisan-section-heading">
                    Customer Orders
                </h2>

                <div class="artisan-empty">
                    <div class="empty-icon">▤</div>

                    <h3>Order Management</h3>

                    <p>
                        Your customer orders and order details will
                        appear in this section when order management
                        is connected.
                    </p>
                </div>

            </div>

            <!-- NOTIFICATIONS -->
            <div class="artisan-panel" id="panel-notifications">

                <h2 class="artisan-section-heading">
                    Your Notifications
                </h2>

                <p style="color:#777078;line-height:1.7;margin-bottom:20px;">
                    Important updates from the PARAMS administrator
                    about your artisan account and submitted products.
                </p>

                <?php if (empty($notifications)): ?>

                    <div class="artisan-empty">
                        <div class="empty-icon">♢</div>
                        <h3>No Notifications Yet</h3>
                        <p>
                            You will see administrator updates and
                            product review notifications here.
                        </p>
                    </div>

                <?php else: ?>

                    <?php foreach ($notifications as $notification): ?>

                        <div class="artisan-notification <?php echo ((int)$notification['is_read'] === 0) ? 'unread' : ''; ?>">

                            <?php if ((int)$notification['is_read'] === 0): ?>
                                <span class="artisan-unread-label">
                                    NEW
                                </span>
                            <?php endif; ?>

                            <h3>
                                <?php echo artisanSafe($notification['title']); ?>
                            </h3>

                            <p>
                                <?php
                                echo nl2br(
                                    artisanSafe($notification['message'])
                                );
                                ?>
                            </p>

                            <?php if (!empty($notification['related_product_id'])): ?>
                                <p>
                                    <strong>Related Product ID:</strong>
                                    <?php echo (int)$notification['related_product_id']; ?>
                                </p>
                            <?php endif; ?>

                            <div class="artisan-notification-meta">
                                <?php echo artisanSafe($notification['created_at']); ?>
                            </div>

                            <?php if ((int)$notification['is_read'] === 0): ?>

                                <form method="POST" action="dashboard.php?section=notifications">

                                    <input
                                        type="hidden"
                                        name="csrf_token"
                                        value="<?php echo artisanSafe($csrfToken); ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="action"
                                        value="mark_notification_read"
                                    >

                                    <input
                                        type="hidden"
                                        name="notification_id"
                                        value="<?php echo (int)$notification['id']; ?>"
                                    >

                                    <button type="submit" class="artisan-read-button">
                                        Mark as Read
                                    </button>

                                </form>

                            <?php else: ?>

                                <div class="artisan-notification-meta">
                                    Read
                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                <?php endif; ?>

            </div>

            <!-- ACCOUNT -->
            <div class="artisan-panel" id="panel-account">

                <h2 class="artisan-section-heading">
                    Account & Verification
                </h2>

                <div class="artisan-profile-card">

                    <div class="artisan-profile-row">
                        <strong>Account Status</strong>
                        <span>
                            <span class="artisan-status">
                                <?php echo artisanSafe($artisan['status']); ?>
                            </span>
                        </span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Admin Approval</strong>
                        <span>
                            <span class="artisan-status">
                                <?php echo artisanSafe($artisan['approval_status']); ?>
                            </span>
                        </span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Account Role</strong>
                        <span>Artisan</span>
                    </div>

                    <div class="artisan-profile-row">
                        <strong>Registered Email</strong>
                        <span><?php echo artisanSafe($artisan['email']); ?></span>
                    </div>

                </div>

                <div class="artisan-action-box">
                    <h3>PARAMS Artisan Account</h3>

                    <p>
                        Your artisan account is active and has been
                        approved by the PARAMS administrator.
                    </p>
                </div>

                <?php if ($adminEmail !== ''): ?>
                    <div class="artisan-action-box">
                        <h3>Need Assistance?</h3>
                        <p>
                            Contact the PARAMS administrator if you
                            need help with your artisan account.
                        </p>

                        <a
                            href="mailto:<?php echo artisanSafe($adminEmail); ?>?subject=<?php echo rawurlencode('PARAMS Artisan Account Support'); ?>"
                            class="artisan-action-button"
                        >
                            Contact Administrator
                        </a>
                    </div>
                <?php endif; ?>

            </div>

        </section>

    </div>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuButtons = document.querySelectorAll(
        '.artisan-menu button[data-panel]'
    );

    const panels = document.querySelectorAll('.artisan-panel');

    const pageTitle = document.getElementById('artisanPageTitle');

    function showPanel(panelName) {

        menuButtons.forEach(function (button) {

            button.classList.toggle(
                'active',
                button.dataset.panel === panelName
            );

        });

        panels.forEach(function (panel) {
            panel.classList.remove('active');
        });

        const selectedPanel = document.getElementById(
            'panel-' + panelName
        );

        if (selectedPanel) {
            selectedPanel.classList.add('active');
        }

        const selectedButton = document.querySelector(
            '.artisan-menu button[data-panel="' + panelName + '"]'
        );

        if (selectedButton && pageTitle) {
            pageTitle.textContent = selectedButton.dataset.title;
        }
    }

    menuButtons.forEach(function (button) {

        button.addEventListener('click', function () {
            showPanel(button.dataset.panel);
        });

    });

    // Open the section requested by the URL
    const requestedSection = <?php echo json_encode($selectedSection); ?>;

    showPanel(requestedSection);

});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
