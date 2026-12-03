import { apiHandler } from '@/api/utils'
import type { RewardText } from './types'

/** Administration (réservée aux admins ; l'API refuse tout aux autres). */
export default {
  // ---- titres ----
  getTitles() {
    return apiHandler('get', '/api/admin/titles')
  },
  getTitle(id: number) {
    return apiHandler('get', `/api/admin/titles/${id}`)
  },
  /** titre créé ici : attribué à la main */
  createTitle(data: RewardText) {
    return apiHandler('post', '/api/admin/titles', data)
  },
  /** modifie le texte (il n'est plus repris du code ensuite) */
  updateTitle(id: number, data: RewardText) {
    return apiHandler('patch', `/api/admin/titles/${id}`, data)
  },
  /** titre du code : revient au texte du code */
  resetTitle(id: number) {
    return apiHandler('post', `/api/admin/titles/${id}/reset`)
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

  // ---- succès ----
  getAchievements() {
    return apiHandler('get', '/api/admin/achievements')
  },
  updateAchievement(id: number, data: RewardText) {
    return apiHandler('patch', `/api/admin/achievements/${id}`, data)
  },
  resetAchievement(id: number) {
    return apiHandler('post', `/api/admin/achievements/${id}/reset`)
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
