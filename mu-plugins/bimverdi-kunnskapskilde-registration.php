<?php
/**
 * BIM Verdi - Kunnskapskilde Registration Handler
 *
 * Handles plain HTML form submission for creating/editing kunnskapskilder.
 * Replaces Gravity Forms Forms #19-23 + class-kunnskapskilde-form-handler.php.
 *
 * Pattern: POST-Redirect-GET (PRG)
 * - Create success: /min-side/kunnskapskilder/?registered=1
 * - Edit success:   /min-side/kunnskapskilder/?updated=1
 * - Error:          referrer URL with ?bv_error=<code>
 *
 * @package BIMVerdi
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Kilde-kategori (tidligere «Kildetype»). Trello #358 (Bård, 06.10.2026):
 * avkrysningsbokser med maks to valg. Feltet «Kategori» (taksonomien
 * kunnskapskildekategori) er slått sammen inn i dette feltet og vises ikke lenger.
 * Feltnøkkelen i databasen er fortsatt `kildetype` så lenker og ACF-oppsett holder.
 */
function bimverdi_kildekategori_valg() {
    return [
        'standard'          => 'Standard (ISO, NS, etc.)',
        'veiledning'        => 'Veiledning/metodikk',
        'forskrift_norsk'   => 'Forskrift (norsk lov)',
        'forordning_eu'     => 'Forordning (EU/EØS)',
        'mal'               => 'Mal/Template',
        'forskningsrapport' => 'Forskningsrapport',
        'casestudie'        => 'Casestudie',
        'opplaering'        => 'Opplæringsmateriell',
        'dokumentasjon'     => 'Verktøydokumentasjon',
        'nettressurs'       => 'Nettressurs/Database',
        'annet'             => 'Annet (tjeneste, webside etc.)',
    ];
}

/** Maks antall valg per kilde. */
function bimverdi_kildekategori_maks() {
    return 2;
}

/**
 * Kilde-kategoriene til en kilde som liste med slugs (rekkefølge bevart).
 * Tåler både gammel lagring (én streng) og ny (liste), samt det gamle
 * verdien «veileder» som er skrevet «veiledning» i dag.
 */
function bimverdi_get_kildekategorier($post_id = null) {
    $post_id = $post_id ?: get_the_ID();
    $raa = function_exists('get_field') ? get_field('kildetype', $post_id, false) : get_post_meta($post_id, 'kildetype', true);
    return bimverdi_normaliser_kildekategorier($raa);
}

function bimverdi_normaliser_kildekategorier($raa) {
    if (is_string($raa)) {
        $maybe = maybe_unserialize($raa);
        $raa   = is_array($maybe) ? $maybe : ($raa === '' ? [] : [$raa]);
    }
    if (!is_array($raa)) {
        return [];
    }
    $gyldige = bimverdi_kildekategori_valg();
    $ut      = [];
    foreach ($raa as $v) {
        $v = is_string($v) ? sanitize_key($v) : '';
        if ($v === 'veileder') {
            $v = 'veiledning';
        }
        if ($v !== '' && isset($gyldige[$v]) && !in_array($v, $ut, true)) {
            $ut[] = $v;
        }
    }
    return $ut;
}

/** Visningsnavn for én kilde-kategori. */
function bimverdi_kildekategori_label($slug) {
    $valg = bimverdi_kildekategori_valg();
    return $valg[$slug] ?? (string) $slug;
}

/** Visningsnavn for alle en kildes kategorier, kommaseparert. */
function bimverdi_kildekategorier_tekst($post_id = null, $skille = ', ') {
    return implode($skille, array_map('bimverdi_kildekategori_label', bimverdi_get_kildekategorier($post_id)));
}

/**
 * meta_query-del som finner kilder med minst én av disse kilde-kategoriene,
 * uavhengig av om feltet er lagret som streng (gammelt) eller liste (nytt).
 */
