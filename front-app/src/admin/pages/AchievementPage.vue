<script setup lang="ts">
/** Un succès : texte (défini dans le code) et détenteurs (attribuer, retirer ; son titre suit). */
import { ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { AchievementShield, type Achievement } from '@/rewards'
import adminApi from '../adminApi'
import HoldersList from '../components/HoldersList.vue'
import PlayerSearch from '../components/PlayerSearch.vue'
import { type AdminAchievement, type AdminUser, fullName } from '../types'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ id: number }>()
const toast = useToast()

const achievement = ref<AdminAchievement | null>(null)
const holders = ref<AdminUser[]>([])
const failed = ref(false)

async function load() {
  achievement.value = null
  const [a, h] = await Promise.all([adminApi.getAchievement(props.id), adminApi.getAchievementHolders(props.id)])
  failed.value = !a.success
  if (a.success) achievement.value = a.data
  if (h.success) holders.value = h.data
}
watch(() => props.id, load, { immediate: true })

const asShield = (a: AdminAchievement): Achievement => ({
  code: a.code, label: a.label, description: a.description, icon: a.icon, hidden: a.hidden, earnedAt: 'aperçu',
})

const busyId = ref<number | null>(null)
function setHolders(list: AdminUser[]) {
  holders.value = list
  if (achievement.value) achievement.value = { ...achievement.value, holders: list.length }
}
async function grant(u: AdminUser) {
  if (!achievement.value || busyId.value) return
  busyId.value = u.id
  const res = await adminApi.grantAchievement(achievement.value.id, u.id)
  busyId.value = null
  if (!res.success) return toast.error(res.message || 'Attribution impossible')
  setHolders(res.data)
  toast.success(`« ${achievement.value.label} » attribué à ${u.firstname}`)
}
async function revoke(u: AdminUser) {
  const a = achievement.value
  if (!a || busyId.value) return
  if (!confirm(`Retirer « ${a.label} » à ${fullName(u)} ?${a.title ? ` Son titre « ${a.title.label} » lui sera aussi retiré.` : ''}`)) return
  busyId.value = u.id
  const res = await adminApi.revokeAchievement(a.id, u.id)
  busyId.value = null
  if (!res.success) return toast.error(res.message || 'Retrait impossible')
  setHolders(res.data)
}
const hasIt = (id: number) => holders.value.some((h) => h.id === id)
</script>

<template>
  <RouterLink :to="{ name: 'admin-achievements' }" class="mb-4 inline-block text-xs font-bold uppercase tracking-wider text-mist-400 hover:text-mist-50"><VIcon name="chevron-left" /> Tous les succès</RouterLink>

  <p v-if="failed" class="py-10 text-center" :class="ui.muted">Succès introuvable.</p>
  <p v-else-if="!achievement" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="grid gap-6 lg:grid-cols-[1fr_340px]">
    <section :class="ui.card" class="flex items-start gap-4 self-start" aria-label="Le succès">
      <AchievementShield :achievement="asShield(achievement)" class="!mx-0 !w-16 shrink-0" tabindex="-1" />
      <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-2">
          <span class="text-xl font-bold text-parchment-100">{{ achievement.label }}</span>
          <span v-if="achievement.hidden" :class="ui.tag" class="bg-mist-50/10 text-mist-300">Secret</span>
        </p>
        <p class="mt-1 text-sm text-mist-300">{{ achievement.description }}</p>
        <p class="mt-2" :class="ui.muted">
          {{ achievement.game?.name ?? 'Tous les jeux' }}<template v-if="achievement.goal"> · Objectif : {{ achievement.goal }}</template>
          <template v-if="achievement.title"> · Titre :
            <RouterLink :to="{ name: 'admin-title', params: { id: achievement.title.id } }" class="italic text-ember-200 hover:underline">« {{ achievement.title.label }} »</RouterLink>
          </template>
        </p>
        <p class="mt-4" :class="ui.muted">
          Défini dans le code (<code class="text-mist-300">{{ achievement.code }}</code>), voir README.
          Attribué à la main, son titre suit. Retiré, il peut revenir en fin de partie si le joueur remplit toujours la condition.
        </p>
      </div>
    </section>

    <aside :class="ui.card" class="flex flex-col gap-4" aria-label="Détenteurs">
      <PlayerSearch label="Attribuer à">
        <template #action="{ user }">
          <span v-if="hasIt(user.id)" class="text-[11px] text-jade-300"><VIcon name="check" /> l’a déjà</span>
          <button v-else type="button" :class="ui.btnGold" :disabled="busyId === user.id" @click="grant(user)">Attribuer</button>
        </template>
      </PlayerSearch>

      <div>
        <h2 :class="ui.label">Détenteurs <span class="tabular-nums">({{ holders.length }})</span></h2>
        <HoldersList :holders="holders" :busy-id="busyId" empty-text="Personne n’a encore ce succès." @revoke="revoke" />
      </div>
    </aside>
  </div>
</template>
