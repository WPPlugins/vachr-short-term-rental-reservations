<?php
/** Minimal PayPal Orders v2 client used by booking payments, webhooks and refunds. */
if (!defined('ABSPATH')) exit;

final class VSTRB_PayPal {
	const TOKEN_TRANSIENT = 'vstrb_paypal_access_token';
	/** Currencies PayPal accepts for REST checkout; zero-decimal ones are listed in NO_DECIMALS. */
	const CURRENCIES = ['AUD', 'BRL', 'CAD', 'CNY', 'CZK', 'DKK', 'EUR', 'HKD', 'HUF', 'ILS', 'JPY', 'MYR', 'MXN', 'TWD', 'NZD', 'NOK', 'PHP', 'PLN', 'GBP', 'SGD', 'SEK', 'CHF', 'THB', 'USD'];
	const NO_DECIMALS = ['HUF', 'JPY', 'TWD'];

	public static function client_id() { return trim((string) get_option('vstrb_payment_paypal_client_id', '')); }
	public static function secret() { return trim((string) get_option('vstrb_payment_paypal_secret', '')); }
	public static function is_configured() { return self::client_id() !== '' && self::secret() !== ''; }
	public static function is_sandbox() { return (int) get_option('vstrb_payment_paypal_sandbox', 0) === 1; }
	public static function base_url() { return self::is_sandbox() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com'; }

	public static function supports_currency($currency) { return in_array(strtoupper((string) $currency), self::CURRENCIES, true); }

	/** PayPal rejects decimals for HUF/JPY/TWD and requires two decimals elsewhere. */
	public static function format_amount($amount, $currency) {
		$decimals = in_array(strtoupper((string) $currency), self::NO_DECIMALS, true) ? 0 : 2;
		return number_format((float) $amount, $decimals, '.', '');
	}

	/** Returns a bearer token, cached until shortly before it expires; '' when authentication fails. */
	public static function access_token() {
		if (!self::is_configured()) return '';
		$cache_key = self::TOKEN_TRANSIENT . '_' . (self::is_sandbox() ? 's' : 'l') . '_' . substr(md5(self::client_id()), 0, 8);
		$cached = get_transient($cache_key);
		if (is_string($cached) && $cached !== '') return $cached;
		$response = wp_remote_post(self::base_url() . '/v1/oauth2/token', [
			'timeout' => 20,
			'headers' => ['Authorization' => 'Basic ' . base64_encode(self::client_id() . ':' . self::secret()), 'Accept' => 'application/json'],
			'body' => ['grant_type' => 'client_credentials'],
		]);
		if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) return '';
		$parsed = json_decode((string) wp_remote_retrieve_body($response), true);
		$token = is_array($parsed) ? (string) ($parsed['access_token'] ?? '') : '';
		if ($token === '') return '';
		$ttl = max(60, (int) ($parsed['expires_in'] ?? 300) - 120);
		set_transient($cache_key, $token, $ttl);
		return $token;
	}

