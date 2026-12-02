import type { RouteRecordRaw } from 'vue-router'

/**
 * Ce qu'un module de jeu (src/modules/<jeu>/index.ts) déclare au reste de l'app.
 * Le catalogue, la fiche du jeu et le lobby sont communs (src/core) ;
 * le module fournit la table de jeu et ses propres routes.
 */
export interface GameModule {
  /** identifiant du jeu, identique à games.slug côté API (ex. 'tarot_africain') */
  slug: string
  /** nom affiché (ex. bulle « Reprendre la partie ») */
  name: string
  /** adresse de la table de jeu pour une room (ex. à la fin du lobby) */
  playPath: (roomCode: string) => string
  /** routes propres au jeu (table, anciennes adresses…) */
  routes: RouteRecordRaw[]
}
