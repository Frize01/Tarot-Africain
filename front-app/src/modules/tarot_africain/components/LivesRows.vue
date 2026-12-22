<script setup lang="ts">
/**
 * Vies au fil des manches, une ligne par joueur (lisible sur mobile) : son nom, une petite courbe en
 * escalier de ses vies (une marche par manche), et ses vies à la fin — ou la manche où il est tombé.
 * Toutes les lignes partagent le même axe des manches, dans l'ordre du classement.
 * Animation : les lignes se dessinent ensemble, manche par manche (les vies tombent à chaque marche,
 * le compteur de droite suit) ; « Revoir » la rejoue.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import VIcon from '@/components/VIcon.vue'
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import type { SummaryPlayer } from '../summary'

const props = defineProps<{
  players: SummaryPlayer[]
  columns: { label: string }[]
  startLives: number
  colorOf: (id: string) => string
  myId: string
  /** en attente (ex. popup par-dessus) : l'animation démarre quand il repasse à false */
  paused?: boolean
}>()

const last = computed(() => Math.max(1, props.columns.length - 1))
/** abscisse d'une colonne, en % de la largeur de la courbe */
const px = (i: number) => (i / last.value) * 100
/** ordonnée d'un nombre de vies (viewBox 0..100, 0 vie en bas) */
const py = (v: number) => 92 - (Math.max(0, v) / Math.max(1, props.startLives)) * 84

/* ---------- animation : progress = position en colonnes (0 → last) ---------- */
const progress = ref(0)
const playing = ref(false)
// ~0,45 s par manche, 6 s au plus pour toute la partie
const stepMs = computed(() => Math.min(550, Math.max(220, 6000 / last.value)))
const DROP = 0.3 // dernière part de chaque manche : la marche descend
let raf = 0
let start = 0

function frame(now: number) {
  progress.value = Math.min(last.value, (now - start) / stepMs.value)
  if (progress.value < last.value) raf = requestAnimationFrame(frame)
  else { playing.value = false; raf = 0 }
}
function play() {
  cancelAnimationFrame(raf)
  if (reducedMotion()) { progress.value = last.value; playing.value = false; return }
  progress.value = 0
  if (props.paused) { playing.value = false; return }
  playing.value = true
  start = performance.now()
  raf = requestAnimationFrame(frame)
}
onMounted(play)
watch(() => [props.players.length, props.columns.length], play)
watch(() => props.paused, (p) => { if (!p) play() })
onBeforeUnmount(() => cancelAnimationFrame(raf))

/** colonne atteinte (sa marche est descendue) */
const reached = computed(() => Math.floor(progress.value + 1e-6))

const rows = computed(() => props.players.map((p) => {
  const p0 = progress.value
  const full = Math.min(reached.value, p.lives.length - 1)
  const at = (i: number) => p.lives[i] ?? p.lives[p.lives.length - 1] ?? 0
  const parts = [`M0,${py(at(0))}`]
  for (let i = 1; i <= full; i++) parts.push(`H${px(i)}`, `V${py(at(i))}`)
  let headX = px(full)
  let headY = py(at(full))
  // manche en cours : on avance à plat, puis la marche descend vers la valeur suivante
  const f = p0 - full
  if (full < p.lives.length - 1 && f > 0) {
    const run = Math.min(1, f / (1 - DROP))
    headX = px(full + run)
    parts.push(`H${headX}`)
    if (f > 1 - DROP) {
      const t = (f - (1 - DROP)) / DROP
      headY = py(at(full) + (at(full + 1) - at(full)) * t)
      parts.push(`V${headY}`)
    }
  }
  const line = parts.join(' ')
  const outAt = p.final <= 0 ? p.lives.findIndex((v) => v <= 0) : -1
  const shown = at(full)
  return {
    ...p,
    color: props.colorOf(p.id),
    line,
    area: `${line} V100 H0 Z`,
    endX: headX,
    endY: headY,
    shown,
    out: outAt > 0 && full >= outAt,
    outLabel: outAt > 0 ? props.columns[outAt]?.label ?? null : null,
  }
}))
const currentLabel = computed(() => props.columns[reached.value]?.label ?? '')
</script>

