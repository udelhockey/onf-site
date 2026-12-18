<?php
/**
 * Plugin Name: Tournament Bracket Manager
 * Plugin URI:  https://www.madkel.com
 * Description: Create and manage single-elimination tournament brackets with player integration, manual/random seeding, and frontend admin controls.
 * Version:     1.3.2
 * Author:      Madkel
 * Author URI:  https://www.madkel.com
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tournament-bracket-manager
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

// Plugin constants.
define( 'TBM_VERSION', '1.3.2' );
define( 'TBM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TBM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TBM_PLUGIN_FILE', __FILE__ );

// Autoload includes.
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-bracket.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-cpt.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-cache.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-ajax.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-admin.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-frontend.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-settings.php';
require_once TBM_PLUGIN_DIR . 'includes/class-tbm-plugin.php';

/**
 * Activation hook.
 */
function tbm_activate() {
    // Grant capability to administrators.
    $admin_role = get_role( 'administrator' );
    if ( $admin_role ) {
        $admin_role->add_cap( 'manage_tournament_brackets' );
    }

    // Register CPT so rewrite rules are generated.
    TBM_CPT::register_post_type();
    flush_rewrite_rules();
}
register_activation_hook( TBM_PLUGIN_FILE, 'tbm_activate' );

/**
 * Deactivation hook.
 */
function tbm_deactivate() {
    flush_rewrite_rules();
}
register_deactivation_hook( TBM_PLUGIN_FILE, 'tbm_deactivate' );

/**
 * Boot the plugin.
 */
function tbm_init() {
    TBM_Plugin::get_instance();
}
add_action( 'plugins_loaded', 'tbm_init' );
