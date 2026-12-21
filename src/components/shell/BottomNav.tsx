import { motion } from 'framer-motion';
import { BarChart3, ClipboardPen, Home, Radio, Trophy } from 'lucide-react';
import type { ComponentType } from 'react';
import { useI18n, TKey } from '../../lib/i18n';
import type { Route } from '../../lib/router';
import { haptic } from '../../lib/device';

const ITEMS: Array<{ route: Route; label: TKey; Icon: ComponentType<{ className?: string }> }> = [
  { route: 'home', label: 'nav.home', Icon: Home },
  { route: 'live', label: 'nav.live', Icon: Radio },
  { route: 'tournaments', label: 'nav.tournaments', Icon: Trophy },
  { route: 'stats', label: 'nav.stats', Icon: BarChart3 },
  { route: 'scorer', label: 'nav.scorer', Icon: ClipboardPen },
];

export default function BottomNav({ route, onNavigate, isLive }: { route: Route; onNavigate: (r: Route) => void; isLive: boolean }) {
  const { t } = useI18n();
  return (
    <nav
      aria-label="Main"
      className="hk-no-print hk-safe-bottom fixed inset-x-0 bottom-0 z-40 border-t border-line bg-surface/95 backdrop-blur"
    >
      <ul className="mx-auto grid max-w-xl grid-cols-5">
        {ITEMS.map(({ route: r, label, Icon }) => {
          const active = r === route;
          return (
            <li key={r}>
              <button
                type="button"
                onClick={() => {
                  haptic(6);
                  onNavigate(r);
                }}
                aria-current={active ? 'page' : undefined}
                className={`relative flex h-16 w-full flex-col items-center justify-center gap-0.5 text-[10.5px] font-bold cursor-pointer ${
                  active ? 'text-ink-strong' : 'text-muted'
                }`}
              >
                {active && (
                  <motion.span
                    layoutId="nav-pill"
                    className="absolute inset-x-2 top-1.5 bottom-1.5 -z-0 rounded-2xl bg-surface-2"
                    transition={{ type: 'spring', stiffness: 500, damping: 38 }}
                  />
                )}
                <span className="relative">
                  <Icon className={`h-5 w-5 ${active ? 'text-accent' : ''}`} />
                  {r === 'live' && isLive && (
                    <span className="absolute -right-1 -top-0.5 h-2 w-2 rounded-full bg-red-600 ring-2 ring-surface" />
                  )}
                </span>
                <span className="relative">{t(label)}</span>
              </button>
            </li>
          );
        })}
      </ul>
    </nav>
  );
}
