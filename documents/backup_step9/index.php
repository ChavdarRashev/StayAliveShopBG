<?php
require_once __DIR__ . '/settings17/incl.php'; // sets $DBconnector

require_once __DIR__ . '/class/item.php';

// ── Front Controller Router ────────────────────────────────────────────────
// nginx rewrites all non-static URLs to index.php?_url=<path>
// When _url is absent the request is for the homepage (/).
$_routeRaw = trim($_GET['_url'] ?? '', '/');

if ($_routeRaw !== '') {
    $segments = explode('/', $_routeRaw, 3);
    $seg1     = $segments[0];
    $seg2     = $segments[1] ?? null;
    $seg3     = $segments[2] ?? null;

    $item = new Item($DBconnector);

    // Temporary, while the code is being ported: a page that is not in the .bg project yet
    // answers 404 instead of a fatal error. It switches off by itself when the file is added.
    $_pageFiles = [
        'preorder' => 'preorder.php', 'register' => 'register.php', 'login' => 'login.php',
        'logout' => 'logout.php', 'profile' => 'profile.php', 'my-tickets' => 'my_tickets.php',
        'wishlist' => 'wishlist.php', 'cart' => 'cart.php', 'checkout' => 'checkout.php',
        'orders' => 'orders.php', 'addresses' => 'addresses.php', 'order-result' => 'order-result.php',
        'stripe-webhook' => 'stripe_webhook.php', 'forgot-password' => 'forgot-password.php',
        'reset-password' => 'reset-password.php', 'verify-email' => 'verify-email.php',
        'brand' => 'brand.php',
    ];
    if (isset($_pageFiles[$seg1]) && !is_file(__DIR__ . '/' . $_pageFiles[$seg1])) {
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit();
    }

    if ($seg2 === null) {
        // ── One-segment URL (/knives  or  /faq) ───────────────────────────

        // 1. Check if it is a category
        $categoryData = $item->getCategoryBySlug_CC($seg1);
        if ($categoryData !== null) {
            $filterContext = null; // no filter active
            require __DIR__ . '/category.php';
            exit();
        }

        // 2. Featured products page — all recommended items across all categories
        if ($seg1 === 'featured') {
            require __DIR__ . '/featured.php';
            exit();
        }

        // 2a. Pre-order page — all items with a pre-order date (today or later)
        if ($seg1 === 'preorder') {
            require __DIR__ . '/preorder.php';
            exit();
        }

        // 3. New Arrivals page — all new items across all categories
        if ($seg1 === 'newarrivals') {
            require __DIR__ . '/newarrivals.php';
            exit();
        }

        // 4. Best Sellers page — all bestseller items across all categories
        if ($seg1 === 'bestsellers') {
            require __DIR__ . '/bestsellers.php';
            exit();
        }

        // 5. Stories list page
        if ($seg1 === 'stories') {
            require __DIR__ . '/story-list.php';
            exit();
        }

        // 5a. Live search AJAX endpoint
        if ($seg1 === 'search-ajax') {
            require __DIR__ . '/search_ajax.php';
            exit();
        }

        // 5b. Customer registration page
        if ($seg1 === 'register') {
            require __DIR__ . '/register.php';
            exit();
        }

        // 5c. Login page (no-JS fallback — the header dropdown normally handles this via AJAX)
        if ($seg1 === 'login') {
            require __DIR__ . '/login.php';
            exit();
        }

        // 5d. Logout action — clears the session and redirects home
        if ($seg1 === 'logout') {
            require __DIR__ . '/logout.php';
            exit();
        }

        // 5d2. Customer profile page (logged-in customers only)
        if ($seg1 === 'profile') {
            require __DIR__ . '/profile.php';
            exit();
        }

        // 5d3. The customer's own support tickets (logged-in customers only)
        if ($seg1 === 'my-tickets') {
            require __DIR__ . '/my_tickets.php';
            exit();
        }

        // 5d3a. The customer's wishlist (guests see a "registered customers only" message)
        if ($seg1 === 'wishlist') {
            require __DIR__ . '/wishlist.php';
            exit();
        }

        // 5d3b. The shopping basket (guests and customers; found by the cart cookie)
        if ($seg1 === 'cart') {
            require __DIR__ . '/cart.php';
            exit();
        }

        // 5d3c. Checkout (guests and customers)
        if ($seg1 === 'checkout') {
            require __DIR__ . '/checkout.php';
            exit();
        }

        // 5d3c1. My Orders: the list of the orders of the logged-in customer
        if ($seg1 === 'orders') {
            require __DIR__ . '/orders.php';
            exit();
        }

        // 5d3c2. My Addresses: the delivery addresses of the logged-in customer
        if ($seg1 === 'addresses') {
            require __DIR__ . '/addresses.php';
            exit();
        }

        // 5d3d. The page the buyer returns to after the payment (?o=<number>&t=<token>)
        if ($seg1 === 'order-result') {
            require __DIR__ . '/order-result.php';
            exit();
        }

        // 5d3e. Messages from Stripe (server to server, signed)
        if ($seg1 === 'stripe-webhook') {
            require __DIR__ . '/stripe_webhook.php';
            exit();
        }

        // 5d4. Forgotten password: request a reset link, then choose a new password (?token=...)
        if ($seg1 === 'forgot-password') {
            require __DIR__ . '/forgot-password.php';
            exit();
        }

        if ($seg1 === 'reset-password') {
            require __DIR__ . '/reset-password.php';
            exit();
        }

        // 5e. E-mail verification link (?token=...)
        if ($seg1 === 'verify-email') {
            require __DIR__ . '/verify-email.php';
            exit();
        }

        // 6. Check if it is a static CMS page stored in the object table
        $pageData = $item->getObjectPageBySlug_CC($seg1);
        if ($pageData !== null) {
            require __DIR__ . '/pages.php';
            exit();
        }

        // 4. Nothing matched
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit();

    } elseif ($seg3 === null) {
        // ── Two-segment URL (/stories/slug  or  /knives/mora-companion) ───

        // /brand/<brand-slug> — every product of one brand, all categories
        if ($seg1 === 'brand') {
            $brandData = $item->getBrandBySlug_CC($seg2);
            if ($brandData !== null) {
                require __DIR__ . '/brand.php';
                exit();
            }
            http_response_code(404);
            require __DIR__ . '/404.php';
            exit();
        }

        if ($seg1 === 'stories') {
            $storyData = $item->getObjectStoryBySlug_CC($seg2);
            if ($storyData !== null) {
                require __DIR__ . '/story.php';
                exit();
            }
            http_response_code(404);
            require __DIR__ . '/404.php';
            exit();
        }

        // Product page: verify category exists, then verify item exists
        $categoryData = $item->getCategoryBySlug_CC($seg1);
        if ($categoryData !== null) {
            $itemUrlSlug  = $seg2;
            $infoItemData = $item->getItemByURL($itemUrlSlug);
            if (!empty($infoItemData)) {
                require __DIR__ . '/item.php';
                exit();
            }

            // /category/group-slug — a filter group WITHOUT values (e.g. Облекло → Rain Gear): the items in that group
            $filterGroup = $item->getFilterGroupBySlug_CC((int)$categoryData['id'], $seg2);
            if ($filterGroup !== null && $item->getFilterValuesByGroupId_CC((int)$filterGroup['id']) === []) {
                $filterContext = [
                    'mode'  => 'group',
                    'seg2'  => $seg2,
                    'seg3'  => '',
                    'group' => $filterGroup,
                ];
                require __DIR__ . '/category.php';
                exit();
            }

        }

        // Nothing matched
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit();

    } else {
        // ── Three-segment URL (/knives/brand/cold-steel  or  /knives/type/folding-knives) ──

        $categoryData = $item->getCategoryBySlug_CC($seg1);
        if ($categoryData !== null) {

            if ($seg2 === 'brand') {
                // /category/brand/brand-slug
                $brandData = $item->getBrandBySlug_CC($seg3);
                if ($brandData !== null) {
                    $filterContext = [
                        'mode'  => 'brand',
                        'seg2'  => $seg2,
                        'seg3'  => $seg3,
                        'brand' => $brandData,
                    ];
                    require __DIR__ . '/category.php';
                    exit();
                }
            } else {
                // /category/filter-group-slug/filter-value-slug
                $filterGroup = $item->getFilterGroupBySlug_CC((int)$categoryData['id'], $seg2);
                if ($filterGroup !== null) {
                    $filterValue = $item->getFilterValueBySlug_CC((int)$filterGroup['id'], $seg3);
                    if ($filterValue !== null) {

                        // price and shop groups use special query logic
                        // Use 'code' (stable internal key) not 'slug' (translatable URL segment)
                        if ($filterGroup['code'] === 'price') {
                            // Parse slug: '50-100' → [50, 100], '200-plus' → [200, null]
                            $priceParts = explode('-', $seg3, 2);
                            $priceMin   = (float)$priceParts[0];
                            $priceMax   = (isset($priceParts[1]) && $priceParts[1] !== 'plus')
                                ? (float)$priceParts[1]
                                : null;
                            $filterContext = [
                                'mode'      => 'price',
                                'seg2'      => $seg2,
                                'seg3'      => $seg3,
                                'group'     => $filterGroup,
                                'value'     => $filterValue,
                                'price_min' => $priceMin,
                                'price_max' => $priceMax,
                            ];
                        } elseif ($filterGroup['slug'] === 'shop' || $filterGroup['slug'] === 'izbor') {
                            $filterContext = [
                                'mode'  => 'shop',
                                'seg2'  => $seg2,
                                'seg3'  => $seg3,
                                'group' => $filterGroup,
                                'value' => $filterValue,
                            ];
                        } else {
                            $filterContext = [
                                'mode'  => 'filter',
                                'seg2'  => $seg2,
                                'seg3'  => $seg3,
                                'group' => $filterGroup,
                                'value' => $filterValue,
                            ];
                        }

                        require __DIR__ . '/category.php';
                        exit();
                    }
                }
            }
        }

        // Nothing matched
        http_response_code(404);
        require __DIR__ . '/404.php';
        exit();
    }
}
// ── End Router — _url absent means homepage ────────────────────────────────

