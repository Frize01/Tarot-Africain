<script setup lang="ts">
/**
 * Inventaire (zone latérale de la navbar) : tout ce qui s'obtient, obtenu ou encore verrouillé.
 *  - Succès : la grille des blasons ;
 *  - Titres : choisir celui affiché sous le pseudo, les autres avec comment les obtenir ;
 *  - Cosmétiques : une barre des éléments du personnage (teint, coiffure, chapeau…) ; pour celui
 *    choisi, ses objets en cartes à vignette, puis les couleurs qu'il peut prendre (une couleur
 *    portable à plusieurs endroits apparaît sous chacun). Touché : aperçu 3D qui tourne, en bas.
 * Toucher un élément affiche son détail en bas de la zone.
 */
import { computed, defineAsyncComponent, onBeforeUnmount, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { AchievementDetail, AchievementGrid, titleEffectClass, useMyRewards, type Achievement } from '@/rewards'
import { useCosmetics, type CosmeticItem } from '@/composables/useCosmetics'
import VSkeleton from '@/components/VSkeleton.vue'
import VIcon from '@/components/VIcon.vue'
import CosmeticThumb from '@/components/CosmeticThumb.vue'
// aperçu 3D d'un cosmétique : three.js n'est chargé qu'au premier élément touché
const CosmeticPreview = defineAsyncComponent(() => import('@/components/CosmeticPreview.vue'))

type Tab = 'achievements' | 'titles' | 'cosmetics'

const rewards = useMyRewards()
const cosmetics = useCosmetics()
const toast = useToast()
cosmetics.refresh()

const tab = ref<Tab>('achievements')

/* succès */
const selectedAchievement = ref<Achievement | null>(null)

/* titres */
async function pickTitle(id: number | null) {
  const res = await rewards.setActiveTitle(id)
  if (!res.success) toast.error(res.message || 'Impossible de changer de titre')
}

/* cosmétiques */
const CATEGORIES: Record<string, string> = {
  skin: 'Teints', mood: 'Humeurs', hair: 'Coiffures', hat: 'Chapeaux', beard: 'Barbes', mustache: 'Moustache',
  glasses: 'Lunettes', neck: 'Au cou', build: 'Carrures', color: 'Couleurs',
}
/** tout le catalogue : les éléments gratuits (débloqués d'office) et ceux qui se gagnent */
const allCosmetics = computed(() => cosmetics.items.value)
/** palette d'une couleur → élément sous lequel la ranger (cf. App\Cosmetics\AvatarLook::COLORS) */
const PALETTE_GROUP: Record<string, string> = { hair: 'hair', hat: 'hat', outfit: 'outfit', shirt: 'shirt', accent: 'accent' }
/** éléments du personnage, dans l'ordre d'affichage (icône : cat-<clé>.svg) */
const ELEMENTS: Record<string, string> = {
  skin: 'Teint', mood: 'Humeur', build: 'Carrure', hair: 'Coiffures', hat: 'Chapeaux', beard: 'Barbes',
  mustache: 'Moustache', glasses: 'Lunettes', neck: 'Au cou', outfit: 'Tenue', shirt: 'Chemise', accent: 'Détails',
}
const groups = computed(() => {
  const map = new Map<string, { objects: CosmeticItem[]; colors: CosmeticItem[] }>()
  const at = (key: string) => map.get(key) ?? (map.set(key, { objects: [], colors: [] }), map.get(key)!)
  for (const c of allCosmetics.value) {
    if (c.category !== 'color') { at(c.category).objects.push(c); continue }
    for (const pal of new Set((c.palettes ?? []).map((p) => PALETTE_GROUP[p] ?? p))) at(pal).colors.push(c)
  }
  const order = Object.keys(ELEMENTS)
  return [...map.entries()]
    .sort(([a], [b]) => (order.indexOf(a) + 1 || 99) - (order.indexOf(b) + 1 || 99))
    .map(([key, { objects, colors }]) => ({
      key, name: ELEMENTS[key] ?? CATEGORIES[key] ?? key, objects, colors,
      owned: [...objects, ...colors].filter((c) => !c.locked).length, total: objects.length + colors.length,
    }))
})
/** élément affiché (le 1er par défaut) */
const cat = ref<string | null>(null)
const current = computed(() => groups.value.find((g) => g.key === cat.value) ?? groups.value[0] ?? null)
const ownedCosmetics = computed(() => allCosmetics.value.filter((c) => !c.locked).length)
/* sélection, dans l'élément affiché : un objet et une couleur, qui se combinent dans l'aperçu
   (les macarons choisis restent quand on touche une couleur) ; le détail montre le dernier touché */
const pickedObject = ref<CosmeticItem | null>(null)
const pickedColor = ref<CosmeticItem | null>(null)
const lastPicked = ref<'object' | 'color'>('object')
/** couleur touchée : l'élément sur lequel la montrer (celui sous lequel on l'a touchée) */
const colorPart = ref<string | null>(null)
const selectedCosmetic = computed(() =>
  lastPicked.value === 'color' ? pickedColor.value ?? pickedObject.value : pickedObject.value ?? pickedColor.value)
function clearPicks() { pickedObject.value = null; pickedColor.value = null }
watch(cat, clearPicks)
const isSelected = (c: CosmeticItem) => (c.category === 'color' ? pickedColor.value : pickedObject.value)?.code === c.code
function toggleCosmetic(c: CosmeticItem, group: string) {
  const isColor = c.category === 'color'
  const slot = isColor ? pickedColor : pickedObject
  if (slot.value?.code === c.code) { slot.value = null; lastPicked.value = isColor ? 'object' : 'color'; return }
  slot.value = c
  lastPicked.value = isColor ? 'color' : 'object'
  if (isColor) colorPart.value = (c.palettes ?? []).find((p) => (PALETTE_GROUP[p] ?? p) === group) ?? null
}
const swatch = (c: CosmeticItem) => (c.category === 'color' && typeof c.value === 'string' ? c.value : null)

watch(tab, () => { selectedAchievement.value = null; clearPicks() })
/** nom de ce qui est touché, sous l'aperçu (« Couleur · Tenue », « Chapeaux »…) */
const selectedKind = computed(() => {
  const c = selectedCosmetic.value
  if (!c) return ''
  if (c.category !== 'color') return ELEMENTS[c.category] ?? CATEGORIES[c.category] ?? c.category
  const where = colorPart.value ? ELEMENTS[PALETTE_GROUP[colorPart.value] ?? colorPart.value] : null
  return where ? `Couleur · ${where}` : 'Couleur'
})

/* détail d'un cosmétique : panneau posé par-dessus le bas de la liste (qui défile dessous),
   avec l'aperçu 3D qu'on peut réduire (choix gardé sur l'appareil) */
const PREVIEW_KEY = 'pref.inventoryPreviewSmall'
const previewSmall = ref(localStorage.getItem(PREVIEW_KEY) === '1')
watch(previewSmall, (v) => { try { localStorage.setItem(PREVIEW_KEY, v ? '1' : '0') } catch { /* ignore */ } })
const detailEl = ref<HTMLElement | null>(null)
const detailH = ref(0)
let detailObs: ResizeObserver | null = null
watch(detailEl, (el) => {
  detailObs?.disconnect()
  if (!el) { detailH.value = 0; return }
  detailObs = new ResizeObserver(() => { detailH.value = el.offsetHeight })
  detailObs.observe(el)
})
onBeforeUnmount(() => detailObs?.disconnect())

const tabs = computed(() => [
  { key: 'achievements' as const, label: 'Succès', count: rewards.loaded ? `${rewards.unlockedCount}/${rewards.achievements.length}` : '' },
  { key: 'titles' as const, label: 'Titres', count: rewards.loaded ? `${rewards.earnedTitlesCount}/${rewards.titles.length}` : '' },
  { key: 'cosmetics' as const, label: 'Cosmétiques', count: cosmetics.loaded.value ? `${ownedCosmetics.value}/${allCosmetics.value.length}` : '' },
])
</script>

<template>
  <div class="flex min-h-0 flex-1 flex-col">
    <!-- onglets -->
    <div class="flex gap-1 border-b border-gold-300/15 px-3 pt-2 sm:px-4" role="tablist" aria-label="Inventaire">
      <button
        v-for="t in tabs" :id="`inv-tab-${t.key}`" :key="t.key"
        type="button" role="tab" :aria-selected="tab === t.key" :aria-controls="`inv-${t.key}`"
        class="-mb-px flex min-w-0 flex-1 flex-col items-center gap-0.5 border-b-2 px-1 pb-2 pt-1 text-xs font-bold uppercase tracking-wider transition"
        :class="tab === t.key ? 'border-gold-300 text-gold-200' : 'border-transparent text-parchment-50/50 hover:text-parchment-50/80'"
        @click="tab = t.key"
      >
        <span class="truncate">{{ t.label }}</span>
        <span class="h-4 font-sans text-[11px] tabular-nums tracking-normal" :class="tab === t.key ? 'text-gold-300' : 'text-parchment-50/40'">{{ t.count }}</span>
      </button>
    </div>

    <div class="relative flex min-h-0 flex-1 flex-col">
    <div
      :id="`inv-${tab}`" class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-5" role="tabpanel" :aria-labelledby="`inv-tab-${tab}`"
      :style="tab === 'cosmetics' ? { paddingBottom: `${detailH + 16}px` } : undefined"
    >
      <!-- succès -->
      <template v-if="tab === 'achievements'">
        <AchievementGrid v-if="rewards.loaded" v-model:selected="selectedAchievement" :achievements="rewards.achievements" class="reveal !grid-cols-4 !gap-x-4 !gap-y-3" />
        <div v-else class="grid grid-cols-4 gap-x-4 gap-y-3" aria-busy="true" aria-label="Chargement des succès">
          <VSkeleton v-for="i in 12" :key="i" class="shield-sk mx-auto aspect-[54/67] w-full max-w-[62px]" />
        </div>
      </template>

      <!-- titres -->
      <template v-else-if="tab === 'titles'">
        <p class="mb-3 text-xs text-parchment-50/50">Le titre choisi s’affiche sous ton pseudo.</p>
        <div v-if="rewards.loaded" class="reveal flex flex-col gap-1.5" role="radiogroup" aria-label="Mon titre">
          <button
            type="button" role="radio" :aria-checked="rewards.activeTitleId === null" :disabled="rewards.saving"
            class="title-row" :class="rewards.activeTitleId === null ? 'is-active' : 'is-earned'"
            @click="pickTitle(null)"
          >
            <span class="check" aria-hidden="true"><VIcon v-if="rewards.activeTitleId === null" name="check" /></span>
            <span class="italic">Sans titre</span>
          </button>
          <button
            v-for="t in rewards.sortedTitles" :key="t.id"
            type="button" role="radio" :aria-checked="rewards.activeTitleId === t.id" :disabled="!t.earned || rewards.saving"
            class="title-row" :class="rewards.activeTitleId === t.id ? 'is-active' : t.earned ? 'is-earned' : 'is-locked'"
            @click="pickTitle(t.id)"
          >
            <span class="check" aria-hidden="true">
              <VIcon v-if="rewards.activeTitleId === t.id" name="check" />
              <VIcon v-else-if="!t.earned" name="lock" class="h-3.5 w-3.5" />
            </span>
            <span class="min-w-0">
              <span class="block" :class="t.earned ? titleEffectClass(t.effect) : ''">{{ t.label }}</span>
              <span v-if="!t.earned && t.hint" class="block text-[11px] italic">{{ t.hint }}</span>
            </span>
          </button>
        </div>
        <div v-else class="flex flex-col gap-1.5" aria-busy="true" aria-label="Chargement des titres">
          <VSkeleton v-for="i in 6" :key="i" class="h-10 w-full rounded-lg" />
        </div>
      </template>

      <!-- cosmétiques -->
      <template v-else>
        <p v-if="cosmetics.loaded.value && !groups.length" class="text-sm italic text-parchment-50/50">Aucun cosmétique pour l'instant.</p>
        <template v-else-if="cosmetics.loaded.value && current">
          <!-- éléments du personnage -->
          <div class="cat-bar reveal" role="tablist" aria-label="Éléments du personnage">
            <button
              v-for="g in groups" :key="g.key" type="button" role="tab" class="cat"
              :class="{ 'is-on': current.key === g.key }" :aria-selected="current.key === g.key"
              @click="cat = g.key"
            >
              <VIcon :name="`cat-${g.key}`" class="cat-icon" />
              <span class="cat-name">{{ g.name }}</span>
              <span class="cat-count">{{ g.owned }}/{{ g.total }}</span>
            </button>
          </div>

          <section :aria-label="current.name" class="mt-4">
            <h3 class="mb-3 text-xs font-bold uppercase tracking-[0.2em] text-gold-300">
              {{ current.name }} <span class="font-sans tabular-nums tracking-normal text-parchment-50/40">({{ current.owned }}/{{ current.total }})</span>
            </h3>
            <ul v-if="current.objects.length" class="grid grid-cols-2 gap-2">
              <li v-for="c in current.objects" :key="c.code">
                <button
                  type="button" class="card" :class="{ 'is-locked': c.locked, 'is-selected': isSelected(c) }"
                  :aria-pressed="isSelected(c)"
                  :aria-label="`${c.label}${c.locked ? ' (verrouillé)' : ''}`"
                  @click="toggleCosmetic(c, current.key)"
                >
                  <CosmeticThumb :item="c" class="card-thumb" />
                  <span class="min-w-0 flex-1 truncate text-left">{{ c.label }}</span>
                  <VIcon v-if="c.locked" name="lock" class="card-lock" />
                </button>
              </li>
            </ul>
            <div v-if="current.colors.length" class="colors" :class="{ 'mt-3': current.objects.length }">
              <h4 class="mb-2 text-[11px] font-bold uppercase tracking-[0.2em] text-gold-300/70">Couleurs</h4>
              <ul class="flex flex-wrap gap-1.5" :aria-label="`Couleurs : ${current.name}`">
                <li v-for="c in current.colors" :key="c.code">
                  <button
                    type="button" class="cosmetic is-swatch" :class="{ 'is-locked': c.locked, 'is-selected': isSelected(c) }"
                    :aria-pressed="isSelected(c)"
                    :aria-label="`${c.label}${c.locked ? ' (verrouillé)' : ''}`" :title="c.label"
                    @click="toggleCosmetic(c, current.key)"
                  >
                    <span class="dot" :style="{ background: swatch(c) ?? undefined }" />
                    <VIcon v-if="c.locked" name="lock" class="lock" />
                  </button>
                </li>
              </ul>
            </div>
          </section>
        </template>
        <div v-else class="flex flex-col gap-2" aria-busy="true" aria-label="Chargement des cosmétiques">
          <VSkeleton v-for="i in 5" :key="i" class="h-8 w-full rounded-lg" />
        </div>
      </template>
    </div>

    <!-- cosmétique touché : aperçu 3D + détail, posés sur le bas de la liste (qui défile dessous) -->
    <div v-if="tab === 'cosmetics'" ref="detailEl" class="inv-detail" :class="{ small: previewSmall && selectedCosmetic }">
      <div v-if="selectedCosmetic" class="inv-preview">
        <CosmeticPreview :item="pickedColor ?? selectedCosmetic" :palette="colorPart" :base="pickedColor ? pickedObject : null" :still="previewSmall" />
        <button
          type="button" class="inv-toggle" :aria-pressed="previewSmall"
          :aria-label="previewSmall ? 'Agrandir l’aperçu' : 'Réduire l’aperçu'" :title="previewSmall ? 'Agrandir' : 'Réduire'"
          @click="previewSmall = !previewSmall"
        ><VIcon :name="previewSmall ? 'maximize' : 'minimize'" /></button>
      </div>
      <p class="inv-text" aria-live="polite">
        <template v-if="selectedCosmetic">
          <span class="font-bold text-gold-200">{{ selectedCosmetic.label }}</span>
          <span class="text-xs text-gold-500"> · {{ selectedKind }}</span>
          <span v-if="selectedCosmetic.locked" class="block text-xs">{{ selectedCosmetic.hint ?? 'À débloquer' }}</span>
          <span v-else class="block text-xs text-gold-500">Débloqué</span>
        </template>
        <template v-else>Touche un élément pour voir comment l’obtenir.</template>
      </p>
    </div>
    </div>

    <!-- détail du succès touché, toujours visible en bas -->
    <AchievementDetail v-if="tab === 'achievements'" class="border-t border-gold-300/15 px-5 py-3" :achievement="selectedAchievement" />
  </div>
</template>

<style scoped>
/* ---------- détail d'un cosmétique, par-dessus le bas de la liste ---------- */
.inv-detail {
  position: absolute; left: 0; right: 0; bottom: 0; z-index: 2;
  display: flex; flex-direction: column; align-items: center;
  padding: 10px 16px 12px;
  border-top: 1px solid color-mix(in srgb, var(--color-gold-300) 22%, transparent);
  background: color-mix(in srgb, var(--color-ink-950) 82%, transparent);
  backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
}
.inv-preview { position: relative; width: 100%; height: 170px; }
.inv-text { min-height: 2.5rem; margin: 4px 0 0; text-align: center; font-size: .875rem; color: color-mix(in srgb, var(--color-parchment-50) 60%, transparent); }
.inv-toggle {
  position: absolute; top: 0; right: 0;
  display: grid; place-items: center; width: 30px; height: 30px; padding: 0;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 30%, transparent); border-radius: 8px;
  background: color-mix(in srgb, var(--color-black) 30%, transparent); color: var(--color-gold-200); cursor: pointer;
}
.inv-toggle:hover { background: color-mix(in srgb, var(--color-black) 45%, transparent); }
.inv-toggle:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
.inv-toggle :deep(svg) { width: 15px; height: 15px; }
/* réduit : petite vignette à gauche du texte */
.inv-detail.small { flex-direction: row; gap: 12px; }
.inv-detail.small .inv-preview { width: 64px; height: 64px; flex: none; }
.inv-detail.small .inv-toggle { top: auto; bottom: -4px; right: -6px; width: 24px; height: 24px; }
.inv-detail.small .inv-toggle :deep(svg) { width: 12px; height: 12px; }
.inv-detail.small .inv-text { flex: 1; margin: 0; text-align: left; }

