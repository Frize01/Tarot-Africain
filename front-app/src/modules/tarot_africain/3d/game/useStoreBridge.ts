/**
 * Adaptateur entre le store réel du Tarot Africain (useGameStore + mockApi/Reverb)
 * et le `GameState` attendu par la scène 3D (TarotTable3D / TarotHud).
 *
 * Remplace le moteur local `useTarotGame` : la 3D lit désormais l'état du vrai jeu
 * et émet ses actions (annonce / jeu) vers le store, exactement comme la vue 2D.
 */
import { reactive, ref, computed, watchEffect } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import type { GameState, CardId } from './types'
import { useGameStore } from '../../stores/useGameStore'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { useActiveGame } from '@/stores/useActiveGame'
import { Phase } from '../../models/Phase'
import roomsApi from '@/core/api/rooms'
import tarotAfricain from '../../index'
import appApi from '@/api/appApi'
import { useLookSync } from '@/core/three/useLookSync'

const sameId = (a: unknown, b: unknown) => String(a) === String(b)

const PHASE_MAP: Record<string, GameState['phase']> = {
  [Phase.Rolling]: 'idle',
  [Phase.Dealing]: 'dealing',
  [Phase.Announcing]: 'betting',
  [Phase.Playing]: 'playing',
  [Phase.Excuse]: 'excuse',
  [Phase.Resolving]: 'trickEnd',
  [Phase.Scoring]: 'roundEnd',
  [Phase.GameOver]: 'gameOver',
}

/** Carte réelle → identifiant 3D ('1'..'21', 'E' pour l'Excuse). */
const cardId = (c: any): CardId => (c == null ? 'X' : c.value == null ? 'E' : String(c.value))

