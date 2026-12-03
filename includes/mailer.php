<?php
// ============================================
// Mailer wrapper
// Sends an email via PHPMailer and logs the
// attempt (sent/failed) to email_logs.
// ============================================

require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Send an email and log the result.
 *
 * @param PDO    $pdo         Database connection
 * @param string $to          Recipient email
 * @param string $subject     Email subject
 * @param string $html_body   HTML email body
 * @param string $email_type  One of: client_confirmation, admin_notification, status_update, vendor_approval
 * @param int|null $request_id  Related quote_requests.id, if any
 * @param int|null $vendor_id   Related vendors.id, if any
 * @return bool  true if sent, false if failed
 */
function send_tracked_email(PDO $pdo, string $to, string $subject, string $html_body,
                             string $email_type, ?int $request_id = null, ?int $vendor_id = null): bool
{
    $config = require __DIR__ . '/../config/mail_config.php';

    $mail = new PHPMailer(true);
    $sent = false;
    $error_message = null;

    try {
        $mail->isSMTP();
        $mail->Host       = $config['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $config['smtp_user'];
        $mail->Password   = $config['smtp_pass'];
        // Port 465 = implicit SSL (needed on InfinityFree); 587 = STARTTLS (works on localhost)
        $mail->Port       = (int)$config['smtp_port'];
        $mail->SMTPSecure = ($mail->Port === 465)
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Timeout    = 15;   // never hang the request page if the mail server is slow

        $mail->setFrom($config['from_email'], $config['from_name']);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $html_body;
        $mail->AltBody  = strip_tags($html_body);

        $mail->send();
        $sent = true;
    } catch (Exception $e) {
        $sent = false;
        $error_message = $mail->ErrorInfo;
    }

    // Log the attempt regardless of outcome
    $stmt = $pdo->prepare(
        "INSERT INTO email_logs (request_id, vendor_id, email_type, sent_to, status, error_message)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $request_id,
        $vendor_id,
        $email_type,
        $to,
        $sent ? 'sent' : 'failed',
        $error_message,
    ]);

    return $sent;
}
