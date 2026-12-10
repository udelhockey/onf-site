<?php
/**
 * Public blocks: Donate, Progress / totals, Donor board, Leaderboard, Foundation total, Player profile,
 * Event details, Event & fund cards, Series totals. All server-rendered so totals are always current.
 * The editor script is plain JavaScript (no build step): blocks/editor.js.
 *
 * Each block works out what it is about from the page it sits on (player, event, fund, series);
 * the block settings can point it somewhere else.
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	static function () {
		wp_register_style( 'onf-blocks', ONF_CORE_URL . 'blocks/blocks.css', array(), ONF_CORE_VERSION );
		wp_register_script(
			'onf-blocks-editor',
			ONF_CORE_URL . 'blocks/editor.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render', 'wp-data', 'wp-core-data' ),
			ONF_CORE_VERSION,
			true
		);
		wp_register_script( 'onf-roster-filter', ONF_CORE_URL . 'blocks/roster-filter.js', array(), ONF_CORE_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		$callbacks = array(
			'donate'           => 'onf_render_donate_block',
			'progress'         => 'onf_render_progress_block',
			'donor-board'      => 'onf_render_donor_board_block',
			'leaderboard'      => 'onf_render_leaderboard_block',
			'foundation-total' => 'onf_render_foundation_total_block',
			'player-profile'   => 'onf_render_player_profile_block',
			'event-details'    => 'onf_render_event_details_block',
			'cards'            => 'onf_render_cards_block',
			'series-totals'    => 'onf_render_series_totals_block',
			'people'           => 'onf_render_people_block',
			'person-details'   => 'onf_render_person_details_block',
			'roster-table'     => 'onf_render_roster_table_block',
			'event-sponsors'   => 'onf_render_event_sponsors_block',
			'sponsor-logos'    => 'onf_render_sponsor_logos_block',
		);
		foreach ( $callbacks as $dir => $callback ) {
			register_block_type( ONF_CORE_DIR . 'blocks/' . $dir, array( 'render_callback' => $callback ) );
		}
		// Big cards for pages that list only a few (Donate page): one card lies wide, two or more go two a row.
		register_block_style(
			'onf/cards',
			array(
				'name'  => 'large',
				'label' => __( 'Large', 'onf-core' ),
			)
		);
	}
);

add_filter(
	'block_categories_all',
	static function ( $categories ) {
		array_unshift(
			$categories,
			array(
				'slug'  => 'onf',
				'title' => __( 'Open Net Foundation', 'onf-core' ),
			)
		);
		return $categories;
	}
);

// Goals, titles and statuses feed cached totals and leaderboards: refresh them when one is saved.
add_action(
	'save_post',
	static function ( $post_id, $post ) {
		if ( in_array( $post->post_type, array( 'player', 'onf_event', 'onf_fund' ), true ) && ! wp_is_post_revision( $post_id ) ) {
			onf_flush_totals();
		}
	},
	30,
	2
);

/*
 * ------------------------------------------------------------------------------------------------
 * Player pages: GiveWP form or ONF donations (Gifts → Settings → Player-page donations).
 * ------------------------------------------------------------------------------------------------
 */

const ONF_REWARD_PLACES = 5;

function onf_player_donations_onf() {
	return 'onf' === onf_setting( 'player_donations' );
}

/**
 * On player pages, hide what the blocks now show — at display time only; the stored content is untouched,
 * so switching the setting back restores the old page exactly.
 * - ONF mode: the old [give_form] shortcodes.
 * - EliteProspects ID filled in: the old [iframe] stats embed (the Player profile block shows the stats).
 */
add_filter(
	'the_content',
	static function ( $content ) {
		$post = get_post();
		if ( ! $post || 'player' !== $post->post_type ) {
			return $content;
		}
		if ( onf_player_donations_onf() ) {
			$content = preg_replace( '/\[give_form\b[^\]]*\]/i', '', $content );
		}
		if ( get_post_meta( $post->ID, 'ep_id', true ) ) {
			$content = preg_replace( '/\[iframe\b[^\]]*eliteprospects\.com[^\]]*\]/i', '', $content );
		}
		return $content;
	},
	1
);

/*
 * ------------------------------------------------------------------------------------------------
 * Helpers.
 * ------------------------------------------------------------------------------------------------
 */

/**
 * The post the block is shown on: block context (query loops), else the page being viewed,
 * else the post being edited (editor preview).
 */
function onf_block_post_id( $block ) {
	if ( $block instanceof WP_Block && ! empty( $block->context['postId'] ) ) {
		return (int) $block->context['postId'];
	}
	if ( is_singular() ) {
		return (int) get_queried_object_id();
	}
	return (int) get_the_ID();
}

/**
 * Series term being viewed (series archive page).
 */
function onf_block_series_context() {
	if ( is_tax( 'onf_series' ) ) {
		return (int) get_queried_object_id();
	}
	return 0;
}

function onf_is_editor_preview() {
	return defined( 'REST_REQUEST' ) && REST_REQUEST;
}

/**
 * A note shown only in the editor (where a block has nothing to show on this screen); nothing on the site.
 */
function onf_block_note( $text ) {
	return onf_is_editor_preview() ? '<div class="onf-block-note">' . esc_html( $text ) . '</div>' : '';
}

function onf_block_wrap( string $class, string $html, array $extra = array() ) {
	return '<div ' . get_block_wrapper_attributes( array_merge( array( 'class' => $class ), $extra ) ) . '>' . $html . '</div>';
}

/**
 * Money for display: whole dollars ($1,240), cents only when there are any on a single gift ($52.50).
 */
function onf_display_money( $amount, bool $round = true ) {
	$amount = (float) $amount;
	if ( $round || abs( $amount - round( $amount ) ) < 0.005 ) {
		return '$' . number_format( round( $amount ) );
	}
	return '$' . number_format( $amount, 2 );
}

function onf_first_name( int $post_id ) {
	$parts = preg_split( '/\s+/', trim( get_the_title( $post_id ) ) );
	return $parts[0] ?? '';
}

/**
 * Link to a post when it's public; plain text otherwise (draft events, historical players).
 */
function onf_maybe_link( int $post_id, string $text = '', string $class = '' ) {
	$text = '' !== $text ? $text : get_the_title( $post_id );
	if ( 'publish' === get_post_status( $post_id ) ) {
		return '<a href="' . esc_url( get_permalink( $post_id ) ) . '"' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $text ) . '</a>';
	}
	return '<span' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . '>' . esc_html( $text ) . '</span>';
}

/**
 * Goal bar. Uses a native <progress> element (no inline styles), with the percent for screen readers.
 */
function onf_progress_bar( float $total, float $goal, string $label = '' ) {
	if ( $goal <= 0 ) {
		return '';
	}
	$pct = (int) min( 100, floor( $total / $goal * 100 ) );
	/* translators: 1: amount raised, 2: goal */
	$aria = '' !== $label ? $label : sprintf( __( '%1$s of %2$s goal', 'onf-core' ), onf_display_money( $total ), onf_display_money( $goal ) );
	return sprintf(
		'<progress class="onf-bar" max="100" value="%d" aria-label="%s">%d%%</progress>',
		$pct,
		esc_attr( $aria ),
		$pct
	);
}

/**
 * Status words for visitors.
 */
function onf_event_status_label( int $event_id ) {
	$labels = array(
		'registration' => __( 'Registration open', 'onf-core' ),
		'fundraising'  => __( 'Fundraising now', 'onf-core' ),
		'closed'       => __( 'Final', 'onf-core' ),
	);
	$status = (string) get_post_meta( $event_id, 'status', true );
	return $labels[ $status ] ?? '';
}

/**
 * Does the event have a roster? Then gifts go through player pages, not an event-wide form.
 */
function onf_event_has_players( int $event_id ) {
	return (bool) onf_get_event_entries( $event_id );
}

/**
 * The event page's roster (#players), so donors pick a player and give on that player's page.
 */
function onf_event_players_url( int $event_id, int $current_post = 0 ) {
	return ( $event_id === $current_post ? '' : get_permalink( $event_id ) ) . '#players';
}

function onf_event_is_open( int $event_id ) {
	return in_array( get_post_meta( $event_id, 'status', true ), array( 'registration', 'fundraising' ), true );
}

/**
 * "June 2 – 16, 2026", "Nov 28 – Dec 1, 2026", "June 2, 2026"; just the year when no date is set.
 * The event's "Dates as shown" text, when filled in, wins.
 */
function onf_event_dates( int $event_id ) {
	$text = trim( (string) get_post_meta( $event_id, 'dates_text', true ) );
	if ( '' !== $text ) {
		return $text; // Typed by hand, e.g. "June 27–28 and July 11, 2026".
	}
	$start = (string) get_post_meta( $event_id, 'start_date', true );
	$end   = (string) get_post_meta( $event_id, 'end_date', true );
	$s     = $start ? strtotime( $start ) : 0;
	$e     = $end ? strtotime( $end ) : 0;
	if ( ! $s ) {
		return (string) onf_event_year( $event_id );
	}
	if ( ! $e || $e <= $s ) {
		return wp_date( 'F j, Y', $s, new DateTimeZone( 'UTC' ) );
	}
	$utc = new DateTimeZone( 'UTC' );
	if ( wp_date( 'Y', $s, $utc ) !== wp_date( 'Y', $e, $utc ) ) {
		return wp_date( 'M j, Y', $s, $utc ) . ' – ' . wp_date( 'M j, Y', $e, $utc );
	}
	if ( wp_date( 'm', $s, $utc ) !== wp_date( 'm', $e, $utc ) ) {
		return wp_date( 'M j', $s, $utc ) . ' – ' . wp_date( 'M j, Y', $e, $utc );
	}
	return wp_date( 'F j', $s, $utc ) . ' – ' . wp_date( 'j, Y', $e, $utc );
}

/**
 * Open events, soonest first: published, status Registration or Fundraising.
 *
 * @return int[]
 */
function onf_public_open_events( int $series = 0 ) {
	return onf_query_events( array( 'registration', 'fundraising' ), $series );
}

/**
 * @param string[] $statuses Event statuses ('' = no status set).
 * @return int[] Published events. Open ones soonest first; others newest first.
 */
