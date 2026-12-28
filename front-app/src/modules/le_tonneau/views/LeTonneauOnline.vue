<script setup lang="ts">
/**
 * « Le Tonneau » — écran de partie multijoueur (piloté serveur), sur le modèle du Tarot et du
 * Dernier Verre : table 2D (TonneauTable2D) ou 3D (TonneauTable3D) selon la préférence, HUD commun
 * (TarotHud : bandeau du tour, minuteur, barre du joueur, fin de partie + bilan). Chaque manche : le tonneau apparaît devant un joueur, chacun choisit en
 * secret 0 ou +1, puis la révélation (event KegExploded) montre les choix, fait rouler le tonneau
 * place par place vers la gauche (`reveal.path`) et le fait exploser devant la cible.
 * Le serveur enchaîne tout seul la manche suivante après la révélation.
 */
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { defineAsyncComponent, reactive, watchEffect } from 'vue'
import TarotHud from '@/modules/tarot_africain/3d/components/TarotHud.vue'
import type { GameState } from '@/modules/tarot_africain/3d/game/types'
import TonneauTable2D from '../components/TonneauTable2D.vue'
import TonneauGameSummary from '../components/TonneauGameSummary.vue'
import VLoader from '@/components/VLoader.vue'
import GameSettings from '@/core/table/GameSettings.vue'
import VotePopup from '@/core/table/VotePopup.vue'
import PauseOverlay from '@/core/table/PauseOverlay.vue'
import type { TableFact, TablePlayer } from '@/core/table/types'
import { useTableVote } from '@/core/table/useTableVote'
import { useRematch } from '@/core/table/useRematch'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { useActiveGame } from '@/stores/useActiveGame'
import roomsApi from '@/core/api/rooms'
import appApi from '@/api/appApi'
import { usePlayerSettings, vibrate } from '@/core/settings/usePlayerSettings'
import { useViewPreference } from '@/composables/useViewPreference'
import { useLookSync } from '@/core/three/useLookSync'
import { preloadSfx, seatPan, sfx } from '@/core/audio/sfx'
import { startAmbiance, stopAmbiance } from '@/core/audio/ambiance'
import { useTonneauStore } from '../stores/useTonneauStore'
import leTonneau from '../index'

// 3D chargée seulement si on l'utilise : un joueur en 2D ne télécharge pas three.js
const TonneauTable3D = defineAsyncComponent(() => import('../three/TonneauTable3D.vue'))

const route = useRoute()
const router = useRouter()
const toast = useToast()
const roomCode = route.params.gameId as string
const store = useTonneauStore()
const lobby = useLobbyStore()
const activeGame = useActiveGame()
const sameId = (a: unknown, b: unknown) => String(a) === String(b)
const settings = usePlayerSettings()
const { mode } = useViewPreference()
// regard des joueurs partagé en 3D (comme au Tarot)
const lookSync = useLookSync({
  roomId: () => lobby.roomId,
  myId: () => lobby.myId,
  playerIdAt: (seat) => store.players[seat]?.id,
})
watch(mode, (m) => lookSync.setActive(m === '3d'), { immediate: true })

/* ---------- Horloge locale (compte à rebours, animation) ---------- */
const now = ref(Date.now())
let clock: ReturnType<typeof setInterval> | undefined

/* ---------- Places autour de la table ---------- */
const players = computed(() => store.players)
const n = computed(() => players.value.length)
const meSeat = computed(() => Math.max(0, players.value.findIndex((p) => sameId(p.id, lobby.myId))))
const me = computed(() => players.value[meSeat.value])
const seatOf = (id: string) => players.value.findIndex((p) => sameId(p.id, id))
/** angle du siège en degrés (90 = moi, +360/n = joueur suivant, à ma gauche : sens du tonneau) */
const seatAngle = (seat: number) => 90 + (360 * ((seat - meSeat.value + n.value) % n.value)) / Math.max(1, n.value)

