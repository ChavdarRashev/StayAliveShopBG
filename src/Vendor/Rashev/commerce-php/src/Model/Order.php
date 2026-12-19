<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use LogicException;
use PDO;
use RuntimeException;
use Throwable;
use Rashev\CommercePHP\Base\AbstractOrder;

/**
 * Concrete Order model.
 *
 * MySQL / PDO implementation of {@see AbstractOrder}. One `orders` table is shared
 * by all sites (orders.site_code), together with the migrated legacy orders.
 *
 * Bootstrap (once, during application start-up):
 *
 *     Order::setConnection($pdo);   // also configures OrderItem
 *
 * State model:
 *   status          pending | confirmed | processing | paid | shipped | delivered | cancelled
 *   payment_status  unpaid | pending | paid | failed | refunded
 *
 * "Paid" and "shipped" are independent (cash on delivery is shipped first, paid
 * later). A cancelled order can not be paid or shipped again; any order that is
 * not cancelled yet can be rejected, also when it is already paid or shipped
 * (e.g. a cash-on-delivery parcel the customer refused). Stock quantities are not
 * changed here and no e-mail is sent. All DATETIME values are stored in UTC.
 *
 * Order::create() belongs to the checkout and is not implemented yet.
 */
class Order extends AbstractOrder
{
    private const TABLE = 'orders';

    /** Values accepted by {@see Order::setStatus()}. */
    public const STATUSES = [
        'pending', 'awaiting_payment', 'confirmed', 'processing', 'paid', 'shipped', 'delivered', 'cancelled',
    ];

    /**
     * Payment methods that are settled ONLY by the payment provider (a webhook). Such an order can never be marked
     * as paid by hand, and it is shipped only after the provider has confirmed the payment.
     */
    public const ONLINE_METHODS = ['card', 'stripe'];

    /** orders.cancel_reason: who cancelled the order (status stays 'cancelled'). */
    public const CANCEL_OPERATOR = 'operator';
    public const CANCEL_PAYMENT_FAILED = 'payment_failed';
    public const CANCEL_PAYMENT_EXPIRED = 'payment_expired';

    /** orders.payment_method => label shown to staff */
    public const PAYMENT_LABELS = [
        'cod' => 'наложен платеж',
        'bank_transfer' => 'банков превод',
        'epay' => 'epay.bg',
        'postal_money_order' => 'пощенски паричен превод',
        'card' => 'карта (Борика)',
        'stripe' => 'Stripe',
    ];

    /** Filters of the administrator list (see {@see Order::searchAdmin_CC()}). */
    public const ADMIN_STATES = [
        'action' => 'Чакат действие (неплатени, неизпратени)',
        'paid' => 'Платени, неизпратени',
        'shortage' => 'Платени без наличност',
        'shipped' => 'Изпратени',
        'cancelled' => 'Отхвърлени от оператор',
        'awaiting' => 'Чакат онлайн плащане',
        'payment_failed' => 'Неуспешни плащания (автоматично)',
    ];

    private static ?PDO $connection = null;


    /* ============================================================
     * CONNECTION
     * ============================================================ */

