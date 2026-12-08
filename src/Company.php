<?php
/**
 * "Invoice to a company": a checkbox, the company name and the VAT number.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fields are ordinary WooCommerce checkout fields. Without the script of the plugin they are simply visible
 * and optional. The server asks for them only when the checkbox is ticked.
 *
 * A store that sells to companies only ("company_only") has no checkbox: the company name, and the VAT number when
 * "vat_required" is on, are required fields that WooCommerce itself asks for, and every order is to a company.
 */
final class Company {

	public const CHECKBOX = 'sfco_company_invoice';

	public const META = '_sfco_company_invoice';

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'fields' ), 20 );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( $this, 'admin' ) );
		add_action( 'woocommerce_order_details_after_customer_address', array( $this, 'address' ), 10, 2 );
		add_filter( 'woocommerce_email_order_meta_fields', array( $this, 'email' ), 10, 3 );
	}

	public static function enabled(): bool {
		return Mode::active() && Settings::get()['company'] && ! FunnelKit::owns_request();
	}

	/**
	 * True on a store that sells to companies only.
	 */
	public static function only(): bool {
		return self::enabled() && Settings::get()['company_only'];
	}

	/**
	 * The order meta that holds the VAT number. WooCommerce itself saves a field named "billing_..." as "_billing_...".
	 */
	public static function vat_meta(): string {
		$key = Settings::get()['vat_key'];

		return str_starts_with( $key, 'billing_' ) ? '_' . $key : $key;
	}

	/**
	 * @param mixed $fields Checkout fields by group.
	 * @return mixed
	 */
	public function fields( $fields ) {
		return Guard::call(
			static function () use ( $fields ) {
				if ( ! is_array( $fields ) || ! self::enabled() ) {
					return $fields;
				}

				$billing  = is_array( $fields['billing'] ?? null ) ? $fields['billing'] : array();
				$company  = is_array( $billing['billing_company'] ?? null ) ? $billing['billing_company'] : array( 'label' => __( 'Company name', 'starfiniti-checkout' ) );
				$settings = Settings::get();
				$only     = self::only();
				// Under the checkbox the fields open with it and the star is drawn by the stylesheet. On a store that sells
				// to companies only they are always open and WooCommerce draws the star of a required field.
				$mine = $only ? array( 'sfco-company-row' ) : array( 'sfco-company-field', 'sfco-company-row' );

				if ( ! $only ) {
					$billing[ self::CHECKBOX ] = array(
						'type'     => 'checkbox',
						'label'    => __( 'Invoice to a company', 'starfiniti-checkout' ),
						'required' => false,
						'class'    => array( 'form-row-wide', 'sfco-company-toggle' ),
						'priority' => 120,
					);
				}

				// After the address and the contact fields, under the checkbox that opens them.
				$company['required']     = $only;
				$company['priority']     = 121;
				$company['class']        = array_values( array_unique( array_merge( array( 'form-row-wide' ), array_diff( (array) ( $company['class'] ?? array() ), array( 'form-row-first', 'form-row-last' ) ), $mine, $only ? array() : array( 'sfco-company-required' ) ) ) );
				// The browser fills the company name in from the same address as the name of the buyer only when the field
				// carries the section WooCommerce gives the other billing fields ("section-billing billing organization").
				$first = (string) ( $billing['billing_first_name']['autocomplete'] ?? '' );

				if ( false === strpos( (string) ( $company['autocomplete'] ?? '' ), 'organization' ) || false === strpos( (string) $company['autocomplete'], 'billing' ) ) {
					$company['autocomplete'] = 'given-name' === substr( $first, -10 ) ? substr( $first, 0, -10 ) . 'organization' : 'organization';
				}

				$billing['billing_company'] = $company;

				// A field another plugin already made under this name (an EU VAT plugin, for example) keeps its label, its
				// description and its classes, which its own script may look for. It only moves under the checkbox.
				$vat = is_array( $billing[ $settings['vat_key'] ] ?? null ) ? $billing[ $settings['vat_key'] ] : array();

				// The star on a label is drawn by the stylesheet: the server asks for the field only under a ticked checkbox.
				$billing[ $settings['vat_key'] ] = array_merge(
					array(
						'type'  => 'text',
						'label' => __( 'VAT number', 'starfiniti-checkout' ),
					),
					$vat,
					array(
						'required' => $only && $settings['vat_required'],
						'class'    => array_values( array_unique( array_merge( array( 'form-row-wide' ), array_diff( (array) ( $vat['class'] ?? array() ), array( 'form-row-first', 'form-row-last' ) ), $mine, ! $only && $settings['vat_required'] ? array( 'sfco-company-required' ) : array() ) ) ),
						'priority' => 122,
					)
				);

				$fields['billing'] = $billing;

				return $fields;
			},
			$fields
		);
	}

	/**
	 * @param mixed $data   What the buyer sent, cleaned by WooCommerce.
	 * @param mixed $errors Errors of the checkout so far.
	 */
	public function validate( $data, $errors ): void {
		Guard::call(
			static function () use ( $data, $errors ): void {
				// On a store that sells to companies only WooCommerce asks for the fields itself.
				if ( ! is_array( $data ) || ! $errors instanceof \WP_Error || ! self::enabled() || self::only() || empty( $data[ self::CHECKBOX ] ) ) {
					return;
				}

				$settings = Settings::get();
				$required = array( 'billing_company' => __( 'Company name', 'starfiniti-checkout' ) );

				if ( $settings['vat_required'] ) {
					$required[ $settings['vat_key'] ] = __( 'VAT number', 'starfiniti-checkout' );
				}

				foreach ( $required as $key => $label ) {
					if ( '' === trim( (string) ( $data[ $key ] ?? '' ) ) ) {
						// The sentence of WooCommerce itself, so it reads like the ones beside it in every language.
						// phpcs:disable WordPress.WP.I18n.TextDomainMismatch, WordPress.WP.I18n.MissingTranslatorsComment
						$label = sprintf( _x( 'Billing %s', 'checkout-validation', 'woocommerce' ), $label );
						$errors->add( 'sfco_' . $key . '_required', sprintf( __( '%s is a required field.', 'woocommerce' ), '<strong>' . esc_html( $label ) . '</strong>' ), array( 'id' => $key ) );
						// phpcs:enable
					}
				}
			}
		);
	}

	/**
	 * @param mixed $order Order being created.
	 * @param mixed $data  What the buyer sent, cleaned by WooCommerce.
	 */
	public function save( $order, $data ): void {
		Guard::call(
			static function () use ( $order, $data ): void {
				if ( ! $order instanceof \WC_Order || ! is_array( $data ) || ! self::enabled() ) {
					return;
				}

				if ( self::only() || ! empty( $data[ self::CHECKBOX ] ) ) {
					$order->update_meta_data( self::META, 'yes' );
				}

				$key = Settings::get()['vat_key'];
				$vat = trim( (string) ( $data[ $key ] ?? '' ) );

				// WooCommerce saves a "billing_..." field on its own.
				if ( '' !== $vat && ! str_starts_with( $key, 'billing_' ) ) {
					$order->update_meta_data( $key, $vat );
				}
			}
		);
	}

	/**
	 * Shows the VAT number with the billing address on the order screen.
	 *
	 * @param mixed $order Order shown.
	 */
	public function admin( $order ): void {
		Guard::call(
			static function () use ( $order ): void {
				$vat = $order instanceof \WC_Order ? (string) $order->get_meta( self::vat_meta() ) : '';

				if ( '' !== $vat ) {
					echo '<p><strong>' . esc_html__( 'VAT number', 'starfiniti-checkout' ) . ':</strong> ' . esc_html( $vat ) . '</p>';
				}
			}
		);
	}

	/**
	 * Shows the VAT number under the billing address the buyer sees: on "order received" and in their account.
	 *
	 * @param mixed $type  Which address: billing or shipping.
	 * @param mixed $order Order shown.
	 */
	public function address( $type, $order ): void {
		Guard::call(
			static function () use ( $type, $order ): void {
				$vat = 'billing' === $type && $order instanceof \WC_Order ? (string) $order->get_meta( self::vat_meta() ) : '';

				if ( '' !== $vat ) {
					echo '<p class="sfco-customer-vat">' . esc_html__( 'VAT number', 'starfiniti-checkout' ) . ': ' . esc_html( $vat ) . '</p>';
				}
			}
		);
	}

	/**
	 * Adds the VAT number to the e-mails of the order.
	 *
	 * @param mixed $fields        Fields listed so far.
	 * @param mixed $sent_to_admin Whether the e-mail goes to the store.
	 * @param mixed $order         Order of the e-mail.
	 * @return mixed
	 */
	public function email( $fields, $sent_to_admin, $order ) {
		return Guard::call(
			static function () use ( $fields, $order ) {
				$vat = $order instanceof \WC_Order ? (string) $order->get_meta( self::vat_meta() ) : '';

				if ( is_array( $fields ) && '' !== $vat ) {
					$fields['sfco_vat'] = array(
						'label' => __( 'VAT number', 'starfiniti-checkout' ),
						'value' => $vat,
					);
				}

				return $fields;
			},
			$fields
		);
	}
}
