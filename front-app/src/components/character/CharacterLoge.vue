<script setup lang="ts">
/**
 * La Loge (page « Personnage ») : voir, essayer et enregistrer son apparence au même endroit.
 *  - à gauche, le personnage 3D en direct dans une alcôve éclairée à la bougie (il pivote au
 *    glissement, la caméra se rapproche du visage pour les éléments de la tête) ;
 *  - à droite, 4 familles (Visage, Cheveux, Tête, Tenue), leurs éléments en sous-onglets, et pour
 *    l'élément choisi ses variantes en vignettes (ou en pastilles pour une couleur) ;
 *  - toucher une variante l'essaie aussitôt ; une variante verrouillée s'essaie aussi (cadenas,
 *    et la barre du bas dit comment l'obtenir) mais ne s'enregistre pas.
 * On travaille sur le brouillon de l'éditeur (useLookEditor) : la barre Annuler / Enregistrer
 * n'apparaît qu'en cas de modification ; quitter la page avec un brouillon demande confirmation.
 * Un élément verrouillé en vente montre son prix, et la barre propose de l'acheter.
 * Mode « shop » : la boutique (ShopPanel) remplace le vestiaire ; l'article qu'on y regarde est porté
 * par le personnage de la scène, sans toucher au brouillon.
 */
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import VIcon from '@/components/VIcon.vue'
import CosmeticThumb from '@/components/CosmeticThumb.vue'
import { useLookEditor } from '@/composables/useLookEditor'
import { useAvatarLook } from '@/composables/useAvatarLook'
import { useCosmetics, type CosmeticItem } from '@/composables/useCosmetics'
import { LOOK_SLOTS, matchingPreset, type LookSlot, type SlotOption } from '@/composables/lookSlots'
import { PRESETS, presetLook, randomLook, type AvatarLook } from '@/core/three/characters'
import { useShopPurchase } from '@/composables/useShopPurchase'
import { formatGold } from '@/core/gold'
import goldCoin from '@/assets/images/brand/gold-coin.webp'
import type { MirrorFocus } from '@/composables/lookSlots'
import ShopPanel from './ShopPanel.vue'
import { tierClass } from '@/rewards'
import { rarityOf } from './cosmeticWear'
import './rarity.css'
import PurchaseDialog from './PurchaseDialog.vue'

const MirrorBust = defineAsyncComponent(() => import('@/components/MirrorBust.vue'))

const props = withDefaults(defineProps<{ mode?: 'loge' | 'shop' }>(), { mode: 'loge' })

const { draft, dirty, savedFlash, begin, setAll, save, blocked, blockedMessage } = useLookEditor()
const { look: saved } = useAvatarLook()
const cosmetics = useCosmetics()
const { lockHint, colorLabel, allowed } = cosmetics

onMounted(begin)
// le look du compte arrive après coup (connexion, autre appareil) : on suit, sauf brouillon en cours
watch(saved, (next, prev) => { if (JSON.stringify(draft.value) === JSON.stringify(prev)) setAll(next) })

/* ─── familles et éléments ─── */
const FAMILIES = [
  { id: 'visage', label: 'Visage', icon: 'cat-skin', slots: ['skin', 'mood', 'glasses'] },
  { id: 'cheveux', label: 'Cheveux', icon: 'cat-hair', slots: ['hair', 'hairColor', 'beard', 'mustache'] },
  { id: 'tete', label: 'Tête', icon: 'cat-hat', slots: ['hat', 'hatColor', 'hatBand'] },
  { id: 'tenue', label: 'Tenue', icon: 'cat-outfit', slots: ['build', 'coat', 'shirt', 'buttons', 'neck', 'neckColor'] },
] as const
/** nom court en sous-onglet (la famille dit déjà de quoi il s'agit) */
const SHORT: Record<string, string> = { hairColor: 'Couleur', hatColor: 'Couleur', hatBand: 'Ruban', neckColor: 'Couleur au cou' }
/** éléments de couleur (pastilles) → palette du catalogue */
const COLOR_SLOTS: Record<string, string> = {
  hairColor: 'hair', hatColor: 'hat', hatBand: 'accent', coat: 'outfit', shirt: 'shirt', buttons: 'accent', neckColor: 'accent',
}

