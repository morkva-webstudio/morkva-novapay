( function () {
	const settings = ( window.wc && window.wc.wcSettings && window.wc.wcSettings.getSetting )
		? window.wc.wcSettings.getSetting( 'mrkv_novapay_data', {} )
		: {};

	const title = settings.title || 'NovaPay';
	const description = settings.description || '';

	// WooCommerce caps label images at 24px (max-height): the chosen height goes inline.
	const height = settings.icon_height || 24;
	const logoStyle = { height: height + 'px', maxHeight: height + 'px', width: 'auto', maxWidth: '100%' };

	const Label = () => window.wp.element.createElement(
		'span',
		{ className: 'wc-block-components-payment-method-label', style: { display: 'inline-flex', alignItems: 'center', gap: '12px' } },
		title,
		settings.icon
			? window.wp.element.createElement( 'img', { src: settings.icon, alt: 'NovaPay', className: 'mrkv-novapay-checkout-logo', style: logoStyle } )
			: null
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
