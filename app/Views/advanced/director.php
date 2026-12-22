<?php
/**
 * Admin — OBS Broadcast Director Remote Control & YouTube Highlights Chapters Log
 * @var array<int, array<string, mixed>> $matches
 * @var array<string, mixed>|null $selected
 * @var array<string, mixed>|null $state
 * @var array<int, array<string, mixed>> $highlights
 * @var array<int, array<string, mixed>> $sponsors
 */
$csrf = \App\Core\Session::csrfToken();
$activeSlate = (string) ($state['active_slate'] ?? 'scorebar');
$slates = [
    'scorebar'    => 'Scorebar (Live)',
    'toss'        => 'Toss Decision Slate',
    'playing_xi'  => 'Playing XI Slate',
    'partnership' => 'Partnership Card',
    'bowler'      => 'Bowler Figures Card',
    'sponsor'     => 'Sponsor Full Slate',
    'hidden'      => 'Hide All Overlays',
];
$fmtOffset = static function (int $sec): string {
    $h = intdiv($sec, 3600);
    $m = intdiv($sec % 3600, 60);
    $s = $sec % 60;
    return $h > 0 ? sprintf('%02d:%02d:%02d', $h, $m, $s) : sprintf('%02d:%02d', $m, $s);
};
$ytChapters = '';
foreach ($highlights as $hl) {
    $ytChapters .= $fmtOffset((int) $hl['video_offset_seconds']) . ' ' . (string) $hl['title'] . "\n";
}
?>
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2 mb-4">
    <div>
        <div class="small text-uppercase fw-semibold hk-brand-accent mb-1">Broadcast Control Room</div>
        <h1 class="h4 fw-bold mb-1" style="color: var(--hk-primary);">OBS Director Remote &amp; YouTube Highlights</h1>
        <p class="small text-muted mb-0">Switch live OBS broadcast slates in 1 click and auto-build timestamped YouTube chapter highlights.</p>
    </div>
    <a href="/streaming" class="btn btn-outline-secondary btn-sm">Streaming &amp; Tokens</a>
</div>

<?php if ($selected === null): ?>
    <div class="hk-card p-4 text-center small text-muted">Schedule a match first to open the broadcast director console.</div>
<?php else: ?>
    <form method="get" action="/director" class="hk-card p-3 mb-4 d-flex flex-wrap align-items-center gap-2">
        <label class="small fw-semibold mb-0" for="dirMatch">Live Match:</label>
        <select id="dirMatch" name="match" class="form-select form-select-sm w-auto" style="min-width:260px;">
            <?php foreach ($matches as $m): ?>
                <option value="<?= e((string) $m['uuid']) ?>" <?= (string) $m['uuid'] === (string) $selected['uuid'] ? 'selected' : '' ?>>
                    <?= e((string) $m['team_a_short']) ?> vs <?= e((string) $m['team_b_short']) ?> (<?= e((string) $m['tournament_name']) ?>) — <?= e(ucfirst((string) $m['status'])) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn hk-btn-primary btn-sm">Switch</button>
    </form>

    <div class="row g-4">
        <!-- Remote Slate Buttons -->
        <div class="col-12 col-lg-5">
            <section class="hk-card p-4">
                <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Active OBS Broadcast Slate</h2>
                <div class="d-grid gap-2">
                    <?php foreach ($slates as $key => $label): ?>
                        <form method="post" action="/director/slate" class="m-0">
                            <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                            <input type="hidden" name="match_uuid" value="<?= e((string) $selected['uuid']) ?>">
                            <input type="hidden" name="active_slate" value="<?= e($key) ?>">
                            <input type="hidden" name="show_sponsor_strip" value="<?= !empty($state['show_sponsor_strip']) ? '1' : '0' ?>">
                            <button type="submit" class="btn w-100 text-start py-2 <?= $activeSlate === $key ? 'hk-btn-accent' : 'btn-outline-secondary' ?>">
                                <?= $activeSlate === $key ? '&#9679; ON AIR — ' : '' ?><?= e($label) ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
                <div class="small text-muted mt-3">Active sponsors rotating on OBS: <strong><?= count($sponsors) ?></strong> (<a href="/finances">manage</a>)</div>
            </section>
        </div>

        <!-- Auto YouTube Highlights Log -->
        <div class="col-12 col-lg-7">
            <section class="hk-card p-4 mb-4">
                <h2 class="h6 fw-bold mb-3" style="color: var(--hk-primary);">Log Highlight Timestamp (4 / 6 / Wicket)</h2>
                <form method="post" action="/director/highlights" class="row g-2">
                    <input type="hidden" name="_csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="match_uuid" value="<?= e((string) $selected['uuid']) ?>">
                    <div class="col-6 col-sm-3">
                        <select name="event_kind" class="form-select form-select-sm">
                            <option value="six">SIX (+6)</option>
                            <option value="four">FOUR (+4)</option>
                            <option value="wicket">WICKET</option>
                            <option value="milestone">Milestone</option>
                            <option value="custom">Custom</option>
                        </select>
                    </div>
                    <div class="col-6 col-sm-3">
                        <input type="text" name="over_label" class="form-control form-control-sm" placeholder="Over (16.4)">
                    </div>
                    <div class="col-12 col-sm-6">
                        <input type="number" name="video_offset_seconds" class="form-control form-control-sm" min="0" value="0" placeholder="Video second offset">
                    </div>
                    <div class="col-12 col-sm-9">
                        <input type="text" name="title" class="form-control form-control-sm" placeholder="e.g. Huge SIX by R. Sharma over long-on!" required>
                    </div>
                    <div class="col-12 col-sm-3">
                        <button type="submit" class="btn hk-btn-primary btn-sm w-100">Add Mark</button>
                    </div>
                </form>
            </section>

            <section class="hk-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h6 fw-bold mb-0" style="color: var(--hk-primary);">YouTube Chapters Output</h2>
                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" data-copy-text-target="ytChaptersBox">Copy Chapters</button>
                </div>
                <textarea id="ytChaptersBox" class="form-control hk-mono small" rows="6" readonly placeholder="Added highlights appear here as 00:00 YouTube chapters..."><?= e(trim($ytChapters)) ?></textarea>
            </section>
        </div>
    </div>
<?php endif; ?>
