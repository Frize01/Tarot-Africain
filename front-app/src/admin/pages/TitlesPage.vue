<script setup lang="ts">
/** Liste des titres (filtre) et création d'un titre attribué à la main. Un clic ouvre la page du titre. */
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import adminApi from '../adminApi'
import RewardTextForm from '../components/RewardTextForm.vue'
import type { AdminTitle, RewardText } from '../types'
import { sourceText } from '../labels'
import { ui } from '../ui'

const toast = useToast()
const router = useRouter()

const titles = ref<AdminTitle[]>([])
const loading = ref(true)
const filter = ref('')

onMounted(async () => {
  const res = await adminApi.getTitles()
  loading.value = false
  if (res.success) titles.value = res.data
  else toast.error(res.message || 'Impossible de charger les titres')
})

const shown = computed(() => {
  const q = filter.value.trim().toLowerCase()
  return q ? titles.value.filter((t) => `${t.label} ${t.achievement?.label ?? ''} ${t.description ?? ''}`.toLowerCase().includes(q)) : titles.value
})

/* création */
const draft = ref<RewardText>({ label: '', description: '', hidden: false })
const creating = ref(false)
async function create() {
  creating.value = true
  const res = await adminApi.createTitle({ ...draft.value, label: draft.value.label.trim(), description: draft.value.description?.trim() || null })
  creating.value = false
  if (!res.success) return toast.error(res.message || 'Création impossible')
  toast.success('Titre créé')
  router.push({ name: 'admin-title', params: { id: res.data.id } })
}
</script>

<template>
  <div class="grid gap-6 lg:grid-cols-[1fr_320px]">
    <section class="min-w-0" aria-label="Titres">
      <div class="mb-3 flex items-center gap-3">
        <input v-model="filter" type="search" placeholder="Filtrer les titres…" :class="ui.input" aria-label="Filtrer les titres" />
        <span class="shrink-0 tabular-nums" :class="ui.muted">{{ shown.length }} titre{{ shown.length > 1 ? 's' : '' }}</span>
      </div>

      <p v-if="loading" class="py-10 text-center" :class="ui.muted">Chargement…</p>
      <p v-else-if="!shown.length" class="py-10 text-center" :class="ui.muted">Aucun titre.</p>
      <ul v-else class="flex flex-col gap-2">
        <li v-for="t in shown" :key="t.id">
          <RouterLink
            :to="{ name: 'admin-title', params: { id: t.id } }"
            class="flex items-center gap-3 rounded-xl border border-white/10 bg-[#142131] p-3 transition hover:border-[#d9a441]/60 sm:p-4"
          >
            <span class="min-w-0 flex-1">
              <span class="flex flex-wrap items-center gap-2">
                <span class="font-bold text-[#f6e3bd]">{{ t.label }}</span>
                <span v-if="t.hidden" :class="ui.tag" class="bg-white/10 text-[#c9d6e3]">Secret</span>
                <span v-if="t.edited" :class="ui.tag" class="bg-[#d9a441]/20 text-[#f6c27f]">Modifié</span>
              </span>
              <span class="mt-0.5 block truncate" :class="ui.muted">{{ sourceText(t) }}</span>
            </span>
            <span class="shrink-0 tabular-nums" :class="ui.muted">{{ t.holders }} joueur{{ t.holders > 1 ? 's' : '' }} ›</span>
          </RouterLink>
        </li>
      </ul>
    </section>

    <aside :class="ui.card" class="lg:sticky lg:top-28 lg:self-start">
      <h2 :class="ui.h2" class="mb-1">Nouveau titre</h2>
      <p class="mb-3" :class="ui.muted">Attribué à la main. Un titre avec une condition se déclare dans le code (voir README).</p>
      <RewardTextForm v-model="draft" submit-label="Créer" :busy="creating" :cancellable="false" description-hint="Comment l’obtenir (optionnel)" @submit="create" />
    </aside>
  </div>
</template>
