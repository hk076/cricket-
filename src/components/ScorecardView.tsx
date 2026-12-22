import { useState } from 'react';
import { RebuiltInnings } from '../types/scoring';
import { batterMilestone, bowlerMilestone } from '../lib/analytics';
import MilestoneBadge from './match/MilestoneBadge';

interface ScorecardViewProps {
  rebuilt: RebuiltInnings;
  strikerId: number;
  nonStrikerId: number;
  bowlerId: number;
  battingTeamName: string;
}

type TabKey = 'batting' | 'bowling' | 'overs';

function ballStyle(ev: { dismissal?: unknown; isFour: boolean; isSix: boolean; extraType: string }): string {
  if (ev.dismissal) return 'bg-red-100 text-red-700 border-red-300';
  if (ev.isFour || ev.isSix) return 'bg-emerald-100 text-emerald-800 border-emerald-300';
  if (ev.extraType !== 'none') return 'bg-amber-100 text-amber-800 border-amber-300';
  return 'bg-slate-100 text-[#0B1F4D] border-slate-200';
}

export default function ScorecardView({
  rebuilt,
  strikerId,
  nonStrikerId,
  bowlerId,
  battingTeamName,
}: ScorecardViewProps) {
  const [tab, setTab] = useState<TabKey>('batting');

  return (
    <div className="hk-legacy">
    <section className="bg-white rounded-xl border border-slate-200 overflow-hidden">
      <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-slate-100">
        <h2 className="text-sm font-bold text-[#0B1F4D]">
          Scorecard · {battingTeamName}
        </h2>
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-lg" role="tablist">
          {([
            ['batting', 'Batting'],
            ['bowling', 'Bowling'],
            ['overs', 'Overs'],
          ] as [TabKey, string][]).map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={tab === key}
              onClick={() => setTab(key)}
              className={`px-3 py-1.5 text-xs font-semibold rounded-md transition-colors cursor-pointer ${
                tab === key
                  ? 'bg-white text-[#0B1F4D] shadow-sm'
                  : 'text-slate-600 hover:text-[#0B1F4D]'
              }`}
            >
              {label}
            </button>
          ))}
        </div>
      </div>

      {tab === 'batting' && (
        <div>
          <div className="overflow-x-auto">
            <table className="w-full text-left border-collapse">
              <thead>
                <tr className="text-[11px] uppercase tracking-wider text-slate-500 border-b border-slate-100 bg-slate-50">
                  <th className="py-2.5 pl-4 pr-2 font-semibold">Batter</th>
                  <th className="py-2.5 px-2 font-semibold text-right">R</th>
                  <th className="py-2.5 px-2 font-semibold text-right">B</th>
                  <th className="py-2.5 px-2 font-semibold text-right">4s</th>
                  <th className="py-2.5 px-2 font-semibold text-right">6s</th>
                  <th className="py-2.5 pl-2 pr-4 font-semibold text-right">SR</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {rebuilt.batting.map((b) => {
                  const isCrease = !b.isOut && (b.playerId === strikerId || b.playerId === nonStrikerId);
                  return (
                    <tr key={b.playerId} className={isCrease ? 'bg-orange-50/60' : ''}>
                      <td className="py-2.5 pl-4 pr-2">
                        <div className="text-sm font-semibold text-[#0B1F4D] whitespace-nowrap">
                          {b.name}
                          {!b.isOut && b.playerId === strikerId ? ' *' : ''}
                          <MilestoneBadge m={batterMilestone(b)} />
                        </div>
                        <div className="text-xs text-slate-500">{b.dismissalText}</div>
                      </td>
                      <td className="py-2.5 px-2 text-sm font-bold text-[#0B1F4D] text-right hk-tabular">
                        {b.runs}
                      </td>
                      <td className="py-2.5 px-2 text-sm text-slate-600 text-right hk-tabular">
                        {b.balls}
                      </td>
                      <td className="py-2.5 px-2 text-sm text-slate-600 text-right hk-tabular">
                        {b.fours}
                      </td>
                      <td className="py-2.5 px-2 text-sm text-slate-600 text-right hk-tabular">
                        {b.sixes}
                      </td>
                      <td className="py-2.5 pl-2 pr-4 text-xs font-medium text-slate-600 text-right hk-tabular">
                        {b.strikeRate.toFixed(1)}
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>

          <div className="px-4 py-2.5 border-t border-slate-100 bg-slate-50 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
            <span>
              Extras: <strong className="text-[#0B1F4D] hk-tabular">{rebuilt.extrasTotal}</strong> (Wd {rebuilt.wides}, Nb {rebuilt.noBalls}, B {rebuilt.byes}, Lb {rebuilt.legByes}, P {rebuilt.penalties})
            </span>
            <span className="font-semibold text-[#0B1F4D] hk-tabular">
              Total: {rebuilt.totalRuns}/{rebuilt.wicketsLost} ({rebuilt.oversText} ov)
            </span>
          </div>

          {rebuilt.fallOfWickets.length > 0 && (
            <div className="px-4 py-3 border-t border-slate-100">
              <div className="text-xs font-semibold text-slate-500 mb-1.5">Fall of Wickets</div>
              <div className="text-xs text-slate-700 leading-relaxed hk-tabular">
                {rebuilt.fallOfWickets.map((f, idx) => (
                  <span key={`${f.wicketNumber}-${f.playerId}`}>
                    {idx > 0 && <span className="mx-1.5 text-slate-300">·</span>}
                    <strong className="text-[#0B1F4D]">
                      {f.wicketNumber}-{f.runs}
                    </strong>{' '}
                    ({f.playerName}, {f.overs})
                  </span>
                ))}
              </div>
            </div>
          )}
        </div>
      )}

      {tab === 'bowling' && (
        <div className="overflow-x-auto">
          <table className="w-full text-left border-collapse">
            <thead>
              <tr className="text-[11px] uppercase tracking-wider text-slate-500 border-b border-slate-100 bg-slate-50">
                <th className="py-2.5 pl-4 pr-2 font-semibold">Bowler</th>
                <th className="py-2.5 px-2 font-semibold text-right">O</th>
                <th className="py-2.5 px-2 font-semibold text-right">M</th>
                <th className="py-2.5 px-2 font-semibold text-right">R</th>
                <th className="py-2.5 px-2 font-semibold text-right">W</th>
                <th className="py-2.5 pl-2 pr-4 font-semibold text-right">Econ</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {rebuilt.bowling.map((bw) => (
                <tr key={bw.playerId} className={bw.playerId === bowlerId ? 'bg-orange-50/60' : ''}>
                  <td className="py-2.5 pl-4 pr-2 text-sm font-semibold text-[#0B1F4D] whitespace-nowrap">
                    {bw.name}
                    {bw.playerId === bowlerId ? ' *' : ''}
                    <MilestoneBadge m={bowlerMilestone(bw)} />
                  </td>
                  <td className="py-2.5 px-2 text-sm text-slate-700 text-right hk-tabular">
                    {bw.oversText}
                  </td>
                  <td className="py-2.5 px-2 text-sm text-slate-600 text-right hk-tabular">
                    {bw.maidens}
                  </td>
                  <td className="py-2.5 px-2 text-sm text-slate-700 text-right hk-tabular">
                    {bw.runs}
                  </td>
                  <td className="py-2.5 px-2 text-sm font-bold text-[#0B1F4D] text-right hk-tabular">
                    {bw.wickets}
                  </td>
                  <td className="py-2.5 pl-2 pr-4 text-xs font-medium text-slate-600 text-right hk-tabular">
                    {bw.economy.toFixed(2)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {tab === 'overs' && (
        <div className="divide-y divide-slate-100">
          {rebuilt.overSummaries.length === 0 ? (
            <div className="px-4 py-8 text-center text-sm text-slate-500">
              No deliveries recorded yet. Tap a run button to start scoring.
            </div>
          ) : (
            rebuilt.overSummaries.map((ov) => (
              <div key={ov.overNumber} className="px-4 py-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <div className="text-sm font-semibold text-[#0B1F4D]">
                    Over {ov.overNumber}{' '}
                    <span className="font-normal text-slate-500">· {ov.bowlerName}</span>
                  </div>
                  <div className="text-xs text-slate-500 hk-tabular">
                    {ov.runs} run{ov.runs === 1 ? '' : 's'}
                    {ov.wickets > 0 ? ` · ${ov.wickets} wkt` : ''}
                  </div>
                </div>
                <div className="flex flex-wrap gap-1.5">
                  {ov.balls.map((ev) => (
                    <span
                      key={ev.id}
                      className={`inline-flex items-center justify-center min-w-[32px] h-8 px-1.5 rounded-full text-xs font-bold border hk-tabular ${ballStyle(ev)}`}
                    >
                      {ev.label}
                    </span>
                  ))}
                </div>
              </div>
            ))
          )}
        </div>
      )}
    </section>
    </div>
  );
}
