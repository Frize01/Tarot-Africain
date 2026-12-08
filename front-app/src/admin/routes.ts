import type { RouteRecordRaw } from 'vue-router'
import { verifySession } from '@/api/session'
import { currentUser } from '@/composables/useAuth'

const id = (p: unknown) => ({ id: Number(p) })

/** Routes de l'administration (/admin/…) ; la session est revérifiée (rôle à jour), l'API refuse de toute façon les non-admins. */
export const adminRoutes: RouteRecordRaw = {
  path: '/admin',
  component: () => import('./AdminLayout.vue'),
  meta: { navbar: true },
  beforeEnter: async () => ((await verifySession(true)) && currentUser()?.is_admin ? true : { name: 'home' }),
  children: [
    { path: '', name: 'admin', redirect: { name: 'admin-achievements' } },
    { path: 'titres', name: 'admin-titles', component: () => import('./pages/TitlesPage.vue') },
    { path: 'titres/:id', name: 'admin-title', component: () => import('./pages/TitlePage.vue'), props: (r) => id(r.params.id) },
    { path: 'succes', name: 'admin-achievements', component: () => import('./pages/AchievementsPage.vue') },
    { path: 'succes/:id', name: 'admin-achievement', component: () => import('./pages/AchievementPage.vue'), props: (r) => id(r.params.id) },
    { path: 'cosmetiques', name: 'admin-cosmetics', component: () => import('./pages/CosmeticsPage.vue') },
    { path: 'cosmetiques/:id', name: 'admin-cosmetic', component: () => import('./pages/CosmeticPage.vue'), props: (r) => id(r.params.id) },
    { path: 'joueurs', name: 'admin-players', component: () => import('./pages/PlayersPage.vue') },
    { path: 'joueurs/:id', name: 'admin-player', component: () => import('./pages/PlayerPage.vue'), props: (r) => id(r.params.id) },
  ],
}
