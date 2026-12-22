<?php
/**
 * 1-Click HD 1080x1080 WhatsApp & Instagram Match Poster Generator (Pure Canvas)
 */
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <span class="badge bg-warning-subtle text-warning-emphasis mb-1">VIRAL SHARE TOOL</span>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">1-Click WhatsApp &amp; Match Poster Generator</h1>
        <p class="small text-muted mb-0">Generate HD broadcast-style 1080&times;1080 match posters directly in your browser and share on WhatsApp status or groups.</p>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="hk-card p-4 d-flex flex-column gap-3" id="hkPosterControls">
            <div>
                <label class="form-label small fw-semibold" for="pType">Poster Template</label>
                <select id="pType" class="form-select form-select-sm">
                    <option value="LIVE SCORE">Live Score Update</option>
                    <option value="MATCH DAY">Match Day Fixture</option>
                    <option value="MATCH RESULT">Final Match Result</option>
                    <option value="PLAYER OF THE MATCH">Player of the Match</option>
                </select>
            </div>
            <div>
                <label class="form-label small fw-semibold" for="pSeries">Tournament / Series Name</label>
                <input type="text" id="pSeries" class="form-control form-control-sm" value="HK Premier Cup 2026">
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="pTeamA">Team A</label>
                    <input type="text" id="pTeamA" class="form-control form-control-sm" value="RUNIJA XI">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="pScoreA">Score A</label>
                    <input type="text" id="pScoreA" class="form-control form-control-sm" value="185/6 (20.0)">
                </div>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="pTeamB">Team B</label>
                    <input type="text" id="pTeamB" class="form-control form-control-sm" value="ROYAL TITANS">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="pScoreB">Score B</label>
                    <input type="text" id="pScoreB" class="form-control form-control-sm" value="160/4 (16.4)">
                </div>
            </div>
            <div>
                <label class="form-label small fw-semibold" for="pHeadline">Main Result / Highlight Line</label>
                <input type="text" id="pHeadline" class="form-control form-control-sm" value="Need 26 runs in 20 balls">
            </div>
            <div>
                <label class="form-label small fw-semibold" for="pVenue">Venue / Date</label>
                <input type="text" id="pVenue" class="form-control form-control-sm" value="Runija Municipal Ground &middot; Live Now">
            </div>
            <div class="d-grid gap-2 mt-1">
                <button type="button" id="pDownloadBtn" class="btn hk-btn-accent py-2">Download HD PNG (1080&times;1080)</button>
                <a id="pWhatsAppBtn" target="_blank" rel="noopener noreferrer" href="https://wa.me/" class="btn btn-success py-2">Share Text on WhatsApp &rarr;</a>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="hk-card p-3 text-center bg-dark">
            <canvas id="hkPosterCanvas" width="1080" height="1080" style="width:100%;max-width:520px;border-radius:10px;display:inline-block;"></canvas>
        </div>
    </div>
</div>

<script>
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var canvas = document.getElementById('hkPosterCanvas');
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    var bgImg = new Image();
    bgImg.src = '/assets/images/stadium-hero.jpg';
    bgImg.onload = draw;

    var ids = ['pType', 'pSeries', 'pTeamA', 'pScoreA', 'pTeamB', 'pScoreB', 'pHeadline', 'pVenue'];
    function val(id) { var e = document.getElementById(id); return e ? String(e.value || '') : ''; }

    function draw() {
      var W = 1080, H = 1080;
      ctx.fillStyle = '#040c18';
      ctx.fillRect(0, 0, W, H);
      if (bgImg.complete && bgImg.naturalWidth) {
        var scale = Math.max(W / bgImg.naturalWidth, H / bgImg.naturalHeight);
        var dw = bgImg.naturalWidth * scale, dh = bgImg.naturalHeight * scale;
        ctx.drawImage(bgImg, (W - dw) / 2, (H - dh) / 2, dw, dh);
      }
      var ov = ctx.createLinearGradient(0, 0, 0, H);
      ov.addColorStop(0, 'rgba(4,12,26,0.88)');
      ov.addColorStop(0.5, 'rgba(7,19,38,0.68)');
      ov.addColorStop(1, 'rgba(4,12,26,0.96)');
      ctx.fillStyle = ov;
      ctx.fillRect(0, 0, W, H);

      // Gold frame accent
      ctx.strokeStyle = 'rgba(249,115,22,0.85)';
      ctx.lineWidth = 10;
      ctx.strokeRect(36, 36, W - 72, H - 72);

      // Badge
      ctx.fillStyle = '#f97316';
      ctx.fillRect(340, 96, 400, 62);
      ctx.fillStyle = '#ffffff';
      ctx.font = '800 30px system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.fillText(val('pType').toUpperCase(), W / 2, 138);

      // Series title
      ctx.fillStyle = '#e2e8f0';
      ctx.font = '700 40px system-ui, sans-serif';
      ctx.fillText(val('pSeries'), W / 2, 240);

      // Team A panel
      ctx.fillStyle = 'rgba(255,255,255,0.10)';
      ctx.fillRect(100, 320, 880, 170);
      ctx.fillStyle = '#7dd3fc';
      ctx.font = '800 46px system-ui, sans-serif';
      ctx.fillText(val('pTeamA'), W / 2, 392);
      ctx.fillStyle = '#ffffff';
      ctx.font = '900 58px system-ui, sans-serif';
      ctx.fillText(val('pScoreA'), W / 2, 462);

      // VS badge
      ctx.fillStyle = '#f97316';
      ctx.font = '900 34px system-ui, sans-serif';
      ctx.fillText('VS', W / 2, 540);

      // Team B panel
      ctx.fillStyle = 'rgba(255,255,255,0.10)';
      ctx.fillRect(100, 575, 880, 170);
      ctx.fillStyle = '#fdba74';
      ctx.font = '800 46px system-ui, sans-serif';
      ctx.fillText(val('pTeamB'), W / 2, 646);
      ctx.fillStyle = '#ffffff';
      ctx.font = '900 58px system-ui, sans-serif';
      ctx.fillText(val('pScoreB'), W / 2, 718);

      // Highlight line
      ctx.fillStyle = '#fbbf24';
      ctx.font = '800 42px system-ui, sans-serif';
      ctx.fillText(val('pHeadline'), W / 2, 835);

      // Venue & branding
      ctx.fillStyle = '#cbd5e1';
      ctx.font = '600 28px system-ui, sans-serif';
      ctx.fillText(val('pVenue'), W / 2, 910);
      ctx.fillStyle = '#94a3b8';
      ctx.font = '700 24px system-ui, sans-serif';
      ctx.fillText('POWERED BY HK CRICKET LIVE · HK COMPUTERS – RUNIJA', W / 2, 995);

      var waBtn = document.getElementById('pWhatsAppBtn');
      if (waBtn) {
        var msg = val('pType') + ' | ' + val('pSeries') + '\n' +
                  val('pTeamA') + ': ' + val('pScoreA') + '\n' +
                  val('pTeamB') + ': ' + val('pScoreB') + '\n' +
                  val('pHeadline') + '\n' + val('pVenue');
        waBtn.href = 'https://wa.me/?text=' + encodeURIComponent(msg);
      }
    }

    ids.forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.addEventListener('input', draw);
    });

    var dl = document.getElementById('pDownloadBtn');
    if (dl) {
      dl.addEventListener('click', function () {
        var a = document.createElement('a');
        a.download = 'hk-cricket-poster.png';
        a.href = canvas.toDataURL('image/png');
        a.click();
      });
    }

    draw();
  });
})();
</script>
