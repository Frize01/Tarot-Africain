<script setup lang="ts">
/**
 * « Nos jeux » : la galerie, une cellule du cachot où chaque tableau est un jeu.
 *
 * Écran large : toute la pièce est visible. Écran étroit (mobile en portrait) : l'image garde
 * toute la hauteur et l'on « tourne la tête » en glissant, avec arrêt sur chaque tableau ; on
 * arrive face au jeu phare, et des points indiquent les autres tableaux. Le parcours va aussi
 * jusqu'aux torches, aux deux bouts, pour pouvoir les éteindre.
 * Vers l'accueil : le bouton Retour (et le retour du navigateur) ressort par la porte du cachot,
 * le lien Accueil de la navbar par la fenêtre à barreaux (cf. pagePassage).
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink, onBeforeRouteLeave, useRouter } from 'vue-router'

import SceneFrame from '@/components/scene/SceneFrame.vue'
import SceneTorch from '@/components/scene/SceneTorch.vue'
import SceneGlow from '@/components/scene/SceneGlow.vue'
import GalleryPainting from '@/components/gallery/GalleryPainting.vue'
import GalleryMoonlight from '@/components/gallery/GalleryMoonlight.vue'
import {
  GALLERY_CANDLES, GALLERY_CANVASES, GALLERY_SIZE, GALLERY_START, GALLERY_TORCHES, GALLERY_WINDOW,
} from '@/components/gallery/galleryScene'
import galleryImage from '@/assets/images/gallery/gallery.webp'
import { placeRect, quadBounds, roomDarkness } from '@/components/scene/scene'
import VIcon from '@/components/VIcon.vue'
import { liftCurtain } from '@/composables/pageCurtain'
import {
  leaveBy, lockNavigation, passagePainting, playWindowToSky, playGalleryArrival, playPaintingArrival, playPaintingEnter, playStepBack,
  playWindowExit, takePassage,
} from '@/composables/pagePassage'

import apiMethods from '@/api/appApi'
import { gamePath } from '@/core/games/registry'
import type { GameInfo } from '@/types/game'

const router = useRouter()

// ─── Jeux (API) : un tableau n'est cliquable qu'une fois son jeu connu ───
const games = ref<GameInfo[]>([])
const gamesLoading = ref(true)
onMounted(async () => {
  try {
    games.value = (await apiMethods.getGames()).data
  } catch (error) {
    console.error('Erreur lors de la récupération des jeux :', error)
  } finally {
    gamesLoading.value = false
  }
})
const gameBySlug = computed(() => new Map(games.value.map((g) => [g.slug, g])))

/** Ancres d'arrêt du glissement : rectangle englobant de chaque toile (les tableaux eux-mêmes sont
 *  déformés en perspective, ce que l'aimantation du défilement gère mal). */
const stops = [
  ...GALLERY_CANVASES.map((canvas) => {
    const box = quadBounds(canvas.quad)
    return { id: canvas.id, x: box.x + box.w / 2, style: placeRect(box, GALLERY_SIZE) }
  }),
  // les torches, aux deux bouts de la pièce (on y arrive en butée)
  ...GALLERY_TORCHES.map((torch, i) => ({ id: `torche-${i + 1}`, x: torch.cx, style: placeRect(torch.strip, GALLERY_SIZE) })),
].sort((a, b) => a.x - b.x)

/** Tableau touché : on s'en approche, fondu au noir, puis la fiche du jeu (sortie de la fumée). */
const openGame = async (game: GameInfo) => {
  if (leaving) return
  const canvas = GALLERY_CANVASES.find((c) => c.slug === game.slug)
  const scene = sceneRef.value?.root
  const image = scene?.querySelector<HTMLElement>('.gallery-page__image')
  const target = canvas ? stopElement(canvas.id) : null
  if (reducedMotion() || !scene || !image || !target || !exitBlack.value) { router.push(gamePath(game.slug)); return }
  leaving = true
  lockNavigation(gamePath(game.slug))
  await playPaintingEnter(scene, image, target, exitBlack.value)
  router.push(gamePath(game.slug))
}

/** Torches allumées (rallumées à chaque chargement) : un clic les éteint ; la pièce s'assombrit. */
const torchesLit = ref(GALLERY_TORCHES.map(() => true))
// toutes éteintes, la lune éclaire encore un peu : la pièce s'assombrit moins que le cachot
const darkness = computed(() => Math.min(roomDarkness(torchesLit.value), 0.34))
/** renfort de la lumière des bougies, à mesure que la pièce s'assombrit (0 à 1) */
const candleBoost = computed(() => darkness.value / 0.34)
/** clair de lune par la fenêtre : il se devine quand une torche s'éteint, domine quand toutes le sont */
const moonlight = computed(() => {
  const off = torchesLit.value.filter((l) => !l).length
  return off === torchesLit.value.length ? 1 : off * 0.3
})

