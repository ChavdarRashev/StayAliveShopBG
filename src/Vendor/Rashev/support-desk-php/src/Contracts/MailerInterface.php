<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Contracts;

/**
 * E-mail transport used by the package. The host project implements it
 * (for example by wrapping its own mailer), so the package has no mail
 * library of its own.
 */
interface MailerInterface
{
    /**
     * Sends one e-mail. Must not throw: report a failure by returning false.
     *
     * @param string $htmlBody HTML body; the package has already escaped all user data
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool;
}
