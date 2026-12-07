<?php
/**
 * ISO 3166-1 alpha-2 country helpers.
 *
 * @package Vachr Short-Term Rental Reservations
 * @license GPLv2 or later
 */
if (!defined('ABSPATH')) exit;

final class VSTRB_Countries {
	private const ISO_CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS YE YT ZA ZM ZW';
	private const ENGLISH_NAMES = 'AD=Andorra|AE=United Arab Emirates|AF=Afghanistan|AG=Antigua & Barbuda|AI=Anguilla|AL=Albania|AM=Armenia|AO=Angola|AQ=Antarctica|AR=Argentina|AS=American Samoa|AT=Austria|AU=Australia|AW=Aruba|AX=Aland Islands|AZ=Azerbaijan|BA=Bosnia and Herzegovina|BB=Barbados|BD=Bangladesh|BE=Belgium|BF=Burkina Faso|BG=Bulgaria|BH=Bahrain|BI=Burundi|BJ=Benin|BL=St. Barthelemy|BM=Bermuda|BN=Brunei|BO=Bolivia|BQ=Bonaire, Sint Eustatius and Saba|BR=Brazil|BS=Bahamas|BT=Bhutan|BV=Bouvet Island|BW=Botswana|BY=Belarus|BZ=Belize|CA=Canada|CC=Cocos (Keeling) Islands|CD=Congo (DRC)|CF=Central African Republic|CG=Congo|CH=Switzerland|CI=Cote d Ivoire|CK=Cook Islands|CL=Chile|CM=Cameroon|CN=China|CO=Colombia|CR=Costa Rica|CU=Cuba|CV=Cabo Verde|CW=Curacao|CX=Christmas Island|CY=Cyprus|CZ=Czechia|DE=Germany|DJ=Djibouti|DK=Denmark|DM=Dominica|DO=Dominican Republic|DZ=Algeria|EC=Ecuador|EE=Estonia|EG=Egypt|EH=Western Sahara|ER=Eritrea|ES=Spain|ET=Ethiopia|FI=Finland|FJ=Fiji|FK=Falkland Islands|FM=Micronesia|FO=Faroe Islands|FR=France|GA=Gabon|GB=United Kingdom|GD=Grenada|GE=Georgia|GF=French Guiana|GG=Guernsey|GH=Ghana|GI=Gibraltar|GL=Greenland|GM=Gambia|GN=Guinea|GP=Guadeloupe|GQ=Equatorial Guinea|GR=Greece|GS=South Georgia & South Sandwich Islands|GT=Guatemala|GU=Guam|GW=Guinea-Bissau|GY=Guyana|HK=Hong Kong|HM=Heard & McDonald Islands|HN=Honduras|HR=Croatia|HT=Haiti|HU=Hungary|ID=Indonesia|IE=Ireland|IL=Israel|IM=Isle of Man|IN=India|IO=British Indian Ocean Territory|IQ=Iraq|IR=Iran|IS=Iceland|IT=Italy|JE=Jersey|JM=Jamaica|JO=Jordan|JP=Japan|KE=Kenya|KG=Kyrgyzstan|KH=Cambodia|KI=Kiribati|KM=Comoros|KN=St. Kitts & Nevis|KP=North Korea|KR=South Korea|KW=Kuwait|KY=Cayman Islands|KZ=Kazakhstan|LA=Laos|LB=Lebanon|LC=St. Lucia|LI=Liechtenstein|LK=Sri Lanka|LR=Liberia|LS=Lesotho|LT=Lithuania|LU=Luxembourg|LV=Latvia|LY=Libya|MA=Morocco|MC=Monaco|MD=Moldova|ME=Montenegro|MF=St. Martin|MG=Madagascar|MH=Marshall Islands|MK=North Macedonia|ML=Mali|MM=Myanmar|MN=Mongolia|MO=Macao|MP=Northern Mariana Islands|MQ=Martinique|MR=Mauritania|MS=Montserrat|MT=Malta|MU=Mauritius|MV=Maldives|MW=Malawi|MX=Mexico|MY=Malaysia|MZ=Mozambique|NA=Namibia|NC=New Caledonia|NE=Niger|NF=Norfolk Island|NG=Nigeria|NI=Nicaragua|NL=Netherlands|NO=Norway|NP=Nepal|NR=Nauru|NU=Niue|NZ=New Zealand|OM=Oman|PA=Panama|PE=Peru|PF=French Polynesia|PG=Papua New Guinea|PH=Philippines|PK=Pakistan|PL=Poland|PM=St. Pierre & Miquelon|PN=Pitcairn Islands|PR=Puerto Rico|PS=Palestine|PT=Portugal|PW=Palau|PY=Paraguay|QA=Qatar|RE=Reunion|RO=Romania|RS=Serbia|RU=Russia|RW=Rwanda|SA=Saudi Arabia|SB=Solomon Islands|SC=Seychelles|SD=Sudan|SE=Sweden|SG=Singapore|SH=St Helena, Ascension, Tristan da Cunha|SI=Slovenia|SJ=Svalbard & Jan Mayen|SK=Slovakia|SL=Sierra Leone|SM=San Marino|SN=Senegal|SO=Somalia|SR=Suriname|SS=South Sudan|ST=Sao Tome & Principe|SV=El Salvador|SX=Sint Maarten|SY=Syria|SZ=Eswatini|TC=Turks & Caicos Islands|TD=Chad|TF=French Southern Territories|TG=Togo|TH=Thailand|TJ=Tajikistan|TK=Tokelau|TL=Timor-Leste|TM=Turkmenistan|TN=Tunisia|TO=Tonga|TR=Turkey|TT=Trinidad & Tobago|TV=Tuvalu|TW=Taiwan|TZ=Tanzania|UA=Ukraine|UG=Uganda|UM=U.S. Outlying Islands|US=United States|UY=Uruguay|UZ=Uzbekistan|VA=Vatican City|VC=St. Vincent & Grenadines|VE=Venezuela|VG=British Virgin Islands|VI=U.S. Virgin Islands|VN=Vietnam|VU=Vanuatu|WF=Wallis & Futuna|WS=Samoa|YE=Yemen|YT=Mayotte|ZA=South Africa|ZM=Zambia|ZW=Zimbabwe';
	/* ITU country calling prefixes keyed by ISO 3166-1 alpha-2 code. Some
	 * countries share a prefix (for example +1, +7, +44 or +599), which is
	 * intentional: the guest is choosing a calling prefix, not an ISO code. */
	private const PHONE_CODES = 'AD=376|AE=971|AF=93|AG=1268|AI=1264|AL=355|AM=374|AO=244|AQ=672|AR=54|AS=1684|AT=43|AU=61|AW=297|AX=358|AZ=994|BA=387|BB=1246|BD=880|BE=32|BF=226|BG=359|BH=973|BI=257|BJ=229|BL=590|BM=1441|BN=673|BO=591|BQ=599|BR=55|BS=1242|BT=975|BV=47|BW=267|BY=375|BZ=501|CA=1|CC=61|CD=243|CF=236|CG=242|CH=41|CI=225|CK=682|CL=56|CM=237|CN=86|CO=57|CR=506|CU=53|CV=238|CW=599|CX=61|CY=357|CZ=420|DE=49|DJ=253|DK=45|DM=1767|DO=1|DZ=213|EC=593|EE=372|EG=20|EH=212|ER=291|ES=34|ET=251|FI=358|FJ=679|FK=500|FM=691|FO=298|FR=33|GA=241|GB=44|GD=1473|GE=995|GF=594|GG=44|GH=233|GI=350|GL=299|GM=220|GN=224|GP=590|GQ=240|GR=30|GS=500|GT=502|GU=1671|GW=245|GY=592|HK=852|HM=672|HN=504|HR=385|HT=509|HU=36|ID=62|IE=353|IL=972|IM=44|IN=91|IO=246|IQ=964|IR=98|IS=354|IT=39|JE=44|JM=1876|JO=962|JP=81|KE=254|KG=996|KH=855|KI=686|KM=269|KN=1869|KP=850|KR=82|KW=965|KY=1345|KZ=7|LA=856|LB=961|LC=1758|LI=423|LK=94|LR=231|LS=266|LT=370|LU=352|LV=371|LY=218|MA=212|MC=377|MD=373|ME=382|MF=590|MG=261|MH=692|MK=389|ML=223|MM=95|MN=976|MO=853|MP=1670|MQ=596|MR=222|MS=1664|MT=356|MU=230|MV=960|MW=265|MX=52|MY=60|MZ=258|NA=264|NC=687|NE=227|NF=672|NG=234|NI=505|NL=31|NO=47|NP=977|NR=674|NU=683|NZ=64|OM=968|PA=507|PE=51|PF=689|PG=675|PH=63|PK=92|PL=48|PM=508|PN=64|PR=1787|PS=970|PT=351|PW=680|PY=595|QA=974|RE=262|RO=40|RS=381|RU=7|RW=250|SA=966|SB=677|SC=248|SD=249|SE=46|SG=65|SH=290|SI=386|SJ=47|SK=421|SL=232|SM=378|SN=221|SO=252|SR=597|SS=211|ST=239|SV=503|SX=1721|SY=963|SZ=268|TC=1649|TD=235|TF=262|TG=228|TH=66|TJ=992|TK=690|TL=670|TM=993|TN=216|TO=676|TR=90|TT=1868|TV=688|TW=886|TZ=255|UA=380|UG=256|UM=1|US=1|UY=598|UZ=998|VA=39|VC=1784|VE=58|VG=1284|VI=1340|VN=84|VU=678|WF=681|WS=685|YE=967|YT=262|ZA=27|ZM=260|ZW=263';