/** Arrivée par la porte du cachot (DungeonSection) : on fait un pas dans la pièce, qui sort du noir
 *  (le rideau tiré par la porte, levé une fois la galerie affichée). */
const fromDoor = typeof history !== 'undefined' && !!history.state?.fromDoor
// levé après le fondu de la page quittée (0,18 s, App.vue) : rien d'elle ne transparaît
// arrivée par la fenêtre (lien Jeux depuis l'accueil) : la pièce recule depuis sa fenêtre à barreaux ;
// retour d'une fiche de jeu : elle recule depuis le tableau de ce jeu
const passage = takePassage()
const fromCanvas = passage === 'painting'
  ? GALLERY_CANVASES.find((c) => c.slug && c.slug === passagePainting()) ?? null
  : null
onMounted(async () => {
  if (passage !== 'window' && !fromCanvas) { liftCurtain(1000, 300); return }
  // une fois la page en place (sur mobile : défilée jusqu'au jeu phare, ou au tableau quitté)
  await nextTick()
  await new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r)))
  const scene = sceneRef.value?.root
  const image = scene?.querySelector<HTMLElement>('.gallery-page__image')
  const target = fromCanvas ? stopElement(fromCanvas.id) : windowAnchor.value
  if (!scene || !image || !target) { liftCurtain(600, 0); return }
  if (fromCanvas) await playPaintingArrival(scene, image, target)
  else await playGalleryArrival(scene, image, target)
})

// ─── Sortie vers l'accueil : par la porte (Retour) ou par la fenêtre (navbar) ───
const windowStyle = placeRect(GALLERY_WINDOW, GALLERY_SIZE)
const windowAnchor = ref<HTMLElement | null>(null)
const moonGlow = ref<HTMLElement | null>(null)
const exitBlack = ref<HTMLElement | null>(null)
const exitVignette = ref<HTMLElement | null>(null)
let leaving = false
/** sortie demandée par « Retour » : par la porte */
let backward = false
const markBackward = () => { backward = true }
onBeforeRouteLeave(async (to, from) => {
  // retour du navigateur : l'historique est déjà revenu d'un pas, et l'entrée courante désigne
  // la galerie comme page suivante (un écouteur popstate passerait après le routeur)
  const viaDoor = backward || window.history.state?.forward === from.fullPath
  backward = false
  // vers Mon compte / l'authentification : par la fenêtre à barreaux, on ressort dans le ciel
  if (to.meta.backdrop === 'sky' && !leaving && !reducedMotion()) {
    const scene = sceneRef.value?.root
    const image = scene?.querySelector<HTMLElement>('.gallery-page__image')
    if (!scene || !image || !windowAnchor.value || !moonGlow.value) return true
    leaving = true
    lockNavigation(to.fullPath)
    await playWindowToSky(scene, image, windowAnchor.value, moonGlow.value)
    return true
  }
  if (to.name !== 'home' || leaving || reducedMotion()) return true
  const scene = sceneRef.value?.root
  const image = scene?.querySelector<HTMLElement>('.gallery-page__image')
  if (!scene || !image || !windowAnchor.value || !moonGlow.value || !exitBlack.value || !exitVignette.value) return true
  leaving = true
  lockNavigation(to.fullPath)
  if (viaDoor) {
    await playStepBack(scene, exitVignette.value, exitBlack.value)
    leaveBy('door')
  } else {
    await playWindowExit(scene, image, windowAnchor.value, moonGlow.value, exitBlack.value)
    leaveBy('window')
  }
  return true
})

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

/** Arrêts voisins (de gauche à droite, torches comprises), pour les flèches. */
const activeIndex = computed(() => stops.findIndex((s) => s.id === activeStop.value))
const previousStop = computed(() => stops[activeIndex.value - 1]?.id ?? null)
const nextStop = computed(() => stops[activeIndex.value + 1]?.id ?? null)

/** Position de défilement qui centre un arrêt (avant butée). */
const centeredAt = (id: string) => {
  const el = scroller.value
  const stop = stopElement(id)
  return el && stop ? stop.offsetLeft + stop.offsetWidth / 2 - el.clientWidth / 2 : 0
}

/** Arrêt le plus proche du centre de l'écran (point allumé s'il s'agit d'un tableau). En butée,
 *  c'est la torche du bout (elle ne peut pas venir au centre), sauf si le tableau voisin est
 *  lui-même en butée (écran assez large). */
