/**
 * Lightweight SVG charts (no chart library). All charts are responsive via viewBox and
 * read colours from CSS variables so they follow Light/Dark mode.
 */
import { motion, useReducedMotion } from 'framer-motion';
import { ReactNode } from 'react';
import type { OverPoint, Partnership, RatePoint, WinProbPoint } from '../../lib/analytics';

export const INN_COLORS = ['#2563EB', '#FF7A00'];

const W = 340;
const H = 190;
const PAD = { l: 30, r: 10, t: 12, b: 24 };
const PW = W - PAD.l - PAD.r;
const PH = H - PAD.t - PAD.b;

function niceMax(v: number, step = 10): number {
  return Math.max(step, Math.ceil((v * 1.08) / step) * step);
}

function Frame({ title, legend, children, desc }: { title: string; legend?: ReactNode; children: ReactNode; desc: string }) {
  return (
    <figure className="rounded-2xl border border-line bg-surface p-3 sm:p-4">
      <figcaption className="mb-2 flex flex-wrap items-center justify-between gap-2">
        <span className="text-sm font-bold text-ink-strong">{title}</span>
        {legend}
      </figcaption>
      <svg viewBox={`0 0 ${W} ${H}`} className="h-auto w-full" role="img" aria-label={desc}>
        {children}
      </svg>
    </figure>
  );
}

export function Legend({ items }: { items: Array<{ label: string; color: string; dashed?: boolean }> }) {
  return (
    <div className="flex flex-wrap items-center gap-3 text-[11px] font-semibold text-muted">
      {items.map((i) => (
        <span key={i.label} className="inline-flex items-center gap-1.5">
          <span
            className="inline-block h-0.5 w-4"
            style={{ backgroundColor: i.dashed ? 'transparent' : i.color, borderTop: i.dashed ? `2px dashed ${i.color}` : undefined }}
          />
          {i.label}
        </span>
      ))}
    </div>
  );
}

function Axes({ xMax, yMax, yStep, yFmt = (v: number) => String(v), xLabel = 'Overs' }: { xMax: number; yMax: number; yStep: number; yFmt?: (v: number) => string; xLabel?: string }) {
  const ticks: number[] = [];
  for (let v = 0; v <= yMax; v += yStep) ticks.push(v);
  const xStep = xMax > 20 ? 5 : xMax > 10 ? 2 : 1;
  const xt: number[] = [];
  for (let v = 0; v <= xMax; v += xStep) xt.push(v);
  return (
    <g fontSize="9" style={{ fill: 'var(--hk-muted)' }}>
      {ticks.map((v) => {
        const y = PAD.t + PH - (v / yMax) * PH;
        return (
          <g key={v}>
            <line x1={PAD.l} x2={W - PAD.r} y1={y} y2={y} style={{ stroke: 'var(--hk-border)' }} strokeWidth={0.6} />
            <text x={PAD.l - 4} y={y + 3} textAnchor="end">
              {yFmt(v)}
            </text>
          </g>
        );
      })}
      {xt.map((v) => (
        <text key={v} x={PAD.l + (v / xMax) * PW} y={H - 8} textAnchor="middle">
          {v}
        </text>
      ))}
      <text x={W - PAD.r} y={H - 0.5} textAnchor="end" fontSize="8">
        {xLabel}
      </text>
    </g>
  );
}

function Empty({ text }: { text: string }) {
  return (
    <text x={W / 2} y={H / 2} textAnchor="middle" fontSize="11" style={{ fill: 'var(--hk-muted)' }}>
      {text}
    </text>
  );
}

/* --------------------------------- Worm ---------------------------------- */

export function WormChart({ series, labels, maxOvers, title = 'Worm' }: { series: OverPoint[][]; labels: string[]; maxOvers: number; title?: string }) {
  const reduce = useReducedMotion();
  const yMax = niceMax(Math.max(10, ...series.flat().map((p) => p.cumulativeRuns)), 20);
  const x = (o: number) => PAD.l + (o / maxOvers) * PW;
  const y = (r: number) => PAD.t + PH - (r / yMax) * PH;
  const hasData = series.some((s) => s.length > 0);
  return (
    <Frame
      title={title}
      desc={`Worm chart: cumulative runs per over. ${series.map((s, i) => `${labels[i]} ${s[s.length - 1]?.cumulativeRuns ?? 0}`).join(', ')}`}
      legend={<Legend items={labels.map((l, i) => ({ label: l, color: INN_COLORS[i] }))} />}
    >
      <Axes xMax={maxOvers} yMax={yMax} yStep={yMax / 4} />
      {!hasData && <Empty text="No balls bowled yet" />}
      {series.map((s, i) => {
        if (s.length === 0) return null;
        const pts = [{ over: 0, cumulativeRuns: 0, wickets: 0 }, ...s];
        const d = pts.map((p, j) => `${j === 0 ? 'M' : 'L'}${x(p.over).toFixed(1)},${y(p.cumulativeRuns).toFixed(1)}`).join(' ');
        return (
          <g key={i}>
            <motion.path
              d={d}
              fill="none"
              stroke={INN_COLORS[i]}
              strokeWidth={2.4}
              strokeLinejoin="round"
              initial={reduce ? false : { pathLength: 0 }}
              animate={{ pathLength: 1 }}
              transition={{ duration: 0.9, ease: 'easeOut' }}
            />
            {s
              .filter((p) => p.wickets > 0)
              .map((p) => (
                <g key={p.over}>
                  <circle cx={x(p.over)} cy={y(p.cumulativeRuns)} r={4} fill="#DC2626" stroke="white" strokeWidth={1} />
                  {p.wickets > 1 && (
                    <text x={x(p.over)} y={y(p.cumulativeRuns) - 6} fontSize="8" textAnchor="middle" fill="#DC2626" fontWeight="700">
                      {p.wickets}W
                    </text>
                  )}
                </g>
              ))}
          </g>
        );
      })}
    </Frame>
  );
}

