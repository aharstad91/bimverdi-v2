<?php
/**
 * Henter events fra hver kildes "events-URL" ved å lete etter strukturert data:
 *  1) JSON-LD med @type Event/Conference/EventSeries/CourseInstance/BusinessEvent
 *  2) <link rel="alternate" type="text/calendar"> peker til iCal-feed
 *  3) Eksplisitt .ics-lenke i HTML
 *
 * Funnet event blir auto-opprettet som CPT-arrangement med stabil UID for dedup.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_Events_Scanner {

    /** @var BAE_Kalender_Feed_Repository */
    private $repo;

    public function __construct( BAE_Kalender_Feed_Repository $repo ) {
        $this->repo = $repo;
        add_action( 'admin_post_bae_kalender_scan', array( $this, 'handle_scan' ) );
    }

    public function handle_scan() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_scan' );

        @set_time_limit( 120 );
        $stats = $this->scan_all();

        wp_safe_redirect( add_query_arg( array(
            'page'             => 'bae-kalender',
            'bae_scanned'      => 1,
            'bae_scan_total'   => (int) $stats['total_found'],
            'bae_scan_new'     => (int) $stats['new_created'],
            'bae_scan_kilder'  => (int) $stats['kilder_scanned'],
            'bae_scan_fail'    => (int) $stats['kilder_failed'],
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Skanner alle kilder med events_url. Returnerer statistikk.
     *
     * @return array{total_found:int,new_created:int,kilder_scanned:int,kilder_failed:int}
     */
    public function scan_all() {
        $stats = array( 'total_found' => 0, 'new_created' => 0, 'kilder_scanned' => 0, 'kilder_failed' => 0 );

        foreach ( $this->repo->get_feeds() as $src ) {
            $url = isset( $src['events_url'] ) ? trim( $src['events_url'] ) : '';
            if ( '' === $url ) {
                continue;
            }
            $stats['kilder_scanned']++;
            $found = $this->scan_source_url( $url, $src );
            if ( null === $found ) {
                $stats['kilder_failed']++;
                continue;
            }
            $stats['total_found'] += count( $found );

            foreach ( $found as $ev ) {
                if ( $this->upsert_event( $ev, $src ) ) {
                    $stats['new_created']++;
                }
            }
        }
        return $stats;
    }

    /**
     * Skanner én URL.
     *
     * @param string $url
     * @param array  $src
     * @return array|null  Liste av events, eller null ved feil.
     */
    public function scan_source_url( $url, $src ) {
        $response = wp_remote_get( $url, array(
            'timeout'    => 15,
            'user-agent' => 'BAE-Kalender/' . BAE_KALENDER_VERSION . '; ' . home_url(),
            'headers'    => array( 'Accept' => 'text/html,application/xhtml+xml' ),
            'redirection' => 5,
        ) );
        if ( is_wp_error( $response ) ) {
            return null;
        }
        $code = wp_remote_retrieve_response_code( $response );
        if ( $code < 200 || $code >= 400 ) {
            return null;
        }
        $body = wp_remote_retrieve_body( $response );
        if ( empty( $body ) ) {
            return null;
        }

        $events = array();

        // 1) JSON-LD
        foreach ( $this->extract_jsonld( $body ) as $obj ) {
            foreach ( $this->collect_event_nodes( $obj ) as $node ) {
                $norm = $this->normalize_event( $node, $url );
                if ( $norm ) $events[] = $norm;
            }
        }

        // 2) iCal-lenke i HTML head
        $ical_url = $this->extract_ical_link( $body, $url );
        if ( $ical_url ) {
            $ics_resp = wp_remote_get( $ical_url, array( 'timeout' => 15 ) );
            if ( ! is_wp_error( $ics_resp ) && 200 === (int) wp_remote_retrieve_response_code( $ics_resp ) ) {
                $ics_body = wp_remote_retrieve_body( $ics_resp );
                $parsed   = BAE_Kalender_ICal_Parser::parse( $ics_body, strtotime( '+18 months' ) );
                foreach ( $parsed as $ev ) {
                    if ( empty( $ev['start'] ) ) continue;
                    $events[] = array(
                        'title'       => $ev['title'],
                        'description' => $ev['description'],
                        'location'    => $ev['location'],
                        'url'         => $ev['url'] ?: $url,
                        'start_ts'    => $ev['start'],
                        'end_ts'      => $ev['end'],
                        'all_day'     => ! empty( $ev['all_day'] ),
                        'source'      => 'ical',
                    );
                }
            }
        }

        // 3) Hvis hverken JSON-LD eller iCal ga noe, prøv HTML-event-kort-fallback.
        if ( empty( $events ) ) {
            foreach ( $this->extract_html_events_fallback( $body, $url ) as $he ) {
                $events[] = $he;
            }
        }

        return $events;
    }

    /**
     * Fallback-parser: leter etter event-kort i HTML med norsk dato.
     * Brukbar for f.eks. Framer-baserte sider (buildingsmart.no/arrangementer)
     * som verken har JSON-LD eller iCal.
     */
    private function extract_html_events_fallback( $html, $base_url ) {
        if ( ! class_exists( 'DOMDocument' ) ) {
            return array();
        }

        $months = array(
            // Norske fulle
            'januar' => 1, 'februar' => 2, 'mars' => 3, 'april' => 4,
            'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
            // Korte (felles for norsk og engelsk der mulig)
            'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4,
            'jun' => 6, 'jul' => 7, 'aug' => 8,
            'sep' => 9, 'sept' => 9,
            'okt' => 10, 'nov' => 11, 'des' => 12,
            // Engelske unike
            'may' => 5, 'oct' => 10, 'dec' => 12,
        );

        $event_path_re = '#^/(?:arrangementer|arrangement|events?|event|kalender|kurs|webinar|kurs-og-konferanser|aktiviteter)/[^/?\\#][^?\\#]*$#iu';
        $date_re = '#(\d{1,2})\.?\s+(januar|februar|mars|april|mai|juni|juli|august|september|oktober|november|desember|sept|jan|feb|mar|apr|may|jun|jul|aug|sep|okt|oct|nov|des|dec)\.?(?:\s+(\d{4}))?#iu';

        $dom = new DOMDocument();
        libxml_use_internal_errors( true );
        $loaded = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html );
        libxml_clear_errors();
        if ( ! $loaded ) {
            return array();
        }

        $xpath = new DOMXPath( $dom );
        $cards = array();

        // Bestem base-domenet for å filtrere ut eksterne signup-/Teams-/Zoom-lenker
        $base_host = wp_parse_url( $base_url, PHP_URL_HOST );
        if ( $base_host ) {
            $base_host = preg_replace( '#^www\.#', '', mb_strtolower( $base_host ) );
        }

        // Mønster for "action-anker" (signup/les mer-knapper) som ikke er event-titler
        $action_text_re = '#^(rett\s+til\s+)?(p[åa]melding|registrer|register|sign\s*up|book|kjøp|tickets?|se\s+arrangement|se\s+detalj|les\s+mer|mer\s+info|opptak|delta|join)\.?$#iu';

        foreach ( $xpath->query( '//a[@href]' ) as $a ) {
            $href = $a->getAttribute( 'href' );

            // Bygg en absolutt URL og en path-only versjon for mønstertesten.
            $abs_url = $this->absolute_url( $href, $base_url );
            $path    = $abs_url;
            if ( preg_match( '#^https?://[^/]+(/.*)$#i', $abs_url, $m ) ) {
                $path = $m[1];
            }
            $path = preg_replace( '#/\./#', '/', $path );

            if ( ! preg_match( $event_path_re, $path ) ) {
                continue;
            }

            // Same-domain-sjekk: hopp over eksterne lenker (Teams, Eventbrite osv.)
            $href_host = wp_parse_url( $abs_url, PHP_URL_HOST );
            if ( $href_host ) {
                $href_host = preg_replace( '#^www\.#', '', mb_strtolower( $href_host ) );
            }
            if ( $base_host && $href_host && $href_host !== $base_host ) {
                continue;
            }

            // Hopp over "action"-ankere som "Rett til påmelding", "Se arrangement" osv.
            $anchor_visible_text = trim( preg_replace( '/\s+/u', ' ', $a->textContent ) );
            if ( preg_match( $action_text_re, $anchor_visible_text ) ) {
                continue;
            }

            $segments = array_filter( explode( '/', $path ) );
            if ( count( $segments ) < 2 ) {
                continue;
            }

            // Bygg en pen absolutt URL.
            if ( preg_match( '#^https?://[^/]+#i', $abs_url, $rm ) ) {
                $clean_url = $rm[0] . $path;
            } else {
                $clean_url = $abs_url;
            }

            if ( isset( $cards[ $clean_url ] ) ) {
                continue;
            }

            // Sjekk om dato-mønsteret finnes inni <a> selv – da er hele kortet i lenken.
            $anchor_text = $a->textContent;
            if ( preg_match( $date_re, $anchor_text ) ) {
                $cards[ $clean_url ] = array( 'card' => $a, 'anchor' => $a );
                continue;
            }

            // Ellers gå opp og finn nærmeste forelder som inneholder dato-mønsteret.
            $card = $a;
            $best = null;
            for ( $i = 0; $i < 10 && $card->parentNode; $i++ ) {
                $card = $card->parentNode;
                if ( preg_match( $date_re, $card->textContent ) ) {
                    $best = $card;
                    break;
                }
            }
            if ( ! $best ) {
                continue;
            }

            $cards[ $clean_url ] = array( 'card' => $best, 'anchor' => $a );
        }

        // Helper for å fjerne duplisert tekst i tittel (f.eks. "Foo Foo Foo")
        $dedup_title = function ( $t ) {
            $t = trim( $t );
            $len = mb_strlen( $t );
            if ( $len > 10 ) {
                // Hvis tittelen består av samme tekst gjentatt 2-3 ganger
                for ( $n = 2; $n <= 4; $n++ ) {
                    if ( $len % $n === 0 ) {
                        $chunk = mb_substr( $t, 0, $len / $n );
                        $is_repeat = true;
                        for ( $i = 1; $i < $n; $i++ ) {
                            if ( mb_substr( $t, $i * $len / $n, $len / $n ) !== $chunk ) {
                                $is_repeat = false;
                                break;
                            }
                        }
                        if ( $is_repeat ) {
                            return trim( $chunk );
                        }
                    }
                }
            }
            return $t;
        };

        $events = array();
        foreach ( $cards as $event_url => $info ) {
            $card = $info['card'];
            $anchor = $info['anchor'];
            $text = preg_replace( '/\s+/u', ' ', $card->textContent );

            if ( ! preg_match( $date_re, $text, $dm ) ) {
                continue;
            }
            $day = (int) $dm[1];
            $mon_key = mb_strtolower( $dm[2] );
            if ( ! isset( $months[ $mon_key ] ) ) {
                continue;
            }
            $mon = $months[ $mon_key ];

            // Hent eventuelle dato-hint fra URL-slug (4 vanlige mønstre)
            $url_date = $this->extract_date_from_url( $event_url );

            if ( ! empty( $dm[3] ) ) {
                $year = (int) $dm[3];
            } elseif ( ! empty( $url_date['year'] ) ) {
                $year = $url_date['year'];
            } else {
                $year = (int) gmdate( 'Y' );
                $guess = mktime( 0, 0, 0, $mon, $day, $year );
                if ( $guess && $guess < ( time() - 30 * DAY_IN_SECONDS ) ) {
                    $year++;
                }
            }

            // Hvis URL har eksplisitt år som avviker fra tekst-året, foretrekk URL-året
            // (det er ofte mer pålitelig enn datoer hentet fra ancestor-kortets tekst)
            if ( ! empty( $url_date['year'] ) && $url_date['year'] !== $year ) {
                $year = $url_date['year'];
            }
            // Hvis URL også har dag/måned, foretrekk det
            if ( ! empty( $url_date['day'] ) && ! empty( $url_date['month'] ) ) {
                $day = $url_date['day'];
                $mon = $url_date['month'];
            }

            $hh = 9; $mm = 0; $eh = null; $em = null;
            if ( preg_match( '/(\d{1,2}):(\d{2})(?:\s*-\s*(\d{1,2}):(\d{2}))?/', $text, $tm ) ) {
                $hh = (int) $tm[1];
                $mm = (int) $tm[2];
                if ( ! empty( $tm[3] ) ) {
                    $eh = (int) $tm[3];
                    $em = (int) $tm[4];
                }
            }

            $start_ts = mktime( $hh, $mm, 0, $mon, $day, $year );
            $end_ts   = ( $eh !== null ) ? mktime( $eh, $em, 0, $mon, $day, $year ) : null;
            if ( ! $start_ts ) {
                continue;
            }

            // Tittel: foretrekk heading INNI <a>-tagget, fall tilbake til anchor-tekst, så tekst før dato.
            $title = '';
            foreach ( $anchor->getElementsByTagName( '*' ) as $node ) {
                $hn = strtolower( $node->nodeName );
                if ( in_array( $hn, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
                    $t = trim( preg_replace( '/\s+/u', ' ', $node->textContent ) );
                    if ( '' !== $t && mb_strlen( $t ) < 300 ) {
                        $title = $t;
                        break;
                    }
                }
            }
            // Fallback: bruk anchor-tekst, strip dato/tid
            if ( '' === $title ) {
                $atxt = trim( preg_replace( '/\s+/u', ' ', $anchor->textContent ) );
                if ( '' !== $atxt ) {
                    // Klipp ved første dato
                    $parts = preg_split( $date_re, $atxt, 2 );
                    $cand = trim( isset( $parts[0] ) ? $parts[0] : '' );
                    if ( mb_strlen( $cand ) > 5 ) {
                        $title = $cand;
                    } else {
                        $title = $atxt;
                    }
                    $title = mb_substr( $title, 0, 250 );
                }
            }
            // Siste fallback: kort-tekst før dato (ikke h-tagger fra ancestor!)
            if ( '' === $title ) {
                $parts = preg_split( $date_re, $text, 2 );
                $title = trim( isset( $parts[0] ) ? $parts[0] : '' );
                $title = mb_substr( $title, 0, 180 );
            }
            $title = $dedup_title( $title );
            if ( '' === $title ) {
                continue;
            }

            $events[] = array(
                'title'       => $title,
                'description' => '',
                'location'    => '',
                'url'         => $event_url,
                'start_ts'    => $start_ts,
                'end_ts'      => $end_ts,
                'all_day'     => false,
                'source'      => 'html_pattern',
            );
        }

        return $events;
    }

    /**
     * Hent ut alle JSON-LD blokker som dekodede arrays.
     */
    private function extract_jsonld( $html ) {
        $out = array();
        if ( preg_match_all( '/<script\b[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $m ) ) {
            foreach ( $m[1] as $raw ) {
                $raw  = trim( $raw );
                $data = json_decode( $raw, true );
                if ( null === $data ) {
                    // Forsøk å håndtere skjulte kontrolltegn / kommentarer
                    $cleaned = preg_replace( '/^\s*<!--|-->\s*$/', '', $raw );
                    $data    = json_decode( $cleaned, true );
                }
                if ( null !== $data ) {
                    $out[] = $data;
                }
            }
        }
        return $out;
    }

    /**
     * Plukk ut alle objekter som ser ut som et Event-schema.
     */
    private function collect_event_nodes( $data ) {
        $result = array();
        if ( ! is_array( $data ) ) {
            return $result;
        }
        $event_types = array( 'Event', 'EventSeries', 'BusinessEvent', 'Conference', 'CourseInstance', 'EducationEvent', 'PublicationEvent', 'SocialEvent', 'WorkshopEvent' );

        // @graph wrapper
        if ( isset( $data['@graph'] ) && is_array( $data['@graph'] ) ) {
            foreach ( $data['@graph'] as $node ) {
                $result = array_merge( $result, $this->collect_event_nodes( $node ) );
            }
        }

        // Type-sjekk
        if ( isset( $data['@type'] ) ) {
            $types = (array) $data['@type'];
            foreach ( $types as $t ) {
                if ( in_array( $t, $event_types, true ) ) {
                    $result[] = $data;
                    break;
                }
            }
        }

        // Numerisk array av objekter
        if ( $this->is_list( $data ) ) {
            foreach ( $data as $item ) {
                if ( is_array( $item ) ) {
                    $result = array_merge( $result, $this->collect_event_nodes( $item ) );
                }
            }
        }

        return $result;
    }

    private function is_list( $arr ) {
        if ( ! is_array( $arr ) ) return false;
        $i = 0;
        foreach ( array_keys( $arr ) as $k ) {
            if ( $k !== $i++ ) return false;
        }
        return true;
    }

    /**
     * Normaliser et JSON-LD Event-objekt til vårt internformat.
     */
    private function normalize_event( $node, $base_url ) {
        $title = '';
        if ( isset( $node['name'] ) ) {
            $title = is_array( $node['name'] ) ? ( $node['name'][0] ?? '' ) : (string) $node['name'];
        }
        if ( '' === $title ) {
            return null;
        }

        $start = isset( $node['startDate'] ) ? $node['startDate'] : '';
        if ( ! $start ) {
            return null;
        }
        $start_ts = $this->parse_iso_date( $start );
        if ( ! $start_ts ) {
            return null;
        }
        $end_ts = isset( $node['endDate'] ) ? $this->parse_iso_date( $node['endDate'] ) : null;

        $desc = '';
        if ( isset( $node['description'] ) ) {
            $desc = is_array( $node['description'] ) ? ( $node['description'][0] ?? '' ) : (string) $node['description'];
            $desc = wp_strip_all_tags( $desc );
            if ( mb_strlen( $desc ) > 1500 ) {
                $desc = mb_substr( $desc, 0, 1500 ) . '…';
            }
        }

        $location = '';
        if ( isset( $node['location'] ) ) {
            $loc = $node['location'];
            if ( is_string( $loc ) ) {
                $location = $loc;
            } elseif ( is_array( $loc ) ) {
                // location kan være single object eller liste
                $picks = $this->is_list( $loc ) ? $loc : array( $loc );
                $names = array();
                foreach ( $picks as $p ) {
                    if ( ! is_array( $p ) ) continue;
                    $n = isset( $p['name'] ) ? ( is_array( $p['name'] ) ? ( $p['name'][0] ?? '' ) : $p['name'] ) : '';
                    if ( ! $n && isset( $p['address'] ) ) {
                        $addr = $p['address'];
                        if ( is_string( $addr ) ) {
                            $n = $addr;
                        } elseif ( is_array( $addr ) ) {
                            $bits = array();
                            foreach ( array( 'streetAddress', 'addressLocality', 'addressRegion' ) as $f ) {
                                if ( ! empty( $addr[ $f ] ) ) $bits[] = $addr[ $f ];
                            }
                            $n = implode( ', ', $bits );
                        }
                    }
                    if ( $n ) $names[] = $n;
                }
                $location = implode( ' / ', $names );
            }
        }

        $url = '';
        if ( ! empty( $node['url'] ) ) {
            $url = is_array( $node['url'] ) ? ( $node['url'][0] ?? '' ) : $node['url'];
        }
        if ( '' === $url ) {
            $url = $base_url;
        }

        // "all_day" – hvis startDate kun er YYYY-MM-DD uten klokkeslett
        $all_day = (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start );

        return array(
            'title'       => trim( $title ),
            'description' => $desc,
            'location'    => trim( $location ),
            'url'         => $url,
            'start_ts'    => $start_ts,
            'end_ts'      => $end_ts,
            'all_day'     => $all_day,
            'source'      => 'jsonld',
        );
    }

    private function parse_iso_date( $s ) {
        if ( ! $s || ! is_string( $s ) ) return null;
        $ts = strtotime( $s );
        return $ts ? $ts : null;
    }

    private function extract_ical_link( $html, $base_url ) {
        // <link rel="alternate" type="text/calendar" href="...">
        if ( preg_match_all( '/<link\b[^>]*>/i', $html, $m ) ) {
            foreach ( $m[0] as $tag ) {
                if ( ! preg_match( '/type=["\']text\/calendar["\']/i', $tag ) ) continue;
                if ( preg_match( '/href=["\']([^"\']+)["\']/i', $tag, $h ) ) {
                    return $this->absolute_url( $h[1], $base_url );
                }
            }
        }
        // <a href="*.ics"> – fallback
        if ( preg_match( '/href=["\']([^"\']+\.ics(?:\?[^"\']*)?)["\']/i', $html, $h ) ) {
            return $this->absolute_url( $h[1], $base_url );
        }
        return '';
    }

    private function absolute_url( $url, $base ) {
        if ( preg_match( '|^https?://|i', $url ) ) return $url;
        $p = wp_parse_url( $base );
        if ( ! $p || empty( $p['host'] ) ) return $url;
        $root = $p['scheme'] . '://' . $p['host'];
        if ( strpos( $url, '/' ) === 0 ) {
            return $root . $url;
        }
        $path = isset( $p['path'] ) ? rtrim( dirname( $p['path'] ), '/' ) : '';
        return $root . $path . '/' . $url;
    }

    /**
     * Lagre et event som CPT arrangement, dedup via stabil UID.
     *
     * @return bool true hvis ny post ble laget.
     */
    private function upsert_event( $ev, $src ) {
        // Bestem faktisk kilde basert på event-URL (kan avvike fra siden vi skannet).
        $actual_src = $this->find_kilde_by_url( $ev['url'] ?? '', $src );
        // Skip hvis den faktiske kilden er deaktivert.
        if ( ! empty( $actual_src ) && isset( $actual_src['active'] ) && empty( $actual_src['active'] ) ) {
            return false;
        }
        $src = $actual_src;
        $uid = $this->stable_uid( $src['id'] ?? '', $ev['title'] ?? '', $ev['start_ts'] ?? 0 );

        $existing = get_posts( array(
            'post_type'        => BAE_Kalender_Arrangement_CPT::POST_TYPE,
            'post_status'      => array( 'publish', 'draft', 'pending' ),
            'meta_key'         => '_bae_external_uid',
            'meta_value'       => $uid,
            'posts_per_page'   => 1,
            'fields'           => 'ids',
            'suppress_filters' => true,
        ) );
        if ( ! empty( $existing ) ) {
            return false;
        }

        $post_id = wp_insert_post( array(
            'post_type'    => BAE_Kalender_Arrangement_CPT::POST_TYPE,
            'post_status'  => 'publish',
            'post_title'   => $ev['title'],
            'post_content' => $ev['description'] ?? '',
        ), true );
        if ( is_wp_error( $post_id ) || ! $post_id ) {
            return false;
        }

        $start_iso = gmdate( 'Y-m-d\TH:i', (int) $ev['start_ts'] );
        $end_iso   = ! empty( $ev['end_ts'] ) ? gmdate( 'Y-m-d\TH:i', (int) $ev['end_ts'] ) : '';

        update_post_meta( $post_id, '_bae_external_uid', $uid );
        update_post_meta( $post_id, '_bae_external_src', isset( $src['id'] ) ? $src['id'] : '' );
        update_post_meta( $post_id, '_bae_start',        $start_iso );
        update_post_meta( $post_id, '_bae_end',          $end_iso );
        update_post_meta( $post_id, '_bae_all_day',      ! empty( $ev['all_day'] ) ? 1 : 0 );
        update_post_meta( $post_id, '_bae_sted',         $ev['location'] ?? '' );
        update_post_meta( $post_id, '_bae_url',          $ev['url'] ?? '' );
        update_post_meta( $post_id, '_bae_kilde_id',     isset( $src['id'] ) ? $src['id'] : '' );
        update_post_meta( $post_id, '_bae_bransje',      '' );
        update_post_meta( $post_id, '_bae_type',         '' );
        update_post_meta( $post_id, '_bae_color',        '' );

        return true;
    }

    /**
     * Finn beste matchende kilde basert på event-URL-domene.
     * Returnerer original-kilden hvis ingen annen matcher.
     */
    /**
     * Slett ALLE auto-genererte CPT-arrangementer (events med _bae_external_uid meta).
     * Beholder manuelt opprettede arrangementer.
     *
     * @return int Antall slettet.
     */
    public function delete_all_scanned() {
        $posts = get_posts( array(
            'post_type'      => BAE_Kalender_Arrangement_CPT::POST_TYPE,
            'post_status'    => array( 'publish', 'draft', 'pending', 'trash' ),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => '_bae_external_uid',
        ) );
        $count = 0;
        foreach ( $posts as $post_id ) {
            wp_delete_post( $post_id, true );
            $count++;
        }
        return $count;
    }

    /**
     * Re-attribuer eksisterende CPT-arrangementer basert på event-URL-domene.
     * Oppdaterer _bae_kilde_id på events der domene matcher en annen kilde.
     *
     * @return array{updated:int, deactivated:int}
     */
    public function reattribute_events() {
        $stats = array( 'updated' => 0, 'deactivated' => 0 );
        $sources = $this->repo->get_feeds();
        if ( empty( $sources ) ) return $stats;

        $by_id = array();
        foreach ( $sources as $s ) {
            if ( ! empty( $s['id'] ) ) $by_id[ $s['id'] ] = $s;
        }

        $posts = get_posts( array(
            'post_type'      => BAE_Kalender_Arrangement_CPT::POST_TYPE,
            'post_status'    => array( 'publish', 'draft', 'pending' ),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'meta_key'       => '_bae_external_uid',
        ) );

        foreach ( $posts as $post_id ) {
            $url = get_post_meta( $post_id, '_bae_url', true );
            if ( empty( $url ) ) continue;
            $current_id = get_post_meta( $post_id, '_bae_kilde_id', true );
            $current_src = isset( $by_id[ $current_id ] ) ? $by_id[ $current_id ] : array();
            $new_src = $this->find_kilde_by_url( $url, $current_src );
            if ( empty( $new_src['id'] ) || $new_src['id'] === $current_id ) continue;
            update_post_meta( $post_id, '_bae_kilde_id', $new_src['id'] );
            $stats['updated']++;
        }
        return $stats;
    }

    public function find_kilde_by_url( $event_url, $default_src ) {
        if ( empty( $event_url ) ) {
            return $default_src;
        }
        $event_host = wp_parse_url( $event_url, PHP_URL_HOST );
        if ( ! $event_host ) {
            return $default_src;
        }
        $event_host = preg_replace( '#^www\.#', '', mb_strtolower( $event_host ) );

        // Match kun mot 'lenke' (selskapets offisielle nettside), ikke events_url/ical
        // som ofte kan peke til andre domener (Eventbrite, Teams, deltakerlister osv).
        $sources = $this->repo->get_feeds();
        foreach ( $sources as $src ) {
            if ( empty( $src['lenke'] ) ) continue;
            $host = wp_parse_url( $src['lenke'], PHP_URL_HOST );
            if ( ! $host ) continue;
            $host = preg_replace( '#^www\.#', '', mb_strtolower( $host ) );
            if ( $host === $event_host ) {
                return $src;
            }
        }
        return $default_src;
    }

    /**
     * Hent ut dato fra event-URL-slug. Støtter:
     *  - YYYYMMDD prefix (f.eks. 20260604-byggchat-...)
     *  - YYYY-MM-DD (f.eks. 2024-05-30-event)
     *  - DD-MMM-YY[YY] (f.eks. 30-mai24, 30-may-2024)
     *  - Bare 4-sifret år (f.eks. -2024-)
     *
     * @return array{year:int|null, month:int|null, day:int|null}
     */
    private function extract_date_from_url( $url ) {
        $r = array( 'year' => null, 'month' => null, 'day' => null );
        if ( empty( $url ) ) return $r;

        $slug = $url;
        if ( preg_match( '~/([^/?#]+)/?$~', $url, $m ) ) {
            $slug = $m[1];
        }
        $slug = mb_strtolower( $slug );

        $month_map = array(
            'januar' => 1, 'februar' => 2, 'mars' => 3, 'april' => 4,
            'mai' => 5, 'juni' => 6, 'juli' => 7, 'august' => 8,
            'september' => 9, 'oktober' => 10, 'november' => 11, 'desember' => 12,
            'jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4,
            'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'sept' => 9,
            'okt' => 10, 'nov' => 11, 'des' => 12,
            'may' => 5, 'oct' => 10, 'dec' => 12,
        );
        $month_names_re = implode( '|', array_keys( $month_map ) );

        // 1) YYYYMMDD prefix eller hvor som helst i URL
        if ( preg_match( '#(20\d{2})(\d{2})(\d{2})#', $url, $m ) ) {
            $r['year']  = (int) $m[1];
            $r['month'] = (int) $m[2];
            $r['day']   = (int) $m[3];
            return $r;
        }

        // 2) YYYY-MM-DD
        if ( preg_match( '#(20\d{2})-(\d{1,2})-(\d{1,2})#', $url, $m ) ) {
            $r['year']  = (int) $m[1];
            $r['month'] = (int) $m[2];
            $r['day']   = (int) $m[3];
            return $r;
        }

        // 3) DD-MMM-YY[YY] eller DDMMMYY[YY] (norske eller engelske forkortelser)
        if ( preg_match( '#(?:^|-)(\d{1,2})-?(' . $month_names_re . ')-?(\d{2,4})#i', $slug, $m ) ) {
            $year = (int) $m[3];
            if ( $year < 100 ) {
                $year += 2000;
            }
            $mon_key = mb_strtolower( $m[2] );
            $r['year']  = $year;
            $r['month'] = isset( $month_map[ $mon_key ] ) ? $month_map[ $mon_key ] : null;
            $r['day']   = (int) $m[1];
            return $r;
        }

        // 4) Bare 4-sifret år
        if ( preg_match( '~(?:^|[/_-])(20\d{2})(?:[/_-]|$)~', $slug, $m ) ) {
            $r['year'] = (int) $m[1];
            return $r;
        }

        return $r;
    }

    private function stable_uid( $src_id, $title, $start_ts ) {
        return 'bae_scan_' . substr( md5( $src_id . '|' . mb_strtolower( $title ) . '|' . (int) $start_ts ), 0, 16 );
    }
}
