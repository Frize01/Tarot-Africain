import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { gameRoutes, getGameModule } from '@/core/games/registry'
import { adminRoutes } from '@/admin/routes'

/** Jeu inconnu dans l'URL (/jeux/<slug>/…) → accueil */
const requireKnownGame = (to: RouteLocationNormalized) =>
  getGameModule(String(to.params.slug)) ? true : { name: 'home' }

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  scrollBehavior() {
    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'home',
      component: () => import('@/views/LandingView.vue'),
    },
    {
      path:'/auth',
      component: () => import('@/views/AuthView.vue'),
    },
    // Administration : /admin/titres, /admin/succes, /admin/joueurs…
    adminRoutes,
    {
      path: '/parametres',
      name: 'settings',
      component: () => import('@/views/SettingsView.vue'),
    },
    {
      path:'/account',
      name: 'account',
      component: () => import('@/views/AccountView.vue'),
    },

    // ---- Communs à tous les jeux : fiche du jeu (salons publics, création) et lobby ----
    {
      path: '/jeux/:slug',
      name: 'GameDetails',
      component: () => import('@/core/lobby/GameDetails.vue'),
      props: true,
      beforeEnter: requireKnownGame,
      // transition spéciale : seulement en entrant dans un jeu (pas en revenant de son salon, cf. useRouteTransition)
      meta: { transition: true, transitionType: 'split', transitionColor: '#130303' }
    },
    {
      path: '/jeux/:slug/salon/:code',
      name: 'Lobby',
      component: () => import('@/core/lobby/Lobby.vue'),
      props: true,
      beforeEnter: requireKnownGame,
    },

    // ---- Routes propres à chaque jeu (table de jeu…) : src/modules/<jeu>/index.ts ----
    ...gameRoutes,
  ],
})

export default router
