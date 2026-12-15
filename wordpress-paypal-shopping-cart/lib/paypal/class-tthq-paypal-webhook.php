<?php

namespace TTHQ\WPSC\Lib\PayPal;

/**
 * A Webhook class. Represents a webhook object with parameters in a given mode.
 */
class PayPal_Webhook {
	/**
	 * The webhook API resourse ID.
	 */
	protected $id;

	/**
	 * The webhook mode.
	 */
	protected $mode;

	 //The paypal request API object (for sending POST and GET requests to PayPal API endpoints)
	protected $paypal_req_api;

	protected $live_client_id;
	protected $live_secret;
	protected $sandbox_client_id;
	protected $sandbox_secret;
	/**
	 * Creates a webhook for given mode.
	 *
	 * @param string $mode The transaction mode (`production` or `sandbox`).
	 */
	public function __construct() {
		//Setup the PayPal API request object so that we can use it to make pre-made API requests easily.
		$settings = PayPal_PPCP_Config::get_instance();
		$this->live_client_id = $settings->get_value('paypal-live-client-id');
		$this->live_secret = $settings->get_value('paypal-live-secret-key');    
		$this->sandbox_client_id = $settings->get_value('paypal-sandbox-client-id');
		$this->sandbox_secret = $settings->get_value('paypal-sandbox-secret-key');
		$sandbox_enabled = $settings->get_value('enable-sandbox-testing');
		$paypal_mode = $sandbox_enabled ? 'sandbox' : 'production';
		$paypal_req_api = PayPal_Request_API::get_instance();
		$paypal_req_api->set_mode_and_api_credentials( $paypal_mode, $this->live_client_id, $this->live_secret, $this->sandbox_client_id, $this->sandbox_secret );            

		$this->paypal_req_api = $paypal_req_api;
		$this->mode = $paypal_req_api->get_api_environment_mode();
		$this->id = PayPal_Utility_Functions::get_option( 'paypal_webhook_id_' . $this->mode );
	}

	/**
	 * Sets the webhook mode. Used to override/set the mode (if needed) after the object is created.
	 */
	public function set_mode_and_api_creds_for_webhook( $mode, $client_id, $secret ) {
		//Set the environment mode.
		$this->mode = $mode;

		//The mode has been overridden. Need to update the webhook ID as well.
		$this->id = PayPal_Utility_Functions::get_option( 'paypal_webhook_id_' . $this->mode );

		//Update the PayPal API request object with the new mode and credentials.
		$paypal_req_api = PayPal_Request_API::get_instance();
		$this->paypal_req_api = $paypal_req_api;
		$this->paypal_req_api->set_api_environment_mode( $this->mode );
		$this->paypal_req_api->set_api_credentials( $client_id, $secret );
	}

	public function set_mode_and_api_creds_based_on_mode( $mode ) {
		if( $mode == 'sandbox' ){
			$client_id = $this->sandbox_client_id;
			$secret = $this->sandbox_secret;
		} else {
			$client_id = $this->live_client_id;
			$secret = $this->live_secret;
		}
		$this->set_mode_and_api_creds_for_webhook( $mode, $client_id, $secret );
	}

	/**
	 * Retrieves the webhook id
	 *
	 * @return string
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Saves webhook ID in settings.
	 *
	 * @param string $id The Woebhook PayPal ID.
	 */
	public function set_id( $id ) {
		PayPal_Utility_Functions::update_option( 'paypal_webhook_id_' . $this->mode, $id );
		$this->id = $id;
	}

	/**
	 * Retrieves the webhook listener URL
	 *
	 * @param string|null $mode The mode (`production` or `sandbox`); the webhook's mode by default.
	 * @return string
	 */
	public function get_url( $mode = null ) {
		//Example Webhook URL - https://www.example.com/?action=<prefix>_paypal_webhook_event&mode=production
		$webhook_url = add_query_arg(
			array(
				'action' => PayPal_Main::$paypal_webhook_event_query_arg,
				'mode'   => null === $mode ? $this->mode : $mode,
			),
			get_home_url( null, '/', 'https' )
		);
		return $webhook_url;
	}

