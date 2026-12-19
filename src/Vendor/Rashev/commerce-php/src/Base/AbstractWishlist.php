<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;

/**
 * Abstract Wishlist class.
 *
 * Represents a Customer's saved list of products.
 *
 * A Wishlist belongs to one Customer and may contain
 * multiple products.
 *
 * This class is application-independent and does not
 * contain database-specific implementation.
 */
abstract class AbstractWishlist
{
    /* ============================================================
     * IDENTITY
     * ============================================================ */

    /**
     * Unique internal Wishlist ID.
     */
    protected ?int $id = null;

    /**
     * ID of the Customer who owns this Wishlist.
     */
    protected int $customerId;

    /**
     * Wishlist name.
     *
     * Examples:
     *
     * My Wishlist
     * Knives
     * Camping
     * Gift Ideas
     */
    protected string $name = 'My Wishlist';


    /* ============================================================
     * STATUS
     * ============================================================ */

    /**
     * Indicates whether this is the Customer's default Wishlist.
     *
     * Useful if multiple wishlists are supported.
     */
    protected bool $default = false;


    /* ============================================================
     * TIMESTAMPS
     * ============================================================ */

    /**
     * Date and time when the Wishlist was created.
     */
    protected ?DateTimeImmutable $createdAt = null;

    /**
     * Date and time when the Wishlist was last modified.
     */
    protected ?DateTimeImmutable $updatedAt = null;

    /**
     * Soft-delete timestamp.
     *
     * null     = active Wishlist
     * not null = soft-deleted Wishlist
     */
    protected ?DateTimeImmutable $deletedAt = null;


    /* ============================================================
     * GETTERS
     * ============================================================ */

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isDefault(): bool
    {
        return $this->default;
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
     * CREATE
     * ============================================================ */

    /**
     * Creates a Wishlist for the Customer and fills THIS object with it.
     *
     * The concrete implementation should normally:
     *
     * - create the Wishlist record;
     * - assign an ID;
     * - set createdAt;
     * - optionally make it the default Wishlist.
     *
     * Returns false if the Wishlist could not be created or loaded.
     */
    abstract public function create_CC(
        int $customerId,
        string $name = 'My Wishlist'
    ): bool;


    /* ============================================================
     * WISHLIST MANAGEMENT
     * ============================================================ */

    /**
     * Renames the Wishlist.
     */
    abstract public function rename(
        string $name
    ): bool;

    /**
     * Sets this Wishlist as the Customer's default Wishlist.
     *
     * If multiple wishlists are supported, the implementation
     * should normally unset the previous default Wishlist.
     */
    abstract public function setAsDefault(): bool;


    /* ============================================================
     * PRODUCT MANAGEMENT
     * ============================================================ */

    /**
     * Adds a Product to the Wishlist.
     *
     * The implementation should prevent duplicate entries.
     */
    abstract public function add(
        int $productId
    ): bool;

    /**
     * Removes a Product from the Wishlist.
     */
    abstract public function remove(
        int $productId
    ): bool;

    /**
     * Checks whether a Product is already in the Wishlist.
     */
    abstract public function contains(
        int $productId
    ): bool;

    /**
     * Returns all items in the Wishlist.
     *
     * The concrete implementation may return:
     *
     * - product IDs;
     * - Product objects;
     * - WishlistItem objects.
     */
    abstract public function getItems(): array;

    /**
     * Returns the number of products in the Wishlist.
     */
    abstract public function count(): int;

    /**
     * Removes all products from the Wishlist.
     */
    abstract public function clear(): bool;


    /* ============================================================
     * SOFT DELETE
     * ============================================================ */

    /**
     * Soft deletes this Wishlist.
     *
     * The record should remain in persistence storage,
     * but deletedAt should be set.
     */
    abstract public function delete(): bool;

    /**
     * Restores a previously soft-deleted Wishlist.
     */
    abstract public function restore(): bool;


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    /**
     * Loads an active Wishlist by internal ID into THIS object.
     *
     * Returns false if no record is found.
     */
    abstract public function loadById_CC(
        int $id
    ): bool;

    /**
     * Loads the Customer's default Wishlist into THIS object.
     *
     * Returns false if no record is found.
     */
    abstract public function loadDefault_CC(
        int $customerId
    ): bool;
}