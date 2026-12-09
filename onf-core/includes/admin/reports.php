<?php
/**
 * Gifts → Reports: choose who gets the giving reports and how often. Preview, or send a copy now.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	static function () {
		add_submenu_page( 'onf-gifts', __( 'Giving reports', 'onf-core' ), __( 'Reports', 'onf-core' ), ONF_GIFTS_CAP, 'onf-reports', 'onf_render_reports_page' );
	},
	12
);

function onf_render_reports_page() {
	$reports  = onf_reports();
	$weekdays = array();
	for ( $i = 0; $i < 7; $i++ ) {
		$weekdays[ $i ] = date_i18n( 'l', strtotime( 'Sunday +' . $i . ' days' ) );
	}
	$msg = isset( $_GET['onf_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['onf_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Giving reports', 'onf-core' ); ?></h1>
		<p><?php esc_html_e( 'Each report emails a summary of the gifts since the last one: total raised compared with the period before, where it went, top players, open events and funds against their goals, and every gift. Add as many reports as you like, each with its own people and schedule.', 'onf-core' ); ?></p>
		<?php if ( '' !== $msg ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! wp_next_scheduled( ONF_REPORTS_HOOK ) ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'The hourly report check is not scheduled yet; it schedules itself on the next page load.', 'onf-core' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="onf_save_reports">
			<?php wp_nonce_field( 'onf_save_reports' ); ?>
			<?php
			$rows   = $reports;
			$rows[] = null; // Blank box for a new report.
			foreach ( $rows as $i => $r ) :
				$is_new = null === $r;
				$r      = $is_new ? onf_report_normalize(
					array(
						'id'        => 'new',
						'name'      => '',
						'enabled'   => 1,
						'frequency' => 'weekly',
						'weekday'   => 1,
						'hour'      => 8,
					)
				) : $r;
				$key    = 'reports[' . $i . ']';
				?>
				<div class="card" style="max-width:820px;margin-bottom:16px">
					<h2 style="margin-top:8px"><?php echo esc_html( $is_new ? __( 'Add a report', 'onf-core' ) : $r['name'] ); ?></h2>
					<?php if ( $is_new ) : ?>
						<p class="description"><?php esc_html_e( 'Fill in at least one email address to add it.', 'onf-core' ); ?></p>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>[new]" value="1">
					<?php else : ?>
						<input type="hidden" name="<?php echo esc_attr( $key ); ?>[id]" value="<?php echo esc_attr( $r['id'] ); ?>">
						<p>
							<?php if ( $r['enabled'] && $r['recipients'] ) : ?>
								<?php /* translators: %s: date and time */ ?>
								<strong><?php echo esc_html( sprintf( __( 'Next: %s', 'onf-core' ), wp_date( 'D M j, Y g:ia', onf_report_next( $r )->getTimestamp() ) ) ); ?></strong>
							<?php else : ?>
								<strong><?php esc_html_e( 'Off', 'onf-core' ); ?></strong>
							<?php endif; ?>
							<?php if ( $r['last_sent'] ) : ?>
								<?php /* translators: %s: date and time */ ?>
								· <?php echo esc_html( sprintf( __( 'last sent %s', 'onf-core' ), wp_date( 'M j, Y g:ia', $r['last_sent'] ) ) ); ?>
							<?php endif; ?>
						</p>
					<?php endif; ?>
					<table class="form-table" role="presentation">
						<tr><th><label for="onf-r<?php echo (int) $i; ?>-name"><?php esc_html_e( 'Name', 'onf-core' ); ?></label></th>
							<td><input type="text" id="onf-r<?php echo (int) $i; ?>-name" name="<?php echo esc_attr( $key ); ?>[name]" value="<?php echo esc_attr( $is_new ? '' : $r['name'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Weekly giving report', 'onf-core' ); ?>">
							<label style="margin-left:12px"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[enabled]" value="1" <?php checked( $r['enabled'] ); ?>> <?php esc_html_e( 'On', 'onf-core' ); ?></label></td></tr>
						<tr><th><label for="onf-r<?php echo (int) $i; ?>-to"><?php esc_html_e( 'Send to', 'onf-core' ); ?></label></th>
							<td><textarea id="onf-r<?php echo (int) $i; ?>-to" name="<?php echo esc_attr( $key ); ?>[recipients]" rows="3" class="regular-text"><?php echo esc_textarea( implode( "\n", $r['recipients'] ) ); ?></textarea>
							<p class="description"><?php esc_html_e( 'One email address per line.', 'onf-core' ); ?></p></td></tr>
						<tr><th><?php esc_html_e( 'How often', 'onf-core' ); ?></th>
							<td class="onf-report-when">
								<select name="<?php echo esc_attr( $key ); ?>[frequency]" class="onf-report-freq" aria-label="<?php esc_attr_e( 'How often', 'onf-core' ); ?>">
									<?php foreach ( onf_report_frequencies() as $value => $label ) : ?>
										<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $r['frequency'], $value ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
								<span class="onf-report-weekly"><?php esc_html_e( 'on', 'onf-core' ); ?>
									<select name="<?php echo esc_attr( $key ); ?>[weekday]" aria-label="<?php esc_attr_e( 'Day of the week', 'onf-core' ); ?>">
										<?php foreach ( $weekdays as $value => $label ) : ?>
											<option value="<?php echo (int) $value; ?>" <?php selected( $r['weekday'], $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</span>
								<span class="onf-report-monthly"><?php esc_html_e( 'on the', 'onf-core' ); ?>
									<select name="<?php echo esc_attr( $key ); ?>[monthday]" aria-label="<?php esc_attr_e( 'Day of the month', 'onf-core' ); ?>">
										<?php for ( $d = 1; $d <= 28; $d++ ) : ?>
											<option value="<?php echo (int) $d; ?>" <?php selected( $r['monthday'], $d ); ?>><?php echo esc_html( onf_report_ordinal( $d ) ); ?></option>
										<?php endfor; ?>
									</select>
								</span>
								<?php esc_html_e( 'at', 'onf-core' ); ?>
								<select name="<?php echo esc_attr( $key ); ?>[hour]" aria-label="<?php esc_attr_e( 'Time', 'onf-core' ); ?>">
									<?php for ( $h = 0; $h < 24; $h++ ) : ?>
										<option value="<?php echo (int) $h; ?>" <?php selected( $r['hour'], $h ); ?>><?php echo esc_html( gmdate( 'g:00 a', $h * HOUR_IN_SECONDS ) ); ?></option>
									<?php endfor; ?>
								</select>
								<p class="description onf-report-help"><?php esc_html_e( 'Covers the time since the report before: a weekly report covers the 7 days before it goes out; a monthly one covers the month before.', 'onf-core' ); ?></p>
							</td></tr>
						<tr><th><?php esc_html_e( 'Options', 'onf-core' ); ?></th>
							<td>
								<label style="display:block;margin-bottom:4px"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[skip_empty]" value="1" <?php checked( $r['skip_empty'] ); ?>> <?php esc_html_e( 'Don’t send when there were no gifts', 'onf-core' ); ?></label>
								<label style="display:block"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[attach_pdf]" value="1" <?php checked( $r['attach_pdf'] ); ?>> <?php esc_html_e( 'Attach the Totals PDF for the year', 'onf-core' ); ?></label>
								<?php if ( ! $is_new ) : ?>
									<label style="display:block;margin-top:12px;color:#b32d2e"><input type="checkbox" name="<?php echo esc_attr( $key ); ?>[delete]" value="1"> <?php esc_html_e( 'Delete this report', 'onf-core' ); ?></label>
								<?php endif; ?>
							</td></tr>
					</table>
					<?php if ( ! $is_new ) : ?>
						<p>
							<a class="button" target="_blank" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=onf_report_preview&id=' . $r['id'] ), 'onf_report_' . $r['id'] ) ); ?>"><?php esc_html_e( 'Preview the latest one', 'onf-core' ); ?></a>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=onf_report_send&to=me&id=' . $r['id'] ), 'onf_report_' . $r['id'] ) ); ?>"><?php esc_html_e( 'Email the latest one to me', 'onf-core' ); ?></a>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=onf_report_send&to=all&id=' . $r['id'] ), 'onf_report_' . $r['id'] ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Email the latest report to everyone on this list now?', 'onf-core' ) ); ?>');"><?php esc_html_e( 'Email it to the list now', 'onf-core' ); ?></a>
						</p>
						<p class="description"><?php esc_html_e( '“The latest one” is the period that ended at the last scheduled time. Sending it by hand doesn’t change the schedule. Save any changes first.', 'onf-core' ); ?></p>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php submit_button( __( 'Save reports', 'onf-core' ) ); ?>
		</form>
	</div>
	<script>
	document.querySelectorAll( '.onf-report-when' ).forEach( function ( cell ) {
		var freq = cell.querySelector( '.onf-report-freq' );
		function show() {
			cell.querySelector( '.onf-report-weekly' ).style.display = 'weekly' === freq.value ? '' : 'none';
			cell.querySelector( '.onf-report-monthly' ).style.display = 'monthly' === freq.value ? '' : 'none';
		}
		freq.addEventListener( 'change', show );
		show();
	} );
	</script>
	<?php
}

