<script setup lang="ts">
import { computed, ref, watch, onMounted, onUnmounted } from 'vue'
import type { GameState } from '../game/types'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{
  game: GameState; forbiddenBet: number | null; nextLoading?: boolean
  /** revanche en ligne déjà lancée par un joueur : « Rejouer (x/y) », mis en avant */
  rematch?: { joined: number, total: number } | null
  rematchBusy?: boolean
  /** Excuse choisie dans la main mais pas encore envoyée : « Annuler » la remet dans la main */
  canCancelExcuse?: boolean
  /** autres jeux : libellé du bandeau (« MANCHE 3 · 4 EN JEU ») et phrase d'état, à la place de ceux du Tarot */
  roundLabel?: string
  statusText?: string
}>()
const emit = defineEmits<{ bet: [n: number]; excuse: [v: 0 | 22]; cancelExcuse: []; restart: []; next: []; quit: []; spectate: [dir: 1 | -1] }>()

/** État d'un cœur de l'écran de fin de manche : plein, perdu à cette manche (se brise), ou déjà perdu. */
function heartState(i: number, lives: number, lost: number): 'full' | 'broken' | 'empty' {
  if (i <= lives) return 'full'
  if (i <= lives + lost) return 'broken'
  return 'empty'
}

/** joueur vu face caméra : soi, ou celui qu'on suit en mode spectateur (éliminé) */
const me = computed(() => props.game.players[props.game.me])
/** notre propre siège (≠ game.me en mode spectateur) */
const selfSeat = computed(() => props.game.self ?? props.game.me)
const spectating = computed(() => !!props.game.spectating)
/** à NOUS de jouer (jamais en spectateur : on ne joue pas à la place de l'autre) */
const myTurn = computed(() => !spectating.value && props.game.current === props.game.me)
// clic droit seulement avec une souris (sur mobile : les flèches)
const hasMouse = typeof window !== 'undefined' && !!window.matchMedia?.('(hover: hover) and (pointer: fine)').matches
const currentName = computed(() => props.game.players[props.game.current]?.name ?? '')
// Mode simultané : « à moi de jouer » = je n'ai pas encore posé ma carte pour ce pli.
const canPlayNow = computed(() => props.game.phase === 'playing' && !spectating.value
  && (props.game.simultaneous ? !props.game.iCommitted : myTurn.value))
// Panneau Excuse : en simultané, le choix 0/22 est local au poseur (pas de « tour » serveur).
const canChooseExcuse = computed(() => props.game.phase === 'excuse' && !spectating.value && (myTurn.value || props.game.simultaneous))

// Horloge locale qui tick pour le compte à rebours du tour
const now = ref(Date.now())
let ticker: ReturnType<typeof setInterval> | undefined
onMounted(() => { ticker = setInterval(() => (now.value = Date.now()), 250) })
onUnmounted(() => clearInterval(ticker))

// Secondes restantes avant que l'IA prenne le relais (null si pas de minuteur actif)
const secondsLeft = computed<number | null>(() => {
  const t = props.game.turnEndsAt
  if (!t || !['betting', 'playing', 'excuse'].includes(props.game.phase)) return null
  return Math.max(0, Math.ceil((t - now.value) / 1000))
})

// Bandeau « manche à 1 carte » : il recouvrait la carte du haut (surtout en 2D). Il se masque
// tout seul après quelques secondes ou d'un clic sur ×, et réapparaît à chaque manche à 1 carte.
const BLIND_TIP_MS = 6000
const blindTipDismissed = ref(false)
let blindTipTimer: ReturnType<typeof setTimeout> | undefined
watch(
  () => props.game.blind && props.game.phase === 'betting' ? props.game.round : null,
  (round) => {
    clearTimeout(blindTipTimer)
    if (round === null) return
    blindTipDismissed.value = false
    blindTipTimer = setTimeout(() => (blindTipDismissed.value = true), BLIND_TIP_MS)
  },
  { immediate: true },
)
onUnmounted(() => clearTimeout(blindTipTimer))
const showBlindTip = computed(() => props.game.blind && props.game.phase === 'betting' && !blindTipDismissed.value)

