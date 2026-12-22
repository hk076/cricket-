<?php
/**
 * Admin — Live Fan Polls Manager
 * @var array<int, array<string, mixed>> $polls
 * @var array<int, array<string, mixed>> $matches
 */
$csrf = \App\Core\Session::csrfToken();
?>
<div class="mb-4">
    <div class="small text-uppercase fw-bold hk-brand-accent">Fan Engagement</div>
    <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Live Fan Polls &amp; Predictions</h1>
    <p class="small text-muted mb-0">Create instant match winner or fan trivia polls. Match winner polls also auto-appear on public Match Centers.</p>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <form method="post" action="/polls" class="hk-card p-4 d-flex flex-column gap-2">
            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
            <h2 class="h6 fw-bold mb-2">Create New Poll</h2>
            <select name="match_uuid" class="form-select form-select-sm">
                <option value="">General Poll (Optional Match Link)</option>
                <?php foreach ($matches as $m): ?>
                    <option value="<?= e((string) $m['uuid']) ?>"><?= e((string) $m['team_a_short'] . ' vs ' . $m['team_b_short']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="question" class="form-control form-control-sm" placeholder="e.g. Aaj ka Man of the Match kaun?" required>
            <input type="text" name="option_a" class="form-control form-control-sm" placeholder="Option A" required>
            <input type="text" name="option_b" class="form-control form-control-sm" placeholder="Option B" required>
            <input type="text" name="option_c" class="form-control form-control-sm" placeholder="Option C (Optional)">
            <button type="submit" class="btn hk-btn-accent btn-sm mt-2">Publish Poll</button>
        </form>
    </div>

    <div class="col-12 col-lg-8">
        <section class="hk-card overflow-hidden">
            <div class="px-4 py-3 border-bottom bg-light fw-bold small">All Fan Polls (<?= count($polls) ?>)</div>
            <?php if ($polls === []): ?>
                <div class="p-4 text-center small text-muted">No polls yet. Polls auto-generate when fans open public Match Centers!</div>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($polls as $p):
                        $tot = (int) $p['votes_a'] + (int) $p['votes_b'] + (int) $p['votes_c'];
                    ?>
                        <div class="list-group-item p-3">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <div>
                                    <div class="fw-bold small"><?= e((string) $p['question']) ?></div>
                                    <div class="text-muted" style="font-size:0.74rem;"><?= $tot ?> votes &middot; <?= !empty($p['team_a_short']) ? e((string) $p['team_a_short'] . ' vs ' . $p['team_b_short']) : 'General' ?></div>
                                </div>
                                <div class="d-flex gap-1">
                                    <form method="post" action="/polls/<?= e((string) $p['uuid']) ?>/toggle" class="m-0">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <button type="submit" class="btn btn-sm <?= !empty($p['is_active']) ? 'btn-success' : 'btn-outline-secondary' ?> py-0 px-2"><?= !empty($p['is_active']) ? 'Open' : 'Closed' ?></button>
                                    </form>
                                    <form method="post" action="/polls/<?= e((string) $p['uuid']) ?>/delete" class="m-0">
                                        <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">Del</button>
                                    </form>
                                </div>
                            </div>
                            <div class="small text-muted">
                                <strong><?= e((string) $p['option_a']) ?>:</strong> <?= (int) $p['votes_a'] ?> &nbsp;|&nbsp;
                                <strong><?= e((string) $p['option_b']) ?>:</strong> <?= (int) $p['votes_b'] ?>
                                <?php if (!empty($p['option_c'])): ?> &nbsp;|&nbsp; <strong><?= e((string) $p['option_c']) ?>:</strong> <?= (int) $p['votes_c'] ?><?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
