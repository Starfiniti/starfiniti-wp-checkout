/**
 * Starfiniti Checkout: small helps on the checkout page.
 *
 * - Opens the company fields when "Invoice to a company" is ticked.
 * - Folds the order summary on a phone, with the total on the bar that opens it.
 * - Applies a coupon from the field in the summary, the way the coupon form of WooCommerce does.
 * - Opens what an error of WooCommerce points at, so a buyer never has to fix a field out of sight.
 * - Reloads the page once when Stripe changed the session its card form was drawn with, with what the buyer typed.
 *
 * Everything here is optional. Without this file the company fields are simply visible, the summary is open and the
 * coupon form of WooCommerce stays above the checkout. The class that lets the stylesheet hide and fold is set last,
 * after everything else worked.
 */
( function () {
	'use strict';

	function company() {
		var box = document.getElementById( 'sfco_company_invoice' );
		var rows = document.querySelectorAll( '.sfco-company-field' );

		if ( ! box || ! rows.length ) {
			return;
		}

		function filled() {
			for ( var i = 0; i < rows.length; i++ ) {
				var input = rows[ i ].querySelector( 'input, textarea, select' );

				if ( input && '' !== String( input.value ).trim() ) {
					return true;
				}
			}

			return false;
		}

		function show() {
			for ( var i = 0; i < rows.length; i++ ) {
				rows[ i ].classList.toggle( 'sfco-open', box.checked );
			}
		}

		// A buyer who comes back with the company already filled in sees it.
		if ( filled() ) {
			box.checked = true;
		}

		box.addEventListener( 'change', show );
		show();
	}

	function summary() {
		var box = document.getElementById( 'order_review' );
		var toggle = box ? box.querySelector( '.sfco-summary-toggle' ) : null;

		if ( ! toggle ) {
			return;
		}

		var label = toggle.querySelector( '.sfco-summary-toggle__label' );
		var total = toggle.querySelector( '.sfco-summary-toggle__total' );

		// The total as WooCommerce shows it under the products, again after every refresh of the table.
		function count() {
			var amount = box.querySelector( '.order-total td .woocommerce-Price-amount' );

			total.textContent = amount ? amount.textContent : '';
		}

		toggle.addEventListener( 'click', function () {
			var open = box.classList.toggle( 'sfco-summary-open' );

			toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
			label.textContent = label.getAttribute( open ? 'data-hide' : 'data-show' );
		} );

		if ( window.MutationObserver ) {
			new window.MutationObserver( count ).observe( box, { childList: true } );
		}

		count();
	}

	// WooCommerce puts its errors at the top of the form, each naming its field in data-id. A field the script folded
	// away (the company fields, the order box on a phone) is opened, so the buyer sees what to fix.
	function errors() {
		var form = document.querySelector( 'form.checkout' );

		if ( ! form || ! window.MutationObserver ) {
			return;
		}

		new window.MutationObserver( function () {
			var named = form.querySelectorAll( '.woocommerce-NoticeGroup [data-id]' );

			for ( var i = 0; i < named.length; i++ ) {
				var field = document.getElementById( named[ i ].getAttribute( 'data-id' ) );
				var company = document.getElementById( 'sfco_company_invoice' );
				var box = field ? field.closest( '#order_review' ) : null;

				if ( field && company && ! company.checked && field.closest( '.sfco-company-field' ) ) {
					company.checked = true;
					company.dispatchEvent( new window.Event( 'change' ) );
				}

				if ( box && ! box.classList.contains( 'sfco-summary-open' ) && box.querySelector( '.sfco-summary-toggle' ) ) {
					box.querySelector( '.sfco-summary-toggle' ).click();
				}
			}
		} ).observe( form, { childList: true } );
	}

	// Runs once the scripts of WooCommerce, printed in the same place, have set their parameters.
	function coupon() {
		var box = document.querySelector( '.sfco-coupon' );
		var form = document.querySelector( 'form.checkout' );
		var params = window.wc_checkout_params;

		if ( ! box || ! form || ! params || ! params.wc_ajax_url || ! params.apply_coupon_nonce || ! window.fetch || ! window.URLSearchParams ) {
			return;
		}

		var input = box.querySelector( 'input' );
		var button = box.querySelector( 'button' );
		var note = box.querySelector( '.sfco-coupon__note' );

		function apply() {
			var code = input.value.trim();
			var email = document.getElementById( 'billing_email' );

			if ( '' === code || button.disabled ) {
				return;
			}

			button.disabled = true;

			window.fetch( String( params.wc_ajax_url ).replace( '%%endpoint%%', 'apply_coupon' ), {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: new window.URLSearchParams( { security: params.apply_coupon_nonce, coupon_code: code, billing_email: email ? email.value : '' } ).toString(),
			} ).then( function ( answer ) {
				return answer.text();
			} ).then( function ( html ) {
				// The notice WooCommerce wrote for the code, accepted or not.
				note.innerHTML = html;

				if ( -1 === html.indexOf( 'woocommerce-error' ) ) {
					input.value = '';
				}

				// The event the checkout script of WooCommerce listens for on its form: refresh the order.
				form.dispatchEvent( new window.Event( 'update', { bubbles: true } ) );
			} ).catch( function () {
				note.textContent = '';
			} ).then( function () {
				button.disabled = false;
			} );
		}

		button.addEventListener( 'click', apply );

		// Enter in the field applies the code instead of sending the order.
		input.addEventListener( 'keydown', function ( event ) {
			if ( 'Enter' === event.key ) {
				event.preventDefault();
				apply();
			}
		} );

		document.body.classList.add( 'sfco-coupon-ready' );
	}

	// The card form of Stripe (with Adaptive Pricing) keeps the session at Stripe it was drawn with, and every refresh of
	// the order brings the session the server holds now. When that is another one (the first expired, a declined card
	// used it for an order), the form only says "We couldn't update your order total. Please refresh the page", the
	// card cannot be paid, and some stores refresh the order again on every such notice. The page reloads itself, as
	// the notice asks, once for each new session and at most three times in a visit. WooCommerce fills the address
	// back in after a reload, not the name, the e-mail or the phone: what the buyer typed goes along for that one
	// reload, in the storage of the tab, and is gone once the page took it back.
	var STRIPE_FIELDS = 'sfco-stripe-fields';

	// A browser that blocks storage throws on the mere question.
	function storage() {
		try {
			return window.JSON && window.sessionStorage ? window.sessionStorage : null;
		} catch ( error ) {
			return null;
		}
	}

	function typed( form ) {
		return Array.prototype.filter.call( form.querySelectorAll( 'input[type="text"], input[type="email"], input[type="tel"], textarea' ), function ( field ) {
			return field.name && ! /pass|card|cvc|account_/i.test( field.name );
		} );
	}

	function stripeFields() {
		var form = document.querySelector( 'form.checkout' );
		var store = storage();
		var data = null;

		if ( ! store ) {
			return;
		}

		try {
			data = JSON.parse( store.getItem( STRIPE_FIELDS ) || 'null' );
			store.removeItem( STRIPE_FIELDS );
		} catch ( error ) {
			return;
		}

		if ( ! form || ! data ) {
			return;
		}

		typed( form ).forEach( function ( field ) {
			if ( '' === field.value && 'string' === typeof data[ field.name ] ) {
				field.value = data[ field.name ];
			}
		} );
	}

	function stripe() {
		var form = document.querySelector( 'form.checkout' );
		var store = storage();
		var key = 'sfco-stripe-reloads';
		var kept = '';

		if ( ! form || ! window.MutationObserver || ! store ) {
			return;
		}

		function session() {
			var element = document.getElementById( 'wc-stripe-checkout-session-data' );

			try {
				return element ? String( JSON.parse( element.getAttribute( 'data-checkout-session' ) ).session_id || '' ) : '';
			} catch ( error ) {
				return '';
			}
		}

		function check() {
			var now = session();
			var done;

			if ( '' === now || now === kept ) {
				return;
			}

			if ( '' === kept ) {
				kept = now;
				return;
			}

			kept = now;

			try {
				done = String( store.getItem( key ) || '' ).split( ',' ).filter( Boolean );

				if ( -1 !== done.indexOf( now ) || done.length >= 3 ) {
					return;
				}

				done.push( now );
				store.setItem( key, done.join( ',' ) );
				store.setItem( STRIPE_FIELDS, JSON.stringify( typed( form ).reduce( function ( data, field ) {
					if ( '' !== field.value ) {
						data[ field.name ] = field.value;
					}

					return data;
				}, {} ) ) );
			} catch ( error ) {
				return;
			}

			window.location.reload();
		}

		check();
		new window.MutationObserver( check ).observe( form, { childList: true, subtree: true } );
	}

	stripeFields();
	company();
	summary();
	errors();
	stripe();

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', coupon );
	} else {
		coupon();
	}

	document.documentElement.classList.add( 'sfco-js' );
} )();
