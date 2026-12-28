import { defineStore } from 'pinia'
import { GAME_CONFIG } from '../data/gameConfig'
import { Player } from '../models/Player'
import { Card } from '../models/Card'
import { Phase } from '../models/Phase'

import { echo } from '@/api/echo'
import apiTarot from '../api'
import roomsApi from '@/core/api/rooms'
import appApi from '@/api/appApi'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { queryClient } from '@/api/queryClient'
import { seatPan, sfx } from '@/core/audio/sfx'

// Palette de secours (le backend ne renvoie pas toujours de couleur par joueur)
export const PLAYER_COLORS = ['#29a8e0', '#f0435f', '#3fb56b', '#f29a2e', '#9b5de5']

// Les events backend envoient playerId en string ; on compare toujours en string.
const sameId = (a: unknown, b: unknown) => String(a) === String(b)


// type Phase = 'rolling' | 'dealing' | 'announcing' | 'playing' | 'scoring' | 'gameover'

/*
 * Rattrapage quand les messages temps réel n'arrivent plus (connexion qui décroche, onglet mis
 * en arrière-plan sur mobile…) : sans lui, l'écran reste figé alors que la partie avance.
 * Cf. incident prod du 6 déc. 2026 : écrans figés, clics refusés, partie bloquée.
 */
const WATCHDOG_EVERY_MS = 4_000
// marge après l'échéance d'un tour : le serveur joue à la place du joueur 1 s après, l'event suit
const TURN_GRACE_MS = 6_000
// le serveur distribue lui-même 8 s après DealerSet (DealTimeout) si personne ne l'a fait
const DEALING_STUCK_MS = 10_000
// silence total au-delà duquel on vérifie l'état (tour 20 s max, fin de manche 20 s max)
const SILENCE_MS = 45_000
// deux resynchronisations au plus toutes les 3 s (clics répétés sur une carte refusée)
const RESYNC_MIN_GAP_MS = 3_000

let watchdog: ReturnType<typeof setInterval> | null = null
let lastResyncAt = 0
let onVisible: (() => void) | null = null
let onOnline: (() => void) | null = null


