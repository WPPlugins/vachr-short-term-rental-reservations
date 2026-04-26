<?php
/**
 * DB initialization and migrations.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

class VSTRB_DB {
	// DB bootstrap/migrations intentionally use direct SQL (custom tables, schema updates).
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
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
			'contact_fields' => $p . 'vstrb_contact_fields',
			'contact_field_meta' => $p . 'vstrb_contact_field_meta',
			'unit_contact_fields' => $p . 'vstrb_unit_contact_fields',
			'booking_meta' => $p . 'vstrb_booking_meta',
			'guest_registrations' => $p . 'vstrb_guest_registrations',
			'invoices' => $p . 'vstrb_invoices',
			'payments' => $p . 'vstrb_payments',
		];
	}

	public static function activate() {
		self::perform_migration();
		self::migrate();
		self::schedule_cron();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook('vstrb_ical_import_cron');
		wp_clear_scheduled_hook('vstrb_arrival_instructions_cron');
		wp_clear_scheduled_hook('vstrb_staff_departure_notifications_cron');
	}

	public static function schedule_cron() {
		if (!wp_next_scheduled('vstrb_ical_import_cron')) {
			wp_schedule_event(time() + 300, 'hourly', 'vstrb_ical_import_cron');
		}
		if (!wp_next_scheduled('vstrb_arrival_instructions_cron')) {
			wp_schedule_event(time() + 600, 'daily', 'vstrb_arrival_instructions_cron');
		}
		if (!wp_next_scheduled('vstrb_staff_departure_notifications_cron')) {
			wp_schedule_event(time() + 900, 'daily', 'vstrb_staff_departure_notifications_cron');
		}
	}

	public static function perform_migration() {
		// No legacy table/name transformations are needed anymore.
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
			pricing_type ENUM('per_stay','per_night','per_person','per_person_night','free') NOT NULL DEFAULT 'per_stay',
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

		$sql[] = "CREATE TABLE {$t['contact_fields']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			field_key VARCHAR(64) NOT NULL,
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
			KEY booking_id (booking_id)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['unit_services']} (
			unit_id BIGINT UNSIGNED NOT NULL,
			service_id BIGINT UNSIGNED NOT NULL,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			is_optional TINYINT(1) NOT NULL DEFAULT 1,
			price_override DECIMAL(10,2) NULL,
			pricing_type ENUM('per_stay','per_night','per_person','per_person_night','free') NULL,
			PRIMARY KEY (unit_id, service_id, currency),
			KEY service_id (service_id)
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
			KEY priority (priority)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['bookings']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			unit_id BIGINT UNSIGNED NOT NULL,
			status ENUM('pending','confirmed','cancelled','blocked') NOT NULL DEFAULT 'pending',
			source VARCHAR(50) NOT NULL DEFAULT 'direct',
			date_from DATE NOT NULL,
			date_to DATE NOT NULL,
			guests INT NOT NULL DEFAULT 1,
			customer_name VARCHAR(190) NULL,
			customer_lastname VARCHAR(190) NULL,
			customer_gender VARCHAR(20) NULL,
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
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY unit_id (unit_id),
			KEY booking_id (booking_id),
			KEY date_range (date_from, date_to)
		) $charset;";

		$sql[] = "CREATE TABLE {$t['invoices']} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			booking_id BIGINT UNSIGNED NOT NULL,
			invoice_number VARCHAR(120) NOT NULL,
			status ENUM('issued','paid','cancelled') NOT NULL DEFAULT 'issued',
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

		foreach ($sql as $q) {
			dbDelta($q);
		}

		// Add source/booking_reference to guest_registrations if missing (migration for existing installs)
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS source VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS booking_reference VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS booking_id BIGINT UNSIGNED NULL");
		// Add street/city/state columns (migration from single address field)
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS street VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS city VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS state VARCHAR(100) NOT NULL DEFAULT ''");
		// Add billing columns (optional invoice data)
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_enabled TINYINT(1) NOT NULL DEFAULT 0");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_name VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_company_id VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_vat_id VARCHAR(64) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_street VARCHAR(190) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_city VARCHAR(100) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_zip VARCHAR(32) NOT NULL DEFAULT ''");
		$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD COLUMN IF NOT EXISTS billing_country VARCHAR(100) NOT NULL DEFAULT ''");
		$booking_id_idx = $wpdb->get_results("SHOW INDEX FROM {$t['guest_registrations']} WHERE Key_name = 'booking_id'");
		if (empty($booking_id_idx)) {
			$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD INDEX booking_id (booking_id)");
		}

		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS booking_id BIGINT UNSIGNED NOT NULL");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS invoice_number VARCHAR(120) NOT NULL");
		$wpdb->query("ALTER TABLE {$t['invoices']} ADD COLUMN IF NOT EXISTS status ENUM('issued','paid','cancelled') NOT NULL DEFAULT 'issued'");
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
	}

	public static function unit_exists($unit_id) {
		$p = get_post($unit_id);
		return $p && $p->post_type === 'vstrb_unit' && $p->post_status !== 'trash';
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
