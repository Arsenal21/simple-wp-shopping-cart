=== Simple Shopping Cart ===
Contributors: Tips and Tricks HQ, Ruhul Amin, wptipsntricks, mbrsolution, mra13
Donate link: https://www.tipsandtricks-hq.com
Tags: cart, shopping cart, ecommerce, sell online, shop, stripe, e-commerce, wordpress ecommerce, wordpress store, store, sell digital products, sell service, digital downloads, paypal,
Requires at least: 6.0
Requires PHP: 7.4
Tested up to: 7.2
Stable tag: 5.3.8
License: GPLv2 or later

Lightweight, user-friendly plugin to sell products/services on WordPress. Easily add a shopping cart and start accepting orders in minutes.

== Description ==

The Simple Shopping Cart plugin enables you to effortlessly add 'Add to Cart' buttons for your products or services directly on your website. This lightweight plugin transforms your WordPress site into a fully functional e-commerce platform, allowing you to sell products and services with ease.

With this plugin, your customers have the convenience of paying for their selected items using popular payment gateways such as PayPal and/or Stripe.

You can easily display the shopping cart on any post, page, or sidebar. The cart provides users with a clear view of their selected items, allowing them to adjust quantities or remove items effortlessly.

The plugin offers the newest/latest PayPal Commerce Platform (PPCP) checkout option. You can enable it in the settings menu of the plugin.

= Checkout Process Demonstration =
It offers a simple and seamless checkout process for your customers. To see a demonstration of how the checkout process works, please refer to the following video:

https://www.youtube.com/watch?v=JM8dQojDUI0

= Easily Create Products =
You will be able to create products by using shortcodes dynamically.

https://www.youtube.com/watch?v=dJgGdD-tZW4

If you have a responsive theme, the shopping cart's output will adapt seamlessly to ensure a mobile-friendly shopping experience.

Furthermore, this plugin provides a simple solution for selling digital products. To see a demonstration of how you can effectively sell your digital media files using the simple cart plugin, please refer to the following video:

https://www.youtube.com/watch?v=gPvXac_j_lI

= Engineered for a Lightweight Solution =
Designed as a lightweight solution with minimal lines of code and a streamlined set of options, this plugin ensures optimal site performance. Moreover, it is designed to be a low maintenance solution, minimizing the likelihood of frequent site disruptions caused by upgrades. With this plugin, you can enjoy a stable and hassle-free shopping cart functionality while maintaining the overall stability of your website.

Simple Shopping Cart Plugin, interfaces with the PayPal sandbox and Stripe testmode to allow for testing.

= Documentation =
For documentation, video tutorials, screenshots, support, and updates, please visit:

