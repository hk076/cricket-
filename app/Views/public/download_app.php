<?php
/**
 * Dedicated Mobile App Download & One-Tap Install Guide (`/download-app`)
 * Works cleanly for Android (Chrome/Edge PWA), iPhone/iPad (Safari), and Desktop.
 *
 * @var string $appUrl
 * @var string $qrSvg
 * @var string $developer
 */
?>
<!-- App Download Hero -->
<section class="hk-app-promo p-4 p-md-5 mb-4">
    <div class="row align-items-center g-4">
        <div class="col-12 col-lg-7">
            <div class="d-flex align-items-center gap-3 mb-3">
                <div class="hk-app-icon-tile">
                    <img src="/assets/icons/icon-192.png" alt="HK Cricket App Icon">
                </div>
                <div>
                    <div class="badge bg-success-subtle text-success mb-1">FREE &middot; INSTANT INSTALL &middot; &lt; 2 MB</div>
                    <h1 class="h2 fw-bold text-white mb-0">Download HK Cricket Mobile App</h1>
                </div>
            </div>
            <p class="text-white-75 mb-4" style="max-width:540px;">
                Install <strong>HK Cricket Live</strong> directly on your Android phone, iPhone, or PC — no Play Store bloat, works offline for live ground scoring, delivers instant match scores, and launches full-screen like a native app!
            </p>

            <div class="d-flex flex-wrap gap-2 mb-3">
                <button type="button" class="btn btn-lg hk-getapp-btn px-4 py-2" data-pwa-install-now>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span>Install App Now (1-Tap)</span>
                </button>
                <?php
                $safeApk = (!empty($appSettings['apk_enabled']) && !empty($appSettings['apk_url']))
                    ? \App\Services\Phase15Helper::validateSafeAppUrl((string) $appSettings['apk_url'])
                    : null;
                $safePlay = (!empty($appSettings['apk_enabled']) && !empty($appSettings['play_store_url']))
                    ? \App\Services\Phase15Helper::validateSafeAppUrl((string) $appSettings['play_store_url'])
                    : null;
                ?>
                <?php if ($safeApk !== null): ?>
                    <a href="<?= e($safeApk) ?>" class="btn btn-warning px-4 py-2 rounded-pill fw-bold d-inline-flex align-items-center" download>
                        Download Android APK (<?= e((string) ($appSettings['version_label'] ?? 'v1.0')) ?>)
                    </a>
                <?php endif; ?>
                <?php if ($safePlay !== null): ?>
                    <a href="<?= e($safePlay) ?>" target="_blank" rel="noopener" class="btn btn-light px-4 py-2 rounded-pill fw-bold d-inline-flex align-items-center">
                        Google Play Store &#8599;
                    </a>
                <?php endif; ?>
                <a href="#install-steps" class="btn btn-outline-light px-4 py-2 d-inline-flex align-items-center rounded-pill">
                    How to Install &darr;
                </a>
            </div>
            <div id="hkInstallStatus" class="small text-white-75">
                Tip: Android Chrome/Edge par upar wala button turant install dialog kholta hai. iPhone Safari ke liye neeche 3-step guide dekhein.
            </div>
        </div>

        <div class="col-12 col-lg-5 text-center">
            <div class="hk-phone-frame">
                <div class="hk-phone-screen">
                    <div class="hk-phone-notch"></div>
                    <div class="p-3 text-start text-white">
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="fw-bold small" style="letter-spacing:0.04em;">HK CRICKET</span>
                            <span class="badge bg-danger" style="font-size:0.62rem;">LIVE</span>
                        </div>
                        <div class="rounded-3 overflow-hidden mb-2 position-relative" style="height:122px;background:url('/assets/images/stadium-hero.jpg') center/cover no-repeat;">
                            <div style="position:absolute;inset:0;background:linear-gradient(180deg,transparent,rgba(7,15,29,.92));"></div>
                            <div style="position:absolute;bottom:8px;left:10px;right:10px;">
                                <div style="font-size:0.62rem;color:#fb923c;font-weight:700;">HAWK-EYE 3D</div>
                                <div class="fw-bold hk-score-num" style="font-size:1.55rem;line-height:1;">160/3 <span style="font-size:0.85rem;color:#cbd5e1;">(16.4)</span></div>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between small mb-2" style="color:#94a3b8;font-size:0.72rem;">
                            <span>RNJ vs RTN</span>
                            <span style="color:#10b981;font-weight:700;">RNJ 81%</span>
                        </div>
                        <div class="d-flex gap-1 mb-2">
                            <span class="hk-ball-chip" style="width:24px;height:24px;min-width:24px;font-size:0.65rem;">1</span>
                            <span class="hk-ball-chip hk-ball-b" style="width:24px;height:24px;min-width:24px;font-size:0.65rem;">4</span>
                            <span class="hk-ball-chip hk-ball-six" style="width:24px;height:24px;min-width:24px;font-size:0.65rem;">6</span>
                            <span class="hk-ball-chip" style="width:24px;height:24px;min-width:24px;font-size:0.65rem;">2</span>
                            <span class="hk-ball-chip hk-ball-w" style="width:24px;height:24px;min-width:24px;font-size:0.65rem;">W</span>
                        </div>
                        <div class="d-grid">
                            <span class="btn btn-sm py-1" style="background:#10b981;color:#fff;font-size:0.72rem;font-weight:700;border-radius:8px;">Open Full-Screen App</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 3-Platform Easy Install Guide + QR Code -->
