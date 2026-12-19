<?php
// Category page — loaded by index.php front controller.
//
// Variables injected by the router:
//   $categoryData   — ['id', 'name', 'slug', 'inherit'] from getCategoryBySlug_CC()
//   $filterContext  — null (no filter) OR array with keys:
//                     mode:'filter'  group, value (filter_groups / filter_values row)
//                     mode:'brand'   brand (brands row)
//                     mode:'shop'    group, value (shop flag like best-sellers)
//                     mode:'price'   group, value, price_min, price_max
//                     all modes also carry seg2, seg3 for building pagination URLs
//   $item           — Item instance (already created in router)

$catId   = (int)$categoryData['id'];
$catName = (string)$categoryData['name'];
$catSlug = rawurlencode($categoryData['slug']);

// Filter panel is available only for the Knives category (menu id = 1)
$showFilterPanel = ($catId === 1);

// Pagination
$page   = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * ITEMS_PER_PAGE;

// ── Multi-filter via GET params (knives only) ─────────────────────────────
// brands[], steels[], price_min, price_max
$mfBrands   = [];
$mfSteels   = [];
$mfPriceMin = null;
$mfPriceMax = null;
$isMultiFilter = false;

if ($showFilterPanel) {
    $mfBrands   = array_values(array_filter(array_map('intval', (array)($_GET['brands'] ?? [])), fn($v) => $v > 0));
    $mfSteels   = array_values(array_filter(array_map('intval', (array)($_GET['steels'] ?? [])), fn($v) => $v > 0));
    $mfPriceMin = (isset($_GET['price_min']) && $_GET['price_min'] !== '') ? (float)$_GET['price_min'] : null;
    $mfPriceMax = (isset($_GET['price_max']) && $_GET['price_max'] !== '') ? (float)$_GET['price_max'] : null;
    $isMultiFilter = !empty($mfBrands) || !empty($mfSteels) || $mfPriceMin !== null || $mfPriceMax !== null;
}

// ── Fetch items and count based on active filter ──────────────────────────
if ($isMultiFilter) {
    // Pass $filterContext so the multi-filter is scoped to the current URL filter (e.g. /knives/shop/new-arrivals)
    $totalItems = $item->countItemsByMultiFilter_CC($catId, $mfBrands, $mfSteels, $mfPriceMin, $mfPriceMax, filterContext: $filterContext);
    $items      = $item->getItemsByMultiFilter_CC($catId, $mfBrands, $mfSteels, $mfPriceMin, $mfPriceMax, ITEMS_PER_PAGE, $offset, filterContext: $filterContext);

} elseif ($filterContext === null) {
    $totalItems = $item->countItemsByCategoryId_CC($catId);
    $items      = $item->getItemsByCategoryId_CC($catId, ITEMS_PER_PAGE, $offset);

} elseif ($filterContext['mode'] === 'filter') {
    $totalItems = $item->countItemsByFilterValue_CC($catId, (int)$filterContext['value']['id']);
    $items      = $item->getItemsByFilterValue_CC($catId, (int)$filterContext['value']['id'], ITEMS_PER_PAGE, $offset);

} elseif ($filterContext['mode'] === 'brand') {
    $totalItems = $item->countItemsByBrandInCategory_CC($catId, (int)$filterContext['brand']['id']);
    $items      = $item->getItemsByBrandInCategory_CC($catId, (int)$filterContext['brand']['id'], ITEMS_PER_PAGE, $offset);

} elseif ($filterContext['mode'] === 'shop') {
    $totalItems = $item->countItemsByShopFilter_CC($catId, (string)$filterContext['value']['slug']);
    $items      = $item->getItemsByShopFilter_CC($catId, (string)$filterContext['value']['slug'], ITEMS_PER_PAGE, $offset);

} elseif ($filterContext['mode'] === 'price') {
    $totalItems = $item->countItemsByPriceRange_CC($catId, $filterContext['price_min'], $filterContext['price_max']);
    $items      = $item->getItemsByPriceRange_CC($catId, $filterContext['price_min'], $filterContext['price_max'], ITEMS_PER_PAGE, $offset);

} else {
    $totalItems = $item->countItemsByCategoryId_CC($catId);
    $items      = $item->getItemsByCategoryId_CC($catId, ITEMS_PER_PAGE, $offset);
}

