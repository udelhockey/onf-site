<?php
/**
 * Tools → Convert from Elementor (Phase 4, Bob 2026-12-01).
 *
 * Every page/post Elementor still draws, with three ways out:
 * - Move into event: the page's content (as blocks) is added to an event's page, the old page becomes a
 *   draft and its address goes to the event (Gifts → Settings → Old addresses).
 * - Convert in place: the page becomes blocks at the same address; Elementor stops drawing it.
 * - Retire: for pages whose address already goes elsewhere (old player lists, old Donate pages): draft.
 * Conversion uses WordPress's own HTML → blocks converter (the editor's "Convert to blocks") in the browser,
 * on the plain copy of each page Elementor keeps. Everything can be undone; Elementor's data is never deleted.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_management_page( __( 'Convert from Elementor', 'onf-core' ), __( 'Convert from Elementor', 'onf-core' ), 'manage_options', 'onf-elementor', 'onf_render_elementor_page' );
	}
);

add_action(
	'admin_enqueue_scripts',
	static function ( $hook ) {
		if ( 'tools_page_onf-elementor' !== $hook ) {
			return;
		}
		wp_enqueue_script( 'onf-elementor-convert', ONF_CORE_URL . 'assets/elementor-convert.js', array( 'wp-blocks', 'wp-block-library', 'wp-format-library', 'wp-dom-ready' ), ONF_CORE_VERSION, true );
		wp_localize_script(
			'onf-elementor-convert',
			'onfElementor',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'onf_elementor' ),
			)
		);
	}
);

/**
 * Pages/posts still drawn by Elementor, plus ones this tool changed (for Undo).
 *
 * @return WP_Post[]
 */
function onf_elementor_items() {
	$q = new WP_Query(
		array(
			'post_type'      => array( 'page', 'post', 'e-landing-page' ),
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin tool.
				'relation' => 'OR',
				array(
					'key'   => '_elementor_edit_mode',
					'value' => 'builder',
				),
				array(
					'key'     => '_onf_converted',
					'compare' => 'EXISTS',
				),
			),
		)
	);
	return array_values(
		array_filter(
			$q->posts,
			static fn( $p ) => 'publish' === $p->post_status || get_post_meta( $p->ID, '_onf_converted', true )
		)
	);
}

/**
 * The page's path as the redirect list writes it.
 */
function onf_elementor_path( WP_Post $p ) {
	return onf_redirect_path( (string) get_permalink( $p ) );
}

/**
 * Where an old address already goes, per Gifts → Settings → Old addresses ('' = nowhere).
 */
function onf_elementor_redirect_target( WP_Post $p ) {
	$path = onf_elementor_path( $p );
	foreach ( onf_redirect_rules() as $rule ) {
		if ( $rule['from'] === $path ) {
			return $rule['target'];
		}
	}
	return '';
}

/**
 * Best-guess event for an old event page: same year (in the title, else the parent's, else when it was
 * written) and the most shared words. 0 = no good guess.
 */
function onf_elementor_guess_event( WP_Post $p, array $events ) {
	$text = $p->post_title . ' ' . ( $p->post_parent ? get_the_title( $p->post_parent ) : '' ) . ' ' . $p->post_name;
	$year = preg_match( '/\b(20\d{2}|19\d{2})\b/', $text, $m ) ? (int) $m[1] : (int) get_the_date( 'Y', $p );
	$norm = static fn( $t ) => array_diff( preg_split( '/[^a-z0-9]+/', strtolower( str_replace( array( 'Duhadaway', 'faceoff' ), array( 'duhadaway', 'face off' ), $t ) ) ), array( '', 'the', 'for', 'of', 'and', 'players', 'player', 'roster', 'rosters', 'donate', 'page', 'cup' ) );
	$words = $norm( $text );
	$best  = 0;
	$score = 0;
	foreach ( $events as $event ) {
		if ( onf_event_year( $event->ID ) !== $year || get_post_meta( $event->ID, '_onf_photo_page', true ) ) {
			continue;
		}
		$s = count( array_intersect( $words, $norm( $event->post_title ) ) );
		if ( $s > $score ) {
			$score = $s;
			$best  = $event->ID;
		}
	}
	return $best;
}

/**
 * Suggested action: retire (already redirected), event (an old event page), or inplace.
 */
function onf_elementor_suggest( WP_Post $p, int $guess ) {
	if ( (int) get_option( 'page_on_front' ) === $p->ID ) {
		return 'front';
	}
	if ( '' !== onf_elementor_redirect_target( $p ) ) {
		return 'retire';
	}
	return ( 'page' === $p->post_type && $guess ) ? 'event' : 'inplace';
}

