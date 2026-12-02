import { apiHandler } from '@/api/utils'

/** Administration (réservée aux admins ; l'API refuse tout aux autres). */
export default {
  // ---- titres ----
  getTitles() {
    return apiHandler('get', '/api/admin/titles')
  },
  /** titre créé ici : attribué à la main */
  createTitle(data: { label: string; description: string | null; hidden: boolean }) {
    return apiHandler('post', '/api/admin/titles', data)
  },
  /** modifie le texte (il n'est plus repris du code ensuite) */
  updateTitle(id: number, data: { label: string; description: string | null; hidden: boolean }) {
    return apiHandler('patch', `/api/admin/titles/${id}`, data)
  },
  /** titre du code : revient au texte du code */
  resetTitle(id: number) {
    return apiHandler('post', `/api/admin/titles/${id}/reset`)
  },
  deleteTitle(id: number) {
    return apiHandler('delete', `/api/admin/titles/${id}`)
  },

  // ---- détenteurs d'un titre ----
  getHolders(titleId: number) {
    return apiHandler('get', `/api/admin/titles/${titleId}/holders`)
  },
  grantTitle(titleId: number, userId: number) {
    return apiHandler('post', `/api/admin/titles/${titleId}/holders`, { user_id: userId })
  },
  revokeTitle(titleId: number, userId: number) {
    return apiHandler('delete', `/api/admin/titles/${titleId}/holders/${userId}`)
  },

  /** joueurs inscrits (prénom, nom ou email ; 2 caractères minimum) */
  searchUsers(q: string) {
    return apiHandler('get', `/api/admin/users?q=${encodeURIComponent(q)}`)
  },
}