/* ---------- Tonneau : angle animé (déroulé, en degrés) ---------- */
const kegAngle = ref(90)
let raf = 0
function animateKegTo(target: number, ms: number) {
  cancelAnimationFrame(raf)
  const from = kegAngle.value
  const t0 = performance.now()
  const step = (t: number) => {
    const k = Math.min(1, (t - t0) / ms)
    const e = k < 0.5 ? 2 * k * k : 1 - Math.pow(-2 * k + 2, 2) / 2
    kegAngle.value = from + (target - from) * e
    if (k < 1) raf = requestAnimationFrame(step)
  }
  raf = requestAnimationFrame(step)
}
/** place le tonneau devant un joueur, sans animation */
function placeKeg(id: string) {
  cancelAnimationFrame(raf)
  const s = seatOf(id)
  if (s >= 0) kegAngle.value = seatAngle(s)
}

/* ---------- Révélation (chorégraphie locale calée sur receivedAt et les durées du serveur) ----------
 * 1) calcul : le choix de chaque joueur s'affiche l'un après l'autre, en partant de celui qui a le
 *    tonneau, puis le total (« = +2 ») ; 2) le tonneau roule place par place ; 3) il explose. */
const CALC_START_MS = 300
const revealStep = ref(0)      // places déjà parcourues
const calcShown = ref(0)       // choix déjà affichés dans le calcul
const calcTotal = ref(false)   // total affiché
const exploded = ref(false)
let timers: ReturnType<typeof setTimeout>[] = []
function clearTimers() { timers.forEach(clearTimeout); timers = [] }

/** joueurs du calcul, dans le sens du tonneau à partir de celui qui l'a */
const calcOrder = computed(() => {
  const r = store.reveal
  if (!r) return []
  const ids = Object.keys(r.choices)
  const n0 = players.value.length
  const from = seatOf(r.startId)
  return players.value
    .map((p, i) => ({ p, k: (i - from + n0) % n0 }))
    .filter(({ p }) => ids.includes(p.id))
    .sort((a, b) => a.k - b.k)
    .map(({ p }) => ({ id: p.id, name: sameId(p.id, lobby.myId) ? 'Toi' : p.name, color: p.color, value: r.choices[p.id] ?? 0 }))
})

function playReveal() {
  clearTimers()
  const r = store.reveal
  if (!r) return
  const elapsed = Date.now() - r.receivedAt
  const count = calcOrder.value.length
  const boomAt = r.calcMs + r.steps * r.stepMs + 200
  exploded.value = false
  revealStep.value = 0
  calcShown.value = 0
  calcTotal.value = false
  placeKeg(r.startId)

  // déjà passée (rechargement en pleine révélation) : état final directement
  if (elapsed >= boomAt) {
    calcShown.value = count
    calcTotal.value = true
    revealStep.value = r.steps
    placeKeg(r.targetId)
    exploded.value = true
    store.applyBlast()
    return
  }
  const at = (ms: number, fn: () => void) => {
    if (ms <= elapsed) fn()
    else timers.push(setTimeout(fn, ms - elapsed))
  }
  for (let k = 1; k <= count; k++) {
    at(CALC_START_MS + (k - 1) * r.perPlayerMs, () => {
      calcShown.value = k
      if (elapsed < CALC_START_MS + (k - 1) * r.perPlayerMs) sfx('bet', { gain: .5 })
    })
  }
  at(CALC_START_MS + count * r.perPlayerMs + 200, () => { calcTotal.value = true })

  let angle = kegAngle.value
  const rollMs = r.stepMs * .75
  for (let i = 1; i <= r.steps; i++) {
    const a = seatOf(r.path[i - 1] ?? r.startId)
    const b = seatOf(r.path[i] ?? r.targetId)
    let delta = (((seatAngle(b) - seatAngle(a)) % 360) + 360) % 360
    if (delta === 0) delta = 360
    angle += delta
    const target = angle
    at(r.calcMs + (i - 1) * r.stepMs, () => {
      revealStep.value = i
      animateKegTo(target, rollMs)
      sfx('kegStep', { pan: seatPan(b, meSeat.value, n.value) })
    })
  }
  at(boomAt, () => {
    exploded.value = true
    store.applyBlast()
    const t = seatOf(r.targetId)
    sfx('kegBoom', { pan: seatPan(t, meSeat.value, n.value) * 0.6 })
    if (sameId(r.targetId, lobby.myId)) vibrate()
  })
}

