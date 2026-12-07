<?php
/**
 * Registrer Gutenberg-blokk "Doffin anbudsliste".
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BIMverdi_Doffin_Block {

	public function register() {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			BIMVERDI_DOFFIN_DIR . 'blocks/anbud-liste',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	public function render( $attributes ) {
		$attributes = wp_parse_args(
			$attributes,
			array(
				'heading'           => __( 'Aktuelle anbudsutlysninger fra Doffin', 'bimverdi-doffin' ),
				'showHeading'       => true,
				'limit'             => 10,
				'status'            => '',
				'search'            => '',
				'overrideCpv'       => '',
				'showDescription'   => true,
				'showBuyer'         => true,
				'showDeadline'      => true,
				'showPublished'     => true,
				'showCpv'           => false,
				'enableUserFilter'  => false,
			)
		);

		$user_filter_enabled = ! empty( $attributes['enableUserFilter'] );

		$args = array(
			'per_page' => max( 1, min( 50, (int) $attributes['limit'] ) ),
		);

		if ( ! empty( $attributes['status'] ) ) {
			$args['status'] = $attributes['status'];
		}
		if ( ! empty( $attributes['search'] ) ) {
			$args['search'] = $attributes['search'];
		}

		if ( ! empty( $attributes['overrideCpv'] ) ) {
			$codes = array();
			foreach ( preg_split( '/[\s,;]+/', $attributes['overrideCpv'] ) as $code ) {
				$code = preg_replace( '/[^0-9]/', '', (string) $code );
				if ( 8 === strlen( $code ) ) {
					$codes[] = $code;
				}
			}
			if ( ! empty( $codes ) ) {
				$args['cpv_codes'] = $codes;
			}
		}

		$user_fylker = array();
		if ( $user_filter_enabled && is_user_logged_in() ) {
			$user_fylker = BIMverdi_Doffin_User_Profile::get_user_fylker();
			if ( ! empty( $user_fylker ) ) {
				$args['location'] = implode( ',', $user_fylker );
			}
		}

		$result = BIMverdi_Doffin_API::search( $args );

		ob_start();

		$root_attrs = array(
			'class' => 'wp-block-bimverdi-doffin-anbud-liste',
		);

		// Alltid last frontend-assets (for paginering); filter-bar kun ved opt-in.
		wp_enqueue_style( 'bimverdi-doffin-filter' );
		wp_enqueue_script( 'bimverdi-doffin-filter' );

		{
			$config = array(
				'restNotices' => esc_url_raw( rest_url( 'bimverdi-doffin/v1/notices' ) ),
				'restOptions' => esc_url_raw( rest_url( 'bimverdi-doffin/v1/options' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'vedleggsokUrlBase' => 'https://www.doffin.no/search',
				'cpvLabels'   => BIMverdi_Doffin_CPV_Codes::get_all_flat(),
				'perPage'     => (int) $attributes['limit'],
				'initialTotal' => is_wp_error( $result ) ? 0 : ( isset( $result['total'] ) ? (int) $result['total'] : 0 ),
				'initialCount' => is_wp_error( $result ) ? 0 : ( isset( $result['hits'] ) ? count( $result['hits'] ) : 0 ),
				'show'        => array(
					'buyer'       => ! empty( $attributes['showBuyer'] ),
					'published'   => ! empty( $attributes['showPublished'] ),
					'deadline'    => ! empty( $attributes['showDeadline'] ),
					'description' => ! empty( $attributes['showDescription'] ),
					'cpv'         => ! empty( $attributes['showCpv'] ),
				),
				'i18n'        => array(
					'loading'      => __( 'Henter anbudsutlysninger...', 'bimverdi-doffin' ),
					'empty'        => __( 'Ingen treff for dine filter.', 'bimverdi-doffin' ),
					'error'        => __( 'Kunne ikke hente fra Doffin.', 'bimverdi-doffin' ),
					'filterCpv'    => __( 'Fagområde (CPV)', 'bimverdi-doffin' ),
					'filterFylker' => __( 'Fylker', 'bimverdi-doffin' ),
					'apply'        => __( 'Bruk filter', 'bimverdi-doffin' ),
					'reset'        => __( 'Tilbakestill', 'bimverdi-doffin' ),
					'deadline'     => __( 'Frist', 'bimverdi-doffin' ),
					'buyer'        => __( 'Oppdragsgiver', 'bimverdi-doffin' ),
					'published'    => __( 'Publisert', 'bimverdi-doffin' ),
					'searchLabel'  => __( 'Søk i fritekst i tittel og sammendrag', 'bimverdi-doffin' ),
					'searchPlaceholder' => __( 'F.eks. skole, vei, bro...', 'bimverdi-doffin' ),
					'searchHintBefore' => __( 'Bruk', 'bimverdi-doffin' ),
					'vedleggsokLabel' => __( 'Vedleggsøk på Doffin', 'bimverdi-doffin' ),
					'searchHintAfter' => __( 'dersom du vil søke i underliggende dokumenter', 'bimverdi-doffin' ),
					'vedleggsokUrlBase' => 'https://www.doffin.no/search',
					'itemVedleggsokLabel' => __( 'Se vedlegg på Doffin', 'bimverdi-doffin' ),
					'loadMore'      => __( 'Vis flere utlysninger', 'bimverdi-doffin' ),
					'loadingMore'   => __( 'Henter flere...', 'bimverdi-doffin' ),
					'allFylker'     => __( 'Alle fylker', 'bimverdi-doffin' ),
				),
			);
			if ( $user_filter_enabled ) {
				$root_attrs['data-bvd-filter'] = 'on';
				$root_attrs['class']          .= ' bimverdi-doffin-with-filter';
			} else {
				$root_attrs['data-bvd-pagination'] = 'on';
			}
			$root_attrs['data-config'] = wp_json_encode( $config );
		}

		$attr_string = '';
		foreach ( $root_attrs as $k => $v ) {
			$attr_string .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}

		echo '<div' . $attr_string . '>';

		if ( ! empty( $attributes['showHeading'] ) && ! empty( $attributes['heading'] ) ) {
			echo '<h2 class="bimverdi-doffin-heading">' . esc_html( $attributes['heading'] ) . '</h2>';
		}

		if ( $user_filter_enabled ) {
			echo '<div class="bvd-filterbar" hidden></div>';
		}

		echo '<div class="bvd-results" aria-live="polite">';

		if ( is_wp_error( $result ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				echo '<p class="bimverdi-doffin-error"><strong>' . esc_html__( 'Doffin-feil:', 'bimverdi-doffin' ) . '</strong> ' . esc_html( $result->get_error_message() ) . '</p>';
			} else {
				echo '<p class="bimverdi-doffin-error">' . esc_html__( 'Anbudsdata er midlertidig utilgjengelig.', 'bimverdi-doffin' ) . '</p>';
			}
		} elseif ( empty( $result['hits'] ) ) {
			echo '<p class="bimverdi-doffin-empty">' . esc_html__( 'Ingen aktive anbud funnet for de valgte CPV-kodene akkurat naa.', 'bimverdi-doffin' ) . '</p>';
		} else {
			$this->render_list( $result['hits'], $attributes );
		}

		echo '</div>';
		echo '</div>';

		return ob_get_clean();
	}

	protected function render_list( $hits, $attributes ) {
		echo '<ul class="bimverdi-doffin-list">';
		foreach ( $hits as $hit ) {
			echo '<li class="bimverdi-doffin-item">';

			$title       = $hit['title'] ? $hit['title'] : __( '(Uten tittel)', 'bimverdi-doffin' );
			$is_logged   = is_user_logged_in();
			$notice_url  = ! empty( $hit['url'] ) ? $hit['url'] : '';

			if ( $is_logged && $notice_url ) {
				echo '<a class="bimverdi-doffin-title" href="' . esc_url( $notice_url ) . '" target="_blank" rel="noopener">' . esc_html( $title ) . '</a>';
			} else {
				echo '<span class="bimverdi-doffin-title">' . esc_html( $title ) . '</span>';
				if ( ! $is_logged && $notice_url ) {
					// Innlogging kreves; etter login kommer brukeren tilbake til siden — kan deretter klikke lenken som vanlig.
					$login_url = wp_login_url( get_permalink() );
					echo ' <a class="bimverdi-doffin-login-required" href="' . esc_url( $login_url ) . '">'
						 . esc_html__( 'Logg inn for å se kunngjøring', 'bimverdi-doffin' ) . '</a>';
				}
			}

			echo '<div class="bimverdi-doffin-meta">';
			if ( ! empty( $attributes['showBuyer'] ) && $hit['buyer'] ) {
				echo '<span class="bimverdi-doffin-buyer">' . esc_html( $hit['buyer'] ) . '</span>';
			}
			if ( ! empty( $attributes['showPublished'] ) && $hit['published'] ) {
				echo ' <span class="bimverdi-doffin-published">' . esc_html__( 'Publisert:', 'bimverdi-doffin' ) . ' ' . esc_html( self::format_date( $hit['published'] ) ) . '</span>';
			}
			if ( ! empty( $attributes['showDeadline'] ) && $hit['deadline'] ) {
				echo ' <span class="bimverdi-doffin-deadline">' . esc_html__( 'Frist:', 'bimverdi-doffin' ) . ' ' . esc_html( self::format_date( $hit['deadline'] ) ) . '</span>';
			}
			if ( $hit['location'] ) {
				echo ' <span class="bimverdi-doffin-location">' . esc_html( $hit['location'] ) . '</span>';
			}
			echo '</div>';

			if ( ! empty( $attributes['showDescription'] ) && $hit['description'] ) {
				echo '<p class="bimverdi-doffin-description">' . esc_html( wp_trim_words( wp_strip_all_tags( $hit['description'] ), 40, '...' ) ) . '</p>';
			}

			if ( ! empty( $attributes['showCpv'] ) && ! empty( $hit['cpv'] ) ) {
				echo '<ul class="bimverdi-doffin-cpv">';
				foreach ( $hit['cpv'] as $cpv ) {
					$label = BIMverdi_Doffin_CPV_Codes::label_for( $cpv );
					echo '<li><code>' . esc_html( $cpv ) . '</code>';
					if ( $label !== '' ) {
						echo ' &mdash; ' . esc_html( $label );
					}
					echo '</li>';
				}
				echo '</ul>';
			}

			echo '</li>';
		}
		echo '</ul>';
	}

	protected static function format_date( $iso ) {
		$ts = strtotime( $iso );
		if ( false === $ts ) {
			return $iso;
		}
		return wp_date( 'd.m.Y', $ts );
	}
}
