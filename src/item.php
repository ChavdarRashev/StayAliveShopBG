<?php
// Minimal bootstrap: try to use $DBconnector (from settings/incl.php) if available.
require_once __DIR__ . '/settings17/incl.php'; // sets $DBconnector

require_once __DIR__ . '/class/item.php';


// Get item URL slug:
// - $itemUrlSlug is set by the index.php router (two-segment URL /category/item-slug)
// - $infoItemData may already be fetched by the router — reuse it to avoid a second query
$title = $itemUrlSlug ?? null;
if ($title === null) {
    header('Location: /');
    exit();
}

// Create Item instance with available DB connector
$item = new Item($DBconnector);

// Reuse pre-fetched item data from router if available, otherwise fetch now
$info_item = $infoItemData ?? $item->getItemByURL($title);
if (empty($info_item) || empty($info_item['id'])) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit();
}

//var_dump($info_item);
//exit();




$itemId = (int)($info_item['id'] ?? 0);

// ---- Customer reviews (shared table `reviews`, see review_save.php) ----
// Everything is wrapped: if the reviews tables are not created yet the product page still works.
$reviewStats = ['count' => 0, 'average' => 0.0, 'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]];
$reviewTexts = [];
$reviewCustomer = null;
$myReview = null;
$reviewBuyersOnly = true;
$canReview = false;
$reviewsReady = false;
// The models below switch the shared PDO to FETCH_ASSOC; the old item code reads rows by number,
// so the original modes are restored in "finally".
$reviewPrevFetchMode = $DBconnector->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE);
$reviewPrevErrMode = $DBconnector->getAttribute(PDO::ATTR_ERRMODE);
try {
    \Rashev\CommercePHP\Model\Customer::setConnection($DBconnector);
    \Rashev\CommercePHP\Model\Review::setConnection($DBconnector);
    $reviewStats = \Rashev\CommercePHP\Model\Review::getStats_CC($itemId);
    $reviewTexts = \Rashev\CommercePHP\Model\Review::getPublicTexts_CC($itemId, 6);
    $reviewBuyersOnly = \Rashev\CommercePHP\Model\SystemSetting_CC::reviewsBuyersOnly_CC($DBconnector);
    $reviewCustomer = \Rashev\CommercePHP\Model\Customer::current();
    if ($reviewCustomer !== null) {
        $myReview = \Rashev\CommercePHP\Model\Review::findByCustomerProduct_CC((int) $reviewCustomer->getId(), $itemId);
        if ($myReview !== null) {
            $canReview = $myReview->isVisible();
        } else {
            $canReview = !$reviewBuyersOnly
                || \Rashev\CommercePHP\Model\Review::customerHasPurchasedProduct((int) $reviewCustomer->getId(), $itemId);
        }
    }
    $reviewsReady = true;
} catch (\Throwable $reviewError) {
    error_log('item.php reviews: ' . $reviewError->getMessage());
} finally {
    $DBconnector->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, $reviewPrevFetchMode);
    $DBconnector->setAttribute(PDO::ATTR_ERRMODE, $reviewPrevErrMode);
}

// ---- "Deliver to": the default delivery address in Bulgaria of a logged-in customer ----
$deliverTo = null; // one line: street, postcode city
if ($reviewCustomer !== null) {
    $deliveryPrevFetchMode = $DBconnector->getAttribute(PDO::ATTR_DEFAULT_FETCH_MODE);
    $deliveryPrevErrMode   = $DBconnector->getAttribute(PDO::ATTR_ERRMODE);
    try {
        // The default address is the first one (CustomerAddress_CC sorts the default first)
        foreach ((new \Rashev\CommercePHP\Model\CustomerAddress_CC($DBconnector))
            ->getByCustomer_CC((int) $reviewCustomer->getId()) as $da) {
            if ($da['country_code'] === 'BG') {
                $deliverTo = implode(', ', array_filter([
                    (string) $da['address_line1'],
                    trim((string) $da['postcode'] . ' ' . (string) $da['city']),
                ], static fn (string $part): bool => $part !== ''));
                break;
            }
        }
    } catch (\Throwable $deliveryError) {
        error_log('item.php delivery: ' . $deliveryError->getMessage());
        $deliverTo = null;
    } finally {
        $DBconnector->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, $deliveryPrevFetchMode);
        $DBconnector->setAttribute(PDO::ATTR_ERRMODE, $deliveryPrevErrMode);
    }
}

$reviewFlash = $_SESSION['review_flash'] ?? null;
unset($_SESSION['review_flash']);
$rvE = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$rvStars = static function (int $n): string {
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $html .= '<span class="' . ($i <= $n ? 'text-warning' : 'text-secondary') . '">★</span>';
    }

    return $html;
};

// Review texts: this site shows the translation in its own language (text_bg); the original
// stays available under "show original". Reviews written in this language, without a translation,
// or with a translation equal to the original show the original only.
$rvSiteLang = 'bg';
$rvLangNames = array ( 'bg' => 'български', 'en' => 'английски', 'de' => 'немски', 'fr' => 'френски', 'it' => 'италиански', 'es' => 'испански', 'ro' => 'румънски', 'el' => 'гръцки', 'nl' => 'нидерландски', 'pl' => 'полски', 'ru' => 'руски', 'cs' => 'чешки', 'hu' => 'унгарски', 'sr' => 'сръбски', 'tr' => 'турски', 'pt' => 'португалски', 'uk' => 'украински', 'sv' => 'шведски', 'da' => 'датски', 'fi' => 'финландски', 'no' => 'норвежки', 'hr' => 'хърватски', 'sk' => 'словашки', 'sl' => 'словенски', );
$rvView = static function (array $rv) use ($rvSiteLang, $rvLangNames): array {
    $original = trim((string) $rv['text']);
    $lang = (string) ($rv['lang'] ?? '');
    $translated = trim((string) ($rv['text_' . $rvSiteLang] ?? ''));
    if ($lang === '' || $lang === $rvSiteLang || $translated === '' || $translated === $original) {
        return ['text' => $original, 'original' => null, 'lang' => $lang, 'from' => null];
    }

    return ['text' => $translated, 'original' => $original, 'lang' => $lang, 'from' => $rvLangNames[$lang] ?? ''];
};

// 1) Main picture (NOT present in getItemPic())
$mainPic = (string)$item->getItemMainPic($itemId);
$mainPic = trim($mainPic);
$mainPicBase = $mainPic !== '' ? basename($mainPic) : '';
// Default main image src
$main_pic_src = 'https://placehold.co/900x650?text=StayAliveShop';
if ($itemId > 0 && $mainPicBase !== '') {
    $main_pic_src = "/items_pic/{$itemId}/" . rawurlencode($mainPicBase);
}
$main_pic_src_esc = htmlspecialchars($main_pic_src, ENT_QUOTES, 'UTF-8');


$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'];
$uri  = $_SERVER['REQUEST_URI'];
$currentUrl = $scheme . '://' . $host . $uri;
$currentSiteUrl = $scheme . '://' . $host."/";

$og_title = $info_item['name'];
$og_type = "product";
$og_url = $currentUrl;
$og_img = $currentSiteUrl.$main_pic_src_esc;
$og_description = $info_item['seo'];

// Navigation (breadcrumb) — language-aware via getCategoryById_CC()
$categoryData_CC  = $item->getCategoryById_CC((int)$info_item['category']);
$last_category    = (int)$info_item['category'];
$navigation_parts = [];
$navigation_parts[] = '<a href="/">Начало</a>';

$catName = '';
$catSlug = '';
if ($categoryData_CC) {
    $catName = $categoryData_CC['name'];
    $catSlug = $categoryData_CC['slug'];
    $navigation_parts[] = '<a href="/' . htmlspecialchars($catSlug, ENT_QUOTES, 'UTF-8') . '/">'
        . htmlspecialchars($catName, ENT_QUOTES, 'UTF-8') . '</a>';
}

// Detect if user came from a filter page via HTTP Referer.
// e.g. Referer: /knives/type/folding-knives  → add filter value label to breadcrumb.
$filterCrumbLabel = null;
$filterCrumbHref  = null;
$refererRaw = $_SERVER['HTTP_REFERER'] ?? '';
if ($refererRaw !== '' && $catSlug !== '') {
    $refererPath = parse_url($refererRaw, PHP_URL_PATH) ?? '';
    $refParts    = explode('/', trim($refererPath, '/'), 3);
    // Must be 3-segment URL and first segment must match the item's category slug
    if (count($refParts) === 3 && $refParts[0] === $catSlug) {
        $refSeg2 = $refParts[1]; // filter-group slug
        $refSeg3 = $refParts[2]; // filter-value slug (or brand slug)
        if ($refSeg2 === 'brand') {
            // /category/brand/brand-slug
            $refBrand = $item->getBrandBySlug_CC($refSeg3);
            if ($refBrand !== null) {
                $filterCrumbLabel = $refBrand['name'];
                $filterCrumbHref  = '/' . htmlspecialchars($catSlug, ENT_QUOTES, 'UTF-8')
                    . '/brand/' . htmlspecialchars($refSeg3, ENT_QUOTES, 'UTF-8') . '/';
            }
        } else {
            // /category/filter-group-slug/filter-value-slug
            $refFilterGroup = $item->getFilterGroupBySlug_CC((int)$categoryData_CC['id'], $refSeg2);
            if ($refFilterGroup !== null) {
                $refFilterValue = $item->getFilterValueBySlug_CC((int)$refFilterGroup['id'], $refSeg3);
                if ($refFilterValue !== null) {
                    $filterCrumbLabel = $refFilterValue['name'];
                    $filterCrumbHref  = '/' . htmlspecialchars($catSlug, ENT_QUOTES, 'UTF-8')
                        . '/' . htmlspecialchars($refSeg2, ENT_QUOTES, 'UTF-8')
                        . '/' . htmlspecialchars($refSeg3, ENT_QUOTES, 'UTF-8') . '/';
                }
            }
        }
    }
}

// Add filter crumb when user navigated from a filter page
if ($filterCrumbLabel !== null) {
    $navigation_parts[] = '<a href="' . $filterCrumbHref . '">'
        . htmlspecialchars($filterCrumbLabel, ENT_QUOTES, 'UTF-8') . '</a>';
}

$navigation = implode(' » ', $navigation_parts) . ' » ' . htmlspecialchars($info_item['name'], ENT_QUOTES, 'UTF-8');




