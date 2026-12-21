import { AnimatePresence, motion } from 'framer-motion';
import { Download, X } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { MatchState } from '../../types/scoring';
import { inningsViews, manOfTheMatchCandidates, MomCandidate } from '../../lib/analytics';
import { useI18n } from '../../lib/i18n';

const PW = 1080;
const PH = 1350;

function roundRect(g: CanvasRenderingContext2D, x: number, y: number, w: number, h: number, r: number) {
  g.beginPath();
  g.moveTo(x + r, y);
  g.arcTo(x + w, y, x + w, y + h, r);
  g.arcTo(x + w, y + h, x, y + h, r);
  g.arcTo(x, y + h, x, y, r);
  g.arcTo(x, y, x + w, y, r);
  g.closePath();
}

function fitText(g: CanvasRenderingContext2D, text: string, maxW: number, size: number, weight = 800): void {
  let s = size;
  g.font = `${weight} ${s}px Inter, system-ui, sans-serif`;
  while (g.measureText(text).width > maxW && s > 18) {
    s -= 2;
    g.font = `${weight} ${s}px Inter, system-ui, sans-serif`;
  }
}

/** Draws the result poster onto a 1080×1350 canvas (Instagram/WhatsApp-status friendly). */
export function drawPoster(canvas: HTMLCanvasElement, match: MatchState, mom: MomCandidate | undefined) {
  canvas.width = PW;
  canvas.height = PH;
  const g = canvas.getContext('2d');
  if (!g) return;

  // Background
  const bg = g.createLinearGradient(0, 0, 0, PH);
  bg.addColorStop(0, '#071535');
  bg.addColorStop(0.55, '#0B1F4D');
  bg.addColorStop(1, '#132E6E');
  g.fillStyle = bg;
  g.fillRect(0, 0, PW, PH);

  // Stadium-light glows
  for (const [x, y] of [
    [120, 140],
    [960, 140],
  ]) {
    const glow = g.createRadialGradient(x, y, 10, x, y, 360);
    glow.addColorStop(0, 'rgba(255,240,190,0.35)');
    glow.addColorStop(1, 'rgba(255,240,190,0)');
    g.fillStyle = glow;
    g.fillRect(0, 0, PW, PH);
  }

  // Oval ground hint
  g.fillStyle = 'rgba(47,158,68,0.18)';
  g.beginPath();
  g.ellipse(PW / 2, PH + 120, 720, 420, 0, 0, Math.PI * 2);
  g.fill();

  g.textAlign = 'center';
  g.textBaseline = 'alphabetic';

  // Header
  g.fillStyle = '#FF9D3B';
  g.font = '800 30px Inter, system-ui, sans-serif';
  g.fillText('MATCH RESULT', PW / 2, 110);
  g.fillStyle = '#FFFFFF';
  fitText(g, match.tournamentName.toUpperCase(), PW - 140, 52, 900);
  g.fillText(match.tournamentName.toUpperCase(), PW / 2, 176);

  // Teams
  g.fillStyle = '#CFE0FF';
  fitText(g, `${match.teamA.name}  vs  ${match.teamB.name}`, PW - 140, 44, 700);
  g.fillText(`${match.teamA.name}  vs  ${match.teamB.name}`, PW / 2, 246);

  // Innings score cards
  const views = inningsViews(match);
  views.forEach((v, i) => {
    const y = 300 + i * 190;
    g.fillStyle = 'rgba(255,255,255,0.08)';
    roundRect(g, 90, y, PW - 180, 160, 28);
    g.fill();
    g.strokeStyle = i === 0 ? '#2563EB' : '#FF7A00';
    g.lineWidth = 6;
    g.beginPath();
    g.moveTo(96, y + 24);
    g.lineTo(96, y + 136);
    g.stroke();

    g.textAlign = 'left';
    g.fillStyle = '#FFFFFF';
    fitText(g, v.battingTeam.name, 480, 44, 800);
    g.fillText(v.battingTeam.name, 140, y + 72);
    g.fillStyle = '#A9BCE6';
    g.font = '600 28px Inter, system-ui, sans-serif';
    g.fillText(`Innings ${v.inn.inningsNumber}`, 140, y + 118);

    g.textAlign = 'right';
    g.fillStyle = '#FFFFFF';
    g.font = '900 84px Inter, system-ui, sans-serif';
    g.fillText(`${v.rebuilt.totalRuns}/${v.rebuilt.wicketsLost}`, PW - 140, y + 98);
    g.fillStyle = '#A9BCE6';
    g.font = '600 28px Inter, system-ui, sans-serif';
    g.fillText(`${v.rebuilt.oversText} overs`, PW - 140, y + 136);
    g.textAlign = 'center';
  });

  // Result
  const resY = 300 + Math.max(1, views.length) * 190 + 40;
  g.fillStyle = '#FFD54A';
  g.font = '800 28px Inter, system-ui, sans-serif';
  g.fillText('RESULT', PW / 2, resY + 6);
  const res = match.resultSummary || 'Match in progress';
  g.fillStyle = '#FFFFFF';
  fitText(g, res, PW - 160, 50, 900);
  g.fillText(res, PW / 2, resY + 70);

  // Man of the Match
  if (mom) {
    const y = resY + 120;
    const card = g.createLinearGradient(90, y, PW - 90, y + 200);
    card.addColorStop(0, '#FF7A00');
    card.addColorStop(1, '#FFB347');
    g.fillStyle = card;
    roundRect(g, 90, y, PW - 180, 200, 30);
    g.fill();
    g.fillStyle = '#3b1d00';
    g.font = '800 28px Inter, system-ui, sans-serif';
    g.fillText('MAN OF THE MATCH', PW / 2, y + 52);
    g.fillStyle = '#1a0d00';
    fitText(g, `${mom.name} (${mom.teamShort})`, PW - 260, 56, 900);
    g.fillText(`${mom.name} (${mom.teamShort})`, PW / 2, y + 118);
    g.fillStyle = '#3b1d00';
    fitText(g, mom.summary || '', PW - 260, 30, 700);
    g.fillText(mom.summary || '', PW / 2, y + 166);
  }

  // Branding footer
  g.fillStyle = 'rgba(0,0,0,0.35)';
  g.fillRect(0, PH - 130, PW, 130);
  g.fillStyle = '#FFFFFF';
  g.font = '900 38px Inter, system-ui, sans-serif';
  g.fillText('HK COMPUTERS – RUNIJA', PW / 2, PH - 72);
  g.fillStyle = '#FF9D3B';
  g.font = '700 24px Inter, system-ui, sans-serif';
  g.fillText('WE DESIGN | WE DEVELOP | WE DELIVER', PW / 2, PH - 34);
}