/* ------------------------------- Manhattan ------------------------------- */

export function ManhattanChart({ series, labels, maxOvers, title = 'Manhattan' }: { series: OverPoint[][]; labels: string[]; maxOvers: number; title?: string }) {
  const reduce = useReducedMotion();
  const yMax = niceMax(Math.max(6, ...series.flat().map((p) => p.runs)), 4);
  const slot = PW / maxOvers;
  const n = Math.max(1, series.length);
  const bw = Math.max(2, (slot * 0.8) / n);
  const hasData = series.some((s) => s.length > 0);
  return (
    <Frame
      title={title}
      desc="Manhattan chart: runs per over with wicket markers"
      legend={<Legend items={[...labels.map((l, i) => ({ label: l, color: INN_COLORS[i] })), { label: 'Wicket', color: '#DC2626' }]} />}
    >
      <Axes xMax={maxOvers} yMax={yMax} yStep={yMax / 4} />
      {!hasData && <Empty text="No overs yet" />}
      {series.map((s, i) =>
        s.map((p) => {
          const x0 = PAD.l + (p.over - 1) * slot + slot * 0.1 + i * bw;
          const h = (p.runs / yMax) * PH;
          const yTop = PAD.t + PH - h;
          return (
            <g key={`${i}-${p.over}`}>
              <motion.rect
                x={x0}
                width={bw - 0.6}
                rx={1.5}
                fill={INN_COLORS[i]}
                opacity={p.complete ? 1 : 0.55}
                initial={reduce ? false : { y: PAD.t + PH, height: 0 }}
                animate={{ y: yTop, height: h }}
                transition={{ duration: 0.5, delay: reduce ? 0 : p.over * 0.03 }}
              />
              {Array.from({ length: p.wickets }).map((_, k) => (
                <circle key={k} cx={x0 + (bw - 0.6) / 2} cy={yTop - 5 - k * 8} r={3.2} fill="#DC2626" stroke="white" strokeWidth={0.8} />
              ))}
            </g>
          );
        }),
      )}
    </Frame>
  );
}

/* ------------------------------- Run rate -------------------------------- */

export function RunRateChart({ series, labels, maxOvers, title = 'Run Rate' }: { series: RatePoint[][]; labels: string[]; maxOvers: number; title?: string }) {
  const all = series.flat();
  const yMax = niceMax(Math.max(8, ...all.map((p) => Math.max(p.crr, Math.min(p.rrr ?? 0, 36)))), 4);
  const x = (o: number) => PAD.l + (o / maxOvers) * PW;
  const y = (r: number) => PAD.t + PH - (Math.min(r, yMax) / yMax) * PH;
  const legend: Array<{ label: string; color: string; dashed?: boolean }> = labels.map((l, i) => ({ label: `${l} CRR`, color: INN_COLORS[i] }));
  const chase = series[1] || [];
  const hasRrr = chase.some((p) => p.rrr !== null);
  if (hasRrr) legend.push({ label: 'RRR', color: '#DC2626', dashed: true });
  return (
    <Frame title={title} desc="Current run rate versus required run rate per over" legend={<Legend items={legend} />}>
      <Axes xMax={maxOvers} yMax={yMax} yStep={yMax / 4} />
      {all.length === 0 && <Empty text="No overs yet" />}
      {series.map((s, i) =>
        s.length ? (
          <g key={i}>
            <polyline fill="none" stroke={INN_COLORS[i]} strokeWidth={2.2} points={s.map((p) => `${x(p.over)},${y(p.crr)}`).join(' ')} />
            {s.map((p) => (
              <circle key={p.over} cx={x(p.over)} cy={y(p.crr)} r={2.6} fill={INN_COLORS[i]} />
            ))}
          </g>
        ) : null,
      )}
      {hasRrr && (
        <polyline
          fill="none"
          stroke="#DC2626"
          strokeWidth={2}
          strokeDasharray="5 4"
          points={chase
            .filter((p) => p.rrr !== null)
            .map((p) => `${x(p.over)},${y(p.rrr as number)}`)
            .join(' ')}
        />
      )}
    </Frame>
  );
}

