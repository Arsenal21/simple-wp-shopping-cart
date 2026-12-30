<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function show_wp_cart_email_settings_page()
{
    if(!current_user_can('manage_options')){
        wp_die('You do not have permission to access the settings page.');
    }

    if (isset($_POST['wpspc_email_settings_update']))
    {
        $nonce = $_REQUEST['_wpnonce'];
        if ( !wp_verify_nonce($nonce, 'wpspc_email_settings_update')){
                wp_die('Error! Nonce Security Check Failed! Go back to email settings menu and save the settings again.');
        }
        update_option('wpspc_send_buyer_email', (isset($_POST['wpspc_send_buyer_email']) && $_POST['wpspc_send_buyer_email']!='') ? 'checked="checked"':'' );
        update_option('wpsc_email_content_type', sanitize_text_field($_POST["wpsc_email_content_type"]));
        update_option('wpspc_buyer_from_email', stripslashes($_POST["wpspc_buyer_from_email"]));
        update_option('wpspc_buyer_email_subj', stripslashes(sanitize_text_field($_POST["wpspc_buyer_email_subj"])));
        update_option('wpspc_buyer_email_body', stripslashes(wp_filter_post_kses($_POST["wpspc_buyer_email_body"])));

        update_option('wpspc_send_seller_email', (isset($_POST['wpspc_send_seller_email']) && $_POST['wpspc_send_seller_email']!='') ? 'checked="checked"':'' );
        update_option('wpspc_notify_email_address', stripslashes(sanitize_text_field($_POST["wpspc_notify_email_address"])));
        update_option('wpspc_seller_email_subj', stripslashes(sanitize_text_field($_POST["wpspc_seller_email_subj"])));
        update_option('wpspc_seller_email_body', stripslashes(wp_filter_post_kses($_POST["wpspc_seller_email_body"])));

        echo '<div id="message" class="updated fade"><p><strong>';
        echo 'Email Settings Updated!';
        echo '</strong></p></div>';
    }
    $wpspc_send_buyer_email = '';
    if (get_option('wpspc_send_buyer_email')){
        $wpspc_send_buyer_email = 'checked="checked"';
    }

    $wpsc_email_content_type = get_option('wpsc_email_content_type');
    $wpspc_buyer_from_email = get_option('wpspc_buyer_from_email');
    $wpspc_buyer_email_subj = get_option('wpspc_buyer_email_subj');
    $wpspc_buyer_email_body = get_option('wpspc_buyer_email_body');

    $wpspc_send_seller_email = '';
    if (get_option('wpspc_send_seller_email')){
        $wpspc_send_seller_email = 'checked="checked"';
    }
    $wpspc_notify_email_address = get_option('wpspc_notify_email_address');
    if(empty($wpspc_notify_email_address)){
        $wpspc_notify_email_address = get_bloginfo('admin_email'); //default value
    }
    $wpspc_seller_email_subj = get_option('wpspc_seller_email_subj');
    if(empty($wpspc_seller_email_subj)){
        $wpspc_seller_email_subj = "Notification of product sale";
    }
    $wpspc_seller_email_body = get_option('wpspc_seller_email_body');
    if(empty($wpspc_seller_email_body)){
        $wpspc_seller_email_body = "Dear Seller\n".
        "\nThis mail is to notify you of a product sale.\n".
        "\n{product_details}".
        "\n\nThe sale was made to {first_name} {last_name} ({payer_email})".
        "\n\nThanks";
    }

    //Show the documentation message
    wpsc_settings_menu_documentation_msg();
    ?>

    <form method="post" action="">
    <?php wp_nonce_field('wpspc_email_settings_update'); ?>
    <input type="hidden" name="info_update" id="info_update" value="true" />

    <div class="postbox">
    <h3 class="hndle"><label for="title"><?php esc_html_e("Purchase Confirmation Email Settings", "wordpress-simple-paypal-shopping-cart");?></label></h3>
    <div class="inside">

    <p><i><?php esc_html_e("This section allows you to configure general email-related settings.", "wordpress-simple-paypal-shopping-cart");?></i></p>

    <table class="form-table">

    <tr valign="top">
        <th scope="row"><?php esc_html_e("Email Content Type", "wordpress-simple-paypal-shopping-cart");?></th>
        <td>
            <select name="wpsc_email_content_type">
                <option value="plain_text" <?php echo $wpsc_email_content_type == 'plain_text' ? 'selected' : ''; ?>>
                    <?php esc_html_e('Plain Text', 'wordpress-simple-paypal-shopping-cart'); ?>
                </option>
                <option value="html" <?php echo $wpsc_email_content_type == 'html' ? 'selected' : ''; ?>>
                    <?php esc_html_e('HTML', 'wordpress-simple-paypal-shopping-cart'); ?>
                </option>
            </select>
            <p>
                <span class="description"><?php esc_html_e("Choose which format of email to send.", "wordpress-simple-paypal-shopping-cart");?></span>
            </p>
        </td>
    </tr>

    <tr valign="top">
    <th scope="row"><?php esc_html_e("From Email Address", "wordpress-simple-paypal-shopping-cart");?></th>
    <td><input type="text" name="wpspc_buyer_from_email" value="<?php echo esc_attr($wpspc_buyer_from_email); ?>" size="50" />
    <br /><p class="description"><?php esc_html_e("Example: Your Name &lt;sales@your-domain.com&gt; This is the email address that will be used to send the email to the buyer. This name and email address will appear in the from field of the email.", "wordpress-simple-paypal-shopping-cart");?></p></td>
    </tr>    

    </table>
    </div>
    </div><!--end of general email section postbox-->

    <div class="postbox">
    <h3 class="hndle"><label for="title"><?php esc_html_e("General Email Settings", "wordpress-simple-paypal-shopping-cart");?></label></h3>
    <div class="inside">

    <p><i><?php esc_html_e("The following options affect the emails that gets sent to your buyers after a purchase.", "wordpress-simple-paypal-shopping-cart");?></i></p>

    <table class="form-table">

    <tr valign="top">
    <th scope="row"><?php esc_html_e("Send Emails to Buyer After Purchase", "wordpress-simple-paypal-shopping-cart");?></th>
    <td><input type="checkbox" name="wpspc_send_buyer_email" value="1" <?php checked( ! empty( $wpspc_send_buyer_email ), true ); ?> /><span class="description"><?php esc_html_e("If checked the plugin will send an email to the buyer with the sale details. If digital goods are purchased then the email will contain the download links for the purchased products.", "wordpress-simple-paypal-shopping-cart");?></a></span></td>
    </tr>

    <tr valign="top">
    <th scope="row"><?php esc_html_e("Buyer Email Subject", "wordpress-simple-paypal-shopping-cart");?></th>
    <td><input type="text" name="wpspc_buyer_email_subj" value="<?php echo esc_attr($wpspc_buyer_email_subj); ?>" size="50" />
    <br /><p class="description"><?php esc_html_e("This is the subject of the email that will be sent to the buyer.", "wordpress-simple-paypal-shopping-cart");?></p></td>
    </tr>

    <tr valign="top">
        <th scope="row"><?php esc_html_e("Buyer Email Body", "wordpress-simple-paypal-shopping-cart");?></th>
    <td>

    <?php if ($wpsc_email_content_type == 'html') {
        add_filter( 'wp_default_editor', 'wpsc_set_default_email_body_editor' );
        wp_editor(
            html_entity_decode( $wpspc_buyer_email_body ),
            'wpspc_buyer_email_body',
            array(
                'textarea_name' => "wpspc_buyer_email_body",
                'teeny'         => true,
            )
        );
        remove_filter( 'wp_default_editor', 'wpsc_set_default_email_body_editor' );
    } else { ?>
        <textarea name="wpspc_buyer_email_body" cols="90" rows="7"><?php echo esc_textarea($wpspc_buyer_email_body); ?></textarea>
	<?php } ?>

    <br /><p class="description"><?php esc_html_e("This is the body of the email that will be sent to the buyer. Do not change the text within the braces {}. You can use the following email tags in this email body field:", "wordpress-simple-paypal-shopping-cart");?>
    <br />{first_name} – <?php esc_html_e("First name of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{last_name} – <?php esc_html_e("Last name of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{payer_email} – <?php esc_html_e("Email Address of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{phone} – <?php esc_html_e("Phone number of the buyer (only available if the checkout collects a phone number)", "wordpress-simple-paypal-shopping-cart");?>
    <br />{address} – <?php esc_html_e("Address of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{product_details} – <?php esc_html_e("The item details of the purchased product (this will include the download link for digital items).", "wordpress-simple-paypal-shopping-cart");?>
    <br />{transaction_id} – <?php esc_html_e("The unique transaction ID of the purchase", "wordpress-simple-paypal-shopping-cart");?>
    <br />{order_id} – <?php esc_html_e("The order ID reference of this transaction in the cart orders menu", "wordpress-simple-paypal-shopping-cart");?>
    <br />{purchase_amt} – <?php esc_html_e("The amount paid for the current transaction", "wordpress-simple-paypal-shopping-cart");?>
    <br />{purchase_date} – <?php esc_html_e("The date of the purchase", "wordpress-simple-paypal-shopping-cart");?>
    <br />{coupon_code} – <?php esc_html_e("Coupon code applied to the purchase", "wordpress-simple-paypal-shopping-cart");?>
    </p></td>
    </tr>

    <tr valign="top">
    <th scope="row"><?php esc_html_e("Send Emails to Seller After Purchase", "wordpress-simple-paypal-shopping-cart");?></th>
    <td><input type="checkbox" name="wpspc_send_seller_email" value="1" <?php checked( ! empty( $wpspc_send_seller_email ), true ); ?> /><span class="description"><?php esc_html_e("If checked the plugin will send an email to the seller with the sale details", "wordpress-simple-paypal-shopping-cart");?></a></span></td>
    </tr>

    <tr valign="top">
    <th scope="row"><?php esc_html_e("Notification Email Address*", "wordpress-simple-paypal-shopping-cart");?></th>
    <td><input type="text" name="wpspc_notify_email_address" value="<?php echo esc_attr($wpspc_notify_email_address); ?>" size="50" />
    <br /><p class="description"><?php esc_html_e("This is the email address where the seller will be notified of product sales. You can put multiple email addresses separated by comma (,) in the above field to send the notification to multiple email addresses.", "wordpress-simple-paypal-shopping-cart");?></p></td>
    </tr>

    <tr valign="top">
    <th scope="row"><?php esc_html_e("Seller Email Subject*", "wordpress-simple-paypal-shopping-cart");?></th>
    <td><input type="text" name="wpspc_seller_email_subj" value="<?php echo esc_attr($wpspc_seller_email_subj); ?>" size="50" />
    <br /><p class="description"><?php esc_html_e("This is the subject of the email that will be sent to the seller for record.", "wordpress-simple-paypal-shopping-cart");?></p></td>
    </tr>

    <tr valign="top">
    <th scope="row"><?php esc_html_e("Seller Email Body*", "wordpress-simple-paypal-shopping-cart");?></th>
    <td>
	<?php if ($wpsc_email_content_type == 'html') {
	add_filter( 'wp_default_editor', 'wpsc_set_default_email_body_editor' );
	wp_editor(
		html_entity_decode( $wpspc_seller_email_body ),
		'wpspc_seller_email_body',
		array(
			'textarea_name' => "wpspc_seller_email_body",
			'teeny'         => true,
		)
	);
	remove_filter( 'wp_default_editor', 'wpsc_set_default_email_body_editor' );
    } else { ?>
        <textarea name="wpspc_seller_email_body" cols="90" rows="7"><?php echo esc_textarea($wpspc_seller_email_body); ?></textarea>
    <?php } ?>
    <br /><p class="description"><?php esc_html_e("This is the body of the email that will be sent to the seller for record. Do not change the text within the braces {}. You can use the following email tags in this email body field:", "wordpress-simple-paypal-shopping-cart");?>
    <br />{first_name} – <?php esc_html_e("First name of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{last_name} – <?php esc_html_e("Last name of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{payer_email} – <?php esc_html_e("Email Address of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{phone} – <?php esc_html_e("Phone number of the buyer (only available if the checkout collects a phone number)", "wordpress-simple-paypal-shopping-cart");?>
    <br />{address} – <?php esc_html_e("Address of the buyer", "wordpress-simple-paypal-shopping-cart");?>
    <br />{product_details} – <?php esc_html_e("The item details of the purchased product (this will include the download link for digital items).", "wordpress-simple-paypal-shopping-cart");?>
    <br />{transaction_id} – <?php esc_html_e("The unique transaction ID of the purchase", "wordpress-simple-paypal-shopping-cart");?>
    <br />{order_id} – <?php esc_html_e("The order ID reference of this transaction in the cart orders menu", "wordpress-simple-paypal-shopping-cart");?>
    <br />{purchase_amt} – <?php esc_html_e("The amount paid for the current transaction", "wordpress-simple-paypal-shopping-cart");?>
    <br />{purchase_date} – <?php esc_html_e("The date of the purchase", "wordpress-simple-paypal-shopping-cart");?>
    <br />{coupon_code} – <?php esc_html_e("Coupon code applied to the purchase", "wordpress-simple-paypal-shopping-cart");?>
    </p></td>
    </tr>

    </table>

    </div>
    </div><!--end of confirmation email section postbox-->

    <div class="submit">
        <input type="submit" class="button-primary" name="wpspc_email_settings_update" value="<?php echo (esc_html__("Update Options &raquo;", "wordpress-simple-paypal-shopping-cart")) ?>" />
    </div>
    </form>

    <?php
    wpsc_settings_menu_footer();
}

function wpsc_set_default_email_body_editor( $r ) {
	$r = 'html';
	return $r;
}