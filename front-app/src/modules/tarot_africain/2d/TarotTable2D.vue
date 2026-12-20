<script setup lang="ts">
/**
 * Table 2D du Tarot Africain : même entrée (GameState) et même sortie (`play`) que la scène 3D,
 * pour que les joueurs 2D et 3D partagent la même partie. Le HUD (tour, minuteur, annonces,
 * Excuse, fin de manche) est commun aux deux vues et posé par-dessus par la vue parente.
 *
 * Disposition identique à la 3D : le joueur local en bas, les autres répartis autour de la table
 * selon le même angle de siège.
 */
import { computed } from 'vue'
import type { CardId, GameState } from '../3d/game/types'
import { isHidden } from '../3d/game/types'
import { TAROT_CARDS } from '../data/cards'
import { BACK_IMAGE, faceUrl } from '../3d/three/cardArt'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ game: GameState; canPlay: boolean }>()
const emit = defineEmits<{ play: [id: string] }>()

/* ---------------- Cartes : identifiant → illustration ----------------
   Faces : même dessin que la vue 3D (cardArt.ts) ; dos : image dos.webp (commun aux 2 vues). */
const byValue = new Map<number | null, string>(
  TAROT_CARDS.map((c) => [c.value, c.name]),
)

type CardView = { src: string; name: string }
function card(id: CardId): CardView {
  if (isHidden(id)) return { src: BACK_IMAGE, name: 'Carte cachée' }
  // 'E0' / 'E22' : Excuse posée, sa face affiche la valeur choisie
  const name = id[0] === 'E' ? byValue.get(null) : byValue.get(Number(id))
  return { src: faceUrl(id), name: name ?? id }
}

/* ---------------- Sièges : même angle que la scène 3D ---------------- */
function seatAngle(i: number) {
  const n = props.game.players.length
  // signe − : le joueur suivant est à MA GAUCHE → on joue dans le sens des aiguilles d'une montre
  return -((i - props.game.me + n) % n) / n * Math.PI * 2
}
/** Position (en % de la zone de table) : angle 0 = joueur local, en bas ; l'angle croît vers la droite. */
function seatPos(i: number, rx: number, ry: number) {
  const a = seatAngle(i)
  return { x: 50 + Math.sin(a) * rx, y: 50 + Math.cos(a) * ry }
}

const activePhase = computed(() => ['betting', 'playing', 'excuse'].includes(props.game.phase))

const opponents = computed(() =>
  props.game.players
    .map((p, i) => ({ p, i, pos: seatPos(i, 40, 44) }))
    .filter(({ i }) => i !== props.game.me),
)

/* ---------------- Pli en cours ---------------- */
const winningCard = computed(() => {
  const g = props.game
  if (g.phase !== 'trickEnd' || !g.trick.length) return null
  return g.trick.reduce((a, b) => (b.value > a.value ? b : a)).card
})
const trick = computed(() =>
  props.game.trick.map((t, k) => ({
    ...t,
    k,
    view: card(t.card),
    pos: seatPos(t.player, 17, 20),
    color: props.game.players[t.player]?.color ?? '#fff',
  })),
)

/* ---------------- Main du joueur local ---------------- */
const myHand = computed(() => props.game.players[props.game.me]?.hand ?? [])
// Mode simultané : « à moi » = phase de jeu et je n'ai pas encore posé.
const seatActive = (i: number) => props.game.simultaneous && props.game.phase === 'playing'
  ? !props.game.trick.some((t) => t.player === i)
  : props.game.current === i && activePhase.value
const myTurn = computed(() => props.game.simultaneous && props.game.phase === 'playing'
  ? !props.game.iCommitted
  : props.game.current === props.game.me && activePhase.value)
function fanStyle(k: number, n: number) {
  const mid = (n - 1) / 2
  const spread = Math.min(8, 40 / Math.max(1, n)) // degrés entre deux cartes
  const rot = (k - mid) * spread
  const lift = Math.abs(k - mid) * Math.abs(k - mid) * 2.2
  return { transform: `translateY(${lift}px) rotate(${rot}deg)`, zIndex: k }
}
function onCard(id: CardId) {
  if (props.canPlay) emit('play', id)
}

const initials = (name: string) => name.slice(0, 2).toUpperCase()
</script>