	/* Country displayed for calling prefixes shared by several countries. */
	private const PRIMARY_PREFIX_COUNTRY = [
		'1' => 'US', '7' => 'RU', '39' => 'IT', '44' => 'GB', '47' => 'NO', '61' => 'AU', '64' => 'NZ',
		'212' => 'MA', '262' => 'RE', '358' => 'FI', '500' => 'FK', '590' => 'GP', '599' => 'CW', '672' => 'NF',
	];

	public static function is_valid($code) {
		$code = strtoupper(trim((string) $code));
		return strlen($code) === 2 && in_array($code, explode(' ', self::ISO_CODES), true);
	}

	public static function all($locale = '') {
		$locale = str_replace('-', '_', trim((string) $locale));
		if ($locale === '') {
			$locale = function_exists('determine_locale') ? determine_locale() : get_locale();
		}

		$english_names = [];
		foreach (explode('|', self::ENGLISH_NAMES) as $item) {
			[$code, $name] = explode('=', $item, 2);
			$english_names[$code] = $name;
		}

		$countries = [];
		foreach (explode(' ', self::ISO_CODES) as $code) {
			$name = $english_names[$code] ?? $code;
			if (class_exists('Locale')) {
				$localized = \Locale::getDisplayRegion('und_' . $code, $locale);
				if (is_string($localized) && $localized !== '' && $localized !== $code) {
					$name = $localized;
				}
			}
			$countries[$code] = $name;
		}
		asort($countries, SORT_NATURAL | SORT_FLAG_CASE);
		return $countries;
	}