watch(() => store.reveal, (r) => { if (r) playReveal() })
watch(() => [store.phase, store.kegPlayerId, n.value] as const, ([phase, keg], old) => {
  if (phase === 'choosing' && keg) {
    clearTimers()
    const afterBlast = old?.[0] === 'reveal' && exploded.value
    exploded.value = false
    revealStep.value = 0
    // nouvelle manche : le tonneau reste où il a explosé ; si la cible vient d'être éliminée,
    // il roule jusqu'au joueur suivant (à gauche) au lieu de s'y téléporter
    const s = seatOf(keg)
    const delta = s >= 0 ? (((seatAngle(s) - kegAngle.value) % 360) + 360) % 360 : 0
    if (afterBlast && delta > 0.5 && delta < 359.5) animateKegTo(kegAngle.value + delta, 900)
    else placeKeg(keg)
  }
}, { immediate: true })

/* ---------- Choix ---------- */
const meOut = computed(() => !!me.value?.out)
const canChoose = computed(() => store.phase === 'choosing' && !meOut.value && store.myChoice === null && !store.pausedAt)
function choose(v: 0 | 1) {
  if (!canChoose.value) return
  sfx('bet')
  void store.choose(v)
}
const aliveCount = computed(() => store.alivePlayers.length)
const chosenCount = computed(() => store.alivePlayers.filter((p) => store.chosen.includes(p.id)).length)

/** nombre de places entre le tonneau et moi (parmi les joueurs en jeu), dans le sens du tonneau */
const myDistance = computed(() => {
  const alive = store.alivePlayers
  const from = alive.findIndex((p) => sameId(p.id, store.kegPlayerId))
  const mine = alive.findIndex((p) => sameId(p.id, lobby.myId))
  if (from < 0 || mine < 0) return null
  return (mine - from + alive.length) % alive.length
})
const kegHolderName = computed(() => players.value[seatOf(store.kegPlayerId)]?.name ?? '')

const secondsLeft = computed(() => Math.max(0, Math.ceil((store.turnEndsAt - now.value) / 1000)))
const settling = computed(() => store.phase === 'choosing' && store.turnStartsAt > now.value)

// minuteur : tic chaque seconde des 5 dernières si je n'ai pas choisi (comme au Tarot)
let lastTick = -1
watch(secondsLeft, (s) => {
  if (canChoose.value && s > 0 && s <= 5 && s !== lastTick && !settling.value) {
    lastTick = s
    sfx('tick')
  }
})
// nouvelle manche : c'est à moi de choisir → vibration (comme « à toi de jouer » au Tarot)
watch(() => store.round, () => {
  lastTick = -1
  if (store.phase === 'choosing' && !meOut.value) vibrate()
})

/* ---------- Fin de partie ---------- */
const over = computed(() => store.phase === 'gameover')
const iWon = computed(() => store.winnerIds.some((id) => sameId(id, lobby.myId)))
watch(over, (o) => {
  if (!o) return
  activeGame.clear()
  setTimeout(() => sfx(iWon.value ? 'win' : 'gameOver'), exploded.value ? 600 : 1800)
})

/* ---------- Rouage → onglet Partie ---------- */
const facts = computed<TableFact[]>(() => [
  { label: 'Manche', value: store.round },
  { label: 'Vies de départ', value: store.startLives },
])
const tablePlayers = computed<TablePlayer[]>(() =>
  players.value.map((p) => ({
    id: p.id,
    userId: p.id,
    name: p.name,
    color: p.color,
    isMe: sameId(p.id, lobby.myId),
    isHost: p.isHost,
    away: p.away,
    eliminated: p.out,
    abandoned: p.abandoned,
    isBot: p.isBot,
    detail: String(p.lives),
    detailIcon: 'heart',
  })),
)
const hostName = computed(() => players.value.find((p) => p.isHost)?.name ?? '')
const summaryColors = computed(() => Object.fromEntries(players.value.map((p) => [p.id, p.color])))

/* ---------- Votes, revanche, pause, abandon, quitter ---------- */
const votes = useTableVote({ roomId: () => String(lobby.roomId ?? ''), initial: () => store.vote })
const rematch = useRematch({ roomId: () => String(lobby.roomId ?? ''), slug: () => leTonneau.slug, over: () => over.value })
const myUserId = computed(() => String(lobby.myId ?? ''))
watch(() => votes.vote.value?.status, (status) => {
  if (status === 'passed' && votes.vote.value?.type === 'stop') store.lastRound = true
})

