<?php
/**
 * Gives the card form of Stripe its session before the page is drawn.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * With Adaptive Pricing switched on, WooCommerce Stripe Gateway (from 11.2) opens a Checkout Session at Stripe for the
 * cart and keeps its id in the WooCommerce session of the visitor. It prints the id after the payment in a hidden
 * element, and its card form keeps the id it read when it was drawn. Every refresh of the order brings the id again.
 * When it is not the one the form keeps, the form shows "We couldn't update your order total. Please refresh the page
 * and try again." after every refresh, and the card cannot be paid. Stripe then sends a blur through every field, a
 * plugin for cash on delivery refreshes the order on that blur, and the page jumps to the notice round and round.
 *
 * Stripe opens the session on the first refresh of the order, not on the page. On the first live store a discount
 * plugin asks the server at the same moment, writes the WooCommerce session back without the new id, and the next
 * refresh opens a second session. The same with a session kept from yesterday that has expired: the page prints it,
 * the first refresh replaces it. So the session is brought up to date while the page is drawn, before Stripe prints
 * its id, and every request of the page finds it. Stripe's own call for a refresh of the order does the work, with
 * its own checks of the cart and its own handling of errors; the answer is not used. Without Stripe, without Adaptive
 * Pricing (Stripe checks) or with a Stripe that has no such call, nothing happens.
 */
final class Stripe {

	private const LIFECYCLE = 'WC_Stripe_Checkout_Session_Lifecycle';

	private static bool $done = false;

	public function register(): void {
		// Stripe prints its element on the same action, at the default priority.
		add_action( 'woocommerce_review_order_after_payment', array( $this, 'fresh_session' ), 5 );
	}

	public function fresh_session(): void {
		Guard::call(
			static function () {
				if ( self::$done || wp_doing_ajax() || ! Page::form() || ! class_exists( self::LIFECYCLE ) || ! method_exists( self::LIFECYCLE, 'add_classic_fragment' ) ) {
					return;
				}

				if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
					return;
				}

				// Once per page: a plugin may draw the checkout ahead of the page.
				self::$done = true;
				$lifecycle  = self::LIFECYCLE;

				( new $lifecycle() )->add_classic_fragment( array() );
			}
		);
	}
}