[Simple Shopping Cart Documentation](https://www.tipsandtricks-hq.com/ecommerce/wp-shopping-cart)
or
[Simple Shopping Cart Details Page](https://www.tipsandtricks-hq.com/wordpress-simple-paypal-shopping-cart-plugin-768)

= Features =

* Easily create "add to cart" button with options if needed (price, shipping, options variations). The cart's shortcode can be displayed on posts or pages.
* Use a function to add dynamic "add to cart" button directly in your theme.
* Minimal number of configuration items to keep the plugin lightweight.
* Sell any kind of tangible products from your site.
* Ability to sell services from your your site.
* Sell any type of media file that you upload to your WordPress site. For example: you can sell ebooks (PDF), music files (MP3), audio files, videos, photos, images etc.
* Your customers will automatically get an email with the media file that they paid for.
* Show a nicely formatted product display box on the fly using a simple shortcode.
* Option to enable terms and conditions for your customers to agree to before they checkout.
* Uses the newest/latest PayPal checkout option.
* Option to use the PayPal Commerce Platform Checkout option. You can enable it from the settings menu of the plugin.
* Option to use the smart payment buttons of PayPal. Allows the customers to checkout in a popup window (using a credit card, paypal or paypal credit).
* Your customers will be able to use the PayPal' Pay in 4 payment option (Buy Now Pay Later).
* You can use PayPal sandbox to do testing if needed (before you go live).
* Ability to offer the Stripe checkout option. Your customers can conveniently make credit card payments through the secure Stripe payment gateway.
* You can use Stripe testmode to do testing if needed (before going live).
* The Stripe checkout will display payment method options based on what you, as the merchant, have enabled in your Stripe account.
* You can offer a manual/offline payment option using the Manual Checkout feature.
* Ability to display the order summary on the 'Thank You' page. Refer to [this documentation](https://www.tipsandtricks-hq.com/ecommerce/displaying-order-summary-on-the-thank-you-page) for more details.
* The orders menu will show you all the orders that you have received from your site.
* Ability to configure an email that will get sent to your buyers after they purchase your product.
* Ability to configure a sale notification email that gets sent to the site admin when a customer purchase your item(s).
* Ability to configure discount coupons. Offer special discounts on your store/shop.
* You can create coupons and give to your customers. When they use coupons during the checkout they will receive a discount.
* Create discount coupons with an expiry date. The coupon code automatically expires after the date you set.
* Compatible with WordPress Multi-site Installation.
* Ability to specify SKU (item number) for each of your products in the shortcode.
* Ability to customize the add to cart button image and use a custom image for your purchase buttons.
* Ability to customize the add to cart button text via shortcode parameter on a per product basis.
* Track coupons with the order to see which customer used which coupon code.
* Ability to add a compact shopping cart to your site using a shortcode.
* Ability to show shopping cart with product image thumbnails.
* Ability to use a custom checkout page style.
* Ability to configure region based shipping additions.
* Store pickup option - let customers pick up orders from your store.
* Ability to use blocks to add the 'add to cart' button and the 'shopping cart' to your posts/pages/sidebar.
* Option to enable AJAX add to cart buttons for a smoother user experience.
* Option to hide the quantity field in the shopping cart. This can be useful for a site selling only digital products where the quantity is always 1.
* Works nicely with responsive WordPress themes.
* Can be translated into any language.
* and more...

= Shopping Cart Setup Video Tutorials =

There is a series of video tutorials to show you how to set up the shopping cart plugin on your site. 

Check the [video tutorials here](https://www.tipsandtricks-hq.com/ecommerce/wordpress-simple-shopping-cart-video-tutorial-969).

= Language Translations =

The following language translations are already available:

* English
* German
* Spanish
* French
* Breton
* Italian
* Japanese
* Polish
* Czech
* Hebrew
* Swedish
* Norwegian
* Danish
* Turkish
* Dutch
* Brazilian Portuguese

You can translate the plugin using [this documentation](https://www.tipsandtricks-hq.com/ecommerce/translating-the-wp-simple-shopping-cart-plugin-2627).

= Developers =
* If you are a developer and you need some extra hooks or filters for this plugin please let us know.
* [Github repository](https://github.com/Arsenal21/simple-wp-shopping-cart)

== Usage ==
#1) To add an 'Add to Cart' button for a product, simply add the following shortcode to a post or page next to the product. Replace PRODUCT-NAME and PRODUCT-PRICE with the actual name and price.

`[wp_cart_button name="PRODUCT-NAME" price="PRODUCT-PRICE"]`

#2) To add the shopping cart to a post or page (eg. checkout page) add the following shortcode to a post or page or use the sidebar widget to add the shopping cart to the sidebar. The shopping cart will only be visible in a post or page when a customer adds a product.

`[show_wp_shopping_cart]`

#3) Alternatively, you have the option to utilize the Gutenberg editor blocks provided by this plugin to conveniently insert the add to cart button and shopping cart in desired locations within your content.

Read the [documentation for using the blocks](https://www.tipsandtricks-hq.com/ecommerce/simple-shopping-cart-blocks)

#4) To insert the 'Add to Cart' button from a template or PHP file, you can utilize the following PHP function:

&lt;?php echo print_wp_cart_button_for_product('PRODUCT-NAME', PRODUCT-PRICE); ?&gt;

Replace PRODUCT-NAME and PRODUCT-PRICE with the actual name and price.

= Using Product Display Box =

Here is an exmaple shortcode that shows you how to use a product display box.

`[wp_cart_display_product name="My Awesome Product" price="25.00" thumbnail="http://www.example.com/images/product-image.jpg" description="This is a short description of the product"]`

Simply replace the values with your product specific data

= Using a compact shopping cart =

Add the following shortcode where you want to show the compact shopping cart:

`[wp_compact_cart]`

= Using Shipping =

To apply a shipping cost to your product, use the 'shipping' parameter. Below is an example of how to include it in a shortcode:

`[wp_cart_button name="Test Product" price="19.95" shipping="4.99"]`

Visit the [shipping setup documentation page](https://www.tipsandtricks-hq.com/ecommerce/wordpress-shopping-cart-how-the-shipping-cost-calculation-works-297) for more details.

= Using Variation Control (Product Variations) =

To enable variation control, use the variation parameter. Below is an example of how to include it in a shortcode:

`[wp_cart_button name="Test Product" price="25.95" var1="VARIATION-NAME|VARIATION1|VARIATION2|VARIATION3"]`

Example shortcode usage:

`[wp_cart_button name="Test Product" price="29.95" var1="Size|small|medium|large"]`

To add multiple variations to a product (such as a second or third variation), use the following format:

`[wp_cart_button name="Test Product" price="29.95" var1="Size|small|medium|large" var2="Color|red|green|blue"]`

To add variations with price modifiers to a product (so the selected variation can update the price), use the following format:

`[wp_cart_button name="Test Product" price="15.00" var1="Size|small|medium::5|large::10" var2="Color|red|green::2|blue::3" var3="Sleeve|short|full::5"]`


== Installation ==

1. Unzip and Upload the folder 'wordpress-paypal-shopping-cart' to the '/wp-content/plugins/' directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to Settings of this plugin and configure the options (for example: your email, Shopping Cart name, Return URL etc.)
4. Use the shortcode to add a product to a post or page where you want it to appear.

== Frequently Asked Questions ==

= Where can I find the documentation for this pluign? =
Visit the [documentation page here](https://www.tipsandtricks-hq.com/ecommerce/wp-shopping-cart) 

= Can this plugin be used to accept paypal payment for a service or a product? =
Yes
= Can this plugin be used to sell products and services using the Stripe payment gateway? =
Yes
= Does this plugin have shopping cart =
Yes
= Does this plugin have the option to use the new PayPal checkout option =
Yes. you can enable the new PayPal checkout option in the settings menu of the plugin.
= Can I enable terms and conditions for my customers to agree to before they checkout? =
Yes. you can enable terms and conditions in the settings menu of the plugin.
= Can the shopping cart be added to a checkout page? =
Yes
= Is the 'Add to Cart' button customizable? =
Yes
= Does this plugin use a return URL to redirect customers to a specified page after PayPal has processed the payment? =
Yes
= How can I add a buy button on the sidebar widget of my site? =
Check the documentation on [how to add buy buttons to the sidebar](https://www.tipsandtricks-hq.com/ecommerce/wordpress-shopping-cart-additional-resources-322#add_button_in_sidebar)
= Can I use this plugin to sell digital downloads? =
Yes. See the [digital download usage documentation](https://www.tipsandtricks-hq.com/ecommerce/wp-simple-cart-sell-digital-downloads-2468)
= Can I configure discount coupon with this shopping cart plugin? =
Yes. you can setup discount coupons from the "Coupon/Discount" interface of the plugin.
= Can I configure product sale notification so I get notified when a sale is made? =
Yes. You can configure sale notification from the "Email Settings" interface of the plugin.
= Can I modify the product box thumbnail image? =
Yes.
= Can I customize the format of the price display? =
Yes.
= Can the customers be sent to a cancel URL when they click "cancel" from the PayPal checkout page? =
Yes.
= Does this plugin have a Stripe Checkout option? =
Yes, you can configure the Stripe checkout option in the settings menu of the plugin.

== Screenshots ==

Visit the following page for screenshots:
https://www.tipsandtricks-hq.com/wordpress-simple-paypal-shopping-cart-plugin-768

== Upgrade Notice ==

None

== Changelog ==

= WIP - 5.3.9 =
- Stripe Checkout: added a new settings option to collect the customer's phone number on the Stripe checkout page. It is off by default. The phone number is saved with the order.
- Fixed the {phone} email tag being empty in the purchase emails of Stripe orders, and not being replaced when the sale notification email is resent or an order is marked as paid.
- Added the {phone} email tag to the lists of available tags in the email settings.
- Added a Phone column (the last one) to the orders CSV export in the Tools menu.

= 5.3.8 =
- PayPal checkout: a pending order is now completed when PayPal completes the payment (the PAYMENT.CAPTURE.COMPLETED webhook event): the order is marked as Paid and the purchase emails are sent. If PayPal denies the payment (PAYMENT.CAPTURE.DENIED), the order is marked as Denied. The seller gets an email when an order is saved as pending.
- PayPal checkout: the site's PayPal webhook is created, or its event types are updated after a plugin update, when an admin opens a dashboard page (with the PayPal checkout enabled and API credentials set; the site must use HTTPS). It is checked again when the API credentials or the site's URL change: another connected PayPal account gets its own webhook, and the webhook's URL follows the site's domain. A webhook that was deleted in the PayPal account is created again.
- Fixed backslashes being added before the quotes in the terms and conditions checkbox text each time the general settings were saved, which broke the link in the text. The same is fixed for the shopping cart title, the empty cart text and the add to cart button text.
- PayPal Standard: an order whose payment is pending at PayPal (for example an eCheck) is no longer deleted by the cleanup of old carts, so it is marked as Paid when the payment completes days later.
- PayPal Standard: when a payment notification cannot be verified because PayPal does not respond or returns an error, the site now answers with an error, so PayPal sends the notification again.
- PayPal Standard: the payment notification is now also checked against the order's total with the shipping and tax, not only the items' prices. An order paid without the shipping or tax (for example after the shipping or tax value in the PayPal form was changed) is no longer marked as Paid.
- Security fix: the search text of the Cart Orders screen could change the database query (SQL injection) when a logged-in admin opened a specially made link. The search now also finds an order by the customer's full name (first and last name together).
- Fixed the customer's phone number being erased when an order was saved in the admin dashboard.

= 5.3.7 =
- PayPal checkout: when PayPal holds a captured payment as pending (for example for a review), the order is now saved as Pending with the PayPal capture ID, and the buyer is sent to the Thank You page, which says that the payment confirmation is awaited. Before, the order wasn't saved, nothing was shown, and the PayPal buttons came back, so the buyer could pay again.
- PayPal checkout: a payment from a page opened before the order was placed (paid, or pending at PayPal) is no longer captured; the buyer is asked to reload the page.
- PayPal checkout: the error messages from the server are now shown to the buyer. Before, most of them were only logged in the browser console.
- Stripe Checkout: the payment return now checks that the Stripe checkout session was created for the visitor's cart, and that its payment hasn't already completed another order. Before, a paid checkout session could be reused to mark other orders as paid.
- The product name of an add to cart request can no longer contain the characters [, ], < or > (the same rule as for the product name in the shortcode). The shopping cart and the order summary also no longer run a shortcode that is in an item name (for example with the Shopping Cart block).

= 5.3.6 =
- The download links of digital products are no longer shown on the Thank You page, or in the payment instructions email, for a manual checkout order that isn't paid yet. They are sent when the order is marked as paid.
- The admin order actions (mark as paid, resend the sale email) now also check that the user can manage the orders.
- PayPal Standard orders now record what the buyer paid for, even if the buyer changes the cart (for example in another browser tab) before PayPal's payment notification arrives.
- An order that is already paid can no longer be changed by a cart update that was still in progress when the payment was recorded.
- PayPal Checkout (PPCP) now sends the product's item number to PayPal as the item SKU, so it shows in the PayPal transaction details.
- Fixed a "+" in a product name (for example from a variation price "+$5") becoming a space in the item names that the PayPal Standard payment notification passes to add-ons and the email filters.

= 5.3.5 =
- Fixed the Thank You page (with the order summary) not being created when the plugin is installed on a new site.
- Fixed an issue where a buyer who paid with PayPal Standard, but didn't return to the site afterwards, could add items to the already paid order. A new cart is now started instead.
- Fixed the applied coupon code not being saved on manual checkout orders.
- Fixed the From address missing in the manual checkout payment instructions email when the HTML email type is used.

= 5.3.4 =
- The saved cart data can no longer be changed to load other PHP classes (PHP object injection). Thanks to Patchstack for reporting this.
- Fixed an issue where spaces in a variation name were removed when a price modifier (::) was used.

= 5.3.3 =
- Security improvement: PayPal Standard payment notifications are now always checked against the PayPal email address in the plugin settings. The optional "Use Strict PayPal Email Address Checking" setting has been removed. Make sure this setting uses your PayPal account's primary email address, not an alias, or payments will not be marked as paid.
- Security improvement: Product prices are now only registered from published posts and pages created by an Editor or Administrator. Previews and drafts no longer register prices. Developers can change the required capability with the `wpsc_dynamic_product_register_capability` filter.
- The saved product price data is cleared once after this update and rebuilt as product pages are viewed. If your site uses page caching, clear the cache after updating.
- Improved security by escaping more output across the plugin.
- Fixed PayPal Standard checkout using the old cart items and total after a product was added with AJAX add to cart.
- Fixed a Stripe API error related to Stripe Managed Payments.
- Fixed an issue with the plugin's blocks in the block editor.
- Fixed a PHP deprecation warning when exporting orders to CSV.

= 5.3.2 =
- WordPress 7.1 shopping cart block compatibility update.

= 5.3.1 =
- Added new settings for the store pickup feature. [Store Pickup Documentation](https://www.tipsandtricks-hq.com/ecommerce/store-pickup-option-let-customers-pick-up-orders-from-your-store-5563)
- Fixed an admin settings UI issue related to WordPress version 7.

= 5.3.0 =
- Updated the language translation POT file.
- Updated the unique Cart ID generating code to use a more robust method.

= 5.2.9 =
- Added more disable funding options in the settings menu of the PayPal PPCP checkout.

= 5.2.8 =
- The deprecated PayPal Smart Checkout menu tab has been removed. If you were using it, switch to the new PayPal Checkout option. [See the setup guide](https://www.tipsandtricks-hq.com/ecommerce/paypal-ppcp-setup-and-configuration-5023)
- PayPal API connection related message updated to be more clear and informative.
- Gutenberg Block API v3 related console warning fixed.
- Fixed a small JS related issue for the cart.

= 5.2.7 =
- Added a new settings option that can be used to specify the default PayPal locale for the PayPal Commerce Platform Checkout option.
- A small CSS update in the orders menu for WordPress 7.0.

= 5.2.6 =
- Added output escaping to the new PayPal API settings interface fields.

= 5.2.5 =
- Improved the Stripe post-checkout handling code to prevent a potential issue with some server configurations.
- Added output escaping to the 'wpsc_display_product' shortcode parameters.

= 5.2.4 =
- Added a new feature to auto send invoices to customers for Stripe checkout.
- Fixed an issue with the new AJAX add to cart feature when a button image is used.

= 5.2.3 =
- Added a new feature to enable AJAX add to cart buttons. [view documentation](https://www.tipsandtricks-hq.com/ecommerce/using-ajax-add-to-cart-buttons)

= 5.2.2 =
- Added a new hook for the IP address so it can be customized if needed. The new filter hook is 'wpsc_get_user_ip_address'.
- The 'custom_fields' email merge tags support added for manual checkout instruction emails.

= 5.2.1 =
- PayPal PPCP Checkout related improvements (the custom var data is added to the ipn_data array correctly).
- Github repository link added in the readme file so developers can contribute to the plugin.
- Fixed an issue with the {custom_fields} merge tag when using it with the newly added 'resend sale notification' feature.

= 5.2.0 =
- Added a link to the newly introduced tax feature's documentation on the Tax Settings menu for easier access.
- Renamed the plugin from 'WordPress Simple Shopping Cart' to 'Simple Shopping Cart' to avoid potential trademark issues and better reflect the plugin's core purpose and functionality.

= 5.1.9 =
- The PHP error related to coupon functionality has been resolved.

= 5.1.8 =
- Updated the 'Enable Sandbox' option label and description to make them more descriptive and clear.
- Code refactoring to improve the variable names to be more descriptive and consistent with the plugin's shortname.

= 5.1.7 =
- PHP 7.4 compatibility update.

= 5.1.6 =
- Tweaked the newly added feature's code to be PHP 7.4 compatible.

= 5.1.5 =
- New feature added to specify price modifications for product variations. This allows you to adjust the base price of a product based on the selected variation option. [Variation Documentation](https://www.tipsandtricks-hq.com/ecommerce/simple-cart-setting-up-product-variations-4901)
- Added the Turkish language translation file.
- New js event listener 'wpscOnManualCheckoutSubmit' added. It triggers on manual checkout form submit.
- New filter hook 'wpsc_before_manual_checkout_form_submit' added. This will allow adding contents befor the manual checkout submit button.
- New action hook 'wpsc_manual_payment_checkout' added. It triggeres after manual checkout form submit on server site.
- Added a new setting to hide the country field in the manual checkout form.
- Added an optional phone number field to the manual checkout form.
- New tax and tax by region feature added.
- Product thumbnail is now optional in 'wpsc_display_product' shortcode.
- Some code refactored.

= 5.1.4 =
- Refactored Cart ID handling for improved security.
- Added sanitization for cart button shortcode parameters.
- Added sanitization to the cart quantity update function to prevent negative quantity values.
- Improved the dynamic products to be able to handle variations.
- Added a warning message that appears when the Stripe gateway is enabled but the public key is not properly configured.
- CSS class names for coupon success message updated to be more specific.

= 5.1.3 =
- Updated the German language file. Thanks to Roland Stumpp for submitting the updated file.
- New dynamic product feature added to protect the download file url.
- The add to cart button's price validation code has been improved.
- Fixed a 'nonce' field issue with the manual checkout feature.
- Updated translatable strings in the JavaScript file.

= 5.1.2 =
- Added Manual/offline Checkout feature. [view documentation](https://www.tipsandtricks-hq.com/ecommerce/simple-shopping-cart-enabling-manual-offline-checkout)
- Old/unused ajax handler hook using the old plugin prefix has been removed.
- Updated the timeout value of the PayPal PPCP token creation API request to 60 seconds.
- Added a filter hook 'wpsc_paypal_api_request_timeout' to allow customization of the PayPal PPCP API request timeout value.
- File url option in the 'Product Box' block has been repositioned.
- Added a new option to 'Resend Sale Notification Email' in order details page.

= 5.1.1 =
- Refactored the hook names to make it match the plugin's shortname.
- Added a check so if the cart contains reference to an old class, it will reset it to prevent a fatal error.

= 5.1.0 =
- This release focuses on code cleanup and optimization improvements.
- If you see any issue with this update, please roll back to the previous version and let us know.
- Here is a download link to the previous version: [Download Version 5.0.9](https://downloads.wordpress.org/plugin/wordpress-simple-paypal-shopping-cart.5.0.9.zip)
- Refactored the cart class name to make it match the plugin's shortname.
- Refactored the static JavaScript filename to match the plugin's shortname.
- Refactored the static CSS filename to match the plugin's shortname.

= 5.0.9 =
- Removed the deprecated function 'wspsc_check_and_start_session'
- Added the global cart_id variable to the cart class.

= 5.0.8 =
- Added CSS class for the cart change/update quantity message so custom CSS can be applied to it.
- Added output escaping to some of the shortcode parameters.
- Language translation POT file updated.

= 5.0.7 =
- Added a new feature to display the order summary on the 'Thank You' page after checkout. Refer to [this documentation](https://www.tipsandtricks-hq.com/ecommerce/displaying-order-summary-on-the-thank-you-page) for more details.
- The 'Thank you' page gets created automatically at plugin install time.
- Added a new feature to use the Stripe automatic tax feature for Stripe checkout.
- New filter hook added 'wpsc_custom_postage_cost' to allow custom postage cost calculation.

= 5.0.6 =
- Option to hide the quantity field in the cart. This can be useful for a site selling only digital products where the quantity is always 1.
- Added a new option to empty the shopping cart from the cart page.
- The remove item icon in the cart now uses an SVG icon for better performance.
- The Stripe checkout will show the payment method options based on what the merchant has enabled in their Stripe account.
- The Stripe API version for creating Stripe checkout session has been updated to the latest version.
- Added an option to enable HTML email for the notification emails.

= 5.0.5 =
- New option in the settings menu to force collect customer's shipping address for stripe checkout.
- Fixed an issue with the quote character in the shipping variation settings.
- Updated the language POT file.
- Added blueprint.json file to enable plugin preview feature of WordPress.

= 5.0.4 =
- Updated the PPCP JavaScript SDK loading code to improve the race condition that may occur on some sites.
- Language translation POT file updated.
- The shipping region based shipping amount feature now list the countries in alphabetical order.
- Added a notice in the admin interface to inform the users about switching from PayPal Smart checkout to the PayPal PPCP checkout.

= 5.0.3 =
- Added a new shipping amount additions by region feature.
- The shipping related settings have been moved to a new tab in the settings menu.
- Added more error logging messages for the PayPal Commerce Platform Checkout option.
- Updated the reset_wp_cart query after checkout redirection.
- Fixed a price calculation issue with the stripe checkout.

= 5.0.2 =
- Added the 'category' parameter in the PPCP API call.
- Fixed an issue with the variations not working with the product name character support enhancement that we added in the previous version.

= 5.0.1 =
- Added a 'digital' parameter in the shortcode to specify a digital product.
- The shipping preference is set based on the 'digital' parameter in the PayPal Commerce Platform Checkout option.
- The product name will support more special characters and foreign characters.
- Added a utility function to check for special characters in the product name.

= 5.0.0 =
- Added the New PayPal Commerce Platform Checkout option. You can enable it from the settings menu of the plugin.
- Added a feature to enable Terms and conditions in the shopping cart.
- Renamed the 'Advanced Settings' tab to 'PayPal Smart Checkout'.
- PayPal has deprecated the Smart Checkout option and replaced it with the new PayPal Commerce Platform Checkout option. The new checkout option is now available in the plugin.
- New utility function added for logging debug array.
- The 'payment gateway' that is used for a transaction is also displayed in the order details page.
- Reorganized some of the files in the plugin.

= 4.7.2 =
- Output escaping & sanitization added to checkout page redirection url.

= 4.7.1 =
- Shows the string "Item" for 1. Show the string "Items" for 0 or more than 1.
- Updated the help text for the sandbox mode option to include Stripe testmode.
- PHP8 related update for the shipping calculation in the cart.
- Added a new option to enable shopping cart anchor.
- Added CSS class to the shopping cart title.

= 4.7.0 =
- Unique names for debug log file name.
- Updated the translation POT file.
- Added a CSS wrapper class to the product box shortcode output.
- Added documentation for using the blocks in the new WordPress editor.

= 4.6.9 =
- Shopping Cart block inserter related: fixed a rendering issue when both a shortcode and a block inserter is used with the smart checkout option.
- Issue with "Collect Customer Input" addon's form validation and smart PayPal checkout button fixed.
- Jquery loading issue fixed.

= 4.6.8 =
- Stripe payment gateway: fixed a rounding issue with the base shipping amount.

= 4.6.7 =
- The general settings menu items have been reorganized into two separate sections: PayPal Settings and Shopping Cart Settings.
- Issue using quotes in the block attribute fields has fixed.
- Moved the 'Disable Standard PayPal Checkout' option to the general settings so it can work in combination with the Stripe checkout settings.
- Fixed the per checkout shipping amount issue with the newly added Stripe checkout option

= 4.6.6 =
- Added Stripe payment gateway checkout option. The Stripe checkout option can be enabled in the settings menu.
- Improvements to stop a hash error when the product name contains a special character.
- Three new gutenberg blocks (Add-to-Cart, Product Box and Shopping Cart) added.

= 4.6.5 =
- Reworked the main cart function to use a class instead of PHP session. This is part of a series of improvements that we are making to the plugin.
- Optimized the saving of the cart to the order post meta.
- The custom field values are saved to the order post meta instead of session.
- Although the upgrade is designed to be seamless and compatible with older versions, significant changes have been made in this version. Therefore, it is advisable to back up your site before proceeding with the upgrade.

= 4.6.4 =
- The CSV export now directly streams the CSV file to the browser so you can save/download the exported orders data directly to your PC.

= 4.6.3 =
- Added a new method to retrieve the current page URL for better server compatibility.
- Added a new filter hook.

= 4.6.2 =
- Easy shortcode copy and paste option in the settings.
- Added output escaping to the [wp_cart_button] shortcode.

= 4.6.1 =
- Apply floatval to shipping amount (if used) to prevent an error in PHP8 system.

= 4.6.0 =
- Compatibility with Batcache system.

= 4.5.9 =
- Collect and save address line 2 (if available) for PayPal Smart checkout option.

= 4.5.8 =
- PHP 8.1 related compatibility update.

= 4.5.7 =
- Cart widget PHP notice fixed for PHP8.

= 4.5.6 =
- WP 5.9 Compatibility. Fixed the cart widget in the widgets menu.

= 4.5.5 =
- Fixed a rounding issue with applying discount coupon to the cart.

= 4.5.4 =
- Fixed an issue with the paypal smart checkout option sometimes giving an error "Order ID does not exist".

= 4.5.3 =
- WP 5.6.1 compatibility update.

= 4.5.2 =
- JQuery UI CSS library is now included inside the plugin.
- Added more input sanitization.
- Added an option in the settings to disable the price check validation. Some admins prefer to have this check turned off.

= 4.5.1 =
- If your site uses caching, empty the cache after you upgrade the plugin (to delete stale cached data).
- Improved the price hash compare function. Thanks to @XshIsMe.
- Added Spanish language translation files.

= 4.5.0 =
- Added a new action hook to allow affiliate plugin integration with the PayPal smart checkout option.
- The compact cart shortcode output can be translated fully.
- Completed testing on WP 5.5

= 4.4.9 =
- Smart Checkout fix with certain coupon code application (some discount amount was giving an invalid amount error).
- Added link to smart checkout setup documentation.

= 4.4.8 =
- Added CSS class to the remove item table data.
- Updated the code related to quantity change (using the up/down arrows) to work better.
- Fix: Undefined index notices.
- Added a new utility function to write to log file.

= 4.4.7 =
- Fixed the "Order ID does not exist in IPN Notification" issue with smart paypal checkout option for some sites.

= 4.4.6 =
- Changed the quantity input field to be a "number" type field. Customers will be able to change the number value easily.
- The session for the shopping cart is only started on the front-end.

= 4.4.5 =
- Fixed issues with custom fields when using Collect Customer Input addon.

= 4.4.4 =
- More texts are now translatable. POT file updated.
- Added more filter hooks so the customer Input addon fields are now exported to CSV as well.

= 4.4.3 =
- Added button customization options (in the PayPal Smart Checkout Settings) for the smart paypal checkout button.

= 4.4.2 =
- Added PayPal smart button configuration documentation
  https://www.tipsandtricks-hq.com/ecommerce/enabling-smart-button-checkout-setup-and-configuration-4568

= 4.4.1 =
- Added a new checkout option that uses the smart PayPal payment button. You can enable it from the PayPal Smart Checkout Settings menu.
- Added Breton language files. Thanks to Florian for submitting the language files.

= 4.4.0 =
- The order date is now included in the exported CSV file.
- Updated the German language file. Thanks to Oliver Juwig.
- Updated some CSS code to not show border in the cart.
- Updated the checkout button image.

= 4.3.9 =
- The note to seller field has been removed as it is no longer supported by PayPal.

= 4.3.8 =
- The settings menu has been moved to a new menu called "Simple Cart" in the admin dashboard.
- The coupons tab has been moved to a separate menu item under the "Simple Cart" admin menu.
- Added a new email merge tag for the sale notification emails. The new tag is {order_id}
- Added github repository link in the readme file.
- Added couple of filter hooks in the shopping cart display function.
- The delete coupon link color has been changed to red.

= 4.3.7 =
- Added Russian Ruble currency to the currency dropdown option.
- Added CSS class to the quantity input field in the cart.
- Copied the nextgen gallery template to the root folder.
- The email merge tags can now be used in the sale notification email subject.
- Added a new parameter (button_text) for the add to cart button shortcode. This parameter can be used to specify a custom button text for the add to cart button. Usage instructions at the following page:
https://www.tipsandtricks-hq.com/ecommerce/simple-shopping-cart-customize-the-add-to-cart-button-text-via-shortcode-4383

= 4.3.6 =
- There is now a basic shortcode inserter for this plugin in the wp post/page editor.
- The cart orders search functionality can now search records using customer's email and name.
- Added CSS classes to the variation drop-downs.
- CSS optimization in the settings interface of the plugin.

= 4.3.5 =
- The deprecated page styles field has been replaced with an image URL field in the settings. 
- The Image URL field can be used to specify an image/logo URL that will be displayed in the paypal checkout page.

= 4.3.4 =
- All the paypal supported currency codes are shown as a dropdown option in the plugin settings.
- Currency code value in the settings is automatically converted to uppercase string if the user mistakenly enters a lowercase string.

= 4.3.3 =
- Fix for paypal adding "+" character between words in the item name parameter.

= 4.3.2 = 
- Bugfix for the new custom field change.

= 4.3.1 =
- Custom field values will now be urlencoded.

= 4.3.0 =
- Added Brazilian Portuguese Language translation to the plugin. The translation file was submitted by Fabio Goncalves.
- If the total shipping cost in the cart is 0 then the plugin will send a flag to paypal to not prompt for shipping address during checkout.

= 4.2.9 =
- Added a new option to export all the orders data to a CSV file. This new option can be found under the Simple Cart Settings -> Tools menu.
- Added a new filter (wspsc_paypal_ipn_notify_url) to allow overriding of the PayPal IPN notify URL.
- Added a new compact cart shortcode that uses a different style. Read the following page to find out how it works:
  https://www.tipsandtricks-hq.com/ecommerce/simple-cart-showing-a-compact-shopping-cart-2925

= 4.2.8 =
- Fixed an issue with the {payer_email} tag not working in the buyer notification email.

= 4.2.7 =
- Added a new filter for the cart icon image (wspsc_cart_icon_image_src). It can be used to customize the cart icon image.
- Added escaping for the cart link parameter.

= 4.2.6 =
- Added a new email merge tag for phone number (when available). The new email tag is {phone}. Note that the phone number is an optional field on PayPal checkout page. So it may not be present if the customer doesn't enter a phone number during the checkout.
- Added a new shortcode parameter (thumb_alt) for the product box shortcode. It can be used to specify an alt tag for the product thumbnail image.
- Added url_decode in the cart link parameter. So the link works even when the URL contains foreign characters.

= 4.2.5 =
- Minor update for backwards compatibility with an old shortcode using variation.

= 4.2.4 =
- Added a new filter for the checkout button image. It can be used to specify a custom button image for the checkout button.
  Example code: https://www.tipsandtricks-hq.com/ecommerce/customize-the-paypal-checkout-button-image-4026
- Incomplete old cart orders will now be automatically cleaned by the plugin.
- Made some improvements to the PayPal IPN validation code. It is fully compatible with the upcoming PayPal IPN changes.

= 4.2.2 =
- Minor update for backwards compatibility with an old shortcode.
- WordPress 4.5 compatibility.

= 4.2.1 =
- Added backwards compatibility for the old shortcodes. So the old add to cart button shortcodes will continue to work as usual.

= 4.2.0 =
- Added an option in the settings to disable nonce check for the add to cart button. 
This is useful for some sites that are using caching. Otherwise 48 hour old cached pages will have stale nonce and the nonce security check will fail.
If you are using a caching solution on your site and having issue with nonce security check failing, then enable this option from the settings.

= 4.1.9 =
- Added more sanitization and validation on POST/GET/REQUEST data.

= 4.1.8 =
- Added a new filter in the cart (wspsc_cart_extra_paypal_fields) that will allow you to add extra hidden fields for the PayPal cart checkout.
- Deleted the local copy of the Spanish language file so the plugin loads the language file from translate.wordpress.org.
- Deleted the local copy of the Italian language file so the plugin loads the language file from translate.wordpress.org.
- Deleted the local copy of the Swedish language file so the plugin loads the language file from translate.wordpress.org.
- Deleted the local copy of the Turkish language file so the plugin loads the language file from translate.wordpress.org.
- Improved the add to cart price validation code against potential vulnerability.

= 4.1.7 =
- Added a new text field in the settings - Cancel URL.
- Debug log file has been renamed to "ipn_handle_debug.txt".
- Added CSS class to the plain text add to cart button so it can be customized via custom CSS code.

= 4.1.6 =
- Fixed an issue where post payment price validation would fail for a transaction with a discount coupon.

= 4.1.5 =
- Added CSS classes to all the "tr" elements in the cart.
- Added alt tag to all the images and icons in the cart.
- Added Dutch Language translation to the plugin. The Turkish translation file was submitted by Boye Dorenbos.
- Added a new email tag {address} that can be used in the notification email to include the buyers address.

= 4.1.4 =
- Our plugin is being imported to translate.wordpress.org. Changed the plugin text domain so it can be imported into translate.wordpress.org.
- Fixed an issue with an email shortcode not working in the buyer email body.

= 4.1.3 =
- Updated the WP_Widget initialization to use PHP5 style constructor.
- There is a bug in WordPress 4.3 for the widgets which prevents the sidebar widget from working. WordPress 4.3.1 will fix this.
In the meantime you can use the following to show the shopping cart widget to the sidebar:
https://www.tipsandtricks-hq.com/ecommerce/adding-shopping-cart-to-the-sidebar-of-wordpress-site-3073

= 4.1.2 =
- Added a class to the cart header image element.
- Removed an extra <br> tag from the cart output.
- Plugin is now compatible with WordPress 4.3.
- Added another extra check to the price validation code.

= 4.1.1 =
- Updated constructor methods in classes with PHP 5 style constructors.

= 4.1.0 =
- Removed "v" from the version number.
- Added robust price validation checks.

= 4.0.9 =
- Changed the input slug of "product" name to be more specific.

= 4.0.8 =
- Added Turkish Language translation to the plugin. The Turkish translation file was submitted by Vural Pamir.
- WordPress 4.2 compatibility

= 4.0.7 =
- The cart stylesheet file now uses the 'wp_enqueue_scripts' hook
- Added a new shortcode parameter (thumb_target) which can be used to specify a target URL for the product thumbnail image
- Coupon codes are now case-insensitive.
- Updated the Italian language file.

= 4.0.6 =
- Added an email tag to include the coupon code used in the notification email.
- Added an extra check to prevent a debug notice message from showing when the cart is reset.
- WordPress 4.1 compatibility.

= 4.0.5 = 
- Added two new filters to allow dynamic modification of the buyer and seller notification email body (just before the email is sent).
- Added a new filter so the orders menu viewing permission can be overridden by an addon.
- Added Danish Language translation to the plugin. The Danish translation file was submitted by Steve Jorgensen.
- Added a function to strip special characters from price parameter in the shortcode.

= 4.0.4 =
- Added some new email tags to show Transaction ID, Purchase Amount and Purchase Date (check your email settings field for details).
- Made some improvements to the PayPal IPN validation code.

= 4.0.3 =
- Fixed a few notices in the settings menu when run in debug mode.
- Fixed a warning notice on the front end when run in debug mode.

= 4.0.2 =
- Added a new option so you can store your custom language file for this plugin in a folder outside the plugin's directory.
- Added the following two new filters to allow customization of the add to cart button:
  wspsc_add_cart_button_form_attr
  wspsc_add_cart_submit_button_value
- Added Text Domain and Domain Path values to the plugin header.
- Added Norwegian language translation to the plugin. The Swedish translation file was submitted by Reidar F. Sivertsen.
- Added some security checks a) to make sure that the payment is deposited to the email specified in the settings  b) to block multiple payment notifications for the same transaction ID
- Buyer's contact phone number is now also saved with each order (given you have enabled it).
- Added the following new filter to allow customization of the product box shortcode:
  wspsc_product_box_thumbnail_code

= 4.0.1 =
- Added a new filter to format the price in the shopping cart. Example usage: 
  https://www.tipsandtricks-hq.com/ecommerce/customizing-price-amount-display-currency-formatting-3247
- WordPress 4.0 compatibility.

= 4.0.0 =
- Changed the permission on the orders menu so it is only available to admin users from the backend.
- Made some enhancement around the PHP session_start function call.
- Added an extra check to prevent direct access to the cart file.
- Added expiry date field in the discount coupon. You can now create discount coupons with an expiry.

= 3.9.9 =
- Added a new feature that allows you to show the product thumbnail image in the shopping cart. Use "show_thumbnail" parameter in the shopping cart shortcode for this.
- Added Swedish language translation to the plugin. The Swedish translation file was submitted by Felicia.
- Fixed a minor bug with the checkout page style feature.
- Added a new filter for the item name field in the shopping cart.
- Made some minor CSS improvements for the cart output.
- The {product_details} email shortcode will now show the full amount of the item (instead of the individual item amount).

= 3.9.8 =
- Added Hebrew Language translation to the plugin. The Hebrew translation file was submitted by Sagi Cooper.
- Added extra condition to address the "Invalid argument supplied" error that a few users were getting.

= 3.9.7 =
- Added a new feature to open the checkout page in a new tab/window when user clicks the checkout button.
- Updated the Cart Orders menu icon to use a slightly better looking dashicon.
- Added a new filter to allow modification of the custom field value. Filter name is wpspc_cart_custom_field_value
- Added a new action hook after the PayPal IPN is processed. This will allow you to do extra post payment processing task for your orders. Hook name wpspc_paypal_ipn_processed
- Made some improvements to some of the shopping cart icons (cart and delete item icons have been updated). 
- Cart output will work with a responsive theme.

= 3.9.6 =
- Added Czech Language translation to the plugin. The Czech translation file was submitted by Tomas Sykora.
- Added a new option/feature to specify a custom paypal checkout page style name. The plugin will use the custom checkout page style if you specify one.
- Each order now also shows the shipping amount in the order managment interface.

= 3.9.5 =
- Added a new feature that lets you (the site admin) configure a sale notification email for the admin. When your customer purchase a product, you get a notification email. Activate this feature from the "Email Settings" interface of the plugin.
- Added Polish language translation to the plugin. The Polish langage translation file was submitted by Gregor Konrad.
- Fixed a minor issue with custom button images that uses HTTPS URL.
- Added more CSS classes in the shopping cart so you can apply CSS tweaks easily.

= 3.9.4 =
- Fixed a minor bug in the new compact cart shortcode [wp_compact_cart]

= 3.9.3 =
- Added a new feature to show a compact shopping cart. You can show the compact shopping cart anywhere on your site (example: sidebar, header etc).
- Language translation strings updated. Translation instruction here - http://www.tipsandtricks-hq.com/ecommerce/translating-the-wp-simple-shopping-cart-plugin-2627
- Added a new function for getting the total cart item quantity (wpsc_get_total_cart_qty).
- Added a new function to get the sub total amount of the cart (wpsc_get_total_cart_sub_total).

= 3.9.2 =
- Added an option to specify a custom button image for the add to cart buttons. You can use the "button_image" parameter in the shortcode to customize the add to cart button image.
- Coupon code that is used in a transaciton will be saved with the order so you can see it in the back end.

= 3.9.1 =
- WP 3.8 compatibility

= 3.9.0 and 3.8.9 =
- WP Super Cache workaround - http://www.tipsandtricks-hq.com/ecommerce/wp-shopping-cart-and-wp-super-cache-workaround-334
- Added a new shortcode argument to specify a SKU number for your product.
- Fixed a few debug warnings/notices
- Added Italian language file

= 3.8.8 =
- Added a discount coupon feature to the shopping cart. You can now configure discount coupon via the Simple cart settings -> Coupon/Discount menu
- View link now shows the order details
- fixed a bug where the shipping price wasn't properly showing for more than $1000
- WordPress 3.7 compatibility

= 3.8.7 =
- Changed a few function names and made them unique to reduce the chance of a function name conflict with another plugin.
- Added a new option in the plugin so the purchased items of a transaction will be shown under orders menu
- Payment notification will only be processed when the status is completed.

= 3.8.6 =
- Updated the broken settings menu link
- Updated the NextGen gallery integration to return $arg1 rather than $arg2

= 3.8.5 =
- Added an email settings menu where the site admin can customize the buyer email that gets sent after a transaction
- Also, added the following dynamic email tags for the email body field:

{first_name} First name of the buyer
{last_name} Last name of the buyer
{product_details} The item details of the purchased product (this will include the download link for digital items).

= 3.8.4 =
- Fixing an issue that resulted from doing a commit when wordpress.org plugin repository was undergoing maintenance

= 3.8.3 =
- Improved the settings menu interface with the new shortcode usage instruction.

Full changelog for all versions can be found at the following URL:
http://www.tipsandtricks-hq.com/ecommerce/?p=319
