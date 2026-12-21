<?php
/**
 * Reusable Top Navigation Partial (Bootstrap 5)
 */
$authUserId = \App\Core\Session::get('auth_user_id');
$isSignedIn = is_int($authUserId) && $authUserId > 0;
$activeOrgName = (string) \App\Core\Session::get('auth_org_name', '');
$navCsrf = \App\Core\Session::csrfToken();
$isSuperAdmin = \App\Core\TenantContext::isSuperAdmin();
?>
<nav class="navbar navbar-expand-lg navbar-dark hk-navbar py-3">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="/">
            <span class="hk-brand-accent">&#9679;</span>
            <span>HK Cricket <span class="hk-brand-accent">SaaS</span></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#hkMainNav" aria-controls="hkMainNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="hkMainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                <li class="nav-item"><a class="nav-link" href="/live">Live</a></li>
                <li class="nav-item"><a class="nav-link" href="/upcoming">Upcoming</a></li>
                <li class="nav-item"><a class="nav-link" href="/results">Results</a></li>
                <li class="nav-item"><a class="nav-link" href="/series">Tournaments</a></li>
                <li class="nav-item"><a class="nav-link" href="/about">About</a></li>
                <li class="nav-item"><a class="nav-link" href="/contact">Contact</a></li>
                <?php if ($isSignedIn): ?>
                    <?php if ($activeOrgName !== ''): ?>
                        <li class="nav-item"><a class="nav-link fw-semibold hk-brand-accent" href="/dashboard">Dashboard</a></li>
                    <?php else: ?>
                        <li class="nav-item"><a class="nav-link fw-semibold" href="/organizations">Organizations</a></li>
                    <?php endif; ?>
                    <?php if ($isSuperAdmin): ?>
                        <li class="nav-item"><a class="nav-link hk-brand-accent fw-semibold" href="/platform/admin">Admin</a></li>
                    <?php endif; ?>
                <?php endif; ?>
            </ul>
            <div class="ms-auto d-flex flex-column flex-lg-row align-items-lg-center gap-2 mt-2 mt-lg-0">
                <button type="button" class="btn btn-outline-warning btn-sm px-3 d-none" data-pwa-install>Install App</button>
                <?php if ($isSignedIn): ?>
                    <?php if ($activeOrgName !== ''): ?>
                        <a href="/organizations" class="small text-white-75 text-decoration-none me-lg-2">
                            Active: <strong class="text-white"><?= e($activeOrgName) ?></strong>
                        </a>
                    <?php endif; ?>
                    <a href="/profile" class="btn btn-outline-light btn-sm px-3">My Profile</a>
                    <form method="post" action="/logout" class="d-inline m-0">
                        <input type="hidden" name="_csrf_token" value="<?= e($navCsrf) ?>">
                        <button type="submit" class="btn hk-btn-accent btn-sm px-3">Sign Out</button>
                    </form>
                <?php else: ?>
                    <a href="/login" class="btn btn-outline-light btn-sm px-3">Sign In</a>
                    <a href="/register" class="btn hk-btn-accent btn-sm px-3">Create Account</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>
