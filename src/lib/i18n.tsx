import { createContext, ReactNode, useCallback, useContext, useEffect, useMemo, useState } from 'react';

export type Lang = 'en' | 'hi';

const LANG_KEY = 'hk_cricket_lang_v1';

/** Main UI labels in English and Hindi. Cricket terms (CRR, RRR, LBW…) stay as-is on purpose. */
const DICT = {
  'nav.home': { en: 'Home', hi: 'होम' },
  'nav.live': { en: 'Live', hi: 'लाइव' },
  'nav.tournaments': { en: 'Tournaments', hi: 'टूर्नामेंट' },
  'nav.stats': { en: 'Stats', hi: 'आँकड़े' },
  'nav.scorer': { en: 'Scorer', hi: 'स्कोरर' },
  'app.title': { en: 'HK Cricket Live', hi: 'HK क्रिकेट लाइव' },
  'app.tagline': { en: 'Live scoring · Match center · Tournaments', hi: 'लाइव स्कोरिंग · मैच सेंटर · टूर्नामेंट' },
  'action.newMatch': { en: 'New Match', hi: 'नया मैच' },
  'action.openLive': { en: 'Match Center', hi: 'मैच सेंटर' },
  'action.startScoring': { en: 'Start Scoring', hi: 'स्कोरिंग शुरू करें' },
  'action.shareWhatsApp': { en: 'Share on WhatsApp', hi: 'WhatsApp पर भेजें' },
  'action.poster': { en: 'Result Poster', hi: 'रिज़ल्ट पोस्टर' },
  'action.print': { en: 'Print Scorecard', hi: 'स्कोरकार्ड प्रिंट करें' },
  'action.download': { en: 'Download PNG', hi: 'PNG डाउनलोड करें' },
  'action.close': { en: 'Close', hi: 'बंद करें' },
  'action.flipCoin': { en: 'Flip Coin', hi: 'सिक्का उछालें' },
  'theme.dark': { en: 'Dark mode', hi: 'डार्क मोड' },
  'theme.light': { en: 'Light mode', hi: 'लाइट मोड' },
  'lang.switch': { en: 'हिंदी', hi: 'English' },
  'live.badge': { en: 'LIVE', hi: 'लाइव' },
  'live.tab.live': { en: 'Live', hi: 'लाइव' },
  'live.tab.scorecard': { en: 'Scorecard', hi: 'स्कोरकार्ड' },
  'live.tab.overs': { en: 'Overs', hi: 'ओवर' },
  'live.tab.graphs': { en: 'Graphs', hi: 'ग्राफ़' },
  'live.tab.squads': { en: 'Squads', hi: 'टीमें' },
  'match.target': { en: 'Target', hi: 'लक्ष्य' },
  'match.need': { en: 'Need', hi: 'चाहिए' },
  'match.off': { en: 'off', hi: 'गेंदों में' },
  'match.balls': { en: 'balls', hi: '' },
  'match.partnership': { en: 'Partnership', hi: 'साझेदारी' },
  'match.winProb': { en: 'Win Probability', hi: 'जीत की संभावना' },
  'match.recent': { en: 'Recent balls', hi: 'हाल की गेंदें' },
  'match.batting': { en: 'Batting', hi: 'बल्लेबाज़ी' },
  'match.bowling': { en: 'Bowling', hi: 'गेंदबाज़ी' },
  'match.innings': { en: 'Innings', hi: 'पारी' },
  'match.yetToBat': { en: 'Yet to bat', hi: 'अभी बल्लेबाज़ी बाकी' },
  'match.result': { en: 'Result', hi: 'नतीजा' },
  'match.mom': { en: 'Man of the Match', hi: 'मैन ऑफ़ द मैच' },
  'match.momSuggest': { en: 'Suggested by points', hi: 'पॉइंट्स के आधार पर सुझाव' },
  'match.current': { en: 'Current Match', hi: 'मौजूदा मैच' },
  'match.toss': { en: 'Toss', hi: 'टॉस' },
  'graph.worm': { en: 'Worm', hi: 'वर्म ग्राफ़' },
  'graph.manhattan': { en: 'Manhattan', hi: 'मैनहट्टन' },
  'graph.runRate': { en: 'Run Rate', hi: 'रन रेट' },
  'graph.partnerships': { en: 'Partnerships', hi: 'साझेदारियाँ' },
  'stats.topBatters': { en: 'Top Batters', hi: 'टॉप बल्लेबाज़' },
  'stats.topBowlers': { en: 'Top Bowlers', hi: 'टॉप गेंदबाज़' },
  'stats.milestones': { en: 'Milestones', hi: 'उपलब्धियाँ' },
  'stats.summary': { en: 'Match Summary', hi: 'मैच सारांश' },
  'tour.points': { en: 'Points Table', hi: 'पॉइंट्स टेबल' },
  'tour.fixtures': { en: 'Fixtures & Results', hi: 'मैच और नतीजे' },
  'tour.demo': {
    en: 'Demo data — will switch to live data once connected to the PHP API (/api/v1/public/*).',
    hi: 'डेमो डेटा — PHP API (/api/v1/public/*) से जुड़ने पर असली डेटा दिखेगा।',
  },
  'home.serverLive': { en: 'Live from server', hi: 'सर्वर से लाइव' },
  'home.quick': { en: 'Quick actions', hi: 'त्वरित विकल्प' },
  'home.noServer': {
    en: 'Showing this device’s match. Set VITE_API_BASE to load live matches from the PHP backend.',
    hi: 'इस डिवाइस का मैच दिख रहा है। PHP बैकएंड से लाइव मैच के लिए VITE_API_BASE सेट करें।',
  },
  'toss.call': { en: 'calls', hi: 'की कॉल' },
  'toss.heads': { en: 'Heads', hi: 'हेड' },
  'toss.tails': { en: 'Tails', hi: 'टेल' },
  'toss.won': { en: 'won the toss', hi: 'ने टॉस जीता' },
} as const;

export type TKey = keyof typeof DICT;

interface I18nCtx {
  lang: Lang;
  setLang: (l: Lang) => void;
  toggle: () => void;
  t: (k: TKey) => string;
}

const Ctx = createContext<I18nCtx | null>(null);

function readLang(): Lang {
  try {
    return window.localStorage.getItem(LANG_KEY) === 'hi' ? 'hi' : 'en';
  } catch {
    return 'en';
  }
}

export function I18nProvider({ children }: { children: ReactNode }) {
  const [lang, setLang] = useState<Lang>(readLang);

  useEffect(() => {
    try {
      window.localStorage.setItem(LANG_KEY, lang);
    } catch {
      /* ignore */
    }
    document.documentElement.lang = lang === 'hi' ? 'hi' : 'en';
  }, [lang]);

  const t = useCallback((k: TKey) => DICT[k]?.[lang] ?? String(k), [lang]);
  const value = useMemo(
    () => ({ lang, setLang, toggle: () => setLang((l) => (l === 'en' ? 'hi' : 'en')), t }),
    [lang, t],
  );
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}

export function useI18n(): I18nCtx {
  const c = useContext(Ctx);
  if (!c) throw new Error('useI18n must be used inside <I18nProvider>');
  return c;
}
