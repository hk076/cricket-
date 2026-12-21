<?php
/**
 * Phase 6 — Unified Create / Edit Team Form
 * @var string $mode
 * @var string $formAction
 * @var array<string, mixed> $team
 * @var array<string, string> $statuses
 * @var array<string, string[]> $errors
 */
$csrf = \App\Core\Session::csrfToken();
$isEdit = $mode === 'edit';
$err = static fn (string $f): string => isset($errors[$f][0]) ? (string) $errors[$f][0] : '';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);"><?= $isEdit ? 'Edit Team' : 'Create Team' ?></h1>
        <p class="small text-muted mb-0">Enter team identity, city/village, color, and manager contact details.</p>
    </div>
    <a href="<?= $isEdit && !empty($team['uuid']) ? '/teams/' . e((string) $team['uuid']) : '/teams' ?>" class="btn btn-outline-secondary btn-sm">Back</a>
</div>

<form method="post" action="<?= e($formAction) ?>" class="hk-card p-3 p-md-4">
    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
    <div class="row g-3">
        <div class="col-12 col-md-6">
            <label for="tmName" class="form-label small fw-semibold">Team Name <span class="text-danger">*</span></label>
            <input type="text" id="tmName" name="name" value="<?= e((string) ($team['name'] ?? '')) ?>" required maxlength="150" class="form-control<?= $err('name') ? ' is-invalid' : '' ?>">
            <?php if ($err('name')): ?><div class="invalid-feedback"><?= e($err('name')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tmShort" class="form-label small fw-semibold">Short Name <span class="text-danger">*</span></label>
            <input type="text" id="tmShort" name="short_name" value="<?= e((string) ($team['short_name'] ?? '')) ?>" required maxlength="16" class="form-control<?= $err('short_name') ? ' is-invalid' : '' ?>" placeholder="e.g. RXL">
            <?php if ($err('short_name')): ?><div class="invalid-feedback"><?= e($err('short_name')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tmColor" class="form-label small fw-semibold">Team Color</label>
            <input type="color" id="tmColor" name="primary_color" value="<?= e((string) ($team['primary_color'] ?? '#0B1F4D')) ?>" class="form-control form-control-color w-100">
        </div>
        <div class="col-12 col-md-4">
            <label for="tmCity" class="form-label small fw-semibold">City or Village</label>
            <input type="text" id="tmCity" name="city" value="<?= e((string) ($team['city'] ?? '')) ?>" maxlength="100" class="form-control" placeholder="e.g. Runija">
        </div>
        <div class="col-12 col-md-4">
            <label for="tmMgrName" class="form-label small fw-semibold">Team Manager</label>
            <input type="text" id="tmMgrName" name="manager_name" value="<?= e((string) ($team['manager_name'] ?? '')) ?>" maxlength="120" class="form-control">
        </div>
        <div class="col-6 col-md-4">
            <label for="tmMgrPhone" class="form-label small fw-semibold">Manager Phone</label>
            <input type="text" id="tmMgrPhone" name="manager_phone" value="<?= e((string) ($team['manager_phone'] ?? '')) ?>" maxlength="30" class="form-control<?= $err('manager_phone') ? ' is-invalid' : '' ?>">
            <?php if ($err('manager_phone')): ?><div class="invalid-feedback"><?= e($err('manager_phone')) ?></div><?php endif; ?>
        </div>
        <div class="col-6 col-md-3">
            <label for="tmStatus" class="form-label small fw-semibold">Status</label>
            <select id="tmStatus" name="status" class="form-select">
                <?php foreach ($statuses as $k => $lbl): ?>
                    <option value="<?= e($k) ?>"<?= (string) ($team['status'] ?? 'active') === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div class="d-flex justify-content-end gap-2 mt-4">
        <a href="<?= $isEdit && !empty($team['uuid']) ? '/teams/' . e((string) $team['uuid']) : '/teams' ?>" class="btn btn-outline-secondary">Cancel</a>
        <button type="submit" class="btn hk-btn-accent px-4"><?= $isEdit ? 'Save Changes' : 'Create Team' ?></button>
    </div>
</form>
