<script setup lang="ts">
/** Détail du blason sélectionné : comment l'obtenir, date d'obtention ou progression. */
import type { Achievement } from '@/types/game'

defineProps<{ achievement: Achievement | null }>()

const earnedFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
const fmt = (n: number) => n.toLocaleString('fr-FR')
</script>

<template>
  <p class="min-h-[2.5rem] text-center text-sm text-[#9fb1c2]" aria-live="polite">
    <template v-if="achievement">
      <span class="font-bold text-[#f6c27f]">{{ achievement.label }}</span>
      <span v-if="achievement.game" class="text-xs text-[#d9a441]"> · {{ achievement.game.name }}</span>
      — {{ achievement.description }}
      <span v-if="achievement.earnedAt" class="block text-xs text-[#d9a441]">
        Obtenu le {{ earnedFmt.format(new Date(achievement.earnedAt)) }}
      </span>
      <span v-else-if="achievement.progress" class="block text-xs tabular-nums text-[#d9a441]">
        {{ fmt(achievement.progress.current) }} / {{ fmt(achievement.progress.goal) }}
      </span>
    </template>
    <template v-else>Touche un blason pour voir comment le gagner.</template>
  </p>
</template>
