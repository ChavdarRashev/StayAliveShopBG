<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use PDO;
use Rashev\SupportDesk\Base\AbstractMessage;
use Rashev\SupportDesk\Base\AbstractTicket;

/**
 * Concrete Message model (table `support_messages`).
 *
 * Messages are created through Ticket (create(), addCustomerMessage(),
 * addAdminMessage(), setStatus()), which keeps the ticket row consistent.
 * Every method that touches the database receives the PDO connection explicitly.
 */
class Message extends AbstractMessage
{
    private const TABLE = 'support_messages';

    public const BODY_MIN_LENGTH = 2;
    public const BODY_MAX_LENGTH = 5000;

    /**
     * Inserts one row. Used by Ticket inside its own transaction.
     *
     * @internal
     */
    public static function insert_CC(
        PDO $pdo,
        int $ticketId,
        string $authorType,
        ?int $adminId,
        string $body,
        bool $internal,
        string $now
    ): int {
        $stmt = $pdo->prepare(
            'INSERT INTO ' . self::TABLE . '
                (ticket_id, author_type, admin_id, body, is_internal, created_at)
             VALUES (:ticket_id, :author_type, :admin_id, :body, :internal, :now)'
        );
        $stmt->execute([
            ':ticket_id'   => $ticketId,
            ':author_type' => $authorType,
            ':admin_id'    => $adminId,
            ':body'        => $body,
            ':internal'    => $internal ? 1 : 0,
            ':now'         => $now,
        ]);

        return (int) $pdo->lastInsertId();
    }

    public static function getByTicket(PDO $pdo, int $ticketId, bool $includeInternal): array
    {
        $sql = 'SELECT * FROM ' . self::TABLE . ' WHERE ticket_id = :ticket_id';
        if (!$includeInternal) {
            $sql .= ' AND is_internal = 0 AND author_type <> :system';
        }
        $sql .= ' ORDER BY id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->bindValue(':ticket_id', $ticketId, PDO::PARAM_INT);
        if (!$includeInternal) {
            $stmt->bindValue(':system', AbstractTicket::AUTHOR_SYSTEM);
        }
        $stmt->execute();

        return array_map(
            static fn (array $row): static => static::hydrate_CC($row),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public static function findById_CC(PDO $pdo, int $id): ?static
    {
        $stmt = $pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : static::hydrate_CC($row);
    }

    private static function hydrate_CC(array $row): static
    {
        $message = new static();
        $message->id = (int) $row['id'];
        $message->ticketId = (int) $row['ticket_id'];
        $message->authorType = (string) $row['author_type'];
        $message->adminId = $row['admin_id'] === null ? null : (int) $row['admin_id'];
        $message->body = (string) $row['body'];
        $message->internal = (int) $row['is_internal'] === 1;
        $message->createdAt = static::toDate_CC((string) $row['created_at']);

        return $message;
    }
}
