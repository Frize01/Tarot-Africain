<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'

import VButton from '@/components/VButton.vue'
import ParallaxLayer from '@/components/ParallaxLayer.vue'
import DungeonSection from '@/components/DungeonSection.vue'
import CardGame from '@/components/CardGame.vue'
import CryptSection from '@/components/CryptSection.vue'
import CryptRocks from '@/components/CryptRocks.vue'
import CharacterMirror from '@/components/CharacterMirror.vue'
import VSkeleton from '@/components/VSkeleton.vue'
import CastleWindows from '@/components/CastleWindows.vue'

import bushCastle from '@/assets/images/castle/bushes.webp'
import only_castle from '@/assets/images/castle/castle.webp'
import only_background from '@/assets/images/castle/sky.webp'

import apiMethods from '@/api/appApi'
import { gamePath } from '@/core/games/registry'
import type { GameInfo } from '@/types/game'
import { useActiveGame } from '@/stores/useActiveGame'
import VIcon from '@/components/VIcon.vue'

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

// « Commencer maintenant » : descend en douceur jusqu'à « Nos Jeux ». Défilement maison (le « smooth »
// du navigateur a une vitesse imposée) : accélère puis ralentit, s'interrompt si l'utilisateur fait
// défiler lui-même ; instantané si les animations sont coupées.
const gamesTitle = ref<HTMLElement | null>(null)
const scrollToGames = () => {
  const el = gamesTitle.value
  if (!el) return
  const margin = parseFloat(getComputedStyle(el).scrollMarginTop) || 0
  const start = window.scrollY
  const target = el.getBoundingClientRect().top + start - margin
  const reduced = document.documentElement.hasAttribute('data-reduced-motion')
    || window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (reduced) { window.scrollTo(0, target); return }

  const distance = target - start
  const duration = Math.min(1600, Math.max(900, Math.abs(distance) * 0.9)) // ms
  const ease = (t: number) => (t < 0.5 ? 4 * t ** 3 : 1 - (-2 * t + 2) ** 3 / 2) // easeInOutCubic
  let cancelled = false
  const cancel = () => { cancelled = true }
  const stop = () => ['wheel', 'touchstart', 'keydown'].forEach((e) => window.removeEventListener(e, cancel))
  ;['wheel', 'touchstart', 'keydown'].forEach((e) => window.addEventListener(e, cancel, { passive: true }))

  const t0 = performance.now()
  const step = (now: number) => {
    if (cancelled) return stop()
    const t = Math.min(1, (now - t0) / duration)
    window.scrollTo(0, start + distance * ease(t))
    if (t < 1) requestAnimationFrame(step)
    else stop()
  }
  requestAnimationFrame(step)
}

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
        <VIcon name="resume-game" class="h-11 w-11 shrink-0" />
        <span class="flex flex-col items-center leading-tight">
          <span class="font-serif text-xl text-gold-500">{{ activeGame.current!.paused ? 'Partie en pause' : 'Partie en cours' }}</span>
          <span class="mt-1 text-xs font-bold uppercase tracking-[0.15em] text-parchment-200 group-hover:text-mist-50">
            Reprendre
          </span>
        </span>
      </button>
      <button
        type="button"
        class="absolute right-1.5 top-1 px-1 text-xs text-gold-500/40 transition-colors hover:text-gold-500"
        aria-label="Ignorer la partie en cours"
        @click="activeGame.clear()"
      ><VIcon name="close" /></button>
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
        <!-- Fenêtres qui vacillent comme une bougie -->
        <CastleWindows />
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
          <h1 class="hero-title font-luckiest text-parchment-50 text-center sm:text-left [text-shadow:0_5px_0_var(--color-ink-975),0_10px_30px_var(--color-black)]">
            Cartes sur Table
          </h1>
          <p class="hero-sub text-parchment-50 text-center">
            La plateforme de jeu en ligne
          </p>
          <VButton class="hero-cta rounded-lg text-base" @click="scrollToGames">
            COMMENCER MAINTENANT
          </VButton>
        </div>
      </div>
    </div>

    <div class="relative z-30 w-full bg-black">
      <DungeonSection top-fade bottom-fade left-fade right-fade lazy>
        <!-- pb : les 3/4 de la hauteur des rochers de la transition (CryptRocks : largeur ≥ 1050 px × 0,4),
             pour que leur crête reste bien à l'écart des dernières cartes -->
        <div class="relative z-10 px-4 pt-24 pb-[calc(max(100%,1050px)*0.3)] sm:px-8 md:px-16">
          <h2 id="nos-jeux" ref="gamesTitle" class="scroll-mt-28 font-luckiest mb-12 mt-12 text-center text-4xl text-parchment-50 sm:text-5xl [text-shadow:0_5px_0_var(--color-ink-975),0_10px_30px_var(--color-black)]">
            Nos Jeux
          </h2>

          <div class="mx-auto grid max-w-5xl grid-cols-1 gap-6 sm:grid-cols-2">
            <!-- Squelettes de cartes de jeu pendant le chargement -->
            <template v-if="gamesLoading">
              <div v-for="i in 2" :key="'sk-' + i"
                   class="flex flex-col gap-4 border border-ember-600/30 p-5"
                   style="background: linear-gradient(135deg, color-mix(in srgb, var(--color-ink-975) 85%, transparent), color-mix(in srgb, var(--color-ink-950) 90%, transparent), color-mix(in srgb, var(--color-ink-975) 85%, transparent));">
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

    <!-- descente vers la crypte : rochers en premier plan (parallaxe), au-dessus de la crypte -->
    <CryptRocks class="z-40" />

    <div class="relative z-30 w-full bg-black">
      <!-- pas de fondu en haut : le bord supérieur de la crypte est toujours couvert par les rochers -->
      <CryptSection bottom-fade left-fade right-fade lazy>
        <!-- pt : le haut de la crypte est couvert par la base des rochers et leur ombre (CryptRocks :
             ≈ 0,5 × leur hauteur, elle-même = largeur ≥ 1050 px × 0,4) ; le titre commence à la fin de l'ombre -->
        <div class="crypt-wrap relative z-10 px-4 pt-[calc(max(100%,1050px)*0.18)] pb-24 sm:px-8 md:px-16">
          <h2 class="font-luckiest mb-12 text-center text-4xl text-parchment-50 sm:text-5xl [text-shadow:0_5px_0_var(--color-ink-975),0_10px_30px_var(--color-black)]">
            Personnalisation
          </h2>
          <!-- miroir + personnalisation : bloc partagé avec « Mon compte » -->
          <CharacterMirror />
        </div>
      </CryptSection>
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
  /* absolute (comme la navbar) : la bulle défile avec elle au lieu de rester à l'écran */
  position: absolute;
  transition: right 0.3s cubic-bezier(0.2, 0.9, 0.3, 1);
  top: 6.4rem;      /* sous la plaque du joueur (navbar) */
  right: 0.625rem;
  z-index: 50;
  padding: 0.85rem 1.6rem 0.85rem 1.1rem;
  border-radius: 1rem;
  color: var(--color-gold-500);
  background: color-mix(in srgb, var(--color-ink-950) 92%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 18%, transparent);
  box-shadow: 0 10px 30px color-mix(in srgb, var(--color-black) 55%, transparent), inset 0 1px 0 color-mix(in srgb, var(--color-white) 4%, transparent);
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
/* zone latérale ouverte (ordinateur) : la bulle suit la navbar, à gauche de la zone */
@media (min-width: 640px) {
  :global(html.side-open) .resume-bubble { right: calc(var(--side-panel-w) + 0.625rem); }
}
</style>
