<?php
if (!defined('ABSPATH')) { exit; }

/** Configurable reservation deposit rules, shared by settings, apartment editor and REST booking flow. */
class VSTRB_Payment_Schedule {
	const OPTION = 'vstrb_payment_schedule_rules';

	public static function sanitize_rules($rules) {
		if (is_string($rules)) {
			$parsed = [];
			foreach (preg_split('/\r\n|\r|\n/', $rules) as $line) {
				if (preg_match('/^\s*(\d+)\s*[:;,]\s*(\d+(?:\.\d+)?)\s*%?\s*$/', $line, $m)) {
					$parsed[] = ['days' => (int) $m[1], 'percent' => (float) $m[2]];
				}
			}
			$rules = $parsed;
		}
		if (!is_array($rules)) return [];
		$out = [];
		foreach ($rules as $rule) {
			if (!is_array($rule)) continue;
			if (!isset($rule['days'], $rule['percent']) || trim((string) $rule['days']) === '' || trim((string) $rule['percent']) === '') continue;
			$days = max(0, min(3650, (int) ($rule['days'] ?? 0)));
			$percent = max(1, min(100, (float) ($rule['percent'] ?? 100)));
			$out[$days] = ['days' => $days, 'percent' => $percent];
		}
		$out = array_values($out);
		usort($out, static function ($a, $b) { return $b['days'] <=> $a['days']; });
		return $out;
	}

	public static function rules_text($rules) {
		$lines = [];
		foreach (self::sanitize_rules($rules) as $rule) {
			$lines[] = $rule['days'] . ':' . rtrim(rtrim(number_format($rule['percent'], 2, '.', ''), '0'), '.') . '%';
		}
		return implode("\n", $lines);
	}

