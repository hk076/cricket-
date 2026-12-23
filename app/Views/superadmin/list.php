<?php
/**
 * @var string $entity
 * @var array<string, mixed> $cfg
 * @var array<int, array<string, mixed>> $rows
 * @var string $q
 * @var string $orgUuid
 * @var array<int, array<string, mixed>> $orgs
 * @var int $selfId
 */
$csrf = \App\Core\Session::csrfToken();
$fmt = static function (string $col, mixed $v): string {
    if ($v === null || $v === '') {
        return '—';
    }
    if (in_array($col, ['is_super_admin', 'is_active', 'is_primary'], true)) {
        return ((int) $v) === 1 ? 'Yes' : 'No';
    }
    $str = (string) $v;
    return preg_match('/^[a-z_]+$/', $str) ? ucfirst(str_replace('_', ' ', $str)) : $str;
};
$statusClass = static fn (string $s): string => match ($s) {
    'active', 'live', 'completed', 'registration' => 'text-bg-success',
    'suspended', 'archived', 'abandoned' => 'text-bg-secondary',
    'draft', 'pending', 'invited', 'scheduled', 'inactive' => 'text-bg-warning',
    default => 'text-bg-light',
};
$deleteNote = [
    'organizations' => 'This removes the organization and ALL its tournaments, teams, players, venues, matches and scores.',
    'tournaments'   => 'This removes the tournament with all its matches, scores, points table and registrations.',
    'teams'         => 'This removes the team, its squad links and every match it played (with scores).',
    'players'       => 'This removes the player from all squads. Players with ball-by-ball history cannot be deleted.',
    'venues'        => 'Matches at this venue will show "Venue TBD".',
    'matches'       => 'This removes the match with all innings, balls and stats. Points table is recalculated.',
    'users'         => 'This removes the login and all organization memberships.',
    'scorers'       => 'This removes the official/scorer assignment from the match.',
    'streams'       => 'This removes the stream link and its overlay.',
][$entity] ?? 'This cannot be undone.';
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="h4 fw-bold mb-0"><?= e((string) $cfg['label']) ?> <small class="text-muted fw-normal">/ <?= e((string) ($cfg['label_hi'] ?? '')) ?></small></h1>
    <span class="text-muted small"><?= count($rows) ?> shown (newest first, max 200)</span>
</div>

<form method="get" action="/platform/admin/<?= e($entity) ?>" class="hk-card p-2 p-md-3 mb-3 row g-2 align-items-end mx-0">
    <div class="col-12 col-md-5">
        <label class="form-label small mb-1" for="saQ">Search / खोजें</label>
        <input id="saQ" type="search" name="q" value="<?= e($q) ?>" class="form-control hk-tap" placeholder="Name, email, city…">
    </div>
    <?php if ($entity !== 'organizations'): ?>
    <div class="col-12 col-md-4">
        <label class="form-label small mb-1" for="saOrg">Organization</label>
        <select id="saOrg" name="org" class="form-select hk-tap">
            <option value="">All organizations</option>
            <?php foreach ($orgs as $o): ?>
                <option value="<?= e((string) $o['uuid']) ?>"<?= $orgUuid === (string) $o['uuid'] ? ' selected' : '' ?>><?= e((string) $o['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php endif; ?>
    <div class="col-12 col-md-3 d-grid">
        <button class="btn btn-dark hk-tap" type="submit">Filter</button>
    </div>
</form>

<?php if ($rows === []): ?>
    <div class="hk-card p-4 text-center text-muted">Nothing here yet. / अभी कुछ नहीं है।</div>
<?php else: ?>
<div class="hk-sa-list">
    <?php foreach ($rows as $r): ?>
        <?php
            $uuid = (string) $r['uuid'];
            $title = (string) ($r[$cfg['title_col']] ?? '') ?: ('#' . (int) $r['id']);
            $isSelf = $entity === 'users' && (int) $r['id'] === $selfId;
        ?>
        <article class="hk-sa-row">
            <div class="hk-sa-row-main">
                <div class="fw-bold text-break"><?= e($title) ?><?= $isSelf ? ' <span class="badge text-bg-info">You</span>' : '' ?></div>
                <dl class="hk-sa-meta">
                    <?php foreach ($cfg['list'] as $col => $label): ?>
                        <?php if ($col === $cfg['title_col']) { continue; } ?>
                        <div>
                            <dt><?= e((string) $label) ?></dt>
                            <dd>
                                <?php if ($col === 'status'): ?>
                                    <span class="badge <?= $statusClass((string) $r[$col]) ?>"><?= e($fmt($col, $r[$col] ?? null)) ?></span>
                                <?php else: ?>
                                    <?= e($fmt($col, $r[$col] ?? null)) ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>
            <div class="hk-sa-row-actions">
                <a href="/platform/admin/<?= e($entity) ?>/<?= e($uuid) ?>/edit" class="btn btn-outline-primary hk-tap">Edit</a>
                <?php if (!empty($cfg['public_url'])): ?>
                    <a href="<?= e(str_replace('{uuid}', $uuid, (string) $cfg['public_url'])) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary hk-tap">View</a>
                <?php endif; ?>
                <?php if (!$isSelf): ?>
                <form method="post" action="/platform/admin/<?= e($entity) ?>/<?= e($uuid) ?>/delete" class="m-0"
                      data-confirm="Delete &quot;<?= e($title) ?>&quot; permanently? <?= e($deleteNote) ?>">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="confirm_text" value="">
                    <button type="submit" class="btn btn-outline-danger hk-tap">Delete</button>
                </form>
                <?php endif; ?>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>
