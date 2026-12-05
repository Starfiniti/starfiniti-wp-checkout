<?php
/**
 * Sets up the demo store: two products, delivery for Slovenia, two payment methods that need no account,
 * and a classic checkout page of the store itself to fall back to. Safe to run twice.
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

update_option( 'woocommerce_default_country', 'SI' );
update_option( 'woocommerce_currency', 'EUR' );
update_option( 'woocommerce_calc_taxes', 'no' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
update_option( 'woocommerce_enable_coupons', 'yes' );
update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_address', 'Testna ulica 1' );
update_option( 'woocommerce_store_city', 'Celje' );
update_option( 'woocommerce_store_postcode', '3000' );
update_option( 'blogname', 'Checkout Demo' );

if ( '' === (string) get_option( 'permalink_structure' ) ) {
	update_option( 'permalink_structure', '/%postname%/' );
}

// The pages of the store itself hold the classic cart and checkout. This is what the store sells through when the plugin is off.
foreach ( array( 'cart' => '[woocommerce_cart]', 'checkout' => '[woocommerce_checkout]' ) as $sfco_page => $sfco_shortcode ) {
	$sfco_id = (int) wc_get_page_id( $sfco_page );

	if ( $sfco_id <= 0 ) {
		$sfco_id = (int) wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => ucfirst( $sfco_page ),
				'post_name'   => $sfco_page,
			)
		);
		update_option( 'woocommerce_' . $sfco_page . '_page_id', $sfco_id );
	}

	wp_update_post(
		array(
			'ID'           => $sfco_id,
			'post_content' => '<!-- wp:shortcode -->' . $sfco_shortcode . '<!-- /wp:shortcode -->',
		)
	);
}

// Terms and privacy pages, for the checkbox of WooCommerce and for the links at the foot of the page.
foreach ( array( 'woocommerce_terms_page_id' => 'Terms and conditions', 'wp_page_for_privacy_policy' => 'Privacy policy' ) as $sfco_option => $sfco_title ) {
	$sfco_id = (int) get_option( $sfco_option );

	if ( $sfco_id <= 0 || 'publish' !== get_post_status( $sfco_id ) ) {
		$sfco_id = (int) wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $sfco_title,
				'post_content' => '<p>' . $sfco_title . ' of the demo store.</p>',
			)
		);
		update_option( $sfco_option, $sfco_id );
	}
}

update_option(
	'woocommerce_cod_settings',
	array(
		'enabled'            => 'yes',
		'title'              => 'Cash on delivery',
		'description'        => 'Pay with cash upon delivery.',
		'instructions'       => 'Pay with cash upon delivery.',
		'enable_for_methods' => array(),
		'enable_for_virtual' => 'yes',
	)
);
update_option(
	'woocommerce_bacs_settings',
	array(
		'enabled'      => 'yes',
		'title'        => 'Direct bank transfer',
		'description'  => 'Make your payment directly into our bank account.',
		'instructions' => 'Make your payment directly into our bank account.',
	)
);
// The sample account of the technical standard UPN QR.
update_option(
	'woocommerce_bacs_accounts',
	array(
		array(
			'account_name'   => 'Checkout Demo d.o.o.',
			'account_number' => '',
			'bank_name'      => 'Demo banka',
			'sort_code'      => '',
			'iban'           => 'SI56 0203 6025 3863 406',
			'bic'            => '',
		),
	)
);

if ( ! WC_Shipping_Zones::get_zones() ) {
	$sfco_zone = new WC_Shipping_Zone();
	$sfco_zone->set_zone_name( 'Slovenija' );
	$sfco_zone->add_location( 'SI', 'country' );
	$sfco_zone->save();

	$sfco_flat = $sfco_zone->add_shipping_method( 'flat_rate' );
	update_option(
		'woocommerce_flat_rate_' . $sfco_flat . '_settings',
		array(
			'title'      => 'Delivery',
			'tax_status' => 'none',
			'cost'       => '3.90',
		)
	);

	$sfco_free = $sfco_zone->add_shipping_method( 'free_shipping' );
	update_option(
		'woocommerce_free_shipping_' . $sfco_free . '_settings',
		array(
			'title'      => 'Free delivery',
			'requires'   => 'min_amount',
			'min_amount' => '40',
		)
	);

	$sfco_pickup = $sfco_zone->add_shipping_method( 'local_pickup' );
	update_option(
		'woocommerce_local_pickup_' . $sfco_pickup . '_settings',
		array(
			'title'      => 'Pickup in the shop',
			'tax_status' => 'none',
			'cost'       => '',
		)
	);
}

foreach ( array( 'sfco-small' => array( 'Skodelica Češnja', '19.90' ), 'sfco-large' => array( 'Namizna svetilka', '45.00' ) ) as $sfco_sku => $sfco_data ) {
	if ( wc_get_product_id_by_sku( $sfco_sku ) ) {
		continue;
	}

	$sfco_product = new WC_Product_Simple();
	$sfco_product->set_name( $sfco_data[0] );
	$sfco_product->set_sku( $sfco_sku );
	$sfco_product->set_regular_price( $sfco_data[1] );
	$sfco_product->set_status( 'publish' );
	$sfco_product->set_catalog_visibility( 'visible' );
	$sfco_product->set_stock_status( 'instock' );
	$sfco_product->save();
}

WC_Cache_Helper::get_transient_version( 'shipping', true );
flush_rewrite_rules();
