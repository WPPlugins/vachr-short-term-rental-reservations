<?php
/**
 * Plugin Name: Vachr Short-Term Rental Reservations
 * Description: A professional short-term rental booking engine for WordPress. Includes advanced seasonal pricing (Summer, Winter, Holidays), dynamic discounts, and multi-currency support. Sync effortlessly with Airbnb, Booking.com, and more via two-way iCal integration. Features a responsive frontend calendar, customizable contact fields, additional services, automated staff task notifications with confirmation and escalation, and email notifications. Lightweight, collision-protected, and fully translatable.
 * Version: 2.2.49
 * Author: Radomir Vachr
 * Author URI: https://vachr.cz
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: vachr-short-term-rental-reservations
 * Domain Path: /languages
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if (!defined('ABSPATH')) exit;

define('VSTRB_VERSION', '2.2.49');
define('VSTRB_PLUGIN_FILE', __FILE__);
define('VSTRB_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('VSTRB_PLUGIN_URL', plugin_dir_url(__FILE__));

if (!function_exists('vstrb_log_error')) {
	function vstrb_log_error($message) {
		$line = '[' . gmdate('c') . '] ' . (string) $message . PHP_EOL;
		// Always write to the PHP/Docker error log as well as the plugin log.
		error_log(rtrim($line)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}
}

/*
 * REST responses contain live availability, quotes, and booking state. Tell
 * page-cache plugins not to create a cache entry while WordPress handles a
 * request to this plugin's REST namespace. HTTP cache headers are added to
 * the response in VSTRB_REST::disable_cache_for_api_response().
 */
