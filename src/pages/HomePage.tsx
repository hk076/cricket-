import { motion } from 'framer-motion';
import { ArrowRight, BarChart3, ClipboardPen, Radio, Trophy } from 'lucide-react';
import { useMemo } from 'react';
import { MatchState } from '../types/scoring';
import { inningsViews, liveWinProbability, manOfTheMatchCandidates } from '../lib/analytics';
import { useI18n } from '../lib/i18n';
import type { Route } from '../lib/router';
import StadiumHero from '../components/three/StadiumHero';
import ScoreHeader from '../components/match/ScoreHeader';
import ShareBar from '../components/match/ShareBar';
import RemoteLiveFeed from '../components/match/RemoteLiveFeed';
import { WinProbabilityBar } from '../components/graphs/Charts';

interface Props {
  match: MatchState;
  navigate: (r: Route) => void;
  onPoster: () => void;
}

export default function HomePage({ match, navigate, onPoster }: Props) {
  const { t } = useI18n();
  const views = useMemo(() => inningsViews(match), [match]);
  const active = views.find((v) => v.inn.inningsNumber === match.activeInningsNumber) || views[views.length - 1];
  const winP = liveWinProbability(match, active);
  const mom = useMemo(() => manOfTheMatchCandidates(match)[0], [match]);

  const tiles = [
    { label: t('stats.summary'), value: `${views.reduce((s, v) => s + v.rebuilt.fours, 0)}×4 · ${views.reduce((s, v) => s + v.rebuilt.sixes, 0)}×6`, Icon: BarChart3, to: 'stats' as Route },
    { label: t('match.mom'), value: mom ? mom.name : '—', Icon: Trophy, to: 'stats' as Route },
  ];

  return (
    <div className="space-y-4">
      <div>
        <StadiumHero className="h-[300px] sm:h-[380px]">
          <div className="flex h-[300px] flex-col justify-end p-4 pb-14 sm:h-[380px] sm:p-6 sm:pb-16">
            <motion.h1
              className="text-[28px] font-black leading-tight text-white drop-shadow-[0_2px_8px_rgba(0,0,0,0.6)] sm:text-4xl"
              initial={{ opacity: 0, y: 16 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.5 }}
            >
              {t('app.title')}
              <span className="block text-xs font-semibold tracking-wide text-blue-100 sm:text-sm">{t('app.tagline')}</span>
            </motion.h1>
          </div>
        </StadiumHero>

        <motion.div
          className="relative z-10 mx-2 -mt-10 rounded-2xl bg-gradient-to-br from-[#0B1F4D] to-[#132E6E] p-4 shadow-xl ring-1 ring-white/10 sm:mx-6"
          initial={{ opacity: 0, y: 20 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.5, delay: 0.1 }}
        >
          <ScoreHeader match={match} views={views} active={active} />
          <div className="mt-4 grid grid-cols-2 gap-2">
            <button
              type="button"
              onClick={() => navigate('live')}
              className="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-white px-3 text-[13px] font-bold text-[#0B1F4D] hover:bg-blue-50 cursor-pointer"
            >
              <Radio className="h-4 w-4 shrink-0" /> {t('action.openLive')}
            </button>
            <button
              type="button"
              onClick={() => navigate('scorer')}
              className="inline-flex min-h-[44px] items-center justify-center gap-1.5 rounded-xl bg-[#C2410C] px-3 text-[13px] font-bold text-white hover:bg-[#9a3412] cursor-pointer"
            >
              <ClipboardPen className="h-4 w-4 shrink-0" /> {t('action.startScoring')}
            </button>
          </div>
        </motion.div>
      </div>

      {winP !== null && (
        <div className="rounded-2xl border border-line bg-surface p-4">
          <div className="mb-2 text-xs font-bold uppercase tracking-wider text-muted">{t('match.winProb')}</div>
          <WinProbabilityBar chasing={winP} chasingLabel={active.battingTeam.short} defendingLabel={active.bowlingTeam.short} />
        </div>
      )}

      <div className="grid grid-cols-2 gap-3">
        {tiles.map(({ label, value, Icon, to }, i) => (
          <motion.button
            key={label}
            type="button"
            onClick={() => navigate(to)}
            initial={{ opacity: 0, y: 10 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ delay: 0.15 + i * 0.06 }}
            className="rounded-2xl border border-line bg-surface p-3.5 text-left cursor-pointer"
          >
            <Icon className="mb-1.5 h-5 w-5 text-accent" />
            <div className="text-[11px] font-semibold uppercase tracking-wide text-muted">{label}</div>
            <div className="truncate text-sm font-bold text-ink-strong">{value}</div>
          </motion.button>
        ))}
      </div>

      <ShareBar match={match} onPoster={onPoster} />

      <RemoteLiveFeed />

      <button
        type="button"
        onClick={() => navigate('tournaments')}
        className="flex w-full items-center justify-between rounded-2xl border border-line bg-surface px-4 py-3.5 text-sm font-bold text-ink-strong cursor-pointer"
      >
        <span className="inline-flex items-center gap-2">
          <Trophy className="h-4 w-4 text-accent" /> {t('tour.points')}
        </span>
        <ArrowRight className="h-4 w-4 text-muted" />
      </button>
    </div>
  );
}
