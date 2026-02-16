<?php
/**
 * Tournament Bracket Manager – Uninstall.
 *
 * Cleans up all plugin data when the plugin is deleted through the WP admin.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// 1. Delete all tournament posts and their meta.
$tournaments = get_posts( array(
    'post_type'   => 'tournament',
    'numberposts' => -1,
    'post_status' => 'any',
    'fields'      => 'ids',
) );

foreach ( $tournaments as $tournament_id ) {
    wp_delete_post( $tournament_id, true );
}

// 2. Clean up any orphaned post meta (safety net).
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_tbm_%'" );

// 3. Delete plugin options.
delete_option( 'tbm_settings' );
delete_option( 'tbm_db_version' );

// 4. Remove capability from administrator role.
$admin_role = get_role( 'administrator' );
if ( $admin_role ) {
    $admin_role->remove_cap( 'manage_tournament_brackets' );
}
