<?php
/**
 * The settings of the plugin: one option.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	public const OPTION = 'sfco_settings';

	public const MODES = array( 'off', 'preview', 'on' );

	/**
	 * @return array{mode: string, accent: string, logo: int, company: bool, vat_key: string, vat_required: bool}
	 */
	public static function defaults(): array {
		return array(
			// off: the store uses its own checkout page. preview: this checkout only for a browser that asked for it. on: for everyone.
			'mode'         => 'off',
			// Colour of the button and of the marked fields. Empty: the brand colour of the page builder or the theme.
			'accent'       => '',
			// Picture in the header of the checkout page, an attachment. 0: the logo of the site, or its name.
			'logo'         => 0,
			// The "Invoice to a company" checkbox with the company name and the VAT number.
			'company'      => true,
			// A store that sells to companies only: no checkbox, the company name and the VAT number are always asked for.
			'company_only' => false,
			// Name of the VAT field in the form. A name that does not start with "billing_" is also the key of the order meta.
			'vat_key'      => 'billing_vat',
			'vat_required' => true,
		);
	}

	public static function get(): array {
		$saved = get_option( self::OPTION, array() );

		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Saves the settings, the given keys over the saved ones.
	 *
	 * @param array $changes Settings to change.
	 */
	public static function save( array $changes ): array {
		$settings = self::sanitize( array_merge( self::get(), $changes ) );

		update_option( self::OPTION, $settings, true );

		return $settings;
	}

	/**
	 * Returns complete, valid settings whatever was given.
	 *
	 * @param array $raw Settings as saved or as sent.
	 */
	public static function sanitize( array $raw ): array {
		$defaults = self::defaults();
		$mode     = is_string( $raw['mode'] ?? null ) ? $raw['mode'] : $defaults['mode'];
		$accent   = is_string( $raw['accent'] ?? null ) ? sanitize_hex_color( $raw['accent'] ) : '';
		$vat_key  = is_string( $raw['vat_key'] ?? null ) ? sanitize_key( $raw['vat_key'] ) : '';

		return array(
			'mode'         => in_array( $mode, self::MODES, true ) ? $mode : $defaults['mode'],
			'accent'       => is_string( $accent ) ? $accent : '',
			'logo'         => max( 0, (int) ( $raw['logo'] ?? 0 ) ),
			'company'      => self::bool( $raw['company'] ?? $defaults['company'] ),
			'company_only' => self::bool( $raw['company_only'] ?? $defaults['company_only'] ),
			'vat_key'      => '' !== $vat_key && ! in_array( $vat_key, self::reserved(), true ) ? $vat_key : $defaults['vat_key'],
			'vat_required' => self::bool( $raw['vat_required'] ?? $defaults['vat_required'] ),
		);
	}

	/**
	 * Names WooCommerce uses for its own checkout fields.
	 *
	 * @return string[]
	 */
	private static function reserved(): array {
		return array( 'billing_first_name', 'billing_last_name', 'billing_company', 'billing_country', 'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_postcode', 'billing_phone', 'billing_email', 'order_comments', 'payment_method', 'terms', 'createaccount', 'account_username', 'account_password', 'ship_to_different_address', Company::CHECKBOX );
	}

	/**
	 * @param mixed $value A switch as saved, or as a form or the command line sends it.
	 */
	private static function bool( $value ): bool {
		return is_bool( $value ) ? $value : in_array( $value, array( 1, '1', 'yes', 'true', 'on' ), true );
	}
}
