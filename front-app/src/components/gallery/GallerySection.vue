<script setup lang="ts">
/**
 * Fond « galerie » d'une page de contenu (fiche d'un jeu…) : la cellule-galerie de /jeux, calée sur
 * la fenêtre (elle ne défile pas avec le contenu) et assombrie pour que le texte reste lisible.
 */
import HeroSection from '@/components/HeroSection.vue'
import galleryImage from '@/assets/images/gallery/gallery.webp'

withDefaults(defineProps<{
  /** opacité du voile sombre (0 à 1) */
  dim?: number
}>(), { dim: 0.4 })
</script>

<template>
  <HeroSection :image="galleryImage" fixed>
    <!-- voile : assombrit la pièce, un peu plus sur les bords -->
    <div
      class="gallery-section__veil pointer-events-none absolute inset-0"
      :style="{ '--dim': dim }"
      aria-hidden="true"
    />
    <slot />
  </HeroSection>
</template>

<style scoped>
.gallery-section__veil {
  position: fixed;
  height: 100lvh;
  background:
    radial-gradient(ellipse 75% 70% at 50% 45%, transparent, color-mix(in srgb, var(--color-black) 55%, transparent)),
    color-mix(in srgb, var(--color-ink-975) calc(var(--dim) * 100%), transparent);
}
</style>
