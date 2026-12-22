/**
 * Icône dessinée de chaque haut-fait de fin de partie (assets/icons/award-*.svg), d'après sa clé
 * (App\Games\TarotAfricain\TarotSummary). Vaut aussi pour les bilans déjà enregistrés : le serveur y a mis
 * un emoji, gardé en secours pour une clé inconnue (awardIcon renvoie alors null).
 */
const AWARD_ICONS: Record<string, string> = {
  precise: 'award-target',
  streak: 'award-streak',
  tricks: 'award-tricks',
  zero: 'award-zero',
  fall: 'award-fall',
}

export function awardIcon(key: string): string | null {
  return AWARD_ICONS[key] ?? null
}