	/**
	 * Retrieves the Webhook details via PayPal API
	 * It will retrieve the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 */
	public function get() {
		if ( ! $this->get_id() ) {
			//No webhook ID exists. Need to create new.
			return new \WP_Error( 'INVALID_RESOURCE_ID' );
		}

		$params = array();
		$endpoint = '/v1/notifications/webhooks/'.$this->get_id();

		//$additional_args = array( 'return_raw_response' => '1', 'status_code' => '200' );
		$response = $this->paypal_req_api->get($endpoint, $params );

		if( $response !== false){
			//Response is a success!
			//Array of https://developer.paypal.com/docs/api/webhooks/v1/#definition-event_type
			//$webhook_event_types = $response;
			return $response;
		} else {
			//Error response. Convert to WP_Error object so it can be handled easily by the caller
			//PayPal_Request_API->last_error array will have the detailed error message
			$last_error = $this->paypal_req_api->get_last_error();
			$response = new \WP_Error();
			if( isset( $last_error['error_code'] ) && isset( $last_error['error_message'])){
				$response->add( $last_error['error_code'], $last_error['error_message'] );
			} else {
				$response->add( 'UNKNOWN_ERROR', 'Unknown error occurred while retrieving the webhook details.' );
			}
			return $response;
		}
	}

	/**
	 * Creates the Webhook for subscription payment events via PayPal API
	 * It will create the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 */
	public function create() {
		//Get the list of event types to be included in the webhook
		$types = self::get_event_types();
		foreach ( $types as &$type ) {
			$type = array( 'name' => $type );
		}

		//Create the params array with the webhook details
		$params = array(
			'url' => $this->get_url(),
			'event_types' => $types,
		);

		$endpoint = '/v1/notifications/webhooks';

		$response = $this->paypal_req_api->post($endpoint, $params);
		if ( $response !== false){
			//Response is a success!
			$created_webhook_id = $response->id;
			$this->set_id( $created_webhook_id );
			return $response;
		} else {
			//Error response. Convert to WP_Error object so it can be handled easily by the caller
			//PayPal_Request_API->last_error array will have the detailed error message
			$last_error = $this->paypal_req_api->get_last_error();
			$response = new \WP_Error();
			if( isset( $last_error['error_code'] ) && isset( $last_error['error_message'])){
				$response->add( $last_error['error_code'], $last_error['error_message'] );
			} else {
				$response->add( 'UNKNOWN_ERROR', 'Unknown error occurred while creating the webhook.' );
			}
			return $response;
		}
	}

	/**
	 * Replaces the URL and the event types of the existing webhook with the current ones (see get_url() and get_event_types()) via PayPal API.
	 * It will update the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 * On an error, the WP_Error data has the HTTP status code (`http_code`), 404 when the webhook doesn't exist (for this PayPal app).
	 *
	 * @see https://developer.paypal.com/docs/api/webhooks/v1/#webhooks_update
	 */
	public function update_url_and_event_types() {
		$types = array();
		foreach ( self::get_event_types() as $type ) {
			$types[] = array( 'name' => $type );
		}

		$params = array(
			array(
				'op'    => 'replace',
				'path'  => '/url',
				'value' => $this->get_url(),
			),
			array(
				'op'    => 'replace',
				'path'  => '/event_types',
				'value' => $types,
			),
		);

		$endpoint = '/v1/notifications/webhooks/' . $this->get_id();

		$response = $this->paypal_req_api->patch( $endpoint, $params );
		if ( $response !== false ) {
			//Response is a success!
			return $response;
		} else {
			//Error response. Convert to WP_Error object so it can be handled easily by the caller
			$last_error = $this->paypal_req_api->get_last_error();
			$data       = array( 'http_code' => isset( $last_error['http_code'] ) ? (int) $last_error['http_code'] : 0 );
			$response   = new \WP_Error();
			if ( isset( $last_error['error_code'] ) && isset( $last_error['error_message'] ) ) {
				$response->add( $last_error['error_code'], $last_error['error_message'], $data );
			} else {
				$response->add( 'UNKNOWN_ERROR', 'Unknown error occurred while updating the webhook.', $data );
			}
			return $response;
		}
	}

