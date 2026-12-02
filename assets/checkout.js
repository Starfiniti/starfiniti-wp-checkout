/**
 * Starfiniti Checkout: opens the company fields when "Invoice to a company" is ticked.
 *
 * Everything here is optional. Without this file the fields are simply visible and the checkout works the same.
 * The class that lets the stylesheet hide the fields is set last, after everything else worked.
 */
( function () {
	'use strict';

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

	document.documentElement.classList.add( 'sfco-js' );
} )();
