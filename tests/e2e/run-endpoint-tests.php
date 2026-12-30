<?php
/**
 * Endpoint tests: sends the requests of a real shopping session to a running test site, then checks the saved cart and order.
 * Run by the GitHub Actions "Plugin Tests" workflow (the "Endpoint tests" job sets up the site). Environment variables:
 * E2E_URL (example: http://127.0.0.1:8080), E2E_WP_PATH (the site's folder), E2E_DB_HOST, E2E_DB_NAME, E2E_DB_USER, E2E_DB_PASS.
 *
 * What a buyer does, and the tests do the same requests (there is no browser, so the JavaScript is not run;
 * the runner adds the selected variation to the product name like the ReadForm() script does):
 * 1. Opens the shop page and submits an add to cart form: a normal form post to the page, or (with "AJAX add to cart" on)
 *    a request to admin-ajax.php (action wpsc_add_to_cart). The cart ID is kept in the simple_cart_id cookie.
 * 2. Opens the cart page: changes a quantity, removes an item, applies a coupon (form posts to the page).
 * 3. Pays with PayPal Standard: the cart page has the PayPal form. PayPal then sends the payment notification (IPN) to
 *    /?simple_cart_ipn=1; the plugin sends it back to PayPal to verify it (a fake PayPal answers, see mu-plugin-e2e-fakes.php),
 *    checks it, marks the order paid and sends the emails. Or uses the manual checkout (admin-ajax.php, JSON).
 *    Or pays with the PayPal checkout buttons (PPCP): admin-ajax.php creates the PayPal order and captures it (a fake PayPal REST API answers).
 */
$url      = rtrim( getenv( 'E2E_URL' ), '/' );
$wp_path  = getenv( 'E2E_WP_PATH' );
$db       = new mysqli( getenv( 'E2E_DB_HOST' ), getenv( 'E2E_DB_USER' ), getenv( 'E2E_DB_PASS' ), getenv( 'E2E_DB_NAME' ) );
$prefix   = 'wp_';
$failures = 0;
$known    = 0;
$cookie_jar = null;

//Known issues that aren't fixed (see "Known issues" in tests/TESTS.md). Their checks still run, but don't fail the tests:
//the output shows "KNOWN ISSUE (still happens)" or "KNOWN ISSUE NOW PASSES". The commit that fixes one removes it from this list,
//so its check becomes a normal check. Fixed after 5.3.4: 'paid-cart-reused' and 'manual-checkout-coupon-code'.
//Example entry: 'issue-key' => 'What happens and where (confirmed or suspected).',
const KNOWN_ISSUES = array();

function check_known( $issue, $label, $condition, $details = '' ) {
	global $known;
	if ( ! isset( KNOWN_ISSUES[ $issue ] ) ) {
		return check( $label, $condition, $details );
	}
	$known++;
	if ( $condition ) {
		echo "KNOWN ISSUE NOW PASSES: {$label}\n    Remove '{$issue}' from KNOWN_ISSUES if it is fixed: " . KNOWN_ISSUES[ $issue ] . "\n";
	} else {
		echo "KNOWN ISSUE (still happens): {$label}\n    " . KNOWN_ISSUES[ $issue ] . "\n";
		if ( '' !== $details ) {
			echo '    ' . $details . "\n";
		}
	}
	return $condition;
}

function check( $label, $condition, $details = '' ) {
	global $failures;
	if ( $condition ) {
		echo "PASS: {$label}\n";
	} else {
		$failures++;
		echo "FAIL: {$label}\n";
		if ( '' !== $details ) {
			echo '    ' . $details . "\n";
		}
	}
	return $condition;
}

function section( $title ) {
	echo "\n=== {$title} ===\n";
}

function wp_cli( $command ) {
	global $wp_path;
	$output = array();
	exec( 'wp --path=' . escapeshellarg( $wp_path ) . ' ' . $command . ' 2>&1', $output, $exit_code );
	if ( 0 !== $exit_code ) {
		echo "WP-CLI command failed: wp {$command}\n" . implode( "\n", $output ) . "\n";
		exit( 1 );
	}
	return $output;
}

/** The last line of WP-CLI output that is a JSON object (other lines can be PHP notices). */
function last_json( $output ) {
	foreach ( array_reverse( $output ) as $line ) {
		if ( 0 === strpos( ltrim( $line ), '{' ) ) {
			return json_decode( $line, true );
		}
	}
	return null;
}

/**
 * The saved cart of a cart ID (read with the plugin's code, see get-cart.php).
 */
function get_cart( $cart_id ) {
	$output = wp_cli( 'eval-file ' . escapeshellarg( __DIR__ . '/get-cart.php' ) . ' ' . escapeshellarg( (string) $cart_id ) );
	$cart   = last_json( $output );
	if ( ! is_array( $cart ) ) {
		echo 'Could not read the cart: ' . implode( "\n", $output ) . "\n";
		exit( 1 );
	}
	return $cart;
}

/** Item name => quantity x price, to compare carts and show them when a check fails. */
function cart_summary( $cart ) {
	$summary = array();
	foreach ( $cart['items'] as $item ) {
		$summary[ $item['name'] ] = $item['quantity'] . ' x ' . $item['price'];
	}
	ksort( $summary );
	return $summary;
}

function find_item( $cart, $name ) {
	foreach ( $cart['items'] as $item ) {
		if ( $item['name'] === $name ) {
			return $item;
		}
	}
	return null;
}

/** Starts a browser session: the following requests keep their cookies. */
function new_session() {
	global $cookie_jar;
	$cookie_jar = tempnam( sys_get_temp_dir(), 'wpsc-e2e-cookies-' );
	return $cookie_jar;
}

/** Switches to a session from new_session(), or to no cookies (null). */
function use_session( $file ) {
	global $cookie_jar;
	$cookie_jar = $file;
}

/** A cookie of the current session (null when it isn't set). */
function cookie_value( $name ) {
	global $cookie_jar;
	if ( null === $cookie_jar || ! is_file( $cookie_jar ) ) {
		return null;
	}
	foreach ( file( $cookie_jar, FILE_IGNORE_NEW_LINES ) as $line ) {
		if ( 0 === strpos( $line, '#HttpOnly_' ) ) {
			$line = substr( $line, 10 );
		} elseif ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$fields = explode( "\t", $line );
		if ( count( $fields ) >= 7 && $fields[5] === $name ) {
			return $fields[6];
		}
	}
	return null;
}

/**
 * Sends a request (redirects are not followed). $endpoint is a path on the site or a full URL.
 * $fields is an array (sent as a form) or a string (sent as it is, with the Content-Type header in $headers).
 *
 * @return array The HTTP status code, the body and the Location header.
 */
function http_request( $method, $endpoint, $fields = null, $headers = array() ) {
	global $url, $cookie_jar;
	$location = '';
	$curl     = curl_init( 0 === strpos( $endpoint, 'http' ) ? $endpoint : $url . $endpoint );
	curl_setopt_array(
		$curl,
		array(
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_TIMEOUT        => 30,
			CURLOPT_USERAGENT      => 'WPSC-E2E-Tests/1.0',
			CURLOPT_HEADERFUNCTION => function ( $curl, $header ) use ( &$location ) {
				if ( 0 === stripos( $header, 'Location:' ) ) {
					$location = trim( substr( $header, 9 ) );
				}
				return strlen( $header );
			},
		)
	);
	if ( null !== $fields ) {
		curl_setopt( $curl, CURLOPT_POSTFIELDS, is_array( $fields ) ? http_build_query( $fields ) : $fields );
	}
	if ( null !== $cookie_jar ) {
		curl_setopt( $curl, CURLOPT_COOKIEFILE, $cookie_jar );
		curl_setopt( $curl, CURLOPT_COOKIEJAR, $cookie_jar );
	}
	$body   = (string) curl_exec( $curl );
	$status = (int) curl_getinfo( $curl, CURLINFO_HTTP_CODE );
	//The cookie file is written when the handle is closed (curl_close() does nothing since PHP 8.0).
	if ( PHP_VERSION_ID < 80000 ) {
		curl_close( $curl );
	}
	unset( $curl );
	return array(
		'status'   => $status,
		'body'     => $body,
		'location' => $location,
		'json'     => json_decode( $body, true ),
	);
}

/** The response text without the HTML, shortened (printed when a check fails). */
function response_text( $response ) {
	$text = trim( preg_replace( '/\s+/', ' ', strip_tags( preg_replace( '#<(style|script)\b.*?</\1>#s', '', $response['body'] ) ) ) );
	return 'HTTP ' . $response['status'] . ': ' . substr( $text, 0, 300 );
}

function db_value( $sql, $types = '', $params = array() ) {
	global $db;
	$statement = $db->prepare( $sql );
	if ( $types ) {
		$statement->bind_param( $types, ...$params );
	}
	$statement->execute();
	$row = $statement->get_result()->fetch_row();
	return $row ? $row[0] : null;
}

function db_write( $sql, $types, $params ) {
	global $db;
	$statement = $db->prepare( $sql );
	$statement->bind_param( $types, ...$params );
	$statement->execute();
}

//Options are read and written directly in the database. Each request to the site reads them again (there is no object cache).
function get_site_option_value( $name ) {
	global $prefix;
	$value = db_value( "SELECT option_value FROM {$prefix}options WHERE option_name = ?", 's', array( $name ) );
	if ( null === $value ) {
		return false;
	}
	$unserialized = @unserialize( $value, array( 'allowed_classes' => false ) );
	return ( false === $unserialized && 'b:0;' !== $value ) ? $value : $unserialized;
}

function set_site_option_value( $name, $value ) {
	global $prefix;
	$value = is_scalar( $value ) ? (string) $value : serialize( $value );
	db_write( "INSERT INTO {$prefix}options (option_name, option_value, autoload) VALUES (?, ?, 'off') ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)", 'ss', array( $name, $value ) );
}

function delete_site_option_value( $name ) {
	global $prefix;
	db_write( "DELETE FROM {$prefix}options WHERE option_name = ?", 's', array( $name ) );
}

function post_meta( $post_id, $key ) {
	global $prefix;
	return db_value( "SELECT meta_value FROM {$prefix}postmeta WHERE post_id = ? AND meta_key = ? ORDER BY meta_id DESC LIMIT 1", 'is', array( $post_id, $key ) );
}

function emails() {
	$emails = get_site_option_value( 'wpsc_e2e_emails' );
	return is_array( $emails ) ? $emails : array();
}

function find_email( $to, $subject ) {
	foreach ( emails() as $email ) {
		if ( $email['to'] === $to && $email['subject'] === $subject ) {
			return $email;
		}
	}
	return null;
}

function reset_fakes() {
	delete_site_option_value( 'wpsc_e2e_emails' );
	delete_site_option_value( 'wpsc_e2e_paypal_requests' );
	delete_site_option_value( 'wpsc_e2e_ppcp_processed_ipn' );
}

/**
 * The forms of a page that have this class (or all forms), with their field values like a browser would send them:
 * the hidden, text and number inputs; the first option of a select (or the selected one); not the image/submit buttons.
 * The select options are also listed (value and data-display-text), so a test can pick one.
 */
function get_forms( $html, $class = '' ) {
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
	libxml_clear_errors();
	$forms = array();
	foreach ( $dom->getElementsByTagName( 'form' ) as $form ) {
		if ( '' !== $class && ! in_array( $class, explode( ' ', $form->getAttribute( 'class' ) ), true ) ) {
			continue;
		}
		$fields  = array();
		$selects = array();
		foreach ( $form->getElementsByTagName( 'input' ) as $input ) {
			$type = strtolower( $input->getAttribute( 'type' ) );
			if ( '' === $input->getAttribute( 'name' ) || in_array( $type, array( 'image', 'submit', 'checkbox', 'radio' ), true ) ) {
				continue;
			}
			$fields[ $input->getAttribute( 'name' ) ] = $input->getAttribute( 'value' );
		}
		foreach ( $form->getElementsByTagName( 'select' ) as $select ) {
			$name    = $select->getAttribute( 'name' );
			$options = array();
			foreach ( $select->getElementsByTagName( 'option' ) as $option ) {
				$options[] = array(
					'value'        => $option->getAttribute( 'value' ),
					'display_text' => $option->getAttribute( 'data-display-text' ),
					'selected'     => $option->hasAttribute( 'selected' ),
				);
			}
			$selects[ $name ] = $options;
			$fields[ $name ]  = isset( $options[0] ) ? $options[0]['value'] : '';
			foreach ( $options as $option ) {
				if ( $option['selected'] ) {
					$fields[ $name ] = $option['value'];
				}
			}
		}
		$forms[] = array(
			'action'  => $form->getAttribute( 'action' ),
			'fields'  => $fields,
			'selects' => $selects,
		);
	}
	return $forms;
}

function find_form( $forms, $field, $value = null ) {
	foreach ( $forms as $form ) {
		if ( array_key_exists( $field, $form['fields'] ) && ( null === $value || $form['fields'][ $field ] === $value ) ) {
			return $form;
		}
	}
	return null;
}

/**
 * Opens the shop page and submits the add to cart form of a product.
 *
 * @param string $product    The product name (product_tmp field of the form).
 * @param array  $variations Variation select name => option value to choose (default: the first option).
 * @param array  $changes    Form fields to change (a tampered request); null removes the field.
 * @param string $mode       'normal' (form post to the page) or 'ajax' (admin-ajax.php).
 */
function add_to_cart( $product, $variations = array(), $changes = array(), $mode = 'normal' ) {
	global $ids;
	$page = http_request( 'GET', $ids['shop_url'] );
	$form = find_form( get_forms( $page['body'], 'wp-cart-button-form' ), 'product_tmp', $product );
	if ( null === $form ) {
		check( "The add to cart form of {$product} is on the shop page", false, response_text( $page ) );
		return null;
	}
	$fields = $form['fields'];

	//What the ReadForm() script does: add the selected variations to the product name.
	foreach ( $form['selects'] as $name => $options ) {
		$selected = isset( $variations[ $name ] ) ? $variations[ $name ] : $options[0]['value'];
		$fields[ $name ] = $selected;
		foreach ( $options as $option ) {
			if ( $option['value'] === $selected ) {
				$fields['wspsc_product'] .= ' (' . $option['display_text'] . ')';
			}
		}
	}

	foreach ( $changes as $name => $value ) {
		if ( null === $value ) {
			unset( $fields[ $name ] );
		} else {
			$fields[ $name ] = $value;
		}
	}

	if ( 'ajax' === $mode ) {
		//What the AJAX add to cart script sends.
		unset( $fields['addcart'] );
		$fields['action']          = 'wpsc_add_to_cart';
		$fields['getCart']         = '0';
		$fields['getCompactCart']  = '0';
		$fields['getCompactCart2'] = '0';
		return http_request( 'POST', '/wp-admin/admin-ajax.php', $fields );
	}
	$fields['wspsc_add_cart_submit'] = 'Add to Cart';
	return http_request( 'POST', $ids['shop_url'], $fields );
}

