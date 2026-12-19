<?php

declare(strict_types=1);

namespace Rashev\CommercePHP\Model;

use InvalidArgumentException;
use LogicException;
use PDO;
use Throwable;

/**
 * The order of a buyer who is on his way to pay (tables `orders`, `order_items`, `item_variants`, `cart_items`).
 *
 * Life of an order made here:
 *   createPending_CC()   "Continue to payment": the order is written with status 'awaiting_payment', its lines are a
 *                        snapshot. The stock is only CHECKED, nothing is taken and nothing is reserved.
 *   markPaid_CC()        the payment provider confirmed the payment (webhook): status 'paid', the stock is taken (not
 *                        for a pre-order) and the paid quantities leave the basket. If a line is no longer in stock
 *                        (two buyers paid for the last piece) the order is still paid, with stock_shortage = 1.
 *   cancelUnpaid_CC()    the payment failed / was abandoned: status 'cancelled' (with cancel_reason payment_failed |
 *                        payment_expired). There is nothing to give back.
 * Both end states are reached ONLY from 'awaiting_payment', so a message that comes twice can never take the stock
 * twice.
 *
 * One order is always ONE shipment: all lines are in stock, or all lines are a pre-order of one item.
 * Money is counted in integer cents. All DATETIME values are UTC.
 *
 * Load a record with loadBy...(); the methods fill THIS object and return false when nothing is found.
 */
class OrderCheckout_CC
{
    public const STATUS_AWAITING = 'awaiting_payment';

    /** An order that is still not paid after this time is closed by the cron. */
    public const ABANDON_HOURS = 24;

    public const CURRENCY = 'EUR';

    private ?int $id = null;
    private string $orderNumber = '';
    private string $status = '';
    private string $paymentStatus = '';
    private string $totalAmount = '0.00';
    private ?string $customerEmail = null;
    private ?string $paymentReference = null;
    private bool $isPreorder = false;
    private bool $stockShortage = false;

    /** Why the last createPending_CC() failed: 'stock' | 'invalid' | 'error' (null = no problem). */
    private ?string $problem = null;

    public function __construct(private readonly PDO $pdo)
    {
    }


    /* ============================================================
     * CREATE
     * ============================================================ */

