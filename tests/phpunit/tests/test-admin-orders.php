<?php
/**
 * The Cart Orders screen in wp-admin: the order search and saving an order (includes/admin/wp_shopping_cart_orders.php).
 */
class Test_Admin_Orders extends WP_UnitTestCase {

	private $saved_get;
	private $saved_post;
	private $saved_pagenow;
	private $ana;
	private $brien;

	public function set_up() {
		parent::set_up();
		$this->saved_get     = $_GET;
		$this->saved_post    = $_POST;
		$this->saved_pagenow = isset( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : null;

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wpsc_create_orders_page();

		$this->ana   = $this->create_order( 'Ana', 'Lopez', 'ana@example.com' );
		$this->brien = $this->create_order( 'Sam', "O'Brien", 'sam@example.org' );
	}

	public function tear_down() {
		$_GET               = $this->saved_get;
		$_POST              = $this->saved_post;
		$GLOBALS['pagenow'] = $this->saved_pagenow;
		parent::tear_down();
	}

	private function create_order( $first_name, $last_name, $email ) {
		$order_id = self::factory()->post->create( array( 'post_type' => WPSC_Cart::POST_TYPE ) );
		update_post_meta( $order_id, 'wpsc_first_name', $first_name );
		update_post_meta( $order_id, 'wpsc_last_name', $last_name );
		update_post_meta( $order_id, 'wpsc_email_address', $email );
		return $order_id;
	}

	/**
	 * Runs the main query of the Cart Orders screen for a search.
	 *
	 * @return int[] The IDs of the found orders, sorted.
	 */
	private function search_orders( $text, $extra_args = array() ) {
		global $wpdb;

		$args = array_merge(
			array(
				'post_type' => WPSC_Cart::POST_TYPE,
				's'         => $text,
			),
			$extra_args
		);

		//WordPress adds slashes to the request values.
		$_GET               = wp_slash( $args );
		$GLOBALS['pagenow'] = 'edit.php';
		set_current_screen( 'edit-' . WPSC_Cart::POST_TYPE );

		$query                   = new WP_Query();
		$GLOBALS['wp_the_query'] = $query; //Makes it the main query.

		$wpdb->last_error = '';
		$suppress         = $wpdb->suppress_errors( true );
		$posts            = $query->query(
			wp_slash( $args ) + array(
				'post_status'    => 'publish',
				'posts_per_page' => -1,
			)
		);
		$error = $wpdb->last_error;
		$wpdb->suppress_errors( $suppress );

		$this->assertSame( '', $error, "The search text broke the SQL query: {$text}" );

		$ids = wp_list_pluck( $posts, 'ID' );
		sort( $ids );
		return $ids;
	}

	public function test_search_finds_orders_by_name_and_email() {
		$this->assertSame( array( $this->ana ), $this->search_orders( 'Ana' ), 'First name' );
		$this->assertSame( array( $this->ana ), $this->search_orders( 'lope' ), 'Part of the last name' );
		$this->assertSame( array( $this->ana ), $this->search_orders( 'ana@example.com' ), 'Email address' );
		$this->assertSame( array( $this->ana ), $this->search_orders( 'Ana Lopez' ), 'First and last name' );
		$this->assertSame( array( $this->ana, $this->brien ), $this->search_orders( '@example' ), 'Both orders, each once' );
		$this->assertSame( array( $this->brien ), $this->search_orders( '@example -lopez' ), 'Excluded term' );
		$this->assertSame( array(), $this->search_orders( 'nobody' ) );
	}

	public function test_search_with_special_characters() {
		$this->assertSame( array( $this->brien ), $this->search_orders( "O'Brien" ), 'A quote in the name' );
		$this->assertSame( array(), $this->search_orders( 'A%a' ), '% is not a wildcard' );
		$this->assertSame( array(), $this->search_orders( 'A_a' ), '_ is not a wildcard' );
	}

	/**
	 * Fixed after 5.3.7 (Patchstack report): a quote followed by a closing bracket ended the string in the SQL query,
	 * and the rest of the search text ran as SQL.
	 */
	public function test_search_text_cannot_change_the_sql_query() {
		$texts = array(
			"1))) OR 1=1 -- ')",
			"1))) UNION SELECT 1 -- ')",
			"nobody')",
			"nobody\\')",
			"nobody') OR ('1'='1",
		);
		foreach ( $texts as $text ) {
			$this->assertSame( array(), $this->search_orders( $text, array( 'sentence' => '1' ) ), "Orders were found with: {$text}" );
		}
	}

	public function test_other_queries_on_the_screen_are_not_changed() {
		$this->search_orders( 'Ana' );

		//A second query on the same screen, not the main query.
		$query = new WP_Query(
			array(
				'post_type' => WPSC_Cart::POST_TYPE,
				's'         => 'Lopez',
			)
		);
		$this->assertStringNotContainsString( 'wpsc_last_name', $query->request );
	}

	/**
	 * Fixed after 5.3.7: the phone number was read from the wrong form field, so saving an order erased it.
	 */
	public function test_saving_an_order_keeps_the_phone_number() {
		update_post_meta( $this->ana, 'wpspsc_phone', '555-0100' );

		$_POST = array( 'wpsc_phone' => '555-0199' );
		wpsc_cart_save_orders( $this->ana, get_post( $this->ana ) );

		$this->assertSame( '555-0199', get_post_meta( $this->ana, 'wpspsc_phone', true ) );
		$this->assertSame( '555-0199', get_post_meta( $this->ana, 'wpsc_phone', true ) );
	}
}
