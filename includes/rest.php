<?php
/**
 * REST API endpoints.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */

if (!defined('ABSPATH')) exit;

class VSTRB_REST extends VSTRB_Booking_Service {

	private static function application_response(VSTRB_Application_Result $result) {
		return new WP_REST_Response($result->get_data(), $result->get_status());
	}

	/** Build permissions from server-side checks, never from JSON parameters. */
	private static function booking_actor($public_booking_verified = false) {
		$permissions = $public_booking_verified ? ['bookings.create'] : [];
		if (current_user_can(VSTRB_Admin::CAP_MANAGE_BOOKINGS)) {
			$permissions = ['bookings.create', 'bookings.override_min_stay', 'bookings.confirm'];
		}
		return new VSTRB_Actor_Context('wp:' . get_current_user_id(), $permissions);
	}

	// This class uses custom plugin tables and explicit SQL for pricing/performance logic.
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, PluginCheck.Security.DirectDB.UnescapedDBParameter
	/**
	 * Prevent browsers, CDNs, reverse proxies, and WordPress page-cache plugins
	 * from reusing API data that can change between requests.
	 *
	 * @param WP_REST_Response|WP_HTTP_Response|WP_Error $response REST response.
	 * @param WP_REST_Server                             $server   REST server.
	 * @param WP_REST_Request                            $request  REST request.
	 * @return WP_REST_Response|WP_HTTP_Response|WP_Error
	 */
	public static function disable_cache_for_api_response($response, $server, $request) {
		if (!($request instanceof WP_REST_Request) || strpos((string) $request->get_route(), '/vstrb/v1/') !== 0) {
			return $response;
		}

		if ($response instanceof WP_REST_Response || $response instanceof WP_HTTP_Response) {
			$response->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
			$response->header('Pragma', 'no-cache');
			$response->header('Expires', '0');
		}

		return $response;
	}

	private static function load_textdomain_for_locale($locale) {
		// REST requests may pass a language slug such as "cs", while bundled
		// catalogs use full locale filenames such as "cs_CZ".
		parent::load_plugin_mo_for_locale($locale);
	}

	private static function request_json_array($req) {
		$data = $req->get_json_params();
		return is_array($data) ? $data : [];
	}

	private static function guest_registration_log($message, array $context = []) {
		$line = '[VSTRB guest-register] ' . (string) $message;
		if ($context) {
			$line .= ' ' . wp_json_encode($context);
		}
		vstrb_log_error($line);
	}

	private static function xml_node_to_array($node) {
		$out = [];
		foreach ($node->attributes() as $key => $value) {
			$out[(string) $key] = (string) $value;
		}
		$text = trim((string) $node);
		if ($text !== '' && count($node->children()) === 0) {
			$out['_text'] = $text;
			$out['value'] = $text;
		}
		foreach ($node->children() as $key => $child) {
			$value = self::xml_node_to_array($child);
			if ($value === []) {
				$value = trim((string) $child);
			}
			if (isset($out[$key])) {
				if (!is_array($out[$key]) || !array_key_exists(0, $out[$key])) {
					$out[$key] = [$out[$key]];
				}
				$out[$key][] = $value;
			} else {
				$out[$key] = $value;
			}
		}
		return $out;
	}

	private static function bank_notify_payload($req) {
		$data = self::request_json_array($req);
		if (!$data) {
			$data = $req->get_body_params();
			$data = is_array($data) ? $data : [];
		}

		if (!$data) {
			$body = trim((string) $req->get_body());
			if ($body !== '' && strpos($body, '<') === 0 && function_exists('simplexml_load_string')) {
				$xml = @simplexml_load_string($body);
				if ($xml) {
					$data = [(string) $xml->getName() => self::xml_node_to_array($xml)];
				}
			}
		}

		if (!$data) {
			$data = [];
		}

		$query = $req->get_query_params();
		if (is_array($query)) {
			$data['_query'] = $query;
		}
		return $data;
	}

	private static function bank_payload_flatten($value, $prefix = '') {
		$out = [];
		if (!is_array($value)) {
			return $out;
		}
		foreach ($value as $key => $item) {
			$key = is_int($key) ? (string) $key : (string) $key;
			$path = ($prefix === '') ? $key : $prefix . '.' . $key;
			if (is_array($item)) {
				if (isset($item['_text']) && is_scalar($item['_text'])) {
					$out[$path] = (string) $item['_text'];
				}
				$out += self::bank_payload_flatten($item, $path);
			} elseif (is_scalar($item) || $item === null) {
				$out[$path] = (string) $item;
			}
		}
		return $out;
	}

	private static function bank_payload_find_first($flat, $aliases) {
		$flat = is_array($flat) ? $flat : [];
		$aliases = array_map('strtolower', (array) $aliases);
		foreach ($flat as $path => $value) {
			$value = trim((string) $value);
			if ($value === '') {
				continue;
			}
			$normalized_path = strtolower(str_replace(['-', '_'], '', (string) $path));
			$parts = explode('.', $normalized_path);
			$last = end($parts);
			foreach ($aliases as $alias) {
				$normalized_alias = str_replace(['-', '_', '.'], '', $alias);
				if ($last === $normalized_alias || $normalized_path === $normalized_alias) {
					return $value;
				}
			}
		}
		return '';
	}

	private static function normalize_bank_notify_data($data, $req = null) {
		$flat = self::bank_payload_flatten(is_array($data) ? $data : []);
		$token = self::bank_payload_find_first($flat, [
			'token', 'webhook_token', 'webhookToken', 'secret', 'shared_secret', 'sharedSecret', 'api_key', 'apiKey',
		]);
		if ($token === '' && $req) {
			$token = self::sanitize_scalar_text($req->get_header('x-vstrb-token') ?: $req->get_header('x-webhook-token') ?: $req->get_header('authorization'));
			if (stripos($token, 'bearer ') === 0) {
				$token = trim(substr($token, 7));
			}
		}

		$reference = self::bank_payload_find_first($flat, [
			'reference', 'payment_reference', 'paymentReference', 'provider_reference', 'providerReference',
			'variable_symbol', 'variableSymbol', 'vs', 'variabilni_symbol', 'variabilniSymbol', 'ks', 'ss',
			'bank_reference', 'bankReference', 'remittance_information', 'remittanceInformation',
			'ustrd', 'message', 'note', 'comment', 'user_identification', 'userIdentification',
		]);
		if ($reference === '') $reference = self::bank_payload_find_first($flat, ['transaction_id', 'transactionId', 'end_to_end_id', 'endToEndId']);
		$invoice_number = self::bank_payload_find_first($flat, [
			'invoice_number', 'invoiceNumber', 'invoice_no', 'invoiceNo', 'invoice', 'bill_number', 'billNumber',
		]);
		$booking_id = (int) self::bank_payload_find_first($flat, [
			'booking_id', 'bookingId', 'reservation_id', 'reservationId', 'order_id', 'orderId',
		]);
		$amount = self::bank_payload_find_first($flat, [
			'amount', 'amount_value', 'amountValue', 'value', 'transaction_amount', 'transactionAmount',
			'amt', 'instdamt', 'txamt', 'castka', 'objem', 'sum',
		]);
		$currency = self::bank_payload_find_first($flat, [
			'currency', 'currency_code', 'currencyCode', 'ccy', 'mena',
		]);

		return [
			'token' => self::sanitize_scalar_text($token),
			'booking_id' => $booking_id,
			'invoice_number' => self::sanitize_scalar_text($invoice_number),
			'reference' => self::sanitize_scalar_text($reference),
			'amount' => self::parse_decimal_input($amount, null),
			'currency' => self::sanitize_currency_code($currency ?: 'EUR'),
			'event_id' => self::sanitize_scalar_text(self::bank_payload_find_first($flat, ['transaction_id', 'transactionId', 'bank_transaction_id', 'event_id', 'eventId', 'end_to_end_id', 'endToEndId'])),
			'raw_format' => self::sanitize_scalar_text(self::bank_payload_find_first($flat, ['format', 'source', 'provider', 'bank'])),
		];
	}

