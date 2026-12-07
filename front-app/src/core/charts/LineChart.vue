<script setup lang="ts">
/**
 * Courbes en SVG, communes à tous les jeux (ex. vies par manche au Tarot).
 *
 * - Les courbes se dessinent colonne par colonne (manche par manche), avec la pastille de chaque
 *   joueur en tête de sa courbe. Joueurs à égalité : pastilles côte à côte (elles glissent en place).
 * - Les couleurs sont celles des joueurs : chaque courbe a aussi son propre trait, et la pastille
 *   porte les initiales, pour ne pas dépendre de la couleur seule.
 * - Survol / toucher : repère vertical calé sur la colonne la plus proche, avec toutes les valeurs.
 */
import { reducedMotion } from '@/core/settings/usePlayerSettings'
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import VIcon from '@/components/VIcon.vue'

export interface LineSeries {
  id: string
  name: string
  color: string
  values: number[]
  /** courbe mise en avant (ex. le joueur local) */
  highlight?: boolean
}

const props = withDefaults(defineProps<{
  columns: string[]
  series: LineSeries[]
  /** maximum de l'axe Y (sinon : plus grande valeur) */
  yMax?: number
  unit?: string
  /** icône (src/assets/icons) affichée après la valeur dans l'infobulle, ex. 'heart' */
  unitIcon?: string
  label?: string
  /** dessin progressif colonne par colonne */
  animate?: boolean
}>(), { unit: '', label: 'Graphique', animate: true })

// géométrie (unités SVG ; le SVG s'adapte à la largeur disponible)
const W = 560
const H = 236
const PAD = { top: 16, right: 44, bottom: 26, left: 30 }
const plotW = W - PAD.left - PAD.right
const plotH = H - PAD.top - PAD.bottom
const R = 9 // rayon des pastilles
const SPREAD = 13 // écart entre pastilles à égalité

const DASHES = ['', '7 4', '2 4', '10 3 2 3', '4 3']

const last = computed(() => Math.max(0, props.columns.length - 1))
const max = computed(() => Math.max(1, props.yMax ?? Math.max(0, ...props.series.flatMap((s) => s.values))))
const x = (i: number) => PAD.left + (last.value ? (i * plotW) / last.value : plotW / 2)
const y = (v: number) => PAD.top + plotH - (v / max.value) * plotH
// léger décalage vertical par courbe : deux joueurs aux mêmes vies gardent chacun leur trait visible
const offset = (k: number) => (k - (props.series.length - 1) / 2) * 2.2

const ticks = computed(() => {
  const step = max.value <= 6 ? 1 : max.value <= 12 ? 2 : 5
  const out: number[] = []
  for (let v = 0; v <= max.value; v += step) out.push(v)
  return out
})
// libellés de l'axe X : un sur n quand il y a beaucoup de colonnes
const xEvery = computed(() => Math.max(1, Math.ceil(props.columns.length / 9)))

/* ---------- animation : progress = position en colonnes (0 → last) ---------- */
const progress = ref(0)
const playing = ref(false)

// ~0,6 s par manche, 9 s au plus pour toute la partie ; chaque segment ralentit à l'arrivée
const stepMs = computed(() => Math.min(650, Math.max(220, 9000 / Math.max(1, last.value))))
const ease = (t: number) => (t < 0.5 ? 2 * t * t : 1 - (-2 * t + 2) ** 2 / 2)

/** Valeur d'une courbe à la position p (interpolée entre deux colonnes). */
function valueAt(values: number[], p: number) {
  const i = Math.floor(p)
  const a = values[i] ?? values[values.length - 1] ?? 0
  const b = values[i + 1] ?? a
  const f = p - i
  return a + (b - a) * f
}

/* ---------- pastilles : position animée, écart lissé quand des joueurs sont à égalité ---------- */
const spread = ref<Record<string, number>>({})

function targetSpread(): Record<string, number> {
  const heads = props.series.map((s, k) => ({ id: s.id, k, y: y(valueAt(s.values, progress.value)) }))
    .sort((a, b) => a.y - b.y || a.k - b.k)
  const out: Record<string, number> = {}
  // groupes de pastilles qui se chevaucheraient (même hauteur, à peu près)
  let group: typeof heads = []
  const hx = x(progress.value)
  const flush = () => {
    const sorted = [...group].sort((a, b) => a.k - b.k)
    const half = ((sorted.length - 1) / 2) * SPREAD
    // le groupe reste dans le graphique (pas sur l'axe des vies au départ, ni hors cadre à la fin)
    const shift = Math.max(0, PAD.left + R - (hx - half)) - Math.max(0, hx + half - (W - R))
    sorted.forEach((h, j) => { out[h.id] = (j - (sorted.length - 1) / 2) * SPREAD + shift })
    group = []
  }
  for (const h of heads) {
    if (group.length && h.y - group[group.length - 1]!.y > R * 1.4) flush()
    group.push(h)
  }
  flush()
  return out
}

let raf = 0
let start = 0

