<?php
/**
 * Authenticated application API over the shared booking, offer, payment and invoice services.
 *
 * Authentication: WordPress Application Passwords (HTTP Basic, HTTPS). Authorization:
 * VSTRB_API_Policy, mapped per WordPress user. Contract: docs/openapi.yaml.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

require_once __DIR__ . '/api-policy.php';
require_once __DIR__ . '/api-support.php';

final class VSTRB_API {
	const NAMESPACE_ROUTE = 'vstrb/v1';
	const PREFIX = '/api';

	private static $request_id = '';

	public static function init() {
		VSTRB_API_Policy::init();
		add_filter('rest_post_dispatch', [__CLASS__, 'normalize_response'], 20, 3);
	}

	public static function register() {
		$id = '(?P<id>\d+)';
		$routes = [
			['/me', 'GET', 'me'],
			['/units', 'GET', 'units'],
			['/bookings', 'GET', 'list_bookings'],
			['/bookings', 'POST', 'create_booking'],
			["/bookings/$id", 'GET', 'get_booking'],
			["/bookings/$id", 'PATCH', 'update_booking'],
			["/bookings/$id/confirm", 'POST', 'confirm_booking'],
			["/bookings/$id/cancel", 'POST', 'cancel_booking'],
			["/bookings/$id/offer", 'PUT', 'update_price_offer'],
			["/bookings/$id/offer/send", 'POST', 'send_price_offer'],
			["/bookings/$id/payments", 'GET', 'get_payment_summary'],
			["/bookings/$id/payments", 'POST', 'record_payment'],
			["/bookings/$id/payment-link", 'POST', 'create_payment_link'],
			["/bookings/$id/invoice", 'GET', 'get_invoice'],
			["/bookings/$id/invoice", 'POST', 'generate_invoice'],
			["/invoices/$id", 'PATCH', 'update_invoice'],
		];
		foreach ($routes as [$path, $method, $operation]) {
			register_rest_route(self::NAMESPACE_ROUTE, self::PREFIX . $path, [
				'methods' => $method,
				'callback' => static function (WP_REST_Request $request) use ($operation) {
					return self::handle($request, $operation);
				},
				'permission_callback' => [__CLASS__, 'authenticate'],
			]);
		}
	}

	/** Operation metadata: resource type, whether it mutates and whether Idempotency-Key is mandatory. */
	private static function operations() {
		return [
			'me' => ['', false, false],
			'units' => ['', false, false],
			'list_bookings' => ['booking', false, false],
			'create_booking' => ['booking', true, true],
			'get_booking' => ['booking', false, false],
			'update_booking' => ['booking', true, false],
			'confirm_booking' => ['booking', true, false],
			'cancel_booking' => ['booking', true, false],
			'update_price_offer' => ['booking', true, false],
			'send_price_offer' => ['booking', true, true],
			'get_payment_summary' => ['booking', false, false],
			'record_payment' => ['booking', true, true],
			'create_payment_link' => ['booking', true, true],
			'get_invoice' => ['booking', false, false],
			'generate_invoice' => ['booking', true, true],
			'update_invoice' => ['invoice', true, false],
		];
	}

	private static function actor() {
		static $cache = [];
		$user_id = get_current_user_id();
		$uuid = apply_filters('vstrb_api_actor_credential_uuid', '');
		$actor_source = 'wp-app';
		if (is_string($uuid) && $uuid !== '') {
			$actor_source = sanitize_key((string) apply_filters('vstrb_api_actor_credential_type', 'wp-mcp'));
		} else {
			$uuid = function_exists('rest_get_authenticated_app_password') ? rest_get_authenticated_app_password() : null;
		}
		if (!$user_id || !$uuid) {
			return null;
		}
		$key = $user_id . ':' . $uuid;
		if (!array_key_exists($key, $cache)) {
			$cache[$key] = VSTRB_API_Policy::actor($user_id, $uuid, $actor_source);
		}
		return $cache[$key];
	}

	public static function request_id() {
		if (self::$request_id === '') {
			self::$request_id = bin2hex(random_bytes(16));
		}
		return self::$request_id;
	}

	/** Cookie sessions are refused: only an Application Password with a configured policy may call the API. */
	public static function authenticate() {
		self::$request_id = '';
		if (!get_current_user_id()) {
			return new WP_Error('authentication_required', '', ['status' => 401]);
		}
		if (!function_exists('rest_get_authenticated_app_password') || !rest_get_authenticated_app_password()) {
			return new WP_Error('application_password_required', '', ['status' => 401]);
		}
		if (!self::actor()) {
			return new WP_Error('api_access_not_configured', '', ['status' => 403]);
		}
		return true;
	}

	private static function handle(WP_REST_Request $request, $operation) {
		$actor = self::actor();
		[$resource_type, $mutating, $key_required] = self::operations()[$operation];
		$request_id = self::request_id();

		$body = [];
		if ($mutating) {
			$params = $request->get_json_params();
			if ($params === null && trim((string) $request->get_body()) !== '') {
				return self::error('invalid_json', 400, [], $request_id);
			}
			$body = is_array($params) ? $params : [];
		}

		$key = '';
		if ($mutating) {
			$header = trim((string) $request->get_header('idempotency_key'));
			if ($header === '' && $key_required) {
				return self::error('idempotency_key_required', 400, [], $request_id);
			}
			if ($header !== '' && !preg_match('/^[A-Za-z0-9._:-]{8,128}$/', $header)) {
				return self::error('invalid_idempotency_key', 400, [], $request_id);
			}
			$key = $header;
		}

		$id = (int) $request->get_param('id');
		$run = function () use ($operation, $request, $body, $actor, $id, $key) {
			return self::execute($operation, $request, $body, $actor, $id, $key);
		};

		$replayed = false;
		if ($key !== '') {
			$route = $request->get_method() . ' ' . $request->get_route();
			$hash = hash('sha256', $route . "\n" . wp_json_encode(self::canonical($body)));
			$outcome = VSTRB_API_Idempotency::execute($actor->get_actor_id(), $key, $hash, $operation, $run);
			$result = $outcome['result'];
			$replayed = $outcome['replayed'];
		} else {
			$result = $run();
		}

		$data = $result->get_data();
		if ($mutating) {
			$resource_id = $id ?: (int) ($data['booking_id'] ?? $data['booking']['id'] ?? 0);
			VSTRB_API_Audit::record($request_id, $actor->get_actor_id(), $operation, $resource_type, $resource_id, $key, $result->get_status(), $result->is_success() ? '' : (string) ($data['error'] ?? ''), $replayed);
		}

		if (!$result->is_success()) {
			$response = self::error((string) ($data['error'] ?? 'error'), $result->get_status(), $data, $request_id);
		} else {
			$response = new WP_REST_Response(['data' => $data, 'meta' => ['request_id' => $request_id, 'replayed' => $replayed]], $result->get_status());
		}
		if ($replayed) {
			$response->header('Idempotent-Replayed', 'true');
		}
		$response->header('X-Request-Id', $request_id);
		return $response;
	}

	private static function execute($operation, WP_REST_Request $request, array $body, VSTRB_Actor_Context $actor, $id, $key) {
		switch ($operation) {
			case 'me':
				return new VSTRB_Application_Result([
					'user_id' => get_current_user_id(),
					'actor_id' => $actor->get_actor_id(),
					'permissions' => array_values(array_filter(array_keys(VSTRB_API_Policy::assignable_permissions()), [$actor, 'can'])),
					'all_units' => $actor->get_unit_ids() === null,
					'units' => self::units($actor),
				]);
			case 'units':
				return new VSTRB_Application_Result(['units' => self::units($actor)]);
			case 'list_bookings':
				$filters = array_intersect_key($request->get_query_params(), array_flip(['unit_id', 'status', 'source', 'date_from', 'date_to', 'guest', 'booking_id', 'orderby', 'order', 'page', 'per_page']));
				return VSTRB_Reservation_Service::list_bookings($filters, $actor);
			case 'create_booking':
				$options = [];
				if (isset($body['return_url']) && is_string($body['return_url'])) {
					$options['return_url'] = $body['return_url'];
				}
				// Trusted fields never come from the client payload.
				unset($body['return_url'], $body['form_consents']);
				return VSTRB_Booking_Service::create_booking($body, $actor, $options);
			case 'get_booking':
				return VSTRB_Reservation_Service::get_booking($id, $actor);
			case 'update_booking':
				return VSTRB_Reservation_Service::update_booking($id, $body, $actor);
			case 'confirm_booking':
				return VSTRB_Reservation_Service::confirm_booking($id, $actor);
			case 'cancel_booking':
				return VSTRB_Reservation_Service::cancel_booking($id, $actor);
			case 'update_price_offer':
				return VSTRB_Reservation_Service::update_price_offer($id, $body, $actor);
			case 'send_price_offer':
				return VSTRB_Reservation_Service::send_price_offer($id, $actor, isset($body['recipient']) && is_string($body['recipient']) ? $body['recipient'] : '');
			case 'get_payment_summary':
				return VSTRB_Payment_Service::get_payment_summary($id, $actor);
			case 'record_payment':
				if (!isset($body['idempotency_key']) || $body['idempotency_key'] === '') {
					$body['idempotency_key'] = 'api:' . $actor->get_actor_id() . ':' . $key;
				}
				return VSTRB_Payment_Service::record_payment($id, $body, $actor);
			case 'create_payment_link':
				return VSTRB_Payment_Service::create_payment_link($id, $actor);
			case 'get_invoice':
				return VSTRB_Payment_Service::get_invoice($id, $actor);
			case 'generate_invoice':
				return VSTRB_Payment_Service::generate_invoice($id, $body, $actor);
			case 'update_invoice':
				return VSTRB_Payment_Service::update_invoice($id, $body, $actor);
		}
		return new VSTRB_Application_Result(['error' => 'not_found'], 404);
	}

	/** Dispatch an authenticated MCP tool through the same application operation as the REST API. */
	public static function execute_mcp_tool($operation, WP_REST_Request $request) {
		if (!self::actor()) {
			return self::error('application_password_required', 401, [], self::request_id());
		}
		if (!isset(self::operations()[$operation])) {
			return new WP_REST_Response(['error' => ['code' => 'not_found', 'message' => 'Tool operation not found.']], 404);
		}
		return self::handle($request, $operation);
	}

	/** Whether the authenticated actor should see a tool in MCP discovery. */
	public static function can_mcp_operation($operation) {
		$actor = self::actor();
		if (!$actor) return false;
		$permissions = [
			'list_bookings' => 'bookings.read', 'get_booking' => 'bookings.read',
			'create_booking' => 'bookings.create', 'update_booking' => 'bookings.update',
			'confirm_booking' => 'bookings.confirm', 'cancel_booking' => 'bookings.cancel',
			'update_price_offer' => 'offers.update', 'send_price_offer' => 'offers.send',
			'get_payment_summary' => 'payments.read', 'record_payment' => 'payments.record',
			'create_payment_link' => 'payments.link', 'get_invoice' => 'invoices.read',
			'generate_invoice' => 'invoices.issue', 'update_invoice' => 'invoices.update',
		];
		return !isset($permissions[$operation]) || $actor->can($permissions[$operation]);
	}

	private static function units(VSTRB_Actor_Context $actor) {
		$units = [];
		foreach (VSTRB_API_Policy::units() as $unit) {
			if ($actor->allows_unit($unit->ID)) {
				$units[] = ['id' => (int) $unit->ID, 'title' => $unit->post_title];
			}
		}
		return $units;
	}

	private static function canonical($value) {
		if (is_array($value)) {
			ksort($value);
			return array_map([__CLASS__, 'canonical'], $value);
		}
		return $value;
	}

	private static function messages() {
		return [
			'authentication_required' => 'Authenticate with an Application Password over HTTPS.',
			'application_password_required' => 'Cookie sessions are not accepted; use an Application Password.',
			'api_access_not_configured' => 'This user has no API permissions configured.',
			'forbidden' => 'The credential is not permitted to perform this operation or access this apartment.',
			'invalid_json' => 'The request body is not valid JSON.',
			'idempotency_key_required' => 'This operation requires an Idempotency-Key header (8-128 characters: letters, digits, . _ : -).',
			'invalid_idempotency_key' => 'Idempotency-Key must be 8-128 characters: letters, digits, . _ : -.',
			'idempotency_key_reused' => 'This Idempotency-Key was already used for a different request.',
			'request_in_progress' => 'The original request with this Idempotency-Key is still being processed.',
			'request_outcome_unknown' => 'The original request did not finish and its outcome is unknown. Check the resource before using a new key.',
			'internal_error' => 'The request could not be completed.',
			'not_found' => 'Resource not found.',
			'date_conflict' => 'The apartment is already booked for part of the selected dates.',
			'invalid_fields' => 'The request contains fields that are not allowed.',
			'booking_not_found' => 'Reservation not found.',
			'unit_not_found' => 'Apartment not found.',
			'invalid_dates' => 'Dates must use the YYYY-MM-DD format.',
			'invalid_range' => 'The departure date must be after the arrival date.',
			'unit_closed' => 'The apartment is closed for part of the selected dates.',
			'db_write_failed' => 'The change could not be saved; nothing was changed.',
			'imported_booking_read_only' => 'Dates and status of imported reservations are managed by calendar synchronization.',
			'idempotency_conflict' => 'The payment idempotency key was already used with different payment details.',
		];
	}

	private static function error($code, $status, array $data, $request_id) {
		unset($data['error']);
		$messages = self::messages();
		$error = ['code' => $code, 'message' => $messages[$code] ?? ucfirst(str_replace('_', ' ', $code))];
		if ($data) {
			$error['details'] = $data;
		}
		$response = new WP_REST_Response(['error' => $error, 'meta' => ['request_id' => $request_id]], $status);
		$response->header('X-Request-Id', $request_id);
		return $response;
	}

	/** Gives errors raised by WordPress itself (auth, routing, JSON) the same envelope. */
	public static function normalize_response($response, $server, $request) {
		if (!($response instanceof WP_REST_Response) || !($request instanceof WP_REST_Request) || strpos($request->get_route(), '/' . self::NAMESPACE_ROUTE . self::PREFIX . '/') !== 0 || !$response->is_error()) {
			return $response;
		}
		$data = $response->get_data();
		if (!is_array($data) || isset($data['error']) || !isset($data['code'])) {
			return $response;
		}
		$code = (string) $data['code'];
		$map = ['rest_invalid_json' => 'invalid_json', 'rest_no_route' => 'not_found', 'rest_forbidden' => 'forbidden', 'rest_missing_callback_param' => 'invalid_fields'];
		$code = $map[$code] ?? $code;
		$extra = isset($data['data']['params']) ? ['params' => $data['data']['params']] : [];
		$normalized = self::error($code, (int) $response->get_status(), $extra, self::request_id());
		if ($code === 'invalid_json' || !isset(self::messages()[$code])) {
			$data_array = $normalized->get_data();
			if (!empty($data['message'])) {
				$data_array['error']['message'] = (string) $data['message'];
			}
			$normalized->set_data($data_array);
		}
		return $normalized;
	}
}