	private static function get_request_referer_url($req) {
		$ref = self::sanitize_scalar_text($req->get_header('referer') ?? '');
		if ($ref !== '' && wp_http_validate_url($ref)) {
			return $ref;
		}
		return home_url('/');
	}

	private static function stripe_signature_is_valid($payload, $header, $secret) {
		$payload = (string) $payload;
		$header = (string) $header;
		$secret = (string) $secret;
		if ($payload === '' || $header === '' || $secret === '') {
			return false;
		}

		$parts = [];
		foreach (explode(',', $header) as $item) {
			$pair = array_map('trim', explode('=', $item, 2));
			if (count($pair) !== 2) {
				continue;
			}
			$parts[$pair[0]][] = $pair[1];
		}
		$timestamp = isset($parts['t'][0]) ? (int) $parts['t'][0] : 0;
		$signatures = $parts['v1'] ?? [];
		if ($timestamp <= 0 || empty($signatures)) {
			return false;
		}
		if (abs(time() - $timestamp) > 300) {
			return false;
		}
		$signed_payload = $timestamp . '.' . $payload;
		$expected = hash_hmac('sha256', $signed_payload, $secret);
		foreach ($signatures as $sig) {
			if (hash_equals($expected, (string) $sig)) {
				return true;
			}
		}
		return false;
	}

	/** Attempt an off-session Stripe payment using a card the guest explicitly authorized for future use. */

	private static function services_cache_version() {
		$v = wp_cache_get('vstrb_v_services', 'vstrb_services');
		if (false === $v) {
			$v = 1;
			wp_cache_set('vstrb_v_services', $v, 'vstrb_services', 3600);
		}
		return (int) $v;
	}

	public static function serve_raw_ical_export($served, $result, $request, $server) {
		if (!($result instanceof WP_REST_Response) || !($request instanceof WP_REST_Request)) {
			return $served;
		}

		$route = (string) $request->get_route();
		if (strpos($route, '/vstrb/v1/ical/export') !== 0) {
			return $served;
		}

		$headers = $result->get_headers();
		$content_type = isset($headers['Content-Type']) ? strtolower((string) $headers['Content-Type']) : '';
		if (strpos($content_type, 'text/calendar') === false) {
			return $served;
		}

		$data = $result->get_data();
		if (!is_string($data)) {
			return $served;
		}

		status_header((int) $result->get_status());
		foreach ($headers as $name => $value) {
			$server->send_header($name, $value);
		}

		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw ICS payload required.
		return true;
	}

