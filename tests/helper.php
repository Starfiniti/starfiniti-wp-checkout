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

// The test store sends no e-mail. It keeps the last ones for the visitor to read.
add_filter(
	'pre_wp_mail',
	static function ( $sent, $mail ) {
		$kept   = (array) get_option( 'sfco_test_mail', array() );
		$kept[] = array(
			'to'      => implode( ',', (array) ( $mail['to'] ?? '' ) ),
			'subject' => (string) ( $mail['subject'] ?? '' ),
			'message' => (string) ( $mail['message'] ?? '' ),
		);
		update_option( 'sfco_test_mail', array_slice( $kept, -6 ), false );

		return false;
	},
	10,
	2
);

// Stand-ins for what a real store may have switched on beside this plugin. The visitor switches them on and off.
if ( '1' === get_option( 'sfco_test_fakes' ) ) {
	// A page builder that replaces a WooCommerce template and puts a box of its own around the order, as Breakdance does.
	add_filter(
		'wc_get_template',
		static function ( $template, $name ) {
			return 'checkout/form-checkout.php' === $name ? SFCO_PLUGIN_DIR . 'tests/fake-form-checkout.php' : $template;
		},
		10,
		2
	);
	add_action(
		'woocommerce_checkout_before_order_review_heading',
		static function (): void {
			echo '<div class="fake-builder-order-column">';
		}
	);
	add_action(
		'woocommerce_checkout_after_order_review',
		static function (): void {
			echo '</div>';
		}
	);

	// The same page builder draws every page ahead of time and hands WordPress a template that prints the result.
	// It replaces the template with one of its own unless it is told to keep it.
	add_filter(
		'template_include',
		static function ( $file ) {
			if ( apply_filters( 'breakdance_should_override_template', true, $file ) && str_contains( (string) $file, 'starfiniti-checkout/templates' ) ) {
				$file = get_page_template();
			}

			ob_start();
			include $file;
			$GLOBALS['sfco_fake_page'] = (string) ob_get_clean();

			return SFCO_PLUGIN_DIR . 'tests/fake-relay.php';
		},
		1000000
	);

	// An SEO plugin that draws the content of the page once in its head, for the description, as Rank Math does.
	add_action(
		'wp_head',
		static function (): void {
			if ( function_exists( 'is_checkout' ) && is_checkout() ) {
				// Where the page is built with the page builder, its checkout element is in that content. It takes the
				// payment out of the order box for a place of its own and leaves it out, as Breakdance does.
				if ( ! is_order_received_page() && ! is_checkout_pay_page() ) {
					remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
					ob_start();
					do_action( 'woocommerce_checkout_order_review' );
					woocommerce_checkout_payment();
					ob_end_clean();
				}

				do_shortcode( (string) get_post_field( 'post_content', (int) get_queried_object_id() ) );
			}
		},
		1
	);

	// WooCommerce Stripe Gateway with Adaptive Pricing: it prints the session it holds after the payment and brings the
	// session up to date on a refresh of the order. The stand-in counts how often it was brought up to date.
	if ( ! class_exists( 'WC_Stripe_Checkout_Session_Lifecycle' ) ) {
		// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Generic.Classes.OpeningBraceSameLine.ContentAfterBrace
		final class WC_Stripe_Checkout_Session_Lifecycle {
			/**
			 * Times the session was brought up to date in this request.
			 *
			 * @var int
			 */
			public static $synced = 0;

			/**
			 * @param array $fragments Parts of the page WooCommerce swaps.
			 */
			public function add_classic_fragment( array $fragments ): array {
				++self::$synced;
				$fragments['#wc-stripe-checkout-session-data'] = self::element();

				return $fragments;
			}

			public static function element(): string {
				return '<div id="wc-stripe-checkout-session-data" data-synced="' . self::$synced . '" hidden></div>';
			}
		}
	}
	add_action(
		'woocommerce_review_order_after_payment',
		static function (): void {
			echo WC_Stripe_Checkout_Session_Lifecycle::element(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	);

	// A checkout plugin that takes the checkout page of the store over unless it is told to leave it, as FunnelKit does.
	add_filter(
		'template_include',
		static function ( $file ) {
			$takes = function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() && ! apply_filters( 'wfacp_skip_checkout_page_detection', false );

			return $takes ? SFCO_PLUGIN_DIR . 'tests/fake-checkout-plugin.php' : $file;
		},
		99
	);
}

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

		if ( 'fakes' === $action ) {
			update_option( 'sfco_test_fakes', isset( $_GET['on'] ) && '1' === $_GET['on'] ? '1' : '0' );
			wp_send_json( array( 'fakes' => get_option( 'sfco_test_fakes' ) ) );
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

		// The last e-mail to an address, and the pictures WordPress would put into it before sending it.
		if ( 'mail' === $action ) {
			$to   = sanitize_email( wp_unslash( $_GET['to'] ?? '' ) );
			$last = null;

			foreach ( (array) get_option( 'sfco_test_mail', array() ) as $mail ) {
				$last = $to === $mail['to'] ? $mail : $last;
			}

			if ( null === $last ) {
				wp_send_json( array( 'found' => false ) );
			}

			require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
			$mailer = new PHPMailer\PHPMailer\PHPMailer( true );
			$mailer->isHTML( true );
			$mailer->Body = $last['message'];
			do_action_ref_array( 'phpmailer_init', array( &$mailer ) );

			wp_send_json(
				array(
					'found'    => true,
					'subject'  => $last['subject'],
					'message'  => $last['message'],
					'pictures' => array_map(
						static fn( $file ) => array(
							'cid'         => $file[7],
							'type'        => $file[4],
							'disposition' => $file[6],
							'data'        => base64_encode( $file[0] ),
						),
						$mailer->getAttachments()
					),
				)
			);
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
					'first'    => $order->get_billing_first_name(),
					'last'     => $order->get_billing_last_name(),
					'street'   => $order->get_billing_address_1(),
					'postcode' => $order->get_billing_postcode(),
					'country'  => $order->get_billing_country(),
					'phone'    => $order->get_billing_phone(),
					'method'   => implode( ',', array_map( static fn( $line ) => $line->get_method_id(), $order->get_shipping_methods() ) ),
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
