/**
 * Fumée des tableaux de la galerie : la même que le fond des pages de jeu (smokeGl), calculée une
 * seule fois pour tous les tableaux, dans un petit canevas hors de la page, découpé en bandes
 * verticales, en voile (transparente entre les volutes) : chaque tableau recopie la sienne (des volutes différentes d'un tableau à l'autre).
 *  - calcul arrêté dès qu'aucun tableau n'est affiché ; rien quand l'onglet est caché ;
 *  - mouvement réduit : une image fixe ; sans WebGL : pas de fumée.
 */
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import { createSmokeGl, type SmokeGl } from './smokeGl'

/** nombre de bandes (une par tableau, réparties selon `slot`) */
const BANDS = 6
const BAND_W = 64
const HEIGHT = 96

type Painter = (source: HTMLCanvasElement, sx: number, sw: number, sh: number) => void

const painters = new Map<Painter, number>()
let canvas: HTMLCanvasElement | null = null
let smoke: SmokeGl | null = null
let failed = false
let raf = 0
let start = 0
let lastFrame = 0

function frame(now: number) {
  if (!smoke || !canvas) return
  smoke.draw(BAND_W * BANDS, HEIGHT, reducedMotion() ? 40 : 40 + (now - start) / 1000)
  for (const [paint, slot] of painters) paint(canvas, (slot % BANDS) * BAND_W, BAND_W, HEIGHT)
}

function loop(now: number) {
  raf = requestAnimationFrame(loop)
  if (document.hidden || now - lastFrame < 40) return
  lastFrame = now
  frame(now)
}

/** Abonne un tableau (`slot` : sa bande) ; renvoie de quoi le désabonner. Faux sans WebGL. */
export function watchSmoke(slot: number, paint: Painter): (() => void) | null {
  if (failed) return null
  if (!smoke) {
    canvas = document.createElement('canvas')
    smoke = createSmokeGl(canvas, true)
    if (!smoke) { failed = true; canvas = null; return null }
    start = performance.now()
  }
  painters.set(paint, slot)
  if (reducedMotion()) frame(performance.now())
  else if (!raf) raf = requestAnimationFrame(loop)
  return () => {
    painters.delete(paint)
    if (painters.size) return
    cancelAnimationFrame(raf)
    raf = 0
    smoke?.lose()
    smoke = null
    canvas = null
  }
}
