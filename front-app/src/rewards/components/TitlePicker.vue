<script setup lang="ts">
/**
 * Mon titre, sous mon pseudo : un clic ouvre une bulle pour en choisir un parmi ceux obtenus
 * (les autres sont grisés, avec comment les obtenir). Se ferme avec Échap ou un clic à côté.
 */
import { onMounted, onUnmounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import { useMyRewards } from '../useMyRewards'
import TitleBadge from './TitleBadge.vue'
import { titleEffectClass } from '../effects'
import VIcon from '@/components/VIcon.vue'

const rewards = useMyRewards()
const toast = useToast()
const open = ref(false)
const root = ref<HTMLElement>()

async function pick(id: number | null) {
  const changed = id !== rewards.activeTitleId
  const res = await rewards.setActiveTitle(id)
  if (!res.success) toast.error(res.message || 'Impossible de changer de titre')
  else if (changed) toast.success(id === null ? 'Titre retiré' : 'Titre mis à jour ✅')
  open.value = false
}

const onPointerDown = (e: PointerEvent) => { if (open.value && !root.value?.contains(e.target as Node)) open.value = false }
const onKeydown = (e: KeyboardEvent) => { if (e.key === 'Escape') open.value = false }
onMounted(() => {
  document.addEventListener('pointerdown', onPointerDown)
  window.addEventListener('keydown', onKeydown)
})
onUnmounted(() => {
  document.removeEventListener('pointerdown', onPointerDown)
  window.removeEventListener('keydown', onKeydown)
})

const NONE = { id: null, label: 'Sans titre', earned: true, hint: null }
</script>

<template>
  <div ref="root" class="relative">
    <button
      type="button"
      class="inline-flex items-center gap-1 text-sm text-parchment-50/65 underline-offset-4 transition hover:text-gold-200 hover:underline"
      :aria-expanded="open" aria-haspopup="true" aria-controls="title-picker" title="Choisir mon titre"
      @click="open = !open"
    >
      <TitleBadge :title="rewards.activeTitle" empty="Sans titre" />
      <VIcon name="chevron-down" class="h-3 w-3 transition" :class="open ? 'rotate-180' : ''" stroke-width="2.5" />
    </button>

    <Transition name="bubble">
      <div
        v-if="open" id="title-picker"
        class="bubble absolute left-1/2 top-full z-30 mt-3 w-60 -translate-x-1/2 rounded-xl border-[1.5px] border-gold-300/75 bg-ink-950 p-1.5 text-left text-parchment-50 shadow-[0_18px_40px_-10px_color-mix(in_srgb,_var(--color-black)_80%,_transparent)]"
        role="radiogroup" aria-label="Mon titre"
      >
        <p class="mb-1 border-b border-gold-300/15 px-2 pb-2 pt-1 text-[10px] font-bold uppercase tracking-[0.2em] text-gold-300/80">
          Mon titre <span class="tabular-nums tracking-normal text-gold-200">· {{ rewards.earnedTitlesCount }} / {{ rewards.titles.length }}</span>
        </p>
        <div class="max-h-60 overflow-y-auto">
          <button
            v-for="t in [NONE, ...rewards.sortedTitles]" :key="t.id ?? 'none'"
            type="button" role="radio"
            :aria-checked="rewards.activeTitleId === t.id" :disabled="!t.earned || rewards.saving"
            class="flex w-full items-center gap-2 rounded-lg px-2 py-1.5 text-left text-sm transition disabled:cursor-not-allowed"
            :class="rewards.activeTitleId === t.id
              ? 'bg-gold-300/15 font-bold text-gold-200'
              : t.earned ? 'text-parchment-50/85 hover:bg-gold-300/10 hover:text-parchment-50' : 'text-parchment-50/35'"
            @click="pick(t.id)"
          >
            <span class="w-4 shrink-0 text-center text-xs" aria-hidden="true"><VIcon v-if="rewards.activeTitleId === t.id" name="check" /></span>
            <span class="min-w-0">
              <span class="block truncate" :class="[t.id === null ? 'italic' : '', t.earned && 'effect' in t ? titleEffectClass(t.effect) : '']">{{ t.label }}</span>
              <span v-if="!t.earned && t.hint" class="block truncate text-[11px] italic">{{ t.hint }}</span>
            </span>
          </button>
        </div>
      </div>
    </Transition>
  </div>
</template>

<style scoped>
/* pointe de la bulle, vers le titre */
.bubble::before {
  content: ''; position: absolute; left: 50%; top: -8px; width: 14px; height: 14px;
  transform: translateX(-50%) rotate(45deg);
  background: var(--color-ink-950);
  border-left: 1.5px solid color-mix(in srgb, var(--color-gold-300) 75%, transparent);
  border-top: 1.5px solid color-mix(in srgb, var(--color-gold-300) 75%, transparent);
}
.bubble-enter-active, .bubble-leave-active { transition: opacity 0.18s ease, transform 0.18s ease; }
.bubble-enter-from, .bubble-leave-to { opacity: 0; transform: translate(-50%, -6px); }
</style>
