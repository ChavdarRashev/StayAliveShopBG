<?php
// Minimal bootstrap: try to use $DBconnector (from settings/incl.php) if available.
require_once __DIR__ . '/settings17/incl.php'; // sets $DBconnector

require_once __DIR__ . '/class/item.php';
//require_once __DIR__ . '/class/ShoppingCart.php';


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




$itemId = (int)($info_item['id'] ?? 0);

// 1) Main picture (NOT present in getItemPic())
$mainPic = (string)$item->getItemMainPic($itemId);
$mainPic = trim($mainPic);
$mainPicBase = $mainPic !== '' ? basename($mainPic) : '';
// Default main image src
$main_pic_src = 'https://placehold.co/900x650?text=Main+Image';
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

/*
// Shopping cart summary (best-effort)
$cart_total = null;
if (isset($DBconnector) || isset($DBH)) {
    $cartConnector = (isset($DBconnector) ? $DBconnector : $DBH);
    $ShoppingCart = new ShoppingCart($cartConnector, $db_tables);
    // $cart_id might come from session/cookie in legacy system; keep optional
    $cart_id = $_SESSION['cart_id'] ?? null;
    try {
        $cart_total = $ShoppingCart->return_now_total($cart_id);
    } catch (Throwable $e) {
        $cart_total = null; // not critical
    }
}
*/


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




