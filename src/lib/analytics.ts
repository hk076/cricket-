import {
  BallEvent,
  BatterStat,
  BowlerStat,
  InningsState,
  MatchState,
  RebuiltInnings,
  Team,
} from '../types/scoring';
import { formatOvers, getTeamById, rebuildInnings } from '../engine/scoringEngine';

/* -------------------------------------------------------------------------- */
/* Innings views                                                              */
/* -------------------------------------------------------------------------- */

export interface InningsView {
  inn: InningsState;
  rebuilt: RebuiltInnings;
  battingTeam: Team;
  bowlingTeam: Team;
}

export function inningsViews(match: MatchState): InningsView[] {
  return [...match.innings]
    .sort((a, b) => a.inningsNumber - b.inningsNumber)
    .map((inn) => ({
      inn,
      rebuilt: rebuildInnings(match, inn),
      battingTeam: getTeamById(match, inn.battingTeamId),
      bowlingTeam: getTeamById(match, inn.bowlingTeamId),
    }));
}

/* -------------------------------------------------------------------------- */
/* Over-by-over series                                                        */
/* -------------------------------------------------------------------------- */

export interface OverPoint {
  over: number; // 1-based over number
  runs: number;
  wickets: number;
  cumulativeRuns: number;
  cumulativeWickets: number;
  legalBallsAtEnd: number;
  complete: boolean;
}

/** Chronological per-over runs / wickets (engine's overSummaries are newest-first). */
export function overSeries(inn: InningsState): OverPoint[] {
  const bpo = inn.ballsPerOver || 6;
  const map = new Map<number, { runs: number; wickets: number; legal: number }>();
  for (const ev of inn.events) {
    const o = map.get(ev.overNumber) || { runs: 0, wickets: 0, legal: 0 };
    o.runs += ev.totalRuns;
    if (ev.dismissal && ev.dismissal.type !== 'retired_hurt') o.wickets += 1;
    if (ev.isLegal) o.legal += 1;
    map.set(ev.overNumber, o);
  }
  const overs = Array.from(map.keys()).sort((a, b) => a - b);
  let cr = 0;
  let cw = 0;
  let legal = 0;
  return overs.map((over) => {
    const o = map.get(over)!;
    cr += o.runs;
    cw += o.wickets;
    legal += o.legal;
    return {
      over,
      runs: o.runs,
      wickets: o.wickets,
      cumulativeRuns: cr,
      cumulativeWickets: cw,
      legalBallsAtEnd: legal,
      complete: o.legal >= bpo,
    };
  });
}

export interface RatePoint {
  over: number;
  crr: number;
  rrr: number | null;
}

/** Current run rate after each over and, for a chase, the required rate at that point. */
export function runRateSeries(inn: InningsState): RatePoint[] {
  const bpo = inn.ballsPerOver || 6;
  const maxBalls = inn.maxOvers * bpo;
  return overSeries(inn).map((p) => {
    const crr = p.legalBallsAtEnd > 0 ? (p.cumulativeRuns / p.legalBallsAtEnd) * bpo : 0;
    let rrr: number | null = null;
    if (inn.targetRuns !== null) {
      const ballsLeft = maxBalls - p.legalBallsAtEnd;
      const need = inn.targetRuns - p.cumulativeRuns;
      rrr = ballsLeft > 0 && need > 0 ? (need / ballsLeft) * bpo : need > 0 ? null : 0;
    }
    return { over: p.over, crr: round2(crr), rrr: rrr === null ? null : round2(rrr) };
  });
}

/* -------------------------------------------------------------------------- */
/* Win probability                                                            */
/* -------------------------------------------------------------------------- */

