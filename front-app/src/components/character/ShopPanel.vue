<script setup lang="ts">
/**
 * La boutique (onglet de la page Personnage), à côté de la scène 3D de la Loge :
 *  - « À la une » : quelques articles renouvelés chaque lundi (App\Shop\Showcase) ;
 *  - tout le catalogue en vente, par famille (Visage, Cheveux, Tête, Tenue) ;
 *  - toucher un article le fait porter au personnage de la scène, sans toucher à l'apparence
 *    enregistrée (aperçu : `preview`) ; la barre du bas propose de l'acheter, ou de le porter s'il
 *    est déjà à soi.
 * Les invités voient la boutique mais n'achètent pas (règle de la monnaie).
 */
import { computed, onBeforeUnmount, ref } from 'vue'
import VIcon from '@/components/VIcon.vue'
import CosmeticThumb from '@/components/CosmeticThumb.vue'
import { useCosmetics, type CosmeticItem } from '@/composables/useCosmetics'
import { useLookEditor } from '@/composables/useLookEditor'
import { useShopPurchase } from '@/composables/useShopPurchase'
import { useAuth } from '@/composables/useAuth'
import type { MirrorFocus } from '@/composables/lookSlots'
import type { AvatarLook } from '@/core/three/characters'
import { formatGold } from '@/core/gold'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import { FAMILIES, familyOf, focusOf, kindOf, rarityLabel, rarityOf, wearCosmetic, type FamilyId } from './cosmeticWear'
import { tierClass } from '@/rewards'
import './rarity.css'

const emit = defineEmits<{ preview: [look: AvatarLook | null, focus: MirrorFocus] }>()

const cosmetics = useCosmetics()
const { draft, setAll, save } = useLookEditor()
const purchase = useShopPurchase()
const { isGuest } = useAuth()

/** tout ce qui est en vente, dans l'ordre du catalogue */
const forSale = computed(() => cosmetics.items.value.filter((c) => c.price != null))
const featured = computed(() => {
  const codes = cosmetics.shop.value?.featured ?? []
  return codes.map((code) => forSale.value.find((c) => c.code === code)).filter((c): c is CosmeticItem => !!c)
})
const family = ref<FamilyId | 'all'>('all')
const listed = computed(() => (family.value === 'all' ? forSale.value : forSale.value.filter((c) => familyOf(c) === family.value)))
const counts = computed(() => Object.fromEntries(FAMILIES.map((f) => [f.id, forSale.value.filter((c) => familyOf(c) === f.id).length])))

/** prochaine vitrine : « dans 3 jours », « demain » */
const renews = computed(() => {
  const at = cosmetics.shop.value?.renews_at
  if (!at) return ''
  const days = Math.ceil((new Date(at).getTime() - Date.now()) / 86_400_000)
  return days <= 1 ? 'Nouvelle vitrine demain' : `Nouvelle vitrine dans ${days} jours`
})

/* ─── article choisi : porté par le personnage de la scène ─── */
// par son code : après un achat, le catalogue rechargé dit qu'il est possédé
const selectedCode = ref<string | null>(null)
const selected = computed(() => forSale.value.find((c) => c.code === selectedCode.value) ?? null)
const preview = computed(() => (selected.value ? wearCosmetic(draft.value, selected.value) : null))
const isSel = (c: CosmeticItem) => selectedCode.value === c.code
function select(c: CosmeticItem) {
  selectedCode.value = isSel(c) ? null : c.code
  emit('preview', preview.value, selected.value ? focusOf(selected.value) : 'bust')
}
/** l'article est déjà porté dans l'apparence en cours */
const worn = computed(() => !!preview.value && JSON.stringify(preview.value) === JSON.stringify(draft.value))
const owned = (c: CosmeticItem) => !c.locked

/** porte l'article et enregistre l'apparence */
function wear(c: CosmeticItem) {
  setAll(wearCosmetic(draft.value, c))
  save()
  selectedCode.value = null
  emit('preview', null, 'bust')
}
function buy(c: CosmeticItem) {
  // l'article acheté reste choisi : sa carte passe à « Possédé »
  purchase.ask(c, () => wear(c))
}

onBeforeUnmount(() => emit('preview', null, 'bust'))
</script>

