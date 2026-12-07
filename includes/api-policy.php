<?php
/**
 * Server-side access policy for the authenticated application API.
 *
 * Authentication belongs to each API adapter. This policy controls which
 * operations and apartments a WordPress user may use. A user without a stored
 * policy has no API access, even if an administrator.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

final class VSTRB_API_Policy {
	const META_KEY = 'vstrb_api_policy';

	/**
	 * Permissions that may be granted to an API client. payments.events and
	 * payments.collect are intentionally absent: they belong to verified gateway
	 * webhooks and scheduled jobs, never to an external client.
	 */
	public static function assignable_permissions() {
		return [
			'bookings.read' => __('Read reservations', 'vachr-short-term-rental-reservations'),
			'bookings.create' => __('Create reservations', 'vachr-short-term-rental-reservations'),
			'bookings.update' => __('Edit reservations', 'vachr-short-term-rental-reservations'),
			'bookings.confirm' => __('Confirm reservations', 'vachr-short-term-rental-reservations'),
			'bookings.cancel' => __('Cancel reservations', 'vachr-short-term-rental-reservations'),
			'bookings.override_min_stay' => __('Override minimum stay', 'vachr-short-term-rental-reservations'),
			'bookings.price_override' => __('Override reservation total', 'vachr-short-term-rental-reservations'),
			'offers.update' => __('Prepare price offers', 'vachr-short-term-rental-reservations'),
			'offers.send' => __('Send price offers', 'vachr-short-term-rental-reservations'),
			'payments.read' => __('Read payments', 'vachr-short-term-rental-reservations'),
			'payments.record' => __('Record payments', 'vachr-short-term-rental-reservations'),
			'payments.link' => __('Create payment links', 'vachr-short-term-rental-reservations'),
			'invoices.read' => __('Read invoices', 'vachr-short-term-rental-reservations'),
			'invoices.issue' => __('Issue invoices', 'vachr-short-term-rental-reservations'),
			'invoices.update' => __('Edit invoices', 'vachr-short-term-rental-reservations'),
			'invoices.price_override' => __('Override invoice amount', 'vachr-short-term-rental-reservations'),
		];
	}

	/** @return array{permissions: string[], unit_ids: ?int[]}|null Null when the user has no API access. */
	public static function get($user_id) {
		$stored = get_user_meta((int) $user_id, self::META_KEY, true);
		if (!is_array($stored)) {
			return null;
		}
		$permissions = array_values(array_intersect(array_keys(self::assignable_permissions()), array_map('strval', (array) ($stored['permissions'] ?? []))));
		if (!$permissions) {
			return null;
		}
		$unit_ids = array_key_exists('unit_ids', $stored) && $stored['unit_ids'] === null ? null : array_values(array_unique(array_filter(array_map('intval', (array) ($stored['unit_ids'] ?? [])))));
		return ['permissions' => $permissions, 'unit_ids' => $unit_ids];
	}

	public static function save($user_id, array $permissions, ?array $unit_ids) {
		$permissions = array_values(array_intersect(array_keys(self::assignable_permissions()), array_map('strval', $permissions)));
		if (!$permissions) {
			delete_user_meta((int) $user_id, self::META_KEY);
			do_action('vstrb_api_policy_cleared', (int) $user_id);
			return;
		}
		update_user_meta((int) $user_id, self::META_KEY, [
			'permissions' => $permissions,
			'unit_ids' => $unit_ids === null ? null : array_values(array_unique(array_filter(array_map('intval', $unit_ids)))),
		]);
	}

	/** Builds a trusted actor from adapter-selected credentials and this user's policy. */
	public static function actor($user_id, $credential_uuid, $credential_type = 'wp-app') {
		$policy = self::get($user_id);
		if (!$policy) {
			return null;
		}
		return new VSTRB_Actor_Context(sanitize_key($credential_type) . ':' . (int) $user_id . ':' . $credential_uuid, $policy['permissions'], $policy['unit_ids']);
	}

	public static function init() {
		add_action('show_user_profile', [__CLASS__, 'render_profile_section']);
		add_action('edit_user_profile', [__CLASS__, 'render_profile_section']);
		add_action('personal_options_update', [__CLASS__, 'save_profile_section']);
		add_action('edit_user_profile_update', [__CLASS__, 'save_profile_section']);
	}

	/** @return WP_Post[] */
	public static function units() {
		return get_posts(['post_type' => 'vstrb_unit', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']);
	}

	public static function render_profile_section($user) {
		if (!current_user_can('manage_options')) {
			return;
		}
		$policy = self::get($user->ID);
		$granted = $policy ? $policy['permissions'] : [];
		$all_units = !$policy || $policy['unit_ids'] === null;
		$selected_units = $policy && $policy['unit_ids'] !== null ? $policy['unit_ids'] : [];
		wp_nonce_field('vstrb_api_policy_' . $user->ID, 'vstrb_api_policy_nonce');
		echo '<h2>' . esc_html__('Reservation API access', 'vachr-short-term-rental-reservations') . '</h2>';
		echo '<p class="description">' . esc_html__('Applies to REST API requests authenticated with this user\'s Application Password and to MCP clients approved by this user. Without any permission selected the user cannot use either API.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__('Permissions', 'vachr-short-term-rental-reservations') . '</th><td>';
		foreach (self::assignable_permissions() as $permission => $label) {
			echo '<label style="display:block"><input type="checkbox" name="vstrb_api_permissions[]" value="' . esc_attr($permission) . '"' . checked(in_array($permission, $granted, true), true, false) . '> ' . esc_html($label) . ' <code>' . esc_html($permission) . '</code></label>';
		}
		echo '</td></tr><tr><th>' . esc_html__('Apartments', 'vachr-short-term-rental-reservations') . '</th><td>';
		echo '<label style="display:block"><input type="checkbox" name="vstrb_api_all_units" value="1"' . checked($all_units, true, false) . '> ' . esc_html__('All apartments', 'vachr-short-term-rental-reservations') . '</label>';
		foreach (self::units() as $unit) {
			echo '<label style="display:block"><input type="checkbox" name="vstrb_api_units[]" value="' . esc_attr((string) $unit->ID) . '"' . checked(in_array((int) $unit->ID, $selected_units, true), true, false) . '> ' . esc_html($unit->post_title) . '</label>';
		}
		echo '</td></tr></table>';
	}

	public static function save_profile_section($user_id) {
		if (!current_user_can('manage_options') || !isset($_POST['vstrb_api_policy_nonce'])) {
			return;
		}
		if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vstrb_api_policy_nonce'])), 'vstrb_api_policy_' . (int) $user_id)) {
			return;
		}
		$permissions = isset($_POST['vstrb_api_permissions']) && is_array($_POST['vstrb_api_permissions']) ? array_map('sanitize_text_field', wp_unslash($_POST['vstrb_api_permissions'])) : [];
		$units = isset($_POST['vstrb_api_units']) && is_array($_POST['vstrb_api_units']) ? array_map('absint', wp_unslash($_POST['vstrb_api_units'])) : [];
		self::save($user_id, $permissions, !empty($_POST['vstrb_api_all_units']) ? null : $units);
	}
}