// Models and sizes — variants from item_variants (one row per buyable model/size combination).
// A product without models or sizes has exactly one default variant (is_default = 1).
// The first variant that is in stock is preselected; the picker UI is built by JS from $variantsJson.
$variants = $item->getItemVariants_CC($itemId);
$variantsData = [];
$selVariant = null;
foreach ($variants as $v) {
    $variantsData[] = [
        'id'      => $v['id'],
        'model'   => $v['model_id'],
        'name'    => $v['name'],
        'size'    => $v['size'],
        'code'    => $v['code'],
        'price'   => $v['price'],
        'instock' => $v['instock'],
        'pic'     => $v['pic_name'],
    ];
    if ($selVariant === null || ($selVariant['instock'] <= 0 && $v['instock'] > 0)) {
        $selVariant = $v;
    }
}

// Values shown on first render; without variants (e.g. a new item without rows) fall back to items_main data
$displayPrice = (float)($info_item['price'] ?? 0);
$displayCode  = (string)($info_item['code'] ?? '');
$availQty     = (int)($info_item['ready'] ?? 0);
if ($selVariant !== null) {
    $availQty = $selVariant['instock'];
    if ($selVariant['price'] > 0) {
        $displayPrice = $selVariant['price'];
    }
    if ($selVariant['code'] !== '') {
        $displayCode = $selVariant['code'];
    }
}
// The availability blocks below read $info_item['ready']: make it the stock of the selected variant
$info_item['ready'] = $availQty;

// Pre-order (item level): the date is the ONLY rule, stock is not looked at (see Item::activePreorderDate_CC()).
$preorderDate = $info_item['preorder_date'] ?? null;
$isPreorder   = $preorderDate !== null;
$preorderText = $isPreorder ? (new DateTimeImmutable($preorderDate))->format('d.m.Y') : '';