function onf_query_events( array $statuses, int $series = 0 ) {
	$args = array(
		'post_type'      => 'onf_event',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	);
	if ( $series ) {
		$args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy' => 'onf_series',
				'terms'    => $series,
			),
		);
	}
	$ids = array_values(
		array_filter(
			array_map( 'intval', get_posts( $args ) ),
			static fn( $id ) => in_array( (string) get_post_meta( $id, 'status', true ), $statuses, true )
		)
	);
	$open = (bool) array_intersect( $statuses, array( 'registration', 'fundraising' ) ) && ! in_array( 'closed', $statuses, true );
	usort(
		$ids,
		static function ( $a, $b ) use ( $open ) {
			$ka = onf_event_year( $a ) . '|' . get_post_meta( $a, 'start_date', true ) . '|' . get_post_field( 'post_date', $a );
			$kb = onf_event_year( $b ) . '|' . get_post_meta( $b, 'start_date', true ) . '|' . get_post_field( 'post_date', $b );
			return $open ? strcmp( $ka, $kb ) : strcmp( $kb, $ka );
		}
	);
	return $ids;
}

/**
 * A logo rather than a photo: PNG, SVG, GIF or WebP (logos have see-through backgrounds); JPEGs are photos.
 * Logos are shown whole; photos fill their frame.
 */
function onf_is_logo_image( int $attachment ) {
	return ! in_array( get_post_mime_type( $attachment ), array( 'image/jpeg', 'image/jpg' ), true );
}

/**
 * The URL of the Donate page: the page using the theme's "Donate page" template, else /donate/ (Bob, 2026-12-02; was /donation/).
 */
function onf_donate_page_url() {
	$pages = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'meta_key'       => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'     => 'donate-page', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	if ( $pages ) {
		return get_permalink( $pages[0] );
	}
	$page = get_page_by_path( 'donate' );
	$page = $page ? $page : get_page_by_path( 'donation' );
	return $page ? get_permalink( $page ) : home_url( '/donate/' );
}

/**
 * Work out what a Progress or Donor board block is about.
 *
 * @param array $a Block attributes (source, scope, player, event, fund, series, funds, year).
 * @return array|null [ filter => gift filter, label => text, goal => float, kind => string, event => int ] or null.
 */
function onf_block_target( array $a, $block ) {
	$source = $a['source'] ?? 'auto';
	$scope  = $a['scope'] ?? 'current';
	$year   = (int) ( $a['year'] ?? 0 );
	$year   = 'year' === $scope ? ( $year ? $year : (int) current_time( 'Y' ) ) : 0;
	$post   = onf_block_post_id( $block );
	$type   = $post ? get_post_type( $post ) : '';

	if ( 'auto' === $source ) {
		$map    = array(
			'player'    => 'player',
			'onf_event' => 'event',
			'onf_fund'  => 'fund',
		);
		$source = $map[ $type ] ?? ( onf_block_series_context() ? 'series' : '' );
	}
	$pick = static fn( $key, $post_type ) => (int) ( $a[ $key ] ?? 0 ) ? (int) $a[ $key ] : ( get_post_type( $post ) === $post_type ? $post : 0 );

	switch ( $source ) {
		case 'player':
			$player = $pick( 'player', 'player' );
			if ( ! $player ) {
				return null;
			}
			$event = (int) ( $a['event'] ?? 0 );
			if ( 'current' === $scope ) {
				$event = onf_player_focus_event( $player );
			}
			if ( in_array( $scope, array( 'current', 'event' ), true ) && $event ) {
				$goal = 0.0;
				foreach ( onf_get_player_entries( $player ) as $entry ) {
					if ( (int) $entry->event_id === $event ) {
						$goal = (float) $entry->goal;
					}
				}
				$goal = $goal > 0 ? $goal : (float) get_post_meta( $event, 'player_goal', true );
				return array(
					'kind'   => 'player',
					'filter' => array(
						'player_id' => $player,
						'event_ids' => array( $event ),
					),
					/* translators: %s: event name */
					'label'  => sprintf( __( 'Raised for the %s', 'onf-core' ), get_the_title( $event ) ),
					'goal'   => $goal,
					'event'  => $event,
				);
			}
			return array(
				'kind'   => 'player',
				'filter' => array_filter(
					array(
						'player_id' => $player,
						'year'      => $year,
					)
				),
				/* translators: %d: year */
				'label'  => $year ? sprintf( __( 'Raised in %d', 'onf-core' ), $year ) : __( 'Raised all-time', 'onf-core' ),
				'goal'   => 0.0,
				'event'  => 0,
			);

		case 'event':
			$event = $pick( 'event', 'onf_event' );
			if ( ! $event ) {
				return null;
			}
			return array(
				'kind'   => 'event',
				'filter' => array( 'event_ids' => array( $event ) ),
				/* translators: %s: event name */
				'label'  => sprintf( __( 'Raised for the %s', 'onf-core' ), get_the_title( $event ) ),
				'goal'   => (float) get_post_meta( $event, 'goal', true ),
				'event'  => $event,
			);

		case 'fund':
		case 'funds':
			$funds = 'fund' === $source ? array( $pick( 'fund', 'onf_fund' ) ) : array_map( 'intval', (array) ( $a['funds'] ?? array() ) );
			$funds = array_values( array_filter( $funds ) );
			if ( ! $funds ) {
				return null;
			}
			$names = implode( ' + ', array_map( 'get_the_title', $funds ) );
			$event = 0;
			if ( 'current' === $scope && 'fund' === $source ) {
				$event = onf_series_current_event( (int) get_post_meta( $funds[0], 'series', true ) );
			} elseif ( 'event' === $scope ) {
				$event = (int) ( $a['event'] ?? 0 );
			} elseif ( 'current' === $scope ) {
				// Chosen funds: the chosen event, else the open event of the first fund's series.
				$event = (int) ( $a['event'] ?? 0 );
				foreach ( $funds as $fund_id ) {
					$event = $event ? $event : onf_series_current_event( (int) get_post_meta( $fund_id, 'series', true ) );
				}
			}
			$filter = array_filter(
				array(
					'fund_ids'  => $funds,
					'event_ids' => $event ? array( $event ) : null,
					'year'      => $year,
				)
			);
			if ( $event ) {
				/* translators: 1: fund names, 2: event name */
				$label = sprintf( __( '%1$s · %2$s', 'onf-core' ), $names, get_the_title( $event ) );
			} elseif ( $year ) {
				/* translators: 1: fund names, 2: year */
				$label = sprintf( __( '%1$s · %2$d', 'onf-core' ), $names, $year );
			} else {
				/* translators: %s: fund names */
				$label = sprintf( __( '%s · all-time', 'onf-core' ), $names );
			}
			$goal = 'fund' === $source ? (float) get_post_meta( $funds[0], 'goal', true ) : 0.0;
			return array(
				'kind'   => 'funds',
				'filter' => $filter,
				'label'  => $label,
				'goal'   => $goal,
				'event'  => $event,
			);

		case 'series':
			$series = (int) ( $a['series'] ?? 0 ) ? (int) $a['series'] : onf_block_series_context();
			if ( ! $series ) {
				return null;
			}
			$term = get_term( $series, 'onf_series' );
			$name = $term && ! is_wp_error( $term ) ? $term->name : '';
			if ( 'current' === $scope ) {
				$event = onf_series_focus_event( $series );
				return $event ? array(
					'kind'   => 'series',
					'filter' => array( 'event_ids' => array( $event ) ),
					/* translators: %s: event name */
					'label'  => sprintf( __( 'Raised for the %s', 'onf-core' ), get_the_title( $event ) ),
					'goal'   => (float) get_post_meta( $event, 'goal', true ),
					'event'  => $event,
				) : null;
			}
			return array(
				'kind'   => 'series',
				'filter' => array( 'event_ids' => onf_series_event_ids( $series, $year ) ),
				/* translators: 1: series name, 2: year */
				'label'  => $year ? sprintf( __( '%1$s %2$d', 'onf-core' ), $name, $year ) : sprintf( __( '%s · all years', 'onf-core' ), $name ),
				'goal'   => 0.0,
				'event'  => 0,
			);
	}
	return null;
}

