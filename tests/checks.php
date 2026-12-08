<?php
/**
 * Checks that run inside a real WordPress with WooCommerce and the demo store of playground/setup.php.
 * Writes a report for tests/run.mjs, which then buys as a visitor.
 *
 * Run with `npm test`, or on another store: `wp eval-file tests/checks.php`.
 *
 * @package StarfinitiCheckout
 */

use Starfiniti\Checkout\Company;
use Starfiniti\Checkout\Guard;
use Starfiniti\Checkout\Mode;
use Starfiniti\Checkout\Page;
use Starfiniti\Checkout\Plugin;
use Starfiniti\Checkout\QrCode;
use Starfiniti\Checkout\Settings;
use Starfiniti\Checkout\Upn;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$sfco_checks = array();
$sfco_check  = static function ( string $name, bool $pass, $detail = '' ) use ( &$sfco_checks ): void {
	$sfco_checks[] = array(
		'name'   => $name,
		'pass'   => $pass,
		'detail' => $pass ? '' : ( is_scalar( $detail ) ? (string) $detail : wp_json_encode( $detail ) ),
	);
};

$sfco_before = get_option( Settings::OPTION );
Guard::reset();
unset( $_COOKIE[ Mode::COOKIE ] );

// The plugin and its version.
$sfco_header = get_file_data( SFCO_PLUGIN_FILE, array( 'version' => 'Version' ) )['version'];
$sfco_check( 'plugin: it started with WooCommerce', Plugin::instance()->is_booted() );
$sfco_check( 'plugin: the header and the constant carry the same version', SFCO_VERSION === $sfco_header, $sfco_header . ' / ' . SFCO_VERSION );

// Settings.
$sfco_clean = Settings::sanitize(
	array(
		'mode'         => 'everything',
		'accent'       => '#12g',
		'logo'         => -4,
		'company'      => 'no',
		'vat_key'      => 'billing_email',
		'vat_required' => '1',
	)
);
$sfco_check( 'settings: an unknown mode is off', 'off' === $sfco_clean['mode'] );
$sfco_check( 'settings: a colour that is not a colour is dropped', '' === $sfco_clean['accent'] && '#aa3355' === Settings::sanitize( array( 'accent' => '#aa3355' ) )['accent'] );
$sfco_check( 'settings: switches read yes and no', false === $sfco_clean['company'] && false === $sfco_clean['company_only'] && true === $sfco_clean['vat_required'] && 0 === $sfco_clean['logo'] );
$sfco_check( 'settings: the VAT field cannot take the name of a WooCommerce field', 'billing_vat' === $sfco_clean['vat_key'] && 'ddv' === Settings::sanitize( array( 'vat_key' => 'DDV' ) )['vat_key'] );
$sfco_check( 'settings: nothing saved means off', 'off' === Settings::sanitize( array() )['mode'] );

// Mode.
Settings::save( array( 'mode' => 'off' ) );
$sfco_check( 'mode: off is off', ! Mode::active() );
Settings::save( array( 'mode' => 'preview' ) );
$sfco_check( 'mode: preview is off for a browser that did not ask', ! Mode::active() );
$_COOKIE[ Mode::COOKIE ] = '1';
$sfco_check( 'mode: preview is on for a browser with the preview cookie', Mode::active() );
unset( $_COOKIE[ Mode::COOKIE ] );
Settings::save( array( 'mode' => 'on' ) );
$sfco_check( 'mode: on is on', Mode::active() );

// The guard.
$sfco_answer = Guard::call(
	static function () {
		throw new RuntimeException( 'made by the test' );
	},
	'the answer without the plugin'
);
$sfco_check( 'guard: an error in a hook is caught and the hook answers as if the plugin were not there', 'the answer without the plugin' === $sfco_answer );
$sfco_check( 'guard: the error is written down', 1 === Guard::state()['count'] && str_contains( Guard::state()['last'], 'made by the test' ), Guard::state() );
$sfco_check( 'guard: one error does not switch the plugin off', ! Guard::tripped() && Mode::active() );
Guard::call(
	static function () {
		throw new TypeError( 'second' );
	}
);
Guard::call(
	static function () {
		return intdiv( 1, 0 );
	}
);
$sfco_check( 'guard: after three errors within an hour the plugin stands aside', Guard::tripped() && ! Mode::active(), Guard::state() );
Guard::reset();
$sfco_check( 'guard: a reset lets it work again', ! Guard::tripped() && Mode::active() && 0 === Guard::state()['count'] );

