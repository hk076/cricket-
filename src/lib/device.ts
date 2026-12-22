/** Short haptic tap on supported devices (Android Chrome etc.). Silently ignored elsewhere (iOS Safari). */
export function haptic(pattern: number | number[] = 12): void {
  try {
    if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
      navigator.vibrate(pattern);
    }
  } catch {
    /* ignore */
  }
}

export function prefersReducedMotion(): boolean {
  try {
    return window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
  } catch {
    return false;
  }
}

let webglCache: boolean | null = null;

export function hasWebGL(): boolean {
  if (webglCache !== null) return webglCache;
  try {
    const canvas = document.createElement('canvas');
    const gl = canvas.getContext('webgl2') || canvas.getContext('webgl');
    webglCache = !!gl;
  } catch {
    webglCache = false;
  }
  return webglCache;
}

/**
 * Whether to render the real-time 3D scenes. Falls back to static visuals when WebGL
 * is missing, the user prefers reduced motion, or the device looks very low-powered.
 * Override with `?3d=on` / `?3d=off` in the URL.
 */
export function canRender3D(): boolean {
  if (typeof window === 'undefined') return false;
  // Manual override for testing/demo: ?3d=on or ?3d=off
  const force = new URLSearchParams(window.location.search).get('3d');
  if (force === 'off') return false;
  if (force === 'on') return hasWebGL();
  if (prefersReducedMotion() || !hasWebGL()) return false;
  const nav = navigator as Navigator & { deviceMemory?: number };
  if (typeof nav.deviceMemory === 'number' && nav.deviceMemory <= 1) return false;
  if (typeof nav.hardwareConcurrency === 'number' && nav.hardwareConcurrency <= 2) return false;
  return true;
}
