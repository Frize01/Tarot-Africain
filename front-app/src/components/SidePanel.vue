<script setup lang="ts">
/**
 * Zone latérale ouverte depuis la navbar (useSidePanel) : Paramètres ou Blasons.
 * Ordinateur : colonne pleine hauteur à droite, qui pousse la navbar vers la gauche (--side-panel-w).
 * Mobile : feuille qui remonte par le bas, sous la navbar. La tuile allumée de la navbar indique la zone ouverte ;
 * Échap ou un clic à côté la ferment.
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useSidePanel } from '@/composables/useSidePanel'
import { useAuth } from '@/composables/useAuth'
import { AchievementDetail, AchievementGrid, useMyRewards, type Achievement } from '@/rewards'
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import VSkeleton from '@/components/VSkeleton.vue'
import VIcon from '@/components/VIcon.vue'

const { current, open, close } = useSidePanel()
const { isLoggedIn, isGuest } = useAuth()
const rewards = useMyRewards()
const route = useRoute()
const router = useRouter()

const isMember = computed(() => isLoggedIn.value && !isGuest.value)
const title = computed(() => (current.value === 'badges' ? 'Mes blasons' : 'Paramètres'))

const selected = ref<Achievement | null>(null)
watch(current, () => { selected.value = null })

// changer de page referme la zone (la tuile de la page reprend la main)
watch(() => route.path, close)
// ancien lien /parametres (redirigé vers /?parametres) : ouvre la zone et nettoie l'URL
watch(() => route.query.parametres, (q) => {
  if (q === undefined) return
  open('settings')
  const { parametres: _, ...query } = route.query
  router.replace({ query })
}, { immediate: true })
// les blasons ne concernent que les membres (déconnexion : on referme)
watch(isMember, (m) => { if (!m && current.value === 'badges') close() })

const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape' && current.value) close() }
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <Transition name="side-dim">
    <div v-if="current" class="fixed inset-0 z-40 bg-black/40 sm:bg-black/15" aria-hidden="true" @click="close" />
  </Transition>

  <Transition name="side">
    <aside
      v-if="current"
      class="side-panel cst-panel fixed z-40 flex flex-col overflow-hidden backdrop-blur-md"
      role="dialog" :aria-label="title"
    >
      <div class="flex items-center justify-between gap-3 border-b border-gold-300/15 px-5 py-3">
        <h2 class="min-w-0 font-luckiest text-[16px] uppercase tracking-[0.25em] text-gold-300">
          {{ title }}
          <span v-if="current === 'badges' && rewards.loaded" class="ml-1 font-sans text-sm font-bold tabular-nums tracking-normal text-gold-200">
            {{ rewards.unlockedCount }} / {{ rewards.achievements.length }}
          </span>
        </h2>
        <button
          type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-parchment-50/50 transition hover:bg-gold-300/10 hover:text-gold-200"
          aria-label="Fermer" @click="close"
        >
          <VIcon name="close" class="h-5 w-5" />
        </button>
      </div>

      <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-5">
        <PlayerPreferences v-if="current === 'settings'" />

        <template v-else>
          <AchievementGrid v-if="rewards.loaded" v-model:selected="selected" :achievements="rewards.achievements" class="!grid-cols-4 !gap-x-4 !gap-y-3" />
          <div v-else class="grid grid-cols-4 gap-x-4 gap-y-3" aria-busy="true" aria-label="Chargement des blasons">
            <VSkeleton v-for="i in 12" :key="i" class="shield-sk mx-auto aspect-[54/67] w-full max-w-[62px]" />
          </div>
        </template>
      </div>

      <!-- détail du blason sélectionné, toujours visible en bas -->
      <AchievementDetail v-if="current === 'badges'" class="border-t border-gold-300/15 px-5 py-3" :achievement="selected" />
    </aside>
  </Transition>
</template>

<style scoped>
/* Mobile : feuille qui remonte par le bas */
.side-panel {
  left: 0; right: 0; bottom: 0;
  max-height: 80vh;
  border-bottom-left-radius: 0; border-bottom-right-radius: 0; border-bottom: none;
}
/* Ordinateur : colonne pleine hauteur à droite (la navbar se décale d'autant, cf. AppNavbar) */
@media (min-width: 640px) {
  .side-panel {
    left: auto; right: 0; top: 0; bottom: 0;
    width: var(--side-panel-w); max-height: none;
    border-radius: 0;
    border: none;
    border-left: 1.5px solid color-mix(in srgb, var(--color-gold-300) 75%, transparent);
  }
}

.side-enter-active, .side-leave-active { transition: transform 0.3s cubic-bezier(0.2, 0.9, 0.3, 1), opacity 0.2s ease; }
.side-enter-from, .side-leave-to { transform: translateY(100%); opacity: 0; }
@media (min-width: 640px) {
  .side-enter-from, .side-leave-to { transform: translateX(100%); }
}
.side-dim-enter-active, .side-dim-leave-active { transition: opacity 0.2s ease; }
.side-dim-enter-from, .side-dim-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .side-enter-active, .side-leave-active, .side-dim-enter-active, .side-dim-leave-active { transition: none; }
}

/* même silhouette que les blasons (AchievementShield) */
.shield-sk { clip-path: polygon(0 0, 100% 0, 100% 64.5%, 50% 100%, 0 64.5%); }
</style>
