/**
 * Icônes de la navbar : une seule famille (viewBox 24, trait 2, bouts arrondis), dessinées en SVG.
 * Chaque icône = liste de tracés <path d="…">.
 */
export const navIcons = {
  home: ['M3 10.5 12 3l9 7.5', 'M5 9v11h5v-6h4v6h5V9'],
  account: ['M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z', 'M4 21a8 8 0 0 1 16 0'],
  // blason
  badges: ['M12 3 4.5 6v5.5c0 4.4 3.1 8 7.5 9.5 4.4-1.5 7.5-5.1 7.5-9.5V6L12 3Z', 'm9 12 2 2 4-4'],
  // curseurs de réglage
  prefs: ['M4 7h9', 'M17 7h3', 'M15 5v4', 'M4 17h3', 'M11 17h9', 'M9 15v4'],
  // clé à molette
  admin: ['M14.7 6.3a4 4 0 0 0-5.3 5.3L3.5 17.5a1.8 1.8 0 0 0 2.5 2.5l5.9-5.9a4 4 0 0 0 5.3-5.3l-2.6 2.6-2.3-.5-.5-2.3 2.9-2.3Z'],
  // porte + flèche qui sort
  logout: ['M9 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h3', 'm16 17 5-5-5-5', 'M21 12H9'],
  // flèche qui entre + porte
  login: ['M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3', 'm10 17 5-5-5-5', 'M15 12H3'],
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
