<?php
/**
 * Clean up player pages (Bob, 2026-12-02): remove the old GiveWP material from player page content
 * now that the player page blocks show all of it:
 * - [give_form] → the ONF donate form; [give_donor_wall] / give/donor-wall → Supporters;
 *   [give_totals] "has raised …" lines → the all-time total; [give_goal] → the progress bar;
 * - the EliteProspects [iframe] (when the player has an EliteProspects ID) → the Stats section;
 * - sponsor logos (player has a sponsor, or the logo links to / is a Sponsor's) → the Sponsored by card;
 * - "Thank you donors!" / "Past Stats" / "Lifetime Amount Raised" / "Chowder Cup" headings, dividers, empty
 *   paragraphs and groups left behind.
 * Bios, awards, photos and video links stay. Each changed page keeps its old content in `_onf_old_content`
 * (and a revision), and "Undo" puts it back.
 *
 * @package ONF_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sponsor websites (host) and logo attachment IDs, for spotting sponsor logos in old content.
 *
 * @return array [ hosts => string[], logos => int[] ]
 */
function onf_cleanup_sponsor_marks() {
	static $marks = null;
	if ( null !== $marks ) {
		return $marks;
	}
	$marks = array(
		'hosts' => array(),
		'logos' => array(),
	);
	$ids = get_posts(
		array(
			'post_type'      => 'onf_sponsor',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $ids as $id ) {
		$host = onf_cleanup_host( (string) get_post_meta( $id, 'url', true ) );
		if ( $host ) {
			$marks['hosts'][] = $host;
		}
		$logo = (int) get_post_thumbnail_id( $id );
		if ( $logo ) {
			$marks['logos'][] = $logo;
		}
	}
	return $marks;
}

function onf_cleanup_host( string $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	return preg_replace( '/^www\./', '', $host );
}

/**
 * Is this image (with its optional link) a sponsor logo on this player's page?
 */
function onf_cleanup_is_logo( int $player_id, string $html ) {
	$marks = onf_cleanup_sponsor_marks();
	if ( preg_match( '/wp-image-(\d+)/', $html, $m ) && in_array( (int) $m[1], $marks['logos'], true ) ) {
		return true;
	}
	if ( preg_match( '/<a\s[^>]*href=["\']([^"\']+)["\']/i', $html, $m ) ) {
		$host = onf_cleanup_host( html_entity_decode( $m[1] ) );
		if ( $host && in_array( $host, $marks['hosts'], true ) ) {
			return true;
		}
	}
	// A sponsored player: the image at the top of the old page is the sponsor's logo.
	return null !== onf_player_sponsor( $player_id ) || '' !== trim( (string) get_post_meta( $player_id, 'sponsor', true ) );
}

/**
 * Clean a piece of classic (non-block) HTML.
 *
 * @param array $removed Running tally, label => count.
 */
function onf_cleanup_html( int $player_id, string $html, array &$removed ) {
	$count = static function ( string $label, int $n ) use ( &$removed ) {
		if ( $n > 0 ) {
			$removed[ $label ] = ( $removed[ $label ] ?? 0 ) + $n;
		}
	};
	$labels = array(
		'give_form'        => __( 'GiveWP form', 'onf-core' ),
		'give_donor_wall'  => __( 'GiveWP donor list', 'onf-core' ),
		'give_totals'      => __( '"has raised" line', 'onf-core' ),
		'give_goal'        => __( 'GiveWP goal', 'onf-core' ),
	);
	$html = str_replace( "\r", '', $html );
	$html = preg_replace_callback(
		'/\[?\[(give_[a-z_]+)\b[^\]]*\]\]?/i', // Also a doubled [[give_totals …]] typo.
		static function ( $m ) use ( $count, $labels ) {
			$count( $labels[ strtolower( $m[1] ) ] ?? __( 'Other GiveWP shortcode', 'onf-core' ), 1 );
			return '';
		},
		$html
	);
	if ( get_post_meta( $player_id, 'ep_id', true ) ) {
		$html = preg_replace( '/\[iframe\b[^\]]*eliteprospects\.com[^\]]*\]/i', '', $html, -1, $n );
		$count( __( 'EliteProspects stats embed', 'onf-core' ), $n );
	}
	$html = preg_replace_callback(
		'#(?:<a\s[^>]*>\s*)?<img\b[^>]*>(?:\s*</a>)?#i',
		static function ( $m ) use ( $player_id, $count ) {
			if ( onf_cleanup_is_logo( $player_id, $m[0] ) ) {
				$count( __( 'Sponsor logo', 'onf-core' ), 1 );
				return '';
			}
			return $m[0];
		},
		$html
	);
	$html = preg_replace( '#<h[1-6][^>]*>(?:\s*<[^>]+>)*\s*(?:Thank you donors!?|Past Stats|Hockey Stats|Stats|Lifetime Amount Raised|Chowder Cup)\s*(?:</[^>]+>\s*)*</h[1-6]>#i', '', $html, -1, $n );
	$count( __( 'Old heading', 'onf-core' ), $n );
	$html = preg_replace( '#<hr\b[^>]*/?>#i', '', $html, -1, $n );
	$count( __( 'Divider', 'onf-core' ), $n );
	$html = preg_replace( '/&nbsp;/i', ' ', $html );
	$html = preg_replace( '/^[ \t]*[\[\]][ \t]*$/m', '', $html ); // A stray bracket left on its own line.
	// Wrappers emptied above: <p></p>, <div class="give-lifetime-total"></div>, <p><b><i></i></b></p> …
	do {
		$html = preg_replace( '#<(p|div|h[1-6]|b|i|em|strong|span|figure|a)\b[^>]*>\s*</\1>#i', '', $html, -1, $n );
	} while ( $n > 0 );
	return trim( preg_replace( "/\n{3,}/", "\n\n", $html ) );
}

/**
 * Clean a list of parsed blocks (recursive). Returns the kept blocks.
 */
function onf_cleanup_blocks( int $player_id, array $blocks, array &$removed ) {
	$out = array(); // Keyed by the block's original position.
	foreach ( array_values( $blocks ) as $idx => $block ) {
		$name = (string) $block['blockName'];
		if ( 0 === strpos( $name, 'give/' ) ) {
			$removed[ __( 'GiveWP block', 'onf-core' ) ] = ( $removed[ __( 'GiveWP block', 'onf-core' ) ] ?? 0 ) + 1;
			continue;
		}
		if ( 'core/separator' === $name ) {
			$removed[ __( 'Divider', 'onf-core' ) ] = ( $removed[ __( 'Divider', 'onf-core' ) ] ?? 0 ) + 1;
			continue;
		}
		if ( $block['innerBlocks'] ) {
			$kept = onf_cleanup_blocks( $player_id, $block['innerBlocks'], $removed );
			if ( ! $kept ) {
				continue; // A group / columns / column left empty.
			}
			// innerContent holds a null where each inner block goes: keep the nulls of the blocks we kept.
			$content = array();
			$i       = 0;
			foreach ( $block['innerContent'] as $piece ) {
				if ( null === $piece ) {
					if ( isset( $kept[ $i ] ) ) {
						$content[] = null;
					}
					++$i;
				} else {
					$content[] = $piece;
				}
			}
			$block['innerBlocks']  = array_values( $kept );
			$block['innerContent'] = $content;
			$out[ $idx ]           = $block;
			continue;
		}
		// Leaf: clean its HTML the same way as classic content.
		$before = implode( '', array_filter( $block['innerContent'], 'is_string' ) );
		if ( 'core/image' === $name && onf_cleanup_is_logo( $player_id, $before ) ) {
			$removed[ __( 'Sponsor logo', 'onf-core' ) ] = ( $removed[ __( 'Sponsor logo', 'onf-core' ) ] ?? 0 ) + 1;
			continue;
		}
		if ( 'core/image' === $name || 0 === strpos( $name, 'core/embed' ) || 'core/video' === $name ) {
			$out[ $idx ] = $block;
			continue;
		}
		$after = onf_cleanup_html( $player_id, $before, $removed );
		if ( '' === trim( wp_strip_all_tags( $after ) ) && ! preg_match( '#<(img|iframe|video|embed)\b#i', $after ) ) {
			if ( null === $block['blockName'] && '' === trim( $before ) ) {
				continue; // Blank space between blocks.
			}
			if ( 'core/paragraph' === $name && '' === trim( wp_strip_all_tags( $before ) ) ) {
				$removed[ __( 'Empty paragraph', 'onf-core' ) ] = ( $removed[ __( 'Empty paragraph', 'onf-core' ) ] ?? 0 ) + 1;
			}
			continue;
		}
		if ( trim( $after ) !== trim( str_replace( "\r", '', $before ) ) ) {
			$block['innerHTML']    = $after;
			$block['innerContent'] = array( $after );
		}
		$out[ $idx ] = $block;
	}
	return $out;
}

/**
 * What a player's page content becomes.
 *
 * @return array [ content => string, removed => label => count ]
 */
function onf_cleanup_player_content( WP_Post $player ) {
	$removed = array();
	$content = (string) $player->post_content;
	if ( has_blocks( $content ) ) {
		$new = serialize_blocks( array_values( onf_cleanup_blocks( (int) $player->ID, parse_blocks( $content ), $removed ) ) );
	} else {
		$new = onf_cleanup_html( (int) $player->ID, $content, $removed );
	}
	$new = trim( $new );
	// Nothing worth showing left (only tags / block comments): an empty page.
	if ( '' === trim( wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', '', $new ) ) ) && ! preg_match( '#<(img|iframe|video)\b#i', $new ) ) {
		$new = '';
	}
	return array(
		'content' => $new,
		'removed' => $removed,
	);
}

/**
 * Dry run / run the cleanup over every player page.
 *
 * @return array[] One row per player that changes: id, removed, kept (text preview, '' = page becomes empty).
 */
function onf_cleanup_players( bool $commit ) {
	$rows    = array();
	$players = get_posts(
		array(
			'post_type'      => 'player',
			'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'future' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	foreach ( $players as $player ) {
		if ( '' === trim( $player->post_content ) ) {
			continue;
		}
		$result = onf_cleanup_player_content( $player );
		if ( $result['content'] === trim( $player->post_content ) ) {
			continue;
		}
		$text   = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '/<!--.*?-->/s', '', $result['content'] ) ) ) );
		$rows[] = array(
			'id'      => (int) $player->ID,
			'removed' => $result['removed'],
			'kept'    => $text,
			'media'   => (bool) preg_match( '#<(img|iframe|video)\b#i', $result['content'] ),
		);
		if ( $commit ) {
			if ( ! metadata_exists( 'post', $player->ID, '_onf_old_content' ) ) {
				add_post_meta( $player->ID, '_onf_old_content', wp_slash( $player->post_content ), true );
			}
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $player->ID,
						'post_content' => $result['content'],
					)
				)
			);
		}
	}
	return $rows;
}

