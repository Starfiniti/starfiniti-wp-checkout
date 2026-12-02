# Changelog

## 0.1.1

- `wp sfco test` asks once more when the connection to the store drops, before it calls the checkout unfit.

## 0.1.0

- The checkout page, the "order received" page and the "pay for order" page on a page of the plugin, around the classic WooCommerce checkout.
- Two columns on a wide screen, one on a phone, drawn with CSS only.
- "Invoice to a company": a checkbox, the company name and the VAT number, with the name of the VAT field a store used before.
- Modes off, preview and on. `SFCO_DISABLE` switches the plugin off from `wp-config.php`.
- The plugin stands aside after three caught errors within an hour and the store sells through its own checkout page.
- `wp sfco status`, `mode`, `set`, `test` and `reset`, and a settings page under WooCommerce.
- Slovenian, Croatian and German.
