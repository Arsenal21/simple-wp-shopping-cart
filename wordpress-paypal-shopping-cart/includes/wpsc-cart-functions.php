<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use TTHQ\WPSC\Lib\PayPal\PayPal_PPCP_Config;

function print_wp_shopping_cart( $args = array(), $show_always = false ) {
	$wspsc_cart = WPSC_Cart::get_instance();
	$wspsc_cart->calculate_cart_totals_and_postage();

    do_action('wpsc_before_shopping_cart_render', $args, $wspsc_cart);

    $is_cart_empty = empty($wspsc_cart->cart_not_empty());

    if ($is_cart_empty && empty($show_always) ) {
        return '';
    }

	//Get the on page cart div ID. This will increment the count so we start from 1.
	$on_page_cart_div_id = $wspsc_cart->get_next_on_page_cart_div_id();
	//Get the current count of on page cart divs (used in various places of HTML and JS code).
	$carts_cnt = $wspsc_cart->get_on_page_carts_div_count();

	$output = '';

	//Check and handle the cart empty case
	if ( $is_cart_empty ) {
		$empty_cart_text = get_option( 'wp_cart_empty_text' );
		if ( ! empty( $empty_cart_text ) ) {
			$output .= '<div class="wp_cart_empty_cart_section">';
			if ( preg_match( '/http/', $empty_cart_text ) ) {
				$output .= '<img src="' . esc_url( $empty_cart_text ) . '" alt="' . esc_attr( $empty_cart_text ) . '" class="wp_cart_empty_cart_image" />';
			} else {
				$output .= wp_kses( $empty_cart_text, WPSC_Utility_Kses::wp_kses_post_tags() );
			}
			$output .= '</div>';
		}
		$cart_products_page_url = get_option( 'cart_products_page_url' );
		if ( ! empty( $cart_products_page_url ) ) {
			$output .= '<div class="wp_cart_visit_shop_link"><a rel="nofollow" href="' . esc_url( $cart_products_page_url ) . '">' . ( __( 'Visit The Shop', 'wordpress-simple-paypal-shopping-cart' ) ) . '</a></div>';
		}
		return $output;
	}

	//Get the default currency and other settings.
	$email = get_bloginfo( 'admin_email' );
	$defaultCurrency = get_option( 'cart_payment_currency' );
	$defaultSymbol = get_option( 'cart_currency_symbol' );
	$defaultEmail = get_option( 'cart_paypal_email' );
	if ( ! empty( $defaultCurrency ) ) {
		$paypal_currency = $defaultCurrency;
	} else {
		$paypal_currency = __( 'USD', 'wordpress-simple-paypal-shopping-cart' );
	}
	if ( ! empty( $defaultSymbol ) ) {
		$paypal_symbol = $defaultSymbol;
	} else {
		$paypal_symbol = __( '$', 'wordpress-simple-paypal-shopping-cart' );
	}

	if ( ! empty( $defaultEmail ) ) {
		$email = $defaultEmail;
	}

	$decimal = '.';
	$urls = '';

	$return = get_option( 'cart_return_from_paypal_url' );
	if ( empty( $return ) ) {
		$return = WP_CART_SITE_URL . '/';
	}

	$return_url = add_query_arg( 'reset_wp_cart', '1', $return );
	$return_url = add_query_arg( 'cart_id', WPSC_Cart::get_instance()->get_cart_id(), $return_url );
	$return_url = add_query_arg('_wpnonce', wp_create_nonce('wpsc_thank_you_nonce_action'), $return_url);

	$urls .= '<input type="hidden" name="return" value="' . $return_url . '" />';

	$cancel = get_option( 'cart_cancel_from_paypal_url' );
	if ( isset( $cancel ) && ! empty( $cancel ) ) {
		$urls .= '<input type="hidden" name="cancel_return" value="' . $cancel . '" />';
	}

	$notify = WP_CART_SITE_URL . '/?simple_cart_ipn=1';

    $notify = apply_filters( 'wspsc_paypal_ipn_notify_url', $notify ); // TODO: Old hook. Need to remove this.
	$notify = apply_filters( 'wpsc_paypal_ipn_notify_url', $notify );

    $urls .= '<input type="hidden" name="notify_url" value="' . $notify . '" />';

	$title = get_option( 'wp_cart_title' );

	//Start outputting the main cart div and contents.
	$output .= '<div id="'.$on_page_cart_div_id.'" class="shopping_cart">';
	$output .= '<a name="wpsc_cart_anchor"></a>';
	if ( ! get_option( 'wp_shopping_cart_image_hide' ) ) {
		$cart_icon_img_src = WP_CART_URL . '/images/shopping_cart_icon.png';

        $cart_icon_img_src = apply_filters( 'wspsc_cart_icon_image_src', $cart_icon_img_src ); // TODO: Old hook. Need to remove this.
		$cart_icon_img_src = apply_filters( 'wpsc_cart_icon_image_src', $cart_icon_img_src );

        $output .= "<img src='" . $cart_icon_img_src . "' class='wspsc_cart_header_image' value='" . ( __( 'Cart', 'wordpress-simple-paypal-shopping-cart' ) ) . "' alt='" . ( __( 'Cart', 'wordpress-simple-paypal-shopping-cart' ) ) . "' />";
	}
	if ( ! empty( $title ) ) {
		$output .= '<h2 class="wpsc_cart_title">';
		$output .= $title;
		$output .= '</h2>';
	}

	$output .= '<span id="wpsc-cart-qty-change" class="wpsc-cart-change-quantity-msg" style="display: none;">' . ( __( 'Hit enter to submit new Quantity.', 'wordpress-simple-paypal-shopping-cart' ) ) . '</span>';
	$output .= '<table style="width: 100%;">';

	$show_quantity_column = get_option('wp_shopping_cart_do_not_show_qty_in_cart') != 'checked="checked"' ? true : false;
	$calculations_row_colspan = 2;
	if (!$show_quantity_column){
		$calculations_row_colspan--;
	}

	$count = 1;
	$total = 0;
	$form = '';
	if ( $wspsc_cart->get_items() ) {
		ob_start();
		?>
        <thead>
            <tr class="wspsc_cart_item_row">
                <th class="wspsc_cart_item_name_th"><?php esc_html_e( 'Item Name', 'wordpress-simple-paypal-shopping-cart' ) ?></th>
                <?php if($show_quantity_column) { ?>
                    <th class="wspsc_cart_qty_th"><?php esc_html_e( 'Quantity', 'wordpress-simple-paypal-shopping-cart' ) ?></th>
                <?php } ?>
                <th class="wspsc_cart_price_th"><?php esc_html_e( 'Price', 'wordpress-simple-paypal-shopping-cart' ) ?></th>
                <th class="wspsc_remove_item_th"></th>
            </tr>
        </thead>
		<?php
		$output .= ob_get_clean();

		$total = $wspsc_cart->get_total_cart_sub_total();
		$postage_cost = $wspsc_cart->get_postage_cost();
		$tax_amount = $wspsc_cart->get_tax_amount();

		$cart_free_shipping_threshold = get_option( 'cart_free_shipping_threshold' );
		if ( ! empty( $cart_free_shipping_threshold ) && $total > $cart_free_shipping_threshold ) {
			$postage_cost = 0;
		}

		$item_tpl = "{name: '%s', quantity: '%d', price: '%s', currency: '" . $paypal_currency . "'}";
		$items_list = '';

        $output .= '<tbody>';

		foreach ( $wspsc_cart->get_items() as $item ) {
			//Let's form JS array of items for Smart Checkout
			$number_formatted_item_price = wpsc_number_format_price( $item->get_price() );
			$items_list .= sprintf( $item_tpl, esc_js( $item->get_name() ), esc_js( $item->get_quantity() ), esc_js( $number_formatted_item_price ) ) . ',';

			$output .= '<tr class="wspsc_cart_item_thumb"><td class="wspsc_cart_item_name_td" style="overflow: hidden;">';
			$output .= '<div class="wp_cart_item_info">';
			if ( isset( $args['show_thumbnail'] ) && ! empty( $item->get_thumbnail() ) ) {
				$output .= '<span class="wp_cart_item_thumbnail"><img src="' . esc_url( $item->get_thumbnail() ) . '" class="wp_cart_thumb_image" alt="' . esc_attr( $item->get_name() ) . '" ></span>';
			}

			$item_info = '<a href="' . esc_url( $item->get_cart_link() ) . '">' . esc_attr( $item->get_name() ) . '</a>';
            $item_info = apply_filters( 'wspsc_cart_item_name', $item_info , $item ); // TODO: Old hook. Need to remove this.
			$item_info = apply_filters( 'wpsc_cart_item_name', $item_info , $item );

            $output .= '<span class="wp_cart_item_name">' . $item_info . '</span>';
			$output .= '<span class="wp_cart_clear_float"></span>';
			$output .= '</div>';
			$output .= '</td>';

			$uniqid = uniqid();

			ob_start();
			?>

			<?php if($show_quantity_column) {?>
                <td class='wspsc_cart_qty_td' style='text-align: center'>
                    <form method="post"  action="" name='pcquantity_<?php echo esc_attr( $uniqid ) ?>' style='display: inline'>
						<?php wp_nonce_field( 'wspsc_cquantity', '_wpnonce', true, true ) ?>
                        <input type="hidden" name="wspsc_product" value="<?php echo esc_attr( $item->get_name() ) ?>" />
                        <input type='hidden' name='cquantity' value='1' />
                        <input
                                type='number'
                                class='wspsc_cart_item_qty'
                                name='quantity'
                                value='<?php echo esc_attr( $item->get_quantity() ) ?>'
                                min='0'
                                step='1'
                                size='3'
                                onchange='document.pcquantity_<?php echo esc_attr( $uniqid ) ?>.submit();'
                                onkeypress='document.getElementById("wpsc-cart-qty-change").style.display = "";'
                        />
                    </form>
                </td>
			<?php } ?>
            <td style='text-align: center'>
				<?php echo wp_kses( print_payment_currency( ( $item->get_price() * $item->get_quantity() ), $paypal_symbol, $decimal ), WPSC_Utility_Kses::wp_kses_post_tags() ) ?>
            </td>
            <td class='wspsc_remove_item_td'>
                <form method="post" action="" class="wp_cart_remove_item_form">
					<?php wp_nonce_field( 'wspsc_delcart', '_wpnonce', true, true ) ?>
                    <input type="hidden" name="wspsc_product" value="<?php echo esc_attr( $item->get_name() ) ?>"/>
                    <input type='hidden' name='delcart' value='1'/>
                    <input
                            type='image'
                            src='<?php echo esc_url( WP_CART_URL . "/images/remove-item-svg-1.2em.svg" ) ?>'
                            value='<?php esc_html_e( 'Remove', 'wordpress-simple-paypal-shopping-cart' ) ?>'
                            title='<?php esc_html_e( 'Remove', 'wordpress-simple-paypal-shopping-cart' ) ?>'
                    />
                </form>
            </td>
			<?php
			$output .= ob_get_clean();
			$output .= '</tr>';

			$form .= "
	            <input type=\"hidden\" name=\"item_name_$count\" value=\"" . esc_attr( $item->get_name() ) . "\" />
	            <input type=\"hidden\" name=\"amount_$count\" value='" . wpsc_number_format_price( $item->get_price() ) . "' />
	            <input type=\"hidden\" name=\"quantity_$count\" value=\"" . esc_attr( $item->get_quantity() ) . "\" />
	            <input type='hidden' name='item_number_$count' value='" . esc_attr( $item->get_item_number() ) . "' />
	        ";
			$count++;
		}

		$items_list = rtrim( $items_list, ',' );
		if ( ! get_option( 'wp_shopping_cart_use_profile_shipping' ) ) {
			//Not using profile based shipping
			$postage_cost = wpsc_number_format_price( $postage_cost );
			$form .= "<input type=\"hidden\" name=\"shipping_1\" value='" . esc_attr( $postage_cost ) . "' />"; //You can also use "handling_cart" variable to use shipping and handling here
		}

		if ( !empty(floatval( $tax_amount )) ) {
			//Not using profile based shipping
			$form .= '<input type="hidden" name="tax_cart" value="' . esc_attr( wpsc_number_format_price( $tax_amount ) ) . '" />';
		}

		//Tackle the "no_shipping" parameter
		if ( get_option( 'wp_shopping_cart_collect_address' ) ) { //force address collection
			$form .= '<input type="hidden" name="no_shipping" value="2" />';
		} else {
			//Not using the force address collection feature
			if ( $postage_cost == 0 ) {
				//No shipping amount present in the cart. Set flag for "no shipping address collection".
				$form .= '<input type="hidden" name="no_shipping" value="1" />';
			}
		}

	    $count--;

		wp_enqueue_script( "wpsc-checkout-cart-script" );

		//The sub-totals row if postage cost or tax available.
		if ( !empty($postage_cost) || !empty($tax_amount) ) {
			$output .= "<tr class='wpsc_cart_subtotal'><td colspan='$calculations_row_colspan' style='font-weight: bold; text-align: right;'>" . ( __( 'Subtotal', 'wordpress-simple-paypal-shopping-cart' ) ) . ": </td><td style='text-align: center'>" . print_payment_currency( $total, $paypal_symbol, $decimal ) . "</td><td></td></tr>";
		}

		//The shipping cost row
		if ( $postage_cost != 0 ) {
			$output .= "<tr class='wpsc_cart_shipping'><td colspan='$calculations_row_colspan' style='font-weight: bold; text-align: right;'>" . ( __( 'Shipping', 'wordpress-simple-paypal-shopping-cart' ) ) . ": </td><td style='text-align: center'>" . print_payment_currency( $postage_cost, $paypal_symbol, $decimal ) . "</td><td></td></tr>";
		}

		//The tax row
        if (!empty($tax_amount)){
            $output .= "<tr class='wpsc_cart_tax'><td colspan='$calculations_row_colspan' style='font-weight: bold; text-align: right;'>" . ( __( 'Tax', 'wordpress-simple-paypal-shopping-cart' ) ) . ": </td><td style='text-align: center'>" . print_payment_currency( $tax_amount, $paypal_symbol, $decimal ) . "</td><td></td></tr>";
        }

		//The total row
		$output .= "<tr class='wpsc_cart_total'>";
		$output .= "<td colspan='".$calculations_row_colspan."' style='font-weight: bold; text-align: right;'>" . ( __( 'Total', 'wordpress-simple-paypal-shopping-cart' ) ) . ": </td><td style='text-align: center'>" . print_payment_currency( ( $total + $postage_cost + $tax_amount ), $paypal_symbol, $decimal ) . '</td>';

        $wpsc_enable_empty_cart_button = get_option('wpsc_show_empty_cart_option') == 'checked="checked"' ? true : false;
        if ($wpsc_enable_empty_cart_button) {
            //Empty cart button
            ob_start();
            ?>
            <td class='wpsc_empty_cart_td'>
                <form method="post" action="" class="wpsc_empty_cart_form">
                    <?php wp_nonce_field( 'wpsc_empty_cart', '_wpnonce', true, true ) ?>
                    <input type='hidden' name='wpsc_empty_cart' value='1'/>
                    <input
                            type='image'
                            src='<?php echo esc_url( WP_CART_URL . "/images/empty-cart-svg-1.2em.svg" ) ?>'
                            value='<?php esc_html_e( 'Empty Cart', 'wordpress-simple-paypal-shopping-cart' ) ?>'
                            title='<?php esc_html_e( 'Empty Cart', 'wordpress-simple-paypal-shopping-cart' ) ?>'
                    />
                </form>
            </td>
            <?php
            $output .= ob_get_clean();
        }

		$output .= '</tr>';

		$output .= '</tbody>';

		$output .= '<tfoot>';

		//Display the cart action message (if any)
		$wpsc_cart_action_msg = $wspsc_cart->get_cart_action_msg();
		if ( $wpsc_cart_action_msg ) {
			$output .= '<tr class="wpsc_cart_action_msg"><td colspan="4"><span class="wpsc_cart_action_msg">' . $wpsc_cart_action_msg . '</span></td></tr>';
		}

		//Display the coupon section
		if ( get_option( 'wpspsc_enable_coupon' ) == '1' ) {
			$output .= '<tr class="wpsc_cart_coupon_row"><td colspan="4">
                <div class="wpsc_coupon_section">
                <span class="wpsc_coupon_label">' . __( 'Enter Coupon Code', 'wordpress-simple-paypal-shopping-cart' ) . '</span>
                <form  method="post" action="" >' . wp_nonce_field( 'wpsc_apply_coupon', '_wpnonce', true, false ) . '
                <input type="text" name="wpsc_coupon_code" value="" size="10" />
                <span class="wpsc_coupon_apply_button"><input type="submit" name="wpsc_apply_coupon" class="wpsc_apply_coupon" value="' . __( 'Apply', 'wordpress-simple-paypal-shopping-cart' ) . '" /></span>
                </form>
                </div>
                </td></tr>';
		}

		$paypal_checkout_url = WP_CART_LIVE_PAYPAL_URL;
		if ( get_option( 'wp_shopping_cart_enable_sandbox' ) ) {
			$paypal_checkout_url = WP_CART_SANDBOX_PAYPAL_URL;
		}

		$form_target_code = '';
		if ( get_option( 'wspsc_open_pp_checkout_in_new_tab' ) ) {
			$form_target_code = 'target="_blank"';
		}

		$output = apply_filters( 'wpspsc_before_checkout_form', $output ); // TODO: Old hook. Need to remove this.
		$output = apply_filters( 'wpsc_before_checkout_form', $output );

		$output .= "<tr class='wpsc_checkout_form'><td colspan='4'>";

        // Shipping region select section field.
		$is_shipping_by_region_enabled = get_option('enable_shipping_by_region');
		if ( $is_shipping_by_region_enabled && empty($wspsc_cart->get_store_pickup()) ) {
			$selected_shipping_region_variant = $wspsc_cart->get_selected_shipping_region();
			$output .= wpsc_generate_shipping_region_section($carts_cnt, $selected_shipping_region_variant);
		}

		$is_tax_by_region_enabled = get_option('wpsc_enable_tax_by_region');
        // Tax region select section field.
		if ( !empty($is_tax_by_region_enabled) ) {
			$selected_tax_region_variant = $wspsc_cart->get_selected_tax_region();
			$output .= wpsc_generate_tax_region_section($carts_cnt, $selected_tax_region_variant);
		}

        // Check if store pickup option enabled or not.
        $is_store_pickup_enabled = get_option( 'wpsc_enable_store_pickup', false);
        if ( $is_store_pickup_enabled ) {
            $output .= wpsc_generate_store_pickup_section( $carts_cnt );
        }

		// Check if terms and conditions are enabled or not.
		$is_tnc_enabled = get_option( 'wp_shopping_cart_enable_tnc' ) != '';
		if ( $is_tnc_enabled ) {
			$output .= wpsc_generate_tnc_section( $carts_cnt );
		}
		$output .= '<form action="' . $paypal_checkout_url . '" method="post" ' . $form_target_code . ' class="wpsc_checkout_form_standard">';
		$output .= $form;
		$style = get_option( 'wpspc_disable_standard_checkout' ) ? 'display:none !important" data-wspsc-hidden="1' : '';
		if ( $count ) {
			$checkout_button_img_src = WP_CART_URL . '/images/' . ( __( 'paypal_checkout_EN.png', 'wordpress-simple-paypal-shopping-cart' ) );
			$checkout_button_img_src = apply_filters( 'wspsc_cart_checkout_button_image_src', $checkout_button_img_src ); // TODO: Old hook. Need to remove this.
			$checkout_button_img_src = apply_filters( 'wpsc_cart_checkout_button_image_src', $checkout_button_img_src );

			$output .= '<input type="image" src="' . $checkout_button_img_src . '" name="submit" class="wp_cart_checkout_button wp_cart_checkout_button_' . $carts_cnt . '" style="' . $style . '" alt="' . ( __( "Make payments with PayPal - it\'s fast, free and secure!", 'wordpress-simple-paypal-shopping-cart' ) ) . '" />';
		}

		$output .= $urls . '
            <input type="hidden" name="business" value="' . $email . '" />
            <input type="hidden" name="currency_code" value="' . $paypal_currency . '" />
            <input type="hidden" name="cmd" value="_cart" />
            <input type="hidden" name="upload" value="1" />
            <input type="hidden" name="rm" value="2" />
            <input type="hidden" name="charset" value="utf-8" />
            <input type="hidden" name="bn" value="TipsandTricks_SP" />';

		$page_style_name = get_option( 'wp_cart_paypal_co_page_style' );
		if ( ! empty( $page_style_name ) ) {
			$output .= '<input type="hidden" name="image_url" value="' . $page_style_name . '" />';
		}
		$output .= wp_cart_add_custom_field( true );

		$extra_pp_fields = '';
		$extra_pp_fields = apply_filters( 'wspsc_cart_extra_paypal_fields', $extra_pp_fields ); // TODO: Old hook. Need to remove this.
		$extra_pp_fields = apply_filters( 'wpsc_cart_extra_paypal_fields', $extra_pp_fields ); //Can be used to add extra PayPal hidden input fields for the cart checkout
		$output .= $extra_pp_fields;

		$output .= '</form>';
		//END of standard PayPal checkout form

		//The args array that we will use to pass any data to the functions that render the checkout forms. 
		//The cart object can be retrieved from the global scope (if additional details from cart is needed).
		$args = array(
			'carts_cnt' => $carts_cnt,
			'total' => $total,
			'postage_cost' => $postage_cost,
			'currency' => $paypal_currency,
			'return_url' => $return_url,
			'items_list' => $items_list,
			'is_tnc_enabled' => $is_tnc_enabled
		);

		//--- Start PayPal (New API) Checkout ---
		$paypal_ppcp_configs = PayPal_PPCP_Config::get_instance();
		$paypal_ppcp_checkout_enabled = $paypal_ppcp_configs->get_value('ppcp_checkout_enable');
		if( !empty($paypal_ppcp_checkout_enabled) ){
			//PayPal (New API) option is enabled.
			$ppcp_checkout_output = wpsc_render_paypal_ppcp_checkout_form($args);
			$output .= $ppcp_checkout_output;
		}
		//End of PayPal (New API) Checkout.

		//---  Start of Stripe checkout --- 
		if ( get_option( 'wpspc_enable_stripe_checkout' ) ) {
			$wspsc_Cart = WPSC_Cart::get_instance();

			wp_enqueue_script( "wpsc-stripe" );
			wp_enqueue_script( "wpsc-checkout-stripe" );

			$output .= '<form class="wpsc-stripe-payment-form" >';

			//Ensure the public key has been configured for this mode.
			$wpsc_stripe_public_key = get_option( 'wp_shopping_cart_enable_sandbox' ) ? get_option( 'wpspc_stripe_test_publishable_key' ) : get_option( 'wpspc_stripe_live_publishable_key' );
			if ( empty( $wpsc_stripe_public_key ) ) {
				//public key is not set. Show error message.
				//This prevents the user not knowing that the public key is not configured and the Stripe checkout form is malfunctioning.
				$output .= '<div class="wpsc-error-message">' . __( 'Error: Stripe public key is not configured. Please set it in the Stripe Settings tab.', 'wordpress-simple-paypal-shopping-cart' ) . '</div>';
			}

			//Stripe checkout button
			$stripe_checkout_button_img_src = WP_CART_URL . '/images/' . ( __( 'stripe_checkout_EN.gif', 'wordpress-simple-paypal-shopping-cart' ) );
			if ( get_option( 'wpspc_stripe_button_image_url' ) ) {
				$stripe_checkout_button_img_src = get_option( 'wpspc_stripe_button_image_url' );
			}

			$stripe_checkout_button_img_src = apply_filters( 'wspsc_cart_stripe_checkout_button_image_src', $stripe_checkout_button_img_src );  // TODO: Old hook. Need to remove this.
			$stripe_checkout_button_img_src = apply_filters( 'wpsc_cart_stripe_checkout_button_image_src', $stripe_checkout_button_img_src );
			$output .= '<input class="wpsc_stripe_btn wp_cart_checkout_button"  value="wspsc_stripe_checkout" type="image" src="' . $stripe_checkout_button_img_src . '" name="submit" class="wp_cart_checkout_button wp_cart_checkout_button_' . $carts_cnt . '" alt="' . ( __( "Make payments with Stripe - it\'s fast, free and secure!", 'wordpress-simple-paypal-shopping-cart' ) ) . '" />';

			$output .= wp_cart_add_custom_field();

			$extra_stripe_fields = '';
			$extra_stripe_fields = apply_filters( 'wspsc_cart_extra_stripe_fields', $extra_stripe_fields ); // TODO: Old hook. Need to remove this.
			$extra_stripe_fields = apply_filters( 'wpsc_cart_extra_stripe_fields', $extra_stripe_fields ); //Can be used to add extra PayPal hidden input fields for the cart checkout

            $output .= $extra_stripe_fields;
			$output .= '<div class="wpsc-spinner-cont" id="wpsc_spinner_' . esc_js( $wspsc_Cart->get_cart_cpt_id() ) . '">
						<div class="wpsc-spinner"></div>
					</div>';
			$output .= '</form>';
		}

        // Start of manual checkout
        if ( get_option( 'wpsc_enable_manual_checkout' ) ){
            $output .= wpsc_render_manual_checkout_form();
        }

		$output .= '</td></input>';

		$output .= '</tfoot>';
	}

	$output .= '</table></div>';
	$output = apply_filters( 'wpspsc_after_cart_output', $output ); // TODO: Old hook. Need to remove this.
	$output = apply_filters( 'wpsc_after_cart_output', $output );
	return $output;
}