	/**
	 * Finds the webhook of the PayPal app (the API credentials set in the $this->paypal_req_api object) for this site's webhook URL.
	 * PayPal doesn't let an app create a second webhook for the same URL, so a webhook that the app already has (for example, the
	 * site used this PayPal account before) is used again.
	 *
	 * @see https://developer.paypal.com/docs/api/webhooks/v1/#webhooks_list
	 *
	 * @return string The webhook ID, or an empty string.
	 */
	public function find_id_by_url() {
		$response = $this->paypal_req_api->get( '/v1/notifications/webhooks', array() );
		if ( $response === false || empty( $response->webhooks ) || ! is_array( $response->webhooks ) ) {
			return '';
		}
		$url = $this->get_url();
		foreach ( $response->webhooks as $webhook ) {
			if ( isset( $webhook->id, $webhook->url ) && $webhook->url === $url ) {
				return (string) $webhook->id;
			}
		}
		return '';
	}

	/**
	 * Makes sure that the webhook of the given mode exists in the PayPal account of the current API credentials, for the site's current
	 * webhook URL, and receives the current event types (see get_event_types()), so the site gets new event types after a plugin update
	 * without the webhook being recreated by hand:
	 * - the saved webhook gets the current URL and event types (PATCH); if it no longer exists in PayPal, a new one is created;
	 * - when the API credentials (the client ID) changed, the saved webhook belongs to the previous PayPal app, so it isn't used: the
	 *   app's own webhook for the site's URL is used, or a new one is created.
	 * What it was done for (the client ID, the webhook URL and the event types) is saved, so PayPal is called again only when one of them
	 * changes. After a failure it tries again a day later, or at once when one of them changes (it runs in the admin, see
	 * check_and_update_webhooks_for_this_site()).
	 *
	 * @param string $mode The mode (`production` or `sandbox`).
	 */
	public function check_and_update_webhook_for_mode( $mode ) {
		if ( 'sandbox' === $mode ) {
			$client_id = $this->sandbox_client_id;
			$secret    = $this->sandbox_secret;
		} else {
			$mode      = 'production';
			$client_id = $this->live_client_id;
			$secret    = $this->live_secret;
		}
		if ( empty( $client_id ) || empty( $secret ) ) {
			//No API credentials for this mode.
			return;
		}

		$check = array(
			'client_id'   => (string) $client_id,
			'url'         => $this->get_url( $mode ),
			'event_types' => implode( ',', self::get_event_types() ),
		);
		$check_option = 'paypal_webhook_check_' . $mode;
		$saved_check  = PayPal_Utility_Functions::get_option( $check_option );
		if ( PayPal_Utility_Functions::get_option( 'paypal_webhook_id_' . $mode ) && $saved_check === $check ) {
			//Already done for the current credentials, URL and event types.
			return;
		}
		$retry_transient = PayPal_Utility_Functions::auto_prefix( 'paypal_webhook_update_retry_' . $mode, '_' );
		if ( get_transient( $retry_transient ) === md5( serialize( $check ) ) ) {
			//It failed less than a day ago, for the same credentials, URL and event types.
			return;
		}

		if ( ! is_array( $saved_check ) || ! isset( $saved_check['client_id'] ) || $saved_check['client_id'] !== $check['client_id'] ) {
			//Not checked yet for these API credentials. The cached access token (kept for 8 hours) may still be one of the previous
			//credentials, and the requests would then go to the previous PayPal account: a new token is created.
			PayPal_Bearer::delete_cached_token();
		}
		$this->set_mode_and_api_creds_for_webhook( $mode, $client_id, $secret );

		if ( $this->get_id() && is_array( $saved_check ) && isset( $saved_check['client_id'] ) && $saved_check['client_id'] !== $check['client_id'] ) {
			//The API credentials changed (for example, another PayPal account was connected). The saved webhook belongs to the previous PayPal app.
			PayPal_Utility_Functions::log( 'Webhook check for ' . $mode . ' mode: the API credentials changed, the webhook of the previous credentials (' . $this->get_id() . ') is no longer used.', true );
			$this->forget_id();
		}

		$success = false;
		$msg     = '';
		if ( $this->get_id() ) {
			$response = $this->update_url_and_event_types();
			if ( ! is_wp_error( $response ) ) {
				$success = true;
				$msg     = 'The webhook URL and event types have been updated.';
			} else {
				$error_data = $response->get_error_data();
				if ( isset( $error_data['http_code'] ) && 404 === $error_data['http_code'] ) {
					//The webhook no longer exists in PayPal (for example, it was deleted in the PayPal account). A new one is created below.
					PayPal_Utility_Functions::log( 'Webhook check for ' . $mode . ' mode: the webhook ' . $this->get_id() . ' no longer exists in PayPal, a new one will be created.', true );
					$this->forget_id();
				} else {
					$msg = $response->get_error_message();
				}
			}
		}
		if ( ! $success && ! $this->get_id() ) {
			$existing_id = $this->find_id_by_url();
			if ( '' !== $existing_id ) {
				//The PayPal app already has a webhook for the site's URL.
				$this->set_id( $existing_id );
				$response = $this->update_url_and_event_types();
				$success  = ! is_wp_error( $response );
				$msg      = $success ? 'The existing webhook ' . $existing_id . ' of the PayPal app for the site\'s webhook URL is used, its event types have been updated.' : $response->get_error_message();
			} else {
				$ret     = $this->check_and_create_webhook();
				$success = isset( $ret['status'] ) && 'yes' === $ret['status'];
				$msg     = isset( $ret['msg'] ) ? $ret['msg'] : '';
			}
		}

		if ( $success ) {
			PayPal_Utility_Functions::update_option( $check_option, $check );
			delete_transient( $retry_transient );
			PayPal_Utility_Functions::log( 'Webhook check for ' . $mode . ' mode: ' . $msg, true );
		} else {
			set_transient( $retry_transient, md5( serialize( $check ) ), DAY_IN_SECONDS );
			PayPal_Utility_Functions::log( 'Webhook check for ' . $mode . ' mode failed (it will be tried again in a day). Error: ' . $msg, false );
		}
	}

