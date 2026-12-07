<script setup lang="ts">
/** Détail du blason sélectionné : comment l'obtenir, date d'obtention ou progression. */
import type { Achievement } from '../types'

defineProps<{ achievement: Achievement | null }>()

const earnedFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })
const fmt = (n: number) => n.toLocaleString('fr-FR')
</script>

<template>
  <p class="min-h-[2.5rem] text-center text-sm text-parchment-50/60" aria-live="polite">
    <template v-if="achievement">
      <span class="font-bold text-gold-200">{{ achievement.label }}</span>
      <span v-if="achievement.game" class="text-xs text-gold-500"> · {{ achievement.game.name }}</span>
      — {{ achievement.description }}
      <span v-if="achievement.earnedAt" class="block text-xs text-gold-500">
        Obtenu le {{ earnedFmt.format(new Date(achievement.earnedAt)) }}
      </span>
      <span v-else-if="achievement.progress" class="block text-xs tabular-nums text-gold-500">
        {{ fmt(achievement.progress.current) }} / {{ fmt(achievement.progress.goal) }}
      </span>
    </template>
    <template v-else>Touche un blason pour voir comment le gagner.</template>
  </p>
</template>
