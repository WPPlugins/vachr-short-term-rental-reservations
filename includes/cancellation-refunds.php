<?php
/** Automatic payment provider refunds when a direct reservation is cancelled. */
if (!defined('ABSPATH')) exit;

final class VSTRB_Cancellation_Refunds {
	// These operations use the plugin's custom booking/payment tables.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
	const ENABLED_OPTION = 'vstrb_cancellation_refunds_enabled';
	const RULES_OPTION = 'vstrb_cancellation_refund_rules';

	public static function default_rules() {
		return [
			['days' => 10, 'percent' => 100],
		];
	}

	private static function add_total(array &$totals, $currency, $status, $amount) {
		$currency = strtoupper((string) $currency);
		if (!isset($totals[$currency])) $totals[$currency] = ['succeeded' => 0.0, 'pending' => 0.0, 'failed' => 0.0];
		$totals[$currency][$status] += (float) $amount;
	}

	public static function sanitize_rules($rules) {
		if (!is_array($rules)) return [];
		$clean = [];
		foreach ($rules as $rule) {
			if (!is_array($rule) || !isset($rule['days'], $rule['percent']) || !is_numeric($rule['days']) || !is_numeric($rule['percent'])) continue;
			$days = (int) $rule['days'];
			$percent = round((float) $rule['percent'], 2);
			if ($days < 0 || $days > 3650 || $percent < 0 || $percent > 100) continue;
			$clean[$days] = ['days' => $days, 'percent' => $percent];
		}
		$clean = array_values($clean);
		usort($clean, static function($a, $b) { return $b['days'] <=> $a['days']; });
		return array_slice($clean, 0, 20);
	}

	public static function settings() {
		$rules = self::sanitize_rules(get_option(self::RULES_OPTION, self::default_rules()));
		return [
			'enabled' => (int) get_option(self::ENABLED_OPTION, 0) === 1,
			'rules' => $rules,
		];
	}

