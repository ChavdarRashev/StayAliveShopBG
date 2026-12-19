<?php
/**
 * The basket button of a catalog card.
 *
 * Expects (set by the page before the include):
 *   $basketItemId    int    id of the item
 *   $basketUrl       string URL of the item page, already HTML-escaped
 *   $simpleVariants  array  item id => variant id, from Item::getSimpleVariantIds_CC()
 *   $basketPreorder  bool   (optional) the item is on pre-order: the button says "Pre-order" and goes straight
 *                           to checkout (a pre-order item is never put in the basket)
 *
 * An item without variants is added to the basket here (the click is handled by the script
 * in footer.php). An item with models/sizes opens its own page to choose one first.
 */
$basketVariantId = $simpleVariants[$basketItemId] ?? null;
$basketLabel     = !empty($basketPreorder) ? 'Предварителна поръчка' : 'Добави в количката';
?>
<?php if ($basketVariantId !== null): ?>
    <button type="button" class="btn btn-warning rounded-pill text-nowrap item-button js-add-to-basket"
            data-variant-id="<?= (int) $basketVariantId ?>"
            data-action="<?= !empty($basketPreorder) ? 'buynow' : 'add' ?>"
            data-csrf="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>"
            title="<?= $basketLabel ?>">
        <?= $basketLabel ?>
    </button>
<?php else: ?>
    <a href="<?= $basketUrl ?>" class="btn btn-warning rounded-pill text-nowrap item-button"
       title="Изберете модел или размер на страницата на продукта">
        Избери вариант
    </a>
<?php endif; ?>
