<?php
/**
 * Settings tab for guest email layout.
 *
 * The free plugin only registers the tab and the `vstrb_guest_email` extension point
 * (see VSTRB_Emails::send_guest_mail()). The layout editor itself is provided by the
 * Pro add-on, which reports itself through the `vstrb_email_layout_pro_active` filter
 * and renders its form on the `vstrb_email_layout_pro_settings` action.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Email_Layout {
	const TAB = 'email-layout';

	public static function boot() {
		add_filter('vstrb_settings_tabs', [__CLASS__, 'add_settings_tab']);
		add_action('vstrb_settings_page_' . self::TAB, [__CLASS__, 'render_settings']);
	}

	public static function add_settings_tab($tabs) {
		$tabs[self::TAB] = __('Email Layout', 'vachr-short-term-rental-reservations');
		return $tabs;
	}

	public static function pro_active() {
		return (bool) apply_filters('vstrb_email_layout_pro_active', false);
	}

	public static function render_settings($active_tab) {
		if ($active_tab !== self::TAB) {
			return;
		}
		?>
		<tbody>
			<tr>
				<th colspan="2" style="padding-top:12px;border-bottom:1px solid #dcdcde"><?php esc_html_e('Email Layout', 'vachr-short-term-rental-reservations'); ?></th>
			</tr>
			<?php if (self::pro_active()) : ?>
				<tr><td colspan="2" style="padding-left:0"><?php do_action('vstrb_email_layout_pro_settings'); ?></td></tr>
			<?php else : ?>
				<tr>
					<td colspan="2" style="padding-left:0">
						<div class="notice notice-info inline" style="margin:0 0 12px">
							<p><strong><?php esc_html_e('This feature is activated by installing and activating the Pro module.', 'vachr-short-term-rental-reservations'); ?></strong></p>
							<p><?php esc_html_e('With Pro you can design guest emails: reorder content blocks, insert your own text with placeholders, add a multilingual signature and a branded HTML look for each email type (booking received, booking confirmed, payment received, price offer and arrival instructions).', 'vachr-short-term-rental-reservations'); ?></p>
							<p><?php esc_html_e('Until then, guest emails are sent in the default plain-text layout.', 'vachr-short-term-rental-reservations'); ?></p>
						</div>
					</td>
				</tr>
			<?php endif; ?>
		</tbody>
		<?php
	}
}

VSTRB_Email_Layout::boot();