// The company fields.
$sfco_base    = array(
	'billing'  => array(
		'billing_first_name' => array( 'label' => 'First name', 'required' => true, 'class' => array( 'form-row-first' ), 'priority' => 10 ),
		'billing_company'    => array( 'label' => 'Company name', 'required' => true, 'class' => array( 'form-row-first' ), 'priority' => 30 ),
		'billing_email'      => array( 'label' => 'Email address', 'required' => true, 'class' => array( 'form-row-wide' ), 'priority' => 110 ),
	),
	'shipping' => array(),
	'order'    => array(),
);
$sfco_company = new Company();
$sfco_fields  = $sfco_company->fields( $sfco_base );
$sfco_billing = $sfco_fields['billing'];

$sfco_check( 'company: the checkbox, the company name and the VAT number are added in that order after the other fields', isset( $sfco_billing[ Company::CHECKBOX ], $sfco_billing['billing_vat'] ) && 120 === $sfco_billing[ Company::CHECKBOX ]['priority'] && 121 === $sfco_billing['billing_company']['priority'] && 122 === $sfco_billing['billing_vat']['priority'], $sfco_billing );
$sfco_check( 'company: WooCommerce itself asks for neither field', false === $sfco_billing['billing_company']['required'] && false === $sfco_billing['billing_vat']['required'] );
$sfco_check( 'company: both fields carry the class the script opens and take the whole row', in_array( 'sfco-company-field', $sfco_billing['billing_company']['class'], true ) && in_array( 'sfco-company-field', $sfco_billing['billing_vat']['class'], true ) && ! in_array( 'form-row-first', $sfco_billing['billing_company']['class'], true ) );
$sfco_check( 'company: the other fields are left as they were', $sfco_base['billing']['billing_first_name'] === $sfco_billing['billing_first_name'] && $sfco_base['billing']['billing_email'] === $sfco_billing['billing_email'] );

$sfco_hidden = $sfco_base;
unset( $sfco_hidden['billing']['billing_company'] );
$sfco_check( 'company: a store that hides the company field gets it back under the checkbox', isset( $sfco_company->fields( $sfco_hidden )['billing']['billing_company']['label'] ) );
$sfco_check( 'company: something that is not a list of fields is handed back untouched', 'nonsense' === $sfco_company->fields( 'nonsense' ) && ! Guard::state()['count'] );

$sfco_errors = static function ( array $data ) use ( $sfco_company ): array {
	$errors = new WP_Error();
	$sfco_company->validate( $data, $errors );

	return $errors->get_error_codes();
};

$sfco_check( 'company: nothing is asked while the checkbox is not ticked', array() === $sfco_errors( array( 'billing_company' => '', 'billing_vat' => '' ) ) );
$sfco_check( 'company: a ticked checkbox asks for the company name and the VAT number', 2 === count( $sfco_errors( array( Company::CHECKBOX => 1, 'billing_company' => ' ', 'billing_vat' => '' ) ) ) );
$sfco_check( 'company: filled in, nothing is missing', array() === $sfco_errors( array( Company::CHECKBOX => 1, 'billing_company' => 'Demo d.o.o.', 'billing_vat' => 'SI12345678' ) ) );

Settings::save( array( 'vat_required' => false ) );
$sfco_check( 'company: a store can leave the VAT number optional', array( 'sfco_billing_company_required' ) === $sfco_errors( array( Company::CHECKBOX => 1 ) ) );

Settings::save( array( 'vat_required' => true, 'vat_key' => 'ddv' ) );
$sfco_order = new WC_Order();
$sfco_company->save( $sfco_order, array( Company::CHECKBOX => 1, 'billing_company' => 'Demo d.o.o.', 'ddv' => ' SI12345678 ' ) );
$sfco_check( 'company: a store keeps the name its VAT field had, and the number is saved in the order under it', isset( $sfco_company->fields( $sfco_base )['billing']['ddv'] ) && 'ddv' === Company::vat_meta() && 'SI12345678' === $sfco_order->get_meta( 'ddv' ) && 'yes' === $sfco_order->get_meta( Company::META ) );