function onf_render_elementor_page() {
	$events = get_posts(
		array(
			'post_type'      => 'onf_event',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
		)
	);
	usort( $events, static fn( $a, $b ) => onf_event_year( $b->ID ) <=> onf_event_year( $a->ID ) ?: strcmp( $a->post_title, $b->post_title ) );
	$items = onf_elementor_items();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Convert from Elementor', 'onf-core' ); ?></h1>
		<p><?php esc_html_e( 'Every page and post Elementor still draws. Pick what happens to each; the suggestion is pre-selected. Converting uses the plain copy of the page Elementor keeps, turned into normal blocks — check the result and tidy it in the editor. Undo puts anything back; Elementor’s own data is never deleted.', 'onf-core' ); ?></p>
		<ul style="list-style:disc;margin-left:20px">
			<li><?php esc_html_e( 'Move into event: the content is added to the event’s page (below its totals and top fundraisers), the old page becomes a draft and its address goes to the event.', 'onf-core' ); ?></li>
			<li><?php esc_html_e( 'Convert in place: same address, now blocks.', 'onf-core' ); ?></li>
			<li><?php esc_html_e( 'Retire: the old address already goes somewhere else (Gifts → Settings → Old addresses); the page becomes a draft.', 'onf-core' ); ?></li>
		</ul>
		<p><button type="button" class="button button-primary" id="onf-el-run-selected"><?php esc_html_e( 'Run selected', 'onf-core' ); ?></button> <span class="description"><?php esc_html_e( 'Tick rows, check each row’s choice, then run them all in one go.', 'onf-core' ); ?></span></p>
		<p id="onf-el-status" role="status"></p>
		<table class="widefat striped" style="max-width:1200px">
			<thead><tr><td class="check-column"><input type="checkbox" id="onf-el-all" aria-label="<?php esc_attr_e( 'Select all', 'onf-core' ); ?>"></td><th><?php esc_html_e( 'Page', 'onf-core' ); ?></th><th><?php esc_html_e( 'Now', 'onf-core' ); ?></th><th><?php esc_html_e( 'Do', 'onf-core' ); ?></th></tr></thead>
			<tbody>
			<?php foreach ( $items as $p ) : ?>
				<?php
				$done    = get_post_meta( $p->ID, '_onf_converted', true );
				$guess   = onf_elementor_guess_event( $p, $events );
				$suggest = onf_elementor_suggest( $p, $guess );
				$target  = onf_elementor_redirect_target( $p );
				$title   = ( $p->post_parent ? get_the_title( $p->post_parent ) . ' › ' : '' ) . $p->post_title;
				?>
				<tr data-id="<?php echo (int) $p->ID; ?>">
					<th class="check-column" scope="row"><?php if ( ! $done && 'front' !== $suggest ) : ?><input type="checkbox" class="onf-el-pick" aria-label="<?php echo esc_attr( $title ); ?>"><?php endif; ?></th>
					<td><strong><a href="<?php echo esc_url( get_permalink( $p ) ); ?>"><?php echo esc_html( $title ); ?></a></strong><br><code>/<?php echo esc_html( onf_elementor_path( $p ) ); ?>/</code> · <?php echo esc_html( get_post_type_object( $p->post_type )->labels->singular_name ); ?></td>
					<td class="onf-el-now">
						<?php
						if ( $done ) {
							$labels = array(
								'event'   => __( 'Moved into %s', 'onf-core' ),
								'inplace' => __( 'Converted to blocks', 'onf-core' ),
								'retire'  => __( 'Retired (draft)', 'onf-core' ),
							);
							$to = (int) get_post_meta( $p->ID, '_onf_moved_to', true );
							echo esc_html( sprintf( $labels[ $done ] ?? $done, $to ? get_the_title( $to ) : '' ) );
						} elseif ( 'front' === $suggest ) {
							esc_html_e( 'Old home page — the theme’s front page has replaced it.', 'onf-core' );
						} elseif ( $target ) {
							/* translators: %s: redirect target */
							echo esc_html( sprintf( __( 'Address already goes to %s', 'onf-core' ), $target ) );
						} else {
							esc_html_e( 'Elementor', 'onf-core' );
						}
						?>
					</td>
					<td>
						<?php if ( $done ) : ?>
							<button type="button" class="button onf-el-undo"><?php esc_html_e( 'Undo', 'onf-core' ); ?></button>
							<?php if ( 'retire' !== $done ) : ?>
								<a class="button-link" href="<?php echo esc_url( get_edit_post_link( 'event' === $done ? (int) get_post_meta( $p->ID, '_onf_moved_to', true ) : $p->ID ) ); ?>"><?php esc_html_e( 'Edit result', 'onf-core' ); ?></a>
							<?php endif; ?>
						<?php elseif ( 'front' === $suggest ) : ?>
							<span class="description"><?php esc_html_e( 'Nothing to do.', 'onf-core' ); ?></span>
						<?php else : ?>
							<select class="onf-el-mode">
								<option value="event" <?php selected( $suggest, 'event' ); ?>><?php esc_html_e( 'Move into event', 'onf-core' ); ?></option>
								<option value="inplace" <?php selected( $suggest, 'inplace' ); ?>><?php esc_html_e( 'Convert in place', 'onf-core' ); ?></option>
								<option value="retire" <?php selected( $suggest, 'retire' ); ?>><?php esc_html_e( 'Retire', 'onf-core' ); ?></option>
							</select>
							<select class="onf-el-event" style="max-width:260px">
								<option value="0"><?php esc_html_e( '— event —', 'onf-core' ); ?></option>
								<?php foreach ( $events as $event ) : ?>
									<option value="<?php echo (int) $event->ID; ?>" <?php selected( $guess, $event->ID ); ?>><?php echo esc_html( $event->post_title . ( 'publish' !== $event->post_status ? ' (draft)' : '' ) ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="button" class="button button-primary onf-el-go"><?php esc_html_e( 'Go', 'onf-core' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}

/**
 * The page's plain HTML (Elementor's saved copy), lightly cleaned for conversion.
 */
function onf_elementor_source( int $post_id, bool $for_event ) {
	$html = (string) get_post_field( 'post_content', $post_id );
	$html = preg_replace( '/<!--.*?-->/s', '', $html );
	$html = preg_replace( '/\b(Days|Hours|Minutes|Seconds)\b\s*(?=(Days|Hours|Minutes|Seconds|<|$))/', '', $html ); // Countdown labels.
	$html = preg_replace( '/>\s*Previous\s*<\/?[a-z]*[^>]*>?\s*Next\s*</i', '><', $html ); // Carousel arrows.
	// Elementor wraps a linked image as <a><figure><img></figure></a>; the converter wants <figure><a><img></a></figure>.
	$html = preg_replace( '#<a\s+([^>]*href="[^"]*"[^>]*)>\s*<figure[^>]*>\s*(<img[^>]*>)\s*(?:<figcaption>.*?</figcaption>\s*)?</figure>\s*</a>#is', '<figure><a $1>$2</a></figure>', $html );
	$html = preg_replace( '#(?<!<figure>)<a\s+([^>]*href="[^"]*"[^>]*)>\s*(<img[^>]*>)\s*</a>#is', '<figure><a $1>$2</a></figure>', $html );
	$html = preg_replace( '#<a\b[^>]*>\s*</a>#is', '', $html ); // Empty links left by icons/carousels.
	if ( $for_event ) {
		$html = preg_replace( '/<h1\b[^>]*>.*?<\/h1>/is', '', $html ); // The event page shows its own title.
		$html = preg_replace( '/\[(give_|ninja_form)[^\]]*\]/i', '', $html ); // The event page has its own totals and Register button.
	}
	return trim( $html );
}

add_action(
	'wp_ajax_onf_el_source',
	static function () {
		check_ajax_referer( 'onf_elementor', 'nonce' );
		$id = absint( $_POST['id'] ?? 0 );
		if ( ! $id || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Not allowed.', 'onf-core' ) );
		}
		wp_send_json_success( array( 'html' => onf_elementor_source( $id, 'event' === sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) ) ) ) );
	}
);

