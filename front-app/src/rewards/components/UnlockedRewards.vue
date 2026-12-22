<script setup lang="ts">
/** Écran de fin : les succès que je viens d'obtenir pendant la partie, et ce qu'ils me donnent. */
import { computed } from 'vue'
import type { UnlockedInGame } from '../types'
import { tierClass } from '../emblems'
import AchievementEmblem from './AchievementEmblem.vue'

const props = defineProps<{ unlocked: UnlockedInGame | null | undefined }>()

const items = computed(() => (props.unlocked?.achievements ?? []).map((a) => ({
  key: a.code,
  icon: a.icon,
  tier: tierClass(a.tier),
  label: a.label,
  description: a.description,
  titles: (a.titles ?? []).map((t) => t.label),
  cosmetics: (a.cosmetics ?? []).map((c) => c.label).join(', '),
})))
</script>

<template>
  <div v-if="items.length" class="unlocked" role="status">
    <h3 class="unlocked-h">{{ items.length > 1 ? 'Succès débloqués !' : 'Succès débloqué !' }}</h3>
    <ul>
      <li v-for="(u, k) in items" :key="u.key" class="unlock" :style="{ '--d': `${k * 160 + 200}ms` }">
        <span class="unlock-icon" :class="u.tier"><AchievementEmblem :icon="u.icon" /></span>
        <span class="unlock-body">
          <b>{{ u.label }}</b>
          <small v-if="u.description">{{ u.description }}</small>
          <small v-for="t in u.titles" :key="t" class="unlock-title">Nouveau titre : « {{ t }} »</small>
          <small v-if="u.cosmetics" class="unlock-title">Au miroir : {{ u.cosmetics }}</small>
        </span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.unlocked { margin-bottom: 12px; }
.unlocked-h { margin: 0 0 6px; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--color-gold-200); }
.unlocked ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.unlock {
  display: flex; gap: 10px; align-items: center; padding: 8px 10px; border-radius: 10px;
  background: linear-gradient(90deg, color-mix(in srgb, var(--color-gold-200) 22%, transparent), color-mix(in srgb, var(--color-gold-200) 5%, transparent));
  border: 1px solid color-mix(in srgb, var(--color-gold-200) 80%, transparent);
  animation: unlock-in 0.5s cubic-bezier(0.2, 1.4, 0.4, 1) both; animation-delay: var(--d);
}
.unlock-icon {
  display: grid; place-items: center; flex-shrink: 0; width: 30px; font-size: 24px; line-height: 1;
  color: var(--tier-hi); filter: drop-shadow(0 0 4px color-mix(in srgb, var(--tier-mid) 60%, transparent));
}
.unlock-icon svg { width: 28px; height: 28px; }
.unlock-body { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.unlock-body b { font-size: 12px; color: var(--color-gold-200); }
.unlock-body small { font-size: 11px; color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent); }
.unlock-title { color: var(--color-gold-200) !important; font-style: italic; }
@keyframes unlock-in { from { opacity: 0; transform: scale(0.85) translateY(6px); } }
@media (prefers-reduced-motion: reduce) { .unlock { animation: none; } }
</style>
