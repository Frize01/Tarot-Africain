<script setup lang="ts">
/**
 * Bilan de fin de partie : les pièces d'or que la partie m'a rapportées. Rien si je n'ai pas joué une minute.
 *  - variant="corner" (écran étroit) : une pièce posée dans le coin haut gauche du bilan (le plus proche
 *    parent positionné), le gain inscrit dessus ; un clic déplie le détail par-dessus le bilan ;
 *  - variant="panel" (écran large) : la pièce et le détail côte à côte, toujours visibles.
 * Détail : temps de jeu, bonus du jour, plafond atteint, solde.
 */
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { formatGold, GOLD_DAILY_CAP, type GoldEarned } from '@/core/gold'

const props = withDefaults(defineProps<{ gold: GoldEarned | null | undefined; variant?: 'corner' | 'panel' }>(), { variant: 'corner' })

const total = computed(() => (props.gold ? props.gold.coins + props.gold.bonus : 0))
const open = ref(false)
const root = ref<HTMLElement | null>(null)
const id = useId()

/* le détail se referme en cliquant ailleurs ou avec Échap */
function onPointer(e: PointerEvent) {
  if (!root.value?.contains(e.target as Node)) open.value = false
}
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') open.value = false
}
watch(open, (v) => {
  if (v) {
    document.addEventListener('pointerdown', onPointer, true)
    document.addEventListener('keydown', onKey)
  } else {
    document.removeEventListener('pointerdown', onPointer, true)
    document.removeEventListener('keydown', onKey)
  }
})
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onPointer, true)
  document.removeEventListener('keydown', onKey)
})
</script>

<template>
  <div v-if="gold" ref="root" class="gold-earned" :class="`is-${variant}`">
    <div v-if="variant === 'panel'" class="coin-btn" role="img" :aria-label="`${formatGold(total)} pièces d'or gagnées`">
      <img :src="goldCoin" alt="" class="coin" draggable="false" />
      <span class="amount font-luckiest" aria-hidden="true">+{{ formatGold(total) }}</span>
    </div>
    <button
      v-else
      type="button" class="coin-btn"
      :aria-expanded="open" :aria-controls="`${id}-detail`"
      :aria-label="`${formatGold(total)} pièces d'or gagnées : voir le détail`"
      @click="open = !open"
    >
      <img :src="goldCoin" alt="" class="coin" draggable="false" />
      <span class="amount font-luckiest" aria-hidden="true">+{{ formatGold(total) }}</span>
    </button>

    <Transition name="detail">
      <div v-if="open || variant === 'panel'" :id="`${id}-detail`" class="detail" role="status">
        <p class="detail-h">Pièces gagnées</p>
        <dl>
          <div class="row">
            <dt class="font-luckiest">+{{ formatGold(gold.coins) }}</dt>
            <dd>{{ gold.minutes }} min de jeu</dd>
          </div>
          <div v-if="gold.bonus" class="row">
            <dt class="font-luckiest">+{{ formatGold(gold.bonus) }}</dt>
            <dd>bonus du jour <small>(1re partie)</small></dd>
          </div>
        </dl>
        <p v-if="gold.capped" class="capped">Plafond du jour atteint ({{ GOLD_DAILY_CAP }} pièces) : la suite demain !</p>
        <p class="balance">
          Solde : <b class="font-luckiest">{{ formatGold(gold.balance) }}</b>
          <img :src="goldCoin" alt="" class="mini" draggable="false" />
        </p>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.gold-earned { text-align: left; }
.is-corner { position: absolute; top: 8px; left: 10px; z-index: 5; }

