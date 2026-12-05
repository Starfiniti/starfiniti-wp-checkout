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
$sfco_check( 'settings: switches read yes and no', false === $sfco_clean['company'] && true === $sfco_clean['vat_required'] && 0 === $sfco_clean['logo'] );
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

Settings::save( array( 'vat_key' => 'billing_vat' ) );
$sfco_check( 'company: a field named "billing_..." is saved by WooCommerce as "_billing_..."', '_billing_vat' === Company::vat_meta() );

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
Settings::save( array( 'mode' => 'off' ) );
$sfco_check( 'funnelkit: with the plugin off FunnelKit is told nothing', false === apply_filters( 'wfacp_skip_checkout_page_detection', false ) );
Settings::save( array( 'mode' => 'on' ) );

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
