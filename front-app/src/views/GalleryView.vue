<script setup lang="ts">
/**
 * « Nos jeux » : la galerie, une cellule du cachot où chaque tableau est un jeu.
 *
 * Écran large : toute la pièce est visible. Écran étroit (mobile en portrait) : l'image garde
 * toute la hauteur et l'on « tourne la tête » en glissant, avec arrêt sur chaque tableau ; on
 * arrive face au jeu phare, et des points indiquent les autres tableaux.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'

import SceneFrame from '@/components/scene/SceneFrame.vue'
import SceneTorch from '@/components/scene/SceneTorch.vue'
import SceneGlow from '@/components/scene/SceneGlow.vue'
import GalleryPainting from '@/components/gallery/GalleryPainting.vue'
import {
  GALLERY_CANDLES, GALLERY_CANVASES, GALLERY_SIZE, GALLERY_START, GALLERY_TORCHES,
} from '@/components/gallery/galleryScene'
import galleryImage from '@/assets/images/gallery/gallery.webp'
import { placeRect, quadBounds } from '@/components/scene/scene'

import apiMethods from '@/api/appApi'
import { gamePath } from '@/core/games/registry'
import type { GameInfo } from '@/types/game'

const router = useRouter()

// ─── Jeux (API) : un tableau n'est cliquable qu'une fois son jeu connu ───
const games = ref<GameInfo[]>([])
onMounted(async () => {
  try {
    games.value = (await apiMethods.getGames()).data
  } catch (error) {
    console.error('Erreur lors de la récupération des jeux :', error)
  }
})
const gameBySlug = computed(() => new Map(games.value.map((g) => [g.slug, g])))

/** Ancres d'arrêt du glissement : rectangle englobant de chaque toile (les tableaux eux-mêmes sont
 *  déformés en perspective, ce que l'aimantation du défilement gère mal). */
const stops = GALLERY_CANVASES.map((canvas) => ({ id: canvas.id, style: placeRect(quadBounds(canvas.quad), GALLERY_SIZE) }))

const openGame = (game: GameInfo) => router.push(gamePath(game.slug))

// ─── Parcours en glissant (écran plus étroit que l'image) ───
const sceneRef = ref<InstanceType<typeof SceneFrame> | null>(null)
const scroller = computed(() => sceneRef.value?.root ?? null)
const scrollable = ref(false)
const activeStop = ref(GALLERY_START)

const stopElement = (id: string) => scroller.value?.querySelector<HTMLElement>(`[data-stop="${id}"]`) ?? null

const reducedMotion = () =>
  document.documentElement.hasAttribute('data-reduced-motion')
  || window.matchMedia('(prefers-reduced-motion: reduce)').matches

/** Centre un tableau à l'écran. */
const goTo = (id: string, smooth = true) => {
  const el = scroller.value
  const stop = stopElement(id)
  if (!el || !stop) return
  const target = stop.offsetLeft + stop.offsetWidth / 2 - el.clientWidth / 2
  el.scrollTo({ left: target, behavior: smooth && !reducedMotion() ? 'smooth' : 'auto' })
}

/** Tableau le plus proche du centre de l'écran (point allumé). */
const updateActive = () => {
  const el = scroller.value
  if (!el) return
  const center = el.scrollLeft + el.clientWidth / 2
  let best = activeStop.value
  let bestDistance = Infinity
  for (const canvas of GALLERY_CANVASES) {
    const stop = stopElement(canvas.id)
    if (!stop) continue
    const distance = Math.abs(stop.offsetLeft + stop.offsetWidth / 2 - center)
    if (distance < bestDistance) { bestDistance = distance; best = canvas.id }
  }
  activeStop.value = best
}

let frame = 0
const onScroll = () => {
  if (frame) return
  frame = requestAnimationFrame(() => { frame = 0; updateActive() })
}

