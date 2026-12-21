<?php
/**
 * Organization Registration Page
 * @var array<string, string[]> $errors
 * @var array<string, mixed>    $old
 */
$csrf = \App\Core\Session::csrfToken();
$commonTimezones = ['Asia/Kolkata', 'UTC', 'Asia/Dubai', 'Europe/London', 'Australia/Sydney', 'America/New_York'];
$selectedTz = (string) ($old['timezone'] ?? 'Asia/Kolkata');
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="hk-card p-4 p-md-5">
            <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Register Organization</h1>
            <p class="text-muted small mb-4">Your organization gets its own isolated workspace. You will be assigned as Organization Owner.</p>

            <form method="post" action="/organizations/create" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-3">
                    <label for="name" class="form-label fw-semibold">Organization Name</label>
                    <input type="text" id="name" name="name" class="form-control<?= isset($errors['name']) ? ' is-invalid' : '' ?>"
                           value="<?= e((string) ($old['name'] ?? '')) ?>" required maxlength="150" placeholder="e.g., Runija Cricket Association">
                    <?php if (isset($errors['name'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['name'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold">Official Email <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="email" id="email" name="email" class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                           value="<?= e((string) ($old['email'] ?? '')) ?>" maxlength="191">
                    <?php if (isset($errors['email'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['email'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="phone" class="form-label fw-semibold">Contact Phone <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="tel" id="phone" name="phone" class="form-control"
                           value="<?= e((string) ($old['phone'] ?? '')) ?>" maxlength="30">
                </div>

                <div class="mb-4">
                    <label for="timezone" class="form-label fw-semibold">Display Timezone</label>
                    <select id="timezone" name="timezone" class="form-select<?= isset($errors['timezone']) ? ' is-invalid' : '' ?>">
                        <?php foreach ($commonTimezones as $tz): ?>
                            <option value="<?= e($tz) ?>"<?= $selectedTz === $tz ? ' selected' : '' ?>><?= e($tz) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Internal timestamps are always stored in UTC.</div>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn hk-btn-accent px-4">Create Organization</button>
                    <a href="/organizations" class="btn btn-outline-secondary px-3">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>
