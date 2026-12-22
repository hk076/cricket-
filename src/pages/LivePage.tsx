import { AnimatePresence, motion } from 'framer-motion';
import { useMemo, useState } from 'react';
import { MatchState } from '../types/scoring';
import {
  ballChipTone,
  batterMilestone,
  bowlerMilestone,
  inningsViews,
  InningsView,
  liveWinProbability,
  overSeries,
  partnerships,
  runRateSeries,
  winProbSeries,
} from '../lib/analytics';
import { useI18n, TKey } from '../lib/i18n';
import ScoreHeader from '../components/match/ScoreHeader';
import ShareBar from '../components/match/ShareBar';
import ScorecardView from '../components/ScorecardView';
import MilestoneBadge from '../components/match/MilestoneBadge';
import MomCard from '../components/match/MomCard';
import {
  INN_COLORS,
  ManhattanChart,
  PartnershipBars,
  RunRateChart,
  WinProbabilityBar,
  WinProbabilityChart,
  WormChart,
} from '../components/graphs/Charts';

type Tab = 'live' | 'scorecard' | 'overs' | 'graphs' | 'squads';
const TABS: Array<{ key: Tab; label: TKey }> = [
  { key: 'live', label: 'live.tab.live' },
  { key: 'scorecard', label: 'live.tab.scorecard' },
  { key: 'overs', label: 'live.tab.overs' },
  { key: 'graphs', label: 'live.tab.graphs' },
  { key: 'squads', label: 'live.tab.squads' },
];

export default function LivePage({ match, onPoster }: { match: MatchState; onPoster: () => void }) {
  const { t } = useI18n();
  const [tab, setTab] = useState<Tab>('live');
  const views = useMemo(() => inningsViews(match), [match]);
  const active = views.find((v) => v.inn.inningsNumber === match.activeInningsNumber) || views[views.length - 1];
  const [innSel, setInnSel] = useState<number | null>(null);
  const selected = views.find((v) => v.inn.inningsNumber === innSel) || active;

  return (
    <div className="space-y-3">
      <div className="rounded-3xl bg-gradient-to-br from-[#0B1F4D] to-[#132E6E] p-4 shadow-sm sm:p-5">
        <ScoreHeader match={match} views={views} active={active} />
      </div>

      <div role="tablist" aria-label="Match center" className="hk-no-print sticky top-14 z-30 -mx-3 flex gap-1 overflow-x-auto bg-bg/95 px-3 py-2 backdrop-blur sm:mx-0 sm:px-0">
        {TABS.map(({ key, label }) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={tab === key}
            onClick={() => setTab(key)}
            className={`relative shrink-0 rounded-full px-3.5 py-2 text-xs font-bold cursor-pointer ${tab === key ? 'text-white' : 'text-muted'}`}
          >
            {tab === key && <motion.span layoutId="mc-tab" className="absolute inset-0 rounded-full bg-brand dark:bg-[#C2410C]" transition={{ type: 'spring', stiffness: 500, damping: 36 }} />}
            <span className="relative">{t(label)}</span>
          </button>
        ))}
      </div>

      {(tab === 'scorecard' || tab === 'overs') && views.length > 1 && (
        <InningsPicker views={views} value={selected.inn.inningsNumber} onChange={setInnSel} />
      )}

      <AnimatePresence mode="wait">
        <motion.div
          key={tab}
          initial={{ opacity: 0, y: 8 }}
          animate={{ opacity: 1, y: 0 }}
          exit={{ opacity: 0, y: -6 }}
          transition={{ duration: 0.2 }}
          className="space-y-3"
        >
          {tab === 'live' && <LiveTab match={match} active={active} onPoster={onPoster} />}
          {tab === 'scorecard' && (
            <>
              <ScorecardView
                key={selected.inn.inningsNumber}
                rebuilt={selected.rebuilt}
                strikerId={selected.rebuilt.strikerId}
                nonStrikerId={selected.rebuilt.nonStrikerId}
                bowlerId={selected.rebuilt.bowlerId}
                battingTeamName={selected.battingTeam.name}
              />
              <MomCard match={match} />
              <ShareBar match={match} onPoster={onPoster} />
            </>
          )}
          {tab === 'overs' && <OversTab view={selected} />}
          {tab === 'graphs' && <GraphsTab match={match} views={views} />}
          {tab === 'squads' && <SquadsTab match={match} views={views} />}
        </motion.div>
      </AnimatePresence>
    </div>
  );
}

function InningsPicker({ views, value, onChange }: { views: InningsView[]; value: number; onChange: (n: number) => void }) {
  return (
    <div className="flex w-fit gap-1 rounded-xl bg-surface-2 p-1">
      {views.map((v) => (
        <button
          key={v.inn.inningsNumber}
          type="button"
          onClick={() => onChange(v.inn.inningsNumber)}
          aria-pressed={value === v.inn.inningsNumber}
          className={`rounded-lg px-3 py-1.5 text-xs font-bold cursor-pointer ${value === v.inn.inningsNumber ? 'bg-surface text-ink-strong shadow-sm' : 'text-muted'}`}
        >
          Inn {v.inn.inningsNumber}: {v.battingTeam.short}
        </button>
      ))}
    </div>
  );
}

