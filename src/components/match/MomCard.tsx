import { useMemo } from 'react';
import { MatchState } from '../../types/scoring';
import { manOfTheMatchCandidates } from '../../lib/analytics';
import { useI18n } from '../../lib/i18n';

/** Auto-suggested Man of the Match (points formula in lib/analytics.ts). */
export default function MomCard({ match }: { match: MatchState }) {
  const { t } = useI18n();
  const c = useMemo(() => manOfTheMatchCandidates(match), [match]);
  if (c.length === 0) return null;
  const top = c[0];
  return (
    <div className="flex items-center justify-between gap-3 rounded-2xl bg-gradient-to-r from-[#C2410C] to-[#ea7a1a] p-4 text-white">
      <div className="min-w-0">
        <div className="text-[11px] font-bold uppercase tracking-wider text-orange-100">
          {t('match.mom')} · {t('match.momSuggest')}
        </div>
        <div className="truncate text-lg font-black">
          {top.name} <span className="text-sm font-bold text-orange-100">({top.teamShort})</span>
        </div>
        <div className="truncate text-xs text-orange-50">{top.summary}</div>
      </div>
      <div className="shrink-0 rounded-xl bg-white/15 px-3 py-2 text-center">
        <div className="text-xl font-black hk-tabular">{top.points}</div>
        <div className="text-[10px] font-bold uppercase">pts</div>
      </div>
    </div>
  );
}