function add_to_cart_succeeded( $response, $mode ) {
	if ( 'ajax' === $mode ) {
		return is_array( $response['json'] ) && true === $response['json']['success'];
	}
	return 200 === $response['status'] && false === strpos( $response['body'], 'Error!' );
}

/**
 * An item of the PayPal Standard form, found by its name (the cart sorts its items, so the order isn't the order they were added in).
 *
 * @return array|null amount, quantity and item number.
 */
function paypal_form_item( $paypal_form, $name ) {
	$fields = $paypal_form['fields'];
	for ( $i = 1; isset( $fields[ 'item_name_' . $i ] ); $i++ ) {
		if ( $name === $fields[ 'item_name_' . $i ] ) {
			return array(
				'amount'      => $fields[ 'amount_' . $i ],
				'quantity'    => $fields[ 'quantity_' . $i ],
				'item_number' => $fields[ 'item_number_' . $i ],
			);
		}
	}
	return null;
}

/** The PayPal Standard checkout form on the cart page. */
function get_paypal_form( $cart_page ) {
	$forms = get_forms( $cart_page['body'], 'wpsc_checkout_form_standard' );
	return isset( $forms[0] ) ? $forms[0] : null;
}

/**
 * The payment notification PayPal sends for the PayPal Standard form on the cart page (a completed cart payment).
 */
function build_ipn( $paypal_form, $txn_id ) {
	$fields = $paypal_form['fields'];
	$ipn    = array(
		'txn_type'            => 'cart',
		'payment_status'      => 'Completed',
		'txn_id'              => $txn_id,
		'receiver_email'      => $fields['business'],
		'business'            => $fields['business'],
		'payer_email'         => 'buyer@example.com',
		'first_name'          => 'E2E',
		'last_name'           => 'Buyer',
		'mc_currency'         => $fields['currency_code'],
		'custom'              => $fields['custom'],
		'transaction_subject' => '',
		'verify_sign'         => 'e2e-verified',
	);
	$total = 0;
	$i     = 1;
	while ( isset( $fields[ 'item_name_' . $i ] ) ) {
		$item_total = round( (float) $fields[ 'amount_' . $i ] * (int) $fields[ 'quantity_' . $i ], 2 );
		$ipn[ 'item_name' . $i ]   = $fields[ 'item_name_' . $i ];
		$ipn[ 'item_number' . $i ] = $fields[ 'item_number_' . $i ];
		$ipn[ 'quantity' . $i ]    = $fields[ 'quantity_' . $i ];
		$ipn[ 'mc_gross_' . $i ]   = number_format( $item_total, 2, '.', '' );
		$total += $item_total;
		$i++;
	}
	$shipping               = isset( $fields['shipping_1'] ) ? (float) $fields['shipping_1'] : 0;
	$tax                    = isset( $fields['tax_cart'] ) ? (float) $fields['tax_cart'] : 0;
	$ipn['num_cart_items']  = (string) ( $i - 1 );
	$ipn['mc_shipping']     = number_format( $shipping, 2, '.', '' );
	$ipn['tax']             = number_format( $tax, 2, '.', '' );
	$ipn['mc_gross']        = number_format( $total + $shipping + $tax, 2, '.', '' );
	return $ipn;
}

/** Sends a payment notification like PayPal does (no browser cookies). */
function send_ipn( $ipn ) {
	global $cookie_jar;
	$session = $cookie_jar;
	use_session( null );
	$response = http_request( 'POST', '/?simple_cart_ipn=1', $ipn );
	use_session( $session );
	return $response;
}

/**
 * The placeholder values of a PayPal IPN fixture (tests/fixtures/paypal-ipn/) for the PayPal Standard form on the cart page:
 * what PayPal sends for that payment. $changes replaces some of them (raw values, they are URL-encoded by send_fixture_ipn()).
 */
function fixture_ipn_values( $paypal_form, $txn_id, $changes = array() ) {
	$f = $paypal_form['fields'];
	parse_str( urldecode( $f['custom'] ), $custom );
	$shipping = isset( $f['shipping_1'] ) ? (float) $f['shipping_1'] : 0;
	$values   = array(
		'{PAYER_EMAIL}'    => 'buyer@example.com',
		'{RECEIVER_EMAIL}' => $f['business'],
		'{TXN_ID}'         => $txn_id,
		'{CART_ID}'        => isset( $custom['wp_cart_id'] ) ? $custom['wp_cart_id'] : '',
		'{SNAPSHOT_ID}'    => isset( $custom['pp_snap'] ) ? $custom['pp_snap'] : '',
		'{SHIPPING}'       => number_format( $shipping, 2, '.', '' ),
		'{CURRENCY}'       => $f['currency_code'],
	);
	$total = $shipping;
	foreach ( array( 1, 2 ) as $i ) {
		$item_total = round( (float) $f[ 'amount_' . $i ] * (int) $f[ 'quantity_' . $i ], 2 );
		$total     += $item_total;
		$values[ '{ITEM_NAME_' . $i . '}' ]   = $f[ 'item_name_' . $i ];
		$values[ '{ITEM_NUMBER_' . $i . '}' ] = $f[ 'item_number_' . $i ];
		$values[ '{QUANTITY_' . $i . '}' ]    = $f[ 'quantity_' . $i ];
		$values[ '{AMOUNT_' . $i . '}' ]      = number_format( $item_total, 2, '.', '' );
	}
	$values['{TOTAL}'] = number_format( $total, 2, '.', '' );
	return array_merge( $values, $changes );
}

/** Sends a PayPal IPN made from an anonymized real IPN (tests/fixtures/paypal-ipn/), like PayPal does (no browser cookies). */
function send_fixture_ipn( $fixture_file, $values ) {
	global $cookie_jar;
	$fixture = trim( file_get_contents( dirname( __DIR__ ) . '/fixtures/paypal-ipn/' . $fixture_file ) );
	$body    = strtr( $fixture, array_map( 'urlencode', $values ) );
	$session = $cookie_jar;
	use_session( null );
	$response = http_request( 'POST', '/?simple_cart_ipn=1', $body, array( 'Content-Type: application/x-www-form-urlencoded' ) );
	use_session( $session );
	return $response;
}

/** The fake Stripe API's data (see mu-plugin-e2e-fakes.php). */
function stripe_state() {
	$state = get_site_option_value( 'wpsc_e2e_stripe' );
	return is_array( $state ) ? $state : array(
		'next'            => 1,
		'sessions'        => array(),
		'payment_intents' => array(),
		'charges'         => array(),
		'requests'        => array(),
	);
}

/**
 * Pays a Checkout Session in the fake Stripe API, like the buyer does on the Stripe Checkout page:
 * a succeeded PaymentIntent with one charge for the session's total.
 * $phone is the phone number collected on the checkout page (Stripe saves it in the session), $charge_phone the one in the charge's billing details.
 *
 * @return array The PaymentIntent ID and the charge ID.
 */
function stripe_pay_session( $session_id, $email, $phone = null, $charge_phone = null ) {
	$state   = stripe_state();
	$number  = $state['next']++;
	$session = $state['sessions'][ $session_id ];
	$pi_id   = 'pi_e2e_' . $number;
	$ch_id   = 'ch_e2e_' . $number;
	$state['payment_intents'][ $pi_id ] = array(
		'id'              => $pi_id,
		'object'          => 'payment_intent',
		'amount'          => $session['amount_total'],
		'amount_received' => $session['amount_total'],
		'currency'        => $session['currency'],
		'status'          => 'succeeded',
		'latest_charge'   => $ch_id,
		'created'         => time(),
		'metadata'        => array(),
		'shipping'        => null,
	);
	$state['charges'][ $ch_id ] = array(
		'id'              => $ch_id,
		'object'          => 'charge',
		'amount'          => $session['amount_total'],
		'currency'        => $session['currency'],
		'status'          => 'succeeded',
		'paid'            => true,
		'payment_intent'  => $pi_id,
		'billing_details' => array(
			'email'   => $email,
			'name'    => 'Stripe Buyer',
			'phone'   => $charge_phone,
			'address' => null,
		),
	);
	$state['sessions'][ $session_id ]['customer_details'] = array(
		'email' => $email,
		'name'  => 'Stripe Buyer',
		'phone' => $phone,
	);
	$state['sessions'][ $session_id ]['payment_status'] = 'paid';
	$state['sessions'][ $session_id ]['status']         = 'complete';
	$state['sessions'][ $session_id ]['payment_intent'] = $pi_id;
	set_site_option_value( 'wpsc_e2e_stripe', $state );
	return array( $pi_id, $ch_id );
}

/** Clicks the Stripe checkout button on the cart page: the request that creates the Checkout Session. */
function stripe_create_session() {
	global $ids;
	$page = http_request( 'GET', $ids['cart_url'] );
	$form = get_forms( $page['body'], 'wpsc-stripe-payment-form' );
	$custom = isset( $form[0]['fields']['custom'] ) ? $form[0]['fields']['custom'] : '';
	return http_request( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'wpsc_stripe_create_checkout_session', 'custom' => $custom ) );
}

/** The return from Stripe Checkout (the session's success URL). */
function stripe_return( $cart_id, $session_id ) {
	return http_request( 'GET', '/?simple_cart_stripe_ipn=1&ref_id=' . rawurlencode( $cart_id ) . '&csid=' . rawurlencode( $session_id ) );
}

/** The PHP warnings and notices from the plugin's stripe.php in the site's debug log. */
function stripe_php_notices() {
	global $wp_path;
	$debug_log = $wp_path . '/wp-content/debug.log';
	return array_values(
		array_filter(
			is_file( $debug_log ) ? file( $debug_log, FILE_IGNORE_NEW_LINES ) : array(),
			function ( $line ) {
				return false !== strpos( $line, 'wordpress-paypal-shopping-cart/stripe.php' );
			}
		)
	);
}

/** The fake PayPal REST API's data (see mu-plugin-e2e-fakes.php). */
function paypal_api_state() {
	$state = get_site_option_value( 'wpsc_e2e_paypal_api' );
	return is_array( $state ) ? $state : array(
		'next'     => 1,
		'orders'   => array(),
		'webhooks' => array(),
		'requests' => array(),
	);
}

/**
 * The PayPal checkout button (PPCP) on the cart page: what its script sends (the button ID, the cart ID and the nonce),
 * and the nonce it adds to the Thank You page URL.
 */
function ppcp_button() {
	global $ids;
	$page   = http_request( 'GET', $ids['cart_url'] );
	$button = array();
	foreach ( array(
		'button_id'       => "/pp_bn_data\.on_page_button_id = '([^']+)'/",
		'cart_id'         => "/pp_bn_data\.cart_id = '([^']*)'/",
		'nonce'           => "/action=wpsc_pp_create_order&data=' \+ JSON\.stringify\(pp_bn_data\) \+ '&_wpnonce=([^']+)'/",
		'thank_you_nonce' => "/searchParams\.set\('_wpnonce', +'([^']+)'\)/",
	) as $name => $pattern ) {
		if ( ! preg_match( $pattern, $page['body'], $match ) ) {
			check( "The cart page has the PayPal checkout button script ({$name})", false, response_text( $page ) );
			return null;
		}
		$button[ $name ] = $match[1];
	}
	return $button;
}

/** What the createOrder script of the PayPal button sends (the buyer clicks the button). @return string The PayPal order ID. */
function ppcp_create_order( $button ) {
	$data     = json_encode( array( 'cart_id' => $button['cart_id'], 'on_page_button_id' => $button['button_id'] ) );
	$response = http_request( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'wpsc_pp_create_order', 'data' => $data, '_wpnonce' => $button['nonce'] ) );
	return is_array( $response['json'] ) && isset( $response['json']['order_id'] ) ? $response['json']['order_id'] : '';
}

/** What the onApprove script of the PayPal button sends, after the buyer approved the PayPal order on PayPal. */
function ppcp_capture_order( $button, $paypal_order_id ) {
	$data = json_encode( array( 'order_id' => $paypal_order_id, 'cart_id' => $button['cart_id'], 'on_page_button_id' => $button['button_id'] ) );
	return http_request( 'POST', '/wp-admin/admin-ajax.php', array( 'action' => 'wpsc_pp_capture_order', 'data' => $data, '_wpnonce' => $button['nonce'] ) );
}

/** The status of a PayPal order in the fake PayPal REST API (CREATED until it is captured). */
function paypal_order_status( $paypal_order_id ) {
	$orders = paypal_api_state()['orders'];
	return isset( $orders[ $paypal_order_id ] ) ? $orders[ $paypal_order_id ]['status'] : '';
}

/**
 * The admin opens the plugin's settings page in the dashboard (the admin_init hook runs, as on a real site). The first call logs in
 * (the workflow installs the site with the user admin / admin) in a browser session of its own; the current session is kept.
 */
function open_admin_settings_page() {
	return admin_request( 'GET', '/wp-admin/admin.php?page=wpsc-menu-main' );
}

/** Sends a request as the logged-in admin (the admin's session is kept between the calls). */
function admin_request( $method, $endpoint, $fields = null ) {
	global $cookie_jar;
	static $admin_session = null;
	$session = $cookie_jar;
	if ( null === $admin_session ) {
		$admin_session = new_session();
		http_request( 'GET', '/wp-login.php' );
		http_request( 'POST', '/wp-login.php', array( 'log' => 'admin', 'pwd' => 'admin', 'wp-submit' => 'Log In', 'testcookie' => '1', 'redirect_to' => '/wp-admin/' ) );
	}
	use_session( $admin_session );
	$response = http_request( $method, $endpoint, $fields );
	use_session( $session );
	return $response;
}

/** An admin page loaded normally: HTTP 200 with the admin menu, not a wp_die() page. */
function is_admin_page_loaded( $response ) {
	return 200 === $response['status'] && false !== strpos( $response['body'], 'id="adminmenu"' ) && false === strpos( $response['body'], 'PayPal API credentials are not set' );
}

