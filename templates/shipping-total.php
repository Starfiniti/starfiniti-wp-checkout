<?php
/**
 * The delivery in the order summary of the checkout: one row with its price. The choice itself is the delivery
 * step of the form (Delivery::block()).
 *
 * Drawn in place of cart/cart-shipping.php inside the order summary of the page of this plugin only. WooCommerce
 * hands it the variables it hands its own template.
 *
 * @package StarfinitiCheckout
 *
 * @var string $package_name      Name of the package, "Shipping" in the language of the store.
 * @var array  $available_methods Ways of delivery offered for the package.
 * @var string $chosen_method     The way picked.
 */

use Starfiniti\Checkout\Delivery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sfco_name = isset( $package_name ) ? (string) $package_name : '';
?>
<tr class="woocommerce-shipping-totals shipping sfco-shipping-total">
	<th><?php echo wp_kses_post( $sfco_name ); ?></th>
	<td data-title="<?php echo esc_attr( wp_strip_all_tags( $sfco_name ) ); ?>"><?php echo wp_kses_post( Delivery::summary_price( $available_methods ?? array(), $chosen_method ?? '' ) ); ?></td>
</tr>
