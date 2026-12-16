<script setup lang="ts">
/**
 * « Le Dernier Verre » — BAC À SABLE (premier jet).
 * Prototype 100 % local pour essayer la mécanique : toi (en bas) contre 3 bots.
 * Aucune requête backend ; toute la logique est dans ../engine.ts.
 */
import { computed, onBeforeUnmount, onMounted, reactive } from 'vue'
import {
  createGame, play, challenge, continueAfterReveal, botAction, player,
  RANK_LABEL, RANK_PIP, STAGES, comaChance,
  type Card, type State,
} from '../engine'

const game = reactive<State>(createGame())
const selected = reactive<Set<string>>(new Set())

const name = (i: number) => player(game, i).name

/* ---------------- Pilotage du tour (bots + révélation) ---------------- */
let timer: ReturnType<typeof setTimeout> | undefined
function clearTimer() { if (timer) { clearTimeout(timer); timer = undefined } }

function drive() {
  clearTimer()
  if (game.phase === 'reveal') {
    timer = setTimeout(() => { continueAfterReveal(game); drive() }, 2300)
  } else if (game.phase === 'playing') {
    const p = player(game, game.current)
    if (!p.isHuman && !p.out) {
      timer = setTimeout(() => { botAction(game); drive() }, 850)
    }
    // tour de l'humain : on attend son action (qui rappellera drive())
  }
}

onMounted(drive)
onBeforeUnmount(clearTimer)

/* ---------------- Vue joueur ---------------- */
const me = computed(() => player(game, 0))
const myTurn = computed(() => game.phase === 'playing' && game.current === 0 && !me.value.out)
const canChallenge = computed(() => myTurn.value && !!game.lastPlay && !game.firstOfRound)
const canPlay = computed(() => myTurn.value && selected.size >= 1 && selected.size <= 3)
const opponents = computed(() => game.players.slice(1))
const currentName = computed(() => name(game.current))

const lastClaim = computed(() =>
  game.lastPlay ? { name: name(game.lastPlay.by), count: game.lastPlay.count } : null,
)
const revealView = computed(() => {
  const r = game.reveal
  if (!r) return null
  return { truthful: r.truthful, cards: r.play.cards, loserName: name(r.loser), drunkTo: r.drunkTo, coma: r.coma }
})
const winnerName = computed(() => (game.winner != null ? name(game.winner) : ''))

/* Flou / tremblement : montent avec MON ivresse (handicap bien réel). */
const myDrunk = computed(() => me.value.drunk)
const feltBlur = computed(() => `blur(${(myDrunk.value * 1.2).toFixed(2)}px)`)
const handBlur = computed(() => `blur(${(myDrunk.value * 0.5).toFixed(2)}px)`)
const shaking = computed(() => !me.value.out && myDrunk.value >= 2)

function toggle(id: string) {
  if (!myTurn.value) return
  if (selected.has(id)) selected.delete(id)
  else if (selected.size < 3) selected.add(id)
}
function doPlay() {
  if (!canPlay.value) return
  play(game, [...selected])
  selected.clear()
  drive()
}
function doChallenge() {
  if (!canChallenge.value) return
  selected.clear()
  challenge(game)
  drive()
}
function replay() {
  clearTimer()
  selected.clear()
  Object.assign(game, createGame())
  drive()
}

/* ---------------- Rendu cartes ---------------- */
const cardClass = (c: Card) => ['card', `rank-${c.rank}`]
const validInReveal = (c: Card): 'ok' | 'ko' =>
  c.rank === game.tableRank || c.rank === 'joker' ? 'ok' : 'ko'
const initials = (n: string) => n.slice(0, 2).toUpperCase()
</script>

