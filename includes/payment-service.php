<?php
/** Authorized payment and invoice operations shared by admin, jobs and API adapters. */
if (!defined('ABSPATH')) exit;

class VSTRB_Payment_Service extends VSTRB_Reservation_Service {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

	public static function get_payment_summary($booking_id, VSTRB_Actor_Context $actor) {
		$authorized = self::authorized_booking($booking_id, $actor, 'payments.read');
		if (!$authorized->is_success()) return $authorized;
		try {
			$booking = $authorized->get_data()['booking'];
			$summary = self::summary_data($booking);
			global $wpdb;
			$t = VSTRB_DB::tables();
			$payments = $wpdb->get_results($wpdb->prepare("SELECT p.id, p.invoice_id, p.method, p.provider, p.status, p.amount, p.currency, p.provider_reference, p.paid_at, COALESCE(r.amount_refunded,0) AS amount_refunded FROM {$t['payments']} p LEFT JOIN (SELECT payment_id, SUM(amount) AS amount_refunded FROM {$t['refunds']} WHERE status='succeeded' GROUP BY payment_id) r ON r.payment_id=p.id WHERE p.booking_id=%d ORDER BY p.id", (int) $booking['id']), ARRAY_A);
			if (!is_array($payments)) throw new RuntimeException('db_read_failed');
			$refunds = VSTRB_Cancellation_Refunds::booking_refunds((int) $booking['id']);
			return new VSTRB_Application_Result(['booking_id' => (int) $booking['id'], 'summary' => $summary, 'payments' => $payments, 'refunds' => $refunds]);
		} catch (InvalidArgumentException $e) { return self::failure($e->getMessage(), 400); }
		catch (Throwable $e) { return self::failure('db_read_failed', 500); }
	}

