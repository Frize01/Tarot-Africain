/**
 * Pièces d'or : affichage du solde. Milliers séparés par une virgule (1,250 · 1,000,000),
 * entier sans décimale ; une valeur absente ou invalide s'affiche 0.
 */
const goldFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 })

export function formatGold(amount: number | null | undefined): string {
  return goldFormat.format(Number.isFinite(amount) ? Math.trunc(amount as number) : 0)
}

/** Pièces gagnées pendant une partie (bilan de fin de partie, GET /rooms/{id}/summary → gold). */
export interface GoldEarned {
  /** minutes réellement jouées */
  minutes: number
  /** pièces du temps de jeu (après plafond du jour) */
  coins: number
  /** bonus de la 1re partie du jour (0 si déjà eu) */
  bonus: number
  /** le plafond du jour a réduit le gain */
  capped: boolean
  /** mon solde après la partie */
  balance: number
}

/** Plafond quotidien des pièces au temps de jeu (cf. App\Gold\GoldWallet::DAILY_CAP) */
export const GOLD_DAILY_CAP = 120