    /**
     * Writes the order (status 'awaiting_payment') with its lines, in one transaction. The stock is not changed.
     * Nothing is stored when it returns false; getProblem_CC() says why ('stock' = a line is no longer in stock).
     *
     * $order: site_code ('eu'|'bg'), customer_id (?int), email, phone (?string), payment_method, shipping_amount
     *         (string '12.50'), note (?string), shipping (first_name, last_name, phone, country_code, city, region,
     *         postcode, address_line1, address_line2) and billing (null, or type, first_name, last_name,
     *         company_name, company_id, vat_number, contact_person, country_code, city, region, postcode,
     *         address_line1, address_line2, email, phone), cart_id (?int: the basket; null for "Buy Now" / pre-order).
     * $lines: the lines of cart_summary_CC() / buynow_summary_CC() (variant_id, quantity, price, preorder_date,
     *         data = row of Item::getCartVariants_CC()). Only available lines are expected.
     *
     * @param array<string, mixed>            $order
     * @param array<int, array<string, mixed>> $lines
     */
    public function createPending_CC(array $order, array $lines): bool
    {
        $this->problem = null;

        if ($lines === [] || !$this->hasSameKind_CC($lines)) {
            $this->problem = 'invalid';

            return false;
        }

        $preorderDates = array_filter(array_column($lines, 'preorder_date'));
        $isPreorder    = $preorderDates !== [];
        $preorderDate  = $isPreorder ? max($preorderDates) : null;

        $subtotal = 0;
        foreach ($lines as $line) {
            $subtotal += $this->cents_CC((string) $line['price']) * (int) $line['quantity'];
        }
        $shipping = $this->cents_CC((string) $order['shipping_amount']);
        $total    = $subtotal + $shipping;

        $now   = gmdate('Y-m-d H:i:s');
        $ship  = $order['shipping'];
        $bill  = $order['billing'] ?? [];

        try {
            if (!$isPreorder && !$this->hasStock_CC($lines)) {
                $this->problem = 'stock';

                return false;
            }

            $this->pdo->beginTransaction();

            // The final number needs the id, so a unique placeholder is written first
            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (
                    order_number, site_code, customer_id, status, currency,
                    subtotal, shipping_amount, discount_amount, tax_amount, total_amount,
                    payment_method, payment_status, customer_email, customer_phone,
                    shipping_first_name, shipping_last_name, shipping_phone, shipping_country_code, shipping_city,
                    shipping_region, shipping_postcode, shipping_address_line1, shipping_address_line2,
                    billing_type, billing_first_name, billing_last_name, billing_company_name, billing_company_id,
                    billing_vat_number, billing_contact_person, billing_country_code, billing_city, billing_region,
                    billing_postcode, billing_address_line1, billing_address_line2, billing_email, billing_phone,
                    customer_note, cart_id, is_preorder, preorder_date, created_at, updated_at
                 ) VALUES (
                    :order_number, :site_code, :customer_id, :status, :currency,
                    :subtotal, :shipping_amount, 0.00, 0.00, :total_amount,
                    :payment_method, \'unpaid\', :customer_email, :customer_phone,
                    :s_first_name, :s_last_name, :s_phone, :s_country, :s_city,
                    :s_region, :s_postcode, :s_line1, :s_line2,
                    :b_type, :b_first_name, :b_last_name, :b_company_name, :b_company_id,
                    :b_vat, :b_contact, :b_country, :b_city, :b_region,
                    :b_postcode, :b_line1, :b_line2, :b_email, :b_phone,
                    :note, :cart_id, :is_preorder, :preorder_date, :created_at, :updated_at
                 )'
            );
            $stmt->execute([
                ':order_number'    => 'T' . bin2hex(random_bytes(9)),
                ':site_code'       => (string) $order['site_code'],
                ':customer_id'     => $order['customer_id'] ?? null,
                ':status'          => self::STATUS_AWAITING,
                ':currency'        => self::CURRENCY,
                ':subtotal'        => $this->money_CC($subtotal),
                ':shipping_amount' => $this->money_CC($shipping),
                ':total_amount'    => $this->money_CC($total),
                ':payment_method'  => (string) $order['payment_method'],
                ':customer_email'  => (string) $order['email'],
                ':customer_phone'  => $order['phone'] ?? null,
                ':s_first_name'    => $ship['first_name'] ?? null,
                ':s_last_name'     => $ship['last_name'] ?? null,
                ':s_phone'         => $ship['phone'] ?? null,
                ':s_country'       => (string) $ship['country_code'],
                ':s_city'          => $ship['city'] ?? null,
                ':s_region'        => $ship['region'] ?? null,
                ':s_postcode'      => $ship['postcode'] ?? null,
                ':s_line1'         => $ship['address_line1'] ?? null,
                ':s_line2'         => $ship['address_line2'] ?? null,
                ':b_type'          => $bill['type'] ?? null,
                ':b_first_name'    => $bill['first_name'] ?? null,
                ':b_last_name'     => $bill['last_name'] ?? null,
                ':b_company_name'  => $bill['company_name'] ?? null,
                ':b_company_id'    => $bill['company_id'] ?? null,
                ':b_vat'           => $bill['vat_number'] ?? null,
                ':b_contact'       => $bill['contact_person'] ?? null,
                ':b_country'       => $bill['country_code'] ?? null,
                ':b_city'          => $bill['city'] ?? null,
                ':b_region'        => $bill['region'] ?? null,
                ':b_postcode'      => $bill['postcode'] ?? null,
                ':b_line1'         => $bill['address_line1'] ?? null,
                ':b_line2'         => $bill['address_line2'] ?? null,
                ':b_email'         => $bill['email'] ?? null,
                ':b_phone'         => $bill['phone'] ?? null,
                ':note'            => $order['note'] ?? null,
                ':cart_id'         => $order['cart_id'] ?? null,
                ':is_preorder'     => $isPreorder ? 1 : 0,
                ':preorder_date'   => $preorderDate,
                ':created_at'      => $now,
                ':updated_at'      => $now,
            ]);
            $orderId = (int) $this->pdo->lastInsertId();

            // EU-26701, BG-26702 ... the id is unique, so the number is unique (and never equals a legacy number)
            $number = strtoupper((string) $order['site_code']) . '-' . $orderId;
            $this->pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute([$number, $orderId]);

            $itemStmt = $this->pdo->prepare(
                'INSERT INTO order_items (
                    order_id, product_id, product_name, product_sku, variant_id, variant_name,
                    quantity, unit_price, discount_amount, tax_amount, line_total, created_at, updated_at
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, 0.00, ?, ?, ?)'
            );
            foreach ($lines as $line) {
                $v         = $line['data'];
                $variant   = trim($v['model'] . ' ' . ($v['size'] !== null ? ($order['site_code'] === 'bg' ? 'Размер: ' : 'Size: ') . $v['size'] : ''));
                $lineCents = $this->cents_CC((string) $line['price']) * (int) $line['quantity'];
                $itemStmt->execute([
                    $orderId, (int) $v['item_id'], (string) $v['name'], (string) $v['code'], (int) $line['variant_id'],
                    $variant === '' ? null : $variant, (int) $line['quantity'], (string) $line['price'],
                    $this->money_CC($lineCents), $now, $now,
                ]);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('OrderCheckout_CC::createPending_CC failed: ' . $e->getMessage());
            $this->problem = 'error';

            return false;
        }

