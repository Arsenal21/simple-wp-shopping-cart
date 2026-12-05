<?php
/**
 * The order summary of the Thank You page (WPSC_Thank_You::wpsc_ty_output_order_summary()).
 * Fixed after 5.3.5 (reported by peaceba): the download links of a manual checkout order were shown before it was paid.
 */
class Test_Thank_You extends WP_UnitTestCase {

	const FILE_URL = 'https://example.com/wp-content/uploads/secret.pdf';

	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once WP_CART_PATH . 'includes/classes/class.wpsc-thank-you.php';
	}

	private function create_order( $gateway, $status ) {
		$order_id = self::factory()->post->create( array( 'post_type' => WPSC_Cart::POST_TYPE ) );
		update_post_meta( $order_id, 'wpsc_payment_gateway', $gateway );
		update_post_meta( $order_id, 'wpsc_order_status', $status );
		update_post_meta( $order_id, 'wpsc_email_address', 'buyer@example.com' );
		update_post_meta( $order_id, 'wpsc_total_amount', '54.00' );
		update_post_meta(
			$order_id,
			'wpsc_cart_items',
			array(
				WPSC_Test_Helper::make_item( 'Secret Ebook', '49', 1, '0', array( 'file_url' => self::FILE_URL, 'digital_flag' => '1' ) ),
				WPSC_Test_Helper::make_item( 'Sticker', '5', 1 ),
			)
		);
		return $order_id;
	}

	private function order_summary( $order_id ) {
		ob_start();
		WPSC_Thank_You::wpsc_ty_output_order_summary( $order_id );
		return ob_get_clean();
	}

	public function test_an_unpaid_manual_checkout_order_shows_the_summary_without_the_download_links() {
		$output = $this->order_summary( $this->create_order( 'manual', 'Pending' ) );

		$this->assertStringContainsString( 'Your order has been received', $output );
		$this->assertStringContainsString( 'Secret Ebook', $output );
		$this->assertStringContainsString( 'Sticker', $output );
		$this->assertStringNotContainsString( 'secret.pdf', $output, 'The download link of an unpaid order is shown.' );
		$this->assertStringContainsString( 'The download links will be sent to you by email once your payment is confirmed.', $output );
	}

	public function test_a_paid_manual_checkout_order_shows_the_download_links() {
		$output = $this->order_summary( $this->create_order( 'manual', 'Paid' ) );

		$this->assertStringContainsString( 'href="' . self::FILE_URL . '"', $output );
		$this->assertStringNotContainsString( 'once your payment is confirmed', $output );
	}

	public function test_a_paid_paypal_order_shows_the_download_links() {
		$output = $this->order_summary( $this->create_order( 'paypal_standard', 'Paid' ) );

		$this->assertStringContainsString( 'href="' . self::FILE_URL . '"', $output );
	}

	public function test_an_unpaid_paypal_order_shows_only_the_waiting_message() {
		$output = $this->order_summary( $this->create_order( 'paypal_standard', 'In Progress' ) );

		$this->assertStringContainsString( 'awaiting payment confirmation', $output );
		$this->assertStringNotContainsString( 'secret.pdf', $output );
		$this->assertStringNotContainsString( 'Secret Ebook', $output );
	}

	public function test_an_order_without_digital_items_has_no_downloads_section() {
		$order_id = $this->create_order( 'manual', 'Pending' );
		update_post_meta( $order_id, 'wpsc_cart_items', array( WPSC_Test_Helper::make_item( 'Sticker', '5', 1 ) ) );

		$output = $this->order_summary( $order_id );

		$this->assertStringNotContainsString( 'Downloads', $output );
	}
}