/**
 * 1st, 2nd, 3rd, 4th … 28th.
 */
function onf_report_ordinal( int $n ) {
	$suffix = 'th';
	if ( $n % 100 < 11 || $n % 100 > 13 ) {
		$suffix = array( 1 => 'st', 2 => 'nd', 3 => 'rd' )[ $n % 10 ] ?? 'th';
	}
	return $n . $suffix;
}

add_action(
	'admin_post_onf_save_reports',
	static function () {
		if ( ! current_user_can( ONF_GIFTS_CAP ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'onf-core' ) );
		}
		check_admin_referer( 'onf_save_reports' );
		$in  = (array) ( wp_unslash( $_POST['reports'] ?? array() ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitized in onf_report_normalize().
		$out = array();
		foreach ( $in as $row ) {
			$row = (array) $row;
			if ( ! empty( $row['delete'] ) ) {
				continue;
			}
			if ( ! empty( $row['new'] ) ) {
				if ( ! onf_report_parse_emails( $row['recipients'] ?? '' ) ) {
					continue;
				}
				unset( $row['id'] );
			}
			$row['name'] = sanitize_text_field( $row['name'] ?? '' );
			$out[]       = $row;
		}
		onf_reports_save( $out );
		wp_safe_redirect( add_query_arg( 'onf_msg', rawurlencode( __( 'Reports saved.', 'onf-core' ) ), admin_url( 'admin.php?page=onf-reports' ) ) );
		exit;
	}
);

/**
 * The report with this id, after the permission and nonce checks.
 */
function onf_report_from_request() {
	if ( ! current_user_can( ONF_GIFTS_CAP ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'onf-core' ) );
	}
	$id = sanitize_key( wp_unslash( $_GET['id'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked next.
	check_admin_referer( 'onf_report_' . $id );
	foreach ( onf_reports() as $r ) {
		if ( $r['id'] === $id ) {
			return $r;
		}
	}
	wp_die( esc_html__( 'That report no longer exists.', 'onf-core' ) );
}

add_action(
	'admin_post_onf_report_preview',
	static function () {
		$r   = onf_report_from_request();
		$end = onf_report_due( $r );
		nocache_headers();
		echo onf_report_html( $r, onf_report_data( onf_report_period_start( $r, $end ), $end ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		exit;
	}
);

add_action(
	'admin_post_onf_report_send',
	static function () {
		$r    = onf_report_from_request();
		$end  = onf_report_due( $r );
		$me   = 'me' === ( $_GET['to'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in onf_report_from_request().
		$to   = $me ? array( wp_get_current_user()->user_email ) : $r['recipients'];
		$back = admin_url( 'admin.php?page=onf-reports' );
		if ( ! $to ) {
			wp_safe_redirect( add_query_arg( 'onf_msg', rawurlencode( __( 'No email addresses on that report.', 'onf-core' ) ), $back ) );
			exit;
		}
		onf_report_send( $r, onf_report_period_start( $r, $end ), $end, $to );
		/* translators: %s: email addresses */
		wp_safe_redirect( add_query_arg( 'onf_msg', rawurlencode( sprintf( __( 'Sent to %s. Check Gifts → Email log.', 'onf-core' ), implode( ', ', $to ) ) ), $back ) );
		exit;
	}
);
