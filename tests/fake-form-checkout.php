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

include WC()->plugin_path() . '/templates/checkout/form-checkout.php';