<template>
  <div class="ldv" :class="{ shake: shaking }" :style="{ '--shake': String(Math.min(myDrunk, 6)) }">
    <!-- Bandeau -->
    <header class="top">
      <div class="brand">
        <span class="glass">🍸</span>
        <div>
          <h1>Le Dernier Verre</h1>
          <p class="sub">Bluff &amp; ivresse · toi contre 3 bots</p>
        </div>
      </div>
      <div class="roundinfo">
        <span class="pill">Manche {{ game.round }}</span>
        <span class="pill rank">Rang : <strong>{{ RANK_LABEL[game.tableRank] }}</strong></span>
        <button class="ghost" @click="replay">Rejouer</button>
      </div>
    </header>

    <!-- Table (floutée selon mon ivresse) -->
    <section class="felt" :style="{ filter: feltBlur }">
      <div class="opponents">
        <div
          v-for="(p, i) in opponents" :key="p.id"
          class="seat"
          :class="{ active: game.current === i + 1 && game.phase === 'playing', out: p.out }"
        >
          <div class="avatar">{{ p.out ? '💤' : initials(p.name) }}</div>
          <div class="who">
            <span class="name">{{ p.name }}</span>
            <span class="stage" :class="{ danger: p.drunk >= 4 }">{{ STAGES[p.drunk] }} · {{ p.drunk }}/6</span>
          </div>
          <div class="mugs" aria-hidden="true">
            <span v-for="n in 6" :key="n" class="mug" :class="{ on: n <= p.drunk }">🍺</span>
          </div>
          <div class="backs" aria-hidden="true">
            <span v-for="n in p.hand.length" :key="n" class="minicard" />
          </div>
        </div>
      </div>

      <!-- Centre : pose en cours / révélation -->
      <div class="center">
        <div v-if="revealView" class="reveal">
          <p class="verdict" :class="revealView.truthful ? 'truth' : 'lie'">
            {{ revealView.truthful ? 'C\'était VRAI' : 'BLUFF démasqué' }}
          </p>
          <div class="cards">
            <div v-for="c in revealView.cards" :key="c.id" :class="[...cardClass(c), 'face', validInReveal(c)]">
              <span class="pip">{{ RANK_PIP[c.rank] }}</span>
              <span class="lbl">{{ RANK_LABEL[c.rank] }}</span>
            </div>
          </div>
          <p class="drinks">
            🍺 {{ revealView.loserName }} boit — <strong>{{ STAGES[revealView.drunkTo] }}</strong>
            ({{ revealView.drunkTo }}/6)
            <span v-if="revealView.coma" class="coma"> → COMA 💀</span>
          </p>
        </div>

        <div v-else-if="lastClaim" class="lastplay">
          <div class="cards">
            <div v-for="n in lastClaim.count" :key="n" class="card back" />
          </div>
          <p class="claim">
            {{ lastClaim.name }} annonce
            <strong>{{ lastClaim.count }} × {{ RANK_LABEL[game.tableRank] }}</strong>
          </p>
        </div>

        <p v-else class="hint">Nouvelle manche — {{ currentName }} ouvre le bal.</p>
      </div>
    </section>

    <!-- Ma zone -->
    <footer class="handbar">
      <div class="mystate">
        <span class="stage" :class="{ danger: myDrunk >= 4 }">{{ STAGES[myDrunk] }}</span>
        <span class="risk">Prochain verre : coma {{ Math.round(comaChance(myDrunk + 1) * 100) }}%</span>
      </div>

      <div class="hand" :style="{ filter: handBlur }">
        <button
          v-for="c in me.hand" :key="c.id"
          :class="[...cardClass(c), 'face', { picked: selected.has(c.id) }]"
          :disabled="!myTurn"
          @click="toggle(c.id)"
        >
          <span class="pip">{{ RANK_PIP[c.rank] }}</span>
          <span class="lbl">{{ RANK_LABEL[c.rank] }}</span>
        </button>
        <p v-if="!me.hand.length" class="empty">Plus de cartes en main.</p>
      </div>

      <div class="actions">
        <button class="play" :disabled="!canPlay" @click="doPlay">
          Jouer {{ selected.size ? `(${selected.size})` : '' }} · « {{ RANK_LABEL[game.tableRank] }} »
        </button>
        <button class="liar" :disabled="!canChallenge" @click="doChallenge">Menteur !</button>
      </div>
    </footer>

    <!-- Journal -->
    <aside class="log">
      <p v-for="e in game.log" :key="e.id" :class="['line', e.kind]">{{ e.text }}</p>
    </aside>

    <!-- Overlays -->
    <div v-if="game.phase === 'gameOver'" class="overlay">
      <div class="panel">
        <h2 v-if="game.winner === 0">🏆 Tu es le dernier debout !</h2>
        <h2 v-else-if="game.winner != null">{{ winnerName }} gagne la tournée.</h2>
        <h2 v-else>Tout le monde au tapis…</h2>
        <button class="play" @click="replay">Rejouer</button>
      </div>
    </div>
    <div v-else-if="me.out" class="spectator">💤 Tu es dans le coma — tu regardes la fin de la soirée…</div>
  </div>
</template>

