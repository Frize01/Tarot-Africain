<script setup lang="ts">
/**
 * Courbes en SVG, communes à tous les jeux (ex. vies par manche au Tarot).
 *
 * - Les courbes se dessinent colonne par colonne (manche par manche), avec la pastille de chaque
 *   joueur en tête de sa courbe. Joueurs à égalité : pastilles côte à côte (elles glissent en place).
 * - Les couleurs sont celles des joueurs : chaque courbe a aussi son propre trait, et la pastille
 *   porte les initiales, pour ne pas dépendre de la couleur seule.
 * - Survol / toucher : repère vertical calé sur la colonne la plus proche, avec toutes les valeurs.
 * - Dessiné à la taille réelle de son conteneur (pas un dessin fixe réduit) : sur mobile, textes et
 *   pastilles gardent leur taille ; la hauteur suit la largeur, dans des bornes.
 * - Légende cliquable : un joueur choisi est mis en avant, les autres courbes s'estompent.
 * - minColWidth : si les colonnes n'ont pas cette largeur, le graphique défile horizontalement (axe des
 *   valeurs fixe à gauche, la vue suit le dessin) ; au doigt, on lit alors les valeurs en touchant, sans glisser.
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
  /** hauteur imposée en px (ex. plein écran) ; sinon proportionnelle à la largeur */
  height?: number
  /** largeur minimale d'une colonne (px) : en dessous, le graphique défile horizontalement ; 0 = jamais */
  minColWidth?: number
  /** en attente (ex. popup par-dessus) : l'animation démarre quand il repasse à false */
  paused?: boolean
}>(), { unit: '', label: 'Graphique', animate: true, minColWidth: 0 })

// géométrie en pixels réels : largeur mesurée, hauteur proportionnelle (bornée)
const plotEl = ref<HTMLElement>()
const width = ref(560)
let resizeObs: ResizeObserver | null = null
const PAD = { top: 16, right: 30, bottom: 26, left: 26 }
/** largeur visible ; largeur dessinée (plus grande si les colonnes doivent défiler) */
const viewW = computed(() => Math.max(260, Math.round(width.value)))
const W = computed(() => Math.max(viewW.value, PAD.left + PAD.right + Math.max(0, props.columns.length - 1) * props.minColWidth))
const scrollable = computed(() => W.value > viewW.value + 1)
const H = computed(() => Math.round(props.height ?? Math.min(260, Math.max(210, viewW.value * 0.42))))
const plotW = computed(() => W.value - PAD.left - PAD.right)
const plotH = computed(() => H.value - PAD.top - PAD.bottom)
const R = 10 // rayon des pastilles
const SPREAD = 14 // écart entre pastilles à égalité

const DASHES = ['', '7 4', '2 4', '10 3 2 3', '4 3']

const last = computed(() => Math.max(0, props.columns.length - 1))
const max = computed(() => Math.max(1, props.yMax ?? Math.max(0, ...props.series.flatMap((s) => s.values))))
const x = (i: number) => PAD.left + (last.value ? (i * plotW.value) / last.value : plotW.value / 2)
const y = (v: number) => PAD.top + plotH.value - (v / max.value) * plotH.value
// léger décalage vertical par courbe : deux joueurs aux mêmes vies gardent chacun leur trait visible
const offset = (k: number) => (k - (props.series.length - 1) / 2) * 2.2

const ticks = computed(() => {
  const step = max.value <= 6 ? 1 : max.value <= 12 ? 2 : 5
  const out: number[] = []
  for (let v = 0; v <= max.value; v += step) out.push(v)
  return out
})
// libellés de l'axe X : un sur n quand ils n'ont pas la place (~46 px chacun)
const xEvery = computed(() => Math.max(1, Math.ceil(props.columns.length / Math.max(3, Math.floor(plotW.value / 46)))))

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
    const shift = Math.max(0, PAD.left + R - (hx - half)) - Math.max(0, hx + half - (W.value - R))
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
    // graphique qui défile : la vue suit la tête des courbes
    const sc = scrollEl.value
    if (scrollable.value && sc) sc.scrollLeft = Math.max(0, x(progress.value) - sc.clientWidth * 0.7)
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
  if (props.paused) { playing.value = false; return }
  playing.value = true
  start = performance.now()
  raf = requestAnimationFrame(frame)
}

