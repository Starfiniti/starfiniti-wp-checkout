<?php
/**
 * A UPN QR on "order received" for an order paid by bank transfer: the bank app of the buyer reads the account,
 * the amount and the reference from it.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The record follows the technical standard UPN QR of the Bank Association of Slovenia: twenty fields, each ending
 * in LF, in ISO 8859-2 under ECI 4, in a QR code of version 15 with error correction level M. Only a store with a
 * Slovenian account gets one: the code is the Slovenian standard.
 */
final class Upn {

	private const VERSION = 15;

	// ECI assignment number of ISO 8859-2.
	private const ECI = 4;

	// Pixels per module of the picture in the e-mail: 85 modules with the border, 510 pixels, shown at 220.
	private const EMAIL_SCALE = 6;

	public function register(): void {
		add_action( 'woocommerce_thankyou_bacs', array( $this, 'thankyou' ), 20 );
		add_action( 'woocommerce_email_before_order_table', array( $this, 'email' ), 20, 3 );
		add_action( 'phpmailer_init', array( $this, 'embed' ), PHP_INT_MAX );
	}

	/**
	 * Prints the code in the e-mail to the buyer of an order that waits for a bank transfer, after the bank account
	 * WooCommerce lists there. The picture travels inside the message and is named by a Content-ID that only this
	 * store can make, so no address on the web shows the name and the address of the buyer.
	 *
	 * @param mixed $order         Order of the e-mail.
	 * @param mixed $sent_to_admin Whether the e-mail goes to the store.
	 * @param mixed $plain_text    Whether the e-mail is plain text.
	 */
	public function email( $order, $sent_to_admin = false, $plain_text = false ): void {
		Guard::call(
			static function () use ( $order, $sent_to_admin, $plain_text ): void {
				if ( $sent_to_admin || $plain_text || ! $order instanceof \WC_Order || 'bacs' !== $order->get_payment_method() || ! $order->has_status( array( 'on-hold', 'pending' ) ) || ! Mode::active() ) {
					return;
				}

				if ( '' === self::text( $order ) || ! function_exists( 'gzcompress' ) ) {
					return;
				}

				$text = 'margin:0 0 16px;';
				echo '<h2>' . esc_html__( 'Pay with your banking app', 'starfiniti-checkout' ) . '</h2>';
				echo '<p style="' . esc_attr( $text ) . '">' . esc_html__( 'Scan the code in the app of your bank. The account, the amount and the reference fill in by themselves.', 'starfiniti-checkout' ) . '</p>';
				echo '<p style="' . esc_attr( $text . 'margin-bottom:32px;' ) . '"><img src="cid:' . esc_attr( self::cid( $order->get_id() ) ) . '" width="220" height="220" alt="' . esc_attr__( 'UPN QR code', 'starfiniti-checkout' ) . '" style="display:block;width:220px;height:220px;border:0;outline:none;text-decoration:none;"></p>';
			}
		);
	}

	/**
	 * Puts the picture of the code into a message that names it, just before the message is sent.
	 *
	 * @param mixed $mailer PHPMailer of WordPress.
	 */
	public function embed( $mailer ): void {
		Guard::call(
			static function () use ( $mailer ): void {
				if ( ! $mailer instanceof \PHPMailer\PHPMailer\PHPMailer || ! preg_match_all( '/cid:(sfco-upn-(\d+)-([0-9a-f]{20}))/', (string) $mailer->Body, $found, PREG_SET_ORDER ) ) {
					return;
				}

				foreach ( array_column( $found, null, 1 ) as $named ) {
					$order = hash_equals( self::cid( (int) $named[2] ), $named[1] ) ? wc_get_order( (int) $named[2] ) : null;
					$text  = $order instanceof \WC_Order ? self::text( $order ) : '';
					$png   = '' !== $text ? QrCode::png( QrCode::matrix( $text, self::ECI, self::VERSION ), self::EMAIL_SCALE ) : '';

					if ( '' !== $png ) {
						$mailer->addStringEmbeddedImage( $png, $named[1], 'upn-qr.png', 'base64', 'image/png' );
					}
				}
			}
		);
	}

	/**
	 * Content-ID of the picture of an order. The keyed hash keeps a message somebody else wrote (a contact form that
	 * sends a copy to its sender) from asking for the code of an order that is not theirs.
	 */
	public static function cid( int $order_id ): string {
		return 'sfco-upn-' . $order_id . '-' . substr( hash_hmac( 'sha256', 'sfco-upn-' . $order_id, wp_salt( 'auth' ) ), 0, 20 );
	}

