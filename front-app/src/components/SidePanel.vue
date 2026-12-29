<script setup lang="ts">
/**
 * Zone latérale « Paramètres » ouverte depuis la navbar (useSidePanel), en deux onglets :
 * Jeu (préférences d'affichage, son…) et Compte (identité, mot de passe, déconnexion).
 * Ordinateur : colonne pleine hauteur à droite ; la page (navbar comprise) se resserre à sa gauche
 * (classe side-open sur <html>, largeur --side-panel-w, cf. main.css) et reste utilisable.
 * Téléphone : feuille qui remonte par le bas, au-dessus de la barre d'onglets (MobileTabBar), sur un
 * voile ; un clic sur le voile la ferme. Elle y ajoute ce que la barre n'a pas (Administration).
 * Au-dessus des pages (rochers de la crypte en z-40 compris), sous la navbar (z-50).
 * La tuile allumée de la navbar indique la zone ouverte ; Échap, la croix ou la tuile la ferment.
 */
import { computed, onBeforeUnmount, onMounted, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useSidePanel } from '@/composables/useSidePanel'
import { useAuth } from '@/composables/useAuth'
import { useLogout } from '@/composables/useLogout'
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import AccountSettings from '@/components/account/AccountSettings.vue'
import VIcon from '@/components/VIcon.vue'
import { tapForViewportDebug } from '@/composables/useViewportDebug'

/** version de l'application (package.json), affichée en pied des paramètres */
const appVersion = __APP_VERSION__

const { current, tab, open, close } = useSidePanel()
const { isLoggedIn, isGuest, isAdmin } = useAuth()
const { logout, loggingOut } = useLogout()
const route = useRoute()
const router = useRouter()

const isMember = computed(() => isLoggedIn.value && !isGuest.value)
const title = 'Paramètres'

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

      <!-- onglets : Jeu / Compte -->
      <div class="flex gap-1 border-b border-gold-300/15 px-3 sm:px-4" role="tablist" aria-label="Paramètres">
        <button
          v-for="t in [{ key: 'game', label: 'Jeu' }, { key: 'account', label: 'Compte' }] as const" :key="t.key"
          type="button" role="tab" :aria-selected="tab === t.key"
          class="-mb-px flex-1 border-b-2 px-1 pb-2.5 pt-2.5 text-xs font-bold uppercase tracking-[0.2em] transition"
          :class="tab === t.key ? 'border-gold-300 text-gold-200' : 'border-transparent text-parchment-50/50 hover:text-parchment-50/80'"
          @click="tab = t.key"
        >{{ t.label }}</button>
      </div>

      <div class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-5">
        <template v-if="tab === 'game'">
          <PlayerPreferences />
          <!-- téléphone : ce que la barre d'onglets ne porte pas -->
          <RouterLink v-if="isAdmin" to="/admin" class="side-link mt-5 sm:hidden">
            <VIcon name="admin" class="h-5 w-5" /> Administration
          </RouterLink>
        </template>
        <AccountSettings v-else-if="isMember" />
        <!-- invité ou visiteur : pas de compte à régler -->
        <div v-else class="flex flex-col gap-3">
          <p class="text-sm text-parchment-50/60">
            {{ isGuest ? 'Tu joues en invité : crée un compte pour garder tes parties, tes succès et ton personnage.' : 'Connecte-toi pour gérer ton compte.' }}
          </p>
          <RouterLink to="/auth" class="side-link">
            <VIcon name="login" class="h-5 w-5" /> {{ isGuest ? 'Créer un compte / Se connecter' : 'Se connecter' }}
          </RouterLink>
          <button v-if="isGuest" type="button" class="side-link side-link--danger" :disabled="loggingOut" @click="logout('')">
            <VIcon name="logout" class="h-5 w-5" /> Quitter le mode invité
          </button>
        </div>
      </div>
      <!-- version de l'application, en pied de panneau (hors défilement) -->
      <p class="shrink-0 border-t border-gold-300/15 px-5 py-2.5 pb-[max(0.625rem,env(safe-area-inset-bottom))] text-center text-[11px] tracking-[0.15em] text-parchment-50/40"
         @click="tapForViewportDebug">
        <!-- 5 touches : diagnostic de l'écran (cf. ViewportDebug.vue) -->
        Cartes sur Table · version {{ appVersion }}
      </p>
    </aside>
  </Transition>
</template>

<style scoped>
/* Téléphone : feuille qui remonte par le bas, posée sur la barre d'onglets */
.side-panel {
  --sheet-bottom: calc(var(--tabbar-h) + env(safe-area-inset-bottom));
  left: 0; right: 0; bottom: var(--sheet-bottom);
  max-height: calc(100dvh - var(--sheet-bottom) - 12px);
  border-bottom-left-radius: 0; border-bottom-right-radius: 0; border-bottom: none;
}
/* hauteur fixe sur téléphone : la feuille ne saute pas d'un onglet à l'autre */
@media (max-width: 639.98px) { .side-panel { height: min(640px, calc(100dvh - var(--sheet-bottom) - 12px)); } }
/* liens propres au téléphone (Administration, quitter le mode invité) */
.side-link {
  display: flex; align-items: center; gap: 10px;
  min-height: 48px; padding: 0 16px;
  border-radius: 10px;
  border: 1px solid color-mix(in srgb, var(--color-gold-300) 25%, transparent);
  background: color-mix(in srgb, var(--color-gold-300) 4%, transparent);
  font-size: 14px; font-weight: 700; color: var(--color-gold-200);
}
.side-link--danger { color: var(--color-ruby-300); border-color: color-mix(in srgb, var(--color-ruby-500) 35%, transparent); }
.side-link:disabled { opacity: 0.5; }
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
