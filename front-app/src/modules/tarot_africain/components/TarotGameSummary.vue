<script setup lang="ts">
/**
 * Bilan de fin de partie du Tarot Africain : gains, haut-faits, courbes des vies, statistiques.
 * Écran large (le bilan fait au moins 860 px) : deux colonnes, titre / gains / haut-faits à gauche, courbe et
 * statistiques à droite. Écran étroit : une colonne, la pièce dans le coin. Les succès débloqués s'annoncent
 * chacun dans une popup par-dessus (AchievementUnlockedPopups).
 * Tout est calculé une seule fois par le serveur à la fin de la partie (App\Games\TarotAfricain\TarotSummary) :
 * ici, on ne fait que l'afficher.
 */
import { computed, onMounted, ref, watch } from 'vue'
import ChartFullscreen from '@/core/charts/ChartFullscreen.vue'
import roomsApi from '@/core/api/rooms'
import LineChart, { type LineSeries } from '@/core/charts/LineChart.vue'
import { PLAYER_COLORS } from '../stores/useGameStore'
import { AchievementUnlockedPopups } from '@/rewards'
import GoldEarned from '@/components/GoldEarned.vue'
import { setGold } from '@/composables/useAuth'
import VIcon from '@/components/VIcon.vue'
import type { Summary } from '../summary'
import { awardIcon } from '../awards'
import AwardTiles from './AwardTiles.vue'
import LivesRows from './LivesRows.vue'

const props = defineProps<{
  roomId: string
  /** couleurs des joueurs à la table (par id utilisateur) ; à défaut, d'après leur place */
  colors?: Record<string, string>
  myId: string
  /** bilan fourni tel quel, sans appel au serveur (banc d'essai /dev/3d?bilan) */
  preview?: Summary
  /** titre de la popup de fin (« Victoire ! », « Awa gagne la partie ») : en tête de la 1re colonne */
  title?: string
  /** partie arrêtée par un vote */
  stopped?: boolean
}>()

const summary = ref<Summary | null>(null)
/** écran étroit : courbe des vies ouverte en plein écran */
const chartOpen = ref(false)
/** popup des succès ouverte : les courbes attendent qu'on la ferme pour s'animer */
const celebrating = ref(false)
watch(() => summary.value?.unlocked?.achievements?.length ?? 0, (n) => { celebrating.value = n > 0 }, { immediate: true })
const failed = ref(false)