.coin-btn {
  position: relative; display: grid; place-items: center; width: 54px; height: 54px;
  border-radius: 50%; cursor: pointer;
  animation: coin-in 0.6s cubic-bezier(0.2, 1.5, 0.4, 1) backwards 0.2s;
  transition: transform 0.15s;
}
button.coin-btn:hover { transform: scale(1.06) rotate(-4deg); }
.coin-btn:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
.coin { width: 100%; height: 100%; filter: drop-shadow(0 2px 4px color-mix(in srgb, var(--color-black) 70%, transparent)); }
/* le gain inscrit sur la pièce : clair, contour sombre pour rester lisible sur l'or */
.amount {
  position: absolute; inset: 0; display: grid; place-items: center; padding-top: 0.15em;
  font-size: 17px; line-height: 1; color: var(--color-parchment-50);
  -webkit-text-stroke: 3px var(--color-ink-900); paint-order: stroke fill;
  text-shadow: 0 1px 2px color-mix(in srgb, var(--color-black) 60%, transparent);
}

/* détail : petite zone qui passe par-dessus le bilan, sous la pièce */
.detail {
  position: absolute; top: calc(100% + 6px); left: 0; width: max-content; min-width: 200px; max-width: 260px;
  padding: 10px 12px; border-radius: 10px;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid color-mix(in srgb, var(--color-gold-500) 80%, transparent);
  box-shadow: 0 10px 24px color-mix(in srgb, var(--color-black) 55%, transparent);
  transform-origin: 24px -6px;
}
.detail::before { /* pointe vers la pièce */
  content: ''; position: absolute; top: -7px; left: 20px; width: 12px; height: 12px; rotate: 45deg;
  background: var(--color-ink-700);
  border-left: 1.5px solid color-mix(in srgb, var(--color-gold-500) 80%, transparent);
  border-top: 1.5px solid color-mix(in srgb, var(--color-gold-500) 80%, transparent);
}
.detail-h { margin: 0 0 6px; font-size: 10px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--color-gold-300); }
.detail dl { margin: 0; display: flex; flex-direction: column; gap: 3px; }
.row { display: flex; align-items: baseline; gap: 8px; }
.row dt { min-width: 3ch; font-size: 15px; padding-top: 0.1em; color: var(--color-gold-200); }
.row dd { margin: 0; font-size: 12px; color: var(--color-parchment-50); }
.row small { color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); }
.capped { margin: 6px 0 0; font-size: 11px; font-style: italic; color: var(--color-ember-200); }
.balance {
  display: flex; align-items: center; gap: 5px; margin: 8px 0 0; padding-top: 6px; font-size: 11px;
  border-top: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent);
  color: color-mix(in srgb, var(--color-parchment-50) 70%, transparent);
}
.balance b { font-size: 13px; font-weight: 400; padding-top: 0.1em; color: var(--color-gold-200); }
.mini { width: 14px; height: 14px; }

.detail-enter-active { transition: opacity 0.18s, transform 0.22s cubic-bezier(0.2, 1.4, 0.4, 1); }
.detail-leave-active { transition: opacity 0.12s, transform 0.12s; }
.detail-enter-from, .detail-leave-to { opacity: 0; transform: scale(0.85) translateY(-4px); }

/* panneau (écran large) : la pièce, puis le détail à plat à côté */
.is-panel { display: flex; align-items: center; gap: 14px; }
.is-panel .coin-btn { width: 64px; height: 64px; flex-shrink: 0; cursor: default; }
.is-panel .amount { font-size: 19px; }
.is-panel .detail {
  position: static; flex: 1; width: auto; min-width: 0; max-width: none; padding: 8px 12px;
  background: color-mix(in srgb, var(--color-black) 22%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent); box-shadow: none;
}
.is-panel .detail::before, .is-panel .detail-h { display: none; }

@keyframes coin-in { from { opacity: 0; transform: scale(0.4) rotate(-120deg); } }
@media (prefers-reduced-motion: reduce) {
  .coin-btn { animation: none; }
  .detail-enter-active, .detail-leave-active { transition: opacity 0.12s; }
  .detail-enter-from, .detail-leave-to { transform: none; }
}
</style>
