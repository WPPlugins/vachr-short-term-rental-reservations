<?php
/**
 * Transport-independent result of an application operation.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

final class VSTRB_Application_Result {
	private $data;
	private $status;

	public function __construct(array $data, $status = 200) {
		$this->data = $data;
		$this->status = (int) $status;
	}

	public function get_data() {
		return $this->data;
	}

	public function get_status() {
		return $this->status;
	}

	public function is_success() {
		return $this->status >= 200 && $this->status < 300;
	}
}
