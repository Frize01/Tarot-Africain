/** Formats renvoyés par l'API d'administration (App\Http\Resources\Admin\*). */

/** Nom et effet d'un titre (tous les titres se créent et se modifient ici) */
export interface TitleText {
  label: string
  /** effet visuel (clé de src/rewards/effects), null = aucun */
  effect: string | null
}

/** Texte d'un succès spécial (ceux du code se décrivent dans le code) */
export interface AchievementText {
  label: string
  description: string
  /** emblème du blason (clé de EMBLEMS, ou un emoji) */
  icon: string
  /** rang (liseré du blason) ; null = or */
  tier: string | null
  hidden: boolean
}

/** Effet visuel proposé (GET /api/admin/title-effects) */
export interface TitleEffectOption {
  key: string
  label: string
}

/** Succès cité ailleurs (qui donne un titre, un cosmétique) */
export interface AchievementRef {
  id: number
  label: string
  icon: string | null
  tier: string | null
  /** succès spécial (créé ici, attribué à la main) */
  custom: boolean
  hidden: boolean
}

export interface AdminTitle extends TitleText {
  id: number
  code: string
  /** succès qui le donnent (vide = personne ne peut l'obtenir) */
  achievements: AchievementRef[]
  /** joueurs qui l'ont */
  holders: number
  /** fiche joueur : date d'obtention (null = pas obtenu) */
  earnedAt?: string | null
}

/** Cosmétique donné par un succès */
export interface AdminAchievementCosmetic {
  id: number
  code: string
  category: string
  label: string
  hex: string | null
}

export interface AdminAchievement {
  id: number
  code: string
  label: string
  description: string
  hidden: boolean
  icon: string | null
  tier: string | null
  /** succès spécial : créé ici, sans condition, attribué à la main */
  custom: boolean
  goal: number | null
  /** null = commun à tous les jeux */
  game: { slug: string; name: string } | null
  /** ce qu'il donne */
  titles: { id: number; label: string }[]
  cosmetics: AdminAchievementCosmetic[]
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
  /** rareté (rangs des blasons : bronze, silver, gold, mythic), déclarée dans le code */
  rarity: string
  /** free = aucun succès ne le donne et pas en vente, tout le monde l'a ; achievement = donné par des
   *  succès (et peut-être aussi en vente) ; shop = seulement en vente */
  source: 'free' | 'achievement' | 'shop'
  achievements: AchievementRef[]
  /** joueurs qui l'ont par un succès */
  holders: number
  /** prix en boutique (null : pas en vente) */
  price: number | null
  /** nombre d'achats */
  purchases: number
}

/** Cosmétique à débloquer, sur la fiche d'un joueur */
export interface AdminPlayerCosmetic {
  id: number
  code: string
  category: string
  label: string
  hex: string | null
  /** succès du joueur qui le lui donnent (vide = pas encore) */
  via: string[]
}

export interface AdminUser {
  id: number
  firstname: string
  lastname: string | null
  email: string | null
  isAdmin: boolean
  createdAt: string | null
  /** liste de détenteurs : date d'obtention ; pour un titre, affiché sous son pseudo */
  earnedAt?: string
  active?: boolean
}

/** Pièces d'or d'un joueur : solde, gain au temps de jeu du jour, derniers mouvements */
export interface AdminPlayerGold {
  balance: number
  /** pièces gagnées au temps de jeu aujourd'hui (plafond : dailyCap) */
  today: number
  dailyCap: number
  transactions: {
    id: number
    amount: number
    /** solde juste après */
    balance: number
    /** playtime, daily_bonus, admin, purchase… */
    reason: string
    note: string | null
    /** ajustement : admin qui l'a fait */
    admin: string | null
    /** partie à l'origine du gain */
    game: string | null
    createdAt: string
  }[]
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
  gold: AdminPlayerGold
  recentGames: { game: string; finishedAt: string; rank: number; players: number; won: boolean }[]
}

export const fullName = (u: Pick<AdminUser, 'firstname' | 'lastname'>) => [u.firstname, u.lastname].filter(Boolean).join(' ')
