<?php
/**
 * Shared WordPress-backed booking operations, independent of HTTP and UI.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

/**
 * Public operations accept plain values and return application results. The
 * WordPress REST adapter temporarily inherits protected helpers also used by
 * its remaining payment/guest endpoints, keeping one implementation of each.
 * Persistence, settings, cache, mail and gateways still use WordPress services.
 */
class VSTRB_Booking_Service {
	use VSTRB_Payment_Support;

	// Custom plugin tables require explicit SQL for pricing and atomic day locks.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, PluginCheck.Security.DirectDB.UnescapedDBParameter

	protected static function resolve_locale($slug) {
		$slug = sanitize_text_field((string) $slug);
		$slug = str_replace('-', '_', $slug);
		if ($slug === '') {
			return '';
		}
		if (function_exists('PLL') && PLL()->model) {
			$lang = PLL()->model->get_language($slug);
			if ($lang && !empty($lang->locale)) {
				return $lang->locale;
			}
		}
		if (preg_match('/^[a-z]{2}_[A-Z]{2}$/', $slug)) {
			return $slug;
		}
		$locale_map = [
			'cs' => 'cs_CZ',
			'de' => 'de_DE',
			'en' => 'en_US',
			'es' => 'es_ES',
			'fr' => 'fr_FR',
			'it' => 'it_IT',
			'nl' => 'nl_NL',
			'pl' => 'pl_PL',
			'pt' => 'pt_PT',
			'ru' => 'ru_RU',
			'sk' => 'sk_SK',
			'uk' => 'uk_UA',
			'zh' => 'zh_CN',
		];
		$language = strtolower(substr($slug, 0, 2));
		return $locale_map[$language] ?? $slug;
	}

