<script setup lang="ts">
/** Crypte : sous le cachot (page d'accueil). Mêmes bords assombris que DungeonSection. */
import HeroSection from '@/components/HeroSection.vue'
import crypt from '@/assets/images/crypt/crypt.webp'
import crypt_large from '@/assets/images/crypt/crypt-large.webp'
import crypt_small from '@/assets/images/crypt/crypt-small.webp'

/** Bords assombris : un dégradé depuis le noir sur chaque côté demandé. */
withDefaults(
  defineProps<{
    topFade?: boolean
    bottomFade?: boolean
    leftFade?: boolean
    rightFade?: boolean
    /** profondeur des dégradés (toute longueur CSS) */
    fadeSize?: string
    lazy?: boolean
  }>(),
  {
    topFade: false,
    bottomFade: false,
    leftFade: false,
    rightFade: false,
    fadeSize: '10rem',
    lazy: false,
  }
)
</script>

<template>
  <HeroSection
    :image="crypt"
    :image-mobile="crypt_small"
    :image-desktop="crypt_large"
    :lazy="lazy">

    <!-- Bords assombris (au-dessus de l'image, sous le contenu) -->
    <div v-if="topFade" class="pointer-events-none absolute top-0 inset-x-0 bg-gradient-to-b from-black to-transparent" :style="{ height: fadeSize }" />
    <div v-if="bottomFade" class="pointer-events-none absolute bottom-0 inset-x-0 bg-gradient-to-t from-black to-transparent" :style="{ height: fadeSize }" />
    <div v-if="leftFade" class="pointer-events-none absolute left-0 inset-y-0 bg-gradient-to-r from-black to-transparent" :style="{ width: fadeSize }" />
    <div v-if="rightFade" class="pointer-events-none absolute right-0 inset-y-0 bg-gradient-to-l from-black to-transparent" :style="{ width: fadeSize }" />
    <slot />
  </HeroSection>
</template>
