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
                        if ($filterGroup['slug'] === 'price') {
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
$og_title       = 'StayAliveShop - Online Survivor Shop';
$og_type        = 'website';
$og_url         = 'https://stayaliveshop.eu/';
$og_img         = 'https://stayaliveshop.eu/img/logo.png';
$og_description = 'StayAliveShop - knives, axes, machetes, survival tools, camping gear and EDC essentials.';

// Load data from DB
$item = new Item($DBconnector);

$featuredItems   = $item->getSpecialItem_CC(4);
$newItems        = $item->getNewItem_CC(6);
$bestsellerItems = $item->getBestsellersItem_CC(6);

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div id="row3">

        <div id="carouselExampleIndicators" class="carousel slide" data-bs-ride="carousel">
            <div class="carousel-indicators">
                <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="0" class="active" aria-current="true" aria-label="Slide 1"></button>
                <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="1" aria-label="Slide 2"></button>
                <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="2" aria-label="Slide 3"></button>
                <button type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide-to="3" aria-label="Slide 4"></button>
            </div>
            <div class="carousel-inner">
                <div class="carousel-item active">
                    <div class="img-wrapper">
                        <img src="pictures/pic6.webp" class="d-block w-100 centered-image" alt="..." >
                        <div class="carousel-caption d-none d-md-block">
                            <h5>Benchmade 15080-2 </h5>
                            <p>Benchmade Hunt 15080-2 Crooked River CPM-S30V  knife for 320 euro.</p>
                        </div>
                    </div>
                </div>
                <div class="carousel-item image-container">
                    <div class="img-wrapper">
                        <img src="pictures/kk.jpg" class="d-block w-100 centered-image" alt="...">
                        <div class="carousel-caption d-none d-md-block">
                            <h5>KA-BAR Jarosz Folder</h5>
                            <p>KA-BAR Jarosz Folder Tanto 7506 for 65 euro.</p>
                        </div>
                    </div>
                </div>
                <div class="carousel-item image-container">
                    <div class="img-wrapper">
                        <img src="pictures/bens.jpg" class="d-block w-100 centered-image" alt="...">
                    </div>
                </div>
                <div class="carousel-item image-container">
                    <div class="img-wrapper">
                        <img src="pictures/pic5.webp" class="d-block w-100 centered-image" alt="...">
                        <div class="carousel-caption d-none d-md-block">
                            <h5>Spyderco Sage 3 </h5>
                            <p>Spyderco Sage 3 Bolt Action Carbon Fiber for 229.99 euro.</p>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Previous button -->
            <button class="carousel-control-prev" type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide="prev">
                <span class="custom-arrow">&#x276E;</span>
                <span class="visually-hidden">Previous</span>  <!-- These <span> elements are included for accessibility reasons — specifically to help screen readers (used by visually impaired users) -->
            </button>

            <!-- Next button -->
            <button class="carousel-control-next" type="button" data-bs-target="#carouselExampleIndicators" data-bs-slide="next">
                <span class="custom-arrow">&#x276F;</span>
                <span class="visually-hidden">Next</span>
            </button>
        </div>


    </div>

    <!-- ===== Featured Products + Preorder ===== -->
    <div class="container-xl">
        <div class="row">

            <!-- COL LEFT: Featured Products (8 columns) -->
            <div class="col-xl-8">
                <h1>Featured Products</h1>
                <div class="row g-4">

                    <?php foreach ($featuredItems as $fp): ?>
                        <?php
                        $fpName  = htmlspecialchars($fp['name'], ENT_QUOTES, 'UTF-8');
                        $fpBrand = htmlspecialchars($fp['brand'], ENT_QUOTES, 'UTF-8');
                        $fpUrl   = htmlspecialchars('/' . rawurlencode($fp['category_name']) . '/' . $fp['url'], ENT_QUOTES, 'UTF-8');
                        $fpPrice = number_format($fp['price'], 2);
                        $fpPic   = htmlspecialchars("/items_pic/{$fp['id']}/{$fp['pic']}", ENT_QUOTES, 'UTF-8');
                        ?>
                        <div class="col-md-6 d-flex">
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
                                            <div class="mb-2">by <span class="company-name-link"><?= $fpBrand ?></span></div>
                                            <?php if ($fp['ready'] > 0): ?>
                                                <div class="text-success mb-1">In Stock</div>
                                            <?php else: ?>
                                                <div class="text-danger mb-1">Not Available</div>
                                            <?php endif; ?>
                                            <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">€ <?= $fpPrice ?></div>
                                        </div>
                                        <div>
                                            <?php if ($fp['ready'] > 0): ?>
                                                <button class="btn btn-warning rounded-pill text-nowrap item-button" title="Add to basket">
                                                    Add to basket
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                </div>

                <div class="row mb-2 mt-4">
                    <a href="/featured" class="preorder-more-link">More Features Items</a>
                </div>

            </div>

            <!-- COL RIGHT: Preorder Available (4 columns) — static data -->
            <div class="col-xl-4 d-flex flex-column">
                <h1>Preorder Available</h1>
                <div class="preorder rounded-3 p-2 h-100 d-flex flex-column">

                    <div class="p-2 d-flex flex-column w-100">
                        <div class="text-start mb-2">
                            <div class="fw-bold">
                                <a href="Kershaw-6106-Bel-Air-DuraLock-CPM-MagnaCut-Working-Stonewashed-Clip-Point-Blade-Green-Canvas-Micarta" class="item-name-link">Kershaw 6106 Bel Air DuraLock CPM-MagnaCut Working Stonewashed Clip Point Blade Green Canvas Micarta</a>
                            </div>
                            <div class="text-success my-1 preorder-text">Available on November 1</div>
                        </div>
                        <div class="d-flex align-items-start flex-grow-1">
                            <a href="Kershaw-6106-Bel-Air-DuraLock-CPM-MagnaCut-Working-Stonewashed-Clip-Point-Blade-Green-Canvas-Micarta">
                                <img src="/items_pic/3807/kershaw-Bel-Air-DuraLock-6106_m.jpg" class="border img-fluid pic-item-featured" alt="Kershaw 6106 Bel Air DuraLock">
                            </a>
                            <div class="justify-content-between ms-3 d-flex flex-column h-100 flex-grow-1">
                                <div class="mb-auto">
                                    <div class="mb-2">by <span class="company-name-link">Kershaw</span></div>
                                    <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">€ 212.34</div>
                                </div>
                                <div>
                                    <button class="btn btn-warning rounded-pill text-nowrap item-button" title="Add to basket">
                                        Add to basket
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-2 d-flex flex-column w-100 mt-5">
                        <div class="fw-bold text-start mb-2">
                            <a href="KELLY-KETTLE-Ultimate-Scout-Kit" class="item-name-link">KELLY KETTLE Ultimate Scout Kit.</a>
                        </div>
                        <div class="text-success mb-2 preorder-text">Available on December 25</div>
                        <div class="d-flex align-items-start flex-grow-1">
                            <a href="KELLY-KETTLE-Ultimate-Scout-Kit">
                                <img src="/items_pic/2372/SKM.jpg" class="border img-fluid pic-item-featured" alt="KELLY KETTLE Ultimate Scout Kit">
                            </a>
                            <div class="justify-content-between ms-3 d-flex flex-column h-100 flex-grow-1">
                                <div>
                                    <div class="mb-2">by <span class="company-name-link">Kelly Kettle</span></div>
                                    <div class="price-main-page rounded-1 px-2 py-1 d-inline-block mb-4">€ 123.00</div>
                                </div>
                                <div class="mb-auto">
                                    <button class="btn btn-warning rounded-pill text-nowrap item-button" title="Add to basket">
                                        Add to basket
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="text-end mt-auto me-2 mb-2">
                        <a class="preorder-more-link" href="/preorder">More items comming soon</a>
                    </div>

                </div>
            </div>

        </div>
    </div>


    <!-- ===== Two news/info blocks — static ===== -->
    <div class="container-xl mt-5">
        <div class="row">

            <div class="col-xl-6 d-flex">
                <div class="news-block p-3 flex-fill rounded-3">
                    <img src="/pictures/cold-steel-logo.webp" class="img-fluid float-start me-4 mb-3" alt="Cold Steel logo">
                    <p><strong>StayAliveShop</strong> is a leading European online retailer for survival gear, camping equipment, EDC tools, and self-defense essentials. With 20+ years of experience, we offer a curated selection of trusted brands for professionals and outdoor enthusiasts alike.</p>
                    <p>One of our top partners is <strong>Cold Steel</strong> — a legendary American brand known for innovation in knife design and locking systems. Since 1980, Cold Steel has set the standard for toughness, sharpness, and reliability.</p>
                    <p>We're excited to present their <strong>2025 knife lineup</strong>, including standout models like the <strong>Recon 1 XL</strong>, <strong>Colossus</strong>, and a new edition of the iconic <strong>Espada</strong>. Made with premium steels like <strong>CTS-XHP</strong> and <strong>S35VN</strong> and backed by the industry-leading <strong>Tri-Ad Lock</strong>, these blades deliver serious strength and sleek craftsmanship.</p>
                    <p>As one fan put it: <em>"Super hyped for the return of some knives I missed out on!"</em> The excitement is real — and the quality speaks for itself.</p>
                    <p><a href="list.php?id=5" class="btn btn-outline-primary mt-2 news-button-default">Explore the new Cold Steel collection</a></p>
                </div>
            </div>

            <div class="col-xl-6 d-flex">
                <div class="news-block p-3 flex-fill rounded-3">
                    <figure class="float-start me-4 mb-3 border" style="max-width: 220px;">
                        <img src="/items_pic/98/osnowna.jpg" class="img-fluid" alt="Signaling tools image">
                        <figcaption class="text-muted small m-1">Sea and snow due marker</figcaption>
                    </figure>
                    <p>When you're lost, injured, or in distress, visibility is vital.
                        <strong>Signaling isn't just a survival extra — it's a lifeline.</strong> In the wilderness or an emergency, it can mean the difference between rescue and tragedy.
                    </p>
                    <p>There are several key types of signaling tools:</p>
                    <ul class="list-unstyled">
                        <li><strong>Visual:</strong> strobe lights, mirrors, glow sticks, and high-visibility flags catch the eye, even in low light.</li>
                        <li><strong>Audible:</strong> whistles, air horns, and sirens cut through distance and noise.</li>
                        <li><strong>Electronic:</strong> PLBs and laser distress lights are essential in modern survival.</li>
                    </ul>
                    <p><strong>StayAliveShop</strong> offers a full range of reliable signaling gear — from compact EDC tools to professional-grade devices. Whatever your mission, we've got what you need to be seen and heard.</p>
                    <p><em>Don't take chances. Add signaling tools to your survival kit — because being found starts with being seen.</em></p>
                    <p>
                        <a href="list.php?id=44" class="btn btn-outline-danger mt-2 news-button-signal">
                            Explore Our Signaling Collection
                        </a>
                    </p>
                </div>
            </div>

        </div>
    </div>


    <!-- ===== New Arrivals ===== -->
    <div class="container-xl mt-5 row3">
        <div class="row g-3">

            <h1>New Arrivals</h1>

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
                            <p><?= $niName ?> <span class="badge bg-success">New</span></p>
                            <p><span>by <?= $niBrand ?></span></p>
                        </div>
                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block price-second rounded-1">€ <?= $niPrice ?></div>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
        <div class="row mb-2 mt-4">
            <a href="/newarrivals" class="preorder-more-link">More New Arrivals</a>
        </div>
    </div>


    <!-- ===== Best Sellers ===== -->
    <div class="container-xl mt-5 row3">
        <div class="row g-3">

            <h1>Best Sellers</h1>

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
                            <p><?= $bsName ?> <span class="badge bg-primary">Best Seller</span></p>
                            <p><span>by <?= $bsBrand ?></span></p>
                        </div>
                        <div class="price-main-page rounded-1 px-2 py-1 d-inline-block price-second rounded-1">€ <?= $bsPrice ?></div>
                    </div>
                </div>
            <?php endforeach; ?>

        </div>
        <div class="row mb-2 mt-4">
            <a href="/bestsellers" class="preorder-more-link">More Best Sellers</a>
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
                            <h5 class="card-title">CASSTRÖM – Nordic survival path</h5>
                            <p class="card-text flex-grow-1">
                                Casström crafts high-quality Swedish knives with birch handles and durable blades built for bushcraft and survival. Based in Lapland, they combine traditional design with modern, eco-friendly production.
                            </p>
                            <div class="mt-auto">
                                <a href="/stories/casstrom-skandinavskiyat-pat-v-otselyavaneto-ili-bushkraft-po-laplandski" class="btn custom-readmore mt-2 w-100">Read more</a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Story: Extractor pump -->
                <div class="col-12 col-md-4">
                    <div class="card h-100 p-3 d-flex flex-column down-story-block">
                        <h5 class="card-title">Extractor pump poison kit</h5>
                        <div class="clearfix">
                            <img src="/images/files/04.JPG"
                                 alt="Extractor pump kit"
                                 class="img-fluid float-start me-3 mb-2"
                                 style="width: 150px; border: 1px solid #ccc; padding: 2px;">
                            <p class="card-text">
                                This compact extractor pump generates 750 mbar suction to remove venom from bites and stings safely—no knife needed.
                                Lightweight and essential for first-aid survival kits. Compact enough to fit in any survival or hiking kit.
                                Its simple design allows single-hand operation in emergencies. A must-have for campers and outdoor explorers.
                            </p>
                        </div>
                        <div class="mt-auto">
                            <a href="stories/ekstraktor-pompa-za-izsmukvane-na-otrova-komplekt-za-izvlichane-na-otrova" class="btn custom-readmore mt-2 w-100">Read more</a>
                        </div>
                    </div>
                </div>

                <!-- Story: Mini Water Filter -->
                <div class="col-12 col-md-4">
                    <div class="card h-100 p-3 d-flex flex-column down-story-block">
                        <h5 class="card-title">Mini Water Filter system</h5>
                        <div class="clearfix">
                            <img src="/pictures/story64.webp"
                                 alt="Mini Water Filter"
                                 class="img-fluid float-start me-3 mb-2"
                                 style="width: 150px; border: 1px solid #ccc; padding: 2px;">
                            <p class="card-text">
                                The Mini Water Filter uses FDA-approved hollow-fiber membranes to remove 99.9999% of bacteria and parasitic cysts, processing up to 5000 L—perfect for camping and survival. Its simple design allows single-hand operation in emergencies.
                            </p>
                        </div>
                        <div class="mt-auto">
                            <a href="/stories/mini-sistema-za-filtrirane-na-voda-mini-water-filter" class="btn custom-readmore mt-2 w-100">Read more</a>
                        </div>
                    </div>
                </div>

            </div>

            <div class="mb-2 mt-4">
                <a href="/stories" class="btn custom-readmore mt-4 mb-5 ">More Stories  →</a>
            </div>

        </div>

    </div>

</main>

<?php
require_once __DIR__ . '/footer.php';
?>
