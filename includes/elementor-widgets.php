<?php
/**
 * Native Elementor widgets for apartment content.
 *
 * @package Vachr Short-Term Rental Reservations
 */
if (!defined('ABSPATH')) exit;

abstract class VSTRB_Elementor_Apartment_Widget extends \Elementor\Widget_Base {
	const TITLE_SUFFIX = ' – Vachr';

	abstract protected function shortcode_tag();
	abstract protected function shortcode_attributes(array $settings);

	public function get_name() {
		return static::WIDGET_NAME;
	}

	public function get_icon() {
		return static::WIDGET_ICON;
	}

	public function get_categories() {
		return ['vstrb-apartment'];
	}

	public function get_keywords() {
		return ['vachr', 'apartment', 'accommodation', 'booking'];
	}

	public function get_style_depends() {
		return ['vstrb-theme-integration', 'vstrb-tom-select', 'vstrb-frontend'];
	}

	public function get_script_depends() {
		return ['vstrb-frontend'];
	}

	protected function register_controls() {
		$this->start_controls_section('vstrb_content', [
			'label' => esc_html__('Content', 'elementor'),
			'tab' => \Elementor\Controls_Manager::TAB_CONTENT,
		]);

		$unit_options = ['' => esc_html__('Select an apartment', 'vachr-short-term-rental-reservations')];
		$units = get_posts([
			'post_type' => 'vstrb_unit',
			'post_status' => ['publish', 'draft', 'private'],
			'numberposts' => -1,
			'orderby' => 'title',
			'order' => 'ASC',
		]);
		foreach ($units as $unit) {
			$unit_options[(string) $unit->ID] = $unit->post_title . ' (#' . (int) $unit->ID . ')';
		}
		$this->add_control('unit', [
			'label' => esc_html__('Apartment', 'vachr-short-term-rental-reservations'),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => $unit_options,
			'default' => '',
		]);

		$language_options = ['' => esc_html__('Site language', 'vachr-short-term-rental-reservations')];
		$languages = array_map('trim', explode(',', (string) get_option('vstrb_available_languages', 'cs,en,sk,de,pl,fr,es,it,nl,pt,ru,uk,ja,zh')));
		foreach ($languages as $language) {
			$language = str_replace('-', '_', sanitize_text_field($language));
			if (preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) {
				$language_options[$language] = strtoupper($language);
			}
		}
		$this->add_control('language', [
			'label' => esc_html__('Language', 'vachr-short-term-rental-reservations'),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => $language_options,
			'default' => '',
		]);

		$this->add_control('section_title', [
			'label' => esc_html__('Title', 'elementor'),
			'type' => \Elementor\Controls_Manager::TEXT,
			'default' => str_replace(self::TITLE_SUFFIX, '', $this->get_title()),
			'dynamic' => ['active' => true],
		]);
		$this->end_controls_section();

		$this->register_apartment_controls();
		$this->register_style_controls();
		$this->add_heading_style_section();
	}

	protected function register_apartment_controls() {}

	protected function register_style_controls() {}

