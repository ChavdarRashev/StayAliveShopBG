<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;

/**
 * Abstract Customer class.
 *
 * Represents a registered customer account.
 */
abstract class AbstractCustomer
{
    protected ?int $id = null;

    protected string $email;
    protected string $passwordHash;
    protected string $displayName;

    protected ?string $firstName = null;
    protected ?string $lastName = null;
    protected ?string $phone = null;
    protected ?string $country = null;

    protected bool $active = true;
    protected bool $emailVerified = false;

    /** SHA-256 hash of the verification token, as stored in the DB — never the raw token. */
    protected ?string $emailVerificationToken = null;

    /**
     * The raw (unhashed) verification token — exists only in memory, right
     * after register()/sendVerificationEmail()/changeEmail() generate it, so
     * the caller can put it in the e-mail link. Never persisted, never
     * populated from a DB row.
     */
    protected ?string $plainEmailVerificationToken = null;

    protected ?DateTimeImmutable $emailVerificationExpiresAt = null;
    protected ?DateTimeImmutable $emailVerificationSentAt = null;

    protected ?string $passwordResetToken = null;
    protected ?DateTimeImmutable $passwordResetExpiresAt = null;

    protected int $failedLoginAttempts = 0;
    protected ?DateTimeImmutable $lockedUntil = null;

    protected ?DateTimeImmutable $lastLoginAt = null;
    protected ?string $lastLoginIp = null;

    protected string $language = 'bg';
    protected string $currency = 'EUR';

    protected bool $newsletterSubscribed = false;

    protected ?DateTimeImmutable $termsAcceptedAt = null;
    protected ?string $termsVersion = null;
    protected ?DateTimeImmutable $privacyAcceptedAt = null;

    protected ?DateTimeImmutable $createdAt = null;
    protected ?DateTimeImmutable $updatedAt = null;
    protected ?DateTimeImmutable $deletedAt = null;

    /**
     * Prevent uncontrolled direct object creation.
     */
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

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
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

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    /** ISO 3166-1 alpha-2 country code (e.g. "BG", "US"), or null if not set. */
    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function isEmailVerified(): bool
    {
        return $this->emailVerified;
    }

    /**
     * The raw token that must be e-mailed to the customer as a verification
     * link (e.g. /verify-email?token=...). Only set in memory right after
     * register()/sendVerificationEmail()/changeEmail() generate it — null on
     * any customer loaded from the database, since the DB only ever stores
     * the token's hash. The application is responsible for actually sending
     * it — this class only generates and persists the hash.
     */
    public function getEmailVerificationToken(): ?string
    {
        return $this->plainEmailVerificationToken;
    }

    public function getLastLoginAt(): ?DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function getLastLoginIp(): ?string
    {
        return $this->lastLoginIp;
    }

    public function getLanguage(): string
    {
        return $this->language;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function isNewsletterSubscribed(): bool
    {
        return $this->newsletterSubscribed;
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
     * REGISTRATION
     * ============================================================ */

    /**
     * Registers a new customer.
     *
     * $displayName is optional — leave it null to defer choosing a public
     * display name until later (e.g. when the customer submits their
     * first review).
     */
    abstract public static function register(
        string $email,
        string $password,
        ?string $displayName = null
    ): static;


    /* ============================================================
     * REGISTRATION RATE LIMITING
     * ============================================================ */

    /** Max registration attempts allowed from a single IP address per hour. */
    public const REGISTRATION_RATE_LIMIT_PER_IP_PER_HOUR = 5;

    /**
     * Max registration attempts allowed in total, across every IP address
     * combined, per hour — a hard ceiling on registration volume regardless
     * of how distributed the source traffic is (a per-IP limit alone cannot
     * catch a many-IP/botnet mail-bombing attempt where each IP stays under
     * its own limit).
     */
    public const REGISTRATION_RATE_LIMIT_GLOBAL_PER_HOUR = 50;

    /**
     * True if a new registration attempt from $ipAddress is currently
     * allowed — neither the per-IP nor the global hourly ceiling above has
     * been reached. Does not record the attempt.
     */
    abstract public static function isRegistrationAllowed_CC(string $ipAddress): bool;

    /**
     * Records one registration attempt against both the per-IP and the
     * global hourly counters. Must be called for every attempt that passes
     * isRegistrationAllowed_CC(), whether or not it later succeeds or is
     * rejected by another check (CSRF/honeypot/Turnstile/validation) —
     * otherwise an attacker could bypass the limit by deliberately failing a
     * cheaper check first.
     */
    abstract public static function recordRegistrationAttempt_CC(string $ipAddress): void;


    /* ============================================================
     * AUTHENTICATION
     * ============================================================ */

    abstract public static function login(
        string $email,
        string $password
    ): ?static;

    abstract public static function logout(): void;

    abstract public static function isLoggedIn(): bool;

    abstract public static function current(): ?static;


    /* ============================================================
     * PROFILE
     * ============================================================ */

    abstract public function updateProfile(
        ?string $firstName,
        ?string $lastName,
        ?string $phone,
        ?string $country
    ): bool;

    abstract public function changeDisplayName(
        string $displayName
    ): bool;

    abstract public function changeEmail(
        string $newEmail,
        string $password
    ): bool;

    abstract public function changePassword(
        string $currentPassword,
        string $newPassword
    ): bool;


    /* ============================================================
     * EMAIL VERIFICATION
     * ============================================================ */

    abstract public function sendVerificationEmail(): bool;

    abstract public static function verifyEmail(
        string $token
    ): bool;


    /* ============================================================
     * SETTINGS
     * ============================================================ */

    abstract public function setLanguage(
        string $language
    ): bool;

    abstract public function setCurrency(
        string $currency
    ): bool;

    abstract public function subscribeNewsletter(): bool;

    abstract public function unsubscribeNewsletter(): bool;


    /* ============================================================
     * ACCOUNT MANAGEMENT
     * ============================================================ */

    abstract public function deactivate(): bool;

    abstract public function activate(): bool;

    /**
     * Soft deletes / closes the account.
     */
    abstract public function deleteAccount(): bool;

    /**
     * Restores a previously soft-deleted account.
     */
    abstract public function restoreAccount(): bool;


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    abstract public static function findById(
        int $id
    ): ?static;

    abstract public static function findByEmail(
        string $email
    ): ?static;

    abstract public static function findByDisplayName(
        string $displayName
    ): ?static;
}