/**
 * Petits outils communs à la scène 3D (types de transformation, amortis, bruit déterministe).
 */
export type Vec3 = [number, number, number]
export type Transform = { position: Vec3; rotation: Vec3 }

export const clamp = (v: number, min: number, max: number) => Math.min(max, Math.max(min, v))
export const lerp = (a: number, b: number, t: number) => a + (b - a) * t
export const smoothstep = (x: number) => { const t = clamp(x, 0, 1); return t * t * (3 - 2 * t) }
/** Facteur de rapprochement indépendant du nombre d'images par seconde (vitesse en 1/s). */
export const damp = (speed: number, dt: number) => 1 - Math.exp(-speed * dt)

/** Générateur pseudo-aléatoire reproductible (mulberry32) : mêmes textures à chaque chargement. */
export function seeded(seed: number) {
  let a = seed >>> 0
  return () => {
    a = (a + 0x6d2b79f5) >>> 0
    let t = a
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}

/** Bruit de valeur 2D lissé, périodique sur `period` (pour des textures qui se répètent sans raccord visible). */
export function valueNoise(seed: number, period: number) {
  const rnd = seeded(seed)
  const grid = Float32Array.from({ length: period * period }, rnd)
  const at = (x: number, y: number) => grid[((y % period + period) % period) * period + ((x % period + period) % period)]!
  return (x: number, y: number) => {
    const xi = Math.floor(x), yi = Math.floor(y)
    const xf = x - xi, yf = y - yi
    const u = xf * xf * (3 - 2 * xf), v = yf * yf * (3 - 2 * yf)
    const a = lerp(at(xi, yi), at(xi + 1, yi), u)
    const b = lerp(at(xi, yi + 1), at(xi + 1, yi + 1), u)
    return lerp(a, b, v)
  }
}

/** Somme de plusieurs octaves de bruit (0..1 environ). */
export function fbm(noise: (x: number, y: number) => number, x: number, y: number, octaves = 4) {
  let sum = 0, amp = .5, freq = 1, norm = 0
  for (let i = 0; i < octaves; i++) {
    sum += noise(x * freq, y * freq) * amp
    norm += amp
    amp *= .5
    freq *= 2
  }
  return sum / norm
}