// Fin de partie : un ou plusieurs gagnants (égalité possible si la partie a été arrêtée par un vote)
const gameOverTitle = computed(() => {
  const g = props.game
  const names = g.winners.map((i) => g.players[i]?.name).filter(Boolean) as string[]
  if (g.winners.includes(g.me)) return names.length > 1 ? 'Victoire (ex aequo) !' : 'Victoire !'
  if (!names.length) return 'Partie terminée'
  if (names.length === 1) return `${names[0]} gagne la partie`
  return `${names.slice(0, -1).join(', ')} et ${names[names.length - 1]} gagnent la partie`
})

const status = computed(() => {
  if (props.statusText !== undefined) return props.statusText
  const g = props.game
  switch (g.phase) {
    case 'dealing': return 'Distribution des cartes…'
    case 'betting': return myTurn.value ? 'À toi d’annoncer tes plis' : `${currentName.value} annonce…`
    case 'playing':
      if (g.simultaneous) return spectating.value ? 'Tout le monde pose sa carte…' : g.iCommitted ? 'Carte posée — en attente des autres…' : 'Posez tous votre carte !'
      return myTurn.value ? 'À toi de jouer' : `C’est à ${currentName.value} de jouer`
    case 'excuse': return canChooseExcuse.value ? 'Choisis la valeur de l’Excuse' : `${currentName.value} choisit la valeur de l’Excuse`
    case 'trickEnd': return g.lastTrickWinner == null ? 'Pli terminé' : `${g.players[g.lastTrickWinner]?.name ?? '?'} remporte le pli`
    case 'roundEnd': return 'Fin de la manche'
    case 'gameOver': return 'Partie terminée'
    default: return ''
  }
})

const betOptions = computed(() => Array.from({ length: props.game.cardsPerRound + 1 }, (_, i) => i))
const totalBets = computed(() => props.game.players.reduce((s, p) => s + (p.bet ?? 0), 0))
</script>

