/**
 * Phase 10 — Public Live Cricket Polling Client (DOM-Safe Vanilla JS)
 *
 * Security & Performance Guarantees:
 * - Strictly uses `document.createElement()` and `textContent` ONLY.
 *   ZERO innerHTML, outerHTML, document.write, eval, alert, or open.
 * - Pauses automatically when browser tab is hidden (Page Visibility API).
 * - Stops polling cleanly when a match reaches a terminal status (interval <= 0).
 * - Avoids redundant DOM churn by comparing `state_version` before updating lists.
 */
(function () {
    'use strict';

    function clearEl(el) {
        if (!el) return;
        while (el.firstChild) {
            el.removeChild(el.firstChild);
        }
    }

    function makeEl(tag, className, text) {
        var node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function ballClass(ball) {
        var cls = 'hk-ball-chip';
        if (ball && ball.is_wicket) {
            cls += ' hk-ball-w';
        } else if (ball && ball.is_boundary) {
            cls += ' hk-ball-b';
        } else if (ball && (ball.extra_type === 'wide' || ball.extra_type === 'no_ball' || ball.extra_type === 'penalty')) {
            cls += ' hk-ball-e';
        }
        return cls;
    }

    function formatClock() {
        var d = new Date();
        return 'Updated ' + d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    function initMatchCenter(root) {
        var pollUrl = root.getAttribute('data-poll-url');
        var intervalMs = parseInt(root.getAttribute('data-poll-interval') || '0', 10);
        if (!pollUrl || intervalMs <= 0) {
            var clk = document.getElementById('mc-updated-clock');
            if (clk) clk.textContent = 'Final';
            return;
        }

        var lastVersion = parseInt(root.getAttribute('data-state-version') || '0', 10);
        var timer = null;
        var inFlight = false;

        function scheduleNext(ms) {
            if (timer) {
                window.clearTimeout(timer);
                timer = null;
            }
            if (ms > 0) {
                timer = window.setTimeout(poll, ms);
            }
        }

        function renderBatters(live) {
            var tbody = document.getElementById('mc-batters-body');
            if (!tbody) return;
            clearEl(tbody);

            var rows = [];
            if (live.striker) rows.push({ data: live.striker, onStrike: true });
            if (live.non_striker) rows.push({ data: live.non_striker, onStrike: false });

            if (rows.length === 0) {
                var emptyTr = makeEl('tr');
                var emptyTd = makeEl('td', 'small text-muted py-2', 'Waiting for batters to take guard.');
                emptyTd.setAttribute('colspan', '6');
                emptyTr.appendChild(emptyTd);
                tbody.appendChild(emptyTr);
                return;
            }

            rows.forEach(function (item) {
                var b = item.data;
                var tr = makeEl('tr');
                var nameTd = makeEl('td', 'fw-semibold', b.player_name || 'Batter');
                if (item.onStrike) {
                    nameTd.appendChild(makeEl('span', 'hk-brand-accent', ' *'));
                }
                tr.appendChild(nameTd);
                tr.appendChild(makeEl('td', 'text-end fw-bold', b.runs_scored ?? 0));
                tr.appendChild(makeEl('td', 'text-end', b.balls_faced ?? 0));
                tr.appendChild(makeEl('td', 'text-end', b.fours_hit ?? 0));
                tr.appendChild(makeEl('td', 'text-end', b.sixes_hit ?? 0));
                tr.appendChild(makeEl('td', 'text-end', Number(b.strike_rate || 0).toFixed(2)));
                tbody.appendChild(tr);
            });
        }

        function renderBowler(live) {
            var tbody = document.getElementById('mc-bowler-body');
            if (!tbody) return;
            clearEl(tbody);

            var bw = live.bowler;
            if (!bw) {
                var emptyTr = makeEl('tr');
                var emptyTd = makeEl('td', 'small text-muted py-2', 'No active bowler yet.');
                emptyTd.setAttribute('colspan', '6');
                emptyTr.appendChild(emptyTd);
                tbody.appendChild(emptyTr);
                return;
            }

            var tr = makeEl('tr');
            tr.appendChild(makeEl('td', 'fw-semibold', bw.player_name || 'Bowler'));
            tr.appendChild(makeEl('td', 'text-end', bw.overs_text || '0.0'));
            tr.appendChild(makeEl('td', 'text-end', bw.maidens_bowled ?? 0));
            tr.appendChild(makeEl('td', 'text-end', bw.runs_conceded ?? 0));
            tr.appendChild(makeEl('td', 'text-end fw-bold', bw.wickets_credited ?? 0));
            tr.appendChild(makeEl('td', 'text-end', Number(bw.economy || 0).toFixed(2)));
            tbody.appendChild(tr);
        }

        function renderLastSix(live) {
            var box = document.getElementById('mc-last-six');
            if (!box) return;
            clearEl(box);

            var balls = Array.isArray(live.last_six) ? live.last_six : [];
            if (balls.length === 0) {
                box.appendChild(makeEl('span', 'small text-muted', 'No deliveries bowled yet.'));
                return;
            }
            balls.forEach(function (ball) {
                var chip = makeEl('span', ballClass(ball), ball.label || '•');
                if (ball.over_label) chip.setAttribute('title', 'Over ' + ball.over_label);
                box.appendChild(chip);
            });
        }

        function renderCommentary(live) {
            var list = document.getElementById('mc-commentary');
            if (!list) return;
            clearEl(list);

            var items = Array.isArray(live.commentary) ? live.commentary : [];
            if (items.length === 0) {
                list.appendChild(makeEl('div', 'small text-muted py-3 text-center', 'Commentary will stream here as soon as the first ball is bowled.'));
                return;
            }
            items.forEach(function (cm) {
                var row = makeEl('div', 'd-flex align-items-start gap-2 py-2 border-bottom small');
                var ov = makeEl('span', 'text-muted fw-semibold flex-shrink-0', cm.over_label || '');
                ov.style.minWidth = '34px';
                var badge = makeEl('span', ballClass(cm) + ' flex-shrink-0', cm.badge || '•');
                var text = makeEl('span', 'text-dark', cm.text || '');
                row.appendChild(ov);
                row.appendChild(badge);
                row.appendChild(text);
                list.appendChild(row);
            });
        }

        function renderBriefs(briefs) {
            var wrap = document.getElementById('mc-innings-briefs');
            if (!wrap || !Array.isArray(briefs)) return;
            clearEl(wrap);
            briefs.forEach(function (ib) {
                var label = (ib.is_super_over ? 'SO ' : 'Inn ' + ib.innings_number + ': ')
                    + (ib.batting_team_short || '') + ' '
                    + (ib.total_runs ?? 0) + '/' + (ib.wickets_lost ?? 0)
                    + ' (' + (ib.overs_text || '0.0') + ')';
                wrap.appendChild(makeEl('span', 'badge bg-white bg-opacity-10 text-white fw-normal px-2 py-1', label));
            });
        }

        function applyPayload(data) {
            var match = data.match || {};
            var live = data.live || {};
            var statusBadge = document.getElementById('mc-status-badge');
            if (statusBadge && match.status_label) {
                clearEl(statusBadge);
                if (match.status === 'live' || match.status === 'innings_break' || match.status === 'super_over') {
                    statusBadge.appendChild(makeEl('span', 'hk-live-dot hk-live-dot-white me-1'));
                }
                statusBadge.appendChild(document.createTextNode(String(match.status_label).toUpperCase()));
            }

            var teamEl = document.getElementById('mc-batting-team');
            if (teamEl) teamEl.textContent = live.batting_team || 'Match Score';

            var scoreEl = document.getElementById('mc-score');
            if (scoreEl) scoreEl.textContent = live.score_text || '0/0';

            var oversEl = document.getElementById('mc-overs');
            if (oversEl) oversEl.textContent = '(' + (live.overs_text || '0.0') + ' ov)';

            var crrEl = document.getElementById('mc-crr');
            if (crrEl) crrEl.textContent = Number(live.run_rate || 0).toFixed(2);

            var rrrWrap = document.getElementById('mc-rrr-wrap');
            var rrrEl = document.getElementById('mc-rrr');
            if (rrrWrap && rrrEl) {
                if (live.required_rr !== null && live.required_rr !== undefined) {
                    rrrWrap.classList.remove('d-none');
                    rrrEl.textContent = Number(live.required_rr).toFixed(2);
                } else {
                    rrrWrap.classList.add('d-none');
                }
            }

            var targetWrap = document.getElementById('mc-target-wrap');
            var targetEl = document.getElementById('mc-target');
            if (targetWrap && targetEl) {
                if (live.target_runs !== null && live.target_runs !== undefined) {
                    targetWrap.classList.remove('d-none');
                    targetEl.textContent = String(live.target_runs);
                } else {
                    targetWrap.classList.add('d-none');
                }
            }

            var eqEl = document.getElementById('mc-equation');
            if (eqEl) {
                if (match.result_summary) {
                    eqEl.textContent = match.result_summary;
                } else if (live.target_runs !== null && live.target_runs !== undefined && live.runs_needed !== null && live.runs_needed !== undefined) {
                    eqEl.textContent = 'Target ' + live.target_runs + ' · Need ' + (live.runs_needed ?? 0) + ' runs from ' + (live.balls_remaining ?? 0) + ' balls';
                } else if (live.has_innings) {
                    eqEl.textContent = 'Innings in progress';
                }
            }

            var psEl = document.getElementById('mc-partnership');
            if (psEl) {
                if (live.partnership) {
                    psEl.textContent = 'Partnership: ' + (live.partnership.total_runs ?? 0) + ' (' + (live.partnership.total_balls ?? 0) + 'b)';
                } else {
                    psEl.textContent = '';
                }
            }

            var nextVersion = parseInt(live.state_version || '0', 10);
            if (nextVersion !== lastVersion || !root.hasAttribute('data-hydrated')) {
                var wasHydrated = root.hasAttribute('data-hydrated');
                lastVersion = nextVersion;
                root.setAttribute('data-state-version', String(nextVersion));
                root.setAttribute('data-hydrated', '1');
                renderBatters(live);
                renderBowler(live);
                renderLastSix(live);
                renderCommentary(live);
                renderBriefs(data.innings_briefs);

                if (wasHydrated && window.HKStadium3D && Array.isArray(live.commentary) && live.commentary.length > 0) {
                    var latest = live.commentary[0];
                    if (latest.is_wicket) {
                        window.HKStadium3D.trigger('wicket', { label: 'WICKET!' });
                    } else if (String(latest.badge) === '6') {
                        window.HKStadium3D.trigger('six', { label: 'SIX! +6' });
                    } else if (String(latest.badge) === '4') {
                        window.HKStadium3D.trigger('four', { label: 'FOUR! +4' });
                    } else if (latest.extra_type === 'wide' || latest.extra_type === 'no_ball') {
                        window.HKStadium3D.trigger('extra', { label: String(latest.badge || 'EXTRA') });
                    } else if (parseInt(latest.badge, 10) > 0) {
                        window.HKStadium3D.trigger(String(parseInt(latest.badge, 10)));
                    } else {
                        window.HKStadium3D.trigger('dot', { silent: true });
                    }
                }
            }

            var clock = document.getElementById('mc-updated-clock');
            if (clock) clock.textContent = formatClock();
        }

        function poll() {
            if (document.hidden || inFlight) {
                scheduleNext(intervalMs);
                return;
            }
            inFlight = true;
            fetch(pollUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (res) {
                    if (!res.ok) return null;
                    return res.json();
                })
                .then(function (json) {
                    if (json && json.success && json.data) {
                        applyPayload(json.data);
                        intervalMs = parseInt(json.data.poll_interval_ms || '0', 10);
                    }
                })
                .catch(function () {
                    // Silent transient failure — retry on next interval
                })
                .finally(function () {
                    inFlight = false;
                    scheduleNext(intervalMs);
                });
        }

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && intervalMs > 0) {
                scheduleNext(1000);
            }
        });

        var clockInit = document.getElementById('mc-updated-clock');
        if (clockInit) clockInit.textContent = 'Live updates on';
        scheduleNext(intervalMs);
    }

    function initLiveMatchesGrid(grid) {
        var pollUrl = grid.getAttribute('data-poll-url');
        var search = grid.getAttribute('data-search') || '';
        if (!pollUrl) return;

        var fullUrl = search ? pollUrl + '?q=' + encodeURIComponent(search) : pollUrl;
        var timer = null;
        var inFlight = false;

        function scoreText(scores, teamId) {
            for (var i = 0; i < scores.length; i++) {
                if (Number(scores[i].batting_team_id) === Number(teamId)) {
                    return scores[i].total_runs + '/' + scores[i].wickets_lost + ' (' + scores[i].overs_text + ')';
                }
            }
            return '—';
        }

        function buildCardCol(m) {
            var col = makeEl('div', 'col-12 col-md-6 col-xl-4');
            var card = makeEl('div', 'hk-card hk-pub-match-card p-3 h-100 d-flex flex-column justify-content-between');
            var top = makeEl('div');

            var meta = makeEl('div', 'd-flex justify-content-between align-items-center mb-2 small');
            var tLink = makeEl('a', 'text-muted text-decoration-none text-truncate pe-2', m.tournament_name || '');
            tLink.setAttribute('href', '/series/' + encodeURIComponent(m.tournament_uuid || ''));
            var stCls = (m.status === 'live' || m.status === 'innings_break' || m.status === 'super_over') ? 'hk-status-live' : 'hk-status-other';
            var stLabel = String(m.status || '').replace(/_/g, ' ');
            var pill = makeEl('span', 'hk-status-pill ' + stCls, stLabel);
            meta.appendChild(tLink);
            meta.appendChild(pill);
            top.appendChild(meta);

            var scores = Array.isArray(m.innings_scores) ? m.innings_scores : [];
            [
                { name: m.team_a_name, short: m.team_a_short, color: m.team_a_color || '#0B1F4D', logo: m.team_a_logo, id: m.team_a_id },
                { name: m.team_b_name, short: m.team_b_short, color: m.team_b_color || '#FF7A00', logo: m.team_b_logo, id: m.team_b_id }
            ].forEach(function (team) {
                var row = makeEl('div', 'd-flex align-items-center justify-content-between mb-2');
                var left = makeEl('div', 'd-flex align-items-center gap-2 text-truncate');
                if (team.logo && String(team.logo).charAt(0) === '/') {
                    var img = makeEl('img', 'hk-pub-logo');
                    img.setAttribute('src', team.logo);
                    img.setAttribute('alt', team.short || '');
                    left.appendChild(img);
                } else {
                    var badge = makeEl('span', 'hk-pub-logo-fallback', String(team.short || '').slice(0, 3).toUpperCase());
                    badge.style.background = /^#[0-9a-fA-F]{6}$/.test(team.color) ? team.color : '#0B1F4D';
                    left.appendChild(badge);
                }
                left.appendChild(makeEl('span', 'fw-semibold text-truncate', team.name || ''));
                row.appendChild(left);
                row.appendChild(makeEl('span', 'fw-bold ms-2 flex-shrink-0 small', scoreText(scores, team.id)));
                top.appendChild(row);
            });

            var foot = makeEl('div', 'border-top pt-2 mt-2 d-flex justify-content-between align-items-center small');
            foot.appendChild(makeEl('span', 'text-muted text-truncate pe-2', m.venue_name || m.organization_name || ''));
            var links = makeEl('div', 'd-flex gap-2 flex-shrink-0');
            var mc = makeEl('a', 'fw-semibold text-decoration-none', 'Match Center');
            mc.style.color = 'var(--hk-primary)';
            mc.setAttribute('href', '/match/' + encodeURIComponent(m.uuid || ''));
            links.appendChild(mc);
            if (scores.length > 0) {
                var sc = makeEl('a', 'fw-semibold text-decoration-none', 'Scorecard');
                sc.style.color = 'var(--hk-secondary)';
                sc.setAttribute('href', '/match/' + encodeURIComponent(m.uuid || '') + '/scorecard');
                links.appendChild(sc);
            }
            foot.appendChild(links);

            card.appendChild(top);
            card.appendChild(foot);
            col.appendChild(card);
            return col;
        }

        function pollGrid() {
            if (document.hidden || inFlight) {
                timer = window.setTimeout(pollGrid, 10000);
                return;
            }
            inFlight = true;
            fetch(fullUrl, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (json) {
                    if (!json || !json.success || !json.data) return;
                    var list = Array.isArray(json.data.matches) ? json.data.matches : [];
                    clearEl(grid);
                    if (list.length === 0) {
                        var empty = makeEl('div', 'hk-card hk-empty-state');
                        empty.appendChild(makeEl('h2', 'h6 fw-bold', 'No live matches right now'));
                        empty.appendChild(makeEl('p', 'small text-muted mb-0', 'Check upcoming fixtures or recent results.'));
                        grid.appendChild(empty);
                    } else {
                        var row = makeEl('div', 'row g-3');
                        list.forEach(function (m) { row.appendChild(buildCardCol(m)); });
                        grid.appendChild(row);
                    }
                    var clock = document.getElementById('hk-live-clock');
                    if (clock) clock.textContent = formatClock();
                    var nextMs = parseInt(json.data.poll_interval_ms || '15000', 10);
                    timer = window.setTimeout(pollGrid, nextMs > 0 ? nextMs : 15000);
                })
                .catch(function () {
                    timer = window.setTimeout(pollGrid, 15000);
                })
                .finally(function () {
                    inFlight = false;
                });
        }

        timer = window.setTimeout(pollGrid, 10000);
        window.addEventListener('beforeunload', function () {
            if (timer) window.clearTimeout(timer);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var mcRoot = document.getElementById('hk-match-center');
        if (mcRoot) {
            initMatchCenter(mcRoot);
        }
        var grid = document.getElementById('hk-public-matches-grid');
        if (grid && grid.getAttribute('data-poll-url')) {
            initLiveMatchesGrid(grid);
        }
    });
})();
