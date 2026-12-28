<script setup lang="ts">
/**
 * Table 2D du « Tonneau », sur le modèle de celle du Tarot (TarotTable2D) : vue de dessus de la pièce
 * choisie (RoomTable2D), le joueur local en bas (sa place est la barre du HUD), les autres en
 * médaillons sur le bord de la table, répartis à intervalles égaux à partir de moi vers la gauche.
 * Le tonneau est posé sur le tapis devant le joueur visé ; la vue parente fournit sa position
 * (`kegAngle`, en degrés : 90 = devant moi, +360/n = joueur suivant) et le moment de l'explosion.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import VIcon from '@/components/VIcon.vue'
import RoomTable2D from '@/core/table2d/RoomTable2D.vue'
import KegSprite from './KegSprite.vue'
import type { TonneauSeatPlayer } from '../types'

const props = defineProps<{
  players: TonneauSeatPlayer[]
  me: number
  kegAngle: number
  showKeg: boolean
  exploded: boolean
  blastSeat: number
  lit: boolean
  /** joueurs qui doivent encore choisir (surlignés, comme « à jouer » au Tarot) */
  waiting: boolean[]
  /** choix révélé par siège : '0', '+1' ou '' */
  choices: string[]
  room?: string
}>()

const clamp = (v: number, lo: number, hi: number) => Math.min(hi, Math.max(lo, v))

/* ---------------- Tailles selon l'écran (mêmes bornes que le Tarot) ---------------- */
const view = ref({ w: window.innerWidth, h: window.innerHeight })
const onResize = () => { view.value = { w: window.innerWidth, h: window.innerHeight } }
onMounted(() => window.addEventListener('resize', onResize))
onBeforeUnmount(() => window.removeEventListener('resize', onResize))
const ui = computed(() => {
  const { w, h } = view.value
  const cardW = clamp(Math.min(w * .12, h * .14), 54, 116)
  const medal = clamp(cardW * .55, 34, 60)
  const font = clamp(cardW * .13, 10, 14)
  return { medal, font, keg: clamp(cardW * .75, 44, 84), short: h < 520 && w > h }
})
const uiVars = computed(() => ({
  '--medal': `${ui.value.medal}px`,
  '--ui-font': `${ui.value.font}px`,
  '--keg': `${ui.value.keg}px`,
}))

/**
 * Point du bord de la table pour un décalage de siège (0 = moi, en bas au milieu ; 1 = joueur suivant,
 * à ma gauche…), décalage réel possible (tonneau qui roule entre deux places). Même parcours que les
 * médaillons du Tarot : le tour du rectangle, à intervalles égaux.
 */
function rimPoint(offset: number, w: number, h: number) {
  const n = props.players.length
  let d = (((offset % n) + n) % n) / n * 2 * (w + h)
  if (d <= w / 2) return { x: w / 2 - d, y: h }
  if ((d -= w / 2) <= h) return { x: 0, y: h - d }
  if ((d -= h) <= w) return { x: d, y: 0 }
  if ((d -= w) <= h) return { x: w, y: d }
  return { x: w - (d - h), y: h }
}

/** Centre du médaillon d'un adversaire, sans déborder du tapis. */
function seatPos(i: number, w: number, h: number) {
  const { medal, font } = ui.value
  const n = props.players.length
  const p = rimPoint((i - props.me + n) % n, w, h)
  const half = Math.max(medal / 2, font * 4.6) + 4
  const below = medal / 2 + font * 4.4 + 10
  return { x: clamp(p.x, half, w - half), y: clamp(p.y, medal * .6, h - below) }
}

