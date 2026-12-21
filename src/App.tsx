import { useEffect, useMemo, useRef, useState } from 'react';
import {
  ArrowLeftRight,
  Flag,
  RotateCcw,
  RefreshCw,
  ChevronDown,
  ChevronUp,
  Trophy,
  Plus,
} from 'lucide-react';
import {
  DISMISSAL_LABELS,
  DismissalType,
  ExtraType,
  FIELDER_REQUIRED_TYPES,
  FREE_HIT_ALLOWED,
  MatchState,
  NO_BALL_ALLOWED,
  NON_STRIKER_ALLOWED,
  PRIMARY_DISMISSALS,
  WIDE_ALLOWED,
} from './types/scoring';
import {
  applyBallSubmission,
  createDefaultMatch,
  endCurrentInnings,
  getActiveInnings,
  getTeamById,
  loadSavedMatch,
  rebuildInnings,
  saveMatch,
  undoLastBall,
} from './engine/scoringEngine';
import ScorecardView from './components/ScorecardView';
import NewMatchModal from './components/NewMatchModal';

function chipColor(ev: { dismissal?: unknown; isFour: boolean; isSix: boolean; extraType: string }): string {
  if (ev.dismissal) return 'bg-red-100 text-red-700 border-red-300';
  if (ev.isFour || ev.isSix) return 'bg-emerald-100 text-emerald-800 border-emerald-300';
  if (ev.extraType !== 'none') return 'bg-amber-100 text-amber-800 border-amber-300';
  return 'bg-slate-100 text-[#0B1F4D] border-slate-200';
}