function bimverdi_kildekategori_meta_query($slugs) {
    $q = ['relation' => 'OR'];
    foreach ((array) $slugs as $slug) {
        $slug = sanitize_key($slug);
        $q[]  = ['key' => 'kildetype', 'value' => $slug, 'compare' => '='];
        $q[]  = ['key' => 'kildetype', 'value' => '"' . $slug . '"', 'compare' => 'LIKE'];
    }
    return $q;
}

/**
 * Tidligere «Kategori» (taksonomien kunnskapskildekategori) → kilde-kategori.
 * Brukes av overføringen og av gamle filterlenker (?kategori=standard).
 */
function bimverdi_kategori_slug_til_kildekategori($term_slug) {
    $map = [
        'standard'            => 'standard',
        'veileder'            => 'veiledning',
        'mal-template'        => 'mal',
        'forskning'           => 'forskningsrapport',
        'forskningsrapport'   => 'forskningsrapport',
        'casestudie'          => 'casestudie',
        'opplaering'          => 'opplaering',
        'verktoydokumentasjon' => 'dokumentasjon',
        'annet'               => 'annet',
    ];
    return $map[$term_slug] ?? '';
}

/**
 * wp-admin: maks to valg og minst ett (ACF-feltet er avkrysning).
 */
add_filter('acf/validate_value/key=field_kunnskapskilde_kildetype', function ($valid, $value) {
    if ($valid !== true) {
        return $valid;
    }
    $valgt = bimverdi_normaliser_kildekategorier($value);
    if (count($valgt) > bimverdi_kildekategori_maks()) {
        return 'Velg inntil ' . bimverdi_kildekategori_maks() . ' kilde-kategorier.';
    }
    return $valid;
}, 10, 2);

/**
 * Bruksrettigheter (lisens) for kunnskapskilder. Bård 05.11.2026.
 * Sier hva vi har lov til å gjøre med innholdet. Holdes adskilt fra «Tilgang»,
 * som bare sier hva tilgangen koster.
 */
function bimverdi_bruksrettigheter_valg() {
    return [
        'fritt_ikke_vernet'   => 'Fritt – ikke vernet (lover, forskrifter, vedtak)',
        'aapen_fri'           => 'Åpen lisens – fri bruk (CC0, CC BY, NLOD)',
        'aapen_del_likt'      => 'Åpen lisens – del på samme vilkår (CC BY-SA, ODbL)',
        'aapen_ikke_kommers'  => 'Åpen lisens – ikke kommersiell (CC BY-NC)',
        'aapen_ingen_bearb'   => 'Åpen lisens – ingen bearbeiding (CC BY-ND)',
        'vernet_fritt_tilgj'  => 'Vernet – fritt tilgjengelig, ingen lisens oppgitt',
        'vernet_egne_vilkaar' => 'Vernet – egne bruksvilkår/avtale',
        'lisensiert'          => 'Lisensiert/kommersiell (betalt lisens)',
        'ukjent'              => 'Ukjent / ikke kartlagt',
    ];
}

/**
 * Maskinell bruk: scraping, tekst- og datautvinning (TDM) og AI-bruk.
 */
function bimverdi_maskinell_bruk_valg() {
    return [
        'tillatt'         => 'Uttrykkelig tillatt',
        'ikke_reservert'  => 'Ikke reservert (ingen opt-out funnet)',
        'reservert'       => 'Reservert maskinlesbart (robots.txt, TDMRep, noai)',
        'forbudt_vilkaar' => 'Forbudt i bruksvilkår',
        'ukjent'          => 'Ukjent / ikke kartlagt',
    ];
}

/**
 * Kilde-partner (Bård 03.12.2026): foretaket som har samlet eller kuratert kilden,
 * og lenke til partnerens samling. ACF-felt i plugins/bim-verdi-core/acf-json/group_kildepartner.json:
 * kilde_partner (field_kildepartner_foretak) og kildepartner_url (field_kildepartner_url).
 */

