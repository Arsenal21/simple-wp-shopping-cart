<?php
/**
 * Endpoint tests only (installed as a must-use plugin on the GitHub Actions test site, never on a real site).
 *
 * - A fake PayPal IPN verification: the plugin sends the payment notification back to PayPal (cmd=_notify-validate)
 *   with wp_safe_remote_post(). This answers "VERIFIED" when the notification has one of WPSC_E2E_PAYPAL_VERIFIED_SIGNS as verify_sign,
 *   and "INVALID" otherwise (like PayPal does for a notification it didn't send). The requests are kept in the 'wpsc_e2e_paypal_requests' option.
 * - Keeps the IPN data that the plugin passes to add-ons after a payment in the 'wpsc_e2e_processed_ipn' option.
 * - A fake PayPal REST API for the PayPal checkout (PPCP) buttons: the access token, creating, capturing and getting an order.
 *   Kept in the 'wpsc_e2e_paypal_api' option. The capture status is COMPLETED, or what the runner sets in 'wpsc_e2e_paypal_capture_status'
 *   (PENDING: PayPal took the payment but holds it, for example for a review).
 *   And the webhooks: creating, listing, getting and updating (PATCH) a webhook, and the webhook signature verification, which answers
 *   SUCCESS only for the PAYPAL-TRANSMISSION-SIG 'e2e-signed' and a webhook that exists in the fake API. Like in PayPal, a webhook belongs
 *   to the PayPal app (the client ID) that created it: other apps don't see it (404), and an app can't create two webhooks for one URL.
 * - Keeps the IPN data that the plugin passes to add-ons after a PayPal checkout (PPCP) payment in the 'wpsc_e2e_ppcp_processed_ipn' option (a list).
 * - A fake Stripe API for the Stripe PHP SDK (Checkout Sessions, PaymentIntents, charges), kept in the 'wpsc_e2e_stripe' option.
 *   The runner "pays" a Checkout Session by changing that option (there is no browser and no Stripe Checkout page).
 * - A shortcode, [wpsc_e2e_marker], that sets the 'wpsc_e2e_marker_ran' option when it runs.
 * - Keeps the emails the site sends in the 'wpsc_e2e_emails' option instead of sending them.
 * - WPSC_E2E_Gadget: a class with a __wakeup() method (like the "gadget" classes an attacker looks for in other plugins).
 *   If an object of it is ever created from saved data, the 'wpsc_e2e_gadget_woken' option is set.
 * - Blocks all other outgoing HTTP requests, so the tests don't depend on the internet.
 */

//verify_sign values PayPal "sent": the generated IPNs, and the anonymized real IPNs in tests/fixtures/paypal-ipn/.
const WPSC_E2E_PAYPAL_VERIFIED_SIGNS = array( 'e2e-verified', 'TEST-VERIFY-SIGN-NOT-REAL' );

//A shortcode that records when it runs: the product name of an add to cart request must never make it run (Patchstack report after 5.3.6).
add_shortcode(
	'wpsc_e2e_marker',
	function () {
		update_option( 'wpsc_e2e_marker_ran', '1', false );
		return 'E2E_MARKER_OUTPUT';
	}
);

//The IPN data that the plugin passes to add-ons after a payment (the 'wpsc_paypal_ipn_processed' hook), so the tests can check it.
add_action(
	'wpsc_paypal_ipn_processed',
	function ( $ipn_data ) {
		update_option( 'wpsc_e2e_processed_ipn', $ipn_data, false );
	}
);

//The PayPal checkout (PPCP) payments that the plugin passes to add-ons (the 'wpsc_paypal_checkout_ipn_processed' hook), one entry per call.
add_action(
	'wpsc_paypal_checkout_ipn_processed',
	function ( $ipn_data ) {
		$processed   = get_option( 'wpsc_e2e_ppcp_processed_ipn', array() );
		$processed[] = array(
			'txn_id' => isset( $ipn_data['txn_id'] ) ? (string) $ipn_data['txn_id'] : '',
			'status' => isset( $ipn_data['status'] ) ? (string) $ipn_data['status'] : '',
		);
		update_option( 'wpsc_e2e_ppcp_processed_ipn', $processed, false );
	}
);

class WPSC_E2E_Gadget {
	public function __wakeup() {
		update_option( 'wpsc_e2e_gadget_woken', '1', false );
	}
}

