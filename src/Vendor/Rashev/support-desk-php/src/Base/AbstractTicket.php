<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Base;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;

/**
 * Abstract Ticket class.
 *
 * A Ticket is one support request with a conversation (messages) attached.
 * It belongs either to a registered customer of the host project
 * (customerId set) or to a guest (customerId null, identified by e-mail).
 *
 * Access to a ticket is never decided by its number alone: a guest needs the
 * secret access link built by getAccessToken(), a registered customer needs
 * to be the owner, an administrator needs the right in the host project.
 */
abstract class AbstractTicket
{
    use UtcTimeTrait_CC;

    /** Shortest access-link secret accepted (characters). */
    public const MIN_SECRET_LENGTH = 32;

    /* ============================================================
     * STATUSES
     * ============================================================ */

    /** New request waiting for an administrator. */
    public const STATUS_OPEN = 1;

    /** An administrator is working on the case. */
    public const STATUS_IN_PROGRESS = 2;

    /** An answer was sent; the customer has to react. */
    public const STATUS_WAITING_CUSTOMER = 3;

    /** Finished; the history is kept. */
    public const STATUS_CLOSED = 4;

    public const STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_WAITING_CUSTOMER,
        self::STATUS_CLOSED,
    ];

    /** Message authors. */
    public const AUTHOR_CUSTOMER = 'customer';
    public const AUTHOR_ADMIN = 'admin';
    public const AUTHOR_SYSTEM = 'system';


    /* ============================================================
     * IDENTITY
     * ============================================================ */

    protected ?int $id = null;

    /** Human number, for example SUP-2026-000145. */
    protected ?string $publicNo = null;

    /** Site that created the ticket (eu, bg, ...). */
    protected string $site = '';

    /** Language of the e-mails sent to the customer. */
    protected string $lang = 'en';


    /* ============================================================
     * REQUESTER
     * ============================================================ */

    /** Registered customer id of the host project; null = guest. */
    protected ?int $customerId = null;

    /** Optional related order id of the host project. */
    protected ?int $orderId = null;

    protected string $name = '';

    protected string $email = '';

    protected ?string $phone = null;


    /* ============================================================
     * CASE
     * ============================================================ */

    protected string $subject = '';

    protected int $status = self::STATUS_OPEN;

    /** Part of the access-link HMAC; raising it invalidates old links. */
    protected int $tokenVersion = 1;

    /** customer | admin */
    protected string $lastMessageBy = self::AUTHOR_CUSTOMER;


    /* ============================================================
     * TIMESTAMPS (UTC)
     * ============================================================ */

    protected ?DateTimeImmutable $lastMessageAt = null;

    protected ?DateTimeImmutable $createdAt = null;

    protected ?DateTimeImmutable $updatedAt = null;

    protected ?DateTimeImmutable $closedAt = null;

    /** When the last e-mail to the customer was refused by the mail server; null = no known problem. */
    protected ?DateTimeImmutable $mailFailedAt = null;


    /* ============================================================
     * CONSTRUCTOR
     * ============================================================ */

    /**
     * Database connection used by this ticket. It is configured by the host
     * (ERRMODE_EXCEPTION is required); the package never changes its attributes.
     */
    protected PDO $pdo;

    /**
     * Objects are produced by create() or the lookup methods, never with new.
     */
    protected function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @throws InvalidArgumentException when the secret is too short
     */
    protected static function assertSecret_CC(string $secret): void
    {
        if (strlen($secret) < self::MIN_SECRET_LENGTH) {
            throw new InvalidArgumentException(
                'The token secret must be at least ' . self::MIN_SECRET_LENGTH . ' characters.'
            );
        }
    }


    /* ============================================================
     * GETTERS
     * ============================================================ */

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPublicNo(): ?string
    {
        return $this->publicNo;
    }

    public function getSite(): string
    {
        return $this->site;
    }

    public function getLang(): string
    {
        return $this->lang;
    }

    public function getCustomerId(): ?int
    {
        return $this->customerId;
    }

    public function getOrderId(): ?int
    {
        return $this->orderId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getTokenVersion(): int
    {
        return $this->tokenVersion;
    }

    public function getLastMessageBy(): string
    {
        return $this->lastMessageBy;
    }

    public function getLastMessageAt(): ?DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    /** Stores whether the mail server accepted the last e-mail to the customer (see Ticket). */
    abstract public function recordMailResult_CC(bool $accepted): void;

    public function getMailFailedAt(): ?DateTimeImmutable
    {
        return $this->mailFailedAt;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getClosedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function isGuest(): bool
    {
        return $this->customerId === null;
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }


    /* ============================================================
     * CREATE
     * ============================================================ */

    /**
     * Creates a ticket together with its first customer message.
     *
     * The concrete implementation should normally:
     *
     * - validate and normalise every field;
     * - write the ticket and the first message in one transaction;
     * - set the human number (SUP-YYYY-NNNNNN) from the id;
     * - start in STATUS_OPEN.
     *
     * @param array{
     *     site:string, lang:string, name:string, email:string, phone:?string,
     *     subject:string, body:string, customer_id:?int, order_id:?int
     * } $data
     */
    abstract public static function create(PDO $pdo, array $data): static;


    /* ============================================================
     * CONVERSATION
     * ============================================================ */

    /**
     * Adds a message written by the customer. The ticket goes back to
     * STATUS_OPEN, also when it was closed.
     */
    abstract public function addCustomerMessage(string $body): int;

    /**
     * Adds a message written by an administrator. A public message moves the
     * ticket to STATUS_WAITING_CUSTOMER; an internal note changes nothing.
     */
    abstract public function addAdminMessage(int $adminId, string $body, bool $internal = false): int;

    /**
     * Changes the status and records a system message in the conversation.
     */
    abstract public function setStatus(int $status, ?int $adminId = null): bool;


    /* ============================================================
     * ACCESS LINK
     * ============================================================ */

    /**
     * Secret that proves the holder received the ticket e-mail. Must not be
     * derivable from the ticket number.
     */
    abstract public function getAccessToken(string $secret): string;

    /**
     * Constant-time check of a token taken from a link.
     */
    abstract public function verifyAccessToken(string $token, string $secret): bool;


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    abstract public static function findById(PDO $pdo, int $id): ?static;

    abstract public static function findByPublicNo(PDO $pdo, string $publicNo): ?static;

    /**
     * Tickets of one registered customer, newest activity first.
     *
     * @return static[]
     */
    abstract public static function getByCustomer(PDO $pdo, int $customerId, int $limit = 20, int $offset = 0): array;
}
