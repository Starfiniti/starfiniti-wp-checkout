<?php
/**
 * The order summary beside the form: a heading, a picture of each product, the saving, and a coupon field.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The summary is the table of WooCommerce. What this class adds goes in through the actions and filters WooCommerce
 * calls while it draws the table, and only while it draws it on the page of this plugin. The cart, the mini cart and
 * the e-mails get the names and prices as they are.
 */
final class Summary {

	private static bool $in_items = false;

	public function register(): void {
		add_action( 'woocommerce_checkout_order_review', array( $this, 'head' ), 5 );
		add_action( 'woocommerce_checkout_order_review', array( $this, 'coupon' ), 15 );
		add_action( 'woocommerce_review_order_before_cart_contents', array( $this, 'enter_items' ), PHP_INT_MAX );
		add_action( 'woocommerce_review_order_after_cart_contents', array( $this, 'leave_items' ), PHP_INT_MIN );
		add_filter( 'woocommerce_cart_item_name', array( $this, 'item_name' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_cart_item_subtotal', array( $this, 'item_price' ), PHP_INT_MAX, 2 );
	}

	public function enter_items(): void {
		self::$in_items = true;
	}

	public function leave_items(): void {
		self::$in_items = false;
	}

	/**
	 * The heading of the summary with the way back to the cart, and the bar that opens the summary on a phone.
	 * WooCommerce refreshes only the table, so both stay as they are.
	 */
	public function head(): void {
		Guard::call(
			static function (): void {
				if ( ! Page::form() ) {
					return;
				}

				$show = __( 'Show order summary', 'starfiniti-checkout' );
				?>
				<div class="sfco-summary-head">
					<h2 class="sfco-summary-title"><?php esc_html_e( 'Order summary', 'starfiniti-checkout' ); ?></h2>
					<a class="sfco-summary-edit" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Edit cart', 'starfiniti-checkout' ); ?></a>
				</div>
				<button type="button" class="sfco-summary-toggle" aria-expanded="false">
					<span class="sfco-summary-toggle__label" data-show="<?php echo esc_attr( $show ); ?>" data-hide="<?php esc_attr_e( 'Hide order summary', 'starfiniti-checkout' ); ?>"><?php echo esc_html( $show ); ?></span>
					<?php echo Layout::icon( 'down' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed SVG. ?>
					<strong class="sfco-summary-toggle__total"></strong>
				</button>
				<?php
			}
		);
	}

	/**
	 * A coupon field under the products. The script applies the code the way the coupon form of WooCommerce does.
	 * Without the script the field stays hidden and the form of WooCommerce above the checkout does the work.
	 */
	public function coupon(): void {
		Guard::call(
			static function (): void {
				if ( ! Page::form() || ! wc_coupons_enabled() ) {
					return;
				}

				// phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- The words of WooCommerce for its own coupon form.
				?>
				<div class="sfco-coupon">
					<label class="screen-reader-text" for="sfco-coupon-code"><?php esc_html_e( 'Coupon code', 'woocommerce' ); ?></label>
					<input type="text" id="sfco-coupon-code" class="input-text" placeholder="<?php esc_attr_e( 'Coupon code', 'woocommerce' ); ?>" autocomplete="off" />
					<button type="button" class="button sfco-coupon__apply"><?php esc_html_e( 'Apply coupon', 'woocommerce' ); ?></button>
					<div class="sfco-coupon__note" role="status"></div>
				</div>
				<?php
				// phpcs:enable
			}
		);
	}

	/**
	 * The picture of the product with the quantity on it, the name, and the saving where the price is lowered.
	 *
	 * @param mixed $name      Name of the product, maybe a link.
	 * @param mixed $cart_item The line of the cart.
	 * @return mixed
	 */
	public function item_name( $name, $cart_item = array() ) {
		return Guard::call(
			static function () use ( $name, $cart_item ) {
				$product = is_array( $cart_item ) ? ( $cart_item['data'] ?? null ) : null;

				if ( ! self::$in_items || ! is_string( $name ) || ! $product instanceof \WC_Product || ! Page::form() ) {
					return $name;
				}

				$quantity = (int) ( $cart_item['quantity'] ?? 1 );
				$image    = $product->get_image( 'woocommerce_thumbnail', array( 'class' => 'sfco-thumb__image', 'alt' => '' ) );
				$saving   = self::saving( $product );

				return '<span class="sfco-thumb">' . $image . '<span class="sfco-thumb__quantity"><span class="screen-reader-text">' . esc_html__( 'Quantity', 'woocommerce' ) . ': </span>' . $quantity . '</span></span>' // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
					. '<span class="sfco-item-name">' . $name . '</span>'
					/* translators: %s: share of the price saved, a whole number */
					. ( $saving > 0 ? '<span class="sfco-saving">' . esc_html( sprintf( __( 'Save %s%%', 'starfiniti-checkout' ), $saving ) ) . '</span>' : '' );
			},
			$name
		);
	}

	/**
	 * The price before it was lowered, struck through, over the price paid.
	 *
	 * @param mixed $subtotal  Price of the line, formatted.
	 * @param mixed $cart_item The line of the cart.
	 * @return mixed
	 */
	public function item_price( $subtotal, $cart_item = array() ) {
		return Guard::call(
			static function () use ( $subtotal, $cart_item ) {
				$product = is_array( $cart_item ) ? ( $cart_item['data'] ?? null ) : null;

				if ( ! self::$in_items || ! is_string( $subtotal ) || ! $product instanceof \WC_Product || self::saving( $product ) <= 0 || ! Page::form() ) {
					return $subtotal;
				}

				$args    = array(
					'qty'   => max( 1, (int) ( $cart_item['quantity'] ?? 1 ) ),
					'price' => (float) $product->get_regular_price(),
				);
				$regular = WC()->cart && WC()->cart->display_prices_including_tax() ? wc_get_price_including_tax( $product, $args ) : wc_get_price_excluding_tax( $product, $args );

				return '<del class="sfco-was">' . wc_price( $regular ) . '</del> ' . $subtotal;
			},
			$subtotal
		);
	}

	/**
	 * How much of the regular price is saved, in whole percent. Zero where the price is not lowered.
	 */
	private static function saving( \WC_Product $product ): int {
		$regular = (float) $product->get_regular_price();
		$price   = (float) $product->get_price();

		if ( $regular <= 0 || $price <= 0 || $price >= $regular ) {
			return 0;
		}

		return (int) round( ( $regular - $price ) / $regular * 100 );
	}
}
