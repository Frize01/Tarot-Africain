<script setup lang="ts">
/**
 * « Le Dernier Verre » — écran de partie MULTIJOUEUR (piloté serveur), sur le modèle du Tarot.
 *
 * La scène 3D (LdvTable3D) et le HUD commun (TarotHud) lisent l'état du vrai jeu via l'adaptateur
 * `useLdvStoreGame` (store Pinia + events Reverb), et renvoient leurs actions (poser / dénoncer) au
 * backend. La chorégraphie de dénonce (coup de poing → plongée caméra → verdict) est jouée en local
 * d'après la phase du serveur ; le serveur enchaîne tout seul sur la manche suivante après le délai
 * de révélation (pas de bouton « manche suivante »).
 */
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import LdvTable3D from '../3d/LdvTable3D.vue'
import TarotHud from '@/modules/tarot_africain/3d/components/TarotHud.vue'
import LeDernierVerreGameSummary from '../components/LeDernierVerreGameSummary.vue'
import VLoader from '@/components/VLoader.vue'
import GameSettings from '@/core/table/GameSettings.vue'
import VotePopup from '@/core/table/VotePopup.vue'
import PauseOverlay from '@/core/table/PauseOverlay.vue'
import { useToast } from 'vue-toastification'
import type { TableFact, TablePlayer } from '@/core/table/types'
import { useTableVote } from '@/core/table/useTableVote'
import { useRematch } from '@/core/table/useRematch'
import { useLobbyStore } from '@/core/lobby/useLobbyStore'
import { useLdvStore } from '../stores/useLdvStore'
import { useLdvStoreGame } from '../3d/game/useLdvStoreGame'
import { usePlayerSettings, vibrate } from '@/core/settings/usePlayerSettings'
import { RANK_LABEL, STAGES } from '../engine'

const route = useRoute()
const router = useRouter()
const settings = usePlayerSettings()
const roomCode = route.params.gameId as string

const game = useLdvStoreGame()
const { state, myTurn, canChallenge, tableRank, myDrunk, lastClaim, revealView } = game
const lobby = useLobbyStore()
const store = useLdvStore()

/* ---------- Sélection de cartes (1 à 3) ---------- */
const staged = ref<string[]>([])   // ids (forme `rang:id`) des cartes levées dans ma main
const selectedIds = computed(() => staged.value)
const canPlayNow = computed(() => myTurn.value && staged.value.length >= 1 && staged.value.length <= 3)
const canDenounce = computed(() => canChallenge.value && staged.value.length === 0)

function onCardClick(id: string) {
  if (!myTurn.value) return
  if (staged.value.includes(id)) {
    staged.value = staged.value.filter((s) => s !== id)
    return
  }
  if (staged.value.length < 3) staged.value = [...staged.value, id]
}
function doPlay() {
  if (!canPlayNow.value) return
  const ids = staged.value.map((s) => Number(s.split(':')[1])).filter((n) => Number.isFinite(n))
  staged.value = []
  game.play(ids)
}
function doChallenge() {
  if (!canDenounce.value) return
  staged.value = []
  game.challenge()
}
// La main change (pose, nouvelle manche) → on purge les cartes sélectionnées devenues invalides.
watch(() => state.players[state.me]?.hand, (hand) => {
  if (!hand) return
  const owned = new Set(hand)
  staged.value = staged.value.filter((s) => owned.has(s))
})

/* ---------- Chorégraphie de dénonce (pilotée par la phase serveur) ---------- */
const diving = ref(false)        // la caméra plonge vers le centre (après le coup de poing)
const revealPopup = ref(false)   // verdict (après la plongée)
const SLAM_MS = 1275
let t1: ReturnType<typeof setTimeout> | undefined
let t2: ReturnType<typeof setTimeout> | undefined
function clearChoreo() { if (t1) clearTimeout(t1); if (t2) clearTimeout(t2); t1 = t2 = undefined }

watch(() => store.phase, (phase) => {
  clearChoreo()
  if (phase === 'reveal') {
    // 1) l'accusateur frappe du poing (LdvTable3D réagit à :challenger) ;
    // 2) la caméra plonge et retourne la dernière pose ; 3) le verdict s'affiche.
    // Le serveur enchaîne ensuite la manche suivante (RoundStarted) → remet la phase.
    diving.value = false
    revealPopup.value = false
    t1 = setTimeout(() => {
      diving.value = true
      t2 = setTimeout(() => { revealPopup.value = true }, 1300)
    }, SLAM_MS)
  } else {
    diving.value = false
    revealPopup.value = false
  }
}, { immediate: true })