export function useTarotStoreGame() {
  const store = useGameStore()
  const lobby = useLobbyStore()
  const activeGame = useActiveGame()
  const router = useRouter()
  const toast = useToast()

  // Regard synchronisé : la tête de chaque avatar suit le regard réel du joueur (souris / doigt).
  // Les sièges de la scène 3D suivent l'ordre de store.players.
  const lookSync = useLookSync({
    roomId: () => lobby.roomId,
    myId: () => lobby.myId,
    playerIdAt: (seat) => store.players[seat]?.id,
  })

  // Carte Excuse posée par le joueur local, en attente du choix de valeur (0 ou 22).
  const pendingExcuse = ref<any | null>(null)

  const state = reactive<GameState>({
    players: [],
    me: 0,
    self: 0,
    spectating: false,
    round: 1,
    cardsPerRound: 0,
    dealer: 0,
    current: 0,
    phase: 'idle',
    simultaneous: false,
    iCommitted: false,
    blind: false,
    trick: [],
    wonPiles: [],
    lastTrickWinner: null,
    results: [],
    winner: null,
    winners: [],
    stopped: false,
    lastRound: false,
    turnEndsAt: 0,
    maxLives: 10,
    isHost: false,
    hostName: '',
    history: [],
    startedAt: 0,
  })

  /* Mode spectateur : éliminé, on suit la partie depuis la place d'un joueur encore en vie
     (clic droit / flèches pour changer). null = choix automatique (le voisin suivant en vie). */
  const watched = ref<string | null>(null)
  const isOut = (p: any) => !(p.isAlive ?? (p.lives ?? 0) > 0)

  /** siège regardé : le joueur suivi s'il est en vie, sinon le prochain en vie après `from` */
  function viewSeat(players: any[], self: number): number {
    const chosen = players.findIndex((p) => watched.value != null && sameId(p.id, watched.value))
    if (chosen >= 0 && !isOut(players[chosen])) return chosen
    for (let k = 1; k < players.length; k++) {
      const i = (self + k) % players.length
      if (!isOut(players[i])) return i
    }
    return self
  }

  /** passe au joueur suivant (dir = 1) ou précédent (-1) encore en vie */
  function spectate(dir: 1 | -1) {
    if (!state.spectating) return
    const n = state.players.length
    for (let k = 1; k < n; k++) {
      const i = (state.me + dir * k + n * n) % n
      if (i !== state.self && !state.players[i]!.eliminated) {
        watched.value = state.players[i]!.userId ?? null
        return
      }
    }
  }

  // Synchronise le GameState 3D à chaque changement du store
  watchEffect(() => {
    const players = store.players as any[]
    const myIdx = players.findIndex((p) => sameId(p.id, lobby.myId))
    const self = myIdx < 0 ? 0 : myIdx
    // éliminé pendant la partie : on regarde depuis la place d'un autre (pas au bilan de fin)
    const spectating = myIdx >= 0 && isOut(players[myIdx]) && store.phase !== Phase.GameOver
      && players.some((p, i) => i !== myIdx && !isOut(p))
    const view = spectating ? viewSeat(players, self) : self
    const viewId = players[view]?.id
    state.self = self
    state.spectating = spectating
    state.me = view
    state.round = store.currentRound
    state.cardsPerRound = store.cardsPerPlayer
    state.dealer = store.dealer
    state.current = store.currentPlayerIndex
    state.simultaneous = store.simultaneous
    // mode simultané : ai-je déjà posé ma carte pour ce pli ?
    state.iCommitted = store.simultaneous
      && store.trick.some((t) => sameId(t.playerId, viewId))
    // Phase locale « excuse » : le joueur local a posé l'Excuse et doit choisir 0/22.
    state.phase = pendingExcuse.value ? 'excuse' : (PHASE_MAP[store.phase] ?? 'idle')
    state.turnEndsAt = store.turnEndsAt
    state.maxLives = store.startLives
    // manche à 1 carte : on voit les cartes des autres, pas la sienne
    state.blind = store.cardsPerPlayer === 1
    state.players = players.map((p, i) => ({
      id: i,
      name: p.name,
      color: p.color,
      lives: p.lives ?? 0,
      // ma main = vraies cartes, triées du plus petit au plus grand ; mains adverses = placeholders
      // masqués ('X…'). L'éventail suit cet ordre (cards.get(id) mappe l'id → objet 3D), et le jeu
      // se fait par id de carte : trier l'ordre d'affichage est sans effet sur la logique.
      // (spectateur : la main du joueur suivi est triée comme la nôtre ; en manche à 1 carte il ne
      // voit pas la sienne → on la montre de dos, comme lui)
      hand: (i === view && spectating && store.cardsPerPlayer === 1
              ? (p.hand ?? []).map(() => null)
              : i === view
                ? [...(p.hand ?? [])].sort((a: any, b: any) => (a?.value ?? -1) - (b?.value ?? -1))
                : (p.hand ?? [])
            ).map((c: any, k: number) => (c == null ? `X${i}_${k}` : cardId(c))),
      bet: p.announced ?? null,
      tricks: p.tricksWon ?? 0,
      eliminated: !(p.isAlive ?? (p.lives ?? 0) > 0),
      isHuman: sameId(p.id, lobby.myId),
      away: !!p.away,
      isHost: !!p.isHost,
      userId: String(p.id),
      abandoned: !!p.abandoned,
      isBot: !!p.isBot,
      look: p.look ?? null,
    }))
    state.trick = store.trick.map((t: any) => {
      const isExcuse = t.card != null && t.card.value == null
      // Excuse posée : on encode la valeur choisie dans l'id ('E0'/'E22') pour l'afficher
      const card: CardId = isExcuse && t.excuseValue != null ? `E${t.excuseValue}` : cardId(t.card)
      return {
        player: players.findIndex((p) => sameId(p.id, t.playerId)),
        card,
        value: t.card == null ? 0 : isExcuse ? (t.excuseValue ?? 0) : t.card.value,
      }
    })
    // Tas des plis gagnés (dos de cartes) posés à côté de chaque joueur.
    // Ids uniques commençant par 'X' → rendus face cachée, sans collision avec mains/pli.
    state.wonPiles = players.map((p, i) =>
      Array.from({ length: (p as any).wonCount ?? 0 }, (_, j) => `Xwon${i}_${j}`),
    )
    // Gagnant du pli annoncé par le serveur (TrickResolved). Sans lui, le HUD retombait
    // sur le joueur 0 et affichait toujours le même gagnant.
    const winnerSeat = store.lastTrickWinnerId == null
      ? -1
      : players.findIndex((p) => sameId(p.id, store.lastTrickWinnerId))
    state.lastTrickWinner = winnerSeat >= 0 ? winnerSeat : null
    // gagnants annoncés par le serveur (plusieurs si égalité) ; à défaut, le dernier en vie
    const winnerSeats = store.winnerIds
      .map((id) => players.findIndex((p) => sameId(p.id, id)))
      .filter((i) => i >= 0)
    if (store.phase === Phase.GameOver && !winnerSeats.length) {
      const alive = players.findIndex((p) => p.isAlive ?? (p.lives ?? 0) > 0)
      if (alive >= 0) winnerSeats.push(alive)
    }
    state.winners = store.phase === Phase.GameOver ? winnerSeats : []
    state.winner = state.winners[0] ?? null
    state.stopped = store.gameOverReason === 'stopped'
    state.lastRound = store.lastRound && store.phase !== Phase.GameOver
    // Bilan de la manche (écran de fin de manche) : ordre des sièges
    state.results = store.lastResults
      .map((r) => ({
        player: players.findIndex((p) => sameId(p.id, r.id)),
        bet: r.announced,
        tricks: r.tricksWon,
        lost: r.livesLost,
        lives: r.livesRemaining,
      }))
      .filter((r) => r.player >= 0)
      .sort((a, b) => a.player - b.player)
    // Tableau de partie : manches jouées (sans les joueurs déjà éliminés avant la manche)
    state.history = (store.roundHistory as any[]).map((round: any[]) => round
      .map((r) => ({
        player: players.findIndex((p) => sameId(p.id, r.id)),
        bet: r.announced ?? 0,
        tricks: r.tricksWon ?? 0,
        lost: r.livesLost ?? 0,
        lives: r.livesRemaining ?? 0,
      }))
      .filter((r) => r.player >= 0 && r.lives + r.lost > 0))
    state.startedAt = store.startedAt
    state.isHost = !!lobby.isHost
    state.hostName = players.find((p) => p.isHost)?.name ?? ''
    // Partie terminée → plus rien à reprendre
    if (store.phase === Phase.GameOver) activeGame.clear()
  })

  // Annonce interdite pour le dernier annonceur (total = nb de cartes)
  const forbiddenBet = computed<number>(() => {
    // seuls les joueurs encore en vie annoncent : un éliminé ne doit pas compter dans « suis-je le dernier ? »
    const players = (store.players as any[]).filter((p) => p.isAlive !== false)
    const announced = players.filter((p) => p.announced !== null && p.announced !== undefined)
    const isLast = announced.length === players.length - 1
    const myTurn = sameId((store.currentPlayer as any)?.id, lobby.myId)
    if (isLast && myTurn) {
      const total = players.reduce((s, p) => s + (p.announced || 0), 0)
      return store.cardsPerPlayer - total
    }
    return -1
  })

  function placeBet(_me: number, n: number) {
    store.sendAnnounce(n)
  }

  function playCard(_me: number, id: CardId) {
    const my = (store.players as any[]).find((p) => sameId(p.id, lobby.myId))
    const card = (my?.hand ?? []).find((c: any) => c && cardId(c) === id)
    if (!card) return
    // L'Excuse (valeur null) : on n'envoie pas tout de suite, on demande 0 ou 22.
    if (card.value == null) {
      pendingExcuse.value = card
      return
    }
    store.playCard(card.id)
  }

  // Le joueur local a choisi la valeur de l'Excuse (0 ou 22) → on envoie le coup.
  // Manche à 1 carte : l'Excuse est déjà retournée au centre, on envoie seulement sa valeur.
  function chooseExcuse(v: 0 | 22) {
    const card = pendingExcuse.value
      ?? store.trick.find((t) => sameId(t.playerId, lobby.myId) && t.card?.value == null)?.card
    pendingExcuse.value = null
    if (card) store.playCard(card.id, v)
  }
  /** L'Excuse choisie dans la main, pas encore envoyée : on peut se raviser (manche à 1 carte : non,
   *  elle est déjà retournée au centre) */
  const canCancelExcuse = computed(() => pendingExcuse.value != null)
  function cancelExcuse() { pendingExcuse.value = null }

  /**
   * Branche la scène 3D sur la VRAIE partie multijoueur.
   * `roomCode` vient de la route (/jeux/tarot_africain/partie/:gameId).
   * Hydrate l'état depuis le backend, abonne aux events, puis (si host) lance la donne.
   */
  // (Ré)enregistre la session reprenable + se signale "présent". Idempotent (OK à la reprise).
  function markPresentAndResumable(roomCode: string) {
    if (store.phase !== Phase.GameOver) {
      activeGame.set({
        gameSlug: tarotAfricain.slug,
        gameName: tarotAfricain.name,
        roomCode,
        resumePath: tarotAfricain.playPath(roomCode),
      })
    }
    if (lobby.roomId) {
      appApi.setRoomPresence(lobby.roomId, false) // je ne suis plus "away"
      store.hydratePresence()                     // état de présence des autres
    }
  }

  async function init(roomCode: string) {
    if (!roomCode) {
      console.error('[game3d] init: code de room manquant dans la route')
      return
    }
    // Vraie reprise : le store tient DÉJÀ cette room (même code) → on ne ré-hydrate pas,
    // on se re-signale juste présent.
    if (store.players.length > 0 && sameId(store.loadedRoomCode, roomCode)) {
      markPresentAndResumable(roomCode)
      lookSync.start()
      store.startWatchdog()
      return
    }

    // Room différente (nouvelle partie) ou résidu d'une partie précédente → on repart propre.
    if (store.loadedRoomCode && !sameId(store.loadedRoomCode, roomCode)) {
      store.resetForNewRoom()
    }

    const ok = await store.hydrate(roomCode)
    if (!ok) {
      // Partie introuvable (supprimée faute de joueurs connectés, ou terminée) :
      // on oublie la reprise et on revient à l'accueil au lieu d'afficher une table vide.
      activeGame.clear()
      toast.info("Cette partie n'existe plus.")
      router.replace('/')
      return
    }

    // Il a abandonné cette partie (définitif) : plus de retour possible
    const mine = (store.players as any[]).find((p) => sameId(p.id, lobby.myId))
    if (mine?.abandoned) {
      activeGame.clear()
      toast.info('Tu as abandonné cette partie.')
      router.replace('/')
      return
    }

    markPresentAndResumable(roomCode)
    lookSync.start()
    // rattrapage si les messages temps réel n'arrivent plus (cf. useGameStore.startWatchdog)
    store.startWatchdog()

    // Le host désigne le donneur → le backend distribue et diffuse les events à tous.
    if (lobby.isHost) await roomsApi.initGame(lobby.roomId)

    // Filet anti-course : si on s'est abonné après la distribution (events ratés),
    // on resynchronise /state jusqu'à récupérer notre main.
    store.ensureDealt(roomCode)
  }

  /**
   * Abandon définitif (≠ quitter) : éliminé (l'IA finit la manche en cours), plus de reprise possible.
   * Renvoie true si c'est fait (la vue part alors vers l'accueil).
   */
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

  /** Le joueur quitte l'écran : l'IA prend le relais, sa plaque passe en icône robot chez les autres. */
  function leave() {
    if (lobby.roomId) appApi.setRoomPresence(lobby.roomId, true)
    lookSync.stop()
    store.stopWatchdog()
  }

  /** Démontage de la vue : coupe le canal du regard (quelle que soit la façon de quitter). */
  function dispose() {
    lookSync.stop()
    store.stopWatchdog()
  }

  /** Idem mais fiable à la FERMETURE de l'onglet/fenêtre (fetch keepalive). */
  function leaveBeacon() {
    if (lobby.roomId) appApi.presenceBeacon(lobby.roomId, true)
  }

  // (host) Bouton « Manche suivante » de l'écran de fin de manche
  const nextRoundLoading = ref(false)
  async function nextRound() {
    if (nextRoundLoading.value) return
    nextRoundLoading.value = true
    try {
      if (!(await store.nextRound())) toast.error('Impossible de lancer la manche suivante. Réessaie.')
    } catch {
      toast.error('Impossible de lancer la manche suivante. Réessaie.')
    } finally {
      nextRoundLoading.value = false
    }
  }

  // Classique : c'est mon tour. Simultané : phase de jeu et je n'ai pas encore posé.
  const canPlay = computed(() => state.phase === 'playing' && !state.spectating
    && (state.simultaneous ? !state.iCommitted : state.current === state.me))

  return { state, forbiddenBet, placeBet, playCard, chooseExcuse, canCancelExcuse, cancelExcuse, nextRound, nextRoundLoading, init, leave, leaveBeacon, abandon, canPlay, lookSync, dispose, spectate }
}
