<script setup lang="ts">
/**
 * Bilan de fin de partie : les pièces d'or que la partie m'a rapportées (temps de jeu, bonus du jour,
 * plafond atteint). Rien si je n'ai pas joué une minute.
 */
import { computed } from 'vue'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { formatGold, GOLD_DAILY_CAP, type GoldEarned } from '@/core/gold'

const props = defineProps<{ gold: GoldEarned | null | undefined }>()

const total = computed(() => (props.gold ? props.gold.coins + props.gold.bonus : 0))
</script>

<template>
  <div v-if="gold" class="gold-earned" role="status">
    <img :src="goldCoin" alt="" aria-hidden="true" class="coin" />
    <span class="body">
      <span class="amount font-luckiest" :aria-label="`${formatGold(total)} pièces d'or gagnées`">+{{ formatGold(total) }}</span>
      <small>
        {{ gold.minutes }} min jouée{{ gold.minutes > 1 ? 's' : '' }}
        <template v-if="gold.bonus"> · dont bonus du jour +{{ formatGold(gold.bonus) }}</template>
      </small>
      <small v-if="gold.capped" class="capped">Plafond du jour atteint ({{ GOLD_DAILY_CAP }} pièces) : la suite demain !</small>
    </span>
  </div>
</template>

<style scoped>
.gold-earned {
  display: flex; gap: 10px; align-items: center; margin-bottom: 12px; padding: 8px 12px 8px 8px; border-radius: 10px;
  background: linear-gradient(90deg, color-mix(in srgb, var(--color-gold-500) 22%, transparent), color-mix(in srgb, var(--color-gold-500) 4%, transparent));
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 70%, transparent);
  animation: gold-in 0.5s cubic-bezier(0.2, 1.4, 0.4, 1) both 0.15s;
}
.coin { width: 40px; height: 40px; flex-shrink: 0; filter: drop-shadow(0 0 3px var(--color-black)); }
.body { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.amount { font-size: 20px; line-height: 1.1; padding-top: 0.12em; color: var(--color-gold-200); }
.body small { font-size: 11px; color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent); }
.capped { color: var(--color-ember-200) !important; font-style: italic; }
@keyframes gold-in { from { opacity: 0; transform: scale(0.85) translateY(6px); } }
@media (prefers-reduced-motion: reduce) { .gold-earned { animation: none; } }
</style>
