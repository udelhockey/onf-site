<?php
/**
 * Tools → ONF Migration: moves the old setup onto onf-core.
 *
 * - GiveWP form categories → Event posts (clean names), as drafts.
 * - Player ↔ category links → entries.
 * - Email, phone, favorite NHL team, sponsor ← latest Event Registration (Ninja Forms form 4)
 *   submission with the same name. Only fills blanks; no match = left blank.
 * - Email still blank ← the player's address from their GiveWP form's "new donation" notification
 *   recipients (not the admins), so player notifications keep reaching the same person.
 * - GiveWP form IDs in each player page → `_onf_givewp_form_ids` (used by the GiveWP import later).
 * - Turns off the old ACF "Player" field group (onf-core shows those fields now).
 *
 * Safe to run more than once: it only creates what's missing and never overwrites.
 * Dry run and Run share one code path, so the dry-run report is exactly what Run will do.
 */

defined( 'ABSPATH' ) || exit;

const ONF_MIGRATION_REG_FORM  = 4;
const ONF_MIGRATION_ACF_GROUP = 'group_604fdf9b00e30';

/**
 * GiveWP category slug → clean event name. `null` = not an event (left for the GiveWP import to map to a fund).
 * Categories not listed here keep their own name.
 */
/**
 * Teams inside one event, by GiveWP category (the 2022 Pre-Draft Showcase had two teams in different divisions).
 */
function onf_migration_team_names() {
	return array(
		'2022predraft-jra' => 'Junior A',
		'2022predraft-co'  => 'College Open',
	);
}

/**
 * Fill empty roster teams from the players' GiveWP categories, for events made from more than one category.
 *
 * @return int Entries given a team.
 */
function onf_fill_teams_from_categories() {
	global $wpdb;
	$filled = 0;
	foreach ( onf_migration_team_names() as $slug => $team ) {
		$term = get_term_by( 'slug', $slug, 'give_forms_category' );
		if ( ! $term ) {
			continue;
		}
		$event = (int) $wpdb->get_var( $wpdb->prepare( "SELECT pm.post_id FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_status <> 'trash' WHERE pm.meta_key = '_onf_givewp_term_id' AND pm.meta_value = %d LIMIT 1", $term->term_id ) );
		if ( ! $event ) {
			continue;
		}
		$players = get_objects_in_term( $term->term_id, 'give_forms_category' );
		foreach ( is_array( $players ) ? $players : array() as $player ) {
			$filled += (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . onf_entries_table() . " SET team = %s WHERE event_id = %d AND player_id = %d AND team = ''", $team, $event, (int) $player ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}
	return $filled;
}

function onf_migration_event_names() {
	return array(
		'2018player'                  => '2018 Face-off for Teen Mental Health',
		'sponsors'                    => null,
		'2019chowder'                 => '2019 Chowder Cup',
		'2019adult'                   => '2019 Face-off for Juvenile Arthritis',
		'2020chowder'                 => '2020 Chowder Cup',
		'save-our-rinks'              => '2020 Save Our Rinks',
		'2021chowdercup'              => '2021 Chowder Cup',
		'2021predraft'                => '2021 Pre-Draft Showcase',
		'2022adult'                   => '2022 Face-off for Teen Mental Health',
		// One event with two teams in different divisions (Bob, 2026-12-01): both categories → one event.
		'2022predraft-co'             => '2022 Pre-Draft Showcase',
		'2022predraft-jra'            => '2022 Pre-Draft Showcase',
		'2022chowder'                 => '2022 Chowder Cup',
		'infosolutionholiday'         => '2022 Info Solutions Team Holiday Giving Fund',
		'2023-herb-mitchell-cup'      => '2023 Herb Mitchell Cup',
		'2024-herb-mitchell-cup'      => '2024 Herb Mitchell Cup',
		'2024-duhadaway-cup'          => '2024 DuHadaway Cup',
		'2024-info-solutions-holiday' => '2024 Info Solutions Team Holiday Giving Fund',
		'2025-herb-mitchell-cup'      => '2025 Herb Mitchell Cup',
		'2025-duhadaway-cup'          => '2025 DuHadaway Cup',
		'2025-info-solutions-holiday' => '2025 Info Solutions Team Holiday Giving Fund',
		'2026-rouxster-shootout'      => '2026 Rouxster Shootout',
		'2026-herb-mitchell-cup'      => '2026 Herb Mitchell Cup',
	);
}

add_action(
	'admin_menu',
	static function () {
		add_management_page( __( 'ONF Migration', 'onf-core' ), __( 'ONF Migration', 'onf-core' ), 'manage_options', 'onf-migration', 'onf_render_migration_page' );
	}
);

function onf_render_migration_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$report = null;
	$mode   = '';
	if ( isset( $_POST['onf_migration_mode'] ) && check_admin_referer( 'onf_migration' ) ) {
		$mode   = 'run' === $_POST['onf_migration_mode'] ? 'run' : 'dry';
		$report = onf_migrate( 'run' === $mode );
		if ( 'run' === $mode ) {
			update_option( 'onf_migration_last_run', current_time( 'mysql' ), false );
		}
	}
	$last = get_option( 'onf_migration_last_run' );
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'ONF Migration', 'onf-core' ); ?></h1>
		<p><?php esc_html_e( 'Creates events from the GiveWP categories, adds players to them, and fills blank player contact fields from registrations. Only adds what is missing; never overwrites. Start with a dry run.', 'onf-core' ); ?></p>
		<?php if ( $last ) : ?>
			<?php /* translators: %s: date and time */ ?>
			<p><em><?php echo esc_html( sprintf( __( 'Last run: %s', 'onf-core' ), $last ) ); ?></em></p>
		<?php endif; ?>
		<form method="post">
			<?php wp_nonce_field( 'onf_migration' ); ?>
			<button class="button" name="onf_migration_mode" value="dry"><?php esc_html_e( 'Dry run (changes nothing)', 'onf-core' ); ?></button>
			<button class="button button-primary" name="onf_migration_mode" value="run" onclick="return confirm('<?php echo esc_js( __( 'Run the migration now?', 'onf-core' ) ); ?>');"><?php esc_html_e( 'Run migration', 'onf-core' ); ?></button>
		</form>
		<?php
		if ( $report ) {
			onf_render_migration_report( $report, 'run' === $mode );
		}
		onf_render_old_slug_cleanup();
		onf_render_ep_id_fill();
		onf_render_photo_pages_tool();
		onf_render_setup_sponsors_tool();
		onf_render_sponsors_page_tool();
		onf_render_fill_teams_tool();
		onf_render_fill_sponsors_tool();
		onf_render_about_staff_tool();
		onf_render_player_cleanup_tool();
		onf_render_csv_import_tool();
		?>
	</div>
	<?php
}

