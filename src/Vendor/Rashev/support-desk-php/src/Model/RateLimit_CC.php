<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Model;

use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * Persistent fixed-window rate limiter (table `support_rate_limits`).
 *
 * Every call to hit_CC() counts as one attempt, so a client that keeps
 * hammering the form stays blocked until its window ends.
 *
 *     if (!RateLimit_CC::hit_CC($pdo, 'ip:' . $ip, 5, 3600)) { ... too many requests ... }
 */
final class RateLimit_CC
{
    private function __construct()
    {
    }

    /**
     * Registers one attempt for $key.
     *
     * @return bool true while the attempt is within $maxAttempts per $windowSeconds
     */
    public static function hit_CC(PDO $pdo, string $key, int $maxAttempts, int $windowSeconds): bool
    {
        $utc = new DateTimeZone('UTC');
        $now = (new DateTimeImmutable('now', $utc))->format('Y-m-d H:i:s');
        $cutoff = (new DateTimeImmutable('now', $utc))->modify('-' . $windowSeconds . ' seconds')->format('Y-m-d H:i:s');
        $key = substr($key, 0, 100);

        // One upsert: a new key starts a window, an expired window restarts it.
        $stmt = $pdo->prepare(
            'INSERT INTO support_rate_limits (limit_key, attempt_count, window_started_at)
             VALUES (:key, 1, :now)
             ON DUPLICATE KEY UPDATE
                attempt_count = IF(window_started_at < :cutoff, 1, attempt_count + 1),
                window_started_at = IF(window_started_at < :cutoff2, :now2, window_started_at)'
        );
        $stmt->execute([
            ':key'     => $key,
            ':now'     => $now,
            ':cutoff'  => $cutoff,
            ':cutoff2' => $cutoff,
            ':now2'    => $now,
        ]);

        $stmt = $pdo->prepare('SELECT attempt_count FROM support_rate_limits WHERE limit_key = :key');
        $stmt->execute([':key' => $key]);

        return (int) $stmt->fetchColumn() <= $maxAttempts;
    }

    /** Removes windows that ended long ago (call from a cron job or occasionally). */
    public static function purge_CC(PDO $pdo, int $olderThanSeconds = 86400): void
    {
        $cutoff = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->modify('-' . $olderThanSeconds . ' seconds')
            ->format('Y-m-d H:i:s');
        $stmt = $pdo->prepare('DELETE FROM support_rate_limits WHERE window_started_at < :cutoff');
        $stmt->execute([':cutoff' => $cutoff]);
    }
}
