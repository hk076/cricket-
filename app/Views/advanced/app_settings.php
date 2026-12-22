<?php
/**
 * Admin — Mobile App & Direct Android APK Download Settings
 * @var array<string, mixed> $settings
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="mb-4">
    <div class="small text-uppercase fw-bold hk-brand-accent">App Distribution</div>
    <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Mobile App &amp; Direct APK Settings</h1>
    <p class="small text-muted mb-0">PWA instant install hamesha active hai. Jab aap apna Android <code>.apk</code> ya Play Store link upload karein, yahan se <code>/download-app</code> page par direct button enable kar dein.</p>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <form method="post" action="/app-settings" class="hk-card p-4 d-flex flex-column gap-3">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" role="switch" id="apkEnabled" name="apk_enabled" value="1" <?= !empty($settings['apk_enabled']) ? 'checked' : '' ?>>
                <label class="form-check-label fw-bold" for="apkEnabled">Show Direct APK / Play Store Button on <code>/download-app</code></label>
            </div>

            <div>
                <label class="form-label small fw-semibold" for="apkUrl">Direct Android APK URL (HTTPS or <code>/downloads/hk-cricket.apk</code>)</label>
                <input id="apkUrl" type="text" name="apk_url" class="form-control form-control-sm" value="<?= e((string) ($settings['apk_url'] ?? '')) ?>" placeholder="https://yourdomain.com/downloads/hk-cricket.apk">
            </div>

            <div>
                <label class="form-label small fw-semibold" for="playUrl">Google Play Store URL (Optional, HTTPS)</label>
                <input id="playUrl" type="text" name="play_store_url" class="form-control form-control-sm" value="<?= e((string) ($settings['play_store_url'] ?? '')) ?>" placeholder="https://play.google.com/store/apps/details?id=...">
            </div>

            <div class="row g-2">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold" for="verLbl">Version Label</label>
                    <input id="verLbl" type="text" name="version_label" class="form-control form-control-sm" value="<?= e((string) ($settings['version_label'] ?? 'v1.0')) ?>">
                </div>
                <div class="col-12 col-md-8">
                    <label class="form-label small fw-semibold" for="relNotes">Release Notes</label>
                    <input id="relNotes" type="text" name="release_notes" class="form-control form-control-sm" value="<?= e((string) ($settings['release_notes'] ?? '')) ?>" placeholder="e.g. Fast live scores + 3D Hawk-Eye + offline scoring">
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn hk-btn-accent px-4">Save App Settings</button>
                <a href="/download-app" target="_blank" rel="noopener" class="btn btn-outline-secondary">Preview /download-app &#8599;</a>
            </div>
        </form>
    </div>

    <div class="col-12 col-lg-5">
        <section class="hk-card p-4">
            <h2 class="h6 fw-bold mb-2">Free APK Banane Ka Quick Guide (TWA / Bubblewrap)</h2>
            <ol class="small text-muted ps-3 mb-0">
                <li class="mb-2">Site ko HTTPS domain (Hostinger/Cloudflare) par live karein.</li>
                <li class="mb-2"><code>pwabuilder.com</code> par apna domain paste karein → <strong>Android Package (.apk / .aab)</strong> 2 minute me generate karein.</li>
                <li class="mb-2">Generated <code>.apk</code> ko <code>public/downloads/</code> me upload karein ya Google Drive/CDN HTTPS link yahan paste karein.</li>
                <li>Switch ON karke Save dabayein — users ko turant <strong>Download Android APK</strong> button dikhne lagega!</li>
            </ol>
        </section>
    </div>
</div>
