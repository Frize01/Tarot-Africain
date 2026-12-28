import type { GameModule } from './types'
import tarotAfricain from '@/modules/tarot_africain'
import leDernierVerre from '@/modules/le_dernier_verre'
import leTonneau from '@/modules/le_tonneau'

/**
 * Jeux disponibles côté front. Ajouter un jeu : créer src/modules/<jeu>/index.ts
 * (cf. GameModule) et l'ajouter ici — ses routes sont alors déclarées automatiquement.
 * Le slug doit correspondre à celui de l'API (config/games.php).
 */
const MODULES: GameModule[] = [tarotAfricain, leDernierVerre, leTonneau]

const BY_SLUG = new Map(MODULES.map((m) => [m.slug, m]))

export function getGameModule(slug: string): GameModule | undefined {
  return BY_SLUG.get(slug)
}

export const gameRoutes = MODULES.flatMap((m) => m.routes)

/** Fiche d'un jeu (salons, création, code) */
export const gamePath = (slug: string) => `/jeux/${slug}`
/** Lobby d'une room */
export const lobbyPath = (slug: string, roomCode: string) => `/jeux/${slug}/salon/${roomCode}`
