<?php
/**
 * Events and funds admin: status/roster/raised columns and a roster box on the event edit screen.
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'manage_onf_event_posts_columns',
	static function ( $columns ) {
		$date = $columns['date'] ?? null;
		unset( $columns['date'] );
		$columns['onf_status']  = __( 'Status', 'onf-core' );
		$columns['onf_players'] = __( 'Players', 'onf-core' );
		$columns['onf_raised']  = __( 'Raised', 'onf-core' );
		if ( $date ) {
			$columns['date'] = $date;
		}
		return $columns;
	}
);

add_action(
	'manage_onf_event_posts_custom_column',
	static function ( $column, $post_id ) {
		if ( 'onf_status' === $column ) {
			$status = get_post_meta( $post_id, 'status', true );
			echo esc_html( onf_event_statuses()[ $status ] ?? '—' );
		} elseif ( 'onf_players' === $column ) {
			echo (int) count( onf_get_event_entries( $post_id ) );
		} elseif ( 'onf_raised' === $column ) {
			echo esc_html( onf_money( onf_event_total( $post_id ) ) );
		}
	},
	10,
	2
);

add_filter(
	'manage_onf_fund_posts_columns',
	static function ( $columns ) {
		$columns['onf_raised'] = __( 'Raised', 'onf-core' );
		return $columns;
	}
);

add_action(
	'manage_onf_fund_posts_custom_column',
	static function ( $column, $post_id ) {
		if ( 'onf_raised' === $column ) {
			echo esc_html( onf_money( onf_fund_total( $post_id ) ) );
		}
	},
	10,
	2
);

add_action(
	'add_meta_boxes_onf_event',
	static function () {
		add_meta_box( 'onf_event_roster', __( 'Roster & totals', 'onf-core' ), 'onf_render_event_roster_box', 'onf_event', 'normal' );
		add_meta_box( 'onf_event_player_show', __( 'Show on player pages', 'onf-core' ), 'onf_render_event_player_show_box', 'onf_event', 'side' );
		add_meta_box( 'onf_event_merge', __( 'Merge events', 'onf-core' ), 'onf_render_event_merge_box', 'onf_event', 'side', 'low' );
	}
);

function onf_render_event_roster_box( WP_Post $post ) {
	$entries = onf_get_event_entries( $post->ID );
	$goal    = get_post_meta( $post->ID, 'goal', true );
	$total   = onf_event_total( $post->ID );

	printf(
		'<p><strong>%s</strong> %s%s</p>',
		esc_html__( 'Event total:', 'onf-core' ),
		esc_html( onf_money( $total ) ),
		$goal ? esc_html( ' / ' . onf_money( $goal ) ) : ''
	);

	if ( ! $entries ) {
		printf(
			'<p>%s <a href="%s">%s</a></p>',
			esc_html__( 'No players yet. Add them from the', 'onf-core' ),
			esc_url( admin_url( 'edit.php?post_type=player' ) ),
			esc_html__( 'Players list (bulk action "Add to").', 'onf-core' )
		);
		return;
	}

	$rows = array();
	foreach ( $entries as $entry ) {
		$rows[] = array(
			'entry'  => $entry,
			'raised' => onf_player_total( (int) $entry->player_id, $post->ID ),
		);
	}
	usort( $rows, static fn( $a, $b ) => $b['raised'] <=> $a['raised'] );

	printf(
		'<p><a class="button" href="%s">%s</a> <span class="description">%s</span></p>',
		esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=onf_roster_csv&event=' . $post->ID ), 'onf_roster_csv_' . $post->ID ) ),
		esc_html__( 'Download roster (CSV)', 'onf-core' ),
		esc_html__( 'Name, email, phone, position, number, team, jersey size, sponsor, goal, raised.', 'onf-core' )
	);
	wp_nonce_field( 'onf_save_roster_' . $post->ID, 'onf_roster_nonce' );
	echo '<p class="onf-bulk-team"><input type="text" id="onf-bulk-team" list="onf-teams" placeholder="' . esc_attr__( 'Team name', 'onf-core' ) . '" size="16"> <button type="button" class="button" id="onf-bulk-team-set">' . esc_html__( 'Set team for selected', 'onf-core' ) . '</button> <span class="description">' . esc_html__( 'Tick players, type a team, set it, then Update.', 'onf-core' ) . '</span></p>';
	echo '<table class="widefat striped"><thead><tr>';
	echo '<th><input type="checkbox" id="onf-pick-all" aria-label="' . esc_attr__( 'Select all', 'onf-core' ) . '"></th><th>' . esc_html__( 'Place', 'onf-core' ) . '</th><th>' . esc_html__( 'Player', 'onf-core' ) . '</th><th>#</th><th>' . esc_html__( 'Team', 'onf-core' ) . '</th><th>' . esc_html__( 'Jersey size', 'onf-core' ) . '</th><th>' . esc_html__( 'Goal', 'onf-core' ) . '</th><th>' . esc_html__( 'Raised', 'onf-core' ) . '</th>';
	echo '</tr></thead><tbody>';
	foreach ( $rows as $i => $row ) {
		$entry = $row['entry'];
		printf(
			'<tr><td><input type="checkbox" class="onf-pick" aria-label="' . esc_attr__( 'Select', 'onf-core' ) . '"></td><td>%d</td><td><a href="%s">%s</a></td><td><input type="text" name="onf_number[%d]" value="%s" placeholder="%s" size="3" maxlength="5" aria-label="%s"></td><td><input type="text" class="onf-team-input" name="onf_team[%d]" value="%s" size="18" style="min-width:12em" maxlength="60" list="onf-teams" aria-label="%s"></td><td><input type="text" name="onf_jersey_size[%d]" value="%s" size="6" maxlength="20" aria-label="%s"></td><td>%s</td><td>%s</td></tr>',
			(int) $i + 1,
			esc_url( get_edit_post_link( $entry->player_id ) ),
			esc_html( $entry->player_name ),
			(int) $entry->player_id,
			esc_attr( $entry->number ?? '' ),
			esc_attr( ltrim( (string) get_post_meta( $entry->player_id, 'jersey', true ), '#' ) ),
			/* translators: %s: player name */
			esc_attr( sprintf( __( 'Jersey number for %s at this event', 'onf-core' ), $entry->player_name ) ),
			(int) $entry->player_id,
			esc_attr( $entry->team ?? '' ),
			/* translators: %s: player name */
			esc_attr( sprintf( __( 'Team for %s', 'onf-core' ), $entry->player_name ) ),
			(int) $entry->player_id,
			esc_attr( $entry->jersey_size ?? '' ),
			/* translators: %s: player name */
			esc_attr( sprintf( __( 'Jersey size for %s', 'onf-core' ), $entry->player_name ) ),
			null === $entry->goal ? '—' : esc_html( onf_money( $entry->goal ) ),
			esc_html( onf_money( $row['raised'] ) )
		);
	}
	echo '</tbody></table>';
	$teams = array_unique( array_filter( array_map( static fn( $r ) => (string) ( $r['entry']->team ?? '' ), $rows ) ) );
	echo '<datalist id="onf-teams">';
	foreach ( array_unique( array_merge( $teams, array( 'Team USA', 'Team Canada' ) ) ) as $t ) {
		echo '<option value="' . esc_attr( $t ) . '">';
	}
	echo '</datalist>';
	?>
	<script>
	( function () {
		var all = document.getElementById( 'onf-pick-all' ), set = document.getElementById( 'onf-bulk-team-set' );
		if ( all ) {
			all.addEventListener( 'change', function () {
				document.querySelectorAll( '.onf-pick' ).forEach( function ( c ) { c.checked = all.checked; } );
			} );
		}
		if ( set ) {
			set.addEventListener( 'click', function () {
				var team = document.getElementById( 'onf-bulk-team' ).value;
				document.querySelectorAll( '.onf-pick:checked' ).forEach( function ( c ) {
					c.closest( 'tr' ).querySelector( '.onf-team-input' ).value = team;
					c.checked = false;
				} );
				if ( all ) { all.checked = false; }
			} );
		}
	}() );
	</script>
	<?php
	echo '<p class="description">' . esc_html__( '#: the jersey number at this event (empty = the number on the player’s page, shown greyed). Team: optional; when players have teams, the event page’s roster shows one table per team (Team USA / Team Canada …). Click Update to save.', 'onf-core' ) . '</p>';
}

