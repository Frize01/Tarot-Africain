import { apiHandler } from "@/api/utils";

export default {
  // créer salle
  createTarotRoom(gameId: number = 1) {
    return apiHandler('post', '/api/rooms', { game_id: gameId });
  },

  makeRoomPublic(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/open-room`);
  },

  destroyTarotRoom(roomId: string | number) {
    return apiHandler('delete', `/api/rooms/${roomId}`);
  },

  // join room avec uuid
  joinTarotRoom(roomCode: string) {
    return apiHandler('post', `/api/rooms/${roomCode}/join`);
  },

  // start
  startTarotGame(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/start`);
  },

  // get all tarot room available
  getAvailableRooms(gameId: number) {
    return apiHandler('get', `/api/rooms/${gameId}/available-rooms`);
  },

  // état complet de la partie (reprise / hydratation) — par CODE de room
  getState(roomCode: string) {
    return apiHandler('get', `/api/rooms/${roomCode}/state`);
  },

  // (host) initialise la partie (route commune à tous les jeux : le Tarot désigne le donneur)
  setDealer(roomId: string | number) {
    return apiHandler('post', `/api/rooms/${roomId}/game/init`);
  },

  // ask main
  getTarotHand(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/deal`);
  },

  // deal
  announceTricks(roomId: string, count: number) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/announce`, { count });
  },

  // joue une carte
  playTarotCard(roomId: string, cardId: number, excuseValue: number | null = null) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/play`, {
      card_id: cardId,
      excuse_value: excuseValue
    });
  },

  // (host) écran de fin de manche → lance la manche suivante ($round = manche terminée)
  nextRound(roomId: string | number, round: number) {
    return apiHandler('post', `/api/rooms/${roomId}/tarot-africain/next-round`, { round });
  }
};
