<?php
/**
 * Kilderepository for BAE Kalender.
 *
 * Hver "kilde" representerer en organisasjon/aktør som publiserer arrangementer
 * innen bygg, anlegg og eiendom. Hver kilde kan valgfritt ha en iCal-URL –
 * når den er satt, henter pluginen events derfra og viser dem i kalenderen.
 *
 * Klassen heter fremdeles BAE_Kalender_Feed_Repository for å beholde
 * bakoverkompatibilitet med eksisterende referanser.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_Feed_Repository {

    const OPTION_SOURCES   = 'bae_kalender_sources';
    const OPTION_LEGACY    = 'bae_kalender_feeds';
    const OPTION_SETTINGS  = 'bae_kalender_settings';
    const OPTION_SEEDED    = 'bae_kalender_seeded';
    const TRANSIENT_PREFIX = 'bae_kalender_feed_';

    /**
     * Returnerer alle kilder.
     *
     * Hver kilde:
     *  - id, kategori, navn, lenke, ical, bransje, type, sted, color, active
     */
    public function get_feeds() {
        $this->maybe_migrate_legacy();
        $sources = get_option( self::OPTION_SOURCES, array() );
        if ( ! is_array( $sources ) ) {
            return array();
        }
        return $sources;
    }

    public function save_feeds( $sources ) {
        update_option( self::OPTION_SOURCES, array_values( $sources ) );
    }

    public function get_settings() {
        $defaults = array(
            'cache_minutes' => 60,
            'first_weekday' => 1,
            'months_ahead'  => 12,
        );
        $opts = get_option( self::OPTION_SETTINGS, array() );
        return wp_parse_args( is_array( $opts ) ? $opts : array(), $defaults );
    }

    public function save_settings( $settings ) {
        update_option( self::OPTION_SETTINGS, $settings );
    }

    /**
     * Migrer fra gammel "bae_kalender_feeds" til "bae_kalender_sources" hvis nødvendig.
     */
    private function maybe_migrate_legacy() {
        if ( get_option( self::OPTION_SOURCES, null ) !== null ) {
            return;
        }
        $legacy = get_option( self::OPTION_LEGACY, null );
        if ( ! is_array( $legacy ) || empty( $legacy ) ) {
            return;
        }
        $migrated = array();
        foreach ( $legacy as $f ) {
            $migrated[] = array(
                'id'         => isset( $f['id'] ) ? $f['id'] : 'kilde_' . substr( md5( microtime() . mt_rand() ), 0, 8 ),
                'kategori'   => '',
                'navn'       => isset( $f['title'] ) ? $f['title'] : '',
                'lenke'      => '',
                'events_url' => '',
                'ical'       => isset( $f['url'] ) ? $f['url'] : '',
                'bransje'    => isset( $f['bransje'] ) ? $f['bransje'] : 'annet',
                'type'       => isset( $f['type'] ) ? $f['type'] : 'annet',
                'sted'       => isset( $f['sted'] ) ? $f['sted'] : '',
                'color'      => isset( $f['color'] ) ? $f['color'] : '#2563eb',
                'active'     => ! empty( $f['active'] ),
            );
        }
        update_option( self::OPTION_SOURCES, $migrated );
    }

    /**
     * Frø standardkilder. Brukes ved aktivering (om listen er tom)
     * eller via "Last inn standardkilder"-knappen i admin.
     *
     * @param bool $overwrite Hvis true, erstatter eksisterende kilder.
     * @return int Antall lagte til.
     */
    public function seed_defaults( $overwrite = false ) {
        $defaults = self::default_sources();
        if ( $overwrite ) {
            update_option( self::OPTION_SOURCES, $defaults );
            update_option( self::OPTION_SEEDED, time() );
            return count( $defaults );
        }

        $existing = $this->get_feeds();
        $existing_keys = array();
        foreach ( $existing as $row ) {
            $existing_keys[ $this->signature( $row ) ] = true;
        }

        $added = 0;
        foreach ( $defaults as $def ) {
            if ( ! isset( $existing_keys[ $this->signature( $def ) ] ) ) {
                $existing[] = $def;
                $added++;
            }
        }
        update_option( self::OPTION_SOURCES, $existing );
        update_option( self::OPTION_SEEDED, time() );
        return $added;
    }

    private function signature( $row ) {
        $navn  = isset( $row['navn'] ) ? mb_strtolower( $row['navn'] ) : '';
        $lenke = isset( $row['lenke'] ) ? mb_strtolower( $row['lenke'] ) : '';
        return md5( $navn . '|' . $lenke );
    }

    /**
     * Henter og parser alle aktive kilder med iCal-URL.
     *
     * @param bool $force_refresh Hopp over cache.
     * @return array Liste av normaliserte events.
     */
    public function get_all_events( $force_refresh = false ) {
        $events       = array();
        $sources      = $this->get_feeds();
        $settings     = $this->get_settings();
        $expand_until = strtotime( '+' . max( 1, (int) $settings['months_ahead'] ) . ' months' );

        foreach ( $sources as $src ) {
            if ( empty( $src['active'] ) || empty( $src['ical'] ) ) {
                continue;
            }
            $feed_events = $this->get_events_for_source( $src, $force_refresh, $expand_until );
            foreach ( $feed_events as $ev ) {
                $ev['feed_id']   = isset( $src['id'] ) ? $src['id'] : '';
                $ev['bransje']   = isset( $src['bransje'] ) ? $src['bransje'] : '';
                $ev['type']      = isset( $src['type'] ) ? $src['type'] : '';
                $ev['sted_tag']  = isset( $src['sted'] ) ? $src['sted'] : '';
                $ev['color']     = isset( $src['color'] ) ? $src['color'] : '#2563eb';
                $ev['feed_name'] = isset( $src['navn'] ) ? $src['navn'] : '';
                $events[]        = $ev;
            }
        }

        usort( $events, function ( $a, $b ) {
            return ( $a['start'] <=> $b['start'] );
        } );

        /**
         * Lar andre komponenter (f.eks. CPT-arrangementer) injisere events.
         */
        $events = apply_filters( 'bae_kalender_events', $events );

        return $events;
    }

    public function get_events_for_source( $src, $force = false, $expand_until_ts = 0 ) {
        if ( empty( $src['ical'] ) ) {
            return array();
        }
        $cache_key = self::TRANSIENT_PREFIX . md5( $src['ical'] );
        if ( ! $force ) {
            $cached = get_transient( $cache_key );
            if ( false !== $cached && is_array( $cached ) ) {
                return $cached;
            }
        }

        $body = $this->fetch_remote( $src['ical'] );
        if ( empty( $body ) ) {
            return array();
        }
        $events = BAE_Kalender_ICal_Parser::parse( $body, $expand_until_ts );

        $settings = $this->get_settings();
        $ttl      = max( 5, (int) $settings['cache_minutes'] ) * MINUTE_IN_SECONDS;
        set_transient( $cache_key, $events, $ttl );
        return $events;
    }

    public function refresh_all() {
        foreach ( $this->get_feeds() as $src ) {
            if ( empty( $src['ical'] ) ) {
                continue;
            }
            delete_transient( self::TRANSIENT_PREFIX . md5( $src['ical'] ) );
        }
        $this->get_all_events( true );
    }

    private function fetch_remote( $url ) {
        $response = wp_remote_get( $url, array(
            'timeout'    => 15,
            'user-agent' => 'BAE-Kalender/' . BAE_KALENDER_VERSION . '; ' . home_url(),
        ) );
        if ( is_wp_error( $response ) ) {
            return '';
        }
        $code = wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 300 ) {
            return '';
        }
        return wp_remote_retrieve_body( $response );
    }


    /**
     * Backfiller events_url på eksisterende kilder fra standardlisten.
     * Overskriver IKKE eksisterende events_url-verdier.
     *
     * @return int Antall kilder oppdatert.
     */
    public function backfill_events_urls() {
        $defaults = self::default_sources();
        $by_navn  = array();
        foreach ( $defaults as $d ) {
            $key = mb_strtolower( trim( $d['navn'] ) );
            $by_navn[ $key ] = $d['events_url'];
        }

        $sources = $this->get_feeds();
        $updated = 0;
        foreach ( $sources as $i => $src ) {
            $existing = isset( $src['events_url'] ) ? trim( $src['events_url'] ) : '';
            if ( '' !== $existing ) {
                continue;
            }
            $key = mb_strtolower( trim( isset( $src['navn'] ) ? $src['navn'] : '' ) );
            if ( ! isset( $by_navn[ $key ] ) || '' === $by_navn[ $key ] ) {
                continue;
            }
            $sources[ $i ]['events_url'] = $by_navn[ $key ];
            $updated++;
        }
        if ( $updated > 0 ) {
            $this->save_feeds( $sources );
        }
        return $updated;
    }


    /**
     * Legg til BIM Verdi-deltakere som ikke allerede finnes i kildelisten.
     * Matcher på navn (lowercase). Returnerer antall lagt til.
     *
     * @return int
     */
    public function add_bimverdi_participants() {
        $existing = $this->get_feeds();
        $by_navn  = array();
        foreach ( $existing as $src ) {
            $by_navn[ mb_strtolower( trim( isset( $src['navn'] ) ? $src['navn'] : '' ) ) ] = true;
        }

        $palette = array( '#0ea5e9', '#10b981', '#f59e0b', '#8b5cf6', '#ef4444', '#14b8a6', '#f97316', '#a855f7', '#6366f1', '#84cc16' );

        $participants = self::bimverdi_participants();
        $added = 0;
        $i = count( $existing );
        foreach ( $participants as $p ) {
            $navn_key = mb_strtolower( trim( $p['navn'] ) );
            if ( isset( $by_navn[ $navn_key ] ) ) {
                continue;
            }
            $existing[] = array(
                'id'         => 'kilde_bv_' . substr( md5( $p['navn'] . '|' . $p['lenke'] ), 0, 8 ),
                'kategori'   => $p['kategori'],
                'navn'       => $p['navn'],
                'lenke'      => $p['lenke'],
                'events_url' => '',
                'ical'       => '',
                'bransje'    => $p['bransje'],
                'type'       => 'annet',
                'sted'       => '',
                'color'      => $palette[ $i % count( $palette ) ],
                'active'     => true,
            );
            $by_navn[ $navn_key ] = true;
            $added++;
            $i++;
        }

        if ( $added > 0 ) {
            $this->save_feeds( $existing );
        }
        return $added;
    }


    /**
     * Oppdaterer "Lenke (nettsted)" på eksisterende BIM Verdi-kilder fra bimverdi.no-profil
     * til selskapets faktiske nettside, basert på navn-matching mot bimverdi_participants().
     *
     * @return int Antall kilder oppdatert.
     */
    public function fix_bimverdi_links() {
        $participants = self::bimverdi_participants();
        $by_navn = array();
        foreach ( $participants as $p ) {
            $by_navn[ mb_strtolower( trim( $p['navn'] ) ) ] = $p['lenke'];
        }

        $sources = $this->get_feeds();
        $updated = 0;
        foreach ( $sources as $i => $src ) {
            $navn_key = mb_strtolower( trim( isset( $src['navn'] ) ? $src['navn'] : '' ) );
            if ( ! isset( $by_navn[ $navn_key ] ) ) {
                continue;
            }
            $current = isset( $src['lenke'] ) ? trim( $src['lenke'] ) : '';
            $correct = trim( $by_navn[ $navn_key ] );
            if ( '' === $correct ) {
                continue;
            }
            // Oppdater hvis lenken peker til bimverdi.no/deltakere/* eller er tom, men ikke overstyr hvis bruker har satt noe annet.
            $points_to_bimverdi = ( false !== strpos( $current, 'bimverdi.no/deltakere/' ) );
            if ( '' === $current || $points_to_bimverdi ) {
                $sources[ $i ]['lenke'] = $correct;
                $updated++;
            }
        }
        if ( $updated > 0 ) {
            $this->save_feeds( $sources );
        }
        return $updated;
    }

    /**
     * Liste over BIM Verdi-deltakere (utdrag fra https://bimverdi.no/deltakere/).
     * Lenke peker til deltakerens BIM Verdi-profil – admin kan oppdatere til selskapets egen nettside ved behov.
     *
     * @return array
     */
    public static function bimverdi_participants() {
        return array(
            array( 'kategori' => 'BIM Verdi – Annet',                       'navn' => 'Altibygg',                          'lenke' => '',                                                      'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Byggevareprodusent',          'navn' => 'Nordvestvinduet AS',                 'lenke' => 'https://www.nordvestvinduet.no',                        'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'Norgeshus AS',                       'lenke' => 'https://norgeshus.no',                                  'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'EDR Medeso AS',                      'lenke' => 'https://edrmedeso.no',                                  'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Byggevareprodusent',          'navn' => 'Norgips Norge AS',                   'lenke' => 'https://norgips.com',                                   'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'Løvseth og Partnere AS',             'lenke' => 'https://lovsethpartners.no',                            'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Exact Geo Survey AS',                'lenke' => 'https://www.teamexact.com',                             'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Annet',                       'navn' => 'Aase Teknikk AS',                    'lenke' => 'https://aase.no',                                       'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Madaster Services Norway AS',        'lenke' => 'https://madaster.no',                                   'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Bestiller/byggherre',         'navn' => 'Sør-Odal Kommune',                   'lenke' => 'https://www.sor-odal.kommune.no',                       'bransje' => 'eiendom' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Materia AS',                         'lenke' => 'https://www.materia.no',                                'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Norkart AS',                         'lenke' => 'https://norkart.no',                                    'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Annet',                       'navn' => 'Bygghuset AS',                       'lenke' => 'https://www.bygghuset.no',                              'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Byggevareprodusent',          'navn' => 'Norsk Wavin AS',                     'lenke' => 'https://www.wavin.no',                                  'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'Arki Arkitektar AS',                 'lenke' => 'https://arki.no',                                       'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Annet',                       'navn' => 'Aceve Norge AS',                     'lenke' => 'https://next-tech.com',                                 'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Apx Systems AS',                     'lenke' => 'https://www.apx-systems.no',                            'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'Skog Arkitekter AS',                 'lenke' => 'https://www.skogarkitekter.no',                         'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'Dark Design Group AS',               'lenke' => 'https://www.dark.no',                                   'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Norsk Byggtjeneste AS',              'lenke' => 'https://www.byggtjeneste.no',                           'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Byggevareprodusent',          'navn' => 'Heidelberg Materials Norway AS',     'lenke' => 'https://www.heidelbergmaterials.no',                    'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Annet',                       'navn' => 'Autility AS',                        'lenke' => 'https://autility.no',                                   'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Entreprenør',                 'navn' => 'Wk Entreprenør AS',                  'lenke' => 'https://wke.no',                                        'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Sparkel AS',                         'lenke' => 'https://sparkel.io',                                    'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Reduzer AS',                         'lenke' => 'https://reduzer.com',                                   'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Findable AS',                        'lenke' => 'https://findable.no',                                   'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Byggevareprodusent',          'navn' => 'Glava AS',                           'lenke' => 'https://www.glava.no',                                  'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Organisasjon/nettverk',       'navn' => 'Næringshagen Østfold AS',            'lenke' => 'https://www.naringshagenostfold.no',                    'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Bestiller/byggherre',         'navn' => 'Nittedal Kommunale Eiendomsforetak (Nittedal-Eiendom KF)', 'lenke' => 'https://nittedal.kommune.no',                'bransje' => 'eiendom' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Verdinettverk AS',                   'lenke' => 'https://www.verdinettverk.no',                          'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Bestiller/byggherre',         'navn' => 'JM Norge AS',                        'lenke' => 'https://www.jm.no',                                     'bransje' => 'eiendom' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'Topic Arkitekter AS',                'lenke' => 'https://www.topicark.no',                               'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Byggevarehandel',             'navn' => 'Mestergruppen Byggevare AS',         'lenke' => 'https://www.mestergruppen.no',                          'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Utdanning',                   'navn' => 'Fagskolen i Viken',                  'lenke' => 'https://fagskolen-viken.no',                            'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Leverandør digitale verktøy', 'navn' => 'Bim2share AS',                       'lenke' => 'https://bim2share.no',                                  'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Byggevarehandel',             'navn' => 'Byggmakker Handel AS',               'lenke' => 'https://www.byggmakker.no',                             'bransje' => 'bygg' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'AI in AEC',                          'lenke' => 'https://aiinaec.com',                                   'bransje' => 'annet' ),
            array( 'kategori' => 'BIM Verdi – Arkitekt/rådgiver',           'navn' => 'LPO Arkitekter AS',                  'lenke' => 'https://www.lpo.no',                                    'bransje' => 'bygg' ),
        );
    }

    /**
     * Standard kildeliste – bygg, anlegg og eiendom i Norge.
     *
     * @return array
     */
    public static function default_sources() {
        $rows = array(
            array( 'Bygg & anlegg',              'Byggenæringens Landsforening (BNL)',                'https://bnl.no/',                                         'https://www.bnl.no/arrangementer',                                                  'bygg' ),
            array( 'Bygg & anlegg',              'Direktoratet for byggkvalitet (DiBK)',              'https://dibk.no/',                                        'https://www.dibk.no/om-direktoratet-for-byggkvalitet/Kalender-DiBK',                'bygg' ),
            array( 'Bygg & anlegg',              'Bygg Reis Deg',                                     'https://www.byggreisdeg.no/',                             'https://byggreisdeg.no/',                                                            'bygg' ),
            array( 'Bygg & anlegg',              'Norsk Kommunalteknisk Forening (NKF)',              'https://www.nkf.no/',                                     'https://www.nkf.no/kurs-og-konferanser',                                             'anlegg' ),
            array( 'Bygg & anlegg',              'Skanska Norge',                                     'https://www.skanska.no/',                                 '',                                                                                   'bygg' ),
            array( 'Bygg & anlegg',              'Rørentreprenørene Norge',                           'https://www.rornorge.no/',                                'https://www.rornorge.no/arrangementer/',                                            'bygg' ),
            array( 'Bygg & anlegg',              'Byggevareindustriens Forening',                     'https://www.byggevareindustrien.no/',                     'https://www.byggevareindustrien.no/arrangementer2/',                                'bygg' ),
            array( 'Rådgivning & engineering',   'Rambøll Norge',                                     'https://www.ramboll.no/',                                 '',                                                                                   'bygg' ),
            array( 'Rådgivning & engineering',   'Sweco Norge',                                       'https://www.sweco.no/',                                   'https://www.sweco.no/aktuelt/category/events/',                                     'bygg' ),
            array( 'Rådgivning & engineering',   'WSP Norge',                                         'https://www.wsp.com/no-no',                               'https://www.wsp.com/en-us/events',                                                  'bygg' ),
            array( 'Rådgivning & engineering',   'HRP',                                               'https://www.hrprosjekt.no/',                              '',                                                                                   'bygg' ),
            array( 'Eiendom',                    'Eiendom Norge',                                     'https://eiendomnorge.no/',                                'https://eiendomnorge.no/konferanser/',                                              'eiendom' ),
            array( 'Eiendom',                    'Norges bygg- og eiendomsforening (NBEF)',           'https://nbef.no/',                                        'https://nbef.no/aktiviteter/',                                                       'eiendom' ),
            array( 'Eiendom',                    'Proptech Norway',                                   'https://proptechnorway.no/',                              'https://www.proptechnorway.co/events',                                              'eiendom' ),
            array( 'Eiendom (offentlig)',        'Oslobygg KF',                                       'https://www.oslobygg.no/',                                '',                                                                                   'eiendom' ),
            array( 'Arkitektur',                 'Arkitektbedriftene i Norge',                        'https://www.arkitektbedriftene.no/',                      'https://www.arkitektbedriftene.no/kalender',                                        'bygg' ),
            array( 'BIM & programvare',          'buildingSMART Norge',                               'https://buildingsmart.no/',                               'https://buildingsmart.no/arrangementer',                                            'annet' ),
            array( 'BIM & programvare',          'Catenda',                                           'https://catenda.com/',                                    'https://catenda.com/events',                                                         'annet' ),
            array( 'BIM & programvare',          'Cobuilder',                                         'https://cobuilder.com/',                                  'https://cobuilder.com/en/events',                                                   'annet' ),
            array( 'BIM & programvare',          'NTI',                                               'https://www.nti.biz/no',                                  'https://www.nti.biz/events/',                                                        'annet' ),
            array( 'BIM & programvare',          'Symetri',                                           'https://www.symetri.no/',                                 'https://www.symetri.no/nyheter-webinarer-arrangementer/',                          'annet' ),
            array( 'Digitalisering & KI',        'Digital Norway',                                    'https://digitalnorway.com/',                              'https://digitalnorway.com/arrangementer',                                           'annet' ),
            array( 'Digitalisering & KI',        'Den Kloke Teknologi',                               'https://www.denkloketeknologi.no/',                       'https://www.denkloketeknologi.no/',                                                 'annet' ),
            array( 'Digitalisering & KI',        'Smart Innovation Norway',                           'https://smartinnovationnorway.com/',                      'https://smartinnovationnorway.com/en/events/',                                      'annet' ),
            array( 'Digitalisering (offentlig)', 'Digitaliseringsdirektoratet (Digdir)',              'https://digdir.no/',                                      'https://www.digdir.no/digdir/arrangementsoversikt/692',                            'annet' ),
            array( 'Standardisering',            'Standard Norge',                                    'https://standard.no/',                                    'https://standard.no/kurs-og-radgiving/alle-kurs-og-arrangementer/',               'annet' ),
            array( 'Standardisering & data',     'GS1 Norway',                                        'https://www.gs1.no/',                                     'https://gs1.no/kategori/kurs-og-arrangementer/',                                    'annet' ),
            array( 'Forskning & teknologi',      'SINTEF',                                            'https://www.sintef.no/',                                  'https://www.sintef.no/arrangement/',                                                'annet' ),
            array( 'Forskning & KI',             'Institutt for energiteknikk (IFE)',                 'https://ife.no/',                                         'https://ife.no/en/news/',                                                            'annet' ),
            array( 'Forskning & teknologi',      'NTNU',                                              'https://www.ntnu.no/',                                    'https://www.ntnu.no/kalender',                                                       'annet' ),
            array( 'Forskning & bærekraft',      'NMBU',                                              'https://www.nmbu.no/',                                    'https://www.nmbu.no/arrangementer',                                                  'annet' ),
            array( 'Forskning & bærekraft',      'Norsus – Norsk Institutt for Bærekraftsforskning',  'https://norsus.no/',                                      '',                                                                                   'annet' ),
            array( 'Smarte byer',                'Nordic Edge',                                       'https://nordicedge.org/',                                 'https://nordicedge.org/en/events',                                                   'annet' ),
            array( 'Smarte byer',                'Smart City Expo Norway',                            'https://smartcityexpo.no/',                               'https://smartcityexpo.no/',                                                          'annet' ),
            array( 'Bærekraft & miljø',          'Grønn Byggallianse',                                'https://byggalliansen.no/',                               'https://www.byggalliansen.no/kalender',                                              'bygg' ),
            array( 'Bærekraft & miljø',          'FutureBuilt',                                       'https://www.futurebuilt.no/',                             '',                                                                                   'bygg' ),
            array( 'Bærekraft & energi',         'Enova',                                             'https://www.enova.no/',                                   '',                                                                                   'annet' ),
            array( 'Bærekraft & klima',          'Zero',                                              'https://zero.no/',                                        'https://zero.no/nyheter-og-arrangementer/',                                         'annet' ),
            array( 'Bærekraft & EPD',            'EPD-Norge',                                         'https://www.epd-norge.no/',                               '',                                                                                   'bygg' ),
            array( 'Bærekraft & LCA',            'LCA.no',                                            'https://lca.no/',                                         'https://lca.no/en/news/',                                                            'annet' ),
            array( 'Bygg & eiendom (offentlig)', 'Statsbygg',                                         'https://www.statsbygg.no/',                               '',                                                                                   'eiendom' ),
            array( 'Ombruk & sirkulær',          'Ressurssentralens Kunnskapsarena',                  'https://sites.google.com/ressurssentral.no/kunnskapsarena/hjem', '',                                                                          'bygg' ),
            array( 'Klyngenettverk',             'Construction City Cluster',                         'https://constructioncity.no/',                            'https://constructioncity.no/arrangementer/',                                        'bygg' ),
            array( 'Nettverk',                   'BA-nettverket',                                     'https://banettverket.no/',                                'https://ba-nettverket.no/',                                                          'anlegg' ),
            array( 'Nettverk & BIM',             'BIM Verdi (deltakerliste)',                         'https://bimverdi.no/deltakere',                           'https://bimverdi.no/arrangement/',                                                  'annet' ),
            array( 'Arbeidsliv & næring',        'NHO',                                               'https://www.nho.no/',                                     'https://www.nho.no/arrangementer/',                                                  'annet' ),
            array( 'Fagforening & teknologi',    'Tekna',                                             'https://www.tekna.no/',                                   'https://www.tekna.no/kurs/',                                                         'annet' ),
        );

        $palette = array( '#2563eb', '#dc2626', '#059669', '#d97706', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#ea580c', '#475569' );

        $sources = array();
        $i = 0;
        foreach ( $rows as $row ) {
            list( $kategori, $navn, $lenke, $events_url, $bransje ) = $row;
            $sources[] = array(
                'id'         => 'kilde_' . substr( md5( $navn . '|' . $lenke ), 0, 10 ),
                'kategori'   => $kategori,
                'navn'       => $navn,
                'lenke'      => $lenke,
                'events_url' => $events_url,
                'ical'       => '',
                'bransje'    => $bransje,
                'type'       => 'annet',
                'sted'       => '',
                'color'      => $palette[ $i % count( $palette ) ],
                'active'     => true,
            );
            $i++;
        }
        return $sources;
    }
}
