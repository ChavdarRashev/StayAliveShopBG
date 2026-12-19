<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Rashev\SupportDesk\Base\AbstractTicket;
use Throwable;

/**
 * Concrete Ticket model (table `support_tickets`, shared by all sites).
 *
 * Rules:
 * - a new ticket starts OPEN with the customer's first message;
 * - a customer message always puts the ticket back to OPEN (also when CLOSED);
 * - a public administrator message puts it to WAITING_CUSTOMER unless the caller
 *   asks to keep the status (addAdminMessage(..., keepStatus: true)); an internal
 *   note changes nothing;
 * - every status change is recorded as a system message;
 * - the access link token is an HMAC of the ticket id and token version with
 *   the project secret: nothing secret is stored, the link can be rebuilt for
 *   every e-mail, and raising `token_version` revokes old links.
 *
 * The PDO connection is passed explicitly to every static method and kept by the
 * object. The connection must use PDO::ERRMODE_EXCEPTION; the package never changes
 * its attributes and always asks for PDO::FETCH_ASSOC itself.
 */
class Ticket extends AbstractTicket
{
    private const TABLE = 'support_tickets';

    public const SUBJECT_MIN_LENGTH = 3;
    public const SUBJECT_MAX_LENGTH = 150;
    public const NAME_MIN_LENGTH = 2;
    public const NAME_MAX_LENGTH = 100;
    public const EMAIL_MAX_LENGTH = 190;
    public const PHONE_MAX_LENGTH = 40;


    /* ============================================================
     * CREATE
     * ============================================================ */

    /**
     * @throws InvalidArgumentException invalid input (message is safe to show)
     */
    public static function create(PDO $pdo, array $data): static
    {
        $site = strtolower(trim((string) ($data['site'] ?? '')));
        if (preg_match('/^[a-z0-9]{1,30}$/', $site) !== 1) {
            throw new InvalidArgumentException('Невалиден сайт.');
        }

        $lang = strtolower(trim((string) ($data['lang'] ?? 'en')));
        if (preg_match('/^[a-z]{2}$/', $lang) !== 1) {
            $lang = 'en';
        }

        $name = self::clean_CC((string) ($data['name'] ?? ''), false);
        $subject = self::clean_CC((string) ($data['subject'] ?? ''), false);
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $phone = self::clean_CC((string) ($data['phone'] ?? ''), false);
        $body = self::cleanBody_CC((string) ($data['body'] ?? ''));

        self::assertLength_CC($subject, self::SUBJECT_MIN_LENGTH, self::SUBJECT_MAX_LENGTH, 'Темата');
        self::assertLength_CC($name, self::NAME_MIN_LENGTH, self::NAME_MAX_LENGTH, 'Името');
        if (
            $email === ''
            || mb_strlen($email) > self::EMAIL_MAX_LENGTH
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new InvalidArgumentException('Необходим е валиден имейл адрес.');
        }
        if ($phone !== '' && mb_strlen($phone) > self::PHONE_MAX_LENGTH) {
            throw new InvalidArgumentException('Телефонният номер е твърде дълъг.');
        }
        self::assertLength_CC($body, Message::BODY_MIN_LENGTH, Message::BODY_MAX_LENGTH, 'Съобщението');

        $customerId = isset($data['customer_id']) ? (int) $data['customer_id'] : null;
        $orderId = isset($data['order_id']) ? (int) $data['order_id'] : null;

        $now = self::now_CC();

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO ' . self::TABLE . '
                    (public_no, site, lang, customer_id, order_id, name, email, phone, subject,
                     status, last_message_at, last_message_by, created_at, updated_at)
                 VALUES
                    (NULL, :site, :lang, :customer_id, :order_id, :name, :email, :phone, :subject,
                     :status, :now, :by, :now2, :now3)'
            );
            $stmt->execute([
                ':site'        => $site,
                ':lang'        => $lang,
                ':customer_id' => $customerId !== null && $customerId > 0 ? $customerId : null,
                ':order_id'    => $orderId !== null && $orderId > 0 ? $orderId : null,
                ':name'        => $name,
                ':email'       => $email,
                ':phone'       => $phone === '' ? null : $phone,
                ':subject'     => $subject,
                ':status'      => self::STATUS_OPEN,
                ':now'         => $now,
                ':by'          => self::AUTHOR_CUSTOMER,
                ':now2'        => $now,
                ':now3'        => $now,
            ]);
            $id = (int) $pdo->lastInsertId();

