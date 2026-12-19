<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;
use Rashev\CommercePHP\Base\AbstractCustomer;

/**
 * Concrete Customer model.
 *
 * MySQL / PDO implementation of {@see AbstractCustomer}.
 *
 * Bootstrap (once, during application start-up):
 *
 *     Customer::setConnection($pdo);
 *
 * The class stores the authenticated customer id in the PHP session under
 * {@see Customer::SESSION_KEY}. Sending verification / password-reset e-mails
 * is intentionally left to the application; this class only generates and
 * persists the corresponding tokens.
 */
class Customer extends AbstractCustomer
{
    private const TABLE = 'customers';

    /** Session key that holds the id of the logged-in customer. */
    public const SESSION_KEY = 'rashev_commerce_customer_id';

    /** Session key of the password fingerprint: a changed password ends all older sessions. */
    public const SESSION_AUTH_KEY_CC = 'rashev_commerce_customer_auth';

    /** Failed login attempts before the account is temporarily locked. */
    private const MAX_FAILED_LOGIN_ATTEMPTS = 5;

    /** Lock duration once the failed-attempt threshold is reached. */
    private const LOCKOUT_MINUTES = 15;

    /** Lifetime of a password-reset token. */
    private const RESET_TOKEN_TTL_MINUTES = 60;

    /** Minimum time between two reset e-mails for the same account. */
    private const RESET_RESEND_COOLDOWN_MINUTES_CC = 5;

    /** Lifetime of an e-mail verification link. */
    private const EMAIL_VERIFICATION_TTL_MINUTES = 1440; // 24 hours

    /** Minimum time between two verification e-mails to the same account. */
    private const EMAIL_VERIFICATION_RESEND_COOLDOWN_MINUTES = 5;

    /** Password hashing algorithm (same as the WMS admin User class). */
    private const PASSWORD_ALGO = PASSWORD_ARGON2ID;

    /** Argon2id cost parameters. */
    private const PASSWORD_OPTIONS = [
        'memory_cost' => 65536, // 64 MB
        'time_cost'   => 4,
        'threads'     => 3,
    ];

    private static ?PDO $connection = null;


    /* ============================================================
     * CONNECTION
     * ============================================================ */

    /**
     * Registers the PDO connection used by every persistence operation.
     */
    public static function setConnection(PDO $connection): void
    {
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        self::$connection = $connection;
    }

    public static function getConnection(): PDO
    {
        if (self::$connection === null) {
            throw new RuntimeException(
                'No PDO connection configured. Call Customer::setConnection() during bootstrap.'
            );
        }

        return self::$connection;
    }

