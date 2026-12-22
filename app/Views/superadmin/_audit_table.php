<?php /** @var array<int, array<string, mixed>> $audit */ ?>
<div class="table-responsive">
    <table class="table table-sm align-middle small mb-0 hk-sa-table">
        <thead><tr><th>When (UTC)</th><th>Action</th><th>Entity</th><th>By</th><th>Organization</th></tr></thead>
        <tbody>
        <?php if ($audit === []): ?>
            <tr><td colspan="5" class="text-muted text-center py-3">No activity yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($audit as $a): ?>
            <tr>
                <td class="text-nowrap"><?= e((string) $a['created_at']) ?></td>
                <td><code><?= e((string) $a['action']) ?></code></td>
                <td><?= e((string) $a['entity_type']) ?><?= $a['entity_id'] !== null ? ' #' . e((string) $a['entity_id']) : '' ?></td>
                <td><?= e((string) ($a['actor_email'] ?? '—')) ?></td>
                <td><?= e((string) ($a['organization_name'] ?? '—')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
