<?php
/** Private reservation page for guests. */
if (!defined('ABSPATH')) exit;

final class VSTRB_Guest_Portal {
	const SHORTCODE = 'vstrb_guest_portal';
	const TOKEN_PARAM = 'vstrb_guest_token';
	const BOOKING_PARAM = 'vstrb_guest_booking';
	const TEXT_DOMAIN = 'vachr-short-term-rental-reservations';
	private static $page_id_cache = null;
	private static $page_url_cache = null;

	public static function register() {
		add_shortcode(self::SHORTCODE, [__CLASS__, 'render']);
	}

	private static function access_token($booking_id, $email) {
		return hash_hmac('sha256', (int) $booking_id . '|' . strtolower(trim((string) $email)), wp_salt('auth'));
	}

	public static function page_id() {
		if (self::$page_id_cache !== null) return (int) self::$page_id_cache;
		$configured_id = absint(get_option('vstrb_guest_portal_page_id', 0));
		if ($configured_id > 0) {
			$configured_page = get_post($configured_id);
			if ($configured_page && $configured_page->post_type === 'page' && $configured_page->post_status === 'publish' && has_shortcode((string) $configured_page->post_content, self::SHORTCODE)) {
				self::$page_id_cache = $configured_id;
				return $configured_id;
			}
		}
		$pages = get_posts([
			'post_type' => 'page',
			'post_status' => 'publish',
			'numberposts' => -1,
			'orderby' => 'ID',
			'order' => 'ASC',
			'fields' => 'ids',
			'no_found_rows' => true,
		]);
		foreach ($pages as $page_id) {
			$page = get_post((int) $page_id);
			if ($page && has_shortcode((string) $page->post_content, self::SHORTCODE)) {
				self::$page_id_cache = (int) $page_id;
				return (int) $page_id;
			}
		}
		self::$page_id_cache = 0;
		return 0;
	}

	public static function page_url() {
		if (self::$page_url_cache !== null) return self::$page_url_cache;
		$page_id = self::page_id();
		self::$page_url_cache = $page_id > 0 ? (string) get_permalink($page_id) : '';
		return self::$page_url_cache;
	}

	public static function create_page() {
		$existing_id = self::page_id();
		if ($existing_id > 0) return $existing_id;
		$page_id = wp_insert_post([
			'post_type' => 'page',
			'post_status' => 'publish',
			'post_title' => __('Guest Reservation Portal', self::TEXT_DOMAIN),
			'post_name' => 'guest-reservation-portal',
			'post_content' => '[' . self::SHORTCODE . ']',
		], true);
		if (is_wp_error($page_id)) return $page_id;
		$page_id = (int) $page_id;
		update_option('vstrb_guest_portal_page_id', $page_id, false);
		self::$page_id_cache = $page_id;
		self::$page_url_cache = null;
		return $page_id;
	}

	public static function handle_select_payment_method() {
		$booking_id = isset($_POST[self::BOOKING_PARAM]) ? absint(wp_unslash($_POST[self::BOOKING_PARAM])) : 0;
		$token = isset($_POST[self::TOKEN_PARAM]) ? strtolower(sanitize_text_field(wp_unslash($_POST[self::TOKEN_PARAM]))) : '';
		$method = isset($_POST['vstrb_payment_method']) ? sanitize_key(wp_unslash($_POST['vstrb_payment_method'])) : '';
		if (!self::validate_booking_token($booking_id, $token)) {
			wp_die(esc_html__('This reservation page link is invalid or has expired.', self::TEXT_DOMAIN), '', ['response' => 403]);
		}
		$booking = self::get_booking($booking_id);
		$portal_url = self::url_for_booking($booking);
		if ($portal_url === '') $portal_url = home_url('/');
		$actor = new VSTRB_Actor_Context('guest-portal', ['payments.link'], [(int) $booking->unit_id]);
		$result = VSTRB_Payment_Service::select_guest_payment_method($booking_id, $method, $actor);
		if (!$result->is_success()) {
			wp_safe_redirect(add_query_arg('vstrb_payment_error', '1', $portal_url));
			exit;
		}
		if (strpos($method, 'card_') === 0) {
			$link_result = VSTRB_Payment_Service::create_payment_link($booking_id, $actor);
			$payment_url = $link_result->is_success() ? esc_url_raw((string) ($link_result->get_data()['url'] ?? '')) : '';
			if ($payment_url !== '' && wp_http_validate_url($payment_url)) {
				wp_redirect($payment_url, 303); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- URL is returned by the configured payment provider.
				exit;
			}
			wp_safe_redirect(add_query_arg('vstrb_payment_error', '1', $portal_url));
			exit;
		}
		wp_safe_redirect(add_query_arg('vstrb_payment_method_selected', '1', $portal_url));
		exit;
	}