const pauseBusy = ref(false)
const canPause = computed(() => !!lobby.isHost && (!over.value || !!store.pausedAt))
async function setPaused(paused: boolean) {
  if (pauseBusy.value) return
  pauseBusy.value = true
  const error = await store.setPaused(paused)
  pauseBusy.value = false
  if (error) toast.error(error)
}

async function onAbandon() {
  const res = await roomsApi.abandon(lobby.roomId)
  if (!res.success) {
    toast.error(res.message || "Impossible d'abandonner la partie. Réessaie.")
    return
  }
  activeGame.clear()
  lookSync.stop()
  store.stopWatchdog()
  toast.info('Tu as abandonné la partie.')
  router.push({ name: 'home' })
}
function onQuit() {
  if (lobby.roomId) appApi.setRoomPresence(lobby.roomId, true)
  lookSync.stop()
  store.stopWatchdog()
  router.push({ name: 'home' })
}
function onLeaveWindow() { if (lobby.roomId) appApi.presenceBeacon(lobby.roomId, true) }

/* ---------- Cycle de vie (hydratation + présence + reprise), comme les autres jeux ---------- */
function markPresentAndResumable() {
  if (!over.value) {
    activeGame.set({ gameSlug: leTonneau.slug, gameName: leTonneau.name, roomCode, resumePath: leTonneau.playPath(roomCode) })
  }
  if (lobby.roomId) {
    appApi.setRoomPresence(lobby.roomId, false)
    store.hydratePresence()
  }
}

async function init() {
  if (!roomCode) return
  if (store.players.length > 0 && sameId(store.loadedRoomCode, roomCode)) {
    markPresentAndResumable()
    lookSync.start()
    store.startWatchdog()
    if (store.reveal) playReveal()
    return
  }
  if (store.loadedRoomCode && !sameId(store.loadedRoomCode, roomCode)) store.resetForNewRoom()

  const ok = await store.hydrate(roomCode)
  if (!ok) {
    activeGame.clear()
    toast.info("Cette partie n'existe plus.")
    router.replace('/')
    return
  }
  if (store.players.find((p) => sameId(p.id, lobby.myId))?.abandoned) {
    activeGame.clear()
    toast.info('Tu as abandonné cette partie.')
    router.replace('/')
    return
  }
  markPresentAndResumable()
  lookSync.start()
  store.startWatchdog()
  if (store.reveal) playReveal()
  if (lobby.isHost) await roomsApi.initGame(lobby.roomId)
  store.ensureStarted(roomCode)
}

watch(() => lobby.settings.room, (room) => { void startAmbiance(String(room ?? '')) })
onMounted(() => {
  clock = setInterval(() => { now.value = Date.now() }, 200)
  void preloadSfx()
  void startAmbiance(String(lobby.settings.room ?? ''))
  void init()
  window.addEventListener('pagehide', onLeaveWindow)
  window.addEventListener('beforeunload', onLeaveWindow)
})
onUnmounted(() => {
  clearInterval(clock)
  clearTimers()
  cancelAnimationFrame(raf)
  stopAmbiance()
  lookSync.stop()
  store.stopWatchdog()
  window.removeEventListener('pagehide', onLeaveWindow)
  window.removeEventListener('beforeunload', onLeaveWindow)
})

/* ---------- Affichage ---------- */
const reveal = computed(() => (store.phase === 'reveal' || over.value ? store.reveal : null))
const revealSum = computed(() => (reveal.value ? Math.min(revealStep.value, reveal.value.steps) : 0))
function choiceOf(id: string): string {
  const v = reveal.value?.choices[id]
  return v === 1 ? '+1' : v === 0 ? '0' : ''
}
/** joueurs qui doivent encore choisir (surlignés, comme « à jouer » au Tarot) */
const waiting = computed(() => players.value.map((p) => store.phase === 'choosing' && !p.out && !store.chosen.includes(p.id)))
const choices = computed(() => {
  const shown = new Set(calcOrder.value.slice(0, calcShown.value).map((c) => c.id))
  return players.value.map((p) => (shown.has(p.id) ? choiceOf(p.id) : ''))
})
const blastSeat = computed(() => (reveal.value ? seatOf(reveal.value.targetId) : -1))
const blastText = computed(() => {
  const r = reveal.value
  if (!r || !exploded.value) return ''
  const mine = sameId(r.targetId, lobby.myId)
  const who = mine ? 'Tu' : players.value[seatOf(r.targetId)]?.name ?? ''
  if (r.eliminated) return `Boum ! ${who} ${mine ? 'es éliminé' : 'est éliminé'}`
  return `Boum ! ${who} ${mine ? 'perds' : 'perd'} une vie`
})

