<?php
/**
 * TBM_Admin – Admin screens, meta boxes, list-table customisations.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Admin {

    public function __construct() {
        add_action( 'add_meta_boxes',            array( $this, 'register_meta_boxes' ) );
        add_action( 'admin_enqueue_scripts',     array( $this, 'enqueue_assets' ) );
        add_action( 'save_post_tournament',      array( $this, 'save_tournament' ), 10, 2 );

        // List-table customisations.
        add_filter( 'manage_tournament_posts_columns',       array( $this, 'list_columns' ) );
        add_action( 'manage_tournament_posts_custom_column', array( $this, 'list_column_content' ), 10, 2 );
        add_filter( 'post_row_actions',                      array( $this, 'row_actions' ), 10, 2 );

        // Handle quick row-action links.
        add_action( 'admin_init', array( $this, 'handle_row_actions' ) );
    }

    /* ------------------------------------------------------------------
     * ENQUEUE
     * ----------------------------------------------------------------*/

    public function enqueue_assets( $hook ) {
        global $post_type;

        if ( 'tournament' !== $post_type ) {
            return;
        }

        // Common admin styles for list table + edit screen.
        wp_enqueue_style(
            'tbm-admin',
            TBM_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            TBM_VERSION
        );

        // Only load JS on the edit screen, not the list table.
        if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
            wp_enqueue_script( 'jquery-ui-sortable' );
            wp_enqueue_script(
                'tbm-admin',
                TBM_PLUGIN_URL . 'assets/js/admin.js',
                array( 'jquery', 'jquery-ui-sortable' ),
                TBM_VERSION,
                true
            );

            wp_localize_script( 'tbm-admin', 'tbmAdmin', array(
                'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
                'nonce'       => wp_create_nonce( 'tbm_admin_nonce' ),
                'i18n'        => array(
                    'confirmStart'  => __( 'Start this tournament? The roster and seeding will be locked.', 'tournament-bracket-manager' ),
                    'confirmReset'  => __( 'Reset this tournament? All match results will be cleared.', 'tournament-bracket-manager' ),
                    'confirmReseed' => __( 'Return to draft? All match data will be deleted and you can modify players and seeding.', 'tournament-bracket-manager' ),
                    'minPlayers'    => __( 'Please select at least 4 players.', 'tournament-bracket-manager' ),
                    'copied'        => __( 'Copied!', 'tournament-bracket-manager' ),
                    'error'         => __( 'An error occurred. Please try again.', 'tournament-bracket-manager' ),
                    'searchHint'    => __( 'Type at least 2 characters to search…', 'tournament-bracket-manager' ),
                ),
            ) );
        }
    }

    /* ------------------------------------------------------------------
     * META BOXES
     * ----------------------------------------------------------------*/

    public function register_meta_boxes() {
        // Remove default publish box.
        remove_meta_box( 'submitdiv', 'tournament', 'side' );

        add_meta_box(
            'tbm_tournament_setup',
            __( 'Tournament Setup', 'tournament-bracket-manager' ),
            array( $this, 'render_setup_meta_box' ),
            'tournament',
            'normal',
            'high'
        );

        add_meta_box(
            'tbm_tournament_status',
            __( 'Tournament Status', 'tournament-bracket-manager' ),
            array( $this, 'render_status_meta_box' ),
            'tournament',
            'side',
            'high'
        );
    }

    /**
     * Render the main Tournament Setup meta box.
     */
    public function render_setup_meta_box( $post ) {
        $status         = get_post_meta( $post->ID, '_tbm_status', true ) ?: 'draft';
        $player_ids     = get_post_meta( $post->ID, '_tbm_player_ids', true ) ?: array();
        $seeding_method = get_post_meta( $post->ID, '_tbm_seeding_method', true );
        $score_enabled  = get_post_meta( $post->ID, '_tbm_score_enabled', true );
        $matches        = get_post_meta( $post->ID, '_tbm_matches', true ) ?: array();
        $total_rounds   = get_post_meta( $post->ID, '_tbm_total_rounds', true ) ?: 0;

        // Apply defaults from Settings for brand-new tournaments.
        if ( '' === $seeding_method || false === $seeding_method ) {
            $seeding_method = TBM_Settings::get( 'default_seeding_method' );
        }
        if ( '' === $score_enabled || false === $score_enabled ) {
            $score_enabled = TBM_Settings::get( 'default_score_enabled' );
        }

        $schedule_mode = get_post_meta( $post->ID, '_tbm_schedule_mode', true );
        if ( '' === $schedule_mode || false === $schedule_mode ) {
            $schedule_mode = TBM_Settings::get( 'default_schedule_mode' );
        }

        $open_reg = get_post_meta( $post->ID, '_tbm_open_registration', true ) ?: '0';

        wp_nonce_field( 'tbm_save_tournament', 'tbm_tournament_nonce' );

        if ( 'draft' === $status ) {
            $this->render_draft_setup( $post, $player_ids, $seeding_method, $score_enabled, $schedule_mode, $open_reg );
        } else {
            $this->render_active_setup( $post, $status, $player_ids, $seeding_method, $score_enabled, $matches, $total_rounds, $schedule_mode, $open_reg );
        }
    }

    /**
     * Draft state: show the full editor with player selector and seeding.
     */
    private function render_draft_setup( $post, $player_ids, $seeding_method, $score_enabled, $schedule_mode, $open_reg ) {
        // Pre-load existing player data for chips.
        $players_data = array();
        if ( ! empty( $player_ids ) ) {
            foreach ( $player_ids as $pid ) {
                $player = get_post( $pid );
                if ( ! $player || 'player' !== $player->post_type ) {
                    continue;
                }
                $thumb = get_the_post_thumbnail_url( $pid, 'thumbnail' );
                if ( ! $thumb ) {
                    $thumb = TBM_PLUGIN_URL . 'assets/images/default-player.svg';
                }
                $players_data[] = array(
                    'id'        => $pid,
                    'name'      => $player->post_title,
                    'thumbnail' => $thumb,
                );
            }
        }
        ?>
        <div id="tbm-setup-draft" data-tournament-id="<?php echo esc_attr( $post->ID ); ?>">

            <!-- Seeding Method -->
            <div class="tbm-field-group">
                <label class="tbm-label"><?php esc_html_e( 'Seeding Method', 'tournament-bracket-manager' ); ?></label>
                <label class="tbm-radio">
                    <input type="radio" name="tbm_seeding_method" value="manual" <?php checked( $seeding_method, 'manual' ); ?>>
                    <?php esc_html_e( 'Manual', 'tournament-bracket-manager' ); ?>
                </label>
                <label class="tbm-radio">
                    <input type="radio" name="tbm_seeding_method" value="random" <?php checked( $seeding_method, 'random' ); ?>>
                    <?php esc_html_e( 'Random', 'tournament-bracket-manager' ); ?>
                </label>
            </div>

            <!-- Score Tracking -->
            <div class="tbm-field-group">
                <label class="tbm-checkbox-label">
                    <input type="checkbox" name="tbm_score_enabled" value="1" <?php checked( $score_enabled, '1' ); ?>>
                    <?php esc_html_e( 'Enable score tracking for this tournament', 'tournament-bracket-manager' ); ?>
                </label>
            </div>

            <!-- Schedule Mode -->
            <div class="tbm-field-group">
                <label class="tbm-label"><?php esc_html_e( 'Schedule Mode', 'tournament-bracket-manager' ); ?></label>
                <label class="tbm-radio">
                    <input type="radio" name="tbm_schedule_mode" value="classic" <?php checked( $schedule_mode, 'classic' ); ?>>
                    <?php esc_html_e( 'Classic', 'tournament-bracket-manager' ); ?>
                    <span class="description"><?php esc_html_e( '— All matches playable immediately', 'tournament-bracket-manager' ); ?></span>
                </label>
                <label class="tbm-radio">
                    <input type="radio" name="tbm_schedule_mode" value="scheduled" <?php checked( $schedule_mode, 'scheduled' ); ?>>
                    <?php esc_html_e( 'Scheduled', 'tournament-bracket-manager' ); ?>
                    <span class="description"><?php esc_html_e( '— Assign dates to individual matches (e.g. weekly events)', 'tournament-bracket-manager' ); ?></span>
                </label>
            </div>

            <!-- Open Registration -->
            <div class="tbm-field-group">
                <label class="tbm-checkbox-label">
                    <input type="checkbox" name="tbm_open_registration" value="1" <?php checked( $open_reg, '1' ); ?>>
                    <?php esc_html_e( 'Allow late registration', 'tournament-bracket-manager' ); ?>
                </label>
                <p class="description" style="margin-top:4px;"><?php esc_html_e( 'Open slots show as "Open" instead of auto-advancing as byes. New players can be assigned from the bracket.', 'tournament-bracket-manager' ); ?></p>
            </div>

            <!-- Bracket Size (only visible with open registration) -->
            <div class="tbm-field-group tbm-bracket-size-group" id="tbm-bracket-size-group" style="<?php echo '1' !== $open_reg ? 'display:none;' : ''; ?>">
                <label class="tbm-label" for="tbm_bracket_size"><?php esc_html_e( 'Bracket Size', 'tournament-bracket-manager' ); ?></label>
                <select name="tbm_bracket_size" id="tbm_bracket_size">
                    <?php
                    $bracket_size = get_post_meta( $post->ID, '_tbm_bracket_size', true ) ?: 0;
                    foreach ( array( 0, 8, 16, 32, 64 ) as $size ) :
                        $label = $size ? sprintf( __( '%d players', 'tournament-bracket-manager' ), $size ) : __( 'Auto (based on player count)', 'tournament-bracket-manager' );
                    ?>
                        <option value="<?php echo esc_attr( $size ); ?>" <?php selected( $bracket_size, $size ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e( 'Set the total bracket size. Unfilled slots will be open for late registration.', 'tournament-bracket-manager' ); ?></p>
            </div>

            <hr>

            <!-- Player Selector -->
            <div class="tbm-field-group">
                <label class="tbm-label"><?php esc_html_e( 'Players', 'tournament-bracket-manager' ); ?></label>
                <div class="tbm-player-search-wrap">
                    <input type="text"
                           id="tbm-player-search"
                           class="regular-text"
                           placeholder="<?php esc_attr_e( 'Search players…', 'tournament-bracket-manager' ); ?>"
                           autocomplete="off">
                    <div id="tbm-search-results" class="tbm-search-results" style="display:none;"></div>
                </div>
                <p class="tbm-player-count">
                    <span id="tbm-player-count"><?php echo count( $players_data ); ?></span>
                    <?php esc_html_e( 'players selected', 'tournament-bracket-manager' ); ?>
                </p>
            </div>

            <!-- Selected Players / Seeding List -->
            <div class="tbm-field-group">
                <label class="tbm-label"><?php esc_html_e( 'Seeding Order', 'tournament-bracket-manager' ); ?></label>
                <p id="tbm-random-note" class="description" style="<?php echo 'random' === $seeding_method ? '' : 'display:none;'; ?>">
                    <?php esc_html_e( 'Players will be randomly seeded when the tournament starts.', 'tournament-bracket-manager' ); ?>
                </p>
                <ul id="tbm-seed-list" class="tbm-seed-list">
                    <?php
                    foreach ( $players_data as $i => $p ) {
                        $this->render_seed_list_item( $p, $i + 1 );
                    }
                    ?>
                </ul>
                <input type="hidden" id="tbm-player-ids" name="tbm_player_ids" value="<?php echo esc_attr( implode( ',', wp_list_pluck( $players_data, 'id' ) ) ); ?>">
            </div>

            <hr>

            <!-- Actions -->
            <div class="tbm-actions">
                <button type="button" id="tbm-start-btn" class="button button-primary button-large">
                    <?php esc_html_e( 'Start Tournament', 'tournament-bracket-manager' ); ?>
                </button>
                <button type="submit" name="save_draft" class="button">
                    <?php esc_html_e( 'Save Draft', 'tournament-bracket-manager' ); ?>
                </button>
                <span id="tbm-start-spinner" class="spinner" style="float:none;"></span>
            </div>

        </div>

        <script>
            // Pass pre-loaded player data to JS.
            var tbmPlayersData = <?php echo wp_json_encode( $players_data ); ?>;
        </script>
        <?php
    }

    /**
     * Active state: read-only summary, shortcode, action buttons.
     */
    private function render_active_setup( $post, $status, $player_ids, $seeding_method, $score_enabled, $matches, $total_rounds, $schedule_mode, $open_reg ) {
        $match_counts = TBM_Bracket::get_match_counts( $matches );
        $shortcode    = '[tournament_bracket id="' . $post->ID . '"]';
        $is_complete  = TBM_Bracket::is_tournament_complete( $matches );
        ?>
        <div id="tbm-setup-active" data-tournament-id="<?php echo esc_attr( $post->ID ); ?>">

            <!-- Summary -->
            <table class="tbm-summary-table">
                <tr>
                    <th><?php esc_html_e( 'Players', 'tournament-bracket-manager' ); ?></th>
                    <td><?php echo esc_html( count( $player_ids ) ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Seeding', 'tournament-bracket-manager' ); ?></th>
                    <td><?php echo 'random' === $seeding_method ? esc_html__( 'Random', 'tournament-bracket-manager' ) : esc_html__( 'Manual', 'tournament-bracket-manager' ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Score Tracking', 'tournament-bracket-manager' ); ?></th>
                    <td><?php echo '1' === $score_enabled ? esc_html__( 'On', 'tournament-bracket-manager' ) : esc_html__( 'Off', 'tournament-bracket-manager' ); ?></td>
                </tr>
                <tr>
                    <th><?php esc_html_e( 'Schedule', 'tournament-bracket-manager' ); ?></th>
                    <td><?php echo 'scheduled' === $schedule_mode ? esc_html__( 'Scheduled (multi-day)', 'tournament-bracket-manager' ) : esc_html__( 'Classic (single session)', 'tournament-bracket-manager' ); ?></td>
                </tr>
                <?php if ( '1' === $open_reg ) : ?>
                <tr>
                    <th><?php esc_html_e( 'Registration', 'tournament-bracket-manager' ); ?></th>
                    <td>
                        <?php
                        $saved_size = get_post_meta( $post->ID, '_tbm_bracket_size', true );
                        printf(
                            esc_html__( 'Open — %d-player bracket, late entries allowed', 'tournament-bracket-manager' ),
                            $saved_size ? (int) $saved_size : count( $player_ids )
                        );
                        ?>
                    </td>
                </tr>
                <?php endif; ?>
                <tr>
                    <th><?php esc_html_e( 'Matches', 'tournament-bracket-manager' ); ?></th>
                    <td>
                        <?php
                        printf(
                            /* translators: 1: completed count, 2: total (excluding byes) */
                            esc_html__( '%1$d of %2$d completed', 'tournament-bracket-manager' ),
                            $match_counts['completed'],
                            $match_counts['total'] - $match_counts['bye']
                        );
                        ?>
                    </td>
                </tr>
            </table>

            <!-- Seed order -->
            <div class="tbm-field-group">
                <label class="tbm-label"><?php esc_html_e( 'Seed Order', 'tournament-bracket-manager' ); ?></label>
                <ol class="tbm-seed-list-readonly">
                    <?php
                    foreach ( $player_ids as $pid ) {
                        $player = get_post( $pid );
                        $name   = $player ? $player->post_title : __( 'Unknown Player', 'tournament-bracket-manager' );
                        $thumb  = get_the_post_thumbnail_url( $pid, 'thumbnail' ) ?: TBM_PLUGIN_URL . 'assets/images/default-player.svg';
                        ?>
                        <li class="tbm-seed-readonly-item">
                            <img src="<?php echo esc_url( $thumb ); ?>" alt="" class="tbm-seed-thumb">
                            <span><?php echo esc_html( $name ); ?></span>
                        </li>
                        <?php
                    }
                    ?>
                </ol>
            </div>

            <!-- Shortcode -->
            <div class="tbm-field-group">
                <label class="tbm-label"><?php esc_html_e( 'Shortcode', 'tournament-bracket-manager' ); ?></label>
                <div class="tbm-shortcode-wrap">
                    <code id="tbm-shortcode" class="tbm-shortcode"><?php echo esc_html( $shortcode ); ?></code>
                    <button type="button" class="button button-small tbm-copy-btn" data-copy="<?php echo esc_attr( $shortcode ); ?>">
                        <?php esc_html_e( 'Copy', 'tournament-bracket-manager' ); ?>
                    </button>
                </div>
            </div>

            <hr>

            <!-- Actions -->
            <div class="tbm-actions">
                <?php if ( $is_complete && 'completed' !== $status ) : ?>
                    <button type="button" id="tbm-complete-btn" class="button button-primary" data-tournament-id="<?php echo esc_attr( $post->ID ); ?>">
                        <?php esc_html_e( 'Mark Complete', 'tournament-bracket-manager' ); ?>
                    </button>
                <?php endif; ?>
                <button type="button" id="tbm-reset-btn" class="button" data-tournament-id="<?php echo esc_attr( $post->ID ); ?>">
                    <?php esc_html_e( 'Reset Tournament', 'tournament-bracket-manager' ); ?>
                </button>
                <button type="button" id="tbm-reseed-btn" class="button" data-tournament-id="<?php echo esc_attr( $post->ID ); ?>">
                    <?php esc_html_e( 'Re-seed &amp; Reset', 'tournament-bracket-manager' ); ?>
                </button>
                <span id="tbm-action-spinner" class="spinner" style="float:none;"></span>
            </div>

        </div>
        <?php
    }

    /**
     * Render the Tournament Status side meta box.
     */
    public function render_status_meta_box( $post ) {
        $status       = get_post_meta( $post->ID, '_tbm_status', true ) ?: 'draft';
        $matches      = get_post_meta( $post->ID, '_tbm_matches', true ) ?: array();
        $total_rounds = get_post_meta( $post->ID, '_tbm_total_rounds', true ) ?: 0;

        $status_labels = array(
            'draft'       => __( 'Draft', 'tournament-bracket-manager' ),
            'started'     => __( 'Started', 'tournament-bracket-manager' ),
            'in_progress' => __( 'In Progress', 'tournament-bracket-manager' ),
            'completed'   => __( 'Completed', 'tournament-bracket-manager' ),
        );

        $status_label = isset( $status_labels[ $status ] ) ? $status_labels[ $status ] : $status;
        ?>
        <div class="tbm-status-box">
            <p>
                <strong><?php esc_html_e( 'Status:', 'tournament-bracket-manager' ); ?></strong>
                <span class="tbm-status-badge tbm-status-<?php echo esc_attr( $status ); ?>">
                    <?php echo esc_html( $status_label ); ?>
                </span>
            </p>

            <?php if ( ! empty( $matches ) ) :
                $current_round = TBM_Bracket::get_current_round( $matches );
                $match_counts  = TBM_Bracket::get_match_counts( $matches );
                ?>
                <p>
                    <strong><?php esc_html_e( 'Progress:', 'tournament-bracket-manager' ); ?></strong><br>
                    <?php
                    if ( 'completed' === $status ) {
                        esc_html_e( 'Tournament Complete', 'tournament-bracket-manager' );
                    } else {
                        printf(
                            /* translators: 1: current round, 2: total rounds */
                            esc_html__( 'Round %1$d of %2$d', 'tournament-bracket-manager' ),
                            $current_round,
                            $total_rounds
                        );
                    }
                    ?>
                </p>
                <p>
                    <strong><?php esc_html_e( 'Matches:', 'tournament-bracket-manager' ); ?></strong><br>
                    <?php
                    printf(
                        /* translators: 1: completed, 2: total minus byes */
                        esc_html__( '%1$d / %2$d completed', 'tournament-bracket-manager' ),
                        $match_counts['completed'],
                        $match_counts['total'] - $match_counts['bye']
                    );
                    ?>
                </p>
            <?php endif; ?>

            <!-- Publish / Update -->
            <div class="tbm-publish-actions">
                <input type="submit" name="publish" class="button button-primary button-large" value="<?php echo esc_attr( $post->post_status === 'publish' ? __( 'Update', 'tournament-bracket-manager' ) : __( 'Publish', 'tournament-bracket-manager' ) ); ?>">
                <?php if ( 'publish' === $post->post_status ) : ?>
                    <a class="submitdelete deletion" href="<?php echo esc_url( get_delete_post_link( $post->ID ) ); ?>">
                        <?php esc_html_e( 'Move to Trash', 'tournament-bracket-manager' ); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render a single seed-list item (used in draft mode).
     */
    private function render_seed_list_item( $player, $seed_number ) {
        ?>
        <li class="tbm-seed-item" data-player-id="<?php echo esc_attr( $player['id'] ); ?>">
            <span class="tbm-seed-handle dashicons dashicons-menu"></span>
            <span class="tbm-seed-number"><?php echo esc_html( $seed_number ); ?></span>
            <img src="<?php echo esc_url( $player['thumbnail'] ); ?>" alt="" class="tbm-seed-thumb">
            <span class="tbm-seed-name"><?php echo esc_html( $player['name'] ); ?></span>
            <button type="button" class="tbm-remove-player" data-player-id="<?php echo esc_attr( $player['id'] ); ?>" title="<?php esc_attr_e( 'Remove', 'tournament-bracket-manager' ); ?>">&times;</button>
        </li>
        <?php
    }

    /* ------------------------------------------------------------------
     * SAVE
     * ----------------------------------------------------------------*/

    /**
     * Save tournament meta when the post is saved via the standard WP save flow.
     * This handles the "Save Draft" button only; "Start" uses AJAX.
     */
    public function save_tournament( $post_id, $post ) {
        if ( ! isset( $_POST['tbm_tournament_nonce'] ) || ! wp_verify_nonce( $_POST['tbm_tournament_nonce'], 'tbm_save_tournament' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            return;
        }

        $status = get_post_meta( $post_id, '_tbm_status', true );

        // Only save editable fields when in draft.
        if ( ! $status || 'draft' === $status ) {
            // Ensure status is set.
            if ( ! $status ) {
                update_post_meta( $post_id, '_tbm_status', 'draft' );
            }

            if ( isset( $_POST['tbm_seeding_method'] ) ) {
                $method = sanitize_text_field( wp_unslash( $_POST['tbm_seeding_method'] ) );
                if ( in_array( $method, array( 'manual', 'random' ), true ) ) {
                    update_post_meta( $post_id, '_tbm_seeding_method', $method );
                }
            }

            $score = isset( $_POST['tbm_score_enabled'] ) ? '1' : '0';
            update_post_meta( $post_id, '_tbm_score_enabled', $score );

            if ( isset( $_POST['tbm_schedule_mode'] ) ) {
                $smode = sanitize_text_field( wp_unslash( $_POST['tbm_schedule_mode'] ) );
                if ( in_array( $smode, array( 'classic', 'scheduled' ), true ) ) {
                    update_post_meta( $post_id, '_tbm_schedule_mode', $smode );
                }
            }

            $open_reg = isset( $_POST['tbm_open_registration'] ) ? '1' : '0';
            update_post_meta( $post_id, '_tbm_open_registration', $open_reg );

            if ( isset( $_POST['tbm_bracket_size'] ) ) {
                $bsize = absint( $_POST['tbm_bracket_size'] );
                $valid = array( 0, 8, 16, 32, 64 );
                update_post_meta( $post_id, '_tbm_bracket_size', in_array( $bsize, $valid, true ) ? $bsize : 0 );
            }

            if ( isset( $_POST['tbm_player_ids'] ) ) {
                $raw = sanitize_text_field( wp_unslash( $_POST['tbm_player_ids'] ) );
                $ids = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
                update_post_meta( $post_id, '_tbm_player_ids', $ids );
            }
        }
    }

    /* ------------------------------------------------------------------
     * LIST TABLE COLUMNS
     * ----------------------------------------------------------------*/

    public function list_columns( $columns ) {
        $new = array();
        foreach ( $columns as $key => $label ) {
            $new[ $key ] = $label;
            if ( 'title' === $key ) {
                $new['tbm_status']    = __( 'Status', 'tournament-bracket-manager' );
                $new['tbm_players']   = __( 'Players', 'tournament-bracket-manager' );
                $new['tbm_shortcode'] = __( 'Shortcode', 'tournament-bracket-manager' );
            }
        }
        return $new;
    }

    public function list_column_content( $column, $post_id ) {
        switch ( $column ) {
            case 'tbm_status':
                $status = get_post_meta( $post_id, '_tbm_status', true ) ?: 'draft';
                $labels = array(
                    'draft'       => __( 'Draft', 'tournament-bracket-manager' ),
                    'started'     => __( 'Started', 'tournament-bracket-manager' ),
                    'in_progress' => __( 'In Progress', 'tournament-bracket-manager' ),
                    'completed'   => __( 'Completed', 'tournament-bracket-manager' ),
                );
                $label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
                echo '<span class="tbm-status-badge tbm-status-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
                break;

            case 'tbm_players':
                $ids = get_post_meta( $post_id, '_tbm_player_ids', true );
                echo is_array( $ids ) ? count( $ids ) : 0;
                break;

            case 'tbm_shortcode':
                $sc = '[tournament_bracket id="' . $post_id . '"]';
                echo '<code class="tbm-shortcode-inline tbm-copy-btn" data-copy="' . esc_attr( $sc ) . '" title="' . esc_attr__( 'Click to copy', 'tournament-bracket-manager' ) . '">' . esc_html( $sc ) . '</code>';
                break;
        }
    }

    public function row_actions( $actions, $post ) {
        if ( 'tournament' !== $post->post_type ) {
            return $actions;
        }

        $status = get_post_meta( $post->ID, '_tbm_status', true ) ?: 'draft';

        // Add custom row actions based on status.
        $base_url = admin_url( 'edit.php?post_type=tournament' );

        if ( 'draft' === $status ) {
            // No extra actions; user should edit and start.
        } elseif ( in_array( $status, array( 'started', 'in_progress' ), true ) ) {
            $reset_url = wp_nonce_url(
                add_query_arg( array( 'tbm_action' => 'reset', 'tournament_id' => $post->ID ), $base_url ),
                'tbm_row_action_' . $post->ID
            );
            $actions['tbm_reset'] = '<a href="' . esc_url( $reset_url ) . '" onclick="return confirm(\'' . esc_js( __( 'Reset this tournament?', 'tournament-bracket-manager' ) ) . '\')">' . esc_html__( 'Reset', 'tournament-bracket-manager' ) . '</a>';
        }

        if ( in_array( $status, array( 'started', 'in_progress' ), true ) ) {
            $matches     = get_post_meta( $post->ID, '_tbm_matches', true ) ?: array();
            $is_complete = TBM_Bracket::is_tournament_complete( $matches );
            if ( $is_complete ) {
                $complete_url = wp_nonce_url(
                    add_query_arg( array( 'tbm_action' => 'complete', 'tournament_id' => $post->ID ), $base_url ),
                    'tbm_row_action_' . $post->ID
                );
                $actions['tbm_complete'] = '<a href="' . esc_url( $complete_url ) . '">' . esc_html__( 'Complete', 'tournament-bracket-manager' ) . '</a>';
            }
        }

        return $actions;
    }

    /**
     * Handle row-action links (reset, complete).
     */
    public function handle_row_actions() {
        if ( ! isset( $_GET['tbm_action'], $_GET['tournament_id'], $_GET['_wpnonce'] ) ) {
            return;
        }

        $action        = sanitize_text_field( wp_unslash( $_GET['tbm_action'] ) );
        $tournament_id = absint( $_GET['tournament_id'] );

        if ( ! wp_verify_nonce( $_GET['_wpnonce'], 'tbm_row_action_' . $tournament_id ) ) {
            wp_die( __( 'Security check failed.', 'tournament-bracket-manager' ) );
        }

        if ( ! current_user_can( 'manage_tournament_brackets' ) ) {
            wp_die( __( 'Permission denied.', 'tournament-bracket-manager' ) );
        }

        switch ( $action ) {
            case 'reset':
                $player_ids     = get_post_meta( $tournament_id, '_tbm_player_ids', true );
                $seeding_method = get_post_meta( $tournament_id, '_tbm_seeding_method', true );
                $open_reg       = get_post_meta( $tournament_id, '_tbm_open_registration', true ) === '1';
                $bracket_size   = (int) get_post_meta( $tournament_id, '_tbm_bracket_size', true );
                if ( ! empty( $player_ids ) ) {
                    $result = TBM_Bracket::generate_bracket( $player_ids, $seeding_method, $open_reg, $bracket_size );
                    update_post_meta( $tournament_id, '_tbm_status', 'started' );
                    update_post_meta( $tournament_id, '_tbm_player_ids', $result['player_ids'] );
                    update_post_meta( $tournament_id, '_tbm_matches', $result['matches'] );
                    update_post_meta( $tournament_id, '_tbm_total_rounds', $result['total_rounds'] );
                }
                break;

            case 'complete':
                $matches = get_post_meta( $tournament_id, '_tbm_matches', true );
                if ( ! empty( $matches ) && TBM_Bracket::is_tournament_complete( $matches ) ) {
                    update_post_meta( $tournament_id, '_tbm_status', 'completed' );
                }
                break;
        }

        wp_safe_redirect( admin_url( 'edit.php?post_type=tournament' ) );
        exit;
    }
}
