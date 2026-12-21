<script setup lang="ts">
import HeroSection from '@/components/HeroSection.vue'
import DungeonTorches from '@/components/DungeonTorches.vue'
import dungeon from '@/assets/images/dungeon/dungeon.webp'
import dungeon_large from '@/assets/images/dungeon/dungeon-large.webp'
import dungeon_small from '@/assets/images/dungeon/dungeon-small.webp'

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
    :image="dungeon"
    :image-mobile="dungeon_small"
    :image-desktop="dungeon_large"
    :lazy="lazy">

    <!-- Torches qui brûlent (flamme animée + lumière sur les murs) -->
    <DungeonTorches />

    <!-- Bords assombris (au-dessus de l'image, sous le contenu) -->
    <div v-if="topFade" class="pointer-events-none absolute top-0 inset-x-0 bg-gradient-to-b from-black to-transparent" :style="{ height: fadeSize }" />
    <div v-if="bottomFade" class="pointer-events-none absolute bottom-0 inset-x-0 bg-gradient-to-t from-black to-transparent" :style="{ height: fadeSize }" />
    <div v-if="leftFade" class="pointer-events-none absolute left-0 inset-y-0 bg-gradient-to-r from-black to-transparent" :style="{ width: fadeSize }" />
    <div v-if="rightFade" class="pointer-events-none absolute right-0 inset-y-0 bg-gradient-to-l from-black to-transparent" :style="{ width: fadeSize }" />
    <slot />
  </HeroSection>
</template>