/**
 * Generate the rendering code for term and conditions if enabled.
 *
 * @param int $carts_cnt The cart no.
 *
 * @return string HTML output.
 */
function wpsc_generate_tnc_section( $carts_cnt ) {
	$html = '';

	$wspsc_default_tnc_text = __( 'I accept the <a href="https://example.com/terms-and-conditions/" target="_blank">Terms and Conditions</a>', "wordpress-simple-paypal-shopping-cart" );
	$wspsc_tnc_text = ! empty( get_option( 'wp_shopping_cart_tnc_text' ) ) ? wp_kses_post( get_option( 'wp_shopping_cart_tnc_text' ) ) : $wspsc_default_tnc_text;

	$html .= '<div class="wp-shopping-cart-tnc-container pure-u-1" style="margin-top: 10px;">';
	$html .= '<p>';
	$html .= '<label for="wp_shopping_cart_tnc_input_' . $carts_cnt . '" class="pure-checkbox">';
	$html .= '<input class="wp_shopping_cart_tnc_input" id="wp_shopping_cart_tnc_input_' . $carts_cnt . '" type="checkbox" value="1" style="margin-right: 8px">';
	$html .= $wspsc_tnc_text;
	$html .= '</label>';
	$html .= '<br />';
	$html .= '<span class="wp-shopping-cart-tnc-error" style="color: #cc0000; font-size: smaller;" role="alert"></span>';
	$html .= '</p>';
	$html .= '</div>';

	return $html;
}

