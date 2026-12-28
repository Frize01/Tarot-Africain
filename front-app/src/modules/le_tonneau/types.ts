/** Joueur tel qu'affiché par les tables 2D et 3D du Tonneau. */
export interface TonneauSeatPlayer {
  id: string
  name: string
  color: string
  lives: number
  out: boolean
  away: boolean
  isBot: boolean
  /** apparence 3D choisie dans le miroir */
  look?: unknown
}
