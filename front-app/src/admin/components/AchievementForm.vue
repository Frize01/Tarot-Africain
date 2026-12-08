<script setup lang="ts">
/**
 * Formulaire d'un succès spécial : nom, description, icône (emoji), secret.
 * Le parent garde les données (v-model) et gère l'enregistrement (@submit).
 */
import { useId } from 'vue'
import type { AchievementText } from '../types'
import { ui } from '../ui'

withDefaults(defineProps<{ submitLabel?: string; busy?: boolean; cancellable?: boolean }>(), {
  submitLabel: 'Enregistrer', busy: false, cancellable: true,
})
const emit = defineEmits<{ submit: []; cancel: [] }>()
const text = defineModel<AchievementText>({ required: true })
const id = useId()
</script>

<template>
  <form class="flex flex-col gap-2" @submit.prevent="text.label.trim() && emit('submit')">
    <div class="flex gap-2">
      <input
        v-model="text.icon" :class="ui.input" class="!w-14 text-center text-lg" maxlength="16"
        placeholder="🎖️" aria-label="Icône (emoji)" title="Icône (emoji)"
      />
      <input v-model="text.label" :class="ui.input" maxlength="60" placeholder="Nom du succès" aria-label="Nom du succès" required />
    </div>
    <input
      v-model="text.description" :class="ui.input" maxlength="255"
      placeholder="Pourquoi on le reçoit (ex. Bêta-testeur de la première heure)" aria-label="Description"
    />
    <label :for="`${id}-hidden`" class="flex items-center gap-2 text-sm text-mist-300">
      <input :id="`${id}-hidden`" v-model="text.hidden" type="checkbox" class="accent-gold-500" />
      Secret (caché tant qu’il n’est pas obtenu)
    </label>
    <div class="flex gap-2">
      <button type="submit" :class="ui.btnGold" :disabled="busy || !text.label.trim()">{{ submitLabel }}</button>
      <button v-if="cancellable" type="button" :class="ui.btnGhost" @click="emit('cancel')">Annuler</button>
    </div>
  </form>
</template>
