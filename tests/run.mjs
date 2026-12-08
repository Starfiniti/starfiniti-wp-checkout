// Buys in a real store as a visitor without JavaScript would, and checks what comes out.
//
// Without arguments it starts the demo store in WordPress Playground with the WooCommerce version asked for,
// runs tests/checks.php in it and then places real test orders over HTTP.
//
//   SFCO_WC=latest    the current WooCommerce (default)
//   SFCO_WC=oldest    the newest release of the oldest supported line (9.4)
//   SFCO_WC=next      the newest beta or release candidate, or the nightly build when there is none
//   SFCO_WC=11.2.2    that version
//
// With SFCO_TEST_URL set it skips Playground and buys in that store instead. The store must hold the demo
// catalog (playground/setup.php), tests/helper.php in mu-plugins and the report of tests/checks.php.
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { request as httpRequest } from 'node:http';
import { request as httpsRequest } from 'node:https';
import { resolve } from 'node:path';
import { inflateSync } from 'node:zlib';
import jsQR from 'jsqr';

const external = process.env.SFCO_TEST_URL?.replace( /\/$/, '' );
const port = Number( process.env.SFCO_TEST_PORT || 9421 );
const base = external || `http://127.0.0.1:${ port }`;
const report = resolve( process.env.SFCO_TEST_RESULTS || '.cache/test-results.json' );
const wanted = process.env.SFCO_WC || 'latest';
const oldestLine = '9.4';
const results = [];
let server;

function check( name, pass, detail = '' ) {
	results.push( { name, pass: Boolean( pass ), detail: pass ? '' : String( typeof detail === 'string' ? detail : JSON.stringify( detail ) ).slice( 0, 1200 ) } );
}

// Where the WooCommerce ZIP of the asked version comes from.
async function woocommerce() {
	if ( wanted === 'latest' ) {
		return { label: 'latest', data: { resource: 'wordpress.org/plugins', slug: 'woocommerce' } };
	}

	const zip = ( version ) => ( { label: version, data: { resource: 'url', url: `https://downloads.wordpress.org/plugin/woocommerce.${ version }.zip` } } );

	if ( /^\d+\.\d+\.\d+/.test( wanted ) ) {
		return zip( wanted );
	}

	const info = await ( await fetch( 'https://api.wordpress.org/plugins/info/1.0/woocommerce.json' ) ).json();
	const rank = ( version ) => {
		const part = version.match( /^(\d+)\.(\d+)\.(\d+)(?:-(beta|rc)\.?(\d+))?$/ );

		return part ? [ Number( part[ 1 ] ), Number( part[ 2 ] ), Number( part[ 3 ] ), { beta: 0, rc: 1 }[ part[ 4 ] ] ?? 2, Number( part[ 5 ] || 0 ) ] : null;
	};
	const order = ( a, b ) => {
		for ( let i = 0; i < 5; i++ ) {
			if ( a[ i ] !== b[ i ] ) {
				return a[ i ] - b[ i ];
			}
		}

		return 0;
	};
	const versions = Object.keys( info.versions ).filter( rank ).sort( ( a, b ) => order( rank( a ), rank( b ) ) );

	if ( wanted === 'oldest' ) {
		const line = versions.filter( ( version ) => version.startsWith( `${ oldestLine }.` ) && rank( version )[ 3 ] === 2 );

		if ( ! line.length ) {
			throw new Error( `wordpress.org lists no WooCommerce ${ oldestLine }.` );
		}

		return zip( line.at( -1 ) );
	}

	if ( wanted === 'next' ) {
		const newest = versions.at( -1 );

		// Newer than the current release: a beta or a release candidate of the next one.
		if ( order( rank( newest ), rank( info.version ) ) > 0 ) {
			return zip( newest );
		}

		return { label: 'nightly', data: { resource: 'url', url: 'https://github.com/woocommerce/woocommerce/releases/download/nightly/woocommerce-trunk-nightly.zip' } };
	}

	throw new Error( `SFCO_WC=${ wanted } is not latest, oldest, next or a version.` );
}

// One request on a connection of its own, following no redirect. The built-in web server of PHP, which serves
// the store in CI, drops connections that are kept open for the next request.
function send( url, { method, headers, body } ) {
	const target = new URL( url );

	return new Promise( ( done, fail ) => {
		const request = ( target.protocol === 'https:' ? httpsRequest : httpRequest )(
			target,
			{ method, agent: false, headers: { ...headers, connection: 'close', ...( body ? { 'content-length': Buffer.byteLength( body ) } : {} ) } },
			( response ) => {
				const chunks = [];

				response.on( 'data', ( chunk ) => chunks.push( chunk ) );
				response.on( 'end', () => done( { status: response.statusCode, location: response.headers.location || '', cookies: response.headers[ 'set-cookie' ] || [], text: Buffer.concat( chunks ).toString( 'utf8' ) } ) );
				response.on( 'error', fail );
			}
		);

		request.on( 'error', fail );
		request.setTimeout( 120000, () => request.destroy( new Error( `No answer from ${ target.pathname } within two minutes.` ) ) );
		request.end( body || undefined );
	} );
}