/* ---------- HUD commun (TarotHud) : état au format du Tarot ---------- */
const hud = reactive<GameState>({
  players: [], me: 0, self: 0, spectating: false, round: 1, cardsPerRound: 0, dealer: -1, current: 0,
  phase: 'dealing', simultaneous: true, iCommitted: false, blind: false, trick: [], wonPiles: [],
  lastTrickWinner: null, results: [], winner: null, winners: [], stopped: false, lastRound: false,
  turnEndsAt: 0, maxLives: 3, isHost: false, hostName: '', history: [], startedAt: 0,
})
watchEffect(() => {
  hud.me = hud.self = meSeat.value
  hud.round = store.round
  hud.current = Math.max(0, seatOf(store.kegPlayerId))
  hud.phase = over.value ? 'gameOver' : store.phase === 'choosing' ? 'playing' : store.phase === 'reveal' ? 'trickEnd' : 'dealing'
  hud.iCommitted = store.myChoice !== null || meOut.value
  hud.turnEndsAt = store.phase === 'choosing' ? store.turnEndsAt : 0
  hud.maxLives = store.startLives
  hud.players = players.value.map((p, i) => ({
    id: i, name: p.name, color: p.color, lives: p.lives, hand: [], bet: null, tricks: 0,
    eliminated: p.out, isHuman: i === meSeat.value, away: p.away, isHost: p.isHost,
    userId: p.id, abandoned: p.abandoned, isBot: p.isBot, look: p.look,
  }))
  hud.winners = over.value ? store.winnerIds.map(seatOf).filter((i) => i >= 0) : []
  hud.winner = hud.winners[0] ?? null
  hud.stopped = store.gameOverReason === 'stopped'
  hud.lastRound = store.lastRound && !over.value
  hud.isHost = !!lobby.isHost
  hud.hostName = hostName.value
})
const roundLabel = computed(() => `MANCHE ${store.round} · ${aliveCount.value} EN JEU`)
const statusText = computed<string | undefined>(() => {
  if (over.value) return undefined
  if (store.phase === 'waiting') return 'Préparation de la table…'
  if (store.phase === 'reveal' && reveal.value) {
    if (blastText.value) return blastText.value
    if (!revealStep.value) return 'On fait le compte des choix…'
    return `Le tonneau avance : ${revealSum.value} / ${reveal.value.steps}`
  }
  if (meOut.value) return 'Les autres choisissent…'
  if (store.myChoice !== null) return `Choix fait — en attente des autres (${chosenCount.value}/${aliveCount.value})`
  return settling.value ? 'Les joueurs s’installent… tu peux déjà choisir' : 'Choisis 0 ou +1'
})
const choicePanel = computed(() => canChoose.value)
</script>

