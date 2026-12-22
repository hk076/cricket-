import { Image as ImageIcon, MessageCircle, Printer } from 'lucide-react';
import { MatchState } from '../../types/scoring';
import { buildShareText, whatsappUrl } from '../../lib/analytics';
import { useI18n } from '../../lib/i18n';
import { haptic } from '../../lib/device';

export default function ShareBar({ match, onPoster }: { match: MatchState; onPoster: () => void }) {
  const { t } = useI18n();
  return (
    <div className="flex flex-wrap gap-2 hk-no-print">
      <a
        href={whatsappUrl(buildShareText(match))}
        target="_blank"
        rel="noopener noreferrer"
        onClick={() => haptic(10)}
        className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl bg-[#0F7A3D] px-3.5 text-xs font-bold text-white hover:bg-[#0c6633]"
      >
        <MessageCircle className="h-4 w-4" /> {t('action.shareWhatsApp')}
      </a>
      <button
        type="button"
        onClick={onPoster}
        className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl bg-[#C2410C] px-3.5 text-xs font-bold text-white hover:bg-[#9a3412] cursor-pointer"
      >
        <ImageIcon className="h-4 w-4" /> {t('action.poster')}
      </button>
      <button
        type="button"
        onClick={() => window.print()}
        className="inline-flex min-h-[40px] items-center gap-1.5 rounded-xl border border-line bg-surface px-3.5 text-xs font-bold text-ink-strong hover:bg-surface-2 cursor-pointer"
      >
        <Printer className="h-4 w-4" /> {t('action.print')}
      </button>
    </div>
  );
}
