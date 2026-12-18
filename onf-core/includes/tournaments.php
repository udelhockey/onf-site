<?php
/**
 * Tournament Bracket Manager + SiteGround cache.
 *
 * The bracket plugin saves results in the background (admin-ajax) and only updates post meta, so
 * SiteGround's page cache never hears about it and visitors keep seeing an old bracket.
 * When a tournament's bracket data changes, clear the cached copy of every page that shows it.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tournament IDs whose bracket changed in this request (purged once, at the end of the request).
 *
 * @param int $tournament_id Add this tournament; 0 just reads the list.
 * @return int[]
 */
function onf_tournaments_to_purge( int $tournament_id = 0 ) {
	static $ids = array();
	if ( $tournament_id ) {
		$ids[ $tournament_id ] = $tournament_id;
	}
	return $ids;
}

/**
 * Bracket meta changed (added, updated or deleted): remember the tournament.
 */
function onf_tournament_meta_changed( $meta_ids, $object_id, $meta_key ) {
	if ( 0 !== strpos( (string) $meta_key, '_tbm_' ) || 'tournament' !== get_post_type( (int) $object_id ) ) {
		return;
	}
	if ( ! onf_tournaments_to_purge() ) {
		add_action( 'shutdown', 'onf_purge_tournament_pages' );
	}
	onf_tournaments_to_purge( (int) $object_id );
}
add_action( 'added_post_meta', 'onf_tournament_meta_changed', 10, 3 );
add_action( 'updated_post_meta', 'onf_tournament_meta_changed', 10, 3 );
add_action( 'deleted_post_meta', 'onf_tournament_meta_changed', 10, 3 );

/**
 * Published pages and posts showing one of these tournaments (block or shortcode).
 *
 * @param int[] $tournament_ids
 * @return int[]
 */
function onf_tournament_page_ids( array $tournament_ids ) {
	global $wpdb;
	$where = array();
	foreach ( $tournament_ids as $id ) {
		$where[] = $wpdb->prepare( 'post_content LIKE %s', '%"tournamentId":' . (int) $id . '}%' );
		$where[] = $wpdb->prepare( 'post_content LIKE %s', '%"tournamentId":' . (int) $id . ',%' );
		$where[] = $wpdb->prepare( 'post_content LIKE %s', '%tournament_bracket id="' . (int) $id . '"%' );
	}
	if ( ! $where ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- each condition is prepared above.
	return array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('revision','nav_menu_item') AND (" . implode( ' OR ', $where ) . ')' ) );
}

/**
 * End of request: clear SiteGround's cached copy of each page showing a changed bracket.
 */
function onf_purge_tournament_pages() {
	$tournaments = onf_tournaments_to_purge();
	if ( ! $tournaments || ! function_exists( 'sg_cachepress_purge_cache' ) ) {
		return;
	}
	foreach ( onf_tournament_page_ids( $tournaments ) as $page_id ) {
		$url = get_permalink( $page_id );
		if ( $url ) {
			sg_cachepress_purge_cache( $url );
		}
	}
}
