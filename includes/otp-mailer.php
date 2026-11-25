<?php

use PHPMailer\PHPMailer\PHPMailer;

function sendRegistrationOtpEmail(string $email, string $name, string $otp, string $role): void
{
    require_once __DIR__ . '/../vendor/autoload.php';
    $mailConfig = require __DIR__ . '/../config/mail.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $mailConfig['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $mailConfig['username'];
        $mail->Password = $mailConfig['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) $mailConfig['port'];
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name']);
        $mail->addAddress($email, $name);
        $mail->isHTML(true);
        $mail->Subject = 'Verify your PARAMS ' . ucfirst($role) . ' account';
        $mail->Body = '<p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>Your PARAMS registration verification code is:</p>'
            . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px">' . $otp . '</p>'
            . '<p>This code expires in 10 minutes. If you did not request this, you can ignore this email.</p>';
        $mail->AltBody = "Hello {$name}, your PARAMS verification code is {$otp}. It expires in 10 minutes.";
        $mail->send();
    } catch (Throwable $e) {
        error_log('PARAMS OTP email delivery error: ' . $mail->ErrorInfo . ' ' . $e->getMessage());
        throw new RuntimeException('The verification email could not be sent. Please check your email address and try again.');
    }
}

function sendPasswordResetOtpEmail(string $email, string $name, string $otp, string $role): void
{
    require_once __DIR__ . '/../vendor/autoload.php';
    $mailConfig = require __DIR__ . '/../config/mail.php';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = $mailConfig['host'];
        $mail->SMTPAuth = true;
        $mail->Username = $mailConfig['username'];
        $mail->Password = $mailConfig['password'];
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = (int) $mailConfig['port'];
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($mailConfig['from_email'], $mailConfig['from_name']);
        $mail->addAddress($email, $name);
        $mail->isHTML(true);
        $mail->Subject = 'Reset your PARAMS ' . ucfirst($role) . ' password';
        $mail->Body = '<p>Hello ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ',</p>'
            . '<p>Use this code to reset your PARAMS ' . htmlspecialchars($role, ENT_QUOTES, 'UTF-8') . ' password:</p>'
            . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px">' . $otp . '</p>'
            . '<p>This code expires in 10 minutes. If you did not request a password reset, ignore this email.</p>';
        $mail->AltBody = "Hello {$name}, your PARAMS password reset code is {$otp}. It expires in 10 minutes.";
        $mail->send();
    } catch (Throwable $e) {
        error_log('PARAMS password reset email delivery error: ' . $mail->ErrorInfo . ' ' . $e->getMessage());
        throw new RuntimeException('The password reset email could not be sent. Please try again.');
    }
}
