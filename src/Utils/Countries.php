<?php

namespace WcElectronInvoice\Utils;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

/**
 * Country / state / base-location helper.
 *
 * This used to be a full fork of WooCommerce's WC_Countries class plus a copy of
 * WooCommerce's i18n/ data directory (~260 KB). Almost all of it was dead code: of
 * the 40+ methods only get_european_union_countries() and get_base_country() (with
 * its base-location siblings) were ever called, and none of them touched the bundled
 * data. The fork also tripped WordPress.org Plugin Check with thousands of
 * text-domain findings (see docs/plugin-check-conformance-plan.md).
 *
 * It is now a thin layer:
 *  - get_european_union_countries() keeps POP's own hardcoded list and the
 *    wc_el_inv-european_union_countries filter (relied on by the plugin and its JS);
 *  - the base-location helpers read POP's own wc_el_inv-* options and filters;
 *  - the geo lookups (countries / states / continents / calling codes) delegate to
 *    WooCommerce's live WC_Countries when available, so third-party callers of this
 *    public API and the wc_el_inv-countries / -states / -continents filters keep
 *    working, and return empty when WooCommerce is not active.
 */
class Countries {

	/**
	 * Cached WC_Countries instance, or null when WooCommerce is not available.
	 *
	 * @var \WC_Countries|null|false
	 */
	private $wc = false;

	/**
	 * Cache of geographical regions, populated on demand.
	 *
	 * @var array
	 */
	private $geo_cache = array();

	/**
	 * Auto-load in-accessible properties on demand (kept for backward compatibility).
	 *
	 * @param string $key Key.
	 *
	 * @return mixed
	 */
	public function __get( $key ) {
		if ( 'countries' === $key ) {
			return $this->get_countries();
		} elseif ( 'states' === $key ) {
			return $this->get_states();
		} elseif ( 'continents' === $key ) {
			return $this->get_continents();
		}

		return null;
	}

	/**
	 * WooCommerce's country helper, or null when WooCommerce is not active.
	 *
	 * @return \WC_Countries|null
	 */
	private function wc() {
		if ( false === $this->wc ) {
			$this->wc = null;
			if ( class_exists( 'WC_Countries' ) ) {
				$this->wc = ( function_exists( 'WC' ) && isset( WC()->countries ) && WC()->countries instanceof \WC_Countries )
					? WC()->countries
					: new \WC_Countries();
			}
		}

		return $this->wc instanceof \WC_Countries ? $this->wc : null;
	}

	/**
	 * All countries, as [ 'CC' => 'Name' ].
	 *
	 * @return array
	 */
	public function get_countries() {
		if ( empty( $this->geo_cache['countries'] ) ) {
			$wc                            = $this->wc();
			$this->geo_cache['countries']  = apply_filters(
				'wc_el_inv-countries',
				$wc ? $wc->get_countries() : array()
			);
		}

		return $this->geo_cache['countries'];
	}

	/**
	 * Whether a given ISO 3166-1 alpha-2 code is a known country.
	 *
	 * @param string $country_code Country code.
	 *
	 * @return bool
	 */
	public function country_exists( $country_code ) {
		return isset( $this->get_countries()[ $country_code ] );
	}

	/**
	 * All continents.
	 *
	 * @return array
	 */
	public function get_continents() {
		if ( empty( $this->geo_cache['continents'] ) ) {
			$wc                            = $this->wc();
			$this->geo_cache['continents'] = apply_filters(
				'wc_el_inv-continents',
				$wc ? $wc->get_continents() : array()
			);
		}

		return $this->geo_cache['continents'];
	}

	/**
	 * Continent code for a country code.
	 *
	 * @param string $cc Country code.
	 *
	 * @return string
	 */
	public function get_continent_code_for_country( $cc ) {
		$cc                 = trim( strtoupper( (string) $cc ) );
		$continents_and_ccs = wp_list_pluck( $this->get_continents(), 'countries' );
		foreach ( $continents_and_ccs as $continent_code => $countries ) {
			if ( in_array( $cc, (array) $countries, true ) ) {
				return $continent_code;
			}
		}

		return '';
	}