<template>
  <section class="cst-panel shop flex min-w-0 flex-col overflow-hidden backdrop-blur-md" aria-label="Boutique">
    <div class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 pt-4 sm:px-4">
      <!-- rien en vente -->
      <div v-if="cosmetics.loaded.value && !forSale.length" class="grid h-full place-items-center px-6 py-16 text-center">
        <div>
          <VIcon name="lock" class="mx-auto text-3xl text-gold-300/60" />
          <p class="font-luckiest mt-3 text-xl text-parchment-50">La boutique ouvre bientôt</p>
          <p class="mt-1 text-sm italic text-parchment-50/55">De nouveaux articles arrivent : garde tes pièces !</p>
        </div>
      </div>

      <template v-else>
        <!-- à la une -->
        <section v-if="featured.length" aria-labelledby="shop-featured">
          <header class="mb-2.5 flex items-baseline justify-between gap-3">
            <h2 id="shop-featured" class="flex items-center gap-1.5 font-luckiest text-[15px] uppercase tracking-[.2em] text-gold-300">
              <span aria-hidden="true">★</span> À la une
            </h2>
            <span class="text-[11px] italic text-parchment-50/50">{{ renews }}</span>
          </header>
          <ul class="featured">
            <li v-for="c in featured" :key="c.code">
              <button type="button" class="card is-featured rar-card" :class="[tierClass(rarityOf(c)), { on: isSel(c), owned: owned(c) }]" :aria-pressed="isSel(c)" @click="select(c)">
                <CosmeticThumb :item="c" class="card-thumb" />
                <span class="card-name">{{ c.label }}</span>
                <span class="card-kind"><span class="rar-tag">{{ rarityLabel(c) }}</span> · {{ kindOf(c) }}</span>
                <span v-if="owned(c)" class="card-owned"><VIcon name="check" /> Possédé</span>
                <span v-else class="card-price"><img :src="goldCoin" alt="" /> {{ formatGold(c.price) }}</span>
              </button>
            </li>
          </ul>
        </section>

        <!-- tout le catalogue -->
        <section class="mt-5" aria-labelledby="shop-all">
          <h2 id="shop-all" class="mb-2.5 font-luckiest text-[15px] uppercase tracking-[.2em] text-gold-300">Tout le catalogue</h2>
          <nav class="chips flex gap-1.5 overflow-x-auto" aria-label="Familles">
            <button type="button" class="chip" :class="{ on: family === 'all' }" :aria-pressed="family === 'all'" @click="family = 'all'">Tout</button>
            <template v-for="f in FAMILIES" :key="f.id">
              <button
                v-if="counts[f.id]" type="button" class="chip" :class="{ on: family === f.id }"
                :aria-pressed="family === f.id" @click="family = f.id"
              ><VIcon :name="f.icon" /> {{ f.label }}</button>
            </template>
          </nav>
          <ul class="grid-cards mt-3">
            <li v-for="c in listed" :key="c.code">
              <button type="button" class="card rar-card" :class="[tierClass(rarityOf(c)), { on: isSel(c), owned: owned(c) }]" :aria-pressed="isSel(c)" @click="select(c)">
                <CosmeticThumb :item="c" class="card-thumb" />
                <span class="card-name">{{ c.label }}</span>
                <span class="card-kind rar-tag">{{ rarityLabel(c) }}</span>
                <span v-if="owned(c)" class="card-owned"><VIcon name="check" /> Possédé</span>
                <span v-else class="card-price"><img :src="goldCoin" alt="" /> {{ formatGold(c.price) }}</span>
              </button>
            </li>
          </ul>
        </section>
      </template>
    </div>

    <!-- article choisi : l'acheter, ou le porter s'il est déjà à soi -->
    <Transition name="bar">
      <footer v-if="selected" class="buybar" aria-live="polite">
        <p class="min-w-0 flex-1 leading-tight">
          <span class="block truncate font-bold text-parchment-50">{{ selected.label }}</span>
          <span class="text-xs text-parchment-50/55" :class="tierClass(rarityOf(selected))"><span class="rar-tag">{{ rarityLabel(selected) }}</span> · {{ kindOf(selected) }}</span>
        </p>
        <template v-if="owned(selected)">
          <span v-if="worn" class="flex items-center gap-1 text-sm text-gold-200"><VIcon name="check" /> Tu le portes</span>
          <button v-else type="button" class="cst-btn h-10 px-4 text-sm" @click="wear(selected)">Le porter</button>
        </template>
        <RouterLink v-else-if="isGuest" to="/auth" class="cst-btn-ghost inline-flex h-10 items-center px-3 text-xs">Crée un compte pour acheter</RouterLink>
        <button v-else type="button" class="cst-btn h-10 gap-1.5 px-4 text-sm" @click="buy(selected)">
          <img :src="goldCoin" alt="" class="h-5 w-5" /> {{ formatGold(selected.price) }} · Acheter
        </button>
      </footer>
    </Transition>
  </section>
