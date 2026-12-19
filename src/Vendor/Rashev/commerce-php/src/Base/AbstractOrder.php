<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Base;

use DateTimeImmutable;

/**
 * Abstract Order class.
 *
 * Represents a customer order.
 *
 * Order contains commercial and historical information
 * about a completed or in-progress purchase.
 *
 * Important:
 *
 * Order data should preserve historical values.
 * If Customer, Product, BillingProfile or CustomerAddress
 * changes later, an existing Order should preserve the values
 * that were valid at the time of the purchase.
 */
abstract class AbstractOrder
{
    /* ============================================================
     * IDENTITY
     * ============================================================ */

    /**
     * Unique internal Order ID.
     */
    protected ?int $id = null;

    /**
     * ID of the Customer who created the order.
     *
     * null = guest order (no account), or a migrated legacy order that
     * has not been linked to an account yet. Such an order is linked
     * later, once a Customer verifies the same e-mail address.
     */
    protected ?int $customerId = null;

    /**
     * Market the order was placed on ('eu', 'bg', ...).
     *
     * All sites share one orders table, so the origin is stored here.
     */
    protected string $siteCode = 'eu';

    /**
     * ID of the row in the legacy `sale` table this order was migrated
     * from; null for orders created by the new system.
     */
    protected ?int $legacySaleId = null;

    /**
     * Public order number.
     *
     * Example:
     *
     * SA-2026-000125
     */
    protected string $orderNumber;


    /* ============================================================
     * ORDER STATUS
     * ============================================================ */

    /**
     * Current order status.
     *
     * Possible examples:
     *
     * pending
     * confirmed
     * processing
     * shipped
     * delivered
     * cancelled
     */
    protected string $status = 'pending';


    /* ============================================================
     * CURRENCY / AMOUNTS
     * ============================================================ */

    /**
     * Currency code.
     *
     * Examples:
     *
     * EUR
     * USD
     */
    protected string $currency = 'EUR';

    /**
     * Total value of products before shipping,
     * discounts and other adjustments.
     *
     * Stored as string instead of float to avoid
     * floating-point rounding problems.
     */
    protected string $subtotal = '0.00';

    /**
     * Shipping cost.
     */
    protected string $shippingAmount = '0.00';

    /**
     * Total discount amount.
     */
    protected string $discountAmount = '0.00';

    /**
     * Total tax amount.
     */
    protected string $taxAmount = '0.00';

    /**
     * Final order amount.
     */
    protected string $totalAmount = '0.00';


    /* ============================================================
     * PAYMENT
     * ============================================================ */

    /**
     * Payment method.
     *
     * Examples:
     *
     * card
     * cod
     * bank
     * paypal
     */
    protected ?string $paymentMethod = null;

    /**
     * Payment status.
     *
     * Examples:
     *
     * unpaid
     * pending
     * paid
     * failed
     * refunded
     */
    protected string $paymentStatus = 'unpaid';


    /* ============================================================
     * SHIPPING
     * ============================================================ */

    /**
     * Shipping method.
     *
     * Examples:
     *
     * courier
     * pickup
     * express
     */
    protected ?string $shippingMethod = null;

    /**
     * Courier / carrier name.
     */
    protected ?string $carrier = null;

    /**
     * Tracking number.
     */
    protected ?string $trackingNumber = null;

    /**
     * Optional link to the tracking page of the courier (http or https only).
     */
    protected ?string $trackingUrl = null;


    /* ============================================================
     * CUSTOMER SNAPSHOT
     * ============================================================ */

    /**
     * Customer email at the time of the order.
     *
     * null only for migrated legacy orders that were taken by phone
     * without an e-mail address (or with an invalid one).
     */
    protected ?string $customerEmail = null;

    /**
     * Customer phone at the time of the order.
     */
    protected ?string $customerPhone = null;


    /* ============================================================
     * SHIPPING ADDRESS SNAPSHOT
     * ============================================================ */

    /*
     * The recipient and address fields below are nullable because
     * migrated legacy orders only have a free-text name and address
     * (no separate city / postcode). Orders created by the new
     * checkout always fill them in.
     */

    /**
     * Shipping recipient first name.
     */
    protected ?string $shippingFirstName = null;

    /**
     * Shipping recipient last name.
     */
    protected ?string $shippingLastName = null;

    /**
     * Shipping recipient phone.
     */
    protected ?string $shippingPhone = null;

