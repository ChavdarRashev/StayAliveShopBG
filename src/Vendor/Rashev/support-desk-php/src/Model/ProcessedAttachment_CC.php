<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

/**
 * One uploaded file after the server has checked and (for images) re-encoded it.
 * Only AttachmentProcessor_CC creates it; Attachment_CC::add_CC() stores it.
 */
final readonly class ProcessedAttachment_CC
{
    public int $size;
    public string $sha256;

    /**
     * @param string $name    clean display name (never used as a file name)
     * @param string $mime    'image/jpeg' or 'application/pdf'
     * @param string $content the bytes to keep
     */
    public function __construct(
        public string $name,
        public string $mime,
        public string $content
    ) {
        $this->size = strlen($content);
        $this->sha256 = hash('sha256', $content);
    }
}
