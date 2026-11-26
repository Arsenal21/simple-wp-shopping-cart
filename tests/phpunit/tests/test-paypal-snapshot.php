<?php
/**
 * The PayPal Standard checkout snapshot (fixed after 5.3.5): what the PayPal form asks PayPal to charge is saved when the cart page
 * is shown, and the payment notification is checked against it (wpsc_save_paypal_standard_snapshot(), wpsc_get_paypal_standard_snapshot()).
 * The notification itself is tested by the endpoint tests.
 */
class Test_PayPal_Snapshot extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		WPSC_Test_Helper::reset_cart();
		update_option( 'cart_base_shipping_cost', '1' );
		update_option( 'wpsc_tax_percentage', '10' );
	}

	public function tear_down() {
		WPSC_Test_Helper::reset_cart();
		parent::tear_down();
	}

	private function set_up_cart( $items ) {
		$cart = WPSC_Test_Helper::set_up_cart( $items );
		$cart->calculate_cart_totals_and_postage();
		return $cart;
	}

	public function test_the_snapshot_has_the_items_shipping_and_tax() {
		$cart = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 2, '2' ) ) );

		$snapshot_id = wpsc_save_paypal_standard_snapshot( $cart );
		$snapshot    = wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $snapshot_id );

		$this->assertMatchesRegularExpression( '/^[a-f0-9]{16}$/', $snapshot_id );
		$this->assertNotNull( $snapshot );
		$this->assertCount( 1, $snapshot['items'] );
		$this->assertInstanceOf( 'WPSC_Cart_Item', $snapshot['items'][0] );
		$this->assertSame( 'Mug', $snapshot['items'][0]->get_name() );
		$this->assertSame( 2, $snapshot['items'][0]->get_quantity() );
		$this->assertSame( '5.00', $snapshot['postage_cost'], 'Item shipping 2 x 2 + base shipping 1.' );
		$this->assertSame( '2.40', $snapshot['tax_amount'], '10% of 24.' );
	}

	public function test_the_snapshot_keeps_the_content_when_the_cart_changes() {
		$cart        = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );
		$snapshot_id = wpsc_save_paypal_standard_snapshot( $cart );

		$cart->add_items( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ), WPSC_Test_Helper::make_item( 'Plate', '8', 1 ) ) );
		$cart->calculate_cart_totals_and_postage();
		$new_snapshot_id = wpsc_save_paypal_standard_snapshot( $cart );

		$this->assertNotSame( $snapshot_id, $new_snapshot_id, 'A cart with other items must get another snapshot.' );
		$this->assertCount( 1, wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $snapshot_id )['items'], 'The first snapshot changed.' );
		$this->assertCount( 2, wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $new_snapshot_id )['items'] );
	}

	public function test_the_same_cart_content_uses_the_same_snapshot() {
		$cart = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );

		$snapshot_id = wpsc_save_paypal_standard_snapshot( $cart );

		$this->assertSame( $snapshot_id, wpsc_save_paypal_standard_snapshot( $cart ), 'Showing the cart page again must not make a new snapshot.' );
		$this->assertCount( 1, get_post_meta( $cart->get_cart_cpt_id(), 'wpsc_paypal_snapshots', true ) );
	}

	public function test_only_the_last_5_snapshots_are_kept() {
		$cart = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );
		$ids  = array();
		for ( $quantity = 1; $quantity <= 7; $quantity++ ) {
			$cart->add_items( array( WPSC_Test_Helper::make_item( 'Mug', '12', $quantity ) ) );
			$cart->calculate_cart_totals_and_postage();
			$ids[] = wpsc_save_paypal_standard_snapshot( $cart );
		}

		$this->assertCount( 5, get_post_meta( $cart->get_cart_cpt_id(), 'wpsc_paypal_snapshots', true ) );
		$this->assertNull( wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $ids[0] ), 'The oldest snapshot must be removed.' );
		$this->assertNotNull( wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $ids[6] ) );
	}

	public function test_no_snapshot_for_an_empty_cart() {
		$this->assertSame( '', wpsc_save_paypal_standard_snapshot( WPSC_Cart::get_instance() ) );
	}

	/**
	 * @return array snapshot ID
	 */
	public function invalid_snapshot_ids() {
		return array(
			'empty'          => array( '' ),
			'not found'      => array( '0123456789abcdef' ),
			'not hex'        => array( "abc' OR '1'='1" ),
			'too short'      => array( 'abc' ),
			'an array'       => array( array( 'abc' ) ),
		);
	}

	/**
	 * @dataProvider invalid_snapshot_ids
	 */
	public function test_an_invalid_snapshot_id_finds_nothing( $snapshot_id ) {
		$cart = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );
		wpsc_save_paypal_standard_snapshot( $cart );

		$this->assertNull( wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $snapshot_id ) );
	}

	public function test_a_snapshot_of_another_cart_is_not_found() {
		$cart        = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );
		$snapshot_id = wpsc_save_paypal_standard_snapshot( $cart );
		$other_cart  = self::factory()->post->create( array( 'post_type' => WPSC_Cart::POST_TYPE ) );

		$this->assertNull( wpsc_get_paypal_standard_snapshot( $other_cart, $snapshot_id ) );
	}

	public function test_a_snapshot_with_other_objects_is_not_used() {
		$cart = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );
		update_post_meta( $cart->get_cart_cpt_id(), 'wpsc_paypal_snapshots', array( '0123456789abcdef' => array( 'items' => array( new stdClass() ) ) ) );

		$this->assertNull( wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), '0123456789abcdef' ) );
	}

	public function test_the_cart_page_puts_the_snapshot_id_in_the_paypal_custom_field() {
		update_option( 'cart_paypal_email', 'seller@example.com' );
		$cart = $this->set_up_cart( array( WPSC_Test_Helper::make_item( 'Mug', '12', 1 ) ) );
		$this->go_to( home_url( '/' ) );

		$output = do_shortcode( '[wpsc_show_shopping_cart]' );

		$this->assertMatchesRegularExpression( '/name="custom" value="([^"]+)"/', $output );
		preg_match( '/name="custom" value="([^"]+)"/', $output, $match );
		parse_str( urldecode( $match[1] ), $custom );
		$this->assertSame( $cart->get_cart_id(), $custom['wp_cart_id'] );
		$this->assertNotNull( wpsc_get_paypal_standard_snapshot( $cart->get_cart_cpt_id(), $custom['pp_snap'] ), 'The snapshot of the custom field was not saved.' );
	}
}
