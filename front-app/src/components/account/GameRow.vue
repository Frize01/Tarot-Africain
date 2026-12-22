<script setup lang="ts">
/**
 * Une partie de mon historique (onglet Parties, fenêtre « Toutes mes parties ») : sceau V / D, jeu, date,
 * durée, adversaires, place. Cliquable quand son bilan existe (@open). compact : sans les adversaires.
 */
import type { MyGame } from '@/types/game'
import './theme.css'
import VIcon from '@/components/VIcon.vue'
import TypeText from '@/components/TypeText.vue'

withDefaults(defineProps<{ game: MyGame; compact?: boolean }>(), { compact: false })
defineEmits<{ open: [game: MyGame] }>()

const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
function duration(s: number | null) {
  if (!s) return null
  const m = Math.max(1, Math.round(s / 60))
  return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`
}
const ordinal = (n: number) => `${n}${n === 1 ? 'er' : 'e'}`
</script>

<template>
  <button
    type="button" :disabled="!game.hasSummary"
    class="flex w-full items-center gap-3 rounded-md px-1 text-left transition enabled:hover:bg-gold-300/10 disabled:cursor-default"
    :class="compact ? 'py-2' : 'py-2.5'"
    :title="game.hasSummary ? 'Revoir le bilan de la partie' : 'Pas de bilan pour cette partie (jouée avant son arrivée)'"
    @click="$emit('open', game)"
  >
    <span
      class="reveal acc-seal grid h-10 w-10 shrink-0 place-items-center text-sm font-black text-mist-50/90"
      :class="game.won ? 'acc-seal-green' : 'acc-seal-red'" aria-hidden="true"
    >{{ game.won ? 'V' : 'D' }}</span>
    <span class="min-w-0 flex-1">
      <span class="block truncate font-bold">
        <TypeText :text="game.game" /><span class="sr-only"> · {{ game.won ? 'Victoire' : 'Défaite' }}</span>
      </span>
      <span class="block truncate text-xs opacity-60">
        <TypeText :text="dateFmt.format(new Date(game.finishedAt)) + (duration(game.durationSec) ? ` · ${duration(game.durationSec)}` : '')" :delay="120" />
      </span>
      <span v-if="!compact && game.opponents.length" class="block truncate text-xs opacity-60">
        <TypeText :text="`contre ${game.opponents.map((o) => o.name).join(', ')}`" :delay="200" />
      </span>
    </span>
    <span class="font-display shrink-0 text-lg tabular-nums"><TypeText :text="`${ordinal(game.rank)} / ${game.players}`" :delay="150" /></span>
    <span v-if="game.hasSummary" class="shrink-0 text-xs font-bold uppercase tracking-wider opacity-60 reveal" aria-hidden="true">Bilan <VIcon name="chevron-right" /></span>
  </button>
</template>