    /**
     * Registers the PDO connection used by Order and OrderItem.
     */
    public static function setConnection(PDO $connection): void
    {
        $connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        self::$connection = $connection;
        OrderItem::setConnection($connection);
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
     * CREATE (checkout - not implemented yet)
     * ============================================================ */

    public static function create(
        int $customerId,
        int $shippingAddressId,
        array $items,
        string $paymentMethod,
        string $shippingMethod,
        ?int $billingProfileId = null,
        ?string $customerNote = null
    ): static {
        throw new LogicException(
            'Order::create() is not implemented yet (needs the checkout and the CustomerAddress model).'
        );
    }


    /* ============================================================
     * ORDER ITEMS
     * ============================================================ */

    /**
     * @return OrderItem[]
     */
    public function getItems(): array
    {
        return OrderItem::getByOrder((int) $this->id);
    }

    public function getItemCount(): int
    {
        $stmt = self::getConnection()->prepare(
            'SELECT COUNT(*) FROM order_items WHERE order_id = :id'
        );
        $stmt->execute([':id' => $this->id]);

        return (int) $stmt->fetchColumn();
    }

    /** Number of pieces in the order (the sum of the quantities of all lines). */
    public function getPieceCount_CC(): int
    {
        $stmt = self::getConnection()->prepare(
            'SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE order_id = :id'
        );
        $stmt->execute([':id' => $this->id]);

        return (int) $stmt->fetchColumn();
    }

    /** Status for the BUYER (English, short). The staff version is getStatusLabel_CC(). */
    public function getCustomerStatusLabel_CC(): string
    {
        if ($this->isCancelled_CC()) {
            return 'Cancelled';
        }
        if ($this->isAwaitingPayment_CC()) {
            return 'Awaiting payment';
        }
        if ($this->status === 'delivered') {
            return 'Delivered';
        }
        if ($this->isShipped_CC()) {
            return 'Shipped';
        }

        return $this->isPaid_CC() ? 'Preparing' : 'Pending';
    }


    /* ============================================================
     * STATUS MANAGEMENT
     * ============================================================ */

    public function setStatus(string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException("Unknown order status '{$status}'.");
        }

        // States with their own date column / rules go through the dedicated methods.
        if ($status === 'shipped') {
            return $this->markAsShipped();
        }
        if ($status === 'cancelled') {
            return $this->cancel();
        }
        if ($status === 'delivered') {
            return $this->markAsDelivered();
        }

        return $this->update_CC(
            'status = :status',
            [':status' => $status],
            'status <> \'cancelled\''
        );
    }

    /**
     * Rejects the order; allowed in every state except "cancelled".
     */
    public function cancel(): bool
    {
        // An order that waits for the payment provider is cancelled only by the system (it must give the stock back)
        return $this->update_CC(
            'status = \'cancelled\', cancelled_at = :now, cancel_reason = \'' . self::CANCEL_OPERATOR . '\'',
            [':now' => self::now_CC()],
            'status NOT IN (\'cancelled\', \'awaiting_payment\')'
        );
    }


    /* ============================================================
     * PAYMENT MANAGEMENT
     * ============================================================ */

    /**
     * Manual confirmation by an operator (cash on delivery, bank transfer). False when the order is cancelled, already
     * paid, waits for a payment provider or is paid online: those are marked as paid ONLY by the provider's message
     * (OrderCheckout_CC::markPaid_CC()).
     */
    public function markAsPaid(): bool
    {
        return $this->update_CC(
            'payment_status = \'paid\', paid_at = :now, status = IF(status = \'pending\', \'paid\', status)',
            [':now' => self::now_CC()],
            'status NOT IN (\'cancelled\', \'awaiting_payment\') AND payment_status <> \'paid\' AND ' . self::notOnlineSql_CC()
        );
    }

    public function markPaymentFailed(): bool
    {
        return $this->update_CC(
            'payment_status = \'failed\'',
            [],
            'status <> \'cancelled\' AND payment_status NOT IN (\'paid\', \'failed\')'
        );
    }

    public function markAsRefunded(): bool
    {
        return $this->update_CC(
            'payment_status = \'refunded\'',
            [],
            'payment_status = \'paid\''
        );
    }


    /* ============================================================
     * SHIPPING MANAGEMENT
     * ============================================================ */

    /** An empty address is allowed (no link); otherwise only a valid http:// or https:// address up to 500 characters. */
    public static function isValidTrackingUrl_CC(string $url): bool
    {
        $url = trim($url);

        return $url === ''
            || (mb_strlen($url) <= 500
                && filter_var($url, FILTER_VALIDATE_URL) !== false
                && preg_match('~^https?://~i', $url) === 1);
    }

