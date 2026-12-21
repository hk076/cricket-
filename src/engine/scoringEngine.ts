import {
  BallEvent,
  BatterStat,
  BOWLER_CREDITED,
  BowlerStat,
  DISMISSAL_LABELS,
  DismissalInput,
  DismissalType,
  ExtraType,
  FallOfWicket,
  FREE_HIT_ALLOWED,
  InningsState,
  MatchState,
  NO_BALL_ALLOWED,
  NON_STRIKER_ALLOWED,
  OverSummary,
  RebuiltInnings,
  Team,
  WIDE_ALLOWED,
} from '../types/scoring';

const STORAGE_KEY = 'hk_cricket_live_console_v1';

export function formatOvers(legalBalls: number, bpo = 6): string {
  const completed = Math.floor(legalBalls / bpo);
  const rem = legalBalls % bpo;
  return `${completed}.${rem}`;
}

export function calcRunRate(runs: number, legalBalls: number, bpo = 6): number {
  if (legalBalls <= 0) return 0;
  return Number(((runs / legalBalls) * bpo).toFixed(2));
}

export function formatBallBadge(
  extraType: ExtraType,
  runsBatter: number,
  runsExtra: number,
  runsPenalty: number,
  hasWicket: boolean,
): string {
  if (hasWicket) {
    if (extraType === 'wide') return 'W+Wd';
    if (extraType === 'no_ball') return 'W+Nb';
    return 'W';
  }
  switch (extraType) {
    case 'wide':
      return runsExtra > 1 ? `${runsExtra - 1}Wd` : 'Wd';
    case 'no_ball':
      return runsBatter > 0 ? `${runsBatter}+Nb` : 'Nb';
    case 'bye':
      return `${runsExtra}B`;
    case 'leg_bye':
      return `${runsExtra}Lb`;
    case 'penalty':
      return `+${runsPenalty}P`;
    default:
      return runsBatter === 0 ? '•' : String(runsBatter);
  }
}

export function createDefaultMatch(): MatchState {
  const teamA: Team = {
    id: 1,
    name: 'Runija Royals',
    short: 'RRJ',
    players: [
      { id: 101, name: 'Aarav Sharma', role: 'Batter' },
      { id: 102, name: 'Vikram Patel', role: 'Batter' },
      { id: 103, name: 'Rohan Joshi', role: 'All-Rounder' },
      { id: 104, name: 'Karan Verma', role: 'WK' },
      { id: 105, name: 'Dev Rathore', role: 'Batter' },
      { id: 106, name: 'Harsh Solanki', role: 'All-Rounder' },
      { id: 107, name: 'Yash Parmar', role: 'All-Rounder' },
      { id: 108, name: 'Nikhil Dubey', role: 'Bowler' },
      { id: 109, name: 'Sahil Tiwari', role: 'Bowler' },
      { id: 110, name: 'Manoj Chauhan', role: 'Bowler' },
      { id: 111, name: 'Prakash Meena', role: 'Bowler' },
    ],
  };

  const teamB: Team = {
    id: 2,
    name: 'Ujjain Warriors',
    short: 'UJW',
    players: [
      { id: 201, name: 'Arjun Malhotra', role: 'Batter' },
      { id: 202, name: 'Siddharth Nair', role: 'WK' },
      { id: 203, name: 'Deepak Yadav', role: 'All-Rounder' },
      { id: 204, name: 'Mohit Thakur', role: 'Batter' },
      { id: 205, name: 'Gaurav Saini', role: 'All-Rounder' },
      { id: 206, name: 'Ankit Saxena', role: 'Batter' },
      { id: 207, name: 'Rahul Deshmukh', role: 'All-Rounder' },
      { id: 208, name: 'Imran Khan', role: 'Bowler' },
      { id: 209, name: 'Kunal Gupta', role: 'Bowler' },
      { id: 210, name: 'Pankaj Rajput', role: 'Bowler' },
      { id: 211, name: 'Sumit Pandey', role: 'Bowler' },
    ],
  };

  return buildNewMatch({
    tournamentName: 'HK Premier Cup 2026',
    overs: 10,
    teamA,
    teamB,
    tossWinnerTeamId: teamA.id,
    tossDecision: 'bat',
  });
}

