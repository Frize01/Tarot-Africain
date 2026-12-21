<script setup lang="ts">
/** Décor fixe « paysage château » (Mon compte, Paramètres) : monté par App.vue, il reste en place d'une page à l'autre. */
import bushCastle from '@/assets/images/castle/bushes.webp'
import only_castle from '@/assets/images/castle/castle.webp'
import only_background from '@/assets/images/castle/sky.webp'
</script>

<template>
  <div class="fixed inset-0 -z-10 bg-night-950">
    <img :src="only_background" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom" />
    <img :src="only_castle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-75" />
    <img :src="bushCastle" alt="" class="absolute inset-0 h-full w-full object-cover object-bottom brightness-10" />
    <div class="absolute inset-0 bg-gradient-to-b from-transparent via-night-950/20 to-night-950/80" />
  </div>
</template>
