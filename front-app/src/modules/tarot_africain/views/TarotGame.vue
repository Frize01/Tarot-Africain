<script setup lang="ts">
/**
 * Écran de partie du Tarot Africain, en 2D ou en 3D selon la préférence du joueur
 * (« Mon Compte » ou rouage → Préférences : la table bascule aussitôt, l'état vient du store).
 *
 * Les deux vues lisent le même état (adaptateur store → GameState) et envoient les mêmes actions
 * au backend : un joueur 2D et un joueur 3D jouent donc la même partie. Le HUD est commun.
 */
import { computed, defineAsyncComponent, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import TarotTable2D from '../2d/TarotTable2D.vue'
import TarotHud from '../3d/components/TarotHud.vue'
import VLoader from '@/components/VLoader.vue'
import TarotGameSummary from '../components/TarotGameSummary.vue'
import TarotScoreboard from '../components/TarotScoreboard.vue'
import { useTarotStoreGame } from '../3d/game/useStoreBridge'
import { useViewPreference } from '@/composables/useViewPreference'
import GameSettings from '@/core/table/GameSettings.vue'
import VotePopup from '@/core/table/VotePopup.vue'
import PauseOverlay from '@/core/table/PauseOverlay.vue'
import { useToast } from 'vue-toastification'
import type { TableFact, TablePlayer } from '@/core/table/types'
import { useTableVote } from '@/core/table/useTableVote'
import { useRematch } from '@/core/table/useRematch'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { useGameStore } from '../stores/useGameStore'
import { usePlayerSettings, vibrate } from '@/core/settings/usePlayerSettings'
import { preloadSfx, sfx } from '@/core/audio/sfx'
import { startAmbiance, stopAmbiance } from '@/core/audio/ambiance'

// chargée à la demande : un joueur en 2D ne télécharge pas three.js
const TarotTable3D = defineAsyncComponent(() => import('../3d/components/TarotTable3D.vue'))

const route = useRoute()
const router = useRouter()
// Vue 2D / 3D : modifiable en cours de partie depuis le rouage
const { mode } = useViewPreference()
const settings = usePlayerSettings()
const roomCode = route.params.gameId as string

// Jeu réel (store Pinia + vrai backend via Reverb) exposé au format GameState
const game = useTarotStoreGame()
const { state, canPlay } = game
const lobby = useLobbyStore()
const store = useGameStore()

function onPlay(id: string) {
  game.playCard(state.me, id)
}

// En 2D, on ne pilote pas de regard : on le signale pour que notre avatar
// garde son comportement automatique chez les joueurs en 3D.
watch(mode, (m) => game.lookSync.setActive(m === '3d'), { immediate: true })

// Vibration quand la main passe au joueur local (rouage → Préférences → Vibrations)
const myTurn = computed(() => !state.spectating &&
  (state.simultaneous && state.phase === 'playing'
    ? !state.iCommitted
    : state.current === state.me) && ['betting', 'playing', 'excuse'].includes(state.phase))
watch(myTurn, (now, before) => { if (now && !before) vibrate() }) // pas de son : jugé de trop

// Minuteur de mon tour : un tic par seconde sur les 5 dernières
let tickTimer = 0
let lastTick = -1
watch(myTurn, (now) => {
  window.clearInterval(tickTimer)
  lastTick = -1
  if (!now) return
  tickTimer = window.setInterval(() => {
    if (!state.turnEndsAt) return // 0 aussi en pause
    const left = Math.ceil((state.turnEndsAt - Date.now()) / 1000)
    if (left >= 1 && left <= 5 && left !== lastTick) { lastTick = left; sfx('tick') }
  }, 200)
})

/* ---------- Rouage → onglet Partie ---------- */
const facts = computed<TableFact[]>(() => [
  { label: 'Manche', value: state.round },
  { label: 'Cartes par joueur', value: state.cardsPerRound || '—' },
])
const players = computed<TablePlayer[]>(() =>
  state.players.map((p, i) => ({
    id: i,
    name: p.name,
    color: p.color,
    userId: p.userId,
    isMe: i === state.me,
    isHost: p.isHost,
    away: p.away,
    eliminated: p.eliminated,
    abandoned: p.abandoned,
    isBot: p.isBot,
    detail: String(p.lives),
    detailIcon: 'heart',
  })),
)

/* ---------- Bilan de fin de partie : couleur de chaque joueur (par id utilisateur) ---------- */
const summaryColors = computed(() =>
  Object.fromEntries(state.players.filter((p) => p.userId).map((p) => [String(p.userId), p.color])))

/* ---------- Votes (arrêter la partie, passer un absent en IA) et abandon ---------- */
const votes = useTableVote({ roomId: () => String(lobby.roomId ?? ''), initial: () => store.vote })
// « Rejouer » : revanche commune (premier clic = nouveau salon, les suivants le rejoignent)
const rematch = useRematch({ roomId: () => String(lobby.roomId ?? ''), slug: () => 'tarot_africain', over: () => state.phase === 'gameOver' })
const myUserId = computed(() => String(lobby.myId ?? ''))
// arrêt adopté pendant la manche : elle devient la dernière
watch(() => votes.vote.value?.status, (status) => {
  if (status === 'passed' && votes.vote.value?.type === 'stop') store.lastRound = true
})

// Abandon définitif (≠ quitter) : éliminé, la partie n'est plus reprenable
async function onAbandon() {
  if (await game.abandon()) router.push({ name: 'home' })
}

// Quitter la partie (rouage → Partie) : l'IA prend le relais (plaque → icône robot chez les autres),
// mais la partie reste reprenable depuis le menu principal.
function onQuit() {
  game.leave()
  router.push({ name: 'home' })
}

/* ---------- Pause (hôte) : tout est gelé, la partie reste reprenable même si tout le monde part ---------- */
const toast = useToast()
const pauseBusy = ref(false)
const gameRunning = computed(() => !['idle', 'dealing', 'gameOver'].includes(state.phase))
const canPause = computed(() => !!lobby.isHost && (gameRunning.value || !!store.pausedAt))
async function setPaused(paused: boolean) {
  if (pauseBusy.value) return
  pauseBusy.value = true
  const error = await store.setPaused(paused)
  pauseBusy.value = false
  if (error) toast.error(error)
}

// Fermeture de l'onglet/fenêtre (ou reload) → on signale "away" de façon fiable.
// (Quitter depuis le rouage, lui, passe par onQuit → game.leave().)
function onLeaveWindow() {
  game.leaveBeacon()
}

// Le :gameId de la route est le CODE de la room (cf. Lobby).
// ambiance de la pièce choisie dans le lobby (2D comme 3D)
watch(() => lobby.settings.room, (room) => { void startAmbiance(String(room ?? '')) })

onMounted(() => {
  void preloadSfx()
  void startAmbiance(String(lobby.settings.room ?? ''))
  game.init(roomCode)
  window.addEventListener('pagehide', onLeaveWindow)
  window.addEventListener('beforeunload', onLeaveWindow)
})

onUnmounted(() => {
  window.clearInterval(tickTimer)
  stopAmbiance()
  game.dispose()
  window.removeEventListener('pagehide', onLeaveWindow)
  window.removeEventListener('beforeunload', onLeaveWindow)
})
</script>

<template>
  <div class="game-wrapper" :class="`mode-${mode}`">
    <template v-if="state.players.length">
      <!-- :key → changer la qualité recrée la scène 3D -->
      <TarotTable3D v-if="mode === '3d'" :key="`${settings.quality}-${lobby.settings.room}`" :quality="settings.quality" :room="String(lobby.settings.room ?? '')" :game="state" :can-play="canPlay" :look-sync="game.lookSync" @play="onPlay" @spectate="game.spectate" />
      <!-- 2D : clic droit = joueur suivant en mode spectateur (comme en 3D) -->
      <TarotTable2D v-else :room="String(lobby.settings.room ?? '')" :game="state" :can-play="canPlay" @play="onPlay" @contextmenu.prevent="(e: MouseEvent) => state.spectating && game.spectate(e.shiftKey ? -1 : 1)" />
      <TarotHud
        :game="state"
        :forbidden-bet="game.forbiddenBet.value"
        @bet="(n: number) => game.placeBet(state.me, n)"
        @excuse="game.chooseExcuse"
        :can-cancel-excuse="game.canCancelExcuse.value"
        @cancel-excuse="game.cancelExcuse"
        :rematch="rematch.rematch.value" :rematch-busy="rematch.busy.value"
        @restart="rematch.join"
        @quit="router.push({ name: 'home' })"
        :next-loading="game.nextRoundLoading.value"
        @next="game.nextRound"
        @spectate="game.spectate"
      >
        <template v-if="lobby.roomId" #game-over="{ title, stopped }">
          <TarotGameSummary :room-id="String(lobby.roomId)" :colors="summaryColors" :my-id="myUserId" :title="title" :stopped="stopped" />
        </template>
      </TarotHud>
      <!-- Tableau de la partie : Tab maintenu ou bouton sous le rouage (pas pendant le bilan ni la pause) -->
      <TarotScoreboard :game="state" :enabled="state.phase !== 'gameOver' && !store.pausedAt" />
    </template>

    <Transition name="loader-fade">
      <PauseOverlay
        v-if="store.pausedAt && state.players.length"
        :paused-at="store.pausedAt" :is-host="!!lobby.isHost" :host-name="state.hostName" :busy="pauseBusy"
        @resume="setPaused(false)" @quit="onQuit"
      />
    </Transition>

    <VotePopup :vote="votes.vote.value" :ends-at="votes.endsAt.value" :my-id="myUserId" :busy="votes.busy.value" @cast="votes.cast" />

    <GameSettings
      :room-code="roomCode" :facts="facts" :players="players" :vote-pending="votes.pending.value"
      :stop-scheduled="state.lastRound" :can-pause="canPause" :paused="!!store.pausedAt"
      @quit="onQuit" @pause="setPaused" @abandon="onAbandon" @vote="votes.propose"
    />

    <!-- Récupération de la partie auprès de l'API -->
    <Transition name="loader-fade">
      <VLoader v-if="!state.players.length" class="game-loader" label="Préparation de la table…" />
    </Transition>
  </div>
</template>

<style scoped>
.game-wrapper {
  position: fixed;
  inset: 0;
  overflow: hidden;
  background: var(--color-ink-975);
  /* Écran de jeu : pas de sélection de texte ni de bulle « copier » au clic maintenu
     (flèches pour tourner, cartes, HUD), ni de flash gris au toucher sur mobile */
  -webkit-user-select: none;
  user-select: none;
  -webkit-touch-callout: none;
  -webkit-tap-highlight-color: transparent;
}

/* En 2D, le panneau d'annonce / d'Excuse du HUD passe au-dessus de la main
   (mêmes tailles que TarotTable2D : barre du joueur + hauteur d'une carte). */
.mode-2d {
  --hud-panel-bottom: calc(64px + clamp(54px, min(12vw, 14vh), 116px) * 1.46 + 34px);
  --hud-panel-bottom-sm: calc(54px + clamp(54px, min(12vw, 14vh), 116px) * 1.46 + 30px);
}

.game-loader {
  position: absolute;
  inset: 0;
  z-index: 40;
  background: var(--color-ink-975);
}
.loader-fade-leave-active { transition: opacity 0.4s ease; }
.loader-fade-leave-to { opacity: 0; }
</style>
