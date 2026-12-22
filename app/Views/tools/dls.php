<?php
/**
 * Rain / DLS-Inspired Revised Target Calculator
 * @var array<string, int|float> $inputs
 * @var array<string, mixed> $calc
 */
?>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <span class="badge bg-primary-subtle text-primary mb-1">MATCH DAY TOOL</span>
        <h1 class="h3 fw-bold mb-1" style="color: var(--hk-primary);">Rain / DLS Target Calculator</h1>
        <p class="small text-muted mb-0">Instantly calculate par score and revised target when overs are reduced due to rain or bad light.</p>
    </div>
    <a href="/3d-stadium" class="btn btn-outline-dark btn-sm">3D Match Center &rarr;</a>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-5">
        <form method="get" action="/tools/dls" class="hk-card p-4 d-flex flex-column gap-3">
            <div>
                <label class="form-label small fw-semibold" for="dlsScore">Team 1 Final Score</label>
                <input type="number" id="dlsScore" name="score" class="form-control" min="0" max="800" value="<?= (int) $inputs['t1'] ?>" required>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="dlsMaxOv">Scheduled Overs</label>
                    <input type="number" id="dlsMaxOv" name="overs" class="form-control" min="1" max="50" value="<?= (int) $inputs['maxOv'] ?>" required>
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="dlsRevOv">Revised Team 2 Overs</label>
                    <input type="number" id="dlsRevOv" name="revised_overs" class="form-control" min="1" max="50" value="<?= (int) $inputs['revOv'] ?>" required>
                </div>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="dlsBowled">Overs Bowled at Stop</label>
                    <input type="number" step="0.1" id="dlsBowled" name="bowled" class="form-control" min="0" max="50" value="<?= (float) $inputs['bowled'] ?>">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-semibold" for="dlsWkts">Wickets Lost at Stop</label>
                    <input type="number" id="dlsWkts" name="wickets" class="form-control" min="0" max="9" value="<?= (int) $inputs['wkts'] ?>">
                </div>
            </div>
            <details class="border rounded-3 p-2 bg-light">
                <summary class="small fw-bold" style="cursor:pointer;">Advanced: Team 1 Rain Stop / 2nd Rain Stop</summary>
                <div class="row g-2 mt-2 small">
                    <div class="col-12 fw-semibold text-muted">Team 1 Innings Rain Stop</div>
                    <div class="col-4"><input type="number" step="0.5" name="t1_lost" class="form-control form-control-sm" placeholder="Overs lost" value="<?= (float) ($inputs['t1Lost'] ?? 0) ?>"></div>
                    <div class="col-4"><input type="number" step="0.1" name="t1_bowled" class="form-control form-control-sm" placeholder="Ov bowled" value="<?= (float) ($inputs['t1Bowled'] ?? 0) ?>"></div>
                    <div class="col-4"><input type="number" name="t1_wickets" class="form-control form-control-sm" placeholder="Wkts" min="0" max="9" value="<?= (int) ($inputs['t1Wkts'] ?? 0) ?>"></div>
                    <div class="col-12 fw-semibold text-muted mt-1">Team 2 — 2nd Rain Stop</div>
                    <div class="col-4"><input type="number" step="0.5" name="stop2_lost" class="form-control form-control-sm" placeholder="Overs lost" value="<?= (float) ($inputs['s2Lost'] ?? 0) ?>"></div>
                    <div class="col-4"><input type="number" step="0.1" name="stop2_bowled" class="form-control form-control-sm" placeholder="Ov bowled" value="<?= (float) ($inputs['s2Bowled'] ?? 0) ?>"></div>
                    <div class="col-4"><input type="number" name="stop2_wickets" class="form-control form-control-sm" placeholder="Wkts" min="0" max="9" value="<?= (int) ($inputs['s2Wkts'] ?? 0) ?>"></div>
                </div>
            </details>
            <button type="submit" class="btn hk-btn-accent py-2">Calculate Revised Target (DLS v2)</button>
        </form>
    </div>

    <div class="col-12 col-lg-7">
        <div class="hk-pub-scoreboard p-4 text-white h-100 d-flex flex-column justify-content-center">
            <div class="small text-uppercase fw-bold mb-2" style="color:#fb923c;letter-spacing:0.1em;">OFFICIAL REVISED EQUATION</div>
            <div class="row g-3 text-center my-2">
                <div class="col-4">
                    <div class="hk-pub-rate-box p-3">
                        <div class="small text-white-75">Revised Target</div>
                        <div class="display-5 fw-bold" style="color:#fb923c;"><?= (int) $calc['revised_target'] ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="hk-pub-rate-box p-3">
                        <div class="small text-white-75">Par Score</div>
                        <div class="display-5 fw-bold"><?= (int) $calc['par_score'] ?></div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="hk-pub-rate-box p-3">
                        <div class="small text-white-75">Resource Ratio</div>
                        <div class="h2 fw-bold mt-2 mb-0"><?= number_format((float) $calc['r2'], 1) ?>%</div>
                    </div>
                </div>
            </div>
            <div class="small text-white-75 border-top border-light border-opacity-25 pt-3 mt-3">
                <?= e((string) $calc['summary']) ?>
            </div>
        </div>
    </div>
</div>
