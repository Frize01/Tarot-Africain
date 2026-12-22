<script setup lang="ts">
/** Emblème d'un succès : dessin au trait (emblems.ts) à la couleur du texte, ou l'emoji d'un ancien succès spécial. */
import { computed } from 'vue'
import VIcon from '@/components/VIcon.vue'
import { isEmblem } from '../emblems'

const props = defineProps<{ icon: string | null | undefined }>()
const emblem = computed(() => (isEmblem(props.icon) ? `emblem-${props.icon}` : null))
</script>

<template>
  <VIcon v-if="emblem" :name="emblem" aria-hidden="true" />
  <span v-else aria-hidden="true">{{ icon || '★' }}</span>
</template>