async function load(attempt = 0) {
  try {
    const res = await roomsApi.getSummary(props.roomId)
    if (res.success) {
      summary.value = res.data as Summary
      // solde à jour tout de suite dans la navbar
      if (summary.value.gold) setGold(summary.value.gold.balance)
      return
    }
  } catch { /* nouvel essai ci-dessous */ }
  // le bilan est enregistré juste avant l'annonce de fin : un 2e essai suffit en cas de course
  if (attempt < 2) setTimeout(() => load(attempt + 1), 1200)
  else failed.value = true
}
onMounted(() => {
  if (props.preview) summary.value = props.preview
  else void load()
})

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
  <section class="sum-wrap" aria-label="Bilan de la partie">
    <div class="sum-grid">
      <header class="sum-head">
        <h2 v-if="title" class="sum-title">{{ title }}</h2>
        <p v-if="stopped" class="sum-sub">Partie arrêtée par un vote des joueurs</p>
        <p v-if="summary" class="sum-meta">
          {{ summary.rounds }} manche{{ summary.rounds > 1 ? 's' : '' }}<template v-if="duration"> · {{ duration }}</template>
        </p>
      </header>

      <div v-if="summary" class="sum">
        <div class="sum-side">
          <!-- mes pièces d'or : à plat sur écran large, pièce dans le coin sinon -->
          <template v-if="summary.gold">
            <h3 class="sum-h wide-only">Gains</h3>
            <GoldEarned :gold="summary.gold" variant="panel" class="wide-only" />
            <GoldEarned :gold="summary.gold" variant="corner" class="narrow-only" />
          </template>

          <template v-if="summary.awards.length">
            <h3 class="sum-h">Haut-faits</h3>
            <!-- écran large : cartes détaillées ; écran étroit : tuiles, détail au clic -->
            <ul class="sum-awards wide-only">
              <li v-for="a in summary.awards" :key="a.key" class="award" :class="{ mine: a.playerIds.includes(myId) }">
                <span class="award-icon" aria-hidden="true">
                  <VIcon v-if="awardIcon(a.key)" :name="awardIcon(a.key)!" />
                  <template v-else>{{ a.icon ?? '★' }}</template>
                </span>
                <span class="award-body">
                  <b>{{ a.title }}</b>
                  <span class="award-who">{{ a.playerIds.map(name).join(', ') }}</span>
                  <small>{{ a.text }}</small>
                </span>
              </li>
            </ul>
            <AwardTiles :awards="summary.awards" :my-id="myId" :name-of="name" class="narrow-only" />
          </template>
        </div>

        <div class="sum-main">
          <h3 class="sum-h">Vies au fil des manches</h3>
          <!-- écran large : les courbes ; écran étroit : une ligne par joueur, les courbes en plein écran sur demande -->
          <LineChart
            class="wide-only" :paused="celebrating"
            :columns="summary.columns.map((c) => c.label)" :series="series" :y-max="summary.startLives"
            unit=" " unit-icon="heart" label="Vies de chaque joueur au fil des manches"
          />
          <div class="narrow-only">
            <LivesRows
              :players="summary.players" :columns="summary.columns" :start-lives="summary.startLives" :color-of="colorOf" :my-id="myId" :paused="celebrating"
            />
            <button type="button" class="sum-more" @click="chartOpen = true">
              Voir le graphique détaillé <VIcon name="arrow-right" aria-hidden="true" />
            </button>
          </div>
          <ChartFullscreen v-slot="{ height }" :open="chartOpen" title="Vies au fil des manches" @close="chartOpen = false">
            <LineChart
              :columns="summary.columns.map((c) => c.label)" :series="series" :y-max="summary.startLives"
              unit=" " unit-icon="heart" label="Vies de chaque joueur au fil des manches"
              :height="height" :min-col-width="34"
            />
          </ChartFullscreen>

          <h3 class="sum-h">Statistiques</h3>
          <div class="sum-table-wrap">
            <table class="sum-table">
              <thead>
                <tr>
                  <th scope="col">#</th>
                  <th scope="col" class="l">Joueur</th>
                  <th scope="col" title="Vies restantes"><VIcon name="heart" class="inline-block" color="var(--color-ruby-500)" title="Vies restantes" /></th>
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
                    {{ p.name }}<span v-if="p.isWinner" class="crown" > <VIcon name="crown" title="Gagnant" color="var(--color-ember-200)" /></span>
                  </td>
                  <td>{{ p.final }}</td>
                  <td>{{ p.stats.perfectRounds }}/{{ p.stats.roundsPlayed }} <small>({{ p.stats.accuracy }} %)</small></td>
                  <td>{{ p.stats.tricksWon }}</td>
                  <td>{{ p.stats.biggestLoss ? `−${p.stats.biggestLoss}` : '0' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- succès débloqués pendant la partie : une popup chacun, par-dessus le bilan -->
        <AchievementUnlockedPopups :achievements="summary.unlocked?.achievements" @close="celebrating = false" />
      </div>

      <p v-else-if="failed" class="sum-empty">Le bilan de la partie n'est pas disponible.</p>
      <div v-else class="sum-loading" aria-busy="true">
        <span class="sum-spin" aria-hidden="true" /> Calcul du bilan…
      </div>
    </div>
  </section>
</template>

<style scoped>
/* conteneur : la mise en page suit la largeur du bilan (et non de l'écran) ; repère de la pièce en coin */
.sum-wrap { container-type: inline-size; position: relative; text-align: left; margin: 0 0 14px; }

/* en-tête : titre et durée ; assez haut pour la pièce posée dans le coin (écran étroit) */
.sum-head { min-height: 54px; padding: 2px 64px 0; text-align: center; }
.sum-title { margin: 0 0 2px; font-size: 18px; font-weight: 800; color: var(--color-gold-200); }
.sum-sub { margin: 0; font-size: 12px; color: var(--color-gold-300); }
.sum-meta { margin: 0; font-size: 12px; color: var(--color-gold-300); }
.sum-h { margin: 14px 0 6px; font-size: 11px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--color-gold-300); }

.sum-wrap .wide-only { display: none; }

/* écran large : deux colonnes (titre, gains et haut-faits | courbe et statistiques) */
@container (min-width: 860px) {
  .sum-grid { display: grid; grid-template-columns: minmax(0, 0.85fr) minmax(0, 1.15fr); grid-template-rows: auto 1fr; column-gap: 24px; }
  .sum-head {
    grid-column: 1; grid-row: 1; min-height: 0; padding: 8px 12px; align-self: start;
    border-radius: 10px; background: color-mix(in srgb, var(--color-black) 22%, transparent);
  }
  .sum { display: contents; }
  .sum-side { grid-column: 1; grid-row: 2; }
  .sum-main { grid-column: 2; grid-row: 1 / span 2; }
  .sum-main > .sum-h:first-child { margin-top: 0; }
  .sum-awards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .sum-wrap .wide-only { display: block; }
  .sum-wrap .sum-awards.wide-only { display: grid; }
  .sum-wrap .is-panel.wide-only { display: flex; }
  .sum-wrap .narrow-only { display: none; }
}

.sum-awards { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 6px; }
.award {
  display: flex; gap: 8px; align-items: flex-start; padding: 7px 9px; border-radius: 10px;
  background: color-mix(in srgb, var(--color-black) 22%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent);
}
.award.mine { border-color: color-mix(in srgb, var(--color-gold-200) 75%, transparent); background: color-mix(in srgb, var(--color-gold-200) 8%, transparent); }
.award-icon { display: grid; place-items: center; flex-shrink: 0; width: 22px; height: 22px; font-size: 18px; line-height: 1; color: var(--color-gold-300); }
.award-icon svg { width: 20px; height: 20px; }
.award.mine .award-icon { color: var(--color-gold-100); filter: drop-shadow(0 0 4px color-mix(in srgb, var(--color-gold-300) 55%, transparent)); }
.award-body { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.award-body b { font-size: 12px; color: var(--color-gold-200); }
.award-who { font-size: 13px; font-weight: 700; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.award-body small { font-size: 11px; color: color-mix(in srgb, var(--color-parchment-50) 65%, transparent); }

.sum-more {
  display: flex; align-items: center; justify-content: center; gap: 6px; width: 100%; margin-top: 6px; padding: 7px 10px;
  border-radius: 8px; cursor: pointer; font-size: 12px; font-weight: 700; color: var(--color-gold-200);
  background: color-mix(in srgb, var(--color-black) 18%, transparent);
  border: 1px dashed color-mix(in srgb, var(--color-gold-500) 45%, transparent);
}
.sum-more:hover { background: color-mix(in srgb, var(--color-gold-500) 12%, transparent); }
.sum-more:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }

.sum-table-wrap { overflow-x: auto; }
.sum-table { width: 100%; border-collapse: collapse; font-size: 13px; font-variant-numeric: tabular-nums; }
.sum-table th { font-size: 10px; letter-spacing: 0.08em; color: var(--color-gold-300); font-weight: 600; padding: 3px 6px; text-align: center; white-space: nowrap; }
.sum-table td { padding: 5px 6px; text-align: center; border-top: 1px solid color-mix(in srgb, var(--color-gold-500) 15%, transparent); white-space: nowrap; }
.sum-table .l { text-align: left; }
.sum-table td small { color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); font-size: 11px; }
.sum-table tr.me td { color: var(--color-gold-200); font-weight: 700; }
.dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin-right: 5px; }
.crown { font-size: 12px; }

.sum-empty, .sum-loading { grid-column: 1 / -1; margin: 10px 0; text-align: center; font-size: 13px; color: var(--color-gold-300); }
.sum-loading { display: flex; justify-content: center; align-items: center; gap: 8px; }
.sum-spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid currentColor; border-right-color: transparent; animation: sum-rot 0.7s linear infinite; }
@keyframes sum-rot { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { .sum-spin { animation: none; } }
</style>
