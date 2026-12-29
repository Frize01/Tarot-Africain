<script setup lang="ts">
/**
 * Mes titres : choisir celui affiché sous le pseudo ; les autres, verrouillés, avec comment les obtenir.
 * Données : useMyRewards (chargées par la page).
 */
import { useToast } from 'vue-toastification'
import { useMyRewards } from '../useMyRewards'
import { titleEffectClass } from '../effects'
import VSkeleton from '@/components/VSkeleton.vue'
import VIcon from '@/components/VIcon.vue'

const rewards = useMyRewards()
const toast = useToast()

async function pickTitle(id: number | null) {
  const res = await rewards.setActiveTitle(id)
  if (!res.success) toast.error(res.message || 'Impossible de changer de titre')
}
</script>

<template>
  <div>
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
  </div>
</template>

<style scoped>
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
</style>
