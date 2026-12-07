<script setup lang="ts">
/**
 * Lobby d'une room, commun à tous les jeux (/jeux/:slug/salon/:code) : QR code d'invitation,
 * joueurs connectés, lancement par l'host, puis départ vers la table du jeu (GameModule.playPath).
 */
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import { useLobbyStore } from './useLobbyStore'
import roomsApi from '@/core/api/rooms'
import { gamePath, getGameModule, lobbyPath } from '@/core/games/registry'
import type { GameInfo } from '@/types/game'
import { useAuth } from '@/composables/useAuth'
import { useGuestIdentity } from '@/composables/useGuestIdentity'
import { echo } from '@/api/echo'

import QrcodeVue from 'qrcode.vue'
import DungeonSection from '@/components/DungeonSection.vue'
import ReturnBtn from '@/components/ReturnBtn.vue'
import VButton from '@/components/VButton.vue'
import VSkeleton from '@/components/VSkeleton.vue'
import { TitleBadge } from '@/rewards'
import { useToast } from 'vue-toastification'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ slug: string; code: string }>()

const toast = useToast()
const router = useRouter()
const lobbyStore = useLobbyStore()
const { user } = useAuth()
const { ensureIdentity } = useGuestIdentity()

const roomCodeUrl = props.code
const qrUrl = `${window.location.origin}${lobbyPath(props.slug, roomCodeUrl)}`

// fiche du jeu (nombre de joueurs) ; en attendant, 0 place vide affichée
const game = ref<GameInfo | null>(null)
const maxPlayers = computed(() => game.value?.max_players ?? 0)

// Actions en cours : spinner sur le bouton + verrou contre les clics répétés
const makingPublic = ref(false)
const startingGame = ref(false)

const makeRoomPublic = async () => {
  if (makingPublic.value) return
  if (!lobbyStore.roomId) {
    toast.error("Impossible de rendre public : ID de salon manquant.")
    return
  }
  makingPublic.value = true
  try {
    const response = await roomsApi.makeRoomPublic(lobbyStore.roomId)
    if (response.success) {
      lobbyStore.isPublic = true
      toast.success(`Le salon est désormais public !`)
    } else {
      toast.error("Erreur : " + response.message)
    }
  } finally {
    makingPublic.value = false
  }
}

/* ───────── Réglages de la partie (déclarés par le jeu, ex. nombre de vies) ─────────
   L'hôte ajuste avec − / + ; la valeur s'affiche aussitôt et part au serveur après une courte pause
   (plusieurs clics = un seul envoi). Les autres joueurs la reçoivent en direct (RoomSettingsUpdated). */
const settingEntries = computed(() => Object.entries(lobbyStore.settingsSchema))
// panneau de gauche : invitation ou réglages
const LEFT_TABS = [{ id: 'invite', label: 'Inviter' }, { id: 'settings', label: 'Réglages' }] as const
const leftTab = ref<'invite' | 'settings'>('invite')
let settingsTimer: ReturnType<typeof setTimeout> | undefined
let settingsBeforeEdit: Record<string, number> | null = null

function stepSetting(key: string, delta: number) {
  const rule = lobbyStore.settingsSchema[key]
  if (!rule || !lobbyStore.isHost) return
  const current = lobbyStore.settings[key] ?? rule.default
  const next = Math.min(rule.max, Math.max(rule.min, current + delta))
  if (next === current) return
  settingsBeforeEdit ??= { ...lobbyStore.settings }
  lobbyStore.settings = { ...lobbyStore.settings, [key]: next }
  clearTimeout(settingsTimer)
  settingsTimer = setTimeout(saveSettings, 350)
}

async function saveSettings() {
  const before = settingsBeforeEdit
  settingsBeforeEdit = null
  const res = await roomsApi.updateSettings(lobbyStore.roomId, lobbyStore.settings)
  if (res.success) {
    lobbyStore.settings = { ...res.data.settings }
  } else {
    if (before) lobbyStore.settings = before
    toast.error(res.message || 'Impossible de changer le réglage.')
  }
}

