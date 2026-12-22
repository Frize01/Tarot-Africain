<script setup lang="ts">
/**
 * Graphique en plein écran (mobile) : par-dessus tout, un titre, le graphique avec toute la hauteur
 * disponible (le slot reçoit `height`), et une astuce pour passer en paysage quand l'écran est en portrait.
 * Se ferme avec ✕ ou Échap.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import VIcon from '@/components/VIcon.vue'

const props = defineProps<{ open: boolean; title: string }>()
const emit = defineEmits<{ close: [] }>()

/** hauteur laissée au graphique : écran moins en-tête, légende et marges */
const height = ref(260)
const portrait = ref(false)
const closeBtn = ref<HTMLButtonElement | null>(null)

function measure() {
  height.value = Math.max(180, Math.min(520, window.innerHeight - 190))
  portrait.value = window.innerHeight > window.innerWidth
}
function onKey(e: KeyboardEvent) {
  if (props.open && e.key === 'Escape') emit('close')
}
onMounted(() => {
  measure()
  window.addEventListener('resize', measure)
  document.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
  window.removeEventListener('resize', measure)
  document.removeEventListener('keydown', onKey)
})
watch(() => props.open, (v) => {
  if (!v) return
  measure()
  requestAnimationFrame(() => closeBtn.value?.focus())
})
</script>

<template>
  <Teleport to="body">
    <Transition name="cf">
      <div v-if="open" class="cf" role="dialog" aria-modal="true" :aria-label="title">
        <header class="cf-head">
          <h2 class="cf-title">{{ title }}</h2>
          <button ref="closeBtn" type="button" class="cf-close" aria-label="Fermer" @click="emit('close')">
            <VIcon name="close" />
          </button>
        </header>
        <p v-if="portrait" class="cf-hint">Tourne ton téléphone pour agrandir le graphique</p>
        <div class="cf-body">
          <slot :height="height" />
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.cf {
  position: fixed; inset: 0; z-index: 115; display: flex; flex-direction: column;
  padding: max(12px, env(safe-area-inset-top)) max(14px, env(safe-area-inset-right)) max(12px, env(safe-area-inset-bottom)) max(14px, env(safe-area-inset-left));
  background: linear-gradient(180deg, var(--color-ink-700), var(--color-ink-900));
}
.cf-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
.cf-title { margin: 0; font-size: 12px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--color-gold-300); }
.cf-close {
  display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%; cursor: pointer;
  color: var(--color-gold-200); background: color-mix(in srgb, var(--color-black) 30%, transparent);
  border: 1px solid color-mix(in srgb, var(--color-gold-500) 45%, transparent);
}
.cf-close:focus-visible { outline: 2px solid var(--color-gold-300); outline-offset: 2px; }
.cf-hint { margin: 0 0 10px; font-size: 12px; font-style: italic; color: color-mix(in srgb, var(--color-parchment-50) 55%, transparent); }
.cf-body { flex: 1; min-height: 0; display: flex; flex-direction: column; justify-content: center; }

.cf-enter-active, .cf-leave-active { transition: opacity 0.2s, transform 0.25s cubic-bezier(0.2, 1, 0.4, 1); }
.cf-enter-from, .cf-leave-to { opacity: 0; transform: translateY(16px); }
@media (prefers-reduced-motion: reduce) {
  .cf-enter-from, .cf-leave-to { transform: none; }
}
</style>
