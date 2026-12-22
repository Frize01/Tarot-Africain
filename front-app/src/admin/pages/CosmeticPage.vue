<script setup lang="ts">
/** Un cosmétique : succès qui le donnent (gratuit s'il n'y en a aucun), joueurs qui l'ont. */
import { ref, watch } from 'vue'
import adminApi from '../adminApi'
import HoldersList from '../components/HoldersList.vue'
import type { AdminCosmetic, AdminUser } from '../types'
import { COSMETIC_CATEGORIES } from '../labels'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'
import { AchievementEmblem, tierClass } from '@/rewards'

const props = defineProps<{ id: number }>()

const item = ref<AdminCosmetic | null>(null)
const holders = ref<AdminUser[]>([])
const failed = ref(false)

async function load() {
  item.value = null
  const [c, h] = await Promise.all([adminApi.getCosmetic(props.id), adminApi.getCosmeticHolders(props.id)])
  failed.value = !c.success
  if (c.success) item.value = c.data
  if (h.success) holders.value = h.data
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
      </p>
      <p v-if="item.source === 'free'" class="mt-3 text-sm text-mist-300">Gratuit : aucun succès ne le donne, tous les joueurs l’ont.</p>
      <template v-else>
        <p class="mt-3 text-sm text-mist-300">Donné par :</p>
        <ul class="mt-1 flex flex-col gap-1">
          <li v-for="a in item.achievements" :key="a.id" class="text-sm">
            <RouterLink :to="{ name: 'admin-achievement', params: { id: a.id } }" class="inline-flex items-center gap-1.5 font-bold text-ember-200 hover:underline"><AchievementEmblem :icon="a.icon" class="emblem-inline h-4 w-4" :class="tierClass(a.tier)" /> {{ a.label }}</RouterLink>
            <span v-if="a.custom" class="ml-1 text-[11px] text-mist-400">(spécial, attribué à la main)</span>
          </li>
        </ul>
      </template>
      <p class="mt-4" :class="ui.muted">
        Défini dans le code (<code class="text-mist-300">{{ item.code }}</code>), voir README.
        Les succès qui le donnent se règlent sur la page d’un succès (« Ce succès donne »).
      </p>
    </section>

    <aside v-if="item.source !== 'free'" :class="ui.card" class="self-start" aria-label="Joueurs qui l’ont">
      <h2 :class="ui.label">Joueurs qui l’ont <span class="tabular-nums">({{ holders.length }})</span></h2>
      <HoldersList :holders="holders" readonly />
    </aside>
  </div>
</template>
