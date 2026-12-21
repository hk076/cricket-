<?php
/**
 * Accept Organization Invitation Page
 * @var string $token
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="hk-card p-4 p-md-5 text-center">
            <h1 class="h4 fw-bold mb-2" style="color: var(--hk-primary);">Accept Organization Invitation</h1>
            <p class="text-muted small mb-4">Confirm below to join this organization using your signed-in account email.</p>

            <form method="post" action="/organizations/invitations/accept">
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <button type="submit" class="btn hk-btn-accent w-100 py-2">Accept &amp; Join Workspace</button>
            </form>
        </div>
    </div>
</div>
