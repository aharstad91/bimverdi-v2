<?php
/**
 * Plugin Name: BIM Verdi — Meldinger mellom brukere (krav 31, runde A)
 * Description: Samtaler person til person mellom brukere med foretakskobling. Tabeller, tilgangsregel, REST og skjemahåndtering. Visning ligger i temaet (parts/minside/meldinger-*.php).
 * Version: 1.0.0
 *
 * Krav: bedrift/31-KRAV-meldinger-v1.md i bimverdi-context. Beslutning B-039
 * (unntak fra B-011). Varsel via B-029 (bimverdi-varslinger.php), e-post via
 * felles skjelett (B-030, bimverdi_epost_dokument i bimverdi-epost-skjelett.php).
 *
 * E-POSTGATE (fail-closed)
 *   Mens gaten er låst, sendes e-post bare til administratorer. Alle andre
 *   hoppes over med logglinje [bv-meldinger]. Åpning er et bevisst steg:
 *       wp option update bimverdi_meldinger_epost_apen 1
 *   Option, ikke konstant: konfigurasjonsfila til WordPress kan ikke endres via bard-gaten.
 *   Lokalt maskerer _local-email-blocker.php leveranser uansett.
 *   Alt annet enn strengen '1' = låst.
 *
 * RUNDE B (krav 31 v3)
 *   «Lukket melding» = person til person (dette). «Åpen melding» = meldingsfeltet.
 *   Startknapp (parts/components/lukket-melding-knapp.php) på artikkel og
 *   foretaksprofil, søk på /min-side/meldinger/ny/, «Skjul samtale».
 *   LANSERINGSBRYTER (fail-closed): til
 *       wp option update bimverdi_meldinger_lansert 1
 *   kan bare administratorer se startknappene og starte nye samtaler.
 *   Svar i eksisterende samtaler er alltid tillatt.
 *
 * RUNDE C, DEL 1 (krav 31 v4, B-040): DATAMODELL FOR FLERE DELTAKERE
 *   Hvem som er med i en samtale, ligger i wp_bimverdi_meldingsdeltakere (én rad
 *   per person per samtale, med sist lest, skjult, forlatt og sist varslet).
 *   «Én samtale per sett av deltakere» sikres av deltaker_nokkel (sorterte
 *   bruker-id-er, f.eks. «12-45»). DB-versjon 4 migrerer eksisterende samtaler
 *   til to deltakere hver, automatisk ved første sidevisning etter deploy
 *   (bv_meldinger_oppgrader_db). Til migreringen er ferdig, svarer
 *   bv_meldinger_klar() false, og meldingssidene sier «ikke tilgjengelig».
 *   For brukerne er alt som i v3. Flere mottakere og «Forlat samtalen» kommer i del 2.
 *
 * RUNDE C, DEL 2: FLERE MOTTAKERE
 *   En lukket melding kan sendes til 1–5 personer (bv_meldinger_send_til).
 *   «Til»-feltet på /min-side/meldinger/ny/ (parts/minside/meldinger-ny-flere.php),
 *   «Forlat samtalen» i samtaler med 3–4, varsel, e-post og ulest per deltaker.
 *   BRYTER (fail-closed): til
 *       wp option update bimverdi_meldinger_flere_mottakere 1
 *   kan bare administratorer sende til flere enn én. Alle andre har v3.
 *   Slås på først når personvernerklæringen sier at mottakerne ser hverandre.
 *
 *   TILBAKERULLING: de gamle kolonnene (deltaker_a/b, skjult_a/b, lest_dato) og
 *   den unike nøkkelen «par» står igjen og holdes oppdatert for samtaler mellom
 *   to, så en revert av del 1 gir v3 uten tap. Fjernes når runde C er stabil.
 *
 * @package BimVerdi
 */

if (!defined('ABSPATH')) {
    exit;
}

const BIMVERDI_MELDINGER_DB_VERSION  = '4'; // 2: skjult_a/skjult_b («Skjul samtale»). 3: gjelder_id (siden meldingen ble startet fra). 4: deltakertabell (runde C).
const BIMVERDI_MELDINGER_MAKS_TEGN   = 5000;
const BIMVERDI_MELDINGER_MAKS_PER_TIME = 20;
const BIMVERDI_MELDINGER_MAKS_NYE_PER_DOGN = 5; // Nye samtaler per avsender siste 24 timer (Bård 07.12.2026).
const BIMVERDI_MELDINGER_EPOST_PAUSE = 1800; // 30 min mellom e-poster per samtale og mottaker.
const BIMVERDI_MELDINGER_MAKS_MOTTAKERE = 5; // Krav 31 v4, B-040: avsender + 1–5 mottakere (økt fra 3 i des. 2026).

/* =========================================================================
 * TABELLER
 * ========================================================================= */

function bv_meldinger_tabell_traader() {
    global $wpdb;
    return $wpdb->prefix . 'bimverdi_meldingstraader';
}

function bv_meldinger_tabell_meldinger() {
    global $wpdb;
    return $wpdb->prefix . 'bimverdi_meldinger';
}

function bv_meldinger_tabell_deltakere() {
    global $wpdb;
    return $wpdb->prefix . 'bimverdi_meldingsdeltakere';
}

/**
 * Er databasen migrert til gjeldende versjon? Alt som leser deltakertabellen,
 * spør her først, så ingenting feiler i sekundene migreringen tar.
 */
function bv_meldinger_klar() {
    return get_option('bimverdi_meldinger_db_version') === BIMVERDI_MELDINGER_DB_VERSION;
}

/**
 * Tabellene slik de var til og med versjon 3. Én tråd per par: deltaker_a er
 * alltid den laveste user_id. Brukes for nye installasjoner og eldre versjoner,
 * før migreringen til versjon 4.
 *
 * @return void
 */
function bv_meldinger_opprett_tabeller_v3() {
    global $wpdb;

    $traader  = bv_meldinger_tabell_traader();
    $meldinger = bv_meldinger_tabell_meldinger();
    $collate  = $wpdb->get_charset_collate();

    $sql_traader = "CREATE TABLE {$traader} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        deltaker_a bigint(20) unsigned NOT NULL,
        deltaker_b bigint(20) unsigned NOT NULL,
        opprettet datetime NOT NULL,
        siste_melding datetime NOT NULL,
        skjult_a datetime NULL DEFAULT NULL,
        skjult_b datetime NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY par (deltaker_a, deltaker_b),
        KEY deltaker_b (deltaker_b),
        KEY siste_melding (siste_melding)
    ) {$collate};";

    $sql_meldinger = "CREATE TABLE {$meldinger} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        traad_id bigint(20) unsigned NOT NULL,
        avsender_id bigint(20) unsigned NOT NULL,
        tekst text NOT NULL,
        opprettet datetime NOT NULL,
        lest_dato datetime NULL DEFAULT NULL,
        gjelder_id bigint(20) unsigned NULL DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY traad_opprettet (traad_id, opprettet),
        KEY avsender_opprettet (avsender_id, opprettet)
    ) {$collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql_traader);
    dbDelta($sql_meldinger);
}

/**
 * Migrering til versjon 4: deltakertabell og nøkkel per sett av deltakere.
 *
 * Kan kjøres flere ganger: hvert steg sjekker om det allerede er gjort.
 * Bruker ikke dbDelta, så tabellnavnene kan byttes ut ved test mot
 * midlertidige kopier. Rører ikke gamle kolonner eller data, bortsett fra at
 * deltaker_a/deltaker_b får lov til å være NULL (samtaler med flere, del 2).
 *
 * Lest-status: en deltaker har lest alt til og med sist_lest_id. Har personen
 * uleste meldinger fra den andre, settes sist_lest_id rett før den første
 * uleste (de leste kommer alltid først, fordi lesing markerer hele tråden).
 * Ellers settes den til siste melding i tråden. Ulest-tallet blir det samme.
 *
 * @param string $traader   Tabellnavn.
 * @param string $meldinger Tabellnavn.
 * @param string $deltakere Tabellnavn.
 * @return array|string Tall fra kontrollen ved suksess, ellers feiltekst.
 */
function bv_meldinger_migrer_v4($traader, $meldinger, $deltakere) {
    global $wpdb;

    $kjor = function ($sql) use ($wpdb) {
        $res = $wpdb->query($sql);
        if ($res === false) {
            throw new \RuntimeException(($wpdb->last_error !== '' ? $wpdb->last_error : 'ukjent databasefeil') . ' — ' . substr(preg_replace('/\s+/', ' ', $sql), 0, 160));
        }
        return $res;
    };
    $kolonne = function ($tabell, $navn) use ($wpdb) {
        foreach ((array) $wpdb->get_results("SHOW COLUMNS FROM {$tabell}") as $k) {
            if ($k->Field === $navn) {
                return $k;
            }
        }
        return null;
    };
    $har_indeks = function ($tabell, $navn) use ($wpdb) {
        return (bool) $wpdb->get_results($wpdb->prepare("SHOW INDEX FROM {$tabell} WHERE Key_name = %s", $navn));
    };

    try {
        // 1) Deltakertabellen.
        $kjor("CREATE TABLE IF NOT EXISTS {$deltakere} (
            traad_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            sist_lest_id bigint(20) unsigned NOT NULL DEFAULT 0,
            skjult datetime NULL DEFAULT NULL,
            forlatt datetime NULL DEFAULT NULL,
            forlatt_melding_id bigint(20) unsigned NULL DEFAULT NULL,
            sist_varslet datetime NULL DEFAULT NULL,
            PRIMARY KEY  (traad_id, user_id),
            KEY user_id (user_id)
        ) " . $wpdb->get_charset_collate());

        // 2) Nye kolonner i trådtabellen.
        if (!$kolonne($traader, 'deltaker_nokkel')) {
            $kjor("ALTER TABLE {$traader} ADD COLUMN deltaker_nokkel varchar(100) NULL DEFAULT NULL AFTER deltaker_b");
        }
        if (!$kolonne($traader, 'antall_deltakere')) {
            $kjor("ALTER TABLE {$traader} ADD COLUMN antall_deltakere tinyint(3) unsigned NOT NULL DEFAULT 2 AFTER deltaker_nokkel");
        }

        // 3) Nye kolonner i meldingstabellen.
        if (!$kolonne($meldinger, 'type')) {
            $kjor("ALTER TABLE {$meldinger} ADD COLUMN type varchar(20) NOT NULL DEFAULT 'melding' AFTER avsender_id");
        }
        if (!$kolonne($meldinger, 'vekt')) {
            $kjor("ALTER TABLE {$meldinger} ADD COLUMN vekt tinyint(3) unsigned NOT NULL DEFAULT 1 AFTER type");
        }

        // 4) To deltakere per eksisterende samtale. INSERT IGNORE: rader som finnes, står.
        foreach (array('a', 'b') as $part) {
            $kjor("INSERT IGNORE INTO {$deltakere} (traad_id, user_id, sist_lest_id, skjult)
                SELECT t.id, t.deltaker_{$part},
                    IFNULL((SELECT IFNULL(MIN(CASE WHEN m.avsender_id <> t.deltaker_{$part} AND m.lest_dato IS NULL THEN m.id END) - 1, MAX(m.id))
                            FROM {$meldinger} m WHERE m.traad_id = t.id), 0),
                    t.skjult_{$part}
                FROM {$traader} t
                WHERE t.deltaker_a IS NOT NULL AND t.deltaker_b IS NOT NULL");
        }

        // 5) Nøkkel per sett av deltakere. deltaker_a < deltaker_b, så «a-b» er sortert.
        $kjor("UPDATE {$traader} SET deltaker_nokkel = CONCAT(deltaker_a, '-', deltaker_b), antall_deltakere = 2
            WHERE deltaker_nokkel IS NULL AND deltaker_a IS NOT NULL AND deltaker_b IS NOT NULL");
        if (!$har_indeks($traader, 'deltaker_nokkel')) {
            $kjor("ALTER TABLE {$traader} ADD UNIQUE KEY deltaker_nokkel (deltaker_nokkel)");
        }

        // 6) Samtaler med flere har ikke deltaker_a/b. NULL er lov i den unike
        //    nøkkelen «par», så den kan stå og fortsatt verne samtaler mellom to.
        foreach (array('deltaker_a', 'deltaker_b') as $navn) {
            $k = $kolonne($traader, $navn);
            if ($k && $k->Null === 'NO') {
                $kjor("ALTER TABLE {$traader} MODIFY {$navn} bigint(20) unsigned NULL DEFAULT NULL");
            }
        }

        // 7) Kontroll.
        $par = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$traader} WHERE deltaker_a IS NOT NULL AND deltaker_b IS NOT NULL");
        $rader = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$deltakere} d INNER JOIN {$traader} t ON t.id = d.traad_id
            WHERE t.deltaker_a IS NOT NULL AND t.deltaker_b IS NOT NULL AND d.user_id IN (t.deltaker_a, t.deltaker_b)");
        $uten_nokkel = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$traader} WHERE deltaker_nokkel IS NULL AND deltaker_a IS NOT NULL");
        if ($rader !== 2 * $par) {
            throw new \RuntimeException(sprintf('%d deltakerrader for %d samtaler, ventet %d.', $rader, $par, 2 * $par));
        }
        if ($uten_nokkel !== 0) {
            throw new \RuntimeException(sprintf('%d samtaler mangler deltaker_nokkel.', $uten_nokkel));
        }

        // Ulest før og etter (synlige samtaler). Avvik stopper ikke migreringen,
        // men logges som ADVARSEL: feil ulest-tall er bedre enn nede meldinger.
        $uleste_for = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$meldinger} m INNER JOIN {$traader} t ON t.id = m.traad_id
            WHERE m.lest_dato IS NULL
              AND ((m.avsender_id <> t.deltaker_a AND t.skjult_a IS NULL) OR (m.avsender_id <> t.deltaker_b AND t.skjult_b IS NULL))");
        $uleste_etter = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$meldinger} m INNER JOIN {$deltakere} d ON d.traad_id = m.traad_id
            WHERE m.avsender_id <> d.user_id AND m.id > d.sist_lest_id AND m.type = 'melding'
              AND d.skjult IS NULL AND d.forlatt IS NULL");

        return array(
            'samtaler'     => $par,
            'deltakere'    => $rader,
            'uleste_for'   => $uleste_for,
            'uleste_etter' => $uleste_etter,
        );
    } catch (\Throwable $e) {
        return $e->getMessage();
    }
}

