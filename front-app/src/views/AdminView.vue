<script setup lang="ts">
/**
 * Administration (admins uniquement : garde de route + API /api/admin/* qui refuse les autres).
 * Titres : modifier le texte, créer un titre attribué à la main, l'attribuer / le retirer à des joueurs.
 * Tout vient de l'API : la page n'a aucun titre en dur.
 */
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import AppNavbar from '@/components/AppNavbar.vue'
import adminApi from '@/api/adminApi'

interface AdminTitle {
  id: number
  code: string
  label: string
  description: string | null
  hidden: boolean
  /** achievement = débloqué par un succès ; code = déclaré dans le code ; custom = créé ici */
  source: 'achievement' | 'code' | 'custom'
  achievement: { label: string; description: string } | null
  edited: boolean
  holders: number
}
interface AdminUser { id: number; firstname: string; lastname: string | null; email: string | null }
interface Holder extends AdminUser { earnedAt: string; active: boolean }

const toast = useToast()

/* ───────── Onglets ───────── */
const tabs = [
  { key: 'titles', label: 'Titres' },
  { key: 'achievements', label: 'Succès', soon: true },
  { key: 'players', label: 'Joueurs', soon: true },
]
const tab = ref('titles')

/* ───────── Titres ───────── */
const titles = ref<AdminTitle[]>([])
const loading = ref(true)
const filter = ref('')

async function loadTitles() {
  loading.value = true
  const res = await adminApi.getTitles()
  if (res.success) titles.value = res.data
  else toast.error(res.message || 'Impossible de charger les titres')
  loading.value = false
}
onMounted(loadTitles)

const shown = computed(() => {
  const q = filter.value.trim().toLowerCase()
  return q ? titles.value.filter((t) => `${t.label} ${t.achievement?.label ?? ''} ${t.description ?? ''}`.toLowerCase().includes(q)) : titles.value
})
const replaceTitle = (t: AdminTitle) => { titles.value = titles.value.map((x) => (x.id === t.id ? t : x)) }

function sourceText(t: AdminTitle) {
  if (t.source === 'achievement') return `Succès « ${t.achievement?.label} »`
  if (t.source === 'custom') return 'Créé ici · attribué à la main'
  return 'Défini dans le code'
}

/* création */
const draft = reactive({ label: '', description: '', hidden: false })
const creating = ref(false)
async function createTitle() {
  if (!draft.label.trim() || creating.value) return
  creating.value = true
  const res = await adminApi.createTitle({ label: draft.label.trim(), description: draft.description.trim() || null, hidden: draft.hidden })
  creating.value = false
  if (!res.success) return toast.error(res.message || 'Création impossible')
  titles.value.push(res.data)
  Object.assign(draft, { label: '', description: '', hidden: false })
  toast.success('Titre créé')
  openHolders(res.data)
}

/* modification */
const editing = ref<number | null>(null)
const form = reactive({ label: '', description: '', hidden: false })
const saving = ref(false)
function startEdit(t: AdminTitle) {
  editing.value = t.id
  Object.assign(form, { label: t.label, description: t.description ?? '', hidden: t.hidden })
}
async function saveEdit(t: AdminTitle) {
  if (!form.label.trim() || saving.value) return
  saving.value = true
  const res = await adminApi.updateTitle(t.id, { label: form.label.trim(), description: form.description.trim() || null, hidden: form.hidden })
  saving.value = false
  if (!res.success) return toast.error(res.message || 'Modification impossible')
  replaceTitle(res.data)
  editing.value = null
  toast.success('Titre modifié')
}
async function resetTitle(t: AdminTitle) {
  if (!confirm(`Remettre « ${t.label} » au texte défini dans le code ?`)) return
  const res = await adminApi.resetTitle(t.id)
  if (!res.success) return toast.error(res.message || 'Impossible')
  replaceTitle(res.data)
  toast.success('Texte d’origine remis')
}
async function deleteTitle(t: AdminTitle) {
  if (!confirm(`Supprimer « ${t.label} » ? Les ${t.holders} joueur(s) qui l’ont le perdront.`)) return
  const res = await adminApi.deleteTitle(t.id)
  if (!res.success) return toast.error(res.message || 'Suppression impossible')
  titles.value = titles.value.filter((x) => x.id !== t.id)
  if (holdersOf.value?.id === t.id) holdersOf.value = null
  toast.success('Titre supprimé')
}