export const useGameStore = defineStore('game', {
  state: () => ({
    // chaque joueur a un id, name, color, 10 vies, un nombre de pli, ses pli gagnées et sa main
    players: [] as Player[],
    // id de celui qui distribue
    dealer: 0,
    // id de qui joue
    currentPlayerIndex: 0,
    // round
    currentRound: 1,
    // combien de carte recu manche
    cardsPerPlayer: 0,
    // mode « cartes simultanées » (réglage d'hôte) : tout le monde pose en même temps, face cachée
    simultaneous: false,
    // les différents états (liste la haut)
    phase: Phase.Rolling as Phase,
    // les cartes posé de la pli en cours ( id, carte, value excuse)
    trick: [] as { playerId: string; card: Card; excuseValue?: 0 | 22 }[],
    // gagnant du dernier pli résolu (id joueur), affiché pendant la phase Resolving
    lastTrickWinnerId: null as string | null,
    // plis manche en cours
    trickHistory: [] as any[],
    // résumé ki joué koi
    roundHistory: [] as any[],
    // mode spectateur : le serveur a refusé les mains (réglage de l'hôte coupé) → plus de demande jusqu'à la manche suivante
    spectatorDenied: false,
    // début de la partie (horloge client, ms ; 0 = inconnu) : durée du tableau de partie (Tab)
    startedAt: 0,
    // bilan de la manche qui vient de finir (écran de fin de manche, en attente de l'host)
    lastResults: [] as { id: string; announced: number; tricksWon: number; livesLost: number; livesRemaining: number }[],
    // manche à 1 carte : cartes des AUTRES joueurs (visibles), par id. Vide sinon.
    blindCards: {} as Record<string, Card>,
    // fin de l'affichage du pli en cours (horloge client, ms) : le bilan de manche attend après
    resolvingUntil: 0,
    // vote en cours lu dans /state (reprise) ; ensuite suivi en direct par useTableVote
    vote: null as any,
    // arrêt voté pendant la manche : elle est la dernière (la partie s'arrête à son décompte)
    lastRound: false,
    // fin de partie : gagnants (plusieurs si égalité) et raison ('stopped' = arrêtée par un vote)
    winnerIds: [] as string[],
    gameOverReason: null as string | null,
    // échéance du tour courant, en horloge CLIENT (ms). 0 = pas de minuteur.
    turnEndsAt: 0,
    // partie mise en pause par l'hôte (horloge client, ms) ; 0 = elle tourne
    pausedAt: 0,
    // vies au départ (réglage de l'hôte dans le lobby, 10 par défaut)
    startLives: 10,
    // room dont les données sont actuellement chargées (pour distinguer reprise vs nouvelle partie)
    loadedRoomId: '',
    loadedRoomCode: '',
    // dernier message temps réel reçu (horloge client, ms) : détecte un canal muet
    lastEventAt: 0,
  }),

  getters: {
    // nb carte distribué manche
    totalCardsThisRound: (state) => state.cardsPerPlayer,

    // nb carte annoncé
    totalAnnounced: (state) => state.players.reduce((sum, p) => sum + (p.announced ?? 0), 0),

    // joueur courant
    currentPlayer: (state) => state.players[state.currentPlayerIndex],

    // joueurs en vie
    activePlayers: (state) => state.players.filter(p => p.isAlive),

    // sequence basé sur survivant
    roundSequence: (state): number[] => {
      const aliveCount = state.players.filter(p => p.isAlive).length
      const start = GAME_CONFIG[aliveCount as 3 | 4 | 5]?.startCards ?? 5
      return Array.from({ length: start }, (_, i) => start - i)
    },

    // check last round
    isLastCardRound: (state) => state.cardsPerPlayer === 1,
  },

  actions: {
    initGameListeners(roomId: string) {
      const lobby = useLobbyStore()
      const echoChannel = echo.channel(`game.${roomId}`)
      this.lastEventAt = Date.now()
      // chaque message reçu est horodaté (cf. watchdog)
      const channel = {
        listen: (event: string, handler: (data: any) => unknown) => {
          echoChannel.listen(event, (data: any) => {
            this.lastEventAt = Date.now()
            return handler(data)
          })
          return channel
        },
      }

      channel.listen('DealerSet', async (data: any) => {
        this.trick = []
        this.lastResults = []
        this.blindCards = {}
        this.spectatorDenied = false
          this.players.forEach(p => {
            p.announced = null
            p.tricksWon = 0
            ;(p as any).wonCount = 0
            p.hand = []
          })

        this.dealer = data.dealerIndex
        this.currentRound = data.round ?? this.currentRound
        // 1re manche : la partie commence (tableau de partie : durée, historique)
        if (this.currentRound === 1) { this.startedAt = Date.now(); this.roundHistory = [] }
        this.currentPlayerIndex = data.nextPlayerIndex ?? (data.dealerIndex + 1) % this.players.length
        // mode « cartes simultanées » : connu dès le début de partie, indépendamment d'un /state
        this.simultaneous = !!data.simultaneous
        this.phase = Phase.Dealing
        this.turnEndsAt = 0

        // Chaque client demande sa main : le 1er appel distribue à tous et déclenche CardsDealt
        const res = await apiTarot.getTarotHand(lobby.roomId)
        const hand = res.success ? res.data.hand : []
        const me = this.players.find(p => sameId(p.id, lobby.myId))
        if (me) me.hand = hand
        this.applyBlindCards(res.success ? res.data.blindCards : null)
        // order
        // this.players.forEach(p => {
          // console.log('init hand for', p.name)
        // })
        // console.log('dealer = ', this.players[this.dealer].name)
      })

      // son venu du siège du joueur `playerId` (vu de mon siège)
      const panOf = (playerId: unknown) => seatPan(
        this.players.findIndex(p => sameId(p.id, playerId)),
        this.players.findIndex(p => sameId(p.id, lobby.myId)),
        this.players.length,
      )

      channel.listen('CardsDealt', async (data: any) => {
        this.cardsPerPlayer = data.cardsPerPlayer
        sfx('shuffle')
        this.players.forEach(p => {
          if (sameId(p.id, lobby.myId)) return
          // Un joueur éliminé ne reçoit pas de cartes (le serveur ne distribue qu'aux vivants) :
          // sans ce garde, on affichait quand même des dos de cartes au-dessus d'un mort.
          p.hand = (p.lives ?? 0) > 0 ? Array(data.cardsPerPlayer).fill(null) : []
        })
        this.phase = Phase.Announcing
        // la réponse de /deal (DealerSet) a pu arriver avant : on réapplique les cartes visibles
        this.applyBlindCards(this.blindCards)
        // éliminé : mains des autres (mode spectateur, si l'hôte l'autorise)
        this.loadSpectatorHands()
        // filet : si on a raté DealerSet, on récupère notre vraie main maintenant
        const me = this.players.find(p => sameId(p.id, lobby.myId))
        if (me && !this.hasMyHand()) {
          const res = await apiTarot.getTarotHand(lobby.roomId)
          if (res.success) {
            me.hand = res.data.hand
            this.applyBlindCards(res.data.blindCards)
          }
        }
      })

      // Manche à 1 carte : toutes les cartes sont retournées au centre d'un coup.
      // Rediffusé quand le propriétaire de l'Excuse a choisi sa valeur.
      channel.listen('BlindRevealed', (data: any) => {
        if (!this.trick.length) sfx('cardFan') // rediffusé après le choix de l'Excuse : un seul son
        this.blindCards = {}
        this.players.forEach(p => { p.hand = [] })
        this.trick = (data.trick ?? []).map((t: any) => ({
          playerId: String(t.playerId),
          card: t.card,
          excuseValue: t.excuseValue ?? undefined,
        }))
        if (data.excusePlayerIndex != null) {
          this.currentPlayerIndex = data.excusePlayerIndex
          this.phase = Phase.Excuse
        } else if (this.phase === Phase.Excuse || this.phase === Phase.Announcing) {
          this.phase = Phase.Playing
        }
      })

      channel.listen('PlayerAnnounced', (data: any) => {
        const player = this.players.find(p => sameId(p.id, data.playerId))
        if (player) player.announced = data.count
        sfx('bet', { pan: panOf(data.playerId) })
        this.currentPlayerIndex = data.nextPlayerIndex
      })

      channel.listen('AllPlayersAnnounced', () => {
        this.phase = Phase.Playing
      })

      channel.listen('CardPlayed', (data: any) => {
        sfx('cardPlace', { pan: panOf(data.playerId) })
        this.trick.push({ playerId: data.playerId, card: data.card, excuseValue: data.excuseValue ?? undefined })
        const player = this.players.find(p => sameId(p.id, data.playerId))
        // retire carte
        if (player && player.hand) {
          // ma main, ou une main connue en mode spectateur : on retire la carte jouée
          if (sameId(player.id, lobby.myId) || player.hand.some(c => c != null)) {
            player.hand = player.hand.filter(c => c?.id !== data.card.id)
          } else {
            player.hand = player.hand.slice(1)
          }
        }
        this.currentPlayerIndex = data.nextPlayerIndex
      })

      // Mode simultané : un joueur a posé sa carte FACE CACHÉE. On ne connaît pas sa carte
      // (révélée d'un coup par TrickResolved) — on pose juste un dos à son siège.
      channel.listen('CardCommitted', (data: any) => {
        const pid = String(data.playerId)
        // notre propre pose est déjà appliquée en optimiste (playCard) ; on ne la rejoue pas
        if (sameId(pid, lobby.myId)) return
        if (this.trick.some(t => sameId(t.playerId, pid))) return
        sfx('cardPlace', { pan: panOf(pid) })
        this.trick.push({ playerId: pid, card: null as any, excuseValue: undefined })
        const player = this.players.find(p => sameId(p.id, pid))
        // main connue (spectateur) : la carte posée est encore secrète → on relit les mains au serveur
        if (player?.hand?.some(c => c != null)) this.loadSpectatorHands()
        else if (player && player.hand && player.hand.length) player.hand = player.hand.slice(1)
      })

      channel.listen('TrickResolved', (data: any) => {
        this.phase = Phase.Resolving
        this.resolvingUntil = Date.now() + 2000
        this.lastTrickWinnerId = data.winnerId != null ? String(data.winnerId) : null
        // Mode simultané : on révèle toutes les cartes d'un coup (jusqu'ici faces cachées).
        if (this.simultaneous && Array.isArray(data.entries) && data.entries.length) {
          this.trick = data.entries.map((e: any) => ({
            playerId: String(e.playerId),
            card: e.card,
            excuseValue: e.excuseValue ?? undefined,
          }))
        }
        // cartes du pli résolu : à la fin de l'affichage, on ne retire qu'elles (une carte du pli
        // suivant arrivée entre-temps reste sur la table, et le tour qu'elle a donné est gardé)
        const resolved = this.trick.slice()
        setTimeout(() => {
          const nextTrick = this.trick.filter(t => !resolved.includes(t))
          this.trick = nextTrick
          sfx('trickCollect', { pan: panOf(data.winnerId) })
          const winner = this.players.find(p => sameId(p.id, data.winnerId))
          if (winner) {
            winner.tricksWon++
            ;(winner as any).wonCount = ((winner as any).wonCount ?? 0) + (data.trick?.length ?? 0)
            if (!nextTrick.length) this.currentPlayerIndex = this.players.findIndex(p => sameId(p.id, data.winnerId))
          }

          // RoundScored / GameOver ont pu arriver pendant l'affichage du pli :
          // on ne repasse en jeu que si on est toujours sur l'affichage du pli.
          if (this.phase === Phase.Resolving) this.phase = Phase.Playing
        }, 2000)
      })

      // Le dernier pli (ou les cartes retournées de la manche à 1 carte) reste visible jusqu'au
      // bout de son affichage avant le bilan de manche / la fin de partie (même délai → ordre conservé).
      const afterTrickDisplay = (fn: () => void) => {
        const wait = this.resolvingUntil - Date.now()
        if (wait > 0) setTimeout(fn, wait + 50)
        else fn()
      }

      channel.listen('RoundScored', (data: any) => afterTrickDisplay(() => {
        if (this.phase !== Phase.GameOver) this.phase = Phase.Scoring
        data.results.forEach((result: any) => {
          const player = this.players.find(p => sameId(p.id, result.id))
          if (player) {
            player.lives = Math.max(0, player.lives - result.livesLost)

            if (player.lives <= 0) {
              player.isAlive = false
              console.log(`[GAME] Le joueur ${player.name} n'a plus de vie ! (isAlive = false)`)
            }

            player.announced = null
            player.tricksWon = 0
            ;(player as any).wonCount = 0
          }
        })
        const mine = data.results.find((r: any) => sameId(r.id, lobby.myId))
        sfx(mine?.livesLost > 0 ? 'lifeLost' : 'roundEnd')
        this.roundHistory.push(data.results)
        this.lastResults = data.results.map((r: any) => ({ ...r, id: String(r.id) }))
      }))

      channel.listen('GameOver', (data: any) => afterTrickDisplay(() => {
        this.winnerIds = (data.winnerIds?.length ? data.winnerIds : data.winnerId != null ? [data.winnerId] : []).map(String)
        this.gameOverReason = data.reason ?? null
        sfx(this.winnerIds.some(id => sameId(id, lobby.myId)) ? 'win' : 'gameOver')
        this.phase = Phase.GameOver
        this.turnEndsAt = 0
      }))

      // Abandon définitif d'un joueur : l'IA joue à sa place jusqu'à son élimination
      // (tout de suite entre deux manches, sinon à la fin de la manche en cours).
      channel.listen('PlayerAbandoned', (data: any) => {
        const player = this.players.find(p => sameId(p.id, data.playerId)) as any
        if (!player) return
        player.abandoned = true
        player.away = true
        if (data.eliminated) {
          player.lives = 0
          player.isAlive = false
        }
      })

      // L'hôte a abandonné : le joueur à sa gauche devient hôte (pause, reprise…)
      channel.listen('HostChanged', (data: { hostId: string }) => {
        this.players.forEach((p: any) => { p.isHost = sameId(p.id, data.hostId) })
        const lobby = useLobbyStore()
        lobby.isHost = sameId(data.hostId, lobby.myId)
      })

      // Minuteur du tour : l'IA prend le relais à l'échéance.
      // On ancre la deadline sur l'horloge CLIENT via la durée restante côté serveur.
      channel.listen('TurnStarted', (data: any) => {
        this.currentPlayerIndex = data.currentPlayerIndex
        const remaining = Math.max(0, (data.deadline ?? 0) - (data.serverNow ?? 0))
        this.turnEndsAt = remaining > 0 ? Date.now() + remaining : 0
      })

      // Pause / reprise par l'hôte : à la reprise, le minuteur repart par un TurnStarted
      channel.listen('GamePaused', (data: any) => {
        this.pausedAt = data.paused ? Date.now() : 0
        if (data.paused) this.turnEndsAt = 0
      })

      // Présence générique : un joueur est parti (away) ou revenu → affichage icône IA.
      channel.listen('PlayerPresenceChanged', (data: any) => {
        const player = this.players.find(p => sameId(p.id, data.playerId))
        if (player) (player as any).away = !!data.away
      })
    },

    /**
     * Manche à 1 carte : on ne voit pas sa carte (un dos), mais celles des autres (faces).
     * `cards` = cartes des autres joueurs par id (réponse de /deal ou de /state).
     */
    applyBlindCards(cards: Record<string, Card> | null | undefined) {
      const lobby = useLobbyStore()
      this.blindCards = cards && typeof cards === 'object' ? { ...cards } : {}
      if (!Object.keys(this.blindCards).length) return
      this.players.forEach(p => {
        if (sameId(p.id, lobby.myId)) p.hand = [null as any]
        else {
          const c = this.blindCards[String(p.id)]
          p.hand = c ? [c] : []
        }
      })
    },

    /** Charge l'état de présence (qui est "away") depuis le backend générique. */
    /**
     * Mode spectateur : joueur local éliminé → mains des autres joueurs (si l'hôte l'autorise ;
     * le serveur vérifie). Sans réponse, les autres mains restent des dos de cartes.
     */
    async loadSpectatorHands() {
      const lobby = useLobbyStore()
      const me = this.players.find(p => sameId(p.id, lobby.myId))
      if (!me || (me.lives ?? 0) > 0 || this.spectatorDenied || !lobby.roomId) return
      const res = await apiTarot.getSpectatorHands(lobby.roomId)
      if (!res.success) { this.spectatorDenied = true; return }
      for (const [id, cards] of Object.entries((res.data?.hands ?? {}) as Record<string, any[]>)) {
        const player = this.players.find(p => sameId(p.id, id))
        if (player && !sameId(player.id, lobby.myId) && cards.length) player.hand = cards
      }
    },

    async hydratePresence() {
      const lobby = useLobbyStore()
      const res = await appApi.getRoomPresence(lobby.roomId)
      if (!res.success) return
      const away: string[] = (res.data?.away ?? []).map(String)
      this.players.forEach((p: any) => { p.away = away.includes(String(p.id)) })
    },

    async playCard(cardId: number, excuseValue: number | null = null): Promise<void> {
      const lobby = useLobbyStore()

      // Mode simultané : on pose tout de suite notre carte (visible pour nous seuls), on la retire
      // de notre main et on se marque « a posé » — sans attendre le serveur. Les autres ne la voient
      // pas (le serveur diffuse un CardCommitted sans carte). Rollback si le coup est refusé.
      let rollback: (() => void) | null = null
      if (this.simultaneous && this.phase === Phase.Playing) {
        const me = this.players.find(p => sameId(p.id, lobby.myId))
        const card = me?.hand?.find((c: any) => c?.id === cardId) ?? null
        if (me && card && !this.trick.some(t => sameId(t.playerId, lobby.myId))) {
          const prevHand = me.hand
          me.hand = (me.hand ?? []).filter((c: any) => c?.id !== cardId)
          sfx('cardPlace') // notre propre pose (le serveur ne nous la renvoie pas)
          this.trick.push({ playerId: String(lobby.myId), card, excuseValue: (excuseValue ?? undefined) as 0 | 22 | undefined })
          rollback = () => {
            me.hand = prevHand
            this.trick = this.trick.filter(t => !sameId(t.playerId, lobby.myId))
          }
        }
      }

      const res = await apiTarot.playTarotCard(lobby.roomId, cardId, excuseValue)
      // coup refusé : notre écran n'est sans doute plus à jour → on annule l'optimiste et on se recale
      if (!res.success) {
        if (rollback) rollback()
        this.resync(`coup refusé (${res.message ?? 'sans message'})`)
      }
    },

    /**
     * Se recale sur l'état du serveur (/state). Limité à une fois toutes les 3 s.
     * `reason` est tracé en console pour comprendre les décrochages.
     */
    async resync(reason: string): Promise<void> {
      const code = this.loadedRoomCode || useLobbyStore().roomCode
      if (!code || this.phase === Phase.GameOver) return
      const now = Date.now()
      // pli en cours d'affichage : l'état local est volontairement en avance/retard, on ne l'écrase pas
      if (now < this.resolvingUntil) return
      if (now - lastResyncAt < RESYNC_MIN_GAP_MS) return
      lastResyncAt = now
      console.warn(`[game] resynchronisation : ${reason}`)
      // on ne réinterprète pas un silence comme un décrochage juste après s'être recalé
      if (await this.fetchState(code)) this.lastEventAt = Date.now()
    },

    /** Surveille que la partie avance ; sinon resynchronise. À démarrer une fois l'écran de jeu monté. */
    startWatchdog(): void {
      this.stopWatchdog()
      lastResyncAt = 0
      watchdog = setInterval(() => {
        const now = Date.now()
        const silence = now - this.lastEventAt
        if (this.phase === Phase.GameOver) return

        const turnPhase = [Phase.Announcing, Phase.Playing, Phase.Excuse].includes(this.phase)
        if (turnPhase && this.turnEndsAt > 0 && now > this.turnEndsAt + TURN_GRACE_MS && silence > TURN_GRACE_MS) {
          this.resync('échéance du tour dépassée sans nouvelle du serveur')
        } else if (this.phase === Phase.Dealing && !this.hasMyHand() && silence > DEALING_STUCK_MS) {
          this.resync('distribution attendue, aucune carte reçue')
        } else if (silence > SILENCE_MS) {
          this.resync(`aucun message temps réel depuis ${Math.round(silence / 1000)} s`)
        }
      }, WATCHDOG_EVERY_MS)

      // retour sur l'onglet (mobile en arrière-plan, écran verrouillé) : des messages ont pu être perdus
      onVisible = () => {
        if (document.visibilityState === 'visible') this.resync("retour sur l'onglet")
      }
      document.addEventListener('visibilitychange', onVisible)

      // reconnexion réseau : on se recale aussitôt au lieu d'attendre le silence (45 s)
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

    /** (hôte) Met la partie en pause ou la reprend. Renvoie le message d'erreur, null si c'est fait. */
    async setPaused(paused: boolean): Promise<string | null> {
      const lobby = useLobbyStore()
      const res = paused ? await roomsApi.pause(lobby.roomId) : await roomsApi.resume(lobby.roomId)
      if (!res.success) {
        // déjà en pause / déjà reprise ailleurs : on se recale sur le serveur
        this.resync(`pause refusée (${res.message ?? 'sans message'})`)
        return res.message ?? 'Action impossible pour le moment.'
      }
      return null
    },

    /** (host) Écran de fin de manche → lance la manche suivante. */
    async nextRound() {
      const lobby = useLobbyStore()
      const res = await apiTarot.nextRound(lobby.roomId, this.currentRound)
      return !!res.success
    },

    async sendAnnounce(count: number): Promise<boolean> {
      const lobby = useLobbyStore()
      try {
        const response = await apiTarot.announceTricks(lobby.roomId, count)
        if (!response.success) this.resync(`annonce refusée (${response.message ?? 'sans message'})`)
        return response.success
      } catch (error) {
        console.error("Erreur critique pendant l'annonce :", error)
        return false
      }
    },

    /** Applique un snapshot /state au store (joueurs + état). Idempotent (resync). */
    applyState(payload: any) {
      const lobby = useLobbyStore()
      const { room, myId, state } = payload

      lobby.roomId = room.id
      lobby.roomCode = room.code
      lobby.myId = myId
      // réglages de la partie (dont la pièce 3D) : connus même en arrivant directement sur la table
      if (room.settings) lobby.settings = { ...room.settings }
      this.vote = payload.vote ?? null
      // partie terminée (refresh sur l'écran de fin) : gagnants enregistrés
      if (payload.gameOver) {
        const go = payload.gameOver
        this.winnerIds = (go.winnerIds?.length ? go.winnerIds : go.winnerId != null ? [go.winnerId] : []).map(String)
        this.gameOverReason = go.reason ?? null
      }
      lobby.isHost = room.players?.find((p: any) => sameId(p.id, myId))?.pivot?.is_host ?? false
      // startLives vient du serveur, mais peut manquer si on hydrate avant que l'hôte ait initialisé
      // la partie (state null). On retombe alors sur le réglage du lobby (toujours connu) : sans ça,
      // le nombre de cœurs affichés restait bloqué à 10 malgré un réglage de vies personnalisé.
      this.startLives = Number(state?.startLives) || Number(lobby.settings?.lives) || this.startLives
      this.loadedRoomId = String(room.id)
      this.loadedRoomCode = String(room.code)

      // on préserve les flags "away" déjà connus (un resync /state ne doit pas les effacer)
      const prevAway = new Map(this.players.map((p: any) => [String(p.id), !!p.away]))

      const orderedPlayers: any[] = room.players ?? []
      this.players = orderedPlayers.map((p, i) => {
        const pid = String(p.id)
        const lives = state?.lives?.[pid] ?? this.startLives
        const mine = sameId(pid, myId)
        let hand: any[] = []
        if (state) {
          hand = mine
            ? (state.myHand ?? [])
            : Array(state.handCounts?.[pid] ?? 0).fill(null)
        }
        return {
          id: pid,
          name: p.firstname,
          color: p.pivot?.color ?? PLAYER_COLORS[i % PLAYER_COLORS.length],
          imageUrl: '',
          hand,
          announced: state?.announcements?.[pid] ?? null,
          tricksWon: state?.tricksWon?.[pid] ?? 0,
          // nb de cartes gagnées cette manche (approx au refresh : plis × nb joueurs)
          wonCount: (state?.tricksWon?.[pid] ?? 0) * orderedPlayers.length,
          lives,
          isAlive: lives > 0,
          away: prevAway.get(pid) ?? false,
          isHost: !!p.pivot?.is_host,
          abandoned: !!p.abandoned,
          isBot: !!p.isBot,
          // apparence 3D du joueur (null : personnage attribué selon le siège)
          look: p.look ?? null,
        }
      }) as any

      if (state) {
        this.currentRound = state.round ?? 1
        this.dealer = state.dealerIndex ?? 0
        this.currentPlayerIndex = state.currentPlayerIndex ?? 0
        this.cardsPerPlayer = state.cardsPerPlayer ?? 0
        this.simultaneous = !!state.simultaneous
        this.lastRound = !!state.stopRequested
        this.pausedAt = state.pausedAt ? Date.now() - Math.max(0, (state.serverNow ?? 0) - state.pausedAt) : 0
        // manche à 1 carte en cours d'annonce : cartes des autres visibles, la sienne cachée
        this.applyBlindCards(state.blindCards)
        this.loadSpectatorHands()
        this.phase = state.phase === 'finished' ? Phase.GameOver : (state.phase as Phase) ?? Phase.Dealing
        // refresh pendant l'écran de fin de manche : on réaffiche le bilan
        this.lastResults = (state.lastResults ?? []).map((r: any) => ({ ...r, id: String(r.id) }))
        // manches déjà jouées (tableau de partie) et début de partie réancré sur l'horloge client
        this.roundHistory = state.history ?? []
        this.startedAt = state.startedAt ? Date.now() - Math.max(0, (state.serverNow ?? 0) - state.startedAt) : 0
        this.trick = (state.trick ?? []).map((t: any) => ({
          playerId: t.playerId,
          card: t.card,
          excuseValue: t.excuseValue ?? undefined,
        }))
        // minuteur du tour : la deadline serveur est réancrée sur l'horloge client
        const remaining = Math.max(0, (state.turnDeadline ?? 0) - (state.serverNow ?? 0))
        this.turnEndsAt = remaining > 0 ? Date.now() + remaining : 0
      } else {
        // Partie lancée mais donneur pas encore désigné
        this.phase = Phase.Dealing
        this.turnEndsAt = 0
      }
    },

    /**
     * Récupère /state et l'applique (sans toucher aux abonnements).
     * Le fetch passe par TanStack Query (couche de données unique de l'app, comme le lobby) :
     * dédoublonnage des appels concomitants et deux retries rapides sur échec passager — un blip
     * réseau ne coupe plus la resynchronisation. Le contrat (booléen succès/échec) est inchangé.
     */
    async fetchState(roomCode: string) {
      try {
        const data = await queryClient.fetchQuery({
          queryKey: ['game-state', roomCode],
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
        console.error('[game] /state a échoué', e instanceof Error ? e.message : e)
        return false
      }
    },

    /** Repart propre pour une AUTRE room : quitte l'ancien canal et réinitialise l'état. */
    resetForNewRoom() {
      this.stopWatchdog()
      if (this.loadedRoomId) {
        try { echo.leave(`game.${this.loadedRoomId}`) } catch { /* ignore */ }
      }
      this.$reset()
    },

    /**
     * Hydrate le store depuis le backend réel puis abonne aux events temps réel.
     * Robuste au refresh : l'écran de jeu est auto-suffisant à partir du code de room.
     */
    async hydrate(roomCode: string) {
      const ok = await this.fetchState(roomCode)
      if (!ok) return false
      const lobby = useLobbyStore()
      this.initGameListeners(String(lobby.roomId))
      return true
    },

    /** Vrai si le joueur courant a reçu de vraies cartes (pas juste des dos masqués). */
    hasMyHand() {
      const lobby = useLobbyStore()
      const me = this.players.find(p => sameId(p.id, lobby.myId))
      // manche à 1 carte : notre carte est cachée, on a reçu celles des autres
      if (Object.keys(this.blindCards).length) return true
      return !!(me && me.hand && me.hand.length > 0 && me.hand.some((c: any) => c != null))
    },

    /**
     * Filet anti-course : un joueur qui s'abonne APRÈS la distribution rate
     * DealerSet/CardsDealt (Reverb ne rejoue pas). On resynchronise /state en boucle
     * bornée jusqu'à récupérer notre main, puis on s'arrête.
     */
    async ensureDealt(roomCode: string, tries = 6, delayMs = 1200) {
      for (let i = 0; i < tries; i++) {
        if (this.hasMyHand()) return
        await new Promise(r => setTimeout(r, delayMs))
        if (this.hasMyHand()) return
        await this.fetchState(roomCode)
      }
    },
  }
})