export function buildNewMatch(params: {
  tournamentName: string;
  overs: number;
  teamA: Team;
  teamB: Team;
  tossWinnerTeamId: number;
  tossDecision: 'bat' | 'bowl';
}): MatchState {
  const { tournamentName, overs, teamA, teamB, tossWinnerTeamId, tossDecision } = params;
  const battingFirst =
    (tossWinnerTeamId === teamA.id && tossDecision === 'bat') ||
    (tossWinnerTeamId === teamB.id && tossDecision === 'bowl')
      ? teamA
      : teamB;
  const bowlingFirst = battingFirst.id === teamA.id ? teamB : teamA;

  const inn1: InningsState = {
    inningsNumber: 1,
    battingTeamId: battingFirst.id,
    bowlingTeamId: bowlingFirst.id,
    maxOvers: Math.max(1, overs),
    ballsPerOver: 6,
    targetRuns: null,
    status: 'in_progress',
    events: [],
    openingStrikerId: battingFirst.players[0].id,
    openingNonStrikerId: battingFirst.players[1].id,
    openingBowlerId: bowlingFirst.players[bowlingFirst.players.length - 1].id,
    manualStrikerId: battingFirst.players[0].id,
    manualNonStrikerId: battingFirst.players[1].id,
    manualBowlerId: bowlingFirst.players[bowlingFirst.players.length - 1].id,
  };

  return {
    id: `match_${Date.now()}`,
    tournamentName: tournamentName.trim() || 'HK Premier Cup',
    overs: Math.max(1, overs),
    ballsPerOver: 6,
    teamA,
    teamB,
    tossWinnerTeamId,
    tossDecision,
    activeInningsNumber: 1,
    innings: [inn1],
    status: 'live',
    resultSummary: null,
  };
}

export function getTeamById(match: MatchState, id: number): Team {
  return match.teamA.id === id ? match.teamA : match.teamB;
}

export function getActiveInnings(match: MatchState): InningsState {
  return (
    match.innings.find((i) => i.inningsNumber === match.activeInningsNumber) ||
    match.innings[0]
  );
}

export function validateDismissal(
  dismissal: DismissalInput,
  extraType: ExtraType,
  isFreeHit: boolean,
  strikerId: number,
  nonStrikerId: number,
): string | null {
  if (extraType === 'no_ball' && !NO_BALL_ALLOWED.includes(dismissal.type)) {
    return `${DISMISSAL_LABELS[dismissal.type]} is not allowed on a No Ball.`;
  }
  if (isFreeHit && !FREE_HIT_ALLOWED.includes(dismissal.type)) {
    return `${DISMISSAL_LABELS[dismissal.type]} is not allowed on a Free Hit.`;
  }
  if (extraType === 'wide' && !WIDE_ALLOWED.includes(dismissal.type)) {
    return `${DISMISSAL_LABELS[dismissal.type]} is not allowed on a Wide delivery.`;
  }
  if (dismissal.dismissedPlayerId !== strikerId && dismissal.dismissedPlayerId !== nonStrikerId) {
    return 'Dismissed batter must be on strike or non-strike.';
  }
  if (
    dismissal.dismissedPlayerId === nonStrikerId &&
    !NON_STRIKER_ALLOWED.includes(dismissal.type)
  ) {
    return `${DISMISSAL_LABELS[dismissal.type]} can only dismiss the striker.`;
  }
  return null;
}

export function countsAsTeamWicket(type: DismissalType): boolean {
  return type !== 'retired_hurt';
}

