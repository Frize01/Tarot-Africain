import { apiHandler } from '@/api/utils'

/**
 * Catalogue, salons et parties : communs à tous les jeux.
 * Un jeu est désigné par son slug (ex. 'tarot_africain'), une room par son id (uuid) ou son code.
 * Les actions propres à un jeu sont dans son module (ex. modules/tarot_africain/api.ts).
 */
export default {
  // ---- catalogue ----
  getGame(slug: string) {
    return apiHandler('get', `/api/games/${slug}`)
  },

  /** salons publics en attente de joueurs */
  getAvailableRooms(slug: string) {
    return apiHandler('get', `/api/games/${slug}/rooms`)
  },

  /** classement du jeu (joueurs avec le plus de victoires) */
  getLeaderboard(slug: string) {
    return apiHandler('get', `/api/games/${slug}/leaderboard`)
  },

  // ---- salon (lobby) ----
  createRoom(slug: string) {
    return apiHandler('post', '/api/rooms', { game: slug })
  },

  joinRoom(roomCode: string) {
    return apiHandler('post', `/api/rooms/${roomCode}/join`)
  },

  makeRoomPublic(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/open-room`)
  },

  /** (host) ferme le salon : les joueurs sont éjectés */
  destroyRoom(roomId: string | number) {
    return apiHandler('delete', `/api/rooms/${roomId}`)
  },

  /** (hôte, lobby) change les réglages de la partie (ex. { lives: 5 }) ; renvoie { settings } */
  updateSettings(roomId: string, settings: Record<string, number | string>) {
    return apiHandler('put', `/api/rooms/${roomId}/settings`, settings)
  },

  /** (host, lobby) assied une IA à une place libre ; renvoie la liste des IA du salon */
  addBot(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/bots`)
  },

  /** (host, lobby) retire une IA du salon */
  removeBot(roomId: string, botId: number) {
    return apiHandler('delete', `/api/rooms/${roomId}/bots/${botId}`)
  },

  /** (host, lobby) expulse un joueur humain */
  kickPlayer(roomId: string, userId: number) {
    return apiHandler('delete', `/api/rooms/${roomId}/players/${userId}`)
  },

  /** (host) lance la partie : tout le monde part vers la table */
  startGame(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/start`)
  },

  // ---- revanche (« Rejouer ») ----
  /** où en est la revanche d'une partie terminée : { rematch: { code, joined, total } | null } */
  getRematch(roomId: string) {
    return apiHandler('get', `/api/rooms/${roomId}/rematch`)
  },

  /** crée la revanche (premier clic) ou la rejoint : { code, rematch } */
  rematch(roomId: string) {
    return apiHandler('post', `/api/rooms/${roomId}/rematch`)
  },

  // ---- partie en cours ----
  /**
   * Réconciliation : où ce joueur doit-il être pour cette room ?
   * Renvoie { location: 'gone'|'not_member'|'lobby'|'game'|'finished', status, code }.
   * Léger et sûr (répond même si la room a disparu) : c'est la source de vérité du routage lobby↔table.
   */
  getLocation(roomCode: string) {
    return apiHandler('get', `/api/rooms/${roomCode}/location`)
  },

  /** état complet de la partie vu par ce joueur (reprise / hydratation) — par CODE de room */
  getState(roomCode: string) {
    return apiHandler('get', `/api/rooms/${roomCode}/state`)
  },

  /** (host) arrivé sur la table : le moteur du jeu initialise la partie */
  initGame(roomId: string | number) {
    return apiHandler('post', `/api/rooms/${roomId}/game/init`)
  },

  /** abandon définitif (≠ quitter l'écran) : éliminé, plus de retour possible */
  abandon(roomId: string | number) {
    return apiHandler('post', `/api/rooms/${roomId}/abandon`)
  },

  /** propose un vote : 'stop' (arrêter la partie) ou 'ai' (passer l'absent `target` en IA) */
  startVote(roomId: string | number, type: 'stop' | 'ai', target?: string) {
    return apiHandler('post', `/api/rooms/${roomId}/votes`, { type, target })
  },

  castVote(roomId: string | number, yes: boolean) {
    return apiHandler('post', `/api/rooms/${roomId}/votes/current`, { yes })
  },

  /** (hôte) met la partie en pause : tout est gelé, la partie reste reprenable 7 jours */
  pause(roomId: string | number) {
    return apiHandler('post', `/api/rooms/${roomId}/pause`)
  },

  /** (hôte) reprend la partie : le joueur dont c'est le tour retrouve son temps restant */
  resume(roomId: string | number) {
    return apiHandler('post', `/api/rooms/${roomId}/resume`)
  },

  /** parties en cours du joueur pour un jeu (en pause ou non) : [{ id, code, pausedAt, isHost, players }] */
  getRunningGames(slug: string) {
    return apiHandler('get', `/api/me/games/${slug}/running`)
  },

  /** bilan de fin de partie (courbes, stats, distinctions) ; son contenu est propre à chaque jeu */
  getSummary(roomId: string | number) {
    return apiHandler('get', `/api/rooms/${roomId}/summary`)
  },
}
