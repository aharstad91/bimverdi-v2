<?php
/**
 * Shortcodes for BAE Kalender.
 *
 *  [bae_kalender]  – Månedskalender (tidligere shortcode, samme atferd).
 *  [bae_kilder]    – Liste over kilder gruppert etter kategori.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_Shortcode {

    /** @var BAE_Kalender_Feed_Repository */
    private $repo;

    public function __construct( BAE_Kalender_Feed_Repository $repo ) {
        $this->repo = $repo;
        add_shortcode( 'bae_kalender', array( $this, 'render' ) );
        add_shortcode( 'bae_kilder', array( $this, 'render_kilder' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
    }

    public function register_assets() {
        wp_register_style(
            'bae-kalender',
            BAE_KALENDER_URL . 'assets/css/calendar.css',
            array(),
            BAE_KALENDER_VERSION
        );
        wp_register_script(
            'bae-kalender',
            BAE_KALENDER_URL . 'assets/js/calendar.js',
            array(),
            BAE_KALENDER_VERSION,
            true
        );
    }

    public function render( $atts ) {
        $atts = shortcode_atts( array(
            'bransje' => '',
            'type'    => '',
            'sted'    => '',
            'view'    => 'month',
            'visning' => 'begge',
        ), $atts, 'bae_kalender' );

        wp_enqueue_style( 'bae-kalender' );
        wp_enqueue_script( 'bae-kalender' );

        $settings = $this->repo->get_settings();
        $config   = array(
            'restUrl'      => esc_url_raw( rest_url( 'bae-kalender/v1/events' ) ),
            'nonce'        => wp_create_nonce( 'wp_rest' ),
            'firstWeekday' => (int) $settings['first_weekday'],
            'monthsAhead'  => (int) $settings['months_ahead'],
            'locale'       => get_locale(),
            'preset'       => array(
                'bransje' => sanitize_key( $atts['bransje'] ),
                'type'    => sanitize_key( $atts['type'] ),
                'sted'    => sanitize_text_field( $atts['sted'] ),
                'visning' => in_array( $atts['visning'], array( 'kalender', 'liste', 'begge' ), true ) ? $atts['visning'] : 'begge',
            ),
            'i18n' => array(
                'months'      => array(
                    __( 'Januar', 'bae-kalender' ), __( 'Februar', 'bae-kalender' ), __( 'Mars', 'bae-kalender' ),
                    __( 'April', 'bae-kalender' ), __( 'Mai', 'bae-kalender' ), __( 'Juni', 'bae-kalender' ),
                    __( 'Juli', 'bae-kalender' ), __( 'August', 'bae-kalender' ), __( 'September', 'bae-kalender' ),
                    __( 'Oktober', 'bae-kalender' ), __( 'November', 'bae-kalender' ), __( 'Desember', 'bae-kalender' ),
                ),
                'weekdays_mon' => array(
                    __( 'Man', 'bae-kalender' ), __( 'Tir', 'bae-kalender' ), __( 'Ons', 'bae-kalender' ),
                    __( 'Tor', 'bae-kalender' ), __( 'Fre', 'bae-kalender' ), __( 'Lør', 'bae-kalender' ), __( 'Søn', 'bae-kalender' ),
                ),
                'weekdays_sun' => array(
                    __( 'Søn', 'bae-kalender' ), __( 'Man', 'bae-kalender' ), __( 'Tir', 'bae-kalender' ),
                    __( 'Ons', 'bae-kalender' ), __( 'Tor', 'bae-kalender' ), __( 'Fre', 'bae-kalender' ), __( 'Lør', 'bae-kalender' ),
                ),
                'prev'        => __( 'Forrige måned', 'bae-kalender' ),
                'next'        => __( 'Neste måned', 'bae-kalender' ),
                'today'       => __( 'I dag', 'bae-kalender' ),
                'no_events'   => __( 'Ingen arrangementer denne måneden.', 'bae-kalender' ),
                'loading'     => __( 'Laster…', 'bae-kalender' ),
                'all'         => __( 'Alle', 'bae-kalender' ),
                'bransje'     => __( 'Bransje', 'bae-kalender' ),
                'type'        => __( 'Type', 'bae-kalender' ),
                'sted'        => __( 'Sted', 'bae-kalender' ),
                'search'      => __( 'Søk i tittel og beskrivelse…', 'bae-kalender' ),
                'list_label'  => __( 'Arrangementer denne måneden', 'bae-kalender' ),
                'close'       => __( 'Lukk', 'bae-kalender' ),
                'read_more'   => __( 'Mer info →', 'bae-kalender' ),
                'all_day'     => __( 'Hele dagen', 'bae-kalender' ),
                'view_calendar' => __( 'Kalender', 'bae-kalender' ),
                'view_list'     => __( 'Liste', 'bae-kalender' ),
                'view_both'     => __( 'Begge', 'bae-kalender' ),
            ),
            'bransjer' => array(
                'bygg'    => __( 'Bygg', 'bae-kalender' ),
                'anlegg'  => __( 'Anlegg', 'bae-kalender' ),
                'eiendom' => __( 'Eiendom', 'bae-kalender' ),
                'annet'   => __( 'Annet', 'bae-kalender' ),
            ),
            'typer' => array(
                'konferanse' => __( 'Konferanse', 'bae-kalender' ),
                'webinar'    => __( 'Webinar', 'bae-kalender' ),
                'kurs'       => __( 'Kurs', 'bae-kalender' ),
                'messe'      => __( 'Messe', 'bae-kalender' ),
                'annet'      => __( 'Annet', 'bae-kalender' ),
            ),
        );

        wp_add_inline_script( 'bae-kalender', 'window.BAEKalenderConfig = ' . wp_json_encode( $config ) . ';', 'before' );

        $id = 'bae-kalender-' . wp_generate_uuid4();

        ob_start();
        ?>
        <div class="bae-kalender" id="<?php echo esc_attr( $id ); ?>" data-bae-kalender>
            <div class="bae-kalender__toolbar">
                <div class="bae-kalender__nav">
                    <button type="button" class="bae-kalender__btn" data-bae-prev aria-label="<?php esc_attr_e( 'Forrige måned', 'bae-kalender' ); ?>">‹</button>
                    <button type="button" class="bae-kalender__btn bae-kalender__today" data-bae-today><?php esc_html_e( 'I dag', 'bae-kalender' ); ?></button>
                    <button type="button" class="bae-kalender__btn" data-bae-next aria-label="<?php esc_attr_e( 'Neste måned', 'bae-kalender' ); ?>">›</button>
                    <h2 class="bae-kalender__title" data-bae-title></h2>
                </div>
                <div class="bae-kalender__view-toggle" role="group" aria-label="<?php esc_attr_e( 'Visningsvalg', 'bae-kalender' ); ?>">
                    <button type="button" class="bae-kalender__view-btn" data-bae-view="kalender" aria-pressed="false"><?php esc_html_e( 'Kalender', 'bae-kalender' ); ?></button>
                    <button type="button" class="bae-kalender__view-btn" data-bae-view="liste" aria-pressed="false"><?php esc_html_e( 'Liste', 'bae-kalender' ); ?></button>
                    <button type="button" class="bae-kalender__view-btn" data-bae-view="begge" aria-pressed="false"><?php esc_html_e( 'Begge', 'bae-kalender' ); ?></button>
                </div>
                <div class="bae-kalender__filters">
                    <select data-bae-filter="bransje" class="bae-kalender__select">
                        <option value=""><?php esc_html_e( 'Alle bransjer', 'bae-kalender' ); ?></option>
                        <?php foreach ( $config['bransjer'] as $k => $label ) : ?>
                            <option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select data-bae-filter="type" class="bae-kalender__select">
                        <option value=""><?php esc_html_e( 'Alle typer', 'bae-kalender' ); ?></option>
                        <?php foreach ( $config['typer'] as $k => $label ) : ?>
                            <option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" data-bae-filter="sted" placeholder="<?php esc_attr_e( 'Sted', 'bae-kalender' ); ?>" class="bae-kalender__input" />
                    <input type="search" data-bae-filter="q" placeholder="<?php esc_attr_e( 'Søk…', 'bae-kalender' ); ?>" class="bae-kalender__input bae-kalender__input--search" />
                </div>
            </div>

            <div class="bae-kalender__grid" data-bae-grid aria-live="polite"></div>

            <h3 class="bae-kalender__list-title" data-bae-list-title></h3>
            <ul class="bae-kalender__list" data-bae-list></ul>

            <div class="bae-kalender__modal" data-bae-modal hidden>
                <div class="bae-kalender__modal-backdrop" data-bae-close></div>
                <div class="bae-kalender__modal-card" role="dialog" aria-modal="true">
                    <button class="bae-kalender__close" data-bae-close aria-label="<?php esc_attr_e( 'Lukk', 'bae-kalender' ); ?>">&times;</button>
                    <div class="bae-kalender__modal-body" data-bae-modal-body></div>
                </div>
            </div>

            <p class="bae-kalender__loading" data-bae-loading hidden><?php esc_html_e( 'Laster…', 'bae-kalender' ); ?></p>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * Rendrer kildelista, gruppert etter kategori.
     *
     * Attributter:
     *  - kategori  – Vis bare gitt kategori
     *  - kun_aktive – "1" (default) for å skjule inaktive
     *  - kolonner  – 1/2/3 (default 2)
     */
    public function render_kilder( $atts ) {
        $atts = shortcode_atts( array(
            'kategori'    => '',
            'kun_aktive'  => '1',
            'kolonner'    => '2',
        ), $atts, 'bae_kilder' );

        wp_enqueue_style( 'bae-kalender' );

        $sources = $this->repo->get_feeds();
        $kun_aktive = ( '1' === (string) $atts['kun_aktive'] );

        $groups = array();
        foreach ( $sources as $s ) {
            if ( $kun_aktive && empty( $s['active'] ) ) continue;
            $kat = isset( $s['kategori'] ) && $s['kategori'] !== '' ? $s['kategori'] : __( 'Andre', 'bae-kalender' );
            if ( '' !== $atts['kategori'] && mb_strtolower( $kat ) !== mb_strtolower( $atts['kategori'] ) ) {
                continue;
            }
            if ( ! isset( $groups[ $kat ] ) ) {
                $groups[ $kat ] = array();
            }
            $groups[ $kat ][] = $s;
        }
        // Sortér gruppene alfabetisk på kategori, og elementer innen hver gruppe alfabetisk på navn.
        ksort( $groups, SORT_NATURAL | SORT_FLAG_CASE );
        foreach ( $groups as $kat_key => $group_items ) {
            usort( $group_items, function ( $a, $b ) {
                return strnatcasecmp( isset( $a['navn'] ) ? $a['navn'] : '', isset( $b['navn'] ) ? $b['navn'] : '' );
            } );
            $groups[ $kat_key ] = $group_items;
        }

        $kolonner = max( 1, min( 3, (int) $atts['kolonner'] ) );

        ob_start();
        ?>
        <div class="bae-kilder bae-kilder--cols-<?php echo (int) $kolonner; ?>">
            <?php if ( empty( $groups ) ) : ?>
                <p class="bae-kilder__empty"><?php esc_html_e( 'Ingen kilder å vise.', 'bae-kalender' ); ?></p>
            <?php else : ?>
                <?php foreach ( $groups as $kat => $rows ) : ?>
                    <div class="bae-kilder__group">
                        <h3 class="bae-kilder__kategori"><?php echo esc_html( $kat ); ?></h3>
                        <ul class="bae-kilder__liste">
                            <?php foreach ( $rows as $s ) : ?>
                                <li class="bae-kilder__item">
                                    <span class="bae-kilder__dot" style="background:<?php echo esc_attr( $s['color'] ?? '#2563eb' ); ?>"></span>
                                    <?php if ( ! empty( $s['lenke'] ) ) : ?>
                                        <a class="bae-kilder__lenke" href="<?php echo esc_url( $s['lenke'] ); ?>" target="_blank" rel="noopener">
                                            <?php echo esc_html( $s['navn'] ); ?>
                                        </a>
                                    <?php else : ?>
                                        <span class="bae-kilder__navn"><?php echo esc_html( $s['navn'] ); ?></span>
                                    <?php endif; ?>
                                    <?php if ( ! empty( $s['ical'] ) ) : ?>
                                        <span class="bae-kilder__badge" title="<?php esc_attr_e( 'Har iCal-feed', 'bae-kalender' ); ?>">iCal</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}