/* ---------------------------- Win probability ---------------------------- */

export function WinProbabilityChart({
  series,
  chasingLabel,
  defendingLabel,
  maxOvers,
  title = 'Win Probability',
}: {
  series: WinProbPoint[];
  chasingLabel: string;
  defendingLabel: string;
  maxOvers: number;
  title?: string;
}) {
  const x = (o: number) => PAD.l + (o / maxOvers) * PW;
  const y = (p: number) => PAD.t + PH - p * PH;
  const last = series[series.length - 1];
  const area =
    series.length > 0
      ? `M${x(0)},${y(0)} ` + series.map((p) => `L${x(p.over)},${y(p.chasing)}`).join(' ') + ` L${x(series[series.length - 1].over)},${y(0)} Z`
      : '';
  return (
    <Frame
      title={title}
      desc={`Win probability for ${chasingLabel}: ${last ? Math.round(last.chasing * 100) : 0}%`}
      legend={<Legend items={[{ label: chasingLabel, color: INN_COLORS[1] }, { label: defendingLabel, color: INN_COLORS[0] }]} />}
    >
      <Axes xMax={maxOvers} yMax={1} yStep={0.25} yFmt={(v) => `${Math.round(v * 100)}%`} />
      {series.length === 0 ? (
        <Empty text="Available during the chase" />
      ) : (
        <>
          <rect x={PAD.l} y={PAD.t} width={PW} height={PH} fill={INN_COLORS[0]} opacity={0.12} />
          <path d={area} fill={INN_COLORS[1]} opacity={0.3} />
          <polyline fill="none" stroke={INN_COLORS[1]} strokeWidth={2.2} points={series.map((p) => `${x(p.over)},${y(p.chasing)}`).join(' ')} />
          <line x1={PAD.l} x2={W - PAD.r} y1={y(0.5)} y2={y(0.5)} stroke="var(--hk-muted)" strokeDasharray="3 3" strokeWidth={0.8} />
        </>
      )}
    </Frame>
  );
}

/** Compact horizontal tug-of-war bar for the Live tab. */
export function WinProbabilityBar({ chasing, chasingLabel, defendingLabel }: { chasing: number; chasingLabel: string; defendingLabel: string }) {
  const pc = Math.round(chasing * 100);
  return (
    <div>
      <div className="mb-1 flex justify-between text-xs font-bold">
        <span style={{ color: INN_COLORS[0] }} className="dark:brightness-150">
          {defendingLabel} {100 - pc}%
        </span>
        <span style={{ color: INN_COLORS[1] }}>
          {chasingLabel} {pc}%
        </span>
      </div>
      <div className="flex h-2.5 overflow-hidden rounded-full bg-surface-2" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pc} aria-label={`${chasingLabel} win probability`}>
        <motion.div className="h-full" style={{ backgroundColor: INN_COLORS[0] }} animate={{ width: `${100 - pc}%` }} transition={{ duration: 0.6 }} />
        <motion.div className="h-full" style={{ backgroundColor: INN_COLORS[1] }} animate={{ width: `${pc}%` }} transition={{ duration: 0.6 }} />
      </div>
    </div>
  );
}

/* ------------------------------ Partnerships ----------------------------- */

export function PartnershipBars({ data, color = INN_COLORS[0], title = 'Partnerships' }: { data: Partnership[]; color?: string; title?: string }) {
  const max = Math.max(10, ...data.map((p) => p.runs));
  return (
    <div className="rounded-2xl border border-line bg-surface p-3 sm:p-4">
      <div className="mb-2 text-sm font-bold text-ink-strong">{title}</div>
      {data.length === 0 && <div className="py-6 text-center text-xs text-muted">No partnerships yet</div>}
      <ul className="space-y-2">
        {data.map((p) => (
          <li key={p.wicket}>
            <div className="mb-0.5 flex items-center justify-between gap-2 text-[11px]">
              <span className="truncate font-semibold text-ink">
                <span className="text-muted">{ordinal(p.wicket)} wkt · </span>
                {p.batterA} & {p.batterB}
              </span>
              <span className="shrink-0 font-bold text-ink-strong hk-tabular">
                {p.runs}
                {p.unbroken ? '*' : ''} <span className="font-normal text-muted">({p.balls})</span>
              </span>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-surface-2">
              <motion.div
                className="h-full rounded-full"
                style={{ backgroundColor: color }}
                initial={{ width: 0 }}
                animate={{ width: `${(p.runs / max) * 100}%` }}
                transition={{ duration: 0.6 }}
              />
            </div>
          </li>
        ))}
      </ul>
    </div>
  );
}

function ordinal(n: number): string {
  const s = ['th', 'st', 'nd', 'rd'];
  const v = n % 100;
  return n + (s[(v - 20) % 10] || s[v] || s[0]);
}
