<?php
/** Shared price-offer calculation and invoice helpers. */
if (!defined('ABSPATH')) exit;

/** Transitional shared helpers for the admin adapter and reservation service. */
trait VSTRB_Offer_Support {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter
	protected static function parse_decimal_input($raw, $default = null) {
		if ($raw !== null && !is_scalar($raw)) {
			return $default;
		}
		$val = trim((string) $raw);
		if ($val === '') {
			return $default;
		}
		$val = str_replace(' ', '', $val);
		$val = str_replace(',', '.', $val);
		if (!is_numeric($val)) {
			return $default;
		}
		return (float) $val;
	}

	protected static function sanitize_invoice_prefix($prefix) {
		$prefix = sanitize_text_field((string) $prefix);
		$prefix = preg_replace('/[^A-Za-z0-9_\-\/\.]/', '', $prefix);
		$prefix = trim((string) $prefix);
		if ($prefix === '') {
			return 'INV-';
		}
		return substr($prefix, 0, 32);
	}

	protected static function sanitize_invoice_number_format($format) {
		$format = sanitize_text_field((string) $format);
		$format = preg_replace('/[^A-Za-z0-9_\-\/\.\{\}]/', '', $format);
		$format = trim((string) $format);
		if ($format === '') {
			return '{yyyy}{id}';
		}
		return substr($format, 0, 120);
	}

	protected static function build_booking_invoice_number($booking_id) {
		$prefix = self::sanitize_invoice_prefix((string) get_option('vstrb_invoice_prefix', 'INV-'));
		$format = self::sanitize_invoice_number_format((string) get_option('vstrb_invoice_number_format', '{yyyy}{id}'));
		$id = (int) $booking_id;
		$ts = current_time('timestamp');

		$invoice_no = strtr($format, [
			'{prefix}'    => $prefix,
			'{id}'        => (string) $id,
			'{group_id}'  => (string) $id,
			'{yyyy}'      => date_i18n('Y', $ts),
			'{yy}'        => date_i18n('y', $ts),
			'{mm}'        => date_i18n('m', $ts),
			'{dd}'        => date_i18n('d', $ts),
			'{date}'      => date_i18n('Ymd', $ts),
			'{date_dash}' => date_i18n('Y-m-d', $ts),
		]);
		$invoice_no = trim((string) $invoice_no);

		if ($invoice_no === '') {
			$invoice_no = gmdate('Y') . $id;
		}
		return $invoice_no;
	}

	protected static function booking_meta_upsert($booking_id, $meta_key, $meta_value) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = sanitize_text_field((string) $meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return false;
		}