const familyId = ref<(typeof FAMILIES)[number]['id']>('visage')
const family = computed(() => FAMILIES.find((f) => f.id === familyId.value)!)
/** éléments de la famille qui ont un sens pour ce look (pas de couleur de chapeau sans chapeau…) */
const slots = computed<LookSlot[]>(() => family.value.slots
  .map((id) => LOOK_SLOTS.find((s) => s.id === id)!)
  .filter((s) => !s.when || s.when(draft.value)))
const slotId = ref('skin')
const slot = computed<LookSlot>(() => slots.value.find((s) => s.id === slotId.value) ?? slots.value[0]!)
watch(familyId, () => { slotId.value = slots.value[0]!.id; lastLock.value = null })
watch(slots, (list) => { if (!list.some((s) => s.id === slotId.value)) slotId.value = list[0]!.id })
const isColor = computed(() => slot.value.id in COLOR_SLOTS)
const field = computed(() => slot.value.id as keyof AvatarLook)

/* ─── variantes ─── */
const same = (a: unknown, b: unknown) =>
  typeof a === 'string' && typeof b === 'string' ? a.toLowerCase() === b.toLowerCase() : a === b
const isOn = (o: SlotOption) => same(slot.value.get(draft.value), o.value)
const lockOf = (o: SlotOption) => lockHint(field.value, o.value)
/** rareté de la variante (rang des blasons) */
const tierOf = (o: SlotOption) => tierClass(rarityOf(cosmetics.itemFor(field.value, o.value)))
const rareOf = (o: SlotOption) => rarityOf(cosmetics.itemFor(field.value, o.value)) !== 'bronze'
/** élément verrouillé en vente : son prix */
const priceOf = (o: SlotOption) => (lockOf(o) ? cosmetics.itemFor(field.value, o.value)?.price ?? null : null)
const labelOf = (o: SlotOption) => (o.color && isColor.value ? colorLabel(field.value, o.color, o.label) : o.label)
/** « objet » à photographier pour la vignette (même rendu que les vignettes du catalogue) */
function thumbItem(o: SlotOption): CosmeticItem {
  // « sans moustache » : la tête nue
  if (slot.value.id === 'mustache' && o.value === false) return { code: 'loge:beard:aucune', category: 'beard', value: 'aucune', label: o.label, locked: false }
  return { code: `loge:${slot.value.id}:${String(o.value)}`, category: slot.value.id, value: o.value, label: o.label, locked: false }
}

/** dernière variante verrouillée essayée : la barre du bas dit comment l'obtenir */
const lastLock = ref<{ label: string; hint: string; item: CosmeticItem | null } | null>(null)
function pick(o: SlotOption) {
  setAll(slot.value.apply(draft.value, o.value))
  const hint = lockOf(o)
  lastLock.value = hint ? { label: labelOf(o), hint, item: cosmetics.itemFor(field.value, o.value) ?? null } : null
}
/** l'élément verrouillé essayé est en vente (et toujours porté) : on peut l'acheter */
const forSale = computed(() => {
  const it = lastLock.value?.item
  return it?.price != null && it.locked && blocked.value.some((b) => b.item.code === it.code) ? it : null
})
const purchase = useShopPurchase()
function buyTried() {
  const it = forSale.value
  // « Le porter maintenant » : le brouillon le porte déjà, il suffit d'enregistrer
  if (it) purchase.ask({ ...it, label: lastLock.value?.label ?? it.label }, () => { save(); lastLock.value = null })
}

/* ─── actions sur le personnage ─── */
const presetsOpen = ref(false)
const currentPreset = computed(() => matchingPreset(draft.value))
function usePreset(id: string) {
  setAll(presetLook(id, draft.value.skin))
  presetsOpen.value = false
  lastLock.value = null
}
function shuffle() { setAll(randomLook(allowed)); lastLock.value = null }
function cancel() { setAll({ ...saved.value }); lastLock.value = null }
function onSave() { save(); lastLock.value = null }

