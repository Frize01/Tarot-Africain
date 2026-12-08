<script setup lang="ts">
/** Succès, regroupés par jeu : jeu, objectif, titre débloqué, nombre de détenteurs (lien vers la page du succès pour l'attribuer). */
import { computed, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import { AchievementShield, type Achievement } from '@/rewards'
import adminApi from '../adminApi'
import type { AdminAchievement } from '../types'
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

// aperçu du blason tel que le voit un joueur qui l'a obtenu (earnedAt renseigné = blason doré)
const asShield = (a: AdminAchievement): Achievement => ({
  code: a.code, label: a.label, description: a.description, icon: a.icon, hidden: a.hidden, earnedAt: 'aperçu',
})
</script>

<template>
  <p v-if="loading" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="flex flex-col gap-8">
    <p :class="ui.muted">Les succès (texte et conditions) se définissent dans le code : voir README.</p>

    <section v-for="g in groups" :key="g.name" :aria-label="g.name">
      <h2 :class="ui.label" class="mb-3">{{ g.name }} <span class="tabular-nums text-mist-400">({{ g.items.length }})</span></h2>
      <ul class="flex flex-col gap-2">
        <li v-for="a in g.items" :key="a.id" :class="ui.card" class="flex items-start gap-4 !p-3 sm:!p-4">
          <AchievementShield :achievement="asShield(a)" class="!mx-0 !w-12 shrink-0" tabindex="-1" />
          <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2">
              <RouterLink :to="{ name: 'admin-achievement', params: { id: a.id } }" class="font-bold text-parchment-100 hover:text-ember-200">{{ a.label }}</RouterLink>
              <span v-if="a.hidden" :class="ui.tag" class="bg-mist-50/10 text-mist-300">Secret</span>
            </p>
            <p class="mt-0.5 text-sm text-mist-300">{{ a.description }}</p>
            <p class="mt-1" :class="ui.muted">
              <template v-if="a.goal">Objectif : {{ a.goal }} · </template>
              {{ a.holders }} joueur{{ a.holders > 1 ? 's' : '' }}
              <template v-if="a.title"> · Titre :
                <RouterLink :to="{ name: 'admin-title', params: { id: a.title.id } }" class="italic text-ember-200 hover:underline">« {{ a.title.label }} »</RouterLink>
              </template>
            </p>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>
