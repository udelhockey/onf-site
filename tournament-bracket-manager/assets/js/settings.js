/**
 * Tournament Bracket Manager – Settings Page JS
 *
 * Initialises WP color pickers, live-updates the preview bracket,
 * and handles "Reset to Defaults".
 */
(function ($) {
    'use strict';

    var $preview = $('.tbm-settings-preview');

    $(document).ready(function () {
        initColorPickers();
        initResetButton();
        initThumbSizeSync();
    });

    /* ------------------------------------------------------------------
     * COLOR PICKERS
     * ----------------------------------------------------------------*/

    function initColorPickers() {
        $('.tbm-color-picker').each(function () {
            var $input = $(this);

            $input.wpColorPicker({
                change: function (event, ui) {
                    updatePreviewVar($input, ui.color.toString());
                },
                clear: function () {
                    // On clear, revert to default.
                    var def = $input.data('default') || '';
                    updatePreviewVar($input, def);
                }
            });
        });
    }

    function updatePreviewVar($input, color) {
        var cssVar = $input.data('css-var');
        if (cssVar && $preview.length) {
            $preview[0].style.setProperty(cssVar, color);
        }
    }

    /* ------------------------------------------------------------------
     * RESET TO DEFAULTS
     * ----------------------------------------------------------------*/

    function initResetButton() {
        $('#tbm-reset-defaults').on('click', function () {
            if (!confirm('Reset all settings to their default values?')) {
                return;
            }

            $('.tbm-color-picker').each(function () {
                var $input = $(this);
                var def = $input.data('default') || '';
                $input.wpColorPicker('color', def);
                updatePreviewVar($input, def);
            });

            // Reset non-color fields.
            $('input[name="tbm_settings[default_score_enabled]"]').prop('checked', false);
            $('select[name="tbm_settings[default_seeding_method]"]').val('manual');
            $('select[name="tbm_settings[default_schedule_mode]"]').val('classic');
            $('input[name="tbm_settings[player_thumb_size]"]').val(28).trigger('input');
            $('textarea[name="tbm_settings[custom_css]"]').val('');
        });
    }

    /* ------------------------------------------------------------------
     * THUMBNAIL SIZE SYNC
     * ----------------------------------------------------------------*/

    function initThumbSizeSync() {
        $('input[name="tbm_settings[player_thumb_size]"]').on('input change', function () {
            var val = parseInt(this.value, 10) || 28;
            if ($preview.length) {
                $preview[0].style.setProperty('--tbm-thumb-size', val + 'px');
            }
        });
    }

})(jQuery);
