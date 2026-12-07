<?php
/**
 * REST-API for filtrert anbudsliste.
 *
 *   GET /wp-json/bimverdi-doffin/v1/notices
 *     ?cpv=45000000,71000000   (valgfri - filtreres til adminens utvalg)
 *     &nuts=NO081,NO082        (valgfri - fallback til brukerens profil)
 *     &per_page=25 &page=0 &search=...
 *
 *   GET /wp-json/bimverdi-doffin/v1/options
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BIMverdi_Doffin_Rest_Api {

	const NS = 'bimverdi-doffin/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/notices',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_notices' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'cpv'      => array( 'type' => 'string' ),
					'nuts'     => array( 'type' => 'string' ),
					'page'     => array( 'type' => 'integer', 'default' => 1 ),
					'per_page' => array( 'type' => 'integer', 'default' => 25 ),
					'search'   => array( 'type' => 'string' ),
					'status'   => array( 'type' => 'string' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/options',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_options' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public static function permission_logged_in() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Du maa vaere innlogget for aa se Doffin-feeden.', 'bimverdi-doffin' ),
				array( 'status' => 401 )
			);
		}
		return true;
	}

	public static function get_notices( WP_REST_Request $request ) {
		$active_cpv = BIMverdi_Doffin_API::get_selected_cpv();
		$valid_nuts = bimverdi_doffin_fylker();

		$req_cpv = trim( (string) $request->get_param( 'cpv' ) );
		if ( '' !== $req_cpv ) {
			$req_cpv = array_filter( array_map( 'trim', explode( ',', $req_cpv ) ) );
			$cpv     = array_values( array_intersect( $req_cpv, $active_cpv ) );
		} else {
			$cpv = $active_cpv;
		}

		$req_nuts = trim( (string) $request->get_param( 'nuts' ) );
		if ( '' !== $req_nuts ) {
			$req_nuts = array_filter( array_map( 'trim', explode( ',', $req_nuts ) ) );
			$nuts     = array_values( array_intersect( $req_nuts, array_keys( $valid_nuts ) ) );
		} else {
			$nuts = BIMverdi_Doffin_User_Profile::get_user_fylker();
		}

		$args = array(
			'cpv_codes' => $cpv,
			'per_page'  => min( 50, max( 1, (int) $request->get_param( 'per_page' ) ) ),
			'page'      => max( 1, (int) $request->get_param( 'page' ) ),
		);

		$status = trim( (string) $request->get_param( 'status' ) );
		if ( '' !== $status ) {
			$args['status'] = $status;
		}

		$search = trim( (string) $request->get_param( 'search' ) );
		if ( '' !== $search ) {
			$args['search'] = $search;
		}

		if ( ! empty( $nuts ) ) {
			$args['location'] = implode( ',', $nuts );
		}

		$result = BIMverdi_Doffin_API::search( $args );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'filter' => array( 'cpv' => $cpv, 'nuts' => $nuts ),
				'items'  => isset( $result['hits'] ) ? $result['hits'] : array(),
				'total'  => isset( $result['total'] ) ? (int) $result['total'] : 0,
			)
		);
	}

	public static function get_options() {
		$cpv_active = BIMverdi_Doffin_API::get_selected_cpv();
		$groups     = BIMverdi_Doffin_CPV_Codes::get_grouped_codes();
		$flat       = BIMverdi_Doffin_CPV_Codes::get_all_flat();

		// Flat CPV (for bakoverkompatibilitet, ikke brukt av ny frontend)
		$cpv = array();
		foreach ( $cpv_active as $code ) {
			$cpv[ $code ] = isset( $flat[ $code ] ) ? $flat[ $code ] : $code;
		}

		// Gruppert: bare grupper der minst én kode er aktiv i admin
		$cpv_groups = array();
		foreach ( $groups as $division => $group ) {
			$active_in_group = array();
			foreach ( $group['codes'] as $code => $label ) {
				if ( in_array( (string) $code, $cpv_active, true ) ) {
					$active_in_group[] = (string) $code;
				}
			}
			if ( ! empty( $active_in_group ) ) {
				$cpv_groups[ $division ] = array(
					'label' => $group['label'],
					'codes' => $active_in_group,
				);
			}
		}

		return rest_ensure_response(
			array(
				'cpv'         => $cpv,
				'cpv_groups'  => $cpv_groups,
				'fylker'      => bimverdi_doffin_fylker(),
				'user_fylker' => BIMverdi_Doffin_User_Profile::get_user_fylker(),
			)
		);
	}
}
