<?php
/**
 * Import gifts from a GiveWP donations CSV export (Bob, 2026-12-08).
 *
 * Why: staging is being pushed to live (SiteGround "push to live"), which replaces live's database. The
 * donations made on live after staging was copied (2026 DuHadaway Cup etc.) exist only in live's GiveWP, so
 * they come over as a CSV (GiveWP → Donations → Tools → Export) and are added here before the push.
 *
 * Two steps: upload → preview (each gift matched to a player by the GiveWP form's title, and to an event;
 * both can be changed) → import. Gifts already imported (same GiveWP donation ID) are skipped, test-mode and
 * unfinished donations are left out. Imported gifts are marked as GiveWP imports, like Import from GiveWP.
 *
 * @package ONF_Core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Which CSV column holds what: header text → our field (first match wins).
 */
function onf_csv_column_map( array $headers ) {
	$rules = array(
		'givewp_id'   => '/^(donation|payment)\s*id$|^id$/',
		'number'      => '/^(donation|payment)\s*number$/',
		'amount'      => '/^(donation\s*)?(total|amount)$|^donation\s*total/',
		'status'      => '/^(donation\s*)?status$/',
		'mode'        => '/^(payment\s*)?mode$|test\s*mode/',
		'date'        => '/^(donation\s*)?date$|^date\s*created/',
		'time'        => '/^(donation\s*)?time$/',
		'form_id'     => '/^(donation\s*)?form\s*id$/',
		'form_title'  => '/^(donation\s*)?form(\s*(title|name))?$/',
		'first'       => '/^first\s*name$/',
		'last'        => '/^last\s*name$/',
		'email'       => '/^(donor\s*)?e-?mail(\s*address)?$/',
		'company'     => '/^company(\s*name)?$/',
		'comment'     => '/comment|message/',
		'anonymous'   => '/anonymous/',
		'gateway'     => '/gateway/',
		'transaction' => '/transaction/',
		'phone'       => '/phone/',
		'address1'    => '/^address(\s*(1|line\s*1))?$/',
		'address2'    => '/^address\s*(2|line\s*2)$/',
		'city'        => '/^city$/',
		'state'       => '/^state|province/',
		'zip'         => '/^zip|postal/',
	);
	$map = array();
	foreach ( $headers as $i => $header ) {
		$h = strtolower( trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $header ), " \t\"'" ) ); // A byte-order mark makes the first header keep its quotes.
		foreach ( $rules as $field => $re ) {
			if ( ! isset( $map[ $field ] ) && preg_match( $re, $h ) ) {
				$map[ $field ] = $i;
				break;
			}
		}
	}
	return $map;
}

/**
 * Read the uploaded CSV into rows of our fields.
 *
 * @return array|WP_Error [ rows => array[], map => field => column, headers => string[] ]
 */
