/**
 * Par la porte du cachot, de la galerie vers l'accueil (bouton Retour, retour du navigateur) : on
 * recule hors de la galerie, puis on ressort par la porte du cachot, qui se referme (DungeonSection).
 * L'entrée par cette porte (accueil → galerie) est jouée par DungeonSection elle-même : elle tire
 * son rideau, la galerie le lève en montant.
 */
import { defineTransition } from '../core/types'
import { drawCurtain, liftCurtain } from '../core/layers'
import { FILL, fade } from '../core/motion'

export const galleryToDungeon = defineTransition({
  from: 'gallery',
  to: 'castle',
  // l'accueil se place lui-même sur le cachot
  keepsScroll: true,
  /** Recul hors de la galerie : l'ombre gagne depuis les bords, la pièce s'éteint et se brouille,
   *  puis le noir. Pas de dézoom : il découvrirait les bords de l'image. */
  async leave({ scene, vignette, black }) {
    if (!scene || !vignette || !black) return 'skip'
    const duration = 850
    scene.animate([{ filter: 'brightness(1) blur(0)' }, { filter: 'brightness(0.55) blur(2px)' }], { duration, easing: 'ease-in', fill: FILL })
    vignette.animate([{ opacity: 0 }, { opacity: 1, offset: 0.7 }, { opacity: 1 }], { duration, easing: 'ease-out', fill: FILL })
    await fade(black, 0, 1, duration, { hold: 0.4 })
    drawCurtain()
  },
  async arrive({ dungeon }) {
    if (dungeon) await dungeon.leaveGallery()
    else liftCurtain(500, 0)
  },
})
