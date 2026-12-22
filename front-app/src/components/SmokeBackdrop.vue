<script setup lang="ts">
/**
 * Fond de fumée noire épaisse (fiche d'un jeu et lobby, posé par App.vue : il reste d'une page à
 * l'autre) : une fumée qui tourne et s'étire lentement vers le
 * haut, éclairée par en dessous d'une lueur chaude (le cachot, ses torches). Calculée par la carte
 * graphique (WebGL, bruit fractal déformé), en basse résolution puis agrandie : légère, y compris
 * sur téléphone. Fixe (ne défile pas avec le contenu).
 *  - en pause quand l'onglet est caché ; immobile si les animations sont réduites ;
 *  - sans WebGL : un dégradé sombre ;
 *  - épaisseur réglée par les pages (cf. composables/smoke : ouverture, épaississement).
 */
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import { smokeDensity } from '@/composables/smoke'
import { createSmokeGl, type SmokeGl } from '@/core/smoke/smokeGl'

const canvas = ref<HTMLCanvasElement | null>(null)
const fallback = ref(false)

/** résolution de calcul : 1/3 de l'écran (la fumée est floue par nature) */
const SCALE = 1 / 3

let smoke: SmokeGl | null = null
let raf = 0
let start = 0
let lastFrame = 0
let resizer: ResizeObserver | null = null

function draw(now: number) {
  const el = canvas.value
  if (!smoke || !el) return
  const w = Math.max(1, Math.round(el.clientWidth * SCALE))
  const h = Math.max(1, Math.round(el.clientHeight * SCALE))
  // mouvement réduit : une image fixe (pas d'ouverture animée non plus)
  smoke.draw(w, h, reducedMotion() ? 40 : 40 + (now - start) / 1000, reducedMotion() ? 1 : smokeDensity(now))
}

function loop(now: number) {
  raf = requestAnimationFrame(loop)
  // ~30 images/s suffisent à une fumée lente ; rien quand l'onglet est caché
  if (document.hidden || now - lastFrame < 33) return
  lastFrame = now
  draw(now)
}

onMounted(() => {
  const el = canvas.value
  smoke = el ? createSmokeGl(el) : null
  if (!el || !smoke) { fallback.value = true; return }
  start = performance.now()
  draw(start)
  resizer = new ResizeObserver(() => draw(performance.now()))
  resizer.observe(el)
  if (!reducedMotion()) raf = requestAnimationFrame(loop)
})

onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  resizer?.disconnect()
  smoke?.lose()
  smoke = null
})
</script>

<template>
  <div class="smoke" aria-hidden="true">
    <canvas v-if="!fallback" ref="canvas" class="smoke__canvas" />
    <div v-else class="smoke__fallback" />
  </div>
</template>

<style scoped>
.smoke { position: fixed; inset: 0; height: 100lvh; z-index: 0; pointer-events: none; background: #030202; }
.smoke__canvas { display: block; width: 100%; height: 100%; }
.smoke__fallback {
  position: absolute; inset: 0;
  background:
    radial-gradient(ellipse 90% 60% at 50% 110%, rgb(128 51 13 / 0.22), transparent 70%),
    radial-gradient(ellipse 60% 50% at 30% 40%, rgb(40 36 34 / 0.6), transparent 70%),
    radial-gradient(ellipse 60% 50% at 75% 60%, rgb(32 29 28 / 0.6), transparent 70%),
    #030202;
}
</style>
