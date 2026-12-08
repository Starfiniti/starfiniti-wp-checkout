# Starfiniti Checkout: working rules

Read this before changing anything.

## What this plugin is

A small WooCommerce plugin that gives a store a one-step checkout page. It replaces the FunnelKit checkout on Starfiniti client stores. It is the checkout page only. The side cart lives in Starfiniti Cart.

## The one rule: it must not break a checkout

Two things broke checkouts on our stores before, and this plugin exists because of them. A custom checkout that reached into the WooCommerce checkout block with JavaScript stopped taking orders after a WooCommerce update. A third-party checkout plugin stopped working when its license check and its own update failed. So:

1. The form is the classic WooCommerce checkout, printed by `[woocommerce_checkout]`. WooCommerce draws the fields, the order summary and the payment methods from its own templates and refreshes them with its own script.
2. No WooCommerce template is copied. The checkout block is never touched. Layout is CSS and the hooks and filters WooCommerce documents for the classic checkout; fields are added and ordered through `woocommerce_checkout_fields`. On the page of this plugin WooCommerce draws the checkout from the templates it ships, also where a theme or a page builder replaced them (`Page::own_template_of_woocommerce`): the stylesheet is written for that markup and for no other. One exception, on purpose (decided 5. 12. 2026: delivery is a step of its own): the ways of delivery are printed by `Delivery` as tiles in the form, with the radio buttons exactly as WooCommerce prints them (name `shipping_method[i]`, `data-index`, class `shipping_method`, value), and inside the order summary only `cart/cart-shipping.php` is replaced by `templates/shipping-total.php`, one row with the price. The step comes back with every refresh as the fragment `.sfco-delivery`.
3. The checkout works without the JavaScript of this plugin. The script opens the company fields, folds the summary on a phone and applies a code from the coupon field of the summary. A field WooCommerce asks for is never hidden: the company fields are asked for by the server only when their checkbox is ticked, the folded summary hides only the list of the order and the coupon field, and an error of WooCommerce opens the field it names (another checkout of ours lost orders to required fields out of sight and errors that did not say which field). It sets the class that lets the stylesheet hide and fold as its last statement; the coupon field shows only once the script set `sfco-coupon-ready`, else the coupon form of WooCommerce stays.
4. Switched off, the store sells through its own checkout page. The same when the plugin is deactivated, when `SFCO_DISABLE` is set, and after three caught errors within an hour (`Guard`).
5. Every hook callback runs through `Guard::call()`. An error is caught, written down, and the hook answers as if the plugin were not installed.
6. No license, no account, no call home. The only outside request is the update check against the GitHub releases of this repository.
7. A release goes out only after CI placed real test orders on the oldest supported, the current and the upcoming WooCommerce. A weekly run against the upcoming WooCommerce warns before the stores update.

A change that cannot keep these rules does not go in.

## Keep it small

- No external services, no custom database tables, no build step. Plain PHP, plain JavaScript, plain CSS.
- No page builder inside the plugin, no multi-step flow (the three steps are one page), no funnels, no analytics.
- A feature goes in only when a real store needs it. The inventory of what the stores use is in the plan.

## How it works