<template>
  <div class="hud">
    <!-- Bandeau du tour -->
    <div class="turn-pill">
      <div class="round">{{ roundLabel ?? `MANCHE ${game.round} · ${game.cardsPerRound} CARTE${game.cardsPerRound > 1 ? 'S' : ''}` }}</div>
      <div v-if="game.lastRound" class="last-round">Dernière manche · arrêt voté</div>
      <div class="hud-status">{{ status }}</div>
      <div v-if="secondsLeft !== null" class="timer" :class="{ urgent: secondsLeft <= 5, mine: myTurn || canPlayNow }">
        <VIcon name="timer" /> {{ secondsLeft }}s<span v-if="(myTurn || canPlayNow) && secondsLeft <= 5" class="timer-hint"> — sinon l’IA joue</span>
      </div>
    </div>

    <transition name="fade">
      <div v-if="showBlindTip" class="blind-tip" role="status">
        <span>Manche à 1 carte : tu vois les cartes des autres… mais pas la tienne !</span>
        <button type="button" class="blind-tip-close" aria-label="Fermer le message" @click="blindTipDismissed = true"><VIcon name="close" /></button>
      </div>
    </transition>

    <!-- Annonces -->
    <transition name="rise">
      <div v-if="game.phase === 'betting' && myTurn" class="bet-panel">
        <div class="bet-title">Combien de plis vas-tu faire ?</div>
        <div class="bet-buttons">
          <button
            v-for="n in betOptions" :key="n"
            class="chip" :disabled="n === forbiddenBet"
            :title="n === forbiddenBet ? 'Interdit : le total des annonces ne peut pas égaler le nombre de cartes' : ''"
            @click="emit('bet', n)"
          >{{ n }}</button>
        </div>
        <div class="bet-sub">Total annoncé : {{ totalBets }} / {{ game.cardsPerRound }}</div>
      </div>
    </transition>

    <!-- Excuse -->
    <transition name="rise">
      <div v-if="canChooseExcuse" class="bet-panel">
        <div class="bet-title"><VIcon name="star" /> L’Excuse vaut…</div>
        <div class="bet-buttons">
          <button class="chip wide" @click="emit('excuse', 0)">0 <small>(perd)</small></button>
          <button class="chip wide" @click="emit('excuse', 22)">22 <small>(gagne)</small></button>
        </div>
        <button v-if="canCancelExcuse" type="button" class="excuse-cancel" @click="emit('cancelExcuse')">Annuler, jouer une autre carte</button>
      </div>
    </transition>

    <!-- Résultats de manche : vies en cœurs, l'host lance la manche suivante -->
    <transition name="pop">
      <div v-if="game.phase === 'roundEnd' && game.results.length" class="hud-modal round-end" role="dialog" aria-labelledby="round-end-title">
        <div id="round-end-title" class="hud-modal-title">Fin de la manche {{ game.round }}</div>

        <ul class="re-list">
          <li
            v-for="(r, k) in game.results" :key="r.player"
            class="re-row" :class="{ me: r.player === selfSeat, out: r.lives <= 0 }"
            :style="{ '--d': `${k * 90}ms` }"
          >
            <div class="re-head">
              <span class="dot" :style="{ background: game.players[r.player]?.color }" />
              <span class="re-name">{{ game.players[r.player]?.name }}<small v-if="r.player === selfSeat"> (toi)</small></span>
              <span class="re-bet">pari {{ r.bet }} · plis {{ r.tricks }}</span>
              <span v-if="r.lives <= 0" class="re-tag out">Éliminé</span>
              <span v-else-if="r.lost" class="re-tag lost">−{{ r.lost }} <VIcon name="heart" /></span>
              <span v-else class="re-tag ok">Parfait</span>
            </div>
            <div class="re-hearts" :aria-label="`${r.lives} vie${r.lives > 1 ? 's' : ''} sur ${game.maxLives}`">
              <VIcon
                v-for="i in game.maxLives" :key="i" name="heart"
                class="heart" :class="heartState(i, r.lives, r.lost)"
                :style="{ '--hd': `${(i - r.lives) * 120 + k * 90 + 250}ms` }"
              />
            </div>
          </li>
        </ul>

        <div class="re-footer">
          <button v-if="game.isHost" class="chip wide re-next" :disabled="nextLoading" @click="emit('next')">
            <span v-if="nextLoading" class="re-spin" aria-hidden="true" />
            Manche suivante <VIcon name="arrow-right" />
          </button>
          <p v-else-if="game.hostName" class="re-wait">
            En attente de <b>{{ game.hostName }}</b> pour la manche suivante<span class="dots" aria-hidden="true"><i>.</i><i>.</i><i>.</i></span>
          </p>
        </div>
      </div>
    </transition>

    <transition name="pop">
      <div
        v-if="game.phase === 'gameOver'" class="hud-modal game-over" :class="{ 'has-summary': $slots['game-over'] }"
        role="dialog" :aria-label="gameOverTitle"
      >
        <!-- bilan de la partie, fourni par la vue : il place lui-même le titre (en tête de sa 1re colonne) -->
        <slot name="game-over" :title="gameOverTitle" :stopped="game.stopped">
          <div class="hud-modal-title">{{ gameOverTitle }}</div>
          <p v-if="game.stopped" class="go-sub">Partie arrêtée par un vote des joueurs</p>
        </slot>
        <div class="go-actions">
          <button
            class="chip wide" :class="{ 'go-rematch': rematch }" :disabled="rematchBusy" :aria-busy="rematchBusy"
            @click="emit('restart')"
          >Rejouer<template v-if="rematch"> ({{ rematch.joined }}/{{ rematch.total }})</template></button>
          <button class="chip wide go-quit" @click="emit('quit')">Quitter</button>
        </div>
      </div>
    </transition>

    <!-- Barre du joueur local -->
    <div class="me-bar">
      <div class="me-left">
        <div class="hud-avatar" :style="{ background: me.color }">{{ me.name.slice(0, 2).toUpperCase() }}</div>
        <div>
          <div class="me-name">{{ me.name }} <span v-if="game.dealer === game.me" class="dealer">Donneur</span></div>
          <div class="hearts">
            <VIcon v-for="i in game.maxLives" :key="i" name="heart" :class="{ empty: i > me.lives }" />
          </div>
        </div>
      </div>
      <!-- Mode spectateur (éliminé) : on suit un autre joueur, flèches ou clic droit pour changer -->
      <div v-if="spectating" class="spec" role="group" aria-label="Mode spectateur">
        <!-- le joueur suivant (dans l'ordre du jeu) est assis à GAUCHE de celui qu'on regarde -->
        <button type="button" class="spec-arrow" aria-label="Joueur à sa gauche" @click="emit('spectate', 1)"><VIcon name="chevron-left" /></button>
        <div class="spec-text" aria-live="polite">
          <small><span class="spec-out">Éliminé · </span>tu regardes</small>
          <b>{{ me?.name }}</b>
          <small v-if="hasMouse" class="spec-hint">clic droit : joueur à sa gauche</small>
        </div>
        <button type="button" class="spec-arrow" aria-label="Joueur à sa droite" @click="emit('spectate', -1)"><VIcon name="chevron-right" /></button>
      </div>
      <div class="me-stats">
        <!-- Par défaut : pari / plis du Tarot. Un jeu peut fournir d'autres indicateurs via ce slot. -->
        <slot name="me-stats">
          <div><small>PARI</small><b>{{ me.bet ?? '–' }}</b></div>
          <div><small>PLIS</small><b>{{ me.tricks }}</b></div>
        </slot>
      </div>
    </div>
  </div>
</template>

<style scoped>
.hud {
  position: absolute; inset: 0; pointer-events: none;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif;
  color: var(--color-parchment-50);
}
.hud button { pointer-events: auto; font-family: inherit; }

.turn-pill {
  position: absolute; top: max(10px, env(safe-area-inset-top)); left: 50%; transform: translateX(-50%);
  padding: 6px 18px; text-align: center;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid var(--color-gold-500); border-radius: 8px;
  box-shadow: 0 4px 14px color-mix(in srgb, var(--color-black) 40%, transparent);
  white-space: nowrap;
}
.round { font-size: 10px; letter-spacing: 2px; color: var(--color-gold-300); font-weight: 600; }
.hud-status { font-size: 14px; font-weight: 700; }
.timer {
  margin-top: 2px; font-size: 12px; font-weight: 700; color: var(--color-gold-300);
  font-variant-numeric: tabular-nums;
}
.timer.mine { color: var(--color-jade-300); }
.timer.urgent { color: var(--color-ruby-300); animation: pulse 1s ease-in-out infinite; }
.timer-hint { font-size: 10px; font-weight: 600; opacity: 0.85; }
@keyframes pulse { 50% { opacity: 0.45; } }

.last-round {
  margin: 2px auto 0; padding: 1px 8px; width: fit-content; border-radius: 999px;
  background: color-mix(in srgb, var(--color-ruby-800) 85%, transparent); color: var(--color-parchment-100);
  font-size: 10.5px; font-weight: 700; letter-spacing: .04em;
}
.blind-tip {
  position: absolute; top: calc(max(10px, env(safe-area-inset-top)) + 58px); left: 50%; transform: translateX(-50%);
  font-size: 12px; padding: 4px 12px; border-radius: 12px;
  background: color-mix(in srgb, var(--color-jade-800) 85%, transparent); border: 1px solid var(--color-jade-300);
  white-space: nowrap;
  display: flex; align-items: center; gap: 8px;
  z-index: 31; /* au-dessus des cartes de la table 2D, le temps d'être lu */
}
.blind-tip-close {
  flex: none; width: 20px; height: 20px; border-radius: 50%;
  display: grid; place-items: center; padding: 0;
  font-size: 15px; line-height: 1; color: var(--color-mist-50);
  background: color-mix(in srgb, var(--color-black) 25%, transparent); border: 1px solid color-mix(in srgb, var(--color-jade-300) 60%, transparent); cursor: pointer;
}
.blind-tip-close:hover { background: color-mix(in srgb, var(--color-black) 45%, transparent); }
.fade-enter-active, .fade-leave-active { transition: opacity 0.3s; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

/* La position verticale est réglable par la vue parente (en 2D, le panneau passe au-dessus de la main) */
.bet-panel {
  /* au-dessus des cartes de la table 2D (leurs z-index de pile vont jusqu'au nb de cartes) */
  z-index: 30;
  position: absolute; left: 50%; bottom: var(--hud-panel-bottom, 96px); transform: translateX(-50%);
  padding: 12px 18px; text-align: center;
  background: linear-gradient(180deg, color-mix(in srgb, var(--color-ruby-900) 95%, transparent), color-mix(in srgb, var(--color-ruby-950) 95%, transparent));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 8px 24px color-mix(in srgb, var(--color-black) 45%, transparent);
}
.bet-title { font-weight: 700; margin-bottom: 8px; }
.bet-sub { font-size: 11px; opacity: 0.75; margin-top: 6px; }
.bet-buttons { display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; }
.chip {
  min-width: 44px; height: 44px; padding: 0 10px;
  border-radius: 22px; border: none;
  background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500));
  color: var(--color-ink-900); font-size: 18px; font-weight: 800;
  cursor: pointer; box-shadow: 0 3px 0 var(--color-ink-500);
  transition: transform 0.1s;
}
.chip:active:not(:disabled) { transform: translateY(2px); box-shadow: 0 1px 0 var(--color-ink-500); }
.chip:disabled { background: var(--color-ink-600); color: var(--color-mist-500); box-shadow: none; cursor: not-allowed; text-decoration: line-through; }
.chip.wide { padding: 0 18px; font-size: 16px; }
.excuse-cancel {
  display: block; margin: 10px auto 0; padding: 6px 12px;
  border-radius: 999px; border: 1px solid color-mix(in srgb, var(--color-gold-300) 40%, transparent);
  background: transparent; color: var(--color-parchment-50); font-size: 13px; cursor: pointer;
}
.excuse-cancel:hover { background: color-mix(in srgb, var(--color-gold-300) 12%, transparent); }
.chip small { font-size: 11px; font-weight: 600; opacity: 0.75; }

