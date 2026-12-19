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
    $mfBrands   = array_values(array_filter(array_map('intval', (array)($_GET['brands']  ?? [])), fn($v) => $v > 0));
    $mfSteels   = array_values(array_filter(array_map('intval', (array)($_GET['steels']  ?? [])), fn($v) => $v > 0));
    $mfOrigins  = array_values(array_filter(array_map('intval', (array)($_GET['origins'] ?? [])), fn($v) => $v > 0));
    $mfPriceMin  = (isset($_GET['price_min'])   && $_GET['price_min']   !== '') ? (float)$_GET['price_min']   : null;
    $mfPriceMax  = (isset($_GET['price_max'])   && $_GET['price_max']   !== '') ? (float)$_GET['price_max']   : null;
    $mfBladeMin  = (isset($_GET['blade_min'])   && $_GET['blade_min']   !== '') ? (float)$_GET['blade_min']   : null;
    $mfBladeMax  = (isset($_GET['blade_max'])   && $_GET['blade_max']   !== '') ? (float)$_GET['blade_max']   : null;
    $mfOverallMin= (isset($_GET['overall_min']) && $_GET['overall_min'] !== '') ? (float)$_GET['overall_min'] : null;
    $mfOverallMax= (isset($_GET['overall_max']) && $_GET['overall_max'] !== '') ? (float)$_GET['overall_max'] : null;
    $mfWeightMin = (isset($_GET['weight_min'])  && $_GET['weight_min']  !== '') ? (float)$_GET['weight_min']  : null;
    $mfWeightMax = (isset($_GET['weight_max'])  && $_GET['weight_max']  !== '') ? (float)$_GET['weight_max']  : null;
    $isMultiFilter = !empty($mfBrands) || !empty($mfSteels) || !empty($mfOrigins)
        || $mfPriceMin !== null || $mfPriceMax !== null
        || $mfBladeMin !== null || $mfBladeMax !== null
        || $mfOverallMin !== null || $mfOverallMax !== null
        || $mfWeightMin !== null || $mfWeightMax !== null;
} else {
    $mfOrigins   = [];
    $mfBladeMin  = $mfBladeMax = $mfOverallMin = $mfOverallMax = $mfWeightMin = $mfWeightMax = null;
}

