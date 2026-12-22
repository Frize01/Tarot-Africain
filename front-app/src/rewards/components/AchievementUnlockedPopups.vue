<script setup lang="ts">
/**
 * Fin de partie : les succès débloqués s'annoncent dans une popup par-dessus le bilan. Un succès par
 * carte (blason, nom, description, ce qu'il donne) ; s'il y en a plusieurs, on les fait défiler de
 * droite à gauche (glisser, flèches, points, ← →). « Super ! » ferme la popup.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { Achievement } from '../types'
import { tierClass } from '../emblems'
import AchievementShield from './AchievementShield.vue'
import VIcon from '@/components/VIcon.vue'

const props = withDefaults(defineProps<{
  achievements: Achievement[] | null | undefined
  /** délai avant l'ouverture (ms) : on voit d'abord le bilan */
  delay?: number
}>(), { delay: 700 })
/** la popup est refermée : la suite du bilan peut s'animer */
const emit = defineEmits<{ close: [] }>()

const list = computed(() => props.achievements ?? [])
const open = ref(false)
const index = ref(0)
const track = ref<HTMLElement | null>(null)
const okBtn = ref<HTMLButtonElement | null>(null)
let timer = 0

function start() {
  window.clearTimeout(timer)
  open.value = false
  index.value = 0
  if (list.value.length) timer = window.setTimeout(() => { open.value = true }, props.delay)
}
function close() {
  if (!open.value) return
  open.value = false
  emit('close')
}

/** va à la carte k (défilement doux, sauf mouvement réduit) */
function go(k: number) {
  const el = track.value
  if (!el) return
  const i = Math.max(0, Math.min(list.value.length - 1, k))
  const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches
  el.scrollTo({ left: i * el.clientWidth, behavior: smooth ? 'smooth' : 'auto' })
}
/** carte affichée, d'après le défilement (glisser au doigt, molette) */
function onScroll() {
  const el = track.value
  if (el) index.value = Math.round(el.scrollLeft / el.clientWidth)
}

function onKey(e: KeyboardEvent) {
  if (!open.value) return
  if (e.key === 'Escape') close()
  else if (e.key === 'ArrowRight') go(index.value + 1)
  else if (e.key === 'ArrowLeft') go(index.value - 1)
}

onMounted(() => {
  start()
  document.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
  window.clearTimeout(timer)
  document.removeEventListener('keydown', onKey)
})
watch(() => props.achievements, start)
// « Super ! » prend le focus à l'ouverture
watch(open, async (v) => { if (v) { await nextTick(); okBtn.value?.focus() } })

function gains(a: Achievement) {
  return [
    ...(a.titles ?? []).map((t) => ({ key: `t${t.id}`, kind: 'Nouveau titre', label: `« ${t.label} »` })),
    ...(a.cosmetics ?? []).map((c) => ({ key: `c${c.code}`, kind: 'Au miroir', label: c.label })),
  ]
}
const currentTier = computed(() => tierClass(list.value[index.value]?.tier))
</script>

<template>
  <Teleport to="body">
    <Transition name="unlock">
      <div v-if="open && list.length" class="unlock-backdrop" @click.self="close">
        <div
          class="unlock-card" :class="currentTier"
          role="dialog" aria-modal="true" aria-labelledby="unlock-eyebrow"
        >
          <p id="unlock-eyebrow" class="unlock-eyebrow">
            {{ list.length > 1 ? `${list.length} succès débloqués !` : 'Succès débloqué !' }}
          </p>

          <div class="unlock-viewport">
            <ul ref="track" class="unlock-track" :aria-label="`Succès débloqués`" @scroll.passive="onScroll">
              <li
                v-for="(a, k) in list" :key="a.code" class="unlock-slide" :class="tierClass(a.tier)"
                :aria-label="`${k + 1} sur ${list.length} : ${a.label}`"
              >
                <div class="unlock-shield">
                  <span class="unlock-rays" aria-hidden="true" />
                  <AchievementShield :achievement="{ ...a, earnedAt: a.earnedAt ?? 'now', progress: null }" tabindex="-1" class="shield" />
                </div>
                <h2 class="unlock-title font-luckiest">{{ a.label }}</h2>
                <p class="unlock-desc">{{ a.description }}</p>
                <ul v-if="gains(a).length" class="unlock-gains">
                  <li v-for="g in gains(a)" :key="g.key"><span>{{ g.kind }}</span> {{ g.label }}</li>
                </ul>
              </li>
            </ul>

            <template v-if="list.length > 1">
              <button type="button" class="unlock-arrow prev" :disabled="index === 0" aria-label="Succès précédent" @click="go(index - 1)">
                <VIcon name="chevron-left" />
              </button>
              <button type="button" class="unlock-arrow next" :disabled="index === list.length - 1" aria-label="Succès suivant" @click="go(index + 1)">
                <VIcon name="chevron-right" />
              </button>
            </template>
          </div>

          <div v-if="list.length > 1" class="unlock-dots">
            <button
              v-for="(a, k) in list" :key="a.code" type="button" class="dot" :class="{ on: k === index }"
              :aria-label="`Voir ${a.label}`" :aria-current="k === index" @click="go(k)"
            />
          </div>

          <button ref="okBtn" type="button" class="unlock-ok" @click="close">Super !</button>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.unlock-backdrop {
  position: fixed; inset: 0; z-index: 120; display: grid; place-items: center; padding: 16px;
  background: color-mix(in srgb, var(--color-black) 55%, transparent);
}
.unlock-card {
  position: relative; width: min(92vw, 360px); padding: 18px 0 20px; text-align: center; border-radius: 16px;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid var(--tier-mid);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--tier-mid) 18%, transparent), 0 20px 50px color-mix(in srgb, var(--color-black) 60%, transparent);
  transition: border-color 0.3s, box-shadow 0.3s;
}
.unlock-eyebrow { margin: 0 20px; font-size: 11px; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; color: var(--tier-hi); }

