/**
 * Géométries de base construites à partir de profils (tour, balayage le long d'une ellipse,
 * capsules effilées). Tout le mobilier et les personnages sont assemblés avec ces briques.
 */
import { BufferGeometry, Float32BufferAttribute, LatheGeometry, Vector2 } from 'three'

/** Profil 2D : [distance à l'axe, hauteur]. */
export type Profile = [number, number][]

/** Solide de révolution (pieds tournés, abat-jour, vases…). */
export function lathe(profile: Profile, segments = 32) {
  return new LatheGeometry(profile.map(([r, y]) => new Vector2(Math.max(0, r), y)), segments)
}

/**
 * Balaye un profil le long d'une ellipse horizontale (rx, rz) : le profil est donné en
 * [décalage vers l'extérieur, hauteur]. Sert aux rebords de table, moulures, joncs.
 */
export function ellipseSweep(rx: number, rz: number, profile: Profile, segments = 128, closeProfile = false) {
  const rows = profile.length
  const pos: number[] = [], uv: number[] = [], idx: number[] = []
  // longueur cumulée du profil pour les coordonnées de texture
  const acc = [0]
  for (let i = 1; i < rows; i++) {
    const [a, b] = [profile[i - 1]!, profile[i]!]
    acc.push(acc[i - 1]! + Math.hypot(b[0] - a[0], b[1] - a[1]))
  }
  const total = acc[rows - 1] || 1
  for (let s = 0; s <= segments; s++) {
    const t = s / segments * Math.PI * 2
    const cx = Math.cos(t) * rx, cz = Math.sin(t) * rz
    // normale extérieure de l'ellipse (gradient de x²/rx² + z²/rz²)
    let nx = Math.cos(t) / rx, nz = Math.sin(t) / rz
    const l = Math.hypot(nx, nz); nx /= l; nz /= l
    for (let i = 0; i < rows; i++) {
      const [d, y] = profile[i]!
      pos.push(cx + nx * d, y, cz + nz * d)
      uv.push(s / segments * 12, acc[i]! / total)
    }
  }
  const ring = closeProfile ? rows : rows - 1
  for (let s = 0; s < segments; s++) {
    for (let i = 0; i < ring; i++) {
      const a = s * rows + i, b = (s + 1) * rows + i
      const a2 = s * rows + (i + 1) % rows, b2 = (s + 1) * rows + (i + 1) % rows
      idx.push(a, a2, b, b, a2, b2)
    }
  }
  const g = new BufferGeometry()
  g.setAttribute('position', new Float32BufferAttribute(pos, 3))
  g.setAttribute('uv', new Float32BufferAttribute(uv, 2))
  g.setIndex(idx)
  g.computeVertexNormals()
  return g
}

/**
 * Capsule effilée le long de +Y, de la base (rayon r0, en y = 0) au sommet (rayon r1, en y = length).
 * Les deux bouts sont arrondis : idéal pour doigts, bras, jambes.
 */
export function taperedCapsule(r0: number, r1: number, length: number, radial = 14, cap = 6) {
  const pts: Profile = []
  for (let i = 0; i <= cap; i++) {
    const a = -Math.PI / 2 + i / cap * Math.PI / 2
    pts.push([Math.cos(a) * r0, Math.sin(a) * r0])
  }
  for (let i = 0; i <= cap; i++) {
    const a = i / cap * Math.PI / 2
    pts.push([Math.cos(a) * r1, length + Math.sin(a) * r1])
  }
  return lathe(pts, radial)
}

/** Profil d'une ellipse fermée (demi-ellipse de rayon rx et demi-hauteur ry), centré en (0, cy). */
export function ellipseProfile(rx: number, ry: number, cy = 0, steps = 14): Profile {
  const pts: Profile = []
  for (let i = 0; i <= steps; i++) {
    const a = -Math.PI / 2 + i / steps * Math.PI
    pts.push([Math.cos(a) * rx, cy + Math.sin(a) * ry])
  }
  return pts
}

/** Colore uniformément une géométrie (attribut `color`), pour fusionner des pièces de couleurs différentes. */
export function paint<T extends BufferGeometry>(g: T, hex: string | number): T {
  const c = typeof hex === 'number' ? hex : parseInt(hex.replace('#', ''), 16)
  // couleurs de sommet en espace linéaire (comme les couleurs de matériau converties par three.js)
  const lin = (v: number) => { const s = v / 255; return s <= .04045 ? s / 12.92 : Math.pow((s + .055) / 1.055, 2.4) }
  const r = lin((c >> 16) & 255), gg = lin((c >> 8) & 255), b = lin(c & 255)
  const n = g.getAttribute('position').count
  const arr = new Float32Array(n * 3)
  for (let i = 0; i < n; i++) { arr[i * 3] = r; arr[i * 3 + 1] = gg; arr[i * 3 + 2] = b }
  g.setAttribute('color', new Float32BufferAttribute(arr, 3))
  return g
}
