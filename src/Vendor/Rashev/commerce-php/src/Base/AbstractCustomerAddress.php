<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;
use PDO;

/**
 * Abstract CustomerAddress class.
 *
 * Represents a shipping / recipient address stored
 * in a Customer's address book.
 *
 * Billing data does not belong here.
 * Billing information belongs to BillingProfile.
 */
abstract class AbstractCustomerAddress
{
    protected ?int $id = null;
    protected int $customerId;

    /* Recipient */
    protected string $firstName;
    protected string $lastName;
    protected ?string $phone = null;

    /* Address */
    protected string $countryCode;
    protected string $city;
    protected ?string $region = null;
    protected string $postcode;
    protected string $addressLine1;
    protected ?string $addressLine2 = null;

    /* User-defined label */
    protected ?string $label = null;

    /* Default shipping address */
    protected bool $defaultShipping = false;

    /* Timestamps */
    protected ?DateTimeImmutable $createdAt = null;
    protected ?DateTimeImmutable $updatedAt = null;

    public function __construct(protected readonly PDO $pdo)
    {
    }


    /* ============================================================
     * GETTERS
     * ============================================================ */

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function getFullName(): string
    {
        return trim(
            $this->firstName . ' ' . $this->lastName
        );
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getCountryCode(): string
    {
        return $this->countryCode;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function getPostcode(): string
    {
        return $this->postcode;
    }

    public function getAddressLine1(): string
    {
        return $this->addressLine1;
    }

    public function getAddressLine2(): ?string
    {
        return $this->addressLine2;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function isDefaultShipping(): bool
    {
        return $this->defaultShipping;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }


    /* ============================================================
     * LOAD AND CHANGE
     * $data keys are the column names of the table.
     * ============================================================ */

    /** Loads the row only if it belongs to the Customer. */
    abstract public function loadById_CC(int $id, int $customerId): bool;

    /** Inserts a new row and loads it. */
    abstract public function create_CC(int $customerId, array $data): bool;

    abstract public function update_CC(array $data): bool;

    /** @return array<int, array<string, mixed>> the default one first */
    abstract public function getByCustomer_CC(int $customerId): array;

    /** Is exactly the same data already saved for the Customer? */
    abstract public function exists_CC(int $customerId, array $data): bool;

    abstract public function setAsDefaultShipping(): bool;

    abstract public function delete(): bool;
}
