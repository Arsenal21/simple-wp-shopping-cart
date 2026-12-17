<?php
/**
 * Saving the general settings form (wpsc_show_general_settings_page()).
 */
class Test_General_Settings extends WP_UnitTestCase {

	private $saved_post;
	private $saved_request;

	public function set_up() {
		parent::set_up();
		$this->saved_post    = $_POST;
		$this->saved_request = $_REQUEST;
		require_once WP_CART_PATH . 'includes/admin/wp_shopping_cart_menu_general_settings.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_POST    = $this->saved_post;
		$_REQUEST = $this->saved_request;
		parent::tear_down();
	}

	/**
	 * Submits the form as a browser does. WordPress adds slashes to the $_POST values of each request.
	 *
	 * @return string The settings page that is shown after saving.
	 */
	private function save_settings( $fields ) {
		$_POST = wp_slash(
			array_merge(
				array(
					'info_update'                 => 'true',
					'_wpnonce'                    => wp_create_nonce( 'wp_simple_cart_settings_update' ),
					'cart_payment_currency'       => 'USD',
					'cart_currency_symbol'        => '$',
					'cart_paypal_email'           => 'shop@example.com',
					'addToCartButtonName'         => '',
					'wp_cart_title'               => '',
					'wp_cart_empty_text'          => '',
					'cart_return_from_paypal_url' => '',
					'cart_cancel_from_paypal_url' => '',
					'cart_products_page_url'      => '',
					'cart_checkout_page_url'      => '',
					'wp_cart_paypal_co_page_style' => '',
				),
				$fields
			)
		);
		$_REQUEST = $_POST;

		ob_start();
		wpsc_show_general_settings_page();
		return ob_get_clean();
	}

	/**
	 * Fixed after 5.3.7: each save added backslashes before the quotes, so the terms and conditions link was broken.
	 */
	public function test_saving_again_does_not_add_backslashes_to_the_text_fields() {
		$texts = array(
			'wp_shopping_cart_tnc_text' => 'I accept the shop\'s <a href="https://example.com/terms/" target="_blank">Terms and Conditions</a>',
			'wp_cart_title'             => 'Ana\'s "Best" Cart',
			'wp_cart_empty_text'        => 'There\'s nothing here',
			'addToCartButtonName'       => 'Let\'s buy',
		);

		$fields = $texts;
		for ( $save = 1; $save <= 3; $save++ ) {
			$page = $this->save_settings( $fields );
			foreach ( $texts as $option => $text ) {
				$this->assertSame( $text, get_option( $option ), "The {$option} setting changed after save {$save}." );
				//The next save submits what the form shows now.
				$fields[ $option ] = get_option( $option );
			}
			$this->assertStringContainsString( esc_html( $texts['wp_shopping_cart_tnc_text'] ) . '</textarea>', $page, "The form doesn't show the saved text after save {$save}." );
		}

		$this->assertStringContainsString( '<a href="https://example.com/terms/" target="_blank">', wpsc_generate_tnc_section( 1 ), 'The link in the cart is broken.' );
	}

	public function test_scripts_are_removed_from_the_terms_text() {
		$this->save_settings( array( 'wp_shopping_cart_tnc_text' => 'I accept <a href="https://example.com/" onclick="alert(1)">the terms</a><script>alert(1)</script>' ) );

		$saved = get_option( 'wp_shopping_cart_tnc_text' );
		$this->assertStringContainsString( '<a href="https://example.com/">the terms</a>', $saved );
		$this->assertStringNotContainsString( 'onclick', $saved );
		$this->assertStringNotContainsString( '<script', $saved );
	}
}