.hud-modal {
  z-index: 30;
  position: absolute; left: 50%; top: 45%; transform: translate(-50%, -50%);
  padding: 16px 22px; min-width: 260px; text-align: center;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid var(--color-gold-500); border-radius: 12px;
  box-shadow: 0 10px 30px color-mix(in srgb, var(--color-black) 50%, transparent);
  pointer-events: auto;
}
.hud-modal-title { font-size: 18px; font-weight: 800; color: var(--color-gold-200); margin-bottom: 10px; }
.go-sub { margin: -4px 0 10px; font-size: 12px; color: var(--color-gold-300); }
.go-actions { display: flex; justify-content: center; gap: 10px; }
.game-over { width: min(94vw, 580px); max-height: 88vh; overflow-y: auto; top: 50%; padding: 16px 16px 14px; }
/* écran large : le bilan passe sur deux colonnes (TarotGameSummary) */
@media (min-width: 1000px) { .game-over.has-summary { width: min(92vw, 1100px); } }
.game-over .go-actions { position: sticky; bottom: -14px; padding: 10px 0 14px; margin-bottom: -14px; background: linear-gradient(180deg, color-mix(in srgb, var(--color-ink-900) 0%, transparent), var(--color-ink-900) 30%); }
/* un joueur a déjà relancé : le bouton invite à le suivre */
.go-rematch { animation: go-rematch 1.8s ease-in-out infinite; }
@keyframes go-rematch {
  0%, 100% { box-shadow: 0 3px 0 var(--color-ink-500), 0 0 0 0 color-mix(in srgb, var(--color-gold-300) 0%, transparent); }
  50% { box-shadow: 0 3px 0 var(--color-ink-500), 0 0 14px 3px color-mix(in srgb, var(--color-gold-300) 55%, transparent); }
}
:global([data-reduced-motion]) .go-rematch { animation: none; box-shadow: 0 3px 0 var(--color-ink-500), 0 0 10px 2px color-mix(in srgb, var(--color-gold-300) 50%, transparent); }
.chip:disabled { opacity: .7; cursor: progress; }
.go-quit { background: color-mix(in srgb, var(--color-black) 30%, transparent); color: var(--color-parchment-100); box-shadow: 0 3px 0 color-mix(in srgb, var(--color-black) 45%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 60%, transparent); }
table { border-collapse: collapse; width: 100%; font-size: 13px; }
th { font-size: 10px; letter-spacing: 1px; color: var(--color-gold-300); font-weight: 600; padding: 2px 8px; }
td { padding: 4px 8px; text-align: center; }
td:first-child { text-align: left; }
.dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 6px; }
.lost { color: var(--color-ruby-300); font-weight: 700; }
.ok { color: var(--color-jade-300); font-weight: 700; }

