<?php
/**
 * IMAP bank-payment email importer.
 *
 * Banks do not expose one common email layout. The importer therefore first
 * applies selectable, language-aware templates and then optional administrator
 * supplied PCRE patterns. A custom pattern must contain a named `reference`
 * capture (or its first capture group is used).
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Email_Payment_Import {
	const CRON_HOOK = 'vstrb_email_payment_import_cron';
	const SCHEDULE = 'vstrb_five_minutes';
	const PASSWORD_OPTION = 'vstrb_email_payment_imap_password';

	private static $page_result = null;
	private static $ai_suggested_patterns = [];
	private static $page_profile_index = 0;

	public static function boot() {
		add_filter('vstrb_settings_tabs', [__CLASS__, 'add_settings_tab']);
		add_action('vstrb_settings_save_email-payments', [__CLASS__, 'save_settings']);
		add_action('vstrb_settings_page_email-payments', [__CLASS__, 'render_settings']);
		add_filter('cron_schedules', [__CLASS__, 'cron_schedules']);
		add_action(self::CRON_HOOK, [__CLASS__, 'cron_import']);
	}

	public static function add_settings_tab($tabs) {
		$tabs['email-payments'] = __('Email Payments', 'vachr-short-term-rental-reservations');
		return $tabs;
	}

	public static function cron_schedules($schedules) {
		if (!isset($schedules['vstrb_fifteen_minutes'])) {
			$schedules['vstrb_fifteen_minutes'] = [
				'interval' => 15 * MINUTE_IN_SECONDS,
				'display' => __('Every 15 minutes', 'vachr-short-term-rental-reservations'),
			];
		}
		if (!isset($schedules[self::SCHEDULE])) {
			$schedules[self::SCHEDULE] = [
				'interval' => 5 * MINUTE_IN_SECONDS,
				'display' => __('Every 5 minutes', 'vachr-short-term-rental-reservations'),
			];
		}
		if (!isset($schedules['vstrb_ten_minutes'])) {
			$schedules['vstrb_ten_minutes'] = [
				'interval' => 10 * MINUTE_IN_SECONDS,
				'display' => __('Every 10 minutes', 'vachr-short-term-rental-reservations'),
			];
		}
		if (!isset($schedules['vstrb_thirty_minutes'])) {
			$schedules['vstrb_thirty_minutes'] = [
				'interval' => 30 * MINUTE_IN_SECONDS,
				'display' => __('Every 30 minutes', 'vachr-short-term-rental-reservations'),
			];
		}
		return $schedules;
	}

	/** Schedules a cron hook, replacing an event that still runs on an older interval (e.g. the former 15 minutes). */
	public static function ensure_schedule($hook, $schedule = '') {
		$schedule = $schedule !== '' ? $schedule : self::SCHEDULE;
		$event = wp_get_scheduled_event($hook);
		if ($event && $event->schedule !== $schedule) {
			wp_clear_scheduled_hook($hook);
			$event = false;
		}
		if (!$event) wp_schedule_event(time() + MINUTE_IN_SECONDS, $schedule, $hook);
	}

	public static function schedule() {
		if (!self::is_enabled()) {
			wp_clear_scheduled_hook(self::CRON_HOOK);
			return;
		}
		self::ensure_schedule(self::CRON_HOOK);
	}

	public static function cron_import() {
		if (!self::is_enabled()) return self::result_error(__('Email payment import is disabled.', 'vachr-short-term-rental-reservations'));
		$result = self::import_mailbox();
		self::save_last_result($result);
		return $result;
	}

	private static function is_enabled() {
		return (bool) get_option('vstrb_email_payment_enabled', 0);
	}

	private static function has_connected_ai_provider() {
		if (!function_exists('wp_get_connectors')) return false;
		$connectors = wp_get_connectors();
		if (!is_array($connectors)) return false;
		foreach ($connectors as $connector) {
			if (!is_array($connector) || ($connector['type'] ?? '') !== 'ai_provider') continue;
			$auth = isset($connector['authentication']) && is_array($connector['authentication']) ? $connector['authentication'] : [];
			if (($auth['method'] ?? '') === 'none') return true;
			$setting = sanitize_key((string) ($auth['setting_name'] ?? ''));
			if ($setting !== '' && trim((string) get_option($setting, '')) !== '') return true;
			$constant = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($auth['constant_name'] ?? ''));
			if ($constant !== '' && defined($constant) && trim((string) constant($constant)) !== '') return true;
			$environment = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($auth['env_var_name'] ?? ''));
			if ($environment !== '' && getenv($environment) !== false && trim((string) getenv($environment)) !== '') return true;
		}
		return false;
	}

	private static function config() {
		$templates = get_option('vstrb_email_payment_parser_templates', ['generic', 'czech', 'international']);
		if (!is_array($templates)) $templates = ['generic', 'czech', 'international'];
		$profiles = get_option('vstrb_email_payment_profiles', null);
		if (!is_array($profiles)) {
			$profiles = [[
				'name' => __('Default bank parser', 'vachr-short-term-rental-reservations'),
				'sender_allowlist' => (string) get_option('vstrb_email_payment_sender_allowlist', ''),
				'templates' => $templates,
				'reference_patterns' => (string) get_option('vstrb_email_payment_custom_patterns', ''),
				'amount_patterns' => (string) get_option('vstrb_email_payment_amount_patterns', ''),
				'currency_patterns' => (string) get_option('vstrb_email_payment_currency_patterns', ''),
			]];
		}
		return [
			'enabled' => self::is_enabled(),
			'host' => (string) get_option('vstrb_email_payment_imap_host', ''),
			'port' => (int) get_option('vstrb_email_payment_imap_port', 993),
			'encryption' => (string) get_option('vstrb_email_payment_imap_encryption', 'ssl'),
			'folder' => (string) get_option('vstrb_email_payment_imap_folder', 'INBOX'),
			'username' => (string) get_option('vstrb_email_payment_imap_username', ''),
			'password' => (string) get_option(self::PASSWORD_OPTION, ''),
			'profiles' => $profiles,
			'mark_seen' => (bool) get_option('vstrb_email_payment_mark_seen', 1),
			'max_messages' => max(1, min(100, (int) get_option('vstrb_email_payment_max_messages', 30))),
		];
	}

	public static function save_settings() {
		if (!current_user_can('manage_options')) return;

		$enabled = isset($_POST['vstrb_email_payment_enabled']) ? 1 : 0;
		$host = strtolower(trim(sanitize_text_field(wp_unslash($_POST['vstrb_email_payment_imap_host'] ?? ''))));
		$host = preg_replace('/[^a-z0-9.:-]/', '', $host);
		$port = absint($_POST['vstrb_email_payment_imap_port'] ?? 993);
		$port = ($port >= 1 && $port <= 65535) ? $port : 993;
		$encryption = sanitize_key(wp_unslash($_POST['vstrb_email_payment_imap_encryption'] ?? 'ssl'));
		if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) $encryption = 'ssl';
		$folder = trim(sanitize_text_field(wp_unslash($_POST['vstrb_email_payment_imap_folder'] ?? 'INBOX')));
		$folder = $folder !== '' ? str_replace(['{', '}'], '', $folder) : 'INBOX';
		$username = trim(sanitize_text_field(wp_unslash($_POST['vstrb_email_payment_imap_username'] ?? '')));
		$profiles = self::sanitize_profiles(wp_unslash($_POST['vstrb_email_payment_profiles'] ?? []));
		$max_messages = max(1, min(100, absint($_POST['vstrb_email_payment_max_messages'] ?? 30)));

		update_option('vstrb_email_payment_enabled', $enabled);
		update_option('vstrb_email_payment_imap_host', $host);
		update_option('vstrb_email_payment_imap_port', $port);
		update_option('vstrb_email_payment_imap_encryption', $encryption);
		update_option('vstrb_email_payment_imap_folder', $folder);
		update_option('vstrb_email_payment_imap_username', $username);
		update_option('vstrb_email_payment_profiles', $profiles);
		update_option('vstrb_email_payment_mark_seen', isset($_POST['vstrb_email_payment_mark_seen']) ? 1 : 0);
		update_option('vstrb_email_payment_max_messages', $max_messages);

		// Leave the stored secret unchanged when the field is blank. WordPress has
		// no portable key-management API, so hosts should protect wp-config.php and
		// the database just as they do other mail credentials.
		$password = (string) wp_unslash($_POST['vstrb_email_payment_imap_password'] ?? '');
		if ($password !== '') update_option(self::PASSWORD_OPTION, $password, false);

		self::schedule();
		$submit_action = sanitize_key(wp_unslash($_POST['vstrb_save_general'] ?? ''));
		if ($submit_action === 'test_parser') {
			$sample = (string) wp_unslash($_POST['vstrb_email_payment_sample'] ?? '');
			self::$page_profile_index = absint($_POST['vstrb_email_payment_test_profile'] ?? 0);
			$config = self::profile_config(self::config(), self::$page_profile_index);
			if (!$config) {
				self::$page_result = ['type' => 'error', 'message' => __('Add a bank profile before testing the parser.', 'vachr-short-term-rental-reservations')];
				return;
			}
			$reference = self::parse_reference($sample, $config);
			$amount = self::parse_amount($sample, $config);
			$currency = self::parse_currency($sample, $config);
			self::$page_result = [
				'type' => $reference !== '' ? 'success' : 'error',
				'message' => $reference !== ''
					? sprintf(__('Reference found: %1$s. Amount: %2$s. Currency: %3$s.', 'vachr-short-term-rental-reservations'), $reference, $amount !== null ? number_format($amount, 2, '.', '') : __('not found', 'vachr-short-term-rental-reservations'), $currency !== '' ? $currency : __('not found', 'vachr-short-term-rental-reservations'))
					: __('No payment reference was found in the sample. Adjust the templates or regular expressions.', 'vachr-short-term-rental-reservations'),
			];
		} elseif ($submit_action === 'fetch_email_payments') {
			self::$page_result = self::import_mailbox();
			self::save_last_result(self::$page_result);
		} elseif ($submit_action === 'run_email_payment_cron') {
			// Run the exact task registered with WP-Cron now, while still showing
			// its result on this page for an administrator's test.
			self::$page_result = self::cron_import();
		} elseif ($submit_action === 'generate_email_parser_regex') {
			$sample = trim((string) wp_unslash($_POST['vstrb_email_payment_sample'] ?? ''));
			self::$page_profile_index = absint($_POST['vstrb_email_payment_test_profile'] ?? 0);
			$result = self::generate_parser_pattern($sample);
			self::$page_result = $result;
			self::$ai_suggested_patterns = (array) ($result['patterns'] ?? []);
		}
	}

	private static function sanitize_profiles($raw_profiles) {
		if (!is_array($raw_profiles)) return [];
		$profiles = [];
		foreach (array_slice($raw_profiles, 0, 20) as $raw) {
			if (!is_array($raw)) continue;
			$name = sanitize_text_field((string) ($raw['name'] ?? ''));
			$senders = self::sanitize_sender_allowlist($raw['sender_allowlist'] ?? '');
			$templates = isset($raw['templates']) && is_array($raw['templates'])
				? array_values(array_intersect(['generic', 'czech', 'international'], array_map('sanitize_key', $raw['templates'])))
				: [];
			$profile = [
				'name' => $name,
				'sender_allowlist' => $senders,
				'templates' => array_values(array_unique($templates)),
				'reference_patterns' => self::sanitize_patterns($raw['reference_patterns'] ?? ''),
				'amount_patterns' => self::sanitize_patterns($raw['amount_patterns'] ?? ''),
				'currency_patterns' => self::sanitize_patterns($raw['currency_patterns'] ?? ''),
			];
			if ($profile['name'] !== '' || $profile['sender_allowlist'] !== '' || $profile['reference_patterns'] !== '' || $profile['amount_patterns'] !== '' || $profile['currency_patterns'] !== '') {
				if ($profile['name'] === '') $profile['name'] = sprintf(__('Bank profile %d', 'vachr-short-term-rental-reservations'), count($profiles) + 1);
				$profiles[] = $profile;
			}
		}
		return $profiles;
	}

	private static function profile_config($config, $index) {
		$profile = $config['profiles'][$index] ?? null;
		if (!is_array($profile)) return null;
		$config['active_profile'] = $profile;
		$config['sender_allowlist'] = (string) ($profile['sender_allowlist'] ?? '');
		$config['templates'] = (array) ($profile['templates'] ?? []);
		$config['custom_patterns'] = (string) ($profile['reference_patterns'] ?? '');
		$config['amount_patterns'] = (string) ($profile['amount_patterns'] ?? '');
		$config['currency_patterns'] = (string) ($profile['currency_patterns'] ?? '');
		return $config;
	}

	private static function profile_detail($config, $detail) {
		$name = trim((string) ($config['active_profile']['name'] ?? ''));
		return $name !== '' ? $name . ': ' . (string) $detail : (string) $detail;
	}

	private static function generate_parser_pattern($sample) {
		if (!function_exists('wp_ai_client_prompt') || !self::has_connected_ai_provider()) {
			return ['type' => 'error', 'message' => __('Connect an AI provider in Settings > Connectors to enable AI regex generation.', 'vachr-short-term-rental-reservations')];
		}
		if ($sample === '') {
			return ['type' => 'error', 'message' => __('Paste an example email before generating a regex.', 'vachr-short-term-rental-reservations')];
		}
		// The importer matches against tag-stripped, entity-decoded text, so the AI must see (and be tested on) that same text.
		$text = self::normalize_text($sample);
		try {
			$prompt = "You write PCRE regexes for parsing bank payment notification emails. The regexes are run with PHP preg_match on the plain text of the email (subject, then body; HTML tags already removed, line breaks possible).\n"
				. "Return ONLY a JSON object, no Markdown and no explanation, with exactly these keys: \"reference\", \"amount\", \"currency\".\n"
				. "Each value is one complete regex including delimiters and flags, e.g. ~Variabilní symbol:\s*(?<reference>\d+)~iu (use ~ as delimiter and always the u flag). Rules:\n"
				. "- reference: payment reference (variable symbol, message for recipient, transaction reference); capture it in the named group (?<reference>...).\n"
				. "- amount: the received amount, digits only with optional spaces and , or . separators, in the named group (?<amount>...); do not include the currency in the group.\n"
				. "- currency: the three-letter ISO code (CZK, EUR, ...) in the named group (?<currency>...). If the email only shows a symbol or abbreviation (Kč, €), use an empty string for currency.\n"
				. "- Anchor each regex on the fixed label that precedes the value; never capture unrelated numbers such as account numbers, dates or balances. Use \s* between label and value.\n"
				. "- If a value is not present in the email, use an empty string for that key.\n\nEMAIL SAMPLE:\n" . substr($text, 0, 12000);
			$response = wp_ai_client_prompt($prompt)->generate_text();
			if (is_wp_error($response)) throw new RuntimeException($response->get_error_message());
			if (is_string($response)) $raw = $response;
			elseif (is_object($response) && method_exists($response, 'get_text')) $raw = $response->get_text();
			elseif (is_object($response) && method_exists($response, 'to_array')) $raw = (string) ($response->to_array()['text'] ?? '');
			elseif (is_array($response)) $raw = (string) ($response['text'] ?? '');
			else $raw = '';
		} catch (Throwable $error) {
			return ['type' => 'error', 'message' => sprintf(__('AI regex generation failed: %s', 'vachr-short-term-rental-reservations'), $error->getMessage())];
		}
		// Tolerate Markdown fences or chatter around the JSON object.
		$raw = (string) $raw;
		$start = strpos($raw, '{');
		$end = strrpos($raw, '}');
		$data = ($start !== false && $end > $start) ? json_decode(substr($raw, $start, $end - $start + 1), true) : null;
		if (!is_array($data)) {
			return ['type' => 'error', 'message' => __('AI did not return usable regexes. Try a clearer email sample.', 'vachr-short-term-rental-reservations')];
		}

		$patterns = [];
		$found = [];
		foreach (['reference', 'amount', 'currency'] as $field) {
			$candidate = trim((string) ($data[$field] ?? ''));
			if ($candidate === '' || strlen($candidate) > 500 || strpos($candidate, '(?<' . $field . '>') === false) continue;
			$matches = [];
			if (@preg_match($candidate, $text, $matches) !== 1) continue;
			$value = trim((string) ($matches[$field] ?? ''));
			if ($value === '') continue;
			if ($field === 'currency' && !preg_match('/^[A-Za-z]{3}$/', $value)) continue;
			if ($field === 'amount' && !preg_match('/\d/', $value)) continue;
			$patterns[$field] = $candidate;
			$found[] = $field . ': ' . $value;
		}
		if (!isset($patterns['reference'])) {
			return ['type' => 'error', 'message' => __('The generated regex did not extract a reference from this sample. Try including the full email subject and body.', 'vachr-short-term-rental-reservations')];
		}
		return ['type' => 'success', 'patterns' => $patterns, 'message' => sprintf(__('AI generated regexes that matched the sample (%s) and added them to the selected profile. Review them and save settings to keep them.', 'vachr-short-term-rental-reservations'), implode('; ', $found))];
	}

	private static function normalize_text($text) {
		return trim(html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8'));
	}

	private static function sanitize_sender_allowlist($value) {
		$items = preg_split('/[,\r\n]+/', (string) $value);
		$clean = [];
		foreach ($items as $item) {
			$item = strtolower(trim(sanitize_text_field($item)));
			if ($item === '') continue;
			if (strpos($item, '@') === 0) $item = substr($item, 1);
			if (preg_match('/^[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}$/', $item) || preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $item)) {
				$clean[] = $item;
			}
		}
		return implode("\n", array_values(array_unique($clean)));
	}

	private static function sanitize_patterns($value) {
		$lines = preg_split('/\r\n|\r|\n/', (string) $value);
		$clean = [];
		foreach ($lines as $line) {
			// Do not use an HTML sanitizer here: the named PCRE capture
			// (?<reference>...) contains angle brackets by design.
			$line = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $line));
			if ($line === '' || strlen($line) > 500 || count($clean) >= 20) continue;
			if (@preg_match($line, '') === false) continue; // Custom patterns must include delimiters.
			$clean[] = $line;
		}
		return implode("\n", $clean);
	}

	private static function import_mailbox() {
		$config = self::config();
		if ($config['host'] === '' || $config['username'] === '' || $config['password'] === '') {
			return self::result_error(__('Complete the IMAP host, username, and password before importing email payments.', 'vachr-short-term-rental-reservations'));
		}

		$client = null;
		try {
			$client = new VSTRB_IMAP_Stream_Client($config['host'], $config['port'], $config['encryption'], $config['username'], $config['password'], $config['folder']);
			$message_numbers = $client->search_unseen($config['max_messages']);
			$result = ['type' => 'success', 'processed' => 0, 'matched' => 0, 'unmatched' => 0, 'ignored' => 0, 'message' => ''];
			foreach ($message_numbers as $message_number) {
				$outcome = self::process_message($client, (int) $message_number, $config);
				if ($outcome === 'duplicate' || $outcome === 'ignored' || $outcome === 'skip') $result['ignored']++;
				elseif ($outcome === 'matched') $result['matched']++;
				else $result['unmatched']++;
				$result['processed']++;
				if ($config['mark_seen'] && $outcome !== 'error' && $outcome !== 'skip') {
					$client->mark_seen((int) $message_number);
				}
			}
			$result['message'] = sprintf(
				/* translators: 1: scanned emails, 2: matched payments, 3: unmatched emails, 4: already processed/ignored emails. */
				__('Email import finished: %1$d scanned, %2$d matched, %3$d unmatched, %4$d ignored.', 'vachr-short-term-rental-reservations'),
				$result['processed'], $result['matched'], $result['unmatched'], $result['ignored']
			);
			return $result;
		} catch (Throwable $exception) {
			return self::result_error(sprintf(__('Mailbox connection failed: %s', 'vachr-short-term-rental-reservations'), $exception->getMessage()));
		} finally {
			if ($client) $client->close();
		}
	}

	private static function mailbox_string($config) {
		$flags = '/imap';
		if ($config['encryption'] === 'ssl') $flags .= '/ssl';
		if ($config['encryption'] === 'tls') $flags .= '/tls';
		return '{' . $config['host'] . ':' . (int) $config['port'] . $flags . '}' . $config['folder'];
	}

	private static function process_message($client, $message_number, $config) {
		$email = self::parse_raw_email($client->fetch_message($message_number));
		if (!$email) return 'error';
		$overview = (object) ['date' => $email['date'], 'message_id' => $email['message_id']];
		$sender = self::email_from_value($email['from']);
		$subject = $email['subject'];
		$uid = $message_number;
		$message_id = trim((string) ($overview->message_id ?? ''));
		$key = hash('sha256', self::mailbox_string($config) . '|' . ($message_id !== '' ? $message_id : $uid . '|' . $sender . '|' . $subject));
		if (self::message_exists($key)) return 'duplicate';

		// Booking.com / Airbnb / other platform notifications belong to the Email Reservations importer; leave them unread for it.
		if (class_exists('VSTRB_Email_Channel_Import') && VSTRB_Email_Channel_Import::claims_sender($sender)) return 'skip';

		$profile_indices = [];
		$best_specificity = -1;
		foreach ((array) $config['profiles'] as $index => $profile) {
			$allowlist = (string) ($profile['sender_allowlist'] ?? '');
			if (!self::sender_allowed($sender, $allowlist)) continue;
			$specificity = self::sender_specificity($sender, $allowlist);
			if ($specificity > $best_specificity) {
				$profile_indices = [$index];
				$best_specificity = $specificity;
			} elseif ($specificity === $best_specificity) {
				$profile_indices[] = $index;
			}
		}
		if (count($profile_indices) !== 1) {
			$details = count($profile_indices) > 1 ? __('Sender matches more than one bank profile.', 'vachr-short-term-rental-reservations') : __('No bank profile matches this sender.', 'vachr-short-term-rental-reservations');
			self::log_message($key, $uid, $overview, $sender, $subject, '', null, '', '', null, 'ignored', $details);
			return 'ignored';
		}
		$config = self::profile_config($config, (int) $profile_indices[0]);

		$text = $subject . "\n" . $email['body'];
		$reference = self::parse_reference($text, $config);
		$amount = self::parse_amount($text, $config);
		$currency = self::parse_currency($text, $config);
		if ($reference === '') {
			self::log_message($key, $uid, $overview, $sender, $subject, '', $amount, $currency, '', null, 'unmatched', self::profile_detail($config, __('No reference found.', 'vachr-short-term-rental-reservations')));
			return 'unmatched';
		}

		$match = self::find_booking($reference);
		if (!$match['booking_id']) {
			self::log_message($key, $uid, $overview, $sender, $subject, $reference, $amount, $currency, '', null, 'unmatched', self::profile_detail($config, __('No unpaid reservation matches this reference.', 'vachr-short-term-rental-reservations')));
			return 'unmatched';
		}
		if (!empty($match['already_paid'])) {
			self::log_message($key, $uid, $overview, $sender, $subject, $reference, $amount, $currency, $match['match_type'], $match['booking_id'], 'ignored', self::profile_detail($config, __('Reservation is already paid.', 'vachr-short-term-rental-reservations')));
			return 'ignored';
		}

		$payment_result = VSTRB_Payment_Service::record_payment((int) $match['booking_id'], [
			'provider' => 'bank_email', 'amount' => $amount, 'reference' => $reference,
			'currency' => $currency, 'idempotency_key' => $key,
		], new VSTRB_Actor_Context('system:mail-payment-import', ['payments.record']));
		$paid = $payment_result->is_success();
		if (!$paid) {
			// Keep the message unread and do not record its key, so a transient
			// database failure can be retried on the next import.
			return 'error';
		}
		self::log_message($key, $uid, $overview, $sender, $subject, $reference, $amount, $currency, $match['match_type'], $match['booking_id'], 'matched', self::profile_detail($config, sprintf(__('Payment matched to reservation #%d.', 'vachr-short-term-rental-reservations'), (int) $match['booking_id'])));
		return 'matched';
	}

	private static function parse_reference($text, $config) {
		$text = trim(html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8'));
		if ($text === '') return '';
		foreach (self::patterns($config) as $pattern) {
			$matches = [];
			if (@preg_match($pattern, $text, $matches) !== 1) continue; // A bad admin pattern must never stop imports.
			$value = $matches['reference'] ?? ($matches[1] ?? '');
			$value = self::normalize_reference($value);
			if ($value !== '') return $value;
		}
		return '';
	}

	private static function parse_amount($text, $config) {
		$value = self::parse_value($text, $config['amount_patterns'] ?? '', 'amount');
		if ($value === '') {
			$symbol_amount = self::parse_currency_symbol_amount($text);
			$value = $symbol_amount['amount'];
		}
		if ($value === '') return null;
		$value = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $value);
		$value = preg_replace('/[^0-9,.\-]/', '', $value);
		if ($value === '' || substr_count($value, '-') > 1 || (strpos($value, '-') !== false && strpos($value, '-') !== 0)) return null;
		$last_comma = strrpos($value, ',');
		$last_dot = strrpos($value, '.');
		if ($last_comma !== false && $last_dot !== false) {
			if ($last_comma > $last_dot) $value = str_replace('.', '', $value);
			else $value = str_replace(',', '', $value);
		}
		if (strpos($value, ',') !== false) $value = str_replace(',', '.', $value);
		if (!is_numeric($value)) return null;
		$amount = (float) $value;
		return $amount >= 0 ? $amount : null;
	}

	private static function parse_currency($text, $config) {
		$value = strtoupper(self::parse_value($text, $config['currency_patterns'] ?? '', 'currency'));
		if (preg_match('/^[A-Z]{3}$/', $value)) return $value;
		$symbol_amount = self::parse_currency_symbol_amount($text);
		return $symbol_amount['currency'];
	}

	/**
	 * Finds an amount written immediately before or after an unambiguous currency
	 * symbol. Bank emails (including Revolut's) commonly use "€89.00" rather
	 * than a separate ISO currency field.
	 */
	private static function parse_currency_symbol_amount($text) {
		$text = trim(wp_strip_all_tags((string) $text));
		if ($text === '') return ['amount' => '', 'currency' => ''];
		$number = '[+-]?(?:[0-9]{1,3}(?:[\\s\\x{00A0}\\x{202F},.][0-9]{3})+|[0-9]+)(?:[,.][0-9]{1,2})?';
		$pattern = '~(?:(?<symbol>€|£|\\$|¥|₹|Kč|zł)\\s*(?<amount>' . $number . ')|(?<amount_after>' . $number . ')\\s*(?<symbol_after>€|£|\\$|¥|₹|Kč|zł))~iu';
		$matches = [];
		if (@preg_match($pattern, $text, $matches) !== 1) return ['amount' => '', 'currency' => ''];

		$symbol = (string) (!empty($matches['symbol']) ? $matches['symbol'] : ($matches['symbol_after'] ?? ''));
		$amount = (string) (!empty($matches['amount']) ? $matches['amount'] : ($matches['amount_after'] ?? ''));
		$currencies = ['€' => 'EUR', '£' => 'GBP', '$' => 'USD', '¥' => 'JPY', '₹' => 'INR', 'Kč' => 'CZK', 'KČ' => 'CZK', 'kč' => 'CZK', 'kČ' => 'CZK', 'zł' => 'PLN', 'ZŁ' => 'PLN'];
		return ['amount' => trim($amount), 'currency' => $currencies[$symbol] ?? ''];
	}

	private static function parse_value($text, $patterns, $capture_name) {
		$text = trim(html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8'));
		if ($text === '') return '';
		foreach (preg_split('/\r\n|\r|\n/', (string) $patterns) as $pattern) {
			$pattern = trim($pattern);
			$matches = [];
			if ($pattern === '' || @preg_match($pattern, $text, $matches) !== 1) continue;
			$value = $matches[$capture_name] ?? ($matches[1] ?? '');
			$value = trim(wp_strip_all_tags((string) $value));
			if ($value !== '') return $value;
		}
		return '';
	}

	private static function patterns($config) {
		$patterns = [];
		foreach ((array) $config['templates'] as $template) {
			if ($template === 'generic') $patterns[] = '~\\b(?:payment\\s*(?:reference|ref\\.?)|reference|ref\\.?)\\b(?:\\s|[:#=\\-\\\\`])*(?<reference>[A-Z0-9][A-Z0-9._/\\-]{1,118})~iu';
			if ($template === 'czech') $patterns[] = '~\\b(?:variabiln(?:í|y)\\s*symbol|var\\.?\\s*sym\\.?|VS)\\s*[:#=\\-]?\\s*(?<reference>\\d{1,10})\\b~iu';
			if ($template === 'international') $patterns[] = '~\\b(?:Verwendungszweck|Zahlungsreferenz|Kundenreferenz|référence(?:\\s+de\\s+paiement)?|réf\\.?|referencia(?:\\s+de\\s+pago)?|número\\s+de\\s+referencia|concepto|causale|referência|referencia\\s+pagamento|payment\\s*(?:reference|ref\\.?|identifier)|transaction\\s*reference|betalingskenmerk|betalingsreferentie|KID(?:-nummer)?|OCR(?:-?(?:referen[cs]e|nummer))?|viitenumero|viite|betalings-ID|tytuł\\s+przelewu|tytułem|poziv\\s+na\\s+broj|közlemény)\\s*[:#=\\-]?\\s*(?<reference>[A-Z0-9][A-Z0-9._/\\-]{1,118})~iu';
		}
		$custom = preg_split('/\r\n|\r|\n/', (string) $config['custom_patterns']);
		foreach ($custom as $pattern) {
			$pattern = trim($pattern);
			if ($pattern !== '' && @preg_match($pattern, '') !== false) $patterns[] = $pattern;
		}
		return apply_filters('vstrb_email_payment_reference_patterns', $patterns, $config);
	}

	private static function normalize_reference($reference) {
		$reference = trim(wp_strip_all_tags((string) $reference));
		$reference = preg_replace('/\s+/u', '', $reference);
		$reference = preg_replace('/[^A-Za-z0-9._\/-]/', '', $reference);
		return substr((string) $reference, 0, 190);
	}

	private static function find_booking($reference) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$reference = self::normalize_reference($reference);
		$numeric_reference = preg_replace('/\D+/', '', $reference);
		$candidates = [];

		$meta_rows = $wpdb->get_results($wpdb->prepare(
			"SELECT booking_id, meta_key, meta_value FROM {$t['booking_meta']} WHERE meta_key IN ('payment_reference', 'invoice_number') AND meta_value = %s",
			$reference
		), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ($meta_rows as $row) $candidates[(int) $row['booking_id']] = $row['meta_key'] === 'invoice_number' ? 'invoice_number' : 'payment_reference';

		$invoice_rows = $wpdb->get_results($wpdb->prepare("SELECT booking_id FROM {$t['invoices']} WHERE invoice_number=%s", $reference), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ($invoice_rows as $row) $candidates[(int) $row['booking_id']] = 'invoice_number';

		$booking_rows = $wpdb->get_results($wpdb->prepare("SELECT id FROM {$t['bookings']} WHERE external_booking_id=%s", $reference), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ($booking_rows as $row) $candidates[(int) $row['id']] = 'reservation_number';

		// Numeric national references such as Czech variable symbols, Nordic KID/OCR
		// identifiers, and invoice references can be rendered with separators.
		// Compare their digit sequences only as a fallback after exact matching.
		if (strlen($numeric_reference) >= 4) {
			$numeric_rows = $wpdb->get_results("SELECT booking_id, meta_key, meta_value FROM {$t['booking_meta']} WHERE meta_key IN ('payment_reference', 'invoice_number')", ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			foreach ($numeric_rows as $row) {
				$digits = preg_replace('/\D+/', '', (string) $row['meta_value']);
				if ($digits !== '' && substr($digits, -10) === substr($numeric_reference, -10)) {
					$candidates[(int) $row['booking_id']] = 'variable_symbol';
				}
			}
		}
		if (count($candidates) !== 1) return ['booking_id' => 0, 'match_type' => '', 'already_paid' => false];

		$booking_id = 0;
		foreach ($candidates as $candidate_booking_id => $candidate_type) {
			$booking_id = (int) $candidate_booking_id;
			break;
		}
		$booking_status = (string) $wpdb->get_var($wpdb->prepare("SELECT status FROM {$t['bookings']} WHERE id=%d", $booking_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (!in_array($booking_status, ['pending', 'confirmed'], true)) {
			return ['booking_id' => 0, 'match_type' => '', 'already_paid' => false];
		}
		$paid_amount = (float) $wpdb->get_var($wpdb->prepare(
			"SELECT COALESCE(SUM(p.amount - COALESCE(r.amount_refunded,0)),0) FROM {$t['payments']} p LEFT JOIN (SELECT payment_id, SUM(amount) AS amount_refunded FROM {$t['refunds']} WHERE status='succeeded' GROUP BY payment_id) r ON r.payment_id=p.id WHERE p.booking_id=%d AND p.status IN ('paid','refunded')",
			$booking_id
		)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expected_amount = (float) $wpdb->get_var($wpdb->prepare(
			"SELECT meta_value FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key='payment_total_due' ORDER BY id DESC LIMIT 1",
			$booking_id
		)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($expected_amount <= 0) {
			$expected_amount = (float) $wpdb->get_var($wpdb->prepare("SELECT total_price FROM {$t['bookings']} WHERE id=%d", $booking_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		$already_paid = ($expected_amount > 0 && $paid_amount >= $expected_amount - 0.009);
		if (!$already_paid) {
			$already_paid = (bool) $wpdb->get_var($wpdb->prepare(
				"SELECT 1 FROM {$t['invoices']} WHERE booking_id=%d AND status='paid' LIMIT 1",
				$booking_id
			)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}
		return ['booking_id' => $booking_id, 'match_type' => (string) $candidates[$booking_id], 'already_paid' => $already_paid];
	}


	public static function sender_allowed($sender, $allowlist) {
		$allowlist = trim((string) $allowlist);
		if ($allowlist === '') return true;
		$sender = strtolower(trim($sender));
		$domain = strpos($sender, '@') !== false ? substr(strrchr($sender, '@'), 1) : '';
		foreach (preg_split('/[,\r\n]+/', $allowlist) as $allowed) {
			$allowed = strtolower(trim($allowed));
			if ($allowed !== '' && ($sender === $allowed || $domain === $allowed)) return true;
		}
		return false;
	}

	public static function sender_specificity($sender, $allowlist) {
		$allowlist = trim((string) $allowlist);
		if ($allowlist === '') return 0;
		$sender = strtolower(trim((string) $sender));
		$domain = strpos($sender, '@') !== false ? substr(strrchr($sender, '@'), 1) : '';
		$best = 0;
		foreach (preg_split('/[,\r\n]+/', $allowlist) as $allowed) {
			$allowed = strtolower(trim($allowed));
			if ($allowed === '') continue;
			if ($sender === $allowed) $best = 2;
			elseif ($domain === $allowed) $best = max($best, 1);
		}
		return $best;
	}

	public static function email_from_value($from) {
		$from = (string) $from;
		if (preg_match('/<([^>]+)>/', $from, $matches)) return sanitize_email($matches[1]);
		return sanitize_email($from);
	}

	public static function parse_raw_email($raw) {
		$separator = strpos($raw, "\r\n\r\n");
		$separator_length = 4;
		if ($separator === false) {
			$separator = strpos($raw, "\n\n");
			$separator_length = 2;
		}
		if ($separator === false) return false;
		$headers = self::parse_headers(substr($raw, 0, $separator));
		$body = substr($raw, $separator + $separator_length);
		$text_parts = self::decode_mime_part($headers, $body, 0);
		return [
			'from' => self::decode_header($headers['from'] ?? ''),
			'subject' => self::decode_header($headers['subject'] ?? ''),
			'date' => $headers['date'] ?? '',
			'message_id' => trim((string) ($headers['message-id'] ?? ''), "<> \t\r\n"),
			'body' => substr(implode("\n", $text_parts), 0, 512000),
		];
	}

	private static function parse_headers($raw_headers) {
		$unfolded = preg_replace('/\r?\n[ \t]+/', ' ', (string) $raw_headers);
		$headers = [];
		foreach (preg_split('/\r?\n/', $unfolded) as $line) {
			$colon = strpos($line, ':');
			if ($colon === false) continue;
			$name = strtolower(trim(substr($line, 0, $colon)));
			if ($name === '') continue;
			$value = trim(substr($line, $colon + 1));
			$headers[$name] = isset($headers[$name]) ? $headers[$name] . ', ' . $value : $value;
		}
		return $headers;
	}

	private static function decode_mime_part($headers, $body, $depth) {
		if ($depth > 8 || stripos((string) ($headers['content-disposition'] ?? ''), 'attachment') === 0) return [];
		$content_type = (string) ($headers['content-type'] ?? 'text/plain');
		if (preg_match('/^multipart\/[^;]+.*?boundary\s*=\s*(?:"([^"]+)"|([^;\s]+))/i', $content_type, $boundary_match)) {
			$boundary = $boundary_match[1] !== '' ? $boundary_match[1] : $boundary_match[2];
			$parts = [];
			foreach (explode('--' . $boundary, (string) $body) as $chunk) {
				$chunk = ltrim($chunk, "\r\n");
				if ($chunk === '' || strpos($chunk, '--') === 0) continue;
				$split = strpos($chunk, "\r\n\r\n");
				$split_length = 4;
				if ($split === false) { $split = strpos($chunk, "\n\n"); $split_length = 2; }
				if ($split === false) continue;
				$part_headers = self::parse_headers(substr($chunk, 0, $split));
				$parts = array_merge($parts, self::decode_mime_part($part_headers, substr($chunk, $split + $split_length), $depth + 1));
			}
			return $parts;
		}
		if (!preg_match('/^text\/(plain|html)\b/i', $content_type, $type_match)) return [];
		$subtype = strtolower($type_match[1]);
		$encoding = strtolower(trim((string) ($headers['content-transfer-encoding'] ?? '')));
		if ($encoding === 'base64') $body = base64_decode((string) $body, true) ?: '';
		elseif ($encoding === 'quoted-printable') $body = quoted_printable_decode((string) $body);
		if (preg_match('/charset\s*=\s*(?:"([^"]+)"|([^;\s]+))/i', $content_type, $charset_match)) {
			$charset = $charset_match[1] !== '' ? $charset_match[1] : $charset_match[2];
			if (function_exists('iconv')) {
				$converted = @iconv($charset, 'UTF-8//IGNORE', (string) $body);
				if ($converted !== false) $body = $converted;
			}
		}
		if ($subtype === 'html') $body = html_entity_decode(wp_strip_all_tags($body), ENT_QUOTES, 'UTF-8');
		$body = preg_replace('/[ \t]+/', ' ', (string) $body);
		return trim($body) !== '' ? [$body] : [];
	}

	private static function decode_header($value) {
		return preg_replace_callback('/=\?([^?]+)\?([bq])\?([^?]*)\?=/i', function ($match) {
			$decoded = strtolower($match[2]) === 'b' ? base64_decode($match[3], true) : quoted_printable_decode(str_replace('_', ' ', $match[3]));
			if ($decoded === false) return $match[0];
			if (strtolower($match[1]) !== 'utf-8' && function_exists('iconv')) {
				$converted = @iconv($match[1], 'UTF-8//IGNORE', $decoded);
				if ($converted !== false) $decoded = $converted;
			}
			return $decoded;
		}, (string) $value);
	}

	public static function message_exists($key) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		return (bool) $wpdb->get_var($wpdb->prepare("SELECT id FROM {$t['email_payment_messages']} WHERE message_key=%s LIMIT 1", $key)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	public static function log_message($key, $uid, $overview, $sender, $subject, $reference, $amount, $currency, $match_type, $booking_id, $status, $details) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$date = !empty($overview->date) ? gmdate('Y-m-d H:i:s', strtotime((string) $overview->date)) : null;
		$wpdb->insert($t['email_payment_messages'], [ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			'message_key' => $key, 'mailbox_uid' => $uid ?: null, 'message_date' => $date,
			'sender' => $sender, 'subject' => substr($subject, 0, 255), 'parsed_reference' => $reference,
			'parsed_amount' => $amount !== null ? number_format((float) $amount, 2, '.', '') : null, 'parsed_currency' => $currency,
			'match_type' => $match_type, 'booking_id' => $booking_id ?: null, 'status' => $status,
			'details' => substr((string) $details, 0, 255),
		]);
	}

	private static function result_error($message) {
		return ['type' => 'error', 'processed' => 0, 'matched' => 0, 'unmatched' => 0, 'ignored' => 0, 'message' => $message];
	}

	private static function save_last_result($result) {
		update_option('vstrb_email_payment_last_run_at', current_time('mysql'));
		update_option('vstrb_email_payment_last_result', sanitize_text_field((string) ($result['message'] ?? '')));
	}

	private static function render_profile_fieldset($profile, $index, $suggested_patterns = []) {
		$templates = (array) ($profile['templates'] ?? []);
		$reference_patterns = (string) ($profile['reference_patterns'] ?? '');
		$amount_patterns = (string) ($profile['amount_patterns'] ?? '');
		$currency_patterns = (string) ($profile['currency_patterns'] ?? '');
		foreach (['reference_patterns' => 'reference', 'amount_patterns' => 'amount', 'currency_patterns' => 'currency'] as $var => $field) {
			if (!empty($suggested_patterns[$field])) $$var .= ($$var !== '' ? "\n" : '') . $suggested_patterns[$field];
		}
		?>
		<fieldset class="vstrb-bank-profile" data-index="<?php echo esc_attr((string) $index); ?>">
			<div class="vstrb-bank-profile__header">
				<label><strong><?php esc_html_e('Profile name', 'vachr-short-term-rental-reservations'); ?></strong><input type="text" name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][name]" value="<?php echo esc_attr((string) ($profile['name'] ?? '')); ?>" placeholder="Revolut"></label>
				<button type="button" class="button-link-delete vstrb-remove-profile"><?php esc_html_e('Remove profile', 'vachr-short-term-rental-reservations'); ?></button>
			</div>
			<div class="vstrb-bank-profile__top">
				<label><?php esc_html_e('Allowed sender email or domain (one per line)', 'vachr-short-term-rental-reservations'); ?><textarea name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][sender_allowlist]" rows="2" placeholder="notifications@bank.example&#10;bank.example"><?php echo esc_textarea((string) ($profile['sender_allowlist'] ?? '')); ?></textarea></label>
				<div class="vstrb-bank-profile__templates">
					<strong><?php esc_html_e('Reference templates', 'vachr-short-term-rental-reservations'); ?></strong>
					<div>
						<label><input type="checkbox" name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][templates][]" value="generic" <?php checked(in_array('generic', $templates, true)); ?>> <?php esc_html_e('Generic', 'vachr-short-term-rental-reservations'); ?></label>
						<label><input type="checkbox" name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][templates][]" value="czech" <?php checked(in_array('czech', $templates, true)); ?>> <?php esc_html_e('National references / VS', 'vachr-short-term-rental-reservations'); ?></label>
						<label><input type="checkbox" name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][templates][]" value="international" <?php checked(in_array('international', $templates, true)); ?>> <?php esc_html_e('International', 'vachr-short-term-rental-reservations'); ?></label>
					</div>
				</div>
			</div>
			<div class="vstrb-bank-profile__regex-grid">
				<label><?php esc_html_e('Reference regular expressions', 'vachr-short-term-rental-reservations'); ?><textarea name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][reference_patterns]" rows="3" placeholder="~Reference:\s*(?&lt;reference&gt;[A-Z0-9-]+)~iu"><?php echo esc_textarea($reference_patterns); ?></textarea></label>
				<label><?php esc_html_e('Amount regular expressions', 'vachr-short-term-rental-reservations'); ?><textarea name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][amount_patterns]" rows="3" placeholder="~Amount:\s*(?&lt;amount&gt;[0-9\s.,]+)~iu"><?php echo esc_textarea($amount_patterns); ?></textarea></label>
				<label><?php esc_html_e('Currency regular expressions', 'vachr-short-term-rental-reservations'); ?><textarea name="vstrb_email_payment_profiles[<?php echo esc_attr((string) $index); ?>][currency_patterns]" rows="3" placeholder="~Currency:\s*(?&lt;currency&gt;[A-Z]{3})~iu"><?php echo esc_textarea($currency_patterns); ?></textarea></label>
			</div>
			<p class="description vstrb-bank-profile__hint"><?php esc_html_e('One PCRE per line. Capture the value as (?<reference>...), (?<amount>...), or (?<currency>...), or use the first capture group. Amount accepts formats such as 1 234,50 and 1,234.50; common adjacent symbols such as €89.00 are detected automatically. A custom currency capture must be a three-letter code.', 'vachr-short-term-rental-reservations'); ?></p>
		</fieldset>
		<?php
	}

	public static function render_settings() {
		global $wpdb;
		$config = self::config();
		$last_run = (string) get_option('vstrb_email_payment_last_run_at', '');
		$last_result = (string) get_option('vstrb_email_payment_last_result', '');
		$ai_connected = function_exists('wp_ai_client_prompt') && self::has_connected_ai_provider();
		$t = VSTRB_DB::tables();
		$recent_messages = $wpdb->get_results("SELECT sender, subject, booking_id, parsed_reference, parsed_amount, parsed_currency, match_type, status, details, processed_at FROM {$t['email_payment_messages']} WHERE match_type <> 'channel' ORDER BY id DESC LIMIT 50", ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (self::$page_result) {
			echo '<tr><td colspan="2"><div class="notice notice-' . esc_attr(self::$page_result['type'] === 'success' ? 'success' : 'error') . ' inline"><p>' . esc_html(self::$page_result['message']) . '</p></div></td></tr>';
		}
		?>
		<tr><th colspan="2" style="padding-top:18px;border-top:1px solid #dcdcde"><?php esc_html_e('Bank Payment Email Import', 'vachr-short-term-rental-reservations'); ?> <?php echo VSTRB_Docs_Page::help_link('bank-payment-import', __('Bank Payment Email Import', 'vachr-short-term-rental-reservations')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></th></tr>
		<tr><td colspan="2"><p class="description"><?php esc_html_e('Reads unread IMAP messages, extracts a payment reference or variable symbol, and marks exactly one matching unpaid reservation as paid. Raw email bodies are never saved.', 'vachr-short-term-rental-reservations'); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Enable importer', 'vachr-short-term-rental-reservations'); ?></th><td><label><input type="checkbox" name="vstrb_email_payment_enabled" value="1" <?php checked($config['enabled']); ?>> <?php esc_html_e('Import automatically every 5 minutes via WordPress cron.', 'vachr-short-term-rental-reservations'); ?></label></td></tr>
		<tr><th scope="row"><?php esc_html_e('IMAP server', 'vachr-short-term-rental-reservations'); ?></th><td><div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><input type="text" name="vstrb_email_payment_imap_host" value="<?php echo esc_attr($config['host']); ?>" placeholder="imap.example.com" class="regular-text"><input type="number" name="vstrb_email_payment_imap_port" value="<?php echo (int) $config['port']; ?>" min="1" max="65535" style="width:90px"><select name="vstrb_email_payment_imap_encryption"><option value="ssl" <?php selected($config['encryption'], 'ssl'); ?>>SSL</option><option value="tls" <?php selected($config['encryption'], 'tls'); ?>>TLS</option><option value="none" <?php selected($config['encryption'], 'none'); ?>><?php esc_html_e('None', 'vachr-short-term-rental-reservations'); ?></option></select></div><p class="description"><?php esc_html_e('Most providers use imap.example.com, port 993 and SSL. Use an app password where your email provider requires it.', 'vachr-short-term-rental-reservations'); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Mailbox', 'vachr-short-term-rental-reservations'); ?></th><td><p><label><?php esc_html_e('Folder', 'vachr-short-term-rental-reservations'); ?><br><input type="text" name="vstrb_email_payment_imap_folder" value="<?php echo esc_attr($config['folder']); ?>" class="regular-text" placeholder="INBOX"></label></p><p><label><?php esc_html_e('Username', 'vachr-short-term-rental-reservations'); ?><br><input type="text" name="vstrb_email_payment_imap_username" value="<?php echo esc_attr($config['username']); ?>" class="regular-text" autocomplete="username"></label></p><p><label><?php esc_html_e('Password / app password', 'vachr-short-term-rental-reservations'); ?><br><input type="password" name="vstrb_email_payment_imap_password" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr(get_option(self::PASSWORD_OPTION, '') !== '' ? __('Stored — enter only to replace', 'vachr-short-term-rental-reservations') : ''); ?>"></label></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Bank parser profiles', 'vachr-short-term-rental-reservations'); ?></th><td>
			<p class="description"><?php esc_html_e('Create one profile per bank. The sender selects the matching profile, which supplies its own reference, amount, and currency patterns.', 'vachr-short-term-rental-reservations'); ?></p>
			<input type="hidden" name="vstrb_email_payment_profiles_present" value="1">
			<div data-vstrb-bank-profiles data-next-index="<?php echo esc_attr((string) count($config['profiles'])); ?>">
				<?php foreach ($config['profiles'] as $index => $profile) self::render_profile_fieldset($profile, $index, (int) $index === self::$page_profile_index ? self::$ai_suggested_patterns : []); ?>
			</div>
			<button type="button" class="button" data-vstrb-add-bank-profile><?php esc_html_e('Add bank profile', 'vachr-short-term-rental-reservations'); ?></button>
			<template data-vstrb-bank-profile-template><?php self::render_profile_fieldset(['name' => '', 'sender_allowlist' => '', 'templates' => ['generic', 'czech', 'international'], 'reference_patterns' => '', 'amount_patterns' => '', 'currency_patterns' => ''], '__INDEX__'); ?></template>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e('How to build a bank email parser', 'vachr-short-term-rental-reservations'); ?></th><td><div style="max-width:820px;background:#f6f7f7;border:1px solid #dcdcde;padding:12px"><p style="margin:0"><?php esc_html_e('Paste a real bank notification into Test parser, select that bank profile, and create regexes for the fixed labels before its reference, amount, and currency. Put each changing value inside its named capture, such as (?<reference>...), (?<amount>...), or (?<currency>...). Add that bank’s sender email or domain to the profile so the importer selects it automatically.', 'vachr-short-term-rental-reservations'); ?></p></div></td></tr>
		<tr><th scope="row"><?php esc_html_e('Import behavior', 'vachr-short-term-rental-reservations'); ?></th><td><label><input type="checkbox" name="vstrb_email_payment_mark_seen" value="1" <?php checked($config['mark_seen']); ?>> <?php esc_html_e('Mark successfully evaluated messages as read.', 'vachr-short-term-rental-reservations'); ?></label><p><label><?php esc_html_e('Maximum unread emails per run', 'vachr-short-term-rental-reservations'); ?><br><input type="number" name="vstrb_email_payment_max_messages" value="<?php echo (int) $config['max_messages']; ?>" min="1" max="100"></label></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Test parser', 'vachr-short-term-rental-reservations'); ?></th><td><label><?php esc_html_e('Profile', 'vachr-short-term-rental-reservations'); ?> <select name="vstrb_email_payment_test_profile"><?php foreach ($config['profiles'] as $index => $profile) : ?><option value="<?php echo esc_attr((string) $index); ?>" <?php selected(self::$page_profile_index, $index); ?>><?php echo esc_html((string) ($profile['name'] ?? '')); ?></option><?php endforeach; ?></select></label><br><textarea name="vstrb_email_payment_sample" rows="4" class="large-text" placeholder="Variabilní symbol: 20260001"></textarea><p><button type="submit" name="vstrb_save_general" value="generate_email_parser_regex" class="button" <?php disabled(!$ai_connected); ?>><?php esc_html_e('Generate regex with AI', 'vachr-short-term-rental-reservations'); ?></button> <span class="description"><?php echo $ai_connected ? esc_html__('The email sample is sent to your connected AI provider only when you click this button.', 'vachr-short-term-rental-reservations') : esc_html__('Connect an AI provider in Settings > Connectors to enable AI regex generation.', 'vachr-short-term-rental-reservations'); ?></span> <span class="description"><?php echo wp_kses(sprintf(esc_html__('Need an AI provider? Try the free %s plugin.', 'vachr-short-term-rental-reservations'), '<a href="https://wordpress.org/plugins/vachr-web-search-connector-for-deepseek/" target="_blank" rel="noopener">Vachr Web Search Connector for DeepSeek</a>'), ['a' => ['href' => [], 'target' => [], 'rel' => []]]); ?></span><br><button type="submit" name="vstrb_save_general" value="test_parser" class="button"><?php esc_html_e('Test selected profile', 'vachr-short-term-rental-reservations'); ?></button> <button type="submit" name="vstrb_save_general" value="fetch_email_payments" class="button button-secondary"><?php esc_html_e('Fetch unread messages now', 'vachr-short-term-rental-reservations'); ?></button> <button type="submit" name="vstrb_save_general" value="run_email_payment_cron" class="button button-secondary"><?php esc_html_e('Run scheduled import now', 'vachr-short-term-rental-reservations'); ?></button></p><p class="description"><?php esc_html_e('Save/replace a password first if needed. The scheduled-import button runs the same task that WordPress cron runs every 5 minutes.', 'vachr-short-term-rental-reservations'); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Last import', 'vachr-short-term-rental-reservations'); ?></th><td><?php echo $last_run !== '' ? esc_html($last_run) : esc_html__('Not run yet.', 'vachr-short-term-rental-reservations'); ?><?php if ($last_result !== '') : ?><br><span class="description"><?php echo esc_html($last_result); ?></span><?php endif; ?></td></tr>
		<tr><th scope="row"><?php esc_html_e('Recent import audit', 'vachr-short-term-rental-reservations'); ?></th><td><?php if ($recent_messages) : ?><table class="widefat striped" style="max-width:1100px"><thead><tr><th><?php esc_html_e('Processed', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Sender', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Email subject', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Reference', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Amount', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Match', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Reservation', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Result', 'vachr-short-term-rental-reservations'); ?></th></tr></thead><tbody><?php foreach ($recent_messages as $message) : $status_labels = ['matched' => __('Matched', 'vachr-short-term-rental-reservations'), 'unmatched' => __('Unmatched', 'vachr-short-term-rental-reservations'), 'ignored' => __('Ignored', 'vachr-short-term-rental-reservations')]; $status_label = $status_labels[$message['status']] ?? $message['status']; ?><tr><td><?php echo esc_html($message['processed_at']); ?></td><td><?php echo esc_html($message['sender'] ?: '—'); ?></td><td><?php echo esc_html($message['subject'] ?: '—'); ?></td><td><code><?php echo esc_html($message['parsed_reference'] ?: '—'); ?></code></td><td><?php echo esc_html($message['parsed_amount'] !== null ? $message['parsed_amount'] . ($message['parsed_currency'] ? ' ' . $message['parsed_currency'] : '') : '—'); ?></td><td><?php echo esc_html($message['match_type'] ?: '—'); ?></td><td><?php echo !empty($message['booking_id']) ? '<a href="' . esc_url(admin_url('admin.php?page=vstrb&action=edit&id=' . (int) $message['booking_id'])) . '">#' . (int) $message['booking_id'] . '</a>' : '—'; ?></td><td><?php echo esc_html($status_label . ($message['details'] ? ': ' . $message['details'] : '')); ?></td></tr><?php endforeach; ?></tbody></table><?php else : ?><span class="description"><?php esc_html_e('No email has been evaluated yet.', 'vachr-short-term-rental-reservations'); ?></span><?php endif; ?></td></tr>
		<?php
	}
}

VSTRB_Email_Payment_Import::boot();
