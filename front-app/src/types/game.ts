/** Jeu tel que renvoyé par l'API (/api/games, /api/games/{id}). */
export interface GameTag {
  id: number
  name: string
  color: string
}

/** Stats du joueur connecté (GET /api/me/stats) */
export interface MyStats {
  played: number
  wins: number
  /** pourcentage entier, 0 à 100 */
  winRate: number
  bestWinStreak: number
  byGame: { slug: string; name: string; played: number; wins: number }[]
  recent: {
    game: string
    slug: string
    finishedAt: string
    rank: number
    players: number
    won: boolean
    /** propre au jeu (Tarot : vies restantes) */
    score: number | null
  }[]
}

/** Ligne du classement d'un jeu (GET /api/games/{slug}/leaderboard) */
export interface LeaderboardRow {
  rank: number
  name: string
  games: number
  wins: number
  winRate: string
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