.me-bar {
  position: absolute; left: 0; right: 0; bottom: 0;
  padding: 8px 18px calc(8px + env(safe-area-inset-bottom));
  display: flex; justify-content: space-between; align-items: center;
  background: linear-gradient(180deg, var(--color-ruby-900), var(--color-ruby-950));
  border-top: 2px solid var(--color-gold-500);
  border-radius: 18px 18px 0 0;
  box-shadow: 0 -6px 18px color-mix(in srgb, var(--color-black) 35%, transparent);
}
.me-left { display: flex; align-items: center; gap: 10px; }
.hud-avatar {
  width: 38px; height: 38px; border-radius: 50%;
  display: grid; place-items: center; font-weight: 700; color: var(--color-white);
  border: 2px solid color-mix(in srgb, var(--color-white) 30%, transparent);
}
.me-name { font-weight: 700; font-size: 14px; }
.dealer { font-size: 10px; background: var(--color-gold-300); color: var(--color-ink-900); padding: 1px 6px; border-radius: 6px; margin-left: 4px; }
.hearts { display: flex; flex-wrap: wrap; gap: 1px; color: var(--color-ruby-500); font-size: 14px; }
.hearts .empty { color: color-mix(in srgb, var(--color-white) 18%, transparent); }
.me-stats { display: flex; gap: 16px; }
.me-stats div { display: flex; flex-direction: column; align-items: center; line-height: 1.1; }
.me-stats small { font-size: 10px; letter-spacing: 1.5px; color: var(--color-gold-300); }
.me-stats b { font-size: 20px; }