	public static function handle_guest_cancellation() {
		$booking_id_raw = wp_unslash($_POST[self::BOOKING_PARAM] ?? '');
		$token_raw = wp_unslash($_POST[self::TOKEN_PARAM] ?? '');
		$booking_id = is_scalar($booking_id_raw) ? absint($booking_id_raw) : 0;
		$token = is_scalar($token_raw) ? strtolower(sanitize_text_field((string) $token_raw)) : '';
		$portal_url = self::validate_booking_token($booking_id, $token) ? self::url_for_booking(self::get_booking($booking_id)) : home_url('/');
		if (!self::validate_booking_token($booking_id, $token)) wp_die(esc_html__('This reservation page link is invalid or has expired.', self::TEXT_DOMAIN), '', ['response' => 403]);
		$nonce_raw = wp_unslash($_POST['vstrb_guest_cancel_nonce'] ?? '');
		if (!is_scalar($nonce_raw) || !wp_verify_nonce(sanitize_text_field((string) $nonce_raw), 'vstrb_guest_cancel_' . $booking_id)) {
			wp_safe_redirect(add_query_arg('vstrb_cancel_result', 'failed', $portal_url));
			exit;
		}
		if (empty($_POST['vstrb_guest_confirm_cancel'])) {
			wp_safe_redirect(add_query_arg('vstrb_cancel_result', 'failed', $portal_url));
			exit;
		}
		$booking = self::get_booking($booking_id);
		if (!$booking || self::is_imported_booking($booking) || !in_array((string) $booking->status, ['pending', 'confirmed'], true) || !self::guest_cancellation_open($booking) || !VSTRB_Cancellation_Refunds::settings()['enabled']) {
			wp_safe_redirect(add_query_arg('vstrb_cancel_result', 'unavailable', $portal_url));
			exit;
		}
		$actor = new VSTRB_Actor_Context('guest-portal:booking-' . $booking_id, ['bookings.cancel'], [(int) $booking->unit_id]);
		$result = VSTRB_Reservation_Service::cancel_booking($booking_id, $actor);
		wp_safe_redirect(add_query_arg('vstrb_cancel_result', $result->is_success() ? 'success' : 'failed', $portal_url));
		exit;
	}

	/** True for reservations imported from a channel calendar (Booking.com, Airbnb, ...). */
	public static function is_imported_booking($booking) {
		$booking = is_array($booking) ? (object) $booking : $booking;
		return is_object($booking) && strpos((string) ($booking->source ?? ''), 'ical_') === 0;
	}

	private static function guest_cancellation_open($booking) {
		$date = is_object($booking) ? (string) ($booking->date_from ?? '') : (string) ($booking['date_from'] ?? '');
		$today = current_time('Y-m-d');
		if ($date > $today) return true;
		if ($date < $today || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return false;
		$unit_id = is_object($booking) ? (int) ($booking->unit_id ?? 0) : (int) ($booking['unit_id'] ?? 0);
		$checkin_time = sanitize_text_field((string) get_post_meta($unit_id, '_vstrb_checkin', true));
		if (!preg_match('/^\d{1,2}:\d{2}$/', $checkin_time)) $checkin_time = '00:00';
		$checkin = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $date . ' ' . $checkin_time, wp_timezone());
		return $checkin && current_datetime() < $checkin;
	}

	public static function url_for_booking($booking) {
		if (is_numeric($booking)) {
			$booking = self::get_booking((int) $booking);
		} elseif (is_array($booking)) {
			$booking = (object) $booking;
		}
		if (!$booking || empty($booking->id) || empty($booking->customer_email)) {
			return '';
		}
		$page_url = self::page_url();
		if ($page_url === '') {
			return '';
		}
		return add_query_arg([
			self::BOOKING_PARAM => (int) $booking->id,
			self::TOKEN_PARAM => self::access_token((int) $booking->id, (string) $booking->customer_email),
		], $page_url);
	}

	private static function get_booking($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d LIMIT 1", (int) $booking_id));
	}

	public static function validate_booking_token($booking_id, $token) {
		$booking_id = absint($booking_id);
		$token = strtolower((string) $token);
		$booking = $booking_id > 0 ? self::get_booking($booking_id) : null;
		return $booking && preg_match('/^[a-f0-9]{64}$/', $token)
			&& hash_equals(self::access_token($booking_id, (string) $booking->customer_email), $token);
	}

	public static function get_booking_for_portal_token($booking_id, $token) {
		return self::validate_booking_token($booking_id, $token) ? self::get_booking($booking_id) : null;
	}

	private static function get_meta($booking_id, $key, $default = '') {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$value = $wpdb->get_var($wpdb->prepare(
			"SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1",
			(int) $booking_id,
			(string) $key
		));
		return $value === null ? (string) $default : (string) $value;
	}

	private static function enabled_payment_methods($booking_id) {
		$stored = self::get_meta($booking_id, 'payment_methods_enabled', '');
		$methods = json_decode($stored, true);
		if (!is_array($methods)) {
			$defaults = VSTRB_Shortcodes::booking_form_defaults();
			$methods = [];
			if (!empty($defaults['enable_stripe'])) $methods[] = 'card_stripe';
			if (!empty($defaults['enable_mollie'])) $methods[] = 'card_mollie';
			if (!empty($defaults['enable_paypal'])) $methods[] = 'card_paypal';
			if (!empty($defaults['enable_bank_transfer'])) $methods[] = 'bank_transfer';
			if (!empty($defaults['enable_cash'])) $methods[] = 'cash';
		}
		$current_method = self::get_meta($booking_id, 'payment_method', '');
		$current_provider = self::get_meta($booking_id, 'payment_provider', '');
		if ($current_method === 'card' && in_array($current_provider, VSTRB_Booking_Service::gateway_providers(), true)) $methods[] = 'card_' . $current_provider;
		elseif (in_array($current_method, ['bank_transfer', 'cash'], true)) $methods[] = $current_method;
		$methods = array_values(array_unique(array_intersect(['card_stripe', 'card_mollie', 'card_paypal', 'bank_transfer', 'cash'], array_map('sanitize_key', $methods))));
		if ((string) get_option('vstrb_payment_stripe_secret_key', '') === '') $methods = array_values(array_diff($methods, ['card_stripe']));
		if ((string) get_option('vstrb_payment_mollie_api_key', '') === '') $methods = array_values(array_diff($methods, ['card_mollie']));
		if (!VSTRB_PayPal::is_configured()) $methods = array_values(array_diff($methods, ['card_paypal']));
		return $methods;
	}

