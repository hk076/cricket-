import { motion } from 'framer-motion';
import { useMemo } from 'react';
import { MatchState } from '../types/scoring';
import { batterMilestone, bowlerMilestone, inningsViews, manOfTheMatchCandidates } from '../lib/analytics';
import { useI18n } from '../lib/i18n';
import AnimatedNumber from '../components/anim/AnimatedNumber';
import MilestoneBadge from '../components/match/MilestoneBadge';
import MomCard from '../components/match/MomCard';

export default function StatsPage({ match }: { match: MatchState }) {
  const { t } = useI18n();
  const views = useMemo(() => inningsViews(match), [match]);

  const teamOf = (id: number) => (match.teamA.players.some((p) => p.id === id) ? match.teamA.short : match.teamB.short);
  const batters = views
    .flatMap((v) => v.rebuilt.batting)
    .filter((b) => b.balls > 0 || b.runs > 0)
    .sort((a, b) => b.runs - a.runs || a.balls - b.balls)
    .slice(0, 6);
  const bowlers = views
    .flatMap((v) => v.rebuilt.bowling)
    .filter((b) => b.legalBalls > 0)
    .sort((a, b) => b.wickets - a.wickets || a.economy - b.economy)
    .slice(0, 6);

  const allEvents = views.flatMap((v) => v.inn.events);
  const legal = allEvents.filter((e) => e.isLegal).length;
  const dots = allEvents.filter((e) => e.isLegal && e.totalRuns === 0).length;
  const totals = [
    { label: 'Runs', value: views.reduce((s, v) => s + v.rebuilt.totalRuns, 0) },
    { label: 'Wickets', value: views.reduce((s, v) => s + v.rebuilt.wicketsLost, 0) },
    { label: 'Fours', value: views.reduce((s, v) => s + v.rebuilt.fours, 0) },
    { label: 'Sixes', value: views.reduce((s, v) => s + v.rebuilt.sixes, 0) },
    { label: 'Extras', value: views.reduce((s, v) => s + v.rebuilt.extrasTotal, 0) },
    { label: 'Dot %', value: legal ? Math.round((dots / legal) * 100) : 0 },
  ];
  const milestones = [
    ...views.flatMap((v) => v.rebuilt.batting.map((b) => ({ id: `b${b.playerId}`, name: b.name, m: batterMilestone(b), text: `${b.runs} (${b.balls})` }))),
    ...views.flatMap((v) => v.rebuilt.bowling.map((b) => ({ id: `w${b.playerId}`, name: b.name, m: bowlerMilestone(b), text: `${b.wickets}/${b.runs}` }))),
  ].filter((x) => x.m);
  const mom = manOfTheMatchCandidates(match).slice(0, 5);

  return (
    <div className="space-y-4">
      <h1 className="text-xl font-black text-ink-strong">{t('stats.summary')}</h1>
      <div className="grid grid-cols-3 gap-2">
        {totals.map((x, i) => (
          <motion.div
            key={x.label}
            initial={{ opacity: 0, scale: 0.9 }}
            animate={{ opacity: 1, scale: 1 }}
            transition={{ delay: i * 0.04 }}
            className="rounded-2xl border border-line bg-surface p-3 text-center"
          >
            <div className="text-2xl font-black text-ink-strong hk-tabular">
              <AnimatedNumber value={x.value} />
            </div>
            <div className="text-[11px] font-semibold uppercase tracking-wide text-muted">{x.label}</div>
          </motion.div>
        ))}
      </div>

      <MomCard match={match} />

      <section className="rounded-2xl border border-line bg-surface">
        <h2 className="border-b border-line px-4 py-2.5 text-sm font-bold text-ink-strong">{t('stats.topBatters')}</h2>
        <ul>
          {batters.length === 0 && <li className="px-4 py-4 text-xs text-muted">—</li>}
          {batters.map((b) => (
            <li key={b.playerId} className="flex items-center justify-between border-b border-line/60 px-4 py-2.5 last:border-b-0">
              <span className="text-sm font-semibold text-ink-strong">
                {b.name} <span className="text-xs font-normal text-muted">{teamOf(b.playerId)}</span>
                <MilestoneBadge m={batterMilestone(b)} />
              </span>
              <span className="text-sm font-bold text-ink-strong hk-tabular">
                {b.runs}
                {b.isOut ? '' : '*'} <span className="text-xs font-normal text-muted">({b.balls}) SR {b.strikeRate.toFixed(0)}</span>
              </span>
            </li>
          ))}
        </ul>
      </section>

      <section className="rounded-2xl border border-line bg-surface">
        <h2 className="border-b border-line px-4 py-2.5 text-sm font-bold text-ink-strong">{t('stats.topBowlers')}</h2>
        <ul>
          {bowlers.length === 0 && <li className="px-4 py-4 text-xs text-muted">—</li>}
          {bowlers.map((b) => (
            <li key={b.playerId} className="flex items-center justify-between border-b border-line/60 px-4 py-2.5 last:border-b-0">
              <span className="text-sm font-semibold text-ink-strong">
                {b.name} <span className="text-xs font-normal text-muted">{teamOf(b.playerId)}</span>
                <MilestoneBadge m={bowlerMilestone(b)} />
              </span>
              <span className="text-sm font-bold text-ink-strong hk-tabular">
                {b.wickets}/{b.runs} <span className="text-xs font-normal text-muted">({b.oversText}) Econ {b.economy.toFixed(2)}</span>
              </span>
            </li>
          ))}
        </ul>
      </section>

      <section className="rounded-2xl border border-line bg-surface p-4">
        <h2 className="mb-2 text-sm font-bold text-ink-strong">{t('stats.milestones')}</h2>
        {milestones.length === 0 ? (
          <p className="text-xs text-muted">50 · 100 · 3W · 5W badges appear here as players reach them.</p>
        ) : (
          <ul className="flex flex-wrap gap-2">
            {milestones.map((x) => (
              <li key={x.id} className="rounded-xl bg-surface-2 px-3 py-1.5 text-xs font-semibold text-ink-strong">
                {x.name} {x.text}
                <MilestoneBadge m={x.m} />
              </li>
            ))}
          </ul>
        )}
      </section>

      <section className="rounded-2xl border border-line bg-surface p-4">
        <h2 className="mb-1 text-sm font-bold text-ink-strong">{t('match.mom')} — points</h2>
        <p className="mb-2 text-[11px] text-muted">
          Bat: 1/run, +1/4, +2/6, +10 (50), +25 (100), SR bonus · Bowl: 20/wkt, +10/maiden, +10 (3W), +20 (5W), economy bonus · Field: 8/catch, stumping, run-out · Winners ×1.1
        </p>
        <ol className="space-y-1">
          {mom.map((c, i) => (
            <li key={c.playerId} className="flex justify-between text-xs">
              <span className="text-ink">
                {i + 1}. <strong className="text-ink-strong">{c.name}</strong> ({c.teamShort}) <span className="text-muted">{c.summary}</span>
              </span>
              <strong className="text-ink-strong hk-tabular">{c.points}</strong>
            </li>
          ))}
        </ol>
      </section>
    </div>
  );
}
