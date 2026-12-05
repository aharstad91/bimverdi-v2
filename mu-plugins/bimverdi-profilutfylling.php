<?php
/**
 * BIM Verdi – Profilutfylling (krav 32-v1)
 *
 * Anbefalte felt som står tomme i bruker- og foretaksprofilen får gul
 * markering, ikon og forklaringstekst. Gjelder Min side og wp-admin.
 *
 * Alt bor her, ett sted:
 *  - Konfigurasjonen (filter `bv_profil_anbefalte_felt`).
 *  - Tom-sjekken (`bv_profil_er_tom()`), brukt av frontend, wp-admin,
 *    telleren og kolonnen «Profil komplett (%)».
 *  - Hvem som ser markeringen (`bv_profil_vis_markering()`).
 *
 * Det som IKKE er her, med vilje:
 *  - Ingen måling/GA4. Eventuell måling går via GTM (krav 32, edge case).
 *  - Ingen e-postpåminnelser (regel 11).
 *  - Ingen «ikke aktuelt»-valg (regel 10).
 *
 * Avklart med Bård 30.11.2026:
 *  - Markeringen på foretaksprofilen vises for den som kan redigere den i dag:
 *    Hovedkontakt og administrator. Utvides redigeringstilgangen senere, skjer
 *    det i filteret `bv_profil_kan_redigere_foretak`.
 *  - «Presentasjon» = WP-feltet `description` (Biografi). «Nettside» =
 *    `hjemmeside` med `nettside` som reserve. «Temagrupper» = taksonomien
 *    `temagruppe` på foretaket.
 *
 * Krav 32-v2 (Bård 03.12.2026): alle felt som bør velges eller fylles ut, skal
 * markeres. Lagt til: valg av foretak, telefon og interesse for temaer (bruker),
 * kort beskrivelse, telefon, e-post, rolle/bransje og kundetyper (foretak).
 *
 * @package BIMVerdi
 */

if (!defined('ABSPATH')) {
    exit;
}

const BV_PROFIL_META = 'bv_profil_komplett';

// =============================================================================
// 1. KONFIGURASJON
// =============================================================================

/**
 * Listen over anbefalte felt per profiltype.
 *
 * Felter per oppføring:
 *  - label           Navn i teller og wp-admin.
 *  - tekst           Forklaringen som vises når feltet er tomt.
 *  - kilde           acf | wp_user | taxonomy
 *  - navn            ACF-feltnavn, WP-brukerfelt eller taksonomi.
 *  - acf_key         ACF field key (brukes av acf/field_wrapper_attributes).
 *  - verdi           tekst | bilde | termer
 *  - reserve         Andre meta-nøkler som også teller som utfylt.
 *  - reserve_bilde   true = fremhevet bilde teller også (logo).
 *  - deltaker_pluss  true = markeres ikke for Gratisbrukere / Gratisforetak.
 *  - meta_nokler     Meta-nøkler som gjør at prosenten må regnes på nytt.
 *
 * @return array{bruker: array, foretak: array}
 */
