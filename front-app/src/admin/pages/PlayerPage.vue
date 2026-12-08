<script setup lang="ts">
/** Fiche d'un joueur : stats, titres, succès et cosmétiques (attribuer / retirer), dernières parties, rôle admin. */
import { computed, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { AchievementShield, AchievementDetail, type Achievement } from '@/rewards'
import { currentUser } from '@/composables/useAuth'
import adminApi from '../adminApi'
import { type AdminPlayer, type AdminPlayerCosmetic, type AdminTitle, fullName } from '../types'
import { COSMETIC_CATEGORIES } from '../labels'
import { dateFmt, ui } from '../ui'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ id: number }>()
const toast = useToast()

const data = ref<AdminPlayer | null>(null)
const failed = ref(false)
async function load() {
  const res = await adminApi.getPlayer(props.id)
  failed.value = !res.success
  if (res.success) data.value = res.data
}
watch(() => props.id, () => { data.value = null; load() }, { immediate: true })

const isMe = computed(() => String(currentUser()?.id) === String(props.id))

/* rôle admin */
const savingAdmin = ref(false)
async function toggleAdmin(p: AdminPlayer) {
  const next = !p.player.isAdmin
  if (!confirm(next ? `Donner l’accès admin à ${fullName(p.player)} ?` : `Retirer l’accès admin à ${fullName(p.player)} ?`)) return
  savingAdmin.value = true
  const res = await adminApi.setAdmin(p.player.id, next)
  savingAdmin.value = false
  if (!res.success) return toast.error(res.message || 'Impossible')
  p.player = res.data
  toast.success(next ? 'Accès admin donné' : 'Accès admin retiré')
}

/* titres */
const busyTitle = ref<number | null>(null)
async function toggleTitle(t: AdminTitle) {
  if (!data.value || busyTitle.value) return
  const name = fullName(data.value.player)
  if (t.earnedAt && !confirm(`Retirer « ${t.label} » à ${name} ?`)) return
  busyTitle.value = t.id
  const res = t.earnedAt ? await adminApi.revokeTitle(t.id, props.id) : await adminApi.grantTitle(t.id, props.id)
  busyTitle.value = null
  if (!res.success) return toast.error(res.message || 'Impossible')
  await load() // date d'obtention, titre affiché à jour
}

/* succès : aperçu des blasons (l'admin voit aussi les secrets) */
const selected = ref<Achievement | null>(null)
const shields = computed<Achievement[]>(() => (data.value?.achievements ?? []).map((a) => ({
  code: a.code, label: a.label, description: a.description ?? '', icon: a.icon, hidden: a.hidden, game: a.game, earnedAt: a.earnedAt,
})))
const earnedCount = computed(() => shields.value.filter((a) => a.earnedAt).length)
/** succès sélectionné, tel que renvoyé par l'administration (id pour l'attribuer / le retirer) */
const selectedAdmin = computed(() => data.value?.achievements.find((a) => a.code === selected.value?.code) ?? null)
const busyAchievement = ref(false)
async function toggleAchievement() {
  const a = selectedAdmin.value
  if (!data.value || !a || busyAchievement.value) return
  const name = fullName(data.value.player)
  if (a.earnedAt && !confirm(`Retirer « ${a.label} » à ${name} ?${a.title ? ` Son titre « ${a.title.label} » lui sera aussi retiré.` : ''}`)) return
  busyAchievement.value = true
  const res = a.earnedAt ? await adminApi.revokeAchievement(a.id, props.id) : await adminApi.grantAchievement(a.id, props.id)
  busyAchievement.value = false
  if (!res.success) return toast.error(res.message || 'Impossible')
  const code = a.code
  await load() // titres et cosmétiques qui en dépendent
  selected.value = shields.value.find((s) => s.code === code) ?? null
}

