# Plugin Tests: what is covered

This file lists what the **Plugin Tests (WPSC Main)** GitHub Actions workflow checks, and what isn't covered yet.
Update it in the same commit when you add or change a test.

## How to run

GitHub > Actions > **Plugin Tests (WPSC Main)** > Run workflow. Choose the branch and tick the test groups to run (all are ticked by default).
The workflow file is [.github/workflows/plugin-tests-main.yml](../.github/workflows/plugin-tests-main.yml).
Run it before a release and after bigger changes.

A separate, light workflow, [.github/workflows/php-compatibility-test.yml](../.github/workflows/php-compatibility-test.yml), runs on every push and pull request to master
(it activates the plugin and runs a few shortcodes). Keep it fast; full tests go in the Plugin Tests workflow.

| Group | What it is | PHP versions | Files |
|---|---|---|---|
| Lint | PHP syntax check of the plugin and the test files (the Stripe PHP library in `lib/stripe-gateway` is skipped) | 7.4, 8.5 | (in the workflow) |
| Standalone tests | The older test scripts: no database, WordPress and the payment requests are stubbed | 7.4, 8.4 (Node 20) | `tests/*.php`, `tests/*.js` |
| PHPUnit | Tests with the WordPress test library and a real database | 7.4, 8.4 | [phpunit/](phpunit/) |
| Endpoint tests | A real WordPress site with the plugin and a fake PayPal verification: sends a shopping session's requests over HTTP and checks the database | 7.4, 8.4 | [e2e/](e2e/) |

Which group a new test belongs in:
- Plugin functions and classes that need WordPress and the database: **PHPUnit**.
- The code runs from an incoming request (add to cart, the cart page forms, the PayPal notification, the checkout AJAX calls),
  sets cookies, or ends with `exit` or `wp_die()`: **Endpoint tests**.
- The JavaScript in `assets/js` and the inline `ReadForm()` script: a **standalone** Node test (they run the real code in a fake DOM).

PHPUnit converts PHP notices and warnings into test failures, so a notice in the plugin code fails the test that runs it.
The test files must stay PHP 7.4-compatible (the oldest PHP version in the workflow).

The PHPUnit bootstrap sets the currency (USD, `$`) before the plugin loads, because the plugin reads the symbol into the
`WP_CART_CURRENCY_SYMBOL` constant at load time. It then runs the plugin's activation on `init`.

---

## Endpoint tests ([e2e/run-endpoint-tests.php](e2e/run-endpoint-tests.php))