// A visitor: a cookie jar and requests that follow no redirect on their own.
function visitor() {
	// Playground logs visitors in unless this cookie says it already did.
	const jar = new Map( [ [ 'playground_auto_login_already_happened', '1' ] ] );

	async function ask( path, options = {} ) {
		const response = await send( path.startsWith( 'http' ) ? path : base + path, {
			method: options.method || 'GET',
			body: options.body || '',
			headers: { cookie: [ ...jar ].map( ( [ name, value ] ) => `${ name }=${ value }` ).join( '; ' ), ...( options.headers || {} ) },
		} );

		for ( const line of response.cookies ) {
			const [ name, ...value ] = line.split( ';' )[ 0 ].split( '=' );

			if ( /expires=Thu, 01[ -]Jan[ -]1970|max-age=0/i.test( line ) || value.join( '=' ) === '' ) {
				jar.delete( name.trim() );
			} else {
				jar.set( name.trim(), value.join( '=' ) );
			}
		}

		return { status: response.status, location: response.location, text: response.text };
	}

	return {
		jar,
		get: ( path ) => ask( path ),
		// Follows redirects the way a browser does, keeping the cookies.
		async open( path ) {
			let page = await ask( path );

			for ( let hop = 0; hop < 5 && [ 301, 302, 303, 307 ].includes( page.status ) && page.location; hop++ ) {
				page = await ask( page.location );
			}

			return page;
		},
		post: ( path, fields ) => ask( path, { method: 'POST', headers: { 'content-type': 'application/x-www-form-urlencoded' }, body: new URLSearchParams( fields ).toString() } ),
	};
}

const bodyClass = ( html ) => ` ${ html.match( /<body[^>]*class="([^"]*)"/ )?.[ 1 ] ?? '' } `;
const ours = ( html ) => bodyClass( html ).includes( ' sfco ' );
const nonce = ( html ) => html.match( /name="woocommerce-process-checkout-nonce" value="([^"]+)"/ )?.[ 1 ] ?? '';
const helper = async ( query ) => JSON.parse( ( await visitor().get( `/?sfco_test=${ query }` ) ).text );

// Draws the UPN QR of a page as pixels and reads it the way a bank app would.
function upnRecord( html ) {
	const svg = html.match( /<svg class="sfco-upn-code"[^>]*viewBox="0 0 (\d+) \1"[\s\S]*?<path fill="#000" d="([^"]*)"/ );

	if ( ! svg ) {
		return { found: false };
	}

	const scale = 4;
	const width = Number( svg[ 1 ] ) * scale;
	const pixels = new Uint8ClampedArray( width * width * 4 ).fill( 255 );

	for ( const [ , x, y, run ] of svg[ 2 ].matchAll( /M(\d+) (\d+)h(\d+)/g ) ) {
		for ( let dy = 0; dy < scale; dy++ ) {
			for ( let dx = 0; dx < Number( run ) * scale; dx++ ) {
				const i = ( ( Number( y ) * scale + dy ) * width + Number( x ) * scale + dx ) * 4;
				pixels[ i ] = pixels[ i + 1 ] = pixels[ i + 2 ] = 0;
			}
		}
	}

	const code = jsQR( pixels, width, width );

	return code ? { found: true, version: code.version, eci: code.chunks.find( ( chunk ) => chunk.type === 'eci' )?.assignmentNumber, fields: new TextDecoder( 'iso-8859-2' ).decode( Uint8Array.from( code.binaryData ) ).split( '\n' ) } : { found: true, decoded: false };
}

// Reads the UPN QR of a picture in an e-mail: a PNG in grey, unfiltered lines, as QrCode::png() writes it.
function pngRecord( base64 ) {
	const png = Buffer.from( base64 || '', 'base64' );
	let width = 0;
	let depth = 0;
	const data = [];

	for ( let at = 8; at + 12 <= png.length; ) {
		const length = png.readUInt32BE( at );
		const type = png.toString( 'latin1', at + 4, at + 8 );

		if ( type === 'IHDR' ) {
			width = png.readUInt32BE( at + 8 );
			depth = png[ at + 16 ];
		} else if ( type === 'IDAT' ) {
			data.push( png.subarray( at + 8, at + 8 + length ) );
		}

		at += 12 + length;
	}

	if ( ! width || depth !== 1 ) {
		return { found: false };
	}

	const raw = inflateSync( Buffer.concat( data ) );
	const stride = 1 + Math.ceil( width / 8 );
	const pixels = new Uint8ClampedArray( width * width * 4 ).fill( 255 );

	for ( let y = 0; y < width; y++ ) {
		for ( let x = 0; x < width; x++ ) {
			if ( ! ( ( raw[ y * stride + 1 + ( x >> 3 ) ] >> ( 7 - ( x & 7 ) ) ) & 1 ) ) {
				const i = ( y * width + x ) * 4;
				pixels[ i ] = pixels[ i + 1 ] = pixels[ i + 2 ] = 0;
			}
		}
	}

	const code = jsQR( pixels, width, width );

	return code ? { found: true, width, version: code.version, eci: code.chunks.find( ( chunk ) => chunk.type === 'eci' )?.assignmentNumber, fields: new TextDecoder( 'iso-8859-2' ).decode( Uint8Array.from( code.binaryData ) ).split( '\n' ) } : { found: true, width, decoded: false };
}

const buyer = ( extra = {} ) => ( {
	billing_first_name: 'Živa',
	billing_last_name: 'Čižmek',
	billing_company: '',
	billing_country: 'SI',
	billing_address_1: 'Šmartinska cesta 5',
	billing_address_2: '',
	billing_city: 'Žalec',
	billing_state: '',
	billing_postcode: '3310',
	billing_phone: '041000000',
	billing_email: 'ziva@example.com',
	order_comments: '',
	payment_method: 'cod',
	terms: 'on',
	'terms-field': '1',
	...extra,
} );