// The picker is shown when there is a choice, or when the only variant has a size
$hasVariantPicker = count($variants) > 1 || ($selVariant !== null && $selVariant['size'] !== null);
$variantsJson = json_encode([
    'selected'      => $selVariant['id'] ?? 0,
    'fallbackPrice' => (float)($info_item['price'] ?? 0),
    'fallbackCode'  => (string)($info_item['code'] ?? ''),
    'preorder'      => $isPreorder,
    'variants'      => $variantsData,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);

// Knife specs + origin — only fetched when category = 1 (Knives)
$knifeDetails  = $item->getKnifeDetails_CC($itemId, (int)$info_item['category']);
$knifeSpecs    = $knifeDetails['specs'];
$knifeSteel    = $knifeDetails['steel'];
$originCountry = $knifeDetails['origin'];

// Page headers and include new header.php for the new site
header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <!-- Bootstrap 5.3.3 required -->
    <div class="container-xl item-main">
        <!-- ROW 1: Breadcrumb navigation -->
        <div>
        <nav class="breadcrumb fs-md mb-4" aria-label="breadcrumb">
            <div id="navigation_first"><?= $navigation ?></div>
        </nav>
        </div>

        <!-- ROW 2: Product main info — responsive layout, block order per
             breakpoint is controlled by .item-row2 rules in main.css -->
        <div class="item-row2">
            <!-- LEFT column: gallery + specs stacked together on ≥768px.
                 On mobile the wrapper is display:contents, so gallery and specs
                 are ordered separately as flex items -->
            <div class="ir2-left">
            <!-- GALLERY: main image on top, horizontal thumbnails below -->
            <div class="ir2-gallery">
                        <?php
                        // -------------------------
                        // Items Pictures Gallery
                        // -------------------------
                        $escaped_name = htmlspecialchars((string)($info_item['name'] ?? ''), ENT_QUOTES, 'UTF-8');

                        // 2) Gallery images (thumbnails list) from getItemPic()
                        $temp_imgs = $item->getItemPic($itemId);
                        $names = $temp_imgs['name'] ?? [];
                        if (!is_array($names)) {
                            $names = [];
                        }

                        // 3) Build thumbnails array: FIRST mainPic, THEN gallery pics
                        $thumbFiles = [];

                        // put mainPic first (if exists)
                        if ($mainPicBase !== '') {
                            $thumbFiles[] = $mainPicBase;
                        }

                        // append gallery files
                        foreach ($names as $f) {
                            $f = trim((string)$f);
                            if ($f === '') continue;
                            $thumbFiles[] = basename($f);
                        }

                        // 4) Optional: remove duplicates while keeping order (recommended)
                        $seen = [];
                        $thumbFilesUnique = [];
                        foreach ($thumbFiles as $f) {
                            if (isset($seen[$f])) continue;
                            $seen[$f] = true;
                            $thumbFilesUnique[] = $f;
                        }
                        $thumbFiles = $thumbFilesUnique;
                        ?>




                    <!-- Main image (desktop/tablet — mobile swipes in the slider below) -->
                    <div id="zoomWrap" class="position-relative border rounded w-100<?= count($thumbFiles) > 0 ? ' d-none d-md-block' : '' ?>">
                        <div id="mainImageFrame" class="position-relative w-100" style="height:269px;">
                            <img
                                    id="mainProductImage"
                                    src="<?= $main_pic_src_esc ?>"
                                    class="w-100 h-100 rounded rounded"
                                    alt="<?= $escaped_name ?>"
                                    style="object-fit:contain; display:block;"
                            />
                        </div>

                        <div id="zoomLens"
                             class="position-absolute border border-2 border-dark bg-light"
                             style="display:none; opacity:0.25; cursor:crosshair;">
                        </div>
                    </div>

                    <!-- Zoom window stays OUT of layout -->
                    <div id="zoomResult"
                         class="position-fixed border rounded bg-white shadow"
                         style="
                            width:840px;
                            height:640px;
                            left:0;
                            top:0;
                            z-index:1055;
                            background-repeat:no-repeat;
                            visibility:hidden;
                            opacity:0;
                            pointer-events:none;
                            transition:opacity .08s ease;
                         ">
                    </div>
                    <?php if ($itemId > 0 && count($thumbFiles) > 0): ?>
                        <!-- Mobile slider: native scroll-snap = smooth finger swipe (under 768px) -->
                        <div id="mobileSlider" class="ir2-slider d-md-none border rounded">
                            <?php foreach ($thumbFiles as $idx => $file): ?>
                                <?php
                                $src = "/items_pic/{$itemId}/" . rawurlencode($file);
                                $srcEsc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
                                ?>
                                <div class="ir2-slide">
                                    <img src="<?= $srcEsc ?>"
                                         alt="<?= htmlspecialchars($escaped_name . ' ' . ($idx + 1), ENT_QUOTES, 'UTF-8') ?>"
                                         loading="<?= $idx === 0 ? 'eager' : 'lazy' ?>">
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <!-- Thumbnails: one horizontal row with scroll (hidden under 768px) -->
                        <div class="ir2-thumbs d-none d-md-flex flex-nowrap gap-2 mt-4">
                            <?php foreach ($thumbFiles as $idx => $file): ?>
                                <?php
                                $src = "/items_pic/{$itemId}/" . rawurlencode($file);
                                $srcEsc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
                                ?>
                                <img
                                        class="img-thumbnail product-thumb border-2 <?= $idx === 0 ? 'border ' : '' ?>"
                                        src="<?= $srcEsc ?>"
                                        data-large="<?= $srcEsc ?>"
                                        alt="<?= htmlspecialchars($escaped_name . ' ' . ($idx + 1), ENT_QUOTES, 'UTF-8') ?>"
                                >
                            <?php endforeach; ?>
                        </div>

                        <!-- Dots navigation (mobile only, under 768px) -->
                        <div class="ir2-dots d-flex d-md-none justify-content-center align-items-center gap-2 mt-3">
                            <?php foreach ($thumbFiles as $idx => $file): ?>
                                <button type="button"
                                        class="ir2-dot<?= $idx === 0 ? ' active' : '' ?>"
                                        data-index="<?= $idx ?>"
                                        aria-label="Покажи снимка <?= $idx + 1 ?>"></button>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <script>
                        // Item gallery script — thumbnails hover/click (desktop),
                        // dots + finger swipe on main image (mobile < 768px)
                        (function () {
                            const main = document.getElementById('mainProductImage');
                            if (!main) return;

                            const thumbs = Array.from(document.querySelectorAll('.ir2-thumbs [data-large]'));
                            const dots   = Array.from(document.querySelectorAll('.ir2-dots .ir2-dot'));
                            const images = thumbs.map(t => t.getAttribute('data-large'));
                            if (!images.length) return;

                            let current = 0;

                            function show(index) {
                                // wrap around on swipe past first/last image
                                if (index < 0) index = images.length - 1;
                                if (index >= images.length) index = 0;
                                current = index;
                                main.src = images[index];

                                thumbs.forEach((t, i) => {
                                    t.classList.add('border'); // normalize
                                    t.classList.toggle('border-secondary', i === index);
                                });
                                dots.forEach((d, i) => d.classList.toggle('active', i === index));

                                // Keep the active thumbnail visible inside the scroll row.
                                // Scroll only the row, horizontally: scrollIntoView() would also scroll the
                                // whole page up to the thumbnails when a model button below is clicked.
                                const active = thumbs[index];
                                const row = active ? active.parentElement : null;
                                if (row) {
                                    const a = active.getBoundingClientRect();
                                    const r = row.getBoundingClientRect();
                                    if (a.left < r.left) {
                                        row.scrollLeft -= r.left - a.left;
                                    } else if (a.right > r.right) {
                                        row.scrollLeft += a.right - r.right;
                                    }
                                }
                            }

                            thumbs.forEach((thumb, i) => {
                                thumb.addEventListener('mouseenter', () => show(i)); // hover swap
                                thumb.addEventListener('click', () => show(i));      // click swap
                            });

                            // Mobile slider: native scroll-snap does the smooth
                            // finger-follow swiping — here we only sync the dots
                            const slider = document.getElementById('mobileSlider');
                            if (slider) {
                                let scrollTimer = null;
                                slider.addEventListener('scroll', () => {
                                    clearTimeout(scrollTimer);
                                    scrollTimer = setTimeout(() => {
                                        const i = Math.round(slider.scrollLeft / slider.clientWidth);
                                        if (i >= 0 && i < images.length && i !== current) {
                                            show(i);
                                        }
                                    }, 60);
                                }, { passive: true });
                            }

                            dots.forEach(dot => {
                                dot.addEventListener('click', () => {
                                    const i = parseInt(dot.dataset.index, 10);
                                    if (slider) {
                                        slider.scrollTo({ left: i * slider.clientWidth, behavior: 'smooth' });
                                    }
                                    show(i);
                                });
                            });

                            show(0);
                        })();
                    </script>
                    <script>
                        (function () {
                            const img    = document.getElementById('mainProductImage');
                            const wrap   = document.getElementById('zoomWrap');
                            const lens   = document.getElementById('zoomLens');
                            const result = document.getElementById('zoomResult');

                            if (!img || !wrap || !lens || !result) return;

                            // Configuration
                            const zoom = 3.0;

                            // Lens size constraints (feel free to tune)
                            const MIN_LENS = 80;   // px
                            const MAX_LENS = 260;  // px

                            const offsetRight = 16;
                            const offsetDown  = 40;

                            // current lens size (will be computed dynamically)
                            let lensW = 140;
                            let lensH = 110;

                            function clamp(v, min, max) {
                                return Math.max(min, Math.min(max, v));
                            }

                            function positionResultWindow() {
                                const r = img.getBoundingClientRect();
                                let left = r.right + offsetRight;
                                let top  = r.top + offsetDown;

                                const vw = window.innerWidth;
                                const vh = window.innerHeight;

                                const w = result.offsetWidth;
                                const h = result.offsetHeight;

                                if (left + w > vw - 8) left = Math.max(8, vw - w - 8);
                                if (top  + h > vh - 8) top  = Math.max(8, vh - h - 8);

                                result.style.left = left + 'px';
                                result.style.top  = top  + 'px';
                            }

                            // Visible image rect inside the <img> box, accounting for object-fit: contain
                            function getContainRect(imgRect) {
                                const nw = img.naturalWidth;
                                const nh = img.naturalHeight;

                                if (!nw || !nh || imgRect.width < 5 || imgRect.height < 5) {
                                    return { left: 0, top: 0, width: imgRect.width, height: imgRect.height };
                                }

                                const imgAR = nw / nh;
                                const boxAR = imgRect.width / imgRect.height;

                                let drawW, drawH, drawLeft, drawTop;

                                if (imgAR > boxAR) {
                                    drawW = imgRect.width;
                                    drawH = imgRect.width / imgAR;
                                    drawLeft = 0;
                                    drawTop  = (imgRect.height - drawH) / 2;
                                } else {
                                    drawH = imgRect.height;
                                    drawW = imgRect.height * imgAR;
                                    drawTop  = 0;
                                    drawLeft = (imgRect.width - drawW) / 2;
                                }

                                return { left: drawLeft, top: drawTop, width: drawW, height: drawH };
                            }

                            // Key fix: compute lens size from zoom window size + zoom factor
                            // so that the zoom window can reach ALL edges of the image.
                            function updateLensSize(vis) {
                                const nw = img.naturalWidth;
                                const nh = img.naturalHeight;
                                if (!nw || !nh) return;

                                const winW = result.clientWidth;
                                const winH = result.clientHeight;

                                // How many natural pixels are visible in the zoom window:
                                // visibleNaturalW = winW / zoom
                                // visibleNaturalH = winH / zoom
                                const visibleNatW = winW / zoom;
                                const visibleNatH = winH / zoom;

                                // Convert that natural-pixel window into displayed pixels inside the visible rect
                                // scaleX = nw / vis.width  => 1 displayed px corresponds to scaleX natural px
                                const scaleX = nw / vis.width;
                                const scaleY = nh / vis.height;

                                const desiredLensW = visibleNatW / scaleX; // = (winW/zoom) * (vis.width/nw)
                                const desiredLensH = visibleNatH / scaleY;

                                // Clamp lens size to sane bounds and also not bigger than visible rect
                                lensW = clamp(desiredLensW, MIN_LENS, Math.min(MAX_LENS, vis.width));
                                lensH = clamp(desiredLensH, MIN_LENS, Math.min(MAX_LENS, vis.height));

                                lens.style.width  = Math.round(lensW) + 'px';
                                lens.style.height = Math.round(lensH) + 'px';
                            }

                            function syncBackground() {
                                const src = img.currentSrc || img.src;
                                result.style.backgroundImage = `url("${src}")`;

                                const nw = img.naturalWidth;
                                const nh = img.naturalHeight;
                                if (!nw || !nh) return;

                                result.style.backgroundSize = `${nw * zoom}px ${nh * zoom}px`;
                            }

                            function showZoom() {
                                if (!img.complete || img.naturalWidth === 0) {
                                    img.addEventListener('load', () => {
                                        syncBackground();
                                        positionResultWindow();
                                        showZoom();
                                    }, { once: true });
                                    return;
                                }

                                lens.style.display = 'block';
                                positionResultWindow();
                                syncBackground();

                                result.style.visibility = 'visible';
                                result.style.opacity = '1';
                            }

                            function hideZoom() {
                                lens.style.display = 'none';
                                result.style.opacity = '0';
                                result.style.visibility = 'hidden';
                            }

                            function move(e) {
                                if (lens.style.display === 'none') showZoom();

                                const imgRect  = img.getBoundingClientRect();
                                const wrapRect = wrap.getBoundingClientRect();

                                const cx = e.clientX - imgRect.left;
                                const cy = e.clientY - imgRect.top;

                                if (cx < 0 || cy < 0 || cx > imgRect.width || cy > imgRect.height) {
                                    hideZoom();
                                    return;
                                }

                                const vis = getContainRect(imgRect);

                                // If pointer is outside the actual drawn image area (letterbox), hide
                                if (cx < vis.left || cy < vis.top || cx > vis.left + vis.width || cy > vis.top + vis.height) {
                                    hideZoom();
                                    return;
                                }

                                // Update lens size dynamically so edges are always reachable
                                updateLensSize(vis);

                                // Lens position relative to visible image area
                                let lensX = (cx - vis.left) - lensW / 2;
                                let lensY = (cy - vis.top)  - lensH / 2;

                                // Clamp lens inside visible image area
                                lensX = clamp(lensX, 0, vis.width  - lensW);
                                lensY = clamp(lensY, 0, vis.height - lensH);

                                // Place lens within wrapper (account for offsets)
                                const offsetX = imgRect.left - wrapRect.left + vis.left;
                                const offsetY = imgRect.top  - wrapRect.top  + vis.top;

                                lens.style.left = (offsetX + lensX) + 'px';
                                lens.style.top  = (offsetY + lensY) + 'px';

                                // Map lens -> natural image coords
                                const nw = img.naturalWidth;
                                const nh = img.naturalHeight;

                                const scaleX = nw / vis.width;
                                const scaleY = nh / vis.height;

                                const natX = lensX * scaleX;
                                const natY = lensY * scaleY;

                                let bgX = -(natX * zoom);
                                let bgY = -(natY * zoom);

                                // Clamp background so it never shows empty space
                                const bgW = nw * zoom;
                                const bgH = nh * zoom;

                                const winW = result.clientWidth;
                                const winH = result.clientHeight;

                                const minBgX = -(bgW - winW);
                                const minBgY = -(bgH - winH);

                                bgX = clamp(bgX, minBgX, 0);
                                bgY = clamp(bgY, minBgY, 0);

                                result.style.backgroundPosition = `${bgX}px ${bgY}px`;
                            }

                            wrap.addEventListener('mouseenter', showZoom);
                            wrap.addEventListener('mouseleave', hideZoom);
                            wrap.addEventListener('mousemove', move);

                            img.addEventListener('load', () => {
                                syncBackground();
                                if (lens.style.display !== 'none') positionResultWindow();
                            });

                            window.addEventListener('scroll', () => {
                                if (result.style.visibility === 'visible') positionResultWindow();
                            }, { passive: true });

                            window.addEventListener('resize', () => {
                                if (result.style.visibility === 'visible') {
                                    syncBackground();
                                    positionResultWindow();
                                }
                            });

                        })();
                    </script>
                    <script>
                        (function () {
                            const frame = document.getElementById('mainImageFrame');
                            const main  = document.getElementById('mainProductImage');
                            if (!frame || !main) return;

                            // Your gallery already uses data-large on thumbnails
                            const thumbs = document.querySelectorAll('[data-large]');
                            const urls = [];

                            thumbs.forEach(t => {
                                const u = t.getAttribute('data-large');
                                if (u) urls.push(u);
                            });

                            // Also include the current main image (safety)
                            if (main.src) urls.unshift(main.getAttribute('src') || main.src);

                            // Remove duplicates
                            const uniqueUrls = Array.from(new Set(urls));

                            // Frame width in px (you set zoomWrap width to 400px)
                            const frameWidth = frame.getBoundingClientRect().width || 400;

                            // Optional: prevent absurdly tall portrait images from making the page huge
                            // Adjust if you want (e.g. 650–900). If you truly want "no cap", set to Infinity.
                            const MAX_FRAME_HEIGHT = 800;

                            function preloadSize(url) {
                                return new Promise((resolve) => {
                                    const img = new Image();
                                    img.onload = () => resolve({ w: img.naturalWidth || 0, h: img.naturalHeight || 0, url });
                                    img.onerror = () => resolve({ w: 0, h: 0, url });
                                    img.src = url;
                                });
                            }

                            async function setMaxFrameHeight() {
                                if (!uniqueUrls.length) return;

                                const sizes = await Promise.all(uniqueUrls.map(preloadSize));

                                let maxH = 0;
                                for (const s of sizes) {
                                    if (s.w > 0 && s.h > 0) {
                                        const hAtFrameWidth = (s.h / s.w) * frameWidth;
                                        if (hAtFrameWidth > maxH) maxH = hAtFrameWidth;
                                    }
                                }

                                if (maxH < 50) return;

                                maxH = Math.min(maxH, MAX_FRAME_HEIGHT);

                                // Lock frame height so main image never changes layout height
                                frame.style.height = Math.round(maxH) + 'px';
                            }

                            // Run once on load
                            setMaxFrameHeight();

                            // If something changes the thumbnail list dynam
                            //
                            // ically, you can call setMaxFrameHeight() again.
                        })();
                    </script>
                </div>

                <?php
                // --- Knife specifications block (category=1 only) ---
                $specsMap = [
                    'blade_length_mm'    => ['pic' => 'blade-length.webp',    'label' => 'Дължина на острието', 'unit' => 'мм'],
                    'cutting_edge_mm'    => ['pic' => 'cutting-edge.webp',    'label' => 'Режещ ръб',           'unit' => 'мм'],
                    'closed_length_mm'   => ['pic' => 'folded-length.webp',   'label' => 'Дължина сгънат',      'unit' => 'мм'],
                    'overall_length_mm'  => ['pic' => 'overall-length.webp',  'label' => 'Обща дължина',        'unit' => 'мм'],
                    'blade_thickness_mm' => ['pic' => 'blade-thickness.webp', 'label' => 'Дебелина на острието', 'unit' => 'мм'],
                    'weight_g'           => ['pic' => 'weight.webp',          'label' => 'Тегло',               'unit' => 'г'],
                ];
                $hasSpecs = $knifeSpecs !== null
                    && count(array_filter($knifeSpecs, fn($v) => $v !== null)) > 0;

                if ($hasSpecs || $knifeSteel !== null || $originCountry !== null):
                ?>
                <div class="ir2-specs mt-5 pt-3">
                    <h3 class="h6 fw-semibold text-uppercase mb-4">Технически характеристики</h3>

                    <?php if ($knifeSteel !== null): ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="/pictures/knifesPictograms/steel-type.webp" width="280" alt="Стомана на острието">
                        <div>
                            <div class="fs-md text-muted">Стомана на острието</div>
                            <div class="fw-semibold"><?= htmlspecialchars($knifeSteel, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <?php foreach ($specsMap as $field => $cfg):
                        $val = $knifeSpecs[$field] ?? null;
                        if ($val === null) continue;
                        $num      = rtrim(rtrim(number_format((float)$val, 2, '.', ''), '0'), '.');
                        $display  = $num . ' ' . $cfg['unit'];
                    ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="/pictures/knifesPictograms/<?= htmlspecialchars($cfg['pic'], ENT_QUOTES, 'UTF-8') ?>"
                             width="280"
                             alt="<?= htmlspecialchars($cfg['label'], ENT_QUOTES, 'UTF-8') ?>">
                        <div>
                            <div class="fs-md text-muted"><?= htmlspecialchars($cfg['label'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="fw-semibold"><?= htmlspecialchars($display, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>

                    <?php if ($originCountry !== null): ?>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="/pictures/knifesPictograms/origin.webp" width="280" alt="Държава на произход">
                        <div>
                            <div class="fs-md text-muted">Държава на произход</div>
                            <div class="fw-semibold"><?= htmlspecialchars($originCountry, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div><!-- /.ir2-left -->

            <!-- MIDDLE column: title + rating + description stacked on ≥768px.
                 On mobile the wrapper is display:contents, children ordered by CSS -->
            <div class="ir2-mid">
            <!-- TITLE + manufacturer + code (first block on mobile) -->
            <div class="ir2-title">
                <h1 class="mb-0 mt-0"><?= $escaped_name ?></h1>

                <div class="d-flex align-items-baseline ">

                    <div id="brand">
                        <?php
                        if (!empty($info_item['brand_file']))
                        {
                            ?>
                            от <span class="brand-logo ms-2"><img src="/brands/<?=$info_item['brand_id']?>/<?=$info_item['brand_file']?>" alt="<?=$info_item['brands']?>" /> </span>
                            <?php
                        }
                        elseif (!empty($arr['brands'])){

                            echo 'от <strong>' . htmlspecialchars($info_item['brands'] , ENT_QUOTES, 'UTF-8') . '</strong>';
                        }
                        ?>
                    </div>
                    <div class="price_info  ms-auto border px-3 py-1 rounded">
                        <div class="code">
                             <span id="item-code"><?= htmlspecialchars($displayCode, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    </div>

                </div>

            </div>

            <!-- RATING + share -->
            <div class="ir2-rating">
                <div class="d-flex align-items-baseline  gap-3 mt-2">
                    <a href="#customer-reviews" class="text-decoration-none d-flex align-items-baseline gap-3">
                        <span class="fs-5" aria-label="Оценка от клиенти"><?= $rvStars((int) round($reviewStats['average'])) ?></span>
                        <span class="text-muted small l">
                            <?php if ($reviewStats['count'] > 0) : ?>
                                <?= $rvE(number_format($reviewStats['average'], 1)) ?> / 5 (<?= (int) $reviewStats['count'] ?> <?= $reviewStats['count'] === 1 ? 'ревю' : 'ревюта' ?>)
                            <?php else : ?>
                                Още няма ревюта
                            <?php endif; ?>
                        </span>
                    </a>

                    <!-- Bootstrap 5 share dropdown (SVG icons + separators + close button) -->
                    <div class="dropdown ms-auto">
                        <!-- Toggle button (share icon) -->
                        <button
                                class="btn btn-link p-0 border-0"
                                type="button"
                                id="shareDropdown"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                                aria-label="Сподели"
                        >
                            <!-- Share SVG -->
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-share" viewBox="0 0 16 16">
                                <path d="M13.5 1a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3M11 2.5a2.5 2.5 0 1 1 .603 1.628l-6.718 3.12a2.5 2.5 0 0 1 0 1.504l6.718 3.12a2.5 2.5 0 1 1-.488.876l-6.718-3.12a2.5 2.5 0 1 1 0-3.256l6.718-3.12A2.5 2.5 0 0 1 11 2.5m-8.5 4a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3m11 5.5a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3"/>
                            </svg>
                        </button>

                        <!-- Dropdown menu -->
                        <div class="dropdown-menu dropdown-menu-end p-0 dropdown-share" aria-labelledby="shareDropdown" >
                            <!-- Header with close icon -->
                            <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                                <span class="fw-semibold">Сподели</span>
                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" aria-label="Затвори"
                                        onclick="bootstrap.Dropdown.getInstance(document.getElementById('shareDropdown'))?.hide()">
                                    <!-- Close (X) SVG -->
                                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M18.3 5.7a1 1 0 0 0-1.4 0L12 10.6 7.1 5.7A1 1 0 0 0 5.7 7.1l4.9 4.9-4.9 4.9a1 1 0 1 0 1.4 1.4l4.9-4.9 4.9 4.9a1 1 0 0 0 1.4-1.4L13.4 12l4.9-4.9a1 1 0 0 0 0-1.4Z"
                                              fill="currentColor"/>
                                    </svg>
                                </button>
                            </div>

                            <!-- Items -->
                            <a class="dropdown-item d-flex align-items-center gap-2 px-3 py-2" href="javascript:void(0)" id="share-facebook">
                                <!-- Facebook SVG -->
                                <svg width="24" height="24" viewBox="0 0 24 24" aria-label="Facebook" role="img">
                                    <circle cx="12" cy="12" r="12" fill="#1877F2"></circle>
                                    <path fill="#ffffff" d="M13.3 19v-6.2h2.1l.3-2.4h-2.4V8.9c0-.7.2-1.2 1.2-1.2h1.3V5.6c-.2 0-1-.1-2-.1-2 0-3.3 1.2-3.3 3.4v1.5H8.4v2.4h2.1V19h2.8z"/>
                                </svg>
                                <span>Facebook</span>
                            </a>

                            <div class="dropdown-divider my-0"></div>

                            <a class="dropdown-item d-flex align-items-center gap-2 px-3 py-2" href="#" id="share-x">
                                <!-- X icon: black rounded square with white X -->
                                <svg width="24" height="24" viewBox="0 0 24 24" aria-label="X" role="img">
                                    <rect x="0" y="0" width="24" height="24" rx="5" ry="5" fill="#000000"></rect>
                                    <path
                                            d="M6 5h3.3l4 5.5L17.9 5H20l-5.8 7.2L20.3 19h-3.3l-4.3-5.9L7.7 19H5.6l6.2-7.7L6 5z"
                                            fill="#ffffff"
                                    />
                                </svg>
                                <span>X</span>
                            </a>

                            <div class="dropdown-divider my-0"></div>

                            <a class="dropdown-item d-flex align-items-center gap-2 px-3 py-2" href="#" id="share-pinterest">
                                <!-- Pinterest SVG -->
                                <!-- Pinterest icon: red circle with white P -->
                                <svg width="24" height="24" viewBox="0 0 24 24" aria-label="Pinterest" role="img">
                                    <circle cx="12" cy="12" r="12" fill="#E60023"></circle>
                                    <path
                                            d="M12 4.5c-4 0-6.5 2.8-6.5 5.8 0 1.4.5 3 1.9 3.6.2.1.4 0 .4-.3
                                           0-.2.1-.7.2-.9.1-.3.1-.4-.2-.7-.4-.5-.6-1.1-.6-2
                                           0-2.6 2-4.9 5.2-4.9 2.8 0 4.4 1.7 4.4 4
                                           0 3-1.3 5.6-3.3 5.6-1.1 0-1.9-.9-1.6-2
                                           .3-1.4 1-2.9 1-3.9 0-.9-.5-1.6-1.5-1.6
                                           -1.2 0-2.1 1.2-2.1 2.8 0 1 .3 1.6.3 1.6
                                           l-1.2 5.1c-.3 1.3-.1 2.9-.1 3.1
                                           .1.1.2.1.3 0 .1-.2 1.1-1.4 1.4-2.6
                                           .1-.3.7-2.7.7-2.7
                                           .4.8 1.6 1.4 2.8 1.4
                                           3.7 0 6.2-3.3 6.2-7.7
                                           0-3.3-2.9-6.3-7.3-6.3z"
                                            fill="#ffffff"
                                    />
                                </svg>
                                <span>Pinterest</span>
                            </a>

                            <div class="dropdown-divider my-0"></div>

                            <button
                                    class="dropdown-item d-flex align-items-center gap-2 px-3 py-2"
                                    type="button"
                                    id="share-url"
                                    data-keep-open="true"
                            >
                                <!-- ICON WRAPPER -->
                                <span class="icon-wrapper">
                                    <!-- Link icon -->
                                    <svg class="icon-link" xmlns="http://www.w3.org/2000/svg" width="24" height="24" fill="currentColor" viewBox="0 0 16 16">
                                      <path d="M4.715 6.542 3.343 7.914a3 3 0 1 0 4.243 4.243l1.828-1.829A3 3 0 0 0 8.586 5.5L8 6.086a1 1 0 0 0-.154.199 2 2 0 0 1 .861 3.337L6.88 11.45a2 2 0 1 1-2.83-2.83l.793-.792a4 4 0 0 1-.128-1.287z"/>
                                      <path d="M6.586 4.672A3 3 0 0 0 7.414 9.5l.775-.776a2 2 0 0 1-.896-3.346L9.12 3.55a2 2 0 1 1 2.83 2.83l-.793.792c.112.42.155.855.128 1.287l1.372-1.372a3 3 0 1 0-4.243-4.243z"/>
                                    </svg>

                                                                    <!-- Loader icon (hidden by default) -->
                                   <svg class="icon-loader" width="24" height="24" viewBox="0 0 50 50" aria-hidden="true">
                                      <circle
                                              class="loader-circle"
                                              cx="25"
                                              cy="25"
                                              r="20"
                                              fill="none"
                                              stroke="currentColor"
                                              stroke-width="4"
                                              stroke-linecap="round"
                                              stroke-dasharray="31.4 31.4"
                                      ></circle>
                                    </svg>
                                  </span>

                                <span class="label">Копирай линк</span>
                            </button>

                        </div>
                    </div>

                </div>
            </div>

            <!-- DESCRIPTION (main information text) -->
            <div class="ir2-desc">
                <hr class="hr-divider">

                <div>
                   

                    <?= $info_item['text'] ?>
                </div>
            </div>
            </div><!-- /.ir2-mid -->

            <!-- PRICE + delivery + qty + info + wishlist -->
            <div class="ir2-price">
                <div class="border rounded p-3  price-panel">
                    <!-- Row 1: price -->
                    <div class="mb-3">
                        <div id="item-price" class="px-2 py-2 d-inline-block rounded-1 main-price">€ <?= number_format($displayPrice, 2, '.', '') ?></div>

                        <?php if ($hasVariantPicker): ?>
                        <!-- Model / size picker — buttons are built by the variants script in $include_footer_js -->
                        <div id="variant-picker" class="mt-3">
                            <div id="variant-models" class="mb-2"></div>
                            <div id="variant-sizes"></div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($variants): ?>
                    <!-- Variant data for the picker (read by JS) -->
                    <script type="application/json" id="item-variants-data"><?= $variantsJson ?></script>
                    <!-- Shown by JS when the selected variant is out of stock -->
                    <div id="stock-out-js" class="d-none mb-2">
                        <span class="text-danger">Не е в наличност.</span>
                        <a href="/support.php">Свържете се с нас</a>
                    </div>
                    <?php endif; ?>

                    <!-- Row 2: Availability -->
                    <div>
                        <?php if ($isPreorder): ?>
                            <span id="stock-preorder" class="fw-semibold text-success">Предварителна поръчка &mdash; очаква се след <?= $rvE($preorderText) ?></span>
                        <?php elseif ((int)$info_item['ready'] > 0): ?>
                            <span id="stock-in" class="fw-semibold text-success">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check-lg" viewBox="0 0 16 16">
                                    <path d="M12.736 3.97a.733.733 0 0 1 1.047 0c.286.289.29.756.01 1.05L7.88 12.01a.733.733 0 0 1-1.065.02L3.217 8.384a.757.757 0 0 1 0-1.06.733.733 0 0 1 1.047 0l3.052 3.093 5.4-6.425z"/>
                                </svg>
                                В наличност
                            </span>
                        <?php else: ?>
                            <span class="text-danger">Не е в наличност.</span>
                            <a href="/support.php">Свържете се с нас</a> <!-- ToDo да се направи страница за запитване, когато дадена стока e out of stok -->
                        <?php endif; ?>
                    </div>

                    <!-- Always rendered, shown/hidden by the variants script when the selected variant changes -->
                    <div id="stock-limited" class="mt-1 fs-md<?= !$isPreorder && (int)$info_item['ready'] === 1 ? '' : ' d-none' ?>">
                        <span class="text-danger  ms-4">ограничено количество</span>
                    </div>

                    <!-- Row 2: delivery info + quantity + buy buttons (hidden while the selected variant is out of stock) -->
                    <div id="buy-block"<?= ((int)$info_item['ready'] > 0 || $isPreorder) ? '' : ' class="d-none"' ?>>
                    <div class="mb-4 mt-4">
                        <?php if ($isPreorder): ?>
                        <div class="mb-2 fs-md">Изпраща се след <span class="fw-semibold"><?= $rvE($preorderText) ?></span>. Предварителната поръчка се прави отделно, плаща се при доставката и не може да се добави в количката.</div>
                        <?php else: ?>
                        <div class="mb-2 fs-md"><?= $rvE(delivery_time_text_CC()) ?></div>
                        <?php endif; ?>
                        <div class="mb-2 fs-md"><?= $rvE(shipping_price_text_CC()) ?></div>
                        <?php if ($deliverTo !== null): ?>
                        <div class="fs-md">
                            <span class="a-text-bold"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-geo-alt" viewBox="0 0 16 16">
                              <path d="M12.166 8.94c-.524 1.062-1.234 2.12-1.96 3.07A32 32 0 0 1 8 14.58a32 32 0 0 1-2.206-2.57c-.726-.95-1.436-2.008-1.96-3.07C3.304 7.867 3 6.862 3 6a5 5 0 0 1 10 0c0 .862-.305 1.867-.834 2.94M8 16s6-5.686 6-10A6 6 0 0 0 2 6c0 4.314 6 10 6 10"/>
                              <path d="M8 8a2 2 0 1 1 0-4 2 2 0 0 1 0 4m0 1a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/>
                            </svg></span>
                            <a href="/addresses" class="text-decoration-none" title="Променете адресите си за доставка">Доставка до <?= $rvE($deliverTo) ?></a>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Row 3: quantity dropdown -->


                    <div class="qty-wrapper mb-4">
                        <div class="quantity_wrapper">

                            <!-- Visible display field -->
                            <div id="qty-display"  class="quantity_box fs-md">
                                <span>Количество:</span>
                                <span id="qty-val"> 1</span>
                            </div>

                            <svg style="position:absolute;right:10px;top:50%;transform:translateY(-50%);pointer-events:none;" width="14" height="14" viewBox="0 0 14 14" fill="none">
                                <path d="M3 5l4 4 4-4" stroke="#000" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>

                            <!-- Real select, invisible but clickable on top -->
                            <select id="qty" name="quantity" class="hide_quantity_select" aria-label="Изберете количество">
                                <option value="1" selected>1</option>
                                <option value="2">2</option>
                                <option value="3">3</option>
                                <option value="4">4</option>
                                <option value="5">5</option>
                            </select>
                        </div>
                    </div>

                    <script>
                        document.getElementById('qty').addEventListener('change', function () {
                            document.getElementById('qty-val').textContent = ' ' + this.value;
                        });
                    </script>



                    <!-- Primary CTA -->
                    <div class="d-grid gap-2 my-4">
                        <!-- Message shown above the buttons by the basket script -->
                        <div id="basket-message" class="d-none" role="status" aria-live="polite"></div>
                        <?php if (!$isPreorder): ?>
                        <button id="add-to-basket" data-variant-id="<?= (int)($selVariant['id'] ?? 0) ?>"
                                data-csrf="<?= $rvE(csrf_token()) ?>"
                                class="btn btn-warning rounded-pill text-nowrap item-button"
                                title="Добави в количката">
                            Добави в количката
                        </button>
                        <?php endif; ?>
                        <!-- Buy Now / Pre-order: this one product goes straight to checkout, the basket is not used -->
                        <button id="buy-now" data-variant-id="<?= (int)($selVariant['id'] ?? 0) ?>"
                                data-csrf="<?= $rvE(csrf_token()) ?>"
                                class="<?= $isPreorder ? 'btn btn-warning' : 'mt-3 btn btn-warning1' ?> rounded-pill text-nowrap item-button"
                                title="<?= $isPreorder ? 'Предварителна поръчка' : 'Купи сега' ?>">
                            <?= $isPreorder ? 'Предварителна поръчка' : 'Купи сега' ?>
                        </button>

                    </div>
                    </div><!-- /#buy-block -->
                    <!-- Row 5: wishlist -->
                    <div class="fs-md mb-5 mt-4">
                        <!-- Message shown above the link by the wishlist script -->
                        <div id="wishlist-message" class="mb-2 d-none" role="status" aria-live="polite"></div>
                        <a href="/wishlist" id="add-to-wishlist" class="text-decoration-none"
                           data-product-id="<?= (int) $itemId ?>"
                           data-csrf="<?= $rvE(csrf_token()) ?>">
                            <span class="me-1" aria-hidden="true">♡</span> Добави в любими
                        </a>
                    </div>

                    <?php if ((int)$info_item['ready'] > 0 || $isPreorder): ?>
                    <!-- Row 6: additional info -->
                    <div class="info-list my-4">


                        <div class="info-block mb-3">
                            <div class="info-title">Плащания</div>
                            <div class="tooltip-box">
                                <span class="tip">Наложен платеж</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    Плащате с наложен платеж: на куриера, когато получите пратката. Плащането с кредитна или дебитна карта очаквайте скоро. <a href="/pravna-informatsiya#payment-methods">Още</a>
                                </span>
                            </div>
                        </div>

                        <div class="info-block mb-3">
                            <div class="info-title">Подаръчни опции</div>
                            <div class="tooltip-box">
                                <span class="tip">Налично при поръчката</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                  При поръчката можете да добавите персонално послание, подаръчна касова бележка за лесно връщане и опаковане като подарък.
                                </span>
                            </div>
                        </div>


                        <div class="info-block mb-3">
                            <div class="info-title">Връщания</div> <!-- ToDo да се напишат и съгласуват Payments, Gift options, Returns, Legal warranty -->
                            <div class="tooltip-box">
                                <span class="tip">Може да се върне до 14 дни от получаването</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    Искаме да пазарувате с увереност. Ако не сте напълно доволни от покупката, можете да върнете продукта до 14 дни от получаването на поръчката. За да бъде приет, той трябва да е неизползван, в първоначалното си състояние и в оригиналната опаковка. След като получим и прегледаме върнатия продукт, ще възстановим сумата или ще го заменим според нашата <a href="/pravna-informatsiya#right-of-withdrawal">политика за връщане</a>.
                                </span>
                            </div>
                        </div>

                        <div class="info-block mb-3">
                            <div class="info-title">Законова гаранция</div>
                            <div class="tooltip-box">
                                <span class="tip">Налична</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    Този продукт има пълна законова гаранция от 24 месеца съгласно европейското потребителско законодателство. <a href="/pravna-informatsiya#legal-guarantee">Още ...</a>
                                </span>
                            </div>
                        </div>

                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ROW 3: Customer reviews (anchor #customer-reviews is also the target of e-mail links) -->
        <div class="row g-4 mt-4" id="customer-reviews" style="scroll-margin-top: 90px;">
            <!-- COL 1: Overall -->
            <div class="col-12 col-lg-5">
                <h2 class="h4 mb-3">Ревюта от клиенти</h2>

                <?php if (is_array($reviewFlash)) : ?>
                    <div class="alert alert-<?= $reviewFlash['type'] === 'success' ? 'success' : 'danger' ?>" role="alert"><?= $rvE($reviewFlash['text'] ?? '') ?></div>
                <?php endif; ?>

                <div class="border rounded p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="fw-semibold">Общо</div>
                        <div class="text-muted small">
                            <?php if ($reviewStats['count'] > 0) : ?>
                                <?= $rvE(number_format($reviewStats['average'], 1)) ?> / 5 (<?= (int) $reviewStats['count'] ?>)
                            <?php else : ?>
                                Още няма ревюта
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Rating distribution (simple progress bars) -->
                    <?php for ($s = 5; $s >= 1; $s--) : ?>
                        <?php
                        $cnt = (int) $reviewStats['distribution'][$s];
                        $pct = $reviewStats['count'] > 0 ? (int) round($cnt * 100 / $reviewStats['count']) : 0;
                        ?>
                        <div class="small<?= $s > 1 ? ' mb-2' : '' ?> d-flex align-items-center gap-2">
                            <div style="width:60px;"><?= $s ?> ★</div>
                            <div class="progress flex-grow-1" style="height:10px;">
                                <div class="progress-bar" style="width:<?= $pct ?>%"></div>
                            </div>
                            <div class="text-muted" style="width:45px; text-align:right;"><?= $pct ?>%</div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>

            <!-- COL 2: Top reviews (stays empty when there are no written reviews) -->
            <div class="col-12 col-lg-7">
                <div class="mb-3">
                    <h2 class="h4 mb-0">Ревюта на купувачи</h2>
                </div>

                <?php if ($reviewTexts !== []) : ?>
                    <div class="row g-3">
                        <?php foreach ($reviewTexts as $rv) : ?>
                            <?php $rvShown = $rvView($rv); ?>
                            <div class="col-12 col-md-6">
                                <div class="border rounded p-3 h-100" data-review-card>
                                    <div class="d-flex align-items-start justify-content-between mb-2">
                                        <div class="fw-semibold"><?= $rvE($rv['display_name']) ?></div>
                                        <div class="small text-muted text-end">
                                            <?= $rvE(substr((string) $rv['created_at'], 0, 10)) ?>
                                            <?php if ($rvShown['original'] !== null) : ?>
                                                <div><small><?= $rvShown['from'] !== '' ? sprintf('Преведено автоматично от %s', $rvE($rvShown['from'])) : 'Преведено автоматично' ?></small></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="small mb-2">
                                        <?= $rvStars((int) $rv['rating']) ?>
                                        <span class="text-muted ms-2"><?= (int) $rv['rating'] ?>/5</span>
                                        <?php if ((int) $rv['verified_purchase'] === 1) : ?>
                                            <span class="badge text-bg-success ms-2">Потвърдена покупка</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small" style="white-space: pre-wrap;" data-review-text><?= $rvE($rvShown['text']) ?></div>
                                    <?php if ($rvShown['original'] !== null) : ?>
                                        <div class="small d-none" style="white-space: pre-wrap;" lang="<?= $rvE($rvShown['lang']) ?>" data-review-original><?= $rvE($rvShown['original']) ?></div>
                                        <button type="button" class="btn btn-link p-0 mt-2 small text-muted text-decoration-none" data-review-toggle
                                                data-label-original="Покажи оригинала" data-label-translated="Покажи превода">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true" class="me-1"><path d="M4.545 6.714 4.11 8H3l1.862-5h1.284L8 8H6.833l-.435-1.286H4.545zm1.634-.736L5.5 3.956h-.049l-.679 2.022H6.18z"/><path d="M0 2a2 2 0 0 1 2-2h7a2 2 0 0 1 2 2v3h3a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-3H2a2 2 0 0 1-2-2V2zm2-1a1 1 0 0 0-1 1v7a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H2zm7.138 9.995c.193.301.402.583.63.846-.748.575-1.673 1.001-2.768 1.292.178.217.451.635.555.867 1.125-.359 2.08-.844 2.886-1.494.777.665 1.739 1.165 2.93 1.472.133-.254.414-.673.629-.89-1.125-.253-2.057-.694-2.82-1.284.681-.747 1.222-1.651 1.621-2.757H14V8h-3v1.047h.765c-.318.844-.74 1.546-1.272 2.13a6.066 6.066 0 0 1-.415-.492 1.988 1.988 0 0 1-.94.31z"/></svg><span>Покажи оригинала</span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ROW 3b: Write a review (form only for customers who may review; others see why not) -->
        <div class="row g-4 mt-2">
            <div class="col-12">
                <h2 class="h4 mb-3">Напишете ревю</h2>
            </div>

            <?php if (!$reviewsReady) : ?>
                <div class="col-12">
                    <div class="border rounded p-3 small text-muted">Ревютата временно не са достъпни.</div>
                </div>
            <?php elseif ($reviewCustomer === null) : ?>
                <div class="col-12">
                    <div class="border rounded p-3 small">
                        <?php if ($reviewBuyersOnly) : ?>
                            Ревю могат да напишат само клиенти, поръчали този продукт от нашия сайт.
                        <?php else : ?>
                            Ревю могат да напишат само регистрирани клиенти.
                        <?php endif; ?>
                        Моля, <a href="/login">влезте в профила си</a>, за да напишете ревю, или <a href="/register">се регистрирайте</a>.
                    </div>
                </div>
            <?php elseif (!$canReview && $myReview === null) : ?>
                <div class="col-12">
                    <div class="border rounded p-3 small">
                        Ревю могат да напишат само клиенти, поръчали този продукт от нашия сайт.
                    </div>
                </div>
            <?php elseif (!$canReview) : ?>
                <div class="col-12">
                    <div class="border rounded p-3 small">Вашето ревю за този продукт вече не може да се променя.</div>
                </div>
            <?php else : ?>
                <form id="review-form" method="post" action="/review_save.php" class="d-none">
                    <input type="hidden" name="csrf_token" value="<?= $rvE(csrf_token()) ?>">
                    <input type="hidden" name="product_id" value="<?= $itemId ?>">
                    <input type="hidden" name="back" value="<?= $rvE($_SERVER['REQUEST_URI'] ?? '/') ?>">
                </form>

                <!-- Rate this product -->
                <div class="col-12 col-lg-5">
                    <div class="border rounded p-3 h-100">
                        <div class="fw-semibold mb-2">Оценете продукта</div>
                        <?php if ($myReview !== null) : ?>
                            <div class="small text-muted mb-2">
                                Вече сте оценили този продукт<?= $myReview->isApproved() ? '.' : ' - ревюто ви чака одобрение.' ?>
                                Можете да го промените по-долу.
                            </div>
                        <?php endif; ?>
                        <div class="btn-group flex-wrap mb-2" role="group" aria-label="Rating">
                            <?php for ($s = 1; $s <= 5; $s++) : ?>
                                <input type="radio" class="btn-check" name="rating" id="rv-star-<?= $s ?>" value="<?= $s ?>"
                                       form="review-form" required<?= $myReview !== null && $myReview->getRating() === $s ? ' checked' : '' ?>>
                                <label class="btn btn-outline-warning" for="rv-star-<?= $s ?>"><?= $s ?> ★</label>
                            <?php endfor; ?>
                        </div>
                        <?php if (trim($reviewCustomer->getDisplayName()) !== '') : ?>
                            <div class="small mb-2">Вашето публично име: <strong><?= $rvE($reviewCustomer->getDisplayName()) ?></strong>
                                <span class="text-muted">(можете да го смените в <a href="/profile">профила си</a>)</span></div>
                        <?php else : ?>
                            <div class="mb-2">
                                <label for="rv-name" class="form-label small mb-1">Вашето публично име (показва се при ревюто)</label>
                                <input type="text" class="form-control form-control-sm" id="rv-name" name="display_name"
                                       form="review-form" minlength="3" maxlength="40" required autocomplete="off">
                                <div id="rv-name-status" class="small mt-1" role="status" aria-live="polite"></div>
                                <div class="form-text">Избирате го веднъж. Трябва да е уникално.</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Your comment -->
                <div class="col-12 col-lg-7">
                    <div class="border rounded p-3 h-100">
                        <label for="rv-text" class="form-label fw-semibold">Вашият коментар (по желание)</label>
                        <textarea id="rv-text" name="text" form="review-form" class="form-control mb-2" rows="4"
                                  maxlength="2000" placeholder="Споделете опита си с този продукт"><?= $myReview !== null ? $rvE($myReview->getText()) : '' ?></textarea>
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <span class="small text-muted">Ревютата се публикуват след одобрение.</span>
                            <button type="submit" form="review-form" class="btn btn-primary btn-sm"><?= $myReview !== null ? 'Обнови ревюто' : 'Изпрати ревю' ?></button>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- ROW 4: Related items (6 columns) -->
        <!-- ROW 4: Related items (6 columns) -->
        <?php
        $relatedItems = $item->getRelatedItems($info_item['id'], $info_item['price'], $info_item['category'], $limit = 6);
        ?>

        <div class="row g-3 mt-4">
            <div class="col-12">
                <h2 class="h4 mb-3">Свързани продукти</h2>
            </div>

            <?php if (!empty($relatedItems)): ?>
                <?php foreach ($relatedItems as $i => $related): ?>
                    <div class="col-6 col-md-4 col-xl-2">
                        <div class="card h-100">
                            <a href="/<?= htmlspecialchars(rawurlencode(strtolower($related['category_name'])) . '/' . $related['url'], ENT_QUOTES, 'UTF-8') ?>">
                                <?php if (!empty($related['pic'])): ?>
                                    <img src="/items_pic/<?= $related['id'] ?>/<?= htmlspecialchars($related['pic']) ?>"
                                         class="card-img-top"
                                         alt="<?= htmlspecialchars($related['name']) ?>">
                                <?php else: ?>
                                    <img src="https://placehold.co/500x350?text=StayAliveShop"
                                         class="card-img-top"
                                         alt="Няма снимка">
                                <?php endif; ?>
                            </a>
                            <div class="card-body p-2 d-flex flex-column ">
                                <a href="/<?= htmlspecialchars(rawurlencode(strtolower($related['category_name'])) . '/' . $related['url'], ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-dark">
                                    <div class="small fw-semibold mb-2"><?= htmlspecialchars($related['name']) ?></div>
                                </a>
                                <div class="mt-auto">
                                    <div class="price-main-page rounded-1 px-2 py-1 d-inline-block">€ <?= number_format((float)$related['price'], 2) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>

            <?php else: ?>
                <div class="col-12">
                    <p class="text-muted">Няма намерени свързани продукти.</p>
                </div>
            <?php endif; ?>

        </div>

        <div class="border rounded p-3  price-panel mt-5">
        <div class="d-flex align-items-center gap-3 mb-3 mt-4">
            <img src="/brands/<?= $info_item['brand_id'] ?>/<?= $info_item['brand_file'] ?>"
                 alt="<?= htmlspecialchars($info_item['brands']) ?>"
                 style="max-height: 100px; width: auto;">    <?php //ToDo да се направи система за управлението на брандовете , за всеки бранд освен лого да се сложи и някакъв текст. ?>
            <p class="mb-0">
                <?= htmlspecialchars($info_item['brands']) ?> е доверена марка, зад която стоим.
                Намерете пълната им гама от качествени продукти тук в StayAliveShop.
                <?php $brandSlug = $item->getBrandSlugById_CC((int)$info_item['brand_id']); ?>
                <a href="/brand/<?= rawurlencode((string)$brandSlug) ?>" class="text-decoration-none fw-semibold">
                    Вижте всички продукти на <?= htmlspecialchars($info_item['brands']) ?> &rarr;
                </a>
            </p>
        </div>

        <?php $brandItems = $item->getLastItemsByBrand($info_item['id'], $info_item['brand_id']); ?>

        <?php if (!empty($brandItems)): ?>
                    <div class="row g-3 mt-4">
                        <div class="col-12 ">
                            <h2 class="h4 mb-3">Последни от <?= htmlspecialchars($info_item['brands']) ?></h2>
                        </div>

                        <?php foreach ($brandItems as $related): ?>
                            <div class="col-6 col-md-4 col-xl-2">
                                <div class="card h-100">
                                    <a href="/<?= htmlspecialchars(rawurlencode(strtolower($related['category_name'])) . '/' . $related['url'], ENT_QUOTES, 'UTF-8') ?>">
                                        <?php if (!empty($related['pic'])): ?>
                                            <img src="/items_pic/<?= $related['id'] ?>/<?= htmlspecialchars($related['pic']) ?>"
                                                 class="card-img-top"
                                                 alt="<?= htmlspecialchars($related['name']) ?>">
                                        <?php else: ?>
                                            <img src="https://placehold.co/500x350?text=StayAliveShop"
                                                 class="card-img-top"
                                                 alt="Няма снимка">
                                        <?php endif; ?>
                                    </a>
                                    <div class="card-body p-2 d-flex flex-column">
                                        <a href="/<?= htmlspecialchars(rawurlencode(strtolower($related['category_name'])) . '/' . $related['url'], ENT_QUOTES, 'UTF-8') ?>" class="text-decoration-none text-dark">
                                            <div class="small fw-semibold"><?= htmlspecialchars($related['name']) ?></div>
                                        </a>
                                        <div class="mt-auto">
                                            <div class="price-main-page rounded-1 px-2 py-1 d-inline-block">€ <?= number_format((float)$related['price'], 2) ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>

                    </div>
        <?php endif; ?>

        </div>

   <?php include("incl-warning.php"); ?>

    </div>


</main>


<?php
$include_footer_js=<<<'JS'
<script>
(() => {
  "use strict";

  const byId = (id) => document.getElementById(id);

  const getShareData = () => {
    const pageUrl = window.location.href;
    return {
      pageUrl,
      encUrl: encodeURIComponent(pageUrl),
      encTitle: encodeURIComponent(document.title || "")
    };
  };

  const copyToClipboard = async (text) => {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
      return true;
    }
    // Fallback
    prompt("Копирайте адреса:", text);
    return true;
  };

  const openCenteredPopup = (url, name, widthRatio, heightRatio) => {
    const w = Math.max(420, Math.floor(window.outerWidth * widthRatio));
    const h = Math.max(420, Math.floor(window.outerHeight * heightRatio));

    const sx = (typeof window.screenX === "number") ? window.screenX : window.screenLeft || 0;
    const sy = (typeof window.screenY === "number") ? window.screenY : window.screenTop || 0;

    const left = sx + (window.outerWidth - w) / 2;
    const top  = sy + (window.outerHeight - h) / 2;

    const features = [
      `width=${w}`,
      `height=${h}`,
      `left=${Math.round(left)}`,
      `top=${Math.round(top)}`,
      "popup=yes",
      "scrollbars=yes",
      "resizable=yes",
      "noopener=yes",
      "noreferrer=yes"
    ].join(",");

    const win = window.open(url, name, features);
    if (win) win.focus();
    return win;
  };

  // Set X and Pinterest hrefs once (optional, but useful)
  const initStaticLinks = () => {
    const aX = byId("share-x");
    const aPin = byId("share-pinterest");
    const { encUrl, encTitle } = getShareData();

    if (aX) aX.href = `https://twitter.com/intent/tweet?url=${encUrl}&text=${encTitle}`;
    if (aPin) aPin.href = `https://pinterest.com/pin/create/button/?url=${encUrl}&description=${encTitle}`;
  };

  initStaticLinks();

  // ONE global click handler for the whole document (capture phase!)
  document.addEventListener("click", async (e) => {
    const target = e.target;
    if (!(target instanceof Element)) return;

    const el = target.closest("#share-facebook, #share-url, #share-x, #share-pinterest");
    if (!el) return;

    // Always block default navigation first (important)
    e.preventDefault();
    e.stopPropagation();
    if (typeof e.stopImmediatePropagation === "function") e.stopImmediatePropagation();

    // Keep dropdown open ONLY for copy button
    const id = el.id;

    // Copy link
    if (id === "share-url") {
      e.stopPropagation();

      const btnCopy = el;
      if (btnCopy.classList.contains("is-loading")) return;

      const { pageUrl } = getShareData();

      try {
        await copyToClipboard(pageUrl);
      } catch {
        prompt("Копирайте адреса:", pageUrl);
      }

      btnCopy.classList.add("is-loading");
      window.setTimeout(() => btnCopy.classList.remove("is-loading"), 600);
      return;
    }

    // Facebook popup
    if (id === "share-facebook") {
      const { pageUrl } = getShareData();
      const fbUrl = "https://www.facebook.com/sharer/sharer.php?u=" + encodeURIComponent(pageUrl);

      const win = openCenteredPopup(fbUrl, "fbShareWindow", 0.30, 0.75);

      // IMPORTANT: never redirect mother window
      if (!win) {
        alert("Изскачащият прозорец е блокиран. Разрешете изскачащите прозорци за този сайт, за да споделите във Facebook.");
      }
      return;
    }

    // X / Pinterest: open in new tab (or popup if you want)
    if (id === "share-x" || id === "share-pinterest") {
      const href = el.getAttribute("href");
      if (href) window.open(href, "_blank", "noopener,noreferrer");
      return;
    }
  }, true); // <-- capture phase!
})();
</script>

 <script>
// toolbox open/close logic script
document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.tooltip-box').forEach(function (box) {

        const trigger = box.querySelector('.tip');
        const tooltip = box.querySelector('.tooltip-content');
        const closeBtn = box.querySelector('.tooltip-close');

        if (!trigger || !tooltip) return;

        let openTimer = null;
        let closeTimer = null;

        function openBox() {
            clearTimeout(closeTimer);
            openTimer = setTimeout(function () {
                box.classList.remove('is-closed');
            }, 100);
        }

        function closeBox() {
            clearTimeout(openTimer);
            closeTimer = setTimeout(function () {

                tooltip.classList.add('closing');

                setTimeout(function () {
                    box.classList.add('is-closed');
                    tooltip.classList.remove('closing');
                }, 200);

            }, 250);
        }
        
        function closeBoxImmediate() {
        clearTimeout(openTimer);
        clearTimeout(closeTimer);
    
        tooltip.classList.remove('closing');
        box.classList.add('is-closed');
        }

        // Trigger hover
        trigger.addEventListener('mouseenter', openBox);
        trigger.addEventListener('mouseleave', closeBox);

        // Tooltip hover (keeps it open when cursor moves into it)
        tooltip.addEventListener('mouseenter', function () {
            clearTimeout(closeTimer);
        });

        tooltip.addEventListener('mouseleave', closeBox);

        // Click open
        trigger.addEventListener('click', function () {
            clearTimeout(openTimer);
            clearTimeout(closeTimer);
            box.classList.remove('is-closed');
        });

        // Close button
        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                closeBoxImmediate();
            });
        }

    });

});
</script>
<script>
// Model / size picker: builds the buttons from #item-variants-data and keeps
// price, code, stock, quantity list and the basket button in sync with the selected variant.
(() => {
  "use strict";

  const dataEl = document.getElementById("item-variants-data");
  if (!dataEl) return;

  let data;
  try {
    data = JSON.parse(dataEl.textContent);
  } catch (e) {
    return;
  }
  const variants = data.variants || [];
  if (!variants.length) return;

  const byId = (id) => document.getElementById(id);
  const priceEl = byId("item-price");
  const codeEl = byId("item-code");
  const stockIn = byId("stock-in");
  const stockOut = byId("stock-out-js");
  const stockLimited = byId("stock-limited");
  const buyBlock = byId("buy-block");
  const addBtn = byId("add-to-basket"); // not on a pre-order item
  const buyBtn = byId("buy-now");
  const qtySelect = byId("qty");
  const qtyVal = byId("qty-val");
  const modelsBox = byId("variant-models");
  const sizesBox = byId("variant-sizes");

  const MAX_QTY = 5;

  // A variant without a model (default variant) uses key 0
  const modelKey = (v) => (v.model === null ? 0 : v.model);

  // Models in order of first appearance
  const models = [];
  variants.forEach((v) => {
    if (!models.some((m) => m.key === modelKey(v))) {
      models.push({ key: modelKey(v), name: v.name, pic: v.pic });
    }
  });

  const variantsOfModel = (key) => variants.filter((v) => modelKey(v) === key);
  // On a pre-order item no model or size is "sold out" (all of them have no stock)
  const modelInStock = (key) => data.preorder || variantsOfModel(key).some((v) => v.instock > 0);

  let current = variants.find((v) => v.id === data.selected) || variants[0];

  const makeLabel = (text) => {
    const el = document.createElement("div");
    el.className = "fs-md fw-semibold mb-1";
    el.textContent = text;
    return el;
  };

  const makeButton = (text, active, soldOut, onClick) => {
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "btn btn-sm btn-outline-dark me-2 mb-2" + (active ? " active" : "") + (soldOut ? " opacity-50" : "");
    btn.setAttribute("aria-pressed", active ? "true" : "false");
    if (soldOut) btn.title = "Не е в наличност";
    btn.addEventListener("click", onClick);
    return btn;
  };

  const renderModels = () => {
    if (!modelsBox) return;
    modelsBox.textContent = "";
    if (models.length < 2) return;

    modelsBox.appendChild(makeLabel("Model"));
    models.forEach((m, i) => {
      const btn = makeButton("", m.key === modelKey(current), !modelInStock(m.key), () => selectModel(m.key));
      btn.appendChild(document.createTextNode(m.name || "Option " + (i + 1)));
      modelsBox.appendChild(btn);
    });
  };

  const renderSizes = () => {
    if (!sizesBox) return;
    sizesBox.textContent = "";
    const sized = variantsOfModel(modelKey(current)).filter((v) => v.size !== null);
    if (!sized.length) return;

    sizesBox.appendChild(makeLabel("Size"));
    sized.forEach((v) => {
      const btn = makeButton("", v.id === current.id, !data.preorder && v.instock <= 0, () => selectVariant(v));
      btn.textContent = v.size;
      sizesBox.appendChild(btn);
    });
  };

  // Show the picture of the chosen model by clicking the matching gallery thumbnail
  const showModelPicture = (pic) => {
    if (!pic) return;
    const file = pic.split("/").pop();
    const thumbs = Array.from(document.querySelectorAll(".ir2-thumbs [data-large]"));
    const idx = thumbs.findIndex((t) => decodeURIComponent(t.getAttribute("data-large")).split("/").pop() === file);
    if (idx < 0) return;
    thumbs[idx].click();
    const dot = document.querySelectorAll(".ir2-dots .ir2-dot")[idx];
    if (dot) dot.click();
  };

  const apply = () => {
    const price = current.price > 0 ? current.price : data.fallbackPrice;
    if (priceEl) priceEl.textContent = "€ " + Number(price).toFixed(2);
    if (codeEl) codeEl.textContent = current.code || data.fallbackCode;

    const stock = current.instock;
    const inStock = stock > 0;
    const preorder = !!data.preorder; // item level: the server shows its own pre-order message
    // When the page was rendered out of stock the server already shows its own message
    if (stockIn && stockOut && !preorder) {
      stockIn.classList.toggle("d-none", !inStock);
      stockOut.classList.toggle("d-none", inStock);
    }
    if (stockLimited) stockLimited.classList.toggle("d-none", preorder || stock !== 1);
    if (buyBlock) buyBlock.classList.toggle("d-none", !(inStock || preorder));
    if (addBtn) addBtn.dataset.variantId = String(current.id);
    if (buyBtn) buyBtn.dataset.variantId = String(current.id);

    // Quantity list: 1..min(5, stock), keeps the chosen value when it still fits
    if (qtySelect) {
      const max = preorder ? MAX_QTY : Math.max(1, Math.min(MAX_QTY, stock));
      const keep = Math.min(parseInt(qtySelect.value, 10) || 1, max);
      qtySelect.textContent = "";
      for (let q = 1; q <= max; q++) {
        const opt = document.createElement("option");
        opt.value = String(q);
        opt.textContent = String(q);
        if (q === keep) opt.selected = true;
        qtySelect.appendChild(opt);
      }
      if (qtyVal) qtyVal.textContent = " " + keep;
    }

    renderModels();
    renderSizes();
  };

  function selectVariant(v) {
    current = v;
    apply();
  }

  function selectModel(key) {
    if (key === modelKey(current)) return;
    const ofModel = variantsOfModel(key);
    const next = ofModel.find((v) => v.instock > 0) || ofModel[0];
    const model = models.find((m) => m.key === key);
    selectVariant(next);
    if (model) showModelPicture(model.pic);
  }

  apply();
})();
</script>
JS;


