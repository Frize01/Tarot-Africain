<script setup lang="ts">
/**
 * Un succès : son texte (modifiable s'il s'agit d'un succès spécial), ce qu'il donne (titres,
 * cosmétiques) et ses détenteurs (attribuer, retirer : ce qu'il donne suit).
 */
import { ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { AchievementShield, type Achievement } from '@/rewards'
import adminApi from '../adminApi'
import AchievementForm from '../components/AchievementForm.vue'
import AchievementRewards from '../components/AchievementRewards.vue'
import HoldersList from '../components/HoldersList.vue'
import PlayerSearch from '../components/PlayerSearch.vue'
import { type AchievementText, type AdminAchievement, type AdminUser, fullName } from '../types'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ id: number }>()
const toast = useToast()
const router = useRouter()

const achievement = ref<AdminAchievement | null>(null)
const holders = ref<AdminUser[]>([])
const failed = ref(false)
const editing = ref(false)

async function load() {
  achievement.value = null
  editing.value = false
  const [a, h] = await Promise.all([adminApi.getAchievement(props.id), adminApi.getAchievementHolders(props.id)])
  failed.value = !a.success
  if (a.success) achievement.value = a.data
  if (h.success) holders.value = h.data
}
watch(() => props.id, load, { immediate: true })

const asShield = (a: AdminAchievement): Achievement => ({
  code: a.code, label: a.label, description: a.description, icon: a.icon, tier: a.tier, hidden: a.hidden, earnedAt: 'aperçu',
})

/** ce que le succès donne, en une ligne (confirmation de retrait) */
const givesText = (a: AdminAchievement) => [...a.titles.map((t) => `le titre « ${t.label} »`), ...a.cosmetics.map((c) => c.label)].join(', ')

/* texte d'un succès spécial */
const form = ref<AchievementText>({ label: '', description: '', icon: 'medal', tier: 'gold', hidden: false })
const saving = ref(false)
function startEdit(a: AdminAchievement) {
  form.value = { label: a.label, description: a.description, icon: a.icon ?? '', tier: a.tier ?? 'gold', hidden: a.hidden }
  editing.value = true
}
async function save(a: AdminAchievement) {
  saving.value = true
  const res = await adminApi.updateAchievement(a.id, { ...form.value, label: form.value.label.trim() })
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Modification impossible')
  achievement.value = res.data
  editing.value = false
  toast.success('Succès modifié')
}
async function remove(a: AdminAchievement) {
  const gives = givesText(a)
  if (!confirm(`Supprimer « ${a.label} » ?${a.holders ? ` Les ${a.holders} joueur(s) qui l’ont le perdront${gives ? `, avec ${gives}` : ''}.` : ''}`)) return
  const res = await adminApi.deleteAchievement(a.id)
  if (!res.success) return toast.error(res.message || 'Suppression impossible')
  toast.success('Succès supprimé')
  router.push({ name: 'admin-achievements' })
}

/* détenteurs */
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
  const gives = givesText(a)
  if (!confirm(`Retirer « ${a.label} » à ${fullName(u)} ?${gives ? ` Il perdra aussi ${gives} (sauf si un autre de ses succès les donne).` : ''}`)) return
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
    <div class="flex min-w-0 flex-col gap-6">
      <section :class="ui.card" aria-label="Le succès">
        <div v-if="!editing" class="flex items-start gap-4">
          <AchievementShield :achievement="asShield(achievement)" class="!mx-0 !w-16 shrink-0" tabindex="-1" />
          <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-center gap-2">
              <span class="text-xl font-bold text-parchment-100">{{ achievement.label }}</span>
              <span v-if="achievement.custom" :class="ui.tag" class="bg-gold-500/20 text-ember-200">Spécial</span>
              <span v-if="achievement.hidden" :class="ui.tag" class="bg-mist-50/10 text-mist-300">Secret</span>
            </p>
            <p class="mt-1 text-sm text-mist-300">{{ achievement.description }}</p>
            <p v-if="!achievement.custom" class="mt-2" :class="ui.muted">
              {{ achievement.game?.name ?? 'Tous les jeux' }}<template v-if="achievement.goal"> · Objectif : {{ achievement.goal }}</template>
            </p>
            <template v-if="achievement.custom">
              <p class="mt-4" :class="ui.muted">Succès spécial : sans condition, il s’attribue à la main.</p>
              <div class="mt-3 flex flex-wrap gap-2">
                <button type="button" :class="ui.btnGhost" @click="startEdit(achievement)">Modifier</button>
                <button type="button" :class="ui.btnDanger" @click="remove(achievement)">Supprimer</button>
              </div>
            </template>
            <p v-else class="mt-4" :class="ui.muted">
              Défini dans le code (<code class="text-mist-300">{{ achievement.code }}</code>), voir README : son texte et sa condition se modifient dans le code.
              Retiré à un joueur, il peut revenir en fin de partie s’il remplit toujours la condition.
            </p>
          </div>
        </div>
        <AchievementForm v-else v-model="form" :busy="saving" @submit="save(achievement)" @cancel="editing = false" />
      </section>

      <AchievementRewards :achievement="achievement" @saved="achievement = $event" />
    </div>

    <aside :class="ui.card" class="flex flex-col gap-4 self-start" aria-label="Détenteurs">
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
