<?php require_once __DIR__ . '/includes/header.php'; ?>

<style>
.contact-page { max-width: 900px; margin: 0 auto; }
.contact-page h1 { margin-bottom: 12px; color: var(--deep-purple); font-family: 'Playfair Display', serif; text-align: center; font-size: 38px; }
.contact-intro { margin: 0 auto 30px; color: var(--text-muted); text-align: center; }
.contact-card { padding: 38px; border: 1px solid #f0e4ed; border-radius: 14px; background: #fff; box-shadow: 0 8px 25px rgba(50,19,79,.07); text-align: center; }
.contact-card p { color: var(--text-dark); line-height: 1.85; }
.contact-email { display: inline-block; margin: 18px 0; color: var(--deep-purple); font-size: 20px; font-weight: 700; text-decoration: underline; text-underline-offset: 4px; overflow-wrap: anywhere; }
.contact-email:hover { color: var(--royal-pink); }
@media(max-width:600px) { .contact-card { padding: 24px; } .contact-page h1 { font-size: 30px; } .contact-email { font-size: 17px; } }
</style>

<main class="section contact-page">
    <p class="hero-tagline section-eyebrow">WE’RE HERE TO HELP</p>
    <h1>Contact Us</h1>
    <p class="contact-intro">Questions, feedback, or need a hand? Get in touch.</p>

    <section class="contact-card" aria-labelledby="contact-message-title">
        <h2 id="contact-message-title" style="color:var(--royal-purple); font-family:'Playfair Display',serif;">Send Us a Message</h2>
        <p style="margin-top:14px;">Questions about this student demo, need help exploring the site, or want to share feedback? I’d be glad to hear from you. For enquiries, help, feedback, or support, email params7site@gmail.com. Please mention the page or feature you’re asking about so I can understand your message. PARAMS is a demo project, so replies may take time.</p>
        <a class="contact-email" href="https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=params7site%40gmail.com" target="_blank" rel="noopener noreferrer">params7site@gmail.com</a>
        <p>Click the email address to open a Gmail compose window.</p>
    </section>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
