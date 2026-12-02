<script setup lang="ts">
/**
 * Écran de partie du Tarot Africain, en 2D ou en 3D selon la préférence du joueur
 * (réglée dans « Mon Compte » ; on ne change pas de vue en cours de partie).
 *
 * Les deux vues lisent le même état (adaptateur store → GameState) et envoient les mêmes actions
 * au backend : un joueur 2D et un joueur 3D jouent donc la même partie. Le HUD est commun.
 */
import { onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import TarotTable3D from '../3d/components/TarotTable3D.vue'
import TarotTable2D from '../2d/TarotTable2D.vue'
import TarotHud from '../3d/components/TarotHud.vue'
import VLoader from '@/components/VLoader.vue'
import { useTarotStoreGame } from '../3d/game/useStoreBridge'
import { useViewPreference } from '@/composables/useViewPreference'

const route = useRoute()
const router = useRouter()
// Vue choisie à l'entrée dans la partie, figée ensuite (pas de bascule en cours de partie)
const mode = useViewPreference().mode.value

// Jeu réel (store Pinia + vrai backend via Reverb) exposé au format GameState
const game = useTarotStoreGame()
const { state, canPlay } = game

function onPlay(id: string) {
  game.playCard(state.me, id)
}

// En 2D, on ne pilote pas de regard : on le signale pour que notre avatar
// garde son comportement automatique chez les joueurs en 3D.
game.lookSync.setActive(mode === '3d')

// Retour au menu : l'IA prend le relais (plaque → icône robot chez les autres),
// mais la partie reste reprenable depuis le menu principal.
function onBack() {
  game.leave()
  router.push({ name: 'home' })
}

// Fermeture de l'onglet/fenêtre (ou reload) → on signale "away" de façon fiable.
// (Le bouton Retour, lui, passe par onBack → game.leave().)
function onLeaveWindow() {
  game.leaveBeacon()
}

// Le :gameId de la route est le CODE de la room (cf. Lobby).
onMounted(() => {
  game.init(route.params.gameId as string)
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
    <button class="game-btn game-back" @click="onBack">← Retour</button>

    <template v-if="state.players.length">
      <TarotTable3D v-if="mode === '3d'" :game="state" :can-play="canPlay" :look-sync="game.lookSync" @play="onPlay" />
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
  --hud-panel-bottom: calc(64px + clamp(58px, 11vw, 96px) * 1.67 + 34px);
  --hud-panel-bottom-sm: calc(54px + clamp(58px, 11vw, 96px) * 1.67 + 30px);
}

.game-btn {
  position: fixed;
  top: max(12px, env(safe-area-inset-top));
  z-index: 50;
  padding: 8px 14px;
  border: none;
  border-radius: 999px;
  background: rgba(13, 7, 5, 0.6);
  color: #fff;
  font-family: 'Poppins', system-ui, sans-serif;
  font-weight: 600;
  font-size: 14px;
  cursor: pointer;
  backdrop-filter: blur(6px);
  -webkit-backdrop-filter: blur(6px);
}
.game-btn:hover { background: rgba(13, 7, 5, 0.85); }
.game-back { left: max(12px, env(safe-area-inset-left)); }

.game-loader {
  position: absolute;
  inset: 0;
  z-index: 40;
  background: #0d0705;
}
.loader-fade-leave-active { transition: opacity 0.4s ease; }
.loader-fade-leave-to { opacity: 0; }

@media (max-width: 820px) {
  .game-btn { padding: 6px 11px; font-size: 12px; }
}
</style>
