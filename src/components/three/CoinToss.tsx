import { motion } from 'framer-motion';
import { Suspense, lazy, useState } from 'react';
import { canRender3D } from '../../lib/device';
import type { CoinFace } from './CoinToss3D';

const CoinToss3D = lazy(() => import('./CoinToss3D'));

/** 3D coin when possible; CSS/framer 2D flip otherwise. */
export default function CoinToss({
  result,
  flipKey,
  onDone,
}: {
  result: CoinFace | null;
  flipKey: number;
  onDone?: () => void;
}) {
  const [use3D] = useState(() => canRender3D());

  if (use3D) {
    return (
      <div className="h-44 w-full">
        <Suspense fallback={<div className="mx-auto mt-8 h-24 w-24 rounded-full hk-skeleton" />}>
          <CoinToss3D result={result} flipKey={flipKey} onDone={onDone} />
        </Suspense>
      </div>
    );
  }

  return (
    <div className="flex h-44 w-full items-center justify-center [perspective:600px]">
      <motion.div
        key={flipKey}
        className="flex h-24 w-24 items-center justify-center rounded-full border-4 border-[#9C6B12] bg-[radial-gradient(circle_at_35%_35%,#FFE9A3,#E0A82E_70%,#9C6B12)] text-2xl font-black text-[#5a3b06]"
        initial={{ rotateX: 0, y: 0 }}
        animate={result ? { rotateX: 360 * 4 + (result === 'tails' ? 180 : 0), y: [0, -60, 0] } : {}}
        transition={{ duration: 1.2, ease: 'easeOut' }}
        onAnimationComplete={() => result && onDone?.()}
      >
        <span style={{ transform: result === 'tails' ? 'rotateX(180deg)' : undefined }}>{result === 'tails' ? 'T' : 'HK'}</span>
      </motion.div>
    </div>
  );
}