	/**
	 * Calling code (e.g. "+32") for a country code.
	 *
	 * @param string $cc Country code.
	 *
	 * @return string|array
	 */
	public function get_country_calling_code( $cc ) {
		$wc = $this->wc();

		return $wc ? $wc->get_country_calling_code( $cc ) : '';
	}

	/**
	 * States for a country, or all states when $cc is null.
	 *
	 * @param string|null $cc Country code.
	 *
	 * @return array|false
	 */
	public function get_states( $cc = null ) {
		if ( ! isset( $this->geo_cache['states'] ) ) {
			$wc                         = $this->wc();
			$this->geo_cache['states']  = apply_filters(
				'wc_el_inv-states',
				$wc ? $wc->get_states() : array()
			);
		}

		if ( null !== $cc ) {
			return isset( $this->geo_cache['states'][ $cc ] ) ? $this->geo_cache['states'][ $cc ] : false;
		}

		return $this->geo_cache['states'];
	}

	/**
	 * Store base address, line 1.
	 *
	 * @return string
	 */
	public function get_base_address() {
		return apply_filters( 'wc_el_inv-countries_base_address', get_option( 'wc_el_inv-store_address', '' ) );
	}

	/**
	 * Store base address, line 2.
	 *
	 * @return string
	 */
	public function get_base_address_2() {
		return apply_filters( 'wc_el_inv-countries_base_address_2', get_option( 'wc_el_inv-store_address_2', '' ) );
	}

	/**
	 * Store base country code.
	 *
	 * @return string
	 */
	public function get_base_country() {
		$default = $this->getBaseLocation();

		return apply_filters( 'wc_el_inv-countries_base_country', $default['country'] );
	}

	/**
	 * Store base location as [ 'country' => 'CC', 'state' => 'ST' ].
	 *
	 * @return array
	 */
	public function getBaseLocation() {
		$default = apply_filters( 'wc_el_inv-get_base_location', get_option( 'wc_el_inv-default_country', 'US:CA' ) );

		return $this->formatCountryStateString( $default );
	}

	/**
	 * Parse a "COUNTRY:STATE" string into [ 'country' => ..., 'state' => ... ].
	 *
	 * @param string $country_string Country string.
	 *
	 * @return array
	 */
	public function formatCountryStateString( $country_string ) {
		if ( false !== strpos( (string) $country_string, ':' ) ) {
			list( $country, $state ) = explode( ':', $country_string );
		} else {
			$country = $country_string;
			$state   = '';
		}

		return array(
			'country' => $country,
			'state'   => $state,
		);
	}

	/**
	 * Store base state code.
	 *
	 * @return string
	 */
	public function get_base_state() {
		$default = $this->getBaseLocation();

		return apply_filters( 'wc_el_inv-countries_base_state', $default['state'] );
	}

	/**
	 * Store base city.
	 *
	 * @return string
	 */
	public function get_base_city() {
		return apply_filters( 'wc_el_inv-countries_base_city', get_option( 'wc_el_inv-store_city', '' ) );
	}

	/**
	 * Store base postcode.
	 *
	 * @return string
	 */
	public function get_base_postcode() {
		return apply_filters( 'wc_el_inv-countries_base_postcode', get_option( 'wc_el_inv-store_postcode', '' ) );
	}

	/**
	 * EU country codes. Blank for EU members, "eu_vat" to also include Monaco.
	 *
	 * @param string $type Type of list.
	 *
	 * @return string[]
	 */
	public function get_european_union_countries( $type = '' ) {
		$countries = array(
			'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI',
			'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT',
			'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
		);

		if ( 'eu_vat' === $type ) {
			$countries[] = 'MC';
		}

		return apply_filters( 'wc_el_inv-european_union_countries', $countries, $type );
	}
}
