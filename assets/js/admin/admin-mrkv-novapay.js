( function () {
	// Live preview of the checkout logo next to its select: variant, background and height.
	const cfg = window.MrkvNovaPayAdmin || {};
	const logoSelect = document.getElementById( 'woocommerce_mrkv_novapay_logo' );
	const logoHeight = document.getElementById( 'woocommerce_mrkv_novapay_logo_height' );

	if ( ! logoSelect || ! cfg.logos ) {
		return;
	}

	const preview = document.createElement( 'span' );
	preview.className = 'mrkv-novapay-logo-preview';
	const img = document.createElement( 'img' );
	img.alt = 'NovaPay';
	preview.appendChild( img );
	logoSelect.insertAdjacentElement( 'afterend', preview );

	const update = () => {
		const variant = logoSelect.value;
		const height = Math.min( 80, Math.max( 12, parseInt( logoHeight && logoHeight.value, 10 ) || 24 ) );
		preview.hidden = ! cfg.logos[ variant ];
		preview.classList.toggle( 'is-dark', 'dark' === variant );
		if ( cfg.logos[ variant ] ) {
			img.src = cfg.logos[ variant ];
			img.style.height = height + 'px';
		}
	};

	logoSelect.addEventListener( 'change', update );
	if ( logoHeight ) {
		logoHeight.addEventListener( 'input', update );
	}
	update();
} )();
