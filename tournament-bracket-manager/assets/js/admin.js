/**
 * Tournament Bracket Manager – Admin JS
 *
 * Handles: player search, chip/tag management, drag-and-drop seeding,
 * start/reset/reseed AJAX actions, and shortcode copy.
 */
(function ($) {
    'use strict';

    /* ------------------------------------------------------------------
     * STATE
     * ----------------------------------------------------------------*/

    // Selected players as an ordered array of { id, name, thumbnail }.
    var selectedPlayers = (typeof tbmPlayersData !== 'undefined') ? tbmPlayersData.slice() : [];
    var searchTimer = null;

    /* ------------------------------------------------------------------
     * INIT
     * ----------------------------------------------------------------*/

    $(document).ready(function () {
        initPlayerSearch();
        initSortable();
        initSeedingMethodToggle();
        initOpenRegToggle();
        initStartButton();
        initActionButtons();
        initCopyButtons();
        syncHiddenInput();

        // Reset WordPress "unsaved changes" detection after our JS initialises
        // hidden inputs — otherwise WP thinks the form is dirty on load.
        setTimeout(function () {
            if (window.wp && wp.data && wp.data.dispatch) {
                try { wp.data.dispatch('core/editor').autosave(); } catch (e) {}
            }
            // Classic editor fallback: reset the dirty flag.
            if (typeof postL10n !== 'undefined') {
                $(window).off('beforeunload.edit-post');
            }
        }, 500);
    });

    /* ------------------------------------------------------------------
     * PLAYER SEARCH
     * ----------------------------------------------------------------*/

    function initPlayerSearch() {
        var $input   = $('#tbm-player-search');
        var $results = $('#tbm-search-results');

        if (!$input.length) return;

        $input.on('input', function () {
            var query = $.trim($input.val());
            clearTimeout(searchTimer);

            if (query.length < 2) {
                $results.hide().empty();
                return;
            }

            searchTimer = setTimeout(function () {
                doSearch(query);
            }, 300);
        });

        // Close results when clicking outside.
        $(document).on('mousedown', function (e) {
            if (!$(e.target).closest('.tbm-player-search-wrap').length) {
                $results.hide();
            }
        });
    }

    function doSearch(query) {
        var $results = $('#tbm-search-results');
        var excludeIds = selectedPlayers.map(function (p) { return p.id; });

        $.post(tbmAdmin.ajaxUrl, {
            action:  'tbm_search_players',
            nonce:   tbmAdmin.nonce,
            search:  query,
            exclude: excludeIds
        }, function (resp) {
            $results.empty();

            if (!resp.success || !resp.data.length) {
                $results.html('<div class="tbm-search-empty">No players found.</div>').show();
                return;
            }

            resp.data.forEach(function (player) {
                var $item = $(
                    '<div class="tbm-search-item" data-id="' + player.id + '">' +
                        '<img src="' + escAttr(player.thumbnail) + '" alt="" class="tbm-search-thumb">' +
                        '<span>' + escHtml(player.name) + '</span>' +
                    '</div>'
                );
                $item.on('click', function () {
                    addPlayer(player);
                    $results.hide().empty();
                    $('#tbm-player-search').val('').focus();
                });
                $results.append($item);
            });

            $results.show();
        });
    }

    /* ------------------------------------------------------------------
     * PLAYER MANAGEMENT
     * ----------------------------------------------------------------*/

    function addPlayer(player) {
        // Prevent duplicates.
        for (var i = 0; i < selectedPlayers.length; i++) {
            if (selectedPlayers[i].id === player.id) return;
        }

        selectedPlayers.push(player);
        renderSeedList();
        syncHiddenInput();
    }

    function removePlayer(playerId) {
        selectedPlayers = selectedPlayers.filter(function (p) {
            return p.id !== playerId;
        });
        renderSeedList();
        syncHiddenInput();
    }

    function renderSeedList() {
        var $list = $('#tbm-seed-list');
        $list.empty();

        selectedPlayers.forEach(function (player, index) {
            var $li = $(
                '<li class="tbm-seed-item" data-player-id="' + player.id + '">' +
                    '<span class="tbm-seed-handle dashicons dashicons-menu"></span>' +
                    '<span class="tbm-seed-number">' + (index + 1) + '</span>' +
                    '<img src="' + escAttr(player.thumbnail) + '" alt="" class="tbm-seed-thumb">' +
                    '<span class="tbm-seed-name">' + escHtml(player.name) + '</span>' +
                    '<button type="button" class="tbm-remove-player" data-player-id="' + player.id + '" title="Remove">&times;</button>' +
                '</li>'
            );
            $list.append($li);
        });

        // Bind remove buttons.
        $list.find('.tbm-remove-player').on('click', function () {
            removePlayer(parseInt($(this).data('player-id'), 10));
        });

        // Re-init sortable.
        initSortable();

        // Update count.
        $('#tbm-player-count').text(selectedPlayers.length);
    }

    function syncHiddenInput() {
        var ids = selectedPlayers.map(function (p) { return p.id; });
        $('#tbm-player-ids').val(ids.join(','));
        $('#tbm-player-count').text(selectedPlayers.length);
    }

    /* ------------------------------------------------------------------
     * DRAG-AND-DROP SEEDING
     * ----------------------------------------------------------------*/

    function initSortable() {
        var $list = $('#tbm-seed-list');
        if (!$list.length) return;

        if ($list.sortable('instance')) {
            $list.sortable('destroy');
        }

        $list.sortable({
            handle: '.tbm-seed-handle',
            axis: 'y',
            containment: 'parent',
            tolerance: 'pointer',
            update: function () {
                // Rebuild selectedPlayers array from DOM order.
                var newOrder = [];
                $list.children('.tbm-seed-item').each(function () {
                    var id = parseInt($(this).data('player-id'), 10);
                    var player = selectedPlayers.find(function (p) { return p.id === id; });
                    if (player) newOrder.push(player);
                });
                selectedPlayers = newOrder;

                // Renumber seeds.
                $list.children('.tbm-seed-item').each(function (i) {
                    $(this).find('.tbm-seed-number').text(i + 1);
                });

                syncHiddenInput();
            }
        });
    }

    /* ------------------------------------------------------------------
     * SEEDING METHOD TOGGLE
     * ----------------------------------------------------------------*/

    function initSeedingMethodToggle() {
        $('input[name="tbm_seeding_method"]').on('change', function () {
            if ($(this).val() === 'random') {
                $('#tbm-random-note').show();
            } else {
                $('#tbm-random-note').hide();
            }
        });
    }

    function initOpenRegToggle() {
        var $checkbox = $('input[name="tbm_open_registration"]');
        var $sizeGroup = $('#tbm-bracket-size-group');

        $checkbox.on('change', function () {
            if (this.checked) {
                $sizeGroup.slideDown(200);
            } else {
                $sizeGroup.slideUp(200);
            }
        });
    }

    /* ------------------------------------------------------------------
     * START TOURNAMENT
     * ----------------------------------------------------------------*/

    function initStartButton() {
        $('#tbm-start-btn').on('click', function () {
            var $btn     = $(this);
            var $spinner = $('#tbm-start-spinner');

            if (selectedPlayers.length < 4) {
                alert(tbmAdmin.i18n.minPlayers);
                return;
            }

            if (!confirm(tbmAdmin.i18n.confirmStart)) {
                return;
            }

            var tournamentId = $('#tbm-setup-draft').data('tournament-id');
            var seedingMethod = $('input[name="tbm_seeding_method"]:checked').val() || 'manual';
            var scoreEnabled  = $('input[name="tbm_score_enabled"]').is(':checked') ? '1' : '0';
            var scheduleMode  = $('input[name="tbm_schedule_mode"]:checked').val() || 'classic';
            var openReg       = $('input[name="tbm_open_registration"]').is(':checked') ? '1' : '0';
            var bracketSize   = openReg === '1' ? ($('#tbm_bracket_size').val() || '0') : '0';
            var playerIds     = selectedPlayers.map(function (p) { return p.id; });

            $btn.prop('disabled', true);
            $spinner.addClass('is-active');

            $.post(tbmAdmin.ajaxUrl, {
                action:            'tbm_start_tournament',
                nonce:             tbmAdmin.nonce,
                tournament_id:     tournamentId,
                player_ids:        playerIds,
                seeding_method:    seedingMethod,
                score_enabled:     scoreEnabled,
                schedule_mode:     scheduleMode,
                open_registration: openReg,
                bracket_size:      bracketSize
            }, function (resp) {
                if (resp.success) {
                    // Reload the page to show the active state.
                    window.location.reload();
                } else {
                    alert(resp.data && resp.data.message ? resp.data.message : tbmAdmin.i18n.error);
                    $btn.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            }).fail(function () {
                alert(tbmAdmin.i18n.error);
                $btn.prop('disabled', false);
                $spinner.removeClass('is-active');
            });
        });
    }

    /* ------------------------------------------------------------------
     * ACTION BUTTONS (Reset, Re-seed, Complete)
     * ----------------------------------------------------------------*/

    function initActionButtons() {
        // Reset
        $(document).on('click', '#tbm-reset-btn', function () {
            if (!confirm(tbmAdmin.i18n.confirmReset)) return;
            doTournamentAction('tbm_reset_tournament', $(this).data('tournament-id'));
        });

        // Re-seed
        $(document).on('click', '#tbm-reseed-btn', function () {
            if (!confirm(tbmAdmin.i18n.confirmReseed)) return;
            doTournamentAction('tbm_reseed_tournament', $(this).data('tournament-id'));
        });

        // Complete
        $(document).on('click', '#tbm-complete-btn', function () {
            doMarkComplete($(this).data('tournament-id'));
        });
    }

    function doTournamentAction(action, tournamentId) {
        var $spinner = $('#tbm-action-spinner');
        $spinner.addClass('is-active');

        $.post(tbmAdmin.ajaxUrl, {
            action:        action,
            nonce:         tbmAdmin.nonce,
            tournament_id: tournamentId
        }, function (resp) {
            if (resp.success) {
                window.location.reload();
            } else {
                alert(resp.data && resp.data.message ? resp.data.message : tbmAdmin.i18n.error);
                $spinner.removeClass('is-active');
            }
        }).fail(function () {
            alert(tbmAdmin.i18n.error);
            $spinner.removeClass('is-active');
        });
    }

    function doMarkComplete(tournamentId) {
        // Simple — just update the status via a quick AJAX call.
        $.post(tbmAdmin.ajaxUrl, {
            action:        'tbm_mark_complete',
            nonce:         tbmAdmin.nonce,
            tournament_id: tournamentId
        }, function () {
            window.location.reload();
        });
    }

    /* ------------------------------------------------------------------
     * COPY TO CLIPBOARD
     * ----------------------------------------------------------------*/

    function initCopyButtons() {
        $(document).on('click', '.tbm-copy-btn', function (e) {
            e.preventDefault();
            var text = $(this).data('copy') || $(this).text();
            var $el  = $(this);

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () {
                    showCopied($el);
                });
            } else {
                // Fallback.
                var $temp = $('<textarea>').val(text).appendTo('body').select();
                document.execCommand('copy');
                $temp.remove();
                showCopied($el);
            }
        });
    }

    function showCopied($el) {
        var orig = $el.text();
        $el.text(tbmAdmin.i18n.copied);
        setTimeout(function () {
            $el.text(orig);
        }, 1500);
    }

    /* ------------------------------------------------------------------
     * UTILITIES
     * ----------------------------------------------------------------*/

    function escHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str));
        return div.innerHTML;
    }

    function escAttr(str) {
        return String(str).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

})(jQuery);
