import { AnimatePresence, motion, useReducedMotion } from 'framer-motion';
import { Trophy } from 'lucide-react';
import { useEffect, useMemo } from 'react';

export type CelebrationKind = 'four' | 'six' | 'wicket' | 'win';

export interface Celebration {
  id: number;
  kind: CelebrationKind;
  title?: string;
  subtitle?: string;
}

const DURATION_MS: Record<CelebrationKind, number> = {
  four: 1500,
  six: 1900,
  wicket: 1600,
  win: 4200,
};

interface Props {
  celebration: Celebration | null;
  onDone: () => void;
}

/** Full-screen FOUR / SIX / WICKET / WIN celebrations. Tap anywhere to dismiss. */
export default function CelebrationOverlay({ celebration, onDone }: Props) {
  const reduce = useReducedMotion();

  useEffect(() => {
    if (!celebration) return;
    const ms = reduce ? 900 : DURATION_MS[celebration.kind];
    const t = window.setTimeout(onDone, ms);
    return () => window.clearTimeout(t);
  }, [celebration, onDone, reduce]);

  return (
    <AnimatePresence>
      {celebration && (
        <motion.div
          key={celebration.id}
          className="fixed inset-0 z-[70] flex items-center justify-center overflow-hidden hk-no-print"
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          transition={{ duration: 0.18 }}
          onClick={onDone}
          role="alert"
          aria-live="assertive"
        >
          {celebration.kind === 'four' && <FourBurst reduce={!!reduce} />}
          {celebration.kind === 'six' && <SixConfetti reduce={!!reduce} seed={celebration.id} />}
          {celebration.kind === 'wicket' && <WicketFlash reduce={!!reduce} />}
          {celebration.kind === 'win' && <WinTrophy reduce={!!reduce} seed={celebration.id} />}

          <motion.div
            className="relative z-10 px-6 text-center"
            initial={reduce ? { opacity: 0 } : { scale: 0.3, opacity: 0, rotate: -6 }}
            animate={reduce ? { opacity: 1 } : { scale: 1, opacity: 1, rotate: 0 }}
            transition={{ type: 'spring', stiffness: 380, damping: 18, delay: celebration.kind === 'win' ? 0.45 : 0.05 }}
          >
            <div
              className={`font-black tracking-tight drop-shadow-[0_6px_24px_rgba(0,0,0,0.45)] ${
                celebration.kind === 'win' ? 'text-3xl sm:text-5xl text-white' : 'text-7xl sm:text-8xl'
              } ${
                celebration.kind === 'four'
                  ? 'text-white'
                  : celebration.kind === 'six'
                    ? 'text-[#FFE08A]'
                    : celebration.kind === 'wicket'
                      ? 'text-white'
                      : ''
              }`}
            >
              {celebration.title ||
                (celebration.kind === 'four' ? 'FOUR!' : celebration.kind === 'six' ? 'SIX!' : celebration.kind === 'wicket' ? 'WICKET!' : 'WINNERS!')}
            </div>
            {celebration.subtitle && (
              <div className="mt-2 text-base sm:text-lg font-semibold text-white/90">{celebration.subtitle}</div>
            )}
          </motion.div>
        </motion.div>
      )}
    </AnimatePresence>
  );
}

/* ----------------------------------------------------------------------------- */

function rand(seed: number) {
  let s = seed % 2147483647;
  if (s <= 0) s += 2147483646;
  return () => {
    s = (s * 16807) % 2147483647;
    return (s - 1) / 2147483646;
  };
}

function FourBurst({ reduce }: { reduce: boolean }) {
  const rays = Array.from({ length: 18 });
  return (
    <>
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_center,rgba(16,185,129,0.92)_0%,rgba(5,120,85,0.85)_45%,rgba(3,40,30,0.75)_100%)]" />
      {!reduce &&
        [0, 0.15, 0.3].map((d) => (
          <motion.div
            key={d}
            className="absolute h-40 w-40 rounded-full border-[6px] border-white/70"
            initial={{ scale: 0.2, opacity: 0.9 }}
            animate={{ scale: 6, opacity: 0 }}
            transition={{ duration: 1.1, delay: d, ease: 'easeOut' }}
          />
        ))}
      {!reduce &&
        rays.map((_, i) => {
          const a = (i / rays.length) * Math.PI * 2;
          return (
            <motion.span
              key={i}
              className="absolute h-3 w-3 rounded-full bg-white"
              initial={{ x: 0, y: 0, opacity: 1, scale: 1 }}
              animate={{ x: Math.cos(a) * 260, y: Math.sin(a) * 260, opacity: 0, scale: 0.4 }}
              transition={{ duration: 0.9, ease: 'easeOut' }}
            />
          );
        })}
    </>
  );
}

const GOLD = ['#FFD54A', '#FFB800', '#FFF1B8', '#F59E0B', '#FFE08A', '#FF7A00'];

