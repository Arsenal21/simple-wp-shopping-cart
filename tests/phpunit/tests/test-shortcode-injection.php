<?php
/**
 * Fixed after 5.3.6 (Patchstack report): a visitor could put a shortcode in the product name of an add to cart request.
 * The cart showed the name, and the "Shopping Cart" block output is scanned for shortcodes again as part of the post content,
 * so the shortcode ran (any registered shortcode, with the visitor's attributes) and its output showed in the cart.
 * The add to cart requests now reject [ ] < > in the name (endpoint tests). The cart and Thank You page output makes
 * shortcodes inert, for carts saved before the fix: tested here.
 */
class Test_Shortcode_Injection extends WP_UnitTestCase {

	/**
	 * @var array The attributes of each run of the test shortcode.
	 */
	public static $runs = array();

	const PAYLOAD = '[wpsc_test_marker run=r825626 b=two]';

	public function set_up() {
		parent::set_up();
		WPSC_Test_Helper::reset_cart();
		self::$runs = array();
		add_shortcode(
			'wpsc_test_marker',
			function ( $atts ) {
				self::$runs[] = $atts;
				return 'MARKER_OUTPUT';
			}
		);
		update_option( 'cart_paypal_email', 'seller@example.com' );
		$this->go_to( home_url( '/' ) );
	}

	public function tear_down() {
		remove_shortcode( 'wpsc_test_marker' );
		WPSC_Test_Helper::reset_cart();
		unset( $_GET['cart_id'], $_GET['_wpnonce'] );
		parent::tear_down();
	}

	private function assert_shortcode_did_not_run( $output ) {
		$this->assertSame( array(), self::$runs, 'The shortcode in the item name ran.' );
		$this->assertStringNotContainsString( 'MARKER_OUTPUT', $output );
		$this->assertStringContainsString( '&#x5B;wpsc_test_marker run=r825626 b=two&#x5D;', $output, 'The item name must still be shown (with the brackets encoded).' );
	}

	public function test_neutralize_shortcodes() {
		$this->assertSame( '&#x5B;wpsc_test_marker a=1&#x5D;', wpsc_neutralize_shortcodes( '[wpsc_test_marker a=1]' ) );
		$this->assertSame( '<a>&#x5B;audio src=x&#x5D;</a>', wpsc_neutralize_shortcodes( '<a>[audio src=x]</a>' ), 'A core shortcode must be made inert too.' );
		$this->assertSame( 'var items = [{a: 1}, []];', wpsc_neutralize_shortcodes( 'var items = [{a: 1}, []];' ), 'JavaScript arrays must not change.' );
		$this->assertSame( '[not_a_registered_tag x=1]', wpsc_neutralize_shortcodes( '[not_a_registered_tag x=1]' ) );
		$this->assertSame( 'E2E Shirt (Large +$5)', wpsc_neutralize_shortcodes( 'E2E Shirt (Large +$5)' ) );
		//do_shortcode() turns &#91; and &#93; back into brackets at its end, so the inert form must survive a do_shortcode() call.
		$this->assertSame( '<p>[wpsc_other]&#x5B;wpsc_test_marker a=1&#x5D;</p>', do_shortcode( '<p>[wpsc_other]' . wpsc_neutralize_shortcodes( '[wpsc_test_marker a=1]' ) . '</p>' ) );
		$this->assertSame( array(), self::$runs );
	}

	/**
	 * The steps of the report: the "Shopping Cart" block in the post content.
	 */
	public function test_the_cart_block_does_not_run_a_shortcode_in_an_item_name() {
		WPSC_Test_Helper::set_up_cart( array( WPSC_Test_Helper::make_item( self::PAYLOAD, '9.99' ) ) );

		$output = apply_filters( 'the_content', '<!-- wp:wp-shopping-cart/shopping-cart /-->' );

		$this->assertStringContainsString( 'wpsc_shopping_cart_container', $output, 'The cart block was not rendered.' );
		$this->assert_shortcode_did_not_run( $output );
	}

	public function test_the_cart_shortcode_does_not_run_a_shortcode_in_an_item_name_when_scanned_again() {
		WPSC_Test_Helper::set_up_cart( array( WPSC_Test_Helper::make_item( self::PAYLOAD, '9.99' ) ) );

		//Some page builders scan the output of shortcodes for shortcodes again.
		$output = do_shortcode( do_shortcode( '[show_wp_shopping_cart]' ) );

		$this->assert_shortcode_did_not_run( $output );
	}

	public function test_the_thank_you_page_does_not_run_a_shortcode_in_an_item_name() {
		$cart = WPSC_Test_Helper::set_up_cart( array( WPSC_Test_Helper::make_item( self::PAYLOAD, '9.99' ) ) );
		update_post_meta( $cart->get_cart_cpt_id(), 'wpsc_order_status', 'Paid' );
		update_post_meta( $cart->get_cart_cpt_id(), 'wpsc_total_amount', '9.99' );
		$_GET['cart_id']  = $cart->get_cart_id();
		$_GET['_wpnonce'] = wp_create_nonce( 'wpsc_thank_you_nonce_action' );

		$output = do_shortcode( do_shortcode( '[wpsc_thank_you]' ) );

		$this->assertStringContainsString( 'Your order has been received', $output );
		$this->assert_shortcode_did_not_run( $output );
	}

	public function test_normal_item_names_are_shown_unchanged() {
		WPSC_Test_Helper::set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug (Large +$5)', '15' ) ) );

		$output = apply_filters( 'the_content', '<!-- wp:wp-shopping-cart/shopping-cart /-->' );

		$this->assertStringContainsString( '>Mug (Large +$5)</a>', $output );
		$this->assertStringContainsString( 'name="item_name_1" value="Mug (Large +$5)"', $output );
	}
}
