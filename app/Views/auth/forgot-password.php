<?php
/**
 * Forgot Password Page
 * @var string|null $devResetUrl
 */
$csrf = \App\Core\Session::csrfToken();
$safeDevUrl = ($devResetUrl !== null && preg_match('#^https?://#i', $devResetUrl)) ? $devResetUrl : null;
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="hk-card p-4 p-md-5">
            <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Forgot Password</h1>
            <p class="text-muted small mb-4">Enter your registered email address and we will send a single-use reset link valid for 30 minutes.</p>

            <?php if ($safeDevUrl !== null): ?>
                <div class="alert alert-warning small">
                    <strong>Local Dev Preview Only:</strong> Outbound mail is disabled.
                    <a href="<?= e($safeDevUrl) ?>" class="d-block mt-1 text-break">Open Password Reset Link</a>
                </div>
            <?php endif; ?>

            <form method="post" action="/forgot-password" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-4">
                    <label for="email" class="form-label fw-semibold">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" required maxlength="191" autocomplete="email" autofocus>
                </div>

                <button type="submit" class="btn hk-btn-accent w-100 py-2">Send Reset Link</button>
            </form>

            <div class="text-center small text-muted mt-4">
                <a href="/login" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">Back to Sign In</a>
            </div>
        </div>
    </div>
</div>
