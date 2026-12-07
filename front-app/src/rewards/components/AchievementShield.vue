<script setup lang="ts">
/** Blason d'un succès (« Mon compte ») : écu sombre à liseré doré ; l'emblème s'éclaire une fois obtenu, avec la progression vers l'objectif sinon. */
import type { Achievement } from '../types'

defineProps<{ achievement: Achievement; selected?: boolean }>()
defineEmits<{ select: [] }>()
</script>

<template>
  <button
    type="button"
    class="group relative mx-auto w-full max-w-[62px] transition hover:-translate-y-1"
    :title="`${achievement.label} — ${achievement.description}`"
    :aria-label="`${achievement.label} : ${achievement.description}${achievement.earnedAt ? '' : ' (verrouillé)'}`"
    :aria-pressed="selected"
    @click="$emit('select')"
  >
    <span
      class="shield block p-[3px]"
      :class="[
        achievement.earnedAt ? 'bg-[#a37746]' : 'bg-[#a37746]/60',
        selected ? 'drop-shadow-[0_0_10px_color-mix(in_srgb,_var(--color-ember-300)_80%,_transparent)]' : '',
      ]"
    >
      <span class="shield grid aspect-[54/67] place-items-center bg-[#191e24] pb-3.5 text-xl">
        <span :class="achievement.earnedAt ? '' : 'opacity-35 grayscale'">{{ achievement.icon ?? '★' }}</span>
      </span>
    </span>
    <!-- progression vers l'objectif -->
    <span
      v-if="achievement.progress && achievement.progress.current > 0"
      class="mx-auto mt-1 block h-1 w-3/4 overflow-hidden rounded-full bg-parchment-100/15"
      aria-hidden="true"
    >
      <span
        class="block h-full rounded-full bg-gold-500"
        :style="{ width: `${(achievement.progress.current / achievement.progress.goal) * 100}%` }"
      />
    </span>
  </button>
</template>

<style scoped>
.shield {
  /* silhouette de l'écu (maquette Figma : 54 × 67, pans à 64,5 %) */
  clip-path: polygon(0 0, 100% 0, 100% 64.5%, 50% 100%, 0 64.5%);
}
</style>