	public static function render_editor($field_name, $rules, $editor_id) {
		$rules = self::sanitize_rules($rules);
		$editor_id = sanitize_html_class((string) $editor_id);
		$rows = static function ($row_index, $rule) use ($field_name) {
			$days = (string) ($rule['days'] ?? '');
			$percent = (string) ($rule['percent'] ?? '');
			$label = sprintf(__('At least %1$s days before arrival: %2$s%%', 'vachr-short-term-rental-reservations'), $days, rtrim(rtrim(number_format((float) $percent, 2, '.', ''), '0'), '.'));
			echo '<div data-vstrb-payment-rule-row data-days="' . esc_attr($days) . '" data-percent="' . esc_attr($percent) . '" style="display:flex;gap:10px;align-items:center;margin:0 0 8px">';
			echo '<input type="hidden" name="' . esc_attr($field_name . '[' . $row_index . '][days]') . '" value="' . esc_attr($days) . '"><input type="hidden" name="' . esc_attr($field_name . '[' . $row_index . '][percent]') . '" value="' . esc_attr($percent) . '">';
			echo '<span data-vstrb-payment-rule-label style="min-width:240px">' . esc_html($label) . '</span>';
			echo '<button type="button" class="button" data-vstrb-edit-payment-rule>' . esc_html__('Edit', 'vachr-short-term-rental-reservations') . '</button>';
			echo '<button type="button" class="button" data-vstrb-remove-payment-rule>' . esc_html__('Remove', 'vachr-short-term-rental-reservations') . '</button></div>';
		};

		echo '<div id="' . esc_attr($editor_id) . '" class="vstrb-payment-schedule-editor"><div data-vstrb-payment-rule-list>';
		foreach ($rules as $row_index => $rule) $rows($row_index, $rule);
		echo '</div><p><button type="button" class="button" data-vstrb-add-payment-rule>' . esc_html__('Add rule', 'vachr-short-term-rental-reservations') . '</button></p>';
		echo '<dialog data-vstrb-payment-rule-dialog style="border:1px solid #c3c4c7;border-radius:4px;padding:20px;min-width:min(440px,90vw);box-shadow:0 8px 32px rgba(0,0,0,.25)"><h2 style="margin-top:0">' . esc_html__('Payment rule', 'vachr-short-term-rental-reservations') . '</h2><fieldset data-vstrb-payment-rule-fields disabled style="border:0;padding:0;margin:0"><div style="display:grid;grid-template-columns:1fr 1fr;gap:12px"><label>' . esc_html__('Days before arrival', 'vachr-short-term-rental-reservations') . '<input type="number" min="0" max="3650" step="1" required data-vstrb-payment-rule-days placeholder="365" style="width:100%"></label><label>' . esc_html__('Deposit (%)', 'vachr-short-term-rental-reservations') . '<input type="number" min="1" max="100" step="0.1" required data-vstrb-payment-rule-percent placeholder="10" style="width:100%"></label></div></fieldset><p style="margin-bottom:0"><button type="button" class="button" data-vstrb-cancel-payment-rule>' . esc_html__('Cancel', 'vachr-short-term-rental-reservations') . '</button> <button type="button" class="button button-primary" data-vstrb-save-payment-rule>' . esc_html__('Save rule', 'vachr-short-term-rental-reservations') . '</button></p></dialog></div>';

		wp_enqueue_script('vstrb-admin');
		$field_prefix = wp_json_encode($field_name . '[');
		$days_suffix = wp_json_encode('][days]');
		$percent_suffix = wp_json_encode('][percent]');
		$rule_label = wp_json_encode(__('At least %1$s days before arrival: %2$s%%', 'vachr-short-term-rental-reservations'));
		$edit_label = wp_json_encode(__('Edit', 'vachr-short-term-rental-reservations'));
		$remove_label = wp_json_encode(__('Remove', 'vachr-short-term-rental-reservations'));
		$script = '(function(){var editor=document.getElementById(' . wp_json_encode($editor_id) . ');if(!editor||editor.dataset.initialized==="1")return;editor.dataset.initialized="1";var list=editor.querySelector("[data-vstrb-payment-rule-list]");var dialog=editor.querySelector("[data-vstrb-payment-rule-dialog]");var ruleFields=editor.querySelector("[data-vstrb-payment-rule-fields]");var daysInput=editor.querySelector("[data-vstrb-payment-rule-days]");var percentInput=editor.querySelector("[data-vstrb-payment-rule-percent]");var add=editor.querySelector("[data-vstrb-add-payment-rule]");var save=editor.querySelector("[data-vstrb-save-payment-rule]");var cancel=editor.querySelector("[data-vstrb-cancel-payment-rule]");var editing=null;if(!list||!dialog||!ruleFields||!daysInput||!percentInput||!add||!save||!cancel)return;function open(row){editing=row;ruleFields.disabled=false;daysInput.value=row?row.dataset.days:"";percentInput.value=row?row.dataset.percent:"";dialog.showModal();daysInput.focus();}function update(row,days,percent){row.dataset.days=days;row.dataset.percent=percent;row.querySelector("[data-vstrb-payment-rule-label]").textContent=' . $rule_label . '.replace("%1$s",days).replace("%2$s",percent);var inputs=row.querySelectorAll("input[type=hidden]");inputs[0].value=days;inputs[1].value=percent;}add.addEventListener("click",function(){open(null);});cancel.addEventListener("click",function(){dialog.close();ruleFields.disabled=true;});dialog.addEventListener("close",function(){ruleFields.disabled=true;});list.addEventListener("click",function(event){var remove=event.target.closest("[data-vstrb-remove-payment-rule]");if(remove){remove.closest("[data-vstrb-payment-rule-row]").remove();return;}var edit=event.target.closest("[data-vstrb-edit-payment-rule]");if(edit)open(edit.closest("[data-vstrb-payment-rule-row]"));});function saveRule(){if(!daysInput.reportValidity()||!percentInput.reportValidity())return;var days=String(parseInt(daysInput.value,10));var percent=String(parseFloat(percentInput.value));if(!editing){var row=document.createElement("div");row.setAttribute("data-vstrb-payment-rule-row","");row.style="display:flex;gap:10px;align-items:center;margin:0 0 8px";row.innerHTML="<input type=\"hidden\"><input type=\"hidden\"><span data-vstrb-payment-rule-label style=\"min-width:240px\"></span><button type=\"button\" class=\"button\" data-vstrb-edit-payment-rule>"+' . $edit_label . '+"</button><button type=\"button\" class=\"button\" data-vstrb-remove-payment-rule>"+' . $remove_label . '+"</button>";var next=String(Date.now());row.querySelectorAll("input")[0].name=' . $field_prefix . '+next+' . $days_suffix . ';row.querySelectorAll("input")[1].name=' . $field_prefix . '+next+' . $percent_suffix . ';list.appendChild(row);editing=row;}update(editing,days,percent);dialog.close();ruleFields.disabled=true;}save.addEventListener("click",saveRule);daysInput.addEventListener("keydown",function(event){if(event.key==="Enter"){event.preventDefault();saveRule();}});percentInput.addEventListener("keydown",function(event){if(event.key==="Enter"){event.preventDefault();saveRule();}});})();';
		$script_config = '<div class="vstrb-admin-script-config" data-vstrb-admin-script="' . esc_attr(base64_encode($script)) . '" hidden></div>';
		echo $script_config;
	}

	public static function unit_config($unit_id) {
		$mode = (string) get_post_meta((int) $unit_id, '_vstrb_payment_schedule_mode', true);
		if ($mode === 'disabled') return [];
		if ($mode === 'custom') return self::sanitize_rules(get_post_meta((int) $unit_id, '_vstrb_payment_schedule_rules', true));
		return self::sanitize_rules(get_option(self::OPTION, []));
	}

	public static function amount($unit_id, $date_from, $amount) {
		$amount = max(0, (float) $amount);
		$rules = self::unit_config($unit_id);
		$days_until = 0;
		try {
			$today = new DateTimeImmutable(current_time('Y-m-d'));
			$arrival = new DateTimeImmutable((string) $date_from);
			$days_until = max(0, (int) $today->diff($arrival)->format('%r%a'));
		} catch (Exception $e) {
			$days_until = 0;
		}
		$percent = 100.0;
		foreach ($rules as $rule) {
			if ($days_until >= $rule['days']) { $percent = $rule['percent']; break; }
		}
		return ['amount' => round($amount * $percent / 100, 2), 'percent' => $percent, 'days_until' => $days_until];
	}
}