// Models and sizes
$models = $item->getItemModels($info_item['id']);
$html_models_menu = '';
$javascript_size = '';
$model_flag = null;
$price_first = 0;
$code_first = '';
$instock_first = 0;
$id_first = null;
$size_s = '';
if ($models) {
    $options = [];
    foreach ($models as $m) {
        $options[] = sprintf('<option val="%s" price="%s" code="%s" instock="%s" pic_name="%s">%s</option>',
            htmlspecialchars($m['id'], ENT_QUOTES),
            htmlspecialchars($m['price'], ENT_QUOTES),
            htmlspecialchars($m['code'], ENT_QUOTES),
            htmlspecialchars($m['instock'], ENT_QUOTES),
            htmlspecialchars($m['pic_name'], ENT_QUOTES),
            htmlspecialchars($m['name'], ENT_QUOTES)
        );

        if ($m['price'] === '0.00') {
            // has sizes
            $models_second = $item->getItemModelsSecond($m['id']);
            $temp_s = '';
            for ($y = 0; $y < count($models_second['id'] ?? []); $y++) {
                $temp_s .= sprintf('<option i="%s" instock="%s" code="%s" price="%s">%s</option>',
                    htmlspecialchars($models_second['id'][$y], ENT_QUOTES),
                    htmlspecialchars($models_second['instock'][$y], ENT_QUOTES),
                    htmlspecialchars($models_second['code'][$y], ENT_QUOTES),
                    htmlspecialchars($models_second['price'][$y], ENT_QUOTES),
                    htmlspecialchars($models_second['size'][$y], ENT_QUOTES)
                );
                if ($y === 0 && $price_first === 0) {
                    $price_first = $models_second['price'][$y];
                    $code_first = $models_second['code'][$y];
                    $instock_first = $models_second['instock'][$y];
                    $id_first = $models_second['id'][$y];
                    $size_first = $models_second['size'][$y];
                }
            }
            $select = '<select id="code-select" autocomplete="off">' . $temp_s . '</select>';
            if ($size_s === '') $size_s = $select;
            $javascript_size .= 'size[' . $m['id'] . '] = "' . addslashes($select) . '";\n';
        } else {
            $model_flag = true;
            if ($price_first === 0) {
                $price_first = $m['price'];
                $code_first = $m['code'];
                $instock_first = $m['instock'];
                $id_first = $m['id'];
            }
        }
    }
    $html_models_menu = '<select id="styled-select" autocomplete="off">' . implode('', $options) . '</select>';
}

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

        <!-- ROW 2: Product main info -->
        <div class="d-flex flex-column flex-lg-row gap-4">
            <!-- COL 1: Gallery  -->
            <div class="flex-shrink-0" style="flex: 0 0 488px; max-width: 488px;">

                <div class="d-flex align-items-start gap-2">
                    <!-- LEFT: vertical thumbnails -->
                    <div class="d-flex flex-column gap-2" style="width:88px;">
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
                        <!-- Thumbnails -->
                        <?php if ($itemId > 0 && count($thumbFiles) > 0): ?>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <?php foreach ($thumbFiles as $idx => $file): ?>
                                    <?php
                                    $src = "/items_pic/{$itemId}/" . rawurlencode($file);
                                    $srcEsc = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
                                    ?>
                                    <img
                                            class="img-thumbnail product-thumb border-2 <?= $idx === 0 ? 'border ' : '' ?>"
                                            src="<?= $srcEsc ?>"
                                            data-large="<?= $srcEsc ?>"
                                            alt="<?= htmlspecialchars($escaped_name. ' ' . ($idx + 1), ENT_QUOTES, 'UTF-8') ?>"
                                            style="width:80px; cursor:pointer;"
                                    >
                                <?php endforeach; ?>
                            </div>




                        <?php endif; ?>

                    </div>

                    <!-- RIGHT: main image -->
                    <div id="zoomWrap" class="position-relative border rounded" style="width:400px;">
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
                    <script>
                        // Item gallery script - hover/click thumbnails to swap main image
                        (function () {
                            const main = document.getElementById('mainProductImage');
                            if (!main) return;

                            const thumbs = document.querySelectorAll('[data-large]');
                            if (!thumbs.length) return;

                            function setActiveThumb(active) {
                                thumbs.forEach(t => {
                                    t.classList.remove('border-secondary');
                                    t.classList.add('border'); // normalize
                                });

                                active.classList.add('border-secondary');
                            }

                            thumbs.forEach((thumb, index) => {

                                // Hover swap
                                thumb.addEventListener('mouseenter', () => {
                                    const large = thumb.getAttribute('data-large');
                                    if (large) {
                                        main.src = large;
                                        setActiveThumb(thumb);
                                    }
                                });

                                // Click swap (mobile)
                                thumb.addEventListener('click', () => {
                                    const large = thumb.getAttribute('data-large');
                                    if (large) {
                                        main.src = large;
                                        setActiveThumb(thumb);
                                    }
                                });

                                // First thumbnail active on load
                                if (index === 0) {
                                    setActiveThumb(thumb);
                                }
                            });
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

                            // If something changes the thumbnail list dynamically, you can call setMaxFrameHeight() again.
                        })();
                    </script>
                </div>

            </div>

            <!-- COL 2: Title +  manufacturer  + rating + item description-->
            <div class="flex-grow-1 min-w-0 d-flex flex-column">
                <!-- Row 1: two columns (title + logo) -->

                <div class="row g-3 align-items-center">
                    <div class="col-12">
                        <h1 class="mb-0 mt-0"><?= $escaped_name ?></h1>
                    </div>
                </div>

                <div class="d-flex align-items-baseline ">

                    <div id="brand">
                        <?php
                        if (!empty($info_item['brand_file']))
                        {
                            ?>
                            от <span class="brand-logo ms-2"><img src="/brands/<?=$info_item['brand_id']?>/<?=$info_item['brand_file']?>" alt="<?=$info_item['brands']?> logo" /> </span>
                            <?php
                        }
                        elseif (!empty($arr['brands'])){

                            echo 'от <strong>' . htmlspecialchars($info_item['brands'] , ENT_QUOTES, 'UTF-8') . '</strong>';
                        }
                        ?>
                    </div>
                    <div class="price_info  ms-auto border px-3 py-1 rounded">
                        <div class="code">
                             <?=$info_item['code']?>
                        </div>
                    </div>

                </div>

                <!-- Rating (stars) -->
                <div class="d-flex align-items-baseline  gap-3 mt-2">
                    <div class="fs-5" aria-label="User rating">
                        <span class="text-warning">★</span>
                        <span class="text-warning">★</span>
                        <span class="text-warning">★</span>
                        <span class="text-warning">★</span>
                        <span class="text-secondary">★</span>
                    </div>
                    <div class="text-muted small l">
                        4.0 / 5 (128 reviews)
                    </div>

                    <!-- Bootstrap 5 share dropdown (SVG icons + separators + close button) -->
                    <div class="dropdown ms-auto">
                        <!-- Toggle button (share icon) -->
                        <button
                                class="btn btn-link p-0 border-0"
                                type="button"
                                id="shareDropdown"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                                aria-label="Share"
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
                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" aria-label="Close"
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

                <hr class="hr-divider">

                <div>
                    <?= $info_item['text'] ?>
                </div>
            </div>

            <!-- COL 3: Price + delivery + qty + info + wishlist -->
            <div class="flex-shrink-0 price">
                <div class="border rounded p-3  price-panel">
                    <!-- Row 1: price -->
                    <div class="mb-3">
                        <div class="px-2 py-2 d-inline-block rounded-1 main-price">€ <?=$info_item['price']?></div>
                    </div>

                    <!-- Row 2: Availability -->
                    <div>
                        <?php if ((int)$info_item['ready'] > 0): ?>
                            <span class="fw-semibold text-success">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-check-lg" viewBox="0 0 16 16">
                                    <path d="M12.736 3.97a.733.733 0 0 1 1.047 0c.286.289.29.756.01 1.05L7.88 12.01a.733.733 0 0 1-1.065.02L3.217 8.384a.757.757 0 0 1 0-1.06.733.733 0 0 1 1.047 0l3.052 3.093 5.4-6.425z"/>
                                </svg>
                                В наличност
                            </span>
                        <?php else: ?>
                            <span class="text-danger">Не е в наличност.</span>
                            <a href="/inquiry">Свържи се с нас</a> <!-- ToDo да се направи страница за запитване, когато дадена стока e out of stok -->
                        <?php endif; ?>
                    </div>

                    <?php if ((int)$info_item['ready'] === 1): ?>
                        <div class="mt-1 fs-md">
                            <span class="text-danger  ms-4">ограничено количество</span>
                        </div>
                    <?php endif; ?>

                    <!-- Row 2: delivery info -->
                    <?php if ((int)$info_item['ready'] > 0): ?>
                    <div class="mb-4 mt-4">
                        <div class="mb-2 fs-md">Най-бърза доставка <span class="fw-semibold">четвъртък, 5 март</span>.</div>
                        <div class="fs-md">
                            <span class="a-text-bold"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-geo-alt" viewBox="0 0 16 16">
                              <path d="M12.166 8.94c-.524 1.062-1.234 2.12-1.96 3.07A32 32 0 0 1 8 14.58a32 32 0 0 1-2.206-2.57c-.726-.95-1.436-2.008-1.96-3.07C3.304 7.867 3 6.862 3 6a5 5 0 0 1 10 0c0 .862-.305 1.867-.834 2.94M8 16s6-5.686 6-10A6 6 0 0 0 2 6c0 4.314 6 10 6 10"/>
                              <path d="M8 8a2 2 0 1 1 0-4 2 2 0 0 1 0 4m0 1a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/>
                            </svg></span>
                            <a href="#" class="text-decoration-none">Доставка до Никола Петков 6, Смолян 4701</a> <!-- ToDo да се направи модален прозорец, за смяна на адреса -->
                        </div>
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
                            <select id="qty" name="quantity" class="hide_quantity_select" aria-label="Избери количество">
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
                    <div class="d-grid gap-2 my-4">  <!-- ToDo да се направи закупуването на стока -->
                        <button class="btn btn-warning rounded-pill text-nowrap item-button" title="Добави в количката">
                            Добави в количката
                        </button>
                        <button class="mt-3 btn btn-warning1  rounded-pill text-nowrap  item-button" title="Купи сега">
                           Купи сега
                        </button>

                    </div>
                    <?php endif; ?>
                    <!-- Row 5: wishlist -->
                    <div class="fs-md mb-5 mt-4">
                        <a href="#" class="text-decoration-none">
                            <span class="me-1">♡</span> Добави в любими  <!-- ToDo да се направи wishlist -->
                        </a>
                    </div>

                    <?php if ((int)$info_item['ready'] > 0): ?>
                    <!-- Row 6: additional info -->
                    <div class="info-list my-4">


                        <div class="info-block mb-3">
                            <div class="info-title">Плащания</div>
                            <div class="tooltip-box">
                                <span class="tip">Сигурни плащания</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    Предлагаме разнообразни сигурни методи на плащане, включително кредитни/дебитни карти, PayPal и Apple Pay. Всички транзакции са криптирани за защита на финансовата ви информация.
                                </span>
                            </div>
                        </div>

                        <div class="info-block mb-3">
                            <div class="info-title">Подаръчни опции</div>
                            <div class="tooltip-box">
                                <span class="tip">Налично при плащане</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    При плащане можете да добавите персонално послание, подаръчна касова бележка за лесно връщане и да поискате опаковане като подарък.
                                </span>
                            </div>
                        </div>


                        <div class="info-block mb-3">
                            <div class="info-title">Връщания</div> <!-- ToDo да се напишат и съгласуват Payments, Gift options, Returns, Legal warranty -->
                            <div class="tooltip-box">
                                <span class="tip">Може да се върне в рамките на 30 дни</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    Искаме да пазарувате с увереност. Ако не сте напълно доволни от покупката си, можете да върнете продукта в рамките на 30 дни от получаването. Продуктът трябва да е неизползван, в оригиналното си състояние и опаковка. След получаване и проверка ще обработим връщането съгласно нашата <a href="#">политика за връщане</a>.
                                </span>
                            </div>
                        </div>

                        <div class="info-block mb-3">
                            <div class="info-title">Законова гаранция</div>
                            <div class="tooltip-box">
                                <span class="tip">Налично</span>
                                <span class="tooltip-content">
                                    <span class="tooltip-close">&times;</span>
                                    Този продукт има пълна законова гаранция на ЕС от 24 месеца съгласно европейското потребителско законодателство. <a href="#">Повече ...</a>
                                </span>
                            </div>
                        </div>

                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- ROW 3: Customer reviews -->
        <div class="row g-4 mt-4">
            <!-- COL 1: Customer reviews (graphics/elements) -->
            <div class="col-12 col-lg-5">
                <h2 class="h4 mb-3">Ревюта от клиенти</h2>

                <!-- Example "graphics" blocks -->
                <div class="border rounded p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <div class="fw-semibold">Общо</div>
                        <div class="text-muted small">4.0 / 5</div>
                    </div>

                    <!-- Rating distribution (simple progress bars) -->
                    <div class="small mb-2 d-flex align-items-center gap-2">
                        <div style="width:60px;">5 ★</div>
                        <div class="progress flex-grow-1" style="height:10px;">
                            <div class="progress-bar" style="width:55%"></div>
                        </div>
                        <div class="text-muted" style="width:45px; text-align:right;">55%</div>
                    </div>

                    <div class="small mb-2 d-flex align-items-center gap-2">
                        <div style="width:60px;">4 ★</div>
                        <div class="progress flex-grow-1" style="height:10px;">
                            <div class="progress-bar" style="width:25%"></div>
                        </div>
                        <div class="text-muted" style="width:45px; text-align:right;">25%</div>
                    </div>

                    <div class="small mb-2 d-flex align-items-center gap-2">
                        <div style="width:60px;">3 ★</div>
                        <div class="progress flex-grow-1" style="height:10px;">
                            <div class="progress-bar" style="width:12%"></div>
                        </div>
                        <div class="text-muted" style="width:45px; text-align:right;">12%</div>
                    </div>

                    <div class="small mb-2 d-flex align-items-center gap-2">
                        <div style="width:60px;">2 ★</div>
                        <div class="progress flex-grow-1" style="height:10px;">
                            <div class="progress-bar" style="width:5%"></div>
                        </div>
                        <div class="text-muted" style="width:45px; text-align:right;">5%</div>
                    </div>

                    <div class="small d-flex align-items-center gap-2">
                        <div style="width:60px;">1 ★</div>
                        <div class="progress flex-grow-1" style="height:10px;">
                            <div class="progress-bar" style="width:3%"></div>
                        </div>
                        <div class="text-muted" style="width:45px; text-align:right;">3%</div>
                    </div>
                </div>
            </div>

            <!-- COL 2: Top reviews + two columns with review text -->
            <div class="col-12 col-lg-7">
                <div class="mb-3">
                    <h2 class="h4 mb-0">Топ ревюта</h2>
                    <div class="text-muted small">Най-полезните мнения от клиенти</div>
                </div>

                <div class="row g-3">
                    <!-- Review column 1 -->
                    <div class="col-12 col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="fw-semibold">Иван П.</div>
                                <div class="small text-muted">2026-01-10</div>
                            </div>
                            <div class="small mb-2">
                                <span class="text-warning">★</span><span class="text-warning">★</span><span class="text-warning">★</span><span class="text-warning">★</span><span class="text-secondary">★</span>
                                <span class="text-muted ms-2">4/5</span>
                            </div>
                            <div class="small">
                                Много добро качество, доставката беше бърза. Бих купил отново.
                            </div>
                        </div>
                    </div>

                    <!-- Review column 2 -->
                    <div class="col-12 col-md-6">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <div class="fw-semibold">Мария К.</div>
                                <div class="small text-muted">2026-01-07</div>
                            </div>
                            <div class="small mb-2">
                                <span class="text-warning">★</span><span class="text-warning">★</span><span class="text-warning">★</span><span class="text-secondary">★</span><span class="text-secondary">★</span>
                                <span class="text-muted ms-2">3/5</span>
                            </div>
                            <div class="small">
                                Описанието отговаря, но очаквах по-голям размер. Иначе е ОК.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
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
                                    <img src="https://placehold.co/500x350?text=No+Image"
                                         class="card-img-top"
                                         alt="No image">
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
                 alt="<?= htmlspecialchars($info_item['brands']) ?> logo"
                 style="max-height: 100px; width: auto;">    <?php //ToDo да се направи система за управлението на брандовете , за всеки бранд освен лого да се сложи и някакъв текст. ?>
            <p class="mb-0">
                <?= htmlspecialchars($info_item['brands']) ?> е доверена марка, зад която стоим.
                Намерете пълната им гама от качествени продукти тук в StayAliveShop.
                <a href="/brand/<?= $info_item['brand_id'] ?>" class="text-decoration-none fw-semibold">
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
                                            <img src="https://placehold.co/500x350?text=No+Image"
                                                 class="card-img-top"
                                                 alt="No image">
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
    prompt("Copy URL:", text);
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
        prompt("Copy URL:", pageUrl);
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
        alert("Popup blocked. Please allow popups for this site to share on Facebook.");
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
JS;


require_once __DIR__ . '/footer.php';
?>
