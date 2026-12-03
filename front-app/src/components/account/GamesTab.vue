<script setup lang="ts">
/**
 * « Mon compte › Parties » : aperçu des résultats (places, forme récente, séries, chiffres du jeu)
 * et historique complet, filtrable, d'où l'on peut revoir le bilan de chaque partie.
 * Tout est calculé par l'API (GET /api/me/games, /api/me/games/overview).
 */
import { computed, onMounted, ref, watch } from 'vue'
import apiMethods from '@/api/appApi'
import type { MyGame, MyGamesOverview, MyGamesPage } from '@/types/game'
import GameSummaryDialog, { type SummaryTarget } from './GameSummaryDialog.vue'
import VSkeleton from '@/components/VSkeleton.vue'
import './theme.css'

const props = defineProps<{ myId: string }>()

/* ───────── Filtres ───────── */
const game = ref('')                         // '' = tous les jeux
const result = ref<'' | 'win' | 'loss'>('')
const period = ref<'' | '7' | '30'>('')
const page = ref(1)
const RESULTS = [{ v: '', t: 'Toutes' }, { v: 'win', t: 'Victoires' }, { v: 'loss', t: 'Défaites' }] as const
const PERIODS = [{ v: '', t: 'Tout' }, { v: '30', t: '30 jours' }, { v: '7', t: '7 jours' }] as const

/* ───────── Historique ───────── */
const history = ref<MyGamesPage | null>(null)
const loadingHistory = ref(false)
const failed = ref(false)
let request = 0
async function loadHistory() {
  const id = ++request
  loadingHistory.value = true
  try {
    const res = await apiMethods.getMyGames({
      game: game.value || undefined, result: result.value || undefined,
      period: period.value || undefined, page: page.value,
    })
    if (id !== request) return // une requête plus récente est partie entre-temps
    if (res.success) history.value = res.data as MyGamesPage
    failed.value = !res.success
  } finally {
    if (id === request) loadingHistory.value = false
  }
}
const games = computed(() => history.value?.games ?? [])

/* ───────── Aperçu (dépend seulement du jeu choisi) ───────── */
const overview = ref<MyGamesOverview | null>(null)
async function loadOverview() {
  const res = await apiMethods.getMyGamesOverview(game.value || undefined)
  if (res.success) overview.value = res.data as MyGamesOverview
}
const maxPlace = computed(() => Math.max(1, ...(overview.value?.places ?? []).map((p) => p.count)))
const ordinal = (n: number) => `${n}${n === 1 ? 'er' : 'e'}`

onMounted(async () => {
  await loadHistory()
  // un seul jeu joué : on le choisit d'office, pour afficher ses chiffres clés
  if (games.value.length === 1 && games.value[0]) game.value = games.value[0].slug
  else loadOverview()
})
watch(game, () => { page.value = 1; loadHistory(); loadOverview() })
watch([result, period], () => { page.value = 1; loadHistory() })
watch(page, loadHistory)

