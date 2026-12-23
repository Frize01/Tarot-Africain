<script setup lang="ts">
/**
 * Décor fixe « ciel de nuit » (authentification, Mon compte) : le ciel au-dessus du château de
 * l'accueil, comme si l'on levait les yeux (lune, étoiles, rubans de nuages, lueur du couchant
 * tout en bas). Monté par App.vue : il reste en place d'une page à l'autre.
 * Sur téléphone, l'image est recadrée sur sa partie droite, pour garder la lune.
 * C'est la scène des transitions des pages sous le ciel (cf. transitions/passages/sky.ts et moon.ts) :
 * il reste en place d'une page à l'autre, et leurs départs comme leurs arrivées se jouent par-dessus.
 */
import { ref } from 'vue'
import nightSky from '@/assets/images/castle/night-sky.webp'
import { useTransitionScene } from '@/transitions'

const image = ref<HTMLImageElement | null>(null)
useTransitionScene('sky', () => ({ image: image.value }))
</script>

<template>
  <div class="sky" aria-hidden="true">
    <img ref="image" :src="nightSky" alt="" class="sky__image" />
    <!-- lisibilité : léger assombrissement vers le bas, où sont les panneaux sur téléphone -->
    <div class="sky__shade" />
  </div>
</template>

<style scoped>
.sky {
  position: fixed;
  inset: 0;
  height: 100lvh;
  z-index: -10;
  background: #141c26;
}
.sky__image {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  object-position: 70% 50%;
}
.sky__shade {
  position: absolute;
  inset: 0;
  background: linear-gradient(to bottom, transparent 40%, rgb(10 14 20 / 0.35) 100%);
}
</style>
