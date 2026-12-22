/**
 * Succès (blasons) et titres, au format renvoyé par l'API (App\Http\Resources\AchievementResource /
 * TitleResource) : le même partout (Mon compte, classement, écran de fin).
 */

/** Titre affiché sous un pseudo. Les champs « joueur » ne sont présents que dans mes titres. */
export interface Title {
  id: number
  code: string
  label: string
  /** effet visuel (clé de src/rewards/effects), null = aucun */
  effect?: string | null
  /** mes titres seulement : obtenu ? */
  earned?: boolean
  earnedAt?: string | null
  /** mes titres seulement : comment l'obtenir (rédigé par l'API) */
  hint?: string | null
}

export interface Achievement {
  code: string
  label: string
  description: string
  /** clé d'un emblème dessiné (emblems.ts : EMBLEMS, « secret »), ou un emoji */
  icon: string | null
  /** rang : liseré du blason (bronze, silver, gold, mythic) ; null = or */
  tier?: string | null
  hidden: boolean
  /** null = commun à tous les jeux */
  game?: { slug: string; name: string } | null
  earnedAt?: string | null
  /** objectif chiffré pas encore atteint */
  progress?: { current: number; goal: number } | null
  /** écran de fin : titres et éléments de personnalisation que ce succès donne */
  titles?: Title[]
  cosmetics?: { code: string; category: string; label: string }[]
}

/** Mes succès et titres (GET /api/me/achievements) */
export interface MyRewards {
  achievements: Achievement[]
  titles: Title[]
  activeTitleId: number | null
}

/** Succès obtenus pendant une partie, avec ce qu'ils donnent (bilan de fin : unlocked) */
export interface UnlockedInGame {
  achievements: Achievement[]
}
