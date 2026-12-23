<script setup lang="ts">
/**
 * Table 2D du Tarot Africain : même entrée (GameState) et même sortie (`play`) que la scène 3D,
 * pour que les joueurs 2D et 3D partagent la même partie. Le HUD (tour, minuteur, annonces,
 * Excuse, fin de manche) est commun aux deux vues et posé par-dessus par la vue parente.
 *
 * Disposition identique à la 3D : le joueur local en bas, les autres répartis autour de la table
 * selon le même angle de siège. Vue de dessus de la pièce choisie (sol, tapis : cf. RoomTable2D) ;
 * chaque adversaire est un médaillon posé sur le bord de la table, ses cartes en éventail devant lui.
 *
 * Tailles adaptées à l'écran (avec des bornes) : cartes, médaillons et textes suivent la place
 * disponible ; téléphone couché (peu de hauteur) : la table monte tout en haut, entre les boutons.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import type { CardId, GameState } from '../3d/game/types'
import { isHidden } from '../3d/game/types'
import { TAROT_CARDS } from '../data/cards'
import { BACK_IMAGE, faceUrl } from '../3d/three/cardArt'
import VIcon from '@/components/VIcon.vue'
import RoomTable2D from '@/core/table2d/RoomTable2D.vue'

const props = defineProps<{ game: GameState; canPlay: boolean; room?: string }>()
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
/** Position sur une ellipse (en px dans le tapis w × h) : angle 0 = joueur local, en bas ; l'angle croît vers la droite. */
function seatPos(i: number, w: number, h: number, rx: number, ry: number) {
  const a = seatAngle(i)
  return { x: w / 2 + Math.sin(a) * rx, y: h / 2 + Math.cos(a) * ry }
}
const clamp = (v: number, lo: number, hi: number) => Math.min(hi, Math.max(lo, v))

/* ---------------- Tailles selon l'écran ---------------- */
const view = ref({ w: window.innerWidth, h: window.innerHeight })
const onResize = () => { view.value = { w: window.innerWidth, h: window.innerHeight } }
onMounted(() => window.addEventListener('resize', onResize))
onBeforeUnmount(() => window.removeEventListener('resize', onResize))
const ui = computed(() => {
  const { w, h } = view.value
  // même formule que .mode-2d de TarotGame.vue (panneau d'annonce au-dessus de la main)
  const cardW = clamp(Math.min(w * .12, h * .14), 54, 116)
  const medal = clamp(cardW * .5, 32, 56)
  const font = clamp(cardW * .13, 10, 14)
  return { cardW, medal, font, short: h < 520 && w > h }
})
const uiVars = computed(() => ({
  '--card-w': `${ui.value.cardW}px`,
  '--medal': `${ui.value.medal}px`,
  '--ui-font': `${ui.value.font}px`,
}))

/**
 * Place d'un adversaire (centre de son médaillon, en px dans le tapis) : les sièges sont répartis à
 * intervalles égaux sur le tour de la table, en partant du milieu du bas (moi) vers la gauche (le
 * joueur suivant est à ma gauche, comme en 3D). Collés au bord pour laisser le centre libre, sans
 * déborder du tapis, ni sur ma main (en bas), ni sous le bandeau du tour (téléphone couché).
 */
function rimPos(i: number, w: number, h: number) {
  const { cardW, medal, font, short } = ui.value
  const n = props.game.players.length
  let d = ((i - props.game.me + n) % n) / n * 2 * (w + h)
  let x: number, y: number
  if (d <= w / 2) { x = w / 2 - d; y = h }
  else if ((d -= w / 2) <= h) { x = 0; y = h - d }
  else if ((d -= h) <= w) { x = d; y = 0 }
  else if ((d -= w) <= h) { x = w; y = d }
  else { x = w - (d - h); y = h }
  // place prise sous le centre du médaillon : cartes, nom, deux lignes de stats
  const miniH = cardW * .34 * 1.46
  const below = medal * .24 + miniH + font * 1.5 + 6 + font * 2.7 + 4 + 10
  const half = Math.max(medal / 2, font * 4.6) + 4
  x = clamp(x, half, w - half)
  y = clamp(y, medal * .1, h - below)
  // ma main occupe le milieu du bas
  const hand = (myHand.value.length * .72 + .28) * cardW / 2 + half
  if (y > h - below - medal && Math.abs(x - w / 2) < hand) x = w / 2 + Math.sign(x - w / 2 || 1) * hand
  // téléphone couché : le bandeau du tour descend sur le haut de la table
  if (short && Math.abs(x - w / 2) < 120 + half) y = Math.max(y, 58)
  return { x: clamp(x, half, w - half), y }
}

