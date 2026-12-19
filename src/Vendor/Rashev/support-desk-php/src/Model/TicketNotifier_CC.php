<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use Rashev\SupportDesk\Base\AbstractTicket;
use Rashev\SupportDesk\Contracts\MailerInterface;

/**
 * Builds and sends the notification e-mails.
 *
 * - Staff: "new ticket" with the number, the site and a WMS link only. The text
 *   of the request is deliberately NOT mailed; it stays in the database.
 * - Customer: a link to the ticket (with the secret access token) after the
 *   ticket is created, after an administrator reply and after a status change.
 *   The reply text is included when there is one.
 *
 * Texts exist in English and Bulgarian; the ticket's `lang` picks one.
 */
final class TicketNotifier_CC
{
    private const TEXTS = [
        'en' => [
            'staff_subject' => 'New support ticket %s',
            'staff_line'    => 'A new support ticket %s was created on the site "%s".',
            'staff_open'    => 'Open it in the administration',
            'staff_reply_subject' => 'New customer reply on ticket %s',
            'staff_reply_line'    => 'The customer replied on ticket %s (site "%s").',
            'created_subject' => 'We received your request %s',
            'created_intro'   => 'Thank you for contacting us. Your request has number %s. We will answer as soon as possible.',
            'reply_subject'   => 'New reply to your request %s',
            'reply_intro'     => 'We have replied to your request %s:',
            'reply_status'    => 'The status is now: %s.',
            'link_subject'    => 'New link to your request %s',
            'link_intro'      => 'Here is a new link to your request %s. The previous link no longer works.',
            'status_subject'  => 'Your request %s: status changed',
            'status_intro'    => 'The status of your request %s is now: %s.',
            'link'            => 'Open your request and continue the conversation',
            'footer'          => 'Please do not reply to this e-mail. Use the link above to answer.',
            'status' => [
                AbstractTicket::STATUS_OPEN             => 'Open',
                AbstractTicket::STATUS_IN_PROGRESS      => 'In progress',
                AbstractTicket::STATUS_WAITING_CUSTOMER => 'Waiting for your reply',
                AbstractTicket::STATUS_CLOSED           => 'Closed',
            ],
        ],
        'bg' => [
            'staff_subject' => 'Ново запитване за съпорт %s',
            'staff_line'    => 'Създадено е ново запитване %s на сайта "%s".',
            'staff_open'    => 'Отворете го в администрацията',
            'created_subject' => 'Получихме вашето запитване %s',
            'created_intro'   => 'Благодарим, че се свързахте с нас. Вашето запитване е с номер %s. Ще отговорим възможно най-бързо.',
            'reply_subject'   => 'Нов отговор на запитване %s',
            'reply_intro'     => 'Отговорихме на вашето запитване %s:',
            'reply_status'    => 'Статусът вече е: %s.',
            'link_subject'    => 'Нова връзка към запитване %s',
            'link_intro'      => 'Това е нова връзка към вашето запитване %s. Предишната връзка вече не работи.',
            'status_subject'  => 'Запитване %s: променен статус',
            'status_intro'    => 'Статусът на вашето запитване %s вече е: %s.',
            'link'            => 'Отворете запитването и продължете разговора',
            'footer'          => 'Моля, не отговаряйте на този имейл. Използвайте връзката по-горе.',
            'status' => [
                AbstractTicket::STATUS_OPEN             => 'Отворено',
                AbstractTicket::STATUS_IN_PROGRESS      => 'В обработка',
                AbstractTicket::STATUS_WAITING_CUSTOMER => 'Очаква ваш отговор',
                AbstractTicket::STATUS_CLOSED           => 'Приключено',
            ],
        ],
    ];

    /**
     * @param array<string,string> $siteBaseUrls site code => base URL without trailing slash,
     *                                           e.g. ['eu' => 'https://stayaliveshop.eu']
     * @param string               $tokenSecret  secret that signs the access links (see AbstractTicket::MIN_SECRET_LENGTH)
     * @param string               $ticketPath   public ticket page, the id and token are appended
     */
    public function __construct(
        private MailerInterface $mailer,
        private array $siteBaseUrls,
        private string $tokenSecret,
        private string $ticketPath = '/support_ticket.php'
    ) {
    }

    /** Public link to the ticket for the customer, or '' when the site is unknown. */
    public function ticketUrl(AbstractTicket $ticket): string
    {
        $base = $this->siteBaseUrls[$ticket->getSite()] ?? '';
        if ($base === '') {
            return '';
        }

        return rtrim($base, '/') . $this->ticketPath
            . '?i=' . $ticket->getId() . '&t=' . $ticket->getAccessToken($this->tokenSecret);
    }

    /**
     * Short notice to the administrators (no request text).
     *
     * @param string[] $emails
     * @return int number of messages accepted by the mailer
     */
    public function notifyStaffNewTicket(AbstractTicket $ticket, array $emails, string $staffTicketUrl): int
    {
        return $this->notifyStaff(
            $ticket,
            $emails,
            $staffTicketUrl,
            self::TEXTS['en']['staff_subject'],
            self::TEXTS['en']['staff_line']
        );
    }

