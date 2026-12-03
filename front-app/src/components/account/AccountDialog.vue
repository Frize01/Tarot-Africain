<script setup lang="ts">
/**
 * Fenêtre de « Mon compte » (cadre bois + tapis) : monte du bas sur mobile, apparaît au centre sinon.
 * Se ferme avec Échap, la croix ou un clic à côté ; la page ne défile plus derrière.
 * Les fenêtres peuvent s'empiler (ex. bilan d'une partie par-dessus « Toutes mes parties ») :
 * Échap ferme seulement celle du dessus, et la page reste bloquée tant qu'il en reste une ouverte.
 */
import { onUnmounted, useId, watch } from 'vue'
import './theme.css'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ close: [] }>()
const titleId = useId()

function onKeydown(e: KeyboardEvent) {
  if (e.key === 'Escape' && stack.at(-1) === titleId) emit('close')
}
function remove() {
  const i = stack.indexOf(titleId)
  if (i >= 0) stack.splice(i, 1)
  window.removeEventListener('keydown', onKeydown)
  if (!stack.length) document.body.style.overflow = ''
}
watch(() => props.open, (open) => {
  if (!open) return remove()
  stack.push(titleId)
  document.body.style.overflow = 'hidden'
  window.addEventListener('keydown', onKeydown)
}, { immediate: true })
onUnmounted(remove)
</script>

<script lang="ts">
/** fenêtres ouvertes, de la plus ancienne à celle du dessus */
const stack: string[] = []
</script>

<template>
  <Teleport to="body">
    <Transition name="acc-dialog">
      <div
        v-if="open" class="fixed inset-0 z-50 flex items-end justify-center bg-black/70 p-0 backdrop-blur-sm sm:items-center sm:p-6"
        @click.self="emit('close')"
      >
        <div
          class="acc-wood acc-dialog-panel flex max-h-[88vh] w-full max-w-2xl flex-col rounded-t-[24px] p-2 sm:rounded-[24px] sm:p-2.5"
          role="dialog" aria-modal="true" :aria-labelledby="titleId"
        >
          <div class="acc-felt flex min-h-0 flex-1 flex-col rounded-[18px] text-[#f6e3bd] sm:rounded-[16px]">
            <div class="flex items-center justify-between gap-3 px-4 pb-2 pt-4 sm:px-6">
              <h2 :id="titleId" class="font-display min-w-0 text-2xl text-[#f6e3bd]">
                <slot name="title" />
              </h2>
              <button
                type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-[#9fb1c2] transition hover:bg-white/10 hover:text-white"
                aria-label="Fermer" @click="emit('close')"
              >
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
              </button>
            </div>

            <div class="min-h-0 flex-1 overflow-y-auto border-t border-white/10 px-4 py-5 sm:px-6">
              <slot />
            </div>

            <slot name="footer" />
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.acc-dialog-enter-active, .acc-dialog-leave-active { transition: opacity 0.25s ease; }
.acc-dialog-enter-active .acc-dialog-panel, .acc-dialog-leave-active .acc-dialog-panel { transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.3, 1); }
.acc-dialog-enter-from, .acc-dialog-leave-to { opacity: 0; }
.acc-dialog-enter-from .acc-dialog-panel, .acc-dialog-leave-to .acc-dialog-panel { transform: translateY(40px); }
@media (prefers-reduced-motion: reduce) {
  .acc-dialog-enter-active .acc-dialog-panel, .acc-dialog-leave-active .acc-dialog-panel { transition: none; }
}
</style>
