<?php
/**
 * Standalone Admin & Organizer Backend Sign-In Portal
 * Completely separated from the public fan navigation bar.
 *
 * @var string $title
 * @var string $developer
 * @var string $tagline
 * @var array<int, array<string, string>> $flash
 * @var string $csrfToken
 */
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" type="image/svg+xml" href="/assets/icons/icon.svg">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/icons/icon-192.png">
    <title><?= e($title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="/assets/css/theme.css" rel="stylesheet">
    <link href="/assets/css/theme-3d.css?v=3" rel="stylesheet">
    <link href="/assets/css/theme-pro.css?v=5" rel="stylesheet">
</head>
<body class="hk-admin-auth-body">
    <div class="hk-admin-split">
        <!-- Left Photorealistic Broadcast Stadium Panel -->
        <aside class="hk-admin-visual" aria-hidden="true">
            <div class="hk-admin-visual-overlay">
                <div class="hk-admin-brand">
                    <span class="hk-ball-3d-emblem"></span>
                    <span>HK Cricket <span style="color:#f59e0b;">Admin</span></span>
                </div>
                <div class="mt-auto">
                    <span class="hk-portal-pill mb-3 d-inline-block">RESTRICTED MANAGEMENT CONSOLE</span>
                    <h2 class="fw-bold text-white mb-2" style="font-size:clamp(1.6rem,2.6vw,2.2rem);line-height:1.18;">
                        Tournament Control,<br>Live Scoring &amp; Broadcast Ops
                    </h2>
                    <p class="small text-white-75 mb-4" style="max-width:440px;">
                        This portal is strictly separated from the public fan site. Manage tournaments, teams, fixtures, official scorers, YouTube streams, OBS overlays, and audit logs inside isolated tenant workspaces.
                    </p>
                    <div class="hk-admin-feature-grid small text-white-75">
                        <div>&#10003; Multi-Tenant RBAC (9 Roles)</div>
                        <div>&#10003; Ball-by-Ball Live Scoring Engine</div>
                        <div>&#10003; 3D OBS Broadcast Token Hub</div>
                        <div>&#10003; Verified CSV &amp; Audit Exports</div>
                    </div>
                </div>
            </div>
        </aside>

        <!-- Right Sign-In Console -->
        <main class="hk-admin-form-pane">
            <div class="w-100" style="max-width:410px;">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <span class="hk-admin-tag">ADMIN BACKEND</span>
                    <a href="/3d-stadium" class="small text-decoration-none fw-semibold" style="color:#94a3b8;">&larr; Public Preview</a>
                </div>

                <h1 class="h3 fw-bold text-white mb-1">Organizer Sign In</h1>
                <p class="small mb-4" style="color:#94a3b8;">Authenticate with your verified staff, scorer, or administrator account.</p>

                <?php if (!empty($flash)): ?>
                    <?php foreach ($flash as $msg): ?>
                        <?php $tone = ($msg['type'] ?? 'info') === 'error' ? 'danger' : (($msg['type'] ?? 'info') === 'success' ? 'success' : 'info'); ?>
                        <div class="alert alert-<?= e($tone) ?> small py-2 px-3 mb-3"><?= e((string) ($msg['message'] ?? '')) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <form method="post" action="/login" class="d-flex flex-column gap-3" novalidate>
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <div>
                        <label for="adminEmail" class="form-label small fw-semibold text-white-75">Official Email</label>
                        <input type="email" id="adminEmail" name="email" class="form-control hk-admin-input"
                               placeholder="admin@organization.com" required maxlength="191" autocomplete="email" autofocus>
                    </div>
                    <div>
                        <div class="d-flex justify-content-between align-items-center">
                            <label for="adminPassword" class="form-label small fw-semibold text-white-75 mb-1">Password</label>
                            <a href="/forgot-password" class="small text-decoration-none" style="color:#f59e0b;">Reset password?</a>
                        </div>
                        <input type="password" id="adminPassword" name="password" class="form-control hk-admin-input"
                               placeholder="Enter password" required maxlength="128" autocomplete="current-password">
                    </div>
                    <button type="submit" class="btn hk-btn-broadcast-primary w-100 py-2 mt-2">Enter Admin Console &rarr;</button>
                </form>

                <div class="hk-admin-divider my-4"><span>OR</span></div>

                <div class="d-grid gap-2">
                    <a href="/register" class="btn btn-outline-light btn-sm py-2">Register New Organizer Account</a>
                    <a href="/" class="btn btn-sm py-2" style="color:#94a3b8;border:1px solid rgba(148,163,184,.25);">Open Public Cricket Website</a>
                </div>

                <div class="text-center mt-4" style="font-size:0.72rem;color:#64748b;">
                    <?= e($developer) ?> &middot; <?= e($tagline) ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
