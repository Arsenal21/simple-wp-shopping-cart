<?php

namespace TTHQ\WPSC\Lib\PayPal;

class PayPal_Utility_IPN_Related {

	public static function create_ipn_data_array_from_capture_order_txn_data( $data, $txn_data ) {
		$ipn_data = array();

		//$purchase_units = isset($txn_data['purchase_units']) ? $txn_data['purchase_units'] : array();
		//The $data['order_id'] is the ID for the order created using createOrder API call. The Transaction ID is the ID for the captured payment.
		$txn_id = isset($txn_data['purchase_units'][0]['payments']['captures'][0]['id']) ? $txn_data['purchase_units'][0]['payments']['captures'][0]['id'] : '';
		$ipn_data['txn_id'] = $txn_id;

		//Get the PayPal Order ID and add to the IPN data array.
		if(isset($data['order_id'])){
			$ipn_data['paypal_order_id'] = $data['order_id'];
		} else {
			//We can read the order_id from the txn_data response from PayPal API (if available)
			$ipn_data['paypal_order_id'] = isset($txn_data['id']) ? $txn_data['id'] : '';
		}

		//Get the custom field value from the request
		$custom = isset($data['custom_field']) ? $data['custom_field'] : '';
		$custom = urldecode( $custom );//Decode it just in case it was encoded.
				
		//Add the PayPal API order_id value to the custom field. So it gets saved with custom field data. 
		//This can be used to also save it to the reference DB column field when saving the transaction.		
		$data['custom_field'] = $custom . '&paypal_order_id=' . $ipn_data['paypal_order_id'];

		//Parse the custom field to read the IP address.
		$customvariables = PayPal_Utility_Functions::parse_custom_var( $custom );

		//Save cart ID to the IPN data array (useful so we don't have to call get_cart_id function again).
		$ipn_data['cart_id'] = isset($customvariables['wp_cart_id']) ? $customvariables['wp_cart_id'] : '';

		$ipn_data['gateway'] = 'paypal_ppcp';
		$ipn_data['txn_type'] = 'paypal_ppcp_checkout';
		$ipn_data['custom'] = isset($data['custom_field']) ? $data['custom_field'] : '';
		$ipn_data['subscr_id'] = $txn_id;//Same as txn_id for one-time payments.

		$ipn_data['item_number'] = isset($data['button_id']) ? $data['button_id'] : '';
		$ipn_data['item_name'] = isset($data['item_name']) ? $data['item_name'] : '';

		$ipn_data['status'] = isset($txn_data['status']) ? ucfirst( strtolower($txn_data['status']) ) : '';
		$ipn_data['payment_status'] = isset($txn_data['status']) ? ucfirst( strtolower($txn_data['status']) ) : '';

		//Amount
		if ( isset($txn_data['purchase_units'][0]['payments']['captures'][0]['amount']['value']) ){
			//This is for PayPal checkout serverside capture.
			$ipn_data['mc_gross'] = $txn_data['purchase_units'][0]['payments']['captures'][0]['amount']['value'];
		} else {
			$ipn_data['mc_gross'] = 0;
		}

		//Currency
		if ( isset($txn_data['purchase_units'][0]['payments']['captures'][0]['amount']['currency_code']) ){
			//This is for PayPal checkout serverside capture.
			$ipn_data['mc_currency'] = $txn_data['purchase_units'][0]['payments']['captures'][0]['amount']['currency_code'];
		} else {
			$ipn_data['mc_currency'] = 0;
		}

		// Tax
		if ( isset($txn_data['purchase_units'][0]['amount']['breakdown']['tax_total']['value']) ){
			//This is for PayPal checkout serverside capture.
			$ipn_data['tax'] = $txn_data['purchase_units'][0]['amount']['breakdown']['tax_total']['value'];
		}

		//Default to 1 for quantity.
		$ipn_data['quantity'] = 1;

		// Customer info.
		$ipn_data['ip_address'] = isset($customvariables['ip']) ? $customvariables['ip'] : '';
		$ipn_data['first_name'] = isset($txn_data['payer']['name']['given_name']) ? $txn_data['payer']['name']['given_name'] : '';
		$ipn_data['last_name'] = isset($txn_data['payer']['name']['surname']) ? $txn_data['payer']['name']['surname'] : '';
		$ipn_data['payer_email'] = isset($txn_data['payer']['email_address']) ? $txn_data['payer']['email_address'] : '';
		$ipn_data['payer_id'] = isset($txn_data['payer']['payer_id']) ? $txn_data['payer']['payer_id'] : '';

		//Address
		$address_street = isset($txn_data['purchase_units'][0]['shipping']['address']['address_line_1']) ? $txn_data['purchase_units'][0]['shipping']['address']['address_line_1'] : '';
		if ( isset ( $txn_data['purchase_units'][0]['shipping']['address']['address_line_2'] )){
			//If address line 2 is present, add it to the address.
			$address_street .= ", " . $txn_data['purchase_units'][0]['shipping']['address']['address_line_2'];
		}		
		$ipn_data['address_street'] = $address_street;
		$ipn_data['address_city'] = isset($txn_data['purchase_units'][0]['shipping']['address']['admin_area_2']) ? $txn_data['purchase_units'][0]['shipping']['address']['admin_area_2'] : '';
		$ipn_data['address_state'] = isset($txn_data['purchase_units'][0]['shipping']['address']['admin_area_1']) ? $txn_data['purchase_units'][0]['shipping']['address']['admin_area_1'] : '';
		$ipn_data['address_zip'] = isset($txn_data['purchase_units'][0]['shipping']['address']['postal_code']) ? $txn_data['purchase_units'][0]['shipping']['address']['postal_code'] : '';
		$country_code = isset($txn_data['purchase_units'][0]['shipping']['address']['country_code']) ? $txn_data['purchase_units'][0]['shipping']['address']['country_code'] : '';
		$ipn_data['address_country'] = PayPal_Utility_Functions::get_country_name_by_country_code($country_code);
		
		//Additional variables
		//Phone can be retrieved (if available) from the payer object by making a separate API call to /v2/customer
		$ipn_data['contact_phone'] = isset($txn_data['contact_phone']) ? $txn_data['contact_phone'] : '';

		$ipn_data['post_id'] = isset($data['cart_cpt_id']) ? $data['cart_cpt_id'] : '';

		return $ipn_data;
	}


