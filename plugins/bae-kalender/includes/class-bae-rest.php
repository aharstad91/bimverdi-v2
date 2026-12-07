<?php
/**
 * Eksponerer et REST-endepunkt frontend kan polle for å hente
 * normaliserte events for en gitt måned.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_REST {

    /** @var BAE_Kalender_Feed_Repository */
    private $repo;

    public function __construct( BAE_Kalender_Feed_Repository $repo ) {
        $this->repo = $repo;
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    public function register_routes() {
        register_rest_route( 'bae-kalender/v1', '/events', array(
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => array( $this, 'get_events' ),
            'args'                => array(
                'year'    => array( 'type' => 'integer', 'required' => false ),
                'month'   => array( 'type' => 'integer', 'required' => false ),
                'bransje' => array( 'type' => 'string', 'required' => false ),
                'type'    => array( 'type' => 'string', 'required' => false ),
                'sted'    => array( 'type' => 'string', 'required' => false ),
                'q'       => array( 'type' => 'string', 'required' => false ),
            ),
        ) );
    }

    /**
     * REST-callback. Returnerer events for en måned, eller alle 'months_ahead'
     * måneder framover hvis year/month ikke oppgis.
     *
     * @param WP_REST_Request $req
     * @return WP_REST_Response
     */
    public function get_events( $req ) {
        $events = $this->repo->get_all_events();

        $year  = (int) $req->get_param( 'year' );
        $month = (int) $req->get_param( 'month' );

        $start_ts = 0;
        $end_ts   = 0;
        if ( $year && $month ) {
            $start_ts = mktime( 0, 0, 0, $month, 1, $year );
            $end_ts   = mktime( 0, 0, 0, $month + 1, 1, $year );
        }

        $filter_bransje = $req->get_param( 'bransje' );
        $filter_type    = $req->get_param( 'type' );
        $filter_sted    = $req->get_param( 'sted' );
        $q              = $req->get_param( 'q' );
        $q              = $q ? mb_strtolower( $q ) : '';

        $out = array();
        foreach ( $events as $ev ) {
            if ( ! $ev['start'] ) {
                continue;
            }
            if ( $start_ts && ( $ev['start'] >= $end_ts || ( $ev['end'] ?? $ev['start'] ) < $start_ts ) ) {
                continue;
            }
            if ( $filter_bransje && $ev['bransje'] !== $filter_bransje ) {
                continue;
            }
            if ( $filter_type && $ev['type'] !== $filter_type ) {
                continue;
            }
            if ( $filter_sted ) {
                $hay = mb_strtolower( $ev['sted_tag'] . ' ' . $ev['location'] );
                if ( false === mb_strpos( $hay, mb_strtolower( $filter_sted ) ) ) {
                    continue;
                }
            }
            if ( $q ) {
                $hay = mb_strtolower( $ev['title'] . ' ' . $ev['description'] . ' ' . $ev['location'] . ' ' . $ev['feed_name'] );
                if ( false === mb_strpos( $hay, $q ) ) {
                    continue;
                }
            }

            $out[] = array(
                'uid'         => $ev['uid'],
                'title'       => $ev['title'],
                'description' => $ev['description'],
                'location'    => $ev['location'],
                'url'         => $ev['url'],
                'start'       => $ev['start'],
                'end'         => $ev['end'],
                'all_day'     => ! empty( $ev['all_day'] ),
                'bransje'     => $ev['bransje'],
                'type'        => $ev['type'],
                'sted_tag'    => $ev['sted_tag'],
                'color'       => $ev['color'],
                'feed_name'   => $ev['feed_name'],
            );
        }

        return rest_ensure_response( $out );
    }
}