/**
 * Oppgrader databasen ved versjonsbytte. Kjøres på init, én gang.
 *
 * Lås (GET_LOCK) hindrer at to samtidige sidevisninger migrerer samtidig.
 * Feiler migreringen, logges det, og neste forsøk kommer etter 10 minutter.
 * Versjonen settes først når kontrollen er bestått.
 *
 * @return void
 */
function bv_meldinger_oppgrader_db() {
    global $wpdb;

    if (bv_meldinger_klar() || get_transient('bv_meldinger_migrering_pause')) {
        return;
    }

    $las = 'bv_meldinger_db_' . $wpdb->prefix;
    if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $las)) !== 1) {
        return; // En annen sidevisning migrerer nå.
    }

    try {
        // Les versjonen rett fra databasen: en annen sidevisning kan ha blitt ferdig.
        $versjon = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            'bimverdi_meldinger_db_version'
        ));
        if ($versjon === BIMVERDI_MELDINGER_DB_VERSION) {
            wp_cache_delete('bimverdi_meldinger_db_version', 'options');
            wp_cache_delete('alloptions', 'options');
            return;
        }

        if ($versjon === '' || (int) $versjon < 3) {
            bv_meldinger_opprett_tabeller_v3();
        }

        $res = bv_meldinger_migrer_v4(bv_meldinger_tabell_traader(), bv_meldinger_tabell_meldinger(), bv_meldinger_tabell_deltakere());
        if (!is_array($res)) {
            set_transient('bv_meldinger_migrering_pause', 1, 10 * MINUTE_IN_SECONDS);
            error_log('[bv-meldinger] MIGRERING FEILET (versjon ' . ($versjon !== '' ? $versjon : 'ingen') . ' → 4): ' . $res);
            return;
        }

        update_option('bimverdi_meldinger_db_version', BIMVERDI_MELDINGER_DB_VERSION);
        error_log(sprintf(
            '[bv-meldinger] MIGRERT til versjon 4: %d samtaler, %d deltakerrader, uleste før/etter %d/%d.',
            $res['samtaler'], $res['deltakere'], $res['uleste_for'], $res['uleste_etter']
        ));
        if ($res['uleste_for'] !== $res['uleste_etter']) {
            error_log('[bv-meldinger] ADVARSEL: ulest-tallet endret seg i migreringen.');
        }
    } finally {
        $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $las));
    }
}

add_action('init', 'bv_meldinger_oppgrader_db', 5);

/* =========================================================================
 * HJELPERE
 * ========================================================================= */

/**
 * Har brukeren foretakskobling (Gratisforetak eller Deltaker+)?
 * Samme regel som krav 22 bruker (BIMVerdi_Access_Control).
 */
function bv_meldinger_har_foretak($user_id) {
    $user_id = (int) $user_id;
    if ($user_id <= 0) {
        return false;
    }
    if (class_exists('BIMVerdi_Access_Control') && method_exists('BIMVerdi_Access_Control', 'user_has_company')) {
        return (bool) BIMVerdi_Access_Control::user_has_company($user_id);
    }
    return false;
}

/**
 * Tar brukeren imot nye samtaler? På som standard: bare eksplisitt '0' er av.
 */
function bv_meldinger_tar_imot($user_id) {
    return get_user_meta((int) $user_id, 'bv_ta_imot_meldinger', true) !== '0';
}

/**
 * Visningsnavn, eller «Slettet bruker».
 */
function bv_meldinger_navn($user_id) {
    $user = get_userdata((int) $user_id);
    if (!$user) {
        return 'Slettet bruker';
    }
    return $user->display_name !== '' ? $user->display_name : $user->user_login;
}

/**
 * Navn på brukerens foretak, eller tom streng.
 */
function bv_meldinger_foretaksnavn($user_id) {
    if (!function_exists('bimverdi_resolve_user_foretak_id')) {
        return '';
    }
    $foretak_id = bimverdi_resolve_user_foretak_id((int) $user_id);
    return $foretak_id ? (string) get_the_title($foretak_id) : '';
}

/**
 * Sorterte, unike bruker-id-er (> 0).
 *
 * @param int[] $ids
 * @return int[]
 */
function bv_meldinger_sorter_ids(array $ids) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
        return $id > 0;
    })));
    sort($ids, SORT_NUMERIC);
    return $ids;
}

/**
 * Nøkkelen for et sett av deltakere, f.eks. «12-45-78».
 *
 * @param int[] $ids
 * @return string
 */
function bv_meldinger_nokkel(array $ids) {
    return implode('-', bv_meldinger_sorter_ids($ids));
}

/**
 * Den aktive samtalen mellom nøyaktig disse deltakerne, eller null.
 * En samtale noen har forlatt, har ingen nøkkel og finnes ikke her (del 2).
 *
 * @param int[] $ids Alle deltakerne, avsender inkludert.
 */
function bv_meldinger_traad_for_sett(array $ids) {
    global $wpdb;
    $ids = bv_meldinger_sorter_ids($ids);
    if (count($ids) < 2 || !bv_meldinger_klar()) {
        return null;
    }
    $tabell = bv_meldinger_tabell_traader();
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$tabell} WHERE deltaker_nokkel = %s",
        bv_meldinger_nokkel($ids)
    ));
}

/**
 * Tråden mellom to brukere, eller null.
 */
function bv_meldinger_traad_for_par($bruker_1, $bruker_2) {
    return bv_meldinger_traad_for_sett(array($bruker_1, $bruker_2));
}

/**
 * Deltakerradene i en tråd, sortert på bruker-id.
 *
 * @return object[] Rader med traad_id, user_id, sist_lest_id, skjult, forlatt, forlatt_melding_id, sist_varslet.
 */
function bv_meldinger_deltakere($traad_id) {
    global $wpdb;
    if (!bv_meldinger_klar()) {
        return array();
    }
    $tabell = bv_meldinger_tabell_deltakere();
    return (array) $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tabell} WHERE traad_id = %d ORDER BY user_id ASC",
        (int) $traad_id
    ));
}

/**
 * Én deltakerrad, eller null.
 */
function bv_meldinger_deltaker($traad_id, $user_id) {
    foreach (bv_meldinger_deltakere($traad_id) as $rad) {
        if ((int) $rad->user_id === (int) $user_id) {
            return $rad;
        }
    }
    return null;
}

/**
 * Finn samtalen mellom nøyaktig disse deltakerne, eller lag den.
 * Sørger alltid for at alle har en deltakerrad.
 *
 * INSERT IGNORE på den unike deltaker_nokkel: to samtidige førstemeldinger
 * gir fortsatt bare én tråd. Samtaler mellom to fyller også deltaker_a/b
 * (gamle kolonner, holder den unike nøkkelen «par» og en revert gyldig).
 *
 * @param int[] $ids Alle deltakerne, avsender inkludert.
 * @return object|WP_Error Tråden.
 */
function bv_meldinger_traad_finn_eller_lag(array $ids) {
    global $wpdb;
    $ids = bv_meldinger_sorter_ids($ids);
    if (count($ids) < 2) {
        return bv_meldinger_feil('lagring', 500);
    }

    $traader = bv_meldinger_tabell_traader();
    $traad   = bv_meldinger_traad_for_sett($ids);

    if (!$traad) {
        $na    = current_time('mysql', true);
        $er_par = count($ids) === 2;
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$traader} (deltaker_a, deltaker_b, deltaker_nokkel, antall_deltakere, opprettet, siste_melding)
             VALUES (" . ($er_par ? '%d, %d' : 'NULL, NULL') . ", %s, %d, %s, %s)",
            array_merge($er_par ? $ids : array(), array(bv_meldinger_nokkel($ids), count($ids), $na, $na))
        ));
        $traad = bv_meldinger_traad_for_sett($ids);
        if (!$traad) {
            error_log(sprintf('[bv-meldinger] FEILET å lage tråd for %s: %s', bv_meldinger_nokkel($ids), $wpdb->last_error));
            return bv_meldinger_feil('lagring', 500);
        }
    }

    $deltakere = bv_meldinger_tabell_deltakere();
    foreach ($ids as $id) {
        $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$deltakere} (traad_id, user_id) VALUES (%d, %d)",
            (int) $traad->id,
            $id
        ));
    }

    return $traad;
}

/**
 * Hent tråd etter ID, eller null.
 */
function bv_meldinger_hent_traad($traad_id) {
    global $wpdb;
    $tabell = bv_meldinger_tabell_traader();
    return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$tabell} WHERE id = %d", (int) $traad_id));
}

/**
 * Er brukeren deltaker i tråden (kan lese den)?
 */
function bv_meldinger_er_deltaker($traad, $user_id) {
    $user_id = (int) $user_id;
    return $traad && $user_id > 0 && bv_meldinger_deltaker((int) $traad->id, $user_id) !== null;
}

/**
 * Bruker-id-ene til de andre deltakerne, sortert.
 *
 * @return int[]
 */
function bv_meldinger_andre_deltakere($traad, $user_id) {
    $ut = array();
    foreach (bv_meldinger_deltakere((int) $traad->id) as $rad) {
        if ((int) $rad->user_id !== (int) $user_id) {
            $ut[] = (int) $rad->user_id;
        }
    }
    return $ut;
}

/**
 * Den andre parten i en tråd mellom to (i en tråd med flere: den første av de andre).
 */
function bv_meldinger_motpart($traad, $user_id) {
    $andre = bv_meldinger_andre_deltakere($traad, $user_id);
    return $andre ? $andre[0] : 0;
}

/**
 * Har brukeren skrevet minst én melding i tråden?
 */
function bv_meldinger_har_skrevet_i($traad_id, $user_id) {
    global $wpdb;
    $tabell = bv_meldinger_tabell_meldinger();
    return (bool) $wpdb->get_var($wpdb->prepare(
        "SELECT 1 FROM {$tabell} WHERE traad_id = %d AND avsender_id = %d AND type = 'melding' LIMIT 1",
        (int) $traad_id,
        (int) $user_id
    ));
}

/**
 * Kan brukeren sende og motta lukkede meldinger? Fra 03.12.2026: alle
 * registrerte brukere (Bård). Før krevde dette foretakskobling (krav 22).
 * Foretak vises fortsatt ved navnet når brukeren har et.
 */
