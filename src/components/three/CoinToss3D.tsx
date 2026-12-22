/** 3D coin toss (react-three-fiber). Lazy-loaded from <CoinToss />. */
import { Canvas, useFrame } from '@react-three/fiber';
import { useEffect, useMemo, useRef } from 'react';
import * as THREE from 'three';

export type CoinFace = 'heads' | 'tails';

function faceTexture(label: string, sub: string, rotation: number): THREE.CanvasTexture {
  const c = document.createElement('canvas');
  c.width = 256;
  c.height = 256;
  const g = c.getContext('2d')!;
  const grad = g.createRadialGradient(110, 100, 20, 128, 128, 128);
  grad.addColorStop(0, '#FFE9A3');
  grad.addColorStop(0.7, '#E0A82E');
  grad.addColorStop(1, '#9C6B12');
  g.fillStyle = grad;
  g.fillRect(0, 0, 256, 256);
  g.strokeStyle = '#7a520c';
  g.lineWidth = 8;
  g.beginPath();
  g.arc(128, 128, 112, 0, Math.PI * 2);
  g.stroke();
  g.fillStyle = '#5a3b06';
  g.textAlign = 'center';
  g.textBaseline = 'middle';
  g.font = 'bold 96px system-ui, sans-serif';
  g.fillText(label, 128, 118);
  g.font = 'bold 22px system-ui, sans-serif';
  g.fillText(sub, 128, 190);
  const t = new THREE.CanvasTexture(c);
  t.colorSpace = THREE.SRGBColorSpace;
  // Cylinder caps map UVs sideways; rotate so the label reads upright from the camera.
  t.center.set(0.5, 0.5);
  t.rotation = rotation;
  return t;
}

const DURATION = 1.9;

function Coin({ result, flipKey, onDone }: { result: CoinFace | null; flipKey: number; onDone?: () => void }) {
  const ref = useRef<THREE.Mesh>(null);
  const start = useRef<number | null>(null);
  const finished = useRef(false);
  const materials = useMemo(() => {
    const edge = new THREE.MeshStandardMaterial({ color: '#C8901F', metalness: 0.8, roughness: 0.3 });
    const heads = new THREE.MeshStandardMaterial({ map: faceTexture('HK', 'HEADS', Math.PI / 2), metalness: 0.5, roughness: 0.35 });
    const tails = new THREE.MeshStandardMaterial({ map: faceTexture('T', 'TAILS', -Math.PI / 2), metalness: 0.5, roughness: 0.35 });
    return [edge, heads, tails];
  }, []);

  useEffect(() => {
    start.current = null;
    finished.current = false;
  }, [flipKey]);

  useFrame((state) => {
    const m = ref.current;
    if (!m) return;
    if (!result) {
      // idle wobble
      m.rotation.x = Math.sin(state.clock.elapsedTime * 1.4) * 0.25;
      m.position.y = 0;
      return;
    }
    if (start.current === null) start.current = state.clock.elapsedTime;
    const t = Math.min(1, (state.clock.elapsedTime - start.current) / DURATION);
    // Heads face (+y cap) up = rotation 0 (mod 2π); tails = π. 6 full flips + final half if tails.
    const final = Math.PI * 2 * 6 + (result === 'tails' ? Math.PI : 0);
    const ease = 1 - Math.pow(1 - t, 3);
    m.rotation.x = final * ease;
    m.position.y = 4 * 2.2 * t * (1 - t); // parabola peak ≈2.2
    if (t >= 1 && !finished.current) {
      finished.current = true;
      onDone?.();
    }
  });

  return (
    <mesh ref={ref} material={materials} castShadow>
      <cylinderGeometry args={[1, 1, 0.12, 64]} />
    </mesh>
  );
}

export default function CoinToss3D(props: { result: CoinFace | null; flipKey: number; onDone?: () => void }) {
  return (
    <Canvas
      dpr={[1, 1.75]}
      camera={{ position: [0, 3.2, 4.2], fov: 40 }}
      gl={{ antialias: true, alpha: true }}
      onCreated={({ camera }) => camera.lookAt(0, 0.2, 0)}
      aria-label="3D coin toss"
    >
      <ambientLight intensity={0.6} />
      <directionalLight position={[2, 6, 3]} intensity={2.2} />
      <pointLight position={[-3, 2, 2]} intensity={6} color="#ffd27a" />
      <group position={[0, -0.35, 0]}>
        <Coin {...props} />
        <mesh rotation={[-Math.PI / 2, 0, 0]} position={[0, -0.08, 0]}>
          <circleGeometry args={[1.6, 48]} />
          <meshBasicMaterial color="#000000" transparent opacity={0.18} />
        </mesh>
      </group>
    </Canvas>
  );
}
