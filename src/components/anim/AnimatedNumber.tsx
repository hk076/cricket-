import { animate, useMotionValue, useReducedMotion, useTransform, motion } from 'framer-motion';
import { useEffect } from 'react';

interface Props {
  value: number;
  className?: string;
  duration?: number;
  decimals?: number;
}

/** Counts smoothly from the previous value to the new one (score counter). */
export default function AnimatedNumber({ value, className, duration = 0.6, decimals = 0 }: Props) {
  const reduce = useReducedMotion();
  const mv = useMotionValue(value);
  const text = useTransform(mv, (v) => v.toFixed(decimals));

  useEffect(() => {
    if (reduce) {
      mv.set(value);
      return;
    }
    const controls = animate(mv, value, { duration, ease: [0.22, 1, 0.36, 1] });
    return () => controls.stop();
  }, [value, reduce, duration, mv]);

  return (
    <motion.span className={className} aria-label={value.toFixed(decimals)}>
      {text}
    </motion.span>
  );
}
