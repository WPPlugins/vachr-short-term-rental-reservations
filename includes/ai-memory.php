<?php
/**
 * Memory of the public AI assistant.
 *
 * Remembers relevant visitor questions (by default the ones the assistant could not answer), tells the site owner about
 * them and lets the owner answer. Answers the owner gives are fed back into the assistant as host-approved facts, so the
 * next visitor asking the same thing gets an answer without the owner being involved.
 *
 * Nothing is stored unless the owner enables "Remember questions" in Settings > AI Assistant. Only the question text is
 * kept (visitors are told not to enter personal data); no IP address, name or e-mail is saved.
 */
if (!defined('ABSPATH')) exit;

final class VSTRB_AI_Memory {
	const TEXT_DOMAIN = 'vachr-short-term-rental-reservations';
	const DB_VERSION = '2';
	const DB_OPTION = 'vstrb_ai_memory_db';
	const PAGE = 'vstrb-ai-questions';
	const PRUNE_HOOK = 'vstrb_ai_memory_prune';
	const RETENTION_DAYS = 90;
	const PROMPT_ITEMS = 15;
	const PROMPT_CHARS = 5000;

	public static function init() {
		add_action('init', [__CLASS__, 'maybe_install'], 6);
		add_action('admin_menu', [__CLASS__, 'register_menu'], 20);
		add_action('rest_api_init', [__CLASS__, 'register_routes']);
		add_action('admin_post_vstrb_ai_question', [__CLASS__, 'handle_action']);
		add_action(self::PRUNE_HOOK, [__CLASS__, 'prune']);
		add_action('template_redirect', [__CLASS__, 'maybe_confirm']);
		add_action('admin_init', [__CLASS__, 'privacy_policy_text']);
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'vstrb_ai_questions';
	}

	/** Memory settings live in the assistant option: remember (0/1), remember_all (0/1), notify (escalated|always|off), notify_email. */
	public static function settings() {
		$s = VSTRB_AI_Assistant::settings();
		return [
			'remember' => !empty($s['remember']),
			'remember_all' => !empty($s['remember_all']),
			'notify' => in_array($s['notify'] ?? '', ['always', 'off'], true) ? $s['notify'] : 'escalated',
			'notify_email' => is_email($s['notify_email'] ?? '') ? $s['notify_email'] : '',
		];
	}

	public static function enabled() {
		return self::settings()['remember'];
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange

	public static function maybe_install() {
		if (get_option(self::DB_OPTION) !== self::DB_VERSION) {
			global $wpdb;
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$table = self::table();
			$charset = $wpdb->get_charset_collate();
			dbDelta("CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				unit_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				question_hash CHAR(32) NOT NULL,
				question TEXT NOT NULL,
				lang VARCHAR(10) NOT NULL DEFAULT '',
				status VARCHAR(12) NOT NULL DEFAULT 'open',
				ai_answer TEXT NULL,
				confidence DECIMAL(4,3) NOT NULL DEFAULT 0,
				asked_count INT UNSIGNED NOT NULL DEFAULT 1,
				answer TEXT NULL,
				answer_all TINYINT(1) NOT NULL DEFAULT 0,
				visitor_emails TEXT NULL,
				answered_at DATETIME NULL,
				created_at DATETIME NOT NULL,
				last_asked_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				UNIQUE KEY unit_question (unit_id, question_hash),
				KEY status (status)
			) {$charset};");
			update_option(self::DB_OPTION, self::DB_VERSION, false);
		}
		if (!wp_next_scheduled(self::PRUNE_HOOK)) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::PRUNE_HOOK);
	}

	public static function unschedule() {
		wp_clear_scheduled_hook(self::PRUNE_HOOK);
	}

