<?php
/**
 * Phase 7 — Monthly Fixture Calendar View (display timezone, IST)
 * @var string $month
 * @var string $monthLabel
 * @var string $prevMonth
 * @var string $nextMonth
 * @var int $daysInMonth
 * @var int $startWeekday
 * @var array<string, array<int, array<string, mixed>>> $byDay
 * @var int $totalMatches
 * @var array<int, array<string, mixed>> $tournaments
 * @var string $selectedTourn
 */
$tQuery = $selectedTourn !== '' ? '&tournament=' . rawurlencode($selectedTourn) : '';
$weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">Fixture Calendar</h1>
        <p class="small text-muted mb-0"><?= e($monthLabel) ?> (<?= e(app_tz_label()) ?>) &middot; <?= (int) $totalMatches ?> scheduled match(es).</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="/fixtures" class="btn btn-outline-secondary btn-sm">Fixture List</a>
        <a href="/matches" class="btn btn-outline-secondary btn-sm">Matches</a>
    </div>
</div>

<section class="hk-card p-3 p-md-4">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-3">
        <div class="btn-group btn-group-sm" role="group" aria-label="Month navigation">
            <a href="/fixtures/calendar?month=<?= e($prevMonth) ?><?= $tQuery ?>" class="btn btn-outline-secondary">&larr; Prev</a>
            <span class="btn hk-btn-primary disabled"><?= e($monthLabel) ?></span>
            <a href="/fixtures/calendar?month=<?= e($nextMonth) ?><?= $tQuery ?>" class="btn btn-outline-secondary">Next &rarr;</a>
        </div>
        <form method="get" action="/fixtures/calendar" class="d-flex gap-2">
            <input type="hidden" name="month" value="<?= e($month) ?>">
            <select name="tournament" class="form-select form-select-sm" style="min-width: 200px;">
                <option value="">All Tournaments</option>
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= e((string) $t['uuid']) ?>"<?= $selectedTourn === (string) $t['uuid'] ? ' selected' : '' ?>><?= e((string) $t['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn hk-btn-primary btn-sm">Filter</button>
        </form>
    </div>

    <div class="hk-calendar-grid">
        <?php foreach ($weekdays as $wd): ?>
            <div class="hk-calendar-head"><?= e($wd) ?></div>
        <?php endforeach; ?>

        <?php for ($blank = 0; $blank < $startWeekday; $blank++): ?>
            <div class="hk-calendar-cell hk-calendar-cell-empty"></div>
        <?php endfor; ?>

        <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
            <?php
                $dateKey = sprintf('%s-%02d', $month, $day);
                $events = $byDay[$dateKey] ?? [];
            ?>
            <div class="hk-calendar-cell">
                <div class="hk-calendar-day"><?= $day ?></div>
                <?php foreach ($events as $ev): ?>
                    <a href="/matches/<?= e((string) $ev['uuid']) ?>" class="hk-calendar-event" title="<?= e((string) $ev['team_a_name'] . ' vs ' . (string) $ev['team_b_name']) ?>">
                        <div class="fw-bold"><?= e((string) $ev['team_a_short']) ?> vs <?= e((string) $ev['team_b_short']) ?></div>
                        <div class="hk-mono text-muted"><?= e(utc_to_local((string) $ev['scheduled_at_utc'], 'h:i A')) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endfor; ?>
    </div>
</section>
