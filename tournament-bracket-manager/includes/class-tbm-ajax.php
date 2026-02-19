<?php
/**
 * TBM_Ajax – All AJAX / admin-ajax handlers.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Ajax {

    public function __construct() {
        // Admin-side endpoints (Phase 1).
        add_action( 'wp_ajax_tbm_search_players',    array( $this, 'search_players' ) );
        add_action( 'wp_ajax_tbm_start_tournament',   array( $this, 'start_tournament' ) );
        add_action( 'wp_ajax_tbm_reset_tournament',   array( $this, 'reset_tournament' ) );
        add_action( 'wp_ajax_tbm_reseed_tournament',  array( $this, 'reseed_tournament' ) );

        // Frontend endpoints (Phase 2 – stubbed).
        add_action( 'wp_ajax_tbm_advance_winner', array( $this, 'advance_winner' ) );
        add_action( 'wp_ajax_tbm_clear_result',   array( $this, 'clear_result' ) );
        add_action( 'wp_ajax_tbm_update_match_date', array( $this, 'update_match_date' ) );
        add_action( 'wp_ajax_tbm_assign_player',  array( $this, 'assign_player' ) );
        add_action( 'wp_ajax_tbm_remove_player_from_match', array( $this, 'remove_player_from_match' ) );
        add_action( 'wp_ajax_tbm_search_players_frontend', array( $this, 'search_players_frontend' ) );
    }

    /* ==================================================================
     * PLAYER SEARCH
     * ================================================================*/

    /**
     * AJAX: search the `players` CPT by title.
     */
    public function search_players() {
        check_ajax_referer( 'tbm_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        $exclude = isset( $_POST['exclude'] ) ? array_map( 'absint', (array) $_POST['exclude'] ) : array();

        if ( strlen( $search ) < 2 ) {
            wp_send_json_success( array() );
        }

        $args = array(
            'post_type'      => 'player',
            'post_status'    => 'publish',
            's'              => $search,
            'posts_per_page' => 20,
            'orderby'        => 'title',
            'order'          => 'ASC',
        );

        if ( ! empty( $exclude ) ) {
            $args['post__not_in'] = $exclude;
        }

        $query   = new WP_Query( $args );
        $results = array();

        foreach ( $query->posts as $player ) {
            $thumb = get_the_post_thumbnail_url( $player->ID, 'thumbnail' );
            if ( ! $thumb ) {
                $thumb = TBM_PLUGIN_URL . 'assets/images/default-player.svg';
            }

            $results[] = array(
                'id'        => $player->ID,
                'name'      => $player->post_title,
                'thumbnail' => $thumb,
            );
        }

        wp_send_json_success( $results );
    }

    /**
     * AJAX: search players from the frontend bracket (uses bracket nonce).
     */
    public function search_players_frontend() {
        check_ajax_referer( 'tbm_bracket_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $search  = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
        if ( strlen( $search ) < 2 ) {
            wp_send_json_success( array( 'players' => array() ) );
        }

        $args = array(
            'post_type'      => 'player',
            'post_status'    => 'publish',
            'posts_per_page' => 10,
            's'              => $search,
            'orderby'        => 'title',
            'order'          => 'ASC',
        );

        $query   = new WP_Query( $args );
        $results = array();
        foreach ( $query->posts as $player ) {
            $thumb = get_the_post_thumbnail_url( $player->ID, 'thumbnail' );
            if ( ! $thumb ) {
                $thumb = TBM_PLUGIN_URL . 'assets/images/default-player.svg';
            }
            $results[] = array(
                'id'        => $player->ID,
                'name'      => $player->post_title,
                'thumbnail' => $thumb,
            );
        }

        wp_send_json_success( array( 'players' => $results ) );
    }

    /* ==================================================================
     * START TOURNAMENT
     * ================================================================*/

    /**
     * AJAX: start a tournament – generate bracket from selected players.
     */
    public function start_tournament() {
        check_ajax_referer( 'tbm_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id  = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;
        $player_ids     = isset( $_POST['player_ids'] ) ? array_map( 'absint', (array) $_POST['player_ids'] ) : array();
        $seeding_method = isset( $_POST['seeding_method'] ) ? sanitize_text_field( wp_unslash( $_POST['seeding_method'] ) ) : 'manual';
        $score_enabled  = isset( $_POST['score_enabled'] ) && '1' === $_POST['score_enabled'];
        $schedule_mode  = isset( $_POST['schedule_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['schedule_mode'] ) ) : 'classic';
        $open_reg       = isset( $_POST['open_registration'] ) && $_POST['open_registration'] === '1';
        $bracket_size   = isset( $_POST['bracket_size'] ) ? absint( $_POST['bracket_size'] ) : 0;

        // If a bracket size is explicitly set, open registration is implied.
        if ( $bracket_size > 0 ) {
            $open_reg = true;
        }

        // Validate tournament exists.
        $post = get_post( $tournament_id );
        if ( ! $post || 'tournament' !== $post->post_type ) {
            wp_send_json_error( array( 'message' => __( 'Invalid tournament.', 'tournament-bracket-manager' ) ) );
        }

        // Auto-publish if the post is still an auto-draft or draft.
        if ( in_array( $post->post_status, array( 'auto-draft', 'draft' ), true ) ) {
            $title = $post->post_title;
            if ( ! $title || 'Auto Draft' === $title ) {
                $title = __( 'Tournament', 'tournament-bracket-manager' ) . ' ' . $tournament_id;
            }
            wp_update_post( array(
                'ID'          => $tournament_id,
                'post_status' => 'publish',
                'post_title'  => $title,
            ) );
        }

        // Validate minimum players.
        $min_players = $open_reg ? 0 : 4;
        if ( count( $player_ids ) < $min_players ) {
            wp_send_json_error( array(
                'message' => sprintf(
                    /* translators: %d: minimum player count */
                    __( 'A minimum of %d players is required.', 'tournament-bracket-manager' ),
                    $min_players
                ),
            ) );
        }

        // Validate that all IDs are real players.
        foreach ( $player_ids as $pid ) {
            if ( 'player' !== get_post_type( $pid ) ) {
                wp_send_json_error( array(
                    'message' => sprintf(
                        /* translators: %d: invalid post ID */
                        __( 'Invalid player ID: %d', 'tournament-bracket-manager' ),
                        $pid
                    ),
                ) );
            }
        }

        // Validate seeding method.
        if ( ! in_array( $seeding_method, array( 'manual', 'random' ), true ) ) {
            $seeding_method = 'manual';
        }

        // Validate schedule mode.
        if ( ! in_array( $schedule_mode, array( 'classic', 'scheduled' ), true ) ) {
            $schedule_mode = 'classic';
        }

        // Validate bracket size (must be a power of 2, or 0 for auto).
        $valid_sizes = array( 0, 8, 16, 32, 64 );
        if ( ! in_array( $bracket_size, $valid_sizes, true ) ) {
            $bracket_size = 0;
        }

        // If bracket size is set, ensure we have enough room.
        if ( $bracket_size > 0 && count( $player_ids ) > $bracket_size ) {
            wp_send_json_error( array(
                'message' => sprintf(
                    __( 'Too many players (%1$d) for a %2$d-player bracket.', 'tournament-bracket-manager' ),
                    count( $player_ids ),
                    $bracket_size
                ),
            ) );
        }

        // Generate the bracket.
        $result       = TBM_Bracket::generate_bracket( $player_ids, $seeding_method, $open_reg, $bracket_size );
        $matches      = $result['matches'];
        $total_rounds = $result['total_rounds'];
        $seeded_ids   = $result['player_ids']; // May be shuffled if random seeding.

        // Save meta.
        update_post_meta( $tournament_id, '_tbm_status', 'started' );
        update_post_meta( $tournament_id, '_tbm_player_ids', $seeded_ids );
        update_post_meta( $tournament_id, '_tbm_seeding_method', $seeding_method );
        update_post_meta( $tournament_id, '_tbm_score_enabled', $score_enabled ? '1' : '0' );
        update_post_meta( $tournament_id, '_tbm_schedule_mode', $schedule_mode );
        update_post_meta( $tournament_id, '_tbm_open_registration', $open_reg ? '1' : '0' );
        update_post_meta( $tournament_id, '_tbm_bracket_size', $bracket_size );
        update_post_meta( $tournament_id, '_tbm_matches', $matches );
        update_post_meta( $tournament_id, '_tbm_total_rounds', $total_rounds );
        update_post_meta( $tournament_id, '_tbm_match_version', 1 );

        wp_send_json_success( array(
            'message' => __( 'Tournament started.', 'tournament-bracket-manager' ),
        ) );
    }

    /* ==================================================================
     * RESET TOURNAMENT
     * ================================================================*/

    /**
     * AJAX: reset a tournament – regenerate bracket, keep players/seeding.
     */
    public function reset_tournament() {
        check_ajax_referer( 'tbm_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;

        if ( ! $tournament_id || 'tournament' !== get_post_type( $tournament_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid tournament.', 'tournament-bracket-manager' ) ) );
        }

        $player_ids     = get_post_meta( $tournament_id, '_tbm_player_ids', true );
        $seeding_method = get_post_meta( $tournament_id, '_tbm_seeding_method', true );
        $open_reg       = get_post_meta( $tournament_id, '_tbm_open_registration', true ) === '1';
        $bracket_size   = (int) get_post_meta( $tournament_id, '_tbm_bracket_size', true );

        if ( empty( $player_ids ) || ! is_array( $player_ids ) ) {
            wp_send_json_error( array( 'message' => __( 'No players found for this tournament.', 'tournament-bracket-manager' ) ) );
        }

        // Re-generate (re-randomizes if random seeding).
        $result = TBM_Bracket::generate_bracket( $player_ids, $seeding_method, $open_reg, $bracket_size );

        update_post_meta( $tournament_id, '_tbm_status', 'started' );
        update_post_meta( $tournament_id, '_tbm_player_ids', $result['player_ids'] );
        update_post_meta( $tournament_id, '_tbm_matches', $result['matches'] );
        update_post_meta( $tournament_id, '_tbm_total_rounds', $result['total_rounds'] );

        $version = (int) get_post_meta( $tournament_id, '_tbm_match_version', true );
        update_post_meta( $tournament_id, '_tbm_match_version', $version + 1 );

        wp_send_json_success( array(
            'message' => __( 'Tournament has been reset.', 'tournament-bracket-manager' ),
        ) );
    }

    /* ==================================================================
     * RE-SEED TOURNAMENT
     * ================================================================*/

    /**
     * AJAX: move tournament back to draft so players and seeding can change.
     */
    public function reseed_tournament() {
        check_ajax_referer( 'tbm_admin_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;

        if ( ! $tournament_id || 'tournament' !== get_post_type( $tournament_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid tournament.', 'tournament-bracket-manager' ) ) );
        }

        update_post_meta( $tournament_id, '_tbm_status', 'draft' );
        delete_post_meta( $tournament_id, '_tbm_matches' );
        delete_post_meta( $tournament_id, '_tbm_total_rounds' );

        wp_send_json_success( array(
            'message' => __( 'Tournament returned to draft. You may now modify players and seeding.', 'tournament-bracket-manager' ),
        ) );
    }

    /* ==================================================================
     * FRONTEND – ADVANCE WINNER  (Phase 2)
     * ================================================================*/

    /**
     * AJAX: advance a match winner from the frontend bracket.
     *
     * TODO: Implement in Phase 2.
     */
    public function advance_winner() {
        check_ajax_referer( 'tbm_bracket_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;
        $match_id      = isset( $_POST['match_id'] ) ? sanitize_text_field( wp_unslash( $_POST['match_id'] ) ) : '';
        $winner_id     = isset( $_POST['winner_id'] ) ? absint( $_POST['winner_id'] ) : 0;
        $p1_score      = isset( $_POST['player_1_score'] ) ? sanitize_text_field( wp_unslash( $_POST['player_1_score'] ) ) : '';
        $p2_score      = isset( $_POST['player_2_score'] ) ? sanitize_text_field( wp_unslash( $_POST['player_2_score'] ) ) : '';

        if ( ! $tournament_id || ! $match_id || ! $winner_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing required fields.', 'tournament-bracket-manager' ) ) );
        }

        $matches = get_post_meta( $tournament_id, '_tbm_matches', true );
        if ( empty( $matches ) || ! is_array( $matches ) ) {
            wp_send_json_error( array( 'message' => __( 'No bracket data found.', 'tournament-bracket-manager' ) ) );
        }

        $match = TBM_Bracket::get_match( $matches, $match_id );
        if ( ! $match ) {
            wp_send_json_error( array( 'message' => __( 'Match not found.', 'tournament-bracket-manager' ) ) );
        }

        if ( (int) $match['player_1_id'] !== $winner_id && (int) $match['player_2_id'] !== $winner_id ) {
            wp_send_json_error( array( 'message' => __( 'Winner must be one of the match participants.', 'tournament-bracket-manager' ) ) );
        }

        $scores = array();
        if ( '' !== $p1_score ) {
            $scores['player_1_score'] = $p1_score;
        }
        if ( '' !== $p2_score ) {
            $scores['player_2_score'] = $p2_score;
        }

        // Save scheduled date if provided.
        $scheduled_date = isset( $_POST['scheduled_date'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_date'] ) ) : '';
        if ( $scheduled_date ) {
            $matches = TBM_Bracket::set_match_field( $matches, $match_id, 'scheduled_date', $scheduled_date );
        }

        $matches = TBM_Bracket::advance_winner( $matches, $match_id, $winner_id, $scores );

        update_post_meta( $tournament_id, '_tbm_matches', $matches );

        // Update tournament status.
        if ( TBM_Bracket::is_tournament_complete( $matches ) ) {
            update_post_meta( $tournament_id, '_tbm_status', 'completed' );
        } else {
            $current_status = get_post_meta( $tournament_id, '_tbm_status', true );
            if ( 'started' === $current_status ) {
                update_post_meta( $tournament_id, '_tbm_status', 'in_progress' );
            }
        }

        $version = (int) get_post_meta( $tournament_id, '_tbm_match_version', true );
        update_post_meta( $tournament_id, '_tbm_match_version', $version + 1 );

        // Return rendered bracket HTML.
        $frontend = TBM_Plugin::get_instance()->frontend;
        $html     = $frontend->render_bracket_html( $tournament_id );

        wp_send_json_success( array(
            'message' => __( 'Winner advanced.', 'tournament-bracket-manager' ),
            'html'    => $html,
        ) );
    }

    /* ==================================================================
     * FRONTEND – CLEAR RESULT  (Phase 2)
     * ================================================================*/

    /**
     * AJAX: clear a match result from the frontend bracket.
     *
     * TODO: Complete HTML rendering in Phase 2.
     */
    public function clear_result() {
        check_ajax_referer( 'tbm_bracket_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;
        $match_id      = isset( $_POST['match_id'] ) ? sanitize_text_field( wp_unslash( $_POST['match_id'] ) ) : '';

        if ( ! $tournament_id || ! $match_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing required fields.', 'tournament-bracket-manager' ) ) );
        }

        $matches = get_post_meta( $tournament_id, '_tbm_matches', true );
        if ( empty( $matches ) || ! is_array( $matches ) ) {
            wp_send_json_error( array( 'message' => __( 'No bracket data found.', 'tournament-bracket-manager' ) ) );
        }

        $matches = TBM_Bracket::clear_result( $matches, $match_id );

        update_post_meta( $tournament_id, '_tbm_matches', $matches );

        // Status can never be "completed" after a clear.
        $current_status = get_post_meta( $tournament_id, '_tbm_status', true );
        if ( 'completed' === $current_status ) {
            update_post_meta( $tournament_id, '_tbm_status', 'in_progress' );
        }

        $version = (int) get_post_meta( $tournament_id, '_tbm_match_version', true );
        update_post_meta( $tournament_id, '_tbm_match_version', $version + 1 );

        // Return rendered bracket HTML.
        $frontend = TBM_Plugin::get_instance()->frontend;
        $html     = $frontend->render_bracket_html( $tournament_id );

        wp_send_json_success( array(
            'message' => __( 'Result cleared.', 'tournament-bracket-manager' ),
            'html'    => $html,
        ) );
    }

    /* ==================================================================
     * FRONTEND – UPDATE MATCH DATE
     * ================================================================*/

    /**
     * AJAX: set or clear a match's scheduled date.
     */
    public function update_match_date() {
        check_ajax_referer( 'tbm_bracket_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id  = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;
        $match_id       = isset( $_POST['match_id'] ) ? sanitize_text_field( wp_unslash( $_POST['match_id'] ) ) : '';
        $scheduled_date = isset( $_POST['scheduled_date'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_date'] ) ) : '';

        if ( ! $tournament_id || ! $match_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing required fields.', 'tournament-bracket-manager' ) ) );
        }

        $matches = get_post_meta( $tournament_id, '_tbm_matches', true );
        if ( empty( $matches ) || ! is_array( $matches ) ) {
            wp_send_json_error( array( 'message' => __( 'No bracket data found.', 'tournament-bracket-manager' ) ) );
        }

        // Validate date format (YYYY-MM-DD) or allow empty to clear.
        if ( $scheduled_date && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $scheduled_date ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid date format.', 'tournament-bracket-manager' ) ) );
        }

        $matches = TBM_Bracket::set_match_field( $matches, $match_id, 'scheduled_date', $scheduled_date ?: null );

        update_post_meta( $tournament_id, '_tbm_matches', $matches );

        $frontend = TBM_Plugin::get_instance()->frontend;
        $html     = $frontend->render_bracket_html( $tournament_id );

        wp_send_json_success( array(
            'message' => __( 'Date updated.', 'tournament-bracket-manager' ),
            'html'    => $html,
        ) );
    }

    /* ==================================================================
     * FRONTEND – ASSIGN PLAYER TO OPEN SLOT
     * ================================================================*/

    /**
     * AJAX: assign a player to an open slot in the bracket.
     */
    public function assign_player() {
        check_ajax_referer( 'tbm_bracket_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id  = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;
        $match_id       = isset( $_POST['match_id'] ) ? sanitize_text_field( wp_unslash( $_POST['match_id'] ) ) : '';
        $player_id      = isset( $_POST['player_id'] ) ? absint( $_POST['player_id'] ) : 0;
        $scheduled_date = isset( $_POST['scheduled_date'] ) ? sanitize_text_field( wp_unslash( $_POST['scheduled_date'] ) ) : '';

        if ( ! $tournament_id || ! $match_id || ! $player_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing required fields.', 'tournament-bracket-manager' ) ) );
        }

        // Validate the player exists.
        if ( 'player' !== get_post_type( $player_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid player.', 'tournament-bracket-manager' ) ) );
        }

        $matches = get_post_meta( $tournament_id, '_tbm_matches', true );
        if ( empty( $matches ) || ! is_array( $matches ) ) {
            wp_send_json_error( array( 'message' => __( 'No bracket data found.', 'tournament-bracket-manager' ) ) );
        }

        $match = TBM_Bracket::get_match( $matches, $match_id );
        if ( ! $match ) {
            wp_send_json_error( array( 'message' => __( 'Match not found.', 'tournament-bracket-manager' ) ) );
        }

        if ( 'completed' === $match['status'] ) {
            wp_send_json_error( array( 'message' => __( 'Cannot assign players to a completed match.', 'tournament-bracket-manager' ) ) );
        }

        if ( $match['player_1_id'] && $match['player_2_id'] ) {
            wp_send_json_error( array( 'message' => __( 'Both slots are already filled.', 'tournament-bracket-manager' ) ) );
        }

        // Duplicate check: ensure this player isn't already placed elsewhere in the bracket.
        foreach ( $matches as $m ) {
            if ( $m['id'] === $match_id ) {
                continue;
            }
            if ( (int) $m['player_1_id'] === $player_id || (int) $m['player_2_id'] === $player_id ) {
                wp_send_json_error( array( 'message' => __( 'This player is already in the bracket.', 'tournament-bracket-manager' ) ) );
            }
        }

        // Place the player in the first empty slot.
        $idx = TBM_Bracket::find_match_index( $matches, $match_id );
        if ( ! $matches[ $idx ]['player_1_id'] ) {
            $matches[ $idx ]['player_1_id'] = $player_id;
        } elseif ( ! $matches[ $idx ]['player_2_id'] ) {
            $matches[ $idx ]['player_2_id'] = $player_id;
        } else {
            wp_send_json_error( array( 'message' => __( 'Both slots are already filled.', 'tournament-bracket-manager' ) ) );
        }

        // If both slots are now filled, change status to ready.
        if ( $matches[ $idx ]['player_1_id'] && $matches[ $idx ]['player_2_id'] ) {
            $matches[ $idx ]['status'] = 'ready';
        }

        // Save scheduled date if provided.
        if ( $scheduled_date && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $scheduled_date ) ) {
            $matches[ $idx ]['scheduled_date'] = $scheduled_date;
        }

        // Add player to the tournament's player list.
        $player_ids = get_post_meta( $tournament_id, '_tbm_player_ids', true ) ?: array();
        if ( ! in_array( $player_id, $player_ids, true ) ) {
            $player_ids[] = $player_id;
            update_post_meta( $tournament_id, '_tbm_player_ids', $player_ids );
        }

        update_post_meta( $tournament_id, '_tbm_matches', $matches );

        $frontend = TBM_Plugin::get_instance()->frontend;
        $html     = $frontend->render_bracket_html( $tournament_id );

        wp_send_json_success( array(
            'message' => __( 'Player assigned.', 'tournament-bracket-manager' ),
            'html'    => $html,
        ) );
    }

    /* ==================================================================
     * FRONTEND – REMOVE PLAYER FROM MATCH SLOT
     * ================================================================*/

    public function remove_player_from_match() {
        check_ajax_referer( 'tbm_bracket_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'tournament-bracket-manager' ) ), 403 );
        }

        $tournament_id = isset( $_POST['tournament_id'] ) ? absint( $_POST['tournament_id'] ) : 0;
        $match_id      = isset( $_POST['match_id'] ) ? sanitize_text_field( wp_unslash( $_POST['match_id'] ) ) : '';
        $player_id     = isset( $_POST['player_id'] ) ? absint( $_POST['player_id'] ) : 0;

        if ( ! $tournament_id || ! $match_id || ! $player_id ) {
            wp_send_json_error( array( 'message' => __( 'Missing required fields.', 'tournament-bracket-manager' ) ) );
        }

        $matches = get_post_meta( $tournament_id, '_tbm_matches', true );
        if ( empty( $matches ) || ! is_array( $matches ) ) {
            wp_send_json_error( array( 'message' => __( 'No bracket data found.', 'tournament-bracket-manager' ) ) );
        }

        $idx = TBM_Bracket::find_match_index( $matches, $match_id );
        if ( false === $idx ) {
            wp_send_json_error( array( 'message' => __( 'Match not found.', 'tournament-bracket-manager' ) ) );
        }

        // Only allow removal from round 1 matches that haven't been completed.
        if ( 'completed' === $matches[ $idx ]['status'] ) {
            wp_send_json_error( array( 'message' => __( 'Cannot remove players from a completed match.', 'tournament-bracket-manager' ) ) );
        }

        // Remove the player from whichever slot they're in.
        $removed = false;
        if ( (int) $matches[ $idx ]['player_1_id'] === $player_id ) {
            $matches[ $idx ]['player_1_id'] = null;
            $removed = true;
        } elseif ( (int) $matches[ $idx ]['player_2_id'] === $player_id ) {
            $matches[ $idx ]['player_2_id'] = null;
            $removed = true;
        }

        if ( ! $removed ) {
            wp_send_json_error( array( 'message' => __( 'Player not found in this match.', 'tournament-bracket-manager' ) ) );
        }

        // Reset match status: if no players, open; if one player, open; if both, ready.
        if ( $matches[ $idx ]['player_1_id'] && $matches[ $idx ]['player_2_id'] ) {
            $matches[ $idx ]['status'] = 'ready';
        } else {
            $matches[ $idx ]['status'] = 'open';
        }
        $matches[ $idx ]['winner_id'] = null;

        update_post_meta( $tournament_id, '_tbm_matches', $matches );

        $frontend = TBM_Plugin::get_instance()->frontend;
        $html     = $frontend->render_bracket_html( $tournament_id );

        wp_send_json_success( array(
            'message' => __( 'Player removed.', 'tournament-bracket-manager' ),
            'html'    => $html,
        ) );
    }
}
