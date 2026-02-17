<?php
/**
 * TBM_Bracket – Bracket math, generation, advancement, and helpers.
 *
 * This class is intentionally stateless; every method is static and operates
 * on data passed in, making it easy to test and reason about.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Bracket {

    /* ------------------------------------------------------------------
     * BRACKET GENERATION
     * ----------------------------------------------------------------*/

    /**
     * Generate a complete bracket structure from an ordered list of player IDs.
     *
     * @param int[]  $player_ids     Ordered array of player post IDs (order = seed).
     * @param string $seeding_method 'manual' or 'random'.
     * @return array {
     *     @type array $matches      Flat array of match arrays.
     *     @type int   $total_rounds Number of rounds.
     * }
     */
    public static function generate_bracket( array $player_ids, $seeding_method = 'manual', $open_reg = false, $forced_size = 0 ) {

        if ( 'random' === $seeding_method ) {
            shuffle( $player_ids );
        }

        $num_players  = count( $player_ids );
        $bracket_size = $forced_size > 0 ? $forced_size : self::next_power_of_two( $num_players );
        $total_rounds = (int) log( $bracket_size, 2 );
        $num_byes     = $bracket_size - $num_players;

        // Build the canonical seed order for proper bracket placement.
        $seed_order = self::build_seed_order( $bracket_size );

        // Map seeds to player IDs (or null for byes).
        // Top seeds (1 … $num_byes) get first-round byes.
        // We place real players in every seed slot, then null-out the
        // *opponent* of the top seeds. The standard seeding algorithm
        // already pairs seed 1 vs seed $bracket_size, seed 2 vs $bracket_size-1, etc.
        // So seed positions > $num_players become nulls (byes), which means
        // the top seeds naturally face those byes.
        $seed_to_player = array();
        for ( $s = 1; $s <= $bracket_size; $s++ ) {
            if ( $s <= $num_players ) {
                $seed_to_player[ $s ] = $player_ids[ $s - 1 ];
            } else {
                $seed_to_player[ $s ] = null; // bye — this is the "ghost" opponent
            }
        }

        // Build first-round match-ups from the seed order.
        // $seed_order is an array of seed numbers in bracket-position order.
        // Pair them sequentially: [0] vs [1], [2] vs [3], …
        $first_round_count = $bracket_size / 2;

        // Generate all match shells for every round.
        $matches = array();
        for ( $round = 1; $round <= $total_rounds; $round++ ) {
            $matches_in_round = $bracket_size / pow( 2, $round );
            for ( $pos = 1; $pos <= $matches_in_round; $pos++ ) {
                $match_id      = "r{$round}_m{$pos}";
                $next_match_id = null;
                if ( $round < $total_rounds ) {
                    $next_pos      = (int) ceil( $pos / 2 );
                    $next_match_id = 'r' . ( $round + 1 ) . '_m' . $next_pos;
                }

                $matches[] = array(
                    'id'             => $match_id,
                    'round'          => $round,
                    'position'       => $pos,
                    'player_1_id'    => null,
                    'player_2_id'    => null,
                    'player_1_score' => null,
                    'player_2_score' => null,
                    'winner_id'      => null,
                    'next_match_id'  => $next_match_id,
                    'status'         => 'pending',
                    'scheduled_date' => null,
                );
            }
        }

        // Place players into the first-round matches.
        for ( $i = 0; $i < $first_round_count; $i++ ) {
            $seed_a = $seed_order[ $i * 2 ];
            $seed_b = $seed_order[ $i * 2 + 1 ];

            $player_a = $seed_to_player[ $seed_a ];
            $player_b = $seed_to_player[ $seed_b ];

            $match_idx = $i; // first $first_round_count entries in $matches are round 1.
            $matches[ $match_idx ]['player_1_id'] = $player_a;
            $matches[ $match_idx ]['player_2_id'] = $player_b;

            // Determine initial status.
            if ( null === $player_a && null === $player_b ) {
                if ( $open_reg ) {
                    // Both slots open for late registration.
                    $matches[ $match_idx ]['status'] = 'open';
                } else {
                    // Double bye — shouldn't happen with valid input.
                    $matches[ $match_idx ]['status'] = 'bye';
                }
            } elseif ( null === $player_a || null === $player_b ) {
                if ( $open_reg ) {
                    // One slot filled, one open for late registration.
                    $matches[ $match_idx ]['status'] = 'open';
                } else {
                    // Standard bye — auto-advance the real player.
                    $matches[ $match_idx ]['status'] = 'bye';
                    $real_player = $player_a ?? $player_b;
                    $matches[ $match_idx ]['winner_id'] = $real_player;
                }
            } else {
                $matches[ $match_idx ]['status'] = 'ready';
            }
        }

        // Auto-advance bye winners into the next round (skip for open reg).
        if ( ! $open_reg ) {
            $bye_advances = array();
            foreach ( $matches as $match ) {
                if ( 'bye' === $match['status'] && $match['winner_id'] && $match['next_match_id'] ) {
                    $bye_advances[] = array(
                        'source_match_id' => $match['id'],
                        'player_id'       => $match['winner_id'],
                    );
                }
            }
            foreach ( $bye_advances as $adv ) {
                $matches = self::place_in_next_match( $matches, $adv['source_match_id'], $adv['player_id'] );
            }
        }

        // Re-evaluate statuses for round 2+ matches that may now have both players.
        $matches = self::refresh_statuses( $matches );

        return array(
            'matches'      => $matches,
            'total_rounds' => $total_rounds,
            'player_ids'   => $player_ids, // Returned so caller can save the actual seed order (shuffled if random).
        );
    }

    /* ------------------------------------------------------------------
     * MATCH FIELD SETTER
     * ----------------------------------------------------------------*/

    /**
     * Set an arbitrary field on a match by ID.
     *
     * @param array  $matches   Current matches array.
     * @param string $match_id  Target match ID.
     * @param string $field     Field name.
     * @param mixed  $value     Value to set.
     * @return array Updated matches.
     */
    public static function set_match_field( array $matches, $match_id, $field, $value ) {
        $idx = self::find_match_index( $matches, $match_id );
        if ( false !== $idx ) {
            $matches[ $idx ][ $field ] = $value;
        }
        return $matches;
    }

    /* ------------------------------------------------------------------
     * ADVANCEMENT / CLEARING
     * ----------------------------------------------------------------*/

    /**
     * Advance a winner for a given match.
     *
     * @param array    $matches   Current matches array.
     * @param string   $match_id  Match to update.
     * @param int      $winner_id Player post ID of the winner.
     * @param array    $scores    Optional. [ 'player_1_score' => int, 'player_2_score' => int ].
     * @return array Updated matches.
     */
    public static function advance_winner( array $matches, $match_id, $winner_id, $scores = array() ) {

        $idx = self::find_match_index( $matches, $match_id );
        if ( false === $idx ) {
            return $matches;
        }

        $matches[ $idx ]['winner_id'] = $winner_id;
        $matches[ $idx ]['status']    = 'completed';

        if ( ! empty( $scores['player_1_score'] ) || '0' === (string) ( $scores['player_1_score'] ?? '' ) ) {
            $matches[ $idx ]['player_1_score'] = (int) $scores['player_1_score'];
        }
        if ( ! empty( $scores['player_2_score'] ) || '0' === (string) ( $scores['player_2_score'] ?? '' ) ) {
            $matches[ $idx ]['player_2_score'] = (int) $scores['player_2_score'];
        }

        // Place winner into the next match.
        if ( $matches[ $idx ]['next_match_id'] ) {
            $matches = self::place_in_next_match( $matches, $match_id, $winner_id );
        }

        $matches = self::refresh_statuses( $matches );

        return $matches;
    }

    /**
     * Clear the result of a match, cascading forward through the bracket.
     *
     * @param array  $matches  Current matches array.
     * @param string $match_id Match to clear.
     * @return array Updated matches.
     */
    public static function clear_result( array $matches, $match_id ) {

        $idx = self::find_match_index( $matches, $match_id );
        if ( false === $idx ) {
            return $matches;
        }

        $old_winner = $matches[ $idx ]['winner_id'];
        if ( ! $old_winner ) {
            return $matches;
        }

        // Clear this match.
        $matches[ $idx ]['winner_id']      = null;
        $matches[ $idx ]['player_1_score'] = null;
        $matches[ $idx ]['player_2_score'] = null;
        $matches[ $idx ]['status']         = 'ready';

        // Remove winner from the next match and cascade.
        $next_id = $matches[ $idx ]['next_match_id'];
        if ( $next_id ) {
            $matches = self::remove_from_next_match( $matches, $next_id, $old_winner );
        }

        $matches = self::refresh_statuses( $matches );

        return $matches;
    }

    /* ------------------------------------------------------------------
     * HELPERS
     * ----------------------------------------------------------------*/

    /**
     * Find a match by ID and return it.
     */
    public static function get_match( array $matches, $match_id ) {
        $idx = self::find_match_index( $matches, $match_id );
        return ( false !== $idx ) ? $matches[ $idx ] : null;
    }

    /**
     * Get all matches for a given round.
     */
    public static function get_round_matches( array $matches, $round ) {
        return array_values(
            array_filter( $matches, function ( $m ) use ( $round ) {
                return (int) $m['round'] === (int) $round;
            } )
        );
    }

    /**
     * Human-readable round label.
     */
    public static function get_round_label( $round, $total_rounds ) {
        $rounds_left = $total_rounds - $round;

        if ( 0 === $rounds_left ) {
            return __( 'Final', 'tournament-bracket-manager' );
        }
        if ( 1 === $rounds_left ) {
            return __( 'Semifinals', 'tournament-bracket-manager' );
        }
        if ( 2 === $rounds_left ) {
            return __( 'Quarterfinals', 'tournament-bracket-manager' );
        }

        return sprintf(
            /* translators: %d: round number */
            __( 'Round %d', 'tournament-bracket-manager' ),
            $round
        );
    }

    /**
     * Return an array of match IDs a given player has appeared in.
     */
    public static function get_player_path( array $matches, $player_id ) {
        $path = array();
        foreach ( $matches as $m ) {
            if ( (int) $m['player_1_id'] === (int) $player_id || (int) $m['player_2_id'] === (int) $player_id ) {
                $path[] = $m['id'];
            }
        }
        return $path;
    }

    /**
     * Check if the final match has a winner.
     */
    public static function is_tournament_complete( array $matches ) {
        foreach ( $matches as $m ) {
            if ( null === $m['next_match_id'] ) {
                // This is the final.
                return ! empty( $m['winner_id'] );
            }
        }
        return false;
    }

    /**
     * Count matches by status.
     *
     * @return array [ 'total' => int, 'completed' => int, 'ready' => int, 'pending' => int, 'bye' => int ]
     */
    public static function get_match_counts( array $matches ) {
        $counts = array(
            'total'     => count( $matches ),
            'completed' => 0,
            'ready'     => 0,
            'pending'   => 0,
            'bye'       => 0,
        );
        foreach ( $matches as $m ) {
            if ( isset( $counts[ $m['status'] ] ) ) {
                $counts[ $m['status'] ]++;
            }
        }
        return $counts;
    }

    /**
     * Determine the current round being played (first round with a "ready" match).
     */
    public static function get_current_round( array $matches ) {
        foreach ( $matches as $m ) {
            if ( 'ready' === $m['status'] ) {
                return $m['round'];
            }
        }
        // All done or none ready? Return the highest round.
        $max = 1;
        foreach ( $matches as $m ) {
            if ( $m['round'] > $max ) {
                $max = $m['round'];
            }
        }
        return $max;
    }

    /* ------------------------------------------------------------------
     * INTERNAL UTILITIES
     * ----------------------------------------------------------------*/

    /**
     * Find the array index of a match by its ID.
     */
    public static function find_match_index( array $matches, $match_id ) {
        foreach ( $matches as $i => $m ) {
            if ( $m['id'] === $match_id ) {
                return $i;
            }
        }
        return false;
    }

    /**
     * Place a player into the correct slot of the next match.
     *
     * Convention: the winner of an odd-positioned match goes into player_1
     * of the next match; even-positioned goes into player_2.
     */
    private static function place_in_next_match( array $matches, $source_match_id, $player_id ) {
        $src_idx = self::find_match_index( $matches, $source_match_id );
        if ( false === $src_idx ) {
            return $matches;
        }

        $next_id = $matches[ $src_idx ]['next_match_id'];
        if ( ! $next_id ) {
            return $matches;
        }

        $next_idx = self::find_match_index( $matches, $next_id );
        if ( false === $next_idx ) {
            return $matches;
        }

        // Odd position → player 1 slot; even position → player 2 slot.
        $src_pos = $matches[ $src_idx ]['position'];
        if ( $src_pos % 2 === 1 ) {
            $matches[ $next_idx ]['player_1_id'] = $player_id;
        } else {
            $matches[ $next_idx ]['player_2_id'] = $player_id;
        }

        return $matches;
    }

    /**
     * Remove a player from a next-round match and cascade forward.
     */
    private static function remove_from_next_match( array $matches, $match_id, $player_id ) {
        $idx = self::find_match_index( $matches, $match_id );
        if ( false === $idx ) {
            return $matches;
        }

        // Remove the player from whichever slot they occupy.
        if ( (int) $matches[ $idx ]['player_1_id'] === (int) $player_id ) {
            $matches[ $idx ]['player_1_id'] = null;
        } elseif ( (int) $matches[ $idx ]['player_2_id'] === (int) $player_id ) {
            $matches[ $idx ]['player_2_id'] = null;
        }

        // If this match had a completed result featuring the removed player, cascade.
        if ( $matches[ $idx ]['winner_id'] ) {
            $cascade_winner = $matches[ $idx ]['winner_id'];
            $matches[ $idx ]['winner_id']      = null;
            $matches[ $idx ]['player_1_score'] = null;
            $matches[ $idx ]['player_2_score'] = null;
            $matches[ $idx ]['status']         = 'pending';

            if ( $matches[ $idx ]['next_match_id'] ) {
                $matches = self::remove_from_next_match( $matches, $matches[ $idx ]['next_match_id'], $cascade_winner );
            }
        }

        return $matches;
    }

    /**
     * Refresh the status field on every match based on current slot occupancy.
     */
    private static function refresh_statuses( array $matches ) {
        foreach ( $matches as &$m ) {
            // Don't touch completed or bye matches.
            if ( 'completed' === $m['status'] || 'bye' === $m['status'] ) {
                continue;
            }

            $has_p1 = ! empty( $m['player_1_id'] );
            $has_p2 = ! empty( $m['player_2_id'] );

            if ( $has_p1 && $has_p2 ) {
                $m['status'] = 'ready';
            } else {
                $m['status'] = 'pending';
            }
        }
        unset( $m );

        return $matches;
    }

    /**
     * Return the smallest power of 2 that is >= $n.
     */
    private static function next_power_of_two( $n ) {
        $p = 2;
        while ( $p < $n ) {
            $p *= 2;
        }
        return $p;
    }

    /**
     * Build a standard tournament seed-order array for a given bracket size.
     *
     * Returns an array of seed numbers ordered by bracket position so that
     * seed 1 is at the top, seed 2 is at the bottom half, and the bracket
     * unfolds correctly. The classic algorithm recursively splits the bracket.
     *
     * For bracket size 8 the result is: [1, 8, 4, 5, 2, 7, 3, 6].
     * Paired: 1v8, 4v5, 2v7, 3v6 — standard tournament seeding.
     *
     * @param int $size Power-of-two bracket size.
     * @return int[] Seed numbers in bracket-position order.
     */
    private static function build_seed_order( $size ) {
        if ( 1 === $size ) {
            return array( 1 );
        }

        $half  = $size / 2;
        $prev  = self::build_seed_order( $half );
        $order = array();

        foreach ( $prev as $seed ) {
            $order[] = $seed;
            $order[] = $size + 1 - $seed;
        }

        return $order;
    }
}