/* ---------- barre des éléments du personnage (collée en haut pendant le défilement) ---------- */
.cat-bar {
  position: sticky; top: -20px; z-index: 1;
  display: flex; gap: 8px; overflow-x: auto; scrollbar-width: thin;
  margin: -20px -16px 0; padding: 12px 16px 12px;
  background: color-mix(in srgb, var(--color-ink-950) 92%, transparent);
  backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
  border-bottom: 1px solid color-mix(in srgb, var(--color-gold-300) 15%, transparent);
}
@media (min-width: 640px) { .cat-bar { margin-inline: -20px; padding-inline: 20px; } }
.cat {
  flex: none; display: flex; flex-direction: column; align-items: center; gap: 3px;
  width: 66px; padding: 8px 4px 6px; border-radius: 10px;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 18%, transparent);
  background: color-mix(in srgb, var(--color-black) 22%, transparent);
  color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent);
  transition: border-color .15s, background-color .15s, color .15s;
}
.cat:hover { color: var(--color-parchment-50); border-color: color-mix(in srgb, var(--color-gold-300) 35%, transparent); }
.cat.is-on {
  color: var(--color-gold-200); border-color: var(--color-gold-300);
  background: color-mix(in srgb, var(--color-gold-300) 12%, transparent);
  box-shadow: 0 0 12px color-mix(in srgb, var(--color-gold-300) 25%, transparent);
}
.cat:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
.cat-icon { width: 22px; height: 22px; }
.cat-name { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 11px; }
.cat-count { font-size: 10px; font-variant-numeric: tabular-nums; color: color-mix(in srgb, var(--color-parchment-50) 40%, transparent); }

