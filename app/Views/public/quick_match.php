<?php
/**
 * Phase 15 — Quick Match Scorer (10-Second Start, Zero Login Required)
 * Works completely offline in localStorage for gully, box & friendly matches!
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <div class="small text-uppercase fw-bold hk-brand-accent">10-Second Start &middot; Works Offline</div>
        <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);">Quick Match Scorer (Gully / Box Cricket)</h1>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/tools/toss" class="btn btn-outline-secondary btn-sm">3D Coin Toss</a>
        <button type="button" class="btn btn-outline-danger btn-sm" id="qmResetBtn">New Match</button>
    </div>
</div>

<!-- Setup Card -->
<section id="qmSetup" class="hk-card p-4 mb-4">
    <h2 class="h6 fw-bold mb-3">Start Scoring in 10 Seconds</h2>
    <div class="row g-3">
        <div class="col-12 col-md-4">
            <label class="form-label small fw-semibold" for="qmTeamA">Batting Team (1st)</label>
            <input id="qmTeamA" type="text" class="form-control" value="Runija XI" maxlength="40">
        </div>
        <div class="col-12 col-md-4">
            <label class="form-label small fw-semibold" for="qmTeamB">Bowling Team (Chasing)</label>
            <input id="qmTeamB" type="text" class="form-control" value="Ujjain Warriors" maxlength="40">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="qmOvers">Overs</label>
            <input id="qmOvers" type="number" class="form-control" value="6" min="1" max="50">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold" for="qmWickets">Max Wkts</label>
            <input id="qmWickets" type="number" class="form-control" value="10" min="1" max="11">
        </div>
    </div>
    <button type="button" class="btn hk-btn-accent px-4 mt-3" id="qmStartBtn">Start Match Now &rarr;</button>
</section>

<!-- Live Scorer Panel -->
<section id="qmLive" class="d-none">
    <div class="hk-pub-scoreboard p-3 p-md-4 text-white mb-3">
        <div class="d-flex justify-content-between align-items-center mb-1 small text-white-75">
            <span id="qmInningsLabel">1st Innings</span>
            <span id="qmTargetLabel"></span>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3">
            <div>
                <div class="h5 fw-bold mb-0" id="qmBattingName">Team A</div>
                <div class="d-flex align-items-baseline gap-2">
                    <span class="display-4 fw-bold hk-score-num" style="color:#fb923c;" id="qmScore">0/0</span>
                    <span class="fs-5 text-white-75" id="qmOverText">(0.0 / 6)</span>
                </div>
                <div class="small fw-semibold text-warning" id="qmStatusLine">Match in progress</div>
            </div>
            <div class="d-flex gap-2">
                <div class="hk-pub-rate-box"><div class="small text-white-75">CRR</div><div class="fw-bold fs-5" id="qmCrr">0.00</div></div>
                <div class="hk-pub-rate-box"><div class="small text-white-75">4s / 6s</div><div class="fw-bold fs-5" id="qmBoundaries">0 / 0</div></div>
            </div>
        </div>
        <div class="mt-3 pt-2 border-top border-light border-opacity-25 d-flex flex-wrap align-items-center gap-2">
            <span class="small text-white-75 me-1">Recent Balls:</span>
            <div id="qmBalls" class="d-flex flex-wrap gap-1"></div>
        </div>
    </div>

    <!-- Big Outdoor Tap Buttons -->
    <div class="hk-card p-3 p-md-4 mb-3">
        <div class="row g-2 text-center mb-3">
            <div class="col-4 col-md-2"><button type="button" class="btn btn-outline-dark btn-lg w-100 fw-bold" data-qm-ball="0">0</button></div>
            <div class="col-4 col-md-2"><button type="button" class="btn btn-outline-primary btn-lg w-100 fw-bold" data-qm-ball="1">1</button></div>
            <div class="col-4 col-md-2"><button type="button" class="btn btn-outline-primary btn-lg w-100 fw-bold" data-qm-ball="2">2</button></div>
            <div class="col-4 col-md-2"><button type="button" class="btn btn-outline-primary btn-lg w-100 fw-bold" data-qm-ball="3">3</button></div>
            <div class="col-4 col-md-2"><button type="button" class="btn btn-info btn-lg w-100 fw-bold text-white" data-qm-ball="4">4</button></div>
            <div class="col-4 col-md-2"><button type="button" class="btn btn-success btn-lg w-100 fw-bold" data-qm-ball="6">6</button></div>
        </div>
        <div class="row g-2">
            <div class="col-4 col-md-3"><button type="button" class="btn btn-danger btn-lg w-100 fw-bold" data-qm-ball="W">WICKET</button></div>
            <div class="col-4 col-md-3"><button type="button" class="btn btn-warning btn-lg w-100 fw-bold" data-qm-ball="WD">WD +1</button></div>
            <div class="col-4 col-md-3"><button type="button" class="btn btn-warning btn-lg w-100 fw-bold" data-qm-ball="NB">NB +1</button></div>
            <div class="col-12 col-md-3"><button type="button" class="btn btn-outline-secondary btn-lg w-100 fw-bold" id="qmUndoBtn">Undo</button></div>
        </div>
    </div>

    <div class="d-flex flex-wrap justify-content-between gap-2">
        <button type="button" class="btn hk-btn-primary btn-sm px-3" id="qmSwitchBtn">Start 2nd Innings &rarr;</button>
        <div class="d-flex flex-wrap gap-2">
            <a id="qmWaLink" href="https://wa.me/" target="_blank" rel="noopener" class="btn btn-success btn-sm px-3">Share on WhatsApp</a>
            <button type="button" class="btn btn-outline-dark btn-sm px-3" id="qmCopyBtn">Copy Summary</button>
        </div>
    </div>
</section>

<script>
(function () {
  'use strict';
  var KEY = 'hk_quick_match_v1';
  var state = null;

  function load() {
    try { return JSON.parse(window.localStorage.getItem(KEY) || 'null'); } catch (e) { return null; }
  }
  function save() {
    try { window.localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
  }
  function formatOvers(legal) { return Math.floor(legal / 6) + '.' + (legal % 6); }

  function currentInn() { return state.innings[state.active]; }

  function shareText() {
    var i0 = state.innings[0], i1 = state.innings[1];
    var score = i0.name + ': ' + i0.runs + '/' + i0.wickets + ' (' + formatOvers(i0.legal) + ')';
    if (state.active === 1 || i1.legal > 0 || i1.runs > 0) {
      score += ' | ' + i1.name + ': ' + i1.runs + '/' + i1.wickets + ' (' + formatOvers(i1.legal) + ')';
    }
    var status = document.getElementById('qmStatusLine').textContent || '';
    return '🏏 ' + state.teamA + ' vs ' + state.teamB + '\n📊 ' + score + '\n🔥 ' + status + '\nScored on HK Cricket Live';
  }

  function render() {
    var setup = document.getElementById('qmSetup');
    var live = document.getElementById('qmLive');
    if (!state) { setup.classList.remove('d-none'); live.classList.add('d-none'); return; }
    setup.classList.add('d-none'); live.classList.remove('d-none');

    var inn = currentInn();
    document.getElementById('qmInningsLabel').textContent = state.active === 0 ? '1st Innings' : '2nd Innings (Chase)';
    document.getElementById('qmBattingName').textContent = inn.name;
    document.getElementById('qmScore').textContent = inn.runs + '/' + inn.wickets;
    document.getElementById('qmOverText').textContent = '(' + formatOvers(inn.legal) + ' / ' + state.overs + ' ov)';
    document.getElementById('qmCrr').textContent = inn.legal > 0 ? ((inn.runs / inn.legal) * 6).toFixed(2) : '0.00';
    document.getElementById('qmBoundaries').textContent = inn.fours + ' / ' + inn.sixes;

    var maxBalls = state.overs * 6;
    var targetEl = document.getElementById('qmTargetLabel');
    var statusEl = document.getElementById('qmStatusLine');
    var switchBtn = document.getElementById('qmSwitchBtn');

    if (state.active === 0) {
      targetEl.textContent = '';
      if (inn.legal >= maxBalls || inn.wickets >= state.maxWickets) {
        statusEl.textContent = '1st innings complete! Target: ' + (inn.runs + 1);
      } else {
        statusEl.textContent = (maxBalls - inn.legal) + ' balls remaining';
      }
      switchBtn.classList.remove('d-none');
    } else {
      var target = state.innings[0].runs + 1;
      var need = target - inn.runs;
      var rem = maxBalls - inn.legal;
      targetEl.textContent = 'Target: ' + target;
      if (need <= 0) {
        statusEl.textContent = inn.name + ' won by ' + Math.max(0, state.maxWickets - inn.wickets) + ' wickets!';
      } else if (rem <= 0 || inn.wickets >= state.maxWickets) {
        if (need === 1) statusEl.textContent = 'Match TIED!';
        else statusEl.textContent = state.innings[0].name + ' won by ' + (need - 1) + ' runs!';
      } else {
        statusEl.textContent = 'Need ' + need + ' runs from ' + rem + ' balls';
      }
      switchBtn.classList.add('d-none');
    }

    var ballsWrap = document.getElementById('qmBalls');
    while (ballsWrap.firstChild) ballsWrap.removeChild(ballsWrap.firstChild);
    inn.events.slice(-12).forEach(function (ev) {
      var chip = document.createElement('span');
      chip.className = 'hk-ball-chip';
      if (ev === 'W') chip.className += ' hk-ball-w';
      else if (ev === '4') chip.className += ' hk-ball-b';
      else if (ev === '6') chip.className += ' hk-ball-six';
      else if (ev === 'WD' || ev === 'NB') chip.className += ' hk-ball-e';
      chip.textContent = ev;
      ballsWrap.appendChild(chip);
    });

    var wa = document.getElementById('qmWaLink');
    wa.href = 'https://wa.me/?text=' + encodeURIComponent(shareText());
  }

  function record(code) {
    if (!state) return;
    var inn = currentInn();
    inn.events.push(code);
    if (code === 'WD' || code === 'NB') { inn.runs += 1; }
    else if (code === 'W') { inn.wickets += 1; inn.legal += 1; if (window.HKPhase15) window.HKPhase15.playSound('wicket'); }
    else {
      var r = Number(code);
      inn.runs += r; inn.legal += 1;
      if (r === 4) { inn.fours += 1; if (window.HKPhase15) window.HKPhase15.playSound('four'); }
      if (r === 6) { inn.sixes += 1; if (window.HKPhase15) window.HKPhase15.playSound('six'); }
    }
    save(); render();
  }

  function undo() {
    if (!state) return;
    var inn = currentInn();
    var ev = inn.events.pop();
    if (!ev) return;
    if (ev === 'WD' || ev === 'NB') inn.runs = Math.max(0, inn.runs - 1);
    else if (ev === 'W') { inn.wickets = Math.max(0, inn.wickets - 1); inn.legal = Math.max(0, inn.legal - 1); }
    else {
      var r = Number(ev);
      inn.runs = Math.max(0, inn.runs - r); inn.legal = Math.max(0, inn.legal - 1);
      if (r === 4) inn.fours = Math.max(0, inn.fours - 1);
      if (r === 6) inn.sixes = Math.max(0, inn.sixes - 1);
    }
    save(); render();
  }

  document.getElementById('qmStartBtn').addEventListener('click', function () {
    var a = (document.getElementById('qmTeamA').value || 'Team A').trim();
    var b = (document.getElementById('qmTeamB').value || 'Team B').trim();
    var ov = Math.min(50, Math.max(1, Number(document.getElementById('qmOvers').value || 6)));
    var wk = Math.min(11, Math.max(1, Number(document.getElementById('qmWickets').value || 10)));
    state = {
      teamA: a, teamB: b, overs: ov, maxWickets: wk, active: 0,
      innings: [
        { name: a, runs: 0, wickets: 0, legal: 0, fours: 0, sixes: 0, events: [] },
        { name: b, runs: 0, wickets: 0, legal: 0, fours: 0, sixes: 0, events: [] }
      ]
    };
    save(); render();
  });

  document.getElementById('qmResetBtn').addEventListener('click', function () {
    state = null; try { window.localStorage.removeItem(KEY); } catch (e) {} render();
  });
  document.getElementById('qmSwitchBtn').addEventListener('click', function () {
    if (!state) return; state.active = 1; save(); render();
  });
  document.getElementById('qmUndoBtn').addEventListener('click', undo);
  document.querySelectorAll('[data-qm-ball]').forEach(function (btn) {
    btn.addEventListener('click', function () { record(btn.getAttribute('data-qm-ball')); });
  });
  document.getElementById('qmCopyBtn').addEventListener('click', function () {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(shareText()).then(function () {
        var b = document.getElementById('qmCopyBtn');
        b.textContent = 'Copied!';
        setTimeout(function () { b.textContent = 'Copy Summary'; }, 1500);
      }).catch(function () {});
    }
  });

  state = load();
  render();
})();
</script>
