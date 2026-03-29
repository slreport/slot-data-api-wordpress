( function( blocks, element, blockEditor, components, serverSideRender ) {
	var el = element.createElement;
	var TextControl = components.TextControl;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var ServerSideRender = serverSideRender;

	blocks.registerBlockType( 'slot-data-api/slot-card', {
		title: 'Slot Data Card',
		description: 'Display slot game data from slot.report API.',
		icon: 'database',
		category: 'widgets',
		attributes: {
			slug: {
				type: 'string',
				default: '',
			},
		},
		edit: function( props ) {
			var slug = props.attributes.slug;

			return el( element.Fragment, {},
				el( InspectorControls, {},
					el( PanelBody, { title: 'Slot Settings', initialOpen: true },
						el( TextControl, {
							label: 'Slot Slug',
							help: 'e.g. gates-of-olympus, starburst, sweet-bonanza',
							value: slug,
							onChange: function( val ) {
								props.setAttributes( { slug: val } );
							},
						} )
					)
				),
				slug
					? el( ServerSideRender, {
						block: 'slot-data-api/slot-card',
						attributes: props.attributes,
					} )
					: el( 'div', {
						style: {
							padding: '20px',
							background: '#f9fafb',
							border: '1px dashed #d1d5db',
							borderRadius: '8px',
							textAlign: 'center',
							color: '#6b7280',
						},
					}, 'Enter a slot slug in the block settings to display a Slot Data Card.' )
			);
		},
		save: function() {
			return null; // Server-side rendered.
		},
	} );
} )( wp.blocks, wp.element, wp.blockEditor, wp.components, wp.serverSideRender );
