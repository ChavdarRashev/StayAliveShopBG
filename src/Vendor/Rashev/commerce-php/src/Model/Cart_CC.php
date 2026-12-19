<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;
use PDOException;
use Rashev\CommercePHP\Base\AbstractCart;

/**
 * Cart model (tables `carts`, `cart_items`).
 *
 * A guest cart (customer_id NULL) and the cart of a registered Customer (one per
 * Customer) are the same thing. Only the SHA-256 hash of the cart token is stored.
 * A cart that was not changed for 90 days is treated as missing (the cron script
 * deletes it for good). All DATETIME values are stored in UTC.
 *
 * No stock is reserved and no stock is checked here, except in refresh_CC().
 *
 * Usage:
 *
 *     $cart = new Cart_CC($pdo);
 *     if (!$cart->loadByToken_CC($token)) {
 *         $cart->create_CC($newToken);          // first visit
 *     }
 *     $cart->add($variantId, 1, '25.00');
 *
 * Until a load/create succeeds the object is "not loaded" (id is null) and the
 * line operations throw a LogicException.
 */
class Cart_CC extends AbstractCart
{
    private readonly PDO $pdo;

    /** The connection attributes are not changed: the old item code needs its own fetch mode. */
    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private static function now_CC(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** A cart changed before this moment is expired. */
    private static function expiryLimit_CC(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('UTC')))
            ->sub(new DateInterval('P' . self::LIFETIME_DAYS . 'D'))
            ->format('Y-m-d H:i:s');
    }

    /** Only the hash of the token is stored in the database. */
    private static function hash_CC(string $token): string
    {
        return hash('sha256', $token);
    }

    /** A token is 64 hexadecimal characters (256 bits). */
    private static function isValidToken_CC(string $token): bool
    {
        return strlen($token) === 64 && ctype_xdigit($token);
    }

    /** Money as a decimal string with exactly two decimals, or null if it is not a valid amount. */
    private static function normalizeMoney_CC(string $amount): ?string
    {
        if (preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/', $amount, $m) !== 1) {
            return null;
        }

        return ltrim($m[1], '0') === '' ? '0.' . str_pad($m[2] ?? '', 2, '0') : ltrim($m[1], '0') . '.' . str_pad($m[2] ?? '', 2, '0');
    }

    private function requireLoaded(): void
    {
        if ($this->id === null) {
            throw new LogicException('Cart is not loaded.');
        }
    }

    /** Sets updated_at: the 90 days are counted from the last change. */
    private function touch_CC(): void
    {
        $now = self::now_CC();

        $this->pdo
            ->prepare('UPDATE carts SET updated_at = :now WHERE id = :id')
            ->execute([':now' => $now, ':id' => $this->id]);

        $this->updatedAt = new DateTimeImmutable($now, new DateTimeZone('UTC'));
    }


    /* ============================================================
     * LOAD / CREATE
     * ============================================================ */

    /**
     * Returns false when the cart could not be created. If a Customer already has a
     * cart (a double request), the new token is not stored and false is returned too.
     */
    public function create_CC(string $token, ?int $customerId = null): bool
    {
        if (!self::isValidToken_CC($token)) {
            return false;
        }

        $now = self::now_CC();

        // The unique keys keep one cart per token and one cart per Customer.
        $stmt = $this->pdo->prepare(
            'INSERT INTO carts (token_hash, customer_id, created_at, updated_at)
             VALUES (:hash, :customer, :created, :updated)
             ON DUPLICATE KEY UPDATE id = id'
        );
        $stmt->execute([
            ':hash'     => self::hash_CC($token),
            ':customer' => $customerId,
            ':created'  => $now,
            ':updated'  => $now,
        ]);

        return $this->loadByToken_CC($token);
    }

    public function loadByToken_CC(string $token): bool
    {
        if (!self::isValidToken_CC($token)) {
            return false;
        }

        $stmt = $this->pdo->prepare(
            'SELECT * FROM carts
             WHERE token_hash = :hash
             AND updated_at >= :limit
             LIMIT 1'
        );
        $stmt->execute([':hash' => self::hash_CC($token), ':limit' => self::expiryLimit_CC()]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return false;
        }

        $this->hydrate_CC($row);

        return true;
    }

    public function loadByCustomer_CC(int $customerId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM carts
             WHERE customer_id = :customer
             AND updated_at >= :limit
             LIMIT 1'
        );
        $stmt->execute([':customer' => $customerId, ':limit' => self::expiryLimit_CC()]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return false;
        }

        $this->hydrate_CC($row);

        return true;
    }

    private function loadById_CC(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT * FROM carts WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return false;
        }

        $this->hydrate_CC($row);

        return true;
    }

    /** Fills this object from a `carts` row. */
    private function hydrate_CC(array $row): void
    {
        $utc = new DateTimeZone('UTC');

        $this->id         = (int) $row['id'];
        $this->customerId = $row['customer_id'] === null ? null : (int) $row['customer_id'];
        $this->createdAt  = new DateTimeImmutable($row['created_at'], $utc);
        $this->updatedAt  = new DateTimeImmutable($row['updated_at'], $utc);
    }


    /* ============================================================
     * LINES
     * ============================================================ */

    /** Returns false for a quantity below 1 or an invalid price. Stock is NOT checked. */
    public function add(int $variantId, int $quantity, string $unitPrice): bool
    {
        $this->requireLoaded();

        $price = self::normalizeMoney_CC($unitPrice);

        if ($quantity < 1 || $variantId < 1 || $price === null) {
            return false;
        }

        $now = self::now_CC();

        // A second click on the same variant sums the quantities.
        $stmt = $this->pdo->prepare(
            'INSERT INTO cart_items (cart_id, variant_id, quantity, unit_price, created_at, updated_at)
             VALUES (:cart, :variant, :quantity, :price, :created, :updated)
             ON DUPLICATE KEY UPDATE
                 quantity   = LEAST(quantity + VALUES(quantity), :max),
                 unit_price = VALUES(unit_price),
                 updated_at = VALUES(updated_at)'
        );
        $stmt->execute([
            ':cart'     => $this->id,
            ':variant'  => $variantId,
            ':quantity' => min($quantity, self::MAX_QUANTITY),
            ':price'    => $price,
            ':created'  => $now,
            ':updated'  => $now,
            ':max'      => self::MAX_QUANTITY,
        ]);

        $this->touch_CC();

        return true;
    }

    /** A quantity of 0 or less removes the line. Returns false when there is no such line. */
    public function setQuantity(int $variantId, int $quantity): bool
    {
        $this->requireLoaded();

        if ($quantity < 1) {
            return $this->remove($variantId);
        }

        $stmt = $this->pdo->prepare(
            'UPDATE cart_items SET quantity = :quantity, updated_at = :now
             WHERE cart_id = :cart AND variant_id = :variant'
        );
        $stmt->execute([
            ':quantity' => min($quantity, self::MAX_QUANTITY),
            ':now'      => self::now_CC(),
            ':cart'     => $this->id,
            ':variant'  => $variantId,
        ]);

        // rowCount() is 0 when the quantity did not change, so the line is checked too.
        if ($stmt->rowCount() === 0 && !$this->hasLine_CC($variantId)) {
            return false;
        }

        $this->touch_CC();

        return true;
    }

    public function remove(int $variantId): bool
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare('DELETE FROM cart_items WHERE cart_id = :cart AND variant_id = :variant');
        $stmt->execute([':cart' => $this->id, ':variant' => $variantId]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->touch_CC();

        return true;
    }

    public function clear(): bool
    {
        $this->requireLoaded();

        $this->pdo
            ->prepare('DELETE FROM cart_items WHERE cart_id = :cart')
            ->execute([':cart' => $this->id]);

        $this->touch_CC();

        return true;
    }

    private function hasLine_CC(int $variantId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM cart_items WHERE cart_id = :cart AND variant_id = :variant');
        $stmt->execute([':cart' => $this->id, ':variant' => $variantId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Newest first.
     *
     * @return array<int, array{variant_id: int, quantity: int, unit_price: string, added_at: DateTimeImmutable}>
     */
    public function getItems(): array
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'SELECT variant_id, quantity, unit_price, created_at FROM cart_items
             WHERE cart_id = :cart ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([':cart' => $this->id]);
        $utc = new DateTimeZone('UTC');

        return array_map(
            static fn (array $row): array => [
                'variant_id' => (int) $row['variant_id'],
                'quantity'   => (int) $row['quantity'],
                'unit_price' => (string) $row['unit_price'],
                'added_at'   => new DateTimeImmutable($row['created_at'], $utc),
            ],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** Sum of the quantities (pieces), not the number of lines. */
    public function count(): int
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE cart_id = :cart');
        $stmt->execute([':cart' => $this->id]);

        return (int) $stmt->fetchColumn();
    }


    /* ============================================================
     * PRICE AND AVAILABILITY
     * ============================================================ */

    /**
     * A variant with in_stock <= 0 is removed like a variant that is no longer sold.
     * For a product that may be ordered without stock (pre-order) the host application
     * should give a big in_stock value.
     */
    public function refresh_CC(array $current): array
    {
        $this->requireLoaded();

        $changes = [];

        $this->pdo->beginTransaction();

        try {
            foreach ($this->getItems() as $line) {
                $variantId = $line['variant_id'];
                $data      = $current[$variantId] ?? null;
                $inStock   = $data === null ? 0 : (int) $data['in_stock'];
                $newPrice  = $data === null ? null : self::normalizeMoney_CC((string) $data['price']);

                if ($data === null || $inStock < 1 || $newPrice === null) {
                    $this->pdo
                        ->prepare('DELETE FROM cart_items WHERE cart_id = :cart AND variant_id = :variant')
                        ->execute([':cart' => $this->id, ':variant' => $variantId]);

                    $changes[] = [
                        'variant_id' => $variantId,
                        'change'     => 'removed',
                        'old'        => (string) $line['quantity'],
                        'new'        => '0',
                    ];

                    continue;
                }

                $quantity = min($line['quantity'], $inStock);

                if ($newPrice !== $line['unit_price'] || $quantity !== $line['quantity']) {
                    $this->pdo
                        ->prepare(
                            'UPDATE cart_items SET quantity = :quantity, unit_price = :price, updated_at = :now
                             WHERE cart_id = :cart AND variant_id = :variant'
                        )
                        ->execute([
                            ':quantity' => $quantity,
                            ':price'    => $newPrice,
                            ':now'      => self::now_CC(),
                            ':cart'     => $this->id,
                            ':variant'  => $variantId,
                        ]);
                }

                if ($newPrice !== $line['unit_price']) {
                    $changes[] = [
                        'variant_id' => $variantId,
                        'change'     => 'price',
                        'old'        => $line['unit_price'],
                        'new'        => $newPrice,
                    ];
                }

                if ($quantity !== $line['quantity']) {
                    $changes[] = [
                        'variant_id' => $variantId,
                        'change'     => 'quantity',
                        'old'        => (string) $line['quantity'],
                        'new'        => (string) $quantity,
                    ];
                }
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();

            throw $e;
        }

        if ($changes !== []) {
            $this->touch_CC();
        }

        return $changes;
    }


    /* ============================================================
     * CLEANUP (cron)
     * ============================================================ */

    /** Number of carts (guest and registered) not changed for 90 days. Works on an empty object. */
    public function countExpired_CC(): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM carts WHERE updated_at < :limit');
        $stmt->execute([':limit' => self::expiryLimit_CC()]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Deletes the carts not changed for 90 days, with their lines (ON DELETE CASCADE).
     * Works in small batches so the table is never locked for long. Returns the number deleted.
     */
    public function deleteExpired_CC(int $batchSize = 1000): int
    {
        $limit   = self::expiryLimit_CC();
        $deleted = 0;

        do {
            // LIMIT is an integer written by us, not user input (it cannot be a bound parameter here).
            $stmt = $this->pdo->prepare('DELETE FROM carts WHERE updated_at < :limit LIMIT ' . max(1, $batchSize));
            $stmt->execute([':limit' => $limit]);

            $count    = $stmt->rowCount();
            $deleted += $count;
        } while ($count >= max(1, $batchSize));

        return $deleted;
    }


    /* ============================================================
     * OWNER
     * ============================================================ */

    public function attachToCustomer_CC(int $customerId, string $newToken): bool
    {
        $this->requireLoaded();

        if ($customerId < 1 || !self::isValidToken_CC($newToken)) {
            return false;
        }

        $newHash = self::hash_CC($newToken);
        $now     = self::now_CC();
        $wasId   = $this->id;
        $wasGuest = $this->customerId === null;

        $this->pdo->beginTransaction();

        try {
            // The cart the Customer already has (locked, so two logins at once do not collide).
            $stmt = $this->pdo->prepare('SELECT id FROM carts WHERE customer_id = :customer LIMIT 1 FOR UPDATE');
            $stmt->execute([':customer' => $customerId]);
            $ownId = $stmt->fetchColumn();
            $ownId = $ownId === false ? null : (int) $ownId;

            if ($ownId === null && $wasGuest) {
                // The guest cart becomes the cart of the Customer: no new row.
                $this->pdo
                    ->prepare('UPDATE carts SET customer_id = :customer, token_hash = :hash, updated_at = :now WHERE id = :id')
                    ->execute([':customer' => $customerId, ':hash' => $newHash, ':now' => $now, ':id' => $wasId]);

                $targetId = $wasId;
            } elseif ($ownId === null) {
                // The cart found by the cookie belongs to another Customer: it stays untouched.
                $this->pdo
                    ->prepare(
                        'INSERT INTO carts (token_hash, customer_id, created_at, updated_at)
                         VALUES (:hash, :customer, :created, :updated)'
                    )
                    ->execute([':hash' => $newHash, ':customer' => $customerId, ':created' => $now, ':updated' => $now]);

                $targetId = (int) $this->pdo->lastInsertId();
            } else {
                if ($wasGuest) {
                    // The bigger quantity of the two stays; the price of the Customer's line stays.
                    // The guest lines are read through a derived table with other column names: without it
                    // "cart_items.quantity" below is ambiguous (error 1052) and the whole merge is rolled back.
                    $this->pdo
                        ->prepare(
                            'INSERT INTO cart_items (cart_id, variant_id, quantity, unit_price, created_at, updated_at)
                             SELECT :target, g.g_variant, g.g_quantity, g.g_price, g.g_created, :now
                             FROM (SELECT variant_id AS g_variant, quantity AS g_quantity,
                                          unit_price AS g_price, created_at AS g_created
                                   FROM cart_items WHERE cart_id = :guest) AS g
                             ON DUPLICATE KEY UPDATE
                                 quantity   = GREATEST(cart_items.quantity, VALUES(quantity)),
                                 updated_at = VALUES(updated_at)'
                        )
                        ->execute([':target' => $ownId, ':now' => $now, ':guest' => $wasId]);

                    // The lines of the guest cart go with it (ON DELETE CASCADE).
                    $this->pdo
                        ->prepare('DELETE FROM carts WHERE id = :id AND customer_id IS NULL')
                        ->execute([':id' => $wasId]);
                }

                // Only the token changes (the cart was already the Customer's, or after the merge).
                $this->pdo
                    ->prepare('UPDATE carts SET token_hash = :hash, updated_at = :now WHERE id = :id')
                    ->execute([':hash' => $newHash, ':now' => $now, ':id' => $ownId]);

                $targetId = $ownId;
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            $this->pdo->rollBack();

            // Duplicate key: another request was faster. The caller may load the cart again.
            if ($e->getCode() === '23000') {
                return false;
            }

            throw $e;
        }

        return $this->loadById_CC($targetId);
    }
}
