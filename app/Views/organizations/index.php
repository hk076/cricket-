<?php
/**
 * Organization Switcher & Membership List
 * @var array<int, array<string, mixed>> $organizations
 * @var string                           $activeOrgUuid
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">Organizations</h1>
        <p class="text-muted small mb-0">Select an organization to work inside its isolated workspace or create a new one.</p>
    </div>
    <a href="/organizations/create" class="btn hk-btn-accent px-4">Create Organization</a>
</div>

<?php if ($organizations === []): ?>
    <div class="hk-card p-5 text-center">
        <h2 class="h5 fw-bold mb-2" style="color: var(--hk-primary);">No Organizations Yet</h2>
        <p class="text-muted small mb-4">Create your first cricket organization or open an invitation link from your organizer.</p>
        <a href="/organizations/create" class="btn hk-btn-accent px-4">Register Your Organization</a>
    </div>
<?php else: ?>
    <div class="row g-4">
        <?php foreach ($organizations as $org): ?>
            <?php $isCurrent = ($activeOrgUuid !== '' && (string) $org['uuid'] === $activeOrgUuid); ?>
            <div class="col-md-6 col-lg-4">
                <div class="hk-card p-4 h-100 d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h2 class="h5 fw-bold mb-1" style="color: var(--hk-primary);"><?= e((string) $org['name']) ?></h2>
                            <div class="small text-muted hk-mono"><?= e((string) $org['slug']) ?></div>
                        </div>
                        <?php if ($isCurrent): ?>
                            <span class="small fw-semibold text-success">Active</span>
                        <?php endif; ?>
                    </div>
                    <div class="small text-muted mb-3">
                        <div><strong>Role:</strong> <?= e((string) $org['role_name']) ?></div>
                        <div><strong>Status:</strong> <?= e(ucfirst((string) $org['status'])) ?></div>
                        <div><strong>Timezone:</strong> <?= e((string) $org['timezone']) ?></div>
                    </div>
                    <div class="mt-auto">
                        <?php if ($isCurrent): ?>
                            <div class="d-flex gap-2">
                                <a href="/organization/settings" class="btn btn-outline-primary btn-sm flex-fill">Settings</a>
                                <a href="/organization/members" class="btn btn-outline-secondary btn-sm flex-fill">Members</a>
                            </div>
                        <?php elseif ((string) $org['status'] === 'active'): ?>
                            <form method="post" action="/organizations/switch">
                                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                <input type="hidden" name="organization_uuid" value="<?= e((string) $org['uuid']) ?>">
                                <button type="submit" class="btn hk-btn-accent btn-sm w-100">Switch to Workspace</button>
                            </form>
                        <?php else: ?>
                            <div class="small text-danger">Organization is <?= e((string) $org['status']) ?>.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