// Vibration quand la main me revient
watch(myTurn, (now, before) => { if (now && !before) vibrate() })

/* ---------- Rouage → onglet Partie ---------- */
const facts = computed<TableFact[]>(() => [
  { label: 'Manche', value: state.round },
  { label: 'Rang', value: RANK_LABEL[tableRank.value] },
])
const players = computed<TablePlayer[]>(() =>
  state.players.map((p, i) => ({
    id: i,
    name: p.name,
    color: p.color,
    userId: p.userId,
    isMe: i === state.me,
    isHost: p.isHost,
    away: p.away,
    eliminated: p.eliminated,
    abandoned: p.abandoned,
    isBot: p.isBot,
    detail: String(p.lives),
    detailIcon: 'heart',
  })),
)
const summaryColors = computed(() =>
  Object.fromEntries(state.players.filter((p) => p.userId).map((p) => [String(p.userId), p.color])))

/* ---------- Votes + abandon + quitter ---------- */
const votes = useTableVote({ roomId: () => String(lobby.roomId ?? ''), initial: () => store.vote })
// « Rejouer » : revanche commune (premier clic = nouveau salon, les suivants le rejoignent)
const rematch = useRematch({ roomId: () => String(lobby.roomId ?? ''), slug: () => 'le_dernier_verre', over: () => state.phase === 'gameOver' })
const myUserId = computed(() => String(lobby.myId ?? ''))
watch(() => votes.vote.value?.status, (status) => {
  if (status === 'passed' && votes.vote.value?.type === 'stop') store.lastRound = true
})

async function onAbandon() {
  if (await game.abandon()) router.push({ name: 'home' })
}
function onQuit() {
  game.leave()
  router.push({ name: 'home' })
}

/* ---------- Pause (hôte) ---------- */
const toast = useToast()
const pauseBusy = ref(false)
const canPause = computed(() => !!lobby.isHost && (store.phase !== 'gameover' || !!store.pausedAt))
async function setPaused(paused: boolean) {
  if (pauseBusy.value) return
  pauseBusy.value = true
  const error = await store.setPaused(paused)
  pauseBusy.value = false
  if (error) toast.error(error)
}

function onLeaveWindow() { game.leaveBeacon() }

onMounted(() => {
  game.init(roomCode)
  window.addEventListener('pagehide', onLeaveWindow)
  window.addEventListener('beforeunload', onLeaveWindow)
})
onUnmounted(() => {
  clearChoreo()
  game.dispose()
  window.removeEventListener('pagehide', onLeaveWindow)
  window.removeEventListener('beforeunload', onLeaveWindow)
})
</script>

