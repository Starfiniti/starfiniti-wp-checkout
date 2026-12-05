<?php
/**
 * The page of the checkout: a header with the logo, the classic WooCommerce checkout, a foot with the terms. On the
 * form the header and the foot keep to the side of the form, and the order summary has the other half of the page.
 *
 * WooCommerce draws everything inside the shortcode: the form, the "order received" page and the "pay for order"
 * page. The scripts of WooCommerce and of the payment plugins load through wp_head() and wp_footer() as on any page.
 *
 * @package StarfinitiCheckout
 */

use Starfiniti\Checkout\Layout;
use Starfiniti\Checkout\Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sfco_step   = Page::step();
$sfco_titles = array(
	// The words of WooCommerce itself, so every store reads them in its language.
	'form'     => __( 'Checkout', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
	'received' => __( 'Order received', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
	'pay'      => __( 'Pay for order', 'woocommerce' ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
);
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
<?php endif; ?>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="sfco-page sfco-page--<?php echo esc_attr( $sfco_step ); ?>">
	<header class="sfco-header">
		<div class="sfco-shell sfco-header__row">
			<?php if ( 'form' === $sfco_step ) : ?>
			<a class="sfco-back" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php echo Layout::icon( 'back' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed SVG. ?><span><?php esc_html_e( 'Back to cart', 'starfiniti-checkout' ); ?></span></a>
			<?php endif; ?>
			<a class="sfco-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo Page::logo(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in Page::logo(). ?></a>
			<?php if ( 'form' === $sfco_step && is_ssl() ) : ?>
			<span class="sfco-secure"><?php echo Layout::icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A fixed SVG. ?><span><?php esc_html_e( 'Secure checkout', 'starfiniti-checkout' ); ?></span></span>
			<?php endif; ?>
		</div>
	</header>
	<main class="sfco-main">
		<div class="sfco-shell">
			<h1 class="sfco-title<?php echo 'form' === $sfco_step ? ' screen-reader-text' : ''; ?>"><?php echo esc_html( $sfco_titles[ $sfco_step ] ); ?></h1>
			<div class="woocommerce">
				<?php echo Page::draw(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Drawn by WooCommerce. ?>
			</div>
			<?php if ( 'received' === $sfco_step ) : ?>
			<p class="sfco-next">
				<?php // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- The filter of WooCommerce for its own "Return to shop" button. ?>
				<a class="sfco-button" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); ?>"><?php esc_html_e( 'Continue shopping', 'woocommerce' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch ?></a>
			</p>
			<?php endif; ?>
		</div>
	</main>
	<footer class="sfco-footer">
		<div class="sfco-shell sfco-footer__row">
			<span class="sfco-footer__name">&copy; <?php echo esc_html( gmdate( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?></span>
			<?php foreach ( Page::links() as $sfco_url => $sfco_label ) : ?>
			<a href="<?php echo esc_url( $sfco_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $sfco_label ); ?></a>
			<?php endforeach; ?>
		</div>
	</footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