	protected function render() {
		$settings = $this->get_settings_for_display();
		if (\Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode()) {
			// Editor re-renders widgets via AJAX, so styles must be printed with the widget output.
			VSTRB_Shortcodes::enqueue_frontend();
			wp_print_styles(['vstrb-theme-integration', 'vstrb-tom-select', 'vstrb-frontend']);
		}
		$unit_id = absint($settings['unit'] ?? 0);
		if (!$unit_id || get_post_type($unit_id) !== 'vstrb_unit') {
			if (\Elementor\Plugin::$instance->editor->is_edit_mode()) {
				echo '<div class="vstrb-elementor-placeholder">' . esc_html__('Select an apartment', 'vachr-short-term-rental-reservations') . '</div>';
			}
			return;
		}

		if (trim((string) ($settings['section_title'] ?? '')) !== '') {
			echo '<h2 class="vstrb-elementor-widget__heading">' . esc_html($settings['section_title']) . '</h2>';
		}
		$attributes = ['unit' => $unit_id];
		$language = sanitize_text_field((string) ($settings['language'] ?? ''));
		if ($language !== '' && preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) {
			$attributes['language'] = $language;
		}
		$attributes = array_merge($attributes, $this->shortcode_attributes($settings));
		$shortcode = '[' . $this->shortcode_tag();
		foreach ($attributes as $name => $value) {
			if ($value === '' || $value === null) continue;
			$shortcode .= ' ' . sanitize_key($name) . '="' . esc_attr((string) $value) . '"';
		}
		$shortcode .= ']';
		echo do_shortcode($shortcode); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	protected function add_select_control($name, $label, array $options, $default) {
		$this->add_control($name, [
			'label' => esc_html($label),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => $options,
			'default' => $default,
		]);
	}

	protected function add_switch_control($name, $label, $default = '') {
		$this->add_control($name, [
			'label' => esc_html($label),
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'label_on' => esc_html__('Yes', 'elementor'),
			'label_off' => esc_html__('No', 'elementor'),
			'return_value' => '1',
			'default' => $default,
		]);
	}

	/** Yes / No / "use global setting" selector; empty value is omitted from the shortcode. */
	protected function add_tristate_control($name, $label, array $condition = []) {
		$args = [
			'label' => esc_html($label),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => [
				'' => esc_html__('Use global setting', 'vachr-short-term-rental-reservations'),
				'1' => esc_html__('Yes', 'elementor'),
				'0' => esc_html__('No', 'elementor'),
			],
			'default' => '',
		];
		if ($condition) $args['condition'] = $condition;
		$this->add_control($name, $args);
	}

	/** Style tab section: typography + colour for one or more elements inside the widget. */
	protected function add_text_style_section($id, $label, $selector, $with_background = false) {
		$this->start_controls_section($id, ['label' => $label, 'tab' => \Elementor\Controls_Manager::TAB_STYLE]);
		$this->add_group_control(\Elementor\Group_Control_Typography::get_type(), [
			'name' => $id . '_typography',
			'selector' => '{{WRAPPER}} ' . $selector,
		]);
		$this->add_control($id . '_color', [
			'label' => esc_html__('Text Color', 'elementor'),
			'type' => \Elementor\Controls_Manager::COLOR,
			'selectors' => ['{{WRAPPER}} ' . $selector => 'color: {{VALUE}};'],
		]);
		if ($with_background) {
			$this->add_control($id . '_background', [
				'label' => esc_html__('Background Color', 'elementor'),
				'type' => \Elementor\Controls_Manager::COLOR,
				'selectors' => ['{{WRAPPER}} ' . $selector => 'background: {{VALUE}};'],
			]);
		}
		$this->end_controls_section();
	}

	protected function add_heading_style_section() {
		$this->add_text_style_section('vstrb_style_heading', esc_html__('Title', 'elementor'), '.vstrb-elementor-widget__heading');
	}

	protected function design_options() {
		return class_exists('VSTRB_Shortcodes') ? VSTRB_Shortcodes::booking_form_design_options() : [];
	}

	protected function currency_options() {
		$raw = array_map('trim', explode(',', (string) get_option('vstrb_available_currencies', 'EUR')));
		$options = [];
		foreach ($raw as $currency) {
			$currency = strtoupper(sanitize_text_field($currency));
			if (preg_match('/^[A-Z]{3}$/', $currency)) $options[$currency] = $currency;
		}
		return $options ?: ['EUR' => 'EUR'];
	}
}

class VSTRB_Elementor_Unit_Gallery_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-unit-gallery';
	const WIDGET_TITLE = 'Apartment gallery';
	const WIDGET_ICON = 'eicon-gallery-grid';
	protected function shortcode_tag() { return 'vstrb_unit_gallery'; }
	public function get_title() { return esc_html__('Photos', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }
	protected function register_apartment_controls() {
		$this->start_controls_section('vstrb_gallery', ['label' => esc_html__('Settings', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_control('columns', ['label' => esc_html__('Columns', 'elementor'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 8, 'default' => 3]);
		$this->add_select_control('size', esc_html__('Image Size', 'elementor'), ['thumbnail' => esc_html__('Thumbnail', 'elementor'), 'medium' => esc_html__('Medium', 'elementor'), 'large' => esc_html__('Large', 'elementor'), 'full' => esc_html__('Full', 'elementor')], 'large');
		$this->add_select_control('ratio', esc_html__('Aspect Ratio', 'elementor'), ['original' => esc_html__('Original', 'elementor'), 'square' => '1:1', '4-3' => '4:3', '3-2' => '3:2', '16-9' => '16:9'], '4-3');
		$this->add_select_control('fit', esc_html__('Image Fit', 'elementor'), ['cover' => esc_html__('Cover', 'elementor'), 'contain' => esc_html__('Contain', 'elementor')], 'cover');
		$this->add_select_control('desktop_layout', esc_html__('Desktop display', 'vachr-short-term-rental-reservations'), ['gallery' => esc_html__('Classic gallery', 'vachr-short-term-rental-reservations'), 'carousel' => esc_html__('Carousel', 'vachr-short-term-rental-reservations')], 'gallery');
		$this->add_select_control('mobile_layout', esc_html__('Mobile display', 'vachr-short-term-rental-reservations'), ['gallery' => esc_html__('Classic gallery', 'vachr-short-term-rental-reservations'), 'carousel' => esc_html__('Carousel', 'vachr-short-term-rental-reservations')], 'carousel');
		$this->add_select_control('link', esc_html__('Link', 'elementor'), ['lightbox' => esc_html__('Lightbox', 'elementor'), 'file' => esc_html__('Media File', 'elementor'), 'none' => esc_html__('None', 'elementor')], 'lightbox');
		$this->add_switch_control('captions', esc_html__('Caption', 'elementor'));
			$cond = ['captions' => '1'];
			$this->add_control('caption_position', ['label' => esc_html__('Caption position', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ['below' => esc_html__('Below image', 'vachr-short-term-rental-reservations'), 'overlay' => esc_html__('Over image', 'vachr-short-term-rental-reservations')], 'default' => 'below', 'condition' => $cond]);
			$this->add_control('caption_overlay_position', ['label' => esc_html__('Vertical position', 'elementor'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ['bottom' => esc_html__('Bottom', 'elementor'), 'top' => esc_html__('Top', 'elementor')], 'default' => 'bottom', 'condition' => $cond + ['caption_position' => 'overlay']]);
			$this->add_control('caption_align', ['label' => esc_html__('Alignment', 'elementor'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ['left' => esc_html__('Left', 'elementor'), 'center' => esc_html__('Center', 'elementor'), 'right' => esc_html__('Right', 'elementor')], 'default' => 'center', 'condition' => $cond]);
			foreach (['top' => 'Top', 'right' => 'Right', 'bottom' => 'Bottom', 'left' => 'Left'] as $side => $side_label) {
				$this->add_control('caption_offset_' . $side, ['label' => esc_html__('Offset', 'vachr-short-term-rental-reservations') . ' – ' . esc_html__($side_label, 'elementor') . ' (px)', 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 50, 'default' => 0, 'condition' => $cond + ['caption_position' => 'overlay']]);
			}
		$this->end_controls_section();
	}
	protected function shortcode_attributes(array $s) {
			$attributes = ['columns' => max(1, min(8, absint($s['columns'] ?? 3))), 'size' => sanitize_key($s['size'] ?? 'large'), 'ratio' => sanitize_key($s['ratio'] ?? '4-3'), 'fit' => sanitize_key($s['fit'] ?? 'cover'), 'link' => sanitize_key($s['link'] ?? 'lightbox'), 'desktop_layout' => in_array(($s['desktop_layout'] ?? ''), ['gallery', 'carousel'], true) ? $s['desktop_layout'] : 'gallery', 'mobile_layout' => in_array(($s['mobile_layout'] ?? ''), ['gallery', 'carousel'], true) ? $s['mobile_layout'] : 'carousel', 'captions' => ($s['captions'] ?? '') === '1' ? '1' : '0'];
			if ($attributes['captions'] === '1') {
				$attributes['caption_position'] = ($s['caption_position'] ?? '') === 'overlay' ? 'overlay' : 'below';
				$attributes['caption_overlay_position'] = ($s['caption_overlay_position'] ?? '') === 'top' ? 'top' : 'bottom';
				$align = $s['caption_align'] ?? 'center';
				$attributes['caption_align'] = in_array($align, ['left', 'center', 'right'], true) ? $align : 'center';
				foreach (['top', 'right', 'bottom', 'left'] as $side) {
					$attributes['caption_offset_' . $side] = max(0, min(50, absint($s['caption_offset_' . $side] ?? 0)));
				}
			}
			return $attributes;
		}
		protected function register_style_controls() {
			$this->start_controls_section('vstrb_gallery_caption_style', ['label' => esc_html__('Caption', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_STYLE, 'condition' => ['captions' => '1']]);
			$selector = '{{WRAPPER}} .vstrb-unit-gallery .vstrb-unit-gallery__caption';
			$this->add_group_control(\Elementor\Group_Control_Typography::get_type(), ['name' => 'caption_typography', 'selector' => $selector]);
			$this->add_control('caption_color', ['label' => esc_html__('Text Color', 'elementor'), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => [$selector => 'color: {{VALUE}};']]);
			$this->add_control('caption_background', ['label' => esc_html__('Background Color', 'elementor'), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => [$selector => 'background: {{VALUE}};']]);
			$this->end_controls_section();
		}
}

class VSTRB_Elementor_Unit_Description_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-unit-description';
	const WIDGET_TITLE = 'Apartment description';
	const WIDGET_ICON = 'eicon-editor-paragraph';
	protected function shortcode_tag() { return 'vstrb_unit_description'; }
	public function get_title() { return esc_html__('Description', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }
	protected function shortcode_attributes(array $s) { return []; }
		protected function register_style_controls() {
			$this->add_text_style_section('vstrb_style_text', esc_html__('Text', 'elementor'), '.vstrb-unit-description, {{WRAPPER}} .vstrb-unit-description p');
		}
}

class VSTRB_Elementor_Unit_Details_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-unit-details';
	const WIDGET_TITLE = 'Property details';
	const WIDGET_ICON = 'eicon-info-circle';
	protected function shortcode_tag() { return 'vstrb_unit_details'; }
		protected function register_style_controls() {
			$this->add_text_style_section('vstrb_style_label', esc_html__('Label', 'vachr-short-term-rental-reservations'), '.vstrb-unit-details__item dt, {{WRAPPER}} .vstrb-unit-details__label');
			$this->add_text_style_section('vstrb_style_value', esc_html__('Value', 'vachr-short-term-rental-reservations'), '.vstrb-unit-details__value');
			$this->start_controls_section('vstrb_style_icon', ['label' => esc_html__('Icon', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_STYLE, 'condition' => ['display' => 'icons']]);
			$this->add_control('vstrb_style_icon_color', ['label' => esc_html__('Color', 'elementor'), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .vstrb-unit-details__icon' => 'color: {{VALUE}};']]);
			$this->add_control('vstrb_style_icon_size', ['label' => esc_html__('Size', 'elementor'), 'type' => \Elementor\Controls_Manager::SLIDER, 'range' => ['px' => ['min' => 10, 'max' => 64]], 'selectors' => ['{{WRAPPER}} .vstrb-unit-details__icon svg' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};']]);
			$this->end_controls_section();
		}
	public function get_title() { return esc_html__('Property details', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }
	protected function register_apartment_controls() {
		$this->start_controls_section('vstrb_details', ['label' => esc_html__('Settings', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_control('show', [
			'label' => esc_html__('Fields to show', 'vachr-short-term-rental-reservations'),
			'type' => \Elementor\Controls_Manager::SELECT2,
			'multiple' => true,
			'options' => [
				'capacity' => esc_html__('Capacity (guests)', 'vachr-short-term-rental-reservations'),
				'children' => esc_html__('Maximum children', 'vachr-short-term-rental-reservations'),
				'rooms' => esc_html__('Rooms', 'vachr-short-term-rental-reservations'),
				'bedrooms' => esc_html__('Bedrooms', 'vachr-short-term-rental-reservations'),
				'bathrooms' => esc_html__('Bathrooms', 'vachr-short-term-rental-reservations'),
				'beds' => esc_html__('Beds', 'vachr-short-term-rental-reservations'),
				'area' => esc_html__('Floor area', 'vachr-short-term-rental-reservations'),
				'floor' => esc_html__('Floor', 'vachr-short-term-rental-reservations'),
				'address' => esc_html__('Address', 'vachr-short-term-rental-reservations'),
			],
			'default' => [],
		]);
		$this->add_select_control('layout', esc_html__('Layout', 'elementor'), ['compact' => esc_html__('Compact', 'elementor'), 'grid' => esc_html__('Grid', 'elementor'), 'table' => esc_html__('Table', 'elementor')], 'compact');
		$this->add_select_control('display', esc_html__('Display', 'elementor'), ['icons' => esc_html__('Icons', 'elementor'), 'text' => esc_html__('Text', 'elementor')], 'icons');
		$this->end_controls_section();
	}
	protected function shortcode_attributes(array $s) {
		$show = is_array($s['show'] ?? null) ? implode(',', array_map('sanitize_key', $s['show'])) : sanitize_text_field($s['show'] ?? '');
		return ['show' => $show, 'layout' => in_array(($s['layout'] ?? ''), ['compact', 'grid', 'table'], true) ? $s['layout'] : 'compact', 'display' => in_array(($s['display'] ?? ''), ['icons', 'text'], true) ? $s['display'] : 'icons'];
	}
}

class VSTRB_Elementor_Unit_Amenities_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-unit-amenities';
	const WIDGET_TITLE = 'Amenities';
	const WIDGET_ICON = 'eicon-check-circle';
	protected function shortcode_tag() { return 'vstrb_unit_amenity_list'; }
	public function get_title() { return esc_html__('Amenities', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }
	protected function register_apartment_controls() {
		$this->start_controls_section('vstrb_amenities', ['label' => esc_html__('Settings', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_switch_control('show_descriptions', esc_html__('Show descriptions', 'vachr-short-term-rental-reservations'));
		$this->add_switch_control('grouped', esc_html__('Group by category', 'vachr-short-term-rental-reservations'));
		$this->end_controls_section();
	}
	protected function register_style_controls() {
			$this->add_text_style_section('vstrb_style_items', esc_html__('Items', 'elementor'), '.vstrb-unit-amenity-list li > span');
			$this->add_text_style_section('vstrb_style_descriptions', esc_html__('Descriptions', 'vachr-short-term-rental-reservations'), '.vstrb-unit-amenity-list small');
		}
		protected function shortcode_attributes(array $s) { return ['show_descriptions' => ($s['show_descriptions'] ?? '') === '1' ? '1' : '0', 'grouped' => ($s['grouped'] ?? '') === '1' ? '1' : '0']; }
}

class VSTRB_Elementor_Availability_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-availability-calendar';
	const WIDGET_TITLE = 'Availability calendar';
	const WIDGET_ICON = 'eicon-calendar';
	protected function shortcode_tag() { return 'vstrb_availability_calendar'; }
		protected function register_style_controls() {
			$this->start_controls_section('vstrb_calendar_design', ['label' => esc_html__('Design', 'vachr-short-term-rental-reservations'), 'tab' => \Elementor\Controls_Manager::TAB_STYLE]);
			$this->add_select_control('design', esc_html__('Design', 'vachr-short-term-rental-reservations'), ['' => esc_html__('Use global setting', 'vachr-short-term-rental-reservations')] + $this->design_options(), '');
			$this->end_controls_section();
		}
	public function get_title() { return esc_html__('Availability calendar', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }
	protected function register_apartment_controls() {
		$this->start_controls_section('vstrb_calendar', ['label' => esc_html__('Settings', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_control('months', ['label' => esc_html__('Months', 'elementor'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 12, 'default' => 3]);
		$this->add_control('grid', ['label' => esc_html__('Columns', 'elementor'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 6, 'default' => 3]);
		$this->add_control('currency', ['label' => esc_html__('Currency', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $this->currency_options(), 'default' => strtoupper((string) get_option('vstrb_base_currency', 'EUR'))]);
		$this->end_controls_section();
	}
	protected function shortcode_attributes(array $s) { $months = max(1, min(12, absint($s['months'] ?? 3))); $design = sanitize_key($s['design'] ?? ''); return ['design' => array_key_exists($design, $this->design_options()) ? $design : '', 'months' => $months, 'grid' => max(1, min(6, $months, absint($s['grid'] ?? 3))), 'currency' => strtoupper(sanitize_text_field($s['currency'] ?? 'EUR'))]; }
}

class VSTRB_Elementor_Booking_Form_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-booking-form';
	const WIDGET_TITLE = 'Booking form';
	const WIDGET_ICON = 'eicon-form-horizontal';
	protected function shortcode_tag() { return 'vstrb_booking_form'; }
	public function get_title() { return esc_html__('Booking form', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }
	protected function register_apartment_controls() {
		$this->start_controls_section('vstrb_booking', ['label' => esc_html__('Settings', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_control('months', ['label' => esc_html__('Months', 'elementor'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 12, 'default' => 0]);
		$this->add_control('grid', ['label' => esc_html__('Columns', 'elementor'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 6, 'default' => 0]);
		$this->add_control('currency', ['label' => esc_html__('Currency', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $this->currency_options(), 'default' => strtoupper((string) get_option('vstrb_base_currency', 'EUR'))]);
		$this->add_select_control('layout', esc_html__('Layout', 'elementor'), ['' => esc_html__('Use global setting', 'vachr-short-term-rental-reservations'), 'stacked' => esc_html__('Stacked', 'vachr-short-term-rental-reservations'), 'two-column' => esc_html__('Two columns', 'vachr-short-term-rental-reservations'), 'compact' => esc_html__('Compact', 'elementor')], '');
			$this->add_select_control('design', esc_html__('Design', 'vachr-short-term-rental-reservations'), ['' => esc_html__('Use global setting', 'vachr-short-term-rental-reservations')] + $this->design_options(), '');
			$this->add_control('field_order', ['label' => esc_html__('Contact field order override', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'description' => esc_html__('Leave blank to use the global order. Available fields: first_name, last_name, gender, country, email, phone, custom_fields, note.', 'vachr-short-term-rental-reservations')]);
			$this->add_control('availability_days', ['label' => esc_html__('Availability days', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 730, 'default' => '']);
			$this->add_tristate_control('show_gender', esc_html__('Show gender', 'vachr-short-term-rental-reservations'));
			$this->add_tristate_control('show_country', esc_html__('Show country', 'vachr-short-term-rental-reservations'));
			$this->add_control('country', ['label' => esc_html__('Default country (ISO code)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'CZ']);
			$this->add_tristate_control('show_children', esc_html__('Show children', 'vachr-short-term-rental-reservations'));
			$this->add_tristate_control('show_children_ages', esc_html__('Show children ages', 'vachr-short-term-rental-reservations'));
			$this->add_control('consent_key', ['label' => esc_html__('Extra consent key', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '']);
			$this->add_control('consent_label', ['label' => esc_html__('Extra consent label', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXTAREA, 'default' => '']);
			$this->add_switch_control('consent_required', esc_html__('Extra consent required', 'vachr-short-term-rental-reservations'));
			$this->add_control('discount_code', ['label' => esc_html__('Discount code', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '']);
			$this->add_tristate_control('defer', esc_html__('Load form on demand (lazy)', 'vachr-short-term-rental-reservations'));
		$this->add_control('order', ['label' => esc_html__('Booking form section order override', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'description' => esc_html__('Leave blank to use the global order. Otherwise use comma-separated sections; omitted sections are appended automatically.', 'vachr-short-term-rental-reservations')]);
		$this->add_switch_control('payment_override', esc_html__('Override global payment methods', 'vachr-short-term-rental-reservations'));
		foreach (['stripe' => 'Payment card (Stripe)', 'mollie' => 'Payment card (Mollie)', 'paypal' => 'PayPal', 'bank_transfer' => 'Bank transfer', 'cash' => 'Cash'] as $key => $label) {
			$this->add_switch_control('enable_' . $key, esc_html__($label, 'vachr-short-term-rental-reservations'));
		}
		$this->end_controls_section();
	}
	protected function shortcode_attributes(array $s) {
		$attributes = [];
		$months = absint($s['months'] ?? 0);
		$grid = absint($s['grid'] ?? 0);
		if ($months > 0) $attributes['months'] = min(12, $months);
		if ($grid > 0) $attributes['grid'] = min(6, $months > 0 ? $months : 12, $grid);
		$currency = strtoupper(sanitize_text_field($s['currency'] ?? ''));
		if ($currency !== '') $attributes['currency'] = $currency;
		$layout = sanitize_key($s['layout'] ?? '');
		if (in_array($layout, ['stacked', 'two-column', 'compact'], true)) $attributes['layout'] = $layout;
		$order = sanitize_text_field($s['order'] ?? '');
		if ($order !== '') $attributes['order'] = $order;
		$design = sanitize_key($s['design'] ?? '');
			if ($design !== '' && array_key_exists($design, $this->design_options())) $attributes['design'] = $design;
			$field_order = sanitize_text_field($s['field_order'] ?? '');
			if ($field_order !== '') $attributes['field_order'] = $field_order;
			$availability_days = absint($s['availability_days'] ?? 0);
			if ($availability_days > 0) $attributes['availability_days'] = min(730, $availability_days);
			foreach (['show_gender', 'show_country', 'show_children', 'show_children_ages', 'defer'] as $flag) {
				if (in_array(($s[$flag] ?? ''), ['0', '1'], true)) $attributes[$flag] = $s[$flag];
			}
			$country = strtoupper(sanitize_text_field($s['country'] ?? ''));
			if (preg_match('/^[A-Z]{2}$/', $country)) $attributes['country'] = $country;
			$consent_key = sanitize_key($s['consent_key'] ?? '');
			$consent_label = trim(sanitize_textarea_field($s['consent_label'] ?? ''));
			if ($consent_key !== '' && $consent_label !== '') {
				$attributes['consent_key'] = $consent_key;
				$attributes['consent_label'] = $consent_label;
				$attributes['consent_required'] = ($s['consent_required'] ?? '') === '1' ? '1' : '0';
			}
			$discount_code = sanitize_text_field($s['discount_code'] ?? '');
			if ($discount_code !== '') $attributes['discount_code'] = $discount_code;
			if (($s['payment_override'] ?? '') === '1') {
			foreach (['stripe', 'mollie', 'paypal', 'bank_transfer', 'cash'] as $method) {
				$attributes['enable_' . $method] = ($s['enable_' . $method] ?? '') === '1' ? '1' : '0';
			}
		}
		return $attributes;
	}
}

class VSTRB_Elementor_Search_Widget extends VSTRB_Elementor_Apartment_Widget {
	const WIDGET_NAME = 'vstrb-search';
	const WIDGET_TITLE = 'Accommodation search';
	const WIDGET_ICON = 'eicon-search';
	protected function shortcode_tag() { return 'vstrb_search'; }
	public function get_title() { return esc_html__('Accommodation search', 'vachr-short-term-rental-reservations') . self::TITLE_SUFFIX; }

	protected function register_controls() {
		$card_defaults = VSTRB_Shortcodes::search_card_defaults();
		$global = esc_html__('Use global setting', 'vachr-short-term-rental-reservations');

		$this->start_controls_section('vstrb_search', ['label' => esc_html__('Search', 'vachr-short-term-rental-reservations'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$templates = VSTRB_Shortcodes::search_template_options();
		$this->add_control('template', [
			'label' => esc_html__('Template', 'vachr-short-term-rental-reservations'),
			'type' => \Elementor\Controls_Manager::SELECT,
			'options' => $templates,
			'default' => 'classic',
			'description' => esc_html__('A template sets the form look and the default result layout, description, amenities and link. Individual options below still override it.', 'vachr-short-term-rental-reservations'),
		]);
		$unit_options = [];
		foreach (get_posts(['post_type' => 'vstrb_unit', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $unit) {
			$unit_options[(string) $unit->ID] = $unit->post_title . ' (#' . (int) $unit->ID . ')';
		}
		$this->add_control('units', [
			'label' => esc_html__('Searched accommodation', 'vachr-short-term-rental-reservations'),
			'type' => \Elementor\Controls_Manager::SELECT2,
			'multiple' => true,
			'options' => $unit_options,
			'default' => [],
			'description' => esc_html__('Leave empty to search all accommodation.', 'vachr-short-term-rental-reservations'),
		]);
		$this->add_select_control('form_labels', esc_html__('Field labels', 'vachr-short-term-rental-reservations'), VSTRB_Shortcodes::search_label_options(), 'text');
		$this->add_control('country', ['label' => esc_html__('Default country (ISO code)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'CZ']);
		$this->add_control('phone_prefix', ['label' => esc_html__('Default phone prefix', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'placeholder' => '+420', 'description' => esc_html__('Leave blank to use the selected country or browser locale.', 'vachr-short-term-rental-reservations')]);
		$this->add_tristate_control('show_country', esc_html__('Show country field', 'vachr-short-term-rental-reservations'));
		$this->add_control('initial_results', ['label' => esc_html__('Initial accommodation results (0 to disable)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 100, 'default' => 3]);
		$this->add_control('currency', ['label' => esc_html__('Currency', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ['' => $global] + $this->currency_options(), 'default' => '']);
		$language_options = ['' => esc_html__('Site language', 'vachr-short-term-rental-reservations')];
		foreach (array_map('trim', explode(',', (string) get_option('vstrb_available_languages', 'cs,en,sk,de,pl,fr,es,it,nl,pt,ru,uk,ja,zh'))) as $language) {
			$language = str_replace('-', '_', sanitize_text_field($language));
			if (preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) $language_options[$language] = strtoupper($language);
		}
		$this->add_control('language', ['label' => esc_html__('Language', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $language_options, 'default' => '']);
		$this->add_tristate_control('show_rooms', esc_html__('Rooms filter', 'vachr-short-term-rental-reservations'));
		$this->add_tristate_control('show_area', esc_html__('Area filter', 'vachr-short-term-rental-reservations'));
		$this->add_tristate_control('show_location', esc_html__('Address filter', 'vachr-short-term-rental-reservations'));
		$this->add_tristate_control('show_amenity_filter', esc_html__('Amenities filter', 'vachr-short-term-rental-reservations'));
		$this->end_controls_section();

		$this->start_controls_section('vstrb_search_results', ['label' => esc_html__('Results', 'vachr-short-term-rental-reservations'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_select_control('result_layout', esc_html__('Result layout override', 'vachr-short-term-rental-reservations'), ['' => $global] + VSTRB_Shortcodes::search_card_layout_options(), '');
		$this->add_select_control('show_description', esc_html__('Apartment description', 'vachr-short-term-rental-reservations'), [
			'' => $global,
			'none' => esc_html__('Hide', 'vachr-short-term-rental-reservations'),
			'short' => esc_html__('Short excerpt', 'vachr-short-term-rental-reservations'),
			'full' => esc_html__('Full text', 'vachr-short-term-rental-reservations'),
		], '');
		$this->add_tristate_control('show_amenities', esc_html__('Amenities list', 'vachr-short-term-rental-reservations'));
		$this->add_control('amenities_limit', ['label' => esc_html__('Maximum amenities shown (0 = all)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 100, 'default' => '', 'condition' => ['show_amenities!' => '0']]);
		$this->add_tristate_control('show_link', esc_html__('Apartment page link', 'vachr-short-term-rental-reservations'));
		$this->add_select_control('select_action', esc_html__('After clicking Select', 'vachr-short-term-rental-reservations'), [
			'' => $global,
			'detail' => esc_html__('Show all apartment details, then the booking form', 'vachr-short-term-rental-reservations'),
			'page' => esc_html__('Open the apartment page', 'vachr-short-term-rental-reservations'),
			'booking' => esc_html__('Open the booking form directly', 'vachr-short-term-rental-reservations'),
		], '');
		$this->add_select_control('design', esc_html__('Design', 'vachr-short-term-rental-reservations'), ['' => $global] + $this->design_options(), '');
		$this->end_controls_section();

		$this->start_controls_section('vstrb_search_style', ['label' => esc_html__('Search form', 'vachr-short-term-rental-reservations'), 'tab' => \Elementor\Controls_Manager::TAB_STYLE]);
		$this->add_control('form_background', ['label' => esc_html__('Background Color', 'elementor'), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .vstrb-search-form' => 'background: {{VALUE}};']]);
		$this->add_control('button_background', ['label' => esc_html__('Button Color', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::COLOR, 'selectors' => ['{{WRAPPER}} .vstrb-search-submit' => 'background: {{VALUE}}; border-color: {{VALUE}};']]);
		$this->end_controls_section();
		$this->add_text_style_section('vstrb_style_card_title', esc_html__('Result title', 'vachr-short-term-rental-reservations'), '.vstrb-search-card-title');
		$this->add_text_style_section('vstrb_style_card_price', esc_html__('Result price', 'vachr-short-term-rental-reservations'), '.vstrb-search-card-price strong');
	}

	protected function shortcode_attributes(array $s) {
		$attributes = [];
		$template = sanitize_key($s['template'] ?? '');
		if ($template !== '' && $template !== 'classic' && array_key_exists($template, VSTRB_Shortcodes::search_template_options())) $attributes['template'] = $template;
		$units = is_array($s['units'] ?? null) ? $s['units'] : explode(',', (string) ($s['units'] ?? ''));
		$units = implode(',', array_filter(array_map('absint', $units)));
		if ($units !== '') $attributes['units'] = $units;
		if (($s['form_labels'] ?? '') === 'icons') $attributes['form_labels'] = 'icons';
		$attributes['initial_results'] = max(0, min(100, absint($s['initial_results'] ?? 3)));
		$currency = strtoupper(sanitize_text_field($s['currency'] ?? ''));
		if (preg_match('/^[A-Z]{3}$/', $currency)) $attributes['currency'] = $currency;
		$language = sanitize_text_field($s['language'] ?? '');
		if (preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/i', $language)) $attributes['language'] = $language;
		$country = strtoupper(sanitize_text_field($s['country'] ?? ''));
		if (VSTRB_Countries::is_valid($country)) $attributes['country'] = $country;
		$phone_prefix = sanitize_text_field($s['phone_prefix'] ?? '');
		if (preg_match('/^\+[0-9]{1,4}$/', $phone_prefix) && in_array($phone_prefix, array_column(VSTRB_Countries::phone_codes(), 'prefix'), true)) $attributes['phone_prefix'] = $phone_prefix;
		$result_layout = sanitize_key($s['result_layout'] ?? '');
		if (array_key_exists($result_layout, VSTRB_Shortcodes::search_card_layout_options())) $attributes['result_layout'] = $result_layout;
		$description = sanitize_key($s['show_description'] ?? '');
		if (in_array($description, ['none', 'short', 'full'], true)) $attributes['show_description'] = $description;
		$select_action = sanitize_key($s['select_action'] ?? '');
		if (in_array($select_action, ['detail', 'page', 'booking'], true)) $attributes['select_action'] = $select_action;
		foreach (['show_rooms', 'show_area', 'show_location', 'show_amenity_filter', 'show_amenities', 'show_link', 'show_country'] as $flag) {
			if (in_array(($s[$flag] ?? ''), ['0', '1'], true)) $attributes[$flag] = $s[$flag];
		}
		if (($s['amenities_limit'] ?? '') !== '' && is_numeric($s['amenities_limit'])) $attributes['amenities_limit'] = max(0, min(100, absint($s['amenities_limit'])));
		$design = sanitize_key($s['design'] ?? '');
		if ($design !== '' && array_key_exists($design, $this->design_options())) $attributes['design'] = $design;
		return $attributes;
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		if (\Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode()) {
			VSTRB_Shortcodes::enqueue_frontend();
			wp_print_styles(['vstrb-theme-integration', 'vstrb-tom-select', 'vstrb-frontend']);
		}
		$shortcode = '[vstrb_search';
		foreach ($this->shortcode_attributes($settings) as $name => $value) {
			if ($value === '' || $value === null) continue;
			$shortcode .= ' ' . sanitize_key($name) . '="' . esc_attr((string) $value) . '"';
		}
		echo do_shortcode($shortcode . ']'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

final class VSTRB_Elementor_Staff_Bookings_Widget extends \Elementor\Widget_Base {
	public function get_name() { return 'vstrb-staff-bookings'; }
	public function get_title() { return esc_html__('Staff bookings', 'vachr-short-term-rental-reservations') . VSTRB_Elementor_Apartment_Widget::TITLE_SUFFIX; }
	public function get_icon() { return 'eicon-table'; }
	public function get_categories() { return ['vstrb-apartment']; }
	public function get_keywords() { return ['vachr', 'staff', 'cleaning', 'arrivals', 'bookings']; }
	public function get_style_depends() { return ['vstrb-theme-integration', 'vstrb-frontend']; }

	private function add_switch($name, $label, $default, $description = '') {
		$this->add_control($name, [
			'label' => $label,
			'type' => \Elementor\Controls_Manager::SWITCHER,
			'label_on' => esc_html__('Yes', 'elementor'),
			'label_off' => esc_html__('No', 'elementor'),
			'return_value' => '1',
			'default' => $default,
			'description' => $description,
		]);
	}

	protected function register_controls() {
		$this->start_controls_section('vstrb_staff', ['label' => esc_html__('Staff list', 'vachr-short-term-rental-reservations'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_control('email', ['label' => esc_html__('Staff email (access rule)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'placeholder' => 'cleaner@example.com', 'description' => esc_html__('Must be an email set up as a staff recipient in the plugin settings.', 'vachr-short-term-rental-reservations')]);
		$unit_options = ['' => esc_html__('All apartments', 'vachr-short-term-rental-reservations')];
		foreach (get_posts(['post_type' => 'vstrb_unit', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $unit) {
			$unit_options[(string) $unit->ID] = $unit->post_title . ' (#' . (int) $unit->ID . ')';
		}
		$this->add_control('unit', ['label' => esc_html__('Apartment', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $unit_options, 'default' => '']);
		$this->add_control('days', ['label' => esc_html__('Days ahead (0 = all)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 0, 'max' => 365, 'default' => 0]);
		$this->add_control('limit', ['label' => esc_html__('Maximum bookings', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::NUMBER, 'min' => 1, 'max' => 200, 'default' => 50]);
		$this->add_control('fields', [
			'label' => esc_html__('Visible data', 'vachr-short-term-rental-reservations'),
			'type' => \Elementor\Controls_Manager::SELECT2,
			'multiple' => true,
			'options' => VSTRB_Staff_Access::field_labels(),
			'default' => [],
			'description' => esc_html__('Leave empty to use the visible data of the staff rule. A selection can only narrow the rule.', 'vachr-short-term-rental-reservations'),
		]);
		$this->add_control('status', ['label' => esc_html__('Bookings', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ['active' => esc_html__('Active only', 'vachr-short-term-rental-reservations'), 'all' => esc_html__('All (incl. cancelled)', 'vachr-short-term-rental-reservations')], 'default' => 'active']);
		$this->add_switch('include_imported', esc_html__('Include imported bookings (Airbnb, Booking.com…)', 'vachr-short-term-rental-reservations'), '', esc_html__('Shows reservations imported through iCal.', 'vachr-short-term-rental-reservations'));
		$this->add_switch('include_registrations', esc_html__('Show guest registrations', 'vachr-short-term-rental-reservations'), '1');
		$this->end_controls_section();

		$this->start_controls_section('vstrb_staff_permissions', ['label' => esc_html__('Staff permissions', 'vachr-short-term-rental-reservations'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$this->add_switch('allow_status_edit', esc_html__('Staff can change reservation status', 'vachr-short-term-rental-reservations'), '1');
		$this->add_switch('allow_payment_edit', esc_html__('Staff can mark payment as paid', 'vachr-short-term-rental-reservations'), '1');
		$this->end_controls_section();
	}

	protected function render() {
		$s = $this->get_settings_for_display();
		if (\Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode()) {
			VSTRB_Shortcodes::enqueue_frontend();
			wp_print_styles(['vstrb-theme-integration', 'vstrb-frontend']);
		}
		$fields = is_array($s['fields'] ?? null) ? implode(',', array_map('sanitize_key', $s['fields'])) : '';
		$attributes = [
			'email' => sanitize_email((string) ($s['email'] ?? '')),
			'unit' => absint($s['unit'] ?? 0),
			'days' => max(0, min(365, absint($s['days'] ?? 0))),
			'limit' => max(1, min(200, absint($s['limit'] ?? 50))),
			'status' => ($s['status'] ?? '') === 'all' ? 'all' : 'active',
			'fields' => $fields,
			'include_imported' => ($s['include_imported'] ?? '') === '1' ? '1' : '0',
			'include_registrations' => ($s['include_registrations'] ?? '') === '1' ? '1' : '0',
			'allow_status_edit' => ($s['allow_status_edit'] ?? '') === '1' ? '1' : '0',
			'allow_payment_edit' => ($s['allow_payment_edit'] ?? '') === '1' ? '1' : '0',
		];
		if ($attributes['unit'] === 0) unset($attributes['unit']);
		if ($attributes['fields'] === '') unset($attributes['fields']);
		$shortcode = '[vstrb_staff_bookings';
		foreach ($attributes as $name => $value) $shortcode .= ' ' . sanitize_key($name) . '="' . esc_attr((string) $value) . '"';
		echo do_shortcode($shortcode . ']'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

final class VSTRB_Elementor_AI_Assistant_Widget extends \Elementor\Widget_Base {
	public function get_name() { return 'vstrb-ai-assistant'; }
	public function get_title() { return esc_html__('AI Assistant', 'vachr-short-term-rental-reservations') . VSTRB_Elementor_Apartment_Widget::TITLE_SUFFIX; }
	public function get_icon() { return 'eicon-comments'; }
	public function get_categories() { return ['vstrb-apartment']; }
	public function get_keywords() { return ['vachr', 'ai', 'chat', 'assistant', 'apartment']; }

	protected function register_controls() {
		$this->start_controls_section('vstrb_ai_assistant', ['label' => esc_html__('Content', 'elementor'), 'tab' => \Elementor\Controls_Manager::TAB_CONTENT]);
		$options = ['' => esc_html__('Apartment of this page', 'vachr-short-term-rental-reservations')];
		foreach (get_posts(['post_type' => 'vstrb_unit', 'post_status' => ['publish', 'draft', 'private'], 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']) as $unit) {
			$options[(string) $unit->ID] = $unit->post_title . ' (#' . (int) $unit->ID . ')';
		}
		$this->add_control('unit', ['label' => esc_html__('Apartment', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => $options, 'default' => '']);
		$this->add_control('section_title', ['label' => esc_html__('Heading (optional)', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::TEXT, 'default' => '', 'placeholder' => esc_html__('Questions about this apartment?', 'vachr-short-term-rental-reservations'), 'dynamic' => ['active' => true]]);
		$this->add_control('open', ['label' => esc_html__('Question box on page load', 'vachr-short-term-rental-reservations'), 'type' => \Elementor\Controls_Manager::SELECT, 'options' => ['' => esc_html__('Use global setting', 'vachr-short-term-rental-reservations'), '1' => esc_html__('Open', 'vachr-short-term-rental-reservations'), '0' => esc_html__('Closed', 'vachr-short-term-rental-reservations')], 'default' => '']);
		$this->end_controls_section();
	}

	protected function render() {
		$settings = $this->get_settings_for_display();
		if (\Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode()) {
			// The editor does not run the front-end script, so show a static preview instead.
			echo '<div class="vstrb-elementor-placeholder">' . esc_html__('Visitors will see the AI assistant question box here.', 'vachr-short-term-rental-reservations');
			if (VSTRB_AI_Assistant::active()) echo '<br><small>' . esc_html(VSTRB_AI_Assistant::usage_text()) . '</small>';
			else echo '<br><small>' . esc_html(VSTRB_AI_Assistant::inactive_notice()) . '</small>';
			echo '</div>';
			return;
		}
		echo VSTRB_AI_Assistant::shortcode(['unit' => absint($settings['unit'] ?? 0), 'title' => sanitize_text_field((string) ($settings['section_title'] ?? '')), 'open' => in_array(($settings['open'] ?? ''), ['1', '0'], true) ? $settings['open'] : '']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

final class VSTRB_Elementor_Widgets {
	public static function register_widgets($widgets_manager) {
		foreach ([
			VSTRB_Elementor_Unit_Gallery_Widget::class,
			VSTRB_Elementor_Unit_Description_Widget::class,
			VSTRB_Elementor_Unit_Details_Widget::class,
			VSTRB_Elementor_Unit_Amenities_Widget::class,
			VSTRB_Elementor_Availability_Widget::class,
			VSTRB_Elementor_Booking_Form_Widget::class,
			VSTRB_Elementor_Search_Widget::class,
			VSTRB_Elementor_AI_Assistant_Widget::class,
			VSTRB_Elementor_Staff_Bookings_Widget::class,
		] as $widget_class) {
			$widgets_manager->register(new $widget_class());
		}
	}
}