/*
 * ------------------------------------------------------------------------------------------------
 * Donate.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_donate_block( $a, $content, $block ) {
	$post   = onf_block_post_id( $block );
	$type   = $post ? get_post_type( $post ) : '';
	$player = (int) $a['player'] ? (int) $a['player'] : ( 'player' === $type ? $post : 0 );
	$event  = (int) $a['event'] ? (int) $a['event'] : ( 'onf_event' === $type && ! $player ? $post : 0 );
	$fund   = (int) $a['fund'] ? (int) $a['fund'] : ( 'onf_fund' === $type && ! $player ? $post : 0 );
	$target = $player ? $player : ( $event ? $event : $fund );

	if ( $player && ! onf_player_donations_onf() ) {
		return onf_block_note( __( 'Donate: hidden on player pages until Gifts → Settings → Player-page donations is set to ONF (the old GiveWP form shows until then).', 'onf-core' ) );
	}
	if ( $fund && ! $player && ! get_post_meta( $fund, 'active', true ) ) {
		return onf_block_note( __( 'Donate: this fund is not accepting gifts (tick "Accepting gifts" on the fund).', 'onf-core' ) );
	}

	// A finished event's own page takes no more gifts (an event picked in the block settings still can).
	if ( $event && ! $player && ! $fund && ! (int) $a['event'] && ! onf_event_is_open( $event ) ) {
		return onf_block_note( __( 'Donate: hidden — this event is closed (status Registration open or Fundraising shows it).', 'onf-core' ) );
	}

	// Events with players raise money through the player pages: point donors there, no event-wide form.
	if ( $event && ! $player && ! $fund && onf_event_has_players( $event ) ) {
		if ( 'button' !== $a['mode'] ) {
			return onf_block_note( __( 'Donate form: hidden on events with players — donors give on a player’s page (the roster on this page links to them).', 'onf-core' ) );
		}
		$label = '' !== trim( $a['label'] ) ? $a['label'] : __( 'Find a player to support', 'onf-core' );
		$href  = onf_event_players_url( $event, $post );
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'wp-block-buttons onf-donate-button' ) ) . '><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a></div></div>';
	}

	if ( 'button' === $a['mode'] ) {
		$label = '' !== trim( $a['label'] ) ? $a['label'] : __( 'Donate', 'onf-core' );
		if ( $target && $target === $post ) {
			$href = '#onf-donate';
		} elseif ( $target ) {
			$href = get_permalink( $target ) . '#onf-donate';
		} else {
			$href = onf_donate_page_url();
		}
		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'wp-block-buttons onf-donate-button' ) ) . '><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '">' . esc_html( $label ) . '</a></div></div>';
	}

	if ( ! $target ) {
		return onf_block_note( __( 'Donate form: shows on a player, event or fund page, or pick one in the block settings. Elsewhere use the button style, which goes to the Donate page.', 'onf-core' ) );
	}

	$heading = trim( $a['heading'] );
	if ( '' === $heading ) {
		/* translators: %s: first name or event/fund name */
		$heading = $player ? sprintf( __( 'Support %s', 'onf-core' ), onf_first_name( $player ) ) : sprintf( __( 'Give to the %s', 'onf-core' ), get_the_title( $target ) );
	}
	$h2 = '<h2 class="onf-donate-block__heading">' . esc_html( $heading ) . '</h2>';

	// A player in more than one open event (Bob, 2026-12-02): one expandable section per event, so it's
	// clear which event the gift counts toward. The first is open; each has its own form.
	if ( $player && ! (int) $a['event'] ) {
		$open = onf_player_open_events( $player );
		if ( count( $open ) > 1 ) {
			/* translators: 1: first name, 2: number of events */
			$html = $h2 . '<p class="onf-donate-block__pick">' . esc_html( sprintf( __( '%1$s is playing in %2$d events right now. Open the one your gift is for:', 'onf-core' ), onf_first_name( $player ), count( $open ) ) ) . '</p>';
			foreach ( $open as $i => $ev ) {
				$raised = onf_sum(
					array(
						'player_id' => $player,
						'event_ids' => array( $ev ),
					)
				)['total'];
				$html  .= '<details class="onf-donate-choice"' . ( 0 === $i ? ' open' : '' ) . '><summary><span class="onf-donate-choice__name">' . esc_html( get_the_title( $ev ) ) . '</span>'
					/* translators: 1: first name, 2: amount */
					. '<span class="onf-donate-choice__raised">' . esc_html( sprintf( __( '%1$s: %2$s', 'onf-core' ), onf_first_name( $player ), onf_display_money( $raised ) ) ) . '</span></summary>'
					. onf_donate_for_box( $player, $ev, 0 )
					. onf_donate_shortcode(
						array(
							'player' => $player,
							'event'  => $ev,
							'fund'   => 0,
						)
					)
					. '</details>';
			}
			return onf_block_wrap( 'onf-donate-block has-choices', $html );
		}
	}

	if ( $player ) {
		$for_event = (int) $a['event'] ? (int) $a['event'] : onf_player_current_event( $player );
		$for       = onf_donate_for_box( $player, $for_event, 0 );
	} elseif ( $fund ) {
		$for = onf_donate_for_box( 0, onf_series_current_event( (int) get_post_meta( $fund, 'series', true ) ), $fund );
	} else {
		$for = '';
	}
	$form = onf_donate_shortcode(
		array(
			'player' => $player,
			'event'  => $player ? (int) $a['event'] : $event,
			'fund'   => $player ? 0 : $fund,
		)
	);
	$html = $h2 . $for . $form;
	return onf_block_wrap( 'onf-donate-block', $html );
}

/**
 * A player's events open now (Fundraising first, then Registration open), newest first within each.
 *
 * @return int[]
 */
function onf_player_open_events( int $player_id ) {
	$out = array();
	foreach ( array( 'fundraising', 'registration' ) as $status ) {
		foreach ( onf_get_player_entries( $player_id ) as $entry ) {
			$ev = (int) $entry->event_id;
			if ( get_post_meta( $ev, 'status', true ) === $status && ! in_array( $ev, $out, true ) ) {
				$out[] = $ev;
			}
		}
	}
	return $out;
}

/**
 * "Your gift is for" box above a donate form (Bob, 2026-12-02): says plainly where the gift goes,
 * links to the event / fund, and shows the overall total there.
 *
 * @param int $player Player the gift is for (0 for none).
 * @param int $event  Event it counts toward (0 for none).
 * @param int $fund   Fund it goes to (0 for none).
 */
function onf_donate_for_box( int $player, int $event, int $fund ) {
	if ( ! $event && ! $fund ) {
		return '';
	}
	$line   = '';
	$totals = array();
	if ( $player && $event ) {
		/* translators: 1: first name, 2: event name (linked) */
		$line = sprintf( esc_html__( 'Counts toward %1$s’s total for the %2$s.', 'onf-core' ), esc_html( onf_first_name( $player ) ), onf_maybe_link( $event ) );
	} elseif ( $fund && $event ) {
		/* translators: 1: fund name (linked), 2: event name (linked) */
		$line = sprintf( esc_html__( 'Goes to the %1$s and counts toward the %2$s.', 'onf-core' ), onf_maybe_link( $fund ), onf_maybe_link( $event ) );
	} elseif ( $fund ) {
		/* translators: %s: fund name (linked) */
		$line = sprintf( esc_html__( 'Goes to the %s.', 'onf-core' ), onf_maybe_link( $fund ) );
	}
	if ( $fund ) {
		$totals[] = array( get_the_title( $fund ), onf_sum( array( 'fund_ids' => array( $fund ) ) )['total'], 0.0 );
	}
	if ( $event ) {
		$totals[] = array( get_the_title( $event ), onf_sum( array( 'event_ids' => array( $event ) ) )['total'], (float) get_post_meta( $event, 'goal', true ) );
	}
	$html = '<div class="onf-donate-for"><p class="onf-donate-for__label">' . esc_html__( 'Your gift', 'onf-core' ) . '</p><p class="onf-donate-for__line">' . $line . '</p>';
	$rows = '';
	foreach ( $totals as $t ) {
		if ( $t[1] <= 0 && $t[2] <= 0 ) {
			continue;
		}
		/* translators: %s: goal */
		$goal  = $t[2] > 0 ? ' <span class="onf-donate-for__goal">' . esc_html( sprintf( __( 'of %s', 'onf-core' ), onf_display_money( $t[2] ) ) ) . '</span>' : '';
		$rows .= '<li><span>' . esc_html( $t[0] ) . '</span><span><strong>' . esc_html( onf_display_money( $t[1] ) ) . '</strong>' . $goal . '</span></li>';
	}
	if ( '' !== $rows ) {
		$html .= '<p class="onf-donate-for__totals-label">' . esc_html__( 'Raised so far', 'onf-core' ) . '</p><ul class="onf-donate-for__totals">' . $rows . '</ul>';
	}
	return $html . '</div>';
}

/*
 * ------------------------------------------------------------------------------------------------
 * Progress / totals.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_progress_block( $a, $content, $block ) {
	$t = onf_block_target( $a, $block );
	if ( ! $t ) {
		return onf_block_note( __( 'Progress: shows on a player, event, fund or series page — or choose what to total in the block settings.', 'onf-core' ) );
	}
	$sum   = onf_sum( $t['filter'] );
	// A finished event that never took gifts online (e.g. the pre-2015 photo years): no "$0 raised".
	$events = $t['filter']['event_ids'] ?? array();
	if ( $sum['total'] <= 0 && 1 === count( (array) $events ) && ! onf_event_is_open( (int) reset( $events ) ) ) {
		return '';
	}
	$goal  = (float) $a['goal'] > 0 ? (float) $a['goal'] : $t['goal'];
	$label = '' !== trim( $a['label'] ) ? $a['label'] : $t['label'];

	$html  = '<p class="onf-progress__label">' . esc_html( $label ) . '</p>';
	$html .= '<p class="onf-progress__amount"><strong>' . esc_html( onf_display_money( $sum['total'] ) ) . '</strong>';
	if ( $a['showGoal'] && $goal > 0 ) {
		/* translators: %s: goal */
		$html .= ' <span>' . esc_html( sprintf( __( 'of %s goal', 'onf-core' ), onf_display_money( $goal ) ) ) . '</span>';
	}
	$html .= '</p>';
	if ( $a['showGoal'] ) {
		$html .= onf_progress_bar( $sum['total'], $goal );
	}
	if ( $a['showCounts'] && $sum['gifts'] ) {
		/* translators: 1: gifts, 2: donors */
		$html .= '<p class="onf-progress__counts">' . esc_html( sprintf( _n( '%1$s gift', '%1$s gifts', $sum['gifts'], 'onf-core' ), number_format( $sum['gifts'] ) ) . ' · ' . sprintf( _n( '%s donor', '%s donors', $sum['donors'], 'onf-core' ), number_format( $sum['donors'] ) ) ) . '</p>';
	}
	if ( $a['breakdown'] ) {
		$parts = onf_sum_breakdown( $t['filter'] );
		if ( count( $parts ) > 1 ) {
			$html .= '<ul class="onf-progress__breakdown">';
			foreach ( $parts as $name => $amount ) {
				$html .= '<li><span>' . esc_html( $name ) . '</span><span>' . esc_html( onf_display_money( $amount ) ) . '</span></li>';
			}
			$html .= '</ul>';
		}
	}
	return onf_block_wrap( 'onf-progress', $html );
}

