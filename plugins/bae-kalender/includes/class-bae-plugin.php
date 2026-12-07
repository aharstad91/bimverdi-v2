<?php
/**
 * Hovedklasse for BAE Kalender.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class BAE_Kalender_Plugin {

    /** @var BAE_Kalender_Plugin|null */
    private static $instance = null;

    /** @var BAE_Kalender_Settings */
    public $settings;
    /** @var BAE_Kalender_Feed_Repository */
    public $feeds;
    /** @var BAE_Kalender_REST */
    public $rest;
    /** @var BAE_Kalender_Shortcode */
    public $shortcode;
    /** @var BAE_Kalender_Arrangement_CPT */
    public $arrangement;
    /** @var BAE_Kalender_Events_Scanner */
    public $scanner;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->feeds     = new BAE_Kalender_Feed_Repository();
        $this->settings  = new BAE_Kalender_Settings( $this->feeds );
        $this->rest      = new BAE_Kalender_REST( $this->feeds );
        $this->shortcode   = new BAE_Kalender_Shortcode( $this->feeds );
        $this->arrangement = new BAE_Kalender_Arrangement_CPT( $this->feeds );
        $this->scanner     = new BAE_Kalender_Events_Scanner( $this->feeds );

        add_action( 'init', array( $this, 'load_textdomain' ) );
        add_action( 'bae_kalender_refresh_feeds', array( $this->feeds, 'refresh_all' ) );
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'bae-kalender', false, dirname( plugin_basename( BAE_KALENDER_FILE ) ) . '/languages' );
    }

    public static function on_activate() {
        $settings = get_option( 'bae_kalender_settings', null );
        if ( null === $settings ) {
            add_option( 'bae_kalender_settings', array(
                'cache_minutes' => 60,
                'first_weekday' => 1,
                'months_ahead'  => 12,
            ) );
        }

        // Frø standardkilder dersom listen er tom.
        if ( ! class_exists( 'BAE_Kalender_Feed_Repository' ) ) {
            require_once BAE_KALENDER_DIR . 'includes/class-bae-ical-parser.php';
            require_once BAE_KALENDER_DIR . 'includes/class-bae-feed-repository.php';
        }
        $repo    = new BAE_Kalender_Feed_Repository();
        $current = $repo->get_feeds();
        if ( empty( $current ) ) {
            $repo->seed_defaults( true );
        }

        if ( ! wp_next_scheduled( 'bae_kalender_refresh_feeds' ) ) {
            wp_schedule_event( time() + 60, 'hourly', 'bae_kalender_refresh_feeds' );
        }
    }

    public static function on_deactivate() {
        $timestamp = wp_next_scheduled( 'bae_kalender_refresh_feeds' );
        if ( $timestamp ) {
            wp_unschedule_event( $timestamp, 'bae_kalender_refresh_feeds' );
        }
    }
}
