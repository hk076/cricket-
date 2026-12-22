import { motion, useReducedMotion } from 'framer-motion';

/** Pulsing red "LIVE" indicator. */
export default function LiveDot({ label = 'LIVE', className = '' }: { label?: string; className?: string }) {
  const reduce = useReducedMotion();
  return (
    <span
      className={`inline-flex items-center gap-1.5 rounded-full bg-red-600 px-2 py-0.5 text-[10px] font-extrabold tracking-wider text-white ${className}`}
    >
      <span className="relative inline-flex h-2 w-2">
        {!reduce && (
          <motion.span
            className="absolute inline-flex h-full w-full rounded-full bg-white"
            animate={{ scale: [1, 2.4], opacity: [0.8, 0] }}
            transition={{ duration: 1.2, repeat: Infinity, ease: 'easeOut' }}
          />
        )}
        <span className="relative inline-flex h-2 w-2 rounded-full bg-white" />
      </span>
      {label}
    </span>
  );
}
