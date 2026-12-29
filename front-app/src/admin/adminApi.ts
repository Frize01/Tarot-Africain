import { apiHandler } from '@/api/utils'
import type { AchievementText, TitleText } from './types'

/** Administration (réservée aux admins ; l'API refuse tout aux autres). */
export default {
  // ---- succès : ce qu'ils donnent ; succès spéciaux (créés ici, attribués à la main) ----
  getAchievements() {
    return apiHandler('get', '/api/admin/achievements')
  },
  getAchievement(id: number) {
    return apiHandler('get', `/api/admin/achievements/${id}`)
  },
  createAchievement(data: AchievementText) {
    return apiHandler('post', '/api/admin/achievements', data)
  },
  /** succès spécial seulement (ceux du code se décrivent dans le code) */
  updateAchievement(id: number, data: AchievementText) {
    return apiHandler('patch', `/api/admin/achievements/${id}`, data)
  },
  deleteAchievement(id: number) {
    return apiHandler('delete', `/api/admin/achievements/${id}`)
  },
  /** remplace ce que donne le succès (effet immédiat pour ses détenteurs) */
  setAchievementRewards(id: number, titleIds: number[], cosmeticIds: number[]) {
    return apiHandler('put', `/api/admin/achievements/${id}/rewards`, { title_ids: titleIds, cosmetic_ids: cosmeticIds })
  },

  // ---- détenteurs d'un succès (renvoient la liste à jour) ----
  getAchievementHolders(id: number) {
    return apiHandler('get', `/api/admin/achievements/${id}/holders`)
  },
  grantAchievement(id: number, userId: number) {
    return apiHandler('post', `/api/admin/achievements/${id}/holders`, { user_id: userId })
  },
  revokeAchievement(id: number, userId: number) {
    return apiHandler('delete', `/api/admin/achievements/${id}/holders/${userId}`)
  },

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
  createTitle(data: TitleText) {
    return apiHandler('post', '/api/admin/titles', data)
  },
  updateTitle(id: number, data: TitleText) {
    return apiHandler('patch', `/api/admin/titles/${id}`, data)
  },
  deleteTitle(id: number) {
    return apiHandler('delete', `/api/admin/titles/${id}`)
  },
  /** joueurs qui l'ont (par un de leurs succès) */
  getTitleHolders(id: number) {
    return apiHandler('get', `/api/admin/titles/${id}/holders`)
  },

  // ---- cosmétiques (définis dans le code ; donnés par des succès, vendus à la boutique) ----
  getCosmetics() {
    return apiHandler('get', '/api/admin/cosmetics')
  },
  getCosmetic(id: number) {
    return apiHandler('get', `/api/admin/cosmetics/${id}`)
  },
  getCosmeticHolders(id: number) {
    return apiHandler('get', `/api/admin/cosmetics/${id}/holders`)
  },
  /** prix en boutique (null : retiré de la vente) */
  setCosmeticPrice(id: number, price: number | null) {
    return apiHandler('put', `/api/admin/cosmetics/${id}/price`, { price })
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
  /** pièces d'or : crédit (montant positif) ou retrait (négatif), motif obligatoire ; renvoie le bloc gold */
  adjustGold(id: number, amount: number, note: string) {
    return apiHandler('post', `/api/admin/players/${id}/gold`, { amount, note })
  },
  /** mot de passe remis à « password » */
  resetPassword(id: number) {
    return apiHandler('post', `/api/admin/players/${id}/reset-password`)
  },
}
