import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { gameRoutes, getGameModule } from '@/core/games/registry'
import { verifySession } from '@/api/session'
import { currentUser } from '@/composables/useAuth'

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
      meta: { transition: true, transitionType: 'split', transitionColor: '#130303' }
    },
    {
      path:'/auth',
      component: () => import('@/views/AuthView.vue'),
      meta: { transition: true, transitionType: 'points', transitionColor: '#000000' }
    },
    {
      // Administration : la session est revérifiée (rôle à jour) ; l'API refuse de toute façon les non-admins
      path: '/admin',
      name: 'admin',
      component: () => import('@/views/AdminView.vue'),
      beforeEnter: async () => ((await verifySession(true)) && currentUser()?.is_admin ? true : { name: 'home' }),
    },
    {
      path:'/account',
      name: 'account',
      component: () => import('@/views/AccountView.vue'),
      // meta: { transition: true, transitionType: 'split', transitionColor: '#14863a' }
    },

    // ---- Communs à tous les jeux : fiche du jeu (salons publics, création) et lobby ----
    {
      path: '/jeux/:slug',
      name: 'GameDetails',
      component: () => import('@/core/lobby/GameDetails.vue'),
      props: true,
      beforeEnter: requireKnownGame,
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
