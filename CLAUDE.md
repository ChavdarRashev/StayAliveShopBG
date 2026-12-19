# Project Rules

## The project
- StayAliveShop.bg is the **Bulgarian** online store for knives, axes, machetes and related products, for the Bulgarian market.
- It has a sister project, the international English store StayAliveShop.eu (`D:\PhpstormProjects\StayAliveShop`). Same design and same PHP code, separate projects.
- The English project is ahead. Its code is being ported here step by step. It is **read only** from this work: never change files there.
- **All texts the visitor or customer sees are in Bulgarian** (pages, forms, error messages, JavaScript messages, e-mails).
- **One shared database** `stayaliveshopint` for both sites. The language is selected by `SITE_LANG = 'bg'` (`settings17/incfp.php`). A schema change affects both sites.

## Porting rules
- Work in steps. Before a step, show the plan file by file and wait for approval. The user verifies each step before the next one.
- PhpStorm uploads every change under `src/` to the live server at once. Order the changes so the site does not break in between.
- Keep what is specific to this site: the Bulgarian texts and the .bg logo.
- Progress is written in `documents/SYSTEM_SUMMARY.md`. Read it before each task. The full technical documentation is in the `documents` folder of the English project.
- Never `git commit` or `git push`: the user does it.

## Code
- PHP 8.3, MySQL, PSR-12, comments in English.
- PDO only, always prepared statements.
- Bootstrap 5.3, mobile first.
- **No Composer.** All classes are loaded by the `spl_autoload_register()` map in `settings17/bootstrap.php`. A new library is copied into `src/Vendor/` and gets one line in `$autoloadMap`.
- Every page starts with `require_once __DIR__ . '/settings17/incl.php';` and includes `header.php` and `footer.php`.
- Page content is inside `<main role="main">`, wrapped in `<div class="container-xl item-main">`, and starts with the breadcrumb (`Начало` first, the current page last and active).
- `incl-warning.php` is only for product and category pages, not for utility pages (registration, login, cart, checkout, account).
- JavaScript of a page goes in `$include_footer_js = <<<'JS' ... JS;`.
- Page model: `src/item.php`. HTML model: `src/index1.html`.
- New classes and methods written by Claude Code end with `_CC`.
- OOP: constructor with `private readonly PDO`; loading methods fill `$this` and return bool; a `requireLoaded()` guard; no static factories without asking; KISS and DRY.
- The administrative part (`WMS`) is in the English project.