/**
 * Do (or preview) the migration.
 *
 * @param bool $commit False = dry run.
 * @return array Report.
 */
function onf_migrate( bool $commit ) {
	global $wpdb;
	$report = array(
		'events'  => array(),
		'entries' => array(
			'new'      => 0,
			'existing' => 0,
			'skipped'  => 0,
		),
		'fields'  => array(),
		'matched' => 0,
		'givewp'  => 0,
		'forms'   => 0,
		'acf'     => '',
	);

	// 1. Events from GiveWP categories.
	$terms = $wpdb->get_results(
		"SELECT t.term_id, t.name, t.slug, MIN(f.post_date) AS first_date
		FROM {$wpdb->terms} t
		JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = 'give_forms_category'
		LEFT JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
		LEFT JOIN {$wpdb->posts} f ON f.ID = tr.object_id AND f.post_type = 'give_forms'
		GROUP BY t.term_id ORDER BY first_date"
	);
	$existing = $wpdb->get_results(
		"SELECT pm.meta_value AS term_id, pm.post_id FROM {$wpdb->postmeta} pm
		JOIN {$wpdb->posts} p ON p.ID = pm.post_id AND p.post_type = 'onf_event' AND p.post_status <> 'trash'
		WHERE pm.meta_key = '_onf_givewp_term_id'",
		OBJECT_K
	);
	$names     = onf_migration_event_names();
	$event_for = array(); // term_id => event post ID (0 in a dry run for events not created yet).
	$by_name   = array(); // event name => event post ID, so two categories can share one event.

	foreach ( $terms as $term ) {
		$name = array_key_exists( $term->slug, $names ) ? $names[ $term->slug ] : $term->name;
		$row  = array(
			'category' => $term->name,
			'event'    => $name,
		);
		if ( null === $name ) {
			$row['action'] = __( 'skipped (not an event)', 'onf-core' );
		} elseif ( isset( $existing[ $term->term_id ] ) ) {
			$row['action']                = __( 'already exists', 'onf-core' );
			$event_for[ $term->term_id ] = (int) $existing[ $term->term_id ]->post_id;
		} elseif ( isset( $by_name[ $name ] ) ) {
			// Two categories for one event: the second joins the event the first created.
			$row['action']                = __( 'joins the event above', 'onf-core' );
			$event_for[ $term->term_id ] = $by_name[ $name ];
			if ( $commit && $by_name[ $name ] ) {
				add_post_meta( $by_name[ $name ], '_onf_givewp_term_id', (int) $term->term_id );
			}
		} else {
			$row['action']                = __( 'create (draft, closed)', 'onf-core' );
			$event_for[ $term->term_id ] = 0;
			if ( $commit ) {
				$event_id = wp_insert_post(
					array(
						'post_type'   => 'onf_event',
						'post_status' => 'draft',
						'post_title'  => $name,
						'post_date'   => $term->first_date ? $term->first_date : current_time( 'mysql' ),
						'meta_input'  => array(
							'status'              => 'closed',
							'_onf_givewp_term_id' => (int) $term->term_id,
						),
					),
					true
				);
				if ( is_wp_error( $event_id ) ) {
					$row['action'] = $event_id->get_error_message();
					unset( $event_for[ $term->term_id ] );
				} else {
					$event_for[ $term->term_id ] = $event_id;
				}
			}
		}
		if ( null !== $name && isset( $event_for[ $term->term_id ] ) && ! isset( $by_name[ $name ] ) ) {
			$by_name[ $name ] = $event_for[ $term->term_id ];
		}
		$report['events'][] = $row;
	}

	// 2. Entries from player ↔ category links.
	$links = $wpdb->get_results(
		"SELECT tr.object_id AS player_id, tt.term_id
		FROM {$wpdb->term_relationships} tr
		JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'give_forms_category'
		JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'player' AND p.post_status IN ('publish', 'draft', 'private')"
	);
	$slugs = $wpdb->get_results( "SELECT t.term_id, t.slug FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = 'give_forms_category'", OBJECT_K );
	$teams = onf_migration_team_names();
	foreach ( $links as $link ) {
		if ( ! isset( $event_for[ $link->term_id ] ) ) {
			++$report['entries']['skipped'];
			continue;
		}
		$team = $teams[ $slugs[ $link->term_id ]->slug ?? '' ] ?? '';
		$event_id = $event_for[ $link->term_id ];
		$exists   = $event_id && $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM ' . onf_entries_table() . ' WHERE player_id = %d AND event_id = %d', $link->player_id, $event_id )
		);
		if ( $exists ) {
			++$report['entries']['existing'];
			continue;
		}
		++$report['entries']['new'];
		if ( $commit && $event_id ) {
			onf_add_entry( (int) $link->player_id, $event_id, array( 'team' => $team ) );
		}
	}

	// 3. Contact fields from registrations, and 4. GiveWP form IDs.
	$registrations = onf_migration_registrations();
	$players       = $wpdb->get_results(
		"SELECT ID, post_title, post_content FROM {$wpdb->posts}
		WHERE post_type = 'player' AND post_status IN ('publish', 'draft', 'private')"
	);
	foreach ( array_keys( onf_migration_registration_fields() ) as $meta_key ) {
		$report['fields'][ $meta_key ] = 0;
	}

	foreach ( $players as $player ) {
		$reg = $registrations[ onf_migration_name_key( $player->post_title ) ] ?? null;
		if ( $reg ) {
			++$report['matched'];
			foreach ( $reg as $meta_key => $value ) {
				if ( '' !== (string) get_post_meta( $player->ID, $meta_key, true ) ) {
					continue;
				}
				++$report['fields'][ $meta_key ];
				if ( $commit ) {
					update_post_meta( $player->ID, $meta_key, $value );
				}
			}
		}

		preg_match_all( '/\[give_form\b[^\]]*\bid=["\']?(\d+)/', $player->post_content, $m );
		$form_ids = array_values( array_unique( array_map( 'intval', $m[1] ) ) );

		$will_have_email = '' !== (string) get_post_meta( $player->ID, 'email', true ) || ! empty( $reg['email'] );
		if ( ! $will_have_email && $form_ids ) {
			$email = onf_migration_givewp_player_email( $form_ids );
			if ( $email ) {
				++$report['givewp'];
				if ( $commit ) {
					update_post_meta( $player->ID, 'email', $email );
				}
			}
		}

		if ( ! metadata_exists( 'post', $player->ID, '_onf_givewp_form_ids' ) && $form_ids ) {
			++$report['forms'];
			if ( $commit ) {
				update_post_meta( $player->ID, '_onf_givewp_form_ids', $form_ids );
			}
		}
	}

	// 5. Old ACF field group.
	if ( function_exists( 'acf_get_field_group' ) && ( $group = acf_get_field_group( ONF_MIGRATION_ACF_GROUP ) ) ) {
		if ( empty( $group['active'] ) ) {
			$report['acf'] = __( 'already off', 'onf-core' );
		} else {
			$report['acf'] = __( 'turn off', 'onf-core' );
			if ( $commit ) {
				$group['active'] = false;
				acf_update_field_group( $group );
			}
		}
	} else {
		$report['acf'] = __( 'not found (nothing to do)', 'onf-core' );
	}

	if ( $commit ) {
		onf_flush_totals();
	}
	return $report;
}

