import { useCallback, useEffect, useState } from 'react';

export type Route = 'home' | 'live' | 'tournaments' | 'stats' | 'scorer';
export const ROUTES: Route[] = ['home', 'live', 'tournaments', 'stats', 'scorer'];

function fromHash(): Route {
  const h = window.location.hash.replace(/^#\/?/, '').split(/[/?]/)[0];
  return (ROUTES as string[]).includes(h) ? (h as Route) : 'home';
}

/** Tiny hash router (#/live, #/scorer …) — no dependency, deep-linkable, works on static hosting. */
export function useHashRoute() {
  const [route, setRoute] = useState<Route>(fromHash);
  useEffect(() => {
    const on = () => setRoute(fromHash());
    window.addEventListener('hashchange', on);
    return () => window.removeEventListener('hashchange', on);
  }, []);
  const navigate = useCallback((r: Route) => {
    if (fromHash() !== r) window.location.hash = `/${r}`;
    setRoute(r);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }, []);
  return { route, navigate };
}
