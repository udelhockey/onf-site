/**
 * Tournament Bracket Manager – Frontend Bracket JS
 *
 * Handles: gear icon popover, AJAX advance/clear, player path hover highlighting.
 * No jQuery dependency.
 */
(function () {
    'use strict';

    /* ------------------------------------------------------------------
     * REFERENCES
     * ----------------------------------------------------------------*/

    var currentMatch = null;   // The .tbm-match element the popover is attached to.
    var currentBracket = null; // The closest .tbm-bracket wrapper.

    /** Always get a fresh reference — the element lives at body level. */
    function getPopover() {
        return document.getElementById('tbm-match-popover');
    }

    /* ------------------------------------------------------------------
     * INIT
     * ----------------------------------------------------------------*/

    function init() {
        initGearButtons();
        initPathHighlighting();
        initPopoverClose();
    }

    // The script may load after DOMContentLoaded (footer enqueue).
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    /* ------------------------------------------------------------------
     * GEAR ICON → OPEN POPOVER
     * ----------------------------------------------------------------*/

    function initGearButtons() {
        document.addEventListener('click', function (e) {
            var gear = e.target.closest('.tbm-match-admin-gear');
            if (!gear) return;

            e.stopPropagation();
            var match = gear.closest('.tbm-match');
            if (!match) return;

            currentMatch   = match;
            currentBracket = match.closest('.tbm-bracket');
            openPopover(match);
        });
    }

    function openPopover(matchEl) {
        var popover = getPopover();
        if (!popover) return;

        var status       = matchEl.getAttribute('data-status');
        var matchId      = matchEl.getAttribute('data-match-id');
        var players      = matchEl.querySelectorAll('.tbm-match-player[data-player-id]');
        var bracket      = matchEl.closest('.tbm-bracket');
        var scoreEnabled = bracket && bracket.getAttribute('data-score-enabled') === '1';
        var scheduleMode = bracket && bracket.getAttribute('data-schedule-mode') === 'scheduled';
        var currentDate  = matchEl.getAttribute('data-scheduled-date') || '';

        var openReg      = bracket && bracket.getAttribute('data-open-registration') === '1';

        var body = popover.querySelector('.tbm-popover-body');
        body.innerHTML = '';

        // Show loading/error as hidden.
        popover.querySelector('.tbm-popover-loading').style.display = 'none';
        popover.querySelector('.tbm-popover-error').style.display   = 'none';
        body.style.display = 'block';

        // Detect open slot: if tournament has open registration and match has empty slots.
        var hasEmptySlot = matchEl.querySelector('.tbm-slot-empty') !== null;
        var matchId   = matchEl.getAttribute('data-match-id') || '';
        var isRound1  = matchId.indexOf('r1_') === 0;

        // In open-reg round 1: show manage-slot popover ONLY when there are empty slots.
        // When both slots are filled (status=ready), show the normal advance/score UI
        // but add a "manage players" link to switch to the slot manager.
        if (status === 'open' || (openReg && hasEmptySlot && status !== 'completed')) {
            buildOpenSlotPopover(popover, body, matchEl, scheduleMode, currentDate);
        } else if (status === 'ready' && players.length === 2) {
            buildReadyPopover(popover, body, players, scoreEnabled, scheduleMode, currentDate);
            // In open-reg round 1, add a link to switch to manage-slot view.
            if (openReg && isRound1) {
                var manageLink = document.createElement('div');
                manageLink.className = 'tbm-popover-manage-link';
                manageLink.innerHTML = '<a href="#" class="tbm-popover-manage-toggle">Change players</a>';
                manageLink.querySelector('a').addEventListener('click', function(e) {
                    e.preventDefault();
                    body.innerHTML = '';
                    buildOpenSlotPopover(popover, body, matchEl, scheduleMode, currentDate);
                });
                body.appendChild(manageLink);
            }
        } else if (status === 'completed') {
            buildCompletedPopover(popover, body, players, scheduleMode, currentDate);
        } else if (status === 'pending' && scheduleMode) {
            buildPendingSchedulePopover(popover, body, currentDate);
        } else {
            return;
        }

        // Position and show.
        popover.style.display = 'block';
        positionPopover(popover, matchEl);
    }

    /* ------------------------------------------------------------------
     * POPOVER CONTENT BUILDERS
     * ----------------------------------------------------------------*/

    function buildReadyPopover(popover, body, players, scoreEnabled, scheduleMode, currentDate) {
        var title = popover.querySelector('.tbm-popover-title');
        if (title) title.textContent = 'Select Winner';

        // Date field for scheduled mode.
        if (scheduleMode) {
            appendDateField(body, currentDate);
        }

        for (var i = 0; i < players.length; i++) {
            var p    = players[i];
            var pid  = p.getAttribute('data-player-id');
            var name = (p.querySelector('.tbm-player-name') || {}).textContent || 'Player';
            var img  = p.querySelector('.tbm-player-thumb');
            var src  = img ? img.src : '';

            var row = document.createElement('div');
            row.className = 'tbm-popover-player';
            row.setAttribute('data-player-id', pid);

            row.innerHTML =
                '<img src="' + escAttr(src) + '" class="tbm-popover-thumb" alt="">' +
                '<span class="tbm-popover-name">' + escHtml(name) + '</span>' +
                (scoreEnabled ? '<input type="number" class="tbm-popover-score" placeholder="Score" min="0" data-slot="' + (i + 1) + '">' : '') +
                '<button type="button" class="tbm-popover-select-btn" title="Select as winner">&#10003;</button>';

            body.appendChild(row);

            if (i === 0) {
                var vs = document.createElement('div');
                vs.className = 'tbm-popover-vs';
                vs.textContent = 'vs';
                body.appendChild(vs);
            }
        }

        // Bind click handlers — clicking the row OR the ✓ button selects the winner.
        var rows = body.querySelectorAll('.tbm-popover-player');
        rows.forEach(function (row) {
            row.addEventListener('click', function (e) {
                // Don't trigger if clicking inside the score input.
                if (e.target.classList.contains('tbm-popover-score')) return;
                selectWinner(row);
            });
        });
    }

    function buildCompletedPopover(popover, body, players, scheduleMode, currentDate) {
        var title = popover.querySelector('.tbm-popover-title');
        if (title) title.textContent = 'Match Result';

        if (scheduleMode) {
            appendDateField(body, currentDate);
        }

        for (var i = 0; i < players.length; i++) {
            var p    = players[i];
            var pid  = p.getAttribute('data-player-id');
            var name = (p.querySelector('.tbm-player-name') || {}).textContent || 'Player';
            var img  = p.querySelector('.tbm-player-thumb');
            var src  = img ? img.src : '';
            var isWinner = p.classList.contains('tbm-winner');

            var row = document.createElement('div');
            row.className = 'tbm-popover-player' + (isWinner ? ' tbm-popover-winner-highlight' : '');
            row.setAttribute('data-player-id', pid);

            var scoreEl = p.querySelector('.tbm-player-score');
            var scoreText = scoreEl ? scoreEl.textContent : '';

            row.innerHTML =
                '<img src="' + escAttr(src) + '" class="tbm-popover-thumb" alt="">' +
                '<span class="tbm-popover-name">' + escHtml(name) + (isWinner ? ' ★' : '') + '</span>' +
                (scoreText ? '<span style="font-weight:600;margin-left:auto;">' + escHtml(scoreText) + '</span>' : '');

            body.appendChild(row);

            if (i === 0) {
                var vs = document.createElement('div');
                vs.className = 'tbm-popover-vs';
                vs.textContent = 'vs';
                body.appendChild(vs);
            }
        }

        // Clear button.
        var clearBtn = document.createElement('button');
        clearBtn.type = 'button';
        clearBtn.className = 'tbm-popover-clear-btn';
        clearBtn.textContent = 'Clear Result';
        clearBtn.addEventListener('click', function () {
            doClearResult();
        });
        body.appendChild(clearBtn);
    }

    /* ------------------------------------------------------------------
     * POPOVER POSITIONING
     * ----------------------------------------------------------------*/

    function positionPopover(popover, matchEl) {
        var rect = matchEl.getBoundingClientRect();
        var pw   = 260; // popover width
        var gap  = 36;  // gap from match edge (accounts for gear icon)

        var left = rect.right + gap;
        var top  = rect.top + (rect.height / 2);

        // If it would overflow the right edge, put it on the left.
        if (left + pw > window.innerWidth - 10) {
            left = rect.left - pw - 12;
        }

        // Vertical: center on the match, but keep on screen.
        var ph = popover.offsetHeight || 200;
        top = top - (ph / 2);
        if (top < 10) top = 10;
        if (top + ph > window.innerHeight - 10) top = window.innerHeight - ph - 10;

        popover.style.left = left + 'px';
        popover.style.top  = top + 'px';
    }

    /* ------------------------------------------------------------------
     * POPOVER CLOSE
     * ----------------------------------------------------------------*/

    function initPopoverClose() {
        // Close button.
        document.addEventListener('click', function (e) {
            if (e.target.closest('.tbm-popover-close')) {
                closePopover();
            }
        });

        // Click outside.
        document.addEventListener('mousedown', function (e) {
            var popover = getPopover();
            if (!popover || popover.style.display === 'none') return;
            if (!popover.contains(e.target) && !e.target.closest('.tbm-match-admin-gear')) {
                closePopover();
            }
        });

        // Escape key.
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closePopover();
            }
        });
    }

    function closePopover() {
        var popover = getPopover();
        if (popover) {
            popover.style.display = 'none';
        }
        currentMatch = null;
        currentBracket = null;
    }

    /* ------------------------------------------------------------------
     * SCHEDULED MODE: DATE FIELD & PENDING POPOVER
     * ----------------------------------------------------------------*/

    function appendDateField(container, currentDate) {
        var wrap = document.createElement('div');
        wrap.className = 'tbm-popover-date-wrap';
        wrap.innerHTML =
            '<label class="tbm-popover-date-label">Scheduled Date</label>' +
            '<div class="tbm-popover-date-row">' +
            '<input type="date" class="tbm-popover-date-input" value="' + escAttr(currentDate || '') + '">' +
            '<button type="button" class="tbm-popover-date-save" title="Save date">&#10003;</button>' +
            '</div>';
        container.appendChild(wrap);

        // Save date button.
        wrap.querySelector('.tbm-popover-date-save').addEventListener('click', function () {
            doUpdateDate();
        });
    }

    function buildPendingSchedulePopover(popover, body, currentDate) {
        var title = popover.querySelector('.tbm-popover-title');
        if (title) title.textContent = 'Schedule Match';

        appendDateField(body, currentDate);

        var hint = document.createElement('p');
        hint.className = 'tbm-popover-hint';
        hint.textContent = 'Players TBD — set a date for this upcoming match.';
        body.appendChild(hint);
    }

    function buildOpenSlotPopover(popover, body, matchEl, scheduleMode, currentDate) {
        var title = popover.querySelector('.tbm-popover-title');
        if (title) title.textContent = 'Manage Slot';

        if (scheduleMode) {
            appendDateField(body, currentDate);
        }

        // Show existing players with remove buttons.
        var existingPlayers = matchEl.querySelectorAll('.tbm-match-player[data-player-id]');
        if (existingPlayers.length > 0) {
            var section = document.createElement('div');
            section.className = 'tbm-popover-current-players';
            var label = document.createElement('div');
            label.className = 'tbm-popover-date-label';
            label.textContent = 'Current Players';
            section.appendChild(label);

            for (var i = 0; i < existingPlayers.length; i++) {
                var pid  = existingPlayers[i].getAttribute('data-player-id');
                var name = (existingPlayers[i].querySelector('.tbm-player-name') || {}).textContent || 'Player';
                var row  = document.createElement('div');
                row.className = 'tbm-popover-player';
                row.innerHTML =
                    '<span class="tbm-popover-name">' + escHtml(name) + '</span>' +
                    '<button type="button" class="tbm-popover-remove-btn" data-player-id="' + escAttr(pid) + '" title="Remove">✕</button>';
                row.querySelector('.tbm-popover-remove-btn').addEventListener('click', (function(playerId) {
                    return function(e) {
                        e.stopPropagation();
                        doRemovePlayer(playerId);
                    };
                })(pid));
                section.appendChild(row);
            }
            body.appendChild(section);
        }

        // Show search if there are empty slots.
        var hasEmpty = matchEl.querySelector('.tbm-slot-empty') !== null;
        if (hasEmpty) {
            var searchWrap = document.createElement('div');
            searchWrap.className = 'tbm-popover-search-wrap';
            var searchLabel = document.createElement('div');
            searchLabel.className = 'tbm-popover-date-label';
            searchLabel.textContent = 'Add Player';
            searchWrap.appendChild(searchLabel);
            searchWrap.innerHTML +=
                '<input type="text" class="tbm-popover-search-input" placeholder="Search players…">' +
                '<div class="tbm-popover-search-results"></div>';
            body.appendChild(searchWrap);

            var searchInput  = searchWrap.querySelector('.tbm-popover-search-input');
            var resultsDiv   = searchWrap.querySelector('.tbm-popover-search-results');
            var debounceTimer = null;

            searchInput.addEventListener('input', function () {
                clearTimeout(debounceTimer);
                var q = searchInput.value.trim();
                if (q.length < 2) { resultsDiv.innerHTML = ''; return; }
                debounceTimer = setTimeout(function () { searchPlayers(q, resultsDiv); }, 300);
            });

            setTimeout(function () { searchInput.focus(); }, 50);
        }
    }

    /**
     * Get all player IDs already placed in the bracket.
     */
    function getPlacedPlayerIds(bracket) {
        var placed = {};
        if (!bracket) return placed;
        var slots = bracket.querySelectorAll('.tbm-match-player[data-player-id]');
        for (var i = 0; i < slots.length; i++) {
            var pid = slots[i].getAttribute('data-player-id');
            if (pid) placed[pid] = true;
        }
        return placed;
    }

    function searchPlayers(query, resultsDiv) {
        var data = new FormData();
        data.append('action', 'tbm_search_players_frontend');
        data.append('nonce', tbmBracket.nonce);
        data.append('search', query);

        // Get already-placed player IDs for duplicate detection.
        var placedIds = getPlacedPlayerIds(currentBracket);

        fetch(tbmBracket.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
            resultsDiv.innerHTML = '';
            if (!resp.success || !resp.data.players || !resp.data.players.length) {
                resultsDiv.innerHTML = '<div class="tbm-popover-hint">No players found.</div>';
                return;
            }
            resp.data.players.forEach(function (p) {
                var isPlaced = placedIds[String(p.id)];
                var row = document.createElement('div');
                row.className = 'tbm-popover-player' + (isPlaced ? ' tbm-popover-player-placed' : '');
                row.innerHTML =
                    '<img src="' + escAttr(p.thumbnail) + '" class="tbm-popover-thumb" alt="">' +
                    '<span class="tbm-popover-name">' + escHtml(p.name) + '</span>' +
                    (isPlaced
                        ? '<span class="tbm-popover-placed-badge">In bracket</span>'
                        : '<button type="button" class="tbm-popover-select-btn" title="Assign">+</button>');
                if (!isPlaced) {
                    row.addEventListener('click', function () {
                        doAssignPlayer(p.id);
                    });
                }
                resultsDiv.appendChild(row);
            });
        })
        .catch(function () {
            resultsDiv.innerHTML = '<div class="tbm-popover-hint">Search failed.</div>';
        });
    }

    function doRemovePlayer(playerId) {
        if (!currentMatch || !currentBracket) return;

        var tournamentId = currentBracket.getAttribute('data-tournament-id');
        var matchId      = currentMatch.getAttribute('data-match-id');

        showPopoverLoading();

        var data = new FormData();
        data.append('action', 'tbm_remove_player_from_match');
        data.append('nonce', tbmBracket.nonce);
        data.append('tournament_id', tournamentId);
        data.append('match_id', matchId);
        data.append('player_id', playerId);

        fetch(tbmBracket.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
            if (resp.success && resp.data.html) {
                replaceBracketHTML(currentBracket, resp.data.html);
                closePopover();
            } else {
                showPopoverError(resp.data && resp.data.message ? resp.data.message : 'An error occurred.');
            }
        })
        .catch(function () {
            showPopoverError('Network error. Please try again.');
        });
    }

    function doAssignPlayer(playerId) {
        if (!currentMatch || !currentBracket) return;

        var popover      = getPopover();
        var tournamentId = currentBracket.getAttribute('data-tournament-id');
        var matchId      = currentMatch.getAttribute('data-match-id');

        // Get date if present.
        var dateInput = popover ? popover.querySelector('.tbm-popover-date-input') : null;
        var schedDate = dateInput ? dateInput.value : '';

        showPopoverLoading();

        var data = new FormData();
        data.append('action', 'tbm_assign_player');
        data.append('nonce', tbmBracket.nonce);
        data.append('tournament_id', tournamentId);
        data.append('match_id', matchId);
        data.append('player_id', playerId);
        if (schedDate) data.append('scheduled_date', schedDate);

        fetch(tbmBracket.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
            if (resp.success && resp.data.html) {
                replaceBracketHTML(currentBracket, resp.data.html);
                closePopover();
            } else {
                showPopoverError(resp.data && resp.data.message ? resp.data.message : 'An error occurred.');
            }
        })
        .catch(function () {
            showPopoverError('Network error. Please try again.');
        });
    }

    function doUpdateDate() {
        if (!currentMatch || !currentBracket) return;

        var popover      = getPopover();
        var dateInput    = popover ? popover.querySelector('.tbm-popover-date-input') : null;
        var newDate      = dateInput ? dateInput.value : '';
        var tournamentId = currentBracket.getAttribute('data-tournament-id');
        var matchId      = currentMatch.getAttribute('data-match-id');

        showPopoverLoading();

        var data = new FormData();
        data.append('action', 'tbm_update_match_date');
        data.append('nonce', tbmBracket.nonce);
        data.append('tournament_id', tournamentId);
        data.append('match_id', matchId);
        data.append('scheduled_date', newDate);

        fetch(tbmBracket.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
            if (resp.success && resp.data.html) {
                replaceBracketHTML(currentBracket, resp.data.html);
                closePopover();
            } else {
                showPopoverError(resp.data && resp.data.message ? resp.data.message : 'An error occurred.');
            }
        })
        .catch(function () {
            showPopoverError('Network error. Please try again.');
        });
    }

    /* ------------------------------------------------------------------
     * AJAX: ADVANCE WINNER
     * ----------------------------------------------------------------*/

    function selectWinner(row) {
        if (!currentMatch || !currentBracket) return;

        var popover = getPopover();
        var winnerId     = row.getAttribute('data-player-id');
        var tournamentId = currentBracket.getAttribute('data-tournament-id');
        var matchId      = currentMatch.getAttribute('data-match-id');

        // Collect scores if present.
        var p1Score = '';
        var p2Score = '';
        if (popover) {
            var scoreInputs = popover.querySelectorAll('.tbm-popover-score');
            scoreInputs.forEach(function (inp) {
                if (inp.getAttribute('data-slot') === '1') p1Score = inp.value;
                if (inp.getAttribute('data-slot') === '2') p2Score = inp.value;
            });
        }

        showPopoverLoading();

        var data = new FormData();
        data.append('action', 'tbm_advance_winner');
        data.append('nonce', tbmBracket.nonce);
        data.append('tournament_id', tournamentId);
        data.append('match_id', matchId);
        data.append('winner_id', winnerId);
        if (p1Score !== '') data.append('player_1_score', p1Score);
        if (p2Score !== '') data.append('player_2_score', p2Score);

        // Include scheduled date if present in the popover.
        if (popover) {
            var dateInput = popover.querySelector('.tbm-popover-date-input');
            if (dateInput && dateInput.value) {
                data.append('scheduled_date', dateInput.value);
            }
        }

        fetch(tbmBracket.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
            if (resp.success && resp.data.html) {
                replaceBracketHTML(currentBracket, resp.data.html);
                closePopover();
            } else {
                showPopoverError(resp.data && resp.data.message ? resp.data.message : 'An error occurred.');
            }
        })
        .catch(function () {
            showPopoverError('Network error. Please try again.');
        });
    }

    /* ------------------------------------------------------------------
     * AJAX: CLEAR RESULT
     * ----------------------------------------------------------------*/

    function doClearResult() {
        if (!currentMatch || !currentBracket) return;

        var tournamentId = currentBracket.getAttribute('data-tournament-id');
        var matchId      = currentMatch.getAttribute('data-match-id');

        showPopoverLoading();

        var data = new FormData();
        data.append('action', 'tbm_clear_result');
        data.append('nonce', tbmBracket.nonce);
        data.append('tournament_id', tournamentId);
        data.append('match_id', matchId);

        fetch(tbmBracket.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
            if (resp.success && resp.data.html) {
                replaceBracketHTML(currentBracket, resp.data.html);
                closePopover();
            } else {
                showPopoverError(resp.data && resp.data.message ? resp.data.message : 'An error occurred.');
            }
        })
        .catch(function () {
            showPopoverError('Network error. Please try again.');
        });
    }

    /* ------------------------------------------------------------------
     * BRACKET HTML REPLACEMENT
     * ----------------------------------------------------------------*/

    function replaceBracketHTML(bracketEl, newHTML) {
        // Replace everything inside .tbm-bracket except the popover.
        // The AJAX returns the inner bracket (header + body), so we replace
        // all children of .tbm-bracket that aren't the popover.
        var temp = document.createElement('div');
        temp.innerHTML = newHTML;

        // Remove old header + body.
        var oldHeader = bracketEl.querySelector('.tbm-bracket-header');
        var oldBody   = bracketEl.querySelector('.tbm-bracket-body');
        if (oldHeader) oldHeader.remove();
        if (oldBody) oldBody.remove();

        // Prepend new header + body.
        var newHeader = temp.querySelector('.tbm-bracket-header');
        var newBody   = temp.querySelector('.tbm-bracket-body');

        if (newHeader) bracketEl.insertBefore(newHeader, bracketEl.firstChild);
        if (newBody) {
            if (newHeader && newHeader.nextSibling) {
                bracketEl.insertBefore(newBody, newHeader.nextSibling);
            } else {
                bracketEl.appendChild(newBody);
            }
        }

        // Re-init event listeners (since DOM was replaced).
        // Gear buttons use event delegation on document, so no re-init needed.
        // Path highlighting also uses delegation, so we're fine.
    }

    /* ------------------------------------------------------------------
     * POPOVER HELPERS
     * ----------------------------------------------------------------*/

    function showPopoverLoading() {
        var popover = getPopover();
        if (!popover) return;
        popover.querySelector('.tbm-popover-body').style.display    = 'none';
        popover.querySelector('.tbm-popover-error').style.display   = 'none';
        popover.querySelector('.tbm-popover-loading').style.display = 'block';
    }

    function showPopoverError(msg) {
        var popover = getPopover();
        if (!popover) return;
        popover.querySelector('.tbm-popover-loading').style.display = 'none';
        var errEl = popover.querySelector('.tbm-popover-error');
        errEl.textContent = msg;
        errEl.style.display = 'block';
        popover.querySelector('.tbm-popover-body').style.display = 'block';
    }

    /* ------------------------------------------------------------------
     * PLAYER PATH HIGHLIGHTING
     * ----------------------------------------------------------------*/

    function initPathHighlighting() {
        document.addEventListener('mouseenter', function (e) {
            var player = e.target.closest('.tbm-match-player[data-player-id]');
            if (!player) return;

            var playerId = player.getAttribute('data-player-id');
            var bracket  = player.closest('.tbm-bracket');
            if (!bracket || !playerId) return;

            // Find all matches in this bracket containing this player.
            var allPlayers = bracket.querySelectorAll('.tbm-match-player[data-player-id="' + playerId + '"]');
            allPlayers.forEach(function (p) {
                var match = p.closest('.tbm-match');
                if (match) match.classList.add('tbm-path-highlight');
            });
        }, true);

        document.addEventListener('mouseleave', function (e) {
            var player = e.target.closest('.tbm-match-player[data-player-id]');
            if (!player) return;

            var bracket = player.closest('.tbm-bracket');
            if (!bracket) return;

            var highlighted = bracket.querySelectorAll('.tbm-path-highlight');
            highlighted.forEach(function (el) {
                el.classList.remove('tbm-path-highlight');
            });
        }, true);
    }

    /* ------------------------------------------------------------------
     * UTILITIES
     * ----------------------------------------------------------------*/

    function escHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(str || ''));
        return div.innerHTML;
    }

    function escAttr(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

})();
