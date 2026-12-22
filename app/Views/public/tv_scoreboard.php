<?php
/**
 * Phase 15 — Full-Screen TV / LED Projector Stadium Scoreboard
 * Zero buttons/menus, auto-polls `/api/v1/public/match/{uuid}?compact=1`.
 * @var array<string, mixed> $payload
 * @var array<int, array<string, mixed>> $sponsors
 */
$m = $payload['match'];
$live = $payload['live'];
$uuid = (string) $m['uuid'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Plus+Jakarta+Sans:wght@500;700;800&display=swap" rel="stylesheet">
    <link href="/assets/css/theme-3d.css?v=3" rel="stylesheet">
    <link href="/assets/css/theme-phase15.css?v=1" rel="stylesheet">
</head>
<body class="hk-tv-body">
    <div id="hkProAnalytics" data-match-uuid="<?= e($uuid) ?>" class="d-none"></div>
    <div id="tvAlertBanner" class="d-none text-center text-white fw-bold fs-4 py-2 px-4 rounded-pill mb-3 shadow"></div>
    <div class="d-flex justify-content-between align-items-center border-bottom border-light border-opacity-25 pb-3">
        <div>
            <span class="badge bg-danger px-3 py-2 me-2" id="tvStatus"><?= e(strtoupper((string) $m['status_label'])) ?></span>
            <span class="fs-5 fw-bold text-white-75"><?= e((string) $m['tournament_name']) ?><?php if (!empty($m['venue_name'])): ?> &middot; <?= e((string) $m['venue_name']) ?><?php endif; ?></span>
        </div>
        <div class="fs-6 text-white-75" id="tvClock">AUTO LIVE</div>
    </div>

    <div class="my-auto py-4">
        <div class="row align-items-center g-4">
            <div class="col-12 col-lg-7">
                <div class="hk-tv-team text-white mb-2" id="tvBatting"><?= e((string) ($live['batting_team'] ?: $m['team_a_name'])) ?></div>
                <div class="d-flex align-items-baseline gap-4 flex-wrap">
                    <div class="hk-tv-score" id="tvScore"><?= e((string) $live['score_text']) ?></div>
                    <div class="display-5 fw-bold text-white-75" id="tvOvers">(<?= e((string) $live['overs_text']) ?> ov)</div>
                </div>
                <div class="fs-3 fw-bold text-warning mt-3" id="tvEq">
                    <?= e((string) ($m['result_summary'] ?: ($live['target_runs'] !== null ? ('Target ' . $live['target_runs'] . ' · Need ' . $live['runs_needed'] . ' in ' . $live['balls_remaining'] . ' balls') : ($m['team_a_short'] . ' vs ' . $m['team_b_short'])))) ?>
                </div>
            </div>
            <div class="col-12 col-lg-5">
                <div class="row g-3 text-center">
                    <div class="col-6">
                        <div class="p-4 rounded-4" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.16);">
                            <div class="text-white-75 fw-bold">CRR</div>
                            <div class="display-4 fw-bold" id="tvCrr"><?= number_format((float) $live['run_rate'], 2) ?></div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="p-4 rounded-4" style="background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.16);">
                            <div class="text-white-75 fw-bold">RRR</div>
                            <div class="display-4 fw-bold text-warning" id="tvRrr"><?= $live['required_rr'] !== null ? number_format((float) $live['required_rr'], 2) : '—' ?></div>
                        </div>
                    </div>
                </div>
                <div class="mt-4">
                    <div class="small text-white-75 text-uppercase fw-bold mb-2">Last 6 Balls</div>
                    <div class="d-flex gap-2 flex-wrap" id="tvBalls">
                        <?php foreach (($live['last_six'] ?? []) as $ball): ?>
                            <span class="hk-ball-chip <?= !empty($ball['is_wicket']) ? 'hk-ball-w' : (!empty($ball['is_boundary']) ? 'hk-ball-b' : '') ?>" style="width:52px;height:52px;font-size:1.35rem;"><?= e((string) $ball['label']) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="border-top border-light border-opacity-25 pt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex gap-3 flex-wrap align-items-center">
            <span class="small text-white-75 text-uppercase fw-bold">Sponsors:</span>
            <?php if ($sponsors === []): ?>
                <span class="fw-bold text-warning">HK CRICKET LIVE BROADCAST</span>
            <?php else: foreach ($sponsors as $sp): ?>
                <span class="badge px-3 py-2 fs-6 d-inline-flex align-items-center gap-2" style="background:<?= e((string) $sp['logo_color']) ?>;">
                    <?php if (!empty($sp['logo_path'])): ?><img src="<?= e((string) $sp['logo_path']) ?>" alt="" style="height:22px;border-radius:4px;background:#fff;padding:1px;"><?php endif; ?>
                    <?= e((string) $sp['name']) ?>
                </span>
            <?php endforeach; endif; ?>
        </div>
        <div class="small text-white-50">HK COMPUTERS &middot; PRESS F11 FOR FULL SCREEN</div>
    </div>

    <script>
    (function () {
      'use strict';
      var url = <?= json_encode('/api/v1/public/match/' . $uuid . '?compact=1') ?>;
      function poll() {
        fetch(url, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) {
          var live = (j.data && j.data.live) ? j.data.live : j.live;
          if (!live) return;
          document.getElementById('tvScore').textContent = live.score_text || '0/0';
          document.getElementById('tvOvers').textContent = '(' + (live.overs_text || '0.0') + ' ov)';
          document.getElementById('tvCrr').textContent = Number(live.run_rate || 0).toFixed(2);
          document.getElementById('tvRrr').textContent = live.required_rr !== null && live.required_rr !== undefined ? Number(live.required_rr).toFixed(2) : '—';
          if (live.batting_team) document.getElementById('tvBatting').textContent = live.batting_team;
          if (live.target_runs !== null && live.target_runs !== undefined) {
            document.getElementById('tvEq').textContent = 'Target ' + live.target_runs + ' · Need ' + live.runs_needed + ' in ' + live.balls_remaining + ' balls';
          }
          var bw = document.getElementById('tvBalls');
          while (bw.firstChild) bw.removeChild(bw.firstChild);
          (live.last_six || []).forEach(function (b) {
            var sp = document.createElement('span');
            sp.className = 'hk-ball-chip' + (b.is_wicket ? ' hk-ball-w' : (b.is_boundary ? ' hk-ball-b' : ''));
            sp.style.cssText = 'width:52px;height:52px;font-size:1.35rem;';
            sp.textContent = b.label;
            bw.appendChild(sp);
          });
          document.getElementById('tvClock').textContent = 'SYNCED ' + new Date().toLocaleTimeString();
        }).catch(function () {});
      }
      setInterval(poll, 5000);
    })();
    </script>
    <script src="/assets/js/phase16-pro.js?v=1" defer></script>
</body>
</html>