/** Saves the PPCP API credentials with the form of the plugin's "API Credentials" settings page, as the admin. */
function save_ppcp_api_credentials_form( $credentials ) {
	$page_url = '/wp-admin/admin.php?page=wpsc-menu-main&action=ppcp-settings&subtab=api-credentials';
	$page     = admin_request( 'GET', $page_url );
	if ( ! preg_match( '/name="_wpnonce" value="([^"]+)"/', $page['body'], $nonce ) ) {
		return $page;
	}
	$fields = array_merge(
		array(
			'paypal-live-client-id'     => '',
			'paypal-live-secret-key'    => '',
			'paypal-sandbox-client-id'  => '',
			'paypal-sandbox-secret-key' => '',
		),
		$credentials,
		array(
			'wpsc_ppcp_api_credentials_submit' => 'Save Changes',
			'_wpnonce'                         => $nonce[1],
			'_wp_http_referer'                 => $page_url,
		)
	);
	return admin_request( 'POST', $page_url, $fields );
}

/** Puts an access token of the given PayPal app (client ID) in the plugin's token cache, as if it was created a moment ago. */
function cache_paypal_access_token( $client_id ) {
	set_site_option_value( '_transient_timeout_wpsc-ppcp-bearer-cache-key', (string) ( time() + 8 * 3600 ) );
	set_site_option_value(
		'_transient_wpsc-ppcp-bearer-cache-key',
		array(
			'token_value'      => 'e2e-access-token-' . $client_id,
			'created_at'       => time(),
			'environment_mode' => 'sandbox',
		)
	);
}

/** The requests that the fake PayPal REST API received after the first $from ones ("METHOD /path"). */
function paypal_api_requests( $from = 0 ) {
	return array_slice( paypal_api_state()['requests'], $from );
}

/** A webhook in the fake PayPal REST API (its ID, app = the client ID that created it, URL and event types), or null. */
function paypal_webhook( $webhook_id ) {
	$webhooks = paypal_api_state()['webhooks'];
	return is_string( $webhook_id ) && isset( $webhooks[ $webhook_id ] ) ? $webhooks[ $webhook_id ] : null;
}

/** The site's sandbox webhook URL (the plugin gives PayPal the HTTPS URL of the site). */
function paypal_webhook_url() {
	return str_replace( 'http://', 'https://', rtrim( getenv( 'E2E_URL' ), '/' ) ) . '/?action=wpsc_paypal_webhook_event&mode=sandbox';
}

/**
 * Sends a webhook event to the site's sandbox webhook URL like PayPal does (JSON, the PAYPAL-* headers, no browser cookies).
 * The fake signature verification answers SUCCESS only for the signature 'e2e-signed' (and a webhook ID that exists in the fake API).
 */
function send_paypal_webhook( $event_type, $resource, $signature = 'e2e-signed' ) {
	global $cookie_jar;
	static $number = 0;
	$number++;
	$event   = array(
		'id'            => 'WH-E2E-' . $number,
		'event_type'    => $event_type,
		'resource_type' => 'capture',
		'summary'       => 'E2E ' . $event_type,
		'resource'      => $resource,
	);
	$headers = array(
		'Content-Type: application/json',
		'PAYPAL-TRANSMISSION-ID: e2e-transmission-' . $number,
		'PAYPAL-TRANSMISSION-TIME: ' . gmdate( 'Y-m-d\TH:i:s\Z' ),
		'PAYPAL-CERT-URL: https://api.sandbox.paypal.com/v1/notifications/certs/CERT-E2E',
		'PAYPAL-AUTH-ALGO: SHA256withRSA',
		'PAYPAL-TRANSMISSION-SIG: ' . $signature,
	);
	$session = $cookie_jar;
	use_session( null );
	$response = http_request( 'POST', '/?action=wpsc_paypal_webhook_event&mode=sandbox', json_encode( $event ), $headers );
	use_session( $session );
	return $response;
}

/** A PayPal capture as the PAYMENT.CAPTURE.* webhook events have it. */
function capture_resource( $capture_id, $status, $value = '9.99', $currency = 'USD' ) {
	return array(
		'id'     => $capture_id,
		'status' => $status,
		'amount' => array(
			'currency_code' => $currency,
			'value'         => $value,
		),
	);
}

/** The PayPal checkout payments that the plugin passed to add-ons (see mu-plugin-e2e-fakes.php): a list of txn_id and status. */
function ppcp_processed() {
	$processed = get_site_option_value( 'wpsc_e2e_ppcp_processed_ipn' );
	return is_array( $processed ) ? $processed : array();
}

/** Opens the cart page and submits one of its forms (with $field, and $value when given), with these field changes. */
function submit_cart_form( $field, $value, $changes ) {
	global $ids;
	$page = http_request( 'GET', $ids['cart_url'] );
	$form = find_form( get_forms( $page['body'] ), $field, $value );
	if ( null === $form ) {
		check( "The cart page has the form with the {$field} field", false, response_text( $page ) );
		return null;
	}
	return http_request( 'POST', $ids['cart_url'], array_merge( $form['fields'], $changes ) );
}

/** Sends the manual checkout request like the manual checkout script does (JSON). */
function manual_checkout( $payload ) {
	return http_request( 'POST', '/wp-admin/admin-ajax.php?action=wpsc_manual_payment_checkout', json_encode( $payload ), array( 'Content-Type: application/json' ) );
}

//Set up the test data.
$setup_output = wp_cli( 'eval-file ' . escapeshellarg( __DIR__ . '/setup-site.php' ) );
$ids          = last_json( $setup_output );
if ( ! is_array( $ids ) ) {
	echo "The test data could not be created:\n" . implode( "\n", $setup_output ) . "\n";
	exit( 1 );
}

$shirt_large = 'E2E Shirt (Large +$5)';
$shirt_small = 'E2E Shirt (Small)';
$ebook       = 'E2E Ebook';

/*
 * Add to cart, with AJAX add to cart off and on (two copies of the handler: wpsc_cart_actions_handler() and WPSC_Cart_Ajax_Handler).
 */
foreach ( array( 'normal', 'ajax' ) as $mode ) {
	section( "Add to cart ({$mode})" );
	if ( 'ajax' === $mode ) {
		set_site_option_value( 'wpsc_enable_ajax_add_to_cart', '1' );
	} else {
		delete_site_option_value( 'wpsc_enable_ajax_add_to_cart' );
	}
	new_session();

	//An item number with an apostrophe: before 5.3.4 it was saved with a backslash (Bob\'s-1).
	$response = add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ), array( 'item_number' => "Bob's-1" ), $mode );
	check( "[{$mode}] The shirt (Large) is added to the cart", add_to_cart_succeeded( $response, $mode ), response_text( $response ) );
	$cart_id = cookie_value( 'simple_cart_id' );
	check( "[{$mode}] The cart ID cookie is set (32 hex characters)", 1 === preg_match( '/^[a-f0-9]{32}$/', (string) $cart_id ), 'Cookie: ' . var_export( $cart_id, true ) );
	$cart = get_cart( $cart_id );
	$item = find_item( $cart, $shirt_large );
	check( "[{$mode}] The cart has the shirt with the variation in its name", null !== $item && 1 === count( $cart['items'] ), json_encode( $cart['items'] ) );
	if ( $item ) {
		check( "[{$mode}] The price includes the variation (20 + 5)", '25' === $item['price'], 'Price: ' . $item['price'] );
		check( "[{$mode}] The shipping is the product's shipping", '2' === $item['shipping'], 'Shipping: ' . $item['shipping'] );
		check( "[{$mode}] The item number is saved without a backslash (fixed in 5.3.4)", "Bob's-1" === $item['item_number'], 'Item number: ' . $item['item_number'] );
	}
	check( "[{$mode}] The cart order is in progress", 'In Progress' === $cart['order_status'], 'Status: ' . $cart['order_status'] );

	$response = add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ), array(), $mode );
	$cart     = get_cart( $cart_id );
	$item     = find_item( $cart, $shirt_large );
	check( "[{$mode}] Adding the same item again makes the quantity 2", add_to_cart_succeeded( $response, $mode ) && $item && 2 === $item['quantity'], json_encode( cart_summary( $cart ) ) );

	$response = add_to_cart( 'E2E Ebook', array(), array(), $mode );
	$cart     = get_cart( $cart_id );
	$item     = find_item( $cart, $ebook );
	check( "[{$mode}] The ebook is added as a second item", add_to_cart_succeeded( $response, $mode ) && $item && 2 === count( $cart['items'] ), json_encode( cart_summary( $cart ) ) );
	if ( $item ) {
		check( "[{$mode}] The ebook's file URL comes from the saved product", 'https://example.com/e2e-ebook.pdf' === $item['file_url'], 'File URL: ' . var_export( $item['file_url'], true ) );
		check( "[{$mode}] The ebook is a digital item", true === $item['digital'] );
	}

	//Tampered requests: each one is rejected, and the cart doesn't change.
	$cart_before = cart_summary( $cart );
	$tampered    = array(
		'a wrong nonce'                  => array( array( '_wpnonce' => 'abc1234567' ), 'Nonce Security Check Failed' ),
		'a lower price'                  => array( array( 'price' => '1' ), 'price field may have been tampered' ),
		'a product that was not saved'   => array( array( 'product_tmp' => 'E2E Unknown Product', 'wspsc_product' => 'E2E Unknown Product' ), 'price field may have been tampered' ),
		'a lower shipping cost'          => array( array( 'shipping' => '0' ), 'shipping price validation failed' ),
		'a variation with another price' => array( array( 'variation1' => 'Large::0' ), 'Invalid product variation' ),
		//The Patchstack report after 5.3.6: a shortcode in the product name ran in the "Shopping Cart" block.
		'a shortcode in the product name' => array( array( 'wspsc_product' => '[wpsc_e2e_marker run=r825626 b=two]' ), 'Special characters like' ),
	);
	delete_site_option_value( 'wpsc_e2e_marker_ran' );
	foreach ( $tampered as $label => $test ) {
		$response = add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ), $test[0], $mode );
		check(
			"[{$mode}] Add to cart with {$label} is rejected",
			! add_to_cart_succeeded( $response, $mode ) && false !== strpos( $response['body'], $test[1] ),
			response_text( $response )
		);
		$cart = get_cart( $cart_id );
		check( "[{$mode}] ... and the cart doesn't change", cart_summary( $cart ) === $cart_before, json_encode( cart_summary( $cart ) ) );
	}
	$block_page = http_request( 'GET', $ids['block_url'] );
	check( "[{$mode}] The \"Shopping Cart\" block shows the cart", 200 === $block_page['status'] && false !== strpos( $block_page['body'], $ebook ), response_text( $block_page ) );
	check(
		"[{$mode}] No shortcode from a product name ran (fixed after 5.3.6)",
		false === get_site_option_value( 'wpsc_e2e_marker_ran' ) && false === strpos( $block_page['body'], 'E2E_MARKER_OUTPUT' ),
		'The marker shortcode ran.'
	);

	//The PHP object injection payload from the Patchstack report (fixed in 5.3.4): it stays plain text in the cart.
	delete_site_option_value( 'wpsc_e2e_gadget_woken' );
	new_session();
	$gadget  = 'O:15:"WPSC_E2E_Gadget":0:{}';
	$payload = '";s:8:"file_url";' . $gadget . 's:9:"thumbnail";N;s:9:"stamp_pdf";N;s:12:"digital_flag";s:30:"';
	$gap     = '";s:11:"' . "\0*\0" . 'file_url";N;s:12:"' . "\0*\0" . 'thumbnail";N;s:12:"' . "\0*\0" . 'stamp_pdf";s:' . ( strlen( $payload ) + substr_count( $payload, '"' ) ) . ':"';
	$quotes  = str_repeat( "'", strlen( $gap ) );
	$response = add_to_cart( 'E2E Shirt', array(), array( 'item_number' => $quotes, 'stamp_pdf' => $payload ), $mode );
	check( "[{$mode}] The object injection request is handled like a normal add to cart", add_to_cart_succeeded( $response, $mode ), response_text( $response ) );
	http_request( 'GET', '/' ); //The next page view loads the saved cart.
	check( "[{$mode}] No object of another class is created from the saved cart", false === get_site_option_value( 'wpsc_e2e_gadget_woken' ) );
	$cart = get_cart( cookie_value( 'simple_cart_id' ) );
	$item = isset( $cart['object_items'][0] ) ? $cart['object_items'][0] : null;
	check(
		"[{$mode}] The saved cart has the item number and stamp_pdf values as plain text",
		1 === count( $cart['object_items'] ) && $item && $quotes === $item['item_number'] && $payload === $item['stamp_pdf'] && null === $item['file_url'],
		json_encode( $cart['object_items'] )
	);
}
delete_site_option_value( 'wpsc_enable_ajax_add_to_cart' );

/*
 * The cart page: the PayPal Standard form, quantity change, remove an item, coupon.
 */
section( 'Cart page' );
$buyer_session = new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ) );
add_to_cart( 'E2E Ebook' );
$cart_id = cookie_value( 'simple_cart_id' );

$cart_page   = http_request( 'GET', $ids['cart_url'] );
$paypal_form = get_paypal_form( $cart_page );
check( 'The cart page has the PayPal Standard checkout form', null !== $paypal_form, response_text( $cart_page ) );
if ( $paypal_form ) {
	$f = $paypal_form['fields'];
	check( 'The form goes to the PayPal sandbox', 0 === strpos( $paypal_form['action'], 'https://www.sandbox.paypal.com/' ), $paypal_form['action'] );
	check( 'The form pays the PayPal email address in the settings, in USD', 'seller@example.com' === $f['business'] && 'USD' === $f['currency_code'] && '_cart' === $f['cmd'] );
	check(
		'The form has the items, their prices, quantities and item numbers',
		array( 'amount' => '25.00', 'quantity' => '1', 'item_number' => 'SHIRT-1' ) === paypal_form_item( $paypal_form, $shirt_large )
			&& array( 'amount' => '9.99', 'quantity' => '1', 'item_number' => '' ) === paypal_form_item( $paypal_form, $ebook )
			&& ! isset( $f['item_name_3'] ),
		json_encode( $f )
	);
	check( 'The shipping is the shirt shipping (2) + the base shipping (1)', '3.00' === $f['shipping_1'], 'shipping_1: ' . $f['shipping_1'] );
	check( 'The notification URL is the IPN handler', $url . '/?simple_cart_ipn=1' === $f['notify_url'], $f['notify_url'] );
	check( 'The return URL resets the cart and shows the order', false !== strpos( $f['return'], 'reset_wp_cart=1' ) && false !== strpos( $f['return'], 'cart_id=' . $cart_id ), $f['return'] );
	check( 'The custom field has the cart ID', false !== strpos( urldecode( $f['custom'] ), 'wp_cart_id=' . $cart_id ), urldecode( $f['custom'] ) );
}