<template>
  <div class="lr" role="table" aria-label="Vies de chaque joueur au fil des manches">
    <button v-if="!playing && !paused && last > 0" type="button" class="lr-replay" title="Revoir l'animation" @click="play">
      <VIcon name="replay" /> <span>Revoir</span>
    </button>
    <div v-for="r in rows" :key="r.id" class="lr-row" :class="{ me: r.id === myId, out: r.out }" role="row">
      <span class="lr-name" role="rowheader">
        <span class="lr-dot" :style="{ background: r.color }" aria-hidden="true" />
        <span class="lr-label">{{ r.name }}</span>
        <VIcon v-if="r.isWinner" name="crown" class="lr-crown" title="Gagnant" />
      </span>
      <span class="lr-spark" role="cell" :aria-label="`Vies : ${r.lives.join(', ')}`">
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
          <line class="lr-base" x1="0" x2="100" y1="92" y2="92" />
          <path class="lr-area" :d="r.area" :fill="r.color" />
          <path class="lr-line" :d="r.line" :stroke="r.color" />
        </svg>
        <span class="lr-end" :style="{ left: `${r.endX}%`, top: `${r.endY}%`, background: r.color }" aria-hidden="true" />
      </span>
      <span class="lr-final" role="cell">
        <small v-if="r.out">{{ r.outLabel ? `tombé ${r.outLabel}` : 'éliminé' }}</small>
        <template v-else>{{ r.shown }}<VIcon name="heart" class="lr-heart" /></template>
      </span>
    </div>
    <!-- axe commun des manches -->
    <div class="lr-axis" aria-hidden="true">
      <span>{{ columns[0]?.label }}</span>
      <span :class="{ live: playing }">{{ currentLabel }}</span>
    </div>
  </div>
</template>

<style scoped>
.lr { position: relative; display: flex; flex-direction: column; gap: 4px; }
/* « Revoir » : en haut à droite, sur la ligne du titre de la section */
.lr-replay {
  position: absolute; top: -27px; right: 0; display: inline-flex; align-items: center; gap: 4px;
  padding: 2px 8px; border-radius: 999px; cursor: pointer; font: inherit; font-size: 11px; color: var(--color-gold-300);
  background: color-mix(in srgb, var(--color-black) 30%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
}
.lr-replay:hover { color: var(--color-gold-200); border-color: var(--color-gold-500); }
.lr-row {
  display: grid; grid-template-columns: 78px 1fr 52px; align-items: center; gap: 8px;
  padding: 4px 8px; border-radius: 8px; background: color-mix(in srgb, var(--color-black) 18%, transparent);
}
.lr-row.me { background: color-mix(in srgb, var(--color-gold-200) 9%, transparent); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--color-gold-200) 45%, transparent); }
.lr-name { display: flex; align-items: center; gap: 5px; min-width: 0; font-size: 13px; }
.lr-row.me .lr-name { color: var(--color-gold-200); font-weight: 700; }
.lr-dot { flex-shrink: 0; width: 9px; height: 9px; border-radius: 50%; }
.lr-label { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lr-crown { flex-shrink: 0; width: 12px; height: 12px; color: var(--color-ember-200); }

.lr-spark { position: relative; height: 30px; }
.lr-spark svg { display: block; width: 100%; height: 100%; overflow: visible; }
.lr-base { stroke: color-mix(in srgb, var(--color-parchment-50) 12%, transparent); stroke-width: 1; vector-effect: non-scaling-stroke; }
.lr-area { opacity: 0.16; }
.lr-line { fill: none; stroke-width: 2; stroke-linejoin: round; vector-effect: non-scaling-stroke; }
.lr-row.me .lr-line { stroke-width: 2.75; }
.lr-row { transition: opacity 0.4s; }
.lr-line, .lr-area { transition: opacity 0.4s; }
.lr-row.out .lr-line { opacity: 0.55; }
.lr-row.out .lr-area { opacity: 0.08; }
.lr-end { position: absolute; width: 8px; height: 8px; margin: -4px 0 0 -4px; border-radius: 50%; box-shadow: 0 0 0 2px var(--color-ink-900); }

.lr-final { display: flex; align-items: center; justify-content: flex-end; gap: 2px; font-size: 15px; font-weight: 800; font-variant-numeric: tabular-nums; }
.lr-heart { width: 13px; height: 13px; color: var(--color-ruby-500); }
.lr-final small { font-size: 10.5px; font-weight: 600; white-space: nowrap; color: color-mix(in srgb, var(--color-parchment-50) 50%, transparent); }

.lr-axis .live { color: var(--color-gold-300); }
.lr-axis {
  display: flex; justify-content: space-between; margin: 0 68px 0 94px; font-size: 10.5px;
  color: color-mix(in srgb, var(--color-parchment-50) 45%, transparent);
}
</style>
