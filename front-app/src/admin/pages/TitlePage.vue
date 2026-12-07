<script setup lang="ts">
/** Un titre : son texte (modifiable / supprimable s'il a été créé ici) et ses détenteurs (attribuer, retirer). */
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { TitleBadge } from '@/rewards'
import adminApi from '../adminApi'
import HoldersList from '../components/HoldersList.vue'
import PlayerSearch from '../components/PlayerSearch.vue'
import TitleForm from '../components/TitleForm.vue'
import { type AdminTitle, type AdminUser, type TitleText, fullName } from '../types'
import { sourceText } from '../labels'
import { ui } from '../ui'
import { useTitleEffects } from '../useTitleEffects'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ id: number }>()
const { labelOf } = useTitleEffects()
const toast = useToast()
const router = useRouter()

const title = ref<AdminTitle | null>(null)
const holders = ref<AdminUser[]>([])
const failed = ref(false)

async function load() {
  title.value = null
  const [t, h] = await Promise.all([adminApi.getTitle(props.id), adminApi.getHolders(props.id)])
  failed.value = !t.success
  if (t.success) title.value = t.data
  if (h.success) holders.value = h.data
}
watch(() => props.id, load, { immediate: true })

/* texte */
const editing = ref(false)
const form = ref<TitleText>({ label: '', description: '', hidden: false, effect: null })
const saving = ref(false)
function startEdit(t: AdminTitle) {
  form.value = { label: t.label, description: t.description ?? '', hidden: t.hidden, effect: t.effect }
  editing.value = true
}
async function save(t: AdminTitle) {
  saving.value = true
  const res = await adminApi.updateTitle(t.id, { ...form.value, label: form.value.label.trim(), description: form.value.description?.trim() || null })
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Modification impossible')
  title.value = res.data
  editing.value = false
  toast.success('Titre modifié')
}
async function remove(t: AdminTitle) {
  if (!confirm(`Supprimer « ${t.label} » ? Les ${t.holders} joueur(s) qui l’ont le perdront.`)) return
  const res = await adminApi.deleteTitle(t.id)
  if (!res.success) return toast.error(res.message || 'Suppression impossible')
  toast.success('Titre supprimé')
  router.push({ name: 'admin-titles' })
}

/* détenteurs */
const busyId = ref<number | null>(null)
function setHolders(list: AdminUser[]) {
  holders.value = list
  if (title.value) title.value = { ...title.value, holders: list.length }
}
async function grant(u: AdminUser) {
  if (!title.value || busyId.value) return
  busyId.value = u.id
  const res = await adminApi.grantTitle(title.value.id, u.id)
  busyId.value = null
  if (!res.success) return toast.error(res.message || 'Attribution impossible')
  setHolders(res.data)
  toast.success(`« ${title.value.label} » attribué à ${u.firstname}`)
}
async function revoke(u: AdminUser) {
  if (!title.value || busyId.value) return
  if (!confirm(`Retirer « ${title.value.label} » à ${fullName(u)} ?`)) return
  busyId.value = u.id
  const res = await adminApi.revokeTitle(title.value.id, u.id)
  busyId.value = null
  if (!res.success) return toast.error(res.message || 'Retrait impossible')
  setHolders(res.data)
}
const hasTitle = (id: number) => holders.value.some((h) => h.id === id)
</script>

<template>
  <RouterLink :to="{ name: 'admin-titles' }" class="mb-4 inline-block text-xs font-bold uppercase tracking-wider text-[#9fb1c2] hover:text-white"><VIcon name="chevron-left" /> Tous les titres</RouterLink>

  <p v-if="failed" class="py-10 text-center" :class="ui.muted">Titre introuvable.</p>
  <p v-else-if="!title" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="grid gap-6 lg:grid-cols-[1fr_340px]">
    <section :class="ui.card" class="self-start" aria-label="Texte du titre">
      <template v-if="!editing">
        <p class="flex flex-wrap items-center gap-2">
          <span class="text-xl font-bold text-parchment-100">{{ title.label }}</span>
          <span v-if="title.hidden" :class="ui.tag" class="bg-white/10 text-[#c9d6e3]">Secret</span>
          <span v-if="title.effect" :class="ui.tag" class="bg-gold-500/20 text-ember-200">Effet : {{ labelOf(title.effect) }}</span>
        </p>
        <p class="mt-1" :class="ui.muted">{{ sourceText(title) }}</p>
        <p class="mt-3 text-sm text-[#c9d6e3]">
          Aperçu sous un pseudo : <span class="font-bold">Joueur</span> <TitleBadge :title="title" class="text-ember-200" />
        </p>
        <div v-if="title.source === 'custom'" class="mt-4 flex flex-wrap gap-2">
          <button type="button" :class="ui.btnGhost" @click="startEdit(title)">Modifier</button>
          <button type="button" :class="ui.btnDanger" @click="remove(title)">Supprimer</button>
        </div>
        <p v-else class="mt-4" :class="ui.muted">
          Défini dans le code (<code class="text-[#c9d6e3]">{{ title.code }}</code>) : son nom se modifie dans le code, voir README.
        </p>
      </template>
      <TitleForm v-else v-model="form" :busy="saving" @submit="save(title)" @cancel="editing = false" />
    </section>

    <aside :class="ui.card" class="flex flex-col gap-4" aria-label="Détenteurs">
      <PlayerSearch label="Attribuer à">
        <template #action="{ user }">
          <span v-if="hasTitle(user.id)" class="text-[11px] text-[#8fe0a0]"><VIcon name="check" /> l’a déjà</span>
          <button v-else type="button" :class="ui.btnGold" :disabled="busyId === user.id" @click="grant(user)">Attribuer</button>
        </template>
      </PlayerSearch>

      <div>
        <h2 :class="ui.label">Détenteurs <span class="tabular-nums">({{ holders.length }})</span></h2>
        <HoldersList :holders="holders" :busy-id="busyId" @revoke="revoke" />
      </div>
    </aside>
  </div>
</template>
