<?php
/**
 * Email Verification Page
 * @var array<string, mixed>|null $user
 * @var array<string, mixed>|null $verifiedResult
 * @var string|null               $devVerifyUrl
 */
$csrf = \App\Core\Session::csrfToken();
$safeDevUrl = ($devVerifyUrl !== null && preg_match('#^https?://#i', $devVerifyUrl)) ? $devVerifyUrl : null;
?>
<div class="row justify-content-center">
    <div class="col-md-7 col-lg-5">
        <div class="hk-card p-4 p-md-5 text-center">
            <h1 class="h4 fw-bold mb-2" style="color: var(--hk-primary);">Email Verification</h1>

            <?php if ($verifiedResult !== null && !empty($verifiedResult['ok'])): ?>
                <p class="text-muted mb-4">Your email address is confirmed. You can now sign in and manage your profile.</p>
                <a href="<?= $user !== null ? '/profile' : '/login' ?>" class="btn hk-btn-accent px-4">
                    <?= $user !== null ? 'Go to Profile' : 'Sign In' ?>
                </a>
            <?php else: ?>
                <p class="text-muted small mb-4">
                    Check your inbox for a single-use verification link (valid for 24 hours).
                </p>

                <?php if ($safeDevUrl !== null): ?>
                    <div class="alert alert-warning small text-start">
                        <strong>Local Dev Preview Only:</strong> Outbound mail is disabled.
                        <a href="<?= e($safeDevUrl) ?>" class="d-block mt-1 text-break">Open Email Verification Link</a>
                    </div>
                <?php endif; ?>

                <?php if ($user !== null && empty($user['email_verified_at'])): ?>
                    <form method="post" action="/verify-email/resend">
                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                        <button type="submit" class="btn hk-btn-accent w-100 py-2">Resend Verification Link</button>
                    </form>
                <?php else: ?>
                    <a href="/login" class="btn btn-outline-secondary px-4">Back to Sign In</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