$vstrb_request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
$vstrb_rest_route = isset($_REQUEST['rest_route']) ? sanitize_text_field(wp_unslash($_REQUEST['rest_route'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if (strpos($vstrb_request_uri, '/wp-json/vstrb/v1/') !== false || strpos($vstrb_rest_route, '/vstrb/v1/') === 0) {
	if (!defined('DONOTCACHEPAGE')) {
		define('DONOTCACHEPAGE', true);
	}
}
if (isset($_GET['vstrb_guest_token'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence only; the shortcode validates the signed access token.
	if (!defined('DONOTCACHEPAGE')) {
		define('DONOTCACHEPAGE', true);
	}
}

add_action('init', function() {
	$domain = 'vachr-short-term-rental-reservations';
	$locale = determine_locale();
	$mofile = VSTRB_PLUGIN_DIR . 'languages/' . $domain . '-' . $locale . '.mo';

	if (is_readable($mofile)) {
		unload_textdomain($domain, true);
		load_textdomain($domain, $mofile);
		return;
	}
}, 0);

require_once VSTRB_PLUGIN_DIR . 'includes/db.php';
require_once VSTRB_PLUGIN_DIR . 'includes/integration-events.php';
require_once VSTRB_PLUGIN_DIR . 'includes/payment-schedule.php';
require_once VSTRB_PLUGIN_DIR . 'includes/countries.php';
require_once VSTRB_PLUGIN_DIR . 'includes/staff-access.php';
require_once VSTRB_PLUGIN_DIR . 'includes/staff-tasks.php';
require_once VSTRB_PLUGIN_DIR . 'includes/cpt.php';
require_once VSTRB_PLUGIN_DIR . 'includes/shortcodes.php';
require_once VSTRB_PLUGIN_DIR . 'includes/pay-by-square.php';
require_once VSTRB_PLUGIN_DIR . 'includes/payment-qr.php';
require_once VSTRB_PLUGIN_DIR . 'includes/imap-stream-client.php';
require_once VSTRB_PLUGIN_DIR . 'includes/email-payment-import.php';
require_once VSTRB_PLUGIN_DIR . 'includes/email-channel-import.php';
require_once VSTRB_PLUGIN_DIR . 'includes/email-layout.php';
require_once VSTRB_PLUGIN_DIR . 'includes/application-result.php';
require_once VSTRB_PLUGIN_DIR . 'includes/actor-context.php';
require_once VSTRB_PLUGIN_DIR . 'includes/paypal-client.php';
require_once VSTRB_PLUGIN_DIR . 'includes/payment-support.php';
require_once VSTRB_PLUGIN_DIR . 'includes/text-utils.php';
require_once VSTRB_PLUGIN_DIR . 'includes/booking-service.php';
require_once VSTRB_PLUGIN_DIR . 'includes/offer-support.php';
require_once VSTRB_PLUGIN_DIR . 'includes/reservation-service.php';
require_once VSTRB_PLUGIN_DIR . 'includes/payment-service.php';
require_once VSTRB_PLUGIN_DIR . 'includes/cancellation-refunds.php';
require_once VSTRB_PLUGIN_DIR . 'includes/rest.php';
require_once VSTRB_PLUGIN_DIR . 'includes/api.php';
require_once VSTRB_PLUGIN_DIR . 'includes/admin.php';
require_once VSTRB_PLUGIN_DIR . 'includes/docs-page.php';
require_once VSTRB_PLUGIN_DIR . 'includes/ical.php';
require_once VSTRB_PLUGIN_DIR . 'includes/emails.php';
require_once VSTRB_PLUGIN_DIR . 'includes/guest-portal.php';
require_once VSTRB_PLUGIN_DIR . 'includes/ai-assistant.php';
require_once VSTRB_PLUGIN_DIR . 'includes/ai-memory.php';
require_once VSTRB_PLUGIN_DIR . 'includes/guest-registration-integrations.php';
add_action('elementor/elements/categories_registered', static function($elements_manager) {
	$elements_manager->add_category('vstrb-apartment', [
		'title' => 'Vachr',
		'icon' => 'eicon-building',
	]);
});
add_action('elementor/widgets/register', static function($widgets_manager) {
	if (!class_exists('\\Elementor\\Widget_Base')) {
		return;
	}
	require_once VSTRB_PLUGIN_DIR . 'includes/elementor-widgets.php';
	VSTRB_Elementor_Widgets::register_widgets($widgets_manager);
});
add_action('wp_ajax_vstrb_fetch_exchange_rate', ['VSTRB_Admin', 'ajax_fetch_exchange_rate']);
add_action('wp_ajax_vstrb_create_staff_booking_page', ['VSTRB_Staff_Tasks', 'ajax_create_booking_page']);
add_action('admin_post_vstrb_retry_cancellation_refunds', ['VSTRB_Cancellation_Refunds', 'retry_admin']);
register_activation_hook(__FILE__, ['VSTRB_DB', 'activate']);
register_deactivation_hook(__FILE__, ['VSTRB_DB', 'deactivate']);

add_action('rest_api_init', ['VSTRB_REST', 'register']);
add_action('rest_api_init', ['VSTRB_API', 'register']);
VSTRB_API::init();
VSTRB_AI_Assistant::init();
VSTRB_AI_Memory::init();

add_action('plugins_loaded', function() {
	if (get_option('vstrb_db_version') !== VSTRB_VERSION || get_option('vstrb_payment_events_schema') !== '1' || get_option('vstrb_refunds_schema') !== '1' || get_option('vstrb_provider_refunds_schema') !== '1' || get_option('vstrb_api_schema') !== '1') {
		VSTRB_DB::activate();
		update_option('vstrb_db_version', VSTRB_VERSION);
	}
});

add_action('wp_enqueue_scripts', function() {
	$frontend_asset_version = VSTRB_Shortcodes::get_frontend_asset_version();
	wp_register_style('vstrb-theme-integration', VSTRB_PLUGIN_URL . 'assets/theme-integration.css', [], $frontend_asset_version);
	wp_register_style('vstrb-tom-select', VSTRB_PLUGIN_URL . 'assets/vendor/tom-select/tom-select.default.min.css', [], '2.6.1');
	wp_register_style('vstrb-frontend', VSTRB_PLUGIN_URL . 'assets/frontend.css', ['vstrb-theme-integration', 'vstrb-tom-select'], $frontend_asset_version);
	wp_register_script('vstrb-qrcode', VSTRB_PLUGIN_URL . 'assets/vendor/qrcodejs/qrcode.min.js', [], '1.0.0', true);
	wp_register_script('vstrb-payment-qr', VSTRB_PLUGIN_URL . 'assets/payment-qr.js', ['vstrb-qrcode'], VSTRB_VERSION, true);
	wp_register_script('vstrb-tom-select', VSTRB_PLUGIN_URL . 'assets/vendor/tom-select/tom-select.complete.min.js', [], '2.6.1', true);
	wp_register_script('vstrb-frontend', VSTRB_PLUGIN_URL . 'assets/frontend.js', ['wp-api-fetch', 'vstrb-payment-qr', 'vstrb-tom-select'], $frontend_asset_version, true);
	wp_register_script('vstrb-lazy-booking', VSTRB_PLUGIN_URL . 'assets/lazy-booking.js', ['vstrb-frontend'], $frontend_asset_version, true);

	wp_localize_script('vstrb-frontend', 'VSTRB', VSTRB_Shortcodes::get_localization_data());
	wp_localize_script('vstrb-lazy-booking', 'VSTRBLazyBooking', [
		'endpoint' => esc_url_raw(rest_url('vstrb/v1/booking-form')),
		'styles'    => [
			VSTRB_PLUGIN_URL . 'assets/theme-integration.css?ver=' . rawurlencode($frontend_asset_version),
			VSTRB_PLUGIN_URL . 'assets/vendor/tom-select/tom-select.default.min.css?ver=2.6.1',
			VSTRB_PLUGIN_URL . 'assets/frontend.css?ver=' . rawurlencode($frontend_asset_version),
		],
		'loading'  => __('Free booking system by Vachr is loading', 'vachr-short-term-rental-reservations'),
		'error'    => __('The booking form could not be loaded. Please try again.', 'vachr-short-term-rental-reservations'),
	]);
});

add_action('admin_enqueue_scripts', function($hook) {
	$is_plugin_page = (strpos($hook, 'vstrb') !== false);
	$is_vstrb_unit_screen = false;
	if (in_array($hook, ['post.php', 'post-new.php', 'edit.php'], true)) {
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		$is_vstrb_unit_screen = ($screen && isset($screen->post_type) && $screen->post_type === 'vstrb_unit');
	}
	if (!$is_plugin_page && !$is_vstrb_unit_screen) return;

	$admin_asset_version = VSTRB_VERSION . '.' . (string) filemtime(VSTRB_PLUGIN_DIR . 'assets/admin.css');
	wp_enqueue_style('vstrb-admin', VSTRB_PLUGIN_URL . 'assets/admin.css', [], $admin_asset_version);
	$admin_script_version = VSTRB_VERSION . '.' . (string) filemtime(VSTRB_PLUGIN_DIR . 'assets/admin.js');
	wp_enqueue_script('vstrb-admin', VSTRB_PLUGIN_URL . 'assets/admin.js', ['jquery'], $admin_script_version, true);
	wp_localize_script('vstrb-admin', 'VSTRBAdmin', [
		'ajaxUrl' => admin_url('admin-ajax.php'),
		'createStaffBookingPageNonce' => wp_create_nonce('vstrb_create_staff_booking_page'),
	]);
});

add_filter('admin_body_class', function($classes) {
	if (isset($_GET['vstrb_modal']) && sanitize_text_field(wp_unslash($_GET['vstrb_modal'])) === '1') {
		$classes .= ' vstrb-modal-screen';
	}
	return $classes;
});
