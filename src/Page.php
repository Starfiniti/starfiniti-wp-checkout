<?php
/**
 * The checkout page: its own template around the classic WooCommerce checkout.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The form itself, its fields, the order summary and the payment methods are drawn by WooCommerce, from its own
 * templates and through its own script. This class only puts them on a page of the plugin and adds a stylesheet.
 * No WooCommerce template is copied and no WooCommerce markup is rewritten.
 */
final class Page {

	/**
	 * After themes and checkout plugins chose their template, and just before a page builder that draws the
	 * page ahead of time (Breakdance, at one million) looks at the choice.
	 */
	private const PRIORITY = 999999;

	/**
	 * True while the page draws the checkout of WooCommerce.
	 */
	private static bool $drawing = false;

	public function register(): void {
		add_filter( 'template_include', array( $this, 'template' ), self::PRIORITY );
		add_filter( 'wc_get_template', array( $this, 'own_template_of_woocommerce' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'mark_total' ), PHP_INT_MAX );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Draws the checkout of WooCommerce: the form, the "order received" page or the "pay for order" page.
	 */
	public static function draw(): string {
		self::$drawing = true;

		try {
			return (string) do_shortcode( '[woocommerce_checkout]' );
		} finally {
			self::$drawing = false;
		}
	}

	/**
	 * Marks the total and the payment method of the order on "order received" and "pay for order", so the
	 * stylesheet can set the total apart and leave out the payment method where the page already names it.
	 * Only while the page is drawn: e-mails and the other screens get the rows as they are.
	 *
	 * @param mixed $rows Rows under the products: subtotal, shipping, total and so on.
	 * @return mixed
	 */
	public function mark_total( $rows ) {
		return Guard::call(
			static function () use ( $rows ) {
				if ( ! self::$drawing || ! is_array( $rows ) ) {
					return $rows;
				}

				foreach ( array( 'order_total' => 'sfco-order-total', 'payment_method' => 'sfco-order-method' ) as $key => $class ) {
					if ( isset( $rows[ $key ]['value'] ) && is_string( $rows[ $key ]['value'] ) ) {
						$rows[ $key ]['value'] = '<span class="' . $class . '">' . $rows[ $key ]['value'] . '</span>';
					}
				}

				return $rows;
			},
			$rows
		);
	}

	/**
	 * True on the checkout page, the "order received" page and the "pay for order" page while this checkout is in
	 * use, and on the requests the checkout form sends while it is filled in.
	 */
	public static function applies(): bool {
		return Mode::active() && function_exists( 'is_checkout' ) && is_checkout() && ! FunnelKit::owns_request();
	}

	/**
	 * True on the checkout form of this plugin and on the requests the form sends while it is filled in. False on
	 * "order received" and "pay for order".
	 */
	public static function form(): bool {
		return self::applies() && 'form' === self::step();
	}

	public static function file(): string {
		return SFCO_PLUGIN_DIR . 'templates/checkout.php';
	}

	/**
	 * Which of the three pages this is: form, received or pay.
	 */
	public static function step(): string {
		if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return 'received';
		}

		return function_exists( 'is_checkout_pay_page' ) && is_checkout_pay_page() ? 'pay' : 'form';
	}

	/**
	 * @param mixed $template Template chosen so far.
	 * @return mixed
	 */
	public function template( $template ) {
		return Guard::call(
			static function () use ( $template ) {
				if ( ! self::applies() || ! is_readable( self::file() ) ) {
					return $template;
				}

				/**
				 * Fires once the page of this plugin was chosen for the request, before anything is drawn.
				 */
				do_action( 'sfco_before_page' );

				return self::file();
			},
			$template
		);
	}

	/**
	 * On the page of this plugin WooCommerce draws the checkout and the order from its own templates, also where a
	 * theme or a page builder replaced them. The stylesheet of the plugin is written for the markup of WooCommerce.
	 *
	 * @param mixed $template Template file chosen so far.
	 * @param mixed $name     Template asked for, such as "checkout/form-checkout.php".
	 * @return mixed
	 */
	public function own_template_of_woocommerce( $template, $name = '' ) {
		return Guard::call(
			static function () use ( $template, $name ) {
				if ( ! is_string( $name ) || ! ( str_starts_with( $name, 'checkout/' ) || str_starts_with( $name, 'order/' ) || 'global/form-login.php' === $name ) || str_contains( $name, '..' ) || ! self::applies() ) {
					return $template;
				}

				$own = WC()->plugin_path() . '/templates/' . $name;

				return is_readable( $own ) ? $own : $template;
			},
			$template
		);
	}

	public function assets(): void {
		Guard::call(
			static function (): void {
				if ( ! self::applies() ) {
					return;
				}

				wp_enqueue_style( 'sfco-checkout', SFCO_PLUGIN_URL . 'assets/checkout.css', array(), SFCO_VERSION );

				$accent = Settings::get()['accent'];

				if ( '' !== $accent ) {
					wp_add_inline_style( 'sfco-checkout', 'body.sfco{--sfco-accent:' . $accent . ';}' );
				}

				wp_enqueue_script( 'sfco-checkout', SFCO_PLUGIN_URL . 'assets/checkout.js', array(), SFCO_VERSION, array( 'in_footer' => true ) );
			}
		);
	}

	/**
	 * @param mixed $classes Classes of the body element.
	 * @return mixed
	 */
	public function body_class( $classes ) {
		return Guard::call(
			static function () use ( $classes ) {
				if ( ! is_array( $classes ) || ! self::applies() ) {
					return $classes;
				}

				$classes[] = 'sfco';
				$classes[] = 'sfco-' . self::step();

				return $classes;
			},
			$classes
		);
	}

	/**
	 * The logo for the header of the page: the picture from the settings, the logo of the site, or its name.
	 */
	public static function logo(): string {
		$name = get_bloginfo( 'name' );
		$id   = Settings::get()['logo'];

		if ( $id <= 0 && has_custom_logo() ) {
			$id = (int) get_theme_mod( 'custom_logo' );
		}

		$image = $id > 0 ? wp_get_attachment_image( $id, 'medium', false, array( 'class' => 'sfco-logo__image', 'alt' => $name, 'loading' => 'eager' ) ) : '';

		return '' !== $image ? $image : '<span class="sfco-logo__name">' . esc_html( $name ) . '</span>';
	}

	/**
	 * Links for the foot of the page: the terms and the privacy policy of the store.
	 *
	 * @return array<string, string> Address => title.
	 */
	public static function links(): array {
		$links = array();
		$terms = function_exists( 'wc_terms_and_conditions_page_id' ) ? (int) wc_terms_and_conditions_page_id() : 0;

		if ( $terms > 0 && 'publish' === get_post_status( $terms ) ) {
			$links[ (string) get_permalink( $terms ) ] = get_the_title( $terms );
		}

		$privacy = (int) get_option( 'wp_page_for_privacy_policy' );

		if ( $privacy > 0 && 'publish' === get_post_status( $privacy ) ) {
			$links[ (string) get_permalink( $privacy ) ] = get_the_title( $privacy );
		}

		return $links;
	}
}
