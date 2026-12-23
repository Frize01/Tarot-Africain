/**
 * Par le ciel, entre l'accueil et les pages sous le ciel (Mon compte, authentification) :
 *  - accueil → ciel : on lève les yeux, la page descend et sort par le bas pendant que le ciel de
 *    nuit arrive par le haut ; le calque du ciel s'efface ensuite sur le décor SkyBackdrop ;
 *  - ciel → accueil : les panneaux s'effacent dans le ciel, puis on redescend : le ciel part par le
 *    haut et l'accueil remonte depuis le bas.
 */
import { defineTransition } from '../core/types'
import { removeSky, showSky, skyShown } from '../core/layers'
import { EASE, FILL, decoded, fade, smoothScrollTo } from '../core/motion'

const GLANCE = 1300

export const homeToSky = defineTransition({
  from: 'castle',
  to: 'sky',
  async leave({ page }) {
    if (!page) return 'skip'
    await smoothScrollTo(0)
    const veil = await showSky(0) // posé invisible le temps du décodage, puis il arrive par le haut
    veil.style.opacity = '1'
    const drop = veil.getBoundingClientRect().height
    veil.animate([{ transform: 'translateY(-100%)' }, { transform: 'translateY(0)' }], { duration: GLANCE, easing: EASE.glance, fill: FILL })
    await page.animate([{ transform: 'translateY(0)' }, { transform: `translateY(${drop}px)` }], { duration: GLANCE, easing: EASE.glance, fill: FILL })
      .finished.catch(() => {})
  },
  /** le décor affiché, le calque s'efface : la page apparaît dessous */
  async arrive({ image }) {
    await decoded(image)
    const veil = skyShown()
    if (!veil) return
    await fade(veil, 1, 0, 450, { easing: 'ease-out' })
    veil.remove()
  },
})

export const skyToHome = defineTransition({
  from: 'sky',
  to: 'castle',
  async leave() {
    await fade(await showSky(0), 0, 1, 450)
  },
  async arrive({ page }) {
    const veil = skyShown()
    if (!veil || !page) { removeSky(); return }
    const drop = veil.getBoundingClientRect().height
    veil.animate([{ transform: 'translateY(0)' }, { transform: 'translateY(-100%)' }], { duration: GLANCE, easing: EASE.glance, fill: FILL })
    await page.animate([{ transform: `translateY(${drop}px)` }, { transform: 'translateY(0)' }], { duration: GLANCE, easing: EASE.glance })
      .finished.catch(() => {})
    veil.remove()
  },
})