    /**
     * WMS list: WHERE part for the customers list (soft-deleted rows are never shown).
     *
     * @param array{verified?: string, q?: string} $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private static function buildAdminWhere_CC(array $filters): array
    {
        // state: '' = every customer that is not deleted, 'active', 'blocked', 'deleted'
        $state = (string) ($filters['state'] ?? '');
        $where = match ($state) {
            'active'  => ['deleted_at IS NULL', 'active = 1'],
            'blocked' => ['deleted_at IS NULL', 'active = 0'],
            'deleted' => ['deleted_at IS NOT NULL'],
            default   => ['deleted_at IS NULL'],
        };
        $params = [];

        if (($filters['verified'] ?? '') !== '') {
            $where[] = 'email_verified = :verified';
            $params[':verified'] = (int) $filters['verified'];
        }

        $q = (string) ($filters['q'] ?? '');
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $where[] = '(email LIKE :q1 OR display_name LIKE :q2 OR first_name LIKE :q3 OR last_name LIKE :q4)';
            $params[':q1'] = $params[':q2'] = $params[':q3'] = $params[':q4'] = $like;
        }

        return [' WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * WMS list: one page of customers as plain arrays (safe columns only, newest first).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchAdmin_CC(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::buildAdminWhere_CC($filters);
        $stmt = self::getConnection()->prepare(
            'SELECT id, email, display_name, first_name, last_name, country, language,
                    active, email_verified, created_at, last_login_at, deleted_at
             FROM ' . self::TABLE . $where . '
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * WMS: one customer row by id, deleted and blocked ones included (findById() hides deleted).
     *
     * @return array<string, mixed>|null
     */
    public static function getAdminRow_CC(int $id): ?array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT id, email, display_name, first_name, last_name, active, deleted_at
             FROM ' . self::TABLE . ' WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * WMS list: total number of customers matching the filters.
     */
    public static function countAdmin_CC(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere_CC($filters);
        $stmt = self::getConnection()->prepare('SELECT COUNT(*) FROM ' . self::TABLE . $where);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * True when the e-mail belongs to a soft-deleted account (deleted_at is set).
     * findByEmail() hides such rows, so register.php uses this to recognise them.
     */
    public static function isDeletedByEmail_CC(string $email): bool
    {
        $stmt = self::getConnection()->prepare(
            'SELECT 1 FROM ' . self::TABLE . ' WHERE email = :email AND deleted_at IS NOT NULL LIMIT 1'
        );
        $stmt->execute([':email' => self::normalizeEmail($email)]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Cooldown for the "your account was deleted" notice e-mail. One atomic UPDATE:
     * returns true (and remembers the time) only if a deleted account with this
     * e-mail exists and no notice was sent in the last few minutes, so the form
     * cannot be used to e-mail-bomb an address. Reuses email_verification_sent_at
     * of the deleted row (that column is not used for deleted accounts).
     */
    public static function claimDeletedNotice_CC(string $email): bool
    {
        $now = new DateTimeImmutable();
        $limit = $now->modify('-' . self::EMAIL_VERIFICATION_RESEND_COOLDOWN_MINUTES . ' minutes');

        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET email_verification_sent_at = :now
             WHERE email = :email AND deleted_at IS NOT NULL
               AND (email_verification_sent_at IS NULL OR email_verification_sent_at <= :limit)'
        );
        $stmt->execute([
            ':now'   => self::formatDateTime($now),
            ':email' => self::normalizeEmail($email),
            ':limit' => self::formatDateTime($limit),
        ]);

        return $stmt->rowCount() === 1;
    }

    /**
     * WMS dashboard: customers registered in [$fromUtc, $toUtc) (UTC "Y-m-d H:i:s"), not deleted,
     * and how many of them have already verified the e-mail.
     *
     * @return array{created_count: int, verified_count: int}
     */
    public static function dashboardCounts_CC(string $fromUtc, string $toUtc): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT COUNT(*) AS cnt, COALESCE(SUM(email_verified = 1), 0) AS verified
             FROM ' . self::TABLE . '
             WHERE created_at >= :from AND created_at < :to AND deleted_at IS NULL'
        );
        $stmt->execute([':from' => $fromUtc, ':to' => $toUtc]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return ['created_count' => (int) $row['cnt'], 'verified_count' => (int) $row['verified']];
    }

    /** WMS: block (false) or activate (true) a customer that is not deleted. */
    public static function setActiveAdmin_CC(int $id, bool $active): bool
    {
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET active = :new_active, updated_at = :now
             WHERE id = :id AND deleted_at IS NULL AND active = :old_active'
        );
        $stmt->execute([
            ':new_active' => $active ? 1 : 0,
            ':old_active' => $active ? 0 : 1,
            ':now'        => self::formatDateTime(new DateTimeImmutable()),
            ':id'         => $id,
        ]);

        return $stmt->rowCount() === 1;
    }

    /** WMS: soft delete (deleted_at is set, the account becomes inactive). */
    public static function deleteAdmin_CC(int $id): bool
    {
        $now = self::formatDateTime(new DateTimeImmutable());
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET deleted_at = :deleted_at, active = 0, updated_at = :now
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([':deleted_at' => $now, ':now' => $now, ':id' => $id]);

        return $stmt->rowCount() === 1;
    }

