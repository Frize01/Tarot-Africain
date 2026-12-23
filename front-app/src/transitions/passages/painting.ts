/**
 * Par les tableaux, entre la galerie et la fiche d'un jeu :
 *  - galerie → jeu : on s'approche du tableau sans y entrer, fondu au noir, puis la fiche sort d'une
 *    fumée épaisse (SmokeBackdrop) qui s'ouvre ;
 *  - jeu → galerie : la fiche s'efface dans la fumée qui s'épaissit, puis la galerie recule depuis
 *    le tableau de ce jeu ;
 *  - jeu → accueil : même sortie dans la fumée, puis l'accueil recule depuis une fenêtre du château.
 */
import type { Scenes } from '../core/types'
import { defineTransition } from '../core/types'
import { drawCurtain, liftCurtain, overlay } from '../core/layers'
import { EASE, FILL, decoded, fade, nextLayout } from '../core/motion'
import { centerOf, recedeFrom, zoomToward } from '../effects/zoom'
import { openSmoke, thickenSmoke } from '@/composables/smoke'
import { castleWindowArrival } from './window'

/** Zoom vers un tableau : il occupe une bonne part de l'écran, sans le remplir. */
const paintingZoom = (r: DOMRect) =>
  Math.max(1.2, Math.min(3, (window.innerWidth * 0.7) / r.width, (window.innerHeight * 0.7) / r.height))

/** Sortie d'une fiche de jeu : la page s'efface dans la fumée qui s'épaissit, puis le noir (le rideau reste tiré). */
async function smokeExit({ page }: Scenes['game'], duration = 900) {
  if (!page) return 'skip' as const
  const black = overlay('var(--color-black)')
  page.animate([{ opacity: 1 }, { opacity: 0 }], { duration: duration * 0.6, easing: 'ease-in', fill: FILL })
  fade(black, 0, 1, duration, { hold: 0.5 })
  await thickenSmoke(duration)
  drawCurtain()
  black.remove()
}

export const galleryToGame = defineTransition({
  from: 'gallery',
  to: 'game',
  async leave({ scene, image, black, canvas }, { to }) {
    const target = canvas(String(to.params.slug))
    if (!scene || !image || !black || !target) return 'skip'
    const duration = 950
    const r = target.getBoundingClientRect()
    zoomToward(scene, { at: centerOf(r), zoom: paintingZoom(r), content: image.getBoundingClientRect(), duration, easing: EASE.approach })
    await fade(black, 0, 1, duration, { hold: 0.45 })
    drawCurtain()
  },
  /** on sort du noir pendant que la fumée s'ouvre */
  async arrive() {
    openSmoke()
    liftCurtain(1100, 150)
  },
})

export const gameToGallery = defineTransition({
  from: 'game',
  to: 'gallery',
  leave: (game) => smokeExit(game),
  /** la pièce part rapprochée du tableau du jeu quitté et recule jusqu'à la vue habituelle */
  async arrive({ scene, image, canvas }, { from }) {
    // une fois la page en place (sur mobile : défilée jusqu'au tableau quitté)
    await nextLayout()
    const target = canvas(String(from.params.slug))
    if (!scene || !image || !target) { liftCurtain(600, 0); return }
    await decoded(image instanceof HTMLImageElement ? image : null)
    const r = target.getBoundingClientRect()
    const done = recedeFrom(scene, { at: centerOf(r), zoom: paintingZoom(r), content: image.getBoundingClientRect(), duration: 1300 })
    liftCurtain(Math.round(1300 * 0.55), 0)
    await done
  },
})

export const gameToHome = defineTransition({
  from: 'game',
  to: 'castle',
  leave: (game) => smokeExit(game),
  arrive: (castle) => castleWindowArrival(castle),
})