submit_cart_form( 'cquantity', null, array( 'quantity' => '3', 'wspsc_product' => $shirt_large ) );
$cart = get_cart( $cart_id );
check( 'Changing the quantity on the cart page saves it', '3' === (string) ( find_item( $cart, $shirt_large )['quantity'] ?? '' ), json_encode( cart_summary( $cart ) ) );

$remove_page = http_request( 'GET', $ids['cart_url'] );
$remove_form = null;
foreach ( get_forms( $remove_page['body'], 'wp_cart_remove_item_form' ) as $form ) {
	if ( $ebook === $form['fields']['wspsc_product'] ) {
		$remove_form = $form;
	}
}
check( 'The cart page has a remove button for the ebook', null !== $remove_form );
if ( $remove_form ) {
	http_request( 'POST', $ids['cart_url'], $remove_form['fields'] );
}
$cart = get_cart( $cart_id );
check( 'Removing an item on the cart page removes it', array( $shirt_large => '3 x 25' ) === cart_summary( $cart ), json_encode( cart_summary( $cart ) ) );

$response = submit_cart_form( 'wpsc_coupon_code', null, array( 'wpsc_coupon_code' => 'e2e10' ) );
check( 'The coupon is applied (the code is not case-sensitive)', $response && false !== strpos( $response['body'], 'Discount applied successfully' ), $response ? response_text( $response ) : '' );
$cart = get_cart( $cart_id );
check( 'The coupon takes 10% off the price', array( $shirt_large => '3 x 22.5' ) === cart_summary( $cart ), json_encode( cart_summary( $cart ) ) );

/*
 * PayPal Standard payment notification (IPN).
 */
section( 'PayPal payment notification' );
$cart_page   = http_request( 'GET', $ids['cart_url'] );
$paypal_form = get_paypal_form( $cart_page );
$f           = $paypal_form['fields'];
check( 'The PayPal form has the discounted price and the shipping for 3 shirts (3 x 2 + 1)', array( 'amount' => '22.50', 'quantity' => '3', 'item_number' => 'SHIRT-1' ) === paypal_form_item( $paypal_form, $shirt_large ) && ! isset( $f['item_name_2'] ) && '7.00' === $f['shipping_1'], json_encode( $f ) );
check( 'The custom field has the coupon code', false !== strpos( urldecode( $f['custom'] ), 'coupon_code=e2e10' ) || false !== strpos( urldecode( $f['custom'] ), 'coupon_code=E2E10' ), urldecode( $f['custom'] ) );

reset_fakes();
$ipn      = build_ipn( $paypal_form, 'E2E-TXN-1' );
$response = send_ipn( $ipn );
check( 'The payment notification is answered with HTTP 200', 200 === $response['status'], response_text( $response ) );
$paypal_requests = get_site_option_value( 'wpsc_e2e_paypal_requests' );
check(
	'The plugin verifies the notification with the PayPal sandbox (cmd=_notify-validate)',
	is_array( $paypal_requests ) && 1 === count( $paypal_requests ) && 0 === strpos( $paypal_requests[0]['url'], 'https://www.sandbox.paypal.com/' )
		&& '_notify-validate' === $paypal_requests[0]['body']['cmd'] && 'E2E-TXN-1' === $paypal_requests[0]['body']['txn_id'],
	json_encode( $paypal_requests )
);
$cart    = get_cart( $cart_id );
$order   = $cart['cart_cpt_id'];
check( 'The order is paid', 'Paid' === $cart['order_status'] && 'publish' === $cart['post_status'], $cart['order_status'] . ' / ' . $cart['post_status'] );
check( 'The order has the transaction ID, the total and the buyer', 'E2E-TXN-1' === post_meta( $order, 'wpsc_txn_id' ) && '74.50' === post_meta( $order, 'wpsc_total_amount' ) && 'buyer@example.com' === post_meta( $order, 'wpsc_email_address' ), post_meta( $order, 'wpsc_txn_id' ) . ' / ' . post_meta( $order, 'wpsc_total_amount' ) );
check( 'The order has the shipping, the coupon and the gateway', '7.00' === post_meta( $order, 'wpsc_shipping_amount' ) && 0 === strcasecmp( 'E2E10', (string) post_meta( $order, 'wpsc_applied_coupon' ) ) && 'paypal_standard' === post_meta( $order, 'wpsc_payment_gateway' ), post_meta( $order, 'wpsc_shipping_amount' ) . ' / ' . post_meta( $order, 'wpsc_applied_coupon' ) );
check( 'The order lists the items', false !== strpos( (string) post_meta( $order, 'wpsc_items_ordered' ), $shirt_large . ' x 3 - $67.50' ), (string) post_meta( $order, 'wpsc_items_ordered' ) );
$buyer_email  = find_email( 'buyer@example.com', 'Thank you for the purchase' );
$seller_email = find_email( 'notify@example.com', 'Notification of product sale' );
check( 'The buyer gets the email with the items and the transaction ID', $buyer_email && false !== strpos( $buyer_email['message'], 'Dear E2E Buyer' ) && false !== strpos( $buyer_email['message'], $shirt_large . ' x 3' ) && false !== strpos( $buyer_email['message'], 'E2E-TXN-1' ), json_encode( emails() ) );
check( 'The seller gets the sale notification', $seller_email && false !== strpos( $seller_email['message'], 'Sale to buyer@example.com' ), json_encode( emails() ) );
check( 'Only these two emails are sent', 2 === count( emails() ), json_encode( emails() ) );

send_ipn( $ipn );
check( 'The same notification again sends no more emails', 2 === count( emails() ), json_encode( emails() ) );
check( 'The same notification again doesn\'t change the order', 'E2E-TXN-1' === post_meta( $order, 'wpsc_txn_id' ) && 'Paid' === get_cart( $cart_id )['order_status'] );

//The buyer paid but didn't come back to the return URL (the simple_cart_id cookie still has the paid cart).
add_to_cart( 'E2E Ebook' );
$new_cart_id = cookie_value( 'simple_cart_id' );
$paid_cart   = get_cart( $cart_id );
check_known(
	'paid-cart-reused',
	'Adding to the cart after a payment (without the return URL) starts a new cart and doesn\'t change the paid order (fixed after 5.3.4)',
	$new_cart_id !== $cart_id && array( $shirt_large => '3 x 22.5' ) === cart_summary( $paid_cart ),
	'Cart ID: ' . ( $new_cart_id === $cart_id ? 'the same' : 'new' ) . '. Paid order items: ' . json_encode( cart_summary( $paid_cart ) )
);
check( 'The paid order stays paid', 'Paid' === $paid_cart['order_status'] && 'E2E-TXN-1' === post_meta( $order, 'wpsc_txn_id' ) );
$new_cart = get_cart( (string) $new_cart_id );
check( 'The new cart has only the new item, without the coupon of the paid order', array( $ebook => '1 x 9.99' ) === cart_summary( $new_cart ) && 'In Progress' === $new_cart['order_status'], json_encode( $new_cart ) );

//The normal way: the buyer comes back to the return URL, which resets the cart.
new_session();
add_to_cart( 'E2E Ebook' );
$returned_cart_id = cookie_value( 'simple_cart_id' );
$return_form      = get_paypal_form( http_request( 'GET', $ids['cart_url'] ) );
$response         = http_request( 'GET', $return_form['fields']['return'] );
check( 'The return URL removes the cart ID cookie and redirects', null === cookie_value( 'simple_cart_id' ) && '' !== $response['location'], response_text( $response ) . ' Location: ' . $response['location'] );
add_to_cart( 'E2E Ebook' );
check( 'The next add to cart starts a new cart', null !== cookie_value( 'simple_cart_id' ) && $returned_cart_id !== cookie_value( 'simple_cart_id' ) );
check( 'The old cart keeps its items (for the order details)', array( $ebook => '1 x 9.99' ) === cart_summary( get_cart( $returned_cart_id ) ), json_encode( cart_summary( get_cart( $returned_cart_id ) ) ) );

//Notifications that must not mark the order paid. They are sent for one cart, then the correct one marks it paid.
section( 'Rejected payment notifications' );
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Small' ) );
$cart_id     = cookie_value( 'simple_cart_id' );
$paypal_form = get_paypal_form( http_request( 'GET', $ids['cart_url'] ) );
$ipn         = build_ipn( $paypal_form, 'E2E-TXN-2' );
check( 'The notification for one shirt (Small) is 20 + 3 shipping', '23.00' === $ipn['mc_gross'] && $shirt_small === $ipn['item_name1'], json_encode( $ipn ) );
$rejected = array(
	'not verified by PayPal'              => array( 'verify_sign' => 'forged' ),
	'paid to another PayPal account'      => array( 'receiver_email' => 'attacker@example.com' ),
	'paid less than the items cost'       => array( 'mc_gross_1' => '1.00', 'mc_gross' => '4.00' ),
	'paid in another currency'            => array( 'mc_currency' => 'EUR' ),
	'a payment that is not completed yet' => array( 'payment_status' => 'Pending' ),
);
reset_fakes();
foreach ( $rejected as $label => $changes ) {
	$response = send_ipn( array_merge( $ipn, $changes ) );
	$cart     = get_cart( $cart_id );
	check( "A notification {$label} doesn't mark the order paid", 200 === $response['status'] && 'Paid' !== $cart['order_status'] && 0 === count( emails() ), $cart['order_status'] . '; ' . response_text( $response ) . '; emails: ' . count( emails() ) );
}
$response = send_ipn( array_merge( $ipn, array( 'custom' => urlencode( 'wp_cart_id=' . str_repeat( 'f', 32 ) ) ) ) );
check( 'A notification for a cart that doesn\'t exist is ignored (no error)', 200 === $response['status'] && false === stripos( $response['body'], 'fatal error' ) && 0 === count( emails() ), response_text( $response ) );
send_ipn( $ipn );
check( 'The correct notification then marks the order paid', 'Paid' === get_cart( $cart_id )['order_status'] && 2 === count( emails() ) );

/** Moves a cart's creation date back by some hours (the cleanup of old carts deletes the carts that are more than 48 hours old). */
function make_cart_older( $cart_cpt_id, $hours ) {
	global $prefix;
	db_write( "UPDATE {$prefix}posts SET post_date = DATE_SUB(post_date, INTERVAL ? HOUR), post_date_gmt = DATE_SUB(post_date_gmt, INTERVAL ? HOUR) WHERE ID = ?", 'iii', array( $hours, $hours, $cart_cpt_id ) );
}

/*
 * A payment that PayPal reports as Pending first (an eCheck, a payment under review) and completes days later (fixed after 5.3.7).
 * Before, another customer's payment in between deleted the cart (the cleanup of carts more than 48 hours old), so the Completed
 * notification found no order and the payment was lost.
 */
section( 'Pending payment completed days later' );
new_session();
add_to_cart( 'E2E Ebook' );
$pending_cart_id = cookie_value( 'simple_cart_id' );
$pending_ipn     = build_ipn( get_paypal_form( http_request( 'GET', $ids['cart_url'] ) ), 'E2E-TXN-PENDING' );
reset_fakes();
$response      = send_ipn( array_merge( $pending_ipn, array( 'payment_status' => 'Pending', 'pending_reason' => 'echeck' ) ) );
$pending_cart  = get_cart( $pending_cart_id );
$pending_order = $pending_cart['cart_cpt_id'];
check( 'The Pending notification is answered with HTTP 200, the order isn\'t paid and no email is sent', 200 === $response['status'] && 'Paid' !== $pending_cart['order_status'] && 'trash' === $pending_cart['post_status'] && 0 === count( emails() ), $pending_cart['order_status'] . ' / ' . $pending_cart['post_status'] . '; ' . response_text( $response ) );
check( 'The cart is marked as waiting for the payment (not with wpsc_txn_id)', 'E2E-TXN-PENDING' === post_meta( $pending_order, 'wpsc_paypal_pending_txn_id' ) && '' === (string) post_meta( $pending_order, 'wpsc_txn_id' ), post_meta( $pending_order, 'wpsc_paypal_pending_txn_id' ) . ' / ' . post_meta( $pending_order, 'wpsc_txn_id' ) );

//Pending payments that then fail: the mark is removed, so the cart is cleaned up as usual.
$failed_carts = array();
foreach ( array( 'Failed', 'Denied', 'Expired', 'Voided' ) as $status ) {
	new_session();
	add_to_cart( 'E2E Ebook' );
	$failed_cart_id = cookie_value( 'simple_cart_id' );
	$failed_ipn     = build_ipn( get_paypal_form( http_request( 'GET', $ids['cart_url'] ) ), 'E2E-TXN-' . strtoupper( $status ) );
	send_ipn( array_merge( $failed_ipn, array( 'payment_status' => 'Pending' ) ) );
	$failed_order = get_cart( $failed_cart_id )['cart_cpt_id'];
	send_ipn( array_merge( $failed_ipn, array( 'payment_status' => $status ) ) );
	check( "A {$status} notification after the Pending one removes the mark, the order isn't paid", null === post_meta( $failed_order, 'wpsc_paypal_pending_txn_id' ) && 'Paid' !== get_cart( $failed_cart_id )['order_status'] && 0 === count( emails() ), (string) post_meta( $failed_order, 'wpsc_paypal_pending_txn_id' ) );
	$failed_carts[ $status ] = array( $failed_cart_id, $failed_order );
}
//A cart that was never paid.
new_session();
add_to_cart( 'E2E Ebook' );
$abandoned_cart_id = cookie_value( 'simple_cart_id' );

foreach ( array_merge( array( $pending_order, get_cart( $abandoned_cart_id )['cart_cpt_id'] ), array_column( $failed_carts, 1 ) ) as $cart_cpt_id ) {
	make_cart_older( $cart_cpt_id, 72 );
}

//Another customer pays 72 hours later: the cleanup of old carts runs after the payment.
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Small' ) );
$other_cart_id = cookie_value( 'simple_cart_id' );
send_ipn( build_ipn( get_paypal_form( http_request( 'GET', $ids['cart_url'] ) ), 'E2E-TXN-OTHER-CUSTOMER' ) );
check( 'Another customer\'s payment 72 hours later is recorded', 'Paid' === get_cart( $other_cart_id )['order_status'] );
$pending_cart = get_cart( $pending_cart_id );
check( 'The cleanup of old carts keeps the cart with the pending payment', $pending_order === $pending_cart['cart_cpt_id'] && 'trash' === $pending_cart['post_status'] && array( $ebook => '1 x 9.99' ) === cart_summary( $pending_cart ), json_encode( $pending_cart ) );
check( 'The cleanup deletes the old cart that was never paid', empty( get_cart( $abandoned_cart_id )['cart_cpt_id'] ) );
foreach ( $failed_carts as $status => $failed_cart ) {
	check( "The cleanup deletes the old cart whose pending payment is {$status}", empty( get_cart( $failed_cart[0] )['cart_cpt_id'] ) );
}