/** Tonneau : entre le centre du tapis et le bord, devant le joueur (décalage réel pendant le roulement). */
function kegPos(w: number, h: number) {
  const n = props.players.length
  const offset = (props.kegAngle - 90) / (360 / Math.max(1, n))
  const rim = rimPoint(offset, w, h)
  // devant moi, il reste au-dessus de la barre du HUD ; devant les autres, en avant de leur médaillon
  const k = Math.abs(((offset % n) + n) % n) < .5 || Math.abs(((offset % n) + n) % n - n) < .5 ? .62 : .58
  return { x: w / 2 + (rim.x - w / 2) * k, y: h / 2 + (rim.y - h / 2) * k }
}

const opponents = (w: number, h: number) =>
  props.players.map((p, i) => ({ p, i, pos: seatPos(i, w, h) })).filter(({ i }) => i !== props.me)

const initials = (name: string) => name.slice(0, 2).toUpperCase()
</script>

<template>
  <div class="table2d" :class="{ short: ui.short }" :style="uiVars">
    <RoomTable2D :room="room" v-slot="{ w, h }">
      <template v-if="w">
        <div
          v-for="{ p, i, pos } in opponents(w, h)" :key="p.id"
          class="seat" :class="{ active: waiting[i], out: p.out, hit: exploded && blastSeat === i }"
          :style="{ left: `${pos.x}px`, top: `${pos.y}px` }"
        >
          <!-- choix révélé : au-dessus du joueur -->
          <transition name="choice">
            <span v-if="choices[i]" class="choice" :class="{ plus: choices[i] === '+1' }">{{ choices[i] }}</span>
          </transition>
          <div class="medal" :class="{ away: p.away }" :style="{ '--seat': p.away ? 'var(--color-mist-700)' : p.color }">
            <span class="initials"><VIcon v-if="p.away" name="robot" /><template v-else>{{ initials(p.name) }}</template></span>
          </div>
          <div class="plate">
            <span class="name">{{ p.name }}<span v-if="p.away && !p.isBot" class="ai-tag">IA</span></span>
          </div>
          <div class="stats">
            <span class="lives">{{ p.lives }} <VIcon name="heart" /></span>
          </div>
        </div>

        <div
          v-if="showKeg" class="keg-pos" :class="{ boom: exploded }"
          :style="{ left: `${kegPos(w, h).x}px`, top: `${kegPos(w, h).y}px` }"
        >
          <KegSprite v-if="!exploded" :lit="lit" />
          <div v-else class="blast" aria-hidden="true"><i /><i /><i /></div>
        </div>
      </template>
    </RoomTable2D>
  </div>
</template>

<style scoped>
.table2d {
  position: absolute; inset: 0; overflow: hidden;
  --bar-h: 64px;
  user-select: none; -webkit-user-select: none; -webkit-tap-highlight-color: transparent;
  font-family: 'Poppins', 'Segoe UI', system-ui, sans-serif;
  color: var(--color-parchment-50);
}
/* table sous le bandeau du tour ; en bas, la place du panneau de choix et de la barre du joueur */
.table2d :deep(.room2d) {
  --table-top: calc(max(10px, env(safe-area-inset-top)) + 84px);
  --table-bottom: calc(var(--bar-h) + 24px);
  --table-side: max(10px, calc(50% - 760px));
}
.table2d.short :deep(.room2d) {
  --table-top: calc(max(6px, env(safe-area-inset-top)) + 4px);
  --table-bottom: calc(var(--bar-h) + 4px);
  --table-side: calc(max(8px, env(safe-area-inset-left), env(safe-area-inset-right)) + 52px);
}

