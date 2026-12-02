<script setup lang="ts">
/**
 * Écran de partie du Tarot Africain, en 2D ou en 3D selon la préférence du joueur
 * (« Mon Compte » ou rouage → Préférences : la table bascule aussitôt, l'état vient du store).
 *
 * Les deux vues lisent le même état (adaptateur store → GameState) et envoient les mêmes actions
 * au backend : un joueur 2D et un joueur 3D jouent donc la même partie. Le HUD est commun.
 */
import { computed, onMounted, onUnmounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import TarotTable3D from '../3d/components/TarotTable3D.vue'
import TarotTable2D from '../2d/TarotTable2D.vue'
import TarotHud from '../3d/components/TarotHud.vue'
import VLoader from '@/components/VLoader.vue'
import { useTarotStoreGame } from '../3d/game/useStoreBridge'
import { useViewPreference } from '@/composables/useViewPreference'
import GameSettings from '@/core/table/GameSettings.vue'
import type { TableFact, TablePlayer } from '@/core/table/types'
import { usePlayerSettings, vibrate } from '@/core/settings/usePlayerSettings'

const route = useRoute()
const router = useRouter()
// Vue 2D / 3D : modifiable en cours de partie depuis le rouage
const { mode } = useViewPreference()
const settings = usePlayerSettings()
const roomCode = route.params.gameId as string

// Jeu réel (store Pinia + vrai backend via Reverb) exposé au format GameState
const game = useTarotStoreGame()
const { state, canPlay } = game

function onPlay(id: string) {
  game.playCard(state.me, id)
}

// En 2D, on ne pilote pas de regard : on le signale pour que notre avatar
// garde son comportement automatique chez les joueurs en 3D.
watch(mode, (m) => game.lookSync.setActive(m === '3d'), { immediate: true })

// Vibration quand la main passe au joueur local (rouage → Préférences → Vibrations)
const myTurn = computed(() =>
  state.current === state.me && ['betting', 'playing', 'excuse'].includes(state.phase))
watch(myTurn, (now, before) => { if (now && !before) vibrate() })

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
    isMe: i === state.me,
    isHost: p.isHost,
    away: p.away,
    eliminated: p.eliminated,
    detail: `${p.lives} ♥`,
  })),
)

// Quitter la partie (rouage → Partie) : l'IA prend le relais (plaque → icône robot chez les autres),
// mais la partie reste reprenable depuis le menu principal.
function onQuit() {
  game.leave()
  router.push({ name: 'home' })
}

// Fermeture de l'onglet/fenêtre (ou reload) → on signale "away" de façon fiable.
// (Quitter depuis le rouage, lui, passe par onQuit → game.leave().)
function onLeaveWindow() {
  game.leaveBeacon()
}

// Le :gameId de la route est le CODE de la room (cf. Lobby).
onMounted(() => {
  game.init(roomCode)
  window.addEventListener('pagehide', onLeaveWindow)
  window.addEventListener('beforeunload', onLeaveWindow)
})

onUnmounted(() => {
  game.dispose()
  window.removeEventListener('pagehide', onLeaveWindow)
  window.removeEventListener('beforeunload', onLeaveWindow)
})
</script>

<template>
  <div class="game-wrapper" :class="`mode-${mode}`">
    <template v-if="state.players.length">
      <!-- :key → changer la qualité recrée la scène 3D -->
      <TarotTable3D v-if="mode === '3d'" :key="settings.quality" :quality="settings.quality" :game="state" :can-play="canPlay" :look-sync="game.lookSync" @play="onPlay" />
      <TarotTable2D v-else :game="state" :can-play="canPlay" @play="onPlay" />
      <TarotHud
        :game="state"
        :forbidden-bet="game.forbiddenBet.value"
        @bet="(n: number) => game.placeBet(state.me, n)"
        @excuse="game.chooseExcuse"
        @restart="() => {}"
        :next-loading="game.nextRoundLoading.value"
        @next="game.nextRound"
      />
    </template>

    <GameSettings :room-code="roomCode" :facts="facts" :players="players" @quit="onQuit" />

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
  background: #0d0705;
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
  --hud-panel-bottom: calc(64px + clamp(58px, 11vw, 96px) * 1.46 + 34px);
  --hud-panel-bottom-sm: calc(54px + clamp(58px, 11vw, 96px) * 1.46 + 30px);
}

.game-loader {
  position: absolute;
  inset: 0;
  z-index: 40;
  background: #0d0705;
}
.loader-fade-leave-active { transition: opacity 0.4s ease; }
.loader-fade-leave-to { opacity: 0; }
</style>