/**
 * The player's own address from their newest GiveWP form's "new donation" recipients,
 * skipping ONF's admin addresses.
 */
function onf_migration_givewp_player_email( array $form_ids ) {
	global $wpdb;
	$table = $wpdb->prefix . 'give_formmeta';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
		return '';
	}
	rsort( $form_ids );
	$skip = array_map( 'strtolower', array_merge( onf_admin_emails(), array( onf_setting( 'org_email' ), 'stroik@udelhockey.com', get_option( 'admin_email' ) ) ) );
	foreach ( $form_ids as $form_id ) {
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM $table WHERE form_id = %d AND meta_key = '_give_new-donation_recipient'", $form_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( (array) maybe_unserialize( $value ) as $recipient ) {
			$email = strtolower( sanitize_email( is_array( $recipient ) ? ( $recipient['email'] ?? '' ) : (string) $recipient ) );
			if ( is_email( $email ) && ! in_array( $email, $skip, true ) ) {
				return $email;
			}
		}
	}
	return '';
}

/**
 * Player meta key => Ninja Forms field key prefix on the Event Registration form.
 */
function onf_migration_registration_fields() {
	return array(
		'email'             => 'email_',
		'phone'             => 'textbox', // The phone field's key is literally "textbox".
		'favorite_nhl_team' => 'favorite_nhl_team_',
		'sponsor'           => 'company_',
	);
}

function onf_migration_name_key( string $name ) {
	return strtolower( trim( preg_replace( '/\s+/', ' ', $name ) ) );
}

/**
 * Latest non-empty value per field for each registrant, keyed by normalized "first last".
 *
 * @return array name key => [ meta_key => value ]
 */
function onf_migration_registrations() {
	global $wpdb;
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->prefix . 'nf3_fields' ) ) !== $wpdb->prefix . 'nf3_fields' ) {
		return array(); // Ninja Forms not installed.
	}
	$fields = $wpdb->get_results(
		$wpdb->prepare( "SELECT id, `key` FROM {$wpdb->prefix}nf3_fields WHERE parent_id = %d", ONF_MIGRATION_REG_FORM )
	);
	if ( ! $fields ) {
		return array();
	}

	$want = onf_migration_registration_fields();
	$map  = array(); // "_field_123" => meta key, plus first/last name.
	foreach ( $fields as $field ) {
		if ( str_starts_with( $field->key, 'first_name' ) ) {
			$map[ '_field_' . $field->id ] = 'first';
		} elseif ( str_starts_with( $field->key, 'last_name' ) ) {
			$map[ '_field_' . $field->id ] = 'last';
		} else {
			foreach ( $want as $meta_key => $prefix ) {
				if ( 'textbox' === $prefix ? 'textbox' === $field->key : str_starts_with( $field->key, $prefix ) ) {
					$map[ '_field_' . $field->id ] = $meta_key;
				}
			}
		}
	}

	$placeholders = implode( ',', array_fill( 0, count( $map ), '%s' ) );
	$rows         = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT s.ID, pm.meta_key, pm.meta_value FROM {$wpdb->posts} s
			JOIN {$wpdb->postmeta} f ON f.post_id = s.ID AND f.meta_key = '_form_id' AND f.meta_value = %d
			JOIN {$wpdb->postmeta} pm ON pm.post_id = s.ID AND pm.meta_key IN ($placeholders)
			WHERE s.post_type = 'nf_sub' AND s.post_status = 'publish'
			ORDER BY s.post_date ASC, s.ID ASC",
			array_merge( array( ONF_MIGRATION_REG_FORM ), array_keys( $map ) )
		)
	);

	$subs = array();
	foreach ( $rows as $row ) {
		$subs[ $row->ID ][ $map[ $row->meta_key ] ] = trim( (string) $row->meta_value );
	}

	$skip = array( '', 'n/a', 'na', 'none', 'no', '-', '.', 'x' );
	$out  = array();
	foreach ( $subs as $sub ) { // Oldest first, so newer submissions win.
		$key = onf_migration_name_key( ( $sub['first'] ?? '' ) . ' ' . ( $sub['last'] ?? '' ) );
		if ( '' === $key ) {
			continue;
		}
		foreach ( array_keys( $want ) as $meta_key ) {
			$value = $sub[ $meta_key ] ?? '';
			if ( in_array( strtolower( $value ), $skip, true ) ) {
				continue;
			}
			$out[ $key ][ $meta_key ] = 'email' === $meta_key ? sanitize_email( $value ) : sanitize_text_field( $value );
		}
	}
	return array_map( 'array_filter', $out );
}