export default function App() {
  const [match, setMatch] = useState<MatchState>(() => loadSavedMatch());
  const [openDrawer, setOpenDrawer] = useState<'none' | 'extras' | 'wicket'>('none');
  const [feedback, setFeedback] = useState<{ text: string; tone: 'error' | 'info' | 'success' } | null>(null);
  const [showNewMatch, setShowNewMatch] = useState(false);
  const [lastAnim, setLastAnim] = useState<{ id: number; kind: 'dot' | 'run' | 'boundary' | 'wicket' } | null>(null);

  // Wicket form state
  const [dismissalType, setDismissalType] = useState<DismissalType | ''>('');
  const [dismissedSide, setDismissedSide] = useState<'striker' | 'non_striker'>('striker');
  const [fielderId, setFielderId] = useState<string>('');
  const [incomingId, setIncomingId] = useState<string>('');
  const [wicketExtra, setWicketExtra] = useState<ExtraType>('none');
  const [wicketRuns, setWicketRuns] = useState<number>(0);
  const [crossedOnWicket, setCrossedOnWicket] = useState(false);

  const bowlerPanelRef = useRef<HTMLElement | null>(null);

  useEffect(() => {
    saveMatch(match);
  }, [match]);

  const activeInnings = useMemo(() => getActiveInnings(match), [match]);
  const rebuilt = useMemo(() => rebuildInnings(match, activeInnings), [match, activeInnings]);
  const battingTeam = useMemo(
    () => getTeamById(match, activeInnings.battingTeamId),
    [match, activeInnings.battingTeamId],
  );
  const bowlingTeam = useMemo(
    () => getTeamById(match, activeInnings.bowlingTeamId),
    [match, activeInnings.bowlingTeamId],
  );

  const playerName = (id: number) => {
    const p =
      battingTeam.players.find((pl) => pl.id === id) ||
      bowlingTeam.players.find((pl) => pl.id === id);
    return p ? p.name : 'Select player';
  };

  const strikerStat = rebuilt.batting.find((b) => b.playerId === rebuilt.strikerId) || {
    runs: 0,
    balls: 0,
    fours: 0,
    sixes: 0,
    strikeRate: 0,
  };
  const nonStrikerStat = rebuilt.batting.find((b) => b.playerId === rebuilt.nonStrikerId) || {
    runs: 0,
    balls: 0,
    fours: 0,
    sixes: 0,
    strikeRate: 0,
  };
  const bowlerStat = rebuilt.bowling.find((bw) => bw.playerId === rebuilt.bowlerId) || {
    wickets: 0,
    runs: 0,
    oversText: '0.0',
    maidens: 0,
    economy: 0,
  };

  const bpo = activeInnings.ballsPerOver || 6;
  const maxLegalBalls = activeInnings.maxOvers * bpo;
  const ballsRemaining = Math.max(0, maxLegalBalls - rebuilt.legalBalls);
  const targetRuns = activeInnings.targetRuns;
  const runsNeeded = targetRuns !== null ? Math.max(0, targetRuns - rebuilt.totalRuns) : null;
  const requiredRunRate =
    targetRuns !== null && ballsRemaining > 0
      ? Number(((runsNeeded! / ballsRemaining) * bpo).toFixed(2))
      : null;

  const ballsLeftInOver = rebuilt.atStartOfNewOver
    ? bpo
    : Math.max(0, bpo - rebuilt.legalInCurrentOver);
  const displayOverNo = Math.floor(rebuilt.legalBalls / bpo) + 1;
  const bowlerSwapNeeded =
    activeInnings.status === 'in_progress' &&
    rebuilt.atStartOfNewOver &&
    rebuilt.previousOverBowlerId !== null &&
    rebuilt.bowlerId === rebuilt.previousOverBowlerId;

  const isScoringAllowed =
    activeInnings.status === 'in_progress' &&
    match.status === 'live';

  const dismissedOutIds = new Set(rebuilt.batting.filter((b) => b.isOut).map((b) => b.playerId));
  const availableIncoming = battingTeam.players.filter(
    (p) =>
      p.id !== rebuilt.strikerId &&
      p.id !== rebuilt.nonStrikerId &&
      !dismissedOutIds.has(p.id),
  );

  const isDismissalAllowed = (dt: DismissalType): boolean => {
    if (rebuilt.freeHitPending && !FREE_HIT_ALLOWED.includes(dt)) return false;
    if (wicketExtra === 'no_ball' && !NO_BALL_ALLOWED.includes(dt)) return false;
    if (wicketExtra === 'wide' && !WIDE_ALLOWED.includes(dt)) return false;
    return true;
  };

  const recordQuickBall = (
    extraType: ExtraType,
    runsBatter = 0,
    runsExtra = 0,
    runsPenalty = 0,
    isBoundary = false,
  ) => {
    setFeedback(null);
    const res = applyBallSubmission(match, {
      extraType,
      runsBatter,
      runsExtra,
      runsPenalty,
      isBoundary,
    });
    if (res.error) {
      setFeedback({ text: res.error, tone: 'error' });
      if (bowlerSwapNeeded && bowlerPanelRef.current) {
        bowlerPanelRef.current.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      return;
    }
    setOpenDrawer('none');
    const addedRuns = runsBatter + runsExtra + runsPenalty + (extraType === 'wide' || extraType === 'no_ball' ? 1 : 0);
    setLastAnim({
      id: Date.now(),
      kind: isBoundary ? 'boundary' : addedRuns > 0 ? 'run' : 'dot',
    });
    setMatch(res.match);
  };

  const handleConfirmWicket = () => {
    if (!dismissalType) {
      setFeedback({ text: 'Choose a dismissal type first.', tone: 'error' });
      return;
    }
    setFeedback(null);
    const dismissedPlayerId =
      dismissedSide === 'non_striker' && NON_STRIKER_ALLOWED.includes(dismissalType)
        ? rebuilt.nonStrikerId
        : rebuilt.strikerId;

    const isExtraRuns = wicketExtra === 'wide' || wicketExtra === 'bye' || wicketExtra === 'leg_bye';
    const res = applyBallSubmission(match, {
      extraType: wicketExtra,
      runsBatter: isExtraRuns ? 0 : wicketRuns,
      runsExtra: isExtraRuns ? wicketRuns : 0,
      runsPenalty: 0,
      isBoundary: false,
      dismissal: {
        type: dismissalType,
        dismissedPlayerId,
        fielderPlayerId: fielderId ? Number(fielderId) : null,
        crossedOnWicket: dismissalType === 'run_out' && crossedOnWicket,
      },
      incomingBatterId: incomingId ? Number(incomingId) : null,
    });

    if (res.error) {
      setFeedback({ text: res.error, tone: 'error' });
      return;
    }

    setDismissalType('');
    setDismissedSide('striker');
    setFielderId('');
    setIncomingId('');
    setWicketExtra('none');
    setWicketRuns(0);
    setCrossedOnWicket(false);
    setOpenDrawer('none');
    setLastAnim({ id: Date.now(), kind: 'wicket' });
    setMatch(res.match);
  };

  const handleSwapStrike = () => {
    if (!isScoringAllowed) return;
    setFeedback(null);
    setMatch((prev) => ({
      ...prev,
      innings: prev.innings.map((inn) =>
        inn.inningsNumber === prev.activeInningsNumber
          ? {
              ...inn,
              manualStrikerId: rebuilt.nonStrikerId,
              manualNonStrikerId: rebuilt.strikerId,
            }
          : inn,
      ),
    }));
  };

  const handleRotateBowler = (newBowlerId: number) => {
    if (!isScoringAllowed) return;
    if (rebuilt.atStartOfNewOver && rebuilt.previousOverBowlerId === newBowlerId) {
      setFeedback({
        text: 'The same bowler cannot bowl two consecutive overs.',
        tone: 'error',
      });
      return;
    }
    setFeedback(null);
    setMatch((prev) => ({
      ...prev,
      innings: prev.innings.map((inn) =>
        inn.inningsNumber === prev.activeInningsNumber
          ? { ...inn, manualBowlerId: newBowlerId }
          : inn,
      ),
    }));
  };

  const handleUndo = () => {
    if (activeInnings.events.length === 0) return;
    setLastAnim(null);
    setFeedback({ text: 'Last ball undone.', tone: 'info' });
    setMatch((prev) => undoLastBall(prev));
  };

  const handleEndOrStartNext = () => {
    setFeedback(null);
    setOpenDrawer('none');
    setMatch((prev) => endCurrentInnings(prev));
  };

  const handleSwitchInnings = (innNo: 1 | 2) => {
    setFeedback(null);
    setOpenDrawer('none');
    setMatch((prev) => ({ ...prev, activeInningsNumber: innNo }));
  };

  // Desktop keyboard shortcuts
  useEffect(() => {
    const onKeyDown = (e: KeyboardEvent) => {
      if (showNewMatch || e.ctrlKey || e.metaKey || e.altKey) return;
      const target = e.target as HTMLElement | null;
      const tag = target?.tagName?.toUpperCase() || '';
      if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') return;

      const k = e.key.toLowerCase();
      if (k === 'escape') {
        setOpenDrawer('none');
        return;
      }
      if (!isScoringAllowed) return;

      if (['0', '1', '2', '3', '4', '6'].includes(k)) {
        e.preventDefault();
        const r = Number(k);
        recordQuickBall('none', r, 0, 0, r === 4 || r === 6);
      } else if (k === 'e') {
        e.preventDefault();
        setOpenDrawer((d) => (d === 'extras' ? 'none' : 'extras'));
      } else if (k === 'w') {
        e.preventDefault();
        setOpenDrawer((d) => (d === 'wicket' ? 'none' : 'wicket'));
      } else if (k === 's') {
        e.preventDefault();
        handleSwapStrike();
      } else if (k === 'b' && bowlerPanelRef.current) {
        e.preventDefault();
        bowlerPanelRef.current.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  });

  const previousBallsInStrip =
    rebuilt.recentBalls.length > rebuilt.currentOverBalls.length
      ? rebuilt.recentBalls.slice(0, rebuilt.recentBalls.length - rebuilt.currentOverBalls.length)
      : [];

  return (
    <div className="min-h-screen bg-[#F5F7FB] text-slate-900">
      {/* Top Bar */}
      <header className="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div className="max-w-6xl mx-auto px-4 h-14 flex items-center justify-between gap-3">
          <div className="min-w-0">
            <div className="text-[11px] font-medium text-slate-500 truncate">
              {match.tournamentName} · {match.overs} Overs
            </div>
            <h1 className="text-sm sm:text-base font-bold text-[#0B1F4D] truncate">
              {match.teamA.short} vs {match.teamB.short}
            </h1>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            <button
              type="button"
              onClick={() => setShowNewMatch(true)}
              className="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-[#0B1F4D] bg-slate-100 hover:bg-slate-200 rounded-lg cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" />
              <span>New Match</span>
            </button>
          </div>
        </div>
      </header>

      <main className="max-w-6xl mx-auto px-3 sm:px-4 py-3 sm:py-4 space-y-3 sm:space-y-4">
        {/* Innings Switcher (when 2nd innings exists) */}
        {match.innings.length > 1 && (
          <div className="flex items-center gap-1.5 p-1 bg-slate-200/70 rounded-lg w-fit">
            {match.innings.map((inn) => {
              const t = getTeamById(match, inn.battingTeamId);
              const isAct = inn.inningsNumber === match.activeInningsNumber;
              return (
                <button
                  key={inn.inningsNumber}
                  type="button"
                  onClick={() => handleSwitchInnings(inn.inningsNumber)}
                  className={`px-3 py-1.5 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                    isAct
                      ? 'bg-[#0B1F4D] text-white'
                      : 'text-slate-700 hover:text-[#0B1F4D]'
                  }`}
                >
                  Inn {inn.inningsNumber}: {t.short}
                </button>
              );
            })}
          </div>
        )}

        {/* Result Banner */}
        {match.resultSummary && (
          <div className="bg-emerald-50 border border-emerald-200 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2.5 text-emerald-900">
              <Trophy className="w-5 h-5 text-emerald-600 shrink-0" />
              <span className="text-sm sm:text-base font-bold">{match.resultSummary}</span>
            </div>
            <button
              type="button"
              onClick={() => {
                setMatch(createDefaultMatch());
                setFeedback(null);
              }}
              className="px-3.5 py-2 text-xs font-semibold text-white bg-emerald-700 hover:bg-emerald-800 rounded-lg cursor-pointer"
            >
              Reset Demo
            </button>
          </div>
        )}

        {/* Innings Break Banner */}
        {match.status === 'innings_break' && activeInnings.inningsNumber === 1 && (
          <div className="bg-orange-50 border border-orange-200 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div className="text-sm font-semibold text-orange-950">
              Innings 1 complete · Target for {bowlingTeam.name}:{' '}
              <span className="hk-tabular font-bold">{rebuilt.totalRuns + 1}</span>
            </div>
            <button
              type="button"
              onClick={handleEndOrStartNext}
              className="px-4 py-2 text-xs font-bold text-white bg-[#FF7A00] hover:bg-[#e56d00] rounded-lg cursor-pointer"
            >
              Start 2nd Innings
            </button>
          </div>
        )}

        {/* Scoreboard Hero */}
        <section
          key={lastAnim?.kind === 'boundary' ? `hero-${lastAnim.id}` : 'hero-static'}
          className={`rounded-2xl bg-gradient-to-br from-[#0B1F4D] to-[#132E6E] text-white p-4 sm:p-5 shadow-sm ${
            lastAnim?.kind === 'boundary' ? 'hk-anim-hero-boundary' : ''
          }`}
        >
          <div className="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
            <div>
              <div className="flex items-center gap-2 text-xs uppercase tracking-wider text-blue-200 font-semibold">
                <span>{battingTeam.name}</span>
                {rebuilt.freeHitPending && (
                  <>
                    <span aria-hidden="true">·</span>
                    <span className="text-[#FF9D3B] font-extrabold">FREE HIT</span>
                  </>
                )}
              </div>

              <div className="flex items-baseline gap-3 mt-1 flex-wrap">
                <div
                  key={lastAnim ? `score-${lastAnim.id}` : 'score-static'}
                  className={`text-4xl sm:text-5xl font-extrabold tracking-tight hk-tabular leading-none ${
                    lastAnim?.kind === 'boundary'
                      ? 'hk-anim-score-boundary'
                      : lastAnim?.kind === 'run'
                        ? 'hk-anim-score-run'
                        : lastAnim?.kind === 'wicket'
                          ? 'hk-anim-score-wicket'
                          : ''
                  }`}
                >
                  {rebuilt.totalRuns}/{rebuilt.wicketsLost}
                </div>
                <div className="text-base sm:text-lg font-semibold text-blue-100 hk-tabular">
                  {rebuilt.oversText}
                  <span className="text-blue-300 font-normal"> / {activeInnings.maxOvers}.0 ov</span>
                </div>
              </div>

              <div className="text-xs text-blue-200 mt-2 hk-tabular">
                CRR <strong className="text-white">{rebuilt.runRate.toFixed(2)}</strong>
                <span className="mx-2 text-blue-400">·</span>
                P&rsquo;ship <strong className="text-white">{rebuilt.partnershipRuns}</strong> ({rebuilt.partnershipBalls})
                <span className="mx-2 text-blue-400">·</span>
                Extras <strong className="text-white">{rebuilt.extrasTotal}</strong>
              </div>
            </div>

            {targetRuns !== null ? (
              <div className="bg-white/10 border border-white/15 rounded-xl px-3.5 py-2.5 sm:text-right">
                <div className="text-[11px] uppercase tracking-wider text-blue-200 font-semibold">
                  Target {targetRuns}
                </div>
                <div className="text-sm sm:text-base font-bold text-white hk-tabular">
                  Need {runsNeeded} off {ballsRemaining} ball{ballsRemaining === 1 ? '' : 's'}
                </div>
                {requiredRunRate !== null && (
                  <div className="text-xs text-blue-200 hk-tabular">
                    RRR <strong className="text-white">{requiredRunRate.toFixed(2)}</strong>
                  </div>
                )}
              </div>
            ) : (
              <div className="text-xs text-blue-200 sm:text-right hk-tabular">
                <div>
                  Boundaries: <strong className="text-white">{rebuilt.fours}</strong> fours ·{' '}
                  <strong className="text-white">{rebuilt.sixes}</strong> sixes
                </div>
                <div className="mt-1">
                  Bowling: <strong className="text-white">{bowlingTeam.name}</strong>
                </div>
              </div>
            )}
          </div>

          {rebuilt.freeHitPending && (
            <div className="mt-3 px-3 py-2 rounded-lg bg-[#FF7A00]/25 border border-[#FF7A00]/50 text-xs font-semibold text-white">
              Free Hit active — only Run Out, Retired Hurt/Out, Obstructing, or Hit Twice can dismiss a batter.
            </div>
          )}
        </section>

        {/* Main 2-Column Console */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-3 sm:gap-4 items-start">
          {/* LEFT: Crease, Over Strip, Keypad */}
          <div className="lg:col-span-8 space-y-3 sm:space-y-4">
            {/* Active Crease + One-Tap Swap Strike */}
            <section className="bg-white rounded-xl border border-slate-200 overflow-hidden grid grid-cols-[1fr_auto] sm:grid-cols-[1fr_auto_1fr]">
              <div className="p-3 sm:p-3.5 border-l-4 border-l-[#FF7A00] bg-orange-50/40 min-w-0 border-b sm:border-b-0 border-slate-100">
                <div className="text-[11px] font-bold uppercase tracking-wide text-[#C2410C]">
                  Striker *
                </div>
                <div className="text-sm font-bold text-[#0B1F4D] truncate">
                  {playerName(rebuilt.strikerId)}
                </div>
                <div className="text-xs text-slate-600 hk-tabular mt-0.5">
                  <strong className="text-[#0B1F4D]">{strikerStat.runs}</strong> ({strikerStat.balls}) · 4s:{strikerStat.fours} · 6s:{strikerStat.sixes}
                </div>
              </div>

              <button
                type="button"
                onClick={handleSwapStrike}
                disabled={!isScoringAllowed}
                title="Swap Strike (Shortcut: S)"
                aria-label="Swap striker and non-striker"
                className="row-span-2 sm:row-span-1 px-3 sm:px-3.5 flex items-center justify-center bg-slate-50 hover:bg-[#0B1F4D] hover:text-white text-[#0B1F4D] border-l sm:border-r border-slate-200 transition-colors disabled:opacity-40 cursor-pointer"
              >
                <ArrowLeftRight className="w-5 h-5" />
              </button>

              <div className="p-3 sm:p-3.5 min-w-0">
                <div className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                  Non-Striker
                </div>
                <div className="text-sm font-bold text-[#0B1F4D] truncate">
                  {playerName(rebuilt.nonStrikerId)}
                </div>
                <div className="text-xs text-slate-600 hk-tabular mt-0.5">
                  <strong className="text-[#0B1F4D]">{nonStrikerStat.runs}</strong> ({nonStrikerStat.balls}) · 4s:{nonStrikerStat.fours} · 6s:{nonStrikerStat.sixes}
                </div>
              </div>
            </section>

            {/* End-of-Over Bowler Prompt */}
            {bowlerSwapNeeded && (
              <div
                role="alert"
                className="bg-amber-50 border border-amber-300 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-amber-950"
              >
                <div>
                  <div className="text-xs font-bold">
                    End of Over {Math.floor(rebuilt.legalBalls / bpo)} — Pick Next Bowler
                  </div>
                  <div className="text-xs text-amber-800">
                    {playerName(rebuilt.previousOverBowlerId!)} bowled the last over and cannot bowl again right away.
                  </div>
                </div>
                <button
                  type="button"
                  onClick={() =>
                    bowlerPanelRef.current?.scrollIntoView({ behavior: 'smooth', block: 'center' })
                  }
                  className="px-3 py-1.5 text-xs font-bold text-white bg-[#FF7A00] hover:bg-[#e56d00] rounded-lg cursor-pointer"
                >
                  Choose Bowler
                </button>
              </div>
            )}

            {/* Current Over Tracker */}
            <section className="bg-white rounded-xl border border-slate-200 p-3 sm:p-3.5">
              <div className="flex items-center justify-between gap-2 mb-2">
                <span className="text-xs font-bold text-[#0B1F4D]">
                  Over {displayOverNo}{' '}
                  <span className="font-normal text-slate-500">
                    · {ballsLeftInOver} legal ball{ballsLeftInOver === 1 ? '' : 's'} left
                  </span>
                </span>
                <span className="text-[11px] text-slate-500 truncate">
                  {playerName(rebuilt.bowlerId)}
                </span>
              </div>

              <div className="flex flex-wrap items-center gap-1.5">
                {rebuilt.currentOverBalls.map((ev, idx) => {
                  const isNewest = lastAnim !== null && idx === rebuilt.currentOverBalls.length - 1;
                  const enterCls = isNewest
                    ? ev.dismissal
                      ? 'hk-ball-enter-wicket'
                      : ev.isFour || ev.isSix
                        ? 'hk-ball-enter-boundary'
                        : 'hk-ball-enter'
                    : '';
                  return (
                    <span
                      key={ev.id}
                      className={`inline-flex items-center justify-center min-w-[36px] h-9 px-2 rounded-full text-xs font-bold border hk-tabular ${chipColor(ev)} ${enterCls}`}
                    >
                      {ev.label}
                    </span>
                  );
                })}
                {Array.from({ length: ballsLeftInOver }).map((_, idx) => (
                  <span
                    key={`slot-${idx}`}
                    aria-hidden="true"
                    className="inline-block w-9 h-9 rounded-full border-2 border-dashed border-slate-200 bg-slate-50"
                  />
                ))}
              </div>

              {previousBallsInStrip.length > 0 && (
                <div className="flex flex-wrap items-center gap-1.5 mt-2.5 pt-2.5 border-t border-dashed border-slate-200">
                  {previousBallsInStrip.map((ev) => (
                    <span
                      key={ev.id}
                      className={`inline-flex items-center justify-center min-w-[28px] h-7 px-1.5 rounded-full text-[11px] font-bold border hk-tabular opacity-80 ${chipColor(ev)}`}
                    >
                      {ev.label}
                    </span>
                  ))}
                </div>
              )}
            </section>

            {/* Feedback Banner */}
            {feedback && (
              <div
                role="status"
                className={`rounded-xl px-4 py-2.5 text-xs font-semibold border ${
                  feedback.tone === 'error'
                    ? 'bg-red-50 border-red-200 text-red-800'
                    : feedback.tone === 'success'
                      ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                      : 'bg-blue-50 border-blue-200 text-[#0B1F4D]'
                }`}
              >
                {feedback.text}
              </div>
            )}

            {/* Quick Scoring Keypad */}
            <section className="bg-white rounded-xl border border-slate-200 p-3 sm:p-4">
              <div className="flex items-center justify-between mb-2">
                <h2 className="text-xs font-bold uppercase tracking-wider text-slate-500">
                  Quick Runs
                </h2>
                <span className="text-[11px] text-slate-400 hidden sm:inline">
                  One tap records delivery
                </span>
              </div>

              <div className="grid grid-cols-3 sm:grid-cols-6 gap-2 mb-3">
                {[
                  { runs: 0, label: 'DOT', sub: '0', boundary: false },
                  { runs: 1, label: '1', sub: 'run', boundary: false },
                  { runs: 2, label: '2', sub: 'runs', boundary: false },
                  { runs: 3, label: '3', sub: 'runs', boundary: false },
                  { runs: 4, label: '4', sub: 'FOUR', boundary: true },
                  { runs: 6, label: '6', sub: 'SIX', boundary: true },
                ].map((btn) => (
                  <button
                    key={btn.runs}
                    type="button"
                    disabled={!isScoringAllowed}
                    onClick={() => recordQuickBall('none', btn.runs, 0, 0, btn.boundary)}
                    className={`min-h-[58px] rounded-xl border font-bold flex flex-col items-center justify-center transition-transform active:scale-95 disabled:opacity-40 cursor-pointer ${
                      btn.boundary
                        ? 'bg-[#0B1F4D] border-[#0B1F4D] text-white hover:bg-[#071535]'
                        : 'bg-white border-slate-200 text-[#0B1F4D] hover:bg-slate-50'
                    }`}
                  >
                    <span className="text-xl leading-none hk-tabular">{btn.label}</span>
                    <span
                      className={`text-[10px] font-semibold mt-0.5 tracking-wide ${
                        btn.boundary ? 'text-blue-200' : 'text-slate-400'
                      }`}
                    >
                      {btn.sub}
                    </span>
                  </button>
                ))}
              </div>

              <div className="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                Extras &amp; Wicket
              </div>

              <div className="grid grid-cols-4 sm:grid-cols-7 gap-2">
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => recordQuickBall('wide', 0, 0)}
                  className="min-h-[50px] rounded-xl bg-orange-50 border border-orange-200 text-[#C2410C] hover:bg-orange-100 text-xs sm:text-sm font-bold disabled:opacity-40 cursor-pointer"
                >
                  WD
                </button>
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => recordQuickBall('no_ball', 0, 0)}
                  className="min-h-[50px] rounded-xl bg-orange-50 border border-orange-200 text-[#C2410C] hover:bg-orange-100 text-xs sm:text-sm font-bold disabled:opacity-40 cursor-pointer"
                >
                  NB
                </button>
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => recordQuickBall('bye', 0, 1)}
                  className="min-h-[50px] rounded-xl bg-orange-50 border border-orange-200 text-[#C2410C] hover:bg-orange-100 text-xs sm:text-sm font-bold disabled:opacity-40 cursor-pointer"
                >
                  1 B
                </button>
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => recordQuickBall('leg_bye', 0, 1)}
                  className="min-h-[50px] rounded-xl bg-orange-50 border border-orange-200 text-[#C2410C] hover:bg-orange-100 text-xs sm:text-sm font-bold disabled:opacity-40 cursor-pointer"
                >
                  1 LB
                </button>
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => recordQuickBall('penalty', 0, 0, 5)}
                  className="min-h-[50px] rounded-xl bg-orange-50 border border-orange-200 text-[#C2410C] hover:bg-orange-100 text-xs font-bold disabled:opacity-40 cursor-pointer"
                >
                  +5 P
                </button>
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => setOpenDrawer((d) => (d === 'extras' ? 'none' : 'extras'))}
                  className={`min-h-[50px] rounded-xl border text-xs font-bold inline-flex items-center justify-center gap-0.5 disabled:opacity-40 cursor-pointer ${
                    openDrawer === 'extras'
                      ? 'bg-[#0B1F4D] border-[#0B1F4D] text-white'
                      : 'bg-slate-100 border-slate-300 text-[#0B1F4D] hover:bg-slate-200'
                  }`}
                >
                  <span>More</span>
                  {openDrawer === 'extras' ? (
                    <ChevronUp className="w-3.5 h-3.5" />
                  ) : (
                    <ChevronDown className="w-3.5 h-3.5" />
                  )}
                </button>
                <button
                  type="button"
                  disabled={!isScoringAllowed}
                  onClick={() => setOpenDrawer((d) => (d === 'wicket' ? 'none' : 'wicket'))}
                  className="col-span-2 sm:col-span-1 min-h-[50px] rounded-xl bg-red-600 hover:bg-red-700 border border-red-600 text-white text-sm font-extrabold tracking-wide disabled:opacity-40 cursor-pointer"
                >
                  WICKET
                </button>
              </div>

              {/* Extras Modifier Drawer */}
              {openDrawer === 'extras' && (
                <div className="mt-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-[#0B1F4D]">Extras Quick Picker</span>
                    <button
                      type="button"
                      onClick={() => setOpenDrawer('none')}
                      className="text-xs font-medium text-slate-500 hover:text-[#0B1F4D] cursor-pointer"
                    >
                      Close
                    </button>
                  </div>

                  <div className="grid grid-cols-[62px_1fr] items-center gap-2">
                    <span className="text-[11px] font-bold uppercase text-slate-500">Wide</span>
                    <div className="flex flex-wrap gap-1.5">
                      {[0, 1, 2, 3, 4].map((ex) => (
                        <button
                          key={`wd-${ex}`}
                          type="button"
                          onClick={() => recordQuickBall('wide', 0, ex)}
                          className="min-h-[40px] px-3 rounded-lg bg-white border border-orange-300 text-[#C2410C] text-xs font-bold hover:bg-orange-50 cursor-pointer"
                        >
                          {ex === 0 ? 'WD' : `WD+${ex}`}
                        </button>
                      ))}
                    </div>
                  </div>

                  <div className="grid grid-cols-[62px_1fr] items-center gap-2">
                    <span className="text-[11px] font-bold uppercase text-slate-500">No Ball</span>
                    <div className="flex flex-wrap gap-1.5">
                      {[0, 1, 2, 3, 4, 6].map((r) => (
                        <button
                          key={`nb-${r}`}
                          type="button"
                          onClick={() => recordQuickBall('no_ball', r, 0, 0, r === 4 || r === 6)}
                          className="min-h-[40px] px-3 rounded-lg bg-white border border-orange-300 text-[#C2410C] text-xs font-bold hover:bg-orange-50 cursor-pointer"
                        >
                          {r === 0 ? 'NB' : `NB+${r}`}
                        </button>
                      ))}
                    </div>
                  </div>

                  <div className="grid grid-cols-[62px_1fr] items-center gap-2">
                    <span className="text-[11px] font-bold uppercase text-slate-500">Byes</span>
                    <div className="flex flex-wrap gap-1.5">
                      {[1, 2, 3, 4].map((ex) => (
                        <button
                          key={`b-${ex}`}
                          type="button"
                          onClick={() => recordQuickBall('bye', 0, ex)}
                          className="min-h-[40px] px-3 rounded-lg bg-white border border-orange-300 text-[#C2410C] text-xs font-bold hover:bg-orange-50 cursor-pointer"
                        >
                          {ex} B
                        </button>
                      ))}
                    </div>
                  </div>

                  <div className="grid grid-cols-[62px_1fr] items-center gap-2">
                    <span className="text-[11px] font-bold uppercase text-slate-500">Leg Bye</span>
                    <div className="flex flex-wrap gap-1.5">
                      {[1, 2, 3, 4].map((ex) => (
                        <button
                          key={`lb-${ex}`}
                          type="button"
                          onClick={() => recordQuickBall('leg_bye', 0, ex)}
                          className="min-h-[40px] px-3 rounded-lg bg-white border border-orange-300 text-[#C2410C] text-xs font-bold hover:bg-orange-50 cursor-pointer"
                        >
                          {ex} LB
                        </button>
                      ))}
                    </div>
                  </div>
                </div>
              )}

              {/* Interactive Wicket Drawer */}
              {openDrawer === 'wicket' && (
                <div className="mt-3 p-3.5 rounded-xl bg-red-50 border border-red-200 space-y-3">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-red-700">Record Wicket</span>
                    <button
                      type="button"
                      onClick={() => setOpenDrawer('none')}
                      className="text-xs font-medium text-slate-600 hover:text-red-700 cursor-pointer"
                    >
                      Cancel
                    </button>
                  </div>

                  <div className="grid grid-cols-3 gap-1.5">
                    {PRIMARY_DISMISSALS.map((dt) => {
                      const allowed = isDismissalAllowed(dt);
                      const selected = dismissalType === dt;
                      return (
                        <button
                          key={dt}
                          type="button"
                          disabled={!allowed}
                          onClick={() => {
                            setDismissalType(dt);
                            if (!NON_STRIKER_ALLOWED.includes(dt)) {
                              setDismissedSide('striker');
                            }
                          }}
                          className={`min-h-[42px] px-2 rounded-lg text-xs font-semibold border transition-colors cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed ${
                            selected
                              ? 'bg-red-600 border-red-600 text-white'
                              : 'bg-white border-red-200 text-[#0B1F4D] hover:border-red-400'
                          }`}
                        >
                          {DISMISSAL_LABELS[dt]}
                        </button>
                      );
                    })}
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div>
                      <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                        Dismissed Batter
                      </label>
                      <select
                        value={dismissedSide}
                        onChange={(e) => setDismissedSide(e.target.value as 'striker' | 'non_striker')}
                        className="w-full px-2.5 py-2 text-xs bg-white border border-slate-300 rounded-lg"
                      >
                        <option value="striker">{playerName(rebuilt.strikerId)} (Striker)</option>
                        <option
                          value="non_striker"
                          disabled={
                            dismissalType !== '' && !NON_STRIKER_ALLOWED.includes(dismissalType)
                          }
                        >
                          {playerName(rebuilt.nonStrikerId)} (Non-Striker)
                        </option>
                      </select>
                    </div>

                    {(!dismissalType || FIELDER_REQUIRED_TYPES.includes(dismissalType)) && (
                      <div>
                        <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                          Fielder / WK
                        </label>
                        <select
                          value={fielderId}
                          onChange={(e) => setFielderId(e.target.value)}
                          className="w-full px-2.5 py-2 text-xs bg-white border border-slate-300 rounded-lg"
                        >
                          <option value="">Optional</option>
                          {bowlingTeam.players.map((p) => (
                            <option key={p.id} value={p.id}>
                              {p.name}
                            </option>
                          ))}
                        </select>
                      </div>
                    )}

                    <div>
                      <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                        Incoming Batter
                      </label>
                      <select
                        value={incomingId}
                        onChange={(e) => setIncomingId(e.target.value)}
                        className="w-full px-2.5 py-2 text-xs bg-white border border-slate-300 rounded-lg"
                      >
                        <option value="">Auto-select next</option>
                        {availableIncoming.map((p) => (
                          <option key={p.id} value={p.id}>
                            {p.name}
                          </option>
                        ))}
                      </select>
                    </div>

                    <div className="grid grid-cols-2 gap-2">
                      <div>
                        <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                          Extra
                        </label>
                        <select
                          value={wicketExtra}
                          onChange={(e) => setWicketExtra(e.target.value as ExtraType)}
                          className="w-full px-2 py-2 text-xs bg-white border border-slate-300 rounded-lg"
                        >
                          <option value="none">Legal</option>
                          <option value="wide">Wide</option>
                          <option value="no_ball">No Ball</option>
                          <option value="bye">Bye</option>
                          <option value="leg_bye">Leg Bye</option>
                        </select>
                      </div>
                      <div>
                        <label className="block text-[11px] font-semibold text-slate-700 mb-1">
                          Runs
                        </label>
                        <select
                          value={wicketRuns}
                          onChange={(e) => setWicketRuns(Number(e.target.value))}
                          className="w-full px-2 py-2 text-xs bg-white border border-slate-300 rounded-lg"
                        >
                          {[0, 1, 2, 3, 4].map((r) => (
                            <option key={r} value={r}>
                              {r} run{r === 1 ? '' : 's'}
                            </option>
                          ))}
                        </select>
                      </div>
                    </div>
                  </div>

                  <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                    {dismissalType === 'run_out' ? (
                      <label className="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input
                          type="checkbox"
                          checked={crossedOnWicket}
                          onChange={(e) => setCrossedOnWicket(e.target.checked)}
                          className="rounded border-slate-300"
                        />
                        Batters crossed
                      </label>
                    ) : (
                      <span />
                    )}
                    <button
                      type="button"
                      onClick={handleConfirmWicket}
                      className="px-5 py-2.5 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-lg cursor-pointer"
                    >
                      Confirm Wicket
                    </button>
                  </div>
                </div>
              )}

              {/* Footer Match Actions */}
              <div className="flex flex-wrap items-center justify-between gap-2 mt-3 pt-3 border-t border-slate-100">
                <button
                  type="button"
                  onClick={handleUndo}
                  disabled={activeInnings.events.length === 0}
                  className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-amber-800 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-lg disabled:opacity-40 cursor-pointer"
                >
                  <RotateCcw className="w-3.5 h-3.5" />
                  Undo Last Ball
                </button>

                {isScoringAllowed && (
                  <button
                    type="button"
                    onClick={handleEndOrStartNext}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-red-700 bg-white hover:bg-red-50 border border-red-200 rounded-lg cursor-pointer"
                  >
                    <Flag className="w-3.5 h-3.5" />
                    {activeInnings.inningsNumber === 1 ? 'End Innings' : 'End Match'}
                  </button>
                )}
              </div>

              <div className="hidden lg:flex flex-wrap items-center gap-4 mt-2.5 pt-2.5 border-t border-slate-100 text-[11px] text-slate-500">
                <span>
                  <kbd className="px-1.5 py-0.5 bg-slate-100 border border-slate-300 rounded text-[#0B1F4D]">0-4, 6</kbd>{' '}
                  Runs
                </span>
                <span>
                  <kbd className="px-1.5 py-0.5 bg-slate-100 border border-slate-300 rounded text-[#0B1F4D]">E</kbd>{' '}
                  Extras
                </span>
                <span>
                  <kbd className="px-1.5 py-0.5 bg-slate-100 border border-slate-300 rounded text-[#0B1F4D]">W</kbd>{' '}
                  Wicket
                </span>
                <span>
                  <kbd className="px-1.5 py-0.5 bg-slate-100 border border-slate-300 rounded text-[#0B1F4D]">S</kbd>{' '}
                  Swap Strike
                </span>
                <span>
                  <kbd className="px-1.5 py-0.5 bg-slate-100 border border-slate-300 rounded text-[#0B1F4D]">B</kbd>{' '}
                  Bowler
                </span>
              </div>
            </section>
          </div>

          {/* RIGHT: Bowler Rotation Rail */}
          <aside
            ref={bowlerPanelRef}
            className="lg:col-span-4 bg-white rounded-xl border border-slate-200 p-3 sm:p-4 lg:sticky lg:top-[72px]"
          >
            <div className="flex items-center justify-between mb-2.5">
              <h2 className="text-sm font-bold text-[#0B1F4D]">Bowler Rotation</h2>
              {rebuilt.atStartOfNewOver && (
                <span className="text-xs font-bold text-[#C2410C]">New Over</span>
              )}
            </div>

            <div className="p-3 rounded-lg bg-[#F5F7FB] border-l-4 border-l-[#0B1F4D] mb-3">
              <div className="text-[10px] font-bold uppercase tracking-wider text-slate-500">
                Bowling Now
              </div>
              <div className="text-sm font-bold text-[#0B1F4D] truncate">
                {playerName(rebuilt.bowlerId)}
              </div>
              <div className="text-xs text-slate-600 hk-tabular mt-0.5">
                <strong className="text-[#0B1F4D]">
                  {bowlerStat.wickets}-{bowlerStat.runs}
                </strong>{' '}
                ({bowlerStat.oversText}) · M: {bowlerStat.maidens} · Econ{' '}
                {bowlerStat.economy.toFixed(2)}
              </div>
            </div>

            <div className="text-xs text-slate-500 mb-2">Tap a bowler to rotate:</div>
            <div className="space-y-1.5 max-h-[340px] overflow-y-auto pr-0.5">
              {bowlingTeam.players.map((p) => {
                const st = rebuilt.bowling.find((bw) => bw.playerId === p.id);
                const isActive = p.id === rebuilt.bowlerId;
                const isBlocked =
                  rebuilt.atStartOfNewOver &&
                  rebuilt.previousOverBowlerId !== null &&
                  p.id === rebuilt.previousOverBowlerId;

                return (
                  <button
                    key={p.id}
                    type="button"
                    disabled={!isScoringAllowed || isBlocked}
                    onClick={() => handleRotateBowler(p.id)}
                    className={`w-full min-h-[48px] px-3 py-2 rounded-lg border flex items-center justify-between gap-2 text-left transition-colors cursor-pointer disabled:cursor-not-allowed ${
                      isActive
                        ? 'bg-[#EEF2F9] border-[#0B1F4D]'
                        : isBlocked
                          ? 'bg-slate-50 border-slate-200 opacity-55'
                          : 'bg-white border-slate-200 hover:border-[#FF7A00] hover:bg-orange-50/40'
                    }`}
                  >
                    <div className="min-w-0">
                      <div className="text-xs font-bold text-[#0B1F4D] truncate">{p.name}</div>
                      <div className="text-[11px] text-slate-500 hk-tabular">
                        {st
                          ? `${st.wickets}-${st.runs} (${st.oversText}) · Econ ${st.economy.toFixed(2)}`
                          : '0-0 (0.0) · Econ 0.00'}
                      </div>
                    </div>
                    <span
                      className={`text-xs font-bold shrink-0 ${
                        isActive
                          ? 'text-[#0B1F4D]'
                          : isBlocked
                            ? 'text-slate-400'
                            : 'text-[#C2410C]'
                      }`}
                    >
                      {isBlocked ? 'Last over' : isActive ? 'Active' : 'Bowl'}
                    </span>
                  </button>
                );
              })}
            </div>

            <button
              type="button"
              onClick={() => {
                setMatch(createDefaultMatch());
                setFeedback({ text: 'Fresh match loaded.', tone: 'info' });
              }}
              className="w-full mt-3 pt-2.5 border-t border-slate-100 inline-flex items-center justify-center gap-1.5 text-xs font-semibold text-slate-500 hover:text-[#0B1F4D] cursor-pointer"
            >
              <RefreshCw className="w-3.5 h-3.5" />
              Reset Match
            </button>
          </aside>
        </div>

        {/* Full Scorecard Tabs */}
        <ScorecardView
          rebuilt={rebuilt}
          strikerId={rebuilt.strikerId}
          nonStrikerId={rebuilt.nonStrikerId}
          bowlerId={rebuilt.bowlerId}
          battingTeamName={battingTeam.name}
        />
      </main>

      {showNewMatch && (
        <NewMatchModal
          currentMatch={match}
          onClose={() => setShowNewMatch(false)}
          onCreate={(m) => {
            setMatch(m);
            setOpenDrawer('none');
            setFeedback(null);
            setShowNewMatch(false);
          }}
        />
      )}
    </div>
  );
}