function frame(now: number) {
  let moving = false
  if (playing.value) {
    const t = (now - start) / stepMs.value
    const seg = Math.floor(t)
    // petite pause sur chaque colonne avant de repartir
    progress.value = Math.min(last.value, seg + ease(Math.min(1, (t - seg) / 0.82)))
    if (progress.value >= last.value) playing.value = false
    else moving = true
  }
  // l'écart des pastilles glisse vers sa cible
  const target = targetSpread()
  const next: Record<string, number> = {}
  for (const id of Object.keys(target)) {
    const cur = spread.value[id] ?? target[id]!
    const v = cur + (target[id]! - cur) * 0.2
    next[id] = Math.abs(target[id]! - v) < 0.1 ? target[id]! : v
    if (next[id] !== target[id]) moving = true
  }
  spread.value = next
  raf = moving ? requestAnimationFrame(frame) : 0
}

function play() {
  cancelAnimationFrame(raf)
  if (!props.animate || reducedMotion() || !last.value) {
    playing.value = false
    progress.value = last.value
    spread.value = {}
    raf = requestAnimationFrame(frame)
    return
  }
  progress.value = 0
  playing.value = true
  start = performance.now()
  raf = requestAnimationFrame(frame)
}

onMounted(play)
watch(() => [props.columns.length, props.series.length], play)
onBeforeUnmount(() => cancelAnimationFrame(raf))

/* ---------- tracés ---------- */
const lines = computed(() => props.series.map((s, k) => {
  const p = progress.value
  const full = Math.floor(p)
  const pts: [number, number][] = []
  for (let i = 0; i <= full && i < s.values.length; i++) pts.push([x(i), y(s.values[i]!) + offset(k)])
  if (p > full) pts.push([x(p), y(valueAt(s.values, p)) + offset(k)])
  const head = pts[pts.length - 1] ?? [x(0), y(0)]
  const value = valueAt(s.values, p)
  return {
    ...s,
    dash: DASHES[k % DASHES.length],
    d: pts.map(([px, py], i) => `${i ? 'L' : 'M'}${px.toFixed(1)},${py.toFixed(1)}`).join(' '),
    hx: head[0] + (spread.value[s.id] ?? 0),
    hy: y(value),
    out: Math.round(value) <= 0,
    initials: s.name.slice(0, 2).toUpperCase(),
  }
}))
// pastilles : la mise en avant au premier plan
const heads = computed(() => [...lines.value].sort((a, b) => Number(!!a.highlight) - Number(!!b.highlight)))

/* ---------- survol (limité à ce qui est déjà dessiné) ---------- */
const svgEl = ref<SVGSVGElement>()
const hover = ref<number | null>(null)

function onPointer(e: PointerEvent) {
  const el = svgEl.value
  if (!el || !props.columns.length) return
  const rect = el.getBoundingClientRect()
  const px = ((e.clientX - rect.left) / rect.width) * W
  const step = last.value ? plotW / last.value : 1
  hover.value = Math.min(Math.floor(progress.value), Math.max(0, Math.round((px - PAD.left) / step)))
}

const tooltip = computed(() => {
  const i = hover.value
  if (i === null) return null
  const rows = props.series
    .map((s, k) => ({ id: s.id, name: s.name, color: s.color, dash: DASHES[k % DASHES.length], value: s.values[i] ?? 0 }))
    .sort((a, b) => b.value - a.value)
  const left = (x(i) / W) * 100
  return { i, label: props.columns[i], rows, left, flip: left > 60 }
})
</script>

