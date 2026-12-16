import type { GameModule } from '@/core/games/types'

const SLUG = 'le_dernier_verre'

/**
 * Module « Le Dernier Verre » — jeu de bluff + ivresse.
 *
 * Pour l'instant la partie se joue en LOCAL (solo vs bots, cf. ./engine.ts) : la table 3D
 * (défaut) et sa variante 2D. Le branchement multijoueur (moteur backend `GameEngine` +
 * events Reverb + lobby commun) viendra ensuite, sur le modèle du Tarot — la route de partie
 * est déjà nommée comme la vraie (`/jeux/<slug>/partie`).
 */
const leDernierVerre: GameModule = {
  slug: SLUG,
  name: 'Le Dernier Verre',
  playPath: () => `/jeux/${SLUG}/partie`,
  routes: [
    {
      // Table 3D (défaut) : /jeux/le_dernier_verre/partie — plein écran, pas de navbar (comme le Tarot)
      path: `/jeux/${SLUG}/partie`,
      name: 'LeDernierVerrePartie',
      component: () => import('./views/LeDernierVerreGame.vue'),
    },
    {
      // Variante 2D : /jeux/le_dernier_verre/partie-2d
      path: `/jeux/${SLUG}/partie-2d`,
      name: 'LeDernierVerrePartie2D',
      component: () => import('./views/LeDernierVerre2D.vue'),
    },

    // Anciennes adresses d'essai (liens déjà ouverts) → nouvelles routes
    { path: `/jeux/${SLUG}/essai`, redirect: `/jeux/${SLUG}/partie` },
    { path: `/jeux/${SLUG}/essai-2d`, redirect: `/jeux/${SLUG}/partie-2d` },
  ],
}

export default leDernierVerre