            $publicNo = sprintf('SUP-%s-%06d', substr($now, 0, 4), $id);
            $stmt = $pdo->prepare('UPDATE ' . self::TABLE . ' SET public_no = :no WHERE id = :id');
            $stmt->execute([':no' => $publicNo, ':id' => $id]);

            Message::insert_CC($pdo, $id, self::AUTHOR_CUSTOMER, null, $body, false, $now);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $ticket = self::findById($pdo, $id);
        if ($ticket === null) {
            throw new RuntimeException('Запитването е създадено, но не можа да бъде заредено.');
        }

        return $ticket;
    }


    /* ============================================================
     * CONVERSATION
     * ============================================================ */

    public function addCustomerMessage(string $body): int
    {
        $body = self::cleanBody_CC($body);
        self::assertLength_CC($body, Message::BODY_MIN_LENGTH, Message::BODY_MAX_LENGTH, 'Съобщението');

        return $this->writeMessage_CC(
            self::AUTHOR_CUSTOMER,
            null,
            $body,
            false,
            self::STATUS_OPEN
        );
    }

    /**
     * @param bool $keepStatus true: a public reply does not touch the status
     *                         (the caller changes it separately with setStatus())
     */
    public function addAdminMessage(int $adminId, string $body, bool $internal = false, bool $keepStatus = false): int
    {
        $body = self::cleanBody_CC($body);
        self::assertLength_CC($body, Message::BODY_MIN_LENGTH, Message::BODY_MAX_LENGTH, 'Съобщението');

        return $this->writeMessage_CC(
            self::AUTHOR_ADMIN,
            $adminId,
            $body,
            $internal,
            ($internal || $keepStatus) ? null : self::STATUS_WAITING_CUSTOMER
        );
    }

    public function setStatus(int $status, ?int $adminId = null): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException('Непознат статус.');
        }

        $pdo = $this->pdo;
        $now = self::now_CC();

        $pdo->beginTransaction();
        try {
            // Conditional UPDATE: a double click changes the status only once.
            $stmt = $pdo->prepare(
                'UPDATE ' . self::TABLE . '
                    SET status = :status, updated_at = :now, closed_at = :closed
                  WHERE id = :id AND status <> :status2'
            );
            $stmt->execute([
                ':status'  => $status,
                ':now'     => $now,
                ':closed'  => $status === self::STATUS_CLOSED ? $now : null,
                ':id'      => $this->id,
                ':status2' => $status,
            ]);

            if ($stmt->rowCount() === 0) {
                $pdo->rollBack();

                return false;
            }

            Message::insert_CC($pdo, (int) $this->id, self::AUTHOR_SYSTEM, $adminId, 'status:' . $status, true, $now);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->reload_CC();

        return true;
    }

    /**
     * Writes a message and, when $newStatus is given, moves the ticket
     * (last_message_* are refreshed only for messages visible to the customer).
     */
    private function writeMessage_CC(
        string $authorType,
        ?int $adminId,
        string $body,
        bool $internal,
        ?int $newStatus
    ): int {
        $pdo = $this->pdo;
        $now = self::now_CC();

        $pdo->beginTransaction();
        try {
            $messageId = Message::insert_CC($pdo, (int) $this->id, $authorType, $adminId, $body, $internal, $now);

            if ($internal) {
                $stmt = $pdo->prepare('UPDATE ' . self::TABLE . ' SET updated_at = :now WHERE id = :id');
                $stmt->execute([':now' => $now, ':id' => $this->id]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE ' . self::TABLE . '
                        SET status = :status, last_message_at = :now, last_message_by = :by,
                            updated_at = :now2, closed_at = ' . ($newStatus === null ? 'closed_at' : 'NULL') . '
                      WHERE id = :id'
                );
                $stmt->execute([
                    ':status' => $newStatus ?? $this->status,
                    ':now'    => $now,
                    ':by'     => $authorType,
                    ':now2'   => $now,
                    ':id'     => $this->id,
                ]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->reload_CC();

        return $messageId;
    }


    /* ============================================================
     * ACCESS LINK
     * ============================================================ */

    /**
     * @throws InvalidArgumentException when the secret is shorter than MIN_SECRET_LENGTH
     */
    public function getAccessToken(string $secret): string
    {
        self::assertSecret_CC($secret);

        return hash_hmac(
            'sha256',
            'support-ticket:' . $this->id . ':' . $this->tokenVersion,
            $secret
        );
    }

    public function verifyAccessToken(string $token, string $secret): bool
    {
        return $token !== '' && hash_equals($this->getAccessToken($secret), $token);
    }

    /** True when the ticket belongs to this registered customer. */
    public function isOwnedBy(?int $customerId): bool
    {
        return $customerId !== null && $customerId > 0 && $this->customerId === $customerId;
    }

    /**
     * Remembers whether the mail server accepted the last e-mail to the customer. A refusal
     * (for example "no such mailbox") sets `mail_failed_at`, the next accepted one clears it,
     * so an administrator sees that the customer may not be getting the answers.
     * Never throws: a missing column (database not migrated yet) must not break the reply.
     */
    public function recordMailResult_CC(bool $accepted): void
    {
        try {
            if ($accepted) {
                $stmt = $this->pdo->prepare(
                    'UPDATE ' . self::TABLE . ' SET mail_failed_at = NULL WHERE id = :id AND mail_failed_at IS NOT NULL'
                );
                $stmt->execute([':id' => $this->id]);
            } else {
                $stmt = $this->pdo->prepare(
                    'UPDATE ' . self::TABLE . ' SET mail_failed_at = :now WHERE id = :id'
                );
                $stmt->execute([':now' => self::now_CC(), ':id' => $this->id]);
            }
            $this->reload_CC();
        } catch (\PDOException) {
            // column not present yet: ignore
        }
    }

    /** Revokes every old access link (a new e-mail carries the new link). */
    public function revokeAccessLinks_CC(): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE ' . self::TABLE . ' SET token_version = token_version + 1 WHERE id = :id'
        );
        $stmt->execute([':id' => $this->id]);
        $this->reload_CC();
    }


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    public static function findById(PDO $pdo, int $id): ?static
    {
        $stmt = $pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : static::hydrate_CC($pdo, $row);
    }

    public static function findByPublicNo(PDO $pdo, string $publicNo): ?static
    {
        $stmt = $pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE public_no = :no');
        $stmt->execute([':no' => $publicNo]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : static::hydrate_CC($pdo, $row);
    }

    public static function getByCustomer(PDO $pdo, int $customerId, int $limit = 20, int $offset = 0): array
    {
        $stmt = $pdo->prepare(
            'SELECT * FROM ' . self::TABLE . '
              WHERE customer_id = :customer_id
              ORDER BY last_message_at DESC, id DESC
              LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':customer_id', $customerId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return array_map(
            static fn (array $row): static => static::hydrate_CC($pdo, $row),
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** Number of tickets of a registered customer (for paging of "My requests"). */
    public static function countByCustomer_CC(PDO $pdo, int $customerId): int
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE customer_id = :customer_id');
        $stmt->execute([':customer_id' => $customerId]);

        return (int) $stmt->fetchColumn();
    }


    /* ============================================================
     * ADMIN LIST AND STATISTICS
     * ============================================================ */

    /**
     * Lines for the administrator list: open and in-progress tickets that wait
     * longest come first when no status is chosen.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchAdmin_CC(
        PDO $pdo,
        ?int $status,
        string $site,
        string $query,
        int $limit,
        int $offset
    ): array {
        [$where, $params] = self::buildAdminWhere_CC($status, $site, $query);

        $stmt = $pdo->prepare(
            'SELECT id, public_no, site, customer_id, name, email, subject, status,
                    last_message_at, last_message_by, created_at, mail_failed_at
               FROM ' . self::TABLE . $where . '
              ORDER BY (status = ' . self::STATUS_CLOSED . ') ASC, last_message_at ASC, id ASC
              LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function countAdmin_CC(PDO $pdo, ?int $status, string $site, string $query): int
    {
        [$where, $params] = self::buildAdminWhere_CC($status, $site, $query);

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . self::TABLE . $where);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Number of tickets per status (missing statuses are 0).
     *
     * @return array<int, int>
     */
    public static function countByStatus_CC(PDO $pdo): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $rows = $pdo
            ->query('SELECT status, COUNT(*) AS cnt FROM ' . self::TABLE . ' GROUP BY status')
            ->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $counts[(int) $row['status']] = (int) $row['cnt'];
        }

        return $counts;
    }

    /**
     * Tickets created in the UTC interval [$fromUtc, $toUtc), for a dashboard.
     */
    public static function countCreated_CC(PDO $pdo, string $fromUtc, string $toUtc): int
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE created_at >= :from AND created_at < :to'
        );
        $stmt->execute([':from' => $fromUtc, ':to' => $toUtc]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return array{0:string, 1:array<string,mixed>}
     */
    private static function buildAdminWhere_CC(?int $status, string $site, string $query): array
    {
        $conditions = [];
        $params = [];

        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $conditions[] = 'status = :status';
            $params[':status'] = $status;
        }

        $site = strtolower(trim($site));
        if ($site !== '' && preg_match('/^[a-z0-9]{1,30}$/', $site) === 1) {
            $conditions[] = 'site = :site';
            $params[':site'] = $site;
        }

        $query = trim($query);
        if ($query !== '') {
            $like = '%' . addcslashes($query, '\\%_') . '%';
            $conditions[] = '(public_no LIKE :q1 OR email LIKE :q2 OR name LIKE :q3 OR subject LIKE :q4)';
            $params[':q1'] = $params[':q2'] = $params[':q3'] = $params[':q4'] = $like;
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }


    /* ============================================================
     * INTERNAL HELPERS
     * ============================================================ */

    private function reload_CC(): void
    {
        $stmt = $this->pdo->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id = :id');
        $stmt->execute([':id' => $this->id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            $this->fill_CC($row);
        }
    }

    private static function hydrate_CC(PDO $pdo, array $row): static
    {
        $ticket = new static($pdo);
        $ticket->fill_CC($row);

        return $ticket;
    }

    private function fill_CC(array $row): void
    {
        $this->id = (int) $row['id'];
        $this->publicNo = $row['public_no'] === null ? null : (string) $row['public_no'];
        $this->site = (string) $row['site'];
        $this->lang = (string) $row['lang'];
        $this->customerId = $row['customer_id'] === null ? null : (int) $row['customer_id'];
        $this->orderId = $row['order_id'] === null ? null : (int) $row['order_id'];
        $this->name = (string) $row['name'];
        $this->email = (string) $row['email'];
        $this->phone = $row['phone'] === null ? null : (string) $row['phone'];
        $this->subject = (string) $row['subject'];
        $this->status = (int) $row['status'];
        $this->tokenVersion = (int) $row['token_version'];
        $this->lastMessageBy = (string) $row['last_message_by'];
        $this->lastMessageAt = self::toDate_CC((string) $row['last_message_at']);
        $this->createdAt = self::toDate_CC((string) $row['created_at']);
        $this->updatedAt = self::toDate_CC((string) $row['updated_at']);
        $this->closedAt = self::toDate_CC($row['closed_at'] === null ? null : (string) $row['closed_at']);
        // `?? null`: a database created before this column existed still works
        $this->mailFailedAt = self::toDate_CC(($row['mail_failed_at'] ?? null) === null ? null : (string) $row['mail_failed_at']);
    }

    /** Single-line text: trims, removes control characters and collapses spaces. */
    private static function clean_CC(string $value, bool $multiline): string
    {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';
        if (!$multiline) {
            $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        }

        return trim($value);
    }

    /** Message text: keeps line breaks, normalises them to \n. */
    private static function cleanBody_CC(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = self::clean_CC($value, true);

        return preg_replace("/\n{3,}/", "\n\n", $value) ?? $value;
    }

    private static function assertLength_CC(string $value, int $min, int $max, string $label): void
    {
        $length = mb_strlen($value);
        if ($length < $min) {
            throw new InvalidArgumentException($label . ' е твърде ' . ($label === 'Темата' ? 'кратка.' : 'кратко.'));
        }
        if ($length > $max) {
            throw new InvalidArgumentException($label . ' е твърде ' . ($label === 'Темата' ? 'дълга.' : 'дълго.'));
        }
    }
}
