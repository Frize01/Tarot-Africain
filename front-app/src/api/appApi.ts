import { apiHandler } from "@/api/utils";

function readCookie(name: string): string {
  const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'))
  return m && m[1] ? decodeURIComponent(m[1]) : ''
}

export default {
  getGames() {
    return apiHandler('get', '/api/games');
  },

  /** stats du joueur connecté, tous jeux confondus (« Mon compte ») */
  getMyStats() {
    return apiHandler('get', '/api/me/stats');
  },

  /** historique paginé de mes parties (« Mon compte › Parties ») */
  getMyGames(params: { game?: string; result?: 'win' | 'loss'; period?: '7' | '30'; page?: number } = {}) {
    const q = new URLSearchParams(Object.entries(params).filter(([, v]) => v).map(([k, v]) => [k, String(v)]))
    return apiHandler('get', `/api/me/games${q.size ? `?${q}` : ''}`);
  },

  /** répartition des places, forme récente, séries et chiffres clés (d'un jeu ou de tous) */
  getMyGamesOverview(game?: string) {
    return apiHandler('get', `/api/me/games/overview${game ? `?game=${encodeURIComponent(game)}` : ''}`);
  },

  /** succès (avec progression) et titres du joueur connecté */
  getMyAchievements() {
    return apiHandler('get', '/api/me/achievements');
  },

  /** titre affiché à côté du pseudo (null = aucun) ; renvoie la liste à jour */
  setMyTitle(titleId: number | null) {
    return apiHandler('put', '/api/me/title', { title_id: titleId });
  },

  getCsrfCookie() {
    return apiHandler('get', '/sanctum/csrf-cookie');
  },

  login(email: string, password: string, remember: boolean) {
    return apiHandler('post', '/api/login', { email, password, remember });
  },

  register(firstname: string, lastname: string, email: string, password: string) {
    return apiHandler('post', '/api/register', {
      firstname,
      lastname,
      email,
      password
    });
  },
  logout() {
    return apiHandler('post', '/api/logout');
  },

  // Session "invité" : jouer sans compte (prénom seulement).
  guestLogin(firstname: string) {
    return apiHandler('post', '/api/guest', { firstname });
  },

  // --- Profil / sécurité ---
  updateProfile(data: { firstname: string; lastname: string; email: string }) {
    return apiHandler('put', '/api/profile', data);
  },
  updatePassword(data: { current_password: string; password: string; password_confirmation: string }) {
    return apiHandler('put', '/api/password', data);
  },

  // --- Présence générique (réutilisable par tous les jeux) ---
  getRoomPresence(roomId: string | number) {
    return apiHandler('get', `/api/rooms/${roomId}/presence`);
  },
  setRoomPresence(roomId: string | number, away: boolean) {
    return apiHandler('post', `/api/rooms/${roomId}/presence`, { away });
  },
  /**
   * Signale la présence à la FERMETURE de l'onglet/fenêtre (ou reload).
   * fetch keepalive = survit au unload et porte le header CSRF (sendBeacon ne peut pas).
   */
  presenceBeacon(roomId: string | number, away: boolean) {
    const root = (import.meta.env.VITE_API_ROOT as string) ?? '';
    try {
      fetch(`${root}/api/rooms/${roomId}/presence`, {
        method: 'POST',
        keepalive: true,
        credentials: 'include',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-XSRF-TOKEN': readCookie('XSRF-TOKEN'),
        },
        body: JSON.stringify({ away }),
      });
    } catch { /* unload : best effort */ }
  },
};
