/**
 * Par les fenêtres, entre l'accueil et la galerie (liens Accueil / Jeux de la navbar) :
 *  - accueil → galerie : on fonce dans une fenêtre éclairée du château, puis la galerie recule
 *    depuis sa fenêtre à barreaux ; si le cachot est plus près que le haut de la page, on entre
 *    plutôt par sa porte (DungeonSection joue l'entrée) ;
 *  - galerie → accueil : on traverse la fenêtre à barreaux, puis on ressort par une fenêtre
 *    éclairée du château, qui recule jusqu'au héros.
 * Le rideau noir couvre le changement de page.
 */
import type { Scenes } from '../core/types'
import { defineTransition } from '../core/types'
import { drawCurtain, clearDark, liftCurtain, overlay, removeSky } from '../core/layers'
import { decoded, fade, nextLayout, smoothScrollLeft, smoothScrollTo } from '../core/motion'
import { centerOf, fillZoom, recedeFrom, riseGlow, zoomToward } from '../effects/zoom'

/** on approche la fenêtre du plein écran sans la remplir (départ), ou on en part un peu plus loin (arrivée) */
const DIVE = 0.92
const RECEDE = 0.78

/** Fenêtre éclairée du château (la plus grande entièrement à l'écran), images décodées. */
async function castleWindow(hero: HTMLElement): Promise<DOMRect | null> {
  await decoded(...hero.querySelectorAll('img'))
  const vw = window.innerWidth
  const vh = window.innerHeight
  return [...hero.querySelectorAll<HTMLImageElement>('.castle-windows__light')]
    .map((img) => img.getBoundingClientRect())
    .filter((r) => r.width > 0 && r.height > 0 && r.left >= 0 && r.right <= vw && r.top >= 0 && r.bottom <= vh)
    .sort((a, b) => b.width * b.height - a.width * a.height)[0] ?? null
}

/** Le reste de la page est rogné pendant le zoom du héros. */
async function clipped(page: HTMLElement | null, run: () => Promise<unknown>) {
  if (page) page.style.overflow = 'clip'
  try { return await run() } finally { if (page) page.style.overflow = '' }
}

/**
 * Ce qu'on voit de l'image de la galerie : sa boîte rognée par celle de la scène. Sur mobile la
 * scène défile en largeur et coupe l'image ; le zoom (qui agrandit la scène entière) ne doit pas
 * découvrir les bords de la scène, sinon le fond noir de la page apparaît à côté.
 */
function visibleImage(scene: HTMLElement, image: HTMLElement) {
  const a = image.getBoundingClientRect()
  const b = scene.getBoundingClientRect()
  const left = Math.max(a.left, b.left), top = Math.max(a.top, b.top)
  return new DOMRect(left, top, Math.min(a.right, b.right) - left, Math.min(a.bottom, b.bottom) - top)
}

/** Sur mobile, si l'on a tourné la tête vers un autre tableau : on revient face à la fenêtre à barreaux. */
async function faceWindow(scene: HTMLElement, target: HTMLElement) {
  const s = scene.getBoundingClientRect()
  const w = target.getBoundingClientRect()
  if (w.left >= s.left && w.right <= s.right) return
  await smoothScrollLeft(scene, scene.scrollLeft + (w.left + w.width / 2) - (s.left + s.width / 2))
}

// ─── Les mouvements (réutilisés par d'autres transitions) ───

/** Arrivée à l'accueil : la vue part d'une fenêtre éclairée du château et recule jusqu'au héros,
 *  pendant que le rideau se lève. */
export async function castleWindowArrival({ page, hero }: Scenes['castle'], duration = 1700) {
  const win = hero && await castleWindow(hero)
  if (!hero || !win) { liftCurtain(hero ? 600 : 500, 0); return }
  await clipped(page, () => {
    const done = recedeFrom(hero, { at: centerOf(win), zoom: fillZoom(win, RECEDE, 30), duration })
    liftCurtain(Math.round(duration * 0.45), 0)
    return done
  })
}

/** Arrivée dans la galerie par sa fenêtre à barreaux : la pièce part collée à la fenêtre et recule
 *  jusqu'à la vue d'ensemble, pendant que le noir (rideau, ou sombre et ciel en venant de la lune) s'efface. */
export async function galleryWindowArrival({ scene, image, window: target }: Scenes['gallery'], duration = 1700) {
  // une fois la page en place (sur mobile : défilée jusqu'au jeu phare)
  await nextLayout()
  if (!scene || !image || !target) { removeSky(); clearDark(600); liftCurtain(600, 0); return }
  await decoded(image instanceof HTMLImageElement ? image : null)
  const win = target.getBoundingClientRect()
  const done = recedeFrom(scene, { at: centerOf(win), zoom: fillZoom(win, RECEDE), content: visibleImage(scene, image), duration })
  const lift = Math.round(duration * 0.45)
  liftCurtain(lift, 0)
  removeSky()
  clearDark(lift)
  await done
}

/** Fond de la galerie : la caméra fonce dans la fenêtre à barreaux, son clair de lune monte
 *  (sur mobile, la vue revient d'abord face à la fenêtre si l'on a tourné la tête). */
export async function galleryWindowDive({ scene, image, window: target, glow }: Scenes['gallery'], duration = 1300) {
  if (!scene || !image || !target || !glow) return null
  await faceWindow(scene, target)
  const win = target.getBoundingClientRect()
  const at = centerOf(win)
  zoomToward(scene, { at, zoom: fillZoom(win, DIVE), content: visibleImage(scene, image), duration })
  riseGlow(glow, duration, at)
  return duration
}

// ─── Les transitions ───

export const homeToGallery = defineTransition({
  from: 'castle',
  to: 'gallery',
  async leave({ page, hero, dungeon }) {
    if (!hero) return 'skip'
    // le cachot est plus près que le haut de la page : on entre par sa porte (elle tire son rideau)
    if (dungeon && dungeon.doorDistance() < window.scrollY) { dungeon.enterDoor(); return 'cancel' }
    await smoothScrollTo(0)
    if (page) page.style.overflow = 'clip'
    const win = await castleWindow(hero)
    if (!win) { if (page) page.style.overflow = ''; return 'skip' }
    const duration = 1300
    const at = centerOf(win)
    const glow = overlay(`radial-gradient(circle at ${at.x}px ${at.y}px, rgb(255 214 150 / 0.55) 0%, rgb(255 170 90 / 0.25) 22%, transparent 55%)`)
    const black = overlay('var(--color-black)')
    zoomToward(hero, { at, zoom: fillZoom(win, DIVE, 30), duration })
    riseGlow(glow, duration)
    await fade(black, 0, 1, duration, { hold: 0.62 })
    drawCurtain()
    glow.remove()
    black.remove()
  },
  arrive: (gallery) => galleryWindowArrival(gallery),
})

export const galleryToHome = defineTransition({
  from: 'gallery',
  to: 'castle',
  async leave(gallery) {
    const duration = gallery.black && await galleryWindowDive(gallery)
    if (!duration || !gallery.black) return 'skip'
    await fade(gallery.black, 0, 1, duration, { hold: 0.62 })
    drawCurtain()
  },
  arrive: (castle) => castleWindowArrival(castle),
})
