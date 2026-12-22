import { createRouter, createWebHistory, type RouteLocationNormalized } from 'vue-router'
import { gameRoutes, getGameModule } from '@/core/games/registry'
import { adminRoutes } from '@/admin/routes'
import { holdsScroll, navigationLocked, queueNavigation, settleNavigation } from '@/composables/pagePassage'

/** Jeu inconnu dans l'URL (/jeux/<slug>/…) → accueil */
const requireKnownGame = (to: RouteLocationNormalized) =>
  getGameModule(String(to.params.slug)) ? true : { name: 'home' }

const router = createRouter({
  history: createWebHistory(import.meta.env.BASE_URL),
  // même page, autre onglet (?onglet=… de « Mon compte ») : on garde le défilement, sinon retour en haut
  scrollBehavior(to, from) {
    if (to.path === from.path) return false
    // retour de la galerie par la porte : l'accueil se place lui-même sur le cachot
    if (holdsScroll()) return false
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
      // fiche sort de la fumée, et inversement (cf. pagePassage) ; sinon le fondu entre pages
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

// Transition entre pages en cours (cf. pagePassage) : un lien vers une autre page attend la fin de
// la transition (sinon elle serait annulée en plein noir) ; seul le dernier clic est gardé
type Target = Parameters<typeof router.push>[0]
const push = router.push
const replace = router.replace
router.push = (to: Target) => {
  if (!navigationLocked(router.resolve(to).fullPath)) return push(to)
  queueNavigation({ to, replace: false })
  return Promise.resolve()
}
router.replace = (to: Target) => {
  if (!navigationLocked(router.resolve(to).fullPath)) return replace(to)
  queueNavigation({ to, replace: true })
  return Promise.resolve()
}
router.afterEach(async (to, _from, failure) => {
  if (failure) return // navigation refusée (ex. l'accueil qui entre plutôt par la porte du cachot)
  const next = (await settleNavigation(to.fullPath)) as { to: Target, replace: boolean } | null
  if (next) (next.replace ? router.replace : router.push)(next.to)
})

export default router
