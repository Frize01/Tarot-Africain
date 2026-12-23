import { defineStore } from 'pinia'
import { echo } from '@/api/echo'
import { useToast } from 'vue-toastification'
import router from '@/router'
import { gamePath } from '@/core/games/registry'
import { queryClient } from '@/api/queryClient'

/** Avance la réconciliation serveur du routage (cf. useRoomLocation) : routage lobby↔table instantané. */
const reconcileLocation = () => queryClient.invalidateQueries({ queryKey: ['room-location'] })

const toast = useToast()

// joueurs expulsés par l'hôte : leur départ du canal ne doit pas afficher « a quitté le salon »
const kickedIds = new Set<number | string>()

/** IA assise dans le salon (ajoutée par l'hôte) : jamais connectée, donc absente du canal de présence. */
export interface LobbyBot {
  id: number
  firstname: string
}

/** Valeur d'un réglage : entier (vies, interrupteur 0/1…) ou identifiant choisi dans une liste (pièce 3D). */
export type SettingValue = number | string

/** Réglage de partie déclaré par le jeu (back-app config('<slug>.settings')) : entier borné. */
export interface NumberSettingRule {
  label: string
  min: number
  max: number
  default: number
  /** 'toggle' → interrupteur oui/non (valeur 0/1) au lieu d'un pas à pas numérique */
  type?: 'toggle'
  /** aide affichée sous le libellé (optionnel) */
  help?: string
}

/** Réglage à choisir dans une liste (ex. la pièce 3D, commune à tous les jeux : cf. back-app Room::settingsSchema). */
export interface ChoiceSettingRule {
  label: string
  type: 'choice'
  options: { value: string; label: string }[]
  default: string
  help?: string
}

export type SettingRule = NumberSettingRule | ChoiceSettingRule

/**
 * Salon d'attente (lobby), commun à tous les jeux, et identité du joueur dans la room
 * (roomId, myId, isHost) — réutilisée par les tables de jeu une fois la partie lancée.
 */
export const useLobbyStore = defineStore('lobby', {
  state: () => ({
    // jeu du salon (slug, ex. 'tarot_africain') et nombre de joueurs requis pour lancer
    gameSlug: '',
    minPlayers: 2,
    roomId: '',
    roomCode: '',
    players: [] as any[],
    // IA du salon, tenues par le serveur (LobbyBotsChanged) : comptent dans les places
    bots: [] as LobbyBot[],
    myId: null as number | string | null,
    isHost: false,
    isPublic: false,
    isInLobby: false,
    status: 'waiting' as 'waiting' | 'ready' | 'starting',
    // réglages de la partie choisis par l'hôte (ex. { lives: 10 }) et réglages possibles du jeu
    settings: {} as Record<string, SettingValue>,
    settingsSchema: {} as Record<string, SettingRule>,
  }),

  actions: {
    bindEvents(roomId: string) {
      echo.leave(`lobby.${roomId}`)

      echo.join(`lobby.${roomId}`)
        .here((users: any[]) => {
          console.log('Utilisateurs connectés au salon :', users)

          this.players = users.map(u => ({
            id: u.id,
            firstname: u.firstname,
            lastname: u.lastname,
            title: u.title ?? null,
            pivot: { is_host: u.isHost }
          }))

          this.checkStatus()
        })

        .joining((user: any) => {
          console.log(`${user.firstname} vient d'entrer dans le salon.`)

          const alreadyExists = this.players.some(p => p.id === user.id)
          if (!alreadyExists) {
            this.players.push({
              id: user.id,
              firstname: user.firstname,
              lastname: user.lastname,
              title: user.title ?? null,
              pivot: { is_host: user.isHost }
            })
            toast.success(`${user.firstname} a rejoint le salon !`)
          }

          this.checkStatus()
        })

        .leaving((user: any) => {
          console.log(`${user.firstname} a quitté le salon.`)
          this.players = this.players.filter(p => p.id !== user.id)

          // L'hôte quitte le canal : soit la partie démarre (il file vers la table), soit il a
          // fermé le salon. On ne devine plus (déduire « salon fermé » du départ présence éjectait
          // à tort les joueurs qui avaient juste manqué GameStarted) : on déclenche une
          // réconciliation serveur, qui route chacun au bon endroit — table si la partie est
          // lancée, sortie seulement si le salon a réellement disparu.
          if (user.isHost) {
            reconcileLocation()
            return
          }

          if (kickedIds.delete(user.id)) return this.checkStatus()
          toast.info(`${user.firstname} a quitté le salon.`)
          this.checkStatus()
        })

        .listen('.RoomSettingsUpdated', (data: { settings: Record<string, SettingValue> }) => {
          this.settings = { ...data.settings }
        })

        .listen('.PlayerKicked', (data: { userId: number }) => {
          if (data.userId === this.myId) {
            toast.error("L'hôte t'a retiré du salon.")
            const slug = this.gameSlug
            echo.leave(`lobby.${this.roomId}`)
            this.$reset()
            router.push(slug ? gamePath(slug) : '/')
            return
          }
          kickedIds.add(data.userId)
          const kicked = this.players.find(p => p.id === data.userId)
          this.players = this.players.filter(p => p.id !== data.userId)
          if (kicked) toast.info(`${kicked.firstname} a été retiré du salon.`)
          this.checkStatus()
        })

        .listen('.LobbyBotsChanged', (data: { bots: LobbyBot[] }) => {
          this.setBots(data.bots)
        })

        .listen('.GameStarted', () => {
          this.status = 'starting'
          toast.warning("La partie commence, préparez-vous !")
          // routage instantané ; à défaut, le battement de useRoomLocation prend le relais
          reconcileLocation()
        })
    },

    setBots(bots: LobbyBot[]) {
      this.bots = bots.map(b => ({ id: b.id, firstname: b.firstname }))
      this.checkStatus()
    },

    checkStatus() {
      if (this.players.length + this.bots.length >= this.minPlayers) {
        this.status = 'ready'
      } else {
        this.status = 'waiting'
      }
    },

    initRoomData(roomData: any, currentUserId: number | string) {
      this.roomId = roomData.id
      this.roomCode = roomData.code
      this.myId = currentUserId
      this.isPublic = roomData.is_public || false
      this.settings = { ...(roomData.settings ?? {}) }
      this.settingsSchema = roomData.settingsSchema ?? {}
      this.isInLobby = true
      this.bots = (roomData.players ?? []).filter((p: any) => p.is_bot)
        .map((p: any) => ({ id: p.id, firstname: p.firstname }))

      const me = roomData.players?.find((p: any) => p.id === currentUserId)
      this.isHost = me?.pivot?.is_host || false

      this.bindEvents(roomData.id)
    }
  }
})