/*
 * ------------------------------------------------------------------------------------------------
 * Donor board.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_donor_board_block( $a, $content, $block ) {
	$t = onf_block_target( $a, $block );
	if ( ! $t ) {
		return onf_block_note( __( 'Donor board: shows on a player, event, fund or series page — or choose whose supporters to show in the block settings.', 'onf-core' ) );
	}
	$rows    = onf_gift_list( $t['filter'], $a['order'], 500 );
	$heading = trim( $a['heading'] );
	$post    = onf_block_post_id( $block );
	$html    = '';
	if ( '' !== $heading ) {
		$html .= '<h2 class="onf-donors__heading">' . esc_html( $heading ) . ( $rows ? ' <span class="onf-donors__count">' . esc_html( number_format( count( $rows ) ) . ( 500 === count( $rows ) ? '+' : '' ) ) . '</span>' : '' ) . '</h2>';
	}
	if ( $t['event'] && 'player' === $t['kind'] ) {
		$html .= '<p class="onf-donors__scope">' . esc_html( get_the_title( $t['event'] ) ) . '</p>';
	}
	if ( ! $rows ) {
		if ( onf_event_is_open( (int) $t['event'] ) || 'onf_fund' === get_post_type( $post ) ) {
			$html .= '<p class="onf-donors__empty">' . esc_html__( 'No gifts yet. Be the first to give!', 'onf-core' ) . '</p>';
			return onf_block_wrap( 'onf-donors', $html );
		}
		return onf_block_note( __( 'Donor board: no gifts here yet (nothing shows on the site).', 'onf-core' ) );
	}

	$show_player = 'player' !== $t['kind'];
	$item        = static function ( $row ) use ( $a, $show_player ) {
		$out  = '<li class="onf-donor"><div class="onf-donor__top"><span class="onf-donor__name">' . esc_html( $row->name ) . '</span>';
		$out .= $a['showAmounts'] ? '<span class="onf-donor__amount">' . esc_html( onf_display_money( $row->amount, false ) ) . '</span>' : '';
		$out .= '</div>';
		if ( $a['showMessages'] && '' !== trim( (string) $row->message ) ) {
			$out .= '<p class="onf-donor__message">' . esc_html( wp_trim_words( $row->message, 60 ) ) . '</p>';
		}
		$meta = array( wp_date( 'M j, Y', strtotime( $row->gift_date ), new DateTimeZone( 'UTC' ) ) );
		if ( $show_player && $row->player_id ) {
			/* translators: %s: player name */
			$meta[] = sprintf( __( 'for %s', 'onf-core' ), get_the_title( (int) $row->player_id ) );
		}
		return $out . '<p class="onf-donor__meta">' . esc_html( implode( ' · ', $meta ) ) . '</p></li>';
	};
	$limit = max( 1, (int) $a['limit'] );
	$html .= '<ol class="onf-donors__list">' . implode( '', array_map( $item, array_slice( $rows, 0, $limit ) ) ) . '</ol>';
	if ( count( $rows ) > $limit ) {
		/* translators: %s: number of supporters */
		$html .= '<details class="onf-donors__more"><summary>' . esc_html( sprintf( __( 'Show all %s supporters', 'onf-core' ), number_format( count( $rows ) ) ) ) . '</summary>';
		$html .= '<ol class="onf-donors__list" start="' . ( $limit + 1 ) . '">' . implode( '', array_map( $item, array_slice( $rows, $limit ) ) ) . '</ol></details>';
	}
	return onf_block_wrap( 'onf-donors', $html );
}

/*
 * ------------------------------------------------------------------------------------------------
 * Leaderboard.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_leaderboard_block( $a, $content, $block ) {
	$post  = onf_block_post_id( $block );
	$event = (int) $a['event'];
	if ( ! $event && 'onf_event' === get_post_type( $post ) ) {
		$event = $post;
	}
	if ( ! $event ) {
		// The soonest event fundraising now (else open for registration) that has players.
		foreach ( array_merge( onf_query_events( array( 'fundraising' ) ), onf_query_events( array( 'registration' ) ) ) as $open ) {
			if ( onf_get_event_entries( $open ) ) {
				$event = $open;
				break;
			}
		}
	}
	if ( ! $event ) {
		return onf_block_note( __( 'Leaderboard: no event is open right now — pick an event in the block settings.', 'onf-core' ) );
	}
	$rows = onf_event_leaderboard( $event );
	if ( ! $rows ) {
		return onf_block_note( __( 'Leaderboard: no players in this event yet.', 'onf-core' ) );
	}
	$limit   = (int) $a['limit'];
	$more    = ! empty( $a['more'] ) && $limit > 0 && count( $rows ) > $limit;
	$grid    = 'grid' === $a['layout'];
	$rewards = $grid ? array() : onf_event_rewards( $event );

	$html = '';
	if ( '' !== trim( $a['heading'] ) ) {
		$html .= '<h2 class="onf-leaderboard__heading">' . esc_html( $a['heading'] ) . '</h2>';
	}
	if ( 'onf_event' !== get_post_type( $post ) || $event !== $post ) {
		$html .= '<p class="onf-leaderboard__event">' . onf_maybe_link( $event ) . '</p>';
	}
	// A name search when the whole roster is on the page (hidden without JavaScript; the list still works).
	if ( ( $more || $limit <= 0 ) && count( $rows ) > 12 ) {
		wp_enqueue_script( 'onf-roster-filter' );
		$html .= '<p class="onf-roster-filter" hidden><label class="screen-reader-text" for="onf-roster-filter-' . (int) $event . '">' . esc_html__( 'Find a player', 'onf-core' ) . '</label>'
			. '<input type="search" id="onf-roster-filter-' . (int) $event . '" placeholder="' . esc_attr__( 'Find a player by name…', 'onf-core' ) . '" autocomplete="off"></p>';
	}

	$item = static function ( $row, $i ) use ( $grid, $rewards ) {
		$thumb = get_the_post_thumbnail( $row->player_id, $grid ? 'medium' : 'thumbnail', array( 'class' => 'onf-leader__img', 'alt' => '' ) );
		if ( ! $thumb ) {
			$initials = implode( '', array_map( static fn( $w ) => mb_substr( $w, 0, 1 ), array_slice( preg_split( '/\s+/', trim( $row->name ) ), 0, 2 ) ) );
			$thumb    = '<span class="onf-leader__img onf-leader__img--initials" aria-hidden="true">' . esc_html( mb_strtoupper( $initials ) ) . '</span>';
		}
		$place  = $i + 1;
		$reward = '';
		if ( $rewards ) {
			// Quiet: a small picture (or gift icon) beside the place, only for players who have raised something.
			$r       = $rewards[ $place ] ?? null;
			$reward  = '<span class="onf-leader__reward">';
			$reward .= ( $r && $row->total > 0 ) ? onf_reward_icon( $r, $place ) : '';
			$reward .= '</span>';
		}
		return '<li class="onf-leader">'
			. '<span class="onf-leader__rank">' . $place . '</span>'
			. $reward
			. $thumb
			. '<span class="onf-leader__body">' . onf_maybe_link( $row->player_id, $row->name, 'onf-leader__name' )
			. onf_progress_bar( $row->total, $row->goal )
			. '</span>'
			. '<span class="onf-leader__amount">' . esc_html( onf_display_money( $row->total ) ) . '</span>'
			. '</li>';
	};

	$top   = $limit > 0 ? array_slice( $rows, 0, $limit ) : $rows;
	$class = 'onf-leaderboard__list' . ( $grid ? ' is-grid' : '' ) . ( $rewards ? ' has-rewards' : '' );
	$html .= '<ol class="' . $class . '">';
	foreach ( $top as $i => $row ) {
		$html .= $item( $row, $i );
	}
	$html .= '</ol>';
	if ( $more ) {
		/* translators: %d: number of players */
		$html .= '<details class="onf-leaderboard__more"><summary>' . esc_html( sprintf( __( 'Show all %d players', 'onf-core' ), count( $rows ) ) ) . '</summary>';
		$html .= '<ol class="' . $class . '" start="' . ( $limit + 1 ) . '">';
		foreach ( array_slice( $rows, $limit, null, true ) as $i => $row ) {
			$html .= $item( $row, $i );
		}
		$html .= '</ol></details>';
	} elseif ( $limit > 0 && count( $rows ) > $limit && $event !== $post && 'publish' === get_post_status( $event ) ) {
		/* translators: %d: number of players */
		$html .= '<p class="onf-leaderboard__all"><a href="' . esc_url( onf_event_players_url( $event ) ) . '">' . esc_html( sprintf( __( 'See all %d players', 'onf-core' ), count( $rows ) ) ) . '</a></p>';
	}
	if ( $rewards ) {
		$legend = array();
		foreach ( $rewards as $place => $r ) {
			if ( '' !== $r['label'] ) {
				$legend[] = onf_ordinal( $place ) . ' ' . $r['label'];
			}
		}
		if ( $legend ) {
			/* translators: %s: list of rewards, e.g. "1st ONF hoodie · 2nd T-shirt" */
			$html .= '<p class="onf-leaderboard__rewards">' . esc_html( sprintf( __( 'Thank-you gifts for our top fundraisers: %s', 'onf-core' ), implode( ' · ', $legend ) ) ) . '</p>';
		}
	}
	$extra = ! empty( $a['anchor'] ) ? array( 'id' => sanitize_html_class( $a['anchor'] ) ) : array();
	return onf_block_wrap( 'onf-leaderboard', $html, $extra );
}

/**
 * Top-fundraiser rewards for an event (set on the event edit screen).
 *
 * @return array place => [ label, image ] (attachment ID or 0), places 1–ONF_REWARD_PLACES.
 */
function onf_event_rewards( int $event_id ) {
	$saved = get_post_meta( $event_id, '_onf_rewards', true );
	$out   = array();
	foreach ( is_array( $saved ) ? $saved : array() as $place => $r ) {
		$place = (int) $place;
		if ( $place >= 1 && $place <= ONF_REWARD_PLACES && is_array( $r ) ) {
			$out[ $place ] = array(
				'label' => (string) ( $r['label'] ?? '' ),
				'image' => (int) ( $r['image'] ?? 0 ),
			);
		}
	}
	ksort( $out );
	return $out;
}

/**
 * The small reward marker beside a place: the reward's picture, else a gift icon.
 */
function onf_reward_icon( array $r, int $place ) {
	/* translators: 1: place (1st), 2: reward name */
	$text = '' !== $r['label'] ? sprintf( __( '%1$s place: %2$s', 'onf-core' ), onf_ordinal( $place ), $r['label'] ) : sprintf( __( '%s place reward', 'onf-core' ), onf_ordinal( $place ) );
	$img  = $r['image'] ? wp_get_attachment_image( $r['image'], 'thumbnail', false, array( 'alt' => $text, 'title' => $text, 'class' => 'onf-reward-img' ) ) : '';
	if ( $img ) {
		return $img;
	}
	return '<span class="onf-reward-gift" role="img" aria-label="' . esc_attr( $text ) . '" title="' . esc_attr( $text ) . '">'
		. '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20 7h-2.2A3 3 0 0 0 12 3.8 3 3 0 0 0 6.2 7H4a1 1 0 0 0-1 1v3a1 1 0 0 0 1 1h1v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8h1a1 1 0 0 0 1-1V8a1 1 0 0 0-1-1Zm-6-1.5a1.5 1.5 0 1 1 1.5 1.5H14V5.5ZM8.5 4A1.5 1.5 0 0 1 10 5.5V7H8.5a1.5 1.5 0 0 1 0-3ZM5 9h6v1H5V9Zm2 3h4v7H7v-7Zm10 7h-4v-7h4v7Zm2-9h-6V9h6v1Z"/></svg></span>';
}