/**
 * Generate the rendering code for store pickup if enabled.
 *
 * @param int $carts_cnt The cart no.
 *
 * @return string HTML output.
 */
function wpsc_generate_store_pickup_section( $carts_cnt ) {
	$html = '';

    $checked_str = WPSC_Cart::get_instance()->get_store_pickup() ? ' checked="checked"' : '';

    $input_id = 'wpsc_cart_store_pickup_input_' . $carts_cnt;
    $checkbox_label = apply_filters('', __( 'I want to pickup from store', 'wordpress-simple-paypal-shopping-cart'));

	$html .= '<div class="wpsc-cart-store-pickup-container pure-u-1" style="margin-top: 10px;">';
    $html .= '<form method="post" action="" class="wpsc-store-pickup-form" id="wpsc-store-pickup-form-'.$carts_cnt.'">';
	$html .= '<p>';
	$html .= '<label for="'.esc_attr($input_id).'" class="pure-checkbox">';
	$html .= '<input type="checkbox" class="wpsc_cart_store_pickup_checkbox" name="wpsc_store_pickup" id="'.esc_attr($input_id).'" value="1" style="margin-right: 8px" '.esc_attr($checked_str).' >';
	$html .= $checkbox_label;
	$html .= '</label>';
	$html .= '<br />';
	$html .= '<span class="wpsc_cart_store_pickup_error" style="color: #cc0000; font-size: smaller;" role="alert"></span>';
	$html .= '</p>';
    $html .= wp_nonce_field( 'wpsc_store_pickup', '_wpnonce', true, false );

    $html .= '<input type="hidden" name="wpsc_store_pickup_submit" value="1" />';

    $html .= '</form>';
	$html .= '</div>';

	return $html;
}

