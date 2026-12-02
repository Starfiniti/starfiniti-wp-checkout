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

	public function register(): void {
		// After the theme and the page builder chose their template.
		add_filter( 'template_include', array( $this, 'template' ), PHP_INT_MAX );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
	}

	/**
	 * True on the checkout page, the "order received" page and the "pay for order" page while this checkout is in use.
	 */
	public static function applies(): bool {
		return Mode::active() && function_exists( 'is_checkout' ) && is_checkout();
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
				$ours = SFCO_PLUGIN_DIR . 'templates/checkout.php';

				return self::applies() && is_readable( $ours ) ? $ours : $template;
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
