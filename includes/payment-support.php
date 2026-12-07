<?php
/** Shared persistence and provider clients for booking/payment services. */
if (!defined('ABSPATH')) exit;

trait VSTRB_Payment_Support {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	protected static function invoice_upsert_for_booking($booking_id, $invoice_number, $status, $total_amount, $currency, $billing = [], $paid_at = null) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$invoice_number = self::sanitize_scalar_text($invoice_number);
		if ($booking_id <= 0 || $invoice_number === '' || empty($t['invoices'])) {
			return 0;
		}

		$status = self::sanitize_scalar_text($status, 'issued');
		if (!in_array($status, ['issued', 'paid', 'cancelled'], true)) {
			$status = 'issued';
		}
		$total_amount = self::parse_decimal_input($total_amount, 0);
		$currency = self::sanitize_currency_code($currency ?: 'EUR');
		$paid_at = $paid_at ? self::sanitize_scalar_text($paid_at) : null;
		$billing = is_array($billing) ? $billing : [];

		$data = [
			'booking_id' => $booking_id,
			'invoice_number' => $invoice_number,
			'status' => $status,
			'total_amount' => number_format((float) $total_amount, 2, '.', ''),
			'currency' => $currency,
			'billing_enabled' => !empty($billing['billing_enabled']) ? 1 : 0,
			'billing_name' => self::sanitize_scalar_text($billing['billing_name'] ?? ''),
			'billing_company_id' => self::sanitize_scalar_text($billing['billing_company_id'] ?? ''),
			'billing_vat_id' => self::sanitize_scalar_text($billing['billing_vat_id'] ?? ''),
			'billing_street' => self::sanitize_scalar_text($billing['billing_street'] ?? ''),
			'billing_city' => self::sanitize_scalar_text($billing['billing_city'] ?? ''),
			'billing_zip' => self::sanitize_scalar_text($billing['billing_zip'] ?? ''),
			'billing_country' => self::sanitize_scalar_text($billing['billing_country'] ?? ''),
		];
		if ($status === 'paid' && $paid_at) {
			$data['paid_at'] = $paid_at;
		}