//The payment completes.
reset_fakes();
$response     = send_ipn( $pending_ipn );
$pending_cart = get_cart( $pending_cart_id );
check( 'The Completed notification days later marks the order paid', 200 === $response['status'] && 'Paid' === $pending_cart['order_status'] && 'publish' === $pending_cart['post_status'], $pending_cart['order_status'] . ' / ' . $pending_cart['post_status'] . '; ' . response_text( $response ) );
check( 'The order has the transaction ID, the mark is removed', 'E2E-TXN-PENDING' === post_meta( $pending_order, 'wpsc_txn_id' ) && null === post_meta( $pending_order, 'wpsc_paypal_pending_txn_id' ), post_meta( $pending_order, 'wpsc_txn_id' ) );
check( 'The buyer and the seller get their emails', find_email( 'buyer@example.com', 'Thank you for the purchase' ) && find_email( 'notify@example.com', 'Notification of product sale' ) && 2 === count( emails() ), json_encode( emails() ) );

/*
 * The verification of the notification with PayPal fails (fixed after 5.3.7). When PayPal can't be reached or doesn't answer as expected,
 * the notification is answered with HTTP 500, so PayPal sends it again. An INVALID answer is final: HTTP 200, so it isn't sent again.
 * The same with debug on (the handler then prints a line).
 */
section( 'PayPal notification verification fails' );
new_session();
add_to_cart( 'E2E Ebook' );
$verify_cart_id = cookie_value( 'simple_cart_id' );
$verify_ipn     = build_ipn( get_paypal_form( http_request( 'GET', $ids['cart_url'] ) ), 'E2E-TXN-VERIFY' );
foreach ( array( false, true ) as $debug ) {
	$mode = $debug ? '[debug on] ' : '';
	if ( $debug ) {
		set_site_option_value( 'wp_shopping_cart_enable_debug', '1' );
	}
	foreach ( array(
		'PayPal can\'t be reached'                      => array( 'e2e-connection-error', 500 ),
		'PayPal answers with an unexpected response'    => array( 'e2e-unexpected-response', 500 ),
		'PayPal answers INVALID'                        => array( 'forged', 200 ),
	) as $label => $case ) {
		reset_fakes();
		$response = send_ipn( array_merge( $verify_ipn, array( 'verify_sign' => $case[0] ) ) );
		check(
			"{$mode}{$label}: the notification is answered with HTTP {$case[1]}, the order isn't paid",
			$case[1] === $response['status'] && 'Paid' !== get_cart( $verify_cart_id )['order_status'] && 0 === count( emails() )
				&& ( ! $debug || false !== strpos( $response['body'], 'Debug is enabled' ) ),
			response_text( $response )
		);
	}
}
reset_fakes();
$response = send_ipn( $verify_ipn );
check( '[debug on] PayPal answers VERIFIED: HTTP 200, the order is paid', 200 === $response['status'] && 'Paid' === get_cart( $verify_cart_id )['order_status'] && 2 === count( emails() ), response_text( $response ) );
delete_site_option_value( 'wp_shopping_cart_enable_debug' );

/*
 * The cart changes while PayPal's notification is on its way (fixed after 5.3.5). The PayPal form saves what it asks PayPal to charge
 * (a snapshot, its ID is in the custom field), and the notification is checked against it, not against the cart as it is then.
 */
section( 'Cart changed before the payment notification' );

//The buyer went to PayPal with a shirt and the ebook, then removed the ebook in another tab before the notification arrived.
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ) );
add_to_cart( 'E2E Ebook' );
$cart_id     = cookie_value( 'simple_cart_id' );
$paypal_form = get_paypal_form( http_request( 'GET', $ids['cart_url'] ) );
check( 'The custom field of the PayPal form has the checkout snapshot ID', 1 === preg_match( '/(^|&)pp_snap=[a-f0-9]{16}(&|$)/', urldecode( $paypal_form['fields']['custom'] ) ), urldecode( $paypal_form['fields']['custom'] ) );
$ipn = build_ipn( $paypal_form, 'E2E-TXN-3' );
foreach ( get_forms( http_request( 'GET', $ids['cart_url'] )['body'], 'wp_cart_remove_item_form' ) as $form ) {
	if ( $ebook === $form['fields']['wspsc_product'] ) {
		http_request( 'POST', $ids['cart_url'], $form['fields'] );
	}
}
check( 'The ebook is removed from the cart (in another tab)', array( $shirt_large => '1 x 25' ) === cart_summary( get_cart( $cart_id ) ) );
reset_fakes();
send_ipn( $ipn );
$cart  = get_cart( $cart_id );
$order = $cart['cart_cpt_id'];
check( 'The order is paid', 'Paid' === $cart['order_status'], $cart['order_status'] );
check( 'The order has what was paid for: the shirt and the ebook', array( $ebook => '1 x 9.99', $shirt_large => '1 x 25' ) === cart_summary( $cart ), json_encode( cart_summary( $cart ) ) );
check(
	'The order details, the total and the shipping are what was paid for',
	false !== strpos( (string) post_meta( $order, 'wpsc_items_ordered' ), $ebook . ' x 1' ) && '37.99' === post_meta( $order, 'wpsc_total_amount' ) && '3.00' === post_meta( $order, 'wpsc_shipping_amount' ),
	(string) post_meta( $order, 'wpsc_items_ordered' ) . ' / ' . post_meta( $order, 'wpsc_total_amount' ) . ' / ' . post_meta( $order, 'wpsc_shipping_amount' )
);
$buyer_email = find_email( 'buyer@example.com', 'Thank you for the purchase' );
check( 'The buyer email lists the ebook that was paid for', $buyer_email && false !== strpos( $buyer_email['message'], $ebook ), json_encode( emails() ) );

//The buyer went to PayPal with one shirt, then added the ebook in another tab. Before the fix, the cart total was then more than the payment,
//so the notification was rejected and the payment wasn't recorded.
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Small' ) );
$cart_id     = cookie_value( 'simple_cart_id' );
$paypal_form = get_paypal_form( http_request( 'GET', $ids['cart_url'] ) );
$ipn         = build_ipn( $paypal_form, 'E2E-TXN-4' );
add_to_cart( 'E2E Ebook' );
check( 'The ebook is added to the cart (in another tab)', 2 === count( get_cart( $cart_id )['items'] ) );
send_ipn( $ipn );
$cart  = get_cart( $cart_id );
$order = $cart['cart_cpt_id'];
check( 'The payment is recorded: the order is paid', 'Paid' === $cart['order_status'], $cart['order_status'] );
check( 'The order has what was paid for: only the shirt', array( $shirt_small => '1 x 20' ) === cart_summary( $cart ) && '23.00' === post_meta( $order, 'wpsc_total_amount' ), json_encode( cart_summary( $cart ) ) . ' / ' . post_meta( $order, 'wpsc_total_amount' ) );
add_to_cart( 'E2E Ebook' );
check( 'The next add to cart starts a new cart (the paid order is not changed)', cookie_value( 'simple_cart_id' ) !== $cart_id && array( $shirt_small => '1 x 20' ) === cart_summary( get_cart( $cart_id ) ) );

//Forms shown before the update have no snapshot ID, and an ID can be wrong: the notification is then checked against the cart, as before.
foreach ( array(
	'without a snapshot ID (a form shown before the update)' => '',
	'with a snapshot ID that does not exist'                 => '&pp_snap=0123456789abcdef',
) as $label => $snapshot_part ) {
	new_session();
	add_to_cart( 'E2E Shirt', array( 'variation1' => 'Small' ) );
	$cart_id     = cookie_value( 'simple_cart_id' );
	$paypal_form = get_paypal_form( http_request( 'GET', $ids['cart_url'] ) );
	$ipn         = build_ipn( $paypal_form, 'E2E-TXN-' . md5( $label ) );
	$ipn['custom'] = urlencode( preg_replace( '/&pp_snap=[a-f0-9]+/', '', urldecode( $ipn['custom'] ) ) . $snapshot_part );
	send_ipn( $ipn );
	$cart = get_cart( $cart_id );
	check( "A notification {$label} is checked against the cart, and marks the order paid", 'Paid' === $cart['order_status'] && array( $shirt_small => '1 x 20' ) === cart_summary( $cart ), $cart['order_status'] . ' ' . json_encode( cart_summary( $cart ) ) );
}

/*
 * A real PayPal IPN (anonymized, tests/fixtures/paypal-ipn/cart-live.txt: a live 2-item cart payment from 2026-12-06), filled in with the values of a test cart.
 * The same steps as the 5.3.6 test card: two items go to PayPal, the buyer adds another item in another tab, then PayPal's notification arrives.
 */
section( 'PayPal IPN from a live PayPal sample' );
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ) );
add_to_cart( 'E2E Ebook' );
$cart_id     = cookie_value( 'simple_cart_id' );
$paypal_form = get_paypal_form( http_request( 'GET', $ids['cart_url'] ) );
$values      = fixture_ipn_values( $paypal_form, 'E2E-LIVE-SAMPLE-1' );
check( 'The PayPal form has 2 items, like the live sample', isset( $paypal_form['fields']['item_name_2'] ) && ! isset( $paypal_form['fields']['item_name_3'] ) && '' !== $values['{SNAPSHOT_ID}'], json_encode( $paypal_form['fields'] ) );

// The shipping is a form field (shipping_1) the buyer can change: paid without it (fixed after 5.3.7). Sent before the cart changes,
// so that without the snapshot ID (the custom field can be changed too) the items still match and only the total check can reject it.
reset_fakes();
$no_shipping = array(
	'{SHIPPING}' => '0.00',
	'{TOTAL}'    => number_format( (float) $values['{TOTAL}'] - (float) $values['{SHIPPING}'], 2, '.', '' ),
);
send_fixture_ipn( 'cart-live.txt', array_merge( $values, $no_shipping ) );
check( 'The live sample paid without the shipping (3) doesn\'t mark the order paid', '3.00' === $values['{SHIPPING}'] && 'Paid' !== get_cart( $cart_id )['order_status'] && 0 === count( emails() ), $values['{SHIPPING}'] . ' ' . get_cart( $cart_id )['order_status'] );
send_fixture_ipn( 'cart-live.txt', array_merge( $values, $no_shipping, array( '{SNAPSHOT_ID}' => '' ) ) );
check( 'The live sample paid without the shipping and without the snapshot ID doesn\'t mark the order paid', 'Paid' !== get_cart( $cart_id )['order_status'] && 0 === count( emails() ), get_cart( $cart_id )['order_status'] );
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Small' ) ); //In another tab, while PayPal's notification is on its way.
check( 'The buyer added a third item in another tab', 3 === count( get_cart( $cart_id )['items'] ) );

reset_fakes();
delete_site_option_value( 'wpsc_e2e_processed_ipn' );
send_fixture_ipn( 'cart-live.txt', array_merge( $values, array( '{AMOUNT_1}' => '0.01', '{AMOUNT_2}' => '0.01', '{TOTAL}' => '3.02' ) ) );
check( 'The live sample with lower item amounts doesn\'t mark the order paid', 'Paid' !== get_cart( $cart_id )['order_status'] && 0 === count( emails() ) );
send_fixture_ipn( 'cart-live.txt', array_merge( $values, array( '{RECEIVER_EMAIL}' => 'attacker@example.com' ) ) );
check( 'The live sample paid to another PayPal account doesn\'t mark the order paid', 'Paid' !== get_cart( $cart_id )['order_status'] && 0 === count( emails() ) );

$response = send_fixture_ipn( 'cart-live.txt', $values );
$paypal_requests = get_site_option_value( 'wpsc_e2e_paypal_requests' );
$verification    = is_array( $paypal_requests ) ? end( $paypal_requests ) : null;
check(
	'The plugin sends the live sample back to PayPal to verify it, unchanged',
	200 === $response['status'] && $verification && '_notify-validate' === $verification['body']['cmd'] && 'windows-1252' === $verification['body']['charset']
		&& 'E2E-LIVE-SAMPLE-1' === $verification['body']['txn_id'] && 'TEST-VERIFY-SIGN-NOT-REAL' === $verification['body']['verify_sign'],
	json_encode( $verification )
);
$cart  = get_cart( $cart_id );
$order = $cart['cart_cpt_id'];
check( 'The order is paid', 'Paid' === $cart['order_status'], $cart['order_status'] );
check( 'The order has the 2 items that were paid for, not the item added in another tab', array( $ebook => '1 x 9.99', $shirt_large => '1 x 25' ) === cart_summary( $cart ), json_encode( cart_summary( $cart ) ) );
check( 'The order has the total and the shipping that were paid', '37.99' === post_meta( $order, 'wpsc_total_amount' ) && '3.00' === post_meta( $order, 'wpsc_shipping_amount' ), post_meta( $order, 'wpsc_total_amount' ) . ' / ' . post_meta( $order, 'wpsc_shipping_amount' ) );
$buyer_email = find_email( 'buyer@example.com', 'Thank you for the purchase' );
check(
	'The buyer email lists the 2 items that were paid for',
	$buyer_email && false !== strpos( $buyer_email['message'], $shirt_large . ' x 1' ) && false !== strpos( $buyer_email['message'], $ebook . ' x 1' ) && false === strpos( $buyer_email['message'], $shirt_small ),
	json_encode( $buyer_email )
);
$processed = get_site_option_value( 'wpsc_e2e_processed_ipn' );
check(
	'The item names passed to add-ons keep the "+" of the variation (fixed after 5.3.5: they were decoded twice)',
	is_array( $processed ) && $paypal_form['fields']['item_name_1'] === $processed['item_name1'] && $paypal_form['fields']['item_name_2'] === $processed['item_name2'],
	json_encode( is_array( $processed ) ? array( $processed['item_name1'], $processed['item_name2'] ) : $processed )
);
send_fixture_ipn( 'cart-live.txt', $values );
check( 'The same live sample again sends no more emails', 2 === count( emails() ), json_encode( emails() ) );

/*
 * Stripe Checkout (with the fake Stripe API). The buyer clicks the Stripe button on the cart page (an AJAX request creates a Checkout Session),
 * pays on the Stripe Checkout page (here: the runner marks the session paid), and Stripe sends the buyer back to the success URL,
 * where the plugin gets the session, its PaymentIntent and charge from Stripe and completes the order.
 */
