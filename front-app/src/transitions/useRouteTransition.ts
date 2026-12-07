import { ref, shallowRef } from 'vue'
import { useRouter, type RouteLocationNormalized, type RouteLocationRaw } from 'vue-router'

const transitionImporters: Record<string, () => Promise<any>> = {
  split: () => import('@/transitions/template/SplitRowsTransition.vue'),
  fade:  () => import('@/transitions/template/SplitRowsTransition.vue'),
}

import DefaultTransition from '@/transitions/template/SplitRowsTransition.vue'
import { reducedMotion } from '@/core/settings/usePlayerSettings'

/** La navigation en cours joue la transition spéciale : le fondu entre pages (App.vue) ne s'y ajoute pas. */
export const specialTransition = ref(false)

export function useRouteTransition() {
  const activeOverlay              = ref<any>(null)
  const transitionColor            = ref('var(--color-black)')
  const currentTransitionComponent = shallowRef<any>(DefaultTransition)
  const isAnimating                = ref(false)
  /** Navigation qui a lancé l'animation en cours : elle seule a le droit de la terminer. */
  let owner: RouteLocationNormalized | null = null

  const router = useRouter()

  const push = router.push.bind(router)
  const replace = router.replace.bind(router)
  router.push = (to: RouteLocationRaw) => (isAnimating.value ? Promise.resolve(undefined) : push(to))
  router.replace = (to: RouteLocationRaw) => (isAnimating.value ? Promise.resolve(undefined) : replace(to))

  router.beforeEach(async (to, from) => {
    // Filet de sécurité (bouton retour du navigateur pendant l'animation…)
    if (isAnimating.value) return false

    specialTransition.value = false
    if (!to.meta.transition || reducedMotion()) return true
    // déjà dans ce jeu (retour du salon ou de la table vers sa fiche) : pas d'animation
    const game = to.params.slug ? `/jeux/${String(to.params.slug)}` : null
    if (game && (from.path === game || from.path.startsWith(`${game}/`))) return true
    specialTransition.value = true

    // Verrou posé AVANT tout await : sinon les clics suivants passent pendant le chargement du composant
    isAnimating.value = true
    owner = to

    try {
      const type = (to.meta.transitionType as string) || 'split'

      if (typeof to.meta.transitionColor === 'string') {
        transitionColor.value = to.meta.transitionColor
      }

      const importer = transitionImporters[type]
      if (importer) {
        const mod = await importer()
        currentTransitionComponent.value = mod.default
      }

      await activeOverlay.value?.leave?.()
    } catch (e) {
      console.error('[transition]', e)
    }

    return true
  })

  router.afterEach((to) => {
    if (to !== owner) return
    owner = null

    const tryEnter = () => {
      if (activeOverlay.value) {
        Promise.resolve(activeOverlay.value.enter?.())
          .catch((e: unknown) => console.error('[transition]', e))
          .finally(() => { isAnimating.value = false })
      } else {
        requestAnimationFrame(tryEnter)
      }
    }
    requestAnimationFrame(tryEnter)
  })

  return { activeOverlay, transitionColor, currentTransitionComponent }
}