1. `Mode` decides per request whether this checkout is in use: `off`, `preview` (only for a browser that opened `?sfco_preview=1`) or `on`.
2. `Page` hands WordPress `templates/checkout.php` for the checkout page, the "order received" page and the "pay for order" page. The template prints a header, `[woocommerce_checkout]` and a foot, with `wp_head()` and `wp_footer()`, so the scripts of WooCommerce and of the payment plugins load as on any page.
3. `Layout` orders the form in three numbered steps: "Contact" over the e-mail address (priority 4), the delivery step right after it (a row of the billing fields with `data-priority` 5, so the address script of WooCommerce keeps it in place), and "Payment": the payment leaves the order box through the WooCommerce actions and follows it in the form. `Delivery` prints the delivery step and the free-delivery bar. `Summary` adds the heading of the summary, a picture and the saving to each product (only while WooCommerce draws the summary on this page) and the coupon field.
4. `assets/checkout.css` lays the markup out: one column on a narrow screen with the summary first and folded; from 1000 pixels the form on the left two thirds (at most 760 pixels wide), the summary on a panel over the right third (at least 380 pixels), sticky (decided 6. 12. 2026: the form matters more). It styles everything itself, because a store may or may not load the stylesheets of WooCommerce. Every rule starts with `body.sfco`.
5. `Company` adds "Invoice to a company": a checkbox, the company name and the VAT number. The server asks for the two fields only when the checkbox is ticked. A store keeps the name its VAT field had before, so invoices and e-mails find the number in the order.
6. `Upn` prints a UPN QR on "order received" of an order paid by bank transfer that waits for the payment, under the bank account WooCommerce shows (`woocommerce_thankyou_bacs`). The record follows the technical standard UPN QR of the Bank Association of Slovenia: twenty fields ending in LF, ISO 8859-2 under ECI 4, version 15, level M. `QrCode` draws it as SVG on the server (a port of the generator of Project Nayuki, MIT). Only a store with a Slovenian account (`SI56`) gets one; a Croatian store would need the HUB3 code instead. The e-mail to the buyer of such an order shows the code too (`woocommerce_email_before_order_table`, after the bank account): the HTML names a picture by a Content-ID with a keyed hash of the order (`Upn::cid()`), and on `phpmailer_init` `Upn::embed()` puts the PNG of `QrCode::png()` into the message. Mail programs show no SVG, and a picture on the web would show the name and the address of the buyer to anyone with its address.
7. `Health` buys as a visitor up to the last step: product into the cart, checkout page opened and read, form never sent. `wp sfco test` runs it.

## Beside what a store already has

Found on the first real store, not guessed. Each of these has a stand-in in `tests/helper.php` and checks named "beside".

- **FunnelKit Checkout** takes the checkout page of the store over. `FunnelKit` answers its filter `wfacp_skip_checkout_page_detection` on the requests this plugin serves. A form FunnelKit drew, and a checkout page of FunnelKit with an address of its own, stay with FunnelKit (`FunnelKit::owns_request()`).
- **Breakdance** (and Oxygen 6) draws every page ahead of time inside its `template_include` at priority one million and hands WordPress a template that prints the result. So `Page` chooses its template at 999999, and `Breakdance` answers `breakdance_should_override_template` so the builder keeps it. Chosen later, the page was drawn a second time and came out without stylesheets.
- Breakdance replaces six checkout templates of WooCommerce through `wc_get_template` and loads a WooCommerce stylesheet written for them. On the page of this plugin WooCommerce uses its own templates, and `Breakdance` takes that stylesheet off the list for the request.
- A theme or a builder may put a box around the heading and the order box, and plugins print into the order box (order bumps). The stylesheet dissolves the box with `:has()` and keeps everything before the payment on the order side.
- Breakdance puts a box of its own around the whole form (`.bde-woopagecheckout`, inside a second `.woocommerce`). The stylesheet lets a box that holds the form span the page; only what is printed beside the form (messages, the login) keeps to the side of the form.
- The preview is switched on while the plugins load (`Mode::register()`), so its very first request already counts.
- LiteSpeed Cache combines stylesheets and can hold every script back until the first move of the mouse, which left the form half drawn on the first live store. `LiteSpeed` sets `LITESPEED_NO_OPTM` for the page of this plugin and keeps its files out of the lists.
- Breakdance loads the fonts of the store only on the pages it draws. `Breakdance::fonts()` asks it for the same address on this page.
- A theme sets widths on `#order_review` and the cells of the summary (Storefront: 41 % and 45 %). The stylesheet sets them back.
- **WooCommerce Stripe Gateway** with Adaptive Pricing (from 11.2) keeps a Checkout Session at Stripe in the WooCommerce session of the visitor and prints its id after the payment; its card form keeps the id it was drawn with. Stripe opened the session on the first refresh of the order, a discount plugin asking the server at the same moment wrote the session back without it, and the next refresh opened a second one: the form said "We couldn't update your order total" on every refresh, and with a cash-on-delivery plugin that refreshes the order on a blur the page jumped to the notice round and round. `Stripe` brings the session up to date with Stripe's own `add_classic_fragment()` while the page is drawn (`woocommerce_review_order_after_payment` at 5, Stripe prints at 10). The script reloads the page when the session still changes under it, once for each new session, at most three times in a visit.

