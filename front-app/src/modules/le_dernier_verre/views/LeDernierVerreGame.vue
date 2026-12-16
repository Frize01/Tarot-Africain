<script setup lang="ts">
/**
 * « Le Dernier Verre » — table de partie 3D, interface IDENTIQUE au Tarot Africain.
 * (Partie en LOCAL pour l'instant : solo vs bots via ../engine.ts ; le multijoueur backend viendra.)
 *
 * On réutilise tels quels les composants du Tarot :
 *  - la scène 3D (../3d/LdvTable3D.vue, fork minimal : seules les illustrations de cartes changent) ;
 *  - le HUD commun `TarotHud` (bandeau du tour + barre du bas à cœurs + modales fin de manche/partie) ;
 *  - le rouage `GameSettings` (coin haut gauche : Préférences 2D/3D, qualité, son… + onglet Partie).
 * Un ADAPTATEUR traduit l'état de mon moteur vers le `GameState` du Tarot (les « vies » = la sobriété
 * restante : 6 cœurs qui se vident à mesure qu'on boit).
 *
 * Seuls ajouts propres au Dernier Verre (le Tarot n'a pas d'équivalent) : les boutons Poser / Menteur
 * et la bannière de révélation du bluff — stylés comme le reste du HUD (chips + modale dorés).
 */
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import LdvTable3D from '../3d/LdvTable3D.vue'
import TarotHud from '@/modules/tarot_africain/3d/components/TarotHud.vue'
import GameSettings from '@/core/table/GameSettings.vue'
import type { GameState, TrickPlay } from '@/modules/tarot_africain/3d/game/types'
import type { TableFact, TablePlayer } from '@/core/table/types'
import {
  createGame, play, challenge, continueAfterReveal, botAction, player,
  RANK_LABEL, STAGES, MAX_DRUNK, type Card, type State,
} from '../engine'

const router = useRouter()
const game = reactive<State>(createGame())
const staged = ref<Card[]>([])            // cartes sélectionnées (levées/surlignées dans ma main, pas au centre)
const name = (i: number) => player(game, i).name
// identifiants (forme Tarot `rang:id`) des cartes sélectionnées → mise en avant dans la scène
const selectedIds = computed(() => staged.value.map((c) => `${c.rank}:${c.id}`))

/* ---------------- Vue joueur ---------------- */
const me = computed(() => player(game, 0))
const myTurn = computed(() => game.phase === 'playing' && game.current === 0 && !me.value.out)
const canChallenge = computed(() => myTurn.value && !!game.lastPlay && !game.firstOfRound && staged.value.length === 0)
const canPlayNow = computed(() => myTurn.value && staged.value.length >= 1 && staged.value.length <= 3)
const lastClaim = computed(() => (game.lastPlay ? { name: name(game.lastPlay.by), count: game.lastPlay.count } : null))
// Siège de l'accusateur pendant la révélation (sinon null) → déclenche le coup de poing dans la scène.
// Repasse à null entre deux manches, donc une nouvelle dénonce est toujours détectée (null → siège).
const challengerSeat = computed(() => (game.phase === 'reveal' && game.reveal ? game.reveal.challenger : null))
const revealView = computed(() => {
  const r = game.reveal
  if (!r) return null
  return { truthful: r.truthful, loserName: name(r.loser), drunkTo: r.drunkTo, coma: r.coma }
})

