<?php
/**
 * QR payment support: Czech Short Payment Descriptor (CZK) and PAY by square for Slovak accounts (EUR) and Swiss QR-bill for CH/LI accounts and EPC QR for other SEPA IBANs (EUR).
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Payment_QR {
	/** Countries whose IBAN accounts can receive SEPA credit transfers (EPC QR). */
	const SEPA_COUNTRIES = [
		'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU',
		'MT', 'NL', 'PL', 'PT', 'RO', 'SI', 'ES', 'SE', 'AD', 'MC', 'SM', 'VA', 'IS', 'NO',
	];

	/**
	 * Configured supplier accounts. Each has an IBAN, an optional currency and optional guest countries (ISO codes) it applies to.
	 */
	public static function supplier_accounts() {
		$accounts = [];
		foreach (['' => 'vstrb_invoice_supplier_bank_account', '_2' => 'vstrb_invoice_supplier_bank_account_2'] as $suffix => $option) {
			$iban = trim((string) get_option($option, ''));
			if ($iban === '') {
				continue;
			}
			$currency = strtoupper(trim((string) get_option($option . '_currency', '')));
			$countries = array_values(array_filter(array_map('trim', explode(',', strtoupper((string) get_option($option . '_countries', ''))))));
			// The second account is used only when both its currency and its countries are set.
			if ($suffix === '_2' && ($currency === '' || !$countries)) {
				continue;
			}
			$accounts[] = ['iban' => $iban, 'currency' => $currency, 'countries' => $countries];
		}
		return $accounts;
	}

	/**
	 * Guest country (ISO 3166-1 alpha-2) of a booking given as ID, object or array.
	 */
	public static function booking_country($booking) {
		static $cache = [];
		if (is_array($booking)) {
			$booking = (object) $booking;
		}
		if (is_object($booking)) {
			$country = strtoupper(trim((string) ($booking->customer_country ?? '')));
			if ($country !== '' || empty($booking->id)) {
				return $country;
			}
			$booking = (int) $booking->id;
		}
		$booking_id = (int) $booking;
		if ($booking_id <= 0 || !class_exists('VSTRB_DB')) {
			return '';
		}
		if (!isset($cache[$booking_id])) {
			global $wpdb;
			$t = VSTRB_DB::tables();
			$cache[$booking_id] = strtoupper(trim((string) $wpdb->get_var($wpdb->prepare("SELECT customer_country FROM {$t['bookings']} WHERE id=%d", $booking_id)))); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $cache[$booking_id];
	}

	/**
	 * Raw supplier IBAN for a payment: the most specific account matching the currency and the guest country.
	 * When nothing matches, the first account is returned for texts and invoices, or an empty string if $strict is set (used for QR codes).
	 */
	public static function supplier_account_raw($currency = '', $guest_country = '', $strict = false) {
		$currency = strtoupper(trim((string) $currency));
		$guest_country = strtoupper(trim((string) $guest_country));
		$accounts = self::supplier_accounts();
		if (!$accounts) {
			return '';
		}
		$best = null;
		$best_score = -1;
		foreach ($accounts as $account) {
			$score = 0;
			if ($account['currency'] !== '') {
				if ($account['currency'] !== $currency) {
					continue;
				}
				$score += 2;
			}
			if ($account['countries']) {
				if (!in_array($guest_country, $account['countries'], true)) {
					continue;
				}
				$score += 1;
			}
			if ($score > $best_score) {
				$best = $account;
				$best_score = $score;
			}
		}
		if (!$best) {
			return $strict ? '' : (string) $accounts[0]['iban'];
		}
		return (string) $best['iban'];
	}

	public static function supplier_account_details($currency = '', $guest_country = '', $strict = false) {
		$raw = self::supplier_account_raw($currency, $guest_country, $strict);
		$iban = strtoupper((string) preg_replace('/[^A-Z0-9]/i', '', $raw));
		$country = preg_match('/^[A-Z]{2}/', $iban) ? substr($iban, 0, 2) : '';
		$account_number = $raw;

		if ($country !== '' && strlen($iban) > 4) {
			$account_number = substr($iban, 4);
		}

		if (preg_match('/^CZ[0-9]{22}$/', $iban)) {
			$bank_code = substr($iban, 4, 4);
			$prefix = ltrim(substr($iban, 8, 6), '0');
			$number = ltrim(substr($iban, 14, 10), '0');
			$number = $number !== '' ? $number : '0';
			$account_number = ($prefix !== '' ? $prefix . '-' : '') . $number . '/' . $bank_code;
		}

		return [
			'iban' => $country !== '' ? $iban : '',
			'account_number' => $account_number,
			'country' => $country,
		];
	}

	public static function payload($amount, $currency, $reference = '', $message = '', $guest_country = '') {
		$currency = strtoupper(trim((string) $currency));
		// A QR code is shown only when the payment currency and the guest country match an account.
		$account = self::supplier_account_details($currency, $guest_country, true);
		$iban = (string) ($account['iban'] ?? '');
		$country = (string) ($account['country'] ?? '');
		$amount = round((float) $amount, 2);
		if ($iban === '' || $amount <= 0) {
			return '';
		}

		if (($country === 'CH' || $country === 'LI') && ($currency === 'CHF' || $currency === 'EUR')) {
			return self::swiss_qr_bill_payload($iban, $country, $amount, $currency, $reference, $message);
		}

		if ($country === 'SK' && $currency === 'EUR') {
			return self::pay_by_square_payload($iban, $amount, $reference, $message);
		}

		if ($currency === 'EUR' && in_array($country, self::SEPA_COUNTRIES, true)) {
			return self::epc_payload($iban, $amount, $reference, $message);
		}

		if ($country !== 'CZ' || $currency !== 'CZK') {
			return '';
		}

		$parts = [
			'SPD*1.0',
			'ACC:' . $iban,
			'AM:' . number_format($amount, 2, '.', ''),
			'CC:CZK',
		];

		$variable_symbol = preg_replace('/\D+/', '', (string) $reference);
		if ($variable_symbol !== '') {
			$parts[] = 'X-VS:' . substr($variable_symbol, -10);
		}

		$message = self::sanitize_message($message !== '' ? $message : $reference);
		if ($message !== '') {
			$parts[] = 'MSG:' . $message;
		}

		return implode('*', $parts);
	}

	public static function render($payload, $label = '') {
		$payload = trim((string) $payload);
		if ($payload === '') {
			return;
		}
		if ($label === '') {
			$label = sprintf('%s (QR)', __('Bank transfer', 'vachr-short-term-rental-reservations'));
		}
		?>
		<div class="vstrb-payment-qr" data-vstrb-payment-qr="<?php echo esc_attr($payload); ?>" style="margin-top:16px">
			<strong><?php echo esc_html($label); ?></strong>
			<div class="vstrb-payment-qr-code" style="margin-top:8px"></div>
		</div>
		<?php
	}

	public static function render_assets() {
		if (!wp_script_is('vstrb-qrcode', 'registered')) {
			wp_register_script('vstrb-qrcode', VSTRB_PLUGIN_URL . 'assets/vendor/qrcodejs/qrcode.min.js', [], '1.0.0', true);
		}
		if (!wp_script_is('vstrb-payment-qr', 'registered')) {
			wp_register_script('vstrb-payment-qr', VSTRB_PLUGIN_URL . 'assets/payment-qr.js', ['vstrb-qrcode'], VSTRB_VERSION, true);
		}

		wp_enqueue_script('vstrb-qrcode');
		wp_enqueue_script('vstrb-payment-qr');
		wp_print_footer_scripts();
	}

	/**
	 * Swiss QR-bill payload (CH and LI accounts, CHF or EUR).
	 * A QR-IBAN (IID 30000-31999) requires a QRR reference, a regular IBAN is sent without reference.
	 */
	private static function swiss_qr_bill_payload($iban, $country, $amount, $currency, $reference, $message) {
		$name = self::supplier_name();
		$street = self::sanitize_message((string) get_option('vstrb_invoice_supplier_street', ''));
		$zip = self::sanitize_message((string) get_option('vstrb_invoice_supplier_zip', ''));
		$city = self::sanitize_message((string) get_option('vstrb_invoice_supplier_city', ''));
		if ($name === '' || $zip === '' || $city === '' || !preg_match('/^(CH|LI)[0-9]{2}[0-9A-Z]{17}$/', $iban)) {
			return '';
		}

		$iid = (int) substr($iban, 4, 5);
		$reference_type = 'NON';
		$reference_value = '';
		if ($iid >= 30000 && $iid <= 31999) {
			$digits = str_pad(substr(preg_replace('/\D+/', '', (string) $reference), -26), 26, '0', STR_PAD_LEFT);
			$table = [0, 9, 4, 6, 8, 2, 7, 1, 3, 5];
			$carry = 0;
			for ($i = 0; $i < 26; $i++) {
				$carry = $table[($carry + (int) $digits[$i]) % 10];
			}
			$reference_type = 'QRR';
			$reference_value = $digits . ((10 - $carry) % 10);
		}

		$info = self::sanitize_message($message !== '' ? $message : $reference);

		return implode("
", array_merge(
			['SPC', '0200', '1', $iban, 'S', $name, $street, '', $zip, $city, $country],
			array_fill(0, 7, ''),
			[number_format($amount, 2, '.', ''), $currency],
			array_fill(0, 7, ''),
			[$reference_type, $reference_value, $info, 'EPD']
		));
	}

	/**
	 * PAY by square payload, the QR standard used by Slovak banks.
	 */
	private static function pay_by_square_payload($iban, $amount, $reference, $message) {
		$name = self::supplier_name();
		if ($name === '') {
			return '';
		}
		$variable_symbol = substr(preg_replace('/\D+/', '', (string) $reference), -10);
		$note = self::sanitize_message($message !== '' ? $message : $reference);
		return VSTRB_Pay_By_Square::payload($amount, 'EUR', $variable_symbol, $note, $iban, $name);
	}

	private static function supplier_name() {
		$name = self::sanitize_message((string) get_option('vstrb_invoice_supplier_name', ''));
		if ($name === '') {
			$name = self::sanitize_message(get_bloginfo('name'));
		}
		return $name;
	}

	/**
	 * EPC QR (SEPA credit transfer) payload, used for Slovak EUR accounts.
	 */
	private static function epc_payload($iban, $amount, $reference, $message) {
		$name = self::supplier_name();
		if ($name === '') {
			return '';
		}

		$variable_symbol = substr(preg_replace('/\D+/', '', (string) $reference), -10);
		$remittance = self::sanitize_message($message !== '' ? $message : $reference);
		if ($variable_symbol !== '') {
			$remittance = trim('VS' . $variable_symbol . ' ' . $remittance);
		}
		// SEPA transfers accept only a basic Latin character set, so letters such as "ř" or "ü" are transliterated.
		$name = remove_accents($name);
		$remittance = remove_accents($remittance);

		return implode("\n", [
			'BCD',
			'002',
			'1',
			'SCT',
			'',
			function_exists('mb_substr') ? mb_substr($name, 0, 70) : substr($name, 0, 70),
			$iban,
			'EUR' . number_format($amount, 2, '.', ''),
			'',
			'',
			$remittance,
		]);
	}

	private static function sanitize_message($message) {
		$message = wp_strip_all_tags((string) $message);
		$message = preg_replace('/[\x00-\x1F\x7F:*]/u', ' ', $message);
		$message = preg_replace('/\s+/u', ' ', trim((string) $message));
		if (function_exists('mb_substr')) {
			return mb_substr((string) $message, 0, 60);
		}
		return substr((string) $message, 0, 60);
	}
}