/**
 * Which profile items this event's player pages show (e.g. last team and stats for junior events only).
 */
function onf_render_event_player_show_box( WP_Post $post ) {
	wp_nonce_field( 'onf_save_player_show_' . $post->ID, 'onf_player_show_nonce' );
	$choice  = onf_event_player_items( $post->ID );
	$current = null === $choice['items'] ? onf_player_items_sitewide() : $choice['items'];
	if ( $choice['from'] === $post->ID ) {
		echo '<p class="description">' . esc_html__( 'This event has its own choices.', 'onf-core' ) . '</p>';
	} elseif ( $choice['from'] ) {
		/* translators: %s: event name */
		echo '<p class="description">' . esc_html( sprintf( __( 'Using the %s’s choices. Change a box and update to give this event its own.', 'onf-core' ), get_the_title( $choice['from'] ) ) ) . '</p>';
	} else {
		echo '<p class="description">' . esc_html__( 'Using the site-wide defaults (Gifts → Settings → Player pages). Change a box and update to give this event its own.', 'onf-core' ) . '</p>';
	}
	foreach ( onf_player_display_items() as $item => $label ) {
		printf(
			'<label style="display:block;margin:2px 0"><input type="checkbox" name="onf_player_show[]" value="%s" %s> %s</label>',
			esc_attr( $item ),
			checked( in_array( $item, $current, true ), true, false ),
			esc_html( $label )
		);
	}
	if ( $choice['from'] === $post->ID ) {
		echo '<label style="display:block;margin:8px 0 2px"><input type="checkbox" name="onf_player_show_reset" value="1"> ' . esc_html__( 'Go back to the defaults', 'onf-core' ) . '</label>';
	}
	echo '<p class="description">' . esc_html__( 'Collected either way; this only decides what shows on player pages for this event. Next year’s event in the same series starts with these choices.', 'onf-core' ) . '</p>';
}

