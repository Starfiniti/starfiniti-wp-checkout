# Starfiniti Checkout for WooCommerce

A one-step checkout page on top of the classic WooCommerce checkout.

The form, its fields, the order summary and the payment methods are drawn by WooCommerce itself. The plugin puts them on a page of its own and lays them out: the form on the left in three numbered steps (contact, delivery, payment), the order on a panel on the right half of the page. On a phone one column, the order folded into a bar with the total.

## Why it does not break

- It builds on the classic WooCommerce checkout and its documented hooks. No WooCommerce template is copied, the checkout block is never touched. The only part it draws itself is the delivery step: the ways of delivery as tiles, with the radio buttons WooCommerce prints, and one row for the delivery in the summary.
- The checkout works without the JavaScript of the plugin.
- Switched off, the store sells through its own checkout page. The plugin also stands aside on its own after three caught errors within an hour.
- No license and no account.
- Every release places real test orders on the oldest supported, the current and the upcoming WooCommerce before it is published.

## What is in it

- The checkout page, the "order received" page and the "pay for order" page with the logo of the store, a link back to the cart and links to the terms and the privacy policy.
- Delivery as a step of its own: each way of delivery a tile with its price, and how much is left to free delivery where the store offers it from an amount on.
- The order summary with a picture of each product, the saving on a lowered price and a coupon field.
- "Invoice to a company": a checkbox that opens the company name and the VAT number. Both are required only when it is ticked. A store that sells to companies only (`company_only`) asks for both always, without the checkbox.
- A UPN QR on "order received" of an order paid by bank transfer, for a store with a Slovenian account: the bank app of the buyer fills the payment in from it.
- Three modes: off, preview for one browser, on for everyone.
- Works beside FunnelKit Checkout and on Breakdance stores: a store previews this checkout while its old one keeps serving everybody else.
- Keeps the card form of Stripe working with Adaptive Pricing: its session is ready when the page is drawn, and the page reloads itself (keeping what the buyer typed) if Stripe still changes it.
- `wp sfco test`: opens the checkout as a visitor and reads it, without making an order.
- Slovenian, Croatian and German for what a buyer reads.

## Requirements

WordPress 6.6, WooCommerce 9.4, PHP 8.1, or newer.

## Use

```
wp sfco status
wp sfco test
wp sfco mode preview
wp sfco mode on
wp sfco set accent "#e82369"
wp sfco set vat_key ddv
```

The same settings are under WooCommerce > Starfiniti Checkout.

To switch the plugin off whatever the settings say, add `define( 'SFCO_DISABLE', true );` to `wp-config.php`.

A store sets its look with CSS properties on `body.sfco`: `--sfco-accent`, `--sfco-accent-text`, `--sfco-text`, `--sfco-muted`, `--sfco-line`, `--sfco-panel`, `--sfco-radius`.

## Not in it

More than one step, order bumps, offers after the purchase, tracking of its own.

## License

GPL-3.0-or-later.
