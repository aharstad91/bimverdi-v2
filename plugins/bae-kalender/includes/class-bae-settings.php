<?php
/**
 * Admin-innstillinger for BAE Kalender.
 *
 * Lar admin redigere kildelista (kategori, navn, lenke, iCal),
 * justere cache og ukedag, og frø standardkilder.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_Settings {

    /** @var BAE_Kalender_Feed_Repository */
    private $repo;

    public function __construct( BAE_Kalender_Feed_Repository $repo ) {
        $this->repo = $repo;
        add_action( 'admin_menu', array( $this, 'add_menu' ) );
        add_action( 'admin_post_bae_kalender_save', array( $this, 'handle_save' ) );
        add_action( 'admin_post_bae_kalender_refresh', array( $this, 'handle_refresh' ) );
        add_action( 'admin_post_bae_kalender_seed', array( $this, 'handle_seed' ) );
        add_action( 'admin_post_bae_kalender_backfill', array( $this, 'handle_backfill' ) );
        add_action( 'admin_post_bae_kalender_add_bimverdi', array( $this, 'handle_add_bimverdi' ) );
        add_action( 'admin_post_bae_kalender_fix_bimverdi_links', array( $this, 'handle_fix_bimverdi_links' ) );
        add_action( 'admin_post_bae_kalender_fetch_all', array( $this, 'handle_fetch_all' ) );
        add_action( 'admin_post_bae_kalender_reattribute', array( $this, 'handle_reattribute' ) );
        add_action( 'admin_post_bae_kalender_delete_scanned', array( $this, 'handle_delete_scanned' ) );
        add_action( 'admin_notices', array( $this, 'show_notices' ) );
    }

    public function add_menu() {
        add_menu_page(
            __( 'BAE Kalender', 'bae-kalender' ),
            __( 'BAE Kalender', 'bae-kalender' ),
            'manage_options',
            'bae-kalender',
            array( $this, 'render_page' ),
            'dashicons-calendar-alt',
            26
        );
        add_submenu_page(
            'bae-kalender',
            __( 'Kilder & innstillinger', 'bae-kalender' ),
            __( 'Kilder & innstillinger', 'bae-kalender' ),
            'manage_options',
            'bae-kalender',
            array( $this, 'render_page' )
        );
    }

    public function show_notices() {
        if ( empty( $_GET['page'] ) || 'bae-kalender' !== $_GET['page'] ) {
            return;
        }
        if ( isset( $_GET['bae_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Innstillinger lagret.', 'bae-kalender' ) . '</p></div>';
        }
        if ( isset( $_GET['bae_refreshed'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Feeds oppdatert.', 'bae-kalender' ) . '</p></div>';
        }
        if ( isset( $_GET['bae_seeded'] ) ) {
            $n = (int) $_GET['bae_seeded'];
            echo '<div class="notice notice-success is-dismissible"><p>'
                . esc_html( sprintf( __( 'La til %d standardkilder.', 'bae-kalender' ), $n ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_bv_fixed'] ) ) {
            $n = (int) $_GET['bae_bv_fixed'];
            $class = $n > 0 ? 'notice-success' : 'notice-info';
            echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>'
                . esc_html( sprintf( __( 'Oppdaterte Lenke (nettsted) på %d BIM Verdi-kilder til faktiske nettsteder.', 'bae-kalender' ), $n ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_bv_added'] ) ) {
            $n = (int) $_GET['bae_bv_added'];
            $class = $n > 0 ? 'notice-success' : 'notice-info';
            echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>'
                . esc_html( sprintf( __( 'La til %d BIM Verdi-deltakere som nye kilder.', 'bae-kalender' ), $n ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_backfilled'] ) ) {
            $n = (int) $_GET['bae_backfilled'];
            echo '<div class="notice notice-success is-dismissible"><p>'
                . esc_html( sprintf( __( 'Events-URL fylt inn på %d kilder fra standardlisten.', 'bae-kalender' ), $n ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_deleted_scan'] ) ) {
            $n = (int) $_GET['bae_deleted_scan'];
            echo '<div class="notice notice-success is-dismissible"><p>'
                . esc_html( sprintf( __( 'Slettet %d auto-genererte arrangementer. Manuelt opprettede beholdes.', 'bae-kalender' ), $n ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_reattributed'] ) ) {
            $n = (int) ( $_GET['bae_reattr_updated'] ?? 0 );
            $class = $n > 0 ? 'notice-success' : 'notice-info';
            echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>'
                . esc_html( sprintf( __( 'Re-attribuerte %d events basert på event-URL-domene.', 'bae-kalender' ), $n ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_fetched'] ) ) {
            $total  = (int) ( $_GET['bae_scan_total'] ?? 0 );
            $new    = (int) ( $_GET['bae_scan_new'] ?? 0 );
            $kilder = (int) ( $_GET['bae_scan_kilder'] ?? 0 );
            $failed = (int) ( $_GET['bae_scan_fail'] ?? 0 );
            $class  = ( $new > 0 ) ? 'notice-success' : ( $kilder > 0 ? 'notice-info' : 'notice-warning' );
            echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>'
                . esc_html( sprintf( __( 'Ferdig: iCal-cache tømt og fornyet. Skannet %1$d Events-URL-er, fant %2$d events, %3$d nye opprettet. %4$d feilet.', 'bae-kalender' ), $kilder, $total, $new, $failed ) )
                . '</p></div>';
        }
        if ( isset( $_GET['bae_scanned'] ) ) {
            $total  = (int) ( $_GET['bae_scan_total'] ?? 0 );
            $new    = (int) ( $_GET['bae_scan_new'] ?? 0 );
            $kilder = (int) ( $_GET['bae_scan_kilder'] ?? 0 );
            $failed = (int) ( $_GET['bae_scan_fail'] ?? 0 );
            $class  = ( $new > 0 ) ? 'notice-success' : ( $kilder > 0 ? 'notice-info' : 'notice-warning' );
            echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>'
                . esc_html( sprintf( __( 'Skanning fullført: %1$d kilder skannet, %2$d events funnet, %3$d nye lagt til. %4$d kilder feilet.', 'bae-kalender' ), $kilder, $total, $new, $failed ) )
                . '</p></div>';
        }
    }

    public function handle_save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_save' );

        $rows = isset( $_POST['kilder'] ) && is_array( $_POST['kilder'] ) ? wp_unslash( $_POST['kilder'] ) : array();
        $sources = array();
        foreach ( $rows as $row ) {
            $navn  = isset( $row['navn'] ) ? sanitize_text_field( trim( $row['navn'] ) ) : '';
            $lenke = isset( $row['lenke'] ) ? esc_url_raw( trim( $row['lenke'] ) ) : '';
            $ical  = isset( $row['ical'] ) ? esc_url_raw( trim( $row['ical'] ) ) : '';
            if ( '' === $navn && '' === $lenke && '' === $ical && '' === ( isset( $row['events_url'] ) ? trim( $row['events_url'] ) : '' ) ) {
                continue;
            }
            $events_url = isset( $row['events_url'] ) ? esc_url_raw( trim( $row['events_url'] ) ) : '';
            $sources[] = array(
                'id'         => isset( $row['id'] ) && $row['id'] !== '' ? sanitize_key( $row['id'] ) : 'kilde_' . substr( md5( $navn . $lenke . microtime() ), 0, 10 ),
                'kategori'   => isset( $row['kategori'] ) ? sanitize_text_field( $row['kategori'] ) : '',
                'navn'       => $navn,
                'lenke'      => $lenke,
                'events_url' => $events_url,
                'ical'       => $ical,
                'bransje'    => isset( $row['bransje'] ) ? sanitize_key( $row['bransje'] ) : 'annet',
                'type'       => isset( $row['type'] ) ? sanitize_key( $row['type'] ) : 'annet',
                'sted'       => isset( $row['sted'] ) ? sanitize_text_field( $row['sted'] ) : '',
                'color'      => isset( $row['color'] ) ? ( sanitize_hex_color( $row['color'] ) ?: '#2563eb' ) : '#2563eb',
                'active'     => ! empty( $row['active'] ),
            );
        }
        $this->repo->save_feeds( $sources );

        $settings_in = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : array();
        $settings    = array(
            'cache_minutes' => max( 5, (int) ( $settings_in['cache_minutes'] ?? 60 ) ),
            'first_weekday' => in_array( (int) ( $settings_in['first_weekday'] ?? 1 ), array( 0, 1 ), true ) ? (int) $settings_in['first_weekday'] : 1,
            'months_ahead'  => min( 24, max( 1, (int) ( $settings_in['months_ahead'] ?? 12 ) ) ),
        );
        $this->repo->save_settings( $settings );

        wp_safe_redirect( add_query_arg( array( 'page' => 'bae-kalender', 'bae_saved' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_refresh() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_refresh' );
        $this->repo->refresh_all();
        wp_safe_redirect( add_query_arg( array( 'page' => 'bae-kalender', 'bae_refreshed' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_backfill() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_backfill' );
        $updated = $this->repo->backfill_events_urls();
        wp_safe_redirect( add_query_arg( array( 'page' => 'bae-kalender', 'bae_backfilled' => $updated ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_add_bimverdi() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_add_bimverdi' );
        $added = $this->repo->add_bimverdi_participants();
        wp_safe_redirect( add_query_arg( array( 'page' => 'bae-kalender', 'bae_bv_added' => $added ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_fix_bimverdi_links() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_fix_bimverdi_links' );
        $updated = $this->repo->fix_bimverdi_links();
        wp_safe_redirect( add_query_arg( array( 'page' => 'bae-kalender', 'bae_bv_fixed' => $updated ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_fetch_all() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_fetch_all' );

        @set_time_limit( 120 );

        // 1) Tøm iCal-cache og hent på nytt
        $this->repo->refresh_all();

        // 2) Skann events fra alle Events-URL-er
        $stats = bae_kalender()->scanner->scan_all();

        wp_safe_redirect( add_query_arg( array(
            'page'             => 'bae-kalender',
            'bae_fetched'      => 1,
            'bae_scan_total'   => (int) $stats['total_found'],
            'bae_scan_new'     => (int) $stats['new_created'],
            'bae_scan_kilder'  => (int) $stats['kilder_scanned'],
            'bae_scan_fail'    => (int) $stats['kilder_failed'],
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_reattribute() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_reattribute' );
        @set_time_limit( 60 );
        $stats = bae_kalender()->scanner->reattribute_events();
        wp_safe_redirect( add_query_arg( array(
            'page'                => 'bae-kalender',
            'bae_reattributed'    => 1,
            'bae_reattr_updated'  => (int) $stats['updated'],
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_delete_scanned() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_delete_scanned' );
        @set_time_limit( 120 );
        $count = bae_kalender()->scanner->delete_all_scanned();
        wp_safe_redirect( add_query_arg( array(
            'page'             => 'bae-kalender',
            'bae_deleted_scan' => (int) $count,
        ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function handle_seed() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Ingen tilgang.', 'bae-kalender' ) );
        }
        check_admin_referer( 'bae_kalender_seed' );
        $mode  = isset( $_POST['mode'] ) ? sanitize_key( $_POST['mode'] ) : 'append';
        $added = $this->repo->seed_defaults( 'reset' === $mode );
        wp_safe_redirect( add_query_arg( array( 'page' => 'bae-kalender', 'bae_seeded' => $added ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $sources  = $this->repo->get_feeds();
        $settings = $this->repo->get_settings();

        // Auto-frø standardkilder første gang admin-sida åpnes med tom liste.
        if ( empty( $sources ) && ! get_option( 'bae_kalender_seeded', false ) ) {
            $added = $this->repo->seed_defaults( true );
            $sources = $this->repo->get_feeds();
            if ( $added > 0 ) {
                echo '<div class="notice notice-info is-dismissible"><p>'
                    . esc_html( sprintf( __( 'Lastet inn standardlista med %d kilder automatisk.', 'bae-kalender' ), $added ) )
                    . '</p></div>';
            }
        }

        $bransjer = array(
            'bygg'    => __( 'Bygg', 'bae-kalender' ),
            'anlegg'  => __( 'Anlegg', 'bae-kalender' ),
            'eiendom' => __( 'Eiendom', 'bae-kalender' ),
            'annet'   => __( 'Annet', 'bae-kalender' ),
        );
        $typer = array(
            'konferanse' => __( 'Konferanse', 'bae-kalender' ),
            'webinar'    => __( 'Webinar', 'bae-kalender' ),
            'kurs'       => __( 'Kurs', 'bae-kalender' ),
            'messe'      => __( 'Messe', 'bae-kalender' ),
            'annet'      => __( 'Annet', 'bae-kalender' ),
        );

        // Sortér kilder etter kategori, så navn.
        usort( $sources, function ( $a, $b ) {
            $ka = isset( $a['kategori'] ) ? $a['kategori'] : '';
            $kb = isset( $b['kategori'] ) ? $b['kategori'] : '';
            $cmp = strnatcasecmp( $ka, $kb );
            if ( 0 !== $cmp ) return $cmp;
            return strnatcasecmp( $a['navn'] ?? '', $b['navn'] ?? '' );
        } );
        ?>
        <div class="wrap bae-kalender-admin">
            <h1><?php esc_html_e( 'BAE Kalender – kilder & innstillinger', 'bae-kalender' ); ?> <span style="font-size:0.55em;color:#646970;font-weight:normal">v<?php echo esc_html( BAE_KALENDER_VERSION ); ?></span></h1>
            <p>
                <?php esc_html_e( 'Her vedlikeholder du listen over kilder (organisasjoner og aktører) som inngår i oversikten. Hver kilde kan valgfritt ha en iCal-URL – når den er satt henter kalenderen events automatisk derfra.', 'bae-kalender' ); ?>
            </p>
            <p>
                <?php esc_html_e( 'Vis kalenderen ved å sette inn blokken ', 'bae-kalender' ); ?>
                <strong>BAE Kalender</strong>
                <?php esc_html_e( ' eller bruke shortcoden ', 'bae-kalender' ); ?>
                <code>[bae_kalender]</code>.
                <?php esc_html_e( 'Vis kildelisten med ', 'bae-kalender' ); ?>
                <code>[bae_kilder]</code>.
            </p>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em;">
                <input type="hidden" name="action" value="bae_kalender_seed" />
                <input type="hidden" name="mode" value="append" />
                <?php wp_nonce_field( 'bae_kalender_seed' ); ?>
                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Last inn standardkilder (legg til de som mangler)', 'bae-kalender' ); ?></button>
                <button type="submit" class="button button-link-delete" name="mode" value="reset" onclick="return confirm('<?php echo esc_js( __( 'Dette erstatter ALLE kilder med standardlista. Fortsette?', 'bae-kalender' ) ); ?>');" style="margin-left:0.5em;"><?php esc_html_e( 'Tilbakestill til standardliste', 'bae-kalender' ); ?></button>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em;display:inline-block;">
                <input type="hidden" name="action" value="bae_kalender_backfill" />
                <?php wp_nonce_field( 'bae_kalender_backfill' ); ?>
                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Fyll inn Events-URL fra standardlisten', 'bae-kalender' ); ?></button>
                <span class="description" style="margin-left:0.5em">
                    <?php esc_html_e( 'Setter inn Events-URL på kilder hvor feltet er tomt – overskriver ikke eksisterende verdier.', 'bae-kalender' ); ?>
                </span>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em;display:block;">
                <input type="hidden" name="action" value="bae_kalender_add_bimverdi" />
                <?php wp_nonce_field( 'bae_kalender_add_bimverdi' ); ?>
                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Legg til BIM Verdi-deltakere som kilder', 'bae-kalender' ); ?></button>
                <span class="description" style="margin-left:0.5em">
                    <?php esc_html_e( 'Legger til ~38 deltakere fra bimverdi.no/deltakere/ som ikke allerede finnes (matcher på navn).', 'bae-kalender' ); ?>
                </span>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:1em;display:block;">
                <input type="hidden" name="action" value="bae_kalender_fix_bimverdi_links" />
                <?php wp_nonce_field( 'bae_kalender_fix_bimverdi_links' ); ?>
                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Fiks Lenke (nettsted) for BIM Verdi-kilder', 'bae-kalender' ); ?></button>
                <span class="description" style="margin-left:0.5em">
                    <?php esc_html_e( 'Erstatter bimverdi.no/deltakere/-lenker med selskapets faktiske nettside (overstyrer ikke manuelt redigerte lenker).', 'bae-kalender' ); ?>
                </span>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="bae_kalender_save" />
                <?php wp_nonce_field( 'bae_kalender_save' ); ?>

                <h2>
                    <?php esc_html_e( 'Kilder', 'bae-kalender' ); ?>
                    <span style="font-weight:normal;color:#646970;font-size:0.85em">
                        (<?php echo (int) count( $sources ); ?>)
                    </span>
                </h2>

                <p style="display:flex;flex-wrap:wrap;align-items:center;gap:0.5rem;">
                    <span style="color:#646970;font-size:0.9em;"><?php esc_html_e( 'Sortér på:', 'bae-kalender' ); ?></span>
                    <button type="button" class="button bae-sort-btn" data-sort-target="0"><?php esc_html_e( 'Aktiv', 'bae-kalender' ); ?> <span class="bae-sort-btn-icon"></span></button>
                    <button type="button" class="button bae-sort-btn" data-sort-target="1"><?php esc_html_e( 'Kategori', 'bae-kalender' ); ?> <span class="bae-sort-btn-icon"></span></button>
                    <button type="button" class="button bae-sort-btn" data-sort-target="2"><?php esc_html_e( 'Navn', 'bae-kalender' ); ?> <span class="bae-sort-btn-icon"></span></button>
                    <input type="search" id="bae-search" placeholder="<?php esc_attr_e( 'Søk i kilder…', 'bae-kalender' ); ?>" style="margin-left:auto;width:300px" />
                </p>

                <div style="max-height:600px;overflow:auto;border:1px solid #c3c4c7;background:#fff;">
                <table class="widefat striped" id="bae-feeds-table">
                    <thead style="position:sticky;top:0;background:#f6f7f7;z-index:1;">
                        <tr>
                            <th style="width:50px" class="bae-sort" data-sort-col="0" data-sort-type="checkbox"><?php esc_html_e( 'Aktiv', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="1" data-sort-type="input"><?php esc_html_e( 'Kategori', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="2" data-sort-type="input"><?php esc_html_e( 'Navn', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="3" data-sort-type="input"><?php esc_html_e( 'Lenke (nettsted)', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="4" data-sort-type="input"><?php esc_html_e( 'Events-URL', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="5" data-sort-type="input"><?php esc_html_e( 'iCal-URL (valgfri)', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="6" data-sort-type="select"><?php esc_html_e( 'Bransje', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="7" data-sort-type="select"><?php esc_html_e( 'Type', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th class="bae-sort" data-sort-col="8" data-sort-type="input"><?php esc_html_e( 'Sted', 'bae-kalender' ); ?><span class="bae-sort-icon"></span></th>
                            <th style="width:60px"><?php esc_html_e( 'Farge', 'bae-kalender' ); ?></th>
                            <th style="width:30px"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $rows = $sources;
                    if ( empty( $rows ) ) {
                        $rows = array( array() );
                    }
                    foreach ( $rows as $i => $kilde ) :
                        $k = wp_parse_args( $kilde, array(
                            'id'         => '',
                            'kategori'   => '',
                            'navn'       => '',
                            'lenke'      => '',
                            'events_url' => '',
                            'ical'       => '',
                            'bransje'    => 'annet',
                            'type'       => 'annet',
                            'sted'       => '',
                            'color'      => '#2563eb',
                            'active'     => true,
                        ) );
                        ?>
                        <tr class="bae-feed-row">
                            <td>
                                <input type="hidden" name="kilder[<?php echo (int) $i; ?>][id]" value="<?php echo esc_attr( $k['id'] ); ?>" />
                                <input type="checkbox" name="kilder[<?php echo (int) $i; ?>][active]" value="1" <?php checked( $k['active'] ); ?> />
                            </td>
                            <td><input type="text" name="kilder[<?php echo (int) $i; ?>][kategori]" value="<?php echo esc_attr( $k['kategori'] ); ?>" style="width:100%;min-width:140px" placeholder="<?php esc_attr_e( 'F.eks. Bygg & anlegg', 'bae-kalender' ); ?>" list="bae-kategorier" /></td>
                            <td><input type="text" name="kilder[<?php echo (int) $i; ?>][navn]" value="<?php echo esc_attr( $k['navn'] ); ?>" style="width:100%;min-width:180px" /></td>
                            <td><input type="url" name="kilder[<?php echo (int) $i; ?>][lenke]" value="<?php echo esc_attr( $k['lenke'] ); ?>" style="width:100%;min-width:160px" placeholder="https://" /></td>
                            <td><input type="url" name="kilder[<?php echo (int) $i; ?>][events_url]" value="<?php echo esc_attr( $k['events_url'] ); ?>" style="width:100%;min-width:160px" placeholder="https://.../arrangementer" /></td>
                            <td><input type="url" name="kilder[<?php echo (int) $i; ?>][ical]" value="<?php echo esc_attr( $k['ical'] ); ?>" style="width:100%;min-width:160px" placeholder="https://.../events.ics" /></td>
                            <td>
                                <select name="kilder[<?php echo (int) $i; ?>][bransje]">
                                    <?php foreach ( $bransjer as $key => $label ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $k['bransje'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="kilder[<?php echo (int) $i; ?>][type]">
                                    <?php foreach ( $typer as $key => $label ) : ?>
                                        <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $k['type'], $key ); ?>><?php echo esc_html( $label ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="kilder[<?php echo (int) $i; ?>][sted]" value="<?php echo esc_attr( $k['sted'] ); ?>" style="width:100px" /></td>
                            <td><input type="color" name="kilder[<?php echo (int) $i; ?>][color]" value="<?php echo esc_attr( $k['color'] ); ?>" /></td>
                            <td><button type="button" class="button bae-remove-row" title="<?php esc_attr_e( 'Slett rad', 'bae-kalender' ); ?>">&times;</button></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>

                <datalist id="bae-kategorier">
                    <?php
                    $unique_kats = array_unique( array_filter( array_map( function ( $r ) { return isset( $r['kategori'] ) ? $r['kategori'] : ''; }, $sources ) ) );
                    sort( $unique_kats );
                    foreach ( $unique_kats as $kat ) {
                        echo '<option value="' . esc_attr( $kat ) . '"></option>';
                    }
                    ?>
                </datalist>

                <p>
                    <button type="button" class="button" id="bae-add-row"><?php esc_html_e( '+ Legg til kilde', 'bae-kalender' ); ?></button>
                </p>

                <h2><?php esc_html_e( 'Generelt', 'bae-kalender' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><label for="bae-cache"><?php esc_html_e( 'Cache (minutter)', 'bae-kalender' ); ?></label></th>
                        <td><input id="bae-cache" type="number" min="5" max="1440" name="settings[cache_minutes]" value="<?php echo esc_attr( $settings['cache_minutes'] ); ?>" /></td>
                    </tr>
                    <tr>
                        <th><label for="bae-fwd"><?php esc_html_e( 'Første ukedag', 'bae-kalender' ); ?></label></th>
                        <td>
                            <select id="bae-fwd" name="settings[first_weekday]">
                                <option value="1" <?php selected( (int) $settings['first_weekday'], 1 ); ?>><?php esc_html_e( 'Mandag', 'bae-kalender' ); ?></option>
                                <option value="0" <?php selected( (int) $settings['first_weekday'], 0 ); ?>><?php esc_html_e( 'Søndag', 'bae-kalender' ); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="bae-mahead"><?php esc_html_e( 'Måneder fremover', 'bae-kalender' ); ?></label></th>
                        <td><input id="bae-mahead" type="number" min="1" max="24" name="settings[months_ahead]" value="<?php echo esc_attr( $settings['months_ahead'] ); ?>" /></td>
                    </tr>
                </table>

                <?php submit_button( __( 'Lagre innstillinger', 'bae-kalender' ) ); ?>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:1em;">
                <input type="hidden" name="action" value="bae_kalender_fetch_all" />
                <?php wp_nonce_field( 'bae_kalender_fetch_all' ); ?>
                <button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Tømmer iCal-cache OG skanner alle Events-URL-er. Kan ta opptil 2 minutter. Fortsette?', 'bae-kalender' ) ); ?>');">
                    <?php esc_html_e( 'Hent alle events nå', 'bae-kalender' ); ?>
                </button>
                <span class="description" style="margin-left:0.5em">
                    <?php esc_html_e( 'Tømmer iCal-cache, henter iCal-feeds på nytt, OG skanner alle Events-URL-sider for nye events.', 'bae-kalender' ); ?>
                </span>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:0.5em;">
                <input type="hidden" name="action" value="bae_kalender_reattribute" />
                <?php wp_nonce_field( 'bae_kalender_reattribute' ); ?>
                <button type="submit" class="button button-secondary"><?php esc_html_e( 'Re-attribuer events fra URL-domene', 'bae-kalender' ); ?></button>
                <span class="description" style="margin-left:0.5em">
                    <?php esc_html_e( 'Korrigerer eksisterende auto-genererte events: hvis event-URL-domenet hører til en annen kilde, oppdateres kilde-tilknytningen. Skjuler events tilknyttet inaktive kilder.', 'bae-kalender' ); ?>
                </span>
            </form>

            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:0.5em;">
                <input type="hidden" name="action" value="bae_kalender_delete_scanned" />
                <?php wp_nonce_field( 'bae_kalender_delete_scanned' ); ?>
                <button type="submit" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Sletter ALLE auto-genererte arrangementer (manuelt opprettede beholdes). Bruk dette for å rydde og re-skanne med oppdatert parser. Fortsette?', 'bae-kalender' ) ); ?>');"><?php esc_html_e( 'Slett alle auto-genererte arrangementer', 'bae-kalender' ); ?></button>
                <span class="description" style="margin-left:0.5em">
                    <?php esc_html_e( 'Tømmer alt automatisk innhentet content. Manuelt opprettede arrangementer beholdes. Trykk "Hent alle events nå" etterpå for å gjøre en ren skanning med oppdatert parser.', 'bae-kalender' ); ?>
                </span>
            </form>
        </div>

        <style>
            .bae-kalender-admin th.bae-sort:hover { background:#eef2f7; }
            .bae-kalender-admin .bae-sort-icon { display:inline-block; min-width:14px; color:#2563eb; font-size:0.85em; }
        </style>

        <script>
        (function(){
            var table = document.getElementById('bae-feeds-table');
            if (!table) return;

            document.getElementById('bae-add-row').addEventListener('click', function(){
                var tbody = table.querySelector('tbody');
                var rows = tbody.querySelectorAll('tr');
                var template = rows[0].cloneNode(true);
                var newIndex = rows.length;
                template.querySelectorAll('input, select').forEach(function(el){
                    if (el.name) el.name = el.name.replace(/kilder\[\d+\]/, 'kilder['+newIndex+']');
                    if (el.type === 'checkbox') el.checked = true;
                    else if (el.type === 'color') el.value = '#2563eb';
                    else if (el.tagName === 'SELECT') { /* leave */ }
                    else if (el.type !== 'hidden') el.value = '';
                });
                tbody.appendChild(template);
                tbody.lastElementChild.scrollIntoView({block:'center'});
            });

            table.addEventListener('click', function(e){
                if (e.target && e.target.classList.contains('bae-remove-row')) {
                    var rows = table.querySelectorAll('tbody tr');
                    if (rows.length > 1) e.target.closest('tr').remove();
                    else {
                        e.target.closest('tr').querySelectorAll('input').forEach(function(el){
                            if (el.type === 'checkbox') el.checked = false;
                            else if (el.type !== 'hidden' && el.type !== 'color') el.value = '';
                        });
                    }
                }
            });

            // --- Sortering (direkte logikk – uavhengige knapper og kolonneoverskrifter) ---
            var sortDirByCol = {};

            function baeReadCellValue(row, col) {
                var cell = row.children[col];
                if (!cell) return '';
                var cb = cell.querySelector('input[type=checkbox]');
                if (cb) return cb.checked ? '1' : '0';
                var sel = cell.querySelector('select');
                if (sel) {
                    var opt = sel.options[sel.selectedIndex];
                    return opt ? opt.text.toLowerCase() : '';
                }
                var inp = cell.querySelector('input');
                if (inp) return (inp.value || '').toLowerCase();
                return (cell.textContent || '').toLowerCase();
            }

            function baeSortByCol(col) {
                var tbody = table.querySelector('tbody');
                if (!tbody) return;
                var rows = Array.prototype.slice.call(tbody.children);
                if (rows.length < 2) return;

                var dir = (sortDirByCol[col] === 1) ? -1 : 1;
                sortDirByCol[col] = dir;
                // Tilbakestill alle andre kolonner sin retning så toggle er forutsigbart
                Object.keys(sortDirByCol).forEach(function(k){ if (parseInt(k,10) !== col) delete sortDirByCol[k]; });

                rows.sort(function(a, b) {
                    var va = baeReadCellValue(a, col);
                    var vb = baeReadCellValue(b, col);
                    return va < vb ? -dir : (va > vb ? dir : 0);
                });
                var frag = document.createDocumentFragment();
                rows.forEach(function(r) { frag.appendChild(r); });
                tbody.appendChild(frag);

                // Visuelle indikatorer
                table.querySelectorAll('th.bae-sort .bae-sort-icon').forEach(function(s){ s.textContent = ''; });
                var th = table.querySelector('th.bae-sort[data-sort-col="' + col + '"]');
                if (th) {
                    var icon = th.querySelector('.bae-sort-icon');
                    if (icon) icon.textContent = dir === 1 ? ' ▲' : ' ▼';
                }
                document.querySelectorAll('.bae-sort-btn').forEach(function(b){
                    b.classList.remove('button-primary');
                    var bi = b.querySelector('.bae-sort-btn-icon');
                    if (bi) bi.textContent = '';
                });
                var btn = document.querySelector('.bae-sort-btn[data-sort-target="' + col + '"]');
                if (btn) {
                    btn.classList.add('button-primary');
                    var bi = btn.querySelector('.bae-sort-btn-icon');
                    if (bi) bi.textContent = dir === 1 ? ' ▲' : ' ▼';
                }
            }

            // Bind overskrifts-klikk
            table.querySelectorAll('th.bae-sort').forEach(function(th){
                th.style.cursor = 'pointer';
                th.style.userSelect = 'none';
                th.addEventListener('click', function(){
                    baeSortByCol(parseInt(th.getAttribute('data-sort-col'), 10));
                });
            });

            // Bind knappe-klikk
            document.querySelectorAll('.bae-sort-btn').forEach(function(btn){
                btn.addEventListener('click', function(e){
                    e.preventDefault();
                    baeSortByCol(parseInt(btn.getAttribute('data-sort-target'), 10));
                });
            });

            var search = document.getElementById('bae-search');
            if (search) {
                function baeRowHaystack(tr){
                    var parts = [];
                    tr.querySelectorAll('input').forEach(function(inp){
                        if (inp.type === 'checkbox' || inp.type === 'hidden' || inp.type === 'color') return;
                        if (inp.value) parts.push(inp.value);
                    });
                    tr.querySelectorAll('select').forEach(function(sel){
                        var opt = sel.options[sel.selectedIndex];
                        if (opt && opt.text) parts.push(opt.text);
                    });
                    return parts.join(' ').toLowerCase();
                }
                search.addEventListener('input', function(){
                    var q = search.value.toLowerCase().trim();
                    table.querySelectorAll('tbody tr').forEach(function(tr){
                        if (!q) { tr.style.display = ''; return; }
                        var hay = baeRowHaystack(tr);
                        tr.style.display = (hay.indexOf(q) !== -1) ? '' : 'none';
                    });
                });
            }
        })();
        </script>
        <?php
    }
}