function bv_profil_anbefalte_felt() {
    $felt = [
        'bruker' => [
            // Krav 32-v2: valg av foretak. Administrator er unntatt foretakskoblingen.
            'foretak' => [
                'label'        => 'Foretak',
                'tekst'        => 'Mangler – koble deg til arbeidsgiveren din. Det trengs for å melde deg på og registrere noe i portalen.',
                'kilde'        => 'kobling',
                'navn'         => 'foretak',
                'verdi'        => 'kobling',
                'statisk'      => true,
                'ikke_admin'   => true,
                'meta_nokler'  => [],
            ],
            'profile_image' => [
                'label'       => 'Profilbilde',
                'tekst'       => 'Mangler – et bilde gjør det lettere for andre deltakere å kjenne deg igjen.',
                'kilde'       => 'acf',
                'navn'        => 'profile_image',
                'acf_key'     => 'field_user_profile_image',
                'verdi'       => 'bilde',
                'meta_nokler' => ['profile_image'],
            ],
            'job_title' => [
                'label'       => 'Stilling',
                'tekst'       => 'Mangler – stillingen forteller andre hva du jobber med.',
                'kilde'       => 'acf',
                'navn'        => 'job_title',
                'acf_key'     => 'field_user_job_title',
                'verdi'       => 'tekst',
                'meta_nokler' => ['job_title'],
            ],
            'phone' => [
                'label'       => 'Telefon',
                'tekst'       => 'Mangler – gjør det lettere for BIM Verdi og andre deltakere å nå deg.',
                'kilde'       => 'acf',
                'navn'        => 'phone',
                'acf_key'     => 'field_user_phone',
                'verdi'       => 'tekst',
                'meta_nokler' => ['phone'],
            ],
            'linkedin_url' => [
                'label'       => 'LinkedIn',
                'tekst'       => 'Mangler – gjør det enkelt for andre å ta kontakt med deg.',
                'kilde'       => 'acf',
                'navn'        => 'linkedin_url',
                'acf_key'     => 'field_user_linkedin',
                'verdi'       => 'tekst',
                'meta_nokler' => ['linkedin_url'],
            ],
            'description' => [
                'label'       => 'Biografi',
                'tekst'       => 'Mangler – skriv noen setninger om deg og rollen din.',
                'kilde'       => 'wp_user',
                'navn'        => 'description',
                'verdi'       => 'tekst',
                'meta_nokler' => ['description'],
            ],
            'topic_interests' => [
                'label'       => 'Interesse for temaer',
                'tekst'       => 'Mangler – velg minst ett tema du er interessert i.',
                'kilde'       => 'acf',
                'navn'        => 'topic_interests',
                'acf_key'     => 'field_user_topic_interests',
                'verdi'       => 'tekst',
                'meta_nokler' => ['topic_interests'],
            ],
        ],
        'foretak' => [
            'logo' => [
                'label'         => 'Logo',
                'tekst'         => 'Mangler – logoen vises på foretakssiden deres.',
                'kilde'         => 'acf',
                'navn'          => 'logo',
                'acf_key'       => 'field_foretak_logo',
                'verdi'         => 'bilde',
                'reserve_bilde' => true,
                'meta_nokler'   => ['logo', '_thumbnail_id'],
            ],
            'kort_beskrivelse' => [
                'label'       => 'Kort beskrivelse',
                'tekst'       => 'Mangler – den korte beskrivelsen vises i lister og kort over foretak.',
                'kilde'       => 'acf',
                'navn'        => 'kort_beskrivelse',
                'acf_key'     => 'field_foretak_kort_beskrivelse',
                'verdi'       => 'tekst',
                'meta_nokler' => ['kort_beskrivelse'],
            ],
            'beskrivelse' => [
                'label'       => 'Beskrivelse',
                'tekst'       => 'Mangler – beskrivelsen vises på foretakssiden deres.',
                'kilde'       => 'acf',
                'navn'        => 'beskrivelse',
                'acf_key'     => 'field_foretak_beskrivelse',
                'verdi'       => 'tekst',
                'meta_nokler' => ['beskrivelse'],
            ],
            'hjemmeside' => [
                'label'       => 'Nettside',
                'tekst'       => 'Mangler – lenken vises på foretakssiden deres.',
                'kilde'       => 'acf',
                'navn'        => 'hjemmeside',
                'acf_key'     => 'field_foretak_hjemmeside',
                'verdi'       => 'tekst',
                'reserve'     => ['nettside'],
                'meta_nokler' => ['hjemmeside', 'nettside'],
            ],
            'telefon' => [
                'label'       => 'Telefon',
                'tekst'       => 'Mangler – telefonnummeret vises for innloggede på foretakssiden deres.',
                'kilde'       => 'acf',
                'navn'        => 'telefon',
                'acf_key'     => 'field_foretak_telefon',
                'verdi'       => 'tekst',
                'meta_nokler' => ['telefon'],
            ],
            'kontakt_epost' => [
                'label'       => 'E-post',
                'tekst'       => 'Mangler – e-postadressen vises for innloggede på foretakssiden deres.',
                'kilde'       => 'acf',
                'navn'        => 'kontakt_epost',
                'acf_key'     => 'field_foretak_kontakt_epost',
                'verdi'       => 'tekst',
                'reserve'     => ['epost'],
                'meta_nokler' => ['kontakt_epost', 'epost'],
            ],
            'bransjekategori' => [
                'label'       => 'Rolle/fag/bransje',
                'tekst'       => 'Mangler – velg minst én rolle eller bransje. Den brukes i filteret på /deltakere.',
                'kilde'       => 'taxonomy',
                'navn'        => 'bransjekategori',
                'verdi'       => 'termer',
                'meta_nokler' => [],
            ],
            'kundetype' => [
                'label'       => 'Kundetyper',
                'tekst'       => 'Mangler – velg minst én kundetype.',
                'kilde'       => 'taxonomy',
                'navn'        => 'kundetype',
                'verdi'       => 'termer',
                'meta_nokler' => [],
            ],
            'linkedin_url' => [
                'label'          => 'LinkedIn',
                'tekst'          => 'Mangler – lenken vises på foretakssiden deres.',
                'kilde'          => 'acf',
                'navn'           => 'linkedin_url',
                'acf_key'        => 'field_foretak_linkedin_url',
                'verdi'          => 'tekst',
                'deltaker_pluss' => true,
                'meta_nokler'    => ['linkedin_url'],
            ],
            'temagruppe' => [
                'label'          => 'Temagrupper',
                'tekst'          => 'Mangler – foretaket er ikke med i noen temagruppe ennå.',
                'kilde'          => 'taxonomy',
                'navn'           => 'temagruppe',
                'verdi'          => 'termer',
                'statisk'        => true,
                'deltaker_pluss' => true,
                'meta_nokler'    => [],
            ],
        ],
    ];

    $felt = apply_filters('bv_profil_anbefalte_felt', $felt);

    // Vern som filteret ikke kan overstyre (regel 1 og 3):
    // samtykke, påkrevde felt og BRREG-felt markeres aldri.
    $aldri = [
        'first_name', 'last_name',
        'organisasjonsnummer', 'bedriftsnavn', 'adresse', 'gateadresse', 'postnummer', 'poststed',
        'organisasjonsform', 'naeringskode', 'naeringskode_beskrivelse', 'antall_ansatte',
        'kommune', 'stiftelsesdato',
    ];
    foreach (['bruker', 'foretak'] as $type) {
        $felt[$type] = isset($felt[$type]) && is_array($felt[$type]) ? $felt[$type] : [];
        foreach ($felt[$type] as $nokkel => $def) {
            $navn = (string) ($def['navn'] ?? $nokkel);
            if (preg_match('/samtykk|consent/i', $nokkel . ' ' . $navn)
                || in_array($nokkel, $aldri, true) || in_array($navn, $aldri, true)) {
                unset($felt[$type][$nokkel]);
            }
        }
    }

    return $felt;
}

