/**
 * Passage de relais entre la page quittée et la page d'arrivée : le départ joué, on note quelle
 * arrivée la page suivante doit jouer ; celle-ci la prend en montant (une seule fois).
 * Filet de sécurité : si personne ne la prend (navigation annulée…), on rend la vue au bout de 5 s.
 */
import type { RouteLocationNormalized } from 'vue-router'
import type { ArriveContext, SceneName, Transition } from './types'
import { uncover } from './layers'

export interface Arrival {
  transition: Transition
  ctx: ArriveContext
}

let pending: Arrival | null = null
/** arrivée en cours (prise, pas finie) */
let arriving: Transition | null = null
let safety = 0

/** Départ joué : la page d'arrivée (scène `transition.to`) fera l'arrivée. */
export function handOff(transition: Transition, from: RouteLocationNormalized) {
  pending = { transition, ctx: { from } }
  arriving = transition
  window.clearTimeout(safety)
  safety = window.setTimeout(() => {
    if (!pending) return
    pending = null
    arriving = null
    uncover(300)
  }, 5000)
}

/** Arrivée attendue par la scène `scene` (prise une fois pour toutes), ou null. */
export function claimArrival(scene: SceneName): Arrival | null {
  if (pending?.transition.to !== scene) return null
  const arrival = pending
  pending = null
  window.clearTimeout(safety)
  return arrival
}

/** Arrivée terminée. */
export function endArrival() { arriving = null }

/** Une arrivée est-elle attendue ou en cours ? */
export const arrivalInProgress = () => arriving !== null

/** L'arrivée en cours place elle-même la page : pas de retour en haut. */
export const arrivalKeepsScroll = () => !!arriving?.keepsScroll
