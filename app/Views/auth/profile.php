<?php
/**
 * User Profile, Password Change, Active Sessions & Login History Page
 * @var array<string, mixed>              $user
 * @var array<int, array<string, mixed>>  $sessions
 * @var array<int, array<string, mixed>>  $loginHistory
 */
$csrf = \App\Core\Session::csrfToken();
$verified = !empty($user['email_verified_at']);
?>
<div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">My Profile</h1>
        <p class="text-muted small mb-0">Manage your personal details, password, active devices, and sign-in history.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <span class="small fw-semibold px-3 py-1 rounded border bg-white">
            Account Status: <?= e(ucfirst((string) $user['status'])) ?>
        </span>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Profile Form -->
    <div class="col-lg-6">
        <div class="hk-card p-4 h-100">
            <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Account Details</h2>
            <form method="post" action="/profile" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-3">
                    <label for="full_name" class="form-label fw-semibold">Full Name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control"
                           value="<?= e((string) $user['full_name']) ?>" required maxlength="150">
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold">Email Address</label>
                    <div class="form-control bg-light d-flex justify-content-between align-items-center">
                        <span><?= e((string) $user['email']) ?></span>
                        <span class="small fw-semibold <?= $verified ? 'text-success' : 'text-warning' ?>">
                            <?= $verified ? 'Verified' : 'Unverified' ?>
                        </span>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="phone" class="form-label fw-semibold">Phone</label>
                    <input type="tel" id="phone" name="phone" class="form-control"
                           value="<?= e((string) ($user['phone'] ?? '')) ?>" maxlength="30">
                </div>

                <button type="submit" class="btn hk-btn-accent px-4">Save Changes</button>
            </form>

            <?php if (!$verified): ?>
                <form method="post" action="/verify-email/resend" class="mt-3 pt-3 border-top">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Resend Verification Email</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Change Password Form -->
    <div class="col-lg-6">
        <div class="hk-card p-4 h-100">
            <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Change Password</h2>
            <form method="post" action="/profile/password" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-3">
                    <label for="current_password" class="form-label fw-semibold">Current Password</label>
                    <input type="password" id="current_password" name="current_password" class="form-control"
                           required autocomplete="current-password">
                </div>

                <div class="mb-3">
                    <label for="new_password" class="form-label fw-semibold">New Password</label>
                    <input type="password" id="new_password" name="new_password" class="form-control"
                           required minlength="8" maxlength="128" autocomplete="new-password">
                </div>

                <div class="mb-4">
                    <label for="new_password_confirmation" class="form-label fw-semibold">Confirm New Password</label>
                    <input type="password" id="new_password_confirmation" name="new_password_confirmation" class="form-control"
                           required minlength="8" maxlength="128" autocomplete="new-password">
                </div>

                <button type="submit" class="btn btn-primary px-4" style="background-color: var(--hk-primary); border-color: var(--hk-primary);">
                    Update Password
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Active Sessions -->
<div class="hk-card p-4 mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2 mb-3">
        <h2 class="h5 fw-bold mb-0" style="color: var(--hk-primary);">Active Sessions</h2>
        <form method="post" action="/profile/sessions/revoke-others" onsubmit="return confirm('Sign out all other devices?');">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <button type="submit" class="btn btn-outline-danger btn-sm">Sign Out Other Devices</button>
        </form>
    </div>

    <?php if ($sessions === []): ?>
        <p class="text-muted small mb-0">No active sessions recorded.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table hk-table table-bordered align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Device</th>
                        <th>IP Address</th>
                        <th>Last Active (<?= e(app_tz_label()) ?>)</th>
                        <th>Expires (<?= e(app_tz_label()) ?>)</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sessions as $s): ?>
                        <tr>
                            <td>
                                <?= e((string) ($s['device_label'] ?? 'Browser')) ?>
                                <?php if ((int) ($s['is_current'] ?? 0) === 1): ?>
                                    <span class="fw-semibold text-success ms-1">(Current)</span>
                                <?php endif; ?>
                            </td>
                            <td class="hk-mono"><?= e((string) ($s['ip_address'] ?? '-')) ?></td>
                            <td><?= e(utc_to_local((string) $s['last_activity_at'], 'd M Y, h:i A', false)) ?></td>
                            <td><?= e(utc_to_local((string) $s['expires_at'], 'd M Y, h:i A', false)) ?></td>
                            <td class="text-end">
                                <?php if ((int) ($s['is_current'] ?? 0) !== 1): ?>
                                    <form method="post" action="/profile/sessions/revoke" class="d-inline">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="session_uuid" value="<?= e((string) $s['uuid']) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Revoke</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted">Active</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Login History -->
<div class="hk-card p-4">
    <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Recent Login History</h2>
    <?php if ($loginHistory === []): ?>
        <p class="text-muted small mb-0">No login events recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table hk-table table-bordered align-middle mb-0 small">
                <thead>
                    <tr>
                        <th>Date / Time (<?= e(app_tz_label()) ?>)</th>
                        <th>Result</th>
                        <th>IP Address</th>
                        <th>Detail</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($loginHistory as $entry): ?>
                        <tr>
                            <td><?= e(utc_to_local((string) $entry['created_at'], 'd M Y, h:i A', false)) ?></td>
                            <td class="fw-semibold <?= (int) $entry['succeeded'] === 1 ? 'text-success' : 'text-danger' ?>">
                                <?= (int) $entry['succeeded'] === 1 ? 'Succeeded' : 'Failed' ?>
                            </td>
                            <td class="hk-mono"><?= e((string) ($entry['ip_address'] ?? '-')) ?></td>
                            <td><?= e((string) ($entry['failure_reason'] ?? 'Signed in')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