/**
 * Publiserte foretak som kan velges som kilde-partner: [ID => visningsnavn].
 * Like navn får « (#ID)» bak, så hvert valg i søkelisten er unikt.
 *
 * @param int $behold_id Foretak som skal være med selv om det ikke er publisert (gjeldende valg).
 */
function bimverdi_kildepartner_foretak_valg($behold_id = 0) {
    static $publiserte = null;
    if ($publiserte === null) {
        $publiserte = get_posts([
            'post_type'      => 'foretak',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'orderby'        => 'title',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        ]);
    }
    $ids = $publiserte;
    $behold_id = absint($behold_id);
    if ($behold_id && !in_array($behold_id, $ids, true) && get_post_type($behold_id) === 'foretak') {
        $ids[] = $behold_id;
    }

    $navn = [];
    foreach ($ids as $id) {
        $navn[$id] = trim(wp_strip_all_tags(get_the_title($id)));
    }
    $antall = array_count_values(array_map('mb_strtolower', $navn));
    $valg = [];
    foreach ($navn as $id => $tittel) {
        $valg[$id] = ($antall[mb_strtolower($tittel)] ?? 0) > 1 ? $tittel . ' (#' . $id . ')' : $tittel;
    }
    return $valg;
}

/**
 * Finn foretaket brukeren valgte som kilde-partner.
 * Skjemaet sender både skjult ID (satt av søkelisten) og navnet i søkefeltet.
 * Navnet avgjør: tomt felt betyr ingen partner. Uten JavaScript slås navnet opp i listen.
 *
 * @return int|false Foretaks-ID, 0 for ingen partner, false hvis navnet ikke finnes.
 */
function bimverdi_kildepartner_finn($id, $navn, $behold_id = 0) {
    $navn = trim((string) $navn);
    if ($navn === '') {
        return 0;
    }
    $valg = bimverdi_kildepartner_foretak_valg($behold_id);
    $id   = absint($id);
    if ($id && isset($valg[$id]) && mb_strtolower($valg[$id]) === mb_strtolower($navn)) {
        return $id;
    }
    foreach ($valg as $valg_id => $etikett) {
        if (mb_strtolower($etikett) === mb_strtolower($navn)) {
            return (int) $valg_id;
        }
    }
    return false;
}

/**
 * Kilde-partner for visning: ['id', 'navn', 'lenke' (tom hvis foretaket ikke er publisert), 'url'].
 * Returnerer null når verken partner eller URL er satt.
 */
function bimverdi_get_kildepartner($post_id = null) {
    $post_id = $post_id ?: get_the_ID();
    $id  = absint(get_post_meta($post_id, 'kilde_partner', true));
    $url = (string) get_post_meta($post_id, 'kildepartner_url', true);
    if ($id && get_post_type($id) !== 'foretak') {
        $id = 0;
    }
    if (!$id && $url === '') {
        return null;
    }
    return [
        'id'    => $id,
        'navn'  => $id ? get_the_title($id) : '',
        'lenke' => ($id && get_post_status($id) === 'publish') ? get_permalink($id) : '',
        'url'   => $url,
    ];
}

/**
 * Gyldig kildepartner-URL: tom, eller http(s)-adresse. Returnerer renset URL, eller false ved ugyldig verdi.
 */
function bimverdi_kildepartner_rens_url($raa) {
    $raa = trim((string) $raa);
    if ($raa === '') {
        return '';
    }
    $url = esc_url_raw($raa, ['http', 'https']);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !in_array(wp_parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
        return false;
    }
    return $url;
}

/**
 * Handle kunnskapskilde registration/edit form submission
 *
 * Prioritet 20: taksonomien «temagruppe» og posttypen registreres av bim-verdi-core
 * på init 10. Mu-plugins lastes før vanlige plugins, så med prioritet 10 kjørte
 * denne før registreringen, og wp_set_object_terms feilet stille (invalid_taxonomy).
 */
