/* global wp */
( function ( wp ) {
	'use strict';

	var __ = wp.i18n.__;
	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var registerBlockType = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var SelectControl = wp.components.SelectControl;
	var RangeControl = wp.components.RangeControl;
	var Placeholder = wp.components.Placeholder;
	var Spinner = wp.components.Spinner;
	var ServerSideRender = wp.serverSideRender ? wp.serverSideRender : wp.components.ServerSideRender;

	registerBlockType( 'bimverdi-doffin/anbud-liste', {
		edit: function ( props ) {
			var attributes = props.attributes;
			var setAttributes = props.setAttributes;
			var blockProps = useBlockProps();

			return el(
				Fragment,
				{},
				el(
					InspectorControls,
					{},
					el(
						PanelBody,
						{ title: __( 'Innhold', 'bimverdi-doffin' ), initialOpen: true },
						el( ToggleControl, {
							label: __( 'Vis overskrift', 'bimverdi-doffin' ),
							checked: !! attributes.showHeading,
							onChange: function ( v ) { setAttributes( { showHeading: v } ); }
						} ),
						el( TextControl, {
							label: __( 'Overskrift', 'bimverdi-doffin' ),
							value: attributes.heading || '',
							onChange: function ( v ) { setAttributes( { heading: v } ); }
						} ),
						el( RangeControl, {
							label: __( 'Antall anbud', 'bimverdi-doffin' ),
							value: attributes.limit || 10,
							min: 1,
							max: 50,
							onChange: function ( v ) { setAttributes( { limit: v } ); }
						} ),
						el( SelectControl, {
							label: __( 'Status', 'bimverdi-doffin' ),
							value: attributes.status || '',
							options: [
								{ label: __( 'Bruk standard fra innstillinger', 'bimverdi-doffin' ), value: '' },
								{ label: __( 'Aktive', 'bimverdi-doffin' ), value: 'ACTIVE' },
								{ label: __( 'Utlopte', 'bimverdi-doffin' ), value: 'EXPIRED' },
								{ label: __( 'Tildelt', 'bimverdi-doffin' ), value: 'AWARDED' }
							],
							onChange: function ( v ) { setAttributes( { status: v } ); }
						} ),
						el( TextControl, {
							label: __( 'Fritekstsok (valgfritt)', 'bimverdi-doffin' ),
							value: attributes.search || '',
							onChange: function ( v ) { setAttributes( { search: v } ); }
						} ),
						el( TextareaControl, {
							label: __( 'Overstyr CPV-koder (valgfritt)', 'bimverdi-doffin' ),
							help: __( 'La vaere tom for a bruke globale CPV-koder. Skriv 8-sifrede koder adskilt med komma.', 'bimverdi-doffin' ),
							value: attributes.overrideCpv || '',
							onChange: function ( v ) { setAttributes( { overrideCpv: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Aktiver brukerfilter (CPV + fylker)', 'bimverdi-doffin' ),
							help: __( 'Nar innlogget bruker ser blokken, vis et filterpanel og forhandsfiltrer pa fylkene brukeren har valgt i sin profil.', 'bimverdi-doffin' ),
							checked: !! attributes.enableUserFilter,
							onChange: function ( v ) { setAttributes( { enableUserFilter: v } ); }
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Visning', 'bimverdi-doffin' ), initialOpen: false },
						el( ToggleControl, {
							label: __( 'Vis oppdragsgiver', 'bimverdi-doffin' ),
							checked: !! attributes.showBuyer,
							onChange: function ( v ) { setAttributes( { showBuyer: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Vis publiseringsdato', 'bimverdi-doffin' ),
							checked: !! attributes.showPublished,
							onChange: function ( v ) { setAttributes( { showPublished: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Vis frist', 'bimverdi-doffin' ),
							checked: !! attributes.showDeadline,
							onChange: function ( v ) { setAttributes( { showDeadline: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Vis beskrivelse', 'bimverdi-doffin' ),
							checked: !! attributes.showDescription,
							onChange: function ( v ) { setAttributes( { showDescription: v } ); }
						} ),
						el( ToggleControl, {
							label: __( 'Vis CPV-koder', 'bimverdi-doffin' ),
							checked: !! attributes.showCpv,
							onChange: function ( v ) { setAttributes( { showCpv: v } ); }
						} )
					)
				),
				el(
					'div',
					blockProps,
					ServerSideRender
						? el( ServerSideRender, {
							block: 'bimverdi-doffin/anbud-liste',
							attributes: attributes,
							EmptyResponsePlaceholder: function () {
								return el(
									Placeholder,
									{ icon: 'hammer', label: __( 'Doffin anbudsliste', 'bimverdi-doffin' ) },
									__( 'Ingen anbud funnet. Sjekk valgte CPV-koder og at API-nokkel er satt.', 'bimverdi-doffin' )
								);
							},
							LoadingResponsePlaceholder: function () {
								return el(
									Placeholder,
									{ icon: 'hammer', label: __( 'Doffin anbudsliste', 'bimverdi-doffin' ) },
									el( Spinner, {} )
								);
							}
						} )
						: el(
							Placeholder,
							{ icon: 'hammer', label: __( 'Doffin anbudsliste', 'bimverdi-doffin' ) },
							__( 'Forhandsvisning krever WordPress 6.0+.', 'bimverdi-doffin' )
						)
				)
			);
		},
		save: function () {
			// Dynamisk blokk - rendres server-side.
			return null;
		}
	} );
} )( window.wp );