    /**
     * Stores courier, tracking number and the optional tracking link (an empty string clears the value).
     *
     * @throws InvalidArgumentException when the link is not an http(s) address (see isValidTrackingUrl_CC())
     */
    public function setTracking(string $carrier, string $trackingNumber, string $trackingUrl = ''): bool
    {
        $carrier = trim($carrier);
        $trackingNumber = trim($trackingNumber);
        $trackingUrl = trim($trackingUrl);

        if (!self::isValidTrackingUrl_CC($trackingUrl)) {
            throw new InvalidArgumentException('The tracking link must be a valid http:// or https:// address.');
        }

        return $this->update_CC(
            'carrier = :carrier, tracking_number = :tracking, tracking_url = :tracking_url',
            [
                ':carrier' => $carrier !== '' ? mb_substr($carrier, 0, 50) : null,
                ':tracking' => $trackingNumber !== '' ? mb_substr($trackingNumber, 0, 100) : null,
                ':tracking_url' => $trackingUrl !== '' ? $trackingUrl : null,
            ],
            '1 = 1'
        );
    }

    /**
     * False when the order is cancelled, already shipped or delivered, waits for a payment provider, or is an online
     * order that the provider has not confirmed as paid. Cash on delivery may be shipped unpaid.
     */
    public function markAsShipped(): bool
    {
        $pdo = self::getConnection();
        $pdo->beginTransaction();

        try {
            $changed = $this->update_CC(
                'status = \'shipped\', shipped_at = :now',
                [':now' => self::now_CC()],
                'status NOT IN (\'cancelled\', \'shipped\', \'delivered\', \'awaiting_payment\')
                 AND (payment_status = \'paid\' OR ' . self::notOnlineSql_CC() . ')'
            );

            if ($changed) {
                // Cash on delivery: the stock leaves now, together with the parcel
                (new OrderCheckout_CC($pdo))->takeStockOnShip_CC((int) $this->id);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();

            throw $e;
        }

        if ($changed) {
            $this->reload_CC();
        }

        return $changed;
    }

    /**
     * Only a shipped order can be delivered.
     */
    public function markAsDelivered(): bool
    {
        return $this->update_CC(
            'status = \'delivered\', delivered_at = :now',
            [':now' => self::now_CC()],
            'status = \'shipped\''
        );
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

    public static function findByOrderNumber(string $orderNumber): ?static
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . ' WHERE order_number = :number LIMIT 1'
        );
        $stmt->execute([':number' => $orderNumber]);
        $row = $stmt->fetch();

        return $row === false ? null : self::hydrate_CC($row);
    }

    /**
     * @return static[]
     */
    public static function getByCustomer(int $customerId, int $limit = 20, int $offset = 0): array
    {
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . '
             WHERE customer_id = :customer_id AND ' . self::realOrderSql_CC() . '
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':customer_id', $customerId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateAll_CC($stmt->fetchAll());
    }

    /**
     * WMS customers list: number of orders per customer for the given ids.
     *
     * @param int[] $customerIds
     * @return array<int, int> customer id => number (customers without orders are missing)
     */
    public static function countsByCustomers_CC(array $customerIds): array
    {
        $customerIds = array_values(array_unique(array_map('intval', $customerIds)));
        if ($customerIds === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($customerIds), '?'));
        $stmt = self::getConnection()->prepare(
            'SELECT customer_id, COUNT(*) AS cnt FROM ' . self::TABLE . '
             WHERE customer_id IN (' . $marks . ') AND ' . self::realOrderSql_CC() . ' GROUP BY customer_id'
        );
        $stmt->execute($customerIds);

        $counts = [];
        foreach ($stmt->fetchAll() as $row) {
            $counts[(int) $row['customer_id']] = (int) $row['cnt'];
        }

        return $counts;
    }

