<?php

declare(strict_types=1);

namespace Rashev\SupportDesk\Base;

use DateTimeImmutable;
use DateTimeZone;

/**
 * UTC time helpers shared by the package classes (a trait instead of a static call to
 * another class: every user class gets its own copy of the two methods).
 *
 * All DATETIME columns of the package hold UTC.
 */
trait UtcTimeTrait_CC
{
    /** Current UTC time in the DATETIME format used by every table. */
    protected static function now_CC(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** UTC DATETIME string from the database to an immutable date. */
    protected static function toDate_CC(?string $value): ?DateTimeImmutable
    {
        return $value === null ? null : new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