// =============================================================================
// 2. TOM-SJEKK (felles for frontend, wp-admin, teller og kolonne)
// =============================================================================

/**
 * Er verdien tom? Bare mellomrom, «-» eller «.» regnes som tomt.
 * Samme regel finnes i profilutfylling.js (TOM-regexen) – hold dem like.
 *
 * @param mixed $verdi
 * @return bool
 */
function bv_profil_er_tom($verdi) {
    if ($verdi === null || $verdi === false || $verdi === 0 || $verdi === '0') {
        return true;
    }
    if (is_array($verdi)) {
        foreach ($verdi as $del) {
            if (!bv_profil_er_tom($del)) {
                return false;
            }
        }
        return true;
    }
    if (is_object($verdi)) {
        return false;
    }
    $tekst = html_entity_decode(wp_strip_all_tags((string) $verdi), ENT_QUOTES, 'UTF-8');
    return (bool) preg_match('/^[\s\x{00A0}\-.\x{2013}\x{2014}]*$/u', $tekst);
}

/**
 * Finnes bildet faktisk? Standard-avatar og Gravatar teller ikke – vi ser
 * bare på det opplastede vedlegget.
 */
function bv_profil_har_bilde($verdi) {
    if (is_array($verdi)) {
        $verdi = $verdi['ID'] ?? ($verdi['id'] ?? 0);
    }
    $id = absint($verdi);
    return $id > 0 && wp_attachment_is_image($id);
}

/**
 * Henter rå verdi for ett felt.
 */
function bv_profil_hent_verdi($type, $id, array $def) {
    $navn  = $def['navn'];
    $kilde = $def['kilde'] ?? 'acf';

    if ($kilde === 'wp_user') {
        $bruker = get_userdata($id);
        return $bruker ? $bruker->{$navn} : '';
    }
    if ($kilde === 'kobling') {
        // Koblet til et foretak i BIM Verdi, eller (BV20) en registrert arbeidsgiver som ikke er deltaker.
        $foretak = function_exists('bimverdi_resolve_user_foretak_id') ? bimverdi_resolve_user_foretak_id($id) : 0;
        if (!$foretak && function_exists('bimverdi_get_bruker_foretak')) {
            $foretak = bimverdi_get_bruker_foretak($id) ? 1 : 0;
        }
        return $foretak ? (int) $foretak : 0;
    }
    if ($kilde === 'taxonomy') {
        $termer = wp_get_object_terms($id, $navn, ['fields' => 'ids']);
        return is_wp_error($termer) ? [] : $termer;
    }

    // ACF-felt. Rå verdi (format = false) så sjekken ikke avhenger av return_format.
    $objekt = $type === 'bruker' ? 'user_' . $id : $id;
    if (function_exists('get_field')) {
        return get_field($navn, $objekt, false);
    }
    return $type === 'bruker' ? get_user_meta($id, $navn, true) : get_post_meta($id, $navn, true);
}

/**
 * Er feltet utfylt? Tar hensyn til bilder og reservefelt.
 */
function bv_profil_felt_utfylt($type, $id, array $def) {
    $verdi = bv_profil_hent_verdi($type, $id, $def);

    if (($def['verdi'] ?? 'tekst') === 'bilde') {
        if (bv_profil_har_bilde($verdi)) {
            return true;
        }
        return !empty($def['reserve_bilde']) && $type === 'foretak' && has_post_thumbnail($id);
    }

    if (!bv_profil_er_tom($verdi)) {
        return true;
    }
    foreach ((array) ($def['reserve'] ?? []) as $reserve) {
        $reserve_verdi = $type === 'bruker' ? get_user_meta($id, $reserve, true) : get_post_meta($id, $reserve, true);
        if (!bv_profil_er_tom($reserve_verdi)) {
            return true;
        }
    }
    return false;
}

// =============================================================================
// 3. ROLLER OG TILGANG
// =============================================================================

/**
 * Hører profilen til et Deltaker+-foretak? Gratisforetak, Gratisbrukere og
 * brukere uten foretak (legacy) gir false.
 */
