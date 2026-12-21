import { Languages, Moon, Plus, Sun } from 'lucide-react';
import { useI18n } from '../../lib/i18n';
import type { ThemeMode } from '../../lib/theme';

interface Props {
  theme: ThemeMode;
  onToggleTheme: () => void;
  onNewMatch: () => void;
  subtitle: string;
}

export default function TopBar({ theme, onToggleTheme, onNewMatch, subtitle }: Props) {
  const { t, toggle } = useI18n();
  return (
    <header className="hk-no-print sticky top-0 z-40 border-b border-line bg-surface/90 backdrop-blur supports-[backdrop-filter]:bg-surface/75">
      <div className="mx-auto flex h-14 max-w-6xl items-center justify-between gap-2 px-3 sm:px-4">
        <div className="flex min-w-0 items-center gap-2.5">
          <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-brand text-[13px] font-black text-white ring-2 ring-accent/70">
            HK
          </div>
          <div className="min-w-0">
            <div className="truncate text-sm font-extrabold text-ink-strong">{t('app.title')}</div>
            <div className="truncate text-[11px] font-medium text-muted">{subtitle}</div>
          </div>
        </div>
        <div className="flex shrink-0 items-center gap-1.5">
          <button
            type="button"
            onClick={toggle}
            aria-label="Switch language / भाषा बदलें"
            className="inline-flex h-9 items-center gap-1 rounded-lg border border-line bg-surface-2 px-2.5 text-xs font-bold text-ink-strong cursor-pointer"
          >
            <Languages className="h-3.5 w-3.5" />
            {t('lang.switch')}
          </button>
          <button
            type="button"
            onClick={onToggleTheme}
            aria-label={theme === 'dark' ? t('theme.light') : t('theme.dark')}
            title={theme === 'dark' ? t('theme.light') : t('theme.dark')}
            className="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-surface-2 text-ink-strong cursor-pointer"
          >
            {theme === 'dark' ? <Sun className="h-4 w-4" /> : <Moon className="h-4 w-4" />}
          </button>
          <button
            type="button"
            onClick={onNewMatch}
            aria-label={t('action.newMatch')}
            className="inline-flex h-9 items-center gap-1 rounded-lg bg-[#C2410C] px-2.5 text-xs font-bold text-white hover:bg-[#9a3412] cursor-pointer"
          >
            <Plus className="h-4 w-4" />
            <span className="hidden sm:inline">{t('action.newMatch')}</span>
          </button>
        </div>
      </div>
    </header>
  );
}
