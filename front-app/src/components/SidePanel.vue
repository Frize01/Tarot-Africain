<script setup lang="ts">
/**
 * Zone latérale ouverte depuis la navbar (useSidePanel) : Paramètres ou Inventaire.
 * Ordinateur : colonne pleine hauteur à droite ; la page (navbar comprise) se resserre à sa gauche
 * (classe side-open sur <html>, largeur --side-panel-w, cf. main.css) et reste utilisable.
 * Mobile : feuille qui remonte par le bas, sous la navbar, sur un voile ; un clic sur le voile la ferme.
 * Au-dessus des pages (rochers de la crypte en z-40 compris), sous la navbar (z-50).
 * La tuile allumée de la navbar indique la zone ouverte ; Échap, la croix ou la tuile la ferment.
 */
import { computed, onBeforeUnmount, onMounted, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useSidePanel } from '@/composables/useSidePanel'
import { useAuth } from '@/composables/useAuth'
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import InventoryPanel from '@/components/InventoryPanel.vue'
import VIcon from '@/components/VIcon.vue'

/** version de l'application (package.json), affichée en pied des paramètres */
const appVersion = __APP_VERSION__

const { current, open, close } = useSidePanel()
const { isLoggedIn, isGuest } = useAuth()
const route = useRoute()
const router = useRouter()

const isMember = computed(() => isLoggedIn.value && !isGuest.value)
const title = computed(() => (current.value === 'inventory' ? 'Inventaire' : 'Paramètres'))

// changer de page referme la zone (la tuile de la page reprend la main)
watch(() => route.path, close)
// ancien lien /parametres (redirigé vers /?parametres) : ouvre la zone et nettoie l'URL
watch(() => route.query.parametres, (q) => {
  if (q === undefined) return
  open('settings')
  const { parametres: _, ...query } = route.query
  router.replace({ query })
}, { immediate: true })
// l'inventaire ne concerne que les membres (déconnexion : on referme)
watch(isMember, (m) => { if (!m && current.value === 'inventory') close() })

// ordinateur : la page se resserre à gauche de la zone (main.css)
watchEffect(() => document.documentElement.classList.toggle('side-open', !!current.value))
onBeforeUnmount(() => document.documentElement.classList.remove('side-open'))

const onKey = (e: KeyboardEvent) => { if (e.key === 'Escape' && current.value) close() }
onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<template>
  <Transition name="side-dim">
    <div v-if="current" class="fixed inset-0 z-[45] bg-black/40 sm:hidden" aria-hidden="true" @click="close" />
  </Transition>

  <Transition name="side">
    <aside
      v-if="current"
      class="side-panel cst-panel fixed z-[45] flex flex-col overflow-hidden backdrop-blur-md"
      :class="{ 'is-tall': current === 'inventory' }"
      role="dialog" :aria-label="title"
    >
      <div class="flex items-center justify-between gap-3 border-b border-gold-300/15 px-5 py-3">
        <h2 class="min-w-0 font-luckiest text-[16px] uppercase tracking-[0.25em] text-gold-300">
          {{ title }}
        </h2>
        <button
          type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-parchment-50/50 transition hover:bg-gold-300/10 hover:text-gold-200"
          aria-label="Fermer" @click="close"
        >
          <VIcon name="close" class="h-5 w-5" />
        </button>
      </div>

      <template v-if="current === 'settings'">
        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-5">
          <PlayerPreferences />
        </div>
        <!-- version de l'application, en pied de panneau (hors défilement) -->
        <p class="shrink-0 border-t border-gold-300/15 px-5 py-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] text-center text-[11px] tracking-[0.15em] text-parchment-50/40">
          Cartes sur Table · version {{ appVersion }}
        </p>
      </template>
      <InventoryPanel v-else />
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
/* inventaire : hauteur fixe, la feuille ne saute pas d'un onglet à l'autre */
@media (max-width: 639.98px) { .side-panel.is-tall { height: 80vh; } }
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
</style>