/* ---------- cartes d'objets ---------- */
.card {
  display: flex; align-items: center; gap: 10px; width: 100%; padding: 6px 10px 6px 6px;
  border-radius: 10px; font-size: .875rem; color: var(--color-parchment-100);
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 18%, transparent);
  background: color-mix(in srgb, var(--color-black) 22%, transparent);
  transition: border-color .15s, background-color .15s;
}
.card:hover { border-color: color-mix(in srgb, var(--color-gold-300) 40%, transparent); }
.card:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
.card.is-selected {
  border-color: var(--color-gold-300); background: color-mix(in srgb, var(--color-gold-300) 12%, transparent);
  box-shadow: 0 0 12px color-mix(in srgb, var(--color-gold-300) 22%, transparent);
}
.card.is-locked { border-style: dashed; color: color-mix(in srgb, var(--color-parchment-50) 45%, transparent); }
.card.is-locked .card-thumb { opacity: .45; filter: grayscale(.6); }
.card-thumb { width: 44px; height: 44px; flex: none; }
.card-lock { width: .85rem; height: .85rem; flex: none; color: var(--color-gold-300); }
.colors {
  padding: 10px 12px 12px; border-radius: 10px;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 15%, transparent);
  background: color-mix(in srgb, var(--color-black) 18%, transparent);
}