<template>
  <div class="game-wrapper" :class="`mode-${mode}`">
    <template v-if="players.length">
      <!-- :key → changer la qualité ou la pièce recrée la scène 3D -->
      <TonneauTable3D
        v-if="mode === '3d'" :key="`${settings.quality}-${lobby.settings.room}-${players.length}`"
        :quality="settings.quality" :room="String(lobby.settings.room ?? '')"
        :players="players" :me="meSeat" :start-lives="store.startLives"
        :keg-angle="kegAngle" :exploded="exploded" :blast-seat="blastSeat"
        :lit="!over" :waiting="waiting" :choices="choices" :look-sync="lookSync"
      />
      <TonneauTable2D
        v-else :room="String(lobby.settings.room ?? '')"
        :players="players" :me="meSeat" :keg-angle="kegAngle" :show-keg="!!store.kegPlayerId && store.phase !== 'waiting'"
        :exploded="exploded" :blast-seat="blastSeat" :lit="!over" :waiting="waiting" :choices="choices"
      />

      <TarotHud
        :game="hud" :forbidden-bet="null" :round-label="roundLabel" :status-text="statusText"
        :rematch="rematch.rematch.value" :rematch-busy="rematch.busy.value"
        @restart="rematch.join" @quit="router.push({ name: 'home' })"
        @bet="() => {}" @excuse="() => {}" @next="() => {}"
      >
        <template #me-stats>
          <div class="stat">
            <small>TONNEAU</small>
            <b v-if="myDistance === null || meOut">–</b>
            <b v-else-if="myDistance === 0" class="danger">devant toi</b>
            <b v-else>à {{ myDistance }} place{{ myDistance > 1 ? 's' : '' }}</b>
          </div>
          <div class="stat"><small>CHOIX</small><b>{{ store.myChoice === null ? '–' : store.myChoice ? '+1' : '0' }}</b></div>
        </template>
        <template v-if="lobby.roomId" #game-over="{ title, stopped }">
          <TonneauGameSummary :room-id="String(lobby.roomId)" :colors="summaryColors" :my-id="myUserId" :title="title" :stopped="stopped" />
        </template>
      </TarotHud>

      <div class="keg-overlay">
        <!-- Calcul de la manche : chaque choix l'un après l'autre, puis le total -->
        <transition name="pop">
          <div v-if="reveal && !exploded && calcOrder.length" class="calc" role="status" aria-live="polite">
            <div class="calc-title">Le compte</div>
            <div class="calc-row">
              <template v-for="(c, k) in calcOrder" :key="c.id">
                <span v-if="k > 0" class="calc-op" :class="{ on: k < calcShown }">+</span>
                <span class="calc-item" :class="{ on: k < calcShown, plus: c.value === 1 }">
                  <small><i class="dot" :style="{ background: c.color }" />{{ c.name }}</small>
                  <b>{{ k < calcShown ? (c.value ? '+1' : '0') : '?' }}</b>
                </span>
              </template>
            </div>
            <div class="calc-total" :class="{ on: calcTotal }">
              = <b>+{{ reveal.steps }}</b>
            </div>
          </div>
        </transition>

        <!-- Choix 0 / +1 (même panneau que les annonces du Tarot) -->
        <transition name="rise">
          <div v-if="choicePanel" class="act-panel">
            <div class="act-title">
              <template v-if="myDistance === 0">Le tonneau est <b>devant toi</b> !</template>
              <template v-else-if="myDistance !== null"><b>{{ kegHolderName }}</b> a le tonneau, à <b>{{ myDistance }}</b> place{{ myDistance > 1 ? 's' : '' }} de toi</template>
            </div>
            <div class="act-buttons">
              <button class="chip" @click="choose(0)">0</button>
              <button class="chip" @click="choose(1)">+1</button>
            </div>
            <div class="act-sub">{{ chosenCount }} / {{ aliveCount }} ont choisi</div>
          </div>
        </transition>
      </div>
    </template>

    <Transition name="loader-fade">
      <PauseOverlay
        v-if="store.pausedAt && players.length"
        :paused-at="store.pausedAt" :is-host="!!lobby.isHost" :host-name="hostName" :busy="pauseBusy"
        @resume="setPaused(false)" @quit="onQuit"
      />
    </Transition>

    <VotePopup :vote="votes.vote.value" :ends-at="votes.endsAt.value" :my-id="myUserId" :busy="votes.busy.value" @cast="votes.cast" />

    <GameSettings
      :room-code="roomCode" :facts="facts" :players="tablePlayers" :vote-pending="votes.pending.value"
      :stop-scheduled="store.lastRound" :can-pause="canPause" :paused="!!store.pausedAt"
      @quit="onQuit" @pause="setPaused" @abandon="onAbandon" @vote="votes.propose"
    />

    <Transition name="loader-fade">
      <VLoader v-if="!players.length" class="game-loader" label="Préparation de la table…" />
    </Transition>
  </div>
</template>

<style scoped>
.game-wrapper {
  position: fixed; inset: 0; overflow: hidden; background: var(--color-ink-975);
  color: var(--color-parchment-100);
  -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; -webkit-tap-highlight-color: transparent;
}
/* indicateurs de la barre du joueur : même présentation que PARI / PLIS du Tarot */
.stat { display: flex; flex-direction: column; align-items: center; line-height: 1.1; }
.stat small { font-size: 10px; letter-spacing: 1.5px; color: var(--color-gold-300); }
.stat b { font-size: 18px; white-space: nowrap; }
.danger { color: var(--color-ember-300); }