<template>
  <div class="ldv-wrap">
    <template v-if="state.players.length">
      <!-- :key → changer la qualité ou la pièce recrée la scène 3D -->
      <LdvTable3D
        :key="`${settings.quality}-${lobby.settings.room}`" :quality="settings.quality" :room="String(lobby.settings.room ?? '')"
        :game="state" :can-play="myTurn" :selected="selectedIds"
        :revealing="diving" :challenger="game.challengerSeat.value" :look-sync="game.lookSync"
        @play="onCardClick"
      />

      <TarotHud
        :game="state" :forbidden-bet="null"
        :rematch="rematch.rematch.value" :rematch-busy="rematch.busy.value"
        @restart="rematch.join" @quit="router.push({ name: 'home' })"
        @bet="() => {}" @excuse="() => {}" @next="() => {}"
      >
        <template #me-stats>
          <div class="drunk-stat">
            <small>{{ STAGES[Math.min(myDrunk, STAGES.length - 1)] }}</small>
            <span class="drunk" :aria-label="`Ivresse ${myDrunk} sur ${state.maxLives}`">
              <i v-for="n in state.maxLives" :key="n" class="cell" :class="{ on: n <= myDrunk }" />
            </span>
          </div>
        </template>
        <template #game-over>
          <LeDernierVerreGameSummary v-if="lobby.roomId" :room-id="String(lobby.roomId)" :colors="summaryColors" :my-id="myUserId" />
        </template>
      </TarotHud>

      <!-- Actions de bluff + révélation (chips/modale dorés) -->
      <div class="ldv-overlay">
        <div class="rank-badge"><b>{{ RANK_LABEL[tableRank] }}</b></div>

        <transition name="rise">
          <div v-if="myTurn && store.phase === 'playing'" class="act-panel">
            <div class="act-title">
              <template v-if="lastClaim"><b>{{ lastClaim.name }}</b> annonce <b>{{ lastClaim.count }} × {{ RANK_LABEL[tableRank] }}</b></template>
              <template v-else>À toi d’ouvrir</template>
            </div>
            <div class="act-buttons">
              <button class="chip" :disabled="!canPlayNow" @click="doPlay">Poser {{ staged.length ? `(${staged.length})` : '' }}</button>
              <button v-if="canDenounce" class="challenge-btn" @click="doChallenge">Dénoncer</button>
            </div>
          </div>
        </transition>

        <transition name="pop">
          <div v-if="revealView && revealPopup" class="hud-modal reveal" role="dialog" aria-labelledby="rv-title">
            <div id="rv-title" class="hud-modal-title" :class="revealView.truthful ? 'truth' : 'lie'">{{ revealView.truthful ? 'C’était VRAI' : 'BLUFF démasqué' }}</div>
            <p class="rv-line"><b>{{ revealView.loserName }}</b> boit — {{ STAGES[Math.min(revealView.drunkTo, STAGES.length - 1)] }} ({{ revealView.drunkTo }}/{{ state.maxLives }})<span v-if="revealView.coma" class="coma"> → COMA 💀</span></p>
          </div>
        </transition>
      </div>
    </template>

    <Transition name="loader-fade">
      <PauseOverlay
        v-if="store.pausedAt && state.players.length"
        :paused-at="store.pausedAt" :is-host="!!lobby.isHost" :host-name="state.hostName" :busy="pauseBusy"
        @resume="setPaused(false)" @quit="onQuit"
      />
    </Transition>

    <VotePopup :vote="votes.vote.value" :ends-at="votes.endsAt.value" :my-id="myUserId" :busy="votes.busy.value" @cast="votes.cast" />

    <GameSettings
      :room-code="roomCode" :facts="facts" :players="players" :vote-pending="votes.pending.value"
      :stop-scheduled="state.lastRound" :can-pause="canPause" :paused="!!store.pausedAt"
      @quit="onQuit" @pause="setPaused" @abandon="onAbandon" @vote="votes.propose"
    />

    <Transition name="loader-fade">
      <VLoader v-if="!state.players.length" class="game-loader" label="Préparation de la table…" />
    </Transition>
  </div>
</template>

<style scoped>
.ldv-wrap {
  position: fixed; inset: 0; overflow: hidden; background: var(--color-ink-975);
  color: var(--color-parchment-100);
  -webkit-user-select: none; user-select: none; -webkit-touch-callout: none; -webkit-tap-highlight-color: transparent;
}
.ldv-wrap :deep(.table3d) { position: absolute; inset: 0; }
/* Barre du bas : on masque les cœurs du Tarot (la jauge d'ivresse à droite les remplace) */
.ldv-wrap :deep(.me-bar .hearts) { display: none; }

.ldv-overlay { position: absolute; inset: 0; pointer-events: none; z-index: 31;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif; color: var(--color-parchment-50); }
.ldv-overlay button { pointer-events: auto; font-family: inherit; }

.rank-badge {
  position: absolute; left: 50%; top: calc(max(10px, env(safe-area-inset-top)) + 84px); transform: translateX(-50%);
  display: flex; align-items: center; gap: 8px; white-space: nowrap;
  padding: 5px 16px; border-radius: 999px;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid var(--color-gold-500);
  box-shadow: 0 4px 14px color-mix(in srgb, var(--color-black) 40%, transparent);
}
.rank-badge b { font-size: 16px; font-weight: 800; color: var(--color-gold-100); }