/* ---------------- Adaptateur : mon état → GameState du Tarot ---------------- */
const SEAT_COLORS = ['#e3be73', '#ff8904', '#4fbf73', '#3f8fd8']
const adapted = computed<GameState>(() => {
  const players = game.players.map((p, i) => ({
    id: i,
    name: p.name,
    color: SEAT_COLORS[i] ?? '#cccccc',
    lives: MAX_DRUNK - p.drunk,       // cœurs = sobriété restante (6 → 0 à mesure qu'on boit)
    hand: i === 0
      ? p.hand.map((c) => `${c.rank}:${c.id}`)   // ma main entière (les sélectionnées restent en main, juste levées)
      : p.hand.map((c) => `X${c.id}`),   // mains adverses : dos
    bet: null as number | null,
    tricks: 0,
    eliminated: p.out,
    isHuman: p.isHuman,
    away: false,
    isBot: !p.isHuman,
  }))

  // Tas central : toutes les cartes posées de la manche restent au centre, face cachée.
  // Au défi, seule la dernière pose se retourne (révélée) ; le reste garde son dos.
  const trick: TrickPlay[] = []
  const revealedIds = game.reveal ? new Set(game.reveal.play.cards.map((c) => c.id)) : null
  const pileOwner = game.lastPlay?.by ?? 0
  for (const c of game.pile) {
    const faceUp = revealedIds?.has(c.id)
    trick.push({ player: pileOwner, card: faceUp ? `${c.rank}:${c.id}` : `X${c.id}`, value: 0 })
  }

  return {
    players, me: 0, round: game.round, cardsPerRound: 5, dealer: -1, current: game.current,
    phase: game.phase === 'gameOver' ? 'gameOver' : 'playing', blind: false, trick,
    wonPiles: game.players.map(() => []), lastTrickWinner: null, results: [],
    winner: game.winner, winners: game.winner != null ? [game.winner] : [],
    stopped: false, lastRound: false, turnEndsAt: 0, maxLives: MAX_DRUNK, isHost: true, hostName: '',
  }
})

/* ---------------- Rouage « Partie » (GameSettings commun) ---------------- */
const facts = computed<TableFact[]>(() => [
  { label: 'Manche', value: game.round },
  { label: 'Rang', value: RANK_LABEL[game.tableRank] },
])
const gearPlayers = computed<TablePlayer[]>(() => game.players.map((p, i) => ({
  id: i,
  name: p.name,
  color: SEAT_COLORS[i],
  isMe: i === 0,
  isBot: i !== 0,
  eliminated: p.out,
  detail: String(MAX_DRUNK - p.drunk),
  detailIcon: 'heart',
})))
const goHome = () => router.push({ name: 'home' })

/* ---------------- Pilotage du tour (bots + révélation) ---------------- */
let timer: ReturnType<typeof setTimeout> | undefined
// Déroulé d'une dénonce : 1) coup de poing sur la table, 2) plongée caméra, 3) verdict.
const diving = ref(false)        // la caméra plonge vers le centre (déclenché APRÈS le coup de poing)
const revealPopup = ref(false)   // la popup de résultat (déclenchée après la plongée)
const SLAM_MS = 1275             // temps laissé au coup de poing (armé + frappe) avant la plongée
function clearTimer() { if (timer) { clearTimeout(timer); timer = undefined } }
function drive() {
  clearTimer()
  if (game.phase === 'reveal') {
    // 1) l'accusateur frappe du poing (la caméra reste à sa place le temps qu'on le voie)
    diving.value = false
    revealPopup.value = false
    timer = setTimeout(() => {
      // 2) puis la caméra plonge vers la table et retourne les cartes de la dernière pose
      diving.value = true
      timer = setTimeout(() => {
        // 3) enfin, une fois les cartes bien vues, on annonce le résultat
        revealPopup.value = true
        timer = setTimeout(() => { continueAfterReveal(game); drive() }, 1600)
      }, 1300)
    }, SLAM_MS)
  } else if (game.phase === 'playing') {
    diving.value = false
    revealPopup.value = false
    const p = player(game, game.current)
    if (!p.isHuman && !p.out) timer = setTimeout(() => { botAction(game); drive() }, 850)
  } else {
    diving.value = false
    revealPopup.value = false
  }
}