function bv_meldinger_kan_bruke($user_id) {
    $user_id = (int) $user_id;
    return $user_id > 0 && (bool) get_userdata($user_id);
}

/**
 * Norske feiltekster (krav 31, «Tekster»).
 */
function bv_meldinger_feiltekst($kode, $mottaker_id = 0) {
    switch ($kode) {
        case 'ikke_innlogget':
            return 'Du må logge inn for å sende meldinger.';
        case 'mangler_foretak':
            return 'Du må koble deg til ditt foretak/arbeidsgiver før du går videre';
        case 'seg_selv':
            return 'Du kan ikke sende melding til deg selv.';
        case 'mottaker_uten_foretak':
        case 'mottaker_finnes_ikke':
            return 'Denne brukeren kan ikke motta meldinger.';
        case 'tar_ikke_imot':
            return sprintf('%s tar ikke imot meldinger.', bv_meldinger_navn($mottaker_id));
        case 'for_mange':
            return 'Du har sendt mange meldinger på kort tid. Prøv igjen om litt.';
        case 'for_mange_nye':
            return sprintf('Du kan starte maks %d nye samtaler per døgn. Du kan fortsatt svare i samtalene du har.', BIMVERDI_MELDINGER_MAKS_NYE_PER_DOGN);
        case 'tom':
            return 'Skriv en melding før du sender.';
        case 'for_lang':
            return 'Meldingen kan være maks 5 000 tegn.';
        case 'fant_ikke_traad':
            return 'Fant ikke samtalen.';
        case 'ikke_lansert':
            return 'Lukkede meldinger er ikke åpnet for alle ennå.';
        case 'ikke_klar':
            return 'Lukkede meldinger er ikke tilgjengelig akkurat nå. Prøv igjen om litt.';
        case 'ingen_mottaker':
            return 'Velg minst én mottaker.';
        case 'for_mange_mottakere':
            return sprintf('Du kan sende til maks %d personer.', BIMVERDI_MELDINGER_MAKS_MOTTAKERE);
        case 'dobbel':
            return 'Samme person kan ikke legges til to ganger.';
        case 'ikke_flere':
            return 'Lukkede meldinger til flere personer er ikke åpnet ennå.';
        case 'forlatt':
            return 'Du har forlatt samtalen.';
        case 'alene':
            return 'De andre har forlatt samtalen.';
        case 'ikke_gruppe':
            return 'Du kan bare forlate samtaler med flere enn to.';
        default:
            return 'Meldingen ble ikke sendt. Prøv igjen.';
    }
}

/**
 * @param string $kode
 * @param int    $status      HTTP-status.
 * @param int    $mottaker_id Brukes i teksten «[Navn] tar ikke imot meldinger.».
 * @param array  $data        Ekstra data, f.eks. ['feilet' => [id, …]].
 * @return WP_Error
 */
function bv_meldinger_feil($kode, $status = 403, $mottaker_id = 0, array $data = array()) {
    return new WP_Error('bv_melding_' . $kode, bv_meldinger_feiltekst($kode, $mottaker_id), array_merge($data, array('status' => $status)));
}

/* =========================================================================
 * TILGANGSREGEL
 * ========================================================================= */

/**
 * Er flere mottakere slått på for alle? Fail-closed: bare strengen '1'.
 *     wp option update bimverdi_meldinger_flere_mottakere 1
 * Til da kan bare administratorer sende til mer enn én person (runde C, del 2).
 * Slås på først når personvernerklæringen nevner at mottakerne ser hverandre.
 */
function bv_meldinger_flere_apen() {
    return get_option('bimverdi_meldinger_flere_mottakere') === '1';
}

/**
 * Kan denne brukeren sende til mer enn én person nå?
 */
function bv_meldinger_kan_flere($user_id) {
    return bv_meldinger_flere_apen() || user_can((int) $user_id, 'manage_options');
}

/**
 * Over grensen på 20 per time? Første melding i en ny samtale veier én per
 * mottaker, svar veier én og systemlinjer null (krav 31 v4).
 *
 * @return bool
 */
function bv_meldinger_over_grensen($avsender_id, $vekt = 1) {
    global $wpdb;
    $tabell = bv_meldinger_tabell_meldinger();
    $siste_time = (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COALESCE(SUM(vekt), 0) FROM {$tabell} WHERE avsender_id = %d AND opprettet > %s",
        (int) $avsender_id,
        gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS)
    ));
    return $siste_time + max(1, (int) $vekt) > BIMVERDI_MELDINGER_MAKS_PER_TIME;
}

/**
 * Hvor mange nye samtaler har avsender startet de siste 24 timene?
 * En samtale regnes som startet av den som skrev den første meldingen.
 * En samtale med flere mottakere teller som én.
 *
 * @return int
 */
function bv_meldinger_nye_siste_dogn($avsender_id) {
    global $wpdb;
    $tabell = bv_meldinger_tabell_meldinger();
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$tabell} m
         WHERE m.avsender_id = %d AND m.opprettet > %s
           AND m.id = (SELECT MIN(f.id) FROM {$tabell} f WHERE f.traad_id = m.traad_id)",
        (int) $avsender_id,
        gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
    ));
}

/**
 * Felles sjekk av avsender.
 *
 * @return true|WP_Error
 */
function bv_meldinger_sjekk_avsender($avsender_id) {
    if ((int) $avsender_id <= 0) {
        return bv_meldinger_feil('ikke_innlogget', 401);
    }
    if (!bv_meldinger_klar()) {
        return bv_meldinger_feil('ikke_klar', 503);
    }
    if (!bv_meldinger_kan_bruke($avsender_id)) {
        return bv_meldinger_feil('mangler_foretak');
    }
    return true;
}

/**
 * Kan avsender sende til disse mottakerne nå (ny samtale, eller en samtale
 * med nøyaktig de samme personene)?
 *
 * Krav 31 v4, «Hvem kan sende til hvem». Administratorer følger samme regler.
 * - 1–5 mottakere, ikke seg selv, ingen to ganger.
 * - Hver mottaker må ta imot meldinger. Unntak (som i v3): én mottaker, og
 *   samtalen mellom dere finnes og mottakeren har skrevet i den.
 * - Grensen per time: én per mottaker i en ny samtale, én i en som finnes.
 *
 * Ved «tar ikke imot» har feilen data['feilet'] med alle som feilet, og
 * teksten nevner den første.
 *
 * @param int   $avsender_id
 * @param int[] $mottakere
 * @return true|WP_Error
 */
function bv_kan_starte_samtale($avsender_id, array $mottakere) {
    $avsender_id = (int) $avsender_id;

    $ok = bv_meldinger_sjekk_avsender($avsender_id);
    if (is_wp_error($ok)) {
        return $ok;
    }

    $ids = array_map('intval', $mottakere);
    if (!$ids) {
        return bv_meldinger_feil('ingen_mottaker', 400);
    }
    if (count($ids) !== count(array_unique($ids))) {
        return bv_meldinger_feil('dobbel', 400);
    }
    if (count($ids) > BIMVERDI_MELDINGER_MAKS_MOTTAKERE) {
        return bv_meldinger_feil('for_mange_mottakere', 400);
    }
    if (count($ids) > 1 && !bv_meldinger_kan_flere($avsender_id)) {
        return bv_meldinger_feil('ikke_flere', 403);
    }

    $feilet = array();
    foreach ($ids as $mottaker_id) {
        if ($mottaker_id === $avsender_id) {
            return bv_meldinger_feil('seg_selv', 400);
        }
        if ($mottaker_id <= 0 || !get_userdata($mottaker_id)) {
            return bv_meldinger_feil('mottaker_finnes_ikke', 404);
        }
        if (!bv_meldinger_kan_bruke($mottaker_id)) {
            return bv_meldinger_feil('mottaker_uten_foretak');
        }
        if (!bv_meldinger_tar_imot($mottaker_id)) {
            $feilet[] = $mottaker_id;
        }
    }

    $traad = bv_meldinger_traad_for_sett(array_merge(array($avsender_id), $ids));

    // Samtalen med flere finnes allerede (ingen har forlatt): meldingen er et
    // svar der, og «Ta imot meldinger» gjelder bare nye samtaler.
    if ($traad && bv_meldinger_er_gruppe($traad)) {
        return bv_kan_skrive_i_traad($avsender_id, $traad);
    }

    if ($feilet) {
        // Unntak fra v3: svar i en samtale mellom to der mottakeren selv har skrevet.
        $unntak = count($ids) === 1 && $traad && bv_meldinger_har_skrevet_i($traad->id, $ids[0]);
        if (!$unntak) {
            return bv_meldinger_feil('tar_ikke_imot', 403, $feilet[0], array('feilet' => $feilet));
        }
    }

    // Maks 5 nye samtaler per døgn. Svar i samtaler som finnes, teller ikke.
    if (!$traad && bv_meldinger_nye_siste_dogn($avsender_id) >= BIMVERDI_MELDINGER_MAKS_NYE_PER_DOGN) {
        return bv_meldinger_feil('for_mange_nye', 429);
    }

    if (bv_meldinger_over_grensen($avsender_id, $traad ? 1 : count($ids))) {
        return bv_meldinger_feil('for_mange', 429);
    }

    return true;
}

/**
 * Kan avsender sende en melding til én mottaker nå? (v3-regelen.)
 *
 * @param int $avsender_id
 * @param int $mottaker_id
 * @return true|WP_Error
 */
function bv_kan_sende_melding($avsender_id, $mottaker_id) {
    return bv_kan_starte_samtale($avsender_id, array((int) $mottaker_id));
}

/**
 * De aktive deltakerne i en tråd: ikke forlatt, og kontoen finnes.
 *
 * @return int[]
 */
function bv_meldinger_aktive($traad) {
    $ut = array();
    foreach (bv_meldinger_deltakere((int) $traad->id) as $rad) {
        if ($rad->forlatt === null && get_userdata((int) $rad->user_id)) {
            $ut[] = (int) $rad->user_id;
        }
    }
    return $ut;
}

/**
 * Er tråden en samtale med flere enn to?
 */
function bv_meldinger_er_gruppe($traad) {
    return $traad && (int) $traad->antall_deltakere > 2;
}

/**
 * Kan avsender skrive i denne tråden nå?
 * - Mellom to: som i v3 (bv_kan_sende_melding til den andre).
 * - Med flere: alle aktive deltakere kan skrive, så lenge minst to er aktive.
 *   «Ta imot meldinger» gjelder bare nye samtaler.
 *
 * @return true|WP_Error
 */
function bv_kan_skrive_i_traad($avsender_id, $traad) {
    $avsender_id = (int) $avsender_id;
    if (!bv_meldinger_er_deltaker($traad, $avsender_id)) {
        return bv_meldinger_feil('fant_ikke_traad', 404);
    }
    if (!bv_meldinger_er_gruppe($traad)) {
        return bv_kan_sende_melding($avsender_id, bv_meldinger_motpart($traad, $avsender_id));
    }

    $ok = bv_meldinger_sjekk_avsender($avsender_id);
    if (is_wp_error($ok)) {
        return $ok;
    }
    $aktive = bv_meldinger_aktive($traad);
    if (!in_array($avsender_id, $aktive, true)) {
        return bv_meldinger_feil('forlatt', 403);
    }
    if (count($aktive) < 2) {
        return bv_meldinger_feil('alene', 403);
    }
    if (bv_meldinger_over_grensen($avsender_id, 1)) {
        return bv_meldinger_feil('for_mange', 429);
    }
    return true;
}

/* =========================================================================
 * SENDING
 * ========================================================================= */

/**
 * Rens og valider meldingstekst.
 *
 * @return string|WP_Error
 */
function bv_meldinger_rens_tekst($tekst) {
    $tekst = trim(sanitize_textarea_field(wp_unslash((string) $tekst)));
    if ($tekst === '') {
        return bv_meldinger_feil('tom', 400);
    }
    if (mb_strlen($tekst, 'UTF-8') > BIMVERDI_MELDINGER_MAKS_TEGN) {
        return bv_meldinger_feil('for_lang', 400);
    }
    return $tekst;
}

