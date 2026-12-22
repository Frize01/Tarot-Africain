<script setup lang="ts">
/**
 * Tableau de la partie, façon jeux vidéo : Tab maintenu (ordinateur) ou bouton sous le rouage
 * (partout, clavier et lecteur d'écran compris). Rien d'indispensable pour jouer : les vies et les
 * annonces sont déjà autour de la table ; on y ajoute la réussite des paris et les séries.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { GameState } from '../3d/game/types'
import { useHoldTab } from '@/core/table/useHoldTab'
import VIcon from '@/components/VIcon.vue'

const props = withDefaults(defineProps<{ game: GameState; enabled?: boolean }>(), { enabled: true })

const { held } = useHoldTab(() => props.enabled)
/** ouvert au clic (bouton) : reste affiché jusqu'à un nouveau clic, Échap ou un clic à côté */
const pinned = ref(false)
const open = computed(() => props.enabled && (held.value || pinned.value))
watch(() => props.enabled, (on) => { if (!on) pinned.value = false })

function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape' && pinned.value) pinned.value = false
}

// durée de la partie (rafraîchie seulement quand le tableau est visible)
const now = ref(Date.now())
let ticker = 0
watch(open, (o) => {
  window.clearInterval(ticker)
  if (o) { now.value = Date.now(); ticker = window.setInterval(() => (now.value = Date.now()), 1000) }
})
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => { window.clearInterval(ticker); window.removeEventListener('keydown', onKey) })

const duration = computed(() => {
  if (!props.game.startedAt) return null
  const s = Math.max(0, Math.floor((now.value - props.game.startedAt) / 1000))
  const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), sec = s % 60
  const two = (n: number) => String(n).padStart(2, '0')
  return h ? `${h}:${two(m)}:${two(sec)}` : `${m}:${two(sec)}`
})

const ACTIVE = ['betting', 'playing', 'excuse']

interface Row {
  seat: number
  name: string
  color: string
  lives: number
  out: boolean
  bot: boolean
  me: boolean
  turn: boolean
  bet: number | null
  tricks: number
  hits: number
  played: number
  streak: number
}

const rows = computed<Row[]>(() => {
  const g = props.game
  const list = g.players.map((p, seat): Row => {
    const mine = g.history.map((round) => round.find((r) => r.player === seat)).filter((r) => !!r)
    const hits = mine.filter((r) => r.bet === r.tricks).length
    let streak = 0
    for (let k = mine.length - 1; k >= 0 && mine[k]!.bet === mine[k]!.tricks; k--) streak++
    return {
      seat,
      name: p.name,
      color: p.color,
      lives: p.lives,
      out: p.eliminated,
      bot: !!(p.isBot || p.away || p.abandoned),
      me: seat === (g.self ?? g.me),
      turn: !p.eliminated && ACTIVE.includes(g.phase)
        && (g.simultaneous && g.phase === 'playing' ? false : g.current === seat),
      bet: p.eliminated ? null : p.bet,
      tricks: p.tricks,
      hits,
      played: mine.length,
      streak,
    }
  })
  // comme un classement : en vie d'abord, puis le plus de vies, puis les paris réussis
  return list.sort((a, b) => Number(a.out) - Number(b.out) || b.lives - a.lives || b.hits - a.hits || a.seat - b.seat)
})

const pct = (r: Row) => (r.played ? Math.round((r.hits / r.played) * 100) : null)
/** plis faits / pari : en avance (pari tenu jusqu'ici), atteint, ou dépassé */
const betState = (r: Row) => (r.bet === null ? '' : r.tricks === r.bet ? 'ok' : r.tricks > r.bet ? 'over' : '')
</script>

