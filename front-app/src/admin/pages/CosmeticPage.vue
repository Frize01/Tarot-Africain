<script setup lang="ts">
/**
 * Un cosmétique : comment il s'obtient, et les joueurs à qui il a été attribué à la main
 * (attribuer, retirer). Ceux qui l'ont par leur succès se voient sur la page du succès.
 */
import { ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import adminApi from '../adminApi'
import HoldersList from '../components/HoldersList.vue'
import PlayerSearch from '../components/PlayerSearch.vue'
import { type AdminCosmetic, type AdminUser, fullName } from '../types'
import { COSMETIC_CATEGORIES } from '../labels'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ id: number }>()
const toast = useToast()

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

const busyId = ref<number | null>(null)
async function grant(u: AdminUser) {
  if (!item.value || busyId.value) return
  busyId.value = u.id
  const res = await adminApi.grantCosmetic(item.value.id, u.id)
  busyId.value = null
  if (!res.success) return toast.error(res.message || 'Attribution impossible')
  holders.value = res.data
  toast.success(`« ${item.value.label} » attribué à ${u.firstname}`)
}
async function revoke(u: AdminUser) {
  if (!item.value || busyId.value) return
  if (!confirm(`Retirer « ${item.value.label} » à ${fullName(u)} ?`)) return
  busyId.value = u.id
  const res = await adminApi.revokeCosmetic(item.value.id, u.id)
  busyId.value = null
  if (!res.success) return toast.error(res.message || 'Retrait impossible')
  holders.value = res.data
}
const hasIt = (id: number) => holders.value.some((h) => h.id === id)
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
      <p class="mt-3 text-sm text-mist-300">
        <template v-if="item.source === 'free'">Gratuit : tous les joueurs l’ont.</template>
        <template v-else-if="item.source === 'manual'">S’obtient uniquement par attribution à la main.</template>
        <template v-else>
          Se débloque avec le succès
          <RouterLink :to="{ name: 'admin-achievement', params: { id: item.achievement!.id } }" class="font-bold text-ember-200 hover:underline">« {{ item.achievement?.label }} »</RouterLink>
          ({{ item.achievement?.description }}), ou par attribution à la main.
        </template>
      </p>
      <p class="mt-4" :class="ui.muted">Défini dans le code (<code class="text-mist-300">{{ item.code }}</code>), voir README.</p>
    </section>

    <aside v-if="item.source !== 'free'" :class="ui.card" class="flex flex-col gap-4" aria-label="Attribué à la main">
      <PlayerSearch label="Attribuer à">
        <template #action="{ user }">
          <span v-if="hasIt(user.id)" class="text-[11px] text-jade-300"><VIcon name="check" /> l’a déjà</span>
          <button v-else type="button" :class="ui.btnGold" :disabled="busyId === user.id" @click="grant(user)">Attribuer</button>
        </template>
      </PlayerSearch>

      <div>
        <h2 :class="ui.label">Attribué à la main <span class="tabular-nums">({{ holders.length }})</span></h2>
        <HoldersList :holders="holders" :busy-id="busyId" empty-text="Attribué à personne pour l’instant." @revoke="revoke" />
      </div>
    </aside>
  </div>
</template>