	/**
	 * Forgets the saved webhook ID of the current mode (the webhook itself isn't deleted in PayPal).
	 */
	protected function forget_id() {
		PayPal_Utility_Functions::delete_option( 'paypal_webhook_id_' . $this->mode );
		$this->id = '';
	}

	/**
	 * Deletes the Webhook via PayPal API
	 * It will delete the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 */
	public function delete() {
		$params = array();
		$additional_args = array();
		$endpoint = '/v1/notifications/webhooks/'.$this->get_id();

		$response = $this->paypal_req_api->delete($endpoint, $params, $additional_args);
		if ( $response !== false){
			//Response is a success!
			PayPal_Utility_Functions::delete_option( 'paypal_webhook_id_' . $this->mode );
			return $response;
		} else {
			//Error response. Convert to WP_Error object so it can be handled easily by the caller
			//PayPal_Request_API->last_error array will have the detailed error message
			$last_error = $this->paypal_req_api->get_last_error();
			$response = new \WP_Error();
			if( isset( $last_error['error_code'] ) && isset( $last_error['error_message'])){
				$response->add( $last_error['error_code'], $last_error['error_message'] );
			} else {
				$response->add( 'UNKNOWN_ERROR', 'Unknown error occurred while deleting the webhook.' );
			}
			return $response;
		}
	}

