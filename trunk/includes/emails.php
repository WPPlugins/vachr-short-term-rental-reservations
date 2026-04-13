<?php
/**
 * Email notification templates and logic.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Emails {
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
		if ($booking_services_table === '' || $services_table === '' || $booking_meta_table === '') {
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

		$details = [
			'services' => is_array($services) ? $services : [],
			'meta' => is_array($meta) ? $meta : [],
		];

		wp_cache_set($cache_key, $details, 'vstrb_emails', 300);
		return $details;
	}

	private static function build_summary_block($booking) {
		if (!$booking || empty($booking->id)) {
			return '';
		}

		$details = self::get_booking_details_cached((int) $booking->id);
		$services = $details['services'] ?? [];
		$meta_rows = $details['meta'] ?? [];
		$note = trim(self::safe_text($booking->note ?? ''));

		if (empty($services) && empty($meta_rows) && $note === '') {
			return '';
		}

		$currency_suffix = !empty($booking->currency) ? ' ' . self::safe_text($booking->currency) : '';
		$summary = __("Summary:", 'vachr-short-term-rental-reservations') . "\n";

		if (!empty($services)) {
			$summary .= __("Selected Services:", 'vachr-short-term-rental-reservations') . "\n";
			foreach ($services as $service) {
				$service_name = !empty($service['service_name']) ? self::safe_text($service['service_name']) : sprintf('#%d', (int) ($service['service_id'] ?? 0));
				$qty = number_format_i18n((float) ($service['qty'] ?? 0), 2);
				$price = number_format_i18n((float) ($service['price'] ?? 0), 2);
				$line_total = number_format_i18n((float) ($service['qty'] ?? 0) * (float) ($service['price'] ?? 0), 2);
				$summary .= sprintf('- %s: %s x %s%s = %s%s', $service_name, $qty, $price, $currency_suffix, $line_total, $currency_suffix) . "\n";
			}
		}

		if (!empty($meta_rows)) {
			$summary .= __("Custom Contact Fields:", 'vachr-short-term-rental-reservations') . "\n";
			foreach ($meta_rows as $meta) {
				$key = isset($meta['meta_key']) ? self::safe_text($meta['meta_key']) : '';
				$val = isset($meta['meta_value']) ? self::safe_text($meta['meta_value']) : '';
				if ($key === '' && $val === '') {
					continue;
				}
				$summary .= sprintf('- %s: %s', $key, $val) . "\n";
			}
		}

		if ($note !== '') {
			$summary .= __("Note:", 'vachr-short-term-rental-reservations') . " " . $note . "\n";
		}

		return rtrim($summary);
	}

	public static function notify_admin_new_booking($booking_id) {
		$booking = self::get_booking_cached($booking_id);

		if (!$booking) return;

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

		$unit_title = get_the_title($booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Booking Confirmed: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: %s: customer name */
		$message = sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), $booking->customer_name) . "\n\n";
		$message .= __("Your booking has been confirmed.", 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __("Details:", 'vachr-short-term-rental-reservations') . "\n";
		$message .= __("Unit:", 'vachr-short-term-rental-reservations') . " " . $unit_title . "\n";
		$message .= __("Dates:", 'vachr-short-term-rental-reservations') . " " . $booking->date_from . " to " . $booking->date_to . "\n";
		$message .= __("Total Price:", 'vachr-short-term-rental-reservations') . " " . $booking->total_price . " " . $booking->currency . "\n";
		$summary_block = self::build_summary_block($booking);
		if ($summary_block !== '') {
			$message .= "\n" . $summary_block . "\n";
		}
		$message .= "\n";
		$message .= __("Thank you!", 'vachr-short-term-rental-reservations');

		wp_mail($customer_email, $subject, $message);
	}

	public static function notify_customer_booking_received($booking_id) {
		$booking = self::get_booking_cached($booking_id);

		if (!$booking || empty($booking->customer_email)) return;
		$customer_email = self::safe_email_recipient($booking->customer_email);
		if ($customer_email === '') return;

		$unit_title = get_the_title($booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Booking Received: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: %s: customer name */
		$message = sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), $booking->customer_name) . "\n\n";
		$message .= __('We received your booking request. We look forward to your visit and will contact you soon.', 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __('Details:', 'vachr-short-term-rental-reservations') . "\n";
		$message .= __('Unit:', 'vachr-short-term-rental-reservations') . " " . $unit_title . "\n";
		$message .= __('Dates:', 'vachr-short-term-rental-reservations') . " " . $booking->date_from . " to " . $booking->date_to . "\n";
		$message .= __('Total Price:', 'vachr-short-term-rental-reservations') . " " . $booking->total_price . " " . $booking->currency . "\n";
		$summary_block = self::build_summary_block($booking);
		if ($summary_block !== '') {
			$message .= "\n" . $summary_block . "\n";
		}
		$message .= "\n";
		$message .= __('Thank you!', 'vachr-short-term-rental-reservations');

		wp_mail($customer_email, $subject, $message);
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
		$admin_mail = self::safe_email_recipient(get_option('admin_email'));
		if ($admin_mail === '') return;
		$unit_title = get_the_title($unit_id);
		$count      = count($regs);

		/* translators: %s: apartment title */
		$subject = sprintf(__('New Guest Registration: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: 1: count, 2: apartment title */
		$message = sprintf(_n('New guest registration received for %2$s (%1$d guest)', 'New guest registration received for %2$s (%1$d guests)', $count, 'vachr-short-term-rental-reservations'), $count, $unit_title) . "\n\n";
		$message .= __('Stay:', 'vachr-short-term-rental-reservations') . ' ' . $date_from . ' — ' . $date_to . "\n";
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

	public static function notify_guest_registration_group_received($unit_id, array $ids, $date_from, $date_to, $email) {
		$email = self::safe_email_recipient($email);
		if (!$email) return;
		$regs       = self::get_registrations_by_ids($ids);
		$unit_title = get_the_title($unit_id);
		$count      = count($regs);

		/* translators: %s: apartment title */
		$subject = sprintf(__('Registration Received: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		$message = __('Hello,', 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __('Your registration details have been received. Thank you!', 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __('Unit:', 'vachr-short-term-rental-reservations') . ' ' . $unit_title . "\n";
		$message .= __('Stay:', 'vachr-short-term-rental-reservations') . ' ' . $date_from . ' — ' . $date_to . "\n\n";

		foreach ($regs as $i => $reg) {
			/* translators: %d: guest number */
			$message .= sprintf(__('Guest %d', 'vachr-short-term-rental-reservations'), $i + 1) . ': ' . $reg->first_name . ' ' . $reg->last_name . "\n";
		}

		$message .= "\n" . __('Thank you!', 'vachr-short-term-rental-reservations');
		wp_mail($email, $subject, $message);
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
		$message .= __("Stay:", 'vachr-short-term-rental-reservations') . " " . $reg->date_from . " — " . $reg->date_to . "\n";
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

		$unit_title = get_the_title($reg->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Registration Received: %s', 'vachr-short-term-rental-reservations'), $unit_title);

		/* translators: %s: guest first name */
		$message = sprintf(__("Hello %s,", 'vachr-short-term-rental-reservations'), $reg->first_name) . "\n\n";
		$message .= __("Your registration details have been received. Thank you!", 'vachr-short-term-rental-reservations') . "\n\n";
		$message .= __("Details:", 'vachr-short-term-rental-reservations') . "\n";
		$message .= __("Unit:", 'vachr-short-term-rental-reservations') . " " . $unit_title . "\n";
		$message .= __("Stay:", 'vachr-short-term-rental-reservations') . " " . $reg->date_from . " — " . $reg->date_to . "\n";
		$message .= "\n" . __("Thank you!", 'vachr-short-term-rental-reservations');

		wp_mail($recipient, $subject, $message);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