let navigated = false
const goToGame = () => {
  if (navigated) return
  navigated = true
  lobbyStore.status = 'starting'
  stopStartedWatch()
  router.push(getGameModule(props.slug)?.playPath(roomCodeUrl) ?? '/')
}

/* ───────── Filet de secours : la partie a-t-elle été lancée ? ─────────
   Normalement l'event GameStarted arrive par Reverb. On n'interroge l'API que si la WebSocket
   est coupée (event perdu possible) : toutes les 10 s, jamais 2 appels en même temps, en pause
   quand l'onglet est caché. Une vérification immédiate est faite à la reconnexion de la
   WebSocket et au retour sur l'onglet (un event a pu être manqué entre-temps). */
const FALLBACK_POLL_MS = 10_000
let startedPoll: ReturnType<typeof setInterval> | undefined
let checking = false
let watching = false

// connexion Pusher sous-jacente à Echo (état : 'connected', 'connecting', 'unavailable'…)
// eslint-disable-next-line @typescript-eslint/no-explicit-any
const wsConnection = () => (echo.connector as any)?.pusher?.connection
const wsConnected = () => wsConnection()?.state === 'connected'

async function checkStarted() {
  if (checking || navigated) return
  checking = true
  try {
    const res = await roomsApi.getState(roomCodeUrl)
    const status = res.success ? res.data?.room?.status : undefined
    if (status && status !== 'waiting') goToGame()
  } catch {
    // réseau coupé : on réessaiera au prochain passage
  } finally {
    checking = false
  }
}

function stopPoll() {
  if (startedPoll) { clearInterval(startedPoll); startedPoll = undefined }
}

/** Active le polling seulement si la WebSocket est coupée et l'onglet visible. */
function updatePoll() {
  if (!watching || navigated || wsConnected() || document.hidden) return stopPoll()
  if (!startedPoll) startedPoll = setInterval(checkStarted, FALLBACK_POLL_MS)
}

function onWsStateChange({ previous, current }: { previous: string; current: string }) {
  // reconnexion : un GameStarted a pu être émis pendant la coupure
  if (current === 'connected' && previous !== 'connected') checkStarted()
  updatePoll()
}

function onVisibilityChange() {
  if (!document.hidden) checkStarted()
  updatePoll()
}

function startStartedWatch() {
  if (watching) return
  watching = true
  wsConnection()?.bind('state_change', onWsStateChange)
  document.addEventListener('visibilitychange', onVisibilityChange)
  updatePoll()
}

function stopStartedWatch() {
  watching = false
  stopPoll()
  wsConnection()?.unbind('state_change', onWsStateChange)
  document.removeEventListener('visibilitychange', onVisibilityChange)
}

const handleStartGame = async () => {
  if (!lobbyStore.roomId || startingGame.value) return
  startingGame.value = true
  // un réglage encore en attente d'envoi part avant le lancement
  if (settingsTimer && settingsBeforeEdit) { clearTimeout(settingsTimer); await saveSettings() }
  const response = await roomsApi.startGame(lobbyStore.roomId)
  if (response.success) {
    // évite que onUnmounted (host) ne détruise la room qu'on vient de lancer
    lobbyStore.status = 'starting'
    goToGame()
    return // spinner conservé : on part vers la table
  }
  toast.error(response.message || 'Impossible de lancer la partie.')
  startingGame.value = false
}

// Les joueurs non-host sont emmenés vers la table quand l'event GameStarted
// (reçu sur le canal du lobby) fait passer le statut à "starting".
watch(() => lobbyStore.status, (status) => {
  if (status === 'starting') goToGame()
})

async function loadGame() {
  const res = await roomsApi.getGame(props.slug)
  if (!res.success) return
  game.value = res.data
  lobbyStore.minPlayers = res.data.min_players
  lobbyStore.checkStatus()
}

