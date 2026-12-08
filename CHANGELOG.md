# Changelog

## 0.2.12

- The card form of Stripe works on a store with Adaptive Pricing (WooCommerce Stripe Gateway 11.2). Stripe opened its session on the first refresh of the order, and a discount plugin that asked the server at the same moment wrote the session of the visitor back without it, so the next refresh opened a second one. The card form kept the first and showed "We couldn't update your order total. Please refresh the page and try again." after every refresh. Stripe then sent a blur through every field, a plugin for cash on delivery refreshed the order on that blur, and the page jumped to the notice round and round, so the buyer could not scroll. The session is now brought up to date while the page is drawn, with Stripe's own call, and every request of the page finds it (`Stripe`).
- When Stripe still changes the session under an open page (the first expired, a declined card used it for an order), the page reloads itself, as the notice asks: once for each new session and at most three times in a visit. WooCommerce fills the address back in after a reload, not the name, the e-mail or the phone, so what the buyer typed goes along for that one reload in the storage of the tab.
- Checks: a stand-in of Stripe in the test store has its session brought up to date once, before it prints it; without Stripe nothing happens.

## 0.2.11

- A store that sells to companies only: `wp sfco set company_only yes`. There is no "Invoice to a company" checkbox, the company name and the VAT number (when "vat_required" is on) are required fields that WooCommerce itself asks for, and every order is marked as an invoice to a company. So a store that asked for both on its old checkout keeps that rule.
- Checks: no checkbox, both fields required by WooCommerce and always open, every order marked, the VAT number can stay optional.

## 0.2.10

- The messages above the form (returning customer, coupon, errors) keep the look of this checkout on a theme that paints them with !important. Divi gave them its accent colour as background, white text and 18 px, so a dark link in the message stood on red.

## 0.2.9

- The checkout of this plugin shows on a store built with Divi 5 where FunnelKit Checkout is still switched on. FunnelKit's support for Divi 5 put its own checkout post in the main query before it asked whether to leave the page, so the page read as a checkout page of FunnelKit and this plugin stood aside. That early swap is now unhooked on the requests this plugin serves.
- Checks: the early swap is unhooked while the plugin serves the checkout and stays with the plugin off.

## 0.2.8

- A VAT field another plugin already put on the checkout (an EU VAT plugin, under the name set in "vat_key") keeps its own label, description and classes, which its script may look for. It only moves under "Invoice to a company", with the company name. Before, the field of this plugin took its place, so the store lost the wording of its VAT plugin and the classes its script uses.
- Checks: a VAT field of another plugin keeps its label, description and classes and moves under the checkbox.

## 0.2.7

- The payment and the button that places the order stay in the form on a store whose checkout page is built with a page builder, where another plugin draws that page once before the page does (Breakdance with Rank Math). The checkout element of the builder takes the payment out of the order box for a place of its own and does not put it back, so the form of this plugin came without the payment. It now gets the payment after the order box all the same.
- Checks: a page builder of the test store takes the payment out of the order box in that first drawing, and the form still holds the payment once, after the order box, and places the order. Its own checkout keeps the payment in a place of its own.

## 0.2.6

- The delivery step shows on a store where another plugin draws the checkout once before the page does, as an SEO plugin does when it reads the content of the page for its description (Rank Math). The step counted as printed after that first drawing and the form of the page came without it.
- Checks: an SEO plugin of the test store draws the checkout in the head of the page, and the form still holds the delivery step with its ways of delivery.

## 0.2.5

- On a wide screen the form takes two thirds of the page and the order summary one third. The form is what the buyer works on, so it gets the room: up to 760 pixels wide, where it had 600. The summary panel is never narrower than 380 pixels, so the coupon field and its button keep one row. Phones and narrow screens stay as they were.
- Checks: the stylesheet gives the summary a third of the page, at least 380 pixels, and no rule is left on the old half.

## 0.2.4

- The e-mail to the buyer of an order that waits for a bank transfer shows the UPN QR too, after the bank account WooCommerce lists there. The code is a PNG inside the message, under a Content-ID only the store can make. No address on the web shows it, as it carries the name and the address of the buyer. The e-mail to the store, a plain text e-mail and the e-mail of a paid order get none.
- Checks: the PNG module by module; the picture is part of the message and carries the code of its order; a message somebody else wrote cannot ask for the code of an order; the e-mail of a test order read back the way a bank app reads it, the same record as on "order received".

## 0.2.3

