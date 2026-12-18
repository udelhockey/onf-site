<?php
/**
 * TBM_Plugin – Main orchestrator.
 *
 * Boots every sub-system of the plugin.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Plugin {

    /** @var TBM_Plugin|null */
    private static $instance = null;

    /** @var TBM_CPT */
    public $cpt;

    /** @var TBM_Admin */
    public $admin;

    /** @var TBM_Ajax */
    public $ajax;

    /** @var TBM_Frontend */
    public $frontend;

    /** @var TBM_Settings */
    public $settings;

    /** @var TBM_Cache */
    public $cache;

    /**
     * Singleton accessor.
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor – wire everything up.
     */
    private function __construct() {
        $this->cpt      = new TBM_CPT();
        $this->ajax     = new TBM_Ajax();
        $this->admin    = new TBM_Admin();
        $this->frontend = new TBM_Frontend();
        $this->settings = new TBM_Settings();
        $this->cache    = new TBM_Cache();

        // Load textdomain.
        add_action( 'init', array( $this, 'load_textdomain' ) );
    }

    /**
     * Load translations.
     */
    public function load_textdomain() {
        load_plugin_textdomain(
            'tournament-bracket-manager',
            false,
            dirname( plugin_basename( TBM_PLUGIN_FILE ) ) . '/languages'
        );
    }
}