/**
 * 1st, 2nd, 3rd, 4th …
 */
function onf_ordinal( int $n ) {
	$suffix = array( 'th', 'st', 'nd', 'rd' );
	$v      = $n % 100;
	return $n . ( $suffix[ ( $v - 20 ) % 10 ] ?? $suffix[ $v ] ?? $suffix[0] );
}

/*
 * ------------------------------------------------------------------------------------------------
 * Foundation total.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_foundation_total_block( $a, $content, $block ) {
	$sum   = onf_sum( array() );
	$since = (int) $a['since'] ? (int) $a['since'] : onf_first_gift_year();
	if ( $sum['total'] <= 0 ) {
		return onf_block_note( __( 'Foundation total: no gifts recorded yet.', 'onf-core' ) );
	}
	if ( 'stats' !== $a['layout'] ) {
		/* translators: 1: amount, 2: year */
		$html = '<p class="onf-total__line">' . sprintf( esc_html__( '%1$s raised since %2$s', 'onf-core' ), '<strong>' . esc_html( onf_display_money( $sum['total'] ) ) . '</strong>', esc_html( (string) $since ) ) . '</p>';
		return onf_block_wrap( 'onf-total', $html );
	}
	$events = (int) onf_totals_cache(
		'event_count',
		array(),
		static function () {
			global $wpdb;
			return (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT event_id) FROM ' . onf_gifts_table() . ' WHERE ' . onf_totals_where( array() ) . ' AND event_id > 0' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	);
	$stats = array(
		/* translators: %d: year */
		array( onf_display_money( $sum['total'] ), sprintf( __( 'raised since %d', 'onf-core' ), $since ) ),
		array( number_format( $sum['gifts'] ), __( 'gifts', 'onf-core' ) ),
		array( number_format( $sum['donors'] ), __( 'donors', 'onf-core' ) ),
		array( number_format( $events ), __( 'events', 'onf-core' ) ),
	);
	$html = '<dl class="onf-stats">';
	foreach ( $stats as $s ) {
		$html .= '<div class="onf-stat"><dt>' . esc_html( $s[1] ) . '</dt><dd>' . esc_html( $s[0] ) . '</dd></div>';
	}
	return onf_block_wrap( 'onf-total onf-total--stats', $html . '</dl>' );
}

/*
 * ------------------------------------------------------------------------------------------------
 * Player profile.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_player_profile_block( $a, $content, $block ) {
	$player = onf_block_post_id( $block );
	if ( ! $player || 'player' !== get_post_type( $player ) ) {
		return onf_block_note( __( 'Player profile: shows the player whose page this is.', 'onf-core' ) );
	}
	$meta = static fn( $key ) => trim( (string) get_post_meta( $player, $key, true ) );
	$opts = onf_field_groups()['player']['onf_player_profile']['fields'];

	switch ( $a['part'] ) {
		case 'backdrop':
			// Header background (Bob, 2026-12-02): a big faded copy of the player's logo, like the old design.
			$mark = (int) get_post_thumbnail_id( $player );
			if ( ! $mark || ! onf_is_logo_image( $mark ) ) {
				return '';
			}
			return '<div class="onf-player-backdrop" aria-hidden="true" style="' . esc_attr( '--onf-watermark:url("' . esc_url( (string) wp_get_attachment_image_url( $mark, 'large' ) ) . '")' ) . '"><span class="onf-player-backdrop__mark"></span></div>';

		case 'sponsor':
			// "Sponsored by" card above Supporters (Bob, 2026-12-02): the sponsor's logo, linked to their website.
			// Always shown for a sponsored player (not one of the "show on player pages" items).
			$s = onf_player_sponsor( $player );
			if ( ! $s ) {
				return '';
			}
			return onf_block_wrap( 'onf-player-sponsor', '<p class="onf-player-sponsor__label">' . esc_html__( 'Sponsored by', 'onf-core' ) . '</p><ul class="onf-player-sponsor__list">' . onf_sponsor_tile( $s, 'onf-player-sponsor__item' ) . '</ul>' );

		case 'photo':
			$thumb = (int) get_post_thumbnail_id( $player );
			$logo  = $thumb && onf_is_logo_image( $thumb );
			$img   = get_the_post_thumbnail( $player, 'large', array( 'class' => 'onf-player-photo__img' . ( $logo ? ' is-logo' : '' ) ) );
			if ( ! $img ) {
				$num = onf_entry_number( $player, onf_player_focus_event( $player ) );
				$img = '<div class="onf-player-photo__placeholder" role="img" aria-label="' . esc_attr( get_the_title( $player ) ) . '">'
					. '<span>' . esc_html( '' !== $num ? '#' . $num : mb_substr( get_the_title( $player ), 0, 1 ) ) . '</span></div>';
			}
			return onf_block_wrap( 'onf-player-photo', $img );

		case 'eyebrow':
			$bits = array();
			$num = onf_entry_number( $player, onf_player_focus_event( $player ) );
			if ( '' !== $num && onf_player_shows( $player, 'number' ) ) {
				$bits[] = '#' . $num;
			}
			if ( '' !== $meta( 'position' ) && onf_player_shows( $player, 'position' ) ) {
				$bits[] = $opts['position'][2][ $meta( 'position' ) ] ?? ucfirst( $meta( 'position' ) );
			}
			$current = onf_player_current_event( $player );
			if ( $current ) {
				$bits[] = get_the_title( $current );
			}
			return $bits ? onf_block_wrap( 'onf-eyebrow', esc_html( implode( ' · ', $bits ) ) ) : '';

		case 'facts':
			// Which facts show is set site-wide (Gifts → Settings) and per event (see player-fields.php).
			$values = array(
				'shot'              => array( __( 'Shoots', 'onf-core' ), $opts['shot'][2][ $meta( 'shot' ) ] ?? $meta( 'shot' ) ),
				'hometown'          => array( __( 'Hometown', 'onf-core' ), $meta( 'hometown' ) ),
				'size'              => array( __( 'Height / weight', 'onf-core' ), implode( ' · ', array_filter( array( $meta( 'height' ), '' !== $meta( 'weight' ) ? $meta( 'weight' ) . ' lbs' : '' ) ) ) ),
				'college'           => array( __( 'College', 'onf-core' ), onf_school_with_year( $meta( 'college' ), $meta( 'college_class' ) ) ),
				'high_school'       => array( __( 'High school', 'onf-core' ), onf_school_with_year( $meta( 'high_school' ), $meta( 'grad_year' ) ) ),
				'current_team'      => array( __( 'Current team', 'onf-core' ), $meta( 'current_team' ) ),
				'last_team'         => array( __( 'Last team', 'onf-core' ), $meta( 'last_team' ) ),
				'favorite_nhl_team' => array( __( 'Favorite NHL team', 'onf-core' ), $meta( 'favorite_nhl_team' ) ),
			);
			$facts  = array();
			foreach ( $values as $item => $pair ) {
				if ( onf_player_shows( $player, $item ) ) {
					$facts[ $pair[0] ] = $pair[1];
				}
			}
			$facts = array_filter( $facts, static fn( $v ) => '' !== $v );
			if ( ! $facts ) {
				return onf_block_note( __( 'Player profile: fill in the profile fields (right-hand side when editing the player) and they show here.', 'onf-core' ) );
			}
			$html = '<dl class="onf-facts">';
			foreach ( $facts as $label => $value ) {
				$html .= '<div class="onf-fact"><dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
			}
			return onf_block_wrap( 'onf-player-facts', $html . '</dl>' );

		case 'events':
			$entries = onf_get_player_entries( $player );
			if ( ! $entries ) {
				return onf_block_note( __( 'Player events: this player isn’t in any events yet.', 'onf-core' ) );
			}
			usort( $entries, static fn( $x, $y ) => onf_event_year( (int) $y->event_id ) <=> onf_event_year( (int) $x->event_id ) );
			$html = '<h2 class="onf-player-events__heading">' . esc_html__( 'Events', 'onf-core' ) . '</h2><ul class="onf-player-events__list">';
			foreach ( $entries as $entry ) {
				$raised = onf_sum(
					array(
						'player_id' => $player,
						'event_ids' => array( (int) $entry->event_id ),
					)
				)['total'];
				$html  .= '<li><span class="onf-player-events__name">' . onf_maybe_link( (int) $entry->event_id ) . '</span>'
					. '<span class="onf-player-events__raised">' . ( $raised > 0 ? esc_html( onf_display_money( $raised ) ) : '—' ) . '</span></li>';
			}
			$all   = onf_sum( array( 'player_id' => $player ) )['total'];
			$html .= '</ul>';
			if ( $all > 0 ) {
				$html .= '<p class="onf-player-events__total"><span>' . esc_html__( 'All-time', 'onf-core' ) . '</span><strong>' . esc_html( onf_display_money( $all ) ) . '</strong></p>';
			}
			return onf_block_wrap( 'onf-player-events', $html );

		case 'stats':
			$ep = absint( $meta( 'ep_id' ) );
			if ( $ep && ! onf_player_shows( $player, 'stats' ) ) {
				return onf_block_note( __( 'Stats: hidden for this player’s event (event → Show on player pages) or site-wide (Gifts → Settings → Player pages).', 'onf-core' ) );
			}
			if ( ! $ep ) {
				return onf_block_note( __( 'Stats: add the EliteProspects ID in the player profile to show stats here.', 'onf-core' ) );
			}
			$src = 'https://www.eliteprospects.com/iframe_player_stats_small.php?player=' . $ep;
			return onf_block_wrap(
				'onf-player-stats',
				'<h2 class="onf-player-stats__heading">' . esc_html__( 'Stats', 'onf-core' ) . '</h2>'
				. '<iframe class="onf-embed onf-embed--stats" src="' . esc_url( $src ) . '" loading="lazy" title="' . esc_attr__( 'Player statistics from EliteProspects', 'onf-core' ) . '" referrerpolicy="no-referrer-when-downgrade"></iframe>'
			);

		case 'alltime':
			$all = onf_sum( array( 'player_id' => $player ) )['total'];
			if ( $all <= 0 ) {
				return '';
			}
			/* translators: %s: amount */
			return onf_block_wrap( 'onf-alltime', sprintf( esc_html__( '%s raised all-time', 'onf-core' ), '<strong>' . esc_html( onf_display_money( $all ) ) . '</strong>' ) );
	}
	return '';
}

