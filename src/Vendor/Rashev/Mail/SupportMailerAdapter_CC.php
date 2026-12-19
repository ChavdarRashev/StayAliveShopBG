<?php

declare(strict_types=1);

namespace Rashev\Mail;

use Rashev\SupportDesk\Contracts\MailerInterface;

/**
 * Adapter between the shop mailer (Mailer_CC) and the support-desk-php package.
 *
 * WHY AN ADAPTER (Adapter design pattern)
 * ---------------------------------------
 * Two parts of the system were written independently and do not fit together:
 *
 *  - the package (support-desk-php) needs an object with a method send(), described by
 *    the interface MailerInterface. The package must not know any concrete mailer, because
 *    it is meant to be reused in other projects that send mail in a different way;
 *  - the shop has its own mailer, Mailer_CC, whose method is called send_CC().
 *
 * Neither side should be changed to suit the other: the package must stay free of shop
 * classes, and Mailer_CC is used by other features too (registration, orders). The Adapter
 * pattern solves exactly this: a small class implements the interface that the first
 * part expects and translates every call into the call that the second part understands.
 * It contains no mail logic of its own.
 *
 *     $adapter = new SupportMailerAdapter_CC(new Mailer_CC($logger));
 *     $notifier = new TicketNotifier_CC($adapter, $siteBaseUrls, SUPPORT_TOKEN_SECRET);
 */
final class SupportMailerAdapter_CC implements MailerInterface
{
    public function __construct(private Mailer_CC $mailer)
    {
    }

    /**
     * Forwards the message to Mailer_CC::send_CC(). Like Mailer_CC it never throws:
     * a failure is logged by the mailer and reported as false.
     */
    public function send(
        string $toEmail,
        string $toName,
        string $subject,
        string $htmlBody,
        string $textBody
    ): bool {
        return $this->mailer->send_CC($toEmail, $toName, $subject, $htmlBody, $textBody);
    }
}
