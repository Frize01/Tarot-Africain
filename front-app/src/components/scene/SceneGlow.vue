<script setup lang="ts">
/**
 * Lumière d'un feu (torche, bougie) jetée sur le décor : un halo orangé qui palpite de façon
 * irrégulière. À placer dans un SceneFrame ; seule l'opacité est animée.
 */
import { computed } from 'vue'
import { placeDisc, type SceneSize } from './scene'

const props = withDefaults(defineProps<{
  scene: SceneSize
  /** centre et diamètre du halo, en px de l'image */
  cx: number
  cy: number
  size: number
  /** durée d'un cycle (s) et décalage de départ : à varier d'un feu à l'autre */
  duration?: number
  delay?: number
  /** force du halo (0 à 1) */
  intensity?: number
}>(), {
  duration: 2.9,
  delay: 0,
  intensity: 1,
})

const style = computed(() => ({
  ...placeDisc(props.cx, props.cy, props.size, props.scene),
  '--glow-max': props.intensity,
  animationDuration: `${props.duration}s`,
  animationDelay: `${props.delay}s`,
}))
</script>

<template>
  <div class="scene-glow" :style="style" aria-hidden="true" />
</template>

<style scoped>
.scene-glow {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;
  /* l'intensité module le dégradé (fixe) : l'animation n'a que des opacités simples, gérées par le GPU */
  background: radial-gradient(closest-side, rgb(255 185 90 / calc(0.32 * var(--glow-max))), rgb(255 140 50 / calc(0.14 * var(--glow-max))) 45%, transparent);
  opacity: 0.8;
  animation: scene-glow 2.9s ease-in-out infinite;
  animation-play-state: var(--scene-play, running);
}
@keyframes scene-glow {
  0%   { opacity: 0.8; }
  11%  { opacity: 0.62; }
  19%  { opacity: 0.9; }
  30%  { opacity: 0.72; }
  38%  { opacity: 1; }
  47%  { opacity: 0.66; }
  58%  { opacity: 0.86; }
  69%  { opacity: 0.58; }
  77%  { opacity: 0.92; }
  88%  { opacity: 0.7; }
  100% { opacity: 0.8; }
}
@media (prefers-reduced-motion: reduce) {
  .scene-glow { animation: none; }
}
</style>
