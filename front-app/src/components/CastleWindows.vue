<script setup lang="ts">
/**
 * Lumière des fenêtres du château, qui vacille comme une bougie.
 *
 * Une petite vignette lumineuse par fenêtre (extraite de images/castle/castle.webp), posée dans
 * un cadre qui reproduit le cadrage `object-cover object-bottom` de l'image du château : les
 * halos restent sur les fenêtres à tous les formats d'écran. À placer dans le même calque
 * (même parent positionné) que l'image du château.
 *
 * Coût : 6 petits éléments dont seule l'opacité est animée (composition GPU, sans repeindre),
 * animation mise en pause quand le château n'est plus à l'écran.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'

import window1 from '@/assets/images/castle/windows/window-1.webp'
import window2 from '@/assets/images/castle/windows/window-2.webp'
import window3 from '@/assets/images/castle/windows/window-3.webp'
import window4 from '@/assets/images/castle/windows/window-4.webp'
import window5 from '@/assets/images/castle/windows/window-5.webp'
import window6 from '@/assets/images/castle/windows/window-6.webp'

/** Taille de images/castle/castle.webp, en pixels : les positions ci-dessous s'y rapportent. */
const IMG_W = 1870
const IMG_H = 841

/** Position (px dans l'image du château) et rythme de chaque fenêtre. Durées sans multiple
 *  commun et départs décalés : les fenêtres ne vacillent jamais ensemble. */
const windows = [
  { src: window1, x: 1022, y: 515, w: 84, duration: 9.7, delay: -2.3 }, // petite tour
  { src: window2, x: 1219, y: 284, w: 72, duration: 13.1, delay: -7.4 }, // toit, gauche
  { src: window3, x: 1276, y: 424, w: 103, duration: 7.9, delay: -1.1 }, // grande fenêtre haute
  { src: window4, x: 1279, y: 564, w: 101, duration: 11.3, delay: -5.8 }, // grande fenêtre basse
  { src: window5, x: 1287, y: 270, w: 89, duration: 17.3, delay: -11.2 }, // toit, centre
  { src: window6, x: 1376, y: 288, w: 79, duration: 14.9, delay: -8.6 }, // toit, droite
].map((win) => ({
  src: win.src,
  style: {
    left: `${(win.x / IMG_W) * 100}%`,
    top: `${(win.y / IMG_H) * 100}%`,
    width: `${(win.w / IMG_W) * 100}%`,
    animationDuration: `${win.duration}s`,
    animationDelay: `${win.delay}s`,
  },
}))

// Pause quand le château sort de l'écran (défilement vers le bas de la page)
const root = ref<HTMLElement | null>(null)
const visible = ref(true)
let observer: IntersectionObserver | null = null

onMounted(() => {
  if (!root.value || typeof IntersectionObserver === 'undefined') return
  observer = new IntersectionObserver(([entry]) => { visible.value = entry?.isIntersecting ?? true })
  observer.observe(root.value)
})
onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <div ref="root" class="castle-windows" :class="{ 'is-paused': !visible }" aria-hidden="true">
    <div class="castle-windows__frame" :style="{ '--img-ratio': IMG_W / IMG_H }">
      <img v-for="(win, i) in windows" :key="i" :src="win.src" alt="" class="castle-windows__light" :style="win.style" />
    </div>
  </div>
</template>

<style scoped>
.castle-windows {
  position: absolute;
  inset: 0;
  overflow: hidden;
  pointer-events: none;
  container-type: size;
}

/* Même cadrage que object-cover + object-bottom : couvre la zone, centré, collé en bas */
.castle-windows__frame {
  position: absolute;
  bottom: 0;
  left: 50%;
  width: max(100cqw, 100cqh * var(--img-ratio));
  aspect-ratio: var(--img-ratio);
  transform: translateX(-50%);
}

/* Vacillement de bougie : amplitude faible, étapes irrégulières */
.castle-windows__light {
  position: absolute;
  height: auto;
  opacity: 0.85;
  animation: candle-flicker 9s ease-in-out infinite;
}
.is-paused .castle-windows__light { animation-play-state: paused; }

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
