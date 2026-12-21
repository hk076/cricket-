import { Component, ReactNode, Suspense, lazy, useEffect, useRef, useState } from 'react';
import { canRender3D } from '../../lib/device';

// three.js + r3f are code-split into their own chunk.
const StadiumScene = lazy(() => import('./StadiumScene'));

class GLErrorBoundary extends Component<{ fallback: ReactNode; children: ReactNode }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() {
    return { failed: true };
  }
  componentDidCatch() {
    /* WebGL context failed — static fallback is shown */
  }
  render() {
    return this.state.failed ? this.props.fallback : this.props.children;
  }
}

export function StaticStadium({ className = '' }: { className?: string }) {
  return <div aria-hidden="true" className={`hk-stadium-fallback absolute inset-0 ${className}`} />;
}

/**
 * Hero banner with the live 3D stadium behind `children`.
 * Low-power fallback (static gradient) when WebGL is unavailable, reduced motion is requested,
 * or the device looks underpowered. The Canvas only mounts once the hero scrolls into view.
 */
export default function StadiumHero({ children, className = '' }: { children?: ReactNode; className?: string }) {
  const [use3D] = useState(() => canRender3D());
  const [visible, setVisible] = useState(false); // mounted once seen
  const [inView, setInView] = useState(false); // pauses rendering when scrolled away
  const ref = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    if (!use3D || !ref.current) return;
    if (typeof IntersectionObserver === 'undefined') {
      setVisible(true);
      setInView(true);
      return;
    }
    const io = new IntersectionObserver((entries) => {
      const on = entries.some((e) => e.isIntersecting);
      setInView(on);
      if (on) setVisible(true);
    }, {
      rootMargin: '80px',
    });
    io.observe(ref.current);
    return () => io.disconnect();
  }, [use3D]);

  return (
    <div ref={ref} className={`relative overflow-hidden rounded-3xl bg-[#071535] ${className}`}>
      <StaticStadium />
      {use3D && visible && (
        <GLErrorBoundary fallback={null}>
          <Suspense fallback={<div className="absolute inset-0 hk-skeleton opacity-30" aria-hidden="true" />}>
            <div className="absolute inset-0">
              <StadiumScene paused={!inView} />
            </div>
          </Suspense>
        </GLErrorBoundary>
      )}
      <div className="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#050C1F]/90 via-[#050C1F]/25 to-transparent" />
      <div className="relative z-10">{children}</div>
    </div>
  );
}