function onf_csv_read( string $path ) {
	$fh = fopen( $path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
	if ( ! $fh ) {
		return new WP_Error( 'onf_csv', __( 'Could not read the file.', 'onf-core' ) );
	}
	$headers = fgetcsv( $fh, 0, ',', '"', '\\' );
	if ( ! $headers ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return new WP_Error( 'onf_csv', __( 'The file is empty.', 'onf-core' ) );
	}
	$map     = onf_csv_column_map( $headers );
	$missing = array_diff( array( 'givewp_id', 'amount', 'date', 'form_title' ), array_keys( $map ) );
	if ( $missing ) {
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		/* translators: %s: list of columns */
		return new WP_Error( 'onf_csv', sprintf( __( 'The export is missing these columns: %s. In GiveWP’s export, tick Donation ID, Donation Total, Donation Date, Form Title (and the donor columns).', 'onf-core' ), implode( ', ', $missing ) ) );
	}
	$rows = array();
	while ( false !== ( $line = fgetcsv( $fh, 0, ',', '"', '\\' ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		if ( array( null ) === $line ) {
			continue;
		}
		$row = array();
		foreach ( $map as $field => $i ) {
			$row[ $field ] = trim( (string) ( $line[ $i ] ?? '' ) );
		}
		$rows[] = $row;
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
	return array(
		'rows'    => $rows,
		'map'     => $map,
		'headers' => $headers,
	);
}

/**
 * A CSV row as a gift: amount, date, status, and whether it is left out (and why).
 */
function onf_csv_row_gift( array $row ) {
	$amount = (float) preg_replace( '/[^0-9.\-]/', '', str_replace( ',', '', $row['amount'] ?? '' ) );
	$status = strtolower( $row['status'] ?? 'complete' );
	$mode   = strtolower( $row['mode'] ?? 'live' );
	$time   = strtotime( trim( ( $row['date'] ?? '' ) . ' ' . ( $row['time'] ?? '' ) ) );
	$skip   = '';
	if ( '' !== $mode && ( str_contains( $mode, 'test' ) || in_array( $mode, array( 'yes', '1', 'true' ), true ) ) ) {
		$skip = __( 'test mode', 'onf-core' );
	} elseif ( '' !== $status && ! preg_match( '/^(complete|completed|publish|refunded)$/', $status ) ) {
		/* translators: %s: GiveWP status */
		$skip = sprintf( __( 'status “%s”', 'onf-core' ), $row['status'] );
	} elseif ( $amount <= 0 ) {
		$skip = __( 'no amount', 'onf-core' );
	} elseif ( ! $time ) {
		$skip = __( 'date not understood', 'onf-core' );
	}
	return array(
		'amount' => $amount,
		'date'   => $time ? gmdate( 'Y-m-d H:i:s', $time ) : '',
		'status' => 'refunded' === $status ? 'refunded' : 'completed',
		'skip'   => $skip,
	);
}

/**
 * Player whose name matches the GiveWP form title (nicknames count: Mike = Michael), else 0.
 */
function onf_csv_match_player( string $form_title ) {
	static $keys = null;
	if ( null === $keys ) {
		$keys = array();
		foreach ( get_posts( array( 'post_type' => 'player', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
			$keys[ onf_registration_name_key( get_the_title( $id ) ) ][] = (int) $id;
		}
	}
	$found = $keys[ onf_registration_name_key( $form_title ) ] ?? array();
	return 1 === count( $found ) ? $found[0] : 0;
}

/**
 * Import the previewed rows with the chosen player / event for each.
 *
 * @param array $rows    Rows from the CSV.
 * @param array $choices index => [ player, event ].
 * @return array [ imported, skipped, total, per_player => name => amount ]
 */
function onf_csv_import_rows( array $rows, array $choices ) {
	global $wpdb;
	$out = array(
		'imported'   => 0,
		'skipped'    => 0,
		'total'      => 0.0,
		'per_player' => array(),
	);
	foreach ( $rows as $i => $row ) {
		$gift   = onf_csv_row_gift( $row );
		$id     = absint( $row['givewp_id'] ?? 0 );
		$player = absint( $choices[ $i ]['player'] ?? 0 );
		$event  = absint( $choices[ $i ]['event'] ?? 0 );
		if ( '' !== $gift['skip'] || ! $id || $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . onf_gifts_table() . ' WHERE givewp_id = %d', $id ) ) ) {
			++$out['skipped'];
			continue;
		}
		$anon    = strtolower( $row['anonymous'] ?? '' );
		$gift_id = onf_insert_gift(
			array(
				'amount'           => $gift['amount'],
				'player_id'        => 'player' === get_post_type( $player ) ? $player : 0,
				'event_id'         => 'onf_event' === get_post_type( $event ) ? $event : 0,
				'fund_id'          => 0,
				'donor_first_name' => $row['first'] ?? '',
				'donor_last_name'  => $row['last'] ?? '',
				'donor_email'      => $row['email'] ?? '',
				'donor_company'    => $row['company'] ?? '',
				'anonymous'        => in_array( $anon, array( 'yes', '1', 'true', 'anonymous' ), true ),
				'message'          => $row['comment'] ?? '',
				'source'           => 'givewp_import',
				'method'           => function_exists( 'onf_import_method' ) ? onf_import_method( strtolower( $row['gateway'] ?? '' ) ) : '',
				'reference'        => $row['transaction'] ?? '',
				'givewp_id'        => $id,
				'receipt_number'   => preg_match( '/^\d{2}-\d+$/', $row['number'] ?? '' ) ? $row['number'] : '',
				'status'           => $gift['status'],
				'gift_date'        => $gift['date'],
				'donor_details'    => array(
					'phone'    => $row['phone'] ?? '',
					'address1' => $row['address1'] ?? '',
					'address2' => $row['address2'] ?? '',
					'city'     => $row['city'] ?? '',
					'state'    => $row['state'] ?? '',
					'zip'      => $row['zip'] ?? '',
				),
			)
		);
		if ( is_wp_error( $gift_id ) ) {
			++$out['skipped'];
			continue;
		}
		++$out['imported'];
		if ( 'completed' === $gift['status'] ) {
			$out['total'] += $gift['amount'];
			$name = $player ? get_the_title( $player ) : __( '(no player)', 'onf-core' );
			$out['per_player'][ $name ] = ( $out['per_player'][ $name ] ?? 0 ) + $gift['amount'];
		}
		if ( $player && $event ) {
			onf_add_entry( $player, $event, array( 'status' => 'import' ) );
		}
	}
	onf_flush_totals();
	return $out;
}

/**
 * Indexes of the rows that would be imported (not already here, not left out).
 *
 * @return int[]
 */
function onf_csv_importable_rows( array $rows ) {
	global $wpdb;
	$out = array();
	foreach ( $rows as $i => $row ) {
		$id = absint( $row['givewp_id'] ?? 0 );
		if ( $id && '' === onf_csv_row_gift( $row )['skip'] && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . onf_gifts_table() . ' WHERE givewp_id = %d', $id ) ) ) {
			$out[] = $i;
		}
	}
	return $out;
}

function onf_render_csv_import_tool() {
	$key    = 'onf_csv_import_' . get_current_user_id();
	$error  = '';
	$result = null;
	if ( isset( $_POST['onf_csv_step'] ) && check_admin_referer( 'onf_csv_import' ) ) {
		$step = sanitize_key( wp_unslash( $_POST['onf_csv_step'] ) );
		if ( 'upload' === $step ) {
			$file = $_FILES['onf_csv_file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file( $file['tmp_name'] ) ) {
				$error = __( 'Choose the CSV file first.', 'onf-core' );
			} else {
				$read = onf_csv_read( $file['tmp_name'] );
				if ( is_wp_error( $read ) ) {
					$error = $read->get_error_message();
				} else {
					set_transient( $key, $read['rows'], HOUR_IN_SECONDS );
				}
			}
		} elseif ( 'import' === $step ) {
			$rows = get_transient( $key );
			if ( ! is_array( $rows ) ) {
				$error = __( 'The upload expired — upload the CSV again.', 'onf-core' );
			} else {
				$choices = isset( $_POST['onf_csv'] ) ? map_deep( wp_unslash( (array) $_POST['onf_csv'] ), 'absint' ) : array();
				// Every row that would be imported must have its player/event choice; if the form was cut off, import nothing.
				$missing = array_diff( onf_csv_importable_rows( $rows ), array_keys( $choices ) );
				if ( $missing ) {
					$error = __( 'The form came back incomplete, so nothing was imported. Upload the CSV again.', 'onf-core' );
				} else {
					$result = onf_csv_import_rows( $rows, $choices );
					delete_transient( $key );
				}
			}
		} elseif ( 'cancel' === $step ) {
			delete_transient( $key );
		}
	}
	$rows = get_transient( $key );

	echo '<hr><h2 id="onf-csv-import">' . esc_html__( 'Import gifts from a GiveWP CSV', 'onf-core' ) . '</h2>';
	echo '<p>' . esc_html__( 'For donations that are only in another site’s GiveWP (e.g. live gifts made after staging was copied). On that site: Donations → Tools → Export → Donations, tick Donation ID, Donation Number, Donation Total, Donation Status, Payment Mode, Donation Date, Donation Time, Form ID, Form Title, donor name, email, company, address, comment and Anonymous, and download the CSV. Upload it here, check each gift’s player and event, then import. Gifts already here (same Donation ID) are skipped; test-mode and unfinished donations are left out.', 'onf-core' ) . '</p>';
	if ( $error ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $error ) . '</p></div>';
	}
	if ( $result ) {
		/* translators: 1: imported, 2: total, 3: skipped */
		echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( __( 'Imported %1$d gifts (%2$s completed); skipped %3$d.', 'onf-core' ), $result['imported'], onf_display_money( $result['total'], false ), $result['skipped'] ) ) . '</p></div>';
		if ( $result['per_player'] ) {
			ksort( $result['per_player'] );
			echo '<table class="widefat striped" style="max-width:480px"><thead><tr><th>' . esc_html__( 'Player', 'onf-core' ) . '</th><th>' . esc_html__( 'Imported', 'onf-core' ) . '</th></tr></thead><tbody>';
			foreach ( $result['per_player'] as $name => $amount ) {
				echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( onf_display_money( $amount, false ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	if ( ! is_array( $rows ) ) {
		echo '<form method="post" enctype="multipart/form-data" action="#onf-csv-import">';
		wp_nonce_field( 'onf_csv_import' );
		echo '<input type="file" name="onf_csv_file" accept=".csv,text/csv"> ';
		echo '<button class="button" name="onf_csv_step" value="upload">' . esc_html__( 'Upload and preview (changes nothing)', 'onf-core' ) . '</button></form>';
		return;
	}

	// Preview.
	global $wpdb;
	$players = get_posts( array( 'post_type' => 'player', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
	$events  = get_posts( array( 'post_type' => 'onf_event', 'post_status' => array( 'publish', 'draft', 'private' ), 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'DESC' ) );
	$default = absint( $_GET['onf_csv_event'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$count   = 0;
	$total   = 0.0;
	$n_have  = 0;
	$n_left  = 0;

	echo '<form method="post" action="#onf-csv-import">';
	wp_nonce_field( 'onf_csv_import' );
	echo '<p><label>' . esc_html__( 'Set every event to:', 'onf-core' ) . ' <select id="onf-csv-all-events"><option value="">—</option>';
	foreach ( $events as $e ) {
		printf( '<option value="%d">%s</option>', (int) $e->ID, esc_html( $e->post_title ) );
	}
	echo '</select></label> <span class="description">' . esc_html__( 'then change single rows (e.g. a late gift to an earlier event).', 'onf-core' ) . '</span></p>';
	echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'GiveWP #', 'onf-core' ) . '</th><th>' . esc_html__( 'Date', 'onf-core' ) . '</th><th>' . esc_html__( 'Amount', 'onf-core' ) . '</th><th>' . esc_html__( 'Donor', 'onf-core' ) . '</th><th>' . esc_html__( 'GiveWP form', 'onf-core' ) . '</th><th>' . esc_html__( 'Player', 'onf-core' ) . '</th><th>' . esc_html__( 'Event', 'onf-core' ) . '</th><th>' . esc_html__( 'Note', 'onf-core' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $i => $row ) {
		$gift   = onf_csv_row_gift( $row );
		$id     = absint( $row['givewp_id'] ?? 0 );
		$have   = $id && $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . onf_gifts_table() . ' WHERE givewp_id = %d', $id ) );
		// Only rows that would be imported get a row (and dropdowns): a full export has ~2,000 rows, and a dropdown
		// pair on each would go past PHP's max_input_vars and cut the form off.
		if ( $have || ! $id ) {
			++$n_have;
			continue;
		}
		if ( '' !== $gift['skip'] ) {
			++$n_left;
			continue;
		}
		$note   = '';
		$player = onf_csv_match_player( $row['form_title'] ?? '' );
		if ( '' === $note && ! $player ) {
			$note = __( 'no player matched — pick one', 'onf-core' );
		}
		if ( ! $have && '' === $gift['skip'] && 'completed' === $gift['status'] ) {
			++$count;
			$total += $gift['amount'];
		}
		$donor = trim( ( $row['first'] ?? '' ) . ' ' . ( $row['last'] ?? '' ) );
		echo '<tr><td>' . esc_html( (string) $id ) . '</td><td>' . esc_html( $gift['date'] ? substr( $gift['date'], 0, 10 ) : ( $row['date'] ?? '' ) ) . '</td><td>' . esc_html( onf_display_money( $gift['amount'], false ) ) . ( 'refunded' === $gift['status'] ? ' ' . esc_html__( '(refunded)', 'onf-core' ) : '' ) . '</td><td>' . esc_html( $donor ) . '</td>';
		echo '<td>' . esc_html( trim( ( $row['form_id'] ?? '' ) . ' ' . ( $row['form_title'] ?? '' ) ) ) . '</td>';
		echo '<td><select name="onf_csv[' . (int) $i . '][player]"><option value="0">' . esc_html__( '— none —', 'onf-core' ) . '</option>';
		foreach ( $players as $p ) {
			printf( '<option value="%d"%s>%s</option>', (int) $p->ID, selected( $player, $p->ID, false ), esc_html( $p->post_title . ( 'publish' !== $p->post_status ? ' (' . $p->post_status . ')' : '' ) ) );
		}
		echo '</select></td><td><select class="onf-csv-event" name="onf_csv[' . (int) $i . '][event]"><option value="0">' . esc_html__( '— none —', 'onf-core' ) . '</option>';
		foreach ( $events as $e ) {
			printf( '<option value="%d"%s>%s</option>', (int) $e->ID, selected( $default, $e->ID, false ), esc_html( $e->post_title ) );
		}
		echo '</select></td><td>' . esc_html( $note ) . '</td></tr>';
	}
	echo '</tbody></table>';
	/* translators: 1: rows already here, 2: rows left out */
	echo '<p class="description">' . esc_html( sprintf( __( 'Not listed: %1$d donations already here (skipped) and %2$d left out (test mode or not completed).', 'onf-core' ), $n_have, $n_left ) ) . '</p>';
	/* translators: 1: number of gifts, 2: total */
	echo '<p><strong>' . esc_html( sprintf( __( 'Ready to import: %1$d completed gifts, %2$s.', 'onf-core' ), $count, onf_display_money( $total, false ) ) ) . '</strong></p>';
	echo '<p><button class="button button-primary" name="onf_csv_step" value="import" onclick="return confirm(\'' . esc_js( __( 'Import these gifts?', 'onf-core' ) ) . '\');">' . esc_html__( 'Import gifts', 'onf-core' ) . '</button> ';
	echo '<button class="button" name="onf_csv_step" value="cancel">' . esc_html__( 'Cancel', 'onf-core' ) . '</button></p></form>';
	echo "<script>document.getElementById('onf-csv-all-events').addEventListener('change',function(){var v=this.value;if(!v)return;document.querySelectorAll('.onf-csv-event').forEach(function(s){s.value=v;});});</script>";
}
