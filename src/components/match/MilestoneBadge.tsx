import { motion } from 'framer-motion';
import type { Milestone } from '../../lib/analytics';

const STYLE: Record<Milestone, string> = {
  '50': 'bg-sky-100 text-sky-800 border-sky-300 dark:bg-sky-500/20 dark:text-sky-200 dark:border-sky-400/40',
  '100': 'bg-amber-300 text-[#3b2600] border-amber-400',
  '3W': 'bg-violet-100 text-violet-800 border-violet-300 dark:bg-violet-500/20 dark:text-violet-200 dark:border-violet-400/40',
  '5W': 'bg-fuchsia-600 text-white border-fuchsia-600',
};

const LABEL: Record<Milestone, string> = {
  '50': 'Fifty',
  '100': 'Century',
  '3W': '3-wicket haul',
  '5W': '5-wicket haul',
};

export default function MilestoneBadge({ m }: { m: Milestone | null }) {
  if (!m) return null;
  return (
    <motion.span
      initial={{ scale: 0.4, opacity: 0 }}
      animate={{ scale: 1, opacity: 1 }}
      transition={{ type: 'spring', stiffness: 420, damping: 16 }}
      title={LABEL[m]}
      aria-label={LABEL[m]}
      className={`ml-1.5 inline-flex items-center rounded-full border px-1.5 py-[1px] align-middle text-[10px] font-extrabold ${STYLE[m]}`}
    >
      {m === '50' ? '50★' : m === '100' ? '100★' : m}
    </motion.span>
  );
}