add_action(
	'save_post_onf_event',
	static function ( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below.
		$show_nonce = sanitize_text_field( wp_unslash( $_POST['onf_player_show_nonce'] ?? '' ) );
		if ( wp_verify_nonce( $show_nonce, 'onf_save_player_show_' . $post_id ) ) {
			$all    = array_keys( onf_player_display_items() );
			$posted = array_values( array_intersect( $all, array_map( 'strval', (array) wp_unslash( $_POST['onf_player_show'] ?? array() ) ) ) );
			// What this event would show without its own choice (series carry-over, else site-wide defaults).
			delete_post_meta( $post_id, '_onf_player_show' );
			$inherited = onf_event_player_items( $post_id )['items'] ?? onf_player_items_sitewide();
			$inherited = array_values( array_intersect( $all, $inherited ) );
			// Store a choice only when it differs, so untouched events keep following the defaults.
			if ( empty( $_POST['onf_player_show_reset'] ) && $posted !== $inherited ) {
				update_post_meta( $post_id, '_onf_player_show', $posted );
			}
		}
		$roster_nonce = sanitize_text_field( wp_unslash( $_POST['onf_roster_nonce'] ?? '' ) );
		if ( wp_verify_nonce( $roster_nonce, 'onf_save_roster_' . $post_id ) ) {
			foreach ( (array) wp_unslash( $_POST['onf_number'] ?? array() ) as $player_id => $number ) {
				onf_update_entry( (int) $player_id, $post_id, array( 'number' => (string) $number ) );
			}
			foreach ( (array) wp_unslash( $_POST['onf_team'] ?? array() ) as $player_id => $team ) {
				onf_update_entry( (int) $player_id, $post_id, array( 'team' => (string) $team ) );
			}
			foreach ( (array) wp_unslash( $_POST['onf_jersey_size'] ?? array() ) as $player_id => $size ) {
				onf_update_entry( (int) $player_id, $post_id, array( 'jersey_size' => (string) $size ) );
			}
		}
		// phpcs:enable
	}
);

/**
 * Roster CSV: everything needed to order jerseys and contact players.
 */
