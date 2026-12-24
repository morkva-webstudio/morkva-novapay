( function () {
	// NovaPay order box: "Check payment status" asks NovaPay and reloads the page to show the new order
	// state; an error stays under the button.
	const cfg = window.MrkvNovaPayOrder || {};

	document.querySelectorAll( '.mrkv-novapay-status button' ).forEach( ( button ) => {
		const result = button.parentNode.querySelector( '.mrkv-novapay-status__result' );

		button.addEventListener( 'click', () => {
			button.disabled = true;
			result.className = 'mrkv-novapay-status__result';
			result.textContent = cfg.checking || '…';

			const body = new URLSearchParams( {
				action: cfg.action,
				nonce: button.dataset.mrkvNonce,
				order_id: button.dataset.mrkvOrder,
			} );

			fetch( cfg.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } )
				.then( ( response ) => response.json() )
				.then( ( json ) => {
					if ( json && json.success ) {
						window.location.reload();
						return;
					}
					throw new Error( ( json && json.data && json.data.message ) || '' );
				} )
				.catch( ( error ) => {
					button.disabled = false;
					result.classList.add( 'is-error' );
					result.textContent = error.message || 'Error';
				} );
		} );
	} );
} )();