	/**
	 * Verifies webhook event via PayPal API.
	 *
	 * @see https://developer.paypal.com/docs/api-basics/notifications/webhooks/notification-messages/
	 *
	 * @param array $event   The event data received from PayPal API.
	 * @param array $headers The request headers received from PayPal API.
	 */
	public function verify_webhook_signature( $event, $headers ) {
		$headers = array_intersect_key(
			$headers,
			array(
				'PAYPAL-TRANSMISSION-ID'   => '',
				'PAYPAL-TRANSMISSION-TIME' => '',
				'PAYPAL-CERT-URL'          => '',
				'PAYPAL-AUTH-ALGO'         => '',
				'PAYPAL-TRANSMISSION-SIG'  => '',
			)
		);

		if ( 5 > count( $headers ) ) {
			return new \WP_Error(
				'invalid_headers',
				'',
				array(
					'msg'  => 'Invalid headers',
					'data' => $headers,
				)
			);
		}

		$params = array(
			'transmission_id'   => $headers['PAYPAL-TRANSMISSION-ID'],
			'transmission_time' => $headers['PAYPAL-TRANSMISSION-TIME'],
			'cert_url'          => $headers['PAYPAL-CERT-URL'],
			'auth_algo'         => $headers['PAYPAL-AUTH-ALGO'],
			'transmission_sig'  => $headers['PAYPAL-TRANSMISSION-SIG'],
			'webhook_id'        => $this->get_id(),
			'webhook_event'     => $event,
		);

		//https://developer.paypal.com/docs/api/webhooks/v1/#verify-webhook-signature_post
		$endpoint = '/v1/notifications/verify-webhook-signature';

		//A successful Verify POST should return 200 status code.
		$additional_args = array();
		//$additional_args['return_raw_response'] = true;//Return the raw response instead of the parsed JSON response.
		$additional_args['status_code'] = 200;
		$response = $this->paypal_req_api->post($endpoint, $params, $additional_args);
		if ( $response !== false){
			//Response is a success! {"verification_status": "SUCCESS"}
			return $response;
		} else {
			//PayPal_Request_API->last_error array will have the detailed error message
			return false;
		}
	}

	/**
	 * Returns a list of events to listen to.
	 *
	 * @return array
	 */
	public static function get_event_types() {
		return array(
			'PAYMENT.SALE.COMPLETED',              // A payment is made on a subscription.
			'PAYMENT.SALE.REFUNDED',               // A merchant refunds a sale.
			'PAYMENT.SALE.REVERSED',               // A payment is reversed on a subscription.
			'PAYMENT.CAPTURE.COMPLETED',           // A payment capture completes (also one that PayPal held as PENDING).
			'PAYMENT.CAPTURE.DENIED',              // A payment capture that PayPal held as PENDING is denied.
			'PAYMENT.CAPTURE.REFUNDED',            // A merchant refunds a payment capture.
			'PAYMENT.CAPTURE.REVERSED',            // A payment capture is reversed.
			'BILLING.SUBSCRIPTION.CREATED',        // A subscription is created.
			'BILLING.SUBSCRIPTION.ACTIVATED',      // A subscription is activated.
			'BILLING.SUBSCRIPTION.UPDATED',        // A subscription is updated.
			'BILLING.SUBSCRIPTION.EXPIRED',        // A subscription expires.
			'BILLING.SUBSCRIPTION.CANCELLED',      // A subscription is cancelled.
			'BILLING.SUBSCRIPTION.SUSPENDED',      // A subscription is suspended.
			'BILLING.SUBSCRIPTION.PAYMENT.FAILED', // Payment failed on subscription.
		);
	}

	/**
	 * Checks whether webhooks are created for a current site. 
	 * It will check the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 *
	 * @return array
	 */
	public function check_webhook() {
		$response = $this->get();

		if( is_wp_error( $response ) ){
			//Error response
			$ret = array(
				'status'  => 'no', /* Webhook does not exist */
				'hidebtn' => false,
			);
			$error_code = $response->get_error_code();
			if ( $error_code === 'INVALID_RESOURCE_ID' ) {
				$ret['msg'] = __( 'No webhook found. Use the following Create Webhook button to create a new webhook automatically in your PayPal account.', 'wordpress-simple-paypal-shopping-cart');
				//No webhook exists in PayPal. Delete the webhook ID (if any) from our DB to clean it up (so it can be created again).
				PayPal_Utility_Functions::delete_option( 'paypal_webhook_id_' . $this->mode );
			} elseif ( $error_code === 'UNAUTHORIZED' ) {
				/* translators: %s: PayPal mode (sandbox or live). */
				$ret['msg'] = $response->get_error_message() . '. ' . sprintf( __( 'PayPal API Credential information is missing in settings. Please enter valid PayPal API Credentials in the General Settings tab for %s mode.', 'wordpress-simple-paypal-shopping-cart' ), $this->mode );
			} elseif ( $error_code === 'invalid_client' ) {
				/* translators: %s: PayPal mode (sandbox or live). */
				$ret['msg'] = sprintf( __( 'Invalid or Missing API Credentials! Check the plugin settings and enter valid API credentials in the PayPal Credentials section for %s mode.', 'wordpress-simple-paypal-shopping-cart' ), $this->mode );
			} else {
				$ret['msg'] = $response->get_error_message();
			}
			return $ret;
		}

		//Successfull response
		$ret = array();
		$ret['status']  = 'yes'; //Webhook exists.
		$ret['msg']     = __( 'Webhook exists. If you still have issues with webhooks, you can delete it and create again.', 'wordpress-simple-paypal-shopping-cart' );
		$ret['hidebtn'] = true;
		return $ret;
	}