.rise-enter-active, .rise-leave-active, .pop-enter-active, .pop-leave-active { transition: all 0.25s ease; }
.rise-enter-from, .rise-leave-to { opacity: 0; transform: translate(-50%, 16px); }
.pop-enter-from, .pop-leave-to { opacity: 0; transform: translate(-50%, -50%) scale(0.92); }

/* ── Écran de fin de manche ── */
.round-end { width: min(92vw, 440px); max-height: 82vh; overflow-y: auto; padding: 16px 16px 14px; }
.re-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 8px; text-align: left; }
.re-row {
  padding: 8px 10px; border-radius: 10px;
  background: color-mix(in srgb, var(--color-black) 22%, transparent); border: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent);
  animation: re-in 0.35s ease both; animation-delay: var(--d);
}
.re-row.me { border-color: color-mix(in srgb, var(--color-gold-200) 70%, transparent); background: color-mix(in srgb, var(--color-gold-200) 8%, transparent); }
.re-row.out { opacity: 0.6; }
.re-head { display: flex; align-items: center; gap: 6px; font-size: 13px; }
.re-name { font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.re-name small { font-weight: 500; opacity: 0.7; }
.re-bet { margin-left: auto; font-size: 11px; color: var(--color-gold-300); white-space: nowrap; }
.re-tag { font-size: 11px; font-weight: 800; padding: 1px 7px; border-radius: 999px; white-space: nowrap; }
.re-tag.ok { color: var(--color-jade-300); background: color-mix(in srgb, var(--color-jade-300) 12%, transparent); }
.re-tag.lost { color: var(--color-ruby-300); background: color-mix(in srgb, var(--color-ruby-300) 12%, transparent); }
.re-tag.out { color: var(--color-parchment-50); background: color-mix(in srgb, var(--color-ruby-500) 35%, transparent); }
.re-hearts { margin-top: 4px; display: flex; flex-wrap: wrap; gap: 1px; font-size: 17px; line-height: 1; letter-spacing: 0; }
.heart { display: inline-block; }
.heart.full { color: var(--color-ruby-500); filter: drop-shadow(0 0 3px color-mix(in srgb, var(--color-ruby-500) 45%, transparent)); }
.heart.empty { color: color-mix(in srgb, var(--color-white) 16%, transparent); }
/* cœur perdu à cette manche : il bat, se brise puis s'éteint */
.heart.broken { color: color-mix(in srgb, var(--color-white) 16%, transparent); animation: heart-break 0.9s ease both; animation-delay: var(--hd); }
@keyframes heart-break {
  0% { color: var(--color-ruby-500); transform: scale(1); }
  30% { color: var(--color-ruby-500); transform: scale(1.35); }
  55% { color: var(--color-ruby-300); transform: scale(0.9) rotate(-12deg); }
  100% { color: color-mix(in srgb, var(--color-white) 16%, transparent); transform: scale(1) rotate(0); }
}
@keyframes re-in { from { opacity: 0; transform: translateY(6px); } }
.re-footer { margin-top: 14px; }
.re-next { display: inline-flex; align-items: center; gap: 8px; }
.re-next:disabled { background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500)); color: var(--color-ink-900); text-decoration: none; opacity: 0.75; cursor: progress; }
.re-spin { width: 14px; height: 14px; border-radius: 50%; border: 2px solid currentColor; border-right-color: transparent; animation: re-rot 0.7s linear infinite; }
@keyframes re-rot { to { transform: rotate(360deg); } }
.re-wait { margin: 0; font-size: 13px; color: var(--color-gold-300); }
.re-wait b { color: var(--color-gold-200); }
.dots i { font-style: normal; animation: re-dot 1.2s infinite; }
.dots i:nth-child(2) { animation-delay: 0.2s; }
.dots i:nth-child(3) { animation-delay: 0.4s; }
@keyframes re-dot { 0%, 60%, 100% { opacity: 0.2; } 30% { opacity: 1; } }
@media (prefers-reduced-motion: reduce) {
  .re-row, .heart.broken, .dots i { animation: none; }
}

