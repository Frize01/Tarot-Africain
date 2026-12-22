/**
 * Passages de la galerie vers l'accueil, le rideau noir (pageCurtain) couvrant le changement de page :
 *  - par la fenêtre (lien Accueil de la navbar) : on traverse la fenêtre à barreaux de la cellule
 *    (GalleryView), puis on ressort par une fenêtre éclairée du château, qui recule jusqu'au héros ;
 *  - par la porte (bouton Retour, retour du navigateur) : on recule hors de la galerie, puis on
 *    ressort par la porte du cachot, qui se referme (DungeonSection) — l'inverse de l'entrée.
 */
import { drawCurtain, liftCurtain } from '@/composables/pageCurtain'

export type Passage = 'window' | 'door'

let pending: Passage | null = null
/** passage dont l'arrivée est en cours (l'accueil ne doit pas être remis en haut, cf. routeur) */
let arriving: Passage | null = null
let safety = 0

export const reducedMotion = () =>
  document.documentElement.hasAttribute('data-reduced-motion')
  || window.matchMedia('(prefers-reduced-motion: reduce)').matches

/** Fin de la sortie (galerie) : rideau tiré, l'accueil fera l'arrivée. */
export function leaveBy(passage: Passage) {
  drawCurtain()
  pending = passage
  arriving = passage
  // filet de sécurité : si l'accueil ne s'affiche pas (navigation annulée…), on rend la vue
  window.clearTimeout(safety)
  safety = window.setTimeout(() => {
    if (!pending) return
    pending = null
    arriving = null
    liftCurtain(300, 0)
  }, 5000)
}

/** Par où l'accueil arrive-t-il ? (une seule fois) */
export function takePassage(): Passage | null {
  const was = pending
  pending = null
  window.clearTimeout(safety)
  return was
}

/** Arrivée terminée. */
export function endPassage() { arriving = null }

/** Une arrivée par la porte place elle-même la page (sur le cachot) : pas de retour en haut. */
export const holdsScroll = () => arriving === 'door'

/** Recul hors de la galerie (vers la porte) : l'ombre gagne depuis les bords (`vignette`), la pièce
 *  s'éteint et se brouille (`scene`), puis le noir (`black`). Pas de dézoom : il découvrirait les
 *  bords de l'image. */
export async function playStepBack(scene: HTMLElement, vignette: HTMLElement, black: HTMLElement, duration = 850) {
  const fill = 'forwards' as const
  scene.animate(
    [{ filter: 'brightness(1) blur(0)' }, { filter: 'brightness(0.55) blur(2px)' }],
    { duration, easing: 'ease-in', fill },
  )
  vignette.animate([{ opacity: 0 }, { opacity: 1, offset: 0.7 }, { opacity: 1 }], { duration, easing: 'ease-out', fill })
  await black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.4 }, { opacity: 1 }], { duration, easing: 'ease-in', fill }).finished
}

/**
 * Étapes d'un zoom de 1 à `zoom` autour du point (ox, oy) de l'écran, qui amène ce point vers le
 * centre de l'écran sans jamais découvrir les bords de `content` (rectangle à l'écran de ce qui
 * est zoomé) : le recentrage est freiné tant que l'image ne déborde pas assez.
 */
function zoomPath(content: DOMRect, ox: number, oy: number, zoom: number, steps = 10) {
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
    const dx = axis(ox, content.left, content.right, vw, (vw / 2 - ox) * p, s)
    const dy = axis(oy, content.top, content.bottom, vh, (vh / 2 - oy) * p, s)
    return `translate(${dx}px, ${dy}px) scale(${s})`
  })
}

/** Fond de la galerie : la caméra fonce dans la fenêtre (élément `scene`, ancre `target`, image
 *  `content`), une lueur de lune discrète monte (`glow`), puis le noir (`black`). */
export async function playWindowExit(
  scene: HTMLElement, content: HTMLElement, target: HTMLElement, glow: HTMLElement, black: HTMLElement, duration = 1300,
) {
  const box = scene.getBoundingClientRect()
  const win = target.getBoundingClientRect()
  const vw = window.innerWidth
  const vh = window.innerHeight
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  // au bout, l'ouverture déborde de l'écran : on passe à travers
  const zoom = Math.max(vw / win.width, vh / win.height) * 1.3
  scene.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const fill = 'forwards' as const
  scene.animate(
    zoomPath(content.getBoundingClientRect(), cx, cy, zoom).map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.45, 0, 0.7, 0.7)', fill },
  )
  glow.style.setProperty('--cx', `${cx}px`)
  glow.style.setProperty('--cy', `${cy}px`)
  glow.animate([{ opacity: 0 }, { opacity: 0.15, offset: 0.4 }, { opacity: 0.45 }], { duration, easing: 'ease-in', fill })
  await black.animate([{ opacity: 0 }, { opacity: 0, offset: 0.62 }, { opacity: 1 }], { duration, easing: 'ease-in', fill }).finished
}

/** Arrivée à l'accueil : la vue (`hero`) part d'une fenêtre éclairée du château (la plus grande
 *  visible à l'écran) et recule jusqu'à la vue d'ensemble, pendant que le rideau se lève. */
export async function playWindowArrival(hero: HTMLElement | null, duration = 1700) {
  if (!hero) { liftCurtain(500, 0); endPassage(); return }
  const lights = [...hero.querySelectorAll<HTMLImageElement>('.castle-windows__light')]
  // vignettes et château décodés : sinon on reculerait depuis du vide
  await Promise.all([...hero.querySelectorAll('img')].map((img) => img.decode().catch(() => {})))
  const vw = window.innerWidth
  const vh = window.innerHeight
  const visible = lights
    .map((img) => img.getBoundingClientRect())
    .filter((r) => r.width > 0 && r.height > 0 && r.left >= 0 && r.right <= vw && r.top >= 0 && r.bottom <= vh)
    .sort((a, b) => b.width * b.height - a.width * a.height)
  const win = visible[0]
  if (!win) { liftCurtain(600, 0); endPassage(); return }

  const box = hero.getBoundingClientRect()
  const cx = win.left + win.width / 2
  const cy = win.top + win.height / 2
  const zoom = Math.min(30, Math.max(vw / win.width, vh / win.height) * 1.1)
  hero.style.transformOrigin = `${cx - box.left}px ${cy - box.top}px`
  const anim = hero.animate(
    zoomPath(box, cx, cy, zoom).reverse().map((transform) => ({ transform })),
    { duration, easing: 'cubic-bezier(0.25, 0.8, 0.25, 1)' },
  )
  liftCurtain(Math.round(duration * 0.45), 0)
  await anim.finished.catch(() => {})
  hero.style.transformOrigin = ''
  endPassage()
}