function LiveTab({ match, active, onPoster }: { match: MatchState; active: InningsView; onPoster: () => void }) {
  const { t } = useI18n();
  const { rebuilt, battingTeam, bowlingTeam } = active;
  const winP = liveWinProbability(match, active);
  const batters = [rebuilt.strikerId, rebuilt.nonStrikerId]
    .map((id) => rebuilt.batting.find((b) => b.playerId === id))
    .filter((b): b is NonNullable<typeof b> => !!b);
  const bowler = rebuilt.bowling.find((b) => b.playerId === rebuilt.bowlerId);
  const recent = rebuilt.recentBalls.slice(-12);

  return (
    <>
      {winP !== null && (
        <div className="rounded-2xl border border-line bg-surface p-4">
          <div className="mb-2 text-xs font-bold uppercase tracking-wider text-muted">{t('match.winProb')}</div>
          <WinProbabilityBar chasing={winP} chasingLabel={battingTeam.short} defendingLabel={bowlingTeam.short} />
          <p className="mt-1.5 text-[10.5px] text-muted">Estimate from runs needed, balls & wickets left (see analytics.ts).</p>
        </div>
      )}

      <div className="overflow-hidden rounded-2xl border border-line bg-surface">
        <table className="w-full text-left">
          <thead>
            <tr className="bg-surface-2 text-[11px] uppercase tracking-wider text-muted">
              <th className="py-2 pl-4 pr-2 font-semibold">{t('match.batting')}</th>
              <th className="px-2 text-right font-semibold">R</th>
              <th className="px-2 text-right font-semibold">B</th>
              <th className="px-2 text-right font-semibold">4s</th>
              <th className="px-2 text-right font-semibold">6s</th>
              <th className="pl-2 pr-4 text-right font-semibold">SR</th>
            </tr>
          </thead>
          <tbody>
            {batters.map((b) => (
              <tr key={b.playerId} className="border-t border-line">
                <td className="py-2.5 pl-4 pr-2 text-sm font-semibold text-ink-strong">
                  {b.name}
                  {b.playerId === rebuilt.strikerId ? ' *' : ''}
                  <MilestoneBadge m={batterMilestone(b)} />
                </td>
                <td className="px-2 text-right text-sm font-bold text-ink-strong hk-tabular">{b.runs}</td>
                <td className="px-2 text-right text-sm text-muted hk-tabular">{b.balls}</td>
                <td className="px-2 text-right text-sm text-muted hk-tabular">{b.fours}</td>
                <td className="px-2 text-right text-sm text-muted hk-tabular">{b.sixes}</td>
                <td className="pl-2 pr-4 text-right text-xs text-muted hk-tabular">{b.strikeRate.toFixed(1)}</td>
              </tr>
            ))}
            {bowler && (
              <tr className="border-t border-line bg-surface-2/60">
                <td className="py-2.5 pl-4 pr-2 text-sm font-semibold text-ink-strong">
                  <span className="mr-1 text-[10px] font-bold uppercase text-muted">{t('match.bowling')}</span>
                  {bowler.name}
                  <MilestoneBadge m={bowlerMilestone(bowler)} />
                </td>
                <td colSpan={5} className="pl-2 pr-4 text-right text-sm font-bold text-ink-strong hk-tabular">
                  {bowler.wickets}-{bowler.runs} <span className="font-normal text-muted">({bowler.oversText}) · Econ {bowler.economy.toFixed(2)}</span>
                </td>
              </tr>
            )}
          </tbody>
        </table>
        <div className="border-t border-line px-4 py-2.5 text-xs text-muted hk-tabular">
          {t('match.partnership')}: <strong className="text-ink-strong">{rebuilt.partnershipRuns}</strong> ({rebuilt.partnershipBalls}) · Extras{' '}
          <strong className="text-ink-strong">{rebuilt.extrasTotal}</strong>
        </div>
      </div>

      <div className="rounded-2xl border border-line bg-surface p-4">
        <div className="mb-2 text-xs font-bold uppercase tracking-wider text-muted">{t('match.recent')}</div>
        <div className="flex flex-wrap gap-1.5">
          <AnimatePresence initial={false}>
            {recent.map((ev) => (
              <motion.span
                key={ev.id}
                layout
                initial={{ x: 30, opacity: 0, scale: 0.6 }}
                animate={{ x: 0, opacity: 1, scale: 1 }}
                exit={{ opacity: 0, scale: 0.4 }}
                transition={{ type: 'spring', stiffness: 480, damping: 28 }}
                className={`inline-flex h-9 min-w-[36px] items-center justify-center rounded-full border px-2 text-xs font-bold hk-tabular ${ballChipTone(ev)}`}
                title={`Over ${ev.overLabel}`}
              >
                {ev.label}
              </motion.span>
            ))}
          </AnimatePresence>
          {recent.length === 0 && <span className="text-xs text-muted">—</span>}
        </div>
      </div>

      <ShareBar match={match} onPoster={onPoster} />
    </>
  );
}

