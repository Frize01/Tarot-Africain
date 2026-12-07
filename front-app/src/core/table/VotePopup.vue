<script setup lang="ts">
/**
 * Vote en cours, commun à tous les jeux (cf. useTableVote) :
 *  - popup : titre, puis deux zones — « oui » à gauche (pouces verts), « non » à droite (pouces rouges) ;
 *    chaque voix ajoute un pouce, posé à une place pseudo-aléatoire (fixe pour une voix, sans chevauchement).
 *    Les votants cliquent sur la zone de leur choix. Le popup se réduit ;
 *  - icône sous le rouage tant que le vote dure : rouvre le popup et montre l'avancée.
 * Un nouveau vote ouvre le popup ; s'il est réduit à la fin du vote, le résultat passe par un toast.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import type { TableVote } from './types'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{
  vote: TableVote | null
  /** échéance en horloge client (ms) */
  endsAt: number
  myId: string
  busy?: boolean
}>()
const emit = defineEmits<{ cast: [yes: boolean] }>()

const toast = useToast()
const open = ref(false)

const now = ref(Date.now())
let tick: ReturnType<typeof setInterval> | undefined
onMounted(() => { tick = setInterval(() => (now.value = Date.now()), 250) })
onBeforeUnmount(() => clearInterval(tick))

const v = computed(() => props.vote)
const pending = computed(() => v.value?.status === 'pending')
const secondsLeft = computed(() => Math.max(0, Math.ceil((props.endsAt - now.value) / 1000)))

// nouveau vote : on l'ouvre ; vote terminé alors que le popup est réduit : résultat en toast
watch(() => v.value?.id, (id, prev) => { if (id && id !== prev && pending.value) open.value = true })
watch(() => v.value?.status, (status) => {
  if (!status || status === 'pending' || open.value) return
  if (status === 'passed') toast.success(resultText.value)
  else toast.info(`Vote rejeté : ${labels.value.no.toLowerCase()}`)
})

const title = computed(() => {
  const vote = v.value
  if (!vote) return ''
  return vote.type === 'stop' ? 'Arrêter la partie ?' : `Passer ${vote.targetName} en IA ?`
})
const labels = computed(() =>
  v.value?.type === 'stop'
    ? { yes: 'Arrêter la partie', no: 'Continuer la partie' }
    : { yes: "L'IA joue pour lui", no: "L'attendre" },
)
const subtitle = computed(() => {
  const vote = v.value
  if (!vote) return ''
  return vote.type === 'stop'
    ? `Proposé par ${vote.proposerName} · la manche en cours se termine d'abord`
    : `Proposé par ${vote.proposerName} · jusqu'à son retour`
})

// résultat d'un vote adopté
const resultText = computed(() =>
  v.value?.type === 'stop'
    ? "Vote adopté : la partie s'arrête à la fin de la manche"
    : `Vote adopté : l'IA joue pour ${v.value?.targetName ?? 'lui'} jusqu'à son retour`,
)

const canVote = computed(() => {
  const vote = v.value
  return !!vote && pending.value && vote.voters.includes(props.myId)
    && !vote.yes.includes(props.myId) && !vote.no.includes(props.myId)
})
function cast(yes: boolean) {
  if (canVote.value && !props.busy) emit('cast', yes)
}

/* ---------- Places des pouces : pseudo-aléatoires mais stables, sans chevauchement ----------
   La zone est découpée en 3 × 2 cases (5 votants max) ; l'ordre des cases et un léger décalage /
   une rotation par pouce sont tirés d'un générateur initialisé avec l'id du vote. */
function seeded(seed: string) {
  let h = 2166136261
  for (let i = 0; i < seed.length; i++) h = Math.imul(h ^ seed.charCodeAt(i), 16777619)
  return () => {
    h += 0x6d2b79f5
    let t = h
    t = Math.imul(t ^ (t >>> 15), t | 1)
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61)
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296
  }
}
const COLS = 3
const ROWS = 2
function placements(side: 'yes' | 'no', count: number) {
  const rand = seeded(`${v.value?.id ?? ''}:${side}`)
  const slots = Array.from({ length: COLS * ROWS }, (_, i) => i)
  for (let i = slots.length - 1; i > 0; i--) {
    const j = Math.floor(rand() * (i + 1))
    ;[slots[i], slots[j]] = [slots[j]!, slots[i]!]
  }
  return Array.from({ length: count }, (_, k) => {
    const slot = slots[k % slots.length]!
    const col = slot % COLS
    const row = Math.floor(slot / COLS)
    return {
      left: ((col + .5 + (rand() - .5) * .45) / COLS) * 100,
      top: ((row + .5 + (rand() - .5) * .4) / ROWS) * 100,
      rot: (rand() - .5) * 40,
      size: 30 + rand() * 8,
    }
  })
}
const yesThumbs = computed(() => placements('yes', v.value?.yes.length ?? 0))
const noThumbs = computed(() => placements('no', v.value?.no.length ?? 0))
</script>

