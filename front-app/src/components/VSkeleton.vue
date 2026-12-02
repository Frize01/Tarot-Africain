<script setup lang="ts">
/**
 * Bloc « squelette » : silhouette animée affichée à la place d'un contenu
 * pendant que l'API répond. La taille et la forme se donnent par classes
 * (ex. <VSkeleton class="h-6 w-40 rounded-full" />).
 */
</script>

<template>
  <div class="v-skeleton" aria-hidden="true" />
</template>

<style scoped>
.v-skeleton {
  position: relative;
  overflow: hidden;
  border-radius: 0.375rem;
  background: rgba(224, 172, 98, 0.07);
}
/* Reflet chaud qui balaie le bloc */
.v-skeleton::after {
  content: '';
  position: absolute;
  inset: 0;
  transform: translateX(-100%);
  background: linear-gradient(90deg, transparent, rgba(224, 172, 98, 0.12), transparent);
  animation: v-skeleton-shimmer 1.4s ease-in-out infinite;
}
@keyframes v-skeleton-shimmer {
  to { transform: translateX(100%); }
}
@media (prefers-reduced-motion: reduce) {
  .v-skeleton::after { animation: none; }
}
</style>
