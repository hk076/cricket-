/**
 * Phase 12 — OBS 3D Broadcast Overlay Polling Client (DOM-Safe Vanilla JS)
 * Strictly ZERO innerHTML, outerHTML, document.write, eval, alert, or open.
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

  function showBurst(el, text, cls) {
    if (!el) return;
    el.className = 'ov-burst ' + cls + ' show';
    el.textContent = text;
    window.setTimeout(function () {
      el.classList.remove('show');
    }, 2600);
  }

  document.addEventListener('DOMContentLoaded', function () {
    var root = document.getElementById('hkObsOverlay');
    if (!root) return;

    var feedUrl = root.getAttribute('data-feed-url');
    var intervalMs = parseInt(root.getAttribute('data-poll-interval') || '3000', 10);
    var lastSeq = parseInt(root.getAttribute('data-last-seq') || '0', 10);
    var burstEl = document.getElementById('ovBurst');
    var timer = null;

    if (!feedUrl) return;

    function updateOverlay(data) {
      var live = data.live || {};
      var teamShort = document.getElementById('ovTeamShort');
      if (teamShort) teamShort.textContent = live.batting_short || data.team_a_short || 'LIVE';

      var scoreEl = document.getElementById('ovScore');
      if (scoreEl) scoreEl.textContent = live.score_text || '0/0';

      var oversEl = document.getElementById('ovOvers');
      if (oversEl) {
        oversEl.textContent = oversEl.closest('.ov-corner')
          ? '(' + (live.overs_text || '0.0') + ')'
          : 'OV ' + (live.overs_text || '0.0') + ' · ' + (data.tournament_name || 'HK Cricket');
      }

      var fh = document.getElementById('ovFreeHit');
      if (fh) fh.style.display = live.free_hit ? 'inline-block' : 'none';

      var crr = document.getElementById('ovCrr');
      if (crr) crr.textContent = 'CRR ' + Number(live.run_rate || 0).toFixed(2);

      var eq = document.getElementById('ovEquation');
      if (eq) {
        if (data.result_summary) {
          eq.textContent = data.result_summary;
        } else if (live.target_runs !== null && live.target_runs !== undefined && live.runs_needed !== null && live.runs_needed !== undefined) {
          eq.textContent = 'NEED ' + (live.runs_needed || 0) + ' (' + (live.balls_remaining || 0) + 'B)';
        } else {
          eq.textContent = data.status_label || 'LIVE';
        }
      }

      var battersBox = document.getElementById('ovBatters');
      if (battersBox) {
        clearEl(battersBox);
        if (live.striker) {
          var sr = makeEl('div', 'ov-batter-row is-strike');
          sr.appendChild(makeEl('span', '', (live.striker.player_name || 'Batter') + ' *'));
          sr.appendChild(makeEl('span', '', (live.striker.runs_scored || 0) + ' (' + (live.striker.balls_faced || 0) + ')'));
          battersBox.appendChild(sr);
        }
        if (live.non_striker) {
          var nr = makeEl('div', 'ov-batter-row');
          nr.appendChild(makeEl('span', '', live.non_striker.player_name || 'Batter'));
          nr.appendChild(makeEl('span', '', (live.non_striker.runs_scored || 0) + ' (' + (live.non_striker.balls_faced || 0) + ')'));
          battersBox.appendChild(nr);
        }
      }

      var bowlerBox = document.getElementById('ovBowler');
      if (bowlerBox) {
        clearEl(bowlerBox);
        if (live.bowler) {
          bowlerBox.appendChild(makeEl('span', '', live.bowler.player_name || 'Bowler'));
          bowlerBox.appendChild(makeEl('span', '', (live.bowler.wickets_credited || 0) + '-' + (live.bowler.runs_conceded || 0) + ' (' + (live.bowler.overs_text || '0.0') + ')'));
        } else {
          bowlerBox.appendChild(makeEl('span', 'ov-meta', 'This Over'));
        }
      }

      var ballsBox = document.getElementById('ovLastSix');
      if (ballsBox && Array.isArray(live.last_six)) {
        clearEl(ballsBox);
        live.last_six.forEach(function (ball) {
          var cls = 'ov-ball';
          if (ball.is_wicket) cls += ' ov-ball-w';
          else if (ball.is_four || ball.is_six) cls += ' ov-ball-b';
          else if (ball.extra_type === 'wide' || ball.extra_type === 'no_ball' || ball.extra_type === 'penalty') cls += ' ov-ball-e';
          ballsBox.appendChild(makeEl('span', cls, ball.label || '•'));
        });
      }

      if (live.last_event && Number(live.last_event.seq || 0) > lastSeq) {
        lastSeq = Number(live.last_event.seq || 0);
        if (live.last_event.is_wicket) {
          showBurst(burstEl, 'WICKET!', 'ov-burst-wicket');
        } else if (live.last_event.is_six) {
          showBurst(burstEl, 'SIX! +6', 'ov-burst-six');
        } else if (live.last_event.is_four) {
          showBurst(burstEl, 'FOUR! +4', 'ov-burst-four');
        }
      }

      // Live OBS Director Remote Slate Control & Rotating Sponsor Strip
      var dir = data.director || {};
      var slate = String(dir.active_slate || 'scorebar');
      var barEl = document.querySelector('.ov-bar, .ov-corner');
      var slateCard = document.getElementById('ovSlateCard');
      var sponsorStrip = document.getElementById('ovSponsorStrip');
      var sponsors = Array.isArray(data.sponsors) ? data.sponsors : [];

      if (barEl) barEl.style.display = (slate === 'hidden') ? 'none' : '';
      if (slateCard) {
        if (slate === 'scorebar' || slate === 'hidden') {
          slateCard.style.display = 'none';
        } else {
          clearEl(slateCard);
          slateCard.style.display = 'block';
          var head = slate === 'toss' ? 'TOSS UPDATE'
            : (slate === 'partnership' ? 'CURRENT PARTNERSHIP'
            : (slate === 'bowler' ? 'BOWLER FIGURES'
            : (slate === 'playing_xi' ? 'MATCH LINEUPS' : 'OFFICIAL PARTNER')));
          slateCard.appendChild(makeEl('div', '', head)).style.cssText = 'color:#fb923c;font-size:0.8rem;font-weight:800;letter-spacing:.14em;margin-bottom:8px;';
          var bodyText = data.tournament_name || 'HK Cricket Live';
          if (slate === 'toss') {
            bodyText = data.toss_winner ? (data.toss_winner + ' won the toss (' + (data.toss_decision || '') + ')') : 'Toss awaiting update';
          } else if (slate === 'partnership' && live.partnership) {
            bodyText = (live.partnership.total_runs || 0) + ' runs (' + (live.partnership.total_balls || 0) + ' balls)';
          } else if (slate === 'bowler' && live.bowler) {
            bodyText = (live.bowler.player_name || 'Bowler') + ' — ' + (live.bowler.wickets_credited || 0) + '/' + (live.bowler.runs_conceded || 0) + ' (' + (live.bowler.overs_text || '0.0') + ')';
          } else if (slate === 'playing_xi') {
            bodyText = (data.team_a_name || 'Team A') + ' vs ' + (data.team_b_name || 'Team B');
          } else if (slate === 'sponsor' && sponsors.length > 0) {
            bodyText = sponsors[0].name + (sponsors[0].tagline ? ' — ' + sponsors[0].tagline : '');
          }
          slateCard.appendChild(makeEl('div', '', bodyText)).style.cssText = 'font-size:1.5rem;font-weight:800;color:#fff;';
        }
      }

      if (sponsorStrip) {
        if (dir.show_sponsor_strip && sponsors.length > 0 && slate !== 'hidden') {
          var idx = Math.floor(Date.now() / 6000) % sponsors.length;
          var sp = sponsors[idx];
          sponsorStrip.textContent = String(sp.tier || 'PARTNER').toUpperCase() + ' · ' + sp.name + (sp.tagline ? ' — ' + sp.tagline : '');
          sponsorStrip.style.display = 'inline-block';
        } else {
          sponsorStrip.style.display = 'none';
        }
      }

      if (data.poll_interval_ms && Number(data.poll_interval_ms) > 0) {
        intervalMs = Number(data.poll_interval_ms);
      }
    }

    function poll() {
      fetch(feedUrl, { credentials: 'omit', headers: { 'Accept': 'application/json' } })
        .then(function (res) {
          if (!res.ok) return null;
          return res.json();
        })
        .then(function (env) {
          if (env && env.success && env.data) {
            updateOverlay(env.data);
          }
        })
        .catch(function () {})
        .finally(function () {
          timer = window.setTimeout(poll, intervalMs);
        });
    }

    timer = window.setTimeout(poll, intervalMs);
    window.addEventListener('beforeunload', function () {
      if (timer) window.clearTimeout(timer);
    });
  });
})();
