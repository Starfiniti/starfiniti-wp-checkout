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

	public function register(): void {
		add_action( 'woocommerce_thankyou_bacs', array( $this, 'thankyou' ), 20 );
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
