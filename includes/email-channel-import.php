<?php
/**
 * Booking.com / Airbnb / other platform notification email importer.
 *
 * Channel reservations arrive through iCal as anonymous "blocked" bookings, while the
 * platform also emails a confirmation to the host mailbox. This importer reads those
 * emails over IMAP (its own mailbox, or the Email Payments one), picks a per-platform
 * profile by sender, extracts the platform reservation number and the guest's (alias)
 * email address, links the message to the matching imported booking, stores the email
 * on it and sends the guest the link to the reservation page.
 *
 * Email layouts and languages differ, so reservation numbers are collected from custom
 * patterns, localized labels and platform-specific shapes (10-digit Booking.com numbers,
 * Airbnb "HM..." codes). A candidate only counts when it matches exactly one imported
 * booking's external reservation ID, which keeps false positives harmless.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_Email_Channel_Import {
	const CRON_HOOK = 'vstrb_email_channel_import_cron';
	const SCHEDULE = 'vstrb_thirty_minutes';
	const PASSWORD_OPTION = 'vstrb_email_channel_imap_password';
	const MAX_MESSAGES = 30;
	const TIME_WINDOW_BEFORE = 600; // iCal booking may appear slightly before the email is dated.
	const TIME_WINDOW_AFTER = 7200; // ...or up to two hours after it (Booking.com refreshes its feed with a delay).
	const PENDING_SECONDS = 172800; // Unmatched emails are retried for 48 hours (until the iCal import catches up).

	private static $page_result = null;
	private static $page_profile_index = 0;

	public static function boot() {
		add_filter('vstrb_settings_tabs', [__CLASS__, 'add_settings_tab']);
		add_action('vstrb_settings_save_email-reservations', [__CLASS__, 'save_settings']);
		add_action('vstrb_settings_page_email-reservations', [__CLASS__, 'render_settings']);
		add_action(self::CRON_HOOK, [__CLASS__, 'cron_import']);
	}

	public static function add_settings_tab($tabs) {
		$tabs['email-reservations'] = __('Email Reservations', 'vachr-short-term-rental-reservations');
		return $tabs;
	}

	public static function is_enabled() {
		return (bool) get_option('vstrb_email_channel_enabled', 0);
	}

	public static function schedule() {
		if (!self::is_enabled()) {
			wp_clear_scheduled_hook(self::CRON_HOOK);
			return;
		}
		VSTRB_Email_Payment_Import::ensure_schedule(self::CRON_HOOK, self::SCHEDULE);
	}

	public static function cron_import() {
		if (!self::is_enabled()) return self::result_error(__('Email reservation import is disabled.', 'vachr-short-term-rental-reservations'));
		$result = self::import_mailbox();
		update_option('vstrb_email_channel_last_run_at', current_time('mysql'));
		update_option('vstrb_email_channel_last_result', sanitize_text_field((string) ($result['message'] ?? '')));
		return $result;
	}

	/** Platform profiles. Built-in Booking.com and Airbnb profiles are used until the administrator saves their own. */
	public static function profiles() {
		$profiles = get_option('vstrb_email_channel_profiles', null);
		if (is_array($profiles)) return $profiles;
		return [
			['name' => 'Booking.com', 'sender_allowlist' => 'booking.com', 'kind' => 'booking', 'source' => 'ical_booking', 'reference_patterns' => '', 'email_patterns' => ''],
			['name' => 'Airbnb', 'sender_allowlist' => 'airbnb.com', 'kind' => 'airbnb', 'source' => 'ical_airbnb', 'reference_patterns' => '', 'email_patterns' => ''],
		];
	}

	private static function source_options() {
		return [
			'' => __('Any iCal source', 'vachr-short-term-rental-reservations'),
			'ical_booking' => 'Booking.com',
			'ical_airbnb' => 'Airbnb',
			'ical_e_chalupy' => 'e-chalupy.cz',
			'ical_megaubytovanie' => 'Megaubytovanie',
			'ical_hauzi' => 'Hauzi',
			'ical_bezrealitky' => 'BezRealitky',
		];
	}

	private static function kind_options() {
		return [
			'booking' => __('Booking.com style (10-digit number)', 'vachr-short-term-rental-reservations'),
			'airbnb' => __('Airbnb style (HM… code)', 'vachr-short-term-rental-reservations'),
			'generic' => __('Other platform (labels and custom patterns)', 'vachr-short-term-rental-reservations'),
		];
	}

	/** Most specific profile for a sender, or null. Ambiguous matches are treated as no match. */
	private static function profile_for_sender($sender, array $profiles) {
		$best = -1;
		$hits = [];
		foreach ($profiles as $index => $profile) {
			$allowlist = (string) ($profile['sender_allowlist'] ?? '');
			if (trim($allowlist) === '' || !self::sender_allowed($sender, $allowlist)) continue;
			$specificity = VSTRB_Email_Payment_Import::sender_specificity($sender, $allowlist);
			if ($specificity > $best) { $best = $specificity; $hits = [$index]; }
			elseif ($specificity === $best) $hits[] = $index;
		}
		return count($hits) === 1 ? $hits[0] : null;
	}

	/** Like the bank importer's check, but sub-domains of an allowed domain match too (e.g. mail.booking.com). */
	private static function sender_allowed($sender, $allowlist) {
		if (VSTRB_Email_Payment_Import::sender_allowed($sender, $allowlist)) return true;
		$sender = strtolower(trim((string) $sender));
		$domain = strpos($sender, '@') !== false ? substr(strrchr($sender, '@'), 1) : '';
		foreach (preg_split('/[,\r\n]+/', (string) $allowlist) as $allowed) {
			$allowed = strtolower(trim($allowed));
			if ($allowed !== '' && strpos($allowed, '@') === false && $domain !== '' && substr($domain, -strlen('.' . $allowed)) === '.' . $allowed) return true;
		}
		return false;
	}

	/** True when the importer is on and a profile covers this sender, so other importers must leave the message alone. */
	public static function claims_sender($sender) {
		return self::is_enabled() && self::profile_for_sender($sender, self::profiles()) !== null;
	}

	private static function mailbox() {
		if ((int) get_option('vstrb_email_channel_same_mailbox', 1) === 1) {
			return [
				'host' => (string) get_option('vstrb_email_payment_imap_host', ''),
				'port' => (int) get_option('vstrb_email_payment_imap_port', 993),
				'encryption' => (string) get_option('vstrb_email_payment_imap_encryption', 'ssl'),
				'folder' => (string) get_option('vstrb_email_payment_imap_folder', 'INBOX'),
				'username' => (string) get_option('vstrb_email_payment_imap_username', ''),
				'password' => (string) get_option(VSTRB_Email_Payment_Import::PASSWORD_OPTION, ''),
			];
		}
		return [
			'host' => (string) get_option('vstrb_email_channel_imap_host', ''),
			'port' => (int) get_option('vstrb_email_channel_imap_port', 993),
			'encryption' => (string) get_option('vstrb_email_channel_imap_encryption', 'ssl'),
			'folder' => (string) get_option('vstrb_email_channel_imap_folder', 'INBOX'),
			'username' => (string) get_option('vstrb_email_channel_imap_username', ''),
			'password' => (string) get_option(self::PASSWORD_OPTION, ''),
		];
	}

	private static function import_mailbox() {
		$mailbox = self::mailbox();
		if ($mailbox['host'] === '' || $mailbox['username'] === '' || $mailbox['password'] === '') {
			return self::result_error(__('Complete the IMAP host, username, and password before importing reservation emails.', 'vachr-short-term-rental-reservations'));
		}
		$profiles = self::profiles();
		$client = null;
		try {
			$client = new VSTRB_IMAP_Stream_Client($mailbox['host'], $mailbox['port'], $mailbox['encryption'], $mailbox['username'], $mailbox['password'], $mailbox['folder']);
			$result = ['type' => 'success', 'processed' => 0, 'matched' => 0, 'unmatched' => 0, 'ignored' => 0, 'message' => ''];
			foreach ($client->search_unseen(self::MAX_MESSAGES) as $uid) {
				$outcome = self::process_message($client, (int) $uid, $mailbox, $profiles);
				if ($outcome === 'matched') $result['matched']++;
				elseif ($outcome === 'unmatched') $result['unmatched']++;
				elseif ($outcome !== 'pending') $result['ignored']++;
				$result['processed']++;
				// Messages from other senders (bank emails, personal mail) stay unread for whoever owns them;
				// pending ones stay unread until the iCal import has created the reservation.
				if ($outcome !== 'error' && $outcome !== 'skip' && $outcome !== 'pending') $client->mark_seen((int) $uid);
			}
			$result['message'] = sprintf(
				/* translators: 1: scanned emails, 2: linked reservations, 3: unmatched emails, 4: ignored emails. */
				__('Reservation email import finished: %1$d scanned, %2$d linked, %3$d unmatched, %4$d ignored.', 'vachr-short-term-rental-reservations'),
				$result['processed'], $result['matched'], $result['unmatched'], $result['ignored']
			);
			return $result;
		} catch (Throwable $exception) {
			return self::result_error(sprintf(__('Mailbox connection failed: %s', 'vachr-short-term-rental-reservations'), $exception->getMessage()));
		} finally {
			if ($client) $client->close();
		}
	}

	private static function process_message($client, $uid, array $mailbox, array $profiles) {
		$email = VSTRB_Email_Payment_Import::parse_raw_email($client->fetch_message($uid));
		if (!$email) return 'error';
		$sender = VSTRB_Email_Payment_Import::email_from_value($email['from']);
		$subject = $email['subject'];
		$index = self::profile_for_sender($sender, $profiles);
		if ($index === null) return 'skip';
		$overview = (object) ['date' => $email['date'], 'message_id' => $email['message_id']];
		$message_id = trim((string) $email['message_id']);
		$key = hash('sha256', 'channel|' . $mailbox['host'] . ':' . (int) $mailbox['port'] . '/' . $mailbox['folder'] . '|' . ($message_id !== '' ? $message_id : $uid . '|' . $sender . '|' . $subject));
		if (VSTRB_Email_Payment_Import::message_exists($key)) return 'ignored';
		return self::handle($email, $profiles[$index], $key, $uid, $overview, $sender, $subject);
	}

	/** Returns 'matched', 'unmatched' or 'ignored', logging the result in the shared email audit table. */
	private static function handle(array $email, array $profile, $key, $uid, $overview, $sender, $subject) {
		$log = static function($reference, $booking_id, $status, $details) use ($key, $uid, $overview, $sender, $subject, $profile) {
			VSTRB_Email_Payment_Import::log_message($key, $uid, $overview, $sender, $subject, $reference, null, '', 'channel', $booking_id, $status, trim(($profile['name'] ?? '') . ': ' . $details, ': '));
		};
		$text = $subject . "\n" . $email['body'];
		$candidates = self::extract_reservation_numbers($text, $profile);
		$source = (string) ($profile['source'] ?? '');
		$booking = $candidates ? self::find_imported_booking($candidates, $source) : null;
		$matched_by = '';
		$reference = $booking ? (string) $booking['external_booking_id'] : '';
		if (!$booking) {
			// Many iCal feeds (Booking.com) carry no reservation number: fall back to the stay dates and the apartment name.
			$dates = self::extract_dates($text);
			$booking = $dates ? self::find_imported_booking_by_dates($dates, $source, $text) : null;
			if ($booking) {
				$matched_by = __('Matched by stay dates.', 'vachr-short-term-rental-reservations');
				$reference = $booking['date_from'] . ' → ' . $booking['date_to'];
			} elseif ($dates && $candidates) {
				// The email may name only the arrival date: accept it only together with a reservation number.
				$booking = self::find_imported_booking_by_dates($dates, $source, $text, true);
				if ($booking) {
					$matched_by = __('Matched by arrival date.', 'vachr-short-term-rental-reservations');
					$reference = $booking['date_from'];
				}
			}
			// The email may carry only the reservation number and status, and the iCal event neither: the only link left is time.
			// A new (not cancelled) reservation matches the one iCal booking without a number that appeared around the email's date.
			$sent = strtotime((string) $email['date']);
			if (!$booking && $candidates && $sent && (int) get_option('vstrb_email_channel_time_match', 0) === 1 && !preg_match('~cancel|zruš|storn|annul|stornier~iu', $text)) {
				$booking = self::find_imported_booking_by_time($sent, $source);
				if ($booking) {
					$matched_by = __('Matched by time of the email and the iCal import.', 'vachr-short-term-rental-reservations');
					$reference = $candidates[0];
				}
			}
		}
		if (!$booking) {
			if (!$candidates && !$dates) {
				$log('', null, 'ignored', __('No reservation number or stay dates found in the email.', 'vachr-short-term-rental-reservations'));
				return 'ignored';
			}
			// iCal is synced less often than emails arrive, so the reservation may simply not be imported yet: retry for a while.
			$sent = strtotime((string) $email['date']);
			if ($sent && (time() - $sent) < self::PENDING_SECONDS) return 'pending';
			$log($candidates[0] ?? '', null, 'unmatched', __('No single imported reservation matches the number or the stay dates.', 'vachr-short-term-rental-reservations'));
			return 'unmatched';
		}
		$booking_id = (int) $booking['id'];
		$guest_email = self::extract_guest_email($text, $profile);

		$details = [];
		if ($matched_by !== '' && $candidates && trim((string) $booking['external_booking_id']) === '') {
			global $wpdb;
			$t = VSTRB_DB::tables();
			$wpdb->update($t['bookings'], ['external_booking_id' => $candidates[0]], ['id' => $booking_id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$details[] = sprintf(__('Reservation number %s saved.', 'vachr-short-term-rental-reservations'), $candidates[0]);
		}
		$has_email = trim((string) $booking['customer_email']) !== '';
		if (!$has_email && $guest_email !== '') {
			global $wpdb;
			$t = VSTRB_DB::tables();
			$wpdb->update($t['bookings'], ['customer_email' => $guest_email], ['id' => $booking_id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$has_email = true;
			$details[] = __('Guest email saved.', 'vachr-short-term-rental-reservations');
		} elseif (!$has_email) {
			$details[] = __('No guest email found in the message.', 'vachr-short-term-rental-reservations');
		}
		if ($has_email && (int) get_option('vstrb_email_channel_send_link', 1) === 1 && self::send_portal_link($booking_id)) {
			$details[] = __('Reservation page link sent to the guest.', 'vachr-short-term-rental-reservations');
		}
		$log($reference, $booking_id, 'matched', trim($matched_by . ' ' . implode(' ', $details)));
		return 'matched';
	}

	/** Candidate platform reservation numbers, most trustworthy first. */
	public static function extract_reservation_numbers($text, array $profile = []) {
		$text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
		$kind = (string) ($profile['kind'] ?? 'generic');
		$found = [];
		foreach (self::pattern_lines($profile['reference_patterns'] ?? '') as $pattern) {
			$matches = [];
			if (@preg_match($pattern, $text, $matches) === 1) {
				$value = trim((string) ($matches['reference'] ?? ($matches[1] ?? '')));
				if ($value !== '') $found[] = strtoupper(preg_replace('/\s+/', '', $value));
			}
		}
		$labels = 'booking\s*(?:number|no\.?|id)|reservation\s*(?:number|no\.?|id)|confirmation\s*(?:number|code)|itinerary\s*(?:number|code)'
			. '|číslo\s+(?:rezervace|potvrzení)|kód\s+potvrzení|buchungsnummer|reservierungsnummer|bestätigungscode|bestätigungsnummer'
			. '|numéro\s+de\s+(?:réservation|confirmation)|code\s+de\s+confirmation|número\s+de\s+(?:reserva|confirmación)|código\s+de\s+(?:confirmación|confirmação)|número\s+da\s+reserva'
			. '|numero\s+di\s+prenotazione|codice\s+di\s+conferma|reserveringsnummer|boekingsnummer|bevestigingscode'
			. '|numer\s+(?:rezerwacji|potwierdzenia)|kod\s+potwierdzenia|bokningsnummer|bekräftelsekod|bestillingsnummer|varausnumero|номер\s+(?:бронирования|подтверждения)|код\s+подтверждения|予約番号|确认码|預訂編號|预订号';
		if (preg_match_all('~(?:' . $labels . ')\s*[:#=\-–]?\s*(?<ref>[A-Z0-9][A-Z0-9\-]{5,19})~iu', $text, $matches)) {
			foreach ($matches['ref'] as $ref) $found[] = strtoupper($ref);
		}
		if ($kind !== 'booking') {
			if (preg_match_all('~reservations?/(?:details/)?(?<ref>HM[A-Z0-9]{6,})~i', $text, $matches)) {
				foreach ($matches['ref'] as $ref) $found[] = strtoupper($ref);
			}
			if ($kind === 'airbnb' && preg_match_all('~\b(?<ref>HM[A-Z0-9]{8,10})\b~', $text, $matches)) {
				foreach ($matches['ref'] as $ref) $found[] = $ref;
			}
		}
		if ($kind === 'booking' || $kind === 'generic') {
			if (preg_match_all('~(?<![\d.,])(?<ref>\d{9,11})(?![\d.,])~', $text, $matches)) {
				foreach ($matches['ref'] as $ref) $found[] = $ref;
			}
		}
		return array_slice(array_values(array_unique($found)), 0, 20);
	}

	private static function lower($value) {
		return function_exists('mb_strtolower') ? mb_strtolower((string) $value, 'UTF-8') : strtolower((string) $value);
	}

	/** Month names (several languages, nominative and genitive forms) mapped to month numbers. */
	private static function month_map() {
		static $map = null;
		if ($map !== null) return $map;
		$names = [
			1 => 'january jan januar janvier enero gennaio januari leden ledna stycznia styczeń',
			2 => 'february feb februar février fevrier febrero febbraio februari únor února unor unora lutego luty',
			3 => 'march mar märz maerz mars marzo maart březen března brezen brezna marca marzec',
			4 => 'april apr avril abril aprile duben dubna kwietnia kwiecień',
			5 => 'may mai mayo maggio mei květen května kveten kvetna maja',
			6 => 'june jun juni juin junio giugno červen června cerven cervna czerwca czerwiec',
			7 => 'july jul juli juillet julio luglio červenec července cervenec cervence lipca lipiec',
			8 => 'august aug août aout agosto augustus srpen srpna sierpnia sierpień',
			9 => 'september sep sept septembre septiembre settembre září zari września wrzesień',
			10 => 'october oct oktober octobre octubre ottobre říjen října rijen rijna października październik',
			11 => 'november nov novembre noviembre listopad listopadu listopada',
			12 => 'december dec dezember décembre decembre diciembre dicembre prosinec prosince grudnia grudzień',
		];
		$map = [];
		foreach ($names as $month => $words) foreach (explode(' ', $words) as $word) $map[$word] = $month;
		return $map;
	}

	/** Every calendar date written in the text (ISO, numeric d.m.Y / m/d/Y, "11 October 2026", "October 11, 2026"), as Y-m-d. */
	public static function extract_dates($text) {
		$text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
		$months = self::month_map();
		$dates = [];
		$add = static function($y, $m, $d) use (&$dates) {
			$y = (int) $y; $m = (int) $m; $d = (int) $d;
			if ($y >= 2000 && $y <= 2100 && checkdate($m, $d, $y)) $dates[sprintf('%04d-%02d-%02d', $y, $m, $d)] = true;
		};
		if (preg_match_all('~(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)~', $text, $m, PREG_SET_ORDER)) {
			foreach ($m as $x) $add($x[1], $x[2], $x[3]);
		}
		// Ambiguous numeric dates: accept both day-first and month-first readings; only real stays will match later.
		if (preg_match_all('~(?<!\d)(\d{1,2})\s*[./]\s*(\d{1,2})\s*[./]\s*(\d{4})(?!\d)~', $text, $m, PREG_SET_ORDER)) {
			foreach ($m as $x) { $add($x[3], $x[2], $x[1]); $add($x[3], $x[1], $x[2]); }
		}
		if (preg_match_all('~(?<!\d)(\d{1,2})\.?\s+(\p{L}{3,})\.?,?\s+(\d{4})(?!\d)~u', $text, $m, PREG_SET_ORDER)) {
			foreach ($m as $x) { $mon = $months[self::lower($x[2])] ?? 0; if ($mon) $add($x[3], $mon, $x[1]); }
		}
		if (preg_match_all('~(\p{L}{3,})\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(\d{4})(?!\d)~u', $text, $m, PREG_SET_ORDER)) {
			foreach ($m as $x) { $mon = $months[self::lower($x[1])] ?? 0; if ($mon) $add($x[3], $mon, $x[2]); }
		}
		return array_keys($dates);
	}

	/**
	 * Imported reservation whose arrival and departure are both dates in the email. When several share those
	 * dates, the apartment name (title or external alias) found in the email decides; otherwise no match.
	 */
	private static function find_imported_booking_by_dates(array $dates, $source, $text, $arrival_only = false) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$placeholders = implode(',', array_fill(0, count($dates), '%s'));
		$source_sql = $source !== '' ? 'source = %s' : 'source LIKE %s';
		// Arrival-only mode is for emails that mention just the check-in date (no departure).
		$to_sql = $arrival_only ? '' : " AND date_to IN ({$placeholders})";
		$params = array_merge([$source !== '' ? $source : 'ical\_%'], $dates, $arrival_only ? [] : $dates);
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT id, unit_id, date_from, date_to, external_booking_id, customer_email FROM {$t['bookings']} WHERE {$source_sql} AND status <> 'cancelled' AND date_from < date_to AND date_from IN ({$placeholders}){$to_sql}", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			...$params
		), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (!$rows) return null;
		if (count($rows) === 1) return $rows[0];
		$text = self::lower(html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8'));
		$named = array_values(array_filter($rows, static function($row) use ($text) {
			$names = [(string) get_the_title((int) $row['unit_id'])];
			foreach (preg_split('/\r\n|\r|\n/', (string) get_post_meta((int) $row['unit_id'], '_vstrb_public_lookup_names', true)) as $alias) $names[] = $alias;
			foreach ($names as $name) {
				$name = self::lower(trim($name));
				if ($name !== '' && strpos($text, $name) !== false) return true;
			}
			return false;
		}));
		return count($named) === 1 ? $named[0] : null;
	}

	/** The only imported reservation without a number whose iCal import happened shortly after the email was sent; ambiguous means no match. */
	private static function find_imported_booking_by_time($sent, $source) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$source_sql = $source !== '' ? 'source = %s' : 'source LIKE %s';
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT id, unit_id, date_from, date_to, external_booking_id, customer_email FROM {$t['bookings']} WHERE {$source_sql} AND status = 'blocked' AND date_from < date_to AND (external_booking_id IS NULL OR external_booking_id = '') AND UNIX_TIMESTAMP(created_at) BETWEEN %d AND %d LIMIT 2", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$source !== '' ? $source : 'ical\_%', (int) $sent - self::TIME_WINDOW_BEFORE, (int) $sent + self::TIME_WINDOW_AFTER
		), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return count($rows) === 1 ? $rows[0] : null;
	}

	/** Guest address: custom patterns first, then the first address that is not the platform's own (relay aliases count as guest addresses). */
	public static function extract_guest_email($text, array $profile = []) {
		$text = html_entity_decode(wp_strip_all_tags((string) $text), ENT_QUOTES, 'UTF-8');
		foreach (self::pattern_lines($profile['email_patterns'] ?? '') as $pattern) {
			$matches = [];
			if (@preg_match($pattern, $text, $matches) === 1) {
				$value = sanitize_email(trim((string) ($matches['email'] ?? ($matches[1] ?? ''))));
				if ($value !== '' && is_email($value)) return strtolower($value);
			}
		}
		if (!preg_match_all('~[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}~i', $text, $matches)) return '';
		$own_domains = [];
		foreach (preg_split('/[,\r\n]+/', (string) ($profile['sender_allowlist'] ?? '')) as $allowed) {
			$allowed = strtolower(trim($allowed));
			if ($allowed !== '') $own_domains[] = strpos($allowed, '@') !== false ? substr(strrchr($allowed, '@'), 1) : $allowed;
		}
		$fallback = '';
		foreach ($matches[0] as $address) {
			$address = strtolower(sanitize_email($address));
			if ($address === '' || !is_email($address)) continue;
			$domain = substr(strrchr($address, '@'), 1);
			if (preg_match('~(^|\.)guest\.[a-z0-9\-]+\.[a-z]+$|^m\.airbnb\.com$~', $domain)) return $address;
			foreach ($own_domains as $own) {
				if ($domain === $own || substr($domain, -strlen('.' . $own)) === '.' . $own) continue 2;
			}
			if ($fallback === '') $fallback = $address;
		}
		return $fallback;
	}

	private static function pattern_lines($patterns) {
		$out = [];
		foreach (preg_split('/\r\n|\r|\n/', (string) $patterns) as $pattern) {
			$pattern = trim($pattern);
			if ($pattern !== '' && @preg_match($pattern, '') !== false) $out[] = $pattern;
		}
		return $out;
	}

	private static function find_imported_booking(array $candidates, $source = '') {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$placeholders = implode(',', array_fill(0, count($candidates), '%s'));
		$source_sql = $source !== '' ? 'source = %s' : 'source LIKE %s';
		$rows = $wpdb->get_results($wpdb->prepare(
			"SELECT id, external_booking_id, customer_email FROM {$t['bookings']} WHERE {$source_sql} AND status <> 'cancelled' AND external_booking_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			...array_merge([$source !== '' ? $source : 'ical\_%'], $candidates)
		), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (!$rows) return null;
		// Prefer the most trustworthy candidate; give up when it is ambiguous.
		foreach ($candidates as $candidate) {
			$hits = array_values(array_filter($rows, static function($row) use ($candidate) {
				return strcasecmp((string) $row['external_booking_id'], $candidate) === 0;
			}));
			if (count($hits) === 1) return $hits[0];
		}
		return null;
	}

	/** Sends the guest the reservation page link once per booking. */
	private static function send_portal_link($booking_id) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$already = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$t['booking_meta']} WHERE booking_id=%d AND meta_key='channel_portal_link_sent' LIMIT 1", (int) $booking_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ($already) return false;
		$booking = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t['bookings']} WHERE id=%d", (int) $booking_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (!$booking) return false;
		$url = VSTRB_Guest_Portal::url_for_booking($booking);
		if ($url === '' || !is_email((string) $booking->customer_email)) return false;
		$switched_locale = VSTRB_Emails::switch_to_booking_locale($booking);
		$unit_title = get_the_title((int) $booking->unit_id);
		/* translators: %s: apartment title */
		$subject = sprintf(__('Your reservation: %s', 'vachr-short-term-rental-reservations'), $unit_title);
		$message = __('Hello,', 'vachr-short-term-rental-reservations') . "\n\n";
		/* translators: 1: apartment title, 2: arrival date, 3: departure date */
		$message .= sprintf(__('Thank you for booking %1$s (%2$s to %3$s).', 'vachr-short-term-rental-reservations'), $unit_title, $booking->date_from, $booking->date_to) . "\n\n";
		$message .= __('Please complete the guest registration and find your arrival information on your reservation page:', 'vachr-short-term-rental-reservations') . "\n" . $url . "\n\n";
		$message .= __('Thank you!', 'vachr-short-term-rental-reservations');
		$sent = wp_mail((string) $booking->customer_email, $subject, $message);
		VSTRB_Emails::restore_booking_locale($switched_locale);
		if (!$sent) return false;
		$wpdb->insert($t['booking_meta'], ['booking_id' => (int) $booking_id, 'meta_key' => 'channel_portal_link_sent', 'meta_value' => current_time('mysql')]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return true;
	}

	private static function result_error($message) {
		return ['type' => 'error', 'processed' => 0, 'matched' => 0, 'unmatched' => 0, 'ignored' => 0, 'message' => $message];
	}

	private static function sanitize_senders($value) {
		$clean = [];
		foreach (preg_split('/[,\r\n]+/', (string) $value) as $sender) {
			$sender = strtolower(trim(sanitize_text_field($sender)));
			if ($sender !== '' && preg_match('/^[a-z0-9._%+\-]*@?[a-z0-9.\-]+\.[a-z]{2,}$/', $sender)) $clean[] = $sender;
		}
		return implode("\n", array_unique($clean));
	}

	private static function sanitize_patterns($value) {
		$clean = [];
		foreach (preg_split('/\r\n|\r|\n/', (string) $value) as $pattern) {
			$pattern = trim($pattern);
			if ($pattern !== '' && strlen($pattern) <= 500 && @preg_match($pattern, '') !== false) $clean[] = $pattern;
		}
		return implode("\n", $clean);
	}

	private static function sanitize_profiles($raw_profiles) {
		if (!is_array($raw_profiles)) return [];
		$profiles = [];
		foreach (array_slice($raw_profiles, 0, 20) as $raw) {
			if (!is_array($raw) || !empty($raw['delete'])) continue;
			$senders = self::sanitize_senders($raw['sender_allowlist'] ?? '');
			if ($senders === '') continue; // A profile without a sender could never match.
			$kind = sanitize_key($raw['kind'] ?? 'generic');
			$source = sanitize_key($raw['source'] ?? '');
			$name = sanitize_text_field((string) ($raw['name'] ?? ''));
			$profiles[] = [
				'name' => $name !== '' ? $name : sprintf(__('Platform %d', 'vachr-short-term-rental-reservations'), count($profiles) + 1),
				'sender_allowlist' => $senders,
				'kind' => array_key_exists($kind, self::kind_options()) ? $kind : 'generic',
				'source' => array_key_exists($source, self::source_options()) ? $source : '',
				'reference_patterns' => self::sanitize_patterns($raw['reference_patterns'] ?? ''),
				'email_patterns' => self::sanitize_patterns($raw['email_patterns'] ?? ''),
			];
		}
		return $profiles;
	}

	public static function save_settings() {
		if (!current_user_can('manage_options')) return;
		update_option('vstrb_email_channel_enabled', isset($_POST['vstrb_email_channel_enabled']) ? 1 : 0);
		update_option('vstrb_email_channel_send_link', isset($_POST['vstrb_email_channel_send_link']) ? 1 : 0);
		update_option('vstrb_email_channel_time_match', isset($_POST['vstrb_email_channel_time_match']) ? 1 : 0);
		update_option('vstrb_email_channel_same_mailbox', isset($_POST['vstrb_email_channel_same_mailbox']) ? 1 : 0);

		$host = preg_replace('/[^a-z0-9.:-]/', '', strtolower(trim(sanitize_text_field(wp_unslash($_POST['vstrb_email_channel_imap_host'] ?? '')))));
		$port = absint($_POST['vstrb_email_channel_imap_port'] ?? 993);
		$encryption = sanitize_key(wp_unslash($_POST['vstrb_email_channel_imap_encryption'] ?? 'ssl'));
		$folder = trim(sanitize_text_field(wp_unslash($_POST['vstrb_email_channel_imap_folder'] ?? 'INBOX')));
		update_option('vstrb_email_channel_imap_host', $host);
		update_option('vstrb_email_channel_imap_port', ($port >= 1 && $port <= 65535) ? $port : 993);
		update_option('vstrb_email_channel_imap_encryption', in_array($encryption, ['ssl', 'tls', 'none'], true) ? $encryption : 'ssl');
		update_option('vstrb_email_channel_imap_folder', $folder !== '' ? str_replace(['{', '}'], '', $folder) : 'INBOX');
		update_option('vstrb_email_channel_imap_username', trim(sanitize_text_field(wp_unslash($_POST['vstrb_email_channel_imap_username'] ?? ''))));
		$password = (string) wp_unslash($_POST['vstrb_email_channel_imap_password'] ?? '');
		if ($password !== '') update_option(self::PASSWORD_OPTION, $password, false);

		update_option('vstrb_email_channel_profiles', self::sanitize_profiles(wp_unslash($_POST['vstrb_email_channel_profiles'] ?? [])));
		self::schedule();

		$action = sanitize_key(wp_unslash($_POST['vstrb_save_general'] ?? ''));
		if ($action === 'run_channel_import') {
			self::$page_result = self::cron_import();
		} elseif ($action === 'test_channel_parser') {
			$profiles = self::profiles();
			self::$page_profile_index = absint($_POST['vstrb_email_channel_test_profile'] ?? 0);
			$profile = $profiles[self::$page_profile_index] ?? null;
			$sample = (string) wp_unslash($_POST['vstrb_email_channel_sample'] ?? '');
			if (!$profile) {
				self::$page_result = ['type' => 'error', 'message' => __('Add a platform profile before testing the parser.', 'vachr-short-term-rental-reservations')];
			} else {
				$numbers = self::extract_reservation_numbers($sample, $profile);
				$dates = self::extract_dates($sample);
				$guest = self::extract_guest_email($sample, $profile);
				$none = __('none', 'vachr-short-term-rental-reservations');
				self::$page_result = [
					'type' => ($numbers || $dates) ? 'success' : 'error',
					'message' => ($numbers || $dates)
						? sprintf(__('Reservation number candidates: %1$s. Dates found: %2$s. Guest email: %3$s.', 'vachr-short-term-rental-reservations'), $numbers ? implode(', ', $numbers) : $none, $dates ? implode(', ', $dates) : $none, $guest !== '' ? $guest : $none)
						: __('No reservation number or dates were found in the sample. Add a custom pattern to the profile.', 'vachr-short-term-rental-reservations'),
				];
			}
		}
	}

	private static function render_profile_fieldset($profile, $index) {
		$name = 'vstrb_email_channel_profiles[' . $index . ']';
		?>
		<fieldset style="max-width:820px;margin:0 0 12px;padding:12px;border:1px solid #dcdcde;background:#fff">
			<p style="margin-top:0"><label><strong><?php esc_html_e('Platform name', 'vachr-short-term-rental-reservations'); ?></strong><br><input type="text" name="<?php echo esc_attr($name); ?>[name]" value="<?php echo esc_attr((string) ($profile['name'] ?? '')); ?>" class="regular-text" placeholder="Booking.com"></label></p>
			<p><label><strong><?php esc_html_e('Sender domains / addresses', 'vachr-short-term-rental-reservations'); ?></strong><br><textarea name="<?php echo esc_attr($name); ?>[sender_allowlist]" rows="2" class="regular-text" placeholder="booking.com"><?php echo esc_textarea((string) ($profile['sender_allowlist'] ?? '')); ?></textarea></label><br><span class="description"><?php esc_html_e('One per line; sub-domains of a domain are included. Messages from these senders are handled by this profile.', 'vachr-short-term-rental-reservations'); ?></span></p>
			<p><label><?php esc_html_e('Reservation number style', 'vachr-short-term-rental-reservations'); ?> <select name="<?php echo esc_attr($name); ?>[kind]"><?php foreach (self::kind_options() as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($profile['kind'] ?? 'generic'), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label>
			&nbsp; <label><?php esc_html_e('Match iCal reservations from', 'vachr-short-term-rental-reservations'); ?> <select name="<?php echo esc_attr($name); ?>[source]"><?php foreach (self::source_options() as $value => $label) : ?><option value="<?php echo esc_attr($value); ?>" <?php selected((string) ($profile['source'] ?? ''), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?></select></label></p>
			<p><label><?php esc_html_e('Custom reservation number patterns (optional)', 'vachr-short-term-rental-reservations'); ?><br><textarea name="<?php echo esc_attr($name); ?>[reference_patterns]" rows="2" class="large-text code" placeholder="~Booking\s+ID:\s*(?&lt;reference&gt;\d+)~i"><?php echo esc_textarea((string) ($profile['reference_patterns'] ?? '')); ?></textarea></label></p>
			<p><label><?php esc_html_e('Custom guest email patterns (optional)', 'vachr-short-term-rental-reservations'); ?><br><textarea name="<?php echo esc_attr($name); ?>[email_patterns]" rows="2" class="large-text code" placeholder="~Guest email:\s*(?&lt;email&gt;\S+@\S+)~i"><?php echo esc_textarea((string) ($profile['email_patterns'] ?? '')); ?></textarea></label></p>
			<p style="margin-bottom:0"><label><input type="checkbox" name="<?php echo esc_attr($name); ?>[delete]" value="1"> <?php esc_html_e('Delete this profile', 'vachr-short-term-rental-reservations'); ?></label></p>
		</fieldset>
		<?php
	}

	public static function render_settings() {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$profiles = self::profiles();
		$same_mailbox = (int) get_option('vstrb_email_channel_same_mailbox', 1) === 1;
		$last_run = (string) get_option('vstrb_email_channel_last_run_at', '');
		$last_result = (string) get_option('vstrb_email_channel_last_result', '');
		$messages = $wpdb->get_results("SELECT sender, subject, booking_id, parsed_reference, status, details, processed_at FROM {$t['email_payment_messages']} WHERE match_type='channel' ORDER BY id DESC LIMIT 50", ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$status_labels = ['matched' => __('Matched', 'vachr-short-term-rental-reservations'), 'unmatched' => __('Unmatched', 'vachr-short-term-rental-reservations'), 'ignored' => __('Ignored', 'vachr-short-term-rental-reservations')];
		if (self::$page_result) {
			echo '<tr><td colspan="2"><div class="notice notice-' . esc_attr(self::$page_result['type'] === 'success' ? 'success' : 'error') . ' inline"><p>' . esc_html(self::$page_result['message']) . '</p></div></td></tr>';
		}
		?>
		<tr><td colspan="2"><p class="description"><?php esc_html_e('Reads confirmation emails from Booking.com, Airbnb and other platforms in any language, finds the reservation number (or, when the iCal feed has none, the stay dates) and the guest email, links them to the reservation imported via iCal and sends the guest the reservation page link. Each platform has its own profile. Raw email bodies are never saved.', 'vachr-short-term-rental-reservations'); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Enable import', 'vachr-short-term-rental-reservations'); ?></th><td><label><input type="checkbox" name="vstrb_email_channel_enabled" value="1" <?php checked(self::is_enabled()); ?>> <?php esc_html_e('Import automatically every 30 minutes via WordPress cron.', 'vachr-short-term-rental-reservations'); ?></label></td></tr>
		<tr><th scope="row"><?php esc_html_e('Mailbox', 'vachr-short-term-rental-reservations'); ?></th><td>
			<p><label><input type="checkbox" name="vstrb_email_channel_same_mailbox" value="1" <?php checked($same_mailbox); ?>> <?php esc_html_e('Use the mailbox configured in Email Payments.', 'vachr-short-term-rental-reservations'); ?></label></p>
			<div style="<?php echo $same_mailbox ? 'opacity:.6' : ''; ?>">
				<p class="description"><?php esc_html_e('Untick to use a separate IMAP account for reservation emails. Only messages from the platform senders below are processed; everything else stays unread.', 'vachr-short-term-rental-reservations'); ?></p>
				<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap"><input type="text" name="vstrb_email_channel_imap_host" value="<?php echo esc_attr((string) get_option('vstrb_email_channel_imap_host', '')); ?>" placeholder="imap.example.com" class="regular-text"><input type="number" name="vstrb_email_channel_imap_port" value="<?php echo (int) get_option('vstrb_email_channel_imap_port', 993); ?>" min="1" max="65535" style="width:90px"><select name="vstrb_email_channel_imap_encryption"><?php $enc = (string) get_option('vstrb_email_channel_imap_encryption', 'ssl'); ?><option value="ssl" <?php selected($enc, 'ssl'); ?>>SSL</option><option value="tls" <?php selected($enc, 'tls'); ?>>TLS</option><option value="none" <?php selected($enc, 'none'); ?>><?php esc_html_e('None', 'vachr-short-term-rental-reservations'); ?></option></select></div>
				<p><label><?php esc_html_e('Folder', 'vachr-short-term-rental-reservations'); ?><br><input type="text" name="vstrb_email_channel_imap_folder" value="<?php echo esc_attr((string) get_option('vstrb_email_channel_imap_folder', 'INBOX')); ?>" class="regular-text" placeholder="INBOX"></label></p>
				<p><label><?php esc_html_e('Username', 'vachr-short-term-rental-reservations'); ?><br><input type="text" name="vstrb_email_channel_imap_username" value="<?php echo esc_attr((string) get_option('vstrb_email_channel_imap_username', '')); ?>" class="regular-text" autocomplete="username"></label></p>
				<p><label><?php esc_html_e('Password / app password', 'vachr-short-term-rental-reservations'); ?><br><input type="password" name="vstrb_email_channel_imap_password" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr(get_option(self::PASSWORD_OPTION, '') !== '' ? __('Stored — enter only to replace', 'vachr-short-term-rental-reservations') : ''); ?>"></label></p>
			</div>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e('Platform profiles', 'vachr-short-term-rental-reservations'); ?></th><td>
			<p class="description"><?php esc_html_e('One profile per platform. The sender selects the profile. Built-in multilingual patterns always run; custom patterns are tried first. A pattern needs a named capture such as (?<reference>…) or (?<email>…).', 'vachr-short-term-rental-reservations'); ?></p>
			<?php foreach ($profiles as $index => $profile) self::render_profile_fieldset($profile, $index); ?>
			<h4 style="margin:14px 0 6px"><?php esc_html_e('Add another platform', 'vachr-short-term-rental-reservations'); ?></h4>
			<?php self::render_profile_fieldset(['name' => '', 'sender_allowlist' => '', 'kind' => 'generic', 'source' => '', 'reference_patterns' => '', 'email_patterns' => ''], count($profiles)); ?>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e('Match by time', 'vachr-short-term-rental-reservations'); ?></th><td><label><input type="checkbox" name="vstrb_email_channel_time_match" value="1" <?php checked((int) get_option('vstrb_email_channel_time_match', 0), 1); ?>> <?php esc_html_e('Link emails without dates to the single new iCal reservation without a number imported within 2 hours of the email.', 'vachr-short-term-rental-reservations'); ?></label><p class="description"><?php esc_html_e('Experimental. Use only when the platform email has just the reservation number and status. Ambiguous cases are never linked, but an unrelated new block could be matched by mistake; check the audit below.', 'vachr-short-term-rental-reservations'); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Guest link', 'vachr-short-term-rental-reservations'); ?></th><td><label><input type="checkbox" name="vstrb_email_channel_send_link" value="1" <?php checked((int) get_option('vstrb_email_channel_send_link', 1), 1); ?>> <?php esc_html_e('Email the guest the reservation page link (once per reservation).', 'vachr-short-term-rental-reservations'); ?></label><p class="description"><?php esc_html_e('Booking.com and Airbnb usually provide a relay address that forwards to the guest.', 'vachr-short-term-rental-reservations'); ?></p></td></tr>
		<tr><th scope="row"><?php esc_html_e('Test parser', 'vachr-short-term-rental-reservations'); ?></th><td>
			<label><?php esc_html_e('Profile', 'vachr-short-term-rental-reservations'); ?> <select name="vstrb_email_channel_test_profile"><?php foreach ($profiles as $index => $profile) : ?><option value="<?php echo esc_attr((string) $index); ?>" <?php selected(self::$page_profile_index, $index); ?>><?php echo esc_html((string) ($profile['name'] ?? '')); ?></option><?php endforeach; ?></select></label><br>
			<textarea name="vstrb_email_channel_sample" rows="4" class="large-text" placeholder="Booking number: 1234567890&#10;Guest: abc123@guest.booking.com"></textarea>
			<p><button type="submit" name="vstrb_save_general" value="test_channel_parser" class="button"><?php esc_html_e('Save and test selected profile', 'vachr-short-term-rental-reservations'); ?></button> <button type="submit" name="vstrb_save_general" value="run_channel_import" class="button button-secondary"><?php esc_html_e('Save and fetch unread messages now', 'vachr-short-term-rental-reservations'); ?></button></p>
		</td></tr>
		<tr><th scope="row"><?php esc_html_e('Last import', 'vachr-short-term-rental-reservations'); ?></th><td><?php echo $last_run !== '' ? esc_html($last_run) : esc_html__('Not run yet.', 'vachr-short-term-rental-reservations'); ?><?php if ($last_result !== '') : ?><br><span class="description"><?php echo esc_html($last_result); ?></span><?php endif; ?></td></tr>
		<tr><th scope="row"><?php esc_html_e('Recent import audit', 'vachr-short-term-rental-reservations'); ?></th><td><?php if ($messages) : ?><table class="widefat striped" style="max-width:1100px"><thead><tr><th><?php esc_html_e('Processed', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Sender', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Email subject', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Reservation number', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Reservation', 'vachr-short-term-rental-reservations'); ?></th><th><?php esc_html_e('Result', 'vachr-short-term-rental-reservations'); ?></th></tr></thead><tbody><?php foreach ($messages as $message) : ?><tr><td><?php echo esc_html($message['processed_at']); ?></td><td><?php echo esc_html($message['sender'] ?: '—'); ?></td><td><?php echo esc_html($message['subject'] ?: '—'); ?></td><td><code><?php echo esc_html($message['parsed_reference'] ?: '—'); ?></code></td><td><?php echo !empty($message['booking_id']) ? '<a href="' . esc_url(admin_url('admin.php?page=vstrb&action=edit&id=' . (int) $message['booking_id'])) . '">#' . (int) $message['booking_id'] . '</a>' : '—'; ?></td><td><?php echo esc_html(($status_labels[$message['status']] ?? $message['status']) . ($message['details'] ? ': ' . $message['details'] : '')); ?></td></tr><?php endforeach; ?></tbody></table><?php else : ?><span class="description"><?php esc_html_e('No reservation email has been processed yet.', 'vachr-short-term-rental-reservations'); ?></span><?php endif; ?></td></tr>
		<?php
	}
}

VSTRB_Email_Channel_Import::boot();