<template>
  <button
    v-if="enabled" type="button" class="sb-btn" :class="{ on: open }"
    :aria-expanded="open" aria-controls="tarot-scoreboard" title="Tableau de la partie (maintenir Tab)"
    aria-label="Tableau de la partie" @click="pinned = !pinned"
  >
    <VIcon name="scoreboard" />
  </button>

  <Transition name="sb">
    <div v-if="open" class="sb-veil" :class="{ pinned }" @click.self="pinned = false">
      <section id="tarot-scoreboard" class="sb" role="dialog" aria-labelledby="sb-title">
        <header class="sb-head">
          <h2 id="sb-title" class="sb-title">Tableau de la partie</h2>
          <button v-if="pinned" type="button" class="sb-close" aria-label="Fermer le tableau" @click="pinned = false">
            <VIcon name="close" />
          </button>
          <kbd v-else class="sb-kbd" aria-hidden="true">Tab</kbd>
        </header>

        <ul class="sb-facts">
          <li>Manche <b>{{ game.round }}</b></li>
          <li><b>{{ game.cardsPerRound || '—' }}</b> carte{{ game.cardsPerRound > 1 ? 's' : '' }}</li>
          <li v-if="duration"><VIcon name="timer" aria-hidden="true" /> <b>{{ duration }}</b></li>
          <li><VIcon name="heart" aria-hidden="true" class="sb-heart" /> <b>{{ game.maxLives }}</b> au départ</li>
          <li v-if="game.simultaneous">Cartes simultanées</li>
        </ul>

        <div class="sb-scroll">
          <table class="sb-table">
            <thead>
              <tr>
                <th scope="col" class="sb-name-col">Joueur</th>
                <th scope="col">Vies</th>
                <th scope="col"><span class="sb-wide">Plis / pari</span><span class="sb-narrow">Plis</span></th>
                <th scope="col"><span class="sb-wide">Paris réussis</span><span class="sb-narrow">Paris</span></th>
                <th scope="col">Série</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in rows" :key="r.seat" :class="{ me: r.me, out: r.out }">
                <th scope="row" class="sb-name-col">
                  <span class="sb-who">
                    <span class="sb-dot" :style="{ background: r.color }" />
                    <span class="sb-name">{{ r.name }}</span>
                    <small v-if="r.me" class="sb-you">toi</small>
                    <VIcon v-if="r.bot && !r.out" name="robot" class="sb-ico" title="Joué par l'IA" />
                    <span v-if="r.turn" class="sb-turn" title="C'est à son tour" />
                  </span>
                </th>
                <td>
                  <span v-if="r.out" class="sb-out">éliminé</span>
                  <span v-else class="sb-lives"><b>{{ r.lives }}</b><VIcon name="heart" class="sb-heart" aria-hidden="true" /></span>
                </td>
                <td>
                  <span v-if="r.bet === null" class="sb-muted">—</span>
                  <span v-else :class="betState(r)">{{ r.tricks }} / {{ r.bet }}</span>
                </td>
                <td>
                  <span v-if="!r.played" class="sb-muted">—</span>
                  <template v-else>
                    {{ r.hits }}/{{ r.played }}<small class="sb-pct sb-wide"> · {{ pct(r) }} %</small>
                  </template>
                </td>
                <td>
                  <span v-if="r.streak >= 2" class="sb-streak"><VIcon name="star" aria-hidden="true" />{{ r.streak }}</span>
                  <span v-else class="sb-muted">{{ r.streak || '—' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="sb-foot">Série : paris réussis d'affilée, jusqu'à la dernière manche.</p>
      </section>
    </div>
  </Transition>
</template>

<style scoped>
/* ---------- bouton, sous le rouage (GameSettings) ---------- */
.sb-btn {
  position: fixed; z-index: 59;
  top: calc(max(12px, env(safe-area-inset-top)) + 50px); left: max(12px, env(safe-area-inset-left));
  display: grid; place-items: center;
  width: 42px; height: 42px; padding: 0;
  border: none; border-radius: 999px;
  background: color-mix(in srgb, var(--color-ink-975) 60%, transparent);
  color: var(--color-white); cursor: pointer;
  backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
  transition: background .2s, color .2s;
}
.sb-btn:hover { background: color-mix(in srgb, var(--color-ink-975) 85%, transparent); }
.sb-btn.on { color: var(--color-gold-200); background: color-mix(in srgb, var(--color-ink-975) 85%, transparent); }
.sb-btn :deep(svg) { width: 21px; height: 21px; }
.sb-btn:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }

/* ---------- voile : la table s'assombrit légèrement ---------- */
.sb-veil {
  position: fixed; inset: 0; z-index: 58;
  display: grid; place-items: center; padding: 16px;
  background: color-mix(in srgb, var(--color-ink-975) 45%, transparent);
  pointer-events: none; /* Tab maintenu : on ne bloque rien */
  font-family: 'Poppins', system-ui, sans-serif;
}
.sb-veil.pinned { pointer-events: auto; }
.sb-enter-active, .sb-leave-active { transition: opacity .08s linear; }
.sb-enter-from, .sb-leave-to { opacity: 0; }

.sb {
  pointer-events: auto;
  width: min(100%, 640px); max-height: min(86vh, 620px);
  display: flex; flex-direction: column;
  padding: 14px 16px 12px;
  color: var(--color-parchment-100);
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ink-700) 94%, transparent), color-mix(in srgb, var(--color-ink-900) 96%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 14px;
  box-shadow: 0 14px 40px color-mix(in srgb, var(--color-black) 55%, transparent);
  container-type: inline-size;
}