export function rebuildInnings(match: MatchState, inn: InningsState): RebuiltInnings {
  const batTeam = getTeamById(match, inn.battingTeamId);
  const bowlTeam = getTeamById(match, inn.bowlingTeamId);
  const bpo = inn.ballsPerOver || 6;

  const playerNames = new Map<number, string>();
  batTeam.players.forEach((p) => playerNames.set(p.id, p.name));
  bowlTeam.players.forEach((p) => playerNames.set(p.id, p.name));

  const batting = new Map<number, BatterStat>();
  const bowling = new Map<number, BowlerStat>();

  const ensureBatter = (id: number) => {
    if (!id || batting.has(id)) return;
    batting.set(id, {
      playerId: id,
      name: playerNames.get(id) || `Batter #${id}`,
      runs: 0,
      balls: 0,
      fours: 0,
      sixes: 0,
      strikeRate: 0,
      isOut: false,
      dismissalText: 'not out',
    });
  };

  const ensureBowler = (id: number) => {
    if (!id || bowling.has(id)) return;
    bowling.set(id, {
      playerId: id,
      name: playerNames.get(id) || `Bowler #${id}`,
      legalBalls: 0,
      oversText: '0.0',
      maidens: 0,
      runs: 0,
      wickets: 0,
      wides: 0,
      noBalls: 0,
      economy: 0,
    });
  };

  ensureBatter(inn.openingStrikerId);
  ensureBatter(inn.openingNonStrikerId);
  ensureBowler(inn.openingBowlerId);

  let totalRuns = 0;
  let wicketsLost = 0;
  let legalBalls = 0;
  let extrasTotal = 0;
  let wides = 0;
  let noBalls = 0;
  let byes = 0;
  let legByes = 0;
  let penalties = 0;
  let fours = 0;
  let sixes = 0;
  let freeHitPending = false;
  let previousOverBowlerId: number | null = null;
  let partnershipRuns = 0;
  let partnershipBalls = 0;

  let strikerId = inn.openingStrikerId;
  let nonStrikerId = inn.openingNonStrikerId;
  let bowlerId = inn.openingBowlerId;

  const fallOfWickets: FallOfWicket[] = [];
  const overLegalTracker = new Map<number, number>();
  const overRunsTracker = new Map<number, number>();
  const overBowlerTracker = new Map<number, number>();
  const overMap = new Map<number, OverSummary>();

  for (const ev of inn.events) {
    ensureBatter(ev.strikerId);
    ensureBatter(ev.nonStrikerId);
    ensureBowler(ev.bowlerId);

    strikerId = ev.strikerId;
    nonStrikerId = ev.nonStrikerId;
    bowlerId = ev.bowlerId;

    totalRuns += ev.totalRuns;
    extrasTotal += ev.runsExtra + ev.runsPenalty;
    partnershipRuns += ev.totalRuns;
    if (ev.isLegal) partnershipBalls += 1;
    if (ev.isFour) fours += 1;
    if (ev.isSix) sixes += 1;

    const bat = batting.get(ev.strikerId)!;
    const bw = bowling.get(ev.bowlerId)!;

    const countsBallFaced = ev.extraType !== 'wide' && ev.extraType !== 'penalty';
    let bowlerConceded = 0;
    let runsForStrike = 0;

    switch (ev.extraType) {
      case 'wide':
        wides += ev.runsExtra;
        bowlerConceded = ev.runsExtra;
        runsForStrike = Math.max(0, ev.runsExtra - 1);
        bw.wides += 1;
        // Free hit carries over on wide
        break;
      case 'no_ball':
        noBalls += ev.runsExtra;
        bowlerConceded = 1 + ev.runsBatter;
        runsForStrike = ev.runsBatter + Math.max(0, ev.runsExtra - 1);
        bw.noBalls += 1;
        freeHitPending = true;
        break;
      case 'bye':
        byes += ev.runsExtra;
        runsForStrike = ev.runsExtra;
        freeHitPending = false;
        break;
      case 'leg_bye':
        legByes += ev.runsExtra;
        runsForStrike = ev.runsExtra;
        freeHitPending = false;
        break;
      case 'penalty':
        penalties += ev.runsPenalty;
        break;
      default:
        bowlerConceded = ev.runsBatter;
        runsForStrike = ev.runsBatter;
        freeHitPending = false;
        break;
    }

    bat.runs += ev.runsBatter;
    if (countsBallFaced) bat.balls += 1;
    if (ev.isFour) bat.fours += 1;
    if (ev.isSix) bat.sixes += 1;

    bw.runs += bowlerConceded;
    if (ev.isLegal) bw.legalBalls += 1;

    if (!overMap.has(ev.overNumber)) {
      overMap.set(ev.overNumber, {
        overNumber: ev.overNumber,
        bowlerName: playerNames.get(ev.bowlerId) || `Bowler #${ev.bowlerId}`,
        runs: 0,
        wickets: 0,
        balls: [],
      });
    }
    const ovSum = overMap.get(ev.overNumber)!;
    ovSum.runs += ev.totalRuns;
    ovSum.balls.push(ev);

    let overCompleted = false;
    if (ev.isLegal) {
      legalBalls += 1;
      overLegalTracker.set(ev.overNumber, (overLegalTracker.get(ev.overNumber) || 0) + 1);
      overBowlerTracker.set(ev.overNumber, ev.bowlerId);
      if (legalBalls % bpo === 0) {
        overCompleted = true;
        previousOverBowlerId = ev.bowlerId;
      }
    }

    if (ev.extraType !== 'bye' && ev.extraType !== 'leg_bye' && ev.extraType !== 'penalty') {
      overRunsTracker.set(ev.overNumber, (overRunsTracker.get(ev.overNumber) || 0) + bowlerConceded);
    }

    let dismissedId: number | null = null;
    if (ev.dismissal) {
      const d = ev.dismissal;
      dismissedId = d.dismissedPlayerId;
      ensureBatter(dismissedId);
      const dBat = batting.get(dismissedId)!;
      const fielderName = d.fielderPlayerId ? playerNames.get(d.fielderPlayerId) : '';
      const bowlerName = playerNames.get(ev.bowlerId) || '';

      let summary = DISMISSAL_LABELS[d.type];
      if (d.type === 'caught') {
        summary = fielderName ? `c ${fielderName} b ${bowlerName}` : `c & b ${bowlerName}`;
      } else if (d.type === 'caught_and_bowled') {
        summary = `c & b ${bowlerName}`;
      } else if (d.type === 'bowled') {
        summary = `b ${bowlerName}`;
      } else if (d.type === 'lbw') {
        summary = `lbw b ${bowlerName}`;
      } else if (d.type === 'stumped') {
        summary = fielderName ? `st ${fielderName} b ${bowlerName}` : `st b ${bowlerName}`;
      } else if (d.type === 'run_out') {
        summary = fielderName ? `run out (${fielderName})` : 'run out';
      }
      dBat.dismissalText = summary;

      if (countsAsTeamWicket(d.type)) {
        wicketsLost += 1;
        dBat.isOut = true;
        ovSum.wickets += 1;
        fallOfWickets.push({
          wicketNumber: wicketsLost,
          runs: totalRuns,
          overs: formatOvers(legalBalls, bpo),
          playerId: dismissedId,
          playerName: dBat.name,
          dismissal: summary,
        });
      }
      if (BOWLER_CREDITED.includes(d.type)) {
        bw.wickets += 1;
      }
      partnershipRuns = 0;
      partnershipBalls = 0;
    }

    // Strike rotation (odd runs, wicket replacement, end of over)
    let nextStriker = ev.strikerId;
    let nextNonStriker = ev.nonStrikerId;

    if (runsForStrike % 2 === 1) {
      [nextStriker, nextNonStriker] = [nextNonStriker, nextStriker];
    }

    if (dismissedId !== null) {
      const incoming = ev.incomingBatterId || 0;
      if (ev.dismissal?.type === 'run_out' && ev.dismissal.crossedOnWicket) {
        [nextStriker, nextNonStriker] = [nextNonStriker, nextStriker];
      }
      if (nextStriker === dismissedId) {
        nextStriker = incoming;
      } else if (nextNonStriker === dismissedId) {
        nextNonStriker = incoming;
      }
      if (incoming) ensureBatter(incoming);
    }

    if (overCompleted) {
      [nextStriker, nextNonStriker] = [nextNonStriker, nextStriker];
    }

    strikerId = nextStriker;
    nonStrikerId = nextNonStriker;
  }

  // Maidens from completed overs
  overLegalTracker.forEach((balls, ovNo) => {
    if (balls >= bpo && (overRunsTracker.get(ovNo) || 0) === 0) {
      const ovBwId = overBowlerTracker.get(ovNo);
      if (ovBwId && bowling.has(ovBwId)) {
        bowling.get(ovBwId)!.maidens += 1;
      }
    }
  });

  const battingArr = Array.from(batting.values()).map((b) => ({
    ...b,
    strikeRate: b.balls > 0 ? Number(((b.runs / b.balls) * 100).toFixed(1)) : 0,
  }));

  const bowlingArr = Array.from(bowling.values()).map((bw) => ({
    ...bw,
    oversText: formatOvers(bw.legalBalls, bpo),
    economy: calcRunRate(bw.runs, bw.legalBalls, bpo),
  }));

  // Respect manual crease / bowler overrides (e.g., Swap Strike or Rotate Bowler)
  if (inn.manualStrikerId) {
    ensureBatter(inn.manualStrikerId);
    strikerId = inn.manualStrikerId;
  }
  if (inn.manualNonStrikerId) {
    ensureBatter(inn.manualNonStrikerId);
    nonStrikerId = inn.manualNonStrikerId;
  }
  if (inn.manualBowlerId) {
    ensureBowler(inn.manualBowlerId);
    bowlerId = inn.manualBowlerId;
  }

  const atStartOfNewOver = legalBalls > 0 && legalBalls % bpo === 0;
  const activeOverNo = Math.floor(legalBalls / bpo) + 1;
  const currentOverBalls = atStartOfNewOver
    ? []
    : inn.events.filter((e) => e.overNumber === activeOverNo);
  const legalInCurrentOver = currentOverBalls.filter((e) => e.isLegal).length;

  return {
    totalRuns,
    wicketsLost,
    legalBalls,
    oversText: formatOvers(legalBalls, bpo),
    runRate: calcRunRate(totalRuns, legalBalls, bpo),
    extrasTotal,
    wides,
    noBalls,
    byes,
    legByes,
    penalties,
    fours,
    sixes,
    strikerId,
    nonStrikerId,
    bowlerId,
    previousOverBowlerId,
    freeHitPending,
    atStartOfNewOver,
    batting: battingArr,
    bowling: bowlingArr,
    fallOfWickets,
    currentOverBalls,
    recentBalls: inn.events.slice(-18),
    overSummaries: Array.from(overMap.values()).reverse(),
    legalInCurrentOver,
    partnershipRuns,
    partnershipBalls,
  };
}

