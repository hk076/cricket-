<?php
/**
 * Reset Password Page
 * @var string                  $token
 * @var array<string, string[]> $errors
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="hk-card p-4 p-md-5">
            <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Set a New Password</h1>
            <p class="text-muted small mb-4">Choose a strong new password. All existing signed-in sessions will be revoked after reset.</p>

            <form method="post" action="/reset-password" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">

                <div class="mb-3">
                    <label for="password" class="form-label fw-semibold">New Password</label>
                    <input type="password" id="password" name="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                           required minlength="8" maxlength="128" autocomplete="new-password" autofocus>
                    <?php if (isset($errors['password'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['password'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <label for="password_confirmation" class="form-label fw-semibold">Confirm New Password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation"
                           class="form-control<?= isset($errors['password_confirmation']) ? ' is-invalid' : '' ?>"
                           required minlength="8" maxlength="128" autocomplete="new-password">
                    <?php if (isset($errors['password_confirmation'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['password_confirmation'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn hk-btn-accent w-100 py-2">Reset Password</button>
            </form>

            <div class="text-center small text-muted mt-4">
                <a href="/login" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">Back to Sign In</a>
            </div>
        </div>
    </div>
</div>
