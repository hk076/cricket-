<?php
/**
 * Registration Page
 * @var array<string, string[]> $errors
 * @var array<string, string>   $old
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="row justify-content-center">
    <div class="col-md-7 col-lg-5">
        <div class="hk-card p-4 p-md-5">
            <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Create Your Account</h1>
            <p class="text-muted small mb-4">Register your platform identity to manage or score cricket tournaments.</p>

            <form method="post" action="/register" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-3">
                    <label for="full_name" class="form-label fw-semibold">Full Name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control<?= isset($errors['full_name']) ? ' is-invalid' : '' ?>"
                           value="<?= e($old['full_name'] ?? '') ?>" required maxlength="150" autocomplete="name">
                    <?php if (isset($errors['full_name'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['full_name'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>"
                           value="<?= e($old['email'] ?? '') ?>" required maxlength="191" autocomplete="email">
                    <?php if (isset($errors['email'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['email'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="phone" class="form-label fw-semibold">Phone <span class="text-muted fw-normal">(optional)</span></label>
                    <input type="tel" id="phone" name="phone" class="form-control<?= isset($errors['phone']) ? ' is-invalid' : '' ?>"
                           value="<?= e($old['phone'] ?? '') ?>" maxlength="30" autocomplete="tel">
                    <?php if (isset($errors['phone'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['phone'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label fw-semibold">Password</label>
                    <input type="password" id="password" name="password" class="form-control<?= isset($errors['password']) ? ' is-invalid' : '' ?>"
                           required minlength="8" maxlength="128" autocomplete="new-password">
                    <div class="form-text">Minimum 8 characters.</div>
                    <?php if (isset($errors['password'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['password'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <div class="mb-4">
                    <label for="password_confirmation" class="form-label fw-semibold">Confirm Password</label>
                    <input type="password" id="password_confirmation" name="password_confirmation"
                           class="form-control<?= isset($errors['password_confirmation']) ? ' is-invalid' : '' ?>"
                           required minlength="8" maxlength="128" autocomplete="new-password">
                    <?php if (isset($errors['password_confirmation'][0])): ?>
                        <div class="invalid-feedback"><?= e($errors['password_confirmation'][0]) ?></div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn hk-btn-accent w-100 py-2">Create Account</button>
            </form>

            <div class="text-center small text-muted mt-4">
                Already have an account? <a href="/login" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">Sign in</a>
            </div>
        </div>
    </div>
</div>
