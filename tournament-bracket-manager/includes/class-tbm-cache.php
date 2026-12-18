<?php
/**
 * TBM_Cache – Keeps cached bracket pages current.
 *
 * Results, players and dates are saved over admin-ajax and only change post meta, so a page cache
 * (SiteGround Speed Optimizer on opennetfoundation.org) never learns the bracket page changed and
 * keeps serving visitors an old copy. When any `_tbm_` meta of a tournament changes, this clears the
 * cached copy of every published page that shows that tournament (block or shortcode), once per request.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Cache {

    /** @var int[] Tournaments whose bracket changed during this request. */
    private $changed = array();

    public function __construct() {
        add_action( 'added_post_meta',   array( $this, 'meta_changed' ), 10, 3 );
        add_action( 'updated_post_meta', array( $this, 'meta_changed' ), 10, 3 );
        add_action( 'deleted_post_meta', array( $this, 'meta_changed' ), 10, 3 );
    }

    /**
     * Remember a tournament whose bracket meta was added, updated or deleted.
     */
    public function meta_changed( $meta_ids, $object_id, $meta_key ) {
        if ( 0 !== strpos( (string) $meta_key, '_tbm_' ) || 'tournament' !== get_post_type( (int) $object_id ) ) {
            return;
        }
        if ( empty( $this->changed ) ) {
            add_action( 'shutdown', array( $this, 'purge_changed' ) );
        }
        $this->changed[ (int) $object_id ] = (int) $object_id;
    }

    /**
     * End of request: purge each page that shows a changed tournament.
     */
    public function purge_changed() {
        if ( empty( $this->changed ) ) {
            return;
        }
        foreach ( self::get_page_ids( $this->changed ) as $page_id ) {
            $url = get_permalink( $page_id );
            if ( $url ) {
                self::purge_url( $url );
            }
        }

        /**
         * Fires after a request changed one or more brackets (for other caches to hook into).
         *
         * @param int[] $tournament_ids
         */
        do_action( 'tbm_brackets_changed', array_values( $this->changed ) );
    }

    /**
     * Published pages/posts that show one of these tournaments.
     *
     * @param  int[] $tournament_ids
     * @return int[]
     */
    public static function get_page_ids( array $tournament_ids ) {
        global $wpdb;

        $where = array();
        foreach ( $tournament_ids as $id ) {
            $id      = (int) $id;
            $where[] = $wpdb->prepare( 'post_content LIKE %s', '%"tournamentId":' . $id . '}%' );
            $where[] = $wpdb->prepare( 'post_content LIKE %s', '%"tournamentId":' . $id . ',%' );
            $where[] = $wpdb->prepare( 'post_content LIKE %s', '%tournament_bracket id="' . $id . '"%' );
        }
        if ( empty( $where ) ) {
            return array();
        }

        // Each condition is prepared above.
        $sql = "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item') AND (" . implode( ' OR ', $where ) . ')';
        return array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
    }

    /**
     * Clear one URL from the page caches we know about.
     */
    public static function purge_url( $url ) {
        // SiteGround Speed Optimizer.
        if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
            sg_cachepress_purge_cache( $url );
        }
    }
}