/* ---------------- Interactions ---------------- */
function onCardClick(id: string) {
  if (!myTurn.value) return
  const cid = id.split(':')[1]
  if (!cid) return
  // clic sur une carte déjà sélectionnée → on la désélectionne (bascule)
  if (staged.value.some((c) => c.id === cid)) {
    staged.value = staged.value.filter((c) => c.id !== cid)
    return
  }
  const card = me.value.hand.find((c) => c.id === cid)
  if (card && staged.value.length < 3) staged.value = [...staged.value, card]
}
function doPlay() {
  if (!canPlayNow.value) return
  play(game, staged.value.map((c) => c.id))
  staged.value = []
  drive()
}
function doChallenge() {
  if (!canChallenge.value) return
  staged.value = []
  challenge(game)
  drive()
}
function replay() {
  staged.value = []
  Object.assign(game, createGame())
  drive()
}

onMounted(drive)
onBeforeUnmount(clearTimer)
</script>

<template>
  <div class="ldv-wrap">
    <!-- Scène 3D (rendu Tarot) -->
    <LdvTable3D
      :game="adapted" :can-play="myTurn" :selected="selectedIds"
      :revealing="diving" :challenger="challengerSeat"
      @play="onCardClick"
    />

    <!-- HUD commun du Tarot : bandeau du tour, barre du bas (cœurs), modale de fin de partie -->
    <TarotHud
      :game="adapted" :forbidden-bet="null"
      @restart="replay" @quit="goHome"
      @bet="() => {}" @excuse="() => {}" @next="() => {}"
    >
      <!-- Dernier Verre : à la place de Pari/Plis, la jauge d'ivresse (6 verres avant le coma) -->
      <template #me-stats>
        <div class="drunk-stat">
          <small>{{ STAGES[me.drunk] }}</small>
          <span class="drunk" :aria-label="`Ivresse ${me.drunk} sur ${MAX_DRUNK}`">
            <i v-for="n in MAX_DRUNK" :key="n" class="cell" :class="{ on: n <= me.drunk }" />
          </span>
        </div>
      </template>
    </TarotHud>

    <!-- Spécifique « Dernier Verre » : actions de bluff + révélation (mêmes chips/modale dorés) -->
    <div class="ldv-overlay">
      <!-- Rang imposé de la manche : badge au centre, juste sous le bandeau du tour -->
      <div class="rank-badge"><b>{{ RANK_LABEL[game.tableRank] }}</b></div>

      <transition name="rise">
        <div v-if="myTurn && game.phase === 'playing'" class="act-panel">
          <div class="act-title">
            <template v-if="lastClaim"><b>{{ lastClaim.name }}</b> annonce <b>{{ lastClaim.count }} × {{ RANK_LABEL[game.tableRank] }}</b></template>
            <template v-else>À toi d’ouvrir </template>
          </div>
          <div class="act-buttons">
            <button class="chip" :disabled="!canPlayNow" @click="doPlay">Poser {{ staged.length ? `(${staged.length})` : '' }}</button>
            <!-- Dénoncer : bouton rouge à côté de Poser, seulement si un défi est possible -->
            <button v-if="canChallenge" class="challenge-btn" @click="doChallenge">Dénoncer</button>
          </div>
          <!-- <div class="act-sub">Clique 1 à 3 cartes de ta main pour les sélectionner</div> -->
        </div>
      </transition>

      <transition name="pop">
        <div v-if="revealView && revealPopup" class="hud-modal reveal" role="dialog" aria-labelledby="rv-title">
          <div id="rv-title" class="hud-modal-title" :class="revealView.truthful ? 'truth' : 'lie'">{{ revealView.truthful ? 'C’était VRAI' : 'BLUFF démasqué' }}</div>
          <p class="rv-line"><b>{{ revealView.loserName }}</b> boit — {{ STAGES[revealView.drunkTo] }} ({{ revealView.drunkTo }}/6)<span v-if="revealView.coma" class="coma"> → COMA 💀</span></p>
        </div>
      </transition>
    </div>

    <!-- Rouage des paramètres (coin haut gauche), commun à tous les jeux -->
    <GameSettings
      room-code="SOLO" :facts="facts" :players="gearPlayers"
      @quit="goHome" @abandon="goHome" @vote="() => {}" @pause="() => {}"
    />
  </div>
