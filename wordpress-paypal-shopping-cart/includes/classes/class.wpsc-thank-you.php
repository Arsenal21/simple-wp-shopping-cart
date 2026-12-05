<?php

class WPSC_Thank_You {
	/**
	 * Outputs the order summary for thank you page.
	 */
	public static function wpsc_ty_output_order_summary( $order_id ) {
		$payment_gateway  = get_post_meta( $order_id, 'wpsc_payment_gateway', true );
		$email            = get_post_meta( $order_id, 'wpsc_email_address', true );
		$total_amount     = get_post_meta( $order_id, 'wpsc_total_amount', true );
		$shipping_amount  = get_post_meta( $order_id, 'wpsc_shipping_amount', true );
		$shipping_region  = get_post_meta( $order_id, 'wpsc_shipping_region', true );
		$tax_amount  = get_post_meta( $order_id, 'wpsc_tax_amount', true );
		$tax_region  = get_post_meta( $order_id, 'wpsc_tax_region', true );
		$shipping_address = get_post_meta( $order_id, 'wpsc_address', true ); // Using shipping address in wpsc_address post meta. This meta-key hasn't changed for backward compatibility.
		$billing_address  = get_post_meta( $order_id, 'wpsc_billing_address', true );
		$wpsc_order_status  = get_post_meta( $order_id, 'wpsc_order_status', true );
        
		$is_paid = ! empty( $wpsc_order_status ) && 'paid' === strtolower( sanitize_text_field( $wpsc_order_status ) );

		// Check if the order status is confirmed. For the case of PayPal Standard, the order status is not confirmed until the IPN is received.
		// A manual checkout order shows its summary while it waits for the payment, but not the download links (they are shown once it is paid).
		if ( $payment_gateway != 'manual' && ! $is_paid ) {
			$output = '';
			$output .= '<div style="background-color: #FFFFE0; border: 1px solid #E6DB55; padding: 8px  14px;">';
            $output .= '<p>' . __( 'Our system is currently awaiting payment confirmation from the payment gateway. Please wait a few minutes and refresh this page. You may also navigate away, as we will send you an email once the payment confirmation is received.', "wordpress-simple-paypal-shopping-cart" ) . '</p>';
			$output .= '</div>';
			echo wp_kses( $output, WPSC_Utility_Kses::wp_kses_post_tags() );
			return;
		}

		$purchase_data = ( new DateTime( get_post_field( 'post_date', $order_id ) ) )->format( "j M, Y" );

		$downloadable_items = array();
		$has_unpaid_downloads = false;
		$cart_items         = get_post_meta( $order_id, 'wpsc_cart_items', true );
		$cart_items_array   = array();
		foreach ( is_array( $cart_items ) ? $cart_items : array() as $cart_item ) {
			$cart_items_array[] = array(
				'product_name' => $cart_item->get_name(),
				'quantity'     => $cart_item->get_quantity(),
				'unit_price'   => print_payment_currency( $cart_item->get_price(), WP_CART_CURRENCY_SYMBOL ),
			);

			// Check and collect downloadable files data. The download links are only shown for a paid order.
			if ( ! empty( $cart_item->get_file_url() ) && ! $is_paid ) {
				$has_unpaid_downloads = true;
			} elseif ( ! empty( $cart_item->get_file_url() ) ) {
				$downloadable_items[] = array(
					'product_name' => $cart_item->get_name(),
					'file_url'     => $cart_item->get_file_url(),
				);
			}
		}

		?>

        <div>
            <h4><?php esc_html_e( "Thank you. Your order has been received.", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
            <div class="wpsc-order-data-box">
                <div class="wpsc-order-data-box-col">
                    <div><?php esc_html_e( "Order ID", "wordpress-simple-paypal-shopping-cart" ); ?></div>
                    <div><?php echo esc_attr( $order_id ) ?></div>
                </div>
                <div class="wpsc-order-data-box-col">
                    <div><?php esc_html_e( "Date", "wordpress-simple-paypal-shopping-cart" ); ?></div>
                    <div><?php echo esc_attr( $purchase_data ) ?></div>
                </div>
                <div class="wpsc-order-data-box-col">
                    <div><?php esc_html_e( "Total", "wordpress-simple-paypal-shopping-cart" ); ?></div>
                    <div><?php echo esc_attr( print_payment_currency( $total_amount, WP_CART_CURRENCY_SYMBOL ) ) ?></div>
                </div>
                <div class="wpsc-order-data-box-col">
                    <div><?php esc_html_e( "Email", "wordpress-simple-paypal-shopping-cart" ); ?></div>
                    <div><?php echo esc_attr( $email ) ?></div>
                </div>
                <div class="wpsc-order-data-box-col">
                    <div><?php esc_html_e( "Payment Gateway", "wordpress-simple-paypal-shopping-cart" ); ?></div>
                    <div><?php echo esc_attr( wpsc_get_formatted_payment_gateway_name( $payment_gateway ) ) ?></div>
                </div>
            </div>

            <h4><?php esc_html_e( "Order Details", "wordpress-simple-paypal-shopping-cart" ); ?></h4>

            <table class="wpsc-order-details-table">
                <thead>
                <tr>
                    <th style="text-align: start"><?php esc_html_e( "Product", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                    <th style="text-align: end"><?php esc_html_e( "Total", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                </tr>
                </thead>
                <tbody>
				<?php foreach ( $cart_items_array as $item ) { ?>
                    <tr>
                        <td>
                            <?php echo esc_attr( $item['product_name'] ); ?> x <?php echo esc_attr( $item['quantity'] ); ?>
                        </td>
                        <td style="text-align: end"><?php echo esc_attr( $item['unit_price'] ); ?></td>
                    </tr>
				<?php } ?>
				<?php if ( ! empty( floatval( $shipping_amount ) ) ) { // Show this row if shipping amount is not 0.0 ?>
                    <tr>
                        <th style="text-align: start"><?php esc_html_e( "Shipping Amount: ", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                        <td style="text-align: end"><?php echo esc_attr( print_payment_currency( $shipping_amount, WP_CART_CURRENCY_SYMBOL ) ); ?></td>
                    </tr>
				<?php } ?>
                <?php if ( ! empty( floatval( $tax_amount ) ) ) { // Show this row if tax amount is not 0.0 ?>
                    <tr>
                        <th style="text-align: start"><?php esc_html_e( "Tax Amount: ", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                        <td style="text-align: end"><?php echo esc_attr( print_payment_currency( $tax_amount, WP_CART_CURRENCY_SYMBOL ) ); ?></td>
                    </tr>
				<?php } ?>
                <tr>
                    <th style="text-align: start"><?php esc_html_e( "Total Amount: ", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                    <td style="text-align: end"><?php echo esc_attr( print_payment_currency( $total_amount, WP_CART_CURRENCY_SYMBOL ) ); ?></td>
                </tr>
                </tbody>
            </table>

			<?php if ( ! empty( $downloadable_items ) ) { ?>
                <h4><?php esc_html_e( "Downloads", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
                <table class="wpsc-order-downloads-table">
                    <thead>
                    <tr>
                        <th style="text-align: start"><?php esc_html_e( "Product", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                        <th style="text-align: start"><?php esc_html_e( "Download Link", "wordpress-simple-paypal-shopping-cart" ); ?></th>
                    </tr>
                    </thead>
                    <tbody>
					<?php foreach ( $downloadable_items as $downloadable_item ) { ?>
                        <tr>
                            <td><?php echo esc_attr( $downloadable_item['product_name'] ) ?></td>
                            <td><a href="<?php echo esc_url( $downloadable_item['file_url'] ) ?>"
                                   target="_blank"><?php esc_html_e( "Download", "wordpress-simple-paypal-shopping-cart" ) ?></a>
                            </td>
                        </tr>
					<?php } ?>
                    </tbody>
                </table>
			<?php } ?>

			<?php if ( $has_unpaid_downloads ) { ?>
                <h4><?php esc_html_e( "Downloads", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
                <p class="wpsc-order-downloads-pending"><?php esc_html_e( "The download links will be sent to you by email once your payment is confirmed.", "wordpress-simple-paypal-shopping-cart" ); ?></p>
			<?php } ?>

			<?php if ( ! empty( $shipping_address ) ) { ?>
                <div>
                    <h4><?php esc_html_e( "Shipping Address", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
                    <div class="wpsc-order-shipping-address">
						<?php echo esc_attr( $shipping_address ); ?>
                    </div>
                </div>
			<?php } ?>

			<?php if ( ! empty( $shipping_region ) ) { ?>
                <div>
                    <h4><?php esc_html_e( "Shipping Region", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
                    <div class="wpsc-order-shipping-region">
						<?php echo esc_attr( $shipping_region ); ?>
                    </div>
                </div>
			<?php } ?>

			<?php if ( ! empty( $tax_region ) ) { ?>
                <div>
                    <h4><?php esc_html_e( "Tax Region", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
                    <div class="wpsc-order-tax-region">
						<?php echo esc_attr( $tax_region ); ?>
                    </div>
                </div>
			<?php } ?>

			<?php if ( ! empty( $billing_address ) ) { ?>
                <div>
                    <h4><?php esc_html_e( "Billing Address", "wordpress-simple-paypal-shopping-cart" ); ?></h4>
                    <div class="wpsc-order-billing-address">
						<?php echo esc_attr( $billing_address ); ?>
                    </div>
                </div>
			<?php } ?>
        </div>
		<?php
	}

}