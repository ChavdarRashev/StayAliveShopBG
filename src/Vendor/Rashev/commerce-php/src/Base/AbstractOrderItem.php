<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;

/**
 * Abstract OrderItem class.
 *
 * Represents one product line inside an Order.
 *
 * OrderItem should preserve historical product information.
 *
 * If the Product changes later, the OrderItem should still
 * contain the original:
 *
 * - product name;
 * - SKU;
 * - unit price;
 * - quantity;
 * - tax;
 * - discount;
 * - line total.
 */
abstract class AbstractOrderItem
{
    /* ============================================================
     * IDENTITY
     * ============================================================ */

    /**
     * Unique internal OrderItem ID.
     */
    protected ?int $id = null;

    /**
     * ID of the Order to which this item belongs.
     */
    protected int $orderId;

    /**
     * Original Product ID.
     *
     * May be used to link back to the Product when it still exists.
     *
     * null only for migrated legacy lines whose product could not be
     * matched any more; the name/SKU snapshot below still describes it.
     */
    protected ?int $productId = null;


    /* ============================================================
     * PRODUCT SNAPSHOT
     * ============================================================ */

    /**
     * Product name at the time of purchase.
     */
    protected string $productName;

    /**
     * Product SKU at the time of purchase.
     */
    protected ?string $productSku = null;

    /**
     * Optional product variant ID.
     *
     * Example:
     *
     * size
     * color
     * blade type
     * package configuration
     */
    protected ?int $variantId = null;

    /**
     * Optional variant description snapshot.
     */
    protected ?string $variantName = null;


    /* ============================================================
     * QUANTITY / PRICE
     * ============================================================ */

    /**
     * Ordered quantity.
     */
    protected int $quantity = 1;

    /**
     * Unit price before line-level discount.
     *
     * Stored as string to avoid float rounding problems.
     */
    protected string $unitPrice = '0.00';

    /**
     * Discount amount for this OrderItem.
     */
    protected string $discountAmount = '0.00';

    /**
     * Tax amount for this OrderItem.
     */
    protected string $taxAmount = '0.00';

    /**
     * Final total for this OrderItem.
     */
    protected string $lineTotal = '0.00';


    /* ============================================================
     * TAX INFORMATION
     * ============================================================ */

    /**
     * Tax rate snapshot.
     *
     * Example:
     *
     * 20.00
     *
     * Stored as string to preserve decimal precision.
     */
    protected ?string $taxRate = null;


    /* ============================================================
     * TIMESTAMPS
     * ============================================================ */

    protected ?DateTimeImmutable $createdAt = null;
    protected ?DateTimeImmutable $updatedAt = null;


    /* ============================================================
     * CONSTRUCTOR
     * ============================================================ */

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

    public function getOrderId(): int
    {
        return $this->orderId;
    }

    public function getProductId(): ?int
    {
        return $this->productId;
    }

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getProductSku(): ?string
    {
        return $this->productSku;
    }

    public function getVariantId(): ?int
    {
        return $this->variantId;
    }

    public function getVariantName(): ?string
    {
        return $this->variantName;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getUnitPrice(): string
    {
        return $this->unitPrice;
    }

    public function getDiscountAmount(): string
    {
        return $this->discountAmount;
    }

    public function getTaxAmount(): string
    {
        return $this->taxAmount;
    }

    public function getTaxRate(): ?string
    {
        return $this->taxRate;
    }

    public function getLineTotal(): string
    {
        return $this->lineTotal;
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
     * CREATE
     * ============================================================ */

    /**
     * Creates a new OrderItem.
     *
     * Usually this method will be called internally while
     * creating an Order.
     *
     * The concrete implementation should normally:
     *
     * - validate the Order;
     * - validate the Product;
     * - preserve Product snapshot information;
     * - calculate line totals;
     * - persist the item.
     */
    abstract public static function create(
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
    ): static;


    /* ============================================================
     * QUANTITY
     * ============================================================ */

    /**
     * Changes item quantity.
     *
     * Normally this should only be possible while the Order
     * is still editable.
     */
    abstract public function setQuantity(
        int $quantity
    ): bool;


    /* ============================================================
     * DELETE
     * ============================================================ */

    /**
     * Removes the OrderItem from the Order.
     *
     * Normally this should only be allowed before the Order
     * reaches a final/processed state.
     */
    abstract public function delete(): bool;


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    abstract public static function findById(
        int $id
    ): ?static;

    /**
     * Returns all OrderItems belonging to an Order.
     *
     * @return static[]
     */
    abstract public static function getByOrder(
        int $orderId
    ): array;
}