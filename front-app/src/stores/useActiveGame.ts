import { defineStore } from 'pinia'
import authApi from '@/api/authApi'

/**
 * Session de jeu en cours — GÉNÉRIQUE, réutilisable par n'importe quel jeu.
 *
 * Un module de jeu appelle `set()` quand le joueur entre dans une partie jouable,
 * et `clear()` quand elle se termine (ou qu'il quitte définitivement).
 * Le menu principal lit `current` pour proposer « Reprendre la partie ».
 * Persisté en localStorage → survit au refresh et à la navigation.
 */
export interface ActiveGameSession {
  gameSlug: string   // identifiant du jeu (ex: 'tarot_africain')
  gameName: string   // libellé affiché (ex: 'Tarot Africain')
  roomCode: string   // code de la room (pour réafficher / rejoindre)
  resumePath: string // route pour revenir dans la partie (ex: '/jeux/tarot_africain/partie/ABC123')
  startedAt: number
  /** partie mise en pause par l'hôte (relu auprès du serveur, cf. verify) */
  paused?: boolean
}

const KEY = 'ta:activeGame'

function load(): ActiveGameSession | null {
  try {
    const raw = localStorage.getItem(KEY)
    return raw ? (JSON.parse(raw) as ActiveGameSession) : null
  } catch {
    return null
  }
}

export const useActiveGame = defineStore('activeGame', {
  state: () => ({
    current: load() as ActiveGameSession | null,
  }),

  getters: {
    hasActive: (s) => s.current !== null,
  },

  actions: {
    set(session: Omit<ActiveGameSession, 'startedAt'> & { startedAt?: number }) {
      this.current = { startedAt: Date.now(), ...session }
      try { localStorage.setItem(KEY, JSON.stringify(this.current)) } catch { /* ignore */ }
    },
    clear() {
      this.current = null
      try { localStorage.removeItem(KEY) } catch { /* ignore */ }
    },
    /**
     * Vérifie auprès du serveur que la partie mémorisée est encore reprenable.
     * La session n'est effacée côté client que si le joueur voit lui-même la fin ; s'il a quitté
     * l'écran avant (partie finie, supprimée faute de joueurs, ou autre compte connecté), elle
     * restait affichée indéfiniment. On n'efface que sur une réponse claire du serveur :
     * une coupure réseau ne fait pas disparaître une vraie partie en cours.
     */
    async verify(): Promise<void> {
      const session = this.current
      if (!session) return
      try {
        const { data } = await authApi.get(`/api/rooms/${session.roomCode}/state`)
        if (this.current?.roomCode !== session.roomCode) return // remplacée entre-temps
        const myId = String(data?.myId)
        const me = (data?.room?.players ?? []).find((p: any) => String(p.id) === myId)
        if (data?.room?.status === 'finished' || data?.gameOver || !me || me.abandoned) {
          this.clear()
          return
        }
        const paused = !!data?.state?.pausedAt
        if (this.current && this.current.paused !== paused) this.set({ ...this.current, paused })
      } catch (error: any) {
        const status = error?.response?.status
        if ((status === 403 || status === 404) && this.current?.roomCode === session.roomCode) this.clear()
      }
    },
  },
})
