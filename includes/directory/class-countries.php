<?php
/**
 * Country list for the `country` field type.
 *
 * ~249 entries — the full ISO 3166-1 set (sovereign states + dependent
 * territories), with modern ISO English short names: `Czechia`, `Türkiye`,
 * `Côte d’Ivoire`, `Eswatini`, `Cabo Verde`, `Timor-Leste`. Kosovo is included
 * (no official ISO code, but in common use).
 *
 * Other lists use a few non-ISO spellings (`Czech Republic`, `Turkey`,
 * `Ivory Coast`, `United States (US)`); {@see self::normalize()} folds those,
 * and common aliases, onto our names whenever a country value is saved
 * (imports included).
 *
 * The `flotille_manifest_countries` filter replaces the whole list.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The canonical country name list + normalisation.
 */
class Countries {

	/**
	 * Cached name list.
	 *
	 * @var string[]|null
	 */
	private static $names = null;

	/**
	 * Every country/territory name in effect. Filterable, so another list can
	 * replace it wholesale.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		if ( null === self::$names ) {
			/**
			 * The country name list used by the `country` field type.
			 *
			 * @param string[] $names ISO 3166-1 English short names.
			 */
			$names       = apply_filters( 'flotille_manifest_countries', self::canonical() );
			self::$names = array_values( array_filter( array_map( 'strval', (array) $names ) ) );
		}

		return self::$names;
	}

	/**
	 * Force a re-read (tests / after the filter changes).
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$names = null;
	}

	/**
	 * Normalise a submitted value onto a canonical name:
	 * - exact / case-insensitive match → that name;
	 * - a known alias or non-ISO spelling → the canonical name;
	 * - otherwise the sanitised text as-is (lenient — nothing is lost).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}

		$lower = mb_strtolower( $value );

		foreach ( self::names() as $name ) {
			if ( mb_strtolower( $name ) === $lower ) {
				return $name;
			}
		}

		$aliases = array(
			'czech republic'                              => 'Czechia',
			'turkey'                                      => 'Türkiye',
			'turkiye'                                     => 'Türkiye',
			'ivory coast'                                 => 'Côte d’Ivoire',
			'cote d’ivoire'                               => 'Côte d’Ivoire',
			'cote d\'ivoire'                              => 'Côte d’Ivoire',
			'usa'                                         => 'United States',
			'u.s.a.'                                      => 'United States',
			'united states of america'                    => 'United States',
			'united states (us)'                          => 'United States',
			'uk'                                          => 'United Kingdom',
			'u.k.'                                        => 'United Kingdom',
			'great britain'                               => 'United Kingdom',
			'united kingdom (uk)'                         => 'United Kingdom',
			'vatican'                                     => 'Vatican City',
			'holy see'                                    => 'Vatican City',
			'palestinian territory'                       => 'Palestine',
			'state of palestine'                          => 'Palestine',
			'russian federation'                          => 'Russia',
			'viet nam'                                    => 'Vietnam',
			'korea, republic of'                          => 'South Korea',
			'korea, democratic people\'s republic of'     => 'North Korea',
			'democratic republic of the congo (kinshasa)' => 'Congo (Democratic Republic)',
			'democratic republic of the congo'            => 'Congo (Democratic Republic)',
			'republic of the congo (brazzaville)'         => 'Congo',
			'swaziland'                                   => 'Eswatini',
			'cape verde'                                  => 'Cabo Verde',
			'macedonia'                                   => 'North Macedonia',
			'east timor'                                  => 'Timor-Leste',
			'burma'                                       => 'Myanmar',
		);

		if ( isset( $aliases[ $lower ] ) && in_array( $aliases[ $lower ], self::names(), true ) ) {
			return $aliases[ $lower ];
		}

		return sanitize_text_field( $value );
	}

	/**
	 * The built-in canonical list — the full ISO 3166-1 set, alphabetical.
	 *
	 * @return string[]
	 */
	private static function canonical(): array {
		return array(
			'Afghanistan',
			'Åland Islands',
			'Albania',
			'Algeria',
			'American Samoa',
			'Andorra',
			'Angola',
			'Anguilla',
			'Antarctica',
			'Antigua and Barbuda',
			'Argentina',
			'Armenia',
			'Aruba',
			'Australia',
			'Austria',
			'Azerbaijan',
			'Bahamas',
			'Bahrain',
			'Bangladesh',
			'Barbados',
			'Belarus',
			'Belgium',
			'Belize',
			'Benin',
			'Bermuda',
			'Bhutan',
			'Bolivia',
			'Bonaire, Sint Eustatius and Saba',
			'Bosnia and Herzegovina',
			'Botswana',
			'Bouvet Island',
			'Brazil',
			'British Indian Ocean Territory',
			'British Virgin Islands',
			'Brunei',
			'Bulgaria',
			'Burkina Faso',
			'Burundi',
			'Cabo Verde',
			'Cambodia',
			'Cameroon',
			'Canada',
			'Cayman Islands',
			'Central African Republic',
			'Chad',
			'Chile',
			'China',
			'Christmas Island',
			'Cocos (Keeling) Islands',
			'Colombia',
			'Comoros',
			'Congo',
			'Congo (Democratic Republic)',
			'Cook Islands',
			'Costa Rica',
			'Côte d’Ivoire',
			'Croatia',
			'Cuba',
			'Curaçao',
			'Cyprus',
			'Czechia',
			'Denmark',
			'Djibouti',
			'Dominica',
			'Dominican Republic',
			'Ecuador',
			'Egypt',
			'El Salvador',
			'Equatorial Guinea',
			'Eritrea',
			'Estonia',
			'Eswatini',
			'Ethiopia',
			'Falkland Islands',
			'Faroe Islands',
			'Fiji',
			'Finland',
			'France',
			'French Guiana',
			'French Polynesia',
			'French Southern Territories',
			'Gabon',
			'Gambia',
			'Georgia',
			'Germany',
			'Ghana',
			'Gibraltar',
			'Greece',
			'Greenland',
			'Grenada',
			'Guadeloupe',
			'Guam',
			'Guatemala',
			'Guernsey',
			'Guinea',
			'Guinea-Bissau',
			'Guyana',
			'Haiti',
			'Heard Island and McDonald Islands',
			'Honduras',
			'Hong Kong',
			'Hungary',
			'Iceland',
			'India',
			'Indonesia',
			'Iran',
			'Iraq',
			'Ireland',
			'Isle of Man',
			'Israel',
			'Italy',
			'Jamaica',
			'Japan',
			'Jersey',
			'Jordan',
			'Kazakhstan',
			'Kenya',
			'Kiribati',
			'Kosovo',
			'Kuwait',
			'Kyrgyzstan',
			'Laos',
			'Latvia',
			'Lebanon',
			'Lesotho',
			'Liberia',
			'Libya',
			'Liechtenstein',
			'Lithuania',
			'Luxembourg',
			'Macao',
			'Madagascar',
			'Malawi',
			'Malaysia',
			'Maldives',
			'Mali',
			'Malta',
			'Marshall Islands',
			'Martinique',
			'Mauritania',
			'Mauritius',
			'Mayotte',
			'Mexico',
			'Micronesia',
			'Moldova',
			'Monaco',
			'Mongolia',
			'Montenegro',
			'Montserrat',
			'Morocco',
			'Mozambique',
			'Myanmar',
			'Namibia',
			'Nauru',
			'Nepal',
			'Netherlands',
			'New Caledonia',
			'New Zealand',
			'Nicaragua',
			'Niger',
			'Nigeria',
			'Niue',
			'Norfolk Island',
			'North Korea',
			'North Macedonia',
			'Northern Mariana Islands',
			'Norway',
			'Oman',
			'Pakistan',
			'Palau',
			'Palestine',
			'Panama',
			'Papua New Guinea',
			'Paraguay',
			'Peru',
			'Philippines',
			'Pitcairn',
			'Poland',
			'Portugal',
			'Puerto Rico',
			'Qatar',
			'Réunion',
			'Romania',
			'Russia',
			'Rwanda',
			'Saint Barthélemy',
			'Saint Helena, Ascension and Tristan da Cunha',
			'Saint Kitts and Nevis',
			'Saint Lucia',
			'Saint Martin (French part)',
			'Saint Pierre and Miquelon',
			'Saint Vincent and the Grenadines',
			'Samoa',
			'San Marino',
			'Sao Tome and Principe',
			'Saudi Arabia',
			'Senegal',
			'Serbia',
			'Seychelles',
			'Sierra Leone',
			'Singapore',
			'Sint Maarten (Dutch part)',
			'Slovakia',
			'Slovenia',
			'Solomon Islands',
			'Somalia',
			'South Africa',
			'South Georgia and the South Sandwich Islands',
			'South Korea',
			'South Sudan',
			'Spain',
			'Sri Lanka',
			'Sudan',
			'Suriname',
			'Svalbard and Jan Mayen',
			'Sweden',
			'Switzerland',
			'Syria',
			'Taiwan',
			'Tajikistan',
			'Tanzania',
			'Thailand',
			'Timor-Leste',
			'Togo',
			'Tokelau',
			'Tonga',
			'Trinidad and Tobago',
			'Tunisia',
			'Türkiye',
			'Turkmenistan',
			'Turks and Caicos Islands',
			'Tuvalu',
			'Uganda',
			'Ukraine',
			'United Arab Emirates',
			'United Kingdom',
			'United States',
			'United States Minor Outlying Islands',
			'United States Virgin Islands',
			'Uruguay',
			'Uzbekistan',
			'Vanuatu',
			'Vatican City',
			'Venezuela',
			'Vietnam',
			'Wallis and Futuna',
			'Western Sahara',
			'Yemen',
			'Zambia',
			'Zimbabwe',
		);
	}
}
