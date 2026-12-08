<script setup lang="ts">
/**
 * « Ce succès donne » : titres et cosmétiques du succès, en brouillon jusqu'à « Enregistrer ».
 * L'effet est immédiat pour ceux qui ont déjà le succès : une confirmation dit combien de joueurs
 * gagnent / perdent quoi, et prévient quand un cosmétique gratuit devient à débloquer (ou l'inverse).
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import adminApi from '../adminApi'
import type { AdminAchievement, AdminCosmetic, AdminTitle } from '../types'
import { COSMETIC_CATEGORIES } from '../labels'
import { ui } from '../ui'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ achievement: AdminAchievement }>()
const emit = defineEmits<{ saved: [achievement: AdminAchievement] }>()
const toast = useToast()

const titles = ref<AdminTitle[]>([])
const cosmetics = ref<AdminCosmetic[]>([])
onMounted(async () => {
  const [t, c] = await Promise.all([adminApi.getTitles(), adminApi.getCosmetics()])
  if (t.success) titles.value = t.data
  if (c.success) cosmetics.value = c.data
})

/* brouillon */
const titleIds = ref<number[]>([])
const cosmeticIds = ref<number[]>([])
function reset() {
  titleIds.value = props.achievement.titles.map((t) => t.id)
  cosmeticIds.value = props.achievement.cosmetics.map((c) => c.id)
}
watch(() => props.achievement, reset, { immediate: true })

const sameSet = (a: number[], b: number[]) => a.length === b.length && a.every((x) => b.includes(x))
const dirty = computed(() => !sameSet(titleIds.value, props.achievement.titles.map((t) => t.id))
  || !sameSet(cosmeticIds.value, props.achievement.cosmetics.map((c) => c.id)))

/* libellés (le succès les a déjà, les listes complètes arrivent ensuite) */
const titleLabel = (id: number) => titles.value.find((t) => t.id === id)?.label ?? props.achievement.titles.find((t) => t.id === id)?.label ?? '…'
const cosmeticOf = (id: number) => cosmetics.value.find((c) => c.id === id)
  ?? props.achievement.cosmetics.find((c) => c.id === id)
const cosmeticLabel = (id: number) => cosmeticOf(id)?.label ?? '…'

/* ajout */
const addTitle = ref<number | ''>('')
const addCosmetic = ref<number | ''>('')
watch(addTitle, (id) => { if (id !== '') { titleIds.value.push(id); addTitle.value = '' } })
watch(addCosmetic, (id) => { if (id !== '') { cosmeticIds.value.push(id); addCosmetic.value = '' } })
const titleChoices = computed(() => titles.value.filter((t) => !titleIds.value.includes(t.id)))
const cosmeticGroups = computed(() => {
  const map = new Map<string, AdminCosmetic[]>()
  for (const c of cosmetics.value) if (!cosmeticIds.value.includes(c.id)) map.set(c.category, [...(map.get(c.category) ?? []), c])
  return [...map.entries()].map(([key, list]) => ({ key, name: COSMETIC_CATEGORIES[key] ?? key, list }))
})

/* enregistrement */
const saving = ref(false)
function confirmText(): string {
  const a = props.achievement
  const oldT = a.titles.map((t) => t.id)
  const oldC = a.cosmetics.map((c) => c.id)
  const gained = [
    ...titleIds.value.filter((id) => !oldT.includes(id)).map((id) => `titre « ${titleLabel(id)} »`),
    ...cosmeticIds.value.filter((id) => !oldC.includes(id)).map(cosmeticLabel),
  ]
  const lost = [
    ...oldT.filter((id) => !titleIds.value.includes(id)).map((id) => `titre « ${titleLabel(id)} »`),
    ...oldC.filter((id) => !cosmeticIds.value.includes(id)).map(cosmeticLabel),
  ]
  const lines: string[] = []
  if (a.holders) {
    lines.push(`${a.holders} joueur${a.holders > 1 ? 's ont' : ' a'} déjà ce succès :`)
    if (gained.length) lines.push(`  • ${a.holders > 1 ? 'ils reçoivent' : 'il reçoit'} : ${gained.join(', ')}`)
    if (lost.length) lines.push(`  • ${a.holders > 1 ? 'ils perdent' : 'il perd'} : ${lost.join(', ')}`)
  }
  // un cosmétique gratuit devient à débloquer ; un cosmétique dont c'était le seul succès redevient gratuit
  const nowLocked = cosmeticIds.value.filter((id) => !oldC.includes(id) && cosmetics.value.find((c) => c.id === id)?.source === 'free')
  const nowFree = oldC.filter((id) => !cosmeticIds.value.includes(id)
    && cosmetics.value.find((c) => c.id === id)?.achievements.every((g) => g.id === a.id))
  if (nowLocked.length) lines.push(`${nowLocked.map(cosmeticLabel).join(', ')} : gratuit jusqu’ici, il faudra désormais un succès pour le porter.`)
  if (nowFree.length) lines.push(`${nowFree.map(cosmeticLabel).join(', ')} : plus aucun succès ne le donne, il devient gratuit pour tous.`)
  return lines.join('\n')
}
async function save() {
  const text = confirmText()
  if (text && !confirm(`${text}\n\nEnregistrer ?`)) return
  saving.value = true
  const res = await adminApi.setAchievementRewards(props.achievement.id, titleIds.value, cosmeticIds.value)
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Enregistrement impossible')
  toast.success('Récompenses enregistrées')
  emit('saved', res.data)
  // les cosmétiques ont pu devenir gratuits / à débloquer
  const c = await adminApi.getCosmetics()
  if (c.success) cosmetics.value = c.data
}
</script>

