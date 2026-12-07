<script setup lang="ts">
/**
 * « Toutes mes parties » : l'historique complet, filtrable (jeu, résultat, période) et paginé.
 * Un clic sur une partie demande l'ouverture de son bilan (@open-summary).
 */
import { computed, ref, watch } from 'vue'
import apiMethods from '@/api/appApi'
import type { MyGame, MyGamesPage } from '@/types/game'
import VSkeleton from '@/components/VSkeleton.vue'
import AccountDialog from './AccountDialog.vue'
import GameRow from './GameRow.vue'
import VIcon from '@/components/VIcon.vue'

const PER_PAGE = 10

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: []; 'open-summary': [game: MyGame] }>()

/* ───────── Filtres ───────── */
const game = ref('')                         // '' = tous les jeux
const result = ref<'' | 'win' | 'loss'>('')
const period = ref<'' | '7' | '30'>('')
const page = ref(1)
const RESULTS = [{ v: '', t: 'Toutes' }, { v: 'win', t: 'Victoires' }, { v: 'loss', t: 'Défaites' }] as const
const PERIODS = [{ v: '', t: 'Tout' }, { v: '30', t: '30 jours' }, { v: '7', t: '7 jours' }] as const
const noFilter = computed(() => !game.value && !result.value && !period.value)

/* ───────── Pages ───────── */
const history = ref<MyGamesPage | null>(null)
const loading = ref(false)
const failed = ref(false)
let request = 0
async function load() {
  const id = ++request
  loading.value = true
  try {
    const res = await apiMethods.getMyGames({
      game: game.value || undefined, result: result.value || undefined,
      period: period.value || undefined, page: page.value, per_page: PER_PAGE,
    })
    if (id !== request) return // une requête plus récente est partie entre-temps
    if (res.success) history.value = res.data as MyGamesPage
    failed.value = !res.success
  } finally {
    if (id === request) loading.value = false
  }
}
const games = computed(() => history.value?.games ?? [])

// chargé à l'ouverture (repart de la 1re page, filtres gardés)
watch(() => props.open, (open) => { if (open) { page.value = 1; load() } })
watch([game, result, period], () => { page.value = 1; load() })
watch(page, load)

const chip = 'rounded-full px-3 py-1.5 text-xs font-bold uppercase tracking-wider transition'
const chipOn = 'bg-ember-300 text-[#2a1606] shadow-[0_3px_0_#9a5a1c]'
const chipOff = 'bg-[#1a2433] text-[#9fb1c2] hover:text-white'
const pager = 'rounded-md px-2 py-1 text-xs font-bold uppercase tracking-wider text-gold-500 transition hover:bg-white/10 disabled:opacity-30'
</script>

<template>
  <AccountDialog :open="open" @close="emit('close')">
    <template #title>
      Toutes mes parties
      <span v-if="history" class="ml-1 align-middle font-sans text-sm font-bold tabular-nums text-gold-500">{{ history.total }}</span>
    </template>

    <!-- filtres -->
    <div class="mb-4 flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
      <label v-if="games.length > 1" class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[#9fb1c2]">
        Jeu
        <select v-model="game" class="rounded-lg border border-[#3a4a60] bg-[#1a2433] px-2 py-1.5 text-sm font-semibold normal-case tracking-normal text-parchment-100">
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

    <!-- liste -->
    <div class="acc-parchment rounded-lg px-3 py-1 text-[#2b1d0e]">
      <ul v-if="history?.data.length" :class="{ 'opacity-60': loading }" class="transition" :aria-busy="loading">
        <li v-for="g in history.data" :key="g.roomId" class="border-b border-dashed border-parchment-400 last:border-0">
          <GameRow :game="g" @open="emit('open-summary', $event)" />
        </li>
      </ul>
      <p v-else-if="failed" class="py-8 text-center text-sm text-[#8a2f22]">Impossible de charger l'historique.</p>
      <p v-else-if="history" class="py-8 text-center text-sm text-[#7a5530]">
        {{ noFilter ? 'Aucune partie terminée pour l’instant.' : 'Aucune partie ne correspond à ces filtres.' }}
      </p>
      <ul v-else aria-busy="true" aria-label="Chargement de l'historique">
        <li v-for="i in 6" :key="i" class="flex items-center gap-3 border-b border-dashed border-parchment-400 px-1 py-2.5 last:border-0">
          <VSkeleton class="h-10 w-10 shrink-0 rounded-full !bg-[#8a5a2b]/15" />
          <div class="flex min-w-0 flex-1 flex-col gap-1.5">
            <VSkeleton class="h-4 w-32 max-w-full !bg-[#8a5a2b]/15" />
            <VSkeleton class="h-3 w-48 max-w-full !bg-[#8a5a2b]/15" />
          </div>
          <VSkeleton class="h-5 w-12 shrink-0 !bg-[#8a5a2b]/15" />
        </li>
      </ul>
    </div>

    <!-- pagination, toujours en bas -->
    <template #footer>
      <nav v-if="history && history.lastPage > 1" class="flex items-center justify-between gap-2 border-t border-white/10 px-4 py-3 sm:px-6" aria-label="Pages de l'historique">
        <button type="button" :class="pager" :disabled="page <= 1 || loading" @click="page--"><VIcon name="chevron-left" /> Plus récentes</button>
        <span class="text-xs font-bold tabular-nums text-[#9fb1c2]">Page {{ history.page }} / {{ history.lastPage }}</span>
        <button type="button" :class="pager" :disabled="page >= history.lastPage || loading" @click="page++">Plus anciennes <VIcon name="chevron-right" /></button>
      </nav>
    </template>
  </AccountDialog>
</template>
