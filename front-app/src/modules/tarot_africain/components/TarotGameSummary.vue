<script setup lang="ts">
/**
 * Bilan de fin de partie du Tarot Africain : courbes des vies, distinctions, statistiques.
 * Tout est calculé une seule fois par le serveur à la fin de la partie (App\Games\TarotAfricain\TarotSummary) :
 * ici, on ne fait que l'afficher.
 */
import { computed, onMounted, ref } from 'vue'
import roomsApi from '@/core/api/rooms'
import LineChart, { type LineSeries } from '@/core/charts/LineChart.vue'
import { PLAYER_COLORS } from '../stores/useGameStore'

interface SummaryPlayer {
  id: string
  name: string
  rank: number | null
  isWinner: boolean
  final: number
  lives: number[]
  stats: {
    roundsPlayed: number; perfectRounds: number; accuracy: number; livesLost: number; biggestLoss: number
    bestPerfectStreak: number; tricksWon: number; announced: number; zeroBids: number; zeroBidsMade: number
  }
}
interface Summary {
  reason: string | null
  rounds: number
  startLives: number
  durationSec: number | null
  columns: { label: string; cards: number | null }[]
  players: SummaryPlayer[]
  awards: { key: string; icon: string | null; title: string; text: string; playerIds: string[] }[]
  /** succès obtenus par moi pendant cette partie (title = titre débloqué) */
  unlocked?: { code: string; label: string; description: string; icon: string | null; title: string | null }[]
  /** place de chaque joueur à la table (couleur quand le bilan est revu depuis l'historique) */
  seats?: Record<string, number>
}


const props = defineProps<{
  roomId: string
  /** couleurs des joueurs à la table (par id utilisateur) ; à défaut, d'après leur place */
  colors?: Record<string, string>
  myId: string
}>()

const summary = ref<Summary | null>(null)
const failed = ref(false)

async function load(attempt = 0) {
  try {
    const res = await roomsApi.getSummary(props.roomId)
    if (res.success) { summary.value = res.data as Summary; return }
  } catch { /* nouvel essai ci-dessous */ }
  // le bilan est enregistré juste avant l'annonce de fin : un 2e essai suffit en cas de course
  if (attempt < 2) setTimeout(() => load(attempt + 1), 1200)
  else failed.value = true
}
onMounted(load)

function colorOf(id: string): string {
  const seat = summary.value?.seats?.[id]
  return props.colors?.[id] ?? (seat !== undefined ? PLAYER_COLORS[seat % PLAYER_COLORS.length] : undefined) ?? '#d9b977'
}

const name = (id: string) => summary.value?.players.find((p) => p.id === id)?.name ?? '?'

const series = computed<LineSeries[]>(() => (summary.value?.players ?? []).map((p) => ({
  id: p.id,
  name: p.name,
  color: colorOf(p.id),
  values: p.lives,
  highlight: p.id === props.myId,
})))