/**
 * Send en melding fra avsender til 1–5 mottakere. Finner samtalen med
 * nøyaktig de samme personene, eller lager den.
 *
 * @param int    $avsender_id
 * @param int[]  $mottakere
 * @param string $tekst      Rå tekst (renses her).
 * @param int    $gjelder_id Siden meldingen ble startet fra (0 = ingen). Lagres bare hvis gyldig for alle.
 * @return array|WP_Error ['traad_id' => int, 'melding_id' => int]
 */
function bv_meldinger_send_til($avsender_id, array $mottakere, $tekst, $gjelder_id = 0) {
    $mottakere  = array_map('intval', $mottakere);
    $gjelder_id = bv_meldinger_gjelder_gyldig($gjelder_id, $avsender_id, $mottakere);

    $tekst = bv_meldinger_rens_tekst($tekst);
    if (is_wp_error($tekst)) {
        return $tekst;
    }

    $tillatt = bv_kan_starte_samtale($avsender_id, $mottakere);
    if (is_wp_error($tillatt)) {
        return $tillatt;
    }

    $alle = array_merge(array((int) $avsender_id), $mottakere);
    $fra_for = bv_meldinger_traad_for_sett($alle);

    // Før lansering kan bare administratorer starte nye samtaler.
    if (!$fra_for && !bv_meldinger_kan_starte($avsender_id)) {
        return bv_meldinger_feil('ikke_lansert', 403);
    }

    $traad = bv_meldinger_traad_finn_eller_lag($alle);
    if (is_wp_error($traad)) {
        return $traad;
    }

    return bv_meldinger_lagre($traad, $avsender_id, $tekst, $gjelder_id, $fra_for ? 1 : count($mottakere));
}

/**
 * Send en melding til én mottaker (v3).
 *
 * @return array|WP_Error
 */
function bv_meldinger_send($avsender_id, $mottaker_id, $tekst, $gjelder_id = 0) {
    return bv_meldinger_send_til($avsender_id, array((int) $mottaker_id), $tekst, $gjelder_id);
}

/**
 * Lagre en ferdig sjekket melding i tråden, og varsle de andre aktive deltakerne.
 *
 * @param object $traad
 * @param int    $avsender_id
 * @param string $tekst      Renset tekst.
 * @param int    $gjelder_id Gyldig «Gjelder»-side eller 0.
 * @param int    $vekt       Hvor mye meldingen teller mot grensen per time.
 * @return array|WP_Error ['traad_id' => int, 'melding_id' => int]
 */
function bv_meldinger_lagre($traad, $avsender_id, $tekst, $gjelder_id = 0, $vekt = 1) {
    global $wpdb;

    $na       = current_time('mysql', true);
    $traad_id = (int) $traad->id;

    $ok = $wpdb->insert(
        bv_meldinger_tabell_meldinger(),
        array(
            'traad_id'    => $traad_id,
            'avsender_id' => (int) $avsender_id,
            'type'        => 'melding',
            'vekt'        => (int) $vekt,
            'tekst'       => $tekst,
            'opprettet'   => $na,
            'gjelder_id'  => $gjelder_id ?: null,
        ),
        array('%d', '%d', '%s', '%d', '%s', '%s', '%d')
    );
    if (!$ok) {
        error_log(sprintf('[bv-meldinger] FEILET å lagre melding i tråd %d: %s', $traad_id, $wpdb->last_error));
        return bv_meldinger_feil('lagring', 500);
    }
    $melding_id = (int) $wpdb->insert_id;

    // Ny melding gjør samtalen synlig igjen for alle som har skjult den (krav 31 v2).
    // skjult_a/skjult_b: gamle kolonner, holdes like for en eventuell revert.
    $wpdb->query($wpdb->prepare(
        "UPDATE " . bv_meldinger_tabell_traader() . " SET siste_melding = %s, skjult_a = NULL, skjult_b = NULL WHERE id = %d",
        $na,
        $traad_id
    ));
    $wpdb->query($wpdb->prepare(
        "UPDATE " . bv_meldinger_tabell_deltakere() . " SET skjult = NULL WHERE traad_id = %d AND forlatt IS NULL",
        $traad_id
    ));

    // Mottakere: alle aktive deltakere unntatt avsender.
    $mottakere = array();
    foreach (bv_meldinger_deltakere($traad_id) as $rad) {
        if ((int) $rad->user_id !== (int) $avsender_id && $rad->forlatt === null) {
            $mottakere[] = (int) $rad->user_id;
        }
    }

    // Varsling skal aldri gjøre at en lagret melding rapporteres som feilet.
    foreach ($mottakere as $mottaker_id) {
        try {
            if (function_exists('bv_varsel_opprett')) {
                bv_varsel_opprett($mottaker_id, 'ny_melding', array(
                    'traad_id'    => $traad_id,
                    'avsender_id' => (int) $avsender_id,
                    'melding_id'  => $melding_id,
                ));
            }
            bv_meldinger_epost($mottaker_id, (int) $avsender_id, $traad_id, $gjelder_id, count($mottakere) - 1);
        } catch (\Throwable $e) {
            error_log('[bv-meldinger] Varsling feilet for melding ' . $melding_id . ' til bruker ' . $mottaker_id . ': ' . $e->getMessage());
        }
    }

    return array('traad_id' => $traad_id, 'melding_id' => $melding_id);
}

/**
 * Svar i en eksisterende tråd. Går til alle aktive deltakere.
 *
 * @return array|WP_Error
 */
function bv_meldinger_svar($avsender_id, $traad_id, $tekst, $gjelder_id = 0) {
    $traad = bv_meldinger_hent_traad($traad_id);
    if (!bv_meldinger_er_deltaker($traad, $avsender_id)) {
        return bv_meldinger_feil('fant_ikke_traad', 404);
    }
    // Mellom to: samme vei som v3 (finner tråden på nøkkelen).
    if (!bv_meldinger_er_gruppe($traad)) {
        return bv_meldinger_send($avsender_id, bv_meldinger_motpart($traad, $avsender_id), $tekst, $gjelder_id);
    }

    $andre      = array_values(array_diff(bv_meldinger_aktive($traad), array((int) $avsender_id)));
    $gjelder_id = bv_meldinger_gjelder_gyldig($gjelder_id, $avsender_id, $andre);

    $tekst = bv_meldinger_rens_tekst($tekst);
    if (is_wp_error($tekst)) {
        return $tekst;
    }
    $tillatt = bv_kan_skrive_i_traad($avsender_id, $traad);
    if (is_wp_error($tillatt)) {
        return $tillatt;
    }
    return bv_meldinger_lagre($traad, $avsender_id, $tekst, $gjelder_id, 1);
}

/**
 * Forlat en samtale med flere (krav 31 v4). Lagrer systemlinjen
 * «[Navn] har forlatt samtalen.», tar samtalen ut av egen innboks for godt,
 * og nuller nøkkelen, så en ny melding til de samme personene blir en ny
 * samtale. De andre får ikke varsel.
 *
 * @return true|WP_Error
 */
function bv_meldinger_forlat($user_id, $traad_id) {
    global $wpdb;
    $user_id = (int) $user_id;
    $traad   = bv_meldinger_hent_traad($traad_id);

    if (!bv_meldinger_er_deltaker($traad, $user_id)) {
        return bv_meldinger_feil('fant_ikke_traad', 404);
    }
    if (!bv_meldinger_er_gruppe($traad)) {
        return bv_meldinger_feil('ikke_gruppe', 400);
    }
    $rad = bv_meldinger_deltaker($traad->id, $user_id);
    if ($rad->forlatt !== null) {
        return true; // Allerede ute.
    }

    $na = current_time('mysql', true);
    $ok = $wpdb->insert(
        bv_meldinger_tabell_meldinger(),
        array(
            'traad_id'    => (int) $traad->id,
            'avsender_id' => $user_id,
            'type'        => 'forlatt',
            'vekt'        => 0,
            'tekst'       => '',
            'opprettet'   => $na,
        ),
        array('%d', '%d', '%s', '%d', '%s', '%s')
    );
    if (!$ok) {
        error_log(sprintf('[bv-meldinger] FEILET å lagre «forlatt» i tråd %d: %s', $traad->id, $wpdb->last_error));
        return bv_meldinger_feil('lagring', 500);
    }
    $linje_id = (int) $wpdb->insert_id;

    $wpdb->query($wpdb->prepare(
        "UPDATE " . bv_meldinger_tabell_deltakere() . " SET forlatt = %s, forlatt_melding_id = %d, sist_lest_id = GREATEST(sist_lest_id, %d) WHERE traad_id = %d AND user_id = %d",
        $na,
        $linje_id,
        $linje_id,
        (int) $traad->id,
        $user_id
    ));
    $wpdb->query($wpdb->prepare(
        "UPDATE " . bv_meldinger_tabell_traader() . " SET deltaker_nokkel = NULL WHERE id = %d",
        (int) $traad->id
    ));
    if (function_exists('bv_varsler_marker_lest')) {
        bv_varsler_marker_lest($user_id, 'ny_melding', 'traad_id', (int) $traad->id);
    }
    return true;
}

/* =========================================================================
 * «GJELDER»: siden en lukket melding ble startet fra
 * ========================================================================= */

/**
 * Gyldig «Gjelder»-side for avsender → mottaker(e), ellers 0.
 * Alle må kunne se siden, så navnet på f.eks. et privat prosjekt ikke
 * lekker til noen uten tilgang.
 *
 * @param int       $post_id
 * @param int       $avsender_id
 * @param int|int[] $mottaker_id Én mottaker eller en liste.
 * @return int
 */
function bv_meldinger_gjelder_gyldig($post_id, $avsender_id, $mottaker_id) {
    $post = $post_id ? get_post((int) $post_id) : null;
    if (!$post) {
        return 0;
    }
    if ($post->post_type === 'bv_pilot_prosjekt') {
        if (!class_exists('BVP_Access')) {
            return 0;
        }
        foreach (array_merge(array((int) $avsender_id), array_map('intval', (array) $mottaker_id)) as $id) {
            if (!BVP_Access::can_view($post, $id)) {
                return 0;
            }
        }
        return (int) $post->ID;
    }
    if ($post->post_status !== 'publish' || post_password_required($post) || !is_post_type_viewable($post->post_type)) {
        return 0;
    }
    return (int) $post->ID;
}

/**
 * Tittel og adresse for en «Gjelder»-side, eller null.
 *
 * @return array{tittel:string, url:string}|null
 */
function bv_meldinger_gjelder($post_id) {
    $post = $post_id ? get_post((int) $post_id) : null;
    if (!$post) {
        return null;
    }
    $tittel = trim(html_entity_decode(wp_strip_all_tags(get_the_title($post)), ENT_QUOTES, 'UTF-8'));
    return array(
        'tittel' => $tittel !== '' ? $tittel : __('(uten tittel)', 'bimverdi'),
        'url'    => (string) get_permalink($post),
    );
}

/**
 * «Gjelder: <lenke>» som HTML, eller tom streng.
 */
function bv_meldinger_gjelder_html($post_id, $klasse = 'bv-gjelder') {
    $g = bv_meldinger_gjelder($post_id);
    if (!$g) {
        return '';
    }
    return '<p class="' . esc_attr($klasse) . '">' . esc_html__('Gjelder:', 'bimverdi') . ' <a href="' . esc_url($g['url']) . '">' . esc_html($g['tittel']) . '</a></p>';
}

/* =========================================================================
 * LESING
 * ========================================================================= */

/**
 * Fornavn til visning: first_name, ellers første ord i visningsnavnet.
 */
function bv_meldinger_fornavn($user_id) {
    $fornavn = trim((string) get_user_meta((int) $user_id, 'first_name', true));
    if ($fornavn !== '') {
        return $fornavn;
    }
    $navn = bv_meldinger_navn($user_id);
    return $navn === 'Slettet bruker' ? $navn : (string) strtok($navn, ' ');
}

/**
 * «Kari Nordmann», «Kari Nordmann og Ola Hansen», «Kari Nordmann, Ola Hansen og Per Berg».
 *
 * @param int[] $ids
 * @return string
 */
function bv_meldinger_navneliste(array $ids) {
    $navn = array_map('bv_meldinger_navn', $ids);
    if (count($navn) <= 1) {
        return (string) reset($navn);
    }
    $siste = array_pop($navn);
    return implode(', ', $navn) . ' ' . __('og', 'bimverdi') . ' ' . $siste;
}

