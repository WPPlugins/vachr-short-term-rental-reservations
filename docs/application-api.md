# Shared booking operations

These services provide shared booking operations for WordPress,
other API adapters and an MCP server. Load WordPress with the plugin active, then
call `VSTRB_Booking_Service`, `VSTRB_Reservation_Service` or `VSTRB_Payment_Service`. No `WP_REST_Request`, generated form HTML or global
request variables are needed by these operations.

The service still uses WordPress persistence, options/post metadata, cache,
translation, mail and gateway clients. It is not yet a standalone PHP library.
The authenticated HTTP API over these services is described in
[Authenticated API (phase 4)](#authenticated-api-phase-4).

## Operations

| Method | Input | Return |
| --- | --- | --- |
| `get_availability($unit_id, $days = 180)` | Published unit ID; window clamped to 30–366 days | Public snapshot without guest details |
| `get_calendar(array $data)` | `unit_id`, `month` (`YYYY-MM`), optional `months` (1–12), `currency`, `discount_code` | Calendar nights, closures, ranges and preview prices |
| `calculate_quote(array $data, ?VSTRB_Actor_Context $actor = null)` | Booking dates, guest counts, currency and selected services | Validated stay and price breakdown |
| `create_booking(array $data, VSTRB_Actor_Context $actor, array $options = [])` | Booking and contact data; trusted caller context and adapter options | Reservation ID, state, totals and payment details |
| `calculate_price_snapshot($unit_id, $date_from, $date_to, $guests, $currency = 'EUR', $services = [], $locale = '', $discount_code = '')` | Existing/admin reservation price inputs | Price array, or `null` for invalid unit/dates |

The first four operations return `VSTRB_Application_Result`:

```php
$result->is_success(); // Whether status is in the 200–299 range.
$result->get_status(); // Existing status codes, usable by an HTTP adapter.
$result->get_data();   // Plain array: existing endpoint response fields.
```

Errors retain their existing `error` code and, where relevant, `limit` or `field`.
Examples include `unit_not_found`, `invalid_dates`, `invalid_range`, `unit_closed`,
`date_conflict`, `guest_capacity_violation`, `min_stay_violation`,
`max_stay_violation`, `required_consent_missing` and `forbidden`.

The availability snapshot describes free nights, not guaranteed valid stays.
Use `calculate_quote()` to verify specific dates, capacity and stay limits.
`calculate_price_snapshot()` intentionally skips those checks, because an
existing reservation occupies its own nights. Do not use it as a public quote.
Calendar responses retain the existing booking-range IDs; use the availability
snapshot when an integration only needs public availability.

## Quote example

```php
$result = VSTRB_Booking_Service::calculate_quote([
    'unit_id' => 123,
    'date_from' => '2027-06-10',
    'date_to' => '2027-06-13',
    'adults' => 2,
    'children' => 0,
    'currency' => 'EUR',
    'services' => [],
    'locale' => 'cs',
    'discount_code' => '',
]);

if (!$result->is_success()) {
    $error = $result->get_data();
} else {
    $quote = $result->get_data();
}
```

Quote input supports the existing `guests` fallback when `adults` is omitted.
Children contribute to the total guest count. Prices are recalculated on the
server when a booking is created; submitted totals are not authoritative.

## Caller permissions and reservation creation

An adapter must authenticate its caller and authorize the operation before
constructing `VSTRB_Actor_Context`. Never deserialize `permissions` or an actor
context from a client request. Its third constructor argument is a trusted list
of allowed unit IDs: `null` (the compatibility default) grants all units, while
`[]` grants none. An adapter must derive this list from server-side ownership or
access policy. It is not a cloud tenant registry. Scoped actors are checked for
quote/creation and all seven reservation-management operations below.

| Permission | Effect |
| --- | --- |
| `bookings.create` | Allows `create_booking()`; without it, returns `forbidden` (403) before writing |
| `bookings.override_min_stay` | Allows quote/creation below the unit's minimum stay; other validation remains active |
| `bookings.confirm` | Allows the `confirm_now` input to request immediate confirmation |
| `bookings.read` | Allows reservation listing and detail |
| `bookings.update` | Allows editing existing reservations |
| `bookings.cancel` | Allows cancellation, including a cancellation requested through `update_booking()` |
| `bookings.price_override` | Allows an explicit `total_price` override through `update_booking()` |
| `offers.update` | Allows generating/updating a saved price offer |
| `offers.send` | Allows sending a saved price offer |

Without a context, quoting uses public stay rules even when a WordPress
administrator is currently logged in. Creation always requires an explicit
context. Automatic confirmation configured for bookings without payment still
applies; `bookings.confirm` controls the explicit override, not that setting.
The actor ID identifies the trusted caller. The HTTP API persists it in its audit
log (phase 4); direct PHP callers are not audited.

```php
// Only after the API/MCP adapter has authenticated and authorized this caller:
$actor = new VSTRB_Actor_Context('integration:trusted-client', ['bookings.create']);
$result = VSTRB_Booking_Service::create_booking([
    'unit_id' => 123,
    'date_from' => '2027-06-10',
    'date_to' => '2027-06-13',
    'adults' => 2,
    'currency' => 'EUR',
    'name' => 'Test',
    'lastname' => 'Guest',
    'email' => 'guest@example.com',
    'phone' => '+420123456789',
    'custom_fields' => ['terms_and_conditions' => '1'],
    'payment_method' => 'manual',
], $actor, ['return_url' => 'https://example.com/booking-result']);
```

Creation also accepts the existing `children`, `child_ages`, `country`, `gender`,
`services`, `locale`, `discount_code`, `note`, `billing` and
`auto_charge_balance_consent` fields. Payment selection retains the current
values: `manual`, `cash`, `bank_transfer`, `stripe` or `mollie` (the latter two
select card payment). Required unit contact fields and consents are enforced by
the service. Billing uses `enabled`, `name`, `company_id`, `vat_id`, `street`,
`city`, `zip` and `country`.

The separate `$options` array is trusted adapter configuration:

- `return_url`: payment return URL; invalid/missing values fall back to the site
  home URL. Explicit payment success/cancel settings continue to take precedence.
- `form_consents`: additional consents from verified form configuration, with
  `key`, `label`, `required` and `accepted`. The web adapter validates the signed
  shortcode configuration before supplying it. Do not pass client-controlled
  configuration here. Mandatory unit consents are checked independently.

The existing public REST booking endpoint continues to check the honeypot,
CAPTCHA and signed form configuration before invoking the service. Authenticated
API/MCP adapters should enforce their own access policy instead of fabricating
a CAPTCHA or using an administrator session.

Creation reserves nights transactionally, initializes payments/invoices and
sends notifications. A successful result is 201. Card setup can fail after the
reservation has been committed: inspect `payment_error` and
`payment_redirect_url`. Never automatically retry creation because a gateway
link or network response was missing. Request-key idempotency is provided by the HTTP API
(phase 4), not by the PHP service. Use `create_payment_link()` below for an existing card reservation.
Night uniqueness protects against
overlapping reservations but is not a general idempotency mechanism.

## Existing reservations and offers (phase 2)

All seven methods below belong to `VSTRB_Reservation_Service`, require an explicit
`VSTRB_Actor_Context`, and return `VSTRB_Application_Result` with status 200 on
success. Read permission is independent from update/send permissions. Mutation
methods load and authorize the booking themselves; caller-supplied booking rows
or unit IDs cannot bypass authorization.

| Method | Input | Result data |
| --- | --- | --- |
| `list_bookings(array $filters, $actor)` | Optional filters and pagination | `bookings`, `total`, `pages`, `page`, `per_page` |
| `get_booking($id, $actor)` | Internal numeric booking ID | `booking`, `services`, `child_ages`, `price_breakdown`, `payments`, `invoices`, `payment_summary` |
| `update_booking($id, array $changes, $actor)` | Partial changes | `booking`, `confirmation_notification_requested` |
| `confirm_booking($id, $actor)` | Booking ID | Same as update; requires `bookings.confirm` |
| `cancel_booking($id, $actor)` | Booking ID | Same as update; requires `bookings.cancel` |
| `update_price_offer($id, array $data, $actor)` | Partial price-offer inputs | `booking`, `price_breakdown` |
| `send_price_offer($id, $actor, $recipient = '')` | Optional recipient override | `booking_id`, `sent`, `recipient` |

Listing supports `unit_id`, `status`, `source`, `date_from`, `date_to`, `guest`
(name, surname or email), `booking_id` (internal/channel ID), `orderby`, `order`,
`page` and `per_page`. Results always honor the actor's units. Page size is
clamped to 1–200. Sorting accepts `id`, `status`, `source`, `unit_title`,
`date_from`, `date_to`, `customer_name`, `created_at`, with `ASC` or `DESC`.
Date filters retain admin behavior: `date_from` means departure on/after that
date (including ongoing bookings), and `date_to` means departure on/before it.
Detail includes selected payment/invoice columns, not raw booking metadata,
offer tokens, gateway sessions or payment-card fields.

Update accepts `unit_id`, `status`, `source`, `date_from`, `date_to`, `guests`,
`adults`, `children`, `child_ages`, `disabled_guests`, `customer_name`, `customer_lastname`,
`customer_gender`, `customer_country`, `customer_email`, `customer_phone`,
`note`, `total_price`, `currency`, `external_booking_id` and `services`.
Omitted values are preserved. Date/unit/guest/currency/service changes
recalculate the snapshot and retain the stored discount code and manual
percentage/fixed discount. Contact-only edits preserve prices. An explicitly
provided `total_price` requires the override permission and is reflected in the
breakdown. The WordPress form treats an unchanged submitted total as omitted,
so changing dates can recalculate the price. Additional confirmation/cancellation
permissions apply when update changes the corresponding status.

Writes lock the booking row and change the reservation, night locks, services
and relevant price/payment metadata in one transaction. A competing occupied
night yields `date_conflict` (409) and restores the original reservation and
locks. Cancellation releases nights and retains payment/invoice evidence. When
automatic cancellation refunds are enabled in Settings > Payments, cancelling
a direct booking also applies the configured day-before-check-in percentage to
its remaining Stripe payments after the reservation transaction commits. The
operation returns a `refund` result; failed refunds are recorded for review and
can be retried from the booking in the admin. Other payment providers and
imported channel reservations are not refunded automatically. Reopening a cancelled
booking checks locks, closures, capacity and stay limits again. Repeating
confirmation does not send another notification; the notification result flag
reports an invocation of the existing notifier, not delivery to a mailbox.
Imported `ical_*` bookings allow note edits and price offers; their dates/state
remain owned by synchronization (`imported_booking_read_only`, 409).

Price-offer data accepts `currency`, `guests`, `services`, `discount_type`
(`none`, `percent`, `amount`), `discount_value`, `note`, `recipient`,
`include_payment_details`, `invoice_language` and `invoice_currency`.
Omitted inputs retain saved values. Percent is capped at 100 and fixed discount
at the calculated subtotal. Payment details retain the configured deposit
schedule and invoice conversion; existing paid receipts are preserved and
deducted from outstanding balances. Existing financial metadata is refreshed
even when payment details are hidden in the offer. Offer generation deliberately
prices an existing reservation without the availability check used for new
quotes. Both mutation methods invalidate email and calendar caches after commit.

Sending is a separate operation. Its recipient falls back to the saved offer
recipient, then the guest email. It refreshes email data before rendering and
returns `invalid_email` (400) or `email_send_failed` (502) when appropriate.
Failed sending leaves the saved offer intact. Retrying sending can send a second
message; it has no request-key idempotency. Unknown mutation fields produce
`invalid_fields` (400), and failed writes produce `db_write_failed` (500).

```php
// Unit scope and permissions must come from the authenticated caller's policy.
$actor = new VSTRB_Actor_Context('integration:manager', [
    'bookings.read', 'bookings.update', 'bookings.confirm', 'bookings.cancel',
    'offers.update', 'offers.send',
], [123, 456]);

$result = VSTRB_Reservation_Service::list_bookings([
    'unit_id' => 123, 'status' => 'pending', 'page' => 1, 'per_page' => 25,
], $actor);
$result = VSTRB_Reservation_Service::update_booking(42, [
    'date_from' => '2027-06-10', 'date_to' => '2027-06-14',
], $actor);
$result = VSTRB_Reservation_Service::update_price_offer(42, [
    'discount_type' => 'percent', 'discount_value' => 10,
    'recipient' => 'guest@example.com',
], $actor);
if ($result->is_success()) {
    $send_result = VSTRB_Reservation_Service::send_price_offer(42, $actor);
}
```

Only expose explicitly mapped operations through an API/MCP adapter. Internal
helpers and raw metadata readers are not an authorized external API. Unit scopes
do not replace authentication, rate limiting or auditing.

## Compatibility and further extraction

Existing `/wp-json/vstrb/v1/calendar`, `/availability`, `/quote` and `/book`
routes keep their inputs and response shapes. Admin listing/detail/editing,
confirmation and offer generation/sending now call the shared services. Existing PHP calls to
`VSTRB_REST::calculate_price_snapshot()` and
`VSTRB_REST::public_availability_data()` remain supported.

The REST class currently inherits the service's protected helpers so remaining
payment and guest endpoints share their existing implementations. A service
operation does not call the REST controller. As those endpoints are extracted,
the temporary inheritance can be replaced with composed services.

Rate administration, guest management, hard deletion and a persistence abstraction
remain subsequent steps. The separate Pro add-on provides the MCP transport and
OAuth authorization server on top of these shared operations.
WordPress administrator adapters still use `manage_options` and site-wide scope.

## Payments and invoices (phase 3)

`VSTRB_Payment_Service` returns `VSTRB_Application_Result`. Each operation checks
the permission below and the booking's apartment against the trusted actor context.
Administrative payment actions, invoice forms, mail import, verified payment
webhooks, staff payment actions and scheduled collection use this service.
`VSTRB_Payment_Support` contains the internal persistence/provider helpers shared
with booking creation; it is not the integration entry point.

| Method | Permission | Behavior |
| --- | --- | --- |
| `get_payment_summary($booking_id, $actor)` | `payments.read` | Returns `summary` and selected `payments`; totals, received money, balance and overpayment in payment currency |
| `record_payment($booking_id, array $data, $actor)` | `payments.record` | Records a full or partial receipt and synchronizes payment/invoice state |
| `create_payment_link($booking_id, $actor)` | `payments.link` | Creates or reuses a Stripe/Mollie checkout for the current amount due |
| `process_payment_event(array $event, $actor)` | `payments.events` | Applies a normalized, already verified provider event |
| `get_invoice($booking_id, $actor)` | `invoices.read` | Returns the latest invoice, including its billing data |
| `generate_invoice($booking_id, array $data, $actor)` | `invoices.issue` | Creates/refreshes the invoice using the saved reservation price; optional `currency`, `language` |
| `update_invoice($invoice_id, array $changes, $actor)` | `invoices.update` | Edits invoice/billing fields; amount/currency changes also require `invoices.price_override` |
| `collect_balance($booking_id, $actor)` | `payments.collect` | Claims and attempts one eligible, consented automatic balance charge |
| `process_due_payments($actor)` | `payments.collect` | Processes at most 200 eligible reservations, within the actor's apartment scope |

`record_payment()` accepts `amount`, `currency`, `provider`, `method`, `reference`,
`idempotency_key`, `gateway_session_id` and `gateway_details`. An omitted amount
settles the outstanding balance; an explicit amount must be positive. Actual
received amounts, including overpayments, are retained. Conversion affects the
summary, while the original receipt amount and currency remain unchanged.
`method` accepts `manual`, `cash`, `bank_transfer`, `card`.
Use a stable, unique `idempotency_key` for each receipt. Retrying the same request
returns `duplicate`; changing its amount, currency, method, reference or reservation
returns `idempotency_conflict` (409). Different partial payments can share a
variable symbol/reference when their transaction keys differ.

```php
// Permissions/unit IDs must come from the authenticated adapter's access policy.
$actor = new VSTRB_Actor_Context('integration:account-42',
    ['payments.read', 'payments.record'], [123]);
$result = VSTRB_Payment_Service::record_payment(456, [
    'amount' => 100, 'currency' => 'EUR', 'provider' => 'manual',
    'reference' => '456', 'idempotency_key' => 'receipt-2026-001',
], $actor);
```

Invoice update accepts `invoice_number`, `invoice_language`, `status`,
`total_amount`, `currency`, `paid_at`, `billing_enabled`, `billing_name`,
`billing_company_id`, `billing_vat_id`, `billing_street`, `billing_city`,
`billing_zip`, `billing_country`. Marking an invoice paid requires
`payments.record` and adds only its outstanding receipt. Editing an invoice
never rewrites already received payments. Cancelling an invoice does not refund
money. `paid_at` uses site-local `YYYY-MM-DD HH:MM:SS`.

Only trusted server adapters should receive `payments.events` or
`payments.collect`. The former does not itself validate a webhook signature:
Stripe HMAC verification, Mollie resource retrieval and bank-token verification
stay in their REST adapters. The normalized event contains `provider`
(`stripe`, `mollie`, `bank_transfer`), `status` (`paid`, `pending`, `failed`,
`cancelled`), `booking_id` or `invoice_number`, `reference`, `event_id`,
`amount`, `currency`; optional `gateway_session_id`, `gateway_details`,
`saved_method` and `stage`. Stripe receipts use the payment intent identity;
Mollie uses the payment ID. Multiple webhook events describing one receipt
therefore count once. Late failures cannot overwrite a paid receipt.

**Bank-notify integration change:** each request must carry a unique bank
transaction ID (`transaction_id`, `bank_transaction_id`, `event_id` or
`end_to_end_id`). A variable symbol by itself is insufficient and returns
`missing_payment_identity` (400). Existing integrations must supply this field.
Mail import uses the mailbox message identity; matching a transaction through
both mail import and bank notify still requires an adapter-level identity policy
to avoid treating two independently identified notifications as two receipts.

Writes lock the reservation and commit receipt, invoice, metadata and unique
event claim together. The plugin creates `vstrb_payment_events` automatically,
including on an installation updated from an earlier version.
The optional fourth argument to `record_payment()` is internal adapter configuration
(`in_transaction`, `paid_at`, verified `saved_method`), never client input.
Cash booking creation uses the surrounding booking transaction.

Checkout reuse requires matching amount, currency and provider and a link younger
than 23 hours. Provider requests include idempotency keys
([Stripe](https://docs.stripe.com/api/idempotent_requests),
[Mollie](https://docs.mollie.com/reference/api-idempotency)). Automatic collection
requires enabled collection, stored consent and payment method, an active partially
paid reservation, and arrival within the final configured guest-reminder window.
The attempt is claimed before contacting the gateway. A timeout leaves
`processing_gateway` and blocks another charge/checkout until a verified event
resolves it or an operator investigates the provider state. This phase does not
add an automatic reconciliation tool or a new retry UI.

## Authenticated API (phase 4)

The services above are exposed under `/wp-json/vstrb/v1/api/`. The machine-readable
contract (inputs, responses, errors) is [openapi.yaml](openapi.yaml). Public routes
(`/calendar`, `/quote`, `/book`, ...) are unchanged.

The plugin's documented minimum WordPress version is 5.7. The authenticated API
uses `rest_get_authenticated_app_password()` to bind access to the exact Application
Password credential, which is available from WordPress 5.7.

MCP transport and OAuth are provided by the separate Pro add-on. They call these
same operations through `/wp-json/vstrb/v1/mcp`; see the Pro add-on's MCP guide
for setup and supported tools.

### Access

- **Authentication:** WordPress Application Passwords (HTTP Basic) over
  HTTPS; WordPress itself disables them on non-HTTPS sites except local environments.
  Cookie sessions are refused (`application_password_required`), even for administrators.
- **Authorization:** *Users → Profile → Reservation API access* (administrators only)
  stores the permissions and apartments for that user. A user without a policy has
  no API access (`api_access_not_configured`). `payments.events` and `payments.collect`
  cannot be granted: they remain reserved for verified webhooks and scheduled jobs.
  The policy applies to every Application Password of the user; revoke one
  credential by deleting that password, all access by clearing the permissions.
  Create a dedicated WordPress user per integration.
- `GET /me` returns the identity (`actor_id` = `wp-app:<user>:<credential uuid>`),
  permissions and apartments; `GET /units` lists the permitted apartments.

### Responses and errors

Success: `{"data": {...}, "meta": {"request_id": "...", "replayed": false}}` with the
service's status (200/201). Errors, including WordPress-level ones, use one shape:

```json
{"error": {"code": "date_conflict", "message": "...", "details": {"field": "..."}},
 "meta": {"request_id": "..."}}
```

`code` is the service error code (see above) or one of `authentication_required`,
`application_password_required`, `api_access_not_configured`, `forbidden`,
`invalid_json`, `idempotency_key_required`, `invalid_idempotency_key`,
`idempotency_key_reused` (422), `request_in_progress` (409),
`request_outcome_unknown` (409), `not_found`, `internal_error`. Every response
carries `X-Request-Id`, which matches the audit log.

### Reliable retries

Creating or sending operations require an `Idempotency-Key` header (8–128 characters:
letters, digits, `. _ : -`): reservation creation, price-offer sending, payment
recording, payment links and invoice generation. Other mutations accept it optionally.

- Keys are scoped to the credential. Repeating the identical request (method, path,
  body; JSON key order is irrelevant) returns the stored response with the header
  `Idempotent-Replayed: true` and runs nothing again, including 4xx results.
- The same key with another request is `idempotency_key_reused` (422).
- While the first request is running, a duplicate gets `request_in_progress` (409).
  If the first request crashed and never finished, the duplicate gets
  `request_outcome_unknown` after 5 minutes: inspect the resource, then use a new key.
  Nothing is retried automatically, because a gateway or mail side effect may have happened.
- Server errors (5xx) reported by the services release the key, so the same key may retry.
- `POST /bookings/{id}/payments` also derives the service-level `idempotency_key` from
  the header unless the body supplies one.
- Records are kept for 30 days; stored responses (which can include payment links)
  live in `vstrb_api_requests`.

### Audit

Every mutating call, including denied, conflicting and replayed ones, is written to
`vstrb_api_audit`: request ID, actor, operation, resource, idempotency key, HTTP status,
error code, replay flag, IP and time. Request bodies and guest data are not stored.
Reads are not audited. The table has no retention job or admin screen yet.

### Not included

Rate limiting (use the web server/WAF), guest registration, rate/pricing administration,
hard deletion, standalone/manual refund operations and automatic balance collection are not
exposed. Policy-driven Stripe refunds run only as part of cancellation when enabled in the
admin. Hosts that terminate TLS elsewhere must forward the HTTPS indication to WordPress.

## Verification

```text
php devtools/verify_booking_service.php
php devtools/verify_price_offer_email.php
docker compose -p vstrb-service-tests -f devtools/compose-reservation-tests.yml run --rm tests  # reservation, payment and API suites
docker compose -p vstrb-service-tests -f devtools/compose-reservation-tests.yml down --volumes
```

The PHP fixtures execute the actual methods with deterministic WordPress/database fixtures,
including price and stay validation, CAPTCHA, signed/required consent checks,
permission isolation, rollback on a competing night lock, notifications, cash
payments and deposit schedules. It does not run a browser, real MariaDB
transactions, email delivery or a real payment gateway. The isolated compose
test additionally loads actual WordPress, initializes real MariaDB tables and
checks scoped reads/writes, transaction rollback, cancellation/restoration,
discounted email rendering, financial updates and existing admin POST adapters.
The payment suite additionally checks partial/full receipts, overpayments,
currency conversion, invoice settlement, duplicate/invalid provider notifications,
checkout reuse/repricing, opted-in balance collection, timeout handling and cash creation.
It uses a disposable database on tmpfs, captures mail, blocks external HTTP and
never mounts the development/live WordPress data volumes. Browser interaction,
real email delivery and real payment gateways require separate verification.
The API suite authenticates with real Application Passwords and drives the REST routes: scope and
permission isolation, replay of creation/sending/payments, key reuse and in-flight conflicts,
common errors and audit rows.
