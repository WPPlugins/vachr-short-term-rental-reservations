<?php
/**
 * Frontend shortcodes and styling.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

class VSTRB_Shortcodes {
	// These are intentional queries against the plugin's custom tables.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
	private static $unique_id_counter = 0;

	private static function unique_id($prefix) {
		self::$unique_id_counter++;
		return sanitize_key($prefix) . self::$unique_id_counter . '-' . wp_rand(1000, 9999);
	}

	public static function booking_form_design_options() {
		return [
			'classic' => __('Classic', 'vachr-short-term-rental-reservations'),
			'modern' => __('Modern', 'vachr-short-term-rental-reservations'),
			'dark' => __('Dark mode', 'vachr-short-term-rental-reservations'),
			'compact' => __('Compact', 'vachr-short-term-rental-reservations'),
			'old_fashion' => __('Old fashioned', 'vachr-short-term-rental-reservations'),
			'forest' => __('Forest', 'vachr-short-term-rental-reservations'),
			'coastal' => __('Coastal', 'vachr-short-term-rental-reservations'),
			'rose' => __('Rose', 'vachr-short-term-rental-reservations'),
			'lavender' => __('Lavender', 'vachr-short-term-rental-reservations'),
			'sunset' => __('Sunset', 'vachr-short-term-rental-reservations'),
			'monochrome' => __('Monochrome', 'vachr-short-term-rental-reservations'),
			'high_contrast' => __('High contrast', 'vachr-short-term-rental-reservations'),
			'alpine' => __('Alpine', 'vachr-short-term-rental-reservations'),
			'terracotta' => __('Terracotta', 'vachr-short-term-rental-reservations'),
		];
	}

	public static function booking_form_defaults() {
		$defaults = [
			'months' => 1,
			'grid' => 1,
			'currency' => strtoupper((string) get_option('vstrb_base_currency', 'EUR')),
			'language' => '',
			'enable_stripe' => false,
			'enable_mollie' => false,
			'enable_paypal' => false,
			'enable_bank_transfer' => false,
			'enable_cash' => false,
			'show_gender' => true,
			'show_country' => true,
			'show_children' => true,
			'show_children_ages' => true,
			'country' => '',
		];
		$saved = get_option('vstrb_booking_form_defaults', []);
		if (!is_array($saved)) {
			$saved = [];
		}
		$defaults['months'] = max(1, min(12, absint($saved['months'] ?? $defaults['months'])));
		$defaults['grid'] = max(1, min(6, $defaults['months'], absint($saved['grid'] ?? $defaults['grid'])));
		$language = sanitize_text_field((string) ($saved['language'] ?? ''));
		if ($language === '' || preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) {
			$defaults['language'] = $language;
		}
		foreach (['enable_stripe', 'enable_mollie', 'enable_paypal', 'enable_bank_transfer', 'enable_cash', 'show_gender', 'show_country', 'show_children', 'show_children_ages'] as $key) {
			if (array_key_exists($key, $saved)) {
				$defaults[$key] = self::parse_bool_shortcode_att($saved[$key], $defaults[$key]);
			}
		}
		$country = strtoupper(sanitize_text_field((string) ($saved['country'] ?? '')));
		if ($country === '' || VSTRB_Countries::is_valid($country)) {
			$defaults['country'] = $country;
		}
		return $defaults;
	}

	private static function safe_table_name($table_name) {
		$table_name = (string) $table_name;
		if ($table_name === '' || preg_match('/[^A-Za-z0-9_]/', $table_name)) {
			return '';
		}
		return $table_name;
	}

	private static function parse_bool_shortcode_att($value, $default = false) {
		if ($value === null || $value === '') {
			return (bool) $default;
		}
		if (is_bool($value)) {
			return $value;
		}
		$normalized = strtolower(trim((string) $value));
		return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
	}

	private static function render_billing_fields($name_prefix = 'billing_', $class_prefix = '', $required = false) {
		$name_prefix = (string) $name_prefix;
		$class_prefix = (string) $class_prefix;
		$required_attr = $required ? ' required' : '';
		$required_mark = $required ? ' *' : '';
		ob_start();
		?>
		<div class="vstrb-row">
			<div class="vstrb-field">
				<label><?php esc_html_e('Billing Name', 'vachr-short-term-rental-reservations'); ?></label>
				<input type="text" class="<?php echo esc_attr($class_prefix); ?>billing-name" name="<?php echo esc_attr($name_prefix); ?>name" autocomplete="section-vstrb-billing organization">
			</div>
		</div>
		<?php if (get_option('vstrb_hide_billing_company_ids', '0') !== '1') : ?>
		<div class="vstrb-row vstrb-row-half">
			<div class="vstrb-field">
				<label><?php esc_html_e('Company ID', 'vachr-short-term-rental-reservations'); ?></label>
				<input type="text" class="<?php echo esc_attr($class_prefix); ?>billing-company-id" name="<?php echo esc_attr($name_prefix); ?>ico" aria-label="ICO" inputmode="numeric" pattern="[0-9]*">
			</div>
			<div class="vstrb-field">
				<label><?php esc_html_e('VAT ID', 'vachr-short-term-rental-reservations'); ?></label>
				<input type="text" class="<?php echo esc_attr($class_prefix); ?>billing-vat-id" name="<?php echo esc_attr($name_prefix); ?>vat_id" autocomplete="section-vstrb-billing tax-id">
			</div>
		</div>
		<?php endif; ?>
		<div class="vstrb-row">
			<div class="vstrb-field">
				<label><?php echo esc_html__('Billing Street', 'vachr-short-term-rental-reservations') . esc_html($required_mark); ?></label>
				<input type="text" class="<?php echo esc_attr($class_prefix); ?>billing-street" name="<?php echo esc_attr($name_prefix); ?>street" autocomplete="section-vstrb-billing street-address"<?php echo $required_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static required attribute marker. ?>>
			</div>
		</div>
		<div class="vstrb-row vstrb-row-half">
			<div class="vstrb-field">
				<label><?php echo esc_html__('Billing City', 'vachr-short-term-rental-reservations') . esc_html($required_mark); ?></label>
				<input type="text" class="<?php echo esc_attr($class_prefix); ?>billing-city" name="<?php echo esc_attr($name_prefix); ?>city" autocomplete="section-vstrb-billing address-level2"<?php echo $required_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static required attribute marker. ?>>
			</div>
			<div class="vstrb-field">
				<label><?php echo esc_html__('ZIP Code', 'vachr-short-term-rental-reservations') . esc_html($required_mark); ?></label>
				<input type="text" class="<?php echo esc_attr($class_prefix); ?>billing-zip" name="<?php echo esc_attr($name_prefix); ?>zip" autocomplete="section-vstrb-billing postal-code"<?php echo $required_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static required attribute marker. ?>>
			</div>
		</div>
		<div class="vstrb-row">
			<div class="vstrb-field" style="max-width:calc(50% - 8px)">
				<label><?php echo esc_html__('Billing Country', 'vachr-short-term-rental-reservations') . esc_html($required_mark); ?></label>
				<select class="<?php echo esc_attr($class_prefix); ?>billing-country vstrb-country" name="<?php echo esc_attr($name_prefix); ?>country" autocomplete="section-vstrb-billing country"<?php echo $required_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static required attribute marker. ?>>
					<option value=""><?php esc_html_e('Select country', 'vachr-short-term-rental-reservations'); ?></option>
					<?php foreach (VSTRB_Countries::all() as $country_code => $country_name): ?>
						<option value="<?php echo esc_attr($country_code); ?>"><?php echo esc_html($country_name . ' (' . $country_code . ')'); ?></option>
					<?php endforeach; ?>
					</select>
				</div>
			</div>
		<?php
		return ob_get_clean();
	}

	private static function booking_meta_upsert($booking_id, $meta_key, $meta_value) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$meta_key = sanitize_key($meta_key);
		if ($booking_id <= 0 || $meta_key === '') {
			return false;
		}
		$id = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT id FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id ASC LIMIT 1",
			$booking_id,
			$meta_key
		));
		$data = ['booking_id' => $booking_id, 'meta_key' => $meta_key, 'meta_value' => (string) $meta_value];
		if ($id > 0) {
			return false !== $wpdb->update($t['booking_meta'], ['meta_value' => (string) $meta_value], ['id' => $id], ['%s'], ['%d']);
		}
		return false !== $wpdb->insert($t['booking_meta'], $data, ['%d', '%s', '%s']);
	}

	private static function billing_form_booking($booking_id, $external_id = '') {
		global $wpdb;
		$t = VSTRB_DB::tables();
		if ($booking_id > 0) {
			return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", $booking_id));
		}
		if ($external_id !== '') {
			return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE external_booking_id=%s ORDER BY id DESC LIMIT 1", $external_id));
		}
		return null;
	}

	/**
	 * Render a small public form for adding billing data to an existing booking.
	 * Use a booking ID plus the booking's price-offer token in the URL or shortcode.
	 */
	public static function billing_form($atts) {
		$atts = shortcode_atts([
			'booking_id' => '',
			'external_id' => '',
			'token' => '',
			'booking_id_param' => 'booking_id',
			'external_id_param' => 'external_id',
			'token_param' => 'token',
		], $atts, 'vstrb_billing_form');
		$booking_id = absint($atts['booking_id']);
		if ($booking_id <= 0) {
			$booking_id = absint(self::get_text_query_param($atts['booking_id_param']));
		}
		$external_id = sanitize_text_field($atts['external_id']);
		if ($external_id === '') {
			$external_id = self::get_text_query_param($atts['external_id_param']);
		}
		$booking = self::billing_form_booking($booking_id, $external_id);
		if (!$booking) {
			return '<div class="vstrb-error">' . esc_html__('Reservation not found.', 'vachr-short-term-rental-reservations') . '</div>';
		}
		$booking_id = (int) $booking->id;
		$token = sanitize_text_field($atts['token']);
		if ($token === '') {
			$token = self::get_text_query_param($atts['token_param']);
		}
		$stored_token = self::booking_meta_value_for_billing_form($booking_id, 'price_offer_token');
		$authorized = current_user_can(VSTRB_Admin::CAP_MANAGE_BOOKINGS) || ($token !== '' && $stored_token !== '' && hash_equals($stored_token, $token));
		if (!$authorized) {
			return '<div class="vstrb-error">' . esc_html__('This billing form link is invalid or expired.', 'vachr-short-term-rental-reservations') . '</div>';
		}
		self::enqueue_frontend(false);

		$status = '';
		$values = [];
		foreach (['name', 'ico', 'vat_id', 'street', 'city', 'zip', 'country'] as $field) {
			$key = 'billing_' . ($field === 'name' ? 'name' : $field);
			$values[$field] = self::booking_meta_value_for_billing_form($booking_id, $key);
		}
		if (isset($_POST['vstrb_save_billing_details'])) {
			check_admin_referer('vstrb_billing_form_' . $booking_id, 'vstrb_billing_nonce');
			$values = [
				'name' => sanitize_text_field(wp_unslash($_POST['billing_name'] ?? '')),
				'ico' => sanitize_text_field(wp_unslash($_POST['billing_ico'] ?? '')),
				'vat_id' => sanitize_text_field(wp_unslash($_POST['billing_vat_id'] ?? '')),
				'street' => sanitize_text_field(wp_unslash($_POST['billing_street'] ?? '')),
				'city' => sanitize_text_field(wp_unslash($_POST['billing_city'] ?? '')),
				'zip' => sanitize_text_field(wp_unslash($_POST['billing_zip'] ?? '')),
				'country' => strtoupper(sanitize_text_field(wp_unslash($_POST['billing_country'] ?? ''))),
			];
			if (($values['name'] === '' && $values['ico'] === '') || $values['street'] === '' || $values['city'] === '' || $values['zip'] === '' || !VSTRB_Countries::is_valid($values['country'])) {
				$status = 'error';
			} else {
				$meta = [
					'billing_enabled' => '1',
					'billing_name' => $values['name'],
					'billing_company_id' => $values['ico'],
					'billing_vat_id' => $values['vat_id'],
					'billing_street' => $values['street'],
					'billing_city' => $values['city'],
					'billing_zip' => $values['zip'],
					'billing_country' => $values['country'],
				];
				foreach ($meta as $key => $value) {
					self::booking_meta_upsert($booking_id, $key, $value);
				}
				global $wpdb;
				$t = VSTRB_DB::tables();
				if (!empty($t['invoices'])) {
					$wpdb->update($t['invoices'], [
						'billing_enabled' => 1,
						'billing_name' => $values['name'],
						'billing_company_id' => $values['ico'],
						'billing_vat_id' => $values['vat_id'],
						'billing_street' => $values['street'],
						'billing_city' => $values['city'],
						'billing_zip' => $values['zip'],
						'billing_country' => $values['country'],
					], ['booking_id' => $booking_id]);
				}
				$status = 'success';
			}
		}

		ob_start();
		if ($status === 'success') {
			echo '<div class="vstrb-success" role="status">' . esc_html__('Billing details saved.', 'vachr-short-term-rental-reservations') . '</div>';
		} elseif ($status === 'error') {
			echo '<div class="vstrb-error" role="alert">' . esc_html__('Please fill in the company or billing name and the complete address.', 'vachr-short-term-rental-reservations') . '</div>';
		}
		?>
		<form method="post" class="vstrb-billing-form" data-billing-values="<?php echo esc_attr(wp_json_encode($values)); ?>">
			<?php wp_nonce_field('vstrb_billing_form_' . $booking_id, 'vstrb_billing_nonce'); ?>
			<input type="hidden" name="vstrb_save_billing_details" value="1">
			<?php echo wp_kses(self::render_billing_fields('billing_', '', true), self::get_allowed_markup()); ?>
			<p><button type="submit" class="vstrb-btn vstrb-btn-primary"><?php esc_html_e('Save billing details', 'vachr-short-term-rental-reservations'); ?></button></p>
		</form>
		<?php
		return ob_get_clean();
	}

	private static function booking_meta_value_for_billing_form($booking_id, $meta_key) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		return (string) $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key=%s ORDER BY id DESC LIMIT 1", (int) $booking_id, sanitize_key($meta_key)));
	}

	private static function normalize_locale_code($locale) {
		$locale = strtolower(trim((string) $locale));
		$locale = str_replace('-', '_', $locale);
		if (preg_match('/^([a-z]{2})/', $locale, $m)) {
			return $m[1];
		}
		return '';
	}

	private static function resolve_wp_locale($language) {
		$language = sanitize_text_field((string) $language);
		$language = str_replace('-', '_', $language);
		if ($language === '') {
			return '';
		}
		if (function_exists('PLL') && PLL()->model) {
			$lang = PLL()->model->get_language($language);
			if ($lang && !empty($lang->locale)) {
				return (string) $lang->locale;
			}
		}
		if (preg_match('/^[a-z]{2}_[A-Z]{2}$/', $language)) {
			return $language;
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
		$key = strtolower(substr($language, 0, 2));
		return $map[$key] ?? $language;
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

	private static function normalize_unit_lookup_name($name) {
		$name = wp_strip_all_tags((string) $name);
		$name = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$name = remove_accents($name);
		$name = strtolower($name);
		$name = preg_replace('/[^a-z0-9]+/', ' ', $name);
		return trim((string) preg_replace('/\s+/', ' ', (string) $name));
	}

	private static function get_text_query_param($param) {
		$param = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string) $param);
		// Public lookup shortcodes accept read-only query parameters, so no nonce is required.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ($param === '' || !isset($_GET[$param])) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only public query parameter, sanitized after scalar normalization.
		$value = wp_unslash($_GET[$param]);
		if (is_array($value)) {
			$value = reset($value);
		}
		return sanitize_text_field((string) $value);
	}

	private static function find_unit_by_public_name($name, $match = 'exact') {
		$needle = self::normalize_unit_lookup_name($name);
		if ($needle === '') {
			return 0;
		}

		$units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
			'posts_per_page' => -1,
			'fields' => 'ids',
			'orderby' => 'title',
			'order' => 'ASC',
			'no_found_rows' => true,
		]);

		$contains_matches = [];
		foreach ((array) $units as $unit_id) {
			$names = [get_the_title((int) $unit_id)];
			$aliases = (string) get_post_meta((int) $unit_id, '_vstrb_public_lookup_names', true);
			if ($aliases !== '') {
				$names = array_merge($names, preg_split('/\r\n|\r|\n/', $aliases));
			}

			foreach ($names as $public_name) {
				$public_name = self::normalize_unit_lookup_name($public_name);
				if ($public_name === '') {
					continue;
				}
				if ($public_name === $needle) {
					return (int) $unit_id;
				}
				if ($match === 'contains' && (strpos($public_name, $needle) !== false || strpos($needle, $public_name) !== false)) {
					$contains_matches[(int) $unit_id] = (int) $unit_id;
				}
			}
		}

		return count($contains_matches) === 1 ? (int) reset($contains_matches) : 0;
	}

	private static function normalize_unit_lookup_code($code) {
		$code = strtolower(trim((string) $code));
		return preg_replace('/[^a-z0-9_\-]/', '', $code);
	}

	private static function find_unit_by_public_code($code) {
		$code = self::normalize_unit_lookup_code($code);
		if ($code === '') {
			return 0;
		}

		$units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
			'posts_per_page' => 2,
			'fields' => 'ids',
			'no_found_rows' => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Public lookup code is stored as post meta.
			'meta_query' => [
				[
					'key' => '_vstrb_public_lookup_code',
					'value' => $code,
					'compare' => '=',
				],
			],
		]);

		return count((array) $units) === 1 ? (int) $units[0] : 0;
	}

	private static function build_unit_placeholder_values($unit_id, $locale = '', $context = []) {
		$unit_id = (int) $unit_id;
		$lang = self::normalize_locale_code($locale);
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
		$values['price'] = $values['amount'];
		$values['reference'] = $payment_reference;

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

	private static function apply_unit_placeholders($content, $unit_id, $locale = '', $context = []) {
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

	private static function resolve_unit_content($unit_id, $field, $locale = '', $context = []) {
		$unit_id = (int) $unit_id;
		if (!VSTRB_DB::unit_exists($unit_id)) {
			return '';
		}
		$lang = self::normalize_locale_code($locale);
		if ($lang === '') {
			$lang = self::normalize_locale_code(get_locale());
		}
		$field = in_array($field, ['description', 'amenities', 'instructions', 'bank_transfer_instructions'], true) ? $field : 'description';
		$meta_map = [
			'description' => '_vstrb_description_i18n',
			'amenities' => '_vstrb_amenities_i18n',
			'instructions' => '_vstrb_instructions_i18n',
			'bank_transfer_instructions' => '_vstrb_bank_transfer_instructions_i18n',
		];
		$template_map = [
			'description' => '_vstrb_description_template_id',
			'amenities' => '_vstrb_amenities_template_id',
			'instructions' => '_vstrb_instructions_template_id',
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

		if ($field === 'instructions') {
			return self::apply_unit_placeholders((string) get_post_meta($unit_id, '_vstrb_instructions', true), $unit_id, $lang, $context);
		}
		if ($field === 'description') {
			$post = get_post($unit_id);
			return $post ? self::apply_unit_placeholders((string) $post->post_content, $unit_id, $lang, $context) : '';
		}
		if ($field === 'bank_transfer_instructions') {
			return self::apply_unit_placeholders((string) get_option('vstrb_payment_bank_details', ''), $unit_id, $lang, $context);
		}
		return '';
	}

	/** Resolve private apartment content for an authenticated guest reservation page. */
	public static function guest_unit_content($unit_id, $field, $locale = '', $booking = null) {
		return self::resolve_unit_content((int) $unit_id, (string) $field, (string) $locale, $booking);
	}

	public static function register() {
		add_action('wp_head', [__CLASS__, 'print_machine_availability_links'], 1);
		add_filter('the_password_form', [__CLASS__, 'preserve_password_form_query']);
		add_action('login_form_postpass', [__CLASS__, 'prepare_postpass_redirect'], 0);

		add_shortcode('vstrb_booking_form', [__CLASS__, 'booking_form']);
		add_shortcode('vstrb_billing_form', [__CLASS__, 'billing_form']);
		add_shortcode('vstrb_availability_calendar', [__CLASS__, 'availability_calendar']);
		add_shortcode('vstrb_search', [__CLASS__, 'search_form']);
		add_shortcode('vstrb_ai_availability', [__CLASS__, 'ai_availability']);
		add_shortcode('vstrb_guest_registration', [__CLASS__, 'guest_registration_form']);
		add_shortcode('vstrb_staff_bookings', [__CLASS__, 'staff_bookings']);
		add_shortcode('vstrb_staff_tasks', [__CLASS__, 'staff_tasks']);
		add_shortcode('vstrb_unit_description', [__CLASS__, 'unit_description']);
		add_shortcode('vstrb_unit_gallery', [__CLASS__, 'unit_gallery']);
		add_shortcode('vstrb_unit_details', [__CLASS__, 'unit_details']);
		add_shortcode('vstrb_unit_amenity_list', [__CLASS__, 'unit_amenity_list']);
		add_shortcode('vstrb_unit_arrival_instructions', [__CLASS__, 'unit_arrival_instructions']);
		add_shortcode('vstrb_unit_arrival_instructions_by_name', [__CLASS__, 'unit_arrival_instructions_by_name']);
		add_shortcode('vstrb_unit_arrival_instructions_by_code', [__CLASS__, 'unit_arrival_instructions_by_code']);
		add_shortcode('vstrb_unit_arrival_instructions_by_reservation', [__CLASS__, 'unit_arrival_instructions_by_reservation']);
		add_shortcode('vstrb_unit_bank_transfer_instructions', [__CLASS__, 'unit_bank_transfer_instructions']);
	}

	/** Advertise public availability endpoints without rendering dates in the page body. */
	public static function print_machine_availability_links() {
		if (is_admin() || !is_singular()) {
			return;
		}

		$post = get_queried_object();
		if (!$post instanceof WP_Post || $post->post_status !== 'publish') {
			return;
		}

		$units = [];
		$add_unit = static function($unit_id, $days = 180) use (&$units) {
			$unit_id = absint($unit_id);
			if (!$unit_id || get_post_status($unit_id) !== 'publish' || !VSTRB_DB::unit_exists($unit_id)) {
				return;
			}
			$days = max(30, min(366, absint($days) ?: 180));
			$units[$unit_id] = max($units[$unit_id] ?? 0, $days);
		};

		$shortcodes = ['vstrb_booking_form', 'vstrb_availability_calendar', 'vstrb_ai_availability'];
		$shortcode_regex = '/' . get_shortcode_regex($shortcodes) . '/s';
		if (preg_match_all($shortcode_regex, (string) $post->post_content, $matches, PREG_SET_ORDER)) {
			foreach ($matches as $match) {
				$attributes = shortcode_parse_atts($match[3] ?? '');
				if (!is_array($attributes)) {
					continue;
				}
				$days = $attributes['days'] ?? ($attributes['availability_days'] ?? 180);
				$add_unit($attributes['unit'] ?? 0, $days);
			}
		}

		$scan_blocks = static function($blocks) use (&$scan_blocks, $add_unit) {
			foreach ((array) $blocks as $block) {
				if (($block['blockName'] ?? '') === 'vstrb/booking-form') {
					$add_unit($block['attrs']['unit'] ?? 0, 180);
				}
				if (!empty($block['innerBlocks'])) {
					$scan_blocks($block['innerBlocks']);
				}
			}
		};
		if (function_exists('parse_blocks')) {
			$scan_blocks(parse_blocks((string) $post->post_content));
		}

		foreach ($units as $unit_id => $days) {
			$url = add_query_arg(
				['unit_id' => $unit_id, 'days' => $days],
				rest_url('vstrb/v1/availability')
			);
			echo '<link rel="alternate" type="application/json" href="' . esc_url($url) . '" />' . "\n";
		}
	}

	private static function current_request_url_with_query() {
		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_url(wp_unslash($_SERVER['REQUEST_URI'])) : '';
		if ($request_uri === '' || strpos($request_uri, '?') === false || preg_match('/[\r\n]/', $request_uri)) {
			return '';
		}
		return home_url($request_uri);
	}

	public static function preserve_password_form_query($form) {
		$redirect_url = self::current_request_url_with_query();
		if ($redirect_url === '') {
			return $form;
		}

		$hidden_referer = '<input type="hidden" name="_wp_http_referer" value="' . esc_attr($redirect_url) . '" />';
		$hidden_redirect = '<input type="hidden" name="redirect_to" value="' . esc_attr($redirect_url) . '" />';
		$form = (string) $form;

		$form = (string) preg_replace_callback('/\saction=([\'"])([^\'"]*action=postpass[^\'"]*)\1/i', static function($m) use ($redirect_url) {
			$quote = (string) $m[1];
			$action = html_entity_decode((string) $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			$action = add_query_arg('redirect_to', $redirect_url, $action);
			return ' action=' . $quote . esc_url($action) . $quote;
		}, $form, 1);

		if (strpos($form, 'name="_wp_http_referer"') !== false || strpos($form, "name='_wp_http_referer'") !== false) {
			$form = (string) preg_replace_callback('/<input[^>]+name=[\'"]_wp_http_referer[\'"][^>]*>/i', static function() use ($hidden_referer) {
				return $hidden_referer;
			}, $form, 1);
		} else {
			$form = self::insert_hidden_before_form_end($form, $hidden_referer);
		}

		if (strpos($form, 'name="redirect_to"') !== false || strpos($form, "name='redirect_to'") !== false) {
			return (string) preg_replace_callback('/<input[^>]+name=[\'"]redirect_to[\'"][^>]*>/i', static function() use ($hidden_redirect) {
				return $hidden_redirect;
			}, $form, 1);
		}

		return self::insert_hidden_before_form_end($form, $hidden_redirect);
	}

	private static function insert_hidden_before_form_end($form, $hidden) {
		if (stripos((string) $form, '</form>') !== false) {
			return (string) preg_replace_callback('/<\/form>/i', static function() use ($hidden) {
				return $hidden . '</form>';
			}, (string) $form, 1);
		}
		return (string) $form . (string) $hidden;
	}

	public static function prepare_postpass_redirect() {
		// WordPress' post password form does not include a plugin nonce; redirect_to is validated below.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$redirect_to = isset($_REQUEST['redirect_to']) ? sanitize_url(wp_unslash($_REQUEST['redirect_to'])) : '';
		if ($redirect_to === '' || preg_match('/[\r\n]/', $redirect_to)) {
			return;
		}

		$redirect_to = wp_validate_redirect(esc_url_raw($redirect_to), '');
		if ($redirect_to === '') {
			return;
		}

		$_POST['_wp_http_referer'] = $redirect_to;
		$_SERVER['HTTP_REFERER'] = $redirect_to;
	}

	private static function render_staff_line_list(array $lines) {
		if (empty($lines)) {
			return '';
		}
		$out = '<dl class="vstrb-staff-lines">';
		foreach ($lines as $label => $value) {
			$out .= '<div><dt>' . esc_html($label) . '</dt><dd>' . esc_html((string) $value) . '</dd></div>';
		}
		$out .= '</dl>';
		return $out;
	}

	private static function staff_bookings_styles() {
		return '<style>
			.vstrb-staff-view{display:grid;gap:18px}
			.vstrb-staff-list{display:grid;gap:10px}
			.vstrb-staff-card{border:1px solid #dcdcde;border-radius:6px;padding:12px;background:#fff}
			.vstrb-staff-card h4{margin:0 0 8px;font-size:16px}
			.vstrb-staff-lines{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:8px 14px;margin:0}
			.vstrb-staff-lines div{min-width:0;max-width:100%}
			.vstrb-staff-lines dt{font-weight:600;font-size:12px;color:#555;margin:0}
			.vstrb-staff-lines dd{min-width:0;max-width:100%;margin:2px 0 0;overflow-wrap:anywhere;word-break:break-word;line-height:1.35}
			@media (max-width:600px){.vstrb-staff-lines{grid-template-columns:minmax(0,1fr)}}
			.vstrb-staff-status-form{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:12px;padding-top:10px;border-top:1px solid #eee}
			.vstrb-staff-status-form select,.vstrb-staff-status-form button{min-height:34px}
			.vstrb-staff-notice{padding:10px 12px;background:#edfaef;border-left:4px solid #2e7d32}
			.vstrb-staff-status-chips{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 10px}
			.vstrb-staff-status-chip{display:inline-block;padding:4px 9px;border-radius:999px;font-size:12px;line-height:1.3;font-weight:700;white-space:nowrap}
			.vstrb-staff-status-chip--pending{background:#c62828;color:#fff}
		</style>';
	}

	public static function staff_bookings($atts) {
		global $wpdb;
		$atts = shortcode_atts([
			'email' => '',
			'unit' => 0,
			'days' => 0,
			'limit' => 50,
			'include_registrations' => '1',
			'status' => 'active',
			'fields' => '',
			'allow_status_edit' => '1',
			'allow_payment_edit' => '1',
			'include_imported' => '0',
		], $atts, 'vstrb_staff_bookings');
		$allow_status_edit = self::parse_bool_shortcode_att($atts['allow_status_edit'], true);
		$allow_payment_edit = self::parse_bool_shortcode_att($atts['allow_payment_edit'], true);
		$include_imported = self::parse_bool_shortcode_att($atts['include_imported'], false);

		$email = sanitize_email((string) $atts['email']);
		$rule = VSTRB_Staff_Access::get_rule($email);
		if (!$rule) {
			return '<p>' . esc_html__('No staff access rule found for this email.', 'vachr-short-term-rental-reservations') . '</p>';
		}
		if (trim((string) $atts['fields']) !== '') {
			$rule['fields'] = array_values(array_intersect(
				(array) ($rule['fields'] ?? []),
				VSTRB_Staff_Access::fields_from_shortcode((string) $atts['fields'])
			));
		}

		$t = VSTRB_DB::tables();
		$bookings_table = self::safe_table_name($t['bookings'] ?? '');
		$registrations_table = self::safe_table_name($t['guest_registrations'] ?? '');
		if ($bookings_table === '' || $registrations_table === '') {
			return '<p>' . esc_html__('No bookings found.', 'vachr-short-term-rental-reservations') . '</p>';
		}
		$unit_id = max(0, (int) $atts['unit']);
		$days = max(0, min(365, (int) $atts['days']));
		$limit = max(1, min(200, (int) $atts['limit']));
		$today = current_time('Y-m-d');
		$selected_booking_id = isset($_GET['vstrb_booking_id']) ? absint(wp_unslash($_GET['vstrb_booking_id'])) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status_notice = '';
		if ($allow_status_edit && isset($_POST['vstrb_staff_booking_status'])) {
			$posted_booking_id = absint(wp_unslash($_POST['booking_id'] ?? 0));
			$new_status = sanitize_key(wp_unslash($_POST['booking_status'] ?? ''));
			$allowed_statuses = ['pending', 'confirmed', 'cancelled', 'blocked'];
			if ($posted_booking_id > 0 && in_array($new_status, $allowed_statuses, true) && check_admin_referer('vstrb_staff_booking_status_' . $posted_booking_id, 'vstrb_staff_booking_nonce')) {
				$previous_status = (string) $wpdb->get_var($wpdb->prepare(
					"SELECT status FROM {$bookings_table} WHERE id=%d",
					$posted_booking_id
				));
				$updated = $wpdb->update($bookings_table, ['status' => $new_status], ['id' => $posted_booking_id], ['%s'], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ($updated !== false && $updated > 0 && $new_status === 'confirmed' && $previous_status !== 'confirmed') {
					VSTRB_Integration_Events::booking_confirmed($posted_booking_id);
					VSTRB_Emails::notify_customer_confirmed($posted_booking_id);
				}
				$status_notice = $updated === false ? __('The reservation status could not be changed.', 'vachr-short-term-rental-reservations') : __('Reservation status updated.', 'vachr-short-term-rental-reservations');
				$selected_booking_id = $posted_booking_id;
			}
		}
		if ($allow_payment_edit && isset($_POST['vstrb_staff_booking_payment'])) {
			$posted_booking_id = absint(wp_unslash($_POST['booking_id'] ?? 0));
			if ($posted_booking_id > 0 && check_admin_referer('vstrb_staff_booking_payment_' . $posted_booking_id, 'vstrb_staff_payment_nonce')) {
				$payment_actor = new VSTRB_Actor_Context('staff:' . $rule['email'], ['payments.record'], $unit_id > 0 ? [$unit_id] : null);
				$paid_ok = VSTRB_Payment_Service::record_payment($posted_booking_id, ['provider' => 'manual'], $payment_actor)->is_success();
				$status_notice = $paid_ok ? __('Payment marked as paid and invoice matched.', 'vachr-short-term-rental-reservations') : __('Unable to mark payment as paid.', 'vachr-short-term-rental-reservations');
				$selected_booking_id = $posted_booking_id;
			}
		}

		$where = [];
		$params = [];
		if ($selected_booking_id > 0) {
			$where[] = 'id = %d';
			$params[] = $selected_booking_id;
		} else {
			$where[] = 'date_to >= %s';
			$params[] = $today;
			if ($days > 0) {
				$where[] = 'date_from <= %s';
				$params[] = gmdate('Y-m-d', strtotime($today . ' +' . $days . ' days'));
			}
		}
		if ($unit_id > 0) {
			$where[] = 'unit_id = %d';
			$params[] = $unit_id;
		}
		if (!$selected_booking_id && (string) $atts['status'] === 'active') {
			if ($include_imported) {
				// Imported iCal reservations (Airbnb, Booking.com, ...) are stored as blocked rows with an ical_* source.
				$where[] = "(status NOT IN ('cancelled','blocked') OR (status = 'blocked' AND LEFT(source, 5) = 'ical_'))";
			} else {
				$where[] = "status NOT IN ('cancelled','blocked')";
			}
		}
		$where_sql = implode(' AND ', $where);
		$bookings = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query with validated table name.
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is validated and WHERE fragments are static placeholders.
				"SELECT * FROM {$bookings_table} WHERE {$where_sql} ORDER BY date_from ASC, id ASC LIMIT %d",
				...array_merge($params, [$limit])
			)
		);

		$include_registrations = self::parse_bool_shortcode_att($atts['include_registrations'], true);
		$registration_groups = [];
		if ($include_registrations) {
			$reg_where = ['date_to >= %s', 'date_from <= %s'];
			$date_to = $days > 0 ? gmdate('Y-m-d', strtotime($today . ' +' . $days . ' days')) : '9999-12-31';
			$reg_params = [$today, $date_to];
			if ($unit_id > 0) {
				$reg_where[] = 'unit_id = %d';
				$reg_params[] = $unit_id;
			}
			$reg_where_sql = implode(' AND ', $reg_where);
			$reg_rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query with validated table name.
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is validated and WHERE fragments are static placeholders.
					"SELECT * FROM {$registrations_table} WHERE {$reg_where_sql} ORDER BY date_from ASC, unit_id ASC, id ASC LIMIT %d",
					...array_merge($reg_params, [$limit * 5])
				)
			);
			foreach ((array) $reg_rows as $row) {
				$key = !empty($row->booking_reference)
					? 'ref:' . (int) $row->unit_id . ':' . (string) $row->booking_reference
					: 'stay:' . (int) $row->unit_id . ':' . (string) $row->date_from . ':' . (string) $row->date_to . ':' . (string) $row->email;
				if (!isset($registration_groups[$key])) {
					$registration_groups[$key] = [];
				}
				$registration_groups[$key][] = $row;
			}
		}

		$out = self::staff_bookings_styles();
		$out .= '<div class="vstrb vstrb-staff-view">';
		if ($status_notice !== '') {
			$out .= '<p class="vstrb-staff-notice">' . esc_html($status_notice) . '</p>';
		}
		if ($selected_booking_id > 0) {
			$clear_url = remove_query_arg('vstrb_booking_id', get_permalink());
			$out .= '<p>' . esc_html(sprintf(__('Showing reservation #%d.', 'vachr-short-term-rental-reservations'), $selected_booking_id)) . ' <a href="' . esc_url($clear_url) . '">' . esc_html__('Show all current and upcoming reservations', 'vachr-short-term-rental-reservations') . '</a></p>';
		}
		$out .= '<section><h3>' . esc_html__('Bookings', 'vachr-short-term-rental-reservations') . '</h3>';
		if (empty($bookings)) {
			$out .= '<p>' . esc_html__('No bookings found.', 'vachr-short-term-rental-reservations') . '</p>';
		} else {
			$out .= '<div class="vstrb-staff-list">';
			foreach ($bookings as $booking) {
				$title = get_the_title((int) ($booking->unit_id ?? 0));
				$out .= '<article class="vstrb-staff-card"><h4>' . esc_html($title) . '</h4>';
				$out .= '<div class="vstrb-staff-status-chips">';
				if (VSTRB_Staff_Access::can($rule, 'status')) {
					$booking_status = (string) ($booking->status ?? '');
					$booking_status_label = $booking_status === 'pending' ? __('Pending', 'vachr-short-term-rental-reservations') : __('Confirmed', 'vachr-short-term-rental-reservations');
					$out .= '<span class="vstrb-staff-status-chip' . ($booking_status === 'pending' ? ' vstrb-staff-status-chip--pending' : '') . '">' . esc_html__('Reservation:', 'vachr-short-term-rental-reservations') . ' ' . esc_html($booking_status_label) . '</span>';
				}
				$out .= '</div>';
				$out .= self::render_staff_line_list(VSTRB_Staff_Access::booking_lines($booking, $rule));
				$payment_status = '';
				$payment_table = self::safe_table_name($t['payments'] ?? '');
				if ($payment_table !== '') {
					$payment_status = (string) $wpdb->get_var($wpdb->prepare(
						"SELECT status FROM {$payment_table} WHERE booking_id=%d ORDER BY id DESC LIMIT 1",
						(int) $booking->id
					));
				}
				$booking_meta_table = self::safe_table_name($t['booking_meta'] ?? '');
				$payment_paid_total = '';
				$payment_balance_due = '';
				if ($booking_meta_table !== '') {
					$stored_payment_status = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$booking_meta_table} WHERE booking_id=%d AND meta_key='payment_status' ORDER BY id DESC LIMIT 1", (int) $booking->id));
					if ($stored_payment_status !== null && $stored_payment_status !== '') $payment_status = (string) $stored_payment_status;
					$payment_paid_total = (string) $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$booking_meta_table} WHERE booking_id=%d AND meta_key='payment_amount_paid' ORDER BY id DESC LIMIT 1", (int) $booking->id));
					$payment_balance_due = (string) $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$booking_meta_table} WHERE booking_id=%d AND meta_key='payment_balance_due' ORDER BY id DESC LIMIT 1", (int) $booking->id));
				}
			$payment_status_label = $payment_status === 'paid' ? __('Paid', 'vachr-short-term-rental-reservations') : ($payment_status === 'partially_paid' ? __('Partially paid', 'vachr-short-term-rental-reservations') : __('Pending', 'vachr-short-term-rental-reservations'));
			if ((string) $booking->status === 'blocked') { $out .= '</article>'; continue; }
			$out .= '<div class="vstrb-staff-status-chips"><span class="vstrb-staff-status-chip' . ($payment_status !== 'paid' ? ' vstrb-staff-status-chip--pending' : '') . '">' . esc_html__('Payment:', 'vachr-short-term-rental-reservations') . ' ' . esc_html($payment_status_label) . '</span>';
			if ($payment_paid_total !== '') $out .= '<span class="vstrb-staff-status-chip">' . esc_html__('Paid:', 'vachr-short-term-rental-reservations') . ' ' . esc_html(number_format_i18n((float) $payment_paid_total, 2) . ' ' . (string) ($booking->currency ?? '')) . '</span>';
			if ($payment_balance_due !== '' && (float) $payment_balance_due > 0) $out .= '<span class="vstrb-staff-status-chip vstrb-staff-status-chip--pending">' . esc_html__('Remaining:', 'vachr-short-term-rental-reservations') . ' ' . esc_html(number_format_i18n((float) $payment_balance_due, 2) . ' ' . (string) ($booking->currency ?? '')) . '</span>';
			$out .= '</div>';
				$status_labels = ['pending' => __('Pending', 'vachr-short-term-rental-reservations'), 'confirmed' => __('Confirmed', 'vachr-short-term-rental-reservations'), 'cancelled' => __('Cancelled', 'vachr-short-term-rental-reservations'), 'blocked' => __('Blocked', 'vachr-short-term-rental-reservations')];
				if ($allow_status_edit && (string) $booking->status !== 'blocked') {
				$out .= '<form method="post" class="vstrb-staff-status-form"><input type="hidden" name="booking_id" value="' . (int) $booking->id . '">' . wp_nonce_field('vstrb_staff_booking_status_' . (int) $booking->id, 'vstrb_staff_booking_nonce', true, false) . '<label>' . esc_html__('Reservation status', 'vachr-short-term-rental-reservations') . ' <select name="booking_status">';
				foreach ($status_labels as $value => $label) $out .= '<option value="' . esc_attr($value) . '"' . selected((string) $booking->status, $value, false) . '>' . esc_html($label) . '</option>';
				$out .= '</select></label> <button type="submit" name="vstrb_staff_booking_status" value="1">' . esc_html__('Save status', 'vachr-short-term-rental-reservations') . '</button></form>';
				}
				if (!$allow_payment_edit || (string) $booking->status === 'blocked') {
					// Payment actions hidden for staff (or not applicable to imported blocks).
				} elseif ($payment_status !== 'paid') {
					$out .= '<form method="post" class="vstrb-staff-status-form" onsubmit="return confirm(\'' . esc_js(__('Mark this payment as paid?', 'vachr-short-term-rental-reservations')) . '\');"><input type="hidden" name="booking_id" value="' . (int) $booking->id . '">' . wp_nonce_field('vstrb_staff_booking_payment_' . (int) $booking->id, 'vstrb_staff_payment_nonce', true, false) . '<button type="submit" name="vstrb_staff_booking_payment" value="1">' . esc_html__('Mark payment as paid', 'vachr-short-term-rental-reservations') . '</button></form>';
				} else {
					$out .= '<p class="vstrb-staff-notice">' . esc_html__('Payment is paid.', 'vachr-short-term-rental-reservations') . '</p>';
				}
				$out .= '</article>';
			}
			$out .= '</div>';
		}
		$out .= '</section>';

		if ($include_registrations && !$selected_booking_id) {
			$out .= '<section><h3>' . esc_html__('Guest Registrations', 'vachr-short-term-rental-reservations') . '</h3>';
			if (empty($registration_groups)) {
				$out .= '<p>' . esc_html__('No registrations found.', 'vachr-short-term-rental-reservations') . '</p>';
			} else {
				$out .= '<div class="vstrb-staff-list">';
				foreach ($registration_groups as $group) {
					$rep = $group[0];
					$guest_names = [];
					foreach ($group as $guest) {
						$guest_names[] = trim((string) ($guest->first_name ?? '') . ' ' . (string) ($guest->last_name ?? ''));
					}
					$title = get_the_title((int) ($rep->unit_id ?? 0));
					$lines = VSTRB_Staff_Access::registration_group_lines(
						(int) ($rep->unit_id ?? 0),
						count($group),
						(string) ($rep->date_from ?? ''),
						(string) ($rep->date_to ?? ''),
						(string) ($rep->email ?? ''),
						(string) ($rep->source ?? ''),
						(string) ($rep->booking_reference ?? ''),
						$guest_names,
						$rule
					);
					$out .= '<article class="vstrb-staff-card"><h4>' . esc_html($title) . '</h4>';
					$out .= self::render_staff_line_list($lines);
					$out .= '</article>';
				}
				$out .= '</div>';
			}
			$out .= '</section>';
		}
		$out .= '</div>';
		return $out;
	}

	public static function staff_tasks($atts) {
		$atts = shortcode_atts(['email' => '', 'unit' => 0, 'days' => 90], $atts, 'vstrb_staff_tasks');
		self::enqueue_frontend(false);
		return VSTRB_Staff_Tasks::render_calendar(
			sanitize_email((string) $atts['email']),
			max(1, min(365, (int) $atts['days'])),
			max(0, (int) $atts['unit'])
		);
	}

	/** Translated apartment description as sanitized HTML (used by the accommodation search). */
	public static function unit_description_html($unit_id, $locale = '') {
		$content = self::resolve_unit_content((int) $unit_id, 'description', sanitize_text_field((string) $locale));
		return $content !== '' ? wp_kses_post(wpautop($content)) : '';
	}

	/** Translated names of the amenities assigned to the apartment. */
	public static function unit_amenity_names($unit_id, $locale = '') {
		$rows = self::resolve_unit_amenity_rows((int) $unit_id, sanitize_text_field((string) $locale));
		return array_values(array_filter(array_map(static function ($row) { return (string) ($row['name'] ?? ''); }, $rows)));
	}

	public static function unit_description($atts) {
		$atts = shortcode_atts(['unit' => 0, 'language' => ''], $atts, 'vstrb_unit_description');
		$content = self::resolve_unit_content((int) $atts['unit'], 'description', sanitize_text_field($atts['language']));
		return $content !== '' ? '<div class="vstrb-unit-description">' . wp_kses_post(wpautop($content)) . '</div>' : '';
	}

	/** Photo gallery built from the images assigned to the apartment. */
	private static function sanitize_gallery_background($color) {
		$color = sanitize_text_field((string) $color);
		$hex = sanitize_hex_color($color);
		if ($hex) return $hex;
		if (!preg_match('/^rgba\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(0(?:\.\d+)?|1(?:\.0+)?)\s*\)$/i', $color, $matches)) {
			return '';
		}
		$red = (int) $matches[1];
		$green = (int) $matches[2];
		$blue = (int) $matches[3];
		if ($red > 255 || $green > 255 || $blue > 255) return '';
		$alpha = rtrim(rtrim(number_format((float) $matches[4], 3, '.', ''), '0'), '.');
		return 'rgba(' . $red . ', ' . $green . ', ' . $blue . ', ' . ($alpha === '' ? '0' : $alpha) . ')';
	}

	public static function unit_gallery($atts) {
		$atts = shortcode_atts(['unit' => 0, 'columns' => 3, 'size' => 'large', 'ratio' => '4-3', 'fit' => 'cover', 'image_ids' => '', 'filter_images' => '0', 'link' => 'lightbox', 'captions' => '0', 'language' => '', 'desktop_layout' => 'gallery', 'mobile_layout' => 'gallery', 'caption_position' => 'below', 'caption_overlay_position' => 'bottom', 'caption_align' => 'center', 'caption_color' => '', 'caption_background' => '', 'caption_font' => 'inherit', 'caption_font_size' => 14, 'caption_offset_top' => 0, 'caption_offset_right' => 0, 'caption_offset_bottom' => 0, 'caption_offset_left' => 0], $atts, 'vstrb_unit_gallery');
		$unit_id = (int) $atts['unit'];
		if ($unit_id <= 0) {
			return '';
		}
		$ids = VSTRB_CPT::gallery_ids($unit_id);
		if (!$ids) {
			$thumbnail_id = (int) get_post_thumbnail_id($unit_id);
			$ids = $thumbnail_id ? [$thumbnail_id] : [];
		}
		$filter_images = in_array(strtolower((string) $atts['filter_images']), ['1', 'yes', 'true'], true);
		if ($filter_images) {
			$selected_image_ids = array_filter(array_map('absint', explode(',', (string) $atts['image_ids'])));
			$ids = array_values(array_intersect($ids, $selected_image_ids));
		}
		if (!$ids) {
			return '';
		}
		self::enqueue_frontend();
		if (!wp_script_is('vstrb-unit-gallery', 'registered')) {
			wp_register_script('vstrb-unit-gallery', VSTRB_PLUGIN_URL . 'assets/unit-gallery.js', [], self::get_frontend_asset_version(), true);
		}
		$link = in_array($atts['link'], ['lightbox', 'file', 'none'], true) ? $atts['link'] : 'lightbox';
		if ($link === 'lightbox' || $atts['desktop_layout'] === 'carousel' || $atts['mobile_layout'] === 'carousel') {
			wp_enqueue_script('vstrb-unit-gallery');
		}
		$show_captions = in_array(strtolower((string) $atts['captions']), ['1', 'yes', 'true'], true);
		$size = sanitize_key($atts['size']) ?: 'large';
		$columns = max(1, min(9, (int) $atts['columns']));
		$ratios = ['original' => 'auto', 'square' => '1 / 1', '3-2' => '3 / 2', '4-3' => '4 / 3', '16-9' => '16 / 9'];
		$ratio = sanitize_key((string) $atts['ratio']);
		$ratio_style = $ratios[$ratio] ?? $ratios['4-3'];
		$fit = in_array($atts['fit'], ['cover', 'contain'], true) ? $atts['fit'] : 'cover';
		$caption_position = in_array($atts['caption_position'], ['below', 'overlay'], true) ? $atts['caption_position'] : 'below';
		$caption_overlay_position = in_array($atts['caption_overlay_position'], ['top', 'bottom'], true) ? $atts['caption_overlay_position'] : 'bottom';
		$caption_align = in_array($atts['caption_align'], ['left', 'center', 'right'], true) ? $atts['caption_align'] : 'center';
		$caption_fonts = ['inherit' => 'inherit', 'sans-serif' => 'Arial, sans-serif', 'serif' => 'Georgia, serif', 'monospace' => 'monospace'];
		$caption_font = sanitize_key((string) $atts['caption_font']);
		if (!isset($caption_fonts[$caption_font])) $caption_font = 'inherit';
		$caption_font_size = max(12, min(32, (int) $atts['caption_font_size']));
		$caption_offset_top = max(0, min(50, (int) $atts['caption_offset_top']));
		$caption_offset_right = max(0, min(50, (int) $atts['caption_offset_right']));
		$caption_offset_bottom = max(0, min(50, (int) $atts['caption_offset_bottom']));
		$caption_offset_left = max(0, min(50, (int) $atts['caption_offset_left']));
		$caption_color = sanitize_hex_color((string) $atts['caption_color']);
		$caption_background = self::sanitize_gallery_background($atts['caption_background']);
		$desktop_layout = in_array($atts['desktop_layout'], ['gallery', 'carousel'], true) ? $atts['desktop_layout'] : 'gallery';
		$mobile_layout = in_array($atts['mobile_layout'], ['gallery', 'carousel'], true) ? $atts['mobile_layout'] : 'gallery';
		$gallery_classes = ['vstrb-unit-gallery', 'vstrb-unit-gallery--desktop-' . $desktop_layout, 'vstrb-unit-gallery--mobile-' . $mobile_layout];
		if ($caption_position === 'overlay') $gallery_classes[] = 'vstrb-unit-gallery--caption-overlay';
		if ($caption_overlay_position === 'top') $gallery_classes[] = 'vstrb-unit-gallery--caption-top';
		$gallery_style = '--vstrb-gallery-columns:' . $columns . ';--vstrb-gallery-ratio:' . esc_attr($ratio_style) . ';--vstrb-gallery-fit:' . esc_attr($fit)
			. ';--vstrb-gallery-caption-font:' . esc_attr($caption_fonts[$caption_font])
			. ';--vstrb-gallery-caption-size:' . $caption_font_size . 'px;--vstrb-gallery-caption-align:' . esc_attr($caption_align)
			. ';--vstrb-gallery-caption-offset-top:' . $caption_offset_top . 'px;--vstrb-gallery-caption-offset-right:' . $caption_offset_right . 'px'
			. ';--vstrb-gallery-caption-offset-bottom:' . $caption_offset_bottom . 'px;--vstrb-gallery-caption-offset-left:' . $caption_offset_left . 'px';
		if ($caption_color) $gallery_style .= ';--vstrb-gallery-caption-color:' . esc_attr($caption_color);
		if ($caption_background) $gallery_style .= ';--vstrb-gallery-caption-background:' . esc_attr($caption_background);
		$out = '<div class="' . esc_attr(implode(' ', $gallery_classes)) . '" style="' . esc_attr($gallery_style) . '">';
		$out .= '<div class="vstrb-unit-gallery__track">';
		foreach ($ids as $id) {
			$image = wp_get_attachment_image($id, $size);
			if ($image === '') {
				continue;
			}
			$caption = VSTRB_CPT::gallery_caption($unit_id, $id, sanitize_text_field((string) $atts['language']));
			$full_url = wp_get_attachment_image_url($id, 'full');
			$out .= '<figure class="vstrb-unit-gallery__item" data-link="' . esc_attr($link) . '">';
			if ($link === 'none' || !$full_url) {
				$out .= $image;
			} else {
				$out .= '<a href="' . esc_url($full_url) . '"' . ($link === 'file' ? ' target="_blank" rel="noopener"' : '')
					. ($caption !== '' ? ' data-caption="' . esc_attr($caption) . '"' : '') . '>' . $image . '</a>';
			}
			if ($show_captions && $caption !== '') {
				$out .= '<figcaption class="vstrb-unit-gallery__caption">' . esc_html($caption) . '</figcaption>';
			}
			$out .= '</figure>';
		}
		$out .= '</div>';
		if ($desktop_layout === 'carousel' || $mobile_layout === 'carousel') {
			$out .= '<button type="button" class="vstrb-unit-gallery__arrow vstrb-unit-gallery__arrow--previous" aria-label="' . esc_attr__('Previous photos', 'vachr-short-term-rental-reservations') . '"><span aria-hidden="true">&#8249;</span></button>';
			$out .= '<button type="button" class="vstrb-unit-gallery__arrow vstrb-unit-gallery__arrow--next" aria-label="' . esc_attr__('Next photos', 'vachr-short-term-rental-reservations') . '"><span aria-hidden="true">&#8250;</span></button>';
		}
		return $out . '</div>';
	}

	private static function unit_detail_labels($lang) {
		$labels = [
			'en' => ['capacity' => 'Maximum guests', 'children' => 'Maximum children', 'rooms' => 'Rooms', 'bedrooms' => 'Bedrooms', 'bathrooms' => 'Bathrooms', 'beds' => 'Beds', 'area' => 'Floor area', 'floor' => 'Floor', 'address' => 'Address'],
			'cs' => ['capacity' => 'Maximální počet osob', 'children' => 'Maximální počet dětí', 'rooms' => 'Počet pokojů', 'bedrooms' => 'Ložnice', 'bathrooms' => 'Koupelny', 'beds' => 'Lůžka', 'area' => 'Podlahová plocha', 'floor' => 'Podlaží', 'address' => 'Adresa'],
			'sk' => ['capacity' => 'Maximálny počet hostí', 'children' => 'Maximálny počet detí', 'rooms' => 'Počet izieb', 'bedrooms' => 'Spálne', 'bathrooms' => 'Kúpeľne', 'beds' => 'Lôžka', 'area' => 'Podlahová plocha', 'floor' => 'Podlažie', 'address' => 'Adresa'],
			'de' => ['capacity' => 'Maximale Gästezahl', 'children' => 'Maximale Kinderzahl', 'rooms' => 'Zimmer', 'bedrooms' => 'Schlafzimmer', 'bathrooms' => 'Badezimmer', 'beds' => 'Betten', 'area' => 'Wohnfläche', 'floor' => 'Etage', 'address' => 'Adresse'],
			'pl' => ['capacity' => 'Maksymalna liczba gości', 'children' => 'Maksymalna liczba dzieci', 'rooms' => 'Pokoje', 'bedrooms' => 'Sypialnie', 'bathrooms' => 'Łazienki', 'beds' => 'Łóżka', 'area' => 'Powierzchnia', 'floor' => 'Piętro', 'address' => 'Adres'],
			'fr' => ['capacity' => 'Nombre maximum de personnes', 'children' => 'Nombre maximum d’enfants', 'rooms' => 'Pièces', 'bedrooms' => 'Chambres', 'bathrooms' => 'Salles de bain', 'beds' => 'Lits', 'area' => 'Surface', 'floor' => 'Étage', 'address' => 'Adresse'],
			'es' => ['capacity' => 'Número máximo de huéspedes', 'children' => 'Número máximo de niños', 'rooms' => 'Habitaciones', 'bedrooms' => 'Dormitorios', 'bathrooms' => 'Baños', 'beds' => 'Camas', 'area' => 'Superficie', 'floor' => 'Planta', 'address' => 'Dirección'],
			'it' => ['capacity' => 'Numero massimo di ospiti', 'children' => 'Numero massimo di bambini', 'rooms' => 'Locali', 'bedrooms' => 'Camere da letto', 'bathrooms' => 'Bagni', 'beds' => 'Letti', 'area' => 'Superficie', 'floor' => 'Piano', 'address' => 'Indirizzo'],
			'nl' => ['capacity' => 'Maximum aantal gasten', 'children' => 'Maximum aantal kinderen', 'rooms' => 'Kamers', 'bedrooms' => 'Slaapkamers', 'bathrooms' => 'Badkamers', 'beds' => 'Bedden', 'area' => 'Woonoppervlak', 'floor' => 'Verdieping', 'address' => 'Adres'],
			'pt' => ['capacity' => 'Número máximo de hóspedes', 'children' => 'Número máximo de crianças', 'rooms' => 'Divisões', 'bedrooms' => 'Quartos', 'bathrooms' => 'Casas de banho', 'beds' => 'Camas', 'area' => 'Área', 'floor' => 'Andar', 'address' => 'Morada'],
			'ru' => ['capacity' => 'Максимальное число гостей', 'children' => 'Максимальное число детей', 'rooms' => 'Комнаты', 'bedrooms' => 'Спальни', 'bathrooms' => 'Ванные комнаты', 'beds' => 'Кровати', 'area' => 'Площадь', 'floor' => 'Этаж', 'address' => 'Адрес'],
			'uk' => ['capacity' => 'Максимальна кількість гостей', 'children' => 'Максимальна кількість дітей', 'rooms' => 'Кімнати', 'bedrooms' => 'Спальні', 'bathrooms' => 'Ванні кімнати', 'beds' => 'Ліжка', 'area' => 'Площа', 'floor' => 'Поверх', 'address' => 'Адреса'],
			'ja' => ['capacity' => '最大宿泊人数', 'children' => '最大宿泊児童数', 'rooms' => '部屋数', 'bedrooms' => '寝室', 'bathrooms' => 'バスルーム', 'beds' => 'ベッド', 'area' => '床面積', 'floor' => '階', 'address' => '住所'],
			'zh' => ['capacity' => '最多入住人数', 'children' => '最多儿童人数', 'rooms' => '房间数', 'bedrooms' => '卧室', 'bathrooms' => '浴室', 'beds' => '床位', 'area' => '面积', 'floor' => '楼层', 'address' => '地址'],
		];
		return $labels[$lang] ?? $labels['en'];
	}

	/** Structured basic facts (layout, size, address) saved in the apartment wizard; empty values are omitted. */
	public static function unit_detail_values($unit_id, $locale = '') {
		$unit_id = (int) $unit_id;
		if (!VSTRB_DB::unit_exists($unit_id)) {
			return [];
		}
		$row = VSTRB_DB::get_unit_details($unit_id);
		if (!$row) {
			$row = [];
		}
		$values = [];
		$capacity = max(0, (int) get_post_meta($unit_id, '_vstrb_capacity', true));
		if ($capacity > 0) {
			$values['capacity'] = (string) $capacity;
		}
		$children = max(0, (int) get_post_meta($unit_id, '_vstrb_children_capacity', true));
		if ($children > 0) {
			$values['children'] = (string) min($capacity > 0 ? $capacity : $children, $children);
		}
		foreach (['rooms', 'bedrooms', 'bathrooms', 'beds'] as $key) {
			if ((int) ($row[$key] ?? 0) > 0) {
				$values[$key] = (string) (int) $row[$key];
			}
		}
		$area = (float) ($row['area'] ?? 0);
		if ($area > 0) {
			$area_unit = ($row['area_unit'] ?? '') === 'ft2' ? 'ft²' : 'm²';
			$decimals = abs($area - round($area)) < 0.05 ? 0 : 1;
			$values['area'] = number_format_i18n($area, $decimals) . ' ' . $area_unit;
		}
		$floor = trim((string) ($row['floor'] ?? ''));
		if ($floor !== '') {
			$values['floor'] = $floor;
		}
		$country_code = strtoupper((string) ($row['address_country'] ?? ''));
		$country = '';
		if ($country_code !== '' && VSTRB_Countries::is_valid($country_code)) {
			$countries = VSTRB_Countries::all(self::resolve_wp_locale($locale));
			$country = (string) ($countries[$country_code] ?? $country_code);
		}
		$street = trim((string) ($row['address_street'] ?? ''));
		$city = trim(trim((string) ($row['address_zip'] ?? '')) . ' ' . trim((string) ($row['address_city'] ?? '')));
		$address = implode(', ', array_filter([$street, $city, $country], static function ($part) { return $part !== ''; }));
		if ($address !== '') {
			$values['address'] = $address;
		}
		return $values;
	}

	private static function unit_detail_icon_svg($key) {
		$icons = [
			'capacity' => '<svg viewBox="0 0 24 24"><circle cx="9" cy="7" r="3"></circle><path d="M3 21v-2a6 6 0 0 1 12 0v2M17 5.5a3 3 0 0 1 0 5.8M18 14a4 4 0 0 1 3 3.9V21"></path></svg>',
			'children' => '<svg viewBox="0 0 24 24"><circle cx="12" cy="6" r="2.5"></circle><path d="m9 11 3-1 3 1 1 4-2 1v5h-4v-5l-2-1zM9 14l-3 2M15 14l3 2"></path></svg>',
			'rooms' => '<svg viewBox="0 0 24 24"><path d="M3 21V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v16M3 10h18M9 10v11"></path><path d="M14 6h3v4"></path></svg>',
			'bedrooms' => '<svg viewBox="0 0 24 24"><path d="M3 20V5M3 15h18v5M21 20V9a2 2 0 0 0-2-2h-5a3 3 0 0 0-3 3v5M3 11h5a3 3 0 0 1 3 3v1"></path></svg>',
			'bathrooms' => '<svg viewBox="0 0 24 24"><path d="M4 12h16v3a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM6 12V6a2 2 0 0 1 4 0M4 20v2M20 20v2"></path></svg>',
			'beds' => '<svg viewBox="0 0 24 24"><path d="M3 20V5M3 15h18v5M21 20V9a2 2 0 0 0-2-2h-5a3 3 0 0 0-3 3v5M3 11h5a3 3 0 0 1 3 3v1"></path></svg>',
			'area' => '<svg viewBox="0 0 24 24"><path d="m4 20 16-16 2 2L6 22zM13 7l2 2M10 10l2 2M7 13l2 2M4 16l2 2"></path></svg>',
			'floor' => '<svg viewBox="0 0 24 24"><path d="M4 21V4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v17M2 21h20M8 6h2M14 6h2M8 10h2M14 10h2M8 14h2M14 14h2M10 21v-3a2 2 0 0 1 4 0v3"></path></svg>',
			'address' => '<svg viewBox="0 0 24 24"><path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"></path><circle cx="12" cy="10" r="2.5"></circle></svg>',
		];
		return $icons[$key] ?? '';
	}

	public static function unit_details($atts) {
		$atts = shortcode_atts(['unit' => 0, 'language' => '', 'show' => '', 'layout' => 'compact', 'display' => 'icons'], $atts, 'vstrb_unit_details');
		$values = self::unit_detail_values((int) $atts['unit'], sanitize_text_field($atts['language']));
		$show = array_filter(array_map('sanitize_key', explode(',', (string) $atts['show'])));
		if ($show) {
			$values = array_intersect_key($values, array_flip($show));
		}
		if (!$values) {
			return '';
		}
		$lang = self::normalize_locale_code($atts['language']);
		if ($lang === '') {
			$lang = self::normalize_locale_code(get_locale());
		}
		$labels = self::unit_detail_labels($lang);
		$layout = sanitize_key((string) $atts['layout']);
		if (!in_array($layout, ['grid', 'compact', 'table'], true)) {
			$layout = 'compact';
		}
		$display = sanitize_key((string) $atts['display']);
		if (!in_array($display, ['icons', 'text'], true)) {
			$display = 'icons';
		}
		$out = '<div class="vstrb-unit-details vstrb-unit-details--' . esc_attr($layout) . ' vstrb-unit-details--display-' . esc_attr($display) . '">';
		if ($layout === 'table') {
			$out .= '<table><tbody>';
			foreach ($values as $key => $value) {
				$label = $labels[$key] ?? $key;
				$icon = $display === 'icons' ? '<span class="vstrb-unit-details__icon" title="' . esc_attr($label) . '" aria-hidden="true">' . self::unit_detail_icon_svg($key) . '</span>' : '';
				$out .= '<tr class="vstrb-unit-details__item" data-detail="' . esc_attr($key) . '"><th scope="row"><span class="vstrb-unit-details__label">' . esc_html($label) . '</span></th><td aria-label="' . esc_attr($label . ': ' . $value) . '">' . $icon . '<span class="vstrb-unit-details__value">' . esc_html($value) . '</span></td></tr>';
			}
			return $out . '</tbody></table></div>';
		}
		$out .= '<dl>';
		foreach ($values as $key => $value) {
			$label = $labels[$key] ?? $key;
			$icon = $display === 'icons' ? '<span class="vstrb-unit-details__icon" title="' . esc_attr($label) . '" aria-hidden="true">' . self::unit_detail_icon_svg($key) . '</span>' : '';
			$out .= '<div class="vstrb-unit-details__item" data-detail="' . esc_attr($key) . '"><dt>' . esc_html($label) . '</dt><dd>' . $icon . '<span class="vstrb-unit-details__value">' . esc_html($value) . '</span></dd></div>';
		}
		return $out . '</dl></div>';
	}

	private static function resolve_unit_amenity_rows($unit_id, $locale = '') {
		global $wpdb;
		$unit_id = (int) $unit_id;
		if (!VSTRB_DB::unit_exists($unit_id)) {
			return [];
		}
		$t = VSTRB_DB::tables();
		$lang = self::normalize_locale_code($locale);
		if ($lang === '') {
			$lang = self::normalize_locale_code(get_locale());
		}
		$amenities_table = self::safe_table_name($t['amenities'] ?? '');
		$unit_amenities_table = self::safe_table_name($t['unit_amenities'] ?? '');
		$amenity_meta_table = self::safe_table_name($t['amenity_meta'] ?? '');
		if ($amenities_table === '' || $unit_amenities_table === '' || $amenity_meta_table === '') {
			return [];
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are validated by safe_table_name().
		$amenities = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query with validated table names.
			$wpdb->prepare(
				"SELECT a.id, a.name, a.code, a.category, a.description
			 FROM {$amenities_table} a
			 INNER JOIN {$unit_amenities_table} ua ON ua.amenity_id=a.id
			 WHERE ua.unit_id=%d AND a.is_active=1
			 ORDER BY a.sort_order ASC, a.category ASC, a.name ASC",
				$unit_id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if (!$amenities) {
			return [];
		}

		$ids = array_map('intval', wp_list_pluck($amenities, 'id'));
		$placeholders = implode(',', array_fill(0, count($ids), '%d'));
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is validated and placeholder list is generated from integer IDs.
		$meta_rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query with validated table name.
			$wpdb->prepare(
				"SELECT amenity_id, meta_key, meta_value, locale
			 FROM {$amenity_meta_table}
			 WHERE amenity_id IN ({$placeholders})",
				...$ids
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$meta = [];
		foreach ((array) $meta_rows as $row) {
			$aid = (int) ($row['amenity_id'] ?? 0);
			$key = strtolower((string) ($row['meta_key'] ?? ''));
			$loc = self::normalize_locale_code((string) ($row['locale'] ?? ''));
			if ($aid <= 0 || $key === '' || $loc === '') {
				continue;
			}
			$meta[$aid][$key][$loc] = (string) ($row['meta_value'] ?? '');
		}

		// The bundled-PO fallback below must follow the requested language, not the locale of the current (e.g. REST) request.
		$locale_switched = false;
		$wp_locale = self::resolve_wp_locale($locale);
		if ($wp_locale !== '' && function_exists('switch_to_locale')) {
			$locale_switched = switch_to_locale($wp_locale);
			if ($locale_switched) {
				self::load_textdomain_for_locale($wp_locale);
			}
		}

		foreach ($amenities as &$amenity) {
			$aid = (int) ($amenity['id'] ?? 0);
			if ($lang !== '' && !empty($meta[$aid]['label'][$lang])) {
				$amenity['name'] = $meta[$aid]['label'][$lang];
			} elseif (!empty($amenity['name'])) {
				// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Amenity names are seeded/user-defined labels with bundled PO fallbacks.
				$amenity['name'] = __((string) $amenity['name'], 'vachr-short-term-rental-reservations');
			}
			if ($lang !== '' && !empty($meta[$aid]['description'][$lang])) {
				$amenity['description'] = $meta[$aid]['description'][$lang];
			}
		}
		unset($amenity);

		if ($locale_switched) {
			restore_current_locale();
			self::load_textdomain_for_locale(function_exists('determine_locale') ? determine_locale() : get_locale());
		}

		return $amenities;
	}

	/** Active amenities (id => translated name) assigned to the searched apartments, for the search form checkboxes. */
	public static function search_amenity_options(array $unit_ids, $locale = '') {
		if (!$unit_ids) {
			$unit_ids = get_posts(['post_type' => 'vstrb_unit', 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true]);
		}
		$options = [];
		foreach ($unit_ids as $unit_id) {
			foreach (self::resolve_unit_amenity_rows((int) $unit_id, (string) $locale) as $row) {
				$id = (int) ($row['id'] ?? 0);
				if ($id > 0 && !isset($options[$id]) && !empty($row['name'])) {
					$options[$id] = (string) $row['name'];
				}
			}
		}
		return $options;
	}

	public static function unit_amenity_list($atts) {
		$atts = shortcode_atts([
			'unit' => 0,
			'language' => '',
			'show_descriptions' => '0',
			'grouped' => '0',
		], $atts, 'vstrb_unit_amenity_list');
		$rows = self::resolve_unit_amenity_rows((int) $atts['unit'], sanitize_text_field($atts['language']));
		if (!$rows) {
			return '';
		}
		$show_descriptions = in_array(strtolower((string) $atts['show_descriptions']), ['1', 'yes', 'true'], true);
		$grouped = in_array(strtolower((string) $atts['grouped']), ['1', 'yes', 'true'], true);
		$out = '<div class="vstrb-unit-amenity-list">';
		if ($grouped) {
			$groups = [];
			foreach ($rows as $row) {
				$category = sanitize_key((string) ($row['category'] ?? 'general'));
				$groups[$category][] = $row;
			}
			foreach ($groups as $category => $items) {
				$out .= '<section class="vstrb-unit-amenity-group" data-category="' . esc_attr($category) . '"><ul>';
				foreach ($items as $item) {
					$out .= '<li><span>' . esc_html($item['name']) . '</span>';
					if ($show_descriptions && !empty($item['description'])) {
						$out .= '<small>' . esc_html($item['description']) . '</small>';
					}
					$out .= '</li>';
				}
				$out .= '</ul></section>';
			}
		} else {
			$out .= '<ul>';
			foreach ($rows as $item) {
				$out .= '<li><span>' . esc_html($item['name']) . '</span>';
				if ($show_descriptions && !empty($item['description'])) {
					$out .= '<small>' . esc_html($item['description']) . '</small>';
				}
				$out .= '</li>';
			}
			$out .= '</ul>';
		}
		$out .= '</div>';
		return $out;
	}

	public static function unit_arrival_instructions($atts) {
		$atts = shortcode_atts(['unit' => 0, 'language' => ''], $atts, 'vstrb_unit_arrival_instructions');
		$content = self::resolve_unit_content((int) $atts['unit'], 'instructions', sanitize_text_field($atts['language']));
		return $content !== '' ? '<div class="vstrb-unit-arrival-instructions">' . wp_kses_post(wpautop($content)) . '</div>' : '';
	}

	public static function unit_arrival_instructions_by_name($atts) {
		$atts = shortcode_atts([
			'param' => 'unit_name',
			'name' => '',
			'language' => '',
			'match' => 'exact',
			'show_title' => '0',
			'fallback' => '',
		], $atts, 'vstrb_unit_arrival_instructions_by_name');

		$name = (string) $atts['name'];
		if ($name === '') {
			$name = self::get_text_query_param((string) $atts['param']);
		}

		$match = strtolower(sanitize_key((string) $atts['match'])) === 'contains' ? 'contains' : 'exact';
		$unit_id = self::find_unit_by_public_name($name, $match);
		if ($unit_id <= 0) {
			$fallback = (string) $atts['fallback'];
			return $fallback !== '' ? '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-missing">' . wp_kses_post(wpautop($fallback)) . '</div>' : '';
		}

		$content = self::resolve_unit_content($unit_id, 'instructions', sanitize_text_field($atts['language']));
		if ($content === '') {
			return '';
		}

		$out = '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-by-name">';
		if (self::parse_bool_shortcode_att($atts['show_title'], false)) {
			$out .= '<h3>' . esc_html(get_the_title($unit_id)) . '</h3>';
		}
		$out .= wp_kses_post(wpautop($content)) . '</div>';
		return $out;
	}

	public static function unit_arrival_instructions_by_code($atts) {
		$atts = shortcode_atts([
			'param' => 'unit_code',
			'code' => '',
			'language' => '',
			'show_title' => '0',
			'fallback' => '',
		], $atts, 'vstrb_unit_arrival_instructions_by_code');

		$code = self::normalize_unit_lookup_code((string) $atts['code']);
		if ($code === '') {
			$code = self::normalize_unit_lookup_code(self::get_text_query_param((string) $atts['param']));
		}

		$unit_id = self::find_unit_by_public_code($code);
		if ($unit_id <= 0) {
			$fallback = (string) $atts['fallback'];
			return $fallback !== '' ? '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-missing">' . wp_kses_post(wpautop($fallback)) . '</div>' : '';
		}

		$content = self::resolve_unit_content($unit_id, 'instructions', sanitize_text_field($atts['language']));
		if ($content === '') {
			return '';
		}

		$out = '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-by-code">';
		if (self::parse_bool_shortcode_att($atts['show_title'], false)) {
			$out .= '<h3>' . esc_html(get_the_title($unit_id)) . '</h3>';
		}
		$out .= wp_kses_post(wpautop($content)) . '</div>';
		return $out;
	}

	private static function add_shortcode_date_candidate(&$dates, $year, $month, $day) {
		$year = (int) $year;
		$month = (int) $month;
		$day = (int) $day;
		if ($year > 0 && $year < 100) {
			$year += $year >= 70 ? 1900 : 2000;
		}
		if ($year < 1900 || $year > 2100 || !checkdate($month, $day, $year)) {
			return;
		}
		$dates[sprintf('%04d-%02d-%02d', $year, $month, $day)] = true;
	}

	private static function parse_shortcode_date_candidates($value) {
		$value = sanitize_text_field((string) $value);
		$value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$value = trim($value);
		if ($value === '') {
			return [];
		}
		$dates = [];

		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
			self::add_shortcode_date_candidate($dates, $m[1], $m[2], $m[3]);
			return array_keys($dates);
		}

		preg_match_all('/\d{1,4}/', $value, $matches);
		$parts = array_map('intval', (array) ($matches[0] ?? []));
		if (count($parts) >= 3) {
			$a = $parts[0];
			$b = $parts[1];
			$c = $parts[2];
			if ($a > 31 || strlen((string) ($matches[0][0] ?? '')) === 4) {
				self::add_shortcode_date_candidate($dates, $a, $b, $c);
				self::add_shortcode_date_candidate($dates, $a, $c, $b);
			} elseif ($c > 31 || strlen((string) ($matches[0][2] ?? '')) === 4) {
				self::add_shortcode_date_candidate($dates, $c, $b, $a);
				self::add_shortcode_date_candidate($dates, $c, $a, $b);
			} else {
				self::add_shortcode_date_candidate($dates, $c, $b, $a);
				self::add_shortcode_date_candidate($dates, $c, $a, $b);
			}
		}

		return array_keys($dates);
	}

	private static function normalize_guest_lookup_text($value) {
		$value = wp_strip_all_tags((string) $value);
		$value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$value = remove_accents($value);
		$value = strtolower($value);
		$value = preg_replace('/[^a-z0-9]+/', ' ', $value);
		return trim((string) preg_replace('/\s+/', ' ', (string) $value));
	}

	private static function guest_name_matches($row_first, $row_last, $first_name, $last_name, $mode = 'any') {
		$first_name = self::normalize_guest_lookup_text($first_name);
		$last_name = self::normalize_guest_lookup_text($last_name);
		if ($first_name === '' && $last_name === '') {
			return true;
		}
		$row_first = self::normalize_guest_lookup_text($row_first);
		$row_last = self::normalize_guest_lookup_text($row_last);

		if ($mode === 'both') {
			return $first_name !== '' && $last_name !== '' && $row_first === $first_name && $row_last === $last_name;
		}
		if ($mode === 'first') {
			return $first_name !== '' && $row_first === $first_name;
		}
		if ($mode === 'last') {
			return $last_name !== '' && $row_last === $last_name;
		}
		return ($first_name !== '' && $row_first === $first_name) || ($last_name !== '' && $row_last === $last_name);
	}

	private static function booking_context_from_row($booking, $first_name = '', $last_name = '') {
		if (!$booking) {
			return [];
		}
		$first_name = $first_name !== '' ? $first_name : (string) ($booking->customer_name ?? '');
		$last_name = $last_name !== '' ? $last_name : (string) ($booking->customer_lastname ?? '');
		return [
			'booking_id' => (string) (int) ($booking->id ?? 0),
			'guest_name' => trim($first_name . ' ' . $last_name),
			'guest_first_name' => $first_name,
			'guest_last_name' => $last_name,
			'guest_email' => (string) ($booking->customer_email ?? ''),
			'date_from' => (string) ($booking->date_from ?? ''),
			'date_to' => (string) ($booking->date_to ?? ''),
		];
	}

	private static function get_unique_unit_match(array $matches) {
		$unit_matches = [];
		foreach ($matches as $match) {
			$match_unit_id = (int) ($match['unit_id'] ?? 0);
			if ($match_unit_id > 0) {
				$unit_matches[$match_unit_id] = $match;
			}
		}
		return count($unit_matches) === 1 ? reset($unit_matches) : null;
	}

	private static function filter_arrival_instruction_matches_by_name(array $matches, $first_name, $last_name, $mode) {
		$filtered = [];
		foreach ($matches as $key => $match) {
			if (self::guest_name_matches($match['first_name'] ?? '', $match['last_name'] ?? '', $first_name, $last_name, $mode)) {
				$filtered[$key] = $match;
			}
		}
		return $filtered;
	}

	private static function collect_arrival_instruction_matches_for_dates($date_from, $date_to, $unit_id = 0) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$bookings_table = self::safe_table_name($t['bookings'] ?? '');
		$registrations_table = self::safe_table_name($t['guest_registrations'] ?? '');
		if ($bookings_table === '' || $date_from === '' || $date_to === '') {
			return [];
		}

		$where = ["date_from = %s", "date_to = %s", "status <> 'cancelled'"];
		$params = [$date_from, $date_to];
		if ($unit_id > 0) {
			$where[] = 'unit_id = %d';
			$params[] = (int) $unit_id;
		}
		$where_sql = implode(' AND ', $where);
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is validated and WHERE fragments are static placeholders.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query with validated table name.
			$wpdb->prepare(
				"SELECT * FROM {$bookings_table} WHERE {$where_sql} ORDER BY id ASC LIMIT 50",
				...$params
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$matches = [];
		foreach ((array) $rows as $booking) {
			$matches['booking:' . (int) $booking->id] = [
				'unit_id' => (int) ($booking->unit_id ?? 0),
				'first_name' => (string) ($booking->customer_name ?? ''),
				'last_name' => (string) ($booking->customer_lastname ?? ''),
				'context' => self::booking_context_from_row($booking),
			];
		}

		if ($registrations_table !== '') {
			$reg_where = ['gr.date_from = %s', 'gr.date_to = %s'];
			$reg_params = [$date_from, $date_to];
			if ($unit_id > 0) {
				$reg_where[] = 'gr.unit_id = %d';
				$reg_params[] = (int) $unit_id;
			}
			$reg_where_sql = implode(' AND ', $reg_where);
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names are validated and WHERE fragments are static placeholders.
			$regs = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table query with validated table names.
				$wpdb->prepare(
					"SELECT gr.*, b.id AS linked_booking_id, b.unit_id AS linked_unit_id, b.customer_email, b.customer_name, b.customer_lastname
					 FROM {$registrations_table} gr
					 LEFT JOIN {$bookings_table} b ON b.id = gr.booking_id AND b.status <> 'cancelled'
					 WHERE {$reg_where_sql}
					 ORDER BY gr.id ASC
					 LIMIT 20",
					...$reg_params
				)
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter
			foreach ((array) $regs as $reg) {
				$matched_unit_id = (int) ($reg->linked_unit_id ?? 0);
				if ($matched_unit_id <= 0) {
					$matched_unit_id = (int) ($reg->unit_id ?? 0);
				}
				$key = ((int) ($reg->linked_booking_id ?? 0) > 0)
					? 'booking:' . (int) $reg->linked_booking_id
					: 'registration:' . (int) ($reg->id ?? 0);
				$matches[$key] = [
					'unit_id' => $matched_unit_id,
					'first_name' => (string) ($reg->first_name ?? ''),
					'last_name' => (string) ($reg->last_name ?? ''),
					'context' => [
						'booking_id' => (string) (int) ($reg->linked_booking_id ?? 0),
						'guest_name' => trim((string) ($reg->first_name ?? '') . ' ' . (string) ($reg->last_name ?? '')),
						'guest_first_name' => (string) ($reg->first_name ?? ''),
						'guest_last_name' => (string) ($reg->last_name ?? ''),
						'guest_email' => (string) ($reg->email ?? ($reg->customer_email ?? '')),
						'date_from' => (string) ($reg->date_from ?? ''),
						'date_to' => (string) ($reg->date_to ?? ''),
					],
				];
			}
		}

		return $matches;
	}

	private static function find_arrival_instruction_match(array $date_from_candidates, array $date_to_candidates, $first_name = '', $last_name = '', $unit_id = 0) {
		$matches = [];
		foreach ($date_from_candidates as $date_from) {
			foreach ($date_to_candidates as $date_to) {
				if ($date_from === '' || $date_to === '' || $date_to <= $date_from) {
					continue;
				}
				foreach (self::collect_arrival_instruction_matches_for_dates($date_from, $date_to, $unit_id) as $key => $match) {
					$matches[$date_from . ':' . $date_to . ':' . $key] = $match;
				}
			}
		}

		$match = self::get_unique_unit_match($matches);
		if ($match) {
			return $match;
		}

		$first_name = self::normalize_guest_lookup_text($first_name);
		$last_name = self::normalize_guest_lookup_text($last_name);
		$name_modes = [];
		if ($first_name !== '' && $last_name !== '') {
			$name_modes[] = 'both';
			$name_modes[] = 'last';
			$name_modes[] = 'first';
		} elseif ($last_name !== '') {
			$name_modes[] = 'last';
		} elseif ($first_name !== '') {
			$name_modes[] = 'first';
		}

		foreach ($name_modes as $mode) {
			$match = self::get_unique_unit_match(self::filter_arrival_instruction_matches_by_name($matches, $first_name, $last_name, $mode));
			if ($match) {
				return $match;
			}
		}

		return null;
	}

	private static function find_first_unit_with_arrival_instructions($locale = '') {
		$units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'private', 'draft', 'pending', 'future'],
			'posts_per_page' => -1,
			'fields' => 'ids',
			'orderby' => 'title',
			'order' => 'ASC',
			'no_found_rows' => true,
		]);

		foreach ((array) $units as $unit_id) {
			$content = self::resolve_unit_content((int) $unit_id, 'instructions', $locale);
			if (trim(wp_strip_all_tags((string) $content)) !== '') {
				return (int) $unit_id;
			}
		}
		return 0;
	}

	private static function render_arrival_instructions_unavailable_message($message, $locale = '') {
		$message = trim((string) $message);
		if ($message === '') {
			$switched = false;
			$locale = sanitize_text_field((string) $locale);
			$locale_map = [
				'cs' => 'cs_CZ',
				'de' => 'de_DE',
				'es' => 'es_ES',
				'fr' => 'fr_FR',
				'it' => 'it_IT',
				'nl' => 'nl_NL',
				'pl' => 'pl_PL',
				'pt' => 'pt_PT',
				'ru' => 'ru_RU',
				'zh' => 'zh_CN',
			];
			$locale = $locale_map[strtolower($locale)] ?? $locale;
			if ($locale !== '' && function_exists('switch_to_locale')) {
				$switched = switch_to_locale($locale);
			}
			$message = __('Arrival instructions are not available yet. They will be shown closer to your arrival date.', 'vachr-short-term-rental-reservations');
			if ($switched) {
				restore_current_locale();
			}
		}
		return '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-unavailable">' . wp_kses_post(wpautop($message)) . '</div>';
	}

	private static function can_show_arrival_instructions_for_date($date_from, $days_before) {
		$date_from = sanitize_text_field((string) $date_from);
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from)) {
			return false;
		}
		$days_before = max(0, min(365, (int) $days_before));
		$available_from = gmdate('Y-m-d', strtotime($date_from . ' -' . $days_before . ' days'));
		return current_time('Y-m-d') >= $available_from;
	}

	public static function unit_arrival_instructions_by_reservation($atts) {
		$atts = shortcode_atts([
			'unit' => 0,
			'date_from_param' => 'date_from',
			'date_to_param' => 'date_to',
			'first_name_param' => 'first_name',
			'last_name_param' => 'last_name',
			'date_from' => '',
			'date_to' => '',
			'first_name' => '',
			'last_name' => '',
			'language' => '',
			'show_title' => '0',
			'fallback' => '',
			'available_days_before' => 1,
			'unavailable_text' => '',
		], $atts, 'vstrb_unit_arrival_instructions_by_reservation');

		$date_from_raw = (string) $atts['date_from'];
		if ($date_from_raw === '') {
			$date_from_raw = self::get_text_query_param((string) $atts['date_from_param']);
		}
		$date_to_raw = (string) $atts['date_to'];
		if ($date_to_raw === '') {
			$date_to_raw = self::get_text_query_param((string) $atts['date_to_param']);
		}
		$date_from_candidates = self::parse_shortcode_date_candidates($date_from_raw);
		$date_to_candidates = self::parse_shortcode_date_candidates($date_to_raw);
		$first_name = sanitize_text_field((string) $atts['first_name']);
		if ($first_name === '') {
			$first_name = self::get_text_query_param((string) $atts['first_name_param']);
		}
		$last_name = sanitize_text_field((string) $atts['last_name']);
		if ($last_name === '') {
			$last_name = self::get_text_query_param((string) $atts['last_name_param']);
		}
		$locale = sanitize_text_field((string) $atts['language']);
		$unit_id = 0;
		$context = [];

		if (!empty($date_from_candidates) && !empty($date_to_candidates)) {
			$match = self::find_arrival_instruction_match($date_from_candidates, $date_to_candidates, $first_name, $last_name, max(0, (int) $atts['unit']));
			if ($match) {
				$unit_id = (int) ($match['unit_id'] ?? 0);
				$context = is_array($match['context'] ?? null) ? $match['context'] : [];
			}
		}

		if ($unit_id <= 0) {
			$unit_id = self::find_first_unit_with_arrival_instructions($locale);
			$context = [
				'guest_name' => trim($first_name . ' ' . $last_name),
				'guest_first_name' => $first_name,
				'guest_last_name' => $last_name,
				'date_from' => (string) ($date_from_candidates[0] ?? $date_from_raw),
				'date_to' => (string) ($date_to_candidates[0] ?? $date_to_raw),
			];
		}

		$matched_date_from = (string) ($context['date_from'] ?? ($date_from_candidates[0] ?? ''));
		if (!self::can_show_arrival_instructions_for_date($matched_date_from, $atts['available_days_before'])) {
			return self::render_arrival_instructions_unavailable_message((string) $atts['unavailable_text'], $locale);
		}

		if ($unit_id <= 0) {
			$fallback = (string) $atts['fallback'];
			return $fallback !== '' ? '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-missing">' . wp_kses_post(wpautop($fallback)) . '</div>' : '';
		}

		$content = self::resolve_unit_content($unit_id, 'instructions', $locale, $context);
		if ($content === '') {
			$fallback = (string) $atts['fallback'];
			return $fallback !== '' ? '<div class="vstrb-unit-arrival-instructions vstrb-unit-arrival-instructions-missing">' . wp_kses_post(wpautop($fallback)) . '</div>' : '';
		}

		$out = '<div class="vstrb-unit-arrival-instructions vstrb-reservation-arrival-instructions">';
		if (self::parse_bool_shortcode_att($atts['show_title'], false)) {
			$out .= '<h3>' . esc_html(get_the_title($unit_id)) . '</h3>';
		}
		$out .= wp_kses_post(wpautop($content)) . '</div>';
		return $out;
	}

	public static function unit_bank_transfer_instructions($atts) {
		$atts = shortcode_atts(['unit' => 0, 'language' => ''], $atts, 'vstrb_unit_bank_transfer_instructions');
		$content = self::resolve_unit_content((int) $atts['unit'], 'bank_transfer_instructions', sanitize_text_field($atts['language']));
		return $content !== '' ? '<div class="vstrb-unit-bank-transfer-instructions">' . wp_kses_post(wpautop($content)) . '</div>' : '';
	}

	private static function sanitize_css_font_family($value) {
		$value = (string) $value;
		$value = preg_replace('/[^a-zA-Z0-9,\- _"\']/', '', $value);
		return trim((string) $value);
	}

	private static function sanitize_css_text_align($value) {
		$allowed = ['left', 'right', 'center', 'justify', 'start', 'end'];
		$value = strtolower(trim((string) $value));
		return in_array($value, $allowed, true) ? $value : '';
	}

	private static function sanitize_inline_css($css) {
		$css = wp_strip_all_tags((string) $css, false);
		$css = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $css);
		return trim((string) $css);
	}

	private static function sanitize_inline_script($script) {
		$script = preg_replace('#</?script[^>]*>#i', '', (string) $script);
		return trim((string) $script);
	}

	public static function get_allowed_markup() {
		return [
			'div' => [
				'id' => true,
				'class' => true,
				'style' => true,
				'data-unit' => true,
				'data-months' => true,
				'data-grid' => true,
				'data-currency' => true,
				'data-language' => true,
				'data-standalone-legend' => true,
				'aria-live' => true,
				'data-i18n' => true,
				'hidden' => true,
				'role' => true,
			],
			'span' => [
				'class' => true,
				'style' => true,
				'aria-hidden' => true,
			],
			'form' => [
				'id' => true,
				'class' => true,
				'method' => true,
				'action' => true,
				'novalidate' => true,
			],
			'input' => [
				'id' => true,
				'type' => true,
				'name' => true,
				'class' => true,
				'value' => true,
				'min' => true,
				'max' => true,
				'step' => true,
				'placeholder' => true,
				'required' => true,
				'autocomplete' => true,
				'inputmode' => true,
				'pattern' => true,
				'aria-label' => true,
				'tabindex' => true,
				'readonly' => true,
				'accept' => true,
				'multiple' => true,
				'data-field' => true,
				'data-photo-input' => true,
			],
			'button' => [
				'title' => true,
				'disabled' => true,
				'type' => true,
				'class' => true,
				'aria-label' => true,
				'aria-expanded' => true,
			],
			'select' => [
				'id' => true,
				'name' => true,
				'class' => true,
				'required' => true,
				'autocomplete' => true,
				'tabindex' => true,
				'aria-hidden' => true,
				'data-field' => true,
			],
			'option' => [
				'value' => true,
				'selected' => true,
			],
			'label' => [
				'class' => true,
				'for' => true,
			],
			'h3' => [
				'class' => true,
				'style' => true,
			],
			'h4' => [
				'class' => true,
			],
			'p' => [
				'class' => true,
				'style' => true,
			],
			'strong' => [
				'class' => true,
			],
			'em' => [
				'class' => true,
			],
			'hr' => [
				'class' => true,
			],
			'br' => [],
			'code' => [
				'class' => true,
			],
			'a' => [
				'class' => true,
				'href' => true,
				'target' => true,
				'rel' => true,
			],
			'ul' => [
				'class' => true,
				'style' => true,
			],
			'li' => [
				'class' => true,
			],
		];
	}

	public static function enqueue_frontend($enqueue_styles = true) {
		$asset_version = self::get_frontend_asset_version();
		if (!wp_style_is('vstrb-theme-integration', 'registered')) {
			wp_register_style('vstrb-theme-integration', VSTRB_PLUGIN_URL . 'assets/theme-integration.css', [], $asset_version);
		}
		if (!wp_style_is('vstrb-tom-select', 'registered')) {
			wp_register_style('vstrb-tom-select', VSTRB_PLUGIN_URL . 'assets/vendor/tom-select/tom-select.default.min.css', [], '2.6.1');
		}
		if (!wp_style_is('vstrb-frontend', 'registered')) {
			wp_register_style('vstrb-frontend', VSTRB_PLUGIN_URL . 'assets/frontend.css', ['vstrb-theme-integration', 'vstrb-tom-select'], $asset_version);
		}
		if (!wp_script_is('vstrb-tom-select', 'registered')) {
			wp_register_script('vstrb-tom-select', VSTRB_PLUGIN_URL . 'assets/vendor/tom-select/tom-select.complete.min.js', [], '2.6.1', true);
		}
		if (!wp_script_is('vstrb-qrcode', 'registered')) {
			wp_register_script('vstrb-qrcode', VSTRB_PLUGIN_URL . 'assets/vendor/qrcodejs/qrcode.min.js', [], '1.0.0', true);
		}
		if (!wp_script_is('vstrb-payment-qr', 'registered')) {
			wp_register_script('vstrb-payment-qr', VSTRB_PLUGIN_URL . 'assets/payment-qr.js', ['vstrb-qrcode'], VSTRB_VERSION, true);
		}
		if (!wp_script_is('vstrb-frontend', 'registered')) {
			wp_register_script('vstrb-frontend', VSTRB_PLUGIN_URL . 'assets/frontend.js', ['wp-api-fetch', 'vstrb-payment-qr', 'vstrb-tom-select'], $asset_version, true);
		}
		if (!wp_script_is('vstrb-lazy-booking', 'registered')) {
			wp_register_script('vstrb-lazy-booking', VSTRB_PLUGIN_URL . 'assets/lazy-booking.js', ['vstrb-frontend'], self::get_frontend_asset_version(), true);
		}

		if ($enqueue_styles) {
			wp_enqueue_style('vstrb-theme-integration');
			wp_enqueue_style('vstrb-tom-select');
			wp_enqueue_style('vstrb-frontend');
		}
		wp_enqueue_script('vstrb-tom-select');
		wp_enqueue_script('vstrb-qrcode');
		wp_enqueue_script('vstrb-payment-qr');
		wp_enqueue_script('vstrb-frontend');
		wp_localize_script('vstrb-frontend', 'VSTRB', self::get_localization_data());

		$mode = get_option('vstrb_styling_mode', 'off');
		$visual = get_option('vstrb_visual_settings', []);
		$css = '';

		$is_en = function($key) use ($visual) {
			return (!isset($visual[$key . '_en']) || $visual[$key . '_en']);
		};

		// --- Global Styling (Metadata & Layout) ---
		// These settings apply regardless of the main styling mode
		$error_notice_rules = [];
		foreach ([
			'err_bg' => 'background-color',
			'err_color' => 'color',
			'err_border' => 'border-color',
		] as $key => $property) {
			if ($is_en($key) && !empty($visual[$key])) {
				$color = sanitize_hex_color($visual[$key]);
				if ($color) $error_notice_rules[] = $property . ': ' . $color . ' !important;';
			}
		}
		if ($is_en('err_radius') && isset($visual['err_radius'])) {
			$error_notice_rules[] = 'border-radius: ' . max(0, min(40, (int) $visual['err_radius'])) . 'px !important;';
		}
		if ($error_notice_rules) {
			$css .= '.vstrb .vstrb-notice-error, .vstrb .vstrb-notice-warning { ' . implode(' ', $error_notice_rules) . ' } ';
		}
		
		// Metadata Styling
		if ($is_en('meta_style')) {
			$meta_style = !empty($visual['meta_style']) ? $visual['meta_style'] : 'list';
			
			// Container Layout
			$css .= ".vstrb-services .vstrb-meta-container { margin-left: 28px !important; margin-top: 4px !important; line-height: 1.4 !important; font-size: 0.85em !important; } ";

			if ($meta_style === 'inline_bold' || $meta_style === 'inline_normal') {
				$css .= ".vstrb-services .vstrb-meta-row { display: inline-block !important; margin-right: 0 !important; } ";
				
				// Bold Key?
				if ($meta_style === 'inline_bold') {
					$css .= ".vstrb-services .vstrb-meta-key { font-weight: bold !important; } ";
				}

				// Separator
				if ($is_en('meta_sep')) {
					$sep = !empty($visual['meta_sep']) ? $visual['meta_sep'] : '';
					if ($sep) {
						$sep_content = '"' . esc_js($sep) . '"'; 
						$css .= ".vstrb-services .vstrb-meta-row:not(:last-child)::after { content: {$sep_content}; margin: 0 6px; color: #999; } ";
					} else {
						$css .= ".vstrb-services .vstrb-meta-row:not(:last-child) { margin-right: 10px !important; } ";
					}
				} else {
					$css .= ".vstrb-services .vstrb-meta-row:not(:last-child) { margin-right: 10px !important; } ";
				}

			} else {
				// List (default)
				$css .= ".vstrb-services .vstrb-meta-row { display: block !important; margin-bottom: 2px !important; } ";
			}
		}

		// --- Main Styling Mode Logic ---
		if ($mode === 'css') {
			$url = get_option('vstrb_custom_css_url', '');
			if ($url) {
				wp_enqueue_style('vstrb-custom', $url, ['vstrb-frontend'], VSTRB_VERSION);
			}
		}
		
		// --- Visual Settings (Independent Toggles) ---
				// 1. Font Family
				if ($is_en('font_family') && !empty($visual['font_family'])) {
					$font_family = self::sanitize_css_font_family($visual['font_family']);
					if ($font_family !== '') {
						$css .= '.vstrb { font-family: ' . $font_family . ' !important; } ';
					}
				}

			// 2. Max Width
			if ($is_en('max_width') && !empty($visual['max_width'])) {
				$unit = !empty($visual['max_width_unit']) ? $visual['max_width_unit'] : 'px';
				if (!in_array($unit, ['px', '%'])) $unit = 'px';
				$css .= '.vstrb { max-width: ' . (int)$visual['max_width'] . $unit . ' !important; } ';
			}

			// 3. Font Size
			if ($is_en('font_size') && !empty($visual['font_size'])) {
				$css .= '.vstrb { font-size: ' . (int)$visual['font_size'] . 'px !important; } ';
			}

			// 4. Form Background
			if ($is_en('form_bg') && !empty($visual['form_bg'])) {
				$fbg = sanitize_hex_color($visual['form_bg']);
				$css .= ".vstrb-booking { background-color: {$fbg} !important; border-radius: 8px; padding: 15px; } "; 
			}

			// 5. Calendar Colors
			if ($is_en('cal_bg') && !empty($visual['cal_bg'])) {
				$bg = sanitize_hex_color($visual['cal_bg']);
				$css .= ".vstrb-calendar, .vstrb-cal-grid { background-color: {$bg} !important; } ";
			}
			if ($is_en('cal_free') && !empty($visual['cal_free'])) {
				$free = sanitize_hex_color($visual['cal_free']);
				$css .= ".vstrb-calendar { --vstrb-current-free: {$free}; } ";
			}
			if ($is_en('cal_text') && !empty($visual['cal_text'])) {
				$text = sanitize_hex_color($visual['cal_text']);
				$css .= ".vstrb-calendar { color: {$text} !important; } ";
			}
			if ($is_en('cal_active') && !empty($visual['cal_active'])) {
				$active = sanitize_hex_color($visual['cal_active']);
				$css .= ".vstrb-pill-sel { background-color: {$active} !important; } ";
				$css .= ".vstrb-selected-range { background-color: transparent !important; font-size: 1.2em !important; font-weight: bold; color: inherit; padding: 0; } ";
				
				$sel_text = ($is_en('cal_sel_text') && !empty($visual['cal_sel_text'])) ? sanitize_hex_color($visual['cal_sel_text']) : '#ffffff';
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.sel { background-color: {$active} !important; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.sel, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.sel .d { color: {$sel_text} !important; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.inrange { background-color: {$active} !important; opacity: 0.7; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.inrange, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.inrange .d { color: {$sel_text} !important; } ";
			}
			if ($is_en('cal_occupied') && !empty($visual['cal_occupied'])) {
				$occ = sanitize_hex_color($visual['cal_occupied']);
				$css .= ".vstrb-calendar { --vstrb-current-occupied: {$occ}; } ";
				$css .= ".vstrb-pill-occ { background-color: {$occ} !important; } ";
				
				$occ_text = ($is_en('cal_occ_text') && !empty($visual['cal_occ_text'])) ? sanitize_hex_color($visual['cal_occ_text']) : '#ffffff';
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.occ:not(.vstrb-checkin):not(.vstrb-checkout):not(.vstrb-checkout-checkin) { background-color: {$occ} !important; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.occ:not(.vstrb-checkin):not(.vstrb-checkout):not(.vstrb-checkout-checkin), 
						 .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.occ:not(.vstrb-checkin):not(.vstrb-checkout):not(.vstrb-checkout-checkin) .d { color: {$occ_text} !important; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.occ .tag { color: {$occ_text} !important; opacity: 0.9; } "; 
				
				// --- Transitions ---
				$trans = ($is_en('cal_free') && !empty($visual['cal_free'])) ? sanitize_hex_color($visual['cal_free']) : '#ffffff';

				// Check-out
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout { background: linear-gradient(135deg, {$occ} 50%, {$trans} 50%) !important; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout .d { color: inherit !important; } ";
				if (!empty($active)) {
					$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout.sel, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout.inrange { background: linear-gradient(135deg, {$occ} 50%, {$active} 50%) !important; } ";
					$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout.sel, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout.sel .d,
							 .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout.inrange, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkout.inrange .d { color: {$sel_text} !important; } ";
				}

				// Check-in
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin { background: linear-gradient(135deg, {$trans} 50%, {$occ} 50%) !important; } ";
				$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin .d { color: inherit !important; } ";
				if (!empty($active)) {
					$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin.sel, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin.inrange { background: linear-gradient(135deg, {$active} 50%, {$occ} 50%) !important; } ";
					$css .= ".vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin.sel, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin.sel .d,
							 .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin.inrange, .vstrb-calendar .vstrb-cal-grid .vstrb-cal-day.vstrb-checkin.inrange .d { color: {$sel_text} !important; } ";
				}
			}
				 // Text colors for transitions: The "tag" (Available/Occupied/[Transition]) might need color tweak?
				 // Usually text is black on white part, white on red part. Hard to do without mix-blend-mode or complex HTML.
				 // For now, let's leave text inherit, but ensure .occ parts have contrast if possible.
				 // Actually, if selected, text should be white (as it's blue/red).


			// 5.5 & 5.6 Calendar Text Outline & Shadow
			$shadows = [];
			
			// 1. Outline
			if ($is_en('cal_outline') && !empty($visual['cal_outline'])) {
				$out_color = sanitize_hex_color($visual['cal_outline']);
				$out_size = (int)($visual['cal_outline_size'] ?? 1);
				$shadows[] = "-{$out_size}px -{$out_size}px 0 {$out_color}";
				$shadows[] = "{$out_size}px -{$out_size}px 0 {$out_color}";
				$shadows[] = "-{$out_size}px {$out_size}px 0 {$out_color}";
				$shadows[] = "{$out_size}px {$out_size}px 0 {$out_color}";
			}

			// 2. Custom Shadow
			if ($is_en('bs_color') && !empty($visual['bs_color'])) {
				$bsc = sanitize_hex_color($visual['bs_color']);
				$bsx = (int)($visual['bs_x'] ?? 0);
				$bsy = (int)($visual['bs_y'] ?? 4);
				$bsb = (int)($visual['bs_blur'] ?? 10);
				// text-shadow technically doesn't support spread in standard CSS, but we'll include blur
				$shadows[] = "{$bsx}px {$bsy}px {$bsb}px {$bsc}";
			}

			if (!empty($shadows)) {
				$css .= ".vstrb-cal-day { text-shadow: " . implode(', ', $shadows) . " !important; } ";
			}

			// 5.7 Calendar Dates Styling
			$d_css = '';
			if ($is_en('cal_date_size') && !empty($visual['cal_date_size'])) $d_css .= 'font-size: ' . (int)$visual['cal_date_size'] . 'px !important; ';
			if ($is_en('cal_date_color') && !empty($visual['cal_date_color'])) $d_css .= 'color: ' . sanitize_hex_color($visual['cal_date_color']) . ' !important; ';
			if ($is_en('cal_date_weight')) $d_css .= 'font-weight: bold !important; ';
			if ($d_css) {
				$css .= ".vstrb-cal-day .d { {$d_css} } ";
				// Also apply color to the day container to ensure consistency if no .d is present
				if ($is_en('cal_date_color') && !empty($visual['cal_date_color'])) $css .= ".vstrb-cal-day { color: " . sanitize_hex_color($visual['cal_date_color']) . " !important; } ";
			}

			// 5.8 Calendar Labels Styling (Tags inside days and Legend pills)
			$l_css = '';
			if ($is_en('cal_lbl_size') && !empty($visual['cal_lbl_size'])) $l_css .= 'font-size: ' . (int)$visual['cal_lbl_size'] . 'px !important; ';
			if ($is_en('cal_lbl_color') && !empty($visual['cal_lbl_color'])) $l_css .= 'color: ' . sanitize_hex_color($visual['cal_lbl_color']) . ' !important; ';
			if ($is_en('cal_lbl_weight')) $l_css .= 'font-weight: bold !important; ';
			if ($l_css) {
				$css .= ".vstrb-cal-day .tag, .vstrb-cal-legend .vstrb-pill { {$l_css} } ";
			}


		// 6. Section Headings Styling
		// Calendar Heading
		if ($is_en('cal_h_text')) {
			$h_css = '';
			if ($is_en('cal_h_size') && !empty($visual['cal_h_size'])) $h_css .= 'font-size: ' . (int)$visual['cal_h_size'] . 'px !important; ';
			if ($is_en('cal_h_color') && !empty($visual['cal_h_color'])) $h_css .= 'color: ' . sanitize_hex_color($visual['cal_h_color']) . ' !important; ';
			if ($is_en('cal_h_weight')) $h_css .= 'font-weight: bold !important; ';
				if ($is_en('cal_h_align') && !empty($visual['cal_h_align'])) {
					$align = self::sanitize_css_text_align($visual['cal_h_align']);
					if ($align !== '') {
						$h_css .= 'text-align: ' . $align . ' !important; ';
					}
				}
			if ($h_css) $css .= ".vstrb-cal-h { {$h_css} margin-bottom: 15px; } ";
		}
		// Booking Form Heading
		if ($is_en('frm_h_text')) {
			$h_css = '';
			if ($is_en('frm_h_size') && !empty($visual['frm_h_size'])) $h_css .= 'font-size: ' . (int)$visual['frm_h_size'] . 'px !important; ';
			if ($is_en('frm_h_color') && !empty($visual['frm_h_color'])) $h_css .= 'color: ' . sanitize_hex_color($visual['frm_h_color']) . ' !important; ';
			if ($is_en('frm_h_weight')) $h_css .= 'font-weight: bold !important; ';
			if ($h_css) $css .= ".vstrb-frm-h { {$h_css} margin-bottom: 15px; } ";
		}


		// 7. Booking Button Styling
		if ($is_en('btn_bg') || $is_en('btn_color') || $is_en('btn_size') || $is_en('btn_radius') || $is_en('btn_font') || $is_en('btn_weight')) {
			$btn_css = '';
			if ($is_en('btn_bg') && !empty($visual['btn_bg'])) {
				$bg = sanitize_hex_color($visual['btn_bg']);
				$btn_css .= "background-color: {$bg} !important; border-color: {$bg} !important; ";
			}
			if ($is_en('btn_color') && !empty($visual['btn_color'])) {
				$col = sanitize_hex_color($visual['btn_color']);
				$btn_css .= "color: {$col} !important; ";
			}
			if ($is_en('btn_size') && !empty($visual['btn_size'])) {
				$btn_css .= "font-size: " . (int)$visual['btn_size'] . "px !important; ";
			}
			if ($is_en('btn_radius') && isset($visual['btn_radius'])) { // radius can be 0
				$btn_css .= "border-radius: " . (int)$visual['btn_radius'] . "px !important; ";
			}
				if ($is_en('btn_font') && !empty($visual['btn_font'])) {
					$btn_font = self::sanitize_css_font_family($visual['btn_font']);
					if ($btn_font !== '') {
						$btn_css .= "font-family: " . $btn_font . " !important; ";
					}
				}
			if ($is_en('btn_weight') && !empty($visual['btn_weight'])) {
				$btn_css .= "font-weight: bold !important; ";
			}
			
			if ($btn_css) {
				$css .= ".vstrb-btn-primary { {$btn_css} } ";
			}
		}

		// Accommodation search styling
		$search_rules = [
			'.vstrb-search-card' => [['srch_card_bg', 'color', 'background-color'], ['srch_card_border', 'color', 'border-color'], ['srch_card_radius', 'px', 'border-radius']],
			'.vstrb-search-card-title, .vstrb-search-card-title a' => [['srch_title_color', 'color', 'color'], ['srch_title_size', 'px', 'font-size']],
			'.vstrb-search-card-price strong' => [['srch_price_color', 'color', 'color'], ['srch_price_size', 'px', 'font-size']],
			'.vstrb-search-card-nav' => [['srch_nav_bg', 'color', 'background-color'], ['srch_nav_color', 'color', 'color']],
		];
		foreach ($search_rules as $selector => $props) {
			$declarations = '';
			foreach ($props as [$key, $type, $property]) {
				if (!$is_en($key) || !isset($visual[$key]) || $visual[$key] === '') continue;
				if ($type === 'color') {
					$color = sanitize_hex_color($visual[$key]);
					if ($color) $declarations .= "{$property}: {$color} !important; ";
				} else {
					$declarations .= "{$property}: " . max(0, (int) $visual[$key]) . "px !important; ";
				}
			}
			if ($declarations) $css .= "{$selector} { {$declarations}} ";
		}
		if ($is_en('form_bg') && !empty($visual['form_bg'])) {
			$css .= '.vstrb-search-form { background-color: ' . sanitize_hex_color($visual['form_bg']) . ' !important; border-radius: 8px; padding: 15px; } ';
		}

			// Calendar price badge styling
		if ($is_en('cal_price_bg') && !empty($visual['cal_price_bg'])) {
			$bg = sanitize_hex_color($visual['cal_price_bg']);
			$css .= ".vstrb-cal-day .price:not(.disc):not(.surch):not(.has-disc):not(.has-surch) { background: {$bg} !important; } ";
		}
		if ($is_en('cal_price_color') && !empty($visual['cal_price_color'])) {
			$col = sanitize_hex_color($visual['cal_price_color']);
			$css .= ".vstrb-cal-day .price:not(.disc):not(.surch) { color: {$col} !important; } ";
		}
		if ($is_en('cal_price_size') && !empty($visual['cal_price_size'])) {
			$sz = (int)$visual['cal_price_size'];
			$css .= ".vstrb-cal-day .price:not(.disc):not(.surch) { font-size: {$sz}px !important; } ";
		}
		if ($is_en('cal_disc_color') && !empty($visual['cal_disc_color'])) {
			$dc = sanitize_hex_color($visual['cal_disc_color']);
			$css .= ".vstrb-cal-day .price.disc { background: {$dc} !important; } ";
			$css .= ".vstrb-cal-day .price.has-disc { background: {$dc} !important; } ";
		}
		if ($is_en('cal_surch_color') && !empty($visual['cal_surch_color'])) {
			$sc = sanitize_hex_color($visual['cal_surch_color']);
			$css .= ".vstrb-cal-day .price.surch { background: {$sc} !important; } ";
			$css .= ".vstrb-cal-day .price.has-surch { background: {$sc} !important; } ";
		}
		if ($is_en('cal_price_lbl_color') && !empty($visual['cal_price_lbl_color'])) {
			$lc = sanitize_hex_color($visual['cal_price_lbl_color']);
			$css .= ".vstrb-price-mode-label { color: {$lc} !important; } ";
		}
		if ($is_en('cal_price_lbl_size') && !empty($visual['cal_price_lbl_size'])) {
			$ls = (int)$visual['cal_price_lbl_size'];
			$css .= ".vstrb-price-mode-label { font-size: {$ls}px !important; } ";
		}
		if ($is_en('cal_price_lbl_weight')) {
			$css .= ".vstrb-price-mode-label { font-weight: bold !important; } ";
		}
		if ($is_en('cal_price_lbl_italic')) {
			$css .= ".vstrb-price-mode-label { font-style: italic !important; } ";
		}
		// Extended CSS: free-form rules written in the admin, applied after all generated styling
		$extra_css = trim((string) get_option('vstrb_extra_css', ''));
		if ($extra_css !== '') {
			$css .= "\n" . $extra_css . "\n";
		}
		// Apply collected inline CSS (from Global + Visual mode if active)
			if ($css) {
				wp_add_inline_style('vstrb-frontend', self::sanitize_inline_css($css));
			}
		}

	private static function render_calendar($unit_id, $is_booking = false, $months = 1, $grid = null, $currency = '', $language = '') {
		$grid = $grid !== null ? (int)$grid : (int)$months;
		$field_id_prefix = self::unique_id('vstrb-calendar-');
		$vis = get_option('vstrb_visual_settings', []);
		$language = sanitize_text_field((string) $language);
		$i18n_json = wp_json_encode(self::get_i18n_data());
		$clear_dates_enabled = (bool) get_option('vstrb_calendar_clear_dates', 0);
		$clear_dates_label = __('Clear dates', 'vachr-short-term-rental-reservations');
		$clear_dates_button = '<button type="button" class="vstrb-clear-dates" title="' . esc_attr($clear_dates_label) . '" aria-label="' . esc_attr($clear_dates_label) . '" disabled><span class="vstrb-clear-icon" aria-hidden="true"></span></button>';
		ob_start();

		if (!$is_booking && !empty($vis['cal_h_text_en']) && !empty($vis['cal_h_text'])) {
			echo '<span class="vstrb-cal-h">' . esc_html($vis['cal_h_text']) . '</span>';
		}
?>
		<div class="vstrb vstrb-calendar <?php echo esc_attr($is_booking ? 'vstrb-calendar-in-form' : ''); ?>" 
			 data-unit="<?php echo esc_attr($unit_id); ?>" 
			 data-months="<?php echo (int)$months; ?>"
			 data-grid="<?php echo (int)$grid; ?>"
			 data-currency="<?php echo esc_attr($currency); ?>"
			 data-language="<?php echo esc_attr($language); ?>"
			 data-standalone-legend="<?php echo (int) get_option('vstrb_calendar_standalone_legend', 0); ?>"
			 data-i18n="<?php echo esc_attr($i18n_json); ?>">
		  <div class="vstrb-cal-head">
            <button class="vstrb-btn vstrb-prev" type="button" aria-label="<?php esc_attr_e('Previous month', 'vachr-short-term-rental-reservations'); ?>">
				<span class="vstrb-nav-arrow" aria-hidden="true">&lsaquo;</span>
				<span class="vstrb-nav-label vstrb-prev-label"></span>
			</button>
			<div class="vstrb-cal-title"></div>
            <button class="vstrb-btn vstrb-next" type="button" aria-label="<?php esc_attr_e('Next month', 'vachr-short-term-rental-reservations'); ?>">
				<span class="vstrb-nav-label vstrb-next-label"></span>
				<span class="vstrb-nav-arrow" aria-hidden="true">&rsaquo;</span>
			</button>
		  </div>
		  <div class="vstrb-cal-grid-container">
			<div class="vstrb-cal-loading" role="status" aria-live="polite">
				<span class="vstrb-cal-loading-spinner" aria-hidden="true"></span>
				<span><?php esc_html_e('Free booking system by Vachr is loading', 'vachr-short-term-rental-reservations'); ?></span>
			</div>
			<div class="vstrb-cal-grid"></div>
		  </div>
		  <div class="vstrb-cal-legend">
			<span class="vstrb-pill vstrb-pill-free"><?php esc_html_e('Available', 'vachr-short-term-rental-reservations'); ?></span>
			<span class="vstrb-pill vstrb-pill-occ"><?php esc_html_e('Occupied', 'vachr-short-term-rental-reservations'); ?></span>
			<span class="vstrb-pill vstrb-pill-sel"><?php esc_html_e('Selection', 'vachr-short-term-rental-reservations'); ?></span>
		  </div>
		  <div class="vstrb-cal-selected">
			<span class="vstrb-selected-range"></span>
			<?php if ($is_booking): ?>
			<div class="vstrb-cal-date-inputs<?php echo $clear_dates_enabled ? ' vstrb-has-clear' : ''; ?>">
				<label for="<?php echo esc_attr($field_id_prefix . 'date-from'); ?>">
					<span><?php esc_html_e('Check-in', 'vachr-short-term-rental-reservations'); ?></span>
					<input id="<?php echo esc_attr($field_id_prefix . 'date-from'); ?>" type="date" class="vstrb-date-from" />
				</label>
				<label for="<?php echo esc_attr($field_id_prefix . 'date-to'); ?>">
					<span><?php esc_html_e('Check-out', 'vachr-short-term-rental-reservations'); ?></span>
					<input id="<?php echo esc_attr($field_id_prefix . 'date-to'); ?>" type="date" class="vstrb-date-to" />
				</label>
				<?php if ($clear_dates_enabled) echo wp_kses($clear_dates_button, self::get_allowed_markup()); ?>
			</div>
			<?php endif; ?>
			<?php if (get_option('vstrb_calendar_minimum_notice', 0)): ?><div class="vstrb-minimum-stay" role="status" aria-live="polite"></div><?php endif; ?>
			<?php if (!$is_booking && $clear_dates_enabled) echo wp_kses($clear_dates_button, self::get_allowed_markup()); ?>
		  </div>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function get_frontend_asset_version() {
		$asset_mtimes = [
			filemtime(VSTRB_PLUGIN_DIR . 'assets/frontend.js'),
			filemtime(VSTRB_PLUGIN_DIR . 'assets/frontend.css'),
			filemtime(VSTRB_PLUGIN_DIR . 'assets/lazy-booking.js'),
		];
		return VSTRB_VERSION . '.' . implode('.', array_map('intval', $asset_mtimes)) . '.' . (int) get_option('vstrb_visual_settings_version', 0);
	}

	private static function enqueue_lazy_booking() {
		// Lazy loading defers the form markup, not its CSS. Enqueue the normal
		// frontend styles so the dynamic inline styling is printed as well.
		self::enqueue_frontend(true);
		wp_enqueue_script('vstrb-lazy-booking');
		global $wp_styles;
		$inline_css = is_object($wp_styles) ? $wp_styles->get_data('vstrb-frontend', 'after') : [];
		wp_localize_script('vstrb-lazy-booking', 'VSTRBLazyBooking', [
			'endpoint' => esc_url_raw(rest_url('vstrb/v1/booking-form')),
			'styles'    => [
				VSTRB_PLUGIN_URL . 'assets/theme-integration.css?ver=' . rawurlencode(self::get_frontend_asset_version()),
				VSTRB_PLUGIN_URL . 'assets/vendor/tom-select/tom-select.default.min.css?ver=2.6.1',
				VSTRB_PLUGIN_URL . 'assets/frontend.css?ver=' . rawurlencode(self::get_frontend_asset_version()),
			],
			'inlineCss' => is_array($inline_css) ? implode("\n", $inline_css) : '',
			'loading'  => __('Free booking system by Vachr is loading', 'vachr-short-term-rental-reservations'),
			'error'    => __('The booking form could not be loaded. Please try again.', 'vachr-short-term-rental-reservations'),
			'retry'    => __('Load booking form', 'vachr-short-term-rental-reservations'),
		]);
	}

	/** Render a lazy booking form request received through the public REST endpoint. */
	public static function render_deferred_booking_form($atts) {
		if (!is_array($atts)) {
			$atts = [];
		}
		$allowed_keys = ['unit', 'months', 'grid', 'currency', 'language', 'availability_days', 'enable_stripe', 'enable_mollie', 'enable_paypal', 'enable_bank_transfer', 'enable_cash', 'show_gender', 'show_country', 'show_children', 'show_children_ages', 'country', 'phone_prefix', 'layout', 'order', 'design', 'template', 'field_order', 'discount_code', 'consent_key', 'consent_label', 'consent_required'];
		$clean_atts = [];
		foreach ($allowed_keys as $key) {
			if (isset($atts[$key]) && is_scalar($atts[$key])) {
				$clean_atts[$key] = (string) $atts[$key];
			}
		}
		$clean_atts['defer'] = '0';
		return self::booking_form($clean_atts);
	}

	public static function booking_form($atts) {
		$atts = shortcode_atts(
			[
				'unit'=>'0',
				'months'=>'',
				'grid'=>'',
				'currency'=>'',
				'language'=>'',
				'availability_days'=>'180',
				'enable_stripe' => '',
				'enable_mollie' => '',
				'enable_paypal' => '',
				'enable_bank_transfer' => '',
				'enable_cash' => '',
				'show_gender' => '',
				'show_country' => '',
				'show_children' => '',
				'show_children_ages' => '',
				'consent_key' => '',
				'consent_label' => '',
				'consent_required' => '0',
				'country' => '',
				'phone_prefix' => '',
				'layout' => '',
				'order' => '',
				'design' => '',
				'template' => '',
				'field_order' => '',
				'discount_code' => '',
				'defer' => '',
			],
			$atts,
			'vstrb_booking_form'
		);
		$unit_id = (int)$atts['unit'];
		if (!$unit_id) return '<div class="vstrb-error">' . esc_html__('Unit missing.', 'vachr-short-term-rental-reservations') . '</div>';

		if (get_post_meta($unit_id, '_vstrb_is_paused', true)) {
			return '<div class="vstrb-error">' . esc_html__('This apartment is temporarily unavailable for booking.', 'vachr-short-term-rental-reservations') . '</div>';
		}

		$form_defaults = self::booking_form_defaults();
		$months = $atts['months'] === '' ? $form_defaults['months'] : max(1, min(12, absint($atts['months'])));
		$grid = $atts['grid'] === '' ? max(1, min(6, $months, $form_defaults['grid'])) : max(1, min(6, $months, absint($atts['grid'])));
		$currency = strtoupper(sanitize_text_field((string) ($atts['currency'] !== '' ? $atts['currency'] : $form_defaults['currency'])));
		if (!preg_match('/^[A-Z]{3}$/', $currency)) $currency = $form_defaults['currency'];
		$language = sanitize_text_field((string) ($atts['language'] !== '' ? $atts['language'] : $form_defaults['language']));
		$discount_code = substr(preg_replace('/[^A-Z0-9_-]/', '', strtoupper(trim((string) $atts['discount_code']))), 0, 64);
		if ($discount_code === '' && isset($_GET['discount_code'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public discount-code link parameter.
			$discount_code = substr(preg_replace('/[^A-Z0-9_-]/', '', strtoupper(trim(sanitize_text_field(wp_unslash($_GET['discount_code']))))), 0, 64); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$layout_value = trim((string) $atts['layout']);
		if ($layout_value === '') {
			$layout_value = (string) get_option('vstrb_default_form_layout', 'stacked');
		}
		$layout = sanitize_key($layout_value);
		if (!in_array($layout, ['stacked', 'two-column', 'compact'], true)) {
			$layout = 'stacked';
		}
		$allowed_order = ['calendar', 'guests', 'services', 'pricing', 'contact', 'consents', 'payment', 'security', 'submit'];
		$order_value = trim((string) $atts['order']);
		if ($order_value === '') {
			$order_value = (string) get_option('vstrb_default_form_order', implode(',', $allowed_order));
		}
		$order = array_values(array_unique(array_filter(array_map('sanitize_key', explode(',', $order_value)))));
		$order = array_values(array_merge(array_intersect($order, $allowed_order), array_diff($allowed_order, $order)));
		$order_style = '';
		foreach ($order as $order_index => $section_key) {
			$order_style .= '--vstrb-order-' . $section_key . ':' . (int) $order_index . ';';
		}
		$allowed_field_order = ['first_name', 'last_name', 'gender', 'country', 'email', 'phone', 'custom_fields', 'note'];
		$field_order_value = trim((string) $atts['field_order']);
		if ($field_order_value === '') {
			$field_order_value = (string) get_option('vstrb_default_field_order', implode(',', $allowed_field_order));
		}
		$field_order = array_values(array_unique(array_filter(array_map('sanitize_key', explode(',', $field_order_value)))));
		$field_order = array_values(array_merge(array_intersect($field_order, $allowed_field_order), array_diff($allowed_field_order, $field_order)));
		foreach ($field_order as $field_index => $field_key) {
			$order_style .= '--vstrb-field-order-' . $field_key . ':' . (int) $field_index . ';';
		}
		$design_value = (string) ($atts['design'] !== '' ? $atts['design'] : $atts['template']);
		if ($design_value === '') {
			$design_value = (string) get_option('vstrb_default_form_design', 'classic');
		}
		$design = sanitize_key($design_value);
		if (!array_key_exists($design, self::booking_form_design_options())) {
			$design = 'classic';
		}

		$defer_value = $atts['defer'];
		$defer_enabled = $defer_value === ''
			? (bool) get_option('vstrb_lazy_booking_form', 1)
			: self::parse_bool_shortcode_att($defer_value, false);
		if ($defer_enabled && !is_admin() && !wp_doing_ajax() && !(defined('REST_REQUEST') && REST_REQUEST)) {
			self::enqueue_lazy_booking();
			$deferred_atts = $atts;
			$deferred_atts['unit'] = $unit_id;
			$deferred_atts['discount_code'] = $discount_code;
			unset($deferred_atts['defer']);
			$skeleton = '<div class="vstrb-lazy-booking-skeleton" aria-hidden="true">'
				. '<div class="vstrb-lazy-booking-calendar"><div class="vstrb-lazy-booking-calendar-head"><i></i><i></i><i></i></div><i class="vstrb-lazy-booking-month"></i><div class="vstrb-lazy-booking-weekdays">';
			for ($i = 0; $i < 7; $i++) {
				$skeleton .= '<i></i>';
			}
			$skeleton .= '</div><div class="vstrb-lazy-booking-days">';
			for ($i = 0; $i < 35; $i++) {
				$skeleton .= '<i></i>';
			}
			$skeleton .= '</div></div><div class="vstrb-lazy-booking-guests"><i></i><i></i></div>'
				. '<div class="vstrb-lazy-booking-services"><i></i><i></i></div><div class="vstrb-lazy-booking-fields">';
			for ($i = 0; $i < 6; $i++) {
				$skeleton .= '<i></i>';
			}
			$skeleton .= '</div><div class="vstrb-lazy-booking-submit"><i></i></div></div>';
			return sprintf(
				'<div class="vstrb vstrb-lazy-booking" data-vstrb-lazy-booking data-attributes="%1$s"><span class="vstrb-lazy-booking-status" role="status" aria-live="polite"></span>%2$s<button type="button" class="vstrb-btn vstrb-btn-primary vstrb-lazy-booking-load">%3$s</button></div>',
				esc_attr(wp_json_encode($deferred_atts)),
				$skeleton,
				esc_html__('Load booking form', 'vachr-short-term-rental-reservations')
			);
		}

		self::enqueue_frontend();

		$language_locale = self::resolve_wp_locale($language);
		$language_switched = false;
		if ($language_locale !== '' && function_exists('switch_to_locale')) {
			$language_switched = switch_to_locale($language_locale);
			if ($language_switched) {
				self::load_textdomain_for_locale($language_locale);
			}
		}
		$enable_stripe = $atts['enable_stripe'] === '' ? $form_defaults['enable_stripe'] : self::parse_bool_shortcode_att($atts['enable_stripe'], false);
		$enable_mollie = $atts['enable_mollie'] === '' ? $form_defaults['enable_mollie'] : self::parse_bool_shortcode_att($atts['enable_mollie'], false);
		$enable_paypal = $atts['enable_paypal'] === '' ? $form_defaults['enable_paypal'] : self::parse_bool_shortcode_att($atts['enable_paypal'], false);
		$enable_bank_transfer = $atts['enable_bank_transfer'] === '' ? $form_defaults['enable_bank_transfer'] : self::parse_bool_shortcode_att($atts['enable_bank_transfer'], false);
		$enable_cash = $atts['enable_cash'] === '' ? $form_defaults['enable_cash'] : self::parse_bool_shortcode_att($atts['enable_cash'], false);
		$show_gender = $atts['show_gender'] === '' ? $form_defaults['show_gender'] : self::parse_bool_shortcode_att($atts['show_gender'], false);
		$show_country = $atts['show_country'] === '' ? $form_defaults['show_country'] : self::parse_bool_shortcode_att($atts['show_country'], false);
		$show_children = $atts['show_children'] === '' ? $form_defaults['show_children'] : self::parse_bool_shortcode_att($atts['show_children'], false);
		$show_children_ages = $show_children && ($atts['show_children_ages'] === '' ? $form_defaults['show_children_ages'] : self::parse_bool_shortcode_att($atts['show_children_ages'], false));
		$stored_free_child_age = get_post_meta($unit_id, '_vstrb_free_accommodation_child_age', true);
		$free_accommodation_child_age = $stored_free_child_age === '' ? 18 : min(18, max(0, (int) $stored_free_child_age));
		if ($free_accommodation_child_age < 18) {
			// The guest must provide each child's age for the accommodation price to be accurate.
			$show_children = true;
			$show_children_ages = true;
		}
		$shortcode_consent = [];
		$consent_key = sanitize_key($atts['consent_key']);
		$consent_label = trim((string) $atts['consent_label']);
		if ($consent_key !== '' && $consent_label !== '') {
			$shortcode_consent = [['key' => $consent_key, 'label' => $consent_label, 'required' => self::parse_bool_shortcode_att($atts['consent_required'], false)]];
		}
		$shortcode_consent_signature = $shortcode_consent ? wp_create_nonce('vstrb_shortcode_consent_' . md5(wp_json_encode($shortcode_consent))) : '';
		$discount_field_enabled = get_post_meta($unit_id, '_vstrb_discount_code_field_enabled', true) === '1';
		$capacity = max(0, (int) get_post_meta($unit_id, '_vstrb_capacity', true));
		$countries = $show_country ? VSTRB_Countries::all($language_locale) : [];
		$selected_country = strtoupper(sanitize_text_field($atts['country'] !== '' ? $atts['country'] : $form_defaults['country']));
		if (!VSTRB_Countries::is_valid($selected_country)) $selected_country = '';
		$phone_codes = VSTRB_Countries::phone_codes($language_locale);
		$selected_phone_prefix = sanitize_text_field((string) $atts['phone_prefix']);
		if (!preg_match('/^\+[0-9]{1,4}$/', $selected_phone_prefix) || !in_array($selected_phone_prefix, array_column($phone_codes, 'prefix'), true)) {
			$selected_phone_prefix = '';
		}
		$payment_methods = [];
		if ($enable_stripe) {
			$payment_methods['card_stripe'] = __('Payment card (Stripe)', 'vachr-short-term-rental-reservations');
		}
		if ($enable_mollie) {
			$payment_methods['card_mollie'] = __('Payment card (Mollie)', 'vachr-short-term-rental-reservations');
		}
		if ($enable_paypal) {
			$payment_methods['card_paypal'] = __('PayPal', 'vachr-short-term-rental-reservations');
		}
		if ($enable_bank_transfer) {
			$payment_methods['bank_transfer'] = __('Bank transfer', 'vachr-short-term-rental-reservations');
		}
		if ($enable_cash) {
			$payment_methods['cash'] = __('Cash', 'vachr-short-term-rental-reservations');
		}
		$available_payment_methods = array_keys($payment_methods);
		$available_payment_methods_json = wp_json_encode($available_payment_methods);
		$available_payment_methods_signature = hash_hmac('sha256', $available_payment_methods_json, wp_salt('auth'));
		$has_payment_methods = !empty($payment_methods);
		$auto_charge_balance_enabled = (int) get_option('vstrb_payment_auto_charge_balance', 0) === 1;
		$default_payment_method = $has_payment_methods ? (string) array_key_first($payment_methods) : '';
		$i18n_json = wp_json_encode(self::get_i18n_data());
		$field_id_prefix = self::unique_id('vstrb-booking-');

		ob_start();
		$vis = get_option('vstrb_visual_settings', []);
		if (!empty($vis['frm_h_text_en']) && !empty($vis['frm_h_text'])) {
			echo '<h3 class="vstrb-frm-h">' . esc_html($vis['frm_h_text']) . '</h3>';
		}
		?>
		<div class="vstrb vstrb-booking vstrb-booking-layout-<?php echo esc_attr($layout); ?> vstrb-design-<?php echo esc_attr($design); ?>" style="<?php echo esc_attr($order_style); ?>" data-unit="<?php echo esc_attr($unit_id); ?>" data-currency="<?php echo esc_attr($currency); ?>" data-language="<?php echo esc_attr($language); ?>" data-discount-code="<?php echo esc_attr($discount_code); ?>" data-i18n="<?php echo esc_attr($i18n_json); ?>" data-changeover-day="<?php echo esc_attr(get_post_meta($unit_id, '_vstrb_changeover_day', true) === '' ? '-1' : (string) get_post_meta($unit_id, '_vstrb_changeover_day', true)); ?>" data-min-weeks="<?php echo esc_attr(max(1, (int) (get_post_meta($unit_id, '_vstrb_min_weeks', true) ?: 1))); ?>" data-max-weeks="<?php echo esc_attr(max(0, (int) get_post_meta($unit_id, '_vstrb_max_weeks', true))); ?>" data-has-payment-methods="<?php echo esc_attr($has_payment_methods ? '1' : '0'); ?>" data-available-payment-methods="<?php echo esc_attr($available_payment_methods_json); ?>" data-available-payment-methods-signature="<?php echo esc_attr($available_payment_methods_signature); ?>" data-auto-charge-balance="<?php echo esc_attr($auto_charge_balance_enabled ? '1' : '0'); ?>" data-shortcode-consents="<?php echo esc_attr(wp_json_encode($shortcode_consent)); ?>" data-shortcode-consent-signature="<?php echo esc_attr($shortcode_consent_signature); ?>">
		  <div class="vstrb-form-section vstrb-section-calendar">
		  <div class="vstrb-selection-row">
			<?php if (!empty($vis['cal_h_text_en'])): ?>
			<label class="vstrb-label-block"><?php echo esc_html(!empty($vis['cal_h_text']) ? $vis['cal_h_text'] : esc_html__('Availability Calendar', 'vachr-short-term-rental-reservations')); ?></label>
			<?php endif; ?>
			<?php echo wp_kses(self::render_calendar($unit_id, true, $months, $grid, $currency, $language), self::get_allowed_markup()); ?>
		  </div>
		  </div>
		  
		  <div class="vstrb-form-section vstrb-section-guests">
		  <?php if ($show_children): ?>
		  <div class="vstrb-row vstrb-row-half">
			<div class="vstrb-field">
			  <label for="<?php echo esc_attr($field_id_prefix . 'adults'); ?>"><?php esc_html_e('Adults', 'vachr-short-term-rental-reservations'); ?></label>
			  <input id="<?php echo esc_attr($field_id_prefix . 'adults'); ?>" type="number" class="vstrb-guests vstrb-adults" min="1" <?php if ($capacity > 0): ?>max="<?php echo esc_attr($capacity); ?>"<?php endif; ?> value="1" />
			</div>
			<div class="vstrb-field">
			  <label for="<?php echo esc_attr($field_id_prefix . 'children'); ?>"><?php esc_html_e('Children', 'vachr-short-term-rental-reservations'); ?></label>
			  <input id="<?php echo esc_attr($field_id_prefix . 'children'); ?>" type="number" class="vstrb-children" min="0" <?php if ($capacity > 0): ?>max="<?php echo esc_attr(max(0, $capacity - 1)); ?>"<?php endif; ?> value="0" />
			</div>
		  </div>
		  <?php else: ?>
		  <div class="vstrb-row">
			<label for="<?php echo esc_attr($field_id_prefix . 'guests'); ?>"><?php esc_html_e('Guests', 'vachr-short-term-rental-reservations'); ?></label>
			<input id="<?php echo esc_attr($field_id_prefix . 'guests'); ?>" type="number" class="vstrb-guests" min="1" <?php if ($capacity > 0): ?>max="<?php echo esc_attr($capacity); ?>"<?php endif; ?> value="1" />
		  </div>
		  <?php endif; ?>
		  <?php if ($show_children_ages): ?>
		  <div class="vstrb-child-ages" hidden aria-live="polite"></div>
		  <?php endif; ?>
		  <?php if (array_filter(VSTRB_Booking_Service::guest_discount_rules($unit_id), static function ($rule) { return $rule['type'] === 'disabled'; })): ?>
		  <div class="vstrb-row">
			<label for="<?php echo esc_attr($field_id_prefix . 'disabled-guests'); ?>"><?php esc_html_e('Guests with a disability card', 'vachr-short-term-rental-reservations'); ?></label>
			<input id="<?php echo esc_attr($field_id_prefix . 'disabled-guests'); ?>" type="number" class="vstrb-disabled-guests" min="0" value="0" />
		  </div>
		  <?php endif; ?>
		  </div>

		  <div class="vstrb-form-section vstrb-section-services">
		  <?php 
		  $vis = get_option('vstrb_visual_settings', []);
		  $svc_en = !isset($vis['svc_label_en']) || $vis['svc_label_en'];
		  if ($svc_en && !empty($vis['svc_label'])) {
			  echo '<div class="vstrb-row"><label class="vstrb-label-block">' . esc_html($vis['svc_label']) . '</label></div>';
		  }
		  ?>
		  <div class="vstrb-services vstrb-services-box"></div>
		  </div>

		  <div class="vstrb-form-section vstrb-section-pricing">
		  <?php if ($discount_field_enabled): ?>
		  <div class="vstrb-row vstrb-discount-code-field">
			<label for="<?php echo esc_attr($field_id_prefix . 'discount-code'); ?>"><?php esc_html_e('Discount code', 'vachr-short-term-rental-reservations'); ?></label>
			<input id="<?php echo esc_attr($field_id_prefix . 'discount-code'); ?>" type="text" class="vstrb-discount-code" value="<?php echo esc_attr($discount_code); ?>" maxlength="64" autocomplete="off" />
			<small class="vstrb-discount-code-message" aria-live="polite"></small>
		  </div>
		  <?php endif; ?>
		  <div class="vstrb-row vstrb-quote">
			<span class="vstrb-total-label"><?php esc_html_e('Total price with selected services', 'vachr-short-term-rental-reservations'); ?>:</span>
			<span class="vstrb-total"></span>
			<span class="vstrb-currency"><?php echo esc_html($currency); ?></span>
		  </div>
		  <div class="vstrb-quote-message vstrb-notice vstrb-notice-warning" role="status" aria-live="polite" hidden></div>
		  <div class="vstrb-price-breakdown" aria-live="polite">
			<div class="vstrb-price-line">
				<span><?php esc_html_e('Nights', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-nights">-</span>
			</div>
			<div class="vstrb-price-line">
				<span><?php esc_html_e('Accommodation', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-base">-</span>
			</div>
			<div class="vstrb-price-line vstrb-price-services-row">
				<span><?php esc_html_e('Services', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-services">-</span>
			</div>
			<div class="vstrb-price-service-lines" hidden></div>
			<div class="vstrb-price-line vstrb-price-discount-row" hidden>
				<span class="vstrb-price-discount-label"><?php esc_html_e('Discount', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-discount">-</span>
			</div>
			<div class="vstrb-price-discount-lines" hidden></div>
			<div class="vstrb-price-line vstrb-price-surcharge-row" hidden>
				<span class="vstrb-price-surcharge-label"><?php esc_html_e('Surcharge', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-surcharge">-</span>
			</div>
			<div class="vstrb-price-surcharge-lines" hidden></div>
			<div class="vstrb-price-line vstrb-price-final-line">
				<span><?php esc_html_e('Final total', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-final">-</span>
			</div>
			<div class="vstrb-price-line vstrb-price-deposit-row" hidden>
				<span><?php esc_html_e('Refundable deposit', 'vachr-short-term-rental-reservations'); ?></span>
				<span class="vstrb-price-deposit">-</span>
			</div>
		  </div>
		  </div>

		  <div class="vstrb-form-section vstrb-section-contact">
		  <div class="vstrb-row vstrb-row-half vstrb-contact-field-name">
			<div class="vstrb-field vstrb-contact-field-first-name">
			  <label for="<?php echo esc_attr($field_id_prefix . 'first-name'); ?>"><?php esc_html_e('First Name', 'vachr-short-term-rental-reservations'); ?> *</label>
			  <input id="<?php echo esc_attr($field_id_prefix . 'first-name'); ?>" type="text" class="vstrb-name" name="first_name" autocomplete="given-name" required />
			</div>
			<div class="vstrb-field vstrb-contact-field-last-name">
			  <label for="<?php echo esc_attr($field_id_prefix . 'last-name'); ?>"><?php esc_html_e('Last Name', 'vachr-short-term-rental-reservations'); ?> *</label>
			  <input id="<?php echo esc_attr($field_id_prefix . 'last-name'); ?>" type="text" class="vstrb-lastname" name="last_name" autocomplete="family-name" required />
			</div>
		  </div>
		  <?php if ($show_gender): ?>
		  <div class="vstrb-row vstrb-contact-field-gender">
			<label for="<?php echo esc_attr($field_id_prefix . 'gender'); ?>"><?php esc_html_e('Gender', 'vachr-short-term-rental-reservations'); ?></label>
			<select id="<?php echo esc_attr($field_id_prefix . 'gender'); ?>" class="vstrb-gender">
				<option value="male"><?php esc_html_e('Male', 'vachr-short-term-rental-reservations'); ?></option>
				<option value="female"><?php esc_html_e('Female', 'vachr-short-term-rental-reservations'); ?></option>
				<option value="other"><?php esc_html_e('Other', 'vachr-short-term-rental-reservations'); ?></option>
			</select>
		  </div>
		  <?php endif; ?>
		  <?php if ($show_country): ?>
		  <div class="vstrb-row vstrb-country-field vstrb-contact-field-country">
			<label for="<?php echo esc_attr($field_id_prefix . 'country'); ?>"><?php esc_html_e('Country', 'vachr-short-term-rental-reservations'); ?></label>
			<select id="<?php echo esc_attr($field_id_prefix . 'country'); ?>" class="vstrb-country" name="country" autocomplete="country">
				<option value=""><?php esc_html_e('Select country', 'vachr-short-term-rental-reservations'); ?></option>
				<?php foreach ($countries as $country_code => $country_name): ?>
				<option value="<?php echo esc_attr($country_code); ?>" <?php selected($selected_country, $country_code); ?>><?php echo esc_html($country_name . ' (' . $country_code . ')'); ?></option>
				<?php endforeach; ?>
			</select>
		  </div>
		  <?php endif; ?>
		  <div class="vstrb-row vstrb-contact-field-email">
			<label for="<?php echo esc_attr($field_id_prefix . 'email'); ?>"><?php esc_html_e('Email', 'vachr-short-term-rental-reservations'); ?> *</label>
			<input id="<?php echo esc_attr($field_id_prefix . 'email'); ?>" type="email" class="vstrb-email" name="email" autocomplete="email" required />
		  </div>
		  <div class="vstrb-row vstrb-contact-field-phone">
			<label for="<?php echo esc_attr($field_id_prefix . 'phone'); ?>"><?php esc_html_e('Phone', 'vachr-short-term-rental-reservations'); ?> *</label>
			<div class="vstrb-phone-wrapper" style="display: flex; gap: 5px;">
			  <label class="screen-reader-text" for="<?php echo esc_attr($field_id_prefix . 'phone-prefix'); ?>"><?php esc_html_e('Country calling code', 'vachr-short-term-rental-reservations'); ?></label>
			  <select id="<?php echo esc_attr($field_id_prefix . 'phone-prefix'); ?>" class="vstrb-phone-prefix" style="flex: 0 0 100px;">
				<?php foreach ($phone_codes as $phone_code): ?>
				<option value="<?php echo esc_attr($phone_code['prefix'] ?? ''); ?>" data-country-code="<?php echo esc_attr($phone_code['country_code'] ?? ''); ?>" data-country-codes="<?php echo esc_attr(implode(' ', (array) ($phone_code['country_codes'] ?? [$phone_code['country_code'] ?? '']))); ?>" <?php selected($selected_phone_prefix, $phone_code['prefix'] ?? ''); ?>><?php echo esc_html(($phone_code['prefix'] ?? '') . ' (' . ($phone_code['name'] ?? ($phone_code['country_code'] ?? '')) . ')'); ?></option>
				<?php endforeach; ?>
				<option value="custom"><?php esc_html_e('Other (custom)', 'vachr-short-term-rental-reservations'); ?></option>
			  </select>
			  <input id="<?php echo esc_attr($field_id_prefix . 'phone-prefix-custom'); ?>" type="text" class="vstrb-phone-prefix-custom" inputmode="tel" autocomplete="tel-country-code" placeholder="+999" aria-label="<?php esc_attr_e('Custom country calling code', 'vachr-short-term-rental-reservations'); ?>" hidden style="flex: 0 0 150px;" />
			  <input id="<?php echo esc_attr($field_id_prefix . 'phone'); ?>" type="text" class="vstrb-phone" name="phone" autocomplete="tel-national" required style="flex: 1;" />
			</div>
		  </div>

		  <div class="vstrb-custom-fields vstrb-row-v vstrb-contact-field-custom-fields"></div>

		  <div class="vstrb-row vstrb-contact-field-note">
			<label for="<?php echo esc_attr($field_id_prefix . 'note'); ?>"><?php esc_html_e('Note', 'vachr-short-term-rental-reservations'); ?></label>
			<textarea id="<?php echo esc_attr($field_id_prefix . 'note'); ?>" class="vstrb-note"></textarea>
		  </div>
		  </div>

		  <div class="vstrb-form-section vstrb-section-consents"><div class="vstrb-consent-fields vstrb-row-v">
		  <?php foreach ($shortcode_consent as $consent): ?>
			<label class="vstrb-consent-option"><input type="checkbox" class="vstrb-consent-input" data-key="<?php echo esc_attr($consent['key']); ?>" data-required="<?php echo esc_attr($consent['required'] ? '1' : '0'); ?>"> <span><?php echo wp_kses(self::format_consent_label($consent['label']), self::get_allowed_markup()); ?></span></label>
		  <?php endforeach; ?>
		  </div></div>

		  <?php if ($has_payment_methods): ?>
		  <div class="vstrb-form-section vstrb-section-payment">
		  <div class="vstrb-row vstrb-row-v">
			<label class="vstrb-label-block"><?php esc_html_e('Payment Method', 'vachr-short-term-rental-reservations'); ?></label>
			<div class="vstrb-payment-methods">
				<?php foreach ($payment_methods as $method_key => $method_label): ?>
					<label class="vstrb-payment-option">
						<input type="radio" class="vstrb-payment-method" name="vstrb_payment_method_<?php echo esc_attr($unit_id); ?>" value="<?php echo esc_attr($method_key); ?>" <?php checked($default_payment_method, $method_key); ?>>
						<span><?php echo esc_html($method_label); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
			</div>
			<?php if ($auto_charge_balance_enabled): ?>
			<div class="vstrb-balance-charge-consent" style="margin:10px 0">
				<label class="vstrb-consent-option"><input type="checkbox" class="vstrb-auto-charge-balance-consent" value="1"> <span><?php esc_html_e('I authorize charging the remaining reservation balance to my card on the configured date before arrival. If the charge needs additional authentication or fails, I will receive a payment link.', 'vachr-short-term-rental-reservations'); ?></span></label>
			</div>
			<?php endif; ?>
		  <div class="vstrb-billing-box vstrb-booking-billing-box">
			<label class="vstrb-label-block">
				<input type="checkbox" class="vstrb-book-billing-enabled" value="1">
				<?php esc_html_e('Add Billing Details', 'vachr-short-term-rental-reservations'); ?>
			</label>
			<div class="vstrb-booking-billing-fields" style="display:none">
				<?php echo wp_kses(self::render_billing_fields('book_billing_', 'vstrb-book-', true), self::get_allowed_markup()); ?>
			</div>
		  </div>
		  </div>
		  <?php endif; ?>

		  <div class="vstrb-form-section vstrb-section-security">
		  <div class="vstrb-row vstrb-hp" style="display:none !important">
			<label><?php esc_html_e('Leave this empty', 'vachr-short-term-rental-reservations'); ?></label>
			<input type="text" class="vstrb-honeypot" tabindex="-1" autocomplete="off" />
		  </div>

		  <?php $captcha = self::generate_captcha(); ?>
		  <div class="vstrb-row vstrb-captcha-row" data-captcha-token="<?php echo esc_attr($captcha['token']); ?>">
			<label><?php echo esc_html($captcha['question']); ?> *</label>
			<input type="text" class="vstrb-captcha" placeholder="?" autocomplete="off" required />
		  </div>
		  </div>

		  <div class="vstrb-form-section vstrb-section-submit">
		  <div class="vstrb-row">
			<?php 
			$btn_label = __('Complete Booking', 'vachr-short-term-rental-reservations');
			if (!empty($vis['btn_text_en']) && !empty($vis['btn_text'])) {
				$btn_label = esc_html($vis['btn_text']);
			}
			?>
			<button class="vstrb-btn vstrb-btn-primary vstrb-submit"><?php echo esc_html($btn_label); ?></button>
			<span class="vstrb-msg"></span>
		  </div>
		  </div>
		  <div style="text-align: right; font-size: 12px; color: #999999FF; margin-top: 20px; opacity: 0.8;">
			<a href="https://vachr.cz/short-term-rental-booking-plugin-wordpress/?utm_source=website&utm_medium=referral&utm_campaign=booking_form" target="_blank" rel="noopener"><?php esc_html_e('Vachr Short-Term Rental Reservations', 'vachr-short-term-rental-reservations'); ?></a>
		  </div>
		</div>
		<div class="vstrb-thanks vstrb-booking-thanks" style="display:none; text-align:center; padding: 40px 20px;">
		   <h3 style="color: #2c3e50;"><?php esc_html_e('Thank You!', 'vachr-short-term-rental-reservations'); ?></h3>
		   <p style="font-size: 1.1em; color: #7f8c8d;"><?php esc_html_e('We received your booking request. We will contact you after it has been processed.', 'vachr-short-term-rental-reservations'); ?></p>
           <div style="font-size: 3em; margin-top: 20px;">&#127968;&#10024;</div>
		</div>
		<?php
		$html = ob_get_clean();
		if ($language_switched) {
			restore_current_locale();
			self::load_textdomain_for_locale(function_exists('determine_locale') ? determine_locale() : get_locale());
		}
		return $html;
	}

	public static function search_card_layout_options() {
		return [
			'side' => __('Photo on the left, text on the right', 'vachr-short-term-rental-reservations'),
			'side-right' => __('Text on the left, photo on the right', 'vachr-short-term-rental-reservations'),
			'stacked' => __('Photo on top, text below', 'vachr-short-term-rental-reservations'),
			'grid' => __('Grid of cards (photo on top)', 'vachr-short-term-rental-reservations'),
			'compact' => __('Compact list with a small photo', 'vachr-short-term-rental-reservations'),
		];
	}

	public static function search_label_options() {
		return [
			'text' => __('Text labels above the fields', 'vachr-short-term-rental-reservations'),
			'icons' => __('Icons next to the fields (with tooltips)', 'vachr-short-term-rental-reservations'),
		];
	}

	/** Inline SVG icon of a search form field; shown only with form_labels="icons". */
	private static function search_field_icon($name) {
		$paths = [
			'checkin' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M3 10h18M8 3v4M16 3v4M9 15h6m-2.5-2.5L15 15l-2.5 2.5"></path>',
			'checkout' => '<rect x="3" y="5" width="18" height="16" rx="2"></rect><path d="M3 10h18M8 3v4M16 3v4M15 15H9m2.5-2.5L9 15l2.5 2.5"></path>',
			'guests' => '<circle cx="9" cy="7" r="3"></circle><path d="M3 21v-2a6 6 0 0 1 12 0v2M17 5.5a3 3 0 0 1 0 5.8M18 14a4 4 0 0 1 3 3.9V21"></path>',
			'search' => '<circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path>',
			'rooms' => '<path d="M3 21V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v16M3 10h18M9 10v11"></path><path d="M14 6h3v4"></path>',
		];
		return '<span class="vstrb-search-icon" aria-hidden="true"><svg viewBox="0 0 24 24">' . $paths[$name] . '</svg></span>';
	}

	public static function search_template_options() {
		return [
			'classic' => __('Classic (global settings)', 'vachr-short-term-rental-reservations'),
			'compact' => __('Compact – inline form, small list', 'vachr-short-term-rental-reservations'),
			'full' => __('Full – all details and amenities', 'vachr-short-term-rental-reservations'),
			'modern' => __('Modern – floating search bar, card grid', 'vachr-short-term-rental-reservations'),
			'minimal' => __('Minimal – clean list without extras', 'vachr-short-term-rental-reservations'),
			'showcase' => __('Showcase – large photos, full text', 'vachr-short-term-rental-reservations'),
		];
	}

	/** Result-card presets of a search template; explicit shortcode attributes still override them. */
	public static function search_template_presets($template) {
		$presets = [
			'compact' => ['layout' => 'compact', 'description' => 'none', 'amenities' => '0', 'amenities_limit' => '0', 'link' => '0'],
			'full' => ['layout' => 'side', 'description' => 'full', 'amenities' => '1', 'amenities_limit' => '0', 'link' => '1'],
			'modern' => ['layout' => 'grid', 'description' => 'short', 'amenities' => '1', 'amenities_limit' => '4', 'link' => '0'],
			'minimal' => ['layout' => 'side', 'description' => 'none', 'amenities' => '0', 'amenities_limit' => '0', 'link' => '0'],
			'showcase' => ['layout' => 'stacked', 'description' => 'full', 'amenities' => '1', 'amenities_limit' => '0', 'link' => '1'],
		];
		return $presets[$template] ?? [];
	}

	/** Global defaults of the search result cards; shortcode attributes override them. */
	public static function search_card_defaults() {
		$saved = get_option('vstrb_search_card_settings', []);
		$saved = is_array($saved) ? $saved : [];
		$layout = sanitize_key((string) ($saved['layout'] ?? 'side'));
		$description = sanitize_key((string) ($saved['description'] ?? 'short'));
		return [
			'layout' => array_key_exists($layout, self::search_card_layout_options()) ? $layout : 'side',
			'description' => in_array($description, ['none', 'short', 'full'], true) ? $description : 'short',
			'amenities' => !empty($saved['amenities']) ? '1' : '0',
			'amenities_limit' => (string) max(0, (int) ($saved['amenities_limit'] ?? 6)),
			'link' => !array_key_exists('link', $saved) || !empty($saved['link']) ? '1' : '0',
			'select_action' => in_array((string) ($saved['select_action'] ?? ''), ['booking', 'page'], true) ? (string) $saved['select_action'] : 'detail',
		];
	}

	/** Date/guest search that lists the matching units with prices and opens the booking form for the chosen one. */
	public static function search_form($atts) {
		$atts = shortcode_atts([
			'units' => '',
			'initial_results' => '3',
			'currency' => '',
			'language' => '',
			'months' => '',
			'grid' => '',
			'design' => '',
			'layout' => '',
			'show_children' => '',
			'enable_stripe' => '',
			'enable_mollie' => '',
			'enable_paypal' => '',
			'enable_bank_transfer' => '',
			'enable_cash' => '',
			'show_gender' => '',
			'show_country' => '',
			'show_children_ages' => '',
			'consent_key' => '',
			'consent_label' => '',
			'consent_required' => '0',
			'country' => '',
			'phone_prefix' => '',
			'order' => '',
			'field_order' => '',
			'result_layout' => '',
			'show_description' => '',
			'show_amenities' => '',
			'amenities_limit' => '',
			'show_link' => '',
			'select_action' => '',
			'template' => '',
			'show_rooms' => '',
			'show_area' => '',
			'show_location' => '',
			'show_amenity_filter' => '',
			'form_labels' => '',
		], $atts, 'vstrb_search');

		self::enqueue_frontend();

		$template = sanitize_key((string) $atts['template']);
		if (!array_key_exists($template, self::search_template_options())) $template = 'classic';
		// Precedence: explicit shortcode attribute > template preset > global setting.
		$card_defaults = array_merge(self::search_card_defaults(), self::search_template_presets($template));
		$result_layout = sanitize_key((string) $atts['result_layout']);
		if (!array_key_exists($result_layout, self::search_card_layout_options())) $result_layout = $card_defaults['layout'];
		$show_description = sanitize_key((string) $atts['show_description']);
		if (!in_array($show_description, ['none', 'short', 'full'], true)) $show_description = $card_defaults['description'];
		$card_options = [
			'description' => $show_description,
			'amenities' => $atts['show_amenities'] === '' ? $card_defaults['amenities'] === '1' : self::parse_bool_shortcode_att($atts['show_amenities'], false),
			'amenitiesLimit' => $atts['amenities_limit'] === '' ? (int) $card_defaults['amenities_limit'] : max(0, (int) $atts['amenities_limit']),
			'selectAction' => in_array($atts['select_action'], ['detail', 'booking', 'page'], true) ? $atts['select_action'] : $card_defaults['select_action'],
			'link' => $atts['show_link'] === '' ? $card_defaults['link'] === '1' : self::parse_bool_shortcode_att($atts['show_link'], true),
		];

		$form_defaults = self::booking_form_defaults();
		$currency = strtoupper(sanitize_text_field((string) ($atts['currency'] !== '' ? $atts['currency'] : $form_defaults['currency'])));
		if (!preg_match('/^[A-Z]{3}$/', $currency)) $currency = $form_defaults['currency'];
		$language = sanitize_text_field((string) ($atts['language'] !== '' ? $atts['language'] : $form_defaults['language']));
		$details_language = self::normalize_locale_code($language !== '' ? $language : (function_exists('determine_locale') ? determine_locale() : get_locale()));
		$language_locale = self::resolve_wp_locale($language);
		$language_switched = false;
		if ($language_locale !== '' && function_exists('switch_to_locale')) {
			$language_switched = switch_to_locale($language_locale);
			if ($language_switched) {
				self::load_textdomain_for_locale($language_locale);
			}
		}
		$show_children = $atts['show_children'] === '' ? $form_defaults['show_children'] : self::parse_bool_shortcode_att($atts['show_children'], false);
		$form_labels = $atts['form_labels'] === 'icons' ? 'icons' : 'text';
		$show_rooms = $atts['show_rooms'] === '' ? true : self::parse_bool_shortcode_att($atts['show_rooms'], true);
		$show_area = self::parse_bool_shortcode_att($atts['show_area'], false);
		$show_location = self::parse_bool_shortcode_att($atts['show_location'], false);
		$show_amenity_filter = self::parse_bool_shortcode_att($atts['show_amenity_filter'], false);
		$units = implode(',', array_filter(array_map('intval', explode(',', (string) $atts['units']))));
		$amenity_options = $show_amenity_filter ? self::search_amenity_options($units === '' ? [] : array_map('intval', explode(',', $units)), $details_language) : [];
		$show_amenity_filter = $show_amenity_filter && $amenity_options;
		$has_more_filters = $show_area || $show_location || $show_amenity_filter;
		$initial_results = max(0, min(100, (int) $atts['initial_results']));

		// Everything except the search-only attributes configures the booking form shown after a unit is picked.
		$booking_atts = array_diff_key($atts, array_flip(['units', 'initial_results', 'result_layout', 'show_description', 'show_amenities', 'amenities_limit', 'show_link', 'select_action', 'template', 'show_rooms', 'show_area', 'show_location', 'show_amenity_filter', 'form_labels']));
		$booking_atts['show_children'] = $show_children ? '1' : '0';
		$booking_atts['currency'] = $currency;
		$booking_atts['language'] = $language;
		$booking_atts = array_filter($booking_atts, static function ($value) { return $value !== ''; });

		$design = sanitize_key((string) ($atts['design'] !== '' ? $atts['design'] : get_option('vstrb_default_form_design', 'classic')));
		if (!array_key_exists($design, self::booking_form_design_options())) $design = 'classic';
		$id = self::unique_id('vstrb-search-');
		$i18n = [
			'perStay' => __('Total for the stay', 'vachr-short-term-rental-reservations'),
			'nights' => __('nights', 'vachr-short-term-rental-reservations'),
			'guests' => __('Guests', 'vachr-short-term-rental-reservations'),
			'select' => __('Select', 'vachr-short-term-rental-reservations'),
			'none' => __('No accommodation is available for the selected dates and number of guests.', 'vachr-short-term-rental-reservations'),
			'error' => __('The search failed. Please try again.', 'vachr-short-term-rental-reservations'),
			'searching' => __('Searching…', 'vachr-short-term-rental-reservations'),
			'selectDates' => __('Select dates.', 'vachr-short-term-rental-reservations'),
			'changeSearch' => __('Back to search results', 'vachr-short-term-rental-reservations'),
			'viewDetails' => __('View apartment details', 'vachr-short-term-rental-reservations'),
			'amenities' => __('Amenities', 'vachr-short-term-rental-reservations'),
			'moreAmenities' => __('more', 'vachr-short-term-rental-reservations'),
			'bookApartment' => __('Book this apartment', 'vachr-short-term-rental-reservations'),
			'capacity' => __('Guests', 'vachr-short-term-rental-reservations'),
			'moreFilters' => __('More filters', 'vachr-short-term-rental-reservations'),
			'unitFacts' => self::unit_detail_labels($details_language),
		];

		ob_start();
		?>
		<div class="vstrb vstrb-search vstrb-search-template-<?php echo esc_attr($template); ?> vstrb-search-labels-<?php echo esc_attr($form_labels); ?> vstrb-search-layout-<?php echo esc_attr($result_layout); ?> vstrb-design-<?php echo esc_attr($design); ?>" data-card-options="<?php echo esc_attr(wp_json_encode($card_options)); ?>" data-currency="<?php echo esc_attr($currency); ?>" data-language="<?php echo esc_attr($language); ?>" data-units="<?php echo esc_attr($units); ?>" data-initial-results="<?php echo esc_attr($initial_results); ?>" data-booking-attributes="<?php echo esc_attr(wp_json_encode($booking_atts)); ?>" data-search-i18n="<?php echo esc_attr(wp_json_encode($i18n)); ?>">
			<form class="vstrb-search-form" novalidate>
					<div class="vstrb-row vstrb-search-row">
						<div class="vstrb-field vstrb-search-field-date"<?php echo $form_labels === 'icons' ? ' title="' . esc_attr__('Check-in', 'vachr-short-term-rental-reservations') . '"' : ''; ?>>
							<label for="<?php echo esc_attr($id . 'from'); ?>"><?php echo self::search_field_icon('checkin'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="vstrb-search-label-text"><?php esc_html_e('Check-in', 'vachr-short-term-rental-reservations'); ?></span></label>
							<input id="<?php echo esc_attr($id . 'from'); ?>" type="date" class="vstrb-search-from" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" required />
						</div>
						<div class="vstrb-field vstrb-search-field-date"<?php echo $form_labels === 'icons' ? ' title="' . esc_attr__('Check-out', 'vachr-short-term-rental-reservations') . '"' : ''; ?>>
							<label for="<?php echo esc_attr($id . 'to'); ?>"><?php echo self::search_field_icon('checkout'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="vstrb-search-label-text"><?php esc_html_e('Check-out', 'vachr-short-term-rental-reservations'); ?></span></label>
							<input id="<?php echo esc_attr($id . 'to'); ?>" type="date" class="vstrb-search-to" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" required />
						</div>
						<div class="vstrb-field vstrb-search-field-small"<?php echo $form_labels === 'icons' ? ' title="' . esc_attr__('Guests', 'vachr-short-term-rental-reservations') . '"' : ''; ?>>
							<label for="<?php echo esc_attr($id . 'adults'); ?>"><?php echo self::search_field_icon('guests'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="vstrb-search-label-text"><?php esc_html_e('Guests', 'vachr-short-term-rental-reservations'); ?></span></label>
							<input id="<?php echo esc_attr($id . 'adults'); ?>" type="number" class="vstrb-search-adults" min="1" value="2" />
						</div>
						<?php if ($show_rooms): ?>
						<div class="vstrb-field vstrb-search-field-small"<?php echo $form_labels === 'icons' ? ' title="' . esc_attr__('Rooms', 'vachr-short-term-rental-reservations') . '"' : ''; ?>>
							<label for="<?php echo esc_attr($id . 'rooms'); ?>"><?php echo self::search_field_icon('rooms'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="vstrb-search-label-text"><?php esc_html_e('Rooms', 'vachr-short-term-rental-reservations'); ?></span></label>
							<select id="<?php echo esc_attr($id . 'rooms'); ?>" class="vstrb-search-rooms">
								<option value="0"><?php esc_html_e('Any', 'vachr-short-term-rental-reservations'); ?></option>
								<?php for ($room_count = 1; $room_count <= 6; $room_count++): ?>
								<option value="<?php echo esc_attr($room_count); ?>"><?php echo esc_html($room_count . '+'); ?></option>
								<?php endfor; ?>
							</select>
						</div>
						<?php endif; ?>
						<div class="vstrb-field vstrb-search-field-submit">
							<label aria-hidden="true">&nbsp;</label>
							<button type="submit" class="vstrb-btn vstrb-btn-primary vstrb-search-submit"<?php echo $form_labels === 'icons' ? ' title="' . esc_attr__('Search', 'vachr-short-term-rental-reservations') . '"' : ''; ?>><?php echo self::search_field_icon('search'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span class="vstrb-search-label-text vstrb-search-submit-text"><?php esc_html_e('Search', 'vachr-short-term-rental-reservations'); ?></span></button>
						</div>
					</div>
					<?php if ($has_more_filters): ?>
					<div class="vstrb-search-more" hidden>
						<?php if ($show_area): ?>
						<div class="vstrb-field vstrb-search-field-small">
							<label for="<?php echo esc_attr($id . 'area'); ?>"><span class="vstrb-search-label-text"><?php esc_html_e('Min. area (m²)', 'vachr-short-term-rental-reservations'); ?></span></label>
							<input id="<?php echo esc_attr($id . 'area'); ?>" type="number" class="vstrb-search-area" min="0" step="1" placeholder="0" />
						</div>
						<?php endif; ?>
						<?php if ($show_location): ?>
						<div class="vstrb-field vstrb-search-field-location">
							<label for="<?php echo esc_attr($id . 'location'); ?>"><span class="vstrb-search-label-text"><?php esc_html_e('Address / city', 'vachr-short-term-rental-reservations'); ?></span></label>
							<input id="<?php echo esc_attr($id . 'location'); ?>" type="text" class="vstrb-search-location" maxlength="120" />
						</div>
						<?php endif; ?>
						<?php if ($show_amenity_filter): ?>
						<fieldset class="vstrb-field vstrb-search-field-amenities">
							<legend><span class="vstrb-search-label-text"><?php esc_html_e('Amenities', 'vachr-short-term-rental-reservations'); ?></span></legend>
							<?php foreach ($amenity_options as $amenity_id => $amenity_name): ?>
							<label class="vstrb-search-amenity-option"><input type="checkbox" class="vstrb-search-amenity" value="<?php echo esc_attr($amenity_id); ?>"> <?php echo esc_html($amenity_name); ?></label>
							<?php endforeach; ?>
						</fieldset>
						<?php endif; ?>
					</div>
					<button type="button" class="vstrb-search-more-toggle" aria-expanded="false"><?php esc_html_e('More filters', 'vachr-short-term-rental-reservations'); ?></button>
					<?php endif; ?>
					<span class="vstrb-msg vstrb-search-msg" role="status" aria-live="polite"></span>
				</form>
			<div class="vstrb-search-results" aria-live="polite"></div>
			<div class="vstrb-search-booking" hidden></div>
		</div>
		<?php
		$html = ob_get_clean();
		if ($language_switched) {
			restore_current_locale();
			self::load_textdomain_for_locale(function_exists('determine_locale') ? determine_locale() : get_locale());
		}
		return $html;
	}

	/** Registers machine-readable availability discovery for this page; renders nothing. */
	public static function ai_availability($atts) {
		return '';
	}

	/** Converts portable [link url="…"]text[/link] markup in consent labels. */
	public static function format_consent_label($label) {
		$escaped = esc_html((string) $label);
		return preg_replace_callback('/\[link\s+url=(?:&quot;([^&]+)&quot;|&#039;([^&]+)&#039;)\]([^\[]*)\[\/link\]/i', function ($matches) {
			$url = esc_url($matches[1] !== '' ? $matches[1] : $matches[2]);
			return $url !== '' ? '<a href="' . $url . '" target="_blank" rel="noopener">' . $matches[3] . '</a>' : $matches[3];
		}, $escaped);
	}

	public static function availability_calendar($atts) {
		$atts = shortcode_atts(['unit'=>'0', 'months'=>'1', 'grid'=>NULL, 'currency'=>'EUR', 'language'=>'', 'design'=>''], $atts, 'vstrb_availability_calendar');
		$unit_id = (int)$atts['unit'];
		if (!$unit_id) return '<div class="vstrb-error">' . __('Unit missing.', 'vachr-short-term-rental-reservations') . '</div>';

		if (get_post_meta($unit_id, '_vstrb_is_paused', true)) {
			return '<div class="vstrb-error">' . __('Temporarily unavailable.', 'vachr-short-term-rental-reservations') . '</div>';
		}

		self::enqueue_frontend();

		$language = sanitize_text_field($atts['language']);
		$language_locale = self::resolve_wp_locale($language);
		$language_switched = false;
		if ($language_locale !== '' && function_exists('switch_to_locale')) {
			$language_switched = switch_to_locale($language_locale);
			if ($language_switched) {
				self::load_textdomain_for_locale($language_locale);
			}
		}

		$design = sanitize_key((string) $atts['design']);
		if ($design === '') {
			$design = sanitize_key((string) get_option('vstrb_default_form_design', 'classic'));
		}
		if (!array_key_exists($design, self::booking_form_design_options())) {
			$design = 'classic';
		}
		$html  = '<div class="vstrb vstrb-design-' . esc_attr($design) . '">';
		$html .= self::render_calendar($unit_id, false, $atts['months'], $atts['grid'], $atts['currency'], $language);
		$html .= '<div style="text-align: right; font-size: 12px; color: #999999FF; margin-top: 8px; opacity: 0.8;">';
		$html .= '<a href="https://vachr.cz/short-term-rental-booking-plugin-wordpress/?utm_source=website&utm_medium=referral&utm_campaign=booking_form" target="_blank" rel="noopener" style="color: inherit; text-decoration: none;">' . esc_html__('Vachr Short-Term Rental Reservations', 'vachr-short-term-rental-reservations') . '</a>';
		$html .= '</div></div>';
		if ($language_switched) {
			restore_current_locale();
			self::load_textdomain_for_locale(function_exists('determine_locale') ? determine_locale() : get_locale());
		}
		return $html;
	}

	private static function get_i18n_data() {
		return [
			'selectDates' => esc_html__('Select dates', 'vachr-short-term-rental-reservations'),
			'loading' => esc_html__('Loading...', 'vachr-short-term-rental-reservations'),
			'errorLoadingCalendar' => esc_html__('The calendar could not be loaded. Please try again.', 'vachr-short-term-rental-reservations'),
			'occupied' => esc_html__('Occupied', 'vachr-short-term-rental-reservations'),
			'closed' => esc_html__('Closed', 'vachr-short-term-rental-reservations'),
			...VSTRB_CPT::get_service_pricing_types(),
			'free' => esc_html__('Available', 'vachr-short-term-rental-reservations'),
			'freeSvc' => esc_html__('free (service)', 'vachr-short-term-rental-reservations'),
			'nights' => esc_html__('nights', 'vachr-short-term-rental-reservations'),
			'week' => esc_html__('week', 'vachr-short-term-rental-reservations'),
			'changeoverInvalid' => esc_html__('Please select the configured change-over day for arrival.', 'vachr-short-term-rental-reservations'),
			'wholeWeeksInvalid' => esc_html__('Select a whole-week stay within the configured week limits.', 'vachr-short-term-rental-reservations'),
			'total' => esc_html__('Total', 'vachr-short-term-rental-reservations'),
			'success' => esc_html__('Booking sent successfully!', 'vachr-short-term-rental-reservations'),
			'error' => esc_html__('Error sending booking.', 'vachr-short-term-rental-reservations'),
			'noServices' => esc_html__('No optional services.', 'vachr-short-term-rental-reservations'),
			'errorLoadingServices' => esc_html__('Error loading services.', 'vachr-short-term-rental-reservations'),
			'missingContact' => esc_html__('Fill in all required fields (indicated by *).', 'vachr-short-term-rental-reservations'),
			'requiredConsent' => esc_html__('Please accept all required consents.', 'vachr-short-term-rental-reservations'),
			'missingBilling' => esc_html__('Fill in billing details for selected payment method.', 'vachr-short-term-rental-reservations'),
			'invalidCountry' => esc_html__('Select a valid country.', 'vachr-short-term-rental-reservations'),
			'searchCountry' => esc_html__('Search country...', 'vachr-short-term-rental-reservations'),
			'paymentRedirecting' => esc_html__('Redirecting to payment gateway...', 'vachr-short-term-rental-reservations'),
			'paymentInstructionsTitle' => esc_html__('Payment instructions', 'vachr-short-term-rental-reservations'),
			'paymentInstructionsMissing' => esc_html__('Booking was created, but bank transfer instructions are not configured. Please contact us.', 'vachr-short-term-rental-reservations'),
			'paymentLinkFailed' => esc_html__('Booking was created, but the card payment link could not be created. Please contact us.', 'vachr-short-term-rental-reservations'),
			'paymentSuccessReturn' => esc_html__('Payment has been successfully completed. Thank you!', 'vachr-short-term-rental-reservations'),
			'paymentFailedReturn' => esc_html__('There was a problem with payment confirmation. Please try again or contact us.', 'vachr-short-term-rental-reservations'),
			'checkout' => esc_html__('Check-out', 'vachr-short-term-rental-reservations'),
			'transition' => esc_html__('Transition', 'vachr-short-term-rental-reservations'),
			/* translators: %1$d: minimum number of nights. */
			'minStay' => str_replace('%1$d', '%d', esc_html__('Minimum stay is %1$d nights.', 'vachr-short-term-rental-reservations')),
			/* translators: %1$d: maximum number of nights. */
			'maxStay' => str_replace('%1$d', '%d', esc_html__('Maximum stay is %1$d nights.', 'vachr-short-term-rental-reservations')),
			/* translators: %1$d: maximum number of guests. */
			'maxGuests' => str_replace('%1$d', '%d', esc_html__('Maximum number of guests is %1$d.', 'vachr-short-term-rental-reservations')),
			'childAge' => esc_html__('Child age', 'vachr-short-term-rental-reservations'),
			'childAgeRequired' => esc_html__('Enter the age of every child (0–17).', 'vachr-short-term-rental-reservations'),
			'childAgeQuoteRequired' => esc_html__("Please enter each child's age to calculate your total.", 'vachr-short-term-rental-reservations'),
			'captchaError' => esc_html__('Please answer the security question correctly.', 'vachr-short-term-rental-reservations'),
			'robotError' => esc_html__('Robots are not allowed!', 'vachr-short-term-rental-reservations'),
			'mon' => esc_html__('Mo', 'vachr-short-term-rental-reservations'),
			'tue' => esc_html__('Tu', 'vachr-short-term-rental-reservations'),
			'wed' => esc_html__('We', 'vachr-short-term-rental-reservations'),
			'thu' => esc_html__('Th', 'vachr-short-term-rental-reservations'),
			'fri' => esc_html__('Fr', 'vachr-short-term-rental-reservations'),
			'sat' => esc_html__('Sa', 'vachr-short-term-rental-reservations'),
			'sun' => esc_html__('Su', 'vachr-short-term-rental-reservations'),
			'discount' => esc_html__('Discount', 'vachr-short-term-rental-reservations'),
			'discountCodeInvalid' => esc_html__('The discount code is invalid.', 'vachr-short-term-rental-reservations'),
			'discountCodeExpired' => esc_html__('The discount code is not currently valid.', 'vachr-short-term-rental-reservations'),
			'discountCodeStayNotEligible' => esc_html__('This discount code does not apply to the selected stay dates or length.', 'vachr-short-term-rental-reservations'),
			'discountCodeApplied' => esc_html__('Discount code applied.', 'vachr-short-term-rental-reservations'),
			'surcharge' => esc_html__('Surcharge', 'vachr-short-term-rental-reservations'),
			'priceModes' => [
				'per_unit_night'   => esc_html__('per unit / night', 'vachr-short-term-rental-reservations'),
				'per_person_night' => esc_html__('per person / night', 'vachr-short-term-rental-reservations'),
				'per_stay'         => esc_html__('per stay', 'vachr-short-term-rental-reservations'),
				'per_person'       => esc_html__('per person', 'vachr-short-term-rental-reservations'),
			],
			'priceFrom' => [
				/* translators: %s: formatted price. */
				'per_unit_night'   => esc_html__('from %s / night', 'vachr-short-term-rental-reservations'),
				/* translators: %s: formatted price. */
				'per_person_night' => esc_html__('from %s / night', 'vachr-short-term-rental-reservations'),
				/* translators: %s: formatted price. */
				'per_stay'         => esc_html__('from %s / stay', 'vachr-short-term-rental-reservations'),
				/* translators: %s: formatted price. */
				/* translators: %s: formatted price. */
				'per_person'       => esc_html__('from %s / person', 'vachr-short-term-rental-reservations'),
			],
			'paymentCard' => esc_html__('Payment card (Stripe)', 'vachr-short-term-rental-reservations'),
			'paymentCardMollie' => esc_html__('Payment card (Mollie)', 'vachr-short-term-rental-reservations'),
			'paymentBank' => esc_html__('Bank transfer', 'vachr-short-term-rental-reservations'),
			'paymentCash' => esc_html__('Cash', 'vachr-short-term-rental-reservations'),
			'guest' => esc_html__('Guest', 'vachr-short-term-rental-reservations'),
			'addBilling' => esc_html__('Add Billing Details', 'vachr-short-term-rental-reservations'),
			'removeBilling' => esc_html__('Remove Billing Details', 'vachr-short-term-rental-reservations'),
			'photosRequired' => esc_html__('Please upload at least one photo.', 'vachr-short-term-rental-reservations'),
			'invalidDateRange' => esc_html__('Check-out must be after check-in.', 'vachr-short-term-rental-reservations'),
			'submitError' => esc_html__('An error occurred. Please try again.', 'vachr-short-term-rental-reservations'),
			'photoWarningIntro' => esc_html__('Some documents could not be uploaded, please send them to us separately:', 'vachr-short-term-rental-reservations'),
			'photoTooLarge' => esc_html__('the file is too large and could not be shrunk enough', 'vachr-short-term-rental-reservations'),
			'photoRejected' => esc_html__('unsupported file type', 'vachr-short-term-rental-reservations'),
			'photoUploadFailed' => esc_html__('the upload failed', 'vachr-short-term-rental-reservations'),
			/* translators: 1: number of photos uploaded so far, 2: total number of photos. */
			'uploadingPhotos' => esc_html__('Uploading documents, please keep this page open... (%1$d/%2$d)', 'vachr-short-term-rental-reservations'),
		];
	}

	// Per-file cap: the lower of the plugin's own limit and this server's
	// upload_max_filesize. The browser compresses each document photo down to
	// (at most) this before upload, since a host-level PHP limit rejects the
	// request before the plugin's server-side resize code ever runs.
	private static function guest_photo_max_bytes() {
		$limit = class_exists('VSTRB_Admin') ? VSTRB_Admin::PHOTO_MAX_BYTES : 1 * 1024 * 1024;
		$ini_value = ini_get('upload_max_filesize');
		if ($ini_value !== false && $ini_value !== '') {
			$bytes = wp_convert_hr_to_bytes($ini_value);
			if ($bytes > 0) $limit = min($limit, $bytes);
		}
		// Leave headroom for multipart overhead around the file itself.
		return max(128 * 1024, (int) floor($limit * 0.9));
	}

	public static function get_localization_data() {
		return [
			'restUrl' => esc_url_raw(rest_url('vstrb/v1')),
			'locale'  => substr(get_locale(), 0, 2),
			'i18n' => self::get_i18n_data(),
			'photoMaxBytes' => self::guest_photo_max_bytes(),
		];
	}
	private static function render_guest_block($unit_id, $index, $prefill = []) {
		$uid = esc_attr($unit_id);
		$i   = (int) $index;
		$fn  = esc_attr($prefill['first_name'] ?? '');
		$ln  = esc_attr($prefill['last_name'] ?? '');
		$photo_mode = class_exists('VSTRB_Admin') ? VSTRB_Admin::guest_registration_photo_mode() : 'optional';
		ob_start();
		?>
		<div class="vstrb-guest-block">
			<div class="vstrb-guest-header">
				<strong class="vstrb-guest-num"></strong>
				<button type="button" class="vstrb-btn vstrb-remove-guest"><?php esc_html_e('Remove', 'vachr-short-term-rental-reservations'); ?></button>
			</div>
			<div class="vstrb-row vstrb-row-half">
				<div class="vstrb-field">
					<label><?php esc_html_e('First Name', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="text" data-field="first_name" value="<?php echo esc_attr($fn); ?>" required>
				</div>
				<div class="vstrb-field">
					<label><?php esc_html_e('Last Name', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="text" data-field="last_name" value="<?php echo esc_attr($ln); ?>" required>
				</div>
			</div>
			<div class="vstrb-row vstrb-row-half vstrb-guest-personal-row">
				<div class="vstrb-field vstrb-date-of-birth-field">
					<label><?php esc_html_e('Date of Birth', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="date" data-field="date_of_birth" required>
				</div>
				<div class="vstrb-field vstrb-country-field">
					<label><?php esc_html_e('Nationality', 'vachr-short-term-rental-reservations'); ?> *</label>
					<select data-field="nationality" class="vstrb-country" autocomplete="country" required>
						<option value=""><?php esc_html_e('Select country', 'vachr-short-term-rental-reservations'); ?></option>
						<?php foreach (VSTRB_Countries::all() as $country_code => $country_name): ?>
						<option value="<?php echo esc_attr($country_code); ?>"><?php echo esc_html($country_name . ' (' . $country_code . ')'); ?></option>
					<?php endforeach; ?>
					</select>
				</div>
				<div class="vstrb-field" style="max-width:calc(50% - 8px)">
					<label><?php esc_html_e('Postal code', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="text" data-field="postal_code" autocomplete="postal-code" required>
				</div>
			</div>
			<div class="vstrb-row vstrb-row-half">
				<div class="vstrb-field">
					<label><?php esc_html_e('Street', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="text" data-field="street" required>
				</div>
				<div class="vstrb-field">
					<label><?php esc_html_e('City', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="text" data-field="city" required>
				</div>
			</div>
			<div class="vstrb-row">
				<div class="vstrb-field vstrb-country-field" style="max-width:calc(50% - 8px)">
					<label><?php esc_html_e('Country', 'vachr-short-term-rental-reservations'); ?> *</label>
					<select data-field="state" class="vstrb-country" autocomplete="country" required>
						<option value=""><?php esc_html_e('Select country', 'vachr-short-term-rental-reservations'); ?></option>
						<?php foreach (VSTRB_Countries::all() as $country_code => $country_name): ?>
						<option value="<?php echo esc_attr($country_code); ?>"><?php echo esc_html($country_name . ' (' . $country_code . ')'); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<div class="vstrb-row vstrb-row-half">
				<div class="vstrb-field">
					<label><?php esc_html_e('Document Type', 'vachr-short-term-rental-reservations'); ?> *</label>
					<select data-field="document_type" required>
                        <option value=""><?php esc_html_e('- select -', 'vachr-short-term-rental-reservations'); ?></option>
						<option value="passport"><?php esc_html_e('Passport', 'vachr-short-term-rental-reservations'); ?></option>
						<option value="id_card"><?php esc_html_e('ID Card', 'vachr-short-term-rental-reservations'); ?></option>
						<option value="driving_license"><?php esc_html_e('Driving License', 'vachr-short-term-rental-reservations'); ?></option>
						<option value="other"><?php esc_html_e('Other', 'vachr-short-term-rental-reservations'); ?></option>
					</select>
				</div>
				<div class="vstrb-field">
					<label><?php esc_html_e('Document Number', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="text" data-field="document_number" required>
				</div>
			</div>
			<?php if ($photo_mode !== 'disabled'): ?>
			<div class="vstrb-row">
				<label><?php esc_html_e('Document photo', 'vachr-short-term-rental-reservations'); ?><?php echo $photo_mode === 'required' ? ' *' : ''; ?></label>
				<input type="file" name="guest_photos[<?php echo esc_attr(max(0, $i - 1)); ?>][]" data-photo-input accept="image/jpeg,image/png,image/webp" multiple<?php echo $photo_mode === 'required' ? ' required' : ''; ?>>
				<small><?php esc_html_e('JPG, PNG or WebP, maximum 1 MB per file.', 'vachr-short-term-rental-reservations'); ?></small>
			</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function guest_registration_form($atts) {
		$atts = shortcode_atts([
			'unit' => 0,
			'title' => '',
			'language' => '',
			'booking_id' => 0,
			'booking_token' => '',
			'guest_count' => 1,
			'param' => 'accommodation',
			'name' => '',
			'match' => 'exact',
			'fallback' => '',
		], $atts, 'vstrb_guest_registration');
		$unit_id = (int) $atts['unit'];
		if ($unit_id <= 0) {
			$name = (string) $atts['name'];
			if ($name === '') {
				$name = self::get_text_query_param((string) $atts['param']);
			}
			$match = strtolower(sanitize_key((string) $atts['match'])) === 'contains' ? 'contains' : 'exact';
			$unit_id = self::find_unit_by_public_name($name, $match);
		}

		if (!$unit_id || !VSTRB_DB::unit_exists($unit_id)) {
			$fallback = (string) $atts['fallback'];
			return $fallback !== '' ? '<p>' . esc_html($fallback) . '</p>' : '<p>' . esc_html__('Invalid or missing apartment.', 'vachr-short-term-rental-reservations') . '</p>';
		}
		$portal_booking_id = absint($atts['booking_id']);
		$portal_token = strtolower(sanitize_text_field((string) $atts['booking_token']));
		$portal_booking = $portal_booking_id > 0
			? VSTRB_Guest_Portal::get_booking_for_portal_token($portal_booking_id, $portal_token)
			: null;
		if ($portal_booking && ((int) $portal_booking->unit_id !== $unit_id || !in_array((string) $portal_booking->status, ['pending', 'confirmed'], true))) {
			$portal_booking = null;
		}

		$locale = sanitize_text_field($atts['language']);
		if ($locale) {
			switch_to_locale($locale);
		}

		self::enqueue_frontend();
		$unit_title  = !empty($atts['title']) ? $atts['title'] : get_the_title($unit_id);
		$rest_url    = esc_url(rest_url('vstrb/v1/guest-register'));
		$photo_mode  = class_exists('VSTRB_Admin') ? VSTRB_Admin::guest_registration_photo_mode() : 'optional';

        // Read GET params (prefill) - nonce not required, these are read-only pre-fill values only.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$allowed_sources = ['booking_com', 'airbnb', 'vrbo', 'expedia', 'direct', 'other'];
		$p_date_from  = $portal_booking ? (string) $portal_booking->date_from : sanitize_text_field(wp_unslash($_GET['date_from'] ?? ''));
		$p_date_to    = $portal_booking ? (string) $portal_booking->date_to : sanitize_text_field(wp_unslash($_GET['date_to'] ?? ''));
		$p_first_name = $portal_booking ? (string) $portal_booking->customer_name : sanitize_text_field(wp_unslash($_GET['first_name'] ?? ''));
		$p_last_name  = $portal_booking ? (string) $portal_booking->customer_lastname : sanitize_text_field(wp_unslash($_GET['last_name'] ?? ''));
		$p_source_raw = sanitize_text_field(wp_unslash($_GET['source'] ?? ''));
		$p_source     = in_array($p_source_raw, $allowed_sources, true) ? $p_source_raw : '';
		$p_booking_ref = sanitize_text_field(wp_unslash($_GET['booking_ref'] ?? ''));
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$guest_block = self::render_guest_block($unit_id, 1, [
			'first_name' => $p_first_name,
			'last_name'  => $p_last_name,
		]);
		$initial_guest_count = $portal_booking ? max(1, min(100, absint($atts['guest_count']) ?: (int) $portal_booking->guests)) : 1;
		$guest_blocks_html = $guest_block;
		for ($guest_index = 2; $guest_index <= $initial_guest_count; $guest_index++) {
			$guest_blocks_html .= self::render_guest_block($unit_id, $guest_index);
		}

		$sources = [
			'booking_com' => 'Booking.com',
			'airbnb'      => 'Airbnb',
			'vrbo'        => 'VRBO / HomeAway',
			'expedia'     => 'Expedia',
			'direct'      => __('Direct booking', 'vachr-short-term-rental-reservations'),
			'other'       => __('Other', 'vachr-short-term-rental-reservations'),
		];

		ob_start();
		?>
		<div class="vstrb">
			<form id="vstrb-guest-reg-form-<?php echo esc_attr($unit_id); ?>" class="vstrb-guest-reg-form" novalidate>
				<input type="hidden" name="unit_id" value="<?php echo esc_attr($unit_id); ?>">
				<?php if ($portal_booking): ?><input type="hidden" name="booking_id" value="<?php echo (int) $portal_booking_id; ?>"><input type="hidden" name="booking_token" value="<?php echo esc_attr($portal_token); ?>"><?php endif; ?>

				<h3><?php echo esc_html($unit_title); ?></h3>

				<!-- Shared: term + email -->
				<div class="vstrb-row">
					<label><?php esc_html_e('Email', 'vachr-short-term-rental-reservations'); ?> *</label>
					<input type="email" name="email" value="<?php echo $portal_booking ? esc_attr((string) $portal_booking->customer_email) : ''; ?>" required<?php echo $portal_booking ? ' readonly' : ''; ?>>
				</div>
				<div class="vstrb-row vstrb-row-half">
					<div class="vstrb-field">
						<label><?php esc_html_e('Check-in Date', 'vachr-short-term-rental-reservations'); ?> *</label>
						<input type="date" name="date_from" value="<?php echo esc_attr($p_date_from); ?>" required<?php echo $portal_booking ? ' readonly' : ''; ?>>
					</div>
					<div class="vstrb-field">
						<label><?php esc_html_e('Check-out Date', 'vachr-short-term-rental-reservations'); ?> *</label>
						<input type="date" name="date_to" value="<?php echo esc_attr($p_date_to); ?>" required<?php echo $portal_booking ? ' readonly' : ''; ?>>
					</div>
				</div>
                <!-- Booking source + booking reference -->
				<div class="vstrb-row vstrb-row-half">
					<div class="vstrb-field">
						<label><?php esc_html_e('Booking Source', 'vachr-short-term-rental-reservations'); ?></label>
						<select name="source">
                            <option value=""><?php esc_html_e('- select -', 'vachr-short-term-rental-reservations'); ?></option>
							<?php foreach ($sources as $val => $label): ?>
								<option value="<?php echo esc_attr($val); ?>" <?php selected($p_source, $val); ?>><?php echo esc_html($label); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="vstrb-field">
						<label><?php esc_html_e('Booking Reference', 'vachr-short-term-rental-reservations'); ?></label>
						<input type="text" name="booking_reference" value="<?php echo esc_attr($p_booking_ref); ?>">
					</div>
				</div>

				<div class="vstrb-row">
					<button type="button" class="vstrb-btn vstrb-add-billing">+ <?php esc_html_e('Add Billing Details', 'vachr-short-term-rental-reservations'); ?></button>
				</div>
				<div class="vstrb-billing-box" style="display:none">
					<?php echo wp_kses(self::render_billing_fields('billing_'), self::get_allowed_markup()); ?>
				</div>

				<hr class="vstrb-gr-divider">

                <!-- Guest list -->
				<div class="vstrb-guests-list">
					<?php echo wp_kses($guest_blocks_html, self::get_allowed_markup()); ?>
				</div>

				<div class="vstrb-row">
					<button type="button" class="vstrb-btn vstrb-add-guest">+ <?php esc_html_e('Add Guest', 'vachr-short-term-rental-reservations'); ?></button>
				</div>

				<hr class="vstrb-gr-divider">

				<!-- Honeypot -->
				<div style="display:none"><input type="text" name="hp" value="" tabindex="-1" autocomplete="off"></div>

				<?php $captcha = self::generate_captcha(); ?>
				<div class="vstrb-row vstrb-captcha-row" data-captcha-token="<?php echo esc_attr($captcha['token']); ?>">
					<label><?php echo esc_html($captcha['question']); ?> *</label>
					<input type="text" name="captcha" autocomplete="off" placeholder="?" required>
				</div>

				<div class="vstrb-notice vstrb-guest-reg-notice" style="display:none"></div>

				<div class="vstrb-row">
					<button type="submit" class="vstrb-btn vstrb-btn-primary"><?php esc_html_e('Submit Form', 'vachr-short-term-rental-reservations'); ?></button>
				</div>
			</form>
		<div id="vstrb-guest-reg-thanks-<?php echo esc_attr($unit_id); ?>" class="vstrb-thanks" style="display:none; text-align:center; padding: 40px 20px;">
			<h3 style="color: #2c3e50;"><?php esc_html_e('Thank You!', 'vachr-short-term-rental-reservations'); ?></h3>
			<p style="font-size: 1.1em; color: #7f8c8d;"><?php esc_html_e('Your registration has been submitted successfully. We look forward to your stay!', 'vachr-short-term-rental-reservations'); ?></p>
            <div style="font-size: 3em; margin-top: 20px;">&#10003;</div>
			<div class="vstrb-notice vstrb-photo-upload-notice" style="display:none; text-align:left; margin-top:20px;"></div>
			<div class="vstrb-ubyport-confirmation" style="display:none; margin-top:20px;"><a class="vstrb-btn vstrb-btn-primary" href="#" target="_blank" rel="noopener"><?php esc_html_e('Confirm this reservation in UbyPort', 'vachr-short-term-rental-reservations'); ?></a></div>
		</div>
		<div style="text-align: right; font-size: 12px; color: #999999FF; margin-top: 20px; opacity: 0.8;">
			<a href="https://vachr.cz/short-term-rental-booking-plugin-wordpress/?utm_source=website&utm_medium=referral&utm_campaign=booking_form" target="_blank" rel="noopener" style="color: inherit; text-decoration: none;"><?php esc_html_e('Vachr Short-Term Rental Reservations', 'vachr-short-term-rental-reservations'); ?></a>
		</div>
		</div>
		<?php
		$output = ob_get_clean();
		ob_start();
		?>
		(function(){
			function initGuestRegistrationForm() {
			var form = document.getElementById('vstrb-guest-reg-form-<?php echo esc_js($unit_id); ?>');
			if (!form || form.dataset.vstrbGuestRegistrationInitialized === '1') return;
			form.dataset.vstrbGuestRegistrationInitialized = '1';
			var thanks = document.getElementById('vstrb-guest-reg-thanks-<?php echo esc_js($unit_id); ?>');
			var ubyportConfirmation = thanks ? thanks.querySelector('.vstrb-ubyport-confirmation') : null;

			var list    = form.querySelector('.vstrb-guests-list');
			var tplHtml = <?php echo wp_json_encode($guest_block); ?>;
			var labelGuest = <?php echo wp_json_encode(__('Guest', 'vachr-short-term-rental-reservations')); ?>;
			var addBillingBtn = form.querySelector('.vstrb-add-billing');
			var billingBox = form.querySelector('.vstrb-billing-box');
			var addBillingLabel = <?php echo wp_json_encode('+ ' . __('Add Billing Details', 'vachr-short-term-rental-reservations')); ?>;
			var removeBillingLabel = <?php echo wp_json_encode(__('Remove Billing Details', 'vachr-short-term-rental-reservations')); ?>;

			function updateNumbers() {
				var blocks = list.querySelectorAll('.vstrb-guest-block');
				blocks.forEach(function(block, i) {
					block.querySelector('.vstrb-guest-num').textContent = labelGuest + ' ' + (i + 1);
					var photoInput = block.querySelector('[data-photo-input], input[type="file"][name^="guest_photos"]');
					if (photoInput) photoInput.name = 'guest_photos[' + i + '][]';
					var rm = block.querySelector('.vstrb-remove-guest');
					if (rm) rm.style.display = blocks.length > 1 ? '' : 'none';
				});
			}

			function bindRemove(block) {
				var rm = block.querySelector('.vstrb-remove-guest');
				if (rm) rm.addEventListener('click', function() {
					block.remove();
					updateNumbers();
				});
			}

			bindRemove(list.querySelector('.vstrb-guest-block'));
			updateNumbers();

			if (addBillingBtn && billingBox) {
				addBillingBtn.addEventListener('click', function() {
					var isOpen = billingBox.style.display !== 'none';
					billingBox.style.display = isOpen ? 'none' : 'block';
					addBillingBtn.textContent = isOpen ? addBillingLabel : removeBillingLabel;
				});
			}

			var addGuestBtn = form.querySelector('.vstrb-add-guest');
			if (addGuestBtn) addGuestBtn.addEventListener('click', function() {
				var div = document.createElement('div');
				div.innerHTML = tplHtml;
				var block = div.firstElementChild;
				bindRemove(block);
				list.appendChild(block);
				if (window.VSTRBFrontend?.initCountrySelect) window.VSTRBFrontend.initCountrySelect(block);
				updateNumbers();
				block.querySelector('input').focus();
			});

			function collectGuests() {
				var guests = [];
				list.querySelectorAll('.vstrb-guest-block').forEach(function(block) {
					guests.push({
						first_name:      block.querySelector('[data-field="first_name"]').value.trim(),
						last_name:       block.querySelector('[data-field="last_name"]').value.trim(),
						date_of_birth:   block.querySelector('[data-field="date_of_birth"]').value,
						nationality:     block.querySelector('[data-field="nationality"]').value.trim(),
						street:          block.querySelector('[data-field="street"]').value.trim(),
						city:            block.querySelector('[data-field="city"]').value.trim(),
						state:           block.querySelector('[data-field="state"]').value.trim(),
						postal_code:    block.querySelector('[data-field="postal_code"]').value.trim(),
						document_type:   block.querySelector('[data-field="document_type"]').value,
						document_number: block.querySelector('[data-field="document_number"]').value.trim(),
					});
				});
				return guests;
			}

			form.addEventListener('submit', function(e) {
				e.preventDefault();
				if (!form.checkValidity()) {
					form.reportValidity();
					return;
				}
				var notice = form.querySelector('.vstrb-guest-reg-notice');
				var btn    = form.querySelector('button[type=submit]');
				btn.disabled = true;
				notice.style.display = 'none';

				var captchaRow = form.querySelector('.vstrb-captcha-row');
				var payload = {
					unit_id:           parseInt(form.querySelector('[name="unit_id"]').value, 10),
					booking_id:        form.querySelector('[name="booking_id"]') ? parseInt(form.querySelector('[name="booking_id"]').value, 10) : 0,
					booking_token:     form.querySelector('[name="booking_token"]') ? form.querySelector('[name="booking_token"]').value : '',
					date_from:         form.querySelector('[name="date_from"]').value,
					date_to:           form.querySelector('[name="date_to"]').value,
					email:             form.querySelector('[name="email"]').value.trim(),
					hp:                form.querySelector('[name="hp"]').value,
					captcha:           form.querySelector('[name="captcha"]').value.trim(),
					captcha_token:     captchaRow ? (captchaRow.dataset.captchaToken || '') : '',
					source:            form.querySelector('[name="source"]').value,
					booking_reference: form.querySelector('[name="booking_reference"]').value.trim(),
					billing: {
						enabled:      !!(billingBox && billingBox.style.display !== 'none'),
						name:         (form.querySelector('[name="billing_name"]') || {}).value ? form.querySelector('[name="billing_name"]').value.trim() : '',
						company_id:   (form.querySelector('[name="billing_ico"],[name="billing_company_id"]') || {}).value ? form.querySelector('[name="billing_ico"],[name="billing_company_id"]').value.trim() : '',
						vat_id:       (form.querySelector('[name="billing_vat_id"]') || {}).value ? form.querySelector('[name="billing_vat_id"]').value.trim() : '',
						street:       (form.querySelector('[name="billing_street"]') || {}).value ? form.querySelector('[name="billing_street"]').value.trim() : '',
						city:         (form.querySelector('[name="billing_city"]') || {}).value ? form.querySelector('[name="billing_city"]').value.trim() : '',
						zip:          (form.querySelector('[name="billing_zip"]') || {}).value ? form.querySelector('[name="billing_zip"]').value.trim() : '',
						country:      (form.querySelector('[name="billing_country"]') || {}).value ? form.querySelector('[name="billing_country"]').value.trim() : '',
					},
					guests:            collectGuests(),
				};

				var formData = new FormData();
				formData.append('payload', JSON.stringify(payload));
				form.querySelectorAll('[data-photo-input], input[type="file"][name^="guest_photos"]').forEach(function(input) {
					Array.prototype.forEach.call(input.files || [], function(file) { formData.append(input.name, file); });
				});

				fetch('<?php echo esc_js($rest_url); ?>', {
					method: 'POST',
					body: formData
				}).then(function(r){
					return r.text().then(function(text){
						var data = null;
						try {
							data = JSON.parse(text);
						} catch (err) {
							throw new Error('invalid_json_response');
						}
						return data;
					});
				}).then(function(res){
					if (res.ok) {
						form.style.display = 'none';
						if (ubyportConfirmation && res.ubyport_confirmation_url) { ubyportConfirmation.querySelector('a').href = res.ubyport_confirmation_url; ubyportConfirmation.style.display = 'block'; }
						if (thanks) thanks.style.display = 'block';
					} else {
						var msgs = {
							captcha_invalid:    '<?php echo esc_js(__('Please answer the security question correctly.', 'vachr-short-term-rental-reservations')); ?>',
							missing_fields:     '<?php echo esc_js(__('Please fill in all required fields.', 'vachr-short-term-rental-reservations')); ?>',
							photos_required:    '<?php echo esc_js(__('Please upload at least one photo.', 'vachr-short-term-rental-reservations')); ?>',
							invalid_date_range: '<?php echo esc_js(__('Check-out must be after check-in.', 'vachr-short-term-rental-reservations')); ?>',
						};
						notice.className = 'vstrb-notice vstrb-notice-error vstrb-guest-reg-notice';
						notice.style.display = 'block';
						notice.textContent = msgs[res.error] || '<?php echo esc_js(__('An error occurred. Please try again.', 'vachr-short-term-rental-reservations')); ?>';
						btn.disabled = false;
					}
				}).catch(function(){
					notice.className = 'vstrb-notice vstrb-notice-error vstrb-guest-reg-notice';
					notice.style.display = 'block';
					notice.textContent = '<?php echo esc_js(__('An error occurred. Please try again.', 'vachr-short-term-rental-reservations')); ?>';
					btn.disabled = false;
				});
			});
			}

			if (document.readyState === 'loading') {
				document.addEventListener('DOMContentLoaded', initGuestRegistrationForm);
			} else {
				initGuestRegistrationForm();
			}
		})();
		<?php
			// Guest registration is handled by the versioned frontend.js asset.
			// Keep the legacy buffer cleanup while older cached deployments expire.
			ob_end_clean();
		if ($locale) {
			restore_current_locale();
		}
		return $output;
	}
	public static function generate_captcha() {
		$op = wp_rand(0, 1) ? '+' : '-';
		if ($op === '+') {
			$a = wp_rand(1, 9);
			$b = wp_rand(1, 9);
			$result = $a + $b;
		} else {
			$a = wp_rand(3, 9);
			$b = wp_rand(1, $a - 1);
			$result = $a - $b;
		}
		$expires = time() + 1800; // 30 min
		$payload = $result . '|' . $expires;
		$token   = $payload . '|' . hash_hmac('sha256', $payload, wp_salt('auth'));
		/* translators: 1: first number, 2: operator (+ or -), 3: second number */
		$question = sprintf(__('Security check: %1$d %2$s %3$d = ?', 'vachr-short-term-rental-reservations'), $a, $op, $b);
		return ['question' => $question, 'token' => $token];
	}

	public static function verify_captcha($token, $answer) {
		$parts = explode('|', (string) $token);
		if (count($parts) !== 3) return false;
		[$result, $expires, $sig] = $parts;
		$payload = $result . '|' . $expires;
		if (!hash_equals(hash_hmac('sha256', $payload, wp_salt('auth')), $sig)) return false;
		if (time() > (int) $expires) return false;
		return (int) trim((string) $answer) === (int) $result;
	}
}

add_action('init', ['VSTRB_Shortcodes', 'register']);
