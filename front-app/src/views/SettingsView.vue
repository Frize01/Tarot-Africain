<script setup lang="ts">
/**
 * Page « Paramètres » (/parametres) : préférences du joueur, communes à tous les jeux
 * (affichage 2D / 3D, qualité 3D, son, animations, vibrations).
 * Accessible à tous (invités et visiteurs compris) : les réglages sont stockés dans le navigateur.
 * En partie, les mêmes réglages restent disponibles via le rouage de la table (GameSettings).
 */
import AppNavbar from '@/components/AppNavbar.vue'
import PlayerPreferences from '@/core/settings/PlayerPreferences.vue'
import '@/components/account/theme.css'
import bushCastle from '@/asset/bushCastle.webp'
import only_castle from '@/asset/only_castle.webp'
import only_background from '@/asset/only_background.webp'
</script>

<template>
  <AppNavbar />

  <!-- Fond paysage château (fixe), comme « Mon compte » -->
  <div class="fixed inset-0 -z-10 bg-[#0d1420]">
    <img :src="only_background" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom" />
    <img :src="only_castle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-75" />
    <img :src="bushCastle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-10" />
    <div class="absolute inset-0 bg-gradient-to-b from-transparent via-[#0d1420]/20 to-[#05080d]/80" />
  </div>

  <main class="relative min-h-screen text-white">
    <div class="mx-auto max-w-xl px-3 pb-20 pt-28 sm:px-6 sm:pt-32">
      <!-- La table : cadre bois + tapis -->
      <div class="acc-wood rounded-[28px] p-2.5 shadow-[0_30px_60px_-20px_rgba(0,0,0,0.8)] sm:p-3">
        <div class="acc-felt rounded-[20px] px-4 pb-6 pt-7 sm:px-7 sm:pb-8 sm:pt-9">
          <div class="mb-6 text-center">
            <h1 class="font-display flex items-center justify-center gap-3 text-3xl text-[#f6e3bd] [text-shadow:0_3px_0_rgba(0,0,0,0.4)] sm:text-4xl">
              <span class="text-base text-[#d9a441]" aria-hidden="true">♠</span>
              Paramètres
              <span class="text-base text-[#d9a441]" aria-hidden="true">♣</span>
            </h1>
            <p class="mt-1 text-sm text-[#9fb1c2]">Réglages de jeu, enregistrés sur cet appareil.</p>
          </div>

          <!-- les lignes de réglage (fond semi-transparent) se posent directement sur le tapis -->
          <PlayerPreferences />
        </div>
      </div>
    </div>
  </main>
</template>