/* carrousel : une carte par succès, on glisse de droite à gauche */
.unlock-viewport { position: relative; }
.unlock-track {
  list-style: none; margin: 0; padding: 0; display: flex; overflow-x: auto; overscroll-behavior-x: contain;
  scroll-snap-type: x mandatory; scrollbar-width: none;
}
.unlock-track::-webkit-scrollbar { display: none; }
.unlock-slide { flex: 0 0 100%; scroll-snap-align: center; padding: 0 44px; }

.unlock-shield { position: relative; display: grid; place-items: center; height: 132px; margin: 10px 0 6px; }
.shield { position: relative; z-index: 1; max-width: 92px !important; pointer-events: none; }
/* rayons au métal du rang qui tournent lentement derrière le blason */
.unlock-rays {
  position: absolute; width: 190px; height: 190px; border-radius: 50%;
  background: repeating-conic-gradient(color-mix(in srgb, var(--tier-hi) 22%, transparent) 0 8deg, transparent 8deg 22deg);
  mask: radial-gradient(circle, var(--color-black) 20%, transparent 68%);
  animation: rays 14s linear infinite;
}
.unlock-title { margin: 0; font-size: 24px; line-height: 1.1; padding-top: 0.1em; color: var(--color-parchment-50); }
.unlock-desc { margin: 6px 0 0; font-size: 13px; color: color-mix(in srgb, var(--color-parchment-50) 72%, transparent); }
.unlock-gains { list-style: none; margin: 12px 0 0; padding: 8px 10px; display: flex; flex-direction: column; gap: 3px; border-radius: 10px;
  background: color-mix(in srgb, var(--color-black) 25%, transparent); font-size: 13px; font-weight: 700; color: var(--tier-hi); }
.unlock-gains span { font-weight: 400; color: color-mix(in srgb, var(--color-parchment-50) 60%, transparent); }
.unlock-gains span::after { content: ' :'; }

.unlock-arrow {
  position: absolute; top: 76px; display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%;
  color: var(--color-gold-200); background: color-mix(in srgb, var(--color-black) 30%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent); cursor: pointer; transition: opacity 0.2s, background 0.15s;
}
.unlock-arrow:hover:not(:disabled) { background: color-mix(in srgb, var(--color-gold-500) 20%, transparent); }
.unlock-arrow:disabled { opacity: 0; pointer-events: none; }
.unlock-arrow.prev { left: 8px; }
.unlock-arrow.next { right: 8px; }

.unlock-dots { display: flex; justify-content: center; gap: 6px; margin-top: 12px; }
.dot { width: 8px; height: 8px; padding: 0; border-radius: 999px; cursor: pointer; transition: width 0.25s, background 0.25s;
  background: color-mix(in srgb, var(--color-parchment-50) 25%, transparent); }
.dot.on { width: 20px; background: var(--tier-hi); }

.unlock-ok {
  margin-top: 14px; padding: 9px 34px; border-radius: 999px; font-weight: 800; font-size: 15px; cursor: pointer;
  color: var(--color-ink-900); background: linear-gradient(180deg, var(--color-gold-200), var(--color-gold-500));
  box-shadow: 0 3px 0 var(--color-gold-700); transition: transform 0.1s, filter 0.15s;
}
.unlock-ok:hover { filter: brightness(1.08); }
.unlock-ok:active { transform: translateY(2px); box-shadow: 0 1px 0 var(--color-gold-700); }
.unlock-ok:focus-visible, .unlock-arrow:focus-visible, .dot:focus-visible { outline: 2px solid var(--color-parchment-50); outline-offset: 3px; }

.unlock-enter-active { transition: opacity 0.25s; }
.unlock-enter-active .unlock-card { animation: card-in 0.5s cubic-bezier(0.2, 1.4, 0.4, 1) both; }
.unlock-leave-active { transition: opacity 0.18s; }
.unlock-leave-active .unlock-card { transition: transform 0.18s; transform: scale(0.92); }
.unlock-enter-from, .unlock-leave-to { opacity: 0; }
@keyframes card-in { from { transform: scale(0.6) translateY(20px); opacity: 0; } }
@keyframes rays { to { rotate: 360deg; } }
@media (prefers-reduced-motion: reduce) {
  .unlock-rays { animation: none; }
  .unlock-enter-active .unlock-card { animation: none; }
}
</style>