		$existing_meta = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1",
			$booking_id,
			$meta_key
		));
		if ($existing_meta > 0) {
			return false !== $wpdb->update($t['booking_meta'], ['meta_value' => (string) $meta_value], ['id' => $existing_meta], ['%s'], ['%d']);
		}
		return false !== $wpdb->insert($t['booking_meta'], ['booking_id' => $booking_id, 'meta_key' => $meta_key, 'meta_value' => (string) $meta_value], ['%d', '%s', '%s']);
	}

	public static function booking_meta_value($booking_id, $meta_key, $default = '') {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = sanitize_text_field((string) $meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return (string) $default;
		}
		$value = $wpdb->get_var($wpdb->prepare(
			"SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1",
			$booking_id,
			$meta_key
		));
		return null === $value ? (string) $default : (string) $value;
	}

	protected static function ensure_offer_invoice_number($booking_id, $total, $currency, $payment_amount_due = null) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return '';
		}
		$currency = strtoupper((string) $currency);
		if (!preg_match('/^[A-Z]{3}$/', $currency)) {
			$currency = 'EUR';
		}
		$total = max(0, (float) $total);
		$payment_amount_due = ($payment_amount_due === null) ? $total : max(0, (float) $payment_amount_due);
		$base_currency = self::get_base_currency();
		$invoice_currency = strtoupper((string) self::booking_meta_value($booking_id, 'invoice_currency', ''));
		if (!in_array($invoice_currency, self::get_available_currencies(), true)) {
			$invoice_currency = $base_currency;
		}
		if ($currency !== $invoice_currency) {
			$stored_source = strtoupper(self::booking_meta_value($booking_id, 'invoice_source_currency', ''));
			$stored_target = strtoupper(self::booking_meta_value($booking_id, 'invoice_exchange_target_currency', ''));
			$stored_rate = self::parse_decimal_input(self::booking_meta_value($booking_id, 'invoice_exchange_rate', ''), null);
			$converted_total = null;
			$converted_due = null;
			if ($stored_source === $currency && $stored_target === $invoice_currency && $stored_rate !== null && $stored_rate > 0) {
				$converted_total = round((float) $total * (float) $stored_rate, 2);
				$converted_due = round((float) $payment_amount_due * (float) $stored_rate, 2);
			} else {
				$rates = self::get_currency_rates_map([], $base_currency);
				$converted_total = self::convert_price_by_rate($total, $currency, $invoice_currency, $rates);
				$converted_due = self::convert_price_by_rate($payment_amount_due, $currency, $invoice_currency, $rates);
			}
			if ($converted_total !== null && $converted_due !== null) {
				$total = $converted_total;
				$payment_amount_due = $converted_due;
				$currency = $invoice_currency;
			}
		}
		$invoice_number = self::booking_meta_value($booking_id, 'invoice_number', '');
		if ($invoice_number === '') {
			$invoice_number = self::build_booking_invoice_number($booking_id);
		}
		$invoice_status = self::booking_meta_value($booking_id, 'invoice_status', 'issued');
		$issued_at = self::booking_meta_value($booking_id, 'invoice_issued_at', '') ?: current_time('mysql');
		foreach ([
			'invoice_number' => $invoice_number, 'invoice_status' => $invoice_status,
			'invoice_issued_at' => $issued_at, 'invoice_total' => number_format($total, 2, '.', ''),
			'invoice_currency' => $currency, 'payment_amount_due' => number_format($payment_amount_due, 2, '.', ''),
			'payment_currency' => $currency,
		] as $key => $value) {
			if (!self::booking_meta_upsert($booking_id, $key, $value)) return '';
		}

		if (!empty($t['invoices'])) {
			$invoice_language = self::sanitize_invoice_language((string) self::booking_meta_value($booking_id, 'invoice_language', ''));
			if ($invoice_language === '') {
				$invoice_language = self::sanitize_invoice_language((string) self::booking_meta_value($booking_id, 'customer_locale', ''));
			}
			if ($invoice_language === '') {
				$invoice_language = self::sanitize_invoice_language((string) get_option('vstrb_invoice_language', ''));
			}
			$invoice_id = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT id FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id DESC LIMIT 1",
				$booking_id
			)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$data = [
				'booking_id' => $booking_id,
				'invoice_number' => $invoice_number,
				'status' => $invoice_status,
				'invoice_language' => $invoice_language,
				'total_amount' => number_format($total, 2, '.', ''),
				'currency' => $currency,
				'issued_at' => $issued_at,
			];
			if ($invoice_id > 0) {
				if ($wpdb->update($t['invoices'], $data, ['id' => $invoice_id], ['%d', '%s', '%s', '%s', '%s', '%s', '%s'], ['%d']) === false) return '';
			} else {
				if ($wpdb->insert($t['invoices'], $data, ['%d', '%s', '%s', '%s', '%s', '%s', '%s']) === false) return '';
			}
		}

		return $invoice_number;
	}

	protected static function booking_service_ids($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return [];
		}
		return array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
			"SELECT service_id FROM {$t['booking_services']} WHERE booking_id=%d ORDER BY service_id ASC",
			$booking_id
		)));
	}

	protected static function apply_manual_discount_to_snapshot(array $snapshot, $discount_type, $discount_value) {
		$discount_type = in_array($discount_type, ['none', 'amount', 'percent'], true) ? $discount_type : 'none';
		$discount_value = max(0, (float) $discount_value);
		$subtotal = max(0, (float) ($snapshot['total'] ?? 0));
		$manual_discount = 0.0;

		if ($discount_type === 'amount') {
			$manual_discount = min($subtotal, $discount_value);
		} elseif ($discount_type === 'percent') {
			$manual_discount = min($subtotal, round($subtotal * min(100, $discount_value) / 100, 2));
		}

		$snapshot['manual_discount_type'] = $discount_type;
		$snapshot['manual_discount_value'] = round($discount_value, 2);
		$snapshot['manual_discount_total'] = round($manual_discount, 2);
		$snapshot['total_before_manual_discount'] = round($subtotal, 2);
		$snapshot['total'] = round(max(0, $subtotal - $manual_discount), 2);
		$snapshot['total_with_deposit'] = round((float) $snapshot['total'] + max(0, (float) ($snapshot['refundable_deposit'] ?? 0)), 2);
		if ($manual_discount > 0) {
			if (!isset($snapshot['discount_lines']) || !is_array($snapshot['discount_lines'])) {
				$snapshot['discount_lines'] = [];
			}
			$snapshot['discount_lines'][] = [
				'label' => __('Manual discount', 'vachr-short-term-rental-reservations'),
				'amount' => round($manual_discount, 2),
			];
			$snapshot['discount_total'] = round((float) ($snapshot['discount_total'] ?? 0) + $manual_discount, 2);
		}

		return $snapshot;
	}

	public static function get_available_currencies() {
		$raw = (string) get_option('vstrb_available_currencies', 'EUR');
		$parts = array_map('trim', explode(',', strtoupper($raw)));
		$out = [];
		foreach ($parts as $c) {
			$c = preg_replace('/[^A-Z]/', '', $c);
			if (strlen($c) !== 3) {
				continue;
			}
			if (!in_array($c, $out, true)) {
				$out[] = $c;
			}
		}
		if (!$out) {
			$out = ['EUR'];
		}
		return $out;
	}

	public static function get_base_currency($currencies = []) {
		if (!$currencies) {
			$currencies = self::get_available_currencies();
		}
		$base = strtoupper(trim((string) get_option('vstrb_base_currency', 'EUR')));
		if (!in_array($base, $currencies, true)) {
			$base = (string) $currencies[0];
		}
		return $base;
	}

	protected static function get_currency_rates_map($currencies = [], $base_currency = '') {
		if (!$currencies) {
			$currencies = self::get_available_currencies();
		}
		if ($base_currency === '') {
			$base_currency = self::get_base_currency($currencies);
		}

		$rates = [$base_currency => 1.0];
		$raw = (string) get_option('vstrb_currency_rates', '');
		$pairs = array_map('trim', explode(',', strtoupper($raw)));
		foreach ($pairs as $pair) {
			if ($pair === '' || strpos($pair, '=') === false) {
				continue;
			}
			[$code, $val] = array_map('trim', explode('=', $pair, 2));
			$code = preg_replace('/[^A-Z]/', '', $code);
			if (strlen($code) !== 3) {
				continue;
			}
			$rate = self::parse_decimal_input($val, null);
			if ($rate === null || $rate <= 0) {
				continue;
			}
			$rates[$code] = (float) $rate;
		}

		// Guarantee base is always 1.
		$rates[$base_currency] = 1.0;
		return $rates;
	}

	protected static function convert_price_by_rate($amount, $from_currency, $to_currency, $rates) {
		$amt = self::parse_decimal_input($amount, null);
		$from = strtoupper(trim((string) $from_currency));
		$to = strtoupper(trim((string) $to_currency));
		if ($amt === null || $from === '' || $to === '') {
			return null;
		}
		if ($from === $to) {
			return round((float) $amt, 2);
		}
		$from_rate = isset($rates[$from]) ? (float) $rates[$from] : 0.0;
		$to_rate = isset($rates[$to]) ? (float) $rates[$to] : 0.0;
		if ($from_rate <= 0 || $to_rate <= 0) {
			return null;
		}
		return round((((float) $amt / $from_rate) * $to_rate), 2);
	}

	protected static function normalize_language_code($locale) {
		$locale = strtolower(trim((string) $locale));
		if ($locale === '') {
			return '';
		}
		if (preg_match('/^([a-z]{2})/', $locale, $m)) {
			return $m[1];
		}
		return '';
	}

	protected static function get_default_language_codes() {
		static $codes = null;
		if (is_array($codes)) {
			return $codes;
		}

		$codes = explode(' ', 'cs en sk de pl fr es it nl pt ru uk ja zh');
		return $codes;
	}

	protected static function get_configured_language_codes() {
		$raw = (string) get_option('vstrb_available_languages', '');
		$raw = trim($raw);
		if ($raw === '') {
			return self::get_default_language_codes();
		}

		$parts = array_map('trim', explode(',', strtolower($raw)));
		$codes = [];
		foreach ($parts as $part) {
			$code = self::normalize_language_code($part);
			if ($code === '') {
				continue;
			}
			if (!in_array($code, $codes, true)) {
				$codes[] = $code;
			}
		}

		return $codes ?: self::get_default_language_codes();
	}

	protected static function get_invoice_language_codes() {
		$codes = array_merge(self::get_default_language_codes(), self::get_configured_language_codes());
		$domain = 'vachr-short-term-rental-reservations';
		foreach ((array) glob(VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-*.mo') as $mofile) {
			$base = basename((string) $mofile, '.mo');
			$locale = substr($base, strlen($domain . '-'));
			$code = self::normalize_language_code($locale);
			if ($code !== '') {
				$codes[] = $code;
			}
		}
		$codes = array_values(array_unique(array_filter($codes, static function($code) {
			return is_string($code) && preg_match('/^[a-z]{2}$/', $code);
		})));
		sort($codes, SORT_STRING);
		return $codes;
	}

	protected static function sanitize_invoice_language($language) {
		$language = self::normalize_language_code($language);
		if ($language === '') {
			return '';
		}
		return in_array($language, self::get_invoice_language_codes(), true) ? $language : '';
	}
}
