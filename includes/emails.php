<?php
/**
 * Email notification templates and logic.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Emails {
	/**
	 * Override the sender address for reservation emails when configured.
	 * Returning the original value keeps WordPress' default when empty/invalid.
	 */
	public static function mail_from($from_email) {
		$configured = sanitize_email((string) get_option('vstrb_mail_from_email', ''));
		return is_email($configured) ? $configured : $from_email;
	}

	// Email notifications read plugin custom tables and keep short-lived object cache.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	private static function safe_table_name($table_name) {
		$table_name = (string) $table_name;
		if ($table_name === '' || preg_match('/[^A-Za-z0-9_]/', $table_name)) {
			return '';
		}
		return $table_name;
	}

	private static function safe_email_recipient($email) {
		$email = sanitize_email((string) $email);
		return is_email($email) ? $email : '';
	}

	private static function safe_text($value) {
		if (is_array($value) || is_object($value)) {
			return '';
		}
		return sanitize_text_field((string) $value);
	}

	/**
	 * Guest email types whose layout can be customised by extensions (Pro email layout).
	 * Each type lists its content blocks in the default order.
	 *
	 * @return array<string,array{label:string,blocks:array<string,string>}>
	 */
	public static function guest_email_types() {
		$d = 'vachr-short-term-rental-reservations';
		return [
			'booking_received' => [
				'label' => __('Booking received', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Reservation details', $d), 'summary' => __('Price summary', $d), 'payment' => __('Payment instructions', $d), 'portal' => __('Guest portal link', $d), 'closing' => __('Closing', $d)],
			],
			'booking_confirmed' => [
				'label' => __('Booking confirmed', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Reservation details', $d), 'summary' => __('Price summary', $d), 'payment' => __('Payment instructions', $d), 'portal' => __('Guest portal link', $d), 'closing' => __('Closing', $d)],
			],
			'payment_received' => [
				'label' => __('Payment received', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Payment details', $d), 'portal' => __('Guest portal link', $d), 'closing' => __('Closing', $d)],
			],
			'unpaid_payment' => [
				'label' => __('Unpaid reservation reminders for guests', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Payment details', $d), 'payment' => __('Payment instructions', $d), 'portal' => __('Guest portal link', $d), 'closing' => __('Closing', $d)],
			],
			'price_offer' => [
				'label' => __('Price offer', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Offer details', $d), 'offer_link' => __('Price offer link', $d), 'summary' => __('Price summary', $d), 'note' => __('Note', $d), 'closing' => __('Closing', $d)],
			],
			'arrival_instructions' => [
				'label' => __('Arrival instructions', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Reservation details', $d), 'instructions' => __('Arrival instructions', $d), 'closing' => __('Closing', $d)],
			],
			'departure_instructions' => [
				'label' => __('Departure instructions', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Reservation details', $d), 'instructions' => __('Departure instructions', $d), 'closing' => __('Closing', $d)],
			],
			'booking_cancelled' => [
				'label' => __('Booking cancelled', $d),
				'blocks' => ['greeting' => __('Greeting', $d), 'intro' => __('Introduction', $d), 'details' => __('Reservation details', $d), 'closing' => __('Closing', $d)],
			],
		];
	}

	/** Reservation summary shared by the received/confirmed emails. */
	private static function build_reservation_details_block($booking, $unit_title) {
		$text = __('Details:', 'vachr-short-term-rental-reservations') . "\n";
		$text .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$text .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), $booking->date_from, $booking->date_to) . "\n";
		$text .= self::build_guest_count_block($booking) . "\n";
		$text .= __('Total Price:', 'vachr-short-term-rental-reservations') . ' ' . self::format_money($booking->total_price, $booking->currency) . "\n";
		return $text;
	}

	/**
	 * Built-in subject of a guest email in the given language, with {unit} as the apartment placeholder.
	 * Used to pre-fill the subject fields of the Pro email layout.
	 *
	 * @param string $type     Key of guest_email_types().
	 * @param string $language Language code (e.g. "cs"); empty for the current site language.
	 * @return string
	 */
	public static function default_guest_subject($type, $language = '') {
		$locale = $language !== '' ? self::resolve_wp_locale($language) : '';
		$switched = $locale !== '' && function_exists('switch_to_locale') && switch_to_locale($locale);
		if ($switched) {
			self::load_textdomain_for_locale($locale);
		}
		$d = 'vachr-short-term-rental-reservations';
		switch ((string) $type) {
			case 'booking_received':
				/* translators: %s: apartment title */
				$subject = sprintf(__('Booking Received: %s', $d), '{unit}');
				break;
			case 'booking_confirmed':
				/* translators: %s: apartment title */
				$subject = sprintf(__('Booking Confirmed: %s', $d), '{unit}');
				break;
			case 'payment_received':
				$subject = __('Payment received. Thank you!', $d);
				break;
			case 'unpaid_payment':
				/* translators: %s: apartment title */
				$subject = sprintf(__('Unpaid Reservation Payment Reminder: %s', $d), '{unit}');
				break;
			case 'price_offer':
				/* translators: %s: apartment title */
				$subject = sprintf(__('Price Offer: %s', $d), '{unit}');
				break;
			case 'arrival_instructions':
				// translators: %s is the apartment/unit title.
				$subject = sprintf(__('Arrival Instructions: %s', $d), '{unit}');
				break;
			case 'departure_instructions':
				/* translators: %s: apartment title */
				$subject = sprintf(__('Departure Instructions: %s', $d), '{unit}');
				break;
			case 'booking_cancelled':
				/* translators: %s: apartment title */
				$subject = sprintf(__('Booking Cancelled: %s', $d), '{unit}');
				break;
			default:
				$subject = '';
		}
		self::restore_booking_locale($switched);
		return $subject;
	}

	/**
	 * Readable default body of a guest email in the given language: the greeting, introduction and
	 * closing as real text, and only the reservation data as {placeholders}.
	 * Used to pre-fill the body fields of the Pro email layout.
	 *
	 * @param string $type     Key of guest_email_types().
	 * @param string $language Language code (e.g. "cs"); empty for the current site language.
	 * @return string
	 */
	public static function default_guest_body($type, $language = '') {
		$locale = $language !== '' ? self::resolve_wp_locale($language) : '';
		$switched = $locale !== '' && function_exists('switch_to_locale') && switch_to_locale($locale);
		if ($switched) {
			self::load_textdomain_for_locale($locale);
		}
		$d = 'vachr-short-term-rental-reservations';
		$data = [
			'booking_received' => ['details', 'summary', 'payment', 'portal'],
			'booking_confirmed' => ['details', 'summary', 'payment', 'portal'],
			'payment_received' => ['details', 'portal'],
			'unpaid_payment' => ['details', 'payment', 'portal'],
			'price_offer' => ['details', 'offer_link', 'summary', 'note'],
			'arrival_instructions' => ['details', 'instructions'],
			'departure_instructions' => ['details', 'instructions'],
			'booking_cancelled' => ['details'],
		];
		$intro = [
			'booking_received' => __('We received your booking request. We will contact you after it has been processed.', $d),
			'booking_confirmed' => __('Your booking has been confirmed.', $d),
			'payment_received' => __('Payment received. Thank you!', $d),
			'unpaid_payment' => str_replace(
				['%1$d', '%2$s'],
				['{booking_id}', '{date_from}'],
				__('An amount remains unpaid for reservation #%1$d. Your stay begins on %2$s.', $d)
			),
			'price_offer' => __('we are sending you the price offer for your stay.', $d),
			'arrival_instructions' => __('Here are the arrival instructions for your stay.', $d),
			'departure_instructions' => __('Here are the departure instructions for your stay.', $d),
			'booking_cancelled' => __('Your booking has been cancelled.', $d),
		];
		$parts = [];
		if (isset($data[$type])) {
			/* translators: %s: customer name */
			$parts[] = sprintf(__('Hello %s,', $d), '{guest_name}');
			$parts[] = $intro[$type];
			foreach ($data[$type] as $key) {
				$parts[] = '{' . $key . '}';
			}
			$parts[] = __('Thank you!', $d);
			$parts[] = '{signature}';
		}
		self::restore_booking_locale($switched);
		return implode("\n\n", $parts);
	}

	/**
	 * Example values for every placeholder of a guest email, in the given language.
	 * Used by the Pro email layout preview; nothing here touches a real booking.
	 *
	 * @param string $language Language code (e.g. "cs"); empty for the current site language.
	 * @param array  $texts    Optional example texts: 'note', 'instructions', 'departure_instructions'.
	 * @return array<string,string> Placeholder name => example text.
	 */
	public static function sample_guest_email_values($language = '', array $texts = []) {
		$locale = $language !== '' ? self::resolve_wp_locale($language) : '';
		$switched = $locale !== '' && function_exists('switch_to_locale') && switch_to_locale($locale);
		if ($switched) {
			self::load_textdomain_for_locale($locale);
		}
		$d = 'vachr-short-term-rental-reservations';
		$unit = 'Sunrise Apartment';
		$from = wp_date('Y-m-d', time() + 30 * DAY_IN_SECONDS);
		$to = wp_date('Y-m-d', time() + 33 * DAY_IN_SECONDS);
		$total = self::format_money(240, 'EUR');
		$portal = home_url('/guest-portal/?booking=example');
		/* translators: 1: arrival date, 2: departure date */
		$dates = sprintf(__('%1$s to %2$s', $d), $from, $to);
		$values = [
			'guest_name' => 'Anna Novak',
			'unit' => $unit,
			'date_from' => $from,
			'date_to' => $to,
			'total_price' => $total,
			'portal_url' => $portal,
			'site_name' => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
			'booking_id' => '1234',
			'details' => __('Details:', $d) . "\n" . __('Unit:', $d) . ' ' . $unit . "\n" . __('Dates:', $d) . ' ' . $dates . "\n"
				. __('Guests:', $d) . " 2\n" . __('Adults', $d) . ": 2\n" . __('Children', $d) . ": 0\n" . __('Total Price:', $d) . ' ' . $total,
			'summary' => __('Summary:', $d) . "\n" . __('Selected Services:', $d) . "\n- Cleaning: 1 x " . self::format_money(30, 'EUR') . ' = ' . self::format_money(30, 'EUR'),
			'payment' => __('Bank Transfer Instructions', $d) . ":\nIBAN: CZ00 0000 0000 0000 0000 0000",
			'portal' => __('View your reservation and payment details:', $d) . "\n" . $portal,
			'offer_link' => __('Price offer link:', $d) . ' ' . home_url('/price-offer/?token=example'),
			'note' => __('Note:', $d) . "\n" . (string) ($texts['note'] ?? '...'),
			'instructions' => __('Arrival Instructions', $d) . ":\n" . (string) ($texts['instructions'] ?? '...'),
			'departure_instructions' => __('Departure Instructions', $d) . ":\n" . (string) ($texts['departure_instructions'] ?? '...'),
			'paid_amount' => self::format_money(80, 'EUR'),
			'payment_amount_due' => self::format_money(160, 'EUR'),
			'payment_reference' => '20260001',
			'payment_url' => home_url('/pay/?booking=example'),
			'offer_url' => home_url('/price-offer/?token=example'),
		];
		self::restore_booking_locale($switched);
		return $values;
	}

	/** Placeholders usable in custom email text, token => label. */
	public static function guest_email_tokens() {
		$d = 'vachr-short-term-rental-reservations';
		return [
			'guest_name' => __('Guest name', $d),
			'unit' => __('Apartment name', $d),
			'date_from' => __('Arrival date', $d),
			'date_to' => __('Departure date', $d),
			'total_price' => __('Total price', $d),
			'portal_url' => __('Guest portal URL', $d),
			'site_name' => __('Site name', $d),
			'booking_id' => __('Booking ID', $d),
			'paid_amount' => __('Paid amount (payment received email)', $d),
			'payment_amount_due' => __('Amount to pay (unpaid reservation email)', $d),
			'payment_reference' => __('Payment reference (unpaid reservation email)', $d),
			'payment_url' => __('Card payment URL (unpaid reservation email)', $d),
			'offer_url' => __('Price offer URL (price offer email)', $d),
		];
	}

	/**
	 * Send a guest email assembled from ordered content blocks.
	 *
	 * Without an extension the blocks are joined in their default order as plain text,
	 * which is the layout the plugin has always sent. The `vstrb_guest_email` filter lets
	 * an extension rebuild subject/body (optionally HTML with a plain-text alternative).
	 *
	 * @param string $type      Key of guest_email_types().
	 * @param string $recipient Validated recipient.
	 * @param string $subject   Default subject (already translated to the booking locale).
	 * @param array  $blocks    Block key => plain text, in default order.
	 * @param object $booking   Booking row.
	 * @param array  $tokens    Extra placeholder values (token => value).
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function send_guest_mail($type, $recipient, $subject, array $blocks, $booking, array $tokens = []) {
		$blocks = array_map(static function ($text) { return trim((string) $text); }, $blocks);
		$blocks = array_filter($blocks, static function ($text) { return $text !== ''; });
		$tokens = array_merge([
			'guest_name' => trim((string) ($booking->customer_name ?? '')),
			'unit' => get_the_title((int) ($booking->unit_id ?? 0)),
			'date_from' => self::safe_text($booking->date_from ?? ''),
			'date_to' => self::safe_text($booking->date_to ?? ''),
			'total_price' => self::format_money($booking->total_price ?? 0, $booking->currency ?? ''),
			'portal_url' => '',
			'site_name' => wp_specialchars_decode((string) get_bloginfo('name'), ENT_QUOTES),
			'booking_id' => (string) (int) ($booking->id ?? 0),
		], $tokens);
		$mail = apply_filters('vstrb_guest_email', [
			'subject' => $subject,
			'message' => implode("\n\n", $blocks),
			'headers' => [],
			'html' => false,
			'alt_body' => '',
		], (string) $type, [
			'blocks' => $blocks,
			'tokens' => $tokens,
			'booking' => $booking,
			'recipient' => $recipient,
			'locale' => function_exists('determine_locale') ? determine_locale() : get_locale(),
		]);
		if (!is_array($mail) || !isset($mail['subject'], $mail['message'])) {
			$mail = ['subject' => $subject, 'message' => implode("\n\n", $blocks), 'headers' => [], 'html' => false, 'alt_body' => ''];
		}
		return self::dispatch_mail($recipient, $mail);
	}

	/**
	 * Send an assembled mail array (subject, message, headers, html, alt_body) through wp_mail().
	 *
	 * @return bool Whether wp_mail accepted the message.
	 */
	public static function dispatch_mail($recipient, array $mail) {
		$headers = isset($mail['headers']) && is_array($mail['headers']) ? $mail['headers'] : [];
		$alt_body = '';
		if (!empty($mail['html'])) {
			$headers[] = 'Content-Type: text/html; charset=UTF-8';
			$alt_body = (string) ($mail['alt_body'] ?? '');
		}
		$set_alt_body = null;
		if ($alt_body !== '') {
			$set_alt_body = static function ($phpmailer) use ($alt_body) { $phpmailer->AltBody = $alt_body; };
			add_action('phpmailer_init', $set_alt_body);
		}
		$sent = $headers ? wp_mail($recipient, (string) $mail['subject'], (string) $mail['message'], $headers) : wp_mail($recipient, (string) $mail['subject'], (string) $mail['message']);
		if ($set_alt_body) {
			remove_action('phpmailer_init', $set_alt_body);
		}
		return (bool) $sent;
	}

	/**
	 * Normalize a comma-separated list of reminder offsets, in days.
	 *
	 * @param mixed $value Raw setting value.
	 * @return string Sanitized, sorted comma-separated day offsets.
	 */
	public static function sanitize_reminder_days($value) {
		if (is_array($value) || is_object($value)) {
			return '';
		}
		$days = [];
		foreach (preg_split('/[\\s,;]+/', (string) $value) as $part) {
			$part = trim($part);
			if ($part === '' || !preg_match('/^\\d+$/', $part)) {
				continue;
			}
			$day = (int) $part;
			if ($day >= 1 && $day <= 365) {
				$days[$day] = $day;
			}
		}
		ksort($days, SORT_NUMERIC);
		return implode(',', array_slice(array_values($days), 0, 12));
	}

	public static function sanitize_unpaid_reminder_methods($methods) {
		$allowed = ['card', 'bank_transfer', 'cash', 'manual'];
		if (!is_array($methods)) {
			return [];
		}
		$methods = array_map(static function($method) {
			return sanitize_key((string) $method);
		}, $methods);
		return array_values(array_intersect($allowed, array_unique($methods)));
	}

	public static function unpaid_reminder_methods() {
		$methods = get_option('vstrb_unpaid_reminder_methods', null);
		if ($methods === null) {
			return ['card', 'bank_transfer', 'cash', 'manual'];
		}
		return self::sanitize_unpaid_reminder_methods($methods);
	}

	public static function configured_guest_reminder_days() {
		if (get_option('vstrb_payment_collection_days', null) !== null) {
			$raw_days = get_option('vstrb_payment_collection_days', '');
		} else {
			// Preserve the previous balance-request day while upgrading old installations.
			$legacy_days = self::sanitize_reminder_days(get_option('vstrb_unpaid_guest_reminder_days', ''));
			$legacy_balance_day = min(365, max(1, absint(get_option('vstrb_payment_balance_due_days', 7))));
			$raw_days = $legacy_days === '' ? (string) $legacy_balance_day : $legacy_days . ',' . $legacy_balance_day;
		}
		$normalized = self::sanitize_reminder_days($raw_days);
		return $normalized === '' ? [] : array_map('intval', explode(',', $normalized));
	}

	private static function due_reminder_day(array $configured_days, $days_until_arrival) {
		$due = array_values(array_filter($configured_days, static function($days) use ($days_until_arrival) {
			return (int) $days >= (int) $days_until_arrival;
		}));
		return $due ? min($due) : 0;
	}

	private static function unpaid_reminder_sent_key($audience, $days, $email = '') {
		$email = strtolower(sanitize_email((string) $email));
		$suffix = $email !== '' ? '_' . md5($email) : '';
		return 'unpaid_' . sanitize_key((string) $audience) . '_reminder_' . max(0, (int) $days) . 'd' . $suffix . '_sent_at';
	}

	private static function normalize_locale_code($locale) {
		$locale = strtolower(trim((string) $locale));
		$locale = str_replace('-', '_', $locale);
		if (preg_match('/^([a-z]{2})/', $locale, $m)) {
			return $m[1];
		}
		return '';
	}

	private static function resolve_wp_locale($locale) {
		$locale = sanitize_text_field((string) $locale);
		$locale = str_replace('-', '_', $locale);
		if ($locale === '') {
			return '';
		}
		if (function_exists('PLL') && PLL()->model) {
			$lang = PLL()->model->get_language($locale);
			if ($lang && !empty($lang->locale)) {
				return (string) $lang->locale;
			}
		}
		if (preg_match('/^[a-z]{2}_[A-Z]{2}$/', $locale)) {
			return $locale;
		}
		$map = [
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
		$key = strtolower(substr($locale, 0, 2));
		return $map[$key] ?? $locale;
	}

	private static function load_textdomain_for_locale($locale) {
		$locale = sanitize_text_field((string) $locale);
		if ($locale === '') {
			return;
		}
		$domain = 'vachr-short-term-rental-reservations';
		$mofile = VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
		if (is_readable($mofile)) {
			unload_textdomain($domain, true);
			load_textdomain($domain, $mofile);
		}
	}

	public static function switch_to_booking_locale($booking) {
		$booking_id = (int) ($booking->id ?? 0);
		$locale = $booking_id > 0 ? self::get_booking_meta_value($booking_id, 'invoice_language') : '';
		if ($locale === '' && $booking_id > 0) {
			$locale = self::get_booking_meta_value($booking_id, 'customer_locale');
		}
		$locale = self::resolve_wp_locale($locale);
		if ($locale !== '' && function_exists('switch_to_locale') && switch_to_locale($locale)) {
			self::load_textdomain_for_locale($locale);
			return true;
		}
		return false;
	}

	public static function restore_booking_locale($switched) {
		if ($switched && function_exists('restore_previous_locale')) {
			restore_previous_locale();
			self::load_textdomain_for_locale(get_locale());
		}
	}

	private static function plain_text_value($value) {
		$value = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$value = str_replace("\xc2\xa0", ' ', $value);
		return $value;
	}

	private static function build_unit_placeholder_values($unit_id, $locale = '', $booking = null) {
		$unit_id = (int) $unit_id;
		$lang = self::normalize_locale_code($locale);
		$supplier_account = VSTRB_Payment_QR::supplier_account_details($booking ? (string) ($booking->currency ?? '') : '', $booking ? VSTRB_Payment_QR::booking_country($booking) : '');
		$guest_name = '';
		if ($booking) {
			$guest_name = trim((string) ($booking->customer_name ?? '') . ' ' . (string) ($booking->customer_lastname ?? ''));
		}
		$values = [
			'apartment_id' => (string) $unit_id,
			'apartment_name' => get_the_title($unit_id),
			'unit_id' => (string) $unit_id,
			'unit_name' => get_the_title($unit_id),
			'site_name' => get_bloginfo('name'),
			'checkin_time' => (string) get_post_meta($unit_id, '_vstrb_checkin', true),
			'checkout_time' => (string) get_post_meta($unit_id, '_vstrb_checkout', true),
			'capacity' => (string) get_post_meta($unit_id, '_vstrb_capacity', true),
			'booking_id' => $booking ? (string) (int) ($booking->id ?? 0) : '',
			'guest_name' => $guest_name,
			'guest_first_name' => $booking ? (string) ($booking->customer_name ?? '') : '',
			'guest_last_name' => $booking ? (string) ($booking->customer_lastname ?? '') : '',
			'guest_email' => $booking ? (string) ($booking->customer_email ?? '') : '',
			'date_from' => $booking ? (string) ($booking->date_from ?? '') : '',
			'date_to' => $booking ? (string) ($booking->date_to ?? '') : '',
			'iban' => (string) ($supplier_account['iban'] ?? ''),
			'bank_account' => (string) ($supplier_account['account_number'] ?? ''),
			'account_number' => (string) ($supplier_account['account_number'] ?? ''),
			'account_country' => (string) ($supplier_account['country'] ?? ''),
		];
		if ($booking && !empty($booking->id) && class_exists('VSTRB_Guest_Portal')) {
			$values['guest_portal_url'] = VSTRB_Guest_Portal::url_for_booking($booking);
		}
		if ($booking && !empty($booking->id)) {
			$payment_amount = self::safe_text(self::get_booking_meta_value((int) $booking->id, 'payment_amount_due'));
			$payment_currency = self::safe_text(self::get_booking_meta_value((int) $booking->id, 'payment_currency'));
			$values['invoice_number'] = self::safe_text(self::get_booking_meta_value((int) $booking->id, 'invoice_number'));
			$values['payment_reference'] = self::safe_text(self::get_booking_meta_value((int) $booking->id, 'payment_reference'));
			$values['payment_amount'] = $payment_amount;
			$values['payment_amount_due'] = $payment_amount;
			$values['payment_currency'] = $payment_currency !== '' ? $payment_currency : (string) ($booking->currency ?? '');
			$values['total'] = (string) ($booking->total_price ?? '');
			$values['total_price'] = (string) ($booking->total_price ?? '');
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

	private static function apply_unit_placeholders($content, $unit_id, $locale = '', $booking = null) {
		$content = (string) $content;
		if ($content === '' || strpos($content, '{{') === false) {
			return $content;
		}
		$values = self::build_unit_placeholder_values($unit_id, $locale, $booking);
		return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)(?:\|([^}]*))?\s*\}\}/', static function($m) use ($values) {
			$key = strtolower((string) ($m[1] ?? ''));
			if (array_key_exists($key, $values) && $values[$key] !== '') {
				return (string) $values[$key];
			}
			return isset($m[2]) ? (string) $m[2] : '';
		}, $content);
	}

	private static function html_to_plain($html) {
		$html = (string) $html;
		$html = preg_replace('/<\s*br\s*\/?>/i', "\n", $html);
		$html = preg_replace('/<\/\s*(p|div|li|h[1-6])\s*>/i', "\n", $html);
		$text = wp_strip_all_tags($html);
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace("/[ \t]+\n/", "\n", $text);
		$text = preg_replace("/\n{3,}/", "\n\n", $text);
		return trim((string) $text);
	}

	private static function get_booking_meta_value($booking_id, $meta_key) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = self::safe_text($meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return '';
		}
		return (string) $wpdb->get_var($wpdb->prepare(
			"SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1",
			$booking_id,
			$meta_key
		));
	}

	private static function add_booking_meta_value($booking_id, $meta_key, $meta_value) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = self::safe_text($meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return false;
		}
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		return false !== $wpdb->insert($t['booking_meta'], [
			'booking_id' => $booking_id,
			'meta_key' => $meta_key,
			'meta_value' => (string) $meta_value,
		], ['%d', '%s', '%s']);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	}

	private static function upsert_booking_meta_value($booking_id, $meta_key, $meta_value) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = self::safe_text($meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return false;
		}
		$existing_id = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1",
			$booking_id,
			$meta_key
		));
		if ($existing_id > 0) {
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Plugin custom meta table update by primary key.
			$updated = $wpdb->update($t['booking_meta'], ['meta_value' => (string) $meta_value], ['id' => $existing_id], ['%s'], ['%d']);
			// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			return false !== $updated;
		}
		return self::add_booking_meta_value($booking_id, $meta_key, $meta_value);
	}

	private static function resolve_unit_content($unit_id, $field, $locale = '', $booking = null) {
		$unit_id = (int) $unit_id;
		$lang = self::normalize_locale_code($locale);
		if ($lang === '') {
			$lang = self::normalize_locale_code(get_locale());
		}
		$field = in_array($field, ['description', 'amenities', 'instructions', 'bank_transfer_instructions', 'departure_instructions'], true) ? $field : 'instructions';
		$meta_map = [
			'description' => '_vstrb_description_i18n',
			'amenities' => '_vstrb_amenities_i18n',
			'instructions' => '_vstrb_instructions_i18n',
			'bank_transfer_instructions' => '_vstrb_bank_transfer_instructions_i18n',
			'departure_instructions' => '_vstrb_departure_instructions_i18n',
		];
		$template_map = [
			'description' => '_vstrb_description_template_id',
			'amenities' => '_vstrb_amenities_template_id',
			'instructions' => '_vstrb_instructions_template_id',
			'bank_transfer_instructions' => '_vstrb_bank_transfer_instructions_template_id',
			'departure_instructions' => '_vstrb_departure_instructions_template_id',
		];

		$values = get_post_meta($unit_id, $meta_map[$field], true);
		if (is_array($values)) {
			if ($lang !== '' && !empty($values[$lang])) {
				return self::html_to_plain(self::apply_unit_placeholders($values[$lang], $unit_id, $lang, $booking));
			}
			foreach ($values as $value) {
				if (trim(wp_strip_all_tags((string) $value)) !== '') {
					return self::html_to_plain(self::apply_unit_placeholders($value, $unit_id, $lang, $booking));
				}
			}
		}

		$template_id = (string) get_post_meta($unit_id, $template_map[$field], true);
		$templates = get_option('vstrb_unit_content_templates', []);
		if ($template_id !== '' && is_array($templates) && isset($templates[$template_id]) && is_array($templates[$template_id])) {
			$template_values = $templates[$template_id][$field] ?? [];
			if (is_array($template_values)) {
				if ($lang !== '' && !empty($template_values[$lang])) {
					return self::html_to_plain(self::apply_unit_placeholders($template_values[$lang], $unit_id, $lang, $booking));
				}
				foreach ($template_values as $value) {
					if (trim(wp_strip_all_tags((string) $value)) !== '') {
						return self::html_to_plain(self::apply_unit_placeholders($value, $unit_id, $lang, $booking));
					}
				}
			}
		}

		if ($field === 'instructions') {
			return self::html_to_plain(self::apply_unit_placeholders(get_post_meta($unit_id, '_vstrb_instructions', true), $unit_id, $lang, $booking));
		}
		if ($field === 'description') {
			$post = get_post($unit_id);
			return $post ? self::html_to_plain(self::apply_unit_placeholders($post->post_content, $unit_id, $lang, $booking)) : '';
		}
		if ($field === 'bank_transfer_instructions') {
			return self::html_to_plain(self::apply_unit_placeholders(get_option('vstrb_payment_bank_details', ''), $unit_id, $lang, $booking));
		}
		return '';
	}

	/** Clear cached notification/offer data after a reservation or its details change. */
	public static function invalidate_booking_cache($booking_id) {
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return;
		}
		wp_cache_delete('vstrb_booking_' . $booking_id, 'vstrb_emails');
		wp_cache_delete('vstrb_booking_details_' . $booking_id, 'vstrb_emails');
	}

	private static function get_booking_cached($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return null;
		}

		$cache_key = 'vstrb_booking_' . $booking_id;
		$booking = wp_cache_get($cache_key, 'vstrb_emails');
		if (false !== $booking) {
			return $booking;
		}

		$bookings_table = self::safe_table_name($t['bookings'] ?? '');
		if ($bookings_table === '') {
			return null;
		}

		$booking = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$bookings_table} WHERE id = %d",
				$booking_id
			)
		);
		wp_cache_set($cache_key, $booking, 'vstrb_emails', 300);
		return $booking;
	}

	private static function get_booking_details_cached($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return ['services' => [], 'meta' => []];
		}

		$cache_key = 'vstrb_booking_details_' . $booking_id;
		$details = wp_cache_get($cache_key, 'vstrb_emails');
		if (false !== $details && is_array($details)) {
			return $details;
		}

		$booking_services_table = self::safe_table_name($t['booking_services'] ?? '');
		$services_table = self::safe_table_name($t['services'] ?? '');
		$booking_meta_table = self::safe_table_name($t['booking_meta'] ?? '');
		$child_ages_table = self::safe_table_name($t['booking_child_ages'] ?? '');
		if ($booking_services_table === '' || $services_table === '' || $booking_meta_table === '' || $child_ages_table === '') {
			return ['services' => [], 'meta' => []];
		}

		$services = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT bs.service_id, bs.qty, bs.price, s.name AS service_name
				 FROM {$booking_services_table} bs
				 LEFT JOIN {$services_table} s ON s.id = bs.service_id
				 WHERE bs.booking_id = %d
				 ORDER BY bs.service_id ASC",
				$booking_id
			),
			ARRAY_A
		);

		$meta = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, meta_value
				 FROM {$booking_meta_table}
				 WHERE booking_id = %d
				 ORDER BY id ASC",
				$booking_id
			),
			ARRAY_A
		);
		$child_ages = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT age FROM {$child_ages_table} WHERE booking_id = %d ORDER BY child_index ASC",
				$booking_id
			)
		);

		$details = [
			'services' => is_array($services) ? $services : [],
			'meta' => is_array($meta) ? $meta : [],
			'child_ages' => is_array($child_ages) ? array_map('intval', $child_ages) : [],
		];

		wp_cache_set($cache_key, $details, 'vstrb_emails', 300);
		return $details;
	}

	private static function booking_meta_map(array $meta_rows) {
		$out = [];
		foreach ($meta_rows as $meta) {
			$key = isset($meta['meta_key']) ? self::safe_text($meta['meta_key']) : '';
			if ($key === '') {
				continue;
			}
			$out[$key] = isset($meta['meta_value']) ? (string) $meta['meta_value'] : '';
		}
		return $out;
	}

	private static function user_contact_field_keys() {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$table = self::safe_table_name($t['contact_fields'] ?? '');
		if ($table === '') {
			return [];
		}
		$cache_key = 'vstrb_contact_field_keys';
		$keys = wp_cache_get($cache_key, 'vstrb_emails');
		if (!is_array($keys)) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_col("SELECT field_key FROM {$table}");
			$keys = array_fill_keys(array_map([__CLASS__, 'safe_text'], is_array($rows) ? $rows : []), true);
			wp_cache_set($cache_key, $keys, 'vstrb_emails', 300);
		}
		return $keys;
	}

	private static function is_internal_booking_meta_key($key) {
		$key = self::safe_text($key);
		$internal = [
			'arrival_instructions_sent_at',
			'departure_instructions_sent_at',
			'billing_enabled',
			'billing_name',
			'billing_company_id',
			'billing_vat_id',
			'billing_street',
			'billing_city',
			'billing_zip',
			'billing_country',
			'customer_locale',
			'discount_code',
			'discount_code_amount',
			'discount_code_currency',
			'discount_code_percent',
			'invoice_currency',
			'invoice_issued_at',
			'invoice_number',
			'invoice_paid_at',
			'invoice_status',
			'invoice_total',
			'payment_amount',
			'payment_amount_due',
			'payment_created_at',
			'payment_currency',
			'payment_gateway',
			'payment_gateway_error',
			'payment_gateway_intent_id',
			'payment_gateway_session_id',
			'payment_gateway_url',
			'payment_method',
			'payment_paid_at',
			'payment_provider',
			'payment_reference',
			'payment_status',
			'price_breakdown',
			'price_offer_include_payment_details',
			'price_offer_note',
			'price_offer_recipient',
			'price_offer_sent_at',
			'price_offer_token',
			'price_offer_updated_at',
			'refundable_deposit',
			'total_with_deposit',
		];
		return in_array($key, $internal, true);
	}

	private static function format_qty($value) {
		$value = (float) $value;
		if (abs($value - round($value)) < 0.00001) {
			return self::plain_text_value(number_format_i18n($value, 0));
		}
		return self::plain_text_value(number_format_i18n($value, 2));
	}

	private static function format_money($amount, $currency) {
		return self::plain_text_value(number_format_i18n((float) $amount, 2)) . ' ' . self::safe_text($currency);
	}

	private static function build_price_breakdown_block($booking, array $meta_map) {
		$raw = (string) ($meta_map['price_breakdown'] ?? '');
		$data = $raw !== '' ? json_decode($raw, true) : null;
		if (!is_array($data)) {
			return '';
		}

		$currency = self::safe_text($data['currency'] ?? ($booking->currency ?? ''));
		$nights = (int) ($data['nights'] ?? 0);
		$base = (float) ($data['base'] ?? 0);
		$services_total = (float) ($data['services_total'] ?? 0);
		$discount = (float) ($data['discount_total'] ?? 0);
		$discount_code = self::safe_text($data['discount_code'] ?? '');
		$surcharge = (float) ($data['surcharge_total'] ?? 0);
		$deposit = (float) ($data['refundable_deposit'] ?? 0);
		$total = (float) ($data['total'] ?? ($booking->total_price ?? 0));
		$services = isset($data['services']) && is_array($data['services']) ? $data['services'] : [];
		$discount_lines = isset($data['discount_lines']) && is_array($data['discount_lines']) ? $data['discount_lines'] : [];
		$surcharge_lines = isset($data['surcharge_lines']) && is_array($data['surcharge_lines']) ? $data['surcharge_lines'] : [];

		$block = '- ' . __('Nights', 'vachr-short-term-rental-reservations') . ': ' . $nights . "\n";
		$block .= '- ' . __('Accommodation', 'vachr-short-term-rental-reservations') . ': ' . self::format_money($base, $currency) . "\n";
		if ($discount_code !== '') {
			$block .= '- ' . __('Discount code', 'vachr-short-term-rental-reservations') . ': ' . $discount_code . "\n";
		}

		if ($services_total > 0 || !empty($services)) {
			$block .= '- ' . __('Services', 'vachr-short-term-rental-reservations') . ': ' . self::format_money($services_total, $currency) . "\n";
			foreach ($services as $service) {
				if (!is_array($service)) {
					continue;
				}
				$name = self::safe_text($service['name'] ?? '');
				$qty = self::format_qty($service['qty'] ?? 0);
				$unit = self::format_money($service['unit_price'] ?? 0, $currency);
				$line_total = self::format_money($service['total'] ?? 0, $currency);
				$block .= '  - ' . $name . ' (' . $qty . ' x ' . $unit . '): ' . $line_total . "\n";
				foreach ((array) ($service['details'] ?? []) as $detail) {
					if (!is_array($detail)) {
						continue;
					}
					$percent = (float) ($detail['percent'] ?? 0);
					$per_person = ((float) ($detail['qty'] ?? 0)) / max(1, (int) ($detail['persons'] ?? 1));
					$block .= '      - ' . self::safe_text($detail['label'] ?? '') . ': ' . (int) ($detail['persons'] ?? 0) . ' x ' . self::format_qty($per_person) . ' x ' . self::format_money($detail['unit_price'] ?? 0, $currency) . ($percent > 0 ? ' -' . self::format_qty($percent) . ' %' : '') . ': ' . self::format_money($detail['total'] ?? 0, $currency) . "\n";
				}
			}
		}

		if ($discount > 0) {
			$block .= '- ' . __('Discount', 'vachr-short-term-rental-reservations') . ': -' . self::format_money($discount, $currency) . "\n";
			foreach ($discount_lines as $line) {
				if (!is_array($line)) {
					continue;
				}
				$label = self::safe_text($line['label'] ?? __('Discount', 'vachr-short-term-rental-reservations'));
				$block .= '  - ' . $label . ': -' . self::format_money($line['amount'] ?? 0, $currency) . "\n";
			}
		}

		if ($surcharge > 0) {
			$block .= '- ' . __('Surcharge', 'vachr-short-term-rental-reservations') . ': +' . self::format_money($surcharge, $currency) . "\n";
			foreach ($surcharge_lines as $line) {
				if (!is_array($line)) {
					continue;
				}
				$label = self::safe_text($line['label'] ?? __('Surcharge', 'vachr-short-term-rental-reservations'));
				$block .= '  - ' . $label . ': +' . self::format_money($line['amount'] ?? 0, $currency) . "\n";
			}
		}

		$block .= '- ' . __('Final total', 'vachr-short-term-rental-reservations') . ': ' . self::format_money($total, $currency) . "\n";
		if ($deposit > 0) {
			$block .= '- ' . __('Refundable deposit', 'vachr-short-term-rental-reservations') . ': +' . self::format_money($deposit, $currency) . "\n";
		}

		return rtrim($block);
	}

	private static function build_payment_instructions_block($booking, array $meta_map, $prefer_portal = false) {
		$payment_method = self::safe_text($meta_map['payment_method'] ?? '');
		$payment_status = self::safe_text($meta_map['payment_status'] ?? '');
		if ($payment_method === 'card') {
			if ($payment_status === 'paid') {
				return '';
			}
			// The guest portal link in the same email already lets the guest pay by card.
			if ($prefer_portal && VSTRB_Guest_Portal::url_for_booking($booking) !== '') {
				return '';
			}
			$payment_url = esc_url_raw((string) ($meta_map['payment_gateway_url'] ?? ''));
			if ($payment_url === '') {
				return '';
			}
			$amount = self::safe_text($meta_map['payment_amount_due'] ?? '');
			$currency = self::safe_text($meta_map['payment_currency'] ?? ($booking->currency ?? ''));
			$block = __('Payment Instructions', 'vachr-short-term-rental-reservations') . ":\n";
			if ($amount !== '') {
				$block .= __('Amount to pay:', 'vachr-short-term-rental-reservations') . ' ' . $amount . ($currency !== '' ? ' ' . $currency : '') . "\n";
			}
			$block .= __('If the card payment was not completed, use this link:', 'vachr-short-term-rental-reservations') . "\n";
			$block .= __('Pay by card:', 'vachr-short-term-rental-reservations') . ' ' . $payment_url . "\n";
			return rtrim($block);
		}

		if ($payment_method === 'bank_transfer') {
			$locale = (string) ($meta_map['customer_locale'] ?? '');
			$bank_instructions = self::resolve_unit_content((int) $booking->unit_id, 'bank_transfer_instructions', $locale, $booking);
			if ($bank_instructions !== '') {
				return __('Bank Transfer Instructions', 'vachr-short-term-rental-reservations') . ":\n" . $bank_instructions;
			}
		}

		return '';
	}

	private static function build_summary_block($booking) {
		if (!$booking || empty($booking->id)) {
			return '';
		}

		$details = self::get_booking_details_cached((int) $booking->id);
		$services = $details['services'] ?? [];
		$meta_rows = $details['meta'] ?? [];
		$child_ages = $details['child_ages'] ?? [];
		$meta_map = self::booking_meta_map($meta_rows);
		$note = trim(self::safe_text($booking->note ?? ''));
		$price_breakdown = self::build_price_breakdown_block($booking, $meta_map);

		if ($price_breakdown === '' && empty($services) && empty($meta_rows) && empty($child_ages) && $note === '') {
			return '';
		}

		$summary = __("Summary:", 'vachr-short-term-rental-reservations') . "\n";
		$has_summary_content = false;

		if ($price_breakdown !== '') {
			$summary .= $price_breakdown . "\n";
			$has_summary_content = true;
		} elseif (!empty($services)) {
			$summary .= __("Selected Services:", 'vachr-short-term-rental-reservations') . "\n";
			foreach ($services as $service) {
				$service_name = !empty($service['service_name']) ? self::safe_text($service['service_name']) : sprintf('#%d', (int) ($service['service_id'] ?? 0));
				$qty = self::format_qty($service['qty'] ?? 0);
				$price = self::format_money($service['price'] ?? 0, $booking->currency ?? '');
				$line_total = self::format_money((float) ($service['qty'] ?? 0) * (float) ($service['price'] ?? 0), $booking->currency ?? '');
				$summary .= sprintf('- %s: %s x %s = %s', $service_name, $qty, $price, $line_total) . "\n";
			}
			$has_summary_content = true;
		}

		if (!empty($child_ages)) {
			$summary .= __('Children ages:', 'vachr-short-term-rental-reservations') . ' ' . implode(', ', array_map(static function ($age) {
				return (int) $age . ' ' . __('years', 'vachr-short-term-rental-reservations');
			}, $child_ages)) . "\n";
			$has_summary_content = true;
		}

		if (!empty($meta_rows)) {
			$custom_lines = [];
			foreach ($meta_rows as $meta) {
				$key = isset($meta['meta_key']) ? self::safe_text($meta['meta_key']) : '';
				$val = isset($meta['meta_value']) ? self::safe_text($meta['meta_value']) : '';
				if ($key === '' || $val === '' || self::is_internal_booking_meta_key($key) || !isset(self::user_contact_field_keys()[$key])) {
					continue;
				}
				$custom_lines[] = sprintf('- %s: %s', $key, $val);
			}
			if (!empty($custom_lines)) {
				$summary .= __("Custom Contact Fields:", 'vachr-short-term-rental-reservations') . "\n";
				$summary .= implode("\n", $custom_lines) . "\n";
				$has_summary_content = true;
			}
		}

		if ($note !== '') {
			$summary .= __("Note:", 'vachr-short-term-rental-reservations') . " " . $note . "\n";
			$has_summary_content = true;
		}

		return $has_summary_content ? rtrim($summary) : '';
	}

	private static function build_guest_count_block($booking) {
		if (!$booking) return '';
		$details = self::get_booking_details_cached((int) ($booking->id ?? 0));
		$ages = $details['child_ages'] ?? [];
		$block = __('Guests:', 'vachr-short-term-rental-reservations') . ' ' . (int) ($booking->guests ?? 1) . "\n";
		$block .= __('Adults', 'vachr-short-term-rental-reservations') . ': ' . (int) ($booking->adults ?? $booking->guests ?? 1) . "\n";
		$block .= __('Children', 'vachr-short-term-rental-reservations') . ': ' . (int) ($booking->children ?? 0);
		if (!empty($ages)) {
			$block .= "\n" . __('Children ages:', 'vachr-short-term-rental-reservations') . ' ' . implode(', ', array_map(static function ($age) {
				return (int) $age . ' ' . __('years', 'vachr-short-term-rental-reservations');
			}, $ages));
		}
		return $block;
	}

	private static function get_price_offer_token($booking_id) {
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return '';
		}
		$token = self::get_booking_meta_value($booking_id, 'price_offer_token');
		if (preg_match('/^[a-z0-9]{32,64}$/', $token)) {
			return $token;
		}
		$token = strtolower(preg_replace('/[^a-z0-9]/i', '', wp_generate_password(40, false, false)));
		self::upsert_booking_meta_value($booking_id, 'price_offer_token', $token);
		return $token;
	}

	public static function price_offer_url($booking_id) {
		$booking_id = (int) $booking_id;
		if ($booking_id <= 0) {
			return '';
		}
		$token = self::get_price_offer_token($booking_id);
		if ($token === '') {
			return '';
		}
		return add_query_arg(
			[
				'vstrb_price_offer' => $booking_id,
				'token' => $token,
			],
			home_url('/')
		);
	}

	public static function maybe_render_price_offer_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public read-only price offer URL is protected by a one-time token.
		$booking_id = isset($_GET['vstrb_price_offer']) ? (int) sanitize_text_field(wp_unslash($_GET['vstrb_price_offer'])) : 0;
		$token = isset($_GET['token']) ? sanitize_text_field(wp_unslash($_GET['token'])) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ($booking_id <= 0 || $token === '') {
			return;
		}
		$stored_token = self::get_booking_meta_value($booking_id, 'price_offer_token');
		if ($stored_token === '' || !hash_equals((string) $stored_token, (string) $token)) {
			status_header(404);
			wp_die(esc_html__('Price offer not found.', 'vachr-short-term-rental-reservations'));
		}
		$booking = self::get_booking_cached($booking_id);
		if (!$booking) {
			status_header(404);
			wp_die(esc_html__('Price offer not found.', 'vachr-short-term-rental-reservations'));
		}

		$unit_title = get_the_title((int) $booking->unit_id);
		$summary_block = self::build_summary_block($booking);
		$note = self::get_booking_meta_value($booking_id, 'price_offer_note');
		$details = self::get_booking_details_cached($booking_id);
		$meta_map = self::booking_meta_map($details['meta'] ?? []);
		$locale = (string) ($meta_map['customer_locale'] ?? '');
		$display_total = (float) ($booking->total_price ?? 0);
		$display_currency = (string) ($booking->currency ?? '');
		$include_payment_details = ((string) ($meta_map['price_offer_include_payment_details'] ?? '') === '1');
		$payment_status = self::safe_text($meta_map['payment_status'] ?? '');
		$payment_url = ($include_payment_details && $payment_status !== 'paid') ? esc_url_raw((string) ($meta_map['payment_gateway_url'] ?? '')) : '';
		$bank_instructions = $include_payment_details ? self::resolve_unit_content((int) $booking->unit_id, 'bank_transfer_instructions', $locale, $booking) : '';
		$invoice_number = self::safe_text($meta_map['invoice_number'] ?? '');
		$payment_amount_due = (float) self::safe_text($meta_map['payment_amount_due'] ?? '');
		if ($payment_amount_due <= 0) {
			$payment_amount_due = $display_total;
		}
		$payment_qr_payload = $include_payment_details
			? VSTRB_Payment_QR::payload(
				$payment_amount_due,
				$display_currency,
				$invoice_number,
				'',
				VSTRB_Payment_QR::booking_country($booking)
			)
			: '';
		/* translators: %s: rental unit title. */
		$title = sprintf(__('Price Offer: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		status_header(200);
		nocache_headers();
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo('charset'); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html($title); ?></title>
			<?php wp_head(); ?>
			<style>
				body.vstrb-price-offer-page{background:#f6f7f7;color:#1d2327;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;margin:0}
				.vstrb-price-offer-wrap{max-width:760px;margin:32px auto;padding:24px;background:#fff;border:1px solid #dcdcde}
				.vstrb-price-offer-wrap h1{margin:0 0 16px;font-size:28px;line-height:1.25}
				.vstrb-price-offer-meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:18px 0}
				.vstrb-price-offer-meta div,.vstrb-price-offer-summary,.vstrb-price-offer-note{background:#f6f7f7;padding:12px;border:1px solid #dcdcde}
				.vstrb-price-offer-total{font-size:24px;font-weight:700;margin:20px 0}
				.vstrb-price-offer-links{display:flex;flex-wrap:wrap;gap:10px;margin:18px 0}
				.vstrb-price-offer-link{display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;background:#2271b1;color:#fff;text-decoration:none;border-radius:3px;font-weight:600}
				.vstrb-price-offer-link:hover,.vstrb-price-offer-link:focus{background:#135e96;color:#fff}
				.vstrb-price-offer-link.secondary{background:#f6f7f7;color:#1d2327;border:1px solid #c3c4c7}
				.vstrb-price-offer-link.secondary:hover,.vstrb-price-offer-link.secondary:focus{background:#fff;color:#1d2327}
				.vstrb-price-offer-summary pre{white-space:pre-wrap;font-family:inherit;margin:0;line-height:1.55}
				.vstrb-price-offer-bank{background:#f6f7f7;padding:12px;border:1px solid #dcdcde;margin-top:16px}
				.vstrb-price-offer-bank pre{white-space:pre-wrap;font-family:inherit;margin:8px 0 0;line-height:1.55}
				.vstrb-payment-qr-code img,.vstrb-payment-qr-code canvas{display:block;max-width:180px;height:auto}
			</style>
		</head>
		<body <?php body_class('vstrb-price-offer-page'); ?>>
			<main class="vstrb-price-offer-wrap">
				<h1><?php echo esc_html($title); ?></h1>
				<div class="vstrb-price-offer-meta">
					<div><strong><?php esc_html_e('Unit:', 'vachr-short-term-rental-reservations'); ?></strong><br><?php echo esc_html($unit_title); ?></div>
					<div><strong><?php esc_html_e('Dates:', 'vachr-short-term-rental-reservations'); ?></strong><br><?php echo esc_html(self::safe_text($booking->date_from ?? '') . ' - ' . self::safe_text($booking->date_to ?? '')); ?></div>
					<div><strong><?php esc_html_e('Guests:', 'vachr-short-term-rental-reservations'); ?></strong><br><?php echo (int) ($booking->guests ?? 1); ?></div>
				</div>
				<div class="vstrb-price-offer-total"><?php echo esc_html__('Total Price:', 'vachr-short-term-rental-reservations') . ' ' . esc_html(self::format_money($display_total, $display_currency)); ?></div>
				<div class="vstrb-price-offer-links">
					<?php if ($payment_url !== '') : ?>
						<a class="vstrb-price-offer-link" href="<?php echo esc_url($payment_url); ?>"><?php esc_html_e('Pay by card', 'vachr-short-term-rental-reservations'); ?></a>
					<?php endif; ?>
					<?php if (trim($bank_instructions) !== '' || $payment_qr_payload !== '') : ?>
						<a class="vstrb-price-offer-link secondary" href="#vstrb-bank-transfer"><?php esc_html_e('Bank transfer', 'vachr-short-term-rental-reservations'); ?></a>
					<?php endif; ?>
				</div>
				<?php if ($summary_block !== '') : ?>
					<section class="vstrb-price-offer-summary"><pre><?php echo esc_html($summary_block); ?></pre></section>
				<?php endif; ?>
				<?php if (trim($bank_instructions) !== '' || $payment_qr_payload !== '') : ?>
					<section id="vstrb-bank-transfer" class="vstrb-price-offer-bank">
						<strong><?php esc_html_e('Bank Transfer Instructions', 'vachr-short-term-rental-reservations'); ?></strong>
						<?php if (trim($bank_instructions) !== '') : ?>
							<pre><?php echo esc_html($bank_instructions); ?></pre>
						<?php endif; ?>
						<?php VSTRB_Payment_QR::render($payment_qr_payload); ?>
					</section>
				<?php endif; ?>
				<?php if (trim($note) !== '') : ?>
					<section class="vstrb-price-offer-note"><strong><?php esc_html_e('Note:', 'vachr-short-term-rental-reservations'); ?></strong><br><?php echo nl2br(esc_html($note)); ?></section>
				<?php endif; ?>
			</main>
			<?php wp_footer(); ?>
			<?php if ($payment_qr_payload !== '') VSTRB_Payment_QR::render_assets(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	private static function notify_staff_new_booking($booking) {
		if (!$booking || empty($booking->id)) {
			return;
		}
		$rules = VSTRB_Staff_Access::get_rules();
		if (empty($rules)) {
			return;
		}

		foreach ($rules as $rule) {
			if (!VSTRB_Staff_Access::wants_event($rule, 'new_booking')) {
				continue;
			}
			if (class_exists('VSTRB_Staff_Tasks') && VSTRB_Staff_Tasks::confirmation_required_for_rule($rule)) continue;
			$switched_locale = self::maybe_switch_staff_locale($rule);
			$unit_title = get_the_title((int) $booking->unit_id);
			/* translators: %s: apartment title */
			$subject = sprintf(__('New Booking: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: %s: apartment title */
			$message = sprintf(__('New booking received for %s', 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
			foreach (VSTRB_Staff_Access::booking_lines($booking, $rule) as $label => $value) {
				$message .= $label . ': ' . $value . "\n";
			}
			$message = self::append_staff_booking_link($message, $rule, (int) $booking->id);
			wp_mail($rule['email'], $subject, $message);
			self::maybe_restore_staff_locale($switched_locale);
		}
	}

	private static function staff_booking_page_url($rule, $booking_id) {
		$page_id = absint($rule['booking_page_id'] ?? 0);
		$url = ($page_id > 0 && get_post_type($page_id) === 'page') ? (string) get_permalink($page_id) : esc_url_raw((string) ($rule['booking_page_url'] ?? ''));
		if (!$booking_id || $url === '' || !wp_http_validate_url($url)) return '';
		return add_query_arg('vstrb_booking_id', (int) $booking_id, $url);
	}

	private static function append_staff_booking_link($message, $rule, $booking_id) {
		$url = self::staff_booking_page_url($rule, $booking_id);
		if ($url === '') return $message;
		return $message . "\n" . __('Open reservation:', 'vachr-short-term-rental-reservations') . "\n" . $url . "\n";
	}

	private static function maybe_switch_staff_locale($rule) {
		$locale = self::resolve_wp_locale(VSTRB_Staff_Access::locale($rule));
		if ($locale !== '' && function_exists('switch_to_locale') && switch_to_locale($locale)) {
			self::load_textdomain_for_locale($locale);
			return true;
		}
		return false;
	}

	private static function maybe_restore_staff_locale($switched) {
		if ($switched && function_exists('restore_previous_locale')) {
			restore_previous_locale();
			self::load_textdomain_for_locale(get_locale());
		}
	}

	private static function staff_event_sent_meta_key($event, $email) {
		$event = sanitize_key((string) $event);
		$email = strtolower(sanitize_email((string) $email));
		if ($event === '' || $email === '') {
			return '';
		}
		return 'staff_' . $event . '_notification_sent_' . md5($email);
	}

	private static function has_staff_event_been_sent($booking_id, $event, $email) {
		$meta_key = self::staff_event_sent_meta_key($event, $email);
		if ($meta_key === '') {
			return false;
		}
		if (self::get_booking_meta_value((int) $booking_id, $meta_key) !== '') {
			return true;
		}
		$legacy_key = $event === 'arrival' ? 'staff_arrival_notification_sent_at' : 'staff_departure_notification_sent_at';
		return self::get_booking_meta_value((int) $booking_id, $legacy_key) !== '';
	}

	private static function mark_staff_event_sent($booking_id, $event, $email) {
		$meta_key = self::staff_event_sent_meta_key($event, $email);
		if ($meta_key === '') {
			return false;
		}
		return self::add_booking_meta_value((int) $booking_id, $meta_key, current_time('mysql'));
	}

	private static function staff_event_is_due($booking, $event, $rule, $today) {
		$date_field = $event === 'arrival' ? 'date_from' : 'date_to';
		$event_date = (string) ($booking->{$date_field} ?? '');
		if ($event_date === '' || $event_date < $today) {
			return false;
		}
		$days_before = VSTRB_Staff_Access::days_before($rule);
		$send_date = gmdate('Y-m-d', strtotime($event_date . ' -' . $days_before . ' days'));
		return $send_date <= $today;
	}

	private static function staff_max_days_before($rules, $event) {
		$max = 1;
		foreach ((array) $rules as $rule) {
			if (VSTRB_Staff_Access::wants_event($rule, $event)) {
				$max = max($max, VSTRB_Staff_Access::days_before($rule));
			}
		}
		return max(0, min(365, $max));
	}

	private static function staff_booking_status_where() {
		return "(b.status <> 'cancelled' AND (b.status <> 'blocked' OR b.source LIKE 'ical_%'))";
	}

	private static function staff_test_event_for_rule($rule) {
		foreach (['departure', 'arrival', 'new_booking', 'unpaid_payment', 'ical_cancelled'] as $event) {
			if (VSTRB_Staff_Access::wants_event($rule, $event)) {
				return $event;
			}
		}
		return '';
	}

	private static function find_staff_test_booking($event, $rule) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$today = current_time('Y-m-d');
		$status_where = self::staff_booking_status_where();

		if ($event === 'arrival' || $event === 'departure') {
			$date_field = $event === 'arrival' ? 'date_from' : 'date_to';
			$until = gmdate('Y-m-d', strtotime($today . ' +' . VSTRB_Staff_Access::days_before($rule) . ' days'));
			return $wpdb->get_row($wpdb->prepare(
				"SELECT b.*
				 FROM {$t['bookings']} b
				 WHERE {$status_where}
				   AND b.{$date_field} BETWEEN %s AND %s
				 ORDER BY b.{$date_field} ASC, b.id ASC
				 LIMIT 1",
				$today,
				$until
			));
		}
		if ($event === 'unpaid_payment') {
			$until = gmdate('Y-m-d', strtotime($today . ' +' . VSTRB_Staff_Access::days_before($rule) . ' days'));
			return $wpdb->get_row($wpdb->prepare(
				"SELECT b.*
				 FROM {$t['bookings']} b
				 LEFT JOIN {$t['booking_meta']} status_meta
				   ON status_meta.id = (SELECT MAX(m.id) FROM {$t['booking_meta']} m WHERE m.booking_id = b.id AND m.meta_key = 'payment_status')
				 WHERE b.status IN ('pending', 'confirmed')
				   AND b.source = 'direct'
				   AND b.date_from BETWEEN %s AND %s
				   AND COALESCE(status_meta.meta_value, '') <> 'paid'
				 ORDER BY b.date_from ASC, b.id ASC
				 LIMIT 1",
				$today,
				$until
			));
		}

		return $wpdb->get_row(
			"SELECT b.*
			 FROM {$t['bookings']} b
			 WHERE {$status_where}
			 ORDER BY b.date_from ASC, b.id ASC
			 LIMIT 1"
		);
	}

	private static function build_staff_booking_notification($booking, $rule, $event, $is_test = false) {
		$unit_title = get_the_title((int) $booking->unit_id);
		if ($event === 'departure') {
			/* translators: %s: apartment title */
			$subject = sprintf(__('Departure Reminder: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: 1: checkout date, 2: apartment title */
			$message = sprintf(__('Guests are checking out on %1$s for %2$s.', 'vachr-short-term-rental-reservations'), self::safe_text($booking->date_to ?? ''), $unit_title) . "\n\n";
		} elseif ($event === 'arrival') {
			/* translators: %s: apartment title */
			$subject = sprintf(__('Arrival Reminder: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: 1: check-in date, 2: apartment title */
			$message = sprintf(__('Guests are arriving on %1$s for %2$s.', 'vachr-short-term-rental-reservations'), self::safe_text($booking->date_from ?? ''), $unit_title) . "\n\n";
		} elseif ($event === 'ical_cancelled') {
			/* translators: %s: apartment title */
			$subject = sprintf(__('iCal Reservation Cancelled: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: %s: apartment title */
			$message = sprintf(__('An imported iCal reservation was cancelled for %s.', 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
		} elseif ($event === 'unpaid_payment') {
			/* translators: %s: apartment title */
			$subject = sprintf(__('Unpaid Reservation Payment: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: 1: reservation ID, 2: arrival date */
			$message = sprintf(__('Reservation #%1$d still has an unpaid payment. Arrival date: %2$s.', 'vachr-short-term-rental-reservations'), (int) $booking->id, self::safe_text($booking->date_from ?? '')) . "\n\n";
		} else {
			/* translators: %s: apartment title */
			$subject = sprintf(__('New Booking: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: %s: apartment title */
			$message = sprintf(__('New booking received for %s', 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
		}

		if ($is_test) {
			$subject = '[TEST] ' . $subject;
		}

		foreach (VSTRB_Staff_Access::booking_lines($booking, $rule) as $label => $value) {
			$message .= $label . ': ' . $value . "\n";
		}
		if ($event === 'unpaid_payment') {
			$details = self::get_booking_details_cached((int) $booking->id);
			$meta_map = self::booking_meta_map($details['meta'] ?? []);
			$payment_method = self::safe_text($meta_map['payment_method'] ?? '');
			$payment_method_labels = [
				'card' => __('Payment card', 'vachr-short-term-rental-reservations'),
				'bank_transfer' => __('Bank transfer', 'vachr-short-term-rental-reservations'),
				'cash' => __('Cash', 'vachr-short-term-rental-reservations'),
				'manual' => __('Manual payment', 'vachr-short-term-rental-reservations'),
			];
			if ($payment_method !== '') {
				$message .= __('Payment method:', 'vachr-short-term-rental-reservations') . ' ' . ($payment_method_labels[$payment_method] ?? $payment_method) . "\n";
			}
			$amount = self::safe_text($meta_map['payment_amount_due'] ?? '');
			$currency = self::safe_text($meta_map['payment_currency'] ?? ($booking->currency ?? ''));
			if ($amount !== '') {
				$message .= __('Amount to pay:', 'vachr-short-term-rental-reservations') . ' ' . $amount . ($currency !== '' ? ' ' . $currency : '') . "\n";
			}
			$reference = self::safe_text($meta_map['payment_reference'] ?? '');
			if ($reference !== '') {
				$message .= __('Payment reference:', 'vachr-short-term-rental-reservations') . ' ' . $reference . "\n";
			}
		}
		$message = self::append_staff_booking_link($message, $rule, (int) $booking->id);

		return [$subject, $message];
	}

	public static function send_staff_notification_test($rule_text, $booking_id = 0) {
		$rules = VSTRB_Staff_Access::parse_rules_text((string) $rule_text);
		if (empty($rules)) {
			return [
				'ok' => false,
				'message' => __('No valid staff access rule found. Use email|fields|events|language|days_before.', 'vachr-short-term-rental-reservations'),
			];
		}

		$rule = $rules[0];
		$event = self::staff_test_event_for_rule($rule);
		if ($event === '') {
			return [
				'ok' => false,
				'message' => __('The rule does not contain a supported booking notification event.', 'vachr-short-term-rental-reservations'),
			];
		}

		$booking = $booking_id > 0 ? self::get_booking_cached((int) $booking_id) : self::find_staff_test_booking($event, $rule);
		if (!$booking || empty($booking->id)) {
			return [
				'ok' => false,
				'message' => __('No matching booking was found for this test. Enter a booking ID or choose a rule whose reminder date matches an upcoming booking.', 'vachr-short-term-rental-reservations'),
			];
		}

		if ((string) ($booking->status ?? '') === 'cancelled') {
			return [
				'ok' => false,
				'message' => __('The selected booking is cancelled, so no staff notification was sent.', 'vachr-short-term-rental-reservations'),
			];
		}

		$switched_locale = self::maybe_switch_staff_locale($rule);
		[$subject, $message] = self::build_staff_booking_notification($booking, $rule, $event, true);
		$sent = wp_mail($rule['email'], $subject, $message);
		self::maybe_restore_staff_locale($switched_locale);

		if (!$sent) {
			return [
				'ok' => false,
				'message' => sprintf(
					/* translators: 1: recipient email, 2: booking ID */
					__('Test notification could not be sent to %1$s for booking #%2$d. Check WordPress mail delivery/SMTP.', 'vachr-short-term-rental-reservations'),
					$rule['email'],
					(int) $booking->id
				),
			];
		}

		return [
			'ok' => true,
			'message' => sprintf(
				/* translators: 1: event name, 2: recipient email, 3: booking ID */
				__('Test %1$s notification sent to %2$s for booking #%3$d.', 'vachr-short-term-rental-reservations'),
				$event,
				$rule['email'],
				(int) $booking->id
			),
		];
	}

	private static function notify_staff_departure($booking, $today = '') {
		if (!$booking || empty($booking->id)) {
			return false;
		}
		$rules = VSTRB_Staff_Access::get_rules();
		if (empty($rules)) {
			return false;
		}

		$today = $today !== '' ? $today : current_time('Y-m-d');
		$sent_any = false;
		foreach ($rules as $rule) {
			if (!VSTRB_Staff_Access::wants_event($rule, 'departure')) {
				continue;
			}
			if (class_exists('VSTRB_Staff_Tasks') && VSTRB_Staff_Tasks::confirmation_required_for_rule($rule)) continue;
			if (!self::staff_event_is_due($booking, 'departure', $rule, $today) || self::has_staff_event_been_sent((int) $booking->id, 'departure', $rule['email'])) {
				continue;
			}
			$switched_locale = self::maybe_switch_staff_locale($rule);
			[$subject, $message] = self::build_staff_booking_notification($booking, $rule, 'departure');
			$sent = wp_mail($rule['email'], $subject, $message);
			if ($sent) {
				self::mark_staff_event_sent((int) $booking->id, 'departure', $rule['email']);
			}
			$sent_any = $sent || $sent_any;
			self::maybe_restore_staff_locale($switched_locale);
		}
		return $sent_any;
	}

	private static function notify_staff_arrival($booking, $today = '') {
		if (!$booking || empty($booking->id)) {
			return false;
		}
		$rules = VSTRB_Staff_Access::get_rules();
		if (empty($rules)) {
			return false;
		}

		$today = $today !== '' ? $today : current_time('Y-m-d');
		$sent_any = false;
		foreach ($rules as $rule) {
			if (!VSTRB_Staff_Access::wants_event($rule, 'arrival')) {
				continue;
			}
			if (class_exists('VSTRB_Staff_Tasks') && VSTRB_Staff_Tasks::confirmation_required_for_rule($rule)) continue;
			if (!self::staff_event_is_due($booking, 'arrival', $rule, $today) || self::has_staff_event_been_sent((int) $booking->id, 'arrival', $rule['email'])) {
				continue;
			}
			$switched_locale = self::maybe_switch_staff_locale($rule);
			[$subject, $message] = self::build_staff_booking_notification($booking, $rule, 'arrival');
			$sent = wp_mail($rule['email'], $subject, $message);
			if ($sent) {
				self::mark_staff_event_sent((int) $booking->id, 'arrival', $rule['email']);
			}
			$sent_any = $sent || $sent_any;
			self::maybe_restore_staff_locale($switched_locale);
		}
		return $sent_any;
	}

	private static function notify_staff_ical_cancelled($booking) {
		if (!$booking || empty($booking->id)) {
			return false;
		}
		$rules = VSTRB_Staff_Access::get_rules();
		if (empty($rules)) {
			return false;
		}

		$sent_any = false;
		foreach ($rules as $rule) {
			if (!VSTRB_Staff_Access::wants_event($rule, 'ical_cancelled')) {
				continue;
			}
			$switched_locale = self::maybe_switch_staff_locale($rule);
			$unit_title = get_the_title((int) $booking->unit_id);
			/* translators: %s: apartment title */
			$subject = sprintf(__('iCal Reservation Cancelled: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: %s: apartment title */
			$message = sprintf(__('An imported iCal reservation was cancelled for %s.', 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
			foreach (VSTRB_Staff_Access::booking_lines($booking, $rule) as $label => $value) {
				$message .= $label . ': ' . $value . "\n";
			}
			$message = self::append_staff_booking_link($message, $rule, (int) $booking->id);
			$sent = wp_mail($rule['email'], $subject, $message);
			$sent_any = $sent || $sent_any;
			self::maybe_restore_staff_locale($switched_locale);
		}
		return $sent_any;
	}

	public static function notify_ical_booking_cancelled($booking) {
		if (!$booking || empty($booking->id)) {
			return false;
		}

		self::notify_staff_ical_cancelled($booking);

		$admin_email = self::safe_email_recipient(get_option('admin_email'));
		if ($admin_email === '') {
			return false;
		}
		$unit_title = get_the_title((int) $booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('iCal Reservation Cancelled: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		/* translators: %s: apartment title */
		$message = sprintf(__('An imported iCal reservation was cancelled for %s.', 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
		$message .= __('Details:', 'vachr-short-term-rental-reservations') . "\n";
		$message .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		$message .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . self::safe_text($booking->date_from ?? '') . ' to ' . self::safe_text($booking->date_to ?? '') . "\n";
		$message .= __('Booking Source:', 'vachr-short-term-rental-reservations') . ' ' . self::safe_text($booking->source ?? '') . "\n";
		if (!empty($booking->external_booking_id)) {
			$message .= __('Booking Reference:', 'vachr-short-term-rental-reservations') . ' ' . self::safe_text($booking->external_booking_id) . "\n";
		}
		if (!empty($booking->ical_summary)) {
			$message .= __('iCal Summary:', 'vachr-short-term-rental-reservations') . ' ' . self::safe_text($booking->ical_summary) . "\n";
		}
		if (!empty($booking->ical_uid)) {
			$message .= 'UID: ' . self::safe_text($booking->ical_uid) . "\n";
		}
		$message .= "\n" . __('Manage bookings:', 'vachr-short-term-rental-reservations') . ' ' . admin_url('admin.php?page=vstrb');

		return (bool) wp_mail($admin_email, $subject, $message);
	}

	private static function notify_staff_guest_registration_group($unit_id, array $regs, $date_from, $date_to, $email) {
		$rules = VSTRB_Staff_Access::get_rules();
		if (empty($rules)) {
			return;
		}

		$guest_count = count($regs);
		$source = !empty($regs) ? (string) ($regs[0]->source ?? '') : '';
		$booking_reference = !empty($regs) ? (string) ($regs[0]->booking_reference ?? '') : '';
		$guest_names = [];
		foreach ($regs as $reg) {
			$guest_names[] = trim((string) ($reg->first_name ?? '') . ' ' . (string) ($reg->last_name ?? ''));
		}
		foreach ($rules as $rule) {
			if (!VSTRB_Staff_Access::wants_event($rule, 'registration')) {
				continue;
			}
			$switched_locale = self::maybe_switch_staff_locale($rule);
			$unit_title = get_the_title((int) $unit_id);
			/* translators: %s: apartment title */
			$subject = sprintf(__('New Guest Registration: %s', 'vachr-short-term-rental-reservations'), $unit_title);
			/* translators: 1: count, 2: apartment title */
			$message = sprintf(_n('New guest registration received for %2$s (%1$d guest)', 'New guest registration received for %2$s (%1$d guests)', (int) $guest_count, 'vachr-short-term-rental-reservations'), (int) $guest_count, $unit_title) . "\n\n";
			foreach (VSTRB_Staff_Access::registration_group_lines($unit_id, $guest_count, $date_from, $date_to, $email, $source, $booking_reference, $guest_names, $rule) as $label => $value) {
				$message .= $label . ': ' . $value . "\n";
			}
			wp_mail($rule['email'], $subject, $message);
			self::maybe_restore_staff_locale($switched_locale);
		}
	}

	public static function notify_admin_new_booking($booking_id) {
		$booking = self::get_booking_cached($booking_id);

		if (!$booking) return;
		self::notify_staff_new_booking($booking);

		$admin_email = self::safe_email_recipient(get_option('admin_email'));
		if ($admin_email === '') return;
		$unit_title = get_the_title($booking->unit_id);
		
		/* translators: %s: apartment title */
		$subject = sprintf(__('New Booking: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		
		/* translators: %s: apartment title */
		$message = sprintf(__("New booking received for %s", 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
		$message .= __("ID:", 'vachr-short-term-rental-reservations') . " " . $booking->id . "\n";
		$message .= __("Customer:", 'vachr-short-term-rental-reservations') . " " . $booking->customer_name . " " . $booking->customer_lastname . "\n";
		$message .= __("Email:", 'vachr-short-term-rental-reservations') . " " . $booking->customer_email . "\n";
		$message .= __("Phone:", 'vachr-short-term-rental-reservations') . " " . $booking->customer_phone . "\n";
		$message .= __("Dates:", 'vachr-short-term-rental-reservations') . " " . $booking->date_from . " to " . $booking->date_to . "\n";
		$message .= self::build_guest_count_block($booking) . "\n";
		$message .= __("Total:", 'vachr-short-term-rental-reservations') . " " . $booking->total_price . " " . $booking->currency . "\n";
		$summary_block = self::build_summary_block($booking);
		if ($summary_block !== '') {
			$message .= $summary_block . "\n\n";
		}
		$message .= __("Manage bookings:", 'vachr-short-term-rental-reservations') . " " . admin_url('admin.php?page=vstrb');

		wp_mail($admin_email, $subject, $message);
	}

	public static function notify_customer_confirmed($booking_id) {
		$booking = self::get_booking_cached($booking_id);

		if (!$booking || empty($booking->customer_email)) return;
		$customer_email = self::safe_email_recipient($booking->customer_email);
		if ($customer_email === '') return;

		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title($booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Booking Confirmed: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		$details = self::get_booking_details_cached((int) $booking->id);
		$meta_map = self::booking_meta_map($details['meta'] ?? []);
		$guest_portal_url = VSTRB_Guest_Portal::url_for_booking($booking);
		/* translators: %s: customer name */
		$blocks = [
			'greeting' => sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), $booking->customer_name),
			'intro' => __("Your booking has been confirmed.", 'vachr-short-term-rental-reservations'),
			'details' => self::build_reservation_details_block($booking, $unit_title),
			'summary' => self::build_summary_block($booking),
			'payment' => self::build_payment_instructions_block($booking, $meta_map, true),
			'portal' => $guest_portal_url !== '' ? __('View your reservation and payment details:', 'vachr-short-term-rental-reservations') . "\n" . $guest_portal_url : '',
			'closing' => __("Thank you!", 'vachr-short-term-rental-reservations'),
		];

		self::send_guest_mail('booking_confirmed', $customer_email, $subject, $blocks, $booking, ['portal_url' => $guest_portal_url]);
		self::restore_booking_locale($switched_locale);
	}

	/** Send a receipt for one newly recorded payment. */
	public static function notify_customer_payment_received($booking_id, $payment_id) {
		global $wpdb;
		$booking_id = (int) $booking_id;
		$payment_id = (int) $payment_id;
		$booking = self::get_booking_cached($booking_id);
		if (!$booking || empty($booking->customer_email) || $payment_id <= 0) return;
		$customer_email = self::safe_email_recipient($booking->customer_email);
		if ($customer_email === '') return;

		$t = VSTRB_DB::tables();
		$payment = $wpdb->get_row($wpdb->prepare(
			"SELECT amount, currency, provider_reference, status FROM {$t['payments']} WHERE id=%d AND booking_id=%d",
			$payment_id,
			$booking_id
		), ARRAY_A);
		if (!$payment || (string) $payment['status'] !== 'paid') return;

		$switched_locale = self::switch_to_booking_locale($booking);
		$subject = __('Payment received. Thank you!', 'vachr-short-term-rental-reservations');
		$details_text = __('Details:', 'vachr-short-term-rental-reservations') . "\n";
		$details_text .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . get_the_title($booking->unit_id) . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$details_text .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), $booking->date_from, $booking->date_to) . "\n";
		$details_text .= __('Paid:', 'vachr-short-term-rental-reservations') . ' ' . self::format_money((float) $payment['amount'], (string) $payment['currency']) . "\n";
		$details = self::get_booking_details_cached($booking_id);
		$meta_map = self::booking_meta_map($details['meta'] ?? []);
		$balance = max(0, (float) ($meta_map['payment_balance_due'] ?? 0));
		if ($balance > 0.009) {
			$details_text .= __('Remaining:', 'vachr-short-term-rental-reservations') . ' ' . self::format_money($balance, (string) $booking->currency) . "\n";
		}
		$reference = self::safe_text($payment['provider_reference'] ?? '');
		if ($reference !== '') $details_text .= sprintf(__('Payment reference: %s', 'vachr-short-term-rental-reservations'), $reference) . "\n";
		$guest_portal_url = VSTRB_Guest_Portal::url_for_booking($booking);
		/* translators: %s: customer name */
		$blocks = [
			'greeting' => sprintf(__('Hello %s,', 'vachr-short-term-rental-reservations'), $booking->customer_name),
			'intro' => __('Payment received. Thank you!', 'vachr-short-term-rental-reservations'),
			'details' => $details_text,
			'portal' => $guest_portal_url !== '' ? __('View your reservation and payment details:', 'vachr-short-term-rental-reservations') . "\n" . $guest_portal_url : '',
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		];

		self::send_guest_mail('payment_received', $customer_email, $subject, $blocks, $booking, [
			'portal_url' => $guest_portal_url,
			'paid_amount' => self::format_money((float) $payment['amount'], (string) $payment['currency']),
		]);
		self::restore_booking_locale($switched_locale);
	}

	public static function notify_customer_booking_received($booking_id) {
		$booking = self::get_booking_cached($booking_id);

		if (!$booking || empty($booking->customer_email)) return;
		$customer_email = self::safe_email_recipient($booking->customer_email);
		if ($customer_email === '') return;

		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title($booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Booking Received: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		$details = self::get_booking_details_cached((int) $booking->id);
		$meta_map = self::booking_meta_map($details['meta'] ?? []);
		$guest_portal_url = VSTRB_Guest_Portal::url_for_booking($booking);
		/* translators: %s: customer name */
		$blocks = [
			'greeting' => sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), $booking->customer_name),
			'intro' => __('We received your booking request. We will contact you after it has been processed.', 'vachr-short-term-rental-reservations'),
			'details' => self::build_reservation_details_block($booking, $unit_title),
			'summary' => self::build_summary_block($booking),
			'payment' => self::build_payment_instructions_block($booking, $meta_map, true),
			'portal' => $guest_portal_url !== '' ? __('View your reservation and payment details:', 'vachr-short-term-rental-reservations') . "\n" . $guest_portal_url : '',
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		];

		self::send_guest_mail('booking_received', $customer_email, $subject, $blocks, $booking, ['portal_url' => $guest_portal_url]);
		self::restore_booking_locale($switched_locale);
	}

	public static function notify_customer_price_offer($booking_id, $recipient = '') {
		// An offer must use the latest saved total and breakdown, including when
		// an integration updated the booking without going through the admin UI.
		self::invalidate_booking_cache($booking_id);
		$booking = self::get_booking_cached($booking_id);

		if (!$booking) {
			return false;
		}
		$customer_email = self::safe_email_recipient($recipient !== '' ? $recipient : ($booking->customer_email ?? ''));
		if ($customer_email === '') {
			return false;
		}

		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title((int) $booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Price Offer: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		$guest_name = trim((string) ($booking->customer_name ?? ''));
		$details_text = __('Details:', 'vachr-short-term-rental-reservations') . "\n";
		$details_text .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$details_text .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), self::safe_text($booking->date_from ?? ''), self::safe_text($booking->date_to ?? '')) . "\n";
		$details_text .= __('Guests:', 'vachr-short-term-rental-reservations') . ' ' . (int) ($booking->guests ?? 1) . "\n";
		$details_text .= __('Total Price:', 'vachr-short-term-rental-reservations') . ' ' . self::format_money($booking->total_price ?? 0, $booking->currency ?? '') . "\n";
		$offer_url = self::price_offer_url((int) $booking->id);
		$note = self::get_booking_meta_value((int) $booking->id, 'price_offer_note');
		$blocks = [
			'greeting' => ($guest_name !== '')
				/* translators: %s: customer first name */
				? sprintf(__('Hello %s,', 'vachr-short-term-rental-reservations'), $guest_name)
				: __('Hello,', 'vachr-short-term-rental-reservations'),
			'intro' => __('we are sending you the price offer for your stay.', 'vachr-short-term-rental-reservations'),
			'details' => $details_text,
			'offer_link' => $offer_url !== '' ? __('Price offer link:', 'vachr-short-term-rental-reservations') . ' ' . $offer_url : '',
			'summary' => self::build_summary_block($booking),
			'note' => trim($note) !== '' ? __('Note:', 'vachr-short-term-rental-reservations') . "\n" . self::safe_text($note) : '',
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		];

		$sent = self::send_guest_mail('price_offer', $customer_email, $subject, $blocks, $booking, ['offer_url' => $offer_url]);
		if ($sent) {
			self::add_booking_meta_value((int) $booking->id, 'price_offer_sent_at', current_time('mysql'));
			self::upsert_booking_meta_value((int) $booking->id, 'price_offer_recipient', $customer_email);
		}
		self::restore_booking_locale($switched_locale);
		return (bool) $sent;
	}

	public static function notify_customer_arrival_instructions($booking_id) {
		$booking = self::get_booking_cached($booking_id);
		if (!$booking || empty($booking->customer_email) || (string) ($booking->status ?? '') !== 'confirmed') {
			return false;
		}
		$recipient = self::safe_email_recipient($booking->customer_email);
		if ($recipient === '') {
			return false;
		}
		$unit_id = (int) ($booking->unit_id ?? 0);
		if ((int) get_post_meta($unit_id, '_vstrb_arrival_instructions_enabled', true) !== 1) {
			return false;
		}
		$locale = self::get_booking_meta_value((int) $booking->id, 'customer_locale');
		$instructions = self::resolve_unit_content($unit_id, 'instructions', $locale, $booking);
		if ($instructions === '') {
			return false;
		}

		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title($unit_id);
		// translators: %s is the apartment/unit title.
		$subject = sprintf(__('Arrival Instructions: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		$details_text = __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$details_text .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), self::safe_text($booking->date_from ?? ''), self::safe_text($booking->date_to ?? ''));
		$blocks = [
			// translators: %s is the customer's name.
			'greeting' => sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), self::safe_text($booking->customer_name ?? '')),
			'intro' => __('Here are the arrival instructions for your stay.', 'vachr-short-term-rental-reservations'),
			'details' => $details_text,
			'instructions' => __('Arrival Instructions', 'vachr-short-term-rental-reservations') . ":\n" . $instructions,
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		];

		$sent = self::send_guest_mail('arrival_instructions', $recipient, $subject, $blocks, $booking);
		if ($sent) {
			self::add_booking_meta_value((int) $booking->id, 'arrival_instructions_sent_at', current_time('mysql'));
		}
		self::restore_booking_locale($switched_locale);
		return (bool) $sent;
	}

	public static function notify_customer_departure_instructions($booking_id) {
		$booking = self::get_booking_cached($booking_id);
		if (!$booking || empty($booking->customer_email) || (string) ($booking->status ?? '') !== 'confirmed') {
			return false;
		}
		$recipient = self::safe_email_recipient($booking->customer_email);
		if ($recipient === '') {
			return false;
		}
		$unit_id = (int) ($booking->unit_id ?? 0);
		if ((int) get_post_meta($unit_id, '_vstrb_departure_instructions_enabled', true) !== 1) {
			return false;
		}
		$locale = self::get_booking_meta_value((int) $booking->id, 'customer_locale');
		$instructions = self::resolve_unit_content($unit_id, 'departure_instructions', $locale, $booking);
		if ($instructions === '') {
			return false;
		}

		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title($unit_id);
		// translators: %s is the apartment/unit title.
		$subject = sprintf(__('Departure Instructions: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		$details_text = __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$details_text .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), self::safe_text($booking->date_from ?? ''), self::safe_text($booking->date_to ?? ''));
		$blocks = [
			// translators: %s is the customer's name.
			'greeting' => sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), self::safe_text($booking->customer_name ?? '')),
			'intro' => __('Here are the departure instructions for your stay.', 'vachr-short-term-rental-reservations'),
			'details' => $details_text,
			'instructions' => __('Departure Instructions', 'vachr-short-term-rental-reservations') . ":\n" . $instructions,
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		];

		$sent = self::send_guest_mail('departure_instructions', $recipient, $subject, $blocks, $booking);
		if ($sent) {
			self::add_booking_meta_value((int) $booking->id, 'departure_instructions_sent_at', current_time('mysql'));
		}
		self::restore_booking_locale($switched_locale);
		return (bool) $sent;
	}

	/**
	 * Cancellation email. Takes the booking object (not just the id) so it can be sent
	 * right before the booking is deleted; works for any booking status.
	 */
	public static function notify_customer_booking_cancelled($booking) {
		if (!is_object($booking) || empty($booking->customer_email)) {
			return false;
		}
		$recipient = self::safe_email_recipient($booking->customer_email);
		if ($recipient === '') {
			return false;
		}
		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title((int) ($booking->unit_id ?? 0));
		/* translators: %s: apartment title */
		$subject = sprintf(__('Booking Cancelled: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		$blocks = [
			/* translators: %s: customer name */
			'greeting' => sprintf(__('Hello %s,', 'vachr-short-term-rental-reservations'), self::safe_text($booking->customer_name ?? '')),
			'intro' => __('Your booking has been cancelled.', 'vachr-short-term-rental-reservations'),
			'details' => self::build_reservation_details_block($booking, $unit_title),
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		];
		$sent = self::send_guest_mail('booking_cancelled', $recipient, $subject, $blocks, $booking);
		self::restore_booking_locale($switched_locale);
		return (bool) $sent;
	}

	/**
	 * Default timing of the departure instructions email: the morning of the departure day.
	 * The Pro module changes the day and time through the `vstrb_departure_instructions_schedule` filter.
	 */
	public static function departure_instructions_schedule($unit_id = 0) {
		$schedule = apply_filters('vstrb_departure_instructions_schedule', ['days_before' => 0, 'time' => '08:00'], (int) $unit_id);
		$days = is_array($schedule) ? max(0, min(30, (int) ($schedule['days_before'] ?? 0))) : 0;
		$time = is_array($schedule) ? (string) ($schedule['time'] ?? '08:00') : '08:00';
		if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $time)) {
			$time = '08:00';
		}
		return ['days_before' => $days, 'time' => $time];
	}

	public static function send_due_departure_instructions() {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$timezone = VSTRB_DB::site_timezone();
		$now = new DateTimeImmutable('now', $timezone);
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT b.*
			 FROM {$t['bookings']} b
			 LEFT JOIN {$t['booking_meta']} sent ON sent.booking_id = b.id AND sent.meta_key = 'departure_instructions_sent_at'
			 WHERE b.status = 'confirmed'
			   AND b.customer_email IS NOT NULL
			   AND b.customer_email <> ''
			   AND b.date_to >= %s
			   AND b.date_from <= %s
			   AND sent.id IS NULL
			 ORDER BY b.date_to ASC
			 LIMIT 200",
			$now->format('Y-m-d'),
			$now->format('Y-m-d')
		));
		foreach ((array) $rows as $booking) {
			$unit_id = (int) ($booking->unit_id ?? 0);
			if ((int) get_post_meta($unit_id, '_vstrb_departure_instructions_enabled', true) !== 1) {
				continue;
			}
			$schedule = self::departure_instructions_schedule($unit_id);
			$send_at = DateTimeImmutable::createFromFormat('Y-m-d H:i', (string) $booking->date_to . ' ' . $schedule['time'], $timezone);
			if (!$send_at) {
				continue;
			}
			$send_at = $send_at->modify('-' . $schedule['days_before'] . ' days');
			if ($send_at <= $now) {
				self::notify_customer_departure_instructions((int) $booking->id);
			}
		}
	}

	public static function send_due_arrival_instructions() {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$today = current_time('Y-m-d');
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT b.*
			 FROM {$t['bookings']} b
			 LEFT JOIN {$t['booking_meta']} sent ON sent.booking_id = b.id AND sent.meta_key = 'arrival_instructions_sent_at'
			 WHERE b.status = 'confirmed'
			   AND b.customer_email IS NOT NULL
			   AND b.customer_email <> ''
			   AND b.date_from >= %s
			   AND sent.id IS NULL
			 ORDER BY b.date_from ASC
			 LIMIT 200",
			$today
		));
		foreach ((array) $rows as $booking) {
			$unit_id = (int) ($booking->unit_id ?? 0);
			if ((int) get_post_meta($unit_id, '_vstrb_arrival_instructions_enabled', true) !== 1) {
				continue;
			}
			$days_before = (int) get_post_meta($unit_id, '_vstrb_arrival_instructions_days_before', true);
			$days_before = max(0, min(365, $days_before));
			$send_date = gmdate('Y-m-d', strtotime((string) $booking->date_from . ' -' . $days_before . ' days'));
			if ($send_date <= $today) {
				self::notify_customer_arrival_instructions((int) $booking->id);
			}
		}
	}

	public static function send_due_staff_departure_notifications() {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$rules = VSTRB_Staff_Access::get_rules();
		$today = current_time('Y-m-d');
		if (!empty($rules)) {
			$departure_until = gmdate('Y-m-d', strtotime($today . ' +' . self::staff_max_days_before($rules, 'departure') . ' days'));
			$status_where = self::staff_booking_status_where();
			$rows = $wpdb->get_results($wpdb->prepare(
				"SELECT b.*
				 FROM {$t['bookings']} b
				 WHERE {$status_where}
				   AND b.date_to BETWEEN %s AND %s
				 ORDER BY b.date_to ASC, b.id ASC
				 LIMIT 200",
				$today,
				$departure_until
			));
			foreach ((array) $rows as $booking) {
				self::notify_staff_departure($booking, $today);
			}

			$arrival_until = gmdate('Y-m-d', strtotime($today . ' +' . self::staff_max_days_before($rules, 'arrival') . ' days'));
			$rows = $wpdb->get_results($wpdb->prepare(
				"SELECT b.*
				 FROM {$t['bookings']} b
				 WHERE {$status_where}
				   AND b.date_from BETWEEN %s AND %s
				 ORDER BY b.date_from ASC, b.id ASC
				 LIMIT 200",
				$today,
				$arrival_until
			));
			foreach ((array) $rows as $booking) {
				self::notify_staff_arrival($booking, $today);
			}
		}
		self::send_due_unpaid_payment_notifications();
	}

	private static function booking_days_until_arrival($booking, DateTimeImmutable $today) {
		$arrival = substr((string) ($booking->date_from ?? ''), 0, 10);
		if (!preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $arrival)) {
			return -1;
		}
		$timezone = VSTRB_DB::site_timezone();
		$arrival_date = DateTimeImmutable::createFromFormat('!Y-m-d', $arrival, $timezone);
		if (!$arrival_date || $arrival_date < $today) {
			return -1;
		}
		return (int) $today->diff($arrival_date)->days;
	}

	private static function booking_unpaid_reminder_method($booking) {
		$details = self::get_booking_details_cached((int) ($booking->id ?? 0));
		$meta_map = self::booking_meta_map($details['meta'] ?? []);
		$method = sanitize_key((string) ($meta_map['payment_method'] ?? ''));
		return $method === '' ? 'manual' : $method;
	}

	private static function notify_staff_unpaid_payment($booking, $rule, $days) {
		$email = self::safe_email_recipient($rule['email'] ?? '');
		if ($email === '' || self::get_booking_meta_value((int) $booking->id, 'payment_status') === 'paid') {
			return false;
		}
		$meta_key = self::unpaid_reminder_sent_key('staff', $days, $email);
		if (self::get_booking_meta_value((int) $booking->id, $meta_key) !== '') {
			return false;
		}
		$switched_locale = self::maybe_switch_staff_locale($rule);
		[$subject, $message] = self::build_staff_booking_notification($booking, $rule, 'unpaid_payment');
		$sent = wp_mail($email, $subject, $message);
		if ($sent) {
			self::add_booking_meta_value((int) $booking->id, $meta_key, current_time('mysql'));
		}
		self::maybe_restore_staff_locale($switched_locale);
		return (bool) $sent;
	}

	private static function notify_customer_unpaid_payment($booking, $days) {
		$customer_email = self::safe_email_recipient($booking->customer_email ?? '');
		if ($customer_email === '' || self::get_booking_meta_value((int) $booking->id, 'payment_status') === 'paid') {
			return false;
		}
		$meta_key = self::unpaid_reminder_sent_key('guest', $days, $customer_email);
		if (self::get_booking_meta_value((int) $booking->id, $meta_key) !== '') {
			return false;
		}

		$details = self::get_booking_details_cached((int) $booking->id);
		$meta_map = self::booking_meta_map($details['meta'] ?? []);
		$payment_method = self::safe_text($meta_map['payment_method'] ?? '');
		$payment_status = self::get_booking_meta_value((int) $booking->id, 'payment_status');
		if ($payment_method === 'card') {
			if ($payment_status === 'partially_paid' && self::get_booking_meta_value((int) $booking->id, 'payment_balance_collection_status') === 'processing_gateway') return false;
			$link_result = VSTRB_Payment_Service::create_payment_link((int) $booking->id, new VSTRB_Actor_Context('system:guest-payment-reminder', ['payments.link'], [(int) $booking->unit_id]));
			$fresh_payment_url = $link_result->is_success() ? $link_result->get_data()['url'] : '';
			if ($fresh_payment_url !== '') $meta_map['payment_gateway_url'] = $fresh_payment_url;
			$meta_map['payment_amount_due'] = self::get_booking_meta_value((int) $booking->id, 'payment_amount_due', $meta_map['payment_amount_due'] ?? '');
		}

		$switched_locale = self::switch_to_booking_locale($booking);
		$unit_title = get_the_title((int) $booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Unpaid Reservation Payment Reminder: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		$guest_name = trim((string) ($booking->customer_name ?? ''));
		$greeting = $guest_name !== ''
			/* translators: %s: customer first name */
			? sprintf(__('Hello %s,', 'vachr-short-term-rental-reservations'), $guest_name)
			: __('Hello,', 'vachr-short-term-rental-reservations');
		$intro = sprintf(
			/* translators: 1: reservation ID, 2: arrival date */
			__('An amount remains unpaid for reservation #%1$d. Your stay begins on %2$s.', 'vachr-short-term-rental-reservations'),
			(int) $booking->id,
			self::safe_text($booking->date_from ?? '')
		);
		$detail_block = __('Details:', 'vachr-short-term-rental-reservations') . "\n";
		$detail_block .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$detail_block .= __('Dates:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), self::safe_text($booking->date_from ?? ''), self::safe_text($booking->date_to ?? '')) . "\n";
		$amount = self::safe_text($meta_map['payment_amount_due'] ?? '');
		$currency = self::safe_text($meta_map['payment_currency'] ?? ($booking->currency ?? ''));
		if ($amount !== '') {
			$detail_block .= __('Amount to pay:', 'vachr-short-term-rental-reservations') . ' ' . $amount . ($currency !== '' ? ' ' . $currency : '') . "\n";
		}
		$payment_reference = self::safe_text($meta_map['payment_reference'] ?? '');
		if ($payment_reference !== '') {
			$detail_block .= __('Payment reference:', 'vachr-short-term-rental-reservations') . ' ' . $payment_reference . "\n";
		}
		$payment_block = self::build_payment_instructions_block($booking, $meta_map);
		if ($payment_block === '') $payment_block = __('Please contact us for payment instructions or to arrange payment.', 'vachr-short-term-rental-reservations');
		if ($payment_method === 'card' && !empty($meta_map['payment_gateway_url'])) {
			$payment_block .= "\n" . __('If the payment link has expired, contact us for a new one.', 'vachr-short-term-rental-reservations');
		}
		$portal_url = VSTRB_Guest_Portal::url_for_booking($booking);
		$portal_block = $portal_url !== ''
			? __('View your reservation and payment details:', 'vachr-short-term-rental-reservations') . "\n" . $portal_url
			: '';
		$sent = self::send_guest_mail('unpaid_payment', $customer_email, $subject, [
			'greeting' => $greeting,
			'intro' => $intro . "\n\n" . __('If you have already paid, please disregard this reminder.', 'vachr-short-term-rental-reservations'),
			'details' => rtrim($detail_block),
			'payment' => $payment_block,
			'portal' => $portal_block,
			'closing' => __('Thank you!', 'vachr-short-term-rental-reservations'),
		], $booking, [
			'portal_url' => $portal_url,
			'payment_amount_due' => trim($amount . ($currency !== '' ? ' ' . $currency : '')),
			'payment_reference' => $payment_reference,
			'payment_url' => self::safe_text($meta_map['payment_gateway_url'] ?? ''),
		]);
		if ($sent) {
			self::add_booking_meta_value((int) $booking->id, $meta_key, current_time('mysql'));
		}
		self::restore_booking_locale($switched_locale);
		return (bool) $sent;
	}

	public static function send_due_unpaid_payment_notifications() {
		global $wpdb;
		$rules = array_values(array_filter(VSTRB_Staff_Access::get_rules(), static function($rule) {
			return VSTRB_Staff_Access::wants_event($rule, 'unpaid_payment');
		}));
		$staff_days = array_map(static function($rule) {
			return VSTRB_Staff_Access::days_before($rule);
		}, $rules);
		$guest_days = self::configured_guest_reminder_days();
		$reminder_methods = self::unpaid_reminder_methods();
		$enabled_days = array_merge($staff_days, $guest_days);
		if (!$enabled_days || !$reminder_methods) {
			return;
		}

		$t = VSTRB_DB::tables();
		$bookings_table = self::safe_table_name($t['bookings'] ?? '');
		$booking_meta_table = self::safe_table_name($t['booking_meta'] ?? '');
		if ($bookings_table === '' || $booking_meta_table === '') {
			return;
		}
		$timezone = VSTRB_DB::site_timezone();
		$today = new DateTimeImmutable(current_time('Y-m-d'), $timezone);
		$widest_lead_time = max($enabled_days);
		$cutoff = $today->modify('+' . $widest_lead_time . ' days')->format('Y-m-d');
		$offset = 0;
		$batch_size = 200;
		do {
			$bookings = $wpdb->get_results($wpdb->prepare(
				"SELECT b.*
				 FROM {$bookings_table} b
				 LEFT JOIN {$booking_meta_table} status_meta
				   ON status_meta.id = (SELECT MAX(m.id) FROM {$booking_meta_table} m WHERE m.booking_id = b.id AND m.meta_key = 'payment_status')
				 WHERE b.status IN ('pending', 'confirmed')
				   AND b.source = 'direct'
				   AND b.date_from BETWEEN %s AND %s
				   AND COALESCE(status_meta.meta_value, '') <> 'paid'
				 ORDER BY b.date_from ASC, b.id ASC
				 LIMIT {$batch_size} OFFSET %d",
				$today->format('Y-m-d'),
				$cutoff,
				$offset
			));
			foreach ((array) $bookings as $booking) {
				if (!in_array(self::booking_unpaid_reminder_method($booking), $reminder_methods, true)) {
					continue;
				}
				$days_until_arrival = self::booking_days_until_arrival($booking, $today);
				if ($days_until_arrival < 0) {
					continue;
				}
				foreach ($rules as $rule) {
					$reminder_day = VSTRB_Staff_Access::days_before($rule);
					if ($days_until_arrival <= $reminder_day) {
						self::notify_staff_unpaid_payment($booking, $rule, $reminder_day);
					}
				}
				$guest_reminder_day = $guest_days ? self::due_reminder_day($guest_days, $days_until_arrival) : 0;
				if ($guest_reminder_day > 0) {
					self::notify_customer_unpaid_payment($booking, $guest_reminder_day);
				}
			}
			$offset += count((array) $bookings);
		} while (count((array) $bookings) === $batch_size);
	}
	private static function get_registrations_by_ids(array $ids) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$gr_table = self::safe_table_name($t['guest_registrations'] ?? '');
		if ($gr_table === '' || empty($ids)) return [];

		$placeholders = implode(',', array_fill(0, count($ids), '%d'));
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$gr_table} WHERE id IN ($placeholders) ORDER BY id ASC", $ids));
	}

	public static function notify_admin_guest_registration_group($unit_id, array $ids, $date_from, $date_to, $email) {
		$regs       = self::get_registrations_by_ids($ids);
		self::notify_staff_guest_registration_group($unit_id, $regs, $date_from, $date_to, $email);
		$admin_mail = self::safe_email_recipient(get_option('admin_email'));
		if ($admin_mail === '') return;
		$unit_title = get_the_title($unit_id);
		$count      = count($regs);

		/* translators: %s: apartment title */
		$subject = sprintf(__('New Guest Registration: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: 1: count, 2: apartment title */
		$message = sprintf(_n('New guest registration received for %2$s (%1$d guest)', 'New guest registration received for %2$s (%1$d guests)', $count, 'vachr-short-term-rental-reservations'), $count, $unit_title) . "\n\n";
		/* translators: 1: arrival date, 2: departure date */
		$message .= __('Stay:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), $date_from, $date_to) . "\n";
		$message .= __('Email:', 'vachr-short-term-rental-reservations') . ' ' . $email . "\n";
		if (!empty($regs) && !empty($regs[0]->source)) {
			$message .= __('Booking Source:', 'vachr-short-term-rental-reservations') . ' ' . $regs[0]->source . "\n";
		}
		if (!empty($regs) && !empty($regs[0]->booking_reference)) {
			$message .= __('Booking Reference:', 'vachr-short-term-rental-reservations') . ' ' . $regs[0]->booking_reference . "\n";
		}
		$message .= "\n";

		foreach ($regs as $i => $reg) {
			/* translators: %d: guest number */
			$message .= sprintf(__('Guest %d', 'vachr-short-term-rental-reservations'), $i + 1) . ': ' . $reg->first_name . ' ' . $reg->last_name . "\n";
			$message .= '  ' . __('Date of Birth:', 'vachr-short-term-rental-reservations') . ' ' . $reg->date_of_birth . "\n";
			$message .= '  ' . __('Nationality:', 'vachr-short-term-rental-reservations') . ' ' . $reg->nationality . "\n";
			$message .= '  ' . __('Street:', 'vachr-short-term-rental-reservations') . ' ' . $reg->street . "\n";
			$message .= '  ' . __('City:', 'vachr-short-term-rental-reservations') . ' ' . $reg->city . "\n";
			if (!empty($reg->state)) {
				$message .= '  ' . __('Country:', 'vachr-short-term-rental-reservations') . ' ' . $reg->state . "\n";
			}
			$message .= '  ' . __('Document Type:', 'vachr-short-term-rental-reservations') . ' ' . $reg->document_type . "\n";
			$message .= '  ' . __('Document Number:', 'vachr-short-term-rental-reservations') . ' ' . $reg->document_number . "\n\n";
		}

		$message .= __('View registrations:', 'vachr-short-term-rental-reservations') . ' ' . admin_url('admin.php?page=vstrb-guests');
		wp_mail($admin_mail, $subject, $message);
	}

	public static function notify_guest_registration_group_received($unit_id, array $ids, $date_from, $date_to, $email, $booking_id = 0) {
		$email = self::safe_email_recipient($email);
		if (!$email) return;
		$regs       = self::get_registrations_by_ids($ids);
		$count      = count($regs);
		$booking    = (int) $booking_id > 0 ? self::get_booking_cached((int) $booking_id) : null;
		$switched_locale = $booking ? self::switch_to_booking_locale($booking) : false;
		$unit_title = get_the_title($unit_id);

		/* translators: %s: apartment title */
		$subject = sprintf(__('Registration Received: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		$message = __('Hello,', 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __('Your registration details have been received. Thank you!', 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$message .= __('Stay:', 'vachr-short-term-rental-reservations') . ' ' . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), $date_from, $date_to) . "\n\n";

		foreach ($regs as $i => $reg) {
			/* translators: %d: guest number */
			$message .= sprintf(__('Guest %d', 'vachr-short-term-rental-reservations'), $i + 1) . ': ' . $reg->first_name . ' ' . $reg->last_name . "\n";
		}

		$guest_portal_url = (int) $booking_id > 0 ? VSTRB_Guest_Portal::url_for_booking((int) $booking_id) : '';
		if ($guest_portal_url !== '') {
			$message .= "\n" . __('View your reservation and arrival information:', 'vachr-short-term-rental-reservations') . "\n" . $guest_portal_url . "\n";
		}

		$message .= "\n" . __('Thank you!', 'vachr-short-term-rental-reservations');
		wp_mail($email, $subject, $message);
		self::restore_booking_locale($switched_locale);
	}

	public static function notify_admin_guest_registration($reg_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$reg_id = (int) $reg_id;
		if ($reg_id <= 0) return;

		$gr_table = self::safe_table_name($t['guest_registrations'] ?? '');
		if ($gr_table === '') return;

		$reg = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare("SELECT * FROM {$gr_table} WHERE id = %d", $reg_id)
		);
		if (!$reg) return;

		$admin_email = self::safe_email_recipient(get_option('admin_email'));
		if ($admin_email === '') return;
		$unit_title = get_the_title($reg->unit_id);

		/* translators: %s: apartment title */
		$subject = sprintf(__('New Guest Registration: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: %s: apartment title */
		$message = sprintf(__("New guest registration received for %s", 'vachr-short-term-rental-reservations'), $unit_title) . "\n\n";
		$message .= __("ID:", 'vachr-short-term-rental-reservations') . " " . $reg->id . "\n";
		$message .= __("Name:", 'vachr-short-term-rental-reservations') . " " . $reg->first_name . " " . $reg->last_name . "\n";
		$message .= __("Date of Birth:", 'vachr-short-term-rental-reservations') . " " . $reg->date_of_birth . "\n";
		$message .= __("Address:", 'vachr-short-term-rental-reservations') . " " . $reg->address . "\n";
		$message .= __("Document Type:", 'vachr-short-term-rental-reservations') . " " . $reg->document_type . "\n";
		$message .= __("Document Number:", 'vachr-short-term-rental-reservations') . " " . $reg->document_number . "\n";
		$message .= __("Nationality:", 'vachr-short-term-rental-reservations') . " " . $reg->nationality . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$message .= __("Stay:", 'vachr-short-term-rental-reservations') . " " . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), $reg->date_from, $reg->date_to) . "\n";
		$message .= __("Email:", 'vachr-short-term-rental-reservations') . " " . $reg->email . "\n\n";
		$message .= __("View registrations:", 'vachr-short-term-rental-reservations') . " " . admin_url('admin.php?page=vstrb-guests');

		wp_mail($admin_email, $subject, $message);
	}

	public static function notify_guest_registration_received($reg_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$reg_id = (int) $reg_id;
		if ($reg_id <= 0) return;

		$gr_table = self::safe_table_name($t['guest_registrations'] ?? '');
		if ($gr_table === '') return;

		$reg = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare("SELECT * FROM {$gr_table} WHERE id = %d", $reg_id)
		);
		if (!$reg || empty($reg->email)) return;
		$recipient = self::safe_email_recipient($reg->email);
		if ($recipient === '') return;

		$booking = !empty($reg->booking_id) ? self::get_booking_cached((int) $reg->booking_id) : null;
		$switched_locale = $booking ? self::switch_to_booking_locale($booking) : false;
		$unit_title = get_the_title($reg->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Registration Received: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: %s: guest first name */
		$message = sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), $reg->first_name) . "\n\n";
		$message .= __("Your registration details have been received. Thank you!", 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __("Details:", 'vachr-short-term-rental-reservations') . "\n";
		$message .= __("Unit:", 'vachr-short-term-rental-reservations') . " " . $unit_title . "\n";
		/* translators: 1: arrival date, 2: departure date */
		$message .= __("Stay:", 'vachr-short-term-rental-reservations') . " " . sprintf(__('%1$s to %2$s', 'vachr-short-term-rental-reservations'), $reg->date_from, $reg->date_to) . "\n";
		$message .= "\n" . __("Thank you!", 'vachr-short-term-rental-reservations');

		wp_mail($recipient, $subject, $message);
		self::restore_booking_locale($switched_locale);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
}

add_action('vstrb_arrival_instructions_cron', ['VSTRB_Emails', 'send_due_arrival_instructions']);
add_action('vstrb_departure_instructions_cron', ['VSTRB_Emails', 'send_due_departure_instructions']);
add_action('vstrb_staff_departure_notifications_cron', ['VSTRB_Emails', 'send_due_staff_departure_notifications']);
add_action('template_redirect', ['VSTRB_Emails', 'maybe_render_price_offer_page']);
add_filter('wp_mail_from', ['VSTRB_Emails', 'mail_from']);
// Force UTF-8 and a 7-bit-safe transfer encoding so relays that strip the 8th bit cannot turn "ä" into "?".
add_filter('wp_mail_charset', static function() { return 'UTF-8'; });
add_action('phpmailer_init', static function($phpmailer) {
	$phpmailer->CharSet = 'UTF-8';
	$phpmailer->Encoding = 'quoted-printable';
});
