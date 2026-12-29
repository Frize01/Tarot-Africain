<script setup lang="ts">
/** Un cosmétique : succès qui le donnent, prix en boutique (gratuit sans l'un ni l'autre), joueurs qui l'ont. */
import { ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import adminApi from '../adminApi'
import HoldersList from '../components/HoldersList.vue'
import type { AdminCosmetic, AdminUser } from '../types'
import { COSMETIC_CATEGORIES } from '../labels'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'
import { AchievementEmblem, TIERS, tierClass } from '@/rewards'

const props = defineProps<{ id: number }>()

const item = ref<AdminCosmetic | null>(null)
const holders = ref<AdminUser[]>([])
const failed = ref(false)
const toast = useToast()

/** prix saisi (vide : pas en vente) */
const price = ref('')
const saving = ref(false)

async function load() {
  item.value = null
  const [c, h] = await Promise.all([adminApi.getCosmetic(props.id), adminApi.getCosmeticHolders(props.id)])
  failed.value = !c.success
  if (c.success) { item.value = c.data; price.value = c.data.price != null ? String(c.data.price) : '' }
  if (h.success) holders.value = h.data
}

async function savePrice() {
  const value = price.value.trim() === '' ? null : Math.round(Number(price.value))
  if (value !== null && (!Number.isFinite(value) || value < 1)) return toast.error('Prix invalide : un nombre de pièces (1 ou plus), ou vide.')
  saving.value = true
  const res = await adminApi.setCosmeticPrice(props.id, value)
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Impossible d’enregistrer le prix')
  item.value = res.data
  toast.success(value === null ? 'Retiré de la boutique' : `En vente pour ${value} pièces`)
}
watch(() => props.id, load, { immediate: true })
</script>

<template>
  <RouterLink :to="{ name: 'admin-cosmetics' }" class="mb-4 inline-block text-xs font-bold uppercase tracking-wider text-mist-400 hover:text-mist-50"><VIcon name="chevron-left" /> Tous les cosmétiques</RouterLink>

  <p v-if="failed" class="py-10 text-center" :class="ui.muted">Cosmétique introuvable.</p>
  <p v-else-if="!item" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="grid gap-6 lg:grid-cols-[1fr_340px]">
    <section :class="ui.card" class="self-start" aria-label="Le cosmétique">
      <p class="flex flex-wrap items-center gap-3">
        <span v-if="item.hex" class="size-8 rounded-full border border-mist-50/20" :style="{ background: item.hex }" />
        <span class="text-xl font-bold text-parchment-100">{{ item.label }}</span>
        <span :class="ui.tag" class="bg-mist-50/10 text-mist-300">{{ COSMETIC_CATEGORIES[item.category] ?? item.category }}</span>
        <span :class="[ui.tag, tierClass(item.rarity)]" class="emblem-inline bg-mist-50/10">{{ TIERS.find((t) => t.key === item!.rarity)?.label ?? item.rarity }}</span>
      </p>
      <p v-if="item.source === 'free'" class="mt-3 text-sm text-mist-300">Gratuit : aucun succès ne le donne et il n’est pas en vente, tous les joueurs l’ont.</p>
      <template v-else-if="item.achievements.length">
        <p class="mt-3 text-sm text-mist-300">Donné par :</p>
        <ul class="mt-1 flex flex-col gap-1">
          <li v-for="a in item.achievements" :key="a.id" class="text-sm">
            <RouterLink :to="{ name: 'admin-achievement', params: { id: a.id } }" class="inline-flex items-center gap-1.5 font-bold text-ember-200 hover:underline"><AchievementEmblem :icon="a.icon" class="emblem-inline h-4 w-4" :class="tierClass(a.tier)" /> {{ a.label }}</RouterLink>
            <span v-if="a.custom" class="ml-1 text-[11px] text-mist-400">(spécial, attribué à la main)</span>
          </li>
        </ul>
      </template>

      <!-- boutique -->
      <form class="mt-5 border-t border-mist-50/10 pt-4" @submit.prevent="savePrice">
        <label :class="ui.label" for="cosmetic-price">Prix en boutique</label>
        <div class="mt-2 flex flex-wrap items-center gap-2">
          <input id="cosmetic-price" v-model="price" type="number" min="1" step="1" inputmode="numeric" placeholder="Pas en vente" :class="ui.input" class="!w-40" />
          <span class="text-sm text-mist-300">pièces</span>
          <button type="submit" :class="ui.btnGold" :disabled="saving">Enregistrer</button>
        </div>
        <p class="mt-2" :class="ui.muted">
          Vide : pas en vente. {{ item.purchases }} achat{{ item.purchases > 1 ? 's' : '' }} jusqu’ici.
          <template v-if="!item.achievements.length && item.price == null">Attention : mettre un prix à un élément gratuit le retire à ceux qui ne l’achètent pas.</template>
        </p>
      </form>

      <p class="mt-4" :class="ui.muted">
        Défini dans le code (<code class="text-mist-300">{{ item.code }}</code>, rareté comprise), voir README.
        Les succès qui le donnent se règlent sur la page d’un succès (« Ce succès donne »).
      </p>
    </section>

    <aside v-if="item.achievements.length" :class="ui.card" class="self-start" aria-label="Joueurs qui l’ont">
      <h2 :class="ui.label">Joueurs qui l’ont <span class="tabular-nums">({{ holders.length }})</span></h2>
      <HoldersList :holders="holders" readonly />
    </aside>
  </div>
</template>