/* ───────── Détenteurs d'un titre ───────── */
const holdersOf = ref<AdminTitle | null>(null)
const holders = ref<Holder[]>([])
const holdersLoading = ref(false)
const search = ref('')
const results = ref<AdminUser[]>([])
const busyUser = ref<number | null>(null)
const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' })

async function openHolders(t: AdminTitle) {
  if (holdersOf.value?.id === t.id) { holdersOf.value = null; return }
  holdersOf.value = t
  holders.value = []
  search.value = ''
  results.value = []
  holdersLoading.value = true
  const res = await adminApi.getHolders(t.id)
  holdersLoading.value = false
  if (res.success) holders.value = res.data
}
function setHolders(list: Holder[]) {
  holders.value = list
  const t = holdersOf.value
  if (t) replaceTitle({ ...t, holders: list.length })
  if (t) holdersOf.value = { ...t, holders: list.length }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(search, (q) => {
  clearTimeout(searchTimer)
  if (q.trim().length < 2) { results.value = []; return }
  searchTimer = setTimeout(async () => {
    const res = await adminApi.searchUsers(q.trim())
    if (res.success && search.value === q) results.value = res.data
  }, 250)
})
const hasTitle = (id: number) => holders.value.some((h) => h.id === id)

async function grant(u: AdminUser) {
  const t = holdersOf.value
  if (!t || busyUser.value) return
  busyUser.value = u.id
  const res = await adminApi.grantTitle(t.id, u.id)
  busyUser.value = null
  if (!res.success) return toast.error(res.message || 'Attribution impossible')
  setHolders(res.data)
  toast.success(`« ${t.label} » attribué à ${u.firstname}`)
}
async function revoke(u: Holder) {
  const t = holdersOf.value
  if (!t || busyUser.value) return
  if (!confirm(`Retirer « ${t.label} » à ${u.firstname} ?`)) return
  busyUser.value = u.id
  const res = await adminApi.revokeTitle(t.id, u.id)
  busyUser.value = null
  if (!res.success) return toast.error(res.message || 'Retrait impossible')
  setHolders(res.data)
}

const fullName = (u: AdminUser) => [u.firstname, u.lastname].filter(Boolean).join(' ')

/* styles partagés */
const input = 'w-full rounded-lg border border-white/15 bg-black/25 px-3 py-2 text-sm text-white placeholder-white/35 outline-none transition focus:border-[#d9a441]'
const btn = 'rounded-lg px-3 py-1.5 text-xs font-bold uppercase tracking-wider transition disabled:cursor-not-allowed disabled:opacity-40'
const btnGold = `${btn} bg-[#f2a65a] text-[#2a1606] hover:brightness-110`
const btnGhost = `${btn} border border-white/15 text-[#c9d6e3] hover:bg-white/10`
const btnDanger = `${btn} border border-rose-400/40 text-rose-300 hover:bg-rose-500/15`
</script>

<template>
  <AppNavbar />

  <main class="min-h-screen bg-[#0d1420] px-3 pb-20 pt-24 text-white sm:px-6 sm:pt-28">
    <div class="mx-auto max-w-5xl">
      <header class="mb-6">
        <h1 class="font-display text-3xl text-[#f6e3bd] sm:text-4xl">Administration</h1>
        <p class="mt-1 text-sm text-[#9fb1c2]">Réservé aux administrateurs.</p>
      </header>

      <nav class="mb-6 flex gap-5 border-b border-white/10" aria-label="Sections">
        <button
          v-for="t in tabs" :key="t.key" type="button" :disabled="t.soon"
          class="-mb-px border-b-2 pb-2 text-sm font-bold uppercase tracking-wider transition disabled:cursor-not-allowed"
          :class="tab === t.key ? 'border-[#d9a441] text-[#f6e3bd]' : 'border-transparent text-[#9fb1c2] hover:text-white disabled:hover:text-[#9fb1c2]'"
          :aria-current="tab === t.key ? 'page' : undefined"
          @click="tab = t.key"
        >
          {{ t.label }}<span v-if="t.soon" class="ml-1 text-[10px] normal-case tracking-normal text-white/35">bientôt</span>
        </button>
      </nav>

      <!-- ───── Titres ───── -->
      <section v-if="tab === 'titles'" class="grid gap-6 lg:grid-cols-[1fr_340px]">
        <div class="min-w-0">
          <div class="mb-3 flex items-center gap-3">
            <input v-model="filter" type="search" placeholder="Filtrer les titres…" :class="input" aria-label="Filtrer les titres" />
            <span class="shrink-0 text-xs tabular-nums text-[#9fb1c2]">{{ shown.length }} titre{{ shown.length > 1 ? 's' : '' }}</span>
          </div>

          <p v-if="loading" class="py-10 text-center text-sm text-[#9fb1c2]">Chargement…</p>
          <p v-else-if="!shown.length" class="py-10 text-center text-sm text-[#9fb1c2]">Aucun titre.</p>

          <ul v-else class="flex flex-col gap-2">
            <li
              v-for="t in shown" :key="t.id"
              class="rounded-xl border bg-[#142131] p-3 transition sm:p-4"
              :class="holdersOf?.id === t.id ? 'border-[#d9a441]/70' : 'border-white/10'"
            >
              <!-- lecture -->
              <div v-if="editing !== t.id" class="flex flex-wrap items-start gap-x-4 gap-y-2">
                <div class="min-w-0 flex-1">
                  <p class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-[#f6e3bd]">{{ t.label }}</span>
                    <span v-if="t.hidden" class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] font-bold uppercase text-[#c9d6e3]">Secret</span>
                    <span v-if="t.edited" class="rounded bg-[#d9a441]/20 px-1.5 py-0.5 text-[10px] font-bold uppercase text-[#f6c27f]" title="Texte modifié ici : il n'est plus repris du code">Modifié</span>
                  </p>
                  <p class="mt-0.5 text-xs text-[#9fb1c2]">
                    {{ sourceText(t) }}<template v-if="t.source !== 'achievement' && t.description"> · {{ t.description }}</template>
                  </p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                  <button type="button" :class="btnGhost" @click="openHolders(t)">
                    {{ t.holders }} joueur{{ t.holders > 1 ? 's' : '' }}
                  </button>
                  <button type="button" :class="btnGhost" @click="startEdit(t)">Modifier</button>
                  <button v-if="t.edited" type="button" :class="btnGhost" @click="resetTitle(t)">Texte d’origine</button>
                  <button v-if="t.source === 'custom'" type="button" :class="btnDanger" @click="deleteTitle(t)">Supprimer</button>
                </div>
              </div>

              <!-- modification -->
              <form v-else class="flex flex-col gap-2" @submit.prevent="saveEdit(t)">
                <input v-model="form.label" :class="input" maxlength="60" placeholder="Nom du titre" aria-label="Nom du titre" required />
                <input
                  v-if="t.source !== 'achievement'" v-model="form.description" :class="input" maxlength="255"
                  placeholder="Comment l’obtenir (montré aux joueurs qui ne l’ont pas)" aria-label="Description"
                />
                <label class="flex items-center gap-2 text-sm text-[#c9d6e3]">
                  <input v-model="form.hidden" type="checkbox" class="accent-[#d9a441]" /> Secret (« ??? » tant qu’il n’est pas obtenu)
                </label>
                <div class="flex gap-2">
                  <button type="submit" :class="btnGold" :disabled="saving || !form.label.trim()">Enregistrer</button>
                  <button type="button" :class="btnGhost" @click="editing = null">Annuler</button>
                </div>
              </form>
            </li>
          </ul>
        </div>

        <!-- colonne : création, puis détenteurs du titre ouvert -->
        <aside class="flex flex-col gap-4 lg:sticky lg:top-28 lg:self-start">
          <form class="rounded-xl border border-white/10 bg-[#142131] p-4" @submit.prevent="createTitle">
            <h2 class="mb-1 font-bold text-[#f6e3bd]">Nouveau titre</h2>
            <p class="mb-3 text-xs text-[#9fb1c2]">Attribué à la main. Un titre avec une condition se déclare dans le code (voir README).</p>
            <div class="flex flex-col gap-2">
              <input v-model="draft.label" :class="input" maxlength="60" placeholder="Nom du titre" aria-label="Nom du nouveau titre" required />
              <input v-model="draft.description" :class="input" maxlength="255" placeholder="Comment l’obtenir (optionnel)" aria-label="Description du nouveau titre" />
              <label class="flex items-center gap-2 text-sm text-[#c9d6e3]">
                <input v-model="draft.hidden" type="checkbox" class="accent-[#d9a441]" /> Secret
              </label>
              <button type="submit" :class="btnGold" :disabled="creating || !draft.label.trim()">Créer</button>
            </div>
          </form>

          <div v-if="holdersOf" class="rounded-xl border border-[#d9a441]/50 bg-[#142131] p-4">
            <div class="mb-3 flex items-start justify-between gap-2">
              <h2 class="font-bold text-[#f6e3bd]">« {{ holdersOf.label }} »</h2>
              <button type="button" class="text-[#9fb1c2] hover:text-white" aria-label="Fermer" @click="holdersOf = null">✕</button>
            </div>

            <label for="admin-user-search" class="mb-1 block text-xs font-bold uppercase tracking-wider text-[#d9a441]">Attribuer à</label>
            <input id="admin-user-search" v-model="search" type="search" :class="input" placeholder="Prénom, nom ou email…" autocomplete="off" />
            <ul v-if="results.length" class="mt-2 max-h-56 overflow-y-auto rounded-lg border border-white/10">
              <li v-for="u in results" :key="u.id" class="flex items-center gap-2 border-b border-white/5 px-2.5 py-2 last:border-0">
                <span class="min-w-0 flex-1">
                  <span class="block truncate text-sm">{{ fullName(u) }}</span>
                  <span class="block truncate text-[11px] text-[#9fb1c2]">{{ u.email }}</span>
                </span>
                <span v-if="hasTitle(u.id)" class="text-[11px] text-[#8fe0a0]">✓ l’a déjà</span>
                <button v-else type="button" :class="btnGold" :disabled="busyUser === u.id" @click="grant(u)">Attribuer</button>
              </li>
            </ul>
            <p v-else-if="search.trim().length >= 2" class="mt-2 text-xs text-[#9fb1c2]">Aucun joueur inscrit trouvé.</p>

            <h3 class="mb-1 mt-4 text-xs font-bold uppercase tracking-wider text-[#d9a441]">
              Détenteurs <span class="tabular-nums">({{ holders.length }})</span>
            </h3>
            <p v-if="holdersLoading" class="text-xs text-[#9fb1c2]">Chargement…</p>
            <p v-else-if="!holders.length" class="text-xs text-[#9fb1c2]">Personne n’a encore ce titre.</p>
            <ul v-else class="max-h-72 overflow-y-auto">
              <li v-for="h in holders" :key="h.id" class="flex items-center gap-2 border-b border-white/5 py-2 last:border-0">
                <span class="min-w-0 flex-1">
                  <span class="block truncate text-sm">
                    {{ fullName(h) }}<span v-if="h.active" class="ml-1 text-[10px] text-[#f6c27f]" title="L’affiche sous son pseudo">★ affiché</span>
                  </span>
                  <span class="block truncate text-[11px] text-[#9fb1c2]">{{ h.email }} · {{ dateFmt.format(new Date(h.earnedAt)) }}</span>
                </span>
                <button type="button" :class="btnDanger" :disabled="busyUser === h.id" @click="revoke(h)">Retirer</button>
              </li>
            </ul>
          </div>
        </aside>
      </section>
    </div>
  </main>
</template>