ob_start();
$sfco_company->admin( $sfco_order );
$sfco_shown = (string) ob_get_clean();
$sfco_check( 'company: the VAT number shows on the order screen and in the e-mails', str_contains( $sfco_shown, 'SI12345678' ) && 'SI12345678' === ( $sfco_company->email( array(), true, $sfco_order )['sfco_vat']['value'] ?? '' ) );

ob_start();
$sfco_company->address( 'billing', $sfco_order );
$sfco_company->address( 'shipping', $sfco_order );
$sfco_shown = (string) ob_get_clean();
$sfco_check( 'company: the buyer sees the VAT number under the billing address, not under the shipping one', 1 === substr_count( $sfco_shown, 'SI12345678' ) && str_contains( $sfco_shown, 'class="sfco-customer-vat"' ), $sfco_shown );

Settings::save( array( 'vat_key' => 'vat_number' ) );
$sfco_foreign = $sfco_base;

$sfco_foreign['billing']['vat_number'] = array(
	'label'       => 'OIB / PDV ID',
	'description' => 'Checked in VIES.',
	'required'    => true,
	'class'       => array( 'form-row-first', 'update_totals_on_change' ),
	'priority'    => 70,
);
$sfco_vat_field = $sfco_company->fields( $sfco_foreign )['billing']['vat_number'] ?? array();
$sfco_check( 'company: a VAT field of another plugin keeps its label, description and classes, and moves under the checkbox', 'OIB / PDV ID' === ( $sfco_vat_field['label'] ?? '' ) && 'Checked in VIES.' === ( $sfco_vat_field['description'] ?? '' ) && in_array( 'update_totals_on_change', (array) ( $sfco_vat_field['class'] ?? array() ), true ) && in_array( 'sfco-company-field', (array) ( $sfco_vat_field['class'] ?? array() ), true ) && ! in_array( 'form-row-first', (array) ( $sfco_vat_field['class'] ?? array() ), true ) && false === ( $sfco_vat_field['required'] ?? null ) && 122 === ( $sfco_vat_field['priority'] ?? 0 ), $sfco_vat_field );

Settings::save( array( 'vat_key' => 'billing_vat' ) );
$sfco_check( 'company: a field named "billing_..." is saved by WooCommerce as "_billing_..."', '_billing_vat' === Company::vat_meta() );

// A store that sells to companies only.
Settings::save( array( 'company_only' => true ) );
$sfco_only = $sfco_company->fields( $sfco_base )['billing'];
$sfco_check( 'company only: no checkbox, WooCommerce itself asks for the company name and the VAT number', ! isset( $sfco_only[ Company::CHECKBOX ] ) && true === $sfco_only['billing_company']['required'] && true === $sfco_only['billing_vat']['required'], $sfco_only );
$sfco_check( 'company only: the fields are always open, without the class the script opens', ! in_array( 'sfco-company-field', $sfco_only['billing_company']['class'], true ) && ! in_array( 'sfco-company-field', $sfco_only['billing_vat']['class'], true ) && in_array( 'sfco-company-row', $sfco_only['billing_vat']['class'], true ) );
$sfco_check( 'company only: the plugin adds no errors of its own to those of WooCommerce', array() === $sfco_errors( array( 'billing_company' => '', 'billing_vat' => '' ) ) );
$sfco_only_order = new WC_Order();
$sfco_company->save( $sfco_only_order, array( 'billing_company' => 'Demo d.o.o.', 'billing_vat' => 'SI12345678' ) );
$sfco_check( 'company only: every order is marked as an invoice to a company', 'yes' === $sfco_only_order->get_meta( Company::META ) );
Settings::save( array( 'vat_required' => false ) );
$sfco_check( 'company only: the VAT number can stay optional', false === $sfco_company->fields( $sfco_base )['billing']['billing_vat']['required'] );
Settings::save( array( 'company_only' => false, 'vat_required' => true ) );

Settings::save( array( 'company' => false ) );
$sfco_check( 'company: switched off, the fields of the store are left alone', $sfco_base === $sfco_company->fields( $sfco_base ) );
Settings::save( array( 'company' => true, 'mode' => 'off' ) );
$sfco_check( 'company: with the plugin off, the fields of the store are left alone', $sfco_base === $sfco_company->fields( $sfco_base ) && array() === $sfco_errors( array( Company::CHECKBOX => 1 ) ) );