function bv_profil_er_deltaker_pluss($type, $id) {
    if (!function_exists('bimverdi_get_foretakstype')) {
        return false;
    }
    if ($type === 'bruker') {
        $id = function_exists('bimverdi_resolve_user_foretak_id') ? bimverdi_resolve_user_foretak_id($id) : 0;
        if (!$id) {
            return false;
        }
    }
    return bimverdi_get_foretakstype($id) === 'foretak';
}

/**
 * Felt som gjelder for akkurat denne profilen (rolleavhengig, regel 4).
 * Oppgraderes et Gratisforetak, kommer Deltaker+-feltene med fra neste
 * sidevisning – ingen migrering.
 */
function bv_profil_gjeldende_felt($type, $id) {
    $alle = bv_profil_anbefalte_felt()[$type] ?? [];
    $pluss = bv_profil_er_deltaker_pluss($type, $id);
    $admin = $type === 'bruker' && user_can($id, 'manage_options');
    return array_filter($alle, function ($def) use ($pluss, $admin) {
        if ($admin && !empty($def['ikke_admin'])) {
            return false;
        }
        return $pluss || empty($def['deltaker_pluss']);
    });
}

/**
 * Kan brukeren redigere foretaksprofilen? Speiler dagens regel i
 * foretak-rediger.php og bimverdi-foretak-edit.php: Hovedkontakt eller admin.
 */
function bv_profil_kan_redigere_foretak($bruker_id, $foretak_id) {
    $kan = false;
    if ($bruker_id && $foretak_id) {
        if (user_can($bruker_id, 'manage_options')) {
            $kan = true;
        } elseif (function_exists('get_field')) {
            $hk = get_field('hovedkontaktperson', $foretak_id, false);
            $hk = is_object($hk) ? $hk->ID : (is_array($hk) ? ($hk['ID'] ?? 0) : $hk);
            $eget = function_exists('bimverdi_resolve_user_foretak_id') ? (int) bimverdi_resolve_user_foretak_id($bruker_id) : 0;
            $kan = (int) $hk === (int) $bruker_id && $eget === (int) $foretak_id;
        }
    }
    return (bool) apply_filters('bv_profil_kan_redigere_foretak', $kan, $bruker_id, $foretak_id);
}

/**
 * Legacy-kontakt med generell e-post (gmail o.l.). Koblingen til foretaket
 * er usikker, så foretaksprofilen markeres ikke for dem.
 */
function bv_profil_usikker_kobling($bruker_id) {
    $bruker = get_userdata($bruker_id);
    if (!$bruker || !function_exists('bimverdi_is_general_domain')) {
        return false;
    }
    $domene = strtolower((string) substr(strrchr((string) $bruker->user_email, '@'), 1));
    return $domene !== '' && bimverdi_is_general_domain($domene);
}

/**
 * Skal markeringen vises for denne betrakteren?
 *  - Administrator: alle profiler.
 *  - Brukerprofil: bare brukeren selv.
 *  - Foretaksprofil: den som kan redigere, men ikke legacy med generell e-post.
 *  - Alle andre (og utloggede): nei.
 */
function bv_profil_vis_markering($type, $id, $betrakter = null) {
    $betrakter = $betrakter === null ? get_current_user_id() : (int) $betrakter;
    if (!$betrakter || !$id) {
        return false;
    }
    if (user_can($betrakter, 'manage_options')) {
        return true;
    }
    if ($type === 'bruker') {
        return $betrakter === (int) $id;
    }
    if ($type === 'foretak') {
        return !bv_profil_usikker_kobling($betrakter) && bv_profil_kan_redigere_foretak($betrakter, $id);
    }
    return false;
}

// =============================================================================
// 4. STATUS OG PROSENT
// =============================================================================

/**
 * Status for én profil. Uavhengig av hvem som ser på – derfor stemmer telleren
 * og kolonnen alltid overens.
 *
 * @return array{felt: array, total: int, fylt: int, prosent: int, forste_tomme: string}
 */
function bv_profil_status($type, $id, $fersk = false) {
    static $cache = [];
    $nokkel = $type . ':' . (int) $id;
    if (!$fersk && isset($cache[$nokkel])) {
        return $cache[$nokkel];
    }

    $felt = [];
    $fylt = 0;
    $forste = '';
    foreach (bv_profil_gjeldende_felt($type, $id) as $k => $def) {
        $utfylt = bv_profil_felt_utfylt($type, $id, $def);
        $felt[$k] = $def + ['utfylt' => $utfylt];
        if ($utfylt) {
            $fylt++;
        } elseif ($forste === '') {
            $forste = $k;
        }
    }
    $total = count($felt);

    return $cache[$nokkel] = [
        'felt'         => $felt,
        'total'        => $total,
        'fylt'         => $fylt,
        'prosent'      => $total ? (int) floor($fylt * 100 / $total) : 100,
        'forste_tomme' => $forste,
    ];
}

