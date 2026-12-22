import { Trophy } from 'lucide-react';
import { MatchState } from '../../types/scoring';
import { InningsView } from '../../lib/analytics';
import { useI18n } from '../../lib/i18n';
import AnimatedNumber from '../anim/AnimatedNumber';
import LiveDot from '../anim/LiveDot';

/** Big live score block (used on Home hero and Match Center). Designed for dark backgrounds. */
export default function ScoreHeader({ match, views, active }: { match: MatchState; views: InningsView[]; active: InningsView }) {
  const { t } = useI18n();
  const { inn, rebuilt, battingTeam } = active;
  const bpo = inn.ballsPerOver || 6;
  const ballsLeft = Math.max(0, inn.maxOvers * bpo - rebuilt.legalBalls);
  const need = inn.targetRuns !== null ? Math.max(0, inn.targetRuns - rebuilt.totalRuns) : null;
  const rrr = need !== null && ballsLeft > 0 ? (need / ballsLeft) * bpo : null;
  const other = views.filter((v) => v.inn.inningsNumber !== inn.inningsNumber);
  const isLive = match.status === 'live';

  return (
    <div className="text-white">
      <div className="flex items-center justify-between gap-2">
        <div className="truncate text-[11px] font-semibold uppercase tracking-wider text-blue-200">
          {match.tournamentName} · {match.overs} ov
        </div>
        {isLive ? (
          <LiveDot label={t('live.badge')} />
        ) : match.status === 'innings_break' ? (
          <span className="rounded-full bg-amber-400 px-2 py-0.5 text-[10px] font-extrabold text-[#3b2600]">BREAK</span>
        ) : (
          <span className="rounded-full bg-emerald-500 px-2 py-0.5 text-[10px] font-extrabold text-[#03281c]">FINAL</span>
        )}
      </div>

      <div className="mt-2 text-sm font-bold text-blue-100">{battingTeam.name}</div>
      <div className="flex flex-wrap items-baseline gap-x-3">
        <div className="text-5xl font-black leading-none tracking-tight hk-tabular">
          <AnimatedNumber value={rebuilt.totalRuns} />
          <span className="text-blue-200">/</span>
          <AnimatedNumber value={rebuilt.wicketsLost} duration={0.3} />
        </div>
        <div className="text-base font-semibold text-blue-100 hk-tabular">
          {rebuilt.oversText}
          <span className="font-normal text-blue-300"> / {inn.maxOvers} ov</span>
        </div>
      </div>

      <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-blue-100 hk-tabular">
        <span>
          CRR <strong className="text-white">{rebuilt.runRate.toFixed(2)}</strong>
        </span>
        {inn.targetRuns !== null && (
          <>
            <span>
              {t('match.target')} <strong className="text-white">{inn.targetRuns}</strong>
            </span>
            {rrr !== null && isLive && (
              <span>
                RRR <strong className="text-white">{rrr.toFixed(2)}</strong>
              </span>
            )}
          </>
        )}
        {other.map((o) => (
          <span key={o.inn.inningsNumber}>
            {o.battingTeam.short} <strong className="text-white">{o.rebuilt.totalRuns}/{o.rebuilt.wicketsLost}</strong> ({o.rebuilt.oversText})
          </span>
        ))}
      </div>

      {need !== null && isLive && (
        <div className="mt-2 inline-block rounded-lg bg-white/10 px-2.5 py-1 text-xs font-bold text-white hk-tabular">
          {battingTeam.short} {t('match.need')} {need} {t('match.off')} {ballsLeft} {t('match.balls')}
        </div>
      )}

      {match.resultSummary && (
        <div className="mt-3 inline-flex items-center gap-2 rounded-xl bg-emerald-500/20 px-3 py-1.5 text-sm font-bold text-emerald-100 ring-1 ring-emerald-400/40">
          <Trophy className="h-4 w-4 text-amber-300" /> {match.resultSummary}
        </div>
      )}
    </div>
  );
}
