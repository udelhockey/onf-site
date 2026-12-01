<?php
/**
 * Old content keeps working once GiveWP is switched off.
 *
 * 1. Redirects (Gifts → Settings → Old addresses): one per line, "old-address target". The target is
 *    an address, or names a post by title so the same list works on staging and live:
 *    event:2026 Herb Mitchell Cup · player:Al Gallo · fund:General Donation · series:DuHadaway Cup.
 *    A target that isn't published yet is skipped (the old page shows as before).
 * 2. GiveWP shortcodes left in old content, only while GiveWP is inactive:
 *    [give_totals] → our totals for the same events / forms, with its message and goal bar;
 *    [give_form] / [give_goal] → a button to the player's page, or the fund's or event's donate form;
 *    donor walls, form grids, receipts, donor dashboards → nothing.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parsed redirect lines.
 *
 * @return array[] [ from => normalized path, target => as written ]
 */
function onf_redirect_rules( ?string $text = null ) {
	$rules = array();
	foreach ( preg_split( '/\R/', null === $text ? (string) onf_setting( 'redirects' ) : $text ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || '#' === $line[0] ) {
			continue;
		}
		$parts = preg_split( '/\s+/', $line, 2 );
		if ( count( $parts ) < 2 ) {
			continue;
		}
		$from = onf_redirect_path( $parts[0] );
		if ( '' !== $from ) {
			$rules[] = array(
				'from'   => $from,
				'target' => trim( $parts[1] ),
			);
		}
	}
	return $rules;
}

/**
 * "https://site/2019-chowder-cup/players-2019/?x" → "2019-chowder-cup/players-2019".
 */
function onf_redirect_path( string $address ) {
	$path = (string) wp_parse_url( $address, PHP_URL_PATH );
	$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
	$path = trim( strtolower( rawurldecode( $path ) ), '/' );
	if ( '' !== $home && 0 === strpos( $path . '/', $home . '/' ) ) {
		$path = trim( substr( $path, strlen( $home ) ), '/' );
	}
	return $path;
}

/**
 * Where a target points right now, or '' when it can't be resolved (not found / not published).
 */
function onf_redirect_resolve( string $target ) {
	if ( preg_match( '/^(event|player|fund|series):\s*(.+)$/i', $target, $m ) ) {
		$kind = strtolower( $m[1] );
		$name = trim( $m[2] );
		if ( 'series' === $kind ) {
			$term = get_term_by( 'name', $name, 'onf_series' );
			$link = $term ? get_term_link( $term ) : '';
			return is_string( $link ) ? $link : '';
		}
		global $wpdb;
		$types = array(
			'event'  => 'onf_event',
			'player' => 'player',
			'fund'   => 'onf_fund',
		);
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND LOWER(post_title) = LOWER(%s) ORDER BY ID DESC LIMIT 1", $types[ $kind ], $name ) );
		return $id ? (string) get_permalink( $id ) : '';
	}
	if ( preg_match( '#^https?://#i', $target ) ) {
		return esc_url_raw( $target );
	}
	return '' !== $target ? home_url( '/' . ltrim( $target, '/' ) ) : '';
}

