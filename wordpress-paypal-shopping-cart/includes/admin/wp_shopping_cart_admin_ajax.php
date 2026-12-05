<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPSC_Admin_Ajax {

    public function __construct()
    {
        add_action("wp_ajax_wpsc_resend_sale_notification_email", array($this, 'wpsc_resend_sale_notification_email'));
        add_action("wp_ajax_wpsc_mark_order_confirm", array($this, 'wpsc_mark_order_confirm'));
    }

    /**
     * Only users who can manage the orders may use the order actions (the same permission as the orders menu).
     */
    private function check_orders_permission() {
        $orders_menu_permission = apply_filters( 'wpsc_orders_menu_permission', 'manage_options' );
        if ( ! current_user_can( $orders_menu_permission ) ) {
            wp_send_json_error( array(
                "message" => __( 'You do not have permission to do this.', 'wordpress-simple-paypal-shopping-cart' ),
            ) );
        }
    }

    public function wpsc_resend_sale_notification_email(){
        $this->check_orders_permission();
        if ( !isset($_POST['nonce']) || !wp_verify_nonce( $_POST['nonce'], 'wpsc_resend_sale_notification_email') ){
            wp_send_json_error(array(
                "message" => __( 'Nonce verification failed!', 'wordpress-simple-paypal-shopping-cart' ),
            ));
        }

        $order_id = isset($_POST["order_id"]) ? sanitize_text_field($_POST["order_id"]) : '';
        if (is_null(get_post( $order_id ))) {
            wp_send_json_error(array(
                "message" => __( 'Invalid order id provided!', 'wordpress-simple-paypal-shopping-cart' ),
            ));
        }

        try {
            // Send buyer email address.
            WPSC_Email_Handler::send_buyer_sale_notification_email($order_id);

        } catch (\Exception $e) {
            wp_send_json_error(array(
                "message" => $e->getMessage(),
            ));
        }

        wp_send_json_success(array(
            "message" => __( 'Notification emails sent successfully!', 'wordpress-simple-paypal-shopping-cart' ),
        ));
    }

	public function wpsc_mark_order_confirm() {
		$this->check_orders_permission();
		if ( !isset($_POST['nonce']) || !wp_verify_nonce( $_POST['nonce'], 'wpsc_mark_order_confirm') ){
			wp_send_json_error(array(
				"message" => __( 'Nonce verification failed!', 'wordpress-simple-paypal-shopping-cart' ),
			));
		}

		$order_id = isset($_POST["order_id"]) ? sanitize_text_field($_POST["order_id"]) : '';
		if (is_null(get_post( $order_id ))) {
			wp_send_json_error(array(
				"message" => __( 'Invalid order id provided!', 'wordpress-simple-paypal-shopping-cart' ),
			));
		}

		try {
			// Update order Status
			update_post_meta($order_id, 'wpsc_order_status', 'Paid');

			// Send buyer email address.
			WPSC_Email_Handler::send_buyer_sale_notification_email($order_id);

		} catch (\Exception $e) {
			wp_send_json_error(array(
				"message" => $e->getMessage(),
			));
		}

		wp_send_json_success(array(
			"message" => __( 'The order has been confirmed, and a notification email has been successfully sent to the buyer!', 'wordpress-simple-paypal-shopping-cart' ),
		));
	}

}

new WPSC_Admin_Ajax();