/*
 * ------------------------------------------------------------------------------------------------
 * Event details.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_event_details_block( $a, $content, $block ) {
	$post  = onf_block_post_id( $block );
	$event = (int) $a['event'] ? (int) $a['event'] : ( 'onf_event' === get_post_type( $post ) ? $post : 0 );
	if ( ! $event ) {
		return onf_block_note( __( 'Event details: shows on an event page, or pick an event in the block settings.', 'onf-core' ) );
	}
	$part = $a['part'];
	$html = '';
	if ( in_array( $part, array( 'all', 'eyebrow' ), true ) ) {
		$series = onf_event_series_id( $event );
		$bits   = array_filter( array( $series ? get_term( $series )->name : '', onf_event_status_label( $event ) ) );
		$html  .= $bits ? '<p class="onf-eyebrow">' . esc_html( implode( ' · ', $bits ) ) . '</p>' : '';
	}
	if ( in_array( $part, array( 'all', 'meta' ), true ) ) {
		$venue = trim( (string) get_post_meta( $event, 'venue', true ) );
		$html .= '<p class="onf-event-meta"><span class="onf-event-meta__dates">' . esc_html( onf_event_dates( $event ) ) . '</span>'
			. ( '' !== $venue ? '<span class="onf-event-meta__venue">' . esc_html( $venue ) . '</span>' : '' ) . '</p>';
	}
	if ( in_array( $part, array( 'all', 'buttons' ), true ) ) {
		$buttons = '';
		$status  = (string) get_post_meta( $event, 'status', true );
		$reg     = (string) get_post_meta( $event, 'registration_url', true );
		if ( 'registration' === $status && $reg ) {
			$buttons .= '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $reg ) . '">' . esc_html__( 'Register', 'onf-core' ) . '</a></div>';
		}
		if ( onf_event_is_open( $event ) && onf_event_has_players( $event ) ) {
			// Donors give on a player's page: send them to the roster. A finished event takes no more gifts.
			$style    = $buttons ? ' is-style-on-dark' : '';
			$buttons .= '<div class="wp-block-button' . $style . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url( onf_event_players_url( $event, $post ) ) . '">' . esc_html__( 'Find a player to support', 'onf-core' ) . '</a></div>';
		} elseif ( onf_event_is_open( $event ) ) {
			$style    = $buttons ? ' is-style-on-dark' : '';
			$href     = $event === $post ? '#onf-donate' : get_permalink( $event ) . '#onf-donate';
			$buttons .= '<div class="wp-block-button' . $style . '"><a class="wp-block-button__link wp-element-button" href="' . esc_url( $href ) . '">' . esc_html__( 'Donate', 'onf-core' ) . '</a></div>';
		}
		$html .= $buttons ? '<div class="wp-block-buttons onf-event-buttons">' . $buttons . '</div>' : '';
	}
	return '' !== $html ? onf_block_wrap( 'onf-event-details', $html ) : '';
}

/*
 * ------------------------------------------------------------------------------------------------
 * Event & fund cards.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_cards_block( $a, $content, $block ) {
	$series = (int) $a['series'] ? (int) $a['series'] : onf_block_series_context();
	if ( 'funds' === $a['source'] ) {
		$ids = array_values(
			array_filter(
				array_map(
					'intval',
					get_posts(
						array(
							'post_type'      => 'onf_fund',
							'post_status'    => 'publish',
							'posts_per_page' => -1,
							'orderby'        => 'title',
							'order'          => 'ASC',
							'fields'         => 'ids',
						)
					)
				),
				static fn( $id ) => (bool) get_post_meta( $id, 'active', true )
			)
		);
	} elseif ( 'past' === $a['source'] ) {
		$ids = onf_query_events( array( 'closed', '' ), $series );
	} else {
		$ids = onf_public_open_events( $series );
	}
	if ( (int) $a['limit'] > 0 ) {
		$ids = array_slice( $ids, 0, (int) $a['limit'] );
	}
	if ( ! $ids ) {
		$what = array(
			'active' => __( 'Cards: no published events are open right now (status Registration open or Fundraising).', 'onf-core' ),
			'past'   => __( 'Cards: no published past events yet (publish closed events to list them here).', 'onf-core' ),
			'funds'  => __( 'Cards: no published funds are accepting gifts.', 'onf-core' ),
		);
		return onf_block_note( $what[ $a['source'] ] ?? '' );
	}

	$html = '' !== trim( $a['heading'] ) ? '<h2 class="onf-cards__heading">' . esc_html( $a['heading'] ) . '</h2>' : '';
	$html .= '<ul class="onf-cards__list">';
	foreach ( $ids as $id ) {
		$is_fund = 'onf_fund' === get_post_type( $id );
		$url     = get_permalink( $id );
		$img     = get_the_post_thumbnail( $id, 'medium_large', array( 'alt' => '' ) );
		$media   = $img ? $img : '<span class="onf-card__placeholder"><img src="' . esc_url( ONF_CORE_URL . 'assets/onf-mark-white.svg' ) . '" alt=""></span>';
		$html   .= '<li class="onf-card"><a class="onf-card__media" href="' . esc_url( $url ) . '" tabindex="-1" aria-hidden="true">' . $media . '</a><div class="onf-card__body">';

		if ( $is_fund ) {
			$event  = onf_series_current_event( (int) get_post_meta( $id, 'series', true ) );
			$filter = array_filter(
				array(
					'fund_ids'  => array( $id ),
					'event_ids' => $event ? array( $event ) : null,
				)
			);
			$sum    = onf_sum( $filter )['total'];
			$goal   = (float) get_post_meta( $id, 'goal', true );
			$html  .= '<p class="onf-card__eyebrow">' . esc_html( $event ? get_the_title( $event ) : __( 'Fund', 'onf-core' ) ) . '</p>';
			$html  .= '<h3 class="onf-card__title"><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>';
			$excerpt = get_the_excerpt( $id );
			$html  .= $excerpt ? '<p class="onf-card__meta">' . esc_html( wp_trim_words( $excerpt, 20 ) ) . '</p>' : '';
			$html  .= $sum > 0 ? '<p class="onf-card__raised"><strong>' . esc_html( onf_display_money( $sum ) ) . '</strong> ' . esc_html__( 'raised', 'onf-core' ) . '</p>' . onf_progress_bar( $sum, $goal ) : '';
			$html  .= '<p class="onf-card__cta"><a class="onf-card__button" href="' . esc_url( $url . '#onf-donate' ) . '">' . esc_html__( 'Give', 'onf-core' ) . '</a></p>';
		} else {
			$open   = onf_event_is_open( $id );
			$sum    = onf_sum( array( 'event_ids' => array( $id ) ) );
			$goal   = (float) get_post_meta( $id, 'goal', true );
			$players   = count( onf_get_event_entries( $id ) );
			/* translators: %s: number of players */
			$eyebrow   = $open ? onf_event_status_label( $id ) : ( $players ? sprintf( _n( '%s player', '%s players', $players, 'onf-core' ), number_format( $players ) ) : '' );
			$html  .= $eyebrow ? '<p class="onf-card__eyebrow">' . esc_html( $eyebrow ) . '</p>' : '';
			$html  .= '<h3 class="onf-card__title"><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $id ) ) . '</a></h3>';
			$venue  = trim( (string) get_post_meta( $id, 'venue', true ) );
			$html  .= '<p class="onf-card__meta">' . esc_html( implode( ' · ', array_filter( array( onf_event_dates( $id ), $venue ) ) ) ) . '</p>';
			if ( $sum['total'] > 0 ) {
				$html .= '<p class="onf-card__raised"><strong>' . esc_html( onf_display_money( $sum['total'] ) ) . '</strong> ' . esc_html__( 'raised', 'onf-core' );
				$html .= $sum['donors'] ? ' <span>· ' . esc_html( sprintf( /* translators: %s: donors */ _n( '%s donor', '%s donors', $sum['donors'], 'onf-core' ), number_format( $sum['donors'] ) ) ) . '</span>' : '';
				$html .= '</p>';
			}
			if ( $open ) {
				$html .= $sum['total'] > 0 ? onf_progress_bar( $sum['total'], $goal ) : '';
				// Registration open also takes gifts, so such a card shows Register and Donate side by side.
				$reg  = 'registration' === get_post_meta( $id, 'status', true ) ? (string) get_post_meta( $id, 'registration_url', true ) : '';
				$give = $players ? onf_event_players_url( $id ) : $url . '#onf-donate'; // With a roster, gifts happen on player pages.
				$html .= '<p class="onf-card__cta">';
				if ( $reg ) {
					$html .= '<a class="onf-card__button" href="' . esc_url( $reg ) . '">' . esc_html__( 'Register', 'onf-core' ) . '</a>'
						. '<a class="onf-card__button onf-card__button--outline" href="' . esc_url( $give ) . '">' . esc_html__( 'Donate', 'onf-core' ) . '</a>';
				} else {
					$label = $players ? __( 'Find a player to support', 'onf-core' ) : __( 'Donate', 'onf-core' );
					$html .= '<a class="onf-card__button" href="' . esc_url( $give ) . '">' . esc_html( $label ) . '</a>';
				}
				$html .= '</p>';
			}
		}
		$html .= '</div></li>';
	}
	$extra = ! empty( $a['anchor'] ) ? array( 'id' => sanitize_html_class( $a['anchor'] ) ) : array();
	return onf_block_wrap( 'onf-cards onf-cards--' . sanitize_html_class( $a['source'] ), $html . '</ul>', $extra );
}

