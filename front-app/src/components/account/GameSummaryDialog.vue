<script setup lang="ts">
/**
 * Revoir le bilan de fin de partie depuis « Mon compte » (historique, registre de l'aperçu).
 * Le bilan est propre à chaque jeu : son composant est chargé à la demande, d'après le slug.
 */
import { computed, defineAsyncComponent, type Component } from 'vue'
import AccountDialog from './AccountDialog.vue'

export interface SummaryTarget {
  roomId: string
  slug: string
  game: string
  finishedAt: string
}

// slug du jeu => composant du bilan (props : roomId, myId)
const SUMMARIES: Record<string, Component> = {
  tarot_africain: defineAsyncComponent(() => import('@/modules/tarot_africain/components/TarotGameSummary.vue')),
}

const props = defineProps<{ target: SummaryTarget | null; myId: string }>()
const emit = defineEmits<{ close: [] }>()

const summary = computed(() => (props.target ? SUMMARIES[props.target.slug] ?? null : null))
const date = computed(() => props.target
  ? new Intl.DateTimeFormat('fr-FR', { dateStyle: 'long', timeStyle: 'short' }).format(new Date(props.target.finishedAt))
  : '')
</script>

<template>
  <AccountDialog :open="!!target" @close="emit('close')">
    <template #title>
      <span class="block truncate">{{ target?.game }}</span>
      <span class="block font-sans text-xs font-bold normal-case tracking-normal text-parchment-50/55">{{ date }}</span>
    </template>

    <component :is="summary" v-if="target && summary" :key="target.roomId" :room-id="target.roomId" :my-id="myId" />
    <p v-else class="py-6 text-center text-sm text-parchment-50/55">Le bilan de ce jeu ne peut pas encore être revu ici.</p>
  </AccountDialog>
</template>
