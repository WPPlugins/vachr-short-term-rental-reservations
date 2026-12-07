<?php
/**
 * Permissions established by a trusted application adapter.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

/**
 * Never construct this context from permissions supplied in a request payload.
 * WordPress, API and MCP adapters must authenticate/authorize the caller first.
 */
final class VSTRB_Actor_Context {
	private $actor_id;
	private $permissions;
	private $unit_ids;

	public function __construct($actor_id = '', array $permissions = [], ?array $unit_ids = null) {
		$this->actor_id = (string) $actor_id;
		$this->permissions = array_fill_keys($permissions, true);
		$this->unit_ids = $unit_ids === null ? null : array_values(array_unique(array_filter(array_map('intval', $unit_ids), static function ($id) { return $id > 0; })));
	}

	public function get_actor_id() {
		return $this->actor_id;
	}

	public function can($permission) {
		return isset($this->permissions[$permission]);
	}

	/** null permits all units; an explicit empty list permits none. */
	public function get_unit_ids() {
		return $this->unit_ids;
	}

	public function allows_unit($unit_id) {
		return (int) $unit_id > 0 && ($this->unit_ids === null || in_array((int) $unit_id, $this->unit_ids, true));
	}
}
