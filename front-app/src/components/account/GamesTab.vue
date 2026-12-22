<script setup lang="ts">
/**
 * « Mon compte › Parties » : mes places, ma forme récente et mes 4 dernières parties.
 * L'historique complet (filtres, pagination) s'ouvre dans la fenêtre « Toutes mes parties ».
 * Hauteur stable pendant le chargement : les squelettes ont la taille du contenu final.
 * Tout est calculé par l'API (GET /api/me/games, /api/me/games/overview).
 */
import { computed, onMounted, ref } from 'vue'
import apiMethods from '@/api/appApi'
import type { MyGame, MyGamesOverview, MyGamesPage } from '@/types/game'
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'
import AllGamesDialog from './AllGamesDialog.vue'
import GameRow from './GameRow.vue'
import GameSummaryDialog, { type SummaryTarget } from './GameSummaryDialog.vue'
import './theme.css'
import VIcon from '@/components/VIcon.vue'

const LATEST = 4

const props = defineProps<{ myId: string }>()

const overview = ref<MyGamesOverview | null>(null)
const latest = ref<MyGamesPage | null>(null)
const failed = ref(false)

onMounted(async () => {
  const [o, h] = await Promise.all([apiMethods.getMyGamesOverview(), apiMethods.getMyGames({ per_page: LATEST })])
  if (o.success) overview.value = o.data as MyGamesOverview
  if (h.success) latest.value = h.data as MyGamesPage
  failed.value = !h.success
})

const maxPlace = computed(() => Math.max(1, ...(overview.value?.places ?? []).map((p) => p.count)))
const ordinal = (n: number) => `${n}${n === 1 ? 'er' : 'e'}`

/* ───────── Toutes mes parties, bilan d'une partie ───────── */
const showAll = ref(false)
const target = ref<SummaryTarget | null>(null)
const openSummary = (g: MyGame) => { if (g.hasSummary) target.value = { roomId: g.roomId, slug: g.slug, game: g.game, finishedAt: g.finishedAt } }

// squelettes : teinte par défaut (fond sombre)
const ink = ''
</script>