    /** WMS: undo a soft delete (the account becomes active again). */
    public static function restoreAdmin_CC(int $id): bool
    {
        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET deleted_at = NULL, active = 1, updated_at = :now
             WHERE id = :id AND deleted_at IS NOT NULL'
        );
        $stmt->execute([':now' => self::formatDateTime(new DateTimeImmutable()), ':id' => $id]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Checks a public (display) name that a customer wants to use on reviews.
     * Returns null when the name is free and valid, otherwise a short message for the customer.
     * Taken = any customers row, soft-deleted ones included (they still hold the unique index);
     * the comparison is case-insensitive (column collation). The prefix "Buyer-" is reserved for guests.
     */
    public static function validatePublicName_CC(string $name): ?string
    {
        $name = trim($name);

        if (
            mb_strlen($name) < 3
            || mb_strlen($name) > 40
            || preg_match('/^[\p{L}\p{N}][\p{L}\p{N} ._-]*$/u', $name) !== 1
        ) {
            return 'Use 3 to 40 letters, digits, spaces, dots, dashes or underscores.';
        }

        if (stripos($name, 'buyer-') === 0) {
            return 'This name is reserved. Please choose another one.';
        }

        $stmt = self::getConnection()->prepare(
            'SELECT 1 FROM ' . self::TABLE . ' WHERE display_name = :name LIMIT 1'
        );
        $stmt->execute([':name' => $name]);
        if ($stmt->fetchColumn() !== false) {
            return 'This name is already taken.';
        }

        return null;
    }

    /** WMS: e-mail of a customer (deleted ones too), for confirmation messages. */
    public static function getEmailAdmin_CC(int $id): ?string
    {
        $stmt = self::getConnection()->prepare('SELECT email FROM ' . self::TABLE . ' WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $email = $stmt->fetchColumn();

        return $email === false ? null : (string) $email;
    }


    /* ============================================================
     * REGISTRATION
     * ============================================================ */

    public static function register(
        string $email,
        string $password,
        ?string $displayName = null
    ): static {
        $email = self::normalizeEmail($email);
        $displayName = self::nullableTrim($displayName);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email address.');
        }

        if ($password === '') {
            throw new InvalidArgumentException('Password must not be empty.');
        }

        if (self::findByEmail($email) !== null) {
            throw new RuntimeException('A customer with this email already exists.');
        }

        if ($displayName !== null && self::findByDisplayName($displayName) !== null) {
            throw new RuntimeException('A customer with this display name already exists.');
        }

        $now = self::formatDateTime(new DateTimeImmutable());

        $stmt = self::getConnection()->prepare(
            'INSERT INTO ' . self::TABLE . ' '
            . '(email, password_hash, display_name, language, currency, '
            . ' active, email_verified, newsletter_subscribed, failed_login_attempts, '
            . ' created_at, updated_at) '
            . 'VALUES '
            . '(:email, :password_hash, :display_name, :language, :currency, '
            . ' 1, 0, 0, 0, :created_at, :updated_at)'
        );

        try {
            $stmt->execute([
                ':email'         => $email,
                ':password_hash' => self::hashPassword_CC($password),
                ':display_name'  => $displayName,
                ':language'      => 'bg',
                ':currency'      => 'EUR',
                ':created_at'    => $now,
                ':updated_at'    => $now,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new RuntimeException(
                    'A customer with this email or display name already exists.',
                    0,
                    $e
                );
            }

            throw $e;
        }

        $customer = self::findById((int) self::getConnection()->lastInsertId());

        if ($customer === null) {
            throw new RuntimeException('Failed to load the newly registered customer.');
        }

        return $customer;
    }


    /* ============================================================
     * REGISTRATION RATE LIMITING
     * ============================================================ */

    private const RATE_LIMIT_TABLE = 'registration_attempts';

    /** Sentinel key for the site-wide (all-IPs-combined) counter row. */
    private const RATE_LIMIT_GLOBAL_KEY = '*';

    public static function isRegistrationAllowed_CC(string $ipAddress): bool
    {
        return self::rateWindowHasRoom_CC($ipAddress, self::REGISTRATION_RATE_LIMIT_PER_IP_PER_HOUR)
            && self::rateWindowHasRoom_CC(self::RATE_LIMIT_GLOBAL_KEY, self::REGISTRATION_RATE_LIMIT_GLOBAL_PER_HOUR);
    }

    public static function recordRegistrationAttempt_CC(string $ipAddress): void
    {
        self::bumpRateWindow_CC($ipAddress);
        self::bumpRateWindow_CC(self::RATE_LIMIT_GLOBAL_KEY);
    }

    /**
     * True if $key (an IP address, or RATE_LIMIT_GLOBAL_KEY) has not yet
     * reached $maxAttempts within its current one-hour window.
     */
    private static function rateWindowHasRoom_CC(string $key, int $maxAttempts): bool
    {
        $stmt = self::getConnection()->prepare(
            'SELECT attempt_count, window_started_at FROM ' . self::RATE_LIMIT_TABLE
            . ' WHERE ip_key = :ip_key'
        );
        $stmt->execute([':ip_key' => $key]);
        $row = $stmt->fetch();

        if ($row === false) {
            return true;
        }

        $windowExpired = (new DateTimeImmutable($row['window_started_at']))
            ->modify('+1 hour') <= new DateTimeImmutable();

        return $windowExpired || (int)$row['attempt_count'] < $maxAttempts;
    }

    /**
     * Increments $key's counter, starting a fresh one-hour window if the
     * previous one has expired. Single upsert statement — no separate
     * read-then-write race between concurrent requests for the same key.
     */
    private static function bumpRateWindow_CC(string $key): void
    {
        $now = self::formatDateTime(new DateTimeImmutable());
        $cutoff = self::formatDateTime((new DateTimeImmutable())->modify('-1 hour'));

        $stmt = self::getConnection()->prepare(
            'INSERT INTO ' . self::RATE_LIMIT_TABLE . ' (ip_key, attempt_count, window_started_at) '
            . 'VALUES (:ip_key, 1, :now) '
            . 'ON DUPLICATE KEY UPDATE '
            . 'attempt_count = IF(window_started_at < :cutoff, 1, attempt_count + 1), '
            . 'window_started_at = IF(window_started_at < :cutoff2, :now2, window_started_at)'
        );
        $stmt->execute([
            ':ip_key'  => $key,
            ':now'     => $now,
            ':now2'    => $now,
            ':cutoff'  => $cutoff,
            ':cutoff2' => $cutoff,
        ]);
    }


    /* ============================================================
     * AUTHENTICATION
     * ============================================================ */

    public static function login(string $email, string $password): ?static
    {
        $customer = self::findByEmail(self::normalizeEmail($email));

        // Same generic null for unknown / locked / inactive / unverified (anti-enumeration)
        if (
            $customer === null
            || $customer->isLocked()
            || !$customer->active
            || !$customer->emailVerified
        ) {
            self::equalizeLoginTiming_CC($password);

            return null;
        }

        if (!password_verify($password, $customer->passwordHash)) {
            $customer->registerFailedLogin();

            return null;
        }

        $customer->failedLoginAttempts = 0;
        $customer->lockedUntil = null;
        $customer->lastLoginAt = new DateTimeImmutable();
        $customer->lastLoginIp = self::currentIp();

        $columns = [
            'failed_login_attempts' => 0,
            'locked_until'          => null,
            'last_login_at'         => self::formatDateTime($customer->lastLoginAt),
            'last_login_ip'         => $customer->lastLoginIp,
        ];

        // Transparently upgrades legacy bcrypt hashes (or old Argon2 costs) on successful login
        if (password_needs_rehash($customer->passwordHash, self::PASSWORD_ALGO, self::PASSWORD_OPTIONS)) {
            $customer->passwordHash = self::hashPassword_CC($password);
            $columns['password_hash'] = $customer->passwordHash;
        }

        $customer->updateColumns($columns);

        self::ensureSession();
        self::regenerateSessionId_CC();
        $_SESSION[self::SESSION_KEY] = $customer->id;
        $_SESSION[self::SESSION_AUTH_KEY_CC] = self::authFingerprint_CC($customer->passwordHash);

        return $customer;
    }

    public static function logout(): void
    {
        self::ensureSession();
        unset($_SESSION[self::SESSION_KEY], $_SESSION[self::SESSION_AUTH_KEY_CC]);
        self::regenerateSessionId_CC();
    }

    public static function isLoggedIn(): bool
    {
        return self::current() !== null;
    }

    public static function current(): ?static
    {
        self::ensureSession();

        $id = filter_var($_SESSION[self::SESSION_KEY] ?? null, FILTER_VALIDATE_INT);

        if ($id === false) {
            return null;
        }

        $customer = self::findById($id);

        if ($customer === null || !$customer->active) {
            return null;
        }

        $fingerprint = $_SESSION[self::SESSION_AUTH_KEY_CC] ?? '';

        if (
            !is_string($fingerprint)
            || !hash_equals(self::authFingerprint_CC($customer->passwordHash), $fingerprint)
        ) {
            // The password was changed after this session logged in.
            self::logout();

            return null;
        }

        return $customer;
    }

    /**
     * Whether the account is currently locked due to failed login attempts.
     */
    public function isLocked(): bool
    {
        return $this->lockedUntil !== null
            && $this->lockedUntil > new DateTimeImmutable();
    }

    private function registerFailedLogin(): void
    {
        $this->failedLoginAttempts++;

        $columns = ['failed_login_attempts' => $this->failedLoginAttempts];

        if ($this->failedLoginAttempts >= self::MAX_FAILED_LOGIN_ATTEMPTS) {
            $this->lockedUntil = (new DateTimeImmutable())
                ->modify('+' . self::LOCKOUT_MINUTES . ' minutes');

            $columns['locked_until'] = self::formatDateTime($this->lockedUntil);
        }

        $this->updateColumns($columns);
    }


    /* ============================================================
     * PROFILE
     * ============================================================ */

    public function updateProfile(
        ?string $firstName,
        ?string $lastName,
        ?string $phone,
        ?string $country
    ): bool {
        $firstName = self::nullableTrim($firstName);
        $lastName = self::nullableTrim($lastName);
        $phone = self::nullableTrim($phone);
        $country = self::nullableTrim($country);

        $ok = $this->updateColumns([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'phone'      => $phone,
            'country'    => $country,
        ]);

        if ($ok) {
            $this->firstName = $firstName;
            $this->lastName = $lastName;
            $this->phone = $phone;
            $this->country = $country;
        }

        return $ok;
    }

    public function changeDisplayName(string $displayName): bool
    {
        $displayName = trim($displayName);

        if ($displayName === '') {
            throw new InvalidArgumentException('Display name must not be empty.');
        }

        $existing = self::findByDisplayName($displayName);

        if ($existing !== null && $existing->id !== $this->id) {
            throw new RuntimeException('This display name is already taken.');
        }

        $ok = $this->updateColumns(['display_name' => $displayName]);

        if ($ok) {
            $this->displayName = $displayName;
        }

        return $ok;
    }

    public function changeEmail(string $newEmail, string $password): bool
    {
        if (!password_verify($password, $this->passwordHash)) {
            throw new RuntimeException('The provided password is incorrect.');
        }

        $newEmail = self::normalizeEmail($newEmail);

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid email address.');
        }

        $existing = self::findByEmail($newEmail);

        if ($existing !== null && $existing->id !== $this->id) {
            throw new RuntimeException('This email address is already in use.');
        }

        $token = self::generateToken();
        $now = new DateTimeImmutable();
        $expiresAt = $now->modify('+' . self::EMAIL_VERIFICATION_TTL_MINUTES . ' minutes');

        $ok = $this->updateColumns([
            'email'                          => $newEmail,
            'email_verified'                 => 0,
            'email_verification_token'       => self::hashToken_CC($token),
            'email_verification_expires_at'  => self::formatDateTime($expiresAt),
            'email_verification_sent_at'     => self::formatDateTime($now),
        ]);

        if ($ok) {
            $this->email = $newEmail;
            $this->emailVerified = false;
            $this->emailVerificationToken = self::hashToken_CC($token);
            $this->plainEmailVerificationToken = $token;
            $this->emailVerificationExpiresAt = $expiresAt;
            $this->emailVerificationSentAt = $now;
        }

        return $ok;
    }

    public function changePassword(
        string $currentPassword,
        string $newPassword
    ): bool {
        if (!password_verify($currentPassword, $this->passwordHash)) {
            throw new RuntimeException('The current password is incorrect.');
        }

        if ($newPassword === '') {
            throw new InvalidArgumentException('The new password must not be empty.');
        }

        $hash = self::hashPassword_CC($newPassword);

        $ok = $this->updateColumns([
            'password_hash'             => $hash,
            'password_reset_token'      => null,
            'password_reset_expires_at' => null,
        ]);

        if ($ok) {
            $this->passwordHash = $hash;
            $this->passwordResetToken = null;
            $this->passwordResetExpiresAt = null;

            // Keep the session that changed the password logged in; all others end.
            self::ensureSession();

            if ((int) ($_SESSION[self::SESSION_KEY] ?? 0) === $this->id) {
                self::regenerateSessionId_CC();
                $_SESSION[self::SESSION_AUTH_KEY_CC] = self::authFingerprint_CC($hash);
            }
        }

        return $ok;
    }


    /* ============================================================
     * EMAIL VERIFICATION
     * ============================================================ */

    /**
     * Generates a new verification token and persists its hash. The DB
     * column never holds the raw token — only sha256(token) — so a leaked
     * backup or read-only SQL access alone can never be used to "verify" an
     * arbitrary account. The raw token is only available afterwards via
     * getEmailVerificationToken(), for the application to put in the e-mail.
     *
     * Returns false (no new token generated, nothing to e-mail) when the
     * account is already verified, or when a verification e-mail was already
     * sent within the resend cooldown window.
     */
    public function sendVerificationEmail(): bool
    {
        if ($this->emailVerified) {
            return false;
        }

        $now = new DateTimeImmutable();

        if (
            $this->emailVerificationSentAt !== null
            && $this->emailVerificationSentAt
                ->modify('+' . self::EMAIL_VERIFICATION_RESEND_COOLDOWN_MINUTES . ' minutes') > $now
        ) {
            return false;
        }

        $token = self::generateToken();
        $expiresAt = $now->modify('+' . self::EMAIL_VERIFICATION_TTL_MINUTES . ' minutes');

        $ok = $this->updateColumns([
            'email_verification_token'      => self::hashToken_CC($token),
            'email_verification_expires_at' => self::formatDateTime($expiresAt),
            'email_verification_sent_at'    => self::formatDateTime($now),
        ]);

        if ($ok) {
            $this->emailVerificationToken = self::hashToken_CC($token);
            $this->plainEmailVerificationToken = $token;
            $this->emailVerificationExpiresAt = $expiresAt;
            $this->emailVerificationSentAt = $now;
        }

        return $ok;
    }

    public static function verifyEmail(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $customer = self::findOneBy('email_verification_token', self::hashToken_CC($token));

        if ($customer === null) {
            return false;
        }

        if (
            $customer->emailVerificationExpiresAt === null
            || $customer->emailVerificationExpiresAt < new DateTimeImmutable()
        ) {
            return false;
        }

        $ok = $customer->updateColumns([
            'email_verified'                => 1,
            'email_verification_token'      => null,
            'email_verification_expires_at' => null,
        ]);

        if ($ok) {
            $customer->emailVerified = true;
            $customer->emailVerificationToken = null;
            $customer->emailVerificationExpiresAt = null;
        }

        return $ok;
    }


    /* ============================================================
     * PASSWORD RESET
     * ============================================================ */

    /**
     * Starts a password reset for an active, verified account and returns the RAW token
     * that the application must e-mail to the customer. Only the SHA-256 hash is stored.
     *
     * Returns null (nothing to send) when the account does not exist, is blocked or
     * unverified, or when a reset link was already issued within the resend cooldown.
     * The caller must show the same screen in every case (anti-enumeration).
     */
    public static function requestPasswordReset_CC(string $email): ?string
    {
        $customer = self::findByEmail(self::normalizeEmail($email));

        if ($customer === null || !$customer->active || !$customer->emailVerified) {
            return null;
        }

        $now = new DateTimeImmutable();

        // The issue time is the expiry minus the TTL, so no extra column is needed.
        if ($customer->passwordResetExpiresAt !== null) {
            $issuedAt = $customer->passwordResetExpiresAt
                ->modify('-' . self::RESET_TOKEN_TTL_MINUTES . ' minutes');

            if ($issuedAt->modify('+' . self::RESET_RESEND_COOLDOWN_MINUTES_CC . ' minutes') > $now) {
                return null;
            }
        }

        $token = self::generateToken();
        $expiresAt = $now->modify('+' . self::RESET_TOKEN_TTL_MINUTES . ' minutes');

        $ok = $customer->updateColumns([
            'password_reset_token'      => self::hashToken_CC($token),
            'password_reset_expires_at' => self::formatDateTime($expiresAt),
        ]);

        return $ok ? $token : null;
    }

    /** True if the raw reset token matches a stored, not yet expired reset request. */
    public static function isPasswordResetTokenValid_CC(string $token): bool
    {
        return self::findByResetToken_CC($token) !== null;
    }

    /**
     * Sets a new password with a raw reset token and invalidates the token.
     * Also clears failed-login counters and an active lock. Returns false for an
     * unknown, expired or already used token. Password rules (length, strength) are
     * checked by the caller.
     */
    public static function resetPassword_CC(string $token, string $newPassword): bool
    {
        if ($newPassword === '') {
            throw new InvalidArgumentException('The new password must not be empty.');
        }

        $customer = self::findByResetToken_CC($token);

        if ($customer === null) {
            return false;
        }

        return $customer->updateColumns([
            'password_hash'             => self::hashPassword_CC($newPassword),
            'password_reset_token'      => null,
            'password_reset_expires_at' => null,
            'failed_login_attempts'     => 0,
            'locked_until'              => null,
        ]);
    }

    /** Active, verified, not deleted account whose reset token (hash) matches and has not expired. */
    private static function findByResetToken_CC(string $token): ?static
    {
        if ($token === '') {
            return null;
        }

        $customer = self::findOneBy('password_reset_token', self::hashToken_CC($token));

        if (
            $customer === null
            || !$customer->active
            || !$customer->emailVerified
            || $customer->passwordResetExpiresAt === null
            || $customer->passwordResetExpiresAt < new DateTimeImmutable()
        ) {
            return null;
        }

        return $customer;
    }


    /* ============================================================
     * SETTINGS
     * ============================================================ */

    public function setLanguage(string $language): bool
    {
        $language = strtolower(trim($language));

        if (preg_match('/^[a-z]{2}$/', $language) !== 1) {
            throw new InvalidArgumentException('Language must be a two-letter ISO code.');
        }

        $ok = $this->updateColumns(['language' => $language]);

        if ($ok) {
            $this->language = $language;
        }

        return $ok;
    }

    public function setCurrency(string $currency): bool
    {
        $currency = strtoupper(trim($currency));

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Currency must be a three-letter ISO code.');
        }

        $ok = $this->updateColumns(['currency' => $currency]);

        if ($ok) {
            $this->currency = $currency;
        }

        return $ok;
    }