const duration = computed(() => {
  const s = summary.value?.durationSec
  if (!s) return null
  const m = Math.round(s / 60)
  return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`
})

</script>

<template>
  <section class="sum" aria-label="Bilan de la partie">
    <template v-if="summary">
      <p class="sum-meta">
        {{ summary.rounds }} manche{{ summary.rounds > 1 ? 's' : '' }}<template v-if="duration"> · {{ duration }}</template>
      </p>

      <!-- mes succès débloqués pendant cette partie -->
      <div v-if="summary.unlocked?.length" class="sum-unlocked" role="status">
        <h3 class="sum-h">Succès débloqué{{ summary.unlocked.length > 1 ? 's' : '' }} !</h3>
        <ul>
          <li v-for="(u, k) in summary.unlocked" :key="u.code" class="unlock" :style="{ '--d': `${k * 160 + 200}ms` }">
            <span class="unlock-icon" aria-hidden="true">{{ u.icon ?? '★' }}</span>
            <span class="award-body">
              <b>{{ u.label }}</b>
              <small>{{ u.description }}</small>
              <small v-if="u.title" class="unlock-title">Nouveau titre : « {{ u.title }} »</small>
            </span>
          </li>
        </ul>
      </div>

      <ul v-if="summary.awards.length" class="sum-awards">
        <li v-for="a in summary.awards" :key="a.key" class="award" :class="{ mine: a.playerIds.includes(myId) }">
          <span class="award-icon" aria-hidden="true">{{ a.icon ?? '★' }}</span>
          <span class="award-body">
            <b>{{ a.title }}</b>
            <span class="award-who">{{ a.playerIds.map(name).join(', ') }}</span>
            <small>{{ a.text }}</small>
          </span>
        </li>
      </ul>

      <h3 class="sum-h">Vies au fil des manches</h3>
      <LineChart
        :columns="summary.columns.map((c) => c.label)" :series="series" :y-max="summary.startLives"
        unit=" ♥" label="Vies de chaque joueur au fil des manches"
      />

      <h3 class="sum-h">Statistiques</h3>
      <div class="sum-table-wrap">
        <table class="sum-table">
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col" class="l">Joueur</th>
              <th scope="col" title="Vies restantes">♥</th>
              <th scope="col" title="Manches terminées sans perdre de vie">Parfaites</th>
              <th scope="col" title="Plis remportés">Plis</th>
              <th scope="col" title="Vies perdues en une seule manche (pire manche)">Pire</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in summary.players" :key="p.id" :class="{ me: p.id === myId }">
              <td>{{ p.rank ?? '–' }}</td>
              <td class="l">
                <span class="dot" :style="{ background: colorOf(p.id) }" aria-hidden="true" />
                {{ p.name }}<span v-if="p.isWinner" class="crown" title="Gagnant"> 👑</span>
              </td>
              <td>{{ p.final }}</td>
              <td>{{ p.stats.perfectRounds }}/{{ p.stats.roundsPlayed }} <small>({{ p.stats.accuracy }} %)</small></td>
              <td>{{ p.stats.tricksWon }}</td>
              <td>{{ p.stats.biggestLoss ? `−${p.stats.biggestLoss}` : '0' }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <p v-else-if="failed" class="sum-empty">Le bilan de la partie n'est pas disponible.</p>
    <div v-else class="sum-loading" aria-busy="true">
      <span class="sum-spin" aria-hidden="true" /> Calcul du bilan…
    </div>
  </section>
</template>

<style scoped>
.sum { text-align: left; margin: 4px 0 14px; }
.sum-meta { margin: -4px 0 10px; text-align: center; font-size: 12px; color: #d9b977; }
.sum-h { margin: 14px 0 6px; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: #d9b977; }

.sum-awards { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px; }
.award {
  display: flex; gap: 8px; align-items: flex-start; padding: 7px 9px; border-radius: 10px;
  background: rgba(0, 0, 0, 0.22); border: 1px solid rgba(212, 169, 78, 0.25);
}
.award.mine { border-color: rgba(240, 207, 122, 0.75); background: rgba(240, 207, 122, 0.08); }
.award-icon { font-size: 18px; line-height: 1.2; }
.award-body { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.award-body b { font-size: 12px; color: #f0cf7a; }
.award-who { font-size: 13px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.award-body small { font-size: 11px; color: rgba(255, 244, 220, 0.65); }

.sum-unlocked { margin-bottom: 12px; }
.sum-unlocked .sum-h { margin-top: 0; color: #f0cf7a; }
.sum-unlocked ul { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.unlock {
  display: flex; gap: 10px; align-items: center; padding: 8px 10px; border-radius: 10px;
  background: linear-gradient(90deg, rgba(240, 207, 122, 0.22), rgba(240, 207, 122, 0.05));
  border: 1px solid rgba(240, 207, 122, 0.8);
  animation: unlock-in 0.5s cubic-bezier(0.2, 1.4, 0.4, 1) both; animation-delay: var(--d);
}
.unlock-icon { font-size: 24px; line-height: 1; }
.unlock-title { color: #f0cf7a !important; font-style: italic; }
@keyframes unlock-in { from { opacity: 0; transform: scale(0.85) translateY(6px); } }
@media (prefers-reduced-motion: reduce) { .unlock { animation: none; } }

.sum-table-wrap { overflow-x: auto; }
.sum-table { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; }
.sum-table th { font-size: 10px; letter-spacing: 0.08em; color: #d9b977; font-weight: 600; padding: 3px 6px; text-align: center; white-space: nowrap; }
.sum-table td { padding: 5px 6px; text-align: center; border-top: 1px solid rgba(212, 169, 78, 0.15); white-space: nowrap; }
.sum-table .l { text-align: left; }
.sum-table td small { color: rgba(255, 244, 220, 0.55); font-size: 11px; }
.sum-table tr.me td { color: #f0cf7a; font-weight: 700; }
.dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
.crown { font-size: 12px; }

.sum-empty, .sum-loading { margin: 10px 0; text-align: center; font-size: 13px; color: #d9b977; }
.sum-loading { display: flex; justify-content: center; align-items: center; gap: 8px; }
.sum-spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid currentColor; border-right-color: transparent; animation: sum-rot 0.7s linear infinite; }
@keyframes sum-rot { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .sum-spin { animation: none; } }
</style>
