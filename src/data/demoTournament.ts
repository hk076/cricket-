/**
 * DEMO DATA ONLY — the Tournaments page shows this until it is wired to the PHP
 * public API (/api/v1/public/series*, /api/v1/public/*). Nothing here is real.
 */

export interface DemoTeam {
  id: number;
  name: string;
  short: string;
  color: string;
}

/** A completed league result. Overs are in legal balls (bpo 6). */
export interface DemoResult {
  id: string;
  date: string; // ISO date
  teamA: number;
  teamB: number;
  aRuns: number;
  aWkts: number;
  aBalls: number;
  bRuns: number;
  bWkts: number;
  bBalls: number;
  venue: string;
}

export interface DemoFixture {
  id: string;
  date: string;
  teamA: number;
  teamB: number;
  venue: string;
}

export const DEMO_TOURNAMENT = {
  name: 'HK Premier Cup 2026',
  format: 'League + Knockout · 10 overs',
  maxOvers: 10,
  bpo: 6,
};

export const DEMO_TEAMS: DemoTeam[] = [
  { id: 1, name: 'Runija Royals', short: 'RRJ', color: '#2563EB' },
  { id: 2, name: 'Ujjain Warriors', short: 'UJW', color: '#DC2626' },
  { id: 3, name: 'Badnagar Blasters', short: 'BDB', color: '#16A34A' },
  { id: 4, name: 'Ratlam Rangers', short: 'RTR', color: '#9333EA' },
  { id: 5, name: 'Nagda Knights', short: 'NGK', color: '#EA580C' },
  { id: 6, name: 'Khachrod Kings', short: 'KCK', color: '#0891B2' },
];

export const DEMO_RESULTS: DemoResult[] = [
  { id: 'r1', date: '2026-12-01', teamA: 1, teamB: 2, aRuns: 98, aWkts: 5, aBalls: 60, bRuns: 91, bWkts: 8, bBalls: 60, venue: 'Runija Ground' },
  { id: 'r2', date: '2026-12-02', teamA: 3, teamB: 4, aRuns: 76, aWkts: 10, aBalls: 52, bRuns: 77, bWkts: 4, bBalls: 47, venue: 'Badnagar Stadium' },
  { id: 'r3', date: '2026-12-03', teamA: 5, teamB: 6, aRuns: 104, aWkts: 6, aBalls: 60, bRuns: 88, bWkts: 9, bBalls: 60, venue: 'Nagda Maidan' },
  { id: 'r4', date: '2026-12-05', teamA: 1, teamB: 3, aRuns: 112, aWkts: 4, aBalls: 60, bRuns: 95, bWkts: 7, bBalls: 60, venue: 'Runija Ground' },
  { id: 'r5', date: '2026-12-06', teamA: 2, teamB: 4, aRuns: 84, aWkts: 9, aBalls: 60, bRuns: 85, bWkts: 6, bBalls: 56, venue: 'Ujjain Sports Complex' },
  { id: 'r6', date: '2026-12-07', teamA: 6, teamB: 1, aRuns: 79, aWkts: 10, aBalls: 57, bRuns: 80, bWkts: 2, bBalls: 44, venue: 'Khachrod Ground' },
  { id: 'r7', date: '2026-12-09', teamA: 4, teamB: 5, aRuns: 101, aWkts: 7, aBalls: 60, bRuns: 96, bWkts: 8, bBalls: 60, venue: 'Ratlam Stadium' },
  { id: 'r8', date: '2026-12-10', teamA: 3, teamB: 6, aRuns: 90, aWkts: 6, aBalls: 60, bRuns: 90, bWkts: 9, bBalls: 60, venue: 'Badnagar Stadium' },
  { id: 'r9', date: '2026-12-12', teamA: 2, teamB: 5, aRuns: 117, aWkts: 3, aBalls: 60, bRuns: 99, bWkts: 9, bBalls: 60, venue: 'Ujjain Sports Complex' },
];

export const DEMO_FIXTURES: DemoFixture[] = [
  { id: 'f1', date: '2026-12-27', teamA: 1, teamB: 4, venue: 'Runija Ground' },
  { id: 'f2', date: '2026-12-28', teamA: 2, teamB: 6, venue: 'Ujjain Sports Complex' },
  { id: 'f3', date: '2026-12-29', teamA: 3, teamB: 5, venue: 'Badnagar Stadium' },
];

export interface StandingRow {
  team: DemoTeam;
  played: number;
  won: number;
  lost: number;
  tied: number;
  points: number;
  runsFor: number;
  ballsFaced: number;
  runsAgainst: number;
  ballsBowled: number;
  nrr: number;
  form: Array<'W' | 'L' | 'T'>;
}

/**
 * Points (W=2, T=1, L=0) and Net Run Rate, ICC style:
 *   NRR = (runs scored / overs faced) − (runs conceded / overs bowled)
 * A side bowled out is charged its full quota of overs (maxOvers), matching the PHP
 * PointsAndNrrCalculator rule ("all-out full quota").
 */
export function computeStandings(
  teams: DemoTeam[] = DEMO_TEAMS,
  results: DemoResult[] = DEMO_RESULTS,
  maxOvers = DEMO_TOURNAMENT.maxOvers,
  bpo = DEMO_TOURNAMENT.bpo,
): StandingRow[] {
  const quota = maxOvers * bpo;
  const allOut = 10;
  const rows = new Map<number, StandingRow>();
  teams.forEach((team) =>
    rows.set(team.id, {
      team,
      played: 0,
      won: 0,
      lost: 0,
      tied: 0,
      points: 0,
      runsFor: 0,
      ballsFaced: 0,
      runsAgainst: 0,
      ballsBowled: 0,
      nrr: 0,
      form: [],
    }),
  );

  for (const r of results) {
    const a = rows.get(r.teamA)!;
    const b = rows.get(r.teamB)!;
    const aBalls = r.aWkts >= allOut ? quota : r.aBalls;
    const bBalls = r.bWkts >= allOut ? quota : r.bBalls;
    a.played++;
    b.played++;
    a.runsFor += r.aRuns;
    a.ballsFaced += aBalls;
    a.runsAgainst += r.bRuns;
    a.ballsBowled += bBalls;
    b.runsFor += r.bRuns;
    b.ballsFaced += bBalls;
    b.runsAgainst += r.aRuns;
    b.ballsBowled += aBalls;
    if (r.aRuns > r.bRuns) {
      a.won++; a.points += 2; b.lost++; a.form.push('W'); b.form.push('L');
    } else if (r.bRuns > r.aRuns) {
      b.won++; b.points += 2; a.lost++; b.form.push('W'); a.form.push('L');
    } else {
      a.tied++; b.tied++; a.points++; b.points++; a.form.push('T'); b.form.push('T');
    }
  }

  const list = Array.from(rows.values()).map((row) => {
    const forRate = row.ballsFaced > 0 ? row.runsFor / (row.ballsFaced / bpo) : 0;
    const agRate = row.ballsBowled > 0 ? row.runsAgainst / (row.ballsBowled / bpo) : 0;
    return { ...row, nrr: Math.round((forRate - agRate) * 1000) / 1000 };
  });
  return list.sort((x, y) => y.points - x.points || y.nrr - x.nrr || x.team.name.localeCompare(y.team.name));
}

export function demoTeam(id: number): DemoTeam {
  return DEMO_TEAMS.find((t) => t.id === id) || DEMO_TEAMS[0];
}
