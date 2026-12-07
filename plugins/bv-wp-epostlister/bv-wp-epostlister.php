<?php
/**
 * Plugin Name: BV WP e-postlister
 * Description: Lukket REST-endepunkt med e-postadresser per temagruppe (ACF-feltet «Interesse for temaene»). Brukes av synk-jobben som oppdaterer e-postlistene i Microsoft 365.
 * Version: 1.1.0
 * Author: BIM Verdi
 */

if (!defined('ABSPATH')) exit;

const BVT_FIELD   = 'field_user_topic_interests';
const BVT_OPT_KEY = 'bvt_api_key';

/* Lag hemmelig nøkkel ved aktivering */
register_activation_hook(__FILE__, function () {
    if (!get_option(BVT_OPT_KEY)) {
        add_option(BVT_OPT_KEY, wp_generate_password(48, false, false), '', 'no');
    }
});

/* Hent temaene (verdi => etikett) fra ACF-feltet */
function bvt_topics(): array {
    $topics = [];
    if (function_exists('acf_get_field')) {
        $f = acf_get_field(BVT_FIELD);
        if (!empty($f['choices'])) $topics = $f['choices'];
    }
    if (!$topics) {
        $topics = [
            'byggesaksbim' => 'ByggesaksBIM', 'prosjektbim' => 'ProsjektBIM',
            'eiendomsbim'  => 'EiendomsBIM',  'miljobim'    => 'MiljøBIM',
            'sirkbim'      => 'SirkBIM',      'bimtech'     => 'BIMtech',
        ];
    }
    return $topics;
}

/* Bygg listene: [tema => [[name, email], ...]] */
function bvt_build_lists(): array {
    $topics = bvt_topics();
    $lists  = array_fill_keys(array_keys($topics), []);

    $users = get_users(['fields' => ['ID', 'user_email', 'display_name'], 'number' => -1]);
    foreach ($users as $u) {
        $email = strtolower(trim($u->user_email));
        if (!is_email($email)) continue;

        $val = function_exists('get_field')
            ? get_field(BVT_FIELD, 'user_' . $u->ID, false)
            : null;
        if (empty($val)) continue;
        if (!is_array($val)) $val = [$val];

        foreach ($val as $t) {
            if (isset($lists[$t])) {
                $lists[$t][$email] = ['name' => $u->display_name ?: $email, 'email' => $email];
            }
        }
    }
    $out = [];
    foreach ($lists as $t => $members) {
        $out[] = ['key' => $t, 'label' => $topics[$t], 'members' => array_values($members)];
    }
    return $out;
}

/* Alle registrerte brukere med gyldig e-post */
function bvt_all_users(): array {
    $out = [];
    foreach (get_users(['fields' => ['user_email', 'display_name'], 'number' => -1]) as $u) {
        $email = strtolower(trim($u->user_email));
        if (is_email($email)) $out[$email] = ['name' => $u->display_name ?: $email, 'email' => $email];
    }
    return array_values($out);
}

/* REST: GET /wp-json/bimverdi/v1/temalister  (header: X-Temaliste-Key) */
add_action('rest_api_init', function () {
    register_rest_route('bimverdi/v1', '/temalister', [
        'methods'  => 'GET',
        'permission_callback' => function (WP_REST_Request $r) {
            $key = (string) get_option(BVT_OPT_KEY);
            $got = (string) $r->get_header('x_temaliste_key');
            return $key !== '' && hash_equals($key, $got);
        },
        'callback' => function () {
            $res = new WP_REST_Response(['generated' => current_time('c'), 'lists' => bvt_build_lists(), 'all_users' => bvt_all_users()]);
            $res->header('Cache-Control', 'no-store, private');
            return $res;
        },
    ]);
});

/* Adminside under Verktøy: viser nøkkel og antall per tema */
add_action('admin_menu', function () {
    add_management_page('E-postlister', 'E-postlister', 'manage_options', 'bv-wp-epostlister', 'bvt_admin_page');
});

function bvt_admin_page() {
    if (!current_user_can('manage_options')) return;
    if (isset($_POST['bvt_regen']) && check_admin_referer('bvt_regen')) {
        update_option(BVT_OPT_KEY, wp_generate_password(48, false, false));
        echo '<div class="notice notice-warning"><p>Ny nøkkel laget. Husk å oppdatere den i Azure Automation.</p></div>';
    }
    $key   = get_option(BVT_OPT_KEY);
    $lists = bvt_build_lists();
    echo '<div class="wrap"><h1>BV WP e-postlister <small>v1.1.0</small></h1>';
    echo '<p><strong>Endepunkt:</strong> <code>' . esc_html(rest_url('bimverdi/v1/temalister')) . '</code></p>';
    echo '<p><strong>Nøkkel (X-Temaliste-Key):</strong> <code>' . esc_html($key) . '</code></p>';
    echo '<table class="widefat striped" style="max-width:600px"><thead><tr><th>Tema</th><th>Adresse</th><th>Antall</th></tr></thead><tbody>';
    foreach ($lists as $l) {
        printf('<tr><td>%s</td><td>%s@bimverdi.no</td><td>%d</td></tr>',
            esc_html($l['label']), esc_html($l['key']), count($l['members']));
    }
    printf('<tr><td><strong>Alle registrerte</strong></td><td>reg-brukere@bimverdi.no</td><td>%d</td></tr>', count(bvt_all_users()));
    echo '</tbody></table>';
    echo '<form method="post" style="margin-top:1em">';
    wp_nonce_field('bvt_regen');
    echo '<button class="button" name="bvt_regen" value="1" onclick="return confirm(\'Lage ny nøkkel?\')">Lag ny nøkkel</button></form></div>';
}
