<?php
/**
 * Platform Super Admin Layout — separate from the organizer dashboard.
 * @var string $title
 * @var string $content
 * @var string $activeNav
 * @var array<string, array<string, mixed>> $entities
 */
$pageTitle = $title ?? 'Super Admin Console — HK Cricket SaaS';
$csrfToken = \App\Core\Session::csrfToken();
$partialsDir = APP_PATH . '/Views/partials';
$nav = ['overview' => ['Overview', 'सारांश', '/platform/admin']];
foreach (($entities ?? []) as $k => $cfg) {
    $nav[$k] = [(string) $cfg['label'], (string) ($cfg['label_hi'] ?? ''), '/platform/admin/' . $k];
}
$nav['audit'] = ['Audit Log', 'ऑडिट', '/platform/admin/audit'];
$current = (string) ($activeNav ?? '');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e($csrfToken) ?>">
    <meta name="theme-color" content="#3B0A0A">
    <meta name="robots" content="noindex,nofollow">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/assets/icons/icon.svg">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="/assets/css/theme.css" rel="stylesheet">
    <link href="/assets/css/hk-mobile.css?v=1" rel="stylesheet">
</head>
<body class="hk-sa-body">
    <header class="hk-sa-topbar">
        <div class="container-xl d-flex align-items-center justify-content-between gap-2">
            <a href="/platform/admin" class="hk-sa-brand text-decoration-none">
                <span class="hk-sa-badge">SUPER ADMIN</span>
                <span class="d-none d-sm-inline">HK Cricket Platform</span>
            </a>
            <div class="d-flex align-items-center gap-2">
                <a href="/organizations" class="btn btn-sm btn-light hk-tap">Organizer view</a>
                <form method="post" action="/logout" class="m-0">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
                    <button type="submit" class="btn btn-sm btn-warning hk-tap">Sign out</button>
                </form>
            </div>
        </div>
        <nav class="hk-sa-nav" aria-label="Super admin sections">
            <div class="container-xl hk-sa-nav-inner">
                <?php foreach ($nav as $key => [$label, $hi, $href]): ?>
                    <a href="<?= e($href) ?>" class="hk-sa-chip<?= $key === $current ? ' is-active' : '' ?>"<?= $key === $current ? ' aria-current="page"' : '' ?>>
                        <?= e($label) ?><?php if ($hi !== ''): ?> <small><?= e($hi) ?></small><?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </nav>
    </header>

    <main class="container-xl py-3 py-md-4">
        <?php require $partialsDir . '/flash.php'; ?>
        <?= $content ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="/assets/js/confirm-delete.js?v=1" defer></script>
</body>
</html>
