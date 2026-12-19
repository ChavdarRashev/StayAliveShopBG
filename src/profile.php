<?php

declare(strict_types=1);

// Bootstrap: session, DB connector, autoloader, error handling.
require_once __DIR__ . '/settings17/incl.php';

use Rashev\CommercePHP\Model\Customer;
use ZxcvbnPhp\Zxcvbn;

Customer::setConnection($DBconnector);

$customer = Customer::current();

if ($customer === null) {
    header('Location: /login');
    exit();
}

// ISO 3166-1 alpha-2 codes, English names, sorted alphabetically.
$countries = [
    'AU' => 'Австралия', 'AT' => 'Австрия', 'AZ' => 'Азербайджан', 'AL' => 'Албания',
    'DZ' => 'Алжир', 'AO' => 'Ангола', 'AD' => 'Андора', 'AG' => 'Антигуа и Барбуда',
    'AR' => 'Аржентина', 'AM' => 'Армения', 'AF' => 'Афганистан', 'BD' => 'Бангладеш',
    'BB' => 'Барбадос', 'BS' => 'Бахамски острови', 'BH' => 'Бахрейн', 'BY' => 'Беларус',
    'BE' => 'Белгия', 'BZ' => 'Белиз', 'BJ' => 'Бенин', 'BO' => 'Боливия',
    'BA' => 'Босна и Херцеговина', 'BW' => 'Ботсвана', 'BR' => 'Бразилия', 'BN' => 'Бруней Даруссалам',
    'BF' => 'Буркина Фасо', 'BI' => 'Бурунди', 'BT' => 'Бутан', 'BG' => 'България',
    'VU' => 'Вануату', 'VA' => 'Ватикан', 'VE' => 'Венецуела', 'VN' => 'Виетнам',
    'GA' => 'Габон', 'GM' => 'Гамбия', 'GH' => 'Гана', 'GY' => 'Гаяна',
    'GT' => 'Гватемала', 'GN' => 'Гвинея', 'GW' => 'Гвинея-Бисау', 'DE' => 'Германия',
    'GD' => 'Гренада', 'GE' => 'Грузия', 'GR' => 'Гърция', 'DK' => 'Дания',
    'DJ' => 'Джибути', 'DM' => 'Доминика', 'DO' => 'Доминиканска република', 'EG' => 'Египет',
    'EC' => 'Еквадор', 'GQ' => 'Екваториална Гвинея', 'ER' => 'Еритрея', 'SZ' => 'Есватини',
    'EE' => 'Естония', 'ET' => 'Етиопия', 'ZM' => 'Замбия', 'ZW' => 'Зимбабве',
    'IL' => 'Израел', 'IN' => 'Индия', 'ID' => 'Индонезия', 'IQ' => 'Ирак',
    'IR' => 'Иран', 'IE' => 'Ирландия', 'IS' => 'Исландия', 'ES' => 'Испания',
    'IT' => 'Италия', 'YE' => 'Йемен', 'JO' => 'Йордания', 'CV' => 'Кабо Верде',
    'KZ' => 'Казахстан', 'KH' => 'Камбоджа', 'CM' => 'Камерун', 'CA' => 'Канада',
    'QA' => 'Катар', 'KE' => 'Кения', 'CY' => 'Кипър', 'KG' => 'Киргизстан',
    'KI' => 'Кирибати', 'CN' => 'Китай', 'CO' => 'Колумбия', 'KM' => 'Коморски острови',
    'CG' => 'Конго (Бразавил)', 'CR' => 'Коста Рика', 'CU' => 'Куба', 'KW' => 'Кувейт',
    'LA' => 'Лаос', 'LV' => 'Латвия', 'LS' => 'Лесото', 'LR' => 'Либерия',
    'LY' => 'Либия', 'LB' => 'Ливан', 'LT' => 'Литва', 'LI' => 'Лихтенщайн',
    'LU' => 'Люксембург', 'MR' => 'Мавритания', 'MU' => 'Мавриций', 'MG' => 'Мадагаскар',
    'MW' => 'Малави', 'MY' => 'Малайзия', 'MV' => 'Малдиви', 'ML' => 'Мали',
    'MT' => 'Малта', 'MA' => 'Мароко', 'MH' => 'Маршалови острови', 'MX' => 'Мексико',
    'MM' => 'Мианмар (Бирма)', 'FM' => 'Микронезия', 'MZ' => 'Мозамбик', 'MD' => 'Молдова',
    'MC' => 'Монако', 'MN' => 'Монголия', 'NA' => 'Намибия', 'NR' => 'Науру',
    'NP' => 'Непал', 'NE' => 'Нигер', 'NG' => 'Нигерия', 'NL' => 'Нидерландия',
    'NI' => 'Никарагуа', 'NZ' => 'Нова Зеландия', 'NO' => 'Норвегия', 'AE' => 'Обединени арабски емирства',
    'GB' => 'Обединеното кралство', 'OM' => 'Оман', 'PK' => 'Пакистан', 'PW' => 'Палау',
    'PA' => 'Панама', 'PG' => 'Папуа-Нова Гвинея', 'PY' => 'Парагвай', 'PE' => 'Перу',
    'PL' => 'Полша', 'PT' => 'Португалия', 'RW' => 'Руанда', 'RO' => 'Румъния',
    'RU' => 'Русия', 'SV' => 'Салвадор', 'WS' => 'Самоа', 'SM' => 'Сан Марино',
    'SA' => 'Саудитска Арабия', 'MK' => 'Северна Македония', 'KN' => 'Сейнт Китс и Невис', 'LC' => 'Сейнт Лусия',
    'SC' => 'Сейшели', 'SN' => 'Сенегал', 'SL' => 'Сиера Леоне', 'SG' => 'Сингапур',
    'SY' => 'Сирия', 'SK' => 'Словакия', 'SI' => 'Словения', 'SB' => 'Соломонови острови',
    'SO' => 'Сомалия', 'SD' => 'Судан', 'SR' => 'Суринам', 'US' => 'Съединени щати',
    'RS' => 'Сърбия', 'TJ' => 'Таджикистан', 'TW' => 'Тайван', 'TH' => 'Тайланд',
    'TZ' => 'Танзания', 'TL' => 'Тимор Лесте', 'TG' => 'Того', 'TO' => 'Тонга',
    'TT' => 'Тринидад и Тобаго', 'TV' => 'Тувалу', 'TN' => 'Тунис', 'TM' => 'Туркменистан',
    'TR' => 'Турция', 'UG' => 'Уганда', 'UZ' => 'Узбекистан', 'UA' => 'Украйна',
    'HU' => 'Унгария', 'UY' => 'Уругвай', 'FJ' => 'Фиджи', 'PH' => 'Филипини',
    'FI' => 'Финландия', 'FR' => 'Франция', 'HT' => 'Хаити', 'HN' => 'Хондурас',
    'HK' => 'Хонконг, САР на Китай', 'HR' => 'Хърватия', 'CF' => 'Централноафриканска република', 'TD' => 'Чад',
    'ME' => 'Черна гора', 'CZ' => 'Чехия', 'CL' => 'Чили', 'CH' => 'Швейцария',
    'SE' => 'Швеция', 'LK' => 'Шри Ланка', 'SS' => 'Южен Судан', 'ZA' => 'Южна Африка',
    'KR' => 'Южна Корея', 'JM' => 'Ямайка', 'JP' => 'Япония',
];