	/**
	 * Return all country calling prefixes, with the country name for display.
	 *
	 * The filter deliberately exposes the complete option list so a site or
	 * integration can append a custom calling prefix without editing this file.
	 */
	public static function phone_codes($locale = '') {
		$countries = self::all($locale);
		$by_prefix = [];
		foreach (explode('|', self::PHONE_CODES) as $item) {
			[$country_code, $prefix] = explode('=', $item, 2);
			if (!isset($countries[$country_code]) || $prefix === '') {
				continue;
			}
			$by_prefix[$prefix][] = $country_code;
		}

		// One option per prefix: the select (and TomSelect) keys options by value,
		// so duplicates would overwrite each other (for example Italy by Vatican).
		$options = [];
		foreach ($by_prefix as $prefix => $codes) {
			$primary = self::PRIMARY_PREFIX_COUNTRY[$prefix] ?? $codes[0];
			if (!in_array($primary, $codes, true)) {
				$primary = $codes[0];
			}
			// Primary country first, then the others sharing the prefix, so the
			// label stays searchable by any of them (for example Canada for +1).
			$names = [$countries[$primary]];
			foreach ($codes as $code) {
				if ($code !== $primary) {
					$names[] = $countries[$code];
				}
			}
			$options[] = [
				'prefix' => '+' . $prefix,
				'name' => implode(', ', $names),
				'country_code' => $primary,
				'country_codes' => $codes,
			];
		}
		usort($options, static function($left, $right) {
			return strcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
		});

		return apply_filters('vstrb_phone_country_codes', $options, $locale);
	}
}
