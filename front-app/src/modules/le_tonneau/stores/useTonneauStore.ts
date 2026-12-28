import { defineStore } from 'pinia'

import { echo } from '@/api/echo'
import tonneauApi from '../api'
import roomsApi from '@/core/api/rooms'
import appApi from '@/api/appApi'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { queryClient } from '@/api/queryClient'

export const PLAYER_COLORS = ['#e3be73', '#ff8904', '#4fbf73', '#3f8fd8', '#c86fd8', '#e05a5a']
const sameId = (a: unknown, b: unknown) => String(a) === String(b)

export type TonneauPhase = 'waiting' | 'choosing' | 'reveal' | 'gameover'

export interface TonneauPlayer {
  id: string
  name: string
  color: string
  lives: number
  out: boolean
  away: boolean
  isHost: boolean
  abandoned: boolean
  isBot: boolean
  /** apparence choisie dans le miroir (personnage 3D) */
  look: unknown
}

/** Révélation d'une manche (event KegExploded / GET /state pendant la révélation). */
export interface TonneauReveal {
  round: number
  startId: string
  choices: Record<string, number>
  steps: number
  /** ids des joueurs traversés, du départ à la cible (steps + 1 éléments) */
  path: string[]
  targetId: string
  livesLeft: number
  eliminated: boolean
  durationMs: number
  /** durées envoyées par le serveur : calcul affiché, apparition d'un choix, une place */
  calcMs: number
  perPlayerMs: number
  stepMs: number
  /** heure locale de réception : l'animation se cale dessus (rechargement en cours de révélation) */
  receivedAt: number
}

// Rattrapage quand les messages temps réel n'arrivent plus (cf. useLdvStore).
const WATCHDOG_EVERY_MS = 4_000
const TURN_GRACE_MS = 6_000
const SILENCE_MS = 45_000
const RESYNC_MIN_GAP_MS = 3_000

let watchdog: ReturnType<typeof setInterval> | null = null
let lastResyncAt = 0
let onVisible: (() => void) | null = null
let onOnline: (() => void) | null = null

function toReveal(r: any, elapsedMs = 0): TonneauReveal {
  const choices: Record<string, number> = {}
  Object.entries(r.choices ?? {}).forEach(([k, v]) => { choices[String(k)] = Number(v) })
  return {
    round: Number(r.round) || 0,
    startId: String(r.startId),
    choices,
    steps: Number(r.steps) || 0,
    path: (r.path ?? []).map(String),
    targetId: String(r.targetId),
    livesLeft: Number(r.livesLeft) || 0,
    eliminated: !!r.eliminated,
    durationMs: Number(r.durationMs) || 0,
    calcMs: Number(r.calcMs) || 3000,
    perPlayerMs: Number(r.perPlayerMs) || 400,
    stepMs: Number(r.stepMs) || 900,
    receivedAt: Date.now() - elapsedMs,
  }
}

