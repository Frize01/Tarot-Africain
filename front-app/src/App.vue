<script setup lang="ts">
import TransitionOverlay from '@/transitions/TransitionOverlay.vue'
import GuestIdentityModal from '@/components/GuestIdentityModal.vue'
import { specialTransition } from '@/transitions/useRouteTransition'
</script>

<template>
  <!-- transition spéciale (entrée dans un jeu) : routes avec meta.transition, cf. useRouteTransition -->
  <TransitionOverlay />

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
@media (prefers-reduced-motion: reduce) {
  .page-enter-active, .page-leave-active { transition: none; }
}
</style>
