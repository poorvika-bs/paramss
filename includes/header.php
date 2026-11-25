
<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isLoggedIn = !empty($_SESSION['user_id']);
$userRole = $_SESSION['role'] ?? '';
$userName = $_SESSION['full_name'] ?? 'My Account';

$dashboardLinks = [
    'customer' => '/PARAMS/customer/dashboard.php',
    'artisan'  => '/PARAMS/artisan/dashboard.php',
    'admin'    => '/PARAMS/admin/dashboard.php'
];

$dashboardUrl = $dashboardLinks[$userRole] ?? '/PARAMS/index.php';
$currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$currentPage = basename($currentScript);
$isDashboardPage = preg_match('#/(customer|artisan|admin)/dashboard\.php$#', $currentScript) === 1;
$isHomePage = $currentPage === 'index.php';
$hasSideNavigation = !$isDashboardPage;

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="PARAMS - Discover authentic Indian handicrafts and support talented artisans.">

    <title>PARAMS - Where Tradition Meets Art</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700&family=Playfair+Display:wght@500;600;700&family=Poppins:wght@300;400;500;600;700&display=swap"
          rel="stylesheet">

    <link rel="stylesheet" href="/PARAMS/css/style.css">

    <?php if ($hasSideNavigation): ?>
    <style>
        body.home-page { padding-left: 76px; transition: padding-left .25s ease; }
        body.home-page.home-nav-open { padding-left: 260px; }
        .home-sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            z-index: 1100;
            display: flex;
            flex-direction: column;
            align-items: stretch;
            justify-content: flex-start;
            width: 76px;
            min-height: 100vh;
            padding: 18px 10px;
            overflow-y: auto;
            background: linear-gradient(165deg, var(--deep-purple), var(--royal-purple));
            box-shadow: 8px 0 28px rgba(50, 19, 79, .18);
        }
        .home-sidebar.is-open { width: 260px; padding: 32px 18px 24px; }
        .home-menu-toggle {
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            gap: 6px;
            width: 48px;
            height: 48px;
            margin: 0 auto 20px;
            padding: 10px;
            border: 1px solid rgba(212, 175, 55, .65);
            border-radius: 10px;
            background: rgba(255, 255, 255, .08);
            cursor: pointer;
            transition: background .2s ease, border-color .2s ease;
        }
        .home-menu-toggle:hover,
        .home-menu-toggle:focus-visible { border-color: var(--gold); background: var(--royal-pink); }
        .home-menu-toggle span:not(.sr-only) {
            display: block;
            width: 23px;
            height: 2px;
            border-radius: 2px;
            background: var(--elegant-white);
        }
        .home-sidebar.is-open .home-menu-toggle { margin: 0 0 22px; }
        .home-sidebar:not(.is-open) .logo,
        .home-sidebar:not(.is-open) nav { display: none; }
        .home-sidebar.is-open .logo { display: block; }
        .home-sidebar .logo {
            display: block;
            margin: 0 10px 35px;
            color: #FFE082;
            font-size: 27px;
            text-shadow: 0 0 12px rgba(255, 224, 130, .35);
            animation: params-logo-shine 2.4s ease-in-out infinite;
        }
        .home-sidebar .logo span { color: #FFE082; animation: params-logo-shine 2.4s ease-in-out infinite; }
        @keyframes params-logo-shine {
            0%, 100% { color: #FFE082; text-shadow: 0 0 6px rgba(255, 224, 130, .35); }
            50% { color: #FFF8CC; text-shadow: 0 0 10px rgba(255, 248, 204, .95), 0 0 20px rgba(212, 175, 55, .8); }
        }
        @media (prefers-reduced-motion: reduce) {
            .home-sidebar .logo,
            .home-sidebar .logo span { animation: none; }
        }
        .home-sidebar nav { width: 100%; }
        .home-sidebar .nav-links {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            gap: 8px;
            width: 100%;
        }
        .home-sidebar .nav-links > li { width: 100%; }
        .home-sidebar .nav-links > li > a,
        .home-sidebar .login-menu > summary {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 4px;
            width: 100%;
            padding: 12px 14px;
            border: 1px solid transparent;
            border-radius: 9px;
            color: #f3eaf8;
            font-family: 'Playfair Display', serif;
            font-size: 16px;
            font-weight: 600;
            letter-spacing: .25px;
            transition: background .2s ease, color .2s ease, border-color .2s ease, transform .2s ease;
        }
        .home-sidebar .home-nav-emoji {
            display: block;
            font-family: 'Poppins', sans-serif;
            font-size: 20px;
            line-height: 1.1;
        }
        .home-sidebar .login-menu > summary { position: relative; }
        .home-sidebar .nav-links > li > a.active {
            border-color: rgba(212, 175, 55, .8);
            background: var(--royal-pink);
            color: #fff;
            transform: translateX(3px);
            box-shadow: 0 5px 16px rgba(0, 0, 0, .16);
        }
        .home-sidebar .nav-links > li > a:hover:not(.active),
        .home-sidebar .login-menu > summary:hover {
            border-color: transparent;
            background: transparent;
            color: #f3eaf8;
            transform: none;
            box-shadow: none;
        }
        .home-sidebar .nav-links > li > a:focus-visible,
        .home-sidebar .login-menu > summary:focus-visible {
            outline: 2px solid var(--gold);
            outline-offset: 2px;
        }
        .home-sidebar .login-menu { width: 100%; }
        .home-sidebar .login-menu > summary::after {
            content: '+';
            position: absolute;
            top: 8px;
            right: 12px;
            color: var(--gold);
            font-family: 'Poppins', sans-serif;
        }
        .home-sidebar .login-menu[open] > summary::after { content: '−'; }
        .home-sidebar .login-dropdown {
            position: static;
            display: none;
            min-width: 0;
            margin: 5px 0 3px 12px;
            border-left: 1px solid rgba(212, 175, 55, .65);
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }
        .home-sidebar .login-menu[open] .login-dropdown { display: block; }
        .home-sidebar .login-dropdown a {
            padding: 9px 12px;
            border-radius: 7px;
            color: #f3eaf8;
            font-family: 'Poppins', sans-serif;
            font-size: 12px;
        }
        .home-sidebar .login-dropdown a.current-page {
            background: rgba(255, 255, 255, .12);
            color: var(--gold);
        }
        .home-sidebar .login-dropdown a:hover:not(.current-page) {
            background: transparent;
            color: #f3eaf8;
        }
        @media (max-width: 700px) {
            body.home-page.home-nav-open { padding-left: 205px; }
            .home-sidebar.is-open { width: 205px; padding: 25px 13px 18px; }
            .home-sidebar .logo { margin: 0 8px 25px; font-size: 23px; }
            .home-sidebar .nav-links > li > a,
            .home-sidebar .login-menu > summary { padding: 11px 10px; font-size: 14px; }
            .home-sidebar .home-nav-emoji { font-size: 18px; }
        }
        @media (max-width: 440px) {
            body.home-page.home-nav-open { padding-left: 165px; }
            .home-sidebar.is-open { width: 165px; padding: 20px 9px 14px; }
            .home-sidebar .logo { margin: 0 6px 20px; font-size: 20px; letter-spacing: 2px; }
            .home-sidebar .nav-links > li > a,
            .home-sidebar .login-menu > summary { padding: 10px 8px; font-size: 12px; }
            .home-sidebar .home-nav-emoji { font-size: 17px; }
            .home-sidebar .login-dropdown { margin-left: 5px; }
            .home-sidebar .login-dropdown a { padding: 8px 7px; font-size: 10px; }
        }
    </style>
    <?php endif; ?>

</head>

<body class="<?= $hasSideNavigation ? 'home-page' : '' ?>">

<header class="navbar <?= $hasSideNavigation ? 'home-sidebar' : '' ?>">

    <?php if ($hasSideNavigation): ?>
        <button type="button" class="home-menu-toggle" aria-label="Open navigation menu" aria-expanded="false" aria-controls="homePrimaryNav">
            <span></span><span></span><span></span>
        </button>
    <?php endif; ?>

    <a href="/PARAMS/index.php" class="logo">
        PARAM<span>S</span>
    </a>

    <nav id="<?= $hasSideNavigation ? 'homePrimaryNav' : '' ?>">

        <ul class="nav-links">

            <li>
                <a class="home-nav-link" data-home-nav="home" href="/PARAMS/index.php"><span class="home-nav-emoji" aria-hidden="true">&#127968;</span><span>Home</span></a>
            </li>

            <li>
                <a class="home-nav-link" data-home-nav="categories" href="/PARAMS/index.php#categories"><span class="home-nav-emoji" aria-hidden="true">&#127912;</span><span>Categories</span></a>
            </li>

            <li>
                <a class="home-nav-link" data-home-nav="products" href="/PARAMS/index.php#products"><span class="home-nav-emoji" aria-hidden="true">&#128717;&#65039;</span><span>Explore Crafts</span></a>
            </li>

            <li>
                <a class="home-nav-link" data-home-nav="about" href="/PARAMS/about.php"><span class="home-nav-emoji" aria-hidden="true">&#128214;</span><span>About Us</span></a>
            </li>

            <li>
                <a class="home-nav-link" data-home-nav="contact" href="/PARAMS/contact.php"><span class="home-nav-emoji" aria-hidden="true">&#9993;&#65039;</span><span>Contact</span></a>
            </li>

            <?php if ($isLoggedIn): ?>

                <li>
                    <details class="login-menu">

                        <summary>
                            <span class="home-nav-emoji" aria-hidden="true">&#128100;</span>
                            <span><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></span>
                        </summary>

                        <div class="login-dropdown">

                            <a href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>">
                                My Dashboard
                            </a>

                            <?php if ($userRole === 'customer'): ?>
                                <a href="/PARAMS/customer/cart.php">
                                    My Shopping Cart
                                </a>
                            <?php endif; ?>

                            <a href="/PARAMS/auth/logout.php">
                                Logout
                            </a>

                        </div>

                    </details>
                </li>

            <?php else: ?>

                <li>
                    <details class="login-menu">

                        <summary><span class="home-nav-emoji" aria-hidden="true">&#128274;</span><span>Login</span></summary>

                        <div class="login-dropdown">

                            <a href="/PARAMS/auth/customer-login.php">Customer Login</a>

                            <a href="/PARAMS/auth/artisan-login.php">Artisan Login</a>

                            <a href="/PARAMS/auth/admin-login.php">Admin Login</a>

                        </div>

                    </details>
                </li>

                <li>
                    <details class="login-menu">

                        <summary><span class="home-nav-emoji" aria-hidden="true">&#10024;</span><span>Register</span></summary>

                        <div class="login-dropdown">

                            <a href="/PARAMS/auth/customer-register.php">Customer Registration</a>

                            <a href="/PARAMS/auth/artisan-register.php">Artisan Registration</a>

                        </div>

                    </details>
                </li>

            <?php endif; ?>

        </ul>

    </nav>

</header>

<?php if ($hasSideNavigation): ?>
<script>
(() => {
    const navLinks = document.querySelectorAll('.home-nav-link');
    const menus = document.querySelectorAll('.home-sidebar .login-menu');
    const sidebar = document.querySelector('.home-sidebar');
    const menuToggle = document.querySelector('.home-menu-toggle');
    const isHomepage = <?= $isHomePage ? 'true' : 'false' ?>;

    function setMenuOpen(isOpen) {
        sidebar.classList.toggle('is-open', isOpen);
        document.body.classList.toggle('home-nav-open', isOpen);
        menuToggle.setAttribute('aria-expanded', String(isOpen));
        menuToggle.setAttribute('aria-label', isOpen ? 'Close navigation menu' : 'Open navigation menu');
        sessionStorage.setItem('paramsHomeNavOpen', String(isOpen));
        if (isOpen) {
            selectionOverride = null;
            activate(null);
        } else {
            menus.forEach(menu => menu.removeAttribute('open'));
        }
    }

    menuToggle.addEventListener('click', () => {
        if (!sidebar.classList.contains('is-open')) setMenuOpen(true);
    });

    menuToggle.addEventListener('dblclick', event => {
        event.preventDefault();
        setMenuOpen(false);
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            setMenuOpen(false);
            menuToggle.focus();
        }
    });
    const sections = [
        { id: 'products', link: 'products' },
        { id: 'categories', link: 'categories' }
    ];
    let selectionOverride = null;

    function activate(linkName) {
        navLinks.forEach(link => {
            const selected = link.dataset.homeNav === linkName;
            link.classList.toggle('active', selected);
            if (selected) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
    }

    navLinks.forEach(link => link.addEventListener('click', () => {
        menus.forEach(menu => menu.removeAttribute('open'));
        selectionOverride = link.dataset.homeNav;
        activate(selectionOverride);
    }));

    menus.forEach(menu => menu.addEventListener('toggle', () => {
        if (!menu.open) return;
        menus.forEach(otherMenu => {
            if (otherMenu !== menu) otherMenu.removeAttribute('open');
        });
        selectionOverride = null;
        activate(null);
    }));

    function updateFromScroll() {
        if (selectionOverride !== null) {
            activate(selectionOverride);
            return;
        }
        if ([...menus].some(menu => menu.open)) return;
        let selected = 'home';
        sections.forEach(section => {
            const element = document.getElementById(section.id);
            if (element && element.getBoundingClientRect().top <= window.innerHeight * 0.45) {
                selected = section.link;
            }
        });
        activate(selected);
    }

    if (sessionStorage.getItem('paramsHomeNavOpen') === 'true') setMenuOpen(true);

    if (isHomepage) {
        if (window.location.hash === '#categories') activate('categories');
        else if (window.location.hash === '#products') activate('products');
        else activate('home');
        window.addEventListener('scroll', updateFromScroll, { passive: true });
        window.addEventListener('wheel', () => {
            selectionOverride = null;
            updateFromScroll();
        }, { passive: true });
        window.addEventListener('touchstart', () => {
            selectionOverride = null;
            updateFromScroll();
        }, { passive: true });
    } else {
        const currentNav = document.querySelector(`.home-nav-link[data-home-nav="${<?= json_encode(pathinfo($currentPage, PATHINFO_FILENAME)) ?>}"]`);
        if (currentNav) activate(currentNav.dataset.homeNav);

        const currentDropdownLink = [...document.querySelectorAll('.home-sidebar .login-dropdown a')]
            .find(link => new URL(link.href).pathname === window.location.pathname);
        if (currentDropdownLink) {
            currentDropdownLink.classList.add('current-page');
            currentDropdownLink.closest('.login-menu').open = true;
        }
    }
})();
</script>
<?php endif; ?>
