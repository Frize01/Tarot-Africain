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
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="m9 12 2 2 4-4" />
        <path d="M5 7c0-1.1.9-2 2-2h10a2 2 0 0 1 2 2v12H5V7Z" />
        <path d="M22 19H2" />
      </svg>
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
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true">
            <path d="M6 12h12" />
          </svg>
        </button>
      </header>

      <div class="vp-zones">
        <button
          class="vp-zone yes" :class="{ clickable: canVote }" :disabled="!canVote || busy"
          :aria-label="`Oui : ${labels.yes}`" @click="cast(true)"
        >
          <span class="vp-label">Oui<small>{{ labels.yes }}</small></span>
          <span class="vp-field" aria-hidden="true">
            <svg
              v-for="(t, i) in yesThumbs" :key="'y' + i" class="vp-thumb" viewBox="0 0 24 24"
              :style="{ left: `${t.left}%`, top: `${t.top}%`, width: `${t.size}px`, height: `${t.size}px`, '--rot': `${t.rot}deg` }"
            >
              <path d="M7 10v12" />
              <path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z" />
            </svg>
          </span>
        </button>

        <span class="vp-divider" aria-hidden="true" />

        <button
          class="vp-zone no" :class="{ clickable: canVote }" :disabled="!canVote || busy"
          :aria-label="`Non : ${labels.no}`" @click="cast(false)"
        >
          <span class="vp-label">Non<small>{{ labels.no }}</small></span>
          <span class="vp-field" aria-hidden="true">
            <svg
              v-for="(t, i) in noThumbs" :key="'n' + i" class="vp-thumb" viewBox="0 0 24 24"
              :style="{ left: `${t.left}%`, top: `${t.top}%`, width: `${t.size}px`, height: `${t.size}px`, '--rot': `${t.rot}deg` }"
            >
              <path d="M17 14V2" />
              <path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z" />
            </svg>
          </span>
        </button>
      </div>

      <footer class="vp-foot">
        <template v-if="pending">
          <span><b>{{ v.yes.length }}</b> oui / {{ v.needed }} requis</span>
          <span class="vp-time">⏱ {{ secondsLeft }} s</span>
          <span v-if="canVote" class="vp-hint">Touche ton choix</span>
          <span v-else-if="v.voters.includes(myId)" class="vp-hint">Tu as voté</span>
          <span v-else class="vp-hint">Tu ne votes pas</span>
        </template>
        <span v-else class="vp-result">{{ v.status === 'passed' ? `${resultText} ✓` : 'Vote rejeté' }}</span>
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
  height: 42px; padding: 0 10px 0 9px; border: 1.5px solid #d4a94e; border-radius: 999px;
  background: rgba(13, 7, 5, .75); color: #f0cf7a; cursor: pointer;
  font-family: 'Poppins', system-ui, sans-serif; font-size: 13px; font-weight: 800;
  backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
  animation: vp-pulse 1.6s ease-in-out infinite;
}
.vp-chip svg { width: 22px; height: 22px; }
.vp-chip-count { font-variant-numeric: tabular-nums; }
@keyframes vp-pulse { 50% { box-shadow: 0 0 0 5px rgba(212, 169, 78, .2); } }
.vp-chip-enter-active, .vp-chip-leave-active { transition: opacity .2s ease, transform .2s ease; }
.vp-chip-enter-from, .vp-chip-leave-to { opacity: 0; transform: scale(.7); }

/* ---------- popup ---------- */
.vp {
  position: fixed; z-index: 56;
  top: calc(max(12px, env(safe-area-inset-top)) + 52px); left: 50%; transform: translateX(-50%);
  width: min(400px, calc(100vw - 24px));
  background: linear-gradient(180deg, #3a2112, #22130a);
  border: 1.5px solid #d4a94e; border-radius: 16px;
  box-shadow: 0 14px 40px rgba(0, 0, 0, .55);
  color: #f6ead2; font-family: 'Poppins', system-ui, sans-serif;
  overflow: hidden;
}
.vp.passed { border-color: #8fd3a5; }
.vp.failed { border-color: #c77a6a; }
.vp-enter-active, .vp-leave-active { transition: opacity .22s ease, transform .22s ease; }
.vp-enter-from, .vp-leave-to { opacity: 0; transform: translate(-50%, -10px); }

.vp-head {
  display: flex; align-items: flex-start; justify-content: space-between; gap: 10px;
  padding: 12px 14px 10px;
  border-bottom: 1.5px solid rgba(212, 169, 78, .45);
}
.vp-title { font-size: 18px; font-weight: 800; color: #f0cf7a; line-height: 1.2; }
.vp-sub { margin-top: 2px; font-size: 11.5px; color: #bfa986; }
.vp-min {
  flex-shrink: 0; display: grid; place-items: center; width: 30px; height: 30px;
  border: none; border-radius: 8px; background: rgba(0, 0, 0, .25); color: #d9b977; cursor: pointer;
}
.vp-min:hover { background: rgba(0, 0, 0, .4); }
.vp-min svg { width: 18px; height: 18px; }

/* deux zones séparées par un trait vertical : oui (gauche) / non (droite) */
.vp-zones { display: grid; grid-template-columns: 1fr auto 1fr; }
.vp-divider { width: 1.5px; margin: 10px 0; background: rgba(212, 169, 78, .45); }
.vp-zone {
  display: flex; flex-direction: column; align-items: center; gap: 4px;
  padding: 10px 8px 6px; border: none; background: transparent;
  color: inherit; font: inherit; cursor: default;
  transition: background .2s;
}
.vp-zone.clickable { cursor: pointer; }
.vp-zone.yes.clickable:hover { background: rgba(80, 180, 110, .12); }
.vp-zone.no.clickable:hover { background: rgba(210, 80, 70, .12); }
.vp-zone:disabled { cursor: default; }
.vp-label { display: flex; flex-direction: column; align-items: center; font-size: 15px; font-weight: 800; }
.vp-zone.yes .vp-label { color: #7fd69a; }
.vp-zone.no .vp-label { color: #f08a7a; }
.vp-label small { font-size: 11px; font-weight: 600; color: #bfa986; }

.vp-field { position: relative; width: 100%; height: 104px; }
.vp-thumb {
  position: absolute; transform: translate(-50%, -50%) rotate(var(--rot));
  stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round;
  animation: vp-pop .35s cubic-bezier(.2, 1.4, .4, 1) both;
}
.yes .vp-thumb { fill: #4fbf73; stroke: #1f5c33; }
.no .vp-thumb { fill: #e0584a; stroke: #6e1f17; }
@keyframes vp-pop {
  from { transform: translate(-50%, -50%) rotate(var(--rot)) scale(0); }
  to { transform: translate(-50%, -50%) rotate(var(--rot)) scale(1); }
}

.vp-foot {
  display: flex; flex-wrap: wrap; justify-content: center; align-items: center; gap: 6px 14px;
  padding: 8px 14px 10px; border-top: 1px solid rgba(212, 169, 78, .2);
  font-size: 12.5px; color: #e6d3ae;
}
.vp-foot b { color: #f0cf7a; font-size: 14px; }
.vp-time { font-variant-numeric: tabular-nums; }
.vp-hint { color: #bfa986; }
.vp-result { font-size: 14px; font-weight: 800; }
.vp.passed .vp-result { color: #a8e6bb; }
.vp.failed .vp-result { color: #f0a898; }

@media (max-width: 820px) {
  .vp-chip { top: calc(max(12px, env(safe-area-inset-top)) + 44px); height: 36px; }
  .vp-field { height: 92px; }
}
</style>