/* Adversaires (mêmes médaillons que le Tarot) : le point d'ancrage est le centre du médaillon */
.seat {
  position: absolute; transform: translate(-50%, calc(var(--medal) / -2));
  display: flex; flex-direction: column; align-items: center; gap: 3px;
  transition: opacity .3s, filter .3s; z-index: 2;
}
.medal {
  position: relative; width: var(--medal); height: var(--medal); border-radius: 50%;
  display: grid; place-items: center;
  background: var(--seat); color: var(--color-white);
  font-size: calc(var(--medal) * .32); font-weight: 700; text-shadow: 0 1px 2px rgba(0, 0, 0, .5);
  box-shadow: 0 0 0 3px #3a2414, 0 0 0 4px color-mix(in srgb, var(--color-gold-300) 70%, transparent), 0 4px 10px rgba(0, 0, 0, .55);
  transition: box-shadow .3s;
}
.medal.away { color: var(--color-mist-300); }
.initials { line-height: 1; }
.seat.active .medal { box-shadow: 0 0 0 3px #3a2414, 0 0 0 5px var(--color-gold-300), 0 0 18px 4px color-mix(in srgb, var(--color-gold-300) 65%, transparent); }
.seat.hit .medal { animation: hit .5s ease-out 2; box-shadow: 0 0 0 3px #3a2414, 0 0 0 5px var(--color-ember-300), 0 0 22px 6px color-mix(in srgb, var(--color-ember-300) 70%, transparent); }
@keyframes hit { 25% { transform: translateX(-5px) rotate(-6deg); } 50% { transform: translateX(5px) rotate(5deg); } 75% { transform: translateX(-3px); } }
.seat.out { opacity: .45; filter: grayscale(1); }
.plate {
  margin-top: 4px; padding: 2px 9px; border-radius: 6px; max-width: calc(var(--ui-font) * 10);
  background: color-mix(in srgb, var(--color-ink-975) 82%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 35%, transparent);
  font-size: var(--ui-font); white-space: nowrap;
}
.name { display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; }
.ai-tag { margin-left: 5px; padding: 0 5px; border-radius: 4px; background: var(--color-mist-700); color: var(--color-mist-300); font-size: 9px; font-weight: 800; }
.stats {
  display: flex; flex-direction: column; align-items: center; font-size: calc(var(--ui-font) - 1px); line-height: 1.35; padding: 1px 8px; border-radius: 8px;
  background: color-mix(in srgb, var(--color-ink-975) 70%, transparent); color: var(--color-gold-300); white-space: nowrap;
}
.lives { color: var(--color-ruby-300); font-weight: 700; }
.choice {
  position: absolute; left: 50%; bottom: calc(100% + 6px); transform: translateX(-50%); z-index: 3;
  min-width: 40px; padding: 2px 10px; border-radius: 999px; text-align: center;
  font-size: calc(var(--ui-font) + 5px); font-weight: 800; line-height: 1.3;
  background: linear-gradient(180deg, var(--color-gold-100), var(--color-gold-500)); color: var(--color-ink-900);
  border: 1.5px solid #3a2414; box-shadow: 0 3px 8px rgba(0, 0, 0, .5);
}
.choice.plus { background: linear-gradient(180deg, var(--color-ember-200, #ffd2a1), var(--color-ember-400, #f39a3d)); }
.choice-enter-active { transition: transform .25s cubic-bezier(.3, 1.6, .5, 1), opacity .2s; }
.choice-enter-from { opacity: 0; transform: translateX(-50%) translateY(6px) scale(.5); }

/* Tonneau */
.keg-pos { position: absolute; width: var(--keg); height: calc(var(--keg) * 1.12); transform: translate(-50%, -60%); z-index: 3; pointer-events: none; }
.blast { position: absolute; inset: calc(var(--keg) * -.6); }
.blast i {
  position: absolute; inset: 0; border-radius: 50%;
  background: radial-gradient(circle, #fff6d0 0%, #ffd36b 25%, #ff7a1a 50%, rgba(120, 40, 10, 0) 72%);
  animation: blast .9s ease-out forwards;
}
.blast i:nth-child(2) { inset: 10px; animation-delay: .08s; background: radial-gradient(circle, rgba(60, 50, 45, .9) 0%, rgba(40, 34, 30, .6) 45%, transparent 72%); }
.blast i:nth-child(3) { inset: 22px; animation-delay: .16s; }
@keyframes blast { from { transform: scale(.2); opacity: 1; } 60% { opacity: .95; } to { transform: scale(1.6); opacity: 0; } }
</style>