/**
 * Lagrer prosenten som meta, null-utfylt til tre sifre («005», «100») så
 * tekst-sorteringen i brukerlisten blir riktig.
 */
function bv_profil_lagre_prosent($type, $id) {
    $status = bv_profil_status($type, $id, true);
    $verdi = sprintf('%03d', $status['prosent']);
    if ($type === 'bruker') {
        if (get_user_meta($id, BV_PROFIL_META, true) !== $verdi) {
            update_user_meta($id, BV_PROFIL_META, $verdi);
        }
    } elseif (get_post_meta($id, BV_PROFIL_META, true) !== $verdi) {
        update_post_meta($id, BV_PROFIL_META, $verdi);
    }
    return $status['prosent'];
}

// --- Regn ut på nytt når et relevant felt endres (samles og kjøres ved shutdown).

function bv_profil_merk_endret($type = null, $id = null) {
    static $endret = [];
    if ($type === null) {
        return $endret;
    }
    if (!$endret) {
        add_action('shutdown', 'bv_profil_lagre_endrede');
    }
    $endret[$type . ':' . (int) $id] = [$type, (int) $id];
    return $endret;
}

function bv_profil_lagre_endrede() {
    foreach (bv_profil_merk_endret() as $par) {
        bv_profil_lagre_prosent($par[0], $par[1]);
    }
}

function bv_profil_overvakede_nokler($type) {
    static $nokler = [];
    if (!isset($nokler[$type])) {
        $liste = $type === 'bruker' ? ['bimverdi_company_id', 'bim_verdi_company_id', 'tilknyttet_foretak'] : ['bv_foretakstype'];
        foreach (bv_profil_anbefalte_felt()[$type] as $def) {
            $liste = array_merge($liste, (array) ($def['meta_nokler'] ?? []));
        }
        $nokler[$type] = array_unique($liste);
    }
    return $nokler[$type];
}

$bv_profil_meta_lytter = function ($meta_id, $objekt_id, $meta_key) {
    $type = doing_action('added_user_meta') || doing_action('updated_user_meta') || doing_action('deleted_user_meta') ? 'bruker' : 'foretak';
    if ($type === 'foretak' && get_post_type($objekt_id) !== 'foretak') {
        return;
    }
    if (in_array($meta_key, bv_profil_overvakede_nokler($type), true)) {
        bv_profil_merk_endret($type, $objekt_id);
    }
};
foreach (['added', 'updated', 'deleted'] as $handling) {
    add_action("{$handling}_user_meta", $bv_profil_meta_lytter, 10, 3);
    add_action("{$handling}_post_meta", $bv_profil_meta_lytter, 10, 3);
}
unset($bv_profil_meta_lytter, $handling);

add_action('set_object_terms', function ($objekt_id, $termer, $tt_ids, $taksonomi) {
    if (get_post_type($objekt_id) !== 'foretak') {
        return;
    }
    foreach (bv_profil_anbefalte_felt()['foretak'] as $def) {
        if (($def['kilde'] ?? '') === 'taxonomy' && ($def['navn'] ?? '') === $taksonomi) {
            bv_profil_merk_endret('foretak', $objekt_id);
            return;
        }
    }
}, 10, 4);

// WP-brukerfeltet description lagres ikke alltid som en meta-endring vi fanger.
add_action('profile_update', function ($bruker_id) {
    bv_profil_merk_endret('bruker', $bruker_id);
});

// =============================================================================
// 5. MARKUP-HJELPERE (brukes av Min side-malene og wp-admin)
// =============================================================================

function bv_profil_ikon() {
    // Varseltrekant. aria-hidden: teksten ved siden av bærer betydningen.
    return '<svg class="bv-profil-ikon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>';
}

/**
 * Attributter til feltets wrapper. Tom streng når markeringen ikke skal vises
 * eller feltet ikke gjelder profilen.
 */
function bv_profil_felt_attr($type, $id, $nokkel) {
    if (!bv_profil_vis_markering($type, $id)) {
        return '';
    }
    $status = bv_profil_status($type, $id);
    if (!isset($status['felt'][$nokkel])) {
        return '';
    }
    $felt = $status['felt'][$nokkel];
    $klasse = 'bv-profil-felt' . ($felt['utfylt'] ? '' : ' bv-profil-tom');
    $attr = sprintf(' id="bv-felt-%1$s" data-bv-anbefalt="%1$s" class="%2$s"', esc_attr($nokkel), esc_attr($klasse));
    if (($felt['verdi'] ?? '') === 'bilde' && $felt['utfylt']) {
        $attr .= ' data-bv-lagret="1"';
    }
    if (!empty($felt['statisk'])) {
        $attr .= ' data-bv-statisk="1"';
    }
    return $attr;
}

/**
 * Forklaringsteksten. Skrives alltid ut for synlige anbefalte felt, men med
 * `hidden` når feltet er utfylt – da kan JS slå den av og på mens man skriver.
 */
