<?php
/**
 * Test store only: the page of a stand-in checkout plugin that takes the checkout of the store over.
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'fake-checkout-plugin' ); ?>>
<div data-fake-checkout-plugin="1" class="woocommerce">
<?php echo do_shortcode( '[woocommerce_checkout]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
