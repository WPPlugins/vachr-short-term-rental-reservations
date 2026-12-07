<?php
/**
 * Idempotent replay ledger and audit trail for the authenticated application API.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

final class VSTRB_API_Idempotency {
	const RETENTION_DAYS = 30;
	/** After this many seconds an unfinished claim is reported as an unknown outcome. */
	const STALE_AFTER = 300;

	// Custom plugin tables with prepared SQL.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	/**
	 * Runs $operation once per client and key. A repeated identical request returns
	 * the stored response; the same key with a different request is rejected.
	 *
	 * @param callable $operation Returns VSTRB_Application_Result.
	 * @return array{result: VSTRB_Application_Result, replayed: bool}
	 */
	public static function execute($client_id, $key, $request_hash, $operation_name, callable $operation) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$wpdb->query($wpdb->prepare("DELETE FROM {$t['api_requests']} WHERE created_at < %s", gmdate('Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS)));
		$claimed = $wpdb->query($wpdb->prepare(
			"INSERT IGNORE INTO {$t['api_requests']} (client_id, idempotency_key, request_hash, operation, created_at) VALUES (%s, %s, %s, %s, %s)",
			$client_id, $key, $request_hash, $operation_name, gmdate('Y-m-d H:i:s')
		));
		if ($claimed === false) {
			return ['result' => new VSTRB_Application_Result(['error' => 'internal_error'], 500), 'replayed' => false];
		}
		if ($claimed === 0) {
			return ['result' => self::existing($client_id, $key, $request_hash), 'replayed' => true];
		}

		try {
			$result = $operation();
		} catch (Throwable $e) {
			// Outcome unknown: keep the claim so the request is never silently repeated.
			vstrb_log_error('API operation ' . $operation_name . ' failed: ' . $e->getMessage());
			return ['result' => new VSTRB_Application_Result(['error' => 'internal_error'], 500), 'replayed' => false];
		}
		if ($result->get_status() >= 500) {
			// Service-reported failures roll back before returning; allow the same key to retry.
			$wpdb->delete($t['api_requests'], ['client_id' => $client_id, 'idempotency_key' => $key]);
			return ['result' => $result, 'replayed' => false];
		}
		$wpdb->update($t['api_requests'], [
			'state' => 'completed',
			'response_status' => $result->get_status(),
			'response_body' => wp_json_encode($result->get_data()),
			'completed_at' => gmdate('Y-m-d H:i:s'),
		], ['client_id' => $client_id, 'idempotency_key' => $key]);
		return ['result' => $result, 'replayed' => false];
	}

	private static function existing($client_id, $key, $request_hash) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['api_requests']} WHERE client_id=%s AND idempotency_key=%s", $client_id, $key), ARRAY_A);
		if (!$row) {
			return new VSTRB_Application_Result(['error' => 'request_in_progress'], 409);
		}
		if (!hash_equals($row['request_hash'], $request_hash)) {
			return new VSTRB_Application_Result(['error' => 'idempotency_key_reused'], 422);
		}
		if ($row['state'] === 'completed') {
			$data = json_decode((string) $row['response_body'], true);
			return new VSTRB_Application_Result(is_array($data) ? $data : [], (int) $row['response_status']);
		}
		$age = time() - (int) strtotime($row['created_at'] . ' UTC');
		return new VSTRB_Application_Result(['error' => $age > self::STALE_AFTER ? 'request_outcome_unknown' : 'request_in_progress'], 409);
	}
	// phpcs:enable
}

final class VSTRB_API_Audit {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	/** Records one mutating API call. Request bodies and personal data are not stored. */
	public static function record($request_id, $actor_id, $operation, $resource_type, $resource_id, $idempotency_key, $status, $error_code, $replayed) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
		$wpdb->insert($t['api_audit'], [
			'request_id' => $request_id,
			'actor_id' => substr((string) $actor_id, 0, 100),
			'operation' => $operation,
			'resource_type' => $resource_type,
			'resource_id' => $resource_id ? (int) $resource_id : null,
			'idempotency_key' => (string) $idempotency_key,
			'http_status' => (int) $status,
			'error_code' => (string) $error_code,
			'replayed' => $replayed ? 1 : 0,
			'ip' => substr($ip, 0, 45),
			'created_at' => gmdate('Y-m-d H:i:s'),
		]);
	}
	// phpcs:enable
}
