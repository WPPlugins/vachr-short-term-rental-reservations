<?php
/**
 * Authorized management of existing reservations and price offers.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

class VSTRB_Reservation_Service extends VSTRB_Booking_Service {
	use VSTRB_Offer_Support { booking_meta_value as protected; }

	// Custom-table operations are explicit and transactionally protect occupied nights.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, PluginCheck.Security.DirectDB.UnescapedDBParameter

	public static function list_bookings(array $filters, VSTRB_Actor_Context $actor) {
		global $wpdb;
		if (!$actor->can('bookings.read')) return self::failure('forbidden', 403);
		$per_page = max(1, min(200, (int) ($filters['per_page'] ?? 50)));
		$page = max(1, min(1000000, (int) ($filters['page'] ?? 1)));
		$unit_id = (int) ($filters['unit_id'] ?? 0);
		if ($unit_id > 0 && !$actor->allows_unit($unit_id)) return self::failure('forbidden', 403);
		$units = $actor->get_unit_ids();
		if ($units === []) return new VSTRB_Application_Result(['bookings' => [], 'total' => 0, 'pages' => 0, 'page' => $page, 'per_page' => $per_page]);
		$where = ['1=1'];
		$args = [];
		if ($units !== null) {
			$where[] = 'b.unit_id IN (' . implode(',', array_fill(0, count($units), '%d')) . ')';
			$args = array_merge($args, $units);
		}
		if ($unit_id > 0) { $where[] = 'b.unit_id=%d'; $args[] = $unit_id; }
		foreach (['status', 'source'] as $key) {
			$value = self::sanitize_scalar_text($filters[$key] ?? '');
			if ($value !== '') {
				if ($key === 'status' && !in_array($value, ['pending', 'confirmed', 'blocked', 'cancelled'], true)) return self::failure('invalid_status', 400);
				$where[] = 'b.' . $key . '=%s'; $args[] = $value;
			}
		}
		foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
			$value = self::sanitize_scalar_text($filters[$key] ?? '');
			if ($value !== '') {
				if (!self::is_valid_ymd($value)) return self::failure('invalid_dates', 400);
				// Preserve admin filtering: include ongoing reservations by departure date.
				$where[] = 'b.date_to ' . $operator . ' %s'; $args[] = $value;
			}
		}
		$guest = self::sanitize_scalar_text($filters['guest'] ?? '');
		if ($guest !== '') {
			$where[] = '(b.customer_name LIKE %s OR b.customer_lastname LIKE %s OR b.customer_email LIKE %s)';
			$like = '%' . $wpdb->esc_like($guest) . '%';
			$args = array_merge($args, [$like, $like, $like]);
		}
		$reference = self::sanitize_scalar_text($filters['booking_id'] ?? '');
		if ($reference !== '') {
			$where[] = '(b.id=%d OR b.external_booking_id LIKE %s OR b.ical_uid LIKE %s)';
			$like = '%' . $wpdb->esc_like($reference) . '%';
			$args = array_merge($args, [(int) $reference, $like, $like]);
		}
		$orderby = self::sanitize_scalar_text($filters['orderby'] ?? 'date_from');
		$allowed = ['id', 'status', 'source', 'unit_title', 'date_from', 'date_to', 'customer_name', 'created_at'];
		if (!in_array($orderby, $allowed, true)) $orderby = 'date_from';
		$order = strtoupper(self::sanitize_scalar_text($filters['order'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
		$sort = $orderby === 'unit_title' ? 'p.post_title' : 'b.' . $orderby;
		$t = VSTRB_DB::tables();
		$from = "FROM {$t['bookings']} b LEFT JOIN {$wpdb->posts} p ON p.ID=b.unit_id WHERE " . implode(' AND ', $where);
		$count_query = 'SELECT COUNT(*) ' . $from;
		if ($args) $count_query = $wpdb->prepare($count_query, ...$args);
		$total = $wpdb->get_var($count_query);
		if ($total === null) return self::failure('db_read_failed', 500);
		$query = "SELECT b.*, p.post_title AS unit_title $from ORDER BY $sort $order, b.id $order LIMIT %d OFFSET %d";
		$rows = $wpdb->get_results($wpdb->prepare($query, ...array_merge($args, [$per_page, ($page - 1) * $per_page])), ARRAY_A);
		if (!is_array($rows)) return self::failure('db_read_failed', 500);
		return new VSTRB_Application_Result(['bookings' => $rows, 'total' => (int) $total, 'pages' => (int) ceil((int) $total / $per_page), 'page' => $page, 'per_page' => $per_page]);
	}

	public static function get_booking($booking_id, VSTRB_Actor_Context $actor) {
		global $wpdb;
		$authorized = self::authorized_booking($booking_id, $actor, 'bookings.read');
		if (!$authorized->is_success()) return $authorized;
		$booking = $authorized->get_data()['booking'];
		$t = VSTRB_DB::tables();
		$id = (int) $booking['id'];
		$services = $wpdb->get_results($wpdb->prepare("SELECT bs.service_id, bs.qty, bs.price, s.name AS service_name FROM {$t['booking_services']} bs LEFT JOIN {$t['services']} s ON s.id=bs.service_id WHERE bs.booking_id=%d ORDER BY bs.service_id", $id), ARRAY_A);
		$ages = $wpdb->get_col($wpdb->prepare("SELECT age FROM {$t['booking_child_ages']} WHERE booking_id=%d ORDER BY child_index", $id));
		$payments = $wpdb->get_results($wpdb->prepare("SELECT id, method, provider, status, amount, currency, provider_reference, paid_at FROM {$t['payments']} WHERE booking_id=%d ORDER BY id", $id), ARRAY_A);
		$invoices = $wpdb->get_results($wpdb->prepare("SELECT id, invoice_number, status, total_amount, currency, issued_at, paid_at FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id", $id), ARRAY_A);
		if (!is_array($services) || !is_array($ages) || !is_array($payments) || !is_array($invoices)) return self::failure('db_read_failed', 500);
		$breakdown = json_decode(self::booking_meta_value($id, 'price_breakdown', ''), true);
		return new VSTRB_Application_Result([
			'booking' => $booking, 'services' => $services, 'child_ages' => array_map('intval', $ages),
			'price_breakdown' => is_array($breakdown) ? $breakdown : null,
			'payments' => $payments, 'invoices' => $invoices,
			'payment_summary' => [
				'status' => self::booking_meta_value($id, 'payment_status', ''),
				'currency' => self::booking_meta_value($id, 'payment_currency', $booking['currency']),
				'total_due' => (float) self::booking_meta_value($id, 'payment_total_due', (string) ($booking['total_price'] ?? 0)),
				'paid' => (float) self::booking_meta_value($id, 'payment_amount_paid', '0'),
				'balance_due' => (float) self::booking_meta_value($id, 'payment_balance_due', (string) ($booking['total_price'] ?? 0)),
			],
		]);
	}

	public static function update_booking($booking_id, array $changes, VSTRB_Actor_Context $actor) {
		return self::mutate_booking($booking_id, $changes, $actor, 'bookings.update');
	}

	public static function confirm_booking($booking_id, VSTRB_Actor_Context $actor) {
		return self::mutate_booking($booking_id, ['status' => 'confirmed'], $actor, 'bookings.confirm');
	}

	public static function cancel_booking($booking_id, VSTRB_Actor_Context $actor) {
		return self::mutate_booking($booking_id, ['status' => 'cancelled'], $actor, 'bookings.cancel');
	}

	protected static function booking_child_ages($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$ages = $wpdb->get_col($wpdb->prepare("SELECT age FROM {$t['booking_child_ages']} WHERE booking_id=%d ORDER BY child_index", (int) $booking_id));
		return is_array($ages) ? array_map('intval', $ages) : [];
	}

	protected static function mutate_booking($booking_id, array $changes, VSTRB_Actor_Context $actor, $permission) {
		global $wpdb;
		if (!$actor->can($permission)) return self::failure('forbidden', 403);
		$allowed = ['unit_id', 'status', 'source', 'date_from', 'date_to', 'guests', 'adults', 'children', 'disabled_guests', 'child_ages', 'customer_name', 'customer_lastname', 'customer_gender', 'customer_country', 'customer_email', 'customer_phone', 'note', 'total_price', 'currency', 'external_booking_id', 'services'];
		if (array_diff(array_keys($changes), $allowed)) return self::failure('invalid_fields', 400);
		foreach ($changes as $key => $value) {
			if (!in_array($key, ['services', 'child_ages'], true) && $value !== null && !is_scalar($value)) return self::failure('invalid_fields', 400);
		}
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$current_result = self::authorized_booking($booking_id, $actor, $permission, true);
			if (!$current_result->is_success()) return self::rollback($current_result);
			$current = $current_result->get_data()['booking'];
			$id = (int) $current['id'];
			$imported = strpos((string) $current['source'], 'ical_') === 0;
			if ($imported && array_diff(array_keys($changes), ['note'])) return self::rollback(self::failure('imported_booking_read_only', 409));
			$next = $current;
			foreach ($changes as $key => $value) {
				if (in_array($key, ['services', 'child_ages', 'guests'], true)) continue;
				$next[$key] = $key === 'note' ? sanitize_textarea_field(is_scalar($value) ? (string) $value : '') : self::sanitize_scalar_text($value);
			}
			$next['unit_id'] = (int) $next['unit_id'];
			if (!$actor->allows_unit($next['unit_id'])) return self::rollback(self::failure('forbidden', 403));
			if (!$imported) {
				if (!VSTRB_DB::unit_exists($next['unit_id'])) return self::rollback(self::failure('unit_not_found', 404));
				if (!in_array($next['status'], ['pending', 'confirmed', 'blocked', 'cancelled'], true)) return self::rollback(self::failure('invalid_status', 400));
				if ($next['status'] !== $current['status'] && $next['status'] === 'confirmed' && !$actor->can('bookings.confirm')) return self::rollback(self::failure('forbidden', 403));
				if ($next['status'] !== $current['status'] && $next['status'] === 'cancelled' && !$actor->can('bookings.cancel')) return self::rollback(self::failure('forbidden', 403));
				if (!self::is_valid_ymd($next['date_from']) || !self::is_valid_ymd($next['date_to']) || $next['date_to'] <= $next['date_from']) return self::rollback(self::failure('invalid_dates', 400));
				$next['adults'] = max(1, (int) ($next['adults'] ?? $current['guests']));
				$next['children'] = max(0, (int) ($next['children'] ?? 0));
				if (isset($changes['guests']) && !isset($changes['adults']) && !isset($changes['children'])) {
					$next['children'] = min($next['children'], max(0, (int) $changes['guests'] - 1));
					$next['adults'] = max(1, (int) $changes['guests'] - $next['children']);
				}
				$next['guests'] = $next['adults'] + $next['children'];
				$next['disabled_guests'] = max(0, min($next['guests'], (int) ($next['disabled_guests'] ?? 0)));
				$next['currency'] = strtoupper($next['currency']);
				if (!preg_match('/^[A-Z]{3}$/', $next['currency'])) return self::rollback(self::failure('invalid_currency', 400));
				if (isset($changes['customer_email'])) {
					$next['customer_email'] = self::sanitize_scalar_email($changes['customer_email']);
					if ($changes['customer_email'] !== '' && $next['customer_email'] === '') return self::rollback(self::failure('invalid_email', 400));
				}
				$next['customer_country'] = strtoupper((string) ($next['customer_country'] ?? ''));
				if ($next['customer_country'] !== '' && !VSTRB_Countries::is_valid($next['customer_country'])) return self::rollback(self::failure('invalid_country', 400));
			}
			$pricing_changed = false;
			foreach (['unit_id', 'date_from', 'date_to', 'guests', 'children', 'disabled_guests', 'currency'] as $key) {
				if ((string) ($next[$key] ?? '') !== (string) ($current[$key] ?? '')) $pricing_changed = true;
			}
			$snapshot = null;
			if (!$imported && $next['status'] !== 'cancelled' && ($pricing_changed || $current['status'] === 'cancelled')) self::validate_changed_stay($next, $actor);
			if (!$imported && ($pricing_changed || isset($changes['services']) || array_key_exists('total_price', $changes))) {
				$services = $changes['services'] ?? self::booking_service_ids($id);
				if (!is_array($services)) throw new InvalidArgumentException('invalid_services');
				if (array_key_exists('child_ages', $changes)) $profile_ages = self::sanitize_child_ages($changes['child_ages'], (int) $next['children']);
				elseif ((int) $next['children'] !== (int) $current['children']) $profile_ages = [];
				else $profile_ages = self::booking_child_ages($id);
				$snapshot = self::calculate_price_snapshot($next['unit_id'], $next['date_from'], $next['date_to'], $next['guests'], $next['currency'], $services, self::booking_meta_value($id, 'customer_locale', ''), self::booking_meta_value($id, 'discount_code', ''), ['child_ages' => $profile_ages, 'disabled' => $next['disabled_guests']]);
				if (!is_array($snapshot)) throw new InvalidArgumentException('invalid_dates');
				$snapshot = self::apply_manual_discount_to_snapshot($snapshot, $current['discount_type'] ?? 'none', $current['discount_value'] ?? 0);
				if (array_key_exists('total_price', $changes)) {
					if (!$actor->can('bookings.price_override')) return self::rollback(self::failure('forbidden', 403));
					$total = self::parse_decimal_input($changes['total_price'], null);
					if ($total !== null && (!is_finite($total) || $total < 0)) throw new InvalidArgumentException('invalid_price');
					if ($total !== null) $snapshot = self::apply_total_override($snapshot, $total);
					else throw new InvalidArgumentException('invalid_price');
				}
				$next['total_price'] = $snapshot['total'];
			}
			$occupies = $next['status'] !== 'cancelled';
			$rebuild = !$imported && ((int) $current['unit_id'] !== $next['unit_id'] || $current['date_from'] !== $next['date_from'] || $current['date_to'] !== $next['date_to'] || $current['status'] !== $next['status']);
			if ($rebuild) {
				self::require_write($wpdb->delete(VSTRB_DB::tables()['booking_days'], ['booking_id' => $id], ['%d']));
				if ($occupies) foreach (self::date_range_days($next['date_from'], $next['date_to']) as $day) {
					$t = VSTRB_DB::tables();
					if ($wpdb->query($wpdb->prepare("INSERT INTO {$t['booking_days']} (unit_id, day, booking_id) VALUES (%d,%s,%d)", $next['unit_id'], $day, $id)) === false) return self::rollback(self::failure('date_conflict', 409));
				}
			}
			$update = array_intersect_key($next, array_fill_keys($allowed, true));
			unset($update['services'], $update['child_ages']);
			self::require_write($wpdb->update(VSTRB_DB::tables()['bookings'], $update, ['id' => $id]));
			if ($snapshot) {
				self::save_price_snapshot($id, $snapshot);
				$with_invoice = self::booking_meta_value($id, 'price_offer_include_payment_details', '0') === '1' || self::booking_meta_value($id, 'invoice_number', '') !== '';
				self::refresh_offer_payment_details($id, $next, $snapshot, $with_invoice);
			}
			if (array_key_exists('child_ages', $changes) || (int) ($next['children'] ?? 0) !== (int) ($current['children'] ?? 0)) {
				$t = VSTRB_DB::tables();
				$ages = isset($changes['child_ages']) ? self::sanitize_child_ages($changes['child_ages'], (int) $next['children']) : [];
				if (isset($changes['child_ages']) && count($ages) !== (int) $next['children']) throw new InvalidArgumentException('invalid_child_ages');
				self::require_write($wpdb->delete($t['booking_child_ages'], ['booking_id' => $id]));
				foreach ($ages as $index => $age) self::require_write($wpdb->insert($t['booking_child_ages'], ['booking_id' => $id, 'child_index' => $index, 'age' => $age]));
			}
			if ($next['status'] === 'cancelled' && $current['status'] !== 'cancelled') {
				$cancellation_id = wp_generate_uuid4();
				self::save_meta($id, 'cancellation_refund_id', $cancellation_id);
			}
			self::require_write($wpdb->query('COMMIT'));
		} catch (InvalidArgumentException $e) {
			return self::rollback(self::failure($e->getMessage(), $e->getMessage() === 'unit_closed' ? 409 : 400));
		} catch (Throwable $e) {
			return self::rollback(self::failure('db_write_failed', 500));
		}
		self::invalidate_reservation($id, (int) $current['unit_id'], (int) $next['unit_id']);
		$notify = $next['status'] === 'confirmed' && $current['status'] !== 'confirmed';
		if ($notify) {
			VSTRB_Integration_Events::booking_confirmed($id);
			VSTRB_Emails::notify_customer_confirmed($id);
		}
		$refund = null;
		if ($next['status'] === 'cancelled' && $current['status'] !== 'cancelled') {
			$refund = VSTRB_Cancellation_Refunds::process_cancelled_booking($id, $cancellation_id);
			do_action('vstrb_booking_cancelled', $next, $refund);
		}
		return new VSTRB_Application_Result(['booking' => $next, 'confirmation_notification_requested' => $notify, 'refund' => $refund]);
	}

	public static function update_price_offer($booking_id, array $data, VSTRB_Actor_Context $actor) {
		global $wpdb;
		if (!$actor->can('offers.update')) return self::failure('forbidden', 403);
		$allowed = ['currency', 'guests', 'discount_type', 'discount_value', 'recipient', 'services', 'invoice_language', 'invoice_currency', 'include_payment_details', 'note'];
		if (array_diff(array_keys($data), $allowed)) return self::failure('invalid_fields', 400);
		foreach ($data as $key => $value) {
			if ($key !== 'services' && $value !== null && !is_scalar($value)) return self::failure('invalid_fields', 400);
		}
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($booking_id, $actor, 'offers.update', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$id = (int) $booking['id'];
			$currency = strtoupper(self::sanitize_scalar_text($data['currency'] ?? $booking['currency']));
			if (!in_array($currency, self::get_available_currencies(), true)) return self::rollback(self::failure('invalid_currency', 400));
			$guests = max(1, (int) ($data['guests'] ?? $booking['guests']));
			$type = self::sanitize_scalar_text($data['discount_type'] ?? $booking['discount_type'] ?? 'none');
			$value = self::parse_decimal_input($data['discount_value'] ?? $booking['discount_value'] ?? 0, null);
			if (!in_array($type, ['none', 'percent', 'amount'], true) || $value === null || !is_finite($value) || $value < 0) return self::rollback(self::failure('invalid_discount', 400));
			$recipient = self::sanitize_scalar_text($data['recipient'] ?? '');
			if ($recipient !== '' && !self::sanitize_scalar_email($recipient)) return self::rollback(self::failure('invalid_email', 400));
			$services = $data['services'] ?? self::booking_service_ids($id);
			if (!is_array($services)) return self::rollback(self::failure('invalid_services', 400));
			$children = min(max(0, (int) ($booking['children'] ?? 0)), $guests - 1);
			$disabled_guests = max(0, min($guests, (int) ($booking['disabled_guests'] ?? 0)));
			$profile_ages = $children === (int) ($booking['children'] ?? 0) ? self::booking_child_ages($id) : [];
			$snapshot = self::calculate_price_snapshot((int) $booking['unit_id'], $booking['date_from'], $booking['date_to'], $guests, $currency, $services, self::booking_meta_value($id, 'customer_locale', ''), self::booking_meta_value($id, 'discount_code', ''), ['child_ages' => $profile_ages, 'disabled' => $disabled_guests]);
			if (!is_array($snapshot)) return self::rollback(self::failure('invalid_dates', 400));
			$snapshot = self::apply_manual_discount_to_snapshot($snapshot, $type, $value);
			$update = ['total_price' => $snapshot['total'], 'currency' => $currency, 'guests' => $guests, 'adults' => $guests - $children, 'children' => $children, 'disabled_guests' => $disabled_guests, 'discount_type' => $type, 'discount_value' => $value];
			self::require_write($wpdb->update(VSTRB_DB::tables()['bookings'], $update, ['id' => $id]));
			self::save_price_snapshot($id, $snapshot);
			if ($children !== (int) ($booking['children'] ?? 0)) self::require_write($wpdb->delete(VSTRB_DB::tables()['booking_child_ages'], ['booking_id' => $id]));
			foreach (['invoice_language', 'invoice_currency'] as $key) {
				if (array_key_exists($key, $data)) {
					$val = $key === 'invoice_language' ? self::sanitize_invoice_language(self::sanitize_scalar_text($data[$key])) : strtoupper(self::sanitize_scalar_text($data[$key]));
					if ($key === 'invoice_currency' && !in_array($val, self::get_available_currencies(), true)) throw new InvalidArgumentException('invalid_currency');
					self::save_meta($id, $key, $val);
				}
			}
			$include = array_key_exists('include_payment_details', $data) ? !empty($data['include_payment_details']) : self::booking_meta_value($id, 'price_offer_include_payment_details', '0') === '1';
			self::save_meta($id, 'price_offer_include_payment_details', $include ? '1' : '0');
			$existing_invoice = self::booking_meta_value($id, 'invoice_number', '') !== '';
			if ($include || $existing_invoice || self::booking_meta_value($id, 'payment_total_due', '') !== '') self::refresh_offer_payment_details($id, array_merge($booking, $update), $snapshot, $include || $existing_invoice);
			if (array_key_exists('note', $data)) self::save_meta($id, 'price_offer_note', sanitize_textarea_field(is_scalar($data['note']) ? (string) $data['note'] : ''));
			if (array_key_exists('recipient', $data)) self::save_meta($id, 'price_offer_recipient', $recipient);
			self::save_meta($id, 'price_offer_updated_at', current_time('mysql'));
			self::require_write($wpdb->query('COMMIT'));
		} catch (InvalidArgumentException $e) {
			return self::rollback(self::failure($e->getMessage(), 400));
		} catch (Throwable $e) {
			return self::rollback(self::failure('db_write_failed', 500));
		}
		self::invalidate_reservation($id, (int) $booking['unit_id'], (int) $booking['unit_id']);
		return new VSTRB_Application_Result(['booking' => array_merge($booking, $update), 'price_breakdown' => $snapshot]);
	}

	public static function send_price_offer($booking_id, VSTRB_Actor_Context $actor, $recipient = '') {
		$authorized = self::authorized_booking($booking_id, $actor, 'offers.send');
		if (!$authorized->is_success()) return $authorized;
		$booking = $authorized->get_data()['booking'];
		$recipient = self::sanitize_scalar_text($recipient);
		if ($recipient === '') $recipient = self::booking_meta_value((int) $booking['id'], 'price_offer_recipient', '') ?: ($booking['customer_email'] ?? '');
		if (!self::sanitize_scalar_email($recipient)) return self::failure('invalid_email', 400);
		if (!VSTRB_Emails::notify_customer_price_offer((int) $booking['id'], $recipient)) return self::failure('email_send_failed', 502);
		return new VSTRB_Application_Result(['booking_id' => (int) $booking['id'], 'sent' => true, 'recipient' => $recipient]);
	}

	protected static function authorized_booking($booking_id, VSTRB_Actor_Context $actor, $permission, $lock = false) {
		global $wpdb;
		if (!$actor->can($permission)) return self::failure('forbidden', 403);
		$t = VSTRB_DB::tables();
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d" . ($lock ? ' FOR UPDATE' : ''), (int) $booking_id), ARRAY_A);
		if ($wpdb->last_error !== '') return self::failure('db_read_failed', 500);
		if (!$row) return self::failure('booking_not_found', 404);
		if (!$actor->allows_unit((int) $row['unit_id'])) return self::failure('forbidden', 403);
		return new VSTRB_Application_Result(['booking' => $row]);
	}

	protected static function validate_changed_stay(array $booking, VSTRB_Actor_Context $actor) {
		$unit = (int) $booking['unit_id'];
		if (get_post_meta($unit, '_vstrb_is_paused', true)) throw new InvalidArgumentException('unit_paused');
		if (self::has_closed_calendar_date($unit, $booking['date_from'], $booking['date_to'])) throw new InvalidArgumentException('unit_closed');
		$capacity = (int) get_post_meta($unit, '_vstrb_capacity', true);
		if ($capacity > 0 && $booking['guests'] > $capacity) throw new InvalidArgumentException('guest_capacity_violation');
		$nights = count(self::date_range_days($booking['date_from'], $booking['date_to']));
		$min = VSTRB_Booking_Service::minimum_stay_for_date($unit, $booking['date_from']);
		$max = (int) get_post_meta($unit, '_vstrb_max_stay', true);
		if (!$actor->can('bookings.override_min_stay') && $min > 0 && $nights < $min) throw new InvalidArgumentException('min_stay_violation');
		if ($max > 0 && $nights > $max) throw new InvalidArgumentException('max_stay_violation');
	}

	protected static function apply_total_override(array $snapshot, $total) {
		$delta = round((float) $snapshot['total'] - $total, 2);
		if ($delta > 0) {
			$snapshot['discount_total'] = round((float) ($snapshot['discount_total'] ?? 0) + $delta, 2);
			$snapshot['discount_lines'][] = ['label' => __('Manual discount', 'vachr-short-term-rental-reservations'), 'amount' => $delta];
		} elseif ($delta < 0) {
			$snapshot['surcharge_total'] = round((float) ($snapshot['surcharge_total'] ?? 0) - $delta, 2);
			$snapshot['surcharge_lines'][] = ['label' => __('Surcharge', 'vachr-short-term-rental-reservations'), 'amount' => -$delta];
		}
		$snapshot['total'] = round($total, 2);
		$snapshot['total_with_deposit'] = round($total + (float) ($snapshot['refundable_deposit'] ?? 0), 2);
		return $snapshot;
	}

	protected static function save_price_snapshot($booking_id, array $snapshot) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		self::require_write($wpdb->delete($t['booking_services'], ['booking_id' => $booking_id]));
		foreach ($snapshot['services'] ?? [] as $line) self::require_write($wpdb->insert($t['booking_services'], ['booking_id' => $booking_id, 'service_id' => (int) $line['id'], 'qty' => (float) $line['qty'], 'price' => (float) $line['unit_price']]));
		self::save_meta($booking_id, 'price_breakdown', wp_json_encode($snapshot));
		self::save_meta($booking_id, 'refundable_deposit', number_format((float) ($snapshot['refundable_deposit'] ?? 0), 2, '.', ''));
		self::save_meta($booking_id, 'total_with_deposit', number_format((float) ($snapshot['total_with_deposit'] ?? $snapshot['total']), 2, '.', ''));
	}

	protected static function refresh_offer_payment_details($id, array $booking, array $snapshot, $with_invoice = true) {
		global $wpdb;
		$total_due = (int) get_option('vstrb_payment_include_refundable_deposit', 0) === 1 ? $snapshot['total_with_deposit'] : $snapshot['total'];
		$schedule = VSTRB_Payment_Schedule::amount((int) $booking['unit_id'], $booking['date_from'], $total_due);
		self::save_meta($id, 'payment_initial_amount_due', number_format($schedule['amount'], 2, '.', ''));
		self::save_meta($id, 'payment_schedule_percent', number_format($schedule['percent'], 2, '.', ''));
		if ($with_invoice) {
			if (self::ensure_offer_invoice_number($id, $snapshot['total'], $booking['currency'], $schedule['amount']) === '') throw new RuntimeException('db_write_failed');
		} else {
			self::save_meta($id, 'payment_currency', $booking['currency']);
			self::save_meta($id, 'payment_amount_due', number_format($schedule['amount'], 2, '.', ''));
		}
		$currency = self::booking_meta_value($id, 'payment_currency', $booking['currency']);
		$initial = (float) self::booking_meta_value($id, 'payment_amount_due', (string) $schedule['amount']);
		$converted_total = (float) $total_due;
		if ($currency !== $booking['currency']) {
			$stored_rate = self::parse_decimal_input(self::booking_meta_value($id, 'invoice_exchange_rate', ''), null);
			$stored_source = self::booking_meta_value($id, 'invoice_source_currency', '');
			$stored_target = self::booking_meta_value($id, 'invoice_exchange_target_currency', '');
			$converted_total = $stored_rate > 0 && $stored_source === $booking['currency'] && $stored_target === $currency
				? round($total_due * $stored_rate, 2)
				: self::convert_price_by_rate($total_due, $booking['currency'], $currency, self::get_currency_rates_map());
			if ($converted_total === null) throw new RuntimeException('invalid_exchange_rate');
		}
		$t = VSTRB_DB::tables();
		$payments = $wpdb->get_results($wpdb->prepare("SELECT p.currency, SUM(p.amount - COALESCE(r.amount_refunded,0)) AS amount FROM {$t['payments']} p LEFT JOIN (SELECT payment_id, SUM(amount) AS amount_refunded FROM {$t['refunds']} WHERE status='succeeded' GROUP BY payment_id) r ON r.payment_id=p.id WHERE p.booking_id=%d AND p.status IN ('paid','refunded') GROUP BY p.currency", $id), ARRAY_A);
		if (!is_array($payments)) throw new RuntimeException('db_read_failed');
		$paid = 0.0;
		foreach ($payments as $payment) {
			$amount = (float) $payment['amount'];
			$from = strtoupper($payment['currency']);
			if ($from !== $currency) {
				$rate = self::parse_decimal_input(self::booking_meta_value($id, 'invoice_exchange_rate', ''), null);
				$source = self::booking_meta_value($id, 'invoice_source_currency', '');
				$target = self::booking_meta_value($id, 'invoice_exchange_target_currency', '');
				if ($rate > 0 && $source === $from && $target === $currency) $amount = round($amount * $rate, 2);
				elseif ($rate > 0 && $source === $currency && $target === $from) $amount = round($amount / $rate, 2);
				else $amount = self::convert_price_by_rate($amount, $from, $currency, self::get_currency_rates_map());
				if ($amount === null) throw new RuntimeException('invalid_exchange_rate');
			}
			$paid += $amount;
		}
		$paid = round($paid, 2);
		self::save_meta($id, 'payment_initial_amount_due', number_format($initial, 2, '.', ''));
		self::save_meta($id, 'payment_total_due', number_format($converted_total, 2, '.', ''));
		self::save_meta($id, 'payment_amount_paid', number_format($paid, 2, '.', ''));
		$pending_status = self::booking_meta_value($id, 'payment_status', 'pending_manual');
		if (in_array($pending_status, ['paid', 'partially_paid'], true)) $pending_status = 'pending_manual';
		self::save_meta($id, 'payment_status', $paid >= $converted_total - 0.009 ? 'paid' : ($paid > 0 ? 'partially_paid' : $pending_status));
		self::save_meta($id, 'payment_amount_due', number_format(max(0, $initial - $paid), 2, '.', ''));
		self::save_meta($id, 'payment_balance_due', number_format(max(0, $converted_total - $paid), 2, '.', ''));
		if ($with_invoice && self::booking_meta_value($id, 'invoice_status', '') !== 'cancelled') {
			$status = $paid >= $converted_total - 0.009 ? 'paid' : 'issued';
			self::save_meta($id, 'invoice_status', $status);
			self::require_write($wpdb->update($t['invoices'], ['status' => $status], ['booking_id' => $id]));
		}
	}

	protected static function save_meta($id, $key, $value) {
		self::require_write(self::booking_meta_upsert($id, $key, $value));
	}

	protected static function require_write($result) {
		if ($result === false) throw new RuntimeException('db_write_failed');
	}

	protected static function invalidate_reservation($id, $old_unit, $new_unit) {
		VSTRB_Emails::invalidate_booking_cache($id);
		foreach (array_unique([$old_unit, $new_unit]) as $unit) {
			$key = 'vstrb_v_' . $unit;
			if (wp_cache_get($key, 'vstrb_calendar') === false) wp_cache_set($key, 2, 'vstrb_calendar', 3600);
			else wp_cache_incr($key, 1, 'vstrb_calendar');
		}
	}

	protected static function failure($code, $status) {
		return new VSTRB_Application_Result(['error' => $code], $status);
	}

	protected static function rollback(VSTRB_Application_Result $result) {
		global $wpdb;
		$wpdb->query('ROLLBACK');
		return $result;
	}
}