<template>
  <div class="grid gap-5 xl:grid-cols-5">
    <!-- ───── Mes résultats ───── -->
    <section class="flex flex-col gap-4 xl:col-span-2" :aria-busy="!overview" aria-label="Mes résultats">
      <div class="rounded-lg border border-gold-300/10 bg-gold-300/[0.03] p-5 sm:p-6">
        <h3 class="font-luckiest text-[15px] uppercase tracking-[0.25em] text-gold-300 mb-4">Mes places</h3>
        <template v-if="overview">
          <ul v-if="overview.places.length" class="flex flex-col gap-1.5">
            <li v-for="p in overview.places" :key="p.rank" class="flex items-center gap-2 text-sm">
              <span class="w-8 shrink-0 font-bold tabular-nums"><TypeText :text="ordinal(p.rank)" /></span>
              <span class="reveal h-3 flex-1 overflow-hidden rounded-full bg-gold-300/10">
                <span
                  class="block h-full rounded-full" :class="p.rank === 1 ? 'bg-gold-300' : 'bg-gold-300/35'"
                  :style="{ width: `${(p.count / maxPlace) * 100}%` }"
                />
              </span>
              <span class="w-8 shrink-0 text-right font-bold tabular-nums"><TypeText :text="p.count" :delay="150" /></span>
            </li>
          </ul>
          <p v-else class="text-sm text-parchment-50/55">Aucune partie terminée.</p>
          <p class="mt-3 text-xs text-parchment-50/55">
            <TypeText :text="`${overview.played} partie${overview.played > 1 ? 's' : ''} · ${overview.wins} victoire${overview.wins > 1 ? 's' : ''} · ${overview.winRate} %`" :delay="200" />
          </p>
        </template>
        <template v-else>
          <!-- 2 places : le cas le plus courant (squelette jamais plus haut que le contenu) -->
          <div v-for="i in 2" :key="i" class="mb-1.5 flex items-center gap-2 py-0.5">
            <VSkeleton :class="ink" class="h-4 w-8" />
            <VSkeleton :class="ink" class="h-3 flex-1 rounded-full" />
            <VSkeleton :class="ink" class="h-4 w-6" />
          </div>
          <VSkeleton :class="ink" class="mt-3 h-3 w-40" />
        </template>
      </div>

      <div class="rounded-lg border border-gold-300/10 bg-gold-300/[0.03] p-5 sm:p-6">
        <h3 class="font-luckiest text-[15px] uppercase tracking-[0.25em] text-gold-300 mb-4">Mes derniers résultats</h3>
        <ol v-if="overview?.form.length" class="flex flex-wrap gap-1.5" aria-label="Dernières parties, de la plus ancienne à la plus récente">
          <li
            v-for="(f, i) in overview.form" :key="i"
            class="reveal acc-seal grid h-8 w-8 place-items-center text-xs font-black text-mist-50/90"
            :class="f.won ? 'acc-seal-green' : 'acc-seal-red'"
            :title="`${f.game} · ${f.won ? 'Victoire' : 'Défaite'} · ${ordinal(f.rank)} / ${f.players}`"
            :style="{ animationDelay: `${i * 50}ms` }"
          >{{ f.won ? 'V' : 'D' }}</li>
        </ol>
        <div v-else-if="!overview" class="flex flex-wrap gap-1.5">
          <VSkeleton v-for="i in 8" :key="i" :class="ink" class="h-8 w-8 rounded-full" />
        </div>
        <p class="mt-3 text-xs text-parchment-50/55">
          Victoires d'affilée : <b class="tabular-nums text-parchment-50">{{ overview?.currentStreak ?? '–' }}</b>
          · Meilleure série : <b class="tabular-nums text-parchment-50">{{ overview?.bestStreak ?? '–' }}</b>
        </p>
      </div>
    </section>

    <!-- ───── Dernières parties ───── -->
    <section class="rounded-lg border border-gold-300/10 bg-gold-300/[0.03] p-5 sm:p-6 xl:col-span-3" aria-label="Dernières parties">
      <div class="mb-2 flex items-baseline justify-between gap-2">
        <h3 class="font-luckiest text-[15px] uppercase tracking-[0.25em] text-gold-300">Dernières parties</h3>
        <!-- toutes mes parties : historique complet dans une fenêtre -->
        <button
          v-if="latest && latest.total > 0" type="button"
          class="shrink-0 rounded-md px-2 py-1 text-xs font-bold uppercase tracking-wider text-gold-200 transition hover:bg-gold-300/10"
          :aria-label="`Voir toutes mes parties (${latest.total})`"
          @click="showAll = true"
        ><TypeText :text="`${latest.total} partie${latest.total > 1 ? 's' : ''}`" /> <VIcon name="chevron-right" /></button>
        <VSkeleton v-else-if="!latest" :class="ink" class="h-4 w-20" />
      </div>

      <ul v-if="latest?.data.length">
        <li v-for="g in latest.data" :key="g.roomId" class="border-b border-gold-300/10 last:border-0">
          <GameRow :game="g" compact @open="openSummary" />
        </li>
      </ul>
      <p v-else-if="failed" class="py-8 text-center text-sm text-ruby-300">Impossible de charger l'historique.</p>
      <p v-else-if="latest" class="py-8 text-center text-sm text-parchment-50/55">Aucune partie terminée pour l’instant.</p>
      <ul v-else aria-busy="true" aria-label="Chargement des dernières parties">
        <li v-for="i in LATEST" :key="i" class="flex items-center gap-3 border-b border-gold-300/10 px-1 py-2 last:border-0">
          <VSkeleton :class="ink" class="h-10 w-10 shrink-0 rounded-full" />
          <div class="flex min-w-0 flex-1 flex-col gap-1.5">
            <VSkeleton :class="ink" class="h-4 w-32 max-w-full" />
            <VSkeleton :class="ink" class="h-3 w-48 max-w-full" />
          </div>
          <VSkeleton :class="ink" class="h-5 w-12 shrink-0" />
        </li>
      </ul>

    </section>

    <AllGamesDialog :open="showAll" @close="showAll = false" @open-summary="openSummary" />
    <GameSummaryDialog :target="target" :my-id="props.myId" @close="target = null" />
  </div>
</template>