/**
 * Simple, transparent chase win-probability estimate (NOT a trained model).
 *
 *   R  = runs still needed, B = legal balls left, W = wickets in hand (of `maxWickets`)
 *   par  = 1.25 runs/ball (≈7.5 RPO — a typical local T10/T20 scoring rate)
 *   cur  = chasing side's current runs/ball (falls back to par before 6 balls)
 *   rate = 0.5·par + 0.5·cur                          (blend form with a neutral baseline)
 *   res  = (W / maxWickets)^0.6                       (wickets in hand = batting resources)
 *   E    = B · rate · (0.55 + 0.45·res)               (expected runs from the remaining balls)
 *   σ    = 1.3·√B + 2                                 (uncertainty grows with balls left)
 *   z    = (E − R) / σ
 *   P    = 1 / (1 + e^(−1.7·z))                       (logistic ≈ normal CDF)
 *
 * Edge cases: R ≤ 0 → 100%; B = 0 or W = 0 with R > 0 → 0%.
 * Result is clamped to 1–99% while the chase is still open.
 */
export function chaseWinProbability(params: {
  runsNeeded: number;
  ballsLeft: number;
  wicketsInHand: number;
  maxWickets: number;
  runsScored: number;
  legalBalls: number;
}): number {
  const { runsNeeded: R, ballsLeft: B, wicketsInHand: W, maxWickets, runsScored, legalBalls } = params;
  if (R <= 0) return 1;
  if (B <= 0 || W <= 0) return 0;
  const par = 1.25;
  const cur = legalBalls >= 6 ? runsScored / legalBalls : par;
  const rate = 0.5 * par + 0.5 * cur;
  const res = Math.pow(Math.max(0, W) / Math.max(1, maxWickets), 0.6);
  const expected = B * rate * (0.55 + 0.45 * res);
  const sigma = 1.3 * Math.sqrt(B) + 2;
  const z = (expected - R) / sigma;
  const p = 1 / (1 + Math.exp(-1.7 * z));
  return Math.min(0.99, Math.max(0.01, p));
}

export interface WinProbPoint {
  over: number; // 0 = start of chase
  chasing: number; // 0..1
}

/** Chasing side's win probability at the start of the chase and after every over. */
export function winProbSeries(match: MatchState): WinProbPoint[] {
  const inn2 = match.innings.find((i) => i.inningsNumber === 2);
  if (!inn2 || inn2.targetRuns === null) return [];
  const bpo = inn2.ballsPerOver || 6;
  const maxBalls = inn2.maxOvers * bpo;
  const maxWickets = Math.max(1, getTeamById(match, inn2.battingTeamId).players.length - 1);
  const pts: WinProbPoint[] = [
    {
      over: 0,
      chasing: chaseWinProbability({
        runsNeeded: inn2.targetRuns,
        ballsLeft: maxBalls,
        wicketsInHand: maxWickets,
        maxWickets,
        runsScored: 0,
        legalBalls: 0,
      }),
    },
  ];
  for (const p of overSeries(inn2)) {
    pts.push({
      over: p.over,
      chasing: chaseWinProbability({
        runsNeeded: inn2.targetRuns - p.cumulativeRuns,
        ballsLeft: maxBalls - p.legalBallsAtEnd,
        wicketsInHand: maxWickets - p.cumulativeWickets,
        maxWickets,
        runsScored: p.cumulativeRuns,
        legalBalls: p.legalBallsAtEnd,
      }),
    });
  }
  return pts;
}

/** Live win probability for the chasing side, or null if not chasing. */
export function liveWinProbability(match: MatchState, view: InningsView): number | null {
  const { inn, rebuilt, battingTeam } = view;
  if (inn.targetRuns === null) return null;
  const bpo = inn.ballsPerOver || 6;
  const maxWickets = Math.max(1, battingTeam.players.length - 1);
  if (match.status === 'completed' || match.status === 'tied') {
    if (match.status === 'tied') return 0.5;
    return rebuilt.totalRuns >= inn.targetRuns ? 1 : 0;
  }
  return chaseWinProbability({
    runsNeeded: inn.targetRuns - rebuilt.totalRuns,
    ballsLeft: inn.maxOvers * bpo - rebuilt.legalBalls,
    wicketsInHand: maxWickets - rebuilt.wicketsLost,
    maxWickets,
    runsScored: rebuilt.totalRuns,
    legalBalls: rebuilt.legalBalls,
  });
}

