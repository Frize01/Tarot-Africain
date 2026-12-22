/**
 * Scènes illustrées (château, cachot, galerie) : des éléments animés ou cliquables posés sur une
 * image de décor, repérés en pixels de cette image et convertis en pourcentages du cadre de la
 * scène (SceneFrame). Les positions restent donc justes à tous les formats d'écran, et même si
 * l'image est remplacée par une version agrandie de la même composition.
 */
import type { InjectionKey, Ref } from 'vue'

/** Taille de l'image de décor, en px : le repère des positions. */
export interface SceneSize { w: number; h: number }

/** Rectangle dans l'image de décor, en px. */
export interface SceneRect { x: number; y: number; w: number; h: number }

const pct = (v: number, total: number) => `${(v / total) * 100}%`

/** Position et taille CSS (en %) d'un rectangle de l'image, dans le cadre de la scène. */
export function placeRect(r: SceneRect, s: SceneSize) {
  return { left: pct(r.x, s.w), top: pct(r.y, s.h), width: pct(r.w, s.w), height: pct(r.h, s.h) }
}

/** Disque centré en (cx, cy), de diamètre `size` (px de l'image). */
export function placeDisc(cx: number, cy: number, size: number, s: SceneSize) {
  return { left: pct(cx - size / 2, s.w), top: pct(cy - size / 2, s.h), width: pct(size, s.w), aspectRatio: '1' }
}

/** Quadrilatère dans l'image (px) : coins haut-gauche, haut-droit, bas-droit, bas-gauche. */
export type SceneQuad = [[number, number], [number, number], [number, number], [number, number]]

const dist = (a: [number, number], b: [number, number]) => Math.hypot(b[0] - a[0], b[1] - a[1])

/** Taille « à plat » d'un quadrilatère : moyenne de ses côtés opposés (px de l'image). */
export function quadSize(q: SceneQuad) {
  return { w: (dist(q[0], q[1]) + dist(q[3], q[2])) / 2, h: (dist(q[0], q[3]) + dist(q[1], q[2])) / 2 }
}

/** Bounding box d'un quadrilatère (px de l'image). */
export function quadBounds(q: SceneQuad): SceneRect {
  const xs = q.map((p) => p[0])
  const ys = q.map((p) => p[1])
  const x = Math.min(...xs)
  const y = Math.min(...ys)
  return { x, y, w: Math.max(...xs) - x, h: Math.max(...ys) - y }
}

/**
 * Transformation CSS `matrix3d` qui envoie le rectangle (0,0)-(w,h) sur le quadrilatère `q`
 * (perspective : homographie, cf. Heckbert, « Fundamentals of Texture Mapping »). À appliquer
 * avec `transform-origin: 0 0`.
 */
export function quadMatrix3d(q: SceneQuad, w: number, h: number) {
  const [[x0, y0], [x1, y1], [x2, y2], [x3, y3]] = q
  // carré unité → quadrilatère
  const dx3 = x0 - x1 + x2 - x3
  const dy3 = y0 - y1 + y2 - y3
  let g = 0
  let k = 0
  if (Math.abs(dx3) > 1e-9 || Math.abs(dy3) > 1e-9) {
    const dx1 = x1 - x2
    const dx2 = x3 - x2
    const dy1 = y1 - y2
    const dy2 = y3 - y2
    const det = dx1 * dy2 - dx2 * dy1
    g = (dx3 * dy2 - dx2 * dy3) / det
    k = (dx1 * dy3 - dx3 * dy1) / det
  }
  const a = x1 - x0 + g * x1
  const b = x3 - x0 + k * x3
  const d = y1 - y0 + g * y1
  const e = y3 - y0 + k * y3
  // rectangle w×h → carré unité, puis colonnes de la matrice 4×4 (ordre de matrix3d)
  const m = [a / w, d / w, 0, g / w, b / h, e / h, 0, k / h, 0, 0, 1, 0, x0, y0, 0, 1]
  return `matrix3d(${m.map((v) => +v.toFixed(8)).join(',')})`
}

/** Échelle de l'image affichée (largeur affichée / largeur de l'image), fournie par SceneFrame. */
export const SCENE_SCALE: InjectionKey<Ref<number>> = Symbol('scene-scale')

/**
 * Voile sombre d'une pièce dont on éteint les torches (opacité 0 à 1). Tant qu'une torche brûle,
 * il reste léger (l'ombre locale de chaque torche éteinte fait le reste, cf. SceneTorch) ; toutes
 * éteintes, la pièce plonge dans la pénombre.
 */
export function roomDarkness(lit: readonly boolean[]) {
  const off = lit.filter((l) => !l).length
  if (off === 0) return 0
  return off === lit.length ? 0.45 : 0.12 * off
}