.drunk-stat { display: flex; flex-direction: column; align-items: center; gap: 4px; line-height: 1.1; }
.drunk-stat small { font-size: 10px; letter-spacing: 1px; text-transform: uppercase; font-weight: 700; color: var(--color-gold-300); }
.drunk { display: flex; gap: 3px; }
.drunk .cell {
  width: 13px; height: 18px; border-radius: 3px;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
  background: color-mix(in srgb, var(--color-white) 7%, transparent);
  transition: background .25s, box-shadow .25s;
}
.drunk .cell.on:nth-child(-n+2) { background: var(--color-gold-300); border-color: var(--color-gold-300); }
.drunk .cell.on:nth-child(n+3):nth-child(-n+4) { background: var(--color-ember-300); border-color: var(--color-ember-300); }
.drunk .cell.on:nth-child(5) { background: var(--color-ruby-400); border-color: var(--color-ruby-300); }
.drunk .cell.on:nth-child(6) { background: var(--color-ruby-600); border-color: var(--color-ruby-300); animation: coma-pulse 1s ease-in-out infinite; }
@keyframes coma-pulse { 50% { box-shadow: 0 0 9px var(--color-ruby-400); } }

.act-panel {
  position: absolute; left: 50%; bottom: calc(86px + env(safe-area-inset-bottom)); transform: translateX(-50%);
  padding: 12px 18px; text-align: center;
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ruby-900) 95%, transparent), color-mix(in srgb, var(--color-ruby-950) 95%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 8px 24px color-mix(in srgb, var(--color-black) 45%, transparent);
}
.act-title { font-weight: 700; margin-bottom: 8px; }
.act-title b { color: var(--color-ember-300); }
.act-buttons { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }

.chip {
  min-width: 44px; height: 44px; padding: 0 18px;
  border-radius: 22px; border: none;
  background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500));
  color: var(--color-ink-900); font-size: 16px; font-weight: 800;
  cursor: pointer; box-shadow: 0 3px 0 var(--color-ink-500);
  transition: transform 0.1s;
}
.chip:active:not(:disabled) { transform: translateY(2px); box-shadow: 0 1px 0 var(--color-ink-500); }
.chip:disabled { background: var(--color-ink-600); color: var(--color-mist-500); box-shadow: none; cursor: not-allowed; }

.challenge-btn {
  height: 44px; flex: none; padding: 0 18px; display: grid; place-items: center;
  border: 1.5px solid var(--color-gold-500); border-radius: 22px;
  background: linear-gradient(180deg, var(--color-ruby-300), var(--color-ruby-600));
  color: var(--color-white); font-size: 16px; font-weight: 800; line-height: 1;
  cursor: pointer; box-shadow: 0 3px 0 var(--color-ruby-900);
}
.challenge-btn:hover { background: linear-gradient(180deg, var(--color-ruby-300), var(--color-ruby-500)); }
.challenge-btn:active { transform: translateY(2px); box-shadow: 0 1px 0 var(--color-ruby-900); }

.hud-modal {
  position: absolute; left: 50%; top: 45%; transform: translate(-50%, -50%);
  padding: 16px 22px; min-width: 260px; text-align: center;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 10px 30px color-mix(in srgb, var(--color-black) 50%, transparent);
  pointer-events: auto;
}
.hud-modal-title { font-size: 18px; font-weight: 800; color: var(--color-gold-200); margin-bottom: 10px; }
.hud-modal-title.truth { color: var(--color-jade-300); }
.hud-modal-title.lie { color: var(--color-ruby-300); }
.rv-line { margin: 0; font-size: 14px; }
.rv-line .coma { color: var(--color-ruby-300); font-weight: 800; }

.rise-enter-active, .rise-leave-active, .pop-enter-active, .pop-leave-active { transition: all 0.25s ease; }
.rise-enter-from, .rise-leave-to { opacity: 0; transform: translate(-50%, 16px); }
.pop-enter-from, .pop-leave-to { opacity: 0; transform: translate(-50%, -50%) scale(0.92); }

.game-loader { position: absolute; inset: 0; z-index: 40; background: var(--color-ink-975); }
.loader-fade-leave-active { transition: opacity 0.4s ease; }
.loader-fade-leave-to { opacity: 0; }

@media (max-width: 820px) {
  .rank-badge { top: calc(max(10px, env(safe-area-inset-top)) + 70px); padding: 4px 12px; }
  .rank-badge b { font-size: 14px; }
  .act-panel { bottom: calc(78px + env(safe-area-inset-bottom)); padding: 10px 12px; max-width: 92vw; }
  .chip { min-width: 40px; height: 40px; font-size: 15px; }
  .challenge-btn { height: 40px; padding: 0 14px; font-size: 15px; }
}
</style>
