/**
 * Icônes de la navbar : nom de l'icône (src/assets/icons/<nom>.svg, affichée par VIcon) pour chaque tuile.
 * Une seule famille : viewBox 24, trait 2, bouts arrondis.
 */
export const navIcons = {
  home: 'home',
  games: 'playing-cards', // éventail de cartes
  account: 'user',
  character: 'character', // cintre (page Personnage)
  prefs: 'prefs',   // curseurs de réglage
  admin: 'admin',   // clé à molette
  logout: 'logout', // porte + flèche qui sort
  login: 'login',   // flèche qui entre + porte
} as const

export type NavIcon = keyof typeof navIcons

/** Couleur propre à chaque tuile (fond de la tuile sélectionnée, teinte au survol) */
export const navColors: Record<NavIcon, string> = {
  home: 'var(--color-gold-500)',    // or
  games: 'var(--color-jade-500)',   // vert
  account: 'var(--color-sapphire-500)', // bleu
  character: 'var(--color-amethyst-500)',  // violet
  admin: 'var(--color-turquoise-500)',   // vert d'eau
  prefs: 'var(--color-ember-500)',   // orange
  logout: 'var(--color-ruby-500)',  // rouge
  login: 'var(--color-ember-300)',   // or des boutons d'action (« Créer mon compte »)
}
