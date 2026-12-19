<?php
// Pre-order page — all items with a pre-order date (today or later), the nearest date first.
// Loaded by index.php front controller when URL is /preorder.
// $item — Item instance (already created in router)

$page       = max(1, (int)($_GET['page'] ?? 1));
$offset     = ($page - 1) * ITEMS_PER_PAGE;
$totalItems = $item->countPreorderItems_CC();
$items      = $item->getPreorderItems_CC(ITEMS_PER_PAGE, $offset);
$totalPages = (int)ceil($totalItems / ITEMS_PER_PAGE);
$page       = min($page, max(1, $totalPages));
// Items without variants get a working "Add to basket"; the others open their page.
$simpleVariants = $item->getSimpleVariantIds_CC(array_column($items, 'id'));

$pageTitle      = 'Предварителна поръчка';
$og_title       = $pageTitle . ' — StayAliveShop';
$og_type        = 'website';
$og_url         = 'https://' . $_SERVER['HTTP_HOST'] . '/preorder';
$og_img         = OG_IMAGE;
$og_description = 'Продукти за предварителна поръчка в StayAliveShop. Изпращат се след посочената дата.';

// Closure: build a pagination href for page $p
$pgHref = static function (int $p): string {
    return '/preorder' . ($p > 1 ? '?page=' . $p : '');
};

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">
    <div class="container-xl item-main">

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></li>
            </ol>
        </nav>

        <h1><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></h1>

        <!-- Product count -->
        <div class="filter-bar mb-2">
            <?php if ($totalItems > 0): ?>
                <p class="filter-bar-count mb-0">
                    <?= $totalItems ?> продукта
                    <?php if ($totalPages > 1): ?>
                        — страница <?= $page ?> от <?= $totalPages ?>
                    <?php endif; ?>
                </p>
            <?php else: ?>
                <span></span>
            <?php endif; ?>
        </div>

        <?php if (empty($items)): ?>
            <p class="mt-4">В момента няма продукти за предварителна поръчка.</p>
        <?php else: ?>

            <!-- Items grid -->
            <div class="row g-4">
                <?php foreach ($items as $ci): ?>
                    <?php
                    $ciName  = htmlspecialchars($ci['name'], ENT_QUOTES, 'UTF-8');
                    $ciBrand = htmlspecialchars($ci['brand'], ENT_QUOTES, 'UTF-8');
                    $ciUrl   = htmlspecialchars(
                        '/' . rawurlencode($ci['category_name']) . '/' . $ci['url'],
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    $ciPrice = number_format($ci['price'], 2);
                    $ciPic   = htmlspecialchars("/items_pic/{$ci['id']}/{$ci['pic']}", ENT_QUOTES, 'UTF-8');
                    ?>
                    <div class="col-12 col-sm-6 col-xl-4 d-flex">
                        <div class="border p-3 d-flex flex-column w-100 rounded-3">
                            <div class="fw-bold text-start mb-2">
                                <a href="<?= $ciUrl ?>" class="item-name-link"><?= $ciName ?></a>
                            </div>
                            <div class="d-flex align-items-start flex-grow-1">
                                <a href="<?= $ciUrl ?>">
                                    <img src="<?= $ciPic ?>"
                                         class="img-fluid pic-item-featured"
                                         alt="<?= $ciName ?>">
                                </a>
                                <div class="justify-content-between ms-3 d-flex flex-column h-100 flex-grow-1">
                                    <div class="mb-auto">
                                        <div class="mb-2">от <span class="company-name-link"><?= $ciBrand ?></span></div>
                                        <?php if ($ci['preorder_date'] !== null): ?>
                                            <div class="text-success mb-1">Предварителна поръчка &middot; <?= (new DateTimeImmutable($ci['preorder_date']))->format('d.m.Y') ?></div>
                                            <?php elseif ($ci['ready'] > 0): ?>
                                            <div class="text-success mb-1">В наличност</div>
                                        <?php else: ?>
                                            <div class="text-danger mb-1">Не е налично</div>
                                        <?php endif; ?>
                                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">
                                            € <?= $ciPrice ?>
                                        </div>
                                    </div>
                                    <div>
                                        <?php if ($ci['ready'] > 0 || $ci['preorder_date'] !== null): ?>
                                            <?php $basketPreorder = $ci['preorder_date'] !== null; $basketItemId = (int) $ci['id']; $basketUrl = $ciUrl; include __DIR__ . '/incl-add-to-basket.php'; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <?php
                $rangeStart = max(1, $page - 2);
                $rangeEnd   = min($totalPages, $page + 2);
                if ($rangeEnd - $rangeStart < 4) {
                    if ($rangeStart === 1) {
                        $rangeEnd = min($totalPages, $rangeStart + 4);
                    } else {
                        $rangeStart = max(1, $rangeEnd - 4);
                    }
                }
                ?>
                <nav aria-label="Страници" class="mt-5">
                    <ul class="pagination justify-content-center flex-wrap">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $page > 1 ? htmlspecialchars($pgHref($page - 1), ENT_QUOTES) : '#' ?>"
                               aria-label="Предишна">&laquo; Предишна</a>
                        </li>

                        <?php if ($rangeStart > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="<?= htmlspecialchars($pgHref(1), ENT_QUOTES) ?>">1</a>
                            </li>
                            <?php if ($rangeStart > 2): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($p = $rangeStart; $p <= $rangeEnd; $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="<?= htmlspecialchars($pgHref($p), ENT_QUOTES) ?>">
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($rangeEnd < $totalPages): ?>
                            <?php if ($rangeEnd < $totalPages - 1): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                            <li class="page-item">
                                <a class="page-link" href="<?= htmlspecialchars($pgHref($totalPages), ENT_QUOTES) ?>">
                                    <?= $totalPages ?>
                                </a>
                            </li>
                        <?php endif; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $page < $totalPages ? htmlspecialchars($pgHref($page + 1), ENT_QUOTES) : '#' ?>"
                               aria-label="Следваща">Следваща &raquo;</a>
                        </li>

                    </ul>
                </nav>
            <?php endif; ?>

        <?php endif; ?>

        <?php include(__DIR__ . '/incl-warning.php'); ?>

    </div>
</main>

<?php
require_once __DIR__ . '/footer.php';
?>
