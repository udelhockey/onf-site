<?php
/**
 * Giving reports by email (replaces GiveWP Email Reports).
 * - Any number of reports, each with its own recipients and schedule (daily, weekly on a weekday, monthly on a day).
 * - An hourly WP-Cron check sends each report once its time has passed, covering the period since the one before.
 * - Every report is logged in Gifts → Email log (type "report").
 * Settings live in the option `onf_reports` (not in onf_settings). Admin screen: includes/admin/reports.php.
 */

defined( 'ABSPATH' ) || exit;

const ONF_REPORTS_HOOK = 'onf_reports_tick';

function onf_report_frequencies() {
	return array(
		'daily'   => __( 'Daily', 'onf-core' ),
		'weekly'  => __( 'Weekly', 'onf-core' ),
		'monthly' => __( 'Monthly', 'onf-core' ),
	);
}

/**
 * One report with every key filled.
 */
function onf_report_normalize( array $r ) {
	$freq = array_key_exists( $r['frequency'] ?? '', onf_report_frequencies() ) ? $r['frequency'] : 'weekly';
	return array(
		'id'         => preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $r['id'] ?? '' ) ) ) ?: strtolower( wp_generate_password( 8, false ) ),
		'name'       => trim( (string) ( $r['name'] ?? '' ) ) !== '' ? trim( (string) $r['name'] ) : onf_report_frequencies()[ $freq ] . ' ' . __( 'giving report', 'onf-core' ),
		'enabled'    => ! empty( $r['enabled'] ),
		'recipients' => onf_report_parse_emails( $r['recipients'] ?? '' ),
		'frequency'  => $freq,
		'weekday'    => min( 6, max( 0, (int) ( $r['weekday'] ?? 2 ) ) ),
		'monthday'   => min( 28, max( 1, (int) ( $r['monthday'] ?? 1 ) ) ),
		'hour'       => min( 23, max( 0, (int) ( $r['hour'] ?? 16 ) ) ),
		'skip_empty' => ! empty( $r['skip_empty'] ),
		'attach_pdf' => ! empty( $r['attach_pdf'] ),
		'last_due'   => (int) ( $r['last_due'] ?? 0 ),
		'last_sent'  => (int) ( $r['last_sent'] ?? 0 ),
	);
}

/**
 * @param string|string[] $value
 * @return string[] Valid addresses, no duplicates.
 */