/**
 * Brukerens tråder, nyeste først, med motpart, utdrag og antall uleste.
 *
 * @return array[]
 */
function bv_meldinger_traader($user_id) {
    global $wpdb;

    $user_id   = (int) $user_id;
    if ($user_id <= 0 || !bv_meldinger_klar()) {
        return array();
    }
    $traader   = bv_meldinger_tabell_traader();
    $meldinger = bv_meldinger_tabell_meldinger();
    $deltakere = bv_meldinger_tabell_deltakere();

    $rader = $wpdb->get_results($wpdb->prepare(
        "SELECT t.*,
            (SELECT m.tekst FROM {$meldinger} m WHERE m.traad_id = t.id AND m.type = 'melding' ORDER BY m.opprettet DESC, m.id DESC LIMIT 1) AS siste_tekst,
            (SELECT m.avsender_id FROM {$meldinger} m WHERE m.traad_id = t.id AND m.type = 'melding' ORDER BY m.opprettet DESC, m.id DESC LIMIT 1) AS siste_avsender,
            (SELECT COUNT(*) FROM {$meldinger} m WHERE m.traad_id = t.id AND m.type = 'melding' AND m.avsender_id <> %d AND m.id > d.sist_lest_id) AS uleste
         FROM {$deltakere} d
         INNER JOIN {$traader} t ON t.id = d.traad_id
         WHERE d.user_id = %d AND d.skjult IS NULL AND d.forlatt IS NULL
         ORDER BY t.siste_melding DESC
         LIMIT 200",
        $user_id,
        $user_id
    ));

    $ut = array();
    foreach ((array) $rader as $rad) {
        $motpart = bv_meldinger_motpart($rad, $user_id);
        $andre   = bv_meldinger_andre_deltakere($rad, $user_id);
        $gruppe  = bv_meldinger_er_gruppe($rad);
        $ut[] = array(
            'traad_id'      => (int) $rad->id,
            'deltakere'     => $andre,
            'gruppe'        => $gruppe,
            // Navnet i listen: motparten, eller «Kari, Ola og Per» i samtaler med flere.
            'navn'          => $gruppe ? bv_meldinger_navneliste($andre) : bv_meldinger_navn($motpart),
            // Utdraget i samtaler med flere begynner med fornavnet til den som skrev sist.
            'siste_fornavn' => ($gruppe && $rad->siste_avsender && (int) $rad->siste_avsender !== $user_id) ? bv_meldinger_fornavn((int) $rad->siste_avsender) : '',
            'motpart_id'    => $motpart,
            'motpart_navn'  => bv_meldinger_navn($motpart),
            'motpart_foretak' => bv_meldinger_foretaksnavn($motpart),
            'utdrag'        => wp_html_excerpt((string) $rad->siste_tekst, 120, '…'),
            'siste_fra_meg' => (int) $rad->siste_avsender === $user_id,
            'siste_melding' => (string) $rad->siste_melding,
            'uleste'        => (int) $rad->uleste,
        );
    }
    return $ut;
}

/**
 * Meldingene i en tråd, eldste først. Type 'melding' eller 'forlatt' (systemlinje).
 *
 * @param int $traad_id
 * @param int $til_id Vis bare til og med denne meldingen (0 = alle). Brukes for
 *                    den som har forlatt: hen ser samtalen fram til hen gikk ut.
 * @return array[]
 */
function bv_meldinger_i_traad($traad_id, $til_id = 0) {
    global $wpdb;
    $tabell = bv_meldinger_tabell_meldinger();
    $rader  = $wpdb->get_results($wpdb->prepare(
        "SELECT * FROM {$tabell} WHERE traad_id = %d AND (%d = 0 OR id <= %d) ORDER BY opprettet ASC, id ASC",
        (int) $traad_id,
        (int) $til_id,
        (int) $til_id
    ));

    $ut = array();
    foreach ((array) $rader as $rad) {
        $ut[] = array(
            'id'          => (int) $rad->id,
            'type'        => isset($rad->type) ? (string) $rad->type : 'melding',
            'avsender_id' => (int) $rad->avsender_id,
            'avsender'    => bv_meldinger_navn($rad->avsender_id),
            'foretak'     => bv_meldinger_foretaksnavn($rad->avsender_id),
            'tekst'       => (string) $rad->tekst,
            'opprettet'   => (string) $rad->opprettet,
            'lest_dato'   => $rad->lest_dato ? (string) $rad->lest_dato : null,
            'gjelder_id'  => isset($rad->gjelder_id) ? (int) $rad->gjelder_id : 0,
        );
    }
    return $ut;
}

/**
 * Marker tråden som lest for brukeren (sist_lest_id = siste melding), og
 * tilhørende varsler. Lest-status er per deltaker.
 */
function bv_meldinger_marker_lest($user_id, $traad_id) {
    global $wpdb;
    if (!bv_meldinger_klar()) {
        return;
    }
    $tabell = bv_meldinger_tabell_meldinger();
    $wpdb->query($wpdb->prepare(
        "UPDATE " . bv_meldinger_tabell_deltakere() . "
         SET sist_lest_id = GREATEST(sist_lest_id, IFNULL((SELECT MAX(m.id) FROM {$tabell} m WHERE m.traad_id = %d), 0))
         WHERE traad_id = %d AND user_id = %d",
        (int) $traad_id,
        (int) $traad_id,
        (int) $user_id
    ));
    // Gammel kolonne lest_dato: holdes lik for en eventuell revert (gir mening bare mellom to).
    $wpdb->query($wpdb->prepare(
        "UPDATE {$tabell} SET lest_dato = %s WHERE traad_id = %d AND avsender_id <> %d AND lest_dato IS NULL",
        current_time('mysql', true),
        (int) $traad_id,
        (int) $user_id
    ));
    if (function_exists('bv_varsler_marker_lest')) {
        bv_varsler_marker_lest((int) $user_id, 'ny_melding', 'traad_id', (int) $traad_id);
    }
}

/**
 * Antall uleste meldinger totalt for brukeren (til menyen).
 */
function bv_meldinger_antall_uleste($user_id) {
    global $wpdb;
    $user_id = (int) $user_id;
    if ($user_id <= 0 || !bv_meldinger_klar()) {
        return 0;
    }
    $deltakere = bv_meldinger_tabell_deltakere();
    $meldinger = bv_meldinger_tabell_meldinger();
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$meldinger} m
         INNER JOIN {$deltakere} d ON d.traad_id = m.traad_id
         WHERE d.user_id = %d AND d.skjult IS NULL AND d.forlatt IS NULL
           AND m.avsender_id <> %d
           AND m.type = 'melding'
           AND m.id > d.sist_lest_id",
        $user_id,
        $user_id
    ));
}

/**
 * Lenke til en samtale på Min Side.
 */
function bv_meldinger_traad_url($traad_id) {
    return add_query_arg('id', (int) $traad_id, home_url('/min-side/meldinger/traad/'));
}

/**
 * Formater UTC-tid fra tabellen til norsk lokal tid.
 */
function bv_meldinger_tid($utc) {
    if (!$utc) {
        return '';
    }
    return get_date_from_gmt($utc, 'd.m.Y \k\l. H:i');
}

/* =========================================================================
 * RUNDE B: LANSERINGSBRYTER, STARTKNAPP, SØK OG SKJUL
 * ========================================================================= */

/**
 * Er lukkede meldinger lansert for alle? Fail-closed: bare strengen '1'.
 *     wp option update bimverdi_meldinger_lansert 1
 * Før lansering ser bare administratorer startknappene og «Ny lukket melding».
 */
function bv_meldinger_lansert() {
    return get_option('bimverdi_meldinger_lansert') === '1';
}

/**
 * Kan gjeldende besøkende se startknappene nå?
 */
function bv_meldinger_start_synlig() {
    return bv_meldinger_lansert() || current_user_can('manage_options');
}

/**
 * Kan denne brukeren starte en ny samtale? Samme bryter, men for en gitt
 * bruker (gjelder også REST og wp eval). Svar i eksisterende samtaler
 * er alltid tillatt.
 */
function bv_meldinger_kan_starte($user_id) {
    return bv_meldinger_lansert() || user_can((int) $user_id, 'manage_options');
}

/**
 * Lenke til «Ny lukket melding», valgfritt til bestemte mottakere.
 *
 * Én mottaker: ?til=ID (som i v3). Flere: til som liste, i valgt rekkefølge.
 *
 * @param int|int[] $mottaker_id
 * @param int       $gjelder_id
 * @param string    $sok Søketekst som skal stå i søkefeltet.
 */
function bv_meldinger_ny_url($mottaker_id = 0, $gjelder_id = 0, $sok = '') {
    $ids  = array_values(array_filter(array_map('intval', (array) $mottaker_id)));
    $args = array();
    if ($ids) {
        $args['til'] = count($ids) === 1 ? $ids[0] : $ids;
    }
    if ($gjelder_id) {
        $args['fra'] = (int) $gjelder_id;
    }
    if ($sok !== '') {
        $args['sok'] = $sok;
    }
    return add_query_arg(urlencode_deep($args), home_url('/min-side/meldinger/ny/'));
}

/**
 * Mottakerne fra ?til= eller ?til[]= (eller POST), renset: unike, > 0, ikke
 * brukeren selv, i valgt rekkefølge, maks 5.
 *
 * @param mixed $verdi
 * @param int   $bruker_id
 * @return int[]
 */
function bv_meldinger_les_mottakere($verdi, $bruker_id) {
    $ids = array();
    foreach ((array) $verdi as $id) {
        $id = (int) $id;
        if ($id > 0 && $id !== (int) $bruker_id && !in_array($id, $ids, true)) {
            $ids[] = $id;
        }
    }
    return array_slice($ids, 0, BIMVERDI_MELDINGER_MAKS_MOTTAKERE);
}

/**
 * Hva knappen «Send lukket melding» skal gjøre for avsender → mottaker.
 *
 * @return array ['tilstand' => 'skjult'|'logg_inn'|'blokk'|'skriv', 'url' => string]
 */
function bv_meldinger_knapp_tilstand($avsender_id, $mottaker_id, $gjelder_id = 0) {
    $gjelder_id  = (int) $gjelder_id;
    $avsender_id = (int) $avsender_id;
    $mottaker_id = (int) $mottaker_id;
    $skjult      = array('tilstand' => 'skjult', 'url' => '');

    if ($mottaker_id <= 0 || !bv_meldinger_start_synlig() || !bv_meldinger_klar()) {
        return $skjult;
    }

    // Kan mottakeren motta i det hele tatt? Ellers ingen knapp, uansett hvem som ser.
    if (!get_userdata($mottaker_id) || !bv_meldinger_kan_bruke($mottaker_id)) {
        return $skjult;
    }

    if ($avsender_id <= 0) {
        if (!bv_meldinger_tar_imot($mottaker_id)) {
            return $skjult;
        }
        return array(
            'tilstand' => 'logg_inn',
            'url'      => home_url('/logg-inn/?redirect_to=' . rawurlencode(bv_meldinger_ny_url($mottaker_id, $gjelder_id))),
        );
    }

    if ($avsender_id === $mottaker_id) {
        return $skjult;
    }

    // Krav 22: knappen vises, trykk gir blokk-meldingen (ny-siden viser blokk-veggen).
    if (!bv_meldinger_kan_bruke($avsender_id)) {
        return array('tilstand' => 'blokk', 'url' => bv_meldinger_ny_url($mottaker_id, $gjelder_id));
    }

    $traad = bv_meldinger_traad_for_par($avsender_id, $mottaker_id);
    if (!bv_meldinger_tar_imot($mottaker_id) && !($traad && bv_meldinger_har_skrevet_i($traad->id, $mottaker_id))) {
        return $skjult;
    }

    // Med flere mottakere åpner knappen alltid «Ny lukket melding» med personen
    // ferdig utfylt, så man kan legge til inntil 4 til. Finnes samtalen mellom
    // dere to, sier siden det og lenker til den (Bård 06.12.2026).
    // Uten flere mottakere: som i v3, rett til samtalen som finnes.
    return array(
        'tilstand' => 'skriv',
        'url'      => ($traad && !bv_meldinger_kan_flere($avsender_id))
            ? ($gjelder_id ? add_query_arg('fra', $gjelder_id, bv_meldinger_traad_url($traad->id)) : bv_meldinger_traad_url($traad->id)) . '#svar'
            : bv_meldinger_ny_url($mottaker_id, $gjelder_id),
    );
}

