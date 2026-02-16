<?php
/**
 * TBM_CPT – Registers the "tournament" custom post type.
 */

defined( 'ABSPATH' ) || exit;

class TBM_CPT {

    public function __construct() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
    }

    /**
     * Register the tournament CPT.
     * Called statically so the activation hook can also invoke it.
     */
    public static function register_post_type() {

        $labels = array(
            'name'                  => _x( 'Tournaments', 'Post type general name', 'tournament-bracket-manager' ),
            'singular_name'         => _x( 'Tournament', 'Post type singular name', 'tournament-bracket-manager' ),
            'menu_name'             => _x( 'Tournaments', 'Admin menu text', 'tournament-bracket-manager' ),
            'add_new'               => __( 'Add New', 'tournament-bracket-manager' ),
            'add_new_item'          => __( 'Add New Tournament', 'tournament-bracket-manager' ),
            'edit_item'             => __( 'Edit Tournament', 'tournament-bracket-manager' ),
            'new_item'              => __( 'New Tournament', 'tournament-bracket-manager' ),
            'view_item'             => __( 'View Tournament', 'tournament-bracket-manager' ),
            'search_items'          => __( 'Search Tournaments', 'tournament-bracket-manager' ),
            'not_found'             => __( 'No tournaments found.', 'tournament-bracket-manager' ),
            'not_found_in_trash'    => __( 'No tournaments found in Trash.', 'tournament-bracket-manager' ),
            'all_items'             => __( 'All Tournaments', 'tournament-bracket-manager' ),
        );

        $args = array(
            'labels'              => $labels,
            'public'              => false,
            'show_ui'             => true,
            'show_in_menu'        => true,
            'menu_icon'           => 'dashicons-awards',
            'menu_position'       => 26,
            'supports'            => array( 'title' ),
            'has_archive'         => false,
            'rewrite'             => false,
            'show_in_rest'        => false,
            'capability_type'     => 'post',
            'exclude_from_search' => true,
        );

        register_post_type( 'tournament', $args );
    }
}