<style scoped>
.ldv {
  min-height: 100dvh;
  display: grid;
  grid-template-areas: 'top top' 'felt log' 'hand log';
  grid-template-columns: 1fr 15rem;
  grid-template-rows: auto 1fr auto;
  gap: 0.75rem;
  padding: 1rem;
  background: radial-gradient(120% 80% at 50% 0%, var(--color-ink-900), var(--color-ink-975)) fixed;
  color: var(--color-parchment-100);
  font-family: inherit;
}
@media (max-width: 820px) {
  .ldv { grid-template-areas: 'top' 'felt' 'hand' 'log'; grid-template-columns: 1fr; }
  .log { max-height: 8rem; }
}

/* Tremblement d'ivrogne (désactivé si l'utilisateur réduit les animations) */
@media (prefers-reduced-motion: no-preference) {
  .ldv.shake { animation: tipsy calc(1.1s - var(--shake) * 0.12s) ease-in-out infinite; }
  @keyframes tipsy {
    0%, 100% { transform: translate(0, 0) rotate(0deg); }
    25% { transform: translate(calc(var(--shake) * 0.6px), calc(var(--shake) * -0.4px)) rotate(calc(var(--shake) * 0.06deg)); }
    75% { transform: translate(calc(var(--shake) * -0.6px), calc(var(--shake) * 0.4px)) rotate(calc(var(--shake) * -0.06deg)); }
  }
}

