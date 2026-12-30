<?php
/**
 * Saving the Stripe settings form (show_wp_cart_stripe_settings_page()).
 */
class Test_Stripe_Settings extends WP_UnitTestCase {

	private $saved_post;
	private $saved_request;

	public function set_up() {
		parent::set_up();
		$this->saved_post    = $_POST;
		$this->saved_request = $_REQUEST;
		require_once WP_CART_PATH . 'includes/admin/wp_shopping_cart_menu_stripe_settings.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_POST    = $this->saved_post;
		$_REQUEST = $this->saved_request;
		parent::tear_down();
	}

	/**
	 * Submits the form as a browser does (a checkbox that isn't checked is not sent).
	 *
	 * @return string The settings page that is shown after saving.
	 */
	private function save_settings( $fields ) {
		$_POST = wp_slash(
			array_merge(
				array(
					'wpspc_stripe_settings_update'      => 'Save Changes',
					'_wpnonce'                          => wp_create_nonce( 'wpspc_stripe_settings_update' ),
					'wpspc_stripe_live_publishable_key' => '',
					'wpspc_stripe_live_secret_key'      => '',
					'wpspc_stripe_test_publishable_key' => '',
					'wpspc_stripe_test_secret_key'      => '',
					'wpspc_stripe_button_image_url'     => '',
				),
				$fields
			)
		);
		$_REQUEST = $_POST;

		ob_start();
		show_wp_cart_stripe_settings_page();
		return ob_get_clean();
	}

	public function test_the_phone_number_option_is_off_by_default_and_can_be_turned_on_and_off() {
		$checked = '/name="wpsc_stripe_collect_phone_number" value="1"\s+checked=/';
		$this->assertEmpty( get_option( 'wpsc_stripe_collect_phone_number' ) );

		$page = $this->save_settings( array( 'wpsc_stripe_collect_phone_number' => '1' ) );
		$this->assertNotEmpty( get_option( 'wpsc_stripe_collect_phone_number' ) );
		$this->assertMatchesRegularExpression( $checked, $page );

		$page = $this->save_settings( array() );
		$this->assertEmpty( get_option( 'wpsc_stripe_collect_phone_number' ) );
		$this->assertStringContainsString( 'name="wpsc_stripe_collect_phone_number"', $page );
		$this->assertDoesNotMatchRegularExpression( $checked, $page );
	}
}
