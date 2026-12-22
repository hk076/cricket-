import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { Suspense, lazy, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { MatchState } from './types/scoring';
import { getActiveInnings, getTeamById, loadSavedMatch, saveMatch } from './engine/scoringEngine';
import { DISMISSAL_LABELS } from './types/scoring';
import { I18nProvider } from './lib/i18n';
import { useTheme } from './lib/theme';
import { Route, useHashRoute } from './lib/router';
import { haptic } from './lib/device';
import TopBar from './components/shell/TopBar';
import BottomNav from './components/shell/BottomNav';
import NewMatchModal from './components/NewMatchModal';
import CelebrationOverlay, { Celebration } from './components/anim/CelebrationOverlay';
import PosterModal from './components/match/PosterModal';
import PrintableScorecard from './components/match/PrintableScorecard';
import { PageSkeleton } from './components/anim/Skeleton';
import HomePage from './pages/HomePage';
import ScorerPage from './pages/ScorerPage';

// Secondary pages are code-split.
const LivePage = lazy(() => import('./pages/LivePage'));
const TournamentsPage = lazy(() => import('./pages/TournamentsPage'));
const StatsPage = lazy(() => import('./pages/StatsPage'));

export default function App() {
  return (
    <I18nProvider>
      <AppShell />
    </I18nProvider>
  );
}

/** Watches the match and fires a celebration when a new FOUR / SIX / WICKET is recorded or the match ends. */
function useCelebrations(match: MatchState) {
  const [celebration, setCelebration] = useState<Celebration | null>(null);
  const prev = useRef<{ inn: number; count: number; lastId: string | null; status: MatchState['status']; matchId: string } | null>(null);

  useEffect(() => {
    const inn = getActiveInnings(match);
    const last = inn.events[inn.events.length - 1] || null;
    const snap = { inn: inn.inningsNumber, count: inn.events.length, lastId: last?.id ?? null, status: match.status, matchId: match.id };
    const p = prev.current;
    prev.current = snap;
    if (!p || p.matchId !== snap.matchId) return; // first render or brand-new match

    const finished = (match.status === 'completed' || match.status === 'tied') && p.status !== match.status;
    if (finished) {
      haptic([80, 50, 80, 50, 160]);
      setCelebration({
        id: Date.now(),
        kind: 'win',
        title: match.status === 'tied' ? 'MATCH TIED' : 'CHAMPIONS!',
        subtitle: match.resultSummary || undefined,
      });
      return;
    }

    const isNewBall = p.inn === snap.inn && snap.count > p.count && snap.lastId !== p.lastId && last;
    if (!isNewBall || !last) return;
    const bat = getTeamById(match, inn.battingTeamId);
    const nameOf = (id: number) => bat.players.find((pl) => pl.id === id)?.name;
    if (last.dismissal && last.dismissal.type !== 'retired_hurt') {
      setCelebration({
        id: Date.now(),
        kind: 'wicket',
        title: 'WICKET!',
        subtitle: `${nameOf(last.dismissal.dismissedPlayerId) ?? ''} · ${DISMISSAL_LABELS[last.dismissal.type]}`,
      });
    } else if (last.isSix) {
      setCelebration({ id: Date.now(), kind: 'six', subtitle: nameOf(last.strikerId) });
    } else if (last.isFour) {
      setCelebration({ id: Date.now(), kind: 'four', subtitle: nameOf(last.strikerId) });
    }
  }, [match]);

  const clear = useCallback(() => setCelebration(null), []);
  return { celebration, clear };
}

function AppShell() {
  const { theme, toggle: toggleTheme } = useTheme();
  const { route, navigate } = useHashRoute();
  const reduce = useReducedMotion();
  const [match, setMatch] = useState<MatchState>(() => loadSavedMatch());
  const [showNewMatch, setShowNewMatch] = useState(false);
  const [showPoster, setShowPoster] = useState(false);
  const { celebration, clear } = useCelebrations(match);

  useEffect(() => {
    saveMatch(match);
  }, [match]);

  const subtitle = useMemo(
    () => `${match.teamA.short} vs ${match.teamB.short} · ${match.tournamentName}`,
    [match.teamA.short, match.teamB.short, match.tournamentName],
  );

  const page = (r: Route) => {
    switch (r) {
      case 'home':
        return <HomePage match={match} navigate={navigate} onPoster={() => setShowPoster(true)} />;
      case 'live':
        return <LivePage match={match} onPoster={() => setShowPoster(true)} />;
      case 'tournaments':
        return <TournamentsPage />;
      case 'stats':
        return <StatsPage match={match} />;
      case 'scorer':
        return <ScorerPage match={match} setMatch={setMatch} modalOpen={showNewMatch || showPoster} />;
    }
  };

  return (
    <div className="min-h-screen bg-bg text-ink">
      <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-surface focus:px-3 focus:py-2">
        Skip to content
      </a>
      <TopBar theme={theme} onToggleTheme={toggleTheme} onNewMatch={() => setShowNewMatch(true)} subtitle={subtitle} />

      <main id="main" className="hk-no-print mx-auto max-w-6xl px-3 pb-28 pt-3 sm:px-4 sm:pt-4">
        <AnimatePresence mode="wait" initial={false}>
          <motion.div
            key={route}
            initial={reduce ? { opacity: 0 } : { opacity: 0, y: 14 }}
            animate={{ opacity: 1, y: 0 }}
            exit={reduce ? { opacity: 0 } : { opacity: 0, y: -10 }}
            transition={{ duration: 0.22, ease: 'easeOut' }}
          >
            <Suspense fallback={<PageSkeleton />}>{page(route)}</Suspense>
          </motion.div>
        </AnimatePresence>
        <footer className="mt-8 text-center text-[11px] text-muted">
          HK COMPUTERS – RUNIJA · WE DESIGN | WE DEVELOP | WE DELIVER
        </footer>
      </main>

      <BottomNav route={route} onNavigate={navigate} isLive={match.status === 'live'} />

      {showNewMatch && (
        <NewMatchModal
          currentMatch={match}
          onClose={() => setShowNewMatch(false)}
          onCreate={(m) => {
            setMatch(m);
            setShowNewMatch(false);
            navigate('scorer');
          }}
        />
      )}

      <PosterModal match={match} open={showPoster} onClose={() => setShowPoster(false)} />
      <PrintableScorecard match={match} />
      <CelebrationOverlay celebration={celebration} onDone={clear} />
    </div>
  );
}
