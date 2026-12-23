<?php
/**
 * Reports, CSV Exports & Audit Log Viewer
 * @var array<string, int> $summary
 * @var bool $canViewAudit
 * @var array<int, array<string, mixed>> $auditLogs
 * @var string $search
 */
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-semibold hk-brand-accent mb-1">Analytics &amp; Compliance</div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Reports, Exports &amp; Audit Logs</h1>
        <p class="small text-muted mb-0">Download formula-safe CSV reports and review organization activity directly from your verified database.</p>
    </div>
</div>

<!-- Live Summary KPI Grid -->
<section class="row g-3 mb-4">
    <?php
    $cards = [
        ['label' => 'Tournaments',   'value' => (int) ($summary['tournaments'] ?? 0), 'variant' => ''],
        ['label' => 'Active Teams',  'value' => (int) ($summary['teams'] ?? 0),       'variant' => 'hk-stat-card-accent'],
        ['label' => 'Players',       'value' => (int) ($summary['players'] ?? 0),     'variant' => ''],
        ['label' => 'Matches',       'value' => (int) ($summary['matches'] ?? 0),     'variant' => 'hk-stat-card-accent'],
        ['label' => 'Balls Bowled',  'value' => (int) ($summary['balls'] ?? 0),       'variant' => 'hk-stat-card-live'],
        ['label' => 'Active Streams','value' => (int) ($summary['streams'] ?? 0),     'variant' => ''],
    ];
    foreach ($cards as $c): ?>
        <div class="col-6 col-md-4 col-xl-2">
            <div class="hk-stat-card <?= $c['variant'] ?>">
                <div class="hk-stat-label"><?= e($c['label']) ?></div>
                <div class="hk-stat-value"><?= number_format($c['value']) ?></div>
            </div>
        </div>
    <?php endforeach; ?>
</section>

<!-- One-Click CSV Exports -->
<section class="hk-card hk-card-3d p-4 mb-4">
    <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Export CSV Reports (Formula-Safe)</h2>
    <div class="row g-3">
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="/reports/export/matches" class="btn btn-outline-primary w-100 py-3 text-start hk-btn-3d">
                <div class="fw-bold small">Matches &amp; Fixtures</div>
                <div class="text-muted" style="font-size:0.72rem;"><?= (int) ($summary['matches'] ?? 0) ?> records &middot; CSV</div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="/reports/export/players" class="btn btn-outline-primary w-100 py-3 text-start hk-btn-3d">
                <div class="fw-bold small">Player Registry</div>
                <div class="text-muted" style="font-size:0.72rem;"><?= (int) ($summary['players'] ?? 0) ?> records &middot; CSV</div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <a href="/reports/export/points-table" class="btn btn-outline-primary w-100 py-3 text-start hk-btn-3d">
                <div class="fw-bold small">Points Table &amp; NRR</div>
                <div class="text-muted" style="font-size:0.72rem;">Standings snapshot &middot; CSV</div>
            </a>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <?php if ($canViewAudit): ?>
                <a href="/reports/export/audit-logs" class="btn btn-outline-secondary w-100 py-3 text-start hk-btn-3d">
                    <div class="fw-bold small">Security Audit Logs</div>
                    <div class="text-muted" style="font-size:0.72rem;"><?= (int) ($summary['audit_logs'] ?? 0) ?> entries &middot; CSV</div>
                </a>
            <?php else: ?>
                <div class="border rounded-3 p-3 small text-muted h-100 d-flex align-items-center">Audit log export requires <code>audit.view</code> permission.</div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- Audit Log Table -->
<?php if ($canViewAudit): ?>
<section class="hk-card hk-card-3d overflow-hidden">
    <div class="px-3 px-md-4 py-3 border-bottom d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2" style="background:#f8fafd;">
        <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">Recent Organization Audit Trail</h2>
        <form method="get" action="/reports" class="d-flex gap-2">
            <input type="search" name="q" value="<?= e($search) ?>" maxlength="80" class="form-control form-control-sm" placeholder="Filter action or actor...">
            <button type="submit" class="btn hk-btn-primary btn-sm">Filter</button>
        </form>
    </div>
    <?php if ($auditLogs === []): ?>
        <div class="p-4 text-center small text-muted">No matching audit events recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm hk-table mb-0 align-middle small">
                <thead>
                    <tr>
                        <th>Time (<?= e(app_tz_label()) ?>)</th>
                        <th>Action</th>
                        <th>Entity</th>
                        <th>Actor</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($auditLogs as $log): ?>
                        <tr>
                            <td class="hk-mono text-muted text-nowrap"><?= e(utc_to_local($log['created_at'] ?? null, 'd M Y, h:i:s A', false, '')) ?></td>
                            <td><span class="fw-semibold" style="color: var(--hk-primary);"><?= e((string) ($log['action'] ?? '')) ?></span></td>
                            <td><?= e((string) ($log['entity_type'] ?? '')) ?><?= !empty($log['entity_id']) ? ' #' . (int) $log['entity_id'] : '' ?></td>
                            <td><?= e((string) ($log['actor_name'] ?? 'System')) ?></td>
                            <td class="hk-mono text-muted"><?= e((string) ($log['ip_address'] ?? '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
