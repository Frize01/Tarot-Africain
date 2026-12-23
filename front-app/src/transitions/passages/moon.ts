/**
 * Par la lune, entre la galerie et les pages sous le ciel (Mon compte, authentification) :
 *  - galerie → ciel : on fonce dans la fenêtre à barreaux, tout devient sombre, et l'on ressort
 *    dans le ciel, tout près de la lune, qui recule jusqu'au ciel entier ;
 *  - ciel → galerie : les panneaux s'effacent dans le ciel, on fonce vers la lune, tout devient
 *    sombre ; la galerie recule ensuite depuis sa fenêtre à barreaux.
 * Le sombre cache la fin des zooms, qui n'atteignent jamais la fenêtre ni la lune.
 */
import { defineTransition } from '../core/types'
import { SKY_IMAGE, clearDark, darken, showSky, skyShown } from '../core/layers'
import { EASE, decoded, fade } from '../core/motion'
import { recedeFrom, zoomFrames, zoomToward, type ZoomOptions } from '../effects/zoom'
import { galleryWindowArrival, galleryWindowDive } from './window'

/** la lune dans l'image du ciel (fraction de sa largeur et de sa hauteur) */
const MOON = { x: 965 / 1344, y: 135 / 756 }
const MOON_ZOOM = 3.2

/** Zoom du calque du ciel vers la lune (cadrage de SkyBackdrop : cover, 70 % 50 %). */
function moonZoom(veil: HTMLElement): Omit<ZoomOptions, 'duration'> {
  // boîte hors transformation en cours (le calque peut déjà être agrandi) ; il est fixé en haut à gauche
  const box = new DOMRect(0, 0, veil.offsetWidth, veil.offsetHeight)
  const s = Math.max(box.width / SKY_IMAGE.w, box.height / SKY_IMAGE.h)
  const w = SKY_IMAGE.w * s
  const h = SKY_IMAGE.h * s
  const at = { x: (box.width - w) * SKY_IMAGE.x + MOON.x * w, y: (box.height - h) * SKY_IMAGE.y + MOON.y * h }
  return { at, zoom: MOON_ZOOM, box }
}

export const galleryToSky = defineTransition({
  from: 'gallery',
  to: 'sky',
  async leave(gallery) {
    // le ciel attend, invisible, déjà zoomé sur la lune
    const veil = await showSky(0)
    const duration = await galleryWindowDive(gallery)
    if (!duration) { veil.remove(); return 'skip' }
    veil.style.transform = zoomFrames(veil, moonZoom(veil)).pop()!.transform
    await darken(duration)
    veil.style.opacity = '1'
  },
  /** la vue recule depuis la lune jusqu'au ciel entier, puis le calque s'efface sur la page */
  async arrive({ image }) {
    await decoded(image)
    const veil = skyShown()
    if (!veil) { clearDark(300); return }
    clearDark(600)
    veil.style.transform = '' // le recul part de là, et y laisse le calque
    await recedeFrom(veil, { ...moonZoom(veil), duration: 1500 })
    await fade(veil, 1, 0, 350, { easing: 'ease-out' })
    veil.remove()
  },
})

export const skyToGallery = defineTransition({
  from: 'sky',
  to: 'gallery',
  async leave() {
    const veil = await showSky(0)
    await fade(veil, 0, 1, 400)
    const duration = 1100
    zoomToward(veil, { ...moonZoom(veil), duration, easing: EASE.dive })
    await darken(duration)
  },
  arrive: (gallery) => galleryWindowArrival(gallery),
})
