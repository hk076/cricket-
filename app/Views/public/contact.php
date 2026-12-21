<?php
/**
 * Phase 10 — Public Contact Page (CSRF protected, rate-limited, server-validated)
 * @var string $developer
 * @var string $founder
 * @var string $tagline
 * @var array<string, string> $errors
 * @var array<string, string> $old
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="row g-4">
    <div class="col-12 col-lg-5">
        <div class="hk-card p-4 h-100">
            <div class="small text-uppercase fw-semibold hk-brand-accent mb-1"><?= e($tagline) ?></div>
            <h1 class="h3 fw-bold mb-3" style="color: var(--hk-primary);">Contact Us</h1>
            <p class="small text-muted mb-4">
                Want to host your cricket tournament on our platform, request onboarding support, or report a technical issue? Send us a message and our team will respond.
            </p>
            <div class="small">
                <div class="mb-2"><strong>Organization:</strong> <?= e($developer) ?></div>
                <div class="mb-2"><strong>Founder:</strong> <?= e($founder) ?></div>
                <div><strong>Platform:</strong> Multi-Tenant Cricket Tournament SaaS</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-7">
        <div class="hk-card p-4">
            <h2 class="h5 fw-bold mb-3" style="color: var(--hk-primary);">Send an Inquiry</h2>
            <form method="post" action="/contact" novalidate>
                <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="contact-name">Your Name</label>
                        <input type="text" id="contact-name" name="name" maxlength="100" required
                               value="<?= e((string) ($old['name'] ?? '')) ?>"
                               class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['name'])): ?>
                            <div class="invalid-feedback"><?= e($errors['name']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="contact-email">Email Address</label>
                        <input type="email" id="contact-email" name="email" maxlength="191" required
                               value="<?= e((string) ($old['email'] ?? '')) ?>"
                               class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['email'])): ?>
                            <div class="invalid-feedback"><?= e($errors['email']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="contact-subject">Subject</label>
                        <input type="text" id="contact-subject" name="subject" maxlength="120" required
                               value="<?= e((string) ($old['subject'] ?? '')) ?>"
                               class="form-control <?= isset($errors['subject']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['subject'])): ?>
                            <div class="invalid-feedback"><?= e($errors['subject']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="contact-message">Message</label>
                        <textarea id="contact-message" name="message" rows="5" maxlength="2000" required
                                  class="form-control <?= isset($errors['message']) ? 'is-invalid' : '' ?>"><?= e((string) ($old['message'] ?? '')) ?></textarea>
                        <?php if (isset($errors['message'])): ?>
                            <div class="invalid-feedback"><?= e($errors['message']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn hk-btn-accent px-4">Send Message</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
