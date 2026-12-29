<script setup lang="ts">
/**
 * Mes blasons : un aperçu (les derniers obtenus, puis les plus avancés) ; « Voir tout » mène à l'onglet Succès de la page Joueur.
 * Données : useMyRewards (chargées par la page).
 */
import { computed, ref } from 'vue'
import { useRouter } from 'vue-router'
import { useMyRewards } from '../useMyRewards'
import type { Achievement } from '../types'
import AchievementGrid from './AchievementGrid.vue'
import AchievementDetail from './AchievementDetail.vue'
import VSkeleton from '@/components/VSkeleton.vue'
import TypeText from '@/components/TypeText.vue'

const props = withDefaults(defineProps<{ preview?: number }>(), { preview: 6 })

const rewards = useMyRewards()
const selected = ref<Achievement | null>(null)
const router = useRouter()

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
    <div class="mb-4 flex items-baseline justify-between text-parchment-100">
      <h3 class="font-luckiest text-[15px] uppercase tracking-[0.25em] text-gold-300">Blasons</h3>
      <!-- tous les blasons : onglet Succès -->
      <button
        v-if="rewards.loaded" type="button"
        class="shrink-0 text-xs font-bold uppercase tabular-nums tracking-wider text-gold-200 transition hover:text-gold-100"
        :aria-label="`Voir tous les blasons (${rewards.unlockedCount} obtenus sur ${rewards.achievements.length})`"
        @click="router.replace({ path: '/account', query: { onglet: 'succes' } })"
      ><TypeText :text="`${rewards.unlockedCount}/${rewards.achievements.length} >`" /></button>
      <VSkeleton v-else class="h-4 w-14" />
    </div>

    <AchievementGrid v-if="rewards.loaded" v-model:selected="selected" :achievements="previewList" class="reveal !grid-cols-4 !gap-x-4 !gap-y-3" />
    <!-- chargement : blasons fantômes de la même taille (la page ne grandit pas à l'arrivée des données) -->
    <div v-else class="grid grid-cols-4 gap-x-4 gap-y-3" aria-busy="true" aria-label="Chargement des blasons">
      <VSkeleton v-for="i in preview" :key="i" class="shield-sk mx-auto aspect-[54/67] w-full max-w-[62px]" />
    </div>
    <AchievementDetail class="mt-4" :achievement="selected" />

  </section>
</template>

<style scoped>
/* même silhouette que les blasons (AchievementShield) */
.shield-sk { clip-path: polygon(0 0, 100% 0, 100% 64.5%, 50% 100%, 0 64.5%); }
</style>
