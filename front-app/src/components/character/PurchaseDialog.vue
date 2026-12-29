<script setup lang="ts">
/**
 * Fenêtre d'achat d'un article de la boutique (état partagé : useShopPurchase) : confirmation avec le
 * solde après achat, puis « … est à toi ! » et « Le porter maintenant ». Montée une fois, par la Loge.
 */
import { computed } from 'vue'
import VIcon from '@/components/VIcon.vue'
import CosmeticThumb from '@/components/CosmeticThumb.vue'
import { useShopPurchase } from '@/composables/useShopPurchase'
import { useAuth } from '@/composables/useAuth'
import { formatGold } from '@/core/gold'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { kindOf, rarityLabel, rarityOf } from './cosmeticWear'
import { tierClass } from '@/rewards'
import './rarity.css'

const purchase = useShopPurchase()
const { user } = useAuth()

const item = computed(() => purchase.item.value)
const price = computed(() => item.value?.price ?? 0)
const gold = computed(() => user.value?.gold ?? 0)
const missing = computed(() => Math.max(0, price.value - gold.value))
</script>

<template>
  <Teleport to="body">
    <Transition name="pop">
      <div v-if="item" class="cst-backdrop fixed inset-0 z-[70] grid place-items-center p-5" @click.self="purchase.close()">
        <div class="cst-panel dialog w-full max-w-sm p-5 text-center text-parchment-50" role="dialog" aria-modal="true" :aria-label="`Acheter ${item.label}`">
          <!-- confirmation -->
          <template v-if="purchase.step.value !== 'done'">
            <CosmeticThumb :item="item" class="mx-auto h-28 w-28" />
            <p class="mt-3 text-xs font-bold uppercase tracking-[.16em] text-gold-300/80" :class="tierClass(rarityOf(item))"><span class="rar-tag">{{ rarityLabel(item) }}</span> · {{ kindOf(item) }}</p>
            <h2 class="font-luckiest mt-1 text-2xl text-parchment-50">{{ item.label }}</h2>
            <p class="mt-3 flex items-center justify-center gap-2 text-lg font-bold tabular-nums text-gold-200">
              <img :src="goldCoin" alt="" class="h-7 w-7" /> {{ formatGold(price) }}
            </p>
            <p v-if="missing" class="mt-2 text-sm text-ember-200">Il te manque {{ formatGold(missing) }} pièces.</p>
            <p v-else class="mt-2 text-xs text-parchment-50/55">Ton solde après l’achat : {{ formatGold(gold - price) }} pièces</p>
            <p v-if="purchase.error.value" class="mt-3 text-sm text-ember-200" role="alert">{{ purchase.error.value }}</p>
            <div class="mt-5 flex flex-col gap-2">
              <button
                type="button" class="cst-btn min-h-11" :disabled="!!missing || purchase.step.value === 'buying'"
                @click="purchase.confirm()"
              >
                <template v-if="purchase.step.value === 'buying'">Achat…</template>
                <template v-else>Acheter pour {{ formatGold(price) }} pièces</template>
              </button>
              <button type="button" class="cst-link min-h-11" :disabled="purchase.step.value === 'buying'" @click="purchase.close()">Annuler</button>
            </div>
          </template>

          <!-- acheté -->
          <template v-else>
            <div class="burst mx-auto" aria-hidden="true">
              <img v-for="i in 8" :key="i" :src="goldCoin" alt="" class="coin" :style="{ '--a': `${i * 45}deg` }" />
              <CosmeticThumb :item="item" class="relative h-28 w-28" />
            </div>
            <h2 class="font-luckiest mt-3 text-2xl text-parchment-50">{{ item.label }}</h2>
            <p class="mt-1 flex items-center justify-center gap-1.5 text-sm text-gold-200"><VIcon name="check" /> est à toi !</p>
            <div class="mt-5 flex flex-col gap-2">
              <button type="button" class="cst-btn min-h-11" @click="purchase.wear()">Le porter maintenant</button>
              <button type="button" class="cst-link min-h-11" @click="purchase.close()">Plus tard</button>
            </div>
          </template>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.pop-enter-active, .pop-leave-active { transition: opacity .18s ease; }
.pop-enter-active .dialog, .pop-leave-active .dialog { transition: transform .18s ease; }
.pop-enter-from, .pop-leave-to { opacity: 0; }
.pop-enter-from .dialog, .pop-leave-to .dialog { transform: scale(.94); }

/* pièces qui jaillissent autour de l'article acheté */
.burst { position: relative; display: grid; width: 7rem; height: 7rem; place-items: center; }
.coin {
  position: absolute; left: 50%; top: 50%; width: 22px; height: 22px; margin: -11px 0 0 -11px; opacity: 0;
  animation: coin .9s cubic-bezier(.2, .8, .3, 1) forwards;
}
@keyframes coin {
  0% { opacity: 0; transform: rotate(var(--a)) translateY(0) scale(.5); }
  25% { opacity: 1; }
  100% { opacity: 0; transform: rotate(var(--a)) translateY(-78px) scale(1); }
}
@media (prefers-reduced-motion: reduce) {
  .coin { display: none; }
  .pop-enter-active, .pop-leave-active, .pop-enter-active .dialog, .pop-leave-active .dialog { transition: none; }
}
</style>