onMounted(async () => {
  lobbyStore.gameSlug = props.slug
  loadGame()
  try {
    // Invité : si on arrive via lien partagé sans être connecté, on demande le prénom.
    if (!(await ensureIdentity())) {
      router.push(gamePath(props.slug))
      return
    }

    const response = await roomsApi.joinRoom(roomCodeUrl)

    if (response.success) {
      const currentUserId = user.value?.id

      if (!currentUserId) {
        console.error("Utilisateur non connecté")
        router.push('/auth')
        return
      }

      lobbyStore.initRoomData(response.data, currentUserId)
      startStartedWatch()
    } else {
      toast.error("Impossible de rejoindre la salle :", response.message)
      router.push(gamePath(props.slug))
    }
  } catch (error) {
    console.error("Erreur au chargement du composant Lobby :", error)
  }
})

onUnmounted(async () => {
  stopStartedWatch()
  if (lobbyStore.isHost && lobbyStore.status !== 'starting') {
    try {
      console.log("L'host quitte le lobby, fermeture du salon et kick des joueurs...");

      await roomsApi.destroyRoom(lobbyStore.roomId)

      lobbyStore.$reset()
    } catch (error) {
      console.error("Erreur lors de la fermeture du salon :", error)
    }
  }

  echo.leave(`lobby.${lobbyStore.roomId}`)
  lobbyStore.isInLobby = false
})
</script>

