<?php
/**
 * TBM_Settings – Settings page with color customisation, defaults, custom CSS.
 */

defined( 'ABSPATH' ) || exit;

class TBM_Settings {

    /** Default values for every setting. */
    const DEFAULTS = array(
        // Colors.
        'header_bg'              => '#2c3e50',
        'header_color'           => '#ffffff',
        'match_bg'               => '#ffffff',
        'match_border'           => '#dddddd',
        'match_hover_bg'         => '#f5f5f5',
        'winner_bg'              => '#e8f5e9',
        'highlight_color'        => '#3498db',
        'connector_color'        => '#cccccc',
        'champion_bg'            => '#f1c40f',
        'champion_color'         => '#2c3e50',
        // Tournament defaults.
        'default_score_enabled'  => '0',
        'default_seeding_method' => 'manual',
        'default_schedule_mode'  => 'classic',
        'player_thumb_size'      => 28,
        // Advanced.
        'custom_css'             => '',
    );

    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );
    }

    /* ------------------------------------------------------------------
     * MENU
     * ----------------------------------------------------------------*/

    public function add_menu_page() {
        $hook = add_submenu_page(
            'edit.php?post_type=tournament',
            __( 'Bracket Settings', 'tournament-bracket-manager' ),
            __( 'Settings', 'tournament-bracket-manager' ),
            'manage_tournament_brackets',
            'tbm-settings',
            array( $this, 'render_settings_page' )
        );

        add_action( 'admin_print_styles-' . $hook, array( $this, 'enqueue_assets' ) );
    }

    /* ------------------------------------------------------------------
     * ENQUEUE
     * ----------------------------------------------------------------*/

    public function enqueue_assets() {
        wp_enqueue_style( 'wp-color-picker' );
        wp_enqueue_style( 'dashicons' );
        wp_enqueue_style(
            'tbm-bracket',
            TBM_PLUGIN_URL . 'assets/css/bracket.css',
            array( 'dashicons' ),
            TBM_VERSION
        );
        wp_enqueue_style(
            'tbm-admin',
            TBM_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            TBM_VERSION
        );

        wp_enqueue_script(
            'tbm-settings',
            TBM_PLUGIN_URL . 'assets/js/settings.js',
            array( 'jquery', 'wp-color-picker' ),
            TBM_VERSION,
            true
        );

        // Inject current color values so the preview matches saved settings.
        $settings = wp_parse_args( get_option( 'tbm_settings', array() ), self::DEFAULTS );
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
        $css = '.tbm-settings-preview{';
        foreach ( $map as $key => $var ) {
            $css .= $var . ':' . esc_attr( $settings[ $key ] ) . ';';
        }
        $thumb = absint( $settings['player_thumb_size'] );
        $css .= '--tbm-thumb-size:' . $thumb . 'px;';
        $css .= '}';
        wp_add_inline_style( 'tbm-bracket', $css );
    }

    /* ------------------------------------------------------------------
     * REGISTER SETTINGS
     * ----------------------------------------------------------------*/

    public function register_settings() {
        register_setting( 'tbm_settings_group', 'tbm_settings', array(
            'sanitize_callback' => array( $this, 'sanitize_settings' ),
            'default'           => self::DEFAULTS,
        ) );
    }

    /* ------------------------------------------------------------------
     * SANITIZE
     * ----------------------------------------------------------------*/

    public function sanitize_settings( $input ) {
        $clean = array();

        // Colors.
        $color_keys = array(
            'header_bg', 'header_color', 'match_bg', 'match_border',
            'match_hover_bg', 'winner_bg', 'highlight_color',
            'connector_color', 'champion_bg', 'champion_color',
        );
        foreach ( $color_keys as $key ) {
            $val = isset( $input[ $key ] ) ? sanitize_hex_color( $input[ $key ] ) : '';
            $clean[ $key ] = $val ? $val : self::DEFAULTS[ $key ];
        }

        // Tournament defaults.
        $clean['default_score_enabled'] = ! empty( $input['default_score_enabled'] ) ? '1' : '0';

        $method = isset( $input['default_seeding_method'] ) ? $input['default_seeding_method'] : 'manual';
        $clean['default_seeding_method'] = in_array( $method, array( 'manual', 'random' ), true ) ? $method : 'manual';

        $smode = isset( $input['default_schedule_mode'] ) ? $input['default_schedule_mode'] : 'classic';
        $clean['default_schedule_mode'] = in_array( $smode, array( 'classic', 'scheduled' ), true ) ? $smode : 'classic';

        $thumb = isset( $input['player_thumb_size'] ) ? absint( $input['player_thumb_size'] ) : 28;
        $clean['player_thumb_size'] = max( 20, min( 60, $thumb ) );

        // Custom CSS.
        $clean['custom_css'] = isset( $input['custom_css'] ) ? wp_strip_all_tags( $input['custom_css'] ) : '';

        return $clean;
    }

    /* ------------------------------------------------------------------
     * HELPERS
     * ----------------------------------------------------------------*/

    /**
     * Get a single setting value with fallback to default.
     */
    public static function get( $key ) {
        $settings = get_option( 'tbm_settings', array() );
        if ( isset( $settings[ $key ] ) ) {
            return $settings[ $key ];
        }
        return isset( self::DEFAULTS[ $key ] ) ? self::DEFAULTS[ $key ] : '';
    }

    /* ------------------------------------------------------------------
     * RENDER PAGE
     * ----------------------------------------------------------------*/

    public function render_settings_page() {
        $settings = wp_parse_args( get_option( 'tbm_settings', array() ), self::DEFAULTS );
        ?>
        <div class="wrap tbm-settings-wrap">
            <h1><?php esc_html_e( 'Tournament Bracket Settings', 'tournament-bracket-manager' ); ?></h1>

            <div class="tbm-settings-layout">

                <!-- LEFT: Settings form -->
                <div class="tbm-settings-form-col">
                    <form method="post" action="options.php">
                        <?php settings_fields( 'tbm_settings_group' ); ?>

                        <!-- COLOR SCHEME -->
                        <div class="tbm-settings-section">
                            <h2><?php esc_html_e( 'Color Scheme', 'tournament-bracket-manager' ); ?></h2>
                            <table class="form-table tbm-color-table">
                                <?php
                                $colors = array(
                                    'header_bg'       => __( 'Round Header Background', 'tournament-bracket-manager' ),
                                    'header_color'    => __( 'Round Header Text', 'tournament-bracket-manager' ),
                                    'match_bg'        => __( 'Match Background', 'tournament-bracket-manager' ),
                                    'match_border'    => __( 'Match Border', 'tournament-bracket-manager' ),
                                    'match_hover_bg'  => __( 'Match Hover Background', 'tournament-bracket-manager' ),
                                    'winner_bg'       => __( 'Winner Highlight', 'tournament-bracket-manager' ),
                                    'highlight_color' => __( 'Path Highlight', 'tournament-bracket-manager' ),
                                    'connector_color' => __( 'Connector Lines', 'tournament-bracket-manager' ),
                                    'champion_bg'     => __( 'Champion Banner Background', 'tournament-bracket-manager' ),
                                    'champion_color'  => __( 'Champion Banner Text', 'tournament-bracket-manager' ),
                                );
                                foreach ( $colors as $key => $label ) :
                                    ?>
                                    <tr>
                                        <th scope="row"><label for="tbm_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
                                        <td>
                                            <input type="text"
                                                   id="tbm_<?php echo esc_attr( $key ); ?>"
                                                   name="tbm_settings[<?php echo esc_attr( $key ); ?>]"
                                                   value="<?php echo esc_attr( $settings[ $key ] ); ?>"
                                                   class="tbm-color-picker"
                                                   data-default="<?php echo esc_attr( self::DEFAULTS[ $key ] ); ?>"
                                                   data-css-var="--tbm-<?php echo esc_attr( str_replace( '_', '-', $key ) ); ?>">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </table>
                        </div>

                        <!-- TOURNAMENT DEFAULTS -->
                        <div class="tbm-settings-section">
                            <h2><?php esc_html_e( 'Default Tournament Options', 'tournament-bracket-manager' ); ?></h2>
                            <table class="form-table">
                                <tr>
                                    <th scope="row"><?php esc_html_e( 'Score Tracking', 'tournament-bracket-manager' ); ?></th>
                                    <td>
                                        <label>
                                            <input type="checkbox" name="tbm_settings[default_score_enabled]" value="1"
                                                <?php checked( $settings['default_score_enabled'], '1' ); ?>>
                                            <?php esc_html_e( 'Enable score tracking by default on new tournaments', 'tournament-bracket-manager' ); ?>
                                        </label>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="tbm_default_seeding"><?php esc_html_e( 'Default Seeding Method', 'tournament-bracket-manager' ); ?></label></th>
                                    <td>
                                        <select id="tbm_default_seeding" name="tbm_settings[default_seeding_method]">
                                            <option value="manual" <?php selected( $settings['default_seeding_method'], 'manual' ); ?>><?php esc_html_e( 'Manual', 'tournament-bracket-manager' ); ?></option>
                                            <option value="random" <?php selected( $settings['default_seeding_method'], 'random' ); ?>><?php esc_html_e( 'Random', 'tournament-bracket-manager' ); ?></option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="tbm_default_schedule"><?php esc_html_e( 'Default Schedule Mode', 'tournament-bracket-manager' ); ?></label></th>
                                    <td>
                                        <select id="tbm_default_schedule" name="tbm_settings[default_schedule_mode]">
                                            <option value="classic" <?php selected( $settings['default_schedule_mode'], 'classic' ); ?>><?php esc_html_e( 'Classic — single session', 'tournament-bracket-manager' ); ?></option>
                                            <option value="scheduled" <?php selected( $settings['default_schedule_mode'], 'scheduled' ); ?>><?php esc_html_e( 'Scheduled — assign dates to matches', 'tournament-bracket-manager' ); ?></option>
                                        </select>
                                    </td>
                                </tr>
                                <tr>
                                    <th scope="row"><label for="tbm_thumb_size"><?php esc_html_e( 'Player Thumbnail Size', 'tournament-bracket-manager' ); ?></label></th>
                                    <td>
                                        <input type="number" id="tbm_thumb_size" name="tbm_settings[player_thumb_size]"
                                               value="<?php echo esc_attr( $settings['player_thumb_size'] ); ?>"
                                               min="20" max="60" step="2" style="width:80px;">
                                        <span class="description">px (20–60)</span>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <!-- ADVANCED -->
                        <div class="tbm-settings-section">
                            <h2><?php esc_html_e( 'Advanced', 'tournament-bracket-manager' ); ?></h2>
                            <table class="form-table">
                                <tr>
                                    <th scope="row"><label for="tbm_custom_css"><?php esc_html_e( 'Custom CSS', 'tournament-bracket-manager' ); ?></label></th>
                                    <td>
                                        <textarea id="tbm_custom_css" name="tbm_settings[custom_css]"
                                                  rows="8" class="large-text code"><?php echo esc_textarea( $settings['custom_css'] ); ?></textarea>
                                        <p class="description"><?php esc_html_e( 'Add custom CSS rules for fine-tuning bracket appearance.', 'tournament-bracket-manager' ); ?></p>
                                    </td>
                                </tr>
                            </table>
                        </div>

                        <p class="submit">
                            <?php submit_button( __( 'Save Settings', 'tournament-bracket-manager' ), 'primary', 'submit', false ); ?>
                            <button type="button" id="tbm-reset-defaults" class="button" style="margin-left:10px;">
                                <?php esc_html_e( 'Reset to Defaults', 'tournament-bracket-manager' ); ?>
                            </button>
                        </p>
                    </form>
                </div>

                <!-- RIGHT: Live preview -->
                <div class="tbm-settings-preview-col">
                    <h2><?php esc_html_e( 'Preview', 'tournament-bracket-manager' ); ?></h2>
                    <div class="tbm-settings-preview">
                        <?php $this->render_preview_bracket(); ?>
                    </div>
                </div>

            </div><!-- .tbm-settings-layout -->
        </div>
        <?php
    }

    /* ------------------------------------------------------------------
     * PREVIEW BRACKET (static sample)
     * ----------------------------------------------------------------*/

    private function render_preview_bracket() {
        ?>
        <div class="tbm-bracket" style="font-size:13px;">
            <div class="tbm-bracket-header" style="--tbm-total-rounds:2;">
                <div class="tbm-round-label">Semifinals</div>
                <div class="tbm-round-label">Final</div>
                <div class="tbm-round-label">Champion</div>
            </div>
            <div class="tbm-bracket-body" style="--tbm-total-rounds:2;">

                <!-- Round 1 -->
                <div class="tbm-round" data-round="1">
                    <div class="tbm-match" data-match-id="preview_r1m1" data-status="completed">
                        <div class="tbm-match-player tbm-winner" data-player-id="0">
                            <span class="tbm-player-name">Player 1</span>
                            <span class="tbm-player-score">3</span>
                        </div>
                        <div class="tbm-match-player">
                            <span class="tbm-player-name">Player 2</span>
                            <span class="tbm-player-score">1</span>
                        </div>
                    </div>
                    <div class="tbm-match" data-match-id="preview_r1m2" data-status="ready">
                        <div class="tbm-match-player" data-player-id="0">
                            <span class="tbm-player-name">Player 3</span>
                        </div>
                        <div class="tbm-match-player" data-player-id="0">
                            <span class="tbm-player-name">Player 4</span>
                        </div>
                    </div>
                </div>

                <!-- Round 2 (Final) -->
                <div class="tbm-round" data-round="2">
                    <div class="tbm-match" data-match-id="preview_r2m1" data-status="pending">
                        <div class="tbm-match-player" data-player-id="0">
                            <span class="tbm-player-name">Player 1</span>
                        </div>
                        <div class="tbm-match-player tbm-slot-empty">
                            <span class="tbm-player-name tbm-empty-label">TBD</span>
                        </div>
                    </div>
                </div>

                <!-- Champion -->
                <div class="tbm-round tbm-champion-round">
                    <div class="tbm-champion-banner">
                        <span class="tbm-champion-label">Champion</span>
                        <span class="tbm-champion-name tbm-empty-label">TBD</span>
                    </div>
                </div>

            </div>
        </div>
        <?php
    }
}
