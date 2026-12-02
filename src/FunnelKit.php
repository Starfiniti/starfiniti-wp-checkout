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
