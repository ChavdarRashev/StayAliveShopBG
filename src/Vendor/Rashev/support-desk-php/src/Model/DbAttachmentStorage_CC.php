<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use PDO;
use PDOException;
use Rashev\SupportDesk\Base\UtcTimeTrait_CC;
use Rashev\SupportDesk\Contracts\AttachmentStorageInterface;

/**
 * Keeps the bytes of attached files in the database (table `support_attachment_files`),
 * so every site that shares the database sees them and the host needs no writable
 * directory. Metadata stays in `support_attachments`.
 *
 * The bytes are written first (put()) and the metadata row afterwards, so the two
 * tables are linked only by the random `stored_name`. Use purgeOrphans_CC() now and
 * then to remove bytes whose metadata row was never written.
 *
 *     $storage = new DbAttachmentStorage_CC($pdo);
 */
final class DbAttachmentStorage_CC implements AttachmentStorageInterface
{
    use UtcTimeTrait_CC;

    private const TABLE = 'support_attachment_files';

    public function __construct(private PDO $pdo)
    {
    }

    public function put(string $storedName, string $binaryContent): bool
    {
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO ' . self::TABLE . ' (stored_name, content, created_at)
                 VALUES (:name, :content, :now)'
            );
            $stmt->bindValue(':name', $storedName);
            $stmt->bindValue(':content', $binaryContent, PDO::PARAM_LOB);
            $stmt->bindValue(':now', self::now_CC());

            return $stmt->execute();
        } catch (PDOException) {
            return false;
        }
    }

    public function get(string $storedName): ?string
    {
        $stmt = $this->pdo->prepare('SELECT content FROM ' . self::TABLE . ' WHERE stored_name = :name');
        $stmt->execute([':name' => $storedName]);
        $content = $stmt->fetchColumn();

        return $content === false ? null : (string) $content;
    }

    public function delete(string $storedName): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM ' . self::TABLE . ' WHERE stored_name = :name');
        $stmt->execute([':name' => $storedName]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Removes stored bytes that have no row in `support_attachments` (an upload that failed
     * half way, or a ticket that was deleted). Files younger than $minAgeSeconds are kept,
     * because their metadata row may be about to be written.
     *
     * @return int number of removed files
     */
    public function purgeOrphans_CC(int $minAgeSeconds = 3600): int
    {
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->modify('-' . $minAgeSeconds . ' seconds')
            ->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare(
            'DELETE f FROM ' . self::TABLE . ' f
              LEFT JOIN support_attachments a ON a.stored_name = f.stored_name
              WHERE a.id IS NULL AND f.created_at < :cutoff'
        );
        $stmt->execute([':cutoff' => $cutoff]);

        return $stmt->rowCount();
    }
}