function onf_report_parse_emails( $value ) {
	$list = is_array( $value ) ? $value : preg_split( '/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
	return array_values( array_unique( array_filter( array_map( 'sanitize_email', $list ), 'is_email' ) ) );
}

/**
 * All reports. The first time, it sets up the two GiveWP had: weekly (Tuesday 4pm) and monthly (the 1st, 6am),
 * to the admin notification emails.
 *
 * @return array[]
 */
function onf_reports() {
	$saved = get_option( 'onf_reports', null );
	if ( null === $saved ) {
		$saved = array(
			array(
				'name'       => __( 'Weekly giving report', 'onf-core' ),
				'enabled'    => 1,
				'recipients' => onf_admin_emails(),
				'frequency'  => 'weekly',
				'weekday'    => 2,
				'hour'       => 16,
				'attach_pdf' => 0,
			),
			array(
				'name'       => __( 'Monthly giving report', 'onf-core' ),
				'enabled'    => 1,
				'recipients' => onf_admin_emails(),
				'frequency'  => 'monthly',
				'monthday'   => 1,
				'hour'       => 6,
				'attach_pdf' => 1,
			),
		);
		$saved = onf_reports_save( $saved );
	}
	return array_map( 'onf_report_normalize', (array) $saved );
}

/**
 * Save reports. A report whose schedule is new or changed starts from its latest past time, so saving never
 * sends anything straight away.
 *
 * @return array[] What was saved.
 */
function onf_reports_save( array $reports ) {
	$old = array();
	foreach ( (array) get_option( 'onf_reports', array() ) as $r ) {
		$r                 = onf_report_normalize( (array) $r );
		$old[ $r['id'] ] = $r;
	}
	$out = array();
	foreach ( $reports as $r ) {
		$r    = onf_report_normalize( (array) $r );
		$prev = $old[ $r['id'] ] ?? null;
		$same = $prev && $prev['frequency'] === $r['frequency'] && $prev['weekday'] === $r['weekday'] && $prev['monthday'] === $r['monthday'] && $prev['hour'] === $r['hour'];
		$r['last_due']  = $same ? $prev['last_due'] : onf_report_due( $r )->getTimestamp();
		$r['last_sent'] = $prev ? $prev['last_sent'] : 0;
		$out[]          = $r;
	}
	update_option( 'onf_reports', $out, false );
	return $out;
}

/**
 * The report's latest scheduled time at or before $ref (site time zone).
 */
function onf_report_due( array $r, ?DateTimeImmutable $ref = null ) {
	$ref  = $ref ? $ref : new DateTimeImmutable( 'now', wp_timezone() );
	$base = $ref->setTime( (int) $r['hour'], 0, 0 );
	if ( 'daily' === $r['frequency'] ) {
		return $base > $ref ? $base->modify( '-1 day' ) : $base;
	}
	if ( 'weekly' === $r['frequency'] ) {
		$back = ( (int) $ref->format( 'w' ) - (int) $r['weekday'] + 7 ) % 7;
		$due  = $base->modify( '-' . $back . ' days' );
		return $due > $ref ? $due->modify( '-7 days' ) : $due;
	}
	$due = $base->setDate( (int) $ref->format( 'Y' ), (int) $ref->format( 'n' ), (int) $r['monthday'] );
	return $due > $ref ? $due->modify( '-1 month' ) : $due;
}

/**
 * The scheduled time before $due: the start of the period that ends at $due.
 */
function onf_report_period_start( array $r, DateTimeImmutable $due ) {
	$step = array(
		'daily'   => '-1 day',
		'weekly'  => '-7 days',
		'monthly' => '-1 month',
	);
	return $due->modify( $step[ $r['frequency'] ] );
}

/**
 * The next time a report will go out.
 */
function onf_report_next( array $r ) {
	$step = array(
		'daily'   => '+1 day',
		'weekly'  => '+7 days',
		'monthly' => '+1 month',
	);
	$now = new DateTimeImmutable( 'now', wp_timezone() );
	$ref = $r['last_due'] > $now->getTimestamp() ? $now->setTimestamp( $r['last_due'] ) : $now;
	return onf_report_due( $r, $ref )->modify( $step[ $r['frequency'] ] );
}

// Hourly check. Scheduled on every load if missing (uploading a new zip doesn't re-run activation).
add_action(
	'init',
	static function () {
		if ( ! wp_next_scheduled( ONF_REPORTS_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', ONF_REPORTS_HOOK );
		}
	}
);

add_action( ONF_REPORTS_HOOK, 'onf_reports_run_due' );

/**
 * Send every enabled report whose time has passed. If several periods were missed (site asleep), only the
 * latest one is sent.
 *
 * @return string[] Names of the reports sent.
 */
function onf_reports_run_due( ?DateTimeImmutable $now = null ) {
	if ( get_transient( 'onf_reports_lock' ) ) {
		return array();
	}
	set_transient( 'onf_reports_lock', 1, 10 * MINUTE_IN_SECONDS );
	$now     = $now ? $now : new DateTimeImmutable( 'now', wp_timezone() );
	$reports = onf_reports();
	$sent    = array();
	$changed = false;
	foreach ( $reports as $i => $r ) {
		$due = onf_report_due( $r, $now );
		if ( $due->getTimestamp() <= $r['last_due'] ) {
			continue;
		}
		$reports[ $i ]['last_due'] = $due->getTimestamp();
		$changed                   = true;
		if ( ! $r['enabled'] || ! $r['recipients'] ) {
			continue;
		}
		// Mark it done before sending, so a slow send can't go out twice.
		update_option( 'onf_reports', $reports, false );
		if ( onf_report_send( $r, onf_report_period_start( $r, $due ), $due ) ) {
			$reports[ $i ]['last_sent'] = time();
			$sent[]                     = $r['name'];
		}
	}
	if ( $changed ) {
		update_option( 'onf_reports', $reports, false );
	}
	delete_transient( 'onf_reports_lock' );
	return $sent;
}

/**
 * Build and send one report for [$start, $end).
 *
 * @param string[]|null $to Override the recipients (e.g. "send a copy to me").
 * @return bool True if an email went out (or was logged as blocked on staging); false if skipped as empty.
 */
function onf_report_send( array $r, DateTimeImmutable $start, DateTimeImmutable $end, ?array $to = null ) {
	$data = onf_report_data( $start, $end );
	if ( $r['skip_empty'] && ! $data['count'] && ! $data['refunds'] && null === $to ) {
		return false;
	}
	$files = array();
	if ( $r['attach_pdf'] ) {
		$file = onf_report_pdf_file( (int) $end->modify( '-1 second' )->format( 'Y' ) );
		if ( $file ) {
			$files[] = $file;
		}
	}
	/* translators: 1: report name, 2: amount, 3: number of gifts, 4: date range */
	$subject = sprintf( _n( '%1$s: %2$s from %3$s gift (%4$s)', '%1$s: %2$s from %3$s gifts (%4$s)', $data['count'], 'onf-core' ), $r['name'], onf_money( $data['total'] ), number_format_i18n( $data['count'] ), onf_report_range_label( $start, $end ) );
	onf_send_email( $to ? $to : $r['recipients'], $subject, onf_report_html( $r, $data ), 'report', 0, $files );
	foreach ( $files as $file ) {
		wp_delete_file( $file );
		@rmdir( dirname( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
	return true;
}

/**
 * "Dec 1 – 7, 2026" for the period [$start, $end).
 */
function onf_report_range_label( DateTimeImmutable $start, DateTimeImmutable $end ) {
	// The period ends at the send time, so its last full day is the day before (a report sent Dec 1 covers Nov 1–30).
	$last = $end->modify( '-1 day' );
	if ( $last <= $start ) {
		return wp_date( 'M j, Y', $start->getTimestamp() );
	}
	$s = $start->getTimestamp();
	$l = $last->getTimestamp();
	if ( wp_date( 'Y', $s ) !== wp_date( 'Y', $l ) ) {
		return wp_date( 'M j, Y', $s ) . ' – ' . wp_date( 'M j, Y', $l );
	}
	if ( wp_date( 'n', $s ) !== wp_date( 'n', $l ) ) {
		return wp_date( 'M j', $s ) . ' – ' . wp_date( 'M j, Y', $l );
	}
	return wp_date( 'M j', $s ) . ' – ' . wp_date( 'j, Y', $l );
}

/**
 * Numbers for a period. Gift dates are stored in site time.
 *
 * @return array
 */
function onf_report_data( DateTimeImmutable $start, DateTimeImmutable $end ) {
	global $wpdb;
	$t    = onf_gifts_table();
	$s    = $start->format( 'Y-m-d H:i:s' );
	$e    = $end->format( 'Y-m-d H:i:s' );
	$span = $end->getTimestamp() - $start->getTimestamp();
	$ps   = $start->modify( '-' . $span . ' seconds' )->format( 'Y-m-d H:i:s' );

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only.
	$gifts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE type = 'donation' AND status IN ('completed','refunded') AND gift_date >= %s AND gift_date < %s ORDER BY gift_date ASC, id ASC", $s, $e ) );
	$prev  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS total FROM $t WHERE type = 'donation' AND status = 'completed' AND gift_date >= %s AND gift_date < %s", $ps, $s ) );
	$ytd   = (float) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(amount),0) FROM $t WHERE type = 'donation' AND status = 'completed' AND gift_date >= %s AND gift_date < %s", $end->modify( '-1 second' )->format( 'Y' ) . '-01-01 00:00:00', $e ) );
	// Earlier gifts refunded during this period.
	$refunds = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE type = 'donation' AND status = 'refunded' AND updated_at >= %s AND updated_at < %s AND gift_date < %s ORDER BY updated_at ASC", $s, $e, $s ) );
	$pending = $wpdb->get_row( "SELECT COUNT(*) AS n, COALESCE(SUM(amount),0) AS total FROM $t WHERE type = 'donation' AND status = 'pending'" );
	// phpcs:enable

	$total  = 0.0;
	$count  = 0;
	$donors = array();
	$where  = array();
	$people = array();
	foreach ( $gifts as $g ) {
		if ( 'completed' !== $g->status ) {
			continue;
		}
		$total += (float) $g->amount;
		++$count;
		$donors[ $g->donor_id ? 'd' . $g->donor_id : ( $g->donor_email ? strtolower( $g->donor_email ) : 'g' . $g->id ) ] = 1;
		if ( $g->event_id ) {
			$key   = 'e' . $g->event_id;
			$label = get_the_title( $g->event_id );
		} elseif ( $g->fund_id ) {
			$key   = 'f' . $g->fund_id;
			$label = get_the_title( $g->fund_id );
		} else {
			$key   = 'general';
			$label = __( 'General (no event or fund)', 'onf-core' );
		}
		$where[ $key ]          = $where[ $key ] ?? array( $label, 0.0, 0 );
		$where[ $key ][1]      += (float) $g->amount;
		$where[ $key ][2]      += 1;
		if ( $g->player_id ) {
			$people[ $g->player_id ]     = $people[ $g->player_id ] ?? array( get_the_title( $g->player_id ), 0.0, 0 );
			$people[ $g->player_id ][1] += (float) $g->amount;
			$people[ $g->player_id ][2] += 1;
		}
	}
	$by_total = static fn( $a, $b ) => $b[1] <=> $a[1];
	uasort( $where, $by_total );
	uasort( $people, $by_total );

	return array(
		'start'      => $start,
		'end'        => $end,
		'gifts'      => $gifts,
		'total'      => $total,
		'count'      => $count,
		'donors'     => count( $donors ),
		'prev_total' => (float) $prev->total,
		'prev_count' => (int) $prev->n,
		'ytd'        => $ytd,
		'refunds'    => $refunds,
		'pending'    => $pending,
		'where'      => $where,
		'people'     => $people,
		'campaigns'  => onf_report_campaigns(),
	);
}

/**
 * Open events and funds taking gifts, with what each has raised and its goal.
 *
 * @return array[] [ label, raised, goal, url ]
 */
function onf_report_campaigns() {
	$rows   = array();
	$events = get_posts(
		array(
			'post_type'      => 'onf_event',
			'post_status'    => array( 'publish', 'draft', 'future', 'private' ),
			'posts_per_page' => -1,
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				array(
					'key'     => 'status',
					'value'   => array( 'registration', 'fundraising' ),
					'compare' => 'IN',
				),
			),
		)
	);
	foreach ( $events as $ev ) {
		$rows[] = array( $ev->post_title, onf_sum( array( 'event_ids' => array( $ev->ID ) ) )['total'], (float) get_post_meta( $ev->ID, 'goal', true ), get_permalink( $ev ) );
	}
	$funds = get_posts(
		array(
			'post_type'      => 'onf_fund',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'meta_key'       => 'active', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	foreach ( $funds as $fund ) {
		$event  = function_exists( 'onf_series_current_event' ) ? onf_series_current_event( (int) get_post_meta( $fund->ID, 'series', true ) ) : 0;
		$filter = array_filter(
			array(
				'fund_ids'  => array( $fund->ID ),
				'event_ids' => $event ? array( $event ) : null,
			)
		);
		$label  = $event ? $fund->post_title . ' (' . get_the_title( $event ) . ')' : $fund->post_title;
		$rows[] = array( $label, onf_sum( $filter )['total'], (float) get_post_meta( $fund->ID, 'goal', true ), get_permalink( $fund ) );
	}
	return $rows;
}

/**
 * The report email body.
 */
function onf_report_html( array $r, array $d ) {
	$navy  = '#0C2A3B';
	$muted = '#6b7280';
	$th    = 'style="text-align:left;padding:6px 8px;border-bottom:2px solid ' . $navy . ';font-size:13px;color:' . $navy . '"';
	$thr   = 'style="text-align:right;padding:6px 8px;border-bottom:2px solid ' . $navy . ';font-size:13px;color:' . $navy . '"';
	$td    = 'style="padding:6px 8px;border-bottom:1px solid #e5e7eb;font-size:14px;vertical-align:top"';
	$tdr   = 'style="padding:6px 8px;border-bottom:1px solid #e5e7eb;font-size:14px;vertical-align:top;text-align:right;white-space:nowrap"';
	$tdd   = 'style="padding:6px 8px;border-bottom:1px solid #e5e7eb;font-size:14px;vertical-align:top;white-space:nowrap"';
	$h2    = 'style="font-size:17px;color:' . $navy . ';margin:28px 0 8px"';
	$table = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse">';

	$html  = '<h1 style="font-size:22px;color:' . $navy . ';margin:0 0 4px">' . esc_html( $r['name'] ) . '</h1>';
	$html .= '<p style="margin:0 0 20px;color:' . $muted . '">' . esc_html( onf_report_range_label( $d['start'], $d['end'] ) ) . '</p>';

	// Summary tiles.
	$change = '';
	if ( $d['prev_total'] > 0 ) {
		$pct = ( $d['total'] - $d['prev_total'] ) / $d['prev_total'] * 100;
		/* translators: 1: +/- percent, 2: previous total */
		$change = sprintf( __( '%1$s vs. %2$s the period before', 'onf-core' ), ( $pct >= 0 ? '+' : '−' ) . number_format_i18n( abs( $pct ) ) . '%', onf_money( $d['prev_total'] ) );
	} else {
		/* translators: %s: previous total */
		$change = sprintf( __( '%s the period before', 'onf-core' ), onf_money( $d['prev_total'] ) );
	}
	$year  = $d['end']->modify( '-1 second' )->format( 'Y' );
	$tiles = array(
		array( __( 'Raised', 'onf-core' ), onf_money( $d['total'] ), $change ),
		/* translators: %s: number of donors */
		array( __( 'Gifts', 'onf-core' ), number_format_i18n( $d['count'] ), sprintf( _n( '%s donor', '%s donors', $d['donors'], 'onf-core' ), number_format_i18n( $d['donors'] ) ) ),
		/* translators: %s: year */
		array( sprintf( __( '%s so far', 'onf-core' ), $year ), onf_money( $d['ytd'] ), '' ),
	);
	$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>';
	foreach ( $tiles as $tile ) {
		$html .= '<td width="33%" style="padding:12px;background:#f4f6f8;border-left:3px solid #6EC1E4;vertical-align:top">'
			. '<div style="font-size:12px;text-transform:uppercase;letter-spacing:.04em;color:' . $muted . '">' . esc_html( $tile[0] ) . '</div>'
			. '<div style="font-size:22px;font-weight:bold;color:' . $navy . '">' . esc_html( $tile[1] ) . '</div>'
			. ( $tile[2] ? '<div style="font-size:12px;color:' . $muted . '">' . esc_html( $tile[2] ) . '</div>' : '' )
			. '</td><td width="8"></td>';
	}
	$html .= '</tr></table>';

	if ( $d['where'] ) {
		$html .= '<h2 ' . $h2 . '>' . esc_html__( 'Where it went', 'onf-core' ) . '</h2>' . $table
			. '<tr><th ' . $th . '>' . esc_html__( 'Event / fund', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Gifts', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Raised', 'onf-core' ) . '</th></tr>';
		foreach ( $d['where'] as $row ) {
			$html .= '<tr><td ' . $td . '>' . esc_html( $row[0] ) . '</td><td ' . $tdr . '>' . esc_html( number_format_i18n( $row[2] ) ) . '</td><td ' . $tdr . '>' . esc_html( onf_money( $row[1] ) ) . '</td></tr>';
		}
		$html .= '</table>';
	}

	if ( $d['people'] ) {
		$top   = array_slice( $d['people'], 0, 10, true );
		$html .= '<h2 ' . $h2 . '>' . esc_html__( 'Top players this period', 'onf-core' ) . '</h2>' . $table
			. '<tr><th ' . $th . '>' . esc_html__( 'Player', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Gifts', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Raised', 'onf-core' ) . '</th></tr>';
		foreach ( $top as $row ) {
			$html .= '<tr><td ' . $td . '>' . esc_html( $row[0] ) . '</td><td ' . $tdr . '>' . esc_html( number_format_i18n( $row[2] ) ) . '</td><td ' . $tdr . '>' . esc_html( onf_money( $row[1] ) ) . '</td></tr>';
		}
		$html .= '</table>';
	}

	if ( $d['campaigns'] ) {
		$html .= '<h2 ' . $h2 . '>' . esc_html__( 'Open now: raised so far', 'onf-core' ) . '</h2>' . $table
			. '<tr><th ' . $th . '>' . esc_html__( 'Event / fund', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Raised', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Goal', 'onf-core' ) . '</th></tr>';
		foreach ( $d['campaigns'] as $row ) {
			$goal  = $row[2] > 0 ? onf_money( $row[2] ) . ' (' . number_format_i18n( min( 999, $row[1] / $row[2] * 100 ) ) . '%)' : '—';
			$html .= '<tr><td ' . $td . '><a href="' . esc_url( $row[3] ) . '" style="color:' . $navy . '">' . esc_html( $row[0] ) . '</a></td><td ' . $tdr . '>' . esc_html( onf_money( $row[1] ) ) . '</td><td ' . $tdr . '>' . esc_html( $goal ) . '</td></tr>';
		}
		$html .= '</table>';
	}

	$html .= '<h2 ' . $h2 . '>' . esc_html__( 'Gifts', 'onf-core' ) . '</h2>';
	if ( $d['gifts'] ) {
		$shown = array_slice( $d['gifts'], 0, 200 );
		$fmt   = $d['start']->format( 'Y' ) === $d['end']->modify( '-1 second' )->format( 'Y' ) ? 'M j' : 'M j, Y';
		$html .= $table . '<tr><th ' . $th . '>' . esc_html__( 'Date', 'onf-core' ) . '</th><th ' . $th . '>' . esc_html__( 'Donor', 'onf-core' ) . '</th><th ' . $th . '>' . esc_html__( 'For', 'onf-core' ) . '</th><th ' . $thr . '>' . esc_html__( 'Amount', 'onf-core' ) . '</th></tr>';
		foreach ( $shown as $g ) {
			$name = trim( $g->donor_first_name . ' ' . $g->donor_last_name );
			$name = '' !== $name ? $name : ( $g->donor_company ? $g->donor_company : __( '(no name)', 'onf-core' ) );
			$note = array();
			if ( $g->anonymous ) {
				$note[] = __( 'anonymous on the site', 'onf-core' );
			}
			if ( 'stripe' !== $g->source ) {
				$note[] = onf_gift_methods()[ $g->method ] ?? ( onf_gift_sources()[ $g->source ] ?? $g->source );
			}
			$amount = onf_money( $g->amount );
			if ( 'refunded' === $g->status ) {
				$amount = '<s>' . esc_html( $amount ) . '</s><br><span style="font-size:12px;color:#b91c1c">' . esc_html__( 'refunded', 'onf-core' ) . '</span>';
			} else {
				$amount = esc_html( $amount );
			}
			$html .= '<tr><td ' . $tdd . '>' . esc_html( mysql2date( $fmt, $g->gift_date ) ) . '</td>'
				. '<td ' . $td . '>' . esc_html( $name ) . ( $note ? '<br><span style="font-size:12px;color:' . $muted . '">' . esc_html( implode( ' · ', array_filter( $note ) ) ) . '</span>' : '' ) . '</td>'
				. '<td ' . $td . '>' . esc_html( onf_gift_for_label( $g ) ) . '</td>'
				. '<td ' . $tdr . '>' . $amount . '</td></tr>';
		}
		$html .= '</table>';
		if ( count( $d['gifts'] ) > count( $shown ) ) {
			/* translators: %s: number of gifts not listed */
			$html .= '<p style="color:' . $muted . ';font-size:13px">' . esc_html( sprintf( __( '…and %s more in Gifts → All gifts.', 'onf-core' ), number_format_i18n( count( $d['gifts'] ) - count( $shown ) ) ) ) . '</p>';
		}
	} else {
		$html .= '<p style="color:' . $muted . '">' . esc_html__( 'No gifts in this period.', 'onf-core' ) . '</p>';
	}

	if ( $d['refunds'] ) {
		$html .= '<h2 ' . $h2 . '>' . esc_html__( 'Earlier gifts refunded in this period', 'onf-core' ) . '</h2>' . $table;
		foreach ( $d['refunds'] as $g ) {
			$name  = trim( $g->donor_first_name . ' ' . $g->donor_last_name );
			$html .= '<tr><td ' . $td . '>' . esc_html( mysql2date( 'M j, Y', $g->gift_date ) ) . '</td><td ' . $td . '>' . esc_html( '' !== $name ? $name : __( '(no name)', 'onf-core' ) ) . '</td><td ' . $td . '>' . esc_html( onf_gift_for_label( $g ) ) . '</td><td ' . $tdr . '>' . esc_html( onf_money( $g->amount ) ) . '</td></tr>';
		}
		$html .= '</table>';
	}

	if ( (int) $d['pending']->n > 0 ) {
		/* translators: 1: number, 2: amount */
		$html .= '<p style="margin-top:20px">' . esc_html( sprintf( _n( '%1$s pending gift (%2$s) is waiting to be marked received.', '%1$s pending gifts (%2$s) are waiting to be marked received.', (int) $d['pending']->n, 'onf-core' ), number_format_i18n( (int) $d['pending']->n ), onf_money( $d['pending']->total ) ) ) . '</p>';
	}

	$html .= '<p style="margin-top:28px"><a href="' . esc_url( admin_url( 'admin.php?page=onf-gifts' ) ) . '" style="color:' . $navy . ';font-weight:bold">' . esc_html__( 'Open Gifts', 'onf-core' ) . '</a> · <a href="' . esc_url( admin_url( 'admin.php?page=onf-totals' ) ) . '" style="color:' . $navy . '">' . esc_html__( 'Totals', 'onf-core' ) . '</a></p>';
	$html .= '<p style="font-size:12px;color:' . $muted . '">' . esc_html__( 'Change who gets this report and how often in Gifts → Reports.', 'onf-core' ) . '</p>';

	return onf_email_html( $html );
}

/**
 * The Totals PDF (summary, series, funds, top fundraisers) for a year, written to a temp file.
 *
 * @return string Path, or '' if it couldn't be built.
 */
function onf_report_pdf_file( int $year ) {
	foreach ( array( 'includes/admin/totals.php', 'includes/admin/report.php' ) as $file ) {
		require_once ONF_CORE_DIR . $file;
	}
	if ( ! function_exists( 'onf_build_totals_report' ) ) {
		return '';
	}
	try {
		$pdf = onf_build_totals_report(
			array(
				'title'    => __( 'Fundraising Report', 'onf-core' ),
				'subtitle' => '',
				'from'     => $year,
				'to'       => $year,
				'sections' => array( 'summary', 'series', 'funds', 'players' ),
				'series'   => array(),
				'top'      => 10,
				'scope'    => 'all',
			)
		);
	} catch ( Throwable $e ) {
		return '';
	}
	$dir = trailingslashit( get_temp_dir() ) . 'onf-report-' . strtolower( wp_generate_password( 8, false ) );
	if ( ! wp_mkdir_p( $dir ) ) {
		return '';
	}
	$path = $dir . '/ONF-Fundraising-Report-' . $year . '.pdf';
	return false !== file_put_contents( $path, $pdf ) ? $path : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
}
