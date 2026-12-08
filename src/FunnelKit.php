<?php
/**
 * Lets this checkout serve a store while FunnelKit Checkout is still switched on.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FunnelKit takes the checkout page of the store over. On the requests this plugin serves, FunnelKit is told
 * through its own filter to leave the page alone. So a store can preview this checkout next to FunnelKit and
 * switch over without switching FunnelKit off first.
 *
 * What FunnelKit started stays with FunnelKit: a form it drew, and a checkout page of its own with its own address.
 */
final class FunnelKit {

	public function register(): void {
		add_filter( 'wfacp_skip_checkout_page_detection', array( $this, 'stand_down' ) );
		add_action( 'wp', array( $this, 'keep_main_query' ), -2 );
	}

	/**
	 * FunnelKit's support for Divi 5 puts its own checkout post in the main query at `wp` priority -1, before it
	 * asks the filter above. The page would then read as FunnelKit's own page. On the requests this plugin serves
	 * that swap is unhooked first, so the checkout page of the store stays the page this plugin draws.
	 */
	public function keep_main_query(): void {
		Guard::call(
			static function () {
				global $wp_filter;
				if ( ! Mode::active() || self::owns_request() || ! isset( $wp_filter['wp'] ) || ! $wp_filter['wp'] instanceof \WP_Hook ) {
					return;
				}
				foreach ( $wp_filter['wp']->callbacks[-1] ?? array() as $callback ) {
					$function = $callback['function'];
					if ( is_array( $function ) && is_object( $function[0] ) && 'maybe_early_post_swap_for_divi5' === ( $function[1] ?? '' ) ) {
						remove_action( 'wp', $function, -1 );
					}
				}
			}
		);
	}

	/**
	 * True when the request belongs to FunnelKit: it carries the page of a FunnelKit form, or it shows a
	 * checkout page of FunnelKit that has an address of its own.
	 */
	public static function owns_request(): bool {
		// phpcs:disable WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Only looked at, never used.
		if ( isset( $_REQUEST['_wfacp_post_id'] ) || str_contains( is_string( $_POST['post_data'] ?? null ) ? $_POST['post_data'] : '', '_wfacp_post_id=' ) ) {
			return true;
		}
		// phpcs:enable

		return did_action( 'wp' ) > 0 && is_singular( 'wfacp_checkout' );
	}

	/**
	 * @param mixed $skip Whether FunnelKit leaves the page alone so far.
	 * @return mixed
	 */
	public function stand_down( $skip ) {
		return Guard::call(
			static function () use ( $skip ) {
				return true !== $skip && Mode::active() && ! self::owns_request() ? true : $skip;
			},
			$skip
		);
	}
}
