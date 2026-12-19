<?php

declare(strict_types=1);

namespace Rashev\Mail;

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use Rashev\SystemLog\Logger;

/**
 * Thin site wrapper around PHPMailer for transactional e-mail
 * (verification links, password reset, order notifications).
 *
 * SMTP settings come from the constants defined in settings17/mail_config.php
 * (SMTP_HOST, SMTP_PORT, SMTP_SECURE, SMTP_USER, SMTP_PASS,
 * MAIL_FROM_EMAIL, MAIL_FROM_NAME).
 *
 * send_CC() never throws: failures are written to the file log and reported
 * as false, so a mail-server outage never breaks the calling page.
 *
 *     $mailer = new Mailer_CC(new Logger(LOG_FILE_PATH, TRUSTED_PROXIES));
 *     $ok = $mailer->send_CC($email, '', 'Subject', $html, $text);
 */
final class Mailer_CC
{
    /** SMTP connect/read timeout in seconds — keeps the page responsive if the server hangs. */
    private const SMTP_TIMEOUT = 10;

    private const REQUIRED_CONSTANTS = [
        'SMTP_HOST', 'SMTP_PORT', 'SMTP_SECURE', 'SMTP_USER', 'SMTP_PASS',
        'MAIL_FROM_EMAIL', 'MAIL_FROM_NAME',
    ];

    public function __construct(private Logger $logger)
    {
    }

    /**
     * Sends one e-mail with an HTML body and a plain-text alternative.
     *
     * @param string $toEmail  Recipient address
     * @param string $toName   Recipient name ('' if unknown)
     * @param string $subject  Subject line (UTF-8)
     * @param string $htmlBody HTML body (UTF-8); caller must escape any user data
     * @param string $textBody Plain-text alternative (UTF-8)
     * @return bool True if the SMTP server accepted the message
     */
    public function send_CC(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        $missing = array_filter(self::REQUIRED_CONSTANTS, static fn(string $c): bool => !defined($c));
        if ($missing !== []) {
            $this->logger->error('Mailer_CC: mail is not configured, missing: ' . implode(', ', $missing));
            return false;
        }

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->Port       = (int) SMTP_PORT;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = SMTP_SECURE === 'tls'
                ? PHPMailer::ENCRYPTION_STARTTLS
                : PHPMailer::ENCRYPTION_SMTPS;
            $mail->Timeout    = self::SMTP_TIMEOUT;
            $mail->SMTPDebug  = SMTP::DEBUG_OFF; // never echo SMTP dialogue into the page

            $mail->CharSet  = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_BASE64;

            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress($toEmail, $toName);

            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody;

            $mail->send();

            return true;
        } catch (MailerException $e) {
            // ErrorInfo holds the SMTP-level reason; the recipient is logged for support/debugging
            $this->logger->error(
                'Mailer_CC: sending "' . $subject . '" to ' . $toEmail . ' failed: ' . $mail->ErrorInfo
            );

            return false;
        }
    }
}