	/**
	 * Checks and creates a webhook for the site.
	 * It will check and create the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 * 
	 * @return array
	 */
	public function check_and_create_webhook(){
		//First check if webhook already exists for the mode and account set in $this->paypal_req_api object.
		$ret = $this->check_webhook();
		if ( $ret['status'] == 'yes' ) {
			//Webhook already exists. No need to create a new one.
			return $ret;
		}

		// Webhook does not exist. Create a new one.

		// Check if webhook URL is using HTTPS.
		$ret = array();
		$webhook_url = $this->get_url();
		$protocol = wp_parse_url( $webhook_url, PHP_URL_SCHEME );
		if ( $protocol !== 'https' ) {
			$ret['status'] = 'no';
			$ret['msg']    = __( 'Invalid webhook URL.', 'wordpress-simple-paypal-shopping-cart' )  . ': ' . __( 'Note that the PayPal subscription API requires your site to use HTTPS URLs. You must use an SSL certificate with HTTPS URLs to complete the setup of the subscription addon and use it.', 'wordpress-simple-paypal-shopping-cart' );
			return $ret;
		}

		$response = $this->create();
		if ( ! is_wp_error( $response ) ) {
			// webhook created.
			$ret['status']  = 'yes';
			$ret['hidebtn'] = true;
			$ret['msg'] = __( 'Webhook has been created.', 'wordpress-simple-paypal-shopping-cart' );
		} else {
			// Error occurred during webhook creation.
			$ret['status'] = 'no';
			$ret['msg'] = $response->get_error_message() . ': ' . json_encode( $response->get_error_data() );
		}
		return $ret;
	}

	/**
	 * Check and delete the webhook for the site.
	 * It will check and delete the webhook based on the mode and credentials set in the $this->paypal_req_api object.
	 * 
	 * @return array
	 */
	public function check_and_delete_webhook() {
		//First check if webhook exists for the mode and account set in $this->paypal_req_api object.
		$ret = $this->check_webhook();
		if ( $ret['status'] == 'yes' ) {
			//Webhook exists. Try to delete it.
			$response = $this->delete();
			if ( !is_wp_error( $response )){
				//Webhook deleted.
				$ret['success'] = true;
				$ret['msg'] = __( 'Webhook has been deleted.', 'wordpress-simple-paypal-shopping-cart' );
				return $ret;
			} else {
				//Error occurred during webhook deletion.
				$ret['success'] = false;
				$ret['msg'] = $response->get_error_message() . ': ' . json_encode( $response->get_error_data() );
				return $ret;
			}
		}

		// Webhook does not exist. Nothing to delete.
		$ret = array();
		$ret['success'] = false;
		$ret['msg'] = __( 'No webhook found. Nothing to delete.', 'wordpress-simple-paypal-shopping-cart' );
		//No webhook exists in PayPal. Delete the webhook ID (if any) from our DB to clean it up (so it can be created again).
		PayPal_Utility_Functions::delete_option( 'paypal_webhook_id_' . $this->mode );

		return $ret;	
	}

