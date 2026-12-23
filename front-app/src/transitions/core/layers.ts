/**
 * Calques plein écran des transitions. Ils vivent directement dans <body>, hors de l'application :
 * ils couvrent le changement de page (fondu entre pages, retour en haut, chargement de la page
 * suivante), que la page de départ ne peut pas masquer puisqu'elle disparaît avec lui.
 *  - le rideau (noir, tout en haut) : tiré par la page qu'on quitte, levé par la page d'arrivée ;
 *  - le sombre : cache la fin d'un zoom qui n'atteint jamais son but (fenêtre, lune) ;
 *  - le ciel : copie du décor SkyBackdrop, qui arrive ou repart avec les pages sous le ciel ;
 *  - les calques passagers (lueur, noir d'une sortie), sous le rideau.
 */
import nightSky from '@/assets/images/castle/night-sky.webp'
import { fade } from './motion'

// ─── Le rideau ───

const CURTAIN_ID = 'page-curtain'

/** Tire le rideau (noir immédiat). */
export function drawCurtain() {
  if (document.getElementById(CURTAIN_ID)) return
  const el = document.createElement('div')
  el.id = CURTAIN_ID
  el.dataset.pageCurtain = '' // reste pendant le fondu de levée (l'id, lui, est retiré)
  el.setAttribute('aria-hidden', 'true')
  Object.assign(el.style, {
    position: 'fixed', inset: '0', zIndex: '300', background: 'var(--color-black)', pointerEvents: 'none',
  })
  document.body.appendChild(el)
}

/** Lève le rideau en fondu (ou d'un coup avec `duration` = 0). Renvoie false s'il n'était pas tiré. */
export function liftCurtain(duration = 1000, delay = 100): boolean {
  const el = document.getElementById(CURTAIN_ID)
  if (!el) return false
  if (duration <= 0) { el.remove(); return true }
  el.removeAttribute('id') // un nouveau rideau peut être tiré pendant le fondu
  const lift = el.animate([{ opacity: 1 }, { opacity: 0 }], { duration, delay, easing: 'ease-out', fill: 'forwards' })
  lift.finished.finally(() => el.remove())
  return true
}

/** Le rideau est-il tiré (pas en train de se lever) ? */
export const curtainDrawn = () => !!document.getElementById(CURTAIN_ID)

/** Un rideau est-il à l'écran (tiré, ou en train de se lever) ? */
export const curtainShown = () => !!document.querySelector('[data-page-curtain]')

// ─── Calques passagers ───

/** Calque plein écran temporaire (lueur, noir), au-dessus de la page et sous le rideau, transparent. */
export function overlay(background: string, id?: string) {
  const el = document.createElement('div')
  if (id) el.id = id
  el.setAttribute('aria-hidden', 'true')
  Object.assign(el.style, { position: 'fixed', inset: '0', zIndex: '250', pointerEvents: 'none', opacity: '0', background })
  document.body.appendChild(el)
  return el
}

// ─── Le sombre ───

const DARK_ID = 'transition-dark'

/** Le sombre monte sur la seconde moitié de `duration` et reste pour la page d'arrivée. */
export function darken(duration: number) {
  document.getElementById(DARK_ID)?.remove()
  return fade(overlay('#05070a', DARK_ID), 0, 1, duration, { hold: 0.45 })
}

/** La page d'arrivée efface le sombre (s'il y en a un). */
export function clearDark(duration: number) {
  const dark = document.getElementById(DARK_ID)
  if (dark) fade(dark, 1, 0, duration, { easing: 'ease-out' }).then(() => dark.remove())
}

// ─── Le ciel ───

const SKY_ID = 'sky-veil'
/** taille de l'image du ciel, et son cadrage (comme SkyBackdrop : cover, 70 % 50 %) */
export const SKY_IMAGE = { w: 1344, h: 756, x: 0.7, y: 0.5 }

/**
 * Calque du ciel de nuit, identique au décor SkyBackdrop (même cadrage, même assombrissement) :
 * au-dessus des pages, sous la navbar. Prolongé vers le bas d'un dégradé qui le fond dans le ciel
 * du château pendant le mouvement (le bas du ciel de nuit est plus clair). Posé à l'opacité
 * `opacity` ; résolu une fois l'image décodée.
 */
export async function showSky(opacity = 1): Promise<HTMLElement> {
  document.getElementById(SKY_ID)?.remove()
  const veil = document.createElement('div')
  veil.id = SKY_ID
  veil.setAttribute('aria-hidden', 'true')
  Object.assign(veil.style, {
    position: 'fixed', left: '0', right: '0', top: '0', height: '100lvh', zIndex: '45',
    pointerEvents: 'none', background: '#141c26', opacity: String(opacity),
  })
  veil.innerHTML = `
    <img src="${nightSky}" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;object-position:${SKY_IMAGE.x * 100}% ${SKY_IMAGE.y * 100}%">
    <div style="position:absolute;inset:0;background:linear-gradient(to bottom, transparent 40%, rgb(10 14 20 / 0.35) 100%)"></div>
    <div style="position:absolute;left:0;right:0;top:100%;height:30vh;background:linear-gradient(to bottom, #33363a, rgb(23 49 66 / 0))"></div>`
  document.body.appendChild(veil)
  await veil.querySelector('img')?.decode().catch(() => {})
  return veil
}

/** Le calque du ciel laissé par la page de départ (null s'il n'y en a pas). */
export const skyShown = () => document.getElementById(SKY_ID)

export function removeSky() { document.getElementById(SKY_ID)?.remove() }

// ─── Ensemble ───

/** Rend la vue : retire ciel et sombre, lève le rideau (arrivée impossible, filet de sécurité). */
export function uncover(duration = 500) {
  removeSky()
  document.getElementById(DARK_ID)?.remove()
  liftCurtain(duration, 0)
}
