/**
 * Les pages déclarent leur scène et ses points d'ancrage : le départ d'une transition les y trouve,
 * et la page joue l'arrivée qui lui est destinée une fois montée.
 */
import { onBeforeUnmount, onMounted } from 'vue'
import type { ArriveContext, SceneName, Scenes } from './types'
import { claimArrival, endArrival } from './handoff'
import { uncover } from './layers'

type Anchors<K extends SceneName> = () => Scenes[K]

const active = new Map<SceneName, Anchors<SceneName>>()

/** Ancrages de la scène `name` affichée, ou null si elle n'est pas à l'écran. */
export function sceneAnchors<K extends SceneName>(name: K): Scenes[K] | null {
  const anchors = active.get(name) as Anchors<K> | undefined
  return anchors ? anchors() : null
}

/**
 * Déclare la scène de la page (à appeler dans son setup). `anchors` est lu au moment de jouer.
 * `otherwise` : joué au montage quand la page n'arrive pas par une transition.
 * Renvoie l'arrivée prise (contexte : page quittée), dès le setup, pour que la page se prépare
 * (ex. la galerie se place face au tableau qu'on vient de quitter).
 */
export function useTransitionScene<K extends SceneName>(
  name: K, anchors: Anchors<K>, { otherwise }: { otherwise?: () => void } = {},
): { arrival: ArriveContext | null } {
  active.set(name, anchors as Anchors<SceneName>)
  onBeforeUnmount(() => { if (active.get(name) === anchors) active.delete(name) })

  const arrival = claimArrival(name)
  onMounted(async () => {
    if (!arrival) { otherwise?.(); return }
    try {
      await arrival.transition.arrive(anchors() as never, arrival.ctx)
    } catch (e) {
      console.error('[transition]', e)
      uncover()
    } finally {
      endArrival()
    }
  })
  return { arrival: arrival?.ctx ?? null }
}