	private static function payment_method_label($method) {
		$labels = [
			'card_stripe' => __('Payment card (Stripe)', self::TEXT_DOMAIN),
			'card_mollie' => __('Payment card (Mollie)', self::TEXT_DOMAIN),
			'card_paypal' => __('PayPal', self::TEXT_DOMAIN),
			'bank_transfer' => __('Bank transfer', self::TEXT_DOMAIN),
			'cash' => __('Cash', self::TEXT_DOMAIN),
		];
		return $labels[$method] ?? '';
	}

	private static function no_cache() {
		if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
		if (!headers_sent()) nocache_headers();
	}

	private static function money($amount, $currency) {
		return number_format_i18n((float) $amount, 2) . ' ' . strtoupper((string) $currency);
	}

	private static function switch_to_customer_locale($locale) {
		$locale = str_replace('-', '_', sanitize_text_field((string) $locale));
		if ($locale === '') return false;
		if (function_exists('PLL') && PLL()->model) {
			$language = PLL()->model->get_language($locale);
			if ($language && !empty($language->locale)) $locale = (string) $language->locale;
		}
		if (!preg_match('/^[a-z]{2}_[A-Z]{2}$/', $locale)) {
			$locale = [
				'cs' => 'cs_CZ', 'de' => 'de_DE', 'en' => 'en_US', 'es' => 'es_ES',
				'fr' => 'fr_FR', 'it' => 'it_IT', 'ja' => 'ja', 'nl' => 'nl_NL',
				'pl' => 'pl_PL', 'pt' => 'pt_PT', 'ru' => 'ru_RU', 'zh' => 'zh_CN',
			][strtolower(substr($locale, 0, 2))] ?? $locale;
		}
		$switched = function_exists('switch_to_locale') ? switch_to_locale($locale) : false;
		$domain = self::TEXT_DOMAIN;
		$mofile = VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
		unload_textdomain($domain, true);
		if (is_readable($mofile)) load_textdomain($domain, $mofile);
		return ['switched' => $switched];
	}

	private static function restore_site_locale($switched) {
		if (!is_array($switched)) return;
		if (!empty($switched['switched']) && function_exists('restore_previous_locale')) restore_previous_locale();
		$domain = self::TEXT_DOMAIN;
		$locale = function_exists('determine_locale') ? determine_locale() : get_locale();
		$mofile = VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';
		unload_textdomain($domain, true);
		if (is_readable($mofile)) load_textdomain($domain, $mofile);
	}

	private static function checkin_unlocks_at($booking, $unit_id) {
		$date = (string) ($booking->date_from ?? '');
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return null;
		// Unlock at the start of the day, "Send days before arrival" days ahead (apartment arrival instructions setting; default 1).
		$days_before_raw = get_post_meta($unit_id, '_vstrb_arrival_instructions_days_before', true);
		$days_before = $days_before_raw === '' ? 1 : max(0, min(365, (int) $days_before_raw));
		try {
			$arrival = new DateTimeImmutable($date . ' 00:00:00', wp_timezone());
			return $arrival->modify('-' . $days_before . ' days');
		} catch (Exception $e) {
			return null;
		}
	}

	public static function arrival_requirement_options() {
		return [
			'time' => __('Only by time (no conditions)', self::TEXT_DOMAIN),
			'paid' => __('After payment is complete', self::TEXT_DOMAIN),
			'registered' => __('After guest registration is complete', self::TEXT_DOMAIN),
			'paid_registered' => __('After payment and guest registration are complete', self::TEXT_DOMAIN),
		];
	}

	/** Requirement for showing arrival instructions: apartment override, else global option. One of time|paid|registered|paid_registered. */
	public static function arrival_requirement($unit_id) {
		$allowed = ['time', 'paid', 'registered', 'paid_registered'];
		$value = (string) get_post_meta($unit_id, '_vstrb_arrival_instructions_requirement', true);
		if (!in_array($value, $allowed, true)) $value = (string) get_option('vstrb_arrival_instructions_requirement', 'time');
		return in_array($value, $allowed, true) ? $value : 'time';
	}

