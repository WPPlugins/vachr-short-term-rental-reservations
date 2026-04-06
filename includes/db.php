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
		];
	}

	public static function activate() {
		self::perform_migration();
		self::migrate();
		self::schedule_cron();
	}

	public static function deactivate() {
		wp_clear_scheduled_hook('vstrb_ical_import_cron');
	}

	public static function schedule_cron() {
		if (!wp_next_scheduled('vstrb_ical_import_cron')) {
			wp_schedule_event(time() + 300, 'hourly', 'vstrb_ical_import_cron');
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
			rule ENUM('per_person_night','per_unit_night','weekend','workday','christmas','new_year','winter','summer','off_season','fixed','single_night') NOT NULL DEFAULT 'per_unit_night',
			operation ENUM('replace','discount_percent','discount_amount','surcharge_percent','surcharge_amount') NOT NULL DEFAULT 'replace',
			price DECIMAL(10,2) NOT NULL DEFAULT 0,
			currency CHAR(3) NOT NULL DEFAULT 'EUR',
			min_nights INT NULL,
			priority INT NOT NULL DEFAULT 100,
			highlight_in_calendar TINYINT(1) NOT NULL DEFAULT 0,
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
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY unit_id (unit_id),
			KEY booking_id (booking_id),
			KEY date_range (date_from, date_to)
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
		$booking_id_idx = $wpdb->get_results("SHOW INDEX FROM {$t['guest_registrations']} WHERE Key_name = 'booking_id'");
		if (empty($booking_id_idx)) {
			$wpdb->query("ALTER TABLE {$t['guest_registrations']} ADD INDEX booking_id (booking_id)");
		}

		// Ensure provider/source columns are VARCHAR(50)
		$wpdb->query("ALTER TABLE {$t['ical_feeds']} MODIFY provider VARCHAR(50) NOT NULL DEFAULT 'other'");
		$wpdb->query("ALTER TABLE {$t['bookings']} MODIFY source VARCHAR(50) NOT NULL DEFAULT 'direct'");
		$wpdb->query("ALTER TABLE {$t['rates']} MODIFY rule ENUM('per_person_night','per_unit_night','weekend','workday','christmas','new_year','winter','summer','off_season','fixed','single_night') NOT NULL DEFAULT 'per_unit_night'");
		$wpdb->query("ALTER TABLE {$t['rates']} MODIFY operation ENUM('replace','discount_percent','discount_amount','surcharge_percent','surcharge_amount') NOT NULL DEFAULT 'replace'");
		$wpdb->query("ALTER TABLE {$t['rates']} ADD COLUMN IF NOT EXISTS highlight_in_calendar TINYINT(1) NOT NULL DEFAULT 0");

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
