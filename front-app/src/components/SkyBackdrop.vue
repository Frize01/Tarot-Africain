<script setup lang="ts">
/**
 * Décor fixe « ciel de nuit » (authentification, Mon compte) : le ciel au-dessus du château de
 * l'accueil, comme si l'on levait les yeux (lune, étoiles, rubans de nuages, lueur du couchant
 * tout en bas). Monté par App.vue : il reste en place d'une page à l'autre.
 * Sur téléphone, l'image est recadrée sur sa partie droite, pour garder la lune.
 * Arrivée depuis l'accueil (on a levé les yeux, cf. pagePassage) : le calque du ciel qui a couvert
 * le changement de page s'efface une fois ce décor affiché ; depuis la galerie (par la lune), la vue
 * recule d'abord depuis la lune.
 */
import { onMounted, ref } from 'vue'
import nightSky from '@/assets/images/castle/night-sky.webp'
import { arriveFromMoon, arriveUnderSky, takePassage } from '@/composables/pagePassage'

const image = ref<HTMLImageElement | null>(null)
const passage = takePassage()
onMounted(async () => {
  if (passage !== 'sky' && passage !== 'moon') return
  await image.value?.decode().catch(() => {})
  await (passage === 'moon' ? arriveFromMoon() : arriveUnderSky())
})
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
