<script setup lang="ts">
/**
 * Mes blasons : un aperçu (les derniers obtenus, puis les plus avancés) et la fenêtre « Voir tout ».
 * Données : useMyRewards (chargées par la page).
 */
import { computed, ref } from 'vue'
import AccountDialog from '@/components/account/AccountDialog.vue'
import { useMyRewards } from '../useMyRewards'
import type { Achievement } from '../types'
import AchievementGrid from './AchievementGrid.vue'
import AchievementDetail from './AchievementDetail.vue'

const props = withDefaults(defineProps<{ preview?: number }>(), { preview: 6 })

const rewards = useMyRewards()
const selected = ref<Achievement | null>(null)
/** fenêtre « Voir tout » ouverte (v-model:show-all : ex. ouverte depuis l'URL) */
const showAll = defineModel<boolean>('showAll', { default: false })

const previewList = computed(() => {
  const ratio = (a: Achievement) => (a.progress ? a.progress.current / a.progress.goal : 0)
  const earned = rewards.achievements.filter((a) => a.earnedAt)
    .sort((a, b) => String(b.earnedAt).localeCompare(String(a.earnedAt)))
  const locked = rewards.achievements.filter((a) => !a.earnedAt).sort((a, b) => ratio(b) - ratio(a))
  return [...earned, ...locked].slice(0, props.preview)
})
</script>

<template>
  <section>
    <div class="mb-3 flex items-baseline justify-between px-1">
      <h3 class="font-display text-xl text-[#f6e3bd]">Blasons</h3>
      <span class="text-xs font-bold tabular-nums text-[#d9a441]">{{ rewards.unlockedCount }} / {{ rewards.achievements.length }}</span>
    </div>

    <AchievementGrid v-model:selected="selected" :achievements="previewList" class="xl:grid-cols-3" />
    <AchievementDetail class="mt-4" :achievement="showAll ? null : selected" />

    <div v-if="rewards.achievements.length > preview" class="mt-2 text-center">
      <button
        type="button"
        class="rounded-xl border-b-4 border-black/70 bg-[#1f2a3a] px-4 py-2 text-xs font-black uppercase tracking-wider text-white shadow-[0_6px_14px_-4px_rgba(0,0,0,0.6)] transition hover:bg-[#26344a] active:translate-y-[3px] active:border-b"
        @click="showAll = true"
      >
        Voir tous les blasons ({{ rewards.achievements.length }})
      </button>
    </div>

    <AccountDialog :open="showAll" @close="showAll = false">
      <template #title>
        Mes blasons
        <span class="ml-1 align-middle font-sans text-sm font-bold tabular-nums text-[#d9a441]">{{ rewards.unlockedCount }} / {{ rewards.achievements.length }}</span>
      </template>

      <AchievementGrid v-model:selected="selected" :achievements="rewards.achievements" />

      <!-- détail du blason sélectionné, toujours visible en bas -->
      <template #footer>
        <AchievementDetail class="border-t border-white/10 px-4 py-3 sm:px-6" :achievement="selected" />
      </template>
    </AccountDialog>
  </section>
</template>