	/** Old remembered questions that never needed an owner answer are deleted; answered ones are kept as knowledge. */
	public static function prune() {
		global $wpdb;
		$limit = gmdate('Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS);
		$wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . " WHERE status IN ('ai','dismissed') AND last_asked_at < %s", $limit));
		// Addresses the visitor never confirmed are dropped after a week.
		foreach ((array) $wpdb->get_results('SELECT * FROM ' . self::table() . ' WHERE visitor_emails IS NOT NULL LIMIT 500') as $row) {
			$all = self::contacts($row);
			$keep = array_filter($all, static function ($c) { return $c['ok'] || $c['t'] > time() - WEEK_IN_SECONDS; });
			if (count($keep) !== count($all) || (!$all && $row->visitor_emails !== null)) self::save_contacts($row->id, $keep);
		}
	}

	private static function normalize($text) {
		$text = function_exists('mb_strtolower') ? mb_strtolower((string) $text, 'UTF-8') : strtolower((string) $text);
		$text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
		return trim((string) $text);
	}

	private static function clip($text, $limit) {
		$text = trim((string) $text);
		return function_exists('mb_substr') ? mb_substr($text, 0, $limit) : substr($text, 0, $limit);
	}

	/* ---------- capture ---------- */

	/**
	 * Remembers a question asked in the public assistant.
	 *
	 * @param bool $answered   Whether the assistant answered it.
	 * @param bool $relevant   Whether the model judged it a genuine question (not spam, greeting or an attack).
	 * @return int ID of the remembered question when it waits for the owner (so the visitor can be told it was passed on and
	 *             asked for an e-mail address), otherwise 0.
	 */
	public static function capture($unit_id, $message, $lang, $answered, $answer, $confidence, $relevant) {
		$settings = self::settings();
		if (!$settings['remember'] || !$relevant) return 0;
		if ($answered && !$settings['remember_all'] && $settings['notify'] !== 'always') return 0;
		global $wpdb;
		$table = self::table();
		$unit_id = (int) $unit_id;
		$hash = md5(self::normalize($message));
		if ($hash === md5('')) return 0;
		$now = current_time('mysql', true);
		$row = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$table} WHERE unit_id = %d AND question_hash = %s", $unit_id, $hash));
		if ($row) {
			$wpdb->query($wpdb->prepare("UPDATE {$table} SET asked_count = asked_count + 1, last_asked_at = %s WHERE id = %d", $now, (int) $row->id));
			if (!$answered && $row->status === 'ai') {
				// The assistant answered this before but cannot now (for example after the knowledge changed): the owner should see it.
				$wpdb->update($table, ['status' => 'open', 'ai_answer' => null], ['id' => (int) $row->id]);
				if ($settings['notify'] !== 'off') self::notify_owner((int) $row->id);
				return (int) $row->id;
			}
			// An owner-answered or dismissed question the assistant still could not answer is not a new event.
			return !$answered && $row->status === 'open' ? (int) $row->id : 0;
		}
		$wpdb->insert($table, [
			'unit_id' => $unit_id,
			'question_hash' => $hash,
			'question' => self::clip($message, VSTRB_AI_Assistant::MAX_MESSAGE),
			'lang' => substr(preg_replace('/[^a-z_]/i', '', (string) $lang), 0, 10),
			'status' => $answered ? 'ai' : 'open',
			'ai_answer' => $answered ? self::clip($answer, 2000) : null,
			'confidence' => max(0, min(1, (float) $confidence)),
			'created_at' => $now,
			'last_asked_at' => $now,
		]);
		$id = (int) $wpdb->insert_id;
		if (!$id) return 0;
		if (!$answered ? $settings['notify'] !== 'off' : $settings['notify'] === 'always') self::notify_owner($id);
		return $answered ? 0 : $id;
	}

	/* ---------- visitor e-mail (confirmed by the visitor before the owner sees it) ---------- */

	public static function token($id) {
		return substr(hash_hmac('sha256', 'vstrb_ai_q_' . (int) $id, wp_salt('auth')), 0, 20);
	}

	public static function register_routes() {
		register_rest_route('vstrb/v1', '/assistant/notify', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'rest_notify'],
			'permission_callback' => '__return_true',
		]);
	}

	/** @return array[] Contacts [email, key, ok (confirmed), t] left by visitors for this question. */
	private static function contacts($row) {
		$data = json_decode((string) $row->visitor_emails, true);
		$out = [];
		foreach (is_array($data) ? $data : [] as $c) {
			if (is_array($c) && !empty($c['email']) && is_email($c['email']) && !empty($c['key'])) $out[] = ['email' => (string) $c['email'], 'key' => (string) $c['key'], 'ok' => empty($c['ok']) ? 0 : 1, 't' => (int) ($c['t'] ?? 0)];
		}
		return $out;
	}

	private static function confirmed($row) {
		return array_values(array_filter(self::contacts($row), static function ($c) { return $c['ok']; }));
	}

	private static function save_contacts($id, array $contacts) {
		global $wpdb;
		$wpdb->update(self::table(), ['visitor_emails' => $contacts ? wp_json_encode(array_values($contacts)) : null], ['id' => (int) $id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/** A visitor whose question was passed on leaves an e-mail address. It is only stored as unconfirmed and gets a confirmation link. */
	public static function rest_notify(WP_REST_Request $request) {
		$id = absint($request->get_param('id'));
		$email = sanitize_email((string) $request->get_param('email'));
		$row = $id ? self::get($id) : null;
		if (!$row || !hash_equals(self::token($id), (string) $request->get_param('token')) || !is_email($email)) {
			return new WP_Error('vstrb_ai_notify_invalid', __('Please enter a valid e-mail address.', self::TEXT_DOMAIN), ['status' => 400]);
		}
		// Limit confirmation e-mails per visitor so the form cannot be used to mail strangers in bulk.
		$ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
		$limit_key = 'vstrb_aic_mail_' . substr(hash('sha256', $ip . wp_salt('nonce')), 0, 32);
		$sent = (int) get_transient($limit_key);
		if ($row->status === 'open' && $sent < 5) {
			$contacts = self::contacts($row);
			$known = array_filter($contacts, static function ($c) use ($email) { return strtolower($c['email']) === strtolower($email); });
			if (!$known && count($contacts) < 20) {
				$contact = ['email' => $email, 'key' => wp_generate_password(24, false, false), 'ok' => 0, 't' => time()];
				$contacts[] = $contact;
				self::save_contacts($id, $contacts);
				set_transient($limit_key, $sent + 1, HOUR_IN_SECONDS);
				self::send_confirmation($row, $contact);
			}
		}
		$response = new WP_REST_Response(['ok' => true]);
		$response->header('Cache-Control', 'no-store');
		return $response;
	}

	private static function confirm_url($id, $key) {
		return add_query_arg(['vstrb_ai_confirm' => (int) $id, 'k' => $key], home_url('/'));
	}

	/** Sends the visitor a copy of the question and a link to confirm the address. */
	private static function send_confirmation($row, array $contact) {
		$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
		$unit = $row->unit_id ? get_the_title((int) $row->unit_id) : '';
		wp_mail($contact['email'], sprintf(/* translators: %s: site name */ __('Please confirm your e-mail address – %s', self::TEXT_DOMAIN), $site), implode("\n", [
			$unit !== '' ? sprintf(__('You asked about "%s":', self::TEXT_DOMAIN), $unit) : __('You asked:', self::TEXT_DOMAIN),
			wp_strip_all_tags($row->question),
			'',
			__('To let the host answer you by e-mail, please confirm your address with this link:', self::TEXT_DOMAIN),
			self::confirm_url($row->id, $contact['key']),
			'',
			__('If you did not ask this question, ignore this e-mail. Your address will not be used and will be deleted.', self::TEXT_DOMAIN),
		]));
	}

	/** The page behind the confirmation link: a button (so mail scanners opening the link do not confirm) and then the confirmation itself. */
	public static function maybe_confirm() {
		if (!isset($_GET['vstrb_ai_confirm'])) return; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The secret key in the link authorises this.
		$id = absint($_GET['vstrb_ai_confirm']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset($_GET['k']) ? sanitize_text_field(wp_unslash($_GET['k'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$row = $id ? self::get($id) : null;
		$contacts = $row ? self::contacts($row) : [];
		$found = null;
		foreach ($contacts as $i => $c) {
			if ($key !== '' && hash_equals($c['key'], $key)) $found = $i;
		}
		$title = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
		nocache_headers();
		if ($found === null) wp_die(esc_html__('This confirmation link is no longer valid.', self::TEXT_DOMAIN), esc_html($title), ['response' => 404]);
		if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
			if (!$contacts[$found]['ok']) {
				$contacts[$found]['ok'] = 1;
				self::save_contacts($id, $contacts);
				self::notify_owner_contact($row, $contacts[$found]['email']);
			}
			wp_die(esc_html__('Thank you, your address is confirmed. You will receive the answer by e-mail.', self::TEXT_DOMAIN), esc_html($title), ['response' => 200]);
		}
		$form = '<p>' . esc_html__('Please confirm that the host may contact you at this e-mail address about your question.', self::TEXT_DOMAIN) . '</p><blockquote>' . esc_html($row->question) . '</blockquote><form method="post" action=""><button type="submit" class="button button-primary">' . esc_html__('Confirm', self::TEXT_DOMAIN) . '</button></form>';
		wp_die($form, esc_html($title), ['response' => 200]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
	}

	/** Tells the owner who the visitor is, once the visitor has confirmed the address. The e-mail can be answered directly. */
	private static function notify_owner_contact($row, $email) {
		$settings = self::settings();
		if ($settings['notify'] === 'off') return;
		$to = $settings['notify_email'] !== '' ? $settings['notify_email'] : get_option('admin_email');
		$unit = $row->unit_id ? get_the_title((int) $row->unit_id) : '';
		wp_mail($to, sprintf('[%s] %s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), __('A visitor confirmed their e-mail address', self::TEXT_DOMAIN)), implode("\n", array_filter([
			sprintf(/* translators: %s: visitor e-mail address */ __('The visitor %s confirmed their e-mail address and wants your answer by e-mail. The question:', self::TEXT_DOMAIN), $email),
			'',
			($unit !== '' ? $unit . ': ' : '') . wp_strip_all_tags($row->question),
			'',
			__('Reply to this e-mail or answer in the administration:', self::TEXT_DOMAIN) . ' ' . self::page_url(),
		], static function ($line) { return $line !== null; })), ['Reply-To: ' . $email]);
	}

	/** Sends the owner's answer to the visitors who confirmed their address, then forgets all addresses of the question. */
	private static function send_answer_to_visitors($row, $answer) {
		$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
		$unit = $row->unit_id ? get_the_title((int) $row->unit_id) : '';
		foreach (self::confirmed($row) as $c) {
			wp_mail($c['email'], sprintf(/* translators: %s: site name */ __('Answer to your question – %s', self::TEXT_DOMAIN), $site), implode("\n", [
				$unit !== '' ? sprintf(__('You asked about "%s":', self::TEXT_DOMAIN), $unit) : __('You asked:', self::TEXT_DOMAIN),
				wp_strip_all_tags($row->question),
				'',
				__('Answer:', self::TEXT_DOMAIN),
				$answer,
				'',
				$unit !== '' && get_permalink((int) $row->unit_id) ? get_permalink((int) $row->unit_id) : home_url('/'),
			]));
		}
	}


	private static function notify_owner($id) {
		$row = self::get($id);
		if (!$row) return;
		$settings = self::settings();
		$to = $settings['notify_email'] !== '' ? $settings['notify_email'] : get_option('admin_email');
		$unit = $row->unit_id ? get_the_title((int) $row->unit_id) : '';
		$lines = [
			$unit !== '' ? sprintf(__('A visitor asked the AI assistant about "%s":', self::TEXT_DOMAIN), $unit) : __('A visitor asked the AI assistant:', self::TEXT_DOMAIN),
			'',
			wp_strip_all_tags($row->question),
			'',
		];
		if ($row->status === 'open') {
			$lines[] = __('The assistant could not answer this. Write the answer in the administration; the assistant will use it for the next visitors who ask the same thing.', self::TEXT_DOMAIN);
		} else {
			$lines[] = __('The assistant answered:', self::TEXT_DOMAIN);
			$lines[] = wp_strip_all_tags((string) $row->ai_answer);
		}
		$lines[] = '';
		$lines[] = __('Answer in the administration:', self::TEXT_DOMAIN) . ' ' . self::page_url();
		wp_mail($to, sprintf('[%s] %s', wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), $row->status === 'open' ? __('A visitor question needs your answer', self::TEXT_DOMAIN) : __('New question to the AI assistant', self::TEXT_DOMAIN)), implode("\n", $lines));
	}

	public static function get($id) {
		global $wpdb;
		return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', (int) $id));
	}

	public static function open_count() {
		if (!get_option(self::DB_OPTION)) return 0;
		global $wpdb;
		return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . self::table() . " WHERE status = 'open'");
	}

	/* ---------- learning ---------- */

	/** Host-approved answers (this apartment and answers marked for all apartments), most relevant to the new question first. */
	public static function prompt_section($unit_id, $message) {
		if (!self::enabled() || !get_option(self::DB_OPTION)) return '';
		global $wpdb;
		$rows = $wpdb->get_results($wpdb->prepare('SELECT question, answer FROM ' . self::table() . " WHERE status = 'answered' AND answer <> '' AND (unit_id = %d OR answer_all = 1) ORDER BY answered_at DESC LIMIT 200", (int) $unit_id));
		if (!$rows) return '';
		$words = array_filter(explode(' ', self::normalize($message)), static function ($w) { return (function_exists('mb_strlen') ? mb_strlen($w) : strlen($w)) >= 4; });
		$scored = [];
		foreach ($rows as $i => $row) {
			$haystack = ' ' . self::normalize($row->question . ' ' . $row->answer) . ' ';
			$score = 0;
			foreach ($words as $w) if (strpos($haystack, $w) !== false) $score++;
			$scored[] = [$score, -$i, $row];
		}
		usort($scored, static function ($a, $b) { return [$b[0], $b[1]] <=> [$a[0], $a[1]]; });
		$out = [];
		$length = 0;
		foreach (array_slice($scored, 0, self::PROMPT_ITEMS) as $item) {
			$line = '- Q: ' . self::strip_markers(self::clip(wp_strip_all_tags($item[2]->question), 300)) . "\n  A: " . self::strip_markers(self::clip(wp_strip_all_tags($item[2]->answer), 800));
			$length += strlen($line);
			if ($length > self::PROMPT_CHARS) break;
			$out[] = $line;
		}
		return implode("\n", $out);
	}

	private static function strip_markers($text) {
		return str_ireplace(['<visitor_message>', '</visitor_message>', '<knowledge>', '</knowledge>'], '', (string) $text);
	}

	/* ---------- admin ---------- */

	public static function page_url(array $args = []) {
		return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url('admin.php'));
	}

	public static function register_menu() {
		if (!self::enabled() && !get_option(self::DB_OPTION)) return;
		$open = self::open_count();
		$label = __('AI Questions', self::TEXT_DOMAIN) . ($open > 0 ? ' <span class="awaiting-mod">' . (int) $open . '</span>' : '');
		add_submenu_page('vstrb', __('AI Questions', self::TEXT_DOMAIN), $label, 'manage_options', self::PAGE, [__CLASS__, 'page']);
	}

	public static function page() {
		if (!current_user_can('manage_options')) return;
		global $wpdb;
		$table = self::table();
		$view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if (!in_array($view, ['open', 'answered', 'ai', 'dismissed'], true)) $view = 'open';
		$counts = [];
		foreach ((array) $wpdb->get_results("SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status") as $c) $counts[$c->status] = (int) $c->n;
		$rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status = %s ORDER BY last_asked_at DESC LIMIT 200", $view));
		$tabs = ['open' => __('Waiting for your answer', self::TEXT_DOMAIN), 'answered' => __('Answered by you', self::TEXT_DOMAIN), 'ai' => __('Answered by the assistant', self::TEXT_DOMAIN), 'dismissed' => __('Dismissed', self::TEXT_DOMAIN)];
		$notice = isset($_GET['done']) ? sanitize_key(wp_unslash($_GET['done'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e('AI Assistant Questions', self::TEXT_DOMAIN); ?></h1>
			<?php if ($notice === 'saved') : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e('Answer saved. The assistant will use it for the next visitors.', self::TEXT_DOMAIN); ?></p></div><?php endif; ?>
			<?php if (!self::enabled()) : ?><div class="notice notice-warning inline"><p><?php esc_html_e('Remembering questions is switched off, so no new questions are collected. Enable it in Settings > AI Assistant.', self::TEXT_DOMAIN); ?></p></div><?php endif; ?>
			<p class="description"><?php esc_html_e('Questions visitors asked the public assistant. When you answer one, the assistant uses your answer for the next visitors, in their language, so it can answer the same question itself.', self::TEXT_DOMAIN); ?></p>
			<h2 class="nav-tab-wrapper">
				<?php foreach ($tabs as $key => $label) : ?>
					<a class="nav-tab <?php echo $view === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(self::page_url(['view' => $key])); ?>"><?php echo esc_html($label . ' (' . (int) ($counts[$key] ?? 0) . ')'); ?></a>
				<?php endforeach; ?>
			</h2>
			<?php if (!$rows) : ?><p><?php esc_html_e('No questions here.', self::TEXT_DOMAIN); ?></p><?php endif; ?>
			<?php foreach ((array) $rows as $row) : $unit = $row->unit_id ? get_the_title((int) $row->unit_id) : ''; ?>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="background:#fff;border:1px solid #c3c4c7;padding:12px 16px;margin:12px 0;max-width:900px">
					<input type="hidden" name="action" value="vstrb_ai_question">
					<input type="hidden" name="id" value="<?php echo (int) $row->id; ?>">
					<input type="hidden" name="view" value="<?php echo esc_attr($view); ?>">
					<?php wp_nonce_field('vstrb_ai_question_' . (int) $row->id); ?>
					<p><strong><?php echo esc_html($row->question); ?></strong><br>
						<small><?php
						echo esc_html(implode(' · ', array_filter([
							$unit,
							$row->lang !== '' ? strtoupper($row->lang) : '',
							/* translators: %d: how many times the question was asked */
							sprintf(_n('asked %d time', 'asked %d times', (int) $row->asked_count, self::TEXT_DOMAIN), (int) $row->asked_count),
							get_date_from_gmt($row->last_asked_at, get_option('date_format') . ' ' . get_option('time_format')),
						])));
						?></small></p>
					<?php $confirmed = self::confirmed($row); if ($confirmed) : ?><p><strong><?php esc_html_e('Confirmed visitor e-mail (receives your answer):', self::TEXT_DOMAIN); ?></strong> <?php
						foreach ($confirmed as $i => $c) echo ($i ? ', ' : '') . '<a href="' . esc_url('mailto:' . $c['email']) . '">' . esc_html($c['email']) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					?></p><?php endif; ?>
					<?php if ($row->ai_answer) : ?><p><em><?php esc_html_e('Assistant answered:', self::TEXT_DOMAIN); ?></em> <?php echo esc_html($row->ai_answer); ?></p><?php endif; ?>
					<p><textarea name="answer" rows="3" class="large-text" placeholder="<?php esc_attr_e('Your answer (plain text, in any language)', self::TEXT_DOMAIN); ?>"><?php echo esc_textarea((string) $row->answer); ?></textarea></p>
					<p>
						<label><input type="checkbox" name="answer_all" value="1" <?php checked((int) $row->answer_all, 1); ?>> <?php esc_html_e('Valid for all apartments', self::TEXT_DOMAIN); ?></label>
					</p>
					<p>
						<button type="submit" name="op" value="answer" class="button button-primary"><?php esc_html_e('Save answer for the assistant', self::TEXT_DOMAIN); ?></button>
						<?php if ($row->status !== 'dismissed') : ?><button type="submit" name="op" value="dismiss" class="button"><?php esc_html_e('Dismiss', self::TEXT_DOMAIN); ?></button><?php endif; ?>
						<button type="submit" name="op" value="delete" class="button-link-delete" onclick="return confirm('<?php echo esc_js(__('Delete this question?', self::TEXT_DOMAIN)); ?>');"><?php esc_html_e('Delete', self::TEXT_DOMAIN); ?></button>
					</p>
				</form>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public static function handle_action() {
		$id = isset($_POST['id']) ? absint($_POST['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified below.
		if (!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to do this.', self::TEXT_DOMAIN), '', ['response' => 403]);
		check_admin_referer('vstrb_ai_question_' . $id);
		global $wpdb;
		$table = self::table();
		$op = isset($_POST['op']) ? sanitize_key(wp_unslash($_POST['op'])) : '';
		$view = isset($_POST['view']) ? sanitize_key(wp_unslash($_POST['view'])) : 'open';
		$done = '';
		if ($id && $op === 'delete') {
			$wpdb->delete($table, ['id' => $id]);
		} elseif ($id && $op === 'dismiss') {
			$wpdb->update($table, ['status' => 'dismissed', 'visitor_emails' => null], ['id' => $id]);
		} elseif ($id && $op === 'answer') {
			$answer = isset($_POST['answer']) ? trim(sanitize_textarea_field(wp_unslash($_POST['answer']))) : '';
			if ($answer === '') {
				// An emptied answer takes the question back out of the assistant's knowledge.
				$wpdb->update($table, ['status' => 'open', 'answer' => null, 'answered_at' => null], ['id' => $id]);
			} else {
				$before = self::get($id);
				$wpdb->update($table, [
					'status' => 'answered',
					'answer' => self::clip($answer, 2000),
					'answer_all' => empty($_POST['answer_all']) ? 0 : 1,
					'answered_at' => current_time('mysql', true),
					'visitor_emails' => null,
				], ['id' => $id]);
				if ($before) self::send_answer_to_visitors($before, self::clip($answer, 2000));
				$done = 'saved';
			}
		}
		wp_safe_redirect(self::page_url(array_filter(['view' => $view, 'done' => $done])));
		exit;
	}

	// phpcs:enable

	public static function privacy_policy_text() {
		if (!function_exists('wp_add_privacy_policy_content')) return;
		wp_add_privacy_policy_content('Vachr Short-Term Rental Reservations', wp_kses_post('<p>' . __('When "Remember questions" is enabled for the AI assistant, questions that visitors type into the assistant are saved in the site database (without name or IP address) so the site owner can answer them and improve the assistant. If a visitor leaves an e-mail address to receive the answer, it is stored for the owner only after the visitor confirmed it with a link sent to that address (unconfirmed addresses are deleted after a week); it is used only to send that answer and to let the owner reply, and is deleted afterwards. Questions the assistant answered itself and questions the owner dismissed are deleted after 90 days; answers written by the owner are kept until the owner deletes them.', self::TEXT_DOMAIN) . '</p>'));
	}
}
