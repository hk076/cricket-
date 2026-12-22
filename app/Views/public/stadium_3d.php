<?php
/**
 * Realistic Broadcast 3D Match Center (Public Preview Portal)
 * Inspired by ICC / ESPNcricinfo / Cricbuzz / Star Sports Hawk-Eye Broadcasts.
 * 100% Pure HTML5 + PHP + CSS3 + Vanilla JS (zero external frameworks, works without DB).
 *
 * @var string $developer
 * @var string $tagline
 */
?>
<!-- Public Match Ticker Strip (Cricbuzz / ESPNcricinfo Style) -->
<section class="hk-ticker-strip mb-3" aria-label="Featured matches ticker">
    <a href="/3d-stadium" class="hk-ticker-card is-active">
        <div class="hk-ticker-meta">
            <span class="text-danger"><span class="hk-live-pip-sm me-1"></span>Live &middot; Preview</span>
            <span class="text-muted">T20 Final</span>
        </div>
        <div class="hk-ticker-row"><span>ROYAL TITANS</span><span>185/6 (20.0)</span></div>
        <div class="hk-ticker-row"><span>RUNIJA XI</span><span id="tkScore">154/3 (16.3)</span></div>
        <div class="hk-ticker-note" id="tkNote">RNJ need 32 runs in 21 balls</div>
    </a>
    <a href="/upcoming" class="hk-ticker-card">
        <div class="hk-ticker-meta">
            <span class="text-primary">Upcoming</span>
            <span class="text-muted">Match 14</span>
        </div>
        <div class="hk-ticker-row"><span>MALWA KINGS</span><span class="text-muted">—</span></div>
        <div class="hk-ticker-row"><span>UJJAIN LIONS</span><span class="text-muted">—</span></div>
        <div class="hk-ticker-note text-muted">Starts Tomorrow, 19:00 IST</div>
    </a>
    <a href="/results" class="hk-ticker-card">
        <div class="hk-ticker-meta">
            <span class="text-success">Result</span>
            <span class="text-muted">Semi-Final 2</span>
        </div>
        <div class="hk-ticker-row"><span>INDORE WARRIORS</span><span>172/7</span></div>
        <div class="hk-ticker-row"><span>RATLAM HEROES</span><span>158/9</span></div>
        <div class="hk-ticker-note text-success">IND won by 14 runs</div>
    </a>
    <a href="/series" class="hk-ticker-card">
        <div class="hk-ticker-meta">
            <span class="text-dark">Series Hub</span>
            <span class="text-muted">Public</span>
        </div>
        <div class="hk-ticker-row"><span>HK Premier Cup</span><span class="text-muted">8 Teams</span></div>
        <div class="hk-ticker-row"><span class="text-muted fw-normal">Points &amp; NRR</span><span class="text-primary">View &rarr;</span></div>
        <div class="hk-ticker-note text-muted">Verified ball-by-ball standings</div>
    </a>
</section>

<!-- Portal Separation Breadcrumb -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted">
        <span class="badge bg-dark-subtle text-dark fw-semibold me-1">PUBLIC PREVIEW</span>
        <span class="fw-semibold text-dark">HK Premier Cup 2026</span> &middot; Final &middot; Runija International Stadium &middot; T20
    </div>
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <button type="button" class="btn btn-dark btn-sm py-1 px-2" data-voice-toggle style="font-size:0.75rem;font-weight:700;">Voice OFF</button>
        <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2" data-voice-mic style="font-size:0.75rem;font-weight:700;">Mic Score</button>
        <a href="/tools/poster" class="btn btn-outline-warning btn-sm py-1 px-2" style="font-size:0.75rem;font-weight:700;">Poster</a>
        <a href="/download-app" class="hk-getapp-btn py-1 px-2" style="font-size:0.74rem;">Get App</a>
        <a href="/admin" class="btn btn-outline-dark btn-sm py-1 px-2" style="font-size:0.75rem;font-weight:700;">Admin Backend &rarr;</a>
    </div>
</div>