function onf_render_migration_report( array $report, bool $committed ) {
	$labels = array(
		'email'             => __( 'Email', 'onf-core' ),
		'phone'             => __( 'Phone', 'onf-core' ),
		'favorite_nhl_team' => __( 'Favorite NHL team', 'onf-core' ),
		'sponsor'           => __( 'Sponsor / company', 'onf-core' ),
	);
	echo '<h2>' . esc_html( $committed ? __( 'Done', 'onf-core' ) : __( 'Dry run — nothing was changed', 'onf-core' ) ) . '</h2>';

	echo '<h3>' . esc_html__( 'Events', 'onf-core' ) . '</h3>';
	echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'GiveWP category', 'onf-core' ) . '</th><th>' . esc_html__( 'Event', 'onf-core' ) . '</th><th>' . esc_html__( 'Action', 'onf-core' ) . '</th></tr></thead><tbody>';
	foreach ( $report['events'] as $row ) {
		printf( '<tr><td>%s</td><td>%s</td><td>%s</td></tr>', esc_html( $row['category'] ), esc_html( $row['event'] ?? '—' ), esc_html( $row['action'] ) );
	}
	echo '</tbody></table>';

	echo '<h3>' . esc_html__( 'Players in events', 'onf-core' ) . '</h3><ul>';
	/* translators: %d: count */
	printf( '<li>%s</li>', esc_html( sprintf( __( '%d entries to add', 'onf-core' ), $report['entries']['new'] ) ) );
	/* translators: %d: count */
	printf( '<li>%s</li>', esc_html( sprintf( __( '%d already there', 'onf-core' ), $report['entries']['existing'] ) ) );
	/* translators: %d: count */
	printf( '<li>%s</li>', esc_html( sprintf( __( '%d skipped (category is not an event)', 'onf-core' ), $report['entries']['skipped'] ) ) );
	echo '</ul>';

	echo '<h3>' . esc_html__( 'Player fields from registrations', 'onf-core' ) . '</h3><ul>';
	/* translators: %d: count */
	printf( '<li>%s</li>', esc_html( sprintf( __( '%d players have a matching registration', 'onf-core' ), $report['matched'] ) ) );
	foreach ( $report['fields'] as $key => $count ) {
		/* translators: 1: field name, 2: count */
		printf( '<li>%s</li>', esc_html( sprintf( __( '%1$s: %2$d blank fields filled', 'onf-core' ), $labels[ $key ] ?? $key, $count ) ) );
	}
	echo '</ul>';

	echo '<h3>' . esc_html__( 'Other', 'onf-core' ) . '</h3><ul>';
	/* translators: %d: count */
	printf( '<li>%s</li>', esc_html( sprintf( __( 'Email filled from GiveWP donation-notification settings for %d more players', 'onf-core' ), $report['givewp'] ) ) );
	/* translators: %d: count */
	printf( '<li>%s</li>', esc_html( sprintf( __( 'GiveWP form IDs recorded on %d players', 'onf-core' ), $report['forms'] ) ) );
	/* translators: %s: action */
	printf( '<li>%s</li>', esc_html( sprintf( __( 'Old ACF "Player" field group: %s', 'onf-core' ), $report['acf'] ) ) );
	echo '</ul>';
}

/**
 * Old player addresses (_wp_old_slug). Copying a player page with Yoast Duplicate Post copied the
 * original's old addresses too, so one old address can sit on dozens of players and WordPress redirects
 * a dead link to whichever comes first. Keep an old address only on the player whose name it matches
 * (nicknames count: nick-falkowski ↔ Nicholas Falkowski); remove the rest.
 *
 * @return array [ kept => [ slug => title ], removed => n, players => n ]
 */
function onf_cleanup_old_slugs( bool $commit ) {
	global $wpdb;
	$rows    = $wpdb->get_results(
		"SELECT m.meta_id, m.post_id, m.meta_value AS slug, p.post_title, p.post_name FROM {$wpdb->postmeta} m
		JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type = 'player'
		WHERE m.meta_key = '_wp_old_slug'"
	);
	$kept    = array();
	$remove  = array();
	$touched = array();
	$seen    = array();
	foreach ( $rows as $row ) {
		$slug_name = onf_import_canonical( onf_import_name_key( preg_replace( '/-\d+$/', '', str_replace( '-', ' ', $row->slug ) ) ) );
		$own_name  = onf_import_canonical( onf_import_name_key( $row->post_title ) );
		$key       = $row->post_id . '|' . $row->slug;
		if ( $row->slug !== $row->post_name && $slug_name === $own_name && ! isset( $seen[ $key ] ) ) {
			$kept[ $row->slug ] = $row->post_title;
			$seen[ $key ]       = true;
			continue;
		}
		$remove[]                  = (int) $row->meta_id;
		$touched[ $row->post_id ] = true;
	}
	if ( $commit && $remove ) {
		foreach ( array_chunk( $remove, 500 ) as $chunk ) {
			$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode( ',', $chunk ) . ')' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers.
		}
		foreach ( array_keys( $touched ) as $post_id ) {
			clean_post_cache( $post_id );
		}
	}
	return array(
		'kept'    => $kept,
		'removed' => count( $remove ),
		'players' => count( $touched ),
	);
}