<template>
  <div class="table2d">
    <div class="felt" />

    <!-- Zone de table : adversaires autour, pli au centre -->
    <div class="area">
      <div
        v-for="{ p, i, pos } in opponents"
        :key="p.id"
        class="seat"
        :class="{
          active: seatActive(i),
          won: game.phase === 'trickEnd' && game.lastTrickWinner === i,
          out: p.eliminated,
        }"
        :style="{ left: `clamp(64px, ${pos.x}%, calc(100% - 64px))`, top: `${pos.y}%` }"
      >
        <!-- manche à 1 carte : la carte de l'adversaire est visible (face), sinon des dos -->
        <div class="backs" :class="{ blind: game.blind }" aria-hidden="true">
          <img
            v-for="(id, k) in p.hand" :key="id" :src="card(id).src" alt=""
            :style="{ transform: `translateX(${(k - (p.hand.length - 1) / 2) * 9}px) rotate(${(k - (p.hand.length - 1) / 2) * 6}deg)` }"
          />
        </div>
        <div class="plate" :class="{ away: p.away }">
          <span class="dot" :style="{ background: p.away ? 'var(--color-mist-700)' : p.color }"><VIcon v-if="p.away" name="robot" /><template v-else>{{ initials(p.name) }}</template></span>
          <span class="name">{{ p.name }}<span v-if="p.away && !p.isBot" class="ai-tag">IA</span></span>
          <span v-if="game.dealer === i" class="dealer" title="Donneur">D</span>
        </div>
        <div class="stats">
          <span class="lives">{{ p.lives }} <VIcon name="heart" /></span>
          <span v-if="p.bet !== null">Pari {{ p.bet }} · Plis {{ p.tricks }}</span>
        </div>
      </div>

      <!-- Pli : chaque carte est posée du côté de celui qui l'a jouée -->
      <div
        v-for="t in trick"
        :key="t.card"
        class="trick-card"
        :class="{ winner: t.card === winningCard }"
        :style="{ left: `${t.pos.x}%`, top: `${t.pos.y}%`, '--owner': t.color, zIndex: 10 + t.k }"
      >
        <img :src="t.view.src" :alt="t.view.name" />
      </div>
    </div>

    <!-- Main du joueur local -->
    <div class="hand" :class="{ playable: canPlay, 'my-turn': myTurn }">
      <button
        v-for="(id, k) in myHand"
        :key="id"
        class="hand-card"
        :style="fanStyle(k, myHand.length)"
        :disabled="!canPlay"
        :aria-label="`Jouer ${card(id).name}`"
        @click="onCard(id)"
      >
        <img :src="card(id).src" :alt="card(id).name" draggable="false" />
      </button>
    </div>
  </div>
</template>

<style scoped>
.table2d {
  position: absolute; inset: 0; overflow: hidden;
  /* tailles partagées avec la vue parente (main + panneau d'annonce du HUD) */
  --card-w: clamp(58px, 11vw, 96px);
  --card-h: calc(var(--card-w) * 1.46); /* proportions des faces dessinées (256×372) */
  --bar-h: 64px;
  user-select: none; -webkit-user-select: none;
  -webkit-tap-highlight-color: transparent;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif;
  color: var(--color-parchment-50);
}
.felt {
  position: absolute; inset: 0;
  background:
    radial-gradient(ellipse at 50% 45%, color-mix(in srgb, var(--color-white) 7%, transparent), transparent 60%),
    radial-gradient(ellipse at 50% 50%, var(--color-jade-800) 0%, var(--color-jade-800) 55%, var(--color-jade-950) 100%);
}
.felt::after {
  content: ''; position: absolute; inset: 14px 10px calc(var(--bar-h) + 6px);
  border: 2px solid color-mix(in srgb, var(--color-gold-300) 35%, transparent); border-radius: 40% / 30%;
  pointer-events: none;
}

/* Zone de jeu (au-dessus de la main, sous le bandeau du tour) */
.area {
  position: absolute; left: 8px; right: 8px;
  top: calc(max(10px, env(safe-area-inset-top)) + 64px);
  bottom: calc(var(--bar-h) + var(--card-h) + 26px);
}

