/**
 * Densité de la fumée (SmokeBackdrop, fond de la fiche d'un jeu et du lobby) : le décor est posé
 * une fois par App.vue et reste d'une page à l'autre ; les pages en règlent l'épaisseur.
 *  - `openSmoke` : arrivée par un tableau de la galerie, la fumée part dense et s'ouvre ;
 *  - `thickenSmoke` : départ vers la galerie, elle s'épaissit jusqu'à tout couvrir.
 */
let from = 1
let to = 1
let start = 0
let length = 0

const ease = (p: number) => 1 - (1 - p) ** 3

/** Densité à l'instant `now` (1 = normale). */
export function smokeDensity(now = performance.now()) {
  if (length <= 0) return to
  const p = Math.min(1, Math.max(0, (now - start) / length))
  return from + (to - from) * ease(p)
}

function go(target: number, ms: number, origin = smokeDensity()) {
  from = origin
  to = target
  start = performance.now()
  length = ms
}

/** La fumée part épaisse et s'ouvre jusqu'à sa densité normale. */
export function openSmoke(ms = 2600) { go(1, ms, 1.6) }

/** La fumée s'épaissit (résolu une fois épaisse). */
export function thickenSmoke(ms = 900): Promise<void> {
  go(2.6, ms)
  return new Promise((resolve) => window.setTimeout(resolve, ms))
}

/** Densité normale, tout de suite. */
export function resetSmoke() { go(1, 0, 1) }
