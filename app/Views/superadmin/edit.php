<?php
/**
 * @var string $entity
 * @var array<string, mixed> $cfg
 * @var array<string, mixed> $row
 * @var array<string, string> $errors
 * @var array<int, array<string, mixed>> $memberships
 * @var array<int, array<string, mixed>> $orgs
 * @var array<int, array<string, mixed>> $roles
 * @var int $selfId
 */
$csrf = \App\Core\Session::csrfToken();
$uuid = (string) $row['uuid'];
$isSelf = $entity === 'users' && (int) $row['id'] === $selfId;
$label = static fn (string $v): string => ucwords(str_replace('_', ' ', $v));
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <a href="/platform/admin/<?= e($entity) ?>" class="small">&larr; <?= e((string) $cfg['label']) ?></a>
        <h1 class="h4 fw-bold mb-0 text-break">Edit: <?= e((string) ($row[$cfg['title_col']] ?? '')) ?></h1>
        <?php if (!empty($row['org_name'])): ?><div class="small text-muted">Organization: <?= e((string) $row['org_name']) ?></div><?php endif; ?>
    </div>
</div>

<div class="row g-3">
<div class="col-12 col-lg-7">
<form method="post" action="/platform/admin/<?= e($entity) ?>/<?= e($uuid) ?>" class="hk-card p-3 p-md-4" novalidate>
    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
    <div class="row g-3">
    <?php foreach ($cfg['fields'] as $col => $f): ?>
        <?php
            $val = $row[$col] ?? '';
            $err = $errors[$col] ?? '';
            $id = 'f_' . $col;
            if ($f['type'] === 'datetime' && is_string($val) && $val !== '') { $val = substr(str_replace(' ', 'T', $val), 0, 16); }
        ?>
        <div class="col-12 <?= $f['type'] === 'bool' ? 'col-sm-6' : 'col-md-6' ?>">
            <?php if ($f['type'] === 'bool'): ?>
                <div class="form-check form-switch hk-tap-check">
                    <input class="form-check-input" type="checkbox" role="switch" id="<?= e($id) ?>" name="<?= e($col) ?>" value="1"<?= ((int) $val) === 1 ? ' checked' : '' ?>>
                    <label class="form-check-label" for="<?= e($id) ?>"><?= e((string) $f['label']) ?></label>
                </div>
            <?php else: ?>
                <label class="form-label small fw-semibold" for="<?= e($id) ?>"><?= e((string) $f['label']) ?><?= !empty($f['required']) ? ' <span class="text-danger">*</span>' : '' ?></label>
                <?php if ($f['type'] === 'enum'): ?>
                    <select id="<?= e($id) ?>" name="<?= e($col) ?>" class="form-select hk-tap<?= $err ? ' is-invalid' : '' ?>">
                        <?php foreach ($f['options'] as $opt): ?>
                            <option value="<?= e((string) $opt) ?>"<?= (string) $val === (string) $opt ? ' selected' : '' ?>><?= e($label((string) $opt)) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <?php $htmlType = ['email' => 'email', 'int' => 'number', 'date' => 'date', 'datetime' => 'datetime-local'][$f['type']] ?? 'text'; ?>
                    <input id="<?= e($id) ?>" name="<?= e($col) ?>" type="<?= e($htmlType) ?>" value="<?= e((string) $val) ?>"
                           class="form-control hk-tap<?= $err ? ' is-invalid' : '' ?>"<?= isset($f['max']) && $f['type'] !== 'int' ? ' maxlength="' . (int) $f['max'] . '"' : '' ?>>
                <?php endif; ?>
                <?php if ($err): ?><div class="invalid-feedback d-block"><?= e($err) ?></div><?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    </div>
    <div class="d-grid d-sm-flex gap-2 mt-4">
        <button type="submit" class="btn hk-btn-accent hk-tap px-4">Save changes / सेव करें</button>
        <a href="/platform/admin/<?= e($entity) ?>" class="btn btn-outline-secondary hk-tap">Cancel</a>
    </div>