/* -------------------------------------------------------------------------- */
/* Partnerships                                                               */
/* -------------------------------------------------------------------------- */

export interface Partnership {
  wicket: number; // 1 = opening stand
  batterA: string;
  batterB: string;
  runs: number;
  balls: number;
  unbroken: boolean;
}

export function partnerships(match: MatchState, inn: InningsState): Partnership[] {
  const team = getTeamById(match, inn.battingTeamId);
  const name = (id: number) => team.players.find((p) => p.id === id)?.name || `#${id}`;
  const out: Partnership[] = [];
  let cur: Partnership | null = null;
  for (const ev of inn.events) {
    if (!cur) {
      cur = {
        wicket: out.length + 1,
        batterA: name(ev.strikerId),
        batterB: name(ev.nonStrikerId),
        runs: 0,
        balls: 0,
        unbroken: true,
      };
    }
    cur.runs += ev.totalRuns;
    if (ev.isLegal) cur.balls += 1;
    if (ev.dismissal) {
      cur.unbroken = false;
      out.push(cur);
      cur = null;
    }
  }
  if (cur) out.push(cur);
  return out;
}

/* -------------------------------------------------------------------------- */
/* Milestones & awards                                                        */
/* -------------------------------------------------------------------------- */

export type Milestone = '50' | '100' | '3W' | '5W';

export function batterMilestone(b: Pick<BatterStat, 'runs'>): Milestone | null {
  if (b.runs >= 100) return '100';
  if (b.runs >= 50) return '50';
  return null;
}

export function bowlerMilestone(b: Pick<BowlerStat, 'wickets'>): Milestone | null {
  if (b.wickets >= 5) return '5W';
  if (b.wickets >= 3) return '3W';
  return null;
}

export interface MomCandidate {
  playerId: number;
  name: string;
  teamShort: string;
  teamId: number;
  points: number;
  summary: string;
}

/**
 * Man of the Match points (simple, explainable):
 *  Batting : 1/run, +1/four, +2/six, +10 for 50, +25 for 100,
 *            strike-rate bonus (SR−100)/5 when ≥10 balls (capped −10…+20)
 *  Bowling : 20/wicket, +10/maiden, +10 for 3W, +20 for 5W,
 *            economy bonus (8 − econ)·3 when ≥2 overs (capped −10…+15)
 *  Fielding: 8 per catch / stumping / run-out credited as fielder
 *  Winning side: ×1.1
 */
export function manOfTheMatchCandidates(match: MatchState): MomCandidate[] {
  const views = inningsViews(match);
  const pts = new Map<number, { bat: string[]; bowl: string[]; field: number; points: number }>();
  const ensure = (id: number) => {
    if (!pts.has(id)) pts.set(id, { bat: [], bowl: [], field: 0, points: 0 });
    return pts.get(id)!;
  };

  for (const v of views) {
    for (const b of v.rebuilt.batting) {
      if (b.balls === 0 && b.runs === 0) continue;
      const e = ensure(b.playerId);
      let p = b.runs + b.fours + b.sixes * 2;
      if (b.runs >= 100) p += 25;
      else if (b.runs >= 50) p += 10;
      if (b.balls >= 10) p += clamp((b.strikeRate - 100) / 5, -10, 20);
      e.points += p;
      e.bat.push(`${b.runs}${b.isOut ? '' : '*'} (${b.balls})`);
    }
    for (const bw of v.rebuilt.bowling) {
      if (bw.legalBalls === 0 && bw.runs === 0) continue;
      const e = ensure(bw.playerId);
      let p = bw.wickets * 20 + bw.maidens * 10;
      if (bw.wickets >= 5) p += 20;
      else if (bw.wickets >= 3) p += 10;
      if (bw.legalBalls >= 12) p += clamp((8 - bw.economy) * 3, -10, 15);
      e.points += p;
      e.bowl.push(`${bw.wickets}/${bw.runs} (${bw.oversText})`);
    }
    for (const ev of v.inn.events) {
      const f = ev.dismissal?.fielderPlayerId;
      if (f && ['caught', 'stumped', 'run_out'].includes(ev.dismissal!.type)) {
        const e = ensure(f);
        e.field += 1;
        e.points += 8;
      }
    }
  }

  const winner = winningTeam(match);
  const all = [...match.teamA.players.map((p) => ({ p, t: match.teamA })), ...match.teamB.players.map((p) => ({ p, t: match.teamB }))];
  return all
    .filter(({ p }) => pts.has(p.id))
    .map(({ p, t }) => {
      const e = pts.get(p.id)!;
      const mult = winner && winner.id === t.id ? 1.1 : 1;
      const parts = [...e.bat, ...e.bowl];
      if (e.field) parts.push(`${e.field} ct/ro`);
      return {
        playerId: p.id,
        name: p.name,
        teamShort: t.short,
        teamId: t.id,
        points: Math.round(e.points * mult),
        summary: parts.join(' · '),
      };
    })
    .sort((a, b) => b.points - a.points);
}

