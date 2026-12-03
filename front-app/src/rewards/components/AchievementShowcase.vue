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
import VSkeleton from '@/components/VSkeleton.vue'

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
      <!-- tous les blasons : fenêtre « Mes blasons » -->
      <button
        v-if="rewards.loaded" type="button"
        class="shrink-0 rounded-md px-2 py-1 text-xs font-bold uppercase tabular-nums tracking-wider text-[#d9a441] transition hover:bg-white/10"
        :aria-label="`Voir tous les blasons (${rewards.unlockedCount} obtenus sur ${rewards.achievements.length})`"
        @click="showAll = true"
      >{{ rewards.unlockedCount }} / {{ rewards.achievements.length }} ›</button>
      <VSkeleton v-else class="h-4 w-14" />
    </div>

    <AchievementGrid v-if="rewards.loaded" v-model:selected="selected" :achievements="previewList" class="xl:grid-cols-3" />
    <!-- chargement : blasons fantômes de la même taille (la page ne grandit pas à l'arrivée des données) -->
    <div v-else class="grid grid-cols-3 gap-3 sm:grid-cols-6 xl:grid-cols-3" aria-busy="true" aria-label="Chargement des blasons">
      <VSkeleton v-for="i in preview" :key="i" class="shield-sk mx-auto aspect-[5/6] w-full max-w-[84px]" />
    </div>
    <AchievementDetail class="mt-4" :achievement="showAll ? null : selected" />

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

<style scoped>
/* même silhouette que les blasons (AchievementShield) */
.shield-sk { clip-path: polygon(0 0, 100% 0, 100% 62%, 50% 100%, 0 62%); }
</style>
