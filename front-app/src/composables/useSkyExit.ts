import { onBeforeRouteLeave } from 'vue-router'
import { lockNavigation, playSkyLeave, reducedMotion } from '@/composables/pagePassage'

/**
 * Pages sous le ciel (Mon compte, authentification) : vers l'accueil, les panneaux s'effacent dans
 * le ciel, puis l'accueil redescend vers le château (cf. pagePassage).
 */
export function useSkyExit() {
  let leaving = false
  onBeforeRouteLeave(async (to) => {
    if (to.name !== 'home' || leaving || reducedMotion()) return true
    leaving = true
    lockNavigation(to.fullPath)
    await playSkyLeave()
    return true
  })
}