add_action(
	'wp_ajax_onf_el_save',
	static function () {
		check_ajax_referer( 'onf_elementor', 'nonce' );
		$id   = absint( $_POST['id'] ?? 0 );
		$mode = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || ! current_user_can( 'manage_options' ) || get_post_meta( $id, '_onf_converted', true ) ) {
			wp_send_json_error( __( 'Not allowed, or already done.', 'onf-core' ) );
		}
		$content = wp_kses_post( wp_unslash( $_POST['content'] ?? '' ) );
		$path    = onf_elementor_path( $post );

		if ( 'retire' === $mode ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
		} elseif ( 'inplace' === $mode ) {
			if ( '' === trim( $content ) ) {
				wp_send_json_error( __( 'Nothing to convert.', 'onf-core' ) );
			}
			onf_replace_page_content( $id, $content, 'page' === $post->post_type ? '' : (string) get_post_meta( $id, '_wp_page_template', true ) );
		} elseif ( 'event' === $mode ) {
			$event = absint( $_POST['event'] ?? 0 );
			if ( 'onf_event' !== get_post_type( $event ) ) {
				wp_send_json_error( __( 'Pick an event.', 'onf-core' ) );
			}
			$heading = $post->post_parent ? '<!-- wp:heading -->' . "\n" . '<h2 class="wp-block-heading">' . esc_html( $post->post_title ) . '</h2>' . "\n" . '<!-- /wp:heading -->' . "\n\n" : '';
			$name    = wp_json_encode( array( 'name' => 'From the old page: ' . $post->post_title ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$chunk   = "\n\n" . '<!-- wp:group {"metadata":' . $name . ',"className":"onf-from-old-page","layout":{"type":"constrained"}} -->' . "\n" . '<div class="wp-block-group onf-from-old-page">' . $heading . $content . '</div>' . "\n" . '<!-- /wp:group -->';
			wp_update_post(
				array(
					'ID'           => $event,
					'post_content' => wp_slash( (string) get_post_field( 'post_content', $event ) . $chunk ),
				)
			);
			update_post_meta( $id, '_onf_moved_to', $event );
			update_post_meta( $id, '_onf_moved_chunk', wp_slash( $chunk ) );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'draft',
				)
			);
			if ( '' === onf_elementor_redirect_target( $post ) ) {
				onf_add_redirect( '/' . $path . '/', 'event:' . get_the_title( $event ) );
				update_post_meta( $id, '_onf_added_redirect', $path );
			}
		} else {
			wp_send_json_error( __( 'Unknown action.', 'onf-core' ) );
		}
		update_post_meta( $id, '_onf_converted', $mode );
		update_post_meta( $id, '_onf_was_status', $post->post_status );
		wp_send_json_success();
	}
);

