/**
 * Branchement des transitions sur le routeur, en un seul endroit :
 *  - un garde unique choisit la transition dans le graphe (routes.ts) et joue son départ ;
 *  - verrou et file d'attente : pendant une transition, une autre navigation (navbar, lien…)
 *    l'annulerait en plein noir. Elle est mise de côté (la dernière demandée) et jouée une fois la
 *    transition finie (destination atteinte, calques retirés, arrivée terminée). Filet de sécurité :
 *    verrou rendu au bout de 8 s.
 */
import type { RouteLocationNormalized, Router } from 'vue-router'
import type { LeaveContext, Transition } from './types'
import { arrivalInProgress, handOff } from './handoff'
import { curtainDrawn, curtainShown } from './layers'
import { reducedMotion } from './motion'
import { sceneAnchors } from './scenes'

// ─── Verrou et file d'attente ───

let lockedTo: string | null = null
let lockToken = 0
let lockTimer = 0
let queued: { to: unknown, replace: boolean } | null = null
/** départ en cours (la page quittée joue encore) */
let leaving = false

/** Transition lancée vers `path` : les autres navigations attendront. Renvoie le jeton du verrou. */
export function lockNavigation(path: string): number {
  lockedTo = path
  window.clearTimeout(lockTimer)
  lockTimer = window.setTimeout(() => releaseNavigation(), 8000)
  return ++lockToken
}

/** Transition abandonnée : navigation rendue, file vidée (seulement si `token` est encore le verrou en place). */
export function releaseNavigation(token?: number) {
  if (token !== undefined && token !== lockToken) return
  lockedTo = null
  queued = null
  window.clearTimeout(lockTimer)
}

/**
 * Que faire d'une navigation vers `path` ? La jouer, la mettre en attente (une transition vers une
 * autre page est en cours), ou l'ignorer (même destination, départ en cours : double clic).
 */
function gate(path: string): 'go' | 'queue' | 'drop' {
  if (lockedTo === null) return 'go'
  if (path !== lockedTo) return 'queue'
  return leaving ? 'drop' : 'go'
}

/** Destination `path` atteinte : attend la fin de l'arrivée (3 s au plus), rend la navigation et
 *  renvoie celle mise en attente. */
async function settle(path: string) {
  if (lockedTo === null || path !== lockedTo) return null
  const t0 = performance.now()
  while ((curtainShown() || arrivalInProgress()) && performance.now() - t0 < 3000) {
    await new Promise((r) => window.setTimeout(r, 100))
  }
  if (lockedTo !== path) return null // verrou repris entre-temps
  const next = queued
  queued = null
  lockedTo = null
  window.clearTimeout(lockTimer)
  return next
}

// ─── Retour en arrière ───

let backRequested = false
/** La navigation qui suit est un retour (bouton Retour de la page) : on ressort par où l'on est venu. */
export function markBack() { backRequested = true }

// ─── Branchement ───

export type RouteTest = (route: RouteLocationNormalized) => boolean
export interface Edge {
  from: RouteTest
  to: RouteTest
  transition: Transition | ((ctx: LeaveContext) => Transition)
}

/** Transition du graphe pour ce changement de page, ou null. */
export function pickTransition(edges: Edge[], ctx: LeaveContext): Transition | null {
  const edge = edges.find((e) => e.from(ctx.from) && e.to(ctx.to))
  if (!edge) return null
  return typeof edge.transition === 'function' ? edge.transition(ctx) : edge.transition
}

/** Branche les transitions du graphe `edges` sur le routeur. */
export function installTransitions(router: Router, edges: Edge[]) {
  type Target = Parameters<typeof router.push>[0]
  const push = router.push
  const replace = router.replace
  const guarded = (go: typeof push, isReplace: boolean) => (to: Target) => {
    const verdict = gate(router.resolve(to).fullPath)
    if (verdict === 'go') return go(to)
    if (verdict === 'queue') queued = { to, replace: isReplace }
    return Promise.resolve()
  }
  router.push = guarded(push, false)
  router.replace = guarded(replace, true)

  // après tous les autres gardes : on ne part pas vers une navigation qui sera refusée
  router.beforeResolve(async (to, from) => {
    // retour du navigateur : l'historique est déjà revenu d'un pas, et l'entrée courante désigne
    // la page quittée comme page suivante (un écouteur popstate passerait après le routeur)
    const back = backRequested || window.history.state?.forward === from.fullPath
    backRequested = false
    // départ déjà en cours (retour du navigateur pendant l'animation), rideau déjà tiré par la
    // page (porte du cachot), première page, animations coupées : pas de transition
    if (leaving || curtainDrawn() || !from.matched.length || reducedMotion()) return true
    const ctx: LeaveContext = { from, to, back }
    const transition = pickTransition(edges, ctx)
    const scene = transition && sceneAnchors(transition.from)
    if (!transition || !scene) return true

    leaving = true
    const token = lockNavigation(to.fullPath)
    try {
      const result = await transition.leave(scene as never, ctx)
      if (result === 'cancel') { releaseNavigation(token); return false }
      if (result !== 'skip') handOff(transition, from)
      return true
    } catch (e) {
      console.error('[transition]', e)
      return true
    } finally {
      leaving = false
    }
  })

  router.afterEach(async (to, _from, failure) => {
    if (failure) return // navigation refusée ou remplacée
    const next = (await settle(to.fullPath)) as { to: Target, replace: boolean } | null
    if (next) (next.replace ? router.replace : router.push)(next.to)
  })
}