    protected string $shippingCountryCode = 'BG';
    protected ?string $shippingCity = null;
    protected ?string $shippingRegion = null;
    protected ?string $shippingPostcode = null;
    protected ?string $shippingAddressLine1 = null;
    protected ?string $shippingAddressLine2 = null;


    /* ============================================================
     * BILLING SNAPSHOT
     * ============================================================ */

    /**
     * Billing profile type.
     *
     * person | company
     */
    protected ?string $billingType = null;

    /* Person billing data */
    protected ?string $billingFirstName = null;
    protected ?string $billingLastName = null;

    /* Company billing data */
    protected ?string $billingCompanyName = null;
    protected ?string $billingCompanyId = null;
    protected ?string $billingVatNumber = null;
    protected ?string $billingContactPerson = null;

    /* Billing address */
    protected ?string $billingCountryCode = null;
    protected ?string $billingCity = null;
    protected ?string $billingRegion = null;
    protected ?string $billingPostcode = null;
    protected ?string $billingAddressLine1 = null;
    protected ?string $billingAddressLine2 = null;

    protected ?string $billingEmail = null;
    protected ?string $billingPhone = null;


    /* ============================================================
     * CUSTOMER NOTE
     * ============================================================ */

    /**
     * Optional note written by the Customer during checkout.
     */
    protected ?string $customerNote = null;

    /**
     * Internal note written by shop staff. Never shown to the Customer.
     */
    protected ?string $adminNote = null;


    /* ============================================================
     * TIMESTAMPS
     * ============================================================ */

    protected ?DateTimeImmutable $createdAt = null;
    protected ?DateTimeImmutable $updatedAt = null;

    protected ?DateTimeImmutable $paidAt = null;
    protected ?DateTimeImmutable $shippedAt = null;
    protected ?DateTimeImmutable $deliveredAt = null;
    protected ?DateTimeImmutable $cancelledAt = null;

    /** Who cancelled the order: 'operator' | 'payment_failed' | 'payment_expired' (null = not cancelled). */
    protected ?string $cancelReason = null;

    /** Paid online, but at least one line was no longer in stock at that moment. */
    protected bool $stockShortage = false;


    /* ============================================================
     * CONSTRUCTOR
     * ============================================================ */

    /**
     * Prevent uncontrolled direct object creation.
     *
     * Orders should normally be created through create()
     * or loaded through findById() / findByOrderNumber().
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

    public function getCustomerId(): ?int
    {
        return $this->customerId;
    }

    public function getSiteCode(): string
    {
        return $this->siteCode;
    }

    public function getLegacySaleId(): ?int
    {
        return $this->legacySaleId;
    }

    public function isGuestOrder(): bool
    {
        return $this->customerId === null;
    }

    public function getOrderNumber(): string
    {
        return $this->orderNumber;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getSubtotal(): string
    {
        return $this->subtotal;
    }

    public function getShippingAmount(): string
    {
        return $this->shippingAmount;
    }

    public function getDiscountAmount(): string
    {
        return $this->discountAmount;
    }

    public function getTaxAmount(): string
    {
        return $this->taxAmount;
    }

    public function getTotalAmount(): string
    {
        return $this->totalAmount;
    }

    public function getPaymentMethod(): ?string
    {
        return $this->paymentMethod;
    }

    public function getPaymentStatus(): string
    {
        return $this->paymentStatus;
    }

    public function getShippingMethod(): ?string
    {
        return $this->shippingMethod;
    }

    public function getCarrier(): ?string
    {
        return $this->carrier;
    }

    public function getTrackingNumber(): ?string
    {
        return $this->trackingNumber;
    }

    public function getTrackingUrl_CC(): ?string
    {
        return $this->trackingUrl;
    }

    public function getCustomerEmail(): ?string
    {
        return $this->customerEmail;
    }

    public function getCustomerPhone(): ?string
    {
        return $this->customerPhone;
    }

    public function getCustomerNote(): ?string
    {
        return $this->customerNote;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getShippedAt(): ?DateTimeImmutable
    {
        return $this->shippedAt;
    }

    public function getDeliveredAt(): ?DateTimeImmutable
    {
        return $this->deliveredAt;
    }

    public function getCancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function getCancelReason(): ?string
    {
        return $this->cancelReason;
    }

    public function hasStockShortage_CC(): bool
    {
        return $this->stockShortage;
    }

    /**
     * Internal note written by shop staff (never shown to the Customer).
     */
    public function getAdminNote_CC(): ?string
    {
        return $this->adminNote;
    }

