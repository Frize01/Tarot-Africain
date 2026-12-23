/**
 * Réglages et petits outils communs à toutes les transitions : courbes, fondus, attente de mise en
 * page, défilement doux. Le mouvement réduit vient des préférences du joueur (une seule source).
 */
import { nextTick } from 'vue'

export { reducedMotion } from '@/core/settings/usePlayerSettings'

/** Courbes des transitions. */
export const EASE = {
  /** on fonce vers un point (fenêtre, lune) : accélère jusqu'au bout */
  dive: 'cubic-bezier(0.45, 0, 0.7, 0.7)',
  /** on recule depuis un point jusqu'à la vue d'ensemble : rapide puis très doux */
  recede: 'cubic-bezier(0.25, 0.8, 0.25, 1)',
  /** on s'approche (d'un tableau) sans y entrer */
  approach: 'cubic-bezier(0.4, 0, 0.3, 1)',
  /** on lève ou baisse les yeux (ciel ⇄ château) */
  glance: 'cubic-bezier(0.55, 0, 0.3, 1)',
} as const

export const FILL = 'forwards' as const

/**
 * Fondu d'opacité de `from` à `to` ; `hold` (0 à 1) garde l'opacité de départ sur cette part de la
 * durée avant de changer (un noir qui ne vient qu'en fin de zoom). Résolu à la fin.
 */
export function fade(
  el: HTMLElement, from: number, to: number, duration: number,
  { hold = 0, easing = 'ease-in' }: { hold?: number, easing?: string } = {},
): Promise<unknown> {
  const frames = hold > 0
    ? [{ opacity: from }, { opacity: from, offset: hold }, { opacity: to }]
    : [{ opacity: from }, { opacity: to }]
  return el.animate(frames, { duration, easing, fill: FILL }).finished.catch(() => {})
}

/** Attend que la page vienne d'être mise en page (après le montage, défilement initial compris). */
export async function nextLayout() {
  await nextTick()
  await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)))
}

/** Images décodées (sinon on zoomerait dans du vide). */
export function decoded(...images: (HTMLImageElement | null | undefined)[]) {
  return Promise.all(images.map((img) => img?.decode().catch(() => {})))
}

/** Défilement horizontal doux de `el` jusqu'à `x` (résolu une fois arrivé). L'aimantation du
 *  défilement est coupée pendant le mouvement (elle le contrarierait). */
export function smoothScrollLeft(el: HTMLElement, x: number): Promise<void> {
  const start = el.scrollLeft
  const distance = Math.min(el.scrollWidth - el.clientWidth, Math.max(0, x)) - start
  if (Math.abs(distance) < 2) return Promise.resolve()
  const duration = Math.min(1500, Math.max(700, Math.abs(distance) * 1.8))
  const ease = (t: number) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2)
  const snap = el.style.scrollSnapType
  el.style.scrollSnapType = 'none'
  return new Promise((resolve) => {
    const t0 = performance.now()
    const step = (now: number) => {
      const t = Math.min(1, (now - t0) / duration)
      el.scrollLeft = start + distance * ease(t)
      if (t < 1) requestAnimationFrame(step)
      else { el.style.scrollSnapType = snap; resolve() }
    }
    requestAnimationFrame(step)
  })
}

/** Défilement doux de la page jusqu'à `y` (résolu une fois arrivé). */
export function smoothScrollTo(y: number): Promise<void> {
  const start = window.scrollY
  const distance = y - start
  if (Math.abs(distance) < 2) return Promise.resolve()
  const duration = Math.min(900, Math.max(400, Math.abs(distance) * 0.6))
  const ease = (t: number) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2)
  return new Promise((resolve) => {
    const t0 = performance.now()
    const step = (now: number) => {
      const t = Math.min(1, (now - t0) / duration)
      window.scrollTo(0, start + distance * ease(t))
      if (t < 1) requestAnimationFrame(step)
      else resolve()
    }
    requestAnimationFrame(step)
  })
}
