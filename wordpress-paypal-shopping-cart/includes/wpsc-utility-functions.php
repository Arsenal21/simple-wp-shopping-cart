<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wpsc_contains_special_char($str) {
    //This function checks if the input string contains any of the special characters that are not allowed in the product name.
    // The set of unsupported special characters: [, ], <, >
    $special_chars = "[]<>";

    // Use strpbrk to check if any of the special characters are in the input string
    if( strpbrk($str, $special_chars) !== false ) {
        // One of the special characters is in the input string
        return true;
    }
    // None of the special characters is in the input string
    return false;
}

/**
 * Makes the shortcodes in the plugin's output inert: the brackets of every registered shortcode become &#x5B; and &#x5D;
 * (they still show as [ and ], and in a form field the browser sends them back as [ and ]).
 * Not &#91; and &#93;: do_shortcode() turns those back into [ and ] at its end (unescape_invalid_shortcodes()),
 * so the shortcode would run if the output is scanned again (page builders).
 * The cart output has text from visitors (the item names), and a block's output is scanned for shortcodes again
 * as part of the post content, so text like "[some_shortcode]" in an item name would run that shortcode.
 * Text that isn't a registered shortcode (for example a JavaScript array) is not changed.
 *
 * @param string $content HTML output.
 *
 * @return string
 */
function wpsc_neutralize_shortcodes( $content ) {
	global $shortcode_tags;
	if ( ! is_string( $content ) || false === strpos( $content, '[' ) || empty( $shortcode_tags ) ) {
		return $content;
	}
	return preg_replace_callback(
		'/' . get_shortcode_regex() . '/',
		function ( $match ) {
			return str_replace( array( '[', ']' ), array( '&#x5B;', '&#x5D;' ), $match[0] );
		},
		$content
	);
}

function wpsc_is_txn_already_processed( $order_id, $ipn_data ){
    $txn_id = $ipn_data['txn_id'];
    $transaction_id = get_post_meta( $order_id, 'wpsc_txn_id', true );
    if (! empty( $transaction_id )) {
        if ($transaction_id == $txn_id) { 
            //A pending order (a PayPal checkout capture that PayPal holds as PENDING) already has the capture ID, but its payment
            //isn't processed yet: the PAYMENT.CAPTURE.COMPLETED webhook event completes it.
            if ( 'Pending' === get_post_meta( $order_id, 'wpsc_order_status', true ) ) {
                return false;
            }
            //this transaction has been already processed once
            return true;
        }
    }
    return false;
}

/**
 * @deprecated This method has been deprecated. Use get_total_cart_qty() from WPSC_Cart instead.
 * @return int Returns the total number of items in the cart.
 */
function wpsc_get_total_cart_qty() {
    $wspsc_cart = WPSC_Cart::get_instance();
    $total_items = $wspsc_cart->get_total_cart_qty();
    return $total_items;
}

/**
 * @deprecated This method has been deprecated. Use get_total_cart_sub_total() from WPSC_Cart instead.
 * @return int Returns the total number of items in the cart.
 */
function wpsc_get_total_cart_sub_total() {
    $wspsc_cart = WPSC_Cart::get_instance();
    $total_sub_total = $wspsc_cart->get_total_cart_sub_total();
    return $total_sub_total;
}

function wpsc_clean_incomplete_old_cart_orders() {
    //Empty any incomplete old cart orders (that are more than 48 hours old), except the carts with a pending PayPal payment.
    global $wpdb;
    $specific_time = wp_date('Y-m-d H:i:s', strtotime('-48 hours'));
    $wpdb->query(
            $wpdb->prepare("DELETE FROM $wpdb->posts
                 WHERE post_type = %s
                 AND post_status = %s
                 AND post_date < %s
                 AND ID NOT IN (SELECT post_id FROM $wpdb->postmeta WHERE meta_key = %s)
                ", WPSC_Cart::POST_TYPE, 'trash', $specific_time, 'wpsc_paypal_pending_txn_id'
            )
    );
}