/**
 * Generate the rendering code for shipping region if enabled.
 *
 * @param int $carts_cnt The cart no.
 * @param string $selected_option The selected option as string.
 *
 * @return string HTML output.
 */
function wpsc_generate_shipping_region_section($carts_cnt, $selected_option) {
	$wpsc_shipping_variations_settings_arr  = get_option('wpsc_shipping_region_variations');

	$html = '';

	$html .= '<div class="wpsc-shipping-region-container" style="margin-bottom: 8px">';
	$html .= '<form method="post" action="" class="wpsc-shipping-region-form" id="wpsc-shipping-region-form-'.$carts_cnt.'">';
	$html .= '<div><label class="wpsc-shipping-region-label" for="wpsc-shipping-region-input-'.$carts_cnt.'">'. __( 'Select Shipping Region', 'wordpress-simple-paypal-shopping-cart' ). '</label></div>';
	$html .= '<select class="wpsc-shipping-region-input" id="wpsc-shipping-region-input-'.$carts_cnt.'" name="wpsc_shipping_region">';
	$html .= '<option value="-1">'.__( 'Select a Region', 'wordpress-simple-paypal-shopping-cart' ).'</option>';
	$html .= wpsc_get_region_opts($wpsc_shipping_variations_settings_arr, $selected_option);
	$html .= '</select>';
	$html .= '<span class="wpsc_select_region_button">';
	$html .= '<input type="submit" name="wpsc_shipping_region_submit" class="wpsc_shipping_region_submit" value="'.__( 'Apply', 'wordpress-simple-paypal-shopping-cart' ).'" />';
	$html .= '</span>';
	$html .= '<div class="wpsc-shipping-region-error" style="color: #cc0000; font-size: smaller; margin-top: 6px" role="alert"></div>';
	$html .= wp_nonce_field( 'wpsc_shipping_region', '_wpnonce', true, false );
	$html .= '</form>';
	$html .= '</div>';

	return $html;
}