/* même silhouette que les blasons (AchievementShield) */
.shield-sk { clip-path: polygon(0 0, 100% 0, 100% 64.5%, 50% 100%, 0 64.5%); }

.title-row {
  display: flex; align-items: flex-start; gap: .5rem; width: 100%; padding: .55rem .75rem; border-radius: .6rem;
  text-align: left; font-size: .875rem; transition: background-color .15s, color .15s;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 12%, transparent);
}
.title-row .check { display: grid; place-items: center; width: 1rem; height: 1.25rem; flex-shrink: 0; font-size: .75rem; }
.title-row.is-active {
  background: color-mix(in srgb, var(--color-gold-300) 15%, transparent);
  border-color: color-mix(in srgb, var(--color-gold-300) 45%, transparent);
  font-weight: 700; color: var(--color-gold-200);
}
.title-row.is-earned { color: color-mix(in srgb, var(--color-parchment-50) 85%, transparent); }
.title-row.is-earned:hover { background: color-mix(in srgb, var(--color-gold-300) 10%, transparent); color: var(--color-parchment-50); }
.title-row.is-locked { cursor: not-allowed; color: color-mix(in srgb, var(--color-parchment-50) 38%, transparent); border-style: dashed; }

.cosmetic {
  position: relative; display: inline-flex; align-items: center; gap: .3rem; min-height: 2rem; padding: .25rem .7rem;
  border-radius: 9999px; font-size: .8125rem; color: var(--color-parchment-100);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
  transition: background-color .15s, border-color .15s, opacity .15s;
}
.cosmetic:hover { background: color-mix(in srgb, var(--color-gold-300) 10%, transparent); }
.cosmetic.is-swatch { padding: .2rem; border-radius: 7px; min-height: 0; }
.cosmetic .dot {
  display: block; width: 1.4rem; height: 1.4rem; border-radius: 4px;
  box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--color-black) 30%, transparent);
}
.cosmetic.is-locked { border-style: dashed; color: color-mix(in srgb, var(--color-parchment-50) 45%, transparent); }
.cosmetic.is-locked .dot { opacity: .35; }
.cosmetic .lock { width: .8rem; height: .8rem; flex-shrink: 0; }
.cosmetic.is-swatch .lock {
  position: absolute; right: -.25rem; bottom: -.25rem; padding: .1rem; width: 1rem; height: 1rem;
  border-radius: 9999px; background: var(--color-ink-950); color: var(--color-gold-200);
}
.cosmetic.is-selected { border-color: var(--color-gold-300); border-style: solid; background: color-mix(in srgb, var(--color-gold-300) 15%, transparent); }
</style>
