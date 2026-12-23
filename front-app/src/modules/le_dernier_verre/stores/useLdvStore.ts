import { defineStore } from 'pinia'

import { echo } from '@/api/echo'
import ldvApi from '../api'
import roomsApi from '@/core/api/rooms'
import appApi from '@/api/appApi'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { queryClient } from '@/api/queryClient'

export const PLAYER_COLORS = ['#e3be73', '#ff8904', '#4fbf73', '#3f8fd8']
const sameId = (a: unknown, b: unknown) => String(a) === String(b)

export interface LdvCard { id: number; rank: 'as' | 'dame' | 'roi' | 'joker' }
export type LdvPhase = 'dealing' | 'playing' | 'reveal' | 'gameover'

export interface LdvPlayer {
  id: string
  name: string
  color: string
  hand: (LdvCard | null)[]   // cartes réelles (moi) ou placeholders (adversaires)
  drunk: number
  out: boolean
  away: boolean
  isHost: boolean
  abandoned: boolean
  isBot: boolean
  look: unknown
}

export interface LdvReveal {
  challengerId: string
  accusedId: string
  loserId: string
  truthful: boolean
  cards: LdvCard[]
  drunkTo: number
  coma: boolean
}

// Rattrapage quand les messages temps réel n'arrivent plus (cf. useGameStore du Tarot).
const WATCHDOG_EVERY_MS = 4_000
const TURN_GRACE_MS = 6_000
const DEALING_STUCK_MS = 10_000
const SILENCE_MS = 45_000
const RESYNC_MIN_GAP_MS = 3_000

let watchdog: ReturnType<typeof setInterval> | null = null
let lastResyncAt = 0
let onVisible: (() => void) | null = null
let onOnline: (() => void) | null = null

