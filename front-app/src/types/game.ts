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
  /** 5 dernières parties */
  recent: {
    roomId: string
    /** bilan de fin de partie disponible (absent pour les parties plus anciennes que le bilan) */
    hasSummary: boolean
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

/** Une partie de mon historique (GET /api/me/games) */
export interface MyGame {
  roomId: string
  game: string
  slug: string
  finishedAt: string
  rank: number
  players: number
  won: boolean
  score: number | null
  hasSummary: boolean
  durationSec: number | null
  opponents: { name: string; rank: number; won: boolean }[]
}

export interface MyGamesPage {
  data: MyGame[]
  page: number
  lastPage: number
  total: number
  /** jeux auxquels j'ai déjà joué (filtre) */
  games: { slug: string; name: string }[]
}

/** Aperçu de mes résultats (GET /api/me/games/overview) */
export interface MyGamesOverview {
  played: number
  wins: number
  winRate: number
  places: { rank: number; count: number }[]
  /** 10 dernières parties, de la plus ancienne à la plus récente */
  form: { won: boolean; rank: number; players: number; game: string; finishedAt: string }[]
  currentStreak: number
  bestStreak: number
  /** chiffres clés propres au jeu filtré (vide pour « tous les jeux ») */
  highlights: { key: string; label: string; value: string; hint?: string | null }[]
}

/** Succès du joueur (GET /api/me/achievements) ; un succès secret non obtenu reste masqué */
export interface Achievement {
  code: string
  label: string
  description: string
  icon: string | null
  hidden: boolean
  /** null = commun à tous les jeux */
  game: { slug: string; name: string } | null
  earnedAt: string | null
  /** objectif chiffré pas encore atteint */
  progress: { current: number; goal: number } | null
}

export interface PlayerTitle {
  id: number
  label: string
  earned: boolean
  /** comment l'obtenir (rédigé par l'API) */
  hint: string | null
}

export interface MyAchievements {
  achievements: Achievement[]
  titles: PlayerTitle[]
  activeTitleId: number | null
}

/** Ligne du classement d'un jeu (GET /api/games/{slug}/leaderboard) */
export interface LeaderboardRow {
  rank: number
  name: string
  /** titre choisi par le joueur */
  title: string | null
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
