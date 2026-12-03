import { apiHandler } from '@/api/utils'
import type { TitleText } from './types'

/** Administration (réservée aux admins ; l'API refuse tout aux autres). */
export default {
  // ---- titres ----
  /** effets visuels disponibles pour un titre */
  getTitleEffects() {
    return apiHandler('get', '/api/admin/title-effects')
  },
  getTitles() {
    return apiHandler('get', '/api/admin/titles')
  },
  getTitle(id: number) {
    return apiHandler('get', `/api/admin/titles/${id}`)
  },
  /** titre créé ici : attribué à la main */
  createTitle(data: TitleText) {
    return apiHandler('post', '/api/admin/titles', data)
  },
  /** titre créé ici seulement (ceux du code se modifient dans le code) */
  updateTitle(id: number, data: TitleText) {
    return apiHandler('patch', `/api/admin/titles/${id}`, data)
  },
  deleteTitle(id: number) {
    return apiHandler('delete', `/api/admin/titles/${id}`)
  },

  // ---- détenteurs d'un titre (renvoient la liste à jour) ----
  getHolders(titleId: number) {
    return apiHandler('get', `/api/admin/titles/${titleId}/holders`)
  },
  grantTitle(titleId: number, userId: number) {
    return apiHandler('post', `/api/admin/titles/${titleId}/holders`, { user_id: userId })
  },
  revokeTitle(titleId: number, userId: number) {
    return apiHandler('delete', `/api/admin/titles/${titleId}/holders/${userId}`)
  },

  // ---- succès (consultation : ils se définissent dans le code) ----
  getAchievements() {
    return apiHandler('get', '/api/admin/achievements')
  },

  // ---- joueurs inscrits ----
  /** prénom, nom ou email (2 caractères minimum) ; vide = les derniers inscrits */
  searchPlayers(q = '') {
    return apiHandler('get', `/api/admin/players${q ? `?q=${encodeURIComponent(q)}` : ''}`)
  },
  getPlayer(id: number) {
    return apiHandler('get', `/api/admin/players/${id}`)
  },
  setAdmin(id: number, isAdmin: boolean) {
    return apiHandler('patch', `/api/admin/players/${id}`, { is_admin: isAdmin })
  },
}