add_action(
	'template_redirect',
	static function () {
		if ( is_admin() || is_preview() ) {
			return;
		}
		$rules = onf_redirect_rules();
		if ( ! $rules ) {
			return;
		}
		$here = onf_redirect_path( (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared.
		foreach ( $rules as $rule ) {
			if ( $rule['from'] !== $here ) {
				continue;
			}
			$to = onf_redirect_resolve( $rule['target'] );
			if ( '' !== $to && onf_redirect_path( $to ) !== $here ) {
				wp_safe_redirect( $to, 301, 'ONF' );
				exit;
			}
			return;
		}
	},
	1
);

// Redirect targets are on this site (or an address Bob typed); let wp_safe_redirect follow typed ones.
add_filter(
	'allowed_redirect_hosts',
	static function ( $hosts ) {
		foreach ( onf_redirect_rules() as $rule ) {
			$host = wp_parse_url( $rule['target'], PHP_URL_HOST );
			if ( $host ) {
				$hosts[] = $host;
			}
		}
		return array_unique( $hosts );
	}
);

/*
 * GiveWP shortcodes, only when GiveWP isn't there to handle them.
 */
add_action(
	'init',
	static function () {
		if ( shortcode_exists( 'give_form' ) || class_exists( 'Give' ) ) {
			return;
		}
		add_shortcode( 'give_totals', 'onf_givewp_totals_shortcode' );
		add_shortcode( 'give_form', 'onf_givewp_form_shortcode' );
		add_shortcode( 'give_goal', 'onf_givewp_form_shortcode' );
		foreach ( array( 'give_donor_wall', 'give_form_grid', 'give_receipt', 'give_donor_dashboard', 'give_profile_editor', 'give_login', 'give_register', 'give_subscriptions', 'give_multi_form_goal', 'give_campaign_form', 'give_campaign_goal', 'give_campaign_grid', 'give_campaign_donors', 'give_campaign_comments', 'give_campaign_stats' ) as $tag ) {
			add_shortcode( $tag, '__return_empty_string' );
		}
	},
	99
);

/**
 * What a GiveWP form became in the import: [ player_id, event_id, fund_id ], or null.
 */
function onf_givewp_form_target( int $form_id ) {
	static $map = null;
	if ( null === $map ) {
		$state = get_option( 'onf_import_state', array() );
		$map   = ! empty( $state['map'] ) && is_array( $state['map'] ) ? $state['map'] : array();
	}
	if ( isset( $map[ $form_id ] ) ) {
		$entry = $map[ $form_id ];
		return array(
			'player_id' => (int) ( $entry['player_id'] ?? 0 ),
			'event_id'  => (int) ( $entry['event_id'] ?? 0 ),
			'fund_id'   => (int) ( $entry['fund_id'] ?? 0 ),
		);
	}
	// Not imported (e.g. a form with no gifts): the player whose page had it.
	global $wpdb;
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_onf_givewp_form_ids'" ) as $row ) {
		if ( in_array( $form_id, array_map( 'intval', (array) maybe_unserialize( $row->meta_value ) ), true ) ) {
			return array(
				'player_id' => (int) $row->post_id,
				'event_id'  => 0,
				'fund_id'   => 0,
			);
		}
	}
	return null;
}

/**
 * Totals filter for one form's target (what GiveWP counted for that form).
 */
function onf_givewp_target_filter( array $target ) {
	if ( $target['player_id'] ) {
		$f = array( 'player_id' => $target['player_id'] );
		if ( $target['event_id'] ) {
			$f['event_ids'] = array( $target['event_id'] );
		}
		return $f;
	}
	if ( $target['fund_id'] ) {
		return array( 'fund_ids' => array( $target['fund_id'] ) );
	}
	return $target['event_id'] ? array( 'event_ids' => array( $target['event_id'] ) ) : null;
}

/**
 * [give_totals cats="25,26" | ids="33090,5409" total_goal="9000" message="… {total} … {total_goal}" progress_bar="true"]
 */
function onf_givewp_totals_shortcode( $atts ) {
	$atts  = shortcode_atts(
		array(
			'cats'         => '',
			'ids'          => '',
			'total_goal'   => 0,
			'message'      => '',
			'progress_bar' => 'true',
		),
		$atts,
		'give_totals'
	);
	$total = 0.0;
	$cats  = array_filter( array_map( 'absint', explode( ',', (string) $atts['cats'] ) ) );
	if ( $cats ) {
		$events = get_posts(
			array(
				'post_type'      => 'onf_event',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- few events.
					array(
						'key'     => '_onf_givewp_term_id',
						'value'   => $cats,
						'compare' => 'IN',
					),
				),
			)
		);
		if ( $events ) {
			$total += onf_sum( array( 'event_ids' => $events ) )['total'];
		}
	}
	foreach ( array_filter( array_map( 'absint', explode( ',', (string) $atts['ids'] ) ) ) as $form_id ) {
		$target = onf_givewp_form_target( $form_id );
		$filter = $target ? onf_givewp_target_filter( $target ) : null;
		if ( $filter ) {
			$total += onf_sum( $filter )['total'];
		}
	}
	$goal    = (float) preg_replace( '/[^0-9.]/', '', (string) $atts['total_goal'] );
	$message = '' !== trim( (string) $atts['message'] ) ? (string) $atts['message'] : __( '{total} raised', 'onf-core' );
	$message = strtr(
		esc_html( $message ),
		array(
			'{total}'      => '<strong>' . esc_html( onf_display_money( $total ) ) . '</strong>',
			'{total_goal}' => esc_html( onf_display_money( $goal ) ),
		)
	);
	$out = '<div class="onf-give-totals"><p>' . $message . '</p>';
	if ( 'false' !== strtolower( (string) $atts['progress_bar'] ) ) {
		$out .= onf_progress_bar( $total, $goal );
	}
	return $out . '</div>';
}

/**
 * [give_form id="4094"] / [give_goal id="…"]: point donors at the ONF way to give for the same thing.
 */
function onf_givewp_form_shortcode( $atts ) {
	$atts   = shortcode_atts( array( 'id' => 0 ), $atts );
	$target = onf_givewp_form_target( absint( $atts['id'] ) );
	if ( ! $target ) {
		return '';
	}
	if ( $target['player_id'] ) {
		$player = get_post( $target['player_id'] );
		if ( ! $player || 'publish' !== $player->post_status || (int) get_queried_object_id() === $player->ID ) {
			return '';
		}
		/* translators: %s: player name */
		return onf_givewp_button( get_permalink( $player ) . '#onf-donate', sprintf( __( 'Support %s', 'onf-core' ), get_the_title( $player ) ) );
	}
	if ( $target['fund_id'] ) {
		$fund = get_post( $target['fund_id'] );
		if ( $fund && 'publish' === $fund->post_status && get_post_meta( $fund->ID, 'active', true ) ) {
			return do_shortcode( '[onf_donate fund="' . (int) $fund->ID . '"]' );
		}
		return '';
	}
	if ( $target['event_id'] && 'publish' === get_post_status( $target['event_id'] ) && onf_event_is_open( $target['event_id'] ) ) {
		if ( onf_event_has_players( $target['event_id'] ) ) {
			return onf_givewp_button( onf_event_players_url( $target['event_id'] ), __( 'Find a player to support', 'onf-core' ) );
		}
		return onf_givewp_button( get_permalink( $target['event_id'] ) . '#onf-donate', __( 'Donate', 'onf-core' ) );
	}
	return '';
}

function onf_givewp_button( string $url, string $label ) {
	return '<div class="wp-block-buttons"><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></div></div>';
}