/**
 * Put back the content saved before the cleanup.
 *
 * @return int Pages restored.
 */
function onf_cleanup_players_undo() {
	global $wpdb;
	$ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_onf_old_content'" );
	foreach ( $ids as $id ) {
		$old = get_post_meta( (int) $id, '_onf_old_content', true );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => (int) $id,
					'post_content' => (string) $old,
				)
			)
		);
		delete_post_meta( (int) $id, '_onf_old_content' );
	}
	return count( $ids );
}

function onf_render_player_cleanup_tool() {
	$rows   = null;
	$commit = false;
	$undone = null;
	if ( isset( $_POST['onf_pc_mode'] ) && check_admin_referer( 'onf_player_cleanup' ) ) {
		$mode = sanitize_key( wp_unslash( $_POST['onf_pc_mode'] ) );
		if ( 'undo' === $mode ) {
			$undone = onf_cleanup_players_undo();
		} else {
			$commit = 'run' === $mode;
			$rows   = onf_cleanup_players( $commit );
		}
	}
	global $wpdb;
	$saved = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_onf_old_content'" );

	echo '<hr><h2 id="onf-player-cleanup">' . esc_html__( 'Clean up player pages', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Removes the old GiveWP material from player page text: GiveWP forms, donor lists, "has raised" lines, the EliteProspects stats embed, sponsor logos, and the "Thank you donors!" headings and dividers around them. The player page already shows all of these (donate form, Supporters, all-time total, Stats, Sponsored by). Bios, awards, photos and video links stay. Each page’s old text is kept, so Undo puts it back. Start with a dry run.', 'onf-core' ) . '</p>';
	echo '<form method="post" action="#onf-player-cleanup">';
	wp_nonce_field( 'onf_player_cleanup' );
	echo '<button class="button" name="onf_pc_mode" value="dry">' . esc_html__( 'Dry run (changes nothing)', 'onf-core' ) . '</button> ';
	echo '<button class="button button-primary" name="onf_pc_mode" value="run" onclick="return confirm(\'' . esc_js( __( 'Clean up the player pages now? (Undo puts the old text back.)', 'onf-core' ) ) . '\');">' . esc_html__( 'Clean up player pages', 'onf-core' ) . '</button>';
	if ( $saved ) {
		/* translators: %d: number of pages */
		echo ' <button class="button" name="onf_pc_mode" value="undo" onclick="return confirm(\'' . esc_js( __( 'Put the old text back on every cleaned page?', 'onf-core' ) ) . '\');">' . esc_html( sprintf( __( 'Undo (%d pages)', 'onf-core' ), $saved ) ) . '</button>';
	}
	echo '</form>';

	if ( null !== $undone ) {
		/* translators: %d: number of pages */
		echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'Put the old text back on %d player pages.', 'onf-core' ), $undone ) ) . '</p></div>';
	}
	if ( null === $rows ) {
		return;
	}
	$empty = count( array_filter( $rows, static fn( $r ) => '' === $r['kept'] && ! $r['media'] ) );
	echo '<h3>' . esc_html( $commit ? __( 'Done', 'onf-core' ) : __( 'Dry run — nothing was changed', 'onf-core' ) ) . '</h3>';
	/* translators: 1: pages changed, 2: pages left empty, 3: pages keeping text */
	echo '<p>' . esc_html( sprintf( __( '%1$d player pages change: %2$d end up empty, %3$d keep their bio / awards / photos.', 'onf-core' ), count( $rows ), $empty, count( $rows ) - $empty ) ) . '</p>';
	if ( ! $rows ) {
		return;
	}
	usort( $rows, static fn( $a, $b ) => strlen( $b['kept'] ) <=> strlen( $a['kept'] ) );
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Player', 'onf-core' ) . '</th><th>' . esc_html__( 'Removed', 'onf-core' ) . '</th><th>' . esc_html__( 'What stays', 'onf-core' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$removed = array();
		foreach ( $r['removed'] as $label => $n ) {
			$removed[] = $n > 1 ? $label . ' ×' . $n : $label;
		}
		if ( '' !== $r['kept'] ) {
			$kept = esc_html( wp_trim_words( $r['kept'], 30 ) ) . ( $r['media'] ? ' <em>' . esc_html__( '+ photo / video', 'onf-core' ) . '</em>' : '' );
		} elseif ( $r['media'] ) {
			$kept = '<em>' . esc_html__( 'photo / video only', 'onf-core' ) . '</em>';
		} else {
			$kept = '<em>' . esc_html__( '(empty page)', 'onf-core' ) . '</em>';
		}
		printf(
			'<tr><td><a href="%s">%s</a> · <a href="%s">%s</a></td><td>%s</td><td>%s</td></tr>',
			esc_url( get_edit_post_link( $r['id'] ) ),
			esc_html( get_the_title( $r['id'] ) ),
			esc_url( get_permalink( $r['id'] ) ),
			esc_html__( 'view', 'onf-core' ),
			esc_html( implode( ', ', $removed ) ),
			$kept // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
		);
	}
	echo '</tbody></table>';
}
