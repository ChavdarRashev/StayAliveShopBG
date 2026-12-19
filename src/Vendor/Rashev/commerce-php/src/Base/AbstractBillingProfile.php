<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;
use PDO;

/**
 * Abstract BillingProfile class.
 *
 * Represents billing / invoicing information.
 *
 * A BillingProfile may represent:
 *
 * - person
 * - company
 */
abstract class AbstractBillingProfile
{
    protected ?int $id = null;
    protected int $customerId;

    /**
     * person | company
     */
    protected string $type;

    /* Person data */
    protected ?string $firstName = null;
    protected ?string $lastName = null;

    /* Company data */
    protected ?string $companyName = null;
    protected ?string $companyId = null;
    protected ?string $vatNumber = null;
    protected ?string $contactPerson = null;

    /* Billing address */
    protected string $countryCode;
    protected string $city;
    protected ?string $region = null;
    protected string $postcode;
    protected string $addressLine1;
    protected ?string $addressLine2 = null;

    /* Contact data */
    protected ?string $email = null;
    protected ?string $phone = null;

    /* User-defined label */
    protected ?string $label = null;

    /* Default billing profile */
    protected bool $default = false;

    /* Timestamps */
    protected ?DateTimeImmutable $createdAt = null;
    protected ?DateTimeImmutable $updatedAt = null;
    protected ?DateTimeImmutable $deletedAt = null;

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

    public function getType(): string
    {
        return $this->type;
    }

    public function isPerson(): bool
    {
        return $this->type === 'person';
    }

    public function isCompany(): bool
    {
        return $this->type === 'company';
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function getFullName(): string
    {
        return trim(
            ($this->firstName ?? '') . ' ' . ($this->lastName ?? '')
        );
    }

    public function getCompanyName(): ?string
    {
        return $this->companyName;
    }

    public function getCompanyId(): ?string
    {
        return $this->companyId;
    }

    public function getVatNumber(): ?string
    {
        return $this->vatNumber;
    }

    public function getContactPerson(): ?string
    {
        return $this->contactPerson;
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

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function isDefault(): bool
    {
        return $this->default;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getDeletedAt(): ?DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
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

    abstract public function setAsDefault(): bool;

    abstract public function delete(): bool;

    abstract public function restore(): bool;
}
