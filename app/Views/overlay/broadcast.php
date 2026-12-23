<?php
/**
 * Phase 12 — Standalone 3D OBS Browser Source Broadcast Overlay
 * Zero chrome, zero navbar, safe DOM-only live polling via /api/v1/overlay/{token}.
 *
 * @var array<string, mixed> $payload
 * @var string $token
 * @var string $bg   ('transparent'|'chroma'|'dark')
 * @var string $theme ('navy'|'emerald'|'dark')
 * @var string $mode  ('lower-third'|'corner-bug'|'full-3d')
 */
$live = is_array($payload['live'] ?? null) ? $payload['live'] : [];
$pollMs = (int) ($payload['poll_interval_ms'] ?? 3000);
$striker = $live['striker'] ?? null;
$nonStriker = $live['non_striker'] ?? null;
$bowler = $live['bowler'] ?? null;
$lastSix = is_array($live['last_six'] ?? null) ? $live['last_six'] : [];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>OBS 3D Broadcast Overlay — <?= e((string) ($payload['team_a_short'] ?? '')) ?> vs <?= e((string) ($payload['team_b_short'] ?? '')) ?></title>
    <style>
        :root {
            --ov-primary: <?= $theme === 'emerald' ? '#064e3b' : ($theme === 'dark' ? '#0f172a' : '#0B1F4D') ?>;
            --ov-primary-hi: <?= $theme === 'emerald' ? '#059669' : ($theme === 'dark' ? '#1e293b' : '#1d4ed8') ?>;
            --ov-accent: #FF7A00;
            --ov-gold: #FACC15;
            --ov-red: #DC2626;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body {
            width: 100%;
            height: 100%;
            overflow: hidden;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
            color: #FFFFFF;
            background: <?= $bg === 'chroma' ? '#00B140' : ($bg === 'dark' ? 'radial-gradient(circle at 50% 20%, #102a5c 0%, #050d1f 100%)' : 'transparent') ?>;
        }
        .ov-stage {
            position: relative;
            width: 100%;
            height: 100%;
            perspective: 1400px;
            display: flex;
            flex-direction: column;
            justify-content: <?= $mode === 'corner-bug' ? 'flex-start' : 'flex-end' ?>;
            align-items: <?= $mode === 'corner-bug' ? 'flex-start' : 'center' ?>;
            padding: 28px 34px;
        }
        /* Animated 3D Event Burst Banner (FOUR / SIX / WICKET) */
        .ov-burst {
            position: fixed;
            top: 22%;
            left: 50%;
            transform: translateX(-50%) rotateX(75deg) scale(0.6);
            opacity: 0;
            pointer-events: none;
            padding: 18px 54px;
            border-radius: 18px;
            font-size: clamp(2rem, 5vw, 4.2rem);
            font-weight: 900;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            text-shadow: 0 6px 24px rgba(0, 0, 0, 0.55);
            border: 2px solid rgba(255, 255, 255, 0.5);
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.65);
            transition: transform 0.45s cubic-bezier(0.22, 1.35, 0.36, 1), opacity 0.35s ease;
        }
        .ov-burst.show {
            opacity: 1;
            transform: translateX(-50%) rotateX(0deg) scale(1);
        }
        .ov-burst-six { background: linear-gradient(135deg, #d97706, #facc15, #ea580c); color: #111827; }
        .ov-burst-four { background: linear-gradient(135deg, #047857, #10b981, #065f46); color: #FFFFFF; }
        .ov-burst-wicket { background: linear-gradient(135deg, #991b1b, #ef4444, #7f1d1d); color: #FFFFFF; }

        /* 3D Broadcast Lower-Third Bar */
        .ov-bar {
            width: min(1240px, 100%);
            display: grid;
            grid-template-columns: auto 1.25fr 1fr auto;
            align-items: stretch;
            border-radius: 14px;
            overflow: hidden;
            background: linear-gradient(145deg, rgba(11, 31, 77, 0.96), rgba(6, 17, 45, 0.98));
            border: 1px solid rgba(255, 255, 255, 0.22);
            box-shadow:
                0 20px 44px rgba(0, 0, 0, 0.52),
                0 4px 0 var(--ov-accent),
                inset 0 1px 0 rgba(255, 255, 255, 0.28);
            transform: rotateX(4deg);
            transform-origin: bottom center;
        }
        .ov-theme-emerald .ov-bar { background: linear-gradient(145deg, rgba(6, 78, 59, 0.96), rgba(2, 44, 34, 0.98)); }
        .ov-theme-dark .ov-bar { background: linear-gradient(145deg, rgba(15, 23, 42, 0.96), rgba(2, 6, 23, 0.98)); }
        .ov-score-block {
            background: linear-gradient(160deg, var(--ov-accent), #c2410c);
            padding: 12px 24px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            min-width: 210px;
            box-shadow: inset -6px 0 16px rgba(0, 0, 0, 0.22);
        }
        .ov-team-tag {
            font-size: 0.78rem;
            font-weight: 800;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            opacity: 0.92;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .ov-live-pip {
            width: 9px; height: 9px; border-radius: 50%; background: #FFFFFF;
            box-shadow: 0 0 10px #FFFFFF;
            animation: ovPulse 1.3s ease-in-out infinite;
        }
        .ov-score-main {
            font-size: 2.3rem;
            font-weight: 900;
            line-height: 1.05;
            font-variant-numeric: tabular-nums;
            text-shadow: 0 3px 10px rgba(0, 0, 0, 0.35);
        }
        .ov-overs {
            font-size: 0.92rem;
            font-weight: 700;
            opacity: 0.95;
        }
        .ov-mid {
            padding: 10px 20px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 4px;
            border-right: 1px solid rgba(255, 255, 255, 0.14);
        }
        .ov-batter-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.98rem;
            font-weight: 700;
            gap: 14px;
        }
        .ov-batter-row.is-strike { color: #FDE68A; }
        .ov-meta {
            font-size: 0.74rem;
            color: rgba(255, 255, 255, 0.72);
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }
        .ov-bowler-block {
            padding: 10px 20px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 6px;
            border-right: 1px solid rgba(255, 255, 255, 0.14);
        }
        .ov-balls {
            display: flex;
            gap: 6px;
            align-items: center;
        }
        .ov-ball {
            width: 30px; height: 30px; border-radius: 50%;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 0.72rem; font-weight: 800;
            background: radial-gradient(circle at 30% 30%, #f8fafc, #94a3b8);
            color: #0B1F4D;
            box-shadow: 0 3px 6px rgba(0, 0, 0, 0.45), inset 0 -2px 4px rgba(0, 0, 0, 0.2);
        }
        .ov-ball-b { background: radial-gradient(circle at 30% 30%, #6ee7b7, #059669); color: #FFFFFF; }
        .ov-ball-w { background: radial-gradient(circle at 30% 30%, #fca5a5, #dc2626); color: #FFFFFF; }
        .ov-ball-e { background: radial-gradient(circle at 30% 30%, #fde68a, #d97706); color: #111827; }
        .ov-right {
            padding: 10px 18px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: flex-end;
            gap: 4px;
            min-width: 170px;
            background: rgba(255, 255, 255, 0.05);
        }
        .ov-rate { font-size: 0.85rem; font-weight: 800; font-variant-numeric: tabular-nums; }
        .ov-brand { font-size: 0.66rem; letter-spacing: 0.14em; text-transform: uppercase; opacity: 0.68; }

        /* Corner Bug Compact Mode */
        .ov-corner {
            background: linear-gradient(145deg, rgba(11, 31, 77, 0.94), rgba(6, 17, 45, 0.96));
            border: 1px solid rgba(255, 255, 255, 0.24);
            border-left: 5px solid var(--ov-accent);
            border-radius: 12px;
            padding: 12px 20px;
            box-shadow: 0 14px 32px rgba(0, 0, 0, 0.5);
            transform: rotateY(6deg);
            min-width: 240px;
        }
        .ov-corner .ov-score-main { font-size: 1.9rem; }
        @keyframes ovPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.4; transform: scale(0.75); }
        }
        @media (max-width: 900px) {
            .ov-bar { grid-template-columns: 1fr; transform: none; }
            .ov-mid, .ov-bowler-block { border-right: 0; border-top: 1px solid rgba(255,255,255,0.14); }
            .ov-right { align-items: flex-start; border-top: 1px solid rgba(255,255,255,0.14); }
        }
    </style>
</head>
<body class="ov-theme-<?= e($theme) ?>">
<div class="ov-stage" id="hkObsOverlay"
     data-feed-url="/api/v1/overlay/<?= e(rawurlencode($token)) ?>"
     data-poll-interval="<?= $pollMs ?>"
     data-last-seq="<?= (int) ($live['last_event']['seq'] ?? 0) ?>">

    <div class="ov-burst" id="ovBurst" aria-live="assertive"></div>

    <?php if ($mode === 'corner-bug'): ?>
        <div class="ov-corner">
            <div class="ov-team-tag">
                <span class="ov-live-pip"></span>
                <span id="ovTeamShort"><?= e((string) (($live['batting_short'] ?? '') ?: ($payload['team_a_short'] ?? 'LIVE'))) ?></span>
                <span style="opacity:0.7;">vs <?= e((string) (($live['bowling_short'] ?? '') ?: ($payload['team_b_short'] ?? ''))) ?></span>
            </div>
            <div class="d-flex" style="display:flex;align-items:baseline;gap:10px;margin-top:4px;">
                <span class="ov-score-main" id="ovScore"><?= e((string) ($live['score_text'] ?? '0/0')) ?></span>
                <span class="ov-overs" id="ovOvers">(<?= e((string) ($live['overs_text'] ?? '0.0')) ?>)</span>
            </div>
            <div class="ov-meta" id="ovEquation" style="margin-top:4px;">
                <?php if (!empty($payload['result_summary'])): ?>
                    <?= e((string) $payload['result_summary']) ?>
                <?php elseif (($live['target_runs'] ?? null) !== null && ($live['runs_needed'] ?? null) !== null): ?>
                    Need <?= (int) $live['runs_needed'] ?> off <?= (int) $live['balls_remaining'] ?>
                <?php else: ?>
                    CRR <?= number_format((float) ($live['run_rate'] ?? 0), 2) ?>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="ov-bar">
            <div class="ov-score-block">
                <div class="ov-team-tag">
                    <span class="ov-live-pip"></span>
                    <span id="ovTeamShort"><?= e((string) (($live['batting_short'] ?? '') ?: ($payload['team_a_short'] ?? 'LIVE'))) ?></span>
                    <span id="ovFreeHit" style="background:#facc15;color:#111;padding:1px 6px;border-radius:4px;font-size:0.65rem;<?= empty($live['free_hit']) ? 'display:none;' : '' ?>">FREE HIT</span>
                </div>
                <div class="ov-score-main" id="ovScore"><?= e((string) ($live['score_text'] ?? '0/0')) ?></div>
                <div class="ov-overs" id="ovOvers">OV <?= e((string) ($live['overs_text'] ?? '0.0')) ?> &middot; <?= e((string) ($payload['tournament_name'] ?? 'HK Cricket')) ?></div>
            </div>

            <div class="ov-mid" id="ovBatters">
                <?php if ($striker): ?>
                    <div class="ov-batter-row is-strike">
                        <span><?= e((string) $striker['player_name']) ?> *</span>
                        <span><?= (int) $striker['runs_scored'] ?> (<?= (int) $striker['balls_faced'] ?>)</span>
                    </div>
                <?php endif; ?>
                <?php if ($nonStriker): ?>
                    <div class="ov-batter-row">
                        <span><?= e((string) $nonStriker['player_name']) ?></span>
                        <span><?= (int) $nonStriker['runs_scored'] ?> (<?= (int) $nonStriker['balls_faced'] ?>)</span>
                    </div>
                <?php endif; ?>
                <?php if (!$striker && !$nonStriker): ?>
                    <div class="ov-meta"><?= e((string) ($payload['team_a_short'] ?? '')) ?> vs <?= e((string) ($payload['team_b_short'] ?? '')) ?> &middot; <?= e((string) ($payload['status_label'] ?? 'Live')) ?></div>
                <?php endif; ?>
            </div>

            <div class="ov-bowler-block">
                <div class="ov-batter-row" id="ovBowler" style="font-size:0.9rem;">
                    <?php if ($bowler): ?>
                        <span><?= e((string) $bowler['player_name']) ?></span>
                        <span><?= (int) $bowler['wickets_credited'] ?>-<?= (int) $bowler['runs_conceded'] ?> (<?= e((string) $bowler['overs_text']) ?>)</span>
                    <?php else: ?>
                        <span class="ov-meta">This Over</span>
                    <?php endif; ?>
                </div>
                <div class="ov-balls" id="ovLastSix">
                    <?php foreach ($lastSix as $ball): ?>
                        <?php
                        $cls = 'ov-ball';
                        if (!empty($ball['is_wicket'])) $cls .= ' ov-ball-w';
                        elseif (!empty($ball['is_four']) || !empty($ball['is_six'])) $cls .= ' ov-ball-b';
                        elseif (in_array((string) ($ball['extra_type'] ?? 'none'), ['wide', 'no_ball', 'penalty'], true)) $cls .= ' ov-ball-e';
                        ?>
                        <span class="<?= $cls ?>"><?= e((string) $ball['label']) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="ov-right">
                <div class="ov-rate" id="ovCrr">CRR <?= number_format((float) ($live['run_rate'] ?? 0), 2) ?></div>
                <div class="ov-meta" id="ovEquation">
                    <?php if (!empty($payload['result_summary'])): ?>
                        <?= e((string) $payload['result_summary']) ?>
                    <?php elseif (($live['target_runs'] ?? null) !== null && ($live['runs_needed'] ?? null) !== null): ?>
                        NEED <?= (int) $live['runs_needed'] ?> (<?= (int) $live['balls_remaining'] ?>B)
                    <?php else: ?>
                        <?= e((string) ($payload['status_label'] ?? 'LIVE')) ?>
                    <?php endif; ?>
                </div>
                <div class="ov-brand">HK Cricket 3D Live</div>
            </div>
        </div>
        <div id="ovSponsorStrip" style="display:none;margin-top:8px;padding:5px 18px;border-radius:999px;background:rgba(4,12,26,.88);border:1px solid rgba(255,255,255,.22);font-size:0.78rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;"></div>
        <div id="ovSlateCard" style="display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);min-width:460px;max-width:86vw;padding:26px 38px;border-radius:16px;background:linear-gradient(145deg,rgba(7,19,38,.96),rgba(11,31,77,.98));border:2px solid #f97316;box-shadow:0 24px 60px rgba(0,0,0,.65);text-align:center;"></div>
    <?php endif; ?>
</div>
<script src="/assets/js/overlay.js?v=2" defer></script>
</body>
</html>