<template>
  <!-- <AppNavbar /> -->
  <DungeonSection vignette>
    <div class="flex items-center justify-center px-4 mt-32">
      <div class="grid md:grid-cols-2 gap-8 max-w-4xl w-full items-stretch">

        <div class="bg-black/50 p-8 rounded-xl backdrop-blur-sm flex flex-col items-center text-center gap-6 border border-white/10 relative">
          <!-- Onglets : invitation (code + QR) / réglages de la partie (s'il y en a) -->
          <div v-if="settingEntries.length" class="mt-12 grid w-full grid-cols-2 rounded-lg border border-white/10 bg-black/40 p-1" role="tablist">
            <button v-for="t in LEFT_TABS" :key="t.id" type="button" role="tab"
                    :aria-selected="leftTab === t.id"
                    class="rounded-md py-2 text-xs font-bold uppercase tracking-[0.15em] transition-colors"
                    :class="leftTab === t.id ? 'bg-amber-500/20 text-amber-300 shadow-inner' : 'text-white/50 hover:text-white/80'"
                    @click="leftTab = t.id">{{ t.label }}</button>
          </div>

          <div v-if="leftTab === 'invite' || !settingEntries.length" role="tabpanel"
               class="flex flex-1 flex-col items-center justify-center gap-6" :class="{ 'mt-8': !settingEntries.length }">
            <h2 class="text-2xl font-bold tracking-wider uppercase">
              Code : {{ roomCodeUrl }}
            </h2>
            <div class="p-3 bg-white rounded-lg shadow-xl">
              <QrcodeVue :value="qrUrl" :size="200" />
            </div>
            <p class="text-base font-medium text-gray-200 balance">
              Partagez ce QR code pour inviter vos amis !
            </p>
          </div>

          <div v-else role="tabpanel" class="flex w-full flex-1 flex-col gap-4">
            <p class="text-sm text-white/60">
              {{ lobbyStore.isHost ? 'Règle la partie avant de la lancer.' : "Réglages choisis par l'hôte." }}
            </p>
            <!-- Réglages de la partie : modifiables par l'hôte, visibles par tous -->
            <div class="w-full space-y-2 text-left">
              <div v-for="[key, rule] in settingEntries" :key="key"
                   class="flex items-center justify-between gap-4 rounded-lg border border-white/10 bg-white/5 px-4 py-3">
                <span class="flex items-center gap-1.5 text-sm font-semibold text-white/85">
                  <VIcon v-if="key === 'lives'" name="heart" class="h-4 w-4" color="#ff4d5e" />{{ rule.label }}
                </span>
                <div v-if="lobbyStore.isHost" class="flex items-center gap-2" role="group" :aria-label="rule.label">
                  <button type="button"
                          class="h-8 w-8 rounded-md border border-amber-500/40 bg-amber-500/10 text-lg font-bold leading-none text-amber-300 transition-colors hover:bg-amber-500/25 disabled:cursor-not-allowed disabled:opacity-30"
                          :disabled="(lobbyStore.settings[key] ?? rule.default) <= rule.min"
                          :aria-label="`${rule.label} : moins`" @click="stepSetting(key, -1)">−</button>
                  <span class="w-8 text-center text-lg font-bold tabular-nums text-amber-400" aria-live="polite">
                    {{ lobbyStore.settings[key] ?? rule.default }}
                  </span>
                  <button type="button"
                          class="h-8 w-8 rounded-md border border-amber-500/40 bg-amber-500/10 text-lg font-bold leading-none text-amber-300 transition-colors hover:bg-amber-500/25 disabled:cursor-not-allowed disabled:opacity-30"
                          :disabled="(lobbyStore.settings[key] ?? rule.default) >= rule.max"
                          :aria-label="`${rule.label} : plus`" @click="stepSetting(key, 1)">+</button>
                </div>
                <span v-else class="rounded-full border border-amber-500/30 bg-amber-500/15 px-3 py-0.5 text-sm font-bold tabular-nums text-amber-400">
                  {{ lobbyStore.settings[key] ?? rule.default }}
                </span>
              </div>
            </div>
          </div>

          <ReturnBtn :to="gamePath(slug)" class="absolute left-4 top-4 "/>

          <VButton
            v-if="lobbyStore.isHost"
            @click="makeRoomPublic()"
            :disabled="lobbyStore.isPublic"
            :loading="makingPublic"
            class="absolute right-4 top-4 disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ lobbyStore.isPublic ? 'Déjà publique' : 'Rendre publique' }}
          </VButton>
        </div>

        <div class="bg-black/50 p-8 rounded-xl backdrop-blur-sm flex flex-col gap-4 border border-white/10">
          <div class="flex justify-between items-center mb-2">
            <h2 class="text-2xl font-bold tracking-wider uppercase">Joueurs</h2>
            <span class="bg-amber-500/20 text-sm font-bold px-3 py-1 rounded-full border border-amber-500/30">
              {{ lobbyStore.players.length }} / {{ maxPlayers || '…' }}
            </span>
          </div>

          <div class="space-y-3 flex-1 flex flex-col">
            <div v-for="player in lobbyStore.players" :key="player.id"
              class="flex items-center justify-between p-4 rounded-lg transition-all duration-200"
              :class="user?.id === player.id
                ? 'bg-amber-500/20 border-2 border-amber-500'
                : 'bg-white/10 border border-white/20'">
              <div class="flex min-w-0 items-center gap-3">
                <span class="min-w-0">
                  <span class="block truncate font-semibold" :class="user?.id === player.id ? 'text-amber-400' : 'text-white'">
                    {{ player.firstname }}
                  </span>
                  <TitleBadge :title="player.title" subtle class="block truncate text-[11px] leading-tight text-white/45" />
                </span>

                <span v-if="player.pivot?.is_host" class="text-[10px] bg-white/20 text-white px-2 py-0.5 rounded uppercase font-medium">
                  Host
                </span>
              </div>
            </div>

            <!-- Connexion au salon en cours (on y est toujours une fois connecté) : squelettes -->
            <template v-if="lobbyStore.players.length === 0">
              <div v-for="i in 2" :key="'sk-' + i"
                   class="flex items-center gap-3 p-4 rounded-lg bg-white/5 border border-white/10">
                <VSkeleton class="h-5 w-32" />
                <VSkeleton v-if="i === 1" class="h-4 w-10 rounded" />
              </div>
            </template>

            <!-- (2 = nombre de squelettes affichés tant que la liste est vide) -->
            <div v-for="i in Math.max(0, maxPlayers - (lobbyStore.players.length || 2))" :key="'empty-' + i"
                class="flex items-center justify-center p-4 rounded-lg bg-black/30 border border-dashed border-white/20 text-gray-500 italic text-sm">
              En attente de connexion...
            </div>
          </div>

          <div v-if="lobbyStore.isHost" class="mt-6">
            <VButton @click="handleStartGame" :loading="startingGame" class="w-full">
              Lancer la partie
            </VButton>
          </div>
        </div>

      </div>
    </div>
  </DungeonSection>
  <!-- <AppFooter /> -->
</template>