// The page.
Settings::save( array( 'mode' => 'on' ) );
$sfco_page = new Page();
$sfco_check( 'page: outside the checkout the template of the theme stays', '/theme/page.php' === $sfco_page->template( '/theme/page.php' ) && array( 'home' ) === $sfco_page->body_class( array( 'home' ) ) );
$sfco_check( 'page: the foot links to the terms and to the privacy policy of the store', 2 === count( Page::links() ), Page::links() );
$sfco_check( 'page: without a logo the header shows the name of the store', str_contains( Page::logo(), esc_html( get_bloginfo( 'name' ) ) ) );

$sfco_check( 'page: outside the checkout a WooCommerce template a theme replaced stays replaced', '/theme/woocommerce/checkout/form-checkout.php' === $sfco_page->own_template_of_woocommerce( '/theme/woocommerce/checkout/form-checkout.php', 'checkout/form-checkout.php' ) && '/theme/woocommerce/order/order-details.php' === $sfco_page->own_template_of_woocommerce( '/theme/woocommerce/order/order-details.php', 'order/order-details.php' ) );

$sfco_rows = array(
	'payment_method' => array( 'label' => 'Payment method:', 'value' => 'Cash on delivery' ),
	'order_total'    => array( 'label' => 'Total:', 'value' => '23,80 €' ),
);
$sfco_check( 'page: the total and the payment method of an order are left as they are outside the page, in e-mails too', $sfco_rows === $sfco_page->mark_total( $sfco_rows ) );

// What the store falls back to.
$sfco_own = array( \Starfiniti\Checkout\Cli::class, 'own_page' );
$sfco_check( 'fallback: the shortcode on the checkout page of the store is read as the classic checkout', 'the classic checkout' === $sfco_own( '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' ) );
$sfco_check( 'fallback: so is the block WooCommerce wraps the shortcode in', 'the classic checkout' === $sfco_own( '<!-- wp:woocommerce/classic-shortcode {"shortcode":"checkout"} /-->' ) && 'the classic checkout' !== $sfco_own( '<!-- wp:woocommerce/classic-shortcode {"shortcode":"cart"} /-->' ) );
$sfco_check( 'fallback: the checkout block and a page without a checkout are named as such', 'the checkout block' === $sfco_own( '<!-- wp:woocommerce/checkout --><div></div><!-- /wp:woocommerce/checkout -->' ) && str_starts_with( $sfco_own( '<p>Hello</p>' ), 'something else' ) );

// Beside a checkout plugin and a page builder that are still switched on.
$sfco_check( 'funnelkit: on the requests this plugin serves FunnelKit is told to leave the checkout page', true === apply_filters( 'wfacp_skip_checkout_page_detection', false ) );
$_REQUEST['_wfacp_post_id'] = '12';
$sfco_check( 'funnelkit: a form FunnelKit drew stays with FunnelKit', false === apply_filters( 'wfacp_skip_checkout_page_detection', false ) && ! Company::enabled() );
unset( $_REQUEST['_wfacp_post_id'] );
$_POST['post_data'] = 'billing_city=Celje&_wfacp_post_id=12';
$sfco_check( 'funnelkit: so does the refresh of such a form', false === apply_filters( 'wfacp_skip_checkout_page_detection', false ) );
unset( $_POST['post_data'] );
$sfco_swap = new class() {
	public function maybe_early_post_swap_for_divi5(): void {}
};
add_action( 'wp', array( $sfco_swap, 'maybe_early_post_swap_for_divi5' ), -1 );
( new \Starfiniti\Checkout\FunnelKit() )->keep_main_query();
$sfco_check( 'funnelkit: its early swap of the page for Divi is unhooked on the requests this plugin serves', false === has_action( 'wp', array( $sfco_swap, 'maybe_early_post_swap_for_divi5' ) ) );
Settings::save( array( 'mode' => 'off' ) );
add_action( 'wp', array( $sfco_swap, 'maybe_early_post_swap_for_divi5' ), -1 );
( new \Starfiniti\Checkout\FunnelKit() )->keep_main_query();
$sfco_check( 'funnelkit: with the plugin off its swap stays', -1 === has_action( 'wp', array( $sfco_swap, 'maybe_early_post_swap_for_divi5' ) ) );
remove_action( 'wp', array( $sfco_swap, 'maybe_early_post_swap_for_divi5' ), -1 );
$sfco_check( 'funnelkit: with the plugin off FunnelKit is told nothing', false === apply_filters( 'wfacp_skip_checkout_page_detection', false ) );
Settings::save( array( 'mode' => 'on' ) );

