/**
 * 3D cricket stadium hero (react-three-fiber). Loaded lazily via React.lazy so three.js
 * lives in its own chunk and never blocks first paint.
 */
import { Canvas, useFrame, useThree } from '@react-three/fiber';
import { Float } from '@react-three/drei';
import { useMemo, useRef } from 'react';
import * as THREE from 'three';

const GROUND_RX = 9; // oval radius (x)
const GROUND_RZ = 7; // oval radius (z)

function makeStripeTexture(): THREE.CanvasTexture {
  const c = document.createElement('canvas');
  c.width = 512;
  c.height = 512;
  const g = c.getContext('2d')!;
  const stripes = 12;
  for (let i = 0; i < stripes; i++) {
    g.fillStyle = i % 2 === 0 ? '#2f9e44' : '#2b8a3e';
    g.fillRect(0, (i * c.height) / stripes, c.width, c.height / stripes);
  }
  // 30-yard circle hint
  g.strokeStyle = 'rgba(255,255,255,0.55)';
  g.setLineDash([10, 10]);
  g.lineWidth = 3;
  g.beginPath();
  g.ellipse(256, 256, 150, 150, 0, 0, Math.PI * 2);
  g.stroke();
  const tex = new THREE.CanvasTexture(c);
  tex.colorSpace = THREE.SRGBColorSpace;
  tex.anisotropy = 4;
  return tex;
}

function Ground() {
  const tex = useMemo(makeStripeTexture, []);
  return (
    <group>
      {/* Oval outfield: unit circle scaled to an ellipse */}
      <mesh rotation={[-Math.PI / 2, 0, 0]} scale={[GROUND_RX, GROUND_RZ, 1]} receiveShadow>
        <circleGeometry args={[1, 96]} />
        <meshStandardMaterial map={tex} roughness={0.95} />
      </mesh>
      {/* Boundary rope */}
      <mesh rotation={[-Math.PI / 2, 0, 0]} scale={[GROUND_RX - 0.15, GROUND_RZ - 0.15, 1]} position={[0, 0.03, 0]}>
        <ringGeometry args={[0.985, 1, 128]} />
        <meshBasicMaterial color="#ffffff" />
      </mesh>
      {/* Stands: open cylinder ring scaled to the oval */}
      <mesh scale={[GROUND_RX + 1.2, 1, GROUND_RZ + 1.2]} position={[0, 0.9, 0]}>
        <cylinderGeometry args={[1, 1.12, 1.8, 96, 1, true]} />
        <meshStandardMaterial color="#1b2b57" side={THREE.DoubleSide} roughness={0.8} />
      </mesh>
      {/* Crowd band (emissive dots look) */}
      <mesh scale={[GROUND_RX + 1.32, 1, GROUND_RZ + 1.32]} position={[0, 1.25, 0]}>
        <cylinderGeometry args={[1, 1.04, 0.5, 96, 1, true]} />
        <meshStandardMaterial color="#c2410c" emissive="#ff7a00" emissiveIntensity={0.25} side={THREE.DoubleSide} />
      </mesh>
    </group>
  );
}

function Stumps({ z }: { z: number }) {
  return (
    <group position={[0, 0, z]}>
      {[-0.11, 0, 0.11].map((x) => (
        <mesh key={x} position={[x, 0.36, 0]} castShadow>
          <cylinderGeometry args={[0.025, 0.025, 0.72, 10]} />
          <meshStandardMaterial color="#f5e6c8" roughness={0.6} />
        </mesh>
      ))}
      {[-0.055, 0.055].map((x) => (
        <mesh key={x} position={[x, 0.735, 0]} rotation={[0, 0, Math.PI / 2]}>
          <cylinderGeometry args={[0.014, 0.014, 0.11, 8]} />
          <meshStandardMaterial color="#fff7e0" />
        </mesh>
      ))}
    </group>
  );
}