const activePhase = computed(() => ['betting', 'playing', 'excuse'].includes(props.game.phase))

const opponents = (w: number, h: number) =>
  props.game.players
    .map((p, i) => ({ p, i, pos: rimPos(i, w, h) }))
    .filter(({ i }) => i !== props.game.me)

/* ---------------- Pli en cours ---------------- */
const winningCard = computed(() => {
  const g = props.game
  if (g.phase !== 'trickEnd' || !g.trick.length) return null
  return g.trick.reduce((a, b) => (b.value > a.value ? b : a)).card
})
const trick = (w: number, h: number) => {
  // téléphone couché : ma main est posée sur le bas du tapis, le pli se centre sur la place restante
  const free = ui.value.short ? h - ui.value.cardW * 1.46 * .75 : h
  return props.game.trick.map((t, k) => ({
    ...t,
    k,
    view: card(t.card),
    pos: seatPos(t.player, w, free, Math.min(w * .24, ui.value.cardW * 1.6), Math.min(free * .22, ui.value.cardW * 1.3)),
    color: props.game.players[t.player]?.color ?? '#fff',
  }))
}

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
  <div class="table2d" :class="{ short: ui.short }" :style="uiVars">
    <RoomTable2D :room="room" v-slot="{ w, h }">
      <!-- adversaires sur le bord de la table, pli au centre -->
      <template v-if="w">
        <div
          v-for="{ p, i, pos } in opponents(w, h)"
          :key="p.id"
          class="seat"
          :class="{
            active: seatActive(i),
            won: game.phase === 'trickEnd' && game.lastTrickWinner === i,
            out: p.eliminated,
            blind: game.blind,
          }"
          :style="{ left: `${pos.x}px`, top: `${pos.y}px` }"
        >
          <div class="medal" :class="{ away: p.away }" :style="{ '--seat': p.away ? 'var(--color-mist-700)' : p.color }">
            <span class="initials"><VIcon v-if="p.away" name="robot" /><template v-else>{{ initials(p.name) }}</template></span>
            <span v-if="game.dealer === i" class="dealer" title="Donneur">D</span>
            <!-- manche à 1 carte : la carte de l'adversaire est visible (face), sinon des dos -->
            <div class="backs" :class="{ blind: game.blind }" aria-hidden="true">
              <img
                v-for="(id, k) in p.hand" :key="id" :src="card(id).src" alt=""
                :style="{ transform: `translateX(${(k - (p.hand.length - 1) / 2) * 7}px) rotate(${(k - (p.hand.length - 1) / 2) * 7}deg)` }"
              />
            </div>
          </div>
          <div class="plate">
            <span class="name">{{ p.name }}<span v-if="p.away && !p.isBot" class="ai-tag">IA</span></span>
          </div>
          <div class="stats">
            <span class="lives">{{ p.lives }} <VIcon name="heart" /></span>
            <span v-if="activePhase || p.bet !== null" class="bet">Pari {{ p.bet ?? '–' }} <span class="sep">·</span> Plis {{ p.tricks }}</span>
          </div>
        </div>

        <!-- Pli : chaque carte est posée du côté de celui qui l'a jouée -->
        <div
          v-for="t in trick(w, h)"
          :key="t.card"
          class="trick-card"
          :class="{ winner: t.card === winningCard }"
          :style="{ left: `${t.pos.x}px`, top: `${t.pos.y}px`, '--owner': t.color, zIndex: 10 + t.k }"
        >
          <img :src="t.view.src" :alt="t.view.name" />
        </div>
      </template>
    </RoomTable2D>

    <!-- Main du joueur local, à cheval sur le bord de la table -->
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
  --card-w: 58px; /* recalculé selon l'écran (cf. ui) */
  --card-h: calc(var(--card-w) * 1.46); /* proportions des faces dessinées (256×372) */
  --bar-h: 64px;
  user-select: none; -webkit-user-select: none;
  -webkit-tap-highlight-color: transparent;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif;
  color: var(--color-parchment-50);
}
/* Table : sous le bandeau du tour, son bas passe sous ma main */
.table2d :deep(.room2d) {
  --table-top: calc(max(10px, env(safe-area-inset-top)) + 84px);
  --table-bottom: calc(var(--bar-h) + var(--card-h) * .5 + 8px);
  --table-side: max(10px, calc(50% - 760px));
}
/* téléphone couché : la table prend toute la hauteur (du haut jusqu'au bandeau du joueur, ma main
   posée sur le tapis), entre les boutons de gauche et le bord droit */