    /**
     * Shipping address snapshot.
     *
     * @return array{first_name: ?string, last_name: ?string, phone: ?string,
     *     country_code: string, city: ?string, region: ?string, postcode: ?string,
     *     address_line1: ?string, address_line2: ?string}
     */
    public function getShippingAddress_CC(): array
    {
        return [
            'first_name' => $this->shippingFirstName,
            'last_name' => $this->shippingLastName,
            'phone' => $this->shippingPhone,
            'country_code' => $this->shippingCountryCode,
            'city' => $this->shippingCity,
            'region' => $this->shippingRegion,
            'postcode' => $this->shippingPostcode,
            'address_line1' => $this->shippingAddressLine1,
            'address_line2' => $this->shippingAddressLine2,
        ];
    }

    /**
     * Billing (invoice) snapshot; 'type' is null when no invoice data was given.
     *
     * @return array<string, ?string>
     */
    public function getBilling_CC(): array
    {
        return [
            'type' => $this->billingType,
            'first_name' => $this->billingFirstName,
            'last_name' => $this->billingLastName,
            'company_name' => $this->billingCompanyName,
            'company_id' => $this->billingCompanyId,
            'vat_number' => $this->billingVatNumber,
            'contact_person' => $this->billingContactPerson,
            'country_code' => $this->billingCountryCode,
            'city' => $this->billingCity,
            'region' => $this->billingRegion,
            'postcode' => $this->billingPostcode,
            'address_line1' => $this->billingAddressLine1,
            'address_line2' => $this->billingAddressLine2,
            'email' => $this->billingEmail,
            'phone' => $this->billingPhone,
        ];
    }


    /* ============================================================
     * CREATE
     * ============================================================ */

    /**
     * Creates a new Order.
     *
     * The concrete implementation should normally:
     *
     * - validate Customer;
     * - validate CustomerAddress;
     * - optionally validate BillingProfile;
     * - validate OrderItem data;
     * - calculate totals;
     * - create the Order;
     * - create OrderItem records;
     * - store address snapshots;
     * - store billing snapshots;
     * - assign an order number;
     * - persist everything in a transaction.
     *
     * $billingProfileId may be null when no invoice/billing
     * profile is required.
     */
    abstract public static function create(
        int $customerId,
        int $shippingAddressId,
        array $items,
        string $paymentMethod,
        string $shippingMethod,
        ?int $billingProfileId = null,
        ?string $customerNote = null
    ): static;


    /* ============================================================
     * ORDER ITEMS
     * ============================================================ */

    /**
     * Returns all OrderItems belonging to this Order.
     *
     * @return AbstractOrderItem[]
     */
    abstract public function getItems(): array;

    /**
     * Returns number of different order lines.
     */
    abstract public function getItemCount(): int;


    /* ============================================================
     * STATUS MANAGEMENT
     * ============================================================ */

    /**
     * Changes the general order status.
     */
    abstract public function setStatus(
        string $status
    ): bool;

    /**
     * Cancels the Order.
     *
     * Normally sets:
     *
     * status = cancelled
     * cancelledAt = current date/time
     */
    abstract public function cancel(): bool;


    /* ============================================================
     * PAYMENT MANAGEMENT
     * ============================================================ */

    /**
     * Marks the Order as paid.
     */
    abstract public function markAsPaid(): bool;

    /**
     * Marks the payment as failed.
     */
    abstract public function markPaymentFailed(): bool;

    /**
     * Marks the Order as refunded.
     */
    abstract public function markAsRefunded(): bool;


    /* ============================================================
     * SHIPPING MANAGEMENT
     * ============================================================ */

    /**
     * Stores courier, tracking number and the optional link to the tracking page of the courier.
     */
    abstract public function setTracking(
        string $carrier,
        string $trackingNumber,
        string $trackingUrl = ''
    ): bool;

    /**
     * Marks the Order as shipped.
     */
    abstract public function markAsShipped(): bool;

    /**
     * Marks the Order as delivered.
     */
    abstract public function markAsDelivered(): bool;


    /* ============================================================
     * LOOKUP
     * ============================================================ */

    abstract public static function findById(
        int $id
    ): ?static;

    abstract public static function findByOrderNumber(
        string $orderNumber
    ): ?static;

    /**
     * Returns Orders belonging to a Customer.
     *
     * @return static[]
     */
    abstract public static function getByCustomer(
        int $customerId,
        int $limit = 20,
        int $offset = 0
    ): array;

    /**
     * Returns number of Orders belonging to a Customer.
     */
    abstract public static function countByCustomer(
        int $customerId
    ): int;
}