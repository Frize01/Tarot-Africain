import { apiHandler } from '@/api/utils'

/**
 * Actions propres au Tarot Africain (salons, état et initialisation : core/api/rooms.ts).
 */
export default {
  /** demande sa main : le 1er appel de la manche distribue à tout le monde */
  getTarotHand(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/deal`)
  },

  /** mode spectateur (joueur éliminé, si l'hôte l'autorise) : mains des autres joueurs, par id */
  getSpectatorHands(roomId: string | number) {
    return apiHandler('get', `/api/rooms/${roomId}/tarot-africain/spectator-hands`)
  },

  announceTricks(roomId: string, count: number) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/announce`, { count })
  },

  playTarotCard(roomId: string, cardId: number, excuseValue: number | null = null) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/play`, {
      card_id: cardId,
      excuse_value: excuseValue,
    })
  },

  /** (host) écran de fin de manche → lance la manche suivante ($round = manche terminée) */
  nextRound(roomId: string | number, round: number) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/next-round`, { round })
  },
}
