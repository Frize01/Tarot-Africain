<script setup lang="ts">
/**
 * Inventaire (zone latérale de la navbar) : tout ce qui s'obtient, obtenu ou encore verrouillé.
 *  - Succès : la grille des blasons ;
 *  - Titres : choisir celui affiché sous le pseudo, les autres avec comment les obtenir ;
 *  - Cosmétiques : éléments de personnalisation par catégorie (couleurs en pastilles).
 * Toucher un élément affiche son détail en bas de la zone.
 */
import { computed, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { AchievementDetail, AchievementGrid, titleEffectClass, useMyRewards, type Achievement } from '@/rewards'
import { useCosmetics, type CosmeticItem } from '@/composables/useCosmetics'
import VSkeleton from '@/components/VSkeleton.vue'
import VIcon from '@/components/VIcon.vue'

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
const groups = computed(() => {
  const map = new Map<string, CosmeticItem[]>()
  for (const c of cosmetics.items.value) map.set(c.category, [...(map.get(c.category) ?? []), c])
  return [...map.entries()].map(([key, list]) => ({
    key, name: CATEGORIES[key] ?? key, list, owned: list.filter((c) => !c.locked).length,
  }))
})
const ownedCosmetics = computed(() => cosmetics.items.value.filter((c) => !c.locked).length)
const selectedCosmetic = ref<CosmeticItem | null>(null)
const toggleCosmetic = (c: CosmeticItem) => (selectedCosmetic.value = selectedCosmetic.value?.code === c.code ? null : c)
const swatch = (c: CosmeticItem) => (c.category === 'color' && typeof c.value === 'string' ? c.value : null)

watch(tab, () => { selectedAchievement.value = null; selectedCosmetic.value = null })

const tabs = computed(() => [
  { key: 'achievements' as const, label: 'Succès', count: rewards.loaded ? `${rewards.unlockedCount}/${rewards.achievements.length}` : '' },
  { key: 'titles' as const, label: 'Titres', count: rewards.loaded ? `${rewards.earnedTitlesCount}/${rewards.titles.length}` : '' },
  { key: 'cosmetics' as const, label: 'Cosmétiques', count: cosmetics.loaded.value ? `${ownedCosmetics.value}/${cosmetics.items.value.length}` : '' },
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

    <div :id="`inv-${tab}`" class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-5" role="tabpanel" :aria-labelledby="`inv-tab-${tab}`">
      <!-- succès -->
      <template v-if="tab === 'achievements'">
        <AchievementGrid v-if="rewards.loaded" v-model:selected="selectedAchievement" :achievements="rewards.achievements" class="!grid-cols-4 !gap-x-4 !gap-y-3" />
        <div v-else class="grid grid-cols-4 gap-x-4 gap-y-3" aria-busy="true" aria-label="Chargement des succès">
          <VSkeleton v-for="i in 12" :key="i" class="shield-sk mx-auto aspect-[54/67] w-full max-w-[62px]" />
        </div>
      </template>

      <!-- titres -->
      <template v-else-if="tab === 'titles'">
        <p class="mb-3 text-xs text-parchment-50/50">Le titre choisi s’affiche sous ton pseudo.</p>
        <div v-if="rewards.loaded" class="flex flex-col gap-1.5" role="radiogroup" aria-label="Mon titre">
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
        <p class="mb-4 text-xs text-parchment-50/50">Ce que tu peux porter devant le miroir de la crypte.</p>
        <div v-if="cosmetics.loaded.value" class="flex flex-col gap-5">
          <section v-for="g in groups" :key="g.key" :aria-label="g.name">
            <h3 class="mb-2 text-[11px] font-bold uppercase tracking-[0.2em] text-gold-300/80">
              {{ g.name }} <span class="tabular-nums tracking-normal text-parchment-50/40">{{ g.owned }}/{{ g.list.length }}</span>
            </h3>
            <ul class="flex flex-wrap gap-1.5">
              <li v-for="c in g.list" :key="c.code">
                <button
                  type="button" class="cosmetic" :class="{ 'is-locked': c.locked, 'is-selected': selectedCosmetic?.code === c.code, 'is-swatch': swatch(c) }"
                  :aria-pressed="selectedCosmetic?.code === c.code"
                  :aria-label="`${c.label}${c.locked ? ' (verrouillé)' : ''}`" :title="c.label"
                  @click="toggleCosmetic(c)"
                >
                  <span v-if="swatch(c)" class="dot" :style="{ background: swatch(c)! }" />
                  <template v-else>{{ c.label }}</template>
                  <VIcon v-if="c.locked" name="lock" class="lock" />
                </button>
              </li>
            </ul>
          </section>
        </div>
        <div v-else class="flex flex-col gap-2" aria-busy="true" aria-label="Chargement des cosmétiques">
          <VSkeleton v-for="i in 5" :key="i" class="h-8 w-full rounded-lg" />
        </div>
      </template>
    </div>

    <!-- détail de l'élément touché, toujours visible en bas -->
    <AchievementDetail v-if="tab === 'achievements'" class="border-t border-gold-300/15 px-5 py-3" :achievement="selectedAchievement" />
    <p v-else-if="tab === 'cosmetics'" class="min-h-[2.5rem] border-t border-gold-300/15 px-5 py-3 text-center text-sm text-parchment-50/60" aria-live="polite">
      <template v-if="selectedCosmetic">
        <span class="font-bold text-gold-200">{{ selectedCosmetic.label }}</span>
        <span class="text-xs text-gold-500"> · {{ CATEGORIES[selectedCosmetic.category] ?? selectedCosmetic.category }}</span>
        <span v-if="selectedCosmetic.locked" class="block text-xs">{{ selectedCosmetic.hint ?? 'À débloquer' }}</span>
        <span v-else class="block text-xs text-gold-500">Débloqué</span>
      </template>
      <template v-else>Touche un élément pour voir comment l’obtenir.</template>
    </p>
  </div>
</template>

<style scoped>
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
.cosmetic.is-swatch { padding: .25rem; }
.cosmetic .dot {
  width: 1.5rem; height: 1.5rem; border-radius: 9999px;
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