export function pickNextBatter(match: MatchState, inn: InningsState, rebuilt: RebuiltInnings): number {
  const batTeam = getTeamById(match, inn.battingTeamId);
  const outIds = new Set(rebuilt.batting.filter((b) => b.isOut).map((b) => b.playerId));
  const candidate = batTeam.players.find(
    (p) =>
      p.id !== rebuilt.strikerId &&
      p.id !== rebuilt.nonStrikerId &&
      !outIds.has(p.id),
  );
  return candidate ? candidate.id : 0;
}

export function applyBallSubmission(
  match: MatchState,
  input: {
    extraType: ExtraType;
    runsBatter: number;
    runsExtra: number;
    runsPenalty: number;
    isBoundary: boolean;
    dismissal?: DismissalInput | null;
    incomingBatterId?: number | null;
  },
): { match: MatchState; error?: string } {
  const inn = getActiveInnings(match);
  if (inn.status === 'completed' || match.status === 'completed' || match.status === 'tied') {
    return { match, error: 'This innings is already completed.' };
  }

  const rebuilt = rebuildInnings(match, inn);
  const bpo = inn.ballsPerOver || 6;

  if (rebuilt.atStartOfNewOver && rebuilt.previousOverBowlerId === rebuilt.bowlerId) {
    return {
      match,
      error: 'Select a different bowler before starting the new over (no consecutive overs).',
    };
  }

  if (input.dismissal) {
    const err = validateDismissal(
      input.dismissal,
      input.extraType,
      rebuilt.freeHitPending,
      rebuilt.strikerId,
      rebuilt.nonStrikerId,
    );
    if (err) return { match, error: err };
  }

  let isLegal = true;
  let runsBatter = 0;
  let runsExtra = 0;
  let runsPenalty = 0;
  let isFour = false;
  let isSix = false;

  switch (input.extraType) {
    case 'wide':
      isLegal = false;
      runsExtra = 1 + Math.max(0, input.runsExtra);
      break;
    case 'no_ball':
      isLegal = false;
      runsBatter = Math.max(0, input.runsBatter);
      runsExtra = 1 + Math.max(0, input.runsExtra);
      isFour = runsBatter === 4 && input.isBoundary;
      isSix = runsBatter === 6 && input.isBoundary;
      break;
    case 'bye':
      isLegal = true;
      runsExtra = Math.max(0, input.runsExtra);
      break;
    case 'leg_bye':
      isLegal = true;
      runsExtra = Math.max(0, input.runsExtra);
      break;
    case 'penalty':
      isLegal = false;
      runsPenalty = Math.max(1, input.runsPenalty || 5);
      break;
    default:
      isLegal = true;
      runsBatter = Math.max(0, input.runsBatter);
      isFour = runsBatter === 4 && input.isBoundary;
      isSix = runsBatter === 6 && input.isBoundary;
      break;
  }

  const totalRuns = runsBatter + runsExtra + runsPenalty;
  const overNumber = Math.floor(rebuilt.legalBalls / bpo) + 1;
  const ballInOver = isLegal ? (rebuilt.legalBalls % bpo) + 1 : rebuilt.legalBalls % bpo;

  let resolvedIncoming = input.incomingBatterId || null;
  if (input.dismissal && !resolvedIncoming) {
    const tempOut = new Set(rebuilt.batting.filter((b) => b.isOut).map((b) => b.playerId));
    tempOut.add(input.dismissal.dismissedPlayerId);
    const batTeam = getTeamById(match, inn.battingTeamId);
    const next = batTeam.players.find(
      (p) =>
        p.id !== rebuilt.strikerId &&
        p.id !== rebuilt.nonStrikerId &&
        !tempOut.has(p.id),
    );
    resolvedIncoming = next ? next.id : null;
  }

  const newEvent: BallEvent = {
    id: `ev_${Date.now()}_${Math.random().toString(36).slice(2, 7)}`,
    seq: inn.events.length + 1,
    overNumber,
    ballInOver,
    isLegal,
    isFreeHit: rebuilt.freeHitPending,
    strikerId: rebuilt.strikerId,
    nonStrikerId: rebuilt.nonStrikerId,
    bowlerId: rebuilt.bowlerId,
    extraType: input.extraType,
    runsBatter,
    runsExtra,
    runsPenalty,
    totalRuns,
    isFour,
    isSix,
    dismissal: input.dismissal || null,
    incomingBatterId: resolvedIncoming,
    label: formatBallBadge(input.extraType, runsBatter, runsExtra, runsPenalty, !!input.dismissal),
    overLabel: `${overNumber}.${ballInOver}`,
  };

  const nextEvents = [...inn.events, newEvent];
  const updatedInnBase: InningsState = {
    ...inn,
    events: nextEvents,
    // Reset manual overrides so rebuilt rotation takes effect naturally
    manualStrikerId: 0,
    manualNonStrikerId: 0,
    manualBowlerId: rebuilt.bowlerId,
  };

  const afterRebuilt = rebuildInnings(match, updatedInnBase);
  const finalInn: InningsState = {
    ...updatedInnBase,
    manualStrikerId: afterRebuilt.strikerId,
    manualNonStrikerId: afterRebuilt.nonStrikerId,
    manualBowlerId: afterRebuilt.bowlerId,
  };

  const batTeam = getTeamById(match, inn.battingTeamId);
  const maxWickets = Math.max(1, batTeam.players.length - 1);
  const maxLegalBalls = inn.maxOvers * bpo;

  let nextStatus: MatchState['status'] = match.status;
  let resultSummary: string | null = match.resultSummary;

  const isTargetChased = inn.targetRuns !== null && afterRebuilt.totalRuns >= inn.targetRuns;
  const isInningsDone =
    isTargetChased || afterRebuilt.wicketsLost >= maxWickets || afterRebuilt.legalBalls >= maxLegalBalls;

  if (isInningsDone) {
    finalInn.status = 'completed';
    if (inn.inningsNumber === 1) {
      nextStatus = 'innings_break';
    } else {
      const inn1 = match.innings.find((i) => i.inningsNumber === 1)!;
      const inn1Rebuilt = rebuildInnings(match, inn1);
      const team1 = getTeamById(match, inn1.battingTeamId);
      const team2 = getTeamById(match, inn.battingTeamId);

      if (afterRebuilt.totalRuns > inn1Rebuilt.totalRuns) {
        const wktsLeft = Math.max(1, maxWickets - afterRebuilt.wicketsLost);
        nextStatus = 'completed';
        resultSummary = `${team2.name} won by ${wktsLeft} wicket${wktsLeft === 1 ? '' : 's'}`;
      } else if (afterRebuilt.totalRuns < inn1Rebuilt.totalRuns) {
        const margin = inn1Rebuilt.totalRuns - afterRebuilt.totalRuns;
        nextStatus = 'completed';
        resultSummary = `${team1.name} won by ${margin} run${margin === 1 ? '' : 's'}`;
      } else {
        nextStatus = 'tied';
        resultSummary = 'Match Tied';
      }
    }
  }

  return {
    match: {
      ...match,
      status: nextStatus,
      resultSummary,
      innings: match.innings.map((i) => (i.inningsNumber === finalInn.inningsNumber ? finalInn : i)),
    },
  };
}

