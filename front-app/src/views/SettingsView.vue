<script setup lang="ts">
/**
 * Page « Paramètres » (/parametres) : préférences du joueur, communes à tous les jeux
 * (affichage 2D / 3D, qualité 3D, son, animations, vibrations).
 * Accessible à tous (invités et visiteurs compris) : les réglages sont stockés dans le navigateur.
 * En partie, les mêmes réglages restent disponibles via le rouage de la table (GameSettings).
 */
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import VIcon from '@/components/VIcon.vue'
</script>

<template>
  <main class="relative min-h-screen text-parchment-50">
    <div class="mx-auto max-w-xl px-3 pb-20 pt-28 sm:px-6 sm:pt-32">
      <div class="cst-panel overflow-hidden backdrop-blur-md">
        <div class="border-b border-gold-300/15 px-5 py-6 text-center sm:px-8">
          <h1 class="flex items-center justify-center gap-3 font-luckiest text-3xl text-parchment-50 [text-shadow:0_3px_0_var(--color-ink-975)] sm:text-4xl">
            <VIcon name="suit-spade" class="text-base text-gold-300/70" />
            Paramètres
            <VIcon name="suit-club" class="text-base text-gold-300/70" />
          </h1>
          <p class="mt-1 text-sm italic text-parchment-50/65">Réglages de jeu, enregistrés sur cet appareil.</p>
        </div>

        <div class="px-4 pb-6 pt-5 sm:px-7 sm:pb-8">
          <PlayerPreferences />
        </div>
      </div>
    </div>
  </main>
</template>
