<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'

import VButton from '@/components/VButton.vue'
import ParallaxLayer from '@/components/ParallaxLayer.vue'
import DungeonSection from '@/components/DungeonSection.vue'
import CardGame from '@/components/CardGame.vue'
import VSkeleton from '@/components/VSkeleton.vue'

import bushCastle from '@/asset/bushCastle.webp'
import only_castle from '@/asset/only_castle.webp'
import only_background from '@/asset/only_background.webp'

import apiMethods from '@/api/appApi'
import { gamePath } from '@/core/games/registry'
import type { GameInfo } from '@/types/game'
import { useActiveGame } from '@/stores/useActiveGame'

const activeGame = useActiveGame()

const games = ref<GameInfo[]>([])
const gamesLoading = ref(true)

const getGames = async () => {
  try {
    const response = await apiMethods.getGames()
    games.value = response.data
  } catch (error) {
    console.error('Erreur lors de la récupération des jeux :', error)
  } finally {
    gamesLoading.value = false
  }
}

const router = useRouter()

onMounted(() => {
  getGames()
  activeGame.verify() // bulle « Partie en cours » : seulement si la partie existe encore
})
</script>

<template>

  <!-- Reprise de partie en cours (générique, tous jeux) -->
  <Transition name="resume-fade">
    <!-- Bulle accrochée sous la navbar (pointe vers la plaque du joueur), cliquable en entier -->
    <div v-if="activeGame.hasActive" role="status" class="resume-bubble group">
      <button
        type="button"
        class="flex items-center gap-4 text-left"
        :aria-label="`Reprendre la partie en cours (${activeGame.current!.gameName})`"
        @click="router.push(activeGame.current!.resumePath)"
      >
        <!-- Sablier + cartes -->
        <svg viewBox="0 0 48 48" class="h-11 w-11 shrink-0" fill="none" stroke="currentColor"
             stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M20 5h22M20 43h22" />
          <path d="M23 5c0 9 8 12 8 19s-8 10-8 19M39 5c0 9-8 12-8 19s8 10 8 19" />
          <path d="M26.5 39.5c1.5-3 4.5-4.5 4.5-6.5 0 2 3 3.5 4.5 6.5z" fill="currentColor" stroke="none" />
          <path d="M27 11h8c-1 2.5-2.5 4-4 5.5-1.5-1.5-3-3-4-5.5z" fill="currentColor" stroke="none" />
          <g transform="rotate(-14 13 27)">
            <rect x="4" y="16" width="15" height="21" rx="2" fill="#1b1310" />
            <path d="M11.5 22.5c-2.5 2.2-4 3.6-4 5.2a2 2 0 0 0 3.4 1.4l-.6 2.4h2.4l-.6-2.4a2 2 0 0 0 3.4-1.4c0-1.6-1.5-3-4-5.2z"
                  fill="currentColor" stroke="none" />
          </g>
        </svg>
        <span class="flex flex-col items-center leading-tight">
          <span class="font-serif text-xl text-[#e0ac62]">{{ activeGame.current!.paused ? 'Partie en pause' : 'Partie en cours' }}</span>
          <span class="mt-1 text-xs font-bold uppercase tracking-[0.15em] text-[#f1d9b0] group-hover:text-white">
            Reprendre
          </span>
        </span>
      </button>
      <button
        type="button"
        class="absolute right-1.5 top-1 px-1 text-xs text-[#e0ac62]/40 transition-colors hover:text-[#e0ac62]"
        aria-label="Ignorer la partie en cours"
        @click="activeGame.clear()"
      >✕</button>
    </div>
  </Transition>

  <main class="bg-black min-h-screen">
    <!-- min-h (et non h fixe) : si la fenêtre est très basse (zoom fort, mobile paysage),
         le héros s'agrandit au lieu de faire déborder le titre sous la navbar -->
    <div class="relative min-h-[100svh] w-full overflow-hidden">

      <ParallaxLayer :speed="0.2" direction="up" class="pointer-events-none absolute inset-0 w-full h-full z-8">
        <img
          :src="only_background"
          alt="Arrière-plan"
          class="w-full h-full object-cover object-bottom"
        />
      </ParallaxLayer>

      <ParallaxLayer :speed="1" direction="up" class="pointer-events-none absolute inset-0 w-full h-full z-10">
        <img
          :src="only_castle"
          alt="Château"
          class="w-full h-full object-cover object-bottom brightness-80"
        />
      </ParallaxLayer>

      <ParallaxLayer :speed="2.8" direction="up" class="pointer-events-none absolute inset-0 w-full h-full z-12">
        <img
          :src="bushCastle"
          alt="Buissons premier plan"
          class="w-full h-full object-cover object-bottom brightness-50"
        />
        <div class="absolute inset-x-0 bottom-0 h-72 bg-gradient-to-b from-transparent to-black" />
        <div class="absolute inset-x-0 top-full h-[30vh] bg-black" />
      </ParallaxLayer>

      <!-- pt = hauteur de la navbar ; pb remonte légèrement le bloc (au lieu d'un -mt qui le faisait passer dessous) -->
      <div
        class="relative z-10 flex min-h-[100svh] w-full items-center justify-start px-4 pb-16 sm:px-8 md:px-16 sm:pb-32"
      >
        <div class="hero-block mx-auto flex flex-col items-center sm:mx-0">
          <h1 class="hero-title font-luckiest text-white text-center sm:text-left">
            Cartes sur Table
          </h1>
          <p class="hero-sub text-white text-center">
            La plateforme de jeu en ligne
          </p>
          <VButton class="hero-cta rounded-lg text-base" @click="router.push(gamePath('tarot_africain'))">
            COMMENCER MAINTENANT
          </VButton>
        </div>
      </div>
    </div>

    <div class="relative z-30 w-full bg-black">
      <DungeonSection top-fade bottom-fade vignette lazy>
        <div class="relative z-10 px-4 py-24 sm:px-8 md:px-16">
          <h2 class="font-luckiest mb-12 mt-12 text-center text-4xl text-white sm:text-5xl">
            Nos Jeux
          </h2>

          <div class="mx-auto grid max-w-5xl grid-cols-1 gap-6 sm:grid-cols-2">
            <!-- Squelettes de cartes de jeu pendant le chargement -->
            <template v-if="gamesLoading">
              <div v-for="i in 2" :key="'sk-' + i"
                   class="flex flex-col gap-4 border border-orange-600/30 p-5"
                   style="background: linear-gradient(135deg, rgba(20,8,4,.85), rgba(35,12,5,.9), rgba(20,8,4,.85));">
                <VSkeleton class="h-4 w-28" />
                <VSkeleton class="h-7 w-2/3" />
                <div class="flex gap-2">
                  <VSkeleton class="h-5 w-16 rounded-full" />
                  <VSkeleton class="h-5 w-20 rounded-full" />
                </div>
                <VSkeleton class="h-3 w-full" />
                <VSkeleton class="h-3 w-5/6" />
              </div>
            </template>
            <CardGame
              v-for="game in games"
              :key="game.id"
              :name="game.name"
              :description="game.description"
              :tags="game.tags"
              class="game-card"
              @click="router.push(gamePath(game.slug))"
            />
          </div>
        </div>
      </DungeonSection>
    </div>
  </main>
</template>

<style scoped>
/* Tailles bornées par la largeur ET la hauteur de l'écran : le titre reste lisible
   et ne déborde jamais, quel que soit le zoom ou l'orientation */
.hero-block { gap: clamp(0.5rem, 2vh, 1rem); }
.hero-title {
  font-size: clamp(2.25rem, min(11vw, 13vh), 6rem);
  line-height: 1.05;
  overflow-wrap: anywhere;
}
.hero-sub { font-size: clamp(1rem, min(3.2vw, 3.6vh), 1.5rem); }
.hero-cta {
  margin-top: clamp(0rem, 1vh, 0.5rem);
  padding: clamp(1rem, 4vh, 2rem) 2rem;
}

.resume-bubble {
  position: fixed;
  top: 6.4rem;      /* sous la plaque du joueur (navbar) */
  right: 0.625rem;
  z-index: 50;
  padding: 0.85rem 1.6rem 0.85rem 1.1rem;
  border-radius: 1rem;
  color: #e0ac62;
  background: rgba(27, 19, 16, 0.92);
  border: 1px solid rgba(224, 172, 98, 0.18);
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.55), inset 0 1px 0 rgba(255, 255, 255, 0.04);
  backdrop-filter: blur(6px);
}
/* Pointe de la bulle, vers la plaque du joueur */
.resume-bubble::before {
  content: '';
  position: absolute;
  top: -7px;
  right: 2.75rem;
  width: 14px;
  height: 14px;
  background: inherit;
  border-left: inherit;
  border-top: inherit;
  transform: rotate(45deg);
  border-top-left-radius: 3px;
}
@media (min-width: 640px) {
  .resume-bubble { top: 6.6rem; right: 1rem; }
}

.resume-fade-enter-active, .resume-fade-leave-active { transition: opacity 0.3s ease, transform 0.3s ease; }
.resume-fade-enter-from, .resume-fade-leave-to { opacity: 0; transform: translateY(-8px); }
</style>