/** message de la barre du bas */
const barText = computed(() => {
  if (savedFlash.value && !dirty.value) return 'Apparence enregistrée.'
  if (forSale.value && lastLock.value) {
    const price = `${formatGold(forSale.value.price)} pièces`
    return forSale.value.hint === 'En vente à la boutique'
      ? `« ${lastLock.value.label} » : en vente pour ${price}`
      : `« ${lastLock.value.label} » : ${lastLock.value.hint}, ou ${price}`
  }
  if (lastLock.value && blocked.value.length) return `« ${lastLock.value.label} » : ${lastLock.value.hint}`
  if (blocked.value.length) return blockedMessage.value
  return 'Modifications non enregistrées.'
})
const barShown = computed(() => dirty.value || savedFlash.value)

/* ─── compteur de la garde-robe ─── */
const owned = computed(() => cosmetics.items.value.filter((c) => !c.locked).length)
const total = computed(() => cosmetics.items.value.length)

/* ─── quitter avec un brouillon ─── */
const leaveAsk = ref<((ok: boolean) => void) | null>(null)
onBeforeRouteLeave(() => {
  if (!dirty.value) return true
  return new Promise<boolean>((resolve) => { leaveAsk.value = (ok) => { leaveAsk.value = null; resolve(ok) } })
})
function leaveSaving() {
  save()
  leaveAsk.value?.(true)
}
function leaveDiscarding() {
  cancel()
  leaveAsk.value?.(true)
}
const onUnload = (e: BeforeUnloadEvent) => { if (dirty.value) e.preventDefault() }
onMounted(() => window.addEventListener('beforeunload', onUnload))
onBeforeUnmount(() => window.removeEventListener('beforeunload', onUnload))

const ready = ref(false)

/* ─── boutique : l'article regardé est porté par le personnage de la scène ─── */
const shopPreview = ref<AvatarLook | null>(null)
const shopFocus = ref<MirrorFocus>('bust')
function onPreview(look: AvatarLook | null, focus: MirrorFocus) {
  shopPreview.value = look
  shopFocus.value = focus
}
const stageLook = computed(() => (props.mode === 'shop' && shopPreview.value) || draft.value)
const stageFocus = computed<MirrorFocus>(() => (props.mode === 'shop' ? shopFocus.value : slot.value.focus))
</script>

