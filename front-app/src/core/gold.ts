/**
 * Pièces d'or : affichage du solde. Milliers séparés par une virgule (1,250 · 1,000,000),
 * entier sans décimale ; une valeur absente ou invalide s'affiche 0.
 */
const goldFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 })

export function formatGold(amount: number | null | undefined): string {
  return goldFormat.format(Number.isFinite(amount) ? Math.trunc(amount as number) : 0)
}