	/**
	 * Prints the code under the bank account WooCommerce shows, while the order waits for the payment.
	 *
	 * @param mixed $order_id Order shown.
	 */
	public function thankyou( $order_id ): void {
		Guard::call(
			static function () use ( $order_id ): void {
				$order = Mode::active() ? wc_get_order( $order_id ) : null;

				if ( ! $order instanceof \WC_Order || ! $order->has_status( array( 'on-hold', 'pending' ) ) ) {
					return;
				}

				$text = self::text( $order );

				if ( '' === $text ) {
					return;
				}

				echo '<section class="sfco-upn">';
				// The SVG is built from numbers only; the label is escaped where it is put in.
				echo QrCode::svg( QrCode::matrix( $text, self::ECI, self::VERSION ), __( 'UPN QR code', 'starfiniti-checkout' ), 'sfco-upn-code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				echo '<div class="sfco-upn-text"><h2>' . esc_html__( 'Pay with your banking app', 'starfiniti-checkout' ) . '</h2>';
				echo '<p>' . esc_html__( 'Scan the code in the app of your bank. The account, the amount and the reference fill in by themselves.', 'starfiniti-checkout' ) . '</p></div>';
				echo '</section>';
			}
		);
	}

	/**
	 * The record of the code in ISO 8859-2, or nothing when the store has no Slovenian account for bank transfers.
	 */
	public static function text( \WC_Order $order ): string {
		$account = self::account( $order );

		if ( null === $account || ! function_exists( 'mb_convert_encoding' ) ) {
			return '';
		}

		$company   = trim( $order->get_billing_company() );
		$payer     = '' !== $company ? $company : $order->get_billing_first_name() . ' ' . $order->get_billing_last_name();
		$reference = substr( (string) preg_replace( '/[^0-9-]/', '', (string) $order->get_order_number() ), 0, 22 );

		$fields = array(
			'UPNQR',
			'', // IBAN of the payer: the bank app fills it in.
			'', // Deposit.
			'', // Withdrawal.
			'', // Reference of the payer.
			self::field( $payer, 33 ),
			self::field( $order->get_billing_address_1(), 33 ),
			self::field( $order->get_billing_postcode() . ' ' . $order->get_billing_city(), 33 ),
			sprintf( '%011d', (int) round( (float) $order->get_total() * 100 ) ),
			'', // Date of payment.
			'', // Urgent.
			'OTHR',
			// translators: %s: number of the order.
			self::field( sprintf( __( 'Payment for order %s', 'starfiniti-checkout' ), $order->get_order_number() ), 42 ),
			'', // Deadline.
			$account['iban'],
			'' !== $reference ? 'SI00' . $reference : 'SI99',
			self::field( $account['name'], 33 ),
			self::field( WC()->countries->get_base_address(), 33 ),
			self::field( WC()->countries->get_base_postcode() . ' ' . WC()->countries->get_base_city(), 33 ),
		);

		$record = implode( "\n", $fields ) . "\n";

		// The sum of the lengths of fields 1 to 19 with their LF, three digits.
		return $record . sprintf( '%03d', strlen( $record ) ) . "\n";
	}

	/**
	 * The first Slovenian account of the store among the accounts WooCommerce shows for bank transfers.
	 *
	 * @return array{iban: string, name: string}|null
	 */
	private static function account( \WC_Order $order ): ?array {
		$accounts = apply_filters( 'woocommerce_bacs_accounts', get_option( 'woocommerce_bacs_accounts', array() ), $order->get_id() );

		foreach ( is_array( $accounts ) ? $accounts : array() as $account ) {
			$iban = strtoupper( (string) preg_replace( '/\s+/', '', (string) ( $account['iban'] ?? '' ) ) );

			if ( preg_match( '/^SI56\d{15}$/', $iban ) ) {
				$name = trim( (string) ( $account['account_name'] ?? '' ) );

				return array(
					'iban' => $iban,
					'name' => '' !== $name ? $name : (string) get_bloginfo( 'name' ),
				);
			}
		}

		return null;
	}

	/**
	 * A field of text: in ISO 8859-2, on one line, without spaces at either end, no longer than the standard allows.
	 * A letter ISO 8859-2 does not have becomes a question mark.
	 */
	private static function field( string $value, int $length ): string {
		$value = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) ) ) );

		return trim( substr( (string) mb_convert_encoding( $value, 'ISO-8859-2', 'UTF-8' ), 0, $length ) );
	}
}
