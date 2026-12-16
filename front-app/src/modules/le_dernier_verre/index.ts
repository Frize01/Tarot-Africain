import type { GameModule } from '@/core/games/types'

const SLUG = 'le_dernier_verre'

/**
 * Module « Le Dernier Verre » — jeu de bluff + ivresse.
 *
 * La VRAIE partie multijoueur se joue sur `/jeux/<slug>/partie/:gameId` (vue 3D pilotée par le
 * serveur : moteur backend `GameEngine` + events Reverb + lobby commun, sur le modèle du Tarot).
 * La démo locale solo-vs-bots (moteur `./engine.ts`) reste accessible sur `/essai` (3D) et
 * `/essai-2d` (2D) pour tester l'interface sans backend.
 */
const leDernierVerre: GameModule = {
  slug: SLUG,
  name: 'Le Dernier Verre',
  playPath: (code) => `/jeux/${SLUG}/partie/${code}`,
  routes: [
    {
      // Partie en cours (multijoueur, pilotée serveur) — plein écran, pas de navbar (comme le Tarot)
      path: `/jeux/${SLUG}/partie/:gameId`,
      name: 'LeDernierVerrePartie',
      component: () => import('./views/LeDernierVerreOnline.vue'),
      props: true,
    },

    // Démo locale (solo vs bots, sans backend) : table 3D et sa variante 2D
    {
      path: `/jeux/${SLUG}/essai`,
      name: 'LeDernierVerreEssai',
      component: () => import('./views/LeDernierVerreGame.vue'),
    },
    {
      path: `/jeux/${SLUG}/essai-2d`,
      name: 'LeDernierVerreEssai2D',
      component: () => import('./views/LeDernierVerre2D.vue'),
    },

    // Anciennes adresses (liens déjà ouverts) → nouvelles routes
    { path: `/jeux/${SLUG}/partie-2d`, redirect: `/jeux/${SLUG}/essai-2d` },
    { path: '/le_dernier_verre/partie/:gameId', redirect: (to) => `/jeux/${SLUG}/partie/${to.params.gameId}` },
  ],
}

export default leDernierVerre