/* ---------- mode spectateur, au centre de la barre du bas ---------- */
.spec { display: flex; align-items: center; gap: 6px; min-width: 0; }
.spec-text { display: flex; flex-direction: column; align-items: center; line-height: 1.15; min-width: 0; text-align: center; }
.spec-text small { font-size: 10px; letter-spacing: .06em; text-transform: uppercase; color: var(--color-gold-300); }
.spec-text b { font-size: 15px; color: var(--color-parchment-50); max-width: 14ch; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.spec-text .spec-hint { text-transform: none; letter-spacing: 0; color: color-mix(in srgb, var(--color-parchment-100) 55%, transparent); }
.spec-arrow {
  display: grid; place-items: center; flex: none; width: 34px; height: 34px; padding: 0;
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 55%, transparent); border-radius: 999px;
  background: color-mix(in srgb, var(--color-black) 25%, transparent); color: var(--color-gold-200); cursor: pointer;
}
.spec-arrow:hover { background: color-mix(in srgb, var(--color-black) 40%, transparent); }
.spec-arrow:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
.spec-arrow :deep(svg) { width: 18px; height: 18px; }

/* Écran peu haut (téléphone couché) : bilan de manche compact, sans défilement — joueurs sur
   plusieurs colonnes, lignes resserrées, petits cœurs. */
@media (max-height: 520px) and (orientation: landscape) {
  .round-end { width: min(96vw, 860px); max-height: none; overflow: visible; padding: 10px 12px; }
  .round-end .hud-modal-title { font-size: 15px; margin-bottom: 6px; }
  .re-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 6px; }
  .re-row { padding: 5px 8px; }
  .re-head { font-size: 12px; gap: 5px; }
  .re-bet, .re-tag { font-size: 10px; }
  .re-hearts { margin-top: 2px; font-size: 12px; }
  .re-footer { margin-top: 8px; }
  .round-end .chip.wide { height: 36px; }
}
@media (max-width: 820px) {
  .re-hearts { font-size: 14px; }
  .turn-pill { padding: 4px 12px; }
  .hud-status { font-size: 12px; }
  .blind-tip { font-size: 10px; top: calc(max(10px, env(safe-area-inset-top)) + 46px); }
  .bet-panel { bottom: var(--hud-panel-bottom-sm, 78px); padding: 10px 12px; max-width: 92vw; }
  .chip { min-width: 40px; height: 40px; font-size: 16px; }
  .me-bar { padding: 6px 12px calc(6px + env(safe-area-inset-bottom)); }
  .spec-out, .spec-text .spec-hint { display: none; }
  .spec { gap: 4px; }
  .spec-arrow { width: 30px; height: 30px; }
  .spec-text b { font-size: 14px; max-width: 9ch; }
  .hearts { font-size: 11px; }
  .hud-avatar { width: 32px; height: 32px; font-size: 12px; }
}
</style>