// OG meta tags for homepage
$og_title       = OG_TITLE;
$og_type        = 'website';
$og_url         = SITE_BASE_URL . '/';
$og_img         = OG_IMAGE;
$og_description = OG_DESCRIPTION;

// Load data from DB
$item = new Item($DBconnector);

$carouselSlides  = $item->getAllCarouselSlides_CC(SITE_LANG);
$newItems        = $item->getNewItem_CC(6);
$bestsellerItems = $item->getBestsellersItem_CC(6);
// The nearest two items on pre-order for the "Preorder Available" block (the block is not shown without any)
$preorderItems = $item->getPreorderItems_CC(2, 0);
// With the pre-order block: 4 featured items, 2 per row. Without it the featured items use the full
// width: 6 items, 3 per row.
$featuredItems = $item->getSpecialItem_CC($preorderItems !== [] ? 4 : 6);
// Items without variants get a working "Add to basket"; the others open their page.
$simpleVariants = $item->getSimpleVariantIds_CC(array_merge(
    array_column($featuredItems, 'id'),
    array_column($preorderItems, 'id')
));

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <?php if (!empty($carouselSlides)): ?>
    <div id="row3">

        <div id="carouselExampleIndicators" class="carousel slide" data-bs-ride="carousel">

            <!-- Indicators -->
            <div class="carousel-indicators">
                <?php foreach ($carouselSlides as $idx => $slide): ?>
                    <button type="button"
                            data-bs-target="#carouselExampleIndicators"
                            data-bs-slide-to="<?= $idx ?>"
                            <?= $idx === 0 ? 'class="active" aria-current="true"' : '' ?>
                            aria-label="Слайд <?= $idx + 1 ?>"></button>
                <?php endforeach; ?>
            </div>

            <!-- Slides -->
            <div class="carousel-inner">
                <?php foreach ($carouselSlides as $idx => $slide):
                    $slideImg     = htmlspecialchars('/pictures/' . (int)$slide['id'] . '/' . $slide['image'], ENT_QUOTES, 'UTF-8');
                    $slideAlt     = htmlspecialchars($slide['main_text'], ENT_QUOTES, 'UTF-8');
                    $slideMain    = htmlspecialchars($slide['main_text'], ENT_QUOTES, 'UTF-8');
                    $slideSecond  = htmlspecialchars($slide['second_text'], ENT_QUOTES, 'UTF-8');
                    $slideUrl     = htmlspecialchars($slide['items_url'], ENT_QUOTES, 'UTF-8');
                    $hasCaption   = $slideMain !== '' || $slideSecond !== '';
                    $hasLink      = $slideUrl !== '';
                ?>
                    <div class="carousel-item <?= $idx === 0 ? 'active' : 'image-container' ?>">
                        <div class="img-wrapper">
                            <?php if ($hasLink): ?>
                                <a href="<?= $slideUrl ?>">
                                    <img src="<?= $slideImg ?>" class="d-block w-100 centered-image" alt="<?= $slideAlt ?>">
                                </a>
                            <?php else: ?>
                                <img src="<?= $slideImg ?>" class="d-block w-100 centered-image" alt="<?= $slideAlt ?>">
                            <?php endif; ?>

                            <?php if ($hasCaption): ?>
                                <div class="carousel-caption d-none d-md-block">
                                    <?php if ($slideMain !== ''): ?>
                                        <h5><?= $slideMain ?></h5>
                                    <?php endif; ?>
                                    <?php if ($slideSecond !== ''): ?>
                                        <p><?= $slideSecond ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Previous button -->
            <button class="carousel-control-prev" type="button"
                    data-bs-target="#carouselExampleIndicators" data-bs-slide="prev">
                <span class="custom-arrow">&#x276E;</span>
                <span class="visually-hidden">Предишен</span>
            </button>

            <!-- Next button -->
            <button class="carousel-control-next" type="button"
                    data-bs-target="#carouselExampleIndicators" data-bs-slide="next">
                <span class="custom-arrow">&#x276F;</span>
                <span class="visually-hidden">Следващ</span>
            </button>

        </div>

    </div>
    <?php endif; ?>

    <!-- ===== Featured Products + Preorder ===== -->
    <div class="container-xl">
        <div class="row">

            <!-- COL LEFT: Featured Products (8 columns) -->
            <div class="<?= $preorderItems !== [] ? 'col-xl-8' : 'col-12' ?>">
                <h1>Препоръчани продукти</h1>
                <div class="row g-4">

                    <?php foreach ($featuredItems as $fp): ?>
                        <?php
                        $fpName  = htmlspecialchars($fp['name'], ENT_QUOTES, 'UTF-8');
                        $fpBrand = htmlspecialchars($fp['brand'], ENT_QUOTES, 'UTF-8');
                        $fpUrl   = htmlspecialchars('/' . rawurlencode($fp['category_name']) . '/' . $fp['url'], ENT_QUOTES, 'UTF-8');
                        $fpPrice = number_format($fp['price'], 2);
                        $fpPic   = htmlspecialchars("/items_pic/{$fp['id']}/{$fp['pic']}", ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="<?= $preorderItems !== [] ? 'col-md-6' : 'col-md-6 col-xl-4' ?> d-flex">
                            <div class="border p-3 d-flex flex-column w-100 rounded-3">
                                <div class="fw-bold text-start mb-2">
                                    <a href="<?= $fpUrl ?>" class="item-name-link"><?= $fpName ?></a>
                                </div>
                                <div class="d-flex align-items-start flex-grow-1">
                                    <a href="<?= $fpUrl ?>">
                                        <img src="<?= $fpPic ?>" class="img-fluid pic-item-featured" alt="<?= $fpName ?>">
                                    </a>
                                    <div class="justify-content-between ms-3 d-flex flex-column h-100 flex-grow-1">
                                        <div class="mb-auto">
                                            <div class="mb-2">от <span class="company-name-link"><?= $fpBrand ?></span></div>
                                            <?php if ($fp['preorder_date'] !== null): ?>
                                                <div class="text-success mb-1">Предварителна поръчка &middot; <?= (new DateTimeImmutable($fp['preorder_date']))->format('d.m.Y') ?></div>
                                                <?php elseif ($fp['ready'] > 0): ?>
                                                <div class="text-success mb-1">В наличност</div>
                                            <?php else: ?>
                                                <div class="text-danger mb-1">Не е налично</div>
                                            <?php endif; ?>
                                            <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">€ <?= $fpPrice ?></div>
                                        </div>
                                        <div>
                                            <?php if ($fp['ready'] > 0 || $fp['preorder_date'] !== null): ?>
                                                <?php $basketPreorder = $fp['preorder_date'] !== null; $basketItemId = (int) $fp['id']; $basketUrl = $fpUrl; include __DIR__ . '/incl-add-to-basket.php'; ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>

                <div class="row mb-2 mt-4">
                    <a href="/featured" class="preorder-more-link">Още препоръчани продукти</a>
                </div>

            </div>

            <?php if ($preorderItems !== []): ?>
            <!-- COL RIGHT: Preorder Available (4 columns) — items with a pre-order date today or later; no items = no block -->
            <div class="col-xl-4 d-flex flex-column">
                <h1>Предварителна поръчка</h1>
                <div class="preorder rounded-3 p-2 h-100 d-flex flex-column">

                    <?php foreach ($preorderItems as $poIdx => $po): ?>
                        <?php
                        $poName  = htmlspecialchars($po['name'], ENT_QUOTES, 'UTF-8');
                        $poBrand = htmlspecialchars($po['brand'], ENT_QUOTES, 'UTF-8');
                        $poUrl   = htmlspecialchars('/' . rawurlencode($po['category_name']) . '/' . $po['url'], ENT_QUOTES, 'UTF-8');
                        $poPrice = number_format($po['price'], 2);
                        $poPic   = htmlspecialchars("/items_pic/{$po['id']}/{$po['pic']}", ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="p-2 d-flex flex-column w-100<?= $poIdx > 0 ? ' mt-5' : '' ?>">
                            <div class="text-start mb-2">
                                <div class="fw-bold">
                                    <a href="<?= $poUrl ?>" class="item-name-link"><?= $poName ?></a>
                                </div>
                                <div class="text-success my-1 preorder-text">Очаква се след <?= (new DateTimeImmutable($po['preorder_date']))->format('d.m.Y') ?></div>
                            </div>
                            <div class="d-flex align-items-start flex-grow-1">
                                <a href="<?= $poUrl ?>">
                                    <img src="<?= $poPic ?>" class="border img-fluid pic-item-featured" alt="<?= $poName ?>">
                                </a>
                                <div class="justify-content-between ms-3 d-flex flex-column h-100 flex-grow-1">
                                    <div class="mb-auto">
                                        <div class="mb-2">от <span class="company-name-link"><?= $poBrand ?></span></div>
                                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">€ <?= $poPrice ?></div>
                                    </div>
                                    <div>
                                        <?php $basketPreorder = true; $basketItemId = (int) $po['id']; $basketUrl = $poUrl; include __DIR__ . '/incl-add-to-basket.php'; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="text-end mt-auto me-2 mb-2">
                        <a class="preorder-more-link" href="/preorder">Още продукти за предварителна поръчка</a>
                    </div>

                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>


    <!-- ===== Two news/info blocks — static ===== -->
    <div class="container-xl mt-5">
        <div class="row">

            <div class="col-xl-6 d-flex">
                <div class="news-block p-3 flex-fill rounded-3">
                    <img src="/pictures/cold-steel-logo.webp" class="img-fluid float-start me-4 mb-3" alt="Cold Steel logo">
                    <p><strong>StayAliveShop</strong> е водещ европейски онлайн магазин за оборудване за оцеляване, кемпинг, EDC инструменти и средства за самозащита. С над 20 години опит предлагаме внимателно подбрани продукти от доверени марки за професионалисти и любители на открито.</p>
                    <p>Един от нашите топ партньори е <strong>Cold Steel</strong> — легендарна американска марка, известна с иновациите си в дизайна на ножове и заключващи системи. От 1980 г. Cold Steel задава стандарта за здравина, острота и надеждност.</p>
                    <p>С гордост представяме тяхната <strong>колекция ножове за 2025 г.</strong>, включваща изключителни модели като <strong>Recon 1 XL</strong>, <strong>Colossus</strong> и ново издание на иконичната <strong>Espada</strong>. Изработени от премиум стомани като <strong>CTS-XHP</strong> и <strong>S35VN</strong>, подкрепени от водещата в бранша <strong>Tri-Ad Lock</strong> система, тези остриета предлагат изключителна здравина и елегантно майсторство.</p>
                    <p>Качеството говори само за себе си — убедете се лично.</p>
                    <p><a href="/brand/cold-steel" class="btn btn-outline-primary mt-2 news-button-default">Разгледайте новата колекция Cold Steel</a></p>
                </div>
            </div>

            <div class="col-xl-6 d-flex">
                <div class="news-block p-3 flex-fill rounded-3">
                    <figure class="float-start me-4 mb-3 border" style="max-width: 220px;">
                        <img src="/items_pic/98/osnowna.jpg" class="img-fluid" alt="Signaling tools image">
                        <figcaption class="text-muted small m-1">Маркер за море и сняг</figcaption>
                    </figure>
                    <p>Когато сте изгубени, наранени или в беда, видимостта е от решаващо значение.
                        <strong>Сигнализирането не е просто допълнение към оцеляването — то е спасителна линия.</strong> В дивата природа или при авария то може да е разликата между спасение и трагедия.
                    </p>
                    <p>Съществуват няколко основни вида сигнализиращи инструменти:</p>
                    <ul class="list-unstyled">
                        <li><strong>Визуални:</strong> стробоскопи, огледала, светещи пръчки и флагове с висока видимост — привличат вниманието дори при слаба светлина.</li>
                        <li><strong>Звукови:</strong> свирки, въздушни клаксони и сирени — чуват се на голямо разстояние.</li>
                        <li><strong>Електронни:</strong> PLB устройства и лазерни сигнални светлини — незаменими при съвременно оцеляване.</li>
                    </ul>
                    <p><strong>StayAliveShop</strong> предлага пълна гама надеждно сигнализиращо оборудване — от компактни EDC инструменти до професионални устройства. Каквато и да е вашата мисия, имаме всичко нужно, за да бъдете забелязани.</p>
                    <p><em>Не рискувайте. Добавете сигнализиращи инструменти към комплекта си за оцеляване — защото да бъдеш намерен започва с това да бъдеш видян.</em></p>
                    <p>
                        <a href="/signalizaciya" class="btn btn-outline-danger mt-2 news-button-signal">
                            Разгледайте нашата колекция за сигнализиране
                        </a>
                    </p>
                </div>
            </div>

        </div>
    </div>


    <!-- ===== New Arrivals ===== -->
    <div class="container-xl mt-5 row3">
        <div class="row g-3">

            <h1>Нови продукти</h1>

            <?php foreach ($newItems as $ni): ?>
                <?php
                $niName  = htmlspecialchars($ni['name'], ENT_QUOTES, 'UTF-8');
                $niBrand = htmlspecialchars($ni['brand'], ENT_QUOTES, 'UTF-8');
                $niUrl   = htmlspecialchars('/' . rawurlencode($ni['category_name']) . '/' . $ni['url'], ENT_QUOTES, 'UTF-8');
                $niPrice = number_format($ni['price'], 2);
                $niPic   = htmlspecialchars("/items_pic/{$ni['id']}/{$ni['pic']}", ENT_QUOTES, 'UTF-8');
                ?>
                <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                    <div class="item-box h-100 d-flex flex-column rounded-3">
                        <a href="<?= $niUrl ?>">
                            <img src="<?= $niPic ?>" alt="<?= $niName ?>" class="img-fluid w-100">
                        </a>
                        <div class="s-name flex-grow-1">
                            <p><?= $niName ?> <span class="badge bg-success">Ново</span></p>
                            <p><span>от <?= $niBrand ?></span></p>
                        </div>
                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block price-second rounded-1">€ <?= $niPrice ?></div>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
        <div class="row mb-2 mt-4">
            <a href="/newarrivals" class="preorder-more-link">Още нови продукти</a>
        </div>
    </div>


    <!-- ===== Best Sellers ===== -->
    <div class="container-xl mt-5 row3">
        <div class="row g-3">

            <h1>Най-продавани</h1>

            <?php foreach ($bestsellerItems as $bs): ?>
                <?php
                $bsName  = htmlspecialchars($bs['name'], ENT_QUOTES, 'UTF-8');
                $bsBrand = htmlspecialchars($bs['brand'], ENT_QUOTES, 'UTF-8');
                $bsUrl   = htmlspecialchars('/' . rawurlencode($bs['category_name']) . '/' . $bs['url'], ENT_QUOTES, 'UTF-8');
                $bsPrice = number_format($bs['price'], 2);
                $bsPic   = htmlspecialchars("/items_pic/{$bs['id']}/{$bs['pic']}", ENT_QUOTES, 'UTF-8');
                ?>
                <div class="col-6 col-sm-4 col-md-3 col-lg-2">
                    <div class="item-box h-100 d-flex flex-column rounded-3">
                        <a href="<?= $bsUrl ?>">
                            <img src="<?= $bsPic ?>" alt="<?= $bsName ?>" class="img-fluid w-100">
                        </a>
                        <div class="s-name flex-grow-1">
                            <p><?= $bsName ?> <span class="badge bg-primary">Хит</span></p>
                            <p><span>от <?= $bsBrand ?></span></p>
                        </div>
                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block price-second rounded-1">€ <?= $bsPrice ?></div>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
        <div class="row mb-2 mt-4">
            <a href="/bestsellers" class="preorder-more-link">Още най-продавани</a>
        </div>
    </div>

    <div class="container-xl mt-5 row3">
    <?php include(__DIR__ . '/incl-warning.php'); ?>
    </div>

    <!-- ===== Three story/info blocks — static ===== -->
    <div class="container-fluid back-background mt-5 py-1">

        <div class="container-xl mb-5">
            <div class="row gx-5 gy-3 mt-4">

                <!-- Story: CASSTRÖM -->
                <div class="col-12 col-md-4">
                    <div class="card h-100 d-flex flex-column down-story-block">
                        <img src="https://stayaliveshop.com/images/files/Casstrom%20logo.jpg" class="card-img-top img-fluid" alt="Casström survival tools">
                        <div class="card-body d-flex flex-column">
                            <h5 class="card-title">CASSTRÖM – Скандинавският път към оцеляване</h5>
                            <p class="card-text flex-grow-1">
                                Casström произвежда висококачествени шведски ножове с дръжки от бреза и издръжливи остриета, създадени за бушкрафт и оцеляване. Базирани в Лапландия, те съчетават традиционен дизайн с модерно, екологично производство.
                            </p>
                            <div class="mt-auto">
                                <a href="/stories/casstrom-skandinavskiyat-pat-v-otselyavaneto-ili-bushkraft-po-laplandski" class="btn custom-readmore mt-2 w-100">Прочети повече</a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Story: Extractor pump -->
                <div class="col-12 col-md-4">
                    <div class="card h-100 p-3 d-flex flex-column down-story-block">
                        <h5 class="card-title">Комплект екстрактор за отрова</h5>
                        <div class="clearfix">
                            <img src="/images/files/04.JPG"
                                 alt="Extractor pump kit"
                                 class="img-fluid float-start me-3 mb-2"
                                 style="width: 150px; border: 1px solid #ccc; padding: 2px;">
                            <p class="card-text">
                                Тази компактна помпа-екстрактор създава засмукване от 750 mbar за безопасно отстраняване на отрова след ухапвания и ужилвания — без нужда от нож.
                                Лека и незаменима за комплекти за първа помощ. Достатъчно компактна за всяка раница за оцеляване или туризъм.
                                Простият дизайн позволява работа с една ръка при спешни ситуации. Задължителна за всеки кемпинг ентусиаст.
                            </p>
                        </div>
                        <div class="mt-auto">
                            <a href="/stories/ekstraktor-pompa-za-izsmukvane-na-otrova-komplekt-za-izvlichane-na-otrova" class="btn custom-readmore mt-2 w-100">Прочети повече</a>
                        </div>
                    </div>
                </div>

                <!-- Story: Mini Water Filter -->
                <div class="col-12 col-md-4">
                    <div class="card h-100 p-3 d-flex flex-column down-story-block">
                        <h5 class="card-title">Мини система за филтриране на вода</h5>
                        <div class="clearfix">
                            <img src="/pictures/story64.webp"
                                 alt="Mini Water Filter"
                                 class="img-fluid float-start me-3 mb-2"
                                 style="width: 150px; border: 1px solid #ccc; padding: 2px;">
                            <p class="card-text">
                                Мини филтърът за вода използва FDA-одобрени кухи влакна за премахване на 99,9999% от бактериите и паразитните цисти, обработвайки до 5000 л — идеален за кемпинг и оцеляване. Простият дизайн позволява работа с една ръка при спешни ситуации.
                            </p>
                        </div>
                        <div class="mt-auto">
                            <a href="/stories/mini-sistema-za-filtrirane-na-voda-mini-water-filter" class="btn custom-readmore mt-2 w-100">Прочети повече</a>
                        </div>
                    </div>
                </div>

            </div>

            <div class="mb-2 mt-4">
                <a href="/stories" class="btn custom-readmore mt-4 mb-5 ">Още статии →</a>
            </div>

        </div>

    </div>

</main>

<?php
require_once __DIR__ . '/footer.php';
?>