export function winningTeam(match: MatchState): Team | null {
  if (match.status !== 'completed' || !match.resultSummary) return null;
  if (match.resultSummary.startsWith(match.teamA.name)) return match.teamA;
  if (match.resultSummary.startsWith(match.teamB.name)) return match.teamB;
  return null;
}

/* -------------------------------------------------------------------------- */
/* Share text                                                                 */
/* -------------------------------------------------------------------------- */

export function scoreLine(view: InningsView): string {
  return `${view.battingTeam.short} ${view.rebuilt.totalRuns}/${view.rebuilt.wicketsLost} (${view.rebuilt.oversText} ov)`;
}

export function buildShareText(match: MatchState): string {
  const views = inningsViews(match);
  const lines: string[] = [`🏏 ${match.tournamentName}`, `${match.teamA.name} vs ${match.teamB.name}`];
  views.forEach((v) => lines.push(scoreLine(v)));
  const active = views.find((v) => v.inn.inningsNumber === match.activeInningsNumber) || views[views.length - 1];
  if (match.resultSummary) {
    lines.push(`🏆 ${match.resultSummary}`);
  } else if (active) {
    const bpo = active.inn.ballsPerOver || 6;
    lines.push(`CRR ${active.rebuilt.runRate.toFixed(2)}`);
    if (active.inn.targetRuns !== null) {
      const need = Math.max(0, active.inn.targetRuns - active.rebuilt.totalRuns);
      const balls = Math.max(0, active.inn.maxOvers * bpo - active.rebuilt.legalBalls);
      lines.push(`${active.battingTeam.short} need ${need} off ${balls} balls`);
    }
  }
  lines.push('— HK Cricket Live · HK COMPUTERS – RUNIJA');
  return lines.join('\n');
}

export function whatsappUrl(text: string): string {
  return `https://wa.me/?text=${encodeURIComponent(text)}`;
}

/* -------------------------------------------------------------------------- */
/* helpers                                                                    */
/* -------------------------------------------------------------------------- */

export function ballChipTone(ev: Pick<BallEvent, 'dismissal' | 'isFour' | 'isSix' | 'extraType'>): string {
  if (ev.dismissal) return 'bg-red-600 text-white border-red-600';
  if (ev.isSix) return 'bg-amber-400 text-[#3b2600] border-amber-400';
  if (ev.isFour) return 'bg-emerald-600 text-white border-emerald-600';
  if (ev.extraType !== 'none') return 'bg-orange-100 text-orange-900 border-orange-300 dark:bg-orange-500/20 dark:text-orange-200 dark:border-orange-400/40';
  return 'bg-surface-2 text-ink-strong border-line';
}

export function oversText(balls: number, bpo = 6): string {
  return formatOvers(balls, bpo);
}

function round2(n: number): number {
  return Math.round(n * 100) / 100;
}

function clamp(n: number, lo: number, hi: number): number {
  return Math.max(lo, Math.min(hi, n));
}