	/**
	 * The status of the payment capture in a PayPal order or capture response (COMPLETED, PENDING, DECLINED...), in upper case.
	 * The order itself can be COMPLETED while its capture is PENDING (PayPal holds the payment, for example for a review).
	 */
	public static function get_capture_status( $txn_data ) {
		$status = isset( $txn_data['purchase_units'][0]['payments']['captures'][0]['status'] ) ? $txn_data['purchase_units'][0]['payments']['captures'][0]['status'] : '';
		return strtoupper( (string) $status );
	}

	/**
	 * Validate that the transaction/order exists in PayPal and the price matches the price in the DB.
	 *
	 * @param bool $accept_pending True to also accept a capture that is PENDING (PayPal took the payment but holds it).
	 */
	public static function validate_buy_now_checkout_txn_data( $data, $txn_data, $accept_pending = false ) {
		//Get the transaction/order details from PayPal API endpoint - /v2/checkout/orders/{$order_id}
		$pp_orderID = isset($data['order_id']) ? $data['order_id'] : '';
		$cart_id = isset($data['cart_id']) ? $data['cart_id'] : '';
		$cart_cpt_id = isset($data['cart_cpt_id']) ? $data['cart_cpt_id'] : '';

		$validation_error_msg = '';

		//This is for on-site checkout only. So the 'mode' and API creds will be whatever is currently set in the settings.
		$api_injector = new PayPal_Request_API_Injector();
		$order_details = $api_injector->get_paypal_order_details( $pp_orderID );
		if( $order_details !== false ){
			//The order details were retrieved successfully.
			if(is_object($order_details)){
				//Convert the object to an array.
				$order_details = json_decode(json_encode($order_details), true);
			}

			// Debug purpose only.
			// PayPal_Utility_Functions::log( 'PayPal Order Details: ', true );
			// PayPal_Utility_Functions::log_array( $order_details, true );

			// Check that the order's capture status is COMPLETED.
			$status = '';
			// Check if the necessary keys and arrays exist and are not empty
			if (!empty($order_details['purchase_units']) && !empty($order_details['purchase_units'][0]['payments']) && !empty($order_details['purchase_units'][0]['payments']['captures'])) {
				// Access the first item in the 'captures' array
				$capture = $order_details['purchase_units'][0]['payments']['captures'][0];
				$capture_id = isset($capture['id']) ? $capture['id'] : '';
				// Check if 'status' is set for the capture
				if (isset($capture['status'])) {
					// Extract the 'status' value
					$status = $capture['status'];
				}
			}
			$accepted_statuses = $accept_pending ? array( 'COMPLETED', 'PENDING' ) : array( 'COMPLETED' );
			if ( ! in_array( strtoupper( $status ), $accepted_statuses, true ) ) {
				//The order is not completed yet.
				$validation_error_msg = 'Validation Error! The transaction status is not completed yet. Cart ID: ' . $cart_id . ', PayPal Capture ID: ' . $capture_id . ', Capture Status: ' . $status;
				PayPal_Utility_Functions::log( $validation_error_msg, false );
				return $validation_error_msg;
			}

			//Check that the amount matches with what we expect.
			$amount = isset($order_details['purchase_units'][0]['amount']['value']) ? $order_details['purchase_units'][0]['amount']['value'] : 0;

			$payment_amount_expected = get_post_meta( $cart_cpt_id, 'expected_payment_amount', true );
			if( floatval($amount) < floatval($payment_amount_expected) ){
				//The amount does not match.
				$validation_error_msg = 'Validation Error! The payment amount does not match. Cart ID: ' . $cart_id . ', PayPal Order ID: ' . $pp_orderID . ', Amount Received: ' . $amount . ', Amount Expected: ' . $payment_amount_expected;
				PayPal_Utility_Functions::log( $validation_error_msg, false );
				return $validation_error_msg;
			}

			//Check that the currency matches with what we expect.
			$currency = isset($order_details['purchase_units'][0]['amount']['currency_code']) ? $order_details['purchase_units'][0]['amount']['currency_code'] : '';
			$currency_expected = get_post_meta( $cart_cpt_id, 'expected_currency', true );
			if( $currency != $currency_expected ){
				//The currency does not match.
				$validation_error_msg = 'Validation Error! The payment currency does not match. Cart ID: ' . $cart_id . ', PayPal Order ID: ' . $pp_orderID . ', Currency Received: ' . $currency . ', Currency Expected: ' . $currency_expected;
				PayPal_Utility_Functions::log( $validation_error_msg, false );
				return $validation_error_msg;
			}

		} else {
			//Error getting subscription details.
			$validation_error_msg = 'Validation Error! Failed to get transaction/order details from the PayPal API. PayPal Order ID: ' . $pp_orderID;
			//TODO - Show additional error details if available.
			PayPal_Utility_Functions::log( $validation_error_msg, false );
			return $validation_error_msg;
		}

		//All good. The data is valid.
		return true;
	}