	private static function render_arrival($booking, $unit_id, $locale, $payment_ok = true, $registration_ok = true) {
		$unlock_at = self::checkin_unlocks_at($booking, $unit_id);
		if (!$unlock_at) return '';
		$requirement = self::arrival_requirement($unit_id);
		$missing = [];
		if (in_array($requirement, ['paid', 'paid_registered'], true) && !$payment_ok) $missing[] = __('Complete the payment.', self::TEXT_DOMAIN);
		if (in_array($requirement, ['registered', 'paid_registered'], true) && !$registration_ok) $missing[] = __('Complete the guest registration.', self::TEXT_DOMAIN);
		if ($missing) {
			return '<section class="vstrb-guest-portal__section"><h2>' . esc_html__('Arrival information', self::TEXT_DOMAIN) . '</h2><p>' . esc_html__('Arrival information will be shown once the following is done:', self::TEXT_DOMAIN) . '</p><ul><li>' . implode('</li><li>', array_map('esc_html', $missing)) . '</li></ul></section>';
		}
		if (current_datetime() < $unlock_at) {
			return '<section class="vstrb-guest-portal__section"><h2>' . esc_html__('Arrival information', self::TEXT_DOMAIN) . '</h2><p>' . esc_html(sprintf(
				/* translators: %s: local date and time when arrival instructions become available. */
				__('Arrival information will be available from %s.', self::TEXT_DOMAIN),
				wp_date(get_option('date_format') . ' ' . get_option('time_format'), $unlock_at->getTimestamp())
			)) . '</p></section>';
		}
		$content = VSTRB_Shortcodes::guest_unit_content($unit_id, 'instructions', $locale, $booking);
		if ($content === '') return '';
		return '<section class="vstrb-guest-portal__section"><h2>' . esc_html__('Arrival information', self::TEXT_DOMAIN) . '</h2><div>' . wp_kses_post(wpautop($content)) . '</div></section>';
	}

