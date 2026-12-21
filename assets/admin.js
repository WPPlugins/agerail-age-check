( function () {
	var copy = document.getElementById( 'agerail-age-check-copy' );
	var checkout = document.querySelector( 'input[name="position"][value="checkout"]' );

	if ( copy ) {
		copy.addEventListener( 'click', function () {
			var report = document.getElementById( 'agerail-age-check-report' );
			report.hidden = false;
			report.select();
			document.execCommand( 'copy' );
		} );
	}

	// The product choices belong to checkout: open, and one of them required, only while it is
	// chosen. Without this script both stay open and a save that chooses checkout needs one.
	function choose() {
		document.querySelectorAll( 'input[name="scope"]' ).forEach( function ( scope ) {
			scope.disabled = ! checkout.checked;
			scope.required = checkout.checked;
		} );
	}

	if ( checkout ) {
		document.querySelectorAll( 'input[name="position"]' ).forEach( function ( position ) {
			position.addEventListener( 'change', choose );
		} );
		choose();
	}
}() );
