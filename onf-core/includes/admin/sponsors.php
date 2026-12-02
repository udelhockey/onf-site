<?php
/**
 * Sponsors in the admin: list columns (logo, status, last year, events, players, contact), a "Lapsed"
 * view (sponsored before, not this year: the call list), CSV download, a history box on each sponsor,
 * and Tools → ONF Migration → "Set up sponsors".
 */

defined( 'ABSPATH' ) || exit;

/*
 * List screen.
 */
add_filter(
	'manage_onf_sponsor_posts_columns',
	static function ( $cols ) {
		return array(
			'cb'          => $cols['cb'],
			'onf_logo'    => __( 'Logo', 'onf-core' ),
			'title'       => __( 'Sponsor', 'onf-core' ),
			'onf_status'  => __( 'Status', 'onf-core' ),
			'onf_last'    => __( 'Last year', 'onf-core' ),
			'onf_events'  => __( 'Events', 'onf-core' ),
			'onf_players' => __( 'Players', 'onf-core' ),
			'onf_contact' => __( 'Contact', 'onf-core' ),
		);
	}
);

add_action(
	'manage_onf_sponsor_posts_custom_column',
	static function ( $col, $id ) {
		$h = onf_sponsor_history()[ $id ] ?? array(
			'events'  => array(),
			'players' => array(),
			'last'    => 0,
		);
		switch ( $col ) {
			case 'onf_logo':
				$img = get_the_post_thumbnail( $id, 'medium', array( 'style' => 'display:block;max-height:45px;width:auto;height:auto;max-width:90px;object-fit:contain' ) );
				echo $img ? ( get_post_meta( $id, 'dark', true ) ? '<span style="display:inline-block;background:#0c2a3b;padding:3px">' . $img . '</span>' : $img ) : '—'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core image markup.
				break;
			case 'onf_status':
				echo esc_html( onf_sponsor_statuses()[ get_post_meta( $id, 'status', true ) ] ?? '—' );
				break;
			case 'onf_last':
				echo $h['last'] ? (int) $h['last'] : '—';
				break;
			case 'onf_events':
				echo (int) count( $h['events'] );
				break;
			case 'onf_players':
				echo (int) count( $h['players'] );
				break;
			case 'onf_contact':
				$bits = array_filter( array( get_post_meta( $id, 'contact_name', true ), get_post_meta( $id, 'contact_email', true ), get_post_meta( $id, 'contact_phone', true ) ) );
				echo esc_html( $bits ? implode( ' · ', $bits ) : '—' );
				$last = (string) get_post_meta( $id, 'last_contacted', true );
				if ( '' !== $last ) {
					/* translators: %s: date */
					echo '<br><small>' . esc_html( sprintf( __( 'Last contacted %s', 'onf-core' ), mysql2date( get_option( 'date_format' ), $last ) ) ) . '</small>';
				}
				break;
		}
	},
	10,
	2
);

/**
 * Sponsors that sponsored before but not this year, and aren't "do not contact".
 */
function onf_lapsed_sponsor_ids() {
	$year = (int) current_time( 'Y' );
	$ids  = array();
	foreach ( onf_sponsor_history() as $id => $h ) {
		if ( $h['last'] && $h['last'] < $year && 'dnc' !== get_post_meta( $id, 'status', true ) ) {
			$ids[] = (int) $id;
		}
	}
	return $ids;
}