<template>
  <div class="loge grid items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-6">
    <!-- ═════════ La scène : le personnage en direct ═════════ -->
    <section class="cst-panel stage backdrop-blur-md" aria-label="Aperçu du personnage">
      <div class="stage-view">
        <div class="stage-light" aria-hidden="true" />
        <div class="stage-floor" aria-hidden="true" />
        <MirrorBust :look="stageLook" :focus="stageFocus" :distance="1.2" @ready="ready = true" />
        <div v-if="!ready" class="stage-wait" aria-hidden="true"><span /></div>
        <p class="stage-tip" aria-hidden="true"><VIcon name="chevron-left" /> Glisse pour le faire pivoter <VIcon name="chevron-right" /></p>
        <!-- modèles tout faits (au teint du joueur), posés sur le bas de la scène -->
        <Transition name="fade">
          <div v-if="presetsOpen" class="presets" role="group" aria-label="Modèles">
            <button
              v-for="p in PRESETS" :key="p.id" type="button" class="preset" :class="{ on: currentPreset === p.id }"
              :aria-pressed="currentPreset === p.id" @click="usePreset(p.id)"
            >{{ p.name }}</button>
          </div>
        </Transition>
      </div>
      <footer class="stage-foot">
        <button type="button" class="tool" :aria-expanded="presetsOpen" @click="presetsOpen = !presetsOpen">
          <VIcon name="user" /> Modèles
        </button>
        <button type="button" class="tool" @click="shuffle"><VIcon name="dice" /> Au hasard</button>
      </footer>
    </section>

    <!-- ═════════ La boutique ═════════ -->
    <ShopPanel v-if="mode === 'shop'" @preview="onPreview" />

    <!-- ═════════ Le vestiaire : familles, éléments, variantes ═════════ -->
    <section v-else class="cst-panel vestiary flex min-w-0 flex-col overflow-hidden backdrop-blur-md" aria-label="Vestiaire">
      <header class="flex items-center gap-3 border-b border-gold-300/15 px-3 sm:px-4">
        <nav class="families flex flex-1 gap-1" role="tablist" aria-label="Familles">
          <button
            v-for="f in FAMILIES" :key="f.id" type="button" role="tab" class="family"
            :class="{ on: f.id === familyId }" :aria-selected="f.id === familyId" @click="familyId = f.id"
          >
            <VIcon :name="f.icon" class="family-icon" />
            <span>{{ f.label }}</span>
          </button>
        </nav>
        <span v-if="total" class="hidden shrink-0 text-xs tabular-nums text-parchment-50/50 sm:inline" :title="`${owned} éléments débloqués sur ${total}`">
          <VIcon name="lock" class="mr-0.5 -mt-0.5 inline text-[11px]" />{{ owned }}/{{ total }}
        </span>
      </header>

      <!-- éléments de la famille -->
      <nav class="parts flex gap-1.5 overflow-x-auto px-3 pt-3 sm:px-4" aria-label="Éléments">
        <button
          v-for="s in slots" :key="s.id" type="button" class="part" :class="{ on: s.id === slot.id }"
          :aria-pressed="s.id === slot.id" @click="slotId = s.id"
        >{{ SHORT[s.id] ?? s.label }}</button>
      </nav>

      <div class="min-h-0 flex-1 overflow-y-auto px-3 pb-4 pt-3 sm:px-4">
        <!-- couleurs : pastilles -->
        <ul v-if="isColor" class="swatches" :aria-label="slot.label">
          <li v-for="o in slot.options" :key="String(o.value)">
            <button
              type="button" class="swatch" :class="[tierOf(o), { on: isOn(o), locked: !!lockOf(o), none: !o.color, rare: rareOf(o) }]"
              :aria-pressed="isOn(o)" :aria-label="`${labelOf(o)}${lockOf(o) ? ' (verrouillé)' : ''}`"
              :title="lockOf(o) ? `${labelOf(o)} : ${lockOf(o)}` : labelOf(o)" @click="pick(o)"
            >
              <span class="swatch-dot" :style="{ background: o.color ?? undefined }" />
              <VIcon v-if="lockOf(o)" name="lock" class="swatch-lock" />
            </button>
          </li>
        </ul>
        <!-- objets : vignettes -->
        <ul v-else class="tiles" :aria-label="slot.label">
          <li v-for="o in slot.options" :key="String(o.value)">
            <button
              type="button" class="tile rar-card" :class="[tierOf(o), { on: isOn(o), locked: !!lockOf(o) }]"
              :aria-pressed="isOn(o)" :aria-label="`${o.label}${lockOf(o) ? ' (verrouillé)' : ''}`"
              :title="lockOf(o) ?? undefined" @click="pick(o)"
            >
              <CosmeticThumb :item="thumbItem(o)" class="tile-thumb" />
              <span class="tile-name">{{ o.label }}</span>
              <span v-if="priceOf(o) != null" class="tile-price"><img :src="goldCoin" alt="" /> {{ formatGold(priceOf(o)) }}</span>
              <VIcon v-if="lockOf(o)" name="lock" class="tile-lock" />
              <VIcon v-else-if="isOn(o)" name="check" class="tile-check" />
            </button>
          </li>
        </ul>
        <p class="mt-4 text-xs italic text-parchment-50/45">Les éléments verrouillés se gagnent en jouant : essaie-les pour savoir comment.</p>
      </div>

      <!-- barre d'enregistrement : seulement s'il y a quelque chose à enregistrer -->
      <Transition name="bar">
        <footer v-if="barShown" class="savebar" aria-live="polite">
          <p class="savebar-text" :class="{ warn: blocked.length && !savedFlash, ok: savedFlash && !dirty }">
            <VIcon v-if="savedFlash && !dirty" name="check" />
            <VIcon v-else-if="blocked.length" name="lock" />
            <span>{{ barText }}</span>
          </p>
          <div v-if="dirty" class="flex shrink-0 gap-2">
            <button type="button" class="cst-btn-ghost h-10 px-4 text-sm" @click="cancel">Annuler</button>
            <button v-if="forSale" type="button" class="cst-btn h-10 gap-1.5 px-4 text-sm" @click="buyTried">
              <img :src="goldCoin" alt="" class="h-5 w-5" /> Acheter
            </button>
            <button v-else type="button" class="cst-btn h-10 px-4 text-sm" :disabled="blocked.length > 0" @click="onSave">Enregistrer</button>
          </div>
        </footer>
      </Transition>
    </section>

    <PurchaseDialog />

    <!-- quitter la page avec des changements non enregistrés -->
    <Teleport to="body">
      <div v-if="leaveAsk" class="cst-backdrop fixed inset-0 z-[70] grid place-items-center p-6" role="dialog" aria-modal="true" aria-label="Changements non enregistrés">
        <div class="cst-panel w-full max-w-sm p-5 text-center text-parchment-50">
          <p class="mb-4 font-semibold">Quitter sans enregistrer ton apparence ?</p>
          <div class="flex flex-col gap-2">
            <button v-if="!blocked.length" type="button" class="cst-btn min-h-11" @click="leaveSaving">Enregistrer et quitter</button>
            <button type="button" class="cst-btn-ghost min-h-11" @click="leaveDiscarding">Quitter sans enregistrer</button>
            <button type="button" class="cst-link min-h-11" @click="leaveAsk?.(false)">Rester</button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
