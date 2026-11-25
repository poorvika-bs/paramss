<?php require_once __DIR__ . '/includes/header.php'; ?>

<style>
.about-page { max-width: 960px; margin: 0 auto; }
.about-page h1,
.about-page h2 { color: var(--deep-purple); font-family: 'Playfair Display', serif; }
.about-page h1 { margin-bottom: 12px; text-align: center; font-size: 38px; }
.about-page .about-intro { margin: 0 auto 35px; color: var(--text-muted); text-align: center; }
.about-page-content { padding: 35px; border: 1px solid #f0e4ed; border-radius: 14px; background: #fff; box-shadow: 0 8px 25px rgba(50,19,79,.07); }
.about-page-content h2 { margin: 24px 0 8px; font-size: 22px; }
.about-page-content h2:first-child { margin-top: 0; }
.about-page-content p { margin-bottom: 14px; color: var(--text-dark); line-height: 1.85; }
.about-page-action { margin-top: 25px; text-align: center; }
@media(max-width:600px) { .about-page-content { padding: 22px; } .about-page h1 { font-size: 30px; } }
</style>

<main class="section about-page">
    <p class="hero-tagline section-eyebrow">OUR STORY</p>
    <h1>About PARAMS</h1>
    <p class="about-intro">A student project celebrating the creativity behind Indian handicrafts.</p>

    <div class="about-page-content">
        <h2>A Student-Built Demo</h2>
        <p>PARAMS is a student-built website created as a demonstration project. I’m a student who wanted to explore how a simple online marketplace could introduce visitors to Indian handicrafts and the people who make them. This project is for learning and presentation purposes; it is not a fully operating commercial marketplace.</p>

        <h2>What You Can Explore</h2>
        <p>Through PARAMS, visitors can browse craft categories, view example collections, explore product listings, and learn about customer and artisan account flows. The sample products and prices shown in the demo are illustrative. They are included to demonstrate how a marketplace might organize products and present a collection. Availability, artisan details, and other listing information may also be sample content.</p>

        <h2>What I’m Learning</h2>
        <p>The website brings together several parts of web development, including page layout, responsive styling, PHP, database-driven listings, registration, email verification, login sessions, and cart interactions. Building these features has helped me practice connecting the visual design of a website with the code and data behind it.</p>

        <h2>Inspired by Craft Traditions</h2>
        <p>PARAMS is inspired by the variety and creativity found in traditional Indian crafts. The design uses a warm palette and decorative typography to create a welcoming place to explore pottery, textiles, paintings, jewellery, wooden crafts, and home décor. The site is a work in progress, and this demonstration does not claim to represent every artisan or craft tradition.</p>

        <div class="about-page-action">
            <a class="btn btn-primary" href="index.php#categories">Explore the Collections</a>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
