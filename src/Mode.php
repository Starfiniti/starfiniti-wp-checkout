<?php
/**
 * Decides whether this checkout is in use for the request.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Mode {

	public const COOKIE = 'sfco_preview';

	public const PARAM = 'sfco_preview';

	public function register(): void {
		// At once, while the plugins load: a checkout plugin or a page builder that is still switched on decides
		// early who draws the page, and the first request of a preview has to count as one already.
		Guard::call( array( $this, 'preview_switch' ) );
	}

	/**
	 * True when this checkout serves the request.
	 *
	 * `SFCO_DISABLE` in wp-config.php switches the plugin off whatever the settings say.
	 */
	public static function active(): bool {
		if ( ( defined( 'SFCO_DISABLE' ) && SFCO_DISABLE ) || Guard::tripped() ) {
			return false;
		}

		$mode = Settings::get()['mode'];

		if ( 'on' === $mode ) {
			return true;
		}

		// The requests the checkout form sends while it is filled in carry the cookie too.
		return 'preview' === $mode && '1' === ( $_COOKIE[ self::COOKIE ] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * In preview mode `?sfco_preview=1` shows this checkout to that browser for a day, `?sfco_preview=0` ends it.
	 */
	public function preview_switch(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sets a display preference only.
		$asked = isset( $_GET[ self::PARAM ] ) ? sanitize_key( wp_unslash( $_GET[ self::PARAM ] ) ) : null;

		if ( null === $asked || 'preview' !== Settings::get()['mode'] || headers_sent() ) {
			return;
		}

		$on = '1' === $asked;

		setcookie( self::COOKIE, $on ? '1' : '', $on ? time() + DAY_IN_SECONDS : time() - DAY_IN_SECONDS, COOKIEPATH ?: '/', COOKIE_DOMAIN, is_ssl(), true );

		if ( $on ) {
			$_COOKIE[ self::COOKIE ] = '1';
		} else {
			unset( $_COOKIE[ self::COOKIE ] );
		}
	}
}