</form>
</div>

<?php if ($entity === 'users'): ?>
<div class="col-12 col-lg-5">
    <div class="hk-card p-3 p-md-4 mb-3">
        <h2 class="h6 fw-bold">Account access</h2>
        <p class="small text-muted mb-2">Status: <strong><?= e((string) $row['status']) ?></strong> · Super Admin: <strong><?= ((int) $row['is_super_admin']) === 1 ? 'Yes' : 'No' ?></strong></p>
        <?php if (!$isSelf): ?>
        <div class="d-grid gap-2">
            <form method="post" action="/platform/admin/users/<?= e($uuid) ?>/status" class="m-0 d-grid"
                  data-confirm-simple="<?= (string) $row['status'] === 'suspended' ? 'Activate this user?' : 'Suspend this user? They will be signed out everywhere.' ?>">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <?php if ((string) $row['status'] === 'suspended'): ?>
                    <input type="hidden" name="status" value="active"><button class="btn btn-success hk-tap">Activate / चालू करें</button>
                <?php else: ?>
                    <input type="hidden" name="status" value="suspended"><button class="btn btn-outline-danger hk-tap">Suspend / निलंबित करें</button>
                <?php endif; ?>
            </form>
            <form method="post" action="/platform/admin/users/<?= e($uuid) ?>/super-admin" class="m-0 d-grid"
                  data-confirm-simple="<?= ((int) $row['is_super_admin']) === 1 ? 'Remove Super Admin access?' : 'Give FULL Super Admin access to this user?' ?>">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="value" value="<?= ((int) $row['is_super_admin']) === 1 ? '0' : '1' ?>">
                <button class="btn btn-outline-dark hk-tap"><?= ((int) $row['is_super_admin']) === 1 ? 'Remove Super Admin' : 'Make Super Admin' ?></button>
            </form>
            <form method="post" action="/platform/admin/users/<?= e($uuid) ?>/reset-password" class="m-0 d-grid"
                  data-confirm-simple="Reset password? A new temporary password will be shown once and the user is signed out.">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <button class="btn btn-outline-warning hk-tap">Reset password / पासवर्ड रीसेट</button>
            </form>
        </div>
        <?php else: ?>
            <p class="small text-muted mb-0">This is your own account. Change your password from <a href="/profile">Profile</a>.</p>
        <?php endif; ?>
    </div>

    <div class="hk-card p-3 p-md-4">
        <h2 class="h6 fw-bold">Organizations &amp; roles</h2>
        <?php if ($memberships === []): ?>
            <p class="small text-muted">Not a member of any organization.</p>
        <?php else: ?>
            <ul class="list-unstyled small mb-3">
                <?php foreach ($memberships as $m): ?>
                    <li class="py-1 border-bottom"><strong><?= e((string) $m['org_name']) ?></strong> — <?= e((string) $m['role_name']) ?> <span class="text-muted">(<?= e((string) $m['status']) ?>)</span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form method="post" action="/platform/admin/users/<?= e($uuid) ?>/role" class="row g-2">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-12">
                <label class="form-label small mb-1" for="roleOrg">Organization</label>
                <select id="roleOrg" name="organization_uuid" class="form-select hk-tap" required>
                    <option value="">Choose…</option>
                    <?php foreach ($orgs as $o): ?><option value="<?= e((string) $o['uuid']) ?>"><?= e((string) $o['name']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label small mb-1" for="roleSlug">Role (Admin = Organizer Admin)</label>
                <select id="roleSlug" name="role" class="form-select hk-tap" required>
                    <?php foreach ($roles as $r): ?><option value="<?= e((string) $r['slug']) ?>"<?= $r['slug'] === 'org_admin' ? ' selected' : '' ?>><?= e((string) $r['name']) ?></option><?php endforeach; ?>
                    <option value="remove">— Remove from organization —</option>
                </select>
            </div>
            <div class="col-12 d-grid"><button class="btn btn-dark hk-tap">Apply role / भूमिका लागू करें</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
</div>
