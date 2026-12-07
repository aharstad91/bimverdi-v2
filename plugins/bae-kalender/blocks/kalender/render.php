<?php
/**
 * Server-render for BAE Kalender Gutenberg-blokk.
 *
 * @var array $attributes Blokk-attributter.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$shortcode_atts = '';
foreach ( array( 'bransje', 'type', 'sted', 'visning' ) as $key ) {
    if ( ! empty( $attributes[ $key ] ) ) {
        $shortcode_atts .= ' ' . $key . '="' . esc_attr( $attributes[ $key ] ) . '"';
    }
}

echo do_shortcode( '[bae_kalender' . $shortcode_atts . ']' );