/* Adversaires */
.seat {
  position: absolute; transform: translate(-50%, -50%);
  display: flex; flex-direction: column; align-items: center; gap: 3px;
  transition: opacity .3s, filter .3s;
}
.backs { position: relative; height: calc(var(--card-w) * .62); width: calc(var(--card-w) * .4); margin-bottom: 2px; }
.backs.blind { height: calc(var(--card-w) * .95); width: calc(var(--card-w) * .65); }
.backs.blind img { width: calc(var(--card-w) * .65); box-shadow: 0 0 0 2px color-mix(in srgb, var(--color-gold-300) 70%, transparent), 0 2px 6px color-mix(in srgb, var(--color-black) 60%, transparent); }
.backs img {
  position: absolute; left: 0; bottom: 0; width: calc(var(--card-w) * .4);
  border-radius: 3px; box-shadow: 0 1px 3px color-mix(in srgb, var(--color-black) 50%, transparent); transform-origin: 50% 100%;
}
.plate {
  display: flex; align-items: center; gap: 6px;
  padding: 3px 9px 3px 3px; border-radius: 6px;
  background: color-mix(in srgb, var(--color-jade-950) 90%, transparent); border: 1px solid var(--color-mist-600);
  font-size: 12px; white-space: nowrap; max-width: 150px;
  transition: border-color .3s, box-shadow .3s;
}
.seat.active .plate { border-color: var(--color-gold-300); box-shadow: 0 0 14px color-mix(in srgb, var(--color-gold-300) 60%, transparent); }
.seat.won .plate { border-color: var(--color-jade-300); box-shadow: 0 0 14px color-mix(in srgb, var(--color-jade-300) 60%, transparent); }
.seat.out { opacity: .45; filter: grayscale(1); }
.dot { width: 22px; height: 22px; border-radius: 50%; display: grid; place-items: center; font-size: 10px; font-weight: 700; color: var(--color-white); flex-shrink: 0; }
.name { font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
.plate.away { border-color: var(--color-mist-500); border-style: dashed; }
.ai-tag { margin-left: 5px; padding: 0 5px; border-radius: 4px; background: var(--color-mist-700); color: var(--color-mist-300); font-size: 9px; font-weight: 800; }
.dealer { width: 16px; height: 16px; border-radius: 50%; background: var(--color-gold-300); color: var(--color-jade-950); font-size: 10px; font-weight: 800; display: grid; place-items: center; }
.stats { display: flex; gap: 6px; font-size: 11px; padding: 1px 8px; border-radius: 10px; background: color-mix(in srgb, var(--color-jade-950) 80%, transparent); color: var(--color-gold-300); white-space: nowrap; }
.lives { color: var(--color-ruby-300); font-weight: 700; }

/* Pli */
.trick-card {
  position: absolute; width: calc(var(--card-w) * .9);
  transform: translate(-50%, -50%);
  border-radius: 6px; outline: 2px solid var(--owner); outline-offset: 1px;
  box-shadow: 0 4px 12px color-mix(in srgb, var(--color-black) 45%, transparent);
  animation: drop .3s ease-out;
  transition: transform .25s, box-shadow .25s;
}
.trick-card img { display: block; width: 100%; border-radius: 6px; }
.trick-card.winner { transform: translate(-50%, -50%) scale(1.08); box-shadow: 0 0 0 3px var(--color-jade-300), 0 0 22px color-mix(in srgb, var(--color-jade-300) 70%, transparent); }
@keyframes drop { from { opacity: 0; transform: translate(-50%, -50%) scale(1.25); } }

/* Main */
.hand {
  position: absolute; left: 0; right: 0; bottom: calc(var(--bar-h) + 12px);
  display: flex; justify-content: center; align-items: flex-end;
  height: var(--card-h); padding: 0 8px;
}
.hand-card {
  width: var(--card-w); margin: 0 calc(var(--card-w) * -.14);
  padding: 0; border: none; background: none; border-radius: 7px;
  transform-origin: 50% 120%;
  transition: transform .18s ease, filter .2s, box-shadow .2s;
  box-shadow: 0 4px 12px color-mix(in srgb, var(--color-black) 50%, transparent);
  cursor: default;
}
.hand-card img { display: block; width: 100%; border-radius: 7px; pointer-events: none; }
.hand-card:disabled { filter: brightness(.82); }
.hand.playable .hand-card { cursor: pointer; filter: none; }
.hand.playable .hand-card:hover, .hand.playable .hand-card:focus-visible {
  translate: 0 -18px; box-shadow: 0 0 0 3px var(--color-gold-300), 0 10px 22px color-mix(in srgb, var(--color-black) 55%, transparent);
  outline: none;
}
.hand.my-turn::before {
  content: ''; position: absolute; left: 50%; bottom: -6px; width: min(520px, 90%); height: 30px;
  transform: translateX(-50%); border-radius: 50%;
  background: radial-gradient(ellipse, color-mix(in srgb, var(--color-gold-300) 35%, transparent), transparent 70%);
  pointer-events: none;
}

@media (max-width: 820px) {
  .table2d { --bar-h: 54px; }
  .plate { font-size: 10px; max-width: 120px; }
  .dot { width: 18px; height: 18px; font-size: 9px; }
  .stats { font-size: 10px; }
}
</style>
