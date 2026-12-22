<script setup lang="ts">
/**
 * Succès, regroupés par jeu puis les succès spéciaux : ce que chacun donne, nombre de détenteurs
 * (lien vers la page du succès). Création d'un succès spécial (sans condition, attribué à la main).
 */
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { AchievementShield, type Achievement } from '@/rewards'
import adminApi from '../adminApi'
import AchievementForm from '../components/AchievementForm.vue'
import type { AchievementText, AdminAchievement } from '../types'
import { ui } from '../ui'

const toast = useToast()
const router = useRouter()
const achievements = ref<AdminAchievement[]>([])
const loading = ref(true)

onMounted(async () => {
  const res = await adminApi.getAchievements()
  loading.value = false
  if (res.success) achievements.value = res.data
  else toast.error(res.message || 'Impossible de charger les succès')
})

// « Tous les jeux » d'abord, puis un groupe par jeu (dans l'ordre du catalogue), puis les succès spéciaux
const groups = computed(() => {
  const map = new Map<string, { name: string; items: AdminAchievement[] }>()
  for (const a of achievements.value) {
    const key = a.custom ? '~special' : (a.game?.slug ?? '')
    if (!map.has(key)) map.set(key, { name: a.custom ? 'Succès spéciaux' : (a.game?.name ?? 'Tous les jeux'), items: [] })
    map.get(key)!.items.push(a)
  }
  return [...map.values()]
})

// aperçu du blason tel que le voit un joueur qui l'a obtenu (earnedAt renseigné = blason doré)
const asShield = (a: AdminAchievement): Achievement => ({
  code: a.code, label: a.label, description: a.description, icon: a.icon, tier: a.tier, hidden: a.hidden, earnedAt: 'aperçu',
})

/* création d'un succès spécial */
const draft = ref<AchievementText>({ label: '', description: '', icon: 'medal', tier: 'gold', hidden: false })
const creating = ref(false)
async function create() {
  creating.value = true
  const res = await adminApi.createAchievement({ ...draft.value, label: draft.value.label.trim() })
  creating.value = false
  if (!res.success) return toast.error(res.message || 'Création impossible')
  toast.success('Succès créé : choisis maintenant ce qu’il donne')
  router.push({ name: 'admin-achievement', params: { id: res.data.id } })
}
</script>

<template>
  <p v-if="loading" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="grid gap-6 lg:grid-cols-[1fr_320px]">
    <div class="flex min-w-0 flex-col gap-8">
      <p :class="ui.muted">
        Seuls les succès s’obtiennent : un joueur a les titres et cosmétiques que donnent ses succès.
        Les succès à condition se définissent dans le code (voir README) ; ce qu’ils donnent se règle ici.
      </p>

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
              </p>
              <p v-if="a.titles.length || a.cosmetics.length" class="mt-1 text-xs text-mist-300">
                Donne :
                <template v-for="(t, i) in a.titles" :key="`t${t.id}`">
                  <RouterLink :to="{ name: 'admin-title', params: { id: t.id } }" class="italic text-ember-200 hover:underline">« {{ t.label }} »</RouterLink><template v-if="i < a.titles.length - 1 || a.cosmetics.length">, </template>
                </template>
                <template v-for="(c, i) in a.cosmetics" :key="`c${c.id}`">
                  <RouterLink :to="{ name: 'admin-cosmetic', params: { id: c.id } }" class="hover:underline">{{ c.label }}</RouterLink><template v-if="i < a.cosmetics.length - 1">, </template>
                </template>
              </p>
            </div>
          </li>
        </ul>
      </section>
    </div>

    <aside :class="ui.card" class="lg:sticky lg:top-28 lg:self-start">
      <h2 :class="ui.h2" class="mb-1">Nouveau succès spécial</h2>
      <p class="mb-3" :class="ui.muted">Sans condition : il s’attribue à la main (bêta-testeurs, événement…). Tu choisiras ensuite ce qu’il donne.</p>
      <AchievementForm v-model="draft" submit-label="Créer" :busy="creating" :cancellable="false" @submit="create" />
    </aside>
  </div>
</template>
