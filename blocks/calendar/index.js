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
