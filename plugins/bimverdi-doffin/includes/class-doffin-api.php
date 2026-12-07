<?php
/**
 * Doffin API-klient med transient-caching.
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Klient mot Doffin Public API v2.
 *
 * @link https://betaapi.doffin.no/public/v2
 * @link https://dof-notices-prod-api.developer.azure-api.net/
 */
class BIMverdi_Doffin_API {

	/**
	 * Hent settings.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'api_key'        => '',
			'api_base'       => 'https://api.doffin.no',
			'endpoint_path'  => '/public/v2/search',
			'cache_minutes'  => 60,
			'default_status' => 'ACTIVE',
			'results_limit'  => 10,
		);
		$saved = get_option( 'bimverdi_doffin_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Hent valgte CPV-koder.
	 *
	 * @return string[]
	 */
	public static function get_selected_cpv() {
		$codes = get_option( 'bimverdi_doffin_selected_cpv', array() );
		if ( ! is_array( $codes ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'strval', $codes ) ) ) );
	}

	/**
	 * Søk etter anbud i Doffin.
	 *
	 * @param array $args Argumenter.
	 * @return array|WP_Error
	 */
	public static function search( $args = array() ) {
		$settings = self::get_settings();

		$defaults = array(
			'cpv_codes' => self::get_selected_cpv(),
			'per_page'  => isset( $settings['results_limit'] ) ? (int) $settings['results_limit'] : 10,
			'page'      => 1,
			'status'    => isset( $settings['default_status'] ) ? $settings['default_status'] : 'ACTIVE',
			'search'    => '',
			'sort'      => 'PUBLICATION_DATE_DESC',
			'location'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		if ( empty( $settings['api_key'] ) ) {
			self::log( 'API-nøkkel mangler – avbryter kall.' );
			return new WP_Error(
				'bimverdi_doffin_no_api_key',
				__( 'Doffin API-nøkkel mangler. Gå til Innstillinger → BAE anbudskunngjøringer - Doffin og lim inn nøkkelen din.', 'bimverdi-doffin' )
			);
		}

		$cache_args = $args;
		ksort( $cache_args );
		$cache_key = 'bimverdi_doffin_' . md5( wp_json_encode( $cache_args ) );

		$cached = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$query = array(
			'numHitsPerPage' => max( 1, min( 50, (int) $args['per_page'] ) ),
			'page'           => max( 1, (int) $args['page'] ),
			'sortBy'         => in_array( $args['sort'], array( 'PUBLICATION_DATE_DESC', 'PUBLICATION_DATE_ASC' ), true ) ? $args['sort'] : 'PUBLICATION_DATE_DESC',
		);

		if ( ! empty( $args['cpv_codes'] ) ) {
			// Doffin krever gjentatt parameter: cpvCode=X&cpvCode=Y
			$query['cpvCode'] = array_map( 'sanitize_text_field', (array) $args['cpv_codes'] );
		}

		if ( ! empty( $args['status'] ) && in_array( $args['status'], array( 'ACTIVE', 'EXPIRED', 'AWARDED' ), true ) ) {
			$query['status'] = $args['status'];
		}

		if ( ! empty( $args['search'] ) ) {
			$query['searchString'] = sanitize_text_field( $args['search'] );
		}

		if ( ! empty( $args['location'] ) ) {
			// Stoett baade enkel streng og komma-separert liste; sendes som gjentatt parameter.
			$loc = is_array( $args['location'] ) ? $args['location'] : explode( ',', (string) $args['location'] );
			$loc = array_filter( array_map( 'trim', array_map( 'sanitize_text_field', $loc ) ) );
			if ( count( $loc ) === 1 ) {
				$query['location'] = reset( $loc );
			} elseif ( count( $loc ) > 1 ) {
				$query['location'] = $loc;
			}
		}

		$api_base      = ! empty( $settings['api_base'] ) ? untrailingslashit( $settings['api_base'] ) : BIMVERDI_DOFFIN_API_BASE;
		$endpoint_path = ! empty( $settings['endpoint_path'] ) ? '/' . ltrim( $settings['endpoint_path'], '/' ) : '/notices';

		// Bygg query-streng manuelt: array-verdier blir til gjentatte parametre (key=v1&key=v2).
		$parts = array();
		foreach ( $query as $k => $v ) {
			if ( is_array( $v ) ) {
				foreach ( $v as $vv ) {
					$parts[] = rawurlencode( $k ) . '=' . rawurlencode( $vv );
				}
			} else {
				$parts[] = rawurlencode( $k ) . '=' . rawurlencode( $v );
			}
		}
		$url = $api_base . $endpoint_path . ( $parts ? '?' . implode( '&', $parts ) : '' );

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Ocp-Apim-Subscription-Key' => $settings['api_key'],
					'Accept'                    => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			self::log( 'wp_remote_get-feil: ' . $response->get_error_message(), array( 'url' => $url ) );
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = wp_remote_retrieve_body( $response );

		if ( 200 !== $code ) {
			self::log(
				sprintf( 'HTTP %d fra Doffin API', $code ),
				array(
					'url'  => $url,
					'body' => substr( $body, 0, 300 ),
				)
			);
			return new WP_Error(
				'bimverdi_doffin_http_error',
				sprintf(
					/* translators: 1: HTTP statuskode, 2: API respons. */
					__( 'Doffin API returnerte feilkode %1$d. Respons: %2$s', 'bimverdi-doffin' ),
					$code,
					wp_strip_all_tags( substr( $body, 0, 300 ) )
				)
			);
		}

		$data = json_decode( $body, true );
		if ( null === $data ) {
			self::log( 'Ugyldig JSON fra Doffin API', array( 'body' => substr( $body, 0, 300 ) ) );
			return new WP_Error(
				'bimverdi_doffin_invalid_json',
				__( 'Kunne ikke tolke svar fra Doffin API.', 'bimverdi-doffin' )
			);
		}

		$normalized = self::normalize_response( $data );

		$cache_ttl = max( 1, (int) $settings['cache_minutes'] ) * MINUTE_IN_SECONDS;
		set_transient( $cache_key, $normalized, $cache_ttl );

		return $normalized;
	}

	/**
	 * Normaliser API-svar.
	 *
	 * @param array $data Råsvar.
	 * @return array
	 */
	/**
	 * Pakk ut en menneskelig streng fra Doffins ulike shapes:
	 * string, {name: "..."}, {nb: "..."}, {value: "..."}, eller liste av objekter.
	 */
	protected static function stringify( $val ) {
		if ( is_string( $val ) ) {
			return trim( $val );
		}
		if ( is_numeric( $val ) ) {
			return (string) $val;
		}
		if ( ! is_array( $val ) ) {
			return '';
		}
		foreach ( array( 'name', 'nb', 'no', 'value', 'text', 'label' ) as $k ) {
			if ( isset( $val[ $k ] ) && is_string( $val[ $k ] ) ) {
				return trim( $val[ $k ] );
			}
		}
		if ( isset( $val[0] ) ) {
			return self::stringify( $val[0] );
		}
		return '';
	}

	protected static function normalize_response( $data ) {
		$hits  = array();
		$total = 0;
		foreach ( array( 'totalHits', 'total', 'numHits', 'totalCount', 'hits_total', 'numberOfNotices', 'count' ) as $tk ) {
			if ( isset( $data[ $tk ] ) && is_numeric( $data[ $tk ] ) ) {
				$total = (int) $data[ $tk ];
				break;
			}
		}
		$raw   = array();

		if ( isset( $data['hits'] ) && is_array( $data['hits'] ) ) {
			$raw = $data['hits'];
		} elseif ( isset( $data['results'] ) && is_array( $data['results'] ) ) {
			$raw = $data['results'];
		} elseif ( isset( $data['notices'] ) && is_array( $data['notices'] ) ) {
			$raw = $data['notices'];
		} elseif ( isset( $data[0] ) ) {
			$raw = $data;
		}

		foreach ( $raw as $item ) {
			$doffin_id = '';
			foreach ( array( 'doffinId', 'noticeId', 'id', 'reference' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$doffin_id = (string) $item[ $key ];
					break;
				}
			}

			$title = '';
			foreach ( array( 'title', 'heading', 'name' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$title = self::stringify( $item[ $key ] );
					if ( $title !== '' ) break;
				}
			}

			$buyer = '';
			foreach ( array( 'buyer', 'buyerName', 'contractingAuthority', 'organisationName', 'organization' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$buyer = self::stringify( $item[ $key ] );
					if ( $buyer !== '' ) break;
				}
			}

			$published = '';
			foreach ( array( 'publicationDate', 'publishedDate', 'issueDate', 'issuedDate' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$published = (string) $item[ $key ];
					break;
				}
			}

			$deadline = '';
			foreach ( array( 'deadline', 'submissionDeadline', 'tenderDeadline', 'closingDate' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$deadline = (string) $item[ $key ];
					break;
				}
			}

			$description = '';
			foreach ( array( 'description', 'summary', 'shortDescription' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$description = self::stringify( $item[ $key ] );
					if ( $description !== '' ) break;
				}
			}

			$cpv = array();
			if ( isset( $item['cpvCodes'] ) && is_array( $item['cpvCodes'] ) ) {
				$cpv = array_map( 'strval', $item['cpvCodes'] );
			} elseif ( isset( $item['cpv'] ) && is_array( $item['cpv'] ) ) {
				$cpv = array_map( 'strval', $item['cpv'] );
			} elseif ( ! empty( $item['mainCpvCode'] ) ) {
				$cpv = array( (string) $item['mainCpvCode'] );
			}

			$location = '';
			foreach ( array( 'location', 'locationName', 'place' ) as $key ) {
				if ( ! empty( $item[ $key ] ) ) {
					$location = self::stringify( $item[ $key ] );
					if ( $location !== '' ) break;
				}
			}

			$value = '';
			if ( ! empty( $item['estimatedValue'] ) ) {
				$value = is_array( $item['estimatedValue'] )
					? ( isset( $item['estimatedValue']['amount'] ) ? $item['estimatedValue']['amount'] : '' )
					: $item['estimatedValue'];
			}

			$url = '';
			if ( $doffin_id ) {
				$url = 'https://www.doffin.no/notices/' . rawurlencode( $doffin_id );
			} elseif ( ! empty( $item['url'] ) ) {
				$url = $item['url'];
			}

			$hits[] = array(
				'doffin_id'   => $doffin_id,
				'title'       => $title,
				'buyer'       => $buyer,
				'published'   => $published,
				'deadline'    => $deadline,
				'description' => $description,
				'cpv'         => $cpv,
				'location'    => $location,
				'value'       => $value,
				'url'         => $url,
			);
		}

		return array(
			'total' => $total ? $total : count( $hits ),
			'hits'  => $hits,
		);
	}

	/**
	 * Skriv en kort feilmelding til WP debug.log.
	 *
	 * Logger kun når både WP_DEBUG og WP_DEBUG_LOG er aktivert. Filteret
	 * 'bimverdi_doffin_enable_log' lar deg overstyre dette.
	 *
	 * @param string $message Kort beskrivelse av feilen.
	 * @param array  $context Tilleggsdata.
	 */
	public static function log( $message, $context = array() ) {
		$enabled = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) && ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG );
		$enabled = apply_filters( 'bimverdi_doffin_enable_log', $enabled, $message, $context );

		if ( ! $enabled ) {
			return;
		}

		$line = '[BIMverdi Doffin] ' . $message;
		if ( ! empty( $context ) ) {
			$line .= ' | ' . wp_json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}

		error_log( $line ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Tøm hele cachen.
	 */
	public static function clear_cache() {
		global $wpdb;
		$wpdb->query(
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE '_transient_bimverdi_doffin_%'
			    OR option_name LIKE '_transient_timeout_bimverdi_doffin_%'"
		);
	}
}