/**
 * Generate the rendering code for tax region if enabled.
 *
 * @param int $carts_cnt The cart no.
 * @param string $selected_option The selected option as string.
 *
 * @return string HTML output.
 */
function wpsc_generate_tax_region_section($carts_cnt, $selected_option) {
	$wpsc_variations_settings_arr  = get_option('wpsc_tax_region_variations');

	$html = '';

	$html .= '<div class="wpsc-tax-region-container" style="margin-bottom: 8px">';
	$html .= '<form method="post" action="" class="wpsc-tax-region-form" id="wpsc-tax-region-form-'.$carts_cnt.'">';
	$html .= '<div><label class="wpsc-tax-region-label" for="wpsc-tax-region-input-'.$carts_cnt.'">'. __( 'Select Tax Region', 'wordpress-simple-paypal-shopping-cart' ). '</label></div>';
	$html .= '<select class="wpsc-tax-region-input" id="wpsc-tax-region-input-'.$carts_cnt.'" name="wpsc_tax_region">';
	$html .= '<option value="-1">'.__( 'Select a Region', 'wordpress-simple-paypal-shopping-cart' ).'</option>';
	$html .= wpsc_get_region_opts($wpsc_variations_settings_arr, $selected_option);
	$html .= '</select>';
	$html .= '<span class="wpsc_select_region_button">';
	$html .= '<input type="submit" name="wpsc_tax_region_submit" class="wpsc_tax_region_submit" value="'.__( 'Apply', 'wordpress-simple-paypal-shopping-cart' ).'" />';
	$html .= '</span>';
	$html .= '<div class="wpsc-tax-region-error" style="color: #cc0000; font-size: smaller; margin-top: 6px" role="alert"></div>';
	$html .= wp_nonce_field( 'wpsc_tax_region', '_wpnonce', true, false );
	$html .= '</form>';
	$html .= '</div>';

	return $html;
}