function bv_profil_felt_hint($type, $id, $nokkel, $ekstra_html = '') {
    if (!bv_profil_vis_markering($type, $id)) {
        return '';
    }
    $status = bv_profil_status($type, $id);
    if (!isset($status['felt'][$nokkel])) {
        return '';
    }
    $felt = $status['felt'][$nokkel];
    return sprintf(
        '<p class="bv-profil-hint" id="bv-hint-%1$s"%2$s>%3$s<span>%4$s%5$s</span></p>',
        esc_attr($nokkel),
        $felt['utfylt'] ? ' hidden' : '',
        bv_profil_ikon(),
        esc_html($felt['tekst']),
        $ekstra_html
    );
}

/**
 * Telleren «Profilen er X av Y felt komplett». Skjules ved 100 %.
 *
 * @param string $lenke_base Tom = samme side (#bv-felt-…). Ellers URL til redigeringssiden.
 */
function bv_profil_teller($type, $id, $lenke_base = '', $ekstra_klasse = '') {
    if (!bv_profil_vis_markering($type, $id)) {
        return '';
    }
    $s = bv_profil_status($type, $id);
    if (!$s['total'] || $s['fylt'] >= $s['total']) {
        return '';
    }
    $href = $lenke_base . '#bv-felt-' . $s['forste_tomme'];
    $hvem = $type === 'foretak' ? 'Foretaksprofilen' : 'Profilen';
    return sprintf(
        '<div class="bv-profil-teller %1$s" data-bv-teller data-fylt="%2$d" data-total="%3$d" aria-live="polite">%4$s'
        . '<span>%5$s er <strong class="bv-teller-fylt">%2$d</strong> av <strong>%3$d</strong> felt komplett.</span> '
        . '<a class="bv-teller-lenke" href="%6$s"%7$s>Gå til første tomme felt</a></div>',
        esc_attr($ekstra_klasse),
        $s['fylt'],
        $s['total'],
        bv_profil_ikon(),
        esc_html($hvem),
        esc_url($href),
        $lenke_base === '' ? ' data-bv-samme-side="1"' : ''
    );
}

/**
 * Raden for temagrupper på foretaksprofilen. Temagrupper meldes inn fra
 * temagruppesidene, så her er det en status og en lenke – ikke et skjemafelt.
 */
function bv_profil_temagruppe_rad($foretak_id) {
    $attr = bv_profil_felt_attr('foretak', $foretak_id, 'temagruppe');
    if ($attr === '') {
        return '';
    }
    $termer = wp_get_object_terms($foretak_id, 'temagruppe', ['fields' => 'names']);
    $termer = is_wp_error($termer) ? [] : $termer;
    $url = get_post_type_archive_link('theme_group') ?: home_url('/temagrupper/');
    $lenke = ' <a href="' . esc_url($url) . '">Se temagruppene</a>.';

    $html  = '<div' . $attr . '>';
    $html .= '<p class="block text-sm font-semibold text-[#1A1A1A] mb-2">Temagrupper</p>';
    $html .= $termer
        ? '<p class="text-sm text-[#57534E]">' . esc_html(implode(', ', $termer)) . '</p>'
        : '';
    $html .= bv_profil_felt_hint('foretak', $foretak_id, 'temagruppe', $lenke);
    $html .= '</div>';
    return $html;
}

/**
 * Raden «Foretak» på brukerprofilen (krav 32-v2). Selve koblingen skjer på
 * /min-side/foretak/ (BRREG-søk), så her er det status og en lenke.
 */
function bv_profil_foretak_rad($bruker_id) {
    $attr = bv_profil_felt_attr('bruker', $bruker_id, 'foretak');
    if ($attr === '') {
        return '';
    }
    $status = bv_profil_status('bruker', $bruker_id);
    $url = function_exists('bimverdi_minside_url') ? bimverdi_minside_url('foretak') : home_url('/min-side/foretak/');

    $html  = '<div' . $attr . '>';
    $html .= '<p class="block text-sm font-semibold text-[#1A1A1A] mb-2">Foretak</p>';
    if ($status['felt']['foretak']['utfylt']) {
        $foretak_id = function_exists('bimverdi_resolve_user_foretak_id') ? bimverdi_resolve_user_foretak_id($bruker_id) : 0;
        $navn = $foretak_id ? get_the_title($foretak_id) : '';
        if ($navn !== '') {
            $html .= '<p class="text-sm text-[#57534E]">' . esc_html($navn) . '</p>';
        }
    }
    $html .= bv_profil_felt_hint('bruker', $bruker_id, 'foretak', ' <a href="' . esc_url($url) . '">Koble til foretak</a>.');
    $html .= '</div>';
    return $html;
}

// =============================================================================
// 6. RESSURSER (CSS og JS)
// =============================================================================

function bv_profil_registrer_ressurser() {
    $base = WPMU_PLUGIN_URL . '/bimverdi-profilutfylling/';
    $dir  = WPMU_PLUGIN_DIR . '/bimverdi-profilutfylling/';
    wp_register_style('bv-profilutfylling', $base . 'profilutfylling.css', [], (string) @filemtime($dir . 'profilutfylling.css'));
    wp_register_script('bv-profilutfylling', $base . 'profilutfylling.js', [], (string) @filemtime($dir . 'profilutfylling.js'), true);
}

