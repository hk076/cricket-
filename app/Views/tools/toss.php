<?php
/**
 * Phase 15 — 3D Digital Coin Toss
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-bold hk-brand-accent">Interactive Ground Tool</div>
        <h1 class="h4 fw-bold mb-0" style="color: var(--hk-primary);">3D Digital Coin Toss</h1>
    </div>
    <a href="/quick-match" class="btn hk-btn-accent btn-sm px-3">Start Quick Match &rarr;</a>
</div>

<div class="row g-4 justify-content-center">
    <div class="col-12 col-lg-7">
        <section class="hk-card p-4 p-md-5 text-center">
            <div class="row g-2 mb-4">
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="tossA">Team A (Heads)</label>
                    <input id="tossA" type="text" class="form-control text-center fw-bold" value="Runija XI">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="tossB">Team B (Tails)</label>
                    <input id="tossB" type="text" class="form-control text-center fw-bold" value="Ujjain Warriors">
                </div>
            </div>

            <div class="hk-coin-stage my-4">
                <div class="hk-coin-3d" id="hkCoin">
                    <div class="hk-coin-face hk-coin-heads">
                        <div class="small fw-bold opacity-75">HK CRICKET</div>
                        <div class="display-4 fw-bold mb-0">H</div>
                        <div class="small fw-bold">HEADS</div>
                    </div>
                    <div class="hk-coin-face hk-coin-tails">
                        <div class="small fw-bold opacity-75">HK CRICKET</div>
                        <div class="display-4 fw-bold mb-0">T</div>
                        <div class="small fw-bold">TAILS</div>
                    </div>
                </div>
            </div>

            <button type="button" class="btn hk-btn-accent btn-lg px-5 rounded-pill mb-3" id="tossFlipBtn">Flip Coin Now</button>

            <div id="tossResultBox" class="p-3 rounded-3 border bg-light mt-2">
                <div class="fw-bold fs-5" id="tossResultTitle">Ready to toss!</div>
                <div class="small text-muted" id="tossResultSub">Tap "Flip Coin Now" for a fair cryptographic random toss.</div>
                <div id="tossDecisionWrap" class="mt-3 d-none">
                    <div class="small fw-semibold mb-2">Winner elects to:</div>
                    <div class="d-flex justify-content-center gap-2">
                        <button type="button" class="btn btn-primary btn-sm px-4" data-toss-dec="Bat First">BAT FIRST</button>
                        <button type="button" class="btn btn-success btn-sm px-4" data-toss-dec="Bowl First">BOWL FIRST</button>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>

<script>
(function () {
  'use strict';
  var deg = 0;
  var lastWinner = '';
  var lastFace = '';

  function fairBit() {
    if (window.crypto && window.crypto.getRandomValues) {
      var arr = new Uint32Array(1);
      window.crypto.getRandomValues(arr);
      return arr[0] % 2;
    }
    return Math.random() < 0.5 ? 0 : 1;
  }

  document.getElementById('tossFlipBtn').addEventListener('click', function () {
    var btn = this;
    btn.disabled = true;
    var isTails = fairBit() === 1;
    var base = Math.ceil(deg / 360) * 360;
    deg = base + 1800 + (isTails ? 180 : 0);
    document.getElementById('hkCoin').style.transform = 'rotateY(' + deg + 'deg)';
    if (window.HKPhase15) window.HKPhase15.playSound('toss');

    document.getElementById('tossResultTitle').textContent = 'Flipping...';
    document.getElementById('tossResultSub').textContent = 'Fair random coin in the air!';
    document.getElementById('tossDecisionWrap').classList.add('d-none');

    setTimeout(function () {
      var teamA = (document.getElementById('tossA').value || 'Team A').trim();
      var teamB = (document.getElementById('tossB').value || 'Team B').trim();
      lastFace = isTails ? 'TAILS' : 'HEADS';
      lastWinner = isTails ? teamB : teamA;
      document.getElementById('tossResultTitle').textContent = lastFace + '! ' + lastWinner + ' won the toss';
      document.getElementById('tossResultSub').textContent = 'Select Bat First or Bowl First below.';
      document.getElementById('tossDecisionWrap').classList.remove('d-none');
      btn.disabled = false;
    }, 2250);
  });

  document.querySelectorAll('[data-toss-dec]').forEach(function (b) {
    b.addEventListener('click', function () {
      var dec = b.getAttribute('data-toss-dec');
      document.getElementById('tossResultSub').textContent = lastWinner + ' won the toss (' + lastFace + ') and elected to ' + dec + '.';
    });
  });
})();
</script>
