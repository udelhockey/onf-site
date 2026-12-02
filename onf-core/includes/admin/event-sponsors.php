<?php
/**
 * Event sponsors (Bob, 2026-12-02: get event sponsors above the fold). Event edit screen → "Event sponsors":
 * logo (Media Library), name, website, light-logo-on-dark. Shown as "Presented by" logos in the event header.
 * Tools → ONF Migration → "Fill event sponsors from event pages" moves the logos under an old page's
 * "Event Sponsors" heading into this box.
 */

defined( 'ABSPATH' ) || exit;

const ONF_SPONSOR_ROWS = 8;

add_action(
	'add_meta_boxes_onf_event',
	static function () {
		add_meta_box( 'onf_event_sponsors', __( 'Event sponsors', 'onf-core' ), 'onf_render_event_sponsors_box', 'onf_event', 'normal', 'high' );
	}
);

function onf_render_event_sponsors_box( WP_Post $post ) {
	wp_nonce_field( 'onf_save_sponsors', 'onf_sponsors_nonce' );
	$sponsors = onf_event_sponsors( $post->ID );
	echo '<p class="description">' . esc_html__( 'Shown as “Presented by” logos at the top of the event page. Logo from the Media Library; the website opens in a new tab. Tick “Dark” for a white logo. “Remove” takes the sponsor off this event; the arrows change the order. Save the event to keep changes.', 'onf-core' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Logo', 'onf-core' ) . '</th><th>' . esc_html__( 'Name', 'onf-core' ) . '</th><th>' . esc_html__( 'Website', 'onf-core' ) . '</th><th>' . esc_html__( 'Dark', 'onf-core' ) . '</th><th><span class="screen-reader-text">' . esc_html__( 'Order and remove', 'onf-core' ) . '</span></th></tr></thead><tbody>';
	for ( $i = 0; $i < ONF_SPONSOR_ROWS; $i++ ) {
		$s     = $sponsors[ $i ] ?? array( 'image' => 0, 'name' => '', 'url' => '', 'dark' => 0 );
		$thumb = $s['image'] ? wp_get_attachment_image( $s['image'], array( 80, 40 ), false, array( 'style' => 'display:block;max-height:40px;max-width:180px;width:auto;margin-bottom:4px' ) ) : '';
		printf(
			'<tr><td class="onf-reward-image" style="width:190px"><input type="hidden" name="onf_sponsors[%1$d][image]" value="%2$d"><span class="onf-reward-thumb">%3$s</span> <button type="button" class="button onf-reward-pick">%4$s</button> <button type="button" class="button-link onf-reward-clear"%5$s>%6$s</button></td>'
			. '<td><input type="text" name="onf_sponsors[%1$d][name]" value="%7$s" class="regular-text" aria-label="%8$s"></td>'
			. '<td><input type="url" name="onf_sponsors[%1$d][url]" value="%9$s" class="regular-text" placeholder="https://" aria-label="%10$s"></td>'
			. '<td><input type="checkbox" name="onf_sponsors[%1$d][dark]" value="1"%11$s aria-label="%12$s"></td>'
			. '<td style="white-space:nowrap"><button type="button" class="button-link onf-sponsor-up" aria-label="%13$s">↑</button> <button type="button" class="button-link onf-sponsor-down" aria-label="%14$s">↓</button> &nbsp;<button type="button" class="button-link button-link-delete onf-sponsor-remove">%15$s</button></td></tr>',
			(int) $i,
			(int) $s['image'],
			$thumb, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
			esc_html__( 'Logo…', 'onf-core' ),
			$s['image'] ? '' : ' hidden',
			esc_html__( 'Clear logo', 'onf-core' ),
			esc_attr( $s['name'] ),
			esc_attr__( 'Sponsor name', 'onf-core' ),
			esc_attr( $s['url'] ),
			esc_attr__( 'Sponsor website', 'onf-core' ),
			checked( ! empty( $s['dark'] ), true, false ),
			esc_attr__( 'White logo: show on a dark tile', 'onf-core' ),
			esc_attr__( 'Move up', 'onf-core' ),
			esc_attr__( 'Move down', 'onf-core' ),
			esc_html__( 'Remove', 'onf-core' )
		);
	}
	echo '</tbody></table>';
}

add_action(
	'save_post_onf_event',
	static function ( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['onf_sponsors_nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'onf_save_sponsors' ) ) {
			return;
		}
		$in   = isset( $_POST['onf_sponsors'] ) ? (array) wp_unslash( $_POST['onf_sponsors'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$save = array();
		foreach ( $in as $row ) {
			$image = absint( $row['image'] ?? 0 );
			$image = $image && wp_attachment_is_image( $image ) ? $image : 0;
			$name  = sanitize_text_field( $row['name'] ?? '' );
			if ( ! $image && '' === $name ) {
				continue;
			}
			$save[] = array(
				'image' => $image,
				'name'  => $name,
				'url'   => esc_url_raw( $row['url'] ?? '' ),
				'dark'  => empty( $row['dark'] ) ? 0 : 1,
			);
		}
		if ( $save ) {
			update_post_meta( $post_id, '_onf_sponsors', $save );
		} else {
			delete_post_meta( $post_id, '_onf_sponsors' );
		}
	}
);

/*
 * Moving the old pages' sponsor logos into the box.
 */

/**
 * The image blocks under a "… Sponsor …" heading (up to the next heading), anywhere in a block list.
 *
 * @return array [ sponsors => rows, blocks => block list with that heading and those images removed ]
 */
function onf_extract_sponsor_blocks( array $blocks ) {
	$found = array();
	$out   = array();
	$take  = false;
	foreach ( $blocks as $b ) {
		$name = (string) $b['blockName'];
		if ( 'core/heading' === $name ) {
			$text = trim( wp_strip_all_tags( $b['innerHTML'] ) );
			$take = (bool) preg_match( '/sponsor/i', $text ) && ! preg_match( '/opportunit|packages?|become|levels?/i', $text );
			if ( $take ) {
				continue; // The heading goes; the logos move to the header.
			}
		} elseif ( $take && 'core/image' === $name ) {
			$sponsor = onf_sponsor_from_image_block( $b );
			if ( $sponsor ) {
				$found[] = $sponsor;
				continue; // Moves to the header; other pictures stay in the page.
			}
		} elseif ( $take && '' !== $name ) {
			$take = false;
		}
		if ( ! empty( $b['innerBlocks'] ) ) {
			$inner             = onf_extract_sponsor_blocks( $b['innerBlocks'] );
			$found             = array_merge( $found, $inner['sponsors'] );
			$b                 = onf_rebuild_block_inner( $b, $inner['blocks'] );
		}
		$out[] = $b;
	}
	return array(
		'sponsors' => array_values( array_filter( $found ) ),
		'blocks'   => $out,
	);
}

/**
 * Put new inner blocks into a parsed block, keeping its own wrapper markup.
 */
function onf_rebuild_block_inner( array $b, array $inner ) {
	if ( count( $inner ) === count( $b['innerBlocks'] ) ) {
		return $b;
	}
	$pieces = array_values( array_filter( $b['innerContent'], 'is_string' ) );
	$open   = $pieces[0] ?? '';
	$close  = count( $pieces ) > 1 ? end( $pieces ) : '';
	$b['innerBlocks']  = $inner;
	$b['innerContent'] = array_merge( array( $open ), array_fill( 0, count( $inner ), null ), array( $close ) );
	return $b;
}

function onf_sponsor_from_image_block( array $b ) {
	return onf_sponsor_from_img_html( (string) $b['innerHTML'], (int) ( $b['attrs']['id'] ?? 0 ) );
}

/**
 * The past-sponsor entry for a logo file (its own file or a known older version), else null.
 */
function onf_known_sponsor( string $file ) {
	$base = static fn( $f ) => strtolower( preg_replace( '/(-scaled|-e\d+|-\d+x\d+)+$/', '', pathinfo( $f, PATHINFO_FILENAME ) ) );
	$mine = $base( $file );
	foreach ( function_exists( 'onf_past_sponsors' ) ? onf_past_sponsors() : array() as $s ) {
		$names = array_map( 'strtolower', array_merge( array( $base( $s[1] ) ), $s[4] ?? array() ) );
		if ( in_array( $mine, $names, true ) ) {
			return $s;
		}
	}
	return null;
}

/**
 * A sponsor from an <img> (and the <a> around it): known sponsors, or any logo linked to an outside website.
 * Other pictures (team graphics, flyers) are skipped.
 */
function onf_sponsor_from_img_html( string $html, int $id = 0 ) {
	preg_match( '/<img[^>]+src="([^"]+)"/i', $html, $src );
	preg_match( '/<a[^>]+href="([^"]+)"/i', $html, $href );
	preg_match( '/<img[^>]+alt="([^"]*)"/i', $html, $alt );
	if ( ! $id && ! empty( $src[1] ) ) {
		$id = attachment_url_to_postid( preg_replace( '/-\d+x\d+(?=\.\w+$)/', '', $src[1] ) );
	}
	if ( ! $id ) {
		return null;
	}
	$file  = (string) get_post_meta( $id, '_wp_attached_file', true );
	$known = onf_known_sponsor( $file );
	$link  = ! empty( $href[1] ) && ! preg_match( '#opennetfoundation\.org|/wp-content/uploads/#i', $href[1] ) ? esc_url_raw( $href[1] ) : '';
	if ( ! $known && '' === $link ) {
		return null;
	}
	if ( $known ) {
		$better = onf_attachment_by_file( $known[1] );
		$id     = $better ? $better : $id; // Use the sponsor's current logo.
	}
	return array(
		'image' => $id,
		'name'  => $known ? $known[0] : ( '' !== trim( $alt[1] ?? '' ) ? trim( $alt[1] ) : get_the_title( $id ) ),
		'url'   => $known && '' !== $known[2] ? $known[2] : $link,
		'dark'  => $known && ! empty( $known[3] ) ? 1 : 0,
	);
}

/**
 * Sponsors listed in old HTML (a retired page): logos after a "… Sponsor …" heading, up to the next heading.
 */
function onf_sponsors_from_html( string $html ) {
	$found = array();
	if ( ! preg_match_all( '#<h[1-6][^>]*>(.*?)</h[1-6]>#is', $html, $m, PREG_OFFSET_CAPTURE ) ) {
		return $found;
	}
	foreach ( $m[1] as $i => $heading ) {
		$text = trim( wp_strip_all_tags( $heading[0] ) );
		if ( ! preg_match( '/sponsor/i', $text ) || preg_match( '/opportunit|packages?|become|levels?/i', $text ) ) {
			continue;
		}
		$start = $m[0][ $i ][1] + strlen( $m[0][ $i ][0] );
		$end   = isset( $m[0][ $i + 1 ] ) ? $m[0][ $i + 1 ][1] : strlen( $html );
		preg_match_all( '#(?:<a[^>]*>\s*)?<img[^>]*>(?:\s*</a>)?#is', substr( $html, $start, $end - $start ), $imgs );
		foreach ( $imgs[0] as $img ) {
			$s = onf_sponsor_from_img_html( $img );
			if ( $s ) {
				$found[] = $s;
			}
		}
	}
	return $found;
}

/**
 * @return array event title => sponsor names
 */
function onf_fill_event_sponsors( bool $commit ) {
	$report = array();
	foreach ( get_posts( array( 'post_type' => 'onf_event', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) ) as $event ) {
		if ( get_post_meta( $event->ID, '_onf_sponsors', true ) ) {
			continue;
		}
		$r = onf_extract_sponsor_blocks( parse_blocks( $event->post_content ) );
		// Old pages whose address now goes to this event (e.g. the retired player lists) listed sponsors too.
		$old = array();
		foreach ( onf_redirect_rules() as $rule ) {
			if ( 0 === strcasecmp( $rule['target'], 'event:' . $event->post_title ) ) {
				$page = get_page_by_path( $rule['from'], OBJECT, array( 'page', 'post' ) );
				if ( $page ) {
					$old = array_merge( $old, onf_sponsors_from_html( (string) $page->post_content ) );
				}
			}
		}
		$all = array_merge( $r['sponsors'], $old );
		if ( ! $all ) {
			continue;
		}
		$unique = array();
		foreach ( $all as $s ) {
			$unique[ $s['image'] ] = $s;
		}
		$report[ $event->post_title ] = wp_list_pluck( $unique, 'name' );
		if ( $commit ) {
			update_post_meta( $event->ID, '_onf_sponsors', array_values( $unique ) );
		}
		if ( $commit && $r['sponsors'] ) {
			if ( '' === (string) get_post_meta( $event->ID, '_onf_before_sponsors', true ) ) {
				update_post_meta( $event->ID, '_onf_before_sponsors', wp_slash( $event->post_content ) ); // The page text before the move.
			}
			wp_update_post(
				array(
					'ID'           => $event->ID,
					'post_content' => wp_slash( serialize_blocks( $r['blocks'] ) ),
				)
			);
		}
	}
	return $report;
}

function onf_render_fill_sponsors_tool() {
	$report = null;
	$commit = false;
	if ( isset( $_POST['onf_fill_sponsors'] ) && check_admin_referer( 'onf_fill_sponsors' ) ) {
		$commit = 'run' === sanitize_key( wp_unslash( $_POST['onf_fill_sponsors'] ) );
		$report = onf_fill_event_sponsors( $commit );
	}
	echo '<hr><h2>' . esc_html__( 'Fill event sponsors from event pages', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'For each event whose Event sponsors box is empty: the logos under an “Event Sponsors” / “Sponsored by” heading in its page move into the box (shown as “Presented by” in the header), and that heading and those logos come out of the page text (the text from before is saved with the event, and events keep revisions).', 'onf-core' ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'onf_fill_sponsors' );
	echo '<button class="button" name="onf_fill_sponsors" value="dry">' . esc_html__( 'Dry run (changes nothing)', 'onf-core' ) . '</button> ';
	echo '<button class="button button-primary" name="onf_fill_sponsors" value="run">' . esc_html__( 'Fill sponsors', 'onf-core' ) . '</button></form>';
	if ( null !== $report ) {
		echo '<h3>' . esc_html( $commit ? __( 'Done', 'onf-core' ) : __( 'Dry run — nothing was changed', 'onf-core' ) ) . '</h3>';
		if ( ! $report ) {
			echo '<p>' . esc_html__( 'No events with sponsor logos to move.', 'onf-core' ) . '</p>';
		}
		echo '<ul>';
		foreach ( $report as $title => $names ) {
			echo '<li><strong>' . esc_html( $title ) . '</strong>: ' . esc_html( implode( ', ', $names ) ) . '</li>';
		}
		echo '</ul>';
	}
}