onMounted(() => {
  if (plotEl.value) {
    width.value = plotEl.value.clientWidth || width.value
    resizeObs = new ResizeObserver(([e]) => { if (e) width.value = e.contentRect.width })
    resizeObs.observe(plotEl.value)
  }
  play()
})
watch(() => [props.columns.length, props.series.length], play)
watch(() => props.paused, (p) => { if (!p) play() })
// largeur changée : les pastilles se recalent
watch(width, () => { if (!raf) raf = requestAnimationFrame(frame) })
onBeforeUnmount(() => {
  cancelAnimationFrame(raf)
  resizeObs?.disconnect()
})

/* ---------- mise en avant d'un joueur (légende cliquable) ---------- */
const focus = ref<string | null>(null)
const toggleFocus = (id: string) => { focus.value = focus.value === id ? null : id }
const dimmed = (id: string) => focus.value !== null && focus.value !== id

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
const heads = computed(() => [...lines.value].sort((a, b) =>
  Number(a.id === focus.value) - Number(b.id === focus.value) || Number(!!a.highlight) - Number(!!b.highlight)))

/* ---------- survol (limité à ce qui est déjà dessiné) ---------- */
const svgEl = ref<SVGSVGElement>()
const scrollEl = ref<HTMLElement>()
const hover = ref<number | null>(null)

function onPointer(e: PointerEvent) {
  const el = svgEl.value
  if (!el || !props.columns.length) return
  // graphique qui défile : au doigt, glisser fait défiler ; on lit une manche en la touchant
  if (scrollable.value && e.pointerType === 'touch' && e.type === 'pointermove') return
  const rect = el.getBoundingClientRect()
  const px = ((e.clientX - rect.left) / rect.width) * W.value
  const step = last.value ? plotW.value / last.value : 1
  hover.value = Math.min(Math.floor(progress.value), Math.max(0, Math.round((px - PAD.left) / step)))
}

const tooltip = computed(() => {
  const i = hover.value
  if (i === null) return null
  const rows = props.series
    .map((s, k) => ({ id: s.id, name: s.name, color: s.color, dash: DASHES[k % DASHES.length], value: s.values[i] ?? 0 }))
    .sort((a, b) => b.value - a.value)
  const left = (x(i) / W.value) * 100
  return { i, label: props.columns[i], rows, left, flip: left > 60 }
})
</script>

<template>
  <figure class="lc">
    <div ref="plotEl" class="lc-plot">
      <div ref="scrollEl" class="lc-scroll" :class="{ scrolling: scrollable }">
        <div class="lc-canvas" :style="{ width: `${W}px` }">
          <svg
            ref="svgEl" :viewBox="`0 0 ${W} ${H}`" role="img" :aria-label="label"
            @pointermove="onPointer" @pointerdown="onPointer" @pointerleave="hover = null"
          >
            <!-- grille et axe Y -->
            <g class="grid">
              <g v-for="t in ticks" :key="t">
                <line :x1="PAD.left" :x2="PAD.left + plotW" :y1="y(t)" :y2="y(t)" />
                <text v-if="!scrollable" :x="PAD.left - 8" :y="y(t)" dy="0.32em" text-anchor="end">{{ t }}</text>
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
                :d="l.d" :stroke="l.color" :stroke-dasharray="l.dash"
                :class="{ hl: focus ? l.id === focus : l.highlight, dim: dimmed(l.id) }"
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
                :class="{ hl: h.highlight, out: h.out, dim: dimmed(h.id) }" :transform="`translate(${h.hx.toFixed(1)} ${h.hy.toFixed(1)})`"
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
        </div>
      </div>

      <!-- graphique qui défile : l'axe des valeurs reste fixe à gauche -->
      <div v-if="scrollable" class="lc-yaxis" :style="{ width: `${PAD.left + 4}px`, height: `${H}px` }" aria-hidden="true">
        <span v-for="t in ticks" :key="t" :style="{ top: `${y(t)}px`, right: '8px' }">{{ t }}</span>
      </div>

      <button v-if="animate && !playing && !paused && last > 0" type="button" class="lc-replay" title="Revoir l'animation" @click="play">
        <VIcon name="replay" /> <span>Revoir</span>
      </button>
    </div>

    <!-- légende -->
    <figcaption class="lc-legend">
      <button
        v-for="l in lines" :key="l.id" type="button" class="lc-key"
        :class="{ hl: l.highlight, on: focus === l.id, dim: dimmed(l.id) }" :aria-pressed="focus === l.id"
        :title="focus === l.id ? 'Revoir tous les joueurs' : `Mettre ${l.name} en avant`"
        @click="toggleFocus(l.id)"
      >
        <svg width="20" height="6" aria-hidden="true"><line x1="0" x2="20" y1="3" y2="3" :stroke="l.color" :stroke-dasharray="l.dash" stroke-width="2.5" /></svg>
        {{ l.name }}
      </button>
    </figcaption>
  </figure>
