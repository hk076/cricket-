<?php
/**
 * Organization Profile, Logo & Settings Page
 * @var array<string, mixed>              $org
 * @var array<string, mixed>              $settings
 * @var bool                              $canEdit
 * @var bool                              $canLogo
 * @var array<int, array<string, mixed>>  $auditLogs
 */
$csrf = \App\Core\Session::csrfToken();
$commonTimezones = ['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Europe/London', 'Australia/Sydney', 'America/New_York'];
$currentTz = (string) ($org['timezone'] ?? 'Asia/Kolkata');
$logoPath = (string) ($org['logo_path'] ?? '');
$safeLogo = ($logoPath !== '' && str_starts_with($logoPath, '/uploads/org-logos/')) ? $logoPath : null;
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);"><?= e((string) $org['name']) ?></h1>
        <p class="text-muted small mb-0">Organization Profile, Branding &amp; Tenant Settings &middot; Status: <strong><?= e(ucfirst((string) $org['status'])) ?></strong></p>
    </div>
    <a href="/organization/members" class="btn btn-outline-primary btn-sm px-3">Manage Members</a>
</div>

<div class="row g-4 mb-4">
    <!-- Profile & Settings -->
    <div class="col-lg-7">
        <div class="hk-card p-4 h-100">
            <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Profile &amp; Settings</h2>
            <form method="post" action="/organization/settings">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-3">
                    <label for="name" class="form-label fw-semibold">Organization Name</label>
                    <input type="text" id="name" name="name" class="form-control"
                           value="<?= e((string) $org['name']) ?>" required maxlength="150"<?= $canEdit ? '' : ' disabled' ?>>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="email" class="form-label fw-semibold">Email</label>
                        <input type="email" id="email" name="email" class="form-control"
                               value="<?= e((string) ($org['email'] ?? '')) ?>" maxlength="191"<?= $canEdit ? '' : ' disabled' ?>>
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label fw-semibold">Phone</label>
                        <input type="tel" id="phone" name="phone" class="form-control"
                               value="<?= e((string) ($org['phone'] ?? '')) ?>" maxlength="30"<?= $canEdit ? '' : ' disabled' ?>>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label for="timezone" class="form-label fw-semibold">Display Timezone</label>
                        <select id="timezone" name="timezone" class="form-select"<?= $canEdit ? '' : ' disabled' ?>>
                            <?php foreach ($commonTimezones as $tz): ?>
                                <option value="<?= e($tz) ?>"<?= $currentTz === $tz ? ' selected' : '' ?>><?= e($tz) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="default_ball_type" class="form-label fw-semibold">Default Ball Type</label>
                        <?php $ballType = (string) ($settings['default_ball_type'] ?? 'leather'); ?>
                        <select id="default_ball_type" name="default_ball_type" class="form-select"<?= $canEdit ? '' : ' disabled' ?>>
                            <option value="leather"<?= $ballType === 'leather' ? ' selected' : '' ?>>Leather</option>
                            <option value="tennis"<?= $ballType === 'tennis' ? ' selected' : '' ?>>Tennis</option>
                            <option value="soft_ball"<?= $ballType === 'soft_ball' ? ' selected' : '' ?>>Soft Ball</option>
                            <option value="other"<?= $ballType === 'other' ? ' selected' : '' ?>>Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-check mb-4">
                    <input class="form-check-input" type="checkbox" id="public_portal_enabled" name="public_portal_enabled" value="1"
                        <?= !empty($settings['public_portal_enabled']) ? 'checked' : '' ?><?= $canEdit ? '' : ' disabled' ?>>
                    <label class="form-check-label" for="public_portal_enabled">Enable public portal visibility (upcoming phase)</label>
                </div>

                <?php if ($canEdit): ?>
                    <button type="submit" class="btn hk-btn-accent px-4">Save Settings</button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Logo Upload -->
    <div class="col-lg-5">
        <div class="hk-card p-4 h-100">
            <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Organization Logo</h2>
            <div class="mb-3 text-center p-3 rounded border bg-light">
                <?php if ($safeLogo !== null): ?>
                    <img src="<?= e($safeLogo) ?>" alt="Organization Logo" class="img-fluid rounded" style="max-height: 140px;">
                <?php else: ?>
                    <div class="text-muted small py-4">No logo uploaded yet.</div>
                <?php endif; ?>
            </div>
            <?php if ($canLogo): ?>
                <form method="post" action="/organization/logo" enctype="multipart/form-data">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <div class="mb-3">
                        <label for="logo" class="form-label small fw-semibold">Upload PNG, JPEG, or WebP (max 2 MB)</label>
                        <input type="file" id="logo" name="logo" class="form-control form-control-sm" accept="image/png,image/jpeg,image/webp" required>
                    </div>
                    <button type="submit" class="btn hk-btn-accent btn-sm w-100">Upload Logo</button>
                </form>
            <?php else: ?>
                <div class="small text-muted">Only owners or admins can update the organization logo.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($auditLogs !== []): ?>
    <div class="hk-card p-4">
        <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Recent Organization Audit Logs</h2>
        <div class="table-responsive">
            <table class="table hk-table table-bordered align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Timestamp (<?= e(app_tz_label()) ?>)</th>
                        <th>Action</th>
                        <th>Actor</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditLogs as $log): ?>
                        <tr>
                            <td><?= e(utc_to_local((string) $log['created_at'], 'd M Y, h:i A', false)) ?></td>
                            <td class="hk-mono"><?= e((string) $log['action']) ?></td>
                            <td><?= e((string) ($log['actor_email'] ?? 'System')) ?></td>
                            <td class="hk-mono"><?= e((string) ($log['ip_address'] ?? '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
