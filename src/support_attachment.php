<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';
require_once __DIR__ . '/support_init.php';

use Rashev\CommercePHP\Model\Customer;
use Rashev\SupportDesk\Model\Attachment_CC;
use Rashev\SupportDesk\Model\AttachmentResponder_CC;
use Rashev\SupportDesk\Model\Ticket;

Customer::setConnection($DBconnector);

/**
 * Sends one attached file of a ticket (?i=<ticket id>&a=<file id>[&t=<token>]).
 *
 * Same access rule as support_ticket.php: the secret token from the e-mail link OR the
 * logged-in owner of the ticket. The file must belong to THAT ticket, and files of internal
 * notes are never sent here. A wrong id, token or ticket all give the same plain 404.
 * The headers (type, nosniff, sandbox, download for PDF) are set by AttachmentResponder_CC.
 */

$notFound = static function (): never {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Не е намерено';
    exit();
};

$ticketId = filter_var($_GET['i'] ?? null, FILTER_VALIDATE_INT);
$attachmentId = filter_var($_GET['a'] ?? null, FILTER_VALIDATE_INT);
$token = (string) ($_GET['t'] ?? '');
if ($token === '' && $ticketId !== false && $ticketId !== null) {
    // access kept by the browser session of the person who created the ticket
    $token = (string) ($_SESSION['support_guest_tokens'][$ticketId] ?? '');
}

if ($ticketId === false || $ticketId === null || $attachmentId === false || $attachmentId === null) {
    $notFound();
}

$customer = Customer::current();
$ticket = Ticket::findById($DBconnector, $ticketId);

if ($ticket === null
    || !($ticket->verifyAccessToken($token, SUPPORT_TOKEN_SECRET) || $ticket->isOwnedBy($customer?->getId()))) {
    $notFound();
}

$attachment = Attachment_CC::findForTicket_CC($DBconnector, $ticketId, $attachmentId, false);
if ($attachment === null) {
    $notFound();
}

// The session lock is not needed while the (possibly large) file is sent
session_write_close();

if (!AttachmentResponder_CC::send_CC($attachment, support_attachment_storage_CC($DBconnector))) {
    $notFound();
}