## Where things are

- `starfiniti-checkout.php` loads the classes and starts `Plugin` once WooCommerce is there.
- `src/Settings.php` reads and writes the one option, `sfco_settings`. Every way of changing settings goes through `Settings::save()`: `src/Admin/SettingsPage.php` (WooCommerce > Starfiniti Checkout) and `src/Cli.php` (`wp sfco`).
- `src/Mode.php`, `src/Page.php`, `src/Layout.php`, `src/Delivery.php`, `src/Summary.php`, `src/Company.php`, `src/Upn.php`, `src/QrCode.php`, `src/Guard.php`, `src/Health.php` as described above.
- `src/LiteSpeed.php` keeps the stylesheet and the script out of the CSS and JS optimization of LiteSpeed Cache.
- `src/FunnelKit.php` and `src/Breakdance.php` hold what the plugin tells those two, through their own filters. Neither is required.
- `src/Stripe.php` gives the card form of Stripe its session before the page is drawn. Stripe is not required.
- `src/Updater.php` offers new GitHub releases to WordPress and checks each package against its published SHA-256 checksum before it is installed.
- `templates/checkout.php` is the page. `templates/shipping-total.php` is the delivery row of the summary. There are no other templates.
- `playground/setup.php` builds the demo store: two products, delivery, free delivery from 40 € and pickup for Slovenia, cash on delivery and bank transfer, and a classic checkout page of the store itself to fall back to.
- `tests/checks.php` runs inside a real WordPress. `tests/run.mjs` starts the demo store in WordPress Playground for the asked WooCommerce version and then buys over HTTP, without JavaScript. `tests/helper.php` is a must-use plugin of the test store only.

## Conventions

- Namespace `Starfiniti\Checkout`, PSR-4 under `src/`.
- Prefix `sfco_` for options, hooks and handles, `SFCO_` for constants. CSS classes start with `.sfco-`.
- Text domain `starfiniti-checkout`. Source strings in English, translations in `languages/`. Words WooCommerce already has (the page titles) use the text domain of WooCommerce.
- WordPress coding standards: tabs, Yoda conditions, escaped output, sanitized input, nonces and capability checks on every write.
- Requirements: WordPress 6.6+, WooCommerce 9.4+, PHP 8.1+.

## Commands

- `npm run playground` starts the demo store at `http://127.0.0.1:9420/` with this checkout switched on.
- `npm test` runs the checks and places test orders in WordPress Playground. `SFCO_WC=oldest`, `SFCO_WC=next` or `SFCO_WC=11.2.2` picks the WooCommerce version. A change in behaviour comes with a check.
- `npm run lint:php` checks PHP syntax. `npm run i18n` compiles `languages/*.po` into `.mo`.
- `npm run package` builds the release ZIP and its checksum in `dist/` from the last commit.
- On a store: `wp sfco status`, `wp sfco mode off|preview|on`, `wp sfco set <key> <value>`, `wp sfco test`, `wp sfco reset`.

## Putting it on a store

1. Run `wp sfco test` with the mode `off`. It tells whether the checkout page of the store itself sells. That page is what the store falls back to, so it has to work before this checkout goes on.
2. `wp sfco mode preview`, open the preview link, place a test order with every payment method of the store, with every way of delivery (pickup too) and with the express buttons (Apple Pay, Google Pay) where the store shows them. Then read the orders: the billing address is whole. The checkout plugin of the store keeps serving everybody else.
3. `wp sfco mode on`. The checkout plugin that was there before may stay switched on for a while. When it goes, it is only deactivated, never deleted.
4. `wp sfco test` again, and after every WooCommerce update.

## Git

Work on `main`. Commit and push after every finished step. A release is a `v<version>` tag on a commit whose version is the same in `package.json`, the plugin header, `SFCO_VERSION` and `CHANGELOG.md`: CI checks it, builds the ZIP and publishes it. Never commit credentials, server addresses or client data.
