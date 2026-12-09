<?php
/**
 * BIM Verdi - Eksport av påmeldinger via REST
 *
 * GET /wp-json/bv/v1/pameldinger?arrangement=ID
 *
 * Returnerer alle påmeldinger (post_type pamelding) for et arrangement:
 * ID, e-post, foretak, status og påmeldingstidspunkt.
 *
 * Utvalget bruker samme metanøkler som filteret filter_arrangement i
 * adminlisten (bimverdi-pamelding-admin.php): 'arrangement' ELLER
 * 'pamelding_arrangement'. Bare publiserte påmeldinger, som i adminlisten
 * og CSV-eksporten.
 *
 * Tilgang: innloggede brukere med edit_posts (cookie + nonce eller
 * applikasjonspassord).
 *
 * @package BimVerdi
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', 'bv_pameldinger_eksport_register_route');

function bv_pameldinger_eksport_register_route() {
    register_rest_route('bv/v1', '/pameldinger', [
        'methods'             => WP_REST_Server::READABLE,
        'callback'            => 'bv_pameldinger_eksport_hent',
        'permission_callback' => function () {
            return current_user_can('edit_posts');
        },
        'args'                => [
            'arrangement' => [
                'description'       => 'ID til arrangementet.',
                'type'              => 'integer',
                'required'          => true,
                'minimum'           => 1,
                'sanitize_callback' => 'absint',
            ],
        ],
    ]);
}

/**
 * Henter en ID-verdi fra et ACF-felt eller rå postmeta (ACF kan returnere
 * et objekt/array avhengig av feltoppsettet).
 */
function bv_pameldinger_eksport_id_fra_felt($post_id, array $nokler) {
    foreach ($nokler as $nokkel) {
        $verdi = function_exists('get_field')
            ? get_field($nokkel, $post_id, false)
            : get_post_meta($post_id, $nokkel, true);

        if (is_array($verdi)) {
            $verdi = $verdi['ID'] ?? 0;
        } elseif (is_object($verdi)) {
            $verdi = $verdi->ID ?? 0;
        }

        if ((int) $verdi > 0) {
            return (int) $verdi;
        }
    }
    return 0;
}

function bv_pameldinger_eksport_hent(WP_REST_Request $request) {
    $arrangement_id = (int) $request->get_param('arrangement');

    if (!get_post($arrangement_id)) {
        return new WP_Error(
            'bv_arrangement_finnes_ikke',
            'Fant ikke arrangementet.',
            ['status' => 404]
        );
    }

    $pameldinger = get_posts([
        'post_type'        => 'pamelding',
        'post_status'      => 'publish',
        'posts_per_page'   => -1,
        'orderby'          => 'date',
        'order'            => 'ASC',
        'suppress_filters' => true,
        'meta_query'       => [
            'relation' => 'OR',
            ['key' => 'arrangement', 'value' => $arrangement_id],
            ['key' => 'pamelding_arrangement', 'value' => $arrangement_id],
        ],
    ]);

    $resultat = [];

    foreach ($pameldinger as $pamelding) {
        $user_id = bv_pameldinger_eksport_id_fra_felt($pamelding->ID, ['bruker', 'pamelding_bruker']);
        $user    = $user_id ? get_userdata($user_id) : null;

        $foretak = null;
        if ($user) {
            $company_id = get_user_meta($user->ID, 'bimverdi_company_id', true)
                ?: get_user_meta($user->ID, 'bim_verdi_company_id', true)
                ?: (function_exists('get_field') ? get_field('tilknyttet_foretak', 'user_' . $user->ID, false) : 0);
            if (is_array($company_id)) {
                $company_id = $company_id['ID'] ?? 0;
            }
            if ($company_id && get_post((int) $company_id)) {
                $foretak = [
                    'id'   => (int) $company_id,
                    'navn' => get_the_title((int) $company_id),
                ];
            }
        }

        $status = function_exists('get_field')
            ? get_field('pamelding_status', $pamelding->ID)
            : get_post_meta($pamelding->ID, 'pamelding_status', true);

        $resultat[] = [
            'id'      => $pamelding->ID,
            'epost'   => $user ? $user->user_email : null,
            'foretak' => $foretak,
            'status'  => $status ?: null,
            'pameldt' => get_post_time('c', false, $pamelding),
        ];
    }

    return rest_ensure_response([
        'arrangement' => [
            'id'     => $arrangement_id,
            'tittel' => get_the_title($arrangement_id),
        ],
        'antall'      => count($resultat),
        'pameldinger' => $resultat,
    ]);
}