section( 'Stripe Checkout' );
set_site_option_value( 'wpspc_enable_stripe_checkout', '1' );
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Large::5' ) );
$cart_a   = cookie_value( 'simple_cart_id' );
$response = stripe_create_session();
$session_a = is_array( $response['json'] ) && isset( $response['json']['session_id'] ) ? $response['json']['session_id'] : '';
check( 'The Stripe button creates a Checkout Session', '' !== $session_a, response_text( $response ) );
$session = isset( stripe_state()['sessions'][ $session_a ] ) ? stripe_state()['sessions'][ $session_a ] : array();
check(
	'The Checkout Session is for this cart, for the item and the shipping (25.00 + 3.00), in USD',
	$session && $cart_a === $session['client_reference_id'] && 2800 === $session['amount_total'] && 'usd' === $session['currency'],
	json_encode( $session )
);
check(
	'Stripe sends the buyer back to the plugin with the cart ID and the session ID',
	$session && false !== strpos( $session['success_url'], 'simple_cart_stripe_ipn=1' ) && false !== strpos( $session['success_url'], 'ref_id=' . $cart_a ) && false !== strpos( $session['success_url'], 'csid=' . $session_a ),
	$session ? $session['success_url'] : ''
);

reset_fakes();
list( $pi_a, $charge_a ) = stripe_pay_session( $session_a, 'stripe-buyer@example.com' );
$response = stripe_return( $cart_a, $session_a );
$cart     = get_cart( $cart_a );
$order_a  = $cart['cart_cpt_id'];
check( 'The return from Stripe redirects the buyer to the Thank You page of the order', false !== strpos( $response['location'], 'cart_id=' . $cart_a ), response_text( $response ) . ' Location: ' . $response['location'] );
check( 'The order is paid', 'Paid' === $cart['order_status'] && 'publish' === $cart['post_status'], $cart['order_status'] );
check( 'The order has the charge ID, the total, the buyer and the gateway', $charge_a === post_meta( $order_a, 'wpsc_txn_id' ) && '28.00' === post_meta( $order_a, 'wpsc_total_amount' ) && 'stripe-buyer@example.com' === post_meta( $order_a, 'wpsc_email_address' ) && 'stripe' === post_meta( $order_a, 'wpsc_payment_gateway' ), post_meta( $order_a, 'wpsc_txn_id' ) . ' / ' . post_meta( $order_a, 'wpsc_total_amount' ) . ' / ' . post_meta( $order_a, 'wpsc_payment_gateway' ) );
check( 'The buyer and the seller get their emails', null !== find_email( 'stripe-buyer@example.com', 'Thank you for the purchase' ) && null !== find_email( 'notify@example.com', 'Notification of product sale' ), json_encode( emails() ) );
check( 'The cart ID cookie is removed after the payment', null === cookie_value( 'simple_cart_id' ) );
$emails_after_payment = count( emails() );

//The report after 5.3.6: the paid session replayed (its return URL) by another visitor with a new cart.
new_session();
add_to_cart( 'E2E Shirt', array( 'variation1' => 'Small' ) );
$cart_b   = cookie_value( 'simple_cart_id' );
$response = stripe_return( $cart_a, $session_a );
check( 'Replaying a paid Checkout Session for another cart is rejected (fixed after 5.3.6)', false !== strpos( $response['body'], 'not created for this cart' ) && 'Paid' !== get_cart( $cart_b )['order_status'], response_text( $response ) );
$response = stripe_return( $cart_b, $session_a );
check( '... also with the other cart\'s ID in the URL', false !== strpos( $response['body'], 'not created for this cart' ) && 'Paid' !== get_cart( $cart_b )['order_status'], response_text( $response ) );
check( '... and no emails are sent', $emails_after_payment === count( emails() ), json_encode( emails() ) );

$response  = stripe_create_session();
$session_b = is_array( $response['json'] ) && isset( $response['json']['session_id'] ) ? $response['json']['session_id'] : '';
$response  = stripe_return( $cart_b, $session_b );
check( 'Returning from a Checkout Session that isn\'t paid doesn\'t mark the order paid', '' !== $session_b && 'Paid' !== get_cart( $cart_b )['order_status'] && $emails_after_payment === count( emails() ), response_text( $response ) );

//A session for this cart, but with the payment of another order (one payment can complete only one order).
$state = stripe_state();
$state['sessions']['cs_e2e_reused_payment'] = array_merge( $state['sessions'][ $session_b ], array( 'id' => 'cs_e2e_reused_payment', 'payment_status' => 'paid', 'status' => 'complete', 'payment_intent' => $pi_a ) );
set_site_option_value( 'wpsc_e2e_stripe', $state );
$response = stripe_return( $cart_b, 'cs_e2e_reused_payment' );
check( 'A charge that already completed another order is rejected (fixed after 5.3.6)', false !== strpos( $response['body'], 'already used for another order' ) && 'Paid' !== get_cart( $cart_b )['order_status'], response_text( $response ) );

stripe_pay_session( $session_b, 'second-buyer@example.com' );
$response = stripe_return( $cart_b, $session_b );
check( 'The cart\'s own paid session then completes its order', 'Paid' === get_cart( $cart_b )['order_status'] && null !== find_email( 'second-buyer@example.com', 'Thank you for the purchase' ), response_text( $response ) );
check( 'The first order still has its own payment', $charge_a === post_meta( $order_a, 'wpsc_txn_id' ) && 'Paid' === get_cart( $cart_a )['order_status'] );

/*
 * The phone number: the "Collect Phone Number on Stripe Checkout Page" setting, the number saved with the order and the {phone} email tag.
 * The first session above was created with the setting off (the default).
 */
check( 'Phone number setting off (the default): the Checkout Session doesn\'t ask for a phone number', $session && null === $session['phone_number_collection'], json_encode( $session ) );
$buyer_email_body  = get_site_option_value( 'wpspc_buyer_email_body' );
$seller_email_body = get_site_option_value( 'wpspc_seller_email_body' );
set_site_option_value( 'wpspc_buyer_email_body', $buyer_email_body . "\nPhone: [{phone}]" );
set_site_option_value( 'wpspc_seller_email_body', $seller_email_body . "\nPhone: [{phone}]" );
set_site_option_value( 'wpsc_stripe_collect_phone_number', 'checked="checked"' );
set_site_option_value( 'wpsc_enable_store_pickup', 'checked="checked"' );
$notices_before = count( stripe_php_notices() );
$phone_orders   = array();
$phone_cases    = array(
	//Label, product, variations, store pickup, session phone, charge phone, expected phone, expected session total.
	array( 'store pickup cart', 'E2E Shirt', array( 'variation1' => 'Large::5' ), true, '+15555550123', '+15555550199', '+15555550123', 2500 ),
	array( 'digital cart, the number is only in the charge', 'E2E Ebook', array(), false, null, '+15555550199', '+15555550199', 999 ),
	array( 'no phone number returned', 'E2E Shirt', array( 'variation1' => 'Small' ), false, null, null, '', 2300 ),
);
foreach ( $phone_cases as $case ) {
	list( $label, $product, $variations, $pickup, $session_phone, $charge_phone, $expected_phone, $expected_total ) = $case;
	new_session();
	add_to_cart( $product, $variations );
	$cart_id = cookie_value( 'simple_cart_id' );
	if ( $pickup ) {
		submit_cart_form( 'wpsc_store_pickup_submit', null, array( 'wpsc_store_pickup' => '1' ) );
	}
	$response   = stripe_create_session();
	$session_id = is_array( $response['json'] ) && isset( $response['json']['session_id'] ) ? $response['json']['session_id'] : '';
	if ( ! check( "Phone number setting on ({$label}): the Checkout Session is created", '' !== $session_id, response_text( $response ) ) ) {
		continue;
	}
	$phone_session = stripe_state()['sessions'][ $session_id ];
	check(
		'... it asks for a phone number, and has the expected total (no shipping with store pickup)',
		array( 'enabled' => true ) === $phone_session['phone_number_collection'] && $expected_total === $phone_session['amount_total'],
		json_encode( $phone_session )
	);
	reset_fakes();
	stripe_pay_session( $session_id, 'phone-buyer@example.com', $session_phone, $charge_phone );
	$response = stripe_return( $cart_id, $session_id );
	$cart     = get_cart( $cart_id );
	$phone_orders[ $cart['cart_cpt_id'] ] = $expected_phone;
	check(
		'... the order is paid and has the phone number "' . $expected_phone . '"',
		'Paid' === $cart['order_status'] && $expected_phone === post_meta( $cart['cart_cpt_id'], 'wpsc_phone' ) && $expected_phone === post_meta( $cart['cart_cpt_id'], 'wpspsc_phone' ),
		response_text( $response ) . ' ' . $cart['order_status'] . ' / ' . var_export( post_meta( $cart['cart_cpt_id'], 'wpsc_phone' ), true )
	);
	$buyer_email  = find_email( 'phone-buyer@example.com', 'Thank you for the purchase' );
	$seller_email = find_email( 'notify@example.com', 'Notification of product sale' );
	check(
		'... and the {phone} tag has it in the buyer and seller emails (fixed after 5.3.8: it was always empty)',
		$buyer_email && $seller_email && false !== strpos( $buyer_email['message'], "Phone: [{$expected_phone}]" ) && false !== strpos( $seller_email['message'], "Phone: [{$expected_phone}]" ),
		json_encode( emails() )
	);
}
$new_notices = array_slice( stripe_php_notices(), $notices_before );
check( 'No PHP warnings or notices from stripe.php for these orders', array() === $new_notices, implode( "\n    ", $new_notices ) );

//The orders CSV export (Tools menu) of these orders.
$tools_url  = '/wp-admin/admin.php?page=wspsc-tools';
$tools_page = admin_request( 'GET', $tools_url );
preg_match( '/name="_wpnonce" value="([^"]+)"/', $tools_page['body'], $export_nonce );
$response   = admin_request( 'POST', $tools_url, array( 'wspsc_export_orders_data' => 'Export Data', '_wpnonce' => isset( $export_nonce[1] ) ? $export_nonce[1] : '' ) );
$csv        = fopen( 'php://memory', 'w+' );
fwrite( $csv, $response['body'] );
rewind( $csv );
$csv_header = fgetcsv( $csv, 0, ',', '"', '\\' );
$csv_phones = array();
while ( false !== ( $row = fgetcsv( $csv, 0, ',', '"', '\\' ) ) ) {
	if ( isset( $phone_orders[ $row[0] ] ) ) {
		$csv_phones[ $row[0] ] = isset( $row[12] ) ? $row[12] : null;
	}
}
fclose( $csv );
ksort( $phone_orders );
ksort( $csv_phones );
check(
	'The orders CSV export has the Phone column after the other columns',
	is_array( $csv_header ) && 13 === count( $csv_header ) && 'Order ID' === $csv_header[0] && 'Items Orders' === $csv_header[11] && 'Phone' === $csv_header[12],
	response_text( $response )
);
check( '... with the phone number of each order (empty without one)', 3 === count( $phone_orders ) && $phone_orders === $csv_phones, json_encode( array( $phone_orders, $csv_phones ) ) );
set_site_option_value( 'wpspc_buyer_email_body', $buyer_email_body );
set_site_option_value( 'wpspc_seller_email_body', $seller_email_body );
delete_site_option_value( 'wpsc_stripe_collect_phone_number' );
delete_site_option_value( 'wpsc_enable_store_pickup' );
set_site_option_value( 'wpspc_enable_stripe_checkout', '' );

/*
 * PayPal checkout (the PPCP buttons, with the fake PayPal REST API). The buyer clicks the PayPal button on the cart page (an AJAX
 * request creates the PayPal order for the cart), approves the payment on PayPal, and the onApprove script asks the plugin to capture it
 * (an AJAX request). Here the buyer opens the cart page in two tabs and clicks the PayPal button in both, so there are two PayPal orders
 * for one cart: only one of them may be captured.
 */
section( 'PayPal checkout (PPCP)' );
$ppcp_settings = array(
	'ppcp_checkout_enable'      => '1',
	'paypal-sandbox-client-id'  => 'e2e-client-id',
	'paypal-sandbox-secret-key' => 'e2e-secret',
);
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
new_session();
add_to_cart( 'E2E Ebook' );
$cart_id = cookie_value( 'simple_cart_id' );
$button  = ppcp_button();
check( 'The cart page has the PayPal checkout button for the cart', null !== $button && $cart_id === $button['cart_id'] );
if ( null !== $button ) {
	$paypal_order_1 = ppcp_create_order( $button );
	$paypal_order_2 = ppcp_create_order( $button );
	$amount         = isset( paypal_api_state()['orders'][ $paypal_order_1 ] ) ? paypal_api_state()['orders'][ $paypal_order_1 ]['purchase_units'][0]['amount'] : array();
	check( 'The PayPal button creates a PayPal order for the cart total (9.99 USD)', '' !== $paypal_order_1 && '' !== $paypal_order_2 && isset( $amount['value'] ) && '9.99' === $amount['value'] && 'USD' === $amount['currency_code'], json_encode( $amount ) );

	reset_fakes();
	$response   = ppcp_capture_order( $button, $paypal_order_1 );
	$capture_id = is_array( $response['json'] ) && isset( $response['json']['capture_id'] ) ? $response['json']['capture_id'] : '';
	check( 'The approved payment is captured', is_array( $response['json'] ) && true === $response['json']['success'] && '' !== $capture_id && empty( $response['json']['pending'] ), response_text( $response ) );
	$cart  = get_cart( $cart_id );
	$order = $cart['cart_cpt_id'];
	check( 'The order is paid', 'Paid' === $cart['order_status'] && 'publish' === $cart['post_status'], $cart['order_status'] . ' / ' . $cart['post_status'] );
	check( 'The order has the PayPal capture ID, the total, the buyer and the gateway', $capture_id === post_meta( $order, 'wpsc_txn_id' ) && '9.99' === post_meta( $order, 'wpsc_total_amount' ) && 'ppcp-buyer@example.com' === post_meta( $order, 'wpsc_email_address' ) && 'paypal_ppcp' === post_meta( $order, 'wpsc_payment_gateway' ), post_meta( $order, 'wpsc_txn_id' ) . ' / ' . post_meta( $order, 'wpsc_total_amount' ) . ' / ' . post_meta( $order, 'wpsc_email_address' ) . ' / ' . post_meta( $order, 'wpsc_payment_gateway' ) );
	check( 'The buyer and the seller get their emails', null !== find_email( 'ppcp-buyer@example.com', 'Thank you for the purchase' ) && null !== find_email( 'notify@example.com', 'Notification of product sale' ), json_encode( emails() ) );
	check( 'The cart ID cookie is removed after the payment', null === cookie_value( 'simple_cart_id' ) );
	$paid_order      = $order;
	$paid_capture_id = $capture_id;

	$emails_after_payment = count( emails() );
	$response             = ppcp_capture_order( $button, $paypal_order_2 );
	check(
		'Paying for the same cart in the other tab is refused before the capture, with a message for the buyer',
		is_array( $response['json'] ) && false === $response['json']['success'] && false !== strpos( (string) $response['json']['err_msg'], 'already placed' ) && 'CREATED' === paypal_order_status( $paypal_order_2 ),
		response_text( $response ) . ' PayPal order status: ' . paypal_order_status( $paypal_order_2 )
	);
	check( '... and the paid order doesn\'t change, and no emails are sent', $capture_id === post_meta( $order, 'wpsc_txn_id' ) && 'Paid' === get_cart( $cart_id )['order_status'] && $emails_after_payment === count( emails() ) );
}