<template>
  <figure class="lc">
    <div class="lc-plot">
      <svg
        ref="svgEl" :viewBox="`0 0 ${W} ${H}`" role="img" :aria-label="label"
        @pointermove="onPointer" @pointerdown="onPointer" @pointerleave="hover = null"
      >
        <!-- grille et axe Y -->
        <g class="grid">
          <g v-for="t in ticks" :key="t">
            <line :x1="PAD.left" :x2="PAD.left + plotW" :y1="y(t)" :y2="y(t)" />
            <text :x="PAD.left - 8" :y="y(t)" dy="0.32em" text-anchor="end">{{ t }}</text>
          </g>
        </g>
        <!-- axe X : les colonnes s'allument au passage des courbes -->
        <g class="axis-x">
          <template v-for="(c, i) in columns" :key="i">
            <text
              v-if="i % xEvery === 0 || i === columns.length - 1"
              :x="x(i)" :y="H - 8" text-anchor="middle" :class="{ on: i <= progress }"
            >{{ c }}</text>
          </template>
        </g>

        <!-- repère de survol -->
        <line v-if="tooltip" class="crosshair" :x1="x(tooltip.i)" :x2="x(tooltip.i)" :y1="PAD.top" :y2="PAD.top + plotH" />

        <!-- courbes (la mise en avant est dessinée en dernier, au-dessus) -->
        <g class="lines">
          <path
            v-for="l in heads" :key="l.id"
            :d="l.d" :stroke="l.color" :stroke-dasharray="l.dash" :class="{ hl: l.highlight }"
          />
        </g>
        <g v-if="tooltip" class="dots">
          <circle
            v-for="(l, k) in lines" :key="l.id"
            :cx="x(tooltip.i)" :cy="y(l.values[tooltip.i] ?? 0) + offset(k)" r="4" :fill="l.color"
          />
        </g>

        <!-- pastilles des joueurs en tête de courbe -->
        <g class="heads" aria-hidden="true">
          <g
            v-for="h in heads" :key="h.id" class="head"
            :class="{ hl: h.highlight, out: h.out }" :transform="`translate(${h.hx.toFixed(1)} ${h.hy.toFixed(1)})`"
          >
            <circle :r="R" :fill="h.color" />
            <text dy="0.35em" text-anchor="middle">{{ h.initials }}</text>
          </g>
        </g>
      </svg>

      <div
        v-if="tooltip" class="lc-tip" :class="{ flip: tooltip.flip }"
        :style="{ left: `${tooltip.left}%` }" role="status"
      >
        <div class="lc-tip-title">{{ tooltip.label }}</div>
        <div v-for="r in tooltip.rows" :key="r.id" class="lc-tip-row">
          <svg width="16" height="6" aria-hidden="true"><line x1="0" x2="16" y1="3" y2="3" :stroke="r.color" :stroke-dasharray="r.dash" stroke-width="2.5" /></svg>
          <b>{{ r.value }}{{ unit }}<VIcon v-if="unitIcon" :name="unitIcon" class="lc-unit-icon" /></b>
          <span>{{ r.name }}</span>
        </div>
      </div>

      <button v-if="animate && !playing && last > 0" type="button" class="lc-replay" title="Revoir l'animation" @click="play">
        <VIcon name="replay" /> <span>Revoir</span>
      </button>
    </div>

    <!-- légende -->
    <figcaption class="lc-legend">
      <span v-for="l in lines" :key="l.id" class="lc-key" :class="{ hl: l.highlight }">
        <svg width="20" height="6" aria-hidden="true"><line x1="0" x2="20" y1="3" y2="3" :stroke="l.color" :stroke-dasharray="l.dash" stroke-width="2.5" /></svg>
        {{ l.name }}
      </span>
    </figcaption>
  </figure>
</template>

<style scoped>
.lc { margin: 0; }
.lc-plot { position: relative; }
/* le graphique seulement (pas les icônes VIcon ni les échantillons de trait de la légende / bulle) */
.lc-plot > svg { display: block; width: 100%; height: auto; touch-action: pan-y; overflow: visible; }

.grid line { stroke: color-mix(in srgb, var(--color-parchment-50) 10%, transparent); stroke-width: 1; }
.grid text, .axis-x text { fill: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); font-size: 11px; font-variant-numeric: tabular-nums; }
.axis-x text { fill: color-mix(in srgb, var(--color-parchment-50) 25%, transparent); transition: fill 0.3s; }
.axis-x text.on { fill: color-mix(in srgb, var(--color-parchment-50) 60%, transparent); }
.crosshair { stroke: color-mix(in srgb, var(--color-parchment-50) 45%, transparent); stroke-width: 1; }

.lines path { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; opacity: 0.85; }
.lines path.hl { stroke-width: 3; opacity: 1; }
.dots circle { stroke: var(--color-ink-900); stroke-width: 2; }

.head circle { stroke: var(--color-ink-900); stroke-width: 2; }
.head.hl circle { stroke: var(--color-gold-200); stroke-width: 2.5; }
.head text { fill: var(--color-white); font-size: 8.5px; font-weight: 800; letter-spacing: -0.02em; pointer-events: none; }
.head.out { opacity: 0.45; }

.lc-tip {
  position: absolute; top: 4px; transform: translateX(10px);
  min-width: 120px; padding: 6px 9px; border-radius: 8px; pointer-events: none;
  background: color-mix(in srgb, var(--color-ink-975) 94%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 60%, transparent);
  font-size: 12px; text-align: left; white-space: nowrap; z-index: 1;
}
.lc-tip.flip { transform: translateX(calc(-100% - 10px)); }
.lc-unit-icon { margin-left: 1px; color: var(--color-ruby-500); }
.lc-tip-title { font-size: 10.5px; letter-spacing: 0.06em; color: var(--color-gold-300); margin-bottom: 3px; }
.lc-tip-row { display: flex; align-items: center; gap: 6px; line-height: 1.5; }
.lc-tip-row b { min-width: 18px; text-align: right; font-variant-numeric: tabular-nums; color: var(--color-parchment-50); }
.lc-tip-row span { color: color-mix(in srgb, var(--color-parchment-50) 70%, transparent); }

.lc-replay {
  position: absolute; top: -2px; right: 0;
  padding: 2px 8px; border-radius: 999px; cursor: pointer;
  background: color-mix(in srgb, var(--color-black) 30%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
  color: var(--color-gold-300); font: inherit; font-size: 11px;
}
.lc-replay:hover { color: var(--color-gold-200); border-color: var(--color-gold-500); }

.lc-legend { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 14px; margin-top: 4px; font-size: 12px; color: color-mix(in srgb, var(--color-parchment-50) 80%, transparent); }
.lc-key { display: inline-flex; align-items: center; gap: 5px; }
.lc-key.hl { color: var(--color-gold-200); font-weight: 700; }
</style>
