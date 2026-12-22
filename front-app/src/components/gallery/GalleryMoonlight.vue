<script setup lang="ts">
/**
 * Clair de lune de la galerie : par la fenêtre à barreaux (haut gauche), une lumière ambrée traverse
 * la pièce en rayon jusqu'au sol, où se dessinent les barreaux ; un peu de poussière y flotte.
 * Invisible tant que les torches brûlent, il prend le dessus quand on les éteint (`strength`,
 * 0 à 1). À placer dans le SceneFrame de la galerie, au-dessus du voile sombre (calque 3, cf.
 * SceneTorch).
 */
import { computed } from 'vue'
import { placeDisc, type SceneSize } from '@/components/scene/scene'

const props = defineProps<{
  scene: SceneSize
  /** force du clair de lune (0 à 1) */
  strength: number
}>()

const pct = (v: number, total: number) => `${(v / total) * 100}%`
const point = ([x, y]: [number, number]) => `${pct(x, props.scene.w)} ${pct(y, props.scene.h)}`

/** Rayon : de l'ouverture de la fenêtre (mur de gauche) vers l'intérieur de la pièce, jusqu'au sol (px de l'image) */
const BEAM: [number, number][] = [[150, 92], [258, 102], [740, 690], [410, 722]]
const beamStyle = computed(() => ({ clipPath: `polygon(${BEAM.map(point).join(', ')})` }))

/** Lueur de la fenêtre ; tache de lumière au sol, où se dessinent les barreaux */
const windowStyle = computed(() => placeDisc(190, 120, 300, props.scene))
const pool = { x: 385, y: 632, w: 380, h: 112 }
const poolStyle = computed(() => ({
  left: pct(pool.x, props.scene.w),
  top: pct(pool.y, props.scene.h),
  width: pct(pool.w, props.scene.w),
  height: pct(pool.h, props.scene.h),
}))

/** Poussière dans le rayon : répartie le long de son axe (fenêtre → sol), un peu de part et d'autre */
const AXIS = { from: [205, 115], to: [575, 690] } as const
const MOTES = [
  [0.12, -10, 9, 0], [0.2, 14, 11, -3], [0.3, -6, 8, -5], [0.38, 18, 12, -2], [0.46, -16, 10, -7],
  [0.55, 8, 9, -4], [0.63, -12, 13, -9], [0.72, 20, 11, -6], [0.8, -4, 10, -8], [0.88, 12, 12, -1],
] as const
const motes = computed(() => MOTES.map(([t, offset, duration, delay]) => ({
  left: pct(AXIS.from[0] + (AXIS.to[0] - AXIS.from[0]) * t + offset, props.scene.w),
  top: pct(AXIS.from[1] + (AXIS.to[1] - AXIS.from[1]) * t - offset * 0.6, props.scene.h),
  animationDuration: `${duration}s`,
  animationDelay: `${delay}s`,
})))
</script>

<template>
  <div class="moonlight" :class="{ 'is-on': strength > 0 }" :style="{ opacity: strength }" aria-hidden="true">
    <!-- léger voile chaud sur toute la pièce : on y voit un peu, sans que ça brille -->
    <div class="moonlight__ambient" />
    <div class="moonlight__window" :style="windowStyle" />
    <!-- flou sur le conteneur (après la découpe) : bords du rayon diffus -->
    <div class="moonlight__beam-soft"><div class="moonlight__beam" :style="beamStyle" /></div>
    <div class="moonlight__pool" :style="poolStyle" />
    <span v-for="(m, i) in motes" :key="i" class="moonlight__mote" :style="m" />
  </div>
</template>

<style scoped>
.moonlight {
  position: absolute;
  inset: 0;
  z-index: 3;
  pointer-events: none;
  mix-blend-mode: screen;
  transition: opacity 1.4s ease;
}

.moonlight__ambient {
  position: absolute;
  inset: 0;
  background: radial-gradient(ellipse 80% 70% at 40% 55%, rgb(255 170 110 / 0.09), rgb(255 150 90 / 0.04) 60%, transparent);
}
.moonlight__window {
  position: absolute;
  border-radius: 50%;
  background: radial-gradient(closest-side, rgb(255 215 160 / 0.45), rgb(255 170 100 / 0.16) 45%, transparent);
}

/* rayon : plus fort près de la fenêtre, il se dilue vers le sol */
.moonlight__beam-soft {
  position: absolute;
  inset: 0;
  filter: blur(calc(18px * var(--scene-scale, 1)));
}
.moonlight__beam {
  position: absolute;
  inset: 0;
  background: linear-gradient(135deg,
    rgb(255 210 150 / 0.2) 5%,
    rgb(255 180 115 / 0.1) 45%,
    rgb(255 160 95 / 0.05) 90%);
}

/* tache au sol : la lumière découpée par les barreaux. Barreaux verticaux, lumière venue de la
   fenêtre : leurs ombres s'allongent sur les dalles dans le sens du rayon (bandes parallèles à lui) */
.moonlight__pool {
  position: absolute;
  background: repeating-linear-gradient(59deg,
    rgb(255 205 145 / 0.2) 0 10%,
    rgb(255 205 145 / 0.02) 10% 15%);
  -webkit-mask-image: radial-gradient(closest-side, black 35%, transparent);
  mask-image: radial-gradient(closest-side, black 45%, transparent);
  filter: blur(calc(1px * var(--scene-scale, 1)));
}

/* poussière : de petits points qui dérivent lentement dans le rayon */
.moonlight__mote {
  position: absolute;
  width: calc(3px * var(--scene-scale, 1));
  height: calc(3px * var(--scene-scale, 1));
  border-radius: 50%;
  background: rgb(255 225 180 / 0.7);
  opacity: 0;
}
.moonlight.is-on .moonlight__mote {
  animation: moonlight-mote 10s ease-in-out infinite;
  animation-play-state: var(--scene-play, running);
}
@keyframes moonlight-mote {
  0% { opacity: 0; transform: translate(0, 0); }
  20% { opacity: 0.8; }
  50% { transform: translate(calc(14px * var(--scene-scale, 1)), calc(-10px * var(--scene-scale, 1))); }
  80% { opacity: 0.6; }
  100% { opacity: 0; transform: translate(calc(26px * var(--scene-scale, 1)), calc(18px * var(--scene-scale, 1))); }
}

@media (prefers-reduced-motion: reduce) {
  .moonlight { transition: none; }
  .moonlight.is-on .moonlight__mote { animation: none; opacity: 0.5; }
}
</style>