</template>

<style scoped>
.lc { margin: 0; }
.lc-plot { position: relative; }
/* le graphique seulement (pas les icônes VIcon ni les échantillons de trait de la légende / bulle) */
.lc-canvas > svg { display: block; width: 100%; height: auto; touch-action: pan-y; overflow: visible; }
.lc-scroll { min-width: 0; }
.lc-canvas { position: relative; min-width: 100%; }
/* au-delà de la largeur : défilement horizontal (glisser), sans barre visible */
.lc-scroll.scrolling { overflow-x: auto; overscroll-behavior-x: contain; scrollbar-width: none; }
.lc-scroll.scrolling::-webkit-scrollbar { display: none; }
.lc-scroll.scrolling .lc-canvas > svg { touch-action: pan-x pan-y; }
.lc-yaxis {
  position: absolute; top: 0; left: 0; pointer-events: none;
  background: linear-gradient(90deg, var(--color-ink-900) 70%, transparent);
}
.lc-yaxis span {
  position: absolute; transform: translateY(-50%); font-size: 11px; font-variant-numeric: tabular-nums;
  color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent);
}

.grid line { stroke: color-mix(in srgb, var(--color-parchment-50) 10%, transparent); stroke-width: 1; }
.grid text, .axis-x text { fill: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); font-size: 11px; font-variant-numeric: tabular-nums; }
.axis-x text { fill: color-mix(in srgb, var(--color-parchment-50) 25%, transparent); transition: fill 0.3s; }
.axis-x text.on { fill: color-mix(in srgb, var(--color-parchment-50) 60%, transparent); }
.crosshair { stroke: color-mix(in srgb, var(--color-parchment-50) 45%, transparent); stroke-width: 1; }

.lines path { fill: none; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; opacity: 0.85; }
.lines path.hl { stroke-width: 3; opacity: 1; }
.lines path, .head { transition: opacity 0.25s; }
.lines path.dim, .head.dim { opacity: 0.12; }
.dots circle { stroke: var(--color-ink-900); stroke-width: 2; }

.head circle { stroke: var(--color-ink-900); stroke-width: 2; }
.head.hl circle { stroke: var(--color-gold-200); stroke-width: 2.5; }
.head text { fill: var(--color-white); font-size: 9px; font-weight: 800; letter-spacing: -0.02em; pointer-events: none; }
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
.lc-key {
  display: inline-flex; align-items: center; gap: 5px; padding: 3px 8px; border-radius: 999px; cursor: pointer;
  border: 1px solid transparent; font: inherit; color: inherit; transition: opacity 0.2s, border-color 0.2s, background 0.2s;
}
.lc-key.hl { color: var(--color-gold-200); font-weight: 700; }
.lc-key.on { border-color: color-mix(in srgb, var(--color-gold-500) 70%, transparent); background: color-mix(in srgb, var(--color-gold-500) 12%, transparent); }
.lc-key.dim { opacity: 0.45; }
.lc-key:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 1px; }
</style>