<section id="install-steps" class="row g-4 mb-4">
    <div class="col-12 col-md-4">
        <div class="hk-card p-4 h-100">
            <div class="badge bg-success-subtle text-success mb-2">ANDROID &middot; CHROME / EDGE</div>
            <h2 class="h5 fw-bold mb-3">Android Phone Me Install Karein</h2>
            <div class="d-flex flex-column gap-3 small">
                <div class="d-flex gap-3"><span class="hk-install-step-num">1</span><div>Is website ko <strong>Google Chrome</strong> me open karein aur upar <strong>Install App Now</strong> dabayein.</div></div>
                <div class="d-flex gap-3"><span class="hk-install-step-num">2</span><div>Agar popup na aaye to top-right <strong>(&#8942;) Menu</strong> par tap karein.</div></div>
                <div class="d-flex gap-3"><span class="hk-install-step-num">3</span><div><strong>"Install app"</strong> ya <strong>"Add to Home screen"</strong> chunein &rarr; <strong>Install</strong>! Home screen par icon aa jayega.</div></div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="hk-card p-4 h-100">
            <div class="badge bg-primary-subtle text-primary mb-2">IPHONE / IPAD &middot; SAFARI</div>
            <h2 class="h5 fw-bold mb-3">iPhone Me Install Karein</h2>
            <div class="d-flex flex-column gap-3 small">
                <div class="d-flex gap-3"><span class="hk-install-step-num">1</span><div>Website ko <strong>Safari browser</strong> me open karein.</div></div>
                <div class="d-flex gap-3"><span class="hk-install-step-num">2</span><div>Neeche <strong>Share icon (&#8593;)</strong> par tap karein.</div></div>
                <div class="d-flex gap-3"><span class="hk-install-step-num">3</span><div>Scroll kar ke <strong>"Add to Home Screen"</strong> &rarr; top-right <strong>Add</strong> dabayein!</div></div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="hk-card p-4 h-100 text-center d-flex flex-column align-items-center justify-content-center">
            <div class="badge bg-warning-subtle text-warning-emphasis mb-2">SCAN ON MOBILE</div>
            <h2 class="h5 fw-bold mb-2">Phone Camera Se Scan Karein</h2>
            <div class="p-2 bg-white border rounded-3 mb-2">
                <?= $qrSvg ?>
            </div>
            <div class="small text-muted hk-mono text-break"><?= e($appUrl) ?></div>
            <div class="small text-muted mt-2">PC / Laptop me Chrome address bar ke <strong>Install (&#8853;)</strong> icon se desktop app install karein.</div>
        </div>
    </div>
</section>

<!-- App Highlights -->
<section class="row g-3">
    <div class="col-6 col-md-3"><div class="hk-card p-3 h-100"><div class="fw-bold small mb-1">&#9889; Ultra Fast</div><div class="text-muted small">2 MB se bhi chhota, instant open &amp; zero lag.</div></div></div>
    <div class="col-6 col-md-3"><div class="hk-card p-3 h-100"><div class="fw-bold small mb-1">&#128246; Offline Scoring</div><div class="text-muted small">Ground me network na ho tab bhi ball record hoti hai.</div></div></div>
    <div class="col-6 col-md-3"><div class="hk-card p-3 h-100"><div class="fw-bold small mb-1">&#127916; 3D Hawk-Eye</div><div class="text-muted small">Live ball trajectories, pitch map &amp; wagon wheel.</div></div></div>
    <div class="col-6 col-md-3"><div class="hk-card p-3 h-100"><div class="fw-bold small mb-1">&#128260; Auto Updates</div><div class="text-muted small">Hamesha latest features — dubara download nahi.</div></div></div>
</section>

<script>
(function () {
  'use strict';
  var savedPrompt = null;
  var statusEl = document.getElementById('hkInstallStatus');

  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    savedPrompt = e;
    if (statusEl) statusEl.textContent = 'Ready! Click "Install App Now (1-Tap)" to add HK Cricket to your Home Screen.';
  });

  document.querySelectorAll('[data-pwa-install-now]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (savedPrompt) {
        savedPrompt.prompt();
        savedPrompt.userChoice.then(function () {
          savedPrompt = null;
          if (statusEl) statusEl.textContent = 'Install dialog completed! Check your Home Screen for HK Cricket.';
        });
        return;
      }
      var steps = document.getElementById('install-steps');
      if (steps) steps.scrollIntoView({ behavior: 'smooth', block: 'center' });
      if (statusEl) {
        statusEl.textContent = 'Browser native prompt is not active here — follow the 3 quick steps below for Android Chrome or iPhone Safari!';
      }
    });
  });
})();
</script>