// Live check of the public name in the review form (only when the customer has no display name yet)
$include_footer_js .= <<<'JS'
<script>
(function () {
  var input = document.getElementById('rv-name');
  var out = document.getElementById('rv-name-status');
  if (!input || !out) return;
  var timer = null;
  var seq = 0;
  var set = function (cls, text) { out.className = 'small mt-1 ' + cls; out.textContent = text; };

  input.addEventListener('input', function () {
    clearTimeout(timer);
    var name = input.value.trim();
    if (name === '') { set('text-muted', ''); return; }
    set('text-muted', 'Checking...');
    timer = setTimeout(function () {
      var mine = ++seq;
      fetch('/review_name_check.php?name=' + encodeURIComponent(name), {credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (mine !== seq) return; // an older answer
          set(d.ok ? 'text-success' : 'text-danger', (d.ok ? '✓ ' : '✗ ') + d.message);
        })
        .catch(function () { if (mine === seq) set('text-muted', ''); });
    }, 400);
  });
})();
</script>
JS;

// "Add to wishlist": adds the product by AJAX; a guest only gets a message above the link
$include_footer_js .= <<<'JS'
<script>
(function () {
  var link = document.getElementById('add-to-wishlist');
  var box = document.getElementById('wishlist-message');
  if (!link || !box) return;
  var busy = false;

  var show = function (cls, text, href, label) {
    box.className = 'mb-2 ' + cls;
    box.textContent = text;
    if (href) {
      var a = document.createElement('a');
      a.href = href;
      a.className = 'ms-2';
      a.textContent = label;
      box.appendChild(a);
    }
  };

  // Guest message: the words "log in" become a link to the login page
  var showLogin = function (text) {
    var parts = text.split(/влезте/i);
    if (parts.length !== 2) {
      show('text-danger', text, '/login', 'Вход');
      return;
    }
    var a = document.createElement('a');
    a.href = '/login';
    a.className = 'fw-semibold text-decoration-underline';
    a.textContent = 'влезте';
    box.className = 'mb-2 text-danger';
    box.replaceChildren(parts[0], a, parts[1]);
  };

  link.addEventListener('click', function (event) {
    event.preventDefault();
    event.stopPropagation();
    if (busy) return;
    busy = true;

    var body = new FormData();
    body.append('product_id', link.dataset.productId);
    body.append('csrf_token', link.dataset.csrf);

    fetch('/wishlist_ajax.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.success) {
          show('text-success', d.message, '/wishlist', 'Виж любимите');
          return;
        }
        if (d.login_required) {
          showLogin(d.message);
          return;
        }
        show('text-danger', d.message);
      })
      .catch(function () { show('text-danger', 'Нещо се обърка. Моля, опитайте отново.'); })
      .finally(function () { busy = false; });
  });
})();
</script>
JS;