    public function subscribeNewsletter(): bool
    {
        $ok = $this->updateColumns(['newsletter_subscribed' => 1]);

        if ($ok) {
            $this->newsletterSubscribed = true;
        }

        return $ok;
    }

    public function unsubscribeNewsletter(): bool
    {
        $ok = $this->updateColumns(['newsletter_subscribed' => 0]);

        if ($ok) {
            $this->newsletterSubscribed = false;
        }

        return $ok;
    }


    /* ============================================================
     * ACCOUNT MANAGEMENT
     * ============================================================ */

    public function deactivate(): bool
    {
        $ok = $this->updateColumns(['active' => 0]);

        if ($ok) {
            $this->active = false;
        }

        return $ok;
    }

    public function activate(): bool
    {
        $ok = $this->updateColumns(['active' => 1]);

        if ($ok) {
            $this->active = true;
        }

        return $ok;
    }

    public function deleteAccount(): bool
    {
        $now = new DateTimeImmutable();

        $ok = $this->updateColumns([
            'deleted_at' => self::formatDateTime($now),
            'active'     => 0,
        ]);

        if ($ok) {
            $this->deletedAt = $now;
            $this->active = false;

            self::ensureSession();

            if ((int) ($_SESSION[self::SESSION_KEY] ?? 0) === $this->id) {
                unset($_SESSION[self::SESSION_KEY]);
            }
        }

        return $ok;
    }

