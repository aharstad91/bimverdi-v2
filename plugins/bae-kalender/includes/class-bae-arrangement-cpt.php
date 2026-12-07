<?php
/**
 * Custom Post Type for manuelle arrangementer.
 *
 * Hver post lagres med meta-felter for start/slutt, sted, lenke, kilde, bransje, type og farge.
 * Bidrar events til kalenderen via filteret bae_kalender_events.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_Arrangement_CPT {

    const POST_TYPE = 'bae_arrangement';

    /** @var BAE_Kalender_Feed_Repository */
    private $repo;

    public function __construct( BAE_Kalender_Feed_Repository $repo ) {
        $this->repo = $repo;
        add_action( 'init', array( $this, 'register_post_type' ) );
        add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
        add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
        add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'columns' ) );
        add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'column_content' ), 10, 2 );
        add_filter( 'bae_kalender_events', array( $this, 'inject_events' ) );
        add_action( 'pre_get_posts', array( $this, 'filter_admin_list' ) );
    }

    public function register_post_type() {
        register_post_type( self::POST_TYPE, array(
            'labels' => array(
                'name'               => __( 'Arrangementer', 'bae-kalender' ),
                'singular_name'      => __( 'Arrangement', 'bae-kalender' ),
                'add_new'            => __( 'Legg til nytt', 'bae-kalender' ),
                'add_new_item'       => __( 'Legg til arrangement', 'bae-kalender' ),
                'edit_item'          => __( 'Rediger arrangement', 'bae-kalender' ),
                'new_item'           => __( 'Nytt arrangement', 'bae-kalender' ),
                'view_item'          => __( 'Vis arrangement', 'bae-kalender' ),
                'search_items'       => __( 'Søk i arrangementer', 'bae-kalender' ),
                'not_found'          => __( 'Ingen arrangementer funnet.', 'bae-kalender' ),
                'not_found_in_trash' => __( 'Ingen arrangementer i papirkurven.', 'bae-kalender' ),
                'all_items'          => __( 'Alle arrangementer', 'bae-kalender' ),
                'menu_name'          => __( 'Arrangementer', 'bae-kalender' ),
            ),
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => 'bae-kalender',
            'show_in_rest'        => false,
            'supports'            => array( 'title', 'editor' ),
            'capability_type'     => 'post',
            'has_archive'         => false,
            'rewrite'             => false,
            'menu_icon'           => 'dashicons-calendar',
        ) );
    }

    public function columns( $cols ) {
        $new = array();
        foreach ( $cols as $key => $label ) {
            $new[ $key ] = $label;
            if ( 'title' === $key ) {
                $new['bae_start']   = __( 'Start', 'bae-kalender' );
                $new['bae_sted']    = __( 'Sted', 'bae-kalender' );
                $new['bae_kilde']   = __( 'Kilde', 'bae-kalender' );
                $new['bae_url']     = __( 'Event-URL', 'bae-kalender' );
                $new['bae_bransje'] = __( 'Bransje', 'bae-kalender' );
            }
        }
        return $new;
    }

    public function column_content( $column, $post_id ) {
        switch ( $column ) {
            case 'bae_start':
                $start = get_post_meta( $post_id, '_bae_start', true );
                if ( $start ) {
                    $ts = strtotime( $start );
                    echo esc_html( $ts ? wp_date( 'd.m.Y H:i', $ts ) : $start );
                } else {
                    echo '<em style="color:#aaa">–</em>';
                }
                break;
            case 'bae_sted':
                echo esc_html( get_post_meta( $post_id, '_bae_sted', true ) );
                break;
            case 'bae_kilde':
                $kid = get_post_meta( $post_id, '_bae_kilde_id', true );
                if ( $kid ) {
                    foreach ( $this->repo->get_feeds() as $s ) {
                        if ( $s['id'] === $kid ) {
                            echo esc_html( $s['navn'] );
                            return;
                        }
                    }
                    echo '<em style="color:#aaa">' . esc_html( $kid ) . '</em>';
                }
                break;
            case 'bae_url':
                $url = get_post_meta( $post_id, '_bae_url', true );
                if ( $url ) {
                    $host = wp_parse_url( $url, PHP_URL_HOST );
                    echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $host ? $host : $url ) . '</a>';
                } else {
                    echo '<em style="color:#aaa">–</em>';
                }
                break;
            case 'bae_bransje':
                echo esc_html( get_post_meta( $post_id, '_bae_bransje', true ) );
                break;
        }
    }

    public function register_meta_box() {
        add_meta_box(
            'bae_arrangement_details',
            __( 'Arrangement-detaljer', 'bae-kalender' ),
            array( $this, 'render_meta_box' ),
            self::POST_TYPE,
            'normal',
            'high'
        );
    }

    public function render_meta_box( $post ) {
        wp_nonce_field( 'bae_arrangement_save', 'bae_arrangement_nonce' );

        $start    = get_post_meta( $post->ID, '_bae_start', true );
        $end      = get_post_meta( $post->ID, '_bae_end', true );
        $all_day  = (int) get_post_meta( $post->ID, '_bae_all_day', true );
        $sted     = get_post_meta( $post->ID, '_bae_sted', true );
        $url      = get_post_meta( $post->ID, '_bae_url', true );
        $kilde_id = get_post_meta( $post->ID, '_bae_kilde_id', true );
        $bransje  = get_post_meta( $post->ID, '_bae_bransje', true );
        $type     = get_post_meta( $post->ID, '_bae_type', true );
        $color    = get_post_meta( $post->ID, '_bae_color', true );
        if ( '' === $color ) $color = '#2563eb';

        $sources = $this->repo->get_feeds();
        usort( $sources, function ( $a, $b ) {
            $ka = isset( $a['kategori'] ) ? $a['kategori'] : '';
            $kb = isset( $b['kategori'] ) ? $b['kategori'] : '';
            $c  = strnatcasecmp( $ka, $kb );
            if ( 0 !== $c ) return $c;
            return strnatcasecmp( isset( $a['navn'] ) ? $a['navn'] : '', isset( $b['navn'] ) ? $b['navn'] : '' );
        } );
        ?>
        <table class="form-table">
            <tr>
                <th><label for="bae-start"><?php esc_html_e( 'Start (dato & klokkeslett)', 'bae-kalender' ); ?></label></th>
                <td><input type="datetime-local" id="bae-start" name="bae_start" value="<?php echo esc_attr( $start ); ?>" required /></td>
            </tr>
            <tr>
                <th><label for="bae-end"><?php esc_html_e( 'Slutt (valgfri)', 'bae-kalender' ); ?></label></th>
                <td><input type="datetime-local" id="bae-end" name="bae_end" value="<?php echo esc_attr( $end ); ?>" /></td>
            </tr>
            <tr>
                <th><label><?php esc_html_e( 'Hele dagen', 'bae-kalender' ); ?></label></th>
                <td><label><input type="checkbox" name="bae_all_day" value="1" <?php checked( $all_day, 1 ); ?> /> <?php esc_html_e( 'Skjul klokkeslett – vis bare datoer', 'bae-kalender' ); ?></label></td>
            </tr>
            <tr>
                <th><label for="bae-sted"><?php esc_html_e( 'Sted', 'bae-kalender' ); ?></label></th>
                <td><input type="text" id="bae-sted" name="bae_sted" value="<?php echo esc_attr( $sted ); ?>" class="regular-text" placeholder="Oslo / Digital / Norge" /></td>
            </tr>
            <tr>
                <th><label for="bae-url"><?php esc_html_e( 'Lenke til arrangement', 'bae-kalender' ); ?></label></th>
                <td><input type="url" id="bae-url" name="bae_url" value="<?php echo esc_attr( $url ); ?>" class="regular-text" placeholder="https://" /></td>
            </tr>
            <tr>
                <th><label for="bae-kilde"><?php esc_html_e( 'Kilde', 'bae-kalender' ); ?></label></th>
                <td>
                    <select id="bae-kilde" name="bae_kilde_id">
                        <option value=""><?php esc_html_e( '— Ingen —', 'bae-kalender' ); ?></option>
                        <?php foreach ( $sources as $s ) : ?>
                            <option value="<?php echo esc_attr( $s['id'] ); ?>" <?php selected( $kilde_id, $s['id'] ); ?>>
                                <?php echo esc_html( ( ! empty( $s['kategori'] ) ? $s['kategori'] . ' – ' : '' ) . ( $s['navn'] ?? '' ) ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e( 'Velg en kilde – farge, bransje og type arves som standard når feltene under står tomme.', 'bae-kalender' ); ?></p>
                </td>
            </tr>
            <tr>
                <th><label for="bae-bransje"><?php esc_html_e( 'Bransje', 'bae-kalender' ); ?></label></th>
                <td>
                    <select id="bae-bransje" name="bae_bransje">
                        <option value=""><?php esc_html_e( '— Arv fra kilde —', 'bae-kalender' ); ?></option>
                        <option value="bygg"    <?php selected( $bransje, 'bygg' ); ?>><?php esc_html_e( 'Bygg', 'bae-kalender' ); ?></option>
                        <option value="anlegg"  <?php selected( $bransje, 'anlegg' ); ?>><?php esc_html_e( 'Anlegg', 'bae-kalender' ); ?></option>
                        <option value="eiendom" <?php selected( $bransje, 'eiendom' ); ?>><?php esc_html_e( 'Eiendom', 'bae-kalender' ); ?></option>
                        <option value="annet"   <?php selected( $bransje, 'annet' ); ?>><?php esc_html_e( 'Annet', 'bae-kalender' ); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="bae-type"><?php esc_html_e( 'Type', 'bae-kalender' ); ?></label></th>
                <td>
                    <select id="bae-type" name="bae_type">
                        <option value=""><?php esc_html_e( '— Arv fra kilde —', 'bae-kalender' ); ?></option>
                        <option value="konferanse" <?php selected( $type, 'konferanse' ); ?>><?php esc_html_e( 'Konferanse', 'bae-kalender' ); ?></option>
                        <option value="webinar"    <?php selected( $type, 'webinar' ); ?>><?php esc_html_e( 'Webinar', 'bae-kalender' ); ?></option>
                        <option value="kurs"       <?php selected( $type, 'kurs' ); ?>><?php esc_html_e( 'Kurs', 'bae-kalender' ); ?></option>
                        <option value="messe"      <?php selected( $type, 'messe' ); ?>><?php esc_html_e( 'Messe', 'bae-kalender' ); ?></option>
                        <option value="annet"      <?php selected( $type, 'annet' ); ?>><?php esc_html_e( 'Annet', 'bae-kalender' ); ?></option>
                    </select>
                </td>
            </tr>
            <tr>
                <th><label for="bae-color"><?php esc_html_e( 'Farge i kalenderen', 'bae-kalender' ); ?></label></th>
                <td><input type="color" id="bae-color" name="bae_color" value="<?php echo esc_attr( $color ); ?>" /> <span class="description"><?php esc_html_e( 'Tom = arv fra kilde', 'bae-kalender' ); ?></span></td>
            </tr>
        </table>
        <?php
    }

    public function save_meta( $post_id, $post ) {
        if ( ! isset( $_POST['bae_arrangement_nonce'] ) || ! wp_verify_nonce( $_POST['bae_arrangement_nonce'], 'bae_arrangement_save' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $start = isset( $_POST['bae_start'] ) ? sanitize_text_field( wp_unslash( $_POST['bae_start'] ) ) : '';
        $end   = isset( $_POST['bae_end'] ) ? sanitize_text_field( wp_unslash( $_POST['bae_end'] ) ) : '';
        $color = isset( $_POST['bae_color'] ) ? sanitize_hex_color( $_POST['bae_color'] ) : '';

        update_post_meta( $post_id, '_bae_start',     $start );
        update_post_meta( $post_id, '_bae_end',       $end );
        update_post_meta( $post_id, '_bae_all_day',   ! empty( $_POST['bae_all_day'] ) ? 1 : 0 );
        update_post_meta( $post_id, '_bae_sted',      isset( $_POST['bae_sted'] ) ? sanitize_text_field( wp_unslash( $_POST['bae_sted'] ) ) : '' );
        update_post_meta( $post_id, '_bae_url',       isset( $_POST['bae_url'] ) ? esc_url_raw( wp_unslash( $_POST['bae_url'] ) ) : '' );
        update_post_meta( $post_id, '_bae_kilde_id',  isset( $_POST['bae_kilde_id'] ) ? sanitize_key( $_POST['bae_kilde_id'] ) : '' );
        update_post_meta( $post_id, '_bae_bransje',   isset( $_POST['bae_bransje'] ) ? sanitize_key( $_POST['bae_bransje'] ) : '' );
        update_post_meta( $post_id, '_bae_type',      isset( $_POST['bae_type'] ) ? sanitize_key( $_POST['bae_type'] ) : '' );
        update_post_meta( $post_id, '_bae_color',     $color );
    }

    /**
     * Filtrér admin-lista over arrangementer slik at events fra inaktive kilder skjules.
     * Manuelle events uten kilde-id vises alltid.
     */
    public function filter_admin_list( $query ) {
        if ( ! is_admin() || ! $query->is_main_query() ) {
            return;
        }
        if ( $query->get( 'post_type' ) !== self::POST_TYPE ) {
            return;
        }
        $sources = $this->repo->get_feeds();
        $inactive_ids = array();
        foreach ( $sources as $s ) {
            if ( empty( $s['active'] ) && ! empty( $s['id'] ) ) {
                $inactive_ids[] = $s['id'];
            }
        }
        if ( empty( $inactive_ids ) ) {
            return;
        }
        $meta_query = $query->get( 'meta_query' );
        if ( ! is_array( $meta_query ) ) {
            $meta_query = array();
        }
        $meta_query[] = array(
            'relation' => 'OR',
            array(
                'key'     => '_bae_kilde_id',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_bae_kilde_id',
                'value'   => '',
                'compare' => '=',
            ),
            array(
                'key'     => '_bae_kilde_id',
                'value'   => $inactive_ids,
                'compare' => 'NOT IN',
            ),
        );
        $query->set( 'meta_query', $meta_query );
    }

    /**
     * Kjøres via filter 'bae_kalender_events'. Legger CPT-events til lista.
     *
     * @param array $events
     * @return array
     */
    public function inject_events( $events ) {
        $sources    = $this->repo->get_feeds();
        $source_map = array();
        foreach ( $sources as $s ) {
            $source_map[ $s['id'] ] = $s;
        }

        $query = new WP_Query( array(
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'no_found_rows'  => true,
        ) );

        if ( $query->have_posts() ) {
            foreach ( $query->posts as $post ) {
                $start_str = get_post_meta( $post->ID, '_bae_start', true );
                if ( ! $start_str ) {
                    continue;
                }
                $start_ts = strtotime( $start_str );
                if ( ! $start_ts ) {
                    continue;
                }

                $end_str = get_post_meta( $post->ID, '_bae_end', true );
                $end_ts  = $end_str ? strtotime( $end_str ) : null;

                $kilde_id = get_post_meta( $post->ID, '_bae_kilde_id', true );
                $event_url = get_post_meta( $post->ID, '_bae_url', true );

                // Hvis event-URL-domenet matcher en annen kilde enn det som er lagret, bruk den i stedet.
                if ( $event_url ) {
                    $event_host = wp_parse_url( $event_url, PHP_URL_HOST );
                    if ( $event_host ) {
                        $event_host = preg_replace( '#^www\\.#', '', mb_strtolower( $event_host ) );
                        foreach ( $source_map as $sid => $s ) {
                            if ( empty( $s['lenke'] ) ) continue;
                            $host = wp_parse_url( $s['lenke'], PHP_URL_HOST );
                            if ( ! $host ) continue;
                            $host = preg_replace( '#^www\\.#', '', mb_strtolower( $host ) );
                            if ( $host === $event_host ) {
                                $kilde_id = $sid;
                                break;
                            }
                        }
                    }
                }

                // Hopp over events fra kilder som finnes, men er deaktivert.
                if ( $kilde_id && isset( $source_map[ $kilde_id ] ) && empty( $source_map[ $kilde_id ]['active'] ) ) {
                    continue;
                }

                $kilde    = isset( $source_map[ $kilde_id ] ) ? $source_map[ $kilde_id ] : array();

                $bransje  = get_post_meta( $post->ID, '_bae_bransje', true );
                if ( '' === $bransje ) {
                    $bransje = isset( $kilde['bransje'] ) ? $kilde['bransje'] : 'annet';
                }
                $type = get_post_meta( $post->ID, '_bae_type', true );
                if ( '' === $type ) {
                    $type = isset( $kilde['type'] ) ? $kilde['type'] : 'annet';
                }
                $color = get_post_meta( $post->ID, '_bae_color', true );
                if ( '' === $color ) {
                    $color = isset( $kilde['color'] ) ? $kilde['color'] : '#2563eb';
                }

                $events[] = array(
                    'uid'         => 'bae_arrangement_' . $post->ID,
                    'title'       => get_the_title( $post ),
                    'description' => wp_strip_all_tags( $post->post_content ),
                    'location'    => get_post_meta( $post->ID, '_bae_sted', true ),
                    'url'         => get_post_meta( $post->ID, '_bae_url', true ),
                    'start'       => $start_ts,
                    'end'         => $end_ts,
                    'all_day'     => (bool) get_post_meta( $post->ID, '_bae_all_day', true ),
                    'feed_id'     => $kilde_id,
                    'feed_name'   => isset( $kilde['navn'] ) ? $kilde['navn'] : __( 'Manuelt arrangement', 'bae-kalender' ),
                    'bransje'     => $bransje,
                    'type'        => $type,
                    'sted_tag'    => isset( $kilde['sted'] ) ? $kilde['sted'] : '',
                    'color'       => $color,
                );
            }
        }

        usort( $events, function ( $a, $b ) {
            return ( $a['start'] <=> $b['start'] );
        } );

        return $events;
    }
}
