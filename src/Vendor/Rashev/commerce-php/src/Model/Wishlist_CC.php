<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;
use Rashev\CommercePHP\Base\AbstractWishlist;

/**
 * Wishlist model (tables `wishlists`, `wishlist_items`).
 *
 * Every customer has exactly one list, "My Wishlist". It is created automatically
 * and cannot be renamed or deleted; only products are added and removed.
 * All DATETIME values are stored in UTC.
 *
 * Usage:
 *
 *     $wishlist = new Wishlist_CC($pdo);
 *     if (!$wishlist->loadDefault_CC($customerId)) {
 *         $wishlist->create_CC($customerId);   // first use
 *     }
 *     $wishlist->add($productId);
 *
 * Until a load/create succeeds the object is "not loaded" (id is null) and
 * the product operations throw a LogicException.
 */
class Wishlist_CC extends AbstractWishlist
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

    private function requireLoaded(): void
    {
        if ($this->id === null) {
            throw new LogicException('Wishlist is not loaded.');
        }
    }


    /* ============================================================
     * LOAD / CREATE
     * ============================================================ */

    /** Creates the customer's list (once) and loads it into this object. */
    public function create_CC(int $customerId, string $name = 'My Wishlist'): bool
    {
        $now = self::now_CC();

        // Safe against a double click: the unique key keeps one default list per customer.
        $stmt = $this->pdo->prepare(
            'INSERT INTO wishlists (customer_id, name, is_default, created_at, updated_at)
             VALUES (:customer, :name, 1, :created, :updated)
             ON DUPLICATE KEY UPDATE id = id'
        );
        $stmt->execute([
            ':customer' => $customerId,
            ':name'     => $name,
            ':created'  => $now,
            ':updated'  => $now,
        ]);

        return $this->loadDefault_CC($customerId);
    }

    public function loadDefault_CC(int $customerId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM wishlists
             WHERE customer_id = :customer_id
             AND is_default = 1
             AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':customer_id' => $customerId]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return false;
        }

        $this->hydrate_CC($row);

        return true;
    }

    public function loadById_CC(int $id): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM wishlists
             WHERE id = :id
             AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return false;
        }

        $this->hydrate_CC($row);

        return true;
    }

    /** Fills this object from a `wishlists` row. */
    private function hydrate_CC(array $row): void
    {
        $utc = new DateTimeZone('UTC');

        $this->id         = (int) $row['id'];
        $this->customerId = (int) $row['customer_id'];
        $this->name       = (string) $row['name'];
        $this->default    = (int) $row['is_default'] === 1;
        $this->createdAt  = new DateTimeImmutable($row['created_at'], $utc);
        $this->updatedAt  = new DateTimeImmutable($row['updated_at'], $utc);
        $this->deletedAt  = null;
    }


    /* ============================================================
     * PRODUCTS
     * ============================================================ */

    /** Returns false when the product was already in the list. */
    public function add(int $productId): bool
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO wishlist_items (wishlist_id, product_id, created_at)
             VALUES (:list, :product, :created)'
        );
        $stmt->execute([':list' => $this->id, ':product' => $productId, ':created' => self::now_CC()]);

        return $stmt->rowCount() === 1;
    }

    public function remove(int $productId): bool
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'DELETE FROM wishlist_items WHERE wishlist_id = :list AND product_id = :product'
        );
        $stmt->execute([':list' => $this->id, ':product' => $productId]);

        return $stmt->rowCount() === 1;
    }

    public function contains(int $productId): bool
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM wishlist_items WHERE wishlist_id = :list AND product_id = :product'
        );
        $stmt->execute([':list' => $this->id, ':product' => $productId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Newest first, so the first added product is at the bottom.
     *
     * @return array<int, array{product_id: int, added_at: DateTimeImmutable}>
     */
    public function getItems(): array
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'SELECT product_id, created_at FROM wishlist_items
             WHERE wishlist_id = :list ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute([':list' => $this->id]);
        $utc = new DateTimeZone('UTC');

        return array_map(
            static fn (array $row): array => [
                'product_id' => (int) $row['product_id'],
                'added_at'   => new DateTimeImmutable($row['created_at'], $utc),
            ],
            $stmt->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    public function count(): int
    {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM wishlist_items WHERE wishlist_id = :list');
        $stmt->execute([':list' => $this->id]);

        return (int) $stmt->fetchColumn();
    }

    public function clear(): bool
    {
        $this->requireLoaded();

        return $this->pdo
            ->prepare('DELETE FROM wishlist_items WHERE wishlist_id = :list')
            ->execute([':list' => $this->id]);
    }


    /* ============================================================
     * NOT ALLOWED: THE SINGLE LIST IS FIXED
     * ============================================================ */

    public function setAsDefault(): bool
    {
        return $this->default;
    }

    public function rename(string $name): bool
    {
        throw new LogicException('The wishlist cannot be renamed.');
    }

    public function delete(): bool
    {
        throw new LogicException('The wishlist cannot be deleted.');
    }

    public function restore(): bool
    {
        throw new LogicException('The wishlist cannot be deleted or restored.');
    }
}