//A capture that PayPal holds as PENDING (for example for a review): PayPal took the payment and completes or denies it later.
new_session();
add_to_cart( 'E2E Ebook' );
$cart_id = cookie_value( 'simple_cart_id' );
$button  = ppcp_button();
if ( null !== $button ) {
	$paypal_order_1 = ppcp_create_order( $button );
	$paypal_order_2 = ppcp_create_order( $button );
	set_site_option_value( 'wpsc_e2e_paypal_capture_status', 'PENDING' );
	reset_fakes();
	$response   = ppcp_capture_order( $button, $paypal_order_1 );
	$capture_id = is_array( $response['json'] ) && isset( $response['json']['capture_id'] ) ? $response['json']['capture_id'] : '';
	check( 'A PENDING capture is answered as pending, with the capture ID (the script sends the buyer to the Thank You page)', is_array( $response['json'] ) && true === $response['json']['success'] && true === $response['json']['pending'] && '' !== $capture_id, response_text( $response ) );
	$cart  = get_cart( $cart_id );
	$order = $cart['cart_cpt_id'];
	check( 'The order is saved as pending and published in the orders list', 'Pending' === $cart['order_status'] && 'publish' === $cart['post_status'], $cart['order_status'] . ' / ' . $cart['post_status'] );
	check( 'The pending order has the PayPal capture ID, the total, the buyer and the gateway', $capture_id === post_meta( $order, 'wpsc_txn_id' ) && '9.99' === post_meta( $order, 'wpsc_total_amount' ) && 'ppcp-buyer@example.com' === post_meta( $order, 'wpsc_email_address' ) && 'paypal_ppcp' === post_meta( $order, 'wpsc_payment_gateway' ), post_meta( $order, 'wpsc_txn_id' ) . ' / ' . post_meta( $order, 'wpsc_total_amount' ) . ' / ' . post_meta( $order, 'wpsc_payment_gateway' ) );
	$pending_email = find_email( 'notify@example.com', 'Pending PayPal payment for order #' . $order );
	check(
		'The seller gets an email about the pending payment; the buyer gets no email (the purchase email has the download link)',
		1 === count( emails() ) && null !== $pending_email && false !== strpos( $pending_email['message'], $capture_id ) && false === strpos( $pending_email['message'], 'e2e-ebook.pdf' ),
		json_encode( emails() )
	);
	check( 'The cart ID cookie is removed', null === cookie_value( 'simple_cart_id' ) );
	$thank_you = http_request( 'GET', $ids['return_url'] . ( false === strpos( $ids['return_url'], '?' ) ? '?' : '&' ) . 'cart_id=' . rawurlencode( $cart_id ) . '&_wpnonce=' . rawurlencode( $button['thank_you_nonce'] ) );
	check(
		'The Thank You page says that the payment confirmation is awaited, without the download link',
		200 === $thank_you['status'] && false !== strpos( $thank_you['body'], 'awaiting payment confirmation' ) && false === strpos( $thank_you['body'], 'e2e-ebook.pdf' ),
		response_text( $thank_you )
	);

	delete_site_option_value( 'wpsc_e2e_paypal_capture_status' );
	$response = ppcp_capture_order( $button, $paypal_order_2 );
	check(
		'Paying again in the other tab is refused before the capture (no second payment)',
		is_array( $response['json'] ) && false === $response['json']['success'] && false !== strpos( (string) $response['json']['err_msg'], 'already placed' ) && 'CREATED' === paypal_order_status( $paypal_order_2 ),
		response_text( $response ) . ' PayPal order status: ' . paypal_order_status( $paypal_order_2 )
	);
	check( '... and the pending order doesn\'t change', $capture_id === post_meta( $order, 'wpsc_txn_id' ) && 'Pending' === get_cart( $cart_id )['order_status'] && 1 === count( emails() ) );
	$pending_order      = $order;
	$pending_cart_id    = $cart_id;
	$pending_capture_id = $capture_id;
}
delete_site_option_value( 'wpsc_e2e_paypal_capture_status' );

/*
 * The PayPal webhook. PayPal sends a webhook only the event types it was created with, so after a plugin update the admin's dashboard
 * (admin_init) updates the event types of the site's webhook, or creates the webhook if the site has none. Then PayPal completes
 * or denies a capture that it held as PENDING: the PAYMENT.CAPTURE.COMPLETED or DENIED webhook event updates the pending order.
 */
section( 'PayPal checkout webhook (PPCP)' );
//A webhook created by an older version, without the PAYMENT.CAPTURE.COMPLETED and DENIED events.
$old_event_types = array();
foreach ( array( 'PAYMENT.SALE.COMPLETED', 'PAYMENT.SALE.REFUNDED', 'PAYMENT.CAPTURE.REFUNDED', 'PAYMENT.CAPTURE.REVERSED' ) as $type ) {
	$old_event_types[] = array( 'name' => $type );
}
$api_state                                  = paypal_api_state();
$api_state['webhooks']['E2EWEBHOOK-OLD']    = array(
	'id'          => 'E2EWEBHOOK-OLD',
	'app'         => 'e2e-client-id',
	'url'         => paypal_webhook_url(),
	'event_types' => $old_event_types,
);
set_site_option_value( 'wpsc_e2e_paypal_api', $api_state );
set_site_option_value( 'wpsc_paypal_webhook_id_sandbox', 'E2EWEBHOOK-OLD' );
delete_site_option_value( 'wpsc_paypal_webhook_check_sandbox' );
$requests_before = count( paypal_api_state()['requests'] );
$response = open_admin_settings_page();
check( 'The admin is logged in and opens the plugin\'s settings page', 200 === $response['status'], response_text( $response ) );
$webhook_types = array_column( paypal_api_state()['webhooks']['E2EWEBHOOK-OLD']['event_types'], 'name' );
check(
	'The dashboard updates the event types of the site\'s existing webhook (PATCH), with the PAYMENT.CAPTURE.COMPLETED and DENIED events',
	in_array( 'PATCH /v1/notifications/webhooks/E2EWEBHOOK-OLD', paypal_api_requests( $requests_before ), true ) && in_array( 'PAYMENT.CAPTURE.COMPLETED', $webhook_types, true ) && in_array( 'PAYMENT.CAPTURE.DENIED', $webhook_types, true ) && in_array( 'PAYMENT.CAPTURE.REFUNDED', $webhook_types, true ),
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . json_encode( $webhook_types )
);
check( '... and doesn\'t create another webhook', 1 === count( paypal_api_state()['webhooks'] ) && 'E2EWEBHOOK-OLD' === get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' ) );
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
check( 'The next dashboard pages don\'t call PayPal again', array() === paypal_api_requests( $requests_before ), json_encode( paypal_api_requests( $requests_before ) ) );

//The site moved to another domain: its webhook in PayPal (and the last check) has the old URL.
$api_state = paypal_api_state();
$api_state['webhooks']['E2EWEBHOOK-OLD']['url'] = 'https://old-domain.example/?action=wpsc_paypal_webhook_event&mode=sandbox';
set_site_option_value( 'wpsc_e2e_paypal_api', $api_state );
$webhook_check        = get_site_option_value( 'wpsc_paypal_webhook_check_sandbox' );
$webhook_check['url'] = 'https://old-domain.example/?action=wpsc_paypal_webhook_event&mode=sandbox';
set_site_option_value( 'wpsc_paypal_webhook_check_sandbox', $webhook_check );
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
check(
	'After a domain change, the dashboard updates the URL of the site\'s webhook to the new webhook URL (PATCH)',
	in_array( 'PATCH /v1/notifications/webhooks/E2EWEBHOOK-OLD', paypal_api_requests( $requests_before ), true ) && paypal_webhook_url() === paypal_api_state()['webhooks']['E2EWEBHOOK-OLD']['url'] && 1 === count( paypal_api_state()['webhooks'] ),
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . json_encode( paypal_api_state()['webhooks'] )
);

//The webhook was deleted in the PayPal account, and a plugin update changes the event types.
$api_state = paypal_api_state();
unset( $api_state['webhooks']['E2EWEBHOOK-OLD'] );
set_site_option_value( 'wpsc_e2e_paypal_api', $api_state );
$webhook_check                = get_site_option_value( 'wpsc_paypal_webhook_check_sandbox' );
$webhook_check['event_types'] = 'PAYMENT.SALE.COMPLETED';
set_site_option_value( 'wpsc_paypal_webhook_check_sandbox', $webhook_check );
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
$webhook_id = get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' );
$webhook    = paypal_webhook( $webhook_id );
check(
	'When the webhook no longer exists in PayPal (the PATCH answers 404), the dashboard creates a new one for the sandbox webhook URL, with the current event types',
	in_array( 'PATCH /v1/notifications/webhooks/E2EWEBHOOK-OLD', paypal_api_requests( $requests_before ), true ) && in_array( 'POST /v1/notifications/webhooks', paypal_api_requests( $requests_before ), true )
		&& null !== $webhook && 'E2EWEBHOOK-OLD' !== $webhook_id && 'e2e-client-id' === $webhook['app'] && paypal_webhook_url() === $webhook['url'] && in_array( 'PAYMENT.CAPTURE.COMPLETED', array_column( $webhook['event_types'], 'name' ), true ),
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . json_encode( paypal_api_state()['webhooks'] )
);
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
check( '... and it isn\'t tried again on the next dashboard pages (no retry of the deleted ID)', array() === paypal_api_requests( $requests_before ) && false === get_site_option_value( '_transient_wpsc_paypal_webhook_update_retry_sandbox' ), json_encode( paypal_api_requests( $requests_before ) ) );
$first_account_webhook_id = $webhook_id;

//Another PayPal account is connected (new API credentials): the saved webhook belongs to the app of the first account.
$ppcp_settings['paypal-sandbox-client-id']  = 'e2e-client-id-2';
$ppcp_settings['paypal-sandbox-secret-key'] = 'e2e-secret-2';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
$webhook_id = get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' );
$webhook    = paypal_webhook( $webhook_id );
check(
	'After the API credentials change, the dashboard creates a webhook in the new PayPal account for the sandbox webhook URL, with the current event types',
	in_array( 'POST /v1/notifications/webhooks', paypal_api_requests( $requests_before ), true ) && null !== $webhook && $first_account_webhook_id !== $webhook_id && 'e2e-client-id-2' === $webhook['app']
		&& paypal_webhook_url() === $webhook['url'] && in_array( 'PAYMENT.CAPTURE.COMPLETED', array_column( $webhook['event_types'], 'name' ), true ),
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . json_encode( paypal_api_state()['webhooks'] )
);
check( '... and doesn\'t use the webhook of the previous account', ! in_array( 'PATCH /v1/notifications/webhooks/' . $first_account_webhook_id, paypal_api_requests( $requests_before ), true ), json_encode( paypal_api_requests( $requests_before ) ) );
$second_account_webhook_id = $webhook_id;
$requests_before           = count( paypal_api_state()['requests'] );
open_admin_settings_page();
check( '... and the next dashboard pages don\'t call PayPal again', array() === paypal_api_requests( $requests_before ), json_encode( paypal_api_requests( $requests_before ) ) );

//The first account is connected again. Its app already has a webhook for the site's URL, and PayPal doesn't create a second one.
$ppcp_settings['paypal-sandbox-client-id']  = 'e2e-client-id';
$ppcp_settings['paypal-sandbox-secret-key'] = 'e2e-secret';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
check(
	'When the first account is connected again, the dashboard uses the webhook its app already has for the site\'s URL',
	$first_account_webhook_id === get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' ) && ! in_array( 'POST /v1/notifications/webhooks', paypal_api_requests( $requests_before ), true )
		&& in_array( 'GET /v1/notifications/webhooks', paypal_api_requests( $requests_before ), true ) && 2 === count( paypal_api_state()['webhooks'] ) && false === get_site_option_value( '_transient_wpsc_paypal_webhook_update_retry_sandbox' ),
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . json_encode( paypal_api_state()['webhooks'] )
);

/*
 * The webhook requests use an access token instead of the client ID and secret once the PayPal account is connected (the onboarding is
 * "completed"). The token is cached for 8 hours: after a credentials change, the cached token still belongs to the previous account.
 */
$ppcp_settings['paypal-ppcp-onboarding-sandbox'] = 'completed';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
cache_paypal_access_token( 'e2e-client-id' );
$response = save_ppcp_api_credentials_form( array( 'paypal-sandbox-client-id' => 'e2e-client-id-3', 'paypal-sandbox-secret-key' => 'e2e-secret-3' ) );
$ppcp_settings = get_site_option_value( 'wpsc_paypal_ppcp_settings' );
check(
	'Saving new API credentials in the "API Credentials" form deletes the cached access token of the previous credentials',
	is_admin_page_loaded( $response ) && 'e2e-client-id-3' === $ppcp_settings['paypal-sandbox-client-id'] && false === get_site_option_value( '_transient_wpsc-ppcp-bearer-cache-key' ),
	response_text( $response ) . ' ' . json_encode( get_site_option_value( '_transient_wpsc-ppcp-bearer-cache-key' ) )
);
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
$webhook_id = get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' );
$webhook    = paypal_webhook( $webhook_id );
$check      = get_site_option_value( 'wpsc_paypal_webhook_check_sandbox' );
check(
	'... and the dashboard then creates the webhook in the new PayPal account (with a token of the new credentials)',
	in_array( 'POST /v1/notifications/webhooks', paypal_api_requests( $requests_before ), true ) && null !== $webhook && 'e2e-client-id-3' === $webhook['app'] && is_array( $check ) && 'e2e-client-id-3' === $check['client_id'],
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . json_encode( paypal_api_state()['webhooks'] )
);

//The credentials change without the form (for example, the settings are imported), and a token of the previous credentials is cached.
$ppcp_settings['paypal-sandbox-client-id']  = 'e2e-client-id-2';
$ppcp_settings['paypal-sandbox-secret-key'] = 'e2e-secret-2';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
cache_paypal_access_token( 'e2e-client-id-3' );
$requests_before = count( paypal_api_state()['requests'] );
open_admin_settings_page();
$check = get_site_option_value( 'wpsc_paypal_webhook_check_sandbox' );
check(
	'When the client ID changed and a token of the previous credentials is cached, the dashboard uses a new token: the webhook of the new account is used, not one of the previous account',
	$second_account_webhook_id === get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' ) && 'e2e-client-id-2' === paypal_api_state()['webhooks'][ $second_account_webhook_id ]['app'] && is_array( $check ) && 'e2e-client-id-2' === $check['client_id']
		&& in_array( 'POST /v1/oauth2/token', paypal_api_requests( $requests_before ), true ),
	json_encode( paypal_api_requests( $requests_before ) ) . ' ' . get_site_option_value( 'wpsc_paypal_webhook_id_sandbox' )
);
unset( $ppcp_settings['paypal-ppcp-onboarding-sandbox'] );

/*
 * The webhook check runs on every admin page when the PayPal checkout is enabled. Without the API credentials of the current mode (the
 * account was disconnected, or only the other mode has credentials), the admin pages load normally and the webhooks aren't checked.
 */
$saved_credentials = $ppcp_settings;
$ppcp_settings['paypal-sandbox-client-id']  = '';
$ppcp_settings['paypal-sandbox-secret-key'] = '';
$ppcp_settings['paypal-live-client-id']     = 'e2e-live-client-id';
$ppcp_settings['paypal-live-secret-key']    = 'e2e-live-secret';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
$requests_before = count( paypal_api_state()['requests'] );
$response        = open_admin_settings_page();
$plugins_page    = admin_request( 'GET', '/wp-admin/plugins.php' );
check(
	'PayPal checkout enabled in sandbox mode with API credentials only for live mode: the dashboard pages load normally (no "credentials are not set" page)',
	is_admin_page_loaded( $response ) && is_admin_page_loaded( $plugins_page ) && array() === paypal_api_requests( $requests_before ),
	response_text( $response ) . ' | ' . response_text( $plugins_page ) . ' ' . json_encode( paypal_api_requests( $requests_before ) )
);
$ppcp_settings['paypal-live-client-id']  = '';
$ppcp_settings['paypal-live-secret-key'] = '';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );
$response     = admin_request( 'GET', '/wp-admin/admin.php?page=wpsc-menu-main&action=ppcp-settings' );
$plugins_page = admin_request( 'GET', '/wp-admin/plugins.php' );
check(
	'PayPal checkout enabled without any API credentials (the account was disconnected): the dashboard pages, the PayPal settings page included, load normally',
	is_admin_page_loaded( $response ) && is_admin_page_loaded( $plugins_page ),
	response_text( $response ) . ' | ' . response_text( $plugins_page )
);
$ppcp_settings = $saved_credentials;
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );

if ( isset( $pending_order ) ) {
	reset_fakes();
	send_paypal_webhook( 'PAYMENT.CAPTURE.COMPLETED', capture_resource( $pending_capture_id, 'COMPLETED' ), 'forged' );
	check( 'A PAYMENT.CAPTURE.COMPLETED event that fails the signature verification doesn\'t change the pending order', 'Pending' === get_cart( $pending_cart_id )['order_status'] && 0 === count( emails() ) && 0 === count( ppcp_processed() ) );

	$response = send_paypal_webhook( 'PAYMENT.CAPTURE.COMPLETED', capture_resource( $pending_capture_id, 'COMPLETED' ) );
	$cart     = get_cart( $pending_cart_id );
	check( 'PAYMENT.CAPTURE.COMPLETED for the pending capture marks the order as paid', 200 === $response['status'] && 'Paid' === $cart['order_status'] && 'publish' === $cart['post_status'] && $pending_capture_id === post_meta( $pending_order, 'wpsc_txn_id' ), response_text( $response ) . ' ' . $cart['order_status'] );
	$buyer_email = find_email( 'ppcp-buyer@example.com', 'Thank you for the purchase' );
	check(
		'... the buyer gets the purchase email with the download link, and the seller the sale notification',
		null !== $buyer_email && false !== strpos( $buyer_email['message'], 'e2e-ebook.pdf' ) && false !== strpos( $buyer_email['message'], $pending_capture_id ) && null !== find_email( 'notify@example.com', 'Notification of product sale' ) && 2 === count( emails() ),
		json_encode( emails() )
	);
	$processed = ppcp_processed();
	check( '... and the payment is passed to add-ons (the PayPal checkout payment hook), as completed', 1 === count( $processed ) && $pending_capture_id === $processed[0]['txn_id'] && 'Completed' === $processed[0]['status'], json_encode( $processed ) );

	send_paypal_webhook( 'PAYMENT.CAPTURE.COMPLETED', capture_resource( $pending_capture_id, 'COMPLETED' ) );
	check( 'The same event sent again doesn\'t send the emails again or call the hook again', 2 === count( emails() ) && 1 === count( ppcp_processed() ) && 'Paid' === get_cart( $pending_cart_id )['order_status'], json_encode( emails() ) );
}

if ( isset( $paid_order ) ) {
	reset_fakes();
	send_paypal_webhook( 'PAYMENT.CAPTURE.COMPLETED', capture_resource( $paid_capture_id, 'COMPLETED' ) );
	check( 'PAYMENT.CAPTURE.COMPLETED for an order that was paid at checkout changes nothing (no emails, no hook)', 'Paid' === post_meta( $paid_order, 'wpsc_order_status' ) && 0 === count( emails() ) && 0 === count( ppcp_processed() ), json_encode( emails() ) );
}

//A pending capture that PayPal denies.
new_session();
add_to_cart( 'E2E Ebook' );
$cart_id = cookie_value( 'simple_cart_id' );
$button  = ppcp_button();
if ( null !== $button ) {
	set_site_option_value( 'wpsc_e2e_paypal_capture_status', 'PENDING' );
	$response   = ppcp_capture_order( $button, ppcp_create_order( $button ) );
	$capture_id = is_array( $response['json'] ) && isset( $response['json']['capture_id'] ) ? $response['json']['capture_id'] : '';
	delete_site_option_value( 'wpsc_e2e_paypal_capture_status' );
	check( 'Another PENDING capture is saved as a pending order', '' !== $capture_id && 'Pending' === get_cart( $cart_id )['order_status'], response_text( $response ) );
	reset_fakes();
	send_paypal_webhook( 'PAYMENT.CAPTURE.DENIED', capture_resource( $capture_id, 'DECLINED' ) );
	check( 'PAYMENT.CAPTURE.DENIED for the pending capture marks the order as Denied, without emails or the payment hook', 'Denied' === get_cart( $cart_id )['order_status'] && 0 === count( emails() ) && 0 === count( ppcp_processed() ), get_cart( $cart_id )['order_status'] . ' ' . json_encode( emails() ) );
	send_paypal_webhook( 'PAYMENT.CAPTURE.COMPLETED', capture_resource( $capture_id, 'COMPLETED' ) );
	check( '... and a later PAYMENT.CAPTURE.COMPLETED for it changes nothing', 'Denied' === get_cart( $cart_id )['order_status'] && 0 === count( emails() ), json_encode( emails() ) );
}
delete_site_option_value( 'wpsc_e2e_paypal_capture_status' );
$ppcp_settings['ppcp_checkout_enable'] = '';
set_site_option_value( 'wpsc_paypal_ppcp_settings', $ppcp_settings );

/*
 * Manual checkout.
 */
section( 'Manual checkout' );
new_session();
add_to_cart( 'E2E Ebook' );
$cart_id = cookie_value( 'simple_cart_id' );
submit_cart_form( 'wpsc_coupon_code', null, array( 'wpsc_coupon_code' => 'E2E10' ) );
$manual_page  = http_request( 'GET', $ids['cart_url'] );
$manual_form  = find_form( get_forms( $manual_page['body'] ), 'wpsc_manual_payment_form_nonce' );
check( 'The cart page has the manual checkout form', null !== $manual_form, response_text( $manual_page ) );
$manual_nonce = $manual_form ? $manual_form['fields']['wpsc_manual_payment_form_nonce'] : '';
$buyer        = array(
	'nonce'      => $manual_nonce,
	'first_name' => 'E2E',
	'last_name'  => 'Manual',
	'email'      => 'manual@example.com',
	'phone'      => '555-0100',
	'address'    => array(
		'street'      => null,
		'city'        => null,
		'country'     => null,
		'state'       => null,
		'postal_code' => null,
	),
);
reset_fakes();

$response = manual_checkout( array_merge( $buyer, array( 'nonce' => 'abc1234567' ) ) );
check( 'Manual checkout with a wrong nonce is rejected', is_array( $response['json'] ) && false === $response['json']['success'] && false !== strpos( $response['body'], 'Nonce verification failed' ), response_text( $response ) );
$response = manual_checkout( array_merge( $buyer, array( 'email' => 'not-an-email' ) ) );
check( 'Manual checkout without a valid email is rejected', is_array( $response['json'] ) && false === $response['json']['success'] && false !== strpos( $response['body'], 'validation error' ), response_text( $response ) );
set_site_option_value( 'wpsc_enable_manual_checkout', '' );
$response = manual_checkout( $buyer );
check( 'Manual checkout is rejected when it is turned off', is_array( $response['json'] ) && false === $response['json']['success'] && false !== strpos( $response['body'], 'not enabled' ), response_text( $response ) );
set_site_option_value( 'wpsc_enable_manual_checkout', '1' );
check( 'The rejected requests don\'t create an order', 'In Progress' === get_cart( $cart_id )['order_status'] && 0 === count( emails() ) );

$response = manual_checkout( $buyer );
check( 'Manual checkout places the order', is_array( $response['json'] ) && true === $response['json']['success'], response_text( $response ) );
$cart  = get_cart( $cart_id );
$order = $cart['cart_cpt_id'];
check( 'The order is pending (waiting for the payment) and published in the orders list', 'Pending' === $cart['order_status'] && 'publish' === $cart['post_status'], $cart['order_status'] . ' / ' . $cart['post_status'] );
check( 'The order has the buyer, the discounted total (9.99 - 10% = 8.99) and the gateway', 'manual@example.com' === post_meta( $order, 'wpsc_email_address' ) && '8.99' === post_meta( $order, 'wpsc_total_amount' ) && 'manual' === post_meta( $order, 'wpsc_payment_gateway' ), post_meta( $order, 'wpsc_email_address' ) . ' / ' . post_meta( $order, 'wpsc_total_amount' ) );
check_known( 'manual-checkout-coupon-code', 'The manual checkout order has the coupon code (fixed after 5.3.4)', 'E2E10' === post_meta( $order, 'wpsc_applied_coupon' ), 'wpsc_applied_coupon: ' . var_export( post_meta( $order, 'wpsc_applied_coupon' ), true ) );
check( 'The buyer gets the payment instructions email', null !== find_email( 'manual@example.com', 'Payment instructions' ), json_encode( emails() ) );
check( 'The seller gets the manual checkout notification', null !== find_email( 'notify@example.com', 'New manual checkout order' ), json_encode( emails() ) );
check( 'The cart ID cookie is removed after the order', null === cookie_value( 'simple_cart_id' ) );
$redirect_to = is_array( $response['json'] ) && isset( $response['json']['data']['redirect_to'] ) ? $response['json']['data']['redirect_to'] : '';
check( 'The buyer is sent to the Thank You page of the order', 0 === strpos( $redirect_to, $ids['return_url'] ) && false !== strpos( $redirect_to, 'cart_id=' . $cart_id ), $redirect_to );
if ( '' !== $redirect_to ) {
	$thank_you = http_request( 'GET', $redirect_to );
	check( 'The Thank You page shows the order', 200 === $thank_you['status'] && false !== strpos( $thank_you['body'], $ebook ), response_text( $thank_you ) );
	//Fixed after 5.3.5 (reported by peaceba): the download links of an unpaid manual checkout order were shown.
	check(
		'The Thank You page of the unpaid order doesn\'t show the download link (fixed after 5.3.5)',
		false === strpos( $thank_you['body'], 'e2e-ebook.pdf' ) && false !== strpos( $thank_you['body'], 'once your payment is confirmed' ),
		response_text( $thank_you )
	);
}
$instructions = find_email( 'manual@example.com', 'Payment instructions' );
check( 'The payment instructions email doesn\'t have the download link (fixed after 5.3.5)', $instructions && false !== strpos( $instructions['message'], $ebook ) && false === strpos( $instructions['message'], 'e2e-ebook.pdf' ), json_encode( $instructions ) );
$seller_notice = find_email( 'notify@example.com', 'New manual checkout order' );
check( 'The seller notification has the download link', $seller_notice && false !== strpos( $seller_notice['message'], 'e2e-ebook.pdf' ), json_encode( $seller_notice ) );

/*
 * PHP errors on the test site.
 */
section( 'PHP errors' );
$debug_log = $wp_path . '/wp-content/debug.log';
$log_lines = is_file( $debug_log ) ? file( $debug_log, FILE_IGNORE_NEW_LINES ) : array();
$fatal     = array_filter(
	$log_lines,
	function ( $line ) {
		return false !== stripos( $line, 'PHP Fatal error' );
	}
);
check( 'No PHP fatal errors on the test site', 0 === count( $fatal ), implode( "\n    ", $fatal ) );
$plugin_notices = array_unique(
	array_map(
		function ( $line ) {
			return preg_replace( '/^\[[^\]]+\] /', '', $line );
		},
		array_filter(
			$log_lines,
			function ( $line ) {
				return false !== strpos( $line, 'wordpress-paypal-shopping-cart' ) && false === stripos( $line, 'PHP Fatal error' );
			}
		)
	)
);
if ( $plugin_notices ) {
	echo "The plugin's PHP warnings and notices (they don't fail the tests):\n    " . implode( "\n    ", $plugin_notices ) . "\n";
} else {
	echo "No PHP warnings or notices from the plugin.\n";
}

echo "\n" . ( $failures ? "{$failures} check(s) failed." : 'All checks passed.' ) . ( $known ? " {$known} known issue check(s), see above." : '' ) . "\n";
exit( $failures ? 1 : 0 );