    public function restoreAccount(): bool
    {
        $ok = $this->updateColumns([
            'deleted_at' => null,
            'active'     => 1,
        ]);

        if ($ok) {
            $this->deletedAt = null;
            $this->active = true;
        }

        return $ok;
    }


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    public static function findById(int $id): ?static
    {
        return self::findOneBy('id', $id);
    }

    public static function findByEmail(string $email): ?static
    {
        return self::findOneBy('email', self::normalizeEmail($email));
    }

    public static function findByDisplayName(string $displayName): ?static
    {
        return self::findOneBy('display_name', trim($displayName));
    }

    /**
     * Loads a single non-deleted customer by an indexed column.
     *
     * $column is always an internal, hard-coded value, never user input.
     */
    private static function findOneBy(string $column, int|string $value): ?static
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE
            . " WHERE {$column} = :value AND deleted_at IS NULL LIMIT 1"
        );

        $stmt->bindValue(':value', $value, self::paramType($value));
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : static::hydrate($row);
    }


    /* ============================================================
     * PERSISTENCE HELPERS
     * ============================================================ */

    /**
     * Applies a partial UPDATE to this customer's row.
     *
     * `updated_at` is always refreshed. Keys are internal column names.
     *
     * @param array<string, scalar|null> $columns
     */
    private function updateColumns(array $columns): bool
    {
        if ($this->id === null) {
            throw new RuntimeException('Cannot update a customer without an id.');
        }

        $now = new DateTimeImmutable();
        $columns['updated_at'] = self::formatDateTime($now);

        $assignments = implode(', ', array_map(
            static fn (string $column): string => "{$column} = :{$column}",
            array_keys($columns)
        ));

        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . " SET {$assignments} WHERE id = :id"
        );

        foreach ($columns as $column => $value) {
            $stmt->bindValue(':' . $column, $value, self::paramType($value));
        }

        $stmt->bindValue(':id', $this->id, PDO::PARAM_INT);

        $ok = $stmt->execute();

        if ($ok) {
            $this->updatedAt = $now;
        }

        return $ok;
    }

    /**
     * Builds a fresh instance from a raw database row.
     */
    protected static function hydrate(array $row): static
    {
        $customer = new static();

        $customer->id = (int) $row['id'];
        $customer->email = (string) $row['email'];
        $customer->passwordHash = (string) $row['password_hash'];
        $customer->displayName = (string) $row['display_name'];

        $customer->firstName = self::nullableString($row['first_name'] ?? null);
        $customer->lastName = self::nullableString($row['last_name'] ?? null);
        $customer->phone = self::nullableString($row['phone'] ?? null);
        $customer->country = self::nullableString($row['country'] ?? null);

        $customer->active = (bool) (int) $row['active'];
        $customer->emailVerified = (bool) (int) $row['email_verified'];
        $customer->emailVerificationToken = self::nullableString($row['email_verification_token'] ?? null);
        $customer->emailVerificationExpiresAt = self::parseDateTime($row['email_verification_expires_at'] ?? null);
        $customer->emailVerificationSentAt = self::parseDateTime($row['email_verification_sent_at'] ?? null);

        $customer->passwordResetToken = self::nullableString($row['password_reset_token'] ?? null);
        $customer->passwordResetExpiresAt = self::parseDateTime($row['password_reset_expires_at'] ?? null);

        $customer->failedLoginAttempts = (int) ($row['failed_login_attempts'] ?? 0);
        $customer->lockedUntil = self::parseDateTime($row['locked_until'] ?? null);

        $customer->lastLoginAt = self::parseDateTime($row['last_login_at'] ?? null);
        $customer->lastLoginIp = self::nullableString($row['last_login_ip'] ?? null);

        $customer->language = (string) ($row['language'] ?? 'bg');
        $customer->currency = (string) ($row['currency'] ?? 'EUR');

        $customer->newsletterSubscribed = (bool) (int) ($row['newsletter_subscribed'] ?? 0);

        $customer->termsAcceptedAt = self::parseDateTime($row['terms_accepted_at'] ?? null);
        $customer->termsVersion = self::nullableString($row['terms_version'] ?? null);
        $customer->privacyAcceptedAt = self::parseDateTime($row['privacy_accepted_at'] ?? null);

        $customer->createdAt = self::parseDateTime($row['created_at'] ?? null);
        $customer->updatedAt = self::parseDateTime($row['updated_at'] ?? null);
        $customer->deletedAt = self::parseDateTime($row['deleted_at'] ?? null);

        return $customer;
    }


    /* ============================================================
     * INTERNAL UTILITIES
     * ============================================================ */

    private static function paramType(mixed $value): int
    {
        return match (true) {
            $value === null => PDO::PARAM_NULL,
            is_bool($value) => PDO::PARAM_BOOL,
            is_int($value)  => PDO::PARAM_INT,
            default         => PDO::PARAM_STR,
        };
    }

    private static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    private static function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        return $value === '' ? null : $value;
    }

    private static function generateToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    /**
     * Hashes a raw verification/reset token for DB storage/lookup. Plain
     * SHA-256 (not password_hash/Argon2) is deliberate here: the input is
     * already a 256-bit random value, not a low-entropy user password, so a
     * fast, deterministic hash is both sufficient and required for an
     * equality lookup by column.
     */
    private static function hashToken_CC(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * Hashes a customer password with Argon2id.
     * Salt is generated internally by password_hash().
     */
    private static function hashPassword_CC(string $password): string
    {
        return password_hash($password, self::PASSWORD_ALGO, self::PASSWORD_OPTIONS);
    }

    /**
     * Burns the same CPU/memory cost as a real password check, so a rejected
     * login (unknown / locked / inactive / unverified account) takes as long
     * as a wrong-password attempt and response timing does not reveal whether
     * an email is registered.
     *
     * One Argon2id hash with the same options costs the same as one
     * password_verify() against a stored hash; the result is discarded.
     */
    private static function equalizeLoginTiming_CC(string $password): void
    {
        self::hashPassword_CC($password);
    }

    private static function formatDateTime(?DateTimeImmutable $dateTime): ?string
    {
        return $dateTime?->format('Y-m-d H:i:s');
    }

    private static function parseDateTime(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '' || $value === '0000-00-00 00:00:00') {
            return null;
        }

        return new DateTimeImmutable($value);
    }

    private static function currentIp(): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        return is_string($ip) && $ip !== '' ? $ip : null;
    }

    private static function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
    }

    /**
     * Issues a new session ID and deletes the old one, keeping the session data.
     * Called whenever the login state changes (protection against session fixation).
     */
    private static function regenerateSessionId_CC(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    private static function authFingerprint_CC(string $passwordHash): string
    {
        return hash('sha256', $passwordHash);
    }
}
