<?php
/**
 * Phase 15 — Public Big-Screen Live Player Auction Projector View
 * Auto-polls `/api/v1/public/auction/{token}` every 2.5 seconds.
 * @var array<string, mixed> $bundle
 * @var string $token
 */
$a = $bundle['auction'];
$cp = $bundle['current_player'];
$ct = $bundle['current_team'];
$teams = $bundle['teams'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Plus+Jakarta+Sans:wght@500;700;800&display=swap" rel="stylesheet">
    <link href="/assets/css/theme-phase15.css?v=1" rel="stylesheet">
</head>
<body class="hk-tv-body">
    <div class="d-flex justify-content-between align-items-center border-bottom border-light border-opacity-25 pb-3">
        <div>
            <span class="badge bg-warning text-dark px-3 py-2 me-2 fw-bold">LIVE AUCTION</span>
            <span class="fs-4 fw-bold"><?= e((string) $a['title']) ?></span>
        </div>
        <span class="small text-white-50" id="aucSync">LIVE SYNC</span>
    </div>

    <div class="my-auto text-center py-4">
        <div id="aucLiveWrap">
            <?php if ($cp): ?>
                <div class="mb-3">
                    <img id="aucPhoto" src="<?= e((string) ($cp['photo_path'] ?? '')) ?>" alt="" class="rounded-circle border border-4 border-warning shadow-lg<?= empty($cp['photo_path']) ? ' d-none' : '' ?>" style="width:150px;height:150px;object-fit:cover;">
                    <div id="aucAvatarFallback" class="rounded-circle border border-4 border-warning d-inline-flex align-items-center justify-content-center fw-bold display-4 text-white<?= !empty($cp['photo_path']) ? ' d-none' : '' ?>" style="width:150px;height:150px;background:rgba(255,255,255,0.12);"><?= e(strtoupper(mb_substr((string) $cp['player_name'], 0, 2))) ?></div>
                </div>
                <div class="text-warning text-uppercase fw-bold mb-1" id="aucRole"><?= e((string) $cp['role_label']) ?></div>
                <div class="display-2 fw-bold mb-2" id="aucName"><?= e((string) $cp['player_name']) ?></div>
                <div class="text-white-75 mb-3" id="aucBase">Base Price: &#8377;<?= number_format((float) $cp['base_price'], 0) ?></div>
                <div class="hk-auction-price mb-2" id="aucPrice">&#8377;<?= number_format((float) $a['current_bid'], 0) ?></div>
                <div class="fs-3 fw-bold text-success" id="aucLeader"><?= $ct ? ('Leading: ' . e((string) $ct['team_name'])) : 'Waiting for Opening Bid...' ?></div>
            <?php else: ?>
                <div class="mb-3">
                    <img id="aucPhoto" src="" alt="" class="rounded-circle border border-4 border-warning shadow-lg d-none" style="width:150px;height:150px;object-fit:cover;">
                    <div id="aucAvatarFallback" class="rounded-circle border border-4 border-warning d-inline-flex align-items-center justify-content-center fw-bold display-4 text-white d-none" style="width:150px;height:150px;background:rgba(255,255,255,0.12);"></div>
                </div>
                <div class="display-4 fw-bold text-white-75" id="aucName">Next Player Coming Up...</div>
                <div class="text-warning fs-4 mt-2" id="aucRole"></div>
                <div class="text-white-50" id="aucBase"></div>
                <div class="hk-auction-price mt-2" id="aucPrice"></div>
                <div class="fs-3 fw-bold text-success" id="aucLeader"></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-3 border-top border-light border-opacity-25 pt-3" id="aucTeams">
        <?php foreach ($teams as $t): $rem = max(0, (float) $t['purse_total'] - (float) $t['purse_spent']); ?>
            <div class="col-6 col-md-3">
                <div class="p-3 rounded-3" style="background:rgba(255,255,255,0.08);border-left:4px solid <?= e((string) $t['color_hex']) ?>;">
                    <div class="fw-bold"><?= e((string) $t['team_name']) ?></div>
                    <div class="text-warning fw-bold fs-5">&#8377;<?= number_format($rem, 0) ?></div>
                    <div class="small text-white-50">Squad: <?= (int) $t['players_count'] ?> players</div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script>
    (function () {
      'use strict';
      var url = <?= json_encode('/api/v1/public/auction/' . $token) ?>;
      function poll() {
        fetch(url, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (json) {
          var d = (json && json.data) ? json.data : json;
          if (!d || !d.auction) return;
          var cp = d.current_player;
          var ct = d.current_team;
          var ph = document.getElementById('aucPhoto');
          var fb = document.getElementById('aucAvatarFallback');
          if (cp) {
            if (cp.photo_path) {
              ph.src = cp.photo_path; ph.classList.remove('d-none'); fb.classList.add('d-none');
            } else {
              ph.classList.add('d-none'); fb.textContent = String(cp.player_name || 'PL').slice(0, 2).toUpperCase(); fb.classList.remove('d-none');
            }
            document.getElementById('aucRole').textContent = cp.role_label || '';
            document.getElementById('aucName').textContent = cp.player_name || '';
            document.getElementById('aucBase').textContent = 'Base Price: ₹' + Number(cp.base_price || 0).toLocaleString();
            document.getElementById('aucPrice').textContent = '₹' + Number(d.auction.current_bid || 0).toLocaleString();
            document.getElementById('aucLeader').textContent = ct ? ('Leading: ' + ct.team_name) : 'Waiting for Opening Bid...';
          } else {
            ph.classList.add('d-none'); fb.classList.add('d-none');
            document.getElementById('aucRole').textContent = '';
            document.getElementById('aucName').textContent = 'Next Player Coming Up...';
            document.getElementById('aucBase').textContent = '';
            document.getElementById('aucPrice').textContent = '';
            document.getElementById('aucLeader').textContent = '';
          }
          var tw = document.getElementById('aucTeams');
          while (tw.firstChild) tw.removeChild(tw.firstChild);
          (d.teams || []).forEach(function (t) {
            var rem = Math.max(0, Number(t.purse_total) - Number(t.purse_spent));
            var col = document.createElement('div');
            col.className = 'col-6 col-md-3';
            var box = document.createElement('div');
            box.className = 'p-3 rounded-3';
            box.style.cssText = 'background:rgba(255,255,255,0.08);border-left:4px solid ' + (t.color_hex || '#10b981');
            var nm = document.createElement('div'); nm.className = 'fw-bold'; nm.textContent = t.team_name;
            var pr = document.createElement('div'); pr.className = 'text-warning fw-bold fs-5'; pr.textContent = '₹' + rem.toLocaleString();
            var sq = document.createElement('div'); sq.className = 'small text-white-50'; sq.textContent = 'Squad: ' + t.players_count + ' players';
            box.appendChild(nm); box.appendChild(pr); box.appendChild(sq);
            col.appendChild(box); tw.appendChild(col);
          });
          document.getElementById('aucSync').textContent = 'SYNCED ' + new Date().toLocaleTimeString();
        }).catch(function () {});
      }
      setInterval(poll, 2500);
    })();
    </script>
</body>
</html>
