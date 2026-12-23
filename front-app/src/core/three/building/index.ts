/**
 * Les pièces 3D disponibles, une par dossier :
 *   building/salon/        salon de jeu nocturne (pièce d'origine)
 *   building/belvedere/    belvédère au sommet de la petite tour, à ciel ouvert, face à la grande tour
 *   building/<nouvelle>/   index.ts (exporte un RoomDesign) + textures.ts si besoin
 * Pour ajouter une pièce : créer son dossier, l'inscrire dans ROOMS. Outils communs : kit.ts.
 */
import { salon } from './salon'
import { belvedere } from './belvedere'
import type { RoomDesign } from './types'

export type { RoomDesign, RoomLights } from './types'

export const ROOMS = { salon, belvedere } satisfies Record<string, RoomDesign>
export type RoomId = keyof typeof ROOMS

export const DEFAULT_ROOM: RoomId = 'salon'

/** La pièce demandée, ou celle par défaut si l'identifiant est inconnu (ancienne partie…). */
export function getRoom(id?: string | null): RoomDesign {
  return id && id in ROOMS ? ROOMS[id as RoomId] : ROOMS[DEFAULT_ROOM]
}
