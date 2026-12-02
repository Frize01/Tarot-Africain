/** Jeu tel que renvoyé par l'API (/api/games, /api/games/{id}). */
export interface GameTag {
  id: number
  name: string
  color: string
}

export interface GameInfo {
  id: number
  name: string
  slug: string
  description: string
  url: string
  min_players: number
  max_players: number
  tags: GameTag[]
}
