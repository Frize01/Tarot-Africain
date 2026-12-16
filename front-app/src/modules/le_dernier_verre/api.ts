import { apiHandler } from '@/api/utils'

/**
 * Actions propres au « Dernier Verre » (salons, état et initialisation : core/api/rooms.ts).
 */
export default {
  /** demande sa main : le 1er appel de la manche distribue à tout le monde */
  getHand(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/le-dernier-verre/deal`)
  },

  /** pose 1 à 3 cartes face cachée (ids de cartes) */
  play(roomId: string, cardIds: number[]) {
    return apiHandler('post', `/api/rooms/${roomId}/le-dernier-verre/play`, { card_ids: cardIds })
  },

  /** dénonce la pose précédente (« Menteur ! ») */
  challenge(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/le-dernier-verre/challenge`)
  },
}