/* Bandeau */
.top { grid-area: top; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
.brand { display: flex; align-items: center; gap: 0.75rem; }
.brand .glass { font-size: 2rem; }
.top h1 { margin: 0; font-size: 1.35rem; color: var(--color-gold-200); letter-spacing: 0.02em; }
.sub { margin: 0; font-size: 0.8rem; color: var(--color-parchment-400); }
.roundinfo { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
.pill { background: var(--color-ink-950); border: 1px solid var(--color-ink-700); border-radius: 999px; padding: 0.3rem 0.7rem; font-size: 0.85rem; }
.pill.rank strong { color: var(--color-ember-300); }
.ghost { background: transparent; border: 1px solid var(--color-ink-600); color: var(--color-parchment-200); border-radius: 8px; padding: 0.35rem 0.7rem; cursor: pointer; }
.ghost:hover { border-color: var(--color-ember-400); }

/* Table */
.felt {
  grid-area: felt;
  border-radius: 18px;
  padding: 1rem;
  background: radial-gradient(90% 70% at 50% 40%, var(--color-ruby-900), var(--color-ink-975));
  border: 1px solid var(--color-ink-700);
  box-shadow: inset 0 0 60px rgba(0, 0, 0, 0.6);
  display: flex; flex-direction: column; gap: 1rem;
  transition: filter 0.6s ease;
}
.opponents { display: flex; justify-content: space-around; gap: 0.75rem; flex-wrap: wrap; }
.seat { display: flex; flex-direction: column; align-items: center; gap: 0.3rem; min-width: 7rem; padding: 0.5rem; border-radius: 12px; transition: background 0.3s, opacity 0.3s; }
.seat.active { background: rgba(255, 137, 4, 0.14); box-shadow: 0 0 0 1px var(--color-ember-400) inset; }
.seat.out { opacity: 0.4; filter: grayscale(1); }
.avatar { width: 2.6rem; height: 2.6rem; border-radius: 50%; display: grid; place-items: center; background: var(--color-ink-900); border: 1px solid var(--color-ink-600); font-weight: 700; }
.who { text-align: center; }
.who .name { display: block; font-weight: 600; }
.stage { font-size: 0.72rem; color: var(--color-parchment-400); }
.stage.danger { color: var(--color-ruby-300); }
.mugs { display: flex; gap: 1px; font-size: 0.7rem; }
.mug { filter: grayscale(1) opacity(0.3); }
.mug.on { filter: none; }
.backs { display: flex; }
.minicard { width: 0.9rem; height: 1.3rem; margin-left: -0.4rem; border-radius: 3px; background: linear-gradient(160deg, var(--color-night-500), var(--color-night-900)); border: 1px solid var(--color-ink-600); }

/* Centre */
.center { flex: 1; display: grid; place-items: center; text-align: center; }
.hint { color: var(--color-parchment-400); }
.lastplay .cards, .reveal .cards { display: flex; gap: 0.4rem; justify-content: center; margin-bottom: 0.5rem; }
.claim { color: var(--color-parchment-200); }
.claim strong { color: var(--color-ember-300); }
.reveal .verdict { font-size: 1.3rem; font-weight: 800; margin: 0 0 0.4rem; letter-spacing: 0.04em; }
.reveal .verdict.truth { color: var(--color-jade-300); }
.reveal .verdict.lie { color: var(--color-ruby-300); }
.drinks { margin-top: 0.4rem; }
.drinks .coma { color: var(--color-ruby-300); font-weight: 700; }

/* Cartes */
.card { width: 3.1rem; height: 4.4rem; border-radius: 8px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 0.1rem; border: 1px solid var(--color-ink-700); user-select: none; }
.card.back { background: repeating-linear-gradient(45deg, var(--color-night-700) 0 6px, var(--color-night-900) 6px 12px); }
.card.face { background: var(--color-parchment-50); color: var(--color-ink-900); }
.card .pip { font-size: 1.35rem; font-weight: 800; line-height: 1; }
.card .lbl { font-size: 0.6rem; text-transform: uppercase; letter-spacing: 0.04em; }
.card.rank-as .pip { color: var(--color-sapphire-500); }
.card.rank-dame .pip { color: var(--color-ruby-600); }
.card.rank-roi .pip { color: var(--color-ink-700); }
.card.rank-joker { background: linear-gradient(160deg, var(--color-gold-100), var(--color-gold-500)); }
.card.rank-joker .pip { color: var(--color-ink-900); }
.card.ok { outline: 2px solid var(--color-jade-500); }
.card.ko { outline: 2px solid var(--color-ruby-500); }

/* Ma main */
.handbar { grid-area: hand; display: flex; flex-direction: column; gap: 0.6rem; align-items: center; }
.mystate { display: flex; gap: 0.75rem; align-items: baseline; }
.mystate .stage { font-size: 1rem; font-weight: 700; color: var(--color-ember-300); }
.mystate .stage.danger { color: var(--color-ruby-300); }
.risk { font-size: 0.78rem; color: var(--color-parchment-400); }
.hand { display: flex; gap: 0.4rem; flex-wrap: wrap; justify-content: center; min-height: 4.6rem; transition: filter 0.6s ease; }
.hand .card { cursor: pointer; transition: transform 0.12s, box-shadow 0.12s; padding: 0; }
.hand .card:hover:not(:disabled) { transform: translateY(-4px); }
.hand .card.picked { transform: translateY(-10px); box-shadow: 0 0 0 2px var(--color-ember-400), 0 6px 14px rgba(0, 0, 0, 0.5); }
.hand .card:disabled { cursor: default; opacity: 0.85; }
.empty { color: var(--color-parchment-400); }
.actions { display: flex; gap: 0.6rem; }
.actions button { border: none; border-radius: 10px; padding: 0.6rem 1.1rem; font-weight: 700; cursor: pointer; }
.actions .play { background: var(--color-ember-500); color: #fff; }
.actions .play:hover:not(:disabled) { background: var(--color-ember-400); }
.actions .liar { background: var(--color-ruby-600); color: #fff; }
.actions .liar:hover:not(:disabled) { background: var(--color-ruby-500); }
.actions button:disabled { opacity: 0.4; cursor: default; }

/* Journal */
.log { grid-area: log; overflow-y: auto; background: var(--color-ink-975); border: 1px solid var(--color-ink-700); border-radius: 12px; padding: 0.6rem; font-size: 0.78rem; display: flex; flex-direction: column; gap: 0.25rem; }
.line { margin: 0; color: var(--color-parchment-300); }
.line.drink { color: var(--color-ember-300); }
.line.coma { color: var(--color-ruby-300); font-weight: 700; }
.line.truth { color: var(--color-jade-300); }
.line.lie { color: var(--color-gold-200); }
.line.info { color: var(--color-mist-300); }

/* Overlays */
.overlay { position: fixed; inset: 0; display: grid; place-items: center; background: rgba(5, 3, 2, 0.72); backdrop-filter: blur(3px); z-index: 10; }
.panel { text-align: center; background: var(--color-ink-950); border: 1px solid var(--color-gold-500); border-radius: 16px; padding: 2rem 2.5rem; }
.panel h2 { color: var(--color-gold-200); margin-top: 0; }
.panel .play { background: var(--color-ember-500); color: #fff; border: none; border-radius: 10px; padding: 0.6rem 1.4rem; font-weight: 700; cursor: pointer; }
.spectator { position: fixed; bottom: 1rem; left: 50%; transform: translateX(-50%); background: var(--color-ink-950); border: 1px solid var(--color-ink-600); border-radius: 999px; padding: 0.5rem 1rem; font-size: 0.85rem; z-index: 9; }
</style>