</template>

<style scoped>
.shop { height: min(640px, calc(100dvh - 250px)); min-height: 440px; }
@media (max-width: 1023px) { .shop { height: auto; min-height: 420px; overflow: visible; } }

.featured { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
@media (min-width: 640px) { .featured { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
.grid-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(112px, 1fr)); gap: 8px; }

.card {
  position: relative; display: flex; width: 100%; flex-direction: column; align-items: center; gap: 2px; padding: 6px 6px 9px;
  border-radius: 10px; border: 1px solid color-mix(in srgb, var(--color-gold-300) 14%, transparent);
  background: color-mix(in srgb, var(--color-black) 25%, transparent); transition: border-color .15s, transform .15s;
}
.card:hover { border-color: color-mix(in srgb, var(--color-gold-300) 50%, transparent); }
.card:active { transform: scale(.97); }
.card.on { border-color: var(--color-gold-300); box-shadow: 0 0 0 1px var(--color-gold-300), 0 0 18px -6px var(--color-gold-300); }
.card.is-featured {
  background:
    radial-gradient(ellipse 80% 60% at 50% 30%, color-mix(in srgb, var(--color-gold-300) 12%, transparent), transparent 70%),
    color-mix(in srgb, var(--color-black) 30%, transparent);
  border-color: color-mix(in srgb, var(--color-gold-300) 30%, transparent);
}
.card-thumb { width: 100%; aspect-ratio: 1; }
.card-name { width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: center; font-size: 13px; font-weight: 600; color: var(--color-parchment-100); }
.card-kind { font-size: 10px; text-transform: uppercase; letter-spacing: .1em; color: color-mix(in srgb, var(--color-parchment-50) 45%, transparent); }
.card-price { display: inline-flex; align-items: center; gap: 4px; margin-top: 2px; font-size: 13px; font-weight: 700; color: var(--color-gold-200); font-variant-numeric: tabular-nums; }
.card-price img { width: 16px; height: 16px; }
.card-owned { display: inline-flex; align-items: center; gap: 4px; margin-top: 2px; font-size: 12px; color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); }
.card.owned .card-thumb { opacity: .85; }

.chips { scrollbar-width: none; }
.chips::-webkit-scrollbar { display: none; }
.chip {
  display: inline-flex; flex-shrink: 0; align-items: center; gap: 6px; height: 32px; padding: 0 13px; border-radius: 9999px;
  font-size: 13px; font-weight: 600; white-space: nowrap;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 22%, transparent);
  color: color-mix(in srgb, var(--color-parchment-50) 75%, transparent);
}
.chip:hover { border-color: color-mix(in srgb, var(--color-gold-300) 55%, transparent); }
.chip.on { background: color-mix(in srgb, var(--color-gold-300) 16%, transparent); border-color: var(--color-gold-300); color: var(--color-gold-100); }

.buybar {
  display: flex; align-items: center; gap: 12px; padding: 10px 12px 10px 16px;
  border-top: 1px solid color-mix(in srgb, var(--color-gold-300) 25%, transparent);
  background: color-mix(in srgb, var(--color-ink-975) 92%, transparent);
}
@media (max-width: 1023px) { .buybar { position: sticky; bottom: 0; z-index: 5; border-radius: 0 0 12px 12px; } }
@media (max-width: 639px) { .buybar { padding-right: 84px; padding-bottom: max(10px, env(safe-area-inset-bottom)); } }
.bar-enter-active, .bar-leave-active { transition: transform .22s ease, opacity .22s ease; }
.bar-enter-from, .bar-leave-to { transform: translateY(100%); opacity: 0; }
@media (prefers-reduced-motion: reduce) { .bar-enter-active, .bar-leave-active { transition: none; } }
</style>