// ── Fetch items and count based on active filter ──────────────────────────
if ($isMultiFilter) {
    $totalItems = $item->countItemsByMultiFilter_CC(
        $catId, $mfBrands, $mfSteels, $mfPriceMin, $mfPriceMax,
        $mfOrigins, $mfBladeMin, $mfBladeMax, $mfOverallMin, $mfOverallMax, $mfWeightMin, $mfWeightMax,
        $filterContext
    );
    $items = $item->getItemsByMultiFilter_CC(
        $catId, $mfBrands, $mfSteels, $mfPriceMin, $mfPriceMax,
        ITEMS_PER_PAGE, $offset,
        $mfOrigins, $mfBladeMin, $mfBladeMax, $mfOverallMin, $mfOverallMax, $mfWeightMin, $mfWeightMax,
        $filterContext
    );

} elseif ($filterContext === null) {
    $totalItems = $item->countItemsByCategoryId_CC($catId);
    $items      = $item->getItemsByCategoryId_CC($catId, ITEMS_PER_PAGE, $offset);

} elseif ($filterContext['mode'] === 'filter') {
    $totalItems = $item->countItemsByFilterValue_CC($catId, (int)$filterContext['value']['id']);
    $items      = $item->getItemsByFilterValue_CC($catId, (int)$filterContext['value']['id'], ITEMS_PER_PAGE, $offset);

} elseif ($filterContext['mode'] === 'group') {
    $totalItems = $item->countItemsByFilterGroup_CC($catId, (int)$filterContext['group']['id']);
    $items      = $item->getItemsByFilterGroup_CC($catId, (int)$filterContext['group']['id'], ITEMS_PER_PAGE, $offset);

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
// Items without variants get a working "Add to basket"; the others open their page.
$simpleVariants = $item->getSimpleVariantIds_CC(array_column($items, 'id'));

// ── Filter panel data (knives only) ──────────────────────────────────────
$panelBrands   = [];
$panelSteels   = [];
$panelOrigins  = [];
$steelGroup    = null;
$sliderMin     = 0;
$sliderMax     = 2000;
$sliderCurMin  = 0;
$sliderCurMax  = 2000;
$specRanges    = ['blade_min' => 0, 'blade_max' => 999, 'overall_min' => 0, 'overall_max' => 999, 'weight_min' => 0, 'weight_max' => 9999];
$activeChips   = [];

if ($showFilterPanel) {
    $panelBrands  = $item->getKnifeMenuBrands_CC();
    $steelGroup   = $item->getFilterGroupByCode_CC($catId, 'blade_steel');
    $panelSteels  = $steelGroup ? $item->getFilterValuesByGroupId_CC((int)$steelGroup['id']) : [];
    $panelOrigins = $item->getOriginFilterValuesInCategory_CC($catId);
    $specRanges   = $item->getKnifeSpecRangesInCategory_CC($catId);

    $priceRange   = $item->getPriceRangeInCategory_CC($catId);
    $sliderMin    = (int)floor($priceRange['min']);
    $sliderMax    = 2000;
    $sliderCurMin = $mfPriceMin !== null ? (int)$mfPriceMin : $sliderMin;
    $sliderCurMax = $mfPriceMax !== null ? (int)$mfPriceMax : $sliderMax;

    // Null out spec range params that equal the absolute min/max (slider not moved)
    if ($mfBladeMin  !== null && $mfBladeMin  <= (float)$specRanges['blade_min'])   $mfBladeMin  = null;
    if ($mfBladeMax  !== null && $mfBladeMax  >= (float)$specRanges['blade_max'])   $mfBladeMax  = null;
    if ($mfOverallMin!== null && $mfOverallMin<= (float)$specRanges['overall_min']) $mfOverallMin= null;
    if ($mfOverallMax!== null && $mfOverallMax>= (float)$specRanges['overall_max']) $mfOverallMax= null;
    if ($mfWeightMin !== null && $mfWeightMin <= (float)$specRanges['weight_min'])  $mfWeightMin = null;
    if ($mfWeightMax !== null && $mfWeightMax >= (float)$specRanges['weight_max'])  $mfWeightMax = null;

    // Build active filter chip labels
    if ($isMultiFilter) {
        $brandMap = array_column($panelBrands, 'name', 'id');
        foreach ($mfBrands as $bid) {
            if (isset($brandMap[$bid])) $activeChips[] = 'Марка: ' . $brandMap[$bid];
        }
        $steelMap  = array_column($panelSteels, 'name', 'id');
        $steelType = $steelGroup ? $steelGroup['name'] : 'Стомана';
        foreach ($mfSteels as $sid) {
            if (isset($steelMap[$sid])) $activeChips[] = $steelType . ': ' . $steelMap[$sid];
        }
        $originMap = array_column($panelOrigins, 'name', 'id');
        foreach ($mfOrigins as $oid) {
            if (isset($originMap[$oid])) $activeChips[] = 'Произход: ' . $originMap[$oid];
        }
        if ($mfPriceMin !== null || $mfPriceMax !== null) {
            $lo = $mfPriceMin !== null ? '€' . (int)$mfPriceMin : '?';
            $hi = $mfPriceMax !== null ? '€' . (int)$mfPriceMax : '?';
            $activeChips[] = 'Цена: ' . $lo . ' — ' . $hi;
        }
        if ($mfBladeMin !== null || $mfBladeMax !== null) {
            $lo = $mfBladeMin !== null ? (int)$mfBladeMin . ' мм' : '?';
            $hi = $mfBladeMax !== null ? (int)$mfBladeMax . ' мм' : '?';
            $activeChips[] = 'Острие: ' . $lo . ' — ' . $hi;
        }
        if ($mfOverallMin !== null || $mfOverallMax !== null) {
            $lo = $mfOverallMin !== null ? (int)$mfOverallMin . ' мм' : '?';
            $hi = $mfOverallMax !== null ? (int)$mfOverallMax . ' мм' : '?';
            $activeChips[] = 'Обща дължина: ' . $lo . ' — ' . $hi;
        }
        if ($mfWeightMin !== null || $mfWeightMax !== null) {
            $lo = $mfWeightMin !== null ? (int)$mfWeightMin . ' г' : '?';
            $hi = $mfWeightMax !== null ? (int)$mfWeightMax . ' г' : '?';
            $activeChips[] = 'Тегло: ' . $lo . ' — ' . $hi;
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
} elseif ($filterContext['mode'] === 'group') {
    // Group without values: the group name is the whole filter
    $filterLabel     = htmlspecialchars($filterContext['group']['name'], ENT_QUOTES, 'UTF-8');
    $pageTitle       = htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') . ' — ' . $filterLabel;
    $breadcrumbExtra = $filterLabel;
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
    $baseUrl = '/' . $catSlug . '/' . rawurlencode($filterContext['seg2']) . '/'
        . ($filterContext['seg3'] !== '' ? rawurlencode($filterContext['seg3']) . '/' : '');
}

// Query string for multi-filter pagination links
$filterQueryString = '';
if ($isMultiFilter) {
    $qp = [];
    foreach ($mfBrands   as $id) { $qp[] = 'brands%5B%5D='  . (int)$id; }
    foreach ($mfSteels   as $id) { $qp[] = 'steels%5B%5D='  . (int)$id; }
    foreach ($mfOrigins  as $id) { $qp[] = 'origins%5B%5D=' . (int)$id; }
    if ($mfPriceMin  !== null) { $qp[] = 'price_min='   . (int)$mfPriceMin;  }
    if ($mfPriceMax  !== null) { $qp[] = 'price_max='   . (int)$mfPriceMax;  }
    if ($mfBladeMin  !== null) { $qp[] = 'blade_min='   . (int)$mfBladeMin;  }
    if ($mfBladeMax  !== null) { $qp[] = 'blade_max='   . (int)$mfBladeMax;  }
    if ($mfOverallMin!== null) { $qp[] = 'overall_min=' . (int)$mfOverallMin; }
    if ($mfOverallMax!== null) { $qp[] = 'overall_max=' . (int)$mfOverallMax; }
    if ($mfWeightMin !== null) { $qp[] = 'weight_min='  . (int)$mfWeightMin;  }
    if ($mfWeightMax !== null) { $qp[] = 'weight_max='  . (int)$mfWeightMax;  }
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
$og_img         = OG_IMAGE;
$og_description = $pageTitle . ' в StayAliveShop — ножове, брадви, оборудване за оцеляване и още.';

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
                        aria-expanded="true"
                        aria-controls="filterPanel">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13"
                         fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                        <path d="M6 10.5a.5.5 0 0 1 .5-.5h3a.5.5 0 0 1 0 1h-3a.5.5 0 0 1-.5-.5zm-2-3a.5.5 0 0 1 .5-.5h7a.5.5 0 0 1 0 1h-7a.5.5 0 0 1-.5-.5zm-2-3a.5.5 0 0 1 .5-.5h11a.5.5 0 0 1 0 1h-11a.5.5 0 0 1-.5-.5z"/>
                    </svg>
                    <span id="filterToggleLabel">Скрий филтрите</span>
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

            <!-- Collapsible filter panel — open by default -->
            <div id="filterPanel" class="filter-panel collapse show">
                <form method="get" id="filterForm" action="<?= htmlspecialchars($baseUrl, ENT_QUOTES, 'UTF-8') ?>">

                    <!-- Row 1: Checkboxes — Brand | Blade Steel | Country of Origin -->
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
                                    <?= $steelGroup ? htmlspecialchars($steelGroup['name'], ENT_QUOTES, 'UTF-8') : 'Стомана на острието' ?>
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
                                    <p class="text-muted fs-xs mb-0">Няма налични филтри за стомана.</p>
                                <?php endif; ?>
                            </div>

                            <!-- Column 3: Country of Origin -->
                            <div class="col-12 col-md-4 filter-col-origin">
                                <div class="filter-col-title">Държава на произход</div>
                                <?php if (!empty($panelOrigins)): ?>
                                    <?php foreach ($panelOrigins as $or): ?>
                                        <label class="filter-check-label">
                                            <input type="checkbox"
                                                   name="origins[]"
                                                   value="<?= (int)$or['id'] ?>"
                                                   <?= in_array((int)$or['id'], $mfOrigins, true) ? 'checked' : '' ?>>
                                            <?= htmlspecialchars($or['name'], ENT_QUOTES, 'UTF-8') ?>
                                        </label>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p class="text-muted fs-xs mb-0">Няма данни за произход.</p>
                                <?php endif; ?>
                            </div>

                        </div>
                    </div><!-- /.filter-cols-area -->

                    <!-- Row 2: Sliders — Price | Blade Length | Overall Length | Weight -->
                    <div class="row g-3 px-2 pt-3 pb-1">

                        <!-- Price -->
                        <div class="col-12 col-sm-6 col-xl-3">
                            <div class="filter-col-title">Цена</div>
                            <div class="price-range-display">
                                €&thinsp;<span id="priceMinDisplay"><?= $sliderCurMin ?></span>
                                &nbsp;—&nbsp;
                                €&thinsp;<span id="priceMaxDisplay"><?= $sliderCurMax ?></span>
                            </div>
                            <div class="dual-range-container">
                                <div class="dual-range-track"><div class="dual-range-fill" id="rangeFill"></div></div>
                                <input type="range" class="dual-range-input" id="priceMinRange" name="price_min"
                                       min="<?= $sliderMin ?>" max="<?= $sliderMax ?>" value="<?= $sliderCurMin ?>" step="1"
                                       data-abs-min="<?= $sliderMin ?>">
                                <input type="range" class="dual-range-input" id="priceMaxRange" name="price_max"
                                       min="<?= $sliderMin ?>" max="<?= $sliderMax ?>" value="<?= $sliderCurMax ?>" step="1"
                                       data-abs-max="<?= $sliderMax ?>">
                            </div>
                        </div>

                        <!-- Blade Length -->
                        <?php
                        $bladeAbsMin  = (int)floor($specRanges['blade_min']);
                        $bladeAbsMax  = (int)ceil($specRanges['blade_max']);
                        $bladeCurMin  = $mfBladeMin  !== null ? (int)$mfBladeMin  : $bladeAbsMin;
                        $bladeCurMax  = $mfBladeMax  !== null ? (int)$mfBladeMax  : $bladeAbsMax;
                        ?>
                        <div class="col-12 col-sm-6 col-xl-3">
                            <div class="filter-col-title">Дължина на острието</div>
                            <div class="price-range-display">
                                <span id="bladeMinDisplay"><?= $bladeCurMin ?></span>&thinsp;мм
                                &nbsp;—&nbsp;
                                <span id="bladeMaxDisplay"><?= $bladeCurMax ?></span>&thinsp;мм
                            </div>
                            <div class="dual-range-container">
                                <div class="dual-range-track"><div class="dual-range-fill" id="bladeFill"></div></div>
                                <input type="range" class="dual-range-input" id="bladeMinRange" name="blade_min"
                                       min="<?= $bladeAbsMin ?>" max="<?= $bladeAbsMax ?>" value="<?= $bladeCurMin ?>" step="1"
                                       data-abs-min="<?= $bladeAbsMin ?>">
                                <input type="range" class="dual-range-input" id="bladeMaxRange" name="blade_max"
                                       min="<?= $bladeAbsMin ?>" max="<?= $bladeAbsMax ?>" value="<?= $bladeCurMax ?>" step="1"
                                       data-abs-max="<?= $bladeAbsMax ?>">
                            </div>
                        </div>

                        <!-- Overall Length -->
                        <?php
                        $overallAbsMin = (int)floor($specRanges['overall_min']);
                        $overallAbsMax = (int)ceil($specRanges['overall_max']);
                        $overallCurMin = $mfOverallMin !== null ? (int)$mfOverallMin : $overallAbsMin;
                        $overallCurMax = $mfOverallMax !== null ? (int)$mfOverallMax : $overallAbsMax;
                        ?>
                        <div class="col-12 col-sm-6 col-xl-3">
                            <div class="filter-col-title">Обща дължина</div>
                            <div class="price-range-display">
                                <span id="overallMinDisplay"><?= $overallCurMin ?></span>&thinsp;мм
                                &nbsp;—&nbsp;
                                <span id="overallMaxDisplay"><?= $overallCurMax ?></span>&thinsp;мм
                            </div>
                            <div class="dual-range-container">
                                <div class="dual-range-track"><div class="dual-range-fill" id="overallFill"></div></div>
                                <input type="range" class="dual-range-input" id="overallMinRange" name="overall_min"
                                       min="<?= $overallAbsMin ?>" max="<?= $overallAbsMax ?>" value="<?= $overallCurMin ?>" step="1"
                                       data-abs-min="<?= $overallAbsMin ?>">
                                <input type="range" class="dual-range-input" id="overallMaxRange" name="overall_max"
                                       min="<?= $overallAbsMin ?>" max="<?= $overallAbsMax ?>" value="<?= $overallCurMax ?>" step="1"
                                       data-abs-max="<?= $overallAbsMax ?>">
                            </div>
                        </div>

                        <!-- Weight -->
                        <?php
                        $weightAbsMin  = (int)floor($specRanges['weight_min']);
                        $weightAbsMax  = (int)ceil($specRanges['weight_max']);
                        $weightCurMin  = $mfWeightMin !== null ? (int)$mfWeightMin  : $weightAbsMin;
                        $weightCurMax  = $mfWeightMax !== null ? (int)$mfWeightMax  : $weightAbsMax;
                        ?>
                        <div class="col-12 col-sm-6 col-xl-3">
                            <div class="filter-col-title">Тегло</div>
                            <div class="price-range-display">
                                <span id="weightMinDisplay"><?= $weightCurMin ?></span>&thinsp;г
                                &nbsp;—&nbsp;
                                <span id="weightMaxDisplay"><?= $weightCurMax ?></span>&thinsp;г
                            </div>
                            <div class="dual-range-container">
                                <div class="dual-range-track"><div class="dual-range-fill" id="weightFill"></div></div>
                                <input type="range" class="dual-range-input" id="weightMinRange" name="weight_min"
                                       min="<?= $weightAbsMin ?>" max="<?= $weightAbsMax ?>" value="<?= $weightCurMin ?>" step="1"
                                       data-abs-min="<?= $weightAbsMin ?>">
                                <input type="range" class="dual-range-input" id="weightMaxRange" name="weight_max"
                                       min="<?= $weightAbsMin ?>" max="<?= $weightAbsMax ?>" value="<?= $weightCurMax ?>" step="1"
                                       data-abs-max="<?= $weightAbsMax ?>">
                            </div>
                        </div>

                    </div><!-- /.row sliders -->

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
$include_footer_js = <<<'JS'
<script>
// ── Filter toggle label ───────────────────────────────────────────────────
(function () {
    var panel = document.getElementById('filterPanel');
    var label = document.getElementById('filterToggleLabel');
    if (!panel || !label) return;
    panel.addEventListener('show.bs.collapse', function () { label.textContent = 'Скрий филтрите'; });
    panel.addEventListener('hide.bs.collapse', function () { label.textContent = 'Покажи филтрите'; });
})();

// ── Generic dual-range slider factory ────────────────────────────────────
function makeDualSlider(minId, maxId, minDispId, maxDispId, fillId) {
    var minInput   = document.getElementById(minId);
    var maxInput   = document.getElementById(maxId);
    var minDisplay = document.getElementById(minDispId);
    var maxDisplay = document.getElementById(maxDispId);
    var fill       = document.getElementById(fillId);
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
        if (parseInt(minInput.value, 10) >= parseInt(maxInput.value, 10))
            minInput.value = parseInt(maxInput.value, 10) - 1;
        update();
    });
    maxInput.addEventListener('input', function () {
        if (parseInt(maxInput.value, 10) <= parseInt(minInput.value, 10))
            maxInput.value = parseInt(minInput.value, 10) + 1;
        update();
    });
    update();
}

makeDualSlider('priceMinRange',   'priceMaxRange',   'priceMinDisplay',   'priceMaxDisplay',   'rangeFill');
makeDualSlider('bladeMinRange',   'bladeMaxRange',   'bladeMinDisplay',   'bladeMaxDisplay',   'bladeFill');
makeDualSlider('overallMinRange', 'overallMaxRange', 'overallMinDisplay', 'overallMaxDisplay', 'overallFill');
makeDualSlider('weightMinRange',  'weightMaxRange',  'weightMinDisplay',  'weightMaxDisplay',  'weightFill');

// ── Disable unchanged spec sliders before form submit ─────────────────────
// Prevents submitting full-range values that would exclude items without specs.
(function () {
    var form = document.getElementById('filterForm');
    if (!form) return;
    var specSliders = [
        { minId: 'priceMinRange',   maxId: 'priceMaxRange'   },
        { minId: 'bladeMinRange',   maxId: 'bladeMaxRange'   },
        { minId: 'overallMinRange', maxId: 'overallMaxRange' },
        { minId: 'weightMinRange',  maxId: 'weightMaxRange'  }
    ];
    form.addEventListener('submit', function () {
        specSliders.forEach(function (s) {
            var minEl = document.getElementById(s.minId);
            var maxEl = document.getElementById(s.maxId);
            if (!minEl || !maxEl) return;
            var absMin = parseInt(minEl.dataset.absMin, 10);
            var absMax = parseInt(maxEl.dataset.absMax, 10);
            if (parseInt(minEl.value, 10) <= absMin)  minEl.disabled = true;
            if (parseInt(maxEl.value, 10) >= absMax)  maxEl.disabled = true;
        });
    });
})();
</script>
JS;

require_once __DIR__ . '/footer.php';
