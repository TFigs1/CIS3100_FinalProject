<?php

require __DIR__ . '/PHPMailer/Exception.php';
require __DIR__ . '/PHPMailer/PHPMailer.php';
require __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendSystemMail($toEmail, $toName, $subject, $htmlBody)
{
    $smtpHost = getenv('SMTP_HOST') ?: 'sandbox.smtp.mailtrap.io';
    $smtpPort = getenv('SMTP_PORT') ?: 2525;
    $smtpUser = getenv('SMTP_USER') ?: '';
    $smtpPass = getenv('SMTP_PASSWORD') ?: '';

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();

        $mail->Host = $smtpHost;
        $localTestMail = getenv('ENV_MODE') === 'local' && $smtpHost === 'mailpit';
        $mail->SMTPAuth = !$localTestMail;
        $mail->Username = $smtpUser;
        $mail->Password = $smtpPass;
        $mail->Port = (int)$smtpPort;

        // Gmail port 465 uses implicit TLS
        if ($localTestMail) {
            $mail->SMTPAutoTLS = false;
            $mail->SMTPSecure = '';
        } elseif ((int)$smtpPort === 465) {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        }

        $mail->setFrom(
            $smtpUser ?: 'noreply@dockerlab.local',
            'StudioVault'
        );

        $mail->addAddress($toEmail, $toName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;

        $mail->send();

        return true;

    } catch (Exception $e) {

        error_log(
            "PHPMailer Error: " . $mail->ErrorInfo
        );

        return false;
    }
}
?>
