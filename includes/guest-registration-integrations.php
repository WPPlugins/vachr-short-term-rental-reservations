<?php
/** Generic guest registration platform integration status storage. */
if (!defined('ABSPATH')) exit;

final class VSTRB_Guest_Registration_Integrations {
	// These are intentional queries against the plugin's custom table.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	public static function table_name() {
		$t = VSTRB_DB::tables();
		return $t['guest_registration_integrations'];
	}

	public static function set_status(int $guest_registration_id, string $platform, string $status, ?string $error = null, ?string $sent_at = null, string $response_stamp = '', string $external_reference = '', ?string $data = null) {
		global $wpdb;
		$table = self::table_name();
		$platform = trim(strtolower((string) $platform));
		$record = [
			'guest_registration_id' => $guest_registration_id,
			'platform' => $platform,
			'status' => $status,
			'error' => $error,
			'sent_at' => $sent_at,
			'response_stamp' => $response_stamp,
			'external_reference' => $external_reference,
			'data' => $data,
		];
		$formats = ['%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s'];
		$id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE guest_registration_id=%d AND platform=%s", $guest_registration_id, $platform));
		if ($id !== null) {
			return (bool) $wpdb->update($table, $record, ['id' => $id], $formats, ['%d']);
		}
		return (bool) $wpdb->insert($table, $record, $formats);
	}
}
