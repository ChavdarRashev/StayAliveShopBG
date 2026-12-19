<?php

declare(strict_types=1);

require_once __DIR__ . '/class/item.php';

use Rashev\CommercePHP\Model\Cart_CC;
use Rashev\CommercePHP\Model\CartCookie_CC;

/**
 * Synchronises the cart with the Customer right after a successful login.
 * Used by login.php and login_ajax.php; call it BEFORE any output.
 *
 * - the cookie cart is a guest cart: it is merged into the cart of the Customer
 *   (or becomes it), the bigger quantity of a product stays;
 * - the browser has no cart (new browser): the Customer's own cart is loaded;
 * - in every case the cart token is replaced by a new one and the cookie is renewed.
 *
 * A problem with the cart must never stop the login, so errors are only logged.
 */
function cart_merge_after_login_CC(PDO $pdo, int $customerId): void
{
    try {
        $cookie = new CartCookie_CC();
        $cart   = new Cart_CC($pdo);
        $token  = $cookie->readToken();

        $loaded = ($token !== null && $cart->loadByToken_CC($token))
            || $cart->loadByCustomer_CC($customerId);

        if (!$loaded) {
            return; // No cart anywhere: it is created at the first "Add to basket".
        }

        $newToken = $cookie->generateToken();

        if ($cart->attachToCustomer_CC($customerId, $newToken)) {
            $cookie->send($newToken);
        }
    } catch (Throwable $e) {
        error_log('Cart merge after login failed: ' . $e->getMessage());
    }
}

/**
 * The cart for display (basket page and header counter). Read only: nothing is changed.
 *
 * The cart is found by the cookie token, never by the PHP session. A Customer without a
 * usable cookie cart gets his own cart (found by customer id).
 *
 * A line is "available" if its variant is still sold and in stock. An item on pre-order is NEVER
 * available in the cart: it is bought alone with the "Pre-order" button (see buynow_summary_CC()).
 * Only this yes/no is returned, never the stock quantity. The current price is used for the total;
 * the quantity is checked against the stock later, when the order is confirmed.
 *
 * @return array{lines: array<int, array<string, mixed>>, pieces: int, total: string}
 */
function cart_summary_CC(PDO $pdo, ?int $customerId): array
{
    $result = ['lines' => [], 'pieces' => 0, 'total' => '0.00'];

    $cart   = new Cart_CC($pdo);
    $token  = (new CartCookie_CC())->readToken();
    $loaded = $token !== null && $cart->loadByToken_CC($token);

    // A logged-in Customer sees his own cart (the cookie may be missing, a guest cart or a foreign one).
    if ($customerId !== null && (!$loaded || $cart->getCustomerId() !== $customerId)) {
        $loaded = $cart->loadByCustomer_CC($customerId);
    }

    $lines = $loaded ? $cart->getItems() : [];

    if ($lines === []) {
        return $result;
    }

    $variants = (new Item($pdo))->getCartVariants_CC(array_column($lines, 'variant_id'));

    // Money is counted in cents (integers), never as float. Prices always have two decimals.
    $toCents    = static fn (string $price): int => (int) str_replace('.', '', $price);
    $totalCents = 0;

    foreach ($lines as $i => $line) {
        $v         = $variants[$line['variant_id']] ?? null;
        // Available = still sold, in stock and NOT on pre-order (a pre-order item never goes through the cart).
        $available = $v !== null && $v['in_stock'] > 0 && $v['preorder_date'] === null;
        $price     = $available ? $v['price'] : $line['unit_price'];
        $lineCents = $toCents($price) * $line['quantity'];

        $lines[$i]['data']          = $v;
        $lines[$i]['preorder_date'] = $v['preorder_date'] ?? null;
        $lines[$i]['available']     = $available;
        $lines[$i]['price']         = $price;
        $lines[$i]['price_changed'] = $available && $price !== $line['unit_price'];
        $lines[$i]['line_total']    = sprintf('%d.%02d', intdiv($lineCents, 100), $lineCents % 100);

        if ($available) {
            $totalCents       += $lineCents;
            $result['pieces'] += $line['quantity'];
        }
    }

    $result['lines'] = $lines;
    $result['total'] = sprintf('%d.%02d', intdiv($totalCents, 100), $totalCents % 100);

    return $result;
}

/**
 * The single product of "Buy Now" / "Pre-order", in the same shape as cart_summary_CC() (so checkout can
 * use either). The product and the quantity come from $_SESSION['buy_now'] (set by cart_ajax.php, action
 * "buynow"); price, name and availability are always read from the database, never from the browser.
 *
 * The quantity of an item in stock is limited to the stock; a pre-order has no stock, only the
 * Cart_CC::MAX_QUANTITY limit. 'requested' holds the quantity the buyer asked for, so the page can say
 * that it was reduced.
 *
 * @param array{variant_id: int, quantity: int} $buy
 * @return array{lines: array<int, array<string, mixed>>, pieces: int, total: string, requested: int}
 */
function buynow_summary_CC(PDO $pdo, array $buy): array
{
    $result = ['lines' => [], 'pieces' => 0, 'total' => '0.00', 'requested' => (int) $buy['quantity']];

    $variantId = (int) $buy['variant_id'];
    $v         = (new Item($pdo))->getCartVariants_CC([$variantId])[$variantId] ?? null;

    if ($v === null) {
        return $result;
    }

    $isPreorder = $v['preorder_date'] !== null;
    $limit      = $isPreorder ? Cart_CC::MAX_QUANTITY : min($v['in_stock'], Cart_CC::MAX_QUANTITY);
    $quantity   = min((int) $buy['quantity'], $limit);

    if ($quantity < 1) {
        return $result; // out of stock
    }

    $lineCents = (int) str_replace('.', '', $v['price']) * $quantity;
    $total     = sprintf('%d.%02d', intdiv($lineCents, 100), $lineCents % 100);

    $result['lines'][] = [
        'variant_id'    => $variantId,
        'quantity'      => $quantity,
        'unit_price'    => $v['price'],
        'data'          => $v,
        'preorder_date' => $v['preorder_date'],
        'available'     => true,
        'price'         => $v['price'],
        'price_changed' => false,
        'line_total'    => $total,
    ];
    $result['pieces'] = $quantity;
    $result['total']  = $total;

    return $result;
}
