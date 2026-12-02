<?php
/**
 * A test of the checkout of this store, as a visitor meets it.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Puts one product in a cart and opens the checkout page, over HTTP and without a login. It reads the page and
 * never sends the form, so no order is made. It works in every mode: with the plugin switched off it tells
 * whether the checkout page of the store itself is fit to sell, which is what the store falls back to.
 */
final class Health {

	/**
	 * @param int $product_id Product to put in the cart. 0: the first simple product that can be bought.
	 * @return array{ok: bool, lines: array<int, array{ok: bool, name: string, detail: string}>}
	 */
	public static function run( int $product_id = 0 ): array {
		$lines = array();
		$add   = static function ( bool $ok, string $name, string $detail = '' ) use ( &$lines ): bool {
			$lines[] = array(
				'ok'     => $ok,
				'name'   => $name,
				'detail' => $detail,
			);

			return $ok;
		};

		$product_id = $product_id > 0 ? $product_id : self::product();

		if ( ! $add( $product_id > 0, 'a product that can be bought', $product_id > 0 ? '#' . $product_id : 'none found' ) ) {
			return self::result( $lines );
		}

		$mode   = Settings::get()['mode'];
		$ours   = Mode::active() || ( 'preview' === $mode && ! Guard::tripped() && ! ( defined( 'SFCO_DISABLE' ) && SFCO_DISABLE ) );
		$jar    = 'preview' === $mode ? array( Mode::COOKIE => new \WP_Http_Cookie( array( 'name' => Mode::COOKIE, 'value' => '1' ) ) ) : array();
		$get    = static function ( string $url ) use ( &$jar ) {
			$ask = static function () use ( $url, &$jar ) {
				return wp_remote_get(
					$url,
					array(
						'timeout'     => 60,
						'redirection' => 0,
						'sslverify'   => false,
						'cookies'     => array_values( $jar ),
						'headers'     => array( 'Cache-Control' => 'no-cache' ),
					)
				);
			};

			$response = $ask();

			// A connection that drops says nothing about the checkout. Asked once more, a store that is up answers.
			if ( is_wp_error( $response ) ) {
				sleep( 2 );
				$response = $ask();
			}

			if ( ! is_wp_error( $response ) ) {
				foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
					$jar[ $cookie->name ] = $cookie;
				}
			}

			return $response;
		};

		$get(
			add_query_arg(
				array(
					'add-to-cart' => $product_id,
					'quantity'    => 1,
				),
				home_url( '/' )
			)
		);

		if ( ! $add( isset( $jar['woocommerce_items_in_cart'] ), 'the product goes into the cart' ) ) {
			return self::result( $lines );
		}

		$url      = wc_get_checkout_url();
		$response = $get( $url );
		$hops     = 0;

		while ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 301, 302, 303, 307 ), true ) && $hops < 4 ) {
			$url      = (string) wp_remote_retrieve_header( $response, 'location' );
			$response = $get( str_starts_with( $url, 'http' ) ? $url : home_url( $url ) );
			++$hops;
		}

		if ( is_wp_error( $response ) ) {
			$add( false, 'the checkout page answers', $response->get_error_message() );

			return self::result( $lines );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		$tag  = 1 === preg_match( '/<body[^>]*class="([^"]*)"/', $body, $found ) ? ' ' . $found[1] . ' ' : '';

		$add( 200 === $code, 'the checkout page answers', 'HTTP ' . $code . ( $hops ? ' after ' . $hops . ' redirects' : '' ) );
		$add( 1 !== preg_match( '/critical error on (this|your) (web)?site|<b>Fatal error<\/b>|PHP Fatal error|Uncaught (Error|Exception|TypeError)/i', $body ), 'no error page' );

		if ( $ours ) {
			$add( str_contains( $tag, ' sfco ' ), 'the page is the page of this plugin' );
			$add( str_contains( $body, 'assets/checkout.css' ), 'the stylesheet of this plugin is on the page' );
		} else {
			$add( ! str_contains( $tag, ' sfco ' ), 'the page is the checkout page of the store itself', 'mode ' . $mode . ( Guard::tripped() ? ', standing aside after errors' : '' ) );
		}

		$add( 1 === preg_match( '/<form[^>]*\bname="checkout"/', $body ) && str_contains( $body, 'woocommerce-process-checkout-nonce' ), 'the classic checkout form is on the page' );

		$missing = array();

		foreach ( array( 'billing_first_name', 'billing_last_name', 'billing_email' ) as $field ) {
			if ( 1 !== preg_match( '/<input[^>]*\bname="' . $field . '"/', $body ) ) {
				$missing[] = $field;
			}
		}

		$add( ! $missing, 'name and e-mail fields are there', implode( ', ', $missing ) );
		$add( preg_match_all( '/<input[^>]*\bname="payment_method"/', $body ) > 0, 'a payment method is offered' );
		$add( str_contains( $body, 'id="place_order"' ), 'the button that places the order is there' );
		$add( str_contains( $body, 'woocommerce-checkout-review-order-table' ), 'the order summary is there' );

		return self::result( $lines );
	}

	/**
	 * The first published simple product that is in stock and has a price.
	 */
	private static function product(): int {
		foreach ( wc_get_products(
			array(
				'status'       => 'publish',
				'type'         => 'simple',
				'stock_status' => 'instock',
				'limit'        => 20,
				'orderby'      => 'ID',
				'order'        => 'ASC',
			)
		) as $product ) {
			if ( $product->is_purchasable() && (float) $product->get_price() > 0 && ! $product->is_sold_individually() ) {
				return $product->get_id();
			}
		}

		return 0;
	}

	/**
	 * @param array<int, array{ok: bool, name: string, detail: string}> $lines Lines of the test.
	 */
	private static function result( array $lines ): array {
		return array(
			'ok'    => ! in_array( false, array_column( $lines, 'ok' ), true ),
			'lines' => $lines,
		);
	}
}
