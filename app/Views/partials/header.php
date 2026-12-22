<?php
/**
 * Public Cricket Broadcast Header (STRICTLY separated from Admin Backend).
 * Management/organizer controls live exclusively inside /admin & /dashboard.
 */
$currentPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
?>
<header class="hk-pub-topbar">
    <nav class="navbar navbar-expand-lg navbar-dark hk-navbar py-2" aria-label="Public cricket navigation">
        <div class="container">
            <a class="navbar-brand fw-bold d-flex align-items-center gap-2 me-2" href="/">
                <span class="hk-ball-3d-emblem" aria-hidden="true"></span>
                <span class="hk-brand-wordmark">HK CRICKET <span class="hk-brand-accent">LIVE</span></span>
            </a>

            <!-- Always-visible quick mobile Get App CTA next to hamburger -->
            <div class="d-flex d-lg-none align-items-center gap-2 ms-auto me-1">
                <a href="/download-app" class="hk-getapp-btn py-1 px-2" style="font-size:0.74rem;" aria-label="Download mobile app">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span>Get App</span>
                </a>
                <button class="navbar-toggler border-0 p-1" type="button" data-bs-toggle="collapse" data-bs-target="#hkMainNav" aria-controls="hkMainNav" aria-expanded="false" aria-label="Toggle navigation">
                    <span class="navbar-toggler-icon"></span>
                </button>
            </div>

            <div class="collapse navbar-collapse" id="hkMainNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3 gap-lg-1 align-items-lg-center">
                    <li class="nav-item">
                        <a class="nav-link hk-nav-link<?= $currentPath === '/live' ? ' text-white' : '' ?>" href="/live"><span class="hk-live-pip-sm me-1"></span>Live</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link hk-nav-link<?= $currentPath === '/upcoming' ? ' text-white' : '' ?>" href="/upcoming">Schedule</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link hk-nav-link<?= $currentPath === '/results' ? ' text-white' : '' ?>" href="/results">Results</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link hk-nav-link<?= str_starts_with($currentPath, '/series') ? ' text-white' : '' ?>" href="/series">Series</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link hk-nav-link hk-nav-highlight" href="/3d-stadium">3D Center</a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link hk-nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Tools</a>
                        <ul class="dropdown-menu hk-dropdown-menu">
                            <li><a class="dropdown-item" href="/quick-match">Quick Match (10-Sec)</a></li>
                            <li><a class="dropdown-item" href="/tools/toss">3D Coin Toss</a></li>
                            <li><a class="dropdown-item" href="/compare">Compare Players / Teams</a></li>
                            <li><a class="dropdown-item" href="/mvp">MVP Rankings (IPL)</a></li>
                            <li><a class="dropdown-item" href="/certificate">Award Certificates</a></li>
                            <li><hr class="dropdown-divider border-secondary border-opacity-25"></li>
                            <li><a class="dropdown-item" href="/tools/dls">DLS Calculator</a></li>
                            <li><a class="dropdown-item" href="/tools/poster">Poster Generator</a></li>
                            <li><hr class="dropdown-divider border-secondary border-opacity-25"></li>
                            <li><a class="dropdown-item" href="/about">About</a></li>
                            <li><a class="dropdown-item" href="/contact">Contact</a></li>
                        </ul>
                    </li>
                </ul>
                <div class="ms-auto d-flex align-items-center gap-2 mt-2 mt-lg-0 flex-nowrap">
                    <button type="button" class="btn btn-outline-light btn-sm rounded-pill px-2" data-theme-toggle title="Switch Light / Dark / Sunlight Mode" style="font-size:0.78rem;">&#9728;</button>
                    <button type="button" class="btn btn-outline-light btn-sm rounded-pill px-2" data-lang-toggle title="हिंदी में देखें" style="font-size:0.74rem;font-weight:700;">हिं</button>
                    <a href="/download-app" class="hk-getapp-btn d-none d-lg-inline-flex">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                        <span>Get App</span>
                    </a>
                    <a href="/admin" class="btn hk-admin-portal-btn btn-sm">Admin</a>
                </div>
            </div>
        </div>
    </nav>
</header>
