<?php
/**
 * Test store only: stands in for a page builder that replaces the checkout form template of WooCommerce.
 * It leaves a mark and then draws the form of WooCommerce, so the store keeps selling.
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '<div data-fake-builder-form="1"></div>';

// Its checkout element draws the payment in a place of its own, after the order box.
remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 );
if ( false === has_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment' ) ) {
	add_action( 'woocommerce_checkout_after_order_review', 'woocommerce_checkout_payment', 5 );
}

include WC()->plugin_path() . '/templates/checkout/form-checkout.php';
