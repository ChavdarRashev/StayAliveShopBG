<?php

declare(strict_types=1);

/**
 * Delivery in Bulgaria (.bg). Change the values here: the basket, the checkout, the product page and the
 * "how to buy" page read them. The delivery price list in the database is NOT used by this site.
 */
define('SHIPPING_PRICE_EUR', '3.00');       // price of the delivery
define('FREE_SHIPPING_FROM_EUR', '60.00');  // items for this amount or more: the delivery is free
define('ORDER_CUTOFF_HOUR', 17);            // ordered until this hour = delivered on the next working day

/** Delivery price in cents for a given value of the items in cents. */
function shipping_cents_CC(int $itemsCents): int
{
    return $itemsCents >= (int) round((float) FREE_SHIPPING_FROM_EUR * 100)
        ? 0
        : (int) round((float) SHIPPING_PRICE_EUR * 100);
}

/** One sentence about the price of the delivery (plain text). */
function shipping_price_text_CC(): string
{
    return 'Доставка в България: € ' . SHIPPING_PRICE_EUR . ', безплатна за поръчки от € ' . FREE_SHIPPING_FROM_EUR . '.';
}

/** One sentence about the delivery time (plain text). */
function delivery_time_text_CC(): string
{
    return 'Поръчки, направени до ' . ORDER_CUTOFF_HOUR . ':00 ч. в работен ден, се доставят на следващия работен ден.';
}
