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

/* ───────── IA (hôte) : ajoutée à une place vide, retirée d'un clic ───────── */
const seated = computed(() => lobbyStore.players.length + lobbyStore.bots.length)
const botBusy = ref(false)

async function addBot() {
  if (botBusy.value) return
  botBusy.value = true
  try {
    const res = await roomsApi.addBot(lobbyStore.roomId)
    if (res.success) lobbyStore.setBots(res.data.bots)
    else toast.error(res.message || "Impossible d'ajouter une IA.")
  } finally {
    botBusy.value = false
  }
}

async function kickPlayer(id: number, name: string) {
  if (botBusy.value) return
  botBusy.value = true
  try {
    const res = await roomsApi.kickPlayer(lobbyStore.roomId, id)
    if (!res.success) toast.error(res.message || `Impossible de retirer ${name}.`)
    // la liste se met à jour par l'event PlayerKicked (pour tout le salon, hôte compris)
  } finally {
    botBusy.value = false
  }
}

async function removeBot(id: number) {
  if (botBusy.value) return
  botBusy.value = true
  try {
    const res = await roomsApi.removeBot(lobbyStore.roomId, id)
    if (res.success) lobbyStore.setBots(res.data.bots)
    else toast.error(res.message || "Impossible de retirer l'IA.")
  } finally {
    botBusy.value = false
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
  <DungeonSection>
    <div class="flex items-center justify-center px-4 mt-24 mb-10 sm:mt-32 sm:mb-16">
      <div class="grid md:grid-cols-2 gap-8 max-w-4xl w-full items-stretch">

        <!-- Invitation / réglages -->
        <div class="cst-panel overflow-hidden backdrop-blur-md flex flex-col">
          <div class="px-5 py-3 border-b border-gold-300/15 flex items-center justify-between gap-3">
            <RouterLink :to="gamePath(slug)" class="v-btn !h-9 !text-xs uppercase tracking-wider bg-transparent hover:bg-gold-300/10 border border-gold-300/40 text-gold-200">
              <VIcon name="chevron-left" /> Retour
            </RouterLink>
            <VButton
              v-if="lobbyStore.isHost"
              @click="makeRoomPublic()"
              :disabled="lobbyStore.isPublic"
              :loading="makingPublic"
              class="!h-9 !px-4 !text-xs uppercase tracking-wider bg-transparent hover:bg-gold-300/10 border border-gold-300/40 text-gold-200 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {{ lobbyStore.isPublic ? 'Déjà publique' : 'Rendre publique' }}
            </VButton>
          </div>

          <div class="flex flex-1 flex-col items-center gap-6 p-6 text-center">
            <!-- Onglets : invitation (code + QR) / réglages de la partie (s'il y en a) -->
            <div v-if="settingEntries.length" class="grid w-full grid-cols-2 rounded-lg border border-gold-300/20 bg-ink-975/50 p-1" role="tablist">
              <button v-for="t in LEFT_TABS" :key="t.id" type="button" role="tab"
                      :aria-selected="leftTab === t.id"
                      class="rounded-md py-2 text-xs font-bold uppercase tracking-[0.15em] transition-colors"
                      :class="leftTab === t.id ? 'bg-gold-300/15 text-gold-200 shadow-inner' : 'text-parchment-50/50 hover:text-parchment-50/80'"
                      @click="leftTab = t.id">{{ t.label }}</button>
            </div>

            <div v-if="leftTab === 'invite' || !settingEntries.length" role="tabpanel"
                 class="flex flex-1 flex-col items-center justify-center gap-5">
              <div>
                <p class="text-[10px] font-bold uppercase tracking-[0.3em] text-gold-300/70">Code du salon</p>
                <p class="mt-1 font-luckiest text-4xl tracking-[0.2em] text-parchment-50 [text-shadow:0_3px_0_var(--color-ink-975)]">
                  {{ roomCodeUrl }}
                </p>
              </div>
              <div class="rounded-lg border-2 border-gold-300/60 bg-white p-3 shadow-xl">
                <QrcodeVue :value="qrUrl" :size="200" />
              </div>
              <p class="text-sm italic text-parchment-50/75 balance">
                Partagez ce QR code pour inviter vos amis !
              </p>
            </div>

            <div v-else role="tabpanel" class="flex w-full flex-1 flex-col gap-4">
              <p class="text-sm italic text-parchment-50/60">
                {{ lobbyStore.isHost ? 'Règle la partie avant de la lancer.' : "Réglages choisis par l'hôte." }}
              </p>
              <!-- Réglages de la partie : modifiables par l'hôte, visibles par tous -->
              <div class="w-full space-y-2 text-left">
                <div v-for="[key, rule] in settingEntries" :key="key"
                     class="flex items-center justify-between gap-4 rounded-lg border border-gold-300/10 bg-gold-300/[0.03] px-4 py-3">
                  <span class="flex items-center gap-1.5 text-sm font-semibold text-parchment-50/85">
                    <VIcon v-if="key === 'lives'" name="heart" class="h-4 w-4" />{{ rule.label }}
                  </span>
                  <div v-if="lobbyStore.isHost" class="flex items-center gap-2" role="group" :aria-label="rule.label">
                    <button type="button"
                            class="h-8 w-8 rounded-md border border-gold-300/40 bg-transparent text-lg font-bold leading-none text-gold-200 transition-colors hover:bg-gold-300/10 disabled:cursor-not-allowed disabled:opacity-30"
                            :disabled="(lobbyStore.settings[key] ?? rule.default) <= rule.min"
                            :aria-label="`${rule.label} : moins`" @click="stepSetting(key, -1)">−</button>
                    <span class="w-8 text-center text-lg font-bold tabular-nums text-gold-200" aria-live="polite">
                      {{ lobbyStore.settings[key] ?? rule.default }}
                    </span>
                    <button type="button"
                            class="h-8 w-8 rounded-md border border-gold-300/40 bg-transparent text-lg font-bold leading-none text-gold-200 transition-colors hover:bg-gold-300/10 disabled:cursor-not-allowed disabled:opacity-30"
                            :disabled="(lobbyStore.settings[key] ?? rule.default) >= rule.max"
                            :aria-label="`${rule.label} : plus`" @click="stepSetting(key, 1)">+</button>
                  </div>
                  <span v-else class="rounded-full border border-gold-300/30 bg-gold-300/10 px-3 py-0.5 text-sm font-bold tabular-nums text-gold-200">
                    {{ lobbyStore.settings[key] ?? rule.default }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Joueurs -->
        <div class="cst-panel overflow-hidden backdrop-blur-md flex flex-col">
          <div class="px-5 py-3 border-b border-gold-300/15 flex justify-between items-center min-h-[3.75rem]">
            <h3 class="font-luckiest text-gold-300 text-[16px] tracking-[0.3em] uppercase">Joueurs</h3>
            <span class="rounded-full border border-gold-300/30 bg-gold-300/10 px-3 py-0.5 text-sm font-bold tabular-nums text-gold-200">
              {{ seated }} / {{ maxPlayers || '…' }}
            </span>
          </div>

          <div class="flex flex-1 flex-col gap-2 p-4">
            <div v-for="player in lobbyStore.players" :key="player.id"
              class="flex items-center justify-between px-4 py-3 rounded-lg border transition-all duration-200"
              :class="user?.id === player.id
                ? 'border-gold-300/60 bg-gold-300/10'
                : 'border-gold-300/10 bg-gold-300/[0.03]'">
              <div class="flex min-w-0 items-center gap-3">
                <span class="min-w-0">
                  <span class="block truncate font-semibold" :class="user?.id === player.id ? 'text-gold-200' : 'text-parchment-50/90'">
                    {{ player.firstname }}
                  </span>
                  <TitleBadge :title="player.title" subtle class="block truncate text-[11px] leading-tight text-parchment-50/45" />
                </span>
              </div>
              <span v-if="player.pivot?.is_host" class="shrink-0 rounded-full border border-gold-300/40 bg-gold-300/10 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-gold-200">
                Hôte
              </span>
              <!-- hôte : expulser ce joueur -->
              <button v-else-if="lobbyStore.isHost" type="button" :disabled="botBusy"
                      class="grid h-7 w-7 shrink-0 place-items-center rounded-md text-parchment-50/45 transition-colors hover:bg-ruby-500/15 hover:text-ruby-300 disabled:opacity-40"
                      :aria-label="`Retirer ${player.firstname} du salon`" :title="`Retirer ${player.firstname}`"
                      @click="kickPlayer(player.id, player.firstname)">
                <VIcon name="close" class="h-3.5 w-3.5" />
              </button>
            </div>

            <!-- IA ajoutées par l'hôte -->
            <div v-for="bot in lobbyStore.bots" :key="'bot-' + bot.id"
              class="flex items-center justify-between gap-3 px-4 py-3 rounded-lg border border-gold-300/10 bg-gold-300/[0.03]">
              <span class="flex min-w-0 items-center gap-2 font-semibold text-parchment-50/90">
                <VIcon name="robot" class="h-4 w-4 shrink-0 text-gold-300/70" />
                <span class="truncate">{{ bot.firstname }}</span>
              </span>
              <span class="flex shrink-0 items-center gap-2">
                <span class="rounded-full border border-gold-300/25 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-parchment-50/55">IA</span>
                <button v-if="lobbyStore.isHost" type="button" :disabled="botBusy"
                        class="grid h-7 w-7 place-items-center rounded-md text-parchment-50/45 transition-colors hover:bg-ruby-500/15 hover:text-ruby-300 disabled:opacity-40"
                        :aria-label="`Retirer l'IA ${bot.firstname}`" :title="`Retirer ${bot.firstname}`"
                        @click="removeBot(bot.id)">
                  <VIcon name="close" class="h-3.5 w-3.5" />
                </button>
              </span>
            </div>

            <!-- Connexion au salon en cours (on y est toujours une fois connecté) : squelettes -->
            <template v-if="lobbyStore.players.length === 0">
              <div v-for="i in 2" :key="'sk-' + i"
                   class="flex items-center gap-3 px-4 py-3 rounded-lg border border-gold-300/10 bg-gold-300/[0.03]">
                <VSkeleton class="h-5 w-32" />
                <VSkeleton v-if="i === 1" class="h-4 w-10 rounded" />
              </div>
            </template>

            <!-- (2 = nombre de squelettes affichés tant que la liste est vide) -->
            <div v-for="i in Math.max(0, maxPlayers - (lobbyStore.players.length || 2) - lobbyStore.bots.length)" :key="'empty-' + i"
                class="relative flex items-center justify-center px-4 py-3 rounded-lg border border-dashed border-gold-300/20 text-parchment-50/35 italic text-sm">
              En attente de connexion...
              <!-- hôte : remplir cette place avec une IA -->
              <button v-if="lobbyStore.isHost && lobbyStore.players.length" type="button" :disabled="botBusy"
                      class="absolute right-2 top-1/2 flex -translate-y-1/2 items-center gap-1 rounded-md border border-gold-300/30 px-2 py-1 text-[10px] font-bold not-italic uppercase tracking-wider text-gold-200/80 transition-colors hover:bg-gold-300/10 hover:text-gold-100 disabled:opacity-40"
                      title="Ajouter une IA à cette place" @click="addBot()">
                <VIcon name="robot" class="h-3.5 w-3.5" />
              </button>
            </div>

            <div v-if="lobbyStore.isHost" class="mt-auto pt-4">
              <VButton @click="handleStartGame" :loading="startingGame"
                       class="w-full !h-11 uppercase tracking-wider bg-gold-300 hover:bg-gold-200 border border-gold-300 text-ink-900">
                Lancer la partie
              </VButton>
            </div>
          </div>
        </div>

      </div>
    </div>
  </DungeonSection>
  <!-- <AppFooter /> -->
</template>