/* ───────── Affichage d'une ligne ───────── */
const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })
function duration(s: number | null) {
  if (!s) return null
  const m = Math.max(1, Math.round(s / 60))
  return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`
}
const opponents = (g: MyGame) => g.opponents.map((o) => o.name).join(', ')
const noFilter = computed(() => !game.value && !result.value && !period.value)

/* ───────── Bilan d'une partie ───────── */
const target = ref<SummaryTarget | null>(null)
const openSummary = (g: MyGame) => { if (g.hasSummary) target.value = { roomId: g.roomId, slug: g.slug, game: g.game, finishedAt: g.finishedAt } }

// squelettes sur le papier : teinte plus soutenue que sur le tapis
const ink = '!bg-[#8a5a2b]/15'

const chip = 'rounded-full px-3 py-1.5 text-xs font-bold uppercase tracking-wider transition'
const chipOn = 'bg-[#f2a65a] text-[#2a1606] shadow-[0_3px_0_#9a5a1c]'
const chipOff = 'bg-[#1a2433] text-[#9fb1c2] hover:text-white'
</script>

<template>
  <div class="flex flex-col gap-5">
    <!-- ───── Filtres (une ligne au-dessus de tout) ───── -->
    <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
      <label v-if="games.length > 1" class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#9fb1c2]">
        Jeu
        <select v-model="game" class="rounded-lg border border-[#3a4a60] bg-[#1a2433] px-2 py-1.5 text-sm font-semibold normal-case tracking-normal text-[#f6e3bd]">
          <option value="">Tous les jeux</option>
          <option v-for="g in games" :key="g.slug" :value="g.slug">{{ g.name }}</option>
        </select>
      </label>
      <div class="flex gap-1.5" role="radiogroup" aria-label="Résultat">
        <button
          v-for="r in RESULTS" :key="r.v" type="button" role="radio" :aria-checked="result === r.v"
          :class="[chip, result === r.v ? chipOn : chipOff]" @click="result = r.v"
        >{{ r.t }}</button>
      </div>
      <div class="flex gap-1.5" role="radiogroup" aria-label="Période">
        <button
          v-for="p in PERIODS" :key="p.v" type="button" role="radio" :aria-checked="period === p.v"
          :class="[chip, period === p.v ? chipOn : chipOff]" @click="period = p.v"
        >{{ p.t }}</button>
      </div>
    </div>

    <div class="grid gap-5 xl:grid-cols-5">
      <!-- ───── Aperçu ───── -->
      <section v-if="!overview" class="flex flex-col gap-4 xl:col-span-2" aria-busy="true" aria-label="Chargement de mes résultats">
        <div class="acc-parchment rounded-lg p-4">
          <VSkeleton :class="ink" class="mb-4 h-6 w-32" />
          <div v-for="i in 3" :key="i" class="mb-2.5 flex items-center gap-2">
            <VSkeleton :class="ink" class="h-4 w-8" />
            <VSkeleton :class="ink" class="h-3 flex-1 rounded-full" />
            <VSkeleton :class="ink" class="h-4 w-6" />
          </div>
          <VSkeleton :class="ink" class="mt-3 h-3 w-40" />
        </div>
        <div class="acc-parchment rounded-lg p-4">
          <VSkeleton :class="ink" class="mb-4 h-6 w-40" />
          <div class="flex flex-wrap gap-1.5">
            <VSkeleton v-for="i in 8" :key="i" :class="ink" class="h-8 w-8 rounded-full" />
          </div>
          <div class="mt-3 grid grid-cols-2 gap-2">
            <VSkeleton :class="ink" class="h-14" />
            <VSkeleton :class="ink" class="h-14" />
          </div>
        </div>
      </section>
      <section v-else class="flex flex-col gap-4 xl:col-span-2" aria-label="Mes résultats">
        <div class="acc-parchment rounded-lg p-4 text-[#2b1d0e]">
          <h3 class="font-display mb-3 text-xl">Mes places</h3>
          <ul v-if="overview.places.length" class="flex flex-col gap-1.5">
            <li v-for="p in overview.places" :key="p.rank" class="flex items-center gap-2 text-sm">
              <span class="w-8 shrink-0 font-bold tabular-nums">{{ ordinal(p.rank) }}</span>
              <span class="h-3 flex-1 overflow-hidden rounded-full bg-[#8a5a2b]/15">
                <span
                  class="block h-full rounded-full" :class="p.rank === 1 ? 'bg-[#c98a35]' : 'bg-[#8a5a2b]/60'"
                  :style="{ width: `${(p.count / maxPlace) * 100}%` }"
                />
              </span>
              <span class="w-8 shrink-0 text-right font-bold tabular-nums">{{ p.count }}</span>
            </li>
          </ul>
          <p v-else class="text-sm text-[#7a5530]">Aucune partie terminée.</p>
          <p class="mt-3 text-xs text-[#7a5530]">
            {{ overview.played }} partie{{ overview.played > 1 ? 's' : '' }} ·
            {{ overview.wins }} victoire{{ overview.wins > 1 ? 's' : '' }} · {{ overview.winRate }} %
          </p>
        </div>

        <div class="acc-parchment rounded-lg p-4 text-[#2b1d0e]">
          <h3 class="font-display mb-3 text-xl">Parties récentes</h3>
          <ol v-if="overview.form.length" class="flex flex-wrap gap-1.5" aria-label="Dernières parties, de la plus ancienne à la plus récente">
            <li
              v-for="(f, i) in overview.form" :key="i"
              class="acc-seal grid h-8 w-8 place-items-center text-xs font-black text-white/90"
              :class="f.won ? 'acc-seal-green' : 'acc-seal-red'"
              :title="`${f.game} · ${f.won ? 'Victoire' : 'Défaite'} · ${ordinal(f.rank)} / ${f.players}`"
            >{{ f.won ? 'V' : 'D' }}</li>
          </ol>
          <dl class="mt-3 grid grid-cols-2 gap-2 text-center">
            <div class="rounded-md bg-[#8a5a2b]/10 py-2">
              <dd class="font-display text-2xl tabular-nums">{{ overview.currentStreak }}</dd>
              <dt class="text-[10px] font-bold uppercase tracking-wider text-[#8a5a2b]">Victoires d'affilée</dt>
            </div>
            <div class="rounded-md bg-[#8a5a2b]/10 py-2">
              <dd class="font-display text-2xl tabular-nums">{{ overview.bestStreak }}</dd>
              <dt class="text-[10px] font-bold uppercase tracking-wider text-[#8a5a2b]">Meilleure série</dt>
            </div>
          </dl>
        </div>

        <!-- chiffres clés propres au jeu choisi -->
        <dl v-if="overview.highlights.length" class="grid grid-cols-2 gap-3">
          <div v-for="h in overview.highlights" :key="h.key" class="rounded-lg border border-[#3a4a60] bg-[#1a2433]/80 px-3 py-2.5 text-center" :title="h.hint ?? undefined">
            <dd class="font-display text-2xl tabular-nums text-[#f6c27f]">{{ h.value }}</dd>
            <dt class="text-[10px] font-bold uppercase tracking-wider text-[#9fb1c2]">{{ h.label }}</dt>
            <p v-if="h.hint" class="mt-0.5 text-[11px] text-[#5d6f84]">{{ h.hint }}</p>
          </div>
        </dl>
      </section>

      <!-- ───── Historique ───── -->
      <section class="acc-parchment rounded-lg p-4 text-[#2b1d0e] sm:p-5 xl:col-span-3" aria-label="Historique des parties">
        <div class="mb-2 flex items-baseline justify-between gap-2">
          <h3 class="font-display text-xl">Historique</h3>
          <VSkeleton v-if="!history" :class="ink" class="h-3 w-16" />
          <span v-else class="text-xs font-bold tabular-nums text-[#8a5a2b]">
            {{ history.total }} partie{{ history.total > 1 ? 's' : '' }}
          </span>
        </div>

        <ul v-if="history?.data.length" :class="{ 'opacity-60': loadingHistory }" class="transition" :aria-busy="loadingHistory">
          <li v-for="g in history.data" :key="g.roomId" class="border-b border-dashed border-[#c4a272] last:border-0">
            <button
              type="button" :disabled="!g.hasSummary"
              class="flex w-full items-center gap-3 rounded-md px-1 py-2.5 text-left transition enabled:hover:bg-[#8a5a2b]/10 disabled:cursor-default"
              :title="g.hasSummary ? 'Revoir le bilan de la partie' : 'Pas de bilan pour cette partie (jouée avant son arrivée)'"
              @click="openSummary(g)"
            >
              <span
                class="acc-seal grid h-10 w-10 shrink-0 place-items-center text-sm font-black text-white/90"
                :class="g.won ? 'acc-seal-green' : 'acc-seal-red'" aria-hidden="true"
              >{{ g.won ? 'V' : 'D' }}</span>
              <span class="min-w-0 flex-1">
                <span class="block truncate font-bold">
                  {{ g.game }}<span class="sr-only"> · {{ g.won ? 'Victoire' : 'Défaite' }}</span>
                </span>
                <span class="block truncate text-xs text-[#7a5530]">
                  {{ dateFmt.format(new Date(g.finishedAt)) }}<template v-if="duration(g.durationSec)"> · {{ duration(g.durationSec) }}</template>
                </span>
                <span v-if="g.opponents.length" class="block truncate text-xs text-[#7a5530]">contre {{ opponents(g) }}</span>
              </span>
              <span class="font-display shrink-0 text-lg tabular-nums">{{ ordinal(g.rank) }} / {{ g.players }}</span>
              <span v-if="g.hasSummary" class="shrink-0 text-xs font-bold uppercase tracking-wider text-[#8a5a2b]" aria-hidden="true">Bilan ›</span>
            </button>
          </li>
        </ul>

        <p v-else-if="failed" class="py-8 text-center text-sm text-[#8a2f22]">Impossible de charger l'historique.</p>
        <p v-else-if="history" class="py-8 text-center text-sm text-[#7a5530]">
          {{ noFilter ? 'Aucune partie terminée pour l’instant.' : 'Aucune partie ne correspond à ces filtres.' }}
        </p>
        <ul v-else aria-busy="true" aria-label="Chargement de l'historique">
          <li v-for="i in 5" :key="i" class="flex items-center gap-3 border-b border-dashed border-[#c4a272] px-1 py-2.5 last:border-0">
            <VSkeleton :class="ink" class="h-10 w-10 shrink-0 rounded-full" />
            <div class="flex min-w-0 flex-1 flex-col gap-1.5">
              <VSkeleton :class="ink" class="h-4 w-32 max-w-full" />
              <VSkeleton :class="ink" class="h-3 w-48 max-w-full" />
            </div>
            <VSkeleton :class="ink" class="h-5 w-12 shrink-0" />
          </li>
        </ul>

        <nav v-if="history && history.lastPage > 1" class="mt-3 flex items-center justify-between gap-2" aria-label="Pages de l'historique">
          <button
            type="button" class="rounded-md px-2 py-1 text-xs font-bold uppercase tracking-wider text-[#8a5a2b] transition hover:bg-[#8a5a2b]/10 disabled:opacity-30"
            :disabled="page <= 1 || loadingHistory" @click="page--"
          >‹ Plus récentes</button>
          <span class="text-xs font-bold tabular-nums text-[#7a5530]">{{ history.page }} / {{ history.lastPage }}</span>
          <button
            type="button" class="rounded-md px-2 py-1 text-xs font-bold uppercase tracking-wider text-[#8a5a2b] transition hover:bg-[#8a5a2b]/10 disabled:opacity-30"
            :disabled="page >= history.lastPage || loadingHistory" @click="page++"
          >Plus anciennes ›</button>
        </nav>
      </section>
    </div>

    <GameSummaryDialog :target="target" :my-id="props.myId" @close="target = null" />
  </div>
</template>
