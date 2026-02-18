<?php
/**
 * TBM_Frontend – Shortcode, bracket HTML rendering, frontend assets.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Frontend {

    /** @var bool Whether popover has been queued for output. */
    private $popover_queued = false;

    public function __construct() {
        add_shortcode( 'tournament_bracket', array( $this, 'shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'wp_footer', array( $this, 'print_popover' ), 99 );

        // Gutenberg block.
        add_action( 'init', array( $this, 'register_block' ) );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
    }

    /* ------------------------------------------------------------------
     * SHORTCODE
     * ----------------------------------------------------------------*/

    /**
     * [tournament_bracket id="XX"]
     */
    public function shortcode( $atts ) {
        $atts = shortcode_atts( array( 'id' => 0 ), $atts, 'tournament_bracket' );
        $id   = absint( $atts['id'] );

        if ( ! $id || 'tournament' !== get_post_type( $id ) ) {
            return '';
        }

        $status = get_post_meta( $id, '_tbm_status', true );
        if ( 'draft' === $status || ! $status ) {
            return '<p class="tbm-notice">' . esc_html__( "This tournament hasn't started yet.", 'tournament-bracket-manager' ) . '</p>';
        }

        if ( current_user_can( 'manage_tournament_brackets' ) ) {
            $this->popover_queued = true;
        }

        return $this->render_bracket_wrapper( $id );
    }

    /* ------------------------------------------------------------------
     * RENDERING
     * ----------------------------------------------------------------*/

    /**
     * Render the full bracket wrapper (used by shortcode on page load).
     */
    public function render_bracket_wrapper( $tournament_id ) {
        $score_enabled = get_post_meta( $tournament_id, '_tbm_score_enabled', true ) === '1';
        $schedule_mode = get_post_meta( $tournament_id, '_tbm_schedule_mode', true ) ?: 'classic';
        $open_reg      = get_post_meta( $tournament_id, '_tbm_open_registration', true ) === '1';
        $is_admin      = current_user_can( 'manage_tournament_brackets' );
        $nonce         = wp_create_nonce( 'tbm_bracket_nonce' );

        $inner_html = $this->render_bracket_html( $tournament_id );

        $html  = '<div class="tbm-bracket"'
               . ' data-tournament-id="' . esc_attr( $tournament_id ) . '"'
               . ' data-nonce="' . esc_attr( $nonce ) . '"'
               . ' data-score-enabled="' . ( $score_enabled ? '1' : '0' ) . '"'
               . ' data-schedule-mode="' . esc_attr( $schedule_mode ) . '"'
               . ( $open_reg ? ' data-open-registration="1"' : '' )
               . '>';
        $html .= $inner_html;
        $html .= '</div>';

        // Queue the popover for footer output (once per page, admin only).
        if ( $is_admin && ! $this->popover_queued ) {
            $this->popover_queued = true;
        }

        return $html;
    }

    /**
     * Render bracket innards (header + body). Used by shortcode AND AJAX returns.
     */
    public function render_bracket_html( $tournament_id ) {
        $matches       = get_post_meta( $tournament_id, '_tbm_matches', true );
        $total_rounds  = (int) get_post_meta( $tournament_id, '_tbm_total_rounds', true );
        $score_enabled = get_post_meta( $tournament_id, '_tbm_score_enabled', true ) === '1';
        $schedule_mode = get_post_meta( $tournament_id, '_tbm_schedule_mode', true ) ?: 'classic';
        $open_reg      = get_post_meta( $tournament_id, '_tbm_open_registration', true ) === '1';
        $is_admin      = current_user_can( 'manage_tournament_brackets' );

        if ( empty( $matches ) || ! $total_rounds ) {
            return '<p class="tbm-notice">' . esc_html__( 'No bracket data available.', 'tournament-bracket-manager' ) . '</p>';
        }

        // Pre-fetch all player data in one pass.
        $player_map = $this->build_player_map( $matches );

        $html = '';

        // ── Round headers ──
        $html .= '<div class="tbm-bracket-header" style="--tbm-total-rounds:' . $total_rounds . ';">';
        for ( $r = 1; $r <= $total_rounds; $r++ ) {
            $label = TBM_Bracket::get_round_label( $r, $total_rounds );
            $html .= '<div class="tbm-round-label">' . esc_html( $label ) . '</div>';
        }
        $html .= '<div class="tbm-round-label">' . esc_html__( 'Champion', 'tournament-bracket-manager' ) . '</div>';
        $html .= '</div>';

        // ── Bracket body ──
        $html .= '<div class="tbm-bracket-body" style="--tbm-total-rounds:' . $total_rounds . ';">';

        for ( $r = 1; $r <= $total_rounds; $r++ ) {
            $round_matches = TBM_Bracket::get_round_matches( $matches, $r );
            $html .= '<div class="tbm-round" data-round="' . $r . '">';

            foreach ( $round_matches as $match ) {
                $html .= $this->render_match_html( $match, $player_map, $score_enabled, $is_admin, $schedule_mode, $open_reg );
            }

            $html .= '</div>';
        }

        // ── Champion column ──
        $final_match = null;
        foreach ( $matches as $m ) {
            if ( null === $m['next_match_id'] ) {
                $final_match = $m;
                break;
            }
        }

        $html .= '<div class="tbm-round tbm-champion-round">';
        $html .= $this->render_champion_html( $final_match, $player_map );
        $html .= '</div>';

        $html .= '</div>'; // .tbm-bracket-body

        return $html;
    }

    /**
     * Render a single match box.
     */
    private function render_match_html( $match, $player_map, $score_enabled, $is_admin, $schedule_mode = 'classic', $open_reg = false ) {
        $status   = $match['status'];
        $match_id = $match['id'];
        $sched    = isset( $match['scheduled_date'] ) ? $match['scheduled_date'] : null;
        $has_empty = ! $match['player_1_id'] || ! $match['player_2_id'];

        $html = '<div class="tbm-match" data-match-id="' . esc_attr( $match_id ) . '" data-status="' . esc_attr( $status ) . '"'
              . ( $sched ? ' data-scheduled-date="' . esc_attr( $sched ) . '"' : '' ) . '>';

        // Player 1.
        // For open-reg tournaments, show "Open" label on empty slots regardless of match status.
        $slot_status = ( $open_reg && $has_empty && 'completed' !== $status ) ? 'open' : $status;
        $html .= $this->render_player_slot(
            $match['player_1_id'], $match['player_1_score'],
            $match['winner_id'], $player_map, $score_enabled, $slot_status
        );

        // Player 2.
        $html .= $this->render_player_slot(
            $match['player_2_id'], $match['player_2_score'],
            $match['winner_id'], $player_map, $score_enabled, $slot_status
        );

        // Scheduled date label (visible to everyone in scheduled mode).
        if ( 'scheduled' === $schedule_mode && 'bye' !== $status ) {
            if ( $sched ) {
                $display_date = date_i18n( get_option( 'date_format' ), strtotime( $sched ) );
                $html .= '<div class="tbm-match-date">' . esc_html( $display_date ) . '</div>';
            } elseif ( $is_admin && in_array( $status, array( 'ready', 'pending' ), true ) ) {
                $html .= '<div class="tbm-match-date tbm-match-date-unset">' . esc_html__( 'No date set', 'tournament-bracket-manager' ) . '</div>';
            }
        }

        // Gear icon for admins on actionable matches.
        $gear_statuses = array( 'ready', 'completed', 'open' );
        if ( 'scheduled' === $schedule_mode ) {
            $gear_statuses[] = 'pending';
        }
        $show_gear = in_array( $status, $gear_statuses, true );
        // In open-reg, show gear on all round 1 matches (add/remove/swap players).
        if ( ! $show_gear && $open_reg && (int) $match['round'] === 1 ) {
            $show_gear = true;
        }
        // Also show on any match with empty slots in open-reg.
        if ( ! $show_gear && $open_reg && $has_empty && 'completed' !== $status ) {
            $show_gear = true;
        }
        if ( $is_admin && $show_gear ) {
            $html .= '<button type="button" class="tbm-match-admin-gear" aria-label="'
                   . esc_attr__( 'Manage match', 'tournament-bracket-manager' )
                   . '"><span class="dashicons dashicons-admin-generic"></span></button>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Render one player slot inside a match.
     */
    private function render_player_slot( $player_id, $score, $winner_id, $player_map, $score_enabled, $match_status ) {
        $is_winner = $winner_id && (int) $player_id === (int) $winner_id;
        $classes   = 'tbm-match-player';
        if ( $is_winner ) {
            $classes .= ' tbm-winner';
        }

        // Empty slot.
        if ( ! $player_id ) {
            if ( 'open' === $match_status ) {
                $label = __( 'Open', 'tournament-bracket-manager' );
            } elseif ( 'bye' === $match_status ) {
                $label = __( 'BYE', 'tournament-bracket-manager' );
            } else {
                $label = __( 'TBD', 'tournament-bracket-manager' );
            }
            return '<div class="' . esc_attr( $classes ) . ' tbm-slot-empty">'
                 . '<span class="tbm-player-name tbm-empty-label">' . esc_html( $label ) . '</span>'
                 . '</div>';
        }

        $name  = isset( $player_map[ $player_id ] ) ? $player_map[ $player_id ]['name']  : __( 'Unknown', 'tournament-bracket-manager' );
        $thumb = isset( $player_map[ $player_id ] ) ? $player_map[ $player_id ]['thumb'] : TBM_PLUGIN_URL . 'assets/images/default-player.svg';

        $html  = '<div class="' . esc_attr( $classes ) . '" data-player-id="' . esc_attr( $player_id ) . '">';
        $html .= '<img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $name ) . '" class="tbm-player-thumb">';
        $html .= '<span class="tbm-player-name">' . esc_html( $name ) . '</span>';

        if ( $score_enabled && null !== $score && '' !== $score ) {
            $html .= '<span class="tbm-player-score">' . esc_html( $score ) . '</span>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * Render the champion banner.
     */
    private function render_champion_html( $final_match, $player_map ) {
        $html = '<div class="tbm-champion-banner">';

        if ( $final_match && $final_match['winner_id'] ) {
            $wid   = $final_match['winner_id'];
            $name  = isset( $player_map[ $wid ] ) ? $player_map[ $wid ]['name']  : __( 'Unknown', 'tournament-bracket-manager' );
            $thumb = isset( $player_map[ $wid ] ) ? $player_map[ $wid ]['thumb'] : TBM_PLUGIN_URL . 'assets/images/default-player.svg';

            $html .= '<img src="' . esc_url( $thumb ) . '" alt="' . esc_attr( $name ) . '" class="tbm-champion-thumb">';
            $html .= '<span class="tbm-champion-label">' . esc_html__( 'Champion', 'tournament-bracket-manager' ) . '</span>';
            $html .= '<span class="tbm-champion-name">' . esc_html( $name ) . '</span>';
        } else {
            $html .= '<span class="tbm-champion-label">' . esc_html__( 'Champion', 'tournament-bracket-manager' ) . '</span>';
            $html .= '<span class="tbm-champion-name tbm-empty-label">' . esc_html__( 'TBD', 'tournament-bracket-manager' ) . '</span>';
        }

        $html .= '</div>';
        return $html;
    }

    /**
     * The shared popover shell (one per page, admin-only). JS fills the body.
     */
    private function render_popover_html() {
        $html  = '<div class="tbm-match-popover" id="tbm-match-popover" style="display:none;">';
        $html .= '<div class="tbm-popover-header">';
        $html .= '<span class="tbm-popover-title">' . esc_html__( 'Select Winner', 'tournament-bracket-manager' ) . '</span>';
        $html .= '<button type="button" class="tbm-popover-close" aria-label="' . esc_attr__( 'Close', 'tournament-bracket-manager' ) . '">&times;</button>';
        $html .= '</div>';
        $html .= '<div class="tbm-popover-body"></div>';
        $html .= '<div class="tbm-popover-loading" style="display:none;"><span class="spinner is-active"></span> ' . esc_html__( 'Updating…', 'tournament-bracket-manager' ) . '</div>';
        $html .= '<div class="tbm-popover-error" style="display:none;"></div>';
        $html .= '</div>';
        return $html;
    }

    /* ------------------------------------------------------------------
     * PLAYER MAP
     * ----------------------------------------------------------------*/

    /**
     * Pre-fetch all player names + thumbnails used in a match set.
     *
     * @return array  [ player_id => [ 'name' => string, 'thumb' => url ] ]
     */
    private function build_player_map( $matches ) {
        $ids = array();
        foreach ( $matches as $m ) {
            if ( ! empty( $m['player_1_id'] ) ) $ids[] = (int) $m['player_1_id'];
            if ( ! empty( $m['player_2_id'] ) ) $ids[] = (int) $m['player_2_id'];
            if ( ! empty( $m['winner_id'] ) )   $ids[] = (int) $m['winner_id'];
        }
        $ids = array_unique( array_filter( $ids ) );

        if ( empty( $ids ) ) {
            return array();
        }

        $players = get_posts( array(
            'post_type'   => 'player',
            'post__in'    => $ids,
            'numberposts' => count( $ids ),
            'post_status' => 'any',
        ) );

        $default = TBM_PLUGIN_URL . 'assets/images/default-player.svg';
        $map     = array();
        foreach ( $players as $p ) {
            $thumb = get_the_post_thumbnail_url( $p->ID, 'thumbnail' );
            $map[ $p->ID ] = array(
                'name'  => $p->post_title,
                'thumb' => $thumb ? $thumb : $default,
            );
        }
        return $map;
    }

    /* ------------------------------------------------------------------
     * ASSET ENQUEUE
     * ----------------------------------------------------------------*/

    /**
     * Print the popover HTML in the footer — outside any bracket wrapper
     * so it survives AJAX bracket replacements.
     */
    public function print_popover() {
        if ( ! $this->popover_queued ) {
            return;
        }
        echo $this->render_popover_html();
    }

    /**
     * Enqueue bracket CSS and JS on the frontend.
     */
    public function enqueue_assets() {
        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style(
            'tbm-bracket',
            TBM_PLUGIN_URL . 'assets/css/bracket.css',
            array( 'dashicons' ),
            TBM_VERSION
        );

        // Inject CSS custom properties from saved settings.
        $this->inject_bracket_css_vars();

        wp_enqueue_script(
            'tbm-bracket',
            TBM_PLUGIN_URL . 'assets/js/bracket.js',
            array(),
            TBM_VERSION,
            true
        );

        wp_localize_script( 'tbm-bracket', 'tbmBracket', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'isAdmin' => current_user_can( 'manage_tournament_brackets' ),
            'nonce'   => wp_create_nonce( 'tbm_bracket_nonce' ),
        ) );
    }

    /**
     * Output inline CSS that maps saved settings → CSS custom properties.
     */
    private function inject_bracket_css_vars() {
        $settings = wp_parse_args(
            get_option( 'tbm_settings', array() ),
            TBM_Settings::DEFAULTS
        );

        $map = array(
            'header_bg'       => '--tbm-header-bg',
            'header_color'    => '--tbm-header-color',
            'match_bg'        => '--tbm-match-bg',
            'match_border'    => '--tbm-match-border',
            'match_hover_bg'  => '--tbm-match-hover-bg',
            'winner_bg'       => '--tbm-winner-bg',
            'highlight_color' => '--tbm-highlight-color',
            'connector_color' => '--tbm-connector-color',
            'champion_bg'     => '--tbm-champion-bg',
            'champion_color'  => '--tbm-champion-color',
        );

        $css = ':root{';
        foreach ( $map as $key => $var ) {
            $val = isset( $settings[ $key ] ) ? $settings[ $key ] : TBM_Settings::DEFAULTS[ $key ];
            $css .= $var . ':' . esc_attr( $val ) . ';';
        }

        // Thumbnail size.
        $thumb = isset( $settings['player_thumb_size'] ) ? absint( $settings['player_thumb_size'] ) : 28;
        $css  .= '--tbm-thumb-size:' . $thumb . 'px;';
        $css  .= '}';

        // Custom CSS.
        if ( ! empty( $settings['custom_css'] ) ) {
            $css .= "\n" . $settings['custom_css'];
        }

        wp_add_inline_style( 'tbm-bracket', $css );
    }

    /* ------------------------------------------------------------------
     * GUTENBERG BLOCK
     * ----------------------------------------------------------------*/

    /**
     * Register the dynamic block.
     */
    public function register_block() {
        if ( ! function_exists( 'register_block_type' ) ) {
            return;
        }

        register_block_type( 'tbm/tournament-bracket', array(
            'render_callback' => array( $this, 'render_block' ),
            'attributes'      => array(
                'tournamentId' => array(
                    'type'    => 'number',
                    'default' => 0,
                ),
            ),
        ) );
    }

    /**
     * Server-side render callback for the block.
     */
    public function render_block( $attributes ) {
        $id = isset( $attributes['tournamentId'] ) ? absint( $attributes['tournamentId'] ) : 0;

        if ( ! $id || 'tournament' !== get_post_type( $id ) ) {
            return '';
        }

        $status = get_post_meta( $id, '_tbm_status', true );
        if ( 'draft' === $status || ! $status ) {
            return '<p class="tbm-notice">' . esc_html__( "This tournament hasn't started yet.", 'tournament-bracket-manager' ) . '</p>';
        }

        // Queue popover for admin on frontend (not in editor).
        if ( ! is_admin() && current_user_can( 'manage_tournament_brackets' ) ) {
            $this->popover_queued = true;
        }

        return $this->render_bracket_wrapper( $id );
    }

    /**
     * Enqueue editor-only assets for the block.
     */
    public function enqueue_block_editor_assets() {
        wp_enqueue_script(
            'tbm-block-editor',
            TBM_PLUGIN_URL . 'assets/js/block.js',
            array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
            TBM_VERSION,
            true
        );

        // Pass tournament list to the editor so the dropdown works without REST.
        wp_localize_script( 'tbm-block-editor', 'tbmBlockData', array(
            'tournaments' => $this->get_tournament_options(),
        ) );

        // Bracket CSS in the editor for ServerSideRender preview.
        wp_enqueue_style(
            'tbm-bracket',
            TBM_PLUGIN_URL . 'assets/css/bracket.css',
            array( 'dashicons' ),
            TBM_VERSION
        );

        // Inject the same CSS custom properties so the editor preview matches.
        $this->inject_bracket_css_vars();
    }

    /**
     * Get a list of tournaments for the block editor dropdown.
     *
     * @return array [ { id, title, status } ]
     */
    private function get_tournament_options() {
        $posts = get_posts( array(
            'post_type'   => 'tournament',
            'post_status' => 'publish',
            'numberposts' => 100,
            'orderby'     => 'title',
            'order'       => 'ASC',
        ) );

        $options = array();
        $status_labels = array(
            'draft'       => __( 'Draft', 'tournament-bracket-manager' ),
            'started'     => __( 'Started', 'tournament-bracket-manager' ),
            'in_progress' => __( 'In Progress', 'tournament-bracket-manager' ),
            'completed'   => __( 'Completed', 'tournament-bracket-manager' ),
        );

        foreach ( $posts as $p ) {
            $st    = get_post_meta( $p->ID, '_tbm_status', true ) ?: 'draft';
            $label = isset( $status_labels[ $st ] ) ? $status_labels[ $st ] : $st;

            // Only include tournaments that have been started.
            if ( 'draft' === $st ) {
                continue;
            }

            $options[] = array(
                'id'     => $p->ID,
                'title'  => $p->post_title,
                'status' => $label,
            );
        }

        return $options;
    }
}
