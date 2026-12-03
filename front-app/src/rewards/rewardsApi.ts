import { apiHandler } from '@/api/utils'

/** Appels de l'API pour les succès et titres du joueur connecté. */
export default {
  /** mes succès (avec progression) et mes titres */
  getMine() {
    return apiHandler('get', '/api/me/achievements')
  },

  /** titre affiché à côté de mon pseudo (null = aucun) ; renvoie la liste à jour */
  setActiveTitle(titleId: number | null) {
    return apiHandler('put', '/api/me/title', { title_id: titleId })
  },
}
