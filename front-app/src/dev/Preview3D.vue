<script setup lang="ts">
/**
 * Banc d'essai de la scène 3D (dev uniquement, route /dev/3d) : une partie factice, sans serveur.
 *   ?seats=5        nombre de joueurs (2 à 5)
 *   ?phase=playing  phase de jeu affichée
 *   ?blind=1        manche à 1 carte
 *   ?mode=persos    galerie des personnages (cf. AvatarGallery)
 *   ?bilan          popup de fin de partie, avec un bilan inventé (rien n'est envoyé au serveur) ;
 *                   « Rejouer » tire une nouvelle partie au hasard. ?vies=5 : vies au départ ;
 *                   ?succes=2 : nombre de succès débloqués (popups), au hasard sinon
 *   (sans ?bilan)   tableau de partie : maintenir Tab ou bouton sous le coin haut gauche, 6 manches inventées
 */
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import TarotTable3D from '@/modules/tarot_africain/3d/components/TarotTable3D.vue'
import TarotHud from '@/modules/tarot_africain/3d/components/TarotHud.vue'
import TarotGameSummary from '@/modules/tarot_africain/components/TarotGameSummary.vue'
import TarotScoreboard from '@/modules/tarot_africain/components/TarotScoreboard.vue'
import { randomTarotSummary } from './fakeTarotSummary'
import AvatarGallery from './AvatarGallery.vue'
import type { GameState, Phase } from '@/modules/tarot_africain/3d/game/types'

const route = useRoute()
const router = useRouter()
const n = Math.min(5, Math.max(2, Number(route.query.seats ?? 5)))
const blind = route.query.blind === '1'
const phase = (route.query.phase as Phase) ?? 'playing'
const per = blind ? 1 : 5
const names = ['Moi', 'Awa', 'Kofi', 'Nala', 'Issa']
const colors = ['#c0392b', '#2980b9', '#27ae60', '#8e44ad', '#d35400']

/* bilan de fin de partie inventé (?bilan) : ids '1'…'n', « Moi » = '1' */
const showSummary = route.query.bilan !== undefined
const startLives = Math.min(20, Math.max(1, Number(route.query.vies ?? 5)))
const unlocked = route.query.succes !== undefined ? Number(route.query.succes) : undefined
const fake = () => randomTarotSummary({ names: names.slice(0, n), lives: startLives, unlocked })
const summary = ref(fake())
const summaryKey = ref(0)
function reroll() {
  summary.value = fake()
  summaryKey.value++
}
const summaryColors = Object.fromEntries(names.slice(0, n).map((_, i) => [String(i + 1), colors[i]!]))

/* 6 manches inventées pour le tableau de partie (pari tenu ou raté selon le siège) */
const fakeHistory = Array.from({ length: 6 }, (_, k) => names.slice(0, n).map((_, i) => {
  const bet = (i + k) % 3
  const miss = (i * 7 + k * 3) % 5 === 0
  return { player: i, bet, tricks: miss ? bet + 1 : bet, lost: miss ? 1 : 0, lives: 3 }
}))

const game = computed<GameState>(() => ({
  players: names.slice(0, n).map((name, i) => ({
    id: i, name, color: colors[i]!, lives: showSummary ? summary.value.players.find((p) => p.id === String(i + 1))!.final : 3, bet: 1, tricks: i % 2, eliminated: false,
    isHuman: i === 0, away: false,
    hand: i === 0 ? (blind ? ['X0'] : ['3', '9', '14', '18', 'E']) : Array.from({ length: per - (i < 3 ? 1 : 0) }, (_, k) => blind ? String(4 + i) : `X${i}${k}`),
  })),
  me: 0, round: showSummary ? summary.value.rounds : 1, cardsPerRound: per, dealer: 1, current: 0,
  phase: showSummary ? 'gameOver' : phase, blind,
  trick: blind ? [] : [{ player: 1, card: '12', value: 12 }, { player: 2, card: '7', value: 7 }],
  wonPiles: names.slice(0, n).map((_, i) => (i === 3 ? ['2', '5', '11'] : [])),
  lastTrickWinner: null, results: [], winner: null, stopped: false, lastRound: false,
  winners: showSummary ? summary.value.players.filter((p) => p.isWinner).map((p) => Number(p.id) - 1) : [],
  turnEndsAt: 0, maxLives: showSummary ? startLives : 3, isHost: true, hostName: 'Moi',
  simultaneous: false, iCommitted: false,
  history: showSummary ? [] : fakeHistory, startedAt: Date.now() - 754_000,
}))
</script>

<template>
  <div class="fixed inset-0 bg-black">
    <AvatarGallery v-if="route.query.mode === 'persos'" />
    <TarotTable3D v-else :game="game" :can-play="true" quality="high" />
    <TarotHud
      v-if="showSummary" :game="game" :forbidden-bet="null"
      @restart="reroll" @quit="router.push('/')"
    >
      <template #game-over="{ title, stopped }">
        <TarotGameSummary :key="summaryKey" room-id="dev" :preview="summary" :colors="summaryColors" my-id="1" :title="title" :stopped="stopped" />
      </template>
    </TarotHud>
    <TarotScoreboard v-if="!showSummary && route.query.mode !== 'persos'" :game="game" />
  </div>
</template>