const updateActive = () => {
  const el = scroller.value
  if (!el) return
  const max = el.scrollWidth - el.clientWidth
  const first = stops[0]!.id, second = stops[1]!.id
  const last = stops[stops.length - 1]!.id, beforeLast = stops[stops.length - 2]!.id
  if (el.scrollLeft <= 1) { activeStop.value = centeredAt(second) <= 1 ? second : first; return }
  if (el.scrollLeft >= max - 1) { activeStop.value = centeredAt(beforeLast) >= max - 1 ? beforeLast : last; return }
  const center = el.scrollLeft + el.clientWidth / 2
  let best = activeStop.value
  let bestDistance = Infinity
  for (const { id } of stops) {
    const stop = stopElement(id)
    if (!stop) continue
    const distance = Math.abs(stop.offsetLeft + stop.offsetWidth / 2 - center)
    if (distance < bestDistance) { bestDistance = distance; best = id }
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
  // on arrive face au jeu phare (ou face au tableau du jeu qu'on vient de quitter)
  if (scrollable.value) goTo(fromCanvas?.id ?? GALLERY_START, false)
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
  <main class="gallery-page" :class="{ 'gallery-page--from-door': fromDoor }">
    <h1 class="sr-only">Nos jeux</h1>

    <!-- Retour (comme sur la page d'un jeu) : en haut à gauche -->
    <RouterLink
      :to="{ name: 'home' }"
      @click="markBackward"
      class="v-btn absolute left-2.5 top-4 z-20 border border-gold-300/40 bg-ink-975/60 text-gold-200 backdrop-blur-sm hover:bg-gold-300/10 sm:left-4 sm:top-4"
    ><VIcon name="chevron-left" /> Retour</RouterLink>

    <SceneFrame ref="sceneRef" :width="GALLERY_SIZE.w" :height="GALLERY_SIZE.h" pan>
      <img :src="galleryImage" alt="" class="gallery-page__image" draggable="false" />

      <div v-for="stop in stops" :key="`stop-${stop.id}`" class="gallery-page__stop" :data-stop="stop.id" :style="stop.style" />
      <div ref="windowAnchor" class="gallery-page__window" :style="windowStyle" aria-hidden="true" />
      <GalleryPainting
        v-for="(canvas, i) in GALLERY_CANVASES"
        :key="canvas.id"
        :smoke-band="i"
        :quad="canvas.quad"
        :art="canvas.art"
        :game="canvas.slug ? gameBySlug.get(canvas.slug) : null"
        :loading="!!canvas.slug && gamesLoading"
        @open="openGame"
      />

      <!-- la pièce s'assombrit quand on éteint les torches (tableaux compris) ; les torches et la
           lumière des bougies restent par-dessus -->
      <div class="gallery-page__dark" :style="{ opacity: darkness }" aria-hidden="true" />
      <SceneTorch
        v-for="(torch, i) in GALLERY_TORCHES"
        :key="`torch-${i}`"
        :scene="GALLERY_SIZE"
        v-bind="torch"
        :lit="torchesLit[i]"
        interactive
        @toggle="torchesLit[i] = !torchesLit[i]"
      />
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
        class="gallery-page__candle"
      />
      <!-- dans le noir, les bougies éclairent plus loin, et leur flamme reste vive -->
      <div class="gallery-page__candles-boost" :style="{ opacity: candleBoost }" aria-hidden="true">
        <template v-for="(candle, i) in GALLERY_CANDLES" :key="`boost-${i}`">
          <SceneGlow
            :scene="GALLERY_SIZE"
            :cx="candle.cx"
            :cy="candle.cy"
            :size="300"
            :duration="candle.duration"
            :delay="candle.delay"
            :intensity="0.9"
          />
          <SceneGlow :scene="GALLERY_SIZE" :cx="candle.cx" :cy="candle.cy - 2" :size="34" :duration="candle.duration" :delay="candle.delay" :intensity="2.4" />
        </template>
      </div>
      <GalleryMoonlight :scene="GALLERY_SIZE" :strength="moonlight" />
    </SceneFrame>

    <!-- sortie par la fenêtre : lueur de la lune, puis le noir -->
    <div ref="moonGlow" class="gallery-page__moon-glow" aria-hidden="true" />
    <div ref="exitVignette" class="gallery-page__exit-vignette" aria-hidden="true" />
    <div ref="exitBlack" class="gallery-page__exit-black" aria-hidden="true" />

    <!-- Mobile : un point par tableau, pour savoir où l'on est et y aller -->
    <!-- Flèches pour tourner la tête (comme autour de la table de jeu), écran étroit seulement -->
    <template v-if="scrollable">
      <button
        type="button"
        class="gallery-page__arrow gallery-page__arrow--left"
        :class="{ 'is-hidden': !previousStop }"
        aria-label="Vers la gauche"
        :tabindex="previousStop ? undefined : -1"
        @click="previousStop && goTo(previousStop)"
      ><VIcon name="chevron-left" /></button>
      <button
        type="button"
        class="gallery-page__arrow gallery-page__arrow--right"
        :class="{ 'is-hidden': !nextStop }"
        aria-label="Vers la droite"
        :tabindex="nextStop ? undefined : -1"
        @click="nextStop && goTo(nextStop)"
      ><VIcon name="chevron-right" /></button>
    </template>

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
/* téléphone : l'écran moins la barre d'onglets du bas (la page ne défile pas, la barre reste) */
@media (max-width: 639.98px) {
  .gallery-page { height: calc(100svh - var(--tabbar-h) - env(safe-area-inset-bottom)); }
}

/* Arrivée par la porte : un dernier pas dans la pièce (le noir est le rideau, cf. pageCurtain) */
.gallery-page--from-door > .scene {
  animation: gallery-step-in 1.4s cubic-bezier(0.2, 0.7, 0.2, 1) both;
}
@keyframes gallery-step-in {
  from { transform: scale(1.08); }
  to { transform: none; }
}
@media (prefers-reduced-motion: reduce) {
  .gallery-page--from-door > .scene { animation: none; }
}

.gallery-page__dark {
  position: absolute;
  z-index: 2; /* au-dessus des morceaux de décor des torches, sous leurs lumières (cf. SceneTorch) */
  inset: 0;
  pointer-events: none;
  background: var(--color-black);
  transition: opacity 0.9s ease;
}
@media (prefers-reduced-motion: reduce) {
  .gallery-page__dark { transition: none; }
}

/* bougies : leur lumière reste au-dessus du voile (calque 3, cf. SceneTorch) */
.gallery-page__candle { z-index: 3; }
.gallery-page__candles-boost {
  position: absolute;
  inset: 0;
  z-index: 3;
  pointer-events: none;
  transition: opacity 0.9s ease;
}
@media (prefers-reduced-motion: reduce) {
  .gallery-page__candles-boost { transition: none; }
}

.gallery-page__image {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  user-select: none;
  pointer-events: none;
}

.gallery-page__window { position: absolute; pointer-events: none; }
.gallery-page__moon-glow, .gallery-page__exit-vignette, .gallery-page__exit-black {
  position: fixed; inset: 0; z-index: 40; pointer-events: none; opacity: 0;
}
.gallery-page__moon-glow {
  /* lueur de lune tamisée, autour de la fenêtre : elle ne doit pas éblouir */
  background: radial-gradient(circle at var(--cx, 50%) var(--cy, 50%), rgb(255 214 150 / 0.55) 0%, rgb(255 170 90 / 0.25) 22%, transparent 55%);
}
.gallery-page__exit-black { background: var(--color-black); }
/* recul vers la porte : l'ombre gagne depuis les bords */
.gallery-page__exit-vignette {
  background: radial-gradient(ellipse at 50% 50%, transparent 0 25%, color-mix(in srgb, var(--color-black) 60%, transparent) 55%, var(--color-black) 85%);
}

.gallery-page__stop {
  position: absolute;
  pointer-events: none;
  scroll-snap-align: center;
}

/* Flèches : mêmes touches que pour tourner la caméra autour de la table (TarotTable3D) */
.gallery-page__arrow {
  position: absolute;
  top: 50%;
  z-index: 10;
  display: grid;
  place-items: center;
  width: 50px;
  height: 80px;
  font-size: 46px;
  line-height: 1;
  color: var(--color-gold-300);
  background: color-mix(in srgb, var(--color-ink-950) 45%, transparent);
  border: none;
  border-radius: 14px;
  transform: translateY(-50%);
  transition: opacity 0.25s, background 0.2s;
  -webkit-user-select: none;
  user-select: none;
  -webkit-tap-highlight-color: transparent;
}
.gallery-page__arrow:active { background: color-mix(in srgb, var(--color-ink-600) 60%, transparent); }
.gallery-page__arrow:focus-visible { outline: 2px solid var(--color-gold-200); outline-offset: 2px; }
.gallery-page__arrow.is-hidden { opacity: 0; pointer-events: none; }
.gallery-page__arrow--left { left: max(8px, env(safe-area-inset-left)); }
.gallery-page__arrow--right { right: max(8px, env(safe-area-inset-right)); }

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