<!-- Broadcast Scoreboard Header -->
<section class="hk-pub-scoreboard p-3 p-md-4 text-white mb-3">
    <div class="row align-items-center g-3">
        <div class="col-12 col-lg-5">
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="hk-pub-live-badge"><span class="hk-live-dot hk-live-dot-white me-1"></span>LIVE</span>
                <span class="small text-white-75">2nd Innings &middot; Target 186</span>
            </div>
            <div class="d-flex align-items-center gap-3 mb-1">
                <span class="hk-team-crest" style="background:linear-gradient(135deg,#0369a1,#0284c7);">RNJ</span>
                <div>
                    <div class="d-flex align-items-baseline gap-2 flex-wrap">
                        <span class="h4 fw-bold mb-0">RUNIJA XI</span>
                        <span class="display-6 fw-bold mb-0" style="color:#fb923c;font-variant-numeric:tabular-nums;" id="simScore">154/3</span>
                        <span class="fs-6 text-white-75" id="simOvers">(16.3)</span>
                    </div>
                    <div class="small text-white-75" id="simSummary">Need 32 runs from 21 balls &middot; ROYAL TITANS 185/6 (20.0)</div>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-7 col-lg-4">
            <div class="small text-white-75 mb-1 d-flex justify-content-between">
                <span>This Over</span>
                <span id="simOverRuns">14 runs</span>
            </div>
            <div class="d-flex flex-wrap gap-2 mb-2" id="simBalls">
                <span class="hk-ball-chip">1</span>
                <span class="hk-ball-chip hk-ball-b">4</span>
                <span class="hk-ball-chip">0</span>
                <span class="hk-ball-chip hk-ball-six">6</span>
                <span class="hk-ball-chip">2</span>
                <span class="hk-ball-chip">1</span>
            </div>
            <div class="small d-flex justify-content-between mb-1" style="font-size:0.7rem;">
                <span id="wpALabel" style="color:#7dd3fc;font-weight:700;">RNJ 64%</span>
                <span class="text-white-50">WIN PROBABILITY</span>
                <span id="wpBLabel" style="color:#fdba74;font-weight:700;">RTN 36%</span>
            </div>
            <div class="hk-winprob-bar" aria-label="Win probability meter">
                <div class="hk-winprob-a" id="wpABar" style="width:64%;"></div>
                <div class="hk-winprob-b" id="wpBBar" style="width:36%;"></div>
            </div>
        </div>

        <div class="col-12 col-md-5 col-lg-3">
            <div class="d-flex gap-2 justify-content-lg-end">
                <div class="hk-pub-rate-box px-3 py-2 text-center flex-fill flex-lg-grow-0">
                    <div class="text-white-50" style="font-size:0.66rem;font-weight:700;">CRR</div>
                    <div class="fw-bold fs-5" id="simCrr" style="font-variant-numeric:tabular-nums;">9.33</div>
                </div>
                <div class="hk-pub-rate-box px-3 py-2 text-center flex-fill flex-lg-grow-0">
                    <div class="text-white-50" style="font-size:0.66rem;font-weight:700;">RRR</div>
                    <div class="fw-bold fs-5" id="simRrr" style="color:#fb923c;font-variant-numeric:tabular-nums;">9.14</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Photorealistic Broadcast 3D Stadium + Hawk-Eye + Wagon Wheel -->