	/** Options are trusted application configuration, never client input. */
	public static function record_payment($booking_id, array $data, VSTRB_Actor_Context $actor, array $options = []) {
		global $wpdb;
		if (!$actor->can('payments.record')) return self::failure('forbidden', 403);
		if (array_diff(array_keys($data), ['amount', 'currency', 'provider', 'method', 'reference', 'idempotency_key', 'gateway_session_id', 'gateway_details'])) return self::failure('invalid_fields', 400);
		foreach ($data as $key => $value) if ($key !== 'gateway_details' && $value !== null && !is_scalar($value)) return self::failure('invalid_fields', 400);
		$own_transaction = empty($options['in_transaction']);
		if ($own_transaction && $wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($booking_id, $actor, 'payments.record', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$id = (int) $booking['id'];
			$t = VSTRB_DB::tables();
			$provider = self::sanitize_scalar_text($data['provider'] ?? 'manual') ?: 'manual';
			$reference = self::sanitize_scalar_text($data['reference'] ?? '');
			$key = self::sanitize_scalar_text($data['idempotency_key'] ?? '');
			if ($key === '' && in_array($provider, self::gateway_providers(), true)) $key = $reference;
			if (strlen($provider) > 64 || strlen($reference) > 190 || strlen($key) > 190) throw new InvalidArgumentException('invalid_payment_identity');
			$summary = self::summary_data($booking);
			$previous_paid = (float) $summary['paid'];
			$currency = strtoupper(self::sanitize_scalar_text($data['currency'] ?? '')) ?: $summary['currency'];
			if (!preg_match('/^[A-Z]{3}$/', $currency)) throw new InvalidArgumentException('invalid_currency');
			$explicit_amount = array_key_exists('amount', $data) && $data['amount'] !== null;
			$amount = $explicit_amount ? self::parse_decimal_input($data['amount'], null) : self::convert_amount($id, $summary['balance_due'], $summary['currency'], $currency);
			if ($amount === null || !is_finite($amount) || $amount < 0 || ($explicit_amount && $amount <= 0)) throw new InvalidArgumentException('invalid_amount');
			$amount = round($amount, 2);
			if ($explicit_amount && $amount <= 0) throw new InvalidArgumentException('invalid_amount');
			$method = self::sanitize_scalar_text($data['method'] ?? (in_array($provider, self::gateway_providers(), true) ? 'card' : (in_array($provider, ['bank_transfer', 'bank_email'], true) ? 'bank_transfer' : ($provider === 'cash' ? 'cash' : 'manual'))));
			if (!in_array($method, ['manual', 'cash', 'bank_transfer', 'card'], true)) throw new InvalidArgumentException('invalid_payment_method');
			$session = self::sanitize_scalar_text($data['gateway_session_id'] ?? '');
			if (strlen($session) > 190) throw new InvalidArgumentException('invalid_payment_identity');
			// The claim includes the original request amount: an omitted amount stays stable on retries.
			$hash = hash('sha256', wp_json_encode([$id, $explicit_amount ? number_format($amount, 2, '.', '') : 'outstanding', $currency, $method, $reference]));
			$event_key = $key !== '' ? hash('sha256', $provider . ':receipt:' . $key) : '';
			if ($event_key !== '' && !self::claim_event($event_key, $provider, $key, $id, $hash)) {
				self::attach_verified_details($id, $provider, $reference, $session, $options);
				if ($own_transaction) self::require_write($wpdb->query('COMMIT'));
				if ($own_transaction) VSTRB_Emails::invalidate_booking_cache($id);
				return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'duplicate' => true, 'summary' => $summary]);
			}
			// Backfill idempotency for receipts written before the event ledger existed.
			$existing = null;
			if (in_array($provider, self::gateway_providers(), true) && $reference !== '') {
				$existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['payments']} WHERE booking_id=%d AND provider=%s AND provider_reference=%s ORDER BY id DESC LIMIT 1", $id, $provider, $reference), ARRAY_A);
				if ($existing && in_array($existing['status'], ['paid', 'refunded'], true)) {
					if ((float) $existing['amount'] !== $amount || $existing['currency'] !== $currency) throw new InvalidArgumentException('payment_identity_conflict');
					if ($event_key !== '') self::require_write($wpdb->update($t['payment_events'], ['payment_id' => (int) $existing['id']], ['event_key' => $event_key]));
					self::attach_verified_details($id, $provider, $reference, $session, $options);
					if ($own_transaction) self::require_write($wpdb->query('COMMIT'));
					return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'duplicate' => true, 'summary' => $summary]);
				}
			}
			if ($amount <= 0) {
				$summary = self::sync_payment_state($booking);
				if ($own_transaction) self::require_write($wpdb->query('COMMIT'));
				return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'unchanged' => true, 'summary' => $summary]);
			}
			// Validate conversion before recording evidence; keep the actual received amount, including overpayments.
			self::convert_amount($id, $amount, $currency, $summary['currency']);
			$details = self::sanitize_payment_gateway_details(is_array($data['gateway_details'] ?? null) ? $data['gateway_details'] : []);
			$invoice_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id DESC LIMIT 1", $id));
			$receipt = array_merge($details, [
				'booking_id' => $id, 'invoice_id' => $invoice_id ?: null, 'method' => $method,
				'provider' => $provider, 'status' => 'paid', 'amount' => number_format($amount, 2, '.', ''),
				'currency' => $currency, 'provider_reference' => $reference, 'gateway_session_id' => $session,
				'paid_at' => $options['paid_at'] ?? current_time('mysql'),
			]);
			$receipt = array_filter($receipt, static function ($value, $field) { return !in_array($field, ['gateway_created_at', 'gateway_paid_at'], true) || $value !== null; }, ARRAY_FILTER_USE_BOTH);
			if (!$existing && $session !== '') $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['payments']} WHERE booking_id=%d AND provider=%s AND gateway_session_id=%s ORDER BY id DESC LIMIT 1", $id, $provider, $session), ARRAY_A);
			if ($existing && in_array($existing['status'], ['paid', 'refunded'], true)) throw new InvalidArgumentException('payment_identity_conflict');
			if (!$existing) $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['payments']} WHERE booking_id=%d AND status='pending' AND provider_reference='' AND gateway_session_id='' AND provider=%s ORDER BY id DESC LIMIT 1", $id, $provider), ARRAY_A);
			if ($existing) {
				$payment_id = (int) $existing['id'];
				self::require_write($wpdb->update($t['payments'], $receipt, ['id' => $payment_id]));
			} else {
				self::require_write($wpdb->insert($t['payments'], $receipt));
				$payment_id = (int) $wpdb->insert_id;
			}
			if ($event_key !== '') self::require_write($wpdb->update($t['payment_events'], ['payment_id' => $payment_id], ['event_key' => $event_key]));
			self::save_meta($id, 'payment_provider', $provider);
			self::save_meta($id, 'payment_amount', number_format($amount, 2, '.', ''));
			if ($reference !== '') self::save_meta($id, 'payment_reference', $reference);
			if ($session !== '') self::save_meta($id, 'payment_gateway_session_id', $session);
			if (in_array($provider, self::gateway_providers(), true) && $reference !== '') self::save_meta($id, 'payment_gateway_intent_id', $reference);
			if (self::booking_meta_value($id, 'payment_auto_charge_balance_consent', '0') === '1' && is_array($options['saved_method'] ?? null)) {
				foreach (['stripe_customer_id', 'stripe_payment_method_id', 'mollie_customer_id'] as $field) {
					$value = self::sanitize_scalar_text($options['saved_method'][$field] ?? '');
					if ($value !== '') self::save_meta($id, $field, $value);
				}
			}
			$summary = self::sync_payment_state($booking, $receipt['paid_at']);
			$booking_confirmed = (int) get_option('vstrb_payment_autoconfirm_on_paid', 1) === 1 && $booking['status'] === 'pending';
			if ($booking_confirmed) self::require_write($wpdb->update($t['bookings'], ['status' => 'confirmed'], ['id' => $id]));
			if ($own_transaction) {
				self::require_write($wpdb->query('COMMIT'));
				self::invalidate_reservation($id, (int) $booking['unit_id'], (int) $booking['unit_id']);
				VSTRB_Integration_Events::payment_recorded($id, $payment_id, $previous_paid);
				if ($booking_confirmed) VSTRB_Integration_Events::booking_confirmed($id);
				VSTRB_Emails::notify_customer_payment_received($id, $payment_id);
			}
			return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'payment_id' => $payment_id, 'duplicate' => false, 'summary' => $summary]);
		} catch (InvalidArgumentException $e) {
			$code = $e->getMessage();
			return self::rollback(self::failure($code, in_array($code, ['payment_identity_conflict', 'idempotency_conflict'], true) ? 409 : 400));
		} catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
	}

	/** Only verified provider adapters may grant payments.events. */
	public static function process_payment_event(array $event, VSTRB_Actor_Context $actor) {
		if (!$actor->can('payments.events')) return self::failure('forbidden', 403);
		foreach ($event as $field => $value) {
			if (in_array($field, ['gateway_details', 'saved_method'], true)) {
				if (!is_array($value)) return self::failure('invalid_fields', 400);
			} elseif ($value !== null && !is_scalar($value)) return self::failure('invalid_fields', 400);
		}
		$provider = self::sanitize_scalar_text($event['provider'] ?? '');
		$status = self::sanitize_scalar_text($event['status'] ?? '');
		$reference = self::sanitize_scalar_text($event['reference'] ?? '');
		$key = self::sanitize_scalar_text($event['event_id'] ?? '') ?: $reference;
		if (!in_array($provider, array_merge(self::gateway_providers(), ['bank_transfer']), true)) return self::failure('invalid_provider', 400);
		if ($provider === 'bank_transfer' && empty($event['event_id'])) return self::failure('missing_payment_identity', 400);
		if ($key === '' || (in_array($provider, self::gateway_providers(), true) && $reference === '')) return self::failure('missing_payment_identity', 400);
		$id = (int) ($event['booking_id'] ?? 0);
		if ($id <= 0) $id = self::booking_id_by_invoice_number($event['invoice_number'] ?? '');
		if ($id <= 0) $id = self::booking_id_by_payment_reference($reference);
		if ($status === 'paid') {
			$amount = self::parse_decimal_input($event['amount'] ?? null, null);
			if ($amount === null || !is_finite($amount) || $amount <= 0) return self::failure('invalid_amount', 400);
			return self::record_payment($id, [
				'provider' => $provider, 'reference' => $reference, 'amount' => $amount,
				'currency' => $event['currency'] ?? '',
				'idempotency_key' => in_array($provider, self::gateway_providers(), true) ? $reference : $key,
				'gateway_session_id' => $event['gateway_session_id'] ?? '',
				'gateway_details' => $event['gateway_details'] ?? [],
			], new VSTRB_Actor_Context($actor->get_actor_id(), ['payments.record'], $actor->get_unit_ids()), ['saved_method' => $event['saved_method'] ?? []]);
		}
		if (!in_array($status, ['pending', 'failed', 'cancelled'], true)) return self::failure('invalid_payment_status', 400);
		global $wpdb;
		$t = VSTRB_DB::tables();
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($id, $actor, 'payments.events', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['payments']} WHERE booking_id=%d AND provider=%s AND provider_reference=%s ORDER BY id DESC LIMIT 1", $id, $provider, $reference), ARRAY_A);
			if ($existing && in_array($existing['status'], ['paid', 'refunded'], true)) {
				self::require_write($wpdb->query('COMMIT'));
				return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'ignored' => true]);
			}
			$event_key = hash('sha256', $provider . ':' . $status . ':' . $key);
			$hash = hash('sha256', wp_json_encode([$id, $reference, $status, $event['amount'] ?? null, strtoupper($event['currency'] ?? '')]));
			if (!self::claim_event($event_key, $provider, $key, $id, $hash)) {
				self::require_write($wpdb->query('COMMIT'));
				return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'duplicate' => true]);
			}
			$payment_id = self::payment_upsert_for_booking($id, 0, 'card', $provider, $status, $event['amount'] ?? null, $event['currency'] ?? $booking['currency'], $reference, $event['gateway_session_id'] ?? $reference, null, $event['gateway_details'] ?? []);
			if (!$payment_id) throw new RuntimeException('db_write_failed');
			self::require_write($wpdb->update($t['payment_events'], ['payment_id' => $payment_id], ['event_key' => $event_key]));
			if (($event['stage'] ?? '') === 'balance') self::save_meta($id, 'payment_balance_collection_status', $status === 'pending' ? 'processing_gateway' : 'failed');
			elseif (self::summary_data($booking)['paid'] <= 0) self::save_meta($id, 'payment_status', $status);
			self::require_write($wpdb->query('COMMIT'));
			VSTRB_Emails::invalidate_booking_cache($id);
			return new VSTRB_Application_Result(['ok' => true, 'booking_id' => $id, 'status' => $status]);
		} catch (InvalidArgumentException $e) { return self::rollback(self::failure($e->getMessage(), 409)); }
		catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
	}

	public static function get_invoice($booking_id, VSTRB_Actor_Context $actor) {
		$authorized = self::authorized_booking($booking_id, $actor, 'invoices.read');
		if (!$authorized->is_success()) return $authorized;
		global $wpdb;
		$t = VSTRB_DB::tables();
		$invoice = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id DESC LIMIT 1", (int) $booking_id), ARRAY_A);
		if ($wpdb->last_error !== '') return self::failure('db_read_failed', 500);
		return $invoice ? new VSTRB_Application_Result(['invoice' => $invoice]) : self::failure('invoice_not_found', 404);
	}

	public static function generate_invoice($booking_id, array $data, VSTRB_Actor_Context $actor) {
		if (!$actor->can('invoices.issue')) return self::failure('forbidden', 403);
		if (array_diff(array_keys($data), ['currency', 'language'])) return self::failure('invalid_fields', 400);
		foreach ($data as $value) if (!is_scalar($value)) return self::failure('invalid_fields', 400);
		global $wpdb;
		$t = VSTRB_DB::tables();
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($booking_id, $actor, 'invoices.issue', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$id = (int) $booking['id'];
			if (array_key_exists('currency', $data)) {
				$currency = strtoupper(self::sanitize_scalar_text($data['currency']));
				if (!in_array($currency, self::get_available_currencies(), true)) throw new InvalidArgumentException('invalid_currency');
				self::save_meta($id, 'invoice_currency', $currency);
			}
			if (array_key_exists('language', $data)) self::save_meta($id, 'invoice_language', self::sanitize_invoice_language(self::sanitize_scalar_text($data['language'])));
			$deposit = (float) self::booking_meta_value($id, 'refundable_deposit', '0');
			$snapshot = ['total' => (float) $booking['total_price'], 'total_with_deposit' => (float) $booking['total_price'] + $deposit];
			self::refresh_offer_payment_details($id, $booking, $snapshot, true);
			$billing = [];
			foreach (['billing_enabled', 'billing_name', 'billing_company_id', 'billing_vat_id', 'billing_street', 'billing_city', 'billing_zip', 'billing_country'] as $field) $billing[$field] = self::booking_meta_value($id, $field, $field === 'billing_enabled' ? '0' : '');
			// Only fill billing columns when creation saved explicit billing information.
			if (!empty($billing['billing_enabled'])) self::require_write($wpdb->update($t['invoices'], $billing, ['booking_id' => $id]));
			$invoice = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id DESC LIMIT 1", $id), ARRAY_A);
			if (!$invoice) throw new RuntimeException('db_write_failed');
			self::require_write($wpdb->query('COMMIT'));
			VSTRB_Emails::invalidate_booking_cache($id);
			return new VSTRB_Application_Result(['invoice' => $invoice]);
		} catch (InvalidArgumentException $e) { return self::rollback(self::failure($e->getMessage(), 400)); }
		catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
	}

	public static function create_payment_link($booking_id, VSTRB_Actor_Context $actor) {
		global $wpdb;
		if (!$actor->can('payments.link')) return self::failure('forbidden', 403);
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($booking_id, $actor, 'payments.link', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			if (!in_array($booking['status'], ['pending', 'confirmed'], true)) return self::rollback(self::failure('booking_inactive', 409));
			if (self::booking_meta_value((int) $booking_id, 'payment_method', '') !== 'card') return self::rollback(self::failure('payment_link_unavailable', 409));
			$url = self::build_payment_link((int) $booking_id);
			if ($url === '') return self::rollback(self::failure('payment_link_unavailable', 502));
			self::require_write($wpdb->query('COMMIT'));
			VSTRB_Emails::invalidate_booking_cache((int) $booking_id);
			return new VSTRB_Application_Result(['booking_id' => (int) $booking_id, 'url' => $url]);
		} catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
	}

	public static function select_guest_payment_method($booking_id, $choice, VSTRB_Actor_Context $actor) {
		global $wpdb;
		if (!$actor->can('payments.link')) return self::failure('forbidden', 403);
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($booking_id, $actor, 'payments.link', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$id = (int) $booking['id'];
			if (!in_array($booking['status'], ['pending', 'confirmed'], true)) return self::rollback(self::failure('booking_inactive', 409));
			$summary = self::summary_data($booking);
			if ($summary['balance_due'] <= 0.009) return self::rollback(self::failure('booking_paid', 409));

			$stored_methods = self::booking_meta_value($id, 'payment_methods_enabled', '');
			$enabled_methods = json_decode($stored_methods, true);
			if (!is_array($enabled_methods)) {
				$defaults = class_exists('VSTRB_Shortcodes') ? VSTRB_Shortcodes::booking_form_defaults() : [];
				$enabled_methods = [];
				if (!empty($defaults['enable_stripe'])) $enabled_methods[] = 'card_stripe';
				if (!empty($defaults['enable_mollie'])) $enabled_methods[] = 'card_mollie';
				if (!empty($defaults['enable_paypal'])) $enabled_methods[] = 'card_paypal';
				if (!empty($defaults['enable_bank_transfer'])) $enabled_methods[] = 'bank_transfer';
				if (!empty($defaults['enable_cash'])) $enabled_methods[] = 'cash';
			}
			$current_method = self::booking_meta_value($id, 'payment_method', '');
			$current_provider = self::booking_meta_value($id, 'payment_provider', '');
			if ($current_method === 'card' && in_array($current_provider, self::gateway_providers(), true)) $enabled_methods[] = 'card_' . $current_provider;
			elseif (in_array($current_method, ['bank_transfer', 'cash'], true)) $enabled_methods[] = $current_method;
			$enabled_methods = array_values(array_unique(array_intersect(['card_stripe', 'card_mollie', 'card_paypal', 'bank_transfer', 'cash'], array_map('sanitize_key', $enabled_methods))));
			$choice = sanitize_key((string) $choice);
			if (!in_array($choice, ['card_stripe', 'card_mollie', 'card_paypal', 'bank_transfer', 'cash'], true) || !in_array($choice, $enabled_methods, true)) {
				return self::rollback(self::failure('payment_method_unavailable', 400));
			}
			if ($choice === 'card_stripe' && (string) get_option('vstrb_payment_stripe_secret_key', '') === '') return self::rollback(self::failure('payment_provider_not_configured', 409));
			if ($choice === 'card_mollie' && (string) get_option('vstrb_payment_mollie_api_key', '') === '') return self::rollback(self::failure('payment_provider_not_configured', 409));
			if ($choice === 'card_paypal' && !VSTRB_PayPal::is_configured()) return self::rollback(self::failure('payment_provider_not_configured', 409));

			$method = strpos($choice, 'card_') === 0 ? 'card' : $choice;
			$provider = strpos($choice, 'card_') === 0 ? substr($choice, 5) : $choice;
			$next_status = $summary['status'] === 'partially_paid'
				? 'partially_paid'
				: ($method === 'card' ? 'pending_gateway' : ($method === 'bank_transfer' ? 'pending_bank' : 'pending_manual'));
			foreach ([
				'payment_method' => $method,
				'payment_provider' => $provider,
				'payment_gateway' => $provider,
				'payment_status' => $next_status,
				'payment_gateway_url' => '',
				'payment_link_amount' => '',
				'payment_link_currency' => '',
				'payment_link_provider' => '',
				'payment_balance_link_created_at' => '',
			] as $key => $value) self::save_meta($id, $key, $value);
			self::require_write($wpdb->query('COMMIT'));
			VSTRB_Emails::invalidate_booking_cache($id);
			return new VSTRB_Application_Result(['booking_id' => $id, 'method' => $method, 'provider' => $provider, 'payment_status' => $next_status]);
		} catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
	}

	public static function update_invoice($invoice_id, array $changes, VSTRB_Actor_Context $actor) {
		if (!$actor->can('invoices.update')) return self::failure('forbidden', 403);
		$allowed = ['invoice_number', 'invoice_language', 'status', 'total_amount', 'currency', 'paid_at', 'billing_enabled', 'billing_name', 'billing_company_id', 'billing_vat_id', 'billing_street', 'billing_city', 'billing_zip', 'billing_country'];
		if (array_diff(array_keys($changes), $allowed)) return self::failure('invalid_fields', 400);
		foreach ($changes as $value) if ($value !== null && !is_scalar($value)) return self::failure('invalid_fields', 400);
		global $wpdb;
		$t = VSTRB_DB::tables();
		$invoice = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d", (int) $invoice_id), ARRAY_A);
		if (!$invoice) return self::failure('invoice_not_found', 404);
		$payment_notification_id = 0;
		$payment_previous_paid = 0.0;
		$booking_confirmed = false;
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$id = (int) $invoice['booking_id'];
			$authorized = self::authorized_booking($id, $actor, 'invoices.update', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$invoice = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d FOR UPDATE", (int) $invoice_id), ARRAY_A);
			if (!$invoice || (int) $invoice['booking_id'] !== $id) return self::rollback(self::failure('invoice_not_found', 404));
			$update = [];
			foreach ($changes as $key => $value) $update[$key] = $value === null ? null : self::sanitize_scalar_text($value);
			$next = array_merge($invoice, $update);
			$next['currency'] = strtoupper($next['currency']);
			if (!in_array($next['currency'], self::get_available_currencies(), true)) throw new InvalidArgumentException('invalid_currency');
			$total = self::parse_decimal_input($next['total_amount'], null);
			if ($total === null || !is_finite($total) || $total < 0) throw new InvalidArgumentException('invalid_amount');
			if (!in_array($next['status'], ['paid', 'issued', 'cancelled'], true)) throw new InvalidArgumentException('invalid_invoice_status');
			if ($next['invoice_number'] === '' || strlen($next['invoice_number']) > 120) throw new InvalidArgumentException('invalid_invoice_number');
			$financial_changed = round($total, 2) !== round((float) $invoice['total_amount'], 2) || $next['currency'] !== $invoice['currency'];
			if ($financial_changed && !$actor->can('invoices.price_override')) return self::rollback(self::failure('forbidden', 403));
			$requested_status = $next['status'];
			$settle_requested = array_key_exists('status', $changes) && $requested_status === 'paid';
			if ($settle_requested && $invoice['status'] !== 'paid' && !$actor->can('payments.record')) return self::rollback(self::failure('forbidden', 403));
			$next['invoice_language'] = self::sanitize_invoice_language($next['invoice_language']);
			$next['billing_enabled'] = !empty($next['billing_enabled']) ? 1 : 0;
			if (!$next['billing_enabled']) foreach (['billing_name', 'billing_company_id', 'billing_vat_id', 'billing_street', 'billing_city', 'billing_zip', 'billing_country'] as $field) $next[$field] = '';
			$next['total_amount'] = number_format($total, 2, '.', '');
			if (!empty($next['paid_at'])) {
				$date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $next['paid_at'], VSTRB_DB::site_timezone());
				if (!$date || $date->format('Y-m-d H:i:s') !== $next['paid_at']) throw new InvalidArgumentException('invalid_paid_at');
			}
			$next['paid_at'] = $requested_status === 'paid' ? ($next['paid_at'] ?: current_time('mysql')) : null;
			self::require_write($wpdb->update($t['invoices'], array_intersect_key($next, array_fill_keys($allowed, true)), ['id' => (int) $invoice_id]));
			foreach (['invoice_number', 'invoice_language', 'billing_enabled', 'billing_name', 'billing_company_id', 'billing_vat_id', 'billing_street', 'billing_city', 'billing_zip', 'billing_country'] as $field) self::save_meta($id, $field, (string) $next[$field]);
			self::save_meta($id, 'invoice_total', $next['total_amount']);
			self::save_meta($id, 'invoice_currency', $next['currency']);
			if ($financial_changed) {
				$deposit = (int) get_option('vstrb_payment_include_refundable_deposit', 0) === 1 ? self::convert_amount($id, (float) self::booking_meta_value($id, 'refundable_deposit', '0'), $booking['currency'], $next['currency']) : 0;
				self::save_meta($id, 'payment_total_due', number_format($total + $deposit, 2, '.', ''));
				self::save_meta($id, 'payment_currency', $next['currency']);
			}
			if ($settle_requested) {
				$payment_before = self::summary_data($booking);
				$payment_previous_paid = (float) $payment_before['paid'];
				if (!$actor->can('payments.record') && $payment_before['balance_due'] > 0) return self::rollback(self::failure('forbidden', 403));
				if ($actor->can('payments.record')) {
					$result = self::record_payment($id, ['provider' => 'manual'], $actor, ['in_transaction' => true, 'paid_at' => $next['paid_at']]);
					if (!$result->is_success()) return self::rollback($result);
					$payment_notification_id = (int) ($result->get_data()['payment_id'] ?? 0);
					$booking_confirmed = $payment_notification_id > 0 && $booking['status'] === 'pending' && (int) get_option('vstrb_payment_autoconfirm_on_paid', 1) === 1;
				}
			}
			if ($requested_status !== 'cancelled') self::sync_payment_state($booking);
			else self::save_meta($id, 'invoice_status', 'cancelled');
			if (array_key_exists('paid_at', $changes) && $next['paid_at'] && self::summary_data($booking)['status'] === 'paid' && $requested_status !== 'cancelled') {
				self::require_write($wpdb->update($t['invoices'], ['paid_at' => $next['paid_at']], ['id' => (int) $invoice_id]));
				self::save_meta($id, 'invoice_paid_at', $next['paid_at']);
			}
			$invoice = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['invoices']} WHERE id=%d", (int) $invoice_id), ARRAY_A);
			self::require_write($wpdb->query('COMMIT'));
			self::invalidate_reservation($id, (int) $booking['unit_id'], (int) $booking['unit_id']);
			if ($payment_notification_id > 0) {
				VSTRB_Integration_Events::payment_recorded($id, $payment_notification_id, $payment_previous_paid);
				if ($booking_confirmed) VSTRB_Integration_Events::booking_confirmed($id);
				VSTRB_Emails::notify_customer_payment_received($id, $payment_notification_id);
			}
			return new VSTRB_Application_Result(['invoice' => $invoice]);
		} catch (InvalidArgumentException $e) { return self::rollback(self::failure($e->getMessage(), 400)); }
		catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
	}

	/** Claim one opted-in charge before contacting a provider; concurrent jobs cannot claim it twice. */
	public static function collect_balance($booking_id, VSTRB_Actor_Context $actor) {
		global $wpdb;
		if (!$actor->can('payments.collect')) return self::failure('forbidden', 403);
		if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
		try {
			$authorized = self::authorized_booking($booking_id, $actor, 'payments.collect', true);
			if (!$authorized->is_success()) return self::rollback($authorized);
			$booking = $authorized->get_data()['booking'];
			$id = (int) $booking['id'];
			$days = VSTRB_Emails::configured_guest_reminder_days();
			$days_until = (int) (new DateTimeImmutable(current_time('Y-m-d'), VSTRB_DB::site_timezone()))->diff(new DateTimeImmutable($booking['date_from'], VSTRB_DB::site_timezone()))->format('%r%a');
			$eligible = $days && $days_until >= 0 && $days_until <= min($days)
				&& in_array($booking['status'], ['pending', 'confirmed'], true)
				&& self::booking_meta_value($id, 'payment_status', '') === 'partially_paid'
				&& self::booking_meta_value($id, 'payment_auto_charge_balance_consent', '0') === '1'
				&& (int) get_option('vstrb_payment_auto_charge_balance', 0) === 1
				&& self::booking_meta_value($id, 'payment_method', '') === 'card'
				&& self::booking_meta_value($id, 'payment_auto_charge_attempted_at', '') === '';
			if (!$eligible) {
				self::require_write($wpdb->query('COMMIT'));
				return new VSTRB_Application_Result(['booking_id' => $id, 'attempted' => false]);
			}
			$summary = self::summary_data($booking);
			if ($summary['balance_due'] <= 0) {
				self::require_write($wpdb->query('COMMIT'));
				return new VSTRB_Application_Result(['booking_id' => $id, 'attempted' => false]);
			}
			$provider = self::booking_meta_value($id, 'payment_provider', '');
			$customer = self::booking_meta_value($id, $provider === 'mollie' ? 'mollie_customer_id' : 'stripe_customer_id', '');
			$method_id = self::booking_meta_value($id, 'stripe_payment_method_id', '');
			self::save_meta($id, 'payment_auto_charge_attempted_at', current_time('mysql'));
			self::save_meta($id, 'payment_balance_collection_status', 'processing_gateway');
			self::require_write($wpdb->query('COMMIT'));
			VSTRB_Emails::invalidate_booking_cache($id);
		} catch (InvalidArgumentException $e) { return self::rollback(self::failure($e->getMessage(), 400)); }
		catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
		// This point is deliberately outside the claim transaction. The attempt remains claimed on network failures.
		$attempt = [];
		try {
			if ($provider === 'stripe' && $customer !== '' && $method_id !== '') {
				$attempt = self::stripe_charge_saved_method($id, $summary['balance_due'], $summary['currency'], $customer, $method_id);
				if (!empty($attempt['id']) && !in_array($attempt['status'] ?? '', ['succeeded', 'processing'], true)) {
					if (!self::stripe_cancel_payment_intent($attempt['id'])) return new VSTRB_Application_Result(['booking_id' => $id, 'attempted' => true, 'gateway_status' => 'processing']);
					$attempt['status'] = 'cancelled';
				}
			} elseif ($provider === 'mollie' && $customer !== '') {
				$attempt = self::mollie_create_payment([
					'booking_id' => $id, 'invoice_number' => self::booking_meta_value($id, 'invoice_number', ''),
					'amount' => $summary['balance_due'], 'currency' => $summary['currency'],
					'redirect_url' => '', 'webhook_url' => rest_url('vstrb/v1/payment/mollie/webhook'),
					'customer_id' => $customer, 'sequence_type' => 'recurring', 'payment_stage' => 'balance', 'request_key' => 'vstrb-balance-' . $id,
				]);
			}
		} catch (Throwable $e) { return self::failure('gateway_request_failed', 502); }
		$event_actor = new VSTRB_Actor_Context($actor->get_actor_id(), ['payments.events'], $actor->get_unit_ids());
		if (!empty($attempt['id']) && empty($attempt['error'])) {
			$gateway_status = $attempt['status'] ?? '';
			$status = in_array($gateway_status, ['succeeded', 'paid'], true) ? 'paid' : (in_array($gateway_status, ['failed', 'expired'], true) ? 'failed' : (in_array($gateway_status, ['canceled', 'cancelled'], true) ? 'cancelled' : 'pending'));
			$result = self::process_payment_event([
				'booking_id' => $id, 'provider' => $provider, 'reference' => $attempt['id'], 'gateway_session_id' => $attempt['id'],
				'amount' => $summary['balance_due'], 'currency' => $summary['currency'], 'status' => $status, 'stage' => 'balance',
			], $event_actor);
			if (!$result->is_success()) return $result;
			return new VSTRB_Application_Result(['booking_id' => $id, 'attempted' => true, 'gateway_status' => $status]);
		}
		// Missing stored methods can safely fall back to a payment link. A network failure remains unresolved.
		if ($attempt === [] || (!empty($attempt['error']) && strpos($attempt['error'], 'request_failed') === false)) {
			if ($wpdb->query('START TRANSACTION') === false) return self::failure('db_write_failed', 500);
			try {
				$authorized = self::authorized_booking($id, $actor, 'payments.collect', true);
				if (!$authorized->is_success()) return self::rollback($authorized);
				if (self::summary_data($authorized->get_data()['booking'])['balance_due'] > 0) self::save_meta($id, 'payment_balance_collection_status', 'failed');
				self::require_write($wpdb->query('COMMIT'));
			} catch (Throwable $e) { return self::rollback(self::failure('db_write_failed', 500)); }
			VSTRB_Emails::invalidate_booking_cache($id);
		}
		return self::failure('gateway_request_failed', 502);
	}

	public static function process_due_payments(VSTRB_Actor_Context $actor) {
		if (!$actor->can('payments.collect')) return self::failure('forbidden', 403);
		if ((int) get_option('vstrb_payment_auto_charge_balance', 0) !== 1) return new VSTRB_Application_Result(['processed' => 0, 'attempted' => 0, 'failed' => 0]);
		$units = $actor->get_unit_ids();
		if ($units === []) return new VSTRB_Application_Result(['processed' => 0, 'attempted' => 0, 'failed' => 0]);
		global $wpdb;
		$t = VSTRB_DB::tables();
		$today = current_time('Y-m-d');
		$days = VSTRB_Emails::configured_guest_reminder_days();
		if (!$days) return new VSTRB_Application_Result(['processed' => 0, 'attempted' => 0, 'failed' => 0]);
		$cutoff = (new DateTimeImmutable($today, VSTRB_DB::site_timezone()))->modify('+' . (int) min($days) . ' days')->format('Y-m-d');
		$scope = $units === null ? '' : ' AND b.unit_id IN (' . implode(',', array_map('intval', $units)) . ')';
		$ids = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT b.id, b.date_from FROM {$t['bookings']} b INNER JOIN {$t['booking_meta']} ps ON ps.booking_id=b.id AND ps.meta_key='payment_status' AND ps.meta_value='partially_paid' WHERE b.status IN ('pending','confirmed') AND b.date_from>=%s AND b.date_from<=%s $scope AND EXISTS (SELECT 1 FROM {$t['booking_meta']} c WHERE c.booking_id=b.id AND c.meta_key='payment_auto_charge_balance_consent' AND c.meta_value='1') AND EXISTS (SELECT 1 FROM {$t['booking_meta']} m WHERE m.booking_id=b.id AND m.meta_key='payment_method' AND m.meta_value='card') AND NOT EXISTS (SELECT 1 FROM {$t['booking_meta']} a WHERE a.booking_id=b.id AND a.meta_key='payment_auto_charge_attempted_at' AND a.meta_value<>'') ORDER BY b.date_from, b.id LIMIT 200", $today, $cutoff));
		if ($wpdb->last_error !== '') return self::failure('db_read_failed', 500);
		$attempted = 0; $failed = 0;
		foreach ($ids as $id) {
			$result = self::collect_balance($id, $actor);
			if (!$result->is_success()) $failed++;
			elseif (!empty($result->get_data()['attempted'])) $attempted++;
		}
		return new VSTRB_Application_Result(['processed' => count($ids), 'attempted' => $attempted, 'failed' => $failed]);
	}

	/** Apply a PayPal order that was re-read from PayPal with the site's credentials; never call with webhook-supplied data. */
	protected static function apply_paypal_order(array $order) {
		$capture = VSTRB_PayPal::extract_capture($order);
		if (!$capture || $capture['capture_id'] === '' || $capture['booking_id'] <= 0) return new VSTRB_Application_Result(['ok' => true, 'ignored' => true]);
		$status = VSTRB_PayPal::event_status($capture['status']);
		if ($status === '') return new VSTRB_Application_Result(['ok' => true, 'ignored' => true, 'status' => strtolower($capture['status'])]);
		return self::process_payment_event([
			'provider' => 'paypal', 'booking_id' => $capture['booking_id'], 'event_id' => $capture['capture_id'],
			'reference' => $capture['capture_id'], 'gateway_session_id' => $capture['order_id'],
			'amount' => $capture['amount'], 'currency' => $capture['currency'], 'status' => $status,
			'gateway_details' => self::paypal_payment_gateway_details($capture),
		], new VSTRB_Actor_Context('webhook:paypal', ['payments.events']));
	}

	/** Capture an approved order (idempotent on PayPal's side) and record the result. */
	public static function capture_paypal_order($order_id, $expected_booking_id = 0) {
		$order = VSTRB_PayPal::get_order($order_id);
		if (!empty($order['error'])) return self::failure($order['error'], 502);
		$unit = is_array($order['purchase_units'][0] ?? null) ? $order['purchase_units'][0] : [];
		$booking_id = (int) ($unit['custom_id'] ?? 0);
		if ($booking_id <= 0 || ($expected_booking_id > 0 && $booking_id !== (int) $expected_booking_id)) return self::failure('paypal_order_mismatch', 400);
		if (($order['status'] ?? '') === 'APPROVED') {
			$captured = VSTRB_PayPal::capture_order($order_id);
			if (!empty($captured['error']) && ($captured['issue'] ?? '') !== 'ORDER_ALREADY_CAPTURED') return self::failure('paypal_capture_failed', 502);
			$order = VSTRB_PayPal::get_order($order_id);
			if (!empty($order['error'])) return self::failure($order['error'], 502);
		}
		return self::apply_paypal_order($order);
	}

	/** Guest returned from PayPal approval: capture the order, then drop PayPal's query args from the URL. */
	public static function maybe_capture_paypal_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the order is verified against PayPal, not trusted from the request.
		if (empty($_GET['vstrb_paypal']) || empty($_GET['token']) || empty($_GET['booking_id'])) return;
		$order_id = sanitize_text_field(wp_unslash((string) $_GET['token']));
		$booking_id = absint(wp_unslash($_GET['booking_id']));
		// phpcs:enable
		$result = self::capture_paypal_order($order_id, $booking_id);
		$url = remove_query_arg(['vstrb_paypal', 'token', 'PayerID', 'ba_token']);
		if (!$result->is_success()) $url = add_query_arg('vstrb_payment', 'error', $url);
		wp_safe_redirect($url);
		exit;
	}

	/** PayPal webhook: the payload only names a resource, the state is always fetched from PayPal. */
	public static function process_paypal_webhook(array $event) {
		$type = sanitize_text_field((string) ($event['event_type'] ?? ''));
		$resource = is_array($event['resource'] ?? null) ? $event['resource'] : [];
		if ($type === 'CHECKOUT.ORDER.APPROVED') {
			return self::capture_paypal_order(sanitize_text_field((string) ($resource['id'] ?? '')));
		}
		if (in_array($type, ['PAYMENT.CAPTURE.COMPLETED', 'PAYMENT.CAPTURE.PENDING', 'PAYMENT.CAPTURE.DENIED'], true)) {
			$order_id = sanitize_text_field((string) ($resource['supplementary_data']['related_ids']['order_id'] ?? ''));
			if ($order_id === '') return new VSTRB_Application_Result(['ok' => true, 'ignored' => true]);
			$order = VSTRB_PayPal::get_order($order_id);
			if (!empty($order['error'])) return self::failure($order['error'], 502);
			return self::apply_paypal_order($order);
		}
		if ($type === 'PAYMENT.CAPTURE.REFUNDED') {
			$refund_id = sanitize_text_field((string) ($resource['id'] ?? ''));
			if (!preg_match('/^[A-Za-z0-9\-]{5,64}$/', $refund_id)) return self::failure('invalid_refund_event', 400);
			$refund = VSTRB_PayPal::request('GET', 'v2/payments/refunds/' . rawurlencode($refund_id));
			if (!empty($refund['error'])) return self::failure('paypal_refund_lookup_failed', 502);
			return self::process_paypal_refund_event($refund);
		}
		return new VSTRB_Application_Result(['ok' => true, 'ignored' => true]);
	}

	/** Reconcile a refund that was read back from PayPal. */
	public static function process_paypal_refund_event(array $event) {
		global $wpdb;
		$refund_id = self::sanitize_scalar_text($event['id'] ?? '');
		$status = strtoupper(self::sanitize_scalar_text($event['status'] ?? ''));
		if (!preg_match('/^[A-Za-z0-9\-]{5,64}$/', $refund_id) || !in_array($status, ['COMPLETED', 'PENDING', 'FAILED', 'CANCELLED'], true)) return self::failure('invalid_refund_event', 400);
		$t = VSTRB_DB::tables();
		$row = $wpdb->get_row($wpdb->prepare("SELECT id, booking_id, payment_id, amount FROM {$t['refunds']} WHERE provider_refund_id=%s ORDER BY id DESC LIMIT 1", $refund_id), ARRAY_A);
		if (!$row) return new VSTRB_Application_Result(['ok' => true, 'ignored' => true]);
		$local_status = $status === 'COMPLETED' ? 'succeeded' : (in_array($status, ['FAILED', 'CANCELLED'], true) ? 'failed' : 'pending');
		$updated = $wpdb->update($t['refunds'], ['status' => $local_status, 'error_code' => $local_status === 'failed' ? strtolower($status) : ''], ['id' => (int) $row['id']], ['%s', '%s'], ['%d']);
		if ($updated === false) return self::failure('db_write_failed', 500);
		if ($local_status === 'succeeded') {
			$payment = $wpdb->get_row($wpdb->prepare("SELECT amount FROM {$t['payments']} WHERE id=%d", (int) $row['payment_id']), ARRAY_A);
			$total_refunded = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['refunds']} WHERE payment_id=%d AND status='succeeded'", (int) $row['payment_id']));
			if ($payment && $total_refunded >= (float) $payment['amount'] - 0.009) $wpdb->update($t['payments'], ['status' => 'refunded'], ['id' => (int) $row['payment_id']], ['%s'], ['%d']);
		}
		$booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", (int) $row['booking_id']));
		if ($booking) self::refresh_booking_payment_state($booking);
		return new VSTRB_Application_Result(['ok' => true, 'booking_id' => (int) $row['booking_id'], 'status' => $local_status]);
	}

	/** A later checkout event may enrich an already received intent without adding money. */
	protected static function attach_verified_details($id, $provider, $reference, $session, array $options) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		if (in_array($provider, self::gateway_providers(), true) && $reference !== '' && $session !== '') {
			$paid = $wpdb->get_row($wpdb->prepare("SELECT id, gateway_session_id FROM {$t['payments']} WHERE booking_id=%d AND provider=%s AND provider_reference=%s AND status='paid' ORDER BY id DESC LIMIT 1", $id, $provider, $reference), ARRAY_A);
			if ($paid && empty($paid['gateway_session_id'])) {
				self::require_write($wpdb->update($t['payments'], ['gateway_session_id' => $session], ['id' => (int) $paid['id']]));
				self::require_write($wpdb->query($wpdb->prepare("UPDATE {$t['payments']} SET status='cancelled' WHERE booking_id=%d AND provider=%s AND gateway_session_id=%s AND status='pending' AND id<>%d", $id, $provider, $session, (int) $paid['id'])));
				self::save_meta($id, 'payment_gateway_session_id', $session);
			}
		}
		if (self::booking_meta_value($id, 'payment_auto_charge_balance_consent', '0') === '1' && is_array($options['saved_method'] ?? null)) {
			foreach (['stripe_customer_id', 'stripe_payment_method_id', 'mollie_customer_id'] as $field) {
				$value = self::sanitize_scalar_text($options['saved_method'][$field] ?? '');
				if ($value !== '') self::save_meta($id, $field, $value);
			}
		}
	}

	protected static function claim_event($event_key, $provider, $event_id, $id, $hash) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['payment_events']} WHERE event_key=%s", $event_key), ARRAY_A);
		if ($wpdb->last_error !== '') throw new RuntimeException('db_read_failed');
		if (!$existing) {
			$inserted = $wpdb->insert($t['payment_events'], ['event_key' => $event_key, 'provider' => $provider, 'event_id' => $event_id, 'booking_id' => $id, 'payload_hash' => $hash]);
			if ($inserted !== false) return true;
			// A competing transaction may have claimed the same key for another booking.
			$existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['payment_events']} WHERE event_key=%s FOR UPDATE", $event_key), ARRAY_A);
			if (!$existing) throw new RuntimeException('db_write_failed');
		}
		if ((int) $existing['booking_id'] !== $id || $existing['payload_hash'] !== $hash) throw new InvalidArgumentException('idempotency_conflict');
		return false;
	}

	protected static function convert_amount($id, $amount, $from, $to) {
		if ($from === $to) return round((float) $amount, 2);
		$rate = self::parse_decimal_input(self::booking_meta_value($id, 'invoice_exchange_rate', ''), null);
		$source = self::booking_meta_value($id, 'invoice_source_currency', '');
		$target = self::booking_meta_value($id, 'invoice_exchange_target_currency', '');
		if ($rate > 0 && $source === $from && $target === $to) return round($amount * $rate, 2);
		if ($rate > 0 && $source === $to && $target === $from) return round($amount / $rate, 2);
		$converted = self::convert_price_by_rate($amount, $from, $to, self::get_currency_rates_map());
		if ($converted === null) throw new InvalidArgumentException('invalid_exchange_rate');
		return $converted;
	}

	protected static function summary_data(array $booking) {
		global $wpdb;
		$id = (int) $booking['id'];
		$currency = self::booking_meta_value($id, 'payment_currency', $booking['currency']);
		$total = (float) self::booking_meta_value($id, 'payment_total_due', (string) ($booking['total_price'] ?? 0));
		$t = VSTRB_DB::tables();
		$payments = $wpdb->get_results($wpdb->prepare("SELECT p.currency, SUM(p.amount - COALESCE(r.amount_refunded,0)) AS amount FROM {$t['payments']} p LEFT JOIN (SELECT payment_id, SUM(amount) AS amount_refunded FROM {$t['refunds']} WHERE status='succeeded' GROUP BY payment_id) r ON r.payment_id=p.id WHERE p.booking_id=%d AND p.status IN ('paid','refunded') GROUP BY p.currency", $id), ARRAY_A);
		if (!is_array($payments) || $wpdb->last_error !== '') throw new RuntimeException('db_read_failed');
		$paid = 0.0;
		foreach ($payments as $payment) $paid += self::convert_amount($id, (float) $payment['amount'], $payment['currency'], $currency);
		$paid = round($paid, 2);
		$balance = max(0.0, round($total - $paid, 2));
		$pending = self::booking_meta_value($id, 'payment_status', 'pending_manual');
		if (in_array($pending, ['paid', 'partially_paid'], true)) $pending = 'pending_manual';
		return ['currency' => $currency, 'total_due' => $total, 'paid' => $paid, 'balance_due' => $balance, 'overpaid' => max(0.0, round($paid - $total, 2)), 'amount_due' => (float) self::booking_meta_value($id, 'payment_amount_due', (string) $balance), 'status' => $balance <= 0.009 ? 'paid' : ($paid > 0 ? 'partially_paid' : $pending)];
	}

	/** Recalculate payment and invoice state after a confirmed provider refund. */
	public static function refresh_booking_payment_state($booking) {
		global $wpdb;
		if (is_numeric($booking)) {
			$t = VSTRB_DB::tables();
			$booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", (int) $booking));
		}
		if (!$booking) return false;
		$data = is_array($booking) ? $booking : (array) $booking;
		$summary = self::sync_payment_state($data);
		VSTRB_Emails::invalidate_booking_cache((int) $data['id']);
		return $summary;
	}

	/** Reconcile a refund.updated event after the REST layer verified Stripe's signature. */
	public static function process_stripe_refund_event(array $event) {
		global $wpdb;
		$refund_id = self::sanitize_scalar_text($event['id'] ?? '');
		$status = self::sanitize_scalar_text($event['status'] ?? '');
		if ($refund_id === '' || !in_array($status, ['pending', 'succeeded', 'failed', 'canceled'], true)) return self::failure('invalid_refund_event', 400);
		$t = VSTRB_DB::tables();
		$row = $wpdb->get_row($wpdb->prepare("SELECT id, booking_id, payment_id, amount FROM {$t['refunds']} WHERE provider_refund_id=%s OR stripe_refund_id=%s ORDER BY id DESC LIMIT 1", $refund_id, $refund_id), ARRAY_A);
		if (!$row) {
			$metadata = is_array($event['metadata'] ?? null) ? $event['metadata'] : [];
			$cancellation_id = self::sanitize_scalar_text($metadata['cancellation_id'] ?? '');
			$payment_intent = self::sanitize_scalar_text(is_array($event['payment_intent'] ?? null) ? ($event['payment_intent']['id'] ?? '') : ($event['payment_intent'] ?? ''));
			if ($cancellation_id !== '' && $payment_intent !== '') {
				$row = $wpdb->get_row($wpdb->prepare("SELECT r.id, r.booking_id, r.payment_id, r.amount FROM {$t['refunds']} r INNER JOIN {$t['payments']} p ON p.id=r.payment_id WHERE r.cancellation_id=%s AND p.provider_reference=%s ORDER BY r.id DESC LIMIT 1", $cancellation_id, $payment_intent), ARRAY_A);
				if ($row) $wpdb->update($t['refunds'], ['provider_refund_id' => $refund_id, 'stripe_refund_id' => $refund_id], ['id' => (int) $row['id']], ['%s', '%s'], ['%d']);
			}
		}
		if (!$row) return new VSTRB_Application_Result(['ok' => true, 'ignored' => true]);
		$local_status = $status === 'succeeded' ? 'succeeded' : (in_array($status, ['failed', 'canceled'], true) ? 'failed' : 'pending');
		$updated = $wpdb->update($t['refunds'], ['status' => $local_status, 'error_code' => $local_status === 'failed' ? $status : ''], ['id' => (int) $row['id']], ['%s', '%s'], ['%d']);
		if ($updated === false) return self::failure('db_write_failed', 500);
		if ($local_status === 'succeeded') {
			$payment = $wpdb->get_row($wpdb->prepare("SELECT amount FROM {$t['payments']} WHERE id=%d", (int) $row['payment_id']), ARRAY_A);
			$total_refunded = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['refunds']} WHERE payment_id=%d AND status='succeeded'", (int) $row['payment_id']));
			if ($payment && $total_refunded >= (float) $payment['amount'] - 0.009) $wpdb->update($t['payments'], ['status' => 'refunded'], ['id' => (int) $row['payment_id']], ['%s'], ['%d']);
		}
		$booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", (int) $row['booking_id']));
		if ($booking) self::refresh_booking_payment_state($booking);
		return new VSTRB_Application_Result(['ok' => true, 'booking_id' => (int) $row['booking_id'], 'status' => $local_status]);
	}

	/** Reconcile a Mollie refund webhook after the REST layer retrieved it with the configured API key. */
	public static function process_mollie_refund_event(array $event) {
		global $wpdb;
		$refund_id = self::sanitize_scalar_text($event['id'] ?? '');
		$payment_reference = self::sanitize_scalar_text($event['paymentId'] ?? '');
		$status = self::sanitize_scalar_text($event['status'] ?? '');
		if (!preg_match('/^re_[A-Za-z0-9]+$/', $refund_id) || !preg_match('/^tr_[A-Za-z0-9]+$/', $payment_reference) || !in_array($status, ['queued', 'pending', 'processing', 'refunded', 'failed', 'canceled'], true)) return self::failure('invalid_refund_event', 400);
		$t = VSTRB_DB::tables();
		$cancellation_id = self::sanitize_scalar_text(is_array($event['metadata'] ?? null) ? ($event['metadata']['cancellation_id'] ?? '') : '');
		$row = $wpdb->get_row($wpdb->prepare("SELECT r.id, r.booking_id, r.payment_id, r.amount FROM {$t['refunds']} r INNER JOIN {$t['payments']} p ON p.id=r.payment_id WHERE p.provider='mollie' AND p.provider_reference=%s AND (r.provider_refund_id=%s OR (r.provider_refund_id='' AND r.cancellation_id=%s)) ORDER BY r.id DESC LIMIT 1", $payment_reference, $refund_id, $cancellation_id), ARRAY_A);
		if (!$row) $row = $wpdb->get_row($wpdb->prepare("SELECT id, booking_id, payment_id, amount FROM {$t['refunds']} WHERE provider_refund_id=%s ORDER BY id DESC LIMIT 1", $refund_id), ARRAY_A);
		if (!$row) return new VSTRB_Application_Result(['ok' => true, 'ignored' => true]);
		$local_status = $status === 'refunded' ? 'succeeded' : (in_array($status, ['failed', 'canceled'], true) ? 'failed' : 'pending');
		$updated = $wpdb->update($t['refunds'], ['status' => $local_status, 'provider_refund_id' => $refund_id, 'error_code' => $local_status === 'failed' ? $status : ''], ['id' => (int) $row['id']], ['%s', '%s', '%s'], ['%d']);
		if ($updated === false) return self::failure('db_write_failed', 500);
		if ($local_status === 'succeeded') {
			$payment = $wpdb->get_row($wpdb->prepare("SELECT amount FROM {$t['payments']} WHERE id=%d", (int) $row['payment_id']), ARRAY_A);
			$total_refunded = (float) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(amount),0) FROM {$t['refunds']} WHERE payment_id=%d AND status='succeeded'", (int) $row['payment_id']));
			if ($payment && $total_refunded >= (float) $payment['amount'] - 0.009) $wpdb->update($t['payments'], ['status' => 'refunded'], ['id' => (int) $row['payment_id']], ['%s'], ['%d']);
		}
		$booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", (int) $row['booking_id']));
		if ($booking) self::refresh_booking_payment_state($booking);
		return new VSTRB_Application_Result(['ok' => true, 'booking_id' => (int) $row['booking_id'], 'status' => $local_status]);
	}

	protected static function sync_payment_state(array $booking, $received_at = '') {
		global $wpdb;
		$id = (int) $booking['id'];
		$t = VSTRB_DB::tables();
		$summary = self::summary_data($booking);
		$paid_at = self::booking_meta_value($id, 'payment_paid_at', '') ?: ($received_at ?: current_time('mysql'));
		foreach ([
			'payment_status' => $summary['status'], 'payment_amount_paid' => number_format($summary['paid'], 2, '.', ''),
			'payment_balance_due' => number_format($summary['balance_due'], 2, '.', ''), 'payment_amount_due' => number_format($summary['balance_due'], 2, '.', ''),
			'payment_paid_at' => $summary['status'] === 'paid' ? $paid_at : '', 'payment_gateway_url' => '',
			'payment_balance_collection_status' => $summary['status'] === 'paid' ? 'paid' : (self::booking_meta_value($id, 'payment_balance_collection_status', '') === 'processing_gateway' ? 'processing_gateway' : 'waiting'),
		] as $key => $value) self::save_meta($id, $key, $value);
		$invoice = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$t['invoices']} WHERE booking_id=%d ORDER BY id DESC LIMIT 1", $id), ARRAY_A);
		if ($invoice && $invoice['status'] !== 'cancelled') {
			$status = $summary['status'] === 'paid' ? 'paid' : 'issued';
			self::require_write($wpdb->update($t['invoices'], ['status' => $status, 'paid_at' => $status === 'paid' ? $paid_at : null], ['id' => (int) $invoice['id']]));
			self::save_meta($id, 'invoice_status', $status);
			self::save_meta($id, 'invoice_paid_at', $status === 'paid' ? $paid_at : '');
		}
		$summary['amount_due'] = $summary['balance_due'];
		return $summary;
	}

	protected static function build_payment_link($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking_id = (int) $booking_id;
		$booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", $booking_id));
		$payment_status = self::booking_meta_value($booking_id, 'payment_status', '');
		if (!$booking || $payment_status === '' || $payment_status === 'paid') return '';
		$is_balance = $payment_status === 'partially_paid';
		if ($is_balance && self::booking_meta_value($booking_id, 'payment_balance_collection_status', '') === 'processing_gateway') return '';
		$existing_url = self::booking_meta_value($booking_id, 'payment_gateway_url', '');
		$created_at = strtotime(self::booking_meta_value($booking_id, 'payment_balance_link_created_at', ''));
		$amount_meta_key = $is_balance ? 'payment_balance_due' : 'payment_amount_due';
		$amount = round((float) self::booking_meta_value($booking_id, $amount_meta_key, '0'), 2);
		if ($amount <= 0) return '';
		$currency = self::sanitize_currency_code(self::booking_meta_value($booking_id, 'payment_currency', $booking->currency ?? 'EUR'));
		$provider = self::sanitize_scalar_text(self::booking_meta_value($booking_id, 'payment_provider', 'stripe'));
		if (!in_array($provider, self::gateway_providers(), true)) return '';
		if ($existing_url !== '' && $created_at > 0 && (current_time('timestamp') - $created_at) < 23 * HOUR_IN_SECONDS
			&& (float) self::booking_meta_value($booking_id, 'payment_link_amount', '-1') === $amount
			&& self::booking_meta_value($booking_id, 'payment_link_currency', '') === $currency
			&& self::booking_meta_value($booking_id, 'payment_link_provider', '') === $provider) return $existing_url;
		$invoice_number = self::booking_meta_value($booking_id, 'invoice_number', '');
		$portal_url = class_exists('VSTRB_Guest_Portal') ? VSTRB_Guest_Portal::url_for_booking($booking) : '';
		$success_url = add_query_arg(['vstrb_payment' => 'success', 'booking_id' => $booking_id], $portal_url !== '' ? $portal_url : home_url('/'));
		$cancel_url = add_query_arg(['vstrb_payment' => 'cancel', 'booking_id' => $booking_id], $portal_url !== '' ? $portal_url : home_url('/'));
		$last_receipt = (int) $wpdb->get_var($wpdb->prepare("SELECT MAX(id) FROM {$t['payments']} WHERE booking_id=%d AND status='paid'", $booking_id));
		$request_key = 'vstrb-link-' . $booking_id . '-' . hash('sha256', wp_json_encode([$amount, $currency, $provider, $is_balance, $last_receipt, (int) floor(time() / (23 * HOUR_IN_SECONDS))]));
		$link = [];
		if ($provider === 'mollie') {
			$customer_id = self::booking_meta_value($booking_id, 'mollie_customer_id', '');
			$link = self::mollie_create_payment([
				'booking_id' => $booking_id, 'request_key' => $request_key,
				'invoice_number' => $invoice_number,
				'amount' => $amount,
				'currency' => $currency,
				'redirect_url' => $success_url,
				'webhook_url' => rest_url('vstrb/v1/payment/mollie/webhook'),
				'customer_id' => $customer_id,
				'sequence_type' => $customer_id !== '' ? 'first' : '',
				'payment_stage' => $is_balance ? 'balance' : 'initial',
			]);
			if (!empty($link['id']) && !self::payment_upsert_for_booking($booking_id, 0, 'card', 'mollie', 'pending', $amount, $currency, $link['id'], $link['id'])) throw new RuntimeException('db_write_failed');
		} elseif ($provider === 'paypal') {
			$return_base = $portal_url !== '' ? $portal_url : home_url('/');
			$link = VSTRB_PayPal::create_order([
				'booking_id' => $booking_id, 'request_key' => $request_key, 'invoice_number' => $invoice_number,
				'amount' => $amount, 'currency' => $currency,
				'return_url' => add_query_arg(['vstrb_payment' => 'success', 'vstrb_paypal' => '1', 'booking_id' => $booking_id], $return_base),
				'cancel_url' => $cancel_url,
			]);
			if (!empty($link['id']) && !self::payment_upsert_for_booking($booking_id, 0, 'card', 'paypal', 'pending', $amount, $currency, '', $link['id'])) throw new RuntimeException('db_write_failed');
		} else {
			$link = self::stripe_create_checkout_session([
				'booking_id' => $booking_id, 'request_key' => $request_key,
				'invoice_number' => $invoice_number,
				'amount' => $amount,
				'currency' => $currency,
				'customer_email' => $booking->customer_email ?? '',
				'success_url' => $success_url,
				'cancel_url' => $cancel_url,
				'save_for_future' => self::booking_meta_value($booking_id, 'payment_auto_charge_balance_consent', '0') === '1',
			]);
			if (!empty($link['id']) && !self::payment_upsert_for_booking($booking_id, 0, 'card', 'stripe', 'pending', $amount, $currency, '', $link['id'])) throw new RuntimeException('db_write_failed');
		}
		$url = esc_url_raw((string) ($link['url'] ?? ''));
		if ($url !== '') {
			self::save_meta($booking_id, 'payment_gateway_url', $url);
			self::save_meta($booking_id, 'payment_balance_link_created_at', current_time('mysql'));
			self::save_meta($booking_id, 'payment_link_amount', number_format($amount, 2, '.', ''));
			self::save_meta($booking_id, 'payment_link_currency', $currency);
			self::save_meta($booking_id, 'payment_link_provider', $provider);
		}
		return $url;
	}
}

add_action('template_redirect', ['VSTRB_Payment_Service', 'maybe_capture_paypal_return'], 1);
