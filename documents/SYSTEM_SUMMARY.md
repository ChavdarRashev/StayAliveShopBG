# SYSTEM SUMMARY — StayAliveShop.bg (Bulgarian site)

> Read this file before each task. Full technical documentation of the code:
> `D:\PhpstormProjects\StayAliveShop\documents\` (SYSTEM_SUMMARY.md, technical documentation.txt). Read only.

## Porting the English code to .bg (started 2026-12-14)

The .bg project had stayed at about 2026-04-29 (home, categories, product, stories, search).

| Step | Content | State |
|---|---|---|
| 1 | Base: `.gitignore`, `src/Vendor`, `src/settings17`, `CLAUDE.md` | done 2026-12-14, checked by the user |
| 2 | Data: `src/class/item.php` | done 2026-12-14, checked by the user |
| 3 | Look: header, footer, CSS, JS, pictures (keep the .bg logo; back up `header.php` and `main.css` first) | written 2026-12-15, waiting for the user's check |
| 4 | Home page and router | written 2026-12-15, waiting for the user's check |
| 5 | Lists: categories, brands, featured, new, pre-order, search | written 2026-12-15, waiting for the user's check |
| 6 | Product page | written 2026-12-15, waiting for the user's check |
| 7 | Static pages and stories (Bulgarian texts, incl. `kak-da-kupya`) | written 2026-12-15, waiting for the user's check |
| 8 | Customers: registration, login, password, profile, addresses | written 2026-12-15, waiting for the user's check |
| 9 | Cart and checkout | |
| 10 | Payment, orders, e-mails | |
| 11 | Wishlist, reviews, support | |
| 12 | Final check and documentation | |

### Step 1 — what was done
- `.gitignore` as in the English project.
- `src/Vendor`: 71 new files (Mail, Payment, commerce-php, support-desk-php, zxcvbn-php, PHPMailer). Not copied on purpose: `Rashev/Migration`, `.idea`, `database/*.sql`, README, composer.json.
- `src/settings17/bootstrap.php`, `incl.php`: the English versions.
- `src/settings17/incfp.php`: added `SITE_BASE_URL`, loading of `mail_config.php` / `stripe_config.php` / `order_config.php`, Turnstile keys; `OG_URL` corrected.

### Step 2 — what was done
- `src/class/item.php` is now identical to the English one (the old .bg copy had nothing Bulgarian of its own).
- `src/category.php`: the two multi-filter calls pass `filterContext:` by name (the new signatures have more parameters before it).
- Compared 12 live addresses before and after: same codes, product counts and links.

### Found in step 2, to fix in step 4 (router) — it was like this before the port
The shared code recognises the price and shop filters by their **English slugs**, but the .bg slugs are Bulgarian:
- `/nozhove/cena/100-200` shows no products: `index.php` checks `slug === 'price'`.
- `/nozhove/izbor/...` with a panel filter on top ignores the shop filter: `buildMultiFilterWhere_CC` checks `best-sellers` / `featured` / `new-arrivals` against the slug. (The router already accepts `izbor`.)
- Fix in .bg: compare the stable `code` of the group and value, not the slug.
- Also: hard-coded `/knives/...` links on the home page give 404 (the category is `/nozhove`).

## Decisions and open points
- Secret config files (`mail_config.php`, `support_config.php`, `order_config.php`, `stripe_config.php`) are not created yet. `SUPPORT_TOKEN_SECRET` must be identical on .eu and .bg.
- WMS: proposed to keep only the English one (shared database); then `ORDER_LINK_SECRET` must be the same on .bg as on .eu. Not confirmed yet.
- Payment on .bg (Stripe only, or also cash on delivery): to decide before step 9. BORICA is not built in either project.
- Cloudflare Turnstile: allow `stayaliveshop.bg` in the widget settings (needed from step 8).
- Cron jobs run on one server only (shared database).

## Step 3 — what was done
- `header.php`, `footer.php`: the English versions with Bulgarian texts; the .bg logo kept. `css/main.css`: English, only `.logo` width 280px.
- Added `cart_helpers_CC.php` (header cart counter) and 4 pictures; `OG_TITLE` / `OG_DESCRIPTION` in Bulgarian.
- Old versions of the three files: `documents/backup_step3/`.
- Temporary differences: "Контакти" points to `/kontakti` (change to `/support.php` in step 11); login/registration/account menu work from step 8, `/cart` from step 9.

### Step 3 — incident 2026-12-15
- The new `header.php` gave 500 on the live site: `Call to undefined function cart_summary_CC()`. The local `cart_helpers_CC.php` is identical to the English one, so the copy on the server is probably empty or partial (auto-upload).
- `header.php` was restored from `documents/backup_step3/`; 12 test addresses answer as before. `footer.php`, `main.css`, `incfp.php`, pictures and the helper are the new versions.
- Before uploading the new header again: confirm that `cart_helpers_CC.php` on the server is 6124 bytes.
- 2026-12-15: tested on the server under a temporary name (OK), then published; the 12 test addresses answer as before. To delete on the server by hand: `zz_probe_8f3k.php`, `zz_header_test_8f3k.php`.
- Lesson: the auto-upload can be minutes late. Before uploading a file, confirm that the files it depends on are on the server.

## Step 4 — home page and router (written 2026-12-15, waiting for the user's check)
- New `incl-add-to-basket.php`; `index.php` = English router and home page with the Bulgarian texts and the two Bulgarian editorial blocks of the old page. Old versions of `index.php`, `header.php`, `class/item.php` are in `documents/backup_step4/`.
- Fixed: price filter is recognised by the group `code` (the .bg slug is `cena`); the shop choice (`nai-prodavani`, `preporychani`, `novi-artikuli`) is kept together with price/brand filters; the header promo links and the old `list.php` links point to existing pages.
- TEMPORARY in `index.php`: `$_pageFiles` answers 404 for pages not ported yet (switches off when the file exists).
- Step 5 must bring back in `index.php` the two-segment route for a filter group without values (mode `group`).
- Step 9 is needed before the basket buttons work.
- To delete on the server by hand: `zz_home_test.php` (it only answers 404).

## Step 5 — list pages (written 2026-12-15, waiting for the user's check)
- New `brand.php`, `preorder.php`; `category.php`, `newarrivals.php`, `bestsellers.php`, `featured.php` = English versions with Bulgarian texts (the knife filter panel now has origin, blade, overall length and weight, and is open by default, as on .eu).
- `index.php`: the route for a filter group without values is back. Several clothing groups are empty on both sites (data, not code).
- Old versions are in `documents/backup_step5/`.
- To delete on the server by hand: `zz_*.php` (they only answer 404).

## Step 6 — product page (written 2026-12-15, waiting for the user's check)
- `item.php` = English version with Bulgarian texts (models/sizes, real reviews, delivery, information blocks). Also fixed here: the "Latest from <brand>" picture link lacked the category. Old page: `documents/backup_step6/item.php`.
- Return period shown: 14 days, as on .eu (approved by the user).
- Sizes picker not tested (no product with sizes and a Latin address found).
- Fixed 2026-12-15 (approved by the user): (1) `Vendor/Rashev/Database/DatabaseConnector.php` now connects with utf8mb4 (before: utf8, product addresses with Cyrillic gave 500); (2) `getKnifeDetails_CC` shows steel and country in the site language. Both apply to .eu code too if the files are ever copied back. Originals: `documents/backup_step6/`.
- To delete on the server by hand: `zz_item_new.php`, `zz_item_test.php`.

## Step 7 — static pages and stories (written 2026-12-15, waiting for the user's check)
- `pages.php` = English version in Bulgarian (live shipping table for the marker [[SHIPPING_TABLE]], legal anchors). `story-list.php` and the warning block `incl-warning.php` (was in English) are now in Bulgarian. Originals: `documents/backup_step7/`.
- Content, to be edited in the database: `/kontakti` and `/usloviya-za-polzvane-na-sayta` give 404; `/kak-da-kupya` still shows prices in лв. and has no [[SHIPPING_TABLE]] marker; legal anchors need numbered H2 headings (7., 10., 12.).
- To delete on the server by hand: `zz_pages.php`, `zz_page_test.php`.

## Step 8 — customers (written 2026-12-15, waiting for the user's check)
- New: `login_ajax.php`, `login.php`, `logout.php`, `register.php`, `verify-email.php`, `forgot-password.php`, `reset-password.php`, `profile.php`, `addresses.php` = English versions with Bulgarian texts and e-mails; country names in the profile generated in Bulgarian. `Customer.php`: visitor messages translated (original in `documents/backup_step8/`).
- `settings17/mail_config.php` copied from .eu (git-ignored): e-mails from .bg are sent with the .eu sender address until the user changes it.
- Accounts are shared by .eu and .bg (one database).
- Not tested by Claude: a real registration, verification and password reset (Turnstile + e-mail); stayaliveshop.bg must be allowed for the Turnstile key in Cloudflare.

## 2026-12-15 — stable sort in paged lists (approved by the user, done in .bg and .eu)
- `class/item.php`: `getItemsByPriceRange_CC`, `getAllFeaturedItems_CC`, `getSpecialItem_CC` now add `im.id DESC` as second sort key (equal values were reshuffled on every load).
- `settings17/incfp.php` is no longer tracked by git (old commits still contain it).

## Step 9 — basket and checkout, cash on delivery (written 2026-12-15, waiting for the user's check)
- `settings17/shipping_config.php` (new): `SHIPPING_PRICE_EUR` 3.00, `FREE_SHIPPING_FROM_EUR` 60.00 (60.00 is already free), `ORDER_CUTOFF_HOUR` 17. Basket, checkout, product page and "how to buy" read these, never the shipping tables of the database.
- New: `cart.php`, `cart_ajax.php`, `checkout.php` (Bulgaria only, cash on delivery; card shown as "soon", disabled), `order-result.php`, `order_mail_CC.php`. No Stripe in .bg (code and `Vendor/Rashev/Payment/` removed).
- `OrderCheckout_CC::confirmCod_CC()`: records the order (status `pending`, unpaid) and empties the basket lines. **The stock is not changed.**
- `settings17/order_config.php` and `support_config.php` copied from .eu (git-ignored).
- Tested: add to basket, basket, checkout page, refusal without the robot check, empty basket. NOT tested: a real order, the order page and the two e-mails.
- **Point 11, needed before .bg takes real orders (change in the .eu project, needs its own approval):** when a cash on delivery order is marked as shipped in the WMS, take the stock once (not for pre-orders), and send the "shipped" e-mail in Bulgarian for `site_code = 'bg'`.
- `/kak-da-kupya`: the database text has no [[SHIPPING_TABLE]] marker and shows old prices in лв. — the text must be edited.
- To delete on the server by hand: `Vendor/Rashev/Payment/`.

## 2026-12-15 — cart merge at login (fixed in .bg and .eu, waiting for the user's test)
- Bug: when the customer already had a cart, `Cart_CC::attachToCustomer_CC` failed with MySQL error 1052 (`cart_items.quantity` ambiguous) and silently rolled back; the guest lines stayed in the guest cart. Fixed with a derived table with other column names. The temporary diagnostic is removed.

## Step 10 — "My Orders" (written 2026-12-16, waiting for the user's check)
- New `orders.php`: the orders of the customer from BOTH sites (the user's choice: .bg and .eu each list all orders); each opens on the site where it was placed. `order_public_url_CC()` takes an optional site code.
- Payment and the order e-mails were done in step 9 and point 11.

## Step 11, part "reviews" (written 2026-12-17, checked and working)
- Decision of the user: a review written on one site is shown on both, translated automatically. Ratings are shared. The text is translated once, when an administrator approves it in the .eu WMS (OpenAI); details in the .eu `SYSTEM_SUMMARY.md`, section 22.9.
- .bg changes: `Vendor/Rashev/commerce-php/src/Model/Review.php` (new translation columns, "verified purchase" = shipped or paid order; messages in Bulgarian), new `review_save.php` and `review_name_check.php` (before this the review form had nothing to post to), `item.php` (shows `text_bg`, note "Преведено автоматично от ...", link "Покажи оригинала").
- The WMS setting "Ревю на стоките само купувачи" works as before and is shared by both sites.
- Backup of the old `Review.php`: `documents/backup_reviews/`. The .bg project has no `schema.sql` (it is only in .eu).

## Step 11, part "wishlist" (written 2026-12-17, waiting for the user's check)
- New `wishlist.php` (route `/wishlist`, menu "Любими") and `wishlist_ajax.php` (button "Добави в любими" on the product page): copies of the .eu files with Bulgarian texts. Before this both addresses answered 404.
- The list is one per customer and is SHARED by both sites (shared customers and products); names and links are shown in the language of the site. A product hidden or inactive on this site shows "Не е наличен".
- `item.php`: "View My Wishlist" -> "Виж любимите". `Wishlist_CC` and the tables were already identical/shared, nothing changed there.

## Step 11, part "support" (written 2026-12-17, waiting for the user's check)
- New in .bg (copies of the .eu files with Bulgarian texts): `support.php`, `support_ticket.php`, `my_tickets.php` (route `/my-tickets`, before this 404), `support_attachment.php`, `support_attach_field.php`, `support_init.php`, `js/support-upload.js`, `js/image-compression.js` (unchanged). The package `support-desk-php` was already identical in both projects.
- Bulgarian texts for the file upload script come from `support_upload_texts_script_CC()` in `support_init.php` (the script reads `window.SUPPORT_UPLOAD_TEXTS`, the WMS uses the same way). Times in the ticket pages are shown in Europe/Sofia (the .eu pages show UTC).
- Package copy in .bg only: the messages shown to the customer (`Ticket.php`, `AttachmentProcessor_CC.php`, `Attachment_CC.php`) are in Bulgarian; the WMS uses the English copy. If the package is changed in .eu, the .bg copy must be changed too.
- Customer e-mails already come in Bulgarian from `TicketNotifier_CC` by the ticket's `lang` (`bg`); the notices to the administrators are in English and the WMS link points to .eu.
- Every link `/kontakti` (header, footer, two in `item.php`) now points to `/support.php`; `/kontakti` is not used anymore (404).
- Server settings needed on the .bg server for attachments: PHP `upload_max_filesize` 20M, `post_max_size` ~110M, `max_file_uploads` >= 5, nginx `client_max_body_size` ~110m, GD/Imagick for photos.