    public static function countByCustomer(int $customerId): int
    {
        $stmt = self::getConnection()->prepare(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE customer_id = :customer_id AND ' . self::realOrderSql_CC()
        );
        $stmt->execute([':customer_id' => $customerId]);

        return (int) $stmt->fetchColumn();
    }


    /* ============================================================
     * ADMINISTRATION (WMS)
     * ============================================================ */

    /**
     * Orders of all sites for the WMS list, newest first.
     *
     * @param array{site?: string, state?: string, q?: string} $filters
     *        site  = 'eu' | 'bg'; state = key of {@see Order::ADMIN_STATES};
     *        q     = part of the order number, e-mail or recipient name
     * @return static[]
     */
    public static function searchAdmin_CC(array $filters, int $limit, int $offset): array
    {
        [$where, $params] = self::buildAdminWhere_CC($filters);
        $stmt = self::getConnection()->prepare(
            'SELECT * FROM ' . self::TABLE . $where . '
             ORDER BY created_at DESC, id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue($name, $value);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return self::hydrateAll_CC($stmt->fetchAll());
    }

    /**
     * @param array{site?: string, state?: string, q?: string} $filters
     */
    public static function countAdmin_CC(array $filters): int
    {
        [$where, $params] = self::buildAdminWhere_CC($filters);
        $stmt = self::getConnection()->prepare('SELECT COUNT(*) FROM ' . self::TABLE . $where);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Saves the internal staff note (an empty string clears it).
     */
    public function setAdminNote_CC(string $note): bool
    {
        $note = trim($note);

        return $this->update_CC(
            'admin_note = :note',
            [':note' => $note !== '' ? mb_substr($note, 0, 5000) : null],
            '1 = 1'
        );
    }

    public function hasAdminNote_CC(): bool
    {
        return $this->adminNote !== null && $this->adminNote !== '';
    }

    public function isCancelled_CC(): bool
    {
        return $this->status === 'cancelled';
    }

    /** Waits for the payment provider (online payment started, not confirmed yet). */
    public function isAwaitingPayment_CC(): bool
    {
        return $this->status === 'awaiting_payment';
    }

    /** Cancelled by the system (payment failed / expired), not by an operator. */
    public function isAutoCancelled_CC(): bool
    {
        return $this->status === 'cancelled'
            && in_array($this->cancelReason, [self::CANCEL_PAYMENT_FAILED, self::CANCEL_PAYMENT_EXPIRED], true);
    }

    /** Card / Stripe: the payment is settled only by the provider. */
    public function isOnlinePayment_CC(): bool
    {
        return in_array($this->paymentMethod, self::ONLINE_METHODS, true);
    }

    /** The "платено" button: manual payment only for cash on delivery, bank transfer and the like. */
    public function canMarkPaid_CC(): bool
    {
        return !$this->isCancelled_CC() && !$this->isAwaitingPayment_CC() && !$this->isPaid_CC()
            && !$this->isOnlinePayment_CC();
    }

    /** The "изпратена" button: not before an online payment is confirmed; cash on delivery may go unpaid. */
    public function canShip_CC(): bool
    {
        return !$this->isCancelled_CC() && !$this->isAwaitingPayment_CC() && !$this->isShipped_CC()
            && ($this->isPaid_CC() || !$this->isOnlinePayment_CC());
    }

    /** The "отхвърли" button: not for an order the system is still waiting for (it gives the stock back itself). */
    public function canCancel_CC(): bool
    {
        return !$this->isCancelled_CC() && !$this->isAwaitingPayment_CC();
    }

    /** Status for the staff, in Bulgarian. */
    public function getStatusLabel_CC(): string
    {
        if ($this->isCancelled_CC()) {
            return match ($this->cancelReason) {
                self::CANCEL_PAYMENT_FAILED => 'Плащането е неуспешно',
                self::CANCEL_PAYMENT_EXPIRED => 'Плащането не е извършено (изтекло)',
                default => 'Отхвърлена от оператор',
            };
        }
        if ($this->isAwaitingPayment_CC()) {
            return 'Чака онлайн плащане';
        }
        if ($this->isShipped_CC()) {
            return 'Изпратена';
        }

        if ($this->hasStockShortage_CC()) {
            return 'Платена, НЯМА НАЛИЧНОСТ';
        }

        return $this->isPaid_CC() ? 'Платена, неизпратена' : 'Чака плащане';
    }

    public function isShipped_CC(): bool
    {
        return in_array($this->status, ['shipped', 'delivered'], true);
    }

    public function isPaid_CC(): bool
    {
        return $this->paymentStatus === 'paid';
    }

    /**
     * Row class of the WMS list; same meaning and colours as the old sell.php
     * (colours are in WMS/css/main.css): action = not paid, not shipped;
     * expected = shipped, not paid; paid = paid, not shipped; rejected = cancelled.
     */
    public function getRowClass_CC(): string
    {
        if ($this->isAutoCancelled_CC()) {
            return 'order-payment-failed';
        }
        if ($this->isCancelled_CC()) {
            return 'order-rejected';
        }
        if ($this->isAwaitingPayment_CC()) {
            return 'order-awaiting';
        }
        if (!$this->isShipped_CC() && $this->hasStockShortage_CC()) {
            return 'order-shortage';
        }
        if (!$this->isShipped_CC() && !$this->isPaid_CC()) {
            return 'order-action';
        }
        if ($this->isShipped_CC() && !$this->isPaid_CC()) {
            return 'order-expected';
        }
        if (!$this->isShipped_CC() && $this->isPaid_CC()) {
            return 'order-paid';
        }

        return '';
    }

    public function getPaymentLabel_CC(): string
    {
        if ($this->paymentMethod === null || $this->paymentMethod === '') {
            return '—';
        }

        return self::PAYMENT_LABELS[$this->paymentMethod] ?? $this->paymentMethod;
    }

    /** "12 345.60 €" / "6.00 лв." for an amount in the currency of this order. */
    public function formatMoney_CC(?string $amount): string
    {
        return $amount === null ? '—' : self::formatAmount_CC($amount, $this->currency);
    }

    /** "12 345.60 €" / "6.00 лв." for an amount in the given currency (BGN, EUR, ...). */
    public static function formatAmount_CC(string $amount, string $currency): string
    {
        $symbol = $currency === 'BGN' ? 'лв.' : ($currency === 'EUR' ? '€' : $currency);

        return number_format((float) $amount, 2, '.', ' ') . ' ' . $symbol;
    }

    /**
     * Statistics of all orders found by the same filters as the list (not only one
     * page), per currency because BGN and EUR amounts must not be added together.
     *
     * paid      = paid and not rejected;     unpaid = not paid and not rejected;
     * cancelled = rejected (paid or not);    total  = paid + unpaid + cancelled.
     *
     * @param array<string, string> $filters same keys as {@see Order::searchAdmin_CC()}
     * @return array<string, array<string, int|string>> currency => [total_count, total_sum,
     *         paid_count, paid_sum, unpaid_count, unpaid_sum, cancelled_count, cancelled_sum]
     */
    public static function statsAdmin_CC(array $filters): array
    {
        [$where, $params] = self::buildAdminWhere_CC($filters);
        $stmt = self::getConnection()->prepare(
            'SELECT currency,
                    COUNT(*) AS total_count,
                    COALESCE(SUM(total_amount), 0) AS total_sum,
                    COALESCE(SUM(CASE WHEN status <> \'cancelled\' AND payment_status = \'paid\' THEN 1 ELSE 0 END), 0) AS paid_count,
                    COALESCE(SUM(CASE WHEN status <> \'cancelled\' AND payment_status = \'paid\' THEN total_amount ELSE 0 END), 0) AS paid_sum,
                    COALESCE(SUM(CASE WHEN status <> \'cancelled\' AND payment_status <> \'paid\' THEN 1 ELSE 0 END), 0) AS unpaid_count,
                    COALESCE(SUM(CASE WHEN status <> \'cancelled\' AND payment_status <> \'paid\' THEN total_amount ELSE 0 END), 0) AS unpaid_sum,
                    COALESCE(SUM(CASE WHEN status = \'cancelled\' THEN 1 ELSE 0 END), 0) AS cancelled_count,
                    COALESCE(SUM(CASE WHEN status = \'cancelled\' THEN total_amount ELSE 0 END), 0) AS cancelled_sum
             FROM ' . self::TABLE . $where . '
             GROUP BY currency
             ORDER BY currency'
        );
        $stmt->execute($params);

        $stats = [];
        foreach ($stmt->fetchAll() as $row) {
            $currency = (string) $row['currency'];
            unset($row['currency']);
            $stats[$currency] = $row;
        }

        return $stats;
    }

    /**
     * WMS dashboard: orders created in [$fromUtc, $toUtc) (UTC "Y-m-d H:i:s"), rejected ones not counted,
     * and all orders that are neither shipped nor rejected (whatever their date). All amounts are EUR.
     *
     * @return array{today_count: int, today_sum: string, unshipped_count: int}
     */
    public static function dashboardStats_CC(string $fromUtc, string $toUtc): array
    {
        $stmt = self::getConnection()->prepare(
            "SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS total
             FROM " . self::TABLE . "
             WHERE created_at >= :from AND created_at < :to AND status NOT IN ('cancelled', 'awaiting_payment')"
        );
        $stmt->execute([':from' => $fromUtc, ':to' => $toUtc]);
        $today = $stmt->fetch();

        $unshipped = self::getConnection()->query(
            "SELECT COUNT(*) FROM " . self::TABLE . " WHERE status NOT IN ('shipped', 'delivered', 'cancelled', 'awaiting_payment')"
        )->fetchColumn();

        return [
            'today_count'     => (int) $today['cnt'],
            'today_sum'       => (string) $today['total'],
            'unshipped_count' => (int) $unshipped,
        ];
    }

    /** UTC date from the model => "d.m.Y H:i" in Europe/Sofia ('' when empty). */
    public static function formatDate_CC(?DateTimeImmutable $date): string
    {
        if ($date === null) {
            return '';
        }

        return $date->setTimezone(new DateTimeZone('Europe/Sofia'))->format('d.m.Y H:i');
    }


    /* ============================================================
     * INTERNAL
     * ============================================================ */

    /**
     * Runs a conditional UPDATE on this order (always touches updated_at) and
     * reloads the object. True when exactly one row matched the condition.
     *
     * @param array<string, mixed> $params
     */
    private function update_CC(string $set, array $params, string $condition): bool
    {
        if ($this->id === null) {
            return false;
        }

        $stmt = self::getConnection()->prepare(
            'UPDATE ' . self::TABLE . ' SET ' . $set . ', updated_at = :updated_at
             WHERE id = :id AND ' . $condition
        );
        $stmt->execute($params + [':updated_at' => self::now_CC(), ':id' => $this->id]);
        $changed = $stmt->rowCount() === 1;

        if ($changed) {
            $this->reload_CC();
        }

        return $changed;
    }

    private function reload_CC(): void
    {
        $stmt = self::getConnection()->prepare('SELECT * FROM ' . self::TABLE . ' WHERE id = :id');
        $stmt->execute([':id' => $this->id]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $this->applyRow_CC($row);
        }
    }

    private static function now_CC(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function hydrate_CC(array $row): static
    {
        $order = new static();
        $order->applyRow_CC($row);

        return $order;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return static[]
     */
    private static function hydrateAll_CC(array $rows): array
    {
        return array_map(static fn (array $row): static => self::hydrate_CC($row), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function applyRow_CC(array $row): void
    {
        $text = static fn (string $key): ?string => $row[$key] !== null ? (string) $row[$key] : null;

        $this->id = (int) $row['id'];
        $this->customerId = $row['customer_id'] !== null ? (int) $row['customer_id'] : null;
        $this->siteCode = (string) $row['site_code'];
        $this->legacySaleId = $row['legacy_sale_id'] !== null ? (int) $row['legacy_sale_id'] : null;
        $this->orderNumber = (string) $row['order_number'];

        $this->status = (string) $row['status'];
        $this->currency = (string) $row['currency'];
        $this->subtotal = (string) $row['subtotal'];
        $this->shippingAmount = (string) $row['shipping_amount'];
        $this->discountAmount = (string) $row['discount_amount'];
        $this->taxAmount = (string) $row['tax_amount'];
        $this->totalAmount = (string) $row['total_amount'];

        $this->paymentMethod = $text('payment_method');
        $this->paymentStatus = (string) $row['payment_status'];

        $this->shippingMethod = $text('shipping_method');
        $this->carrier = $text('carrier');
        $this->trackingNumber = $text('tracking_number');
        $this->trackingUrl = $text('tracking_url');

        $this->customerEmail = $text('customer_email');
        $this->customerPhone = $text('customer_phone');

        $this->shippingFirstName = $text('shipping_first_name');
        $this->shippingLastName = $text('shipping_last_name');
        $this->shippingPhone = $text('shipping_phone');
        $this->shippingCountryCode = (string) $row['shipping_country_code'];
        $this->shippingCity = $text('shipping_city');
        $this->shippingRegion = $text('shipping_region');
        $this->shippingPostcode = $text('shipping_postcode');
        $this->shippingAddressLine1 = $text('shipping_address_line1');
        $this->shippingAddressLine2 = $text('shipping_address_line2');

        $this->billingType = $text('billing_type');
        $this->billingFirstName = $text('billing_first_name');
        $this->billingLastName = $text('billing_last_name');
        $this->billingCompanyName = $text('billing_company_name');
        $this->billingCompanyId = $text('billing_company_id');
        $this->billingVatNumber = $text('billing_vat_number');
        $this->billingContactPerson = $text('billing_contact_person');
        $this->billingCountryCode = $text('billing_country_code');
        $this->billingCity = $text('billing_city');
        $this->billingRegion = $text('billing_region');
        $this->billingPostcode = $text('billing_postcode');
        $this->billingAddressLine1 = $text('billing_address_line1');
        $this->billingAddressLine2 = $text('billing_address_line2');
        $this->billingEmail = $text('billing_email');
        $this->billingPhone = $text('billing_phone');

        $this->customerNote = $text('customer_note');
        $this->adminNote = $text('admin_note');

        $this->createdAt = self::parseDate_CC($text('created_at'));
        $this->updatedAt = self::parseDate_CC($text('updated_at'));
        $this->paidAt = self::parseDate_CC($text('paid_at'));
        $this->shippedAt = self::parseDate_CC($text('shipped_at'));
        $this->deliveredAt = self::parseDate_CC($text('delivered_at'));
        $this->cancelledAt = self::parseDate_CC($text('cancelled_at'));
        $this->cancelReason = $text('cancel_reason');
        $this->stockShortage = (int) $row['stock_shortage'] === 1;
    }

    /** DATETIME columns are stored in UTC. */
    private static function parseDate_CC(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '' || str_starts_with($value, '0000')) {
            return null;
        }

        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }

    /**
     * Start (00:00 Europe/Sofia) of the given Y-m-d day plus $addDays, as a UTC
     * DATETIME string; null when $date is empty or not a valid date.
     */
    private static function sofiaDayStartUtc_CC(string $date, int $addDays): ?string
    {
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Europe/Sofia'));
        if ($day === false || $day->format('Y-m-d') !== $date) {
            return null;
        }
        if ($addDays !== 0) {
            $day = $day->modify('+' . $addDays . ' day');
        }

        return $day->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** SQL: a real order = not waiting for a provider and not cancelled by the system (payment failed / expired). */
    private static function realOrderSql_CC(): string
    {
        return '(status <> \'awaiting_payment\' AND NOT (status = \'cancelled\' AND cancel_reason IN (\'payment_failed\', \'payment_expired\')))';
    }

    /** SQL: the payment method is not an online one (a NULL method counts as not online). */
    private static function notOnlineSql_CC(): string
    {
        return '(payment_method IS NULL OR payment_method NOT IN (\'' . implode('\', \'', self::ONLINE_METHODS) . '\'))';
    }

    /**
     * @param array{site?: string, state?: string, q?: string, created_from?: string,
     *     created_to?: string, paid_from?: string, paid_to?: string} $filters
     *     created_* / paid_* are inclusive Y-m-d days in Europe/Sofia
     * @return array{0: string, 1: array<string, string>} [" WHERE ..." or "", bound params]
     */
    private static function buildAdminWhere_CC(array $filters): array
    {
        $conditions = [];
        $params = [];

        $site = $filters['site'] ?? '';
        if ($site === 'eu' || $site === 'bg') {
            $conditions[] = 'site_code = :site';
            $params[':site'] = $site;
        }

        $open = 'status NOT IN (\'cancelled\', \'shipped\', \'delivered\', \'awaiting_payment\')';
        $state = $filters['state'] ?? '';
        if (!in_array($state, ['awaiting', 'payment_failed'], true)) {
            // The normal list shows real orders only, not the attempts to pay online that did not end in a payment
            $conditions[] = self::realOrderSql_CC();
        }
        switch ($state) {
            case 'action':
                $conditions[] = $open . ' AND payment_status = \'unpaid\'';
                break;
            case 'paid':
                $conditions[] = $open . ' AND payment_status = \'paid\'';
                break;
            case 'shortage':
                $conditions[] = $open . ' AND stock_shortage = 1';
                break;
            case 'shipped':
                $conditions[] = 'status IN (\'shipped\', \'delivered\')';
                break;
            case 'cancelled':
                $conditions[] = 'status = \'cancelled\'';
                break;
            case 'awaiting':
                $conditions[] = 'status = \'awaiting_payment\'';
                break;
            case 'payment_failed':
                $conditions[] = 'status = \'cancelled\' AND cancel_reason IN (\'payment_failed\', \'payment_expired\')';
                break;
        }

        // Date ranges: whole days in Europe/Sofia, converted to the UTC values of the table
        $ranges = [
            'created_at' => [$filters['created_from'] ?? '', $filters['created_to'] ?? '', 'created'],
            'paid_at' => [$filters['paid_from'] ?? '', $filters['paid_to'] ?? '', 'paid'],
        ];
        foreach ($ranges as $column => [$from, $to, $name]) {
            $fromUtc = self::sofiaDayStartUtc_CC($from, 0);
            if ($fromUtc !== null) {
                $conditions[] = $column . ' >= :' . $name . '_from';
                $params[':' . $name . '_from'] = $fromUtc;
            }
            $toUtc = self::sofiaDayStartUtc_CC($to, 1);
            if ($toUtc !== null) {
                $conditions[] = $column . ' < :' . $name . '_to';
                $params[':' . $name . '_to'] = $toUtc;
            }
        }

        $q = trim($filters['q'] ?? '');
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $conditions[] = '(order_number LIKE :q1 OR customer_email LIKE :q2
                OR shipping_first_name LIKE :q3 OR shipping_last_name LIKE :q4
                OR CONCAT_WS(\' \', shipping_first_name, shipping_last_name) LIKE :q5)';
            foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $name) {
                $params[':' . $name] = $like;
            }
        }

        return [$conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions), $params];
    }
}
