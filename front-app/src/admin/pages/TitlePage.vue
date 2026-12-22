<script setup lang="ts">
/** Un titre : nom et effet (modifiables), succès qui le donnent, joueurs qui l'ont. */
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { AchievementEmblem, TitleBadge, tierClass } from '@/rewards'
import adminApi from '../adminApi'
import HoldersList from '../components/HoldersList.vue'
import TitleForm from '../components/TitleForm.vue'
import type { AdminTitle, AdminUser, TitleText } from '../types'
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
const editing = ref(false)

async function load() {
  title.value = null
  editing.value = false
  const [t, h] = await Promise.all([adminApi.getTitle(props.id), adminApi.getTitleHolders(props.id)])
  failed.value = !t.success
  if (t.success) title.value = t.data
  if (h.success) holders.value = h.data
}
watch(() => props.id, load, { immediate: true })

const form = ref<TitleText>({ label: '', effect: null })
const saving = ref(false)
function startEdit(t: AdminTitle) {
  form.value = { label: t.label, effect: t.effect }
  editing.value = true
}
async function save(t: AdminTitle) {
  saving.value = true
  const res = await adminApi.updateTitle(t.id, { ...form.value, label: form.value.label.trim() })
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Modification impossible')
  title.value = res.data
  editing.value = false
  toast.success('Titre modifié')
}
async function remove(t: AdminTitle) {
  if (!confirm(`Supprimer « ${t.label} » ?${t.holders ? ` Les ${t.holders} joueur(s) qui l’ont le perdront.` : ''}`)) return
  const res = await adminApi.deleteTitle(t.id)
  if (!res.success) return toast.error(res.message || 'Suppression impossible')
  toast.success('Titre supprimé')
  router.push({ name: 'admin-titles' })
}
</script>

<template>
  <RouterLink :to="{ name: 'admin-titles' }" class="mb-4 inline-block text-xs font-bold uppercase tracking-wider text-mist-400 hover:text-mist-50"><VIcon name="chevron-left" /> Tous les titres</RouterLink>

  <p v-if="failed" class="py-10 text-center" :class="ui.muted">Titre introuvable.</p>
  <p v-else-if="!title" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="grid gap-6 lg:grid-cols-[1fr_340px]">
    <div class="flex min-w-0 flex-col gap-6">
      <section :class="ui.card" aria-label="Le titre">
        <template v-if="!editing">
          <p class="flex flex-wrap items-center gap-2">
            <span class="text-xl font-bold text-parchment-100">{{ title.label }}</span>
            <span v-if="title.effect" :class="ui.tag" class="bg-gold-500/20 text-ember-200">Effet : {{ labelOf(title.effect) }}</span>
          </p>
          <p class="mt-3 text-sm text-mist-300">
            Aperçu sous un pseudo : <span class="font-bold">Joueur</span> <TitleBadge :title="title" class="text-ember-200" />
          </p>
          <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" :class="ui.btnGhost" @click="startEdit(title)">Modifier</button>
            <button type="button" :class="ui.btnDanger" @click="remove(title)">Supprimer</button>
          </div>
        </template>
        <TitleForm v-else v-model="form" :busy="saving" @submit="save(title)" @cancel="editing = false" />
      </section>

      <section :class="ui.card" aria-label="Donné par">
        <h2 :class="ui.label">Donné par</h2>
        <p v-if="!title.achievements.length" class="text-sm text-ruby-300">
          Aucun succès : personne ne peut l’obtenir. Ajoute-le sur la page d’un succès (« Ce succès donne »).
        </p>
        <ul v-else class="flex flex-col gap-1">
          <li v-for="a in title.achievements" :key="a.id" class="text-sm">
            <RouterLink :to="{ name: 'admin-achievement', params: { id: a.id } }" class="inline-flex items-center gap-1.5 hover:text-ember-200">
              <AchievementEmblem :icon="a.icon" class="emblem-inline h-4 w-4" :class="tierClass(a.tier)" /> {{ a.label }}
            </RouterLink>
            <span v-if="a.custom" class="ml-1 text-[11px] text-mist-400">(spécial, attribué à la main)</span>
            <span v-if="a.hidden" class="ml-1 text-[11px] text-mist-400">(secret)</span>
          </li>
        </ul>
      </section>
    </div>

    <aside :class="ui.card" class="self-start" aria-label="Joueurs qui l’ont">
      <h2 :class="ui.label">Joueurs qui l’ont <span class="tabular-nums">({{ holders.length }})</span></h2>
      <p class="mb-2" :class="ui.muted">Pour le donner ou le retirer : attribuer ou retirer un succès qui le donne.</p>
      <HoldersList :holders="holders" readonly />
    </aside>
  </div>
</template>