        return $this->loadById_CC($orderId);
    }


    /* ============================================================
     * LOAD
     * ============================================================ */

    public function loadById_CC(int $id): bool
    {
        return $this->loadWhere_CC('id = ?', [$id]);
    }

    /**
     * For the public order page: the order number AND the secret token from the URL must match. The token is not
     * stored, it is calculated again with makeToken_CC() and compared in constant time.
     */
    public function loadByNumberAndToken_CC(string $orderNumber, string $token, string $secret): bool
    {
        if ($token === '' || $secret === '' || !$this->loadWhere_CC('order_number = ?', [$orderNumber])) {
            $this->id = null;

            return false;
        }

        if (!hash_equals($this->makeToken_CC($secret), $token)) {
            $this->id = null;

            return false;
        }

        return true;
    }

    /** For a webhook: the id of the payment at the provider (see setPaymentReference_CC()). */
    public function loadByPaymentReference_CC(string $reference): bool
    {
        return $this->reference_CC($reference) && $this->loadWhere_CC('payment_reference = ?', [$reference]);
    }


    /* ============================================================
     * PAYMENT
     * ============================================================ */

    /** Remembers the payment of the provider (Stripe session id, BORICA order id) in the order. */
    public function setPaymentReference_CC(string $reference): bool
    {
        $this->requireLoaded();

        if (!$this->reference_CC($reference)) {
            return false;
        }

        $stmt = $this->pdo->prepare(
            'UPDATE orders SET payment_reference = ?, updated_at = ? WHERE id = ? AND status = ?'
        );
        $stmt->execute([$reference, gmdate('Y-m-d H:i:s'), $this->id, self::STATUS_AWAITING]);

        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->paymentReference = $reference;

        return true;
    }

    /**
     * The provider confirmed the payment. Returns true only for the call that really changed the order, so the
     * e-mail and everything else that follows is done once. False = already paid, cancelled, not found, or a
     * database error (then the order is still 'awaiting_payment' and the message of the provider can be repeated).
     *
     * In one transaction: the stock is taken (not for a pre-order), the paid quantities leave the basket and the
     * order becomes 'paid'. Check hasStockShortage_CC() afterwards and warn the staff.
     */
    public function markPaid_CC(): bool
    {
        $this->requireLoaded();

        $itemIds = [];

        try {
            $this->pdo->beginTransaction();

            // The row is locked until commit: a repeated message waits and then sees the new status
            $stmt = $this->pdo->prepare('SELECT status, is_preorder, cart_id FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$this->id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($order === false || $order['status'] !== self::STATUS_AWAITING) {
                $this->pdo->rollBack();

                return false;
            }

            // Sorted by variant id, so two orders always lock the stock rows in the same order (no deadlock)
            $stmt = $this->pdo->prepare(
                'SELECT product_id, variant_id, quantity FROM order_items
                 WHERE order_id = ? AND variant_id IS NOT NULL ORDER BY variant_id'
            );
            $stmt->execute([$this->id]);
            $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $shortage = false;
            if ((int) $order['is_preorder'] !== 1) {
                foreach ($lines as $line) {
                    if ($this->takeStock_CC((int) $line['variant_id'], (int) $line['quantity'])) {
                        $itemIds[] = (int) $line['product_id'];
                    } else {
                        $shortage = true;
                    }
                }
            }

            if ($order['cart_id'] !== null) {
                $this->removeFromCart_CC((int) $order['cart_id'], $lines);
            }

            $now = gmdate('Y-m-d H:i:s');
            $this->pdo->prepare(
                'UPDATE orders
                 SET status = \'paid\', payment_status = \'paid\', paid_at = ?, stock_shortage = ?, updated_at = ?
                 WHERE id = ?'
            )->execute([$now, $shortage ? 1 : 0, $now, $this->id]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('OrderCheckout_CC::markPaid_CC failed: ' . $e->getMessage());

            return false;
        }

        $this->updateReady_CC(array_unique($itemIds));
        $this->loadById_CC($this->id);

        return true;
    }

    /**
     * Cash on delivery: the order written by createPending_CC() becomes a real order (status 'pending', unpaid) and
     * its quantities leave the basket. The stock is NOT changed: it is taken when the order is marked as shipped.
     * Returns false when the order is not a waiting cash on delivery order or nothing could be saved.
     */
    public function confirmCod_CC(): bool
    {
        $this->requireLoaded();

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare('SELECT status, payment_method, cart_id FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$this->id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($order === false || $order['status'] !== self::STATUS_AWAITING || $order['payment_method'] !== 'cod') {
                $this->pdo->rollBack();

                return false;
            }

            if ($order['cart_id'] !== null) {
                $stmt = $this->pdo->prepare(
                    'SELECT variant_id, quantity FROM order_items WHERE order_id = ? AND variant_id IS NOT NULL'
                );
                $stmt->execute([$this->id]);
                $this->removeFromCart_CC((int) $order['cart_id'], $stmt->fetchAll(PDO::FETCH_ASSOC));
            }

            $this->pdo->prepare('UPDATE orders SET status = \'pending\', updated_at = ? WHERE id = ?')
                ->execute([gmdate('Y-m-d H:i:s'), $this->id]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('OrderCheckout_CC::confirmCod_CC failed: ' . $e->getMessage());

            return false;
        }

        return $this->loadById_CC($this->id);
    }

    /**
     * Cash on delivery: nothing is taken when the order is placed, the stock is taken when it is shipped.
     * Must be called inside the transaction that marks the order as shipped, so it happens only once.
     * Pre-orders and orders moved from the old site take nothing. A line without enough stock leaves the
     * stock at 0 and marks the order with stock_shortage; the parcel is shipped anyway.
     */
    public function takeStockOnShip_CC(int $orderId): void
    {
        $stmt = $this->pdo->prepare('SELECT payment_method, is_preorder, legacy_sale_id FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($order === false || $order['payment_method'] !== 'cod' || (int) $order['is_preorder'] === 1
            || $order['legacy_sale_id'] !== null
        ) {
            return;
        }

        // Sorted by variant id, the same lock order as markPaid_CC()
        $stmt = $this->pdo->prepare(
            'SELECT product_id, variant_id, quantity FROM order_items
             WHERE order_id = ? AND variant_id IS NOT NULL ORDER BY variant_id'
        );
        $stmt->execute([$orderId]);

        $itemIds  = [];
        $shortage = false;
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $line) {
            $variantId = (int) $line['variant_id'];
            if (!$this->takeStock_CC($variantId, (int) $line['quantity'])) {
                $shortage = true;
                $this->pdo->prepare('UPDATE item_variants SET instock = 0 WHERE id = ? AND instock > 0')
                    ->execute([$variantId]);
            }
            $itemIds[] = (int) $line['product_id'];
        }

        $this->updateReady_CC(array_unique($itemIds));

        if ($shortage) {
            $this->pdo->prepare('UPDATE orders SET stock_shortage = 1 WHERE id = ?')->execute([$orderId]);
        }
    }

    /**
     * The payment failed or was abandoned: the order is cancelled. Returns true only for the call that really
     * cancelled it.
     *
     * @param string $reason Order::CANCEL_PAYMENT_FAILED (the provider reported a failure: payment_status 'failed',
     *                       e.g. Stripe checkout.session.async_payment_failed) or Order::CANCEL_PAYMENT_EXPIRED
     *                       (the session expired, checkout.session.expired, or the buyer gave up: payment_status
     *                       stays 'unpaid'). It is written to orders.cancel_reason, so the WMS can tell these
     *                       orders from the ones an operator rejected.
     */
    public function cancelUnpaid_CC(string $reason): bool
    {
        $this->requireLoaded();

        if (!in_array($reason, [Order::CANCEL_PAYMENT_FAILED, Order::CANCEL_PAYMENT_EXPIRED], true)) {
            throw new InvalidArgumentException("Unknown cancel reason '{$reason}'.");
        }

        $now  = gmdate('Y-m-d H:i:s');
        $stmt = $this->pdo->prepare(
            'UPDATE orders
             SET status = \'cancelled\', payment_status = ?, cancelled_at = ?, cancel_reason = ?, updated_at = ?
             WHERE id = ? AND status = ?'
        );
        $stmt->execute([
            $reason === Order::CANCEL_PAYMENT_FAILED ? 'failed' : 'unpaid', $now, $reason, $now,
            $this->id, self::STATUS_AWAITING,
        ]);
        $changed = $stmt->rowCount() === 1;

        $this->loadById_CC($this->id);

        return $changed;
    }

    /**
     * For the cron: closes the orders that are still not paid after ABANDON_HOURS.
     *
     * @return int number of orders cancelled
     */
    public function cancelAbandoned_CC(int $batchSize = 500): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM orders WHERE status = ? AND created_at < ? ORDER BY created_at LIMIT ' . max(1, $batchSize)
        );
        $stmt->execute([self::STATUS_AWAITING, gmdate('Y-m-d H:i:s', time() - self::ABANDON_HOURS * 3600)]);

        $cancelled = 0;
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $order = new self($this->pdo);

            if ($order->loadById_CC((int) $id) && $order->cancelUnpaid_CC(Order::CANCEL_PAYMENT_EXPIRED)) {
                $cancelled++;
            }
        }

        return $cancelled;
    }

    /* ============================================================
     * PAYMENT MESSAGES (table `payment_events`)
     * ============================================================ */

    /** Was this message of the provider already handled? */
    public function hasPaymentEvent_CC(string $provider, string $eventId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM payment_events WHERE provider = ? AND event_id = ?');
        $stmt->execute([$provider, $eventId]);

        return $stmt->fetchColumn() !== false;
    }

    /** Keeps a handled message of this order. A message that is already kept is ignored. */
    public function addPaymentEvent_CC(
        string $provider,
        string $eventId,
        string $eventType,
        string $amount,
        string $currency,
        string $payload
    ): bool {
        $this->requireLoaded();

        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO payment_events
                (order_id, provider, event_id, event_type, amount, currency, payload, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $this->id, $provider, $eventId, $eventType, $amount, substr($currency, 0, 3), $payload,
            gmdate('Y-m-d H:i:s'),
        ]);

        return $stmt->rowCount() === 1;
    }


    /* ============================================================
     * GETTERS
     * ============================================================ */

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrderNumber(): string
    {
        $this->requireLoaded();

        return $this->orderNumber;
    }

    /**
     * The secret token of the public order page (/order-result?o=<number>&t=<token>): HMAC-SHA256 of the order id with
     * a secret key of the site ($secret, kept in a git-ignored file, never in the database). Nothing is stored: the
     * same token can be calculated again for an e-mail sent later. Without the key nobody can calculate it.
     */
    public function makeToken_CC(string $secret): string
    {
        $this->requireLoaded();

        return hash_hmac('sha256', 'order:' . $this->id, $secret);
    }

    public function getStatus(): string
    {
        $this->requireLoaded();

        return $this->status;
    }

    public function getPaymentStatus(): string
    {
        $this->requireLoaded();

        return $this->paymentStatus;
    }

    /** Amount to pay, e.g. '129.90' (EUR). The provider must be asked for exactly this, never for a browser value. */
    public function getTotalAmount(): string
    {
        $this->requireLoaded();

        return $this->totalAmount;
    }

    public function getCustomerEmail(): ?string
    {
        $this->requireLoaded();

        return $this->customerEmail;
    }

    public function getPaymentReference(): ?string
    {
        $this->requireLoaded();

        return $this->paymentReference;
    }

    public function isAwaitingPayment(): bool
    {
        $this->requireLoaded();

        return $this->status === self::STATUS_AWAITING;
    }

    public function isPreorder(): bool
    {
        $this->requireLoaded();

        return $this->isPreorder;
    }

    /** Paid, but at least one line was no longer in stock: the staff must be warned. */
    public function hasStockShortage_CC(): bool
    {
        $this->requireLoaded();

        return $this->stockShortage;
    }

    /** 'stock' | 'invalid' | 'error' after a failed createPending_CC(), otherwise null. */
    public function getProblem_CC(): ?string
    {
        return $this->problem;
    }


    /* ============================================================
     * STOCK AND BASKET (private)
     * ============================================================ */

    /**
     * Is every line still in stock? Only a check before the buyer goes to pay: nothing is changed or locked.
     *
     * @param array<int, array<string, mixed>> $lines
     */
    private function hasStock_CC(array $lines): bool
    {
        $stmt = $this->pdo->prepare('SELECT instock FROM item_variants WHERE id = ? AND unvisible = 0');
        foreach ($lines as $line) {
            $stmt->execute([(int) $line['variant_id']]);
            $inStock = $stmt->fetchColumn();

            if ($inStock === false || (int) $inStock < (int) $line['quantity']) {
                return false;
            }
        }

        return true;
    }

    /**
     * Takes the quantity from item_variants. The condition instock >= quantity makes the check and the change ONE
     * atomic step, so the stock never goes below zero. A hidden variant is still taken: it was already paid for.
     * False = not enough pieces, nothing is taken.
     */
    private function takeStock_CC(int $variantId, int $quantity): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE item_variants SET instock = instock - :take_qty WHERE id = :id AND instock >= :need_qty'
        );
        $stmt->execute([':take_qty' => $quantity, ':need_qty' => $quantity, ':id' => $variantId]);

        return $stmt->rowCount() === 1;
    }

    /**
     * Removes ONLY the paid quantities from the basket: what the buyer added while paying stays there.
     *
     * @param array<int, array<string, mixed>> $lines rows of order_items
     */
    private function removeFromCart_CC(int $cartId, array $lines): void
    {
        $delete = $this->pdo->prepare('DELETE FROM cart_items WHERE cart_id = ? AND variant_id = ? AND quantity <= ?');
        $reduce = $this->pdo->prepare(
            'UPDATE cart_items SET quantity = quantity - ?, updated_at = ?
             WHERE cart_id = ? AND variant_id = ? AND quantity > ?'
        );
        foreach ($lines as $line) {
            $variantId = (int) $line['variant_id'];
            $quantity  = (int) $line['quantity'];
            $delete->execute([$cartId, $variantId, $quantity]);

            if ($delete->rowCount() === 0) {
                $reduce->execute([$quantity, gmdate('Y-m-d H:i:s'), $cartId, $variantId, $quantity]);
            }
        }
    }
    /**
     * items_main.ready = the sum of the stock of the buyable variants. The same rule as the first statement of
     * Item::recalcItemFromVariants_CC() (class/item.php); the price part of that method does not depend on the stock.
     *
     * @param int[] $itemIds
     */
    private function updateReady_CC(array $itemIds): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE items_main
             SET ready = (SELECT COALESCE(SUM(instock), 0) FROM item_variants
                          WHERE item_id = :variants_item_id AND (is_model = 0 OR only_model = 1) AND unvisible = 0)
             WHERE id = :item_id'
        );
        foreach ($itemIds as $itemId) {
            $stmt->execute([':variants_item_id' => $itemId, ':item_id' => $itemId]);
        }
    }


    /* ============================================================
     * INTERNAL
     * ============================================================ */

    /** @param array<int, mixed> $params */
    private function loadWhere_CC(string $where, array $params): bool
    {
        $stmt = $this->pdo->prepare('SELECT * FROM orders WHERE ' . $where . ' LIMIT 1');
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            $this->id = null;

            return false;
        }

        $this->id               = (int) $row['id'];
        $this->orderNumber      = (string) $row['order_number'];
        $this->status           = (string) $row['status'];
        $this->paymentStatus    = (string) $row['payment_status'];
        $this->totalAmount      = (string) $row['total_amount'];
        $this->customerEmail    = $row['customer_email'] !== null ? (string) $row['customer_email'] : null;
        $this->paymentReference = $row['payment_reference'] !== null ? (string) $row['payment_reference'] : null;
        $this->isPreorder       = (int) $row['is_preorder'] === 1;
        $this->stockShortage    = (int) $row['stock_shortage'] === 1;

        return true;
    }

    /** All lines in stock, or ALL lines of one item on pre-order (never a mix). */
    private function hasSameKind_CC(array $lines): bool
    {
        $preorderLines = array_filter($lines, static fn (array $l): bool => ($l['preorder_date'] ?? null) !== null);

        if ($preorderLines === []) {
            return true;
        }

        return count($preorderLines) === count($lines)
            && count(array_unique(array_map(static fn (array $l): int => (int) $l['data']['item_id'], $lines))) === 1;
    }

    private function reference_CC(string $reference): bool
    {
        return $reference !== '' && strlen($reference) <= 100;
    }

    private function cents_CC(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private function money_CC(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    private function requireLoaded(): void
    {
        if ($this->id === null) {
            throw new LogicException('The order is not loaded.');
        }
    }
}