/*
 * ------------------------------------------------------------------------------------------------
 * Series totals.
 * ------------------------------------------------------------------------------------------------
 */

function onf_render_series_totals_block( $a, $content, $block ) {
	$series = (int) $a['series'] ? (int) $a['series'] : onf_block_series_context();
	if ( ! $series ) {
		return onf_block_note( __( 'Series totals: shows on a series page, or pick a series in the block settings.', 'onf-core' ) );
	}
	$grid = onf_series_grid_data( $series );
	if ( ! $grid['cols'] ) {
		return onf_block_note( __( 'Series totals: no gifts in this series yet.', 'onf-core' ) );
	}
	$years = array_count_values( wp_list_pluck( $grid['rows'], 'year' ) );
	$down  = array();
	$html  = '<table class="onf-series-table"><thead><tr><th scope="col">' . esc_html__( 'Year', 'onf-core' ) . '</th>';
	foreach ( $grid['cols'] as $label ) {
		$html .= '<th scope="col">' . esc_html( $label ) . '</th>';
	}
	$html .= '<th scope="col">' . esc_html__( 'Total', 'onf-core' ) . '</th></tr></thead><tbody>';
	foreach ( array_reverse( $grid['rows'], true ) as $event_id => $row ) {
		$label = $years[ $row['year'] ] > 1 ? $row['title'] : (string) $row['year'];
		$html .= '<tr><th scope="row">' . onf_maybe_link( (int) $event_id, $label ) . '</th>';
		foreach ( array_keys( $grid['cols'] ) as $col ) {
			$v            = $row['cells'][ $col ] ?? 0;
			$down[ $col ] = ( $down[ $col ] ?? 0 ) + $v;
			$html        .= '<td>' . esc_html( $v ? onf_display_money( $v ) : '—' ) . '</td>';
		}
		$html .= '<td><strong>' . esc_html( onf_display_money( array_sum( $row['cells'] ) ) ) . '</strong></td></tr>';
	}
	$html .= '</tbody><tfoot><tr><th scope="row">' . esc_html__( 'All years', 'onf-core' ) . '</th>';
	foreach ( array_keys( $grid['cols'] ) as $col ) {
		$html .= '<td>' . esc_html( onf_display_money( $down[ $col ] ?? 0 ) ) . '</td>';
	}
	$html .= '<td><strong>' . esc_html( onf_display_money( array_sum( $down ) ) ) . '</strong></td></tr></tfoot></table>';
	return onf_block_wrap( 'onf-series-totals', $html );
}

// A photo-year event already shows its photos as a grid; its card image isn't repeated large above it.
add_filter(
	'render_block_core/post-featured-image',
	static function ( $html ) {
		return is_singular( 'onf_event' ) && get_post_meta( get_queried_object_id(), '_onf_photo_page', true ) ? '' : $html;
	}
);

/*
 * ------------------------------------------------------------------------------------------------
 * Staff (Bob, 2026-12-01): photo cards for the board, committee and honorary board, each linking to its
 * profile (/staff/name/); and the details strip on a profile.
 * ------------------------------------------------------------------------------------------------
 */
function onf_staff_page_url() {
	$page = get_page_by_path( 'staff' );
	return $page && 'publish' === $page->post_status ? get_permalink( $page ) : '';
}

function onf_render_people_block( $a ) {
	$people = get_posts(
		array(
			'post_type'      => 'onf_person',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'orderby'        => array(
				'menu_order' => 'ASC',
				'title'      => 'ASC',
			),
		)
	);
	$groups = onf_person_groups();
	$want   = (string) $a['group'];
	$by     = array();
	foreach ( $people as $p ) {
		$g = (string) get_post_meta( $p->ID, 'group', true );
		$g = isset( $groups[ $g ] ) ? $g : 'board';
		if ( '' === $want || $want === $g ) {
			$by[ $g ][] = $p;
		}
	}
	if ( ! $by ) {
		return onf_block_note( __( 'Staff: no published staff profiles yet (Staff → Add New).', 'onf-core' ) );
	}
	$html = '' !== trim( (string) $a['heading'] ) ? '<h2 class="onf-people__heading">' . esc_html( $a['heading'] ) . '</h2>' : '';
	foreach ( array_keys( $groups ) as $g ) {
		if ( empty( $by[ $g ] ) ) {
			continue;
		}
		if ( '' === $want ) {
			$html .= '<h3 class="onf-people__group">' . esc_html( $groups[ $g ] ) . '</h3>';
		}
		$html .= '<ul class="onf-people">';
		foreach ( $by[ $g ] as $p ) {
			$img  = get_the_post_thumbnail( $p->ID, 'medium', array( 'class' => 'onf-people__img', 'alt' => '' ) );
			if ( ! $img ) {
				$initials = implode( '', array_map( static fn( $w ) => mb_substr( $w, 0, 1 ), array_slice( preg_split( '/\s+/', trim( $p->post_title ) ), 0, 2 ) ) );
				$img      = '<span class="onf-people__img onf-people__img--initials" aria-hidden="true">' . esc_html( mb_strtoupper( $initials ) ) . '</span>';
			}
			$role  = trim( (string) get_post_meta( $p->ID, 'role', true ) );
			$html .= '<li class="onf-people__person"><a class="onf-people__link" href="' . esc_url( get_permalink( $p ) ) . '">' . $img
				. '<span class="onf-people__name">' . esc_html( $p->post_title ) . '</span>'
				. ( '' !== $role ? '<span class="onf-people__role">' . esc_html( $role ) . '</span>' : '' )
				. '</a></li>';
		}
		$html .= '</ul>';
	}
	return onf_block_wrap( 'onf-people-wrap', $html );
}

function onf_render_person_details_block( $a, $content, $block ) {
	$id = onf_block_post_id( $block );
	if ( 'onf_person' !== get_post_type( $id ) ) {
		return onf_block_note( __( 'Staff profile details: shows on a staff profile.', 'onf-core' ) );
	}
	$role   = trim( (string) get_post_meta( $id, 'role', true ) );
	$groups = onf_person_groups();
	$group  = $groups[ (string) get_post_meta( $id, 'group', true ) ] ?? '';
	$links  = array();
	$li     = trim( (string) get_post_meta( $id, 'linkedin', true ) );
	if ( '' !== $li ) {
		$links[] = '<a href="' . esc_url( $li ) . '" target="_blank" rel="noopener">' . esc_html__( 'LinkedIn', 'onf-core' ) . '</a>';
	}
	$email = trim( (string) get_post_meta( $id, 'email', true ) );
	if ( '' !== $email && get_post_meta( $id, 'show_email', true ) ) {
		$links[] = '<a href="mailto:' . esc_attr( antispambot( $email ) ) . '">' . esc_html( antispambot( $email ) ) . '</a>';
	}
	$html  = '' !== $role ? '<p class="onf-person__role">' . esc_html( $role ) . '</p>' : '';
	$html .= '' !== $group && $group !== $role ? '<p class="onf-person__group">' . esc_html( $group ) . '</p>' : '';
	$html .= $links ? '<p class="onf-person__links">' . implode( ' · ', $links ) . '</p>' : '';
	$staff = onf_staff_page_url();
	$html .= $staff ? '<p class="onf-person__back"><a href="' . esc_url( $staff ) . '">' . esc_html__( '← All staff', 'onf-core' ) . '</a></p>' : '';
	return onf_block_wrap( 'onf-person', $html );
}

/*
 * ------------------------------------------------------------------------------------------------
 * Roster table (Bob, 2026-12-02): the event's players as a table — one per team when teams are set —
 * under the Top fundraisers cards, with a printable version (event address + ?onf_roster=print).
 * Columns follow the event's "Show on player pages" choices and only appear when someone has a value.
 * Event details → "Roster table on the event page" can hide it. Also [onf_roster event="123"].
 * ------------------------------------------------------------------------------------------------
 */

/**
 * @return array [ teams => [ team => rows[] ], columns => [ key => label ] ]
 */
function onf_roster_data( int $event ) {
	$items     = onf_event_player_items( $event )['items'];
	$shown     = null === $items ? onf_player_items_sitewide() : $items;
	$shows     = static fn( $item ) => in_array( $item, $shown, true );
	$positions = array(
		'forward'    => 'F',
		'defenseman' => 'D',
		'goaltender' => 'G',
	);
	$rows = array();
	foreach ( onf_get_event_entries( $event ) as $entry ) {
		$id     = (int) $entry->player_id;
		$m      = static fn( $k ) => trim( (string) get_post_meta( $id, $k, true ) );
		$rows[] = array(
			'id'          => $id,
			'team_group'  => trim( (string) ( $entry->team ?? '' ) ),
			'number'      => $shows( 'number' ) ? ( '' !== trim( (string) ( $entry->number ?? '' ) ) ? trim( $entry->number ) : ltrim( $m( 'jersey' ), '#' ) ) : '',
			'name'        => $entry->player_name,
			'position'    => $shows( 'position' ) ? ( $positions[ $m( 'position' ) ] ?? '' ) : '',
			'shot'        => $shows( 'shot' ) ? strtoupper( substr( $m( 'shot' ), 0, 1 ) ) : '',
			'height'      => $shows( 'size' ) ? $m( 'height' ) : '',
			'weight'      => $shows( 'size' ) ? $m( 'weight' ) : '',
			'hometown'    => $shows( 'hometown' ) ? $m( 'hometown' ) : '',
			'team'        => $shows( 'last_team' ) && '' !== $m( 'last_team' ) ? $m( 'last_team' ) : ( $shows( 'current_team' ) ? $m( 'current_team' ) : '' ),
			'college'     => $shows( 'college' ) ? onf_school_with_year( $m( 'college' ), $m( 'college_class' ) ) : '',
			'high_school' => $shows( 'high_school' ) ? onf_school_with_year( $m( 'high_school' ), $m( 'grad_year' ) ) : '',
		);
	}
	$labels  = array(
		'number'      => '#',
		'name'        => __( 'Name', 'onf-core' ),
		'position'    => __( 'Pos', 'onf-core' ),
		'shot'        => __( 'Shoots', 'onf-core' ),
		'height'      => __( 'Ht', 'onf-core' ),
		'weight'      => __( 'Wt', 'onf-core' ),
		'hometown'    => __( 'Hometown', 'onf-core' ),
		'team'        => __( 'Team', 'onf-core' ),
		'college'     => __( 'College', 'onf-core' ),
		'high_school' => __( 'High school', 'onf-core' ),
	);
	$columns = array();
	foreach ( $labels as $key => $label ) {
		if ( 'name' === $key || array_filter( array_column( $rows, $key ), 'strlen' ) ) {
			$columns[ $key ] = $label;
		}
	}
	usort(
		$rows,
		static function ( $x, $y ) {
			$nx = (int) $x['number'];
			$ny = (int) $y['number'];
			$lx = strtolower( (string) preg_replace( '/^.*\s/', '', $x['name'] ) );
			$ly = strtolower( (string) preg_replace( '/^.*\s/', '', $y['name'] ) );
			return ( 0 === $nx ) <=> ( 0 === $ny ) ?: $nx <=> $ny ?: strcmp( $lx, $ly );
		}
	);
	$teams = array();
	foreach ( $rows as $row ) {
		$teams[ $row['team_group'] ][] = $row;
	}
	uksort( $teams, static fn( $x, $y ) => ( '' === $x ) <=> ( '' === $y ) ?: strnatcasecmp( $x, $y ) );
	return array(
		'teams'   => $teams,
		'columns' => $columns,
	);
}