function onf_render_old_slug_cleanup() {
	$result = null;
	$commit = false;
	if ( isset( $_POST['onf_slug_mode'] ) && check_admin_referer( 'onf_slug_cleanup' ) ) {
		$commit = 'run' === $_POST['onf_slug_mode'];
		$result = onf_cleanup_old_slugs( $commit );
	}
	echo '<hr><h2>' . esc_html__( 'Clean up old player addresses', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Copying player pages copied their old web addresses too, so a dead link (e.g. a merged player) can redirect to the wrong player. This keeps an old address only on the player whose name it matches and removes the rest. Current addresses are not affected.', 'onf-core' ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'onf_slug_cleanup' );
	echo '<button class="button" name="onf_slug_mode" value="dry">' . esc_html__( 'Dry run (changes nothing)', 'onf-core' ) . '</button> ';
	echo '<button class="button button-primary" name="onf_slug_mode" value="run" onclick="return confirm(\'' . esc_js( __( 'Remove the copied old addresses now?', 'onf-core' ) ) . '\');">' . esc_html__( 'Clean up', 'onf-core' ) . '</button>';
	echo '</form>';
	if ( $result ) {
		/* translators: 1: removed, 2: players */
		echo '<h3>' . esc_html( $commit ? __( 'Done', 'onf-core' ) : __( 'Dry run — nothing was changed', 'onf-core' ) ) . '</h3><p>' . esc_html( sprintf( __( '%1$d copied old addresses removed from %2$d players.', 'onf-core' ), $result['removed'], $result['players'] ) ) . '</p>';
		if ( $result['kept'] ) {
			/* translators: %d: count */
			echo '<p>' . esc_html( sprintf( __( 'Kept %d genuine old addresses (they redirect to the right player):', 'onf-core' ), count( $result['kept'] ) ) ) . '</p><ul>';
			foreach ( $result['kept'] as $slug => $title ) {
				printf( '<li>/player/%s/ → %s</li>', esc_html( $slug ), esc_html( $title ) );
			}
			echo '</ul>';
		}
	}
}

/**
 * Fill the EliteProspects ID field from the [iframe … eliteprospects … player=123] embeds in player pages.
 * Only blank fields are filled. Once a player has the ID, the old embed is hidden on their page and the
 * Player profile block shows the stats instead (the content itself is not changed).
 *
 * @return array [ filled => [ player_id => ep_id ], already => n, conflicts => [ player_id => ids ] ]
 */
function onf_fill_ep_ids( bool $commit ) {
	global $wpdb;
	$rows   = $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'player' AND post_status NOT IN ('trash', 'auto-draft') AND post_content LIKE '%eliteprospects.com%'" );
	$result = array(
		'filled'    => array(),
		'already'   => 0,
		'conflicts' => array(),
	);
	foreach ( $rows as $row ) {
		preg_match_all( '/\[iframe\b[^\]]*eliteprospects\.com[^\]]*[?&](?:amp;)?player=(\d+)/i', $row->post_content, $m );
		$ids = array_values( array_unique( array_map( 'intval', $m[1] ) ) );
		if ( ! $ids ) {
			continue;
		}
		if ( get_post_meta( (int) $row->ID, 'ep_id', true ) ) {
			++$result['already'];
			continue;
		}
		if ( count( $ids ) > 1 ) {
			$result['conflicts'][ (int) $row->ID ] = $ids;
			continue;
		}
		$result['filled'][ (int) $row->ID ] = $ids[0];
		if ( $commit ) {
			update_post_meta( (int) $row->ID, 'ep_id', (string) $ids[0] );
		}
	}
	return $result;
}

function onf_render_ep_id_fill() {
	$result = null;
	$commit = false;
	if ( isset( $_POST['onf_ep_mode'] ) && check_admin_referer( 'onf_ep_fill' ) ) {
		$commit = 'run' === $_POST['onf_ep_mode'];
		$result = onf_fill_ep_ids( $commit );
	}
	echo '<hr><h2>' . esc_html__( 'Fill EliteProspects IDs', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Reads the EliteProspects number from the [iframe] stats embed on each player page and puts it in the player’s EliteProspects ID field (blank fields only). The Player profile block then shows the stats, and the old embed is hidden on that page. Page content is not changed.', 'onf-core' ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'onf_ep_fill' );
	echo '<button class="button" name="onf_ep_mode" value="dry">' . esc_html__( 'Dry run (changes nothing)', 'onf-core' ) . '</button> ';
	echo '<button class="button button-primary" name="onf_ep_mode" value="run">' . esc_html__( 'Fill IDs', 'onf-core' ) . '</button>';
	echo '</form>';
	if ( ! $result ) {
		return;
	}
	echo '<h3>' . esc_html( $commit ? __( 'Done', 'onf-core' ) : __( 'Dry run — nothing was changed', 'onf-core' ) ) . '</h3>';
	/* translators: 1: filled, 2: already set */
	echo '<p>' . esc_html( sprintf( __( '%1$d players filled; %2$d already had an ID.', 'onf-core' ), count( $result['filled'] ), $result['already'] ) ) . '</p>';
	if ( $result['filled'] ) {
		echo '<details><summary>' . esc_html__( 'Players', 'onf-core' ) . '</summary><ul>';
		foreach ( $result['filled'] as $player_id => $ep ) {
			printf( '<li>%s → %d</li>', esc_html( get_the_title( $player_id ) ), (int) $ep );
		}
		echo '</ul></details>';
	}
	if ( $result['conflicts'] ) {
		echo '<p>' . esc_html__( 'These pages embed more than one EliteProspects player — fill the ID by hand:', 'onf-core' ) . '</p><ul>';
		foreach ( $result['conflicts'] as $player_id => $ids ) {
			printf( '<li><a href="%s">%s</a>: %s</li>', esc_url( get_edit_post_link( $player_id ) ), esc_html( get_the_title( $player_id ) ), esc_html( implode( ', ', $ids ) ) );
		}
		echo '</ul>';
	}
}

/*
 * ------------------------------------------------------------------------------------------------
 * Old "YYYY Photos" pages → past events (Bob, 2026-12-01). Stand-alone (no series), Closed, no totals;
 * the page's photos become a gallery on the event, the first one its card image; the old address
 * redirects to the event (Gifts → Settings → Old addresses).
 * ------------------------------------------------------------------------------------------------
 */

/**
 * @return array[] One row per photo page: page, year, title, photos (attachment IDs), event (existing, 0 = none).
 */
function onf_photo_pages() {
	global $wpdb;
	$rows  = array();
	$pages = $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status = 'publish' AND post_title REGEXP '^[[:space:]]*(19|20)[0-9]{2} Photos[[:space:]]*$' ORDER BY post_title" );
	foreach ( $pages as $page ) {
		$ids = array();
		if ( preg_match_all( '/\[gallery[^\]]*\bids="([0-9,\s]+)"/i', $page->post_content, $m ) ) {
			foreach ( $m[1] as $list ) {
				$ids = array_merge( $ids, array_map( 'intval', explode( ',', $list ) ) );
			}
		}
		if ( preg_match_all( '/wp-image-(\d+)/', $page->post_content, $m ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
		}
		$ids = array_merge( $ids, array_map( 'intval', get_children( array( 'post_parent' => $page->ID, 'post_type' => 'attachment', 'post_mime_type' => 'image', 'fields' => 'ids', 'orderby' => 'menu_order ID', 'order' => 'ASC' ) ) ) );
		$ids = array_values( array_unique( array_filter( $ids, static fn( $id ) => $id > 0 && wp_attachment_is_image( $id ) ) ) );

		$event = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_onf_photo_page' AND m.meta_value = %d WHERE p.post_type = 'onf_event' AND p.post_status <> 'trash' LIMIT 1", $page->ID ) );
		$rows[] = array(
			'page'   => (int) $page->ID,
			'year'   => (int) trim( $page->post_title ),
			'title'  => trim( $page->post_title ),
			'photos' => $ids,
			'event'  => $event,
		);
	}
	return $rows;
}

/**
 * Gallery block markup for attachment IDs (what the block editor saves, so it opens without a warning).
 */
function onf_gallery_block( array $ids ) {
	if ( ! $ids ) {
		return '';
	}
	// Theme style "Photo grid": same-size thumbnails, never stretched; click opens the full photo.
	$out = '<!-- wp:gallery {"linkTo":"none","sizeSlug":"medium","className":"is-style-photo-grid"} -->' . "\n" . '<figure class="wp-block-gallery has-nested-images columns-default is-cropped is-style-photo-grid">';
	foreach ( $ids as $id ) {
		$src  = wp_get_attachment_image_url( $id, 'medium' );
		$alt  = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		$out .= "\n" . '<!-- wp:image {"lightbox":{"enabled":true},"id":' . (int) $id . ',"sizeSlug":"medium","linkDestination":"none"} -->' . "\n"
			. '<figure class="wp-block-image size-medium"><img src="' . esc_url( $src ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . (int) $id . '"/></figure>' . "\n"
			. '<!-- /wp:image -->' . "\n";
	}
	return $out . '</figure>' . "\n" . '<!-- /wp:gallery -->';
}

/**
 * Photo IDs of an event made by the tool whose content is still just the first-version gallery
 * (stretched full-width images), so it can be rebuilt as a Photo grid. Null if edited or already new.
 *
 * @return int[]|null
 */
function onf_photo_event_old_gallery( int $event_id ) {
	$blocks = array_values( array_filter( parse_blocks( (string) get_post_field( 'post_content', $event_id ) ), static fn( $b ) => ! empty( $b['blockName'] ) ) );
	if ( 1 !== count( $blocks ) || 'core/gallery' !== $blocks[0]['blockName'] || ! empty( $blocks[0]['attrs']['className'] ) ) {
		return null;
	}
	$ids = array();
	foreach ( $blocks[0]['innerBlocks'] as $inner ) {
		if ( 'core/image' === $inner['blockName'] && ! empty( $inner['attrs']['id'] ) ) {
			$ids[] = (int) $inner['attrs']['id'];
		}
	}
	return $ids ? $ids : null;
}

/**
 * Create (or preview) the photo-year events.
 *
 * @return array[] The rows from onf_photo_pages(), with 'event' filled in for created ones.
 */
function onf_photo_pages_to_events( bool $commit ) {
	$rows = onf_photo_pages();
	if ( ! $commit ) {
		return $rows;
	}
	$saved     = get_option( 'onf_settings', array() ); // Fresh, not onf_settings()' per-request copy.
	$saved     = is_array( $saved ) ? $saved : array();
	$redirects = (string) ( $saved['redirects'] ?? '' );
	$known     = wp_list_pluck( onf_redirect_rules( $redirects ), 'from' );
	foreach ( $rows as &$row ) {
		if ( $row['event'] ) {
			$old = onf_photo_event_old_gallery( $row['event'] );
			if ( $old ) {
				wp_update_post(
					array(
						'ID'           => $row['event'],
						'post_content' => wp_slash( onf_gallery_block( $old ) ),
					)
				);
				$row['upgraded'] = true;
			}
			continue;
		}
		$event_id = wp_insert_post(
			array(
				'post_type'    => 'onf_event',
				'post_status'  => 'publish',
				'post_title'   => $row['title'],
				'post_content' => wp_slash( onf_gallery_block( $row['photos'] ) ),
				'post_date'    => sprintf( '%04d-12-31 12:00:00', $row['year'] ),
				'meta_input'   => array(
					'status'          => 'closed',
					'_onf_no_series'  => 1,
					'_onf_photo_page' => $row['page'],
				),
			),
			true
		);
		if ( is_wp_error( $event_id ) ) {
			continue;
		}
		if ( $row['photos'] ) {
			set_post_thumbnail( $event_id, $row['photos'][0] );
		}
		$row['event'] = (int) $event_id;
		$from         = onf_redirect_path( (string) get_permalink( $row['page'] ) );
		if ( '' !== $from && ! in_array( $from, $known, true ) ) {
			$redirects .= ( '' !== trim( $redirects ) ? "\n" : '' ) . '/' . $from . '/ event:' . $row['title'];
			$known[]    = $from;
		}
	}
	unset( $row );
	$saved['redirects'] = $redirects;
	update_option( 'onf_settings', $saved );
	onf_flush_totals();
	return $rows;
}

function onf_render_photo_pages_tool() {
	$rows   = null;
	$commit = false;
	if ( isset( $_POST['onf_photo_mode'] ) && check_admin_referer( 'onf_photo_pages' ) ) {
		$commit = 'run' === $_POST['onf_photo_mode'];
		$rows   = onf_photo_pages_to_events( $commit );
	}
	echo '<hr><h2>' . esc_html__( 'Turn old photo pages into past events', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Each published page called "YYYY Photos" (2004 Photos, 2005 Photos …) becomes a published, Closed event with the same name: its photos as a gallery on the event page, the first photo as the card image, in no series and with no totals. Its old address goes to the event (added to Gifts → Settings → Old addresses). The old page itself is not changed. Safe to run again: pages that already have an event are skipped (an event still showing the first version’s stretched photos is switched to the photo grid).', 'onf-core' ) . '</p>';
	echo '<form method="post">';
	wp_nonce_field( 'onf_photo_pages' );
	echo '<button class="button" name="onf_photo_mode" value="dry">' . esc_html__( 'Dry run (changes nothing)', 'onf-core' ) . '</button> ';
	echo '<button class="button button-primary" name="onf_photo_mode" value="run">' . esc_html__( 'Create events', 'onf-core' ) . '</button>';
	echo '</form>';
	if ( null === $rows ) {
		return;
	}
	echo '<h3>' . esc_html( $commit ? __( 'Done', 'onf-core' ) : __( 'Dry run — nothing was changed', 'onf-core' ) ) . '</h3>';
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No published pages called "YYYY Photos" found.', 'onf-core' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped" style="max-width:700px"><thead><tr><th>' . esc_html__( 'Page', 'onf-core' ) . '</th><th>' . esc_html__( 'Photos', 'onf-core' ) . '</th><th>' . esc_html__( 'Event', 'onf-core' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $row ) {
		$event = $row['event'] ? '<a href="' . esc_url( get_edit_post_link( $row['event'] ) ) . '">' . esc_html( get_the_title( $row['event'] ) ) . '</a>' : esc_html__( '(will be created)', 'onf-core' );
		if ( ! empty( $row['upgraded'] ) ) {
			$event .= ' ' . esc_html__( '(switched to the photo grid)', 'onf-core' );
		} elseif ( $row['event'] && ! $commit && onf_photo_event_old_gallery( $row['event'] ) ) {
			$event .= ' ' . esc_html__( '(will switch to the photo grid)', 'onf-core' );
		}
		printf( '<tr><td><a href="%s">%s</a></td><td>%d</td><td>%s</td></tr>', esc_url( get_permalink( $row['page'] ) ), esc_html( $row['title'] ), count( $row['photos'] ), $event ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</tbody></table>';
}

/**
 * Pages and text that hold an event's old team lists: the event's own content (where old roster pages were
 * moved) and any page titled "<event> Rosters" (e.g. "2024 Duhadaway Cup Rosters").
 */
function onf_event_roster_sources( int $event ) {
	global $wpdb;
	$html  = (string) get_post_field( 'post_content', $event );
	$title = strtolower( get_the_title( $event ) );
	foreach ( $wpdb->get_results( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ('publish', 'draft', 'private') AND post_title LIKE '%Roster%'" ) as $page ) {
		if ( in_array( strtolower( trim( $page->post_title ) ), array( $title . ' rosters', $title . ' roster' ), true ) ) {
			$html .= "\n" . $page->post_content;
		}
	}
	return $html;
}

/**
 * Read "Team X" headings and the surnames under them, and match them to the event's players.
 *
 * @return array [ assign => player_id => team, unmatched => team => names[] ]
 */
function onf_teams_from_text( int $event, string $html ) {
	$text   = preg_replace( '#<br\s*/?>|</(p|h[1-6]|li|div|td|tr)>#i', "\n", $html );
	$text   = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
	$tokens = preg_split( '/\s*\n\s*|\s{2,}|\t+/u', $text, -1, PREG_SPLIT_NO_EMPTY );

	$players = array();
	foreach ( onf_get_event_entries( $event ) as $e ) {
		$words     = preg_split( '/\s+/', trim( preg_replace( '/\s+(jr\.?|sr\.?|ii|iii)$/i', '', $e->player_name ) ) );
		$players[] = array(
			'id'    => (int) $e->player_id,
			'full'  => strtolower( $e->player_name ),
			'last'  => strtolower( end( $words ) ),
			'first' => strtolower( substr( $words[0], 0, 1 ) ),
		);
	}
	$out  = array(
		'assign'    => array(),
		'unmatched' => array(),
	);
	$team = '';
	foreach ( $tokens as $token ) {
		$token = trim( preg_replace( '/^(team\s+)?captain:\s*/i', '', trim( $token ) ) );
		if ( '' === $token ) {
			continue;
		}
		if ( preg_match( '/^team\s+[a-z0-9]+(\s[a-z0-9]+)?$/i', $token ) ) {
			$team = ucwords( strtolower( $token ) );
			$team = preg_replace_callback( '/\b(usa|us)\b/i', static fn( $m ) => strtoupper( $m[1] ), $team );
			continue;
		}
		if ( '' === $team || preg_match( '/^(goalies?|skaters?|forwards?|defense(men)?|coach(es)?|tbd|captains?)$/i', $token ) ) {
			continue;
		}
		if ( str_word_count( $token ) > 3 || ! preg_match( '/^[\p{L}][\p{L}\.\'’\- ]*$/u', $token ) ) {
			$team = ''; // Ordinary text: the team list has ended.
			continue;
		}
		$t       = strtolower( rtrim( $token, '.' ) );
		$initial = '';
		if ( preg_match( '/^(.+?)\s+([a-z])\.?$/', $t, $m ) ) { // "Ingenito G."
			$t       = $m[1];
			$initial = $m[2];
		}
		$hits = array_filter( $players, static fn( $p ) => $p['full'] === $t || ( $p['last'] === $t && ( '' === $initial || $p['first'] === $initial ) ) );
		if ( 1 === count( $hits ) ) {
			$out['assign'][ reset( $hits )['id'] ] = $team;
		} else {
			$out['unmatched'][ $team ][] = $token . ( count( $hits ) > 1 ? ' (' . __( 'more than one player', 'onf-core' ) . ')' : '' );
		}
	}
	return $out;
}

/**
 * Fill empty roster teams from old team lists, for every event that has one.
 *
 * @return array event title => [ filled => n, unmatched => team => names[] ]
 */
function onf_fill_teams_from_rosters() {
	global $wpdb;
	$report = array();
	foreach ( get_posts( array( 'post_type' => 'onf_event', 'post_status' => array( 'publish', 'draft' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $event ) {
		$html = onf_event_roster_sources( (int) $event );
		if ( ! preg_match( '/team\s+[a-z0-9]+/i', $html ) ) {
			continue;
		}
		$found = onf_teams_from_text( (int) $event, $html );
		if ( ! $found['assign'] && ! $found['unmatched'] ) {
			continue;
		}
		$filled = 0;
		foreach ( $found['assign'] as $player => $team ) {
			$filled += (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . onf_entries_table() . " SET team = %s WHERE event_id = %d AND player_id = %d AND team = ''", $team, $event, $player ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$report[ get_the_title( $event ) ] = array(
			'filled'    => $filled,
			'unmatched' => $found['unmatched'],
		);
	}
	return $report;
}

function onf_render_fill_teams_tool() {
	$done   = null;
	$report = null;
	if ( isset( $_POST['onf_fill_teams'] ) && check_admin_referer( 'onf_fill_teams' ) ) {
		if ( 'rosters' === sanitize_key( wp_unslash( $_POST['onf_fill_teams'] ) ) ) {
			$report = onf_fill_teams_from_rosters();
		} else {
			$done = onf_fill_teams_from_categories();
		}
	}
	echo '<hr><h2>' . esc_html__( 'Fill teams', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'Puts players on their team in each event’s roster (the Team column), so the roster table shows one table per team. Only empty teams are filled; safe to run again.', 'onf-core' ) . '</p>';
	echo '<ul style="list-style:disc;margin-left:20px"><li>' . esc_html__( 'From old roster lists: internal events (Team USA vs Team Canada …) — reads the “Team …” lists on the event page and on pages called “<event> Rosters”, and matches the names to the event’s players.', 'onf-core' ) . '</li>';
	echo '<li>' . esc_html__( 'From GiveWP categories: an event that had one category per team (2022 Pre-Draft Showcase: Junior A and College Open).', 'onf-core' ) . '</li></ul>';
	if ( null !== $done ) {
		/* translators: %d: number of players */
		echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( '%d players given a team.', 'onf-core' ), $done ) ) . '</p></div>';
	}
	if ( null !== $report ) {
		echo '<div class="notice notice-success inline">';
		if ( ! $report ) {
			echo '<p>' . esc_html__( 'No old team lists found.', 'onf-core' ) . '</p>';
		}
		foreach ( $report as $title => $r ) {
			/* translators: 1: event, 2: number of players */
			echo '<p><strong>' . esc_html( $title ) . '</strong>: ' . esc_html( sprintf( _n( '%d player given a team', '%d players given a team', $r['filled'], 'onf-core' ), $r['filled'] ) );
			foreach ( $r['unmatched'] as $team => $names ) {
				/* translators: 1: team, 2: names */
				echo '<br>' . esc_html( sprintf( __( 'Not matched on %1$s: %2$s', 'onf-core' ), $team, implode( ', ', $names ) ) );
			}
			echo '</p>';
		}
		echo '</div>';
	}
	echo '<form method="post">';
	wp_nonce_field( 'onf_fill_teams' );
	echo '<button class="button" name="onf_fill_teams" value="rosters">' . esc_html__( 'Fill teams from old roster lists', 'onf-core' ) . '</button> ';
	echo '<button class="button" name="onf_fill_teams" value="categories">' . esc_html__( 'Fill teams from GiveWP categories', 'onf-core' ) . '</button></form>';
}
