<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use Rashev\SupportDesk\Contracts\AttachmentStorageInterface;

/**
 * Sends an attached file to the browser. The public site and the administration use this one
 * class, so the safety headers are identical. The caller must have checked the access first.
 *
 * - Only two types are ever sent with their real type: image/jpeg (our own re-encoded copy)
 *   and application/pdf. Anything else would go out as application/octet-stream.
 * - `nosniff` stops the browser from guessing another type; the CSP `sandbox` turns off
 *   scripts even if a file were somehow opened as a page.
 * - A PDF is always a download (`attachment`), never shown inside the shop's own origin.
 * - The name in the header is cleaned again (it comes from the database, not from the page).
 */
final class AttachmentResponder_CC
{
    private function __construct()
    {
    }

    /**
     * @return bool false when the bytes are missing (the caller shows its 404 page)
     */
    public static function send_CC(Attachment_CC $attachment, AttachmentStorageInterface $storage): bool
    {
        $bytes = $storage->get($attachment->getStoredName());
        if ($bytes === null) {
            return false;
        }

        $isImage = $attachment->getMime() === 'image/jpeg';
        $mime = $isImage ? 'image/jpeg' : ($attachment->isPdf() ? 'application/pdf' : 'application/octet-stream');

        $name = AttachmentProcessor_CC::cleanName_CC($attachment->getOriginalName());
        $asciiName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name) ?: 'file';

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: ' . ($isImage ? 'inline' : 'attachment')
            . '; filename="' . $asciiName . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        header('Referrer-Policy: no-referrer');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: private, max-age=600');

        echo $bytes;

        return true;
    }
}