/**
 * Generates options for shipping region select input in the shopping cart.
 *
 * @param array $region_options Collection of available options configured in admin side.
 * @param boolean|string $selected Selected option as string if there is any.
 * @return string HTML option elements as string.
 */
function wpsc_get_region_opts( $region_options, $selected = '' ) {

	$options = wpsc_process_region_opts($region_options, $selected);

	$options_groups = array(
		'country' => array(
			'title' => __('Country', 'wordpress-simple-paypal-shopping-cart'),
			'options' => '',
		),
		'state' => array(
			'title' => __('State', 'wordpress-simple-paypal-shopping-cart'),
			'options' => '',
		),
		'city' => array(
			'title' => __('City', 'wordpress-simple-paypal-shopping-cart'),
			'options' => '',
		),
	);

	foreach ($options as $option) {
		$option_html = '<option value="' . esc_attr($option['lookup_str']) . '" ' . $option['selected_str'] . '>' . esc_attr($option['loc']) . '</option>';
		switch($option['type']){
			case 1:
				$options_groups['state']['options'] .= $option_html;
				break;
			case 2:
				$options_groups['city']['options'] .= $option_html;
				break;
			default:
				$options_groups['country']['options'] .= $option_html;
				break;
		}
	}

	$html = '';

	foreach ($options_groups as $group) {
		if (!empty($group['options'])) {
			$html .= '<optgroup label="' . $group['title'] . '">' . $group['options'] . '</optgroup>';
		}
	}

	return $html;
}

