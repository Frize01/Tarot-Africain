<script setup lang="ts">
/**
 * Page « Paramètres » (/parametres) : préférences du joueur, communes à tous les jeux
 * (affichage 2D / 3D, qualité 3D, son, animations, vibrations).
 * Accessible à tous (invités et visiteurs compris) : les réglages sont stockés dans le navigateur.
 * En partie, les mêmes réglages restent disponibles via le rouage de la table (GameSettings).
 */
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import '@/components/account/theme.css'
import VIcon from '@/components/VIcon.vue'
</script>

<template>


  <main class="relative min-h-screen text-mist-50">
    <div class="mx-auto max-w-xl px-3 pb-20 pt-28 sm:px-6 sm:pt-32">
      <!-- La table : cadre bois + tapis -->
      <div class="acc-wood rounded-[28px] p-2.5 shadow-[0_30px_60px_-20px_color-mix(in_srgb,_var(--color-black)_80%,_transparent)] sm:p-3">
        <div class="acc-felt rounded-[20px] px-4 pb-6 pt-7 sm:px-7 sm:pb-8 sm:pt-9">
          <div class="mb-6 text-center">
            <h1 class="font-display flex items-center justify-center gap-3 text-3xl text-parchment-100 [text-shadow:0_3px_0_color-mix(in srgb, var(--color-black) 40%, transparent)] sm:text-4xl">
              <VIcon name="suit-spade" class="text-base" color="var(--color-gold-500)" />
              Paramètres
              <VIcon name="suit-club" class="text-base" color="var(--color-gold-500)" />
            </h1>
            <p class="mt-1 text-sm text-mist-400">Réglages de jeu, enregistrés sur cet appareil.</p>
          </div>

          <!-- les lignes de réglage (fond semi-transparent) se posent directement sur le tapis -->
          <PlayerPreferences />
        </div>
      </div>
    </div>
  </main>
</template>