/* ─── la scène ─── */
.stage { display: flex; min-width: 0; flex-direction: column; overflow: hidden; height: min(640px, calc(100dvh - 250px)); min-height: 440px; }
@media (min-width: 1024px) { .stage { position: sticky; top: 7rem; } }
.stage-view {
  position: relative; min-height: 0; flex: 1; overflow: hidden;
  background: radial-gradient(ellipse 120% 90% at 50% 20%, color-mix(in srgb, var(--color-night-500) 22%, transparent), transparent 70%);
}
/* un halo chaud derrière le personnage, qui respire doucement */
.stage-light {
  position: absolute; inset: 0; pointer-events: none;
  background: radial-gradient(ellipse 55% 45% at 50% 40%, color-mix(in srgb, #ffcf8a 14%, transparent), transparent 70%);
  animation: breathe 5s ease-in-out infinite;
}
@keyframes breathe { 0%, 100% { opacity: .75 } 50% { opacity: 1 } }
/* le sol : une ombre ovale sous le buste */
.stage-floor {
  position: absolute; left: 15%; right: 15%; bottom: -6%; height: 22%; pointer-events: none; border-radius: 50%;
  background: radial-gradient(ellipse at 50% 50%, color-mix(in srgb, var(--color-gold-300) 12%, transparent), transparent 70%);
}
.stage-wait { position: absolute; inset: 0; display: grid; place-items: center; }
.stage-wait span {
  width: 34px; height: 34px; border-radius: 9999px;
  border: 3px solid color-mix(in srgb, var(--color-gold-300) 25%, transparent); border-top-color: var(--color-gold-300);
  animation: spin 1s linear infinite;
}
@keyframes spin { to { transform: rotate(360deg) } }
.stage-tip {
  position: absolute; left: 0; right: 0; top: 12px; display: flex; align-items: center; justify-content: center; gap: 6px;
  pointer-events: none; font-size: 11px; font-style: italic; color: color-mix(in srgb, var(--color-parchment-50) 40%, transparent);
}
.stage-foot {
  display: flex; justify-content: center; gap: 8px; padding: 10px 12px;
  border-top: 1px solid color-mix(in srgb, var(--color-gold-300) 15%, transparent);
}
.tool {
  display: inline-flex; align-items: center; gap: 7px; height: 36px; padding: 0 14px; border-radius: 9999px;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 40%, transparent);
  background: color-mix(in srgb, var(--color-ink-975) 70%, transparent);
  font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--color-gold-200);
  transition: background-color .15s;
}
.tool:hover, .tool[aria-expanded='true'] { background: color-mix(in srgb, var(--color-gold-300) 14%, var(--color-ink-975)); }
.presets {
  position: absolute; left: 10px; right: 10px; bottom: 10px; z-index: 2;
  display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; padding: 10px; border-radius: 12px;
  background: color-mix(in srgb, var(--color-ink-975) 85%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 20%, transparent);
}
.preset {
  height: 32px; padding: 0 12px; border-radius: 9999px; font-size: 13px;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 25%, transparent);
  background: color-mix(in srgb, var(--color-ink-975) 75%, transparent); color: var(--color-parchment-100);
}
.preset:hover { border-color: color-mix(in srgb, var(--color-gold-300) 60%, transparent); }
.preset.on { background: var(--color-gold-300); border-color: var(--color-gold-300); color: var(--color-ink-900); font-weight: 700; }
.fade-enter-active, .fade-leave-active { transition: opacity .18s ease, transform .18s ease; }
.fade-enter-from, .fade-leave-to { opacity: 0; transform: translateY(6px); }
/* téléphone, tablette : la scène reste en haut de l'écran pendant qu'on parcourt le vestiaire */
@media (max-width: 1023px) {
  .stage { position: sticky; top: 6px; z-index: 6; height: 40dvh; min-height: 260px; box-shadow: 0 10px 24px -6px var(--color-black); }
  .stage-tip { display: none; }
  .stage-foot { padding: 6px 10px; }
  .tool { height: 32px; padding: 0 12px; font-size: 11px; }
}

