<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use LogicException;
use PDO;
use RuntimeException;
use Rashev\CommercePHP\Base\AbstractOrderItem;

/**
 * Concrete OrderItem model.
 *
 * MySQL / PDO implementation of {@see AbstractOrderItem}. Reading is complete;
 * create(), setQuantity() and delete() belong to the checkout (price, tax and
 * discount rules, recalculation of the Order totals) and are not implemented
 * yet - they throw a LogicException instead of guessing those rules.
 *
 * The connection is registered through {@see Order::setConnection()}.
 */
class OrderItem extends AbstractOrderItem
{
    private const TABLE = 'order_items';

    private static ?PDO $connection = null;


    /* ============================================================
     * CONNECTION
     * ============================================================ */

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
                'No PDO connection configured. Call Order::setConnection() during bootstrap.'
            );
        }

        return self::$connection;
    }


    /* ============================================================
     * CREATE / QUANTITY / DELETE (checkout - not implemented yet)
     * ============================================================ */

    public static function create(
        int $orderId,
        int $productId,
        int $quantity,
        string $unitPrice,
        string $productName,
        ?string $productSku = null,
        ?int $variantId = null,
        ?string $variantName = null,
        string $discountAmount = '0.00',
        string $taxAmount = '0.00',
        ?string $taxRate = null
    ): static {
        throw new LogicException('OrderItem::create() is not implemented yet (needs the checkout).');
    }

    public function setQuantity(int $quantity): bool
    {
        throw new LogicException('OrderItem::setQuantity() is not implemented yet (needs the checkout).');
    }

    public function delete(): bool
    {
        throw new LogicException('OrderItem::delete() is not implemented yet (needs the checkout).');
    }


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    public static function findById(int $id): ?static
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . ' WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : self::hydrate_CC($row);
    }

    /**
     * @return static[]
     */
    public static function getByOrder(int $orderId): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . ' WHERE order_id = :order_id ORDER BY id ASC'
        );
        $stmt->execute([':order_id' => $orderId]);

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $items[] = self::hydrate_CC($row);
        }

        return $items;
    }


    /* ============================================================
     * INTERNAL
     * ============================================================ */

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate_CC(array $row): static
    {
        $item = new static();

        $item->id = (int) $row['id'];
        $item->orderId = (int) $row['order_id'];
        $item->productId = $row['product_id'] !== null ? (int) $row['product_id'] : null;
        $item->productName = (string) $row['product_name'];
        $item->productSku = $row['product_sku'] !== null ? (string) $row['product_sku'] : null;
        $item->variantId = $row['variant_id'] !== null ? (int) $row['variant_id'] : null;
        $item->variantName = $row['variant_name'] !== null ? (string) $row['variant_name'] : null;
        $item->quantity = (int) $row['quantity'];
        $item->unitPrice = (string) $row['unit_price'];
        $item->discountAmount = (string) $row['discount_amount'];
        $item->taxAmount = (string) $row['tax_amount'];
        $item->taxRate = $row['tax_rate'] !== null ? (string) $row['tax_rate'] : null;
        $item->lineTotal = (string) $row['line_total'];
        $item->createdAt = self::parseDate_CC($row['created_at'] ?? null);
        $item->updatedAt = self::parseDate_CC($row['updated_at'] ?? null);

        return $item;
    }

    /** DATETIME columns are stored in UTC. */
    private static function parseDate_CC(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