add_action('init', function () {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $is_create = isset($_POST['bimverdi_register_kunnskapskilde']);
    $is_edit = isset($_POST['bimverdi_edit_kunnskapskilde']);

    if (!$is_create && !$is_edit) {
        return;
    }

    // Must be logged in
    if (!is_user_logged_in()) {
        wp_redirect(home_url('/logg-inn/'));
        exit;
    }

    $user_id = get_current_user_id();
    $kunnskapskilde_id = intval($_POST['kunnskapskilde_id'] ?? 0);
    $redirect_error = $is_edit
        ? home_url('/min-side/kunnskapskilder/rediger/?kunnskapskilde_id=' . $kunnskapskilde_id)
        : home_url('/min-side/kunnskapskilder/registrer/');

    // Krav 20 / R20.21 (invariant 1): Kunnskapskilde-registrering krever foretak.
    // Gratisbrukere (med Gratisforetak) er OK. Legacy-kontakter uten foretak blokkeres.
    // Admin bypasses.
    if (
        !user_can($user_id, 'manage_options')
        && function_exists('bimverdi_user_has_company')
        && !bimverdi_user_has_company($user_id)
    ) {
        if (function_exists('bimverdi_remember_pending_oppgave')) {
            bimverdi_remember_pending_oppgave([
                'url'   => $is_edit
                    ? home_url('/min-side/kunnskapskilder/rediger/?kunnskapskilde_id=' . $kunnskapskilde_id)
                    : home_url('/min-side/kunnskapskilder/registrer/'),
                'label' => 'kunnskapskilde-registrering',
                'context' => ['type' => 'kunnskapskilde'],
            ]);
        }
        wp_redirect(home_url('/min-side/?retry=1'));
        exit;
    }

    // Verify nonce
    $nonce_action = $is_edit ? 'bimverdi_edit_kunnskapskilde' : 'bimverdi_register_kunnskapskilde';
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', $nonce_action)) {
        wp_redirect(add_query_arg('bv_error', 'nonce', $redirect_error));
        exit;
    }

    // Honeypot
    if (!empty($_POST['bv_website_url'] ?? '')) {
        wp_redirect(home_url('/min-side/kunnskapskilder/' . ($is_edit ? '?updated=1' : '?registered=1')));
        exit;
    }

    // Rate limiting (bypass for administrators så testing ikke blokkeres)
    $rate_key = 'bv_kilde_reg_' . $user_id;
    if (!current_user_can('manage_options')) {
        $attempts = (int) get_transient($rate_key);
        if ($attempts >= 5) {
            wp_redirect(add_query_arg('bv_error', 'rate_limit', $redirect_error));
            exit;
        }
        set_transient($rate_key, $attempts + 1, HOUR_IN_SECONDS);
    }

    // Get company (optional for kunnskapskilder)
    $company_id = get_user_meta($user_id, 'bimverdi_company_id', true)
               ?: get_user_meta($user_id, 'bim_verdi_company_id', true);

    // --- Sanitize inputs ---
    $navn                   = sanitize_text_field($_POST['kunnskapskilde_navn'] ?? '');
    $kort_beskrivelse       = sanitize_textarea_field($_POST['kort_beskrivelse'] ?? '');
    $detaljert_beskrivelse  = wp_kses_post($_POST['detaljert_beskrivelse'] ?? '');
    $ekstern_lenke          = esc_url_raw($_POST['ekstern_lenke'] ?? '');
    $utgiver                = sanitize_text_field($_POST['utgiver'] ?? '');
    $spraak                 = sanitize_text_field($_POST['spraak'] ?? '');
    $versjon                = sanitize_text_field($_POST['versjon'] ?? '');
    $utgivelsesaar          = sanitize_text_field($_POST['utgivelsesaar'] ?? '');
    $tilgang                = sanitize_text_field($_POST['tilgang'] ?? '');
    $kildetype              = bimverdi_normaliser_kildekategorier(array_map('sanitize_text_field', (array) ($_POST['kildetype'] ?? [])));
    $geografisk_gyldighet   = sanitize_text_field($_POST['geografisk_gyldighet'] ?? '');
    $dataformat             = sanitize_text_field($_POST['dataformat'] ?? '');
    $ant_lovpalagte         = sanitize_text_field($_POST['ant_lovpalagte_standarder'] ?? '');
    $lovpalagte             = sanitize_text_field($_POST['lovpalagte_standarder'] ?? '');
    $ant_anbefalte          = sanitize_text_field($_POST['ant_anbefalte_standarder'] ?? '');
    $anbefalte              = sanitize_text_field($_POST['anbefalte_standarder'] ?? '');
    $temagrupper            = array_map('sanitize_text_field', (array) ($_POST['temagrupper'] ?? []));
    $bruksrettigheter       = sanitize_text_field($_POST['bruksrettigheter'] ?? '');
    $maskinell_bruk         = sanitize_text_field($_POST['maskinell_bruk'] ?? '');
    $vilkaar_lenke          = esc_url_raw($_POST['vilkaar_lenke'] ?? '');
    $utgiver_kontaktperson  = sanitize_text_field($_POST['utgiver_kontaktperson'] ?? '');
    $utgiver_epost          = sanitize_email($_POST['utgiver_epost'] ?? '');

    if ($bruksrettigheter && !array_key_exists($bruksrettigheter, bimverdi_bruksrettigheter_valg())) {
        $bruksrettigheter = '';
    }
    if ($maskinell_bruk && !array_key_exists($maskinell_bruk, bimverdi_maskinell_bruk_valg())) {
        $maskinell_bruk = '';
    }

    // --- Validate required fields ---
    if (empty($navn)) {
        wp_redirect(add_query_arg('bv_error', 'missing_name', $redirect_error));
        exit;
    }

    if (empty($ekstern_lenke)) {
        wp_redirect(add_query_arg('bv_error', 'missing_url', $redirect_error));
        exit;
    }

    if (empty($kildetype)) {
        wp_redirect(add_query_arg('bv_error', 'missing_kildetype', $redirect_error));
        exit;
    }

    if (count($kildetype) > bimverdi_kildekategori_maks()) {
        wp_redirect(add_query_arg('bv_error', 'too_many_kildetype', $redirect_error));
        exit;
    }

    // Kilde-partner og kildepartner-URL (valgfrie). Bare når feltene finnes i skjemaet.
    $har_kildepartner_felt = isset($_POST['kilde_partner_navn']) || isset($_POST['kildepartner_url']);
    $kilde_partner_id = 0;
    $kildepartner_url = '';
    if ($har_kildepartner_felt) {
        $gjeldende_partner = $is_edit ? absint(get_post_meta($kunnskapskilde_id, 'kilde_partner', true)) : 0;
        $kilde_partner_id = bimverdi_kildepartner_finn(
            $_POST['kilde_partner'] ?? 0,
            sanitize_text_field(wp_unslash($_POST['kilde_partner_navn'] ?? '')),
            $gjeldende_partner
        );
        if ($kilde_partner_id === false) {
            wp_redirect(add_query_arg('bv_error', 'kildepartner_ukjent', $redirect_error));
            exit;
        }
        $kildepartner_url = bimverdi_kildepartner_rens_url(wp_unslash($_POST['kildepartner_url'] ?? ''));
        if ($kildepartner_url === false) {
            wp_redirect(add_query_arg('bv_error', 'kildepartner_url', $redirect_error));
            exit;
        }
    }

    $allowed_spraak = ['norsk', 'engelsk', 'svensk', 'dansk', 'flerspraklig', 'annet'];
    if ($spraak && !in_array($spraak, $allowed_spraak)) {
        $spraak = '';
    }

    $allowed_geo = function_exists('bimverdi_geo_gyldighet_valg')
        ? array_keys(bimverdi_geo_gyldighet_valg())
        : ['nasjonalt', 'nordisk', 'europeisk', 'internasjonalt', 'annet'];
    if ($geografisk_gyldighet && !in_array($geografisk_gyldighet, $allowed_geo, true)) {
        $geografisk_gyldighet = '';
    }

    // Regionalt nivå: fylker (påkrevd) og kommuner (valgfritt), lagret som nummer.
    // Se mu-plugins/bimverdi-kunnskapskilde-geografi.php for reglene.
    $geo_valg = ['fylker' => [], 'kommuner' => []];
    if ($geografisk_gyldighet === 'regionalt') {
        $geo_valg = bimverdi_geo_normaliser(
            array_map('sanitize_text_field', (array) ($_POST['geografisk_fylker'] ?? [])),
            array_map('sanitize_text_field', (array) ($_POST['geografisk_kommuner'] ?? []))
        );
        if (empty($geo_valg['fylker'])) {
            wp_redirect(add_query_arg('bv_error', 'missing_fylke', $redirect_error));
            exit;
        }
    }

    $allowed_dataformat = ['pdf', 'web_aapent', 'web_lukket', 'api', 'ifc', 'database', 'annet'];
    if ($dataformat && !in_array($dataformat, $allowed_dataformat)) {
        $dataformat = '';
    }

    $allowed_tilgang = ['gratis', 'betalt', 'abonnement', 'ukjent'];
    if ($tilgang && !in_array($tilgang, $allowed_tilgang)) {
        $tilgang = '';
    }

    // --- URL uniqueness validation ---
    $url_check_args = [
        'post_type'   => 'kunnskapskilde',
        'post_status' => ['publish', 'draft', 'pending'],
        'meta_query'  => [
            'relation' => 'OR',
            ['key' => 'ekstern_lenke', 'value' => $ekstern_lenke, 'compare' => '='],
            ['key' => 'ekstern_lenke', 'value' => trailingslashit($ekstern_lenke), 'compare' => '='],
            ['key' => 'ekstern_lenke', 'value' => untrailingslashit($ekstern_lenke), 'compare' => '='],
        ],
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ];

    // Exclude current post when editing
    if ($is_edit && $kunnskapskilde_id) {
        $url_check_args['post__not_in'] = [$kunnskapskilde_id];
    }

    $existing_url = get_posts($url_check_args);
    if (!empty($existing_url)) {
        wp_redirect(add_query_arg('bv_error', 'url_duplicate', $redirect_error));
        exit;
    }

    // --- EDIT MODE ---
    if ($is_edit) {
        $existing = get_post($kunnskapskilde_id);

        if (!$existing || $existing->post_type !== 'kunnskapskilde') {
            wp_redirect(add_query_arg('bv_error', 'not_found', $redirect_error));
            exit;
        }

        // Check permission
        $registrert_av = get_field('registrert_av', $kunnskapskilde_id);
        $kilde_company = get_field('tilknyttet_bedrift', $kunnskapskilde_id);
        $can_edit = ($existing->post_author == $user_id)
                 || ($registrert_av && $registrert_av == $user_id)
                 || ($company_id && $kilde_company && $kilde_company == $company_id)
                 || current_user_can('manage_options');

        if (!$can_edit) {
            wp_redirect(add_query_arg('bv_error', 'permission', $redirect_error));
            exit;
        }

        wp_update_post([
            'ID'          => $kunnskapskilde_id,
            'post_title'  => $navn,
            'post_status' => $existing->post_status,
        ]);

        $post_id = $kunnskapskilde_id;
    }
    // --- CREATE MODE ---
    else {
        if (!isset($_POST['samtykke']) || empty($_POST['samtykke'])) {
            wp_redirect(add_query_arg('bv_error', 'missing_consent', $redirect_error));
            exit;
        }

        $post_id = wp_insert_post([
            'post_type'   => 'kunnskapskilde',
            'post_title'  => $navn,
            'post_content' => '',
            'post_status' => 'publish', // Auto-publish
            'post_author' => $user_id,
        ], true);

        if (is_wp_error($post_id)) {
            error_log('BIMVerdi kunnskapskilde creation error: ' . $post_id->get_error_message());
            wp_redirect(add_query_arg('bv_error', 'system', $redirect_error));
            exit;
        }
    }

    // --- Save ACF fields ---
    if (function_exists('update_field')) {
        update_field('kunnskapskilde_navn', $navn, $post_id);
        update_field('kort_beskrivelse', $kort_beskrivelse, $post_id);
        update_field('detaljert_beskrivelse', $detaljert_beskrivelse, $post_id);
        update_field('ekstern_lenke', $ekstern_lenke, $post_id);
        update_field('utgiver', $utgiver, $post_id);
        // Utgivers kontaktinfo (Bård 06.11.2026). Bare når feltene finnes i skjemaet.
        if (isset($_POST['utgiver_kontaktperson'])) update_field('utgiver_kontaktperson', $utgiver_kontaktperson, $post_id);
        if (isset($_POST['utgiver_epost'])) update_field('utgiver_epost', $utgiver_epost, $post_id);
        // Kilde-partner (Bård 03.12.2026). Lagres mot feltnøklene. Tomt felt fjerner verdien ved redigering.
        if ($har_kildepartner_felt && ($is_edit || $kilde_partner_id || $kildepartner_url !== '')) {
            update_field('field_kildepartner_foretak', $kilde_partner_id ?: '', $post_id);
            update_field('field_kildepartner_url', $kildepartner_url, $post_id);
        }
        if ($spraak) update_field('spraak', $spraak, $post_id);
        update_field('versjon', $versjon, $post_id);
        if ($utgivelsesaar) update_field('utgivelsesaar', $utgivelsesaar, $post_id);
        if ($tilgang) update_field('tilgang', $tilgang, $post_id);
        update_field('kildetype', $kildetype, $post_id);
        if ($geografisk_gyldighet) {
            update_field('geografisk_gyldighet', $geografisk_gyldighet, $post_id);
            // Tømmes når nivået ikke er «regionalt», så gamle valg ikke henger igjen.
            update_field('geografisk_fylker', $geo_valg['fylker'], $post_id);
            update_field('geografisk_kommuner', $geo_valg['kommuner'], $post_id);
        }
        if ($dataformat) update_field('dataformat', $dataformat, $post_id);
        update_field('ant_lovpalagte_standarder', $ant_lovpalagte, $post_id);
        update_field('lovpalagte_standarder', $lovpalagte, $post_id);
        update_field('ant_anbefalte_standarder', $ant_anbefalte, $post_id);
        update_field('anbefalte_standarder', $anbefalte, $post_id);
        update_field('registrert_av', $user_id, $post_id);

        // Bruksrettigheter: oppdater kontrolldato bare når noe faktisk endres.
        $rettigheter_endret = false;
        foreach (['bruksrettigheter' => $bruksrettigheter, 'maskinell_bruk' => $maskinell_bruk, 'vilkaar_lenke' => $vilkaar_lenke] as $felt => $ny) {
            $gammel = (string) get_post_meta($post_id, $felt, true);
            if ($ny !== $gammel) {
                update_field($felt, $ny, $post_id);
                $rettigheter_endret = true;
            }
        }
        if ($rettigheter_endret && ($bruksrettigheter || $maskinell_bruk)) {
            update_field('rettigheter_kontrollert', current_time('Ymd'), $post_id);
        }

        if ($company_id) {
            update_field('tilknyttet_bedrift', intval($company_id), $post_id);
        }
    }

    // --- Save taxonomies ---
    // Bare eksisterende temagrupper (slug), så skjemaet ikke kan opprette nye termer.
    // Ved redigering tømmes temagruppene når alle er krysset bort.
    $temagrupper = array_values(array_filter($temagrupper, function ($slug) {
        return $slug !== '' && term_exists($slug, 'temagruppe');
    }));
    if (!empty($temagrupper) || $is_edit) {
        $tg_resultat = wp_set_object_terms($post_id, $temagrupper, 'temagruppe');
        if (is_wp_error($tg_resultat)) {
            error_log('BIMVerdi kunnskapskilde temagruppe error (' . $post_id . '): ' . $tg_resultat->get_error_message());
        }
    }

    // Clear rate limit
    delete_transient($rate_key);

    $action = $is_edit ? 'updated' : 'registered';
    error_log("BIMVerdi: Kunnskapskilde {$action}: {$post_id} ({$navn}) by user {$user_id}");

    // Send admin-kopi til post@bimverdi.no — kun ved NY registrering, ikke edits
    // (Bårds krav 2026-04-28; ingen aksept-checkbox/bruker-bekreftelse for innholds-bidrag)
    if (!$is_edit && function_exists('bimverdi_send_admin_notification_email')) {
        $current_user = wp_get_current_user();
        $admin_url = admin_url('post.php?post=' . $post_id . '&action=edit');
        $public_url = get_permalink($post_id);
        $admin_subject = sprintf('Ny kunnskapskilde registrert: %s', $navn);
        $admin_body = sprintf(
            '<p>En ny kunnskapskilde er registrert i BIM Verdi:</p>
            <table style="border-collapse:collapse;font-size:14px;">
                <tr><td style="padding:4px 12px 4px 0;color:#666;">Navn</td><td><strong>%s</strong></td></tr>
                <tr><td style="padding:4px 12px 4px 0;color:#666;">Utgiver</td><td>%s</td></tr>
                <tr><td style="padding:4px 12px 4px 0;color:#666;">Ekstern lenke</td><td>%s</td></tr>
                <tr><td style="padding:4px 12px 4px 0;color:#666;">Kort beskrivelse</td><td>%s</td></tr>
                <tr><td style="padding:4px 12px 4px 0;color:#666;">Registrert av</td><td>%s &lt;%s&gt;</td></tr>
                <tr><td style="padding:4px 12px 4px 0;color:#666;">Tidspunkt</td><td>%s</td></tr>
            </table>
            <p style="margin-top:24px;">
                <a href="%s" style="background:#FF8B5E;color:#fff;padding:10px 16px;text-decoration:none;border-radius:6px;display:inline-block;margin-right:8px;">
                    Åpne i wp-admin
                </a>
                <a href="%s" style="background:#1A1A1A;color:#fff;padding:10px 16px;text-decoration:none;border-radius:6px;display:inline-block;">
                    Vis offentlig
                </a>
            </p>%s',
            esc_html($navn),
            esc_html($utgiver ?: '(ikke oppgitt)'),
            $ekstern_lenke ? '<a href="' . esc_url($ekstern_lenke) . '">' . esc_html($ekstern_lenke) . '</a>' : '(ikke oppgitt)',
            esc_html($kort_beskrivelse ?: '(ikke oppgitt)'),
            esc_html($current_user->display_name),
            esc_html($current_user->user_email),
            esc_html(date_i18n('j. F Y \k\l. H:i')),
            esc_url($admin_url),
            esc_url($public_url),
            bimverdi_render_terms_footer_html()
        );
        bimverdi_send_admin_notification_email($admin_subject, $admin_body);
    }

    $param = $is_edit ? 'updated' : 'registered';
    wp_redirect(add_query_arg($param, '1', home_url('/min-side/kunnskapskilder/')));
    exit;
}, 20);
