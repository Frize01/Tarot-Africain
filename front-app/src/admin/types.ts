/** Formats renvoyés par l'API d'administration (App\Http\Resources\Admin\*). */

/** Texte d'un titre créé dans l'administration (les autres se définissent dans le code) */
export interface TitleText {
  label: string
  description: string | null
  hidden: boolean
  /** effet visuel (clé de src/rewards/effects), null = aucun */
  effect: string | null
}

/** Effet visuel proposé (GET /api/admin/title-effects) */
export interface TitleEffectOption {
  key: string
  label: string
}

export interface AdminTitle extends TitleText {
  id: number
  code: string
  /** achievement = débloqué par un succès ; code = titre seul du code ; custom = créé dans l'administration */
  source: 'achievement' | 'code' | 'custom'
  achievement: { label: string; description: string } | null
  holders: number
  /** fiche joueur : date d'obtention (null = pas obtenu) */
  earnedAt?: string | null
}

export interface AdminAchievement {
  id: number
  code: string
  label: string
  description: string
  hidden: boolean
  icon: string | null
  goal: number | null
  /** null = commun à tous les jeux */
  game: { slug: string; name: string } | null
  title: { id: number; label: string } | null
  holders: number
  earnedAt?: string | null
}

/** Élément de personnalisation (GET /api/admin/cosmetics) */
export interface AdminCosmetic {
  id: number
  code: string
  /** skin, mood, hair, hat, beard, mustache, glasses, neck, build, color */
  category: string
  label: string
  /** couleurs seulement */
  hex: string | null
  /** free = tout le monde l'a ; achievement = débloqué par un succès ; manual = attribué à la main seulement */
  source: 'free' | 'achievement' | 'manual'
  achievement: { id: number; label: string; description: string } | null
  /** attribué à la main à N joueurs (en plus des détenteurs du succès) */
  holders: number
}

/** Cosmétique à débloquer, sur la fiche d'un joueur */
export interface AdminPlayerCosmetic {
  id: number
  code: string
  category: string
  label: string
  hex: string | null
  /** achievement = par son succès ; grant = attribué à la main ; null = pas encore */
  via: 'achievement' | 'grant' | null
  grantedAt: string | null
}

export interface AdminUser {
  id: number
  firstname: string
  lastname: string | null
  email: string | null
  isAdmin: boolean
  createdAt: string | null
  /** détenteurs d'un titre : date d'obtention, titre affiché sous son pseudo */
  earnedAt?: string
  active?: boolean
}

/** Fiche joueur (GET /api/admin/players/{id}) */
export interface AdminPlayer {
  player: AdminUser
  activeTitleId: number | null
  stats: {
    played: number
    wins: number
    winRate: number
    bestStreak: number
    byGame: { slug: string; name: string; played: number; wins: number }[]
  }
  achievements: AdminAchievement[]
  titles: AdminTitle[]
  cosmetics: AdminPlayerCosmetic[]
  recentGames: { game: string; finishedAt: string; rank: number; players: number; won: boolean }[]
}

export const fullName = (u: Pick<AdminUser, 'firstname' | 'lastname'>) => [u.firstname, u.lastname].filter(Boolean).join(' ')
