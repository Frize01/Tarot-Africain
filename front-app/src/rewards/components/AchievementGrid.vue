<script setup lang="ts">
/**
 * Grille de blasons ; un clic sélectionne un blason (v-model:selected), un 2e clic le désélectionne.
 * Le nombre de colonnes se règle par classes (défaut : 3, 6 dès sm).
 */
import type { Achievement } from '../types'
import AchievementShield from './AchievementShield.vue'

defineProps<{ achievements: Achievement[] }>()
const selected = defineModel<Achievement | null>('selected', { default: null })

const toggle = (a: Achievement) => (selected.value = selected.value?.code === a.code ? null : a)
</script>

<template>
  <div class="grid grid-cols-3 gap-3 sm:grid-cols-6">
    <AchievementShield
      v-for="a in achievements" :key="a.code"
      :achievement="a" :selected="selected?.code === a.code"
      @select="toggle(a)"
    />
  </div>
</template>
