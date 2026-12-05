<?php
/**
 * Keeps LiteSpeed Cache away from the stylesheet and the script of the checkout page.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LiteSpeed Cache can serve only the CSS a page used when it was first seen and can hold scripts back until the
 * first click. Both files are small, so they are left as they are. The filters only add to the lists the store
 * keeps in the LiteSpeed settings, and do nothing where LiteSpeed Cache is not installed.
 *
 * The page of this plugin is not optimized at all. Held back until the first move of the mouse, the scripts of
 * WooCommerce and of the payment plugins left the form half drawn: an empty summary, the second address open.
 */
final class LiteSpeed {

	private const STYLES = array( 'starfiniti-checkout/assets/checkout.css' );

	private const SCRIPTS = array( 'starfiniti-checkout/assets/checkout.js' );

	public function register(): void {
		add_action( 'sfco_before_page', array( $this, 'leave_page_as_it_is' ) );
		add_filter( 'litespeed_optimize_css_excludes', array( $this, 'keep_styles' ) );

		// Combining and minifying, deferring or delaying, and the same for visitors in Guest mode.
		foreach ( array( 'litespeed_optimize_js_excludes', 'litespeed_optm_js_defer_exc', 'litespeed_optm_gm_js_exc' ) as $hook ) {
			add_filter( $hook, array( $this, 'keep_scripts' ) );
		}
	}

	/**
	 * The switch LiteSpeed Cache reads for one page: no combining, no deferring, no delaying.
	 */
	public function leave_page_as_it_is(): void {
		if ( ! defined( 'LITESPEED_NO_OPTM' ) ) {
			define( 'LITESPEED_NO_OPTM', true );
		}
	}

	/**
	 * @param mixed $excluded What the store already keeps out of CSS optimization.
	 */
	public function keep_styles( $excluded ): array {
		return self::with( $excluded, self::STYLES );
	}

	/**
	 * @param mixed $excluded What the store already keeps out of JS optimization.
	 */
	public function keep_scripts( $excluded ): array {
		return self::with( $excluded, self::SCRIPTS );
	}

	/**
	 * @param mixed    $excluded The list so far.
	 * @param string[] $entries  Entries to add.
	 */
	private static function with( $excluded, array $entries ): array {
		return array_values( array_unique( array_merge( is_array( $excluded ) ? $excluded : array(), $entries ) ) );
	}
}
