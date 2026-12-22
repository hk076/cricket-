<?php
/**
 * Main Bootstrap 5 Layout Shell
 * @var string $title
 * @var string $content
 */
$pageTitle = $title ?? 'Cricket Tournament Management Platform';
$csrfToken = \App\Core\Session::csrfToken();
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
<body>
    <?php require $partialsDir . '/header.php'; ?>

    <main class="container py-4 py-md-5">
        <?php require $partialsDir . '/flash.php'; ?>
        <?= $content ?>
    </main>

    <?php require $partialsDir . '/footer.php'; ?>

    <?php
    $reqPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $isHome = $reqPath === '/';
    $isLive = $reqPath === '/live' || str_starts_with($reqPath, '/match/');
    $is3d = $reqPath === '/3d-stadium';
    $isTools = str_starts_with($reqPath, '/tools/');
    $isApp = $reqPath === '/download-app';
    ?>
    <nav class="hk-mobile-bottom-nav" aria-label="Mobile quick navigation">
        <a href="/" class="hk-mb-item<?= $isHome ? ' is-active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
            <span>Home</span>
        </a>
        <a href="/live" class="hk-mb-item<?= $isLive ? ' is-active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="2"/><path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"/></svg>
            <span>Live</span>
        </a>
        <a href="/3d-stadium" class="hk-mb-item<?= $is3d ? ' is-active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
            <span>3D</span>
        </a>
        <a href="/tools/dls" class="hk-mb-item<?= $isTools ? ' is-active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="2" width="16" height="20" rx="2"/><line x1="8" y1="6" x2="16" y2="6"/><line x1="8" y1="10" x2="10" y2="10"/><line x1="14" y1="10" x2="16" y2="10"/><line x1="8" y1="14" x2="10" y2="14"/><line x1="14" y1="14" x2="16" y2="14"/></svg>
            <span>Tools</span>
        </a>
        <a href="/download-app" class="hk-mb-item hk-mb-app<?= $isApp ? ' is-active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <span>Get App</span>
        </a>
    </nav>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="/assets/js/stadium-3d.js?v=3" defer></script>
    <script src="/assets/js/i18n.js?v=5" defer></script>
    <script src="/assets/js/advanced-tools.js?v=4" defer></script>
    <script src="/assets/js/phase15-tools.js?v=1" defer></script>
    <script src="/assets/js/pwa.js?v=5" defer></script>
</body>
</html>
