<script setup lang="ts">
/**
 * Succès, regroupés par jeu : modifier leur texte (nom, description, icône, secret) ou revenir à celui du code.
 * Les conditions (objectif, jeu, titre débloqué) restent dans le code.
 */
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import { AchievementShield, type Achievement } from '@/rewards'
import adminApi from '../adminApi'
import RewardTextForm from '../components/RewardTextForm.vue'
import type { AdminAchievement, RewardText } from '../types'
import { ui } from '../ui'

const toast = useToast()
const achievements = ref<AdminAchievement[]>([])
const loading = ref(true)

onMounted(async () => {
  const res = await adminApi.getAchievements()
  loading.value = false
  if (res.success) achievements.value = res.data
  else toast.error(res.message || 'Impossible de charger les succès')
})

// « Tous les jeux » d'abord, puis un groupe par jeu (dans l'ordre du catalogue)
const groups = computed(() => {
  const map = new Map<string, { name: string; items: AdminAchievement[] }>()
  for (const a of achievements.value) {
    const key = a.game?.slug ?? ''
    if (!map.has(key)) map.set(key, { name: a.game?.name ?? 'Tous les jeux', items: [] })
    map.get(key)!.items.push(a)
  }
  return [...map.values()]
})
const replace = (a: AdminAchievement) => { achievements.value = achievements.value.map((x) => (x.id === a.id ? a : x)) }

/* modification */
const editing = ref<number | null>(null)
const form = ref<RewardText>({ label: '', description: '', hidden: false, icon: '' })
const saving = ref(false)
function startEdit(a: AdminAchievement) {
  form.value = { label: a.label, description: a.description ?? '', hidden: a.hidden, icon: a.icon ?? '' }
  editing.value = a.id
}
async function save(a: AdminAchievement) {
  saving.value = true
  const res = await adminApi.updateAchievement(a.id, { ...form.value, label: form.value.label.trim(), description: form.value.description?.trim() || null })
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Modification impossible')
  replace(res.data)
  editing.value = null
  toast.success('Succès modifié')
}
async function reset(a: AdminAchievement) {
  if (!confirm(`Remettre « ${a.label} » au texte défini dans le code ?`)) return
  const res = await adminApi.resetAchievement(a.id)
  if (!res.success) return toast.error(res.message || 'Impossible')
  replace(res.data)
  toast.success('Texte d’origine remis')
}

// aperçu du blason tel que le voit un joueur qui l'a obtenu (earnedAt renseigné = blason doré)
const asShield = (a: AdminAchievement): Achievement => ({
  code: a.code, label: a.label, description: a.description ?? '', icon: a.icon, hidden: a.hidden, earnedAt: 'aperçu',
})
</script>

<template>
  <p v-if="loading" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="flex flex-col gap-8">
    <p :class="ui.muted">Le texte modifié ici n’est plus repris du code (« Texte d’origine » pour y revenir). Les conditions se changent dans le code.</p>

    <section v-for="g in groups" :key="g.name" :aria-label="g.name">
      <h2 :class="ui.label" class="mb-3">{{ g.name }} <span class="tabular-nums text-[#9fb1c2]">({{ g.items.length }})</span></h2>
      <ul class="flex flex-col gap-2">
        <li v-for="a in g.items" :key="a.id" :class="ui.card" class="!p-3 sm:!p-4">
          <div v-if="editing !== a.id" class="flex flex-wrap items-start gap-x-4 gap-y-2">
            <AchievementShield :achievement="asShield(a)" class="!mx-0 !w-12 shrink-0" tabindex="-1" />
            <div class="min-w-0 flex-1">
              <p class="flex flex-wrap items-center gap-2">
                <span class="font-bold text-[#f6e3bd]">{{ a.label }}</span>
                <span v-if="a.hidden" :class="ui.tag" class="bg-white/10 text-[#c9d6e3]">Secret</span>
                <span v-if="a.edited" :class="ui.tag" class="bg-[#d9a441]/20 text-[#f6c27f]">Modifié</span>
              </p>
              <p class="mt-0.5 text-sm text-[#c9d6e3]">{{ a.description }}</p>
              <p class="mt-1" :class="ui.muted">
                <template v-if="a.goal">Objectif : {{ a.goal }} · </template>
                {{ a.holders }} joueur{{ a.holders > 1 ? 's' : '' }}
                <template v-if="a.title"> · Titre :
                  <RouterLink :to="{ name: 'admin-title', params: { id: a.title.id } }" class="italic text-[#f6c27f] hover:underline">« {{ a.title.label }} »</RouterLink>
                </template>
              </p>
            </div>
            <div class="flex flex-wrap gap-1.5">
              <button type="button" :class="ui.btnGhost" @click="startEdit(a)">Modifier</button>
              <button v-if="a.edited" type="button" :class="ui.btnGhost" @click="reset(a)">Texte d’origine</button>
            </div>
          </div>
          <RewardTextForm v-else v-model="form" with-icon :busy="saving" @submit="save(a)" @cancel="editing = null" />
        </li>
      </ul>
    </section>
  </div>
</template>
