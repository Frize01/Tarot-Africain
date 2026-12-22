<script setup lang="ts">
/**
 * Torche qui brûle, à placer dans un SceneFrame : la flamme ondule (planche de 16 images en boucle,
 * tirée de la flamme peinte dans le décor, mur reconstitué derrière) et sa lumière palpite.
 *
 * Planches fabriquées par script à partir de l'image du décor : chaque image de la planche
 * recouvre exactement `strip` (px de l'image) et se fond dans le décor sur ses bords.
 */
import { computed } from 'vue'
import { placeRect, type SceneRect, type SceneSize } from './scene'
import SceneGlow from './SceneGlow.vue'

const props = withDefaults(defineProps<{
  scene: SceneSize
  /** planche d'images de la flamme */
  sprite: string
  /** zone couverte par une image de la planche, en px de l'image du décor */
  strip: SceneRect
  /** centre de la lumière jetée sur le mur */
  cx: number
  cy: number
  /** diamètre de cette lumière (px de l'image) */
  glowSize?: number
  /** durée d'une boucle de flamme et décalage (s) */
  flameDuration?: number
  flameDelay?: number
  /** durée d'un cycle de lumière et décalage (s) */
  glowDuration?: number
  glowDelay?: number
}>(), {
  glowSize: 330,
  flameDuration: 1.3,
  flameDelay: 0,
  glowDuration: 2.9,
  glowDelay: 0,
})

const flameStyle = computed(() => {
  const { left, top, width } = placeRect(props.strip, props.scene)
  return { left, top, width, aspectRatio: `${props.strip.w} / ${props.strip.h}` }
})
const stripStyle = computed(() => ({
  animationDuration: `${props.flameDuration}s`,
  animationDelay: `${props.flameDelay}s`,
}))
</script>

<template>
  <!-- Lumière sur les murs : sous la flamme -->
  <SceneGlow :scene="scene" :cx="cx" :cy="cy" :size="glowSize" :duration="glowDuration" :delay="glowDelay" />
  <div class="scene-torch" :style="flameStyle" aria-hidden="true">
    <img :src="sprite" alt="" loading="lazy" class="scene-torch__strip" :style="stripStyle" />
  </div>
</template>

<style scoped>
/* La planche défile image par image derrière une fenêtre de la taille d'une image */
.scene-torch {
  position: absolute;
  overflow: hidden;
  pointer-events: none;
}
.scene-torch__strip {
  display: block;
  width: 1600%; /* planche de 16 images côte à côte */
  max-width: none;
  height: 100%;
  animation: scene-torch-frames 1.3s steps(16) infinite; /* une étape par image */
  animation-play-state: var(--scene-play, running);
}
@keyframes scene-torch-frames {
  to { transform: translateX(-100%); }
}
@media (prefers-reduced-motion: reduce) {
  .scene-torch__strip { animation: none; }
}
</style>