function wpsc_get_countries(){
    return array (
        'AW' => 'Aruba',
        'AF' => 'Afghanistan',
        'AO' => 'Angola',
        'AL' => 'Albania',
        'AD' => 'Andorra',
        'AE' => 'United Arab Emirates',
        'AR' => 'Argentina',
        'AM' => 'Armenia',
        'AS' => 'American Samoa',
        'AG' => 'Antigua and Barbuda',
        'AU' => 'Australia',
        'AT' => 'Austria',
        'AZ' => 'Azerbaijan',
        'BI' => 'Burundi',
        'BE' => 'Belgium',
        'BJ' => 'Benin',
        'BF' => 'Burkina Faso',
        'BD' => 'Bangladesh',
        'BG' => 'Bulgaria',
        'BH' => 'Bahrain',
        'BS' => 'Bahamas, The',
        'BA' => 'Bosnia and Herzegovina',
        'BY' => 'Belarus',
        'BZ' => 'Belize',
        'BM' => 'Bermuda',
        'BO' => 'Bolivia',
        'BR' => 'Brazil',
        'BB' => 'Barbados',
        'BN' => 'Brunei Darussalam',
        'BT' => 'Bhutan',
        'BW' => 'Botswana',
        'CF' => 'Central African Republic',
        'CA' => 'Canada',
        'CH' => 'Switzerland',
        'JG' => 'Channel Islands',
        'CL' => 'Chile',
        'CN' => 'China',
        'CI' => 'Cote d\'Ivoire',
        'CM' => 'Cameroon',
        'CD' => 'Congo, Dem. Rep.',
        'CG' => 'Congo, Rep.',
        'CO' => 'Colombia',
        'KM' => 'Comoros',
        'CV' => 'Cabo Verde',
        'CR' => 'Costa Rica',
        'CU' => 'Cuba',
        'CW' => 'Curacao',
        'KY' => 'Cayman Islands',
        'CY' => 'Cyprus',
        'CZ' => 'Czech Republic',
        'DE' => 'Germany',
        'DJ' => 'Djibouti',
        'DM' => 'Dominica',
        'DK' => 'Denmark',
        'DO' => 'Dominican Republic',
        'DZ' => 'Algeria',
        'EC' => 'Ecuador',
        'EG' => 'Egypt, Arab Rep.',
        'ER' => 'Eritrea',
        'ES' => 'Spain',
        'EE' => 'Estonia',
        'ET' => 'Ethiopia',
        'FI' => 'Finland',
        'FJ' => 'Fiji',
        'FR' => 'France',
        'FO' => 'Faroe Islands',
        'FM' => 'Micronesia, Fed. Sts.',
        'GA' => 'Gabon',
        'GB' => 'United Kingdom',
        'GE' => 'Georgia',
        'GH' => 'Ghana',
        'GI' => 'Gibraltar',
        'GN' => 'Guinea',
        'GM' => 'Gambia, The',
        'GW' => 'Guinea-Bissau',
        'GQ' => 'Equatorial Guinea',
        'GR' => 'Greece',
        'GD' => 'Grenada',
        'GL' => 'Greenland',
        'GT' => 'Guatemala',
        'GU' => 'Guam',
        'GY' => 'Guyana',
        'HK' => 'Hong Kong SAR, China',
        'HN' => 'Honduras',
        'HR' => 'Croatia',
        'HT' => 'Haiti',
        'HU' => 'Hungary',
        'ID' => 'Indonesia',
        'IM' => 'Isle of Man',
        'IN' => 'India',
        'IE' => 'Ireland',
        'IR' => 'Iran, Islamic Rep.',
        'IQ' => 'Iraq',
        'IS' => 'Iceland',
        'IL' => 'Israel',
        'IT' => 'Italy',
        'JM' => 'Jamaica',
        'JO' => 'Jordan',
        'JP' => 'Japan',
        'KZ' => 'Kazakhstan',
        'KE' => 'Kenya',
        'KG' => 'Kyrgyz Republic',
        'KH' => 'Cambodia',
        'KI' => 'Kiribati',
        'KN' => 'St. Kitts and Nevis',
        'KR' => 'Korea, Rep.',
        'KW' => 'Kuwait',
        'LA' => 'Lao PDR',
        'LB' => 'Lebanon',
        'LR' => 'Liberia',
        'LY' => 'Libya',
        'LC' => 'St. Lucia',
        'LI' => 'Liechtenstein',
        'LK' => 'Sri Lanka',
        'LS' => 'Lesotho',
        'LT' => 'Lithuania',
        'LU' => 'Luxembourg',
        'LV' => 'Latvia',
        'MO' => 'Macao SAR, China',
        'MF' => 'St. Martin (French part)',
        'MA' => 'Morocco',
        'MC' => 'Monaco',
        'MD' => 'Moldova',
        'MG' => 'Madagascar',
        'MV' => 'Maldives',
        'MX' => 'Mexico',
        'MH' => 'Marshall Islands',
        'MK' => 'Macedonia, FYR',
        'ML' => 'Mali',
        'MT' => 'Malta',
        'MM' => 'Myanmar',
        'ME' => 'Montenegro',
        'MN' => 'Mongolia',
        'MP' => 'Northern Mariana Islands',
        'MZ' => 'Mozambique',
        'MR' => 'Mauritania',
        'MU' => 'Mauritius',
        'MW' => 'Malawi',
        'MY' => 'Malaysia',
        'NA' => 'Namibia',
        'NC' => 'New Caledonia',
        'NE' => 'Niger',
        'NG' => 'Nigeria',
        'NI' => 'Nicaragua',
        'NL' => 'Netherlands',
        'NO' => 'Norway',
        'NP' => 'Nepal',
        'NR' => 'Nauru',
        'NZ' => 'New Zealand',
        'OM' => 'Oman',
        'PK' => 'Pakistan',
        'PA' => 'Panama',
        'PE' => 'Peru',
        'PH' => 'Philippines',
        'PW' => 'Palau',
        'PG' => 'Papua New Guinea',
        'PL' => 'Poland',
        'PR' => 'Puerto Rico',
        'KP' => 'Korea, Dem. People’s Rep.',
        'PT' => 'Portugal',
        'PY' => 'Paraguay',
        'PS' => 'West Bank and Gaza',
        'PF' => 'French Polynesia',
        'QA' => 'Qatar',
        'RO' => 'Romania',
        'RU' => 'Russian Federation',
        'RW' => 'Rwanda',
        'SA' => 'Saudi Arabia',
        'SD' => 'Sudan',
        'SN' => 'Senegal',
        'SG' => 'Singapore',
        'SB' => 'Solomon Islands',
        'SL' => 'Sierra Leone',
        'SV' => 'El Salvador',
        'SM' => 'San Marino',
        'SO' => 'Somalia',
        'RS' => 'Serbia',
        'SS' => 'South Sudan',
        'ST' => 'Sao Tome and Principe',
        'SR' => 'Suriname',
        'SK' => 'Slovak Republic',
        'SI' => 'Slovenia',
        'SE' => 'Sweden',
        'SZ' => 'Swaziland',
        'SX' => 'Sint Maarten (Dutch part)',
        'SC' => 'Seychelles',
        'SY' => 'Syrian Arab Republic',
        'TC' => 'Turks and Caicos Islands',
        'TD' => 'Chad',
        'TG' => 'Togo',
        'TH' => 'Thailand',
        'TJ' => 'Tajikistan',
        'TM' => 'Turkmenistan',
        'TL' => 'Timor-Leste',
        'TO' => 'Tonga',
        'TT' => 'Trinidad and Tobago',
        'TN' => 'Tunisia',
        'TR' => 'Turkey',
        'TV' => 'Tuvalu',
        'TW' => 'Taiwan, China',
        'TZ' => 'Tanzania',
        'UG' => 'Uganda',
        'UA' => 'Ukraine',
        'UY' => 'Uruguay',
        'US' => 'United States',
        'UZ' => 'Uzbekistan',
        'VC' => 'St. Vincent and the Grenadines',
        'VE' => 'Venezuela, RB',
        'VG' => 'British Virgin Islands',
        'VI' => 'Virgin Islands (U.S.)',
        'VN' => 'Vietnam',
        'VU' => 'Vanuatu',
        'WS' => 'Samoa',
        'XK' => 'Kosovo',
        'YE' => 'Yemen, Rep.',
        'ZA' => 'South Africa',
        'ZM' => 'Zambia',
        'ZW' => 'Zimbabwe',
    );
}

