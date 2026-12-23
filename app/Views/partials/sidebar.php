<?php
/**
 * Reusable Permission-Filtered Sidebar Navigation Partial
 * @var array<int, array{key: string, label: string, href: string, icon: string}> $sidebarMenu
 * @var string $activeNav
 */
$menuItems = is_array($sidebarMenu ?? null) ? $sidebarMenu : [];
$currentKey = (string) ($activeNav ?? 'dashboard');

$iconPaths = [
    'grid'   => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
    'trophy' => '<path d="M6 9H4a2 2 0 0 1-2-2V5h4M18 9h2a2 2 0 0 0 2-2V5h-4M6 4h12v5a6 6 0 0 1-12 0V4ZM12 15v4M8 20h8"/>',
    'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/>',
    'users'  => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'pin'    => '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
    'cal'    => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'play'   => '<circle cx="12" cy="12" r="10"/><polygon points="10 8 16 12 10 16 10 8"/>',
    'bolt'   => '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
    'list'   => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    'chart'  => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
    'award'  => '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
    'video'  => '<rect x="2" y="6" width="14" height="12" rx="2"/><path d="m22 8-6 4 6 4V8Z"/>',
    'check'  => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    'file'   => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>',
    'gear'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.09A1.65 1.65 0 0 0 10 3.09V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51h.09a1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.09a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1Z"/>',
];
?>
<div class="hk-sidebar-brand">
    <a href="/dashboard" class="hk-sidebar-brand-title d-flex align-items-center gap-2">
        <span class="hk-ball-3d-emblem" aria-hidden="true"></span>
        <span>HK Cricket <span class="hk-brand-accent">3D</span></span>
    </a>
    <div class="hk-sidebar-brand-sub mt-1">HK COMPUTERS &ndash; RUNIJA</div>
</div>
<nav class="hk-sidebar-nav" aria-label="Organizer navigation">
    <?php foreach ($menuItems as $item): ?>
        <?php
            $key = (string) ($item['key'] ?? '');
            $isActive = $key === $currentKey;
            $svgBody = $iconPaths[(string) ($item['icon'] ?? 'grid')] ?? $iconPaths['grid'];
        ?>
        <a href="<?= e((string) ($item['href'] ?? '/dashboard')) ?>"
           class="hk-sidebar-link<?= $isActive ? ' active' : '' ?>"
           <?= $isActive ? 'aria-current="page"' : '' ?>>
            <svg class="hk-sidebar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $svgBody ?></svg>
            <span><?= e((string) ($item['label'] ?? '')) ?></span>
        </a>
    <?php endforeach; ?>
    <?php if (\App\Core\TenantContext::isSuperAdmin()): ?>
        <div class="border-top border-light border-opacity-10 my-2"></div>
        <a href="/platform/admin" class="hk-sidebar-link">
            <svg class="hk-sidebar-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $iconPaths['shield'] ?></svg>
            <span class="hk-brand-accent fw-semibold">Super Admin Console</span>
        </a>
    <?php endif; ?>
</nav>
<div class="hk-sidebar-footer">
    WE DESIGN | WE DEVELOP | WE DELIVER
</div>
