<script setup lang="ts">
/** Blason d'un succès (« Mon compte ») : doré une fois obtenu, avec la progression vers l'objectif sinon. */
import type { Achievement } from '@/types/game'

defineProps<{ achievement: Achievement; selected?: boolean }>()
defineEmits<{ select: [] }>()
</script>

<template>
  <button
    type="button"
    class="group relative mx-auto w-full max-w-[84px] transition hover:-translate-y-1"
    :title="`${achievement.label} — ${achievement.description}`"
    :aria-label="`${achievement.label} : ${achievement.description}${achievement.earnedAt ? '' : ' (verrouillé)'}`"
    :aria-pressed="selected"
    @click="$emit('select')"
  >
    <span
      class="shield block p-[3px]"
      :class="[
        achievement.earnedAt ? 'bg-gradient-to-b from-[#f8d594] to-[#9a5a1c]' : 'bg-[#3a4a60]',
        selected ? 'drop-shadow-[0_0_10px_rgba(242,166,90,0.8)]' : '',
      ]"
    >
      <span
        class="shield grid aspect-[5/6] place-items-center pb-2 text-2xl"
        :class="achievement.earnedAt ? 'bg-[radial-gradient(circle_at_50%_30%,#2f4058,#121b28)]' : 'bg-[#1a2433]'"
      >
        <span :class="achievement.earnedAt ? '' : 'opacity-35 grayscale'">{{ achievement.icon ?? '★' }}</span>
      </span>
    </span>
    <!-- progression vers l'objectif -->
    <span
      v-if="achievement.progress && achievement.progress.current > 0"
      class="mx-auto mt-1 block h-1 w-3/4 overflow-hidden rounded-full bg-[#3a4a60]"
      aria-hidden="true"
    >
      <span
        class="block h-full rounded-full bg-[#d9a441]"
        :style="{ width: `${(achievement.progress.current / achievement.progress.goal) * 100}%` }"
      />
    </span>
  </button>
</template>

<style scoped>
.shield {
  clip-path: polygon(0 0, 100% 0, 100% 62%, 50% 100%, 0 62%);
}
</style>
