import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { gameRoutes, getGameModule } from '@/core/games/registry'
import { adminRoutes } from '@/admin/routes'
import { arrivalKeepsScroll, installTransitions, TRANSITIONS } from '@/transitions'

/** Jeu inconnu dans l'URL (/jeux/<slug>/…) → accueil */
const requireKnownGame = (to: RouteLocationNormalized) =>
  getGameModule(String(to.params.slug)) ? true : { name: 'home' }

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  // même page, autre onglet (?onglet=… de la page Joueur) : on garde le défilement, sinon retour en haut
  scrollBehavior(to, from) {
    if (to.path === from.path) return false
    // arrivée qui place elle-même la page (retour de la galerie par la porte : sur le cachot)
    if (arrivalKeepsScroll()) return false
    return { top: 0 }
  },
  routes: [
    {
      path: '/',
      name: 'home',
      component: () => import('@/views/LandingView.vue'),
      meta: { navbar: true },
    },
    {
      path:'/auth',
      component: () => import('@/views/AuthView.vue'),
      meta: { navbar: true, backdrop: 'sky' }, // même ciel que Mon compte
    },
    // Administration : /admin/titres, /admin/succes, /admin/joueurs…
    adminRoutes,
    // ancienne page « Paramètres » : désormais une zone ouverte depuis la navbar
    {
      path: '/parametres',
      redirect: { path: '/', query: { parametres: null } }, // SidePanel ouvre la zone
    },
    {
      path:'/account',
      name: 'account',
      component: () => import('@/views/AccountView.vue'),
      meta: { navbar: true, backdrop: 'sky' },
    },
    // apparence du personnage et garde-robe (cosmétiques)
    {
      path: '/personnage',
      name: 'character',
      component: () => import('@/views/CharacterView.vue'),
      meta: { navbar: true, backdrop: 'sky' },
    },

    // ---- « Nos jeux » : la galerie (un tableau par jeu) ----
    {
      path: '/jeux',
      name: 'games',
      component: () => import('@/views/GalleryView.vue'),
      meta: { navbar: true },
    },

    // ---- Communs à tous les jeux : fiche du jeu (salons publics, création) et lobby ----
    {
      path: '/jeux/:slug',
      name: 'GameDetails',
      component: () => import('@/core/lobby/GameDetails.vue'),
      props: true,
      beforeEnter: requireKnownGame,
      // fond de fumée (commun avec le lobby). Depuis la galerie : on s'approche du tableau puis la
      // fiche sort de la fumée, et inversement (cf. transitions/) ; sinon le fondu entre pages
      meta: { navbar: true, backdrop: 'smoke' }
    },
    {
      path: '/jeux/:slug/salon/:code',
      name: 'Lobby',
      component: () => import('@/core/lobby/Lobby.vue'),
      props: true,
      beforeEnter: requireKnownGame,
      meta: { backdrop: 'smoke' },
    },

    // ---- Routes propres à chaque jeu (table de jeu…) : src/modules/<jeu>/index.ts ----
    ...gameRoutes,

    // ---- Dev uniquement : banc d'essai 3D (partie figée, sans serveur) et partie avec bots ----
    ...(import.meta.env.DEV ? [
      { path: '/dev/3d', component: () => import('@/dev/Preview3D.vue') },
      // vraie partie « moi + bots » (IA du serveur) : /dev/partie?bots=3
      { path: '/dev/partie', component: () => import('@/dev/DevBotGame.vue') },
      // écoute des bruitages de partie
      { path: '/dev/sons', component: () => import('@/dev/SoundBoard.vue') },
    ] : []),
  ],
})

/* Précharge le code des pages principales quand le navigateur est libre : en changeant de page,
   rien à télécharger (sinon le 1er passage sur chaque page attend son fichier). */
const prefetch = () => {
  for (const load of [
    () => import('@/views/LandingView.vue'),
    () => import('@/views/GalleryView.vue'),
    () => import('@/views/AccountView.vue'),
    () => import('@/views/AuthView.vue'),
    () => import('@/core/lobby/GameDetails.vue'),
    () => import('@/core/lobby/Lobby.vue'),
  ]) load().catch(() => {})
}
router.isReady().then(() => {
  if ('requestIdleCallback' in window) window.requestIdleCallback(prefetch, { timeout: 3000 })
  else setTimeout(prefetch, 1500)
})

// transitions entre pages (cf. transitions/routes.ts) : garde unique, verrou et file d'attente des navigations
installTransitions(router, TRANSITIONS)

export default router