$sfco_errors = Guard::state()['count'];
( new \Starfiniti\Checkout\Stripe() )->fresh_session();
$sfco_check( 'stripe: on a store without Stripe the session step does nothing and fails nothing', $sfco_errors === Guard::state()['count'], Guard::state() );
$sfco_stripe_at = array();
foreach ( $GLOBALS['wp_filter']['woocommerce_review_order_after_payment']->callbacks ?? array() as $sfco_priority => $sfco_callbacks ) {
	foreach ( $sfco_callbacks as $sfco_callback ) {
		if ( is_array( $sfco_callback['function'] ) && $sfco_callback['function'][0] instanceof \Starfiniti\Checkout\Stripe ) {
			$sfco_stripe_at[] = $sfco_priority;
		}
	}
}
$sfco_check( 'stripe: the session is brought up to date before Stripe prints it (Stripe prints at 10)', array( 5 ) === $sfco_stripe_at, $sfco_stripe_at );

$sfco_check( 'breakdance: the page builder is told to keep the page of this plugin', false === apply_filters( 'breakdance_should_override_template', true, Page::file() ) && false === apply_filters( 'oxygen_should_override_template', true, Page::file() ) );
$sfco_check( 'breakdance: every other page stays its business', true === apply_filters( 'breakdance_should_override_template', true, '/theme/page.php' ) );

// UPN QR: the record of the Slovenian standard, only for a store with a Slovenian account.
$sfco_accounts = get_option( 'woocommerce_bacs_accounts' );
update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'Checkout Demo d.o.o.', 'iban' => 'SI56 0203 6025 3863 406' ) ) );
$sfco_order = new WC_Order();
$sfco_order->set_billing_first_name( 'Živa' );
$sfco_order->set_billing_last_name( 'Čižmek' );
$sfco_order->set_billing_address_1( 'Šmartinska cesta 5 – zadaj' );
$sfco_order->set_billing_postcode( '3310' );
$sfco_order->set_billing_city( 'Žalec' );
$sfco_order->set_total( 1234.5 );
$sfco_upn    = Upn::text( $sfco_order );
$sfco_fields = explode( "\n", $sfco_upn );
$sfco_words  = explode( "\n", (string) mb_convert_encoding( $sfco_upn, 'UTF-8', 'ISO-8859-2' ) );
$sfco_check( 'upn: twenty fields, each ending in LF, the twentieth the sum of the lengths of the others with their LF', 21 === count( $sfco_fields ) && '' === $sfco_fields[20] && 'UPNQR' === $sfco_fields[0] && 3 === strlen( $sfco_fields[19] ) && strlen( implode( "\n", array_slice( $sfco_fields, 0, 19 ) ) . "\n" ) === (int) $sfco_fields[19], $sfco_words );
$sfco_check( 'upn: the amount in cents with leading zeros, the account without spaces, the reference in the model SI00', '00000123450' === $sfco_fields[8] && 'OTHR' === $sfco_fields[11] && 'SI56020360253863406' === $sfco_fields[14] && 'SI00' . $sfco_order->get_order_number() === $sfco_fields[15] && 'Checkout Demo d.o.o.' === $sfco_fields[16], $sfco_words );
$sfco_check( 'upn: the text is in ISO 8859-2, a letter it lacks becomes a question mark', 'Živa Čižmek' === $sfco_words[5] && 11 === strlen( $sfco_fields[5] ) && 'Šmartinska cesta 5 ? zadaj' === $sfco_words[6] && '3310 Žalec' === $sfco_words[7], $sfco_words );
$sfco_order->set_billing_company( str_repeat( 'Podjetje ', 5 ) );
$sfco_fields = explode( "\n", Upn::text( $sfco_order ) );
$sfco_check( 'upn: a company pays as the company, cut to the length the standard allows', 33 === strlen( $sfco_fields[5] ) && str_starts_with( $sfco_fields[5], 'Podjetje Podjetje' ), $sfco_fields[5] );
update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'Demo', 'iban' => 'HR1210010051863000160' ) ) );
$sfco_check( 'upn: a store without a Slovenian account gets no code', '' === Upn::text( $sfco_order ) );
$sfco_size = count( QrCode::matrix( str_repeat( 'a', 411 ), 4, 15 ) );
try {
	QrCode::matrix( str_repeat( 'a', 412 ), 4, 15 );
	$sfco_more = true;
} catch ( LengthException $sfco_error ) {
	$sfco_more = false;
}
$sfco_check( 'upn: the longest record the standard allows fits version 15, one character more does not', 77 === $sfco_size && ! $sfco_more, $sfco_size );