/**
 * Søk etter mottakere på navn eller foretaksnavn.
 *
 * Bare brukere med foretakskobling som tar imot meldinger. Aldri e-post i
 * søk eller treff. Avsender må selv ha foretakskobling.
 *
 * @param int    $avsender_id
 * @param string $sok
 * @param int[]  $utelat Allerede valgte mottakere, som ikke skal vises.
 * @return array[] [['id','navn','foretak'], …] maks 20, sortert på navn.
 */
function bv_meldinger_sok_mottakere($avsender_id, $sok, array $utelat = array()) {
    $avsender_id = (int) $avsender_id;
    $utelat      = array_map('intval', $utelat);
    $sok         = trim(sanitize_text_field((string) $sok));

    if (!bv_meldinger_kan_bruke($avsender_id) || mb_strlen($sok, 'UTF-8') < 2) {
        return array();
    }
    $sok = mb_substr($sok, 0, 60, 'UTF-8');

    $kandidater = array(); // user_id => foretak_id som må stemme (0 = hvilket som helst)

    // 1) Visningsnavn.
    foreach (get_users(array(
        'search'         => '*' . $sok . '*',
        'search_columns' => array('display_name'),
        'fields'         => 'ID',
        'number'         => 60,
    )) as $id) {
        $kandidater[(int) $id] = 0;
    }

    // 2) Fornavn / etternavn.
    foreach (get_users(array(
        'meta_query' => array(
            'relation' => 'OR',
            array('key' => 'first_name', 'value' => $sok, 'compare' => 'LIKE'),
            array('key' => 'last_name', 'value' => $sok, 'compare' => 'LIKE'),
        ),
        'fields'     => 'ID',
        'number'     => 60,
    )) as $id) {
        $kandidater[(int) $id] = 0;
    }

    // 3) Foretaksnavn → brukere koblet til de foretakene.
    $foretak_ids = get_posts(array(
        'post_type'      => 'foretak',
        'post_status'    => array('publish', 'pending', 'draft'),
        's'              => $sok,
        'search_columns' => array('post_title'), // Bare foretaksnavnet, ikke beskrivelsen.
        'fields'         => 'ids',
        'posts_per_page' => 20,
        'no_found_rows'  => true,
    ));
    if ($foretak_ids) {
        $meta = array('relation' => 'OR');
        foreach (array('bimverdi_company_id', 'bim_verdi_company_id', 'tilknyttet_foretak') as $nokkel) {
            $meta[] = array('key' => $nokkel, 'value' => array_map('strval', $foretak_ids), 'compare' => 'IN');
        }
        foreach (get_users(array('meta_query' => $meta, 'fields' => 'ID', 'number' => 100)) as $id) {
            if (!isset($kandidater[(int) $id])) {
                $kandidater[(int) $id] = -1; // må faktisk tilhøre et av foretakene
            }
        }
    }

    $treff = array();
    foreach ($kandidater as $id => $krav) {
        if ($id === $avsender_id || in_array($id, $utelat, true) || !bv_meldinger_kan_bruke($id) || !bv_meldinger_tar_imot($id)) {
            continue;
        }
        $foretak_id = function_exists('bimverdi_resolve_user_foretak_id') ? (int) bimverdi_resolve_user_foretak_id($id) : 0;
        if ($krav === -1 && !in_array($foretak_id, array_map('intval', $foretak_ids), true)) {
            continue;
        }
        $treff[] = array(
            'id'      => $id,
            'navn'    => bv_meldinger_navn($id),
            // Rå tekst (get_the_title gir HTML-entiteter, f.eks. tankestrek som tallkode). Escapes ved utskrift.
            'foretak' => $foretak_id ? html_entity_decode((string) get_the_title($foretak_id), ENT_QUOTES, 'UTF-8') : '',
        );
    }

    usort($treff, function ($a, $b) {
        return strcasecmp($a['navn'], $b['navn']);
    });

    return array_slice($treff, 0, 20);
}

/**
 * Skjul en samtale i egen innboks (krav 31 v2). Motparten berøres ikke.
 *
 * @return true|WP_Error
 */
function bv_meldinger_skjul($user_id, $traad_id) {
    global $wpdb;
    $traad = bv_meldinger_hent_traad($traad_id);
    if (!bv_meldinger_er_deltaker($traad, $user_id)) {
        return bv_meldinger_feil('fant_ikke_traad', 404);
    }
    $na = current_time('mysql', true);
    $wpdb->query($wpdb->prepare(
        "UPDATE " . bv_meldinger_tabell_deltakere() . " SET skjult = %s WHERE traad_id = %d AND user_id = %d",
        $na,
        (int) $traad->id,
        (int) $user_id
    ));
    // Gamle kolonner skjult_a/skjult_b: holdes like for en eventuell revert.
    if ((int) $traad->deltaker_a === (int) $user_id || (int) $traad->deltaker_b === (int) $user_id) {
        $kolonne = ((int) $traad->deltaker_a === (int) $user_id) ? 'skjult_a' : 'skjult_b';
        $wpdb->query($wpdb->prepare(
            "UPDATE " . bv_meldinger_tabell_traader() . " SET {$kolonne} = %s WHERE id = %d",
            $na,
            (int) $traad->id
        ));
    }
    bv_meldinger_marker_lest((int) $user_id, (int) $traad->id);
    return true;
}

/* =========================================================================
 * OPPRYDDING (krav 31, avklart 21.11.2026, står i personvernerklæringen)
 *
 *   - Samtaler alle deltakerne har skjult eller forlatt, slettes 30 dager
 *     etter at den siste gjorde det.
 *   - Alle samtaler slettes senest 3 år etter siste melding.
 *
 * Sletter tråd, deltakere, meldinger og tilhørende 'ny_melding'-varsler for godt.
 * Kjøres daglig via WP-cron. Tørrkjøring: wp eval 'print_r(bv_meldinger_opprydding(true));'
 * ========================================================================= */

const BIMVERDI_MELDINGER_SKJULT_DAGER = 30;
const BIMVERDI_MELDINGER_MAKS_AAR     = 3;

/**
 * Finn og slett utløpte samtaler.
 *
 * @param bool $torr true = bare tell, slett ingenting.
 * @return array{traader:int, meldinger:int, varsler:int, torr:bool}
 */
function bv_meldinger_opprydding($torr = false) {
    global $wpdb;
    $resultat = array('traader' => 0, 'meldinger' => 0, 'varsler' => 0, 'torr' => (bool) $torr);
    if (!bv_meldinger_klar()) {
        return $resultat;
    }

    $traader   = bv_meldinger_tabell_traader();
    $meldinger = bv_meldinger_tabell_meldinger();
    $deltakere = bv_meldinger_tabell_deltakere();
    $na        = time();
    $skjult_grense = gmdate('Y-m-d H:i:s', $na - BIMVERDI_MELDINGER_SKJULT_DAGER * DAY_IN_SECONDS);
    $alder_grense  = gmdate('Y-m-d H:i:s', strtotime('-' . BIMVERDI_MELDINGER_MAKS_AAR . ' years', $na));

    // Ute av innboksen for alle = hver deltaker har skjult (skjult) eller forlatt (forlatt).
    $ider = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
        "SELECT t.id FROM {$traader} t
         WHERE t.siste_melding < %s
            OR t.id IN (
                SELECT d.traad_id FROM {$deltakere} d
                GROUP BY d.traad_id
                HAVING SUM(d.skjult IS NULL AND d.forlatt IS NULL) = 0
                   AND MAX(COALESCE(d.forlatt, d.skjult)) < %s
            )
         LIMIT 1000",
        $alder_grense,
        $skjult_grense
    )));

    $resultat['traader'] = count($ider);
    if (!$ider) {
        return $resultat;
    }

    $liste = implode(',', $ider); // Bare heltall fra databasen.
    $resultat['meldinger'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$meldinger} WHERE traad_id IN ({$liste})");

    // Varsler: payload starter alltid med traad_id (se bv_meldinger_send).
    $varsel_tabell = function_exists('bv_varsler_tabell') ? bv_varsler_tabell() : '';
    $varsel_vilkar = array();
    foreach ($ider as $id) {
        $varsel_vilkar[] = $wpdb->prepare('payload LIKE %s', '{"traad_id":' . $id . ',%');
    }
    $varsel_where = "type = 'ny_melding' AND (" . implode(' OR ', $varsel_vilkar) . ')';
    if ($varsel_tabell !== '') {
        $resultat['varsler'] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$varsel_tabell} WHERE {$varsel_where}");
    }

    if ($torr) {
        return $resultat;
    }

    $wpdb->query("DELETE FROM {$meldinger} WHERE traad_id IN ({$liste})");
    if ($varsel_tabell !== '') {
        $wpdb->query("DELETE FROM {$varsel_tabell} WHERE {$varsel_where}");
    }
    $wpdb->query("DELETE FROM {$deltakere} WHERE traad_id IN ({$liste})");
    $wpdb->query("DELETE FROM {$traader} WHERE id IN ({$liste})");

    error_log(sprintf(
        '[bv-meldinger] Opprydding: slettet %d samtaler, %d meldinger, %d varsler.',
        $resultat['traader'], $resultat['meldinger'], $resultat['varsler']
    ));
    return $resultat;
}

add_action('bv_meldinger_opprydding', function () {
    bv_meldinger_opprydding(false);
});

add_action('init', function () {
    if (!wp_next_scheduled('bv_meldinger_opprydding')) {
        wp_schedule_event(strtotime('tomorrow 02:30 UTC'), 'daily', 'bv_meldinger_opprydding');
    }
}, 20);

/* =========================================================================
 * E-POST (B-030, bak fail-closed gate)
 * ========================================================================= */

function bv_meldinger_epost_gate_apen() {
    return get_option('bimverdi_meldinger_epost_apen') === '1';
}

/**
 * Send e-postvarsel om ny melding. Uten meldingstekst (krav 31).
 * Maks én e-post per samtale og mottaker per 30 min.
 *
 * @param int $mottaker_id
 * @param int $avsender_id
 * @param int $traad_id
 * @param int $gjelder_id
 * @param int $antall_andre Hvor mange andre som også fikk meldingen (0 = samtale mellom to).
 * @return bool Sendt.
 */