add_action(
	'wp_ajax_onf_el_undo',
	static function () {
		check_ajax_referer( 'onf_elementor', 'nonce' );
		$id   = absint( $_POST['id'] ?? 0 );
		$mode = $id ? (string) get_post_meta( $id, '_onf_converted', true ) : '';
		if ( '' === $mode || ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Nothing to undo.', 'onf-core' ) );
		}
		if ( 'inplace' === $mode ) {
			onf_restore_page_content( $id );
		}
		if ( 'event' === $mode ) {
			$event = (int) get_post_meta( $id, '_onf_moved_to', true );
			$chunk = (string) get_post_meta( $id, '_onf_moved_chunk', true );
			$now   = (string) get_post_field( 'post_content', $event );
			if ( $event && '' !== $chunk && false !== strpos( $now, $chunk ) ) {
				wp_update_post(
					array(
						'ID'           => $event,
						'post_content' => wp_slash( str_replace( $chunk, '', $now ) ),
					)
				);
			}
			$added = (string) get_post_meta( $id, '_onf_added_redirect', true );
			if ( '' !== $added ) {
				onf_remove_redirect( $added );
			}
			delete_post_meta( $id, '_onf_moved_to' );
			delete_post_meta( $id, '_onf_moved_chunk' );
			delete_post_meta( $id, '_onf_added_redirect' );
		}
		if ( 'inplace' !== $mode ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => (string) get_post_meta( $id, '_onf_was_status', true ) ?: 'publish',
				)
			);
		}
		delete_post_meta( $id, '_onf_converted' );
		delete_post_meta( $id, '_onf_was_status' );
		wp_send_json_success();
	}
);

/**
 * Remove an old address from Gifts → Settings → Old addresses.
 */
function onf_remove_redirect( string $path ) {
	$saved = get_option( 'onf_settings', array() );
	$saved = is_array( $saved ) ? $saved : array();
	$keep  = array();
	foreach ( preg_split( '/\R/', (string) ( $saved['redirects'] ?? '' ) ) as $line ) {
		$parts = preg_split( '/\s+/', trim( $line ), 2 );
		if ( '' !== trim( $line ) && '#' !== trim( $line )[0] && onf_redirect_path( $parts[0] ) === onf_redirect_path( $path ) ) {
			continue;
		}
		$keep[] = $line;
	}
	$saved['redirects'] = trim( implode( "\n", $keep ) );
	update_option( 'onf_settings', $saved );
}