function wpsc_get_country_name_by_country_code( $country_code ) {
    $countries = wpsc_get_countries();
    $country_code = isset( $country_code ) ? strtoupper( $country_code ) : '';
    $country = isset($countries[$country_code]) ? $countries[$country_code] : $country_code;
    return $country;
}

function wpsc_get_countries_opts( $selected = false ) {
    $countries = wpsc_get_countries();
    asort( $countries );

    $out       = '';
    $tpl       = '<option value="%s"%s>%s</option>';
    foreach ( $countries as $c_code => $c_name ) {
        $selected_str = '';
        if ( false !== $selected ) {
            if ( $c_code === $selected ) {
                $selected_str = ' selected';
            }
        }
        $out .= sprintf( $tpl, esc_attr( $c_code ), $selected_str, esc_html( $c_name ) );
    }
    return $out;
}

/**
 * Check whether the given string is a proper shipping region lookup string or not.
 *
 * @param string $str Shipping regions lookup string.
 * 
 * @return array|bool If valid, return the shipping regions array option, FALSE otherwise
 */
function check_shipping_region_str($str){
    // Check if customer have not selected any shipping region option.
    if (empty($str) || $str == '-1') {
        return false;
    }
    
    // Get the available shipping region options set in admin end.
    $available_region_options = get_option('wpsc_shipping_region_variations');
    
    $str_to_arr = explode(':', $str);

    foreach ($available_region_options as $region) {
        if ($str_to_arr[0] === strtolower($region['loc']) && isset($str_to_arr[1]) && $str_to_arr[1] == $region['type']) {
            // The shipping region string is valid, return the original array element.
            return $region;
        }
    }

    return false;
}