// Puts a product in the cart, opens the checkout and sends the form. Returns every step.
async function buy( shop, fields, { product = shop.small, before = null } = {} ) {
	const person = visitor();

	if ( before ) {
		await before( person );
	}

	await person.get( `/?add-to-cart=${ product }` );

	const page = await person.open( shop.checkout );
	const sent = await person.post( '/?wc-ajax=checkout', { ...fields, 'woocommerce-process-checkout-nonce': nonce( page.text ), _wp_http_referer: shop.checkout } );
	let answer = null;

	try {
		answer = JSON.parse( sent.text );
	} catch {
		answer = { result: 'unreadable', messages: sent.text.slice( 0, 400 ) };
	}

	const received = answer.result === 'success' ? await person.open( answer.redirect ) : null;

	return { person, page, answer, received };
}

async function startPlayground() {
	const source = await woocommerce();
	const blueprint = JSON.parse( readFileSync( 'playground/blueprint.json', 'utf8' ) );

	blueprint.login = false;
	blueprint.steps.find( ( step ) => step.step === 'installPlugin' ).pluginData = source.data;
	blueprint.steps.push( {
		step: 'runPHP',
		// An error that stops the checks is reported as a failed check.
		code: `<?php
require_once '/wordpress/wp-load.php';
$plugin = '/wordpress/wp-content/plugins/starfiniti-checkout/';
wp_mkdir_p( WPMU_PLUGIN_DIR );
copy( $plugin . 'tests/helper.php', WPMU_PLUGIN_DIR . '/sfco-test-helper.php' );
try {
	require $plugin . 'tests/checks.php';
} catch ( Throwable $error ) {
	$failed = array( 'name' => 'tests/checks.php ran to the end', 'pass' => false, 'detail' => $error->getMessage() . ' in ' . $error->getFile() . ':' . $error->getLine() );
	file_put_contents( $plugin . '.cache/test-results.json', json_encode( array( 'checks' => array( $failed ), 'shop' => null ) ) );
}`,
	} );

	mkdirSync( '.cache', { recursive: true } );
	rmSync( report, { force: true } );
	writeFileSync( '.cache/test-blueprint.json', JSON.stringify( blueprint ) );
	console.log( `WooCommerce asked for: ${ wanted } (${ source.label })` );

	let output = '';
	let exited = false;

	server = spawn(
		process.execPath,
		[ 'node_modules/@wp-playground/cli/wp-playground.js', 'server', '--blueprint=.cache/test-blueprint.json', '--mount-before-install=.:/wordpress/wp-content/plugins/starfiniti-checkout', `--port=${ port }` ],
		{ stdio: [ 'ignore', 'pipe', 'pipe' ] }
	);
	server.stdout.on( 'data', ( chunk ) => ( output += chunk ) );
	server.stderr.on( 'data', ( chunk ) => ( output += chunk ) );
	server.on( 'exit', () => ( exited = true ) );

	const deadline = Date.now() + 12 * 60 * 1000;

	while ( Date.now() < deadline ) {
		if ( exited ) {
			throw new Error( `WordPress Playground stopped before the store was ready.\n${ output.slice( -3000 ) }` );
		}

		if ( existsSync( report ) ) {
			const ready = await visitor().get( '/' ).catch( () => null );

			if ( ready && ready.status < 500 ) {
				return;
			}
		}

		await new Promise( ( done ) => setTimeout( done, 2000 ) );
	}

	throw new Error( `The store did not answer within twelve minutes.\n${ output.slice( -3000 ) }` );
}