add_filter(
	'pre_http_request',
	function ( $preempt, $args, $url ) {
		if ( 0 === strpos( $url, 'https://api-m.sandbox.paypal.com/' ) ) {
			list( $status, $body ) = wpsc_e2e_paypal_api_handle( isset( $args['method'] ) ? $args['method'] : 'GET', $url, isset( $args['body'] ) ? $args['body'] : '', isset( $args['headers'] ) ? $args['headers'] : array() );
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( $body ),
				'response' => array(
					'code'    => $status,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}

		if ( false === strpos( $url, 'paypal.com/cgi-bin/webscr' ) ) {
			return new WP_Error( 'wpsc_e2e_blocked', 'Outgoing HTTP requests are blocked on the endpoint test site: ' . $url );
		}

		$body     = is_array( $args['body'] ) ? $args['body'] : array();
		$verified = isset( $body['cmd'] ) && '_notify-validate' === $body['cmd']
			&& isset( $body['verify_sign'] ) && in_array( $body['verify_sign'], WPSC_E2E_PAYPAL_VERIFIED_SIGNS, true );

		$requests   = get_option( 'wpsc_e2e_paypal_requests', array() );
		$requests[] = array(
			'url'  => $url,
			'body' => $body,
		);
		update_option( 'wpsc_e2e_paypal_requests', $requests, false );

		//PayPal can't be reached, or answers with an error page.
		$verify_sign = isset( $body['verify_sign'] ) ? $body['verify_sign'] : '';
		if ( 'e2e-connection-error' === $verify_sign ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		if ( 'e2e-unexpected-response' === $verify_sign ) {
			return array(
				'headers'  => array(),
				'body'     => '<html><body>Service Unavailable</body></html>',
				'response' => array(
					'code'    => 503,
					'message' => 'Service Unavailable',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		}

		return array(
			'headers'  => array(),
			'body'     => $verified ? 'VERIFIED' : 'INVALID',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	},
	10,
	3
);

add_filter(
	'pre_wp_mail',
	function ( $return, $atts ) {
		$emails   = get_option( 'wpsc_e2e_emails', array() );
		$emails[] = array(
			'to'      => is_array( $atts['to'] ) ? implode( ',', $atts['to'] ) : $atts['to'],
			'subject' => $atts['subject'],
			'message' => $atts['message'],
		);
		update_option( 'wpsc_e2e_emails', $emails, false );
		return true;
	},
	10,
	2
);

/*
 * The fake PayPal REST API (sandbox).
 */
function wpsc_e2e_paypal_api_state() {
	$state = get_option( 'wpsc_e2e_paypal_api' );
	if ( ! is_array( $state ) ) {
		$state = array(
			'next'     => 1,
			'orders'   => array(),
			'webhooks' => array(),
			'requests' => array(),
		);
	}
	return $state;
}

/**
 * The client ID of the PayPal app that makes a request: from the Basic authorization (client ID and secret), or from the access token,
 * which the fake API gives as 'e2e-access-token-<client ID>'.
 */
function wpsc_e2e_paypal_api_client_id( $headers ) {
	$authorization = isset( $headers['Authorization'] ) ? (string) $headers['Authorization'] : '';
	if ( 0 === strpos( $authorization, 'Basic ' ) ) {
		$pair = (string) base64_decode( substr( $authorization, 6 ) );
		return false !== strpos( $pair, ':' ) ? strstr( $pair, ':', true ) : $pair;
	}
	if ( 0 === strpos( $authorization, 'Bearer e2e-access-token-' ) ) {
		return substr( $authorization, strlen( 'Bearer e2e-access-token-' ) );
	}
	return '';
}

/**
 * Answers a PayPal REST API request of the plugin.
 *
 * @return array HTTP status code, response body (array).
 */
function wpsc_e2e_paypal_api_handle( $method, $url, $body, $headers = array() ) {
	$state  = wpsc_e2e_paypal_api_state();
	$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
	$method = strtoupper( $method );
	$params = is_string( $body ) ? json_decode( $body, true ) : $body;
	$state['requests'][] = $method . ' ' . $path;
	$result = array( 404, array( 'name' => 'RESOURCE_NOT_FOUND', 'message' => 'No such endpoint: ' . $path ) );

	if ( '/v1/oauth2/token' === $path ) {
		$result = array( 200, array( 'access_token' => 'e2e-access-token-' . wpsc_e2e_paypal_api_client_id( $headers ), 'token_type' => 'Bearer', 'expires_in' => 32400 ) );
	} elseif ( 'POST' === $method && '/v2/checkout/orders' === $path ) {
		//An order for the amount the plugin asks for.
		$id = 'E2EORDER' . $state['next']++;
		$state['orders'][ $id ] = array(
			'id'             => $id,
			'status'         => 'CREATED',
			'purchase_units' => array(
				array( 'amount' => isset( $params['purchase_units'][0]['amount'] ) ? $params['purchase_units'][0]['amount'] : array() ),
			),
		);
		$result = array( 201, $state['orders'][ $id ] );
	} elseif ( 'POST' === $method && preg_match( '#^/v2/checkout/orders/([^/]+)/capture$#', $path, $m ) ) {
		if ( ! isset( $state['orders'][ $m[1] ] ) ) {
			$result = array( 404, array( 'name' => 'RESOURCE_NOT_FOUND', 'message' => 'No such order: ' . $m[1] ) );
		} elseif ( 'CREATED' !== $state['orders'][ $m[1] ]['status'] ) {
			$result = array( 422, array( 'name' => 'UNPROCESSABLE_ENTITY', 'details' => array( array( 'issue' => 'ORDER_ALREADY_CAPTURED' ) ) ) );
		} else {
			//The buyer approved the order on PayPal and the plugin captures it. The order is COMPLETED even when its capture is PENDING.
			$order          = $state['orders'][ $m[1] ];
			$capture_status = get_option( 'wpsc_e2e_paypal_capture_status' ) ? get_option( 'wpsc_e2e_paypal_capture_status' ) : 'COMPLETED';
			$capture        = array(
				'id'     => 'E2ECAPTURE' . $state['next']++,
				'status' => $capture_status,
				'amount' => $order['purchase_units'][0]['amount'],
			);
			if ( 'PENDING' === $capture_status ) {
				$capture['status_details'] = array( 'reason' => 'PENDING_REVIEW' );
			}
			unset( $capture['amount']['breakdown'] );
			$order['status'] = 'COMPLETED';
			$order['payer']  = array(
				'name'          => array( 'given_name' => 'E2E', 'surname' => 'PayPal' ),
				'email_address' => 'ppcp-buyer@example.com',
				'payer_id'      => 'E2EPAYER',
			);
			$order['purchase_units'][0]['payments'] = array( 'captures' => array( $capture ) );
			$state['orders'][ $m[1] ]               = $order;
			$result                                 = array( 201, $order );
		}
	} elseif ( 'GET' === $method && preg_match( '#^/v2/checkout/orders/([^/]+)$#', $path, $m ) ) {
		$result = isset( $state['orders'][ $m[1] ] ) ? array( 200, $state['orders'][ $m[1] ] ) : array( 404, array( 'name' => 'RESOURCE_NOT_FOUND', 'message' => 'No such order: ' . $m[1] ) );
	} elseif ( 'POST' === $method && '/v1/notifications/verify-webhook-signature' === $path ) {
		//PayPal checks the signature of the event for the webhook it was sent to.
		$webhook_id = isset( $params['webhook_id'] ) && is_string( $params['webhook_id'] ) ? $params['webhook_id'] : '';
		$signed     = isset( $params['transmission_sig'] ) && 'e2e-signed' === $params['transmission_sig'];
		$exists     = isset( $state['webhooks'][ $webhook_id ] ) && wpsc_e2e_paypal_api_client_id( $headers ) === $state['webhooks'][ $webhook_id ]['app'];
		$result     = array( 200, array( 'verification_status' => $signed && $exists ? 'SUCCESS' : 'FAILURE' ) );
	} elseif ( 'POST' === $method && '/v1/notifications/webhooks' === $path ) {
		$app = wpsc_e2e_paypal_api_client_id( $headers );
		$url = isset( $params['url'] ) ? $params['url'] : '';
		foreach ( $state['webhooks'] as $webhook ) {
			if ( $app === $webhook['app'] && $url === $webhook['url'] ) {
				$result = array( 400, array( 'name' => 'WEBHOOK_URL_ALREADY_EXISTS', 'message' => 'Webhook URL already exists.' ) );
				break;
			}
		}
		if ( 404 === $result[0] ) {
			$id                       = 'E2EWEBHOOK' . $state['next']++;
			$state['webhooks'][ $id ] = array(
				'id'          => $id,
				'app'         => $app,
				'url'         => $url,
				'event_types' => isset( $params['event_types'] ) ? $params['event_types'] : array(),
			);
			$result = array( 201, $state['webhooks'][ $id ] );
		}
	} elseif ( 'GET' === $method && '/v1/notifications/webhooks' === $path ) {
		//List webhooks: the ones of the app that asks.
		$app      = wpsc_e2e_paypal_api_client_id( $headers );
		$webhooks = array();
		foreach ( $state['webhooks'] as $webhook ) {
			if ( $app === $webhook['app'] ) {
				$webhooks[] = $webhook;
			}
		}
		$result = array( 200, array( 'webhooks' => $webhooks ) );
	} elseif ( preg_match( '#^/v1/notifications/webhooks/([^/]+)$#', $path, $m ) ) {
		if ( ! isset( $state['webhooks'][ $m[1] ] ) || wpsc_e2e_paypal_api_client_id( $headers ) !== $state['webhooks'][ $m[1] ]['app'] ) {
			$result = array( 404, array( 'name' => 'INVALID_RESOURCE_ID', 'message' => 'Webhook not found: ' . $m[1] ) );
		} elseif ( 'GET' === $method ) {
			$result = array( 200, $state['webhooks'][ $m[1] ] );
		} elseif ( 'PATCH' === $method ) {
			//Update webhook: a JSON patch, PayPal supports only "replace" of /url and /event_types.
			$webhook = $state['webhooks'][ $m[1] ];
			$result  = array( 200, null );
			foreach ( is_array( $params ) ? $params : array( null ) as $operation ) {
				if ( ! is_array( $operation ) || ! isset( $operation['op'], $operation['path'], $operation['value'] ) || 'replace' !== $operation['op'] || ! in_array( $operation['path'], array( '/url', '/event_types' ), true ) ) {
					$result = array( 400, array( 'name' => 'INVALID_REQUEST', 'message' => 'Invalid JSON patch: ' . wp_json_encode( $params ) ) );
					break;
				}
				$webhook[ ltrim( $operation['path'], '/' ) ] = $operation['value'];
			}
			if ( 200 === $result[0] ) {
				$state['webhooks'][ $m[1] ] = $webhook;
				$result                     = array( 200, $webhook );
			}
		}
	}

	update_option( 'wpsc_e2e_paypal_api', $state, false );
	return $result;
}

/*
 * The fake Stripe API.
 */
function wpsc_e2e_stripe_state() {
	$state = get_option( 'wpsc_e2e_stripe' );
	if ( ! is_array( $state ) ) {
		$state = array(
			'next'            => 1,
			'sessions'        => array(),
			'payment_intents' => array(),
			'charges'         => array(),
			'requests'        => array(),
		);
	}
	return $state;
}

function wpsc_e2e_stripe_not_found( $what ) {
	return array(
		404,
		array(
			'error' => array(
				'type'    => 'invalid_request_error',
				'code'    => 'resource_missing',
				'message' => 'No such ' . $what,
			),
		),
	);
}

/**
 * Answers a Stripe API request of the plugin.
 *
 * @return array HTTP status code, response body (array).
 */
function wpsc_e2e_stripe_handle( $method, $url, $params ) {
	$state = wpsc_e2e_stripe_state();
	$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
	$state['requests'][] = strtoupper( $method ) . ' ' . $path;
	$result = wpsc_e2e_stripe_not_found( 'endpoint: ' . $path );

	if ( 'post' === strtolower( $method ) && '/v1/checkout/sessions' === $path ) {
		//A Checkout Session for the cart: the line items and the shipping, as the plugin sends them.
		$number   = $state['next']++;
		$total    = 0;
		$currency = 'usd';
		foreach ( isset( $params['line_items'] ) ? (array) $params['line_items'] : array() as $line ) {
			$total   += (int) $line['price_data']['unit_amount'] * (int) $line['quantity'];
			$currency = strtolower( $line['price_data']['currency'] );
		}
		$shipping = isset( $params['shipping_options'][0]['shipping_rate_data']['fixed_amount']['amount'] ) ? (int) $params['shipping_options'][0]['shipping_rate_data']['fixed_amount']['amount'] : 0;
		$id       = 'cs_e2e_' . $number;
		$state['sessions'][ $id ] = array(
			'id'                  => $id,
			'object'              => 'checkout.session',
			'client_reference_id' => isset( $params['client_reference_id'] ) ? (string) $params['client_reference_id'] : null,
			'amount_subtotal'     => $total,
			'amount_total'        => $total + $shipping,
			'currency'            => $currency,
			'metadata'            => isset( $params['metadata'] ) && is_array( $params['metadata'] ) ? $params['metadata'] : array(),
			'mode'                => 'payment',
			'payment_status'      => 'unpaid',
			'status'              => 'open',
			'payment_intent'      => null,
			//Null when the plugin doesn't send it. The SDK sends booleans as 'true' and 'false'.
			'phone_number_collection' => isset( $params['phone_number_collection']['enabled'] ) ? array( 'enabled' => 'true' === $params['phone_number_collection']['enabled'] ) : null,
			//Filled in when the buyer pays.
			'customer_details'    => null,
			'success_url'        => isset( $params['success_url'] ) ? str_replace( '{CHECKOUT_SESSION_ID}', $id, $params['success_url'] ) : '',
			'total_details'       => array(
				'amount_tax'      => 0,
				'amount_shipping' => $shipping,
				'amount_discount' => 0,
			),
			'url'                 => 'https://checkout.stripe.com/c/pay/' . $id,
		);
		$result = array( 200, $state['sessions'][ $id ] );
	} elseif ( preg_match( '#^/v1/checkout/sessions/([^/]+)$#', $path, $m ) ) {
		$result = isset( $state['sessions'][ $m[1] ] ) ? array( 200, $state['sessions'][ $m[1] ] ) : wpsc_e2e_stripe_not_found( 'checkout.session: ' . $m[1] );
	} elseif ( preg_match( '#^/v1/payment_intents/([^/]+)$#', $path, $m ) ) {
		$result = isset( $state['payment_intents'][ $m[1] ] ) ? array( 200, $state['payment_intents'][ $m[1] ] ) : wpsc_e2e_stripe_not_found( 'payment_intent: ' . $m[1] );
	} elseif ( preg_match( '#^/v1/charges/([^/]+)$#', $path, $m ) ) {
		$result = isset( $state['charges'][ $m[1] ] ) ? array( 200, $state['charges'][ $m[1] ] ) : wpsc_e2e_stripe_not_found( 'charge: ' . $m[1] );
	}

	update_option( 'wpsc_e2e_stripe', $state, false );
	return $result;
}

/**
 * Loads the Stripe PHP SDK (the same way the plugin does) and gives it the fake HTTP client.
 * The class is declared here, after the SDK is loaded, because it implements the SDK's interface.
 */
function wpsc_e2e_stripe_install_sdk_client() {
	if ( ! function_exists( 'wpsc_load_stripe_lib' ) ) {
		return;
	}
	wpsc_load_stripe_lib();
	if ( ! class_exists( 'WPSC_E2E_Fake_Stripe_Http_Client', false ) ) {
		class WPSC_E2E_Fake_Stripe_Http_Client implements \Stripe\HttpClient\ClientInterface {
			public function request( $method, $absUrl, $headers, $params, $hasFile ) {
				list( $status, $body ) = wpsc_e2e_stripe_handle( $method, $absUrl, $params );
				return array( wp_json_encode( $body ), $status, new \Stripe\Util\CaseInsensitiveArray( array( 'request-id' => 'req_e2e' ) ) );
			}
		}
	}
	\Stripe\ApiRequestor::setHttpClient( new WPSC_E2E_Fake_Stripe_Http_Client() );
}
//Installed only for the two requests that use Stripe: creating the Checkout Session (AJAX) and the return from Stripe Checkout.
add_action( 'wp_ajax_nopriv_wpsc_stripe_create_checkout_session', 'wpsc_e2e_stripe_install_sdk_client', 1 );
add_action( 'wp_ajax_wpsc_stripe_create_checkout_session', 'wpsc_e2e_stripe_install_sdk_client', 1 );
add_action(
	'wp',
	function () {
		if ( isset( $_REQUEST['simple_cart_stripe_ipn'] ) ) {
			wpsc_e2e_stripe_install_sdk_client();
		}
	},
	1
);
