/**
 * Editor script for the "Eigyo Calendar" block.
 * Plain JavaScript using WordPress globals, so no build step is needed.
 */
( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var RangeControl = wp.components.RangeControl;
	var SelectControl = wp.components.SelectControl;
	var ServerSideRender = wp.serverSideRender;

	wp.blocks.registerBlockType( 'eigyo-calendar/calendar', {
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Calendar settings', 'eigyo-calendar' ) },
						el( RangeControl, {
							label: __( 'Months to show', 'eigyo-calendar' ),
							min: 1,
							max: 3,
							value: props.attributes.months,
							onChange: function ( value ) {
								props.setAttributes( { months: value } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Previous and next month buttons', 'eigyo-calendar' ),
							help: __( 'Visitors can look at other months. The buttons appear on the site, not in the editor.', 'eigyo-calendar' ),
							value: props.attributes.nav || '',
							options: [
								{ value: '', label: __( 'Same as the settings screen', 'eigyo-calendar' ) },
								{ value: 'show', label: __( 'Show', 'eigyo-calendar' ) },
								{ value: 'hide', label: __( 'Hide', 'eigyo-calendar' ) },
							],
							onChange: function ( value ) {
								props.setAttributes( { nav: value } );
							},
							__nextHasNoMarginBottom: true,
						} )
					)
				),
				el( ServerSideRender, {
					block: 'eigyo-calendar/calendar',
					attributes: props.attributes,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