function onf_roster_tables( int $event, bool $links ) {
	$data = onf_roster_data( $event );
	if ( ! $data['teams'] ) {
		return '';
	}
	$has_teams = count( array_filter( array_keys( $data['teams'] ), 'strlen' ) ) > 0;
	$html      = '';
	foreach ( $data['teams'] as $team => $rows ) {
		if ( $has_teams ) {
			$html .= '<h3 class="onf-roster-table__team">' . esc_html( '' !== $team ? $team : __( 'Players', 'onf-core' ) ) . '</h3>';
		}
		$html .= '<div class="onf-roster-table__scroll"><table class="onf-roster-table"><thead><tr>';
		foreach ( $data['columns'] as $key => $label ) {
			$html .= '<th scope="col" class="is-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</th>';
		}
		$html .= '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			$html .= '<tr>';
			foreach ( array_keys( $data['columns'] ) as $key ) {
				$value = 'name' === $key && $links ? onf_maybe_link( $row['id'], $row['name'] ) : esc_html( $row[ $key ] );
				$html .= 'name' === $key ? '<th scope="row" class="is-name">' . $value . '</th>' : '<td class="is-' . esc_attr( $key ) . '">' . $value . '</td>';
			}
			$html .= '</tr>';
		}
		$html .= '</tbody></table></div>';
	}
	return $html;
}

function onf_roster_print_url( int $event ) {
	return add_query_arg( 'onf_roster', 'print', get_permalink( $event ) );
}

function onf_render_roster_table_block( $a, $content = '', $block = null ) {
	$post  = $block ? onf_block_post_id( $block ) : 0;
	$event = ! empty( $a['event'] ) ? (int) $a['event'] : ( 'onf_event' === get_post_type( $post ) ? $post : 0 );
	if ( ! $event || 'hide' === get_post_meta( $event, 'roster_table', true ) ) {
		return '';
	}
	$tables = onf_roster_tables( $event, true );
	if ( '' === $tables ) {
		return '';
	}
	$heading = '' !== trim( (string) ( $a['heading'] ?? '' ) ) ? $a['heading'] : __( 'Roster', 'onf-core' );
	$html    = '<div class="onf-roster-table__head"><h2 class="onf-roster-table__heading">' . esc_html( $heading ) . '</h2>'
		. '<a class="onf-roster-table__print" href="' . esc_url( onf_roster_print_url( $event ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Printable roster', 'onf-core' ) . '</a></div>'
		. $tables;
	$extra = ! empty( $a['anchor'] ) ? array( 'id' => sanitize_html_class( $a['anchor'] ) ) : array();
	return onf_block_wrap( 'onf-roster-table-wrap', $html, $extra );
}

add_action(
	'init',
	static function () {
		add_shortcode(
			'onf_roster',
			static fn( $atts ) => onf_render_roster_table_block( shortcode_atts( array( 'event' => 0, 'heading' => '' ), $atts ) )
		);
	}
);

// The printable roster: a plain page (logo, event, date, tables), no site header or footer.
add_action(
	'template_redirect',
	static function () {
		if ( ! is_singular( 'onf_event' ) || 'print' !== sanitize_key( wp_unslash( $_GET['onf_roster'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view.
			return;
		}
		$event  = get_queried_object_id();
		$tables = onf_roster_tables( $event, false );
		$where  = implode( ' · ', array_filter( array( onf_event_dates( $event ), trim( (string) get_post_meta( $event, 'venue', true ) ) ) ) );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?php echo esc_html( sprintf( /* translators: %s: event */ __( '%s roster', 'onf-core' ), get_the_title( $event ) ) ); ?></title>
<style>
body{font:14px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#111418;margin:24px;}
header{display:flex;align-items:center;gap:16px;border-bottom:3px solid #0C2A3B;padding-bottom:12px;margin-bottom:16px}
header img{height:44px;width:auto}
h1{font-size:22px;margin:0;color:#0C2A3B}
.where{margin:2px 0 0;color:#54595F}
h3{font-size:16px;margin:20px 0 6px;color:#0C2A3B}
table{border-collapse:collapse;width:100%;margin-bottom:8px}
th,td{border-bottom:1px solid #E5E5E5;padding:5px 8px;text-align:left;vertical-align:top}
thead th{background:#0C2A3B;color:#fff;font-size:12px;text-transform:uppercase;letter-spacing:.5px}
tbody tr:nth-child(even){background:#F2F2F2}
.is-number{width:3em;text-align:right}
tbody th{font-weight:600}
.bar{margin-bottom:16px}
.bar button{font:inherit;padding:6px 14px;background:#0C2A3B;color:#fff;border:0;border-radius:4px;cursor:pointer}
footer{margin-top:20px;color:#7A7A7A;font-size:12px}
@media print{body{margin:0}.bar{display:none}thead th{-webkit-print-color-adjust:exact;print-color-adjust:exact}tbody tr:nth-child(even){-webkit-print-color-adjust:exact;print-color-adjust:exact}tr{break-inside:avoid}@page{margin:12mm}}
</style></head><body>
<div class="bar"><button type="button" onclick="window.print()"><?php esc_html_e( 'Print', 'onf-core' ); ?></button></div>
<header><img src="<?php echo esc_url( ONF_CORE_URL . 'assets/onf-login-logo.svg' ); ?>" alt="Open Net Foundation"><div><h1><?php echo esc_html( get_the_title( $event ) ); ?> — <?php esc_html_e( 'Roster', 'onf-core' ); ?></h1><?php echo '' !== $where ? '<p class="where">' . esc_html( $where ) . '</p>' : ''; ?></div></header>
<?php echo '' !== $tables ? $tables : '<p>' . esc_html__( 'No players yet.', 'onf-core' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
<footer><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) . ' · ' . wp_date( get_option( 'date_format' ) ) ); ?></footer>
</body></html>
		<?php
		exit;
	}
);

/*
 * ------------------------------------------------------------------------------------------------
 * Event sponsors ("Presented by" logos in the event header; set in the event's Event sponsors box).
 * ------------------------------------------------------------------------------------------------
 */
/**
 * The event's sponsors for display: [ sponsor, name, image, url, dark ] each. Rows point at a Sponsor
 * (unpublished ones are skipped); rows saved before Sponsors existed hold their own logo/name/website.
 */
function onf_event_sponsors( int $event ) {
	$saved = get_post_meta( $event, '_onf_sponsors', true );
	$out   = array();
	foreach ( is_array( $saved ) ? $saved : array() as $row ) {
		if ( ! empty( $row['sponsor'] ) ) {
			$data = onf_sponsor_data( (int) $row['sponsor'] );
			if ( $data ) {
				$out[] = $data;
			}
		} elseif ( ! empty( $row['image'] ) || ! empty( $row['name'] ) ) {
			$out[] = array(
				'sponsor' => 0,
				'image'   => (int) ( $row['image'] ?? 0 ),
				'name'    => (string) ( $row['name'] ?? '' ),
				'url'     => (string) ( $row['url'] ?? '' ),
				'dark'    => empty( $row['dark'] ) ? 0 : 1,
			);
		}
	}
	return $out;
}

function onf_render_event_sponsors_block( $a, $content = '', $block = null ) {
	$post  = $block ? onf_block_post_id( $block ) : 0;
	$event = ! empty( $a['event'] ) ? (int) $a['event'] : ( 'onf_event' === get_post_type( $post ) ? $post : 0 );
	$list  = $event ? onf_event_sponsors( $event ) : array();
	if ( ! $list ) {
		return onf_block_note( __( 'Event sponsors: add logos in the event’s Event sponsors box.', 'onf-core' ) );
	}
	$label = '' !== trim( (string) ( $a['label'] ?? '' ) ) ? $a['label'] : __( 'Presented by', 'onf-core' );
	// At most 3 a row, rows as even as they can be: 4 → 2+2, 5 → 3+2.
	$count = count( $list );
	$cols  = $count <= 3 ? $count : (int) ceil( $count / ceil( $count / 3 ) );
	$html  = '<p class="onf-event-sponsors__label">' . esc_html( $label ) . '</p><ul class="onf-event-sponsors__list" style="--onf-cols:' . (int) $cols . '">';
	foreach ( $list as $s ) {
		$img = $s['image'] ? wp_get_attachment_image( (int) $s['image'], 'medium_large', false, array( 'alt' => $s['name'], 'class' => 'onf-event-sponsors__img', 'sizes' => '300px' ) ) : '<span class="onf-event-sponsors__name">' . esc_html( $s['name'] ) . '</span>';
		$img = $s['url'] ? '<a href="' . esc_url( $s['url'] ) . '" target="_blank" rel="noopener" title="' . esc_attr( $s['name'] ) . '">' . $img . '</a>' : $img;
		$html .= '<li class="onf-event-sponsors__item' . ( ! empty( $s['dark'] ) ? ' is-dark' : '' ) . '">' . $img . '</li>';
	}
	return onf_block_wrap( 'onf-event-sponsors', $html . '</ul>' );
}