	public function check_and_create_webhook_for_live_mode(){
		if( !empty($this->live_client_id) && !empty($this->live_secret) ){
			$this->set_mode_and_api_creds_for_webhook( 'production', $this->live_client_id, $this->live_secret );
			$ret = $this->check_and_create_webhook();
			return $ret;
		} else {
			//Live mode credentials are not set. We will show a notice to the admin using admin_notice hook.
			PayPal_Utility_Functions::log( 'Live mode API credentials are not set.', true );
			$ret = array();
			$ret['success'] = false;
			$ret['msg'] = __( 'Live mode credentials are not set. Cannot create webhook.', 'wordpress-simple-paypal-shopping-cart' );
			return $ret;
		}
	}

	public function check_and_create_webhook_for_sandbox_mode(){
		if( !empty($this->sandbox_client_id) && !empty($this->sandbox_secret) ){
			$this->set_mode_and_api_creds_for_webhook( 'sandbox', $this->sandbox_client_id, $this->sandbox_secret );
			$ret = $this->check_and_create_webhook();
			return $ret;
		} else {
			//Sandbox mode credentials are not set. We will show a notice to the admin using admin_notice hook.
			PayPal_Utility_Functions::log( 'Sandbox mode API credentials are not set.', true );
			$ret = array();
			$ret['success'] = false;
			$ret['msg'] = __( 'Sandbox mode credentials are not set. Cannot create webhook.', 'wordpress-simple-paypal-shopping-cart' );
			return $ret;			
		}
	}

	/**
	 * Check and create webhooks for both modes (live and sandbox).
	 * This function is specfic to the plugin in question and how it plans to create the webhooks.
	 */
	public function check_and_create_webhooks_for_both_modes() {
		$action_result_msg = "";

		//First, handle the live/production mode webhook.
		$ret = $this->check_and_create_webhook_for_live_mode();
		if( isset( $ret['status']) && $ret['status'] == 'no' ){
			//Webhook creation failed. 
			PayPal_Utility_Functions::log( 'Webhook creation failed for live mode. Error: ' . $ret['msg'], true );
		}
		$action_result_msg .= '<p>Live mode webhook create action result: ' . $ret['msg'] . '</p>';

		//Next, handle the sandbox mode webhook.
		$ret = $this->check_and_create_webhook_for_sandbox_mode();
		if( isset( $ret['status']) && $ret['status'] == 'no' ){
			//Webhook creation failed. 
			PayPal_Utility_Functions::log( 'Webhook creation failed for sandbox mode. Error: ' . $ret['msg'], true );
		}
		$action_result_msg .= '<p>Sandbox mode webhook create action result: ' . $ret['msg'] . '</p>';
		return $action_result_msg;
	}
		
		/**
	 * Check and create webhooks for both modes (live and sandbox).
	 * This function is specfic to the plugin in question and how it plans to create the webhooks.
	 */
	public function check_and_delete_webhooks_for_both_modes() {
		$delete_result = "";
		//First, handle the live/production mode webhook.
		if( !empty($this->live_client_id) && !empty($this->live_secret) ){
			$this->set_mode_and_api_creds_for_webhook( 'production', $this->live_client_id, $this->live_secret );
			$ret = $this->check_and_delete_webhook();
			if( isset( $ret['msg']) ){
				//Webhook delete action result.
				$delete_result .= '<p><strong>Delete Live Webhook: </strong>' . $ret['msg'] . '</p>';
				PayPal_Utility_Functions::log( 'Live Webhook delete action result: ' . $ret['msg'], true );
			}
		} else {
			//Live mode credentials are not set. We will show a notice to the admin using admin_notice hook.
		}

		//Next, handle the sandbox mode webhook.
		if( !empty($this->sandbox_client_id) && !empty($this->sandbox_secret) ){
			$this->set_mode_and_api_creds_for_webhook( 'sandbox', $this->sandbox_client_id, $this->sandbox_secret );
			$ret = $this->check_and_delete_webhook();
			if( isset( $ret['msg']) ){
				//Webhook delete action result.
				$delete_result .= '<p><strong>Delete Sandbox Webhook: </strong>' . $ret['msg'] . '</p>';
				PayPal_Utility_Functions::log( 'Sandbox Webhook delete action result: ' . $ret['msg'], true );
			}			
		} else {
			//Sandbox mode credentials are not set. We will show a notice to the admin using admin_notice hook.
		}
		return $delete_result;
	}
		


}
