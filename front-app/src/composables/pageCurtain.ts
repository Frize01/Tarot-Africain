/**
 * Rideau noir entre deux pages : tiré par la page qu'on quitte (fin d'une animation d'entrée, cf.
 * DungeonSection), levé par la page d'arrivée une fois affichée (cf. GalleryView).
 *
 * Il vit directement dans <body>, hors de l'application : il couvre le changement de page (fondu
 * entre pages, retour en haut, chargement de la page suivante), que la page de départ ne peut pas
 * masquer puisqu'elle disparaît avec lui.
 */
const ID = 'page-curtain'

/** Tire le rideau (noir immédiat). */
export function drawCurtain() {
  if (document.getElementById(ID)) return
  const el = document.createElement('div')
  el.id = ID
  el.dataset.pageCurtain = '' // reste pendant le fondu de levée (l'id, lui, est retiré)
  el.setAttribute('aria-hidden', 'true')
  Object.assign(el.style, {
    position: 'fixed',
    inset: '0',
    zIndex: '300',
    background: 'var(--color-black)',
    pointerEvents: 'none',
  })
  document.body.appendChild(el)
}

/** Lève le rideau en fondu (ou d'un coup avec `duration` = 0). Renvoie false s'il n'était pas tiré. */
export function liftCurtain(duration = 1000, delay = 100): boolean {
  const el = document.getElementById(ID)
  if (!el) return false
  if (duration <= 0) { el.remove(); return true }
  el.removeAttribute('id') // un nouveau rideau peut être tiré pendant le fondu
  const fade = el.animate([{ opacity: 1 }, { opacity: 0 }], { duration, delay, easing: 'ease-out', fill: 'forwards' })
  fade.finished.finally(() => el.remove())
  return true
}

/** Un rideau est-il à l'écran (tiré, ou en train de se lever) ? */
export const curtainShown = () => !!document.querySelector('[data-page-curtain]')
