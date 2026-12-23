<?php
/**
 * Platform Super Admin Dashboard (Strictly Platform-Scoped)
 * @var array<int, array<string, mixed>> $organizations
 * @var array<int, array<string, mixed>> $auditLogs
 * @var string[]                         $statuses
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="mb-4">
    <div class="text-uppercase small fw-semibold hk-brand-accent mb-1">Platform Administration</div>
    <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">Multi-Tenant Organizations Overview</h1>
    <p class="text-muted small mb-0">Platform Super Admin access only. Tenant status updates are logged to audit_logs.</p>
</div>

<div class="row g-4 mb-4">
    <div class="col-md-4">
        <div class="hk-card p-4">
            <div class="text-muted small">Total Organizations</div>
            <div class="h3 fw-bold mb-0" style="color: var(--hk-primary);"><?= e((string) count($organizations)) ?></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="hk-card p-4">
            <div class="text-muted small">Active Organizations</div>
            <div class="h3 fw-bold text-success mb-0">
                <?= e((string) count(array_filter($organizations, static fn(array $o): bool => ($o['status'] ?? '') === 'active'))) ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="hk-card p-4">
            <div class="text-muted small">Suspended / Pending</div>
            <div class="h3 fw-bold mb-0" style="color: var(--hk-secondary);">
                <?= e((string) count(array_filter($organizations, static fn(array $o): bool => ($o['status'] ?? '') !== 'active'))) ?>
            </div>
        </div>
    </div>
</div>

<div class="hk-card p-4 mb-4">
    <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Registered Organizations</h2>
    <div class="table-responsive">
        <table class="table hk-table table-bordered align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Organization</th>
                    <th>Slug</th>
                    <th>Members</th>
                    <th>Timezone</th>
                    <th>Status</th>
                    <th>Created (<?= e(app_tz_label()) ?>)</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($organizations === []): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No organizations registered yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($organizations as $org): ?>
                        <tr>
                            <td class="fw-semibold"><?= e((string) $org['name']) ?></td>
                            <td class="hk-mono"><?= e((string) $org['slug']) ?></td>
                            <td><?= e((string) $org['member_count']) ?></td>
                            <td><?= e((string) $org['timezone']) ?></td>
                            <td>
                                <form method="post" action="/platform/admin/status" class="d-flex gap-2 align-items-center">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="organization_uuid" value="<?= e((string) $org['uuid']) ?>">
                                    <select name="status" class="form-select form-select-sm" style="min-width: 120px;">
                                        <?php foreach ($statuses as $st): ?>
                                            <option value="<?= e($st) ?>"<?= (string) $org['status'] === $st ? ' selected' : '' ?>><?= e(ucfirst($st)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-outline-primary btn-sm">Save</button>
                                </form>
                            </td>
                            <td><?= e(utc_to_local((string) $org['created_at'], 'd M Y, h:i A', false)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="hk-card p-4">
    <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Platform Security Audit Logs</h2>
    <div class="table-responsive">
        <table class="table hk-table table-bordered align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Timestamp (<?= e(app_tz_label()) ?>)</th>
                    <th>Action</th>
                    <th>Organization</th>
                    <th>Actor</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($auditLogs === []): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No audit entries yet.</td></tr>
                <?php else: ?>
                    <?php foreach ($auditLogs as $log): ?>
                        <tr>
                            <td><?= e(utc_to_local((string) $log['created_at'], 'd M Y, h:i A', false)) ?></td>
                            <td class="hk-mono"><?= e((string) $log['action']) ?></td>
                            <td><?= e((string) ($log['organization_name'] ?? 'Platform')) ?></td>
                            <td><?= e((string) ($log['actor_email'] ?? 'System')) ?></td>
                            <td class="hk-mono"><?= e((string) ($log['ip_address'] ?? '-')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
