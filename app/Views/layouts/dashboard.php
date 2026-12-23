<?php
/**
 * Organizer Dashboard Layout Shell (Desktop Sidebar + Mobile Bootstrap 5 Offcanvas)
 * @var string $title
 * @var string $content
 * @var array<int, array{key: string, label: string, href: string, icon: string}> $sidebarMenu
 * @var string $activeNav
 */
$pageTitle = $title ?? 'Organizer Dashboard — HK Cricket SaaS';
$csrfToken = \App\Core\Session::csrfToken();
$activeOrgName = (string) (\App\Core\TenantContext::organizationName() ?? \App\Core\Session::get('auth_org_name', 'Organization'));
$activeRoleSlug = (string) (\App\Core\TenantContext::roleSlug() ?? '');
$roleLabel = $activeRoleSlug !== '' ? ucwords(str_replace('_', ' ', $activeRoleSlug)) : 'Member';
$orgLogo = isset($overview['organization']['logo_path']) && is_string($overview['organization']['logo_path'])
    ? $overview['organization']['logo_path']
    : null;
$partialsDir = APP_PATH . '/Views/partials';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <meta name="theme-color" content="#0B1F4D">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="HK Cricket">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/assets/icons/icon.svg">
    <link rel="icon" type="image/png" sizes="192x192" href="/assets/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/apple-touch-icon.png">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="/assets/css/theme.css" rel="stylesheet">
    <link href="/assets/css/theme-3d.css?v=4" rel="stylesheet">
    <link href="/assets/css/theme-pro.css?v=5" rel="stylesheet">
    <link href="/assets/css/theme-phase15.css?v=2" rel="stylesheet">
    <link href="/assets/css/hk-mobile.css?v=1" rel="stylesheet">
</head>
<body class="hk-dashboard-body">
    <div class="hk-app-shell">
        <!-- Desktop Fixed Sidebar -->
        <aside class="hk-sidebar d-none d-lg-flex">
            <?php require $partialsDir . '/sidebar.php'; ?>
        </aside>

        <!-- Mobile Offcanvas Sidebar -->
        <div class="offcanvas offcanvas-start hk-sidebar-offcanvas d-lg-none" tabindex="-1" id="hkMobileSidebar" aria-labelledby="hkMobileSidebarLabel">
            <div class="offcanvas-header border-bottom border-light border-opacity-10 py-2">
                <h2 class="offcanvas-title h6 mb-0 text-white" id="hkMobileSidebarLabel">Navigation</h2>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
            </div>
            <div class="offcanvas-body p-0 d-flex flex-column">
                <?php require $partialsDir . '/sidebar.php'; ?>
            </div>
        </div>

        <!-- Main Column -->
        <div class="hk-main-column">
            <header class="hk-topbar d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#hkMobileSidebar" aria-controls="hkMobileSidebar" aria-label="Toggle navigation menu">
                        &#9776;
                    </button>
                    <?php if ($orgLogo): ?>
                        <img src="<?= e($orgLogo) ?>" alt="<?= e($activeOrgName) ?> logo" class="hk-topbar-org-logo">
                    <?php endif; ?>
                    <div class="text-truncate">
                        <div class="d-flex align-items-center gap-2">
                            <span class="hk-admin-tag">ADMIN BACKEND</span>
                            <span class="fw-bold text-truncate" style="color: var(--hk-primary);"><?= e($activeOrgName) ?></span>
                        </div>
                        <div class="small text-muted"><?= e($roleLabel) ?></div>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-2" data-theme-toggle title="Switch Light / Dark / Sunlight Mode">&#9728;</button>
                    <a href="/" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm d-none d-md-inline-block">Public Site &#8599;</a>
                    <a href="/download-app" class="hk-getapp-btn py-1 px-2" style="font-size:0.75rem;">Get App</a>
                    <a href="/organizations" class="btn btn-outline-secondary btn-sm">Switch Org</a>
                    <a href="/profile" class="btn btn-outline-secondary btn-sm d-none d-sm-inline-block">Profile</a>
                    <form method="post" action="/logout" class="d-inline m-0">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                        <button type="submit" class="btn hk-btn-accent btn-sm px-3">Sign Out</button>
                    </form>
                </div>
            </header>

            <main class="hk-dashboard-content container-fluid">
                <?php require $partialsDir . '/flash.php'; ?>
                <?= $content ?>
            </main>

            <?php require $partialsDir . '/footer.php'; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="/assets/js/stadium-3d.js?v=3" defer></script>
    <script src="/assets/js/i18n.js?v=5" defer></script>
    <script src="/assets/js/advanced-tools.js?v=4" defer></script>
    <script src="/assets/js/phase15-tools.js?v=1" defer></script>
    <script src="/assets/js/pwa.js?v=5" defer></script>
    <script src="/assets/js/dashboard.js?v=2" defer></script>
</body>
</html>