	/**
	 * TODO: This is a plugin specific method.
	 */
	public static function complete_post_payment_processing( $data, $txn_data, $ipn_data){
		//Check if this is a duplicate notification.
		if( PayPal_Utility_IPN_Related::is_txn_already_processed($ipn_data)){
			//This transaction notification has already been processed. So we don't need to process it again.
			return true;
		}

		\WPSC_Post_Payment_Related::add_additional_data_to_ipn_data( $ipn_data );

		\WPSC_Post_Payment_Related::save_txn_record( $ipn_data );

		\WPSC_Post_Payment_Related::send_notification_email( $ipn_data );

		\WPSC_Post_Payment_Related::affiliate_plugin_integration( $ipn_data );

		\WPSC_Post_Payment_Related::do_cleanup_after_txn( $ipn_data);

		return true;
	}

	/**
	 * Saves the order of a capture that is PENDING: PayPal took the payment but holds it (for example for a review, or a
	 * currency the merchant account doesn't accept automatically). The order is saved as "Pending" with the PayPal capture ID,
	 * so it isn't lost and its cart can't be paid again. The buyer gets no email and the payment hooks don't run: the order isn't paid yet.
	 * The seller gets an email about the pending payment. The PAYMENT.CAPTURE.COMPLETED or DENIED webhook event updates the order later.
	 */
	public static function save_pending_capture_order( $ipn_data ){
		\WPSC_Post_Payment_Related::add_additional_data_to_ipn_data( $ipn_data );

		\WPSC_Post_Payment_Related::save_txn_record( $ipn_data, 'Pending' );

		//Keep the IPN data of the order: the webhook event completes the order with it (see handle_pending_capture_webhook_event()).
		//The webhook request has no cart session to read it from (for example the store pickup choice).
		update_post_meta( $ipn_data['post_id'], 'wpsc_ppcp_pending_ipn_data', wp_slash( $ipn_data ) );

		\WPSC_Post_Payment_Related::send_pending_payment_seller_email( $ipn_data );

		\WPSC_Post_Payment_Related::do_cleanup_after_txn( $ipn_data );

		return true;
	}

