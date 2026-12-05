<?php
/**
 * The delivery step: the ways of delivery as tiles, and how much is left to free delivery.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The classic checkout lists the ways of delivery inside the order summary. On this page they are a step of the
 * form. The radio buttons carry the names, the values and the class WooCommerce gives them, so its script refreshes
 * the order when one is picked and the form sends the choice as before. The summary keeps one row with the price.
 *
 * The step is refreshed with the summary: WooCommerce swaps it as one more part of its answer.
 */
final class Delivery {

	private static bool $in_summary = false;

	public function register(): void {
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'fragment' ) );
		add_action( 'woocommerce_review_order_before_shipping', array( $this, 'enter_summary' ), PHP_INT_MAX );
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'leave_summary' ), PHP_INT_MIN );
		add_filter( 'wc_get_template', array( $this, 'summary_row' ), PHP_INT_MAX, 2 );
	}

	/**
	 * @param mixed $fragments Parts of the page WooCommerce swaps after the order was refreshed.
	 * @return mixed
	 */
	public function fragment( $fragments ) {
		return Guard::call(
			static function () use ( $fragments ) {
				if ( ! is_array( $fragments ) || ! Page::form() ) {
					return $fragments;
				}

				$fragments['.sfco-delivery'] = self::block();

				return $fragments;
			},
			$fragments
		);
	}

	public function enter_summary(): void {
		self::$in_summary = true;
	}

	public function leave_summary(): void {
		self::$in_summary = false;
	}

	/**
	 * In the order summary the delivery is one row with its price. Only once the delivery step is on the page, or on
	 * a refresh of a page that has it.
	 *
	 * @param mixed $template Template file chosen so far.
	 * @param mixed $name     Template asked for.
	 * @return mixed
	 */
	public function summary_row( $template, $name = '' ) {
		return Guard::call(
			static function () use ( $template, $name ) {
				if ( ! self::$in_summary || 'cart/cart-shipping.php' !== $name || ! ( Layout::delivery_printed() || wp_doing_ajax() ) || ! Page::form() ) {
					return $template;
				}

				$own = SFCO_PLUGIN_DIR . 'templates/shipping-total.php';

				return is_readable( $own ) ? $own : $template;
			},
			$template
		);
	}

	/**
	 * The step itself. A row of the billing fields, so the script of WooCommerce keeps it in its place when it sorts
	 * the address for a country. Nothing inside it is a row of its own.
	 */
	public static function block(): string {
		$cart  = WC()->cart;
		$attrs = 'class="form-row sfco-delivery" data-priority="' . Layout::DELIVERY_PRIORITY . '"';

		if ( ! $cart || ! $cart->needs_shipping() ) {
			// Nothing to send: the step is the address for the invoice.
			return '<div ' . $attrs . '>' . Layout::heading( __( 'Billing details', 'woocommerce' ), 'address' ) . '</div>'; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}

		$html = Layout::heading( __( 'Delivery', 'starfiniti-checkout' ), 'delivery' );

		if ( ! $cart->show_shipping() ) {
			// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The filter of WooCommerce for its own sentence.
			$html .= '<p class="sfco-delivery__note">' . wp_kses_post( apply_filters( 'woocommerce_shipping_may_be_available_html', __( 'Enter your address to view shipping options.', 'woocommerce' ) ) ) . '</p>'; // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		} else {
			$packages = WC()->shipping()->get_packages();

			foreach ( $packages as $index => $package ) {
				$html .= self::package( (int) $index, is_array( $package ) ? $package : array(), count( $packages ) );
			}

			$html .= self::progress( $packages );
		}

		return '<div ' . $attrs . '>' . $html . '</div>';
	}

	/**
	 * The ways of delivery for one package, as WooCommerce offers them.
	 *
	 * @param int                 $index   Number of the package.
	 * @param array<string,mixed> $package The package.
	 * @param int                 $count   How many packages the cart has.
	 */
	private static function package( int $index, array $package, int $count ): string {
		$rates  = array_filter( is_array( $package['rates'] ?? null ) ? $package['rates'] : array(), static fn( $rate ) => $rate instanceof \WC_Shipping_Rate );
		$chosen = self::chosen( $index, $rates );
		$html   = '';

		if ( $count > 1 ) {
			// phpcs:disable WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.WP.I18n.TextDomainMismatch, WordPress.WP.I18n.MissingTranslatorsComment -- The name WooCommerce gives a package.
			$name  = apply_filters( 'woocommerce_shipping_package_name', ( $index + 1 ) > 1 ? sprintf( _x( 'Shipping %d', 'shipping packages', 'woocommerce' ), $index + 1 ) : _x( 'Shipping', 'shipping packages', 'woocommerce' ), $index, $package );
			// phpcs:enable
			$html .= '<p class="sfco-delivery__package">' . wp_kses_post( (string) $name ) . '</p>';
		}

		if ( ! $rates ) {
			// phpcs:disable WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.WP.I18n.TextDomainMismatch -- The sentences of WooCommerce, through its own filters.
			$text = WC()->customer && WC()->customer->has_calculated_shipping()
				? apply_filters( 'woocommerce_no_shipping_available_html', __( 'There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.', 'woocommerce' ) )
				: apply_filters( 'woocommerce_shipping_may_be_available_html', __( 'Enter your address to view shipping options.', 'woocommerce' ) );
			// phpcs:enable

			return $html . '<p class="sfco-delivery__note">' . wp_kses_post( (string) $text ) . '</p>';
		}

		$html .= '<div class="sfco-rates">';

		foreach ( $rates as $rate ) {
			$html .= self::tile( $index, $rate, $rate->get_id() === $chosen );
		}

		return $html . '</div>';
	}

	/**
	 * The way of delivery picked for a package: the choice of the buyer, else the only one there is.
	 *
	 * @param int                                  $index Number of the package.
	 * @param array<string|int, \WC_Shipping_Rate> $rates Ways offered.
	 */
	private static function chosen( int $index, array $rates ): string {
		$session = WC()->session ? WC()->session->get( 'chosen_shipping_methods' ) : array();
		$chosen  = is_array( $session ) ? (string) ( $session[ $index ] ?? '' ) : '';

		foreach ( $rates as $rate ) {
			if ( $rate->get_id() === $chosen ) {
				return $chosen;
			}
		}

		return 1 === count( $rates ) ? (string) reset( $rates )->get_id() : $chosen;
	}

	/**
	 * One way of delivery. The radio button is the one WooCommerce prints, with its name, value, class and index.
	 */
	private static function tile( int $index, \WC_Shipping_Rate $rate, bool $checked ): string {
		$id     = 'shipping_method_' . $index . '_' . sanitize_title( $rate->get_id() );
		$pickup = self::is_pickup( $rate );
		$note   = self::note( $rate );

		ob_start();
		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The action of WooCommerce after each way of delivery, where plugins add a pickup point.
		do_action( 'woocommerce_after_shipping_rate', $rate, $index );
		$extra = trim( (string) ob_get_clean() );

		return '<div class="sfco-rate' . ( $pickup ? ' sfco-rate--pickup' : '' ) . '">'
			. sprintf(
				'<input type="radio" name="shipping_method[%1$d]" data-index="%1$d" id="%2$s" value="%3$s" class="shipping_method"%4$s />',
				$index,
				esc_attr( $id ),
				esc_attr( $rate->get_id() ),
				$checked ? ' checked="checked"' : ''
			)
			. '<label for="' . esc_attr( $id ) . '">'
			. '<span class="sfco-rate__icon">' . Layout::icon( $pickup ? 'store' : 'truck' ) . '</span>'
			. '<span class="sfco-rate__name">' . wp_kses_post( $rate->get_label() ) . '</span>'
			. ( '' !== $note ? '<span class="sfco-rate__note">' . esc_html( $note ) . '</span>' : '' )
			. '<span class="sfco-rate__price">' . self::price( $rate ) . '</span>'
			. '</label>'
			. ( '' !== $extra ? '<div class="sfco-rate__extra">' . $extra . '</div>' : '' )
			. '</div>';
	}

	private static function is_pickup( \WC_Shipping_Rate $rate ): bool {
		// phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The list WooCommerce keeps of ways to pick an order up.
		$pickup = (array) apply_filters( 'woocommerce_local_pickup_methods', array( 'legacy_local_pickup', 'local_pickup' ) );

		return in_array( $rate->get_method_id(), array_merge( $pickup, array( 'pickup_location' ) ), true );
	}

	/**
	 * A line under the name: the description the store gave the way of delivery, or the address of a pickup.
	 */
	private static function note( \WC_Shipping_Rate $rate ): string {
		$note = method_exists( $rate, 'get_description' ) ? (string) $rate->get_description() : '';

		if ( '' === $note ) {
			$meta = $rate->get_meta_data();
			$note = is_string( $meta['pickup_address'] ?? null ) ? $meta['pickup_address'] : '';
		}

		return trim( wp_strip_all_tags( $note ) );
	}

	/**
	 * The price of a way of delivery as the cart shows prices, or "Free".
	 */
	public static function price( \WC_Shipping_Rate $rate ): string {
		$cost = (float) $rate->get_cost();
		$tax  = (float) $rate->get_shipping_tax();

		if ( $cost <= 0 ) {
			return '<span class="sfco-free-price">' . esc_html__( 'Free', 'starfiniti-checkout' ) . '</span>';
		}

		if ( WC()->cart && WC()->cart->display_prices_including_tax() ) {
			return wc_price( $cost + $tax ) . ( $tax > 0 && ! wc_prices_include_tax() ? ' <small class="tax_label">' . WC()->countries->inc_tax_or_vat() . '</small>' : '' );
		}

		return wc_price( $cost ) . ( $tax > 0 && wc_prices_include_tax() ? ' <small class="tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>' : '' );
	}

	/**
	 * The price for the row of the order summary.
	 *
	 * @param mixed $rates  Ways offered for the package.
	 * @param mixed $chosen The way picked.
	 */
	public static function summary_price( $rates, $chosen ): string {
		$rates = array_filter( is_array( $rates ) ? $rates : array(), static fn( $rate ) => $rate instanceof \WC_Shipping_Rate );
		$rate  = $rates[ (string) $chosen ] ?? ( 1 === count( $rates ) ? reset( $rates ) : null );

		return $rate instanceof \WC_Shipping_Rate ? self::price( $rate ) : '<span class="sfco-delivery__pending">' . esc_html__( 'Enter your address', 'starfiniti-checkout' ) . '</span>';
	}

	/**
	 * How much is left to free delivery, where the store offers it from an amount on.
	 *
	 * @param mixed $packages Packages of the cart.
	 */
	private static function progress( $packages ): string {
		$package = is_array( $packages ) ? reset( $packages ) : null;

		if ( ! is_array( $package ) || ! class_exists( '\WC_Shipping_Zones' ) ) {
			return '';
		}

		$rates  = array_filter( (array) ( $package['rates'] ?? array() ), static fn( $rate ) => $rate instanceof \WC_Shipping_Rate );
		$chosen = self::chosen( 0, $rates );

		foreach ( $rates as $rate ) {
			if ( 'free_shipping' === $rate->get_method_id() ) {
				$text = $rate->get_id() === $chosen ? __( 'Delivery is free.', 'starfiniti-checkout' ) : __( 'Free delivery is available for this order.', 'starfiniti-checkout' );

				return '<div class="sfco-free sfco-free--done"><p>' . Layout::icon( 'gift' ) . '<span>' . esc_html( $text ) . '</span></p></div>';
			}
		}

		$minimum = self::free_from( $package );

		if ( null === $minimum ) {
			return '';
		}

		$left = $minimum['amount'] - $minimum['total'];

		if ( $left <= 0 ) {
			return '';
		}

		$share = max( 0, min( 100, (int) round( $minimum['total'] / $minimum['amount'] * 100 ) ) );

		return '<div class="sfco-free"><p>' . Layout::icon( 'truck' ) . '<span>'
			/* translators: %s: amount still to add to the cart */
			. sprintf( esc_html__( '%s more for free delivery.', 'starfiniti-checkout' ), '<strong>' . wc_price( $left ) . '</strong>' )
			. '</span></p><span class="sfco-free__track" aria-hidden="true"><span class="sfco-free__fill" style="width:' . $share . '%"></span></span></div>';
	}

	/**
	 * The amount from which the zone of the package delivers for free, and the amount of the cart counted the way
	 * WooCommerce counts it for that. Null where free delivery needs a coupon or is not offered.
	 *
	 * @param array<string,mixed> $package The package.
	 * @return array{amount: float, total: float}|null
	 */
	private static function free_from( array $package ): ?array {
		$zone = \WC_Shipping_Zones::get_zone_matching_package( $package );

		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( ! $method instanceof \WC_Shipping_Free_Shipping || ! in_array( $method->requires, array( 'min_amount', 'either' ), true ) || (float) $method->min_amount <= 0 ) {
				continue;
			}

			$cart  = WC()->cart;
			$total = (float) $cart->get_displayed_subtotal();

			if ( 'yes' !== $method->ignore_discounts ) {
				$total -= (float) $cart->get_discount_total();

				if ( $cart->display_prices_including_tax() ) {
					$total -= (float) $cart->get_discount_tax();
				}
			}

			return array(
				'amount' => (float) $method->min_amount,
				'total'  => round( $total, wc_get_price_decimals() ),
			);
		}

		return null;
	}
}
