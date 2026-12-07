<?php
/**
 * Lettvekts iCal-parser. Støtter VEVENT-blokker med vanlige felter og
 * enkle RRULE-regler (DAILY / WEEKLY / MONTHLY / YEARLY) inntil 24 mnd frem i tid.
 *
 * Ingen eksterne avhengigheter.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_ICal_Parser {

    /**
     * Parser en iCal-streng og returnerer en liste med arrangementer.
     *
     * @param string $ics      Innhold fra iCal-feed.
     * @param int    $expand_until_ts  Eksempel-tidspunkt RRULE skal utvides til.
     * @return array Liste av events: title, description, location, start, end, all_day, uid, url
     */
    public static function parse( $ics, $expand_until_ts = 0 ) {
        if ( empty( $ics ) ) {
            return array();
        }

        // Normaliser linjeavslutninger og brett ut linje-folding (CRLF + space/tab).
        $ics  = str_replace( array( "\r\n", "\r" ), "\n", $ics );
        $ics  = preg_replace( "/\n[ \t]/", '', $ics );
        $rows = explode( "\n", $ics );

        $events     = array();
        $current    = null;
        $in_event   = false;
        $in_alarm   = false;

        foreach ( $rows as $row ) {
            $row = trim( $row, "\n" );
            if ( '' === $row ) {
                continue;
            }

            if ( 'BEGIN:VEVENT' === $row ) {
                $in_event = true;
                $current  = array(
                    'uid'         => '',
                    'title'       => '',
                    'description' => '',
                    'location'    => '',
                    'url'         => '',
                    'start'       => null,
                    'end'         => null,
                    'all_day'     => false,
                    'categories'  => array(),
                    'rrule'       => '',
                );
                continue;
            }
            if ( 'END:VEVENT' === $row ) {
                if ( $current && $current['start'] ) {
                    $events[] = $current;
                }
                $in_event = false;
                $current  = null;
                continue;
            }
            if ( ! $in_event ) {
                continue;
            }
            if ( 'BEGIN:VALARM' === $row ) {
                $in_alarm = true;
                continue;
            }
            if ( 'END:VALARM' === $row ) {
                $in_alarm = false;
                continue;
            }
            if ( $in_alarm ) {
                continue;
            }

            // Del på første kolon (men ta vare på params før det).
            $colon = strpos( $row, ':' );
            if ( false === $colon ) {
                continue;
            }
            $left  = substr( $row, 0, $colon );
            $value = substr( $row, $colon + 1 );

            // Property kan ha parametere etter semikolon: f.eks. DTSTART;TZID=Europe/Oslo:20260601T100000
            $parts    = explode( ';', $left );
            $property = strtoupper( array_shift( $parts ) );
            $params   = array();
            foreach ( $parts as $p ) {
                $kv = explode( '=', $p, 2 );
                if ( 2 === count( $kv ) ) {
                    $params[ strtoupper( $kv[0] ) ] = $kv[1];
                }
            }

            switch ( $property ) {
                case 'UID':
                    $current['uid'] = self::unescape( $value );
                    break;
                case 'SUMMARY':
                    $current['title'] = self::unescape( $value );
                    break;
                case 'DESCRIPTION':
                    $current['description'] = self::unescape( $value );
                    break;
                case 'LOCATION':
                    $current['location'] = self::unescape( $value );
                    break;
                case 'URL':
                    $current['url'] = self::unescape( $value );
                    break;
                case 'CATEGORIES':
                    $cats = array_map( 'trim', explode( ',', self::unescape( $value ) ) );
                    $current['categories'] = array_filter( $cats );
                    break;
                case 'DTSTART':
                    $current['start']   = self::parse_datetime( $value, $params );
                    $current['all_day'] = isset( $params['VALUE'] ) && 'DATE' === strtoupper( $params['VALUE'] );
                    break;
                case 'DTEND':
                    $current['end'] = self::parse_datetime( $value, $params );
                    break;
                case 'RRULE':
                    $current['rrule'] = $value;
                    break;
            }
        }

        // Utvid RRULE-events (enkel støtte).
        if ( $expand_until_ts > 0 ) {
            $expanded = array();
            foreach ( $events as $ev ) {
                if ( empty( $ev['rrule'] ) ) {
                    $expanded[] = $ev;
                    continue;
                }
                $occurrences = self::expand_rrule( $ev, $expand_until_ts );
                foreach ( $occurrences as $occ ) {
                    $expanded[] = $occ;
                }
            }
            return $expanded;
        }

        return $events;
    }

    /**
     * Parser dato/dato-tid streng fra iCal.
     *
     * @param string $value
     * @param array  $params
     * @return int|null Unix timestamp (UTC).
     */
    private static function parse_datetime( $value, $params ) {
        $value = trim( $value );
        if ( '' === $value ) {
            return null;
        }

        // Heldagsformat: YYYYMMDD
        if ( preg_match( '/^\d{8}$/', $value ) ) {
            $dt = DateTime::createFromFormat( 'Ymd|', $value, new DateTimeZone( 'UTC' ) );
            return $dt ? $dt->getTimestamp() : null;
        }

        // Med klokkeslett: YYYYMMDDTHHMMSS evt. med Z (UTC) eller TZID-param.
        if ( preg_match( '/^(\d{8}T\d{6})(Z?)$/', $value, $m ) ) {
            $is_utc = ( 'Z' === $m[2] );
            $tz_id  = $is_utc ? 'UTC' : ( isset( $params['TZID'] ) ? $params['TZID'] : 'UTC' );
            try {
                $tz = new DateTimeZone( $tz_id );
            } catch ( Exception $e ) {
                $tz = new DateTimeZone( 'UTC' );
            }
            $dt = DateTime::createFromFormat( 'Ymd\THis', $m[1], $tz );
            return $dt ? $dt->getTimestamp() : null;
        }

        // Fall-back: la PHP forsøke.
        $ts = strtotime( $value );
        return $ts ? $ts : null;
    }

    /**
     * Reverser iCal-eskaping i tekstfelter.
     */
    private static function unescape( $value ) {
        $value = str_replace( array( '\\n', '\\N' ), "\n", $value );
        $value = str_replace( array( '\\,', '\\;', '\\\\' ), array( ',', ';', '\\' ), $value );
        return $value;
    }

    /**
     * Veldig enkel RRULE-utvidelse. Genererer inntil 200 forekomster eller fram til $until_ts.
     *
     * @param array $event
     * @param int   $until_ts
     * @return array
     */
    private static function expand_rrule( $event, $until_ts ) {
        $rrule = self::parse_rrule( $event['rrule'] );
        if ( empty( $rrule['FREQ'] ) ) {
            return array( $event );
        }

        $freq  = strtoupper( $rrule['FREQ'] );
        $count = isset( $rrule['COUNT'] ) ? (int) $rrule['COUNT'] : 0;
        $until = isset( $rrule['UNTIL'] ) ? self::parse_datetime( $rrule['UNTIL'], array() ) : 0;
        $intvl = isset( $rrule['INTERVAL'] ) ? max( 1, (int) $rrule['INTERVAL'] ) : 1;

        $end_ts = $until_ts;
        if ( $until > 0 && $until < $end_ts ) {
            $end_ts = $until;
        }

        $duration = ( $event['end'] && $event['start'] ) ? ( $event['end'] - $event['start'] ) : 0;
        $occurs   = array();
        $start    = $event['start'];
        $i        = 0;
        $hard_cap = 200;

        while ( $start <= $end_ts && $i < $hard_cap ) {
            if ( $count > 0 && $i >= $count ) {
                break;
            }
            $clone           = $event;
            $clone['start']  = $start;
            $clone['end']    = $duration > 0 ? ( $start + $duration ) : null;
            $clone['rrule']  = '';
            $occurs[]        = $clone;

            switch ( $freq ) {
                case 'DAILY':
                    $start = strtotime( '+' . $intvl . ' day', $start );
                    break;
                case 'WEEKLY':
                    $start = strtotime( '+' . $intvl . ' week', $start );
                    break;
                case 'MONTHLY':
                    $start = strtotime( '+' . $intvl . ' month', $start );
                    break;
                case 'YEARLY':
                    $start = strtotime( '+' . $intvl . ' year', $start );
                    break;
                default:
                    return $occurs;
            }
            $i++;
        }

        return empty( $occurs ) ? array( $event ) : $occurs;
    }

    private static function parse_rrule( $rrule ) {
        $out  = array();
        $bits = explode( ';', $rrule );
        foreach ( $bits as $bit ) {
            $kv = explode( '=', $bit, 2 );
            if ( 2 === count( $kv ) ) {
                $out[ strtoupper( $kv[0] ) ] = $kv[1];
            }
        }
        return $out;
    }
}