async function checkoutChecks( shop ) {
	// 1. The page, as this plugin draws it.
	const first = await buy( shop, buyer() );
	const html = first.page.text;

	check( 'page: the checkout answers', first.page.status === 200, first.page.status );
	check( 'page: it is the page of the plugin', ours( html ) && bodyClass( html ).includes( ' sfco-form ' ) && bodyClass( html ).includes( ' woocommerce-checkout ' ), bodyClass( html ) );
	check( 'page: the stylesheet and the script of the plugin are on it', html.includes( 'starfiniti-checkout/assets/checkout.css' ) && html.includes( 'starfiniti-checkout/assets/checkout.js' ) );
	check( 'page: the form is the classic checkout of WooCommerce, with its own script', /<form[^>]*name="checkout"[^>]*class="checkout woocommerce-checkout"/.test( html ) && /woocommerce\/assets\/js\/frontend\/checkout(\.min)?\.js/.test( html ) && html.includes( 'wc_checkout_params' ) );
	check( 'page: the parts WooCommerce refreshes carry the names it looks for', html.includes( 'id="customer_details"' ) && html.includes( 'id="order_review"' ) && html.includes( 'woocommerce-checkout-review-order-table' ) && /id="payment"[^>]*class="woocommerce-checkout-payment"/.test( html ) );
	check( 'page: both payment methods of the store are offered', html.includes( 'id="payment_method_cod"' ) && html.includes( 'id="payment_method_bacs"' ) );
	check( 'page: the button that places the order is there', html.includes( 'id="place_order"' ) );
	check( 'page: the header shows the store and the way back to the cart', html.includes( 'class="sfco-logo"' ) && new RegExp( `class="sfco-back" href="[^"]*${ shop.cart }"` ).test( html ) );
	check( 'page: the foot links to the terms and the privacy policy', ( html.match( /<footer class="sfco-footer">[\s\S]*?<\/footer>/ )?.[ 0 ].match( /<a /g ) || [] ).length === 2 );
	check( 'page: the theme draws nothing around it', ! html.includes( 'id="masthead"' ) && ! html.includes( 'storefront-primary-navigation' ) );
	check( 'page: it has a title and keeps search engines out', /<title>[^<]+<\/title>/.test( html ) && /<meta name=["']robots["'][^>]*noindex/.test( html ) );
	check( 'company: the checkbox, the company name and the VAT number are in the form', html.includes( 'name="sfco_company_invoice"' ) && html.includes( 'name="billing_company"' ) && html.includes( 'name="billing_vat"' ) );
	check( 'company: both fields are marked for the script', ( html.match( /class="[^"]*sfco-company-field[^"]*"/g ) || [] ).length === 2 );

	const at = ( text ) => html.indexOf( text );

	check( 'steps: contact, delivery and payment, in this order', at( 'sfco-step--contact' ) > 0 && at( 'sfco-step--contact' ) < at( 'sfco-step--delivery' ) && at( 'sfco-step--delivery' ) < at( 'sfco-step--payment' ) );
	check( 'steps: the e-mail address comes first, the delivery before the name', at( 'id="billing_email"' ) > 0 && at( 'id="billing_email"' ) < at( 'class="form-row sfco-delivery"' ) && at( 'class="form-row sfco-delivery"' ) < at( 'id="billing_first_name"' ) );
	check( 'steps: the payment follows the summary inside the form', at( 'id="order_review"' ) < at( 'id="payment"' ) && at( 'id="payment"' ) < html.indexOf( '</form>', at( 'name="checkout"' ) ) );
	check( 'delivery: the ways of delivery are offered once, in the delivery step, as WooCommerce names them', ( html.match( /name="shipping_method\[0\]"/g ) || [] ).length === 2 && /value="local_pickup:\d+" class="shipping_method"/.test( html ) &&/class="form-row sfco-delivery"[^>]*>(?:(?!<\/form>)[\s\S])*?<input type="radio" name="shipping_method\[0\]" data-index="0" id="shipping_method_0_flat_rate\d+" value="flat_rate:\d+" class="shipping_method" checked="checked"/.test( html ) );
	check( 'delivery: the summary keeps one row with the price', ( html.match( /sfco-shipping-total/g ) || [] ).length === 1 );
	check( 'delivery: it says how much is left to free delivery', /class="sfco-free"[\s\S]*?20\.10/.test( html ) );
	check( 'summary: a picture with the quantity for each product, and a coupon field', html.includes( 'class="sfco-thumb"' ) && html.includes( 'class="sfco-thumb__quantity"' ) && html.includes( 'id="sfco-coupon-code"' ) );

	// 2. What the script of WooCommerce asks for while the form is filled in.
	const filling = visitor();

	await filling.get( `/?add-to-cart=${ shop.small }` );

	const open = await filling.open( shop.checkout );
	const refresh = await filling.post( '/?wc-ajax=update_order_review', {
		security: open.text.match( /"update_order_review_nonce":"([^"]+)"/ )?.[ 1 ] ?? '',
		country: 'SI',
		postcode: '3310',
		payment_method: 'bacs',
		post_data: new URLSearchParams( buyer( { payment_method: 'bacs' } ) ).toString(),
	} );
	let fragments = {};

	try {
		fragments = JSON.parse( refresh.text ).fragments || {};
	} catch {
		fragments = {};
	}

	check( 'refresh: WooCommerce sends the summary and the payment as the two parts its script swaps', Object.keys( fragments ).includes( '.woocommerce-checkout-review-order-table' ) && Object.keys( fragments ).includes( '.woocommerce-checkout-payment' ), refresh.text.slice( 0, 300 ) );
	check( 'refresh: the payment the buyer picked stays picked', /id="payment_method_bacs"[^>]*checked/.test( fragments[ '.woocommerce-checkout-payment' ] || '' ) );
	check( 'refresh: the delivery step comes with it, the way of delivery picked, and the summary keeps its row', /name="shipping_method\[0\]"[^>]*checked/.test( fragments[ '.sfco-delivery' ] || '' ) && ( fragments[ '.woocommerce-checkout-review-order-table' ] || '' ).includes( 'sfco-shipping-total' ) && ! ( fragments[ '.woocommerce-checkout-review-order-table' ] || '' ).includes( 'name="shipping_method' ) );

	// 3. An order by a person, without JavaScript.
	check( 'order: the form is accepted', first.answer.result === 'success' && /order-received/.test( first.answer.redirect ), first.answer );

	const order = await helper( 'order' );

	check( 'order: it is in the store, paid on delivery, with delivery added', order.id > 0 && order.payment === 'cod' && [ 'processing', 'on-hold' ].includes( order.status ) && Number( order.total ) === 23.8 && Number( order.shipping ) === 3.9, order );
	check( 'order: letters with carons arrive whole', order.city === 'Žalec', order.city );
	check( 'order: the billing address arrives whole, as the buyer typed it', order.first === 'Živa' && order.last === 'Čižmek' && order.street === 'Šmartinska cesta 5' && order.postcode === '3310' && order.country === 'SI' && order.phone === '041000000' && order.email === 'ziva@example.com' && order.method === 'flat_rate', order );
	check( 'order: a person leaves no company behind', order.company === '' && order.flag === '' && order.vat === '', order );
	check( 'received: the "order received" page is the page of the plugin', first.received?.status === 200 && bodyClass( first.received.text ).includes( ' sfco-received ' ) && first.received.text.includes( 'woocommerce-order' ) && first.received.text.includes( String( order.id ) ), first.received?.status );
	check( 'received: it offers no way back to a cart that is empty now', ! first.received?.text.includes( 'class="sfco-back"' ) );
	check( 'received: it says thank you, lists the order and marks its total', /woocommerce-thankyou-order-received/.test( first.received?.text ?? '' ) && first.received.text.includes( 'woocommerce-order-overview' ) && ( first.received.text.match( /class="sfco-order-total"/g ) || [] ).length === 1 && ( first.received.text.match( /class="sfco-order-method"/g ) || [] ).length === 1 );
	check( 'received: it leads back to the shop', /<a class="sfco-button" href="[^"]+">/.test( first.received?.text ?? '' ) );

	const firstMail = await helper( 'mail&to=ziva%40example.com' );

	check( 'upn: the e-mail of an order paid on delivery carries no code', firstMail.found && ! firstMail.message.includes( 'sfco-upn' ) && firstMail.pictures.length === 0, { found: firstMail.found, subject: firstMail.subject } );

	// 4. An order by a company.
	const missing = await buy( shop, buyer( { sfco_company_invoice: '1' } ) );
	const said = String( missing.answer.messages || '' );

	check( 'company: a ticked checkbox without the fields is refused by the server', missing.answer.result === 'failure' && said.includes( 'sfco_' ) === false && ( said.match( /<li/g ) || [] ).length === 2, missing.answer );
	check( 'company: the refusal names both fields', /Company name/.test( said ) && /VAT number/.test( said ), said );
	check( 'company: a refused form makes no order', ( await helper( 'order' ) ).count === order.count );

	const company = await buy( shop, buyer( { sfco_company_invoice: '1', billing_company: 'Demo d.o.o.', billing_vat: 'SI12345678', payment_method: 'bacs' } ) );
	const second = await helper( 'order' );

	check( 'company: filled in, the order is accepted', company.answer.result === 'success', company.answer );
	check( 'company: the order holds the company, the VAT number and the mark', second.id > order.id && second.company === 'Demo d.o.o.' && second.vat === 'SI12345678' && second.vat_meta === '_billing_vat' && second.flag === 'yes' && second.payment === 'bacs', second );
	check( 'company: "order received" shows the company and the VAT number with the billing address', /<address>[\s\S]*Demo d\.o\.o\.[\s\S]*class="sfco-customer-vat"[^>]*>[^<]*SI12345678[\s\S]*<\/address>/.test( company.received?.text ?? '' ) );

	const upn = upnRecord( company.received?.text ?? '' );
	const cents = String( Math.round( Number( second.total ) * 100 ) ).padStart( 11, '0' );

	check( 'upn: "order received" of a bank transfer shows a UPN QR, version 15 under ECI 4, that a reader decodes', upn.version === 15 && upn.eci === 4, { ...upn, fields: undefined } );
	check( 'upn: the code holds the account of the store, the amount, the reference and the company of the order', upn.fields?.[ 0 ] === 'UPNQR' && upn.fields[ 5 ] === 'Demo d.o.o.' && upn.fields[ 6 ] === 'Šmartinska cesta 5' && upn.fields[ 7 ] === '3310 Žalec' && upn.fields[ 8 ] === cents && upn.fields[ 11 ] === 'OTHR' && upn.fields[ 12 ] === `Payment for order ${ second.id }` && upn.fields[ 14 ] === 'SI56020360253863406' && upn.fields[ 15 ] === `SI00${ second.id }` && upn.fields[ 16 ] === 'Checkout Demo d.o.o.' && upn.fields[ 17 ] === 'Testna ulica 1' && upn.fields[ 18 ] === '3000 Celje' && upn.fields.length === 21, upn.fields );
	check( 'upn: an order paid on delivery gets no code', ! ( first.received?.text ?? '' ).includes( 'sfco-upn' ) );

	const mail = await helper( 'mail&to=ziva%40example.com' );
	const picture = mail.pictures?.find( ( file ) => mail.message.includes( `<img src="cid:${ file.cid }"` ) );
	const mailed = pngRecord( picture?.data );

	check( 'upn: the e-mail to the buyer of the bank transfer shows the code as a picture inside the message', mail.found && picture?.type === 'image/png' && picture.disposition === 'inline' && mail.pictures.length === 1, { found: mail.found, subject: mail.subject, pictures: mail.pictures?.map( ( file ) => ( { ...file, data: undefined } ) ) } );
	check( 'upn: a reader decodes the code of the e-mail, the same record as on "order received"', mailed.version === 15 && mailed.eci === 4 && JSON.stringify( mailed.fields ) === JSON.stringify( upn.fields ), { ...mailed, fields: mailed.fields?.join( '|' ) } );

	// 5. A store that keeps the name its VAT field had.
	await helper( 'set&vat_key=ddv' );
	const renamed = await buy( shop, buyer( { sfco_company_invoice: '1', billing_company: 'Demo d.o.o.', ddv: 'SI87654321' } ) );
	const third = await helper( 'order' );

	check( 'company: the VAT field takes the name the store gives it', renamed.page.text.includes( 'name="ddv"' ) && ! renamed.page.text.includes( 'name="billing_vat"' ) );
	check( 'company: the number is saved in the order under that name', renamed.answer.result === 'success' && third.vat_meta === 'ddv' && third.vat === 'SI87654321', third );
	await helper( 'set&vat_key=billing_vat' );

	await helper( 'set&company=no' );
	const plain = await buy( shop, buyer() );

	check( 'company: a store can do without it', ! plain.page.text.includes( 'sfco_company_invoice' ) && plain.answer.result === 'success' );
	await helper( 'set&company=yes' );

	// 6. A larger cart: free delivery is offered, as the store set it.
	const large = await buy( shop, buyer(), { product: shop.large } );

	check( 'delivery: what the store offers for a cart shows in the delivery step', large.page.text.includes( 'free_shipping' ) && ! first.page.text.includes( 'free_shipping' ) && ( large.page.text.match( /name="shipping_method\[0\]"/g ) || [] ).length === 3 );
	check( 'delivery: free delivery is said to be free', large.page.text.includes( 'sfco-free sfco-free--done' ) );

	// 6a. What broke other checkouts of ours: a required field the buyer could not see, an error that did not say
	//     which field, orders without a billing address. WooCommerce asks for the billing address with every way of
	//     delivery, pickup too, and its fields stay in sight.
	const asked = [ ...html.matchAll( /<p class="form-row ([^"]*)" id="(\w+)_field"/g ) ].filter( ( [ , classes ] ) => ` ${ classes } `.includes( ' validate-required ' ) );

	check( 'fields: no field WooCommerce asks for is one the plugin hides', asked.length >= 6 && asked.every( ( [ , classes ] ) => ! classes.includes( 'sfco-company-field' ) ), asked.map( ( found ) => found[ 2 ] ) );

	const autofill = ( name ) => html.match( new RegExp( `<(?:input|select)[^>]*name="${ name }"[^>]*>` ) )?.[ 0 ].match( /autocomplete="([^"]*)"/ )?.[ 1 ] ?? '';
	const given = autofill( 'billing_first_name' );

	check( 'fields: the browser can fill in the buyer, the company name from the same address', given.endsWith( 'given-name' ) && autofill( 'billing_email' ).split( ' ' ).includes( 'email' ) && autofill( 'billing_phone' ).split( ' ' ).includes( 'tel' ) && autofill( 'billing_company' ) === given.replace( /given-name$/, 'organization' ), { given, company: autofill( 'billing_company' ) } );

	const counted = ( await helper( 'order' ) ).count;
	const blank = await buy( shop, buyer( { billing_address_1: '', billing_postcode: '' } ) );
	const told = String( blank.answer.messages || '' );
	const named = [ ...told.matchAll( /data-id="([^"]+)"/g ) ].map( ( found ) => found[ 1 ] );

	check( 'fields: a form without the address is refused, and the refusal names each missing field', blank.answer.result === 'failure' && /Street address/.test( told ) && /Postcode/.test( told ), told );
	check( 'fields: each error points at a field the buyer sees in the form', named.length >= 2 && named.every( ( id ) => html.includes( `id="${ id }"` ) && ! new RegExp( `class="[^"]*sfco-company-field[^"]*" id="${ id }_field"` ).test( html ) ), named );
	check( 'fields: a refused form makes no order', ( await helper( 'order' ) ).count === counted );

	const pickup = html.match( /value="(local_pickup:\d+)"/ )?.[ 1 ] ?? '';
	const collected = await buy( shop, buyer( { 'shipping_method[0]': pickup, billing_phone: '+386 41 123 456' } ) );
	const picked = await helper( 'order' );

	check( 'pickup: the order is accepted without a delivery charge and keeps the whole billing address', collected.answer.result === 'success' && picked.method === 'local_pickup' && Number( picked.shipping ) === 0 && picked.street === 'Šmartinska cesta 5' && picked.postcode === '3310' && picked.city === 'Žalec' && picked.phone.replace( /\D/g, '' ) === '38641123456', { answer: collected.answer, picked } );

	const nothing = await buy( shop, buyer( { 'shipping_method[0]': pickup, billing_address_1: '', billing_city: '' } ) );

	check( 'pickup: without the address the refusal names the fields, as with delivery', nothing.answer.result === 'failure' && /Street address/.test( String( nothing.answer.messages ) ) && /Town \/ City/.test( String( nothing.answer.messages ) ), nothing.answer );

	// 6b. A browser whose scripts failed sends the form to the checkout page itself. WooCommerce takes it there too.
	const bare = visitor();

	await bare.get( `/?add-to-cart=${ shop.small }` );

	const bareForm = await bare.open( shop.checkout );
	const bareSent = await bare.post( shop.checkout, { ...buyer( { payment_method: 'bacs' } ), woocommerce_checkout_place_order: 'Place order', 'woocommerce-process-checkout-nonce': nonce( bareForm.text ), _wp_http_referer: shop.checkout } );

	check( 'no script: the form sent to the page itself places the order and leads to "order received"', [ 301, 302, 303 ].includes( bareSent.status ) && /order-received/.test( bareSent.location ) && ( await helper( 'order' ) ).count === counted + 2, `${ bareSent.status } ${ bareSent.location } ${ bareSent.text.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).slice( 0, 400 ) }` );

	// 6c. Beside a checkout plugin that takes the checkout page over and a page builder that replaces a
	//     WooCommerce template and draws every page ahead of time. Both are stand-ins, see tests/helper.php.
	await helper( 'fakes&on=1' );
	const beside = await buy( shop, buyer() );
	const drawn = beside.page.text;

	check( 'beside: with a checkout plugin and a page builder switched on, the page is still the page of this plugin', ours( drawn ) && ! drawn.includes( 'data-fake-checkout-plugin' ), bodyClass( drawn ) );
	check( 'beside: the page is drawn once', ( drawn.match( /<form[^>]*name="checkout"/g ) || [] ).length === 1 && ( drawn.match( /id="place_order"/g ) || [] ).length === 1 && ( drawn.match( /<body/g ) || [] ).length === 1 );
	check( 'beside: the stylesheet of the plugin is on it, once', ( drawn.match( /starfiniti-checkout\/assets\/checkout\.css/g ) || [] ).length === 1 );
	check( 'beside: WooCommerce draws the form from its own template, not from the one the builder put in its place', ! drawn.includes( 'data-fake-builder-form' ) && drawn.includes( 'id="customer_details"' ) );
	check( 'beside: the order is accepted', beside.answer.result === 'success', beside.answer );
	check( 'beside: the payment is in the form once though a page builder took it out of the order box for a checkout drawn before the page', ( drawn.match( /id="payment"/g ) || [] ).length === 1 && /name="payment_method"/.test( drawn.slice( drawn.indexOf( 'id="payment"' ) ) ) && drawn.indexOf( 'id="payment"' ) > drawn.indexOf( 'id="order_review"' ) );
	check( 'beside: Stripe has its session brought up to date once, before it prints it on the page', ( drawn.match( /id="wc-stripe-checkout-session-data" data-synced="1"/g ) || [] ).length === 1 && ! /data-synced="[02-9]"/.test( drawn ), ( drawn.match( /data-synced="\d+"/g ) || [] ).join( ' ' ) );
	check( 'beside: the delivery step is in the form though an SEO plugin drew the checkout once before the page did', /class="form-row sfco-delivery"/.test( drawn ) && /name="shipping_method\[0\]"/.test( drawn.slice( drawn.indexOf( 'sfco-delivery' ) ) ) );

	await helper( 'set&mode=preview' );
	const early = visitor();

	await early.get( `/?add-to-cart=${ shop.small }` );

	const opened = await early.open( `${ shop.checkout }?sfco_preview=1` );

	check( 'beside: the very first request of a preview already shows the page of this plugin', ours( opened.text ) && opened.text.includes( 'starfiniti-checkout/assets/checkout.css' ) && /<form[^>]*name="checkout"/.test( opened.text ) && ! opened.text.includes( 'data-fake-checkout-plugin' ), bodyClass( opened.text ) );

	const others = await buy( shop, buyer() );

	check( 'beside: everybody else stays with the checkout plugin of the store and the template of its builder', others.page.text.includes( 'data-fake-checkout-plugin' ) && others.page.text.includes( 'data-fake-builder-form' ) && ! ours( others.page.text ) );
	check( 'beside: and buys there', others.answer.result === 'success', others.answer );
	await helper( 'set&mode=on' );
	await helper( 'fakes&on=0' );

	// 7. Switched off: the store sells through its own page.
	await helper( 'set&mode=off' );
	const off = await buy( shop, buyer() );
	const before = await helper( 'order' );

	check( 'off: the checkout is the page of the store itself', off.page.status === 200 && ! ours( off.page.text ) && ! off.page.text.includes( 'starfiniti-checkout/assets' ) && off.page.text.includes( 'id="masthead"' ), bodyClass( off.page.text ) );
	check( 'off: the plugin adds no field', ! off.page.text.includes( 'sfco_company_invoice' ) );
	check( 'off: the store sells', off.answer.result === 'success' && before.id > third.id, off.answer );

	// 8. Preview: only the browser that asked sees it.
	await helper( 'set&mode=preview' );
	const stranger = await buy( shop, buyer() );
	const invited = await buy( shop, buyer( { sfco_company_invoice: '1' } ), { before: ( person ) => person.get( '/?sfco_preview=1' ) } );

	check( 'preview: a visitor gets the page of the store and can buy', ! ours( stranger.page.text ) && stranger.answer.result === 'success' );
	check( 'preview: the browser that opened the preview link gets the page of the plugin', invited.person.jar.get( 'sfco_preview' ) === '1' && ours( invited.page.text ) );
	check( 'preview: the form that browser sends is checked by the plugin too', invited.answer.result === 'failure' && /VAT number/.test( String( invited.answer.messages ) ), invited.answer );

	const left = visitor();

	await left.get( '/?sfco_preview=1' );
	await left.get( '/?sfco_preview=0' );
	check( 'preview: the same link with 0 ends it', ! left.jar.has( 'sfco_preview' ) );

	// 9. Standing aside after errors: the store sells through its own page until somebody switches the plugin back on.
	await helper( 'set&mode=on' );
	await helper( 'trip' );
	const aside = await buy( shop, buyer() );

	check( 'guard: after repeated errors the checkout is the page of the store itself', ! ours( aside.page.text ) && aside.answer.result === 'success' );
	await helper( 'reset' );

	const back = await buy( shop, buyer() );

	check( 'guard: switched back on, the page of the plugin returns', ours( back.page.text ), `${ back.page.status } ${ bodyClass( back.page.text ) } ${ back.page.text.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).slice( 0, 500 ) }` );

	// 10. An empty cart is sent to the cart, as WooCommerce does.
	const empty = await visitor().get( shop.checkout );

	check( 'empty: a visitor with an empty cart is sent away from the checkout by WooCommerce', [ 301, 302 ].includes( empty.status ) && empty.location.includes( shop.cart ), `${ empty.status } ${ empty.location } ${ empty.text.replace( /<[^>]*>/g, ' ' ).replace( /\s+/g, ' ' ).slice( 0, 500 ) }` );
}