	/**
	 * The plugin loads its .mo file manually, so switch_to_locale() alone does not
	 * reload it. Accepts full locales (cs_CZ) or bare language slugs (cs).
	 */
	protected static function load_plugin_mo_for_locale($locale) {
		$locale = sanitize_text_field((string) $locale);
		if ($locale === '') return;
		$domain = 'vachr-short-term-rental-reservations';
		$mofile = VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
		if (!is_readable($mofile)) {
			$matches = glob(VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-' . substr($locale, 0, 2) . '*.mo');
			if (!$matches) return;
			$mofile = $matches[0];
		}
		unload_textdomain($domain, true);
		load_textdomain($domain, $mofile);
	}

	protected static function normalize_locale_code($locale) {
		$locale = strtolower(trim((string) $locale));
		return str_replace('-', '_', $locale);
	}

	protected static function normalize_content_language_code($locale) {
		$locale = self::normalize_locale_code($locale);
		if (preg_match('/^([a-z]{2})/', $locale, $m)) {
			return $m[1];
		}
		return '';
	}

	protected static function build_unit_placeholder_values($unit_id, $locale = '', $context = []) {
		$unit_id = (int) $unit_id;
		$lang = self::normalize_content_language_code($locale);
		$supplier_account = VSTRB_Payment_QR::supplier_account_details((string) ($context['payment_currency'] ?? ''), VSTRB_Payment_QR::booking_country((int) ($context['booking_id'] ?? 0)));
		$values = [
			'apartment_id' => (string) $unit_id,
			'apartment_name' => get_the_title($unit_id),
			'unit_id' => (string) $unit_id,
			'unit_name' => get_the_title($unit_id),
			'site_name' => get_bloginfo('name'),
			'checkin_time' => (string) get_post_meta($unit_id, '_vstrb_checkin', true),
			'checkout_time' => (string) get_post_meta($unit_id, '_vstrb_checkout', true),
			'capacity' => (string) get_post_meta($unit_id, '_vstrb_capacity', true),
			'iban' => (string) ($supplier_account['iban'] ?? ''),
			'bank_account' => (string) ($supplier_account['account_number'] ?? ''),
			'account_number' => (string) ($supplier_account['account_number'] ?? ''),
			'account_country' => (string) ($supplier_account['country'] ?? ''),
		];

		foreach ($context as $key => $value) {
			if (is_scalar($value)) {
				$values[strtolower((string) $key)] = (string) $value;
			}
		}
		$values['reservation_id'] = (string) ($values['booking_id'] ?? '');
		$invoice_number = (string) ($values['invoice_number'] ?? '');
		$payment_reference = (string) ($values['payment_reference'] ?? $invoice_number);
		$variable_symbol = preg_replace('/\D+/', '', $payment_reference);
		$values['variable_symbol'] = $variable_symbol !== '' ? substr($variable_symbol, -10) : '';
		$values['payment_reference'] = $payment_reference;
		$values['amount'] = (string) ($values['payment_amount'] ?? $values['payment_amount_due'] ?? '');
		$values['currency'] = (string) ($values['payment_currency'] ?? '');

		$custom = get_post_meta($unit_id, '_vstrb_content_placeholders', true);
		if (is_array($custom)) {
			foreach ($custom as $key => $row) {
				$key = strtolower(trim((string) $key));
				if ($key === '') {
					continue;
				}
				if (is_array($row)) {
					$i18n = isset($row['i18n']) && is_array($row['i18n']) ? $row['i18n'] : [];
					if ($lang !== '' && isset($i18n[$lang]) && trim(wp_strip_all_tags((string) $i18n[$lang])) !== '') {
						$values[$key] = (string) $i18n[$lang];
					} else {
						$values[$key] = (string) ($row['value'] ?? '');
					}
				} else {
					$values[$key] = (string) $row;
				}
			}
		}

		return $values;
	}

	protected static function apply_unit_placeholders($content, $unit_id, $locale = '', $context = []) {
		$content = (string) $content;
		if ($content === '' || strpos($content, '{{') === false) {
			return $content;
		}
		$values = self::build_unit_placeholder_values($unit_id, $locale, $context);
		return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)(?:\|([^}]*))?\s*\}\}/', static function($m) use ($values) {
			$key = strtolower((string) ($m[1] ?? ''));
			if (array_key_exists($key, $values) && $values[$key] !== '') {
				return (string) $values[$key];
			}
			return isset($m[2]) ? (string) $m[2] : '';
		}, $content);
	}

	protected static function resolve_unit_content($unit_id, $field, $locale = '', $context = []) {
		$unit_id = (int) $unit_id;
		if (!VSTRB_DB::unit_exists($unit_id)) {
			return '';
		}
		$lang = self::normalize_content_language_code($locale);
		if ($lang === '') {
			$lang = self::normalize_content_language_code(get_locale());
		}
		$field = in_array($field, ['bank_transfer_instructions'], true) ? $field : 'bank_transfer_instructions';
		$meta_map = [
			'bank_transfer_instructions' => '_vstrb_bank_transfer_instructions_i18n',
		];
		$template_map = [
			'bank_transfer_instructions' => '_vstrb_bank_transfer_instructions_template_id',
		];

		$values = get_post_meta($unit_id, $meta_map[$field], true);
		if (is_array($values)) {
			if ($lang !== '' && !empty($values[$lang])) {
				return self::apply_unit_placeholders((string) $values[$lang], $unit_id, $lang, $context);
			}
			foreach ($values as $value) {
				if (trim(wp_strip_all_tags((string) $value)) !== '') {
					return self::apply_unit_placeholders((string) $value, $unit_id, $lang, $context);
				}
			}
		}

		$template_id = (string) get_post_meta($unit_id, $template_map[$field], true);
		$templates = get_option('vstrb_unit_content_templates', []);
		if ($template_id !== '' && is_array($templates) && isset($templates[$template_id]) && is_array($templates[$template_id])) {
			$template_values = $templates[$template_id][$field] ?? [];
			if (is_array($template_values)) {
				if ($lang !== '' && !empty($template_values[$lang])) {
					return self::apply_unit_placeholders((string) $template_values[$lang], $unit_id, $lang, $context);
				}
				foreach ($template_values as $value) {
					if (trim(wp_strip_all_tags((string) $value)) !== '') {
						return self::apply_unit_placeholders((string) $value, $unit_id, $lang, $context);
					}
				}
			}
		}

		return self::apply_unit_placeholders((string) get_option('vstrb_payment_bank_details', ''), $unit_id, $lang, $context);
	}

	protected static function locale_matches($meta_locale, $requested_locale) {
		$meta = self::normalize_locale_code($meta_locale);
		$req = self::normalize_locale_code($requested_locale);
		if ($meta === '' || $req === '') {
			return false;
		}
		if ($meta === $req) {
			return true;
		}
		return (strpos($meta, $req . '_') === 0 || strpos($req, $meta . '_') === 0);
	}

	protected static function parse_decimal_input($raw, $default = null) {
		if (is_array($raw)) {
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

	protected static function sanitize_scalar_text($value, $default = '') {
		if (is_array($value) || is_object($value)) {
			return (string) $default;
		}
		return sanitize_text_field((string) $value);
	}

	protected static function sanitize_scalar_email($value) {
		if (is_array($value) || is_object($value)) {
			return '';
		}
		$email = sanitize_email((string) $value);
		return is_email($email) ? $email : '';
	}

	protected static function sanitize_child_ages($value, $children) {
		if (!is_array($value)) return [];
		$ages = [];
		foreach (array_slice($value, 0, max(0, (int) $children)) as $age) {
			$age = filter_var($age, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 17]]);
			if ($age === false) return [];
			$ages[] = (int) $age;
		}
		return $ages;
	}

	protected static function sanitize_currency_code($value, $default = 'EUR') {
		$currency = strtoupper(self::sanitize_scalar_text($value, $default));
		if (!preg_match('/^[A-Z]{3}$/', $currency)) {
			return strtoupper((string) $default);
		}
		return $currency;
	}

	protected static function sanitize_card_last4($value) {
		$value = preg_replace('/\D+/', '', (string) $value);
		return substr($value, -4);
	}

	protected static function gateway_datetime_to_mysql($value) {
		if (is_numeric($value)) {
			return gmdate('Y-m-d H:i:s', (int) $value);
		}
		$value = self::sanitize_scalar_text($value);
		if ($value === '') {
			return null;
		}
		$timestamp = strtotime($value);
		return $timestamp ? gmdate('Y-m-d H:i:s', $timestamp) : null;
	}

	protected static function sanitize_payment_gateway_details($details) {
		$details = is_array($details) ? $details : [];
		$out = [
			'gateway_status' => self::sanitize_scalar_text($details['gateway_status'] ?? ''),
			'gateway_payment_status' => self::sanitize_scalar_text($details['gateway_payment_status'] ?? ''),
			'payment_method_type' => self::sanitize_scalar_text($details['payment_method_type'] ?? ''),
			'card_brand' => self::sanitize_scalar_text($details['card_brand'] ?? ''),
			'card_last4' => self::sanitize_card_last4($details['card_last4'] ?? ''),
			'card_country' => strtoupper(self::sanitize_scalar_text($details['card_country'] ?? '')),
			'gateway_created_at' => self::gateway_datetime_to_mysql($details['gateway_created_at'] ?? null),
			'gateway_paid_at' => self::gateway_datetime_to_mysql($details['gateway_paid_at'] ?? null),
		];
		if (!preg_match('/^[A-Z]{2}$/', $out['card_country'])) {
			$out['card_country'] = '';
		}
		return $out;
	}

	protected static function is_valid_ymd($value) {
		if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
			return false;
		}
		$dt = DateTime::createFromFormat('Y-m-d', $value);
		return $dt && $dt->format('Y-m-d') === $value;
	}

	protected static function is_valid_ym($value) {
		if (!is_string($value) || !preg_match('/^\d{4}-\d{2}$/', $value)) {
			return false;
		}
		$dt = DateTime::createFromFormat('Y-m', $value);
		return $dt && $dt->format('Y-m') === $value;
	}

	protected static function sanitize_rate_apply_mode($value) {
		$mode = self::sanitize_scalar_text($value, 'date_range');
		$allowed = ['always', 'date_range', 'months_of_year', 'weekdays', 'annual_dates', 'days_of_year'];
		return in_array($mode, $allowed, true) ? $mode : 'date_range';
	}

	protected static function parse_rate_months_mask($mask) {
		$out = [];
		$mask = self::sanitize_scalar_text($mask, '');
		if ($mask === '') {
			return $out;
		}
		foreach (explode(',', $mask) as $month) {
			$m = (int) trim((string) $month);
			if ($m >= 1 && $m <= 12 && !in_array($m, $out, true)) {
				$out[] = $m;
			}
		}
		sort($out, SORT_NUMERIC);
		return $out;
	}

	protected static function parse_rate_weekdays_mask($mask) {
		$out = [];
		$mask = self::sanitize_scalar_text($mask, '');
		if ($mask === '') {
			return $out;
		}
		foreach (explode(',', $mask) as $weekday) {
			$d = (int) trim((string) $weekday);
			if ($d >= 1 && $d <= 7 && !in_array($d, $out, true)) {
				$out[] = $d;
			}
		}
		sort($out, SORT_NUMERIC);
		return $out;
	}

	protected static function parse_rate_annual_dates_mask($mask) {
		$out = [];
		$mask = self::sanitize_scalar_text($mask, '');
		if ($mask === '') {
			return $out;
		}
		foreach (explode(',', $mask) as $part) {
			$part = trim((string) $part);
			if (preg_match('/^\d{2}-\d{2}$/', $part)) {
				$out[] = ['from' => $part, 'to' => $part];
			} elseif (preg_match('/^(\d{2}-\d{2}):(\d{2}-\d{2})$/', $part, $m)) {
				$out[] = ['from' => $m[1], 'to' => $m[2]];
			}
		}
		return $out;
	}

	protected static function annual_mmdd_matches_range($current, $from, $to) {
		if (!preg_match('/^\d{2}-\d{2}$/', (string) $current) || !preg_match('/^\d{2}-\d{2}$/', (string) $from) || !preg_match('/^\d{2}-\d{2}$/', (string) $to)) {
			return false;
		}
		if ($from <= $to) {
			return ($current >= $from && $current <= $to);
		}
		return ($current >= $from || $current <= $to);
	}

	protected static function day_of_year_matches_range($current_day, $from_day, $to_day) {
		$day = (int) $current_day;
		$from = (int) $from_day;
		$to = (int) $to_day;
		if ($day < 1 || $day > 366 || $from < 1 || $from > 366 || $to < 1 || $to > 366) {
			return false;
		}
		// Wrapped ranges are supported (e.g. 350 -> 20).
		if ($from <= $to) {
			return ($day >= $from && $day <= $to);
		}
		return ($day >= $from || $day <= $to);
	}

	protected static function rate_matches_temporal_scope($day, $rate) {
		$apply_mode = self::sanitize_rate_apply_mode($rate['apply_mode'] ?? 'date_range');
		if ($apply_mode === 'always') {
			return true;
		}
		if ($apply_mode === 'months_of_year') {
			$months = self::parse_rate_months_mask($rate['months_mask'] ?? '');
			if (!$months) {
				return false;
			}
			$month = (int) (new DateTime($day))->format('n');
			return in_array($month, $months, true);
		}
		if ($apply_mode === 'weekdays') {
			$weekdays = self::parse_rate_weekdays_mask($rate['months_mask'] ?? '');
			if (!$weekdays) {
				return false;
			}
			$dow = (int) (new DateTime($day))->format('N');
			return in_array($dow, $weekdays, true);
		}
		if ($apply_mode === 'annual_dates') {
			$patterns = self::parse_rate_annual_dates_mask($rate['months_mask'] ?? '');
			if (!$patterns) {
				return false;
			}
			$md = (new DateTime($day))->format('m-d');
			foreach ($patterns as $pattern) {
				if (self::annual_mmdd_matches_range($md, $pattern['from'], $pattern['to'])) {
					return true;
				}
			}
			return false;
		}
		if ($apply_mode === 'days_of_year') {
			$current_day = (int) (new DateTime($day))->format('z') + 1;
			$from_day = isset($rate['day_of_year_from']) ? (int) $rate['day_of_year_from'] : 0;
			$to_day = isset($rate['day_of_year_to']) ? (int) $rate['day_of_year_to'] : 0;
			return self::day_of_year_matches_range($current_day, $from_day, $to_day);
		}
		$date_from = (string) ($rate['date_from'] ?? '');
		$date_to = (string) ($rate['date_to'] ?? '');
		if ($date_from === '' || $date_to === '') {
			return false;
		}
		return !($day < $date_from || $day > $date_to);
	}

	protected static function sanitize_payment_method($value, $default = 'cash') {
		$method = strtolower(self::sanitize_scalar_text($value, $default));
		$allowed = ['card', 'bank_transfer', 'cash', 'manual'];
		return in_array($method, $allowed, true) ? $method : $default;
	}

	protected static function parse_booking_payment_choice($value) {
		// An empty payment choice means that the booking form has no payment
		// method enabled. It must not silently become cash, because cash was
		// historically treated as already paid below.
		$choice = strtolower(self::sanitize_scalar_text($value, 'manual'));
		$choice = str_replace('-', '_', $choice);
		$out = [
			'method' => 'manual',
			'provider' => 'manual',
		];
		if (in_array($choice, ['card', 'card_stripe', 'stripe'], true)) {
			$out['method'] = 'card';
			$out['provider'] = 'stripe';
		} elseif (in_array($choice, ['card_mollie', 'mollie'], true)) {
			$out['method'] = 'card';
			$out['provider'] = 'mollie';
		} elseif (in_array($choice, ['card_paypal', 'paypal'], true)) {
			$out['method'] = 'card';
			$out['provider'] = 'paypal';
		} elseif ($choice === 'bank_transfer') {
			$out['method'] = 'bank_transfer';
			$out['provider'] = 'bank_transfer';
		} elseif ($choice === 'cash') {
			$out['method'] = 'cash';
			$out['provider'] = 'cash';
		} elseif ($choice === 'manual') {
			$out['method'] = 'manual';
			$out['provider'] = 'manual';
		}
		return $out;
	}

	protected static function sanitize_invoice_prefix($prefix) {
		$prefix = strtoupper((string) $prefix);
		$prefix = preg_replace('/[^A-Z0-9\-_]/', '', $prefix);
		return trim((string) $prefix);
	}

	protected static function sanitize_invoice_number_format($format) {
		$format = (string) $format;
		$format = str_replace(["\r", "\n", "\t"], '', $format);
		$format = preg_replace('/[^A-Za-z0-9\-\_\/\{\}\.\#]/', '', $format);
		$format = trim((string) $format);
		return $format !== '' ? $format : '{yyyy}{id}';
	}

	protected static function build_booking_invoice_number($booking_id) {
		$prefix = self::sanitize_invoice_prefix((string) get_option('vstrb_invoice_prefix', 'INV-'));
		$format = self::sanitize_invoice_number_format((string) get_option('vstrb_invoice_number_format', '{yyyy}{id}'));
		$id = (int) $booking_id;
		$now = current_time('timestamp');

		$invoice_no = strtr($format, [
			'{prefix}' => $prefix,
			'{id}' => (string) $id,
			'{group_id}' => (string) $id,
			'{yyyy}' => date_i18n('Y', $now),
			'{yy}' => date_i18n('y', $now),
			'{mm}' => date_i18n('m', $now),
			'{dd}' => date_i18n('d', $now),
			'{date}' => date_i18n('Ymd', $now),
			'{date_dash}' => date_i18n('Y-m-d', $now),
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
		$meta_key = self::sanitize_scalar_text($meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return false;
		}

		$existing_id = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id ASC LIMIT 1",
			$booking_id,
			$meta_key
		));

		if ($existing_id > 0) {
			return false !== $wpdb->update(
				$t['booking_meta'],
				['meta_value' => (string) $meta_value],
				['id' => $existing_id],
				['%s'],
				['%d']
			);
		}

		return false !== $wpdb->insert(
			$t['booking_meta'],
			[
				'booking_id' => $booking_id,
				'meta_key' => $meta_key,
				'meta_value' => (string) $meta_value,
			],
			['%d', '%s', '%s']
		);
	}

	protected static function mark_booking_as_paid($booking_id, $provider = '', $provider_reference = '', $amount = null, $currency = '', $gateway_details = []) {
		$result = VSTRB_Payment_Service::record_payment($booking_id, [
			'provider' => $provider ?: 'manual', 'reference' => $provider_reference,
			'amount' => $amount, 'currency' => $currency, 'gateway_details' => $gateway_details,
		], new VSTRB_Actor_Context('system:booking-creation', ['payments.record']), ['in_transaction' => true]);
		return $result->is_success() ? (int) ($result->get_data()['payment_id'] ?? 0) : 0;
	}

	protected static function get_currency_rates_map($base_currency = 'EUR') {
		$base = strtoupper(trim((string) $base_currency));
		if ($base === '') {
			$base = 'EUR';
		}

		$rates = [$base => 1.0];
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
		$rates[$base] = 1.0;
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

	protected static function service_price_from_meta_rows($meta_rows, $target_currency, $global_price = 0) {
		$target = strtoupper(trim((string) $target_currency));
		if ($target === '') {
			$target = 'EUR';
		}

		$auto_fx = false;
		$base_currency = strtoupper(trim((string) get_option('vstrb_base_currency', 'EUR')));
		if ($base_currency === '') {
			$base_currency = 'EUR';
		}
		$base_amount = null;
		$target_key = 'price_' . strtolower($target);

		foreach ($meta_rows as $mr) {
			$key = strtolower(trim((string) ($mr['meta_key'] ?? '')));
			$value = $mr['meta_value'] ?? null;

			if ($key === $target_key) {
				$explicit = self::parse_decimal_input($value, null);
				if ($explicit !== null) {
					return (float) $explicit;
				}
			}
			if ($key === 'price_auto_fx') {
				$auto_fx = in_array(strtolower(trim((string) $value)), ['1', 'yes', 'true', 'on'], true);
				continue;
			}
			if ($key === 'price_base_currency') {
				$candidate = strtoupper(trim((string) $value));
				if (strlen($candidate) === 3) {
					$base_currency = $candidate;
				}
				continue;
			}
			if ($key === 'price_base_amount') {
				$base_candidate = self::parse_decimal_input($value, null);
				if ($base_candidate !== null) {
					$base_amount = (float) $base_candidate;
				}
			}
		}

		if (!$auto_fx) {
			return null;
		}

		if ($base_amount === null) {
			$base_key = 'price_' . strtolower($base_currency);
			foreach ($meta_rows as $mr) {
				$key = strtolower(trim((string) ($mr['meta_key'] ?? '')));
				if ($key !== $base_key) {
					continue;
				}
				$base_candidate = self::parse_decimal_input($mr['meta_value'] ?? null, null);
				if ($base_candidate !== null) {
					$base_amount = (float) $base_candidate;
					break;
				}
			}
		}

		if ($base_amount === null) {
			$base_amount = self::parse_decimal_input($global_price, null);
		}

		if ($base_amount === null) {
			return null;
		}

		$rates = self::get_currency_rates_map($base_currency);
		$converted = self::convert_price_by_rate($base_amount, $base_currency, $target, $rates);
		return ($converted !== null) ? (float) $converted : null;
	}

	/** Calendar data for unit_id, month (YYYY-MM), months, currency and discount_code. */
	public static function get_calendar(array $data) {
		global $wpdb;
		$t = VSTRB_DB::tables();

		$unit_id = (int)($data['unit_id'] ?? null);
		$month = self::sanitize_scalar_text(($data['month'] ?? null));
		$months = max(1, min(12, (int)($data['months'] ?? null))); // limit to 1-12 months
		$discount_code = self::sanitize_discount_code(($data['discount_code'] ?? null));
		$guests_for_price = max(1, min(100, (int) ($data['guests'] ?? 1)));
		$child_ages_raw = self::sanitize_scalar_text($data['child_ages'] ?? '');
		$child_ages = $child_ages_raw === '' ? [] : self::sanitize_child_ages(explode(',', $child_ages_raw), $guests_for_price - 1);
		$guests_for_price = self::accommodation_guests_for_price($unit_id, $guests_for_price, ['child_ages' => $child_ages]);

		if (!VSTRB_DB::unit_exists($unit_id)) {
			return new VSTRB_Application_Result(['error'=>'unit_not_found'], 404);
		}
		if (get_post_meta($unit_id, '_vstrb_is_paused', true)) {
			return new VSTRB_Application_Result(['error'=>'unit_paused'], 400);
		}

		if (!self::is_valid_ym($month)) {
			return new VSTRB_Application_Result(['error'=>'invalid_month'], 400);
		}

		$from = $month . '-01';
		$dt = new DateTime($from);
		$dt_end = clone $dt;
		$dt_end->modify('+' . $months . ' months');

		$to = $dt_end->format('Y-m-d');

		// Get occupied days
		$v = wp_cache_get('vstrb_v_' . $unit_id, 'vstrb_calendar');
		if (false === $v) {
			$v = 1;
			wp_cache_set('vstrb_v_' . $unit_id, $v, 'vstrb_calendar', 3600);
		}

		$cache_key = 'vstrb_occupied_' . $v . '_' . md5($unit_id . $from . $to);
		$rows = wp_cache_get($cache_key, 'vstrb_calendar');

		if (false === $rows) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results($wpdb->prepare(
				"SELECT day, booking_id FROM {$t['booking_days']} WHERE unit_id=%d AND day >= %s AND day < %s",
				$unit_id, $from, $to
			), ARRAY_A);
			wp_cache_set($cache_key, $rows, 'vstrb_calendar', 3600);
		}

		$occupied = [];
		foreach ($rows as $r) {
			$occupied[$r['day']] = (int)$r['booking_id'];
		}
		$closed_days = self::get_closed_days($unit_id, $from, $to);
		$closed_lookup = array_fill_keys($closed_days, true);

		// For nicer UI: get booking ranges overlapping this month
		$cache_key_ranges = 'vstrb_ranges_' . $v . '_' . md5($unit_id . $from . $to);
		$ranges = wp_cache_get($cache_key_ranges, 'vstrb_calendar');

		if (false === $ranges) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ranges = $wpdb->get_results($wpdb->prepare(
				"SELECT id, date_from, date_to, status FROM {$t['bookings']}
				 WHERE unit_id=%d AND status IN ('pending','confirmed','blocked')
				 AND NOT (date_to <= %s OR date_from >= %s)",
				$unit_id, $from, $to
			), ARRAY_A);
			wp_cache_set($cache_key_ranges, $ranges, 'vstrb_calendar', 3600);
		}

		$changeover = self::changeover_settings($unit_id);
		$cal_price_mode = $changeover['day'] >= 0 ? 'price' : self::get_calendar_price_mode($unit_id);

		// Modes where per-day prices in calendar cells make no sense (total depends on stay length)
		$price_mode = $cal_price_mode !== 'off'
			? (get_post_meta($unit_id, '_vstrb_price_mode', true) ?: 'per_unit_night')
			: '';
		$per_day_modes = ['per_unit_night', 'per_person_night'];
		$show_day_prices = $cal_price_mode !== 'off' && in_array($price_mode, $per_day_modes, true);

		$day_prices = [];
		$week_prices = [];
		$day_price_kinds = [];
		$min_price = null;
		$week_min_price = null;
		$cal_currency = 'EUR';
		if ($cal_price_mode !== 'off') {
			$cal_currency = self::sanitize_currency_code(($data['currency'] ?? null) ?? 'EUR');
			if ($show_day_prices) {
				// Per-day modes: iterate free days to build cell prices and find minimum
				$dt_iter = new DateTime($from);
				$dt_end_iter = new DateTime($to);
				while ($dt_iter < $dt_end_iter) {
					$day_str = $dt_iter->format('Y-m-d');
					if (!isset($occupied[$day_str]) && empty($closed_lookup[$day_str])) {
						// A day-cell preview has no stay length, so stay-specific rates
						// (for example, a 7-night discount) must not affect its price.
						$info = self::day_price($unit_id, $day_str, $guests_for_price, $cal_currency, false, false, true, $discount_code);
						$info_cal = self::day_price($unit_id, $day_str, $guests_for_price, $cal_currency, true, false, true, $discount_code);
						$diff = round($info_cal['surcharge'] - $info_cal['discount'], 2);
						if (!empty($info['applied_highlight'])) {
							if ($diff < 0) {
								$day_price_kinds[$day_str] = 'disc';
							} elseif ($diff > 0) {
								$day_price_kinds[$day_str] = 'surch';
							}
						}
						if ($cal_price_mode === 'price' && $info['base'] > 0) {
							$day_prices[$day_str] = round($info['base'], 2);
						} elseif ($cal_price_mode === 'diff') {
							if ($diff != 0) {
								$base_for_pct = (float) ($info_cal['original_base'] ?? $info_cal['base'] ?? 0);
								if ($base_for_pct > 0) {
									$day_prices[$day_str] = round(($diff / $base_for_pct) * 100, 1);
								} else {
									$day_prices[$day_str] = $diff;
								}
							}
						}
						if ($info['base'] > 0 && ($min_price === null || $info['base'] < $min_price)) {
							$min_price = $info['base'];
						}
					}
					if ($changeover['day'] >= 0 && (int) $dt_iter->format('w') === $changeover['day'] && !isset($occupied[$day_str]) && empty($closed_lookup[$day_str])) {
						$week_end = (clone $dt_iter)->modify('+7 days')->format('Y-m-d');
						[$week_base] = self::stay_base_price($unit_id, $day_str, $week_end, $guests_for_price, $cal_currency, false, false, '', false, $discount_code);
						$week_prices[$day_str] = round(max(0, $week_base), 2);
						if ($week_prices[$day_str] > 0 && ($week_min_price === null || $week_prices[$day_str] < $week_min_price)) $week_min_price = $week_prices[$day_str];
					}
					$dt_iter->modify('+1 day');
				}
			} else {
				// These modes do not show a separate price in every day cell, but
				// their "from" price still needs the selected guest count and the same
				// occupancy/discount-code rules as a one-night calendar preview.
				$price_info = self::day_price($unit_id, $from, $guests_for_price, $cal_currency, false, false, true, $discount_code);
				if ($price_info['base'] > 0) {
					$min_price = round($price_info['base'], 2);
				}
			}
		}
		if ($changeover['day'] >= 0 && $cal_price_mode === 'price' && !$show_day_prices) {
			$dt_iter = new DateTime($from);
			$dt_end_iter = new DateTime($to);
			while ($dt_iter < $dt_end_iter) {
				$day_str = $dt_iter->format('Y-m-d');
				if ((int) $dt_iter->format('w') === $changeover['day'] && !isset($occupied[$day_str]) && empty($closed_lookup[$day_str])) {
					$week_end = (clone $dt_iter)->modify('+7 days')->format('Y-m-d');
					[$week_base] = self::stay_base_price($unit_id, $day_str, $week_end, $guests_for_price, $cal_currency, false, false, '', false, $discount_code);
					$week_prices[$day_str] = round(max(0, $week_base), 2);
					if ($week_prices[$day_str] > 0 && ($week_min_price === null || $week_prices[$day_str] < $week_min_price)) $week_min_price = $week_prices[$day_str];
				}
				$dt_iter->modify('+1 day');
			}
		}
		if ($changeover['day'] >= 0 && $cal_price_mode === 'price' && $week_min_price !== null) $min_price = $week_min_price;

		$minimum_stays = [];
		if (get_option('vstrb_calendar_minimum_notice', 0)) {
			$minimum_day = new DateTime($from);
			while ($minimum_day < $dt_end) {
				$day = $minimum_day->format('Y-m-d');
				$minimum_stays[$day] = self::minimum_stay_for_date($unit_id, $day);
				$minimum_day->modify('+1 day');
			}
		}

		return new VSTRB_Application_Result([
			'month' => $month,
			'from' => $from,
			'to' => $to,
			'minimumStays' => $minimum_stays,
			'occupiedDays' => array_keys($occupied),
			'closedDays' => $closed_days,
			'ranges' => $ranges,
			'calPriceMode' => $cal_price_mode,
			'dayPrices' => $day_prices,
			'weekPrices' => $week_prices,
			'changeoverDay' => $changeover['day'],
			'minWeeks' => $changeover['min_weeks'],
			'maxWeeks' => $changeover['max_weeks'],
			'dayPriceKinds' => $day_price_kinds,
			'currency' => $cal_currency,
			'priceMode' => $price_mode,
			'minPrice' => $min_price !== null ? round($min_price, 2) : null,
		], 200);
	}

	/**
	 * Return public, machine-readable availability without exposing guest or booking data.
	 * The ranges describe consecutive free nights; the quote endpoint remains authoritative
	 * for a particular arrival/departure date pair and its price.
	 *
	 * @param int $unit_id Accommodation ID.
	 * @param int $days    Snapshot window, clamped to 30-366 days.
	 * @return VSTRB_Application_Result
	 */
	public static function get_availability($unit_id, $days = 180) {
		$unit_id = absint($unit_id);
		if (!VSTRB_DB::unit_exists($unit_id) || get_post_status($unit_id) !== 'publish') {
			return new VSTRB_Application_Result(['error' => 'unit_not_found'], 404);
		}

		$days = max(30, min(366, absint($days ?: 180)));
		return new VSTRB_Application_Result(self::public_availability_data($unit_id, $days), 200);
	}

	/**
	 * Build the public machine-readable availability snapshot used by the REST API.
	 *
	 * @param int $unit_id Accommodation ID.
	 * @param int $days    Number of calendar days to include.
	 * @return array<string, mixed>
	 */
	protected static function public_availability_data($unit_id, $days = 180) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$unit_id = absint($unit_id);
		if (!$unit_id || !VSTRB_DB::unit_exists($unit_id) || get_post_status($unit_id) !== 'publish') {
			return [];
		}
		$days = max(30, min(366, (int) $days));
		$timezone = VSTRB_DB::site_timezone();
		$today = new DateTimeImmutable('today', $timezone);
		$to = $today->modify('+' . $days . ' days');
		$from_date = $today->format('Y-m-d');
		$to_date = $to->format('Y-m-d');
		$is_paused = (bool) get_post_meta($unit_id, '_vstrb_is_paused', true);

		$occupied_lookup = [];
		$availability_known = true;
		if (!$is_paused) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$occupied_days = $wpdb->get_col($wpdb->prepare(
				"SELECT day FROM {$t['booking_days']} WHERE unit_id=%d AND day >= %s AND day < %s",
				$unit_id,
				$from_date,
				$to_date
			));
			$availability_known = is_array($occupied_days);
			$occupied_lookup = array_fill_keys(array_map('strval', $availability_known ? $occupied_days : []), true);
		}

		$closed_lookup = array_fill_keys(self::get_closed_days($unit_id, $from_date, $to_date), true);
		$free_night_ranges = [];
		$range_start = '';
		$range_last = '';
		$free_nights = 0;
		$day = $today;
		while ($day < $to) {
			$iso_date = $day->format('Y-m-d');
			$is_available = !$is_paused && $availability_known && !isset($occupied_lookup[$iso_date]) && !isset($closed_lookup[$iso_date]);
			if ($is_available) {
				if ($range_start === '') {
					$range_start = $iso_date;
				}
				$range_last = $iso_date;
				$free_nights++;
			} elseif ($range_start !== '') {
				$free_night_ranges[] = [
					'first_night' => $range_start,
					'last_night' => $range_last,
					'nights' => (int) (new DateTimeImmutable($range_last, $timezone))->diff(new DateTimeImmutable($range_start, $timezone))->days + 1,
				];
				$range_start = '';
				$range_last = '';
			}
			$day = $day->modify('+1 day');
		}
		if ($range_start !== '') {
			$free_night_ranges[] = [
				'first_night' => $range_start,
				'last_night' => $range_last,
				'nights' => (int) (new DateTimeImmutable($range_last, $timezone))->diff(new DateTimeImmutable($range_start, $timezone))->days + 1,
			];
		}

		$unit = get_post($unit_id);
		$listing_url = '';
		if ($unit) {
			$public_pages = get_posts([
				'post_type' => 'page',
				'post_status' => 'publish',
				'posts_per_page' => 1,
				'fields' => 'ids',
				'meta_key' => '_vstrb_unit_page_id',
				'meta_value' => $unit_id,
				'orderby' => 'modified',
				'order' => 'DESC',
			]);
			if (!empty($public_pages[0])) {
				$listing_url = (string) get_permalink((int) $public_pages[0]);
			}
		}

		$min_nights = max(1, (int) get_post_meta($unit_id, '_vstrb_min_stay', true));
		$max_nights = max(0, (int) get_post_meta($unit_id, '_vstrb_max_stay', true));
		$capacity = max(0, (int) get_post_meta($unit_id, '_vstrb_capacity', true));
		$checked_at = new DateTimeImmutable('now', $timezone);

		return [
			'schema_version' => '1.0',
			'unit' => [
				'id' => $unit_id,
				'name' => $unit ? get_the_title($unit) : '',
				'url' => $listing_url,
				'booking_url' => $listing_url,
				'capacity' => $capacity > 0 ? $capacity : null,
				'minimum_nights' => $min_nights,
				'maximum_nights' => $max_nights > 0 ? $max_nights : null,
			],
			'availability' => [
				'status' => $is_paused ? 'paused' : (!$availability_known ? 'unknown' : ($free_nights > 0 ? 'has_free_nights' : 'no_free_nights_in_window')),
				'checked_at' => $checked_at->format(DateTimeInterface::ATOM),
				'timezone' => $timezone->getName(),
				'from' => $from_date,
				'to_exclusive' => $to_date,
				'free_nights' => $free_nights,
				'free_night_ranges' => $free_night_ranges,
			],
			'endpoints' => [
				'availability' => esc_url_raw(add_query_arg(
					['unit_id' => $unit_id, 'days' => $days],
					rest_url('vstrb/v1/availability')
				)),
				'calendar' => esc_url_raw(add_query_arg(
					['unit_id' => $unit_id, 'month' => $today->format('Y-m'), 'months' => 12],
					rest_url('vstrb/v1/calendar')
				)),
				'quote' => esc_url_raw(rest_url('vstrb/v1/quote')),
				'quote_method' => 'POST',
				'quote_example' => [
					'unit_id' => $unit_id,
					'date_from' => $from_date,
					'date_to' => $today->modify('+' . min($min_nights, $days) . ' days')->format('Y-m-d'),
				'adults' => 1,
				'currency' => 'EUR',
				],
			],
			'note' => 'Free-night ranges describe calendar nights and do not guarantee a specific stay. Send the requested dates to the quote endpoint to verify stay rules, current availability, and price.',
		];
	}

	protected static function date_range_days($date_from, $date_to) {
		$days = [];
		$d1 = new DateTime($date_from);
		$d2 = new DateTime($date_to);
		// nights: [from, to)
		while ($d1 < $d2) {
			$days[] = $d1->format('Y-m-d');
			$d1->modify('+1 day');
		}
		return $days;
	}

	protected static function has_booking_conflict($unit_id, $date_from, $date_to) {
		global $wpdb;
		if (!self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to) || $date_to <= $date_from) {
			return false;
		}
		$t = VSTRB_DB::tables();
		// booking_days stores every reserved night as [date_from, date_to).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var($wpdb->prepare(
			"SELECT 1 FROM {$t['booking_days']} WHERE unit_id = %d AND day >= %s AND day < %s LIMIT 1",
			(int) $unit_id,
			$date_from,
			$date_to
		));
	}

	protected static function mmdd_matches_range($mmdd, $from, $to) {
		if (!preg_match('/^\d{2}-\d{2}$/', (string) $mmdd) || !preg_match('/^\d{2}-\d{2}$/', (string) $from) || !preg_match('/^\d{2}-\d{2}$/', (string) $to)) {
			return false;
		}
		if ($from <= $to) {
			return $mmdd >= $from && $mmdd <= $to;
		}
		return $mmdd >= $from || $mmdd <= $to;
	}

	public static function get_closed_days($unit_id, $date_from, $date_to) {
		$periods = get_post_meta((int) $unit_id, '_vstrb_closed_periods', true);
		if (!is_array($periods) || empty($periods) || !self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to)) {
			return [];
		}

		$closed = [];
		$d1 = new DateTime($date_from);
		$d2 = new DateTime($date_to);
		while ($d1 < $d2) {
			$day = $d1->format('Y-m-d');
			$month = (int) $d1->format('n');
			$mmdd = $d1->format('m-d');

			foreach ($periods as $period) {
				if (!is_array($period)) {
					continue;
				}
				$type = (string) ($period['type'] ?? '');
				if ($type === 'date_range') {
					$from = (string) ($period['from'] ?? '');
					$to = (string) ($period['to'] ?? '');
					if (self::is_valid_ymd($from) && self::is_valid_ymd($to) && $day >= $from && $day <= $to) {
						$closed[$day] = true;
						break;
					}
				} elseif ($type === 'months') {
					$months = isset($period['months']) && is_array($period['months']) ? array_map('intval', $period['months']) : [];
					if (in_array($month, $months, true)) {
						$closed[$day] = true;
						break;
					}
				} elseif ($type === 'days_of_year') {
					$from = (string) ($period['from'] ?? '');
					$to = (string) ($period['to'] ?? '');
					if (self::mmdd_matches_range($mmdd, $from, $to)) {
						$closed[$day] = true;
						break;
					}
				}
			}

			$d1->modify('+1 day');
		}

		return array_keys($closed);
	}

	protected static function has_closed_day($unit_id, $date_from, $date_to) {
		return !empty(self::get_closed_days($unit_id, $date_from, $date_to));
	}

	protected static function has_closed_calendar_date($unit_id, $date_from, $date_to) {
		if (!self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to)) {
			return false;
		}
		$inclusive_to = new DateTime($date_to);
		$inclusive_to->modify('+1 day');
		return self::has_closed_day($unit_id, $date_from, $inclusive_to->format('Y-m-d'));
	}

	protected static function rate_rule_specificity_weight($rate) {
		$rule = (string) ($rate['rule'] ?? '');
		$date_from = (string) ($rate['date_from'] ?? '');
		$date_to = (string) ($rate['date_to'] ?? '');
		$apply_mode = self::sanitize_rate_apply_mode($rate['apply_mode'] ?? 'date_range');
		// Explicit finite date-window overrides (e.g. "Autumn Sep 1-30") should beat broad seasonal windows.
		$has_finite_window = ($apply_mode === 'date_range' && $date_from !== '' && $date_to !== '' && $date_to !== '9999-12-31');
		if ($has_finite_window && in_array($rule, ['per_unit_night', 'per_person_night', 'fixed'], true)) {
			return 15;
		}
		switch ($rule) {
			case 'christmas':
			case 'new_year':
			case 'single_night':
				return 10;
			case 'weekend':
			case 'workday':
			case 'winter':
			case 'summer':
			case 'off_season':
				return 20;
			case 'fixed':
			case 'per_person_night':
			case 'per_unit_night':
			default:
				return 90;
		}
	}

	protected static function decode_rate_label_i18n($raw) {
		if (!is_string($raw) || trim($raw) === '') {
			return [];
		}
		$decoded = json_decode($raw, true);
		if (!is_array($decoded)) {
			return [];
		}
		$out = [];
		foreach ($decoded as $loc => $val) {
			$loc_key = self::sanitize_scalar_text($loc, '');
			$val_txt = VSTRB_Text_Utils::sanitize_plain_text($val);
			if ($loc_key === '' || $val_txt === '') {
				continue;
			}
			$out[$loc_key] = $val_txt;
		}
		return $out;
	}

	protected static function resolve_rate_label_for_locale($rate, $locale, $fallback) {
		$show_name = !empty($rate['show_name_in_breakdown']);
		if (!$show_name) {
			return VSTRB_Text_Utils::sanitize_plain_text($fallback);
		}

		$label_i18n = self::decode_rate_label_i18n((string) ($rate['breakdown_label_i18n'] ?? ''));
		$locale = self::sanitize_scalar_text($locale, '');
		if ($locale !== '' && !empty($label_i18n)) {
			if (isset($label_i18n[$locale]) && $label_i18n[$locale] !== '') {
				return $label_i18n[$locale];
			}
			foreach ($label_i18n as $loc => $value) {
				if (self::locale_matches($loc, $locale) && $value !== '') {
					return $value;
				}
			}
		}

		$name = VSTRB_Text_Utils::sanitize_plain_text($rate['name'] ?? '');
		return $name !== '' ? $name : VSTRB_Text_Utils::sanitize_plain_text($fallback);
	}

	protected static function rates_cache_version() {
		$v = wp_cache_get('vstrb_v_rates', 'vstrb_rates');
		if (false === $v) {
			$v = 1;
			wp_cache_set('vstrb_v_rates', $v, 'vstrb_rates', 3600);
		}
		return (int) $v;
	}

	protected static function rate_matches_rule_for_day($rate, $day, $nights) {
		$dt_obj = new DateTime($day);
		$dow = (int) $dt_obj->format('N');
		$month = (int) $dt_obj->format('n');
		$md = $dt_obj->format('m-d');

		switch ((string) ($rate['rule'] ?? '')) {
			case 'per_person_night':
			case 'per_unit_night':
			case 'fixed':
				return true;
			case 'weekend':
				// $day is the start date of the billed night: Fri->Sat or Sat->Sun only.
				return in_array($dow, [5, 6], true);
			case 'workday':
				return $dow < 5;
			case 'christmas':
				return in_array($md, ['12-24', '12-25', '12-26'], true);
			case 'new_year':
				return $md === '12-31';
			case 'winter':
				return in_array($month, [12, 1, 2, 3], true);
			case 'summer':
				return in_array($month, [7, 8], true);
			case 'off_season':
				return in_array($month, [4, 5, 6, 9, 10, 11], true);
			case 'single_night':
				return (int) $nights === 1;
		}

		return false;
	}

	protected static function rate_unit_override_slot($rate) {
		$operation = (string) ($rate['operation'] ?? 'replace');
		$rule = (string) ($rate['rule'] ?? '');
		$stay_ops = ['discount_amount_stay', 'discount_percent_stay', 'surcharge_amount_stay', 'surcharge_percent_stay'];

		if ($operation === 'replace') {
			return 'replace|' . $rule;
		}
		if (in_array($operation, $stay_ops, true)) {
			return 'stay_adjust|' . $operation . '|' . $rule;
		}
		return 'day_adjust|' . $operation . '|' . $rule;
	}

	/**
	 * Base price with the per-apartment extra-guest fee added on top of the occupancy-discounted price.
	 * Same return shape as base_price_before_occupancy(). The fee is skipped for calendar-difference
	 * previews, which only compare rate rules.
	 */
	protected static function base_price($unit_id, $date_from, $date_to, $guests, $currency = 'EUR', $cal_only = false, $ignore_min_nights = false, $locale = '', $calendar_preview = false, $discount_code = '') {
		$result = self::base_price_with_occupancy_discount($unit_id, $date_from, $date_to, $guests, $currency, $cal_only, $ignore_min_nights, $locale, $calendar_preview, $discount_code);
		if ($cal_only) {
			return $result;
		}

		// Guests arriving here already exclude children under the free-accommodation age limit.
		$included = max(0, (int) get_post_meta($unit_id, '_vstrb_included_guests', true));
		$fee = get_post_meta($unit_id, '_vstrb_extra_guest_fee_' . $currency, true);
		if ($fee === '' && $currency !== 'EUR') $fee = get_post_meta($unit_id, '_vstrb_extra_guest_fee_EUR', true);
		$fee = max(0, (float) $fee);
		$extra_guests = max(0, (int) $guests - $included);
		[$sum, $nights] = $result;
		if ($included <= 0 || $fee <= 0 || $extra_guests <= 0 || $nights <= 0) {
			return $result;
		}

		$charge = round($extra_guests * $fee * $nights, 2);
		$result[0] = $sum + $charge;
		$result[3] = (float) $result[3] + $charge;
		$result[7] = is_array($result[7]) ? $result[7] : [];
		$result[7][] = [
			'label' => sprintf(
				/* translators: %d: number of guests above the number included in the price */
				_n('Extra guest (%d)', 'Extra guests (%d)', $extra_guests, 'vachr-short-term-rental-reservations'),
				$extra_guests
			),
			'amount' => $charge,
		];
		return $result;
	}

	/**
	 * Base price with the per-apartment "fewer guests than capacity" discount applied.
	 * Same return shape as base_price_before_occupancy().
	 */
	protected static function base_price_with_occupancy_discount($unit_id, $date_from, $date_to, $guests, $currency = 'EUR', $cal_only = false, $ignore_min_nights = false, $locale = '', $calendar_preview = false, $discount_code = '') {
		$result = self::base_price_before_occupancy($unit_id, $date_from, $date_to, $guests, $currency, $cal_only, $ignore_min_nights, $locale, $calendar_preview, $discount_code);

		$type = (string) get_post_meta($unit_id, '_vstrb_occupancy_discount_type', true);
		$mode = get_post_meta($unit_id, '_vstrb_price_mode', true) ?: 'per_unit_night';
		// Per-person price modes already scale with the number of guests.
		if (!in_array($type, ['amount', 'percent'], true) || in_array($mode, ['per_person_night', 'per_person'], true)) {
			return $result;
		}
		$capacity = max(0, (int) get_post_meta($unit_id, '_vstrb_capacity', true));
		$guests = max(1, (int) $guests);
		$missing = $capacity - $guests;
		[$sum, $nights] = $result;
		if ($missing <= 0 || $sum <= 0 || $nights <= 0) {
			return $result;
		}

		// Tier for this exact guest count; no tier means no discount.
		$tiers = get_post_meta($unit_id, '_vstrb_occupancy_discount_tiers', true);
		$tier = is_array($tiers) && isset($tiers[$guests]) && is_array($tiers[$guests]) ? $tiers[$guests] : [];
		if ($type === 'percent') {
			$percent = min(100, max(0, (float) ($tier['percent'] ?? 0)));
			$discount = $sum * $percent / 100;
		} else {
			$amount = $tier['amount'][$currency] ?? ($currency !== 'EUR' ? ($tier['amount']['EUR'] ?? 0) : 0);
			$discount = max(0, (float) $amount) * $nights;
		}
		$discount = min($sum, $discount);
		if ($discount <= 0) {
			return $result;
		}

		$result[0] = $sum - $discount;
		$result[2] = (float) $result[2] + $discount;
		$result[6] = is_array($result[6]) ? $result[6] : [];
		$result[6][] = [
			'label' => sprintf(
				/* translators: %d: number of unoccupied places */
				_n('Discount for %d unoccupied place', 'Discount for %d unoccupied places', $missing, 'vachr-short-term-rental-reservations'),
				$missing
			),
			'amount' => round($discount, 2),
		];
		if (($result[5]['kind'] ?? 'none') === 'none') {
			$result[5]['kind'] = $type === 'percent' ? 'percent' : 'amount';
		}
		return $result;
	}

	/** Price an enabled whole-week stay as the sum of its individual seven-night prices. */
	protected static function stay_base_price($unit_id, $date_from, $date_to, $guests, $currency = 'EUR', $cal_only = false, $ignore_min_nights = false, $locale = '', $calendar_preview = false, $discount_code = '') {
		if (self::changeover_settings($unit_id)['day'] < 0) {
			return self::base_price($unit_id, $date_from, $date_to, $guests, $currency, $cal_only, $ignore_min_nights, $locale, $calendar_preview, $discount_code);
		}
		$totals = [0.0, 0, 0.0, 0.0, [], ['kind' => 'none', 'amount_nights' => 0, 'amount_stays' => 0, 'percent_nights' => 0, 'percent_stays' => 0], [], [], ['valid' => false, 'code' => '', 'percent' => 0, 'amount' => 0, 'error' => '']];
		$start = new DateTime($date_from);
		$end = new DateTime($date_to);
		$cursor = clone $start;
		while ($cursor < $end) {
			$segment_end = (clone $cursor)->modify('+7 days');
			if ($segment_end > $end) $segment_end = clone $end;
			$part = self::base_price($unit_id, $cursor->format('Y-m-d'), $segment_end->format('Y-m-d'), $guests, $currency, $cal_only, $ignore_min_nights, $locale, $calendar_preview, $discount_code);
			$totals[0] += (float) ($part[0] ?? 0);
			$totals[1] += (int) ($part[1] ?? 0);
			$totals[2] += (float) ($part[2] ?? 0);
			$totals[3] += (float) ($part[3] ?? 0);
			if (empty($totals[4]) && !empty($part[4])) $totals[4] = $part[4];
			$breakdown = is_array($part[5] ?? null) ? $part[5] : [];
			foreach (['amount_nights', 'amount_stays', 'percent_nights', 'percent_stays'] as $key) $totals[5][$key] += (int) ($breakdown[$key] ?? 0);
			$kind = (string) ($breakdown['kind'] ?? 'none');
			if ($kind !== 'none') $totals[5]['kind'] = $totals[5]['kind'] === 'none' || $totals[5]['kind'] === $kind ? $kind : 'mixed';
			$totals[6] = array_merge($totals[6], is_array($part[6] ?? null) ? $part[6] : []);
			$totals[7] = array_merge($totals[7], is_array($part[7] ?? null) ? $part[7] : []);
			$code_result = is_array($part[8] ?? null) ? $part[8] : [];
			if (!empty($code_result['valid'])) {
				$totals[8]['valid'] = true;
				$totals[8]['code'] = (string) ($code_result['code'] ?? $totals[8]['code']);
				$totals[8]['percent'] = (float) ($code_result['percent'] ?? $totals[8]['percent']);
				$totals[8]['amount'] += (float) ($code_result['amount'] ?? 0);
			} elseif (!empty($code_result['error'])) {
				$totals[8]['error'] = (string) $code_result['error'];
			}
			$cursor = $segment_end;
		}
		return $totals;
	}

	/** Count chargeable guests for accommodation while preserving full guest counts for capacity and services. */
	public static function accommodation_guests_for_price($unit_id, $guests, $guest_profile = []) {
		$guests = max(1, (int) $guests);
		$stored_age_limit = get_post_meta((int) $unit_id, '_vstrb_free_accommodation_child_age', true);
		$free_age_limit = $stored_age_limit === '' ? 18 : min(18, max(0, (int) $stored_age_limit));
		if ($free_age_limit >= 18 || !is_array($guest_profile)) {
			return $guests;
		}

		$child_ages = self::sanitize_child_ages($guest_profile['child_ages'] ?? [], $guests - 1);
		$free_children = 0;
		foreach ($child_ages as $age) {
			if ($age <= $free_age_limit) $free_children++;
		}
		return max(1, $guests - $free_children);
	}

	protected static function base_price_before_occupancy($unit_id, $date_from, $date_to, $guests, $currency = 'EUR', $cal_only = false, $ignore_min_nights = false, $locale = '', $calendar_preview = false, $discount_code = '') {
		// MVP pricing:
		// - base mode from post meta
		// - optional seasonal override via vstrb_rates
		//   (higher minimum stay threshold always wins, then lower priority number)
		$mode = get_post_meta($unit_id, '_vstrb_price_mode', true) ?: 'per_unit_night';

		$get_meta = function($key) use ($unit_id, $currency) {
			$val = get_post_meta($unit_id, $key . '_' . $currency, true);
			if ($val === '' && $currency !== 'EUR') $val = get_post_meta($unit_id, $key . '_EUR', true);
			if ($val === '') $val = get_post_meta($unit_id, $key, true);
			return (float)$val;
		};

		$pppn = $get_meta('_vstrb_price_per_person_night');
		$pun  = $get_meta('_vstrb_price_per_unit_night');
		$per_stay = $get_meta('_vstrb_price_per_stay');
		$per_person = $get_meta('_vstrb_price_per_person');

		$nights = max(0, (new DateTime($date_to))->diff(new DateTime($date_from))->days);
		if ($nights <= 0) return self::base_price_result_with_discount_code($unit_id, 0, 0, $discount_code, [], $date_from, $date_to);

		$base = 0;
		switch ($mode) {
			case 'per_person_night':
				$base = $pppn * $guests * $nights;
				break;
			case 'per_unit_night':
				$base = $pun * $nights;
				break;
			case 'per_stay':
				$base = $per_stay;
				break;
			case 'per_person':
				$base = $per_person * $guests;
				break;
			default:
				$base = $pun * $nights; // fallback to per_unit_night
		}

		// Rates override: sum per-night based on matching rates (simple: pick best rate per day)
		global $wpdb;
		$t = VSTRB_DB::tables();

		$days = self::date_range_days($date_from, $date_to);
		if (!$days) return self::base_price_result_with_discount_code($unit_id, $base, $nights, $discount_code, [], $date_from, $date_to);

		$cache_v = self::rates_cache_version();
		$cache_key = 'vstrb_rates_' . $cache_v . '_' . md5($unit_id . $currency . $date_from . $date_to);
		$rates = wp_cache_get($cache_key, 'vstrb_rates');

		if (false === $rates) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rates = $wpdb->get_results($wpdb->prepare(
				"SELECT * FROM {$t['rates']}
				 WHERE unit_id IN (0, %d) AND currency=%s AND is_active=1 AND NOT (date_to < %s OR date_from > %s)
				 ORDER BY COALESCE(min_nights, 0) DESC, priority ASC, id ASC",
				$unit_id, $currency, $date_from, $date_to
			), ARRAY_A);
			wp_cache_set($cache_key, $rates, 'vstrb_rates', 3600);
		}

		if (!$rates) return self::base_price_result_with_discount_code($unit_id, $base, $nights, $discount_code, [], $date_from, $date_to);

		$cal_ops = ['discount_percent', 'discount_amount', 'surcharge_percent', 'surcharge_amount'];
		$stay_ops = ['discount_amount_stay', 'discount_percent_stay', 'surcharge_amount_stay', 'surcharge_percent_stay'];
		$eligible_rates = [];
		foreach ($rates as $r) {
			$rate_min_nights = isset($r['min_nights']) ? (int)$r['min_nights'] : 0;
			if (!$ignore_min_nights && $rate_min_nights > 0 && $nights < $rate_min_nights) {
				continue;
			}
			if ($calendar_preview && in_array($r['operation'] ?? '', $stay_ops, true)) {
				continue;
			}
			if ($cal_only) {
				if (!in_array($r['operation'] ?? '', $cal_ops, true)) continue;
				if ($rate_min_nights > 0) continue;
			}
			$eligible_rates[] = $r;
		}

		if (!$eligible_rates) return self::base_price_result_with_discount_code($unit_id, $base, $nights, $discount_code, [], $date_from, $date_to);
		usort($eligible_rates, static function ($a, $b) use ($ignore_min_nights) {
			$aw = self::rate_rule_specificity_weight($a);
			$bw = self::rate_rule_specificity_weight($b);
			if ($aw !== $bw) return $aw <=> $bw;

			if (!$ignore_min_nights) {
				$amin = isset($a['min_nights']) ? (int)$a['min_nights'] : 0;
				$bmin = isset($b['min_nights']) ? (int)$b['min_nights'] : 0;
				if ($amin !== $bmin) return $bmin <=> $amin;
			}

			$aprio = isset($a['priority']) ? (int)$a['priority'] : 100;
			$bprio = isset($b['priority']) ? (int)$b['priority'] : 100;
			if ($aprio !== $bprio) return $aprio <=> $bprio;

			$aid = isset($a['id']) ? (int)$a['id'] : 0;
			$bid = isset($b['id']) ? (int)$b['id'] : 0;
			return $aid <=> $bid;
		});

		$sum = 0.0;
		$total_discount = 0.0;
		$total_surcharge = 0.0;
		$discount_amount_nights = 0;
		$discount_amount_stays = 0;
		$discount_percent_nights = 0;
		$discount_percent_stays = 0;
		$stay_adjust_rates = [];
		$first_day_applied_meta = ['highlight' => false];
		$discount_lines = [];
		$surcharge_lines = [];
		$adjustment_ops = ['discount_percent', 'discount_amount', 'discount_amount_stay', 'discount_percent_stay', 'surcharge_percent', 'surcharge_amount', 'surcharge_amount_stay', 'surcharge_percent_stay'];
		$add_adjustment_line = static function (&$bucket, $rate, $amount, $fallback_label) use ($locale) {
			$amount = (float) $amount;
			if ($amount <= 0 || !is_array($rate)) {
				return;
			}
			$rate_id = (int) ($rate['id'] ?? 0);
			$key = $rate_id > 0 ? (string) $rate_id : md5(wp_json_encode($rate));
			if (!isset($bucket[$key])) {
				$bucket[$key] = [
					'label' => self::resolve_rate_label_for_locale($rate, $locale, $fallback_label),
					'amount' => 0.0,
				];
			}
			$bucket[$key]['amount'] += $amount;
		};

		foreach ($days as $day) {
			$day_base = 0.0;
			switch ($mode) {
				case 'per_person_night':
					$day_base = $pppn * $guests;
					break;
				case 'per_unit_night':
					$day_base = $pun;
					break;
				case 'per_stay':
				case 'per_person':
					$day_base = 0;
					break;
				default:
					$day_base = $pun;
			}

			$matched_replace = null;
			$matched_adjust_day = null;
			$day_rates = [];
			$unit_specific_slots = [];

			foreach ($eligible_rates as $r) {
				if (!self::rate_matches_temporal_scope($day, $r)) continue;
				if (!self::rate_matches_rule_for_day($r, $day, $nights)) continue;

				$day_rates[] = $r;
				if ((int) ($r['unit_id'] ?? 0) === (int) $unit_id) {
					$unit_specific_slots[self::rate_unit_override_slot($r)] = true;
				}
			}

			if (!empty($unit_specific_slots)) {
				$day_rates = array_values(array_filter($day_rates, static function ($rate) use ($unit_id, $unit_specific_slots) {
					if ((int) ($rate['unit_id'] ?? 0) === (int) $unit_id) {
						return true;
					}
					return empty($unit_specific_slots[self::rate_unit_override_slot($rate)]);
				}));
			}

			foreach ($day_rates as $r) {
				$r_op = (string) ($r['operation'] ?? 'replace');
				$is_stay_adjust = in_array($r_op, ['discount_amount_stay', 'discount_percent_stay', 'surcharge_amount_stay', 'surcharge_percent_stay'], true);
				if ($r_op === 'replace' && $matched_replace === null) {
					$matched_replace = $r;
				} elseif (in_array($r_op, $adjustment_ops, true)) {
					if ($is_stay_adjust) {
						$stay_rate_id = (int) ($r['id'] ?? 0);
						$stay_key = $stay_rate_id > 0 ? (string) $stay_rate_id : md5(wp_json_encode($r));
						if (!isset($stay_adjust_rates[$stay_key])) {
							$stay_adjust_rates[$stay_key] = $r;
						}
					} elseif (!$is_stay_adjust && $matched_adjust_day === null) {
						$matched_adjust_day = $r;
					}
				}
				if ($matched_replace !== null && $matched_adjust_day !== null) {
					break;
				}
			}

			$day_total = $day_base;
			if ($matched_replace !== null) {
				$r_price = (float) ($matched_replace['price'] ?? 0);
				switch ((string) ($matched_replace['rule'] ?? '')) {
					case 'per_person_night':
						$day_total = $r_price * $guests;
						break;
					case 'per_unit_night':
					case 'weekend':
					case 'workday':
					case 'christmas':
					case 'new_year':
					case 'winter':
					case 'summer':
					case 'off_season':
					case 'single_night':
					case 'fixed':
					default:
						$day_total = $r_price;
						break;
				}
			}

			$meta_rate = $matched_replace;
			if ($matched_adjust_day !== null) {
				$meta_rate = $matched_adjust_day;
				$r_price = (float) ($matched_adjust_day['price'] ?? 0);
				$r_op = (string) ($matched_adjust_day['operation'] ?? '');
				$base_for_adj = $day_total;

				if ($r_op === 'discount_percent') {
					$discount_amount = $base_for_adj * ($r_price / 100);
					$day_total = max(0, $base_for_adj - $discount_amount);
					$total_discount += $discount_amount;
					$add_adjustment_line($discount_lines, $matched_adjust_day, $discount_amount, 'Discount');
					if ($discount_amount > 0) {
						$discount_percent_nights++;
					}
				} elseif ($r_op === 'discount_amount') {
					$day_total = max(0, $base_for_adj - $r_price);
					$applied_discount_amount = ($base_for_adj - $day_total);
					$total_discount += $applied_discount_amount;
					$add_adjustment_line($discount_lines, $matched_adjust_day, $applied_discount_amount, 'Discount');
					if ($applied_discount_amount > 0) {
						$discount_amount_nights++;
					}
				} elseif ($r_op === 'surcharge_percent') {
					$surcharge_amount = $base_for_adj * ($r_price / 100);
					$day_total = $base_for_adj + $surcharge_amount;
					$total_surcharge += $surcharge_amount;
					$add_adjustment_line($surcharge_lines, $matched_adjust_day, $surcharge_amount, 'Surcharge');
				} elseif ($r_op === 'surcharge_amount') {
					$day_total = $base_for_adj + $r_price;
					$total_surcharge += $r_price;
					$add_adjustment_line($surcharge_lines, $matched_adjust_day, max(0, $r_price), 'Surcharge');
				}
			}

			$sum += $day_total;
			if (!isset($first_day_applied_meta['operation']) && $meta_rate !== null) {
				$first_day_applied_meta = [
					'operation' => (string) ($meta_rate['operation'] ?? 'replace'),
					'rule' => (string) ($meta_rate['rule'] ?? ''),
					'highlight' => !empty($meta_rate['highlight_in_calendar']),
				];
			}
		}

		$discount_code_result = self::discount_code_result($unit_id, $discount_code, $sum, $date_from, $date_to);
		if (!empty($discount_code_result['valid'])) {
			$discount_code_amount = (float) ($discount_code_result['amount'] ?? 0);
			$sum = max(0, $sum - $discount_code_amount);
			$total_discount += $discount_code_amount;
			if ($discount_code_amount > 0) {
				$discount_lines[] = [
					'label' => sprintf(__('Discount code (%s)', 'vachr-short-term-rental-reservations'), (string) ($discount_code_result['code'] ?? '')),
					'amount' => $discount_code_amount,
				];
			}
		}

		// For per_stay and per_person modes, if rates were applied...
		// Logic is tricky because these modes aren't per-night.
		// But our discount logic allows per-night discounts.
		// If a discount was applied to the "Base Daily Price", we implicitly converted the booking to daily calculation.
		// Ideally, if any rate is applied, we trust $sum.

		if (!empty($stay_adjust_rates)) {
			foreach ($stay_adjust_rates as $stay_adjust_rate) {
				$stay_op = (string) ($stay_adjust_rate['operation'] ?? '');
				$stay_price = (float) ($stay_adjust_rate['price'] ?? 0);
				if ($stay_op === 'discount_amount_stay') {
					$applied_discount = min($sum, max(0, $stay_price));
					$sum = max(0, $sum - $stay_price);
					$total_discount += $applied_discount;
					$add_adjustment_line($discount_lines, $stay_adjust_rate, $applied_discount, 'Discount');
					if ($applied_discount > 0) {
						$discount_amount_stays = 1;
					}
				} elseif ($stay_op === 'discount_percent_stay') {
					$discount_pct = max(0, $stay_price);
					$discount_amount = $sum * ($discount_pct / 100);
					$discount_amount = min($sum, $discount_amount);
					$sum = max(0, $sum - $discount_amount);
					$total_discount += $discount_amount;
					$add_adjustment_line($discount_lines, $stay_adjust_rate, $discount_amount, 'Discount');
					if ($discount_amount > 0) {
						$discount_percent_stays = 1;
					}
				} elseif ($stay_op === 'surcharge_amount_stay') {
					$sum += max(0, $stay_price);
					$total_surcharge += max(0, $stay_price);
					$add_adjustment_line($surcharge_lines, $stay_adjust_rate, max(0, $stay_price), 'Surcharge');
				} elseif ($stay_op === 'surcharge_percent_stay') {
					$surcharge_pct = max(0, $stay_price);
					$surcharge_amount = $sum * ($surcharge_pct / 100);
					$sum += $surcharge_amount;
					$total_surcharge += $surcharge_amount;
					$add_adjustment_line($surcharge_lines, $stay_adjust_rate, $surcharge_amount, 'Surcharge');
				}
			}
		}

		$discount_kind = 'none';
		if ($discount_amount_stays > 0) {
			$discount_kind = 'amount_stay';
		} elseif ($discount_percent_stays > 0) {
			$discount_kind = 'percent_stay';
		} elseif ($discount_amount_nights > 0 && $discount_percent_nights > 0) {
			$discount_kind = 'mixed';
		} elseif ($discount_amount_nights > 0) {
			$discount_kind = 'amount';
		} elseif ($discount_percent_nights > 0) {
			$discount_kind = 'percent';
		}
		if ($discount_kind === 'none' && !empty($discount_code_result['valid']) && (float) ($discount_code_result['amount'] ?? 0) > 0) {
			$discount_kind = 'percent';
		}

		$discount_breakdown = [
			'kind' => $discount_kind,
			'amount_nights' => $discount_amount_nights,
			'amount_stays' => $discount_amount_stays,
			'percent_nights' => $discount_percent_nights,
			'percent_stays' => $discount_percent_stays,
		];

		$discount_lines = array_values(array_map(static function ($line) {
			return [
				'label' => self::sanitize_scalar_text($line['label'] ?? 'Discount', 'Discount'),
				'amount' => round((float) ($line['amount'] ?? 0), 2),
			];
		}, $discount_lines));
		$surcharge_lines = array_values(array_map(static function ($line) {
			return [
				'label' => self::sanitize_scalar_text($line['label'] ?? 'Surcharge', 'Surcharge'),
				'amount' => round((float) ($line['amount'] ?? 0), 2),
			];
		}, $surcharge_lines));

		return [$sum, $nights, $total_discount, $total_surcharge, $first_day_applied_meta, $discount_breakdown, $discount_lines, $surcharge_lines, $discount_code_result];
	}

	protected static function get_calendar_price_mode($unit_id) {
		$unit_val = get_post_meta($unit_id, '_vstrb_cal_price_mode', true);
		if ($unit_val && in_array($unit_val, ['off', 'price', 'diff'], true)) {
			return $unit_val;
		}
		$global = (string) get_option('vstrb_cal_price_mode', 'price');
		return in_array($global, ['off', 'price', 'diff'], true) ? $global : 'price';
	}

	/** Return whole-week turnover settings for an apartment. Weekday uses PHP's 0=Sun through 6=Sat convention. */
	protected static function changeover_settings($unit_id) {
		$day = get_post_meta($unit_id, '_vstrb_changeover_day', true);
		$day = ($day === '' || $day === null) ? -1 : (int) $day;
		if ($day < 0 || $day > 6) $day = -1;
		$min_weeks = max(1, (int) get_post_meta($unit_id, '_vstrb_min_weeks', true));
		$max_weeks = max(0, (int) get_post_meta($unit_id, '_vstrb_max_weeks', true));
		return ['day' => $day, 'min_weeks' => $min_weeks, 'max_weeks' => $max_weeks];
	}

	/** Return the minimum stay for an arrival date, using a matching date rule over the unit default. */
	public static function minimum_stay_for_date($unit_id, $date_from) {
		$minimum = max(0, (int) get_post_meta((int) $unit_id, '_vstrb_min_stay', true));
		$rules = get_post_meta((int) $unit_id, '_vstrb_min_stay_rules', true);
		if (!is_array($rules)) {
			return $minimum;
		}
		foreach ($rules as $rule) {
			if (!is_array($rule)) {
				continue;
			}
			$from = self::sanitize_scalar_text($rule['date_from'] ?? '');
			$to = self::sanitize_scalar_text($rule['date_to'] ?? '');
			$nights = max(0, (int) ($rule['min_nights'] ?? 0));
			if ($nights > 0 && self::is_valid_ymd($from) && self::is_valid_ymd($to) && $from <= $to && $date_from >= $from && $date_from <= $to) {
				return $nights;
			}
		}
		return $minimum;
	}

	/** Validate whole-week stays when an apartment has a configured change-over day. */
	protected static function validate_changeover_stay($unit_id, $date_from, $date_to, $nights) {
		$settings = self::changeover_settings($unit_id);
		if ($settings['day'] < 0) return null;
		$from_day = (int) (new DateTime($date_from))->format('w');
		$to_day = (int) (new DateTime($date_to))->format('w');
		if ($from_day !== $settings['day'] || $to_day !== $settings['day']) {
			return ['error' => 'changeover_day_violation', 'day' => $settings['day']];
		}
		if ($nights % 7 !== 0) return ['error' => 'full_week_violation'];
		$weeks = (int) ($nights / 7);
		if ($weeks < $settings['min_weeks']) return ['error' => 'min_weeks_violation', 'limit' => $settings['min_weeks']];
		if ($settings['max_weeks'] > 0 && $weeks > $settings['max_weeks']) return ['error' => 'max_weeks_violation', 'limit' => $settings['max_weeks']];
		return null;
	}

	protected static function day_price($unit_id, $day, $guests, $currency, $cal_only = false, $ignore_min_nights = false, $calendar_preview = false, $discount_code = '') {
		$date_to = (new DateTime($day))->modify('+1 day')->format('Y-m-d');
		[$sum, , $disc, $surch, $meta, , , , $discount_result] = self::base_price($unit_id, $day, $date_to, $guests, $currency, $cal_only, $ignore_min_nights, '', $calendar_preview, $discount_code);
		$calendar_original_base = max(0, $sum + $disc - $surch);
		return [
			'price' => max(0, $sum),
			'base' => max(0, $sum),
			'original_base' => $calendar_original_base,
			'discount' => $disc,
			'surcharge' => $surch,
			'applied_highlight' => !empty($meta['highlight']),
		];
	}

	protected static function services_price($unit_id, $services_selected, $date_from, $date_to, $guests, $currency = 'EUR', $locale = '', $guest_profile = null, $accommodation_total = null) {
		global $wpdb;
		$t = VSTRB_DB::tables();

		$service_ids = array_values(array_filter(array_map('intval', $services_selected)));
		$selected_where = 'us.is_optional=0';
		if ($service_ids) {
			$placeholders = implode(',', array_fill(0, count($service_ids), '%%d'));
			$selected_where = "(s.id IN ($placeholders) OR us.is_optional=0)";
		}

		$sql = sprintf(
			"SELECT s.id, s.name, s.price as global_price,
					COALESCE(us.pricing_type, s.pricing_type) AS pricing_type,
					us.price_override,
					us.currency
			 FROM %s s
			 INNER JOIN %s us ON us.service_id=s.id
			 WHERE us.unit_id=%%d AND {$selected_where} AND s.is_active=1
			 ORDER BY s.sort_order ASC, s.name ASC, (us.currency = %%s) DESC, (us.currency = 'EUR') DESC",
			$t['services'],
			$t['unit_services']
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results($wpdb->prepare(
			$sql, // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			...array_merge(array($unit_id), array_values($service_ids), array($currency))
		), ARRAY_A);

		$service_meta_map = [];
		if (!empty($rows)) {
			$meta_service_ids = [];
			foreach ($rows as $row_item) {
				$sid = (int) ($row_item['id'] ?? 0);
				if ($sid > 0 && !in_array($sid, $meta_service_ids, true)) {
					$meta_service_ids[] = $sid;
				}
			}
			if (!empty($meta_service_ids)) {
				$meta_ids_placeholders = implode(', ', array_fill(0, count($meta_service_ids), '%d'));
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$meta_rows = $wpdb->get_results(
					$wpdb->prepare(
						// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders are in $meta_ids_placeholders variable
						"SELECT service_id, meta_key, meta_value, locale FROM {$t['service_meta']} WHERE service_id IN ({$meta_ids_placeholders})",
						...$meta_service_ids
					),
					ARRAY_A
				);
				foreach ($meta_rows as $mr) {
					$sid = (int) ($mr['service_id'] ?? 0);
					if (!isset($service_meta_map[$sid])) {
						$service_meta_map[$sid] = [];
					}
					$service_meta_map[$sid][] = $mr;
				}
			}
		}

		$nights = max(0, (new DateTime($date_to))->diff(new DateTime($date_from))->days);

		$switched = false;
		if ($locale && $locale !== substr(get_locale(), 0, 2)) {
			$resolved_locale = self::resolve_locale($locale);
			switch_to_locale($resolved_locale);
			self::load_plugin_mo_for_locale($resolved_locale);
			$switched = true;
		}

		$sum = 0.0;
		$line = [];
		$seen = [];
		$guest_rules = self::guest_discount_rules($unit_id);
		foreach ($rows as $r) {
			if (isset($seen[$r['id']])) continue;
			$seen[$r['id']] = true;
			$meta_rows = $service_meta_map[(int) $r['id']] ?? [];

			if ($r['currency'] === $currency && !is_null($r['price_override'])) {
				$p = (float)$r['price_override'];
			} else {
				$resolved_price = self::service_price_from_meta_rows($meta_rows, $currency, $r['global_price']);
				$p = !is_null($resolved_price) ? (float) $resolved_price : (float) $r['global_price'];
			}
			$percent_tax = $r['pricing_type'] === 'percent_person_night' ? self::percent_night_tax_config($meta_rows, $currency, $unit_id, (int) $r['id']) : null;
			if ($percent_tax && $nights > 0 && $guests > 0 && $accommodation_total !== null) {
				$child_ages = is_array($guest_profile) ? (array) ($guest_profile['child_ages'] ?? []) : [];
				$children = max(0, min((int) $guests - 1, count($child_ages)));
				$taxed_persons = $percent_tax['adults_only'] ? (int) $guests - $children : (int) $guests;
				$per_person_night = self::percent_night_tax_amount((float) $accommodation_total / $nights, (int) $guests, $percent_tax);
				$tax_qty = $taxed_persons * $nights;
				$tax_total = round($per_person_night * $tax_qty, 2);
				$sum += $tax_total;
				$line[] = [
					'id' => (int) $r['id'],
					'name' => self::service_display_name($r, $meta_rows, $locale),
					'unit_price' => $per_person_night,
					'qty' => $tax_qty,
					'full_qty' => $tax_qty,
					'details' => [],
					'total' => $tax_total
				];
				continue;
			}
			if ($r['pricing_type'] === 'percent_stay') {
				// Fixed percentage of the accommodation price (e.g. US occupancy/sales tax), independent of guest count.
				$stay_percent = 0.0;
				foreach ($meta_rows as $mr) {
					if (!empty($mr['locale'])) continue;
					if (strtolower(trim((string) ($mr['meta_key'] ?? ''))) === 'tax_percent_of_stay') {
						$stay_percent = max(0.0, (float) str_replace(',', '.', (string) $mr['meta_value']));
					}
				}
				if ($stay_percent <= 0) $stay_percent = max(0.0, (float) $p); // No percentage set: the service price field is used as the percentage.
				$stay_total = $accommodation_total !== null ? round(max(0.0, (float) $accommodation_total) * $stay_percent / 100, 2) : 0.0;
				$sum += $stay_total;
				$line[] = [
					'id' => (int) $r['id'],
					'name' => self::service_display_name($r, $meta_rows, $locale),
					'unit_price' => $stay_total,
					'qty' => 1,
					'full_qty' => 1,
					'details' => [],
					'total' => $stay_total
				];
				continue;
			}
			$qty = 1.0;
			switch ($r['pricing_type']) {
				case 'free': $p = 0; break;
				case 'per_stay': $qty = 1; break;
				case 'per_night': $qty = $nights; break;
				case 'per_person': $qty = $guests; break;
				case 'per_person_night': $qty = $guests * $nights; break;
			}
			$full_qty = $qty;
			$details = [];
			if ($guest_rules && in_array($r['pricing_type'], ['per_person', 'per_person_night'], true)) {
				$groups = self::guest_discount_groups($guest_rules, (int) $r['id'], $guests, $guest_profile);
				if (array_filter($groups, static function ($group) { return $group['percent'] > 0; })) {
					$multiplier = $r['pricing_type'] === 'per_person_night' ? $nights : 1;
					$qty = 0.0;
					foreach ($groups as $group) {
						$group_qty = $group['persons'] * $multiplier;
						$qty += $group_qty * (1 - $group['percent'] / 100);
						$details[] = [
							'label' => $group['label'],
							'persons' => $group['persons'],
							'percent' => $group['percent'],
							'qty' => $group_qty,
							'unit_price' => $p,
							'total' => round($p * $group_qty * (1 - $group['percent'] / 100), 2),
						];
					}
					$qty = round($qty, 4);
				}
			}
			$item_total = $p * $qty;
			$sum += $item_total;

			$line[] = [
				'id' => (int)$r['id'],
				'name' => self::service_display_name($r, $meta_rows, $locale),
				'unit_price' => $p,
				'qty' => $qty,
				'full_qty' => $full_qty,
				'details' => $details,
				'total' => $item_total
			];
		}
		if ($switched) {
			restore_current_locale();
			self::load_plugin_mo_for_locale(function_exists('determine_locale') ? determine_locale() : get_locale());
		}
		return [$sum, $line];
	}

	protected static function service_display_name(array $service, array $meta_rows, $locale) {
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- service name is user-defined data stored in DB, not a static string literal
		$display_name = VSTRB_Text_Utils::sanitize_plain_text(__($service['name'], 'vachr-short-term-rental-reservations'));
		if (!$locale) return $display_name;

		$translated_local = null;
		$translated_global = null;
		foreach ($meta_rows as $mr) {
			$mk = strtolower(trim((string) ($mr['meta_key'] ?? '')));
			if (!in_array($mk, ['label', 'name'], true)) continue;
			$ml = (string) ($mr['locale'] ?? '');
			if (self::locale_matches($ml, $locale) && $translated_local === null) {
				$translated_local = (string) $mr['meta_value'];
			} elseif (self::normalize_locale_code($ml) === '' && $translated_global === null) {
				$translated_global = (string) $mr['meta_value'];
			}
		}
		if ($translated_local !== null) return VSTRB_Text_Utils::sanitize_plain_text($translated_local);
		if ($translated_global !== null) return VSTRB_Text_Utils::sanitize_plain_text($translated_global);
		return $display_name;
	}

	/**
	 * Settings of a "percent_person_night" service (e.g. the French tourist tax for unclassified rentals).
	 * Stored in service meta: tax_percent_of_night, tax_cap_per_person_night[_cur], tax_surcharge_percent, tax_adults_only.
	 * Missing values fall back to the French rule: 4.5 %, cap 1.80, +10 %, adults only.
	 */
	public static function percent_night_tax_config(array $meta_rows, $currency, $unit_id = 0, $service_id = 0) {
		$global = [];
		foreach ($meta_rows as $mr) {
			if (!empty($mr['locale'])) continue;
			$key = strtolower(trim((string) ($mr['meta_key'] ?? '')));
			if (strpos($key, 'tax_') === 0) $global[$key] = trim((string) $mr['meta_value']);
		}
		// Apartment-specific formula (set in the apartment wizard) overrides the service-level values.
		$unit_tax = $unit_id ? get_post_meta((int) $unit_id, '_vstrb_service_tax', true) : [];
		$unit_tax = is_array($unit_tax) && isset($unit_tax[$service_id]) && is_array($unit_tax[$service_id]) ? $unit_tax[$service_id] : [];
		if (($unit_tax['percent'] ?? '') !== '') $global['tax_percent_of_night'] = (string) $unit_tax['percent'];
		if (($unit_tax['surcharge'] ?? '') !== '') $global['tax_surcharge_percent'] = (string) $unit_tax['surcharge'];
		if (isset($unit_tax['adults_only'])) $global['tax_adults_only'] = (string) $unit_tax['adults_only'];
		$unit_cap = $unit_tax['cap'][strtoupper((string) $currency)] ?? '';
		if ($unit_cap !== '') $global['tax_cap_per_person_night_' . strtolower((string) $currency)] = (string) $unit_cap;
		$num = static function ($value, $default) {
			return ($value === null || $value === '') ? $default : max(0.0, (float) str_replace(',', '.', $value));
		};
		$cap_raw = $global['tax_cap_per_person_night_' . strtolower((string) $currency)] ?? ($global['tax_cap_per_person_night'] ?? null);
		return [
			'percent' => $num($global['tax_percent_of_night'] ?? null, 4.5),
			'cap' => $num($cap_raw, 1.8),
			'surcharge_percent' => $num($global['tax_surcharge_percent'] ?? null, 10.0),
			'adults_only' => ($global['tax_adults_only'] ?? '1') !== '0',
		];
	}

	/**
	 * Tax per taxed person and night: percent of (nightly price / all guests), capped, then increased by the surcharge.
	 * Example: 55 / 2 x 4.5 % = 1.24, + 10 % = 1.36.
	 */
	public static function percent_night_tax_amount($nightly_price, $guests, array $config) {
		if ($guests < 1 || $nightly_price <= 0) return 0.0;
		$amount = round($nightly_price / $guests * $config['percent'] / 100, 2);
		if ($config['cap'] !== null) $amount = min($amount, $config['cap']);
		return round($amount * (1 + $config['surcharge_percent'] / 100), 2);
	}

	/**
	 * Per-apartment discounts for children (by age) and disabled guests.
	 * Each rule: type age|disabled, age_from, age_to, percent, service_ids (empty = every per-person service).
	 */
	public static function guest_discount_rules($unit_id) {
		$stored = get_post_meta((int) $unit_id, '_vstrb_guest_discount_rules', true);
		if (!is_array($stored)) return [];
		$rules = [];
		foreach ($stored as $row) {
			if (!is_array($row)) continue;
			$type = ($row['type'] ?? '') === 'disabled' ? 'disabled' : 'age';
			$percent = min(100, max(0, (float) ($row['percent'] ?? 0)));
			if ($percent <= 0) continue;
			$rules[] = [
				'type' => $type,
				'age_from' => max(0, (int) ($row['age_from'] ?? 0)),
				'age_to' => min(17, max(0, (int) ($row['age_to'] ?? 17))),
				'percent' => $percent,
				'service_ids' => array_values(array_filter(array_map('intval', (array) ($row['service_ids'] ?? [])))),
			];
		}
		return $rules;
	}

	/**
	 * Groups guests by the discount that applies to them for one service.
	 *
	 * @return array[] Each group: label, persons, percent.
	 */
	protected static function guest_discount_groups(array $rules, $service_id, $guests, $profile) {
		$profile = is_array($profile) ? $profile : [];
		$children = max(0, min((int) $guests - 1, count((array) ($profile['child_ages'] ?? []))));
		$ages = array_values(array_map('intval', array_slice((array) ($profile['child_ages'] ?? []), 0, $children)));
		$adults = max(0, (int) $guests - $children);
		$disabled = max(0, min((int) $guests, (int) ($profile['disabled'] ?? 0)));

		$people = [];
		for ($i = 0; $i < $adults; $i++) $people[] = ['age' => null, 'disabled' => false];
		foreach ($ages as $age) $people[] = ['age' => $age, 'disabled' => false];
		for ($i = 0; $i < $disabled && $i < count($people); $i++) $people[$i]['disabled'] = true;
		// Guests without a stored breakdown (e.g. older reservations) keep the full price.
		for ($i = count($people); $i < (int) $guests; $i++) $people[] = ['age' => null, 'disabled' => false];

		$groups = [];
		foreach ($people as $person) {
			$percent = 0.0;
			$label = $person['age'] === null ? __('Adults', 'vachr-short-term-rental-reservations') : __('Children', 'vachr-short-term-rental-reservations');
			foreach ($rules as $rule) {
				if ($rule['service_ids'] && !in_array((int) $service_id, $rule['service_ids'], true)) continue;
				if ($rule['type'] === 'disabled') {
					if (!$person['disabled']) continue;
					$rule_label = __('Disabled guests', 'vachr-short-term-rental-reservations');
				} elseif ($person['age'] === null || $person['age'] < $rule['age_from'] || $person['age'] > $rule['age_to']) {
					continue;
				} else {
					/* translators: 1: minimum age, 2: maximum age */
					$rule_label = sprintf(__('Children %1$d–%2$d years', 'vachr-short-term-rental-reservations'), $rule['age_from'], $rule['age_to']);
				}
				if ($rule['percent'] > $percent) {
					$percent = $rule['percent'];
					$label = $rule_label;
				}
			}
			$key = $label . '|' . $percent;
			if (!isset($groups[$key])) $groups[$key] = ['label' => $label, 'persons' => 0, 'percent' => $percent];
			$groups[$key]['persons']++;
		}
		return array_values($groups);
	}

	protected static function sanitize_discount_code($value) {
		$value = strtoupper(trim(self::sanitize_scalar_text($value)));
		return substr(preg_replace('/[^A-Z0-9_-]/', '', $value), 0, 64);
	}

	protected static function configured_discount_codes($unit_id) {
		$stored = get_post_meta((int) $unit_id, '_vstrb_discount_codes', true);
		$rows = is_array($stored) ? $stored : [];
		$codes = [];
		foreach ($rows as $row) {
			if (!is_array($row)) {
				continue;
			}
			$code = self::sanitize_discount_code($row['code'] ?? '');
			$percent = min(100, max(0, (float) ($row['percent'] ?? 0)));
			$valid_from = self::sanitize_scalar_text($row['valid_from'] ?? '');
			$valid_to = self::sanitize_scalar_text($row['valid_to'] ?? '');
			$stay_arrivals = isset($row['stay_arrivals']) && is_array($row['stay_arrivals']) ? array_values(array_filter(array_map([self::class, 'sanitize_scalar_text'], $row['stay_arrivals']))) : [];
			$stay_nights = max(0, (int) ($row['stay_nights'] ?? 0));
			if ($code === '' || $percent <= 0) {
				continue;
			}
			$codes[$code] = [
				'code' => $code,
				'percent' => $percent,
				'valid_from' => $valid_from,
				'valid_to' => $valid_to,
				'stay_arrivals' => $stay_arrivals,
				'stay_nights' => $stay_nights,
			];
		}

		// Keep installations using the original single-code fields working.
		if (empty($codes)) {
			$legacy_code = self::sanitize_discount_code(get_post_meta($unit_id, '_vstrb_discount_code', true));
			$legacy_percent = min(100, max(0, (float) get_post_meta($unit_id, '_vstrb_discount_code_percent', true)));
			if ($legacy_code !== '' && $legacy_percent > 0) {
				$codes[$legacy_code] = [
					'code' => $legacy_code,
					'percent' => $legacy_percent,
					'valid_from' => self::sanitize_scalar_text(get_post_meta($unit_id, '_vstrb_discount_code_valid_from', true)),
					'valid_to' => self::sanitize_scalar_text(get_post_meta($unit_id, '_vstrb_discount_code_valid_to', true)),
					'stay_arrivals' => [],
					'stay_nights' => 0,
				];
			}
		}
		return array_values($codes);
	}

	protected static function discount_code_result($unit_id, $provided_code, $accommodation_total, $date_from = '', $date_to = '') {
		$provided_code = self::sanitize_discount_code($provided_code);
		$result = [
			'valid' => false,
			'code' => '',
			'percent' => 0,
			'amount' => 0.0,
			'error' => '',
		];

		if ($provided_code === '') {
			return $result;
		}
		$configured = null;
		foreach (self::configured_discount_codes($unit_id) as $row) {
			if (hash_equals($row['code'], $provided_code)) {
				$configured = $row;
				break;
			}
		}
		if (!$configured) {
			$result['error'] = 'invalid_discount_code';
			return $result;
		}
		$percent = (float) $configured['percent'];
		$valid_from = (string) $configured['valid_from'];
		$valid_to = (string) $configured['valid_to'];
		$result['percent'] = $percent;
		if (($valid_from !== '' && !self::is_valid_ymd($valid_from)) || ($valid_to !== '' && !self::is_valid_ymd($valid_to)) || ($valid_from !== '' && $valid_to !== '' && $valid_from > $valid_to)) {
			$result['error'] = 'expired_discount_code';
			return $result;
		}
		$today = current_time('Y-m-d');
		if (($valid_from !== '' && $today < $valid_from) || ($valid_to !== '' && $today > $valid_to)) {
			$result['error'] = 'expired_discount_code';
			return $result;
		}
		$stay_arrivals = isset($configured['stay_arrivals']) && is_array($configured['stay_arrivals']) ? $configured['stay_arrivals'] : [];
		$stay_nights = max(0, (int) ($configured['stay_nights'] ?? 0));
		if ($stay_arrivals || $stay_nights > 0) {
			$date_from = self::sanitize_scalar_text($date_from);
			$date_to = self::sanitize_scalar_text($date_to);
			$actual_nights = self::is_valid_ymd($date_from) && self::is_valid_ymd($date_to) && $date_to > $date_from
				? (int) (new DateTime($date_to))->diff(new DateTime($date_from))->days
				: 0;
			if (($stay_arrivals && !in_array($date_from, $stay_arrivals, true)) || ($stay_nights > 0 && $actual_nights !== $stay_nights)) {
				$result['error'] = 'discount_code_stay_not_eligible';
				return $result;
			}
		}

		$accommodation_total = max(0, (float) $accommodation_total);
		$result['valid'] = true;
		$result['code'] = $configured['code'];
		$result['amount'] = round(min($accommodation_total, $accommodation_total * ($percent / 100)), 2);
		return $result;
	}

	protected static function base_price_result_with_discount_code($unit_id, $amount, $nights, $discount_code, $meta = [], $date_from = '', $date_to = '') {
		$amount = max(0, (float) $amount);
		$discount_result = self::discount_code_result($unit_id, $discount_code, $amount, $date_from, $date_to);
		$discount_amount = !empty($discount_result['valid']) ? (float) ($discount_result['amount'] ?? 0) : 0.0;
		$sum = max(0, $amount - $discount_amount);
		$discount_lines = [];
		if ($discount_amount > 0) {
			$discount_lines[] = [
				'label' => sprintf(__('Discount code (%s)', 'vachr-short-term-rental-reservations'), (string) ($discount_result['code'] ?? '')),
				'amount' => round($discount_amount, 2),
			];
		}
		$meta = is_array($meta) ? $meta : ['highlight' => false];
		if (!array_key_exists('highlight', $meta)) {
			$meta['highlight'] = false;
		}
		return [
			$sum,
			(int) $nights,
			$discount_amount,
			0,
			$meta,
			[
				'kind' => $discount_amount > 0 ? 'percent' : 'none',
				'amount_nights' => 0,
				'amount_stays' => 0,
				'percent_nights' => 0,
				'percent_stays' => 0,
			],
			$discount_lines,
			[],
			$discount_result,
		];
	}

	/**
	 * Price components for existing/admin reservations, without availability or
	 * capacity/stay-limit checks. Use calculate_quote() for a new booking offer.
	 *
	 * @return array|null Price breakdown, or null for invalid unit/dates.
	 */
	public static function calculate_price_snapshot($unit_id, $date_from, $date_to, $guests, $currency = 'EUR', $services = [], $locale = '', $discount_code = '', $guest_profile = null) {
		$unit_id = (int) $unit_id;
		$date_from = self::sanitize_scalar_text($date_from);
		$date_to = self::sanitize_scalar_text($date_to);
		$guests = max(1, (int) $guests);
		$currency = self::sanitize_currency_code($currency);
		$locale = self::sanitize_scalar_text($locale);
		$services = is_array($services) ? $services : [];
		$guest_profile = is_array($guest_profile) ? $guest_profile : [];
		$accommodation_guests = self::accommodation_guests_for_price($unit_id, $guests, $guest_profile);

		if (!VSTRB_DB::unit_exists($unit_id) || !self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to) || strtotime($date_to) <= strtotime($date_from)) {
			return null;
		}

		$get_meta = function($key) use ($unit_id, $currency) {
			$val = get_post_meta($unit_id, $key . '_' . $currency, true);
			if ($val === '' && $currency !== 'EUR') {
				$val = get_post_meta($unit_id, $key . '_EUR', true);
			}
			if ($val === '') {
				$val = get_post_meta($unit_id, $key, true);
			}
			return (float) $val;
		};

		[$base, $nights, $discount_total, $surcharge_total, , $discount_breakdown, $discount_lines, $surcharge_lines, $discount_result] = self::base_price($unit_id, $date_from, $date_to, $accommodation_guests, $currency, false, false, $locale, false, $discount_code);
		$display_base = max(0, $base + $discount_total - $surcharge_total);
		[$svc_sum, $svc_lines] = self::services_price($unit_id, $services, $date_from, $date_to, $guests, $currency, $locale, $guest_profile, $base);
		$total = round($base + $svc_sum, 2);
		$refundable_deposit = max(0, $get_meta('_vstrb_refundable_deposit'));
		$total_with_deposit = round($total + $refundable_deposit, 2);
		$discount_breakdown = is_array($discount_breakdown) ? $discount_breakdown : [];

		return [
			'nights' => $nights,
			'base' => round($display_base, 2),
			'discount_total' => round($discount_total, 2),
			'discount_kind' => (string) ($discount_breakdown['kind'] ?? 'none'),
			'discount_amount_nights' => (int) ($discount_breakdown['amount_nights'] ?? 0),
			'discount_amount_stays' => (int) ($discount_breakdown['amount_stays'] ?? 0),
			'discount_percent_nights' => (int) ($discount_breakdown['percent_nights'] ?? 0),
			'discount_percent_stays' => (int) ($discount_breakdown['percent_stays'] ?? 0),
			'discount_lines' => is_array($discount_lines) ? $discount_lines : [],
			'discount_code' => $discount_result['valid'] ? $discount_result['code'] : '',
			'discount_code_valid' => !empty($discount_result['valid']),
			'discount_code_error' => (string) ($discount_result['error'] ?? ''),
			'discount_code_percent' => $discount_result['valid'] ? (float) $discount_result['percent'] : 0,
			'discount_code_amount' => $discount_result['valid'] ? round((float) $discount_result['amount'], 2) : 0,
			'surcharge_total' => round($surcharge_total, 2),
			'surcharge_lines' => is_array($surcharge_lines) ? $surcharge_lines : [],
			'refundable_deposit' => round($refundable_deposit, 2),
			'services' => $svc_lines,
			'services_total' => round($svc_sum, 2),
			'total' => $total,
			'total_with_deposit' => $total_with_deposit,
			'currency' => $currency,
		];
	}

	/** Validate a requested stay and calculate its price, without writing data. */
	public static function calculate_quote(array $data, ?VSTRB_Actor_Context $actor = null) {
		if ($actor && $actor->get_unit_ids() !== null && !$actor->allows_unit((int) ($data['unit_id'] ?? 0))) {
			return new VSTRB_Application_Result(['error' => 'forbidden'], 403);
		}
		$can_override_min_stay = $actor && $actor->can('bookings.override_min_stay');
		$unit_id = (int)($data['unit_id'] ?? 0);
		$date_from = self::sanitize_scalar_text($data['date_from'] ?? '');
		$date_to = self::sanitize_scalar_text($data['date_to'] ?? '');
		$adults = max(1, (int)($data['adults'] ?? $data['guests'] ?? 1));
		$children = max(0, (int)($data['children'] ?? 0));
		$guests = $adults + $children;
		$child_ages = self::sanitize_child_ages($data['child_ages'] ?? [], $children);
		$accommodation_guests = self::accommodation_guests_for_price($unit_id, $guests, ['child_ages' => $child_ages]);
		$services = isset($data['services']) && is_array($data['services']) ? $data['services'] : [];
		$currency = self::sanitize_currency_code($data['currency'] ?? 'EUR');
		$locale = self::sanitize_scalar_text($data['locale'] ?? '');
		$discount_code = self::sanitize_discount_code($data['discount_code'] ?? '');
		$get_meta = function($key) use ($unit_id, $currency) {
			$val = get_post_meta($unit_id, $key . '_' . $currency, true);
			if ($val === '' && $currency !== 'EUR') $val = get_post_meta($unit_id, $key . '_EUR', true);
			if ($val === '') $val = get_post_meta($unit_id, $key, true);
			return (float) $val;
		};

		if (!VSTRB_DB::unit_exists($unit_id)) return new VSTRB_Application_Result(['error'=>'unit_not_found'], 404);
		if (get_post_meta($unit_id, '_vstrb_is_paused', true)) return new VSTRB_Application_Result(['error'=>'unit_paused'], 400);
		if (!self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to)) {
			return new VSTRB_Application_Result(['error'=>'invalid_dates'], 400);
		}
		if (strtotime($date_to) <= strtotime($date_from)) return new VSTRB_Application_Result(['error'=>'invalid_range'], 400);
		if (self::has_closed_calendar_date($unit_id, $date_from, $date_to)) {
			return new VSTRB_Application_Result(['error'=>'unit_closed'], 409);
		}
		if (self::has_booking_conflict($unit_id, $date_from, $date_to)) {
			return new VSTRB_Application_Result(['error'=>'date_conflict'], 409);
		}
		$capacity = max(0, (int) get_post_meta($unit_id, '_vstrb_capacity', true));
		if ($capacity > 0 && $guests > $capacity) {
			return new VSTRB_Application_Result(['error'=>'guest_capacity_violation', 'limit'=>$capacity], 400);
		}

		[$base, $nights, $discount_total, $surcharge_total, , $discount_breakdown, $discount_lines, $surcharge_lines, $discount_result] = self::stay_base_price($unit_id, $date_from, $date_to, $accommodation_guests, $currency, false, false, $locale, false, $discount_code);
		$display_base = max(0, $base + $discount_total - $surcharge_total);
		$discount_breakdown = is_array($discount_breakdown) ? $discount_breakdown : [];

		// Validation: Min/Max stay
		$min_stay = self::minimum_stay_for_date($unit_id, $date_from);
		$max_stay = (int)get_post_meta($unit_id, '_vstrb_max_stay', true);
		if (!$can_override_min_stay && $min_stay > 0 && $nights < $min_stay) return new VSTRB_Application_Result(['error'=>'min_stay_violation', 'limit'=>$min_stay], 400);
		if ($max_stay > 0 && $nights > $max_stay) return new VSTRB_Application_Result(['error'=>'max_stay_violation', 'limit'=>$max_stay], 400);
		if (!$can_override_min_stay) {
			$changeover_error = self::validate_changeover_stay($unit_id, $date_from, $date_to, $nights);
			if ($changeover_error) return new VSTRB_Application_Result($changeover_error, 400);
		}

		$guest_profile = [
			'child_ages' => $child_ages,
			'disabled' => max(0, min($guests, (int) ($data['disabled_guests'] ?? 0))),
		];
		[$svc_sum, $svc_lines] = self::services_price($unit_id, $services, $date_from, $date_to, $guests, $currency, $locale, $guest_profile, $base);
		$refundable_deposit = max(0, $get_meta('_vstrb_refundable_deposit'));

		$total = $base + $svc_sum;

		return new VSTRB_Application_Result([
			'nights' => $nights,
			'base' => round($display_base, 2),
			'discount_total' => round($discount_total, 2),
			'discount_kind' => (string) ($discount_breakdown['kind'] ?? 'none'),
			'discount_amount_nights' => (int) ($discount_breakdown['amount_nights'] ?? 0),
			'discount_amount_stays' => (int) ($discount_breakdown['amount_stays'] ?? 0),
			'discount_percent_nights' => (int) ($discount_breakdown['percent_nights'] ?? 0),
			'discount_percent_stays' => (int) ($discount_breakdown['percent_stays'] ?? 0),
			'discount_lines' => is_array($discount_lines) ? $discount_lines : [],
			'discount_code' => $discount_result['valid'] ? $discount_result['code'] : '',
			'discount_code_valid' => !empty($discount_result['valid']),
			'discount_code_error' => (string) ($discount_result['error'] ?? ''),
			'discount_code_percent' => $discount_result['valid'] ? (float) $discount_result['percent'] : 0,
			'discount_code_amount' => $discount_result['valid'] ? round((float) $discount_result['amount'], 2) : 0,
			'surcharge_total' => round($surcharge_total, 2),
			'surcharge_lines' => is_array($surcharge_lines) ? $surcharge_lines : [],
			'refundable_deposit' => round($refundable_deposit, 2),
			'services' => $svc_lines,
			'services_total' => round($svc_sum, 2),
			'total' => round($total, 2),
			'total_with_deposit' => round($total + $refundable_deposit, 2),
			'currency' => $currency,
		], 200);
	}

	/** Lower-cased, accent-free text so address searches ignore case and diacritics. */
	private static function normalize_search_text($text) {
		return trim(mb_strtolower(remove_accents((string) $text)));
	}

	/**
	 * Find published units for the initial browse list or requested stay.
	 * Availability results go through calculate_quote(), so capacity, stay limits,
	 * closures and conflicts are judged exactly as they are when booking is created.
	 */
	public static function search_available_units(array $data, ?VSTRB_Actor_Context $actor = null) {
		$browse = !empty($data['browse']);
		$date_from = self::sanitize_scalar_text($data['date_from'] ?? '');
		$date_to = self::sanitize_scalar_text($data['date_to'] ?? '');
		if (!$browse && (!self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to))) {
			return new VSTRB_Application_Result(['error' => 'invalid_dates'], 400);
		}
		if (!$browse && strtotime($date_to) <= strtotime($date_from)) {
			return new VSTRB_Application_Result(['error' => 'invalid_range'], 400);
		}

		$query = [
			'post_type' => 'vstrb_unit',
			'post_status' => 'publish',
			'posts_per_page' => $browse ? max(1, min(100, absint($data['limit'] ?? 3))) : 100,
			'orderby' => 'menu_order title',
			'order' => 'ASC',
			'no_found_rows' => true,
		];
		$unit_ids = array_values(array_filter(array_map('intval', (array) ($data['units'] ?? []))));
		if ($unit_ids) {
			$query['post__in'] = $unit_ids;
			$query['orderby'] = 'post__in';
		}

		$min_rooms = $browse ? 0 : max(0, min(100, absint($data['rooms'] ?? 0)));
		$min_area = $browse ? 0.0 : max(0.0, min(99999.0, (float) ($data['area_min'] ?? 0)));
		$location = $browse ? '' : self::normalize_search_text(mb_substr(self::sanitize_scalar_text($data['location'] ?? ''), 0, 120));
		$amenity_ids = $browse ? [] : array_values(array_unique(array_filter(array_map('absint', (array) ($data['amenities'] ?? [])))));

		$results = [];
		foreach (get_posts($query) as $unit) {
			$price = [];
			if ($min_rooms > 0) {
				$unit_rooms = VSTRB_DB::get_unit_details($unit->ID)['rooms'] ?? null;
				if ($unit_rooms === null || (int) $unit_rooms < $min_rooms) {
					continue;
				}
			}
			if ($min_area > 0 || $location !== '') {
				$facts = VSTRB_DB::get_unit_details($unit->ID);
				if ($min_area > 0 && (!isset($facts['area_m2']) || (float) $facts['area_m2'] < $min_area)) {
					continue;
				}
				if ($location !== '') {
					$haystack = self::normalize_search_text(implode(' ', [$facts['address_street'] ?? '', $facts['address_zip'] ?? '', $facts['address_city'] ?? '', $facts['address_country'] ?? '']));
					if (mb_strpos($haystack, $location) === false) {
						continue;
					}
				}
			}
			if ($amenity_ids && array_diff($amenity_ids, VSTRB_DB::get_unit_amenity_ids($unit->ID))) {
				continue;
			}
			if (!$browse) {
				$quote = self::calculate_quote([
					'unit_id' => $unit->ID,
					'date_from' => $date_from,
					'date_to' => $date_to,
					'adults' => $data['adults'] ?? $data['guests'] ?? 1,
					'children' => $data['children'] ?? 0,
					'currency' => $data['currency'] ?? 'EUR',
					'locale' => $data['locale'] ?? '',
				], $actor);
				if (!$quote->is_success()) {
					continue;
				}
				$price = $quote->get_data();
			}
			$locale = self::sanitize_scalar_text($data['locale'] ?? '');
			$description = VSTRB_Shortcodes::unit_description_html($unit->ID, $locale);
			$excerpt = has_excerpt($unit) ? get_the_excerpt($unit) : wp_trim_words(wp_strip_all_tags($description), 30);
			$unit_details = VSTRB_Shortcodes::unit_detail_values($unit->ID, $locale);
			$card_details = array_intersect_key($unit_details, array_flip(['capacity', 'children', 'rooms', 'bedrooms', 'bathrooms', 'beds', 'area']));
			$detail_url = esc_url_raw((string) get_post_meta($unit->ID, '_vstrb_detail_url', true), ['http', 'https']);
			$images = [];
			$image_ids = array_merge([(int) get_post_thumbnail_id($unit)], VSTRB_CPT::gallery_ids($unit->ID));
			foreach (array_unique(array_filter($image_ids)) as $image_id) {
				$image_url = wp_get_attachment_image_url($image_id, 'medium_large');
				if ($image_url) $images[] = ['url' => $image_url, 'alt' => (string) get_post_meta($image_id, '_wp_attachment_image_alt', true)];
			}
			$results[] = [
				'unit_id' => (int) $unit->ID,
				'title' => get_the_title($unit),
				'url' => $detail_url,
				'image' => $images ? $images[0]['url'] : '',
				'images' => $images,
				'excerpt' => $excerpt,
				'description' => $description,
				'amenities' => VSTRB_Shortcodes::unit_amenity_names($unit->ID, $locale),
				'capacity' => max(0, (int) get_post_meta($unit->ID, '_vstrb_capacity', true)),
				'details' => $card_details,
				'nights' => isset($price['nights']) ? (int) $price['nights'] : null,
				'base' => $price['base'] ?? null,
				'discount_total' => $price['discount_total'] ?? null,
				'total' => $price['total'] ?? null,
				'currency' => $price['currency'] ?? '',
			];
		}

		return new VSTRB_Application_Result(['results' => $results], 200);
	}

	/**
	 * Validate, reserve nights, initialize payment and send booking notifications.
	 * Requires bookings.create; additional privileges come only from $actor.
	 * $options contains trusted return_url and verified form_consents, supplied
	 * by the adapter separately from the client's booking payload.
	 */
	public static function create_booking(array $data, VSTRB_Actor_Context $actor, array $options = []) {
		if (!$actor->can('bookings.create') || ($actor->get_unit_ids() !== null && !$actor->allows_unit((int) ($data['unit_id'] ?? 0)))) {
			return new VSTRB_Application_Result(['error' => 'forbidden'], 403);
		}

		global $wpdb;
		$t = VSTRB_DB::tables();

		$can_override_min_stay = $actor && $actor->can('bookings.override_min_stay');
		$unit_id = (int)($data['unit_id'] ?? 0);
		$date_from = self::sanitize_scalar_text($data['date_from'] ?? '');
		$date_to = self::sanitize_scalar_text($data['date_to'] ?? '');
		$adults = max(1, (int)($data['adults'] ?? $data['guests'] ?? 1));
		$children = max(0, (int)($data['children'] ?? 0));
		$guests = $adults + $children;
		$has_child_ages = array_key_exists('child_ages', $data);
		$child_ages = self::sanitize_child_ages($data['child_ages'] ?? [], $children);
		$accommodation_guests = self::accommodation_guests_for_price($unit_id, $guests, ['child_ages' => $child_ages]);
		$services = isset($data['services']) && is_array($data['services']) ? $data['services'] : [];
		$currency = self::sanitize_currency_code($data['currency'] ?? 'EUR');
		$locale = self::sanitize_scalar_text($data['locale'] ?? '');
		$discount_code = self::sanitize_discount_code($data['discount_code'] ?? '');
		$name = self::sanitize_scalar_text($data['name'] ?? '');
		$lastname = self::sanitize_scalar_text($data['lastname'] ?? '');
		$gender = self::sanitize_scalar_text($data['gender'] ?? '');
		$country = strtoupper(self::sanitize_scalar_text($data['country'] ?? ''));
		$email = self::sanitize_scalar_email($data['email'] ?? '');
		$phone = self::sanitize_scalar_text($data['phone'] ?? '');
		$note = sanitize_textarea_field($data['note'] ?? '');
		$custom_fields  = isset($data['custom_fields']) && is_array($data['custom_fields']) ? $data['custom_fields'] : [];
		// Additional form consents are trusted configuration supplied by the adapter.
		$shortcode_consents = isset($options['form_consents']) && is_array($options['form_consents']) ? $options['form_consents'] : [];
		$payment_choice = self::parse_booking_payment_choice($data['payment_method'] ?? '');
		$payment_method = self::sanitize_payment_method($payment_choice['method'], 'manual');
		$payment_provider = self::sanitize_scalar_text($payment_choice['provider']);
		$auto_charge_balance_consent = !empty($data['auto_charge_balance_consent']) && $payment_method === 'card' && (int) get_option('vstrb_payment_auto_charge_balance', 0) === 1;
		$billing_raw = (isset($data['billing']) && is_array($data['billing'])) ? $data['billing'] : [];
		$billing_enabled = !empty($billing_raw['enabled']) ? 1 : 0;
		$billing = [
			'billing_enabled'    => $billing_enabled,
			'billing_name'       => self::sanitize_scalar_text($billing_raw['name'] ?? ''),
			'billing_company_id' => self::sanitize_scalar_text($billing_raw['company_id'] ?? ''),
			'billing_vat_id'     => self::sanitize_scalar_text($billing_raw['vat_id'] ?? ''),
			'billing_street'     => self::sanitize_scalar_text($billing_raw['street'] ?? ''),
			'billing_city'       => self::sanitize_scalar_text($billing_raw['city'] ?? ''),
			'billing_zip'        => self::sanitize_scalar_text($billing_raw['zip'] ?? ''),
			'billing_country'    => strtoupper(self::sanitize_scalar_text($billing_raw['country'] ?? '')),
		];
		if ($billing_enabled && $billing['billing_name'] === '' && $billing['billing_company_id'] === '') {
			$billing['billing_name'] = trim($name . ' ' . $lastname);
		}
		if (!$billing_enabled) {
			$billing = [
				'billing_enabled' => 0,
				'billing_name' => '',
				'billing_company_id' => '',
				'billing_vat_id' => '',
				'billing_street' => '',
				'billing_city' => '',
				'billing_zip' => '',
				'billing_country' => '',
			];
		}

		if (!VSTRB_DB::unit_exists($unit_id)) {
			return new VSTRB_Application_Result(['error'=>'unit_not_found'], 404);
		}

		if (get_post_meta($unit_id, '_vstrb_is_paused', true)) {
			return new VSTRB_Application_Result(['error'=>'unit_paused'], 400);
		}
		if (!self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to)) {
			return new VSTRB_Application_Result(['error'=>'invalid_dates'], 400);
		}
		if (strtotime($date_to) <= strtotime($date_from)) {
			return new VSTRB_Application_Result(['error'=>'invalid_range'], 400);
		}
		if (self::has_closed_calendar_date($unit_id, $date_from, $date_to)) {
			return new VSTRB_Application_Result(['error'=>'unit_closed'], 409);
		}
		if (self::has_booking_conflict($unit_id, $date_from, $date_to)) {
			return new VSTRB_Application_Result(['error'=>'date_conflict'], 409);
		}
		$capacity = max(0, (int) get_post_meta($unit_id, '_vstrb_capacity', true));
		if ($capacity > 0 && $guests > $capacity) {
			return new VSTRB_Application_Result(['error'=>'guest_capacity_violation', 'limit'=>$capacity], 400);
		}
		if (!$name || !$lastname || !$email || !$phone) {
			return new VSTRB_Application_Result(['error'=>'missing_contact'], 400);
		}
		if ($has_child_ages && $children > 0 && count($child_ages) !== $children) {
			return new VSTRB_Application_Result(['error' => 'invalid_child_ages'], 400);
		}
		if ($country !== '' && !VSTRB_Countries::is_valid($country)) {
			return new VSTRB_Application_Result(['error'=>'invalid_country'], 400);
		}
		if ($billing_enabled) {
			if ($billing['billing_country'] !== '' && !VSTRB_Countries::is_valid($billing['billing_country'])) {
				return new VSTRB_Application_Result(['error' => 'invalid_country'], 400);
			}
			if (
				($billing['billing_name'] === '' && $billing['billing_company_id'] === '') ||
				$billing['billing_street'] === '' ||
				$billing['billing_city'] === '' ||
				$billing['billing_zip'] === '' ||
				$billing['billing_country'] === ''
			) {
				return new VSTRB_Application_Result(['error' => 'missing_billing'], 400);
			}
		}

		$get_meta = function($key) use ($unit_id, $currency) {
			$val = get_post_meta($unit_id, $key . '_' . $currency, true);
			if ($val === '' && $currency !== 'EUR') $val = get_post_meta($unit_id, $key . '_EUR', true);
			if ($val === '') $val = get_post_meta($unit_id, $key, true);
			return (float) $val;
		};

		// Quote
		[$base, $nights, $discount_total, $surcharge_total, , $discount_breakdown, $discount_lines, $surcharge_lines, $discount_result] = self::stay_base_price($unit_id, $date_from, $date_to, $accommodation_guests, $currency, false, false, $locale, false, $discount_code);
		$display_base = max(0, $base + $discount_total - $surcharge_total);
		$discount_breakdown = is_array($discount_breakdown) ? $discount_breakdown : [];

		// Validation: Min/Max stay
		$min_stay = self::minimum_stay_for_date($unit_id, $date_from);
		$max_stay = (int)get_post_meta($unit_id, '_vstrb_max_stay', true);
		if (!$can_override_min_stay && $min_stay > 0 && $nights < $min_stay) {
			return new VSTRB_Application_Result(['error'=>'min_stay_violation', 'limit'=>$min_stay], 400);
		}
		if ($max_stay > 0 && $nights > $max_stay) {
			return new VSTRB_Application_Result(['error'=>'max_stay_violation', 'limit'=>$max_stay], 400);
		}
		if (!$can_override_min_stay) {
			$changeover_error = self::validate_changeover_stay($unit_id, $date_from, $date_to, $nights);
			if ($changeover_error) return new VSTRB_Application_Result($changeover_error, 400);
		}

		$disabled_guests = max(0, min($guests, (int) ($data['disabled_guests'] ?? 0)));
		$guest_profile = ['child_ages' => $child_ages, 'disabled' => $disabled_guests];
		[$svc_sum, $svc_lines] = self::services_price($unit_id, $services, $date_from, $date_to, $guests, $currency, $locale, $guest_profile, $base);
		$total = round($base + $svc_sum, 2);
		$refundable_deposit = max(0, $get_meta('_vstrb_refundable_deposit'));
		$total_with_deposit = round($total + $refundable_deposit, 2);
		$price_breakdown = [
			'nights' => $nights,
			'base' => round($display_base, 2),
			'discount_total' => round($discount_total, 2),
			'discount_kind' => (string) ($discount_breakdown['kind'] ?? 'none'),
			'discount_amount_nights' => (int) ($discount_breakdown['amount_nights'] ?? 0),
			'discount_amount_stays' => (int) ($discount_breakdown['amount_stays'] ?? 0),
			'discount_percent_nights' => (int) ($discount_breakdown['percent_nights'] ?? 0),
			'discount_percent_stays' => (int) ($discount_breakdown['percent_stays'] ?? 0),
			'discount_lines' => is_array($discount_lines) ? $discount_lines : [],
			'discount_code' => $discount_result['valid'] ? $discount_result['code'] : '',
			'discount_code_valid' => !empty($discount_result['valid']),
			'discount_code_error' => (string) ($discount_result['error'] ?? ''),
			'discount_code_percent' => $discount_result['valid'] ? (float) $discount_result['percent'] : 0,
			'discount_code_amount' => $discount_result['valid'] ? round((float) $discount_result['amount'], 2) : 0,
			'surcharge_total' => round($surcharge_total, 2),
			'surcharge_lines' => is_array($surcharge_lines) ? $surcharge_lines : [],
			'refundable_deposit' => round($refundable_deposit, 2),
			'services' => $svc_lines,
			'services_total' => round($svc_sum, 2),
			'total' => $total,
			'total_with_deposit' => $total_with_deposit,
			'currency' => $currency,
		];
		$include_refundable_deposit = ((int) get_option('vstrb_payment_include_refundable_deposit', 0) === 1);
		$online_methods = ['card', 'bank_transfer'];
		$payment_amount_due = (in_array($payment_method, $online_methods, true) && $include_refundable_deposit)
			? $total_with_deposit
			: $total;
		$payment_total_due = $payment_amount_due;
		$payment_schedule = VSTRB_Payment_Schedule::amount($unit_id, $date_from, $payment_amount_due);
		$payment_amount_due = (float) $payment_schedule['amount'];
		$invoice_number = '';
		$payment_reference = '';
		$invoice_id = 0;
		$payment_status = 'pending_manual';
		if ($payment_method === 'card') {
			$payment_status = 'pending_gateway';
			if (!in_array($payment_provider, self::gateway_providers(), true)) {
				$payment_provider = 'stripe';
			}
		} elseif ($payment_method === 'bank_transfer') {
			$payment_status = 'pending_bank';
			$payment_provider = 'bank_transfer';
		} elseif ($payment_method === 'cash') {
			$payment_provider = 'cash';
		}
		$should_issue_invoice = !empty($billing['billing_enabled']);

		$status = 'pending';
		// Admin: Allow immediate confirmation
		if (!empty($data['confirm_now']) && $actor->can('bookings.confirm')) {
			$status = 'confirmed';
		} elseif ($payment_method === 'manual' && (int) get_option('vstrb_booking_autoconfirm_without_payment', 1) === 1) {
			// A form without payment methods is a direct reservation flow.
			$status = 'confirmed';
		}

		// Transaction + lock days via booking_days UNIQUE(unit_id, day)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query('START TRANSACTION');

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok = $wpdb->insert($t['bookings'], [
			'unit_id' => $unit_id,
			'status' => $status,
			'source' => 'direct',
			'date_from' => $date_from,
			'date_to' => $date_to,
			'guests' => $guests,
			'adults' => $adults,
			'children' => $children,
			'disabled_guests' => $disabled_guests,
			'customer_name' => $name,
			'customer_lastname' => $lastname,
			'customer_gender' => $gender,
			'customer_country' => $country,
			'customer_email' => $email,
			'customer_phone' => $phone,
			'note' => $note,
			'total_price' => $total,
			'currency' => $currency,
		]);

		if (!$ok) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query('ROLLBACK');
			return new VSTRB_Application_Result(['error'=>'db_insert_failed'], 500);
		}

		$booking_id = (int)$wpdb->insert_id;

		// Insert booking_days locks
		$days = self::date_range_days($date_from, $date_to);
		$sql_ins = "INSERT INTO {$t['booking_days']} (unit_id, day, booking_id) VALUES (%d, %s, %d)";
		foreach ($days as $day) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ins = $wpdb->query($wpdb->prepare(
				$sql_ins,
				(int)$unit_id, $day, (int)$booking_id
			));
			if ($ins === false) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query('ROLLBACK');
				return new VSTRB_Application_Result(['error'=>'date_conflict'], 409);
			}
		}

		// Booking services rows
		foreach ($svc_lines as $sl) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->insert($t['booking_services'], [
				'booking_id' => $booking_id,
				'service_id' => (int)$sl['id'],
				'qty' => (float)$sl['qty'],
				'price' => (float)$sl['unit_price'],
			]);
		}

		// Save custom fields and consent checkboxes. Required consent is checked on
		// the server as well, and optional checkbox values are recorded as 0/1.
		{
			// Get allowed fields for this unit
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$allowed_fields = $wpdb->get_results($wpdb->prepare(
				"SELECT f.field_key, f.field_type, f.is_required
				 FROM {$t['contact_fields']} f
				 INNER JOIN {$t['unit_contact_fields']} uf ON uf.field_id = f.id
				 WHERE uf.unit_id = %d AND f.is_active = 1",
				$unit_id
			));

			foreach ($allowed_fields as $field) {
				$key = self::sanitize_scalar_text($field->field_key);
				$is_checkbox = ($field->field_type ?? 'text') === 'checkbox';
				$val = $custom_fields[$key] ?? ($is_checkbox ? '0' : '');
				$val = $is_checkbox ? (!empty($val) ? '1' : '0') : self::sanitize_scalar_text($val);
				if (!empty($field->is_required) && ($is_checkbox ? $val !== '1' : $val === '')) {
					$wpdb->query('ROLLBACK');
					return new VSTRB_Application_Result(['error' => 'required_consent_missing', 'field' => $key], 400);
				}
				if ($is_checkbox || $val !== '') {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
						$wpdb->insert($t['booking_meta'], [
							'booking_id' => $booking_id,
							'meta_key' => $key,
							'meta_value' => $val
						]);
			}
		}
		}
		if ($shortcode_consents) {
			foreach ($shortcode_consents as $consent) {
				$key = sanitize_key($consent['key'] ?? '');
				if ($key === '') continue;
				$accepted = !empty($consent['accepted']) ? '1' : '0';
				if (!empty($consent['required']) && $accepted !== '1') {
					$wpdb->query('ROLLBACK');
					return new VSTRB_Application_Result(['error' => 'required_consent_missing', 'field' => $key], 400);
				}
				$wpdb->insert($t['booking_meta'], ['booking_id' => $booking_id, 'meta_key' => 'consent_' . $key, 'meta_value' => $accepted], ['%d', '%s', '%s']);
			}
		}
		if ($has_child_ages && $children > 0) {
			foreach ($child_ages as $child_index => $age) {
				$wpdb->insert($t['booking_child_ages'], [
					'booking_id' => $booking_id,
					'child_index' => (int) $child_index,
					'age' => (int) $age,
				], ['%d', '%d', '%d']);
			}
		}

		if ($should_issue_invoice) {
			$invoice_number = self::build_booking_invoice_number($booking_id);
			$invoice_id = self::invoice_upsert_for_booking(
				$booking_id,
				$invoice_number,
				'issued',
				$total,
				$currency,
				$billing
			);
			self::booking_meta_upsert($booking_id, 'invoice_number', $invoice_number);
			self::booking_meta_upsert($booking_id, 'invoice_status', 'issued');
			self::booking_meta_upsert($booking_id, 'invoice_issued_at', current_time('mysql'));
			self::booking_meta_upsert($booking_id, 'invoice_currency', $currency);
			self::booking_meta_upsert($booking_id, 'invoice_total', number_format((float) $total, 2, '.', ''));
			self::booking_meta_upsert($booking_id, 'billing_enabled', (string) (int) $billing['billing_enabled']);
			self::booking_meta_upsert($booking_id, 'billing_name', $billing['billing_name']);
			self::booking_meta_upsert($booking_id, 'billing_company_id', $billing['billing_company_id']);
			self::booking_meta_upsert($booking_id, 'billing_vat_id', $billing['billing_vat_id']);
			self::booking_meta_upsert($booking_id, 'billing_street', $billing['billing_street']);
			self::booking_meta_upsert($booking_id, 'billing_city', $billing['billing_city']);
			self::booking_meta_upsert($booking_id, 'billing_zip', $billing['billing_zip']);
			self::booking_meta_upsert($booking_id, 'billing_country', $billing['billing_country']);
		}
		$payment_reference = $invoice_number !== '' ? $invoice_number : (string) $booking_id;
		self::booking_meta_upsert($booking_id, 'payment_reference', $payment_reference);
		self::booking_meta_upsert($booking_id, 'payment_method', $payment_method);
		if (array_key_exists('available_payment_methods', $options)) {
			$available_payment_methods = is_array($options['available_payment_methods']) ? $options['available_payment_methods'] : [];
			$available_payment_methods = array_values(array_intersect(['card_stripe', 'card_mollie', 'card_paypal', 'bank_transfer', 'cash'], array_map('sanitize_key', $available_payment_methods)));
			self::booking_meta_upsert($booking_id, 'payment_methods_enabled', wp_json_encode(array_values(array_unique($available_payment_methods))));
		}
		self::booking_meta_upsert($booking_id, 'payment_status', $payment_status);
		if ($payment_provider !== '') {
			self::booking_meta_upsert($booking_id, 'payment_provider', $payment_provider);
			self::booking_meta_upsert($booking_id, 'payment_gateway', $payment_provider);
		}
		self::booking_meta_upsert($booking_id, 'payment_amount_due', number_format((float) $payment_amount_due, 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'payment_initial_amount_due', number_format((float) $payment_amount_due, 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'payment_total_due', number_format((float) $payment_total_due, 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'payment_amount_paid', '0.00');
		self::booking_meta_upsert($booking_id, 'payment_balance_due', number_format(max(0, (float) $payment_total_due - (float) $payment_amount_due), 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'payment_schedule_percent', number_format((float) $payment_schedule['percent'], 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'payment_balance_due_days', (string) min(365, max(1, absint(get_option('vstrb_payment_balance_due_days', 7)))));
		self::booking_meta_upsert($booking_id, 'payment_auto_charge_balance_consent', $auto_charge_balance_consent ? '1' : '0');
		self::booking_meta_upsert($booking_id, 'payment_balance_collection_status', 'waiting');
		self::booking_meta_upsert($booking_id, 'payment_currency', $currency);
		if ($locale !== '') {
			self::booking_meta_upsert($booking_id, 'customer_locale', $locale);
		}
		self::booking_meta_upsert($booking_id, 'payment_created_at', current_time('mysql'));
		self::booking_meta_upsert($booking_id, 'refundable_deposit', number_format((float) $refundable_deposit, 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'total_with_deposit', number_format((float) $total_with_deposit, 2, '.', ''));
		self::booking_meta_upsert($booking_id, 'price_breakdown', wp_json_encode($price_breakdown));
		if (!empty($discount_result['valid'])) {
			self::booking_meta_upsert($booking_id, 'discount_code', (string) $discount_result['code']);
			self::booking_meta_upsert($booking_id, 'discount_code_percent', number_format((float) $discount_result['percent'], 2, '.', ''));
			self::booking_meta_upsert($booking_id, 'discount_code_amount', number_format((float) $discount_result['amount'], 2, '.', ''));
			self::booking_meta_upsert($booking_id, 'discount_code_currency', $currency);
		}
		self::payment_upsert_for_booking(
			$booking_id,
			$invoice_id,
			$payment_method,
			$payment_provider,
			'pending',
			$payment_amount_due,
			$currency
		);
		$cash_payment_id = 0;
		if ($payment_method === 'cash') {
			$cash_payment_id = self::mark_booking_as_paid($booking_id, 'cash', '', $payment_amount_due > 0 ? $payment_amount_due : null, $currency);
			if (!$cash_payment_id) {
				$wpdb->query('ROLLBACK');
				return new VSTRB_Application_Result(['error' => 'db_write_failed'], 500);
			}
			$payment_status = ((float) $payment_schedule['amount'] >= $payment_total_due - 0.009) ? 'paid' : 'partially_paid';
		}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query('COMMIT');
			VSTRB_Integration_Events::booking_created($booking_id);
			if ($cash_payment_id) VSTRB_Integration_Events::payment_recorded($booking_id, $cash_payment_id, 0);

		// Invalidate calendar cache for this unit
		$v = wp_cache_get('vstrb_v_' . $unit_id, 'vstrb_calendar');
		if (false === $v) {
			wp_cache_set('vstrb_v_' . $unit_id, 2, 'vstrb_calendar', 3600);
		} else {
			wp_cache_incr('vstrb_v_' . $unit_id, 1, 'vstrb_calendar');
		}

		$payment_redirect_url = '';
		$payment_instructions = '';
		$payment_instructions_missing = false;
		$payment_gateway_error = '';
		$payment_qr_payload = '';
		if ($payment_method === 'card' && $payment_provider === 'stripe') {
			$referer_url = self::booking_return_url($options['return_url'] ?? '');
			$success_url = (string) get_option('vstrb_payment_stripe_success_url', '');
			$cancel_url = (string) get_option('vstrb_payment_stripe_cancel_url', '');
			if ($success_url === '') {
				$success_url = add_query_arg(['vstrb_payment' => 'success', 'booking_id' => $booking_id], $referer_url);
			}
			if ($cancel_url === '') {
				$cancel_url = add_query_arg(['vstrb_payment' => 'cancel', 'booking_id' => $booking_id], $referer_url);
			}
			$stripe_session = self::stripe_create_checkout_session([
				'booking_id' => $booking_id,
				'invoice_number' => $invoice_number,
				'amount' => $payment_amount_due,
				'currency' => $currency,
				'customer_email' => $email,
				'success_url' => $success_url,
				'cancel_url' => $cancel_url,
				'save_for_future' => $auto_charge_balance_consent,
			]);
			if (!empty($stripe_session['id']) && !empty($stripe_session['url'])) {
				$stripe_session_id = self::sanitize_scalar_text($stripe_session['id']);
				self::booking_meta_upsert($booking_id, 'payment_gateway_session_id', $stripe_session_id);
				self::payment_upsert_for_booking(
					$booking_id,
					$invoice_id,
					'card',
					'stripe',
					'pending',
					$payment_amount_due,
					$currency,
					'',
					$stripe_session_id,
					null,
					self::stripe_payment_gateway_details($stripe_session)
				);
				$payment_redirect_url = esc_url_raw((string) $stripe_session['url']);
				self::booking_meta_upsert($booking_id, 'payment_gateway_url', $payment_redirect_url);
			} else {
				$payment_gateway_error = self::sanitize_scalar_text($stripe_session['error'] ?? 'stripe_session_failed');
				self::booking_meta_upsert($booking_id, 'payment_gateway_error', $payment_gateway_error);
			}
		} elseif ($payment_method === 'card' && $payment_provider === 'mollie') {
			$referer_url = self::booking_return_url($options['return_url'] ?? '');
			$success_url = (string) get_option('vstrb_payment_mollie_success_url', '');
			if ($success_url === '') {
				$success_url = add_query_arg(['vstrb_payment' => 'success', 'booking_id' => $booking_id], $referer_url);
			}
			$mollie_customer_id = $auto_charge_balance_consent ? self::mollie_create_customer(trim($name . ' ' . $lastname), $email, $booking_id) : '';
			if ($mollie_customer_id !== '') self::booking_meta_upsert($booking_id, 'mollie_customer_id', $mollie_customer_id);
			$mollie_payment = self::mollie_create_payment([
				'booking_id' => $booking_id,
				'invoice_number' => $invoice_number,
				'amount' => $payment_amount_due,
				'currency' => $currency,
				'redirect_url' => $success_url,
				'webhook_url' => rest_url('vstrb/v1/payment/mollie/webhook'),
				'customer_id' => $mollie_customer_id,
				'sequence_type' => $mollie_customer_id !== '' ? 'first' : '',
			]);
			if (!empty($mollie_payment['id']) && !empty($mollie_payment['url'])) {
				$mollie_id = self::sanitize_scalar_text($mollie_payment['id']);
				self::booking_meta_upsert($booking_id, 'payment_gateway_session_id', $mollie_id);
				self::booking_meta_upsert($booking_id, 'payment_gateway_intent_id', $mollie_id);
				self::payment_upsert_for_booking(
					$booking_id,
					$invoice_id,
					'card',
					'mollie',
					'pending',
					$payment_amount_due,
					$currency,
					$mollie_id,
					$mollie_id,
					null,
					[
						'gateway_status' => self::sanitize_scalar_text($mollie_payment['status'] ?? ''),
						'gateway_payment_status' => self::sanitize_scalar_text($mollie_payment['status'] ?? ''),
					]
				);
				$payment_redirect_url = esc_url_raw((string) $mollie_payment['url']);
				self::booking_meta_upsert($booking_id, 'payment_gateway_url', $payment_redirect_url);
			} else {
				$payment_gateway_error = self::sanitize_scalar_text($mollie_payment['error'] ?? 'mollie_payment_failed');
				self::booking_meta_upsert($booking_id, 'payment_gateway_error', $payment_gateway_error);
			}
		} elseif ($payment_method === 'card' && $payment_provider === 'paypal') {
			$referer_url = self::booking_return_url($options['return_url'] ?? '');
			$success_url = (string) get_option('vstrb_payment_paypal_success_url', '');
			$cancel_url = (string) get_option('vstrb_payment_paypal_cancel_url', '');
			if ($success_url === '') $success_url = $referer_url;
			if ($cancel_url === '') $cancel_url = $referer_url;
			// vstrb_paypal=1 makes the return request capture the approved order (see VSTRB_Payment_Service::maybe_capture_paypal_return).
			$success_url = add_query_arg(['vstrb_payment' => 'success', 'vstrb_paypal' => '1', 'booking_id' => $booking_id], $success_url);
			$cancel_url = add_query_arg(['vstrb_payment' => 'cancel', 'booking_id' => $booking_id], $cancel_url);
			$paypal_order = VSTRB_PayPal::create_order([
				'booking_id' => $booking_id,
				'invoice_number' => $invoice_number,
				'amount' => $payment_amount_due,
				'currency' => $currency,
				'return_url' => $success_url,
				'cancel_url' => $cancel_url,
				'request_key' => 'vstrb-order-' . $booking_id . '-initial',
			]);
			if (!empty($paypal_order['id']) && !empty($paypal_order['url'])) {
				$paypal_order_id = self::sanitize_scalar_text($paypal_order['id']);
				self::booking_meta_upsert($booking_id, 'payment_gateway_session_id', $paypal_order_id);
				self::payment_upsert_for_booking(
					$booking_id,
					$invoice_id,
					'card',
					'paypal',
					'pending',
					$payment_amount_due,
					$currency,
					'',
					$paypal_order_id,
					null,
					['gateway_status' => self::sanitize_scalar_text($paypal_order['status'] ?? ''), 'payment_method_type' => 'paypal']
				);
				$payment_redirect_url = esc_url_raw((string) $paypal_order['url']);
				self::booking_meta_upsert($booking_id, 'payment_gateway_url', $payment_redirect_url);
			} else {
				$payment_gateway_error = self::sanitize_scalar_text($paypal_order['error'] ?? 'paypal_order_failed');
				self::booking_meta_upsert($booking_id, 'payment_gateway_error', $payment_gateway_error);
			}
		} elseif ($payment_method === 'bank_transfer') {
			$payment_instructions = self::resolve_unit_content($unit_id, 'bank_transfer_instructions', $locale, [
				'booking_id' => $booking_id,
				'invoice_number' => $invoice_number,
				'payment_reference' => $payment_reference,
				'payment_amount' => number_format_i18n((float) $payment_amount_due, 2),
				'payment_amount_due' => number_format_i18n((float) $payment_amount_due, 2),
				'payment_currency' => $currency,
				'total' => number_format_i18n((float) $total, 2),
				'total_price' => number_format_i18n((float) $total, 2),
				'refundable_deposit' => number_format_i18n((float) $refundable_deposit, 2),
				'guest_name' => trim($name . ' ' . $lastname),
				'guest_first_name' => $name,
				'guest_last_name' => $lastname,
				'guest_email' => $email,
				'date_from' => $date_from,
				'date_to' => $date_to,
			]);
			$payment_instructions_missing = ($payment_instructions === '');
			$payment_qr_payload = VSTRB_Payment_QR::payload(
				$payment_amount_due,
				$currency,
				$payment_reference,
				'',
				VSTRB_Payment_QR::booking_country($booking_id)
			);
		}

		// Email notifications are sent after payment setup so card payment links can be included.
		VSTRB_Emails::notify_admin_new_booking($booking_id);
		if ($status === 'confirmed') {
			VSTRB_Integration_Events::booking_confirmed($booking_id);
			VSTRB_Emails::notify_customer_confirmed($booking_id);
		} else {
			VSTRB_Emails::notify_customer_booking_received($booking_id);
		}

		return new VSTRB_Application_Result([
			'ok' => true,
			'booking_id' => $booking_id,
			'status' => $status,
			'total' => $total,
			'payment_amount_due' => round($payment_amount_due, 2),
			'currency' => $currency,
			'payment_method' => $payment_method,
			'payment_status' => $payment_status,
			'payment_amount_paid' => ($payment_method === 'cash' ? round($payment_amount_due, 2) : 0),
			'payment_balance_due' => round(max(0, $payment_total_due - ($payment_method === 'cash' ? $payment_amount_due : 0)), 2),
			'payment_schedule_percent' => round((float) $payment_schedule['percent'], 2),
			'refundable_deposit' => round($refundable_deposit, 2),
			'total_with_deposit' => round($total_with_deposit, 2),
			'invoice_number' => $invoice_number !== '' ? $invoice_number : null,
			'payment_redirect_url' => ($payment_redirect_url !== '' ? $payment_redirect_url : null),
			'payment_instructions' => ($payment_instructions !== '' ? $payment_instructions : null),
			'payment_instructions_missing' => $payment_instructions_missing,
			'payment_qr_payload' => ($payment_qr_payload !== '' ? $payment_qr_payload : null),
			'payment_error' => ($payment_gateway_error !== '' ? $payment_gateway_error : null),
		], 201);
	}

	/** Read shared payment metadata without depending on the admin UI class. */
	protected static function booking_meta_value($booking_id, $meta_key, $default = '') {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = self::sanitize_scalar_text($meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return (string) $default;
		}
		$value = $wpdb->get_var($wpdb->prepare(
			"SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1",
			$booking_id, $meta_key
		));
		return $value === null ? (string) $default : (string) $value;
	}

	protected static function booking_return_url($url) {
		$url = self::sanitize_scalar_text($url);
		return $url !== '' && wp_http_validate_url($url) ? $url : home_url('/');
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
