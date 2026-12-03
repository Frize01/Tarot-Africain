<script setup lang="ts">
/**
 * Formulaire du texte d'un succès ou d'un titre : nom, description, secret (+ icône pour un succès).
 * Le parent garde les données (v-model) et gère l'enregistrement (@submit).
 */
import { useId } from 'vue'
import type { RewardText } from '../types'
import { ui } from '../ui'

withDefaults(defineProps<{
  /** champ icône (succès) */
  withIcon?: boolean
  /** champ description (absent pour le titre d'un succès : c'est le succès qui dit comment l'obtenir) */
  withDescription?: boolean
  descriptionHint?: string
  submitLabel?: string
  busy?: boolean
  cancellable?: boolean
}>(), { withIcon: false, withDescription: true, descriptionHint: 'Comment l’obtenir', submitLabel: 'Enregistrer', busy: false, cancellable: true })

const emit = defineEmits<{ submit: []; cancel: [] }>()
const text = defineModel<RewardText>({ required: true })
const id = useId()
</script>

<template>
  <form class="flex flex-col gap-2" @submit.prevent="text.label.trim() && emit('submit')">
    <div class="flex gap-2">
      <input
        v-if="withIcon" v-model="text.icon" :class="ui.input" class="!w-14 text-center text-lg" maxlength="16"
        :aria-label="`Icône`" placeholder="★"
      />
      <input v-model="text.label" :class="ui.input" maxlength="60" placeholder="Nom" aria-label="Nom" required />
    </div>
    <input
      v-if="withDescription" v-model="text.description" :class="ui.input" maxlength="255"
      :placeholder="descriptionHint" :aria-label="descriptionHint"
    />
    <label :for="`${id}-hidden`" class="flex items-center gap-2 text-sm text-[#c9d6e3]">
      <input :id="`${id}-hidden`" v-model="text.hidden" type="checkbox" class="accent-[#d9a441]" />
      Secret (caché tant qu’il n’est pas obtenu)
    </label>
    <div class="flex gap-2">
      <button type="submit" :class="ui.btnGold" :disabled="busy || !text.label.trim()">{{ submitLabel }}</button>
      <button v-if="cancellable" type="button" :class="ui.btnGhost" @click="emit('cancel')">Annuler</button>
    </div>
  </form>
</template>
