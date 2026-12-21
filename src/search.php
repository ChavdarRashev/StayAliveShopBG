<?php
// Search results page — all products and pages/stories matching ?q=, paginated (/search?q=term). (.bg version)
// Loaded by index.php front controller. $item — Item instance (already created in router).

$q = trim((string)($_GET['q'] ?? ''));
if (mb_strlen($q, 'UTF-8') > 100) {
    $q = mb_substr($q, 0, 100, 'UTF-8');
}
$qLen     = mb_strlen($q, 'UTF-8');
$tooShort = $qLen < 4;
$qHtml    = htmlspecialchars($q, ENT_QUOTES, 'UTF-8');

$page       = max(1, (int)($_GET['page'] ?? 1));
$items      = [];
$pages      = [];
$totalItems = 0;
$totalPages = 0;

if (!$tooShort) {
    $totalItems = $item->countSearchItems_CC($q);
    $totalPages = (int)ceil($totalItems / ITEMS_PER_PAGE);
    $page       = min($page, max(1, $totalPages));
    $offset     = ($page - 1) * ITEMS_PER_PAGE;
    $items      = $totalItems > 0 ? $item->searchItemsPage_CC($q, ITEMS_PER_PAGE, $offset) : [];
    // Pages and stories are listed once, on the first page of results
    $pages      = $page === 1 ? $item->searchPages_CC($q, 20) : [];
}

// Items without variants get a working "Add to basket"; the others open their page.
$simpleVariants = $item->getSimpleVariantIds_CC(array_column($items, 'id'));

$pageTitle      = 'Резултати от търсене';
$og_title       = 'Търсене — StayAliveShop';
$og_type        = 'website';
$og_url         = 'https://' . $_SERVER['HTTP_HOST'] . '/search';
$og_description = 'Търсене в каталога на StayAliveShop.';

$pgHref = static function (int $p) use ($q): string {
    return '/search?q=' . rawurlencode($q) . ($p > 1 ? '&page=' . $p : '');
};

header('Content-Type: text/html; charset=UTF-8');
header('X-Robots-Tag: noindex, follow'); // search result URLs must not be indexed
require_once __DIR__ . '/header.php';
?>

<main role="main">
    <div class="container-xl item-main">

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Търсене</li>
            </ol>
        </nav>

        <h1>Търсене</h1>

        <form action="/search" method="get" class="mb-4" role="search">
            <div class="input-group">
                <input type="search" name="q" class="form-control" value="<?= $qHtml ?>"
                       maxlength="100" placeholder="Търсене" aria-label="Търсене" autocomplete="off">
                <button type="submit" class="btn btn-dark">Търси</button>
            </div>
        </form>

        <?php if ($q === ''): ?>
            <p>Въведете поне 4 символа, за да търсите в магазина.</p>
        <?php elseif ($tooShort): ?>
            <p>Моля, въведете поне 4 символа за търсене.</p>
        <?php elseif ($totalItems === 0 && empty($pages)): ?>
            <p class="mt-4">Няма намерени резултати за <strong>&bdquo;<?= $qHtml ?>&ldquo;</strong>.</p>
            <?php $suggestion = $item->suggestSearchTerm_CC($q); ?>
            <?php if ($suggestion !== null): ?>
                <p class="fs-5">Да не би да търсите:
                    <a href="/search?q=<?= rawurlencode($suggestion) ?>"><strong><?= htmlspecialchars($suggestion, ENT_QUOTES, 'UTF-8') ?></strong></a>?
                </p>
            <?php endif; ?>
            <p>Проверете правописа, опитайте с по-кратка или по-обща дума или разгледайте
                <a href="/bestsellers">най-продаваните</a> и <a href="/newarrivals">новите продукти</a>.</p>
        <?php else: ?>

            <div class="filter-bar mb-2">
                <p class="filter-bar-count mb-0">
                    <?= $totalItems ?> <?= $totalItems === 1 ? 'продукт' : 'продукта' ?>
                    за &bdquo;<?= $qHtml ?>&ldquo;
                    <?php if ($totalPages > 1): ?>
                        — страница <?= $page ?> от <?= $totalPages ?>
                    <?php endif; ?>
                </p>
            </div>

            <?php if (!empty($items)): ?>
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

            <?php if (!empty($pages)): ?>
                <h2 class="h4 mt-5">Страници и статии</h2>
                <ul class="list-unstyled">
                    <?php foreach ($pages as $pg): ?>
                        <li class="mb-2">
                            <span class="me-1"><?= $pg['type'] === 'story' ? '📖' : '📄' ?></span>
                            <a href="<?= htmlspecialchars($pg['url'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($pg['name'], ENT_QUOTES, 'UTF-8') ?></a>
                            <span class="badge text-bg-light border ms-1"><?= $pg['type'] === 'story' ? 'статия' : 'страница' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

        <?php endif; ?>

    </div>
</main>

<?php
require_once __DIR__ . '/footer.php';
?>