/* cosmétiques à débloquer : par un succès, ou attribués à la main */
const busyCosmetic = ref<number | null>(null)
async function toggleCosmetic(c: AdminPlayerCosmetic) {
  if (!data.value || busyCosmetic.value) return
  if (c.via === 'grant' && !confirm(`Retirer « ${c.label} » à ${fullName(data.value.player)} ?`)) return
  busyCosmetic.value = c.id
  const res = c.via === 'grant' ? await adminApi.revokeCosmetic(c.id, props.id) : await adminApi.grantCosmetic(c.id, props.id)
  busyCosmetic.value = null
  if (!res.success) return toast.error(res.message || 'Impossible')
  await load()
}
</script>

<template>
  <RouterLink :to="{ name: 'admin-players' }" class="mb-4 inline-block text-xs font-bold uppercase tracking-wider text-mist-400 hover:text-mist-50"><VIcon name="chevron-left" /> Joueurs</RouterLink>

  <p v-if="failed" class="py-10 text-center" :class="ui.muted">Joueur introuvable.</p>
  <p v-else-if="!data" class="py-10 text-center" :class="ui.muted">Chargement…</p>

  <div v-else class="flex flex-col gap-6">
    <!-- identité + rôle -->
    <section :class="ui.card" class="flex flex-wrap items-center gap-4">
      <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-2">
          <span class="text-xl font-bold text-parchment-100">{{ fullName(data.player) }}</span>
          <span v-if="data.player.isAdmin" :class="ui.tag" class="bg-gold-500/20 text-ember-200">Admin</span>
        </p>
        <p :class="ui.muted">
          {{ data.player.email }}<template v-if="data.player.createdAt"> · inscrit le {{ dateFmt.format(new Date(data.player.createdAt)) }}</template>
        </p>
      </div>
      <button
        type="button" :class="data.player.isAdmin ? ui.btnDanger : ui.btnGhost"
        :disabled="savingAdmin || (isMe && data.player.isAdmin)" :title="isMe && data.player.isAdmin ? 'Tu ne peux pas te retirer ton propre accès' : undefined"
        @click="toggleAdmin(data)"
      >{{ data.player.isAdmin ? 'Retirer l’accès admin' : 'Donner l’accès admin' }}</button>
    </section>

    <!-- stats -->
    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div v-for="s in [
        { k: 'Parties', v: data.stats.played }, { k: 'Victoires', v: data.stats.wins },
        { k: 'Taux de victoire', v: `${data.stats.winRate} %` }, { k: 'Meilleure série', v: data.stats.bestStreak },
      ]" :key="s.k" :class="ui.card" class="text-center">
        <dd class="font-display text-2xl tabular-nums text-ember-200">{{ s.v }}</dd>
        <dt class="text-[10px] font-bold uppercase tracking-wider text-mist-400">{{ s.k }}</dt>
      </div>
    </dl>

    <div class="grid gap-6 lg:grid-cols-2">
      <!-- titres -->
      <section :class="ui.card" aria-label="Titres">
        <h2 :class="ui.label">Titres <span class="tabular-nums text-mist-400">({{ data.titles.filter((t) => t.earnedAt).length }} / {{ data.titles.length }})</span></h2>
        <ul>
          <li v-for="t in data.titles" :key="t.id" class="flex items-center gap-2 border-b border-mist-50/5 py-2 last:border-0">
            <span class="min-w-0 flex-1">
              <RouterLink :to="{ name: 'admin-title', params: { id: t.id } }" class="block truncate text-sm hover:text-ember-200" :class="t.earnedAt ? '' : 'text-mist-600'">
                {{ t.label }}<span v-if="data.activeTitleId === t.id" class="ml-1 text-[10px] text-ember-200"><VIcon name="star" /> affiché</span>
              </RouterLink>
              <span v-if="t.earnedAt" class="block text-[11px] text-mist-400">Obtenu le {{ dateFmt.format(new Date(t.earnedAt)) }}</span>
            </span>
            <button
              type="button" :class="t.earnedAt ? ui.btnDanger : ui.btnGhost" :disabled="busyTitle === t.id"
              @click="toggleTitle(t)"
            >{{ t.earnedAt ? 'Retirer' : 'Attribuer' }}</button>
          </li>
        </ul>
      </section>

      <!-- succès -->
      <section :class="ui.card" aria-label="Succès">
        <h2 :class="ui.label">Succès <span class="tabular-nums text-mist-400">({{ earnedCount }} / {{ shields.length }})</span></h2>
        <div class="grid grid-cols-4 gap-3 sm:grid-cols-6">
          <AchievementShield
            v-for="a in shields" :key="a.code" :achievement="a" :selected="selected?.code === a.code"
            @select="selected = selected?.code === a.code ? null : a"
          />
        </div>
        <AchievementDetail class="mt-3" :achievement="selected" />
        <div v-if="selectedAdmin" class="mt-3 flex flex-wrap items-center gap-2">
          <button
            type="button" :class="selectedAdmin.earnedAt ? ui.btnDanger : ui.btnGold" :disabled="busyAchievement"
            @click="toggleAchievement"
          >{{ selectedAdmin.earnedAt ? 'Retirer ce succès' : 'Attribuer ce succès' }}</button>
          <span v-if="selectedAdmin.title" :class="ui.muted">avec son titre « {{ selectedAdmin.title.label }} »</span>
        </div>
      </section>
    </div>

    <!-- cosmétiques à débloquer (les gratuits, tout le monde les a) -->
    <section :class="ui.card" aria-label="Cosmétiques">
      <h2 :class="ui.label">Cosmétiques à débloquer <span class="tabular-nums text-mist-400">({{ data.cosmetics.filter((c) => c.via).length }} / {{ data.cosmetics.length }})</span></h2>
      <p v-if="!data.cosmetics.length" :class="ui.muted">Tous les cosmétiques sont gratuits.</p>
      <ul v-else class="grid gap-x-6 sm:grid-cols-2">
        <li v-for="c in data.cosmetics" :key="c.id" class="flex items-center gap-2 border-b border-mist-50/5 py-2">
          <span v-if="c.hex" class="size-5 shrink-0 rounded-full border border-mist-50/20" :style="{ background: c.hex }" />
          <span class="min-w-0 flex-1">
            <RouterLink :to="{ name: 'admin-cosmetic', params: { id: c.id } }" class="block truncate text-sm hover:text-ember-200" :class="c.via ? '' : 'text-mist-600'">
              {{ c.label }} <span class="text-[11px] text-mist-400">· {{ COSMETIC_CATEGORIES[c.category] ?? c.category }}</span>
            </RouterLink>
            <span v-if="c.via === 'achievement'" class="block text-[11px] text-mist-400">Débloqué par son succès</span>
            <span v-else-if="c.grantedAt" class="block text-[11px] text-mist-400">Attribué le {{ dateFmt.format(new Date(c.grantedAt)) }}</span>
          </span>
          <button
            v-if="c.via !== 'achievement'" type="button" :class="c.via ? ui.btnDanger : ui.btnGhost" :disabled="busyCosmetic === c.id"
            @click="toggleCosmetic(c)"
          >{{ c.via ? 'Retirer' : 'Attribuer' }}</button>
        </li>
      </ul>
    </section>

    <!-- dernières parties -->
    <section :class="ui.card" aria-label="Dernières parties">
      <h2 :class="ui.label">Dernières parties</h2>
      <p v-if="!data.recentGames.length" :class="ui.muted">Aucune partie terminée.</p>
      <ul v-else>
        <li v-for="(g, i) in data.recentGames" :key="i" class="flex items-center gap-3 border-b border-mist-50/5 py-2 text-sm last:border-0">
          <span class="w-5 text-center font-bold" :class="g.won ? 'text-jade-300' : 'text-ruby-300'">{{ g.won ? 'V' : 'D' }}</span>
          <span class="min-w-0 flex-1 truncate">{{ g.game }}</span>
          <span class="tabular-nums" :class="ui.muted">{{ g.rank }}{{ g.rank === 1 ? 'er' : 'e' }} / {{ g.players }}</span>
          <span class="shrink-0" :class="ui.muted">{{ dateFmt.format(new Date(g.finishedAt)) }}</span>
        </li>
      </ul>
    </section>
  </div>
</template>