    /** Short notice to the administrators that the customer answered (no text). */
    public function notifyStaffCustomerReply(AbstractTicket $ticket, array $emails, string $staffTicketUrl): int
    {
        return $this->notifyStaff(
            $ticket,
            $emails,
            $staffTicketUrl,
            self::TEXTS['en']['staff_reply_subject'],
            self::TEXTS['en']['staff_reply_line']
        );
    }

    /**
     * @param string[] $emails
     */
    private function notifyStaff(
        AbstractTicket $ticket,
        array $emails,
        string $staffTicketUrl,
        string $subjectFormat,
        string $lineFormat
    ): int {
        $t = self::TEXTS['en'];
        $no = (string) $ticket->getPublicNo();
        $line = sprintf($lineFormat, $no, $ticket->getSite());
        $subject = sprintf($subjectFormat, $no);

        $html = '<p>' . self::e($line) . '</p>'
            . ($staffTicketUrl !== '' ? '<p><a href="' . self::e($staffTicketUrl) . '">' . self::e($t['staff_open']) . '</a></p>' : '');
        $text = $line . ($staffTicketUrl !== '' ? "\n" . $t['staff_open'] . ': ' . $staffTicketUrl : '');

        $sent = 0;
        foreach ($emails as $email) {
            if ($this->mailer->send($email, '', $subject, $html, $text)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Confirmation with the access link, right after the ticket is created. */
    public function notifyCustomerCreated(AbstractTicket $ticket): bool
    {
        $t = self::TEXTS[$ticket->getLang()] ?? self::TEXTS['en'];
        $no = (string) $ticket->getPublicNo();

        return $this->sendToCustomer(
            $ticket,
            sprintf($t['created_subject'], $no),
            sprintf($t['created_intro'], $no),
            null
        );
    }

    /**
     * An administrator replied: link plus the reply text. When $newStatus is given the same
     * e-mail also tells the new status (one e-mail for reply + status change).
     */
    public function notifyCustomerReply(AbstractTicket $ticket, string $replyText, ?int $newStatus = null): bool
    {
        $t = self::TEXTS[$ticket->getLang()] ?? self::TEXTS['en'];
        $no = (string) $ticket->getPublicNo();

        $intro = sprintf($t['reply_intro'], $no);
        if ($newStatus !== null && isset($t['status'][$newStatus])) {
            $intro .= ' ' . sprintf($t['reply_status'], $t['status'][$newStatus]);
        }

        return $this->sendToCustomer($ticket, sprintf($t['reply_subject'], $no), $intro, $replyText);
    }

    /** A new access link after the old ones were revoked (Ticket::revokeAccessLinks_CC()). */
    public function notifyCustomerNewLink(AbstractTicket $ticket): bool
    {
        $t = self::TEXTS[$ticket->getLang()] ?? self::TEXTS['en'];
        $no = (string) $ticket->getPublicNo();

        return $this->sendToCustomer(
            $ticket,
            sprintf($t['link_subject'], $no),
            sprintf($t['link_intro'], $no),
            null
        );
    }

    /** The status changed (for example closed). */
    public function notifyCustomerStatus(AbstractTicket $ticket): bool
    {
        $t = self::TEXTS[$ticket->getLang()] ?? self::TEXTS['en'];
        $no = (string) $ticket->getPublicNo();
        $label = $t['status'][$ticket->getStatus()] ?? '';

        return $this->sendToCustomer(
            $ticket,
            sprintf($t['status_subject'], $no),
            sprintf($t['status_intro'], $no, $label),
            null
        );
    }

    private function sendToCustomer(AbstractTicket $ticket, string $subject, string $intro, ?string $quote): bool
    {
        $t = self::TEXTS[$ticket->getLang()] ?? self::TEXTS['en'];
        $url = $this->ticketUrl($ticket);

        $html = '<p>' . self::e($intro) . '</p>';
        $text = $intro . "\n";

        if ($quote !== null && $quote !== '') {
            $html .= '<blockquote style="margin:0 0 1em;padding:.5em 1em;border-left:3px solid #ccc;">'
                . nl2br(self::e($quote), false) . '</blockquote>';
            $text .= "\n" . $quote . "\n";
        }
        if ($url !== '') {
            $html .= '<p><a href="' . self::e($url) . '">' . self::e($t['link']) . '</a></p>';
            $text .= "\n" . $t['link'] . ': ' . $url . "\n";
        }
        $html .= '<p style="color:#777;font-size:12px;">' . self::e($t['footer']) . '</p>';
        $text .= "\n" . $t['footer'];

        $accepted = $this->mailer->send($ticket->getEmail(), $ticket->getName(), $subject, $html, $text);
        // Visible to the administrators: the customer may have typed a wrong address
        $ticket->recordMailResult_CC($accepted);

        return $accepted;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
