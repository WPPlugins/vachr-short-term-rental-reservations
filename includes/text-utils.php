<?php
/**
 * Shared plain-text normalization helpers.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Text_Utils {
	/** Decode legacy HTML entities and sanitize text before returning it as plain data. */
	public static function sanitize_plain_text($value, $multiline = false, $default = '') {
		if (is_array($value) || is_object($value)) {
			return (string) $default;
		}

		$text = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		return $multiline ? sanitize_textarea_field($text) : sanitize_text_field($text);
	}
}
