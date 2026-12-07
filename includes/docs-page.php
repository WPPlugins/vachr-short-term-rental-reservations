<?php
/**
 * Links from plugin administration to the public documentation site.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

class VSTRB_Docs_Page {
	private const AVAILABLE_LANGUAGES = ['en', 'cs', 'de', 'es', 'fr', 'it', 'ja', 'nl', 'pl', 'pt', 'ru', 'sk', 'zh'];
	private const DOCS_BASE_URL = 'https://vachr.cz/documentation/';

	private static function section_ids() {
		return [
			'booking-form', 'whole-week-bookings', 'discount-codes', 'discount-by-guests', 'tourist-tax',
			'apartment-page-wizard', 'billing-form', 'accommodation-search', 'availability-calendar',
			'guest-registration', 'apartment-content-shortcodes', 'arrival-instructions', 'template-placeholders',
			'staff-notifications', 'caching', 'bank-payment-import', 'mollie-payments', 'paypal-payments', 'child-ages',
			'multilingual-apartment-content', 'admin-price-offers', 'plugin-settings', 'ai-posts',
			'google-structured-data', 'ical-sync', 'staff-escalation', 'bank-qr-payments', 'extra-guest-fee',
			'cancellation-refunds', 'payment-settings', 'invoice-settings', 'guest-chat', 'ai-assistant',
		];
	}

	private static function language() {
		$locale = '';
		if (get_current_user_id()) {
			$locale = (string) get_user_meta(get_current_user_id(), 'vstrb_admin_language', true);
		}
		if ($locale === '') {
			$locale = function_exists('get_user_locale') ? get_user_locale() : get_locale();
		}
		$language = strtolower(substr(str_replace('-', '_', $locale), 0, 2));
		return in_array($language, self::AVAILABLE_LANGUAGES, true) ? $language : 'en';
	}

	private static function article_url($section_id) {
		$index_url = self::DOCS_BASE_URL . self::language() . '/';
		if (!in_array($section_id, self::section_ids(), true)) {
			return self::tracked_url($index_url, 'documentation_index');
		}
		return self::tracked_url($index_url . rawurlencode($section_id) . '/', $section_id);
	}

	private static function tracked_url($url, $content) {
		return add_query_arg([
			'utm_source' => untrailingslashit((string) get_option('home')),
			'utm_medium' => 'wordpress_plugin',
			'utm_campaign' => 'vachr_rental_reservations_docs',
			'utm_content' => $content,
		], $url);
	}

	public static function link_admin_menu() {
		$url = self::article_url('');
		?>
		<script>
		(function () {
			var link = document.querySelector('#toplevel_page_vstrb .wp-submenu a[href*="vstrb-docs"]');
			if (!link) return;
			link.href = <?php echo wp_json_encode($url); ?>;
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
		})();
		</script>
		<?php
	}

	public static function redirect() {
		wp_redirect(self::article_url(''));
		exit;
	}

	/**
	 * Render a compact link to a public documentation article.
	 *
	 * @param string $section_id Stable documentation article ID.
	 * @param string $label Accessible description of the linked help.
	 * @return string
	 */
	public static function help_link($section_id, $label) {
		$section_id = sanitize_key($section_id);
		$label = sprintf(__('Open help: %s', 'vachr-short-term-rental-reservations'), $label);
		$url = self::article_url($section_id);
		return '<a class="vstrb-docs-help-link" href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr($label) . '" title="' . esc_attr($label) . '"><span aria-hidden="true">?</span></a>';
	}
}

add_action('admin_footer', ['VSTRB_Docs_Page', 'link_admin_menu']);