// UPN QR in the e-mail: a PNG inside the message, named by a Content-ID only the store can make.
$sfco_matrix = QrCode::matrix( 'UPNQR', 4, 15 );
$sfco_png    = QrCode::png( $sfco_matrix, 6 );
$sfco_head   = array();
$sfco_data   = '';
$sfco_whole  = "\x89PNG\r\n\x1a\n" === substr( $sfco_png, 0, 8 );
$sfco_types  = array();
for ( $sfco_at = 8; $sfco_at + 12 <= strlen( $sfco_png ); ) {
	$sfco_length  = unpack( 'N', substr( $sfco_png, $sfco_at, 4 ) )[1];
	$sfco_type    = substr( $sfco_png, $sfco_at + 4, 4 );
	$sfco_chunk   = substr( $sfco_png, $sfco_at + 8, $sfco_length );
	$sfco_whole   = $sfco_whole && unpack( 'N', substr( $sfco_png, $sfco_at + 8 + $sfco_length, 4 ) )[1] === crc32( $sfco_type . $sfco_chunk );
	$sfco_types[] = $sfco_type;
	if ( 'IHDR' === $sfco_type ) {
		$sfco_head = unpack( 'Nwidth/Nheight/Cdepth/Ccolour/Ccompression/Cfilter/Cinterlace', $sfco_chunk );
	} elseif ( 'IDAT' === $sfco_type ) {
		$sfco_data .= $sfco_chunk;
	}
	$sfco_at += 12 + $sfco_length;
}
$sfco_raw    = (string) gzuncompress( $sfco_data );
$sfco_stride = 1 + intdiv( 510 + 7, 8 );
$sfco_same   = strlen( $sfco_raw ) === 510 * $sfco_stride;
for ( $sfco_y = -4; $sfco_same && $sfco_y < 81; $sfco_y++ ) {
	for ( $sfco_x = -4; $sfco_x < 81; $sfco_x++ ) {
		// The pixel in the middle of the module: a bit of 0 is black.
		$sfco_px   = ( $sfco_x + 4 ) * 6 + 3;
		$sfco_line = ( ( $sfco_y + 4 ) * 6 + 3 ) * $sfco_stride;
		$sfco_dark = 0 === ( ( ord( $sfco_raw[ $sfco_line + 1 + intdiv( $sfco_px, 8 ) ] ) >> ( 7 - $sfco_px % 8 ) ) & 1 );
		$sfco_same = $sfco_same && "\0" === $sfco_raw[ $sfco_line ] && $sfco_dark === ( $sfco_x >= 0 && $sfco_x < 77 && $sfco_y >= 0 && $sfco_y < 77 && $sfco_matrix[ $sfco_y ][ $sfco_x ] );
	}
}
$sfco_check( 'upn: the PNG for the e-mail is whole, one bit per pixel in grey, its checksums right', $sfco_whole && array( 'IHDR', 'IDAT', 'IEND' ) === $sfco_types && 510 === ( $sfco_head['width'] ?? 0 ) && 510 === $sfco_head['height'] && 1 === $sfco_head['depth'] && 0 === $sfco_head['colour'] && 0 === $sfco_head['interlace'], $sfco_head );
$sfco_check( 'upn: the PNG shows every module of the code, with the white border of four modules', $sfco_same );