function bv_meldinger_epost($mottaker_id, $avsender_id, $traad_id, $gjelder_id = 0, $antall_andre = 0) {
    $mottaker = get_userdata($mottaker_id);
    if (!$mottaker || !is_email($mottaker->user_email)) {
        return false;
    }

    if (!bv_meldinger_epost_gate_apen() && !user_can($mottaker, 'manage_options')) {
        error_log(sprintf('[bv-meldinger] GATE LÅST: hoppet over e-post til bruker %d (tråd %d).', $mottaker_id, $traad_id));
        return false;
    }

    // Pause per samtale og mottaker: sist_varslet i deltakertabellen. Den gamle
    // transienten sjekkes også, så overgangen ikke gir en ekstra e-post.
    global $wpdb;
    $deltaker = bv_meldinger_deltaker($traad_id, $mottaker_id);
    $grense   = gmdate('Y-m-d H:i:s', time() - BIMVERDI_MELDINGER_EPOST_PAUSE);
    if (($deltaker && $deltaker->sist_varslet !== null && $deltaker->sist_varslet > $grense)
        || get_transient('bv_meld_epost_' . (int) $traad_id . '_' . (int) $mottaker_id)) {
        error_log(sprintf('[bv-meldinger] PAUSE: e-post til bruker %d for tråd %d sendt siste 30 min.', $mottaker_id, $traad_id));
        return false;
    }

    if (!function_exists('bimverdi_epost_dokument')) {
        error_log('[bv-meldinger] FEILET: bimverdi_epost_dokument() mangler.');
        return false;
    }

    // Avsendernavn er brukerstyrt: fjern linjeskift i emnet (header-injection).
    $navn    = trim(preg_replace('/[\r\n]+/', ' ', html_entity_decode(bv_meldinger_navn($avsender_id), ENT_QUOTES, 'UTF-8')));
    $foretak = bv_meldinger_foretaksnavn($avsender_id);
    $emne    = sprintf('Ny lukket melding fra %s på bimverdi.no', $navn);

    $fra = $foretak !== ''
        ? sprintf('%s i %s', esc_html($navn), esc_html($foretak))
        : esc_html($navn);

    $innhold = '<p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.6;">Hei ' . esc_html(bv_meldinger_navn($mottaker_id)) . ',</p>'
        . '<p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.6;">Du har fått en lukket melding fra ' . $fra
        . ((int) $antall_andre > 0
            ? ', sendt til deg og ' . ((int) $antall_andre === 1 ? '1 annen' : (int) $antall_andre . ' andre')
            : '')
        . '. Les og svar på Min Side.</p>';

    // Siden meldingen ble startet fra (bare tittel og lenke, aldri meldingsteksten).
    $gjelder = bv_meldinger_gjelder($gjelder_id);
    if ($gjelder) {
        $innhold .= '<p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.6;">Gjelder: '
            . '<a href="' . esc_url($gjelder['url']) . '" style="color: #1A1A1A;">' . esc_html($gjelder['tittel']) . '</a></p>';
    }

    $footer = '<p style="margin: 0;">Du får denne e-posten fordi noen sendte deg en lukket melding på bimverdi.no. '
        . 'Vil du ikke ta imot nye samtaler, kan du slå det av på '
        . '<a href="' . esc_url(home_url('/min-side/profil/rediger/')) . '" style="color: #6B6B6B;">profilen din</a>.</p>';

    $html = bimverdi_epost_dokument(array(
        'tittel'    => $emne,
        'innhold'   => $innhold,
        'cta_url'   => bv_meldinger_traad_url($traad_id),
        'cta_tekst' => 'Les meldingen',
        'footer'    => $footer,
    ));

    $ok = wp_mail($mottaker->user_email, $emne, $html, array('Content-Type: text/html; charset=UTF-8'));

    if ($ok) {
        $wpdb->query($wpdb->prepare(
            "UPDATE " . bv_meldinger_tabell_deltakere() . " SET sist_varslet = %s WHERE traad_id = %d AND user_id = %d",
            current_time('mysql', true),
            (int) $traad_id,
            (int) $mottaker_id
        ));
        error_log(sprintf('[bv-meldinger] SENDT e-post til bruker %d for tråd %d.', $mottaker_id, $traad_id));
    } else {
        error_log(sprintf('[bv-meldinger] FEILET e-post til bruker %d for tråd %d — meldingen er lagret uansett.', $mottaker_id, $traad_id));
    }
    return $ok;
}

/* =========================================================================
 * REST: bimverdi/v1/meldinger
 * ========================================================================= */

add_action('rest_api_init', function () {
    $innlogget = function () {
        return is_user_logged_in()
            ? true
            : new WP_Error('rest_forbidden', bv_meldinger_feiltekst('ikke_innlogget'), array('status' => 401));
    };

    register_rest_route('bimverdi/v1', '/meldinger', array(
        array(
            'methods'             => 'GET',
            'permission_callback' => $innlogget,
            'callback'            => function () {
                if (!bv_meldinger_klar()) {
                    return bv_meldinger_feil('ikke_klar', 503);
                }
                return rest_ensure_response(bv_meldinger_traader(get_current_user_id()));
            },
        ),
        array(
            'methods'             => 'POST',
            'permission_callback' => $innlogget,
            'args'                => array(
                // 1–5 mottakere. mottaker_id (én) virker fortsatt, som i v3.
                'mottakere'   => array('required' => false, 'type' => 'array', 'items' => array('type' => 'integer')),
                'mottaker_id' => array('required' => false, 'type' => 'integer'),
                'tekst'       => array('required' => true, 'type' => 'string'),
            ),
            'callback'            => function (WP_REST_Request $req) {
                $mottakere = $req['mottakere'] !== null
                    ? array_map('intval', (array) $req['mottakere'])
                    : ($req['mottaker_id'] ? array((int) $req['mottaker_id']) : array());
                $res = bv_meldinger_send_til(get_current_user_id(), $mottakere, (string) $req['tekst']);
                return is_wp_error($res) ? $res : new WP_REST_Response($res, 201);
            },
        ),
    ));

    register_rest_route('bimverdi/v1', '/meldinger/mottakere', array(
        'methods'             => 'GET',
        'permission_callback' => $innlogget,
        'args'                => array(
            'sok'    => array('required' => true, 'type' => 'string'),
            'utelat' => array('required' => false, 'type' => 'array', 'items' => array('type' => 'integer'), 'default' => array()),
        ),
        'callback'            => function (WP_REST_Request $req) {
            $bruker = get_current_user_id();
            if (!bv_meldinger_kan_starte($bruker)) {
                return bv_meldinger_feil('ikke_lansert', 403);
            }
            return rest_ensure_response(bv_meldinger_sok_mottakere($bruker, (string) $req['sok'], (array) $req['utelat']));
        },
    ));

    register_rest_route('bimverdi/v1', '/meldinger/(?P<id>\d+)/forlat', array(
        'methods'             => 'POST',
        'permission_callback' => $innlogget,
        'callback'            => function (WP_REST_Request $req) {
            $res = bv_meldinger_forlat(get_current_user_id(), (int) $req['id']);
            return is_wp_error($res) ? $res : rest_ensure_response(array('forlatt' => true));
        },
    ));

    register_rest_route('bimverdi/v1', '/meldinger/(?P<id>\d+)/skjul', array(
        'methods'             => 'POST',
        'permission_callback' => $innlogget,
        'callback'            => function (WP_REST_Request $req) {
            $res = bv_meldinger_skjul(get_current_user_id(), (int) $req['id']);
            return is_wp_error($res) ? $res : rest_ensure_response(array('skjult' => true));
        },
    ));

    register_rest_route('bimverdi/v1', '/meldinger/uleste', array(
        'methods'             => 'GET',
        'permission_callback' => $innlogget,
        'callback'            => function () {
            return rest_ensure_response(array('uleste' => bv_meldinger_antall_uleste(get_current_user_id())));
        },
    ));

    register_rest_route('bimverdi/v1', '/meldinger/(?P<id>\d+)', array(
        array(
            'methods'             => 'GET',
            'permission_callback' => $innlogget,
            'callback'            => function (WP_REST_Request $req) {
                $bruker = get_current_user_id();
                if (!bv_meldinger_klar()) {
                    return bv_meldinger_feil('ikke_klar', 503);
                }
                $traad  = bv_meldinger_hent_traad((int) $req['id']);
                if (!bv_meldinger_er_deltaker($traad, $bruker)) {
                    return bv_meldinger_feil('fant_ikke_traad', 404);
                }
                bv_meldinger_marker_lest($bruker, (int) $traad->id);
                $motpart = bv_meldinger_motpart($traad, $bruker);
                $meg     = bv_meldinger_deltaker((int) $traad->id, $bruker);
                $deltakere = array();
                foreach (bv_meldinger_deltakere((int) $traad->id) as $rad) {
                    if ((int) $rad->user_id === $bruker) {
                        continue;
                    }
                    $deltakere[] = array(
                        'id'      => (int) $rad->user_id,
                        'navn'    => bv_meldinger_navn((int) $rad->user_id),
                        'foretak' => bv_meldinger_foretaksnavn((int) $rad->user_id),
                        'forlatt' => $rad->forlatt !== null,
                    );
                }
                return rest_ensure_response(array(
                    'traad_id'        => (int) $traad->id,
                    'gruppe'          => bv_meldinger_er_gruppe($traad),
                    'deltakere'       => $deltakere,
                    'forlatt'         => $meg->forlatt !== null,
                    'kan_skrive'      => !is_wp_error(bv_kan_skrive_i_traad($bruker, $traad)),
                    'motpart_id'      => $motpart,
                    'motpart_navn'    => bv_meldinger_navn($motpart),
                    'motpart_foretak' => bv_meldinger_foretaksnavn($motpart),
                    'meldinger'       => bv_meldinger_i_traad((int) $traad->id, (int) $meg->forlatt_melding_id),
                ));
            },
        ),
        array(
            'methods'             => 'POST',
            'permission_callback' => $innlogget,
            'args'                => array(
                'tekst' => array('required' => true, 'type' => 'string'),
            ),
            'callback'            => function (WP_REST_Request $req) {
                $res = bv_meldinger_svar(get_current_user_id(), (int) $req['id'], (string) $req['tekst']);
                return is_wp_error($res) ? $res : new WP_REST_Response($res, 201);
            },
        ),
    ));
});

/* =========================================================================
 * SKJEMA (svar fra samtalesiden, og innstillingen på profilen)
 * ========================================================================= */

