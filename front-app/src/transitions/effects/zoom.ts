/**
 * Zooms de caméra : on fonce vers un point de l'écran (fenêtre, tableau, lune), ou l'on en recule
 * jusqu'à la vue d'ensemble, sans jamais découvrir les bords de ce qui est zoomé.
 */
import { EASE, FILL } from '../core/motion'

export interface Point { x: number, y: number }

export const centerOf = (r: DOMRect): Point => ({ x: r.left + r.width / 2, y: r.top + r.height / 2 })

/** Zoom qui amène le rectangle `r` à `k` fois le plein écran (k < 1 : il ne le remplit pas). */
export const fillZoom = (r: DOMRect, k: number, max = Infinity) =>
  Math.min(max, Math.max(window.innerWidth / r.width, window.innerHeight / r.height) * k)

/**
 * Étapes d'un zoom de 1 à `zoom` autour du point `at` de l'écran, qui amène ce point vers le centre
 * de l'écran sans jamais découvrir les bords de `content` (rectangle à l'écran de ce qui est
 * zoomé) : le recentrage est freiné tant que l'image ne déborde pas assez.
 */
export function zoomPath(content: DOMRect, at: Point, zoom: number, steps = 10): string[] {
  const vw = window.innerWidth
  const vh = window.innerHeight
  const axis = (o: number, lo: number, hi: number, view: number, want: number, s: number) => {
    const min = view - o - s * (hi - o) // le bord droit (bas) reste au-delà de l'écran
    const max = -o - s * (lo - o) // le bord gauche (haut) reste en deçà
    return min > max ? (min + max) / 2 : Math.min(max, Math.max(min, want))
  }
  return Array.from({ length: steps + 1 }, (_, i) => {
    const p = i / steps
    const s = zoom ** p // progression régulière à l'œil
    const dx = axis(at.x, content.left, content.right, vw, (vw / 2 - at.x) * p, s)
    const dy = axis(at.y, content.top, content.bottom, vh, (vh / 2 - at.y) * p, s)
    return `translate(${dx}px, ${dy}px) scale(${s})`
  })
}

export interface ZoomOptions {
  /** point visé, à l'écran */
  at: Point
  zoom: number
  /** ce qui ne doit pas montrer ses bords (par défaut : l'élément lui-même) */
  content?: DOMRect
  /** boîte de l'élément hors transformation en cours (par défaut : sa boîte à l'écran) */
  box?: DOMRect
  duration: number
  easing?: string
}

/** Étapes du zoom de `el` vers `at` ; l'origine de sa transformation est posée sur ce point. */
export function zoomFrames(el: HTMLElement, { at, zoom, content, box }: Omit<ZoomOptions, 'duration' | 'easing'>) {
  const b = box ?? el.getBoundingClientRect()
  el.style.transformOrigin = `${at.x - b.left}px ${at.y - b.top}px`
  return zoomPath(content ?? b, at, zoom).map((transform) => ({ transform }))
}

/** `el` fonce vers `at` et y reste (résolu à la fin). */
export function zoomToward(el: HTMLElement, { duration, easing = EASE.dive, ...o }: ZoomOptions): Promise<unknown> {
  return el.animate(zoomFrames(el, o), { duration, easing, fill: FILL }).finished.catch(() => {})
}

/** `el` part zoomé sur `at` et recule jusqu'à sa place (résolu une fois revenu, transformation rendue). */
export async function recedeFrom(el: HTMLElement, { duration, easing = EASE.recede, ...o }: ZoomOptions) {
  await el.animate(zoomFrames(el, o).reverse(), { duration, easing }).finished.catch(() => {})
  el.style.transformOrigin = ''
}

/** Lueur discrète qui monte pendant qu'on fonce vers une fenêtre (centrée sur `at` si elle l'utilise). */
export function riseGlow(glow: HTMLElement, duration: number, at?: Point) {
  if (at) {
    glow.style.setProperty('--cx', `${at.x}px`)
    glow.style.setProperty('--cy', `${at.y}px`)
  }
  return glow.animate([{ opacity: 0 }, { opacity: 0.15, offset: 0.4 }, { opacity: 0.45 }], { duration, easing: 'ease-in', fill: FILL })
}