update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'Checkout Demo d.o.o.', 'iban' => 'SI56 0203 6025 3863 406' ) ) );
$sfco_order->set_payment_method( 'bacs' );
$sfco_order->set_billing_email( 'ziva@example.com' );
// Saved as it is, pending: a change of status saved would send the e-mails of WooCommerce.
$sfco_order->save();
$sfco_order->set_status( 'on-hold' );
$sfco_paid = clone $sfco_order;
$sfco_paid->set_status( 'processing' );
$sfco_mail = static function ( WC_Order $order, bool $to_admin = false, bool $plain = false ): string {
	ob_start();
	do_action( 'woocommerce_email_before_order_table', $order, $to_admin, $plain, null );
	return (string) ob_get_clean();
};
$sfco_cid  = Upn::cid( $sfco_order->get_id() );
$sfco_body = $sfco_mail( $sfco_order );
$sfco_check( 'upn: the e-mail to the buyer of a bank transfer that waits for the payment shows the code as a picture inside the message', str_contains( $sfco_body, '<img src="cid:' . $sfco_cid . '"' ) && 1 === substr_count( $sfco_body, 'cid:' ), $sfco_body );
// WooCommerce prints the bank account at the same place where the gateway is loaded: only the code counts.
$sfco_none = static fn( string $mail ): bool => ! str_contains( $mail, 'cid:' ) && ! str_contains( $mail, __( 'Pay with your banking app', 'starfiniti-checkout' ) );
$sfco_check( 'upn: the e-mail to the store, a plain text e-mail and the e-mail of a paid order get no code', $sfco_none( $sfco_mail( $sfco_order, true ) . $sfco_mail( $sfco_order, false, true ) . $sfco_mail( $sfco_paid ) ) );

require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
$sfco_send = static function ( string $body ): PHPMailer\PHPMailer\PHPMailer {
	$mailer = new PHPMailer\PHPMailer\PHPMailer( true );
	$mailer->isHTML( true );
	$mailer->Body = $body; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
	do_action_ref_array( 'phpmailer_init', array( &$mailer ) );
	return $mailer;
};
$sfco_sent   = $sfco_send( '<p>' . $sfco_body . $sfco_body . '</p>' );
$sfco_inline = array_values( array_filter( $sfco_sent->getAttachments(), static fn( $file ) => 'inline' === $file[6] ) );
$sfco_check( 'upn: the message carries the picture once, under the Content-ID it names, the code of the order', 1 === count( $sfco_inline ) && $sfco_cid === $sfco_inline[0][7] && 'image/png' === $sfco_inline[0][4] && QrCode::png( QrCode::matrix( Upn::text( $sfco_order ), 4, 15 ), 6 ) === $sfco_inline[0][0], array_map( static fn( $file ) => array( $file[2], $file[4], $file[6], $file[7] ), $sfco_inline ) );
$sfco_sent->setFrom( 'store@example.com' );
$sfco_sent->addAddress( 'ziva@example.com' );
$sfco_sent->preSend();
$sfco_mime = $sfco_sent->getSentMIMEMessage();
$sfco_check( 'upn: the picture is part of the message, not an attachment of it', str_contains( $sfco_mime, 'multipart/related' ) && str_contains( $sfco_mime, 'Content-ID: <' . $sfco_cid . '>' ) && str_contains( $sfco_mime, 'Content-Disposition: inline' ) );
$sfco_forged = $sfco_send( '<img src="cid:sfco-upn-' . $sfco_order->get_id() . '-' . str_repeat( '0', 20 ) . '">' );
$sfco_check( 'upn: a message somebody else wrote cannot ask for the code of an order', array() === $sfco_forged->getAttachments() && array() === $sfco_send( 'Order ' . $sfco_order->get_id() )->getAttachments() );
update_option( 'woocommerce_bacs_accounts', array( array( 'account_name' => 'Demo', 'iban' => 'HR1210010051863000160' ) ) );
$sfco_check( 'upn: a store without a Slovenian account puts no code in the e-mail', $sfco_none( $sfco_mail( $sfco_order ) ) && array() === $sfco_send( '<img src="cid:' . $sfco_cid . '">' )->getAttachments() );
$sfco_order->delete( true );