export const useTonneauStore = defineStore('tonneau-game', {
  state: () => ({
    players: [] as TonneauPlayer[],
    phase: 'waiting' as TonneauPhase,
    round: 0,
    startLives: 3,
    kegPlayerId: '',
    chosen: [] as string[],
    myChoice: null as 0 | 1 | null,
    reveal: null as TonneauReveal | null,
    turnStartsAt: 0,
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
    alivePlayers: (state) => state.players.filter((p) => !p.out),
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

      channel.listen('KegRoundStarted', (data: any) => {
        this.applyBlast() // révélation précédente pas encore appliquée (onglet en arrière-plan…)
        this.round = data.round ?? this.round + 1
        this.kegPlayerId = String(data.kegPlayerId)
        this.phase = 'choosing'
        this.chosen = []
        this.myChoice = null
        this.reveal = null
      })

      channel.listen('PlayerChose', (data: any) => {
        const id = String(data.playerId)
        if (!this.chosen.includes(id)) this.chosen = [...this.chosen, id]
      })

      channel.listen('KegExploded', (data: any) => {
        const r = toReveal(data.reveal)
        this.reveal = r
        this.phase = 'reveal'
        this.turnEndsAt = 0
        this.turnStartsAt = 0
        // les vies sont appliquées par la vue au moment de l'explosion (cf. applyBlast)
      })

      channel.listen('TurnStarted', (data: any) => {
        const now = Date.now()
        const remaining = Math.max(0, (data.deadline ?? 0) - (data.serverNow ?? 0))
        this.turnEndsAt = remaining > 0 ? now + remaining : 0
        this.turnStartsAt = now + Math.max(0, (data.startsAt ?? 0) - (data.serverNow ?? 0))
      })

      channel.listen('GameOver', (data: any) => {
        this.applyBlast()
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

    /** Applique la vie perdue de la révélation en cours (appelé au moment de l'explosion). */
    applyBlast() {
      const r = this.reveal
      if (!r) return
      const target = this.players.find((p) => sameId(p.id, r.targetId))
      if (!target) return
      target.lives = r.livesLeft
      if (r.eliminated) target.out = true
    },

    async hydratePresence() {
      const lobby = useLobbyStore()
      const res = await appApi.getRoomPresence(lobby.roomId)
      if (!res.success) return
      const away: string[] = (res.data?.away ?? []).map(String)
      this.players.forEach((p) => { p.away = away.includes(String(p.id)) })
    },

    /** Choix secret (0 ou +1) : affiché tout de suite, puis envoyé. */
    async choose(value: 0 | 1) {
      const lobby = useLobbyStore()
      if (this.phase !== 'choosing' || this.myChoice !== null) return
      this.myChoice = value
      const myId = String(lobby.myId)
      if (!this.chosen.includes(myId)) this.chosen = [...this.chosen, myId]
      const res = await tonneauApi.choose(lobby.roomId as string, value)
      if (!res.success) this.resync(`choix refusé (${res.message ?? 'sans message'})`, true)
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

    async resync(reason: string, force = false): Promise<void> {
      const code = this.loadedRoomCode || useLobbyStore().roomCode
      if (!code || this.phase === 'gameover') return
      const now = Date.now()
      if (!force && now - lastResyncAt < RESYNC_MIN_GAP_MS) return
      lastResyncAt = now
      console.warn(`[tonneau] resynchronisation : ${reason}`)
      if (await this.fetchState(code as string)) this.lastEventAt = Date.now()
    },

    startWatchdog(): void {
      this.stopWatchdog()
      lastResyncAt = 0
      watchdog = setInterval(() => {
        const now = Date.now()
        const silence = now - this.lastEventAt
        if (this.phase === 'gameover' || this.pausedAt) return
        if (this.phase === 'choosing' && this.turnEndsAt > 0 && now > this.turnEndsAt + TURN_GRACE_MS && silence > TURN_GRACE_MS) {
          this.resync('échéance du choix dépassée sans nouvelle du serveur')
        } else if (this.phase === 'reveal' && this.reveal && now > this.reveal.receivedAt + this.reveal.durationMs + TURN_GRACE_MS && silence > TURN_GRACE_MS) {
          this.resync('révélation terminée sans nouvelle manche')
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
      if (room.settings) lobby.settings = { ...room.settings }
      this.vote = payload.vote ?? null
      if (payload.gameOver) {
        const go = payload.gameOver
        this.winnerIds = (go.winnerIds?.length ? go.winnerIds : go.winnerId != null ? [go.winnerId] : []).map(String)
        this.gameOverReason = go.reason ?? null
      }
      lobby.isHost = room.players?.find((p: any) => sameId(p.id, myId))?.pivot?.is_host ?? false
      this.loadedRoomId = String(room.id)
      this.loadedRoomCode = String(room.code)
      this.startLives = Number(state?.startLives) || Number(lobby.settings?.lives) || this.startLives

      const prevAway = new Map(this.players.map((p) => [String(p.id), p.away]))
      const orderedPlayers: any[] = room.players ?? []
      this.players = orderedPlayers.map((p, i) => {
        const pid = String(p.id)
        return {
          id: pid,
          name: p.firstname,
          color: p.pivot?.color ?? PLAYER_COLORS[i % PLAYER_COLORS.length],
          lives: state ? Number(state.lives?.[pid] ?? 0) : this.startLives,
          out: !!state?.out?.[pid],
          away: prevAway.get(pid) ?? false,
          isHost: !!p.pivot?.is_host,
          abandoned: !!p.abandoned,
          isBot: !!p.isBot,
          look: p.look ?? null,
        } as TonneauPlayer
      })

      if (state) {
        const serverNow = state.serverNow ?? 0
        this.round = state.round ?? 0
        this.kegPlayerId = state.kegPlayerId != null ? String(state.kegPlayerId) : ''
        this.chosen = (state.chosen ?? []).map(String)
        this.myChoice = state.myChoice === 0 || state.myChoice === 1 ? state.myChoice : null
        this.lastRound = !!state.stopRequested
        this.pausedAt = state.pausedAt ? Date.now() - Math.max(0, serverNow - state.pausedAt) : 0
        this.phase = state.phase === 'finished' ? 'gameover' : ((state.phase as TonneauPhase) ?? 'choosing')
        if (state.reveal) {
          // déjà en révélation : les vies du serveur sont à jour, on rejoue l'animation sans la recompter
          this.reveal = toReveal(state.reveal, state.reveal.durationMs ?? 0)
        } else {
          this.reveal = null
        }
        const remaining = Math.max(0, (state.turnDeadline ?? 0) - serverNow)
        this.turnEndsAt = remaining > 0 ? Date.now() + remaining : 0
        this.turnStartsAt = Date.now() + Math.max(0, (state.turnStartsAt ?? 0) - serverNow)
      } else {
        this.phase = payload.gameOver ? 'gameover' : 'waiting'
        this.turnEndsAt = 0
      }
    },

    async fetchState(roomCode: string) {
      try {
        const data = await queryClient.fetchQuery({
          queryKey: ['tonneau-state', roomCode],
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
        console.error('[tonneau] /state a échoué', e instanceof Error ? e.message : e)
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

    /** La partie n'a pas encore démarré (l'hôte l'initialise) : on recharge jusqu'à la 1re manche. */
    async ensureStarted(roomCode: string, tries = 6, delayMs = 1200) {
      for (let i = 0; i < tries; i++) {
        if (this.phase !== 'waiting') return
        await new Promise((r) => setTimeout(r, delayMs))
        if (this.phase !== 'waiting') return
        await this.fetchState(roomCode)
      }
    },
  },
})