/**
 * Svarskjemaet på /min-side/meldinger/traad/ poster hit (vanlig POST, ingen JS).
 * Ved feil beholdes teksten i et kortlivet utkast og vises igjen i feltet.
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['bv_melding_svar'])) {
        return;
    }

    $traad_id = (int) ($_POST['traad_id'] ?? 0);
    $tilbake  = bv_meldinger_traad_url($traad_id);
    if (!empty($_POST['gjelder'])) {
        $tilbake = add_query_arg('fra', (int) $_POST['gjelder'], $tilbake);
    }

    if (!is_user_logged_in()) {
        wp_safe_redirect(home_url('/logg-inn/'));
        exit;
    }
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bv_melding_svar_' . $traad_id)) {
        wp_safe_redirect(add_query_arg('bv_feil', 'utlopt', $tilbake));
        exit;
    }

    $bruker = get_current_user_id();
    $res    = bv_meldinger_svar($bruker, $traad_id, $_POST['tekst'] ?? '', (int) ($_POST['gjelder'] ?? 0));

    if (is_wp_error($res)) {
        set_transient('bv_meld_utkast_' . $bruker . '_' . $traad_id, wp_unslash((string) ($_POST['tekst'] ?? '')), 10 * MINUTE_IN_SECONDS);
        $kode = str_replace('bv_melding_', '', $res->get_error_code());
        wp_safe_redirect(add_query_arg('bv_feil', rawurlencode($kode), $tilbake));
        exit;
    }

    delete_transient('bv_meld_utkast_' . $bruker . '_' . $traad_id);
    wp_safe_redirect(add_query_arg('sendt', '1', $tilbake) . '#siste');
    exit;
});

/**
 * «Ny lukket melding» med «Til»-felt (til[] = 1–5 mottakere) poster hit.
 * Ved feil: tilbake til skjemaet med de samme mottakerne, feilet[] markerer
 * dem som ikke kan nås, og teksten står igjen.
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['bv_melding_ny']) || !isset($_POST['til']) || !is_array($_POST['til'])) {
        return;
    }

    $bruker     = get_current_user_id();
    $mottakere  = bv_meldinger_les_mottakere(wp_unslash($_POST['til']), $bruker);
    $gjelder_id = (int) ($_POST['gjelder'] ?? 0);
    $tilbake    = bv_meldinger_ny_url($mottakere, $gjelder_id);

    if (!is_user_logged_in()) {
        wp_safe_redirect(home_url('/logg-inn/?redirect_to=' . rawurlencode($tilbake)));
        exit;
    }
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bv_melding_ny')) {
        wp_safe_redirect(add_query_arg('bv_feil', 'utlopt', $tilbake));
        exit;
    }

    // Flere enn 3 eller samme person to ganger kan bare komme fra en manipulert forespørsel.
    $ra = array_map('intval', (array) wp_unslash($_POST['til']));
    $res = (count($ra) > BIMVERDI_MELDINGER_MAKS_MOTTAKERE || count($ra) !== count(array_unique($ra)))
        ? bv_meldinger_feil(count($ra) > BIMVERDI_MELDINGER_MAKS_MOTTAKERE ? 'for_mange_mottakere' : 'dobbel', 400)
        : bv_meldinger_send_til($bruker, $mottakere, $_POST['tekst'] ?? '', $gjelder_id);

    $utkast_nokkel = 'bv_meld_utkast_ny_' . $bruker . '_' . bv_meldinger_nokkel($mottakere);
    if (is_wp_error($res)) {
        set_transient($utkast_nokkel, wp_unslash((string) ($_POST['tekst'] ?? '')), 10 * MINUTE_IN_SECONDS);
        $kode = str_replace('bv_melding_', '', $res->get_error_code());
        $url  = add_query_arg('bv_feil', rawurlencode($kode), $tilbake);
        $data = $res->get_error_data();
        if (!empty($data['feilet'])) {
            $url = add_query_arg('feilet', implode(',', array_map('intval', $data['feilet'])), $url);
        }
        wp_safe_redirect($url);
        exit;
    }

    delete_transient($utkast_nokkel);
    wp_safe_redirect(add_query_arg('sendt', '1', bv_meldinger_traad_url($res['traad_id'])) . '#siste');
    exit;
});

/**
 * «Ny lukket melding» til én mottaker (/min-side/meldinger/ny/?til=ID, v3-skjemaet) poster hit.
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['bv_melding_ny']) || (isset($_POST['til']) && is_array($_POST['til']))) {
        return;
    }

    $mottaker_id = (int) ($_POST['til'] ?? 0);
    $tilbake     = bv_meldinger_ny_url($mottaker_id, (int) ($_POST['gjelder'] ?? 0));

    if (!is_user_logged_in()) {
        wp_safe_redirect(home_url('/logg-inn/?redirect_to=' . rawurlencode($tilbake)));
        exit;
    }
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bv_melding_ny_' . $mottaker_id)) {
        wp_safe_redirect(add_query_arg('bv_feil', 'utlopt', $tilbake));
        exit;
    }

    $bruker = get_current_user_id();
    $res    = bv_meldinger_send($bruker, $mottaker_id, $_POST['tekst'] ?? '', (int) ($_POST['gjelder'] ?? 0));

    if (is_wp_error($res)) {
        set_transient('bv_meld_utkast_ny_' . $bruker . '_' . $mottaker_id, wp_unslash((string) ($_POST['tekst'] ?? '')), 10 * MINUTE_IN_SECONDS);
        $kode = str_replace('bv_melding_', '', $res->get_error_code());
        wp_safe_redirect(add_query_arg('bv_feil', rawurlencode($kode), $tilbake));
        exit;
    }

    delete_transient('bv_meld_utkast_ny_' . $bruker . '_' . $mottaker_id);
    wp_safe_redirect(add_query_arg('sendt', '1', bv_meldinger_traad_url($res['traad_id'])) . '#siste');
    exit;
});

/**
 * Bekreftet «Skjul samtale» poster hit.
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['bv_melding_skjul'])) {
        return;
    }
    $traad_id = (int) ($_POST['traad_id'] ?? 0);
    if (!is_user_logged_in()) {
        wp_safe_redirect(home_url('/logg-inn/'));
        exit;
    }
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bv_melding_skjul_' . $traad_id)) {
        wp_safe_redirect(add_query_arg('bv_feil', 'utlopt', bv_meldinger_traad_url($traad_id)));
        exit;
    }
    $res = bv_meldinger_skjul(get_current_user_id(), $traad_id);
    $url = home_url('/min-side/meldinger/');
    wp_safe_redirect(is_wp_error($res) ? $url : add_query_arg('skjult', '1', $url));
    exit;
});

/**
 * Bekreftet «Forlat samtalen» poster hit (krav 31 v4).
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || empty($_POST['bv_melding_forlat'])) {
        return;
    }
    $traad_id = (int) ($_POST['traad_id'] ?? 0);
    if (!is_user_logged_in()) {
        wp_safe_redirect(home_url('/logg-inn/'));
        exit;
    }
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bv_melding_forlat_' . $traad_id)) {
        wp_safe_redirect(add_query_arg('bv_feil', 'utlopt', bv_meldinger_traad_url($traad_id)));
        exit;
    }
    $res = bv_meldinger_forlat(get_current_user_id(), $traad_id);
    $url = home_url('/min-side/meldinger/');
    wp_safe_redirect(is_wp_error($res) ? $url : add_query_arg('forlatt', '1', $url));
    exit;
});

/**
 * /min-side/meldinger/ny/?til=ID: finnes samtalen allerede, gå rett til den.
 * Bare uten flere mottakere (v3). Med flere viser ny-siden en lenke i stedet.
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || get_query_var('minside_route') !== 'meldinger/ny'
        || empty($_GET['til'])
        || is_array($_GET['til'])
        || isset($_GET['bv_feil'])
        || !is_user_logged_in()
        || bv_meldinger_kan_flere(get_current_user_id())) {
        return;
    }
    $bruker = get_current_user_id();
    $traad  = bv_meldinger_traad_for_par($bruker, (int) $_GET['til']);
    if ($traad && (int) $_GET['til'] !== $bruker) {
        wp_safe_redirect((empty($_GET['fra']) ? bv_meldinger_traad_url($traad->id) : add_query_arg('fra', (int) $_GET['fra'], bv_meldinger_traad_url($traad->id))) . '#svar');
        exit;
    }
});

/**
 * Pilot/prosjekt-sider (plugin bv-pilot-prosjekt, bare på serveren): knapp
 * «Send lukket melding» til den som registrerte prosjektet (post_author),
 * rett under linjen «Registrert av …». Pluginen skriver innholdet via
 * the_content (prioritet 10). Vi legger knappen inn etterpå, så pluginen
 * ikke må endres.
 */
add_filter('the_content', function ($innhold) {
    if (!is_singular('bv_pilot_prosjekt') || !in_the_loop() || !is_main_query()
        || strpos($innhold, 'class="bvp-meta"') === false) {
        return $innhold;
    }
    $mottaker = (int) get_post_field('post_author', get_queried_object_id());
    ob_start();
    get_template_part('parts/components/lukket-melding-knapp', null, ['mottaker_id' => $mottaker]);
    $knapp = trim((string) ob_get_clean());
    if ($knapp === '') {
        return $innhold;
    }
    return (string) preg_replace(
        '#(<p class="bvp-meta">.*?</p>)#s',
        '$1<div class="bvp-lukket-melding" style="margin:-4px 0 16px;">' . str_replace(['\\', '$'], ['\\\\', '\\$'], $knapp) . '</div>',
        $innhold,
        1
    );
}, 20);

/**
 * Begreper (ordlista): meldingsfeltet på pilot/prosjekt-sider er en «åpen
 * melding» (alle med tilgang leser), ikke en lukket melding. Pluginen
 * bv-pilot-prosjekt (bare på serveren) har faste tekster, så de byttes her.
 */
add_filter('the_content', function ($innhold) {
    if (strpos($innhold, 'id="bvp-meldinger"') === false) {
        return $innhold;
    }
    return strtr($innhold, array(
        '<h3 class="bvp-section__title">Meldinger' => '<h3 class="bvp-section__title">Åpne meldinger',
        'Dialog om denne registreringen. Alle som har tilgang til den, kan lese og skrive her.'
            => 'Åpne meldinger om denne registreringen. Alle som har tilgang til den, kan lese og skrive her. Vil du skrive til bare én person, bruk «Send lukket melding».',
        'Ingen meldinger ennå.'                     => 'Ingen åpne meldinger ennå.',
        'for="bvp-melding-tekst">Ny melding</label>' => 'for="bvp-melding-tekst">Ny åpen melding</label>',
        'class="bvp-button">Send melding</button>'  => 'class="bvp-button">Send åpen melding</button>',
    ));
}, 30);

// E-posten fra samme felt (BVP_Mail::notify_melding).
add_filter('wp_mail', function ($args) {
    $emne = isset($args['subject']) ? (string) $args['subject'] : '';
    if (strpos($emne, '[BIM Verdi] Ny melding: ') === 0) {
        $args['subject'] = '[BIM Verdi] Ny åpen melding: ' . substr($emne, strlen('[BIM Verdi] Ny melding: '));
        if (isset($args['message']) && is_string($args['message'])) {
            $args['message'] = preg_replace('/ har skrevet en melding om /u', ' har skrevet en åpen melding om ', $args['message'], 1);
        }
    }
    return $args;
});

/**
 * Første setning i blokk-veggen (krav 22) for lukkede meldinger.
 */
function bv_meldinger_vegg_tekst() {
    return __('Du må være koblet til et foretak for å sende og motta lukkede meldinger.', 'bimverdi');
}

/**
 * Krav 22 «tilbake til oppgaven»: bruker uten foretakskobling på en meldingsside
 * får blokk-veggen. Husk adressen før headeren tegnes (sesjonen må startes før
 * utskrift), så foretakskoblingen sender brukeren rett tilbake hit.
 */
add_action('template_redirect', function () {
    $rute = (string) get_query_var('minside_route');
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || !in_array($rute, array('meldinger', 'meldinger/ny', 'meldinger/traad'), true)
        || !is_user_logged_in()
        || bv_meldinger_kan_bruke(get_current_user_id())
        || !function_exists('bimverdi_remember_pending_oppgave')) {
        return;
    }
    $url = function_exists('bimverdi_minside_gjeldende_url')
        ? bimverdi_minside_gjeldende_url()
        : home_url('/min-side/' . $rute . '/');
    bimverdi_remember_pending_oppgave(array(
        'url'     => remove_query_arg(array('bv_feil', 'sendt', 'foretak_koblet'), $url),
        'label'   => 'lukket melding',
        'context' => array('type' => 'lukket_melding', 'vegg_tekst' => bv_meldinger_vegg_tekst()),
    ));
}, 9);

/**
 * Marker samtalen som lest før headeren tegnes, så ulest-tallet i menyen
 * stemmer allerede på samme sidevisning.
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
        || get_query_var('minside_route') !== 'meldinger/traad'
        || empty($_GET['id'])
        || !is_user_logged_in()) {
        return;
    }
    $bruker = get_current_user_id();
    $traad  = bv_meldinger_hent_traad((int) $_GET['id']);
    if (bv_meldinger_er_deltaker($traad, $bruker)) {
        bv_meldinger_marker_lest($bruker, (int) $traad->id);
    }
});

/**
 * «Ta imot meldinger» på /min-side/profil/rediger/. Kjøres før profilskjemaets
 * egen handler (bimverdi-profile-edit.php, prioritet 10), som avslutter med redirect.
 * Skjulefeltet bv_meldinger_innstilling viser at avkrysningen var med i skjemaet,
 * slik at en tom avkrysning betyr «av» og ikke «feltet manglet».
 */
add_action('template_redirect', function () {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
        || !isset($_POST['bimverdi_edit_profile'], $_POST['bv_meldinger_innstilling'])
        || !is_user_logged_in()
        || !wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bimverdi_edit_profile')) {
        return;
    }
    update_user_meta(get_current_user_id(), 'bv_ta_imot_meldinger', empty($_POST['bv_ta_imot_meldinger']) ? '0' : '1');
}, 5);

/**
 * Samme valg på brukerprofilen i wp-admin, så admin kan slå det av for
 * brukere som ikke er personer, f.eks. «KI-agenten busyBIM» (Bård 10.12.2026).
 * Av = ingen «Send lukket melding»-knapp til brukeren noe sted.
 */
add_action('edit_user_profile', 'bv_meldinger_admin_profilfelt');
add_action('show_user_profile', 'bv_meldinger_admin_profilfelt');
function bv_meldinger_admin_profilfelt($user) {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <h2>Lukkede meldinger</h2>
    <table class="form-table" role="presentation">
        <tr>
            <th scope="row">Ta imot lukkede meldinger</th>
            <td>
                <input type="hidden" name="bv_meldinger_admin_innstilling" value="1">
                <label>
                    <input type="checkbox" name="bv_ta_imot_meldinger" value="1" <?php checked(bv_meldinger_tar_imot($user->ID)); ?>>
                    Vis «Send lukket melding» til denne brukeren
                </label>
                <p class="description">Slå av for brukere som ikke er personer, f.eks. KI-agenter.</p>
            </td>
        </tr>
    </table>
    <?php
}

add_action('edit_user_profile_update', 'bv_meldinger_admin_profilfelt_lagre');
add_action('personal_options_update', 'bv_meldinger_admin_profilfelt_lagre');
function bv_meldinger_admin_profilfelt_lagre($user_id) {
    // WordPress har allerede sjekket nonce (update-user_{id}) før disse hookene.
    if (!current_user_can('manage_options') || !current_user_can('edit_user', $user_id)
        || !isset($_POST['bv_meldinger_admin_innstilling'])) {
        return;
    }
    update_user_meta((int) $user_id, 'bv_ta_imot_meldinger', empty($_POST['bv_ta_imot_meldinger']) ? '0' : '1');
}
