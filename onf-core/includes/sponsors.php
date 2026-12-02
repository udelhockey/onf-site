<?php
/**
 * Sponsors (Bob, 2026-12-02): one record per company, the one place its logo, website and contact live.
 *
 * - Logo = featured image; website; "white logo" (dark tile); other spellings of the name (so typed
 *   names from registration and old pages find the right sponsor).
 * - Used by: event headers ("Presented by", picked in the event's Event sponsors box), player pages
 *   ("Sponsored by" card; the player's sponsor is still text, from registration, matched by name),
 *   and the Sponsors page (Sponsor logos block). Change the logo or website once; it changes everywhere.
 * - A light CRM, admin only, never on the site: status, contact person, email, phone, last contacted,
 *   notes. History (events, players, last year) is worked out, not typed. No money (Bob, 2026-12-02).
 * - Only published sponsors show on the site. Names nobody has set up yet become drafts.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		register_post_type(
			'onf_sponsor',
			array(
				'labels'              => array(
					'name'                  => __( 'Sponsors', 'onf-core' ),
					'singular_name'         => __( 'Sponsor', 'onf-core' ),
					'add_new_item'          => __( 'Add New Sponsor', 'onf-core' ),
					'edit_item'             => __( 'Edit Sponsor', 'onf-core' ),
					'search_items'          => __( 'Search Sponsors', 'onf-core' ),
					'not_found'             => __( 'No sponsors found.', 'onf-core' ),
					'featured_image'        => __( 'Logo', 'onf-core' ),
					'set_featured_image'    => __( 'Set logo', 'onf-core' ),
					'remove_featured_image' => __( 'Remove logo', 'onf-core' ),
					'use_featured_image'    => __( 'Use as logo', 'onf-core' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => false, // Classic edit screen; contact details never leave the admin.
				'exclude_from_search' => true,
				'menu_icon'           => 'dashicons-awards',
				'menu_position'       => 27,
				'supports'            => array( 'title', 'thumbnail', 'revisions' ),
			)
		);
	}
);

function onf_sponsor_statuses() {
	return array(
		'active'   => __( 'Active sponsor', 'onf-core' ),
		'past'     => __( 'Past sponsor', 'onf-core' ),
		'prospect' => __( 'Prospect (not yet a sponsor)', 'onf-core' ),
		'dnc'      => __( 'Do not contact', 'onf-core' ),
	);
}

/**
 * The registration form's hint text ("enter your company name to have logo on donation page") and other
 * non-answers that ended up saved as a sponsor.
 */
function onf_is_sponsor_placeholder( string $text ) {
	$text = strtolower( trim( html_entity_decode( $text, ENT_QUOTES ) ) );
	return '' === $text || false !== strpos( $text, 'enter your company' ) || in_array( $text, array( 'n/a', 'na', 'none', '-', '—' ), true );
}

/**
 * "R&amp;R Roofing, Inc." → "r and r roofing": compare names without case, punctuation or company suffixes.
 */
function onf_sponsor_key( string $name ) {
	$name = strtolower( html_entity_decode( $name, ENT_QUOTES ) );
	$name = str_replace( '&', ' and ', $name );
	$name = preg_replace( '/[^a-z0-9]+/', ' ', $name );
	$name = preg_replace( '/\b(the|inc|incorporated|llc|ltd|co|corp|corporation|company)\b/', ' ', $name );
	return trim( preg_replace( '/\s+/', ' ', $name ) );
}

/**
 * Every sponsor name and other spelling → sponsor ID (drafts too; not trash).
 */