add_action(
	'admin_post_onf_roster_csv',
	static function () {
		$event = absint( $_GET['event'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
		check_admin_referer( 'onf_roster_csv_' . $event );
		if ( ! $event || 'onf_event' !== get_post_type( $event ) || ! current_user_can( 'edit_post', $event ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'onf-core' ) );
		}
		$positions = onf_field_groups()['player']['onf_player_profile']['fields']['position'][2];
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( get_the_title( $event ) . ' roster.csv' ) . '"' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'Player', 'Email', 'Phone', 'Position', 'Number', 'Team', 'Jersey size', 'Sponsor', 'Goal', 'Raised' ) );
		foreach ( onf_get_event_entries( $event ) as $entry ) {
			$p = (int) $entry->player_id;
			$row = array(
				$entry->player_name,
				get_post_meta( $p, 'email', true ),
				get_post_meta( $p, 'phone', true ),
				$positions[ get_post_meta( $p, 'position', true ) ] ?? '',
				onf_entry_number( $p, $event ),
				$entry->team ?? '',
				$entry->jersey_size ?? '',
				'' !== (string) $entry->sponsor ? $entry->sponsor : get_post_meta( $p, 'sponsor', true ),
				null === $entry->goal ? '' : $entry->goal,
				number_format( onf_player_total( $p, $event ), 2, '.', '' ),
			);
			// Spreadsheet safety: a cell starting with = + - @ is shown as text, not run as a formula.
			fputcsv( $out, array_map( static fn( $v ) => preg_match( '/^[=+\-@]/', (string) $v ) ? "'" . $v : $v, $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
);


/*
 * Merge events (Bob, 2026-12-01: 2022 Pre-Draft was one event with two teams, the migration made two).
 * Everything of the other event moves to this one: gifts, roster entries (a player in both keeps one entry,
 * blanks filled), GiveWP category links; its old address goes here; the other event goes to Trash.
 */
function onf_render_event_merge_box( WP_Post $post ) {
	$others = get_posts(
		array(
			'post_type'      => 'onf_event',
			'post_status'    => array( 'publish', 'draft' ),
			'posts_per_page' => -1,
			'exclude'        => array( $post->ID ),
			'orderby'        => 'title',
			'order'          => 'ASC',
		)
	);
	echo '<p class="description">' . esc_html__( 'Fold another event into this one: its gifts, players and history move here, its old address comes here, and it goes to Trash.', 'onf-core' ) . '</p>';
	echo '<select name="onf_merge_from" style="width:100%"><option value="0">' . esc_html__( '— event to merge in —', 'onf-core' ) . '</option>';
	foreach ( $others as $other ) {
		printf( '<option value="%d">%s</option>', (int) $other->ID, esc_html( $other->post_title ) );
	}
	echo '</select>';
	wp_nonce_field( 'onf_merge_event_' . $post->ID, 'onf_merge_nonce' );
	echo '<p class="description">' . esc_html__( 'Happens when you click Update.', 'onf-core' ) . '</p>';
}

function onf_merge_events( int $keep, int $gone ) {
	global $wpdb;
	if ( $keep === $gone || 'onf_event' !== get_post_type( $keep ) || 'onf_event' !== get_post_type( $gone ) ) {
		return false;
	}
	$entries = onf_entries_table();
	// "2022 Pre-Draft Showcase – Junior A" + "… – College Open": each side's players get that team.
	$suffix = static fn( $id ) => preg_match( '/\s[–—-]\s(.+)$/u', get_the_title( $id ), $m ) ? trim( $m[1] ) : '';
	if ( '' !== $suffix( $keep ) ) {
		$wpdb->update( $entries, array( 'team' => $suffix( $keep ) ), array( 'event_id' => $keep, 'team' => '' ) );
	}
	if ( '' !== $suffix( $gone ) ) {
		$wpdb->update( $entries, array( 'team' => $suffix( $gone ) ), array( 'event_id' => $gone, 'team' => '' ) );
	}
	$wpdb->update( onf_gifts_table(), array( 'event_id' => $keep ), array( 'event_id' => $gone ) );
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$entries} WHERE event_id = %d", $gone ) ) as $e ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name.
		$mine = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$entries} WHERE event_id = %d AND player_id = %d", $keep, $e->player_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $mine ) {
			$fill = array();
			foreach ( array( 'sponsor', 'jersey_size', 'team', 'number' ) as $col ) {
				if ( '' === (string) $mine->$col && '' !== (string) $e->$col ) {
					$fill[ $col ] = $e->$col;
				}
			}
			if ( null === $mine->goal && null !== $e->goal ) {
				$fill['goal'] = $e->goal;
			}
			if ( $fill ) {
				$wpdb->update( $entries, $fill, array( 'id' => $mine->id ) );
			}
			$wpdb->delete( $entries, array( 'id' => $e->id ) );
		} else {
			$wpdb->update( $entries, array( 'event_id' => $keep ), array( 'id' => $e->id ) );
		}
	}
	foreach ( get_post_meta( $gone, '_onf_givewp_term_id' ) as $term ) {
		add_post_meta( $keep, '_onf_givewp_term_id', (int) $term );
	}
	if ( 'publish' === get_post_status( $gone ) && function_exists( 'onf_add_redirect' ) ) {
		$path = onf_redirect_path( (string) get_permalink( $gone ) );
		if ( '' !== $path ) {
			onf_add_redirect( '/' . $path . '/', 'event:' . get_the_title( $keep ) );
		}
	}
	update_post_meta( $gone, '_onf_merged_into', $keep );
	wp_trash_post( $gone );
	onf_flush_totals();
	return true;
}

add_action(
	'save_post_onf_event',
	static function ( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['onf_merge_nonce'] ?? '' ) );
		$from  = absint( $_POST['onf_merge_from'] ?? 0 );
		if ( $from && wp_verify_nonce( $nonce, 'onf_merge_event_' . $post_id ) ) {
			unset( $_POST['onf_merge_from'] ); // Don't run again on the save inside the merge.
			onf_merge_events( (int) $post_id, $from );
		}
	},
	30
);