	public static function render($atts = []) {
		self::no_cache();
		$booking_id = isset($_GET[self::BOOKING_PARAM]) ? absint(wp_unslash($_GET[self::BOOKING_PARAM])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$token = isset($_GET[self::TOKEN_PARAM]) ? strtolower(sanitize_text_field(wp_unslash($_GET[self::TOKEN_PARAM]))) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ($booking_id <= 0 || !preg_match('/^[a-f0-9]{64}$/', $token)) {
			return '<div class="vstrb-guest-portal"><p>' . esc_html__('This reservation page link is incomplete or invalid.', self::TEXT_DOMAIN) . '</p></div>';
		}
		$booking = self::get_booking($booking_id);
		if (!$booking || !hash_equals(self::access_token($booking_id, (string) $booking->customer_email), $token)) {
			return '<div class="vstrb-guest-portal"><p>' . esc_html__('This reservation page link is invalid or has expired.', self::TEXT_DOMAIN) . '</p></div>';
		}

		$unit_id = (int) $booking->unit_id;
		$locale = self::get_meta($booking_id, 'customer_locale', '');
		$switched_locale = self::switch_to_customer_locale($locale);
		$currency = strtoupper(self::get_meta($booking_id, 'payment_currency', (string) $booking->currency));
		$total = (float) self::get_meta($booking_id, 'payment_total_due', (string) $booking->total_price);
		$paid = (float) self::get_meta($booking_id, 'payment_amount_paid', '0');
		// payment_balance_due is stored at creation as the amount remaining after the first scheduled payment
		// (0 for full upfront payment), so it cannot be used to decide whether anything is still owed.
		$balance = max(0, $total - $paid);
		$amount_due_now = max(0, (float) self::get_meta($booking_id, 'payment_amount_due', (string) $balance));
		$refundable_deposit = max(0, (float) self::get_meta($booking_id, 'refundable_deposit', '0'));
		$payment_status = self::get_meta($booking_id, 'payment_status', $balance <= 0.009 ? 'paid' : 'pending');
		$status_labels = [
			'pending' => __('Pending', self::TEXT_DOMAIN),
			'confirmed' => __('Confirmed', self::TEXT_DOMAIN),
			'cancelled' => __('Cancelled', self::TEXT_DOMAIN),
			'blocked' => __('Unavailable', self::TEXT_DOMAIN),
		];
		$payment_labels = [
			'paid' => __('Paid', self::TEXT_DOMAIN),
			'partially_paid' => __('Partially paid', self::TEXT_DOMAIN),
			'pending' => __('Unpaid', self::TEXT_DOMAIN),
			'pending_manual' => __('Unpaid', self::TEXT_DOMAIN),
			'failed' => __('Payment failed', self::TEXT_DOMAIN),
		];
		$status = (string) $booking->status;
		$is_imported = self::is_imported_booking($booking);
		// Channel (iCal) reservations are stored as "blocked"; to the guest they are ordinary confirmed reservations.
		if ($is_imported && $status === 'blocked') $status = 'confirmed';
		$payment_status_label = $payment_labels[$payment_status] ?? __('Unpaid', self::TEXT_DOMAIN);
		$payment_method = self::get_meta($booking_id, 'payment_method', '');
		$enabled_payment_methods = $balance > 0.009 && in_array($status, ['pending', 'confirmed'], true) ? self::enabled_payment_methods($booking_id) : [];

		$css = '.vstrb-guest-portal{--gp-accent:#0f766e;--gp-border:#e2e8f0;--gp-muted:#64748b;max-width:760px;margin:24px auto;padding:0 12px;box-sizing:border-box}'
			. '.vstrb-guest-portal *{box-sizing:border-box}'
			. '.vstrb-guest-portal h1{margin:0 0 4px;font-size:1.8rem;line-height:1.2}'
			. '.vstrb-guest-portal__lead{margin:0 0 20px;color:var(--gp-muted)}'
			. '.vstrb-guest-portal__section{margin:0 0 20px;padding:clamp(16px,3vw,26px);border:1px solid var(--gp-border);border-radius:14px;background:#fff;box-shadow:0 2px 10px rgba(15,23,42,.05)}'
			. '.vstrb-guest-portal__section h2{margin:0 0 16px;padding-bottom:12px;border-bottom:1px solid var(--gp-border);font-size:1.25rem;line-height:1.3}'
			. '.vstrb-guest-portal__section h3{margin:20px 0 8px;font-size:1.05rem}'
			. '.vstrb-guest-portal__badge{display:inline-block;padding:3px 12px;border-radius:999px;font-size:.85rem;font-weight:600;background:#f1f5f9;color:#334155}'
			. '.vstrb-guest-portal__badge--ok{background:#dcfce7;color:#14532d}.vstrb-guest-portal__badge--warn{background:#fef3c7;color:#78350f}.vstrb-guest-portal__badge--bad{background:#fee2e2;color:#7f1d1d}'
			. '.vstrb-guest-portal__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:16px 20px;margin:0}'
			. '.vstrb-guest-portal__grid dt{margin:0 0 2px;font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:var(--gp-muted)}'
			. '.vstrb-guest-portal__grid dd{margin:0;font-weight:600}.vstrb-guest-portal__grid dd small{font-weight:400;color:var(--gp-muted)}'
			. '.vstrb-guest-portal__sum{width:100%;margin:0 0 4px;border-collapse:collapse}'
			. '.vstrb-guest-portal__sum th,.vstrb-guest-portal__sum td{padding:9px 0;border:0;border-bottom:1px solid var(--gp-border);background:none;text-align:left;font-weight:400}'
			. '.vstrb-guest-portal__sum td{text-align:right;font-weight:600;white-space:nowrap}'
			. '.vstrb-guest-portal__sum tr.is-due th,.vstrb-guest-portal__sum tr.is-due td{padding:14px 0 6px;border-bottom:0;font-size:1.15rem;font-weight:700;color:var(--gp-accent)}'
			. '.vstrb-guest-portal__box{margin:16px 0 0;padding:14px 18px;border:1px solid var(--gp-border);border-left:4px solid var(--gp-accent);border-radius:8px;background:#f8fafc}'
			. '.vstrb-guest-portal__box h3{margin-top:0}.vstrb-guest-portal__box p:last-child{margin-bottom:0}'
			. '.vstrb-guest-portal .vstrb-payment-qr{margin-top:0!important}.vstrb-guest-portal .vstrb-payment-qr-code img,.vstrb-guest-portal .vstrb-payment-qr-code canvas{display:block;max-width:200px;height:auto}'
			. '.vstrb-guest-portal__methods{margin:20px 0 0;padding:0;border:0}.vstrb-guest-portal__methods legend{padding:0;margin-bottom:8px;font-weight:700}'
			. '.vstrb-guest-portal__method{display:flex;align-items:center;gap:10px;margin:0 0 8px;padding:12px 16px;border:1px solid var(--gp-border);border-radius:10px;cursor:pointer;background:#fff}'
			. '.vstrb-guest-portal__method:has(input:checked){border-color:var(--gp-accent);background:#f0fdfa;box-shadow:0 0 0 1px var(--gp-accent)}'
			. '.vstrb-guest-portal__method input{margin:0}'
			. '.vstrb-guest-portal__btn{display:inline-block;margin-top:8px;padding:12px 24px;border:0;border-radius:8px;background:var(--gp-accent);color:#fff;font-size:1rem;font-weight:600;line-height:1.2;cursor:pointer;list-style:none}'
			. '.vstrb-guest-portal__btn:hover{filter:brightness(1.1)}'
			. '.vstrb-guest-portal__notice{margin:16px 0 0;padding:12px 16px;border-left:4px solid;border-radius:6px}'
			. '.vstrb-guest-portal__notice--ok{border-color:#16803c;background:#edfaef;color:#14532d}.vstrb-guest-portal__notice--warn{border-color:#dba617;background:#fcf8e3;color:#614b00}.vstrb-guest-portal__notice--bad{border-color:#b32d2e;background:#fcf0f1;color:#8a2424}'
			. '.vstrb-guest-portal summary::-webkit-details-marker{display:none}';
		$payment_badge = $payment_status === 'paid' ? 'ok' : ($payment_status === 'failed' ? 'bad' : 'warn');
		$status_badge = $status === 'confirmed' ? 'ok' : ($status === 'cancelled' ? 'bad' : 'warn');

		$out = '<div class="vstrb-guest-portal"><style>' . $css . '</style>';
		$out .= '<h1>' . esc_html__('Your reservation', self::TEXT_DOMAIN) . '</h1>';
		$out .= '<p class="vstrb-guest-portal__lead">' . esc_html(get_the_title($unit_id)) . ' &middot; #' . (int) $booking_id . '</p>';
		$out .= '<section class="vstrb-guest-portal__section"><h2>' . esc_html__('Reservation', self::TEXT_DOMAIN) . '</h2><dl class="vstrb-guest-portal__grid">';
		$out .= '<div><dt>' . esc_html__('Reservation status', self::TEXT_DOMAIN) . '</dt><dd><span class="vstrb-guest-portal__badge vstrb-guest-portal__badge--' . $status_badge . '">' . esc_html($status_labels[$status] ?? $status) . '</span></dd></div>';
		$out .= '<div><dt>' . esc_html__('Guest', self::TEXT_DOMAIN) . '</dt><dd>' . esc_html(trim((string) $booking->customer_name . ' ' . (string) $booking->customer_lastname)) . '</dd></div>';
		$out .= '<div><dt>' . esc_html__('Arrival', self::TEXT_DOMAIN) . '</dt><dd>' . esc_html((string) $booking->date_from) . ' <small>(' . esc_html((string) get_post_meta($unit_id, '_vstrb_checkin', true)) . ')</small></dd></div>';
		$out .= '<div><dt>' . esc_html__('Departure', self::TEXT_DOMAIN) . '</dt><dd>' . esc_html((string) $booking->date_to) . ' <small>(' . esc_html((string) get_post_meta($unit_id, '_vstrb_checkout', true)) . ')</small></dd></div>';
		$total_guests = (int) $booking->guests;
		$children_count = max(0, min($total_guests, (int) ($booking->children ?? 0)));
		$guests_detail = [sprintf(_n('%d adult', '%d adults', $total_guests - $children_count, self::TEXT_DOMAIN), $total_guests - $children_count)];
		if ($children_count > 0) {
			global $wpdb;
			$child_tables = VSTRB_DB::tables();
			$child_ages = $wpdb->get_col($wpdb->prepare("SELECT age FROM {$child_tables['booking_child_ages']} WHERE booking_id=%d ORDER BY child_index ASC", $booking_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$children_label = sprintf(_n('%d child', '%d children', $children_count, self::TEXT_DOMAIN), $children_count);
			if ($child_ages) {
				$children_label .= ' (' . implode(', ', array_map(static function ($age) {
					return (int) $age . ' ' . __('years', self::TEXT_DOMAIN);
				}, $child_ages)) . ')';
			}
			$guests_detail[] = $children_label;
		}
		$out .= '<div><dt>' . esc_html__('Guests', self::TEXT_DOMAIN) . '</dt><dd>' . $total_guests . ' <small>(' . esc_html(implode(', ', $guests_detail)) . ')</small></dd></div>';
		$out .= '</dl></section>';
		if (isset($_GET['vstrb_cancel_result'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tokenized booking link was validated above.
			$cancel_result = sanitize_key(wp_unslash($_GET['vstrb_cancel_result'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ($cancel_result === 'success') {
				$cancellation_id = self::get_meta($booking_id, 'cancellation_refund_id', '');
				$refund_rows = array_filter(VSTRB_Cancellation_Refunds::booking_refunds($booking_id), static function($row) use ($cancellation_id) { return $cancellation_id !== '' && (string) $row['cancellation_id'] === $cancellation_id; });
				$refunded = [];
				$refund_pending = false;
				$refund_failed = false;
				foreach ($refund_rows as $refund_row) {
					if ($refund_row['status'] === 'succeeded') {
						$currency_key = strtoupper((string) $refund_row['currency']);
						$refunded[$currency_key] = ($refunded[$currency_key] ?? 0.0) + (float) $refund_row['amount'];
					}
					elseif ($refund_row['status'] === 'pending') $refund_pending = true;
					elseif ($refund_row['status'] === 'failed') $refund_failed = true;
				}
				if ($refunded) {
					$refund_parts = [];
					foreach ($refunded as $currency_key => $amount) $refund_parts[] = number_format_i18n($amount, 2) . ' ' . $currency_key;
					$cancel_message = sprintf(__('Your reservation has been cancelled. Refunds totalling %s have been issued or are on their way.', self::TEXT_DOMAIN), implode(', ', $refund_parts));
					if ($refund_failed) $cancel_message .= ' ' . __('Some refunds could not be completed. Please contact the accommodation.', self::TEXT_DOMAIN);
					elseif ($refund_pending) $cancel_message .= ' ' . __('Any remaining refund is still being processed.', self::TEXT_DOMAIN);
				} elseif ($refund_pending) $cancel_message = __('Your reservation has been cancelled. Your refund is being processed.', self::TEXT_DOMAIN);
				elseif ($refund_failed) $cancel_message = __('Your reservation has been cancelled, but the refund could not be completed. Please contact the accommodation.', self::TEXT_DOMAIN);
				else $cancel_message = __('Your reservation has been cancelled. No automatic refund was due for this cancellation.', self::TEXT_DOMAIN);
				$cancel_notice = $refund_failed ? 'bad' : ($refund_pending ? 'warn' : 'ok');
				$out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--' . esc_attr($cancel_notice) . '" role="status">' . esc_html($cancel_message) . '</p>';
			}
			elseif ($cancel_result === 'unavailable') $out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--warn" role="alert">' . esc_html__('This reservation cannot be cancelled from the guest portal. Please contact the accommodation.', self::TEXT_DOMAIN) . '</p>';
			else $out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--bad" role="alert">' . esc_html__('We could not cancel this reservation. Please contact the accommodation.', self::TEXT_DOMAIN) . '</p>';
		}
		$cancellation_settings = VSTRB_Cancellation_Refunds::settings();
		if (!$is_imported && $cancellation_settings['enabled'] && in_array($status, ['pending', 'confirmed'], true) && self::guest_cancellation_open($booking)) {
			$out .= '<section class="vstrb-guest-portal__section"><h2>' . esc_html__('Cancellation policy', self::TEXT_DOMAIN) . '</h2><p>' . esc_html__('Refunds are calculated from the amounts successfully paid through Stripe or Mollie. The applicable percentage depends on how many days before check-in you cancel.', self::TEXT_DOMAIN) . '</p>';
			if ($cancellation_settings['rules']) {
				$out .= '<ul>';
				foreach ($cancellation_settings['rules'] as $rule) $out .= '<li>' . esc_html(sprintf(__('At least %1$d days before check-in: %2$s%% refund', self::TEXT_DOMAIN), (int) $rule['days'], number_format_i18n((float) $rule['percent'], 2))) . '</li>';
				$out .= '</ul>';
			}
			$out .= '<p>' . esc_html__('Cancellations that do not meet any listed threshold are not refundable.', self::TEXT_DOMAIN) . '</p>';
			$out .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="vstrb_guest_cancel_booking"><input type="hidden" name="' . esc_attr(self::BOOKING_PARAM) . '" value="' . (int) $booking_id . '"><input type="hidden" name="' . esc_attr(self::TOKEN_PARAM) . '" value="' . esc_attr($token) . '">';
			$out .= wp_nonce_field('vstrb_guest_cancel_' . $booking_id, 'vstrb_guest_cancel_nonce', true, false);
			$out .= '<label><input type="checkbox" name="vstrb_guest_confirm_cancel" value="1" required> ' . esc_html__('I understand that cancelling this reservation will release my booked dates.', self::TEXT_DOMAIN) . '</label><br><button type="submit" class="vstrb-guest-portal__btn">' . esc_html__('Cancel reservation', self::TEXT_DOMAIN) . '</button></form></section>';
		}
		$registration_anchor = 'vstrb-guest-registration-' . $booking_id;

		$payment_section_start = strlen($out);
		$out .= '<section class="vstrb-guest-portal__section"><h2>' . esc_html__('Payment', self::TEXT_DOMAIN) . ' <span class="vstrb-guest-portal__badge vstrb-guest-portal__badge--' . $payment_badge . '" style="margin-left:8px;vertical-align:middle">' . esc_html($payment_status_label) . '</span></h2>';
		$out .= '<table class="vstrb-guest-portal__sum"><tbody>';
		$out .= '<tr><th>' . esc_html__('Total', self::TEXT_DOMAIN) . '</th><td>' . esc_html(self::money($total, $currency)) . '</td></tr>';
		$out .= '<tr><th>' . esc_html__('Paid', self::TEXT_DOMAIN) . '</th><td>' . esc_html(self::money($paid, $currency)) . '</td></tr>';
		if ($refundable_deposit > 0.009) {
			$out .= '<tr><th>' . esc_html__('Refundable deposit', self::TEXT_DOMAIN) . '</th><td>' . esc_html(self::money($refundable_deposit, $currency)) . '</td></tr>';
		}
		$out .= '<tr><th>' . esc_html__('Remaining', self::TEXT_DOMAIN) . '</th><td>' . esc_html(self::money($balance, $currency)) . '</td></tr>';
		if ($balance > 0.009) {
			$out .= '<tr class="is-due"><th>' . esc_html__('Due now', self::TEXT_DOMAIN) . '</th><td>' . esc_html(self::money(min($balance, $amount_due_now), $currency)) . '</td></tr>';
		}
		$out .= '</tbody></table>';
		if ($balance > 0.009 && in_array('bank_transfer', $enabled_payment_methods, true)) {
			$invoice_number = self::get_meta($booking_id, 'invoice_number', '');
			$transfer_amount = number_format_i18n(min($balance, $amount_due_now), 2);
			$instructions = VSTRB_Shortcodes::guest_unit_content($unit_id, 'bank_transfer_instructions', $locale, [
				'booking_id' => $booking_id,
				'invoice_number' => $invoice_number,
				'payment_reference' => self::get_meta($booking_id, 'payment_reference', $invoice_number !== '' ? $invoice_number : (string) $booking_id),
				'payment_amount' => $transfer_amount,
				'payment_amount_due' => $transfer_amount,
				'payment_currency' => $currency,
				'total' => number_format_i18n($total, 2),
				'total_price' => number_format_i18n($total, 2),
				'refundable_deposit' => number_format_i18n($refundable_deposit, 2),
			]);
			if ($instructions !== '') {
				$out .= '<div class="vstrb-guest-portal__box"><h3>' . esc_html__('Bank transfer', self::TEXT_DOMAIN) . '</h3>' . wp_kses_post(wpautop($instructions)) . '</div>';
			} else {
				$out .= '<div class="vstrb-guest-portal__box"><p>' . esc_html__('Bank transfer details are not available yet. Please contact the accommodation.', self::TEXT_DOMAIN) . '</p></div>';
			}
			$qr_payload = VSTRB_Payment_QR::payload(
				min($balance, $amount_due_now),
				$currency,
				self::get_meta($booking_id, 'payment_reference', $invoice_number !== '' ? $invoice_number : (string) $booking_id),
				'',
				VSTRB_Payment_QR::booking_country($booking_id)
			);
			if ($qr_payload !== '') {
				ob_start();
				VSTRB_Payment_QR::render($qr_payload);
				VSTRB_Payment_QR::render_assets();
				$out .= '<div class="vstrb-guest-portal__box">' . ob_get_clean() . '</div>';
			}
		}
		if ($balance > 0.009 && $payment_method === 'cash') {
			$out .= '<div class="vstrb-guest-portal__box"><p>' . esc_html__('Cash payment is due at the accommodation.', self::TEXT_DOMAIN) . '</p></div>';
		}
		if ($balance > 0.009 && $enabled_payment_methods) {
			$current_choice = $payment_method === 'card' ? 'card_' . self::get_meta($booking_id, 'payment_provider', 'stripe') : $payment_method;
			$out .= '<form class="vstrb-guest-portal__payment-methods" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="vstrb_guest_select_payment_method"><input type="hidden" name="' . esc_attr(self::BOOKING_PARAM) . '" value="' . (int) $booking_id . '"><input type="hidden" name="' . esc_attr(self::TOKEN_PARAM) . '" value="' . esc_attr($token) . '"><fieldset class="vstrb-guest-portal__methods"><legend>' . esc_html__('Choose a payment method', self::TEXT_DOMAIN) . '</legend>';
			foreach ($enabled_payment_methods as $index => $method_option) {
				$checked = $current_choice === $method_option || (!in_array($current_choice, $enabled_payment_methods, true) && $index === 0);
				$out .= '<label class="vstrb-guest-portal__method"><input type="radio" name="vstrb_payment_method" value="' . esc_attr($method_option) . '" ' . checked($checked, true, false) . '> <span>' . esc_html(self::payment_method_label($method_option)) . '</span></label>';
			}
			$out .= '</fieldset><button type="submit" class="vstrb-guest-portal__btn">' . esc_html__('Continue to payment', self::TEXT_DOMAIN) . '</button></form>';
		} elseif ($balance > 0.009 && in_array($status, ['pending', 'confirmed'], true)) {
			$out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--warn" role="alert">' . esc_html__('No payment methods are available for this reservation. Please contact the accommodation.', self::TEXT_DOMAIN) . '</p>';
		}
		if (isset($_GET['vstrb_payment_error'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--bad" role="alert">' . esc_html__('We could not start this payment. Please try again or contact the accommodation.', self::TEXT_DOMAIN) . '</p>';
		}
		if (isset($_GET['vstrb_payment_method_selected'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--ok" role="status">' . esc_html__('Payment method updated. Follow the instructions above to complete your payment.', self::TEXT_DOMAIN) . '</p>';
		}
		$out .= '</section>';
		// Payments for channel reservations are handled by the channel, so there is nothing to show here.
		if ($is_imported) $out = substr($out, 0, $payment_section_start);
		if (in_array($status, ['pending', 'confirmed'], true)) {
			global $wpdb;
			$tables = VSTRB_DB::tables();
			$registered_guests = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(*) FROM {$tables['guest_registrations']} WHERE booking_id=%d",
				$booking_id
			));
			// Children are not required to be registered, only adults.
			$expected_guests = max(1, (int) $booking->guests - (int) ($booking->children ?? 0));
			$registration_complete = $registered_guests >= $expected_guests;
			$registration_shortcode = '[vstrb_guest_registration unit="' . $unit_id . '" booking_id="' . $booking_id . '" booking_token="' . esc_attr($token) . '" guest_count="' . $expected_guests . '" language="' . esc_attr($locale) . '"]';
			$out .= '<section class="vstrb-guest-portal__section" id="' . esc_attr($registration_anchor) . '"><h2>' . esc_html__('Guest registration', self::TEXT_DOMAIN) . '</h2>';
			if ($registration_complete) {
				$out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--ok"><strong>' . esc_html(sprintf(__('Guest registration is complete: %1$d of %2$d guests registered.', self::TEXT_DOMAIN), min($registered_guests, $expected_guests), $expected_guests)) . '</strong></p>';
			} else {
				$out .= '<p class="vstrb-guest-portal__notice vstrb-guest-portal__notice--warn"><strong>' . esc_html(sprintf(__('Guest registration is incomplete: %1$d of %2$d guests registered.', self::TEXT_DOMAIN), min($registered_guests, $expected_guests), $expected_guests)) . '</strong></p>';
				$out .= '<p>' . esc_html__('Fill in guest details for everyone staying in the apartment, including their identity documents.', self::TEXT_DOMAIN) . '</p>';
				$out .= '<details class="vstrb-guest-portal__registration-form"><summary class="vstrb-guest-portal__btn">' . esc_html__('Complete guest registration', self::TEXT_DOMAIN) . '</summary><div style="margin-top:18px">' . do_shortcode($registration_shortcode) . '</div></details>';
			}
			$out .= '</section>';
		}
		if ($status === 'confirmed') {
			// Reservations imported from channels (Booking.com, Airbnb) are settled outside this plugin, so they count as paid unless disabled.
			$is_channel_booking = strpos((string) $booking->source, 'ical_') === 0 && (int) get_option('vstrb_arrival_instructions_channel_paid', 1) === 1;
			$out .= self::render_arrival($booking, $unit_id, $locale, $is_channel_booking || $balance <= 0.009, !empty($registration_complete));
		}
		// Extension point (used by Pro for guest messaging). Runs while the guest's locale is active.
		$out .= (string) apply_filters('vstrb_guest_portal_sections', '', $booking, $token, $locale);
		$out .= '</div>';
		self::restore_site_locale($switched_locale);
		return $out;
	}
}

add_action('init', ['VSTRB_Guest_Portal', 'register']);
add_action('admin_post_vstrb_guest_select_payment_method', ['VSTRB_Guest_Portal', 'handle_select_payment_method']);
add_action('admin_post_nopriv_vstrb_guest_select_payment_method', ['VSTRB_Guest_Portal', 'handle_select_payment_method']);
add_action('admin_post_vstrb_guest_cancel_booking', ['VSTRB_Guest_Portal', 'handle_guest_cancellation']);
add_action('admin_post_nopriv_vstrb_guest_cancel_booking', ['VSTRB_Guest_Portal', 'handle_guest_cancellation']);