/**
 * Check whether the given string is a proper tax region lookup string or not.
 *
 * @param string $str Tax regions lookup string.
 *
 * @return array|bool If valid, return the tax regions array option, FALSE otherwise
 */
function check_tax_region_str($str){
    // Check if customer have not selected any tax region option.
    if (empty($str) || $str == '-1') {
        return false;
    }

    // Get the available tax region options set in admin end.
    $available_region_options = get_option('wpsc_tax_region_variations');

    $str_to_arr = explode(':', $str);

    foreach ($available_region_options as $region) {
        if ($str_to_arr[0] === strtolower($region['loc']) && isset($str_to_arr[1]) && $str_to_arr[1] == $region['type']) {
            // The tax region string is valid, return the original array element.
            return $region;
        }
    }

    return false;
}

function wpsc_get_cart_cpt_id_by_cart_id( $cart_id ) {
	$query = new WP_Query(
		array(
			'post_type'      => WPSC_Cart::POST_TYPE,
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'post_status'    => array('publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'inherit', 'trash'), // TODO: this might need a optimization.
			'meta_query'     => array(
				array(
					'key'   => 'wpsc_cart_id',
					'value' => $cart_id,
					'compare' => '='
				)
			)
		)
	);

	if ( ! empty( $query->posts ) ) {
		return intval( $query->posts[0] );
	}

	return 0; // Not found
}

/**
 * The cart orders that already have this payment transaction ID (for example a Stripe charge ID), so one payment can't complete
 * more than one order.
 *
 * @param string $txn_id The transaction ID.
 *
 * @return int[] The order post IDs.
 */
function wpsc_get_order_ids_by_txn_id( $txn_id ) {
	if ( ! is_string( $txn_id ) || '' === $txn_id ) {
		return array();
	}
	$query = new WP_Query(
		array(
			'post_type'      => WPSC_Cart::POST_TYPE,
			'posts_per_page' => 10,
			'fields'         => 'ids',
			'post_status'    => array( 'publish', 'pending', 'draft', 'auto-draft', 'future', 'private', 'inherit', 'trash' ),
			'no_found_rows'  => true,
			'meta_query'     => array(
				array(
					'key'     => 'wpsc_txn_id',
					'value'   => $txn_id,
					'compare' => '=',
				),
			),
		)
	);
	return array_map( 'intval', $query->posts );
}

function wpsc_get_variation_price_separator(){
	return apply_filters('wpsc_variation_price_separator', '::');
}

function wpsc_get_variation_string_parts($original_input) {
	// Only trim the outer whitespace, so spaces inside the label are kept.
	$input = trim($original_input);
	// Split the string into label and value
	$parts = array_map('trim', explode( wpsc_get_variation_price_separator(), $input, 2));

	$result = array(
		'label' => '',
		'price' => 0,
		'formatted_price' => '',
		'display_text' => $original_input,
	);

	// Validate format

	if (count($parts) !== 2) {
		return $result; // Return original if format is incorrect
	}

	$label = $parts[0];
	$result['label'] = $label;
	$result['display_text'] = $label;

	if (!is_numeric($parts[1])) {
		return $result; // Return only the label if price format is incorrect
	}

	$price = floatval($parts[1]);
	$result['price'] = $price;

	if ($price == 0){
		return $result; // Just return the label if price is zero.
	}

	// Format with + or - sign
	$formattedPrice =  ($price >= 0 ? '+' : '-') . WP_CART_CURRENCY_SYMBOL . abs($price);

	$result['formatted_price'] = $formattedPrice;
	$result['display_text'] = "$label $formattedPrice";

	return $result;
}

/**
 * Saves what the PayPal Standard checkout form asks PayPal to charge: the items with their prices and quantities, the shipping and the tax.
 * The payment notification is checked against this snapshot (its ID is in the PayPal custom field), so a buyer who changes the cart
 * in another tab while PayPal's notification is on its way still gets an order with what they paid for.
 * The last 5 snapshots of a cart are kept (a cart page shown again with the same content uses the same snapshot).
 *
 * @param WPSC_Cart $wpsc_cart The visitor's cart (its totals must be calculated).
 *
 * @return string The snapshot ID, or '' when the cart has no order post or no items.
 */
function wpsc_save_paypal_standard_snapshot( $wpsc_cart ) {
	$cart_cpt_id = $wpsc_cart->get_cart_cpt_id();
	$items       = $wpsc_cart->get_items();
	if ( empty( $cart_cpt_id ) || empty( $items ) ) {
		return '';
	}

	$snapshot = array(
		'items'        => $items,
		'postage_cost' => wpsc_number_format_price( $wpsc_cart->get_postage_cost() ),
		'tax_amount'   => wpsc_number_format_price( $wpsc_cart->get_tax_amount() ),
	);
	$snapshot_id = substr( md5( serialize( $snapshot ) ), 0, 16 );

	$snapshots = get_post_meta( $cart_cpt_id, 'wpsc_paypal_snapshots', true );
	if ( ! is_array( $snapshots ) ) {
		$snapshots = array();
	}
	if ( ! isset( $snapshots[ $snapshot_id ] ) ) {
		$snapshot['created']       = time();
		$snapshots[ $snapshot_id ] = $snapshot;
		$snapshots                 = array_slice( $snapshots, -5, null, true );
		update_post_meta( $cart_cpt_id, 'wpsc_paypal_snapshots', $snapshots );
	}

	return $snapshot_id;
}

/**
 * The PayPal Standard checkout snapshot of a cart (see wpsc_save_paypal_standard_snapshot()).
 *
 * @param int    $cart_cpt_id The cart order post ID.
 * @param string $snapshot_id The snapshot ID from the PayPal custom field.
 *
 * @return array|null The snapshot (items, postage_cost, tax_amount), or null when there is none.
 */
function wpsc_get_paypal_standard_snapshot( $cart_cpt_id, $snapshot_id ) {
	if ( empty( $cart_cpt_id ) || ! is_string( $snapshot_id ) || ! preg_match( '/^[a-f0-9]{16}$/', $snapshot_id ) ) {
		return null;
	}
	$snapshots = get_post_meta( $cart_cpt_id, 'wpsc_paypal_snapshots', true );
	if ( ! is_array( $snapshots ) || ! isset( $snapshots[ $snapshot_id ]['items'] ) || ! is_array( $snapshots[ $snapshot_id ]['items'] ) ) {
		return null;
	}
	foreach ( $snapshots[ $snapshot_id ]['items'] as $item ) {
		if ( ! $item instanceof WPSC_Cart_Item ) {
			return null;
		}
	}
	return $snapshots[ $snapshot_id ];
}

function wpsc_get_calculated_tax_amount($price, $tax_percentage = 0){
	if (!empty($tax_percentage)){
		return $price * ($tax_percentage / 100);
	}

	return 0;
}

/**
 * Get remote IP address.
 *
 * @link http://stackoverflow.com/questions/1634782/what-is-the-most-accurate-way-to-retrieve-a-users-correct-ip-address-in-php
 *
 * @param bool $ignore_private_and_reserved Ignore IPs that fall into private or reserved IP ranges.
 * @return mixed IP address as a string or null, if remote IP address cannot be determined (or is ignored).
 */
function wpsc_get_user_ip_address( $ignore_private_and_reserved = false ) {
	$flags = $ignore_private_and_reserved ? ( FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) : 0;
	$header_order = array(
		'HTTP_X_REAL_IP', //Nginx/FastCGI
		'HTTP_X_FORWARDED_FOR', //Most proxies
		'HTTP_CLIENT_IP',
		'HTTP_X_FORWARDED', 
		'HTTP_X_CLUSTER_CLIENT_IP', 
		'HTTP_FORWARDED_FOR', 
		'HTTP_FORWARDED', 
		'REMOTE_ADDR' //Fallback (might be proxy IP)
	);
	//Trigger the filter hook to allow other plugins to modify the header order.
	$header_order = apply_filters('wpsc_ip_address_header_order', $header_order);

	//Loop through the headers and check for a valid IP address
	foreach ( $header_order as $key ) {
		if ( array_key_exists( $key, $_SERVER ) === true ) {
			//X-Forwarded-For can contain multiple IPs, take the first one.
			foreach ( explode( ',', $_SERVER[ $key ] ) as $ip ) {
				$ip = trim( $ip ); // just to be safe

				if ( filter_var( $ip, FILTER_VALIDATE_IP, $flags ) !== false ) {
                    //Filter hook to allow modification of the detected IP address.
                    $ip = apply_filters('wpsc_get_user_ip_address', $ip);
					return $ip;
				}
			}
		}
	}

    //Couldn't find a valid IP address.
    $ip = apply_filters('wpsc_get_user_ip_address', '');
	return $ip;
}

function wpsc_get_paypal_checkout_locale_code( $default = '' ) {
	$locale = \TTHQ\WPSC\Lib\PayPal\PayPal_PPCP_Config::get_instance()->get_value('ppcp_default_locale');
	$locale = str_replace( '-', '_',  sanitize_text_field( $locale ) );
	if ( empty( $locale ) ) {
		return $default;
	}

	return $locale;
}

function wpsc_ppcp_disable_funding_options() {
	$options = array(
		'card'        => __( 'Credit or debit cards', 'wordpress-simple-paypal-shopping-cart' ),
		'credit'      => __( 'PayPal Credit', 'wordpress-simple-paypal-shopping-cart' ),
		'venmo'       => __('Venmo', 'wordpress-simple-paypal-shopping-cart'),
		'bancontact'  => __('Bancontact', 'wordpress-simple-paypal-shopping-cart'),
		'blik'        => __('BLIK', 'wordpress-simple-paypal-shopping-cart'),
		'eps'         => __('eps', 'wordpress-simple-paypal-shopping-cart'),
		'giropay'     => __('giropay', 'wordpress-simple-paypal-shopping-cart'),
		'ideal'       => __('iDEAL', 'wordpress-simple-paypal-shopping-cart'),
		'mercadopago' => __('Mercado Pago', 'wordpress-simple-paypal-shopping-cart'),
		'mybank'      => __('MyBank', 'wordpress-simple-paypal-shopping-cart'),
		'p24'         => __('Przelewy24', 'wordpress-simple-paypal-shopping-cart'),
		'sepa'        => __('SEPA-Lastschrift', 'wordpress-simple-paypal-shopping-cart'),
		'sofort'      => __('Sofort', 'wordpress-simple-paypal-shopping-cart'),
	);

	return $options;
}
