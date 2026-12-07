/**
 * Personnages jouables et teints de peau. Chaque personnage est décrit par sa tenue,
 * sa coiffure, son couvre-chef et ses accessoires ; l'assemblage 3D est fait par avatar.ts.
 */

export type SkinId = 'clair' | 'mat' | 'fonce'
export const SKINS: Record<SkinId, { label: string; base: string; lip: string }> = {
  clair: { label: 'Clair', base: '#f0c6a4', lip: '#b96b5c' },
  mat: { label: 'Mat', base: '#c98d5f', lip: '#8e4c3a' },
  fonce: { label: 'Foncé', base: '#7d4f33', lip: '#4e2a1c' },
}
export const SKIN_IDS = Object.keys(SKINS) as SkinId[]

export type Hair = 'court' | 'chignon' | 'afro' | 'macarons' | 'plaque' | 'chauve' | 'long'
export type Hat = 'feutre' | 'casquette' | 'beret' | 'kufi' | 'toque' | null
export type Neck = 'cravate' | 'noeud' | 'foulard' | 'collier' | null
export type Expression = 'neutral' | 'smile' | 'grumpy' | 'surprised' | 'ko'

export type CharacterDef = {
  id: string
  name: string
  /** veste / haut principal, chemise ou plastron, manches */
  outfit: { coat: string; shirt: string; sleeve?: string; buttons?: string }
  hair: Hair
  hairColor: string
  hat: Hat
  hatColor?: string
  hatBand?: string
  neck: Neck
  neckColor?: string
  beard?: 'courte' | 'pleine' | 'bouc'
  mustache?: boolean
  glasses?: 'rondes' | 'monocle'
  /** carrure (1 = normale) */
  build: number
  /** expression par défaut */
  mood: Expression
}

export const CHARACTERS: CharacterDef[] = [
  { id: 'baron', name: 'Le Baron', outfit: { coat: '#5a1d24', shirt: '#efe6d6', buttons: '#c9a24a' }, hair: 'court', hairColor: '#2a1c14', hat: 'feutre', hatColor: '#24211f', hatBand: '#6b1b1b', neck: 'cravate', neckColor: '#8c1d1d', mustache: true, build: 1.05, mood: 'neutral' },
  { id: 'mamie', name: 'Mamie Rose', outfit: { coat: '#8b78a8', shirt: '#f3ece0', buttons: '#efe6d6' }, hair: 'chignon', hairColor: '#cfcac4', hat: null, neck: 'collier', neckColor: '#f4efe6', glasses: 'rondes', build: .92, mood: 'smile' },
  { id: 'capitaine', name: 'Le Capitaine', outfit: { coat: '#1f2c45', shirt: '#e8e2d4', buttons: '#d8b24c' }, hair: 'court', hairColor: '#e6e2dc', hat: 'casquette', hatColor: '#1c2436', hatBand: '#d8b24c', neck: null, beard: 'pleine', build: 1.12, mood: 'neutral' },
  { id: 'artiste', name: "L'Artiste", outfit: { coat: '#1d1d22', shirt: '#1d1d22', sleeve: '#1d1d22' }, hair: 'court', hairColor: '#3b2418', hat: 'beret', hatColor: '#a3262a', neck: null, beard: 'bouc', build: .95, mood: 'grumpy' },
  { id: 'griot', name: 'Le Griot', outfit: { coat: '#d07a2a', shirt: '#1f6f6a', buttons: '#f0d27a' }, hair: 'court', hairColor: '#17110d', hat: 'kufi', hatColor: '#e9d6a6', hatBand: '#1f6f6a', neck: null, beard: 'courte', build: 1.08, mood: 'smile' },
  { id: 'etudiante', name: "L'Étudiante", outfit: { coat: '#e3b23c', shirt: '#f4efe4', sleeve: '#e3b23c' }, hair: 'macarons', hairColor: '#1d140f', hat: null, neck: null, build: .9, mood: 'smile' },
  { id: 'dandy', name: 'Le Dandy', outfit: { coat: '#1f5a46', shirt: '#f1ead9', buttons: '#c9a24a' }, hair: 'plaque', hairColor: '#7a4a24', hat: null, neck: 'noeud', neckColor: '#c9a24a', glasses: 'monocle', build: 1, mood: 'neutral' },
  { id: 'chef', name: 'Le Chef', outfit: { coat: '#f2eee6', shirt: '#f2eee6', buttons: '#2a2a2a' }, hair: 'chauve', hairColor: '#2d2019', hat: 'toque', hatColor: '#fbfaf6', neck: 'foulard', neckColor: '#b3282d', mustache: true, build: 1.15, mood: 'smile' },
]
export const CHARACTER_IDS = CHARACTERS.map((c) => c.id)

export function characterDef(id: string): CharacterDef {
  return CHARACTERS.find((c) => c.id === id) ?? CHARACTERS[0]!
}

/** Personnage et teint attribués par défaut à un siège (tant que le joueur n'a rien choisi). */
export function avatarForSeat(seat: number): { character: string; skin: SkinId } {
  const n = CHARACTERS.length
  return { character: CHARACTERS[((seat % n) + n) % n]!.id, skin: SKIN_IDS[((seat % 3) + 3) % 3]! }
}
