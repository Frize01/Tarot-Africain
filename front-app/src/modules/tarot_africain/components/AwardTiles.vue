<script setup lang="ts">
/**
 * Haut-faits en version compacte (écran étroit) : une tuile carrée par haut-fait, juste l'icône ;
 * un clic déplie sa fiche (titre, joueurs, valeur) par-dessus le bilan, comme le détail des pièces.
 * Se referme en recliquant, en cliquant ailleurs ou avec Échap.
 */
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue'
import VIcon from '@/components/VIcon.vue'
import type { Summary } from '../summary'
import { awardIcon } from '../awards'

const props = defineProps<{
  awards: Summary['awards']
  myId: string
  /** prénom d'un joueur d'après son id */
  nameOf: (id: string) => string
}>()

const openKey = ref<string | null>(null)
const root = ref<HTMLElement | null>(null)
const tiles = ref<HTMLElement[]>([])
const id = useId()
/** position de la fiche sous la rangée, et de sa pointe vers la tuile choisie (px) */
const place = ref({ left: 0, arrow: 0 })
const POP_WIDTH = 230

const current = computed(() => props.awards.find((a) => a.key === openKey.value) ?? null)

async function toggle(key: string, k: number) {
  openKey.value = openKey.value === key ? null : key
  if (!openKey.value) return
  await nextTick()
  const row = root.value, tile = tiles.value[k]
  if (!row || !tile) return
  const center = tile.offsetLeft + tile.offsetWidth / 2
  const left = Math.max(0, Math.min(row.clientWidth - POP_WIDTH, center - POP_WIDTH / 2))
  place.value = { left, arrow: center - left }
}

function onPointer(e: PointerEvent) {
  if (!root.value?.contains(e.target as Node)) openKey.value = null
}
function onKey(e: KeyboardEvent) {
  if (e.key === 'Escape') openKey.value = null
}
watch(openKey, (v, old) => {
  if (v && !old) {
    document.addEventListener('pointerdown', onPointer, true)
    document.addEventListener('keydown', onKey)
  } else if (!v) {
    document.removeEventListener('pointerdown', onPointer, true)
    document.removeEventListener('keydown', onKey)
  }
})
onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', onPointer, true)
  document.removeEventListener('keydown', onKey)
})
</script>

<template>
  <div ref="root" class="tiles">
    <ul class="tiles-row">
      <li v-for="(a, k) in awards" :key="a.key">
        <button
          ref="tiles" type="button" class="tile"
          :class="{ mine: a.playerIds.includes(myId), on: openKey === a.key }"
          :aria-expanded="openKey === a.key" :aria-controls="`${id}-pop`" :aria-label="`${a.title} : ${a.playerIds.map(nameOf).join(', ')}`"
          @click="toggle(a.key, k)"
        >
          <VIcon v-if="awardIcon(a.key)" :name="awardIcon(a.key)!" aria-hidden="true" />
          <span v-else aria-hidden="true">{{ a.icon ?? '★' }}</span>
        </button>
      </li>
    </ul>

    <Transition name="pop">
      <div
        v-if="current" :id="`${id}-pop`" :key="current.key" class="pop" role="status"
        :class="{ mine: current.playerIds.includes(myId) }"
        :style="{ left: `${place.left}px`, width: `${POP_WIDTH}px`, '--arrow': `${place.arrow}px` }"
      >
        <b class="pop-title">{{ current.title }}</b>
        <span class="pop-who">{{ current.playerIds.map(nameOf).join(', ') }}</span>
        <small class="pop-text">{{ current.text }}</small>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
.tiles { position: relative; }
.tiles-row { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 8px; }

.tile {
  display: grid; place-items: center; width: 46px; height: 46px; border-radius: 10px; cursor: pointer; font-size: 20px;
  color: var(--color-gold-300);
  background: color-mix(in srgb, var(--color-black) 22%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 25%, transparent);
  transition: transform 0.12s, border-color 0.15s, background 0.15s;
}
.tile :deep(svg) { width: 24px; height: 24px; }
.tile:hover { transform: translateY(-2px); }
.tile:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
/* haut-fait remporté par moi : mis en avant, comme la carte sur écran large */
.tile.mine {
  color: var(--color-gold-100);
  border-color: color-mix(in srgb, var(--color-gold-200) 75%, transparent);
  background: color-mix(in srgb, var(--color-gold-200) 10%, transparent);
}
.tile.on { border-color: var(--color-gold-300); background: color-mix(in srgb, var(--color-gold-300) 18%, transparent); }

/* fiche : petite zone par-dessus le bilan, pointe vers la tuile */
.pop {
  position: absolute; top: calc(100% + 9px); z-index: 6; display: flex; flex-direction: column; gap: 1px;
  padding: 9px 12px; border-radius: 10px; text-align: left; line-height: 1.3;
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
  border: 1.5px solid color-mix(in srgb, var(--color-gold-500) 80%, transparent);
  box-shadow: 0 10px 24px color-mix(in srgb, var(--color-black) 55%, transparent);
  transform-origin: var(--arrow) -6px;
}
.pop::before {
  content: ''; position: absolute; top: -7px; left: calc(var(--arrow) - 6px); width: 12px; height: 12px; rotate: 45deg;
  background: var(--color-ink-700);
  border-left: 1.5px solid color-mix(in srgb, var(--color-gold-500) 80%, transparent);
  border-top: 1.5px solid color-mix(in srgb, var(--color-gold-500) 80%, transparent);
}
.pop-title { font-size: 12px; color: var(--color-gold-200); }
.pop-who { font-size: 14px; font-weight: 700; color: var(--color-parchment-50); }
.pop.mine .pop-who { color: var(--color-gold-100); }
.pop-text { font-size: 12px; color: color-mix(in srgb, var(--color-parchment-50) 70%, transparent); }

.pop-enter-active { transition: opacity 0.16s, transform 0.2s cubic-bezier(0.2, 1.4, 0.4, 1); }
.pop-leave-active { transition: opacity 0.1s; }
.pop-enter-from { opacity: 0; transform: scale(0.88) translateY(-4px); }
.pop-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .pop-enter-active { transition: opacity 0.12s; }
  .pop-enter-from { transform: none; }
}
</style>
