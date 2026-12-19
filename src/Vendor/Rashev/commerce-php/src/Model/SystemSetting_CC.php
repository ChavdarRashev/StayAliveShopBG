<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Key/value system settings (table `system_settings`, shared by all sites).
 *
 * Checkbox settings are stored as '1' / '0'. A missing row means "use the
 * default given by the caller". The PDO connection is passed in on every call.
 */
final class SystemSetting_CC
{
    private const TABLE = 'system_settings';

    /** 1 = only buyers may review a product, 0 = every registered customer. */
    public const REVIEWS_BUYERS_ONLY = 'reviews_buyers_only';

    private function __construct()
    {
    }

    public static function getBool_CC(PDO $pdo, string $key, bool $default): bool
    {
        $stmt = $pdo->prepare('SELECT setting_value FROM ' . self::TABLE . ' WHERE setting_key = :key');
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();

        if ($value === false) {
            return $default;
        }

        return (string) $value === '1';
    }

    public static function setBool_CC(PDO $pdo, string $key, bool $value): void
    {
        $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
        $stmt = $pdo->prepare(
            'INSERT INTO ' . self::TABLE . ' (setting_key, setting_value, updated_at)
             VALUES (:key, :value, :now)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at)'
        );
        $stmt->execute([':key' => $key, ':value' => $value ? '1' : '0', ':now' => $now]);
    }

    /** Text setting (for example a list of e-mail addresses); $default when the row is missing. */
    public static function getString_CC(PDO $pdo, string $key, string $default = ''): string
    {
        $stmt = $pdo->prepare('SELECT setting_value FROM ' . self::TABLE . ' WHERE setting_key = :key');
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    /** True when only buyers may review (default: true). */
    public static function reviewsBuyersOnly_CC(PDO $pdo): bool
    {
        return self::getBool_CC($pdo, self::REVIEWS_BUYERS_ONLY, true);
    }
}
