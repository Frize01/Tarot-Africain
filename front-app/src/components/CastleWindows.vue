<script setup lang="ts">
/**
 * Lumière des fenêtres du château, qui vacille comme une bougie.
 *
 * Une petite vignette lumineuse par fenêtre (extraite de images/castle/castle.webp), posée dans
 * un SceneFrame calé sur l'image du château (object-cover object-bottom) : les halos restent sur
 * les fenêtres à tous les formats d'écran. À placer dans le même calque (même parent positionné)
 * que l'image du château.
 *
 * Coût : 6 petits éléments dont seule l'opacité est animée (composition GPU, sans repeindre),
 * animation mise en pause quand le château n'est plus à l'écran.
 */
import SceneFrame from '@/components/scene/SceneFrame.vue'
import { placeRect, type SceneSize } from '@/components/scene/scene'

import window1 from '@/assets/images/castle/windows/window-1.webp'
import window2 from '@/assets/images/castle/windows/window-2.webp'
import window3 from '@/assets/images/castle/windows/window-3.webp'
import window4 from '@/assets/images/castle/windows/window-4.webp'
import window5 from '@/assets/images/castle/windows/window-5.webp'
import window6 from '@/assets/images/castle/windows/window-6.webp'

/** Taille de images/castle/castle.webp, en pixels : les positions ci-dessous s'y rapportent. */
const SCENE: SceneSize = { w: 1870, h: 841 }

/** Position (px dans l'image du château) et rythme de chaque fenêtre. Durées sans multiple
 *  commun et départs décalés : les fenêtres ne vacillent jamais ensemble. */
const windows = [
  { src: window1, x: 1022, y: 515, w: 84, duration: 9.7, delay: -2.3 }, // petite tour
  { src: window2, x: 1219, y: 284, w: 72, duration: 13.1, delay: -7.4 }, // toit, gauche
  { src: window3, x: 1276, y: 424, w: 103, duration: 7.9, delay: -1.1 }, // grande fenêtre haute
  { src: window4, x: 1279, y: 564, w: 101, duration: 11.3, delay: -5.8 }, // grande fenêtre basse
  { src: window5, x: 1287, y: 270, w: 89, duration: 17.3, delay: -11.2 }, // toit, centre
  { src: window6, x: 1376, y: 288, w: 79, duration: 14.9, delay: -8.6 }, // toit, droite
].map((win) => {
  // hauteur : celle de la vignette (height: auto)
  const { left, top, width } = placeRect({ x: win.x, y: win.y, w: win.w, h: 0 }, SCENE)
  return {
    src: win.src,
    style: { left, top, width, animationDuration: `${win.duration}s`, animationDelay: `${win.delay}s` },
  }
})
</script>

<template>
  <SceneFrame :width="SCENE.w" :height="SCENE.h" align="bottom" aria-hidden="true">
    <img v-for="(win, i) in windows" :key="i" :src="win.src" alt="" class="castle-windows__light" :style="win.style" />
  </SceneFrame>
</template>

<style scoped>
/* Vacillement de bougie : amplitude faible, étapes irrégulières */
.castle-windows__light {
  position: absolute;
  height: auto;
  opacity: 0.85;
  animation: candle-flicker 9s ease-in-out infinite;
  animation-play-state: var(--scene-play, running); /* pause hors écran (SceneFrame) */
}

@keyframes candle-flicker {
  0%   { opacity: 0.85; }
  9%   { opacity: 0.7; }
  14%  { opacity: 0.92; }
  27%  { opacity: 0.78; }
  33%  { opacity: 0.66; } /* petite saccade */
  36%  { opacity: 0.88; }
  52%  { opacity: 0.95; }
  64%  { opacity: 0.74; }
  71%  { opacity: 0.86; }
  83%  { opacity: 0.68; }
  90%  { opacity: 0.9; }
  100% { opacity: 0.85; }
}

/* Animations coupées : lumière fixe (le réglage du site, data-reduced-motion, est géré par main.css) */
@media (prefers-reduced-motion: reduce) {
  .castle-windows__light { animation: none; }
}
</style>
