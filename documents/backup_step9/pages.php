<?php
use Rashev\CommercePHP\Model\ShippingCountry_CC;

require_once __DIR__ . '/settings17/incl.php';

// $pageData is injected by the index.php router (result of getObjectPageBySlug_CC).
if (empty($pageData)) {
    header('Location: /');
    exit();
}

$scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

// Open Graph meta — header.php reads these variables
$og_title       = $pageData['title'];
$og_type        = 'website';
$og_url         = $currentUrl;
$og_description = $pageData['description'];

// Legal information: give points 7 (payment), 10 (withdrawal) and 12 (legal guarantee) an anchor, so /pravna-informatsiya#legal-guarantee opens
// the page scrolled to it (used by the "Legal warranty" tip on the item page).
$pageText = (string)$pageData['text'];
$pageText = preg_replace(
    '/<h2>(12\.\s)/',
    '<h2 id="legal-guarantee" style="scroll-margin-top:1rem">$1',
    $pageText,
    1
) ?? $pageText;
$pageText = preg_replace(
    '/<h2>(10\.\s)/',
    '<h2 id="right-of-withdrawal" style="scroll-margin-top:1rem">$1',
    $pageText,
    1
) ?? $pageText;
$pageText = preg_replace(
    '/<h2>(7\.\s)/',
    '<h2 id="payment-methods" style="scroll-margin-top:1rem">$1',
    $pageText,
    1
) ?? $pageText;

// The "How to Buy" text holds the marker [[SHIPPING_TABLE]]: it is replaced by the live delivery price list.
if (str_contains($pageText, '[[SHIPPING_TABLE]]')) {
    $shipRows = (new ShippingCountry_CC($DBconnector))->getAll_CC();
    $cents    = static fn (?string $amount): int => (int)round((float)$amount * 100);
    $money    = static fn (int $c): string => '€ ' . number_format($c / 100, 2, '.', '');
    $esc      = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

    // Countries with a price first, the cheapest delivery at the top (same price: by name);
    // the "coming soon" ones go last, by name
    $totalCents = static fn (array $r): int => $cents($r['shipping_price']) + $cents($r['additional_fee'])
        + $cents($r['export_customs_fee']);
    usort($shipRows, static function (array $a, array $b) use ($totalCents): int {
        $aOk = (int)$a['is_active'] === 1 && $a['shipping_price'] !== null;
        $bOk = (int)$b['is_active'] === 1 && $b['shipping_price'] !== null;
        return [!$aOk, $aOk ? $totalCents($a) : 0, $a['country_name_bg']]
            <=> [!$bOk, $bOk ? $totalCents($b) : 0, $b['country_name_bg']];
    });

    $tableHtml = '<div class="table-responsive border rounded my-3" style="max-height:26rem;overflow-y:auto">'
        . '<table class="table table-sm align-middle mb-0 fs-md">'
        . '<thead class="table-light" style="position:sticky;top:0"><tr><th>Държава</th><th>Цена на доставка</th>'
        . '<th>Срок на доставка</th><th>Безплатна доставка над</th></tr></thead><tbody>';

    foreach ($shipRows as $row) {
        $name = $esc((string)$row['country_name_bg']);
        if ((int)$row['is_active'] !== 1 || $row['shipping_price'] === null) {
            $tableHtml .= '<tr class="text-body-secondary" style="opacity:.45"><td>' . $name
                . '</td><td colspan="3"><em>Очаквайте скоро</em></td></tr>';
            continue;
        }
        $price = $cents($row['shipping_price']) + $cents($row['additional_fee']) + $cents($row['export_customs_fee']);
        $days  = $row['delivery_days'] !== null
            ? $esc((string)$row['delivery_days']) . ((string)$row['delivery_days'] === '1' ? ' работен ден' : ' работни дни')
            : '—';
        $free  = $row['free_shipping_threshold'] !== null ? $money($cents($row['free_shipping_threshold'])) : '—';
        $tableHtml .= '<tr><td>' . $name . '</td><td>' . $money($price) . '</td><td>' . $days . '</td><td>' . $free . '</td></tr>';
    }
    $tableHtml .= '</tbody></table></div>';

    $pageText = str_replace('[[SHIPPING_TABLE]]', $tableHtml, $pageText);
}

include __DIR__ . '/header.php';
?>

<div class="container-xl py-4 py-md-5">

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb fs-md">
            <li class="breadcrumb-item"><a href="/">Начало</a></li>
            <li class="breadcrumb-item active" aria-current="page">
                <?= htmlspecialchars($pageData['title'], ENT_QUOTES, 'UTF-8') ?>
            </li>
        </ol>
    </nav>

    <div class="row justify-content-center">

            <h1 class="mb-4" style="font-size: var(--font_size_header);">
                <?= htmlspecialchars($pageData['title'], ENT_QUOTES, 'UTF-8') ?>
            </h1>

            <div class="page-text-content lh-base">
                <?= $pageText ?>
            </div>

    </div>

</div>

<?php include __DIR__ . '/footer.php'; ?>