export const useLdvStore = defineStore('ldv-game', {
  state: () => ({
    players: [] as LdvPlayer[],
    tableRank: 'dame' as 'as' | 'dame' | 'roi',
    round: 1,
    currentPlayerIndex: 0,
    starterIndex: 0,
    phase: 'dealing' as LdvPhase,
    pileCount: 0,
    lastPlay: null as { by: string; count: number } | null,
    firstOfRound: true,
    reveal: null as LdvReveal | null,
    maxDrunk: 6,
    turnEndsAt: 0,
    pausedAt: 0,
    winnerIds: [] as string[],
    gameOverReason: null as string | null,
    vote: null as any,
    lastRound: false,
    loadedRoomId: '',
    loadedRoomCode: '',
    lastEventAt: 0,
  }),

  getters: {
    currentPlayer: (state) => state.players[state.currentPlayerIndex],
    awakePlayers: (state) => state.players.filter((p) => !p.out),
  },

  actions: {
    initListeners(roomId: string) {
      const lobby = useLobbyStore()
      const echoChannel = echo.channel(`game.${roomId}`)
      this.lastEventAt = Date.now()
      const channel = {
        listen: (event: string, handler: (data: any) => unknown) => {
          echoChannel.listen(event, (data: any) => {
            this.lastEventAt = Date.now()
            return handler(data)
          })
          return channel
        },
      }

      channel.listen('RoundStarted', async (data: any) => {
        this.round = data.round ?? this.round
        this.tableRank = data.tableRank ?? this.tableRank
        this.starterIndex = data.starterIndex ?? 0
        this.currentPlayerIndex = data.starterIndex ?? 0
        this.phase = 'dealing'
        this.pileCount = 0
        this.lastPlay = null
        this.firstOfRound = true
        this.reveal = null
        this.turnEndsAt = 0
        this.players.forEach((p) => { p.hand = [] })

        // chaque client demande sa main : le 1er appel distribue à tous (puis CardsDealt)
        const res = await ldvApi.getHand(lobby.roomId as string)
        const me = this.players.find((p) => sameId(p.id, lobby.myId))
        if (me && res.success) me.hand = res.data.hand
      })

      channel.listen('CardsDealt', async (data: any) => {
        this.tableRank = data.tableRank ?? this.tableRank
        this.phase = 'playing'
        this.players.forEach((p) => {
          if (sameId(p.id, lobby.myId)) return
          const count = data.handCounts?.[String(p.id)] ?? 0
          p.hand = p.out ? [] : Array(count).fill(null)
        })
        // filet : si on a raté RoundStarted, on récupère notre vraie main
        const me = this.players.find((p) => sameId(p.id, lobby.myId))
        if (me && !this.hasMyHand()) {
          const res = await ldvApi.getHand(lobby.roomId as string)
          if (res.success) me.hand = res.data.hand
        }
      })

      channel.listen('CardsPosed', (data: any) => {
        this.pileCount = data.pileCount ?? this.pileCount
        this.lastPlay = { by: String(data.playerId), count: data.count }
        this.firstOfRound = false
        this.currentPlayerIndex = data.nextPlayerIndex
        const poser = this.players.find((p) => sameId(p.id, data.playerId))
        // mes cartes posées sont déjà retirées (optimiste) ; pour les autres, on enlève `count` dos
        if (poser && !sameId(poser.id, lobby.myId)) poser.hand = poser.hand.slice(data.count)
      })

      channel.listen('Denounced', (data: any) => {
        this.reveal = {
          challengerId: String(data.challengerId),
          accusedId: String(data.accusedId),
          loserId: String(data.loserId),
          truthful: !!data.truthful,
          cards: data.revealedCards ?? [],
          drunkTo: data.drunkTo,
          coma: !!data.coma,
        }
        const loser = this.players.find((p) => sameId(p.id, data.loserId))
        if (loser) {
          loser.drunk = data.drunkTo
          if (data.coma) loser.out = true
        }
        this.phase = 'reveal'
        this.turnEndsAt = 0
      })

      channel.listen('TurnStarted', (data: any) => {
        this.currentPlayerIndex = data.currentPlayerIndex
        const remaining = Math.max(0, (data.deadline ?? 0) - (data.serverNow ?? 0))
        this.turnEndsAt = remaining > 0 ? Date.now() + remaining : 0
      })

      channel.listen('GameOver', (data: any) => {
        this.winnerIds = (data.winnerIds?.length ? data.winnerIds : data.winnerId != null ? [data.winnerId] : []).map(String)
        this.gameOverReason = data.reason ?? null
        this.phase = 'gameover'
        this.turnEndsAt = 0
      })

      channel.listen('GamePaused', (data: any) => {
        this.pausedAt = data.paused ? Date.now() : 0
        if (data.paused) this.turnEndsAt = 0
      })

      channel.listen('PlayerAbandoned', (data: any) => {
        const player = this.players.find((p) => sameId(p.id, data.playerId))
        if (!player) return
        player.abandoned = true
        player.away = true
        if (data.eliminated) player.out = true
      })

      channel.listen('PlayerPresenceChanged', (data: any) => {
        const player = this.players.find((p) => sameId(p.id, data.playerId))
        if (player) player.away = !!data.away
      })

      channel.listen('HostChanged', (data: { hostId: string }) => {
        this.players.forEach((p) => { p.isHost = sameId(p.id, data.hostId) })
        lobby.isHost = sameId(data.hostId, lobby.myId)
      })
    },

    async hydratePresence() {
      const lobby = useLobbyStore()
      const res = await appApi.getRoomPresence(lobby.roomId)
      if (!res.success) return
      const away: string[] = (res.data?.away ?? []).map(String)
      this.players.forEach((p) => { p.away = away.includes(String(p.id)) })
    },

    /** Pose 1 à 3 cartes : retrait optimiste de ma main, puis envoi. */
    async play(cardIds: number[]) {
      const lobby = useLobbyStore()
      const me = this.players.find((p) => sameId(p.id, lobby.myId))
      if (me) me.hand = me.hand.filter((c) => !(c && cardIds.includes(c.id)))
      const res = await ldvApi.play(lobby.roomId as string, cardIds)
      if (!res.success) this.resync(`pose refusée (${res.message ?? 'sans message'})`)
    },

    async challenge() {
      const lobby = useLobbyStore()
      const res = await ldvApi.challenge(lobby.roomId as string)
      if (!res.success) this.resync(`dénonce refusée (${res.message ?? 'sans message'})`)
    },

    async setPaused(paused: boolean): Promise<string | null> {
      const lobby = useLobbyStore()
      const res = paused ? await roomsApi.pause(lobby.roomId) : await roomsApi.resume(lobby.roomId)
      if (!res.success) {
        this.resync(`pause refusée (${res.message ?? 'sans message'})`)
        return res.message ?? 'Action impossible pour le moment.'
      }
      return null
    },

    async resync(reason: string): Promise<void> {
      const code = this.loadedRoomCode || useLobbyStore().roomCode
      if (!code || this.phase === 'gameover') return
      const now = Date.now()
      if (now - lastResyncAt < RESYNC_MIN_GAP_MS) return
      lastResyncAt = now
      console.warn(`[ldv] resynchronisation : ${reason}`)
      if (await this.fetchState(code as string)) this.lastEventAt = Date.now()
    },

    startWatchdog(): void {
      this.stopWatchdog()
      lastResyncAt = 0
      watchdog = setInterval(() => {
        const now = Date.now()
        const silence = now - this.lastEventAt
        if (this.phase === 'gameover') return
        if (this.phase === 'playing' && this.turnEndsAt > 0 && now > this.turnEndsAt + TURN_GRACE_MS && silence > TURN_GRACE_MS) {
          this.resync('échéance du tour dépassée sans nouvelle du serveur')
        } else if (this.phase === 'dealing' && !this.hasMyHand() && silence > DEALING_STUCK_MS) {
          this.resync('distribution attendue, aucune carte reçue')
        } else if (silence > SILENCE_MS) {
          this.resync(`aucun message temps réel depuis ${Math.round(silence / 1000)} s`)
        }
      }, WATCHDOG_EVERY_MS)

      onVisible = () => { if (document.visibilityState === 'visible') this.resync("retour sur l'onglet") }
      document.addEventListener('visibilitychange', onVisible)
      onOnline = () => this.resync('reconnexion réseau')
      window.addEventListener('online', onOnline)
    },

    stopWatchdog(): void {
      if (watchdog) clearInterval(watchdog)
      watchdog = null
      if (onVisible) document.removeEventListener('visibilitychange', onVisible)
      onVisible = null
      if (onOnline) window.removeEventListener('online', onOnline)
      onOnline = null
    },

    applyState(payload: any) {
      const lobby = useLobbyStore()
      const { room, myId, state } = payload

      lobby.roomId = room.id
      lobby.roomCode = room.code
      lobby.myId = myId
      // réglages de la partie (dont la pièce 3D) : connus même en arrivant directement sur la table
      if (room.settings) lobby.settings = { ...room.settings }
      this.vote = payload.vote ?? null
      if (payload.gameOver) {
        const go = payload.gameOver
        this.winnerIds = (go.winnerIds?.length ? go.winnerIds : go.winnerId != null ? [go.winnerId] : []).map(String)
        this.gameOverReason = go.reason ?? null
      }
      lobby.isHost = room.players?.find((p: any) => sameId(p.id, myId))?.pivot?.is_host ?? false
      this.maxDrunk = Number(state?.maxDrunk) || Number(lobby.settings?.maxDrunk) || this.maxDrunk
      this.loadedRoomId = String(room.id)
      this.loadedRoomCode = String(room.code)

      const prevAway = new Map(this.players.map((p) => [String(p.id), p.away]))
      const orderedPlayers: any[] = room.players ?? []
      this.players = orderedPlayers.map((p, i) => {
        const pid = String(p.id)
        const mine = sameId(pid, myId)
        const drunk = state?.drunk?.[pid] ?? 0
        const out = !!state?.out?.[pid]
        let hand: (LdvCard | null)[] = []
        if (state) {
          hand = mine ? (state.myHand ?? []) : Array(state.handCounts?.[pid] ?? 0).fill(null)
        }
        return {
          id: pid,
          name: p.firstname,
          color: p.pivot?.color ?? PLAYER_COLORS[i % PLAYER_COLORS.length],
          hand,
          drunk,
          out,
          away: prevAway.get(pid) ?? false,
          isHost: !!p.pivot?.is_host,
          abandoned: !!p.abandoned,
          isBot: !!p.isBot,
          look: p.look ?? null,
        } as LdvPlayer
      })

      if (state) {
        this.round = state.round ?? 1
        this.tableRank = state.tableRank ?? 'dame'
        this.currentPlayerIndex = state.currentPlayerIndex ?? 0
        this.starterIndex = state.starterIndex ?? 0
        this.pileCount = state.pileCount ?? 0
        this.firstOfRound = !!state.firstOfRound
        this.lastPlay = state.lastPlay ? { by: String(state.lastPlay.by), count: state.lastPlay.count } : null
        this.lastRound = !!state.stopRequested
        this.pausedAt = state.pausedAt ? Date.now() - Math.max(0, (state.serverNow ?? 0) - state.pausedAt) : 0
        this.phase = state.phase === 'finished' ? 'gameover' : ((state.phase as LdvPhase) ?? 'dealing')
        this.reveal = state.reveal
          ? {
              challengerId: String(state.reveal.challengerId),
              accusedId: String(state.reveal.accusedId),
              loserId: String(state.reveal.loserId),
              truthful: !!state.reveal.truthful,
              cards: state.reveal.cards ?? [],
              drunkTo: state.reveal.drunkTo,
              coma: !!state.reveal.coma,
            }
          : null
        const remaining = Math.max(0, (state.turnDeadline ?? 0) - (state.serverNow ?? 0))
        this.turnEndsAt = remaining > 0 ? Date.now() + remaining : 0
      } else {
        this.phase = 'dealing'
        this.turnEndsAt = 0
      }
    },

    async fetchState(roomCode: string) {
      try {
        const data = await queryClient.fetchQuery({
          queryKey: ['ldv-state', roomCode],
          queryFn: async () => {
            const res = await roomsApi.getState(roomCode)
            if (!res.success) throw new Error(res.message || '/state a échoué')
            return res.data
          },
          staleTime: 0,
          gcTime: 0,
          retry: 2,
          retryDelay: 500,
        })
        this.applyState(data)
        return true
      } catch (e) {
        console.error('[ldv] /state a échoué', e instanceof Error ? e.message : e)
        return false
      }
    },

    resetForNewRoom() {
      this.stopWatchdog()
      if (this.loadedRoomId) {
        try { echo.leave(`game.${this.loadedRoomId}`) } catch { /* ignore */ }
      }
      this.$reset()
    },

    async hydrate(roomCode: string) {
      const ok = await this.fetchState(roomCode)
      if (!ok) return false
      const lobby = useLobbyStore()
      this.initListeners(String(lobby.roomId))
      return true
    },

    hasMyHand() {
      const lobby = useLobbyStore()
      const me = this.players.find((p) => sameId(p.id, lobby.myId))
      return !!(me && !me.out && me.hand && me.hand.some((c) => c != null))
    },

    async ensureDealt(roomCode: string, tries = 6, delayMs = 1200) {
      for (let i = 0; i < tries; i++) {
        if (this.hasMyHand()) return
        await new Promise((r) => setTimeout(r, delayMs))
        if (this.hasMyHand()) return
        await this.fetchState(roomCode)
      }
    },
  },
})
