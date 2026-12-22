import { motion } from 'framer-motion';
import { Info } from 'lucide-react';
import { useEffect, useState } from 'react';
import { computeStandings, demoTeam, DEMO_FIXTURES, DEMO_RESULTS, DEMO_TOURNAMENT, StandingRow } from '../data/demoTournament';
import { useI18n } from '../lib/i18n';
import { PageSkeleton } from '../components/anim/Skeleton';

function fmtOvers(balls: number) {
  return `${Math.floor(balls / 6)}.${balls % 6}`;
}

function fmtDate(iso: string, lang: string) {
  try {
    return new Date(`${iso}T00:00:00`).toLocaleDateString(lang === 'hi' ? 'hi-IN' : 'en-IN', { day: 'numeric', month: 'short' });
  } catch {
    return iso;
  }
}

/** DEMO tournament view — sample data until connected to the PHP public API. */
export default function TournamentsPage() {
  const { t, lang } = useI18n();
  const [rows, setRows] = useState<StandingRow[] | null>(null);

  useEffect(() => {
    // Simulated fetch so the skeleton state is exercised; replace with API call when wired.
    const id = window.setTimeout(() => setRows(computeStandings()), 350);
    return () => window.clearTimeout(id);
  }, []);

  return (
    <div className="space-y-4">
      <div>
        <div className="flex items-center gap-2">
          <h1 className="text-xl font-black text-ink-strong">{DEMO_TOURNAMENT.name}</h1>
          <span className="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-extrabold uppercase text-[#3b2600]">Demo</span>
        </div>
        <p className="text-xs text-muted">{DEMO_TOURNAMENT.format}</p>
      </div>

      <div role="note" className="flex gap-2 rounded-2xl border border-amber-300 bg-amber-50 p-3 text-xs font-medium text-amber-900 dark:border-amber-400/40 dark:bg-amber-500/10 dark:text-amber-100">
        <Info className="mt-0.5 h-4 w-4 shrink-0" />
        <span>{t('tour.demo')}</span>
      </div>

      <section className="overflow-hidden rounded-2xl border border-line bg-surface">
        <h2 className="border-b border-line px-4 py-2.5 text-sm font-bold text-ink-strong">{t('tour.points')}</h2>
        {rows === null ? (
          <div className="p-3">
            <PageSkeleton />
          </div>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-left text-[13px] sm:text-sm">
              <thead>
                <tr className="bg-surface-2 text-[11px] uppercase tracking-wider text-muted">
                  <th className="py-2 pl-3 pr-1 font-semibold">#</th>
                  <th className="px-2 font-semibold">Team</th>
                  <th className="px-1.5 text-right font-semibold">P</th>
                  <th className="px-1.5 text-right font-semibold">W</th>
                  <th className="px-1.5 text-right font-semibold">L</th>
                  <th className="px-1.5 text-right font-semibold">T</th>
                  <th className="px-1.5 text-right font-semibold">Pts</th>
                  <th className="pl-1.5 pr-3 text-right font-semibold">NRR</th>
                </tr>
              </thead>
              <tbody>
                {rows.map((r, i) => (
                  <motion.tr
                    key={r.team.id}
                    initial={{ opacity: 0, x: -12 }}
                    animate={{ opacity: 1, x: 0 }}
                    transition={{ delay: i * 0.05 }}
                    className={`border-t border-line ${i < 4 ? '' : 'opacity-80'}`}
                  >
                    <td className="py-2.5 pl-3 pr-1 font-bold text-muted hk-tabular">{i + 1}</td>
                    <td className="px-1.5">
                      <span className="flex items-center gap-1.5 font-semibold leading-tight text-ink-strong">
                        <span className="h-2.5 w-2.5 shrink-0 rounded-full" style={{ backgroundColor: r.team.color }} />
                        {r.team.name}
                      </span>
                      <span className="mt-0.5 flex gap-0.5 pl-4">
                        {r.form.slice(-3).map((f, k) => (
                          <span
                            key={k}
                            className={`inline-flex h-4 w-4 items-center justify-center rounded text-[9px] font-black text-white ${f === 'W' ? 'bg-emerald-600' : f === 'L' ? 'bg-red-600' : 'bg-slate-500'}`}
                          >
                            {f}
                          </span>
                        ))}
                      </span>
                    </td>
                    <td className="px-1.5 text-right hk-tabular">{r.played}</td>
                    <td className="px-1.5 text-right hk-tabular">{r.won}</td>
                    <td className="px-1.5 text-right hk-tabular">{r.lost}</td>
                    <td className="px-1.5 text-right hk-tabular">{r.tied}</td>
                    <td className="px-1.5 text-right font-black text-ink-strong hk-tabular">{r.points}</td>
                    <td className={`pl-1.5 pr-3 text-right font-semibold hk-tabular ${r.nrr >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-red-700 dark:text-red-300'}`}>
                      {r.nrr >= 0 ? '+' : ''}
                      {r.nrr.toFixed(3)}
                    </td>
                  </motion.tr>
                ))}
              </tbody>
            </table>
            <p className="border-t border-line px-4 py-2 text-[11px] text-muted">
              NRR = runs scored ÷ overs faced − runs conceded ÷ overs bowled (all-out = full {DEMO_TOURNAMENT.maxOvers} overs). Top 4 qualify.
            </p>
          </div>
        )}
      </section>

      <section className="space-y-2">
        <h2 className="text-sm font-bold text-ink-strong">{t('tour.fixtures')}</h2>
        {DEMO_FIXTURES.map((f) => (
          <div key={f.id} className="flex items-center justify-between rounded-2xl border border-dashed border-line bg-surface px-4 py-3">
            <span className="text-sm font-semibold text-ink-strong">
              {demoTeam(f.teamA).short} vs {demoTeam(f.teamB).short}
            </span>
            <span className="text-xs text-muted">
              {fmtDate(f.date, lang)} · {f.venue}
            </span>
          </div>
        ))}
        {[...DEMO_RESULTS].reverse().map((r) => {
          const a = demoTeam(r.teamA);
          const b = demoTeam(r.teamB);
          const winner = r.aRuns > r.bRuns ? a : r.bRuns > r.aRuns ? b : null;
          const result = winner
            ? winner.id === a.id
              ? `${a.name} won by ${r.aRuns - r.bRuns} runs`
              : `${b.name} won by ${10 - r.bWkts} wkts`
            : 'Match tied';
          return (
            <div key={r.id} className="rounded-2xl border border-line bg-surface px-4 py-3">
              <div className="flex items-center justify-between text-sm">
                <span className="font-semibold text-ink-strong">
                  {a.short} <span className="hk-tabular">{r.aRuns}/{r.aWkts}</span> <span className="text-xs text-muted">({fmtOvers(r.aBalls)})</span>
                </span>
                <span className="font-semibold text-ink-strong">
                  {b.short} <span className="hk-tabular">{r.bRuns}/{r.bWkts}</span> <span className="text-xs text-muted">({fmtOvers(r.bBalls)})</span>
                </span>
              </div>
              <div className="mt-1 flex justify-between text-xs">
                <span className="font-semibold text-emerald-700 dark:text-emerald-300">{result}</span>
                <span className="text-muted">{fmtDate(r.date, lang)}</span>
              </div>
            </div>
          );
        })}
      </section>
    </div>
  );
}