export default function PosterModal({ match, open, onClose }: { match: MatchState; open: boolean; onClose: () => void }) {
  const { t } = useI18n();
  const candidates = useMemo(() => manOfTheMatchCandidates(match), [match]);
  const [momId, setMomId] = useState<number | null>(null);
  const canvasRef = useRef<HTMLCanvasElement | null>(null);
  const [url, setUrl] = useState<string>('');

  const mom = candidates.find((c) => c.playerId === momId) || candidates[0];

  useEffect(() => {
    if (!open || !canvasRef.current) return;
    drawPoster(canvasRef.current, match, mom);
    try {
      setUrl(canvasRef.current.toDataURL('image/png'));
    } catch {
      setUrl('');
    }
  }, [open, match, mom]);

  const fileName = `${match.teamA.short}-vs-${match.teamB.short}-result.png`.replace(/[^a-z0-9.-]/gi, '_');

  return (
    <AnimatePresence>
      {open && (
        <motion.div
          className="hk-no-print fixed inset-0 z-[60] flex items-end justify-center bg-black/60 sm:items-center sm:p-4"
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          role="dialog"
          aria-modal="true"
          aria-label={t('action.poster')}
        >
          <motion.div
            className="max-h-[94vh] w-full max-w-md overflow-y-auto rounded-t-3xl bg-surface p-4 sm:rounded-3xl"
            initial={{ y: 60 }}
            animate={{ y: 0 }}
            exit={{ y: 60 }}
          >
            <div className="mb-3 flex items-center justify-between">
              <h2 className="text-base font-bold text-ink-strong">{t('action.poster')}</h2>
              <button type="button" onClick={onClose} aria-label={t('action.close')} className="rounded-lg p-2 text-muted hover:bg-surface-2 cursor-pointer">
                <X className="h-5 w-5" />
              </button>
            </div>

            <label className="mb-1 block text-xs font-semibold text-muted" htmlFor="mom-pick">
              {t('match.mom')} · <span className="font-normal">{t('match.momSuggest')}</span>
            </label>
            <select
              id="mom-pick"
              value={mom?.playerId ?? ''}
              onChange={(e) => setMomId(Number(e.target.value))}
              className="mb-3 w-full rounded-lg border border-line bg-surface-2 px-3 py-2.5 text-sm text-ink"
            >
              {candidates.length === 0 && <option value="">—</option>}
              {candidates.map((c, i) => (
                <option key={c.playerId} value={c.playerId}>
                  {i === 0 ? '★ ' : ''}
                  {c.name} ({c.teamShort}) · {c.points} pts
                </option>
              ))}
            </select>

            <canvas ref={canvasRef} className="w-full rounded-2xl shadow-lg" style={{ aspectRatio: `${PW} / ${PH}` }} />

            <div className="mt-3 flex justify-end">
              <a
                href={url || undefined}
                download={fileName}
                className="inline-flex min-h-[44px] items-center gap-2 rounded-xl bg-[#C2410C] px-4 text-sm font-bold text-white hover:bg-[#9a3412]"
              >
                <Download className="h-4 w-4" /> {t('action.download')}
              </a>
            </div>
          </motion.div>
        </motion.div>
      )}
    </AnimatePresence>
  );
}
