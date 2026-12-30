<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function show_wp_cart_stripe_settings_page()
{

    if (!current_user_can('manage_options')) {
        wp_die('You do not have permission to access the settings page.');
    }

    if (isset($_POST['wpspc_stripe_settings_update'])) {
        $nonce = $_REQUEST['_wpnonce'];
        if (!wp_verify_nonce($nonce, 'wpspc_stripe_settings_update')) {
            wp_die('Error! Nonce Security Check Failed! Go back to stripe settings menu and save the settings again.');
        }

        $enable_stipe_checkout     = filter_input(INPUT_POST, 'wpspc_enable_stripe_checkout', FILTER_SANITIZE_NUMBER_INT);

        $live_publishable_key             = sanitize_text_field($_POST['wpspc_stripe_live_publishable_key']);
        $test_publishable_key             = sanitize_text_field($_POST['wpspc_stripe_test_publishable_key']);
        $live_secret_key             = sanitize_text_field($_POST['wpspc_stripe_live_secret_key']);
        $test_secret_key             = sanitize_text_field($_POST['wpspc_stripe_test_secret_key']);

        $wpsc_stripe_allowed_shipping_countries = !empty($_POST['wpsc_stripe_allowed_shipping_countries']) ? sanitize_text_field(stripslashes($_POST['wpsc_stripe_allowed_shipping_countries'])) : "US, GB, CA, AU";
        $wpspc_stripe_button_image_url             = sanitize_text_field($_POST['wpspc_stripe_button_image_url']);


        update_option('wpspc_enable_stripe_checkout', $enable_stipe_checkout);
        update_option('wpspc_stripe_live_publishable_key', $live_publishable_key);
        update_option('wpspc_stripe_live_secret_key', $live_secret_key);
        update_option('wpspc_stripe_test_publishable_key', $test_publishable_key);
        update_option('wpspc_stripe_test_secret_key', $test_secret_key);
        update_option('wpspc_stripe_collect_address', (isset($_POST['wpspc_stripe_collect_address']) && $_POST['wpspc_stripe_collect_address']!='') ? 'checked="checked"':'' );
        update_option('wpsc_stripe_collect_shipping_address', (isset($_POST['wpsc_stripe_collect_shipping_address']) && $_POST['wpsc_stripe_collect_shipping_address']!='') ? 'checked="checked"':'' );
        update_option('wpsc_stripe_collect_phone_number', (isset($_POST['wpsc_stripe_collect_phone_number']) && $_POST['wpsc_stripe_collect_phone_number']!='') ? 'checked="checked"':'' );
        update_option('wpsc_enable_stripe_automatic_tax', (isset($_POST['wpsc_enable_stripe_automatic_tax']) && !empty($_POST['wpsc_enable_stripe_automatic_tax'])) ? 'checked="checked"':'' );
        update_option('wpsc_stripe_allowed_shipping_countries', $wpsc_stripe_allowed_shipping_countries );
        update_option('wpsc_auto_send_receipt_and_invoices', (isset($_POST['wpsc_auto_send_receipt_and_invoices']) && !empty($_POST['wpsc_auto_send_receipt_and_invoices'])) ? 'checked="checked"':'' );

        update_option('wpspc_stripe_button_image_url', $wpspc_stripe_button_image_url);

        echo '<div id="message" class="updated fade"><p><strong>';
        echo 'Stripe Settings Updated!';
        echo '</strong></p></div>';
    }

    if (get_option('wpspc_stripe_collect_address')){
        $wpspc_stripe_collect_address = 'checked="checked"';
    }
    else{
        $wpspc_stripe_collect_address = '';
    }

    if (get_option('wpsc_stripe_collect_shipping_address')){
        $wpsc_stripe_collect_shipping_address = 'checked="checked"';
    }
    else{
        $wpsc_stripe_collect_shipping_address = '';
    }

    if (get_option('wpsc_stripe_collect_phone_number')){
        $wpsc_stripe_collect_phone_number = 'checked="checked"';
    }
    else{
        $wpsc_stripe_collect_phone_number = '';
    }

	if (get_option('wpsc_enable_stripe_automatic_tax')){
		$wpsc_enable_stripe_automatic_tax = 'checked="checked"';
	} else{
		$wpsc_enable_stripe_automatic_tax = '';
	}

	if (get_option('wpsc_auto_send_receipt_and_invoices')){
		$wpsc_auto_send_receipt_and_invoices = 'checked="checked"';
	} else{
		$wpsc_auto_send_receipt_and_invoices = '';
	}

    $wpsc_stripe_allowed_shipping_countries = get_option('wpsc_stripe_allowed_shipping_countries');

    //Show the documentation message
    wpsc_settings_menu_documentation_msg();
    ?>

    <form method="post" action="">
        <?php wp_nonce_field('wpspc_stripe_settings_update'); ?>
        <input type="hidden" name="info_update" id="info_update" value="true" />

        <div class="postbox">
            <h3 class="hndle">
                <label for="title"><?php esc_html_e("Stripe Checkout Settings", "wordpress-simple-paypal-shopping-cart"); ?></label>
            </h3>
            <div class="inside">

                <table class="form-table">

                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Enable Stripe Checkout", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td><input type="checkbox" name="wpspc_enable_stripe_checkout" value="1" <?php echo get_option('wpspc_enable_stripe_checkout') ? ' checked' : ''; ?> />
                            <span class="description">
                                <?php
                                esc_html_e("To learn how to enable Stripe, please refer to ", "wordpress-simple-paypal-shopping-cart");
                                echo '<a href="https://www.tipsandtricks-hq.com/ecommerce/simple-shopping-cart-enabling-stripe-checkout" target="_blank">' . esc_html__("the documentation", "wordpress-simple-paypal-shopping-cart") . '</a>.';
                                ?>
                            </span>

                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Live Publishable Key", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td><input type="text" name="wpspc_stripe_live_publishable_key" size="100" value="<?php echo esc_attr(get_option('wpspc_stripe_live_publishable_key')); ?>" />
                            <span class="description"><?php esc_html_e("Enter your live Publishable Key.", "wordpress-simple-paypal-shopping-cart"); ?></span>
                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Live Secret Key", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td><input type="text" name="wpspc_stripe_live_secret_key" size="100" value="<?php echo esc_attr(get_option('wpspc_stripe_live_secret_key')); ?>" />
                            <span class="description"><?php esc_html_e("Enter your live Secret Key.", "wordpress-simple-paypal-shopping-cart"); ?></span>
                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Test Publishable Key", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td><input type="text" name="wpspc_stripe_test_publishable_key" size="100" value="<?php echo esc_attr(get_option('wpspc_stripe_test_publishable_key')); ?>" />
                            <span class="description"><?php esc_html_e("Enter your test Publishable Key.", "wordpress-simple-paypal-shopping-cart"); ?></span>
                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Test Secret Key", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td><input type="text" name="wpspc_stripe_test_secret_key" size="100" value="<?php echo esc_attr(get_option('wpspc_stripe_test_secret_key')); ?>" />
                            <span class="description"><?php esc_html_e("Enter your test Secret Key.", "wordpress-simple-paypal-shopping-cart"); ?></span>
                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Collect Billing Address on Stripe Checkout Page", "wordpress-simple-paypal-shopping-cart");?></th>
                        <td><input type="checkbox" name="wpspc_stripe_collect_address" value="1" <?php checked( ! empty( $wpspc_stripe_collect_address ), true );?> />
                        <span class="description"><?php esc_html_e("If this option is checked, customers will be required to enter their billing address on Stripe during the checkout process.", "wordpress-simple-paypal-shopping-cart")?></span></td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Collect Shipping Address on Stripe Checkout Page", "wordpress-simple-paypal-shopping-cart");?></th>
                        <td><input type="checkbox" name="wpsc_stripe_collect_shipping_address" value="1" <?php checked( ! empty( $wpsc_stripe_collect_shipping_address ), true );?> />
                        <span class="description"><?php esc_html_e("If this option is checked, customers will be required to enter their shipping address on Stripe during the checkout process.", "wordpress-simple-paypal-shopping-cart")?></span></td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Collect Phone Number on Stripe Checkout Page", "wordpress-simple-paypal-shopping-cart");?></th>
                        <td><input type="checkbox" name="wpsc_stripe_collect_phone_number" value="1" <?php checked( ! empty( $wpsc_stripe_collect_phone_number ), true );?> />
                        <span class="description"><?php esc_html_e("If this option is checked, a required phone number field is added to the Stripe checkout page. The phone number is saved with the order.", "wordpress-simple-paypal-shopping-cart")?></span></td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Allowed countries for shipping", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td><input type="text" name="wpsc_stripe_allowed_shipping_countries" size="100" value="<?php echo esc_attr($wpsc_stripe_allowed_shipping_countries); ?>" />
                        <div class="description">
                            <span><?php esc_html_e("Enter the countries that are allowed for shipping by specifying their two-letter ISO country codes separated by comma. For example: US, UK, CA, AU etc.", "wordpress-simple-paypal-shopping-cart"); ?></span> <a href="https://www.nationsonline.org/oneworld/country_code_list.htm" target="_blank"><?php esc_html_e('See the list of ISO country codes here.', "wordpress-simple-paypal-shopping-cart") ?></a>
                        </div>
                        </td>
                    </tr>
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Enable Automatic Tax", "wordpress-simple-paypal-shopping-cart");?></th>
                        <td>
                            <input type="checkbox" name="wpsc_enable_stripe_automatic_tax" value="1" <?php checked( ! empty( $wpsc_enable_stripe_automatic_tax ), true );?> />
                            <p class="description"><?php esc_html_e("If enabled, automatic tax will be applied during Stripe checkout. Ensure that the tax option is enabled and configured in your Stripe account before activating it in our plugin.", "wordpress-simple-paypal-shopping-cart")?></p>
                        </td>
                    </tr>

                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Auto Send Receipt and Invoices", "wordpress-simple-paypal-shopping-cart");?></th>
                        <td>
                            <input type="checkbox" name="wpsc_auto_send_receipt_and_invoices" value="1" <?php checked( ! empty( $wpsc_auto_send_receipt_and_invoices ), true );?> />
                            <p class="description">
                                <?php /* translators: %s: Link to the Stripe receipts setup guide. */
            echo sprintf(esc_html__("Complete the steps detailed in %s to activate the automated receipt feature.", "wordpress-simple-paypal-shopping-cart"), '<a href="https://www.tipsandtricks-hq.com/ecommerce/simple-cart-enabling-automated-stripe-receipts-and-invoices" target="_blank">this guide</a>') ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <h4><?php esc_html_e("Button Appearance Settings", "wordpress-simple-paypal-shopping-cart"); ?></h4>
                <hr />

                <table class="form-table">
                    <tr valign="top">
                        <th scope="row"><?php esc_html_e("Checkout Button Image URL", "wordpress-simple-paypal-shopping-cart"); ?></th>
                        <td>
                            <input type="text" name="wpspc_stripe_button_image_url" size="100" value="<?php echo esc_attr(get_option('wpspc_stripe_button_image_url')); ?>" />
                            <p class="description"><?php esc_html_e("If you want to customize the look of the button using an image then enter the URL of the image.", "wordpress-simple-paypal-shopping-cart"); ?></p>
                        </td>
                    </tr>
                </table>

                <?php
                //show a message if sandbox mode is enabled.
                wpsc_settings_output_sandbox_mode_msg();
                ?>

                <div class="submit">
                    <input type="submit" class="button-primary" name="wpspc_stripe_settings_update" value="<?php echo (esc_html__("Save Changes", "wordpress-simple-paypal-shopping-cart")) ?>" />
                </div>

            </div>
        </div>
    </form>

<?php
    wpsc_settings_menu_footer();
}
