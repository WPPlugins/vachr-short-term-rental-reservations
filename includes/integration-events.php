<?php
/** Platform-neutral integration events for confirmed bookings and payments. */
if (!defined('ABSPATH')) exit;

class VSTRB_Integration_Events {
	private static function dispatch($hook, array $event) {
		try {
			do_action($hook, $event);
		} catch (Throwable $e) {
			if (defined('WP_DEBUG') && WP_DEBUG) error_log(sprintf('[Vachr] Integration callback for %s failed: %s', $hook, $e->getMessage()));
		}
	}

	private static function booking_data($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking = $wpdb->get_row($wpdb->prepare(
			"SELECT id, unit_id, status, source, date_from, date_to, guests, total_price, currency FROM {$t['bookings']} WHERE id=%d",
			(int) $booking_id
		), ARRAY_A);
		if (!is_array($booking)) return [];
		return [
			'booking_id' => (int) $booking['id'],
			'unit_id' => (int) $booking['unit_id'],
			'status' => (string) $booking['status'],
			'source' => (string) $booking['source'],
			'date_from' => (string) $booking['date_from'],
			'date_to' => (string) $booking['date_to'],
			'guests' => (int) $booking['guests'],
			'total' => (float) $booking['total_price'],
			'currency' => (string) $booking['currency'],
		];
	}

	public static function booking_created($booking_id) {
		$event = self::booking_data($booking_id);
		if ($event) self::dispatch('vstrb_booking_created', $event);
	}

	public static function booking_confirmed($booking_id) {
		$event = self::booking_data($booking_id);
		if ($event && ($event['status'] ?? '') === 'confirmed') self::dispatch('vstrb_booking_confirmed', $event);
	}

	/** Emit after the payment row and booking payment summary have committed. */
	public static function payment_recorded($booking_id, $payment_id, $previous_paid = 0) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$payment = $wpdb->get_row($wpdb->prepare(
			"SELECT id, booking_id, amount, currency, provider, method, status, paid_at FROM {$t['payments']} WHERE id=%d AND booking_id=%d",
			(int) $payment_id, (int) $booking_id
		), ARRAY_A);
		if (!is_array($payment) || ($payment['status'] ?? '') !== 'paid') return;
		$booking = $wpdb->get_row($wpdb->prepare(
			"SELECT id, unit_id, status, source, date_from, date_to, guests, total_price, currency FROM {$t['bookings']} WHERE id=%d",
			(int) $booking_id
		), ARRAY_A);
		if (!is_array($booking)) return;
		$summary = $wpdb->get_results($wpdb->prepare(
			"SELECT meta_key, meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key IN ('payment_amount_paid','payment_balance_due','payment_status') ORDER BY id",
			(int) $booking_id
		), ARRAY_A);
		$state = [];
		foreach ((array) $summary as $row) $state[$row['meta_key']] = (string) $row['meta_value'];
		$current_paid = (float) ($state['payment_amount_paid'] ?? 0);
		$balance_due = (float) ($state['payment_balance_due'] ?? 0);
		$previous_paid = (float) $previous_paid;
		$kind = $previous_paid > 0.009
			? ($balance_due <= 0.009 ? 'balance' : 'installment')
			: ($balance_due <= 0.009 ? 'full' : 'deposit');
		$event = [
			'booking_id' => (int) $booking['id'],
			'payment_id' => (int) $payment['id'],
			'payment_kind' => $kind,
			'amount' => (float) $payment['amount'],
			'currency' => (string) $payment['currency'],
			'provider' => (string) $payment['provider'],
			'method' => (string) $payment['method'],
			'paid_at' => (string) $payment['paid_at'],
			'payment_status' => (string) ($state['payment_status'] ?? ''),
			'paid_total' => $current_paid,
			'balance_due' => $balance_due,
			'booking_status' => (string) $booking['status'],
			'booking_source' => (string) $booking['source'],
			'unit_id' => (int) $booking['unit_id'],
			'date_from' => (string) $booking['date_from'],
			'date_to' => (string) $booking['date_to'],
			'guests' => (int) $booking['guests'],
			'booking_total' => (float) $booking['total_price'],
			'booking_currency' => (string) $booking['currency'],
		];
		self::dispatch('vstrb_payment_recorded', $event);
	}
}
