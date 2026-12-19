<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Base;

use DateTimeImmutable;
use PDO;

/**
 * Abstract Message class: one entry of a ticket conversation.
 *
 * Authors: the customer, an administrator or the system (status changes).
 * An internal note is written by an administrator and is never shown to the
 * customer.
 */
abstract class AbstractMessage
{
    use UtcTimeTrait_CC;

    /* ============================================================
     * IDENTITY
     * ============================================================ */

    protected ?int $id = null;

    protected int $ticketId;

    /** customer | admin | system */
    protected string $authorType;

    /** Administrator id of the host project (authorType = admin). */
    protected ?int $adminId = null;


    /* ============================================================
     * CONTENT
     * ============================================================ */

    protected string $body = '';

    protected bool $internal = false;

    protected ?DateTimeImmutable $createdAt = null;


    /* ============================================================
     * CONSTRUCTOR
     * ============================================================ */

    protected function __construct()
    {
    }


    /* ============================================================
     * GETTERS
     * ============================================================ */

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTicketId(): int
    {
        return $this->ticketId;
    }

    public function getAuthorType(): string
    {
        return $this->authorType;
    }

    public function getAdminId(): ?int
    {
        return $this->adminId;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function isInternal(): bool
    {
        return $this->internal;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isFromCustomer(): bool
    {
        return $this->authorType === AbstractTicket::AUTHOR_CUSTOMER;
    }

    public function isFromAdmin(): bool
    {
        return $this->authorType === AbstractTicket::AUTHOR_ADMIN;
    }

    public function isSystem(): bool
    {
        return $this->authorType === AbstractTicket::AUTHOR_SYSTEM;
    }


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    /**
     * Messages of a ticket in the order they were written.
     *
     * @param bool $includeInternal false for everything the customer may see
     *                              (internal notes and system lines are left out)
     * @return static[]
     */
    abstract public static function getByTicket(PDO $pdo, int $ticketId, bool $includeInternal): array;
}
