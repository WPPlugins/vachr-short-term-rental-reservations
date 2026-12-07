<?php
/**
 * DB initialization and migrations.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

class VSTRB_DB {
	const STAFF_NOTIFICATION_TIME_OPTION = 'vstrb_staff_notification_send_time';
	const STAFF_NOTIFICATION_TIME_DEFAULT = '06:00';

	// DB bootstrap/migrations intentionally use direct SQL (custom tables, schema updates).
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, PluginCheck.Security.DirectDB.UnescapedDBParameter
	public static function tables() {
		global $wpdb;
		$p = $wpdb->prefix;
		return [
			'services' => $p . 'vstrb_services',
			'unit_services' => $p . 'vstrb_unit_services',
			'rates' => $p . 'vstrb_rates',
			'bookings' => $p . 'vstrb_bookings',
			'booking_services' => $p . 'vstrb_booking_services',
			'booking_days' => $p . 'vstrb_booking_days',
			'ical_feeds' => $p . 'vstrb_ical_feeds',
			'service_meta' => $p . 'vstrb_service_meta',
			'amenities' => $p . 'vstrb_amenities',
			'amenity_meta' => $p . 'vstrb_amenity_meta',
			'unit_amenities' => $p . 'vstrb_unit_amenities',
			'unit_details' => $p . 'vstrb_unit_details',
			'contact_fields' => $p . 'vstrb_contact_fields',
			'contact_field_meta' => $p . 'vstrb_contact_field_meta',
			'unit_contact_fields' => $p . 'vstrb_unit_contact_fields',
			'booking_meta' => $p . 'vstrb_booking_meta',
			'booking_child_ages' => $p . 'vstrb_booking_child_ages',
			'guest_registrations' => $p . 'vstrb_guest_registrations',
			'guest_registration_integrations' => $p . 'vstrb_guest_registration_integrations',
			'invoices' => $p . 'vstrb_invoices',
			'payments' => $p . 'vstrb_payments',
			'refunds' => $p . 'vstrb_refunds',
			'payment_events' => $p . 'vstrb_payment_events',
			'api_requests' => $p . 'vstrb_api_requests',
			'api_audit' => $p . 'vstrb_api_audit',
			'email_payment_messages' => $p . 'vstrb_email_payment_messages',
			'ai_processed_sources' => $p . 'vstrb_ai_processed_sources',
		];
	}

	public static function activate() {
		self::perform_migration();
		self::migrate();
		global $wpdb;
		$t = self::tables();
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t['payment_events'])) === $t['payment_events']) update_option('vstrb_payment_events_schema', '1');
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t['refunds'])) === $t['refunds']) {
			update_option('vstrb_refunds_schema', '1');
			update_option('vstrb_provider_refunds_schema', '1');
		}
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t['api_requests'])) === $t['api_requests'] && $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t['api_audit'])) === $t['api_audit']) update_option('vstrb_api_schema', '1');
		self::schedule_cron();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook('vstrb_ical_import_cron');
		wp_clear_scheduled_hook('vstrb_arrival_instructions_cron');
		wp_clear_scheduled_hook('vstrb_departure_instructions_cron');
		wp_clear_scheduled_hook('vstrb_staff_departure_notifications_cron');
		wp_clear_scheduled_hook('vstrb_staff_task_notifications_cron');
		wp_clear_scheduled_hook('vstrb_email_payment_import_cron');
		wp_clear_scheduled_hook('vstrb_payment_balance_cron');
		wp_clear_scheduled_hook('vstrb_ai_memory_prune');
		if (class_exists('VSTRB_Content_Generator')) {
			VSTRB_Content_Generator::clear_scheduled_profiles();
		}
	}

	public static function schedule_cron() {
		// iCal feeds are polled every 10 minutes; an event still on the former hourly schedule is replaced.
		$ical_event = wp_get_scheduled_event('vstrb_ical_import_cron');
		if ($ical_event && $ical_event->schedule !== 'vstrb_ten_minutes') {
			wp_clear_scheduled_hook('vstrb_ical_import_cron');
			$ical_event = false;
		}
		if (!$ical_event) {
			wp_schedule_event(time() + 300, 'vstrb_ten_minutes', 'vstrb_ical_import_cron');
		}
		if (!wp_next_scheduled('vstrb_arrival_instructions_cron')) {
			wp_schedule_event(time() + 600, 'daily', 'vstrb_arrival_instructions_cron');
		}
		if (!wp_next_scheduled('vstrb_departure_instructions_cron')) {
			wp_schedule_event(time() + 660, 'hourly', 'vstrb_departure_instructions_cron');
		}
		self::schedule_staff_notification_cron();
		if (!wp_next_scheduled('vstrb_staff_task_notifications_cron')) {
			wp_schedule_event(time() + 960, 'hourly', 'vstrb_staff_task_notifications_cron');
		}
		if (class_exists('VSTRB_Email_Payment_Import')) {
			VSTRB_Email_Payment_Import::schedule();
			if (class_exists('VSTRB_Email_Channel_Import')) VSTRB_Email_Channel_Import::schedule();
		}
		if (class_exists('VSTRB_Content_Generator')) {
			VSTRB_Content_Generator::reschedule_all_profiles();
		}
	}

	/**
	 * Return the configured local time for the daily staff notification run.
	 *
	 * @return string Time in H:i format.
	 */
	public static function staff_notification_send_time() {
		$time = (string) get_option(self::STAFF_NOTIFICATION_TIME_OPTION, self::STAFF_NOTIFICATION_TIME_DEFAULT);
		return preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $time) ? $time : self::STAFF_NOTIFICATION_TIME_DEFAULT;
	}

	/**
	 * Return the WordPress site timezone, including a fallback for older WordPress versions.
	 *
	 * @return DateTimeZone
	 */
	public static function site_timezone() {
		if (function_exists('wp_timezone')) {
			return wp_timezone();
		}
		$timezone_string = (string) get_option('timezone_string', '');
		if ($timezone_string !== '') {
			try {
				return new DateTimeZone($timezone_string);
			} catch (Exception $exception) {
				// Fall back to the configured numeric offset below.
			}
		}
		$offset = (float) get_option('gmt_offset', 0);
		$sign = $offset < 0 ? '-' : '+';
		$absolute = abs($offset);
		$hours = (int) floor($absolute);
		$minutes = (int) round(($absolute - $hours) * 60);
		return new DateTimeZone(sprintf('%s%02d:%02d', $sign, $hours, $minutes));
	}

	/**
	 * Schedule the daily staff notification event at the configured time in the site timezone.
	 * A single event is rescheduled after every run so daylight-saving changes do not move the
	 * notification time by an hour.
	 */
	public static function schedule_staff_notification_cron() {
		$hook = 'vstrb_staff_departure_notifications_cron';
		wp_clear_scheduled_hook($hook);

		[$hour, $minute] = array_map('intval', explode(':', self::staff_notification_send_time()));
		$now = new DateTimeImmutable('now', self::site_timezone());
		$next = $now->setTime($hour, $minute, 0);
		if ($next <= $now) {
			$next = $next->modify('+1 day')->setTime($hour, $minute, 0);
		}

		wp_schedule_single_event($next->getTimestamp(), $hook);
	}

	public static function perform_migration() {
		if (class_exists('VSTRB_Staff_Tasks') && get_option(VSTRB_Staff_Tasks::OPTION, null) === null) {
			$legacy_rules = trim((string) get_option('vstrb_staff_notification_rules', ''));
			$legacy_emails = trim((string) get_option('vstrb_staff_notification_emails', ''));
			if ($legacy_rules !== '' || $legacy_emails !== '') {
				VSTRB_Staff_Tasks::save_config(VSTRB_Staff_Tasks::from_legacy_rules());
			}
		}
	}

	public static function migrate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$t = self::tables();

		$sql = [];

		$sql[] = "CREATE TABLE {$t['services']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(190) NOT NULL,
			code VARCHAR(64) NOT NULL,
			pricing_type ENUM('per_stay','per_night','per_person','per_person_night','percent_person_night','percent_stay','free') NOT NULL DEFAULT 'per_stay',
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			description TEXT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			is_optional TINYINT(1) NOT NULL DEFAULT 1,
			sort_order INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['service_meta']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			service_id BIGINT UNSIGNED NOT NULL,
			meta_key VARCHAR(190) NOT NULL,
			meta_value LONGTEXT NULL,
			locale VARCHAR(10) NULL,
			PRIMARY KEY (id),
			KEY service_id (service_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['amenities']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(190) NOT NULL,
			code VARCHAR(64) NOT NULL,
			category VARCHAR(64) NOT NULL DEFAULT 'general',
			description TEXT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			sort_order INT NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY code (code),
			KEY category (category),
			KEY is_active (is_active)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['amenity_meta']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			amenity_id BIGINT UNSIGNED NOT NULL,
			meta_key VARCHAR(190) NOT NULL,
			meta_value LONGTEXT NULL,
			locale VARCHAR(10) NULL,
			PRIMARY KEY (id),
			KEY amenity_id (amenity_id),
			KEY meta_locale (meta_key, locale)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['contact_fields']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			field_key VARCHAR(64) NOT NULL,
			field_type VARCHAR(20) NOT NULL DEFAULT 'text',
			is_required TINYINT(1) NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			sort_order INT NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY field_key (field_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['unit_contact_fields']} (
			unit_id BIGINT UNSIGNED NOT NULL,
			field_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (unit_id, field_id),
			KEY field_id (field_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['contact_field_meta']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			field_id BIGINT UNSIGNED NOT NULL,
			meta_key VARCHAR(190) NOT NULL,
			meta_value LONGTEXT NULL,
			locale VARCHAR(10) NULL,
			PRIMARY KEY (id),
			KEY field_id (field_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['booking_meta']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			meta_key VARCHAR(190) NOT NULL,
			meta_value LONGTEXT NULL,
			PRIMARY KEY (id),
			KEY booking_id (booking_id),
			KEY booking_meta_key (booking_id, meta_key)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['booking_child_ages']} (
			booking_id BIGINT UNSIGNED NOT NULL,
			child_index INT UNSIGNED NOT NULL,
			age TINYINT UNSIGNED NOT NULL,
			PRIMARY KEY (booking_id, child_index),
			KEY booking_id (booking_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['unit_services']} (
			unit_id BIGINT UNSIGNED NOT NULL,
			service_id BIGINT UNSIGNED NOT NULL,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			is_optional TINYINT(1) NOT NULL DEFAULT 1,
			price_override DECIMAL(10,2) NULL,
			pricing_type ENUM('per_stay','per_night','per_person','per_person_night','percent_person_night','percent_stay','free') NULL,
			PRIMARY KEY (unit_id, service_id, currency),
			KEY service_id (service_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['unit_amenities']} (
			unit_id BIGINT UNSIGNED NOT NULL,
			amenity_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (unit_id, amenity_id),
			KEY amenity_id (amenity_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['unit_details']} (
			unit_id BIGINT UNSIGNED NOT NULL,
			rooms SMALLINT UNSIGNED NULL,
			bedrooms SMALLINT UNSIGNED NULL,
			bathrooms SMALLINT UNSIGNED NULL,
			beds SMALLINT UNSIGNED NULL,
			area DECIMAL(8,1) NULL,
			area_unit VARCHAR(3) NOT NULL DEFAULT 'm2',
			area_m2 DECIMAL(8,1) NULL,
			floor VARCHAR(60) NOT NULL DEFAULT '',
			address_street VARCHAR(190) NOT NULL DEFAULT '',
			address_city VARCHAR(120) NOT NULL DEFAULT '',
			address_zip VARCHAR(20) NOT NULL DEFAULT '',
			address_country CHAR(2) NOT NULL DEFAULT '',
			PRIMARY KEY (unit_id),
			KEY rooms (rooms),
			KEY bedrooms (bedrooms),
			KEY bathrooms (bathrooms),
			KEY beds (beds),
			KEY area_m2 (area_m2),
			KEY address_city (address_city),
			KEY address_country (address_country)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['rates']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			name VARCHAR(190) NOT NULL,
			date_from DATE NOT NULL,
			date_to DATE NOT NULL,
			apply_mode ENUM('always','date_range','months_of_year','weekdays','annual_dates','days_of_year') NOT NULL DEFAULT 'date_range',
			months_mask VARCHAR(255) NOT NULL DEFAULT '',
			day_of_year_from SMALLINT UNSIGNED NULL,
			day_of_year_to SMALLINT UNSIGNED NULL,
			rule ENUM('per_person_night','per_unit_night','weekend','workday','christmas','new_year','winter','summer','off_season','fixed','single_night') NOT NULL DEFAULT 'per_unit_night',
			operation ENUM('replace','discount_percent','discount_amount','discount_amount_stay','discount_percent_stay','surcharge_percent','surcharge_amount','surcharge_amount_stay','surcharge_percent_stay') NOT NULL DEFAULT 'replace',
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			min_nights INT NULL,
			priority INT NOT NULL DEFAULT 100,
			highlight_in_calendar TINYINT(1) NOT NULL DEFAULT 0,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			show_name_in_breakdown TINYINT(1) NOT NULL DEFAULT 0,
			breakdown_label_i18n LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY unit_id (unit_id),
			KEY date_range (date_from, date_to),
			KEY priority (priority),
			KEY unit_currency_active_range (unit_id, currency, is_active, date_from, date_to)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['bookings']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			status ENUM('pending','confirmed','cancelled','blocked') NOT NULL DEFAULT 'pending',
			source VARCHAR(50) NOT NULL DEFAULT 'direct',
			date_from DATE NOT NULL,
			date_to DATE NOT NULL,
			guests INT NOT NULL DEFAULT 1,
			adults INT NOT NULL DEFAULT 1,
			children INT NOT NULL DEFAULT 0,
			disabled_guests INT NOT NULL DEFAULT 0,
			customer_name VARCHAR(190) NULL,
			customer_lastname VARCHAR(190) NULL,
			customer_gender VARCHAR(20) NULL,
			customer_country CHAR(2) NOT NULL DEFAULT '',
			customer_email VARCHAR(190) NULL,
			customer_phone VARCHAR(64) NULL,
			note TEXT NULL,
			discount_type ENUM('none','percent','amount') NOT NULL DEFAULT 'none',
			discount_value DECIMAL(10,2) NOT NULL DEFAULT 0,
			total_price DECIMAL(10,2) NULL,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			ical_uid VARCHAR(255) NULL,
			ical_summary VARCHAR(500) NULL,
			ical_description TEXT NULL,
			external_booking_id VARCHAR(100) NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY unit_id (unit_id),
			KEY status (status),
			KEY date_range (date_from, date_to),
			KEY date_to (date_to),
			KEY unit_date_range (unit_id, date_from, date_to),
			KEY status_date_to (status, date_to),
			KEY source_date_to (source, date_to),
			KEY external_booking_id (external_booking_id),
			KEY ical_uid (ical_uid)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['booking_services']} (
			booking_id BIGINT UNSIGNED NOT NULL,
			service_id BIGINT UNSIGNED NOT NULL,
			qty DECIMAL(10,2) NOT NULL DEFAULT 1,
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			PRIMARY KEY (booking_id, service_id),
			KEY service_id (service_id)
		) $charset;";

		// "Lock" table: one row per day per unit
		$sql[] = "CREATE TABLE {$t['booking_days']} (
			unit_id BIGINT UNSIGNED NOT NULL,
			day DATE NOT NULL,
			booking_id BIGINT UNSIGNED NOT NULL,
			PRIMARY KEY (unit_id, day),
			KEY booking_id (booking_id)
		) $charset;";

		// iCal feeds per unit (imports)
		$sql[] = "CREATE TABLE {$t['ical_feeds']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			provider VARCHAR(50) NOT NULL DEFAULT 'other',
			url TEXT NOT NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			last_import_at DATETIME NULL,
			last_error TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY unit_id (unit_id),
			KEY is_active (is_active)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['guest_registrations']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			booking_id BIGINT UNSIGNED NULL,
			first_name VARCHAR(190) NOT NULL,
			last_name VARCHAR(190) NOT NULL,
			date_of_birth DATE NOT NULL,
			street VARCHAR(190) NOT NULL DEFAULT '',
			city VARCHAR(100) NOT NULL DEFAULT '',
			state VARCHAR(100) NOT NULL DEFAULT '',
			postal_code VARCHAR(32) NOT NULL DEFAULT '',
			document_type VARCHAR(64) NOT NULL,
			document_number VARCHAR(64) NOT NULL,
			nationality VARCHAR(100) NOT NULL,
			date_from DATE NOT NULL,
			date_to DATE NOT NULL,
			email VARCHAR(190) NOT NULL,
			source VARCHAR(100) NOT NULL DEFAULT '',
			booking_reference VARCHAR(100) NOT NULL DEFAULT '',
			billing_enabled TINYINT(1) NOT NULL DEFAULT 0,
			billing_name VARCHAR(190) NOT NULL DEFAULT '',
			billing_company_id VARCHAR(64) NOT NULL DEFAULT '',
			billing_vat_id VARCHAR(64) NOT NULL DEFAULT '',
			billing_street VARCHAR(190) NOT NULL DEFAULT '',
			billing_city VARCHAR(100) NOT NULL DEFAULT '',
			billing_zip VARCHAR(32) NOT NULL DEFAULT '',
			billing_country VARCHAR(100) NOT NULL DEFAULT '',
			photo_paths LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY unit_id (unit_id),
			KEY booking_id (booking_id),
			KEY date_range (date_from, date_to)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['guest_registration_integrations']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			guest_registration_id BIGINT UNSIGNED NOT NULL,
			platform VARCHAR(50) NOT NULL,
			status VARCHAR(50) NOT NULL,
			error TEXT NULL,
			sent_at DATETIME NULL,
			response_stamp VARCHAR(128) NOT NULL DEFAULT '',
			external_reference VARCHAR(190) NOT NULL DEFAULT '',
			data LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY guest_platform (guest_registration_id, platform),
			KEY guest_registration_id (guest_registration_id),
			KEY platform (platform)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['invoices']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			invoice_number VARCHAR(120) NOT NULL,
			status ENUM('issued','paid','cancelled') NOT NULL DEFAULT 'issued',
			invoice_language VARCHAR(10) NOT NULL DEFAULT '',
			total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			billing_enabled TINYINT(1) NOT NULL DEFAULT 0,
			billing_name VARCHAR(190) NOT NULL DEFAULT '',
			billing_company_id VARCHAR(64) NOT NULL DEFAULT '',
			billing_vat_id VARCHAR(64) NOT NULL DEFAULT '',
			billing_street VARCHAR(190) NOT NULL DEFAULT '',
			billing_city VARCHAR(100) NOT NULL DEFAULT '',
			billing_zip VARCHAR(32) NOT NULL DEFAULT '',
			billing_country VARCHAR(100) NOT NULL DEFAULT '',
			issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			paid_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY invoice_number (invoice_number),
			KEY booking_id (booking_id),
			KEY status (status)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['payments']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			invoice_id BIGINT UNSIGNED NULL,
			method ENUM('card','bank_transfer','cash','manual') NOT NULL DEFAULT 'manual',
			provider VARCHAR(64) NOT NULL DEFAULT '',
			status ENUM('pending','paid','failed','refunded','cancelled') NOT NULL DEFAULT 'pending',
			amount DECIMAL(10,2) NULL,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			provider_reference VARCHAR(190) NOT NULL DEFAULT '',
			gateway_session_id VARCHAR(190) NOT NULL DEFAULT '',
			gateway_status VARCHAR(64) NOT NULL DEFAULT '',
			gateway_payment_status VARCHAR(64) NOT NULL DEFAULT '',
			payment_method_type VARCHAR(64) NOT NULL DEFAULT '',
			card_brand VARCHAR(64) NOT NULL DEFAULT '',
			card_last4 VARCHAR(4) NOT NULL DEFAULT '',
			card_country VARCHAR(2) NOT NULL DEFAULT '',
			gateway_created_at DATETIME NULL,
			gateway_paid_at DATETIME NULL,
			paid_at DATETIME NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY booking_id (booking_id),
			KEY invoice_id (invoice_id),
			KEY status (status),
			KEY provider_reference (provider_reference),
			KEY gateway_session_id (gateway_session_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['payment_events']} (
			event_key CHAR(64) NOT NULL,
			provider VARCHAR(64) NOT NULL,
			event_id VARCHAR(190) NOT NULL,
			booking_id BIGINT UNSIGNED NOT NULL,
			payment_id BIGINT UNSIGNED NULL,
			payload_hash CHAR(64) NOT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (event_key),
			KEY booking_id (booking_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['refunds']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			payment_id BIGINT UNSIGNED NOT NULL,
			amount DECIMAL(10,2) NOT NULL DEFAULT 0,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			status ENUM('pending','succeeded','failed') NOT NULL DEFAULT 'pending',
			stripe_refund_id VARCHAR(190) NOT NULL DEFAULT '',
			provider_refund_id VARCHAR(190) NOT NULL DEFAULT '',
			idempotency_key CHAR(64) NOT NULL,
			cancellation_id VARCHAR(64) NOT NULL DEFAULT '',
			days_before_checkin INT NOT NULL DEFAULT 0,
			refund_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
			error_code VARCHAR(100) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY idempotency_key (idempotency_key),
			KEY booking_id (booking_id),
			KEY payment_id (payment_id),
			KEY stripe_refund_id (stripe_refund_id),
			KEY provider_refund_id (provider_refund_id),
			KEY status (status)
		) $charset;";

		// Replay ledger for authenticated API calls: one row per client and Idempotency-Key.
		$sql[] = "CREATE TABLE {$t['api_requests']} (
			client_id VARCHAR(100) NOT NULL,
			idempotency_key VARCHAR(128) NOT NULL,
			request_hash CHAR(64) NOT NULL,
			operation VARCHAR(64) NOT NULL DEFAULT '',
			state VARCHAR(12) NOT NULL DEFAULT 'started',
			response_status SMALLINT UNSIGNED NULL,
			response_body LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			completed_at DATETIME NULL,
			PRIMARY KEY (client_id, idempotency_key),
			KEY created_at (created_at)
		) $charset;";

		// Who changed what through the API. Request bodies are deliberately not stored.
		$sql[] = "CREATE TABLE {$t['api_audit']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			request_id CHAR(32) NOT NULL,
			actor_id VARCHAR(100) NOT NULL DEFAULT '',
			operation VARCHAR(64) NOT NULL,
			resource_type VARCHAR(32) NOT NULL DEFAULT '',
			resource_id BIGINT UNSIGNED NULL,
			idempotency_key VARCHAR(128) NOT NULL DEFAULT '',
			http_status SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			error_code VARCHAR(64) NOT NULL DEFAULT '',
			replayed TINYINT(1) NOT NULL DEFAULT 0,
			ip VARCHAR(45) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY actor_id (actor_id),
			KEY resource (resource_type, resource_id),
			KEY request_id (request_id),
			KEY created_at (created_at)
		) $charset;";

		// A compact audit trail prevents a mailbox message being applied twice. Raw
		// email bodies are intentionally not stored because they often contain
		// personal and banking data.
		$sql[] = "CREATE TABLE {$t['email_payment_messages']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			message_key CHAR(64) NOT NULL,
			mailbox_uid BIGINT UNSIGNED NULL,
			message_date DATETIME NULL,
			sender VARCHAR(190) NOT NULL DEFAULT '',
			subject VARCHAR(255) NOT NULL DEFAULT '',
			parsed_reference VARCHAR(190) NOT NULL DEFAULT '',
			parsed_amount DECIMAL(10,2) NULL,
			parsed_currency CHAR(3) NOT NULL DEFAULT '',
			match_type VARCHAR(32) NOT NULL DEFAULT '',
			booking_id BIGINT UNSIGNED NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'processed',
			details VARCHAR(255) NOT NULL DEFAULT '',
			processed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY message_key (message_key),
			KEY booking_id (booking_id),
			KEY status (status),
			KEY processed_at (processed_at)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['ai_processed_sources']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			source_hash CHAR(64) NOT NULL,
			source_type VARCHAR(20) NOT NULL DEFAULT '',
			source_ref TEXT NULL,
			language VARCHAR(10) NOT NULL DEFAULT '',
			post_id BIGINT UNSIGNED NULL,
			post_title VARCHAR(255) NOT NULL DEFAULT '',
			status VARCHAR(20) NOT NULL DEFAULT 'processed',
			error_message TEXT NULL,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY source_hash (source_hash),
			KEY post_id (post_id),
			KEY language (language),
			KEY status (status)
		) $charset;";


		$bookings_table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t['bookings'])) === $t['bookings'];
		$needs_guest_split_migration = !$bookings_table_exists || !$wpdb->get_var("SHOW COLUMNS FROM {$t['bookings']} LIKE 'adults'");
		foreach ($sql as $q) {
			dbDelta($q);
		}
		// Move child ages saved by the first implementation from generic metadata
		// into the dedicated normalized table. This is idempotent.
		$legacy_child_ages = $wpdb->get_results("SELECT id, booking_id, meta_value FROM {$t['booking_meta']} WHERE meta_key = 'children_ages'", ARRAY_A);
		foreach ($legacy_child_ages as $legacy) {
			$ages = json_decode((string) ($legacy['meta_value'] ?? ''), true);
			if (is_array($ages)) {
				foreach ($ages as $index => $age) {
					$age = filter_var($age, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 17]]);
					if ($age !== false) {
						$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['booking_child_ages']} (booking_id, child_index, age) VALUES (%d, %d, %d)", (int) $legacy['booking_id'], (int) $index, (int) $age));
					}
				}
			}
			$wpdb->delete($t['booking_meta'], ['id' => (int) $legacy['id'], 'meta_key' => 'children_ages'], ['%d', '%s']);
		}

		// Split total guests into adults and children while keeping guests as the total.
		if ($needs_guest_split_migration) {
			$wpdb->query("UPDATE {$t['bookings']} SET adults = GREATEST(1, guests)");
		}
		$wpdb->query(
			"UPDATE {$t['bookings']} b
			 INNER JOIN {$t['booking_meta']} m ON m.booking_id = b.id AND m.meta_key = 'customer_country'
			 SET b.customer_country = UPPER(m.meta_value)
			 WHERE b.customer_country = '' AND CHAR_LENGTH(m.meta_value) = 2"
		);

		$wpdb->query("ALTER TABLE {$t['bookings']} ADD COLUMN IF NOT EXISTS disabled_guests INT NOT NULL DEFAULT 0 AFTER children");
		// Add source/booking_reference to guest_registrations if missing (migration for existing installs)
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS source VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS booking_reference VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS booking_id BIGINT UNSIGNED NULL");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS photo_paths LONGTEXT NULL");
		// Add street/city/state columns (migration from single address field)
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS street VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS city VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS state VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS postal_code VARCHAR(32) NOT NULL DEFAULT ''");
		// Add billing columns (optional invoice data)
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_enabled TINYINT(1) NOT NULL DEFAULT 0");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_name VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_company_id VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_vat_id VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_street VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_city VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_zip VARCHAR(32) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_country VARCHAR(100) NOT NULL DEFAULT ''");

		// Normalize unambiguous legacy country names to ISO codes once.
		$legacy_country_codes = [
			'ungarn' => 'HU',
			'ungarisch' => 'HU',
			'hungary' => 'HU',
			'maďarsko' => 'HU',
			'madarsko' => 'HU',
		];
		foreach (['nationality', 'state'] as $country_field) {
			foreach ($legacy_country_codes as $legacy_name => $country_code) {
				$wpdb->query($wpdb->prepare(
					"UPDATE {$t['guest_registrations']} SET {$country_field} = %s WHERE LOWER(TRIM({$country_field})) = %s",
					$country_code,
					$legacy_name
				));
			}
		}
		$booking_id_idx = $wpdb->get_results("SHOW INDEX FROM {$t['guest_registrations']} WHERE Key_name = 'booking_id'");
		if (empty($booking_id_idx)) {
			$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD INDEX booking_id (booking_id)");
		}

		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS booking_id BIGINT UNSIGNED NOT NULL");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS invoice_number VARCHAR(120) NOT NULL");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS status ENUM('issued','paid','cancelled') NOT NULL DEFAULT 'issued'");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS invoice_language VARCHAR(10) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS total_amount DECIMAL(10,2) NOT NULL DEFAULT 0");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS currency CHAR(3) NOT NULL DEFAULT 'EUR'");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_enabled TINYINT(1) NOT NULL DEFAULT 0");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_name VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_company_id VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_vat_id VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_street VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_city VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_zip VARCHAR(32) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS billing_country VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS paid_at DATETIME NULL");
		$invoice_booking_idx = $wpdb->get_results("SHOW INDEX FROM {$t['invoices']} WHERE Key_name = 'booking_id'");
		if (empty($invoice_booking_idx)) {
			$wpdb->query("ALTER TABLE {$t['invoices']} ADD INDEX booking_id (booking_id)");
		}
		$invoice_status_idx = $wpdb->get_results("SHOW INDEX FROM {$t['invoices']} WHERE Key_name = 'status'");
		if (empty($invoice_status_idx)) {
			$wpdb->query("ALTER TABLE {$t['invoices']} ADD INDEX status (status)");
		}
		$invoice_number_idx = $wpdb->get_results("SHOW INDEX FROM {$t['invoices']} WHERE Key_name = 'invoice_number'");
		if (empty($invoice_number_idx)) {
			$wpdb->query("ALTER TABLE {$t['invoices']} ADD UNIQUE KEY invoice_number (invoice_number)");
		}

		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS booking_id BIGINT UNSIGNED NOT NULL");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS invoice_id BIGINT UNSIGNED NULL");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS method ENUM('card','bank_transfer','cash','manual') NOT NULL DEFAULT 'manual'");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS provider VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS status ENUM('pending','paid','failed','refunded','cancelled') NOT NULL DEFAULT 'pending'");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS amount DECIMAL(10,2) NULL");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS currency CHAR(3) NOT NULL DEFAULT 'EUR'");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS provider_reference VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS gateway_session_id VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS gateway_status VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS gateway_payment_status VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS payment_method_type VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS card_brand VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS card_last4 VARCHAR(4) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS card_country VARCHAR(2) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS gateway_created_at DATETIME NULL");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS gateway_paid_at DATETIME NULL");
		$wpdb->query("ALTER TABLE {$t['payments']} ADD COLUMN IF NOT EXISTS paid_at DATETIME NULL");
		$wpdb->query("ALTER TABLE {$t['email_payment_messages']} ADD COLUMN IF NOT EXISTS parsed_amount DECIMAL(10,2) NULL");
		$wpdb->query("ALTER TABLE {$t['email_payment_messages']} ADD COLUMN IF NOT EXISTS parsed_currency CHAR(3) NOT NULL DEFAULT ''");
		$payment_booking_idx = $wpdb->get_results("SHOW INDEX FROM {$t['payments']} WHERE Key_name = 'booking_id'");
		if (empty($payment_booking_idx)) {
			$wpdb->query("ALTER TABLE {$t['payments']} ADD INDEX booking_id (booking_id)");
		}
		$payment_invoice_idx = $wpdb->get_results("SHOW INDEX FROM {$t['payments']} WHERE Key_name = 'invoice_id'");
		if (empty($payment_invoice_idx)) {
			$wpdb->query("ALTER TABLE {$t['payments']} ADD INDEX invoice_id (invoice_id)");
		}
		$payment_status_idx = $wpdb->get_results("SHOW INDEX FROM {$t['payments']} WHERE Key_name = 'status'");
		if (empty($payment_status_idx)) {
			$wpdb->query("ALTER TABLE {$t['payments']} ADD INDEX status (status)");
		}
		$payment_provider_ref_idx = $wpdb->get_results("SHOW INDEX FROM {$t['payments']} WHERE Key_name = 'provider_reference'");
		if (empty($payment_provider_ref_idx)) {
			$wpdb->query("ALTER TABLE {$t['payments']} ADD INDEX provider_reference (provider_reference)");
		}
		$payment_gateway_idx = $wpdb->get_results("SHOW INDEX FROM {$t['payments']} WHERE Key_name = 'gateway_session_id'");
		if (empty($payment_gateway_idx)) {
			$wpdb->query("ALTER TABLE {$t['payments']} ADD INDEX gateway_session_id (gateway_session_id)");
		}

		$wpdb->query("ALTER TABLE {$t['services']} MODIFY pricing_type ENUM('per_stay','per_night','per_person','per_person_night','percent_person_night','percent_stay','free') NOT NULL DEFAULT 'per_stay'");
		$wpdb->query("ALTER TABLE {$t['unit_services']} MODIFY pricing_type ENUM('per_stay','per_night','per_person','per_person_night','percent_person_night','percent_stay','free') NULL");

		// Ensure provider/source columns are VARCHAR(50)
		$wpdb->query("ALTER TABLE {$t['ical_feeds']} MODIFY provider VARCHAR(50) NOT NULL DEFAULT 'other'");
		$wpdb->query("ALTER TABLE {$t['bookings']} MODIFY source VARCHAR(50) NOT NULL DEFAULT 'direct'");
		$wpdb->query("ALTER TABLE {$t['rates']} MODIFY rule ENUM('per_person_night','per_unit_night','weekend','workday','christmas','new_year','winter','summer','off_season','fixed','single_night') NOT NULL DEFAULT 'per_unit_night'");
		$wpdb->query("ALTER TABLE {$t['rates']} MODIFY operation ENUM('replace','discount_percent','discount_amount','discount_amount_stay','discount_percent_stay','surcharge_percent','surcharge_amount','surcharge_amount_stay','surcharge_percent_stay') NOT NULL DEFAULT 'replace'");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS apply_mode ENUM('date_range','months_of_year','days_of_year') NOT NULL DEFAULT 'date_range'");
		$wpdb->query("ALTER TABLE {$t['rates']} MODIFY apply_mode ENUM('always','date_range','months_of_year','weekdays','annual_dates','days_of_year') NOT NULL DEFAULT 'date_range'");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS months_mask VARCHAR(255) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['rates']} MODIFY months_mask VARCHAR(255) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS day_of_year_from SMALLINT UNSIGNED NULL");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS day_of_year_to SMALLINT UNSIGNED NULL");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS highlight_in_calendar TINYINT(1) NOT NULL DEFAULT 0");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS is_active TINYINT(1) NOT NULL DEFAULT 1");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS show_name_in_breakdown TINYINT(1) NOT NULL DEFAULT 0");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS breakdown_label_i18n LONGTEXT NULL");

		// Seed a couple of common services if empty
		$count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$t['services']}");
		if ($count === 0) {
			$wpdb->insert($t['services'], ['name'=>'Cleaning', 'code'=>'CLEANING', 'pricing_type'=>'per_stay', 'price'=>0]);
			$wpdb->insert($t['services'], ['name'=>'Bed Linen', 'code'=>'LINEN', 'pricing_type'=>'per_stay', 'price'=>0]);
			$wpdb->insert($t['services'], ['name'=>'Parking', 'code'=>'PARKING', 'pricing_type'=>'per_stay', 'price'=>0]);
			$wpdb->insert($t['services'], ['name'=>'Extra Bed', 'code'=>'EXTRA_BED', 'pricing_type'=>'per_night', 'price'=>0]);
			$wpdb->insert($t['services'], ['name'=>'Tourist Tax', 'code'=>'TOURIST_TAX', 'pricing_type'=>'per_person_night', 'price'=>0]);
			$wpdb->insert($t['services'], ['name'=>'Air Conditioning', 'code'=>'AIR_CONDITIONING', 'pricing_type'=>'per_stay', 'price'=>0]);
			$wpdb->insert($t['services'], ['name'=>'WIFI', 'code'=>'WIFI', 'pricing_type'=>'per_stay', 'price'=>0]);
		}

		self::seed_common_amenities();
	}

	private static function seed_common_amenities() {
		global $wpdb;
		$t = self::tables();
		$amenities = [
			['Wi-Fi', 'WIFI', 'connectivity', 'Wi-Fi'],
			['High-speed internet', 'HIGH_SPEED_INTERNET', 'connectivity', 'Vysokorychlostní internet'],
			['Fiber internet', 'FIBER_INTERNET', 'connectivity', 'Optický internet'],
			['Ethernet connection', 'ETHERNET', 'connectivity', 'Ethernet připojení'],
			['Dedicated workspace', 'WORKSPACE', 'connectivity', 'Pracovní místo'],
			['Desk', 'DESK', 'connectivity', 'Psací stůl'],
			['Office chair', 'OFFICE_CHAIR', 'connectivity', 'Kancelářská židle'],
			['Monitor', 'MONITOR', 'connectivity', 'Monitor'],
			['Printer', 'PRINTER', 'connectivity', 'Tiskárna'],
			['USB charger', 'USB_CHARGER', 'connectivity', 'USB nabíječka'],
			['International power adapter', 'POWER_ADAPTER', 'connectivity', 'Mezinárodní adaptér'],
			['TV', 'TV', 'entertainment', 'TV'],
			['Smart TV', 'SMART_TV', 'entertainment', 'Smart TV'],
			['Cable TV', 'CABLE_TV', 'entertainment', 'Kabelová TV'],
			['Satellite TV', 'SATELLITE_TV', 'entertainment', 'Satelitní TV'],
			['Netflix', 'NETFLIX', 'entertainment', 'Netflix'],
			['HBO Max', 'HBO_MAX', 'entertainment', 'HBO Max'],
			['Disney+', 'DISNEY_PLUS', 'entertainment', 'Disney+'],
			['Amazon Prime Video', 'PRIME_VIDEO', 'entertainment', 'Amazon Prime Video'],
			['Apple TV+', 'APPLE_TV_PLUS', 'entertainment', 'Apple TV+'],
			['YouTube Premium', 'YOUTUBE_PREMIUM', 'entertainment', 'YouTube Premium'],
			['Streaming services', 'STREAMING_SERVICES', 'entertainment', 'Streamovací služby'],
			['Game console', 'GAME_CONSOLE', 'entertainment', 'Herní konzole'],
			['PlayStation', 'PLAYSTATION', 'entertainment', 'PlayStation'],
			['Xbox', 'XBOX', 'entertainment', 'Xbox'],
			['Nintendo Switch', 'NINTENDO_SWITCH', 'entertainment', 'Nintendo Switch'],
			['Board games', 'BOARD_GAMES', 'entertainment', 'Stolní hry'],
			['Books', 'BOOKS', 'entertainment', 'Knihy'],
			['Sound system', 'SOUND_SYSTEM', 'entertainment', 'Audiosystém'],
			['Bluetooth speaker', 'BLUETOOTH_SPEAKER', 'entertainment', 'Bluetooth reproduktor'],
			['Air conditioning', 'AIR_CONDITIONING', 'comfort', 'Klimatizace'],
			['Heating', 'HEATING', 'comfort', 'Topení'],
			['Underfloor heating', 'UNDERFLOOR_HEATING', 'comfort', 'Podlahové vytápění'],
			['Portable heater', 'PORTABLE_HEATER', 'comfort', 'Přenosné topení'],
			['Fireplace', 'FIREPLACE', 'comfort', 'Krb'],
			['Wood stove', 'WOOD_STOVE', 'comfort', 'Kamna na dřevo'],
			['Ceiling fan', 'CEILING_FAN', 'comfort', 'Stropní ventilátor'],
			['Portable fan', 'PORTABLE_FAN', 'comfort', 'Přenosný ventilátor'],
			['Humidifier', 'HUMIDIFIER', 'comfort', 'Zvlhčovač vzduchu'],
			['Air purifier', 'AIR_PURIFIER', 'comfort', 'Čistička vzduchu'],
			['Mosquito nets', 'MOSQUITO_NETS', 'comfort', 'Sítě proti hmyzu'],
			['Blackout curtains', 'BLACKOUT_CURTAINS', 'comfort', 'Zatemňovací závěsy'],
			['Wardrobe', 'WARDROBE', 'bedroom', 'Skříň'],
			['Clothes hangers', 'HANGERS', 'bedroom', 'Ramínka'],
			['Bed linen', 'BED_LINEN', 'bedroom', 'Ložní prádlo'],
			['Extra pillows and blankets', 'EXTRA_PILLOWS_BLANKETS', 'bedroom', 'Polštáře a deky navíc'],
			['Safe', 'SAFE', 'bedroom', 'Trezor'],
			['Room-darkening shades', 'ROOM_DARKENING_SHADES', 'bedroom', 'Zatemnění pokoje'],
			['Baby cot', 'BABY_COT', 'family', 'Dětská postýlka'],
			['High chair', 'HIGH_CHAIR', 'family', 'Dětská židlička'],
			['Baby bath', 'BABY_BATH', 'family', 'Dětská vanička'],
			['Changing table', 'CHANGING_TABLE', 'family', 'Přebalovací pult'],
			['Children books and toys', 'CHILDREN_TOYS', 'family', 'Dětské knihy a hračky'],
			['Children dinnerware', 'CHILDREN_DINNERWARE', 'family', 'Dětské nádobí'],
			['Stair gate', 'STAIR_GATE', 'family', 'Dětská zábrana na schody'],
			['Outlet covers', 'OUTLET_COVERS', 'family', 'Krytky zásuvek'],
			['Kitchen', 'KITCHEN', 'kitchen', 'Kuchyně'],
			['Kitchenette', 'KITCHENETTE', 'kitchen', 'Kuchyňský kout'],
			['Refrigerator', 'REFRIGERATOR', 'kitchen', 'Lednice'],
			['Mini fridge', 'MINI_FRIDGE', 'kitchen', 'Mini lednice'],
			['Freezer', 'FREEZER', 'kitchen', 'Mrazák'],
			['Dishwasher', 'DISHWASHER', 'kitchen', 'Myčka nádobí'],
			['Microwave', 'MICROWAVE', 'kitchen', 'Mikrovlnná trouba'],
			['Oven', 'OVEN', 'kitchen', 'Trouba'],
			['Cooktop', 'COOKTOP', 'kitchen', 'Varná deska'],
			['Induction cooktop', 'INDUCTION_COOKTOP', 'kitchen', 'Indukční varná deska'],
			['Gas stove', 'GAS_STOVE', 'kitchen', 'Plynový sporák'],
			['Coffee maker', 'COFFEE_MAKER', 'kitchen', 'Kávovar'],
			['Espresso machine', 'ESPRESSO_MACHINE', 'kitchen', 'Espresso kávovar'],
			['Capsule coffee machine', 'CAPSULE_COFFEE_MACHINE', 'kitchen', 'Kapslový kávovar'],
			['French press', 'FRENCH_PRESS', 'kitchen', 'French press'],
			['Coffee grinder', 'COFFEE_GRINDER', 'kitchen', 'Mlýnek na kávu'],
			['Kettle', 'KETTLE', 'kitchen', 'Rychlovarná konvice'],
			['Toaster', 'TOASTER', 'kitchen', 'Toustovač'],
			['Blender', 'BLENDER', 'kitchen', 'Mixér'],
			['Rice cooker', 'RICE_COOKER', 'kitchen', 'Rýžovar'],
			['Air fryer', 'AIR_FRYER', 'kitchen', 'Horkovzdušná fritéza'],
			['Water filter', 'WATER_FILTER', 'kitchen', 'Vodní filtr'],
			['Wine glasses', 'WINE_GLASSES', 'kitchen', 'Sklenice na víno'],
			['Baking sheet', 'BAKING_SHEET', 'kitchen', 'Plech na pečení'],
			['Basic cooking essentials', 'COOKING_ESSENTIALS', 'kitchen', 'Základní suroviny na vaření'],
			['Salt and pepper', 'SALT_PEPPER', 'kitchen', 'Sůl a pepř'],
			['Basic cookware', 'COOKWARE', 'kitchen', 'Základní nádobí'],
			['Dishes and cutlery', 'DISHES_CUTLERY', 'kitchen', 'Nádobí a příbory'],
			['Dining table', 'DINING_TABLE', 'kitchen', 'Jídelní stůl'],
			['Dish soap', 'DISH_SOAP', 'kitchen', 'Prostředek na nádobí'],
			['Trash bags', 'TRASH_BAGS', 'kitchen', 'Odpadkové pytle'],
			['Private bathroom', 'PRIVATE_BATHROOM', 'bathroom', 'Vlastní koupelna'],
			['Shared bathroom', 'SHARED_BATHROOM', 'bathroom', 'Sdílená koupelna'],
			['Bathtub', 'BATHTUB', 'bathroom', 'Vana'],
			['Shower', 'SHOWER', 'bathroom', 'Sprcha'],
			['Walk-in shower', 'WALK_IN_SHOWER', 'bathroom', 'Sprchový kout bez vaničky'],
			['Bidet', 'BIDET', 'bathroom', 'Bidet'],
			['Hair dryer', 'HAIR_DRYER', 'bathroom', 'Fén'],
			['Towels', 'TOWELS', 'bathroom', 'Ručníky'],
			['Shampoo', 'SHAMPOO', 'bathroom', 'Šampon'],
			['Shower gel', 'SHOWER_GEL', 'bathroom', 'Sprchový gel'],
			['Conditioner', 'CONDITIONER', 'bathroom', 'Kondicionér'],
			['Soap', 'SOAP', 'bathroom', 'Mýdlo'],
			['Toilet paper', 'TOILET_PAPER', 'bathroom', 'Toaletní papír'],
			['Towel warmer', 'TOWEL_WARMER', 'bathroom', 'Vyhřívaný žebřík'],
			['Makeup mirror', 'MAKEUP_MIRROR', 'bathroom', 'Kosmetické zrcátko'],
			['Washing machine', 'WASHING_MACHINE', 'laundry', 'Pračka'],
			['Dryer', 'DRYER', 'laundry', 'Sušička'],
			['Iron', 'IRON', 'laundry', 'Žehlička'],
			['Ironing board', 'IRONING_BOARD', 'laundry', 'Žehlicí prkno'],
			['Drying rack', 'DRYING_RACK', 'laundry', 'Sušák na prádlo'],
			['Laundry detergent', 'LAUNDRY_DETERGENT', 'laundry', 'Prací prostředek'],
			['Vacuum cleaner', 'VACUUM_CLEANER', 'laundry', 'Vysavač'],
			['Cleaning supplies', 'CLEANING_SUPPLIES', 'laundry', 'Úklidové prostředky'],
			['Balcony', 'BALCONY', 'outdoor', 'Balkon'],
			['Private balcony', 'PRIVATE_BALCONY', 'outdoor', 'Soukromý balkon'],
			['Terrace', 'TERRACE', 'outdoor', 'Terasa'],
			['Private terrace', 'PRIVATE_TERRACE', 'outdoor', 'Soukromá terasa'],
			['Patio', 'PATIO', 'outdoor', 'Patio'],
			['Garden', 'GARDEN', 'outdoor', 'Zahrada'],
			['Private garden', 'PRIVATE_GARDEN', 'outdoor', 'Soukromá zahrada'],
			['Outdoor seating', 'OUTDOOR_SEATING', 'outdoor', 'Venkovní posezení'],
			['Outdoor dining area', 'OUTDOOR_DINING', 'outdoor', 'Venkovní stolování'],
			['Grill', 'GRILL', 'outdoor', 'Gril'],
			['Fire pit', 'FIRE_PIT', 'outdoor', 'Ohniště'],
			['Sun loungers', 'SUN_LOUNGERS', 'outdoor', 'Lehátka'],
			['Hammock', 'HAMMOCK', 'outdoor', 'Houpací síť'],
			['Outdoor shower', 'OUTDOOR_SHOWER', 'outdoor', 'Venkovní sprcha'],
			['Beach essentials', 'BEACH_ESSENTIALS', 'outdoor', 'Vybavení na pláž'],
			['Ski storage', 'SKI_STORAGE', 'outdoor', 'Úložiště lyží'],
			['Bike storage', 'BIKE_STORAGE', 'outdoor', 'Úložiště kol'],
			['Pool', 'POOL', 'wellness', 'Bazén'],
			['Private pool', 'PRIVATE_POOL', 'wellness', 'Soukromý bazén'],
			['Shared pool', 'SHARED_POOL', 'wellness', 'Sdílený bazén'],
			['Indoor pool', 'INDOOR_POOL', 'wellness', 'Vnitřní bazén'],
			['Heated pool', 'HEATED_POOL', 'wellness', 'Vyhřívaný bazén'],
			['Children pool', 'CHILDREN_POOL', 'wellness', 'Dětský bazén'],
			['Hot tub', 'HOT_TUB', 'wellness', 'Vířivka'],
			['Jacuzzi', 'JACUZZI', 'wellness', 'Jacuzzi'],
			['Sauna', 'SAUNA', 'wellness', 'Sauna'],
			['Private sauna', 'PRIVATE_SAUNA', 'wellness', 'Soukromá sauna'],
			['Infrared sauna', 'INFRARED_SAUNA', 'wellness', 'Infrasauna'],
			['Steam room', 'STEAM_ROOM', 'wellness', 'Parní lázeň'],
			['Gym', 'GYM', 'wellness', 'Fitness'],
			['Massage table', 'MASSAGE_TABLE', 'wellness', 'Masážní lehátko'],
			['Parking', 'PARKING', 'parking', 'Parkování'],
			['Free parking', 'FREE_PARKING', 'parking', 'Parkování zdarma'],
			['Paid parking', 'PAID_PARKING', 'parking', 'Placené parkování'],
			['Private parking', 'PRIVATE_PARKING', 'parking', 'Soukromé parkování'],
			['Street parking', 'STREET_PARKING', 'parking', 'Parkování na ulici'],
			['Garage', 'GARAGE', 'parking', 'Garáž'],
			['Carport', 'CARPORT', 'parking', 'Přístřešek pro auto'],
			['EV charger', 'EV_CHARGER', 'parking', 'Nabíječka pro elektromobil'],
			['Bike parking', 'BIKE_PARKING', 'parking', 'Parkování kol'],
			['Motorcycle parking', 'MOTORCYCLE_PARKING', 'parking', 'Parkování motorek'],
			['Self check-in', 'SELF_CHECKIN', 'access', 'Samoobslužný check-in'],
			['Smart lock', 'SMART_LOCK', 'access', 'Chytrý zámek'],
			['Keypad', 'KEYPAD', 'access', 'Číselný zámek'],
			['Lockbox', 'LOCKBOX', 'access', 'Schránka na klíče'],
			['Doorman', 'DOORMAN', 'access', 'Vrátný'],
			['Reception', 'RECEPTION', 'access', 'Recepce'],
			['Luggage drop-off allowed', 'LUGGAGE_DROPOFF', 'access', 'Možnost odložení zavazadel'],
			['Elevator', 'ELEVATOR', 'accessibility', 'Výtah'],
			['Step-free access', 'STEP_FREE_ACCESS', 'accessibility', 'Bezbariérový přístup'],
			['Wide doorway', 'WIDE_DOORWAY', 'accessibility', 'Široké dveře'],
			['Accessible-height bed', 'ACCESSIBLE_BED', 'accessibility', 'Bezbariérová výška postele'],
			['Accessible bathroom', 'ACCESSIBLE_BATHROOM', 'accessibility', 'Bezbariérová koupelna'],
			['Grab rails', 'GRAB_RAILS', 'accessibility', 'Madla'],
			['Shower chair', 'SHOWER_CHAIR', 'accessibility', 'Sprchová židle'],
			['Wheelchair accessible', 'WHEELCHAIR_ACCESSIBLE', 'accessibility', 'Vhodné pro vozíčkáře'],
			['Pets allowed', 'PETS_ALLOWED', 'rules', 'Domácí mazlíčci povoleni'],
			['Dogs allowed', 'DOGS_ALLOWED', 'rules', 'Psi povoleni'],
			['Cats allowed', 'CATS_ALLOWED', 'rules', 'Kočky povoleny'],
			['Smoking allowed', 'SMOKING_ALLOWED', 'rules', 'Kouření povoleno'],
			['No smoking', 'NO_SMOKING', 'rules', 'Zákaz kouření'],
			['Events allowed', 'EVENTS_ALLOWED', 'rules', 'Akce povoleny'],
			['Long-term stays allowed', 'LONG_TERM_STAYS', 'rules', 'Dlouhodobé pobyty povoleny'],
			['Smoke alarm', 'SMOKE_ALARM', 'safety', 'Detektor kouře'],
			['Carbon monoxide alarm', 'CO_ALARM', 'safety', 'Detektor oxidu uhelnatého'],
			['Fire extinguisher', 'FIRE_EXTINGUISHER', 'safety', 'Hasicí přístroj'],
			['First aid kit', 'FIRST_AID_KIT', 'safety', 'Lékárnička'],
			['Security cameras outside', 'SECURITY_CAMERAS_OUTSIDE', 'safety', 'Venkovní bezpečnostní kamery'],
			['Smart doorbell', 'SMART_DOORBELL', 'safety', 'Chytrý zvonek'],
			['Emergency lighting', 'EMERGENCY_LIGHTING', 'safety', 'Nouzové osvětlení'],
			['Safe deposit box', 'SAFE_DEPOSIT_BOX', 'safety', 'Bezpečnostní schránka'],
		];

		$existing_ids = [];
		$rows = $wpdb->get_results("SELECT id, code FROM {$t['amenities']}", ARRAY_A);
		foreach ((array) $rows as $row) {
			$existing_ids[(string) $row['code']] = (int) $row['id'];
		}

		foreach ($amenities as $idx => $amenity) {
			$code = (string) $amenity[1];
			$amenity_id = $existing_ids[$code] ?? 0;
			if ($amenity_id <= 0) {
				$wpdb->insert($t['amenities'], [
					'name' => $amenity[0],
					'code' => $code,
					'category' => $amenity[2],
					'sort_order' => ($idx + 1) * 10,
				]);
				$amenity_id = (int) $wpdb->insert_id;
				$existing_ids[$code] = $amenity_id;
			}
			if ($amenity_id > 0) {
				$cs_label = $wpdb->get_row($wpdb->prepare(
					"SELECT id, meta_value FROM {$t['amenity_meta']} WHERE amenity_id=%d AND meta_key=%s AND locale=%s LIMIT 1",
					$amenity_id,
					'label',
					'cs'
				), ARRAY_A);
				if (empty($cs_label['id'])) {
					$wpdb->insert($t['amenity_meta'], [
						'amenity_id' => $amenity_id,
						'meta_key' => 'label',
						'meta_value' => $amenity[3],
						'locale' => 'cs',
					]);
				} elseif ((string) $cs_label['meta_value'] !== (string) $amenity[3]) {
					$wpdb->update(
						$t['amenity_meta'],
						['meta_value' => $amenity[3]],
						['id' => (int) $cs_label['id']]
					);
				}
			}
		}
	}

	/** Basic property facts of an apartment (layout, size, address), or an empty array when none are saved. */
	public static function get_unit_details($unit_id) {
		global $wpdb;
		$t = self::tables();
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['unit_details']} WHERE unit_id=%d", (int) $unit_id), ARRAY_A);
		return is_array($row) ? $row : [];
	}

	/** Replaces the property facts of an apartment. Empty numeric values are stored as NULL so they can be filtered with SQL. */
	public static function save_unit_details($unit_id, array $input) {
		global $wpdb;
		$t = self::tables();
		$unit_id = (int) $unit_id;
		$row = ['unit_id' => $unit_id];
		foreach (['rooms', 'bedrooms', 'bathrooms', 'beds'] as $key) {
			$raw = isset($input[$key]) && is_scalar($input[$key]) ? trim((string) $input[$key]) : '';
			$row[$key] = $raw === '' ? null : min(65535, absint($raw));
		}
		$area_raw = isset($input['area']) && is_scalar($input['area']) ? trim((string) $input['area']) : '';
		$area = $area_raw === '' ? null : min(99999.9, max(0, round((float) $area_raw, 1)));
		$area_unit = isset($input['area_unit']) && $input['area_unit'] === 'ft2' ? 'ft2' : 'm2';
		$row['area'] = $area;
		$row['area_unit'] = $area_unit;
		// Normalized to square meters so searches can compare apartments entered in different units.
		$row['area_m2'] = $area === null ? null : ($area_unit === 'ft2' ? round($area * 0.09290304, 1) : $area);
		$text_limits = ['floor' => 60, 'address_street' => 190, 'address_city' => 120, 'address_zip' => 20];
		foreach ($text_limits as $key => $limit) {
			$raw = isset($input[$key]) && is_scalar($input[$key]) ? (string) $input[$key] : '';
			$row[$key] = mb_substr(sanitize_text_field($raw), 0, $limit);
		}
		$country = isset($input['address_country']) && is_scalar($input['address_country']) ? strtoupper(sanitize_text_field((string) $input['address_country'])) : '';
		$row['address_country'] = ($country !== '' && VSTRB_Countries::is_valid($country)) ? $country : '';
		// $wpdb->replace() writes NULL for null values.
		return $wpdb->replace($t['unit_details'], $row);
	}

	/** IDs of the active amenities assigned to an apartment. */
	public static function get_unit_amenity_ids($unit_id) {
		global $wpdb;
		$t = self::tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom tables with trusted names.
		$ids = $wpdb->get_col($wpdb->prepare("SELECT ua.amenity_id FROM {$t['unit_amenities']} ua INNER JOIN {$t['amenities']} a ON a.id=ua.amenity_id WHERE ua.unit_id=%d AND a.is_active=1", (int) $unit_id));
		return array_map('intval', (array) $ids);
	}

	public static function delete_unit_details($unit_id) {
		global $wpdb;
		$t = self::tables();
		$wpdb->delete($t['unit_details'], ['unit_id' => (int) $unit_id]);
	}

	public static function unit_exists($unit_id) {
		$p = get_post($unit_id);
		return $p && $p->post_type === 'vstrb_unit' && $p->post_status !== 'trash';
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, PluginCheck.Security.DirectDB.UnescapedDBParameter
}

// The daily event is a single event and must schedule its next local-time occurrence after it runs.
add_action('vstrb_staff_departure_notifications_cron', ['VSTRB_DB', 'schedule_staff_notification_cron'], 999);
add_action('init', static function() {
	wp_clear_scheduled_hook('vstrb_payment_balance_cron');
}, 1);