function Confetti({ seed, count = 48 }: { seed: number; count?: number }) {
  const pieces = useMemo(() => {
    const r = rand(seed);
    return Array.from({ length: count }).map(() => ({
      left: r() * 100,
      delay: r() * 0.4,
      dur: 1.2 + r() * 0.9,
      rot: r() * 720 - 360,
      drift: r() * 120 - 60,
      w: 6 + r() * 8,
      h: 10 + r() * 10,
      color: GOLD[Math.floor(r() * GOLD.length)],
    }));
  }, [seed, count]);
  return (
    <>
      {pieces.map((p, i) => (
        <motion.span
          key={i}
          className="absolute top-0 rounded-sm"
          style={{ left: `${p.left}%`, width: p.w, height: p.h, backgroundColor: p.color }}
          initial={{ y: -40, x: 0, rotate: 0, opacity: 1 }}
          animate={{ y: '105vh', x: p.drift, rotate: p.rot, opacity: [1, 1, 0.8] }}
          transition={{ duration: p.dur, delay: p.delay, ease: 'easeIn' }}
        />
      ))}
    </>
  );
}

function SixConfetti({ reduce, seed }: { reduce: boolean; seed: number }) {
  return (
    <>
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_50%_40%,rgba(255,200,60,0.92)_0%,rgba(190,120,0,0.86)_50%,rgba(60,35,0,0.8)_100%)]" />
      {!reduce && <Confetti seed={seed} />}
      {!reduce && (
        <motion.div
          className="absolute bottom-[10%] left-[8%] h-10 w-10 rounded-full bg-[radial-gradient(circle_at_35%_35%,#ff6b6b,#b00000_70%)] shadow-[0_0_30px_rgba(255,255,255,0.6)]"
          initial={{ x: 0, y: 0, scale: 1, rotate: 0 }}
          animate={{ x: ['0vw', '40vw', '95vw'], y: ['0vh', '-70vh', '-110vh'], scale: [1, 1.5, 0.5], rotate: 720 }}
          transition={{ duration: 1.3, ease: 'easeOut' }}
        >
          <span className="absolute left-1/2 top-0 h-full w-[2px] -translate-x-1/2 bg-white/80" />
        </motion.div>
      )}
    </>
  );
}

function WicketFlash({ reduce }: { reduce: boolean }) {
  return (
    <>
      <motion.div
        className="absolute inset-0 bg-red-700"
        initial={{ opacity: 0 }}
        animate={reduce ? { opacity: 0.88 } : { opacity: [0, 0.95, 0.6, 0.92, 0.85] }}
        transition={{ duration: 0.6 }}
      />
      {!reduce && (
        <motion.svg
          viewBox="0 0 120 140"
          className="absolute top-[18%] h-40 w-36"
          animate={{ rotate: [0, -8, 7, -5, 4, 0], x: [0, -6, 6, -4, 3, 0] }}
          transition={{ duration: 0.6, delay: 0.1 }}
          aria-hidden="true"
        >
          {[30, 60, 90].map((x, i) => (
            <motion.rect
              key={x}
              x={x - 4}
              y={30}
              width={8}
              height={105}
              rx={3}
              fill="#F5E6C8"
              style={{ originX: `${x}px`, originY: '135px' }}
              animate={{ rotate: i === 1 ? [0, 12, 8] : i === 0 ? [0, -9, -6] : [0, 7, 5] }}
              transition={{ duration: 0.5, delay: 0.1 }}
            />
          ))}
          <motion.rect x={26} y={24} width={34} height={6} rx={3} fill="#FFFFFF" initial={{ x: 0, y: 0, rotate: 0 }} animate={{ x: -40, y: -60, rotate: -140, opacity: 0 }} transition={{ duration: 0.9, delay: 0.1 }} />
          <motion.rect x={60} y={24} width={34} height={6} rx={3} fill="#FFFFFF" initial={{ x: 0, y: 0, rotate: 0 }} animate={{ x: 45, y: -70, rotate: 160, opacity: 0 }} transition={{ duration: 0.9, delay: 0.1 }} />
        </motion.svg>
      )}
    </>
  );
}

function WinTrophy({ reduce, seed }: { reduce: boolean; seed: number }) {
  return (
    <>
      <div className="absolute inset-0 bg-[radial-gradient(circle_at_50%_35%,#1d3a85_0%,#0B1F4D_55%,#030914_100%)] opacity-95" />
      {!reduce && <Confetti seed={seed} count={70} />}
      <motion.div
        className="absolute top-[14%] sm:top-[16%]"
        initial={reduce ? { opacity: 0 } : { y: 120, scale: 0.2, rotate: -20, opacity: 0 }}
        animate={reduce ? { opacity: 1 } : { y: 0, scale: 1, rotate: 0, opacity: 1 }}
        transition={{ type: 'spring', stiffness: 160, damping: 12 }}
      >
        {!reduce && (
          <motion.div
            className="absolute inset-0 -m-10 rounded-full bg-[#FFD54A]/40 blur-2xl"
            animate={{ scale: [0.9, 1.15, 0.9], opacity: [0.5, 0.9, 0.5] }}
            transition={{ duration: 1.6, repeat: Infinity }}
          />
        )}
        <Trophy className="relative h-28 w-28 sm:h-36 sm:w-36 text-[#FFD54A]" strokeWidth={1.6} />
      </motion.div>
    </>
  );
}
