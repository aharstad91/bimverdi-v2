( function ( wp ) {
    'use strict';

    var el                = wp.element.createElement;
    var Fragment          = wp.element.Fragment;
    var registerBlockType = wp.blocks.registerBlockType;
    var ServerSideRender  = wp.serverSideRender;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var useBlockProps     = wp.blockEditor.useBlockProps;
    var PanelBody         = wp.components.PanelBody;
    var SelectControl     = wp.components.SelectControl;
    var TextControl       = wp.components.TextControl;
    var __                = wp.i18n.__;

    registerBlockType( 'bae-kalender/kalender', {
        edit: function ( props ) {
            var blockProps = useBlockProps();

            var inspector = el(
                InspectorControls,
                {},
                el(
                    PanelBody,
                    { title: __( 'Visning', 'bae-kalender' ), initialOpen: true },
                    el( SelectControl, {
                        label: __( 'Standardvisning', 'bae-kalender' ),
                        help: __( 'Brukeren kan veksle videre i frontend.', 'bae-kalender' ),
                        value: props.attributes.visning || 'begge',
                        options: [
                            { label: __( 'Begge (kalender + liste)', 'bae-kalender' ), value: 'begge' },
                            { label: __( 'Bare kalender', 'bae-kalender' ),            value: 'kalender' },
                            { label: __( 'Bare liste', 'bae-kalender' ),               value: 'liste' }
                        ],
                        onChange: function ( v ) { props.setAttributes( { visning: v } ); }
                    } )
                ),
                el(
                    PanelBody,
                    { title: __( 'Forhåndsfiltre', 'bae-kalender' ), initialOpen: false },
                    el( SelectControl, {
                        label: __( 'Bransje', 'bae-kalender' ),
                        value: props.attributes.bransje,
                        options: [
                            { label: __( 'Alle', 'bae-kalender' ), value: '' },
                            { label: __( 'Bygg', 'bae-kalender' ), value: 'bygg' },
                            { label: __( 'Anlegg', 'bae-kalender' ), value: 'anlegg' },
                            { label: __( 'Eiendom', 'bae-kalender' ), value: 'eiendom' },
                            { label: __( 'Annet', 'bae-kalender' ), value: 'annet' }
                        ],
                        onChange: function ( v ) { props.setAttributes( { bransje: v } ); }
                    } ),
                    el( SelectControl, {
                        label: __( 'Type', 'bae-kalender' ),
                        value: props.attributes.type,
                        options: [
                            { label: __( 'Alle', 'bae-kalender' ), value: '' },
                            { label: __( 'Konferanse', 'bae-kalender' ), value: 'konferanse' },
                            { label: __( 'Webinar', 'bae-kalender' ), value: 'webinar' },
                            { label: __( 'Kurs', 'bae-kalender' ), value: 'kurs' },
                            { label: __( 'Messe', 'bae-kalender' ), value: 'messe' },
                            { label: __( 'Annet', 'bae-kalender' ), value: 'annet' }
                        ],
                        onChange: function ( v ) { props.setAttributes( { type: v } ); }
                    } ),
                    el( TextControl, {
                        label: __( 'Sted', 'bae-kalender' ),
                        help: __( 'Fri tekst (f.eks. Oslo eller Digital).', 'bae-kalender' ),
                        value: props.attributes.sted,
                        onChange: function ( v ) { props.setAttributes( { sted: v } ); }
                    } )
                )
            );

            var preview = el(
                'div',
                blockProps,
                el( ServerSideRender, {
                    block: 'bae-kalender/kalender',
                    attributes: props.attributes
                } )
            );

            return el( Fragment, {}, inspector, preview );
        },
        save: function () {
            return null;
        }
    } );
} )( window.wp );
