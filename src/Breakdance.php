<?php
/**
 * Lets Breakdance (and Oxygen 6, which shares its code) draw the page of this plugin as it is.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Breakdance draws every page ahead of time and hands WordPress a template that prints the result. It is told
 * through its own filter to keep the page template of this plugin, so the page is drawn once and carries the
 * fonts and the colours of the store.
 *
 * Its WooCommerce stylesheet is made for the WooCommerce templates of Breakdance. This page uses the templates
 * of WooCommerce itself, so that stylesheet stays off it.
 */
final class Breakdance {

	public function register(): void {
		foreach ( array( 'breakdance_should_override_template', 'oxygen_should_override_template' ) as $hook ) {
			add_filter( $hook, array( $this, 'keep_template' ), 10, 2 );
		}

		add_action( 'sfco_before_page', array( $this, 'leave_shop_styles_out' ) );
	}

	/**
	 * @param mixed $override Whether Breakdance replaces the template with one of its own.
	 * @param mixed $file     Template chosen so far.
	 * @return mixed
	 */
	public function keep_template( $override, $file = '' ) {
		return Page::file() === $file ? false : $override;
	}

	public function leave_shop_styles_out(): void {
		Guard::call(
			static function (): void {
				$class = '\Breakdance\GlobalDefaultStylesheets\GlobalDefaultStylesheetsController';

				if ( ! class_exists( $class ) || ! is_callable( array( $class, 'getInstance' ) ) ) {
					return;
				}

				$sheets = $class::getInstance();

				if ( is_object( $sheets ) && isset( $sheets->stylesheetUrls ) && is_array( $sheets->stylesheetUrls ) ) {
					$sheets->stylesheetUrls = array_values( array_filter( $sheets->stylesheetUrls, static fn( $url ) => ! is_string( $url ) || ! str_contains( $url, 'breakdance-woocommerce' ) ) );
				}
			}
		);
	}
}