	/** @return array Decoded response, or ['error' => code, 'status' => http, 'detail' => message]. */
	public static function request($method, $endpoint, $body = null, $request_key = '') {
		if (!self::is_configured()) return ['error' => 'paypal_not_configured'];
		$token = self::access_token();
		if ($token === '') return ['error' => 'paypal_auth_failed'];
		$args = [
			'timeout' => 25,
			'method' => strtoupper((string) $method),
			'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
		];
		if ($body !== null) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body'] = wp_json_encode($body);
		}
		if ($request_key !== '') $args['headers']['PayPal-Request-Id'] = substr((string) $request_key, 0, 108);
		$response = wp_remote_request(self::base_url() . '/' . ltrim((string) $endpoint, '/'), $args);
		if (is_wp_error($response)) return ['error' => 'paypal_request_failed'];
		$code = (int) wp_remote_retrieve_response_code($response);
		$parsed = json_decode((string) wp_remote_retrieve_body($response), true);
		$parsed = is_array($parsed) ? $parsed : [];
		if ($code < 200 || $code >= 300) {
			$issue = is_array($parsed['details'][0] ?? null) ? (string) ($parsed['details'][0]['issue'] ?? '') : '';
			return ['error' => 'paypal_error', 'status' => $code, 'issue' => sanitize_text_field($issue), 'detail' => sanitize_text_field((string) ($parsed['message'] ?? ($parsed['error_description'] ?? '')))];
		}
		return $parsed;
	}

	/**
	 * Create an order the guest approves on paypal.com.
	 * @param array $args booking_id, invoice_number, amount, currency, return_url, cancel_url, request_key, email
	 */
	public static function create_order(array $args) {
		$booking_id = (int) ($args['booking_id'] ?? 0);
		$amount = (float) ($args['amount'] ?? 0);
		$currency = strtoupper(sanitize_text_field((string) ($args['currency'] ?? 'EUR')));
		$return_url = esc_url_raw((string) ($args['return_url'] ?? ''));
		$cancel_url = esc_url_raw((string) ($args['cancel_url'] ?? ''));
		if ($booking_id <= 0 || $amount <= 0 || $return_url === '' || $cancel_url === '') return ['error' => 'invalid_paypal_args'];
		if (!self::supports_currency($currency)) return ['error' => 'paypal_currency_unsupported'];
		$experience = ['return_url' => $return_url, 'cancel_url' => $cancel_url, 'user_action' => 'PAY_NOW', 'shipping_preference' => 'NO_SHIPPING'];
		$order = self::request('POST', 'v2/checkout/orders', [
			'intent' => 'CAPTURE',
			'purchase_units' => [[
				'custom_id' => (string) $booking_id,
				// invoice_id is deliberately omitted: PayPal rejects a reused invoice_id, and balance payments share the invoice number.
				'description' => substr('Booking #' . $booking_id . (($args['invoice_number'] ?? '') !== '' ? ' / ' . sanitize_text_field((string) $args['invoice_number']) : ''), 0, 127),
				'amount' => ['currency_code' => $currency, 'value' => self::format_amount($amount, $currency)],
			]],
			'payment_source' => ['paypal' => ['experience_context' => $experience]],
		], sanitize_text_field((string) ($args['request_key'] ?? '')) ?: wp_generate_uuid4());
		if (!empty($order['error'])) return $order;
		$url = '';
		foreach ((array) ($order['links'] ?? []) as $link) {
			if (is_array($link) && in_array($link['rel'] ?? '', ['payer-action', 'approve'], true)) { $url = (string) ($link['href'] ?? ''); break; }
		}
		return ['id' => sanitize_text_field((string) ($order['id'] ?? '')), 'url' => esc_url_raw($url), 'status' => sanitize_key((string) ($order['status'] ?? ''))];
	}

	public static function get_order($order_id) {
		if (!preg_match('/^[A-Za-z0-9\-]{5,64}$/', (string) $order_id)) return ['error' => 'invalid_paypal_order'];
		return self::request('GET', 'v2/checkout/orders/' . rawurlencode((string) $order_id));
	}

	public static function capture_order($order_id) {
		if (!preg_match('/^[A-Za-z0-9\-]{5,64}$/', (string) $order_id)) return ['error' => 'invalid_paypal_order'];
		return self::request('POST', 'v2/checkout/orders/' . rawurlencode((string) $order_id) . '/capture', new stdClass(), 'vstrb-capture-' . $order_id);
	}

	/**
	 * Normalise an order into the first capture and booking identity.
	 * @return array{booking_id:int,order_id:string,capture_id:string,status:string,amount:?string,currency:string,invoice_number:string}|null
	 */
	public static function extract_capture(array $order) {
		$unit = is_array($order['purchase_units'][0] ?? null) ? $order['purchase_units'][0] : [];
		$captures = is_array($unit['payments']['captures'] ?? null) ? $unit['payments']['captures'] : [];
		$capture = is_array($captures[0] ?? null) ? $captures[0] : [];
		if (!$capture) return null;
		return [
			'booking_id' => (int) ($unit['custom_id'] ?? 0),
			'order_id' => sanitize_text_field((string) ($order['id'] ?? '')),
			'capture_id' => sanitize_text_field((string) ($capture['id'] ?? '')),
			'status' => strtoupper(sanitize_text_field((string) ($capture['status'] ?? ''))),
			'amount' => isset($capture['amount']['value']) ? (string) $capture['amount']['value'] : null,
			'currency' => strtoupper(sanitize_text_field((string) ($capture['amount']['currency_code'] ?? ''))),
			'invoice_number' => '',
			'created' => $capture['create_time'] ?? null,
			'paid' => $capture['update_time'] ?? null,
		];
	}

	/** Map a PayPal capture status to the local payment event status. */
	public static function event_status($capture_status) {
		$map = ['COMPLETED' => 'paid', 'PENDING' => 'pending', 'DECLINED' => 'failed', 'FAILED' => 'failed', 'VOIDED' => 'cancelled'];
		return $map[strtoupper((string) $capture_status)] ?? '';
	}
}
