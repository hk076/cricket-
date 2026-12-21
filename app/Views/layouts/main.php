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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">
    <link href="/assets/css/theme.css" rel="stylesheet">
</head>
<body>
    <?php require $partialsDir . '/header.php'; ?>

    <main class="container py-4 py-md-5">
        <?php require $partialsDir . '/flash.php'; ?>
        <?= $content ?>
    </main>

    <?php require $partialsDir . '/footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
    <script src="/assets/js/pwa.js" defer></script>
</body>
</html>
