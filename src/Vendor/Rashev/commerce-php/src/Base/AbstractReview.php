<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;

/**
 * Abstract Review class.
 *
 * Represents a Customer's rating and written opinion
 * about a Product.
 *
 * A Review belongs to:
 *
 * - one Customer;
 * - one Product.
 *
 * The Customer's public display name should normally
 * be used when rendering the Review publicly.
 */
abstract class AbstractReview
{
    /* ============================================================
     * IDENTITY
     * ============================================================ */

    /**
     * Unique internal Review ID.
     */
    protected ?int $id = null;

    /**
     * ID of the Customer who created the Review.
     */
    protected int $customerId;

    /**
     * ID of the reviewed Product.
     */
    protected int $productId;


    /* ============================================================
     * REVIEW CONTENT
     * ============================================================ */

    /**
     * Rating value.
     *
     * Usually:
     *
     * 1 = very poor
     * 2 = poor
     * 3 = average
     * 4 = good
     * 5 = excellent
     */
    protected int $rating;

    /**
     * Optional Review title.
     *
     * Example:
     *
     * Excellent knife
     */
    protected ?string $title = null;

    /**
     * Main Review text.
     */
    protected string $text;


    /* ============================================================
     * MODERATION
     * ============================================================ */

    /**
     * Indicates whether the Review has been approved.
     *
     * Useful if Reviews require moderation before publication.
     */
    protected bool $approved = false;

    /**
     * Indicates whether the Review is currently visible.
     *
     * A Review may be approved but temporarily hidden.
     */
    protected bool $visible = true;


    /* ============================================================
     * VERIFIED PURCHASE
     * ============================================================ */

    /**
     * Indicates whether the Customer actually purchased
     * the reviewed Product.
     *
     * This can be used to display:
     *
     * "Verified Purchase"
     */
    protected bool $verifiedPurchase = false;


    /* ============================================================
     * TIMESTAMPS
     * ============================================================ */

    /**
     * Date and time when the Review was created.
     */
    protected ?DateTimeImmutable $createdAt = null;

    /**
     * Date and time when the Review was last modified.
     */
    protected ?DateTimeImmutable $updatedAt = null;

    /**
     * Date and time when the Review was approved.
     */
    protected ?DateTimeImmutable $approvedAt = null;

    /**
     * Soft-delete timestamp.
     *
     * null     = active Review
     * not null = soft-deleted Review
     */
    protected ?DateTimeImmutable $deletedAt = null;


    /* ============================================================
     * CONSTRUCTOR
     * ============================================================ */

    /**
     * Prevent uncontrolled direct object creation.
     *
     * Reviews should normally be created through create()
     * or loaded through lookup methods.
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

    public function getCustomerId(): int
    {
        return $this->customerId;
    }

    public function getProductId(): int
    {
        return $this->productId;
    }

    public function getRating(): int
    {
        return $this->rating;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function isApproved(): bool
    {
        return $this->approved;
    }

    public function isVisible(): bool
    {
        return $this->visible;
    }

    public function isVerifiedPurchase(): bool
    {
        return $this->verifiedPurchase;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getApprovedAt(): ?DateTimeImmutable
    {
        return $this->approvedAt;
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
     * Creates a new Review.
     *
     * The concrete implementation should normally:
     *
     * - validate the Customer;
     * - validate the Product;
     * - validate rating;
     * - prevent duplicate Reviews if required;
     * - determine whether the Product was purchased;
     * - set verifiedPurchase;
     * - persist the Review;
     * - set createdAt.
     */
    abstract public static function create(
        int $customerId,
        int $productId,
        int $rating,
        string $text,
        ?string $title = null
    ): static;


    /* ============================================================
     * CUSTOMER EDITING
     * ============================================================ */

    /**
     * Updates the Review.
     *
     * The implementation should normally validate rating
     * and update updatedAt.
     *
     * Depending on the application, an edited Review may
     * need moderation again.
     */
    abstract public function update(
        int $rating,
        string $text,
        ?string $title = null
    ): bool;


    /* ============================================================
     * MODERATION
     * ============================================================ */

    /**
     * Approves the Review.
     *
     * Normally sets:
     *
     * approved = true
     * approvedAt = current date/time
     */
    abstract public function approve(): bool;

    /**
     * Removes approval from the Review.
     */
    abstract public function unapprove(): bool;

    /**
     * Hides the Review from public display.
     */
    abstract public function hide(): bool;

    /**
     * Makes the Review visible again.
     */
    abstract public function show(): bool;


    /* ============================================================
     * SOFT DELETE
     * ============================================================ */

    /**
     * Soft deletes the Review.
     *
     * The record should remain in persistence storage,
     * but deletedAt should be set.
     */
    abstract public function delete(): bool;

    /**
     * Restores a previously soft-deleted Review.
     */
    abstract public function restore(): bool;


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    /**
     * Finds an active Review by internal ID.
     */
    abstract public static function findById(
        int $id
    ): ?static;

    /**
     * Returns public Reviews for a Product.
     *
     * Normally only Reviews that are:
     *
     * - approved;
     * - visible;
     * - not deleted
     *
     * should be returned.
     *
     * @return static[]
     */
    abstract public static function getByProduct(
        int $productId,
        int $limit = 20,
        int $offset = 0
    ): array;

    /**
     * Returns Reviews created by a Customer.
     *
     * @return static[]
     */
    abstract public static function getByCustomer(
        int $customerId,
        int $limit = 20,
        int $offset = 0
    ): array;

    /**
     * Checks whether a Customer already has a Review
     * for a Product.
     */
    abstract public static function exists(
        int $customerId,
        int $productId
    ): bool;


    /* ============================================================
     * PURCHASE VERIFICATION
     * ============================================================ */

    /**
     * Checks whether a Customer has purchased the Product.
     *
     * The concrete implementation may inspect Orders
     * and OrderItems.
     */
    abstract public static function customerHasPurchasedProduct(
        int $customerId,
        int $productId
    ): bool;


    /* ============================================================
     * PRODUCT RATING STATISTICS
     * ============================================================ */

    /**
     * Returns the average approved public rating
     * for a Product.
     */
    abstract public static function getAverageRating(
        int $productId
    ): float;

    /**
     * Returns the number of approved public Reviews
     * for a Product.
     */
    abstract public static function countByProduct(
        int $productId
    ): int;
}