	/**
	 * Handles the PAYMENT.CAPTURE.COMPLETED and PAYMENT.CAPTURE.DENIED webhook events (already verified) for an order that was saved
	 * as pending (see save_pending_capture_order()). Completed: the order is marked as paid, and the emails and the payment hooks run,
	 * as for a payment that completes at checkout. Denied: the order is marked as "Denied".
	 * Any other capture (an order that was paid at checkout, or a payment that isn't from this site) is ignored, and so is a repeated event.
	 *
	 * @param array  $event  The webhook event.
	 * @param string $result 'completed' or 'denied'.
	 */
	public static function handle_pending_capture_webhook_event( $event, $result ){
		$capture_id = isset( $event['resource']['id'] ) ? (string) $event['resource']['id'] : '';
		$order_ids  = wpsc_get_order_ids_by_txn_id( $capture_id );
		if ( empty( $order_ids ) ) {
			PayPal_Utility_Functions::log( 'No order has the PayPal capture ID of this webhook event: ' . $capture_id . '. Nothing to do.', true );
			return;
		}
		$order_id = $order_ids[0];

		//The IPN data saved with the pending order.
		$ipn_data = get_post_meta( $order_id, 'wpsc_ppcp_pending_ipn_data', true );
		if ( ! is_array( $ipn_data ) ) {
			PayPal_Utility_Functions::log( 'The order ' . $order_id . ' of PayPal capture ID ' . $capture_id . ' is not a pending PayPal capture order. Nothing to do.', true );
			return;
		}
		if ( self::is_txn_already_processed( $ipn_data ) ) {
			//The order isn't pending anymore (for example the admin marked it as paid).
			return;
		}
		//Only one request handles the event (PayPal can send it again, even at the same time): the one that removes the saved IPN data.
		if ( ! delete_post_meta( $order_id, 'wpsc_ppcp_pending_ipn_data' ) ) {
			return;
		}

		if ( 'completed' !== $result ) {
			update_post_meta( $order_id, 'wpsc_order_status', 'Denied' );
			PayPal_Utility_Functions::log( 'PayPal denied the pending capture ' . $capture_id . '. The order ' . $order_id . ' is marked as Denied.', true );
			return;
		}

		PayPal_Utility_Functions::log( 'PayPal completed the pending capture ' . $capture_id . '. Marking the order ' . $order_id . ' as paid.', true );
		$ipn_data['status'] = 'Completed';
		$ipn_data['payment_status'] = 'Completed';

		\WPSC_Post_Payment_Related::save_txn_record( $ipn_data );

		\WPSC_Post_Payment_Related::send_notification_email( $ipn_data );

		\WPSC_Post_Payment_Related::affiliate_plugin_integration( $ipn_data );

		//The same hooks as for a payment that completes at checkout.
		do_action( PayPal_Utility_Functions::hook('paypal_checkout_ipn_processed'), $ipn_data );
		do_action( PayPal_Utility_Functions::hook('payment_ipn_processed'), $ipn_data );
	}

	public static function is_txn_already_processed( $ipn_data ){
		// Query the DB to check if we have already processed this transaction or not.
		global $wpdb;
		$txn_id = isset($ipn_data['txn_id']) ? $ipn_data['txn_id'] : '';
		$payer_email = isset($ipn_data['payer_email']) ? $ipn_data['payer_email'] : '';
		/**
		 * TODO: This query is plugin specific,
		 * 
		 * FIXME: This need to be changed/modified.
		 */
		//Need to retrieve the shopping cart's order id (for the cusotm post type 'wpsc_cart_orders'). It is the post_id of the PayPal checkout's IPN data.
		$order_id = isset($ipn_data['order_id']) ? $ipn_data['order_id'] : ( isset($ipn_data['post_id']) ? $ipn_data['post_id'] : '' );
		$processed = wpsc_is_txn_already_processed($order_id, $ipn_data);
		if ($processed) {
			// And if we have already processed it, do nothing and return true
			PayPal_Utility_Functions::log( "This transaction has already been processed (Txn ID: ".$txn_id.", Payer Email: ".$payer_email."). This looks to be a duplicate notification. Nothing to do here.", true );
			return true;
		}
		return false;
	}
        
}