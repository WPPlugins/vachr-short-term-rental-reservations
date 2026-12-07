<?php
/**
 * Custom Post Type registration.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

class VSTRB_CPT {
	// CPT metabox rendering/saving uses custom plugin table reads/writes.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	private static function add_inline_admin_script($script) {
		if (!is_string($script) || trim($script) === '') {
			return;
		}
		wp_enqueue_script('vstrb-admin');
		$script = preg_replace('#</?script[^>]*>#i', '', $script);
		echo '<div class="vstrb-admin-script-config" data-vstrb-admin-script="' . esc_attr(base64_encode(trim((string) $script))) . '" hidden></div>';
	}

	private static function post_array($key) {
		$value = filter_input(INPUT_POST, $key, FILTER_SANITIZE_FULL_SPECIAL_CHARS, ['flags' => FILTER_REQUIRE_ARRAY]);
		if (!is_array($value)) {
			return array();
		}
		return (array) $value;
	}

	public static function get_service_pricing_types() {
		return [
			'per_stay' => esc_html__('per stay', 'vachr-short-term-rental-reservations'),
			'per_night' => esc_html__('per night', 'vachr-short-term-rental-reservations'),
			'per_person' => esc_html__('per person', 'vachr-short-term-rental-reservations'),
			'per_person_night' => esc_html__('per person/night', 'vachr-short-term-rental-reservations'),
			'percent_person_night' => esc_html__('per person/night, % of price with cap', 'vachr-short-term-rental-reservations'),
			'percent_stay' => esc_html__('% of accommodation price (per stay)', 'vachr-short-term-rental-reservations'),
			'free' => esc_html__('free (service)', 'vachr-short-term-rental-reservations'),
		];
	}

	public static function register() {
		register_post_type('vstrb_unit', [
			'labels' => [
				'name' => esc_html__('Accommodation', 'vachr-short-term-rental-reservations'),
				'singular_name' => esc_html__('Apartment', 'vachr-short-term-rental-reservations'),
				'add_new_item' => esc_html__('Add Accommodation', 'vachr-short-term-rental-reservations'),
				'edit_item' => esc_html__('Edit Apartment', 'vachr-short-term-rental-reservations'),
			],
			'public' => false,
			'show_ui' => true,
			'menu_icon' => 'dashicons-building',
			'supports' => ['thumbnail'],
			'has_archive' => false,
			'show_in_rest' => true,
		]);

		// Taxonomy for amenities
		register_taxonomy('vstrb_amenity', ['vstrb_unit'], [
			'labels' => [
				'name' => esc_html__('Amenities', 'vachr-short-term-rental-reservations'),
				'singular_name' => esc_html__('Amenity', 'vachr-short-term-rental-reservations'),
			],
			'public' => false,
			'show_ui' => false,
			'hierarchical' => false,
			'show_in_rest' => true,
		]);

		add_action('add_meta_boxes', [__CLASS__, 'metaboxes']);
		add_action('save_post_vstrb_unit', [__CLASS__, 'save_meta'], 10, 2);
		add_action('before_delete_post', [__CLASS__, 'delete_unit_details_row'], 10, 2);

		// Custom columns
		add_filter('manage_vstrb_unit_posts_columns', [__CLASS__, 'columns_head']);
		add_action('manage_vstrb_unit_posts_custom_column', [__CLASS__, 'columns_content'], 10, 2);
		add_filter('post_row_actions', [__CLASS__, 'row_actions'], 10, 2);
		add_action('admin_action_vstrb_clone_unit', [__CLASS__, 'handle_clone_unit']);
		add_action('admin_menu', [__CLASS__, 'register_page_wizard']);
		add_action('admin_post_vstrb_create_unit_page', [__CLASS__, 'handle_create_unit_page']);
		add_action('admin_action_vstrb_create_document_page', [__CLASS__, 'handle_create_document_page']);
		add_action('admin_notices', [__CLASS__, 'admin_notices']);
		add_action('admin_footer', [__CLASS__, 'render_table_footer']);
		add_action('load-post-new.php', [__CLASS__, 'redirect_new_unit_to_wizard']);
		add_filter('redirect_post_location', [__CLASS__, 'redirect_after_wizard_save'], 10, 2);
		add_filter('postbox_classes_vstrb_unit_vstrb_unit_advanced', [__CLASS__, 'advanced_metabox_classes']);
		self::register_booking_form_block();
		add_action('enqueue_block_editor_assets', [__CLASS__, 'enqueue_booking_form_block_editor_script']);
		add_action('enqueue_block_assets', [__CLASS__, 'enqueue_unit_gallery_block_editor_style']);
		self::register_search_block();
		self::register_unit_gallery_block();
	}

	private static function register_unit_gallery_block() {
		$script_path = VSTRB_PLUGIN_DIR . 'assets/unit-gallery-block.js';
		$editor_style_path = VSTRB_PLUGIN_DIR . 'assets/unit-gallery-editor.css';
		$block_editor_dependency = wp_script_is('wp-block-editor', 'registered') ? 'wp-block-editor' : 'wp-editor';
		wp_register_style(
			'vstrb-unit-gallery-block-editor',
			VSTRB_PLUGIN_URL . 'assets/unit-gallery-editor.css',
			[],
			VSTRB_VERSION . '.' . (file_exists($editor_style_path) ? (string) filemtime($editor_style_path) : '1')
		);
		wp_register_script(
			'vstrb-unit-gallery-block',
			VSTRB_PLUGIN_URL . 'assets/unit-gallery-block.js',
			['wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-server-side-render', $block_editor_dependency],
			VSTRB_VERSION . '.' . (file_exists($script_path) ? (string) filemtime($script_path) : '1'),
			true
		);
		$units = [];
		foreach (get_posts(['post_type' => 'vstrb_unit', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $unit) {
			$image_ids = self::gallery_ids($unit->ID);
			if (!$image_ids) {
				$thumbnail_id = (int) get_post_thumbnail_id($unit->ID);
				$image_ids = $thumbnail_id ? [$thumbnail_id] : [];
			}
			$images = [];
			foreach ($image_ids as $image_id) {
				$image_src = wp_get_attachment_image_src($image_id, 'thumbnail');
				if (!$image_src) continue;
				$image_title = trim((string) self::gallery_caption($unit->ID, $image_id));
				if ($image_title === '') $image_title = get_the_title($image_id);
				$images[] = ['id' => $image_id, 'url' => $image_src[0], 'title' => $image_title ?: ('#' . $image_id)];
			}
			$units[] = ['id' => (int) $unit->ID, 'title' => $unit->post_title, 'images' => $images];
		}
		wp_localize_script('vstrb-unit-gallery-block', 'VSTRBUnitGalleryBlock', [
			'units' => $units,
			'languages' => self::get_language_options(),
			'i18n' => [
				'title' => __('Apartment gallery', 'vachr-short-term-rental-reservations'),
				'description' => __('Photos assigned to an apartment.', 'vachr-short-term-rental-reservations'),
				'settings' => __('Gallery settings', 'vachr-short-term-rental-reservations'),
				'apartment' => __('Apartment', 'vachr-short-term-rental-reservations'),
				'selectUnit' => __('Select an apartment', 'vachr-short-term-rental-reservations'),
				'columns' => __('Columns', 'vachr-short-term-rental-reservations'),
				'size' => __('Image size', 'vachr-short-term-rental-reservations'),
				'sizeThumbnail' => __('Thumbnail', 'vachr-short-term-rental-reservations'),
				'sizeMedium' => __('Medium', 'vachr-short-term-rental-reservations'),
				'sizeMediumLarge' => __('Medium large', 'vachr-short-term-rental-reservations'),
				'sizeLarge' => __('Large', 'vachr-short-term-rental-reservations'),
				'sizeFull' => __('Full size', 'vachr-short-term-rental-reservations'),
				'ratio' => __('Aspect ratio', 'vachr-short-term-rental-reservations'),
				'ratioOriginal' => __('Original', 'vachr-short-term-rental-reservations'),
				'ratioSquare' => __('Square (1:1)', 'vachr-short-term-rental-reservations'),
				'ratioThreeTwo' => __('Landscape (3:2)', 'vachr-short-term-rental-reservations'),
				'ratioFourThree' => __('Landscape (4:3)', 'vachr-short-term-rental-reservations'),
				'ratioSixteenNine' => __('Widescreen (16:9)', 'vachr-short-term-rental-reservations'),
				'fit' => __('Image crop', 'vachr-short-term-rental-reservations'),
				'fitCover' => __('Crop to fill', 'vachr-short-term-rental-reservations'),
				'fitContain' => __('Fit without cropping', 'vachr-short-term-rental-reservations'),
				'photosToShow' => __('Photos to show', 'vachr-short-term-rental-reservations'),
				'showAllPhotos' => __('Show all photos', 'vachr-short-term-rental-reservations'),
				'link' => __('When a photo is clicked', 'vachr-short-term-rental-reservations'),
				'linkLightbox' => __('Open in a lightbox', 'vachr-short-term-rental-reservations'),
				'linkFile' => __('Open image in a new tab', 'vachr-short-term-rental-reservations'),
				'linkNone' => __('Do nothing', 'vachr-short-term-rental-reservations'),
				'captions' => __('Show captions', 'vachr-short-term-rental-reservations'),
				'captionLanguage' => __('Caption language', 'vachr-short-term-rental-reservations'),
				'captionLanguageAuto' => __('Use page language', 'vachr-short-term-rental-reservations'),
				'captionStyling' => __('Caption styling', 'vachr-short-term-rental-reservations'),
				'captionPlacement' => __('Caption placement', 'vachr-short-term-rental-reservations'),
				'captionBelow' => __('Below image', 'vachr-short-term-rental-reservations'),
				'captionInside' => __('Inside image', 'vachr-short-term-rental-reservations'),
				'captionOverlayPosition' => __('Position inside image', 'vachr-short-term-rental-reservations'),
				'captionTop' => __('Top', 'vachr-short-term-rental-reservations'),
				'captionBottom' => __('Bottom', 'vachr-short-term-rental-reservations'),
				'captionAlignment' => __('Caption alignment', 'vachr-short-term-rental-reservations'),
				'captionLeft' => __('Left', 'vachr-short-term-rental-reservations'),
				'captionCenter' => __('Center', 'vachr-short-term-rental-reservations'),
				'captionRight' => __('Right', 'vachr-short-term-rental-reservations'),
				'captionTextColor' => __('Caption text color', 'vachr-short-term-rental-reservations'),
				'captionBackgroundColor' => __('Caption background color', 'vachr-short-term-rental-reservations'),
				'captionFont' => __('Caption font', 'vachr-short-term-rental-reservations'),
				'captionFontInherit' => __('Theme font', 'vachr-short-term-rental-reservations'),
				'captionFontSans' => __('Sans serif', 'vachr-short-term-rental-reservations'),
				'captionFontSerif' => __('Serif', 'vachr-short-term-rental-reservations'),
				'captionFontMono' => __('Monospace', 'vachr-short-term-rental-reservations'),
				'captionFontSize' => __('Caption font size', 'vachr-short-term-rental-reservations'),
				'captionOffsetTop' => __('Offset from top edge (px)', 'vachr-short-term-rental-reservations'),
				'captionOffsetRight' => __('Offset from right edge (px)', 'vachr-short-term-rental-reservations'),
				'captionOffsetBottom' => __('Offset from bottom edge (px)', 'vachr-short-term-rental-reservations'),
				'captionOffsetLeft' => __('Offset from left edge (px)', 'vachr-short-term-rental-reservations'),
				'desktopLayout' => __('Desktop display', 'vachr-short-term-rental-reservations'),
				'mobileLayout' => __('Mobile display', 'vachr-short-term-rental-reservations'),
				'layoutGallery' => __('Classic gallery', 'vachr-short-term-rental-reservations'),
				'layoutCarousel' => __('Carousel', 'vachr-short-term-rental-reservations'),
				'previousPhoto' => __('Previous photos', 'vachr-short-term-rental-reservations'),
				'nextPhoto' => __('Next photos', 'vachr-short-term-rental-reservations'),
			],
		]);
		register_block_type('vstrb/unit-gallery', [
			'attributes' => [
				'unit' => ['type' => 'number', 'default' => 0],
				'columns' => ['type' => 'number', 'default' => 3],
				'size' => ['type' => 'string', 'default' => 'large'],
				'ratio' => ['type' => 'string', 'default' => '4-3'],
				'fit' => ['type' => 'string', 'default' => 'cover'],
				'imageIds' => ['type' => 'array', 'default' => []],
				'filterImages' => ['type' => 'boolean', 'default' => false],
				'link' => ['type' => 'string', 'default' => 'lightbox'],
				'captions' => ['type' => 'boolean', 'default' => false],
				'language' => ['type' => 'string', 'default' => ''],
				'captionPosition' => ['type' => 'string', 'default' => 'below'],
				'captionOverlayPosition' => ['type' => 'string', 'default' => 'bottom'],
				'captionAlign' => ['type' => 'string', 'default' => 'center'],
				'captionColor' => ['type' => 'string', 'default' => ''],
				'captionBackground' => ['type' => 'string', 'default' => ''],
				'captionFont' => ['type' => 'string', 'default' => 'inherit'],
				'captionFontSize' => ['type' => 'number', 'default' => 14],
				'captionOffsetTop' => ['type' => 'number', 'default' => 0],
				'captionOffsetRight' => ['type' => 'number', 'default' => 0],
				'captionOffsetBottom' => ['type' => 'number', 'default' => 0],
				'captionOffsetLeft' => ['type' => 'number', 'default' => 0],
				'desktopLayout' => ['type' => 'string', 'default' => 'gallery'],
				'mobileLayout' => ['type' => 'string', 'default' => 'carousel'],
			],
			'editor_script' => 'vstrb-unit-gallery-block',
			'editor_style' => 'vstrb-unit-gallery-block-editor',
			'render_callback' => [__CLASS__, 'render_unit_gallery_block'],
			'category' => 'widgets',
			'icon' => 'format-gallery',
			'title' => __('Apartment gallery', 'vachr-short-term-rental-reservations'),
			'supports' => ['html' => false],
		]);
	}

	public static function render_unit_gallery_block($attributes, $content = '', $block = null) {
		$attributes = (array) $attributes;
		// Gutenberg renders dynamic block previews through the REST API. Keep preview
		// images inert so their frontend lightbox does not open over the editor canvas.
		if (defined('REST_REQUEST') && REST_REQUEST && is_user_logged_in() && current_user_can('edit_posts')) {
			$attributes['link'] = 'none';
		}
		return VSTRB_Shortcodes::unit_gallery([
			'unit' => absint($attributes['unit'] ?? 0),
			'columns' => absint($attributes['columns'] ?? 3),
			'size' => sanitize_key((string) ($attributes['size'] ?? 'large')),
			'ratio' => sanitize_key((string) ($attributes['ratio'] ?? '4-3')),
			'fit' => sanitize_key((string) ($attributes['fit'] ?? 'cover')),
			'image_ids' => implode(',', array_filter(array_map('absint', (array) ($attributes['imageIds'] ?? [])))),
			'filter_images' => !empty($attributes['filterImages']) ? '1' : '0',
			'link' => sanitize_key((string) ($attributes['link'] ?? 'lightbox')),
			'captions' => !empty($attributes['captions']) ? '1' : '0',
			'language' => sanitize_text_field((string) ($attributes['language'] ?? '')),
			'caption_position' => sanitize_key((string) ($attributes['captionPosition'] ?? 'below')),
			'caption_overlay_position' => sanitize_key((string) ($attributes['captionOverlayPosition'] ?? 'bottom')),
			'caption_align' => sanitize_key((string) ($attributes['captionAlign'] ?? 'center')),
			'caption_color' => sanitize_hex_color((string) ($attributes['captionColor'] ?? '')) ?: '',
			'caption_background' => sanitize_text_field((string) ($attributes['captionBackground'] ?? '')),
			'caption_font' => sanitize_key((string) ($attributes['captionFont'] ?? 'inherit')),
			'caption_font_size' => absint($attributes['captionFontSize'] ?? 14),
			'caption_offset_top' => absint($attributes['captionOffsetTop'] ?? 0),
			'caption_offset_right' => absint($attributes['captionOffsetRight'] ?? 0),
			'caption_offset_bottom' => absint($attributes['captionOffsetBottom'] ?? 0),
			'caption_offset_left' => absint($attributes['captionOffsetLeft'] ?? 0),
			'desktop_layout' => sanitize_key((string) ($attributes['desktopLayout'] ?? 'gallery')),
			'mobile_layout' => sanitize_key((string) ($attributes['mobileLayout'] ?? 'carousel')),
		]);
	}

	private static function register_booking_form_block() {
		$script_path = VSTRB_PLUGIN_DIR . 'assets/booking-form-block.js';
		$block_editor_dependency = wp_script_is('wp-block-editor', 'registered') ? 'wp-block-editor' : 'wp-editor';
		wp_register_script(
			'vstrb-booking-form-block',
			VSTRB_PLUGIN_URL . 'assets/booking-form-block.js',
			['wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-compose', 'wp-hooks', $block_editor_dependency, 'wp-data'],
			VSTRB_VERSION . '.' . (file_exists($script_path) ? (string) filemtime($script_path) : '1'),
			true
		);
		$form_defaults = VSTRB_Shortcodes::booking_form_defaults();
		wp_localize_script('vstrb-booking-form-block', 'VSTRBBookingFormBlockI18n', [
			'paymentSettingsUrl' => current_user_can('manage_options') ? add_query_arg(['page' => 'vstrb-general', 'tab' => 'payments'], admin_url('admin.php')) : '',
			'defaultDesign' => (string) get_option('vstrb_default_form_design', 'classic'),
			'defaultLayout' => (string) get_option('vstrb_default_form_layout', 'stacked'),
			'defaultSectionOrder' => (string) get_option('vstrb_default_form_order', 'calendar,guests,services,pricing,contact,consents,payment,security,submit'),
			'defaultFieldOrder' => (string) get_option('vstrb_default_field_order', 'first_name,last_name,gender,country,email,phone,custom_fields,note'),
			'formDefaults' => $form_defaults,
			'useGlobalSetting' => __('Use global setting', 'vachr-short-term-rental-reservations'),
			'bookingForm' => __('Booking form', 'vachr-short-term-rental-reservations'),
			'configure' => __('Configure booking form', 'vachr-short-term-rental-reservations'),
			'apartment' => __('Apartment', 'vachr-short-term-rental-reservations'),
			'selectApartment' => __('Select an apartment', 'vachr-short-term-rental-reservations'),
			'currency' => __('Currency', 'vachr-short-term-rental-reservations'),
			'language' => __('Language', 'vachr-short-term-rental-reservations'),
			'layout' => __('Booking form layout override', 'vachr-short-term-rental-reservations'),
			'stacked' => __('Stacked', 'vachr-short-term-rental-reservations'),
			'twoColumns' => __('Two columns', 'vachr-short-term-rental-reservations'),
			'compact' => __('Compact', 'vachr-short-term-rental-reservations'),
			'sectionOrder' => __('Booking form section order override', 'vachr-short-term-rental-reservations'),
			'design' => __('Design override', 'vachr-short-term-rental-reservations'),
			'designClassic' => __('Classic', 'vachr-short-term-rental-reservations'),
			'designModern' => __('Modern', 'vachr-short-term-rental-reservations'),
			'designDark' => __('Dark mode', 'vachr-short-term-rental-reservations'),
			'designCompact' => __('Compact', 'vachr-short-term-rental-reservations'),
			'designOldFashion' => __('Old fashioned', 'vachr-short-term-rental-reservations'),
			'designForest' => __('Forest', 'vachr-short-term-rental-reservations'),
			'designCoastal' => __('Coastal', 'vachr-short-term-rental-reservations'),
			'designRose' => __('Rose', 'vachr-short-term-rental-reservations'),
			'designLavender' => __('Lavender', 'vachr-short-term-rental-reservations'),
			'designSunset' => __('Sunset', 'vachr-short-term-rental-reservations'),
			'designMonochrome' => __('Monochrome', 'vachr-short-term-rental-reservations'),
			'designHighContrast' => __('High contrast', 'vachr-short-term-rental-reservations'),
			'designAlpine' => __('Alpine', 'vachr-short-term-rental-reservations'),
			'designTerracotta' => __('Terracotta', 'vachr-short-term-rental-reservations'),
			'designHelp' => __('A design changes appearance only. Layout and order stay in their own settings.', 'vachr-short-term-rental-reservations'),
			'fieldOrder' => __('Contact field order override', 'vachr-short-term-rental-reservations'),
			'fieldOrderHelp' => __('Use comma-separated keys: first_name, last_name, gender, country, email, phone, custom_fields, note. Fields not listed are added at the end.', 'vachr-short-term-rental-reservations'),
			'inheritSectionOrderHelp' => __('Leave blank to use the global section order.', 'vachr-short-term-rental-reservations'),
			'inheritFieldOrderHelp' => __('Leave blank to use the global contact field order.', 'vachr-short-term-rental-reservations'),
			'monthsOverride' => __('Booking calendar months override', 'vachr-short-term-rental-reservations'),
			'columnsOverride' => __('Booking calendar columns override', 'vachr-short-term-rental-reservations'),
			'currencyOverride' => __('Currency override', 'vachr-short-term-rental-reservations'),
			'initialResults' => __('Initial accommodation results (0 to disable)', 'vachr-short-term-rental-reservations'),
			'languageOverride' => __('Language override', 'vachr-short-term-rental-reservations'),
			'countryOverride' => __('Selected country override', 'vachr-short-term-rental-reservations'),
			'leaveBlankForGlobal' => __('Leave blank to use the global setting.', 'vachr-short-term-rental-reservations'),
			'siteLanguage' => __('Site language', 'vachr-short-term-rental-reservations'),
			'none' => __('None', 'vachr-short-term-rental-reservations'),
			'enabled' => __('On', 'vachr-short-term-rental-reservations'),
			'disabled' => __('Off', 'vachr-short-term-rental-reservations'),
			'months' => __('Booking calendar months', 'vachr-short-term-rental-reservations'),
			'columns' => __('Booking calendar columns', 'vachr-short-term-rental-reservations'),
			'paymentMethods' => __('Payment methods', 'vachr-short-term-rental-reservations'),
			'openPaymentSettings' => __('Open payment settings', 'vachr-short-term-rental-reservations'),
			'stripe' => __('Payment card (Stripe)', 'vachr-short-term-rental-reservations'),
			'mollie' => __('Payment card (Mollie)', 'vachr-short-term-rental-reservations'),
			'paypal' => __('PayPal', 'vachr-short-term-rental-reservations'),
			'bankTransfer' => __('Bank transfer', 'vachr-short-term-rental-reservations'),
			'cash' => __('Cash', 'vachr-short-term-rental-reservations'),
			'gender' => __('Gender', 'vachr-short-term-rental-reservations'),
			'country' => __('Country', 'vachr-short-term-rental-reservations'),
			'children' => __('Children', 'vachr-short-term-rental-reservations'),
			'childrenAges' => __('Children ages:', 'vachr-short-term-rental-reservations'),
			'missingUnit' => __('Unit missing.', 'vachr-short-term-rental-reservations'),
		]);

		$attributes = [
			'unit' => ['type' => 'number', 'default' => 0],
			'months' => ['type' => 'number', 'default' => 0],
			'grid' => ['type' => 'number', 'default' => 0],
			'currency' => ['type' => 'string', 'default' => ''],
			'language' => ['type' => 'string', 'default' => ''],
			'enableStripe' => ['type' => 'boolean'],
			'enableMollie' => ['type' => 'boolean'],
			'enablePaypal' => ['type' => 'boolean'],
			'enableBankTransfer' => ['type' => 'boolean'],
			'enableCash' => ['type' => 'boolean'],
			'showGender' => ['type' => 'boolean'],
			'showCountry' => ['type' => 'boolean'],
			'showChildren' => ['type' => 'boolean'],
			'showChildrenAges' => ['type' => 'boolean'],
			'country' => ['type' => 'string', 'default' => ''],
			'layout' => ['type' => 'string', 'default' => ''],
			'order' => ['type' => 'string', 'default' => ''],
			'design' => ['type' => 'string', 'default' => ''],
			'fieldOrder' => ['type' => 'string', 'default' => ''],
			'discountCode' => ['type' => 'string', 'default' => ''],
			'consentKey' => ['type' => 'string', 'default' => ''],
			'consentLabel' => ['type' => 'string', 'default' => ''],
			'consentRequired' => ['type' => 'boolean', 'default' => false],
			'defer' => ['type' => 'string', 'default' => ''],
		];
		register_block_type('vstrb/booking-form', [
			'attributes' => $attributes,
			'editor_script' => 'vstrb-booking-form-block',
			'render_callback' => [__CLASS__, 'render_booking_form_block'],
			'category' => 'widgets',
			'icon' => 'calendar-alt',
			'title' => __('Booking form', 'vachr-short-term-rental-reservations'),
			'supports' => ['html' => false],
		]);
	}

	private static function register_search_block() {
		$script_path = VSTRB_PLUGIN_DIR . 'assets/search-block.js';
		$block_editor_dependency = wp_script_is('wp-block-editor', 'registered') ? 'wp-block-editor' : 'wp-editor';
		wp_register_script(
			'vstrb-search-block',
			VSTRB_PLUGIN_URL . 'assets/search-block.js',
			['wp-blocks', 'wp-element', 'wp-components', 'wp-i18n', 'wp-compose', 'wp-hooks', $block_editor_dependency, 'wp-data'],
			VSTRB_VERSION . '.' . (file_exists($script_path) ? (string) filemtime($script_path) : '1'),
			true
		);
		$text_domain = 'vachr-short-term-rental-reservations';
		wp_localize_script('vstrb-search-block', 'VSTRBSearchBlockI18n', [
			'defaultDesign' => (string) get_option('vstrb_default_form_design', 'classic'),
			'defaultLayout' => (string) get_option('vstrb_default_form_layout', 'stacked'),
			'defaultSectionOrder' => (string) get_option('vstrb_default_form_order', 'calendar,guests,services,pricing,contact,consents,payment,security,submit'),
			'defaultFieldOrder' => (string) get_option('vstrb_default_field_order', 'first_name,last_name,gender,country,email,phone,custom_fields,note'),
			'formDefaults' => VSTRB_Shortcodes::booking_form_defaults(),
			'designs' => VSTRB_Shortcodes::booking_form_design_options(),
			'useGlobalSetting' => __('Use global setting', 'vachr-short-term-rental-reservations'),
			'searchForm' => __('Accommodation search', 'vachr-short-term-rental-reservations'),
			'configure' => __('Configure search form', 'vachr-short-term-rental-reservations'),
			'unitDetails' => __('Apartment details', 'vachr-short-term-rental-reservations'),
			'configureUnitDetails' => __('Configure apartment details', 'vachr-short-term-rental-reservations'),
			'detailsLayout' => __('Details layout', 'vachr-short-term-rental-reservations'),
			'detailsDisplay' => __('Details display', 'vachr-short-term-rental-reservations'),
			'detailsIcons' => __('Icons', 'vachr-short-term-rental-reservations'),
			'detailsText' => __('Text', 'vachr-short-term-rental-reservations'),
			'detailsFields' => __('Fields to show', 'vachr-short-term-rental-reservations'),
			'detailsGrid' => __('Grid', 'vachr-short-term-rental-reservations'),
			'detailsTable' => __('Table', 'vachr-short-term-rental-reservations'),
			'configureShortcode' => __('Configure shortcode', 'vachr-short-term-rental-reservations'),
			'shortcodeSettings' => __('Shortcode settings', 'vachr-short-term-rental-reservations'),
			'shortcodeAttributes' => __('Shortcode attributes', 'vachr-short-term-rental-reservations'),
			'shortcodeDefaultsHelp' => __('Leave a field blank to use its shortcode default.', 'vachr-short-term-rental-reservations'),
			'shortcodeNoAttributes' => __('This shortcode has no configurable attributes.', 'vachr-short-term-rental-reservations'),
			'detailFields' => [
				'capacity' => __('Capacity (guests)', 'vachr-short-term-rental-reservations'),
				'children' => __('Maximum children', 'vachr-short-term-rental-reservations'),
				'rooms' => __('Rooms', 'vachr-short-term-rental-reservations'),
				'bedrooms' => __('Bedrooms', 'vachr-short-term-rental-reservations'),
				'bathrooms' => __('Bathrooms', 'vachr-short-term-rental-reservations'),
				'beds' => __('Beds', 'vachr-short-term-rental-reservations'),
				'area' => __('Floor area', 'vachr-short-term-rental-reservations'),
				'floor' => __('Floor', 'vachr-short-term-rental-reservations'),
				'address' => __('Address', 'vachr-short-term-rental-reservations'),
			],
			'searchedUnits' => __('Searched accommodation', 'vachr-short-term-rental-reservations'),
			'allUnits' => __('All accommodation', 'vachr-short-term-rental-reservations'),
			'allUnitsHelp' => __('Leave all unchecked to search all accommodation.', 'vachr-short-term-rental-reservations'),
			'apartment' => __('Apartment', 'vachr-short-term-rental-reservations'),
			'resultLayouts' => VSTRB_Shortcodes::search_card_layout_options(),
			'templates' => VSTRB_Shortcodes::search_template_options(),
			'labelModes' => VSTRB_Shortcodes::search_label_options(),
			'formLabels' => __('Field labels', 'vachr-short-term-rental-reservations'),
			'template' => __('Template', 'vachr-short-term-rental-reservations'),
			'templateHelp' => __('A template sets the form look and the default result layout, description, amenities and link. Individual options below still override it.', 'vachr-short-term-rental-reservations'),
			'searchCardDefaults' => VSTRB_Shortcodes::search_card_defaults(),
			'resultLayout' => __('Result layout override', 'vachr-short-term-rental-reservations'),
			'descriptionOverride' => __('Apartment description', 'vachr-short-term-rental-reservations'),
			'descriptionHide' => __('Hide', 'vachr-short-term-rental-reservations'),
			'descriptionShort' => __('Short excerpt', 'vachr-short-term-rental-reservations'),
			'descriptionFull' => __('Full text', 'vachr-short-term-rental-reservations'),
			'showAmenities' => __('Amenities list', 'vachr-short-term-rental-reservations'),
			'showLink' => __('Apartment page link', 'vachr-short-term-rental-reservations'),
			'showRooms' => __('Rooms filter', 'vachr-short-term-rental-reservations'),
			'showArea' => __('Area filter', 'vachr-short-term-rental-reservations'),
			'showLocation' => __('Address filter', 'vachr-short-term-rental-reservations'),
			'showAmenityFilter' => __('Amenities filter', 'vachr-short-term-rental-reservations'),
			'selectAction' => __('After clicking Select', 'vachr-short-term-rental-reservations'),
			'selectDetail' => __('Show all apartment details, then the booking form', 'vachr-short-term-rental-reservations'),
			'selectPage' => __('Open the apartment page (falls back to details when no page is set)', 'vachr-short-term-rental-reservations'),
			'selectBooking' => __('Open the booking form directly', 'vachr-short-term-rental-reservations'),
			'layout' => __('Booking form layout override', 'vachr-short-term-rental-reservations'),
			'stacked' => __('Stacked', 'vachr-short-term-rental-reservations'),
			'twoColumns' => __('Two columns', 'vachr-short-term-rental-reservations'),
			'compact' => __('Compact', 'vachr-short-term-rental-reservations'),
			'sectionOrder' => __('Booking form section order override', 'vachr-short-term-rental-reservations'),
			'design' => __('Design override', 'vachr-short-term-rental-reservations'),
			'fieldOrder' => __('Contact field order override', 'vachr-short-term-rental-reservations'),
			'currencyOverride' => __('Currency override', 'vachr-short-term-rental-reservations'),
			'languageOverride' => __('Language override', 'vachr-short-term-rental-reservations'),
			'countryOverride' => __('Selected country override', 'vachr-short-term-rental-reservations'),
			'phonePrefixOverride' => __('Default phone prefix', 'vachr-short-term-rental-reservations'),
			'phonePrefixHelp' => __('Enter a calling code such as +420. Leave blank to use the selected country or browser locale.', 'vachr-short-term-rental-reservations'),
			'leaveBlankForGlobal' => __('Leave blank to use the global setting.', 'vachr-short-term-rental-reservations'),
			'siteLanguage' => __('Site language', 'vachr-short-term-rental-reservations'),
			'none' => __('None', 'vachr-short-term-rental-reservations'),
			'enabled' => __('On', 'vachr-short-term-rental-reservations'),
			'disabled' => __('Off', 'vachr-short-term-rental-reservations'),
			'paymentMethods' => __('Payment methods', 'vachr-short-term-rental-reservations'),
			'stripe' => __('Payment card (Stripe)', 'vachr-short-term-rental-reservations'),
			'mollie' => __('Payment card (Mollie)', 'vachr-short-term-rental-reservations'),
			'paypal' => __('PayPal', 'vachr-short-term-rental-reservations'),
			'bankTransfer' => __('Bank transfer', 'vachr-short-term-rental-reservations'),
			'cash' => __('Cash', 'vachr-short-term-rental-reservations'),
			'gender' => __('Gender', 'vachr-short-term-rental-reservations'),
			'country' => __('Country', 'vachr-short-term-rental-reservations'),
			'children' => __('Children', 'vachr-short-term-rental-reservations'),
			'childrenAges' => __('Children ages:', 'vachr-short-term-rental-reservations'),
		]);

		register_block_type('vstrb/search', [
			'attributes' => [
				'units' => ['type' => 'string', 'default' => ''],
				'initialResults' => ['type' => 'number', 'default' => 3],
				'months' => ['type' => 'number', 'default' => 0],
				'grid' => ['type' => 'number', 'default' => 0],
				'currency' => ['type' => 'string', 'default' => ''],
				'language' => ['type' => 'string', 'default' => ''],
				'enableStripe' => ['type' => 'boolean'],
				'enableMollie' => ['type' => 'boolean'],
				'enablePaypal' => ['type' => 'boolean'],
				'enableBankTransfer' => ['type' => 'boolean'],
				'enableCash' => ['type' => 'boolean'],
				'showGender' => ['type' => 'boolean'],
				'showCountry' => ['type' => 'boolean'],
				'showChildren' => ['type' => 'boolean'],
				'showChildrenAges' => ['type' => 'boolean'],
				'country' => ['type' => 'string', 'default' => ''],
				'phonePrefix' => ['type' => 'string', 'default' => ''],
				'layout' => ['type' => 'string', 'default' => ''],
				'design' => ['type' => 'string', 'default' => ''],
				'order' => ['type' => 'string', 'default' => ''],
				'fieldOrder' => ['type' => 'string', 'default' => ''],
				'consentKey' => ['type' => 'string', 'default' => ''],
				'consentLabel' => ['type' => 'string', 'default' => ''],
				'consentRequired' => ['type' => 'boolean', 'default' => false],
				'resultLayout' => ['type' => 'string', 'default' => ''],
				'template' => ['type' => 'string', 'default' => ''],
				'showDescription' => ['type' => 'string', 'default' => ''],
				'showAmenities' => ['type' => 'boolean'],
				'showLink' => ['type' => 'boolean'],
				'showRooms' => ['type' => 'boolean'],
				'showArea' => ['type' => 'boolean'],
				'showLocation' => ['type' => 'boolean'],
				'showAmenityFilter' => ['type' => 'boolean'],
				'formLabels' => ['type' => 'string', 'default' => ''],
				'selectAction' => ['type' => 'string', 'default' => ''],
			],
			'editor_script' => 'vstrb-search-block',
			'render_callback' => [__CLASS__, 'render_search_block'],
			'category' => 'widgets',
			'icon' => 'search',
			'title' => __('Accommodation search', 'vachr-short-term-rental-reservations'),
			'supports' => ['html' => false],
		]);
	}

	public static function render_search_block($attributes, $content = '', $block = null) {
		$attributes = (array) $attributes;
		$shortcode_attributes = [
			'units' => implode(',', array_filter(array_map('absint', explode(',', (string) ($attributes['units'] ?? ''))))),
			'initial_results' => max(0, min(100, absint($attributes['initialResults'] ?? 3))),
			'design' => sanitize_key((string) ($attributes['design'] ?? '')),
			'layout' => sanitize_key((string) ($attributes['layout'] ?? '')),
			'order' => sanitize_text_field((string) ($attributes['order'] ?? '')),
			'field_order' => sanitize_text_field((string) ($attributes['fieldOrder'] ?? '')),
			'consent_key' => sanitize_key((string) ($attributes['consentKey'] ?? '')),
			'consent_label' => sanitize_textarea_field((string) ($attributes['consentLabel'] ?? '')),
			'consent_required' => !empty($attributes['consentRequired']) ? '1' : '0',
			'result_layout' => sanitize_key((string) ($attributes['resultLayout'] ?? '')),
			'template' => sanitize_key((string) ($attributes['template'] ?? '')),
			'form_labels' => sanitize_key((string) ($attributes['formLabels'] ?? '')),
			'show_description' => sanitize_key((string) ($attributes['showDescription'] ?? '')),
			'select_action' => sanitize_key((string) ($attributes['selectAction'] ?? '')),
		];
		$months = absint($attributes['months'] ?? 0);
		$grid = absint($attributes['grid'] ?? 0);
		if ($months > 0) $shortcode_attributes['months'] = max(1, min(12, $months));
		if ($grid > 0) $shortcode_attributes['grid'] = max(1, min(6, $months > 0 ? $months : 12, $grid));
		$currency = strtoupper(sanitize_text_field((string) ($attributes['currency'] ?? '')));
		if (preg_match('/^[A-Z]{3}$/', $currency)) $shortcode_attributes['currency'] = $currency;
		$language = sanitize_text_field((string) ($attributes['language'] ?? ''));
		if (preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) $shortcode_attributes['language'] = $language;
		$country = strtoupper(sanitize_text_field((string) ($attributes['country'] ?? '')));
		if ($country !== '' && VSTRB_Countries::is_valid($country)) $shortcode_attributes['country'] = $country;
		$phone_prefix = sanitize_text_field((string) ($attributes['phonePrefix'] ?? ''));
		if (preg_match('/^\+[0-9]{1,4}$/', $phone_prefix) && in_array($phone_prefix, array_column(VSTRB_Countries::phone_codes(), 'prefix'), true)) $shortcode_attributes['phone_prefix'] = $phone_prefix;
		foreach ([
			'enableStripe' => 'enable_stripe', 'enableMollie' => 'enable_mollie', 'enablePaypal' => 'enable_paypal',
			'enableBankTransfer' => 'enable_bank_transfer', 'enableCash' => 'enable_cash',
			'showGender' => 'show_gender', 'showCountry' => 'show_country',
			'showChildren' => 'show_children', 'showChildrenAges' => 'show_children_ages',
		] as $block_key => $shortcode_key) {
			if (isset($attributes[$block_key]) && is_bool($attributes[$block_key])) {
				$shortcode_attributes[$shortcode_key] = $attributes[$block_key] ? '1' : '0';
			}
		}
		foreach (['showAmenities' => 'show_amenities', 'showLink' => 'show_link', 'showRooms' => 'show_rooms', 'showArea' => 'show_area', 'showLocation' => 'show_location', 'showAmenityFilter' => 'show_amenity_filter'] as $block_key => $shortcode_key) {
			if (isset($attributes[$block_key]) && is_bool($attributes[$block_key])) {
				$shortcode_attributes[$shortcode_key] = $attributes[$block_key] ? '1' : '0';
			}
		}

		return VSTRB_Shortcodes::search_form($shortcode_attributes);
	}

	public static function enqueue_booking_form_block_editor_script() {
		wp_enqueue_script('vstrb-booking-form-block');
		wp_enqueue_script('vstrb-search-block');
		wp_enqueue_script('vstrb-unit-gallery-block');
		wp_enqueue_style('vstrb-unit-gallery-editor', VSTRB_PLUGIN_URL . 'assets/frontend.css', [], VSTRB_VERSION);
	}

	public static function enqueue_unit_gallery_block_editor_style() {
		if (is_admin()) {
			wp_enqueue_style('vstrb-unit-gallery-block-editor');
		}
	}

	public static function render_booking_form_block($attributes, $content = '', $block = null) {
		$attributes = wp_parse_args((array) $attributes, [
			'unit' => 0,
			'months' => 0,
			'grid' => 0,
			'currency' => '',
			'language' => '',
			'enableStripe' => null,
			'enableMollie' => null,
			'enablePaypal' => null,
			'enableBankTransfer' => null,
			'enableCash' => null,
			'showGender' => null,
			'showCountry' => null,
			'showChildren' => null,
			'showChildrenAges' => null,
			'country' => '',
			'layout' => '',
			'order' => '',
			'design' => '',
			'fieldOrder' => '',
			'discountCode' => '',
			'consentKey' => '',
			'consentLabel' => '',
			'consentRequired' => false,
			'defer' => '',
		]);
		$months = absint($attributes['months']);
		$grid = absint($attributes['grid']);
		$currency = strtoupper(sanitize_text_field((string) $attributes['currency']));
		$language = sanitize_text_field((string) $attributes['language']);
		if ($language !== '' && !preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) {
			$language = '';
		}
		$layout = sanitize_key((string) $attributes['layout']);
		if ($layout !== '' && !in_array($layout, ['stacked', 'two-column', 'compact'], true)) {
			$layout = '';
		}
		$order = sanitize_text_field((string) $attributes['order']);
		$country = strtoupper(sanitize_text_field((string) $attributes['country']));
		if ($country !== '' && !VSTRB_Countries::is_valid($country)) {
			$country = '';
		}
		$discount_code = substr(preg_replace('/[^A-Z0-9_-]/', '', strtoupper(trim((string) $attributes['discountCode']))), 0, 64);
		$consent_key = sanitize_key((string) $attributes['consentKey']);
		$consent_label = sanitize_textarea_field((string) $attributes['consentLabel']);
		$defer = in_array((string) $attributes['defer'], ['', '0', '1'], true) ? (string) $attributes['defer'] : '';

		$shortcode_attributes = [
			'unit' => absint($attributes['unit']),
			'design' => sanitize_key((string) $attributes['design']),
			'discount_code' => $discount_code,
			'consent_key' => $consent_key,
			'consent_label' => $consent_label,
			'consent_required' => !empty($attributes['consentRequired']) ? '1' : '0',
			'defer' => $defer,
		];
		if ($months > 0) $shortcode_attributes['months'] = max(1, min(12, $months));
		if ($grid > 0) $shortcode_attributes['grid'] = max(1, min(6, $months > 0 ? $months : 12, $grid));
		if ($currency !== '') $shortcode_attributes['currency'] = $currency;
		if ($language !== '') $shortcode_attributes['language'] = $language;
		foreach ([
			'enableStripe' => 'enable_stripe', 'enableMollie' => 'enable_mollie', 'enablePaypal' => 'enable_paypal',
			'enableBankTransfer' => 'enable_bank_transfer', 'enableCash' => 'enable_cash',
			'showGender' => 'show_gender', 'showCountry' => 'show_country',
			'showChildren' => 'show_children', 'showChildrenAges' => 'show_children_ages',
		] as $block_key => $shortcode_key) {
			if (is_bool($attributes[$block_key])) {
				$shortcode_attributes[$shortcode_key] = $attributes[$block_key] ? '1' : '0';
			}
		}
		if ($country !== '') $shortcode_attributes['country'] = $country;
		if ($layout !== '') {
			$shortcode_attributes['layout'] = $layout;
		}
		if ($order !== '') {
			$shortcode_attributes['order'] = $order;
		}
		$field_order = sanitize_text_field((string) $attributes['fieldOrder']);
		if ($field_order !== '') {
			$shortcode_attributes['field_order'] = $field_order;
		}

		return VSTRB_Shortcodes::booking_form($shortcode_attributes);
	}

	public static function redirect_new_unit_to_wizard() {
		$post_type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wizard = isset($_GET['vstrb_wizard']) ? sanitize_key(wp_unslash($_GET['vstrb_wizard'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ($post_type !== 'vstrb_unit' || $wizard === '1') {
			return;
		}

		wp_safe_redirect(add_query_arg([
			'post_type' => 'vstrb_unit',
			'vstrb_wizard' => '1',
		], admin_url('post-new.php')));
		exit;
	}

	public static function redirect_after_wizard_save($location, $post_id) {
		$wizard_complete = filter_input(INPUT_POST, 'vstrb_wizard_complete', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
		if ((string) $wizard_complete !== '1' || get_post_type($post_id) !== 'vstrb_unit') {
			return $location;
		}
		if (
			!isset($_POST['vstrb_unit_meta_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vstrb_unit_meta_nonce'])), 'vstrb_unit_meta')
		) {
			return $location;
		}

		return admin_url('edit.php?post_type=vstrb_unit');
	}

	public static function advanced_metabox_classes($classes) {
		$classes = is_array($classes) ? $classes : [];
		if (!in_array('closed', $classes, true)) {
			$classes[] = 'closed';
		}
		return $classes;
	}

	public static function row_actions($actions, $post) {
		if (!$post || $post->post_type !== 'vstrb_unit' || !current_user_can('edit_post', $post->ID)) {
			return $actions;
		}

		$clone_url = wp_nonce_url(
			admin_url('admin.php?action=vstrb_clone_unit&post=' . (int) $post->ID),
			'vstrb_clone_unit_' . (int) $post->ID
		);
		$actions['vstrb_clone'] = '<a href="' . esc_url($clone_url) . '" aria-label="' . esc_attr__('Clone Apartment', 'vachr-short-term-rental-reservations') . '">' . esc_html__('Clone', 'vachr-short-term-rental-reservations') . '</a>';
		$actions['vstrb_create_page'] = '<a href="' . esc_url(add_query_arg([
			'post_type' => 'vstrb_unit',
			'page' => 'vstrb-create-unit-page',
			'unit_id' => (int) $post->ID,
		], admin_url('edit.php'))) . '">' . esc_html__('Create apartment page', 'vachr-short-term-rental-reservations') . '</a>';
		$document_page_url = wp_nonce_url(
			admin_url('admin.php?action=vstrb_create_document_page&post=' . (int) $post->ID),
			'vstrb_create_document_page_' . (int) $post->ID
		);
		$actions['vstrb_create_document_page'] = '<a href="' . esc_url($document_page_url) . '">' . esc_html__('Create document collection page', 'vachr-short-term-rental-reservations') . '</a>';

		return $actions;
	}

	/** Create a draft page containing the guest document collection form. */
	public static function handle_create_document_page() {
		$unit_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
		if ($unit_id <= 0) {
			wp_die(esc_html__('Invalid or missing apartment.', 'vachr-short-term-rental-reservations'));
		}

		if (!current_user_can('edit_pages') || !current_user_can('edit_post', $unit_id)) {
			wp_die(esc_html__('You are not allowed to create pages.', 'vachr-short-term-rental-reservations'));
		}

		check_admin_referer('vstrb_create_document_page_' . $unit_id);

		$unit = get_post($unit_id);
		if (!$unit || $unit->post_type !== 'vstrb_unit' || $unit->post_status === 'trash') {
			wp_die(esc_html__('Invalid or missing apartment.', 'vachr-short-term-rental-reservations'));
		}

		$page_id = wp_insert_post([
			'post_type' => 'page',
			'post_status' => 'draft',
			'post_title' => sprintf(
				/* translators: %s: accommodation name. */
				__('Guest document collection – %s', 'vachr-short-term-rental-reservations'),
				$unit->post_title
			),
			'post_content' => sprintf('[vstrb_guest_registration unit="%d"]', $unit_id),
			'post_author' => get_current_user_id(),
		], true);

		if (is_wp_error($page_id)) {
			wp_die(esc_html($page_id->get_error_message()));
		}

		update_post_meta($page_id, '_vstrb_guest_document_page_unit_id', $unit_id);
		$thumbnail_id = get_post_thumbnail_id($unit_id);
		if ($thumbnail_id) {
			set_post_thumbnail($page_id, $thumbnail_id);
		}

		wp_safe_redirect(add_query_arg([
			'post' => (int) $page_id,
			'action' => 'edit',
			'vstrb_document_page_created' => '1',
		], admin_url('post.php')));
		exit;
	}

	public static function register_page_wizard() {
		add_submenu_page(
			'edit.php?post_type=vstrb_unit',
			esc_html__('Create apartment page', 'vachr-short-term-rental-reservations'),
			esc_html__('Create apartment page', 'vachr-short-term-rental-reservations'),
			'edit_pages',
			'vstrb-create-unit-page',
			[__CLASS__, 'render_page_wizard']
		);
	}

	private static function page_wizard_languages() {
		$languages = array_map('trim', explode(',', (string) get_option('vstrb_available_languages', 'cs,en,sk,de,pl,fr,es,it,nl,pt,ru,uk,ja,zh')));
		return array_values(array_unique(array_filter(array_map(function($language) {
			$language = str_replace('-', '_', sanitize_text_field($language));
			return preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language) ? $language : '';
		}, $languages))));
	}

	private static function page_wizard_currencies() {
		$currencies = array_map('trim', explode(',', (string) get_option('vstrb_available_currencies', 'EUR')));
		return array_values(array_unique(array_filter(array_map(function($currency) {
			$currency = strtoupper(sanitize_text_field($currency));
			return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : '';
		}, $currencies))));
	}

	private static function wizard_currency_catalog() {
		return array_values(array_filter(array_map('trim', explode(',', 'AED,AFN,ALL,AMD,ANG,AOA,ARS,AUD,AWG,AZN,BAM,BBD,BDT,BGN,BHD,BIF,BMD,BND,BOB,BOV,BRL,BSD,BTN,BWP,BYN,BZD,CAD,CDF,CHE,CHF,CHW,CLF,CLP,CNY,COP,COU,CRC,CUC,CUP,CVE,CZK,DJF,DKK,DOP,DZD,EGP,ERN,ETB,EUR,FJD,FKP,GBP,GEL,GHS,GIP,GMD,GNF,GTQ,GYD,HKD,HNL,HTG,HUF,IDR,ILS,INR,IQD,IRR,ISK,JMD,JOD,JPY,KES,KGS,KHR,KMF,KPW,KRW,KWD,KYD,KZT,LAK,LBP,LKR,LRD,LSL,LYD,MAD,MDL,MGA,MKD,MMK,MNT,MOP,MRU,MUR,MVR,MWK,MXN,MXV,MYR,MZN,NAD,NGN,NIO,NOK,NPR, NZD,OMR,PAB,PEN,PGK,PHP,PKR,PLN,PYG,QAR,RON,RSD,RUB,RWF,SAR,SBD,SCR,SDG,SEK,SGD,SHP,SLE,SLL,SOS,SRD,SSP,STN,SVC,SYP,SZL,THB,TJS,TMT,TND,TOP,TRY,TTD,TWD,TZS,UAH,UGX,USD,USN,UYI,UYU,UYW,UZS,VED,VEF,VES,VND,VUV,WST,XAF,XAG,XAU,XCD,XOF,XPD,XPF,XPT,YER,ZAR,ZMW,ZWL'))));
	}

	private static function elementor_is_active() {
		return defined('ELEMENTOR_VERSION') && class_exists('\\Elementor\\Plugin');
	}

	public static function render_page_wizard() {
		if (!current_user_can('edit_pages')) {
			wp_die(esc_html__('You are not allowed to create pages.', 'vachr-short-term-rental-reservations'));
		}
		$selected_unit = isset($_GET['unit_id']) ? absint($_GET['unit_id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'draft', 'private'],
			'numberposts' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
		]);
		$languages = self::page_wizard_languages();
		$currencies = self::page_wizard_currencies();
		$form_defaults = VSTRB_Shortcodes::booking_form_defaults();
		$ai_pages_available = class_exists('VAP_Page_Generator') && method_exists('VAP_Page_Generator', 'generate_apartment_page');
		$elementor_available = self::elementor_is_active();
		$payments_settings_url = add_query_arg(['page' => 'vstrb-general', 'tab' => 'payments'], admin_url('admin.php'));
		?>
		<div class="wrap vstrb-page-wizard-wrap">
			<h1><?php esc_html_e('Create apartment page', 'vachr-short-term-rental-reservations'); ?> <?php echo VSTRB_Docs_Page::help_link('apartment-page-wizard', __('Create apartment page', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></h1>
			<p><?php esc_html_e('Create an editable WordPress page from a prepared apartment layout. You can finish the text and images in Gutenberg afterwards.', 'vachr-short-term-rental-reservations'); ?></p>
			<?php if (!$units) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e('Create an apartment before creating its page.', 'vachr-short-term-rental-reservations'); ?></p></div>
			<?php else : ?>
			<form class="vstrb-page-wizard" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="vstrb_create_unit_page">
				<?php wp_nonce_field('vstrb_create_unit_page', 'vstrb_create_unit_page_nonce'); ?>
				<ol class="vstrb-page-wizard__progress" aria-label="<?php esc_attr_e('Page creation progress', 'vachr-short-term-rental-reservations'); ?>">
					<li class="is-active" data-vstrb-page-progress="0"><span>1</span><?php esc_html_e('Apartment', 'vachr-short-term-rental-reservations'); ?></li>
					<li data-vstrb-page-progress="1"><span>2</span><?php esc_html_e('Language and currency', 'vachr-short-term-rental-reservations'); ?></li>
					<li data-vstrb-page-progress="2"><span>3</span><?php esc_html_e('Page layout', 'vachr-short-term-rental-reservations'); ?></li>
					<?php if ($ai_pages_available) : ?><li data-vstrb-page-progress="3" data-vstrb-page-ai-progress><span>4</span><?php esc_html_e('AI content (optional)', 'vachr-short-term-rental-reservations'); ?></li><?php endif; ?>
				</ol>
				<section data-vstrb-page-step="0">
					<h2><?php esc_html_e('Choose an apartment', 'vachr-short-term-rental-reservations'); ?></h2>
					<p><label><strong><?php esc_html_e('Apartment', 'vachr-short-term-rental-reservations'); ?></strong><br><select name="unit_id" required class="regular-text" data-vstrb-page-unit>
						<option value=""><?php esc_html_e('Select an apartment', 'vachr-short-term-rental-reservations'); ?></option>
						<?php foreach ($units as $unit) : ?><option value="<?php echo (int) $unit->ID; ?>" data-title="<?php echo esc_attr($unit->post_title); ?>" <?php selected($selected_unit, $unit->ID); ?>><?php echo esc_html($unit->post_title); ?></option><?php endforeach; ?>
					</select></label></p>
					<p><label><strong><?php esc_html_e('Page title', 'vachr-short-term-rental-reservations'); ?></strong><br><input type="text" name="page_title" class="regular-text" required data-vstrb-page-title></label></p>
				</section>
				<section data-vstrb-page-step="1" hidden>
					<h2><?php esc_html_e('Choose language and currency', 'vachr-short-term-rental-reservations'); ?></h2>
					<div class="vstrb-page-wizard__fields"><p><label><strong><?php esc_html_e('Language', 'vachr-short-term-rental-reservations'); ?></strong><br><select name="language" required><?php foreach ($languages as $language) : ?><option value="<?php echo esc_attr($language); ?>"><?php echo esc_html(strtoupper($language)); ?></option><?php endforeach; ?></select></label></p>
					<p><label><strong><?php esc_html_e('Currency', 'vachr-short-term-rental-reservations'); ?></strong><br><select name="currency" required><?php foreach ($currencies as $currency) : ?><option value="<?php echo esc_attr($currency); ?>"><?php echo esc_html($currency); ?></option><?php endforeach; ?></select></label></p></div>
					<p class="description"><?php esc_html_e('The selected values will be inserted into the booking, calendar, description, and amenities shortcodes.', 'vachr-short-term-rental-reservations'); ?></p>
				</section>
				<section data-vstrb-page-step="2" hidden>
					<h2><?php esc_html_e('Choose a starting layout', 'vachr-short-term-rental-reservations'); ?></h2>
					<?php if ($elementor_available) : ?>
					<fieldset class="vstrb-page-wizard__sections"><legend><strong><?php esc_html_e('Page editor', 'vachr-short-term-rental-reservations'); ?></strong></legend><p class="description"><?php esc_html_e('Choose which editor to use for the new page. Elementor pages use dedicated Vachr widgets with their own settings.', 'vachr-short-term-rental-reservations'); ?></p><label><input type="radio" name="page_editor" value="gutenberg" checked data-vstrb-page-editor> Gutenberg</label><br><label><input type="radio" name="page_editor" value="elementor" data-vstrb-page-editor> Elementor</label></fieldset>
					<?php else : ?><input type="hidden" name="page_editor" value="gutenberg"><?php endif; ?>
					<div class="vstrb-layout-legend"><span class="is-gallery"><?php esc_html_e('Photos', 'vachr-short-term-rental-reservations'); ?></span><span class="is-calendar"><?php esc_html_e('Calendar', 'vachr-short-term-rental-reservations'); ?></span><span class="is-text"><?php esc_html_e('Description', 'vachr-short-term-rental-reservations'); ?></span><span class="is-list"><?php esc_html_e('Amenities', 'vachr-short-term-rental-reservations'); ?></span><span class="is-form"><?php esc_html_e('Booking', 'vachr-short-term-rental-reservations'); ?></span></div>
					<div class="vstrb-page-layouts">
						<label><input type="radio" name="layout" value="single_column"><span><strong><?php esc_html_e('Everything one below another', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--description" aria-hidden="true"><i class="is-gallery"></i><i class="is-text"></i><i class="is-list"></i><i class="is-calendar"></i><i class="is-form"></i></span><small><?php esc_html_e('A simple single-column page. The selected sections appear in the order below.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
						<label><input type="radio" name="layout" value="calendar_first" checked><span><strong><?php esc_html_e('Calendar first', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--calendar" aria-hidden="true"><i class="is-gallery"></i><i class="is-calendar"></i><i class="is-text"></i><i class="is-form"></i></span><small><?php esc_html_e('Photos, availability calendar, description, amenities, and booking form.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
						<label><input type="radio" name="layout" value="description_first"><span><strong><?php esc_html_e('Description first', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--description" aria-hidden="true"><i class="is-gallery"></i><i class="is-text"></i><i class="is-list"></i><i class="is-calendar"></i><i class="is-form"></i></span><small><?php esc_html_e('Photos and description lead into amenities, availability, and booking.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
						<label><input type="radio" name="layout" value="booking_first"><span><strong><?php esc_html_e('Booking first', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--booking" aria-hidden="true"><i class="is-gallery"></i><i class="is-form"></i><i class="is-text"></i><i class="is-calendar"></i></span><small><?php esc_html_e('Lead visitors directly from photos to the booking form.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
						<label><input type="radio" name="layout" value="columns"><span><strong><?php esc_html_e('Two-column presentation', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--columns" aria-hidden="true"><i class="is-gallery"></i><i class="is-text"></i><i class="is-list"></i><i class="is-calendar"></i><i class="is-form"></i></span><small><?php esc_html_e('Description and amenities side by side, followed by calendar and booking.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
						<label><input type="radio" name="layout" value="gallery_booking"><span><strong><?php esc_html_e('Photos with booking panel', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--split" aria-hidden="true"><i class="is-gallery"></i><i class="is-form"></i><i class="is-text"></i><i class="is-calendar"></i></span><small><?php esc_html_e('Place the photo area and booking form next to each other.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
						<label><input type="radio" name="layout" value="compact_grid"><span><strong><?php esc_html_e('Compact grid', 'vachr-short-term-rental-reservations'); ?></strong><span class="vstrb-layout-preview vstrb-layout-preview--grid" aria-hidden="true"><i class="is-gallery"></i><i class="is-calendar"></i><i class="is-text"></i><i class="is-form"></i></span><small><?php esc_html_e('A balanced two-column layout for shorter apartment pages.', 'vachr-short-term-rental-reservations'); ?></small></span></label>
					</div>
					<fieldset class="vstrb-page-wizard__sections"><legend><strong><?php esc_html_e('Sections to include', 'vachr-short-term-rental-reservations'); ?></strong></legend><p class="description"><?php esc_html_e('Choose exactly what belongs on the page. For example, you can use only the booking form and omit the availability calendar.', 'vachr-short-term-rental-reservations'); ?></p><input type="hidden" name="page_sections_present" value="1"><label><input type="checkbox" name="page_sections[]" value="gallery" checked> <?php esc_html_e('Photos', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="page_sections[]" value="description" checked> <?php esc_html_e('Description', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="page_sections[]" value="details" checked> <?php esc_html_e('Property details (layout, size, address)', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="page_sections[]" value="amenities" checked> <?php esc_html_e('Amenities', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="page_sections[]" value="calendar"> <?php esc_html_e('Availability calendar', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="page_sections[]" value="booking" checked> <?php esc_html_e('Booking form', 'vachr-short-term-rental-reservations'); ?></label></fieldset>
					<div class="vstrb-page-wizard__fields"><p><label><strong><?php esc_html_e('Booking form layout override', 'vachr-short-term-rental-reservations'); ?></strong><br><select name="booking_form_layout"><option value="" selected><?php esc_html_e('Use global settings', 'vachr-short-term-rental-reservations'); ?></option><option value="stacked"><?php esc_html_e('Stacked', 'vachr-short-term-rental-reservations'); ?></option><option value="two-column"><?php esc_html_e('Two columns', 'vachr-short-term-rental-reservations'); ?></option><option value="compact"><?php esc_html_e('Compact', 'vachr-short-term-rental-reservations'); ?></option></select></label></p><p><label><strong><?php esc_html_e('Booking form section order override', 'vachr-short-term-rental-reservations'); ?></strong><br><input type="text" name="booking_form_order" class="regular-text" value="" placeholder="calendar,guests,services,pricing,contact,consents,payment,security,submit"><small class="description"><?php esc_html_e('Leave blank to use the global order. Otherwise use comma-separated sections; omitted sections are appended automatically.', 'vachr-short-term-rental-reservations'); ?></small></label></p></div>
					<fieldset class="vstrb-page-wizard__sections"><legend><strong><?php esc_html_e('Payment methods override', 'vachr-short-term-rental-reservations'); ?></strong></legend><p class="description"><?php esc_html_e('By default, the booking form uses payment methods from global settings. Enable this option to choose methods just for this page; selecting none disables payment choices.', 'vachr-short-term-rental-reservations'); ?></p><label><input type="checkbox" name="booking_payment_methods_override" value="1"> <?php esc_html_e('Override global payment methods', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="booking_payment_methods[]" value="stripe"> <?php esc_html_e('Payment card (Stripe)', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="booking_payment_methods[]" value="mollie"> <?php esc_html_e('Payment card (Mollie)', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="booking_payment_methods[]" value="paypal"> <?php esc_html_e('PayPal', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="booking_payment_methods[]" value="bank_transfer"> <?php esc_html_e('Bank transfer', 'vachr-short-term-rental-reservations'); ?></label><br><label><input type="checkbox" name="booking_payment_methods[]" value="cash"> <?php esc_html_e('Cash', 'vachr-short-term-rental-reservations'); ?></label><?php if (current_user_can('manage_options')) : ?><p class="description"><a href="<?php echo esc_url($payments_settings_url); ?>"><?php esc_html_e('Open payment settings', 'vachr-short-term-rental-reservations'); ?></a></p><?php endif; ?></fieldset>
					<div class="vstrb-page-wizard__fields"><p><label><strong><?php esc_html_e('Booking calendar months override', 'vachr-short-term-rental-reservations'); ?></strong><br><select name="booking_form_months"><option value="0"><?php printf(esc_html__('Use global setting (%d)', 'vachr-short-term-rental-reservations'), (int) $form_defaults['months']); ?></option><?php for ($months = 1; $months <= 12; $months++) : ?><option value="<?php echo (int) $months; ?>"><?php echo (int) $months; ?></option><?php endfor; ?></select></label></p><p><label><strong><?php esc_html_e('Booking calendar columns override', 'vachr-short-term-rental-reservations'); ?></strong><br><select name="booking_form_grid"><option value="0"><?php printf(esc_html__('Use global setting (%d)', 'vachr-short-term-rental-reservations'), (int) $form_defaults['grid']); ?></option><?php for ($columns = 1; $columns <= 6; $columns++) : ?><option value="<?php echo (int) $columns; ?>"><?php echo (int) $columns; ?></option><?php endfor; ?></select></label></p></div>
					<p class="description"><?php esc_html_e('Leave the layout and section order blank to use the global settings. You can add page-specific overrides later in the booking form block settings.', 'vachr-short-term-rental-reservations'); ?></p>
					<p><label><input type="checkbox" name="publish_page" value="1"> <?php esc_html_e('Publish the page immediately', 'vachr-short-term-rental-reservations'); ?></label></p>
					<p class="description"><?php esc_html_e('If left unchecked, the page will be created as a draft.', 'vachr-short-term-rental-reservations'); ?></p>
				</section>
				<?php if ($ai_pages_available) : ?><section data-vstrb-page-step="3" data-vstrb-page-ai-step hidden>
					<h2><?php esc_html_e('Describe the page content', 'vachr-short-term-rental-reservations'); ?></h2>
					<p><?php esc_html_e('Tell AI what the page should say, which guests it is for, what makes the apartment special, and which local information or call to action to include. AI will keep the apartment shortcodes in the page.', 'vachr-short-term-rental-reservations'); ?></p>
					<p><label><strong><?php esc_html_e('AI prompt', 'vachr-short-term-rental-reservations'); ?></strong><br><textarea name="ai_prompt" rows="9" class="large-text" placeholder="<?php esc_attr_e('Example: Write a warm page for couples looking for a quiet weekend. Mention the balcony, self check-in and nearby walks. Use a clear structure and invite guests to check availability.', 'vachr-short-term-rental-reservations'); ?>"></textarea></label></p>
					<p class="description"><?php esc_html_e('Leave empty to create the prepared editable layout without AI text.', 'vachr-short-term-rental-reservations'); ?></p>
				</section><?php else : ?>
					<div class="vstrb-page-wizard__ai-upsell notice notice-info inline"><p><?php esc_html_e('Want AI to write the page text and keep the apartment shortcodes in place? Install Vachr AI Pages from', 'vachr-short-term-rental-reservations'); ?> <a href="<?php echo esc_url(self::ai_pages_url()); ?>" target="_blank" rel="noopener noreferrer">vachr.cz</a>.</p></div>
				<?php endif; ?>
				<div class="vstrb-page-wizard__actions"><button type="button" class="button" data-vstrb-page-prev hidden><?php esc_html_e('Previous step', 'vachr-short-term-rental-reservations'); ?></button><span></span><button type="button" class="button button-primary" data-vstrb-page-next><?php esc_html_e('Next step', 'vachr-short-term-rental-reservations'); ?></button><button type="submit" class="button button-primary" data-vstrb-page-create hidden><?php esc_html_e('Create and edit page', 'vachr-short-term-rental-reservations'); ?></button></div>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function ai_pages_url() {
		$locale = function_exists('get_user_locale') ? get_user_locale() : (function_exists('determine_locale') ? determine_locale() : get_locale());
		$language = strtolower(substr((string) $locale, 0, 2));

		if ($language === 'cs') {
			return 'https://vachr.cz/cs/pluginy-pro-wordpress/#AI-Pages';
		}

		if ($language === 'de') {
			return 'https://vachr.cz/de/plugins-fur-wordpress/#AI-Pages';
		}

		return 'https://vachr.cz/plugins-for-wordpress/#AI-Pages';
	}

	private static function page_wizard_labels($language) {
		$language = strtolower(substr((string) $language, 0, 2));
		$labels = [
			'en' => ['gallery' => 'Photos', 'gallery_help' => 'Add or replace apartment photos here.', 'availability' => 'Availability', 'description' => 'About the apartment', 'details' => 'Property details', 'amenities' => 'Amenities', 'booking' => 'Book your stay'],
			'cs' => ['gallery' => 'Fotografie', 'gallery_help' => 'Sem přidejte nebo nahraďte fotografie apartmánu.', 'availability' => 'Dostupnost', 'description' => 'O apartmánu', 'details' => 'Dispozice a údaje', 'amenities' => 'Vybavení', 'booking' => 'Rezervujte si pobyt'],
			'sk' => ['gallery' => 'Fotografie', 'gallery_help' => 'Sem pridajte alebo nahraďte fotografie apartmánu.', 'availability' => 'Dostupnosť', 'description' => 'O apartmáne', 'details' => 'Dispozícia a údaje', 'amenities' => 'Vybavenie', 'booking' => 'Rezervujte si pobyt'],
			'de' => ['gallery' => 'Fotos', 'gallery_help' => 'Fügen Sie hier Fotos des Apartments hinzu oder ersetzen Sie sie.', 'availability' => 'Verfügbarkeit', 'description' => 'Über das Apartment', 'details' => 'Eckdaten', 'amenities' => 'Ausstattung', 'booking' => 'Aufenthalt buchen'],
			'pl' => ['gallery' => 'Zdjęcia', 'gallery_help' => 'Dodaj lub zamień tutaj zdjęcia apartamentu.', 'availability' => 'Dostępność', 'description' => 'O apartamencie', 'details' => 'Układ i dane', 'amenities' => 'Udogodnienia', 'booking' => 'Zarezerwuj pobyt'],
			'fr' => ['gallery' => 'Photos', 'gallery_help' => 'Ajoutez ou remplacez ici les photos de l’appartement.', 'availability' => 'Disponibilité', 'description' => 'À propos de l’appartement', 'details' => 'Caractéristiques', 'amenities' => 'Équipements', 'booking' => 'Réserver votre séjour'],
			'es' => ['gallery' => 'Fotos', 'gallery_help' => 'Añada o sustituya aquí las fotos del apartamento.', 'availability' => 'Disponibilidad', 'description' => 'Sobre el apartamento', 'details' => 'Características', 'amenities' => 'Servicios', 'booking' => 'Reserve su estancia'],
			'it' => ['gallery' => 'Foto', 'gallery_help' => 'Aggiungi o sostituisci qui le foto dell’appartamento.', 'availability' => 'Disponibilità', 'description' => 'Informazioni sull’appartamento', 'details' => 'Caratteristiche', 'amenities' => 'Servizi', 'booking' => 'Prenota il soggiorno'],
			'nl' => ['gallery' => 'Foto’s', 'gallery_help' => 'Voeg hier foto’s van het appartement toe of vervang ze.', 'availability' => 'Beschikbaarheid', 'description' => 'Over het appartement', 'details' => 'Kenmerken', 'amenities' => 'Voorzieningen', 'booking' => 'Boek uw verblijf'],
			'pt' => ['gallery' => 'Fotografias', 'gallery_help' => 'Adicione ou substitua aqui as fotografias do apartamento.', 'availability' => 'Disponibilidade', 'description' => 'Sobre o apartamento', 'details' => 'Características', 'amenities' => 'Comodidades', 'booking' => 'Reserve a sua estadia'],
			'ru' => ['gallery' => 'Фотографии', 'gallery_help' => 'Добавьте или замените здесь фотографии апартаментов.', 'availability' => 'Доступность', 'description' => 'Об апартаментах', 'details' => 'Характеристики', 'amenities' => 'Удобства', 'booking' => 'Забронировать проживание'],
			'uk' => ['gallery' => 'Фотографії', 'gallery_help' => 'Додайте або замініть тут фотографії апартаментів.', 'availability' => 'Доступність', 'description' => 'Про апартаменти', 'details' => 'Характеристики', 'amenities' => 'Зручності', 'booking' => 'Забронювати проживання'],
			'ja' => ['gallery' => '写真', 'gallery_help' => 'ここにアパートメントの写真を追加または置き換えます。', 'availability' => '空室状況', 'description' => 'アパートメントについて', 'details' => '物件概要', 'amenities' => '設備', 'booking' => '滞在を予約'],
			'zh' => ['gallery' => '照片', 'gallery_help' => '在此添加或替换公寓照片。', 'availability' => '可订日期', 'description' => '公寓介绍', 'details' => '房源信息', 'amenities' => '设施', 'booking' => '预订住宿'],
		];
		return $labels[$language] ?? $labels['en'];
	}

	private static function wizard_terms_default_label() {
		$locale = strtolower(substr((string) (function_exists('determine_locale') ? determine_locale() : get_locale()), 0, 2));
		$labels = [
			'cs' => 'Souhlasím s [link url="/obchodni-podminky"]obchodními podmínkami[/link].', 'sk' => 'Súhlasím s [link url="/obchodne-podmienky"]obchodnými podmienkami[/link].',
			'de' => 'Ich akzeptiere die [link url="/terms"]Allgemeinen Geschäftsbedingungen[/link].', 'pl' => 'Akceptuję [link url="/terms"]regulamin[/link].',
			'fr' => 'J’accepte les [link url="/terms"]conditions générales[/link].', 'es' => 'Acepto los [link url="/terms"]términos y condiciones[/link].',
			'it' => 'Accetto i [link url="/terms"]termini e condizioni[/link].', 'nl' => 'Ik ga akkoord met de [link url="/terms"]algemene voorwaarden[/link].',
			'pt' => 'Aceito os [link url="/terms"]termos e condições[/link].', 'ru' => 'Я принимаю [link url="/terms"]условия[/link].',
			'uk' => 'Я приймаю [link url="/terms"]умови[/link].', 'ja' => '[link url="/terms"]利用規約[/link]に同意します。', 'zh' => '我同意[link url="/terms"]条款[/link]。',
		];
		return $labels[$locale] ?? 'I agree to the [link url="/terms"]Terms and Conditions[/link].';
	}

	private static function page_heading_block($text) {
		return '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html($text) . '</h2><!-- /wp:heading -->';
	}

	private static function page_shortcode_block($shortcode) {
		return "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->";
	}

	private static function page_booking_form_block(array $attributes) {
		return '<!-- wp:vstrb/booking-form ' . wp_json_encode($attributes) . ' /-->';
	}

	private static function build_unit_page_content($unit_id, $language, $currency, $layout, array $sections = [], $booking_form_layout = '', $booking_form_order = '', $booking_form_months = 0, $booking_form_grid = 0, $booking_payment_methods = null) {
		$labels = self::page_wizard_labels($language);
		$unit_id = (int) $unit_id;
		$language = esc_attr($language);
		$currency = esc_attr($currency);
		$gallery = self::page_heading_block($labels['gallery']) . "\n" .
			'<!-- wp:vstrb/unit-gallery ' . wp_json_encode(['unit' => $unit_id, 'language' => $language]) . ' /-->';
		$description = self::page_heading_block($labels['description']) . "\n" . self::page_shortcode_block(sprintf('[vstrb_unit_description unit="%d" language="%s"]', $unit_id, $language));
		$details = self::page_heading_block($labels['details']) . "\n" . self::page_shortcode_block(sprintf('[vstrb_unit_details unit="%d" language="%s"]', $unit_id, $language));
		$amenities = self::page_heading_block($labels['amenities']) . "\n" . self::page_shortcode_block(sprintf('[vstrb_unit_amenity_list unit="%d" language="%s"]', $unit_id, $language));
		$calendar = self::page_heading_block($labels['availability']) . "\n" . self::page_shortcode_block(sprintf('[vstrb_availability_calendar unit="%d" months="3" grid="3" currency="%s" language="%s"]', $unit_id, $currency, $language));
		$booking_form_layout = in_array($booking_form_layout, ['', 'stacked', 'two-column', 'compact'], true) ? $booking_form_layout : '';
		$booking_form_order = sanitize_text_field((string) $booking_form_order);
		$booking_form_months = $booking_form_months > 0 ? max(1, min(12, (int) $booking_form_months)) : 0;
		$booking_form_grid = $booking_form_grid > 0 ? max(1, min(6, $booking_form_months > 0 ? $booking_form_months : 12, (int) $booking_form_grid)) : 0;
		$booking_attributes = [
			'unit' => $unit_id,
		];
		if ($booking_form_months > 0) $booking_attributes['months'] = $booking_form_months;
		if ($booking_form_grid > 0) $booking_attributes['grid'] = $booking_form_grid;
		if (is_array($booking_payment_methods)) {
			$booking_attributes['enableStripe'] = in_array('stripe', $booking_payment_methods, true);
			$booking_attributes['enableMollie'] = in_array('mollie', $booking_payment_methods, true);
			$booking_attributes['enablePaypal'] = in_array('paypal', $booking_payment_methods, true);
			$booking_attributes['enableBankTransfer'] = in_array('bank_transfer', $booking_payment_methods, true);
			$booking_attributes['enableCash'] = in_array('cash', $booking_payment_methods, true);
		}
		if ($booking_form_layout !== '') {
			$booking_attributes['layout'] = $booking_form_layout;
		}
		if ($booking_form_order !== '') {
			$booking_attributes['order'] = $booking_form_order;
		}
		$booking = self::page_heading_block($labels['booking']) . "\n" . self::page_booking_form_block($booking_attributes);
		$enabled = array_fill_keys($sections ?: ['gallery', 'description', 'details', 'amenities', 'calendar', 'booking'], true);
		$gallery = isset($enabled['gallery']) ? $gallery : '';
		$description = isset($enabled['description']) ? $description : '';
		$details = isset($enabled['details']) ? $details : '';
		$amenities = isset($enabled['amenities']) ? $amenities : '';
		$calendar = isset($enabled['calendar']) ? $calendar : '';
		$booking = isset($enabled['booking']) ? $booking : '';
		$parts = static function (array $items) {
			return array_values(array_filter($items, static function ($item) { return $item !== ''; }));
		};
		$columns = static function ($left, $right) {
			if ($left === '') return $right;
			if ($right === '') return $left;
			return '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">' . $left . '</div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column">' . $right . '</div><!-- /wp:column --></div><!-- /wp:columns -->';
		};

		if ($layout === 'single_column') {
			return implode("\n\n", $parts([$gallery, $description, $details, $amenities, $calendar, $booking]));
		}
		if ($layout === 'description_first') {
			return implode("\n\n", $parts([$gallery, $description, $details, $amenities, $calendar, $booking]));
		}
		if ($layout === 'booking_first') {
			return implode("\n\n", $parts([$gallery, $booking, $description, $details, $amenities, $calendar]));
		}
		if ($layout === 'columns') {
			return implode("\n\n", $parts([$gallery, $columns($description, $details . ($details !== '' && $amenities !== '' ? "\n" : '') . $amenities), $calendar, $booking]));
		}
		if ($layout === 'gallery_booking') {
			$top = $columns($gallery, $booking);
			return implode("\n\n", $parts([$top, $description, $details, $amenities, $calendar]));
		}
		if ($layout === 'compact_grid') {
			$top_columns = $columns($gallery, $calendar);
			$bottom_columns = $columns(implode("\n", $parts([$description, $details, $amenities])), $booking);
			return implode("\n\n", $parts([$top_columns, $bottom_columns]));
		}
		return implode("\n\n", $parts([$gallery, $calendar, $description, $details, $amenities, $booking]));
	}

	private static function elementor_element_id() {
		return substr(str_replace('-', '', wp_generate_uuid4()), 0, 8);
	}

	private static function elementor_container(array $elements, $direction = 'column') {
		return [
			'id' => self::elementor_element_id(),
			'elType' => 'container',
			'isInner' => false,
			'settings' => ['flex_direction' => $direction],
			'elements' => array_values($elements),
		];
	}

	private static function elementor_widget($widget_type, array $settings) {
		return [
			'id' => self::elementor_element_id(),
			'elType' => 'widget',
			'widgetType' => $widget_type,
			'isInner' => false,
			'settings' => $settings,
			'elements' => [],
		];
	}

	private static function build_unit_page_elementor_data($unit_id, $language, $currency, $layout, array $sections = [], $booking_form_layout = '', $booking_form_order = '', $booking_form_months = 0, $booking_form_grid = 0, $booking_payment_methods = null) {
		$labels = self::page_wizard_labels($language);
		$unit_id = (int) $unit_id;
		$language = esc_attr($language);
		$currency = esc_attr($currency);
		$booking_form_layout = in_array($booking_form_layout, ['', 'stacked', 'two-column', 'compact'], true) ? $booking_form_layout : '';
		$booking_form_order = sanitize_text_field((string) $booking_form_order);
		$booking_form_months = $booking_form_months > 0 ? max(1, min(12, (int) $booking_form_months)) : 0;
		$booking_form_grid = $booking_form_grid > 0 ? max(1, min(6, $booking_form_months > 0 ? $booking_form_months : 12, (int) $booking_form_grid)) : 0;
		$definitions = [
			'gallery' => ['vstrb-unit-gallery', ['unit' => $unit_id, 'language' => $language, 'section_title' => $labels['gallery']]],
			'description' => ['vstrb-unit-description', ['unit' => $unit_id, 'language' => $language, 'section_title' => $labels['description']]],
			'details' => ['vstrb-unit-details', ['unit' => $unit_id, 'language' => $language, 'section_title' => $labels['details'], 'layout' => 'compact', 'display' => 'icons']],
			'amenities' => ['vstrb-unit-amenities', ['unit' => $unit_id, 'language' => $language, 'section_title' => $labels['amenities']]],
			'calendar' => ['vstrb-availability-calendar', ['unit' => $unit_id, 'language' => $language, 'section_title' => $labels['availability'], 'months' => 3, 'grid' => 3, 'currency' => $currency]],
			'booking' => ['vstrb-booking-form', [
				'unit' => $unit_id,
				'language' => $language,
				'section_title' => $labels['booking'],
				'months' => $booking_form_months,
				'grid' => $booking_form_grid,
				'layout' => $booking_form_layout,
				'order' => $booking_form_order,
				'payment_override' => is_array($booking_payment_methods) ? '1' : '',
				'enable_stripe' => is_array($booking_payment_methods) && in_array('stripe', $booking_payment_methods, true) ? '1' : '',
				'enable_mollie' => is_array($booking_payment_methods) && in_array('mollie', $booking_payment_methods, true) ? '1' : '',
				'enable_paypal' => is_array($booking_payment_methods) && in_array('paypal', $booking_payment_methods, true) ? '1' : '',
				'enable_bank_transfer' => is_array($booking_payment_methods) && in_array('bank_transfer', $booking_payment_methods, true) ? '1' : '',
				'enable_cash' => is_array($booking_payment_methods) && in_array('cash', $booking_payment_methods, true) ? '1' : '',
			]],
		];
		$enabled = array_fill_keys($sections ?: array_keys($definitions), true);
		$parts = [];
		foreach ($definitions as $key => $definition) {
			if (!isset($enabled[$key])) continue;
			$parts[$key] = self::elementor_widget($definition[0], $definition[1]);
		}
		$ordered = static function (array $keys) use ($parts) {
			return array_values(array_filter(array_map(static function ($key) use ($parts) { return $parts[$key] ?? null; }, $keys)));
		};
		$columns = static function ($left, $right) {
			$children = array_values(array_filter([$left, $right]));
			return count($children) > 1 ? self::elementor_container($children, 'row') : ($children[0] ?? null);
		};
		if ($layout === 'booking_first') return $ordered(['gallery', 'booking', 'description', 'details', 'amenities', 'calendar']);
		if ($layout === 'columns') {
			$right = $ordered(['details', 'amenities']);
			return array_values(array_filter([
				$parts['gallery'] ?? null,
				$columns($parts['description'] ?? null, count($right) > 1 ? self::elementor_container($right) : ($right[0] ?? null)),
				$parts['calendar'] ?? null,
				$parts['booking'] ?? null,
			]));
		}
		if ($layout === 'gallery_booking') return array_merge(
			array_values(array_filter([$columns($parts['gallery'] ?? null, $parts['booking'] ?? null)])),
			$ordered(['description', 'details', 'amenities', 'calendar'])
		);
		if ($layout === 'compact_grid') {
			$details = $ordered(['description', 'details', 'amenities']);
			return array_values(array_filter([
				$columns($parts['gallery'] ?? null, $parts['calendar'] ?? null),
				$columns(count($details) > 1 ? self::elementor_container($details) : ($details[0] ?? null), $parts['booking'] ?? null),
			]));
		}
		return $layout === 'description_first'
			? $ordered(['gallery', 'description', 'details', 'amenities', 'calendar', 'booking'])
			: $ordered(['gallery', 'calendar', 'description', 'details', 'amenities', 'booking']);
	}

	public static function handle_create_unit_page() {
		if (!current_user_can('edit_pages')) {
			wp_die(esc_html__('You are not allowed to create pages.', 'vachr-short-term-rental-reservations'));
		}
		check_admin_referer('vstrb_create_unit_page', 'vstrb_create_unit_page_nonce');
		$unit_id = isset($_POST['unit_id']) ? absint($_POST['unit_id']) : 0;
		$unit = get_post($unit_id);
		if (!$unit || $unit->post_type !== 'vstrb_unit') {
			wp_die(esc_html__('Select a valid apartment.', 'vachr-short-term-rental-reservations'));
		}
		$languages = self::page_wizard_languages();
		$language = isset($_POST['language']) ? sanitize_text_field(wp_unslash($_POST['language'])) : '';
		if (!in_array($language, $languages, true)) $language = $languages[0] ?? 'en';
		$currencies = self::page_wizard_currencies();
		$currency = isset($_POST['currency']) ? strtoupper(sanitize_text_field(wp_unslash($_POST['currency']))) : '';
		if (!in_array($currency, $currencies, true)) $currency = $currencies[0] ?? 'EUR';
		$layout = isset($_POST['layout']) ? sanitize_key(wp_unslash($_POST['layout'])) : 'calendar_first';
		if (!in_array($layout, ['single_column', 'calendar_first', 'description_first', 'booking_first', 'columns', 'gallery_booking', 'compact_grid'], true)) $layout = 'calendar_first';
		$sections = isset($_POST['page_sections']) ? array_map('sanitize_key', (array) wp_unslash($_POST['page_sections'])) : [];
		$sections = array_values(array_intersect($sections, ['gallery', 'description', 'details', 'amenities', 'calendar', 'booking']));
		if (!$sections) $sections = ['gallery', 'description', 'details', 'amenities', 'booking'];
		$booking_form_layout = isset($_POST['booking_form_layout']) ? sanitize_key(wp_unslash($_POST['booking_form_layout'])) : '';
		if (!in_array($booking_form_layout, ['', 'stacked', 'two-column', 'compact'], true)) $booking_form_layout = '';
		$booking_form_order = isset($_POST['booking_form_order']) ? sanitize_text_field(wp_unslash($_POST['booking_form_order'])) : '';
		$booking_form_months = isset($_POST['booking_form_months']) ? absint(wp_unslash($_POST['booking_form_months'])) : 0;
		$booking_form_months = $booking_form_months > 0 ? max(1, min(12, $booking_form_months)) : 0;
		$booking_form_grid = isset($_POST['booking_form_grid']) ? absint(wp_unslash($_POST['booking_form_grid'])) : 0;
		$booking_form_grid = $booking_form_grid > 0 ? max(1, min(6, $booking_form_months > 0 ? $booking_form_months : 12, $booking_form_grid)) : 0;
		$allowed_payment_methods = ['stripe', 'mollie', 'paypal', 'bank_transfer', 'cash'];
		$raw_payment_methods = isset($_POST['booking_payment_methods']) && is_array($_POST['booking_payment_methods']) ? wp_unslash($_POST['booking_payment_methods']) : [];
		$booking_payment_methods = isset($_POST['booking_payment_methods_override']) ? [] : null;
		foreach ($raw_payment_methods as $method) {
			if (is_scalar($method)) {
				$method = sanitize_key((string) $method);
				if (in_array($method, $allowed_payment_methods, true)) {
					if (is_array($booking_payment_methods)) $booking_payment_methods[] = $method;
				}
			}
		}
		if (is_array($booking_payment_methods)) $booking_payment_methods = array_values(array_unique($booking_payment_methods));
		$page_title = isset($_POST['page_title']) ? sanitize_text_field(wp_unslash($_POST['page_title'])) : '';
		if ($page_title === '') $page_title = $unit->post_title;
		$publish = isset($_POST['publish_page']) && sanitize_key(wp_unslash($_POST['publish_page'])) === '1' && current_user_can('publish_pages');
		$ai_prompt = isset($_POST['ai_prompt']) ? sanitize_textarea_field(wp_unslash($_POST['ai_prompt'])) : '';
		$page_editor = isset($_POST['page_editor']) ? sanitize_key(wp_unslash($_POST['page_editor'])) : 'gutenberg';
		if ($page_editor !== 'elementor' || !self::elementor_is_active()) $page_editor = 'gutenberg';
		$page_content = $page_editor === 'elementor' ? '' : self::build_unit_page_content($unit_id, $language, $currency, $layout, $sections, $booking_form_layout, $booking_form_order, $booking_form_months, $booking_form_grid, $booking_payment_methods);
		if ($page_editor === 'gutenberg' && $ai_prompt !== '' && class_exists('VAP_Page_Generator') && method_exists('VAP_Page_Generator', 'generate_apartment_page')) {
			$ai_page_id = VAP_Page_Generator::generate_apartment_page(['prompt' => $ai_prompt, 'unit_id' => $unit_id, 'language' => $language, 'page_title' => $page_title, 'publish' => $publish, 'base_layout' => $page_content]);
			if (is_wp_error($ai_page_id)) wp_die(esc_html($ai_page_id->get_error_message()));
			$page_id = $ai_page_id;
		} else {
		$page_id = wp_insert_post([
			'post_type' => 'page',
			'post_status' => $publish ? 'publish' : 'draft',
			'post_title' => $page_title,
			'post_content' => $page_content,
			'post_author' => get_current_user_id(),
		], true);
		}
		if (is_wp_error($page_id)) {
			wp_die(esc_html($page_id->get_error_message()));
		}
		if ($page_editor === 'elementor') {
			$elementor_data = self::build_unit_page_elementor_data($unit_id, $language, $currency, $layout, $sections, $booking_form_layout, $booking_form_order, $booking_form_months, $booking_form_grid, $booking_payment_methods);
			update_post_meta($page_id, '_elementor_data', wp_slash(wp_json_encode($elementor_data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
			update_post_meta($page_id, '_elementor_edit_mode', 'builder');
			update_post_meta($page_id, '_elementor_version', ELEMENTOR_VERSION);
			update_post_meta($page_id, '_elementor_page_settings', []);
		}
		update_post_meta($page_id, '_vstrb_unit_page_id', $unit_id);
		update_post_meta($page_id, '_vstrb_unit_page_language', $language);
		update_post_meta($page_id, '_vstrb_unit_page_currency', $currency);
		update_post_meta($page_id, '_vstrb_unit_page_layout', $layout);
		$thumbnail_id = get_post_thumbnail_id($unit_id);
		if ($thumbnail_id) set_post_thumbnail($page_id, $thumbnail_id);
		wp_safe_redirect(add_query_arg([
			'post' => (int) $page_id,
			'action' => $page_editor === 'elementor' ? 'elementor' : 'edit',
			'vstrb_page_created' => '1',
		], admin_url('post.php')));
		exit;
	}

	private static function clone_unit_table_rows($table, $source_id, $new_id, $skip_columns = []) {
		global $wpdb;

		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE unit_id=%d", $source_id), ARRAY_A);
		if (!$rows || !is_array($rows)) {
			return;
		}

		foreach ($rows as $row) {
			foreach ($skip_columns as $column) {
				unset($row[$column]);
			}
			$row['unit_id'] = (int) $new_id;
			$wpdb->insert($table, $row);
		}
	}

	private static function bump_rates_cache_version() {
		$v = wp_cache_get('vstrb_v_rates', 'vstrb_rates');
		if (false === $v) {
			wp_cache_set('vstrb_v_rates', 2, 'vstrb_rates', 3600);
			return;
		}
		wp_cache_incr('vstrb_v_rates', 1, 'vstrb_rates');
	}

	public static function handle_clone_unit() {
		$source_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
		if ($source_id <= 0) {
			wp_die(esc_html__('Invalid or missing apartment.', 'vachr-short-term-rental-reservations'));
		}

		check_admin_referer('vstrb_clone_unit_' . $source_id);

		$source = get_post($source_id);
		if (!$source || $source->post_type !== 'vstrb_unit' || $source->post_status === 'trash') {
			wp_die(esc_html__('Invalid or missing apartment.', 'vachr-short-term-rental-reservations'));
		}
		if (!current_user_can('edit_post', $source_id) || !current_user_can('edit_posts')) {
			wp_die(esc_html__('Sorry, you are not allowed to clone this apartment.', 'vachr-short-term-rental-reservations'));
		}

		$copy_suffix = ' (' . __('copy', 'vachr-short-term-rental-reservations') . ')';
		$copy_title = $source->post_title . $copy_suffix;

		$new_id = wp_insert_post([
			'post_type' => 'vstrb_unit',
			'post_status' => 'draft',
			'post_title' => $copy_title,
			'post_content' => $source->post_content,
			'post_excerpt' => $source->post_excerpt,
			'post_author' => get_current_user_id(),
			'post_parent' => 0,
			'menu_order' => (int) $source->menu_order,
			'comment_status' => $source->comment_status,
			'ping_status' => $source->ping_status,
		], true);

		if (is_wp_error($new_id)) {
			wp_safe_redirect(add_query_arg('vstrb_unit_clone_error', '1', admin_url('edit.php?post_type=vstrb_unit')));
			exit;
		}

		$skip_meta = [
			'_edit_lock' => true,
			'_edit_last' => true,
			'_wp_old_slug' => true,
			'_vstrb_ical_token' => true,
			'_vstrb_detail_url' => true,
		];
		$meta = get_post_meta($source_id);
		foreach ($meta as $key => $values) {
			if (isset($skip_meta[$key]) || !is_array($values)) {
				continue;
			}
			foreach ($values as $value) {
				add_post_meta($new_id, $key, maybe_unserialize($value));
			}
		}

		foreach (get_object_taxonomies('vstrb_unit') as $taxonomy) {
			$term_ids = wp_get_object_terms($source_id, $taxonomy, ['fields' => 'ids']);
			if (!is_wp_error($term_ids)) {
				wp_set_object_terms($new_id, array_map('intval', $term_ids), $taxonomy);
			}
		}

		$t = VSTRB_DB::tables();
		self::clone_unit_table_rows($t['unit_services'], $source_id, $new_id);
		self::clone_unit_table_rows($t['unit_amenities'], $source_id, $new_id);
		self::clone_unit_table_rows($t['unit_details'], $source_id, $new_id);
		self::clone_unit_table_rows($t['unit_contact_fields'], $source_id, $new_id);
		self::clone_unit_table_rows($t['rates'], $source_id, $new_id, ['id', 'created_at', 'updated_at']);
		self::bump_rates_cache_version();

		wp_safe_redirect(add_query_arg([
			'post' => (int) $new_id,
			'action' => 'edit',
			'vstrb_unit_cloned' => '1',
			'vstrb_source_unit' => (int) $source_id,
		], admin_url('post.php')));
		exit;
	}

	public static function admin_notices() {
		$min_stay_error_key = 'vstrb_min_stay_rule_error_' . get_current_user_id();
		$min_stay_rule_error = get_transient($min_stay_error_key);
		if ($min_stay_rule_error) {
			delete_transient($min_stay_error_key);
			$error_messages = [
				'dates' => __('Each minimum-stay rule needs a valid inclusive arrival-date range and a minimum from 1 to 365 nights.', 'vachr-short-term-rental-reservations'),
				'maximum' => __('A date-specific minimum cannot exceed the apartment maximum stay.', 'vachr-short-term-rental-reservations'),
				'overlap' => __('Minimum-stay date ranges cannot overlap.', 'vachr-short-term-rental-reservations'),
			];
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($error_messages[$min_stay_rule_error] ?? $error_messages['dates']) . '</p></div>';
		}
		$has_cloned = null !== filter_input(INPUT_GET, 'vstrb_unit_cloned', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
		$has_error = null !== filter_input(INPUT_GET, 'vstrb_unit_clone_error', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
		$has_page_created = isset($_GET['vstrb_page_created']) && '1' === sanitize_text_field(wp_unslash($_GET['vstrb_page_created']));
		$created_page_id = isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
		$created_page = $created_page_id ? get_post($created_page_id) : null;
		$has_page_created = $has_page_created && $created_page && $created_page->post_type === 'page' && current_user_can('edit_post', $created_page_id);
		if ($has_page_created) {
			$page_url = 'publish' === get_post_status($created_page_id) ? get_permalink($created_page_id) : get_preview_post_link($created_page_id);
			$payments_settings_url = add_query_arg(['page' => 'vstrb-general', 'tab' => 'payments'], admin_url('admin.php'));
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Apartment page created.', 'vachr-short-term-rental-reservations') . ' <a href="' . esc_url($page_url) . '">' . esc_html__('View page', 'vachr-short-term-rental-reservations') . '</a>';
			if (current_user_can('manage_options')) {
				echo ' &middot; <a href="' . esc_url($payments_settings_url) . '">' . esc_html__('Open payment settings', 'vachr-short-term-rental-reservations') . '</a>';
			}
			echo '</p></div>';
			return;
		}
		if (!$has_cloned && !$has_error) {
			return;
		}

		if ($has_error) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Could not clone apartment.', 'vachr-short-term-rental-reservations') . '</p></div>';
			return;
		}

		echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Apartment cloned as a draft. Review it and publish when ready.', 'vachr-short-term-rental-reservations') . '</p></div>';
	}

	public static function columns_head($columns) {
		// Add new column after title
		$new = [];
		foreach($columns as $key => $title) {
			$new[$key] = $title;
			if ($key === 'title') {
				$new['shortcodes'] = esc_html__('Shortcodes', 'vachr-short-term-rental-reservations');
			}
		}
		return $new;
	}

	public static function columns_content($column_name, $post_id) {
		if ($column_name == 'shortcodes') {
			echo '<div style="display:flex;align-items:center;gap:10px">';
			echo '<code style="font-size:11px;color:#0073aa;user-select:all;margin:0">' . esc_html(sprintf('[vstrb_booking_form unit="%d"]', (int)$post_id)) . '</code>';
			echo '<a href="#" style="font-size:10px;text-decoration:none;color:#555;white-space:nowrap" onclick="var s=this.parentNode.nextElementSibling;s.style.display=s.style.display==\'none\'?\'block\':\'none\';return false">'.esc_html__('Show more', 'vachr-short-term-rental-reservations').' &#9662;</a>';
			echo '</div>';
			
			// Hidden other shortcodes
			echo '<div style="display:none;margin-top:5px;padding:5px;background:#f0f0f1;border:1px solid #ddd">';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_availability_calendar unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_guest_registration unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_unit_description unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_unit_details unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_unit_amenity_list unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_unit_arrival_instructions unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_unit_bank_transfer_instructions unit="%d"]', (int)$post_id)) . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html('[vstrb_unit_arrival_instructions_by_code param="unit_code"]') . '</code>';
			echo '<code style="display:block;margin-bottom:2px;font-size:10px;user-select:all">' . esc_html(sprintf('[vstrb_unit_arrival_instructions_by_reservation unit="%d"]', (int)$post_id)) . '</code>';
			echo '</div>';
		}
	}

	public static function render_table_footer() {
		$screen = get_current_screen();
		if (!$screen || $screen->post_type !== 'vstrb_unit' || $screen->base !== 'edit') return;
		
		// Output as hidden template then move with JS to proper location
		?>
		<a id="vstrb-add-with-wizard" class="page-title-action" hidden href="<?php echo esc_url(add_query_arg(['post_type' => 'vstrb_unit', 'vstrb_wizard' => '1'], admin_url('post-new.php'))); ?>"><?php esc_html_e('Add Accommodation', 'vachr-short-term-rental-reservations'); ?></a>
		<div id="vstrb-shortcode-help" style="display:none;margin-top:20px;color:#444;font-size:13px;background:#fff;padding:20px;border:1px solid #ccd0d4;border-left:4px solid #0073aa;box-shadow:0 1px 1px rgba(0,0,0,.04);max-width:1200px">
			<h3 style="margin:0 0 10px 0;font-size:14px;border-bottom:1px solid #eee;padding-bottom:5px"><?php esc_html_e('Shortcode Guide & Examples', 'vachr-short-term-rental-reservations'); ?></h3>
			<p style="margin-bottom:3px"><strong><?php esc_html_e('vstrb_booking_form / vstrb_availability_calendar', 'vachr-short-term-rental-reservations'); ?></strong> <?php echo VSTRB_Docs_Page::help_link('booking-form', __('Booking form', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> <?php echo VSTRB_Docs_Page::help_link('availability-calendar', __('Availability calendar', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<ul style="list-style:disc;margin-left:20px;margin-bottom:10px">
				<li><code>months="NUMBER"</code> - <?php esc_html_e('Number of months to display (e.g. 1, 3, 6, 12). Default is 1.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>grid="NUMBER"</code> - <?php esc_html_e('How many months to show per row (grid layout). Useful for multi-month views.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>currency="CODE"</code> - <?php esc_html_e('Currency to use for prices (e.g. EUR, USD, CZK). Must be one of the defined active currencies.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>layout="stacked|two-column|compact"</code> - <?php esc_html_e('Choose the booking form layout. Stacked is the default; two-column is responsive on larger screens.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>order="calendar,guests,services,pricing,contact,payment,security,submit"</code> - <?php esc_html_e('Set the order of booking form sections. Any omitted sections are appended in the default order.', 'vachr-short-term-rental-reservations'); ?></li>
                <li><code>enable_stripe="1"</code> - <?php esc_html_e('Enable credit card payments via Stripe.', 'vachr-short-term-rental-reservations'); ?></li>
                <li><code>enable_mollie="1"</code> - <?php esc_html_e('Enable credit card payments via Mollie.', 'vachr-short-term-rental-reservations'); ?></li>
                <li><code>enable_paypal="1"</code> - <?php esc_html_e('Enable payments via PayPal.', 'vachr-short-term-rental-reservations'); ?></li>
                <li><code>enable_bank_transfer="1"</code> - <?php esc_html_e('Enable bank transfer payments.', 'vachr-short-term-rental-reservations'); ?></li>
                <li><code>enable_cash="1"</code> - <?php esc_html_e('Enable cash payments.', 'vachr-short-term-rental-reservations'); ?></li>
			</ul>
			<p style="margin:0 0 3px 0"><strong><?php esc_html_e('vstrb_guest_registration', 'vachr-short-term-rental-reservations'); ?></strong> <?php echo VSTRB_Docs_Page::help_link('guest-registration', __('Guest Registrations', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<ul style="list-style:disc;margin-left:20px;margin-bottom:15px">
				<li><code>title="TEXT"</code> - <?php esc_html_e('Custom heading shown above the form. If omitted, the apartment name is used.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>language="LOCALE"</code> - <?php esc_html_e('Locale code for the form language (e.g. cs_CZ, de_DE, en_US). If omitted, the site language is used.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>param="accommodation"</code> - <?php esc_html_e('Resolve the apartment from a URL parameter, useful for Booking.com links with [PROPERTY_NAME].', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>match="contains"</code> - <?php esc_html_e('Allow one unique partial match when the external channel sends a longer or shorter name.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>fallback="TEXT"</code> - <?php esc_html_e('Text shown when no unique apartment is matched.', 'vachr-short-term-rental-reservations'); ?></li>
			</ul>
			<p style="margin:0 0 3px 0"><strong><?php esc_html_e('vstrb_unit_description / vstrb_unit_details / vstrb_unit_amenity_list / vstrb_unit_arrival_instructions / vstrb_unit_bank_transfer_instructions', 'vachr-short-term-rental-reservations'); ?></strong> <?php echo VSTRB_Docs_Page::help_link('apartment-content-shortcodes', __('Apartment Content', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<ul style="list-style:disc;margin-left:20px;margin-bottom:15px">
				<li><code>language="CODE"</code> - <?php esc_html_e('Language code for apartment content (e.g. cs, de, en or cs_CZ). If omitted, the site language is used.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><?php esc_html_e('The apartment details shortcode shows guest capacity and the optional child limit. It defaults to a compact icon view; use display="text" for labels and values. Layout options are "compact" (default), "grid", and "table".', 'vachr-short-term-rental-reservations'); ?></li>
				<li><?php esc_html_e('These shortcodes display the saved apartment description, translated amenity list, arrival instructions, or bank transfer instructions.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><?php esc_html_e('Apartment-specific text has priority over the selected shared template.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><?php esc_html_e('Use [vstrb_unit_arrival_instructions_by_code] when you can put a stable apartment code into an external channel URL.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><?php esc_html_e('Use [vstrb_unit_arrival_instructions_by_name] only when the external channel can send only an accommodation name; add that exact external name to the apartment aliases.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><?php esc_html_e('Use [vstrb_unit_arrival_instructions_by_reservation] when an external channel can pass stay dates and guest name instead of a stable apartment code.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>param="NAME"</code> - <?php esc_html_e('GET parameter that contains the public code or accommodation name.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>date_from_param / date_to_param / first_name_param / last_name_param</code> - <?php esc_html_e('GET parameter names used by the reservation matching shortcode.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>available_days_before="1"</code> - <?php esc_html_e('How many days before arrival the reservation matching shortcode may show arrival instructions. Use 0 for arrival day only.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>unavailable_text="TEXT"</code> - <?php esc_html_e('Text shown when arrival instructions are requested too early.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>match="contains"</code> - <?php esc_html_e('Allow one unique partial match when the external channel sends a longer or shorter name.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>fallback="TEXT"</code> - <?php esc_html_e('Text shown when no unique apartment is matched.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>[vstrb_unit_arrival_instructions_by_code param="unit_code" language="cs"]</code> - <?php esc_html_e('Shows arrival instructions by matching a public apartment code from a URL parameter.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>[vstrb_unit_arrival_instructions_by_name param="accommodation" language="cs"]</code> - <?php esc_html_e('Shows arrival instructions by matching an accommodation name from a URL parameter to the apartment title or aliases.', 'vachr-short-term-rental-reservations'); ?></li>
				<li><code>[vstrb_unit_arrival_instructions_by_reservation date_from_param="checkin" date_to_param="checkout" first_name_param="guest_first_name" last_name_param="guest_last_name" language="cs" available_days_before="1"]</code> - <?php esc_html_e('Shows arrival instructions by matching stay dates and guest name against bookings and linked guest registrations.', 'vachr-short-term-rental-reservations'); ?> <?php echo VSTRB_Docs_Page::help_link('arrival-instructions', __('Arrival Instructions', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
			</ul>
			<strong><?php esc_html_e('Examples:', 'vachr-short-term-rental-reservations'); ?></strong><br>
			<div style="background:#f0f0f1;padding:10px;margin-top:5px;border:1px solid #ddd">
				<code>[vstrb_booking_form unit="123" currency="USD" months="3" grid="1" enable_stripe="1" enable_mollie="1" enable_bank_transfer="1" enable_cash="1"]</code> <span style="color:#666"> - <?php esc_html_e('Shows the booking form in USD with Stripe, Mollie, bank transfer, and cash payments enabled, displayed as a one-column grid for 3 months.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_booking_form unit="123" layout="two-column" order="calendar,guests,contact,services,pricing,payment,security,submit"]</code> <span style="color:#666"> - <?php esc_html_e('Shows the booking form in two columns and places the contact section before services and pricing.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_availability_calendar unit="123" months="3" grid="3"]</code> <span style="color:#666"> - <?php esc_html_e('Shows a 3-month availability calendar in a single row.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_availability_calendar unit="123" months="12" grid="4"]</code> <span style="color:#666"> - <?php esc_html_e('Shows a full year calendar, 4 months per row.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_ai_availability unit="123" days="180"]</code> <span style="color:#666"> - <?php esc_html_e('Adds a machine-readable availability link to the HTML head without displaying availability dates.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_guest_registration unit="123" title="Apartment Blue House" language="en_US"]</code> <span style="color:#666"> - <?php esc_html_e('Guest registration form with a custom heading in English.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_guest_registration param="accommodation" language="en_US" fallback="Accommodation not found. Please contact us."]</code> <span style="color:#666"> - <?php esc_html_e('Guest registration form resolved from a Booking.com [PROPERTY_NAME] URL parameter.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_description unit="123" language="cs"]</code> <span style="color:#666"> - <?php esc_html_e('Shows the apartment description in Czech when available.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_details unit="123" language="cs" show="capacity,children,rooms,bedrooms,bathrooms,area,address" layout="table" display="text"]</code> <span style="color:#666"> - <?php esc_html_e('Shows guest capacity, the optional maximum number of children, and apartment details in a text table.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_amenity_list unit="123" language="de"]</code> <span style="color:#666"> - <?php esc_html_e('Shows the translated apartment amenity list in German when available.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_arrival_instructions unit="123" language="en"]</code> <span style="color:#666"> - <?php esc_html_e('Shows the apartment arrival instructions in English when available.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_bank_transfer_instructions unit="123" language="cs"]</code> <span style="color:#666"> - <?php esc_html_e('Shows the apartment bank transfer instructions in Czech when available.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_arrival_instructions_by_code param="unit_code" language="cs" fallback="Accommodation not found. Please contact us."]</code> <span style="color:#666"> - <?php esc_html_e('Shows arrival instructions by matching the unit_code URL parameter to a public apartment code.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_arrival_instructions_by_name param="accommodation" language="cs" fallback="Accommodation not found. Please contact us."]</code> <span style="color:#666"> - <?php esc_html_e('Shows arrival instructions by matching the accommodation URL parameter to an apartment title or alias.', 'vachr-short-term-rental-reservations'); ?></span><br>
				<code>[vstrb_unit_arrival_instructions_by_reservation date_from_param="checkin" date_to_param="checkout" first_name_param="guest_first_name" last_name_param="guest_last_name" language="cs" available_days_before="1" unavailable_text="Arrival instructions are not available yet." fallback="Arrival instructions are not available. Please contact us."]</code> <span style="color:#666"> - <?php esc_html_e('Shows arrival instructions by matching stay dates and guest name against bookings and linked guest registrations.', 'vachr-short-term-rental-reservations'); ?></span>
			</div>
			<p><?php esc_html_e('The public availability JSON endpoint is available at /wp-json/vstrb/v1/availability?unit_id=123&days=180. Booking form and availability calendar pages advertise it in the HTML head; use [vstrb_ai_availability] to advertise it on another page without visible output. Use POST /wp-json/vstrb/v1/quote with the requested dates to check a stay and its price.', 'vachr-short-term-rental-reservations'); ?></p>
		</div>
		<div id="vstrb-support-video-block" style="display:none; margin-top:20px; gap:20px; align-items:stretch; flex-wrap:wrap; width:100%; max-width:1640px;">
			<div style="flex:1 1 560px; min-width:0; padding:20px; background:#fff; border:1px solid #ccd0d4; border-radius:4px; display:flex; align-items:center; gap:20px; box-sizing:border-box; box-shadow:0 1px 1px rgba(0,0,0,.04);">
				<div style="font-size:40px; color:#f0c330;">
					<span class="dashicons dashicons-coffee" aria-hidden="true" style="font-size:inherit; width:auto; height:auto;"></span>
				</div>
				<div style="flex-grow:1;">
					<h3 style="margin-top:0; margin-bottom:5px;"><?php esc_html_e('Support Developer', 'vachr-short-term-rental-reservations'); ?></h3>
					<p style="margin:0; color:#666;"><?php esc_html_e('If you like this plugin and find it useful, please consider a small donation to support further development and maintenance. Help me keep it free!', 'vachr-short-term-rental-reservations'); ?></p>
				</div>
				<div>
					<a href="https://buymeacoffee.com/vachr" target="_blank" rel="noopener noreferrer" class="button button-primary button-hero" style="background:#FFDD00; border-color:#FFDD00; color:#000; display:inline-flex; align-items:center; justify-content:center; gap:8px; min-height:46px; line-height:1.2; font-weight:bold;">
						<span class="dashicons dashicons-coffee" aria-hidden="true" style="display:inline-block; flex:0 0 20px; width:20px; height:20px; font-size:20px; line-height:20px; margin:0;"></span>
						<?php esc_html_e('Buy me a coffee', 'vachr-short-term-rental-reservations'); ?>
					</a>
				</div>
			</div>
			<div style="flex:1 1 560px; min-width:0; padding:20px; background:#fff; border:1px solid #ccd0d4; border-radius:4px; text-align:center; box-sizing:border-box; box-shadow:0 1px 1px rgba(0,0,0,.04);">
				<h2 style="margin:0 0 12px;"><?php esc_html_e('Video tutorials', 'vachr-short-term-rental-reservations'); ?></h2>
				<iframe width="560" height="315" src="https://www.youtube-nocookie.com/embed/videoseries?list=PLGrfl5_vm5Tk" title="<?php esc_attr_e('Video tutorials', 'vachr-short-term-rental-reservations'); ?>" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen style="display:block; width:100%; max-width:560px; height:auto; aspect-ratio:16 / 9; margin:0 auto; border:0; border-radius:4px;"></iframe>
			</div>
		</div>
		<?php
		self::add_inline_admin_script("
			(function() {
				function mountVstrbAccommodationExtras() {
				var helpInfo = document.getElementById('vstrb-shortcode-help');
				var wrapper = document.querySelector('.wrap');
				if (helpInfo && wrapper) {
					wrapper.appendChild(helpInfo);
					helpInfo.style.display = 'block';
				}
				var supportVideo = document.getElementById('vstrb-support-video-block');
				if (supportVideo && wrapper) {
					wrapper.appendChild(supportVideo);
					supportVideo.style.display = 'flex';
				}
				}
				if (document.readyState === 'loading') {
					document.addEventListener('DOMContentLoaded', mountVstrbAccommodationExtras);
				} else {
					mountVstrbAccommodationExtras();
				}
			})();
		");
	}

	public static function metaboxes() {
		add_meta_box('vstrb_unit_basic', esc_html__('Basic Apartment Settings', 'vachr-short-term-rental-reservations'), [__CLASS__, 'render_basic'], 'vstrb_unit', 'normal', 'high');
		add_meta_box('vstrb_unit_advanced', esc_html__('Advanced Apartment Settings', 'vachr-short-term-rental-reservations'), [__CLASS__, 'render_advanced'], 'vstrb_unit', 'normal', 'default');
		add_meta_box('vstrb_unit_gallery', esc_html__('Apartment Gallery', 'vachr-short-term-rental-reservations'), [__CLASS__, 'render_gallery'], 'vstrb_unit', 'side', 'default');
	}

	/** Ordered attachment IDs of the unit gallery (existing images only). */
	public static function gallery_ids($unit_id) {
		$ids = array_filter(array_map('absint', explode(',', (string) get_post_meta($unit_id, '_vstrb_gallery', true))));
		return array_values(array_unique(array_filter($ids, static function ($id) { return wp_attachment_is_image($id); })));
	}

	/** Resolve an apartment image caption in the requested language with legacy fallbacks. */
	public static function gallery_caption($unit_id, $image_id, $locale = '') {
		$captions = get_post_meta($unit_id, '_vstrb_gallery_captions', true);
		$translations = get_post_meta($unit_id, '_vstrb_gallery_captions_i18n', true);
		$image_id = absint($image_id);
		if ($locale === '' && function_exists('pll_current_language')) {
			$locale = (string) pll_current_language('slug');
		}
		if ($locale === '' && has_filter('wpml_current_language')) {
			$locale = (string) apply_filters('wpml_current_language', null);
		}
		$locale = strtolower(substr(str_replace('-', '_', sanitize_text_field((string) ($locale ?: get_locale()))), 0, 2));
		if (is_array($translations) && isset($translations[$image_id]) && is_array($translations[$image_id]) && !empty($translations[$image_id][$locale])) {
			return (string) $translations[$image_id][$locale];
		}
		if (is_array($captions) && array_key_exists($image_id, $captions) && trim((string) $captions[$image_id]) !== '') {
			return (string) $captions[$image_id];
		}
		return trim((string) wp_get_attachment_caption($image_id));
	}

	public static function render_gallery($post) {
		wp_enqueue_media();
		wp_nonce_field('vstrb_unit_meta', 'vstrb_unit_meta_nonce');
		$ids = self::gallery_ids($post->ID);
		$captions = get_post_meta($post->ID, '_vstrb_gallery_captions', true);
		if (!is_array($captions)) $captions = [];
		$translations = get_post_meta($post->ID, '_vstrb_gallery_captions_i18n', true);
		if (!is_array($translations)) $translations = [];
		$languages = self::get_language_options();
		$active_language = (string) key($languages);
		echo '<div id="vstrb-gallery">';
		echo '<p style="margin:0 0 8px"><label>'.esc_html__('Caption language', 'vachr-short-term-rental-reservations').'<select id="vstrb-gallery-caption-language" style="width:100%">';
		foreach ($languages as $code => $label) echo '<option value="'.esc_attr($code).'">'.esc_html($label).'</option>';
		echo '</select></label></p>';
		echo '<input type="hidden" id="vstrb-gallery-ids" name="_vstrb_gallery" value="'.esc_attr(implode(',', $ids)).'" />';
		echo '<ul id="vstrb-gallery-list" style="display:flex;flex-wrap:wrap;gap:6px;margin:0 0 10px;padding:0">';
		foreach ($ids as $id) {
			$caption = array_key_exists($id, $captions) ? (string) $captions[$id] : trim((string) wp_get_attachment_caption($id));
			echo '<li data-id="'.(int) $id.'" style="position:relative;width:112px;margin:0;cursor:move">'
				.'<div style="position:relative;width:80px">'.wp_get_attachment_image($id, [80, 80], false, ['style' => 'width:80px;height:80px;object-fit:cover;display:block'])
				.'<a href="#" class="vstrb-gallery-remove" style="position:absolute;top:0;right:0;background:#fff;color:#b32d2e;text-decoration:none;padding:0 5px;line-height:1.4" aria-label="'.esc_attr__('Remove', 'vachr-short-term-rental-reservations').'">&times;</a></div>'
				.'<label style="display:block;margin-top:5px;font-size:11px">'.esc_html__('Default caption', 'vachr-short-term-rental-reservations')
				.'<input type="text" name="_vstrb_gallery_captions['.(int) $id.']" value="'.esc_attr($caption).'" style="width:100%;margin-top:2px" /></label>';
			foreach ($languages as $code => $label) {
				$value = isset($translations[$id][$code]) ? (string) $translations[$id][$code] : '';
				echo '<label class="vstrb-gallery-caption-translation" data-language="'.esc_attr($code).'" style="display:'.($code === $active_language ? 'block' : 'none').';margin-top:5px;font-size:11px">'.esc_html__('Photo caption', 'vachr-short-term-rental-reservations').' ('.esc_html($label).')'
					.'<input type="text" name="_vstrb_gallery_captions_i18n['.(int) $id.']['.esc_attr($code).']" value="'.esc_attr($value).'" style="width:100%;margin-top:2px" /></label>';
			}
			echo '</li>';
		}
		echo '</ul>';
		echo '<button type="button" class="button" id="vstrb-gallery-add">'.esc_html__('Add images', 'vachr-short-term-rental-reservations').'</button>';
		echo '<p class="description">'.esc_html__('Drag to reorder. The featured image is shown first in search results.', 'vachr-short-term-rental-reservations').'</p>';
		echo '</div>';
		$remove_label = esc_js(__('Remove', 'vachr-short-term-rental-reservations'));
		$caption_label = esc_js(__('Default caption', 'vachr-short-term-rental-reservations'));
		$translation_label = esc_js(__('Photo caption', 'vachr-short-term-rental-reservations'));
		$language_json = wp_json_encode($languages);
		$frame_title = esc_js(__('Select gallery images', 'vachr-short-term-rental-reservations'));
		wp_add_inline_script('media-editor', "
			jQuery(function(\$) {
				var list = \$('#vstrb-gallery-list'), input = \$('#vstrb-gallery-ids'), frame;
				function sync() { input.val(list.children().map(function() { return \$(this).data('id'); }).get().join(',')); }
				function showLanguage() {
					var language = \$('#vstrb-gallery-caption-language').val();
					list.find('.vstrb-gallery-caption-translation').hide().filter('[data-language=' + language + ']').show();
				}
				\$('#vstrb-gallery-caption-language').on('change', showLanguage);
				if (list.sortable) list.sortable({ update: sync });
				list.on('click', '.vstrb-gallery-remove', function(e) { e.preventDefault(); \$(this).closest('li').remove(); sync(); });
				\$('#vstrb-gallery-add').on('click', function() {
					if (!frame) {
						frame = wp.media({ title: '$frame_title', multiple: 'add', library: { type: 'image' } });
						frame.on('select', function() {
							frame.state().get('selection').each(function(a) {
								a = a.toJSON();
								if (list.children('[data-id=\"' + a.id + '\"]').length) return;
								var url = (a.sizes && a.sizes.thumbnail) ? a.sizes.thumbnail.url : a.url;
								var imageBox = \$('<div>').css({ position: 'relative', width: 80 })
									.append(\$('<img>').attr('src', url).css({ width: 80, height: 80, objectFit: 'cover', display: 'block' }))
									.append(\$('<a href=\"#\" class=\"vstrb-gallery-remove\" aria-label=\"$remove_label\">&times;</a>').css({ position: 'absolute', top: 0, right: 0, background: '#fff', color: '#b32d2e', textDecoration: 'none', padding: '0 5px', lineHeight: 1.4 }));
								var captionInput = \$('<input type=\"text\">').attr('name', '_vstrb_gallery_captions[' + a.id + ']').val(a.caption || '').css({ width: '100%', marginTop: 2 });
								var captionField = \$('<label>').text('$caption_label').css({ display: 'block', marginTop: 5, fontSize: 11 }).append(captionInput);
				var item = \$('<li>').attr('data-id', a.id).css({ position: 'relative', width: 112, margin: 0, cursor: 'move' }).append(imageBox).append(captionField);
				\$.each($language_json, function(code, label) {
					var translatedInput = \$('<input type=\"text\">').attr('name', '_vstrb_gallery_captions_i18n[' + a.id + '][' + code + ']').css({ width: '100%', marginTop: 2 });
					var translatedField = \$('<label class=\"vstrb-gallery-caption-translation\">').attr('data-language', code).text('$translation_label (' + label + ')').css({ display: code === \$('#vstrb-gallery-caption-language').val() ? 'block' : 'none', marginTop: 5, fontSize: 11 }).append(translatedInput);
					item.append(translatedField);
				});
				list.append(item);
							});
							sync();
						});
					}
					frame.open();
				});
			});
		");
	}

	private static function field($name, $value, $type='text', $placeholder='') {
		$name_attr = esc_attr($name);
		$val = esc_attr($value);
		$ph = esc_attr($placeholder);
		return "<input style=\"width:100%\" type=\"$type\" name=\"$name_attr\" value=\"$val\" placeholder=\"$ph\" />";
	}

	private static function allowed_input_html() {
		return [
			'input' => [
				'style' => true,
				'type' => true,
				'name' => true,
				'value' => true,
				'placeholder' => true,
			],
		];
	}

	private static function normalize_language_code($locale) {
		$locale = strtolower(trim((string) $locale));
		if (preg_match('/^([a-z]{2})/', $locale, $m)) {
			return $m[1];
		}
		return '';
	}

	private static function get_language_options() {
		$raw = (string) get_option('vstrb_available_languages', 'cs,en,sk,de,pl,fr,es,it,nl,pt,ru,uk,ja,zh');
		$options = [];
		foreach (explode(',', $raw) as $part) {
			$code = self::normalize_language_code($part);
			if ($code !== '' && !isset($options[$code])) {
				$options[$code] = strtoupper($code);
			}
		}
		if (!$options) {
			$options = ['cs' => 'CS', 'en' => 'EN', 'de' => 'DE'];
		}
		return $options;
	}

	private static function get_content_templates() {
		$templates = get_option('vstrb_unit_content_templates', []);
		return is_array($templates) ? $templates : [];
	}

	private static function sanitize_i18n_textarea_array($key) {
		$raw = self::post_array($key);
		$out = [];
		foreach ($raw as $lang => $value) {
			if (is_array($value)) {
				continue;
			}
			$lang = self::normalize_language_code($lang);
			if ($lang === '') {
				continue;
			}
			$text = wp_kses_post(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			if (trim(wp_strip_all_tags($text)) !== '') {
				$out[$lang] = $text;
			}
		}
		return $out;
	}

	private static function render_i18n_textareas($name, $values, $rows = 4) {
		$values = is_array($values) ? $values : [];
		foreach (self::get_language_options() as $lang => $label) {
			echo '<p style="margin:8px 0"><label><strong>' . esc_html($label) . '</strong><br>';
			echo '<textarea style="width:100%;min-height:' . (int) max(80, $rows * 24) . 'px" name="' . esc_attr($name) . '[' . esc_attr($lang) . ']">' . esc_textarea($values[$lang] ?? '') . '</textarea>';
			echo '</label></p>';
		}
	}

	private static function render_template_select($name, $selected, $templates) {
		echo '<select name="' . esc_attr($name) . '" style="width:100%;max-width:420px">';
		echo '<option value="">' . esc_html__('No template', 'vachr-short-term-rental-reservations') . '</option>';
		foreach ($templates as $template_id => $template) {
			$title = is_array($template) ? (string) ($template['title'] ?? $template_id) : (string) $template_id;
			echo '<option value="' . esc_attr($template_id) . '" ' . selected((string) $selected, (string) $template_id, false) . '>' . esc_html($title) . '</option>';
		}
		echo '</select>';
	}

	private static function sanitize_placeholder_key($key) {
		$key = strtolower(trim((string) $key));
		$key = preg_replace('/[^a-z0-9_]/', '_', $key);
		$key = preg_replace('/_+/', '_', (string) $key);
		return trim((string) $key, '_');
	}

	private static function sanitize_content_placeholders_from_post() {
		$raw = self::post_array('vstrb_content_placeholders');
		$out = [];
		foreach ($raw as $row) {
			if (!is_array($row)) {
				continue;
			}
			$key = self::sanitize_placeholder_key($row['key'] ?? '');
			if ($key === '') {
				continue;
			}
			$value = wp_kses_post(html_entity_decode((string) ($row['value'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			$i18n = [];
			$lang_values = isset($row['i18n']) && is_array($row['i18n']) ? $row['i18n'] : [];
			foreach ($lang_values as $lang => $lang_value) {
				if (is_array($lang_value)) {
					continue;
				}
				$lang = self::normalize_language_code($lang);
				if ($lang === '') {
					continue;
				}
				$text = wp_kses_post(html_entity_decode((string) $lang_value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
				if (trim(wp_strip_all_tags($text)) !== '') {
					$i18n[$lang] = $text;
				}
			}
			if (trim(wp_strip_all_tags($value)) !== '' || $i18n) {
				$out[$key] = [
					'value' => $value,
					'i18n' => $i18n,
				];
			}
		}
		return $out;
	}

	private static function render_content_placeholders($placeholders) {
		$placeholders = is_array($placeholders) ? $placeholders : [];
		if (!$placeholders) {
			$placeholders = [
				'door_pin' => ['value' => '', 'i18n' => []],
			];
		}
		echo '<details open style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Template Placeholders', 'vachr-short-term-rental-reservations') . '</strong> ' . VSTRB_Docs_Page::help_link('template-placeholders', __('Template Placeholders', 'vachr-short-term-rental-reservations')) . '</summary>';
		echo '<p style="color:#666">' . esc_html__('Use {{iban}} for IBAN, {{account_number}} or {{bank_account}} for the domestic account number, and {{account_country}} for the country code. Other payment keys include {{reservation_id}}, {{invoice_number}}, {{payment_reference}}, {{payment_amount}}, and {{payment_currency}}.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<div id="vstrb-content-placeholders">';
		$idx = 0;
		foreach ($placeholders as $key => $row) {
			$row = is_array($row) ? $row : ['value' => (string) $row, 'i18n' => []];
			$row_i18n = isset($row['i18n']) && is_array($row['i18n']) ? $row['i18n'] : [];
			echo '<div class="vstrb-content-placeholder" style="border:1px solid #dcdcde;background:#f6f7f7;padding:10px;margin:0 0 10px 0">';
			echo '<div style="display:grid;grid-template-columns:minmax(150px,220px) 1fr auto;gap:10px;align-items:start">';
			echo '<label>' . esc_html__('Key', 'vachr-short-term-rental-reservations') . '<br><input type="text" name="vstrb_content_placeholders[' . (int) $idx . '][key]" value="' . esc_attr($key) . '" placeholder="door_pin" style="width:100%"></label>';
			echo '<label>' . esc_html__('Global value', 'vachr-short-term-rental-reservations') . '<br><textarea name="vstrb_content_placeholders[' . (int) $idx . '][value]" rows="2" style="width:100%">' . esc_textarea($row['value'] ?? '') . '</textarea></label>';
			echo '<button type="button" class="button" onclick="this.closest(\'.vstrb-content-placeholder\').remove()">' . esc_html__('Remove', 'vachr-short-term-rental-reservations') . '</button>';
			echo '</div>';
			echo '<details style="margin-top:8px"><summary>' . esc_html__('Language-specific values', 'vachr-short-term-rental-reservations') . '</summary>';
			foreach (self::get_language_options() as $lang => $label) {
				echo '<label style="display:block;margin:6px 0"><strong>' . esc_html($label) . '</strong><br><textarea name="vstrb_content_placeholders[' . (int) $idx . '][i18n][' . esc_attr($lang) . ']" rows="2" style="width:100%">' . esc_textarea($row_i18n[$lang] ?? '') . '</textarea></label>';
			}
			echo '</details></div>';
			$idx++;
		}
		echo '</div><p><button type="button" class="button" onclick="vstrbAddContentPlaceholder()">' . esc_html__('Add Placeholder', 'vachr-short-term-rental-reservations') . '</button></p>';
		echo '</details>';

		$langs_json = wp_json_encode(self::get_language_options());
		self::add_inline_admin_script("
			window.vstrbAddContentPlaceholder = function() {
				const wrap = document.getElementById('vstrb-content-placeholders');
				if (!wrap) return;
				const idx = Date.now();
				const langs = {$langs_json} || {};
				const langFields = Object.entries(langs).map(function(entry) {
					return '<label style=\"display:block;margin:6px 0\"><strong>' + entry[1] + '</strong><br><textarea name=\"vstrb_content_placeholders[' + idx + '][i18n][' + entry[0] + ']\" rows=\"2\" style=\"width:100%\"></textarea></label>';
				}).join('');
				const div = document.createElement('div');
				div.className = 'vstrb-content-placeholder';
				div.style = 'border:1px solid #dcdcde;background:#f6f7f7;padding:10px;margin:0 0 10px 0';
				div.innerHTML = '<div style=\"display:grid;grid-template-columns:minmax(150px,220px) 1fr auto;gap:10px;align-items:start\"><label>" . esc_js(__('Key', 'vachr-short-term-rental-reservations')) . "<br><input type=\"text\" name=\"vstrb_content_placeholders[' + idx + '][key]\" value=\"\" placeholder=\"door_pin\" style=\"width:100%\"></label><label>" . esc_js(__('Global value', 'vachr-short-term-rental-reservations')) . "<br><textarea name=\"vstrb_content_placeholders[' + idx + '][value]\" rows=\"2\" style=\"width:100%\"></textarea></label><button type=\"button\" class=\"button\" onclick=\"this.closest(\\'.vstrb-content-placeholder\\').remove()\">" . esc_js(__('Remove', 'vachr-short-term-rental-reservations')) . "</button></div><details style=\"margin-top:8px\"><summary>" . esc_js(__('Language-specific values', 'vachr-short-term-rental-reservations')) . "</summary>' + langFields + '</details>';
				wrap.appendChild(div);
			};
		");
	}

	private static function sanitize_closed_periods_from_post() {
		$periods = [];

		$date_ranges = self::post_array('vstrb_closed_date_ranges');
		foreach ($date_ranges as $row) {
			if (!is_array($row)) {
				continue;
			}
			$date_from = sanitize_text_field($row['from'] ?? '');
			$date_to = sanitize_text_field($row['to'] ?? '');
			if (
				preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) &&
				preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to) &&
				strtotime($date_to) >= strtotime($date_from)
			) {
				$periods[] = [
					'type' => 'date_range',
					'from' => $date_from,
					'to' => $date_to,
				];
			}
		}

		$uses_available_months = null !== filter_input(INPUT_POST, 'vstrb_available_months_present', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
		$submitted_months = self::post_array($uses_available_months ? 'vstrb_available_months' : 'vstrb_closed_months');
		$months = [];
		foreach ($submitted_months as $month) {
			$m = (int) sanitize_text_field((string) $month);
			if ($m >= 1 && $m <= 12 && !in_array($m, $months, true)) {
				$months[] = $m;
			}
		}
		if ($uses_available_months) {
			$months = array_values(array_diff(range(1, 12), $months));
		}
		sort($months, SORT_NUMERIC);
		if ($months) {
			$periods[] = [
				'type' => 'months',
				'months' => $months,
			];
		}

		$day_ranges = self::post_array('vstrb_closed_day_ranges');
		foreach ($day_ranges as $row) {
			if (!is_array($row)) {
				continue;
			}
			$from = sanitize_text_field($row['from'] ?? '');
			$to = sanitize_text_field($row['to'] ?? '');
			if (preg_match('/^\d{2}-\d{2}$/', $from) && preg_match('/^\d{2}-\d{2}$/', $to)) {
				$from_dt = DateTime::createFromFormat('!Y-m-d', '2000-' . $from);
				$to_dt = DateTime::createFromFormat('!Y-m-d', '2000-' . $to);
				if ($from_dt && $from_dt->format('m-d') === $from && $to_dt && $to_dt->format('m-d') === $to) {
					$periods[] = [
						'type' => 'days_of_year',
						'from' => $from,
						'to' => $to,
					];
				}
			}
		}

		return $periods;
	}

	/** Numeric property detail columns and their admin labels. */
	public static function unit_detail_number_fields() {
		return [
			'rooms' => __('Rooms', 'vachr-short-term-rental-reservations'),
			'bedrooms' => __('Bedrooms', 'vachr-short-term-rental-reservations'),
			'bathrooms' => __('Bathrooms', 'vachr-short-term-rental-reservations'),
			'beds' => __('Beds', 'vachr-short-term-rental-reservations'),
		];
	}

	public static function render_basic($post) {
		wp_nonce_field('vstrb_unit_meta', 'vstrb_unit_meta_nonce');
		echo '<input type="hidden" name="vstrb_wizard_complete" value="0" data-vstrb-wizard-complete>';
		$checkin  = get_post_meta($post->ID, '_vstrb_checkin', true);
		$checkout = get_post_meta($post->ID, '_vstrb_checkout', true);
		$capacity = get_post_meta($post->ID, '_vstrb_capacity', true);
		$children_capacity = get_post_meta($post->ID, '_vstrb_children_capacity', true);
		$min_stay = get_post_meta($post->ID, '_vstrb_min_stay', true);
		$max_stay = get_post_meta($post->ID, '_vstrb_max_stay', true);
		$minimum_rules = get_post_meta($post->ID, '_vstrb_min_stay_rules', true);
		if (!is_array($minimum_rules) || !$minimum_rules) {
			$minimum_rules = [['date_from' => '', 'date_to' => '', 'min_nights' => '']];
		}
		$changeover_day = get_post_meta($post->ID, '_vstrb_changeover_day', true);
		$min_weeks = get_post_meta($post->ID, '_vstrb_min_weeks', true);
		$max_weeks = get_post_meta($post->ID, '_vstrb_max_weeks', true);
		$min_weeks = $min_weeks === '' ? 1 : max(1, (int) $min_weeks);
		if (isset($post->post_status) && $post->post_status === 'auto-draft') {
			$checkin = $checkin !== '' ? $checkin : '14:00';
			$checkout = $checkout !== '' ? $checkout : '10:00';
			$capacity = $capacity !== '' ? $capacity : '2';
		}

		$is_paused = get_post_meta($post->ID, '_vstrb_is_paused', true);
		$closed_periods = get_post_meta($post->ID, '_vstrb_closed_periods', true);
		$closed_periods = is_array($closed_periods) ? $closed_periods : [];
		$closed_date_ranges = array_values(array_filter($closed_periods, function($row) {
			return is_array($row) && ($row['type'] ?? '') === 'date_range';
		}));
		$closed_month_period = array_values(array_filter($closed_periods, function($row) {
			return is_array($row) && ($row['type'] ?? '') === 'months';
		}));
		$closed_months = isset($closed_month_period[0]['months']) && is_array($closed_month_period[0]['months']) ? array_map('intval', $closed_month_period[0]['months']) : [];
		$closed_day_ranges = array_values(array_filter($closed_periods, function($row) {
			return is_array($row) && ($row['type'] ?? '') === 'days_of_year';
		}));
		$existing_units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'draft', 'private'],
			'numberposts' => 1,
			'post__not_in' => [(int) $post->ID],
		]);
		$is_first_unit = $post->post_status === 'auto-draft' && !$existing_units;

		// The guided setup is the default for both new and existing apartments.
		// The exit button still lets administrators return to the classic fields.
		$wizard_autostart = true;
		echo '<div class="vstrb-unit-wizard-launch" data-vstrb-wizard-autostart="' . ($wizard_autostart ? '1' : '0') . '">';
		echo '<div><strong>' . esc_html__('Apartment setup wizard', 'vachr-short-term-rental-reservations') . '</strong><p>' . esc_html__('Set up the apartment in a few explained steps. You can leave optional advanced settings for later.', 'vachr-short-term-rental-reservations') . '</p></div>';
		echo '<button type="button" class="button button-primary" data-vstrb-wizard-start>' . esc_html__('Start setup wizard', 'vachr-short-term-rental-reservations') . '</button>';
		echo '</div>';
		echo '<div class="vstrb-unit-wizard" hidden>';
		echo '<div class="vstrb-unit-wizard__top"><div><span class="vstrb-unit-wizard__eyebrow">' . esc_html__('Apartment setup', 'vachr-short-term-rental-reservations') . '</span><h2 data-vstrb-wizard-title></h2><p data-vstrb-wizard-description></p></div><button type="button" class="button-link" data-vstrb-wizard-exit>' . esc_html__('Exit wizard', 'vachr-short-term-rental-reservations') . '</button></div>';
		echo '<ol class="vstrb-unit-wizard__steps" aria-label="' . esc_attr__('Setup progress', 'vachr-short-term-rental-reservations') . '">';
		$wizard_steps = [
			['stay', __('Basic information', 'vachr-short-term-rental-reservations'), __('Name the apartment and set the guest capacity, arrival and departure times, and usual stay length.', 'vachr-short-term-rental-reservations')],
			['details', __('Property details', 'vachr-short-term-rental-reservations'), __('Add the layout, size, and address of the accommodation. These details can be displayed on the apartment page.', 'vachr-short-term-rental-reservations')],
			['availability', __('Availability', 'vachr-short-term-rental-reservations'), __('Select the months when guests can book. More precise availability rules are optional.', 'vachr-short-term-rental-reservations')],
			['pricing', __('Base pricing', 'vachr-short-term-rental-reservations'), __('Set the normal price. Seasonal prices can still be added later under Rates.', 'vachr-short-term-rental-reservations')],
			['services', __('Services', 'vachr-short-term-rental-reservations'), __('Choose services that guests can order with their booking.', 'vachr-short-term-rental-reservations')],
			['amenities', __('Amenities', 'vachr-short-term-rental-reservations'), __('Select the equipment and amenities already included in the apartment.', 'vachr-short-term-rental-reservations')],
			['terms', __('Terms and conditions', 'vachr-short-term-rental-reservations'), __('Add a required consent checkbox to the booking form without opening the Contact Fields settings.', 'vachr-short-term-rental-reservations')],
			['advanced', __('Advanced (optional)', 'vachr-short-term-rental-reservations'), __('Configure guest content, arrival instructions, contact fields, and calendar synchronization only if you need them.', 'vachr-short-term-rental-reservations')],
		];
		foreach ($wizard_steps as $index => $wizard_step) {
			echo '<li><button type="button" data-vstrb-wizard-go="' . esc_attr($wizard_step[0]) . '" data-title="' . esc_attr($wizard_step[1]) . '" data-description="' . esc_attr($wizard_step[2]) . '"><span>' . (int) ($index + 1) . '</span><b>' . esc_html($wizard_step[1]) . '</b></button></li>';
		}
		echo '</ol>';
		echo '<div class="vstrb-unit-wizard__notice"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span><p data-vstrb-wizard-help></p></div>';
		echo '<div class="vstrb-unit-wizard__validation" data-vstrb-validation-summary data-error-heading="' . esc_attr__('Please complete the apartment setup', 'vachr-short-term-rental-reservations') . '" data-success-heading="' . esc_attr__('The apartment setup is complete and ready to save.', 'vachr-short-term-rental-reservations') . '" data-error-title="' . esc_attr__('Enter the apartment name.', 'vachr-short-term-rental-reservations') . '" data-error-capacity="' . esc_attr__('Capacity must be at least 1 guest.', 'vachr-short-term-rental-reservations') . '" data-error-times="' . esc_attr__('Enter check-in and check-out times in HH:MM format.', 'vachr-short-term-rental-reservations') . '" data-error-stay="' . esc_attr__('Maximum stay cannot be shorter than minimum stay.', 'vachr-short-term-rental-reservations') . '" data-error-months="' . esc_attr__('Select at least one month available for booking.', 'vachr-short-term-rental-reservations') . '" data-error-price="' . esc_attr__('Enter a price greater than zero for the selected pricing method in every currency.', 'vachr-short-term-rental-reservations') . '" data-error-negative="' . esc_attr__('Prices and deposits cannot be negative.', 'vachr-short-term-rental-reservations') . '" data-error-discount="' . esc_attr__('For a basic discount, enter at least 2 nights and a percentage greater than 0 and no more than 100, or leave both fields empty or set both to zero.', 'vachr-short-term-rental-reservations') . '" data-error-pending="' . esc_attr__('Use the plus button to add the item you entered, or clear the unfinished field.', 'vachr-short-term-rental-reservations') . '"><strong>' . esc_html__('Please complete the apartment setup', 'vachr-short-term-rental-reservations') . '</strong><ul></ul></div>';
		echo '</div>';

		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="availability">';
		echo '<h3>' . esc_html__('Months available for booking', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Select the months when guests can book the apartment. Keep all months selected for year-round bookings.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<input type="hidden" name="vstrb_available_months_present" value="1">';
		echo '<div class="vstrb-wizard-months">';
		for ($m = 1; $m <= 12; $m++) {
			$label = date_i18n('F', mktime(0, 0, 0, $m, 1));
			echo '<label><input type="checkbox" name="vstrb_available_months[]" value="'.(int)$m.'" '.checked(!in_array($m, $closed_months, true), true, false).'><span>'.esc_html($label).'</span></label>';
		}
		echo '</div>';
		echo '<details class="vstrb-wizard-availability-advanced">';
		echo '<summary><strong>' . esc_html__('Advanced availability options', 'vachr-short-term-rental-reservations') . '</strong><span>' . esc_html__('Pause bookings or close specific dates', 'vachr-short-term-rental-reservations') . '</span></summary>';
		echo '<div class="vstrb-wizard-availability-advanced__content">';

		echo '<p><label><strong>'.esc_html__('Pause Apartment', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 '<label><input type="checkbox" name="_vstrb_is_paused" value="1" '.checked($is_paused, 1, false).' /> '.esc_html__('Temporarily stop new bookings', 'vachr-short-term-rental-reservations').'</label></p>';

		echo '<hr><p><strong>'.esc_html__('Specific date ranges', 'vachr-short-term-rental-reservations').'</strong></p>';
		for ($i = 0; $i < 3; $i++) {
			$row = $closed_date_ranges[$i] ?? [];
			echo '<p style="display:grid;grid-template-columns:1fr 1fr;gap:10px;max-width:520px">';
			echo '<label>'.esc_html__('From', 'vachr-short-term-rental-reservations').'<br><input style="width:100%" type="date" name="vstrb_closed_date_ranges['.(int)$i.'][from]" value="'.esc_attr($row['from'] ?? '').'"></label>';
			echo '<label>'.esc_html__('To', 'vachr-short-term-rental-reservations').'<br><input style="width:100%" type="date" name="vstrb_closed_date_ranges['.(int)$i.'][to]" value="'.esc_attr($row['to'] ?? '').'"></label>';
			echo '</p>';
		}
		echo '<p><strong>'.esc_html__('Recurring day ranges every year', 'vachr-short-term-rental-reservations').'</strong></p>';
		echo '<p style="color:#666">'.esc_html__('Enter month and day as MM-DD, for example 12-20 to 03-15. Ranges may cross New Year.', 'vachr-short-term-rental-reservations').'</p>';
		for ($i = 0; $i < 3; $i++) {
			$row = $closed_day_ranges[$i] ?? [];
			echo '<p style="display:grid;grid-template-columns:1fr 1fr;gap:10px;max-width:520px">';
			echo '<label>'.esc_html__('From', 'vachr-short-term-rental-reservations').'<br><input style="width:100%" type="text" name="vstrb_closed_day_ranges['.(int)$i.'][from]" value="'.esc_attr($row['from'] ?? '').'" placeholder="12-20"></label>';
			echo '<label>'.esc_html__('To', 'vachr-short-term-rental-reservations').'<br><input style="width:100%" type="text" name="vstrb_closed_day_ranges['.(int)$i.'][to]" value="'.esc_attr($row['to'] ?? '').'" placeholder="03-15"></label>';
			echo '</p>';
		}
		echo '</div></details>';
		echo '</section>';

		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="stay">';
		echo '<h3>' . esc_html__('Basic accommodation details', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Start with the name, guest capacity, and usual arrival and departure times.', 'vachr-short-term-rental-reservations') . '</p>';
		$unit_name = $post->post_status === 'auto-draft' ? '' : get_the_title($post);
		echo '<p><label><strong>' . esc_html__('Apartment name', 'vachr-short-term-rental-reservations') . '</strong><br><input id="vstrb-wizard-apartment-name" name="vstrb_unit_name" type="text" class="widefat" value="' . esc_attr($unit_name) . '" placeholder="' . esc_attr__('e.g. Blue House', 'vachr-short-term-rental-reservations') . '"></label></p>';
		echo '<div class="vstrb-wizard-time-grid">';
		echo '<p><label><strong>'.esc_html__('Check-in time', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 wp_kses(self::field('_vstrb_checkin', $checkin, 'time'), self::allowed_input_html()).'</p>';
		echo '<p><label><strong>'.esc_html__('Check-out time', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 wp_kses(self::field('_vstrb_checkout', $checkout, 'time'), self::allowed_input_html()).'</p>';
		echo '</div>';
		echo '<div class="vstrb-wizard-stay-grid">';
		echo '<p><label><strong>'.esc_html__('Capacity (guests)', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 wp_kses(self::field('_vstrb_capacity', $capacity, 'number', '2'), self::allowed_input_html()).'</p>';
		echo '<p><label><strong>'.esc_html__('Maximum children', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 wp_kses(self::field('_vstrb_children_capacity', $children_capacity, 'number', ''), self::allowed_input_html()).'<span class="description">'.esc_html__('Optional. Leave blank if you do not set a separate child limit.', 'vachr-short-term-rental-reservations').'</span></p>';
		echo '<p><label><strong>'.esc_html__('Minimum stay (days)', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 wp_kses(self::field('_vstrb_min_stay', $min_stay, 'number', 'e.g. 2'), self::allowed_input_html()).'</p>';
		echo '<p><label><strong>'.esc_html__('Maximum stay (days)', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
			 wp_kses(self::field('_vstrb_max_stay', $max_stay, 'number', 'e.g. 30'), self::allowed_input_html()).'</p>';
		echo '</div>';
		echo '<div class="vstrb-min-stay-settings" style="max-width:760px;margin:10px 0 18px;padding:12px;border:1px solid #dcdcde;background:#fff">';
		echo '<h4 style="margin-top:0">' . esc_html__('Date-specific minimum stays', 'vachr-short-term-rental-reservations') . ' ' . VSTRB_Docs_Page::help_link('date-specific-minimum-stays', __('Date-specific minimum stays', 'vachr-short-term-rental-reservations')) . '</h4>';
		echo '<p class="description">' . esc_html__('These rules override the apartment minimum for arrivals in the inclusive date range. Leave the regular minimum unchanged for all other arrival dates.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<input type="hidden" name="vstrb_min_stay_rules_present" value="1"><div data-vstrb-min-stay-list>';
		foreach ($minimum_rules as $index => $rule) {
			if (!is_array($rule)) continue;
			echo '<div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;align-items:end;margin:0 0 10px">';
			echo '<p style="margin:0"><label>' . esc_html__('Arrival from', 'vachr-short-term-rental-reservations') . '<br><input type="date" name="_vstrb_min_stay_rules[' . (int) $index . '][date_from]" value="' . esc_attr($rule['date_from'] ?? '') . '" style="width:100%"></label></p>';
			echo '<p style="margin:0"><label>' . esc_html__('Arrival to (inclusive)', 'vachr-short-term-rental-reservations') . '<br><input type="date" name="_vstrb_min_stay_rules[' . (int) $index . '][date_to]" value="' . esc_attr($rule['date_to'] ?? '') . '" style="width:100%"></label></p>';
			echo '<p style="margin:0"><label>' . esc_html__('Minimum nights', 'vachr-short-term-rental-reservations') . '<br><input type="number" min="1" max="365" step="1" name="_vstrb_min_stay_rules[' . (int) $index . '][min_nights]" value="' . esc_attr($rule['min_nights'] ?? '') . '" style="width:100%"></label></p>';
			echo '<button type="button" class="button" data-vstrb-remove-min-stay>' . esc_html__('Remove', 'vachr-short-term-rental-reservations') . '</button></div>';
		}
		echo '</div><template data-vstrb-min-stay-template><div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:8px;align-items:end;margin:0 0 10px"><p style="margin:0"><label>' . esc_html__('Arrival from', 'vachr-short-term-rental-reservations') . '<br><input type="date" name="_vstrb_min_stay_rules[__INDEX__][date_from]" value="" style="width:100%"></label></p><p style="margin:0"><label>' . esc_html__('Arrival to (inclusive)', 'vachr-short-term-rental-reservations') . '<br><input type="date" name="_vstrb_min_stay_rules[__INDEX__][date_to]" value="" style="width:100%"></label></p><p style="margin:0"><label>' . esc_html__('Minimum nights', 'vachr-short-term-rental-reservations') . '<br><input type="number" min="1" max="365" step="1" name="_vstrb_min_stay_rules[__INDEX__][min_nights]" value="" style="width:100%"></label></p><button type="button" class="button" data-vstrb-remove-min-stay>' . esc_html__('Remove', 'vachr-short-term-rental-reservations') . '</button></div></template>';
		echo '<p><button type="button" class="button" data-vstrb-add-min-stay>' . esc_html__('Add date rule', 'vachr-short-term-rental-reservations') . '</button></p></div>';
		self::add_inline_admin_script("(function(){var box=document.querySelector('.vstrb-min-stay-settings');if(!box)return;var list=box.querySelector('[data-vstrb-min-stay-list]');var template=box.querySelector('[data-vstrb-min-stay-template]');var add=box.querySelector('[data-vstrb-add-min-stay]');if(!list||!template||!add)return;var index=list.children.length;function bind(row){var remove=row.querySelector('[data-vstrb-remove-min-stay]');if(remove)remove.addEventListener('click',function(){row.remove();});}Array.prototype.forEach.call(list.children,bind);add.addEventListener('click',function(){var html=template.innerHTML.replace(/__INDEX__/g,String(index++));var wrap=document.createElement('div');wrap.innerHTML=html;var row=wrap.firstElementChild;if(row){list.appendChild(row);bind(row);}});})();");
		echo '<details class="vstrb-wizard-availability-advanced"><summary><strong>'.esc_html__('Whole-week bookings', 'vachr-short-term-rental-reservations').'</strong> ' . VSTRB_Docs_Page::help_link('whole-week-bookings', __('Whole-week bookings', 'vachr-short-term-rental-reservations')) . '<span>'.esc_html__('Optional change-over day and week limits', 'vachr-short-term-rental-reservations').'</span></summary><div class="vstrb-wizard-availability-advanced__content">';
		echo '<p class="description">'.esc_html__('When enabled, guests can arrive and leave only on this weekday and book whole weeks. Weekly prices use the existing nightly rates for the seven nights.', 'vachr-short-term-rental-reservations').'</p>';
		echo '<div class="vstrb-wizard-stay-grid"><p><label><strong>'.esc_html__('Change-over day', 'vachr-short-term-rental-reservations').'</strong></label><br/><select name="_vstrb_changeover_day"><option value="">'.esc_html__('Disabled', 'vachr-short-term-rental-reservations').'</option>';
		for ($weekday = 1; $weekday <= 7; $weekday++) {
			$timestamp = strtotime('Monday +' . ($weekday - 1) . ' days');
			$day_value = $weekday % 7;
			echo '<option value="'.(int)$day_value.'" '.selected((string)$changeover_day, (string)$day_value, false).'>'.esc_html(date_i18n('l', $timestamp)).'</option>';
		}
		echo '</select></p>';
		echo '<p><label><strong>'.esc_html__('Minimum stay (weeks)', 'vachr-short-term-rental-reservations').'</strong></label><br/><input type="number" min="1" step="1" name="_vstrb_min_weeks" value="'.esc_attr((string)$min_weeks).'" /></p>';
		echo '<p><label><strong>'.esc_html__('Maximum stay (weeks)', 'vachr-short-term-rental-reservations').'</strong></label><br/><input type="number" min="0" step="1" name="_vstrb_max_weeks" value="'.esc_attr((string)$max_weeks).'" /><span class="description">'.esc_html__('Use 0 for no maximum.', 'vachr-short-term-rental-reservations').'</span></p></div></div></details>';
		$cal_mode_unit = get_post_meta($post->ID, '_vstrb_cal_price_mode', true);
		echo '<p><label><strong>'.esc_html__('Calendar Price Display', 'vachr-short-term-rental-reservations').'</strong></label><br/>';
		echo '<select name="_vstrb_cal_price_mode">';
		echo '<option value="">' . esc_html__('Global default', 'vachr-short-term-rental-reservations') . '</option>';
		echo '<option value="off"' . selected($cal_mode_unit, 'off', false) . '>' . esc_html__('Hidden', 'vachr-short-term-rental-reservations') . '</option>';
		echo '<option value="price"' . selected($cal_mode_unit, 'price', false) . '>' . esc_html__('Show nightly price', 'vachr-short-term-rental-reservations') . '</option>';
		echo '<option value="diff"' . selected($cal_mode_unit, 'diff', false) . '>' . esc_html__('Show discount / surcharge only', 'vachr-short-term-rental-reservations') . '</option>';
		echo '</select></p>';
		echo '<p><label><strong>' . esc_html__('Apartment page URL', 'vachr-short-term-rental-reservations') . '</strong><br><input name="_vstrb_detail_url" type="url" class="widefat" value="' . esc_attr((string) get_post_meta($post->ID, '_vstrb_detail_url', true)) . '" placeholder="https://"></label><span class="description">' . esc_html__('Optional. When set, the accommodation search shows a link to this page with the apartment details.', 'vachr-short-term-rental-reservations') . '</span></p>';
		echo '</section>';

		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="details">';
		$details = VSTRB_DB::get_unit_details($post->ID);
		$detail_value = static function ($key) use ($details) {
			return isset($details[$key]) && $details[$key] !== null ? (string) $details[$key] : '';
		};
		echo '<h3>' . esc_html__('Property details', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Optional. Fill in the layout, size, and address. Empty fields are not displayed on the apartment page.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<input type="hidden" name="vstrb_unit_details_present" value="1">';
		echo '<div class="vstrb-wizard-stay-grid">';
		foreach (self::unit_detail_number_fields() as $key => $label) {
			echo '<p><label><strong>' . esc_html($label) . '</strong><br><input style="width:100%" type="number" min="0" step="1" name="vstrb_details[' . esc_attr($key) . ']" value="' . esc_attr($detail_value($key)) . '"></label></p>';
		}
		echo '</div>';
		$area_unit = $detail_value('area_unit') === 'ft2' ? 'ft2' : 'm2';
		echo '<div class="vstrb-wizard-stay-grid">';
		echo '<p><label><strong>' . esc_html__('Floor area', 'vachr-short-term-rental-reservations') . '</strong><br><input style="width:100%" type="number" min="0" step="0.1" name="vstrb_details[area]" value="' . esc_attr($detail_value('area')) . '"></label></p>';
		echo '<p><label><strong>' . esc_html__('Area unit', 'vachr-short-term-rental-reservations') . '</strong><br><select name="vstrb_details[area_unit]"><option value="m2"' . selected($area_unit, 'm2', false) . '>' . esc_html__('Square meters (m²)', 'vachr-short-term-rental-reservations') . '</option><option value="ft2"' . selected($area_unit, 'ft2', false) . '>' . esc_html__('Square feet (ft²)', 'vachr-short-term-rental-reservations') . '</option></select></label></p>';
		echo '<p><label><strong>' . esc_html__('Floor', 'vachr-short-term-rental-reservations') . '</strong><br><input style="width:100%" type="text" maxlength="60" name="vstrb_details[floor]" value="' . esc_attr($detail_value('floor')) . '" placeholder="' . esc_attr__('e.g. 2nd floor', 'vachr-short-term-rental-reservations') . '"></label></p>';
		echo '</div>';
		echo '<h4>' . esc_html__('Address', 'vachr-short-term-rental-reservations') . '</h4>';
		echo '<p><label><strong>' . esc_html__('Street and number', 'vachr-short-term-rental-reservations') . '</strong><br><input type="text" class="widefat" maxlength="190" name="vstrb_details[address_street]" value="' . esc_attr($detail_value('address_street')) . '"></label></p>';
		echo '<div class="vstrb-wizard-stay-grid">';
		echo '<p><label><strong>' . esc_html__('City', 'vachr-short-term-rental-reservations') . '</strong><br><input style="width:100%" type="text" maxlength="120" name="vstrb_details[address_city]" value="' . esc_attr($detail_value('address_city')) . '"></label></p>';
		echo '<p><label><strong>' . esc_html__('Postal code', 'vachr-short-term-rental-reservations') . '</strong><br><input style="width:100%" type="text" maxlength="20" name="vstrb_details[address_zip]" value="' . esc_attr($detail_value('address_zip')) . '"></label></p>';
		$address_country = $detail_value('address_country');
		echo '<p><label><strong>' . esc_html__('Country', 'vachr-short-term-rental-reservations') . '</strong><br><select name="vstrb_details[address_country]" style="width:100%"><option value="">&mdash;</option>';
		foreach (VSTRB_Countries::all() as $country_code => $country_name) {
			echo '<option value="' . esc_attr($country_code) . '"' . selected($address_country, $country_code, false) . '>' . esc_html($country_name) . '</option>';
		}
		echo '</select></label></p>';
		echo '</div>';
		echo '<p class="description">' . esc_html__('Display on a page with the shortcode', 'vachr-short-term-rental-reservations') . ' <code>' . esc_html(sprintf('[vstrb_unit_details unit="%d"]', (int) $post->ID)) . '</code></p>';
		echo '</section>';

		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="pricing">';
		echo '<h3>' . esc_html__('Set the standard price', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Choose one pricing method and fill its amount for each active currency. Other amount fields may stay empty.', 'vachr-short-term-rental-reservations') . '</p>';
		self::render_pricing($post, $is_first_unit);
		echo '</section>';
		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="services">';
		echo '<h3>' . esc_html__('Services', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Choose optional or mandatory services offered to guests. Services may affect the booking price.', 'vachr-short-term-rental-reservations') . '</p>';
		self::render_services($post);
		echo '</section>';
		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="amenities">';
		echo '<h3>' . esc_html__('Amenities', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Select equipment and amenities that are already included and available in the apartment.', 'vachr-short-term-rental-reservations') . '</p>';
		self::render_amenities($post);
		echo '</section>';
		echo '<section class="vstrb-unit-wizard-section" data-vstrb-wizard-section="terms">';
		echo '<h3>' . esc_html__('Terms and conditions consent', 'vachr-short-term-rental-reservations') . '</h3>';
		echo '<p class="description">' . esc_html__('Add a required checkbox to the booking form. The value is saved with the reservation.', 'vachr-short-term-rental-reservations') . '</p>';
		$terms_label = self::wizard_terms_default_label();
		echo '<input type="hidden" name="vstrb_wizard_add_terms" value="0" data-vstrb-wizard-add-terms>';
		echo '<p><label><strong>' . esc_html__('Checkbox label', 'vachr-short-term-rental-reservations') . '</strong><br><input type="text" name="vstrb_wizard_terms_label" class="widefat" value="' . esc_attr($terms_label) . '"></label></p>';
		echo '<p><button type="button" class="button button-primary" data-vstrb-add-terms data-added-text="' . esc_attr__('Terms checkbox will be added when you save the apartment.', 'vachr-short-term-rental-reservations') . '">' . esc_html__('Add terms checkbox', 'vachr-short-term-rental-reservations') . '</button> <span data-vstrb-terms-status></span></p>';
		echo '<p class="description">' . esc_html__('The link syntax is [link url="/terms"]Terms and Conditions[/link]. Replace the URL with your WordPress page link.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '</section>';
		echo '<div class="vstrb-unit-wizard__actions" hidden><button type="button" class="button" data-vstrb-wizard-previous>' . esc_html__('Previous step', 'vachr-short-term-rental-reservations') . '</button><span class="vstrb-unit-wizard__spacer"></span><button type="button" class="button button-primary" data-vstrb-wizard-next>' . esc_html__('Next step', 'vachr-short-term-rental-reservations') . '</button><button type="button" class="button button-primary" data-vstrb-wizard-save hidden>' . esc_html__('Save apartment', 'vachr-short-term-rental-reservations') . '</button></div>';
	}

	public static function render_advanced($post) {
		$instructions = get_post_meta($post->ID, '_vstrb_instructions', true);
		$instructions_i18n = get_post_meta($post->ID, '_vstrb_instructions_i18n', true);
		$description_i18n = get_post_meta($post->ID, '_vstrb_description_i18n', true);
		$amenities_i18n = get_post_meta($post->ID, '_vstrb_amenities_i18n', true);
		$bank_transfer_i18n = get_post_meta($post->ID, '_vstrb_bank_transfer_instructions_i18n', true);
		$instructions_template = get_post_meta($post->ID, '_vstrb_instructions_template_id', true);
		$description_template = get_post_meta($post->ID, '_vstrb_description_template_id', true);
		$amenities_template = get_post_meta($post->ID, '_vstrb_amenities_template_id', true);
		$bank_transfer_template = get_post_meta($post->ID, '_vstrb_bank_transfer_instructions_template_id', true);
		$content_placeholders = get_post_meta($post->ID, '_vstrb_content_placeholders', true);
		$departure_i18n = get_post_meta($post->ID, '_vstrb_departure_instructions_i18n', true);
		$departure_enabled = get_post_meta($post->ID, '_vstrb_departure_instructions_enabled', true);
		$send_enabled = get_post_meta($post->ID, '_vstrb_arrival_instructions_enabled', true);
		$send_days = get_post_meta($post->ID, '_vstrb_arrival_instructions_days_before', true);
		$public_lookup_code = get_post_meta($post->ID, '_vstrb_public_lookup_code', true);
		if ($public_lookup_code === '') {
			$public_code_base = sanitize_title(get_the_title($post));
			if ($public_code_base === '') $public_code_base = 'apartment';
			$public_code_suffix = '-' . (int) $post->ID;
			$public_lookup_code = substr($public_code_base, 0, max(1, 64 - strlen($public_code_suffix))) . $public_code_suffix;
		}
		$public_lookup_names = get_post_meta($post->ID, '_vstrb_public_lookup_names', true);
		$templates = self::get_content_templates();

		echo '<b>' . esc_html__('Guest-facing Apartment Content', 'vachr-short-term-rental-reservations') . '</b> ' . VSTRB_Docs_Page::help_link('multilingual-apartment-content', __('Guest-facing Apartment Content', 'vachr-short-term-rental-reservations'));
		echo '<div style="background:#fff;border:1px solid #dcdcde;border-left:4px solid #2271b1;padding:10px 12px;margin:8px 0 12px 0">';
		echo '<p style="margin:0 0 8px 0;color:#444">' . esc_html__('Choose a shared template for reusable descriptions, amenities, arrival instructions, and bank transfer instructions. Then fill only the apartment-specific overrides or private placeholders here.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<ol style="margin:0 0 8px 20px;color:#555">';
		echo '<li>' . esc_html__('Create or edit shared templates in Bookings -> Apartment Content.', 'vachr-short-term-rental-reservations') . '</li>';
		echo '<li>' . esc_html__('Assign a template below for this apartment.', 'vachr-short-term-rental-reservations') . '</li>';
		echo '<li>' . esc_html__('Add custom placeholders such as door_pin or wifi_password for values unique to this apartment.', 'vachr-short-term-rental-reservations') . '</li>';
		echo '<li>' . esc_html__('Fill language override text only when this apartment should differ from the shared template.', 'vachr-short-term-rental-reservations') . '</li>';
		echo '</ol>';
		echo '<p style="margin:0"><a class="button button-secondary" href="' . esc_url(admin_url('admin.php?page=vstrb-unit-content')) . '">' . esc_html__('Manage Apartment Content Templates', 'vachr-short-term-rental-reservations') . '</a></p>';
		echo '<p style="margin:12px 0 6px 0"><strong>' . esc_html__('Frontend shortcodes for this apartment', 'vachr-short-term-rental-reservations') . '</strong></p>';
		echo '<p style="margin:0 0 6px 0;color:#666">' . esc_html__('Use these examples on pages where you want to show the saved apartment content. Add language="CODE" to force a specific language.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<div style="background:#f6f7f7;border:1px solid #dcdcde;padding:8px;margin:0">';
		echo '<code style="display:block;margin-bottom:3px;user-select:all">' . esc_html(sprintf('[vstrb_unit_description unit="%d" language="cs"]', (int) $post->ID)) . '</code>';
		echo '<code style="display:block;margin-bottom:3px;user-select:all">' . esc_html(sprintf('[vstrb_unit_amenity_list unit="%d" language="cs"]', (int) $post->ID)) . '</code>';
		echo '<code style="display:block;margin-bottom:3px;user-select:all">' . esc_html(sprintf('[vstrb_unit_arrival_instructions unit="%d" language="cs"]', (int) $post->ID)) . '</code>';
		echo '<code style="display:block;margin-bottom:3px;user-select:all">' . esc_html(sprintf('[vstrb_unit_bank_transfer_instructions unit="%d" language="cs"]', (int) $post->ID)) . '</code>';
		$example_code = get_post_meta($post->ID, '_vstrb_public_lookup_code', true);
		$example_code = $example_code !== '' ? $example_code : 'blue-house';
		echo '<code style="display:block;margin-bottom:3px;user-select:all">' . esc_html(sprintf('[vstrb_unit_arrival_instructions_by_code code="%s" language="cs"]', $example_code)) . '</code>';
		echo '<code style="display:block;user-select:all">' . esc_html(sprintf('[vstrb_unit_arrival_instructions_by_reservation unit="%d" date_from_param="checkin" date_to_param="checkout" first_name_param="guest_first_name" last_name_param="guest_last_name" language="cs" available_days_before="1"]', (int) $post->ID)) . '</code>';
		echo '</div>';
		echo '</div>';
		echo '<details style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('External identification (optional)', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label><strong>' . esc_html__('Public apartment code', 'vachr-short-term-rental-reservations') . '</strong><br>' . wp_kses(self::field('_vstrb_public_lookup_code', $public_lookup_code, 'text', 'e.g. blue-house-123'), self::allowed_input_html()) . '</label></p>';
		echo '<p style="color:#666">' . esc_html__('The code is generated automatically from the accommodation name. Change it only when an external link requires a specific value.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<p><strong>' . esc_html__('External accommodation names / aliases', 'vachr-short-term-rental-reservations') . '</strong></p>';
		echo '<p style="color:#666;margin-top:0">' . esc_html__('One name per line. Used when an external channel sends its own accommodation name instead of your WordPress apartment title.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<p><textarea style="width:100%;min-height:90px" name="_vstrb_public_lookup_names" placeholder="Booking.com Apartment Name">' . esc_textarea($public_lookup_names) . '</textarea></p>';
		echo '</details>';
		self::render_content_placeholders($content_placeholders);

		echo '<details open style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Arrival Instructions', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label>' . esc_html__('Template', 'vachr-short-term-rental-reservations') . '<br>';
		self::render_template_select('_vstrb_instructions_template_id', $instructions_template, $templates);
		echo '</label></p>';
		echo '<p><label><input type="checkbox" name="_vstrb_arrival_instructions_enabled" value="1" ' . checked($send_enabled, 1, false) . '> ' . esc_html__('Email arrival instructions automatically before check-in', 'vachr-short-term-rental-reservations') . '</label></p>';
		echo '<p><label>' . esc_html__('Send days before arrival', 'vachr-short-term-rental-reservations') . '<br>' . wp_kses(self::field('_vstrb_arrival_instructions_days_before', ($send_days !== '' ? $send_days : '1'), 'number', '1'), self::allowed_input_html()) . '</label></p>';
		$requirement_value = (string) get_post_meta($post->ID, '_vstrb_arrival_instructions_requirement', true);
		echo '<p><label>' . esc_html__('Show instructions on the guest reservation page', 'vachr-short-term-rental-reservations') . '<br><select name="_vstrb_arrival_instructions_requirement">';
		echo '<option value="" ' . selected($requirement_value, '', false) . '>' . esc_html__('Use global setting', 'vachr-short-term-rental-reservations') . '</option>';
		foreach (VSTRB_Guest_Portal::arrival_requirement_options() as $req_key => $req_label) {
			echo '<option value="' . esc_attr($req_key) . '" ' . selected($requirement_value, $req_key, false) . '>' . esc_html($req_label) . '</option>';
		}
		echo '</select></label></p>';
		echo '<p><label><strong>' . esc_html__('Legacy / default text', 'vachr-short-term-rental-reservations') . '</strong><br><textarea style="width:100%;min-height:120px" name="_vstrb_instructions">' . esc_textarea($instructions) . '</textarea></label></p>';
		self::render_i18n_textareas('vstrb_instructions_i18n', $instructions_i18n, 5);
		echo '</details>';

		echo '<details style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Departure Instructions', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label><input type="checkbox" name="_vstrb_departure_instructions_enabled" value="1" ' . checked($departure_enabled, 1, false) . '> ' . esc_html__('Email departure instructions automatically on the day of departure', 'vachr-short-term-rental-reservations') . '</label></p>';
		echo '<p style="color:#666">' . esc_html__('By default the email is sent in the morning of the departure day (08:00 site time). The Pro module lets you change the day and time.', 'vachr-short-term-rental-reservations') . '</p>';
		self::render_i18n_textareas('vstrb_departure_instructions_i18n', $departure_i18n, 5);
		echo '</details>';

		echo '<details style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Apartment Description', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label>' . esc_html__('Template', 'vachr-short-term-rental-reservations') . '<br>';
		self::render_template_select('_vstrb_description_template_id', $description_template, $templates);
		echo '</label></p>';
		self::render_i18n_textareas('vstrb_description_i18n', $description_i18n, 5);
		echo '</details>';

		echo '<details style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Apartment Amenities Text', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label>' . esc_html__('Template', 'vachr-short-term-rental-reservations') . '<br>';
		self::render_template_select('_vstrb_amenities_template_id', $amenities_template, $templates);
		echo '</label></p>';
		self::render_i18n_textareas('vstrb_amenities_i18n', $amenities_i18n, 4);
		echo '</details>';

		echo '<details open style="margin:10px 0;padding:10px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Bank Transfer Instructions', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label>' . esc_html__('Template', 'vachr-short-term-rental-reservations') . '<br>';
		self::render_template_select('_vstrb_bank_transfer_instructions_template_id', $bank_transfer_template, $templates);
		echo '</label></p>';
		echo '<p style="color:#666">' . esc_html__('Shown to guests after choosing bank transfer. Use {{payment_amount}} and {{payment_currency}} for the amount and currency, {{reservation_id}} for the reservation ID, {{payment_reference}} for the full payment reference, and {{invoice_number}} when an invoice has been issued. Account placeholders include {{iban}}, {{account_number}}, {{bank_account}}, and {{account_country}}.', 'vachr-short-term-rental-reservations') . '</p>';
		self::render_i18n_textareas('vstrb_bank_transfer_instructions_i18n', $bank_transfer_i18n, 5);
		echo '</details>';
		echo '<p style="color:#666">'.esc_html__('Use the Amenities section in Basic Apartment Settings for the translated amenity list.', 'vachr-short-term-rental-reservations').'</p>';

		echo '<hr/><h3>' . esc_html__('Contact Fields', 'vachr-short-term-rental-reservations') . '</h3>';
		self::render_contacts($post);
		echo '<hr/><h3>' . esc_html__('iCal Sync', 'vachr-short-term-rental-reservations') . ' ' . VSTRB_Docs_Page::help_link('ical-sync', __('iCal Sync', 'vachr-short-term-rental-reservations')) . '</h3>';
		self::render_ical($post);
	}

	public static function render_pricing($post, $is_first_unit = false) {
		$mode = get_post_meta($post->ID, '_vstrb_price_mode', true) ?: 'per_unit_night';
		$basic_discount_min_nights = get_post_meta($post->ID, '_vstrb_basic_discount_min_nights', true);
		$basic_discount_percent = get_post_meta($post->ID, '_vstrb_basic_discount_percent', true);
		$stored_free_child_age = get_post_meta($post->ID, '_vstrb_free_accommodation_child_age', true);
		$free_accommodation_child_age = $stored_free_child_age === '' ? 18 : min(18, max(0, (int) $stored_free_child_age));
		$payment_schedule_mode = (string) get_post_meta($post->ID, '_vstrb_payment_schedule_mode', true);
		if (!in_array($payment_schedule_mode, ['inherit', 'custom', 'disabled'], true)) $payment_schedule_mode = 'inherit';
		$payment_schedule_rules = VSTRB_Payment_Schedule::sanitize_rules(get_post_meta($post->ID, '_vstrb_payment_schedule_rules', true));
		$pppn = get_post_meta($post->ID, '_vstrb_price_per_person_night', true);
		$pun  = get_post_meta($post->ID, '_vstrb_price_per_unit_night', true);
		$per_stay = get_post_meta($post->ID, '_vstrb_price_per_stay', true);
		$per_person = get_post_meta($post->ID, '_vstrb_price_per_person', true);


		echo '<p><label><strong>'.esc_html__('Price mode', 'vachr-short-term-rental-reservations').'</strong></label><br/>';
		echo '<select name="_vstrb_price_mode" style="width:100%">';
		$opts = [
			'per_unit_night' => esc_html__('Price per unit / night', 'vachr-short-term-rental-reservations'),
			'per_person_night' => esc_html__('Price per person / night', 'vachr-short-term-rental-reservations'),
			'per_stay' => esc_html__('Price per stay (one-time)', 'vachr-short-term-rental-reservations'),
			'per_person' => esc_html__('Price per person (one-time)', 'vachr-short-term-rental-reservations'),
		];
		foreach ($opts as $k=>$lab) {
			printf('<option value="%s" %s>%s</option>', esc_attr($k), selected($mode,$k,false), esc_html($lab));
		}
		echo '</select></p>';

		$currencies = array_map('trim', explode(',', get_option('vstrb_available_currencies', 'EUR')));
		$currencies = array_values(array_filter(array_unique(array_map('strtoupper', $currencies))));
		if (!$currencies) $currencies = ['EUR'];
		if ($is_first_unit) {
			$base_currency = strtoupper(trim((string) get_option('vstrb_base_currency', $currencies[0])));
			$posted_base_currency = strtoupper(trim(sanitize_text_field(wp_unslash($_POST['vstrb_wizard_base_currency'] ?? ''))));
			if (in_array($posted_base_currency, self::wizard_currency_catalog(), true)) {
				$base_currency = $posted_base_currency;
				// While the wizard is open, services must use the selected base currency too.
				$currencies = [$base_currency];
			}
			if (!in_array($base_currency, $currencies, true)) {
				$base_currency = $currencies[0];
			}
			echo '<p><label><strong>' . esc_html__('Base Currency', 'vachr-short-term-rental-reservations') . '</strong><br/><select name="vstrb_wizard_base_currency">';
			$currency_options = array_values(array_unique(array_merge($currencies, self::wizard_currency_catalog())));
			foreach ($currency_options as $currency) {
				echo '<option value="' . esc_attr($currency) . '" ' . selected($base_currency, $currency, false) . '>' . esc_html($currency) . '</option>';
			}
			echo '</select></label></p>';
			echo '<p class="description">' . esc_html__('Reference currency used for automatic conversion.', 'vachr-short-term-rental-reservations') . '</p>';
		}
		echo '<div data-vstrb-currency-list data-currencies="' . esc_attr(implode(',', $currencies)) . '">';
		foreach ($currencies as $c) {
			$c_pppn = get_post_meta($post->ID, '_vstrb_price_per_person_night_' . $c, true);
			$c_pun  = get_post_meta($post->ID, '_vstrb_price_per_unit_night_' . $c, true);
			$c_per_stay = get_post_meta($post->ID, '_vstrb_price_per_stay_' . $c, true);
			$c_per_person = get_post_meta($post->ID, '_vstrb_price_per_person_' . $c, true);
			$c_refundable_deposit = get_post_meta($post->ID, '_vstrb_refundable_deposit_' . $c, true);

			echo '<div class="vstrb-currency-pricing" data-currency="' . esc_attr($c) . '" style="background:#f9f9f9;padding:10px;margin-bottom:10px;border:1px solid #ddd;">';
			echo '<h4>' . sprintf(
				/* translators: %s: currency code */
				esc_html__('Prices in %s', 'vachr-short-term-rental-reservations'), 
				esc_html($c)
			) . '</h4>';
			echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">';
			echo '<p data-vstrb-price-field="per_person_night"><label><strong>'.esc_html__('Price per person / night', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
				 wp_kses(self::field('_vstrb_price_per_person_night_'.$c, $c_pppn, 'number', 'e.g. 35'), self::allowed_input_html()).'</p>';
			echo '<p data-vstrb-price-field="per_unit_night"><label><strong>'.esc_html__('Price per unit / night', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
				 wp_kses(self::field('_vstrb_price_per_unit_night_'.$c, $c_pun, 'number', 'e.g. 120'), self::allowed_input_html()).'</p>';
			echo '<p data-vstrb-price-field="per_stay"><label><strong>'.esc_html__('Price per stay (one-time)', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
				 wp_kses(self::field('_vstrb_price_per_stay_'.$c, $c_per_stay, 'number', 'e.g. 500'), self::allowed_input_html()).'</p>';
			echo '<p data-vstrb-price-field="per_person"><label><strong>'.esc_html__('Price per person (one-time)', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
				 wp_kses(self::field('_vstrb_price_per_person_'.$c, $c_per_person, 'number', 'e.g. 50'), self::allowed_input_html()).'</p>';
			echo '</div>';
			echo '<details class="vstrb-price-advanced"><summary>' . esc_html__('Refundable deposit (optional)', 'vachr-short-term-rental-reservations') . '</summary><p><label><strong>'.esc_html__('Refundable deposit (per stay)', 'vachr-short-term-rental-reservations').'</strong></label><br/>'.
				 wp_kses(self::field('_vstrb_refundable_deposit_'.$c, $c_refundable_deposit, 'number', 'e.g. 200'), self::allowed_input_html()).'</p></details>';
			echo '</div>';
		}
		echo '</div>';
		echo '<div class="vstrb-wizard-inline-add"><div><strong>' . esc_html__('Add another currency', 'vachr-short-term-rental-reservations') . '</strong><span>' . esc_html__('Enter a three-letter currency code, for example USD or GBP.', 'vachr-short-term-rental-reservations') . '</span></div><div class="vstrb-wizard-inline-add__controls"><input type="text" maxlength="3" data-vstrb-new-currency placeholder="USD"><button type="button" class="button" data-vstrb-add-currency><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__('Add currency', 'vachr-short-term-rental-reservations') . '</button></div><input type="hidden" name="vstrb_wizard_currencies" value="' . esc_attr(implode(',', $currencies)) . '"><p class="vstrb-wizard-inline-error" data-vstrb-currency-error hidden>' . esc_html__('Enter a new three-letter currency code.', 'vachr-short-term-rental-reservations') . '</p></div>';

		echo '<div class="vstrb-basic-discount">';
		echo '<div><strong>' . esc_html__('Basic long-stay discount', 'vachr-short-term-rental-reservations') . '</strong><p>' . esc_html__('Optionally offer one percentage discount when a reservation reaches a minimum number of nights. Leave both fields empty or set both to zero for no discount.', 'vachr-short-term-rental-reservations') . '</p></div>';
		echo '<input type="hidden" name="vstrb_basic_discount_present" value="1">';
		echo '<div class="vstrb-basic-discount__fields"><label>' . esc_html__('Apply from (nights)', 'vachr-short-term-rental-reservations') . '<input type="number" min="0" step="1" name="_vstrb_basic_discount_min_nights" value="' . esc_attr($basic_discount_min_nights) . '" placeholder="7"></label><label>' . esc_html__('Discount (%)', 'vachr-short-term-rental-reservations') . '<input type="number" min="0" max="100" step="0.1" name="_vstrb_basic_discount_percent" value="' . esc_attr($basic_discount_percent) . '" placeholder="10"></label></div>';
		echo '</div>';
		echo '<div class="vstrb-basic-discount" style="margin-top:12px"><div><strong>' . esc_html__('Children not charged for accommodation', 'vachr-short-term-rental-reservations') . '</strong><p>' . esc_html__('Children up to and including the selected age are excluded from accommodation guest pricing. They still count toward capacity and services. Enter 18 to disable this rule; enter 0 to exclude infants only.', 'vachr-short-term-rental-reservations') . '</p></div><label>' . esc_html__('Free accommodation age limit', 'vachr-short-term-rental-reservations') . '<input type="number" min="0" max="18" step="1" name="_vstrb_free_accommodation_child_age" value="' . esc_attr($free_accommodation_child_age) . '"></label></div>';
		echo '<div class="vstrb-basic-discount" style="margin-top:12px"><div><strong>' . esc_html__('Extra guest fee', 'vachr-short-term-rental-reservations') . '</strong> ' . VSTRB_Docs_Page::help_link('extra-guest-fee', __('Extra guest fee', 'vachr-short-term-rental-reservations')) . '<p>' . esc_html__('Optionally include a number of guests in the base price and charge a fee per night for each additional guest. Children covered by the free accommodation age limit above are not charged. The maximum number of guests is set by the apartment capacity. Leave the included guests empty or zero for no fee.', 'vachr-short-term-rental-reservations') . '</p></div>';
		echo '<div class="vstrb-basic-discount__fields"><label>' . esc_html__('Guests included in the price', 'vachr-short-term-rental-reservations') . '<input type="number" min="0" step="1" name="_vstrb_included_guests" value="' . esc_attr(get_post_meta($post->ID, '_vstrb_included_guests', true)) . '" placeholder="2"></label>';
		foreach ($currencies as $c) {
			echo '<label>' . esc_html(sprintf(
				/* translators: %s: currency code */
				__('Fee per extra guest / night (%s)', 'vachr-short-term-rental-reservations'),
				$c
			)) . '<input type="number" min="0" step="0.01" name="_vstrb_extra_guest_fee_' . esc_attr($c) . '" value="' . esc_attr(get_post_meta($post->ID, '_vstrb_extra_guest_fee_' . $c, true)) . '" placeholder="10"></label>';
		}
		echo '</div></div>';
		$occ_type = (string) get_post_meta($post->ID, '_vstrb_occupancy_discount_type', true);
		$occ_tiers = get_post_meta($post->ID, '_vstrb_occupancy_discount_tiers', true);
		$occ_tiers = is_array($occ_tiers) ? $occ_tiers : [];
		$occ_capacity = max(1, (int) get_post_meta($post->ID, '_vstrb_capacity', true));
		echo '<details style="margin:12px 0;padding:12px;border:1px solid #dcdcde;background:#fff"' . ($occ_type !== '' ? ' open' : '') . '><summary><strong>' . esc_html__('Discount by number of guests', 'vachr-short-term-rental-reservations') . '</strong> ' . VSTRB_Docs_Page::help_link('discount-by-guests', __('Discount by number of guests', 'vachr-short-term-rental-reservations')) . '</summary>';
		echo '<div><p>' . esc_html__('Set the discount for each number of guests below the apartment capacity. The value is the total discount for that guest count (fixed amount per night, or percent of the accommodation price), so it does not have to be linear. Leave empty for no discount. Not applied to per-person price modes. After changing the capacity, save the apartment to update the rows.', 'vachr-short-term-rental-reservations') . '</p></div>';
		echo '<div class="vstrb-basic-discount__fields"><label>' . esc_html__('Discount type', 'vachr-short-term-rental-reservations') . '<select name="_vstrb_occupancy_discount_type">';
		foreach (['' => __('None', 'vachr-short-term-rental-reservations'), 'amount' => __('Fixed amount per night', 'vachr-short-term-rental-reservations'), 'percent' => __('Percent', 'vachr-short-term-rental-reservations')] as $k => $lab) {
			echo '<option value="' . esc_attr($k) . '" ' . selected($occ_type, $k, false) . '>' . esc_html($lab) . '</option>';
		}
		echo '</select></label></div>';
		if ($occ_capacity > 1) {
			$hide = static function ($col) use ($occ_type) {
				return $occ_type === $col ? '' : ' style="display:none"';
			};
			echo '<table class="widefat striped" data-vstrb-occ-table style="margin-top:8px;' . ($occ_type === '' ? 'display:none' : '') . '"><thead><tr><th>' . esc_html__('Guests', 'vachr-short-term-rental-reservations') . '</th><th data-vstrb-occ-col="percent"' . $hide('percent') . '>' . esc_html__('Percent (%)', 'vachr-short-term-rental-reservations') . '</th>';
			foreach ($currencies as $c) {
				echo '<th data-vstrb-occ-col="amount"' . $hide('amount') . '>' . esc_html($c) . ' / ' . esc_html__('night', 'vachr-short-term-rental-reservations') . '</th>';
			}
			echo '</tr></thead><tbody>';
			for ($n = 1; $n < $occ_capacity; $n++) {
				$tier = isset($occ_tiers[$n]) && is_array($occ_tiers[$n]) ? $occ_tiers[$n] : [];
				echo '<tr><td>' . (int) $n . '</td><td data-vstrb-occ-col="percent"' . $hide('percent') . '><input type="number" min="0" max="100" step="0.1" name="_vstrb_occupancy_tiers[' . (int) $n . '][percent]" value="' . esc_attr($tier['percent'] ?? '') . '"></td>';
				foreach ($currencies as $c) {
					echo '<td data-vstrb-occ-col="amount"' . $hide('amount') . '><input type="number" min="0" step="0.01" name="_vstrb_occupancy_tiers[' . (int) $n . '][amount][' . esc_attr($c) . ']" value="' . esc_attr($tier['amount'][$c] ?? '') . '"></td>';
				}
				echo '</tr>';
			}
			echo '</tbody></table>';
			echo '<script>(function(){var s=document.querySelector("select[name=_vstrb_occupancy_discount_type]"),t=document.querySelector("[data-vstrb-occ-table]");if(!s||!t)return;function u(){t.style.display=s.value?"":"none";t.querySelectorAll("[data-vstrb-occ-col]").forEach(function(e){e.style.display=e.getAttribute("data-vstrb-occ-col")===s.value?"":"none";});}s.addEventListener("change",u);})();</script>';
		}
		echo '</details>';
		echo '<details style="margin:12px 0;padding:12px;border:1px solid #dcdcde;background:#fff"><summary><strong>' . esc_html__('Advance payment rules', 'vachr-short-term-rental-reservations') . '</strong></summary>';
		echo '<p><label>' . esc_html__('Schedule for this apartment', 'vachr-short-term-rental-reservations') . '<br><select name="_vstrb_payment_schedule_mode" style="width:100%"><option value="inherit" ' . selected($payment_schedule_mode, 'inherit', false) . '>' . esc_html__('Use global payment schedule', 'vachr-short-term-rental-reservations') . '</option><option value="custom" ' . selected($payment_schedule_mode, 'custom', false) . '>' . esc_html__('Use custom rules', 'vachr-short-term-rental-reservations') . '</option><option value="disabled" ' . selected($payment_schedule_mode, 'disabled', false) . '>' . esc_html__('Disable advance payments (full amount)', 'vachr-short-term-rental-reservations') . '</option></select></label></p>';
		VSTRB_Payment_Schedule::render_editor('_vstrb_payment_schedule_rules', $payment_schedule_rules, 'vstrb-apartment-payment-schedule-' . (int) $post->ID);
		echo '<p class="description">' . esc_html__('Custom rules apply to card, bank transfer, cash, and manual payments. The global schedule is configured under Bookings → Settings → Payments.', 'vachr-short-term-rental-reservations') . '</p></details>';
		echo '<div class="vstrb-advanced-pricing-link"><div><strong>' . esc_html__('Need advanced pricing policies?', 'vachr-short-term-rental-reservations') . '</strong><p>' . esc_html__('Configure seasons, weekends, holidays, date ranges, surcharges, and additional discounts in the full pricing section.', 'vachr-short-term-rental-reservations') . '</p></div><a class="button button-secondary" target="_blank" rel="noopener noreferrer" href="' . esc_url(add_query_arg(['page' => 'vstrb-rates', 'unit_id' => (int) $post->ID], admin_url('admin.php'))) . '">' . esc_html__('Open advanced pricing', 'vachr-short-term-rental-reservations') . '</a></div>';
	}

	public static function render_services($post) {
		global $wpdb;
		$t = VSTRB_DB::tables();

		$cache_key_all_services = 'vstrb_cpt_services_all';
		$all_services = wp_cache_get($cache_key_all_services, 'vstrb_cpt');
		if (false === $all_services) {
			$all_services = $wpdb->get_results("SELECT * FROM {$t['services']} WHERE is_active=1 ORDER BY sort_order ASC, name ASC");
			wp_cache_set($cache_key_all_services, $all_services, 'vstrb_cpt', 300);
		}
		$service_labels = [];
		$service_global_labels = [];
		$service_ids = array_values(array_filter(array_map('intval', wp_list_pluck((array) $all_services, 'id'))));
		$admin_lang = self::normalize_language_code(function_exists('get_user_locale') ? get_user_locale() : get_locale());
		if ($service_ids) {
			$placeholders = implode(',', array_fill(0, count($service_ids), '%d'));
			$label_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT service_id, meta_value, locale FROM {$t['service_meta']} WHERE meta_key IN ('label','name') AND service_id IN ({$placeholders})",
					...$service_ids
				),
				ARRAY_A
			);
			foreach ((array) $label_rows as $label_row) {
				$service_id = (int) ($label_row['service_id'] ?? 0);
				$label = sanitize_text_field((string) ($label_row['meta_value'] ?? ''));
				$label_lang = self::normalize_language_code($label_row['locale'] ?? '');
				if ($service_id <= 0 || $label === '') continue;
				if ($admin_lang !== '' && $label_lang === $admin_lang && !isset($service_labels[$service_id])) {
					$service_labels[$service_id] = $label;
				} elseif ($label_lang === '' && !isset($service_global_labels[$service_id])) {
					$service_global_labels[$service_id] = $label;
				}
			}
		}
		// Get dictionary of unit services keyed by service_id and currency
		$cache_key_unit_services = 'vstrb_cpt_unit_services_' . (int) $post->ID;
		$unit_services_raw = wp_cache_get($cache_key_unit_services, 'vstrb_cpt');
		if (false === $unit_services_raw) {
			$unit_services_raw = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t['unit_services']} WHERE unit_id=%d", $post->ID));
			wp_cache_set($cache_key_unit_services, $unit_services_raw, 'vstrb_cpt', 300);
		}
		$my_services = [];
		foreach ($unit_services_raw as $us) {
			$my_services[$us->service_id][$us->currency] = $us;
		}

		$currencies = array_map('trim', explode(',', get_option('vstrb_available_currencies', 'EUR')));
		$pricing_options = self::get_service_pricing_types();
		$unit_service_tax = get_post_meta($post->ID, '_vstrb_service_tax', true);
		$unit_service_tax = is_array($unit_service_tax) ? $unit_service_tax : [];

		echo '<p style="color:#666">'.esc_html__('Select services available for this unit. You can override price or make them mandatory.', 'vachr-short-term-rental-reservations').'</p>';
		$service_presets = [
			['Cleaning', 'CLEANING', 'per_stay'], ['Bed Linen', 'LINEN', 'per_stay'], ['Towels', 'TOWELS', 'per_stay'], ['Parking', 'PARKING', 'per_stay'],
			['Breakfast', 'BREAKFAST', 'per_person_night'], ['Sauna', 'SAUNA', 'per_stay'], ['Late Check-out', 'LATE_CHECKOUT', 'per_stay'], ['Pet Fee', 'PET_FEE', 'per_stay'],
			['Bike Rental', 'BIKE_RENTAL', 'per_night'], ['Airport Shuttle', 'SHUTTLE', 'per_stay'], ['Extra Bed', 'EXTRA_BED', 'per_night'], ['EV Charging', 'EV_CHARGE', 'per_stay'],
			['Tourist Tax (France, unclassified)', 'TOURIST_TAX_FR', 'percent_person_night'],
		];
		echo '<p><button type="button" class="button button-secondary" data-vstrb-open-template-modal="service">' . esc_html__('Add Services', 'vachr-short-term-rental-reservations') . '</button></p>';
		echo '<div class="vstrb-admin-modal vstrb-wizard-template-modal" data-vstrb-template-modal="service" hidden><div class="vstrb-admin-modal__dialog" role="dialog" aria-modal="true" aria-label="' . esc_attr__('Choose a service template', 'vachr-short-term-rental-reservations') . '"><button type="button" class="vstrb-admin-modal__close" data-vstrb-close-template-modal aria-label="' . esc_attr__('Close', 'vachr-short-term-rental-reservations') . '">&times;</button><h2>' . esc_html__('Choose a service template', 'vachr-short-term-rental-reservations') . '</h2><div class="vstrb-wizard-template-list">';
		foreach ($service_presets as $preset) {
			// Preset labels share the translations used by the Services settings page.
			$preset_label = __($preset[0], 'vachr-short-term-rental-reservations'); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			echo '<button type="button" class="button" data-vstrb-use-template="service" data-name="' . esc_attr($preset_label) . '" data-code="' . esc_attr($preset[1]) . '" data-pricing-type="' . esc_attr($preset[2]) . '">' . esc_html($preset_label) . '</button>';
		}
		echo '</div></div></div>';
		echo '<div class="vstrb-wizard-catalog-add" data-vstrb-catalog-add="service">';
		echo '<strong>' . esc_html__('Add a new service', 'vachr-short-term-rental-reservations') . '</strong><p class="description">' . esc_html__('The service will be added to the shared catalog and selected for this apartment after saving.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<div class="vstrb-wizard-catalog-add__fields"><label>' . esc_html__('Service name', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-name placeholder="' . esc_attr__('e.g. Breakfast', 'vachr-short-term-rental-reservations') . '"></label><label>' . esc_html__('System name', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-code placeholder="BREAKFAST"></label><label>' . esc_html__('Description', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-description placeholder="' . esc_attr__('Optional description', 'vachr-short-term-rental-reservations') . '"></label><label>' . esc_html__('Pricing Type', 'vachr-short-term-rental-reservations') . '<select data-vstrb-item-type>';
		foreach ($pricing_options as $key => $label) {
			echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>';
		}
		echo '</select></label><label>' . esc_html__('Default Price', 'vachr-short-term-rental-reservations') . '<input type="number" min="0" step="0.01" data-vstrb-item-price value="0"></label><button type="button" class="button" data-vstrb-add-catalog-item><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__('Add Services', 'vachr-short-term-rental-reservations') . '</button></div><div class="vstrb-wizard-new-items" data-vstrb-new-items></div><p class="vstrb-wizard-inline-error" data-vstrb-item-error hidden>' . esc_html__('Enter a name before adding the item.', 'vachr-short-term-rental-reservations') . '</p></div>';

		if (!$all_services) echo '<p>'.esc_html__('No active services defined yet. Add one above to include it in this apartment.', 'vachr-short-term-rental-reservations').'</p>';

		echo '<table class="widefat striped" data-vstrb-service-currency-table data-vstrb-services-table>';
		echo '<thead><tr>
			<th style="width:30px;"><input type="checkbox" onclick="jQuery(\'.vstrb-svc-cb\').prop(\'checked\',this.checked)"></th>
			<th>'.esc_html__('Service', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('System name', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('Description', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('Currency', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('Default Price', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('Custom Price', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('Pricing Type', 'vachr-short-term-rental-reservations').'</th>
			<th>'.esc_html__('Mode', 'vachr-short-term-rental-reservations').'</th>
		</tr></thead><tbody>';

		foreach ($all_services as $s) {
			// Service labels are stored in the catalog metadata; fall back to the seeded gettext name.
			$service_name = $service_labels[(int) $s->id] ?? ($service_global_labels[(int) $s->id] ?? __($s->name, 'vachr-short-term-rental-reservations'));
			$row_span = count($currencies);
			$first_c = true;
			foreach ($currencies as $c) {
				$has = isset($my_services[$s->id][$c]);
				$us = $has ? $my_services[$s->id][$c] : null;
				$checked = $has ? 'checked' : '';
				
				// Custom Price
				$cust_price = ($has && !is_null($us->price_override)) ? (float)$us->price_override : '';
				
				// Custom Pricing Type
				$cust_pricing_type = ($has && !empty($us->pricing_type)) ? $us->pricing_type : '';

				// Optional/Mandatory
				$is_opt = ($has && isset($us->is_optional)) ? (int)$us->is_optional : (isset($s->is_optional) ? (int)$s->is_optional : 1); 

				// Default Price from service meta
				$cache_key_def_price = 'vstrb_cpt_service_price_' . (int) $s->id . '_' . $c;
				$def_price = wp_cache_get($cache_key_def_price, 'vstrb_cpt');
				if (false === $def_price) {
					$def_price = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$t['service_meta']} WHERE service_id=%d AND meta_key=%s", $s->id, 'price_' . $c));
					wp_cache_set($cache_key_def_price, $def_price, 'vstrb_cpt', 300);
				}

				echo '<tr data-vstrb-service-currency-row="' . esc_attr($c) . '">';
				if ($first_c) {
					echo '<td rowspan="'.(int)$row_span.'"><input type="checkbox" class="vstrb-svc-cb" name="vstrb_services['.(int)$s->id.'][enable]" value="1" '.esc_attr(isset($my_services[$s->id])?'checked':'').'></td>';
					echo '<td rowspan="'.(int)$row_span.'"><strong>'.esc_html($service_name).'</strong></td>';
					echo '<td rowspan="'.(int)$row_span.'"><code>'.esc_html($s->code).'</code></td>';
					echo '<td rowspan="'.(int)$row_span.'">'.esc_html($s->description ?? '').'</td>';
				}
				echo '<td><strong data-vstrb-service-currency-code>'.esc_html($c).'</strong></td>';
				echo '<td>'.esc_html($def_price ?: 0).' <small>('.esc_html($pricing_options[$s->pricing_type] ?? $s->pricing_type).')</small></td>';
				echo '<td><input type="number" step="0.01" name="vstrb_services['.(int)$s->id.']['.esc_attr($c).'][price]" value="'.esc_attr($cust_price).'" placeholder="'.esc_attr($def_price ?: 0).'" style="width:80px"></td>';
				echo '<td>
					<select name="vstrb_services['.(int)$s->id.']['.esc_attr($c).'][pricing_type]" style="width:100%;min-width:0;max-width:100%;box-sizing:border-box;text-overflow:ellipsis">
						<option value="">-- ' . esc_html__('Default', 'vachr-short-term-rental-reservations') . ' --</option>';
				foreach ($pricing_options as $pk => $pv) {
					printf('<option value="%s" %s>%s</option>', esc_attr($pk), selected($cust_pricing_type, $pk, false), esc_html($pv));
				}
				echo '</select>
				</td>';
				echo '<td>
					<select name="vstrb_services['.(int)$s->id.']['.esc_attr($c).'][optional]">
						<option value="1" '.selected($is_opt,1,false).'>'.esc_html__('Optional', 'vachr-short-term-rental-reservations').'</option>
						<option value="0" '.selected($is_opt,0,false).'>'.esc_html__('Mandatory', 'vachr-short-term-rental-reservations').'</option>
					</select>
				</td>';
				echo '</tr>';
				$first_c = false;
			}
			$tax_row_visible = false;
			foreach ($currencies as $c) {
				$row_type = isset($my_services[$s->id][$c]) && !empty($my_services[$s->id][$c]->pricing_type) ? $my_services[$s->id][$c]->pricing_type : $s->pricing_type;
				if ($row_type === 'percent_person_night') $tax_row_visible = true;
			}
			$tax_vals = $unit_service_tax[(int) $s->id] ?? [];
			$tax_name = 'vstrb_service_tax[' . (int) $s->id . ']';
			$tax_label = 'style="display:flex;flex-direction:column;gap:4px;font-weight:600"';
			$tax_input = 'style="width:110px"';
			echo '<tr data-vstrb-tax-row="' . (int) $s->id . '" data-vstrb-tax-default="' . esc_attr($s->pricing_type) . '"' . ($tax_row_visible ? '' : ' hidden') . '><td></td><td colspan="8" style="padding-bottom:14px">';
			echo '<strong>' . esc_html__('Percentage tax formula', 'vachr-short-term-rental-reservations') . '</strong> ' . VSTRB_Docs_Page::help_link('tourist-tax', __('Tourist Tax', 'vachr-short-term-rental-reservations'));
			echo '<div style="display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end;margin-top:8px">';
			echo '<label ' . $tax_label . '>' . esc_html__('% of nightly price', 'vachr-short-term-rental-reservations') . '<input type="number" step="0.01" min="0" name="' . esc_attr($tax_name) . '[percent]" value="' . esc_attr($tax_vals['percent'] ?? '') . '" placeholder="4.5" ' . $tax_input . '></label>';
			foreach ($currencies as $c) {
				/* translators: %s: currency code */
				echo '<label ' . $tax_label . '>' . sprintf(esc_html__('Cap per person/night (%s)', 'vachr-short-term-rental-reservations'), esc_html($c)) . '<input type="number" step="0.01" min="0" name="' . esc_attr($tax_name) . '[cap][' . esc_attr($c) . ']" value="' . esc_attr($tax_vals['cap'][$c] ?? '') . '" placeholder="1.80" ' . $tax_input . '></label>';
			}
			echo '<label ' . $tax_label . '>' . esc_html__('Surcharge after cap (%)', 'vachr-short-term-rental-reservations') . '<input type="number" step="0.01" min="0" name="' . esc_attr($tax_name) . '[surcharge]" value="' . esc_attr($tax_vals['surcharge'] ?? '') . '" placeholder="10" ' . $tax_input . '></label>';
			echo '<label style="display:flex;align-items:center;gap:6px;min-height:30px"><input type="checkbox" name="' . esc_attr($tax_name) . '[adults_only]" value="1" ' . checked(($tax_vals['adults_only'] ?? '1') !== '0', true, false) . '> ' . esc_html__('Adults only (under 18 exempt)', 'vachr-short-term-rental-reservations') . '</label>';
			echo '</div>';
			echo '<p class="description" style="margin:8px 0 0">' . esc_html__('Tax per person and night = % of (nightly price / number of guests), limited by the cap, then increased by the surcharge. Empty fields use 4.5 %, cap 1.80, +10 % (French tourist tax for unclassified rentals).', 'vachr-short-term-rental-reservations') . '</p></td></tr>';
		}
		echo '</tbody></table>';
		echo '<input type="hidden" name="vstrb_service_tax_present" value="1">';
		self::add_inline_admin_script("(function(){var t=document.querySelector('[data-vstrb-services-table]');if(!t)return;Array.prototype.forEach.call(t.querySelectorAll('[data-vstrb-tax-row]'),function(row){var id=row.getAttribute('data-vstrb-tax-row'),def=row.getAttribute('data-vstrb-tax-default');var sels=t.querySelectorAll('select[name^=\"vstrb_services['+id+']\"][name$=\"[pricing_type]\"]');function u(){var on=false;Array.prototype.forEach.call(sels,function(s){if((s.value||def)==='percent_person_night')on=true;});row.hidden=!on;}Array.prototype.forEach.call(sels,function(s){s.addEventListener('change',u);});});})();");
		self::render_guest_discount_rules($post, $all_services, $service_labels, $service_global_labels);
	}

	private static function render_guest_discount_rules($post, $all_services, $service_labels, $service_global_labels) {
		$rules = VSTRB_Booking_Service::guest_discount_rules($post->ID);
		$per_person_services = [];
		foreach ((array) $all_services as $s) {
			if (in_array($s->pricing_type, ['per_person', 'per_person_night', 'percent_person_night'], true) || $s->code === 'TOURIST_TAX') {
				$per_person_services[(int) $s->id] = $service_labels[(int) $s->id] ?? ($service_global_labels[(int) $s->id] ?? __($s->name, 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			}
		}
		$render_row = static function ($index, $rule) use ($per_person_services) {
			$type = ($rule['type'] ?? 'age') === 'disabled' ? 'disabled' : 'age';
			$selected = array_map('intval', (array) ($rule['service_ids'] ?? []));
			$name = 'vstrb_guest_rules[' . $index . ']';
			echo '<tr class="vstrb-guest-rule-row">';
			echo '<td><select name="' . esc_attr($name) . '[type]" data-vstrb-guest-rule-type><option value="age"' . selected($type, 'age', false) . '>' . esc_html__('Child by age', 'vachr-short-term-rental-reservations') . '</option><option value="disabled"' . selected($type, 'disabled', false) . '>' . esc_html__('Disabled guest', 'vachr-short-term-rental-reservations') . '</option></select></td>';
			echo '<td><span data-vstrb-guest-rule-ages' . ($type === 'disabled' ? ' hidden' : '') . '><input type="number" min="0" max="17" name="' . esc_attr($name) . '[age_from]" value="' . esc_attr($rule['age_from'] ?? 0) . '" style="width:60px"> – <input type="number" min="0" max="17" name="' . esc_attr($name) . '[age_to]" value="' . esc_attr($rule['age_to'] ?? 17) . '" style="width:60px"></span></td>';
			echo '<td><input type="number" min="0" max="100" step="0.1" name="' . esc_attr($name) . '[percent]" value="' . esc_attr($rule['percent'] ?? 100) . '" style="width:80px"> %</td>';
			echo '<td><select multiple size="3" name="' . esc_attr($name) . '[service_ids][]" style="min-width:180px">';
			foreach ($per_person_services as $sid => $label) {
				echo '<option value="' . (int) $sid . '"' . selected(in_array($sid, $selected, true), true, false) . '>' . esc_html($label) . '</option>';
			}
			echo '</select></td>';
			echo '<td><button type="button" class="button" data-vstrb-remove-guest-rule>' . esc_html__('Remove', 'vachr-short-term-rental-reservations') . '</button></td>';
			echo '</tr>';
		};

		echo '<h3 style="margin-top:24px">' . esc_html__('Discounts for children and disabled guests', 'vachr-short-term-rental-reservations') . ' ' . VSTRB_Docs_Page::help_link('tourist-tax', __('Tourist Tax', 'vachr-short-term-rental-reservations')) . '</h3>';
		echo '<p style="color:#666">' . esc_html__('Reduce the price of per-person services (for example the tourist tax) for children of a given age or for disabled guests. 100 % means the guest does not pay. Leave the service selection empty to apply the rule to every per-person service. When several rules match, the highest discount is used.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<input type="hidden" name="vstrb_guest_rules_present" value="1">';
		echo '<table class="widefat striped" data-vstrb-guest-rules><thead><tr><th>' . esc_html__('Guest', 'vachr-short-term-rental-reservations') . '</th><th>' . esc_html__('Age from – to', 'vachr-short-term-rental-reservations') . '</th><th>' . esc_html__('Discount', 'vachr-short-term-rental-reservations') . '</th><th>' . esc_html__('Applies to services', 'vachr-short-term-rental-reservations') . '</th><th></th></tr></thead><tbody>';
		foreach (array_values($rules) as $index => $rule) $render_row($index, $rule);
		echo '</tbody></table>';
		echo '<template data-vstrb-guest-rule-template>';
		$render_row('__INDEX__', ['type' => 'age', 'age_from' => 0, 'age_to' => 17, 'percent' => 100]);
		echo '</template>';
		echo '<p><button type="button" class="button" data-vstrb-add-guest-rule>' . esc_html__('Add discount rule', 'vachr-short-term-rental-reservations') . '</button></p>';
		self::add_inline_admin_script("(function(){var table=document.querySelector('[data-vstrb-guest-rules]');var tpl=document.querySelector('[data-vstrb-guest-rule-template]');var add=document.querySelector('[data-vstrb-add-guest-rule]');if(!table||!tpl||!add)return;var body=table.tBodies[0];var index=body.rows.length;function bind(row){var rm=row.querySelector('[data-vstrb-remove-guest-rule]');if(rm)rm.addEventListener('click',function(){row.remove();});var type=row.querySelector('[data-vstrb-guest-rule-type]');var ages=row.querySelector('[data-vstrb-guest-rule-ages]');if(type&&ages)type.addEventListener('change',function(){ages.hidden=type.value==='disabled';});}Array.prototype.forEach.call(body.rows,bind);add.addEventListener('click',function(){var tmp=document.createElement('tbody');tmp.innerHTML=tpl.innerHTML.replace(/__INDEX__/g,index++);var row=tmp.firstElementChild;body.appendChild(row);bind(row);});})();");
	}

	private static function amenity_category_labels() {
		return [
			'general' => esc_html__('General', 'vachr-short-term-rental-reservations'),
			'connectivity' => esc_html__('Connectivity', 'vachr-short-term-rental-reservations'),
			'entertainment' => esc_html__('Entertainment', 'vachr-short-term-rental-reservations'),
			'comfort' => esc_html__('Comfort', 'vachr-short-term-rental-reservations'),
			'bedroom' => esc_html__('Bedroom', 'vachr-short-term-rental-reservations'),
			'kitchen' => esc_html__('Kitchen', 'vachr-short-term-rental-reservations'),
			'bathroom' => esc_html__('Bathroom', 'vachr-short-term-rental-reservations'),
			'laundry' => esc_html__('Laundry', 'vachr-short-term-rental-reservations'),
			'outdoor' => esc_html__('Outdoor', 'vachr-short-term-rental-reservations'),
			'wellness' => esc_html__('Wellness', 'vachr-short-term-rental-reservations'),
			'parking' => esc_html__('Parking', 'vachr-short-term-rental-reservations'),
			'access' => esc_html__('Access', 'vachr-short-term-rental-reservations'),
			'accessibility' => esc_html__('Accessibility', 'vachr-short-term-rental-reservations'),
			'family' => esc_html__('Family', 'vachr-short-term-rental-reservations'),
			'safety' => esc_html__('Safety', 'vachr-short-term-rental-reservations'),
			'rules' => esc_html__('Rules', 'vachr-short-term-rental-reservations'),
		];
	}

	public static function render_amenities($post) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$all_amenities = $wpdb->get_results("SELECT * FROM {$t['amenities']} WHERE is_active=1 ORDER BY sort_order ASC, category ASC, name ASC");
		$my_amenities = array_map('intval', (array) $wpdb->get_col($wpdb->prepare("SELECT amenity_id FROM {$t['unit_amenities']} WHERE unit_id=%d", $post->ID)));
		$labels = self::amenity_category_labels();
		$amenity_labels = [];
		$amenity_ids = array_values(array_filter(array_map('intval', wp_list_pluck((array) $all_amenities, 'id'))));
		$admin_lang = self::normalize_language_code(function_exists('get_user_locale') ? get_user_locale() : get_locale());
		if ($amenity_ids) {
			$placeholders = implode(',', array_fill(0, count($amenity_ids), '%d'));
			$label_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT amenity_id, meta_value, locale FROM {$t['amenity_meta']} WHERE meta_key='label' AND amenity_id IN ({$placeholders})",
					...$amenity_ids
				),
				ARRAY_A
			);
			foreach ((array) $label_rows as $label_row) {
				$amenity_id = (int) ($label_row['amenity_id'] ?? 0);
				$label = sanitize_text_field((string) ($label_row['meta_value'] ?? ''));
				$label_lang = self::normalize_language_code($label_row['locale'] ?? '');
				if ($amenity_id <= 0 || $label === '') continue;
				if ($admin_lang !== '' && $label_lang === $admin_lang && !isset($amenity_labels[$amenity_id])) {
					$amenity_labels[$amenity_id] = $label;
				} elseif ($label_lang === '' && !isset($amenity_labels[$amenity_id])) {
					$amenity_labels[$amenity_id] = $label;
				}
			}
		}

		echo '<p style="color:#666">' . esc_html__('Select amenities available in this apartment. Labels can be translated globally in Bookings -> Amenities.', 'vachr-short-term-rental-reservations') . '</p>';
		$amenity_presets = [
			['Netflix', 'NETFLIX', 'entertainment'], ['Smart TV', 'SMART_TV', 'entertainment'], ['Wi-Fi', 'WIFI', 'connectivity'], ['High-speed internet', 'HIGH_SPEED_INTERNET', 'connectivity'],
			['Air conditioning', 'AIR_CONDITIONING', 'comfort'], ['Heating', 'HEATING', 'comfort'], ['Kitchen', 'KITCHEN', 'kitchen'], ['Coffee maker', 'COFFEE_MAKER', 'kitchen'],
			['Dishwasher', 'DISHWASHER', 'kitchen'], ['Washing machine', 'WASHING_MACHINE', 'laundry'], ['Balcony', 'BALCONY', 'outdoor'], ['Terrace', 'TERRACE', 'outdoor'],
			['Pool', 'POOL', 'wellness'], ['Sauna', 'SAUNA', 'wellness'], ['Parking', 'PARKING', 'parking'], ['EV charger', 'EV_CHARGER', 'parking'], ['Self check-in', 'SELF_CHECKIN', 'access'],
		];
		echo '<p><button type="button" class="button button-secondary" data-vstrb-open-template-modal="amenity">' . esc_html__('Add Amenities', 'vachr-short-term-rental-reservations') . '</button></p>';
		echo '<div class="vstrb-admin-modal vstrb-wizard-template-modal" data-vstrb-template-modal="amenity" hidden><div class="vstrb-admin-modal__dialog" role="dialog" aria-modal="true" aria-label="' . esc_attr__('Choose an amenity template', 'vachr-short-term-rental-reservations') . '"><button type="button" class="vstrb-admin-modal__close" data-vstrb-close-template-modal aria-label="' . esc_attr__('Close', 'vachr-short-term-rental-reservations') . '">&times;</button><h2>' . esc_html__('Choose an amenity template', 'vachr-short-term-rental-reservations') . '</h2><div class="vstrb-wizard-template-list">';
		foreach ($amenity_presets as $preset) {
			// Preset labels share the translations used by the Amenities settings page.
			$preset_label = __($preset[0], 'vachr-short-term-rental-reservations'); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
			echo '<button type="button" class="button" data-vstrb-use-template="amenity" data-name="' . esc_attr($preset_label) . '" data-code="' . esc_attr($preset[1]) . '" data-category="' . esc_attr($preset[2]) . '">' . esc_html($preset_label) . '</button>';
		}
		echo '</div></div></div>';
		echo '<div class="vstrb-wizard-catalog-add" data-vstrb-catalog-add="amenity">';
		echo '<strong>' . esc_html__('Add new equipment or amenity', 'vachr-short-term-rental-reservations') . '</strong><p class="description">' . esc_html__('The item will be added to the shared catalog and selected for this apartment after saving.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<div class="vstrb-wizard-catalog-add__fields"><label>' . esc_html__('Name', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-name placeholder="' . esc_attr__('e.g. Coffee machine', 'vachr-short-term-rental-reservations') . '"></label><label>' . esc_html__('System name', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-code placeholder="COFFEE_MACHINE"></label><label>' . esc_html__('Description', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-description placeholder="' . esc_attr__('Optional description', 'vachr-short-term-rental-reservations') . '"></label><label>' . esc_html__('Category', 'vachr-short-term-rental-reservations') . '<select data-vstrb-item-category>';
		foreach ($labels as $key => $label) {
			echo '<option value="' . esc_attr($key) . '">' . esc_html($label) . '</option>';
		}
		echo '</select></label><button type="button" class="button" data-vstrb-add-catalog-item><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__('Add Amenities', 'vachr-short-term-rental-reservations') . '</button></div><div class="vstrb-wizard-new-items" data-vstrb-new-items></div><p class="vstrb-wizard-inline-error" data-vstrb-item-error hidden>' . esc_html__('Enter a name before adding the item.', 'vachr-short-term-rental-reservations') . '</p></div>';
		if (!$all_amenities) echo '<p>' . esc_html__('No active amenities defined yet. Add one above to include it in this apartment.', 'vachr-short-term-rental-reservations') . '</p>';

		$grouped = [];
		foreach ($all_amenities as $amenity) {
			$category = sanitize_key((string) ($amenity->category ?? 'general'));
			if ($category === '') {
				$category = 'general';
			}
			if (!isset($grouped[$category])) {
				$grouped[$category] = [];
			}
			$grouped[$category][] = $amenity;
		}

		echo '<p class="vstrb-admin-amenity-search"><input type="search" class="regular-text" data-vstrb-amenity-search placeholder="' . esc_attr__('Search amenities…', 'vachr-short-term-rental-reservations') . '" aria-label="' . esc_attr__('Search amenities', 'vachr-short-term-rental-reservations') . '"> ';
		echo '<label><input type="checkbox" data-vstrb-amenity-only-checked> ' . esc_html__('Show selected only', 'vachr-short-term-rental-reservations') . '</label></p>';
		echo '<p class="description" data-vstrb-amenity-empty hidden>' . esc_html__('No amenities match your search.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<div class="vstrb-admin-amenities-grid" data-vstrb-amenities-grid>';
		foreach ($grouped as $category => $items) {
			echo '<fieldset class="vstrb-admin-amenity-group">';
			echo '<legend>' . esc_html($labels[$category] ?? $category) . '</legend>';
			foreach ($items as $item) {
				$checked = in_array((int) $item->id, $my_amenities, true) ? 'checked' : '';
				printf(
					'<label><input type="checkbox" name="vstrb_amenities[]" value="%d" %s> <span>%s</span> <small><code>%s</code>%s</small></label>',
					(int) $item->id,
					esc_attr($checked),
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- Amenity names are seeded/user-defined labels with bundled PO fallbacks.
					esc_html($amenity_labels[(int) $item->id] ?? __((string) $item->name, 'vachr-short-term-rental-reservations')),
					esc_html($item->code),
					!empty($item->description) ? ' — ' . esc_html($item->description) : ''
				);
			}
			echo '</fieldset>';
		}
		echo '</div>';
	}

	public static function render_contacts($post) {
		global $wpdb;
		$t = VSTRB_DB::tables();

		$cache_key_all_fields = 'vstrb_cpt_contact_fields_all';
		$all_fields = wp_cache_get($cache_key_all_fields, 'vstrb_cpt');
		if (false === $all_fields) {
			$all_fields = $wpdb->get_results("SELECT id, field_key FROM {$t['contact_fields']} WHERE is_active=1 ORDER BY sort_order ASC");
			wp_cache_set($cache_key_all_fields, $all_fields, 'vstrb_cpt', 300);
		}
		$cache_key_my_fields = 'vstrb_cpt_unit_contact_fields_' . (int) $post->ID;
		$my_fields = wp_cache_get($cache_key_my_fields, 'vstrb_cpt');
		if (false === $my_fields) {
			$my_fields = $wpdb->get_col($wpdb->prepare("SELECT field_id FROM {$t['unit_contact_fields']} WHERE unit_id=%d", $post->ID));
			wp_cache_set($cache_key_my_fields, $my_fields, 'vstrb_cpt', 300);
		}

		echo '<p style="color:#666">'.esc_html__('Select custom contact fields to be displayed in the booking form for this apartment.', 'vachr-short-term-rental-reservations').'</p>';
		echo '<p class="description">'.esc_html__('To add a terms or consent checkbox, first open Bookings → Settings → Contact Fields, create a field of type Checkbox / consent, add its translated labels, and then select it here.', 'vachr-short-term-rental-reservations').'</p>';
		echo '<div class="vstrb-wizard-catalog-add" data-vstrb-catalog-add="contact">';
		echo '<strong>' . esc_html__('Add a contact field', 'vachr-short-term-rental-reservations') . '</strong><p class="description">' . esc_html__('The field will be added to the shared catalog and selected for this apartment after saving.', 'vachr-short-term-rental-reservations') . '</p>';
		echo '<div class="vstrb-wizard-catalog-add__fields"><label>' . esc_html__('Field label', 'vachr-short-term-rental-reservations') . '<input type="text" data-vstrb-item-name placeholder="' . esc_attr__('e.g. Arrival note', 'vachr-short-term-rental-reservations') . '"></label><button type="button" class="button" data-vstrb-add-catalog-item><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span> ' . esc_html__('Add field', 'vachr-short-term-rental-reservations') . '</button></div><div class="vstrb-wizard-new-items" data-vstrb-new-items></div><p class="vstrb-wizard-inline-error" data-vstrb-item-error hidden>' . esc_html__('Enter a name before adding the item.', 'vachr-short-term-rental-reservations') . '</p></div>';

		if (!$all_fields) {
			echo '<p>'.esc_html__('No active contact fields defined yet.', 'vachr-short-term-rental-reservations').'</p>';
			return;
		}

		echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:10px">';
		foreach ($all_fields as $f) {
			$checked = in_array($f->id, $my_fields) ? 'checked' : '';
			// Get a label for current user language to show what it is
			$user_locale = substr(get_user_locale(), 0, 2);
			$cache_key_label_locale = 'vstrb_cpt_field_label_' . (int) $f->id . '_' . $user_locale;
			$label = wp_cache_get($cache_key_label_locale, 'vstrb_cpt');
			if (false === $label) {
				$label = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$t['contact_field_meta']} WHERE field_id=%d AND meta_key='label' AND locale=%s", $f->id, $user_locale));
				wp_cache_set($cache_key_label_locale, $label, 'vstrb_cpt', 300);
			}
			if (!$label) {
				$cache_key_label_global = 'vstrb_cpt_field_label_' . (int) $f->id . '_global';
				$label = wp_cache_get($cache_key_label_global, 'vstrb_cpt');
				if (false === $label) {
					$label = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$t['contact_field_meta']} WHERE field_id=%d AND meta_key='label' AND (locale IS NULL OR locale='')", $f->id));
					wp_cache_set($cache_key_label_global, $label, 'vstrb_cpt', 300);
				}
			}
			if (!$label) $label = $f->field_key;

			printf('<label><input type="checkbox" name="vstrb_contact_fields[]" value="%d" %s> %s <small>(<code>%s</code>)</small></label>', (int)$f->id, esc_attr($checked), esc_html($label), esc_html($f->field_key));
		}
		echo '</div>';
	}

	public static function render_ical($post) {
		$token = get_post_meta($post->ID, '_vstrb_ical_token', true);
		if (!$token) {
			$token = wp_generate_password(20, false, false);
			update_post_meta($post->ID, '_vstrb_ical_token', $token);
		}
		$export_url = rest_url("vstrb/v1/ical/export/{$post->ID}/{$token}.ics");
		$direct_export_url = rest_url("vstrb/v1/ical/export/direct/{$post->ID}/{$token}.ics");

		echo '<p><strong>'.esc_html__('iCal Export URL', 'vachr-short-term-rental-reservations').'</strong></p>';
		echo '<p><strong>'.esc_html__('Direct booking-system reservations only', 'vachr-short-term-rental-reservations').'</strong> <span style="color:#2271b1">('.esc_html__('recommended', 'vachr-short-term-rental-reservations').')</span></p>';
		echo '<p><input style="width:100%" readonly value="'.esc_attr($direct_export_url).'" /></p>';
		echo '<details><summary style="cursor:pointer;color:#646970">'.esc_html__('Advanced: all reservations, including imported iCal blocks', 'vachr-short-term-rental-reservations').'</summary>';
		echo '<p style="color:#646970">'.esc_html__('Use only if you know you need it. If a channel imports a link that contains its own blocks, blocks can circulate endlessly and dates stay blocked even after a booking is cancelled.', 'vachr-short-term-rental-reservations').'</p>';
		echo '<p><input style="width:100%" readonly value="'.esc_attr($export_url).'" /></p>';
		echo '</details>';
		echo '<p style="color:#666">'.esc_html__('Paste this URL into Airbnb/Booking as a calendar import.', 'vachr-short-term-rental-reservations').'</p>';
		echo '<p><a class="button button-secondary" href="'.esc_url(admin_url('admin.php?page=vstrb-ical&unit_id='.(int) $post->ID)).'">'.esc_html__('Configure Imports', 'vachr-short-term-rental-reservations').'</a></p>';
	}

	public static function delete_unit_details_row($post_id, $post = null) {
		if ($post && $post->post_type === 'vstrb_unit') {
			VSTRB_DB::delete_unit_details($post_id);
		}
	}

	public static function save_meta($post_id, $post) {
		if (
			!isset($_POST['vstrb_unit_meta_nonce']) ||
			!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vstrb_unit_meta_nonce'])), 'vstrb_unit_meta')
		) return;
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if (!current_user_can('edit_post', $post_id)) return;

		if (isset($_POST['vstrb_wizard_add_terms']) && '1' === sanitize_text_field(wp_unslash($_POST['vstrb_wizard_add_terms']))) {
			global $wpdb;
			$t = VSTRB_DB::tables();
			$terms_key = 'terms_and_conditions';
			$field_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['contact_fields']} WHERE field_key=%s LIMIT 1", $terms_key));
			if (!$field_id) {
				$wpdb->insert($t['contact_fields'], ['field_key' => $terms_key, 'field_type' => 'checkbox', 'is_required' => 1, 'is_active' => 1, 'sort_order' => 100]);
				$field_id = (int) $wpdb->insert_id;
			} else {
				$wpdb->update($t['contact_fields'], ['field_type' => 'checkbox', 'is_required' => 1, 'is_active' => 1], ['id' => $field_id]);
			}
			if ($field_id) {
				$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$t['unit_contact_fields']} (unit_id, field_id) VALUES (%d, %d)", $post_id, $field_id));
				$label = sanitize_textarea_field(wp_unslash($_POST['vstrb_wizard_terms_label'] ?? self::wizard_terms_default_label()));
				$locale = strtolower(substr((string) (function_exists('determine_locale') ? determine_locale() : get_locale()), 0, 2));
				$wpdb->query($wpdb->prepare("DELETE FROM {$t['contact_field_meta']} WHERE field_id=%d AND locale=%s AND meta_key='label'", $field_id, $locale));
				$wpdb->insert($t['contact_field_meta'], ['field_id' => $field_id, 'meta_key' => 'label', 'meta_value' => $label, 'locale' => $locale]);
				update_option('vstrb_contact_fields_cache_version', (string) microtime(true));
			}
		}

		$unit_name_raw = filter_input(INPUT_POST, 'vstrb_unit_name', FILTER_UNSAFE_RAW);
		if (null !== $unit_name_raw && false !== $unit_name_raw) {
			$unit_name = sanitize_text_field(wp_unslash((string) $unit_name_raw));
			if ($unit_name !== '' && $unit_name !== $post->post_title) {
				remove_action('save_post_vstrb_unit', [__CLASS__, 'save_meta'], 10);
				wp_update_post([
					'ID' => $post_id,
					'post_title' => $unit_name,
				]);
				add_action('save_post_vstrb_unit', [__CLASS__, 'save_meta'], 10, 2);
				$post->post_title = $unit_name;
			}
		}

		if (isset($_POST['_vstrb_gallery'])) {
			$gallery = array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash($_POST['_vstrb_gallery'])))));
			$gallery = array_values(array_unique(array_filter($gallery, static function ($id) { return wp_attachment_is_image($id); })));
			if ($gallery) update_post_meta($post_id, '_vstrb_gallery', implode(',', $gallery));
			else delete_post_meta($post_id, '_vstrb_gallery');
			$posted_captions = $_POST['_vstrb_gallery_captions'] ?? [];
			$posted_captions = is_array($posted_captions) ? wp_unslash($posted_captions) : [];
			$posted_translations = $_POST['_vstrb_gallery_captions_i18n'] ?? [];
			$posted_translations = is_array($posted_translations) ? wp_unslash($posted_translations) : [];
			$existing_translations = get_post_meta($post_id, '_vstrb_gallery_captions_i18n', true);
			if (!is_array($existing_translations)) $existing_translations = [];
			$gallery_translations = [];
			$gallery_captions = [];
			foreach ($gallery as $image_id) {
				if (isset($existing_translations[$image_id]) && is_array($existing_translations[$image_id])) $gallery_translations[$image_id] = $existing_translations[$image_id];
				$gallery_captions[$image_id] = array_key_exists($image_id, $posted_captions)
					? (is_scalar($posted_captions[$image_id]) ? sanitize_text_field((string) $posted_captions[$image_id]) : '')
					: self::gallery_caption($post_id, $image_id);
				if (isset($posted_translations[$image_id]) && is_array($posted_translations[$image_id])) {
					foreach ($posted_translations[$image_id] as $language => $translation) {
						$language = self::normalize_language_code($language);
						if ($language === '' || !is_scalar($translation)) continue;
						$translation = sanitize_text_field((string) $translation);
						if ($translation === '') unset($gallery_translations[$image_id][$language]);
						else $gallery_translations[$image_id][$language] = $translation;
					}
				}
				if (empty($gallery_translations[$image_id])) unset($gallery_translations[$image_id]);
			}
			if ($gallery_captions) update_post_meta($post_id, '_vstrb_gallery_captions', $gallery_captions);
			else delete_post_meta($post_id, '_vstrb_gallery_captions');
			if ($gallery_translations) update_post_meta($post_id, '_vstrb_gallery_captions_i18n', $gallery_translations);
			else delete_post_meta($post_id, '_vstrb_gallery_captions_i18n');
		}

		$fields = [
			'_vstrb_checkin','_vstrb_checkout','_vstrb_instructions','_vstrb_capacity','_vstrb_children_capacity',
			'_vstrb_price_mode',

			'_vstrb_min_stay', '_vstrb_max_stay', '_vstrb_changeover_day', '_vstrb_min_weeks', '_vstrb_max_weeks', '_vstrb_cal_price_mode',
			'_vstrb_basic_discount_min_nights', '_vstrb_basic_discount_percent',
			'_vstrb_free_accommodation_child_age', '_vstrb_included_guests',
			'_vstrb_occupancy_discount_type',
			'_vstrb_public_lookup_code',
			'_vstrb_instructions_template_id', '_vstrb_description_template_id', '_vstrb_amenities_template_id', '_vstrb_bank_transfer_instructions_template_id',
			'_vstrb_arrival_instructions_days_before', '_vstrb_arrival_instructions_requirement', '_vstrb_detail_url'
		];
		$currencies = array_map('trim', explode(',', get_option('vstrb_available_currencies', 'EUR')));
		$existing_units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'draft', 'private'],
			'numberposts' => 1,
			'post__not_in' => [(int) $post_id],
		]);
		$is_first_unit = !$existing_units;
		$wizard_base_currency = strtoupper(trim(sanitize_text_field(wp_unslash($_POST['vstrb_wizard_base_currency'] ?? ''))));
		$can_set_base_currency = $is_first_unit && in_array($wizard_base_currency, self::wizard_currency_catalog(), true);
		$wizard_currencies_raw = filter_input(INPUT_POST, 'vstrb_wizard_currencies', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
		if (null !== $wizard_currencies_raw && false !== $wizard_currencies_raw) {
			// The first apartment can replace the initial currency in the wizard.
			if ($can_set_base_currency) {
				$currencies = [$wizard_base_currency];
			}
			foreach (explode(',', (string) $wizard_currencies_raw) as $currency) {
				$currency = strtoupper(trim(sanitize_text_field($currency)));
				if (preg_match('/^[A-Z]{3}$/', $currency)) {
					$currencies[] = $currency;
				}
			}
			$currencies = array_values(array_unique(array_filter($currencies)));
			update_option('vstrb_available_currencies', implode(',', $currencies));
		}
		if ($can_set_base_currency) {
			if (!in_array($wizard_base_currency, $currencies, true)) {
				$currencies[] = $wizard_base_currency;
				$currencies = array_values(array_unique(array_filter($currencies)));
				update_option('vstrb_available_currencies', implode(',', $currencies));
			}
			update_option('vstrb_base_currency', $wizard_base_currency);
		}
		foreach ($currencies as $c) {
			$fields[] = '_vstrb_price_per_person_night_' . $c;
			$fields[] = '_vstrb_price_per_unit_night_' . $c;
			$fields[] = '_vstrb_price_per_stay_' . $c;
			$fields[] = '_vstrb_price_per_person_' . $c;
			$fields[] = '_vstrb_refundable_deposit_' . $c;
			$fields[] = '_vstrb_extra_guest_fee_' . $c;
		}

		foreach ($fields as $f) {
			$raw = filter_input(INPUT_POST, $f, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
			if (null === $raw || false === $raw) continue;
			if ($f === '_vstrb_instructions') $val = wp_kses_post(html_entity_decode((string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			elseif ($f === '_vstrb_public_lookup_code') $val = preg_replace('/[^a-z0-9_\-]/', '', strtolower(trim(sanitize_text_field((string) $raw))));
			elseif (in_array($f, ['_vstrb_checkin', '_vstrb_checkout'], true)) {
				$val = sanitize_text_field((string) $raw);
				if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $val)) continue;
			}
			elseif ($f === '_vstrb_detail_url') $val = esc_url_raw(html_entity_decode((string) $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ['http', 'https']);
			elseif ($f === '_vstrb_arrival_instructions_requirement') {
					$val = sanitize_key((string) $raw);
					if (!in_array($val, ['time', 'paid', 'registered', 'paid_registered'], true)) $val = '';
				}
				elseif ($f === '_vstrb_capacity') $val = (string) max(1, absint($raw));
				elseif ($f === '_vstrb_children_capacity') $val = trim((string) $raw) === '' ? '' : (string) absint($raw);
			elseif (in_array($f, ['_vstrb_min_stay', '_vstrb_max_stay', '_vstrb_arrival_instructions_days_before', '_vstrb_max_weeks'], true)) $val = (string) max(0, absint($raw));
			elseif ($f === '_vstrb_min_weeks') $val = (string) max(1, absint($raw));
			elseif ($f === '_vstrb_changeover_day') { $val = trim((string) $raw); if ($val !== '' && !preg_match('/^[0-6]$/', $val)) $val = ''; }
			elseif ($f === '_vstrb_basic_discount_min_nights') $val = (string) max(0, absint($raw));
			elseif ($f === '_vstrb_basic_discount_percent') $val = (string) min(100, max(0, (float) $raw));
			elseif ($f === '_vstrb_free_accommodation_child_age') $val = (string) min(18, max(0, absint($raw)));
			elseif ($f === '_vstrb_included_guests') $val = (string) max(0, absint($raw));
			elseif ($f === '_vstrb_occupancy_discount_type') {
				$val = sanitize_key((string) $raw);
				if (!in_array($val, ['amount', 'percent'], true)) $val = '';
			}
			elseif ($f === '_vstrb_price_mode') {
				$val = sanitize_key((string) $raw);
				if (!in_array($val, ['per_unit_night', 'per_person_night', 'per_stay', 'per_person'], true)) $val = 'per_unit_night';
			}
			elseif (preg_match('/^_vstrb_(?:price_|refundable_deposit_|extra_guest_fee_)/', $f)) $val = (string) max(0, (float) $raw);
			else $val = sanitize_text_field((string) $raw);
			update_post_meta($post_id, $f, $val);
		}
		if (isset($_POST['vstrb_min_stay_rules_present'])) {
			$posted_rules = isset($_POST['_vstrb_min_stay_rules']) && is_array($_POST['_vstrb_min_stay_rules']) ? wp_unslash($_POST['_vstrb_min_stay_rules']) : [];
			$rules = [];
			$rule_error = '';
			$max_stay_raw = isset($_POST['_vstrb_max_stay']) ? sanitize_text_field(wp_unslash($_POST['_vstrb_max_stay'])) : get_post_meta($post_id, '_vstrb_max_stay', true);
			$max_stay = max(0, absint($max_stay_raw));
			foreach ($posted_rules as $row) {
				if (!is_array($row)) continue;
				$date_from = sanitize_text_field((string) ($row['date_from'] ?? ''));
				$date_to = sanitize_text_field((string) ($row['date_to'] ?? ''));
				$min_nights_raw = sanitize_text_field((string) ($row['min_nights'] ?? ''));
				if ($date_from === '' && $date_to === '' && $min_nights_raw === '') continue;
				$from_date = DateTime::createFromFormat('!Y-m-d', $date_from);
				$to_date = DateTime::createFromFormat('!Y-m-d', $date_to);
				if (!$from_date || $from_date->format('Y-m-d') !== $date_from || !$to_date || $to_date->format('Y-m-d') !== $date_to || $date_from > $date_to || !ctype_digit($min_nights_raw) || absint($min_nights_raw) < 1 || absint($min_nights_raw) > 365) {
					$rule_error = 'dates';
					break;
				}
				$min_nights = absint($min_nights_raw);
				if ($max_stay > 0 && $min_nights > $max_stay) {
					$rule_error = 'maximum';
					break;
				}
				foreach ($rules as $existing_rule) {
					if (!($date_to < $existing_rule['date_from'] || $date_from > $existing_rule['date_to'])) {
						$rule_error = 'overlap';
						break 2;
					}
				}
				$rules[] = ['date_from' => $date_from, 'date_to' => $date_to, 'min_nights' => $min_nights];
			}
			if ($rule_error !== '') {
				set_transient('vstrb_min_stay_rule_error_' . get_current_user_id(), $rule_error, 60);
			} elseif ($rules) {
				update_post_meta($post_id, '_vstrb_min_stay_rules', $rules);
			} else {
				delete_post_meta($post_id, '_vstrb_min_stay_rules');
			}
		}
		if (isset($_POST['_vstrb_occupancy_tiers']) && is_array($_POST['_vstrb_occupancy_tiers'])) {
			$tiers = [];
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per value below
			foreach (wp_unslash($_POST['_vstrb_occupancy_tiers']) as $n => $row) {
				$n = absint($n);
				if ($n < 1 || !is_array($row)) continue;
				$tier = [];
				if (isset($row['percent']) && is_scalar($row['percent']) && trim((string) $row['percent']) !== '') {
					$tier['percent'] = min(100, max(0, (float) $row['percent']));
				}
				foreach ((array) ($row['amount'] ?? []) as $cur => $amt) {
					$cur = strtoupper(sanitize_text_field((string) $cur));
					if (preg_match('/^[A-Z]{3}$/', $cur) && is_scalar($amt) && trim((string) $amt) !== '') {
						$tier['amount'][$cur] = max(0, (float) $amt);
					}
				}
				if ($tier) $tiers[$n] = $tier;
			}
			update_post_meta($post_id, '_vstrb_occupancy_discount_tiers', $tiers);
		}
		$stored_min_stay = max(0, (int) get_post_meta($post_id, '_vstrb_min_stay', true));
		$stored_max_stay = max(0, (int) get_post_meta($post_id, '_vstrb_max_stay', true));
		if ($stored_min_stay > 0 && $stored_max_stay > 0 && $stored_max_stay < $stored_min_stay) {
			update_post_meta($post_id, '_vstrb_max_stay', $stored_min_stay);
		}
		$stored_min_weeks = max(1, (int) get_post_meta($post_id, '_vstrb_min_weeks', true));
		$stored_max_weeks = max(0, (int) get_post_meta($post_id, '_vstrb_max_weeks', true));
		if ($stored_max_weeks > 0 && $stored_max_weeks < $stored_min_weeks) {
			update_post_meta($post_id, '_vstrb_max_weeks', $stored_min_weeks);
		}
		if ((string) get_post_meta($post_id, '_vstrb_public_lookup_code', true) === '') {
			$code_base = sanitize_title(get_the_title($post_id));
			if ($code_base === '') $code_base = 'apartment';
			$code_suffix = '-' . (int) $post_id;
			$code_base = substr($code_base, 0, max(1, 64 - strlen($code_suffix)));
			update_post_meta($post_id, '_vstrb_public_lookup_code', $code_base . $code_suffix);
		}

		// Save Pause status
		$is_paused = (isset($_POST['_vstrb_is_paused']) && '1' === sanitize_text_field(wp_unslash($_POST['_vstrb_is_paused']))) ? 1 : 0;
		update_post_meta($post_id, '_vstrb_is_paused', $is_paused);
		$payment_schedule_mode = sanitize_key(wp_unslash($_POST['_vstrb_payment_schedule_mode'] ?? 'inherit'));
		if (!in_array($payment_schedule_mode, ['inherit', 'custom', 'disabled'], true)) $payment_schedule_mode = 'inherit';
		update_post_meta($post_id, '_vstrb_payment_schedule_mode', $payment_schedule_mode);
		update_post_meta($post_id, '_vstrb_payment_schedule_rules', VSTRB_Payment_Schedule::sanitize_rules(wp_unslash($_POST['_vstrb_payment_schedule_rules'] ?? [])));
		$send_enabled = (isset($_POST['_vstrb_arrival_instructions_enabled']) && '1' === sanitize_text_field(wp_unslash($_POST['_vstrb_arrival_instructions_enabled']))) ? 1 : 0;
		update_post_meta($post_id, '_vstrb_arrival_instructions_enabled', $send_enabled);
		$departure_enabled = (isset($_POST['_vstrb_departure_instructions_enabled']) && '1' === sanitize_text_field(wp_unslash($_POST['_vstrb_departure_instructions_enabled']))) ? 1 : 0;
		update_post_meta($post_id, '_vstrb_departure_instructions_enabled', $departure_enabled);
		update_post_meta($post_id, '_vstrb_departure_instructions_i18n', self::sanitize_i18n_textarea_array('vstrb_departure_instructions_i18n'));
		update_post_meta($post_id, '_vstrb_instructions_i18n', self::sanitize_i18n_textarea_array('vstrb_instructions_i18n'));
		update_post_meta($post_id, '_vstrb_description_i18n', self::sanitize_i18n_textarea_array('vstrb_description_i18n'));
		update_post_meta($post_id, '_vstrb_amenities_i18n', self::sanitize_i18n_textarea_array('vstrb_amenities_i18n'));
		update_post_meta($post_id, '_vstrb_bank_transfer_instructions_i18n', self::sanitize_i18n_textarea_array('vstrb_bank_transfer_instructions_i18n'));
		$public_names_raw = filter_input(INPUT_POST, '_vstrb_public_lookup_names', FILTER_UNSAFE_RAW);
		if (null !== $public_names_raw && false !== $public_names_raw) {
			$public_names = array_filter(array_map(static function($line) {
				return sanitize_text_field(trim((string) $line));
			}, preg_split('/\r\n|\r|\n/', wp_unslash((string) $public_names_raw))));
			update_post_meta($post_id, '_vstrb_public_lookup_names', implode("\n", array_values($public_names)));
		}
		update_post_meta($post_id, '_vstrb_content_placeholders', self::sanitize_content_placeholders_from_post());
		update_post_meta($post_id, '_vstrb_closed_periods', self::sanitize_closed_periods_from_post());
		$v = wp_cache_get('vstrb_v_' . $post_id, 'vstrb_calendar');
		if (false === $v) {
			wp_cache_set('vstrb_v_' . $post_id, 2, 'vstrb_calendar', 3600);
		} else {
			wp_cache_incr('vstrb_v_' . $post_id, 1, 'vstrb_calendar');
		}

		// Save Services
		global $wpdb;
		$t = VSTRB_DB::tables();
		$has_basic_discount = null !== filter_input(INPUT_POST, 'vstrb_basic_discount_present', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
		if ($has_basic_discount) {
			$basic_discount_name = 'Long-stay discount';
			$basic_discount_priority = 9876;
			$wpdb->delete($t['rates'], [
				'unit_id' => $post_id,
				'name' => $basic_discount_name,
				'priority' => $basic_discount_priority,
			]);
			$discount_min_nights = max(0, (int) get_post_meta($post_id, '_vstrb_basic_discount_min_nights', true));
			$discount_percent = min(100, max(0, (float) get_post_meta($post_id, '_vstrb_basic_discount_percent', true)));
			if ($discount_min_nights >= 2 && $discount_percent > 0) {
				$discount_labels = wp_json_encode([
					'en' => __('Long-stay discount', 'vachr-short-term-rental-reservations'),
					'cs' => 'Sleva za delší pobyt',
				]);
				foreach ($currencies as $currency) {
					$wpdb->insert($t['rates'], [
						'unit_id' => $post_id,
						'name' => $basic_discount_name,
						'date_from' => '1970-01-01',
						'date_to' => '9999-12-31',
						'apply_mode' => 'always',
						'months_mask' => '',
						'rule' => 'fixed',
						'operation' => 'discount_percent_stay',
						'price' => $discount_percent,
						'currency' => $currency,
						'min_nights' => $discount_min_nights,
						'priority' => $basic_discount_priority,
						'highlight_in_calendar' => 0,
						'is_active' => 1,
						'show_name_in_breakdown' => 1,
						'breakdown_label_i18n' => $discount_labels,
					]);
				}
			}
			self::bump_rates_cache_version();
		}
		if (null !== filter_input(INPUT_POST, 'vstrb_guest_rules_present', FILTER_SANITIZE_FULL_SPECIAL_CHARS)) {
			$posted_rules = self::post_array('vstrb_guest_rules');
			$guest_rules = [];
			foreach ($posted_rules as $rule) {
				if (!is_array($rule)) continue;
				$percent = min(100, max(0, (float) ($rule['percent'] ?? 0)));
				if ($percent <= 0) continue;
				$type = ($rule['type'] ?? '') === 'disabled' ? 'disabled' : 'age';
				$age_from = min(17, max(0, (int) ($rule['age_from'] ?? 0)));
				$age_to = min(17, max(0, (int) ($rule['age_to'] ?? 17)));
				if ($age_to < $age_from) $age_to = $age_from;
				$guest_rules[] = [
					'type' => $type,
					'age_from' => $type === 'disabled' ? 0 : $age_from,
					'age_to' => $type === 'disabled' ? 17 : $age_to,
					'percent' => $percent,
					'service_ids' => array_values(array_unique(array_filter(array_map('absint', (array) ($rule['service_ids'] ?? []))))),
				];
			}
			update_post_meta($post_id, '_vstrb_guest_discount_rules', $guest_rules);
		}
		if (isset($_POST['vstrb_unit_details_present'])) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value is sanitized in VSTRB_DB::save_unit_details().
			$posted_details = isset($_POST['vstrb_details']) && is_array($_POST['vstrb_details']) ? wp_unslash($_POST['vstrb_details']) : [];
			VSTRB_DB::save_unit_details($post_id, $posted_details);
		}
		$wpdb->delete($t['unit_services'], ['unit_id' => $post_id]);
		
		$posted_services = self::post_array('vstrb_services');
		if (!empty($posted_services)) {
			foreach ($posted_services as $sid => $svc_data) {
				if (empty($svc_data['enable'])) continue;

				foreach ($currencies as $c) {
					$c_data = $svc_data[$c] ?? [];
					$price_override = (isset($c_data['price']) && $c_data['price'] !== '') ? max(0, (float) sanitize_text_field($c_data['price'])) : null;
					$is_opt = (isset($c_data['optional']) && '0' === sanitize_text_field($c_data['optional'])) ? 0 : 1;
					$pricing_type = !empty($c_data['pricing_type']) ? sanitize_text_field($c_data['pricing_type']) : null;
					
					$wpdb->insert($t['unit_services'], [
						'unit_id' => $post_id,
						'service_id' => (int)$sid,
						'currency' => $c,
						'is_optional' => $is_opt,
						'price_override' => $price_override,
						'pricing_type' => $pricing_type
					]);
				}
			}
		}
		if (null !== filter_input(INPUT_POST, 'vstrb_service_tax_present', FILTER_SANITIZE_FULL_SPECIAL_CHARS)) {
			$tax_overrides = [];
			foreach (self::post_array('vstrb_service_tax') as $sid => $tax) {
				$sid = absint($sid);
				if (!$sid || !is_array($tax) || empty($posted_services[$sid]['enable'])) continue;
				$num = static function ($value) {
					$value = trim(str_replace(',', '.', sanitize_text_field((string) $value)));
					return $value === '' ? '' : (string) max(0, (float) $value);
				};
				$entry = ['percent' => $num($tax['percent'] ?? ''), 'surcharge' => $num($tax['surcharge'] ?? ''), 'adults_only' => empty($tax['adults_only']) ? '0' : '1', 'cap' => []];
				foreach ((array) ($tax['cap'] ?? []) as $cur => $cap) {
					$cur = strtoupper(sanitize_text_field((string) $cur));
					if (in_array($cur, $currencies, true)) $entry['cap'][$cur] = $num(is_array($cap) ? '' : $cap);
				}
				$tax_overrides[$sid] = $entry;
			}
			update_post_meta($post_id, '_vstrb_service_tax', $tax_overrides);
		}
		$new_services = self::post_array('vstrb_new_services');
		foreach ($new_services as $new_service) {
			if (!is_array($new_service)) continue;
			$name = sanitize_text_field($new_service['name'] ?? '');
			if ($name === '') continue;
			$pricing_type = sanitize_key($new_service['pricing_type'] ?? 'per_stay');
			if (!array_key_exists($pricing_type, self::get_service_pricing_types())) $pricing_type = 'per_stay';
			$price = max(0, (float) sanitize_text_field($new_service['price'] ?? '0'));
			$is_optional = (isset($new_service['optional']) && '0' === sanitize_text_field($new_service['optional'])) ? 0 : 1;
			$description = sanitize_textarea_field($new_service['description'] ?? '');
			$base_code = strtoupper(str_replace('-', '_', sanitize_title($new_service['code'] ?? $name)));
			$base_code = substr($base_code !== '' ? $base_code : 'SERVICE', 0, 54);
			$code = $base_code;
			$suffix = 2;
			while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['services']} WHERE code=%s", $code))) {
				$code = substr($base_code, 0, 54) . '_' . $suffix++;
			}
			$wpdb->insert($t['services'], ['name' => $name, 'code' => $code, 'pricing_type' => $pricing_type, 'price' => $price, 'description' => $description, 'is_active' => 1, 'is_optional' => $is_optional]);
			$service_id = (int) $wpdb->insert_id;
			if ($service_id > 0) {
				foreach ($currencies as $currency) {
					// These are column names in a plugin-owned metadata table, not a metadata lookup query.
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					$wpdb->insert($t['service_meta'], ['service_id' => $service_id, 'meta_key' => 'price_' . $currency, 'meta_value' => $price, 'locale' => null]);
					$wpdb->insert($t['unit_services'], ['unit_id' => $post_id, 'service_id' => $service_id, 'currency' => $currency, 'is_optional' => $is_optional, 'price_override' => null, 'pricing_type' => null]);
				}
			}
		}
		wp_cache_delete('vstrb_cpt_services_all', 'vstrb_cpt');
		wp_cache_delete('vstrb_cpt_unit_services_' . (int) $post_id, 'vstrb_cpt');

		// Save Amenities
		$wpdb->delete($t['unit_amenities'], ['unit_id' => $post_id]);
		$posted_amenities = self::post_array('vstrb_amenities');
		if (!empty($posted_amenities)) {
			foreach ($posted_amenities as $amenity_id) {
				$amenity_id = (int) $amenity_id;
				if ($amenity_id <= 0) {
					continue;
				}
				$wpdb->insert($t['unit_amenities'], [
					'unit_id' => $post_id,
					'amenity_id' => $amenity_id,
				]);
			}
		}
		$new_amenities = self::post_array('vstrb_new_amenities');
		$amenity_categories = self::amenity_category_labels();
		foreach ($new_amenities as $new_amenity) {
			if (!is_array($new_amenity)) continue;
			$name = sanitize_text_field($new_amenity['name'] ?? '');
			if ($name === '') continue;
			$category = sanitize_key($new_amenity['category'] ?? 'general');
			if (!isset($amenity_categories[$category])) $category = 'general';
			$description = sanitize_textarea_field($new_amenity['description'] ?? '');
			$base_code = strtoupper(str_replace('-', '_', sanitize_title($new_amenity['code'] ?? $name)));
			$base_code = substr($base_code !== '' ? $base_code : 'AMENITY', 0, 54);
			$code = $base_code;
			$suffix = 2;
			while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['amenities']} WHERE code=%s", $code))) {
				$code = substr($base_code, 0, 54) . '_' . $suffix++;
			}
			$wpdb->insert($t['amenities'], ['name' => $name, 'code' => $code, 'category' => $category, 'description' => $description, 'is_active' => 1]);
			$amenity_id = (int) $wpdb->insert_id;
			if ($amenity_id > 0) $wpdb->insert($t['unit_amenities'], ['unit_id' => $post_id, 'amenity_id' => $amenity_id]);
		}

		// Save Contact Fields
		$wpdb->delete($t['unit_contact_fields'], ['unit_id' => $post_id]);
		$posted_contact_fields = self::post_array('vstrb_contact_fields');
		if (isset($_POST['vstrb_wizard_add_terms']) && '1' === sanitize_text_field(wp_unslash($_POST['vstrb_wizard_add_terms']))) {
			$terms_field_id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['contact_fields']} WHERE field_key=%s LIMIT 1", 'terms_and_conditions'));
			if ($terms_field_id > 0) $posted_contact_fields[] = $terms_field_id;
		}
		$posted_contact_fields = array_unique(array_map('absint', $posted_contact_fields));
		if (!empty($posted_contact_fields)) {
			foreach ($posted_contact_fields as $fid) {
				$wpdb->insert($t['unit_contact_fields'], [
					'unit_id' => $post_id,
					'field_id' => (int)$fid
				]);
			}
		}
		$new_contact_fields = self::post_array('vstrb_new_contact_fields');
		foreach ($new_contact_fields as $new_field) {
			if (!is_array($new_field)) continue;
			$label = sanitize_text_field($new_field['name'] ?? '');
			if ($label === '') continue;
			$base_key = sanitize_key($label);
			$base_key = substr($base_key !== '' ? $base_key : 'custom_field', 0, 54);
			$field_key = $base_key;
			$suffix = 2;
			while ($wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['contact_fields']} WHERE field_key=%s", $field_key))) {
				$field_key = substr($base_key, 0, 54) . '_' . $suffix++;
			}
			$wpdb->insert($t['contact_fields'], ['field_key' => $field_key, 'is_active' => 1]);
			$field_id = (int) $wpdb->insert_id;
			if ($field_id > 0) {
				// These are column names in a plugin-owned metadata table, not a metadata lookup query.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				$wpdb->insert($t['contact_field_meta'], ['field_id' => $field_id, 'meta_key' => 'label', 'meta_value' => $label, 'locale' => null]);
				$wpdb->insert($t['unit_contact_fields'], ['unit_id' => $post_id, 'field_id' => $field_id]);
			}
		}
		wp_cache_delete('vstrb_cpt_contact_fields_all', 'vstrb_cpt');
		wp_cache_delete('vstrb_cpt_unit_contact_fields_' . (int) $post_id, 'vstrb_cpt');
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
}

add_action('init', ['VSTRB_CPT', 'register']);