/**
 * Process and sort region options array.
 *
 * @param array $region_options Array of region option lookup string.
 * @param string $selected Selected option. Empty if no option selected.
 *
 * @return array Processed region options.
 */
function wpsc_process_region_opts(&$region_options, $selected ){
	$countries = wpsc_get_countries();

	$processed_options = array();

	foreach ($region_options as $region) {
		$region['loc'] = sanitize_text_field($region['loc']); // option display text
		$region['type'] = sanitize_text_field($region['type']);

		$lookup_str = implode(':', array(strtolower($region['loc']), $region['type']));

		$region['lookup_str'] = $lookup_str; // option value

		// Check if the option is selected.
		$region['selected_str'] = !empty($selected) && ($lookup_str === $selected) ? 'selected' : ''; // option 'selected' string

		if($region['type'] === '0'){
			// Replace the country code with country name. This also helps to sort properly.
			$region['loc'] = $countries[$region['loc']];
		}

		array_push($processed_options, $region);
	}

	sort($processed_options);

	return $processed_options;
}

function wpsc_wrap_cart_output($cart_html) {
	$output = '<div class="wpsc_shopping_cart_container">';
	$output .= $cart_html;
	$output .= '</div>';

	// The item names come from the visitor: a shortcode in them must not run when the output is scanned for shortcodes again (the cart block).
	return wpsc_neutralize_shortcodes( $output );
}
