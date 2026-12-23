<script setup lang="ts">
import TransitionOverlay from '@/transitions/TransitionOverlay.vue'
import GuestIdentityModal from '@/components/GuestIdentityModal.vue'
import { specialTransition } from '@/transitions/useRouteTransition'
import AppNavbar from '@/components/AppNavbar.vue'
import MobileTabBar from '@/components/navbar/MobileTabBar.vue'
import SidePanel from '@/components/SidePanel.vue'
import SkyBackdrop from '@/components/SkyBackdrop.vue'
import SmokeBackdrop from '@/components/SmokeBackdrop.vue'
import { useRoute } from 'vue-router'
import { watchEffect } from 'vue'

const route = useRoute()
// pages du site : barre de défilement toujours affichée (cf. main.css)
watchEffect(() => document.documentElement.classList.toggle('scroll-always', !!route.meta.navbar))
</script>

<template>
  <!-- transition spéciale (entrée dans un jeu) : routes avec meta.transition, cf. useRouteTransition -->
  <TransitionOverlay />

  <!-- Navbar et décor communs : posés une fois, hors du fondu entre pages, ils ne clignotent plus
       en changeant de page (routes avec meta.navbar / meta.backdrop) -->
  <Transition name="backdrop">
    <SkyBackdrop v-if="route.meta.backdrop === 'sky'" />
    <SmokeBackdrop v-else-if="route.meta.backdrop === 'smoke'" />
  </Transition>
  <AppNavbar v-if="route.meta.navbar" />
  <!-- téléphone : la navigation passe en barre d'onglets, en bas de l'écran -->
  <MobileTabBar v-if="route.meta.navbar" />
  <!-- Paramètres / Inventaire : zone ouverte depuis la navbar -->
  <SidePanel v-if="route.meta.navbar" />

  <!-- entre les autres pages : fondu doux (pas pendant la transition spéciale). Clé = section (1er niveau
       de route) : changer de page dans l'administration, ou d'onglet dans « Mon compte », ne refait pas le fondu -->
  <RouterView v-slot="{ Component, route }">
    <!-- fondu croisé (pas de mode out-in : une navigation pendant le fondu le cassait) -->
    <Transition name="page" :css="!specialTransition">
      <div :key="route.matched[0]?.path ?? route.path">
        <component :is="Component" />
      </div>
    </Transition>
  </RouterView>

  <GuestIdentityModal />
</template>

<style>
/* opacité seulement : pas de transform, qui casserait les éléments en position fixe des pages.
   L'ancienne page s'efface par-dessus la nouvelle, sans prendre de place ni capter les clics. */
.page-enter-active { transition: opacity 0.25s ease-out; }
.page-leave-active {
  transition: opacity 0.18s ease-in;
  position: absolute; top: 0; left: 0; right: 0; z-index: 40;
  pointer-events: none;
}
.page-enter-from, .page-leave-to { opacity: 0; }
/* décor commun (SkyBackdrop, SmokeBackdrop) : simple fondu, il reste en position fixe */
.backdrop-enter-active { transition: opacity 0.25s ease-out; }
.backdrop-leave-active { transition: opacity 0.18s ease-in; }
.backdrop-enter-from, .backdrop-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .page-enter-active, .page-leave-active, .backdrop-enter-active, .backdrop-leave-active { transition: none; }
}
</style>
