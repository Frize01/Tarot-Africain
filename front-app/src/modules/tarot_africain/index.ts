import type { GameModule } from '@/core/games/types'

const SLUG = 'tarot_africain'

/** Module Tarot Africain : sa table de jeu (2D / 3D). Fiche et lobby : communs (src/core/lobby). */
const tarotAfricain: GameModule = {
  slug: SLUG,
  name: 'Tarot Africain',
  playPath: (code) => `/jeux/${SLUG}/partie/${code}`,
  routes: [
    {
      // Partie en cours : vue 2D ou 3D selon la préférence du joueur (cf. useViewPreference)
      path: `/jeux/${SLUG}/partie/:gameId`,
      name: 'TarotAfricainPartie',
      component: () => import('./views/TarotGame.vue'),
      props: true,
    },

    // Anciennes adresses (liens partagés, QR codes, « Reprendre » déjà enregistrés)
    { path: '/tarot_africain/informations', redirect: `/jeux/${SLUG}` },
    { path: '/tarot_africain/lobby/:gameId', redirect: (to) => `/jeux/${SLUG}/salon/${to.params.gameId}` },
    { path: '/tarot_africain/partie/:gameId', redirect: (to) => `/jeux/${SLUG}/partie/${to.params.gameId}` },
    {
      path: '/tarot_africain/game3d/:gameId?',
      redirect: (to) => (to.params.gameId ? `/jeux/${SLUG}/partie/${to.params.gameId}` : '/'),
    },
  ],
}

export default tarotAfricain
