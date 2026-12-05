/* "Informe DGT" block: everything adjustable in the sidebar, live preview
   rendered by PHP (the same code as the page). Empty = as in Venta en tu web. */
( function ( wp ) {
	'use strict';
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var be = wp.blockEditor;
	var C = wp.components;
	var keys = [ 'title', 'intro', 'label', 'color', 'textColor', 'plate', 'askName', 'askDni', 'askPhone', 'invoice', 'display' ];
	var attributes = {};
	keys.forEach( function ( k ) { attributes[ k ] = { type: 'string', default: '' }; } );

	var LEVELS = [
		{ label: __( 'As in the settings', 'infocoche-informes' ), value: '' },
		{ label: __( 'Don\'t ask', 'infocoche-informes' ), value: 'off' },
		{ label: __( 'Optional', 'infocoche-informes' ), value: 'optional' },
		{ label: __( 'Required', 'infocoche-informes' ), value: 'required' }
	];

	wp.blocks.registerBlockType( 'infocoche/informe', {
		apiVersion: 2,
		title: __( 'DGT report', 'infocoche-informes' ),
		description: __( 'Form to sell DGT vehicle reports by plate.', 'infocoche-informes' ),
		icon: 'car',
		category: 'widgets',
		keywords: [ 'dgt', 'matrícula', 'informe', 'infocoche' ],
		supports: { html: false, align: [ 'wide' ] },
		attributes: attributes,
		edit: function ( props ) {
			var a = props.attributes;
			function set( key ) {
				return function ( v ) {
					var o = {};
					o[ key ] = v || '';
					props.setAttributes( o );
				};
			}
			function level( key, label, help ) {
				return el( C.SelectControl, { label: label, help: help, value: a[ key ], options: LEVELS, onChange: set( key ) } );
			}
			return el(
				'div',
				be.useBlockProps(),
				el(
					be.InspectorControls,
					null,
					el(
						C.PanelBody,
						{ title: __( 'Texts', 'infocoche-informes' ), initialOpen: true },
						el( C.TextControl, { label: __( 'Title', 'infocoche-informes' ), value: a.title, onChange: set( 'title' ) } ),
						el( C.TextareaControl, { label: __( 'Subtitle', 'infocoche-informes' ), value: a.intro, onChange: set( 'intro' ) } ),
						el( C.TextControl, { label: __( 'Button text', 'infocoche-informes' ), value: a.label, onChange: set( 'label' ), help: __( 'Empty: «Pay €14.97 and get the report» or whatever applies.', 'infocoche-informes' ) } ),
						el( C.TextControl, { label: __( 'Plate already filled in', 'infocoche-informes' ), value: a.plate, onChange: set( 'plate' ), help: __( 'Optional, for example on a car\'s listing.', 'infocoche-informes' ) } )
					),
					el(
						C.PanelBody,
						{ title: __( 'Data you ask for', 'infocoche-informes' ), initialOpen: false },
						level( 'askName', __( 'Full name', 'infocoche-informes' ) ),
						level( 'askDni', __( 'DNI or NIE (ID number)', 'infocoche-informes' ) ),
						level( 'askPhone', __( 'Phone', 'infocoche-informes' ) ),
						level( 'invoice', __( 'Invoice details', 'infocoche-informes' ), __( 'Optional: the customer ticks «I want an invoice».', 'infocoche-informes' ) )
					),
					el(
						C.PanelBody,
						{ title: __( 'Price', 'infocoche-informes' ), initialOpen: false },
						el( C.SelectControl, {
							label: __( 'How it shows', 'infocoche-informes' ),
							value: a.display,
							options: [
								{ label: __( 'As in the settings', 'infocoche-informes' ), value: '' },
								{ label: __( 'Total only', 'infocoche-informes' ), value: 'total' },
								{ label: __( 'Report + DGT fee, and the total', 'infocoche-informes' ), value: 'split' },
								{ label: __( 'Fee, service and VAT separately', 'infocoche-informes' ), value: 'full' }
							],
							onChange: set( 'display' )
						} )
					),
					el(
						C.PanelBody,
						{ title: __( 'Button', 'infocoche-informes' ), initialOpen: false },
						el( 'p', null, __( 'Button colour', 'infocoche-informes' ) ),
						el( C.ColorPalette, { value: a.color, onChange: set( 'color' ) } ),
						el( 'p', null, __( 'Text colour', 'infocoche-informes' ) ),
						el( C.ColorPalette, { value: a.textColor, onChange: set( 'textColor' ) } )
					)
				),
				el( C.Disabled, null, el( wp.serverSideRender, { block: 'infocoche/informe', attributes: a } ) )
			);
		},
		save: function () {
			return null;
		}
	} );
} )( window.wp );
