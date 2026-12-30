<?php
/**
 * The order emails of WPSC_Email_Handler: the merge tags, and the From and Content-Type headers.
 */
class Test_Emails extends WP_UnitTestCase {

	/**
	 * @var array The emails sent during the test (the 'pre_wp_mail' filter keeps them instead of sending them).
	 */
	private $emails = array();

	public function set_up() {
		parent::set_up();
		WPSC_Test_Helper::reset_cart();
		$this->emails = array();
		add_filter( 'pre_wp_mail', array( $this, 'keep_email' ), 10, 2 );

		update_option( 'wpspc_buyer_from_email', 'Test Shop <shop@example.com>' );
		update_option( 'wpspc_notify_email_address', 'notify@example.com' );
		update_option( 'wpsc_send_buyer_payment_instruction_email', '1' );
		update_option( 'wpsc_buyer_payment_instruction_email_subject', 'Order {order_id}' );
		update_option( 'wpsc_buyer_payment_instruction_email_body', "Dear {first_name}\n{product_details}" );
		update_option( 'wpsc_send_seller_manual_checkout_notification_email', '1' );
		update_option( 'wpsc_seller_manual_checkout_notification_email_subject', 'New order' );
		update_option( 'wpsc_seller_manual_checkout_notification_email_body', "Order from {payer_email}\nCoupon: {coupon_code}" );
	}

	public function tear_down() {
		remove_filter( 'pre_wp_mail', array( $this, 'keep_email' ), 10 );
		WPSC_Test_Helper::reset_cart();
		parent::tear_down();
	}

	public function keep_email( $return, $atts ) {
		$this->emails[] = $atts;
		return true;
	}

	private function create_order() {
		$order_id = self::factory()->post->create( array( 'post_type' => WPSC_Cart::POST_TYPE ) );
		update_post_meta( $order_id, 'wpsc_first_name', 'Ana' );
		update_post_meta( $order_id, 'wpsc_email_address', 'buyer@example.com' );
		update_post_meta( $order_id, 'wpspsc_items_ordered', 'Test Mug x 2 - $24.00' );
		update_post_meta( $order_id, 'wpsc_applied_coupon', 'SAVE10' );
		return $order_id;
	}

	private function find_email( $to ) {
		foreach ( $this->emails as $email ) {
			if ( $email['to'] === $to ) {
				return $email;
			}
		}
		return null;
	}

	public function test_manual_checkout_emails_in_plain_text() {
		$order_id = $this->create_order();

		WPSC_Email_Handler::send_manual_checkout_notification_emails( $order_id );

		$buyer = $this->find_email( 'buyer@example.com' );
		$this->assertNotNull( $buyer, 'The payment instructions email was not sent to the buyer.' );
		$this->assertSame( 'Order ' . $order_id, $buyer['subject'] );
		$this->assertSame( "Dear Ana\nTest Mug x 2 - \$24.00", $buyer['message'] );
		$this->assertSame( array( "From: Test Shop <shop@example.com>\r\n" ), $buyer['headers'] );

		$seller = $this->find_email( 'notify@example.com' );
		$this->assertNotNull( $seller, 'The seller notification was not sent.' );
		$this->assertSame( "Order from buyer@example.com\nCoupon: SAVE10", $seller['message'] );
		$this->assertSame( array( "From: Test Shop <shop@example.com>\r\n" ), $seller['headers'] );
	}

	/**
	 * Fixed after 5.3.4: with HTML emails, the buyer's payment instructions email lost its From header
	 * (the Content-Type header replaced the headers instead of being added to them).
	 */
	public function test_manual_checkout_emails_in_html_keep_the_from_header() {
		update_option( 'wpsc_email_content_type', 'html' );
		$order_id = $this->create_order();

		WPSC_Email_Handler::send_manual_checkout_notification_emails( $order_id );

		$content_type = 'Content-Type: text/html; charset="' . get_bloginfo( 'charset' ) . '"';
		foreach ( array( 'buyer@example.com', 'notify@example.com' ) as $to ) {
			$email = $this->find_email( $to );
			$this->assertNotNull( $email, "No email was sent to {$to}." );
			$this->assertSame( array( "From: Test Shop <shop@example.com>\r\n", $content_type ), $email['headers'], "The headers of the email to {$to} are wrong." );
			$this->assertStringContainsString( '<br />', $email['message'], "The email to {$to} is not converted to HTML line breaks." );
		}
	}

	/**
	 * Fixed after 5.3.5 (reported by peaceba): the payment instructions email is sent before the order is paid,
	 * so the buyer's copy must not have the download links. The seller notification keeps them.
	 */
	public function test_the_payment_instructions_email_has_no_download_links() {
		$order_id = $this->create_order();
		update_post_meta( $order_id, 'wpspsc_items_ordered', "Ebook x 1 - \$9.99\nDownload Link: https://example.com/secret.pdf\n\nMug x 1 - \$5.00\n" );
		update_option( 'wpsc_seller_manual_checkout_notification_email_body', '{product_details}' );

		WPSC_Email_Handler::send_manual_checkout_notification_emails( $order_id );

		$buyer = $this->find_email( 'buyer@example.com' );
		$this->assertStringNotContainsString( 'secret.pdf', $buyer['message'], 'The unpaid order email has the download link.' );
		$this->assertStringContainsString( 'Ebook x 1 - $9.99', $buyer['message'] );
		$this->assertStringContainsString( 'Mug x 1 - $5.00', $buyer['message'] );
		$this->assertStringContainsString( 'secret.pdf', $this->find_email( 'notify@example.com' )['message'], 'The seller notification must keep the download link.' );
	}

	public function test_remove_download_links() {
		$this->assertSame( "A x 1 - \$1.00\nB x 2 - \$4.00\n", WPSC_Email_Handler::remove_download_links( "A x 1 - \$1.00\nDownload Link: https://example.com/a.pdf\nB x 2 - \$4.00\nDownload Link: https://example.com/b.zip" ) );
		$this->assertSame( "A x 1 - \$1.00\r\n", WPSC_Email_Handler::remove_download_links( "A x 1 - \$1.00\r\nDownload Link: https://example.com/a.pdf\r\n" ) );
		$this->assertSame( '', WPSC_Email_Handler::remove_download_links( null ) );
	}

	/**
	 * Fixed after 5.3.8: the resent sale notification uses the normal buyer email, but {phone} was not replaced in it (only {payer_phone} was).
	 */
	public function test_the_resent_sale_email_replaces_both_phone_tags() {
		update_option( 'wpspc_buyer_email_subj', 'Thank you' );
		update_option( 'wpspc_buyer_email_body', 'Phone: [{phone}] [{payer_phone}]' );
		$order_id = $this->create_order();

		//An order without a phone number: the tags are empty, not shown as text.
		WPSC_Email_Handler::send_buyer_sale_notification_email( $order_id );
		$this->assertSame( 'Phone: [] []', $this->emails[0]['message'] );

		update_post_meta( $order_id, 'wpspsc_phone', '+15555550123' );
		WPSC_Email_Handler::send_buyer_sale_notification_email( $order_id );
		$this->assertSame( 'Phone: [+15555550123] [+15555550123]', $this->emails[1]['message'] );
	}

	public function test_no_buyer_email_without_a_valid_address() {
		$order_id = $this->create_order();
		update_post_meta( $order_id, 'wpsc_email_address', 'not-an-email' );

		WPSC_Email_Handler::send_manual_checkout_notification_emails( $order_id );

		$this->assertCount( 1, $this->emails, 'Only the seller notification must be sent.' );
		$this->assertSame( 'notify@example.com', $this->emails[0]['to'] );
	}
}