The site is set up with WP-CLI; [e2e/setup-site.php](e2e/setup-site.php) saves the settings (PayPal sandbox, base shipping $1, coupons,
manual checkout, the emails) and creates the coupon `E2E10` (10%), the shop page (a shirt for $20 + $2 shipping with the variations
`Small` and `Large::5`, an ebook for $9.99 with a file URL) and the cart page.
[e2e/mu-plugin-e2e-fakes.php](e2e/mu-plugin-e2e-fakes.php) answers the PayPal IPN verification (`VERIFIED` only for `verify_sign=e2e-verified`
and the fixtures' `TEST-VERIFY-SIGN-NOT-REAL`), is a fake PayPal REST API for the PayPal checkout buttons (PPCP) and the PayPal webhooks, records the IPN data passed to add-ons,
keeps the emails instead of sending them, blocks other outgoing HTTP requests, and has a "gadget" class that records it if an object of it is ever created.
[e2e/get-cart.php](e2e/get-cart.php) reads a saved cart with the plugin's code (`wp eval-file`).
There is no browser: the runner adds the selected variation to the product name like the `ReadForm()` script does.

**Add to cart** (twice: a normal form post, and with "AJAX add to cart" on; the two handlers are separate code)
- The shirt (Large) is added with the variation in its name and price (20 + 5); the cart ID cookie is 32 hex characters; the order is "In Progress".
- An item number with an apostrophe is saved without a backslash (fixed in 5.3.4).
- Adding it again makes the quantity 2; the ebook is a second item, digital, with the file URL of the saved product.
- Rejected, and the cart doesn't change: a wrong nonce, a lower price, a product that wasn't saved, a lower shipping cost, a variation with another price,
  a shortcode in the product name (fixed after 5.3.6). The "Shopping Cart" block page shows the cart, and the marker shortcode never ran.
- The PHP object injection payload from the Patchstack report (fixed in 5.3.4): no object of another class is created when the cart is loaded,
  and the item number and stamp_pdf values stay plain text.

**Cart page**
- The PayPal Standard form: the sandbox URL, the PayPal email in the settings, USD, the items with their prices, quantities and item numbers,
  the shipping (item shipping + base shipping), the notification URL, the return URL (it resets the cart) and the cart ID in the custom field.
- Changing a quantity, removing an item, applying a coupon (not case-sensitive, 10% off); the PayPal form then has the discounted price and the coupon code.

**PayPal payment notification (IPN)**
- The notification built from the PayPal form: the plugin verifies it with the PayPal sandbox; the order is paid, with the transaction ID,
  the total, the buyer, the shipping, the coupon, the gateway and the items; the buyer and the seller get their emails.
- The same notification again sends no more emails and doesn't change the order.
- When the buyer doesn't come back to the return URL, the next add to cart starts a new cart (without the coupon), and the paid order
  doesn't change (fixed after 5.3.4).
- The return URL removes the cart ID cookie; the next add to cart starts a new cart; the old cart keeps its items.
- Not marking the order paid: not verified by PayPal, paid to another PayPal account, paid less than the items cost, another currency,
  a payment that isn't completed. A notification for a cart that doesn't exist is ignored. The correct one then marks the order paid.

**Pending payment completed days later** (fixed after 5.3.7; before, another customer's payment deleted the cart, so the payment was lost).
- A Pending notification (an eCheck): HTTP 200, the order isn't paid, no email; the cart is marked with the transaction ID in `wpsc_paypal_pending_txn_id`
  (not in `wpsc_txn_id`, which would make the Completed notification look already processed).
- Pending, then Failed, Denied, Expired or Voided: the mark is removed.
- The carts are made 72 hours older, then another customer pays: the cleanup of old carts keeps the cart with the pending payment, and deletes
  the cart that was never paid and the carts whose pending payment failed.
- The Completed notification then marks the order paid with the transaction ID, removes the mark, and the buyer and the seller get their emails.

**PayPal notification verification fails** (fixed after 5.3.7), with debug off and on (the handler then prints a line):
- PayPal can't be reached, or answers with an unexpected response (HTTP 503): the notification is answered with HTTP 500, so PayPal sends it again; the order isn't paid.
- PayPal answers `INVALID`: HTTP 200 (so it isn't sent again); the order isn't paid. `VERIFIED`: HTTP 200, the order is paid.

**Cart changed before the payment notification** (fixed after 5.3.5). The PayPal form saves what it asks PayPal to charge (a snapshot;
its ID is `pp_snap` in the custom field), and the notification is checked against it.
- The buyer removes an item in another tab: the order is paid with the items, details, total and shipping that were paid for; the buyer email lists them.
- The buyer adds an item in another tab: the payment is still recorded (before, the cart total was more than the payment, so it was rejected),
  with only the item that was paid for; the next add to cart starts a new cart.
- A notification without a snapshot ID (a form shown before the update) or with an ID that doesn't exist is checked against the cart, as before.

**PayPal IPN from a live PayPal sample** (the anonymized real IPN in [fixtures/paypal-ipn/cart-live.txt](fixtures/paypal-ipn/cart-live.txt),
a live 2-item cart payment; see the [fixtures README](fixtures/paypal-ipn/README.md) for the placeholders). The steps of the 5.3.6 test card:
two items go to PayPal, the buyer adds a third item in another tab, then PayPal's notification arrives.
- Rejected before the cart changes: paid without the shipping, also with the snapshot ID removed from the custom field (fixed after 5.3.7;
  before, only the item amounts were checked, and the shipping and tax are form fields the buyer can change).
- Rejected: lower item amounts, paid to another PayPal account.
- The plugin sends it back to PayPal unchanged (`windows-1252` charset, the transaction ID, `verify_sign`); the order is paid with the 2 items,
  the total and the shipping that were paid for (not the item added in another tab); the buyer email lists them; the same IPN again sends no more emails.
- The item names passed to add-ons (`wpsc_paypal_ipn_processed`) keep the "+" of a variation price (fixed after 5.3.5: they were URL-decoded twice).

**Stripe Checkout** (with the fake Stripe API in mu-plugin-e2e-fakes.php: Checkout Sessions, PaymentIntents, charges, for the Stripe PHP SDK)
- The Stripe button on the cart page creates a Checkout Session for the cart (its client_reference_id), for the items and the shipping, in USD,
  with the success URL back to the plugin (the cart ID and the session ID).
- The return from Stripe after the payment: the order is paid with the charge ID, the total, the buyer and the gateway; the emails are sent;
  the cart ID cookie is removed; the buyer is redirected to the Thank You page.
- Rejected (fixed after 5.3.6, a security report): the paid session replayed by another visitor for a new cart (with either cart ID in the URL),
  a charge that already completed another order. A session that isn't paid doesn't mark the order paid. The cart's own paid session then works.
- The phone number (added after 5.3.8). Setting off (the default): the Checkout Session has no `phone_number_collection`. Setting on: it is sent, also for
  a store pickup cart and a digital cart. The number is saved with the order and replaces `{phone}` in the buyer and seller emails: from the session's
  `customer_details`, otherwise from the charge. Without a phone number, the order still completes, `{phone}` is empty, and stripe.php logs no PHP warnings.
- The orders CSV export (Tools menu, as the admin) has the Phone column (added after 5.3.8) after the other columns, with the phone number of each of these orders.

**PayPal checkout (PPCP)** (with the fake PayPal REST API in mu-plugin-e2e-fakes.php: the access token, creating, capturing and getting an order).
There is no browser: the runner reads the button ID, the cart ID and the nonces from the PayPal button script on the cart page, and sends what
the button's createOrder and onApprove scripts send. The buyer opens the cart page in two tabs and clicks the PayPal button in both (two PayPal orders for one cart).
- The PayPal button creates a PayPal order for the cart total and the currency.
- The approved payment is captured: the order is paid with the PayPal capture ID, the total, the buyer and the gateway; the emails are sent; the cart ID cookie is removed.
- Paying for the same cart in the other tab is refused before the capture, with a message for the buyer; the paid order doesn't change (fixed after 5.3.6).
- A capture that PayPal holds as PENDING (for example for a review): the order is saved as pending with the PayPal capture ID and published
  in the orders list; the seller gets an email about the pending payment, the buyer no email; the cart ID cookie is removed; the Thank You page says
  that the payment confirmation is awaited, without the download link.
  Paying again in the other tab is refused before the capture (fixed after 5.3.6: before, the order wasn't saved and the buyer could pay again).

**PayPal checkout webhook (PPCP)** (the fake PayPal REST API also creates, lists, gets and updates webhooks, and verifies the webhook signature:
`SUCCESS` only for the signature `e2e-signed` and a webhook that exists in it. Like in PayPal, a webhook belongs to the app (client ID) that created it:
other apps get 404 for it, and an app can't create a second webhook for the same URL). The runner logs in as the admin to open the plugin's settings page,
and sends the webhook events to the sandbox webhook URL like PayPal does (JSON with the `PAYPAL-*` headers). Added after 5.3.7:
- The site's existing webhook, created with the old event types, gets the `PAYMENT.CAPTURE.COMPLETED` and `DENIED` events (PATCH) when the admin
  opens a dashboard page; no second webhook is created; the next pages don't call PayPal.
- After a domain change, the webhook's URL is updated to the site's new webhook URL (PATCH).
- A webhook deleted in the PayPal account (the PATCH answers 404): a new one is created for the sandbox webhook URL, and the deleted ID isn't tried again.
- Another PayPal account connected (new client ID): a webhook is created in the new account, the previous account's webhook isn't used; the next
  pages don't call PayPal. The first account connected again: the webhook its app already has for the site's URL is used (no second one is created).
- With the onboarding "completed" (the requests use a cached access token): saving new credentials in the "API Credentials" form deletes the cached
  token, and the webhook is then created in the new account. Credentials changed without the form while a token of the previous ones is cached:
  a new token is created, and the webhook of the new account is used.
- PayPal checkout enabled with API credentials only for the other mode, or with none (the account was disconnected): the dashboard pages, the plugin's
  PayPal settings page and the Plugins page load normally (before, the webhook check stopped every admin page with "PayPal API credentials are not set").
- `PAYMENT.CAPTURE.COMPLETED` for the pending capture: with a signature that fails the verification, nothing changes; verified, the order is paid,
  the buyer gets the purchase email with the download link and the seller the sale notification, and the PayPal checkout payment hook runs;
  the same event sent again changes nothing. For an order that was paid at checkout, the event changes nothing.
- `PAYMENT.CAPTURE.DENIED` for a pending capture: the order is marked as Denied, no emails, no payment hook; a later `COMPLETED` changes nothing.

**Manual checkout**
- Rejected without an order: a wrong nonce, an invalid email, manual checkout turned off.
- The order is placed: pending, with the buyer, the discounted total, the coupon code (fixed after 5.3.4) and the gateway; the buyer gets the payment instructions and the seller the notification;
  the cart ID cookie is removed; the buyer is sent to the Thank You page, which shows the order.
- The unpaid order's Thank You page and payment instructions email don't have the download link; the seller notification has it (fixed after 5.3.5).

**PHP errors**: a PHP fatal error on the test site fails the tests; the plugin's PHP warnings and notices are listed in the output.

---

## Standalone tests

Each one can also be run by hand from the repository folder.

- **paypal-recipient.php** (`php tests/paypal-recipient.php`): the PayPal payment notification is only accepted when it was paid to the
  PayPal email address in the settings, and the debug messages name the field that didn't match.
- **plugin-check-output.php** (`php tests/plugin-check-output.php /path/to/wordpress`): the product form and the admin form fields survive
  the plugin's KSES allowlists unchanged; `javascript:` links, event handlers and `<script>` are removed. Uses the real WordPress KSES code.
- **product-form-events.js** (`node tests/product-form-events.js`): the selected variation is added to the product name, for a normal and an AJAX add to cart.
- **paypal-render-timing.js** (`node tests/paypal-render-timing.js`): the PayPal buttons render whichever order the PayPal SDK and the cart load in,
  also after an AJAX cart update, with several carts on a page, and when the render fails.
- **paypal-standard-cart-update.js** (`node tests/paypal-standard-cart-update.js`): after an AJAX add to cart, the PayPal Standard checkout form
  gets the new items, quantities, shipping and tax (and loses removed items), without duplicate fields, and the new custom field (checkout snapshot ID).
- **paypal-checkout-messages.js** (`node tests/paypal-checkout-messages.js`): the PayPal checkout (PPCP) button script shows the server's error messages
  to the buyer (`err_msg` and `error_detail`; before, only `error_msg` was read, so they were silent), also when creating the order fails, and a pending
  capture sends the buyer to the Thank You page of the cart (fixed after 5.3.6).

## PHPUnit ([phpunit/tests/](phpunit/tests/))

**Plugin smoke test** (test-plugin-smoke.php)
- The plugin loads; the `WP_CART_VERSION` constant and the readme's `Stable tag:` match the `Version:` plugin header.
- Activation saves the default settings (cart title and empty text, buyer and seller emails, Stripe shipping countries) and the private key.
- Activating again (as a plugin update does) keeps the saved settings, the private key and the activation time.
- On a new install, activation creates the Thank You page (`[wpsc_thank_you]`) and saves it as the return URL; activating again doesn't create a second one (fixed after 5.3.4).
- A return URL that is already set is kept, and no Thank You page is created.
- The front-end shortcodes are registered; the orders post type is registered in wp-admin.
- `[wp_cart_button]` shows the add to cart form (nonce, product name, price, shipping, item number) and the variation dropdown
  (`Large::5` shows "Large +$5"); it shows an error without a name or a price, or with `<`, `>` in the name.
- `[wp_cart_display_product]` shows the name, the description, the formatted price and the form.
- The empty cart: `[wpsc_show_shopping_cart]` shows nothing, `[wpsc_always_show_shopping_cart]` shows the empty cart text, and the compact carts show 0 items.
- `[wpsc_thank_you]` shows an error without a cart ID, and with a wrong nonce.

**Variations** (test-variations.php)
- How an option is shown (`wpsc_get_variation_string_parts()`): no modifier, `+` and `-` modifiers, spaces in the name and around `::`
  (fixed in 5.3.4), a zero modifier and a modifier that isn't a number show the name only, a decimal modifier (shown as `+$2.5`).
- The separator can be changed with the `wpsc_variation_price_separator` filter.
- The price of the selected option (`get_variation_price()`), with spaces around the price.
- The tamper check stops the request (`wp_die()`): a changed price, the price removed, a trailing space, an option of another group,
  a group the product doesn't have, a product that isn't saved.
- The shortcode saves the variation groups and options of the product.

**Saved products** (test-dynamic-products.php). The add to cart request is checked against the product saved when its page is shown (5.3.3).
- A published page by an Administrator or an Editor saves the product (name, price, shipping, file URL).
- Not saved: a page by an Author or a Contributor, a draft, pending or private page, a preview, a shortcode outside a post.
- A page by an Author can't change a product an Administrator's page saved (for example its file URL).
- The `wpsc_dynamic_product_register_capability` filter changes the required capability.

**Saving and loading the cart** (test-cart-storage.php). Fixed in 5.3.4: PHP object injection (Patchstack report).
- The cart is loaded unchanged: quotes, backslashes, text that looks like serialized data, Unicode.
- The payload from the report stays plain text, and no object of the attacker's class is created.
- An object of another class in a saved cart is loaded as an incomplete class (its `__wakeup()` doesn't run).
- A cart saved by 5.3.3 (without `wp_slash()`) still loads.
- The `simple_cart_id` cookie loads the visitor's cart (32 hex characters, and the older 13 character IDs);
  other values are ignored (SQL, a path, upper case, too long, an array, empty); an unknown ID gives an empty cart.
- The cookie of a placed order (paid, or a pending manual checkout order) starts a new cart, and the order isn't changed or deleted
  (fixed after 5.3.4); a cart order without a status (older data) still loads.
- A cart whose saved data isn't a cart object is deleted, and the visitor gets an empty cart.

**Cart totals** (test-cart-totals.php, `calculate_cart_totals_and_postage()`)
- Subtotal, item shipping (multiplied by the quantity), base shipping, the formatted totals.
- No shipping when no item has a shipping cost (the base shipping isn't added either, for example for digital products).
- Free shipping when the subtotal is over the threshold (not when it is equal).
- Tax on the subtotal (not on the shipping); tax by region (country, state; an unknown region or no region uses the general rate).
- Shipping by region is added to the shipping (only when an item has a shipping cost); store pickup removes the shipping
  (only when it is turned on in the settings); the `wpsc_custom_postage_cost` filter.
- Price formatting and removing currency symbols from a shortcode price.

**PayPal checkout snapshot** (test-paypal-snapshot.php, fixed after 5.3.5)
- The snapshot has the items, the shipping and the tax of the PayPal form; it doesn't change when the cart changes afterwards.
- The same cart content uses the same snapshot (no new one each time the cart page is shown); only the last 5 are kept; none for an empty cart.
- Not found: an empty, unknown, non-hex, short or array ID, a snapshot of another cart, a snapshot with objects that aren't cart items.
- The cart page puts the snapshot ID (`pp_snap`) and the cart ID in the PayPal custom field.
- Saving the cart doesn't change an order that another request marked paid in the meantime (test-cart-storage.php).

**Thank You page** (test-thank-you.php, fixed after 5.3.5, reported by peaceba)
- An unpaid manual checkout order shows its summary, but not the download links (a note says they are sent once the payment is confirmed).
- A paid order (manual checkout or PayPal) shows the download links; an unpaid PayPal order shows only the waiting message; no Downloads section without digital items.

**Shortcodes in item names** (test-shortcode-injection.php, fixed after 5.3.6, Patchstack report: a visitor's product name ran a shortcode in the Shopping Cart block)
- `wpsc_neutralize_shortcodes()` makes registered shortcodes inert (also core ones like `[audio]`); JavaScript arrays and unregistered tags don't change.
- A cart saved with a shortcode in an item name: the Shopping Cart block in the post content (`the_content`), the cart shortcode scanned again
  (page builders) and the Thank You page don't run it, and still show the name; normal names are unchanged.

**Emails** (test-emails.php, `WPSC_Email_Handler`)
- The payment instructions email (sent before the order is paid) has no download links; the seller notification keeps them (fixed after 5.3.5).
- The manual checkout emails: the buyer's payment instructions and the seller notification, with the merge tags and the From header.
- With HTML emails, both keep the From header and get the Content-Type header and HTML line breaks (fixed after 5.3.4: the buyer email lost its From header).
- No buyer email without a valid email address (the seller notification is still sent).
- The resent sale notification email replaces both `{phone}` and `{payer_phone}` (fixed after 5.3.8: `{phone}` was sent as text).

**Stripe settings** (test-stripe-settings.php)
- The "Collect Phone Number on Stripe Checkout Page" option is off by default; saving the form turns it on and off, and the checkbox shows it.

**General settings** (test-general-settings.php)
- Saving the form several times doesn't add backslashes to the terms and conditions text, the cart title, the empty cart text and the button text;
  the terms and conditions link in the cart works (fixed after 5.3.7).
- Scripts are removed from the terms and conditions text.

**Cart Orders screen** (test-admin-orders.php)
- The order search finds orders by first name, last name, full name and email address, each order once; `-word` excludes orders; quotes, `%` and `_` are searched as text.
- Search texts made to change the SQL query (SQL injection) find nothing and cause no SQL error (fixed after 5.3.7, Patchstack report).
- Other queries on the screen are not changed.
- Saving an order keeps the phone number (fixed after 5.3.7: it was erased).

**Coupons** (test-coupons.php)
- A coupon takes a percentage off each item (not free items), rounded to the cent, and shows the total discount.
- The code isn't case-sensitive; a coupon that expires today can be used.
- Rejected without changing the prices: unknown, empty, expired, no coupons set up; only one coupon per checkout.
- When the cart changes, the coupon is applied again from the original prices (no double discount); emptying the cart removes the coupon.

---

## Known issues (tests skipped until fixed)

A test for a known bug can be written before the fix and skipped, so the workflow stays green. The commit that fixes the bug turns its test on:
remove the `markTestSkipped()` line (PHPUnit), or remove the issue from `KNOWN_ISSUES` in [e2e/run-endpoint-tests.php](e2e/run-endpoint-tests.php) (endpoint tests).
Skipped tests show as skipped in the PHPUnit output, and known issue checks as `KNOWN ISSUE` lines in the endpoint tests output.

There are none at the moment. Fixed in 5.3.5 (found by these tests):
- The Thank You page wasn't created on a new install.
- With HTML emails, the manual checkout payment instructions email lost its From header.
- **paid-cart-reused**: the cart was loaded from the `simple_cart_id` cookie without checking that its order was already placed.
  When a buyer paid with PayPal Standard and didn't come back to the return URL, the next add to cart changed the items of the paid order
  (the 2026-11-20 run added the ebook to it). Now `WPSC_Cart::is_placed_order()` makes the cookie of a placed order start a new cart.
- **manual-checkout-coupon-code**: the manual checkout read the applied coupon with the cart ID instead of the order post ID,
  so the coupon code wasn't saved on the order.

## Decisions (behavior that is kept on purpose)

None yet.

---

## Not covered yet (ideas for new tests)

PHPUnit
- The cart output with items (`print_wp_shopping_cart()`): the item rows, totals and the checkout forms.
- The payment processing after checkout (PayPal, Stripe, manual checkout): the order, the emails, the email merge tags.

Endpoint tests
- Stripe Checkout: tax rates, automatic tax, a coupon, shipping by region. The PayPal PPCP checkout: the webhooks, a declined card, shipping and tax.
- Shipping and tax by region, store pickup (only used by the Stripe phone number test) and the terms and conditions on the cart page.