/* ─── le vestiaire ─── */
.vestiary { height: min(640px, calc(100dvh - 250px)); min-height: 440px; }
/* téléphone, tablette : la page défile, la barre d'enregistrement reste collée en bas de l'écran */
@media (max-width: 1023px) { .vestiary { height: auto; min-height: 420px; overflow: visible; } }
.family {
  position: relative; display: inline-flex; flex: 1; align-items: center; justify-content: center; gap: 7px;
  padding: 14px 4px 12px; font-size: 12px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase;
  color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); transition: color .15s;
}
.family:hover { color: var(--color-parchment-50); }
.family.on { color: var(--color-gold-200); }
.family.on::after {
  content: ''; position: absolute; left: 12%; right: 12%; bottom: -1px; height: 2px; border-radius: 2px;
  background: var(--color-gold-300);
}
.family-icon { font-size: 18px; }
@media (max-width: 420px) { .family { flex-direction: column; gap: 3px; font-size: 10px; letter-spacing: .08em; } }

.parts { scrollbar-width: none; }
.parts::-webkit-scrollbar { display: none; }
.part {
  flex-shrink: 0; height: 32px; padding: 0 13px; border-radius: 9999px; font-size: 13px; font-weight: 600; white-space: nowrap;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 22%, transparent);
  color: color-mix(in srgb, var(--color-parchment-50) 75%, transparent);
}
.part:hover { border-color: color-mix(in srgb, var(--color-gold-300) 55%, transparent); }
.part.on { background: color-mix(in srgb, var(--color-gold-300) 16%, transparent); border-color: var(--color-gold-300); color: var(--color-gold-100); }

.tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(104px, 1fr)); gap: 8px; }
.tile {
  position: relative; display: flex; width: 100%; flex-direction: column; align-items: center; gap: 4px; padding: 6px 6px 8px;
  border-radius: 10px; border: 1px solid color-mix(in srgb, var(--color-gold-300) 14%, transparent);
  background: color-mix(in srgb, var(--color-black) 25%, transparent); transition: border-color .15s, transform .15s;
}
.tile:hover { border-color: color-mix(in srgb, var(--color-gold-300) 50%, transparent); }
.tile:active { transform: scale(.97); }
.tile.on { border-color: var(--color-gold-300); box-shadow: 0 0 0 1px var(--color-gold-300), 0 0 18px -6px var(--color-gold-300); }
.tile-thumb { width: 100%; aspect-ratio: 1; }
.tile.locked .tile-thumb { filter: grayscale(.85) brightness(.6); }
.tile-name { width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: center; font-size: 12px; color: var(--color-parchment-100); }
.tile.locked .tile-name { color: color-mix(in srgb, var(--color-parchment-50) 50%, transparent); }
.tile-price { display: inline-flex; align-items: center; gap: 3px; font-size: 11px; font-weight: 700; color: var(--color-gold-200); font-variant-numeric: tabular-nums; }
.tile-price img { width: 13px; height: 13px; }
.tile-lock, .tile-check {
  position: absolute; top: 8px; right: 8px; padding: 3px; border-radius: 9999px; font-size: 18px;
  background: color-mix(in srgb, var(--color-ink-975) 80%, transparent);
}
.tile-lock { color: var(--color-gold-300); }
.tile-check { color: var(--color-ink-900); background: var(--color-gold-300); }

.swatches { display: flex; flex-wrap: wrap; gap: 10px; }
.swatch {
  position: relative; display: grid; place-items: center; width: 46px; height: 46px; border-radius: 9999px;
  border: 2px solid transparent; transition: transform .15s;
}
.swatch:hover { transform: scale(1.08); }
.swatch.on { border-color: var(--color-gold-300); }
.swatch-dot {
  width: 36px; height: 36px; border-radius: 9999px;
  box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--color-white) 22%, transparent), 0 2px 6px color-mix(in srgb, var(--color-black) 60%, transparent);
}
/* « sans » : pastille barrée */
.swatch.none .swatch-dot {
  background: linear-gradient(135deg, transparent 46%, color-mix(in srgb, var(--color-parchment-50) 55%, transparent) 46% 54%, transparent 54%);
  box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--color-parchment-50) 35%, transparent);
}
/* couleur rare : anneau au métal de son rang */
.swatch.rare:not(.on) { border-color: color-mix(in srgb, var(--tier-mid) 75%, transparent); border-style: dashed; }
.swatch.locked .swatch-dot { filter: saturate(.4) brightness(.55); }
.swatch-lock { position: absolute; font-size: 15px; color: var(--color-gold-200); filter: drop-shadow(0 1px 2px var(--color-black)); }

.savebar {
  display: flex; align-items: center; gap: 12px; padding: 10px 12px 10px 16px;
  border-top: 1px solid color-mix(in srgb, var(--color-gold-300) 25%, transparent);
  background: color-mix(in srgb, var(--color-ink-975) 92%, transparent);
}
@media (max-width: 1023px) { .savebar { position: sticky; bottom: 0; z-index: 5; border-radius: 0 0 12px 12px; } }
/* téléphone : les boutons s'arrêtent avant le médaillon de navigation (en bas à droite) */
@media (max-width: 639px) { .savebar { flex-wrap: wrap; padding-right: 84px; padding-bottom: max(10px, env(safe-area-inset-bottom)); } }
.savebar-text { display: flex; min-width: 0; flex: 1; align-items: center; gap: 7px; font-size: 13px; line-height: 1.3; color: var(--color-parchment-100); }
.savebar-text.warn { color: var(--color-gold-200); }
.savebar-text.ok { color: var(--color-gold-200); }
.savebar-text :deep(.v-icon) { flex-shrink: 0; }
.bar-enter-active, .bar-leave-active { transition: transform .22s ease, opacity .22s ease; }
.bar-enter-from, .bar-leave-to { transform: translateY(100%); opacity: 0; }

@media (prefers-reduced-motion: reduce) {
  .stage-light, .stage-wait span { animation: none; }
  .bar-enter-active, .bar-leave-active { transition: none; }
}
</style>
