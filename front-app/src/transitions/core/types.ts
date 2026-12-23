import type { RouteLocationNormalized } from 'vue-router'

/** Porte du cachot de l'accueil (DungeonSection) : elle joue elle-même son entrée et son retour. */
export interface DungeonDoorway {
  enterDoor(): void
  leaveGallery(): Promise<void>
  doorDistance(): number
}

/**
 * Scènes où se jouent les transitions, et leurs points d'ancrage (déclarés par la page avec
 * useTransitionScene). Un ancrage peut manquer (page pas encore en place) : la transition s'en passe.
 */
export interface Scenes {
  /** l'accueil : le château (héros) et le cachot */
  castle: { page: HTMLElement | null, hero: HTMLElement | null, dungeon: DungeonDoorway | null }
  /** la galerie « Nos jeux » */
  gallery: {
    /** ce qui est zoomé, et l'image de la pièce dedans (pour ne jamais en découvrir les bords) */
    scene: HTMLElement | null
    image: HTMLElement | null
    /** la fenêtre à barreaux, son clair de lune, et les calques de sortie (noir, ombre des bords) */
    window: HTMLElement | null
    glow: HTMLElement | null
    black: HTMLElement | null
    vignette: HTMLElement | null
    /** la toile du jeu `slug` */
    canvas(slug: string): HTMLElement | null
  }
  /** la fiche d'un jeu (dans la fumée) */
  game: { page: HTMLElement | null }
  /** le ciel de nuit (Mon compte, authentification) */
  sky: { image: HTMLImageElement | null }
}
export type SceneName = keyof Scenes

export interface LeaveContext {
  from: RouteLocationNormalized
  to: RouteLocationNormalized
  /** retour en arrière (bouton Retour de la page, ou retour du navigateur) */
  back: boolean
}

export interface ArriveContext {
  /** page quittée */
  from: RouteLocationNormalized
}

/**
 * Fin du départ :
 *  - rien (undefined) : la page d'arrivée fera l'arrivée ;
 *  - 'skip' : rien n'a été joué, la navigation se fait sans transition ;
 *  - 'cancel' : navigation annulée (la page a pris le relais, ex. l'entrée par la porte du cachot).
 */
export type LeaveResult = void | 'skip' | 'cancel'

/**
 * Une transition d'une scène à une autre : le départ se joue dans la page quittée, l'arrivée dans la
 * page d'arrivée, une fois montée. Entre les deux, un calque (rideau, sombre, ciel) couvre le
 * changement de page ; l'arrivée le retire.
 */
export interface Transition<F extends SceneName = SceneName, T extends SceneName = SceneName> {
  from: F
  to: T
  leave(scene: Scenes[F], ctx: LeaveContext): Promise<LeaveResult>
  arrive(scene: Scenes[T], ctx: ArriveContext): Promise<void>
  /** l'arrivée place elle-même la page (pas de retour en haut du routeur) */
  keepsScroll?: boolean
}

/** Déclare une transition (vérifie les ancrages des deux scènes). */
export const defineTransition = <F extends SceneName, T extends SceneName>(t: Transition<F, T>) => t