// Frontend: bare på profil- og foretakssidene i Min side.
add_action('wp_enqueue_scripts', function () {
    if (!is_user_logged_in() || !function_exists('bimverdi_get_current_route')) {
        return;
    }
    if (!in_array(bimverdi_get_current_route(), ['profil', 'profil/rediger', 'foretak', 'foretak/rediger'], true)) {
        return;
    }
    bv_profil_registrer_ressurser();
    wp_enqueue_style('bv-profilutfylling');
    wp_enqueue_script('bv-profilutfylling');
}, 20);

// =============================================================================
// 7. WP-ADMIN: markering av profil- og foretakssidene
// =============================================================================

/**
 * Hvilken profil vises på denne admin-siden? false utenfor profil-/foretakssidene.
 *
 * @return array{0: string, 1: int}|false
 */
function bv_profil_admin_objekt() {
    static $objekt = null;
    if ($objekt !== null) {
        return $objekt;
    }
    global $pagenow;
    $objekt = false;
    if (!is_admin() || wp_doing_ajax()) {
        return $objekt;
    }
    if ($pagenow === 'profile.php') {
        $objekt = ['bruker', get_current_user_id()];
    } elseif ($pagenow === 'user-edit.php' && !empty($_GET['user_id'])) {
        $objekt = ['bruker', absint($_GET['user_id'])];
    } elseif ($pagenow === 'post.php') {
        $post_id = absint($_GET['post'] ?? 0);
        if ($post_id && get_post_type($post_id) === 'foretak') {
            $objekt = ['foretak', $post_id];
        }
    }
    if ($objekt && !bv_profil_vis_markering($objekt[0], $objekt[1])) {
        $objekt = false;
    }
    return $objekt;
}

/** Finn feltnøkkelen i konfigurasjonen for en ACF field key. */
function bv_profil_nokkel_for_acf($type, $acf_key) {
    foreach (bv_profil_anbefalte_felt()[$type] ?? [] as $k => $def) {
        if (($def['acf_key'] ?? '') === $acf_key) {
            return $k;
        }
    }
    return '';
}

// Regel 9: markeringen legges på ACF-feltets wrapper.
add_filter('acf/field_wrapper_attributes', function ($wrapper, $field) {
    $objekt = bv_profil_admin_objekt();
    if (!$objekt || empty($field['key'])) {
        return $wrapper;
    }
    [$type, $id] = $objekt;
    $nokkel = bv_profil_nokkel_for_acf($type, $field['key']);
    $status = bv_profil_status($type, $id);
    if ($nokkel === '' || !isset($status['felt'][$nokkel])) {
        return $wrapper;
    }
    $utfylt = $status['felt'][$nokkel]['utfylt'];
    $wrapper['class'] = trim(($wrapper['class'] ?? '') . ' bv-profil-felt' . ($utfylt ? '' : ' bv-profil-tom'));
    $wrapper['data-bv-anbefalt'] = $nokkel;
    if (empty($wrapper['id'])) {
        $wrapper['id'] = 'bv-felt-' . $nokkel;
    }
    if ($utfylt && ($status['felt'][$nokkel]['verdi'] ?? '') === 'bilde') {
        $wrapper['data-bv-lagret'] = '1';
    }
    return $wrapper;
}, 10, 2);

// Forklaringsteksten inne i ACF-feltet.
add_action('acf/render_field', function ($field) {
    $objekt = bv_profil_admin_objekt();
    if (!$objekt || empty($field['key'])) {
        return;
    }
    $nokkel = bv_profil_nokkel_for_acf($objekt[0], $field['key']);
    if ($nokkel !== '') {
        echo bv_profil_felt_hint($objekt[0], $objekt[1], $nokkel); // phpcs:ignore -- escapet i hjelperen
    }
}, 20);

// CSS og JS bare på profil- og foretakssidene.
add_action('admin_enqueue_scripts', function () {
    $objekt = bv_profil_admin_objekt();
    if (!$objekt) {
        return;
    }
    [$type, $id] = $objekt;
    bv_profil_registrer_ressurser();
    wp_enqueue_style('bv-profilutfylling');
    wp_enqueue_script('bv-profilutfylling');

    // Felt som ikke er ACF (Biografi og temagruppe-boksen) markeres av JS.
    $status = bv_profil_status($type, $id);
    $ekstra = [];
    $velgere = [
        'foretak'         => '#bv-rad-foretak',
        'description'     => 'tr.user-description-wrap',
        'temagruppe'      => '#temagruppediv, #tagsdiv-temagruppe',
        'bransjekategori' => '#bransjekategoridiv, #tagsdiv-bransjekategori',
        'kundetype'       => '#kundetypediv, #tagsdiv-kundetype',
    ];
    foreach ($velgere as $nokkel => $velger) {
        if (isset($status['felt'][$nokkel]) && empty($status['felt'][$nokkel]['acf_key'])) {
            $ekstra[] = [
                'nokkel'  => $nokkel,
                'velger'  => $velger,
                'utfylt'  => (bool) $status['felt'][$nokkel]['utfylt'],
                'hint'    => bv_profil_felt_hint($type, $id, $nokkel),
                'statisk' => !empty($status['felt'][$nokkel]['statisk']),
            ];
        }
    }
    wp_add_inline_script('bv-profilutfylling', 'window.bvProfilEkstra = ' . wp_json_encode($ekstra) . ';', 'before');
});

