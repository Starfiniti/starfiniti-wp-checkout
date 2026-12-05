/**
 * Starfiniti Checkout: small helps on the checkout page.
 *
 * - Opens the company fields when "Invoice to a company" is ticked.
 * - Folds the order summary on a phone, with the total on the bar that opens it.
 * - Applies a coupon from the field in the summary, the way the coupon form of WooCommerce does.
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

	company();
	summary();

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', coupon );
	} else {
		coupon();
	}

	document.documentElement.classList.add( 'sfco-js' );
} )();