$totalPages = (int)ceil($totalItems / ITEMS_PER_PAGE);
$page       = min($page, max(1, $totalPages));

// ── Filter panel data (knives only) ──────────────────────────────────────
$panelBrands  = [];
$panelSteels  = [];
$steelGroup   = null;
$sliderMin    = 0;
$sliderMax    = 9999;
$sliderCurMin = 0;
$sliderCurMax = 9999;
$activeChips  = [];

if ($showFilterPanel) {
    $panelBrands = $item->getKnifeMenuBrands_CC();
    $steelGroup  = $item->getFilterGroupByCode_CC($catId, 'blade_steel');
    $panelSteels = $steelGroup ? $item->getFilterValuesByGroupId_CC((int)$steelGroup['id']) : [];

    $priceRange   = $item->getPriceRangeInCategory_CC($catId);
    $sliderMin    = (int)floor($priceRange['min']);
    // $sliderMax = (int)ceil($priceRange['max']); // dynamic max from DB — disabled, using static value below
    $sliderMax    = 2000; // static upper bound for price slider
    $sliderCurMin = $mfPriceMin !== null ? (int)$mfPriceMin : $sliderMin;
    $sliderCurMax = $mfPriceMax !== null ? (int)$mfPriceMax : $sliderMax;

    // Build active filter chip labels
    if ($isMultiFilter) {
        $brandMap = array_column($panelBrands, 'name', 'id');
        foreach ($mfBrands as $bid) {
            if (isset($brandMap[$bid])) {
                $activeChips[] = 'Марка: ' . $brandMap[$bid];
            }
        }
        $steelMap  = array_column($panelSteels, 'name', 'id');
        $steelType = $steelGroup ? $steelGroup['name'] : 'Steel';
        foreach ($mfSteels as $sid) {
            if (isset($steelMap[$sid])) {
                $activeChips[] = $steelType . ': ' . $steelMap[$sid];
            }
        }
        if ($mfPriceMin !== null || $mfPriceMax !== null) {
            $lo = $mfPriceMin !== null ? '€' . (int)$mfPriceMin : '?';
            $hi = $mfPriceMax !== null ? '€' . (int)$mfPriceMax : '?';
            $activeChips[] = 'Цена: ' . $lo . ' — ' . $hi;
        }
    }
}

// ── Page title and breadcrumb label ──────────────────────────────────────
$filterLabel = '';
if ($filterContext === null) {
    $pageTitle       = htmlspecialchars($catName, ENT_QUOTES, 'UTF-8');
    $breadcrumbExtra = '';
} elseif ($filterContext['mode'] === 'brand') {
    $filterLabel     = htmlspecialchars($filterContext['brand']['name'], ENT_QUOTES, 'UTF-8');
    $pageTitle       = htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') . ' — ' . $filterLabel;
    $breadcrumbExtra = 'Марка / ' . $filterLabel;
} else {
    $filterLabel     = htmlspecialchars($filterContext['value']['name'], ENT_QUOTES, 'UTF-8');
    $groupLabel      = htmlspecialchars($filterContext['group']['name'], ENT_QUOTES, 'UTF-8');
    $pageTitle       = htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') . ' — ' . $filterLabel;
    $breadcrumbExtra = $groupLabel . ' / ' . $filterLabel;
}