function OversTab({ view }: { view: InningsView }) {
  const overs = view.rebuilt.overSummaries; // newest first
  if (overs.length === 0) return <div className="rounded-2xl border border-line bg-surface p-8 text-center text-sm text-muted">No overs yet.</div>;
  return (
    <ul className="space-y-2">
      {overs.map((ov, i) => (
        <motion.li
          key={ov.overNumber}
          initial={{ opacity: 0, x: -10 }}
          animate={{ opacity: 1, x: 0 }}
          transition={{ delay: Math.min(i, 10) * 0.03 }}
          className="rounded-2xl border border-line bg-surface p-3"
        >
          <div className="mb-2 flex items-center justify-between text-sm">
            <span className="font-bold text-ink-strong">
              Over {ov.overNumber} <span className="font-normal text-muted">· {ov.bowlerName}</span>
            </span>
            <span className="text-xs font-bold text-ink-strong hk-tabular">
              {ov.runs} runs{ov.wickets ? ` · ${ov.wickets}W` : ''}
            </span>
          </div>
          <div className="flex flex-wrap gap-1.5">
            {ov.balls.map((ev) => (
              <span key={ev.id} className={`inline-flex h-8 min-w-[32px] items-center justify-center rounded-full border px-1.5 text-xs font-bold hk-tabular ${ballChipTone(ev)}`}>
                {ev.label}
              </span>
            ))}
          </div>
        </motion.li>
      ))}
    </ul>
  );
}

function GraphsTab({ match, views }: { match: MatchState; views: InningsView[] }) {
  const { t } = useI18n();
  const labels = views.map((v) => v.battingTeam.short);
  const overs = views.map((v) => overSeries(v.inn));
  const rates = views.map((v) => runRateSeries(v.inn));
  const wp = winProbSeries(match);
  const inn2 = views.find((v) => v.inn.inningsNumber === 2);
  return (
    <div className="grid gap-3 lg:grid-cols-2">
      <WormChart title={t('graph.worm')} series={overs} labels={labels} maxOvers={match.overs} />
      <ManhattanChart title={t('graph.manhattan')} series={overs} labels={labels} maxOvers={match.overs} />
      <RunRateChart title={t('graph.runRate')} series={rates} labels={labels} maxOvers={match.overs} />
      <WinProbabilityChart
        title={t('match.winProb')}
        series={wp}
        chasingLabel={inn2?.battingTeam.short || labels[1] || 'Chasing'}
        defendingLabel={inn2?.bowlingTeam.short || labels[0] || 'Defending'}
        maxOvers={match.overs}
      />
      {views.map((v, i) => (
        <PartnershipBars key={v.inn.inningsNumber} title={`${t('graph.partnerships')} · ${v.battingTeam.short}`} data={partnerships(match, v.inn)} color={INN_COLORS[i]} />
      ))}
    </div>
  );
}

function SquadsTab({ match, views }: { match: MatchState; views: InningsView[] }) {
  const batted = new Set(views.flatMap((v) => v.rebuilt.batting.map((b) => b.playerId)));
  const bowled = new Set(views.flatMap((v) => v.rebuilt.bowling.filter((b) => b.legalBalls > 0).map((b) => b.playerId)));
  return (
    <div className="grid gap-3 sm:grid-cols-2">
      {[match.teamA, match.teamB].map((team, i) => (
        <div key={team.id} className="overflow-hidden rounded-2xl border border-line bg-surface">
          <div className="flex items-center justify-between border-b border-line px-4 py-2.5" style={{ borderTop: `3px solid ${INN_COLORS[i]}` }}>
            <span className="text-sm font-bold text-ink-strong">{team.name}</span>
            <span className="text-xs font-bold text-muted">{team.short}</span>
          </div>
          <ul>
            {team.players.map((p, k) => (
              <li key={p.id} className="flex items-center justify-between border-b border-line/60 px-4 py-2 text-sm last:border-b-0">
                <span className="text-ink">
                  <span className="mr-2 inline-block w-4 text-right text-xs text-muted hk-tabular">{k + 1}</span>
                  {p.name}
                </span>
                <span className="flex items-center gap-1.5 text-[10px] font-bold uppercase">
                  {batted.has(p.id) && <span className="rounded bg-sky-100 px-1 text-sky-800 dark:bg-sky-500/20 dark:text-sky-200">bat</span>}
                  {bowled.has(p.id) && <span className="rounded bg-violet-100 px-1 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200">bowl</span>}
                  <span className="text-muted">{p.role}</span>
                </span>
              </li>
            ))}
          </ul>
        </div>
      ))}
    </div>
  );
}
