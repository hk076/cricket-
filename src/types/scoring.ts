export type ExtraType = 'none' | 'wide' | 'no_ball' | 'bye' | 'leg_bye' | 'penalty';

export type DismissalType =
  | 'bowled'
  | 'caught'
  | 'caught_and_bowled'
  | 'lbw'
  | 'run_out'
  | 'stumped'
  | 'hit_wicket'
  | 'retired_hurt'
  | 'retired_out'
  | 'obstructing_field'
  | 'hit_ball_twice'
  | 'timed_out';

export interface Player {
  id: number;
  name: string;
  role: 'Batter' | 'Bowler' | 'All-Rounder' | 'WK';
}

export interface Team {
  id: number;
  name: string;
  short: string;
  players: Player[];
}

export interface DismissalInput {
  type: DismissalType;
  dismissedPlayerId: number;
  fielderPlayerId?: number | null;
  crossedOnWicket?: boolean;
}

export interface BallEvent {
  id: string;
  seq: number;
  overNumber: number;
  ballInOver: number;
  isLegal: boolean;
  isFreeHit: boolean;
  strikerId: number;
  nonStrikerId: number;
  bowlerId: number;
  extraType: ExtraType;
  runsBatter: number;
  runsExtra: number;
  runsPenalty: number;
  totalRuns: number;
  isFour: boolean;
  isSix: boolean;
  dismissal?: DismissalInput | null;
  incomingBatterId?: number | null;
  label: string;
  overLabel: string;
}

export interface BatterStat {
  playerId: number;
  name: string;
  runs: number;
  balls: number;
  fours: number;
  sixes: number;
  strikeRate: number;
  isOut: boolean;
  dismissalText: string;
}

export interface BowlerStat {
  playerId: number;
  name: string;
  legalBalls: number;
  oversText: string;
  maidens: number;
  runs: number;
  wickets: number;
  wides: number;
  noBalls: number;
  economy: number;
}

export interface FallOfWicket {
  wicketNumber: number;
  runs: number;
  overs: string;
  playerId: number;
  playerName: string;
  dismissal: string;
}

export interface OverSummary {
  overNumber: number;
  bowlerName: string;
  runs: number;
  wickets: number;
  balls: BallEvent[];
}

export interface RebuiltInnings {
  totalRuns: number;
  wicketsLost: number;
  legalBalls: number;
  oversText: string;
  runRate: number;
  extrasTotal: number;
  wides: number;
  noBalls: number;
  byes: number;
  legByes: number;
  penalties: number;
  fours: number;
  sixes: number;
  strikerId: number;
  nonStrikerId: number;
  bowlerId: number;
  previousOverBowlerId: number | null;
  freeHitPending: boolean;
  atStartOfNewOver: boolean;
  batting: BatterStat[];
  bowling: BowlerStat[];
  fallOfWickets: FallOfWicket[];
  currentOverBalls: BallEvent[];
  recentBalls: BallEvent[];
  overSummaries: OverSummary[];
  legalInCurrentOver: number;
  partnershipRuns: number;
  partnershipBalls: number;
}

export interface InningsState {
  inningsNumber: 1 | 2;
  battingTeamId: number;
  bowlingTeamId: number;
  maxOvers: number;
  ballsPerOver: number;
  targetRuns: number | null;
  status: 'in_progress' | 'completed';
  events: BallEvent[];
  manualStrikerId: number;
  manualNonStrikerId: number;
  manualBowlerId: number;
  openingStrikerId: number;
  openingNonStrikerId: number;
  openingBowlerId: number;
}

export interface MatchState {
  id: string;
  tournamentName: string;
  overs: number;
  ballsPerOver: number;
  teamA: Team;
  teamB: Team;
  tossWinnerTeamId: number;
  tossDecision: 'bat' | 'bowl';
  activeInningsNumber: 1 | 2;
  innings: InningsState[];
  status: 'live' | 'innings_break' | 'completed' | 'tied';
  resultSummary: string | null;
}

export const DISMISSAL_LABELS: Record<DismissalType, string> = {
  bowled: 'Bowled',
  caught: 'Caught',
  caught_and_bowled: 'C & B',
  lbw: 'LBW',
  run_out: 'Run Out',
  stumped: 'Stumped',
  hit_wicket: 'Hit Wicket',
  retired_hurt: 'Ret. Hurt',
  retired_out: 'Ret. Out',
  obstructing_field: 'Obstructing',
  hit_ball_twice: 'Hit Twice',
  timed_out: 'Timed Out',
};

export const PRIMARY_DISMISSALS: DismissalType[] = [
  'bowled',
  'caught',
  'caught_and_bowled',
  'lbw',
  'run_out',
  'stumped',
  'hit_wicket',
  'retired_hurt',
  'retired_out',
];

export const BOWLER_CREDITED: DismissalType[] = [
  'bowled',
  'caught',
  'caught_and_bowled',
  'lbw',
  'stumped',
  'hit_wicket',
];

export const FREE_HIT_ALLOWED: DismissalType[] = [
  'run_out',
  'retired_hurt',
  'retired_out',
  'obstructing_field',
  'hit_ball_twice',
];

export const NO_BALL_ALLOWED: DismissalType[] = [
  'run_out',
  'retired_hurt',
  'retired_out',
  'obstructing_field',
  'hit_ball_twice',
];

export const WIDE_ALLOWED: DismissalType[] = [
  'stumped',
  'hit_wicket',
  'run_out',
  'retired_hurt',
  'retired_out',
  'obstructing_field',
];

export const NON_STRIKER_ALLOWED: DismissalType[] = [
  'run_out',
  'retired_hurt',
  'retired_out',
];

export const FIELDER_REQUIRED_TYPES: DismissalType[] = [
  'caught',
  'stumped',
  'run_out',
];
