/**
 * Contrat d'une pièce 3D (« salle » où se joue la partie). Chaque pièce vit dans son dossier
 * building/<id>/ avec son décor, ses textures et ses réglages d'ambiance ; la table, les joueurs
 * et les cartes sont communs et posés par la scène du jeu.
 *
 * Repère commun à toutes les pièces : table au centre (origine), sol à FLOOR_Y, joueur local du
 * côté +Z. La scène fait tourner la pièce et ses lumières selon la place vue, la table restant fixe.
 */
import type { Fog, Group } from 'three'
import type { FeltColors, Quality } from '../textures'

type Vec3 = [number, number, number]

export interface RoomLights {
  /** lumière d'ambiance ciel/sol (fixe) */
  readonly hemisphere: { readonly sky: string; readonly ground: string; readonly intensity: number }
  /** lumière principale et lumière d'appoint (tournent avec la pièce) */
  readonly key: { readonly position: Vec3; readonly color: string; readonly intensity: number }
  readonly fill: { readonly position: Vec3; readonly color: string; readonly intensity: number }
}

export interface RoomDesign {
  /** identifiant stable (réglage de partie, nom du dossier) */
  readonly id: string
  /** nom affiché (choix de la pièce dans le salon d'attente) */
  readonly name: string
  /** brouillard de la scène ; sa couleur sert aussi de fond */
  readonly fog: () => Fog
  readonly lights: RoomLights
  /** couleur du tapis de la table (absente : feutre vert) */
  readonly felt?: FeltColors
  /** construit le décor (sans la table) : un groupe que la scène fait tourner */
  readonly build: (quality: Quality) => { group: Group }
}