// What the files themselves promise.
function fileChecks() {
	const script = readFileSync( 'assets/checkout.js', 'utf8' );
	const styles = readFileSync( 'assets/checkout.css', 'utf8' );
	const statements = script.trim().split( '\n' ).map( ( line ) => line.trim() ).filter( ( line ) => line && ! line.startsWith( '//' ) );

	check( 'script: the class that lets the stylesheet hide the company fields is set last, after everything else worked', statements.at( -2 ) === "document.documentElement.classList.add( 'sfco-js' );" && statements.at( -1 ) === '} )();', statements.slice( -2 ) );
	check( 'script: it needs no library', ! /jQuery|\$\(|require\(|import /.test( script ) );
	check( 'styles: the company fields are hidden only where the script has run', /html\.sfco-js body\.sfco \.sfco-company-field:not\(\.sfco-open\) \{\s*display: none;/.test( styles ) && ( styles.match( /sfco-company-field/g ) || [] ).length === 1 );
	check( 'script: the coupon field is offered only once the script can apply a code', /document\.body\.classList\.add\( 'sfco-coupon-ready' \);/.test( script ) && /body\.sfco \.sfco-main \.sfco-coupon \{\s*display: none;/.test( styles ) && /body\.sfco\.sfco-coupon-ready \.sfco-main \.sfco-coupon \{/.test( styles ) );
	check( 'styles: the summary is one box beside the form, as high as the form, and stays in view', /form\.checkout #order_review \{[^}]*grid-column: 2;\s*grid-row: 1 \/ span 60;[^}]*position: sticky;/.test( styles ) );
	check( 'styles: a box a theme or a page builder puts around the order is dissolved too', /form\.checkout > :has\(> #order_review\) \{\s*display: contents;/.test( styles ) );
	check( 'styles: everything else in the form keeps to the side of the form, whatever plugins print', /form\.checkout > \*,\s*body\.sfco \.sfco-page--form \.sfco-main form\.checkout > :has\(> #order_review\) > \* \{\s*grid-column: 1;/.test( styles ) );
	check( 'styles: a box a page builder puts around the form spans the page, only what is printed beside the form keeps to the side of the form', /\.woocommerce > :not\(form\.checkout\):has\(form\.checkout\) \{[^}]*margin: 0 !important;[^}]*max-width: none !important;/.test( styles ) && /\.woocommerce > :not\(form\.checkout\):not\(\.woocommerce\):not\(:has\(form\.checkout\)\) \{\s*margin-left:/.test( styles ) );
	check( 'styles: on a phone only the list of the order and the coupon field fold, what other plugins print stays in sight', styles.includes( '#order_review:not(.sfco-summary-open) > table.woocommerce-checkout-review-order-table,' ) && styles.includes( '#order_review:not(.sfco-summary-open) > .sfco-coupon,' ) && ! /#order_review:not\(\.sfco-summary-open\) > :not\(/.test( styles ) );
	check( 'script: the page reloads itself only for a new session of Stripe, once each and at most three times', script.includes( "getElementById( 'wc-stripe-checkout-session-data' )" ) && script.includes( 'done.length >= 3' ) && 1 === ( script.match( /window\.location\.reload\(\)/g ) || [] ).length );
	check( 'script: an error of WooCommerce opens the field it names where the script folded it', script.includes( "'.woocommerce-NoticeGroup [data-id]'" ) && script.includes( "closest( '.sfco-company-field' )" ) && script.includes( "closest( '#order_review' )" ) );
	check( 'styles: on a wide screen the form gets two thirds of the page and the summary one third, never narrower than 380 pixels', /--sfco-side: max\(33\.333%, 380px\);/.test( styles ) && /form\.checkout \{\s*align-items: start;\s*display: grid;\s*grid-template-columns: minmax\(0, 1fr\) var\(--sfco-side\);/.test( styles ) && ( styles.match( /calc\(100% - var\(--sfco-side\)/g ) || [] ).length >= 5 && ! /[^-]50% - |calc\(50% \+/.test( styles ) );
	check( 'styles: two columns only on a wide screen, the summary first on a narrow one', /@media \(min-width: 1000px\) \{[\s\S]*?form\.checkout \{\s*align-items: start;\s*display: grid;/.test( styles ) && /@media \(max-width: 999px\) \{[\s\S]*?#order_review \{[^}]*order: -1;/.test( styles ) );
	check( 'styles: the radio buttons of the delivery tiles stay in the form, out of sight', /\.sfco-rate > input\[type="radio"\] \{\s*clip-path: inset\(50%\) !important;/.test( styles ) );
	check( 'styles: every rule is for the page of the plugin only', styles.replace( /\/\*[\s\S]*?\*\//g, '' ).split( '}' ).map( ( rule ) => rule.split( '{' )[ 0 ].trim() ).filter( ( selector ) => selector && ! selector.startsWith( '@media' ) && ! selector.startsWith( '@container' ) ).every( ( selector ) => selector.split( ',' ).every( ( part ) => /^\s*(:where\(body\.sfco\)|(html\.sfco-js )?body\.sfco\b)/.test( part ) ) ) );
	check( 'styles: the store sets the colour of the button, then the page builder, then the theme', styles.includes( '--sfco-accent-color: var(--sfco-accent, var(--bde-brand-primary-color, var(--bricks-color-primary, var(--wp--preset--color--primary, #1a1a1a))));' ) );
	check( 'release: tests, scripts and the demo store stay out of the ZIP', /const contents = \[[^\]]*\]/.test( readFileSync( 'scripts/package.mjs', 'utf8' ) ) && ! /const contents = \[[^\]]*'(tests|playground|scripts)'/.test( readFileSync( 'scripts/package.mjs', 'utf8' ) ) );
	check( 'languages: every translation is compiled', readdirSync( 'languages' ).filter( ( file ) => file.endsWith( '.po' ) ).every( ( file ) => existsSync( `languages/${ file.replace( /\.po$/, '.mo' ) }` ) ) );
}

try {
	if ( ! external ) {
		await startPlayground();
	}

	if ( ! existsSync( report ) ) {
		throw new Error( `No report from tests/checks.php at ${ report }.` );
	}

	const fromPhp = JSON.parse( readFileSync( report, 'utf8' ) );

	results.push( ...fromPhp.checks );
	fileChecks();

	if ( fromPhp.shop ) {
		console.log( `Store: WooCommerce ${ fromPhp.shop.woocommerce }, WordPress ${ fromPhp.shop.wordpress }, PHP ${ fromPhp.shop.php }` );
		await checkoutChecks( fromPhp.shop );
	}
} catch ( error ) {
	check( 'the test run itself', false, error.stack || error.message );
} finally {
	server?.kill();
}

const failed = results.filter( ( result ) => ! result.pass );

for ( const result of results ) {
	console.log( ( result.pass ? 'ok      ' : 'FAILED  ' ) + result.name + ( result.detail ? `\n        ${ result.detail }` : '' ) );
}

console.log( `\n${ results.length - failed.length } of ${ results.length } checks passed.` );
process.exit( failed.length ? 1 : 0 );