// ── Pagination base URL ────────────────────────────────────────────────────
// $baseUrl always reflects the current URL filter (if any) so form action and
// "Remove Filters" links preserve the filterContext URL when navigating with GET params.
if ($filterContext === null) {
    $baseUrl = '/' . $catSlug . '/';
} else {
    $baseUrl = '/' . $catSlug . '/' . rawurlencode($filterContext['seg2']) . '/' . rawurlencode($filterContext['seg3']) . '/';
}

// Query string for multi-filter pagination links
$filterQueryString = '';
if ($isMultiFilter) {
    $qp = [];
    foreach ($mfBrands as $id) {
        $qp[] = 'brands%5B%5D=' . (int)$id;
    }
    foreach ($mfSteels as $id) {
        $qp[] = 'steels%5B%5D=' . (int)$id;
    }
    if ($mfPriceMin !== null) {
        $qp[] = 'price_min=' . (int)$mfPriceMin;
    }
    if ($mfPriceMax !== null) {
        $qp[] = 'price_max=' . (int)$mfPriceMax;
    }
    $filterQueryString = implode('&', $qp);
}

// Closure: build a pagination href for page $p, preserving active filters
$pgHref = static function (int $p) use ($baseUrl, $isMultiFilter, $filterQueryString): string {
    if ($isMultiFilter) {
        $qs = $filterQueryString . ($p > 1 ? '&page=' . $p : '');
        return $baseUrl . '?' . ltrim($qs, '&');
    }
    return $baseUrl . ($p > 1 ? '?page=' . $p : '');
};

