<?php
/**
 * Member Management, Invitations & Role Assignment
 * @var array<string, mixed>              $org
 * @var array<int, array<string, mixed>>  $members
 * @var array<int, array<string, mixed>>  $invitations
 * @var array<int, array<string, mixed>>  $roles
 * @var bool                              $canInvite
 * @var bool                              $canManage
 * @var string|null                       $devInviteUrl
 */
$csrf = \App\Core\Session::csrfToken();
$safeInviteUrl = ($devInviteUrl !== null && preg_match('#^https?://#i', $devInviteUrl)) ? $devInviteUrl : null;
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">Members &amp; Roles</h1>
        <p class="text-muted small mb-0">Workspace: <strong><?= e((string) $org['name']) ?></strong></p>
    </div>
    <a href="/organization/settings" class="btn btn-outline-secondary btn-sm px-3">Organization Settings</a>
</div>

<?php if ($safeInviteUrl !== null): ?>
    <div class="alert alert-warning small">
        <strong>Local Dev Preview Only:</strong> Outbound mail is disabled.
        <a href="<?= e($safeInviteUrl) ?>" class="d-block mt-1 text-break">Open Invitation Acceptance Link</a>
    </div>
<?php endif; ?>

<?php if ($canInvite): ?>
    <div class="hk-card p-4 mb-4">
        <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Invite User</h2>
        <form method="post" action="/organization/members/invite" class="row g-3 align-items-end">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <div class="col-md-5">
                <label for="invite_email" class="form-label fw-semibold small">Email Address</label>
                <input type="email" id="invite_email" name="email" class="form-control" required maxlength="191" placeholder="scorer@example.com">
            </div>
            <div class="col-md-4">
                <label for="invite_role" class="form-label fw-semibold small">Organization Role</label>
                <select id="invite_role" name="role_slug" class="form-select" required>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= e((string) $r['slug']) ?>"><?= e((string) $r['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn hk-btn-accent w-100">Send Invitation</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="hk-card p-4 mb-4">
    <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Active Members</h2>
    <div class="table-responsive">
        <table class="table hk-table table-bordered align-middle mb-0 small">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Status</th>
                    <?php if ($canManage): ?>
                        <th class="text-end">Actions</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($members as $m): ?>
                    <tr>
                        <td class="fw-semibold"><?= e((string) $m['full_name']) ?></td>
                        <td><?= e((string) $m['email']) ?></td>
                        <td>
                            <?php if ($canManage): ?>
                                <form method="post" action="/organization/members/role" class="d-flex gap-2 align-items-center">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="member_uuid" value="<?= e((string) $m['member_uuid']) ?>">
                                    <select name="role_slug" class="form-select form-select-sm" style="min-width: 170px;">
                                        <?php foreach ($roles as $r): ?>
                                            <option value="<?= e((string) $r['slug']) ?>"<?= (string) $m['role_slug'] === (string) $r['slug'] ? ' selected' : '' ?>>
                                                <?= e((string) $r['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="submit" class="btn btn-outline-primary btn-sm">Update</button>
                                </form>
                            <?php else: ?>
                                <?= e((string) $m['role_name']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e(ucfirst((string) $m['member_status'])) ?></td>
                        <?php if ($canManage): ?>
                            <td class="text-end">
                                <form method="post" action="/organization/members/remove" class="d-inline" onsubmit="return confirm('Remove this member from the organization?');">
                                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="member_uuid" value="<?= e((string) $m['member_uuid']) ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Remove</button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if ($invitations !== []): ?>
    <div class="hk-card p-4">
        <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Pending Invitations</h2>
        <div class="table-responsive">
            <table class="table hk-table table-bordered align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Expires (<?= e(app_tz_label()) ?>)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invitations as $inv): ?>
                        <tr>
                            <td><?= e((string) $inv['email']) ?></td>
                            <td><?= e((string) $inv['role_name']) ?></td>
                            <td><?= e(utc_to_local((string) $inv['expires_at'], 'd M Y, h:i A', false)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
