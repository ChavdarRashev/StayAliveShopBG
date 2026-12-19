<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;

/**
 * Abstract Cart class.
 *
 * Represents a shopping cart of a guest or of a registered Customer.
 *
 * Who is who:
 *
 * - the cart token (cookie) identifies the CART;
 * - customerId says who OWNS the cart (null = guest cart);
 * - the PHP session identifies the logged-in user and is NOT used by the cart.
 *
 * The cart token is never a replacement for the identity of the Customer.
 * The cart never reserves stock, and never checks stock when products are
 * added, changed or merged (that would let a visitor probe the warehouse).
 * Price and availability are checked only by refresh_CC(), before the order.
 *
 * Lines are identified by a variant id (a buyable product row). Money is a
 * decimal string, never a float.
 *
 * This class is application-independent and does not contain
 * database-specific implementation.
 */
abstract class AbstractCart
{
    /** Maximum quantity of one line. A technical limit, not a stock limit. */
    public const MAX_QUANTITY = 99;

    /** A cart and its cookie live 90 days from the last change. */
    public const LIFETIME_DAYS = 90;


    /* ============================================================
     * IDENTITY
     * ============================================================ */

    /**
     * Unique internal Cart ID. null = the object is not loaded.
     */
    protected ?int $id = null;

    /**
     * ID of the Customer who owns this Cart.
     *
     * null = guest cart.
     */
    protected ?int $customerId = null;


    /* ============================================================
     * TIMESTAMPS
     * ============================================================ */

    /**
     * Date and time when the Cart was created (UTC).
     */
    protected ?DateTimeImmutable $createdAt = null;

    /**
     * Date and time of the last change (UTC). The 90 days are counted from it.
     */
    protected ?DateTimeImmutable $updatedAt = null;


    /* ============================================================
     * GETTERS
     * ============================================================ */

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomerId(): ?int
    {
        return $this->customerId;
    }

    public function isGuest(): bool
    {
        return $this->customerId === null;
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
     * LOAD / CREATE
     * ============================================================ */

    /**
     * Creates a new cart and fills THIS object with it.
     *
     * The caller makes the plain token (64 characters); only its SHA-256 hash
     * is stored. $customerId = null creates a guest cart.
     *
     * Returns false if the cart could not be created.
     */
    abstract public function create_CC(
        string $token,
        ?int $customerId = null
    ): bool;

    /**
     * Loads the cart that belongs to the plain token into THIS object.
     *
     * Returns false if no cart is found (unknown or already deleted token).
     */
    abstract public function loadByToken_CC(
        string $token
    ): bool;

    /**
     * Loads the active cart of the Customer into THIS object.
     *
     * Returns false if the Customer has no cart.
     */
    abstract public function loadByCustomer_CC(
        int $customerId
    ): bool;


    /* ============================================================
     * LINES
     * ============================================================ */

    /**
     * Adds a quantity of a variant. If the variant is already in the cart,
     * the quantities are summed. The result never exceeds MAX_QUANTITY.
     *
     * $unitPrice is the current price (decimal string) and is saved as the
     * price at the moment of adding.
     */
    abstract public function add(
        int $variantId,
        int $quantity,
        string $unitPrice
    ): bool;

    /**
     * Sets the quantity of a line (1..MAX_QUANTITY).
     * A quantity of 0 or less removes the line.
     */
    abstract public function setQuantity(
        int $variantId,
        int $quantity
    ): bool;

    /**
     * Removes a line from the cart.
     */
    abstract public function remove(
        int $variantId
    ): bool;

    /**
     * Removes all lines. The cart itself, its token and its owner stay.
     */
    abstract public function clear(): bool;

    /**
     * Returns the lines, newest first.
     *
     * @return array<int, array{variant_id: int, quantity: int, unit_price: string, added_at: DateTimeImmutable}>
     */
    abstract public function getItems(): array;

    /**
     * Returns the number of pieces in the cart (sum of the quantities).
     */
    abstract public function count(): int;


    /* ============================================================
     * PRICE AND AVAILABILITY
     * ============================================================ */

    /**
     * Compares the lines with the current data of the shop, before the order
     * is confirmed.
     *
     * $current is built by the host application, keyed by variant id:
     * ['price' => '12.50', 'in_stock' => 3]. A variant that is missing from
     * $current is no longer sold.
     *
     * The method updates the saved prices, reduces a quantity to the stock,
     * removes the lines that are no longer sold, and returns what changed:
     * one entry per changed line with the keys variant_id and change
     * ('price' | 'quantity' | 'removed'), plus old and new values.
     *
     * @param array<int, array{price: string, in_stock: int}> $current
     * @return array<int, array{variant_id: int, change: string, old: string, new: string}>
     */
    abstract public function refresh_CC(
        array $current
    ): array;


    /* ============================================================
     * OWNER
     * ============================================================ */

    /**
     * Called after a successful login. THIS object is the cart found by the
     * cookie (it may be a guest cart). Afterwards THIS object is the cart of
     * the Customer and its token is replaced by $newToken, which the caller
     * must put in the cookie.
     *
     * - guest cart, Customer has no cart: the guest cart becomes his cart;
     * - guest cart, Customer has a cart: the lines are merged into it (the
     *   bigger quantity stays) and the guest cart is deleted;
     * - the cart already belongs to this Customer: only the token changes;
     * - the cart belongs to ANOTHER Customer: it is left untouched and
     *   the Customer gets his own cart.
     *
     * Returns false on failure.
     */
    abstract public function attachToCustomer_CC(
        int $customerId,
        string $newToken
    ): bool;
}