// Telleren øverst på brukerprofilen i wp-admin.
add_action('admin_notices', function () {
    $objekt = bv_profil_admin_objekt();
    if ($objekt && $objekt[0] === 'bruker') {
        echo bv_profil_teller('bruker', $objekt[1], '', 'notice inline'); // phpcs:ignore -- escapet i hjelperen
    }
});

// Foretak: telleren i en boks øverst i sidekolonnen (virker også med blokkredigereren).
add_action('add_meta_boxes_foretak', function ($post) {
    $objekt = bv_profil_admin_objekt();
    if (!$objekt || $objekt[0] !== 'foretak') {
        return;
    }
    if (bv_profil_teller('foretak', $post->ID) === '') {
        return;
    }
    add_meta_box('bv-profilutfylling', 'Profilutfylling', function ($post) {
        echo bv_profil_teller('foretak', $post->ID); // phpcs:ignore -- escapet i hjelperen
    }, 'foretak', 'side', 'high');
});

// =============================================================================
// 8. WP-ADMIN: kolonnen «Profil komplett (%)»
// =============================================================================

function bv_profil_kolonne_verdi($type, $id) {
    // Regn live, så kolonnen alltid stemmer med telleren. Retter lagret verdi
    // hvis den har drevet (f.eks. etter oppgradering av foretakstype).
    $prosent = bv_profil_lagre_prosent($type, $id);
    $farge = $prosent >= 100 ? '#166534' : '#713F12';
    return sprintf('<span style="color:%s;font-variant-numeric:tabular-nums;">%d %%</span>', $farge, $prosent);
}

// Brukerlisten. Sorteringen gjøres av det delte kartet i bimverdi-custom-roles.php.
add_filter('manage_users_columns', function ($kolonner) {
    $kolonner[BV_PROFIL_META] = 'Profil komplett (%)';
    return $kolonner;
});
add_filter('manage_users_custom_column', function ($output, $kolonne, $bruker_id) {
    return $kolonne === BV_PROFIL_META ? bv_profil_kolonne_verdi('bruker', (int) $bruker_id) : $output;
}, 10, 3);
add_filter('manage_users_sortable_columns', function ($kolonner) {
    $kolonner[BV_PROFIL_META] = 'bv_orderby_profil';
    return $kolonner;
});
add_filter('bimverdi_user_orderby_meta_map', function ($kart) {
    $kart['bv_orderby_profil'] = BV_PROFIL_META;
    return $kart;
});

// Foretakslisten.
add_filter('manage_foretak_posts_columns', function ($kolonner) {
    $kolonner[BV_PROFIL_META] = 'Profil komplett (%)';
    return $kolonner;
});
add_action('manage_foretak_posts_custom_column', function ($kolonne, $post_id) {
    if ($kolonne === BV_PROFIL_META) {
        echo bv_profil_kolonne_verdi('foretak', (int) $post_id); // phpcs:ignore -- tall og fast farge
    }
}, 10, 2);
add_filter('manage_edit-foretak_sortable_columns', function ($kolonner) {
    $kolonner[BV_PROFIL_META] = 'bv_orderby_profil';
    return $kolonner;
});
add_action('pre_get_posts', function ($query) {
    if (!is_admin() || !$query->is_main_query() || $query->get('orderby') !== 'bv_orderby_profil') {
        return;
    }
    // Foretak uten lagret verdi tas med (NOT EXISTS) og havner først ved stigende sortering.
    $query->set('meta_query', [
        'relation'   => 'OR',
        'bv_profil'  => ['key' => BV_PROFIL_META, 'type' => 'NUMERIC'],
        'bv_mangler' => ['key' => BV_PROFIL_META, 'compare' => 'NOT EXISTS'],
    ]);
    $query->set('orderby', 'bv_profil');
});

// =============================================================================
// 9. WP-CLI: beregn prosent for alle eksisterende profiler (engangs etter utrulling)
// =============================================================================

if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('bv-profil beregn', function () {
        $brukere = get_users(['fields' => 'ID']);
        foreach ($brukere as $id) {
            bv_profil_lagre_prosent('bruker', (int) $id);
        }
        $foretak = get_posts(['post_type' => 'foretak', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']);
        foreach ($foretak as $id) {
            bv_profil_lagre_prosent('foretak', (int) $id);
        }
        WP_CLI::success(sprintf('Beregnet %d brukere og %d foretak.', count($brukere), count($foretak)));
    });
}
