=== Vachr Short-Term Rental Reservations ===
Contributors: chuckumi
Tags: booking, rental, calendar, ical, reservation
Requires at least: 5.0
Tested up to: 7.0
Requires PHP: 7.2
Stable tag: 2.0.17
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A professional short-term rental booking engine for WordPress with two-way iCal synchronization.

== Description ==

The **Vachr Short-Term Rental Reservations** is the ultimate, all-in-one booking and management solution for WordPress, designed specifically for property owners and managers who need full control without complexity. It transforms your WordPress site into a professional rental platform for apartments, vacation homes, or rooms, offering everything you need for effortless property management in one place.

[youtube https://www.youtube.com/watch?v=ss2JD-JexpM]
Video tutorial: https://www.youtube.com/watch?v=ss2JD-JexpM
*Watch this video to see how to manage and use the system.*

This plugin is a complete powerhouse that handles everything from initial booking to guest registration. It features a highly flexible pricing engine for creating complex discounts and seasonal rates, fully customizable registration forms with custom fields, and the ability to offer additional services with their own pricing. The entire system is translatable and allows you to tailor the visual appearance of your forms to perfectly match your website's brand.

This plugin is completely free to use. However, if you find it helpful and would like to support its further development, any small donation (even just a few Euros) is greatly appreciated. Your support will help me implement upcoming features and improvements. You can manage an unlimited number of apartments, everything is fully translatable, and it offers all the essential tools without limitations. I use it myself and can personally vouch for its reliability and effectiveness.

Need help with setup? I offer one-time WordPress setup for short-term rentals, including connection to Booking.com, Airbnb, and more for 100 EUR, plus optional yearly light support for 20 EUR.

= Key Advantages =
* **Ultimate All-in-One Tool:** Manage everything from bookings and pricing to guest registration and custom services in one intuitive interface.
* **Flexible Discounts & Pricing:** Create advanced seasonal pricing, weekend rates, and dynamic discounts based on stay duration or specific conditions.
* **Rental Season Control:** Close apartments for exact date ranges, recurring months, or recurring day ranges when the property is not available.
* **Online Payments & Flexible Checkout:** Accept online card payments via Stripe or Mollie, and optionally enable bank transfer or cash payment methods.
* **Czech QR Payments:** Show a local SPD QR payment code for CZK bank transfers, Czech invoices, and price offers when the supplier account uses a CZ IBAN.
* **Invoices & Transactions:** Keep payment records, invoice numbers, billing details, payment status, and paid timestamps connected to each booking.
* **Custom Registration Forms:** Build your own registration forms with custom fields to collect exactly the guest data you need.
* **Guest Registration Matching:** Link guest registrations to bookings, review unpaired records, and correct the apartment or booking assignment from the admin panel.
* **Custom Services with Pricing:** Offer and manage additional services (like cleaning, breakfast, or bike rentals) with their own configurable prices.
* **Translatable Apartment Amenities:** Manage a reusable amenities catalog (Wi-Fi, Netflix, parking, wellness, kitchen equipment, safety items, and more) and assign amenities per apartment.
* **Multilingual Apartment Content:** Manage reusable templates for apartment descriptions, amenities, and arrival instructions, with per-apartment overrides.
* **Automated Arrival Instructions:** Send arrival instructions to confirmed guests a configurable number of days before check-in.
* **Staff Access Rules:** Send limited booking or registration details to cleaners and staff, and expose the same limited data through a password-protected page shortcode.
* **Total Visual Control:** Customize booking calendars and forms with a live desktop or mobile preview before publishing your changes.
* **Two-Way iCal Integration:** Automatic synchronization with major travel agencies (Airbnb, Booking.com, VRBO) to eliminate the risk of overbooking.
* **Fully Translatable:** Ready for international guests with multi-language support and easy translation management.
* **Lightweight & Fast:** Optimized for performance to ensure your site remains quick for visitors.
* **Google Vacation Rental SEO (Pro):** The optional Pro add-on generates editable `VacationRental` JSON-LD from apartment settings, including descriptions, photos, address, coordinates, capacity, amenities, pricing information, and other accommodation details.

== Screenshots ==

1. Frontend availability calendar.
2. Booking form - guest contact information.
3. Booking form - services and price overview.
4. Admin - Unit management and settings.
5. Admin - Rates and pricing engine configuration.
6. Admin - Apartment-specific services configuration.
7. Admin - Bookings overview from website and external channels (Booking.com, Airbnb, etc.).
8. Admin - Customizing the visual appearance of the calendar and forms.
9. Admin - Guest registration management for tourist tax records.
10. Admin - Advanced discounts and seasonal pricing rules.
11. Admin - Two-way iCal synchronization settings for external OTAs.
12. Admin - Global services and amenities management.
13. Public guest registration form for collecting tourist tax data.
14. Admin - Payment methods configuration.
15. Admin - Invoice management.
16. Booking form - payment options.
17. Hosted payment page via Stripe or Mollie.
18. Admin - Multilingual apartment content templates.
19. Admin - Apartment-specific arrival instructions and content overrides.

== Installation ==

[youtube https://www.youtube.com/watch?v=ss2JD-JexpM]
Video tutorial: https://www.youtube.com/watch?v=ss2JD-JexpM
*Watch this video to see how to manage and use the system.*

1. Upload the plugin files to the `/wp-content/plugins/vachr-short-term-rental-reservations` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress.
3. Go to the 'Apartments' menu to create your first rental unit.
4. Use the provided shortcodes to display the booking form or calendar on your pages.

== Frequently Asked Questions ==

= How do I display the booking form? =
Use the shortcode `[vstrb_booking_form unit="YOUR_ID"]`.

Optional parameters:

* `months="N"` - number of calendar months to display (default: `1`).
* `grid="N"` - number of month columns in the calendar grid (default: `1`).
* `currency="CODE"` - currency code used in the price breakdown (default: `EUR`).
* `language="CODE"` - two-letter language code (e.g. `cs`, `de`, `en`) used for services, contact field labels, and the price quote. If omitted, the language of the current page (reflected in the `<html lang>` attribute, set automatically by multilingual plugins) is used; the visitor's browser language serves as a last resort fallback.
* `enable_stripe="1"` - show card payment via Stripe. Configure Stripe keys and webhook secret in **Apartments -> Settings -> Payments & Invoices**.
* `enable_mollie="1"` - show card payment via Mollie. Configure the Mollie API key and use the displayed Mollie webhook URL in **Apartments -> Settings -> Payments & Invoices**.
* `enable_bank_transfer="1"` - show bank transfer payment. Configure default bank instructions in **Apartments -> Settings -> Payments & Invoices**, or translated per-apartment instructions in **Bookings -> Apartment Content**.
* `enable_cash="1"` - show cash payment.

Billing details in the booking form are optional for all payment methods. Guests can enable them with **Add Billing Details** when they need an invoice. Card and bank-transfer payments without billing details create only a payment record; bank-transfer instructions and Czech QR payments use the booking ID as the payment reference and variable symbol.
* `show_gender="0"` - hide the gender field (shown by default).
* `show_country="1"` - show an optional ISO 3166-1 country selector (hidden by default).
* `show_children="0"` - hide the children field and use one combined guest count instead. Adults and children are shown separately by default; capacity and prices use their combined total.
* `country="CZ"` - preselect an ISO 3166-1 country. If omitted, the form detects it from the shortcode or page language.

Example: `[vstrb_booking_form unit="YOUR_ID" language="de" show_gender="0" show_country="1" country="DE"]`

Payment example with Mollie and bank transfer:
`[vstrb_booking_form unit="YOUR_ID" enable_mollie="1" enable_bank_transfer="1" enable_cash="1"]`

Payment example with all payment methods:
`[vstrb_booking_form unit="YOUR_ID" enable_stripe="1" enable_mollie="1" enable_bank_transfer="1" enable_cash="1"]`

= How do I enable Mollie payments? =
1. Go to **Apartments -> Settings -> Payments & Invoices**.
2. Enter your Mollie API key (`test_...` or `live_...`).
3. Copy the displayed **Mollie Webhook URL** into your Mollie dashboard webhook settings.
4. Add `enable_mollie="1"` to your booking form shortcode.

Example: `[vstrb_booking_form unit="YOUR_ID" enable_mollie="1"]`

= How do I display the availability calendar? =
Use the shortcode `[vstrb_availability_calendar unit="YOUR_ID" months="3"]`.

= How do I collect guest registration data (e.g. from Booking.com guests)? =
Use the shortcode `[vstrb_guest_registration unit="YOUR_ID"]` on any page. Share the link with your guest - they fill in their personal details without needing to register. Submitted data is saved to the database and sent by email to both the admin and the guest. You can review all registrations under **Bookings -> Guest Registrations** in the admin panel.

If the registration link contains a specific apartment (`unit`), that apartment is kept as the primary assignment. The plugin then tries to link the registration to a matching booking for the same apartment and stay dates. When the apartment is not known and there is exactly one matching booking for the submitted stay dates, the registration can be linked automatically to that booking. If the match is not clear, you can manually pair or unpair the registration group in the admin panel.

The Guest Registrations admin screen includes filters for apartment, booking source, stay date range, guest/email/reference search, booking ID, and linked or unlinked registration groups. You can also change the apartment for a whole registration group when a guest submitted the form under the wrong apartment.

Optional parameters:

* `title="TEXT"` - custom heading displayed above the form. If omitted, the apartment name is used as the heading.
* `language="LOCALE"` - locale code (e.g. `cs_CZ`, `de_DE`, `en_US`) to render the form labels in a specific language. If omitted, the current site language is used.
* `param="accommodation"` - resolve the apartment from a URL parameter instead of a fixed `unit` ID. This is useful for Booking.com links with `[PROPERTY_NAME]`.
* `match="contains"` - allow one unique partial match when Booking.com sends a longer or shorter property name.
* `fallback="TEXT"` - text shown when no unique apartment is matched.

Example: `[vstrb_guest_registration unit="YOUR_ID" title="Apartment Modry Dum" language="cs_CZ"]`

Booking.com example page shortcode:
`[vstrb_guest_registration param="accommodation" language="en_US" fallback="Accommodation not found. Please contact us."]`

Booking.com message URL:
`https://example.com/accommodation-registration-tourist-tax/?accommodation=[PROPERTY_NAME]&source=booking_com`

Add the exact Booking.com property name to **External accommodation names / aliases** in the matching apartment editor. One alias per line is supported. Matching ignores case, accents, and extra punctuation.

= How do I manage multilingual apartment descriptions, amenities, arrival instructions, and bank transfer instructions? =
Create reusable content templates under **Bookings -> Apartment Content**. Each template can contain translated apartment descriptions, amenities text, arrival instructions, and bank transfer payment instructions for the languages configured in **Bookings -> Settings**.

Then open an apartment and use the **Guest-facing Apartment Content** section in the apartment details. You can assign a template and optionally override any language directly for that apartment.

Template texts support placeholders in double braces. Built-in placeholders include:

* `{{apartment_name}}`
* `{{apartment_id}}`
* `{{site_name}}`
* `{{checkin_time}}`
* `{{checkout_time}}`
* `{{capacity}}`
* `{{booking_id}}` - available in arrival instruction emails.
* `{{guest_name}}` - available in arrival instruction emails.
* `{{date_from}}` and `{{date_to}}` - available in arrival instruction emails.

Bank transfer templates additionally support:

* `{{iban}}` - the supplier account in international IBAN format.
* `{{account_number}}` and `{{bank_account}}` - the domestic account number. A Czech IBAN is converted to formats such as `19-2000145399/0800`.
* `{{account_country}}` - the two-letter IBAN country code, for example `CZ`.
* `{{invoice_number}}` - the generated invoice number.
* `{{variable_symbol}}` - digits extracted from the invoice number, limited to the last 10 digits.
* `{{payment_reference}}` - the full invoice number used as the payment reference.
* `{{payment_amount}}` and `{{payment_amount_due}}` - the amount to pay.
* `{{payment_currency}}` - the payment currency, for example `CZK`.
* `{{amount}}` and `{{currency}}` - short aliases for the payment amount and currency.

Example bank transfer template:

`
Amount: {{payment_amount}} {{payment_currency}}
IBAN: {{iban}}
Variable symbol: {{variable_symbol}}
Reference: {{payment_reference}}
`

Bank transfer callbacks use the generic **Bank Notify URL** from settings. The endpoint accepts JSON, form-encoded payloads, and simple XML bodies. It recognizes common wrapper keys such as `transaction`, `payment`, `data`, `entry`, or `accountStatement`, and common aliases:

* token: `token`, `webhook_token`, `secret`, `shared_secret`, `api_key`, or the `X-VSTRB-Token`, `X-Webhook-Token`, or `Authorization: Bearer ...` header.
* booking: `booking_id`, `bookingId`, `reservation_id`, or `order_id`.
* invoice: `invoice_number`, `invoiceNumber`, `invoice_no`, `invoice`, or `bill_number`.
* reference / variable symbol: `reference`, `payment_reference`, `variable_symbol`, `variableSymbol`, `vs`, `transaction_id`, `bank_reference`, `endToEndId`, `remittanceInformation`, `message`, `note`, or `userIdentification`.
* amount and currency: `amount`, `value`, `transaction_amount`, `castka`, `sum`, `currency`, `ccy`, or `mena`.

The plugin matches payments by booking ID first, then invoice number, then exact reference/variable-symbol match against stored payment references or invoice numbers. It does not connect directly to a specific bank API by itself; a bank export, external automation, or middleware can call the endpoint in one of the supported shapes.

You can also define custom placeholders in the apartment editor, for example `door_pin`, `wifi_password`, or `parking_note`. Custom placeholders can have one global value or language-specific values. Use them as `{{door_pin}}` or with a fallback like `{{door_pin|provided before arrival}}`.

Example: door PIN and Wi-Fi password

1. Open **Apartments -> Edit Apartment**.
2. In **Guest-facing Apartment Content -> Template Placeholders**, add:
   * Key: `door_pin`
   * Global value: `123456`
3. Add another placeholder:
   * Key: `wifi_password`
   * Global value: `MySecureWifiPassword`
4. Use these placeholders in an arrival instruction template:

`
Your apartment is {{apartment_name}}.
Check-in is possible from {{checkin_time}}.
The entrance door PIN is {{door_pin}}.
The Wi-Fi password is {{wifi_password}}.
`

Example: translated custom placeholder

If a placeholder contains text that should be translated, fill the language-specific values:

* Key: `parking_note`
* Global value: `Parking is available behind the house.`
* CS value: `Parkovani je mozne za domem.`
* DE value: `Parken ist hinter dem Haus moeglich.`

Then use it in a template:

`
{{parking_note}}
`

When the content is displayed or emailed in Czech, the CS value is used. In German, the DE value is used. If no matching language value exists, the global value is used.

Example: fallback text when a value is missing

`
Door PIN: {{door_pin|provided before arrival}}
`

If `door_pin` is empty, the guest will see `provided before arrival` instead of a blank value.

You can display the saved content with these shortcodes:

* `[vstrb_unit_description unit="YOUR_ID" language="cs"]`
* `[vstrb_unit_amenity_list unit="YOUR_ID" language="cs"]`
* `[vstrb_unit_arrival_instructions unit="YOUR_ID" language="cs"]`
* `[vstrb_unit_arrival_instructions_by_code param="unit_code" language="cs"]`
* `[vstrb_unit_arrival_instructions_by_name param="accommodation" language="cs"]`
* `[vstrb_unit_arrival_instructions_by_reservation]`

If the `language` attribute is omitted, the site language is used. Apartment-specific text has priority over the selected template.

To show arrival instructions without exposing an internal apartment ID, prefer `[vstrb_unit_arrival_instructions_by_code]`. Set a **Public apartment code** in the apartment editor and put that code into the external channel link. This is more reliable than matching a name sent by Booking.com, Airbnb, or another channel.

Example page shortcode:
`[vstrb_unit_arrival_instructions_by_code param="unit_code" language="cs" fallback="Accommodation not found. Please contact us."]`

Example guest URL:
`https://example.com/arrival/?unit_code=blue-house`

If an external channel can only send the accommodation name, use `[vstrb_unit_arrival_instructions_by_name]` and add the exact channel-specific names to **External accommodation names / aliases** in the apartment editor. The shortcode matches the URL value against the apartment title and these aliases. Matching ignores case, accents, and extra punctuation.

Optional parameters:

* `param="NAME"` - GET parameter containing the public code or accommodation name. Defaults: `unit_code` for the code shortcode, `unit_name` for the name shortcode.
* `code="TEXT"` - use a fixed public apartment code instead of a GET parameter, useful for testing.
* `name="TEXT"` - use a fixed accommodation name or alias instead of a GET parameter, useful for testing.
* `match="exact"` - default exact normalized title match.
* `match="contains"` - name shortcode only: allow one unique partial match when an external channel sends a longer or shorter name.
* `show_title="1"` - show the matched apartment title above the instructions.
* `fallback="TEXT"` - text shown when no unique apartment is matched.

= How do automated arrival instruction emails work? =
In the apartment editor, enable **Email arrival instructions automatically before check-in** and set **Send days before arrival**.

The daily WordPress cron checks confirmed bookings with a customer email address. If arrival instructions exist for the apartment, the guest receives an email with the apartment description, amenities, and arrival instructions in the saved booking language when available. Each booking is marked after sending so the instructions are not sent repeatedly.

To display arrival instructions by matching a guest stay, use:
`[vstrb_unit_arrival_instructions_by_reservation]`

The shortcode reads arrival date, departure date, first name, and last name from URL parameters. It accepts ISO dates and common local numeric date formats such as `2026-06-01`, `1.6.2026`, `01/06/2026`, and `06/01/2026`; ambiguous formats are tried against stored reservations without converting through UTC. It first tries to find one apartment by stay dates only. If multiple apartments match the same dates, it narrows the result by both guest names, then by last name only, then by first name only. Name matching ignores accents and letter case. If no unique match is found, it displays the first apartment with available instructions in alphabetical order.

Example page shortcode:
`[vstrb_unit_arrival_instructions_by_reservation date_from_param="checkin" date_to_param="checkout" first_name_param="guest_first_name" last_name_param="guest_last_name" language="cs" available_days_before="1" unavailable_text="Arrival instructions are not available yet." fallback="Arrival instructions are not available. Please contact us."]`

Example guest URL, password: `testtest`:
`https://vachr.cz/apartment-1-demo-pin/?checkin=2026-06-23&checkout=25.6.2026&guest_first_name=Jan&guest_last_name=Novak`

Optional parameters:

* `unit="ID"` - limit matching to one apartment, useful when date combinations may repeat across apartments.
* `date_from_param="date_from"` - URL parameter containing arrival.
* `date_to_param="date_to"` - URL parameter containing departure.
* `first_name_param="first_name"` - URL parameter containing first name.
* `last_name_param="last_name"` - URL parameter containing last name.
* `date_from="YYYY-MM-DD"` - fixed arrival date instead of a URL parameter.
* `date_to="YYYY-MM-DD"` - fixed departure date instead of a URL parameter.
* `first_name="TEXT"` - fixed first name instead of a URL parameter.
* `last_name="TEXT"` - fixed last name instead of a URL parameter.
* `language="cs"` - language used for apartment instructions.
* `show_title="1"` - show the matched or fallback apartment title above the instructions.
* `fallback="TEXT"` - text shown when no apartment has arrival instructions.
* `available_days_before="1"` - how many days before arrival the instructions may be shown. Default: `1`. Use `0` to show them only on the arrival day.
* `unavailable_text="TEXT"` - text shown when the guest opens the page too early. If omitted, a translated default message is shown.

= Can I pre-fill the guest registration form from a URL? =
Yes. The `[vstrb_guest_registration]` shortcode reads the following GET parameters and pre-fills the corresponding form fields:

* `date_from` - check-in date (format: `YYYY-MM-DD`)
* `date_to` - check-out date (format: `YYYY-MM-DD`)
* `first_name` - guest's first name (pre-fills the first guest block)
* `last_name` - guest's last name (pre-fills the first guest block)
* `source` - booking source; accepted values: `booking_com`, `airbnb`, `vrbo`, `expedia`, `direct`, `other`
* `booking_ref` - booking reference number
* `accommodation` - external accommodation name used to resolve the apartment when `[vstrb_guest_registration param="accommodation"]` is used

Example URL:
`https://bayernrelax.eu/en/accommodation-instructions/?accommodation=[PROPERTY_NAME]&date_from=2026-07-01&date_to=2026-07-07&first_name=John&last_name=Doe&source=booking_com&booking_ref=1234567890`

This is useful when sending a registration link directly from a booking confirmation email.

= How do admin price offers work for imported reservations? =

Open **Bookings**, click **Offer** on any reservation, and use the **Price offer** panel. The plugin calculates the price from the current reservation unit, dates, guest count, services, seasonal rates, discounts, surcharges, and refundable deposit settings.

You can add a one-time manual discount as a fixed amount or percentage. The generated result is saved back to the booking total and into the booking price breakdown, so notification emails and admin details show the same final amount.

For imported iCal reservations from e-chalupy.cz, Booking.com, Airbnb, and similar channels, the guest email is often not stored as the booking customer email. In that case you can enter any recipient in **Send offer to email**. If the iCal description contains an email address, the field is prefilled automatically.

Each offer also has a private public link in **Public price offer link**. Copy that URL and send it manually through any channel. The link uses a random token and displays only the price offer page for that booking.

The email sent from the price offer panel includes the offer summary and the same public price offer link.

= How do I show limited booking details to cleaners or staff? =
Go to **Apartments -> Settings -> Notifications** and add one staff access rule per line:

`
cleaner@example.com|unit,dates,guests|departure|cs_CZ|1
reception@example.com|unit,dates,guests,contact|arrival|de_DE|3
manager@example.com|all|all|en_US|1
`

The format is `email|fields|events|language|days_before`.

The fields part controls visible information in staff emails and the staff frontend shortcode. The events part controls which staff emails are sent. The optional language part controls the language of staff emails for that address; use locale codes such as `cs_CZ`, `de_DE`, or `en_US`. If it is omitted, the site language is used. The optional days_before part controls how many days before an arrival or departure reminder is sent. Use `0` for the same day, `1` for one day before, `3` for three days before, etc. If you want days_before without a language, use either `email|fields|events||3` or the shorthand `email|fields|events|3`.

Available fields:

* `unit` - apartment name.
* `dates` - stay dates.
* `guests` - guest count.
* `status` - booking status.
* `source` - booking source.
* `customer` - customer name.
* `contact` - customer email and phone.
* `price` - booking total and currency.
* `note` - booking note.
* `booking_reference` - external booking reference on guest registrations.
* `guest_names` - names submitted in guest registrations.
* `all` - allow all fields.

Available events:

* `new_booking` - email when a new booking is created.
* `registration` - email when guest registration details are submitted.
* `arrival` - email before check-in, using the rule's days_before value.
* `departure` - email before checkout, using the rule's days_before value.
* `ical_cancelled` - email when a future imported iCal reservation disappears from its source feed and is treated as cancelled.
* `all` - receive all staff emails.

For a cleaner who should not see prices or guest contact details and should only receive checkout reminders, use:

`
cleaner@example.com|unit,dates,guests|departure|cs_CZ|1
`

For a reception or handover person who should only receive arrival reminders, use:

`
reception@example.com|unit,dates,guests,contact|arrival|de_DE|3
`

Then create a WordPress page or post, optionally protect it with a WordPress password, and add:

`
[vstrb_staff_bookings email="cleaner@example.com" days="30"]
`

Optional shortcode parameters:

* `email="EMAIL"` - staff rule to use.
* `days="N"` - number of upcoming days to display (default: `30`).
* `unit="ID"` - limit to one apartment.
* `limit="N"` - maximum number of bookings (default: `50`).
* `include_registrations="0"` - hide guest registration groups.
* `status="all"` - include cancelled and blocked bookings too.

= How can AI posts be generated automatically? =
Open **Bookings -> AI Post Generator** and use **Scheduled AI generation profiles**. Each profile can have its own source URLs, pasted source text, or an AI research prompt built from location, radius, date range, event types, source-link rules, and extra instructions. Profiles also include languages, category, draft/publish status, notification email, and daily, every-2-days, every-3-days, weekly, or monthly schedule with a selected time.

WordPress cron runs enabled profiles automatically. After each run, the configured notification email receives a summary telling whether new drafts are ready, posts were published, or errors occurred. The processed-source history is reused, so the same source is not generated repeatedly.

= Can I add Google Vacation Rental structured data? =
Yes, with the optional **Vachr Short-Term Rental Reservations Pro** add-on. Open **Bookings -> Google SEO Data**, select an apartment, and generate editable `VacationRental` JSON-LD from its existing settings.

The generator reuses the apartment name, description or content template, capacity, check-in and check-out times, base price, currency, featured image, and amenities. You can then complete the address, coordinates, room details, floor size, languages, ratings, reviews, and at least eight accommodation photos.

Place the generated structured data on the public apartment detail page with:

`[vstrb_vacation_rental_schema unit="YOUR_ID"]`

Structured data helps search engines understand the accommodation, but Google does not guarantee a rich result. Displaying live prices and availability in Google Vacation Rentals requires a separate Google Hotel Center integration.

== Changelog ==

= 2.0.17 =
* Fixed iCal import safety so HTTP errors, invalid calendar responses, or empty parsed feeds do not remove existing imported reservations.
* Changed iCal cancellation cleanup to mark missing imported reservations as cancelled first, then permanently delete only old unlinked cancelled records after a retention period.

= 2.0.16 =
* Added a separate iCal export URL for direct booking-system reservations only, excluding imported external iCal blocks.

= 2.0.15 =
* Added an admin extension hook for booking row actions so Pro modules can add booking-specific invoice actions.
* Added a public admin helper for issuing an invoice for an existing booking through the invoicing workflow.

= 2.0.14 =
* Fixed an incomplete 2.0.12 package: bundled the previously missing payment QR and country-list files (`includes/payment-qr.php`, `includes/countries.php`, `assets/payment-qr.js`) and the `assets/vendor` libraries (tom-select, qrcodejs) that the plugin requires.
* Added translations

= 2.0.12 =
* Added an isolated live preview to the Styling administration page.
* Styling changes are now previewed immediately without affecting the published booking calendar or form until they are saved.
* Added desktop and mobile preview widths.
* The preview includes representative available, occupied, selected, check-in, check-out, discount, and surcharge calendar states.
* Added live previews for calendar colors, typography, headings, price badges, form background, maximum width, and booking button styling.
* Added preview support for an external custom CSS URL when Custom CSS mode is enabled.

= 2.0.10 =
* Fixed missing QR code rendering after a frontend bank-transfer booking by always loading the QR scripts with the booking form.

= 2.0.9 =
* Matched payment and optional billing labels to the booking form font across WordPress themes.

= 2.0.8 =
* Made billing details optional for card, bank-transfer, and cash payments.
* Added an explicit **Add Billing Details** checkbox to the booking form and issue an invoice only when selected.
* Kept bank-transfer instructions, Czech QR payments, and payment matching available without an invoice by using the booking ID as the payment reference.

= 2.0.7 =
* Fixed the searchable country selector border color so it matches the other booking form fields.

= 2.0.6 =
* Fixed theme conflicts that could expose a black border around the searchable country selector.
* Limited the country field to a standard half-row width on desktop while keeping it full-width on mobile.

= 2.0.5 =
* Matched the searchable country dropdown width, typography, borders, spacing, and focus state to the other booking form fields.

= 2.0.4 =
* Added an ISO 3166-1 country selector to the optional booking country field.
* Added country preselection through the `country` shortcode attribute or the current form/page language.
* Added an integrated searchable country dropdown with search by localized name or ISO code.
* Added an optional children field; apartment capacity and per-person pricing use adults plus children.
* Added dedicated adults, children, and customer country columns to the bookings database table.

= 2.0.3 =
* Limited booking form guest counts to each apartment's configured capacity.
* Added booking form shortcode options to hide gender and show a country field.

= 2.0.2 =
* Added public documentation for the optional Pro Google Vacation Rental SEO generator and its `[vstrb_vacation_rental_schema]` shortcode.
* Added Czech SPD QR payment codes for CZK bank transfers, printable invoices, and public price offers when the supplier uses a Czech IBAN.
* Renamed the supplier bank account setting to IBAN and added localized guidance explaining Czech QR payment support.
* Added bank payment template placeholders for IBAN, domestic account number, account country, amount, currency, invoice number, variable symbol, and payment reference.
* Added automatic conversion of Czech IBAN accounts to domestic account format for `{{account_number}}` and `{{bank_account}}`.
* Updated the template editor guidance, bundled translations, and payment documentation.

= 2.0.1 =
* Added localized Pro feature descriptions in the free plugin admin screen.
* Added localized Pro information links for Czech and German sites, with English as the default fallback.

= 2.0.0 =
* Added an AI Post Generator for WordPress 7.0+ AI Client: create posts from source URLs or pasted text, choose target languages, and avoid duplicate generation with a processed-source history table.
* Improved AI Post Generator compatibility by avoiding optional model parameters unsupported by some AI providers.
* Reduced AI prompt size and increased the OpenAI HTTP timeout for generated posts.
* Added multi-item extraction for RSS/Atom feeds, pages with article blocks, and same-site article listings.
* Added per-connector preferred model selection with provider pricing notes for the AI Post Generator.
* Added content-purpose prompt presets so event pages can create posts only from concrete events instead of summarizing the whole website.
* Added category selection for posts created by the AI Post Generator.
* Added scheduled AI generation profiles with independent daily, every-2-days, every-3-days, weekly, or monthly cron timing and completion emails.
* Added custom prompt instructions for manual and scheduled AI post generation.
* Added AI research prompt generation so profiles can create a post from one concrete AI-selected event without requiring source URLs or pasted text.
* Added AI research prompt fields and a final prompt preview so site owners can fill simple parameters instead of writing prompts from scratch.

= 1.9.29 =
* Fixed translations

= 1.9.28 =
* Added per-invoice language overrides so each saved invoice can be printed in a different language.

= 1.9.27 =
* Added universal supplier billing settings for invoices, including configurable country/region and tax ID labels.
* Added a separate invoice language setting for printable invoice pages and PDF output.
* Added printable invoice pages for saved invoice records with browser PDF saving support.
* Updated bundled translations for invoice supplier and PDF actions.

= 1.9.26 =
* Fixed staff arrival/departure reminders for imported iCal bookings saved as blocked reservations.
* Added an admin test form for sending staff notification emails from a single rule string.

= 1.9.25 =
* Fixed guest registration booking matching so registrations can be linked to the only matching booking by stay dates even when the submitted apartment is not the correct one.
* Added admin controls to change the apartment for a guest registration group and pair it with bookings from other apartments.
* Added Guest Registrations admin filters for apartment, source, stay dates, guest/email/reference search, booking ID, and linked/unlinked status.

= 1.9.24 =
* feat: Add logic to skip importing unavailable Airbnb events
* feat: Update invoice number format to remove prefix and improve consistency
* feat: Remove price offer URL from email and update translations for payment details inclusion
* feat: Add invoice number generation and payment details inclusion for price offers
* chore: Bump version to 1.9.21 in readme and main plugin file

= 1.9.20 =
* Fixed shortcode language handling so booking form labels, calendar labels, services, price breakdowns, and frontend messages consistently follow the `language` attribute.
* Fixed admin service lists to display service name translations for the current admin language, with fallback translations for default seeded services.
* Fixed customer email language handling and plain-text price formatting so localized messages do not mix languages or show escaped `&nbsp;` entities.

= 1.9.19 =
* Added `[vstrb_unit_arrival_instructions_by_reservation]` for displaying apartment arrival instructions by matching stay dates and guest name against bookings and linked guest registrations.
* Added local numeric date parsing for Booking.com-style URL parameters without UTC day shifts.
* Added cascaded matching: dates first, then both guest names, then last name, then first name, with accent-insensitive and case-insensitive name comparison.
* Added `available_days_before` and `unavailable_text` controls for reservation-matched arrival instructions.
* Added alphabetical fallback to the first apartment with arrival instructions when no unique reservation or registration match is found.

= 1.9.18 =
* Reserved release.

= 1.9.17 =
* Fixed iCal cleanup for e-chalupy imports stored under legacy provider source variants.
* Removed stale imported blocks whose stay has not ended yet when they disappear from the source feed.
* Improved the manual iCal import page so import results and feed timestamps are shown immediately after running an import.

= 1.9.16 =
* Fixed iCal cleanup for legacy imported blocks stored as `ical_other` after provider normalization.

= 1.9.15 =
* Added a translatable apartment amenities catalog with per-apartment amenity selection.
* Expanded the default amenities catalog with TV, streaming platforms, game consoles, balcony, terrace, pool, sauna, parking, accessibility, family, kitchen, bathroom, safety, and outdoor equipment.
* Added `[vstrb_unit_amenity_list]` for displaying translated apartment amenities.
* Removed the legacy `[vstrb_unit_amenities]` shortcode from the public shortcode list.

= 1.9.14 =
* Added email notifications when a future imported iCal reservation disappears from the source feed and is treated as cancelled.
* Added the `ical_cancelled` staff notification event and updated bundled translations.

= 1.9.13 =
* Added manual recipient email support for admin price offers, useful for imported iCal reservations where the channel email is not saved as the customer email.
* Added private public price offer links with token-based access so admins can copy and send a standalone offer page.
* Expanded readme documentation for admin price offers, imported reservations, manual discounts, email sending, and public offer links.

= 1.9.12 =
* Added admin price offers for reservations, including automatic price generation, one-time manual discounts, saving the offer total, and emailing the offer to the guest.

= 1.9.10 =
* Improved WordPress.org Plugin Check compliance for staff booking shortcodes, translation comments, input sanitization, and plugin textdomain loading.

= 1.9.9 =
* Preserved URL query parameters after submitting a WordPress password-protected page password.

= 1.9.8 =
* Added `[vstrb_unit_arrival_instructions_by_code]` shortcode for showing arrival instructions via a stable public apartment code.
* Added external accommodation name aliases for `[vstrb_unit_arrival_instructions_by_name]`.
* Added `[vstrb_guest_registration param="accommodation"]` support for resolving a Booking.com `[PROPERTY_NAME]` URL parameter to a WordPress apartment title or alias.

= 1.9.7 =
* Added `[vstrb_unit_arrival_instructions_by_name]` shortcode for showing arrival instructions by matching an accommodation name from a URL parameter to the apartment title.

= 1.9.6 =
* Added optional per-staff days-before scheduling for arrival and departure reminders using the `email|fields|events|language|days_before` rule format.
* Staff reminder send tracking is now stored per event and per email address so different staff rules can use different reminder timing.

= 1.9.5 =
* Added optional per-staff email language selection using the `email|fields|events|language` rule format.
* Updated bundled translations and documentation for staff notification language settings.

= 1.9.4 =
* Added per-staff notification event selection so each email can receive only new booking, registration, arrival, or departure notices.
* Added staff arrival reminders one day before check-in.

= 1.9.3 =
* Added automatic staff departure reminders one day before checkout, using the same per-email field permissions.

= 1.9.2 =
* Added staff access rules for per-email field permissions in booking and guest registration notifications.
* Added `[vstrb_staff_bookings]` shortcode for password-protected staff pages that respect the same per-email permissions.
* Added Czech and bundled translation updates for staff access settings and labels.

= 1.9.1 =
* Added apartment cloning - duplicate any apartment as a draft directly from the admin list.

= 1.9.0 =
* Added multilingual bank transfer instructions through Apartment Content templates and per-apartment overrides.
* Added tolerant bank payment notification matching for common JSON, form, and simple XML payload shapes.
* Added support for bank payment placeholders such as `{{invoice_number}}`, `{{payment_amount}}`, and `{{payment_currency}}`.

= 1.8.3 =
* Improved booking notification emails with the same detailed price breakdown shown in the frontend booking form.
* Stored a booking price snapshot for new direct bookings, including nights, accommodation, services, discounts, surcharges, refundable deposit, and final total.
* Filtered internal booking/payment/invoice metadata out of the custom contact fields section in notification emails.

= 1.8.2 =
* Added template placeholder support for multilingual apartment content and arrival instruction emails.
* Added built-in placeholders for apartment details, site name, booking details, guest name, and stay dates.
* Added apartment-level custom placeholders with global and language-specific values, useful for door PINs, Wi-Fi passwords, parking notes, and similar reusable details.

= 1.8.1 =
* Added reusable multilingual apartment content templates for descriptions, amenities, and arrival instructions.
* Added apartment-level multilingual overrides for descriptions, amenities, and arrival instructions.
* Added shortcodes for displaying apartment description, amenities, and arrival instructions on frontend pages.
* Added optional automated arrival instruction emails for confirmed bookings, configurable per apartment by number of days before check-in.
* Stored the booking form language with new direct bookings so arrival instruction emails can use the guest's language when available.

= 1.8.0 =
* Added extended card payment diagnostics for Stripe and Mollie payments, including gateway status, gateway payment status, payment method type, safe card details, and provider timestamps where available.
* Displayed extended payment details in the bookings list and Invoices & Transactions admin page.

= 1.7.9 =
* Fixed Mollie webhook handling for webhook test events such as `hook.ping`, returning HTTP 200 instead of treating event IDs as payment IDs.

= 1.7.8 =
* Fixed Mollie webhook route diagnostics by allowing GET checks on the webhook URL while keeping POST as the payment update handler.
* Removed duplicate REST route registration hook from the REST include file.

= 1.7.7 =
* Added weekday-based Rates & Discounts validity so prices, discounts, and surcharges can apply on selected days of the week.
* Added annual date/range validity for Rates & Discounts using yearless dates such as `1.5.`, `8.5.`, or `24.12.-26.12.` that repeat every year.

= 1.7.6 =
* Fixed weekend pricing rules so weekend discounts and surcharges apply only to Friday-to-Saturday and Saturday-to-Sunday nights, not Sunday-to-Monday.
* Updated the Rates & Discounts admin label to clarify that weekend pricing means weekend nights only.

= 1.7.5 =
* Fixed closed days to display as Closed/Zavřeno instead of Occupied/Obsazeno in the frontend calendar.
* Fixed closed-period calendar selection so closed days cannot be selected in the booking calendar.
* Added apartment closed-period rules for exact date ranges, recurring closed months, and recurring day ranges.
* Closed periods now appear as unavailable in the frontend calendar and block quote/booking submissions.

= 1.7.4 =
* Added global Rates & Discounts rules for all apartments, with apartment-specific matching rules taking precedence.
* Added rate enable/disable controls, cloning for rate groups, and an Always validity option.

= 1.7.3 =
* Fixed Rates & Discounts editing so updating an existing rate no longer duplicates currency values or applies the same discount multiple times.
* Added automatic cleanup for duplicate rate rows created by previous edits.
* Added setting **Include Refundable Deposit in Online Payment** to control whether refundable deposit is charged during online card payment.
* Improved stay adjustment flow and corrected refundable deposit placement in total calculations.
* Updated and standardized translation strings/quote formatting across all bundled language files.

= 1.7.2 =
* Added detailed discount and surcharge breakdown in frontend price summary, including full i18n support.
* Refactored pricing adjustment logic to clearly separate per-day and per-stay adjustments.
* Improved rates engine support for fixed amount and percentage discounts/surcharges applied per stay.

= 1.7.1 =
* Added refundable deposit support to booking flow, REST responses, and frontend quote display.
* Added/updated localization strings for refundable deposit labels across bundled language packs.

= 1.7.0 =
* Enhanced pricing calculations and discount breakdown handling in quote computation.

= 1.6.2 =
* Fixed months translations in admin rates.
* Fixed sanitization/unslashing in Rates admin save handler for `apply_mode`, `months_of_year`, `day_of_year_from`, and `day_of_year_to`.
* Fixed escaped output in Rates admin list (`date_scope`).
* Normalized line endings in `includes/shortcodes.php` to avoid mixed line-ending warnings.

= 1.6.1 =
* Improved calendar month navigation usability: previous/next month names are now displayed next to left/right arrow buttons.
* Fixed multi-month calendar navigation hint so the next arrow shows the month after the last visible month (e.g. with 3 visible months, the label points to month +4 from the first visible month).
* Added new recurring temporal scope modes for Rates & Discounts: Specific dates, Selected months every year, and Day-of-year range every year (1-366, including wrap-around ranges).
* Extended pricing engine matching to support month-based and day-of-year recurring rate application without yearly date reconfiguration.
* Added admin validation for new recurring modes (at least one month required, valid day-of-year range inputs).
* Fixed admin form validation issue (An invalid form control with name='date_to' is not focusable) when switching from date mode to recurring modes.
* Added localization strings for all newly introduced Rates & Discounts UI/error labels across all bundled language files.
* Fixed encoding inconsistencies in localization files that could display replacement characters in some editors/environments.
* Corrected missing diacritics and accented characters in multiple language packs (including cs_CZ, de_DE, es_ES, fr_FR, pl_PL, and pt_PT).
* Improved consistency of newly added payment and invoice translation strings across bundled .po files.

= 1.6.0 =
* Added online payments support with Stripe integration, including configurable Stripe keys, webhook secret, and optional success/cancel URLs.
* Added configurable payment methods in booking form shortcode: card (Stripe), bank transfer, and cash.
* Added payment return-state handling for successful/failed payment confirmations in the frontend booking flow.
* Added new **Invoices & Transactions** admin page for managing invoice and payment records.
* Added invoice editing tools in admin (status, number, amount, currency, paid timestamp, and billing fields).
* Added payment/invoice filtering in admin by status, method, and booking ID.
* Added one-click **Mark Paid** workflow with invoice matching and admin notices.
* Added optional auto-confirm booking behavior after successful payment matching.
* Extended settings with **Payments & Invoices** section, Stripe setup guide, bank transfer instructions, and callback token support.
* Added and updated localization strings for payment and invoice features across bundled language files.

= 1.5.5 =
* Extended guest registration form with optional billing details section (`Add Billing Details` button).
* Added billing fields storage for guest registration groups (`billing_name`, `company_id`, `vat_id`, billing address).
* Added `Edit contact` action in **Bookings -> Guest Registrations** to update shared contact and billing data for a whole registration group.
* Added `Edit guest` action in registration detail rows to update individual guest identity/document/address fields.
* Added `Print invoice` action for registration groups with a one-click printable invoice page.
* Extended Guest Registrations CSV export with billing columns.
* Added translation keys for all newly introduced billing/invoice/edit labels across all bundled language files and recompiled `.mo` files.

= 1.5.4 =
* Add offering details for WordPress setup
* Admin calendar booking form: CAPTCHA validation is now bypassed for users with `manage_options` to prevent `captcha_invalid` when creating bookings from wp-admin.
* Admin calendar booking form: minimum stay restriction is no longer enforced for users with `manage_options`, so admins can create manual short stays (e.g. 1 night) even if the apartment has a higher minimum.

= 1.5.3 =
* added missing translations

= 1.5.2 =
* fixed ical
* Fixed calendar nightly price preview to correctly use seasonal `replace` rates (for example `off_season`) instead of always falling back to apartment base price.
* Fixed calendar price preview for seasonal rates with `Min Nights > 1` so the expected seasonal nightly price is still shown in day cells.
* Improved rate calculation chaining: `replace` rate is now applied first and then matching discount/surcharge rate is applied on top (for example `1000` with `-10%` now shows `900`).
* Moved calendar discount highlighting from a global setting to per-rate control (`Highlight in calendar`) in **Rates & Discounts**.
* Added rates cache version invalidation on rate save/delete to ensure calendar reflects updated rate values immediately.
* Fixed rule precedence for overlapping `replace` rates: explicit finite date-window overrides (e.g. September/Autumn) now correctly take precedence over broad seasonal windows like `off_season`.
* Fixed calendar preview sorting when `Min Nights` is ignored: `min_nights` no longer incorrectly dominates rule ordering in day-cell price calculation.

= 1.5.1 =
* feat: Enhance iCal export functionality and improve price label localization
* update: Optimize calendar day cell layout and styling
* feat: Add `cal_only` mode for accurate surcharge and discount calculations
* update: Simplify plugin references and add styling enhancements with external link

= 1.5.0 =
* Added optional per-night price display directly in calendar day cells. Configure in **General Settings -> Calendar Price Display** (global default) or override per apartment in the apartment editor (Details metabox). Three modes: hidden (default), show nightly price, or show discount/surcharge delta only. For per-person pricing modes, the nightly price is calculated using the apartment's configured capacity. Rates with a minimum stay requirement higher than 1 night are excluded from the calendar display.
* Added minimum price support for calendars and new "from price" labels to clarify displayed pricing context.
* Added configurable styling options for calendar price badges, including badge background/text colors, badge size, discount strip color, surcharge strip color, and price-mode label color/size/style.
* Added bold and italic styling options for the calendar price-mode label.
* Added support for distinguishing discount and surcharge badges in calendar rendering.
* Improved diff price display in calendar and enhanced badge visibility/readability.
* Added localization strings for calendar price display settings.
* Added localization strings for pricing labels across all bundled language files.

= 1.4.9 =
* Fixed service names displaying in wrong language when using a multilingual plugin (e.g. Polylang): REST endpoints now correctly switch locale using the full locale code resolved via the active multilingual plugin.
* Replaced static CAPTCHA (`2 + 3`) with a server-signed dynamic math challenge (random addition or subtraction of small numbers). The correct answer is HMAC-signed with a 30-minute expiry - impossible to bypass by hardcoding the answer.

= 1.4.8 =
* Added `language` attribute to `[vstrb_booking_form]` shortcode - sets the locale for services, contact field labels, and price quote. Priority: shortcode attribute -> page language (`<html lang>`) -> visitor's browser language.
* Extended API requests to include locale data for services, contact fields, and price quote.

= 1.4.7 =
* Added new youtube video tutorial

= 1.4.6 =
* Fixed multi-month calendar grid rendering in frontend booking form/calendar.
* The `grid` shortcode attribute now consistently controls the number of month columns (e.g. `grid="1"` = one column).
* Reworked calendar month container layout to CSS Grid for predictable month alignment across breakpoints.

= 1.4.5 =
* Added booking edit mode in **Bookings** admin list.
* Internal bookings can now be edited fully (dates, guest/contact details, status, pricing fields, note, etc.).
* Imported iCal bookings are now protected and allow editing only of the internal note.
* Updating internal booking dates now safely rebuilds occupied-day locks and refreshes calendar cache.
* Added registration-to-booking linking for guest document registrations.
* Automatic booking pairing now runs on guest registration submit only when an exact 100% match is found.
* Added manual pairing/unpairing UI for registration groups in **Guest Registrations**.

= 1.4.4 =
* Minor changes

= 1.4.3 =
* Minor changes

= 1.4.2 =
* Reworked JavaScript output to follow WordPress enqueue best practices: removed inline `<script>` tags from PHP templates and moved logic to `wp_add_inline_script()` attached to enqueued plugin handles.
* Ensured admin assets are loaded not only on plugin submenu pages, but also on `vstrb_unit` edit/list screens (`edit.php`, `post.php`, `post-new.php`) where plugin JS is needed.
* Removed unnecessary `load_plugin_textdomain()` call for WordPress.org-hosted translation loading.
* Kept REST route `permission_callback` handling explicit and unchanged for intended public endpoints.
* Improved Plugin Check compatibility by normalizing line endings in core plugin files (`includes/shortcodes.php`, `includes/db.php`, `includes/admin.php`, `includes/cpt.php`).
* Refactored CPT POST array handling to use `filter_input()` helper access, reducing false-positive nonce warnings while keeping nonce validation in `save_meta()`.
* Security hardening: replaced non-sanitizing request reads with explicit sanitization/validation in admin and CPT input helpers (`get_param_*`, `request_param_int`, `post_array`, checkbox handling, and meta save processing).
* Security hardening: strengthened REST payload validation for JSON shape, dates (`YYYY-MM` / `YYYY-MM-DD`), currency codes, scalar text fields, and email addresses before processing or storage.
* Security hardening: improved output escaping of generated markup in admin/shortcodes (`wp_kses()` with allowed markup map) and escaped conditional CSS class output in calendar rendering.
* Security hardening: sanitized inline assets before enqueue (`wp_add_inline_script` / `wp_add_inline_style`) to prevent unsafe tag injection.
* iCal export endpoint now returns a proper `WP_REST_Response` with calendar headers instead of direct `echo` output.
* Email notification hardening: validate recipient addresses with `sanitize_email()` + `is_email()` and sanitize dynamic summary/meta text values.
* Normalized line endings in additional files flagged by Plugin Check (`includes/emails.php`, `includes/ical.php`, `includes/rest.php`).
* Synced `readme.txt` Stable tag with plugin version header (`1.4.2`).

= 1.4.0 =
* Project renamed from name Free Short-Term Rental Booking to Vachr Short-Term Rental Reservations 

= 1.3.5 =
* Guest Registrations admin table now groups multiple guests from the same stay into a single collapsible row. Click "Show guests" to expand and see individual guest details (name, date of birth, nationality, document, address).
* Added "Delete group" action to remove all guests belonging to the same registration group at once.
* If no booking reference is provided during guest registration, a unique internal reference is automatically generated (format: `VSTRB-{unit}-{date}-{random}`), ensuring guests submitted together are always correctly grouped.
* Fixed undefined array key warnings on fresh installations when visual settings have not been configured yet (`cal_date_size`, `cal_date_color`, `cal_lbl_size`, `cal_lbl_color`, `cal_h_size`, `cal_h_color`, `cal_h_align`, `frm_h_size`, `frm_h_color`).

= 1.3.4 =
* Added `title` attribute to `[vstrb_guest_registration]` shortcode - allows setting a custom heading above the form. Defaults to the apartment name.
* Added `language` attribute to `[vstrb_guest_registration]` shortcode - renders all form labels in the specified locale (e.g. `cs_CZ`, `de_DE`). Uses `switch_to_locale()` / `restore_current_locale()` so the rest of the page is unaffected.
* Updated Shortcode Guide in the Apartments admin list with documentation and an example for both new attributes.

= 1.3.3 =
* Replaced single "Permanent Address" field in guest registration form with three separate fields: Street, City, and Country.
* Added `street`, `city`, `state` columns to the guest registrations database table; existing installations are migrated automatically.
* Updated admin Guest Registrations table, notification emails, and all 11 language translations accordingly.

= 1.3.2 =
* Extended guest registration form: added Booking Source dropdown (Booking.com, Airbnb, VRBO, Expedia, Direct, Other) and Booking Reference number field.
* Form fields can be pre-filled via GET parameters (`date_from`, `date_to`, `first_name`, `last_name`, `source`, `booking_ref`) - useful for linking directly from booking confirmation emails.
* Source and booking reference are stored in the database, shown in the admin Guest Registrations table, and included in admin notification emails.

= 1.3.1 =
* Fixed guest registration form layout: corrected CSS container class, added `vstrb-field` flex styles and notice colours to `frontend.css`.
* Added full translations for guest registration feature in all 11 supported languages (cs_CZ, de_DE, es_ES, fr_FR, it_IT, ja, nl_NL, pl_PL, pt_PT, ru_RU, zh_CN).

= 1.3.0 =
* Added `[vstrb_guest_registration unit="ID"]` shortcode - a standalone registration form for guests who book through external channels (e.g. Booking.com). No WordPress account required.
* New database table `wp_vstrb_guest_registrations` stores: first name, last name, date of birth, permanent address, document type & number, nationality, accommodation dates, and email - linked to a specific apartment.
* Submitted registrations trigger automatic email notifications to both the admin and the guest.
* New admin page **Bookings -> Guest Registrations** with a filterable table overview and per-record delete action.

= 1.2.2 =
* Added `Available Languages` setting in General Settings (comma-separated language codes).
* Service translation fields and Contact Fields language selectors now use only languages configured in General Settings.
* Improved language-list consistency between settings validation and admin forms.

= 1.2.1 =
* Added surcharge operations (`Surcharge %` and `Surcharge $`) in Rates & Discounts.
* Added a `Single Night Only` rule so you can target one-night stays precisely.
* Extended live price breakdown with a dedicated surcharge line.
* Improved live price breakdown for services: each selected service is now shown on its own line with quantity, unit price, and line total.
* Added support for unlimited validity on rates and discounts with a new No end date option.

= 1.2.0 =
* Added minimum-stay discount tiers (e.g., weekly discounts), with longer stays taking precedence.
* Added a real-time price breakdown to the booking form so guests can see the final total before submitting.

= 1.1.1 =
* Fixed iCal date handling by properly applying time zones for DTSTART/DTEND and ensuring existing UID-matched imports update both booking ranges and occupied-day locks to prevent one-day discrepancies in the calendar.
* Improved iCal sync cleanup to remove only stale future imported blocked reservations (including cancellations from source channels) while preserving historical bookings.
* Fixed checkout/checkin design
* Update nonce handling in admin forms for improved security
* Set the backend bookings list to default Date From to today, include ongoing/future reservations (date_to >= today), and sort by start date ascending by default.
* Fixed iCal provider normalization so Airbnb calendar URLs are consistently detected and stored as airbnb (not other), including automatic migration of legacy

= 1.1.0 =
* Initial release on WordPress.org.