	public static function register() {
		register_rest_route('vstrb/v1', '/calendar', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'calendar'],
			'permission_callback' => '__return_true',
			'args' => [
				'unit_id' => ['required'=>true],
				'month' => ['required'=>true], // YYYY-MM
				'months' => ['required'=>false, 'default'=>1],
				'discount_code' => ['required'=>false, 'default'=>''],
				'guests' => ['required'=>false, 'default'=>1],
				'child_ages' => ['required'=>false, 'default'=>''],
			]
		]);

		register_rest_route('vstrb/v1', '/availability', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'availability'],
			'permission_callback' => '__return_true',
			'args' => [
				'unit_id' => ['required' => true],
				'days' => ['required' => false, 'default' => 180],
			],
		]);

		register_rest_route('vstrb/v1', '/services', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'services'],
			'permission_callback' => '__return_true',
			'args' => [
				'unit_id' => ['required'=>true],
				'currency' => ['required'=>false, 'default'=>'EUR'],
				'locale' => ['required'=>false],
			]
		]);

		register_rest_route('vstrb/v1', '/quote', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'quote'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/search', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'search'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/book', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'book'],
			// Public booking allowed, but still requires basic validation.
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/booking-form', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'booking_form'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/payment/stripe/webhook', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'stripe_webhook'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/payment/mollie/webhook', [
			'methods' => ['GET', 'POST'],
			'callback' => [__CLASS__, 'mollie_webhook'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/payment/paypal/webhook', [
			'methods' => ['GET', 'POST'],
			'callback' => [__CLASS__, 'paypal_webhook'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/payment/mark-paid', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'mark_paid'],
			'permission_callback' => function() {
				return current_user_can(VSTRB_Admin::CAP_MANAGE_BOOKINGS);
			},
		]);

		register_rest_route('vstrb/v1', '/payment/bank-notify', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'bank_notify'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/ical/export', [
			'methods' => 'GET',
			'callback' => ['VSTRB_iCal', 'export'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/ical/export.ics', [
			'methods' => 'GET',
			'callback' => ['VSTRB_iCal', 'export'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/ical/export/(?P<unit_id>\d+)/(?P<token>[a-zA-Z0-9]+)\.ics', [
			'methods' => 'GET',
			'callback' => ['VSTRB_iCal', 'export'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/ical/export/direct/(?P<unit_id>\d+)/(?P<token>[a-zA-Z0-9]+)\.ics', [
			'methods' => 'GET',
			'callback' => ['VSTRB_iCal', 'export'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/contact-fields', [
			'methods' => 'GET',
			'callback' => [__CLASS__, 'contact_fields'],
			'permission_callback' => '__return_true',
			'args' => [
				'locale' => ['required'=>false],
			]
		]);

		register_rest_route('vstrb/v1', '/guest-register', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'guest_register'],
			'permission_callback' => '__return_true',
		]);

		register_rest_route('vstrb/v1', '/guest-register/(?P<id>\d+)/photo', [
			'methods' => 'POST',
			'callback' => [__CLASS__, 'guest_register_photo'],
			'permission_callback' => '__return_true',
			'args' => ['id' => ['required' => true]],
		]);
	}

	public static function booking_form($req) {
		$attributes = $req->get_param('attributes');
		if (!is_array($attributes)) {
			return new WP_REST_Response(['error' => 'invalid_attributes'], 400);
		}

		return new WP_REST_Response([
			'html' => VSTRB_Shortcodes::render_deferred_booking_form($attributes),
		]);
	}

	public static function calendar($req) {
		return self::application_response(VSTRB_Booking_Service::get_calendar($req->get_params()));
	}

	public static function availability($req) {
		return self::application_response(VSTRB_Booking_Service::get_availability($req->get_param('unit_id'), $req->get_param('days')));
	}

	/** Compatibility entry point for page metadata and existing integrations. */
	public static function public_availability_data($unit_id, $days = 180) {
		$result = VSTRB_Booking_Service::get_availability($unit_id, $days);
		return $result->is_success() ? $result->get_data() : [];
	}

	public static function services($req) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$unit_id = (int)$req->get_param('unit_id');
		if (!VSTRB_DB::unit_exists($unit_id)) return new WP_REST_Response(['error'=>'unit_not_found'], 404);

		$currency = self::sanitize_currency_code($req->get_param('currency') ?? 'EUR');
		
		// Fetch all services enabled for this unit (any currency)
		$cache_v = self::services_cache_version();
		$cache_key = 'vstrb_services_' . $cache_v . '_' . md5($unit_id . $currency);
		$raw_items = wp_cache_get($cache_key, 'vstrb_services');

		if (false === $raw_items) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$raw_items = $wpdb->get_results($wpdb->prepare(
				"SELECT s.id, s.name, s.code, 
					   s.pricing_type as global_pricing_type,
					   s.price as global_price,
					   s.description,
					   us.price_override,
					   us.pricing_type as override_pricing_type,
					   us.is_optional,
					   us.currency
				FROM {$t['services']} s
				INNER JOIN {$t['unit_services']} us ON us.service_id=s.id
				WHERE us.unit_id=%d AND s.is_active=1
				ORDER BY s.sort_order ASC, s.name ASC, (us.currency = %s) DESC, (us.currency = 'EUR') DESC",
				$unit_id, $currency
			), ARRAY_A);
			wp_cache_set($cache_key, $raw_items, 'vstrb_services', 3600);
		}
		$req_locale = self::sanitize_scalar_text($req->get_param('locale') ?? '');
		$svc_switched = false;
		if ($req_locale && $req_locale !== substr(get_locale(), 0, 2)) {
			$resolved_locale = self::resolve_locale($req_locale);
			$svc_switched = switch_to_locale($resolved_locale);
			if ($svc_switched) {
				self::load_textdomain_for_locale($resolved_locale);
			}
		}
		$items = [];
		$seen = [];
		$service_ids = [];
		foreach ($raw_items as $row) {
			$sid = (int) $row['id'];
			if (!isset($seen[$sid])) {
				$seen[$sid] = true;
				$service_ids[] = $sid;
			}
		}

		$service_price_map = [];
		$service_meta_map = [];
		if (!empty($service_ids)) {
			$ids_placeholders = implode(', ', array_fill(0, count($service_ids), '%d'));
			$bulk_cache_key = 'vstrb_services_bulk_' . $cache_v . '_' . md5(implode(',', $service_ids) . '|' . $currency . '|' . $req_locale);
			$bulk_cache = wp_cache_get($bulk_cache_key, 'vstrb_services');
			if (is_array($bulk_cache) && isset($bulk_cache['prices'], $bulk_cache['meta'])) {
				$service_price_map = $bulk_cache['prices'];
				$service_meta_map = $bulk_cache['meta'];
			} else {
				$price_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT service_id, meta_value
						 FROM {$t['service_meta']}
						 WHERE meta_key=%s AND service_id IN ({$ids_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						...array_merge(array('price_' . $currency), $service_ids)
					),
					ARRAY_A
				);
				foreach ($price_rows as $price_row) {
					$service_price_map[(int) $price_row['service_id']] = $price_row['meta_value'];
				}

				$meta_rows_all = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT service_id, meta_key, meta_value, locale
						 FROM {$t['service_meta']}
						 WHERE service_id IN ({$ids_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						...$service_ids
					),
					ARRAY_A
				);
				foreach ($meta_rows_all as $meta_row) {
					$sid = (int) $meta_row['service_id'];
					if (!isset($service_meta_map[$sid])) {
						$service_meta_map[$sid] = [];
					}
					$service_meta_map[$sid][] = $meta_row;
				}

				wp_cache_set(
					$bulk_cache_key,
					[
						'prices' => $service_price_map,
						'meta' => $service_meta_map,
					],
					'vstrb_services',
					3600
				);
			}
		}
		$seen = [];

		foreach ($raw_items as $row) {
			$sid = $row['id'];
			if (isset($seen[$sid])) continue;
			$seen[$sid] = true;

				$item = [
					'id' => (int) $row['id'],
					'name' => VSTRB_Text_Utils::sanitize_plain_text($row['name']),
					'code' => self::sanitize_scalar_text($row['code']),
					'description' => VSTRB_Text_Utils::sanitize_plain_text($row['description'] ?? '', true),
					'pricing_type' => self::sanitize_scalar_text($row['override_pricing_type'] ?: $row['global_pricing_type']),
					'is_optional' => (int) $row['is_optional'],
				];

			$meta_rows = $service_meta_map[(int) $item['id']] ?? [];

			// Determine price: unit_override (for this curr) > explicit meta(price_CUR) > auto FX from base > global_price
			// Since our query orders by matching currency first, we can check if this row IS the matching currency.
			if ($row['currency'] === $currency && !is_null($row['price_override'])) {
				$item['price'] = (float)$row['price_override'];
			} else {
				$meta_price = $service_price_map[(int) $row['id']] ?? null;
				if (is_null($meta_price)) {
					$meta_price = self::service_price_from_meta_rows($meta_rows, $currency, $row['global_price']);
				}
				$item['price'] = !is_null($meta_price) ? (float)$meta_price : (float)$row['global_price'];
			}

			$meta = [];
			$translated_name_local = null;
			$translated_name_global = null;
			$translated_desc_local = null;
			$translated_desc_global = null;
			foreach ($meta_rows as $mr) {
				$meta_key_raw = (string) ($mr['meta_key'] ?? '');
				$meta_key = strtolower(trim($meta_key_raw));
				$meta_value = (string) ($mr['meta_value'] ?? '');
				$meta_locale = (string) ($mr['locale'] ?? '');

				if ($meta_key === 'tax_percent_of_stay' && $meta_locale === '') {
					$item['percent'] = max(0.0, (float) str_replace(',', '.', $meta_value));
					continue;
				}
				if (strpos($meta_key, 'price_') === 0) continue;

				if (in_array($meta_key, ['label', 'name'], true)) {
					if (self::locale_matches($meta_locale, $req_locale) && $translated_name_local === null) {
						$translated_name_local = $meta_value;
					} elseif (self::normalize_locale_code($meta_locale) === '' && $translated_name_global === null) {
						$translated_name_global = $meta_value;
					}
					continue;
				}

				if (in_array($meta_key, ['description', 'desc'], true)) {
					if (self::locale_matches($meta_locale, $req_locale) && $translated_desc_local === null) {
						$translated_desc_local = $meta_value;
					} elseif (self::normalize_locale_code($meta_locale) === '' && $translated_desc_global === null) {
						$translated_desc_global = $meta_value;
					}
					continue;
				}

				$meta[] = [
					'key' => VSTRB_Text_Utils::sanitize_plain_text($meta_key_raw),
					'value' => VSTRB_Text_Utils::sanitize_plain_text($meta_value),
					'locale' => $meta_locale
				];
			}
			if ($translated_name_local !== null) {
					$item['name'] = VSTRB_Text_Utils::sanitize_plain_text($translated_name_local);
				} elseif ($translated_name_global !== null) {
					$item['name'] = VSTRB_Text_Utils::sanitize_plain_text($translated_name_global);
				} else {
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- service name is user-defined data stored in DB, not a static string literal
				$item['name'] = VSTRB_Text_Utils::sanitize_plain_text(__($row['name'], 'vachr-short-term-rental-reservations'));
				}
			if ($translated_desc_local !== null) {
				$item['description'] = VSTRB_Text_Utils::sanitize_plain_text($translated_desc_local, true);
			} elseif ($translated_desc_global !== null) {
				$item['description'] = VSTRB_Text_Utils::sanitize_plain_text($translated_desc_global, true);
			} elseif (!empty($row['description'])) {
					// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText -- service description is user-defined data stored in DB, not a static string literal
				$item['description'] = VSTRB_Text_Utils::sanitize_plain_text(__($row['description'], 'vachr-short-term-rental-reservations'), true);
			}
			if (($item['pricing_type'] ?? '') === 'percent_stay' && empty($item['percent'])) $item['percent'] = $item['price'];
			$item['meta_data'] = $meta;
			$items[] = $item;
		}

		if ($svc_switched) {
			restore_current_locale();
			self::load_textdomain_for_locale(function_exists('determine_locale') ? determine_locale() : get_locale());
		}
		return new WP_REST_Response(['services' => $items], 200);
	}

	public static function contact_fields($req) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$locale = self::sanitize_scalar_text($req->get_param('locale') ?? '');
		$unit_id = (int)$req->get_param('unit_id');

		if ($unit_id > 0) {
			$sql = $wpdb->prepare(
				"SELECT f.id, f.field_key, f.field_type, f.is_required
				 FROM {$t['contact_fields']} f
				 INNER JOIN {$t['unit_contact_fields']} uf ON uf.field_id = f.id
				 WHERE f.is_active=1 AND uf.unit_id=%d 
				 ORDER BY f.sort_order ASC",
				$unit_id
			);
		} else {
			$sql = "SELECT id, field_key, field_type, is_required FROM {$t['contact_fields']} WHERE is_active=1 ORDER BY sort_order ASC";
		}
		
		$cache_key = 'vstrb_contact_fields_' . md5($sql . '|' . (string) get_option('vstrb_contact_fields_cache_version', '0'));
		$fields = wp_cache_get($cache_key, 'vstrb_contact_fields');

		if (false === $fields) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$fields = $wpdb->get_results($sql, ARRAY_A);
			wp_cache_set($cache_key, $fields, 'vstrb_contact_fields', 3600);
		}
		
		$res = [];
		$field_ids = array_values(array_unique(array_map('intval', array_column($fields, 'id'))));
		$label_locale_map = [];
		$label_global_map = [];
		if (!empty($field_ids)) {
			$field_ids_placeholders = implode(', ', array_fill(0, count($field_ids), '%d'));
			$labels_cache_key = 'vstrb_cf_labels_' . md5(implode(',', $field_ids) . '|' . $locale);
			$labels_cache = wp_cache_get($labels_cache_key, 'vstrb_contact_fields');
			if (is_array($labels_cache) && isset($labels_cache['locale'], $labels_cache['global'])) {
				$label_locale_map = $labels_cache['locale'];
				$label_global_map = $labels_cache['global'];
			} else {
				if ($locale !== '') {
					$label_locale_rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT field_id, meta_value
							 FROM {$t['contact_field_meta']}
							 WHERE meta_key='label' AND locale=%s AND field_id IN ({$field_ids_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
							...array_merge(array($locale), $field_ids)
						),
						ARRAY_A
					);
					foreach ($label_locale_rows as $lr) {
						$label_locale_map[(int) $lr['field_id']] = $lr['meta_value'];
					}
				}

				$label_global_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT field_id, meta_value
						 FROM {$t['contact_field_meta']}
						 WHERE meta_key='label' AND (locale IS NULL OR locale = '') AND field_id IN ({$field_ids_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
						...$field_ids
					),
					ARRAY_A
				);
				foreach ($label_global_rows as $lr) {
					$fid = (int) $lr['field_id'];
					if (!isset($label_locale_map[$fid])) {
						$label_global_map[$fid] = $lr['meta_value'];
					}
				}

				wp_cache_set(
					$labels_cache_key,
					[
						'locale' => $label_locale_map,
						'global' => $label_global_map,
					],
					'vstrb_contact_fields',
					3600
				);
			}
		}

		foreach ($fields as $f) {
			$fid = (int) $f['id'];
			$label = $label_locale_map[$fid] ?? ($label_global_map[$fid] ?? '');
			if (!$label) {
				$label = $f['field_key'];
			}

				$res[] = [
					'key' => self::sanitize_scalar_text($f['field_key']),
					'label' => sanitize_textarea_field($label),
					'type' => (($f['field_type'] ?? 'text') === 'checkbox') ? 'checkbox' : 'text',
					'required' => !empty($f['is_required']),
				];
			}

		return new WP_REST_Response(['fields' => $res], 200);
	}

	private static function append_discount_code_to_quote(&$discount_total, &$discount_lines, &$discount_breakdown, $discount_result) {
		if (empty($discount_result['valid'])) {
			return;
		}
		if (!is_array($discount_lines)) {
			$discount_lines = [];
		}
		if (!is_array($discount_breakdown)) {
			$discount_breakdown = [];
		}
		$discount_amount = (float) ($discount_result['amount'] ?? 0);
		$discount_total += $discount_amount;
		if ($discount_amount > 0) {
			$discount_lines[] = [
				'label' => sprintf(__('Discount code (%s)', 'vachr-short-term-rental-reservations'), (string) ($discount_result['code'] ?? '')),
				'amount' => $discount_amount,
			];
			if (($discount_breakdown['kind'] ?? 'none') === 'none') {
				$discount_breakdown['kind'] = 'percent';
			}
		}
	}

	public static function quote($req) {
		return self::application_response(VSTRB_Booking_Service::calculate_quote(self::request_json_array($req), self::booking_actor()));
	}

	public static function search($req) {
		return self::application_response(VSTRB_Booking_Service::search_available_units(self::request_json_array($req), self::booking_actor()));
	}

	public static function book($req) {
		$data = self::request_json_array($req);
		$unit_id = (int) ($data['unit_id'] ?? 0);
		if (!VSTRB_DB::unit_exists($unit_id)) {
			return new WP_REST_Response(['error' => 'unit_not_found'], 404);
		}
		$honeypot = self::sanitize_scalar_text($data['hp'] ?? '');
		if (!empty($honeypot)) {
			return new WP_REST_Response(['error' => 'robot_detected'], 400);
		}
		if (!current_user_can(VSTRB_Admin::CAP_MANAGE_BOOKINGS) && !VSTRB_Shortcodes::verify_captcha(
			trim(self::sanitize_scalar_text($data['captcha_token'] ?? '')),
			trim(self::sanitize_scalar_text($data['captcha'] ?? ''))
		)) {
			return new WP_REST_Response(['error' => 'captcha_invalid'], 400);
		}

		// Verify form-specific configuration here; it is not part of the booking API.
		$consents = isset($data['shortcode_consents']) && is_array($data['shortcode_consents']) ? $data['shortcode_consents'] : [];
		if ($consents) {
			$config = array_map(static function ($consent) {
				return [
					'key' => sanitize_key($consent['key'] ?? ''),
					'label' => sanitize_textarea_field($consent['label'] ?? ''),
					'required' => !empty($consent['required']),
				];
			}, $consents);
			$signature = self::sanitize_scalar_text($data['shortcode_consent_signature'] ?? '');
			if (!wp_verify_nonce($signature, 'vstrb_shortcode_consent_' . md5(wp_json_encode($config)))) {
				return new WP_REST_Response(['error' => 'invalid_consent_configuration'], 400);
			}
		}
		$available_payment_methods = [];
		if (array_key_exists('available_payment_methods', $data)) {
			$allowed_payment_methods = ['card_stripe', 'card_mollie', 'card_paypal', 'bank_transfer', 'cash'];
			$submitted_methods = is_array($data['available_payment_methods']) ? $data['available_payment_methods'] : [];
			foreach ($submitted_methods as $method) {
				if (!is_scalar($method) || !in_array(sanitize_key((string) $method), $allowed_payment_methods, true)) {
					return new WP_REST_Response(['error' => 'invalid_payment_methods'], 400);
				}
				$available_payment_methods[] = sanitize_key((string) $method);
			}
			$available_payment_methods = array_values(array_unique($available_payment_methods));
			$methods_signature = self::sanitize_scalar_text($data['available_payment_methods_signature'] ?? '');
			$expected_methods_signature = hash_hmac('sha256', wp_json_encode($available_payment_methods), wp_salt('auth'));
			if (!preg_match('/^[a-f0-9]{64}$/', $methods_signature) || !hash_equals($expected_methods_signature, $methods_signature)) {
				return new WP_REST_Response(['error' => 'invalid_payment_methods'], 400);
			}
			$choice = self::parse_booking_payment_choice($data['payment_method'] ?? '');
			$selected_method = $choice['method'] === 'card' ? 'card_' . $choice['provider'] : $choice['method'];
			if ($available_payment_methods && !in_array($selected_method, $available_payment_methods, true)) {
				return new WP_REST_Response(['error' => 'invalid_payment_method'], 400);
			}
			if (!$available_payment_methods && $choice['method'] !== 'manual') {
				return new WP_REST_Response(['error' => 'invalid_payment_method'], 400);
			}
		}
		$booking_options = [
			'return_url' => self::get_request_referer_url($req),
			'form_consents' => $consents,
		];
		if (array_key_exists('available_payment_methods', $data)) $booking_options['available_payment_methods'] = $available_payment_methods;
		return self::application_response(VSTRB_Booking_Service::create_booking($data, self::booking_actor(true), $booking_options));
	}

	public static function stripe_webhook($req) {
		$payload = (string) $req->get_body();
		$secret = (string) get_option('vstrb_payment_stripe_webhook_secret', '');
		if ($secret === '') return new WP_REST_Response(['error' => 'webhook_secret_missing'], 400);
		if (!self::stripe_signature_is_valid($payload, self::sanitize_scalar_text($req->get_header('stripe-signature')), $secret)) return new WP_REST_Response(['error' => 'invalid_signature'], 400);
		$event = json_decode($payload, true);
		if (!is_array($event) || empty($event['type'])) return new WP_REST_Response(['error' => 'invalid_payload'], 400);
		$type = self::sanitize_scalar_text($event['type']);
		$object = $event['data']['object'] ?? null;
		if (!is_array($object)) return new WP_REST_Response(['error' => 'invalid_event_object'], 400);
		if ($type === 'refund.updated') return self::application_response(VSTRB_Payment_Service::process_stripe_refund_event($object));
		if (!in_array($type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded', 'payment_intent.succeeded'], true)) return new WP_REST_Response(['ok' => true, 'ignored' => true], 200);
		$is_checkout = $type !== 'payment_intent.succeeded';
		if (($is_checkout && ($object['payment_status'] ?? '') !== 'paid') || (!$is_checkout && ($object['status'] ?? '') !== 'succeeded')) return new WP_REST_Response(['ok' => true, 'ignored' => true], 200);
		$metadata = is_array($object['metadata'] ?? null) ? $object['metadata'] : [];
		$intent = self::sanitize_scalar_text($is_checkout ? ($object['payment_intent'] ?? '') : ($object['id'] ?? ''));
		$session = $is_checkout ? self::sanitize_scalar_text($object['id'] ?? '') : self::sanitize_scalar_text($object['payment_details']['order_reference'] ?? '');
		$saved = [];
		if ($is_checkout && $intent !== '') $intent_details = self::stripe_payment_intent_details($intent);
		else $intent_details = $object;
		$saved['stripe_customer_id'] = self::sanitize_scalar_text(is_array($object['customer'] ?? null) ? ($object['customer']['id'] ?? '') : ($object['customer'] ?? ''));
		$saved['stripe_payment_method_id'] = self::sanitize_scalar_text(is_array($intent_details['payment_method'] ?? null) ? ($intent_details['payment_method']['id'] ?? '') : ($intent_details['payment_method'] ?? ''));
		$minor = $is_checkout ? ($object['amount_total'] ?? null) : ($object['amount_received'] ?? null);
		$result = VSTRB_Payment_Service::process_payment_event([
			'provider' => 'stripe', 'booking_id' => (int) ($metadata['booking_id'] ?? 0),
			'invoice_number' => $metadata['invoice_number'] ?? '', 'event_id' => $event['id'] ?? '',
			'reference' => $intent ?: $session, 'gateway_session_id' => $session,
			'amount' => is_numeric($minor) ? VSTRB_Stripe_Amounts::from_minor_units($minor, $object['currency'] ?? '') : null, 'currency' => strtoupper(self::sanitize_scalar_text($object['currency'] ?? '')),
			'status' => 'paid', 'gateway_details' => self::stripe_payment_gateway_details($object), 'saved_method' => $saved,
		], new VSTRB_Actor_Context('webhook:stripe', ['payments.events']));
		return self::application_response($result);
	}

	public static function mollie_webhook($req) {
		if (strtoupper((string) $req->get_method()) !== 'POST') return new WP_REST_Response(['ok' => true, 'endpoint' => 'mollie_webhook', 'message' => 'Mollie webhook endpoint is registered. Use POST requests for payment updates.'], 200);
		$data = $req->get_body_params();
		if (!is_array($data) || empty($data['id'])) $data = self::request_json_array($req);
		$refund_payload = null;
		if (($data['resource'] ?? '') === 'refund' || strpos(self::sanitize_scalar_text($data['id'] ?? ''), 're_') === 0) {
			$refund_payload = $data;
		}
		if (($data['resource'] ?? '') === 'event') {
			if (($data['type'] ?? '') === 'hook.ping') return new WP_REST_Response(['ok' => true, 'event' => 'hook.ping', 'ignored' => true], 200);
			$entity = is_array($data['_embedded']['entity'] ?? null) ? $data['_embedded']['entity'] : [];
			$entity_id = self::sanitize_scalar_text($data['entityId'] ?? ($entity['id'] ?? ''));
			if (($entity['resource'] ?? '') === 'refund' || strpos($entity_id, 're_') === 0) {
				$refund_payload = $entity ?: ['id' => $entity_id];
			}
		}
		if (is_array($refund_payload)) return VSTRB_Cancellation_Refunds::process_mollie_refund_webhook($refund_payload);
		$payment_id = self::sanitize_scalar_text($data['id'] ?? '');
		if (($data['resource'] ?? '') === 'event') {
			$payment_id = self::sanitize_scalar_text($data['entityId'] ?? ($data['_embedded']['entity']['id'] ?? ''));
			if (strpos($payment_id, 'tr_') !== 0) return new WP_REST_Response(['ok' => true, 'ignored' => true], 200);
		}
		if ($payment_id === '') return new WP_REST_Response(['error' => 'missing_payment_id'], 400);
		// Never trust an incoming Mollie status: retrieve the resource using the site's API key.
		$payment = self::mollie_api_request('GET', 'payments/' . rawurlencode($payment_id));
		if (!empty($payment['error'])) return new WP_REST_Response(['error' => $payment['error']], 502);
		$metadata = is_array($payment['metadata'] ?? null) ? $payment['metadata'] : [];
		$status = self::sanitize_scalar_text($payment['status'] ?? '');
		$states = ['paid' => 'paid', 'failed' => 'failed', 'expired' => 'failed', 'canceled' => 'cancelled', 'cancelled' => 'cancelled'];
		if (!isset($states[$status])) return new WP_REST_Response(['ok' => true, 'ignored' => true, 'status' => $status], 200);
		$result = VSTRB_Payment_Service::process_payment_event([
			'provider' => 'mollie', 'booking_id' => (int) ($metadata['booking_id'] ?? 0), 'invoice_number' => $metadata['invoice_number'] ?? '',
			'reference' => $payment_id, 'gateway_session_id' => $payment_id, 'status' => $states[$status], 'stage' => $metadata['payment_stage'] ?? '',
			'amount' => $payment['amount']['value'] ?? null, 'currency' => $payment['amount']['currency'] ?? '', 'gateway_details' => self::mollie_payment_gateway_details($payment),
			'saved_method' => ['mollie_customer_id' => $payment['customerId'] ?? ''],
		], new VSTRB_Actor_Context('webhook:mollie', ['payments.events']));
		if (!$result->is_success()) return self::application_response($result);
		return new WP_REST_Response(array_merge($result->get_data(), ['status' => $status]), 200);
	}

	public static function paypal_webhook($req) {
		if (strtoupper((string) $req->get_method()) !== 'POST') return new WP_REST_Response(['ok' => true, 'endpoint' => 'paypal_webhook', 'message' => 'PayPal webhook endpoint is registered. Use POST requests for payment updates.'], 200);
		if (!VSTRB_PayPal::is_configured()) return new WP_REST_Response(['error' => 'paypal_not_configured'], 400);
		$event = json_decode((string) $req->get_body(), true);
		if (!is_array($event) || empty($event['event_type'])) return new WP_REST_Response(['error' => 'invalid_payload'], 400);
		// The payload is only a pointer: VSTRB_Payment_Service re-reads the order/refund from PayPal with the site's credentials.
		return self::application_response(VSTRB_Payment_Service::process_paypal_webhook($event));
	}

	public static function mark_paid($req) {
		$data = self::request_json_array($req);
		$id = (int) ($data['booking_id'] ?? 0);
		if ($id <= 0) $id = self::booking_id_by_invoice_number($data['invoice_number'] ?? '');
		$actor = new VSTRB_Actor_Context('wp:' . get_current_user_id(), current_user_can(VSTRB_Admin::CAP_MANAGE_BOOKINGS) ? ['payments.record'] : []);
		$payment = array_intersect_key($data, array_fill_keys(['amount', 'currency', 'provider', 'method', 'reference', 'idempotency_key'], true));
		return self::application_response(VSTRB_Payment_Service::record_payment($id, $payment, $actor));
	}

	/** Create or reuse a short-lived checkout link for the current amount due. */
	public static function create_balance_payment_link($booking_id) {
		$result = VSTRB_Payment_Service::create_payment_link($booking_id, new VSTRB_Actor_Context('system:payment-reminder', ['payments.link']));
		return $result->is_success() ? $result->get_data()['url'] : '';
	}

	/** Try an opted-in automatic balance charge once, on the final guest reminder day. */
	public static function process_balance_due_payments() {
		return VSTRB_Payment_Service::process_due_payments(new VSTRB_Actor_Context('system:payment-collection', ['payments.collect']));
	}

	public static function bank_notify($req) {
		$data = self::normalize_bank_notify_data(self::bank_notify_payload($req), $req);
		$expected = (string) get_option('vstrb_payment_bank_webhook_token', '');
		if ($expected === '' || !hash_equals($expected, $data['token'])) return new WP_REST_Response(['error' => 'unauthorized'], 401);
		if ($data['event_id'] === '') return new WP_REST_Response(['error' => 'missing_payment_identity'], 400);
		$result = VSTRB_Payment_Service::process_payment_event([
			'provider' => 'bank_transfer', 'booking_id' => $data['booking_id'], 'invoice_number' => $data['invoice_number'],
			'reference' => $data['reference'], 'event_id' => $data['event_id'], 'status' => 'paid', 'amount' => $data['amount'], 'currency' => $data['currency'],
		], new VSTRB_Actor_Context('webhook:bank', ['payments.events']));
		if (!$result->is_success()) return self::application_response($result);
		$matched_by = $data['booking_id'] > 0 ? 'booking_id' : ($data['invoice_number'] !== '' ? 'invoice_number' : 'reference');
		return new WP_REST_Response(array_merge($result->get_data(), ['matched_by' => $matched_by, 'reference' => $data['reference'] ?: null]), 200);
	}

	private static function map_guest_source_to_booking_source($guest_source) {
		$source = strtolower(trim((string) $guest_source));
		$map = [
			'booking_com' => 'ical_booking',
			'airbnb' => 'ical_airbnb',
			'vrbo' => 'ical_vrbo',
			'expedia' => 'ical_expedia',
			'direct' => 'direct',
		];
		return $map[$source] ?? '';
	}

	private static function find_exact_booking_match_for_guest_registration($unit_id, $date_from, $date_to, $email, $source, $booking_reference) {
		global $wpdb;
		$t = VSTRB_DB::tables();

		$unit_id = (int) $unit_id;
		if (!self::is_valid_ymd($date_from) || !self::is_valid_ymd($date_to)) {
			return null;
		}

		$source_filter = self::map_guest_source_to_booking_source($source);
		$normalized_ref = trim((string) $booking_reference);
		$email = trim((string) $email);
		$is_internal_auto_ref = (strpos($normalized_ref, 'VSTRB-') === 0);

		$candidate_statuses_sql = "('pending','confirmed','blocked')";
		$base_sql = "SELECT id, unit_id FROM {$t['bookings']} WHERE date_from = %s AND date_to = %s AND status IN {$candidate_statuses_sql}";
		$base_params = [$date_from, $date_to];
		if ($unit_id > 0) {
			$base_sql .= " AND unit_id = %d";
			$base_params[] = $unit_id;
		}

		$source_sql = $base_sql;
		$source_params = $base_params;
		if ($source_filter !== '') {
			$source_sql .= " AND source = %s";
			$source_params[] = $source_filter;
		}

		if ($normalized_ref !== '' && !$is_internal_auto_ref) {
			if (preg_match('/^\d+$/', $normalized_ref)) {
				foreach ([[$source_sql, $source_params], [$base_sql, $base_params]] as $query_parts) {
					$sql = $query_parts[0] . " AND id = %d";
					$params = array_merge($query_parts[1], [(int) $normalized_ref]);
					$rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					if (count($rows) === 1) {
						return ['booking_id' => (int) $rows[0]['id'], 'unit_id' => (int) $rows[0]['unit_id']];
					}
				}
			}

			foreach ([[$source_sql, $source_params], [$base_sql, $base_params]] as $query_parts) {
				$sql = $query_parts[0] . " AND external_booking_id = %s";
				$params = array_merge($query_parts[1], [$normalized_ref]);
				$rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				if (count($rows) === 1) {
					return ['booking_id' => (int) $rows[0]['id'], 'unit_id' => (int) $rows[0]['unit_id']];
				}
			}
		}

		if ($email !== '') {
			foreach ([[$source_sql, $source_params], [$base_sql, $base_params]] as $query_parts) {
				$sql = $query_parts[0] . " AND customer_email = %s";
				$params = array_merge($query_parts[1], [$email]);
				$rows = $wpdb->get_results($wpdb->prepare($sql, ...$params), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				if (count($rows) === 1) {
					return ['booking_id' => (int) $rows[0]['id'], 'unit_id' => (int) $rows[0]['unit_id']];
				}
			}
		}

		if ($unit_id > 0) {
			$rows = $wpdb->get_results($wpdb->prepare($base_sql, ...$base_params), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if (count($rows) === 1) {
				return ['booking_id' => (int) $rows[0]['id'], 'unit_id' => (int) $rows[0]['unit_id']];
			}
			return null;
		}

		$rows = $wpdb->get_results($wpdb->prepare($base_sql, ...$base_params), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (count($rows) === 1) {
			return ['booking_id' => (int) $rows[0]['id'], 'unit_id' => (int) $rows[0]['unit_id']];
		}

		return null;
	}

	public static function guest_register($req) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		self::guest_registration_log('Request received.', [
			'method' => $req->get_method(),
			'content_type' => $req->get_header('content-type'),
			'file_keys' => array_keys($req->get_file_params()),
		]);

		$data      = self::request_json_array($req);
		if (empty($data)) {
			$payload = $req->get_param('payload');
			// Multipart requests may expose the field through PHP's POST data
			// without making it available through WP_REST_Request::get_param().
			if ((!is_string($payload) || $payload === '') && isset($_POST['payload']) && is_string($_POST['payload'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$payload = (string) wp_unslash($_POST['payload']); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is validated by json_decode() immediately below.
			}
			$decoded = is_string($payload) ? json_decode(wp_unslash($payload), true) : null;
			$data = is_array($decoded) ? $decoded : [];
			if (!$data) {
				self::guest_registration_log('Unable to decode multipart payload.', [
					'payload_present' => is_string($payload) && $payload !== '',
					'json_error' => json_last_error_msg(),
				]);
			}
		}
		$photo_mode = class_exists('VSTRB_Admin') ? VSTRB_Admin::guest_registration_photo_mode() : 'optional';
		$unit_id   = (int)($data['unit_id'] ?? 0);
		$date_from = self::sanitize_scalar_text($data['date_from'] ?? '');
		$date_to   = self::sanitize_scalar_text($data['date_to'] ?? '');
		$email     = self::sanitize_scalar_email($data['email'] ?? '');
		$hp             = self::sanitize_scalar_text($data['hp'] ?? '');
		$captcha        = trim(self::sanitize_scalar_text($data['captcha'] ?? ''));
		$captcha_token  = trim(self::sanitize_scalar_text($data['captcha_token'] ?? ''));
		$guests         = isset($data['guests']) && is_array($data['guests']) ? $data['guests'] : [];
		$allowed_sources = ['booking_com', 'airbnb', 'vrbo', 'expedia', 'direct', 'other'];
		$source_raw       = self::sanitize_scalar_text($data['source'] ?? '');
		$source           = in_array($source_raw, $allowed_sources, true) ? $source_raw : '';
		$booking_reference = self::sanitize_scalar_text($data['booking_reference'] ?? '');
		$billing_raw = (isset($data['billing']) && is_array($data['billing'])) ? $data['billing'] : [];
		$billing_enabled = !empty($billing_raw['enabled']) ? 1 : 0;
		$billing = [
			'billing_enabled'    => $billing_enabled,
			'billing_name'       => self::sanitize_scalar_text($billing_raw['name'] ?? ''),
			'billing_company_id' => self::sanitize_scalar_text($billing_raw['company_id'] ?? ''),
			'billing_vat_id'     => self::sanitize_scalar_text($billing_raw['vat_id'] ?? ''),
			'billing_street'     => self::sanitize_scalar_text($billing_raw['street'] ?? ''),
			'billing_city'       => self::sanitize_scalar_text($billing_raw['city'] ?? ''),
			'billing_zip'        => self::sanitize_scalar_text($billing_raw['zip'] ?? ''),
			'billing_country'    => strtoupper(self::sanitize_scalar_text($billing_raw['country'] ?? '')),
		];
		if (!$billing_enabled) {
			$billing['billing_name'] = '';
			$billing['billing_company_id'] = '';
			$billing['billing_vat_id'] = '';
			$billing['billing_street'] = '';
			$billing['billing_city'] = '';
			$billing['billing_zip'] = '';
			$billing['billing_country'] = '';
		}
		if ($billing_enabled && $billing['billing_country'] !== '' && !VSTRB_Countries::is_valid($billing['billing_country'])) {
			return new WP_REST_Response(['error' => 'invalid_country'], 400);
		}
		if (empty($booking_reference)) {
			$booking_reference = 'VSTRB-' . $unit_id . '-' . gmdate('Ymd') . '-' . strtoupper(substr(md5(uniqid('', true)), 0, 6));
		}

		// Anti-bot
		if (!empty($hp)) {
			return new WP_REST_Response(['error' => 'robot_detected'], 400);
		}
		if (!VSTRB_Shortcodes::verify_captcha($captcha_token, $captcha)) {
			return new WP_REST_Response(['error' => 'captcha_invalid'], 400);
		}

		if ($unit_id <= 0 || !VSTRB_DB::unit_exists($unit_id)) {
			return new WP_REST_Response(['error' => 'unit_not_found'], 404);
		}

		if (!$date_from || !$date_to || !$email || empty($guests)) {
			return new WP_REST_Response(['error' => 'missing_fields'], 400);
		}

		foreach ([$date_from, $date_to] as $d) {
			if (!self::is_valid_ymd($d)) {
				return new WP_REST_Response(['error' => 'invalid_date_format'], 400);
			}
		}

		if (strtotime($date_to) <= strtotime($date_from)) {
			return new WP_REST_Response(['error' => 'invalid_date_range'], 400);
		}

		// Sanitize and validate each guest
		$clean_guests = [];
		foreach ($guests as $g) {
			if (!is_array($g)) {
				return new WP_REST_Response(['error' => 'invalid_guest_payload'], 400);
			}
				$first_name  = self::sanitize_scalar_text($g['first_name'] ?? '');
				$last_name   = self::sanitize_scalar_text($g['last_name'] ?? '');
				$dob         = self::sanitize_scalar_text($g['date_of_birth'] ?? '');
				$street      = self::sanitize_scalar_text($g['street'] ?? '');
				$city        = self::sanitize_scalar_text($g['city'] ?? '');
				$state       = strtoupper(self::sanitize_scalar_text($g['state'] ?? ''));
				$postal_code = self::sanitize_scalar_text($g['postal_code'] ?? '');
				$doc_type    = self::sanitize_scalar_text($g['document_type'] ?? '');
				$doc_number  = self::sanitize_scalar_text($g['document_number'] ?? '');
				$nationality = self::sanitize_scalar_text($g['nationality'] ?? '');
				$photo_count = (int) ($g['photo_count'] ?? 0);

			if (!$first_name || !$last_name || !$dob || !$street || !$city || !$state || !$postal_code || !$doc_type || !$doc_number || !$nationality) {
				return new WP_REST_Response(['error' => 'missing_fields'], 400);
			}
			if (!VSTRB_Countries::is_valid($state)) {
				return new WP_REST_Response(['error' => 'invalid_country'], 400);
			}
			if (!self::is_valid_ymd($dob)) {
				return new WP_REST_Response(['error' => 'invalid_date_format'], 400);
			}
			if ($photo_mode === 'required' && $photo_count <= 0) {
				return new WP_REST_Response(['error' => 'photos_required'], 400);
			}

			$clean_guests[] = [
				'first_name'      => $first_name,
				'last_name'       => $last_name,
				'date_of_birth'   => $dob,
				'street'          => $street,
				'city'            => $city,
				'state'           => $state,
				'postal_code'     => $postal_code,
				'document_type'   => $doc_type,
				'document_number' => $doc_number,
				'nationality'     => $nationality,
			];
		}

		// Insert all guests
		$gr_table = $t['guest_registrations'];
		$portal_booking_id = absint($data['booking_id'] ?? 0);
		$portal_booking_token = strtolower(self::sanitize_scalar_text($data['booking_token'] ?? ''));
		if ($portal_booking_id > 0) {
			$portal_booking = VSTRB_Guest_Portal::get_booking_for_portal_token($portal_booking_id, $portal_booking_token);
			$portal_is_imported = $portal_booking && VSTRB_Guest_Portal::is_imported_booking($portal_booking);
			if (!$portal_booking || !in_array((string) $portal_booking->status, $portal_is_imported ? ['blocked', 'confirmed'] : ['pending', 'confirmed'], true)
				|| (int) $portal_booking->unit_id !== $unit_id
				|| (string) $portal_booking->date_from !== $date_from
				|| (string) $portal_booking->date_to !== $date_to
				|| strtolower(trim((string) $portal_booking->customer_email)) !== strtolower(trim($email))) {
				return new WP_REST_Response(['error' => 'invalid_booking_link'], 403);
			}
			// Channel reservations carry no guest count, so any number of guests may be registered for them.
			// Children need not be registered, but more guests than booked may be added.
			$portal_required_guests = max(1, (int) $portal_booking->guests - (int) ($portal_booking->children ?? 0));
			if (!$portal_is_imported && count($clean_guests) < $portal_required_guests) {
				return new WP_REST_Response(['error' => 'missing_fields'], 400);
			}
			$matched_booking = ['booking_id' => $portal_booking_id, 'unit_id' => $unit_id];
		} else {
			$matched_booking = self::find_exact_booking_match_for_guest_registration(
				$unit_id,
				$date_from,
				$date_to,
				$email,
				$source,
				$booking_reference
			);
		}
		$matched_booking_id = is_array($matched_booking) ? (int) ($matched_booking['booking_id'] ?? 0) : 0;
		if ($matched_booking_id > 0) self::adopt_registration_into_imported_booking($matched_booking_id, $email, $clean_guests);
		$registration_unit_id = is_array($matched_booking) && (int) ($matched_booking['unit_id'] ?? 0) > 0 ? (int) $matched_booking['unit_id'] : $unit_id;
		$ids = [];
		foreach ($clean_guests as $g) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->insert($gr_table, array_merge($g, [
				'unit_id'          => $registration_unit_id,
				'booking_id'       => ($matched_booking_id > 0 ? $matched_booking_id : null),
				'date_from'        => $date_from,
				'date_to'          => $date_to,
				'email'            => $email,
				'source'           => $source,
				'booking_reference' => $booking_reference,
			], $billing));
			if (!$ok) {
				self::guest_registration_log('Database insert failed.', [
					'unit_id' => $registration_unit_id,
					'wpdb_error' => $wpdb->last_error,
				]);
				return new WP_REST_Response(['error' => 'db_error'], 500);
			}
			$ids[] = (int) $wpdb->insert_id;
		}

		// Document photos are uploaded afterward, one at a time, through
		// guest_register_photo() below — never as part of this request, so a slow
		// or oversized photo can never block or fail the registration itself. This
		// token authorizes those follow-up uploads for exactly these registration IDs.
		$photo_upload_token = self::make_guest_photo_token($ids);

		VSTRB_Emails::notify_admin_guest_registration_group($registration_unit_id, $ids, $date_from, $date_to, $email);
		VSTRB_Emails::notify_guest_registration_group_received($registration_unit_id, $ids, $date_from, $date_to, $email, $matched_booking_id);
		/**
		 * Trigger guest registration integrations such as UbyPort.
		 * Plugins can hook into this action and send registrations to external services.
		 */
		do_action('vstrb_guest_registrations_created', $ids, $registration_unit_id, $date_from, $date_to, $email);
		self::guest_registration_log('Registration saved.', [
			'count' => count($ids),
			'photo_mode' => $photo_mode,
		]);

		return new WP_REST_Response([
			'ok' => true,
			'ids' => $ids,
			// Older UbyPort versions do not provide confirmation links.
			'ubyport_confirmation_url' => (is_callable(['VSTRB_UbyPort', 'confirmation_url']) ? VSTRB_UbyPort::confirmation_url($ids) : ''),
			'count' => count($ids),
			'booking_id' => ($matched_booking_id > 0 ? $matched_booking_id : null),
			'booking_linked_automatically' => ($matched_booking_id > 0),
			'photo_mode' => $photo_mode,
			'photo_upload_token' => $photo_upload_token,
		], 201);
	}

	/**
	 * A registration matched to a reservation imported from a channel calendar gives us the guest's contact
	 * details, which iCal feeds never contain. Store them (only when still empty) so the guest page link works.
	 */
	private static function adopt_registration_into_imported_booking($booking_id, $email, array $clean_guests) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$booking = $wpdb->get_row($wpdb->prepare("SELECT id, source, customer_email, customer_name, customer_lastname, guests FROM {$t['bookings']} WHERE id=%d", (int) $booking_id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if (!$booking || !VSTRB_Guest_Portal::is_imported_booking($booking) || trim((string) $booking->customer_email) !== '' || !is_email($email)) return;
		$update = ['customer_email' => $email, 'guests' => max((int) $booking->guests, count($clean_guests))];
		$first = $clean_guests[0] ?? [];
		if (trim((string) $booking->customer_name) === '' && !empty($first['first_name'])) $update['customer_name'] = (string) $first['first_name'];
		if (trim((string) $booking->customer_lastname) === '' && !empty($first['last_name'])) $update['customer_lastname'] = (string) $first['last_name'];
		$wpdb->update($t['bookings'], $update, ['id' => (int) $booking_id]); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	private static function make_guest_photo_token(array $ids) {
		$ids = array_map('intval', $ids);
		$expires = time() + 3600; // 1 hour to finish trickling up photos after the form was submitted.
		$payload = implode(',', $ids) . '|' . $expires;
		return $payload . '|' . hash_hmac('sha256', $payload, wp_salt('auth'));
	}

	private static function verify_guest_photo_token($token, $registration_id) {
		$parts = explode('|', (string) $token);
		if (count($parts) !== 3) return false;
		[$ids_csv, $expires, $sig] = $parts;
		$payload = $ids_csv . '|' . $expires;
		if (!hash_equals(hash_hmac('sha256', $payload, wp_salt('auth')), $sig)) return false;
		if (time() > (int) $expires) return false;
		$ids = array_map('intval', explode(',', $ids_csv));
		return in_array((int) $registration_id, $ids, true);
	}

	// Uploads exactly one guest's document photo, authorized by the token issued
	// from guest_register(). Kept as its own request so a single large or failed
	// photo never blocks the registration itself or any other guest's photo.
	public static function guest_register_photo($req) {
		global $wpdb;
		$t = VSTRB_DB::tables();
		$registration_id = (int) $req->get_param('id');

		$token = (string) $req->get_param('token');
		if ($token === '' && isset($_POST['token']) && is_string($_POST['token'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$token = (string) wp_unslash($_POST['token']); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated via HMAC below.
		}
		if (!self::verify_guest_photo_token($token, $registration_id)) {
			return new WP_REST_Response(['error' => 'invalid_token'], 403);
		}

		$photo_mode = class_exists('VSTRB_Admin') ? VSTRB_Admin::guest_registration_photo_mode() : 'optional';
		if ($photo_mode === 'disabled') {
			return new WP_REST_Response(['error' => 'photos_disabled'], 400);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$registration = $wpdb->get_row($wpdb->prepare("SELECT id, unit_id, booking_id, photo_paths FROM {$t['guest_registrations']} WHERE id = %d", $registration_id), ARRAY_A);
		if (!$registration) {
			return new WP_REST_Response(['error' => 'registration_not_found'], 404);
		}

		$photo = $req->get_file_params()['photo'] ?? null;
		if (!is_array($photo) || empty($photo['name'])) {
			return new WP_REST_Response(['error' => 'no_file'], 400);
		}
		$single_file = [
			'name'     => [(string) $photo['name']],
			'type'     => [(string) ($photo['type'] ?? '')],
			'tmp_name' => [(string) ($photo['tmp_name'] ?? '')],
			'error'    => [(int) ($photo['error'] ?? UPLOAD_ERR_NO_FILE)],
			'size'     => [(int) ($photo['size'] ?? 0)],
		];

		$booking_id   = (int) ($registration['booking_id'] ?? 0);
		$photo_folder = $booking_id > 0
			? 'reservation-' . $booking_id . '/guest-' . $registration_id
			: 'registration-' . $registration_id;

		$upload_result = VSTRB_Admin::upload_photos_to_folder($single_file, $photo_folder);
		if (is_wp_error($upload_result)) {
			self::guest_registration_log('Async photo upload failed.', [
				'registration_id' => $registration_id,
				'error' => $upload_result->get_error_message(),
			]);
			return new WP_REST_Response(['error' => 'photo_upload_failed'], 400);
		}

		$uploaded = $upload_result['photos'] ?? [];
		if (empty($uploaded)) {
			$reason = $upload_result['failed'][0]['reason'] ?? 'upload_error';
			self::guest_registration_log('Async photo upload rejected.', [
				'registration_id' => $registration_id,
				'reason' => $reason,
			]);
			return new WP_REST_Response(['error' => $reason], 400);
		}

		$existing = json_decode((string) ($registration['photo_paths'] ?? '[]'), true);
		$existing = is_array($existing) ? $existing : [];
		$merged   = array_merge($existing, $uploaded);
		$wpdb->update($t['guest_registrations'], ['photo_paths' => wp_json_encode($merged)], ['id' => $registration_id], ['%s'], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ($booking_id > 0) {
			$booking_photos = array_merge(VSTRB_Admin::booking_photos($booking_id), $uploaded);
			VSTRB_Admin::save_booking_photos($booking_id, $booking_photos);
		}

		return new WP_REST_Response(['ok' => true], 201);
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value, PluginCheck.Security.DirectDB.UnescapedDBParameter
}

add_filter('rest_pre_serve_request', ['VSTRB_REST', 'serve_raw_ical_export'], 10, 4);
add_filter('rest_post_dispatch', ['VSTRB_REST', 'disable_cache_for_api_response'], 10, 3);
add_action('vstrb_arrival_instructions_cron', ['VSTRB_REST', 'process_balance_due_payments'], 1);