.table2d.short :deep(.room2d) {
  --table-top: calc(max(6px, env(safe-area-inset-top)) + 4px);
  --table-bottom: calc(var(--bar-h) + 4px);
  --table-side: calc(max(8px, env(safe-area-inset-left), env(safe-area-inset-right)) + 52px);
}

/* Adversaires : le point d'ancrage est le centre du médaillon */
.seat {
  --mini-h: calc(var(--card-w) * .34 * 1.46); /* hauteur d'un dos de carte */
  position: absolute; transform: translate(-50%, calc(var(--medal) / -2));
  display: flex; flex-direction: column; align-items: center; gap: 3px;
  transition: opacity .3s, filter .3s;
}
.medal {
  position: relative; width: var(--medal); height: var(--medal); border-radius: 50%;
  display: grid; place-items: start center;
  background: var(--seat); color: var(--color-white);
  font-size: calc(var(--medal) * .32); font-weight: 700; text-shadow: 0 1px 2px rgba(0, 0, 0, .5);
  /* cadre : bois sombre et filet doré */
  box-shadow: 0 0 0 3px #3a2414, 0 0 0 4px color-mix(in srgb, var(--color-gold-300) 70%, transparent), 0 4px 10px rgba(0, 0, 0, .55);
  transition: box-shadow .3s;
}
.medal.away { color: var(--color-mist-300); }
/* initiales dans le haut du médaillon : les cartes couvrent le bas */
.initials { margin-top: calc(var(--medal) * .2); line-height: 1; }
.seat.active .medal { box-shadow: 0 0 0 3px #3a2414, 0 0 0 5px var(--color-gold-300), 0 0 18px 4px color-mix(in srgb, var(--color-gold-300) 65%, transparent); }
.seat.won .medal { box-shadow: 0 0 0 3px #3a2414, 0 0 0 5px var(--color-jade-300), 0 0 18px 4px color-mix(in srgb, var(--color-jade-300) 65%, transparent); }
.seat.out { opacity: .45; filter: grayscale(1); }
.dealer {
  position: absolute; top: -6px; right: -8px; z-index: 2;
  width: calc(var(--medal) * .42); height: calc(var(--medal) * .42); border-radius: 50%; background: var(--color-gold-300); color: var(--color-jade-950);
  font-size: calc(var(--medal) * .25); font-weight: 800; display: grid; place-items: center; text-shadow: none;
  box-shadow: 0 1px 3px rgba(0, 0, 0, .5);
}
/* dos de cartes en éventail devant le bas du médaillon */
.backs { position: absolute; left: 50%; top: 74%; width: calc(var(--card-w) * .34); height: 0; transform: translateX(-50%); z-index: 1; }
.backs img {
  position: absolute; left: 0; top: 0; width: calc(var(--card-w) * .34);
  border-radius: 3px; box-shadow: 0 1px 3px color-mix(in srgb, var(--color-black) 55%, transparent); transform-origin: 50% 100%;
}
.backs.blind { width: calc(var(--card-w) * .6); }
.seat.blind { --mini-h: calc(var(--card-w) * .6 * 1.46); }
.backs.blind img { width: calc(var(--card-w) * .6); box-shadow: 0 0 0 2px color-mix(in srgb, var(--color-gold-300) 70%, transparent), 0 2px 6px color-mix(in srgb, var(--color-black) 60%, transparent); }
.plate {
  /* sous les cartes, qui dépassent du médaillon */
  margin-top: calc(var(--mini-h) - var(--medal) * .26 + 3px);
  padding: 2px 9px; border-radius: 6px; max-width: calc(var(--ui-font) * 10);
  background: color-mix(in srgb, var(--color-ink-975) 82%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 35%, transparent);
  font-size: var(--ui-font); white-space: nowrap;
}
.name { display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
.ai-tag { margin-left: 5px; padding: 0 5px; border-radius: 4px; background: var(--color-mist-700); color: var(--color-mist-300); font-size: 9px; font-weight: 800; }
.stats {
  display: flex; flex-direction: column; align-items: center; gap: 0; font-size: calc(var(--ui-font) - 1px); line-height: 1.35; padding: 1px 8px; border-radius: 8px;
  background: color-mix(in srgb, var(--color-ink-975) 70%, transparent); color: var(--color-gold-300); white-space: nowrap;
}
.stats .sep { opacity: .5; }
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
}
</style>
