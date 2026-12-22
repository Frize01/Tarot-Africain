<script setup lang="ts">
import { ref, onMounted } from 'vue'
import { liftCurtain } from '@/composables/pageCurtain'
import {
  endPassage, leaveBy, lockNavigation, playSkyDescent, playSkyRise, playWindowArrival, playWindowEnter, reducedMotion,
  smoothScrollTo, takePassage,
} from '@/composables/pagePassage'
import { onBeforeRouteLeave, useRouter } from 'vue-router'

import VButton from '@/components/VButton.vue'
import ParallaxLayer from '@/components/ParallaxLayer.vue'
import DungeonSection from '@/components/DungeonSection.vue'
import CryptSection from '@/components/CryptSection.vue'
import CryptRocks from '@/components/CryptRocks.vue'
import CharacterMirror from '@/components/CharacterMirror.vue'
import CastleWindows from '@/components/CastleWindows.vue'

import bushCastle from '@/assets/images/castle/bushes.webp'
import only_castle from '@/assets/images/castle/castle.webp'
import only_background from '@/assets/images/castle/sky.webp'

import { useActiveGame } from '@/stores/useActiveGame'
import VIcon from '@/components/VIcon.vue'

const activeGame = useActiveGame()

const router = useRouter()

/** Cachot : « Voir les jeux » entre dans la galerie par la porte, comme un clic sur elle. */
const dungeon = ref<InstanceType<typeof DungeonSection> | null>(null)

/*
 * Hauteur du cachot : la porte doit rester au-dessus des rochers de la transition (CryptRocks), qui
 * recouvrent le bas de la section sur 0,43 × leur hauteur (= largeur ≥ 1050 px × 0,4), soit
 * OVERLAP = 0,172 × max(100vw, 1050px).
 * - au moins un écran visible au-dessus des rochers : 100svh + OVERLAP ;
 * - écran large et bas (image calée sur la largeur, rognée en haut et en bas) : le bas de la porte
 *   (y = 754 sur 1024 dans dungeon-large) tombe à H/2 + 242 × (largeur / 1536) ; il faut donc
 *   H ≥ 2 × OVERLAP + 0,315 × largeur, plus une marge.
 */
const OVERLAP = '0.172 * max(100vw, 1050px)'
const DOOR_ROOM_HEIGHT = `max(calc(100svh + ${OVERLAP}), calc(2 * ${OVERLAP} + 0.315 * 100vw + 3rem))`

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
  activeGame.verify() // bulle « Partie en cours » : seulement si la partie existe encore
})

/* Retour de la galerie (cf. pagePassage) :
   - par sa fenêtre : on ressort par une fenêtre éclairée du château, la vue recule jusqu'au héros
     (le reste de la page est rogné pendant le zoom) ;
   - par la porte : on ressort par la porte du cachot, qui se referme. */
const hero = ref<HTMLElement | null>(null)
onMounted(async () => {
  const passage = takePassage()
  // retour de Mon compte / l'authentification : on redescend du ciel vers le château
  if (passage === 'sky') {
    const page = hero.value?.parentElement
    if (page) await playSkyDescent(page)
    else endPassage()
    return
  }
  if (passage === 'door') {
    if (dungeon.value) await dungeon.value.leaveGallery()
    else liftCurtain(500, 0)
    endPassage()
    return
  }
  if (passage !== 'window') return
  const page = hero.value?.parentElement
  if (page) page.style.overflow = 'clip'
  await playWindowArrival(hero.value)
  if (page) page.style.overflow = ''
})

/* Vers la galerie (lien Jeux de la navbar) : l'inverse du retour par la fenêtre. On fonce dans une
   fenêtre éclairée du château (après être remonté en haut si besoin) ; si le cachot est plus près
   que le haut de la page, on entre plutôt par sa porte. La porte (clic, « Voir les jeux ») tire
   elle-même son rideau : on la laisse faire. */
let departing = false
onBeforeRouteLeave(async (to) => {
  // vers Mon compte / l'authentification (décor du ciel) : on lève les yeux vers le ciel
  if (to.meta.backdrop === 'sky' && !departing && !reducedMotion() && !document.getElementById('page-curtain')) {
    const page = hero.value?.parentElement
    if (!page) return true
    departing = true
    lockNavigation(to.fullPath)
    await smoothScrollTo(0)
    await playSkyRise(page)
    return true
  }
  if (to.name !== 'games' || departing || reducedMotion() || document.getElementById('page-curtain')) return true
  const el = hero.value
  if (!el) return true
  const doorDistance = dungeon.value?.doorDistance() ?? Infinity
  if (doorDistance < window.scrollY) {
    dungeon.value?.enterDoor()
    return false
  }
  departing = true
  lockNavigation(to.fullPath)
  await smoothScrollTo(0)
  const page = el.parentElement
  if (page) page.style.overflow = 'clip'
  if (await playWindowEnter(el)) leaveBy('window')
  else if (page) page.style.overflow = ''
  return true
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
    <div ref="hero" class="relative min-h-[100svh] w-full overflow-hidden">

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
      <!-- Le cachot : on pousse la porte pour entrer dans la galerie des jeux. La section est assez
           haute pour que la porte reste au-dessus des rochers de la transition (cf. DOOR_ROOM_HEIGHT) -->
      <DungeonSection top-fade bottom-fade lazy door :min-height="DOOR_ROOM_HEIGHT" ref="dungeon">
        <!-- même bloc que le héros (titre, sous-titre, bouton) ; titre à la taille des titres de section -->
        <div class="hero-block pointer-events-none relative z-10 flex flex-col items-center px-4 pt-24 text-center sm:px-8">
          <h2 id="nos-jeux" ref="gamesTitle" class="scroll-mt-28 font-luckiest mt-12 text-4xl text-parchment-50 sm:text-5xl [text-shadow:0_5px_0_var(--color-ink-975),0_10px_30px_var(--color-black)]">
            Nos Jeux
          </h2>
          <p class="hero-sub text-parchment-50 text-center">
            Poussez la porte pour choisir votre jeu
          </p>
          <VButton class="hero-cta pointer-events-auto rounded-lg text-base" @click="dungeon?.enterDoor()">
            VOIR LES JEUX
          </VButton>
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
