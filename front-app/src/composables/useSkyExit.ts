import { onBeforeRouteLeave } from 'vue-router'
import { lockNavigation, playSkyLeave, playSkyToMoon, reducedMotion } from '@/composables/pagePassage'

/**
 * Pages sous le ciel (Mon compte, authentification) : les panneaux s'effacent dans le ciel, puis
 *  - vers l'accueil : on redescend vers le château ;
 *  - vers la galerie : on fonce vers la lune et l'on rentre par la fenêtre à barreaux
 * (cf. pagePassage).
 */
export function useSkyExit() {
  let leaving = false
  onBeforeRouteLeave(async (to) => {
    if ((to.name !== 'home' && to.name !== 'games') || leaving || reducedMotion()) return true
    leaving = true
    lockNavigation(to.fullPath)
    if (to.name === 'games') await playSkyToMoon()
    else await playSkyLeave()
    return true
  })
}