<template>
  <!-- icône sous le rouage : vote en cours, popup réduit -->
  <Transition name="vp-chip">
    <button
      v-if="v && pending && !open" class="vp-chip"
      :aria-label="`Vote en cours : ${title} ${v.yes.length} oui sur ${v.needed} requis`" @click="open = true"
    >
      <VIcon name="vote" />
      <span class="vp-chip-count">{{ v.yes.length }}/{{ v.needed }}</span>
    </button>
  </Transition>

  <Transition name="vp">
    <section v-if="v && open" class="vp" :class="v.status" role="dialog" aria-label="Vote en cours">
      <header class="vp-head">
        <div>
          <h2 class="vp-title">{{ title }}</h2>
          <p class="vp-sub">{{ subtitle }}</p>
        </div>
        <!-- réduire (l'icône sous le rouage permet de le rouvrir) -->
        <button v-if="pending" class="vp-min" aria-label="Réduire le vote" title="Réduire" @click="open = false">
          <VIcon name="minus" stroke-width="2.5" />
        </button>
      </header>

      <div class="vp-zones">
        <button
          class="vp-zone yes" :class="{ clickable: canVote }" :disabled="!canVote || busy"
          :aria-label="`Oui : ${labels.yes}`" @click="cast(true)"
        >
          <span class="vp-label">Oui<small>{{ labels.yes }}</small></span>
          <span class="vp-field" aria-hidden="true">
            <VIcon
              v-for="(t, i) in yesThumbs" :key="'y' + i" name="thumb-up" class="vp-thumb"
              :style="{ left: `${t.left}%`, top: `${t.top}%`, width: `${t.size}px`, height: `${t.size}px`, '--rot': `${t.rot}deg` }"
            />
          </span>
        </button>

        <span class="vp-divider" aria-hidden="true" />

        <button
          class="vp-zone no" :class="{ clickable: canVote }" :disabled="!canVote || busy"
          :aria-label="`Non : ${labels.no}`" @click="cast(false)"
        >
          <span class="vp-label">Non<small>{{ labels.no }}</small></span>
          <span class="vp-field" aria-hidden="true">
            <VIcon
              v-for="(t, i) in noThumbs" :key="'n' + i" name="thumb-down" class="vp-thumb"
              :style="{ left: `${t.left}%`, top: `${t.top}%`, width: `${t.size}px`, height: `${t.size}px`, '--rot': `${t.rot}deg` }"
            />
          </span>
        </button>
      </div>

      <footer class="vp-foot">
        <template v-if="pending">
          <span><b>{{ v.yes.length }}</b> oui / {{ v.needed }} requis</span>
          <span class="vp-time"><VIcon name="timer" /> {{ secondsLeft }} s</span>
          <span v-if="canVote" class="vp-hint">Touche ton choix</span>
          <span v-else-if="v.voters.includes(myId)" class="vp-hint">Tu as voté</span>
          <span v-else class="vp-hint">Tu ne votes pas</span>
        </template>
        <span v-else class="vp-result"><template v-if="v.status === 'passed'">{{ resultText }} <VIcon name="check" /></template><template v-else>Vote rejeté</template></span>
      </footer>
    </section>
  </Transition>
</template>

<style scoped>
/* ---------- icône sous le rouage ---------- */
.vp-chip {
  position: fixed; z-index: 55;
  top: calc(max(12px, env(safe-area-inset-top)) + 50px); left: max(12px, env(safe-area-inset-left));
  display: flex; align-items: center; gap: 4px;
  height: 42px; padding: 0 10px 0 9px; border: 1.5px solid var(--color-gold-500); border-radius: 999px;
  background: color-mix(in srgb, var(--color-ink-975) 75%, transparent); color: var(--color-gold-200); cursor: pointer;
  font-family: 'Poppins', system-ui, sans-serif; font-size: 13px; font-weight: 800;
  backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
  animation: vp-pulse 1.6s ease-in-out infinite;
}
.vp-chip svg { width: 22px; height: 22px; }
.vp-chip-count { font-variant-numeric: tabular-nums; }
@keyframes vp-pulse { 50% { box-shadow: 0 0 0 5px color-mix(in srgb, var(--color-gold-500) 20%, transparent); } }
.vp-chip-enter-active, .vp-chip-leave-active { transition: opacity .2s ease, transform .2s ease; }
.vp-chip-enter-from, .vp-chip-leave-to { opacity: 0; transform: scale(.7); }

/* ---------- popup ---------- */
.vp {
  position: fixed; z-index: 56;
  top: calc(max(12px, env(safe-area-inset-top)) + 52px); left: 50%; transform: translateX(-50%);
  width: min(400px, calc(100vw - 24px));
  background: linear-gradient(180deg, var(--color-ink-900), var(--color-ink-950));
  border: 1.5px solid var(--color-gold-500); border-radius: 16px;
  box-shadow: 0 14px 40px color-mix(in srgb, var(--color-black) 55%, transparent);
  color: var(--color-parchment-100); font-family: 'Poppins', system-ui, sans-serif;
  overflow: hidden;
}
.vp.passed { border-color: var(--color-jade-300); }
.vp.failed { border-color: var(--color-gold-700); }
.vp-enter-active, .vp-leave-active { transition: opacity .22s ease, transform .22s ease; }
.vp-enter-from, .vp-leave-to { opacity: 0; transform: translate(-50%, -10px); }

.vp-head {
  display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;
  padding: 12px 14px 10px;
  border-bottom: 1.5px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
}
.vp-title { font-size: 18px; font-weight: 800; color: var(--color-gold-200); line-height: 1.2; }
.vp-sub { margin-top: 2px; font-size: 11.5px; color: var(--color-parchment-400); }
.vp-min {
  flex-shrink: 0; display: grid; place-items: center; width: 30px; height: 30px;
  border: none; border-radius: 8px; background: color-mix(in srgb, var(--color-black) 25%, transparent); color: var(--color-gold-300); cursor: pointer;
}
.vp-min:hover { background: color-mix(in srgb, var(--color-black) 40%, transparent); }
.vp-min svg { width: 18px; height: 18px; }

/* deux zones séparées par un trait vertical : oui (gauche) / non (droite) */
.vp-zones { display: grid; grid-template-columns: 1fr auto 1fr; }
.vp-divider { width: 1.5px; margin: 10px 0; background: color-mix(in srgb, var(--color-gold-500) 45%, transparent); }
.vp-zone {
  display: flex; flex-direction: column; align-items: center; gap: 4px;
  padding: 10px 8px 6px; border: none; background: transparent;
  color: inherit; font: inherit; cursor: default;
  transition: background .2s;
}
.vp-zone.clickable { cursor: pointer; }
.vp-zone.yes.clickable:hover { background: color-mix(in srgb, var(--color-jade-500) 12%, transparent); }
.vp-zone.no.clickable:hover { background: color-mix(in srgb, var(--color-ruby-600) 12%, transparent); }
.vp-zone:disabled { cursor: default; }
.vp-label { display: flex; flex-direction: column; align-items: center; font-size: 15px; font-weight: 800; }
.vp-zone.yes .vp-label { color: var(--color-jade-300); }
.vp-zone.no .vp-label { color: var(--color-ruby-300); }
.vp-label small { font-size: 11px; font-weight: 600; color: var(--color-parchment-400); }

.vp-field { position: relative; width: 100%; height: 104px; }
.vp-thumb {
  position: absolute; transform: translate(-50%, -50%) rotate(var(--rot));
  stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round;
  animation: vp-pop .35s cubic-bezier(.2, 1.4, .4, 1) both;
}
.yes .vp-thumb { fill: var(--color-jade-500); stroke: var(--color-jade-800); }
.no .vp-thumb { fill: var(--color-ember-600); stroke: var(--color-ruby-900); }
@keyframes vp-pop {
  from { transform: translate(-50%, -50%) rotate(var(--rot)) scale(0); }
  to { transform: translate(-50%, -50%) rotate(var(--rot)) scale(1); }
}

.vp-foot {
  display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 6px 14px;
  padding: 8px 14px 10px; border-top: 1px solid color-mix(in srgb, var(--color-gold-500) 20%, transparent);
  font-size: 12.5px; color: var(--color-parchment-200);
}
.vp-foot b { color: var(--color-gold-200); font-size: 14px; }
.vp-time { font-variant-numeric: tabular-nums; }
.vp-hint { color: var(--color-parchment-400); }
.vp-result { font-size: 14px; font-weight: 800; }
.vp.passed .vp-result { color: var(--color-jade-300); }
.vp.failed .vp-result { color: var(--color-ruby-300); }

@media (max-width: 820px) {
  .vp-chip { top: calc(max(12px, env(safe-area-inset-top)) + 44px); height: 36px; }
  .vp-field { height: 92px; }
}
</style>