// ── OG meta ───────────────────────────────────────────────────────────────
$og_title       = $pageTitle . ' — StayAliveShop';
$og_type        = 'website';
$og_url         = 'https://' . $_SERVER['HTTP_HOST'] . $baseUrl;
$og_img         = 'https://stayaliveshop.eu/img/logo.png';
$og_description = 'Browse our ' . $pageTitle . ' collection at StayAliveShop — knives, axes, survival gear and more.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">
    <div class="container-xl item-main">

        <!-- Breadcrumb -->
        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <?php if ($filterContext !== null): ?>
                    <li class="breadcrumb-item">
                        <a href="/<?= $catSlug ?>"><?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?></a>
                    </li>
                    <li class="breadcrumb-item active" aria-current="page"><?= $filterLabel ?></li>
                <?php else: ?>
                    <li class="breadcrumb-item active" aria-current="page">
                        <?= htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') ?>
                    </li>
                <?php endif; ?>
            </ol>
        </nav>

        <h1><?= $pageTitle ?></h1>

        <!-- Product count + filter toggle button -->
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

            <?php if ($showFilterPanel): ?>
                <button type="button"
                        id="filterToggleBtn"
                        class="btn btn-sm btn-outline-secondary filter-toggle-btn"
                        data-bs-toggle="collapse"
                        data-bs-target="#filterPanel"
                        aria-expanded="<?= $isMultiFilter ? 'true' : 'false' ?>"
                        aria-controls="filterPanel">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                         fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M6 10.5a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5zm-2-3a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7a.5.5 0 0 1-.5-.5zm-2-3a.5.5 0 0 1 .5-.5h11a.5.5 0 0 1 0 1h-11a.5.5 0 0 1-.5-.5z"/>
                    </svg>
                    <span id="filterToggleLabel"><?= $isMultiFilter ? 'Скрий филтрите' : 'Покажи филтрите' ?></span>
                    <?php if ($isMultiFilter && !empty($activeChips)): ?>
                        <span class="badge bg-warning text-dark ms-1"><?= count($activeChips) ?></span>
                    <?php endif; ?>
                </button>
            <?php endif; ?>
        </div>

        <?php if ($showFilterPanel): ?>

            <!-- Active filter chips + Remove button (outside collapse, always visible when filters active) -->
            <?php if ($isMultiFilter && !empty($activeChips)): ?>
                <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                    <div class="active-filter-chips mb-0">
                        <?php foreach ($activeChips as $chip): ?>
                            <span class="active-filter-chip">
                                <?= htmlspecialchars($chip, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                    <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>"
                       class="btn btn-sm btn-outline-danger ms-1">
                        &times; Премахни филтрите
                    </a>
                </div>
            <?php endif; ?>

            <!-- Collapsible filter panel -->
            <div id="filterPanel"
                 class="filter-panel collapse<?= $isMultiFilter ? ' show' : '' ?>">
                <form method="get" action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Three columns: Brand | Blade Steel | Price -->
                    <div class="filter-cols-area">
                        <div class="row g-0">

                            <!-- Column 1: Brand -->
                            <div class="col-12 col-md-4 filter-col-brand">
                                <div class="filter-col-title">Марка</div>
                                <?php foreach ($panelBrands as $br): ?>
                                    <label class="filter-check-label">
                                        <input type="checkbox"
                                               name="brands[]"
                                               value="<?= (int)$br['id'] ?>"
                                               <?= in_array((int)$br['id'], $mfBrands, true) ? 'checked' : '' ?>>
                                        <?= htmlspecialchars($br['name'], ENT_QUOTES, 'UTF-8') ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <!-- Column 2: Blade Steel -->
                            <div class="col-12 col-md-4 filter-col-steel">
                                <div class="filter-col-title">
                                    <?= $steelGroup
                                        ? htmlspecialchars($steelGroup['name'], ENT_QUOTES, 'UTF-8')
                                        : 'Стомана на острието' ?>
                                </div>
                                <?php if (!empty($panelSteels)): ?>
                                    <?php foreach ($panelSteels as $st): ?>
                                        <label class="filter-check-label">
                                            <input type="checkbox"
                                                   name="steels[]"
                                                   value="<?= (int)$st['id'] ?>"
                                                   <?= in_array((int)$st['id'], $mfSteels, true) ? 'checked' : '' ?>>
                                            <?= htmlspecialchars($st['name'], ENT_QUOTES, 'UTF-8') ?>
                                        </label>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted fs-xs mb-0">Няма налични стоманени филтри.</p>
                                <?php endif; ?>
                            </div>

                            <!-- Column 3: Price dual-range slider -->
                            <div class="col-12 col-md-4 filter-col-price">
                                <div class="filter-col-title">Цена</div>
                                <div class="price-range-display">
                                    €&thinsp;<span id="priceMinDisplay"><?= $sliderCurMin ?></span>
                                    &nbsp;—&nbsp;
                                    €&thinsp;<span id="priceMaxDisplay"><?= $sliderCurMax ?></span>
                                </div>
                                <div class="dual-range-container">
                                    <div class="dual-range-track">
                                        <div class="dual-range-fill" id="rangeFill"></div>
                                    </div>
                                    <input type="range"
                                           class="dual-range-input"
                                           id="priceMinRange"
                                           name="price_min"
                                           min="<?= $sliderMin ?>"
                                           max="<?= $sliderMax ?>"
                                           value="<?= $sliderCurMin ?>"
                                           step="1">
                                    <input type="range"
                                           class="dual-range-input"
                                           id="priceMaxRange"
                                           name="price_max"
                                           min="<?= $sliderMin ?>"
                                           max="<?= $sliderMax ?>"
                                           value="<?= $sliderCurMax ?>"
                                           step="1">
                                </div>
                            </div>

                        </div><!-- /.row -->
                    </div><!-- /.filter-cols-area -->

                    <!-- Action buttons -->
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-warning btn-sm">Приложи филтрите</button>
                        <a href="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-secondary btn-sm">Премахни филтрите</a>
                    </div>

                </form>
            </div><!-- /#filterPanel -->

        <?php endif; // showFilterPanel ?>

        <?php if (empty($items)): ?>
            <p class="mt-4">Няма намерени продукти.</p>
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
                                        <?php if ($ci['ready'] > 0): ?>
                                            <div class="text-success mb-1">В наличност</div>
                                        <?php else: ?>
                                            <div class="text-danger mb-1">Не е налично</div>
                                        <?php endif; ?>
                                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">
                                            € <?= $ciPrice ?>
                                        </div>
                                    </div>
                                    <div>
                                        <?php if ($ci['ready'] > 0): ?>
                                            <button class="btn btn-warning rounded-pill text-nowrap item-button"
                                                    title="Добави в количката">
                                                Добави в количката
                                            </button>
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
                <nav aria-label="Category pagination" class="mt-5">
                    <ul class="pagination justify-content-center flex-wrap">

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $page > 1 ? htmlspecialchars($pgHref($page - 1), ENT_QUOTES) : '#' ?>"
                               aria-label="Previous">&laquo; Предишна</a>
                        </li>

                        <?php if ($rangeStart > 1): ?>
                            <li class="page-item">
                                <a class="page-link"
                                   href="<?= htmlspecialchars($pgHref(1), ENT_QUOTES) ?>">1</a>
                            </li>
                            <?php if ($rangeStart > 2): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($p = $rangeStart; $p <= $rangeEnd; $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="<?= htmlspecialchars($pgHref($p), ENT_QUOTES) ?>">
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($rangeEnd < $totalPages): ?>
                            <?php if ($rangeEnd < $totalPages - 1): ?>
                                <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>
                            <li class="page-item">
                                <a class="page-link"
                                   href="<?= htmlspecialchars($pgHref($totalPages), ENT_QUOTES) ?>">
                                    <?= $totalPages ?>
                                </a>
                            </li>
                        <?php endif; ?>

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $page < $totalPages ? htmlspecialchars($pgHref($page + 1), ENT_QUOTES) : '#' ?>"
                               aria-label="Next">Следваща &raquo;</a>
                        </li>

                    </ul>
                </nav>
            <?php endif; ?>

        <?php endif; ?>

        <?php include(__DIR__ . '/incl-warning.php'); ?>

    </div>
</main>

<?php
$include_footer_js = <<<'JS'
<script>
// ── Filter toggle label (Bootstrap collapse events) ───────────────────────
(function () {
    var panel = document.getElementById('filterPanel');
    var label = document.getElementById('filterToggleLabel');
    if (!panel || !label) return;
    panel.addEventListener('show.bs.collapse', function () {
        label.textContent = 'Скрий филтрите';
    });
    panel.addEventListener('hide.bs.collapse', function () {
        label.textContent = 'Покажи филтрите';
    });
})();

// ── Dual range price slider ───────────────────────────────────────────────
(function () {
    var minInput   = document.getElementById('priceMinRange');
    var maxInput   = document.getElementById('priceMaxRange');
    var minDisplay = document.getElementById('priceMinDisplay');
    var maxDisplay = document.getElementById('priceMaxDisplay');
    var fill       = document.getElementById('rangeFill');
    if (!minInput || !maxInput || !fill) return;

    function update() {
        var lo    = parseInt(minInput.min,   10);
        var hi    = parseInt(minInput.max,   10);
        var cur   = parseInt(minInput.value, 10);
        var top   = parseInt(maxInput.value, 10);
        var range = hi - lo;
        if (range <= 0) return;
        fill.style.left  = ((cur - lo) / range * 100) + '%';
        fill.style.width = ((top - cur) / range * 100) + '%';
        if (minDisplay) minDisplay.textContent = cur;
        if (maxDisplay) maxDisplay.textContent = top;
    }

    minInput.addEventListener('input', function () {
        if (parseInt(minInput.value, 10) >= parseInt(maxInput.value, 10)) {
            minInput.value = parseInt(maxInput.value, 10) - 1;
        }
        update();
    });

    maxInput.addEventListener('input', function () {
        if (parseInt(maxInput.value, 10) <= parseInt(minInput.value, 10)) {
            maxInput.value = parseInt(minInput.value, 10) + 1;
        }
        update();
    });

    update(); // initialise fill on page load
})();
</script>
JS;

require_once __DIR__ . '/footer.php';
