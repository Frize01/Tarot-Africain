<script setup lang="ts">
/**
 * Banc d'essai de la scène 3D (dev uniquement, route /dev/3d) : une partie factice, sans serveur.
 *   ?seats=5        nombre de joueurs (2 à 5)
 *   ?phase=playing  phase de jeu affichée
 *   ?blind=1        manche à 1 carte
 *   ?mode=persos    galerie des personnages (cf. AvatarGallery)
 */
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import TarotTable3D from '@/modules/tarot_africain/3d/components/TarotTable3D.vue'
import AvatarGallery from './AvatarGallery.vue'
import type { GameState, Phase } from '@/modules/tarot_africain/3d/game/types'

const route = useRoute()
const n = Math.min(5, Math.max(2, Number(route.query.seats ?? 5)))
const blind = route.query.blind === '1'
const phase = (route.query.phase as Phase) ?? 'playing'
const per = blind ? 1 : 5
const names = ['Moi', 'Awa', 'Kofi', 'Nala', 'Issa']
const colors = ['#c0392b', '#2980b9', '#27ae60', '#8e44ad', '#d35400']

const game = computed<GameState>(() => ({
  players: names.slice(0, n).map((name, i) => ({
    id: i, name, color: colors[i]!, lives: 3, bet: 1, tricks: i % 2, eliminated: false,
    isHuman: i === 0, away: false,
    hand: i === 0 ? (blind ? ['X0'] : ['3', '9', '14', '18', 'E']) : Array.from({ length: per - (i < 3 ? 1 : 0) }, (_, k) => blind ? String(4 + i) : `X${i}${k}`),
  })),
  me: 0, round: 1, cardsPerRound: per, dealer: 1, current: 0, phase, blind,
  trick: blind ? [] : [{ player: 1, card: '12', value: 12 }, { player: 2, card: '7', value: 7 }],
  wonPiles: names.slice(0, n).map((_, i) => (i === 3 ? ['2', '5', '11'] : [])),
  lastTrickWinner: null, results: [], winner: null, winners: [], stopped: false, lastRound: false,
  turnEndsAt: 0, maxLives: 3, isHost: true, hostName: 'Moi',
}))
</script>

<template>
  <div class="fixed inset-0 bg-black">
    <AvatarGallery v-if="route.query.mode === 'persos'" />
    <TarotTable3D v-else :game="game" :can-play="true" quality="high" />
  </div>
</template>