if ( false === $sfco_accounts ) {
	delete_option( 'woocommerce_bacs_accounts' );
} else {
	update_option( 'woocommerce_bacs_accounts', $sfco_accounts );
}

// Nothing of WooCommerce is copied or replaced.
$sfco_files = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( SFCO_PLUGIN_DIR . 'src', FilesystemIterator::SKIP_DOTS ) ) as $sfco_file ) {
	$sfco_files[] = (string) $sfco_file;
}
$sfco_files[] = SFCO_PLUGIN_DIR . 'templates/checkout.php';
$sfco_source  = implode( "\n", array_map( 'file_get_contents', $sfco_files ) );

$sfco_check( 'rules: the plugin ships two templates, its own page and the delivery row of the summary', array( 'checkout.php', 'shipping-total.php' ) === array_values( array_diff( (array) scandir( SFCO_PLUGIN_DIR . 'templates' ), array( '.', '..' ) ) ) );
$sfco_check( 'rules: no WooCommerce template is replaced and the checkout block is not touched', ! preg_match( '/woocommerce_locate_template|wc_get_template_part|woocommerce_template_path|registerCheckoutFilters|wc-blocks|woocommerce_blocks_|render_block/', $sfco_source ) );
$sfco_check( 'rules: the plugin points WooCommerce to the templates WooCommerce ships, and only the delivery row of the summary to its own', 2 === substr_count( $sfco_source, "'wc_get_template'" ) && 1 === substr_count( $sfco_source, "WC()->plugin_path() . '/templates/'" ) && 1 === substr_count( $sfco_source, "'cart/cart-shipping.php' !== \$name" ) );
$sfco_check( 'rules: the form is the classic checkout of WooCommerce', 1 === substr_count( $sfco_source, "do_shortcode( '[woocommerce_checkout]' )" ) );
$sfco_check( 'rules: every hook of the plugin runs through the guard', substr_count( $sfco_source, 'Guard::call(' ) >= 8 );

// The test of the checkout asks the store itself. Besides it only the update check asks anything, and it asks GitHub.
$sfco_calls = 0;
foreach ( $sfco_files as $sfco_file ) {
	if ( ! str_contains( $sfco_file, 'Health.php' ) ) {
		$sfco_calls += (int) preg_match_all( '/wp_(safe_)?remote_(get|post|request|head)\(/', (string) file_get_contents( $sfco_file ) );
	}
}
$sfco_check( 'rules: no license and no call home besides the update check', 1 === $sfco_calls && ! preg_match( '/licen[sc]e_key|activate_license/i', $sfco_source ), $sfco_calls );

// Back to what the visitor of tests/run.mjs expects.
Guard::reset();
update_option( Settings::OPTION, Settings::sanitize( array( 'mode' => 'on' ) ) );

$sfco_report = array(
	'checks' => $sfco_checks,
	'shop'   => array(
		'small'       => (int) wc_get_product_id_by_sku( 'sfco-small' ),
		'large'       => (int) wc_get_product_id_by_sku( 'sfco-large' ),
		'checkout'    => (string) wp_parse_url( wc_get_checkout_url(), PHP_URL_PATH ),
		'cart'        => (string) wp_parse_url( wc_get_cart_url(), PHP_URL_PATH ),
		'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
		'wordpress'   => get_bloginfo( 'version' ),
		'php'         => PHP_VERSION,
		'name'        => get_bloginfo( 'name' ),
	),
);

$sfco_target = getenv( 'SFCO_TEST_RESULTS' ) ?: SFCO_PLUGIN_DIR . '.cache/test-results.json';
wp_mkdir_p( dirname( $sfco_target ) );
file_put_contents( $sfco_target, wp_json_encode( $sfco_report ) );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	$sfco_failed = array_filter( $sfco_checks, static fn( $c ) => ! $c['pass'] );

	foreach ( $sfco_checks as $sfco_line ) {
		WP_CLI::line( ( $sfco_line['pass'] ? 'ok      ' : 'FAILED  ' ) . $sfco_line['name'] . ( '' !== $sfco_line['detail'] ? "\n        " . $sfco_line['detail'] : '' ) );
	}

	if ( $sfco_failed ) {
		WP_CLI::error( count( $sfco_failed ) . ' checks failed.' );
	}
}

unset( $sfco_before );
