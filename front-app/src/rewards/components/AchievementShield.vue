<script setup lang="ts">
/**
 * Blason d'un succès (« Mon compte ») : écu sombre au liseré de métal selon son rang (bronze, argent, or,
 * diamant : tiers.css) ; l'emblème gravé s'allume une fois obtenu, avec la progression vers l'objectif sinon.
 */
import type { Achievement } from '../types'
import { tierClass } from '../emblems'
import AchievementEmblem from './AchievementEmblem.vue'

defineProps<{ achievement: Achievement; selected?: boolean }>()
defineEmits<{ select: [] }>()
</script>

<template>
  <button
    type="button"
    class="group relative mx-auto w-full max-w-[62px] transition hover:-translate-y-1"
    :class="[tierClass(achievement.tier), { 'is-earned': achievement.earnedAt, 'is-selected': selected }]"
    :title="`${achievement.label} — ${achievement.description}`"
    :aria-label="`${achievement.label} : ${achievement.description}${achievement.earnedAt ? '' : ' (verrouillé)'}`"
    :aria-pressed="selected"
    @click="$emit('select')"
  >
    <span class="shield shield-rim block p-[3px]">
      <span class="shield shield-field grid aspect-[54/67] place-items-center pb-3.5">
        <AchievementEmblem :icon="achievement.icon" class="emblem" />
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

/* liseré : métal terne tant que le succès n'est pas obtenu, puis poli (reflet en haut, ombre en pointe) */
.shield-rim { background: color-mix(in srgb, var(--tier-mid) 30%, transparent); }
.is-earned .shield-rim { background: linear-gradient(165deg, var(--tier-hi), var(--tier-mid) 45%, var(--tier-lo)); }

/* champ de l'écu : sombre, à peine teinté du métal au centre */
.shield-field {
  background:
    radial-gradient(circle at 50% 38%, color-mix(in srgb, var(--tier-mid) 14%, transparent), transparent 65%),
    var(--color-ink-975);
}

/* emblème gravé : en creux tant qu'il n'est pas obtenu, puis allumé au métal du rang */
.emblem {
  width: 50%; height: auto; font-size: 20px; line-height: 1;
  color: color-mix(in srgb, var(--color-parchment-50) 22%, transparent);
}
span.emblem { width: auto; opacity: 0.35; filter: grayscale(1); } /* emoji d'un ancien succès spécial */
.is-earned .emblem {
  color: var(--tier-hi); opacity: 1; filter: drop-shadow(0 0 4px color-mix(in srgb, var(--tier-mid) 55%, transparent));
}

.is-selected { filter: drop-shadow(0 0 10px color-mix(in srgb, var(--tier-mid) 80%, transparent)); }

/* diamant : facettes irisées, un reflet qui balaie le liseré et un éclat bleuté qui respire */
.tier-mythic.is-earned { animation: diamond-glow 3.2s ease-in-out infinite; }
.tier-mythic.is-earned .shield-rim {
  background: linear-gradient(
    120deg,
    var(--tier-lo), var(--tier-mid) 22%, var(--tier-hi) 34%, var(--color-white) 40%, var(--tier-hi) 46%,
    color-mix(in srgb, var(--color-turquoise-500) 70%, var(--color-mist-50)) 60%, var(--tier-mid) 78%, var(--tier-lo)
  );
  background-size: 260% 260%;
  animation: diamond-sweep 4.5s ease-in-out infinite;
}
@keyframes diamond-glow {
  0%, 100% { filter: drop-shadow(0 0 3px color-mix(in srgb, var(--tier-mid) 50%, transparent)); }
  50% { filter: drop-shadow(0 0 10px color-mix(in srgb, var(--tier-hi) 70%, transparent)); }
}
@keyframes diamond-sweep {
  0%, 100% { background-position: 100% 0; }
  50% { background-position: 0 100%; }
}
@media (prefers-reduced-motion: reduce) {
  .tier-mythic.is-earned { animation: none; filter: drop-shadow(0 0 6px color-mix(in srgb, var(--tier-mid) 60%, transparent)); }
  .tier-mythic.is-earned .shield-rim { animation: none; background-position: 50% 50%; }
}
</style>
