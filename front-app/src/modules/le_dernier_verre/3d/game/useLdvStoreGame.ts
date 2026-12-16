/**
 * Adaptateur entre le store réel du « Dernier Verre » (useLdvStore + Reverb) et le `GameState`
 * attendu par la scène 3D (réutilisée du Tarot). La vue en ligne lit cet état et émet ses actions
 * (poser / dénoncer) vers le store — comme le Tarot avec useTarotStoreGame.
 */
import { reactive, ref, computed, watchEffect } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import type { GameState, CardId } from '@/modules/tarot_africain/3d/game/types'
import { useLdvStore } from '../../stores/useLdvStore'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { useActiveGame } from '@/stores/useActiveGame'
import roomsApi from '@/core/api/rooms'
import appApi from '@/api/appApi'
import leDernierVerre from '../../index'
import { useLookSync } from '@/core/three/useLookSync'

const sameId = (a: unknown, b: unknown) => String(a) === String(b)

export function useLdvStoreGame() {
  const store = useLdvStore()
  const lobby = useLobbyStore()
  const activeGame = useActiveGame()
  const router = useRouter()
  const toast = useToast()

  const lookSync = useLookSync({
    roomId: () => lobby.roomId,
    myId: () => lobby.myId,
    playerIdAt: (seat) => store.players[seat]?.id,
  })

  const seatOf = (id: string) => store.players.findIndex((p) => sameId(p.id, id))

  const state = reactive<GameState>({
    players: [], me: 0, round: 1, cardsPerRound: 0, dealer: -1, current: 0,
    phase: 'playing', blind: false, trick: [], wonPiles: [], lastTrickWinner: null,
    results: [], winner: null, winners: [], stopped: false, lastRound: false,
    turnEndsAt: 0, maxLives: 6, isHost: false, hostName: '',
  })

  watchEffect(() => {
    const players = store.players
    const myIdx = players.findIndex((p) => sameId(p.id, lobby.myId))
    state.me = myIdx < 0 ? 0 : myIdx
    state.round = store.round
    state.current = store.currentPlayerIndex
    state.phase = store.phase === 'gameover' ? 'gameOver' : 'playing'
    state.turnEndsAt = store.turnEndsAt
    state.maxLives = store.maxDrunk
    state.blind = false
    state.cardsPerRound = 0
    state.dealer = -1

    state.players = players.map((p, i) => ({
      id: i,
      name: p.name,
      color: p.color,
      lives: Math.max(0, store.maxDrunk - p.drunk),   // cœurs = sobriété restante
      hand: sameId(p.id, lobby.myId)
        ? (p.hand.filter(Boolean) as { id: number; rank: string }[]).map((c) => `${c.rank}:${c.id}` as CardId)
        : p.hand.map((_, k) => `X${i}_${k}` as CardId),
      bet: null,
      tricks: 0,
      eliminated: p.out,
      isHuman: sameId(p.id, lobby.myId),
      away: p.away,
      isHost: p.isHost,
      userId: String(p.id),
      abandoned: p.abandoned,
      isBot: p.isBot,
      look: p.look,
    }))

    // Tas central : cartes face cachée ; à la dénonce, la dernière pose se retourne (faces).
    const revealN = store.reveal?.cards.length ?? 0
    const faceStart = store.reveal ? Math.max(0, store.pileCount - revealN) : store.pileCount
    const poserSeat = store.reveal ? seatOf(store.reveal.accusedId) : (store.lastPlay ? seatOf(store.lastPlay.by) : 0)
    const trick: GameState['trick'] = []
    for (let k = 0; k < store.pileCount; k++) {
      if (store.reveal && k >= faceStart) {
        const c = store.reveal.cards[k - faceStart]
        if (c) trick.push({ player: poserSeat < 0 ? 0 : poserSeat, card: `${c.rank}:${c.id}` as CardId, value: 0 })
      } else {
        trick.push({ player: poserSeat < 0 ? 0 : poserSeat, card: `Xpile${k}` as CardId, value: 0 })
      }
    }
    state.trick = trick

    state.wonPiles = players.map(() => [])
    state.lastTrickWinner = null
    state.results = []
    const winnerSeats = store.winnerIds.map((id) => seatOf(id)).filter((i) => i >= 0)
    state.winners = store.phase === 'gameover' ? winnerSeats : []
    state.winner = state.winners[0] ?? null
    state.stopped = store.gameOverReason === 'stopped'
    state.lastRound = store.lastRound && store.phase !== 'gameover'
    state.isHost = !!lobby.isHost
    state.hostName = players.find((p) => p.isHost)?.name ?? ''

    if (store.phase === 'gameover') activeGame.clear()
  })

  // ---- Indicateurs propres au Dernier Verre (lus par la vue) ----
  const tableRank = computed(() => store.tableRank)
  const myDrunk = computed(() => store.players[state.me]?.drunk ?? 0)
  const myTurn = computed(() => store.phase === 'playing' && store.currentPlayerIndex === state.me && !store.players[state.me]?.out)
  const canChallenge = computed(() => myTurn.value && !!store.lastPlay && !store.firstOfRound)
  const lastClaim = computed(() => (store.lastPlay ? { name: store.players[seatOf(store.lastPlay.by)]?.name ?? '', count: store.lastPlay.count } : null))
  const challengerSeat = computed(() => (store.phase === 'reveal' && store.reveal ? seatOf(store.reveal.challengerId) : null))
  const revealView = computed(() => {
    const r = store.reveal
    if (!r || store.phase !== 'reveal') return null
    return { truthful: r.truthful, loserName: store.players[seatOf(r.loserId)]?.name ?? '', drunkTo: r.drunkTo, coma: r.coma }
  })

  // ---- Actions ----
  function play(cardIds: number[]) { store.play(cardIds) }
  function challenge() { store.challenge() }

  const canPlay = computed(() => myTurn.value)

  // ---- Cycle de vie (hydratation + présence + reprise), calqué sur le Tarot ----
  function markPresentAndResumable(roomCode: string) {
    if (store.phase !== 'gameover') {
      activeGame.set({
        gameSlug: leDernierVerre.slug,
        gameName: leDernierVerre.name,
        roomCode,
        resumePath: leDernierVerre.playPath(roomCode),
      })
    }
    if (lobby.roomId) {
      appApi.setRoomPresence(lobby.roomId, false)
      store.hydratePresence()
    }
  }

  async function init(roomCode: string) {
    if (!roomCode) {
      console.error('[ldv] init: code de room manquant dans la route')
      return
    }
    if (store.players.length > 0 && sameId(store.loadedRoomCode, roomCode)) {
      markPresentAndResumable(roomCode)
      lookSync.start()
      store.startWatchdog()
      return
    }
    if (store.loadedRoomCode && !sameId(store.loadedRoomCode, roomCode)) {
      store.resetForNewRoom()
    }

    const ok = await store.hydrate(roomCode)
    if (!ok) {
      activeGame.clear()
      toast.info("Cette partie n'existe plus.")
      router.replace('/')
      return
    }

    const mine = store.players.find((p) => sameId(p.id, lobby.myId))
    if (mine?.abandoned) {
      activeGame.clear()
      toast.info('Tu as abandonné cette partie.')
      router.replace('/')
      return
    }

    markPresentAndResumable(roomCode)
    lookSync.start()
    store.startWatchdog()

    if (lobby.isHost) await roomsApi.initGame(lobby.roomId)
    store.ensureDealt(roomCode)
  }

  async function abandon(): Promise<boolean> {
    const res = await roomsApi.abandon(lobby.roomId)
    if (!res.success) {
      toast.error(res.message || "Impossible d'abandonner la partie. Réessaie.")
      return false
    }
    activeGame.clear()
    lookSync.stop()
    store.stopWatchdog()
    toast.info('Tu as abandonné la partie.')
    return true
  }

  function leave() {
    if (lobby.roomId) appApi.setRoomPresence(lobby.roomId, true)
    lookSync.stop()
    store.stopWatchdog()
  }

  function dispose() {
    lookSync.stop()
    store.stopWatchdog()
  }

  function leaveBeacon() {
    if (lobby.roomId) appApi.presenceBeacon(lobby.roomId, true)
  }

  return {
    state, canPlay, tableRank, myDrunk, myTurn, canChallenge, lastClaim, challengerSeat, revealView,
    play, challenge, init, leave, leaveBeacon, abandon, dispose, lookSync,
  }
}