	private static function resolve_payment_intent(array $payment, $secret) {
		$reference = sanitize_text_field((string) ($payment['provider_reference'] ?? ''));
		if (preg_match('/^pi_[A-Za-z0-9]+$/', $reference)) return $reference;
		$session_id = sanitize_text_field((string) ($payment['gateway_session_id'] ?? ''));
		if (!preg_match('/^cs_[A-Za-z0-9]+$/', $session_id)) return '';
		$response = wp_remote_get('https://api.stripe.com/v1/checkout/sessions/' . rawurlencode($session_id), [
			'timeout' => 20,
			'headers' => ['Authorization' => 'Bearer ' . $secret],
		]);
		if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) >= 300) return '';
		$session = json_decode((string) wp_remote_retrieve_body($response), true);
		if (!is_array($session)) return '';
		$intent = $session['payment_intent'] ?? '';
		if (is_array($intent)) $intent = $intent['id'] ?? '';
		$intent = sanitize_text_field((string) $intent);
		return preg_match('/^pi_[A-Za-z0-9]+$/', $intent) ? $intent : '';
	}

	public static function process_cancelled_booking($booking_id, $cancellation_id, $retry = false) {
		global $wpdb;
		$booking_id = (int) $booking_id;
		$cancellation_id = sanitize_text_field((string) $cancellation_id);
		if ($booking_id <= 0 || $cancellation_id === '') return ['status' => 'invalid_request'];
		$settings = self::settings();
		if (!$retry && !$settings['enabled']) return ['status' => 'disabled', 'refunded' => 0.0, 'currency' => ''];
		if (!$retry && !$settings['rules']) return ['status' => 'no_rules', 'refunded' => 0.0, 'currency' => ''];

		$t = VSTRB_DB::tables();
		$booking = $wpdb->get_row($wpdb->prepare("SELECT id, unit_id, date_from, status, source FROM {$t['bookings']} WHERE id=%d", $booking_id), ARRAY_A);
		if (!$booking || $booking['status'] !== 'cancelled' || strpos((string) $booking['source'], 'ical_') === 0) return ['status' => 'not_eligible', 'refunded' => 0.0, 'currency' => ''];

		$stored_policy = null;
		if ($retry) {
			$stored_policy = $wpdb->get_row($wpdb->prepare("SELECT days_before_checkin, refund_percent FROM {$t['refunds']} WHERE booking_id=%d AND cancellation_id=%s ORDER BY id ASC LIMIT 1", $booking_id, $cancellation_id), ARRAY_A);
		}
		if ($stored_policy) {
			$days = (int) $stored_policy['days_before_checkin'];
			$percent = (float) $stored_policy['refund_percent'];
		} else {
			$timezone = wp_timezone();
			$checkin_time = sanitize_text_field((string) get_post_meta((int) $booking['unit_id'], '_vstrb_checkin', true));
			if (!preg_match('/^\d{1,2}:\d{2}$/', $checkin_time)) $checkin_time = '00:00';
			$checkin = DateTimeImmutable::createFromFormat('!Y-m-d H:i', (string) $booking['date_from'] . ' ' . $checkin_time, $timezone);
			if (!$checkin) return ['status' => 'invalid_checkin', 'refunded' => 0.0, 'currency' => ''];
			$now = current_datetime();
			$days = (int) $now->diff($checkin)->format('%r%a');
			$percent = 0.0;
			foreach ($settings['rules'] as $rule) {
				$deadline = $checkin->modify('-' . (int) $rule['days'] . ' days');
				if ($now <= $deadline) {
					$percent = (float) $rule['percent'];
					break;
				}
			}
		}
		if ($percent <= 0) return ['status' => 'not_eligible', 'days_before_checkin' => $days, 'percent' => 0, 'refunded' => 0.0, 'currency' => ''];

		$stripe_secret = trim((string) get_option('vstrb_payment_stripe_secret_key', ''));
		$mollie_key = trim((string) get_option('vstrb_payment_mollie_api_key', ''));

		$payments = $wpdb->get_results($wpdb->prepare(
			"SELECT id, amount, currency, provider, provider_reference, gateway_session_id FROM {$t['payments']} WHERE booking_id=%d AND provider IN ('stripe','mollie','paypal') AND status IN ('paid','refunded') ORDER BY id ASC",
			$booking_id
		), ARRAY_A);
		if (!is_array($payments) || $wpdb->last_error !== '') return ['status' => 'database_error', 'days_before_checkin' => $days, 'percent' => $percent, 'refunded' => 0.0, 'currency' => ''];
		if (!$payments) return ['status' => 'no_gateway_payment', 'days_before_checkin' => $days, 'percent' => $percent, 'refunded' => 0.0, 'currency' => ''];

		$totals_by_currency = [];
		foreach ($payments as $payment) {
			$payment_id = (int) $payment['id'];
			$provider = sanitize_key((string) $payment['provider']);
			$paid_amount = round((float) $payment['amount'], 2);
			$currency = strtoupper((string) $payment['currency']);
			$provider_reference = sanitize_text_field((string) $payment['provider_reference']);
			$provider_key = $provider === 'stripe' ? $stripe_secret : ($provider === 'mollie' ? $mollie_key : ($provider === 'paypal' && VSTRB_PayPal::is_configured() ? 'configured' : ''));
			if ($paid_amount <= 0 || !in_array($provider, ['stripe', 'mollie', 'paypal'], true)) continue;
			if ($provider === 'stripe') {
				if ($stripe_secret !== '') {
					$provider_reference = self::resolve_payment_intent($payment, $stripe_secret);
					if ($provider_reference === '') continue;
				}
			} elseif ($provider === 'paypal') {
				// provider_reference holds the PayPal capture id.
				if (!preg_match('/^[A-Za-z0-9\-]{5,64}$/', $provider_reference)) continue;
			} elseif (!preg_match('/^tr_[A-Za-z0-9]+$/', $provider_reference)) {
				continue;
			}

			$history = $wpdb->get_results($wpdb->prepare(
				"SELECT status, amount, cancellation_id FROM {$t['refunds']} WHERE payment_id=%d ORDER BY id",
				$payment_id
			), ARRAY_A);
			if (!is_array($history) || $wpdb->last_error !== '') {
				continue;
			}
			$already_refunded = 0.0;
			$has_pending = false;
			foreach ($history as $refund) {
				if ($refund['status'] === 'succeeded') {
					$already_refunded += (float) $refund['amount'];
					if ((string) $refund['cancellation_id'] === $cancellation_id) self::add_total($totals_by_currency, $currency, 'succeeded', $refund['amount']);
				} elseif ($refund['status'] === 'pending') {
					$has_pending = true;
					self::add_total($totals_by_currency, $currency, 'pending', $refund['amount']);
				}
			}
			$target = round($paid_amount * $percent / 100, 2);
			$amount = round(min($paid_amount - $already_refunded, $target - $already_refunded), 2);
			if ($amount <= 0 || $has_pending) continue;
			if ($provider === 'stripe' && VSTRB_Stripe_Amounts::to_minor_units($amount, $currency) <= 0) continue;

			$attempt = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(*) FROM {$t['refunds']} WHERE cancellation_id=%s AND payment_id=%d",
				$cancellation_id,
				$payment_id
			));
			$idempotency_key = hash('sha256', 'vstrb-cancel-refund|' . $cancellation_id . '|' . $payment_id . '|' . $attempt);
			$inserted = $wpdb->insert($t['refunds'], [
				'booking_id' => $booking_id,
				'payment_id' => $payment_id,
				'amount' => number_format($amount, 2, '.', ''),
				'currency' => $currency,
				'status' => 'pending',
				'idempotency_key' => $idempotency_key,
				'cancellation_id' => $cancellation_id,
				'days_before_checkin' => $days,
				'refund_percent' => number_format($percent, 2, '.', ''),
			], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s']);
			if (!$inserted) {
				self::add_total($totals_by_currency, $currency, 'failed', $amount);
				continue;
			}
			$refund_row_id = (int) $wpdb->insert_id;
			if ($provider_key === '') {
				$wpdb->update($t['refunds'], ['status' => 'failed', 'error_code' => $provider . '_not_configured'], ['id' => $refund_row_id], ['%s', '%s'], ['%d']);
				self::add_total($totals_by_currency, $currency, 'failed', $amount);
				continue;
			}
			if ($provider === 'stripe') {
				$response = wp_remote_post('https://api.stripe.com/v1/refunds', [
					'timeout' => 25,
					'headers' => ['Authorization' => 'Bearer ' . $provider_key, 'Idempotency-Key' => $idempotency_key],
					'body' => [
						'payment_intent' => $provider_reference,
						'amount' => (string) VSTRB_Stripe_Amounts::to_minor_units($amount, $currency),
						'reason' => 'requested_by_customer',
						'metadata[booking_id]' => (string) $booking_id,
						'metadata[cancellation_id]' => $cancellation_id,
					],
				]);
			} elseif ($provider === 'paypal') {
				$response = null;
				$paypal = VSTRB_PayPal::request('POST', 'v2/payments/captures/' . rawurlencode($provider_reference) . '/refund', [
					'amount' => ['currency_code' => $currency, 'value' => VSTRB_PayPal::format_amount($amount, $currency)],
					'note_to_payer' => substr(sprintf('Booking #%d cancellation', $booking_id), 0, 255),
					'custom_id' => substr($cancellation_id, 0, 127),
				], substr($idempotency_key, 0, 64));
				if (($paypal['error'] ?? '') === 'paypal_request_failed' || (int) ($paypal['status'] ?? 0) >= 500 || (int) ($paypal['status'] ?? 0) === 429) {
					// Unknown outcome: keep pending, the idempotent retry or webhook resolves it.
					self::add_total($totals_by_currency, $currency, 'pending', $amount);
					continue;
				}
				if (!empty($paypal['error'])) {
					$error_code = sanitize_key((string) ($paypal['issue'] ?: $paypal['error']));
					$wpdb->update($t['refunds'], ['status' => 'failed', 'error_code' => substr($error_code, 0, 100)], ['id' => $refund_row_id], ['%s', '%s'], ['%d']);
					self::add_total($totals_by_currency, $currency, 'failed', $amount);
					continue;
				}
				$provider_status = strtolower(sanitize_key((string) ($paypal['status'] ?? '')));
				$provider_refund_id = sanitize_text_field((string) ($paypal['id'] ?? ''));
				$refund_id_valid = (bool) preg_match('/^[A-Za-z0-9\-]{5,64}$/', $provider_refund_id);
				$refund_status = $provider_status === 'completed' && $refund_id_valid
					? 'succeeded'
					: (in_array($provider_status, ['failed', 'cancelled'], true) ? 'failed' : 'pending');
				$refund_update = ['status' => $refund_status, 'provider_refund_id' => $refund_id_valid ? $provider_refund_id : ''];
				if ($refund_status === 'succeeded') {
					$stored = $wpdb->update($t['refunds'], $refund_update, ['id' => $refund_row_id], ['%s', '%s'], ['%d']);
					if ($stored === false) {
						self::add_total($totals_by_currency, $currency, 'pending', $amount);
						continue;
					}
					$total_refunded = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['refunds']} WHERE payment_id=%d AND status='succeeded'", $payment_id));
					if ($total_refunded >= $paid_amount - 0.009) $wpdb->update($t['payments'], ['status' => 'refunded'], ['id' => $payment_id], ['%s'], ['%d']);
				} else {
					$wpdb->update($t['refunds'], $refund_update, ['id' => $refund_row_id], ['%s', '%s'], ['%d']);
				}
				self::add_total($totals_by_currency, $currency, $refund_status, $amount);
				continue;
			} else {
				$response = wp_remote_request('https://api.mollie.com/v2/payments/' . rawurlencode($provider_reference) . '/refunds', [
					'method' => 'POST',
					'timeout' => 25,
					'headers' => ['Authorization' => 'Bearer ' . $provider_key, 'Accept' => 'application/json', 'Content-Type' => 'application/json', 'Idempotency-Key' => $idempotency_key],
					'body' => wp_json_encode([
						'amount' => ['currency' => $currency, 'value' => number_format($amount, 2, '.', '')],
						'description' => sprintf('Booking #%d cancellation', $booking_id),
						'metadata' => ['booking_id' => (string) $booking_id, 'cancellation_id' => $cancellation_id],
					]),
				]);
			}
			if (is_wp_error($response)) {
				// Keep an unknown outcome pending; the provider may have accepted the request before a timeout.
				self::add_total($totals_by_currency, $currency, 'pending', $amount);
				continue;
			}
			$code = (int) wp_remote_retrieve_response_code($response);
			$body = json_decode((string) wp_remote_retrieve_body($response), true);
			$body = is_array($body) ? $body : [];
			if ($code < 200 || $code >= 300) {
				$error_code = sanitize_key((string) ($body['error']['code'] ?? $body['detail'] ?? $body['title'] ?? $provider . '_error'));
				// Server errors, rate limits, and duplicate-in-progress responses can leave the provider outcome uncertain.
				$uncertain = $code >= 500 || $code === 429 || ($provider === 'mollie' && $code === 409);
				$local_status = $uncertain ? 'pending' : 'failed';
				$wpdb->update($t['refunds'], ['status' => $local_status, 'error_code' => substr($error_code, 0, 100)], ['id' => $refund_row_id], ['%s', '%s'], ['%d']);
				self::add_total($totals_by_currency, $currency, $local_status, $amount);
				continue;
			}
			$provider_status = sanitize_key((string) ($body['status'] ?? ''));
			$provider_refund_id = sanitize_text_field((string) ($body['id'] ?? ''));
			$refund_id_valid = (bool) preg_match('/^re_[A-Za-z0-9]+$/', $provider_refund_id);
			$success_status = $provider === 'stripe' ? 'succeeded' : 'refunded';
			$refund_status = $provider_status === $success_status && $refund_id_valid
				? 'succeeded'
				: (in_array($provider_status, ['failed', 'canceled'], true) ? 'failed' : 'pending');
			$refund_update = ['status' => $refund_status, 'provider_refund_id' => $refund_id_valid ? $provider_refund_id : ''];
			if ($provider === 'stripe') $refund_update['stripe_refund_id'] = $refund_id_valid ? $provider_refund_id : '';
			if ($refund_status === 'succeeded') {
				$stored = $wpdb->update($t['refunds'], $refund_update, ['id' => $refund_row_id], ['%s', '%s', '%s'], ['%d']);
				if ($stored === false) {
					self::add_total($totals_by_currency, $currency, 'pending', $amount);
					continue;
				}
				$total_refunded = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['refunds']} WHERE payment_id=%d AND status='succeeded'", $payment_id));
				if ($total_refunded >= $paid_amount - 0.009) $wpdb->update($t['payments'], ['status' => 'refunded'], ['id' => $payment_id], ['%s'], ['%d']);
				self::add_total($totals_by_currency, $currency, 'succeeded', $amount);
			} else {
				$wpdb->update($t['refunds'], $refund_update, ['id' => $refund_row_id], $provider === 'stripe' ? ['%s', '%s', '%s'] : ['%s', '%s'], ['%d']);
				self::add_total($totals_by_currency, $currency, $refund_status, $amount);
			}
		}

		$booking_row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", $booking_id));
		if ($booking_row) VSTRB_Payment_Service::refresh_booking_payment_state($booking_row);
		$succeeded = $pending = $failed = 0.0;
		foreach ($totals_by_currency as $currency_totals) {
			$succeeded += $currency_totals['succeeded'];
			$pending += $currency_totals['pending'];
			$failed += $currency_totals['failed'];
		}
		$status = $failed > 0 ? 'failed' : ($pending > 0 ? 'pending' : ($succeeded > 0 ? 'succeeded' : 'no_refund_due'));
		return [
			'status' => $status,
			'days_before_checkin' => $days,
			'percent' => $percent,
			'refunded' => round($succeeded, 2),
			'pending' => round($pending, 2),
			'failed' => round($failed, 2),
			'refunds_by_currency' => $totals_by_currency,
			'currency' => count($totals_by_currency) === 1 ? (string) array_key_first($totals_by_currency) : '',
		];
	}

	/** Retrieve Mollie refund state with the site's API key before applying a webhook update. */
	public static function process_mollie_refund_webhook(array $payload) {
		global $wpdb;
		$refund_id = sanitize_text_field((string) ($payload['id'] ?? ''));
		if (!preg_match('/^re_[A-Za-z0-9]+$/', $refund_id)) return new WP_REST_Response(['error' => 'invalid_refund_id'], 400);
		$t = VSTRB_DB::tables();
		$row = $wpdb->get_row($wpdb->prepare("SELECT p.provider_reference FROM {$t['refunds']} r INNER JOIN {$t['payments']} p ON p.id=r.payment_id WHERE r.provider_refund_id=%s AND p.provider='mollie' ORDER BY r.id DESC LIMIT 1", $refund_id), ARRAY_A);
		$payment_reference = sanitize_text_field((string) ($payload['paymentId'] ?? ($row['provider_reference'] ?? '')));
		if (!preg_match('/^tr_[A-Za-z0-9]+$/', $payment_reference)) return new WP_REST_Response(['ok' => true, 'ignored' => true], 200);
		$api_key = trim((string) get_option('vstrb_payment_mollie_api_key', ''));
		if ($api_key === '') return new WP_REST_Response(['error' => 'mollie_not_configured'], 502);
		$response = wp_remote_get('https://api.mollie.com/v2/payments/' . rawurlencode($payment_reference) . '/refunds/' . rawurlencode($refund_id), [
			'timeout' => 20,
			'headers' => ['Authorization' => 'Bearer ' . $api_key, 'Accept' => 'application/json'],
		]);
		if (is_wp_error($response)) return new WP_REST_Response(['error' => 'mollie_request_failed'], 502);
		$code = (int) wp_remote_retrieve_response_code($response);
		$refund = json_decode((string) wp_remote_retrieve_body($response), true);
		if ($code < 200 || $code >= 300 || !is_array($refund)) return new WP_REST_Response(['error' => 'mollie_refund_lookup_failed'], 502);
		$result = VSTRB_Payment_Service::process_mollie_refund_event($refund);
		return new WP_REST_Response($result->get_data(), $result->get_status());
	}

	public static function booking_refunds($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT id, payment_id, amount, currency, status, provider_refund_id, stripe_refund_id, cancellation_id, days_before_checkin, refund_percent, error_code, created_at FROM {$t['refunds']} WHERE booking_id=%d ORDER BY id DESC",
			(int) $booking_id
		), ARRAY_A);
		return is_array($rows) ? $rows : [];
	}

	public static function has_retryable_failures($booking_id, $cancellation_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		return (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$t['refunds']} f WHERE f.booking_id=%d AND f.cancellation_id=%s AND f.status='failed' AND NOT EXISTS (SELECT 1 FROM {$t['refunds']} s WHERE s.payment_id=f.payment_id AND s.cancellation_id=f.cancellation_id AND s.status IN ('pending','succeeded'))",
			(int) $booking_id,
			(string) $cancellation_id
		)) > 0;
	}

	public static function retry_admin() {
		$booking_id = isset($_POST['booking_id']) ? absint($_POST['booking_id']) : 0;
		check_admin_referer('vstrb_retry_cancellation_refunds_' . $booking_id);
		if (!current_user_can('manage_options') || $booking_id <= 0) wp_die(esc_html__('You are not allowed to retry this refund.', 'vachr-short-term-rental-reservations'));
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking = $wpdb->get_row($wpdb->prepare("SELECT id, status, source FROM {$t['bookings']} WHERE id=%d", $booking_id), ARRAY_A);
		$token = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key='cancellation_refund_id' ORDER BY id DESC LIMIT 1", $booking_id));
		if (!$booking || $booking['status'] !== 'cancelled' || strpos((string) $booking['source'], 'ical_') === 0 || !$token || !self::has_retryable_failures($booking_id, (string) $token)) {
			wp_safe_redirect(add_query_arg(['page' => 'vstrb', 'action' => 'edit', 'id' => $booking_id, 'refund_retry' => 'invalid'], admin_url('admin.php')));
			exit;
		}
		$result = self::process_cancelled_booking($booking_id, (string) $token, true);
		$redirect_status = in_array($result['status'] ?? '', ['succeeded', 'no_refund_due'], true) ? 'success' : 'failed';
		wp_safe_redirect(add_query_arg(['page' => 'vstrb', 'action' => 'edit', 'id' => $booking_id, 'refund_retry' => $redirect_status], admin_url('admin.php')));
		exit;
	}
}

final class VSTRB_Stripe_Amounts {
	private static function exponent($currency) {
		$currency = strtoupper((string) $currency);
		return in_array($currency, ['BIF','CLP','DJF','GNF','JPY','KMF','KRW','MGA','PYG','RWF','UGX','VND','VUV','XAF','XOF','XPF'], true) ? 0 : 2;
	}

	public static function to_minor_units($amount, $currency) {
		$exponent = self::exponent($currency);
		return (int) round((float) $amount * (10 ** $exponent));
	}

	public static function from_minor_units($amount, $currency) {
		$exponent = self::exponent($currency);
		return round((float) $amount / (10 ** $exponent), 2);
	}
}