export function undoLastBall(match: MatchState): MatchState {
  const inn = getActiveInnings(match);
  if (inn.events.length === 0) return match;

  const updatedBase: InningsState = {
    ...inn,
    status: 'in_progress',
    events: inn.events.slice(0, -1),
    manualStrikerId: 0,
    manualNonStrikerId: 0,
    manualBowlerId: 0,
  };
  const rebuilt = rebuildInnings(match, updatedBase);
  const finalInn: InningsState = {
    ...updatedBase,
    manualStrikerId: rebuilt.strikerId,
    manualNonStrikerId: rebuilt.nonStrikerId,
    manualBowlerId: rebuilt.bowlerId,
  };

  return {
    ...match,
    status: 'live',
    resultSummary: null,
    innings: match.innings.map((i) => (i.inningsNumber === finalInn.inningsNumber ? finalInn : i)),
  };
}

export function endCurrentInnings(match: MatchState): MatchState {
  const inn = getActiveInnings(match);
  const rebuilt = rebuildInnings(match, inn);
  const completedInn: InningsState = { ...inn, status: 'completed' };

  if (inn.inningsNumber === 1) {
    const teamBat2 = getTeamById(match, inn.bowlingTeamId);
    const teamBowl2 = getTeamById(match, inn.battingTeamId);
    const inn2: InningsState = {
      inningsNumber: 2,
      battingTeamId: teamBat2.id,
      bowlingTeamId: teamBowl2.id,
      maxOvers: match.overs,
      ballsPerOver: match.ballsPerOver,
      targetRuns: rebuilt.totalRuns + 1,
      status: 'in_progress',
      events: [],
      openingStrikerId: teamBat2.players[0].id,
      openingNonStrikerId: teamBat2.players[1].id,
      openingBowlerId: teamBowl2.players[teamBowl2.players.length - 1].id,
      manualStrikerId: teamBat2.players[0].id,
      manualNonStrikerId: teamBat2.players[1].id,
      manualBowlerId: teamBowl2.players[teamBowl2.players.length - 1].id,
    };

    const existingInn2 = match.innings.find((i) => i.inningsNumber === 2);
    return {
      ...match,
      status: 'live',
      activeInningsNumber: 2,
      innings: existingInn2
        ? match.innings.map((i) => (i.inningsNumber === 1 ? completedInn : i))
        : [completedInn, inn2],
    };
  }

  const inn1 = match.innings.find((i) => i.inningsNumber === 1)!;
  const inn1Rebuilt = rebuildInnings(match, inn1);
  const team1 = getTeamById(match, inn1.battingTeamId);
  const team2 = getTeamById(match, inn.battingTeamId);
  const maxWickets = Math.max(1, team2.players.length - 1);

  let status: MatchState['status'] = 'tied';
  let resultSummary = 'Match Tied';
  if (rebuilt.totalRuns > inn1Rebuilt.totalRuns) {
    const wktsLeft = Math.max(1, maxWickets - rebuilt.wicketsLost);
    status = 'completed';
    resultSummary = `${team2.name} won by ${wktsLeft} wicket${wktsLeft === 1 ? '' : 's'}`;
  } else if (rebuilt.totalRuns < inn1Rebuilt.totalRuns) {
    const margin = inn1Rebuilt.totalRuns - rebuilt.totalRuns;
    status = 'completed';
    resultSummary = `${team1.name} won by ${margin} run${margin === 1 ? '' : 's'}`;
  }

  return {
    ...match,
    status,
    resultSummary,
    innings: match.innings.map((i) => (i.inningsNumber === 2 ? completedInn : i)),
  };
}

export function loadSavedMatch(): MatchState {
  try {
    const raw = window.localStorage.getItem(STORAGE_KEY);
    if (!raw) return createDefaultMatch();
    const parsed = JSON.parse(raw) as MatchState;
    if (!parsed || !parsed.teamA || !parsed.teamB || !Array.isArray(parsed.innings) || parsed.innings.length === 0) {
      return createDefaultMatch();
    }
    return parsed;
  } catch {
    return createDefaultMatch();
  }
}

export function saveMatch(match: MatchState): void {
  try {
    window.localStorage.setItem(STORAGE_KEY, JSON.stringify(match));
  } catch {
    // Ignore storage quota issues safely
  }
}
