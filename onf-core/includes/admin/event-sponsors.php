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
	echo '<p class="description">' . esc_html__( 'Shown as “Presented by” logos at the top of the event page. Logo from the Media Library; the website opens in a new tab. Tick “Dark” for a white logo.', 'onf-core' ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Logo', 'onf-core' ) . '</th><th>' . esc_html__( 'Name', 'onf-core' ) . '</th><th>' . esc_html__( 'Website', 'onf-core' ) . '</th><th>' . esc_html__( 'Dark', 'onf-core' ) . '</th></tr></thead><tbody>';
	for ( $i = 0; $i < ONF_SPONSOR_ROWS; $i++ ) {
		$s     = $sponsors[ $i ] ?? array( 'image' => 0, 'name' => '', 'url' => '', 'dark' => 0 );
		$thumb = $s['image'] ? wp_get_attachment_image( $s['image'], array( 80, 40 ), false, array( 'style' => 'max-height:40px;width:auto' ) ) : '';
		printf(
			'<tr><td class="onf-reward-image"><input type="hidden" name="onf_sponsors[%1$d][image]" value="%2$d"><span class="onf-reward-thumb">%3$s</span> <button type="button" class="button onf-reward-pick">%4$s</button> <button type="button" class="button-link onf-reward-clear"%5$s>%6$s</button></td>'
			. '<td><input type="text" name="onf_sponsors[%1$d][name]" value="%7$s" class="regular-text" aria-label="%8$s"></td>'
			. '<td><input type="url" name="onf_sponsors[%1$d][url]" value="%9$s" class="regular-text" placeholder="https://" aria-label="%10$s"></td>'
			. '<td><input type="checkbox" name="onf_sponsors[%1$d][dark]" value="1"%11$s aria-label="%12$s"></td></tr>',
			(int) $i,
			(int) $s['image'],
			$thumb, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
			esc_html__( 'Logo…', 'onf-core' ),
			$s['image'] ? '' : ' hidden',
			esc_html__( 'Remove', 'onf-core' ),
			esc_attr( $s['name'] ),
			esc_attr__( 'Sponsor name', 'onf-core' ),
			esc_attr( $s['url'] ),
			esc_attr__( 'Sponsor website', 'onf-core' ),
			checked( ! empty( $s['dark'] ), true, false ),
			esc_attr__( 'White logo: show on a dark tile', 'onf-core' )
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
			$found[] = onf_sponsor_from_image_block( $b );
			continue;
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
	$id = (int) ( $b['attrs']['id'] ?? 0 );
	preg_match( '/<img[^>]+src="([^"]+)"/i', $b['innerHTML'], $src );
	preg_match( '/<a[^>]+href="([^"]+)"/i', $b['innerHTML'], $href );
	preg_match( '/<img[^>]+alt="([^"]*)"/i', $b['innerHTML'], $alt );
	if ( ! $id && ! empty( $src[1] ) ) {
		$id = attachment_url_to_postid( preg_replace( '/-\d+x\d+(?=\.\w+$)/', '', $src[1] ) );
	}
	if ( ! $id ) {
		return null;
	}
	$file = (string) get_post_meta( $id, '_wp_attached_file', true );
	$name = trim( $alt[1] ?? '' );
	$dark = 0;
	foreach ( function_exists( 'onf_past_sponsors' ) ? onf_past_sponsors() : array() as $s ) {
		if ( basename( $s[1] ) === basename( $file ) || preg_replace( '/-scaled|-\d+x\d+/', '', pathinfo( $s[1], PATHINFO_FILENAME ) ) === preg_replace( '/-scaled|-\d+x\d+/', '', pathinfo( $file, PATHINFO_FILENAME ) ) ) {
			$name = '' !== $name ? $name : $s[0];
			$dark = ! empty( $s[3] ) ? 1 : 0;
			$url  = $s[2];
		}
	}
	return array(
		'image' => $id,
		'name'  => '' !== $name ? $name : get_the_title( $id ),
		'url'   => ! empty( $href[1] ) && false === strpos( $href[1], '/wp-content/uploads/' ) ? esc_url_raw( $href[1] ) : ( $url ?? '' ),
		'dark'  => $dark,
	);
}

/**
 * @return array event title => sponsor names
 */
function onf_fill_event_sponsors( bool $commit ) {
	$report = array();
	foreach ( get_posts( array( 'post_type' => 'onf_event', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1 ) ) as $event ) {
		if ( get_post_meta( $event->ID, '_onf_sponsors', true ) || false === stripos( $event->post_content, 'sponsor' ) ) {
			continue;
		}
		$r = onf_extract_sponsor_blocks( parse_blocks( $event->post_content ) );
		if ( ! $r['sponsors'] ) {
			continue;
		}
		$unique = array();
		foreach ( $r['sponsors'] as $s ) {
			$unique[ $s['image'] ] = $s;
		}
		$report[ $event->post_title ] = wp_list_pluck( $unique, 'name' );
		if ( $commit ) {
			update_post_meta( $event->ID, '_onf_sponsors', array_values( $unique ) );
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
	echo '<p>' . esc_html__( 'For each event whose Event sponsors box is empty: the logos under an “Event Sponsors” / “Sponsored by” heading in its page move into the box (shown as “Presented by” in the header), and that heading and those logos come out of the page text. Each change is kept as a revision of the event.', 'onf-core' ) . '</p>';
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