		$existing_id = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id DESC LIMIT 1",
			$booking_id
		));

		if ($existing_id > 0) {
			return $wpdb->update($t['invoices'], $data, ['id' => $existing_id]) === false ? 0 : $existing_id;
		}

		$data['invoice_language'] = self::sanitize_scalar_text((string) get_option('vstrb_invoice_language', ''));
		$data['issued_at'] = current_time('mysql');
		$inserted = $wpdb->insert($t['invoices'], $data);
		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	protected static function payment_upsert_for_booking($booking_id, $invoice_id, $method, $provider, $status, $amount, $currency, $provider_reference = '', $gateway_session_id = '', $paid_at = null, $gateway_details = []) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0 || empty($t['payments'])) {
			return 0;
		}
		$invoice_id = (int) $invoice_id;
		$method = self::sanitize_payment_method($method ?: 'manual', 'manual');
		if (!in_array($method, ['card', 'bank_transfer', 'cash', 'manual'], true)) {
			$method = 'manual';
		}
		$status = self::sanitize_scalar_text($status, 'pending');
		if (!in_array($status, ['pending', 'paid', 'failed', 'refunded', 'cancelled'], true)) {
			$status = 'pending';
		}
		$provider = self::sanitize_scalar_text($provider);
		$provider_reference = self::sanitize_scalar_text($provider_reference);
		$gateway_session_id = self::sanitize_scalar_text($gateway_session_id);
		$amount_value = self::parse_decimal_input($amount, null);
		$currency = self::sanitize_currency_code($currency ?: 'EUR');
		$paid_at = $paid_at ? self::sanitize_scalar_text($paid_at) : null;
		$gateway_details = self::sanitize_payment_gateway_details($gateway_details);

		$data = [
			'booking_id' => $booking_id,
			'invoice_id' => ($invoice_id > 0 ? $invoice_id : null),
			'method' => $method,
			'provider' => $provider,
			'status' => $status,
			'amount' => ($amount_value !== null ? number_format((float) $amount_value, 2, '.', '') : null),
			'currency' => $currency,
			'provider_reference' => $provider_reference,
			'gateway_session_id' => $gateway_session_id,
			'gateway_status' => $gateway_details['gateway_status'],
			'gateway_payment_status' => $gateway_details['gateway_payment_status'],
			'payment_method_type' => $gateway_details['payment_method_type'],
			'card_brand' => $gateway_details['card_brand'],
			'card_last4' => $gateway_details['card_last4'],
			'card_country' => $gateway_details['card_country'],
		];
		if ($gateway_details['gateway_created_at']) {
			$data['gateway_created_at'] = $gateway_details['gateway_created_at'];
		}
		if ($gateway_details['gateway_paid_at']) {
			$data['gateway_paid_at'] = $gateway_details['gateway_paid_at'];
		}
		if ($status === 'paid' && $paid_at) {
			$data['paid_at'] = $paid_at;
		}

		$existing_id = 0;
		if ($provider_reference !== '') {
			$existing_id = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT id FROM {$t['payments']} WHERE booking_id=%d AND provider_reference=%s AND provider=%s ORDER BY id DESC LIMIT 1",
				$booking_id,
				$provider_reference, $provider
			));
		}
		if ($existing_id <= 0 && $gateway_session_id !== '') {
			$existing_id = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT id FROM {$t['payments']} WHERE booking_id=%d AND gateway_session_id=%s AND provider=%s ORDER BY id DESC LIMIT 1",
				$booking_id,
				$gateway_session_id, $provider
			));
		}
		if ($existing_id <= 0) {
			$existing_id = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT id FROM {$t['payments']} WHERE booking_id=%d AND status='pending' AND provider_reference='' AND gateway_session_id='' AND provider=%s ORDER BY id DESC LIMIT 1",
				$booking_id, $provider
			));
		}
		if ($existing_id > 0) {
			$existing_status = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$t['payments']} WHERE id=%d", $existing_id));
			if ($wpdb->last_error !== '' || $existing_status === 'paid') return 0;
			return $wpdb->update($t['payments'], $data, ['id' => $existing_id]) === false ? 0 : $existing_id;
		}

		$inserted = $wpdb->insert($t['payments'], $data);
		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	protected static function stripe_create_checkout_session($args) {
		$secret_key = trim((string) get_option('vstrb_payment_stripe_secret_key', ''));
		if ($secret_key === '') {
			return ['error' => 'stripe_not_configured'];
		}

		$booking_id = (int) ($args['booking_id'] ?? 0);
		$invoice_number = self::sanitize_scalar_text($args['invoice_number'] ?? '');
		$amount = self::parse_decimal_input($args['amount'] ?? null, null);
		$currency = strtolower(self::sanitize_currency_code($args['currency'] ?? 'EUR'));
		$customer_email = self::sanitize_scalar_email($args['customer_email'] ?? '');
		$success_url = esc_url_raw((string) ($args['success_url'] ?? ''));
		$cancel_url = esc_url_raw((string) ($args['cancel_url'] ?? ''));

		if ($booking_id <= 0 || $amount === null || $amount <= 0 || $success_url === '' || $cancel_url === '') {
			return ['error' => 'invalid_stripe_args'];
		}

		$unit_amount = VSTRB_Stripe_Amounts::to_minor_units($amount, $currency);
		if ($unit_amount <= 0) {
			return ['error' => 'invalid_amount'];
		}

		$body = [
			'mode' => 'payment',
			'success_url' => $success_url,
			'cancel_url' => $cancel_url,
			'line_items[0][quantity]' => 1,
			'line_items[0][price_data][currency]' => $currency,
			'line_items[0][price_data][unit_amount]' => $unit_amount,
			'line_items[0][price_data][product_data][name]' => 'Booking #' . $booking_id,
			'metadata[booking_id]' => (string) $booking_id,
			'metadata[invoice_number]' => $invoice_number,
			'payment_intent_data[metadata][booking_id]' => (string) $booking_id,
			'payment_intent_data[metadata][invoice_number]' => $invoice_number,
		];
		if (!empty($args['save_for_future'])) {
			$body['customer_creation'] = 'always';
			$body['payment_intent_data[setup_future_usage]'] = 'off_session';
		}
		if ($customer_email !== '') {
			$body['customer_email'] = $customer_email;
		}

		$response = wp_remote_post('https://api.stripe.com/v1/checkout/sessions', [
			'timeout' => 20,
			'headers' => [
				'Authorization' => 'Bearer ' . $secret_key,
				'Idempotency-Key' => self::sanitize_scalar_text($args['request_key'] ?? '') ?: wp_generate_uuid4(),
			],
			'body' => $body,
		]);

		if (is_wp_error($response)) {
			return ['error' => 'stripe_request_failed'];
		}
		$code = (int) wp_remote_retrieve_response_code($response);
		$raw_body = wp_remote_retrieve_body($response);
		$parsed = json_decode((string) $raw_body, true);
		if (!is_array($parsed)) {
			$parsed = [];
		}
		if ($code < 200 || $code >= 300) {
			return ['error' => 'stripe_error', 'status' => $code, 'detail' => self::sanitize_scalar_text($parsed['error']['message'] ?? '')];
		}

		return [
			'id' => self::sanitize_scalar_text($parsed['id'] ?? ''),
			'url' => esc_url_raw((string) ($parsed['url'] ?? '')),
			'status' => self::sanitize_scalar_text($parsed['status'] ?? ''),
			'payment_status' => self::sanitize_scalar_text($parsed['payment_status'] ?? ''),
			'payment_method_types' => isset($parsed['payment_method_types']) && is_array($parsed['payment_method_types']) ? $parsed['payment_method_types'] : [],
			'created' => $parsed['created'] ?? null,
		];
	}

	protected static function stripe_payment_gateway_details($session) {
		$session = is_array($session) ? $session : [];
		$method_type = '';
		if (isset($session['payment_method_types']) && is_array($session['payment_method_types'])) {
			$payment_method_types = $session['payment_method_types'];
			$method_type = self::sanitize_scalar_text(reset($payment_method_types));
		}
		return self::sanitize_payment_gateway_details([
			'gateway_status' => $session['status'] ?? '',
			'gateway_payment_status' => $session['payment_status'] ?? ($session['status'] ?? ''),
			'payment_method_type' => $method_type,
			'gateway_created_at' => $session['created'] ?? null,
		]);
	}

	protected static function mollie_api_request($method, $endpoint, $body = null, $request_key = '') {
		$api_key = trim((string) get_option('vstrb_payment_mollie_api_key', ''));
		if ($api_key === '') {
			return ['error' => 'mollie_not_configured'];
		}

		$url = 'https://api.mollie.com/v2/' . ltrim((string) $endpoint, '/');
		$args = [
			'timeout' => 20,
			'headers' => [
				'Authorization' => 'Bearer ' . $api_key,
				'Accept' => 'application/json',
			],
			'method' => strtoupper((string) $method),
		];
		if ($body !== null) {
			$args['headers']['Content-Type'] = 'application/json';
			if ($request_key !== '') $args['headers']['Idempotency-Key'] = $request_key;
			$args['body'] = wp_json_encode($body);
		}

		$response = wp_remote_request($url, $args);
		if (is_wp_error($response)) {
			return ['error' => 'mollie_request_failed'];
		}
		$code = (int) wp_remote_retrieve_response_code($response);
		$raw_body = wp_remote_retrieve_body($response);
		$parsed = json_decode((string) $raw_body, true);
		if (!is_array($parsed)) {
			$parsed = [];
		}
		if ($code < 200 || $code >= 300) {
			return [
				'error' => 'mollie_error',
				'status' => $code,
				'detail' => self::sanitize_scalar_text($parsed['detail'] ?? ($parsed['title'] ?? '')),
			];
		}
		return $parsed;
	}

	protected static function mollie_create_payment($args) {
		$booking_id = (int) ($args['booking_id'] ?? 0);
		$invoice_number = self::sanitize_scalar_text($args['invoice_number'] ?? '');
		$amount = self::parse_decimal_input($args['amount'] ?? null, null);
		$currency = self::sanitize_currency_code($args['currency'] ?? 'EUR');
		$redirect_url = esc_url_raw((string) ($args['redirect_url'] ?? ''));
		$webhook_url = esc_url_raw((string) ($args['webhook_url'] ?? ''));
		$is_recurring = (($args['sequence_type'] ?? '') === 'recurring');

		if ($booking_id <= 0 || $amount === null || $amount <= 0 || (!$is_recurring && $redirect_url === '') || $webhook_url === '') {
			return ['error' => 'invalid_mollie_args'];
		}

		$payment_data = [
			'amount' => [
				'currency' => $currency,
				'value' => number_format((float) $amount, 2, '.', ''),
			],
			'description' => 'Booking #' . $booking_id,
			'webhookUrl' => $webhook_url,
			'metadata' => [
				'booking_id' => (string) $booking_id,
				'invoice_number' => $invoice_number,
				'payment_stage' => self::sanitize_scalar_text($args['payment_stage'] ?? 'initial'),
			],
		];
		if (!$is_recurring) $payment_data['redirectUrl'] = $redirect_url;
		if (!empty($args['customer_id']) && !empty($args['sequence_type'])) {
			$payment_data['customerId'] = self::sanitize_scalar_text($args['customer_id']);
			$payment_data['sequenceType'] = self::sanitize_scalar_text($args['sequence_type']);
			if ($args['sequence_type'] === 'first') $payment_data['method'] = 'creditcard';
		}
		$payment = self::mollie_api_request('POST', 'payments', $payment_data, self::sanitize_scalar_text($args['request_key'] ?? ''));

		if (!empty($payment['error'])) {
			return $payment;
		}
		return [
			'id' => self::sanitize_scalar_text($payment['id'] ?? ''),
			'url' => esc_url_raw((string) ($payment['_links']['checkout']['href'] ?? '')),
			'status' => self::sanitize_scalar_text($payment['status'] ?? ''),
		];
	}

	protected static function mollie_create_customer($name, $email, $booking_id) {
		$customer = self::mollie_api_request('POST', 'customers', [
			'name' => self::sanitize_scalar_text($name),
			'email' => self::sanitize_scalar_email($email),
			'metadata' => ['booking_id' => (string) (int) $booking_id],
		]);
		return empty($customer['error']) ? self::sanitize_scalar_text($customer['id'] ?? '') : '';
	}

	protected static function booking_id_by_invoice_number($invoice_number) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$invoice_number = self::sanitize_scalar_text($invoice_number);
		if ($invoice_number === '') {
			return 0;
		}
		if (!empty($t['invoices'])) {
			$invoice_booking_id = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT booking_id FROM {$t['invoices']} WHERE invoice_number=%s ORDER BY id DESC LIMIT 1",
				$invoice_number
			));
			if ($invoice_booking_id > 0) {
				return $invoice_booking_id;
			}
		}
		return (int) $wpdb->get_var($wpdb->prepare(
			"SELECT booking_id FROM {$t['booking_meta']} WHERE meta_key='invoice_number' AND meta_value=%s ORDER BY id DESC LIMIT 1",
			$invoice_number
		));
	}

	protected static function booking_id_by_payment_reference($reference) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$reference = self::sanitize_scalar_text($reference);
		if ($reference === '') {
			return 0;
		}

		if (!empty($t['payments'])) {
			$payment_booking_id = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT booking_id FROM {$t['payments']} WHERE provider_reference=%s OR gateway_session_id=%s ORDER BY id DESC LIMIT 1",
				$reference,
				$reference
			));
			if ($payment_booking_id > 0) {
				return $payment_booking_id;
			}
		}

		$meta_booking_id = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT booking_id FROM {$t['booking_meta']} WHERE meta_key IN ('payment_reference','invoice_number') AND meta_value=%s ORDER BY id DESC LIMIT 1",
			$reference
		));
		if ($meta_booking_id > 0) {
			return $meta_booking_id;
		}

		return self::booking_id_by_invoice_number($reference);
	}

	protected static function stripe_charge_saved_method($booking_id, $amount, $currency, $customer_id, $payment_method_id) {
		$secret_key = trim((string) get_option('vstrb_payment_stripe_secret_key', ''));
		if ($secret_key === '' || $customer_id === '' || $payment_method_id === '' || $amount <= 0) return ['error' => 'stripe_saved_method_unavailable'];
		$response = wp_remote_post('https://api.stripe.com/v1/payment_intents', [
			'timeout' => 25,
			'headers' => ['Authorization' => 'Bearer ' . $secret_key, 'Idempotency-Key' => 'vstrb-balance-' . (int) $booking_id],
			'body' => [
				'amount' => (string) VSTRB_Stripe_Amounts::to_minor_units($amount, $currency),
				'currency' => strtolower(self::sanitize_currency_code($currency)),
				'customer' => $customer_id,
				'payment_method' => $payment_method_id,
				'off_session' => 'true',
				'confirm' => 'true',
				'description' => 'Reservation #' . (int) $booking_id . ' balance',
				'metadata[booking_id]' => (string) (int) $booking_id,
				'metadata[payment_stage]' => 'balance',
			],
		]);
		if (is_wp_error($response)) return ['error' => 'stripe_request_failed'];
		$parsed = json_decode((string) wp_remote_retrieve_body($response), true);
		$parsed = is_array($parsed) ? $parsed : [];
		$code = (int) wp_remote_retrieve_response_code($response);
		if ($code < 200 || $code >= 300) {
			$failed_intent = (isset($parsed['error']['payment_intent']) && is_array($parsed['error']['payment_intent'])) ? $parsed['error']['payment_intent'] : [];
			return ['error' => 'stripe_error', 'id' => self::sanitize_scalar_text($failed_intent['id'] ?? ''), 'status' => self::sanitize_scalar_text($failed_intent['status'] ?? ''), 'detail' => self::sanitize_scalar_text($parsed['error']['message'] ?? '')];
		}
		return $parsed;
	}

	protected static function stripe_cancel_payment_intent($payment_intent_id) {
		$secret_key = trim((string) get_option('vstrb_payment_stripe_secret_key', ''));
		if ($secret_key === '' || $payment_intent_id === '') return false;
		$response = wp_remote_post('https://api.stripe.com/v1/payment_intents/' . rawurlencode($payment_intent_id) . '/cancel', [
			'timeout' => 20,
			'headers' => ['Authorization' => 'Bearer ' . $secret_key],
		]);
		return !is_wp_error($response) && (int) wp_remote_retrieve_response_code($response) < 300;
	}

	protected static function stripe_payment_intent_details($payment_intent_id) {
		$secret_key = trim((string) get_option('vstrb_payment_stripe_secret_key', ''));
		if ($secret_key === '' || $payment_intent_id === '') return [];
		$response = wp_remote_get('https://api.stripe.com/v1/payment_intents/' . rawurlencode($payment_intent_id), [
			'timeout' => 20,
			'headers' => ['Authorization' => 'Bearer ' . $secret_key],
		]);
		if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 300) return [];
		$details = json_decode((string) wp_remote_retrieve_body($response), true);
		return is_array($details) ? $details : [];
	}

	protected static function mollie_payment_gateway_details($payment) {
		$payment = is_array($payment) ? $payment : [];
		$details = (isset($payment['details']) && is_array($payment['details'])) ? $payment['details'] : [];
		return self::sanitize_payment_gateway_details([
			'gateway_status' => $payment['status'] ?? '',
			'gateway_payment_status' => $payment['status'] ?? '',
			'payment_method_type' => $payment['method'] ?? '',
			'card_brand' => $details['cardLabel'] ?? ($details['cardAudience'] ?? ''),
			'card_last4' => $details['cardNumber'] ?? '',
			'card_country' => $details['cardCountryCode'] ?? '',
			'gateway_created_at' => $payment['createdAt'] ?? null,
			'gateway_paid_at' => $payment['paidAt'] ?? null,
		]);
	}

	/** Online gateways whose receipts are idempotent by provider reference. */
	public static function gateway_providers() {
		return ['stripe', 'mollie', 'paypal'];
	}

	protected static function paypal_payment_gateway_details(array $capture) {
		return self::sanitize_payment_gateway_details([
			'gateway_status' => $capture['status'] ?? '',
			'gateway_payment_status' => $capture['status'] ?? '',
			'payment_method_type' => 'paypal',
			'gateway_created_at' => $capture['created'] ?? null,
			'gateway_paid_at' => $capture['paid'] ?? null,
		]);
	}

	protected static function booking_id_by_gateway_reference($reference) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$reference = self::sanitize_scalar_text($reference);
		if ($reference === '' || empty($t['payments'])) {
			return 0;
		}
		return (int) $wpdb->get_var($wpdb->prepare(
			"SELECT booking_id FROM {$t['payments']} WHERE provider_reference=%s OR gateway_session_id=%s ORDER BY id DESC LIMIT 1",
			$reference,
			$reference
		));
	}
}