</template>

<style scoped>
.ldv-wrap { position: fixed; inset: 0; background: var(--color-ink-975); color: var(--color-parchment-100); overflow: hidden;
  -webkit-user-select: none; user-select: none; -webkit-tap-highlight-color: transparent; }
.ldv-wrap :deep(.table3d) { position: absolute; inset: 0; }
/* Barre du bas : on masque les cœurs du Tarot (la jauge d'ivresse à droite les remplace) */
.ldv-wrap :deep(.me-bar .hearts) { display: none; }

/* Couche propre au Dernier Verre : laisse passer les clics vers le canvas, sauf sur les boutons */
.ldv-overlay { position: absolute; inset: 0; pointer-events: none; z-index: 31;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif; color: var(--color-parchment-50); }
.ldv-overlay button { pointer-events: auto; font-family: inherit; }

/* Rang imposé de la manche : badge doré centré, juste sous le bandeau du tour */
.rank-badge {
  position: absolute; left: 50%; top: calc(max(10px, env(safe-area-inset-top)) + 58px); transform: translateX(-50%);
  display: flex; align-items: center; gap: 8px; white-space: nowrap;
  padding: 5px 16px; border-radius: 999px;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid var(--color-gold-500);
  box-shadow: 0 4px 14px color-mix(in srgb, var(--color-black) 40%, transparent);
}
.rank-badge small { font-size: 10px; letter-spacing: 2px; color: var(--color-gold-300); font-weight: 600; }
.rank-badge b { font-size: 16px; font-weight: 800; color: var(--color-gold-100); }

/* Jauge d'ivresse de la barre du bas (remplace Pari/Plis) : nom du stade + 6 verres avant le coma */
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

/* Panneau d'action (forme et place du bet-panel du Tarot, au-dessus de la barre du bas) */
.act-panel {
  position: absolute; left: 50%; bottom: calc(86px + env(safe-area-inset-bottom)); transform: translateX(-50%);
  padding: 12px 18px; text-align: center;
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ruby-900) 95%, transparent), color-mix(in srgb, var(--color-ruby-950) 95%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 8px 24px color-mix(in srgb, var(--color-black) 45%, transparent);
}
.act-title { font-weight: 700; margin-bottom: 8px; }
.act-title b { color: var(--color-ember-300); }
.act-sub { font-size: 11px; opacity: 0.75; margin-top: 6px; }
.act-buttons { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }

/* Chips dorés (mêmes valeurs que le TarotHud) */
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

/* Bouton « Dénoncer » : chip rouge à côté de Poser (même hauteur que les chips dorés) */
.challenge-btn {
  height: 44px; flex: none; padding: 0 18px; display: grid; place-items: center;
  border: 1.5px solid var(--color-gold-500); border-radius: 22px;
  background: linear-gradient(180deg, var(--color-ruby-300), var(--color-ruby-600));
  color: var(--color-white); font-size: 16px; font-weight: 800; line-height: 1;
  cursor: pointer; box-shadow: 0 3px 0 var(--color-ruby-900);
}
.challenge-btn:hover { background: linear-gradient(180deg, var(--color-ruby-300), var(--color-ruby-500)); }
.challenge-btn:active { transform: translateY(2px); box-shadow: 0 1px 0 var(--color-ruby-900); }

/* Modale de révélation (mêmes valeurs que les modales du TarotHud) */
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

@media (max-width: 820px) {
  .rank-badge { top: calc(max(10px, env(safe-area-inset-top)) + 46px); padding: 4px 12px; }
  .rank-badge b { font-size: 14px; }
  .act-panel { bottom: calc(78px + env(safe-area-inset-bottom)); padding: 10px 12px; max-width: 92vw; }
  .chip { min-width: 40px; height: 40px; font-size: 15px; }
  .challenge-btn { height: 40px; padding: 0 14px; font-size: 15px; }
}
</style>