<section class="hk-stadium-stage hk-stadium-stage-lg mb-4"
         data-hk-stadium-3d="1"
         data-camera="stadium"
         aria-label="Realistic 3D Cricket Broadcast Arena">
    <canvas class="hk-stadium-canvas" aria-label="Photorealistic stadium and Hawk-Eye tracking canvas"></canvas>

    <div class="hk-stadium-hud-top">
        <span class="hk-stadium-badge"><span class="hk-live-pip-sm"></span> HAWK-EYE LIVE TRACKING</span>
        <span class="hk-stadium-badge">DRAG PAN &middot; SCROLL ZOOM</span>
    </div>

    <div class="hk-telemetry-card" aria-live="polite">
        <div class="hk-telemetry-label">BALL SPEED</div>
        <div class="hk-telemetry-val" data-tel-speed>139.2 km/h</div>
        <div class="hk-telemetry-label mt-2">SHOT DISTANCE</div>
        <div class="hk-telemetry-val" data-tel-dist style="color:#fbbf24;">94m</div>
        <div class="hk-telemetry-label mt-2" data-tel-label style="color:#34d399;font-weight:700;">MAXIMUM &bull; 31&deg;</div>
    </div>

    <div class="hk-stadium-callout" aria-live="polite"></div>

    <div class="hk-stadium-controls">
        <div class="hk-cam-group" role="group" aria-label="Broadcast camera mode">
            <button type="button" class="hk-cam-btn is-active" data-cam-preset="stadium">3D Stadium</button>
            <button type="button" class="hk-cam-btn" data-cam-preset="hawkeye">Hawk-Eye Pitch</button>
            <button type="button" class="hk-cam-btn" data-cam-preset="wagon">Wagon Wheel 360&deg;</button>
        </div>

        <div class="d-flex flex-wrap gap-1" role="group" aria-label="Simulate delivery">
            <button type="button" class="hk-shot-btn" data-sim-shot="dot" data-sim-runs="0" data-sim-legal="1" data-sim-label="0">Dot</button>
            <button type="button" class="hk-shot-btn" data-sim-shot="1" data-sim-runs="1" data-sim-legal="1" data-sim-label="1">1</button>
            <button type="button" class="hk-shot-btn" data-sim-shot="2" data-sim-runs="2" data-sim-legal="1" data-sim-label="2">2</button>
            <button type="button" class="hk-shot-btn hk-shot-four" data-sim-shot="four" data-sim-runs="4" data-sim-legal="1" data-sim-label="4">4</button>
            <button type="button" class="hk-shot-btn hk-shot-six" data-sim-shot="six" data-sim-runs="6" data-sim-legal="1" data-sim-label="6">6</button>
            <button type="button" class="hk-shot-btn hk-shot-wicket" data-sim-shot="wicket" data-sim-runs="0" data-sim-legal="1" data-sim-wkt="1" data-sim-label="W">W</button>
            <button type="button" class="hk-shot-btn" data-sim-shot="wide" data-sim-runs="1" data-sim-legal="0" data-sim-extra="1" data-sim-label="WD">WD</button>
            <button type="button" class="hk-shot-btn" data-sim-shot="nb" data-sim-runs="1" data-sim-legal="0" data-sim-extra="1" data-sim-label="NB">NB</button>
            <button type="button" class="hk-shot-btn" id="simResetBtn">Reset</button>
        </div>
    </div>
</section>

