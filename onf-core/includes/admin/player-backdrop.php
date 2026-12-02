<?php
/**
 * Player page header background (Bob, 2026-12-02): a dim event picture behind the player's header.
 * Order: the event's own "Player page background" → its series' background → the event's featured image.
 * Pick them here: Events → Series → a series, and the event edit screen (side box).
 */

defined( 'ABSPATH' ) || exit;

/**
 * Logo picker markup (hidden id + thumbnail + pick/clear), handled by assets/admin-rewards.js.
 */
function onf_media_picker( string $name, int $image ) {
	$thumb = $image ? wp_get_attachment_image( $image, 'medium', false, array( 'style' => 'display:block;max-width:100%;height:auto;margin-bottom:6px' ) ) : '';
	printf(
		'<div class="onf-media-field onf-reward-image"><input type="hidden" name="%1$s" value="%2$d"><span class="onf-reward-thumb">%3$s</span><button type="button" class="button onf-reward-pick">%4$s</button> <button type="button" class="button-link onf-reward-clear"%5$s>%6$s</button></div>',
		esc_attr( $name ),
		(int) $image,
		$thumb, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
		esc_html__( 'Choose picture…', 'onf-core' ),
		$image ? '' : ' hidden',
		esc_html__( 'Remove', 'onf-core' )
	);
}

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		$screen = get_current_screen();
		if ( $screen && in_array( $hook, array( 'term.php', 'edit-tags.php' ), true ) && 'onf_series' === $screen->taxonomy ) {
			wp_enqueue_media();
			wp_enqueue_script( 'onf-admin-rewards', ONF_CORE_URL . 'assets/admin-rewards.js', array( 'jquery' ), ONF_CORE_VERSION, true );
		}
	}
);

// Series: Events → Series → a series.
add_action(
	'onf_series_edit_form_fields',
	static function ( $term ) {
		wp_nonce_field( 'onf_series_bg', 'onf_series_bg_nonce' );
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Player page background', 'onf-core' ) . '</th><td>';
		onf_media_picker( 'onf_player_bg', (int) get_term_meta( $term->term_id, 'onf_player_bg', true ) );
		echo '<p class="description">' . esc_html__( 'A wide photo from this series (rink, team, crowd). Shown dimmed behind the header of every player page in its events. An event can use its own picture instead (side box on the event); with neither, the event’s featured image is used.', 'onf-core' ) . '</p></td></tr>';
	}
);

add_action(
	'edited_onf_series',
	static function ( $term_id ) {
		$nonce = sanitize_text_field( wp_unslash( $_POST['onf_series_bg_nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'onf_series_bg' ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		$image = absint( $_POST['onf_player_bg'] ?? 0 );
		if ( $image && wp_attachment_is_image( $image ) ) {
			update_term_meta( $term_id, 'onf_player_bg', $image );
		} else {
			delete_term_meta( $term_id, 'onf_player_bg' );
		}
	}
);

// Event: side box.
add_action(
	'add_meta_boxes_onf_event',
	static function () {
		add_meta_box( 'onf_player_bg', __( 'Player page background', 'onf-core' ), 'onf_render_player_bg_box', 'onf_event', 'side', 'low' );
	}
);

function onf_render_player_bg_box( WP_Post $post ) {
	wp_nonce_field( 'onf_event_bg', 'onf_event_bg_nonce' );
	onf_media_picker( 'onf_player_bg', (int) get_post_meta( $post->ID, '_onf_player_bg', true ) );
	echo '<p class="description">' . esc_html__( 'Optional. Shown dimmed behind this event’s player page headers. Blank: the series’ picture, else this event’s featured image.', 'onf-core' ) . '</p>';
}

add_action(
	'save_post_onf_event',
	static function ( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['onf_event_bg_nonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'onf_event_bg' ) ) {
			return;
		}
		$image = absint( $_POST['onf_player_bg'] ?? 0 );
		if ( $image && wp_attachment_is_image( $image ) ) {
			update_post_meta( $post_id, '_onf_player_bg', $image );
		} else {
			delete_post_meta( $post_id, '_onf_player_bg' );
		}
	}
);
