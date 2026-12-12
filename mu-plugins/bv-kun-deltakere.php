<?php
/**
 * Plugin Name: BV Kun deltakere
 * Description: Blokker med CSS-klassen "bv-kun-deltakere" vises bare for brukere koblet til betalende foretak.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Er brukeren koblet til et betalende foretak (Deltaker+)?
 * TILPASS: bytt ut innmaten med slik BIM Verdi 2.0 faktisk lagrer koblingen.
 */
function bv_er_betalende_deltaker( $user_id = 0 ) {
    $user_id = $user_id ?: get_current_user_id();
    if ( ! $user_id ) return false;

    // Redaktører og admin ser alltid innholdet
    if ( user_can( $user_id, 'edit_others_posts' ) ) return true;

    // ANTATT datamodell – må sjekkes mot bimverdi-v2:
    $foretak_id = (int) get_user_meta( $user_id, 'bv_foretak_id', true );
    $er_betalende = $foretak_id
        && get_post_meta( $foretak_id, 'foretakstype', true ) === 'foretak';

    return (bool) apply_filters( 'bv_er_betalende_deltaker', $er_betalende, $user_id, $foretak_id );
}

add_filter( 'render_block', function ( $html, $block ) {
    $klasser = $block['attrs']['className'] ?? '';
    if ( ! preg_match( '/(^|\s)bv-kun-deltakere(\s|$)/', $klasser ) ) return $html;
    if ( is_admin() ) return $html;

    if ( bv_er_betalende_deltaker() ) return $html;

    // Melding til alle andre
    $tekst = is_user_logged_in()
        ? 'Referatet er tilgjengelig for deltakere i BIM Verdi.'
        : 'Referatet er tilgjengelig for deltakere i BIM Verdi. <a href="' . esc_url( wp_login_url( get_permalink() ) ) . '">Logg inn</a>';

    return '<div class="bv-kun-deltakere-lukket"><p>🔒 ' . $tekst . '</p></div>';
}, 10, 2 );