<!-- Main Content Grid: Realistic Match Tabs + Right Match Info Column -->
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="hk-card overflow-hidden">
            <div class="hk-mc-tabs px-3" role="tablist">
                <button type="button" class="hk-mc-tab is-active" data-tab-target="tabLive">Live &amp; Commentary</button>
                <button type="button" class="hk-mc-tab" data-tab-target="tabScorecard">Scorecard</button>
                <button type="button" class="hk-mc-tab" data-tab-target="tabSquads">Playing XI</button>
                <button type="button" class="hk-mc-tab" data-tab-target="tabVenue">Pitch &amp; Info</button>
            </div>

            <!-- Live & Commentary Tab -->
            <div class="p-3 p-md-4" id="tabLive" data-tab-panel>
                <div class="table-responsive mb-3">
                    <table class="table table-sm mb-0 align-middle" style="font-size:0.86rem;">
                        <thead class="table-light">
                            <tr><th>Batter</th><th class="text-end">R</th><th class="text-end">B</th><th class="text-end">4s</th><th class="text-end">6s</th><th class="text-end">SR</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="fw-bold">R. Sharma <span style="color:#ea580c;">*</span></td>
                                <td class="text-end fw-bold" id="bat1R">72</td>
                                <td class="text-end" id="bat1B">41</td>
                                <td class="text-end">7</td><td class="text-end">3</td>
                                <td class="text-end" id="bat1Sr">175.6</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">V. Patel</td>
                                <td class="text-end fw-bold">34</td>
                                <td class="text-end">24</td>
                                <td class="text-end">3</td><td class="text-end">1</td>
                                <td class="text-end">141.7</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="table-responsive mb-4">
                    <table class="table table-sm mb-0 align-middle" style="font-size:0.86rem;">
                        <thead class="table-light">
                            <tr><th>Bowler</th><th class="text-end">O</th><th class="text-end">M</th><th class="text-end">R</th><th class="text-end">W</th><th class="text-end">Eco</th></tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="fw-bold">A. Khan</td>
                                <td class="text-end" id="bowlO">3.3</td>
                                <td class="text-end">0</td>
                                <td class="text-end" id="bowlR">29</td>
                                <td class="text-end fw-bold" id="bowlW">2</td>
                                <td class="text-end" id="bowlEco">8.29</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h2 class="h6 fw-bold mb-2">Ball-by-Ball Commentary</h2>
                <div id="simCommentary" class="d-flex flex-column gap-2 small">
                    <div class="d-flex gap-3 py-2 border-bottom">
                        <span class="fw-bold text-muted" style="min-width:34px;">16.3</span>
                        <span class="hk-ball-chip" style="width:26px;height:26px;min-width:26px;font-size:0.68rem;">1</span>
                        <span><strong>A. Khan to R. Sharma:</strong> Worked neatly off the pads to deep mid-wicket for a sharp single.</span>
                    </div>
                    <div class="d-flex gap-3 py-2 border-bottom">
                        <span class="fw-bold text-muted" style="min-width:34px;">16.2</span>
                        <span class="hk-ball-chip hk-ball-six" style="width:26px;height:26px;min-width:26px;font-size:0.68rem;">6</span>
                        <span><strong>A. Khan to R. Sharma:</strong> Launched high over long-on! Clean swing of the bat, sails 94m into the second tier!</span>
                    </div>
                    <div class="d-flex gap-3 py-2 border-bottom">
                        <span class="fw-bold text-muted" style="min-width:34px;">16.1</span>
                        <span class="hk-ball-chip hk-ball-b" style="width:26px;height:26px;min-width:26px;font-size:0.68rem;">4</span>
                        <span><strong>A. Khan to V. Patel:</strong> Full outside off, crunched through extra cover with pure timing for four!</span>
                    </div>
                </div>
            </div>

            <!-- Scorecard Tab -->
            <div class="p-3 p-md-4 d-none" id="tabScorecard" data-tab-panel>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h3 class="h6 fw-bold mb-0">ROYAL TITANS — 1st Innings</h3>
                    <span class="fw-bold small">185/6 (20.0 ov)</span>
                </div>
                <table class="table table-sm small mb-3">
                    <thead class="table-light"><tr><th>Batter</th><th>Status</th><th class="text-end">R</th><th class="text-end">B</th><th class="text-end">4s</th><th class="text-end">6s</th><th class="text-end">SR</th></tr></thead>
                    <tbody>
                        <tr><td class="fw-semibold">D. Verma (c)</td><td class="text-muted">c Patel b Yadav</td><td class="text-end fw-bold">68</td><td class="text-end">42</td><td class="text-end">6</td><td class="text-end">4</td><td class="text-end">161.9</td></tr>
                        <tr><td class="fw-semibold">S. Iyer</td><td class="text-muted">b Rana</td><td class="text-end fw-bold">49</td><td class="text-end">31</td><td class="text-end">5</td><td class="text-end">2</td><td class="text-end">158.1</td></tr>
                        <tr><td class="fw-semibold">M. Joshi</td><td class="text-muted">not out</td><td class="text-end fw-bold">37</td><td class="text-end">20</td><td class="text-end">2</td><td class="text-end">3</td><td class="text-end">185.0</td></tr>
                    </tbody>
                </table>
                <div class="small text-muted">Full live database scorecards appear at <code>/match/{uuid}/scorecard</code> for published tournaments.</div>
            </div>

            <!-- Playing XI Tab -->
            <div class="p-3 p-md-4 d-none" id="tabSquads" data-tab-panel>
                <div class="row g-3 small">
                    <div class="col-12 col-md-6">
                        <h3 class="h6 fw-bold mb-2">RUNIJA XI</h3>
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item px-0 py-1">R. Sharma (c) &middot; Opening Batter</li>
                            <li class="list-group-item px-0 py-1">K. Rathore &middot; Top Order</li>
                            <li class="list-group-item px-0 py-1">V. Patel &middot; All-Rounder</li>
                            <li class="list-group-item px-0 py-1">M. Yadav &middot; Fast Bowler</li>
                            <li class="list-group-item px-0 py-1">H. Rana &middot; Pace All-Rounder</li>
                        </ul>
                    </div>
                    <div class="col-12 col-md-6">
                        <h3 class="h6 fw-bold mb-2">ROYAL TITANS</h3>
                        <ul class="list-group list-group-flush">
                            <li class="list-group-item px-0 py-1">D. Verma (c) &middot; Batter</li>
                            <li class="list-group-item px-0 py-1">S. Iyer &middot; Middle Order</li>
                            <li class="list-group-item px-0 py-1">M. Joshi (wk) &middot; Finisher</li>
                            <li class="list-group-item px-0 py-1">A. Khan &middot; Strike Bowler</li>
                            <li class="list-group-item px-0 py-1">P. Singh &middot; Leg Spinner</li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Pitch & Info Tab -->
            <div class="p-3 p-md-4 d-none" id="tabVenue" data-tab-panel>
                <div class="row g-3 small">
                    <div class="col-6 col-md-4"><div class="text-muted">Venue</div><div class="fw-bold">Runija International Stadium</div></div>
                    <div class="col-6 col-md-4"><div class="text-muted">Surface</div><div class="fw-bold">Hard Turf &middot; True Bounce</div></div>
                    <div class="col-6 col-md-4"><div class="text-muted">Average 1st Inn</div><div class="fw-bold">178 Runs</div></div>
                    <div class="col-6 col-md-4"><div class="text-muted">Dew Factor</div><div class="fw-bold text-primary">Moderate (Evening)</div></div>
                    <div class="col-6 col-md-4"><div class="text-muted">Boundary Avg</div><div class="fw-bold">68m / 72m Straight</div></div>
                    <div class="col-6 col-md-4"><div class="text-muted">Toss</div><div class="fw-bold">RNJ opted to bowl</div></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Sidebar: Public vs Admin Architecture Card -->
    <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        <div class="hk-card p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0">Manhattan Chart (Overs)</h2>
                <span class="small text-muted" style="font-size:0.7rem;">
                    <span style="color:#f97316;">&#9632;</span> RTN &nbsp;
                    <span style="color:#0284c7;">&#9632;</span> RNJ
                </span>
            </div>
            <svg id="hkManhattanSvg" viewBox="0 0 440 130" class="w-100" role="img" aria-label="Over by over runs comparison chart"></svg>
        </div>

        <div class="hk-card p-3">
            <h2 class="h6 fw-bold mb-2">Partnership &amp; Equations</h2>
            <div class="d-flex justify-content-between small mb-1"><span class="text-muted">Current Stand</span><strong id="simStand">68 (39b)</strong></div>
            <div class="d-flex justify-content-between small mb-1"><span class="text-muted">Projected Score</span><strong id="simProj">186</strong></div>
            <div class="d-flex justify-content-between small"><span class="text-muted">Last 5 Overs</span><strong>54 / 1</strong></div>
        </div>

        <div class="hk-card overflow-hidden">
            <img src="/assets/images/pitch-pov.jpg" alt="Realistic 22-yard cricket pitch under floodlights" class="w-100" style="height:145px;object-fit:cover;">
            <div class="p-3">
                <span class="hk-admin-tag mb-2">SEPARATED ARCHITECTURE</span>
                <h2 class="h6 fw-bold mb-1">Public Preview vs. Admin Backend</h2>
                <p class="small text-muted mb-3">Fans browse live scores, 3D match centers, and verified standings here. Organizers, scorers, and admins work inside the isolated backend console.</p>
                <div class="d-grid gap-2">
                    <a href="/admin" class="btn hk-btn-broadcast-primary btn-sm">Open Admin Backend &rarr;</a>
                    <a href="/series" class="btn btn-outline-secondary btn-sm">Browse Public Series</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    // Tabs
    document.querySelectorAll('[data-tab-target]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var targetId = btn.getAttribute('data-tab-target');
        document.querySelectorAll('[data-tab-target]').forEach(function (b) { b.classList.toggle('is-active', b === btn); });
        document.querySelectorAll('[data-tab-panel]').forEach(function (p) { p.classList.toggle('d-none', p.id !== targetId); });
      });
    });

    // Live Scoreboard Simulator
    var runs = 154, wkts = 3, legalBalls = 99, target = 186, totalBalls = 120;
    var bat1R = 72, bat1B = 41, bowlR = 29, bowlW = 2, bowlBalls = 21, standR = 68, standB = 39;

    var el = function (id) { return document.getElementById(id); };
    function fmtOv(b) { return Math.floor(b / 6) + '.' + (b % 6); }

    function render() {
      var ov = fmtOv(legalBalls);
      var left = Math.max(0, totalBalls - legalBalls);
      var need = Math.max(0, target - runs);
      var crr = legalBalls > 0 ? (runs / legalBalls) * 6 : 0;
      var rrr = left > 0 ? (need / left) * 6 : 0;

      if (el('simScore')) el('simScore').textContent = runs + '/' + wkts;
      if (el('simOvers')) el('simOvers').textContent = '(' + ov + ')';
      if (el('tkScore')) el('tkScore').textContent = runs + '/' + wkts + ' (' + ov + ')';
      if (el('simCrr')) el('simCrr').textContent = crr.toFixed(2);
      if (el('simRrr')) el('simRrr').textContent = rrr.toFixed(2);
      if (el('bat1R')) el('bat1R').textContent = bat1R;
      if (el('bat1B')) el('bat1B').textContent = bat1B;
      if (el('bat1Sr')) el('bat1Sr').textContent = bat1B > 0 ? ((bat1R / bat1B) * 100).toFixed(1) : '0.0';
      if (el('bowlO')) el('bowlO').textContent = fmtOv(bowlBalls);
      if (el('bowlR')) el('bowlR').textContent = bowlR;
      if (el('bowlW')) el('bowlW').textContent = bowlW;
      if (el('bowlEco')) el('bowlEco').textContent = bowlBalls > 0 ? ((bowlR / bowlBalls) * 6).toFixed(2) : '0.00';
      if (el('simStand')) el('simStand').textContent = standR + ' (' + standB + 'b)';
      if (el('simProj')) el('simProj').textContent = Math.round(crr * 20);

      var note;
      if (runs >= target) note = 'RUNIJA XI won by ' + (10 - wkts) + ' wickets';
      else if (wkts >= 10 || left === 0) note = need > 0 ? 'ROYAL TITANS won by ' + (need - 1) + ' runs' : 'Match Tied';
      else note = 'Need ' + need + ' runs from ' + left + ' balls · ROYAL TITANS 185/6 (20.0)';
      if (el('simSummary')) el('simSummary').textContent = note;
      if (el('tkNote')) el('tkNote').textContent = runs >= target ? 'RNJ won by ' + (10 - wkts) + ' wkts' : 'RNJ need ' + need + ' in ' + left + 'b';

      // Win probability heuristic
      var wpA = 50;
      if (runs >= target) wpA = 100;
      else if (wkts >= 10 || left === 0) wpA = 0;
      else wpA = Math.max(4, Math.min(96, Math.round(58 + (crr - rrr) * 5.2 + (7 - wkts) * 3.5)));
      var wpB = 100 - wpA;
      if (el('wpALabel')) el('wpALabel').textContent = 'RNJ ' + wpA + '%';
      if (el('wpBLabel')) el('wpBLabel').textContent = 'RTN ' + wpB + '%';
      if (el('wpABar')) el('wpABar').style.width = wpA + '%';
      if (el('wpBBar')) el('wpBBar').style.width = wpB + '%';
    }

    var lines = {
      '0': 'Tight length on off stump, defended back cleanly to the bowler.',
      '1': 'Tucked into the gap at mid-wicket for a brisk single.',
      '2': 'Driven firmly through extra cover, good running brings two.',
      '4': 'Cracked through the covers! Races across the fast dew-slick outfield for FOUR!',
      '6': 'Dispatched over long-on! Massive clean strike right into the upper stands for SIX!',
      'W': 'OUT! Seam hits top of middle stump — Hawk-Eye confirms three reds!',
      'WD': 'Drifts down the leg side, umpire stretches arms for a wide.',
      'NB': 'Overstepped the popping crease! Free hit coming up next ball.'
    };

    document.querySelectorAll('[data-sim-shot]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var r = parseInt(btn.getAttribute('data-sim-runs') || '0', 10);
        var isLegal = btn.getAttribute('data-sim-legal') === '1';
        var isWkt = btn.getAttribute('data-sim-wkt') === '1';
        var isExtra = btn.getAttribute('data-sim-extra') === '1';
        var lbl = btn.getAttribute('data-sim-label') || '0';

        runs += r; bowlR += r;
        if (isLegal && legalBalls < totalBalls) {
          legalBalls++; bowlBalls++; standB++;
          if (!isWkt) { bat1B++; bat1R += r; standR += r; }
        }
        if (isWkt && wkts < 10) { wkts++; bowlW++; standR = 0; standB = 0; }
        render();

        var chipCls = 'hk-ball-chip';
        if (isWkt) chipCls += ' hk-ball-w';
        else if (lbl === '6') chipCls += ' hk-ball-six';
        else if (lbl === '4') chipCls += ' hk-ball-b';
        else if (isExtra) chipCls += ' hk-ball-e';

        var ballsEl = el('simBalls');
        if (ballsEl) {
          var chip = document.createElement('span');
          chip.className = chipCls;
          chip.textContent = lbl;
          ballsEl.appendChild(chip);
          while (ballsEl.children.length > 8) ballsEl.removeChild(ballsEl.firstChild);
        }

        var comm = el('simCommentary');
        if (comm) {
          var row = document.createElement('div');
          row.className = 'd-flex gap-3 py-2 border-bottom';
          var ovSp = document.createElement('span');
          ovSp.className = 'fw-bold text-muted';
          ovSp.style.minWidth = '34px';
          ovSp.textContent = fmtOv(legalBalls);
          var badge = document.createElement('span');
          badge.className = chipCls;
          badge.style.width = '26px'; badge.style.height = '26px'; badge.style.minWidth = '26px'; badge.style.fontSize = '0.68rem';
          badge.textContent = lbl;
          var txt = document.createElement('span');
          var strong = document.createElement('strong');
          strong.textContent = 'A. Khan to R. Sharma: ';
          txt.appendChild(strong);
          txt.appendChild(document.createTextNode(lines[lbl] || 'Delivery bowled.'));
          row.appendChild(ovSp); row.appendChild(badge); row.appendChild(txt);
          comm.insertBefore(row, comm.firstChild);
          while (comm.children.length > 8) comm.removeChild(comm.lastChild);
        }
      });
    });

    var resetBtn = el('simResetBtn');
    if (resetBtn) {
      resetBtn.addEventListener('click', function () {
        runs = 154; wkts = 3; legalBalls = 99; bat1R = 72; bat1B = 41; bowlR = 29; bowlW = 2; bowlBalls = 21; standR = 68; standB = 39;
        render();
      });
    }
  });
})();
</script>
