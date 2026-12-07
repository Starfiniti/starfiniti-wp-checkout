<?php
/**
 * The order of the checkout form: contact, delivery and payment as three numbered steps, the order on the side.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce prints the form from its own templates. This class only uses the hooks and filters WooCommerce offers
 * for that: the e-mail address comes first under "Contact", the delivery step follows it, and the payment moves
 * from the order box to under the details of the buyer, under "Payment". The stylesheet numbers the steps.
 */
final class Layout {

	/**
	 * Before the first name (10). The script of WooCommerce sorts the rows of the address by this number.
	 */
	public const DELIVERY_PRIORITY = 5;

	private const EMAIL_PRIORITY = 4;

	private static bool $delivery_printed = false;

	private static bool $payment_moved = false;

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'email_first' ), 30 );
		add_filter( 'woocommerce_form_field', array( $this, 'around_email' ), PHP_INT_MAX, 2 );
		add_action( 'woocommerce_after_checkout_billing_form', array( $this, 'delivery_if_missing' ), PHP_INT_MAX );
		add_action( 'woocommerce_checkout_after_customer_details', array( $this, 'delivery_if_missing' ), 1 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'new_form' ), 0 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'move_payment' ), PHP_INT_MAX );
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'payment_heading' ), PHP_INT_MAX );
		add_action( 'woocommerce_review_order_after_submit', array( $this, 'secure_note' ) );
	}

	/**
	 * True once the delivery step is on the page. Until then the order summary keeps the choice of WooCommerce.
	 */
	public static function delivery_printed(): bool {
		return self::$delivery_printed;
	}

	/**
	 * The e-mail address first, on a row of its own.
	 *
	 * @param mixed $fields Checkout fields by group.
	 * @return mixed
	 */
	public function email_first( $fields ) {
		return Guard::call(
			static function () use ( $fields ) {
				if ( ! is_array( $fields ) || ! is_array( $fields['billing']['billing_email'] ?? null ) || ! Page::form() ) {
					return $fields;
				}

				$email             = $fields['billing']['billing_email'];
				$email['priority'] = self::EMAIL_PRIORITY;
				$email['class']    = array_values( array_unique( array_merge( array( 'form-row-wide' ), array_diff( (array) ( $email['class'] ?? array() ), array( 'form-row-first', 'form-row-last', 'form-row-wide' ) ) ) ) );

				$fields['billing']['billing_email'] = $email;

				return $fields;
			},
			$fields
		);
	}

	/**
	 * "Contact" over the e-mail address and the delivery step under it, as one piece of the billing fields.
	 *
	 * @param mixed $field The row WooCommerce printed for a field.
	 * @param mixed $key   Name of the field.
	 * @return mixed
	 */
	public function around_email( $field, $key = '' ) {
		return Guard::call(
			static function () use ( $field, $key ) {
				if ( 'billing_email' !== $key || ! is_string( $field ) || '' === $field || self::$delivery_printed || ! doing_action( 'woocommerce_checkout_billing' ) || ! Page::form() ) {
					return $field;
				}

				$delivery = Delivery::block();

				self::$delivery_printed = true;

				return self::heading( __( 'Contact', 'starfiniti-checkout' ), 'contact' ) . $field . $delivery;
			},
			$field
		);
	}

	/**
	 * Every form starts without its delivery step. A plugin may draw the checkout once before the page does, as an
	 * SEO plugin does when it reads the content of the page for its description (Rank Math): the page still gets one.
	 */
	public function new_form(): void {
		Guard::call(
			static function (): void {
				self::$delivery_printed = false;
			}
		);
	}

	/**
	 * Where the store has no e-mail field, the delivery step follows the billing fields.
	 */
	public function delivery_if_missing(): void {
		Guard::call(
			static function (): void {
				if ( self::$delivery_printed || ! Page::form() ) {
					return;
				}

				$delivery = Delivery::block();

				self::$delivery_printed = true;

				echo $delivery; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Delivery::block().
			}
		);
	}

	/**
	 * The payment leaves the order box and follows it in the form, so it sits under the details of the buyer while
	 * the order box keeps to the side. WooCommerce still refreshes it by its class, wherever it is.
	 *
	 * A page builder may draw the checkout once before the page does, as Breakdance does in the content an SEO plugin
	 * reads for its description (Rank Math). Its checkout element takes the payment out of the order box for a place
	 * of its own and leaves it out. The form of the page then gets the payment after the order box all the same.
	 */
	public function move_payment(): void {
		Guard::call(
			static function (): void {
				if ( ! Page::form() ) {
					return;
				}

				$in_box = has_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment' );
				$taken  = false === $in_box && did_action( 'woocommerce_checkout_order_review' ) > 0;
				if ( 20 !== $in_box && ! $taken ) {
					return;
				}

				remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
				if ( false === has_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment' ) ) {
					add_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment', 50 );
				}

				self::$payment_moved = true;
			}
		);
	}

	public function payment_heading(): void {
		Guard::call(
			static function (): void {
				if ( self::$payment_moved && ! wp_doing_ajax() && Page::form() ) {
					echo self::heading( __( 'Payment', 'starfiniti-checkout' ), 'payment' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in heading().
				}
			}
		);
	}

	/**
	 * A line under the button, only where the page is served over HTTPS.
	 */
	public function secure_note(): void {
		Guard::call(
			static function (): void {
				if ( is_ssl() && Page::form() ) {
					echo '<p class="sfco-secure-note">' . self::icon( 'lock' ) . esc_html__( 'Secure, encrypted connection', 'starfiniti-checkout' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The icon is a fixed SVG.
				}
			}
		);
	}

	/**
	 * A numbered step. The stylesheet counts the steps, so a step a store does without leaves no gap.
	 */
	public static function heading( string $title, string $name ): string {
		return '<h2 class="sfco-step sfco-step--' . esc_attr( $name ) . '">' . esc_html( $title ) . '</h2>';
	}

	/**
	 * Small line icons, drawn in the colour of the text.
	 */
	public static function icon( string $name ): string {
		$paths = array(
			'lock'   => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
			'back'   => '<path d="m15 6-6 6 6 6"/>',
			'down'   => '<path d="m6 9 6 6 6-6"/>',
			'truck'  => '<path d="M3 7h11v9H3z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
			'store'  => '<path d="M4 10 5.5 4h13L20 10"/><path d="M4 10h16v10H4z"/><path d="M10 20v-5h4v5"/>',
			'pin'    => '<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
			'gift'   => '<path d="M4 11h16v9H4z"/><path d="M3 7h18v4H3z"/><path d="M12 7v13"/><path d="M12 7S10.5 3 8 3.5 7 7 12 7zM12 7s1.5-4 4-3.5S17 7 12 7z"/>',
		);

		return '<svg class="sfco-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}
}
