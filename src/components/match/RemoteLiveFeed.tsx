import { motion } from 'framer-motion';
import { useEffect, useState } from 'react';
import { fetchLiveMatches, fetchMatchCenter, isApiConfigured, PublicMatchCenter, PublicMatchSummary } from '../../api/client';
import { useI18n } from '../../lib/i18n';
import LiveDot from '../anim/LiveDot';
import { Skeleton } from '../anim/Skeleton';

/**
 * Optional server feed: when VITE_API_BASE is set, lists live matches from the PHP backend
 * (GET /api/v1/public/live) and opens a compact snapshot (GET /api/v1/public/match/{uuid}).
 * Without it, renders a short note and the app keeps using local on-device state.
 */
export default function RemoteLiveFeed() {
  const { t } = useI18n();
  const enabled = isApiConfigured();
  const [matches, setMatches] = useState<PublicMatchSummary[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [openUuid, setOpenUuid] = useState<string | null>(null);
  const [center, setCenter] = useState<PublicMatchCenter | null>(null);

  useEffect(() => {
    if (!enabled) return;
    let timer: number | undefined;
    let ctrl: AbortController | null = null;
    let cancelled = false;
    const load = async () => {
      ctrl = new AbortController();
      try {
        const feed = await fetchLiveMatches('', ctrl.signal);
        if (cancelled) return;
        setMatches(feed.matches);
        setError(null);
        timer = window.setTimeout(load, Math.max(5000, feed.poll_interval_ms || 30000));
      } catch (e) {
        if (cancelled) return;
        setError(e instanceof Error ? e.message : 'Could not reach server');
        setMatches((m) => m ?? []);
        timer = window.setTimeout(load, 30000);
      }
    };
    load();
    return () => {
      cancelled = true;
      ctrl?.abort();
      if (timer) window.clearTimeout(timer);
    };
  }, [enabled]);

  useEffect(() => {
    if (!openUuid) return;
    const ctrl = new AbortController();
    setCenter(null);
    fetchMatchCenter(openUuid, false, ctrl.signal)
      .then(setCenter)
      .catch(() => setCenter(null));
    return () => ctrl.abort();
  }, [openUuid]);

  if (!enabled) {
    return <p className="rounded-2xl border border-dashed border-line bg-surface px-4 py-3 text-xs text-muted">{t('home.noServer')}</p>;
  }

  return (
    <section aria-labelledby="server-live" className="space-y-2">
      <h2 id="server-live" className="flex items-center gap-2 text-sm font-bold text-ink-strong">
        {t('home.serverLive')} <LiveDot label={t('live.badge')} />
      </h2>
      {matches === null && (
        <div className="space-y-2">
          <Skeleton className="h-16" />
          <Skeleton className="h-16" />
        </div>
      )}
      {error && <p className="text-xs font-semibold text-red-600 dark:text-red-300">{error}</p>}
      {matches && matches.length === 0 && !error && <p className="text-xs text-muted">No live matches right now.</p>}
      {matches?.map((m, i) => (
        <motion.button
          key={m.uuid}
          type="button"
          initial={{ opacity: 0, y: 8 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ delay: i * 0.05 }}
          onClick={() => setOpenUuid((u) => (u === m.uuid ? null : m.uuid))}
          className="block w-full rounded-2xl border border-line bg-surface p-3 text-left cursor-pointer"
        >
          <div className="flex items-center justify-between gap-2">
            <span className="truncate text-sm font-bold text-ink-strong">
              {m.team_a_short || m.team_a_name || 'Team A'} vs {m.team_b_short || m.team_b_name || 'Team B'}
            </span>
            <span className="text-[11px] font-semibold uppercase text-muted">{m.status.replace('_', ' ')}</span>
          </div>
          <div className="mt-1 text-xs text-muted hk-tabular">
            {m.innings_scores.map((s) => `${s.total_runs}/${s.wickets_lost} (${s.overs_text})`).join('  ·  ') || '—'}
          </div>
          {openUuid === m.uuid && (
            <div className="mt-2 border-t border-line pt-2 text-xs text-ink">
              {center ? (
                <>
                  <div className="font-bold text-ink-strong hk-tabular">
                    {center.live.batting_team}: {center.live.score_text} ({center.live.overs_text}) · CRR {Number(center.live.run_rate).toFixed(2)}
                    {center.live.required_rr !== null ? ` · RRR ${Number(center.live.required_rr).toFixed(2)}` : ''}
                  </div>
                  <ul className="mt-1 space-y-0.5">
                    {center.live.commentary.slice(0, 4).map((c) => (
                      <li key={c.event_seq} className="text-muted">
                        <strong className="text-ink-strong">{c.over_label}</strong> {c.text}
                      </li>
                    ))}
                  </ul>
                </>
              ) : (
                <Skeleton className="h-10" />
              )}
            </div>
          )}
        </motion.button>
      ))}
    </section>
  );
}