.keg-overlay { position: absolute; inset: 0; pointer-events: none; z-index: 31;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif; color: var(--color-parchment-50); }
.keg-overlay button { pointer-events: auto; font-family: inherit; }

/* mêmes panneau et jetons que les annonces (TarotHud) et la pose du Dernier Verre */
.act-panel {
  position: absolute; left: 50%; bottom: calc(86px + env(safe-area-inset-bottom)); transform: translateX(-50%);
  padding: 12px 18px; text-align: center;
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ruby-900) 95%, transparent), color-mix(in srgb, var(--color-ruby-950) 95%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 8px 24px color-mix(in srgb, var(--color-black) 45%, transparent);
}
.act-title { font-weight: 700; margin-bottom: 8px; }
.act-title b { color: var(--color-ember-300); }
.act-buttons { display: flex; gap: 8px; justify-content: center; }
.act-sub { font-size: 11px; opacity: 0.75; margin-top: 6px; }
.chip {
  min-width: 64px; height: 44px; padding: 0 18px;
  border-radius: 22px; border: none;
  background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500));
  color: var(--color-ink-900); font-size: 18px; font-weight: 800;
  cursor: pointer; box-shadow: 0 3px 0 var(--color-ink-500);
  transition: transform 0.1s;
}
.chip:active { transform: translateY(2px); box-shadow: 0 1px 0 var(--color-ink-500); }

/* calcul de la manche (même cadre que les fenêtres du HUD) */
.calc {
  position: absolute; left: 50%; top: 44%; transform: translate(-50%, -50%);
  padding: 12px 18px; text-align: center; max-width: 94vw;
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ink-700) 94%, transparent), color-mix(in srgb, var(--color-ink-900) 94%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 10px 30px color-mix(in srgb, var(--color-black) 50%, transparent);
}
.calc-title { font-size: 10px; letter-spacing: 2px; text-transform: uppercase; font-weight: 600; color: var(--color-gold-300); margin-bottom: 6px; }
.calc-row { display: flex; align-items: center; justify-content: center; gap: 6px; flex-wrap: wrap; }
.calc-item {
  display: flex; flex-direction: column; align-items: center; min-width: 52px; padding: 4px 8px; border-radius: 10px;
  background: color-mix(in srgb, var(--color-black) 25%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent);
  opacity: .45; transition: opacity .25s, transform .25s, border-color .25s;
}
.calc-item.on { opacity: 1; transform: scale(1.04); }
.calc-item.on.plus { border-color: var(--color-ember-300); }
.calc-item small { font-size: 11px; white-space: nowrap; display: flex; align-items: center; gap: 4px; }
.calc-item .dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
.calc-item b { font-size: 20px; line-height: 1.15; color: var(--color-gold-100); }
.calc-item.on.plus b { color: var(--color-ember-300); }
.calc-op { font-weight: 800; color: var(--color-gold-300); opacity: .3; transition: opacity .25s; }
.calc-op.on { opacity: 1; }
.calc-total { margin-top: 8px; font-size: 14px; font-weight: 700; opacity: 0; transition: opacity .3s; }
.calc-total.on { opacity: 1; }
.calc-total b { font-size: 20px; color: var(--color-ember-300); }
.pop-enter-active, .pop-leave-active { transition: all 0.25s ease; }
.pop-enter-from, .pop-leave-to { opacity: 0; transform: translate(-50%, -50%) scale(0.92); }

.rise-enter-active, .rise-leave-active { transition: all 0.25s ease; }
.rise-enter-from, .rise-leave-to { opacity: 0; transform: translate(-50%, 16px); }

.game-loader { position: absolute; inset: 0; z-index: 40; background: var(--color-ink-975); }
.loader-fade-leave-active { transition: opacity 0.4s ease; }
.loader-fade-leave-to { opacity: 0; }

@media (max-width: 820px) {
  .act-panel { bottom: calc(78px + env(safe-area-inset-bottom)); padding: 10px 12px; max-width: 92vw; }
  .chip { min-width: 56px; height: 40px; font-size: 16px; }
}
</style>
