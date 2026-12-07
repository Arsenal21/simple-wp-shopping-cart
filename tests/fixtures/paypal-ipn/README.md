# PayPal Standard IPN fixtures

Anonymized copies of real PayPal Standard IPN messages (the "Post string" line of the plugin's debug log). The endpoint tests
([e2e/run-endpoint-tests.php](../../e2e/run-endpoint-tests.php)) fill in the placeholders with the values of a test cart and POST the result
to the IPN handler (`/?simple_cart_ipn=1`). PayPal's verification request is faked by [e2e/mu-plugin-e2e-fakes.php](../../e2e/mu-plugin-e2e-fakes.php):
it answers `VERIFIED` for the fixtures' `verify_sign=TEST-VERIFY-SIGN-NOT-REAL` (and the generated IPNs' `e2e-verified`), `INVALID` otherwise.

| File | Source | Type |
|---|---|---|
| `cart-live.txt` | Live PayPal, 2026-12-06, plugin 5.3.6 build | Cart payment (`txn_type=cart`), 2 items, each quantity 1, no shipping. Item 1 had an item number, item 2 didn't. Item 2's name had a variation with a `+` ("(medium +$1)"). The `custom` field has `pp_snap` (the PayPal checkout snapshot ID): PayPal returned it unchanged. The plugin verified it with PayPal and marked the order paid. |

## Placeholders

All values are URL-encoded like PayPal sends them (`urlencode()`: spaces as `+`, `$` as `%24`).

| Placeholder | Value |
|---|---|
| `{PAYER_EMAIL}` | The buyer's email (example: `buyer%40example.com`). |
| `{RECEIVER_EMAIL}` | The PayPal email in the plugin settings. A different value tests the receiver email check. |
| `{TXN_ID}` | A unique PayPal transaction ID per test. Reuse one to test the duplicate check. |
| `{CART_ID}`, `{SNAPSHOT_ID}` | The cart ID (`wp_cart_id`) and the checkout snapshot ID (`pp_snap`) from the `custom` field of the cart page's PayPal form. They sit inside the twice-encoded `custom` value: use hex values as they are. |
| `{ITEM_NAME_1}`, `{ITEM_NAME_2}` | The item names (`item_name_1`, `item_name_2` of the PayPal form). |
| `{ITEM_NUMBER_1}`, `{ITEM_NUMBER_2}` | The item numbers (can be empty). |
| `{QUANTITY_1}`, `{QUANTITY_2}` | The quantities. |
| `{AMOUNT_1}`, `{AMOUNT_2}` | Each item's total (price x quantity, example: `25.00`). Lower than the cart prices to test the price check. |
| `{SHIPPING}` | The shipping (`shipping_1` of the PayPal form, example: `3.00`). |
| `{TOTAL}` | The total paid: the items + the shipping. |
| `{CURRENCY}` | The currency code (example: `USD`). |

Notes:
- The `custom` value is URL-encoded twice, exactly as PayPal sends it. After PHP decodes the request, the handler decodes it once more.
- PayPal sent the IPN in `windows-1252` (the PayPal account's setting), although the cart's PayPal form says `utf-8`.
- Never add real emails, names, payer or receiver IDs, IP addresses, transaction IDs or `verify_sign` values here. This repository is public.
