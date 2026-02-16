<?php
/**
 * TBM_Frontend – Shortcode, bracket HTML rendering, frontend assets.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Frontend {

    /** @var bool Track whether we need to enqueue assets. */
    private $enqueue_assets = false;

    /** @var bool Whether popover has been queued for output. */
    private $popover_queued = false;

    public function __construct() {
        add_shortcode( 'tournament_bracket', array( $this, 'shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
        add_action( 'wp_footer', array( $this, 'print_late_scripts' ), 5 );
        add_action( 'wp_footer', array( $this, 'print_popover' ), 99 );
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

        $this->enqueue_assets = true;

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
        $is_admin      = current_user_can( 'manage_tournament_brackets' );
        $nonce         = wp_create_nonce( 'tbm_bracket_nonce' );

        $inner_html = $this->render_bracket_html( $tournament_id );

        $html  = '<div class="tbm-bracket"'
               . ' data-tournament-id="' . esc_attr( $tournament_id ) . '"'
               . ' data-nonce="' . esc_attr( $nonce ) . '"'
               . ' data-score-enabled="' . ( $score_enabled ? '1' : '0' ) . '"'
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
        $matches      = get_post_meta( $tournament_id, '_tbm_matches', true );
        $total_rounds = (int) get_post_meta( $tournament_id, '_tbm_total_rounds', true );
        $score_enabled = get_post_meta( $tournament_id, '_tbm_score_enabled', true ) === '1';
        $is_admin     = current_user_can( 'manage_tournament_brackets' );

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
                $html .= $this->render_match_html( $match, $player_map, $score_enabled, $is_admin );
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
    private function render_match_html( $match, $player_map, $score_enabled, $is_admin ) {
        $status   = $match['status'];
        $match_id = $match['id'];

        $html = '<div class="tbm-match" data-match-id="' . esc_attr( $match_id ) . '" data-status="' . esc_attr( $status ) . '">';

        // Player 1.
        $html .= $this->render_player_slot(
            $match['player_1_id'], $match['player_1_score'],
            $match['winner_id'], $player_map, $score_enabled, $match['status']
        );

        // Player 2.
        $html .= $this->render_player_slot(
            $match['player_2_id'], $match['player_2_score'],
            $match['winner_id'], $player_map, $score_enabled, $match['status']
        );

        // Gear icon for admins on actionable matches.
        if ( $is_admin && in_array( $status, array( 'ready', 'completed' ), true ) ) {
            $html .= '<button type="button" class="tbm-match-admin-gear" aria-label="'
                   . esc_attr__( 'Manage match result', 'tournament-bracket-manager' )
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
            $label = ( 'bye' === $match_status )
                ? __( 'BYE', 'tournament-bracket-manager' )
                : __( 'TBD', 'tournament-bracket-manager' );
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
     * Register (but don't enqueue) bracket assets.
     */
    public function register_assets() {
        wp_register_style(
            'tbm-bracket',
            TBM_PLUGIN_URL . 'assets/css/bracket.css',
            array( 'dashicons' ),
            TBM_VERSION
        );

        wp_register_script(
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
     * Enqueue assets in the footer only if a shortcode was rendered.
     */
    public function print_late_scripts() {
        if ( ! $this->enqueue_assets ) {
            return;
        }

        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style( 'tbm-bracket' );
        wp_enqueue_script( 'tbm-bracket' );
    }
}