function Pitch() {
  return (
    <group>
      <mesh position={[0, 0.02, 0]} receiveShadow>
        <boxGeometry args={[0.9, 0.04, 4.2]} />
        <meshStandardMaterial color="#d6b27a" roughness={1} />
      </mesh>
      {/* Creases */}
      {[-1.7, 1.7].map((z) => (
        <mesh key={z} position={[0, 0.045, z]}>
          <boxGeometry args={[0.9, 0.005, 0.03]} />
          <meshBasicMaterial color="#ffffff" />
        </mesh>
      ))}
      <Stumps z={-1.9} />
      <Stumps z={1.9} />
    </group>
  );
}

function Floodlight({ x, z }: { x: number; z: number }) {
  const target = useMemo(() => {
    const o = new THREE.Object3D();
    o.position.set(0, 0, 0);
    return o;
  }, []);
  return (
    <group position={[x, 0, z]}>
      <mesh position={[0, 3, 0]}>
        <cylinderGeometry args={[0.08, 0.14, 6, 8]} />
        <meshStandardMaterial color="#9aa6bf" metalness={0.6} roughness={0.4} />
      </mesh>
      <mesh position={[0, 6.1, 0]} rotation={[0.35, Math.atan2(-x, -z), 0]}>
        <boxGeometry args={[1.1, 0.6, 0.15]} />
        <meshStandardMaterial color="#fffbe6" emissive="#fff4c2" emissiveIntensity={2.2} />
      </mesh>
      <primitive object={target} position={[-x, 0, -z]} />
      <spotLight position={[0, 6, 0]} angle={0.75} penumbra={0.6} intensity={80} distance={30} color="#fff6da" target={target} />
    </group>
  );
}

function Ball() {
  const ref = useRef<THREE.Group>(null);
  useFrame((_, dt) => {
    if (!ref.current) return;
    ref.current.rotation.x += dt * 2.2;
    ref.current.rotation.y += dt * 0.9;
  });
  return (
    <Float speed={2} rotationIntensity={0.2} floatIntensity={0.8}>
      <group ref={ref} position={[0, 2.1, 0]}>
        <mesh castShadow>
          <sphereGeometry args={[0.42, 48, 48]} />
          <meshStandardMaterial color="#b3121b" roughness={0.45} metalness={0.05} />
        </mesh>
        {/* Seam: thin torus around the equator plus two stitch rows */}
        <mesh rotation={[Math.PI / 2, 0, 0]}>
          <torusGeometry args={[0.425, 0.018, 12, 96]} />
          <meshStandardMaterial color="#f8f1e1" roughness={0.6} />
        </mesh>
        {[-0.045, 0.045].map((off) => (
          <mesh key={off} rotation={[Math.PI / 2, 0, 0]} position={[0, off, 0]}>
            <torusGeometry args={[0.417, 0.006, 6, 96]} />
            <meshStandardMaterial color="#ffffff" />
          </mesh>
        ))}
      </group>
    </Float>
  );
}

function OrbitCamera() {
  const { camera } = useThree();
  const t = useRef(0);
  useFrame((_, dt) => {
    t.current += dt * 0.12;
    const r = 13;
    camera.position.set(Math.sin(t.current) * r, 6.2 + Math.sin(t.current * 0.7) * 0.6, Math.cos(t.current) * r);
    camera.lookAt(0, 0.8, 0);
  });
  return null;
}

export default function StadiumScene({ paused = false }: { paused?: boolean }) {
  return (
    <Canvas
      frameloop={paused ? 'never' : 'always'}
      shadows={false}
      dpr={[1, 1.75]}
      camera={{ position: [0, 6, 13], fov: 42 }}
      gl={{ antialias: true, powerPreference: 'low-power' }}
      aria-label="3D cricket stadium"
    >
      <color attach="background" args={['#071535']} />
      <fog attach="fog" args={['#071535', 16, 34]} />
      <ambientLight intensity={0.45} />
      <hemisphereLight args={['#bcd4ff', '#1a3a1a', 0.5]} />
      <directionalLight position={[5, 10, 4]} intensity={0.8} />
      <Ground />
      <Pitch />
      <Floodlight x={-8.5} z={-6.5} />
      <Floodlight x={8.5} z={-6.5} />
      <Floodlight x={-8.5} z={6.5} />
      <Floodlight x={8.5} z={6.5} />
      <Ball />
      <OrbitCamera />
    </Canvas>
  );
}