- "Order received" of an order paid by bank transfer shows a UPN QR under the bank account, while the order waits for the payment. The bank app of the buyer reads the account, the amount, the reference (SI00 and the number of the order) and the purpose from it. The code follows the technical standard UPN QR of the Bank Association of Slovenia (version 15, level M, ISO 8859-2 under ECI 4) and is drawn on the server as SVG, without a library or a service outside. Only a store with a Slovenian account gets one.
- The company name keeps the place WooCommerce gives it among the billing fields for the browser ("section-billing billing organization"), so autofill fills it in from the same address as the name of the buyer. It had been set apart as "organization".
- Checks: the fields of the buyer carry what the browser fills them in by, the company name in the same section as the name; the record of the UPN QR field by field; the code on "order received" read back the way a bank app reads it.

## 0.2.2

What broke another checkout of ours, kept out of this one: a required field the buyer could not see, and an error that did not say which field.

- On a phone the folded summary hides only the list of the order and the coupon field. What other plugins print into the order box stays in sight, as a field of theirs may be required.
- An error of WooCommerce opens the field it names where the script folded it: the company fields, the order box on a phone.
- Checks: the billing address arrives whole in the order, with delivery and with pickup; a missing address is refused with the name of each field, and each error points at a field the buyer sees; no field WooCommerce asks for is one the plugin hides; a form sent without any script places the order too.

## 0.2.1

Found on the first live store.

- Where a page builder puts a box of its own around the checkout form (Breakdance), the box spans the page. The form and the summary had both been squeezed into the left half.

## 0.2.0

A new look for the checkout form, after the first live store found the old one too plain.

- Three numbered steps: contact (the e-mail address first), delivery and payment. The payment follows the details of the buyer, with the button at the end.
- Delivery is a step of its own: each way of delivery a tile with its price, the picked one marked, and a bar with how much is left to free delivery where the store offers it from an amount on. The radio buttons are the ones WooCommerce prints, so its script refreshes the order and the form sends the choice as before. The summary keeps one row with the price.
- The order on a panel over the right half of the page, in view while the form scrolls: a picture of each product with its quantity, the saving and the old price where the price is lowered, a coupon field, the lines and the total.
- On a phone the order is folded into a bar with the total at the top of the form.
- The header: the way back to the cart, the logo in the middle, "Secure checkout" on pages served over HTTPS.
- The payment methods are one list, the picked one tinted.
- On Breakdance stores the page loads the fonts of the store, from the address Breakdance uses everywhere else.
- LiteSpeed Cache leaves the page as it is. Its delayed JavaScript left the form half drawn until the first move of the mouse.

## 0.1.8

Found on the first live store, in preview.

- The order on the checkout and on "order received" gives the name of a product the room its amount does not need, and the shipping methods take the whole width under their heading. As a table the two columns shared the width half and half.
- What a buyer chose for a product is listed one choice a line, the name of the choice and then the choice, also when either is long.
- A logo in SVG without a width of its own is drawn: the logo has a set height of 44 pixels.

## 0.1.7

- The name of a payment method sits beside its round button, also where a theme pads the label for a button of its own.

## 0.1.6

"Order received" and "Pay for order" look as finished as the checkout.

- "Order received": a check over the title, the thank-you sentence under it, the facts of the order in a panel, how to pay (cash on delivery, bank account) in a frame of its own, the products on the left and the addresses on the right, the total set apart and a button back to the shop. The payment method, named in the panel, is not repeated under the products. A failed payment shows no check and keeps its buttons.
- The VAT number of a company order shows under the billing address the buyer sees, on "order received" and in the account.
- "Pay for order": the payment on the left and the order on the right, as on the checkout.
- What a buyer chose for a product (size, colour) is listed in small type under its name.
- On the page of the plugin WooCommerce draws the order from its own templates too, where a theme replaced them.
- A store can set the colour of success with `--sfco-success`.

## 0.1.5

Found with the first order placed in a browser.

- A missing company name or VAT number is reported in the sentence WooCommerce uses for its own fields, in every language.

## 0.1.4

Found on the second store.

- `wp sfco status` reads the block WooCommerce wraps its checkout shortcode in as the classic checkout. It called such a page "something else".
- A message of WooCommerce gets no frame when the focus moves to it, and a button inside a message is a small one at its end.

## 0.1.3

- The fields of a payment plugin, such as the card field of Stripe, are drawn without the frame of their fieldset.

## 0.1.2

Found on the first real store, a Breakdance store with FunnelKit Checkout switched on.

- Beside FunnelKit Checkout: on the requests this plugin serves, FunnelKit is told through its own filter to leave the checkout page. A store can preview this checkout next to FunnelKit and switch over without switching FunnelKit off first.
- Beside Breakdance: the page is drawn once and carries its stylesheets. Breakdance draws every page ahead of time, and the page of this plugin was drawn after that, without styles.
- On the page of this plugin WooCommerce draws the checkout from its own templates, also where a theme or a page builder replaced them.
- The WooCommerce stylesheet of Breakdance stays off the page.
- Two columns also where a theme or a page builder puts a box of its own around the order, and where plugins print into the order box.
- The first request of a preview already shows the page of this plugin.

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
