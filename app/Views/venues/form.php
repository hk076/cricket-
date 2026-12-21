<?php
/**
 * Phase 7 — Venue Create/Edit Form View
 * @var string $mode
 * @var string $formAction
 * @var array<string, mixed> $venue
 * @var array<string, string> $statuses
 * @var array<string, string[]> $errors
 */
$csrfToken = \App\Core\Session::csrfToken();
$err = static fn (string $field): string => isset($errors[$field][0]) ? (string) $errors[$field][0] : '';
?>
<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);"><?= $mode === 'edit' ? 'Edit Venue' : 'Add Venue' ?></h1>
        <p class="small text-muted mb-0">Ground details are scoped strictly to your organization.</p>
    </div>
    <a href="/venues" class="btn btn-outline-secondary btn-sm">&larr; Back to Venues</a>
</div>

<section class="hk-card p-3 p-md-4" style="max-width: 780px;">
    <form method="post" action="<?= e($formAction) ?>" novalidate>
        <input type="hidden" name="_csrf_token" value="<?= e($csrfToken) ?>">
        <div class="row g-3">
            <div class="col-12 col-md-8">
                <label for="venueName" class="form-label small fw-semibold">Venue / Ground Name <span class="text-danger">*</span></label>
                <input type="text" id="venueName" name="name" value="<?= e((string) ($venue['name'] ?? '')) ?>" maxlength="150" class="form-control<?= $err('name') ? ' is-invalid' : '' ?>" required>
                <?php if ($err('name')): ?><div class="invalid-feedback"><?= e($err('name')) ?></div><?php endif; ?>
            </div>
            <div class="col-12 col-md-4">
                <label for="venueStatus" class="form-label small fw-semibold">Status</label>
                <select id="venueStatus" name="status" class="form-select">
                    <?php foreach ($statuses as $k => $lbl): ?>
                        <option value="<?= e($k) ?>"<?= ((string) ($venue['status'] ?? 'active')) === $k ? ' selected' : '' ?>><?= e($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label for="venueCity" class="form-label small fw-semibold">City / Village</label>
                <input type="text" id="venueCity" name="city" value="<?= e((string) ($venue['city'] ?? '')) ?>" maxlength="100" class="form-control">
            </div>
            <div class="col-12 col-md-4">
                <label for="venueState" class="form-label small fw-semibold">State</label>
                <input type="text" id="venueState" name="state" value="<?= e((string) ($venue['state'] ?? '')) ?>" maxlength="100" class="form-control">
            </div>
            <div class="col-12 col-md-4">
                <label for="venueCountry" class="form-label small fw-semibold">Country</label>
                <input type="text" id="venueCountry" name="country" value="<?= e((string) ($venue['country'] ?? 'India')) ?>" maxlength="80" class="form-control">
            </div>
            <div class="col-12 col-md-6">
                <label for="venuePitch" class="form-label small fw-semibold">Pitch Type</label>
                <input type="text" id="venuePitch" name="pitch_type" value="<?= e((string) ($venue['pitch_type'] ?? '')) ?>" maxlength="60" class="form-control" placeholder="e.g. Turf, Matting, Cement">
            </div>
            <div class="col-12 col-md-6">
                <label for="venueCapacity" class="form-label small fw-semibold">Spectator Capacity</label>
                <input type="number" id="venueCapacity" name="capacity" value="<?= e((string) ($venue['capacity'] ?? '')) ?>" min="0" max="250000" class="form-control<?= $err('capacity') ? ' is-invalid' : '' ?>">
                <?php if ($err('capacity')): ?><div class="invalid-feedback"><?= e($err('capacity')) ?></div><?php endif; ?>
            </div>
            <div class="col-12">
                <label for="venueAddress" class="form-label small fw-semibold">Address / Landmark</label>
                <input type="text" id="venueAddress" name="address" value="<?= e((string) ($venue['address'] ?? '')) ?>" maxlength="255" class="form-control">
            </div>
        </div>
        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn hk-btn-accent px-4"><?= $mode === 'edit' ? 'Save Changes' : 'Create Venue' ?></button>
            <a href="/venues" class="btn btn-outline-secondary">Cancel</a>
        </div>
    </form>
</section>
