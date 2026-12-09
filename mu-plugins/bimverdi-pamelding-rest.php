<?php
/**
 * Plugin Name: BIM Verdi – Påmeldinger via REST (for Excel)
 * Description: GET /wp-json/bimverdi/v1/pameldinger?arrangement=ID gir samme kolonner som
 *              «Last ned CSV» i wp-admin, som JSON. Brukes av Power Query i Excel med
 *              applikasjonspassord. Kun for brukere med edit_posts.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('rest_api_init', function () {
    register_rest_route('bimverdi/v1', '/pameldinger', [
        'methods'             => 'GET',
        'permission_callback' => function () {
            return current_user_can('edit_posts');
        },
        'args'                => [
            'arrangement' => [
                'type'              => 'integer',
                'required'          => false,
                'sanitize_callback' => 'absint',
            ],
        ],
        'callback'            => 'bimverdi_pamelding_rest_list',
    ]);
});

function bimverdi_pamelding_rest_list(WP_REST_Request $request) {
    $filter = (int) $request->get_param('arrangement');

    $args = [
        'post_type'      => 'pamelding',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'date',
        'order'          => 'ASC',
    ];

    if ($filter > 0) {
        $args['meta_query'] = [
            'relation' => 'OR',
            ['key' => 'arrangement', 'value' => $filter],
            ['key' => 'pamelding_arrangement', 'value' => $filter],
        ];
    }

    $status_map = [
        'bekreftet'   => 'Påmeldt',
        'aktiv'       => 'Påmeldt',
        'venteliste'  => 'Venteliste',
        'avmeldt'     => 'Avmeldt',
        'gjennomfort' => 'Gjennomført',
    ];

    $role_map = [
        'partner'          => 'Partner',
        'prosjektdeltaker' => 'Prosjektdeltaker',
        'deltaker'         => 'Deltaker',
        'tilleggskontakt'  => 'Tilleggskontakt',
        'medlem'           => 'Medlem',
        'administrator'    => 'Administrator',
    ];

    $rows = [];

    foreach (get_posts($args) as $reg) {
        $user_id = get_field('bruker', $reg->ID) ?: get_field('pamelding_bruker', $reg->ID);
        if (is_array($user_id)) {
            $user_id = $user_id['ID'] ?? 0;
        }
        $user = $user_id ? get_userdata($user_id) : null;

        $arr_id = get_field('arrangement', $reg->ID) ?: get_field('pamelding_arrangement', $reg->ID);
        if (is_array($arr_id)) {
            $arr_id = $arr_id['ID'] ?? 0;
        }

        $foretak = '';
        if ($user) {
            $company_id = get_user_meta($user->ID, 'bimverdi_company_id', true)
                ?: get_user_meta($user->ID, 'bim_verdi_company_id', true)
                ?: get_field('tilknyttet_foretak', 'user_' . $user->ID);
            if ($company_id && get_post($company_id)) {
                $foretak = get_the_title($company_id);
            }
        }

        $arr_dato = $arr_id ? (get_field('arrangement_dato', $arr_id) ?: '') : '';
        if ($arr_dato) {
            $arr_dato = date('d.m.Y', strtotime($arr_dato));
        }

        $raw_status = get_field('pamelding_status', $reg->ID) ?: 'ukjent';

        $rolle = '';
        if ($user) {
            foreach ($role_map as $role_key => $role_label) {
                if (in_array($role_key, $user->roles, true)) {
                    $rolle = $role_label;
                    break;
                }
            }
        }

        $navn = $user ? $user->display_name : '';
        if (!$navn) {
            $navn = preg_match('/–\s*(.+)$/u', $reg->post_title, $m) ? $m[1] : '';
        }

        $rows[] = [
            'ID'               => $reg->ID,
            'Navn'             => $navn,
            'E-post'           => $user ? $user->user_email : '',
            'Foretak'          => $foretak,
            'Rolle'            => $rolle,
            'Status'           => $status_map[$raw_status] ?? $raw_status,
            'Arrangement'      => $arr_id ? get_the_title($arr_id) : '',
            'Arrangement-dato' => $arr_dato,
            'Påmeldt'          => get_the_date('Y-m-d H:i', $reg->ID),
        ];
    }

    return rest_ensure_response($rows);
}
