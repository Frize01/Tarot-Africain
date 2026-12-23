/**
 * Transitions entre pages : ce que les pages et le routeur utilisent.
 *  - core/ : calques (rideau, sombre, ciel), relais entre pages, verrou et file de navigation,
 *    scènes et leurs ancrages, réglages de mouvement ;
 *  - effects/ : mouvements réutilisables (zooms) ;
 *  - passages/ : les transitions elles-mêmes (départ + arrivée) ;
 *  - routes.ts : quelle transition entre quelles pages.
 */
export { useTransitionScene } from './core/scenes'
export { installTransitions, lockNavigation, markBack, releaseNavigation } from './core/navigation'
export { arrivalKeepsScroll } from './core/handoff'
export { drawCurtain, liftCurtain } from './core/layers'
export type { DungeonDoorway, Scenes } from './core/types'
export { TRANSITIONS } from './routes'