add_filter(
	'views_edit-onf_sponsor',
	static function ( $views ) {
		$lapsed  = onf_lapsed_sponsor_ids();
		$current = isset( $_GET['onf_lapsed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a list filter.
		$views['onf_lapsed'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
			esc_url( admin_url( 'edit.php?post_type=onf_sponsor&onf_lapsed=1' ) ),
			$current ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Lapsed (sponsored before, not this year)', 'onf-core' ),
			count( $lapsed )
		);
		return $views;
	}
);

// Status filter + CSV button above the list.
add_action(
	'restrict_manage_posts',
	static function ( $post_type, $which ) {
		if ( 'onf_sponsor' !== $post_type || 'top' !== $which ) {
			return;
		}
		$status = sanitize_key( wp_unslash( $_GET['onf_status'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<select name="onf_status"><option value="">' . esc_html__( 'All statuses', 'onf-core' ) . '</option>';
		foreach ( onf_sponsor_statuses() as $key => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $key ), selected( $status, $key, false ), esc_html( $label ) );
		}
		echo '</select>';
		$args = array(
			'action'     => 'onf_sponsors_csv',
			'onf_status' => $status,
			'onf_lapsed' => isset( $_GET['onf_lapsed'] ) ? 1 : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
		printf( ' <a class="button" href="%s">%s</a>', esc_url( wp_nonce_url( add_query_arg( array_filter( $args ), admin_url( 'admin-post.php' ) ), 'onf_sponsors_csv' ) ), esc_html__( 'Download CSV (this list)', 'onf-core' ) );
	},
	10,
	2
);

add_action(
	'pre_get_posts',
	static function ( $q ) {
		if ( ! is_admin() || ! $q->is_main_query() || 'onf_sponsor' !== $q->get( 'post_type' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- list filters.
		$status = sanitize_key( wp_unslash( $_GET['onf_status'] ?? '' ) );
		if ( '' !== $status ) {
			$q->set( 'meta_key', 'status' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$q->set( 'meta_value', $status ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		}
		if ( isset( $_GET['onf_lapsed'] ) ) {
			$ids = onf_lapsed_sponsor_ids();
			$q->set( 'post__in', $ids ? $ids : array( 0 ) );
		}
		// phpcs:enable
		if ( ! $q->get( 'orderby' ) ) {
			$q->set( 'orderby', 'title' );
			$q->set( 'order', 'ASC' );
		}
	}
);

add_action(
	'admin_post_onf_sponsors_csv',
	static function () {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'onf-core' ) );
		}
		check_admin_referer( 'onf_sponsors_csv' );
		$args = array(
			'post_type'      => 'onf_sponsor',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		$status = sanitize_key( wp_unslash( $_GET['onf_status'] ?? '' ) );
		if ( '' !== $status ) {
			$args['meta_key']   = 'status'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = $status; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		}
		if ( ! empty( $_GET['onf_lapsed'] ) ) {
			$ids              = onf_lapsed_sponsor_ids();
			$args['post__in'] = $ids ? $ids : array( 0 );
		}
		$history = onf_sponsor_history();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=onf-sponsors-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'Sponsor', 'Status', 'Contact person', 'Email', 'Phone', 'Website', 'Last year', 'Events', 'Players', 'Last contacted', 'Notes', 'Published on site' ) );
		foreach ( get_posts( $args ) as $p ) {
			$h      = $history[ $p->ID ] ?? array(
				'events'  => array(),
				'players' => array(),
				'last'    => 0,
			);
			$events = array_map( static fn( $e ) => get_the_title( $e ), array_keys( $h['events'] ) );
			fputcsv(
				$out,
				array(
					html_entity_decode( get_the_title( $p ), ENT_QUOTES ),
					onf_sponsor_statuses()[ get_post_meta( $p->ID, 'status', true ) ] ?? '',
					get_post_meta( $p->ID, 'contact_name', true ),
					get_post_meta( $p->ID, 'contact_email', true ),
					get_post_meta( $p->ID, 'contact_phone', true ),
					get_post_meta( $p->ID, 'url', true ),
					$h['last'] ? $h['last'] : '',
					implode( '; ', $events ),
					count( $h['players'] ),
					get_post_meta( $p->ID, 'last_contacted', true ),
					get_post_meta( $p->ID, 'notes', true ),
					'publish' === $p->post_status ? 'yes' : 'no',
				)
			);
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
);

/*
 * Edit screen: what this sponsor backed.
 */
add_action(
	'add_meta_boxes_onf_sponsor',
	static function () {
		add_meta_box( 'onf_sponsor_history', __( 'Sponsorship history', 'onf-core' ), 'onf_render_sponsor_history_box', 'onf_sponsor', 'normal', 'high' );
	}
);

function onf_render_sponsor_history_box( WP_Post $post ) {
	echo '<p class="description">' . esc_html__( 'Worked out from each event’s Event sponsors box and the players’ sponsor (from registration). The logo goes in the Logo box on the right. Only published sponsors show on the site.', 'onf-core' ) . '</p>';
	$h = onf_sponsor_history()[ $post->ID ] ?? null;
	if ( ! $h ) {
		echo '<p>' . esc_html__( 'Not linked to any event or player yet.', 'onf-core' ) . '</p>';
		return;
	}
	if ( $h['events'] ) {
		arsort( $h['events'] );
		echo '<h4>' . esc_html__( 'Event sponsor', 'onf-core' ) . '</h4><ul>';
		foreach ( array_keys( $h['events'] ) as $event ) {
			printf( '<li><a href="%s">%s</a></li>', esc_url( (string) get_edit_post_link( $event ) ), esc_html( get_the_title( $event ) ) );
		}
		echo '</ul>';
	}
	if ( $h['players'] ) {
		arsort( $h['players'] );
		echo '<h4>' . esc_html__( 'Player sponsor', 'onf-core' ) . '</h4><ul>';
		foreach ( $h['players'] as $player => $year ) {
			printf( '<li><a href="%s">%s</a>%s</li>', esc_url( (string) get_edit_post_link( $player ) ), esc_html( get_the_title( $player ) ), $year ? ' (' . (int) $year . ')' : '' );
		}
		echo '</ul>';
	}
}

/*
 * Setting up sponsors from what's there (Tools → ONF Migration).
 */

/**
 * Other spellings for the past sponsors (from player registrations and old pages).
 */
function onf_sponsor_name_aliases() {
	return array(
		'RNR Roofing'                       => array( 'R&R Roofing', 'R&R Roofing and Remodeling', 'RNR Roofing and Remodeling' ),
		'Dun & Bradstreet'                  => array( 'D&B', 'DNB' ),
		'Covation Biomaterials'             => array( 'CovationBio', 'Covation Bio', 'Covation' ),
		'UD Hockey Alumni Association'      => array( 'UD Hockey Alumni', 'UDHAA' ),
		'RE/MAX Elite – Pettit Real Estate' => array( 'RE/MAX Elite', 'Remax Elite', 'Pettit Real Estate' ),
		'Info Solutions'                    => array( 'InfoSolutions', 'Info Solutions IT Services' ),
		'J. Nelson Rigby Funeral Home'      => array( 'Rigby Funeral Home', 'J Nelson Rigby' ),
		'Forensic Litigation Consultants'   => array( 'FLC' ),
		'Impex Beverages'                   => array( 'Impex' ),
		'Greenhill Car Wash'                => array( 'Greenhill Carwash' ),
		'Top Shelf Promotions'              => array( 'Top Shelf' ),
		'DuHadaway Tool & Die'              => array( 'DuHadaway', 'DuHadaway Tool and Die' ),
		'ChristianaCare'                    => array( 'Christiana Care' ),
	);
}

/**
 * The sponsor for an old Event sponsors row (logo, name, website, dark): by name, else by logo, else a
 * new published sponsor made from the row.
 */
function onf_sponsor_id_from_row( array $row, bool $commit ) {
	if ( ! empty( $row['sponsor'] ) ) {
		return (int) $row['sponsor'];
	}
	$id = onf_find_sponsor( (string) ( $row['name'] ?? '' ) );
	if ( ! $id && ! empty( $row['image'] ) ) {
		$found = get_posts(
			array(
				'post_type'      => 'onf_sponsor',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => (int) $row['image'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$id = $found ? (int) $found[0] : 0;
	}
	if ( $id || ! $commit || '' === trim( (string) ( $row['name'] ?? '' ) ) ) {
		return $id;
	}
	return onf_create_sponsor( (string) $row['name'], (int) ( $row['image'] ?? 0 ), (string) ( $row['url'] ?? '' ), ! empty( $row['dark'] ), 'past', array() );
}

function onf_create_sponsor( string $name, int $image, string $url, bool $dark, string $status, array $aliases ) {
	$id = wp_insert_post(
		array(
			'post_type'   => 'onf_sponsor',
			'post_status' => 'publish',
			'post_title'  => $name,
		)
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	if ( $image ) {
		set_post_thumbnail( $id, $image );
	}
	if ( '' !== $url ) {
		update_post_meta( $id, 'url', esc_url_raw( $url ) );
	}
	if ( $dark ) {
		update_post_meta( $id, 'dark', '1' );
	}
	update_post_meta( $id, 'status', $status );
	if ( $aliases ) {
		update_post_meta( $id, 'aliases', implode( "\n", $aliases ) );
	}
	onf_sponsor_name_map( true );
	return (int) $id;
}

/**
 * 1. A sponsor for each past sponsor (logo, website, dark, other spellings); existing ones get blanks filled.
 * 2. Event sponsors boxes point at the sponsors instead of holding their own logo/name/website.
 * 3. Players' sponsor: the registration hint text is cleared; other names find their sponsor, or become a draft.
 * 4. Status: "Active" for sponsors of this year's events, "Past" for the rest (unless already set).
 *
 * @return array report
 */
function onf_setup_sponsors() {
	global $wpdb;
	$report  = array(
		'created' => array(),
		'updated' => array(),
		'events'  => array(),
		'cleared' => 0,
		'drafts'  => array(),
		'matched' => array(),
	);
	$aliases = onf_sponsor_name_aliases();
	foreach ( onf_past_sponsors() as $s ) {
		$image = onf_attachment_by_file( $s[1] );
		$image = $image && wp_attachment_is_image( $image ) ? $image : 0;
		$id    = onf_find_sponsor( $s[0] );
		if ( ! $id ) {
			onf_create_sponsor( $s[0], $image, $s[2], ! empty( $s[3] ), 'past', $aliases[ $s[0] ] ?? array() );
			$report['created'][] = $s[0];
			continue;
		}
		$changed = false;
		if ( $image && ! has_post_thumbnail( $id ) ) {
			set_post_thumbnail( $id, $image );
			$changed = true;
		}
		if ( '' !== $s[2] && '' === (string) get_post_meta( $id, 'url', true ) ) {
			update_post_meta( $id, 'url', esc_url_raw( $s[2] ) );
			$changed = true;
		}
		$have = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_post_meta( $id, 'aliases', true ) ) ) );
		$more = array_diff( $aliases[ $s[0] ] ?? array(), $have );
		if ( $more ) {
			update_post_meta( $id, 'aliases', implode( "\n", array_merge( $have, $more ) ) );
			$changed = true;
		}
		if ( 'draft' === get_post_status( $id ) && $image ) {
			wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => 'publish',
				)
			);
			$changed = true;
		}
		if ( $changed ) {
			$report['updated'][] = $s[0];
		}
	}
	onf_sponsor_name_map( true );

	// 2. Event boxes.
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_onf_sponsors'" ) as $row ) {
		$rows = (array) maybe_unserialize( $row->meta_value );
		$new  = array();
		foreach ( $rows as $r ) {
			$id = onf_sponsor_id_from_row( (array) $r, true );
			if ( $id && ! in_array( $id, wp_list_pluck( $new, 'sponsor' ), true ) ) {
				$new[] = array( 'sponsor' => $id );
			}
		}
		if ( $new !== $rows ) {
			update_post_meta( (int) $row->post_id, '_onf_sponsors', $new );
			$report['events'][ get_the_title( (int) $row->post_id ) ] = array_map( static fn( $n ) => get_the_title( $n['sponsor'] ), $new );
		}
	}

	// 3. Players: clear the hint text, then match (or draft) the rest.
	$table = onf_entries_table();
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'sponsor' AND meta_value <> ''" ) as $row ) {
		if ( onf_is_sponsor_placeholder( (string) $row->meta_value ) ) {
			delete_post_meta( (int) $row->post_id, 'sponsor' );
			++$report['cleared'];
		}
	}
	foreach ( $wpdb->get_results( "SELECT id, sponsor FROM {$table} WHERE sponsor <> ''" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( onf_is_sponsor_placeholder( (string) $row->sponsor ) ) {
			$wpdb->update( $table, array( 'sponsor' => '' ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			++$report['cleared'];
		}
	}
	$names = array_merge(
		$wpdb->get_col( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'sponsor' AND meta_value <> ''" ),
		$wpdb->get_col( "SELECT DISTINCT sponsor FROM {$table} WHERE sponsor <> ''" ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	);
	foreach ( array_unique( $names ) as $name ) {
		$id = onf_find_sponsor( (string) $name );
		if ( $id ) {
			$report['matched'][ html_entity_decode( $name, ENT_QUOTES ) ] = get_the_title( $id );
			continue;
		}
		$id = onf_find_sponsor( (string) $name, true );
		if ( $id ) {
			$report['drafts'][] = get_the_title( $id );
		}
	}

	// 4. Status.
	$year = (int) current_time( 'Y' );
	foreach ( onf_sponsor_history() as $id => $h ) {
		if ( '' === (string) get_post_meta( $id, 'status', true ) || ( 'past' === get_post_meta( $id, 'status', true ) && $h['last'] >= $year ) ) {
			update_post_meta( $id, 'status', $h['last'] >= $year ? 'active' : 'past' );
		}
	}
	return $report;
}

function onf_render_setup_sponsors_tool() {
	$report = null;
	if ( isset( $_POST['onf_setup_sponsors'] ) && check_admin_referer( 'onf_setup_sponsors' ) ) {
		$report = onf_setup_sponsors();
	}
	echo '<hr><h2>' . esc_html__( 'Set up sponsors', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Makes a Sponsor for each past sponsor (logo, website, white-logo setting, other spellings), points each event’s Event sponsors box at those sponsors, clears the registration hint text (“enter your company name …”) saved as players’ sponsor, and makes a draft sponsor for every other company name players typed. Safe to run again: it only adds what’s missing.', 'onf-core' ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'onf_setup_sponsors' );
	echo '<button class="button button-primary" name="onf_setup_sponsors" value="1">' . esc_html__( 'Set up sponsors', 'onf-core' ) . '</button> <a href="' . esc_url( admin_url( 'edit.php?post_type=onf_sponsor' ) ) . '">' . esc_html__( 'Sponsors list', 'onf-core' ) . '</a></form>';
	if ( null === $report ) {
		return;
	}
	echo '<h3>' . esc_html__( 'Done', 'onf-core' ) . '</h3><ul>';
	/* translators: %s: names */
	echo '<li>' . esc_html( sprintf( __( 'Created: %s', 'onf-core' ), $report['created'] ? implode( ', ', $report['created'] ) : '—' ) ) . '</li>';
	/* translators: %s: names */
	echo '<li>' . esc_html( sprintf( __( 'Filled in: %s', 'onf-core' ), $report['updated'] ? implode( ', ', $report['updated'] ) : '—' ) ) . '</li>';
	foreach ( $report['events'] as $event => $names ) {
		/* translators: 1: event, 2: sponsors */
		echo '<li>' . esc_html( sprintf( __( 'Event %1$s: %2$s', 'onf-core' ), $event, implode( ', ', $names ) ) ) . '</li>';
	}
	/* translators: %d: count */
	echo '<li>' . esc_html( sprintf( __( 'Registration hint text cleared: %d', 'onf-core' ), $report['cleared'] ) ) . '</li>';
	foreach ( $report['matched'] as $typed => $sponsor ) {
		/* translators: 1: typed name, 2: sponsor */
		echo '<li>' . esc_html( sprintf( __( 'Player sponsor “%1$s” → %2$s', 'onf-core' ), $typed, $sponsor ) ) . '</li>';
	}
	/* translators: %s: names */
	echo '<li>' . esc_html( sprintf( __( 'New draft sponsors (add a logo and website, then Publish): %s', 'onf-core' ), $report['drafts'] ? implode( ', ', $report['drafts'] ) : '—' ) ) . '</li>';
	echo '</ul>';
}
