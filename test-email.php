<?php

// Allow testing only from this computer
$allowedHosts = ['127.0.0.1', '::1'];

if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', $allowedHosts, true)) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/vendor/autoload.php';

$mailConfig = require __DIR__ . '/config/mail.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$mail = new PHPMailer(true);

try {
    $mail->isSMTP();
    $mail->Host       = $mailConfig['host'];
    $mail->SMTPAuth   = true;
    $mail->Username   = $mailConfig['username'];
    $mail->Password   = $mailConfig['password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = $mailConfig['port'];

    $mail->setFrom(
        $mailConfig['from_email'],
        $mailConfig['from_name']
    );

    // Send a test email to your own Gmail account
    $mail->addAddress($mailConfig['username']);

    $mail->isHTML(true);
    $mail->Subject = 'PARAMS SMTP Test';
    $mail->Body = '
        <h2>PARAMS Email Test Successful!</h2>
        <p>Your Gmail SMTP connection is working.</p>
        <p>We are preparing email OTP verification.</p>
    ';

    $mail->send();

    echo 'SUCCESS: Test email sent. Check your Gmail inbox.';

} catch (Exception $e) {
    error_log('PARAMS SMTP test failed: ' . $mail->ErrorInfo);
    http_response_code(500);
    echo 'Email could not be sent. Please check the SMTP configuration and server logs.';
}