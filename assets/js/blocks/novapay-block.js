( function () {
	const settings = ( window.wc && window.wc.wcSettings && window.wc.wcSettings.getSetting )
		? window.wc.wcSettings.getSetting( 'mrkv_novapay_data', {} )
		: {};

	const title = settings.title || 'NovaPay';
	const description = settings.description || '';

	// WooCommerce caps label images at 24px (max-height): the chosen height goes inline.
	const logoStyle = settings.icon_height
		? { height: settings.icon_height + 'px', maxHeight: settings.icon_height + 'px', width: 'auto', maxWidth: '100%' }
		: { width: '100%', maxWidth: '100px' };

	const Label = () => window.wp.element.createElement(
		'span',
		{ className: 'wc-block-components-payment-method-label' },
		settings.icon
			? window.wp.element.createElement( 'img', { src: settings.icon, alt: 'NovaPay', className: 'mrkv-novapay-checkout-logo', style: logoStyle } )
			: null,
		settings.icon ? '  ' + title : title
	);

	const Content = () => window.wp.element.createElement(
		'div',
		{ className: 'wc-block-components-payment-method-content' },
		window.wp.htmlEntities
			? window.wp.htmlEntities.decodeEntities( description )
			: description
	);

	window.wc.wcBlocksRegistry.registerPaymentMethod( {
		name: 'mrkv_novapay',
		label: window.wp.element.createElement( Label ),
		content: window.wp.element.createElement( Content ),
		edit: window.wp.element.createElement( Content ),
		canMakePayment: () => true,
		ariaLabel: title,
		supports: { features: settings.supports || [ 'products' ] },
	} );
} )();
