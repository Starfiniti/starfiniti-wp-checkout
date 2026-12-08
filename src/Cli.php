<?php
/**
 * `wp sfco`: the state, the settings and the test of the checkout from the command line.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Cli {

	/**
	 * Shows the mode, the settings and the errors the plugin caught.
	 *
	 * @when after_wp_load
	 */
	public function status(): void {
		$settings = Settings::get();
		$guard    = Guard::state();
		$page     = (int) wc_get_page_id( 'checkout' );
		$own      = $page > 0 ? self::own_page( (string) get_post_field( 'post_content', $page ) ) : 'missing';

		\WP_CLI::line( 'version:        ' . SFCO_VERSION . ', WooCommerce ' . ( defined( 'WC_VERSION' ) ? WC_VERSION : '?' ) );
		\WP_CLI::line( 'mode:           ' . $settings['mode'] . ( defined( 'SFCO_DISABLE' ) && SFCO_DISABLE ? ' (switched off by SFCO_DISABLE)' : '' ) );
		\WP_CLI::line( 'standing aside: ' . ( $guard['tripped'] ? 'YES, since ' . gmdate( 'Y-m-d H:i', $guard['tripped'] ) . ' UTC' : 'no' ) );
		\WP_CLI::line( 'last error:     ' . ( '' !== $guard['last'] ? gmdate( 'Y-m-d H:i', $guard['last_at'] ) . ' UTC ' . $guard['last'] : 'none' ) );
		\WP_CLI::line( 'own page:       #' . $page . ' holds ' . $own );

		foreach ( array( 'accent', 'logo', 'company', 'company_only', 'vat_key', 'vat_required' ) as $key ) {
			\WP_CLI::line( str_pad( $key . ':', 16 ) . ( is_bool( $settings[ $key ] ) ? ( $settings[ $key ] ? 'yes' : 'no' ) : ( '' === (string) $settings[ $key ] ? '(not set)' : $settings[ $key ] ) ) );
		}

		if ( 'preview' === $settings['mode'] ) {
			\WP_CLI::line( 'preview link:   ' . add_query_arg( Mode::PARAM, '1', wc_get_checkout_url() ) );
		}
	}

	/**
	 * What the checkout page of the store itself holds, read from its content. The store falls back to it.
	 */
	public static function own_page( string $content ): string {
		if ( str_contains( $content, 'wp:woocommerce/checkout' ) ) {
			return 'the checkout block';
		}

		// The shortcode, or the block WooCommerce wraps it in.
		if ( str_contains( $content, '[woocommerce_checkout' ) || 1 === preg_match( '/wp:woocommerce\/classic-shortcode\s*\{[^}]*"shortcode"\s*:\s*"checkout"/', $content ) ) {
			return 'the classic checkout';
		}

		return 'something else: check that it sells before relying on it';
	}

	/**
	 * Sets the mode.
	 *
	 * ## OPTIONS
	 *
	 * <mode>
	 * : off (the store uses its own checkout page), preview (this checkout for a browser that opened the preview link) or on.
	 *
	 * @when after_wp_load
	 */
	public function mode( array $args ): void {
		if ( ! in_array( $args[0], Settings::MODES, true ) ) {
			\WP_CLI::error( 'The mode is off, preview or on.' );
		}

		Settings::save( array( 'mode' => $args[0] ) );
		\WP_CLI::success( 'Mode: ' . $args[0] . '.' );
	}

	/**
	 * Changes one setting.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : accent, logo, company, company_only, vat_key or vat_required.
	 *
	 * <value>
	 * : The value. yes or no for a switch, an empty string to clear the colour.
	 *
	 * @when after_wp_load
	 */
	public function set( array $args ): void {
		if ( ! in_array( $args[0], array( 'accent', 'logo', 'company', 'company_only', 'vat_key', 'vat_required' ), true ) ) {
			\WP_CLI::error( 'Unknown setting.' );
		}

		$saved = Settings::save( array( $args[0] => $args[1] ) );
		$value = $saved[ $args[0] ];

		\WP_CLI::success( $args[0] . ': ' . ( is_bool( $value ) ? ( $value ? 'yes' : 'no' ) : $value ) );
	}

	/**
	 * Forgets the caught errors and lets the plugin work again.
	 *
	 * @when after_wp_load
	 */
	public function reset(): void {
		Guard::reset();
		\WP_CLI::success( 'Errors forgotten.' );
	}

	/**
	 * Opens the checkout of this store as a visitor and reads it. Makes no order.
	 *
	 * ## OPTIONS
	 *
	 * [--product=<id>]
	 * : Product to put in the cart. Default: the first simple product that can be bought.
	 *
	 * @when after_wp_load
	 */
	public function test( array $args, array $assoc ): void {
		$result = Health::run( (int) ( $assoc['product'] ?? 0 ) );

		foreach ( $result['lines'] as $line ) {
			\WP_CLI::line( ( $line['ok'] ? 'ok      ' : 'FAILED  ' ) . $line['name'] . ( '' !== $line['detail'] ? ' (' . $line['detail'] . ')' : '' ) );
		}

		if ( ! $result['ok'] ) {
			\WP_CLI::error( 'The checkout is not fit to sell.' );
		}

		\WP_CLI::success( 'The checkout is fit to sell.' );
	}
}
