<?php
/**
 * Test store only: lets the visitor of tests/run.mjs change the settings of the plugin and read the last order.
 * The test run copies this file into mu-plugins. It is never part of the release ZIP.
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The test store sends no e-mail.
add_filter( 'pre_wp_mail', '__return_false' );

add_action(
	'wp_loaded',
	static function (): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
		if ( ! isset( $_GET['sfco_test'] ) || ! class_exists( \Starfiniti\Checkout\Settings::class ) ) {
			return;
		}

		$action = sanitize_key( $_GET['sfco_test'] );

		if ( 'set' === $action ) {
			$changes = array();

			foreach ( array( 'mode', 'accent', 'company', 'vat_key', 'vat_required' ) as $key ) {
				if ( isset( $_GET[ $key ] ) ) {
					$changes[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
				}
			}

			wp_send_json( \Starfiniti\Checkout\Settings::save( $changes ) );
		}

		if ( 'trip' === $action ) {
			for ( $i = 0; $i < 3; $i++ ) {
				\Starfiniti\Checkout\Guard::record( new RuntimeException( 'made by the test' ) );
			}

			wp_send_json( \Starfiniti\Checkout\Guard::state() );
		}

		if ( 'reset' === $action ) {
			\Starfiniti\Checkout\Guard::reset();
			wp_send_json( \Starfiniti\Checkout\Guard::state() );
		}

		if ( 'order' === $action ) {
			$orders = wc_get_orders(
				array(
					'limit'   => 1,
					'orderby' => 'id',
					'order'   => 'DESC',
					'type'    => 'shop_order',
				)
			);
			$order  = $orders ? $orders[0] : null;

			wp_send_json(
				$order ? array(
					'id'       => $order->get_id(),
					'status'   => $order->get_status(),
					'total'    => (string) $order->get_total(),
					'shipping' => (string) $order->get_shipping_total(),
					'payment'  => $order->get_payment_method(),
					'email'    => $order->get_billing_email(),
					'company'  => $order->get_billing_company(),
					'city'     => $order->get_billing_city(),
					'items'    => count( $order->get_items() ),
					'flag'     => (string) $order->get_meta( \Starfiniti\Checkout\Company::META ),
					'vat'      => (string) $order->get_meta( \Starfiniti\Checkout\Company::vat_meta() ),
					'vat_meta' => \Starfiniti\Checkout\Company::vat_meta(),
					'count'    => (int) wc_get_orders(
						array(
							'limit'    => 1,
							'paginate' => true,
							'return'   => 'ids',
							'type'     => 'shop_order',
						)
					)->total,
				) : array( 'id' => 0, 'count' => 0 )
			);
		}
		// phpcs:enable
	}
);