.sb-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.sb-title { margin: 0; font-size: 13px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: var(--color-gold-200); }
.sb-kbd {
  padding: 2px 8px; border-radius: 6px; font: 700 11px/1.4 'Poppins', system-ui, sans-serif;
  color: var(--color-gold-200); border: 1px solid color-mix(in srgb, var(--color-gold-500) 60%, transparent);
  box-shadow: 0 2px 0 color-mix(in srgb, var(--color-black) 45%, transparent);
}
.sb-close {
  display: grid; place-items: center; width: 32px; height: 32px; padding: 0;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent); border-radius: 999px;
  background: transparent; color: var(--color-parchment-100); cursor: pointer;
}
.sb-close :deep(svg) { width: 16px; height: 16px; }
.sb-close:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }

.sb-facts { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0 12px; padding: 0; list-style: none; }
.sb-facts li {
  display: inline-flex; align-items: center; gap: 4px;
  padding: 3px 10px; border-radius: 999px; font-size: 12px;
  color: var(--color-parchment-200);
  background: color-mix(in srgb, var(--color-black) 25%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 22%, transparent);
}
.sb-facts b { color: var(--color-parchment-50); }
.sb-facts :deep(svg) { width: 13px; height: 13px; }

.sb-scroll { overflow-y: auto; min-height: 0; }
.sb-table { width: 100%; border-collapse: separate; border-spacing: 0 4px; font-size: 14px; }
.sb-table thead th {
  padding: 0 8px 2px; font-size: 10px; font-weight: 600; letter-spacing: .08em; text-transform: uppercase;
  color: var(--color-gold-300); text-align: center; white-space: nowrap;
}
.sb-table td, .sb-table tbody th {
  padding: 8px; text-align: center; font-variant-numeric: tabular-nums;
  background: color-mix(in srgb, var(--color-black) 22%, transparent);
}
.sb-table tbody th { font-weight: 600; }
.sb-table .sb-name-col { text-align: left; }
.sb-table tbody tr > :first-child { border-radius: 10px 0 0 10px; }
.sb-table tbody tr > :last-child { border-radius: 0 10px 10px 0; }
.sb-table tr.me > * { background: color-mix(in srgb, var(--color-gold-200) 10%, transparent); }
.sb-table tr.me > * {
  --me-line: color-mix(in srgb, var(--color-gold-300) 45%, transparent);
  box-shadow: inset 0 1px 0 var(--me-line), inset 0 -1px 0 var(--me-line);
}
.sb-table tr.me > :first-child { box-shadow: inset 1px 0 0 var(--me-line), inset 0 1px 0 var(--me-line), inset 0 -1px 0 var(--me-line); }
.sb-table tr.me > :last-child { box-shadow: inset -1px 0 0 var(--me-line), inset 0 1px 0 var(--me-line), inset 0 -1px 0 var(--me-line); }
.sb-table tr.out { opacity: .55; }

.sb-who { display: flex; align-items: center; gap: 7px; min-width: 0; }
.sb-dot { flex: none; width: 10px; height: 10px; border-radius: 50%; }
.sb-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 16ch; }
.sb-you { font-size: 11px; font-weight: 500; color: var(--color-gold-300); }
.sb-ico { width: 15px; height: 15px; opacity: .8; }
.sb-turn {
  flex: none; width: 8px; height: 8px; border-radius: 50%;
  background: var(--color-gold-300); box-shadow: 0 0 0 3px color-mix(in srgb, var(--color-gold-300) 25%, transparent);
}

.sb-lives { display: inline-flex; align-items: center; gap: 4px; }
.sb-lives b { font-size: 16px; }
.sb-heart { width: 14px; height: 14px; color: var(--color-ruby-500); }
.sb-out { font-size: 12px; color: var(--color-parchment-300); }
.sb-muted { color: color-mix(in srgb, var(--color-parchment-100) 40%, transparent); }
.ok { color: var(--color-jade-300); font-weight: 700; }
.over { color: var(--color-ruby-300); font-weight: 700; }
.sb-pct { color: var(--color-parchment-300); }
.sb-streak { display: inline-flex; align-items: center; gap: 3px; color: var(--color-gold-200); font-weight: 700; }
.sb-streak :deep(svg) { width: 14px; height: 14px; }
.sb-foot { margin: 8px 2px 0; font-size: 11px; color: var(--color-parchment-300); }

.sb-narrow { display: none; }
@container (max-width: 430px) {
  .sb-wide { display: none; }
  .sb-narrow { display: inline; }
  .sb-table { font-size: 13px; }
  .sb-table td, .sb-table tbody th { padding: 7px 5px; }
  .sb-name { max-width: 9ch; }
  .sb-you { display: none; }
}

@media (max-width: 820px) {
  .sb-btn { top: calc(max(12px, env(safe-area-inset-top)) + 44px); width: 36px; height: 36px; }
  .sb-btn :deep(svg) { width: 18px; height: 18px; }
}
</style>
