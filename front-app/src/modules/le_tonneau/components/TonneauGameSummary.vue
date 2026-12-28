<script setup lang="ts">
/**
 * Bilan de fin de partie du « Tonneau ». Tout est calculé une seule fois par le serveur à la fin de
 * la partie (App\Games\LeTonneau\TonneauSummary) : ici, on ne fait que l'afficher, comme les
 * bilans des autres jeux (titre fourni par le HUD, pièces gagnées, récompenses, classement).
 */
import { computed, onMounted, ref } from 'vue'
import roomsApi from '@/core/api/rooms'
import { PLAYER_COLORS } from '../stores/useTonneauStore'
import { UnlockedRewards, type UnlockedInGame } from '@/rewards'
import GoldEarned from '@/components/GoldEarned.vue'
import type { GoldEarned as GoldEarnedData } from '@/core/gold'
import { setGold } from '@/composables/useAuth'
import VIcon from '@/components/VIcon.vue'

interface SummaryPlayer {
  id: string
  name: string
  rank: number | null
  isWinner: boolean
  lives: number
  eliminated: number | null
  counters: { roundsPlayed: number; blasts: number; plusOnes: number }
}
interface Summary {
  reason: string | null
  rounds: number
  startLives: number
  durationSec: number | null
  players: SummaryPlayer[]
  awards: { key: string; icon: string | null; title: string; text: string; playerIds: string[] }[]
  unlocked?: UnlockedInGame
  gold?: GoldEarnedData | null
  seats?: Record<string, number>
}

const props = defineProps<{ roomId: string; colors?: Record<string, string>; myId: string; title?: string; stopped?: boolean }>()

const summary = ref<Summary | null>(null)
const failed = ref(false)

async function load(attempt = 0) {
  try {
    const res = await roomsApi.getSummary(props.roomId)
    if (res.success) {
      summary.value = res.data as Summary
      if (summary.value.gold) setGold(summary.value.gold.balance)
      return
    }
  } catch { /* nouvel essai ci-dessous */ }
  if (attempt < 2) setTimeout(() => load(attempt + 1), 1200)
  else failed.value = true
}
onMounted(load)

function colorOf(id: string): string {
  const seat = summary.value?.seats?.[id]
  return props.colors?.[id] ?? (seat !== undefined ? PLAYER_COLORS[seat % PLAYER_COLORS.length] : undefined) ?? '#d9b977'
}
const name = (id: string) => summary.value?.players.find((p) => p.id === id)?.name ?? '?'

const ranked = computed(() =>
  [...(summary.value?.players ?? [])].sort((a, b) => (a.rank ?? 99) - (b.rank ?? 99)))

const duration = computed(() => {
  const s = summary.value?.durationSec
  if (!s) return null
  const m = Math.round(s / 60)
  return m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${String(m % 60).padStart(2, '0')}`
})
</script>

<template>
  <section class="sum" aria-label="Bilan de la partie">
    <h2 v-if="title" class="sum-title">{{ title }}</h2>
    <p v-if="stopped" class="sum-sub">Partie arrêtée par un vote des joueurs</p>
    <template v-if="summary">
      <p class="sum-meta">
        {{ summary.rounds }} manche{{ summary.rounds > 1 ? 's' : '' }}<template v-if="duration"> · {{ duration }}</template>
      </p>

      <GoldEarned :gold="summary.gold" />
      <UnlockedRewards :unlocked="summary.unlocked" />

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

      <h3 class="sum-h">Classement</h3>
      <div class="sum-table-wrap">
        <table class="sum-table">
          <thead>
            <tr>
              <th scope="col">#</th>
              <th scope="col" class="l">Joueur</th>
              <th scope="col" title="Vies restantes"><VIcon name="heart" class="inline-block" color="var(--color-ruby-500)" title="Vies restantes" /></th>
              <th scope="col" title="Explosions encaissées">Explosions</th>
              <th scope="col" title="Nombre de +1 joués">+1 joués</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="p in ranked" :key="p.id" :class="{ me: p.id === myId }">
              <td>{{ p.rank ?? '–' }}</td>
              <td class="l">
                <span class="dot" :style="{ background: colorOf(p.id) }" aria-hidden="true" />
                {{ p.name }}<span v-if="p.isWinner" class="crown"> <VIcon name="crown" title="Gagnant" color="var(--color-ember-200)" /></span>
              </td>
              <td>
                {{ p.lives }}
                <small v-if="p.eliminated">· éliminé M{{ p.eliminated }}</small>
              </td>
              <td>{{ p.counters.blasts }}</td>
              <td>{{ p.counters.plusOnes }}</td>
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
.sum-title { margin: 0 0 2px; font-size: 18px; font-weight: 800; color: var(--color-gold-200); text-align: center; }
.sum-sub { margin: 0 0 8px; font-size: 12px; text-align: center; color: color-mix(in srgb, var(--color-parchment-50) 70%, transparent); }
.sum { text-align: left; margin: 4px 0 14px; }
.sum-meta { margin: -4px 0 10px; text-align: center; font-size: 12px; color: var(--color-gold-300); }
.sum-h { margin: 14px 0 6px; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--color-gold-300); }

.sum-awards { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px; }
.award {
  display: flex; gap: 8px; align-items: flex-start; padding: 7px 9px; border-radius: 10px;
  background: color-mix(in srgb, var(--color-black) 22%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent);
}
.award.mine { border-color: color-mix(in srgb, var(--color-gold-200) 75%, transparent); background: color-mix(in srgb, var(--color-gold-200) 8%, transparent); }
.award-icon { font-size: 18px; line-height: 1.2; }
.award-body { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.award-body b { font-size: 12px; color: var(--color-gold-200); }
.award-who { font-size: 13px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.award-body small { font-size: 11px; color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent); }

.sum-table-wrap { overflow-x: auto; }
.sum-table { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; }
.sum-table th { font-size: 10px; letter-spacing: 0.08em; color: var(--color-gold-300); font-weight: 600; padding: 3px 6px; text-align: center; white-space: nowrap; }
.sum-table td { padding: 5px 6px; text-align: center; border-top: 1px solid color-mix(in srgb, var(--color-gold-500) 15%, transparent); white-space: nowrap; }
.sum-table .l { text-align: left; }
.sum-table td small { color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); font-size: 11px; }
.sum-table tr.me td { color: var(--color-gold-200); font-weight: 700; }
.dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
.crown { font-size: 12px; }

.sum-empty, .sum-loading { margin: 10px 0; text-align: center; font-size: 13px; color: var(--color-gold-300); }
.sum-loading { display: flex; justify-content: center; align-items: center; gap: 8px; }
.sum-spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid currentColor; border-right-color: transparent; animation: sum-rot 0.7s linear infinite; }
@keyframes sum-rot { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .sum-spin { animation: none; } }
</style>
