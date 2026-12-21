<?php
/**
 * Login Page
 * @var array<string, string> $old
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="hk-card p-4 p-md-5">
            <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Sign In</h1>
            <p class="text-muted small mb-4">Access your HK Cricket SaaS account.</p>

            <form method="post" action="/login" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">

                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="<?= e($old['email'] ?? '') ?>" required maxlength="191" autocomplete="email" autofocus>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <label for="password" class="form-label fw-semibold mb-1">Password</label>
                        <a href="/forgot-password" class="small text-decoration-none" style="color: var(--hk-primary);">Forgot password?</a>
                    </div>
                    <input type="password" id="password" name="password" class="form-control"
                           required maxlength="128" autocomplete="current-password">
                </div>

                <button type="submit" class="btn hk-btn-accent w-100 py-2 mt-2">Sign In</button>
            </form>

            <div class="text-center small text-muted mt-4">
                New to the platform? <a href="/register" class="fw-semibold text-decoration-none" style="color: var(--hk-primary);">Create an account</a>
            </div>
        </div>
    </div>
</div>