const measure = () => {
  const el = scroller.value
  scrollable.value = !!el && el.scrollWidth > el.clientWidth + 1
}

let resizeObserver: ResizeObserver | null = null
onMounted(async () => {
  await nextTick()
  const el = scroller.value
  if (!el) return
  measure()
  if (scrollable.value) goTo(GALLERY_START, false) // on arrive face au jeu phare
  el.addEventListener('scroll', onScroll, { passive: true })
  resizeObserver = new ResizeObserver(measure)
  resizeObserver.observe(el)
})
onBeforeUnmount(() => {
  scroller.value?.removeEventListener('scroll', onScroll)
  resizeObserver?.disconnect()
  cancelAnimationFrame(frame)
})
</script>

<template>
  <main class="gallery-page">
    <h1 class="sr-only">Nos jeux</h1>

    <SceneFrame ref="sceneRef" :width="GALLERY_SIZE.w" :height="GALLERY_SIZE.h" pan>
      <img :src="galleryImage" alt="" class="gallery-page__image" draggable="false" />

      <SceneTorch v-for="(torch, i) in GALLERY_TORCHES" :key="`torch-${i}`" :scene="GALLERY_SIZE" v-bind="torch" />
      <SceneGlow
        v-for="(candle, i) in GALLERY_CANDLES"
        :key="`candle-${i}`"
        :scene="GALLERY_SIZE"
        :cx="candle.cx"
        :cy="candle.cy"
        :size="130"
        :duration="candle.duration"
        :delay="candle.delay"
        :intensity="0.8"
      />

      <div v-for="stop in stops" :key="`stop-${stop.id}`" class="gallery-page__stop" :data-stop="stop.id" :style="stop.style" />
      <GalleryPainting
        v-for="canvas in GALLERY_CANVASES"
        :key="canvas.id"
        :quad="canvas.quad"
        :art="canvas.art"
        :game="canvas.slug ? gameBySlug.get(canvas.slug) : null"
        @open="openGame"
      />
    </SceneFrame>

    <!-- Mobile : un point par tableau, pour savoir où l'on est et y aller -->
    <nav v-if="scrollable" class="gallery-page__dots" aria-label="Tableaux de la galerie">
      <button
        v-for="canvas in GALLERY_CANVASES"
        :key="canvas.id"
        type="button"
        class="gallery-page__dot"
        :class="{ 'is-active': activeStop === canvas.id }"
        :aria-label="canvas.slug ? (gameBySlug.get(canvas.slug)?.name ?? 'Tableau') : 'Tableau à venir'"
        :aria-current="activeStop === canvas.id ? 'true' : undefined"
        @click="goTo(canvas.id)"
      />
    </nav>
  </main>
</template>

<style scoped>
.gallery-page {
  position: relative;
  height: 100svh;
  overflow: hidden;
  background: var(--color-ink-975);
}

.gallery-page__image {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  user-select: none;
  pointer-events: none;
}

.gallery-page__stop {
  position: absolute;
  pointer-events: none;
  scroll-snap-align: center;
}

.gallery-page__dots {
  position: absolute;
  left: 50%;
  bottom: max(1.25rem, env(safe-area-inset-bottom));
  transform: translateX(-50%);
  display: flex;
  gap: 0.25rem;
  padding: 0.35rem 0.6rem;
  border-radius: 999px;
  background: color-mix(in srgb, var(--color-ink-975) 55%, transparent);
  backdrop-filter: blur(4px);
}
.gallery-page__dot {
  width: 1.75rem;
  height: 1.75rem; /* zone tactile confortable ; le point est dessiné dedans */
  display: grid;
  place-items: center;
}
.gallery-page__dot::before {
  content: '';
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: color-mix(in srgb, var(--color-gold-300) 35%, transparent);
  transition: background 0.3s ease, transform 0.3s ease;
}
.gallery-page__dot.is-active::before {
  background: var(--color-gold-300);
  transform: scale(1.3);
}
</style>
