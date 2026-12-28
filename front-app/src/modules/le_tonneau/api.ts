import { apiHandler } from '@/api/utils'

/** Actions propres au « Tonneau » (salons, état et initialisation : core/api/rooms.ts). */
export default {
  /** choix secret de la manche : 0 ou +1 */
  choose(roomId: string, value: 0 | 1) {
    return apiHandler('post', `/api/rooms/${roomId}/le-tonneau/choose`, { value })
  },
}
