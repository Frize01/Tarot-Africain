/**
 * Icônes de la navbar : nom de l'icône (src/assets/icons/<nom>.svg, affichée par VIcon) pour chaque tuile.
 * Une seule famille : viewBox 24, trait 2, bouts arrondis.
 */
export const navIcons = {
  home: 'home',
  account: 'user',
  badges: 'badges', // blason
  prefs: 'prefs',   // curseurs de réglage
  admin: 'admin',   // clé à molette
  logout: 'logout', // porte + flèche qui sort
  login: 'login',   // flèche qui entre + porte
} as const

export type NavIcon = keyof typeof navIcons

/** Couleur propre à chaque tuile (fond de la tuile sélectionnée, teinte au survol) */
export const navColors: Record<NavIcon, string> = {
  home: '#d9a441',    // or
  account: '#3f8fd8', // bleu
  badges: '#9a6ad6',  // violet
  admin: '#2fa38c',   // vert d'eau
  prefs: '#e07a3c',   // orange
  logout: '#d9485a',  // rouge
  login: '#f2a65a',   // or des boutons d'action (« Créer mon compte »)
}