// "Buy Now" / "Pre-order": the selected variant and quantity go straight to checkout (cart_ajax.php, action "buynow")
$include_footer_js .= <<<'JS'
<script>
(function () {
  var btn = document.getElementById('buy-now');
  var box = document.getElementById('basket-message');
  if (!btn || !box) return;
  var busy = false;

  btn.addEventListener('click', function () {
    var variantId = btn.dataset.variantId;
    if (busy || !variantId || variantId === '0') return;
    busy = true;

    var qtySelect = document.getElementById('qty');
    var body = new FormData();
    body.append('action', 'buynow');
    body.append('variant_id', variantId);
    body.append('quantity', qtySelect ? qtySelect.value : '1');
    body.append('csrf_token', btn.dataset.csrf);

    fetch('/cart_ajax.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d.success && d.redirect) {
          window.location.href = d.redirect;
          return;
        }
        box.className = 'text-danger';
        box.textContent = d.message || 'Нещо се обърка. Моля, опитайте отново.';
        busy = false;
      })
      .catch(function () {
        box.className = 'text-danger';
        box.textContent = 'Нещо се обърка. Моля, опитайте отново.';
        busy = false;
      });
  });
})();
</script>
JS;

// "Add to basket": adds the selected variant by AJAX (cart_ajax.php) and updates the header counter
$include_footer_js .= <<<'JS'
<script>
(function () {
  var btn = document.getElementById('add-to-basket');
  var box = document.getElementById('basket-message');
  if (!btn || !box) return;
  var busy = false;

  var show = function (cls, text, withLink) {
    box.className = cls;
    box.textContent = text;
    if (withLink) {
      var a = document.createElement('a');
      a.href = '/cart';
      a.className = 'ms-2';
      a.textContent = 'Към количката';
      box.appendChild(a);
    }
  };

  btn.addEventListener('click', function () {
    var variantId = btn.dataset.variantId;
    if (busy || !variantId || variantId === '0') return;
    busy = true;

    var qtySelect = document.getElementById('qty');
    var body = new FormData();
    body.append('action', 'add');
    body.append('variant_id', variantId);
    body.append('quantity', qtySelect ? qtySelect.value : '1');
    body.append('csrf_token', btn.dataset.csrf);

    fetch('/cart_ajax.php', { method: 'POST', body: body, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (!d.success) {
          show('text-danger', d.message, false);
          return;
        }
        show('text-success', d.message, true);

        var count = document.getElementById('header-cart-count');
        var total = document.getElementById('header-cart-total');
        if (count) count.textContent = d.count;
        if (total) total.textContent = d.total;
      })
      .catch(function () { show('text-danger', 'Нещо се обърка. Моля, опитайте отново.', false); })
      .finally(function () { busy = false; });
  });
})();
</script>
JS;

// Review "show original / show translation" (reviews translated by the shop)
$include_footer_js .= <<<'JS'
<script>
document.addEventListener('click', function (event) {
  var btn = event.target.closest('[data-review-toggle]');
  if (!btn) return;
  var card = btn.closest('[data-review-card]');
  var translated = card.querySelector('[data-review-text]');
  var original = card.querySelector('[data-review-original]');
  var showingOriginal = original.classList.contains('d-none');
  original.classList.toggle('d-none', !showingOriginal);
  translated.classList.toggle('d-none', showingOriginal);
  btn.querySelector('span').textContent = showingOriginal ? btn.dataset.labelTranslated : btn.dataset.labelOriginal;
});
</script>
JS;

require_once __DIR__ . '/footer.php';
?>
