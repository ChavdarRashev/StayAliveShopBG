<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Rashev\SupportDesk\Base\UtcTimeTrait_CC;
use Rashev\SupportDesk\Contracts\AttachmentStorageInterface;
use Throwable;

/**
 * A file attached to ONE MESSAGE of a ticket (table `support_attachments`: metadata only;
 * the bytes live in the AttachmentStorageInterface implementation under `stored_name`).
 *
 * Files come from AttachmentProcessor_CC, which has already checked and re-encoded them.
 * `stored_name` is random; the customer's file name is only kept for display.
 */
final class Attachment_CC
{
    use UtcTimeTrait_CC;

    /** Upper limit of files in one ticket (protects the database from slow growth). */
    public const MAX_PER_TICKET = 50;

    private const TABLE = 'support_attachments';

    private int $id;
    private int $ticketId;
    private int $messageId;
    private string $storedName;
    private string $originalName;
    private string $mime;
    private int $size;
    private ?DateTimeImmutable $createdAt;

    private function __construct()
    {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getTicketId(): int
    {
        return $this->ticketId;
    }

    public function getMessageId(): int
    {
        return $this->messageId;
    }

    public function getStoredName(): string
    {
        return $this->storedName;
    }

    /** For display only; escape it on output. */
    public function getOriginalName(): string
    {
        return $this->originalName;
    }

    public function getMime(): string
    {
        return $this->mime;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function isPdf(): bool
    {
        return $this->mime === 'application/pdf';
    }

    /** "1.4 MB" / "230 KB" for the page. */
    public function getSizeLabel(): string
    {
        return $this->size >= 1048576
            ? number_format($this->size / 1048576, 1) . ' MB'
            : max(1, (int) round($this->size / 1024)) . ' KB';
    }


    /* ============================================================
     * WRITE
     * ============================================================ */

    /**
     * Stores the files of a message that was already written. Either every file is stored, or
     * none (what was stored before a failure is removed again).
     *
     * @param list<ProcessedAttachment_CC> $files
     * @return list<self>
     * @throws InvalidArgumentException when the ticket reached MAX_PER_TICKET
     * @throws RuntimeException         when the storage or the database fails
     */
    public static function add_CC(
        PDO $pdo,
        AttachmentStorageInterface $storage,
        int $ticketId,
        int $messageId,
        array $files
    ): array {
        if ($files === []) {
            return [];
        }

        if (self::countByTicket_CC($pdo, $ticketId) + count($files) > self::MAX_PER_TICKET) {
            throw new InvalidArgumentException('Това запитване е достигнало лимита на прикачени файлове.');
        }

        $storedNames = [];
        $now = self::now_CC();

        try {
            $stmt = $pdo->prepare(
                'INSERT INTO ' . self::TABLE . '
                    (ticket_id, message_id, stored_name, original_name, mime, size, sha256, created_at)
                 VALUES (:ticket_id, :message_id, :stored_name, :original_name, :mime, :size, :sha256, :now)'
            );

            foreach ($files as $file) {
                $storedName = bin2hex(random_bytes(16));

                if (!$storage->put($storedName, $file->content)) {
                    throw new RuntimeException('Файлът не можа да бъде запазен.');
                }
                $storedNames[] = $storedName;

                $stmt->execute([
                    ':ticket_id'     => $ticketId,
                    ':message_id'    => $messageId,
                    ':stored_name'   => $storedName,
                    ':original_name' => $file->name,
                    ':mime'          => $file->mime,
                    ':size'          => $file->size,
                    ':sha256'        => $file->sha256,
                    ':now'           => $now,
                ]);
            }
        } catch (Throwable $e) {
            $remove = $pdo->prepare('DELETE FROM ' . self::TABLE . ' WHERE stored_name = :name');
            foreach ($storedNames as $storedName) {
                $storage->delete($storedName);
                $remove->execute([':name' => $storedName]);
            }

            throw $e instanceof InvalidArgumentException || $e instanceof RuntimeException
                ? $e
                : new RuntimeException('Файловете не можаха да бъдат запазени.', 0, $e);
        }

        return self::getByMessage_CC($pdo, $messageId);
    }


    /* ============================================================
     * READ
     * ============================================================ */

    public static function countByTicket_CC(PDO $pdo, int $ticketId): int
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ticket_id = :ticket_id');
        $stmt->execute([':ticket_id' => $ticketId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * All files of a ticket, grouped by message id. Files of internal notes are returned only
     * when $includeInternal is true (the administration); the customer never gets them.
     *
     * @return array<int, list<self>>
     */
    public static function getByTicket_CC(PDO $pdo, int $ticketId, bool $includeInternal): array
    {
        $sql = 'SELECT a.* FROM ' . self::TABLE . ' a
                  JOIN support_messages m ON m.id = a.message_id
                 WHERE a.ticket_id = :ticket_id';
        if (!$includeInternal) {
            $sql .= ' AND m.is_internal = 0';
        }
        $sql .= ' ORDER BY a.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':ticket_id' => $ticketId]);

        $grouped = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $attachment = self::hydrate_CC($row);
            $grouped[$attachment->messageId][] = $attachment;
        }

        return $grouped;
    }

    /** @return list<self> */
    public static function getByMessage_CC(PDO $pdo, int $messageId): array
    {
        $stmt = $pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE message_id = :message_id ORDER BY id ASC');
        $stmt->execute([':message_id' => $messageId]);

        return array_map(
            static fn (array $row): self => self::hydrate_CC($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /**
     * One file of THIS ticket (a file of another ticket is never returned, whatever the id).
     * Files of internal notes only when $includeInternal is true.
     */
    public static function findForTicket_CC(PDO $pdo, int $ticketId, int $id, bool $includeInternal): ?self
    {
        $sql = 'SELECT a.* FROM ' . self::TABLE . ' a
                  JOIN support_messages m ON m.id = a.message_id
                 WHERE a.id = :id AND a.ticket_id = :ticket_id';
        if (!$includeInternal) {
            $sql .= ' AND m.is_internal = 0';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id, ':ticket_id' => $ticketId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : self::hydrate_CC($row);
    }

    private static function hydrate_CC(array $row): self
    {
        $attachment = new self();
        $attachment->id = (int) $row['id'];
        $attachment->ticketId = (int) $row['ticket_id'];
        $attachment->messageId = (int) $row['message_id'];
        $attachment->storedName = (string) $row['stored_name'];
        $attachment->originalName = (string) $row['original_name'];
        $attachment->mime = (string) $row['mime'];
        $attachment->size = (int) $row['size'];
        $attachment->createdAt = self::toDate_CC((string) $row['created_at']);

        return $attachment;
    }
}
