<template>
  <VButton @click="router.push(to ?? { name: routeName })">
    Retour
  </VButton>

</template>

<script setup lang="ts">
import { useRouter, type RouteLocationRaw } from 'vue-router'
import VButton from '@/components/VButton.vue'

const router = useRouter()

withDefaults(defineProps<{
  /** nom de la route de retour */
  routeName?: string
  /** ou adresse complète (prioritaire), ex. la fiche d'un jeu */
  to?: RouteLocationRaw
}>(), {
  routeName: 'home',
  to: undefined,
})

</script>