$profileErrors = [];
$profileSuccess = false;
$passwordErrors = [];
$passwordSuccess = false;
$newsletterSuccess = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $profileErrors[] = 'Сесията ви изтече. Презаредете страницата и опитайте отново.';
    } else {
        $firstName = trim((string)($_POST['first_name'] ?? ''));
        $lastName = trim((string)($_POST['last_name'] ?? ''));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $country = trim((string)($_POST['country'] ?? ''));
        $displayName = trim((string)($_POST['display_name'] ?? ''));

        // Only accept a country code that's actually in our list.
        if ($country !== '' && !isset($countries[$country])) {
            $country = '';
        }

        $customer->updateProfile(
            $firstName !== '' ? $firstName : null,
            $lastName !== '' ? $lastName : null,
            $phone !== '' ? $phone : null,
            $country !== '' ? $country : null
        );

        if ($displayName !== '' && $displayName !== $customer->getDisplayName()) {
            try {
                $customer->changeDisplayName($displayName);
                $_SESSION['customer_display_name'] = $displayName;
            } catch (InvalidArgumentException | RuntimeException $e) {
                $profileErrors[] = $e->getMessage();
            }
        }

        if (empty($profileErrors)) {
            $profileSuccess = true;
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $passwordErrors[] = 'Сесията ви изтече. Презаредете страницата и опитайте отново.';
    } else {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $newPasswordConfirm = (string)($_POST['new_password_confirm'] ?? '');

        if (mb_strlen($newPassword) < 15) {
            $passwordErrors[] = 'Новата парола трябва да е поне 15 знака.';
        } elseif (mb_strlen($newPassword) > 128) {
            $passwordErrors[] = 'Новата парола може да е най-много 128 знака.';
        }

        if ($newPassword !== $newPasswordConfirm) {
            $passwordErrors[] = 'Новите пароли не съвпадат.';
        }

        if (empty($passwordErrors)) {
            $strength = (new Zxcvbn())->passwordStrength($newPassword, [$customer->getEmail()]);

            if ($strength['score'] < 2) {
                $passwordErrors[] = 'Тази парола се познава твърде лесно. Изберете по-силна.';
            }
        }

        if (empty($passwordErrors)) {
            try {
                $customer->changePassword($currentPassword, $newPassword);
                $passwordSuccess = true;
            } catch (InvalidArgumentException | RuntimeException $e) {
                $passwordErrors[] = $e->getMessage();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'newsletter') {
    if (csrf_verify($_POST['csrf_token'] ?? null)) {
        if (isset($_POST['newsletter_subscribed'])) {
            $customer->subscribeNewsletter();
        } else {
            $customer->unsubscribeNewsletter();
        }
        $newsletterSuccess = true;
    }
}

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$currentUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

$og_title       = 'My Profile - StayAliveShop';
$og_type        = 'website';
$og_url         = $currentUrl;
$og_img         = OG_IMAGE;
$og_description = 'Управление на данните в профила ви в StayAliveShop.';

header('Content-Type: text/html; charset=UTF-8');
require_once __DIR__ . '/header.php';
?>

<main role="main">

    <div class="container-xl item-main">

        <nav aria-label="breadcrumb" class="mb-3">
            <ol class="breadcrumb fs-md">
                <li class="breadcrumb-item"><a href="/">Начало</a></li>
                <li class="breadcrumb-item active" aria-current="page">Профил</li>
            </ol>
        </nav>

        <div class="row justify-content-center">
            <div class="col-12 col-md-10 col-lg-8 col-xl-6">

                <h1 class="h3 fw-semibold mb-4">Моят профил</h1>

                <div class="border rounded-3 p-3 p-md-4 mb-4">
                    <h2 class="h6 fw-semibold mb-3">Профил</h2>
                    <dl class="row mb-0 fs-md">
                        <dt class="col-5 col-sm-4 text-secondary fw-normal">Имейл</dt>
                        <dd class="col-7 col-sm-8">
                            <?= htmlspecialchars($customer->getEmail(), ENT_QUOTES, 'UTF-8') ?>
                            <?php if ($customer->isEmailVerified()): ?>
                                <span class="badge bg-success">Потвърден</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Непотвърден</span>
                            <?php endif; ?>
                        </dd>

                        <dt class="col-5 col-sm-4 text-secondary fw-normal">Регистриран на</dt>
                        <dd class="col-7 col-sm-8">
                            <?= $customer->getCreatedAt() !== null ? htmlspecialchars($customer->getCreatedAt()->format('d.m.Y'), ENT_QUOTES, 'UTF-8') : '—' ?>
                        </dd>

                        <dt class="col-5 col-sm-4 text-secondary fw-normal">Последен вход</dt>
                        <dd class="col-7 col-sm-8 mb-0">
                            <?php if ($customer->getLastLoginAt() !== null): ?>
                                <?= htmlspecialchars($customer->getLastLoginAt()->format('d.m.Y, H:i'), ENT_QUOTES, 'UTF-8') ?>
                                <?php if ($customer->getLastLoginIp() !== null): ?>
                                    <span class="text-secondary">(<?= htmlspecialchars($customer->getLastLoginIp(), ENT_QUOTES, 'UTF-8') ?>)</span>
                                <?php endif; ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </dd>
                    </dl>
                </div>

                <div class="border rounded-3 p-3 p-md-4 mb-4">
                    <h2 class="h6 fw-semibold mb-3">Лични данни</h2>

                    <?php if ($profileSuccess): ?>
                    <div class="alert alert-success" role="alert">Данните ви са обновени.</div>
                    <?php endif; ?>

                    <?php if (!empty($profileErrors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($profileErrors as $error): ?>
                            <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <form method="post" action="/profile">
                        <input type="hidden" name="form" value="profile">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="first_name" class="form-label">Име</label>
                                <input type="text" class="form-control" id="first_name" name="first_name"
                                       maxlength="100" value="<?= htmlspecialchars((string)$customer->getFirstName(), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="last_name" class="form-label">Фамилия</label>
                                <input type="text" class="form-control" id="last_name" name="last_name"
                                       maxlength="100" value="<?= htmlspecialchars((string)$customer->getLastName(), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="display_name" class="form-label">Публично име <span class="text-secondary fs-sm">(показва се при ревютата ви)</span></label>
                            <input type="text" class="form-control" id="display_name" name="display_name"
                                   maxlength="100" value="<?= htmlspecialchars($customer->getDisplayName(), ENT_QUOTES, 'UTF-8') ?>">
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="phone" class="form-label">Телефон</label>
                                <input type="tel" class="form-control" id="phone" name="phone"
                                       maxlength="40" value="<?= htmlspecialchars((string)$customer->getPhone(), ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="country" class="form-label">Държава</label>
                                <select class="form-select" id="country" name="country">
                                    <option value="">— Изберете —</option>
                                    <?php foreach ($countries as $code => $name): ?>
                                    <option value="<?= $code ?>" <?= $customer->getCountry() === $code ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-warning rounded-pill">Запази промените</button>
                    </form>
                </div>

                <div class="border rounded-3 p-3 p-md-4 mb-4">
                    <h2 class="h6 fw-semibold mb-3">Смяна на паролата</h2>

                    <?php if ($passwordSuccess): ?>
                    <div class="alert alert-success" role="alert">Паролата ви е сменена.</div>
                    <?php endif; ?>

                    <?php if (!empty($passwordErrors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($passwordErrors as $error): ?>
                            <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <form method="post" action="/profile">
                        <input type="hidden" name="form" value="password">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="mb-3">
                            <label for="current_password" class="form-label">Текуща парола</label>
                            <input type="password" class="form-control" id="current_password" name="current_password"
                                   required autocomplete="current-password">
                        </div>
                        <div class="mb-3">
                            <label for="new_password" class="form-label">Нова парола</label>
                            <input type="password" class="form-control" id="new_password" name="new_password"
                                   minlength="15" required autocomplete="new-password">
                        </div>
                        <div class="mb-3">
                            <label for="new_password_confirm" class="form-label">Повторете новата парола</label>
                            <input type="password" class="form-control" id="new_password_confirm" name="new_password_confirm"
                                   minlength="15" required autocomplete="new-password">
                        </div>

                        <button type="submit" class="btn btn-warning rounded-pill">Смени паролата</button>
                    </form>
                </div>

                <div class="border rounded-3 p-3 p-md-4 mb-4">
                    <h2 class="h6 fw-semibold mb-3">Бюлетин</h2>

                    <?php if ($newsletterSuccess): ?>
                    <div class="alert alert-success" role="alert">Изборът е запазен.</div>
                    <?php endif; ?>

                    <form method="post" action="/profile">
                        <input type="hidden" name="form" value="newsletter">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="newsletter_subscribed" name="newsletter_subscribed"
                                   <?= $customer->isNewsletterSubscribed() ? 'checked' : '' ?>>
                            <label class="form-check-label" for="newsletter_subscribed">
                                Искам да получавам оферти и новини
                            </label>
                        </div>

                        <button type="submit" class="btn btn-warning rounded-pill">Запази</button>
                    </form>
                </div>

            </div>
        </div>
    </div>

</main>

<?php
require_once __DIR__ . '/footer.php';