<template>
  <section :class="ui.card" class="flex flex-col gap-3" aria-label="Ce succès donne">
    <h2 :class="ui.label" class="!mb-0">Ce succès donne</h2>

    <p v-if="!titleIds.length && !cosmeticIds.length" :class="ui.muted">Rien pour l’instant : seulement le blason.</p>
    <ul v-else class="flex flex-wrap gap-2">
      <li v-for="id in titleIds" :key="`t${id}`" class="chip">
        <RouterLink :to="{ name: 'admin-title', params: { id } }" class="italic hover:underline">« {{ titleLabel(id) }} »</RouterLink>
        <button type="button" class="chip-x" :aria-label="`Retirer le titre ${titleLabel(id)}`" @click="titleIds = titleIds.filter((x) => x !== id)"><VIcon name="close" /></button>
      </li>
      <li v-for="id in cosmeticIds" :key="`c${id}`" class="chip">
        <span v-if="cosmeticOf(id)?.hex" class="size-3 rounded-full" :style="{ background: cosmeticOf(id)!.hex! }" />
        <RouterLink :to="{ name: 'admin-cosmetic', params: { id } }" class="hover:underline">{{ cosmeticLabel(id) }}</RouterLink>
        <span class="text-[10px] text-mist-400">{{ COSMETIC_CATEGORIES[cosmeticOf(id)?.category ?? ''] ?? '' }}</span>
        <button type="button" class="chip-x" :aria-label="`Retirer ${cosmeticLabel(id)}`" @click="cosmeticIds = cosmeticIds.filter((x) => x !== id)"><VIcon name="close" /></button>
      </li>
    </ul>

    <div class="grid gap-2 sm:grid-cols-2">
      <select v-model="addTitle" :class="ui.input" aria-label="Ajouter un titre">
        <option value="">+ Ajouter un titre…</option>
        <option v-for="t in titleChoices" :key="t.id" :value="t.id">{{ t.label }}</option>
      </select>
      <select v-model="addCosmetic" :class="ui.input" aria-label="Ajouter un cosmétique">
        <option value="">+ Ajouter un cosmétique…</option>
        <optgroup v-for="g in cosmeticGroups" :key="g.key" :label="g.name">
          <option v-for="c in g.list" :key="c.id" :value="c.id">{{ c.label }}{{ c.source === 'free' ? ' (gratuit)' : '' }}</option>
        </optgroup>
      </select>
    </div>
    <p :class="ui.muted">
      Un nouveau titre se crée dans <RouterLink :to="{ name: 'admin-titles' }" class="text-ember-200 hover:underline">Titres</RouterLink>.
      Un cosmétique donné par un succès n’est plus gratuit.
    </p>

    <div v-if="dirty" class="flex gap-2">
      <button type="button" :class="ui.btnGold" :disabled="saving" @click="save">Enregistrer</button>
      <button type="button" :class="ui.btnGhost" :disabled="saving" @click="reset">Annuler</button>
    </div>
  </section>
</template>

<style scoped>
.chip {
  display: inline-flex; align-items: center; gap: .4rem; padding: .2rem .3rem .2rem .7rem; border-radius: 9999px;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
  font-size: .8125rem; color: var(--color-parchment-100);
}
.chip-x {
  display: grid; place-items: center; width: 1.5rem; height: 1.5rem; border-radius: 9999px; font-size: .7rem;
  color: var(--color-mist-300);
}
.chip-x:hover { background: color-mix(in srgb, var(--color-ruby-500) 25%, transparent); color: var(--color-ruby-300); }
</style>