function onf_sponsor_name_map( bool $refresh = false ) {
	static $map = null;
	if ( null !== $map && ! $refresh ) {
		return $map;
	}
	$map = array();
	$ids = get_posts(
		array(
			'post_type'      => 'onf_sponsor',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	foreach ( $ids as $id ) {
		$names = array_merge( array( get_the_title( $id ) ), preg_split( '/\R/', (string) get_post_meta( $id, 'aliases', true ) ) );
		foreach ( $names as $n ) {
			$key = onf_sponsor_key( (string) $n );
			if ( '' !== $key ) {
				$map[ $key ] = $map[ $key ] ?? (int) $id;
				$map[ str_replace( ' ', '', $key ) ] = $map[ str_replace( ' ', '', $key ) ] ?? (int) $id; // "Christiana Care" = "ChristianaCare".
			}
		}
	}
	return $map;
}

/**
 * The sponsor a typed name means (title or other spelling), else 0. $create: a draft sponsor for a new name.
 */
function onf_find_sponsor( string $name, bool $create = false ) {
	if ( onf_is_sponsor_placeholder( $name ) ) {
		return 0;
	}
	$key = onf_sponsor_key( $name );
	if ( '' === $key ) {
		return 0;
	}
	$map = onf_sponsor_name_map();
	$id  = $map[ $key ] ?? ( $map[ str_replace( ' ', '', $key ) ] ?? 0 );
	if ( $id || ! $create ) {
		return (int) $id;
	}
	$id = wp_insert_post(
		array(
			'post_type'   => 'onf_sponsor',
			'post_status' => 'draft',
			'post_title'  => trim( html_entity_decode( $name, ENT_QUOTES ) ),
		)
	);
	if ( is_wp_error( $id ) || ! $id ) {
		return 0;
	}
	onf_sponsor_name_map( true );
	return (int) $id;
}

/**
 * What the site shows for a sponsor: [ id, name, image, url, dark ], or null when it isn't published.
 */
function onf_sponsor_data( int $id ) {
	if ( ! $id || 'onf_sponsor' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) ) {
		return null;
	}
	return array(
		'sponsor' => $id,
		'name'    => get_the_title( $id ),
		'image'   => (int) get_post_thumbnail_id( $id ),
		'url'     => (string) get_post_meta( $id, 'url', true ),
		'dark'    => get_post_meta( $id, 'dark', true ) ? 1 : 0,
	);
}

/**
 * The player's sponsor text: their entry in their current (or latest) event, else their profile.
 */
function onf_player_sponsor_text( int $player ) {
	$event = onf_player_focus_event( $player );
	foreach ( onf_get_player_entries( $player ) as $entry ) {
		if ( (int) $entry->event_id === $event && ! onf_is_sponsor_placeholder( (string) $entry->sponsor ) ) {
			return trim( html_entity_decode( (string) $entry->sponsor, ENT_QUOTES ) );
		}
	}
	$meta = (string) get_post_meta( $player, 'sponsor', true );
	return onf_is_sponsor_placeholder( $meta ) ? '' : trim( html_entity_decode( $meta, ENT_QUOTES ) );
}

/**
 * The player's sponsor for display: the published sponsor it names (with logo), else just the name.
 *
 * @return array|null [ sponsor, name, image, url, dark ]
 */
function onf_player_sponsor( int $player ) {
	$text = onf_player_sponsor_text( $player );
	if ( '' === $text ) {
		return null;
	}
	$id = onf_find_sponsor( $text );
	$id = $id ? $id : 0;
	if ( $id ) {
		if ( 'publish' === get_post_status( $id ) ) {
			return onf_sponsor_data( $id );
		}
		if ( get_post_meta( $id, 'status', true ) === 'dnc' ) {
			return null;
		}
	}
	return array(
		'sponsor' => 0,
		'name'    => $text,
		'image'   => 0,
		'url'     => '',
		'dark'    => 0,
	);
}

/**
 * Who each sponsor backed, worked out from the event boxes and the players' sponsor text.
 *
 * @return array sponsor ID => [ events => [ID => year], players => [ID => year], last => year ]
 */
function onf_sponsor_history() {
	static $history = null;
	if ( null !== $history ) {
		return $history;
	}
	global $wpdb;
	$history = array();
	$add     = static function ( int $sponsor, string $kind, int $id, int $year ) use ( &$history ) {
		if ( ! $sponsor ) {
			return;
		}
		$history[ $sponsor ] = $history[ $sponsor ] ?? array(
			'events'  => array(),
			'players' => array(),
			'last'    => 0,
		);
		$history[ $sponsor ][ $kind ][ $id ] = max( $year, $history[ $sponsor ][ $kind ][ $id ] ?? 0 );
		$history[ $sponsor ]['last']         = max( $year, $history[ $sponsor ]['last'] );
	};
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_onf_sponsors'" ) as $row ) {
		$year = onf_event_year( (int) $row->post_id );
		foreach ( (array) maybe_unserialize( $row->meta_value ) as $s ) {
			$id = ! empty( $s['sponsor'] ) ? (int) $s['sponsor'] : onf_find_sponsor( (string) ( $s['name'] ?? '' ) );
			$add( $id, 'events', (int) $row->post_id, $year );
		}
	}
	// Players: each event entry's sponsor, plus the profile's sponsor for players with no entry sponsor.
	$table = onf_entries_table();
	foreach ( $wpdb->get_results( "SELECT player_id, event_id, sponsor FROM {$table} WHERE sponsor <> ''" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$add( onf_find_sponsor( (string) $row->sponsor ), 'players', (int) $row->player_id, onf_event_year( (int) $row->event_id ) );
	}
	foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'sponsor' AND meta_value <> ''" ) as $row ) {
		$id = onf_find_sponsor( (string) $row->meta_value );
		if ( $id && ! isset( $history[ $id ]['players'][ (int) $row->post_id ] ) ) {
			$add( $id, 'players', (int) $row->post_id, 0 );
		}
	}
	return $history;
}

/*
 * Sponsor logos block (Sponsors page): every published sponsor with a logo, except prospects.
 */
function onf_render_sponsor_logos_block( $a, $content = '', $block = null ) {
	$ids  = get_posts(
		array(
			'post_type'      => 'onf_sponsor',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a few dozen sponsors.
				array(
					'key'     => '_thumbnail_id',
					'compare' => 'EXISTS',
				),
			),
		)
	);
	$html = '';
	foreach ( $ids as $id ) {
		if ( 'prospect' === get_post_meta( $id, 'status', true ) ) {
			continue;
		}
		$html .= onf_sponsor_tile( onf_sponsor_data( (int) $id ), 'onf-sponsor-logos__item' );
	}
	if ( '' === $html ) {
		return onf_block_note( __( 'Sponsor logos: publish sponsors (with a logo) under Sponsors and they show here.', 'onf-core' ) );
	}
	return onf_block_wrap( 'onf-sponsor-logos', '<ul class="onf-sponsor-logos__list">' . $html . '</ul>' );
}

/**
 * One logo tile <li>: the logo (or the name), linked to the sponsor's website in a new tab.
 */
function onf_sponsor_tile( ?array $s, string $class ) {
	if ( ! $s ) {
		return '';
	}
	$inner = $s['image']
		? wp_get_attachment_image( (int) $s['image'], 'medium_large', false, array( 'alt' => $s['name'], 'class' => $class . '-img', 'sizes' => '300px' ) )
		: '<span class="' . esc_attr( $class ) . '-name">' . esc_html( $s['name'] ) . '</span>';
	if ( '' !== $s['url'] ) {
		$inner = '<a href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener" title="' . esc_attr( $s['name'] ) . '">' . $inner . '</a>';
	}
	return '<li class="' . esc_attr( $class ) . ( ! empty( $s['dark'] ) ? ' is-dark' : '' ) . '">' . $inner . '</li>';
}

/**
 * A dropdown of sponsors for a player's sponsor (saved as the sponsor's name, the same text registration
 * sends). A saved name that isn't a sponsor yet stays selected until it's changed.
 */
function onf_sponsor_select( string $name, string $value, string $id = '', string $class = 'widefat' ) {
	static $sponsors = null;
	if ( null === $sponsors ) {
		$sponsors = get_posts(
			array(
				'post_type'      => 'onf_sponsor',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}
	$value   = onf_is_sponsor_placeholder( $value ) ? '' : trim( html_entity_decode( $value, ENT_QUOTES ) );
	$current = '' !== $value ? onf_find_sponsor( $value ) : 0;
	$html    = '<select name="' . esc_attr( $name ) . '"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' class="' . esc_attr( $class ) . '"><option value="">' . esc_html__( '— None —', 'onf-core' ) . '</option>';
	if ( '' !== $value && ! $current ) {
		/* translators: %s: typed company name */
		$html .= '<option value="' . esc_attr( $value ) . '" selected>' . esc_html( sprintf( __( '%s (typed, not a sponsor yet)', 'onf-core' ), $value ) ) . '</option>';
	}
	foreach ( $sponsors as $sp ) {
		$title = html_entity_decode( $sp->post_title, ENT_QUOTES );
		$html .= '<option value="' . esc_attr( $title ) . '"' . selected( $current, $sp->ID, false ) . '>' . esc_html( $title . ( 'publish' === $sp->post_status ? '' : __( ' (draft)', 'onf-core' ) ) ) . '</option>';
	}
	return $html . '</select>';
}

// Renaming a sponsor keeps the old name as another spelling, so players saved with it stay linked.
add_action(
	'post_updated',
	static function ( $id, $after, $before ) {
		if ( 'onf_sponsor' !== $after->post_type || '' === trim( $before->post_title ) || $before->post_title === $after->post_title || 'auto-draft' === $before->post_status ) {
			return;
		}
		$have = array_filter( array_map( 'trim', preg_split( '/\R/', (string) get_post_meta( $id, 'aliases', true ) ) ) );
		if ( ! in_array( $before->post_title, $have, true ) ) {
			$have[] = $before->post_title;
			update_post_meta( $id, 'aliases', implode( "\n", $have ) );
		}
	},
	10,
	3
);
